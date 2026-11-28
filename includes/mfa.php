<?php
/**
 * TOTP (RFC 6238) und Backup-Codes. Secrets werden verschlüsselt gespeichert, nie geloggt.
 */
declare(strict_types=1);

require_once __DIR__ . '/../modules/settings/settings.class.php';

class Mfa
{
    private const BASE32 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    private const PERIOD = 30;
    private const DIGITS = 6;
    private const BACKUP_COUNT = 8;

    public static function tablesReady(): bool
    {
        try {
            return function_exists('db') && db()->tableExists('users') && db()->columnExists('users', 'mfa_enabled');
        } catch (Throwable $e) {
            return false;
        }
    }

    public static function csrfToken(): string
    {
        if (empty($_SESSION['mfa_csrf'])) {
            $_SESSION['mfa_csrf'] = bin2hex(random_bytes(16));
        }
        return (string) $_SESSION['mfa_csrf'];
    }

    public static function csrfCheck($token): bool
    {
        $expected = (string) ($_SESSION['mfa_csrf'] ?? '');
        return $expected !== '' && is_string($token) && hash_equals($expected, $token);
    }

    public static function generateSecret(): string
    {
        return self::base32Encode(random_bytes(20));
    }

    public static function issuer(): string
    {
        $name = trim((string) Settings::get('company_name', 'MasterDesk Pro'));
        return $name !== '' ? $name : 'MasterDesk Pro';
    }

    public static function otpAuthUrl(string $secret, string $account): string
    {
        $label = rawurlencode(self::issuer() . ':' . $account);
        $query = http_build_query([
            'secret' => $secret,
            'issuer' => self::issuer(),
            'period' => self::PERIOD,
            'digits' => self::DIGITS,
            'algorithm' => 'SHA1',
        ], '', '&', PHP_QUERY_RFC3986);
        return 'otpauth://totp/' . $label . '?' . $query;
    }

    public static function qrSvg(string $otpAuthUrl): string
    {
        $file = dirname(__DIR__) . '/vendor/tcpdf/tcpdf_barcodes_2d.php';
        if (!is_file($file)) {
            $file = dirname(__DIR__) . '/vendor/TCPDF-6.7.4/tcpdf_barcodes_2d.php';
        }
        if (!is_file($file)) {
            return '';
        }
        require_once $file;
        if (!class_exists('TCPDF2DBarcode')) {
            return '';
        }
        try {
            $barcode = new TCPDF2DBarcode($otpAuthUrl, 'QRCODE,M');
            return (string) $barcode->getBarcodeSVGcode(4, 4, 'black');
        } catch (Throwable $e) {
            return '';
        }
    }

    public static function totp(string $secret, ?int $timestamp = null): string
    {
        $ts = $timestamp ?? time();
        return self::hotp($secret, intdiv($ts, self::PERIOD));
    }

    public static function verifyTotp(string $secret, string $code, int $window = 1): bool
    {
        $code = preg_replace('/\s+/', '', $code) ?? '';
        if (!preg_match('/^\d{6}$/', $code) || $secret === '') {
            return false;
        }
        $now = time();
        for ($i = -$window; $i <= $window; $i++) {
            $expected = self::totp($secret, $now + ($i * self::PERIOD));
            if (hash_equals($expected, $code)) {
                return true;
            }
        }
        return false;
    }

    /**
     * @return list<string>
     */
    public static function generateBackupCodes(): array
    {
        $codes = [];
        for ($i = 0; $i < self::BACKUP_COUNT; $i++) {
            $raw = strtoupper(bin2hex(random_bytes(4)));
            $codes[] = substr($raw, 0, 4) . '-' . substr($raw, 4, 4);
        }
        return $codes;
    }

    /**
     * @param list<string> $codes
     */
    public static function hashBackupCodes(array $codes): string
    {
        $hashes = [];
        foreach ($codes as $code) {
            $norm = self::normalizeBackup($code);
            if ($norm !== '') {
                $hashes[] = password_hash($norm, PASSWORD_DEFAULT);
            }
        }
        return json_encode($hashes, JSON_UNESCAPED_UNICODE);
    }

