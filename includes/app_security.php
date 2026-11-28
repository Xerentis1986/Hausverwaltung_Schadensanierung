<?php
/**
 * Anwendungssicherheit: Sitzungs-Timeout, Passwortregeln, IP-Freigabe (Admin-UI).
 * Keine Perimeter-WAF. Netzwerksicherheit am Perimeter liegt im Verantwortungsbereich des Hosters.
 */
declare(strict_types=1);

require_once __DIR__ . '/../modules/settings/settings.class.php';

class AppSecurity
{
    public static function sessionTimeoutMinutes(): int
    {
        return max(0, min(10080, (int) Settings::get('security_session_timeout_minutes', '120')));
    }

    public static function passwordMinLength(): int
    {
        return max(6, min(128, (int) Settings::get('security_password_min_length', '8')));
    }

    public static function passwordRequireUpper(): bool
    {
        return Settings::get('security_password_require_upper', '0') === '1';
    }

    public static function passwordRequireLower(): bool
    {
        return Settings::get('security_password_require_lower', '0') === '1';
    }

    public static function passwordRequireDigit(): bool
    {
        return Settings::get('security_password_require_digit', '0') === '1';
    }

    public static function passwordRequireSpecial(): bool
    {
        return Settings::get('security_password_require_special', '0') === '1';
    }

    public static function passwordHint(): string
    {
        $parts = ['mindestens ' . self::passwordMinLength() . ' Zeichen'];
        if (self::passwordRequireUpper()) {
            $parts[] = 'Großbuchstabe';
        }
        if (self::passwordRequireLower()) {
            $parts[] = 'Kleinbuchstabe';
        }
        if (self::passwordRequireDigit()) {
            $parts[] = 'Ziffer';
        }
        if (self::passwordRequireSpecial()) {
            $parts[] = 'Sonderzeichen';
        }
        return implode(', ', $parts);
    }

    /**
     * @return array{ok:bool,message?:string}
     */
    public static function validatePassword(string $password): array
    {
        $len = strlen($password);
        $min = self::passwordMinLength();
        if ($len < $min) {
            return ['ok' => false, 'message' => 'Passwort: mindestens ' . $min . ' Zeichen.'];
        }
        if ($len > 128) {
            return ['ok' => false, 'message' => 'Passwort ist zu lang.'];
        }
        if (self::passwordRequireUpper() && !preg_match('/[A-ZÄÖÜ]/u', $password)) {
            return ['ok' => false, 'message' => 'Passwort braucht mindestens einen Großbuchstaben.'];
        }
        if (self::passwordRequireLower() && !preg_match('/[a-zäöüß]/u', $password)) {
            return ['ok' => false, 'message' => 'Passwort braucht mindestens einen Kleinbuchstaben.'];
        }
        if (self::passwordRequireDigit() && !preg_match('/\d/', $password)) {
            return ['ok' => false, 'message' => 'Passwort braucht mindestens eine Ziffer.'];
        }
        if (self::passwordRequireSpecial() && !preg_match('/[^A-Za-z0-9ÄÖÜäöüß]/u', $password)) {
            return ['ok' => false, 'message' => 'Passwort braucht mindestens ein Sonderzeichen.'];
        }
        return ['ok' => true];
    }

    /** @return list<string> */
    public static function adminIpAllowlist(): array
    {
        $raw = trim((string) Settings::get('security_admin_ip_allowlist', ''));
        if ($raw === '') {
            return [];
        }
        $parts = preg_split('/[\s,;]+/', $raw) ?: [];
        $out = [];
        foreach ($parts as $p) {
            $p = trim($p);
            if ($p !== '') {
                $out[] = $p;
            }
        }
        return $out;
    }

    public static function clientIp(): string
    {
        foreach (['HTTP_CF_CONNECTING_IP', 'HTTP_X_REAL_IP', 'REMOTE_ADDR'] as $key) {
            $raw = trim((string) ($_SERVER[$key] ?? ''));
            if ($raw !== '') {
                if (strpos($raw, ',') !== false) {
                    $raw = trim(explode(',', $raw)[0]);
                }
                return $raw;
            }
        }
        return '';
    }

    public static function ipMatchesAllowlist(string $ip, array $list): bool
    {
        if ($list === []) {
            return true;
        }
        if ($ip === '') {
            return false;
        }
        foreach ($list as $entry) {
            if (self::ipMatchesEntry($ip, $entry)) {
                return true;
            }
        }
        return false;
    }

