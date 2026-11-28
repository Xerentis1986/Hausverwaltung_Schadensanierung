<?php
/**
 * Aktivitätsprotokoll für den Master-Benutzer.
 * Speichert Logins, Seitenaufrufe und Formularaktionen inkl. IP/Gerät.
 * Keine Passwörter, Tokens oder API-Schlüssel.
 */
declare(strict_types=1);

class UserActivity
{
    private const SENSITIVE = [
        'password', 'password_hash', 'old_password', 'new_password', 'pass', 'passwd',
        'token', 'session_token', 'api_key', 'apikey', 'secret', 'authorization',
        'credit_card', 'card_number', 'cvv', 'cvc', 'iban',
    ];

    private static ?bool $ready = null;
    private static bool $logging = false;

    public static function tableSql(): string
    {
        return "CREATE TABLE IF NOT EXISTS user_activity_log (
            id BIGINT AUTO_INCREMENT PRIMARY KEY,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            event_type VARCHAR(40) NOT NULL,
            user_id INT NULL,
            username VARCHAR(100) NULL,
            display_name VARCHAR(160) NULL,
            role VARCHAR(40) NULL,
            is_master TINYINT(1) NOT NULL DEFAULT 0,
            data_mode VARCHAR(10) NULL,
            ip VARCHAR(64) NULL,
            forwarded_for VARCHAR(255) NULL,
            user_agent VARCHAR(500) NULL,
            device VARCHAR(20) NULL,
            accept_language VARCHAR(120) NULL,
            method VARCHAR(10) NULL,
            module_key VARCHAR(80) NULL,
            script_name VARCHAR(180) NULL,
            request_uri VARCHAR(500) NULL,
            query_string VARCHAR(500) NULL,
            referer VARCHAR(500) NULL,
            session_hash VARCHAR(64) NULL,
            is_ajax TINYINT(1) NOT NULL DEFAULT 0,
            https TINYINT(1) NOT NULL DEFAULT 0,
            status VARCHAR(20) NULL,
            details_json MEDIUMTEXT NULL,
            INDEX idx_ual_created (created_at),
            INDEX idx_ual_user (user_id, created_at),
            INDEX idx_ual_ip (ip, created_at),
            INDEX idx_ual_event (event_type, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    }

    public static function isReady(): bool
    {
        if (self::$ready !== null) {
            return self::$ready;
        }
        try {
            if (!function_exists('db')) {
                self::$ready = false;
                return false;
            }
            if (!db()->tableExists('user_activity_log')) {
                db()->query(self::tableSql());
            }
            self::$ready = db()->tableExists('user_activity_log');
        } catch (Throwable $e) {
            error_log('UserActivity Schema: ' . $e->getMessage());
            self::$ready = false;
        }
        return self::$ready;
    }

    public static function logEvent(string $eventType, array $override = []): void
    {
        if (self::$logging || !self::isReady()) {
            return;
        }
        self::$logging = true;
        try {
            $row = array_merge(self::collectContext(), $override);
            $row['event_type'] = substr($eventType, 0, 40);
            if (self::shouldSkip((string) $row['event_type'], $row)) {
                return;
            }
            if (self::isDuplicate((string) $row['event_type'], $row)) {
                return;
            }
            $details = $row['details'] ?? null;
            unset($row['details']);
            if (is_array($details)) {
                $row['details_json'] = json_encode(self::sanitize($details), JSON_UNESCAPED_UNICODE);
            }
            $allowed = [
                'event_type', 'user_id', 'username', 'display_name', 'role', 'is_master',
                'data_mode', 'ip', 'forwarded_for', 'user_agent', 'device', 'accept_language',
                'method', 'module_key', 'script_name', 'request_uri', 'query_string', 'referer',
                'session_hash', 'is_ajax', 'https', 'status', 'details_json',
            ];
            $insert = [];
            foreach ($allowed as $key) {
                if (array_key_exists($key, $row)) {
                    $insert[$key] = $row[$key];
                }
            }
            db()->insert('user_activity_log', $insert);
            if (mt_rand(1, 40) === 1) {
                self::prune(90);
            }
        } catch (Throwable $e) {
            error_log('UserActivity log: ' . $e->getMessage());
        } finally {
            self::$logging = false;
        }
    }

    public static function logCurrentRequest(): void
    {
        $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        $type = $method === 'GET' ? 'page_view' : 'form_post';
        $details = [
            'get' => self::sanitize($_GET),
            'post' => self::sanitize($_POST),
            'post_keys' => array_keys(is_array($_POST) ? $_POST : []),
        ];
        self::logEvent($type, [
            'status' => 'ok',
            'details' => $details,
        ]);
    }

    public static function prune(int $days = 90): int
    {
        if (!self::isReady()) {
            return 0;
        }
        $days = max(7, min(730, $days));
        $stmt = db()->query(
            'DELETE FROM user_activity_log WHERE created_at < DATE_SUB(NOW(), INTERVAL ? DAY)',
            [$days]
        );
        return (int) $stmt->rowCount();
    }

    /**
     * @return array<string,mixed>
     */
    public static function collectContext(): array
    {
        $user = null;
        if (class_exists('Auth') && Auth::isLoggedIn()) {
            $user = Auth::getCurrentUser();
        }
        $ip = self::clientIp();
        $ua = substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 500);
        $uri = substr((string) ($_SERVER['REQUEST_URI'] ?? ''), 0, 500);
        $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
        $sessionId = session_status() === PHP_SESSION_ACTIVE ? (string) session_id() : '';

        return [
            'user_id' => is_array($user) ? (int) ($user['id'] ?? 0) ?: null : null,
            'username' => is_array($user) ? (string) ($user['username'] ?? ($_SESSION['username'] ?? '')) : (string) ($_SESSION['username'] ?? ''),
            'display_name' => is_array($user) ? trim((string) ($user['first_name'] ?? '') . ' ' . (string) ($user['last_name'] ?? '')) : '',
            'role' => is_array($user) ? (string) ($user['role'] ?? ($_SESSION['role'] ?? '')) : (string) ($_SESSION['role'] ?? ''),
            'is_master' => (class_exists('Auth') && Auth::isMasterUser($user)) ? 1 : 0,
            'data_mode' => function_exists('getDatabaseMode') ? getDatabaseMode() : (string) ($_SESSION['data_mode'] ?? ''),
            'ip' => $ip,
            'forwarded_for' => substr((string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ''), 0, 255),
            'user_agent' => $ua,
            'device' => self::deviceFromUa($ua),
            'accept_language' => substr((string) ($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? ''), 0, 120),
            'method' => substr(strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')), 0, 10),
            'module_key' => self::moduleFromScript($script),
            'script_name' => substr(basename($script), 0, 180),
            'request_uri' => $uri,
            'query_string' => substr(self::sanitizeQuery((string) ($_SERVER['QUERY_STRING'] ?? '')), 0, 500),
            'referer' => substr((string) ($_SERVER['HTTP_REFERER'] ?? ''), 0, 500),
            'session_hash' => $sessionId !== '' ? hash('sha256', $sessionId) : null,
            'is_ajax' => self::isAjax() ? 1 : 0,
            'https' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 1 : 0,
        ];
    }

    public static function clientIp(): string
    {
        foreach (['HTTP_CF_CONNECTING_IP', 'HTTP_X_REAL_IP', 'REMOTE_ADDR'] as $key) {
            $raw = trim((string) ($_SERVER[$key] ?? ''));
            if ($raw !== '') {
                return substr($raw, 0, 64);
            }
        }
        return '';
    }

    /**
     * @param array<string,mixed> $filters
     * @return array{items:list<array<string,mixed>>,total:int}
     */
    public static function search(array $filters, int $limit = 80, int $offset = 0): array
    {
        if (!self::isReady()) {
            return ['items' => [], 'total' => 0];
        }
        $where = '1=1';
        $params = [];
        if (!empty($filters['user_id'])) {
            $where .= ' AND user_id = ?';
            $params[] = (int) $filters['user_id'];
        }
        if (!empty($filters['ip'])) {
            $where .= ' AND (ip LIKE ? OR forwarded_for LIKE ?)';
            $like = '%' . $filters['ip'] . '%';
            $params[] = $like;
            $params[] = $like;
        }
        if (!empty($filters['event_type'])) {
            $where .= ' AND event_type = ?';
            $params[] = (string) $filters['event_type'];
        }
        if (!empty($filters['q'])) {
            $where .= ' AND (username LIKE ? OR display_name LIKE ? OR request_uri LIKE ? OR script_name LIKE ? OR user_agent LIKE ? OR module_key LIKE ?)';
            $like = '%' . $filters['q'] . '%';
            for ($i = 0; $i < 6; $i++) {
                $params[] = $like;
            }
        }
        if (!empty($filters['from'])) {
            $where .= ' AND created_at >= ?';
            $params[] = $filters['from'] . ' 00:00:00';
        }
        if (!empty($filters['to'])) {
            $where .= ' AND created_at <= ?';
            $params[] = $filters['to'] . ' 23:59:59';
        }
        if (!empty($filters['hide_master'])) {
            $where .= ' AND is_master = 0';
        }

        $count = db()->fetchOne("SELECT COUNT(*) AS n FROM user_activity_log WHERE $where", $params);
        $limit = max(1, min(200, $limit));
        $offset = max(0, $offset);
        $items = db()->fetchAll(
            "SELECT * FROM user_activity_log WHERE $where ORDER BY created_at DESC, id DESC LIMIT $limit OFFSET $offset",
            $params
        );
        return ['items' => $items ?: [], 'total' => (int) ($count['n'] ?? 0)];
    }

    /** @return array<string,int|string> */
    public static function stats(int $hours = 24): array
    {
        if (!self::isReady()) {
            return ['events' => 0, 'users' => 0, 'ips' => 0, 'failed' => 0, 'logins' => 0];
        }
        $since = date('Y-m-d H:i:s', time() - ($hours * 3600));
        $row = db()->fetchOne(
            "SELECT
                COUNT(*) AS events,
                COUNT(DISTINCT user_id) AS users,
                COUNT(DISTINCT ip) AS ips,
                SUM(event_type = 'login_failed') AS failed,
                SUM(event_type IN ('login','login_demo','login_api')) AS logins
             FROM user_activity_log WHERE created_at >= ?",
            [$since]
        );
        return [
            'events' => (int) ($row['events'] ?? 0),
            'users' => (int) ($row['users'] ?? 0),
            'ips' => (int) ($row['ips'] ?? 0),
            'failed' => (int) ($row['failed'] ?? 0),
            'logins' => (int) ($row['logins'] ?? 0),
        ];
    }

    /** @return list<array<string,mixed>> */
    public static function online(int $minutes = 8): array
    {
        if (!self::isReady()) {
            return [];
        }
        return db()->fetchAll(
            "SELECT user_id, username, display_name, role, ip, device, MAX(created_at) AS last_seen,
                    SUBSTRING_INDEX(GROUP_CONCAT(request_uri ORDER BY created_at DESC SEPARATOR '||'), '||', 1) AS last_uri
             FROM user_activity_log
             WHERE created_at >= DATE_SUB(NOW(), INTERVAL ? MINUTE) AND user_id IS NOT NULL AND user_id > 0
             GROUP BY user_id, username, display_name, role, ip, device
             ORDER BY last_seen DESC
             LIMIT 50",
            [$minutes]
        ) ?: [];
    }

    /** @return list<array<string,mixed>> */
    public static function topIps(int $days = 7): array
    {
        if (!self::isReady()) {
            return [];
        }
        return db()->fetchAll(
            "SELECT ip, COUNT(*) AS hits, COUNT(DISTINCT user_id) AS users,
                    MAX(created_at) AS last_seen,
                    SUM(event_type = 'login_failed') AS failed
             FROM user_activity_log
             WHERE created_at >= DATE_SUB(NOW(), INTERVAL ? DAY) AND ip IS NOT NULL AND ip <> ''
             GROUP BY ip
             ORDER BY hits DESC
             LIMIT 20",
            [$days]
        ) ?: [];
    }

    public static function eventLabel(string $type): string
    {
        return match ($type) {
            'login' => 'Login',
            'login_demo' => 'Demo-Login',
            'login_api' => 'API-Login',
            'login_failed' => 'Login fehlgeschlagen',
            'logout' => 'Logout',
            'page_view' => 'Seite',
            'form_post' => 'Formular',
            default => $type,
        };
    }

    /** @param array<string,mixed> $row */
    private static function shouldSkip(string $eventType, array $row): bool
    {
        $script = strtolower((string) ($row['script_name'] ?? ''));
        if (in_array($script, ['activity.php', 'activity_ping.php'], true) && in_array($eventType, ['page_view', 'form_post'], true)) {
            return true;
        }
        return false;
    }

    /** @param array<string,mixed> $row */
    private static function isDuplicate(string $eventType, array $row): bool
    {
        if ($eventType !== 'page_view') {
            return false;
        }
        $userId = (int) ($row['user_id'] ?? 0);
        $uri = (string) ($row['request_uri'] ?? '');
        if ($userId <= 0 || $uri === '') {
            return false;
        }
        $prev = db()->fetchOne(
            "SELECT id FROM user_activity_log
             WHERE user_id = ? AND event_type = 'page_view' AND request_uri = ?
               AND created_at >= DATE_SUB(NOW(), INTERVAL 8 SECOND)
             LIMIT 1",
            [$userId, $uri]
        );
        return !empty($prev);
    }

    private static function moduleFromScript(string $script): string
    {
        if (preg_match('~/modules/([^/]+)/~', $script, $m)) {
            return (string) $m[1];
        }
        $base = basename($script);
        return $base !== '' ? $base : 'crm';
    }

    private static function deviceFromUa(string $ua): string
    {
        $ua = strtolower($ua);
        if ($ua === '') {
            return 'unbekannt';
        }
        if (preg_match('/ipad|tablet|kindle/', $ua)) {
            return 'Tablet';
        }
        if (preg_match('/mobile|iphone|android|windows phone/', $ua)) {
            return 'Mobil';
        }
        return 'Desktop';
    }

    private static function isAjax(): bool
    {
        $xrw = strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? ''));
        if ($xrw === 'xmlhttprequest') {
            return true;
        }
        $accept = (string) ($_SERVER['HTTP_ACCEPT'] ?? '');
        return stripos($accept, 'application/json') !== false;
    }

    private static function sanitizeQuery(string $query): string
    {
        if ($query === '') {
            return '';
        }
        parse_str($query, $parts);
        if (!is_array($parts)) {
            return '';
        }
        $clean = self::sanitize($parts);
        return http_build_query($clean);
    }

    /**
     * @param array<mixed> $data
     * @return array<mixed>
     */
    public static function sanitize($data): array
    {
        if (!is_array($data)) {
            return [];
        }
        $out = [];
        foreach ($data as $key => $value) {
            $k = strtolower((string) $key);
            $sensitive = false;
            foreach (self::SENSITIVE as $needle) {
                if ($k === $needle || str_contains($k, $needle)) {
                    $sensitive = true;
                    break;
                }
            }
            if ($sensitive) {
                $out[$key] = '[entfernt]';
                continue;
            }
            if (is_array($value)) {
                $out[$key] = self::sanitize($value);
                continue;
            }
            $text = (string) $value;
            if (function_exists('mb_strlen') ? mb_strlen($text) > 300 : strlen($text) > 300) {
                $text = (function_exists('mb_substr') ? mb_substr($text, 0, 300) : substr($text, 0, 300)) . '…';
            }
            $out[$key] = $text;
        }
        return $out;
    }
}
