<?php
/**
 * Pull-Updates gegen den License-Server Update-Hub.
 */
declare(strict_types=1);

require_once __DIR__ . '/version.php';
require_once __DIR__ . '/UpdateService.php';
require_once __DIR__ . '/License.php';
if (is_file(__DIR__ . '/update_public_key.php')) {
    require_once __DIR__ . '/update_public_key.php';
}

class RemoteUpdateService
{
    public const SETTING_URL = 'update_server_url';
    public const SETTING_INSTANCE = 'update_instance_id';
    public const SETTING_TOKEN = 'update_instance_token';
    public const SETTING_PUBKEY = 'update_pubkey';
    public const SETTING_AUTO = 'update_auto_apply';
    public const SETTING_LAST = 'update_last_check_json';
    public const SETTING_LOG = 'update_last_log';
    public const SETTING_SELF_URL = 'update_instance_url';
    public const SETTING_REG_FAIL = 'update_register_fail_ts';
    public const SETTING_REG_MSG = 'update_register_fail_msg';
    public const SETTING_AVAILABLE = 'update_available';
    public const SETTING_TARGET = 'update_target_version';

    private const MAX_PACKAGE_BYTES = 83886080;
    private const STALE_AUTO_SECONDS = 21600;
    private const CHECK_INTERVAL_SECONDS = 1200;
    private const REGISTER_BACKOFF_SECONDS = 900;

    public static function crmRoot(): string
    {
        return dirname(__DIR__);
    }

    public static function tmpDir(): string
    {
        $dir = self::crmRoot() . '/uploads/updates/tmp';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $ht = dirname($dir) . '/.htaccess';
        if (!is_file($ht)) {
            @file_put_contents($ht, "Require all denied\nDeny from all\nOptions -Indexes\n");
        }
        return $dir;
    }

    public static function defaultApiBase(): string
    {
        $verify = class_exists('License') ? License::getServerUrl() : 'https://www.codekreativ.at/license_server/api/verify.php';
        $base = preg_replace('#/verify\.php$#i', '', $verify);
        if (!is_string($base) || $base === $verify) {
            $base = rtrim((string) preg_replace('#/[^/]+$#', '', $verify), '/');
        }
        return rtrim((string) $base, '/');
    }

    public static function apiBase(): string
    {
        $saved = '';
        if (class_exists('Settings')) {
            $saved = trim((string) Settings::get(self::SETTING_URL, ''));
        }
        return $saved !== '' ? rtrim($saved, '/') : self::defaultApiBase();
    }

    /** @return list<string> */
    public static function allowedHosts(): array
    {
        $hosts = ['www.codekreativ.at', 'codekreativ.at', 'localhost', '127.0.0.1'];
        foreach ([self::defaultApiBase(), self::apiBase()] as $url) {
            $h = strtolower((string) (parse_url($url, PHP_URL_HOST) ?? ''));
            if ($h !== '') {
                $hosts[] = $h;
            }
        }
        return array_values(array_unique($hosts));
    }