    public static function ipMatchesEntry(string $ip, string $entry): bool
    {
        $entry = trim($entry);
        if ($entry === '') {
            return false;
        }
        if (strpos($entry, '/') === false) {
            return strcasecmp($ip, $entry) === 0;
        }
        [$subnet, $bits] = explode('/', $entry, 2);
        $bits = (int) $bits;
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)
            && filter_var($subnet, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)
        ) {
            $mask = $bits === 0 ? 0 : (~0 << (32 - min(32, $bits))) & 0xFFFFFFFF;
            return ((ip2long($ip) & $mask) === (ip2long($subnet) & $mask));
        }
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)
            && filter_var($subnet, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)
        ) {
            $ipBin = inet_pton($ip);
            $subBin = inet_pton($subnet);
            if ($ipBin === false || $subBin === false) {
                return false;
            }
            $bits = max(0, min(128, $bits));
            $bytes = intdiv($bits, 8);
            $remain = $bits % 8;
            if ($bytes > 0 && substr($ipBin, 0, $bytes) !== substr($subBin, 0, $bytes)) {
                return false;
            }
            if ($remain === 0) {
                return true;
            }
            $mask = (~((1 << (8 - $remain)) - 1)) & 0xFF;
            return (ord($ipBin[$bytes]) & $mask) === (ord($subBin[$bytes]) & $mask);
        }
        return false;
    }

    /**
     * Admin-Oberfläche von dieser IP gesperrt? Masteruser nie.
     */
    public static function shouldBlockAdminUser(?array $user): bool
    {
        if (!$user || !is_array($user)) {
            return false;
        }
        if (class_exists('Auth') && Auth::isMasterAccount($user)) {
            return false;
        }
        $role = (string) ($user['role'] ?? '');
        if ($role !== 'admin' && empty($user['is_master'])) {
            return false;
        }
        $list = self::adminIpAllowlist();
        if ($list === []) {
            return false;
        }
        return !self::ipMatchesAllowlist(self::clientIp(), $list);
    }

    public static function adminIpBlockedMessage(): string
    {
        return 'Die Administration ist von dieser Netzwerkadresse nicht freigegeben. '
            . 'Bitte über eine freigegebene Adresse anmelden. Der Masteruser bleibt erreichbar.';
    }

    /**
     * Sitzung nach Inaktivität beenden.
     */
    public static function enforceSessionTimeout(): void
    {
        $minutes = self::sessionTimeoutMinutes();
        if ($minutes <= 0 || session_status() !== PHP_SESSION_ACTIVE) {
            return;
        }
        if (empty($_SESSION['user_id'])) {
            return;
        }
        $last = (int) ($_SESSION['last_activity'] ?? ($_SESSION['login_at'] ?? time()));
        if ((time() - $last) > ($minutes * 60)) {
            $loginQs = (isset($_GET['demo']) && (string) $_GET['demo'] !== '' && (string) $_GET['demo'] !== '0')
                ? '?timeout=1&demo=1'
                : '?timeout=1';
            if (class_exists('Auth')) {
                Auth::logout();
            } else {
                session_destroy();
            }
            $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
            $root = preg_match('#^(.*?)/modules/#', $script, $m)
                ? $m[1]
                : rtrim(str_replace('\\', '/', dirname($script)), '/');
            if ($root === '' || $root === '.' || basename($script) === 'login.php') {
                header('Location: login.php' . $loginQs);
            } else {
                header('Location: ' . preg_replace('#/+#', '/', $root . '/login.php') . $loginQs);
            }
            exit;
        }
        $_SESSION['last_activity'] = time();
        $seconds = $minutes * 60;
        @ini_set('session.gc_maxlifetime', (string) $seconds);
    }

    public static function enforceAdminIp(): void
    {
        if (!class_exists('Auth') || !Auth::isLoggedIn()) {
            return;
        }
        $user = Auth::getCurrentUser();
        if (!self::shouldBlockAdminUser($user)) {
            return;
        }
        $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
        $base = basename($script);
        if (in_array($base, ['logout.php', 'login.php'], true)) {
            return;
        }
        Auth::logout();
        $root = preg_match('#^(.*?)/modules/#', $script, $m)
            ? $m[1]
            : rtrim(str_replace('\\', '/', dirname($script)), '/');
        $msg = rawurlencode(self::adminIpBlockedMessage());
        if ($root === '' || $root === '.') {
            header('Location: login.php?error=' . $msg);
        } else {
            header('Location: ' . preg_replace('#/+#', '/', $root . '/login.php') . '?error=' . $msg);
        }
        exit;
    }

    /**
     * @param array<string,mixed> $post
     */
    public static function saveFromPost(array $post): void
    {
        Settings::set('security_session_timeout_minutes', (string) max(0, min(10080, (int) ($post['security_session_timeout_minutes'] ?? 120))));
        Settings::set('security_password_min_length', (string) max(6, min(128, (int) ($post['security_password_min_length'] ?? 8))));
        Settings::set('security_password_require_upper', !empty($post['security_password_require_upper']) ? '1' : '0');
        Settings::set('security_password_require_lower', !empty($post['security_password_require_lower']) ? '1' : '0');
        Settings::set('security_password_require_digit', !empty($post['security_password_require_digit']) ? '1' : '0');
        Settings::set('security_password_require_special', !empty($post['security_password_require_special']) ? '1' : '0');
        Settings::set('security_admin_ip_allowlist', trim((string) ($post['security_admin_ip_allowlist'] ?? '')));
        Settings::set('security_login_alert_email', trim((string) ($post['security_login_alert_email'] ?? '')));
        Settings::set('security_login_alert_threshold', (string) max(3, min(20, (int) ($post['security_login_alert_threshold'] ?? 5))));
        Settings::set('mfa_required_global', !empty($post['mfa_required_global']) ? '1' : '0');
    }

    /** @return array<string,mixed> */
    public static function formValues(): array
    {
        return [
            'session_timeout_minutes' => self::sessionTimeoutMinutes(),
            'password_min_length' => self::passwordMinLength(),
            'password_require_upper' => self::passwordRequireUpper(),
            'password_require_lower' => self::passwordRequireLower(),
            'password_require_digit' => self::passwordRequireDigit(),
            'password_require_special' => self::passwordRequireSpecial(),
            'admin_ip_allowlist' => (string) Settings::get('security_admin_ip_allowlist', ''),
            'login_alert_email' => (string) Settings::get('security_login_alert_email', ''),
            'login_alert_threshold' => max(3, min(20, (int) Settings::get('security_login_alert_threshold', '5'))),
            'mfa_required_global' => Settings::get('mfa_required_global', '0') === '1',
        ];
    }
}