    public static function verifyBackupCode(string $storedJson, string $code): ?string
    {
        $norm = self::normalizeBackup($code);
        if ($norm === '') {
            return null;
        }
        $hashes = json_decode($storedJson, true);
        if (!is_array($hashes)) {
            return null;
        }
        $matched = false;
        $remaining = [];
        foreach ($hashes as $hash) {
            if (!$matched && is_string($hash) && password_verify($norm, $hash)) {
                $matched = true;
                continue;
            }
            $remaining[] = $hash;
        }
        if (!$matched) {
            return null;
        }
        return json_encode(array_values($remaining), JSON_UNESCAPED_UNICODE);
    }

    public static function encryptSecret(string $plain): string
    {
        if ($plain === '') {
            return '';
        }
        $key = self::key();
        $iv = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt($plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
        if ($cipher === false) {
            throw new RuntimeException('MFA-Verschlüsselung fehlgeschlagen.');
        }
        return 'v1:' . base64_encode($iv . $tag . $cipher);
    }

    public static function decryptSecret(string $stored): string
    {
        $stored = trim($stored);
        if ($stored === '') {
            return '';
        }
        if (strpos($stored, 'v1:') !== 0) {
            return '';
        }
        $raw = base64_decode(substr($stored, 3), true);
        if ($raw === false || strlen($raw) < 29) {
            return '';
        }
        $iv = substr($raw, 0, 12);
        $tag = substr($raw, 12, 16);
        $cipher = substr($raw, 28);
        $plain = openssl_decrypt($cipher, 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $iv, $tag);
        return $plain === false ? '' : $plain;
    }

    public static function isGlobalRequired(): bool
    {
        return (string) Settings::get('mfa_required_global', '0') === '1';
    }

    public static function isEnabledForUser(array $user): bool
    {
        return !empty($user['mfa_enabled']) && trim((string) ($user['mfa_secret'] ?? '')) !== '';
    }

    public static function isRequiredForUser(array $user): bool
    {
        if (self::isGlobalRequired()) {
            return true;
        }
        return !empty($user['mfa_required']);
    }

    public static function mustEnroll(array $user): bool
    {
        return self::isRequiredForUser($user) && !self::isEnabledForUser($user);
    }

    /**
     * @return array{ok:bool,message:string,backup_codes?:list<string>}
     */
    public static function enableForUser(int $userId, string $secret, string $code): array
    {
        if (!self::verifyTotp($secret, $code)) {
            return ['ok' => false, 'message' => 'Der Bestätigungscode ist ungültig. Bitte die App-Uhrzeit prüfen.'];
        }
        $codes = self::generateBackupCodes();
        $payload = [
            'mfa_secret' => self::encryptSecret($secret),
            'mfa_enabled' => 1,
            'mfa_backup_codes' => self::hashBackupCodes($codes),
            'mfa_confirmed_at' => date('Y-m-d H:i:s'),
        ];
        db()->update('users', $payload, 'id = ?', [$userId]);
        if (class_exists('AuditLog')) {
            AuditLog::record(AuditLog::UPDATE, 'user', $userId, ['mfa_enabled' => 1], ['module' => 'mfa']);
        }
        return ['ok' => true, 'message' => 'Zwei-Faktor-Authentifizierung ist aktiv.', 'backup_codes' => $codes];
    }

    /**
     * @return array{ok:bool,message:string}
     */
    public static function disableForUser(int $userId, string $password, string $code, array $user): array
    {
        if (!password_verify($password, (string) ($user['password_hash'] ?? ''))) {
            return ['ok' => false, 'message' => 'Aktuelles Passwort ist falsch.'];
        }
        $secret = self::decryptSecret((string) ($user['mfa_secret'] ?? ''));
        $totpOk = $secret !== '' && self::verifyTotp($secret, $code);
        $backupJson = self::verifyBackupCode((string) ($user['mfa_backup_codes'] ?? ''), $code);
        if (!$totpOk && $backupJson === null) {
            return ['ok' => false, 'message' => 'Code oder Backup-Code ist ungültig.'];
        }
        db()->update('users', [
            'mfa_secret' => null,
            'mfa_enabled' => 0,
            'mfa_backup_codes' => null,
            'mfa_confirmed_at' => null,
        ], 'id = ?', [$userId]);
        if (class_exists('AuditLog')) {
            AuditLog::record(AuditLog::UPDATE, 'user', $userId, ['mfa_enabled' => 0], ['module' => 'mfa']);
        }
        return ['ok' => true, 'message' => 'Zwei-Faktor-Authentifizierung wurde deaktiviert.'];
    }

    /**
     * @return array{ok:bool,message:string,backup_codes?:list<string>}
     */
    public static function regenerateBackupCodes(int $userId, string $code, array $user): array
    {
        $secret = self::decryptSecret((string) ($user['mfa_secret'] ?? ''));
        if ($secret === '' || !self::verifyTotp($secret, $code)) {
            return ['ok' => false, 'message' => 'Authenticator-Code ist ungültig.'];
        }
        $codes = self::generateBackupCodes();
        db()->update('users', [
            'mfa_backup_codes' => self::hashBackupCodes($codes),
        ], 'id = ?', [$userId]);
        if (class_exists('AuditLog')) {
            AuditLog::record(AuditLog::UPDATE, 'user', $userId, ['mfa_backup_regenerated' => 1], ['module' => 'mfa']);
        }
        return ['ok' => true, 'message' => 'Neue Backup-Codes erzeugt. Bitte sicher verwahren.', 'backup_codes' => $codes];
    }

    public static function verifyUserLogin(array $user, string $code): bool
    {
        $secret = self::decryptSecret((string) ($user['mfa_secret'] ?? ''));
        if ($secret !== '' && self::verifyTotp($secret, $code)) {
            return true;
        }
        $remaining = self::verifyBackupCode((string) ($user['mfa_backup_codes'] ?? ''), $code);
        if ($remaining === null) {
            return false;
        }
        db()->update('users', ['mfa_backup_codes' => $remaining], 'id = ?', [(int) $user['id']]);
        return true;
    }

    private static function hotp(string $secret, int $counter): string
    {
        $key = self::base32Decode($secret);
        $binCounter = pack('N*', 0) . pack('N*', $counter);
        $hash = hash_hmac('sha1', $binCounter, $key, true);
        $offset = ord($hash[19]) & 0x0f;
        $code = (
            ((ord($hash[$offset]) & 0x7f) << 24) |
            ((ord($hash[$offset + 1]) & 0xff) << 16) |
            ((ord($hash[$offset + 2]) & 0xff) << 8) |
            (ord($hash[$offset + 3]) & 0xff)
        ) % (10 ** self::DIGITS);
        return str_pad((string) $code, self::DIGITS, '0', STR_PAD_LEFT);
    }

    private static function key(): string
    {
        $hex = (string) Settings::get('mfa_crypto_key', '');
        if (!preg_match('/^[a-f0-9]{64}$/i', $hex)) {
            $hex = bin2hex(random_bytes(32));
            Settings::set('mfa_crypto_key', $hex);
        }
        return hex2bin($hex) ?: hash('sha256', 'mfa-totp', true);
    }

    private static function normalizeBackup(string $code): string
    {
        return strtoupper(preg_replace('/[^A-Z0-9]/i', '', $code) ?? '');
    }

    private static function base32Encode(string $data): string
    {
        $alphabet = self::BASE32;
        $bits = '';
        $len = strlen($data);
        for ($i = 0; $i < $len; $i++) {
            $bits .= str_pad(decbin(ord($data[$i])), 8, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 5) as $chunk) {
            if (strlen($chunk) < 5) {
                $chunk = str_pad($chunk, 5, '0', STR_PAD_RIGHT);
            }
            $out .= $alphabet[bindec($chunk)];
        }
        return $out;
    }

    private static function base32Decode(string $input): string
    {
        $input = strtoupper(preg_replace('/[^A-Z2-7]/', '', $input) ?? '');
        $alphabet = self::BASE32;
        $map = array_flip(str_split($alphabet));
        $bits = '';
        $len = strlen($input);
        for ($i = 0; $i < $len; $i++) {
            if (!isset($map[$input[$i]])) {
                continue;
            }
            $bits .= str_pad(decbin($map[$input[$i]]), 5, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 8) as $chunk) {
            if (strlen($chunk) === 8) {
                $out .= chr(bindec($chunk));
            }
        }
        return $out;
    }
}