    public static function assertAllowedUrl(string $url, bool $forDownload = false): void
    {
        $parts = parse_url($url);
        if (!is_array($parts)) {
            throw new RuntimeException('Ungültige Updateserver-URL.');
        }
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));
        if (!in_array($scheme, ['https', 'http'], true) || $host === '') {
            throw new RuntimeException('Updateserver-URL muss http(s) mit Hostnamen sein.');
        }
        if (!in_array($host, self::allowedHosts(), true)) {
            throw new RuntimeException('Updateserver-Host ist nicht in der Allowlist. Erlaubt ist der License-Server-Host.');
        }
        $isLocal = in_array($host, ['localhost', '127.0.0.1'], true);
        if ($scheme === 'http' && !$isLocal && !in_array($host, self::allowedHosts(), true)) {
            throw new RuntimeException('HTTP ist nur für localhost bzw. den konfigurierten License-Server erlaubt.');
        }
        $ip = gethostbyname($host);
        if (!$isLocal && filter_var($ip, FILTER_VALIDATE_IP) && !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            throw new RuntimeException('Private Zieladressen sind nicht erlaubt.');
        }
        if ($forDownload) {
            $apiHost = strtolower((string) (parse_url(self::apiBase(), PHP_URL_HOST) ?? ''));
            if ($apiHost !== '' && $host !== $apiHost && !in_array($host, self::allowedHosts(), true)) {
                throw new RuntimeException('Download-URL muss zum Updateserver gehören.');
            }
        }
    }

    public static function currentAppVersion(): string
    {
        $fromFile = self::versionFromDisk();
        if ($fromFile !== '') {
            return $fromFile;
        }
        if (class_exists('Settings')) {
            $stored = trim((string) Settings::get('system_update_version', ''));
            if ($stored !== '') {
                return $stored;
            }
        }
        if (defined('CRM_RELEASE_VERSION')) {
            return (string) CRM_RELEASE_VERSION;
        }
        return '0.0.0';
    }

    /** Liest includes/version.php von der Platte – Quelle der Wahrheit nach einem Apply. */
    public static function versionFromDisk(): string
    {
        $file = self::crmRoot() . '/includes/version.php';
        if (!is_readable($file)) {
            return '';
        }
        $src = (string) @file_get_contents($file);
        if ($src === '') {
            return '';
        }
        if (preg_match("/define\\s*\\(\\s*'CRM_RELEASE_VERSION'\\s*,\\s*'([^']+)'\\s*\\)/", $src, $m)) {
            return trim((string) $m[1]);
        }
        return '';
    }

    public static function credentials(): array
    {
        $id = class_exists('Settings') ? trim((string) Settings::get(self::SETTING_INSTANCE, '')) : '';
        $token = class_exists('Settings') ? trim((string) Settings::get(self::SETTING_TOKEN, '')) : '';
        return ['instance_id' => $id, 'token' => $token];
    }

    public static function saveSettings(string $url, string $instanceId, string $token, string $pubkey, bool $autoApply, bool $keepTokenIfEmpty = true): void
    {
        $url = trim($url);
        if ($url === '') {
            $url = self::defaultApiBase();
        }
        self::assertAllowedUrl($url);
        Settings::set(self::SETTING_URL, rtrim($url, '/'));
        Settings::set(self::SETTING_INSTANCE, substr(trim($instanceId), 0, 64));
        $token = trim($token);
        if ($token !== '') {
            Settings::set(self::SETTING_TOKEN, substr($token, 0, 128));
        } elseif (!$keepTokenIfEmpty) {
            Settings::set(self::SETTING_TOKEN, '');
        }
        Settings::set(self::SETTING_PUBKEY, trim($pubkey));
        Settings::set(self::SETTING_AUTO, $autoApply ? '1' : '0');
    }

    public static function publicBaseUrl(): string
    {
        $saved = '';
        if (class_exists('Settings')) {
            $saved = trim((string) Settings::get(self::SETTING_SELF_URL, ''));
        }
        $detected = self::detectPublicBaseUrl();
        if ($detected !== '') {
            if (class_exists('Settings') && $detected !== $saved) {
                Settings::set(self::SETTING_SELF_URL, $detected);
            }
            return $detected;
        }
        return $saved;
    }

    public static function detectPublicBaseUrl(): string
    {
        $host = trim((string) ($_SERVER['HTTP_HOST'] ?? ''));
        if ($host === '') {
            return '';
        }
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || ((string) ($_SERVER['SERVER_PORT'] ?? '') === '443')
            || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
        $scheme = $https ? 'https' : 'http';
        $scriptName = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
        $scriptFile = str_replace('\\', '/', (string) (realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) ?: ''));
        $root = str_replace('\\', '/', (string) (realpath(self::crmRoot()) ?: self::crmRoot()));
        $basePath = '';
        if ($scriptFile !== '' && $root !== '' && strncasecmp($scriptFile, $root, strlen($root)) === 0) {
            $rel = substr($scriptFile, strlen($root));
            $rel = str_replace('\\', '/', $rel);
            if ($rel !== '' && $rel[0] !== '/') {
                $rel = '/' . $rel;
            }
            if ($rel !== '' && strlen($scriptName) >= strlen($rel)
                && strcasecmp(substr($scriptName, -strlen($rel)), $rel) === 0) {
                $basePath = substr($scriptName, 0, -strlen($rel));
            }
        }
        if ($basePath === '' && $scriptName !== '') {
            if (preg_match('#^(.*?)/(modules|api|cron|install|assets)/#', $scriptName, $m)) {
                $basePath = $m[1];
            } else {
                $basePath = rtrim(dirname($scriptName), '/');
                if (basename($basePath) === 'masterdesk' || basename($basePath) === 'MasterDesk') {
                    // already CRM root
                }
            }
        }
        $basePath = rtrim(str_replace('\\', '/', $basePath), '/');
        return $scheme . '://' . strtolower($host) . $basePath . '/';
    }

    public static function enrollSecret(): string
    {
        if (class_exists('License')) {
            $secret = trim(License::getPushSecret());
            if ($secret !== '' && $secret !== 'CHANGE_ME_MASTERDESK_SHOP_SECRET') {
                return $secret;
            }
        }
        return defined('LICENSE_PUSH_SECRET') ? trim((string) LICENSE_PUSH_SECRET) : '';
    }

    /**
     * Meldet die Instanz über ihre öffentliche URL am Hub an und speichert ID+Token lokal.
     *
     * @return array{success:bool,message:string,rotated?:bool}
     */
    public static function ensureRegistered(bool $force = false): array
    {
        $creds = self::credentials();
        if (!$force && $creds['instance_id'] !== '' && $creds['token'] !== '') {
            return ['success' => true, 'message' => 'Bereits angemeldet.', 'rotated' => false];
        }
        if (class_exists('Settings') && !$force) {
            $failAt = (int) Settings::get(self::SETTING_REG_FAIL, '0');
            $failMsg = (string) Settings::get(self::SETTING_REG_MSG, '');
            $urlNow = self::detectPublicBaseUrl();
            $urlWasMissing = str_contains($failMsg, 'ermittelt');
            if ($failAt > 0 && (time() - $failAt) < self::REGISTER_BACKOFF_SECONDS && !($urlWasMissing && $urlNow !== '')) {
                return ['success' => false, 'message' => $failMsg !== '' ? $failMsg : 'Anmeldung kürzlich fehlgeschlagen.'];
            }
        }
        $baseUrl = self::publicBaseUrl();
        if ($baseUrl === '') {
            return ['success' => false, 'message' => 'Öffentliche Instanz-URL konnte nicht ermittelt werden.'];
        }
        $secret = self::enrollSecret();
        if ($secret === '') {
            return ['success' => false, 'message' => 'Anmelde-Geheimnis fehlt in der Lizenz-Konfiguration.'];
        }
        $registerUrl = self::apiBase() . '/update_register.php';
        self::assertAllowedUrl($registerUrl);
        $body = json_encode([
            'base_url' => $baseUrl,
            'current_version' => self::currentAppVersion(),
            'php_version' => PHP_VERSION,
            'os_info' => PHP_OS . ' ' . php_uname('s'),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $headers = [
            'Content-Type: application/json',
            'Accept: application/json',
            'X-MD-Enroll-Secret: ' . $secret,
        ];
        if ($creds['token'] !== '') {
            $headers[] = 'X-MD-Instance-Token: ' . $creds['token'];
        }
        try {
            $raw = self::http($registerUrl, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $body,
                CURLOPT_HTTPHEADER => $headers,
            ]);
        } catch (Throwable $e) {
            self::storeRegisterFail($e->getMessage());
            return ['success' => false, 'message' => $e->getMessage()];
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded) || ($decoded['status'] ?? '') === 'error') {
            $msg = is_array($decoded)
                ? (string) ($decoded['message'] ?? 'Anmeldung fehlgeschlagen.')
                : 'Updateserver lieferte kein JSON.';
            self::storeRegisterFail($msg);
            return ['success' => false, 'message' => $msg];
        }
        $id = trim((string) ($decoded['instance_id'] ?? ''));
        $token = trim((string) ($decoded['token'] ?? ''));
        if ($id === '') {
            self::storeRegisterFail('Hub lieferte keine Instanz-ID.');
            return ['success' => false, 'message' => 'Hub lieferte keine Instanz-ID.'];
        }
        if (class_exists('Settings')) {
            Settings::set(self::SETTING_INSTANCE, substr($id, 0, 64));
            if ($token !== '') {
                Settings::set(self::SETTING_TOKEN, substr($token, 0, 128));
            }
            Settings::set(self::SETTING_SELF_URL, $baseUrl);
            Settings::set(self::SETTING_REG_FAIL, '0');
            Settings::set(self::SETTING_REG_MSG, '');
        }
        return [
            'success' => true,
            'message' => (string) ($decoded['message'] ?? 'Instanz über URL angemeldet.'),
            'rotated' => !empty($decoded['token_rotated']) || $token !== '',
        ];
    }

    public static function maybeBackgroundCheck(bool $fromAjax = false): void
    {
        if (!class_exists('Settings') || !class_exists('Auth') || !Auth::isLoggedIn()) {
            return;
        }
        if (!Auth::isAdmin() && !Auth::isMasterUser()) {
            return;
        }
        $fromLogin = !empty($_SESSION['md_update_check_now']);
        if ($fromLogin && !$fromAjax) {
            self::syncPersistedNotice(self::lastCheck());
            return;
        }
        $force = false;
        if ($fromLogin) {
            unset($_SESSION['md_update_check_now']);
            $force = true;
        }
        $last = self::lastCheck();
        $at = strtotime((string) ($last['at'] ?? '')) ?: 0;
        if (!$force && $at > 0 && (time() - $at) < self::CHECK_INTERVAL_SECONDS) {
            self::syncPersistedNotice($last);
            return;
        }
        try {
            self::check(true);
        } catch (Throwable $e) {
            // Hintergrundcheck darf die Seite nicht blockieren
        }
    }

    /** @return array{current:string,target:string,changelog:string}|null */
    public static function adminNotice(): ?array
    {
        if (!class_exists('Auth') || !Auth::isLoggedIn()) {
            return null;
        }
        if (!Auth::isAdmin() && !Auth::isMasterUser()) {
            return null;
        }
        $last = self::lastCheck();
        $storedTarget = class_exists('Settings') ? trim((string) Settings::get(self::SETTING_TARGET, '')) : '';
        $target = trim((string) ($last['target_version'] ?? $storedTarget));
        $current = self::currentAppVersion();
        $available = !empty($last['update_available'])
            || (class_exists('Settings') && Settings::get(self::SETTING_AVAILABLE, '0') === '1');
        if (!$available || $target === '' || version_compare($current, $target, '>=')) {
            if ($target !== '' && version_compare($current, $target, '>=')) {
                self::clearPersistedNotice();
            }
            return null;
        }
        $dismissed = (string) ($_SESSION['updateinfo_dismissed_target'] ?? '');
        if ($dismissed !== '' && hash_equals($dismissed, $target)) {
            return null;
        }
        return [
            'current' => $current,
            'target' => $target,
            'changelog' => (string) ($last['changelog'] ?? ''),
        ];
    }

    public static function dismissNoticeForSession(): void
    {
        $last = self::lastCheck();
        $_SESSION['updateinfo_dismissed_target'] = (string) ($last['target_version'] ?? '1');
    }

    private static function storeRegisterFail(string $message): void
    {
        if (!class_exists('Settings')) {
            return;
        }
        Settings::set(self::SETTING_REG_FAIL, (string) time());
        Settings::set(self::SETTING_REG_MSG, substr($message, 0, 400));
    }

    private static function isAuthError(string $message): bool
    {
        return str_contains($message, 'Ungültiges Instanz-Token')
            || str_contains($message, 'instance_id und Token')
            || str_contains($message, 'Instanz-ID und Token fehlen');
    }

    public static function hubPublicKey(): string
    {
        $saved = class_exists('Settings') ? trim((string) Settings::get(self::SETTING_PUBKEY, '')) : '';
        if ($saved !== '') {
            return $saved;
        }
        return defined('UPDATE_HUB_PUBLIC_B64') ? trim((string) UPDATE_HUB_PUBLIC_B64) : '';
    }

    public static function tokenHint(): string
    {
        $token = self::credentials()['token'];
        if ($token === '') {
            return '';
        }
        $len = strlen($token);
        return substr($token, 0, 4) . '…' . substr($token, -4) . ' (' . $len . ' Zeichen)';
    }

    /**
     * @return array{success:bool,message:string,manifest?:array,log?:list<string>}
     */
    public static function check(bool $withHeartbeat = true): array
    {
        $log = [];
        $retried = false;
        try {
            while (true) {
                $enroll = self::ensureRegistered($retried);
                if (empty($enroll['success'])) {
                    $msg = (string) ($enroll['message'] ?? 'Anmeldung am Update-Hub fehlgeschlagen.');
                    self::storeLast([], $msg, false);
                    return ['success' => false, 'message' => $msg, 'log' => $log];
                }
                if (!empty($enroll['rotated'])) {
                    $log[] = 'Instanz über URL am Update-Hub angemeldet.';
                }
                $creds = self::credentials();
                if ($creds['instance_id'] === '' || $creds['token'] === '') {
                    $msg = 'Instanz-ID oder Token fehlen nach der URL-Anmeldung.';
                    self::storeLast([], $msg, false);
                    return ['success' => false, 'message' => $msg, 'log' => $log];
                }
                try {
                    $base = self::apiBase();
                    self::assertAllowedUrl($base . '/update_check.php');
                    $payload = self::clientPayload();
                    if ($withHeartbeat) {
                        $hb = self::postJson($base . '/update_heartbeat.php', $payload);
                        $log[] = 'Heartbeat: ' . ((string) ($hb['status'] ?? 'ok'))
                            . ' (Version ' . self::currentAppVersion() . ')';
                    }
                    $checkUrl = $base . '/update_check.php?instance_id=' . rawurlencode($creds['instance_id']);
                    $manifest = self::getJson($checkUrl, $creds['token'], $payload);
                    if (($manifest['status'] ?? '') !== 'success' && empty($manifest['instance_id'])) {
                        $msg = (string) ($manifest['message'] ?? 'Ungültige Antwort vom Updateserver.');
                        self::storeLast($manifest, $msg, false);
                        return ['success' => false, 'message' => $msg, 'log' => $log];
                    }
                    $available = !empty($manifest['update_available']);
                    $target = (string) ($manifest['target_version'] ?? '');
                    $msg = $available
                        ? ('Update verfügbar: ' . $target)
                        : ('Kein Update zugewiesen. Aktuell ' . self::currentAppVersion() . ($target !== '' ? ', Ziel ' . $target : '') . '.');
                    $log[] = $msg;
                    self::storeLast($manifest, $msg, true);
                    self::appendLog($log);
                    return ['success' => true, 'message' => $msg, 'manifest' => $manifest, 'log' => $log];
                } catch (Throwable $e) {
                    if (!$retried && self::isAuthError($e->getMessage())) {
                        $retried = true;
                        if (class_exists('Settings')) {
                            Settings::set(self::SETTING_TOKEN, '');
                        }
                        continue;
                    }
                    throw $e;
                }
            }
        } catch (Throwable $e) {
            $log[] = $e->getMessage();
            self::storeLast([], $e->getMessage(), false);
            self::appendLog($log);
            return ['success' => false, 'message' => $e->getMessage(), 'log' => $log];
        }
    }

    /**
     * @return array{success:bool,message:string,log?:list<string>}
     */
    public static function apply(bool $confirmUnsigned = false, bool $confirmNoBackup = false): array
    {
        $log = [];
        $tmpFile = '';
        try {
            @set_time_limit(0);
            $checked = self::check(true);
            if (empty($checked['success']) || empty($checked['manifest']['update_available'])) {
                return [
                    'success' => false,
                    'message' => (string) ($checked['message'] ?? 'Kein Update zum Einspielen.'),
                    'log' => $checked['log'] ?? $log,
                ];
            }
            $manifest = $checked['manifest'];
            $log = $checked['log'] ?? [];
            $sha = strtolower((string) ($manifest['sha256'] ?? ''));
            if (!preg_match('/^[a-f0-9]{64}$/', $sha)) {
                throw new RuntimeException('Manifest ohne gültigen SHA-256 – Abbruch.');
            }
            $sig = trim((string) ($manifest['signature'] ?? ''));
            $pubkey = self::hubPublicKey();
            if ($pubkey !== '') {
                if ($sig === '' || !self::verifySignature($sha, $sig, $pubkey)) {
                    throw new RuntimeException('Signatur ungültig oder fehlt. Unsignierte Pakete werden nicht stillschweigend eingespielt.');
                }
                $log[] = 'Signatur geprüft.';
            } elseif ($sig === '' && !$confirmUnsigned) {
                throw new RuntimeException('Paket ist unsigniert. Bitte bestätigen Sie ausdrücklich „Unsigniert einspielen“ oder hinterlegen Sie den öffentlichen Schlüssel.');
            } elseif ($sig !== '' && $pubkey === '') {
                $log[] = 'Signatur im Manifest vorhanden, aber kein öffentlicher Schlüssel hinterlegt – nur Hash-Prüfung.';
                if (!$confirmUnsigned) {
                    throw new RuntimeException('Ohne öffentlichen Schlüssel keine Signaturprüfung. Bitte Schlüssel eintragen oder unsigniert bestätigen.');
                }
            }

            $backupOk = self::hasLocalBackup();
            if (!$backupOk && !$confirmNoBackup) {
                throw new RuntimeException('Kein System-Backup gefunden. Bitte zuerst unter Verwaltung → Einstellungen → System-Backup eine Kopie erstellen – oder ausdrücklich ohne Backup fortfahren.');
            }
            if ($backupOk) {
                $log[] = 'Lokales System-Backup vorhanden (Rollback möglich).';
            } else {
                $log[] = 'Hinweis: Einspielen ohne vorhandenes Backup.';
            }

            $url = (string) ($manifest['package_url'] ?? '');
            if ($url === '') {
                throw new RuntimeException('Keine Download-URL im Manifest.');
            }
            self::assertAllowedUrl($url, true);
            $tmpFile = self::tmpDir() . '/pkg_' . bin2hex(random_bytes(6)) . '.zip';
            $log[] = 'Lade Paket…';
            self::downloadToFile($url, $tmpFile);
            $got = hash_file('sha256', $tmpFile);
            if (!is_string($got) || !hash_equals($sha, $got)) {
                throw new RuntimeException('SHA-256 stimmt nicht. Paket verworfen.');
            }
            $log[] = 'Hash geprüft.';

            $applied = UpdateService::applyUploadedZip($tmpFile, basename($tmpFile));
            $log = array_merge($log, $applied['log'] ?? []);
            if (empty($applied['success'])) {
                throw new RuntimeException((string) ($applied['message'] ?? 'Einspielen fehlgeschlagen.'));
            }

            if (function_exists('opcache_reset')) {
                @opcache_reset();
            }
            try {
                Database::getInstance()->updateDatabase();
                $log[] = 'Datenbank-Auto-Update ausgeführt (bereits geladene Klassen). Ein erneuter Seitenaufruf lädt neue Schema-Migrationen.';
            } catch (Throwable $e) {
                $log[] = 'DB-Update-Hinweis: ' . $e->getMessage();
            }

            $ver = self::versionFromDisk();
            if ($ver === '') {
                $ver = (string) ($manifest['target_version'] ?? '');
            }
            if ($ver !== '' && class_exists('Settings')) {
                Settings::set('system_update_version', $ver);
            }
            self::heartbeatApplied($ver);
            $log[] = 'Neue Version ' . ($ver !== '' ? $ver : '?') . ' an den Update-Hub gemeldet.';
            self::storeLast(
                [
                    'update_available' => false,
                    'target_version' => $ver,
                    'changelog' => (string) ($manifest['changelog'] ?? ''),
                ],
                'Update eingespielt: ' . ($ver !== '' ? $ver : 'ok'),
                true
            );
            self::appendLog($log);
            if (class_exists('AuditLog')) {
                AuditLog::record(AuditLog::UPDATE, 'system_update', $ver, [], ['module' => 'updates']);
            }
            return [
                'success' => true,
                'message' => (string) ($applied['message'] ?? 'Update eingespielt.'),
                'log' => $log,
            ];
        } catch (Throwable $e) {
            $log[] = $e->getMessage();
            self::heartbeatError($e->getMessage());
            self::appendLog($log);
            return ['success' => false, 'message' => $e->getMessage(), 'log' => $log];
        } finally {
            if ($tmpFile !== '' && is_file($tmpFile)) {
                @unlink($tmpFile);
            }
        }
    }

    /**
     * @return array{success:bool,message:string}
     */
    public static function rollback(): array
    {
        if (!class_exists('SystemBackupService')) {
            $svc = dirname(__DIR__) . '/modules/settings/system_backup_service.class.php';
            if (is_file($svc)) {
                require_once dirname(__DIR__) . '/modules/settings/backup_settings.class.php';
                require_once $svc;
            }
        }
        if (!class_exists('SystemBackupService')) {
            return ['success' => false, 'message' => 'SystemBackup ist nicht verfügbar. Bitte zuerst ein Backup anlegen.'];
        }
        $list = SystemBackupService::listLocalBackups();
        if ($list === []) {
            return ['success' => false, 'message' => 'Kein Backup-ZIP vorhanden. Zuerst unter Verwaltung → Einstellungen → System-Backup eine Sicherheitskopie erstellen.'];
        }
        $path = (string) ($list[0]['path'] ?? '');
        $result = SystemBackupService::restoreFromZip($path);
        $ok = !empty($result['ok']);
        return [
            'success' => $ok,
            'message' => (string) ($result['message'] ?? ($ok ? 'Rollback ausgeführt.' : 'Rollback fehlgeschlagen.')),
        ];
    }

    public static function lastCheck(): array
    {
        if (!class_exists('Settings')) {
            return [];
        }
        $raw = (string) Settings::get(self::SETTING_LAST, '');
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }

    public static function lastLog(): string
    {
        return class_exists('Settings') ? (string) Settings::get(self::SETTING_LOG, '') : '';
    }

    public static function maybeAutoApply(): void
    {
        if (!class_exists('Settings') || Settings::get(self::SETTING_AUTO, '0') !== '1') {
            return;
        }
        $last = (int) Settings::get('update_last_auto_ts', '0');
        if ($last > 0 && (time() - $last) < self::STALE_AUTO_SECONDS) {
            return;
        }
        $lockPath = self::tmpDir() . '/auto.lock';
        $fh = @fopen($lockPath, 'c');
        if ($fh === false || !flock($fh, LOCK_EX | LOCK_NB)) {
            if (is_resource($fh)) {
                fclose($fh);
            }
            return;
        }
        try {
            Settings::set('update_last_auto_ts', (string) time());
            $checked = self::check(true);
            if (empty($checked['success']) || empty($checked['manifest']['update_available'])) {
                return;
            }
            $pubkey = self::hubPublicKey();
            $sig = trim((string) ($checked['manifest']['signature'] ?? ''));
            if ($pubkey === '' || $sig === '') {
                return;
            }
            if (!self::hasLocalBackup()) {
                return;
            }
            self::apply(false, false);
        } finally {
            flock($fh, LOCK_UN);
            fclose($fh);
        }
    }

    public static function hasLocalBackup(): bool
    {
        if (!class_exists('SystemBackupService')) {
            $svc = dirname(__DIR__) . '/modules/settings/system_backup_service.class.php';
            if (is_file($svc)) {
                require_once dirname(__DIR__) . '/modules/settings/backup_settings.class.php';
                require_once $svc;
            }
        }
        if (!class_exists('SystemBackupService')) {
            return false;
        }
        return SystemBackupService::listLocalBackups() !== [];
    }

    /** @return array<string,string> */
    private static function clientPayload(): array
    {
        $creds = self::credentials();
        return [
            'instance_id' => $creds['instance_id'],
            'base_url' => self::publicBaseUrl(),
            'current_version' => self::currentAppVersion(),
            'php_version' => PHP_VERSION,
            'os_info' => PHP_OS . ' ' . php_uname('s'),
        ];
    }

    private static function heartbeatApplied(string $version): void
    {
        try {
            $payload = self::clientPayload();
            if ($version !== '') {
                $payload['current_version'] = $version;
            }
            $payload['last_error'] = '';
            $payload['applied'] = '1';
            self::postJson(self::apiBase() . '/update_heartbeat.php', $payload);
        } catch (Throwable $e) {
            // Heartbeat darf Apply nicht blockieren
        }
    }

    private static function heartbeatError(string $message): void
    {
        try {
            $payload = self::clientPayload();
            if (preg_match('/(?i)(pass|token|secret|key|pwd)/', $message)) {
                $message = 'Fehler (Details unterdrückt).';
            }
            $payload['last_error'] = substr($message, 0, 400);
            self::postJson(self::apiBase() . '/update_heartbeat.php', $payload);
        } catch (Throwable $e) {
            // Heartbeat darf Apply nicht blockieren
        }
    }

    /** @param array<string,mixed> $last */
    private static function syncPersistedNotice(array $last): void
    {
        $current = self::currentAppVersion();
        $target = trim((string) ($last['target_version'] ?? ''));
        $available = !empty($last['ok']) && !empty($last['update_available'])
            && $target !== '' && version_compare($current, $target, '<');
        if ($available) {
            self::persistNotice($target, true, (string) ($last['changelog'] ?? ''));
            return;
        }
        self::clearPersistedNotice();
    }

    private static function persistNotice(string $target, bool $available, string $changelog = ''): void
    {
        if (!class_exists('Settings')) {
            return;
        }
        Settings::set(self::SETTING_AVAILABLE, $available ? '1' : '0');
        Settings::set(self::SETTING_TARGET, $target);
        unset($changelog);
    }

    private static function clearPersistedNotice(): void
    {
        if (!class_exists('Settings')) {
            return;
        }
        Settings::set(self::SETTING_AVAILABLE, '0');
    }

    private static function storeLast(array $manifest, string $message, bool $ok): void
    {
        if (!class_exists('Settings')) {
            return;
        }
        $current = self::currentAppVersion();
        $target = trim((string) ($manifest['target_version'] ?? ''));
        $available = $ok && !empty($manifest['update_available'])
            && $target !== '' && version_compare($current, $target, '<');
        $safe = [
            'at' => date('c'),
            'ok' => $ok,
            'message' => $message,
            'update_available' => $available,
            'target_version' => $manifest['target_version'] ?? null,
            'changelog' => $manifest['changelog'] ?? '',
            'force' => !empty($manifest['force']),
            'sha256' => $manifest['sha256'] ?? null,
            'current_version' => $current,
        ];
        Settings::set(self::SETTING_LAST, json_encode($safe, JSON_UNESCAPED_UNICODE));
        if ($available) {
            self::persistNotice($target, true);
        } else {
            self::clearPersistedNotice();
        }
    }

    /** @param list<string> $log */
    private static function appendLog(array $log): void
    {
        if (!class_exists('Settings') || $log === []) {
            return;
        }
        Settings::set(self::SETTING_LOG, implode("\n", array_slice($log, -80)));
    }

    private static function verifySignature(string $sha256Hex, string $signatureB64, string $publicKey): bool
    {
        $sig = base64_decode($signatureB64, true);
        if ($sig === false || $sig === '') {
            return false;
        }
        $msg = hex2bin($sha256Hex);
        if ($msg === false) {
            return false;
        }
        $key = trim($publicKey);
        $raw = base64_decode($key, true);
        $edLen = defined('SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES') ? (int) SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES : 32;
        if ($raw !== false && strlen($raw) === $edLen && function_exists('sodium_crypto_sign_verify_detached')) {
            return sodium_crypto_sign_verify_detached($sig, $msg, $raw);
        }
        if (str_contains($key, 'BEGIN PUBLIC KEY') && function_exists('openssl_verify')) {
            $ok = openssl_verify($msg, $sig, $key, OPENSSL_ALGO_SHA256);
            return $ok === 1;
        }
        return false;
    }

    /**
     * @param array<string,mixed> $payload
     * @return array<string,mixed>
     */
    private static function postJson(string $url, array $payload): array
    {
        self::assertAllowedUrl($url);
        $token = self::credentials()['token'];
        $body = json_encode($payload, JSON_UNESCAPED_UNICODE);
        $raw = self::http($url, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'X-MD-Instance-Token: ' . $token,
            ],
        ]);
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            throw new RuntimeException('Updateserver lieferte kein JSON.');
        }
        if (($decoded['status'] ?? '') === 'error') {
            throw new RuntimeException((string) ($decoded['message'] ?? 'Updateserver-Fehler.'));
        }
        return $decoded;
    }

    /**
     * @param array<string,mixed> $payload
     * @return array<string,mixed>
     */
    private static function getJson(string $url, string $token, array $payload): array
    {
        self::assertAllowedUrl($url);
        $raw = self::http($url, [
            CURLOPT_HTTPGET => true,
            CURLOPT_HTTPHEADER => [
                'Accept: application/json',
                'X-MD-Instance-Token: ' . $token,
            ],
        ]);
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return self::postJson(preg_replace('#\?.*$#', '', $url) ?: $url, $payload);
        }
        if (($decoded['status'] ?? '') === 'error') {
            throw new RuntimeException((string) ($decoded['message'] ?? 'Updateserver-Fehler.'));
        }
        return $decoded;
    }

    private static function downloadToFile(string $url, string $dest): void
    {
        $token = self::credentials()['token'];
        $fp = fopen($dest, 'wb');
        if ($fp === false) {
            throw new RuntimeException('Temporärdatei nicht schreibbar (uploads/updates/tmp).');
        }
        try {
            self::http($url, [
                CURLOPT_FILE => $fp,
                CURLOPT_HTTPHEADER => ['X-MD-Instance-Token: ' . $token],
                CURLOPT_TIMEOUT => 180,
            ], true);
        } finally {
            fclose($fp);
        }
        $size = is_file($dest) ? (int) filesize($dest) : 0;
        if ($size < 22) {
            throw new RuntimeException('Download leer oder zu klein.');
        }
        if ($size > self::MAX_PACKAGE_BYTES) {
            @unlink($dest);
            throw new RuntimeException('Paket überschreitet die Maximalgröße.');
        }
    }

    /**
     * @param array<int,mixed> $opts
     */
    private static function http(string $url, array $opts, bool $binary = false): string
    {
        if (!function_exists('curl_init')) {
            throw new RuntimeException('cURL ist nicht verfügbar. Ohne Internetzugang der Instanz sind Fern-Updates nicht möglich.');
        }
        $candidates = [$url];
        $asHttp = preg_replace('#^https:#i', 'http:', $url);
        $asHttps = preg_replace('#^http:#i', 'https:', $url);
        if (is_string($asHttps) && $asHttps !== $url) {
            array_unshift($candidates, $asHttps);
        }
        if (is_string($asHttp) && $asHttp !== $url) {
            $candidates[] = $asHttp;
        }
        $last = 'keine Antwort';
        foreach (array_unique($candidates) as $try) {
            try {
                self::assertAllowedUrl($try, str_contains($try, 'download'));
            } catch (Throwable $e) {
                continue;
            }
            $curl = curl_init($try);
            $base = [
                CURLOPT_RETURNTRANSFER => !$binary,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS => 3,
                CURLOPT_CONNECTTIMEOUT => 12,
                CURLOPT_TIMEOUT => 45,
            ];
            if (defined('CURLPROTO_HTTP') && defined('CURLPROTO_HTTPS')) {
                $base[CURLOPT_PROTOCOLS] = CURLPROTO_HTTP | CURLPROTO_HTTPS;
            }
            curl_setopt_array($curl, $base + $opts);
            $out = curl_exec($curl);
            $err = curl_error($curl);
            $code = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
            $final = (string) curl_getinfo($curl, CURLINFO_EFFECTIVE_URL);
            unset($curl);
            if ($final !== '') {
                try {
                    self::assertAllowedUrl($final, str_contains($final, 'download'));
                } catch (Throwable $e) {
                    $last = 'Weiterleitung auf nicht erlaubten Host.';
                    continue;
                }
            }
            if ($err !== '') {
                $last = $err;
                continue;
            }
            if ($code >= 400) {
                $last = 'HTTP ' . $code;
                if (!$binary && is_string($out) && $out !== '') {
                    $j = json_decode($out, true);
                    if (is_array($j) && !empty($j['message'])) {
                        $last = (string) $j['message'];
                    }
                }
                continue;
            }
            if ($binary) {
                return '';
            }
            return is_string($out) ? $out : '';
        }
        throw new RuntimeException('Updateserver nicht erreichbar: ' . $last);
    }
}
