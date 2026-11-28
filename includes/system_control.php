<?php
/**
 * Systemwartung: Wartung, Broadcast, Force-Logout, Diagnose. Administratoren und Masteruser.
 * Keine Secrets (Passwörter, Tokens, SMTP, Cookies) in Logs oder Export.
 *
 * Produktions-Logs liegen getrennt:
 * - application_logs (AppLog) = technische Fehler/Ereignisse
 * - audit_logs (AuditLog) = fachliche Änderungen, längere Retention
 * - integration_logs (IntegrationLog) = Mail/WhatsApp/DATEV/Geocoding/Transfer
 * system_diag_* bleibt die kompakte Diagnose-UI und wird nicht mit Audit vermischt.
 */

$appLogFile = __DIR__ . '/app_log.php';
if (is_file($appLogFile)) {
    require_once $appLogFile;
}
$auditLogFile = __DIR__ . '/audit_log.php';
if (is_file($auditLogFile)) {
    require_once $auditLogFile;
}
$integrationLogFile = __DIR__ . '/integration_log.php';
if (is_file($integrationLogFile)) {
    require_once $integrationLogFile;
}
if (is_file(__DIR__ . '/presence.php')) {
    require_once __DIR__ . '/presence.php';
}

if (!defined('CRM_SYSTEM_CONTROL_RETENTION_DAYS')) {
    define('CRM_SYSTEM_CONTROL_RETENTION_DAYS', 21);
}

if (!function_exists('system_control_clip')) {
    function system_control_clip($value, int $len): string
    {
        $value = (string) $value;
        if (function_exists('mb_substr')) {
            return mb_substr($value, 0, $len);
        }
        return substr($value, 0, $len);
    }
}

class SystemControl
{
    public const TYPE_MAINTENANCE = 'maintenance';
    public const TYPE_FORCE_LOGOUT = 'force_save_logout';
    public const TYPE_FORCE_LOGOUT_ALIAS = 'force_logout';
    public const HEARTBEAT_INTERVAL_MS = 4000;
    public const FORCE_LOGOUT_SECONDS = 10;
    /** Sekunden nach execute_at, danach wird das Event deaktiviert. */
    public const FORCE_LOGOUT_GRACE_SECONDS = 20;
    public const EXPORT_ERRORS = 200;
    public const EXPORT_ACTIONS = 300;
    public const EXPORT_EVENTS = 80;
    public const CLIENT_ERROR_PER_MINUTE = 8;
    public const PREVIEW_LIMIT = 8;

    /** @var list<string> */
    private const CLIENT_ENV_COLUMNS = [
        'user_agent',
        'os',
        'os_version',
        'browser',
        'browser_version',
        'device',
        'screen',
    ];

    /** @var bool */
    private static $booted = false;

    /** @var int|null */
    private static $lastActionId = null;

    /** @var bool */
    private static $cleanedForce = false;

    /**
     * Sofort in auth/bootstrap: Request-ID + PHP-Fehlerfänger, ohne DB.
     */
    public static function installHandlers(): void
    {
        if (class_exists('AppLog')) {
            AppLog::bootRequest();
        }
        if (empty($GLOBALS['crm_request_id'])) {
            try {
                $GLOBALS['crm_request_id'] = bin2hex(random_bytes(8));
            } catch (Throwable $e) {
                $GLOBALS['crm_request_id'] = substr(sha1(uniqid('', true)), 0, 16);
            }
        }
        if (empty($GLOBALS['crm_correlation_id'])) {
            $GLOBALS['crm_correlation_id'] = $GLOBALS['crm_request_id'];
        }
        if (empty($GLOBALS['crm_request_started'])) {
            $GLOBALS['crm_request_started'] = microtime(true);
        }
        self::registerErrorHandlers();
    }

    public static function boot(): void
    {
        self::installHandlers();
        if (self::$booted) {
            return;
        }
        self::$booted = true;
        if (function_exists('db')) {
            try {
                self::cleanupStaleForceLogoutEvents();
                if (class_exists('Auth') && Auth::isLoggedIn() && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
                    self::logUserActionFromRequest();
                }
            } catch (Throwable $e) {
                // Diagnose darf den Request nicht killen
            }
        }
    }

    public static function requestId(): string
    {
        return (string) ($GLOBALS['crm_request_id'] ?? '');
    }

    public static function csrfToken(): string
    {
        if (session_status() !== PHP_SESSION_ACTIVE && (!defined('CRM_API_MODE') || !CRM_API_MODE)) {
            session_start();
        }
        if (empty($_SESSION['system_csrf'])) {
            $_SESSION['system_csrf'] = bin2hex(random_bytes(16));
        }
        return (string) $_SESSION['system_csrf'];
    }

    public static function csrfCheck($token): bool
    {
        $expected = (string) ($_SESSION['system_csrf'] ?? '');
        return $expected !== '' && is_string($token) && hash_equals($expected, $token);
    }

    public static function tablesReady(): bool
    {
        try {
            return function_exists('db') && db()->tableExists('system_events');
        } catch (Throwable $e) {
            return false;
        }
    }

    public static function pruneOld(int $days = CRM_SYSTEM_CONTROL_RETENTION_DAYS): void
    {
        if (!self::tablesReady()) {
            return;
        }
        if (class_exists('Settings')) {
            $days = (int) Settings::get('gdpr_diag_retention_days', (string) $days);
        }
        $days = max(7, min(730, $days));
        $cut = date('Y-m-d H:i:s', time() - ($days * 86400));
        try {
            db()->query('DELETE FROM system_diag_errors WHERE created_at < ?', [$cut]);
            db()->query('DELETE FROM system_diag_actions WHERE created_at < ?', [$cut]);
            db()->query(
                "DELETE FROM system_events WHERE created_at < ? AND is_active = 0 AND event_type <> ?",
                [$cut, self::TYPE_MAINTENANCE]
            );
            $activityFile = dirname(__DIR__) . '/modules/users/user_activity.class.php';
            if (is_file($activityFile)) {
                require_once $activityFile;
            }
            if (class_exists('UserActivity')) {
                $actDays = 90;
                if (class_exists('Settings')) {
                    $actDays = max(7, min(730, (int) Settings::get('gdpr_activity_retention_days', '90')));
                }
                UserActivity::prune($actDays);
            }
            if (class_exists('AppLog')) {
                AppLog::prune();
            }
            if (class_exists('IntegrationLog')) {
                IntegrationLog::prune();
            }
            if (class_exists('AuditLog')) {
                AuditLog::prune();
            }
        } catch (Throwable $e) {
            // ignore
        }
    }

    /**
     * @return array{
     *   is_master:bool,
     *   maintenance:?array,
     *   force_save_logout:?array,
     *   server_time:string
     * }
     */
    public static function clientState(): array
    {
        self::cleanupStaleForceLogoutEvents();
        $isOperator = class_exists('Auth') && Auth::canOperateSystemControl();
        return [
            'ok' => true,
            'is_master' => $isOperator,
            'maintenance' => self::activeMaintenance(),
            'force_save_logout' => $isOperator ? null : self::pendingForceLogout(),
            'server_time' => date('c'),
            'request_id' => self::requestId(),
        ];
    }

    /** @return array<string,mixed>|null */
    public static function activeMaintenance(): ?array
    {
        if (!self::tablesReady()) {
            return null;
        }
        try {
            $row = db()->fetchOne(
                "SELECT * FROM system_events
                 WHERE event_type = ? AND is_active = 1
                 ORDER BY id DESC LIMIT 1",
                [self::TYPE_MAINTENANCE]
            );
        } catch (Throwable $e) {
            return null;
        }
        if (!$row) {
            return null;
        }
        $now = time();
        $from = self::ts($row['starts_at'] ?? null);
        $to = self::ts($row['ends_at'] ?? null);
        $active = ($from === null || $now >= $from) && ($to === null || $now <= $to);
        return [
            'id' => (int) $row['id'],
            'active' => $active,
            'scheduled' => !$active && $from !== null && $now < $from,
            'message' => (string) ($row['message'] ?? ''),
            'starts_at' => (string) ($row['starts_at'] ?? ''),
            'ends_at' => (string) ($row['ends_at'] ?? ''),
            'created_at' => (string) ($row['created_at'] ?? ''),
        ];
    }

    public static function isMaintenanceActive(): bool
    {
        $m = self::activeMaintenance();
        return !empty($m['active']);
    }

    public static function forceLogoutEventTypes(): array
    {
        return [self::TYPE_FORCE_LOGOUT, self::TYPE_FORCE_LOGOUT_ALIAS];
    }

    public static function hasActiveForceLogout(): bool
    {
        if (!self::tablesReady()) {
            return false;
        }
        try {
            $row = db()->fetchOne(
                "SELECT id FROM system_events
                 WHERE is_active = 1 AND event_type IN ('force_save_logout', 'force_logout')
                 LIMIT 1"
            );
            return !empty($row['id']);
        } catch (Throwable $e) {
            return false;
        }
    }

    /**
     * Hängende Force-Logout-Events deaktivieren (nach Ausführung / nach Wartungsende).
     */
    public static function cleanupStaleForceLogoutEvents(): void
    {
        if (self::$cleanedForce || !self::tablesReady()) {
            return;
        }
        self::$cleanedForce = true;
        try {
            $end = db()->fetchOne(
                "SELECT created_at FROM system_events
                 WHERE event_type = 'maintenance_end'
                 ORDER BY id DESC LIMIT 1"
            );
            $force = db()->fetchOne(
                "SELECT id, created_at FROM system_events
                 WHERE is_active = 1 AND event_type IN ('force_save_logout', 'force_logout')
                 ORDER BY id DESC LIMIT 1"
            );
            if ($end && $force) {
                $endTs = self::ts($end['created_at'] ?? null);
                $forceTs = self::ts($force['created_at'] ?? null);
                if ($endTs !== null && $forceTs !== null && $endTs >= $forceTs) {
                    self::deactivateForceLogoutEvents(true);
                    return;
                }
            }

            $grace = (int) self::FORCE_LOGOUT_GRACE_SECONDS;
            db()->query(
                "UPDATE system_events SET is_active = 0
                 WHERE is_active = 1
                   AND event_type IN ('force_save_logout', 'force_logout')
                   AND execute_at IS NOT NULL
                   AND execute_at <= DATE_SUB(NOW(), INTERVAL ? SECOND)",
                [$grace]
            );

            if (class_exists('Presence')) {
                Presence::markForcedUsersOffline();
            }

            if (!self::hasActiveForceLogout() && db()->columnExists('users', 'force_logout_at')) {
                db()->query(
                    'UPDATE users SET force_logout_at = NULL
                     WHERE force_logout_at IS NOT NULL AND force_logout_at <= NOW()'
                );
            }
        } catch (Throwable $e) {
            // ignore
        }
    }

    public static function deactivateForceLogoutEvents(bool $clearUserStamps = false): void
    {
        if (!self::tablesReady()) {
            return;
        }
        try {
            db()->query(
                "UPDATE system_events SET is_active = 0
                 WHERE is_active = 1 AND event_type IN ('force_save_logout', 'force_logout')"
            );
            if (class_exists('Presence')) {
                Presence::markForcedUsersOffline();
            }
            if ($clearUserStamps && db()->columnExists('users', 'force_logout_at')) {
                db()->query('UPDATE users SET force_logout_at = NULL WHERE force_logout_at IS NOT NULL');
            }
        } catch (Throwable $e) {
            // ignore
        }
    }

    /** @return array<string,mixed>|null */
    public static function pendingForceLogout(): ?array
    {
        if (!self::tablesReady()) {
            return null;
        }
        if (class_exists('Auth') && Auth::canOperateSystemControl()) {
            return null;
        }
        $loginAt = (int) ($_SESSION['login_at'] ?? 0);
        try {
            $row = db()->fetchOne(
                "SELECT * FROM system_events
                 WHERE is_active = 1 AND event_type IN ('force_save_logout', 'force_logout')
                 ORDER BY id DESC LIMIT 1"
            );
        } catch (Throwable $e) {
            return null;
        }
        if (!$row) {
            return null;
        }
        $created = self::ts($row['created_at'] ?? null) ?: 0;
        if ($loginAt > 0 && $loginAt >= $created) {
            return null;
        }
        $execute = self::ts($row['execute_at'] ?? null);
        $now = time();
        if ($execute !== null && $now > ($execute + self::FORCE_LOGOUT_GRACE_SECONDS + 5)) {
            return null;
        }
        $left = $execute !== null ? max(0, $execute - $now) : 0;
        return [
            'id' => (int) $row['id'],
            'event' => self::TYPE_FORCE_LOGOUT,
            'is_active' => 1,
            'execute_at' => (string) ($row['execute_at'] ?? ''),
            'created_at' => (string) ($row['created_at'] ?? ''),
            'seconds_left' => $left,
            'due' => $execute !== null && $now >= $execute,
        ];
    }

    /**
     * Zugriff durchsetzen: Wartungssperre und Session-Kick nach Force-Logout.
     */
    public static function enforceAccess(): void
    {
        if (!class_exists('Auth') || !Auth::isLoggedIn()) {
            return;
        }
        if (Auth::canOperateSystemControl()) {
            return;
        }
        if (empty($_SESSION['login_at'])) {
            $_SESSION['login_at'] = time();
        }

        $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
        $base = basename($script);
        $isHeartbeat = $base === 'heartbeat.php' && strpos($script, '/modules/system/') !== false;
        $isLogout = $base === 'logout.php';
        $isForcedLogoutApi = $base === 'forced_logout.php' && strpos($script, '/modules/system/') !== false;

        if ($isHeartbeat || $isLogout || $isForcedLogoutApi) {
            if (!$isHeartbeat) {
                return;
            }
            if (self::shouldKickSession()) {
                self::kickCurrentSession('force_save_logout');
            }
            return;
        }

        if (self::shouldKickSession()) {
            self::kickCurrentSession('force_save_logout');
            return;
        }

        if (!self::isMaintenanceActive()) {
            return;
        }

        $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        if ($method === 'POST' || $method === 'PUT' || $method === 'DELETE' || $method === 'PATCH') {
            if (self::wantsJson() || !empty($_SERVER['HTTP_X_CRM_AUTOSAVE'])) {
                self::jsonExit(403, 'Wartungsfenster aktiv. Zugang haben Administratoren und der Masteruser.');
            }
            header('HTTP/1.1 403 Forbidden');
            echo '<!DOCTYPE html><html lang="de"><head><meta charset="UTF-8"><title>Wartung</title></head><body>';
            echo '<p>Wartungsfenster aktiv. Zugang haben Administratoren und der Masteruser.</p>';
            echo '</body></html>';
            exit;
        }
    }

    public static function shouldKickSession(): bool
    {
        if (!class_exists('Auth') || !Auth::isLoggedIn() || Auth::canOperateSystemControl()) {
            return false;
        }
        self::cleanupStaleForceLogoutEvents();
        $loginAt = (int) ($_SESSION['login_at'] ?? 0);
        $user = Auth::getCurrentUser();
        $forceAt = self::ts($user['force_logout_at'] ?? null);
        if ($forceAt && $loginAt > 0 && $loginAt < $forceAt && time() >= $forceAt && self::hasActiveForceLogout()) {
            return true;
        }
        $pending = self::pendingForceLogout();
        return !empty($pending['due']);
    }

    public static function kickCurrentSession(string $reason = 'logout'): void
    {
        if (class_exists('Presence')) {
            Presence::markCurrentUserOffline();
        }
        self::logAction('system', $reason, null, $reason);
        if (self::wantsJson()) {
            Auth::logout();
            self::jsonExit(401, 'Sitzung beendet.');
        }
        Auth::logout();
        $q = $reason === 'force_save_logout' ? 'forced=1' : 'maintenance=1';
        header('Location: ' . self::loginUrl() . '?' . $q);
        exit;
    }

    /**
     * Login von Nicht-Mastern während aktiver Wartung verhindern.
     */
    public static function blockLoginIfMaintenance(array $user): ?string
    {
        if (class_exists('Auth') && Auth::canOperateSystemControl($user)) {
            return null;
        }
        if (!self::isMaintenanceActive()) {
            return null;
        }
        $m = self::activeMaintenance();
        $msg = trim((string) ($m['message'] ?? ''));
        $until = (string) ($m['ends_at'] ?? '');
        $text = 'Das System befindet sich in einem Wartungsfenster. Zugang haben Administratoren und der Masteruser.';
        if ($until !== '') {
            $text .= ' Ende: ' . date('d.m.Y H:i', strtotime($until)) . '.';
        }
        if ($msg !== '') {
            $text .= ' ' . $msg;
        }
        return $text;
    }

    /**
     * @return array{ok:bool,message:string,email:?array}
     */
    public static function startMaintenance(string $message, string $from, string $to, int $userId): array
    {
        if (!self::tablesReady()) {
            return ['ok' => false, 'message' => 'Systemtabellen fehlen. Bitte Seite neu laden.', 'email' => null];
        }
        $fromDt = self::normalizeDateTime($from);
        $toDt = self::normalizeDateTime($to);
        if ($fromDt === null || $toDt === null) {
            return ['ok' => false, 'message' => 'Bitte gültigen Zeitraum (Von und Bis) angeben.', 'email' => null];
        }
        if (strtotime($toDt) <= strtotime($fromDt)) {
            return ['ok' => false, 'message' => 'Bis muss nach Von liegen.', 'email' => null];
        }
        $message = self::sanitizeMessage($message);
        if ($message === '') {
            return ['ok' => false, 'message' => 'Bitte eine Nachricht eingeben.', 'email' => null];
        }

        db()->query(
            'UPDATE system_events SET is_active = 0 WHERE event_type = ? AND is_active = 1',
            [self::TYPE_MAINTENANCE]
        );
        db()->insert('system_events', [
            'event_type' => self::TYPE_MAINTENANCE,
            'message' => $message,
            'starts_at' => $fromDt,
            'ends_at' => $toDt,
            'execute_at' => $fromDt,
            'is_active' => 1,
            'created_by' => $userId > 0 ? $userId : null,
        ]);

        self::logAction('system', 'maintenance_start', null, 'maintenance', [
            'starts_at' => $fromDt,
            'ends_at' => $toDt,
        ]);

        $email = self::emailAllActiveUsers(
            'Systemhinweis: Wartungsfenster',
            $message,
            $fromDt,
            $toDt
        );

        $when = strtotime($fromDt) <= time()
            ? 'Wartungsfenster ist aktiv. Zugang haben Administratoren und der Masteruser.'
            : 'Wartungsfenster ist geplant ab ' . date('d.m.Y H:i', strtotime($fromDt)) . '.';
        $mailNote = $email['ok']
            ? ' E-Mail an ' . (int) $email['sent'] . ' Benutzer gesendet.'
            : ' E-Mail: ' . (string) ($email['message'] ?? 'nicht gesendet');

        return ['ok' => true, 'message' => $when . $mailNote, 'email' => $email];
    }

    /**
     * @return array{ok:bool,message:string}
     */
    public static function endMaintenance(int $userId): array
    {
        if (!self::tablesReady()) {
            return ['ok' => false, 'message' => 'Systemtabellen fehlen.'];
        }
        db()->query(
            'UPDATE system_events SET is_active = 0 WHERE event_type = ? AND is_active = 1',
            [self::TYPE_MAINTENANCE]
        );
        self::deactivateForceLogoutEvents(true);
        db()->insert('system_events', [
            'event_type' => 'maintenance_end',
            'message' => 'Wartungsfenster beendet',
            'is_active' => 0,
            'created_by' => $userId > 0 ? $userId : null,
        ]);
        self::logAction('system', 'maintenance_end', null, 'maintenance');
        return ['ok' => true, 'message' => 'Wartungsfenster beendet. Andere Benutzer können sich wieder anmelden.'];
    }

    /**
     * @return array{ok:bool,message:string,execute_at?:string}
     */
    public static function triggerForceSaveLogout(int $userId): array
    {
        if (!self::tablesReady()) {
            return ['ok' => false, 'message' => 'Systemtabellen fehlen.'];
        }
        self::deactivateForceLogoutEvents(false);
        $execute = date('Y-m-d H:i:s', time() + self::FORCE_LOGOUT_SECONDS);
        db()->insert('system_events', [
            'event_type' => self::TYPE_FORCE_LOGOUT,
            'message' => 'Arbeiten speichern und alle abmelden',
            'execute_at' => $execute,
            'is_active' => 1,
            'created_by' => $userId > 0 ? $userId : null,
        ]);

        if (db()->columnExists('users', 'force_logout_at')) {
            $sql = 'UPDATE users SET force_logout_at = ? WHERE (role IS NULL OR role <> ?) ';
            $params = [$execute, 'admin'];
            if (class_exists('Auth')) {
                $sql .= 'AND username <> ? ';
                $params[] = Auth::masterUsername();
            }
            if (db()->columnExists('users', 'is_master')) {
                $sql .= 'AND COALESCE(is_master, 0) = 0';
            }
            db()->query($sql, $params);
        }

        self::logAction('system', self::TYPE_FORCE_LOGOUT, null, 'logout', [
            'execute_at' => $execute,
        ]);

        return [
            'ok' => true,
            'message' => 'Abmeldung ausgelöst. Andere Benutzer speichern in ' . self::FORCE_LOGOUT_SECONDS . ' Sekunden und werden abgemeldet. Sie bleiben eingeloggt.',
            'execute_at' => $execute,
        ];
    }

    /**
     * @return array{ok:bool,sent:int,failed:int,message:string}
     */
    public static function emailAllActiveUsers(string $subject, string $message, string $fromDt, string $toDt): array
    {
        $mailerFile = dirname(__DIR__) . '/modules/crm_suite/crm_mailer.class.php';
        if (!is_file($mailerFile)) {
            return ['ok' => false, 'sent' => 0, 'failed' => 0, 'message' => 'E-Mail-Versand nicht verfügbar.'];
        }
        require_once $mailerFile;

        $rows = [];
        try {
            $rows = db()->fetchAll(
                "SELECT id, email, first_name, last_name, username
                 FROM users
                 WHERE is_active = 1 AND email IS NOT NULL AND email <> ''"
            );
        } catch (Throwable $e) {
            return ['ok' => false, 'sent' => 0, 'failed' => 0, 'message' => 'Benutzerliste nicht lesbar.'];
        }

        $text = self::maintenanceEmailText($message, $fromDt, $toDt);
        $sent = 0;
        $failed = 0;
        $lastErr = '';

        foreach ($rows as $row) {
            $email = trim((string) ($row['email'] ?? ''));
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                continue;
            }
            if (preg_match('/@(system|crm)\.local$/i', $email)) {
                continue;
            }
            $result = CrmMailer::send($email, $subject, $text);
            if (!empty($result['ok'])) {
                $sent++;
            } else {
                $failed++;
                $lastErr = (string) ($result['message'] ?? 'Versand fehlgeschlagen');
            }
        }

        if ($sent === 0 && $failed === 0) {
            return ['ok' => false, 'sent' => 0, 'failed' => 0, 'message' => 'Keine gültigen Empfänger-Adressen.'];
        }
        if ($sent === 0) {
            return ['ok' => false, 'sent' => 0, 'failed' => $failed, 'message' => $lastErr !== '' ? $lastErr : 'Kein Versand möglich.'];
        }
        return [
            'ok' => true,
            'sent' => $sent,
            'failed' => $failed,
            'message' => $failed > 0 ? ($sent . ' gesendet, ' . $failed . ' fehlgeschlagen.') : ($sent . ' E-Mails gesendet.'),
        ];
    }

    public static function logError(string $level, string $message, ?string $file = null, ?int $line = null, ?string $stack = null, ?int $httpStatus = null, ?string $screen = null): void
    {
        if (!self::tablesReady()) {
            return;
        }
        $message = self::redact($message);
        if ($message === '' || self::shouldSkipLogMessage($message)) {
            return;
        }
        $file = $file !== null ? self::shortPath($file) : null;
        $stack = $stack !== null ? self::redact(system_control_clip($stack, 2000)) : null;
        $user = class_exists('Auth') ? Auth::getCurrentUser() : null;
        if ($httpStatus === null) {
            $httpStatus = (int) http_response_code();
            if ($httpStatus <= 0) {
                $httpStatus = null;
            }
        }
        $row = [
            'request_id' => self::requestId() ?: null,
            'user_id' => $user['id'] ?? null,
            'username' => self::safeUsername($user['username'] ?? ($_SESSION['username'] ?? null)),
            'url' => self::safeUrl(),
            'level' => system_control_clip($level, 20),
            'message' => system_control_clip($message, 1000),
            'file' => $file !== null ? system_control_clip($file, 255) : null,
            'line' => $line,
            'stack' => $stack,
        ];
        if (self::diagColumnExists('system_diag_errors', 'http_status')) {
            $row['http_status'] = $httpStatus;
        }
        $row = self::applyClientEnvColumns('system_diag_errors', $row, $screen);
        try {
            db()->insert('system_diag_errors', $row);
        } catch (Throwable $e) {
            // ignore
        }
    }

    /**
     * JS-Clientfehler, gedrosselt, ohne Secrets.
     */
    public static function logClientError(string $message, ?string $file = null, ?int $line = null, ?string $stack = null, ?string $screen = null): bool
    {
        if (!self::tablesReady()) {
            return false;
        }
        $message = self::redact(trim($message));
        if ($message === '' || self::shouldSkipLogMessage($message)) {
            return false;
        }
        $user = class_exists('Auth') ? Auth::getCurrentUser() : null;
        $uid = (int) ($user['id'] ?? ($_SESSION['user_id'] ?? 0));
        try {
            $recent = db()->fetchOne(
                "SELECT COUNT(*) AS c FROM system_diag_errors
                 WHERE level = 'client' AND created_at >= DATE_SUB(NOW(), INTERVAL 1 MINUTE)
                   AND (user_id = ? OR (user_id IS NULL AND ? = 0))",
                [$uid > 0 ? $uid : -1, $uid]
            );
            if ((int) ($recent['c'] ?? 0) >= self::CLIENT_ERROR_PER_MINUTE) {
                return false;
            }
        } catch (Throwable $e) {
            return false;
        }
        self::logError('client', $message, $file, $line, $stack, null, $screen);
        if (class_exists('AppLog')) {
            AppLog::warning($message, [
                'module' => 'client',
                'action' => 'js_error',
                'screen' => $screen,
            ]);
        }
        return true;
    }

    /**
     * @param array<string,mixed> $meta
     */
    public static function logAction(string $module, string $action, $entityId = null, ?string $eventType = 'user_action', array $meta = []): void
    {
        if (!self::tablesReady()) {
            return;
        }
        $user = class_exists('Auth') ? Auth::getCurrentUser() : null;
        $entity = $entityId === null || $entityId === '' ? null : system_control_clip((string) $entityId, 40);
        $method = strtoupper((string) ($meta['http_method'] ?? ($_SERVER['REQUEST_METHOD'] ?? 'GET')));
        $status = isset($meta['http_status']) ? (int) $meta['http_status'] : null;
        $duration = isset($meta['duration_ms']) ? (int) $meta['duration_ms'] : null;
        $referrer = isset($meta['referrer_module']) ? (string) $meta['referrer_module'] : self::referrerModule();
        $duplicate = !empty($meta['is_duplicate']) ? 1 : 0;
        $row = [
            'request_id' => self::requestId() ?: null,
            'user_id' => $user['id'] ?? ($_SESSION['user_id'] ?? null),
            'username' => self::safeUsername($user['username'] ?? ($_SESSION['username'] ?? null)),
            'module' => system_control_clip(self::redact($module), 80),
            'action' => system_control_clip(self::redact($action), 80),
            'entity_id' => $entity,
            'url' => self::safeUrl(),
            'event_type' => system_control_clip((string) ($eventType ?: 'user_action'), 40),
        ];
        if (self::diagColumnExists('system_diag_actions', 'http_method')) {
            $row['http_method'] = system_control_clip($method, 10);
        }
        if (self::diagColumnExists('system_diag_actions', 'http_status') && $status !== null) {
            $row['http_status'] = $status;
        }
        if (self::diagColumnExists('system_diag_actions', 'duration_ms') && $duration !== null) {
            $row['duration_ms'] = max(0, $duration);
        }
        if (self::diagColumnExists('system_diag_actions', 'referrer_module') && $referrer !== '') {
            $row['referrer_module'] = system_control_clip($referrer, 80);
        }
        if (self::diagColumnExists('system_diag_actions', 'is_duplicate')) {
            $row['is_duplicate'] = $duplicate;
        }
        $row = self::applyClientEnvColumns('system_diag_actions', $row, isset($meta['screen']) ? (string) $meta['screen'] : null);
        try {
            $id = db()->insert('system_diag_actions', $row);
            if ($id) {
                self::$lastActionId = (int) $id;
            }
        } catch (Throwable $e) {
            // ignore
        }
    }

    public static function logUserActionFromRequest(): void
    {
        $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
        $base = basename($script);
        if (in_array($base, ['login.php', 'heartbeat.php', 'forced_logout.php', 'client_error.php', 'export.php'], true)) {
            return;
        }
        $module = self::moduleFromScript($script);
        if (isset($_POST['password']) || isset($_POST['password_hash']) || isset($_POST['smtp_pass']) || isset($_POST['old_password'])) {
            $action = $base === 'login.php' ? 'login' : 'credential_form';
            self::logAction($module, $action, self::requestEntityId(), 'user_action', [
                'is_duplicate' => self::isDuplicatePost($module, $action, self::requestEntityId()),
            ]);
            return;
        }
        $action = self::requestActionName();
        self::logAction($module, $action, self::requestEntityId(), 'user_action', [
            'is_duplicate' => self::isDuplicatePost($module, $action, self::requestEntityId()),
        ]);
    }

    /**
     * @param array{channel?:string,level?:string,module?:string} $filters
     * @return array<string,mixed>
     */
    public static function exportPayload(bool $errorsOnly = false, array $filters = []): array
    {
        self::pruneOld();
        self::cleanupStaleForceLogoutEvents();
        $errorRows = [];
        $warnings = [];
        $clientErrors = [];
        $actions = [];
        $events = [];
        $channel = strtolower((string) ($filters['channel'] ?? 'all'));
        $levelFilter = strtoupper(trim((string) ($filters['level'] ?? '')));
        $moduleFilter = trim((string) ($filters['module'] ?? ''));
        $includeDiag = in_array($channel, ['all', 'diagnostics', ''], true);
        $includeApp = in_array($channel, ['all', 'application', 'error', ''], true);
        $includeAudit = !$errorsOnly && in_array($channel, ['all', 'audit', ''], true);
        $includeInteg = !$errorsOnly && in_array($channel, ['all', 'integration', ''], true);
        if ($includeDiag && self::tablesReady()) {
            try {
                $errCols = 'created_at, request_id, user_id, username, url, level, message, file, line, stack';
                if (self::diagColumnExists('system_diag_errors', 'http_status')) {
                    $errCols .= ', http_status';
                }
                $errCols .= self::clientEnvSelect('system_diag_errors');
                $rawErrors = db()->fetchAll(
                    'SELECT ' . $errCols . ' FROM system_diag_errors ORDER BY id DESC LIMIT ' . (int) self::EXPORT_ERRORS
                ) ?: [];
                foreach ($rawErrors as $row) {
                    $level = strtolower((string) ($row['level'] ?? 'error'));
                    if (in_array($level, ['warning', 'notice'], true)) {
                        $warnings[] = $row;
                    } elseif ($level === 'client') {
                        $clientErrors[] = $row;
                    } else {
                        $errorRows[] = $row;
                    }
                }
                if (!$errorsOnly) {
                    $actCols = 'created_at, request_id, user_id, username, module, action, entity_id, url, event_type';
                    foreach (['http_method', 'http_status', 'duration_ms', 'referrer_module', 'is_duplicate'] as $col) {
                        if (self::diagColumnExists('system_diag_actions', $col)) {
                            $actCols .= ', ' . $col;
                        }
                    }
                    $actCols .= self::clientEnvSelect('system_diag_actions');
                    $actions = db()->fetchAll(
                        'SELECT ' . $actCols . ' FROM system_diag_actions ORDER BY id DESC LIMIT ' . (int) self::EXPORT_ACTIONS
                    ) ?: [];
                }
                $events = db()->fetchAll(
                    'SELECT id, event_type, message, starts_at, ends_at, execute_at, is_active, created_by, created_at
                     FROM system_events ORDER BY id DESC LIMIT ' . (int) self::EXPORT_EVENTS
                ) ?: [];
            } catch (Throwable $e) {
                $errorRows[] = [
                    'created_at' => date('Y-m-d H:i:s'),
                    'level' => 'export',
                    'message' => 'Teilexport: ' . self::redact($e->getMessage()),
                ];
            }
        }

        $forceActive = self::hasActiveForceLogout();
        $maintActive = self::isMaintenanceActive();
        $maint = self::activeMaintenance();
        foreach ($events as &$ev) {
            $ev['is_active'] = (int) ($ev['is_active'] ?? 0);
            $ev['starts_at'] = $ev['starts_at'] ?? null;
            $ev['ends_at'] = $ev['ends_at'] ?? null;
            $ev['execute_at'] = $ev['execute_at'] ?? null;
            $ev['force_logout_still_active'] = $forceActive ? 1 : 0;
        }
        unset($ev);

        $phpVer = PHP_VERSION;
        $crmVer = defined('CRM_RELEASE_VERSION') ? CRM_RELEASE_VERSION : '';
        if ($crmVer === '' && is_file(dirname(__DIR__) . '/includes/version.php')) {
            require_once dirname(__DIR__) . '/includes/version.php';
            $crmVer = defined('CRM_RELEASE_VERSION') ? CRM_RELEASE_VERSION : '';
        }

        $root = dirname(__DIR__);
        $diskFree = function_exists('disk_free_space') ? @disk_free_space($root) : false;
        $diskTotal = function_exists('disk_total_space') ? @disk_total_space($root) : false;

        $errorCount = 0;
        $warningCount = 0;
        $actionCount = 0;
        try {
            if (self::tablesReady()) {
                $errorCount = (int) (db()->fetchOne("SELECT COUNT(*) AS c FROM system_diag_errors WHERE level NOT IN ('warning','notice')")['c'] ?? 0);
                $warningCount = (int) (db()->fetchOne("SELECT COUNT(*) AS c FROM system_diag_errors WHERE level IN ('warning','notice')")['c'] ?? 0);
                $actionCount = (int) (db()->fetchOne('SELECT COUNT(*) AS c FROM system_diag_actions')['c'] ?? 0);
            }
        } catch (Throwable $e) {
            // ignore
        }

        $applicationLogs = $includeApp ? self::exportApplicationLogs($levelFilter, $moduleFilter) : [];
        $auditLogs = $includeAudit ? self::exportAuditLogs($moduleFilter) : [];
        $integrationLogs = $includeInteg ? self::exportIntegrationLogs($moduleFilter) : [];

        $appRetention = class_exists('AppLog') ? AppLog::retentionDays() : CRM_SYSTEM_CONTROL_RETENTION_DAYS;
        $auditRetention = class_exists('AuditLog') ? AuditLog::retentionDays() : 365;
        $integRetention = class_exists('IntegrationLog') ? IntegrationLog::retentionDays() : CRM_SYSTEM_CONTROL_RETENTION_DAYS;

        return [
            'meta' => [
                'exported_at' => date('c'),
                'crm_version' => $crmVer,
                'php_version' => $phpVer,
                'retention_days' => CRM_SYSTEM_CONTROL_RETENTION_DAYS,
                'retention' => [
                    'diagnostics_days' => CRM_SYSTEM_CONTROL_RETENTION_DAYS,
                    'application_log_days' => $appRetention,
                    'integration_log_days' => $integRetention,
                    'audit_log_days' => $auditRetention,
                    'audit_note' => 'Audit-Retention ist ein betrieblicher Standard (system_settings.audit_log_retention_days), keine rechtliche Frist.',
                ],
                'errors_only' => $errorsOnly,
                'filters' => [
                    'channel' => $channel !== '' ? $channel : 'all',
                    'level' => $levelFilter,
                    'module' => $moduleFilter,
                ],
                'maintenance_active' => $maintActive,
                'maintenance_starts_at' => $maint['starts_at'] ?? null,
                'maintenance_ends_at' => $maint['ends_at'] ?? null,
                'force_logout_active' => $forceActive,
                'error_count' => $errorCount,
                'warning_count' => $warningCount,
                'action_count' => $actionCount,
                'application_log_count' => count($applicationLogs),
                'audit_log_count' => count($auditLogs),
                'integration_log_count' => count($integrationLogs),
                'php_memory_usage' => memory_get_usage(true),
                'php_memory_peak' => memory_get_peak_usage(true),
                'php_memory_limit' => (string) ini_get('memory_limit'),
                'disk_free_bytes' => $diskFree !== false ? (int) $diskFree : null,
                'disk_total_bytes' => $diskTotal !== false ? (int) $diskTotal : null,
                'note' => 'Keine Passwörter, Tokens, SMTP-Zugänge, Cookies oder IP-Adressen. Beleginhalte werden nicht protokolliert. Client: user_agent, os, os_version, browser, browser_version, device, screen. Datei im Chat hochladen, damit ein Agent den Fehler nachvollziehen kann. application_logs / audit_logs / integration_logs sind getrennt; system_diag_actions ist kein Audit.',
            ],
            'errors' => $errorRows,
            'warnings' => $errorsOnly ? [] : $warnings,
            'client_errors' => $clientErrors,
            'actions' => $errorsOnly ? [] : $actions,
            'events' => $events,
            'application_logs' => $applicationLogs,
            'audit_logs' => $auditLogs,
            'integration_logs' => $integrationLogs,
        ];
    }

    /**
     * Kurzvorschau für die Systemwartung (ohne Secrets).
     *
     * @return array{errors:list<array<string,mixed>>,warnings:list<array<string,mixed>>,client_errors:list<array<string,mixed>>,actions:list<array<string,mixed>>,application:list<array<string,mixed>>,audit:list<array<string,mixed>>,integration:list<array<string,mixed>>}
     */
    public static function previewDiagnostics(int $limit = self::PREVIEW_LIMIT): array
    {
        $empty = [
            'errors' => [],
            'warnings' => [],
            'client_errors' => [],
            'actions' => [],
            'application' => [],
            'audit' => [],
            'integration' => [],
        ];
        if (!self::tablesReady() && !(class_exists('AppLog') && AppLog::tablesReady())) {
            return $empty;
        }
        $limit = max(1, min(30, $limit));
        try {
            $errCols = 'created_at, username, level, message, file, line';
            if (self::diagColumnExists('system_diag_errors', 'http_status')) {
                $errCols .= ', http_status';
            }
            $errCols .= self::clientEnvSelect('system_diag_errors');
            $raw = db()->fetchAll(
                'SELECT ' . $errCols . ' FROM system_diag_errors ORDER BY id DESC LIMIT ' . (int) ($limit * 3)
            ) ?: [];
            $out = $empty;
            foreach ($raw as $row) {
                $level = strtolower((string) ($row['level'] ?? 'error'));
                $bucket = 'errors';
                if (in_array($level, ['warning', 'notice'], true)) {
                    $bucket = 'warnings';
                } elseif ($level === 'client') {
                    $bucket = 'client_errors';
                }
                if (count($out[$bucket]) >= $limit) {
                    continue;
                }
                $out[$bucket][] = $row;
            }
            $actCols = 'created_at, username, module, action';
            foreach (['http_method', 'http_status', 'duration_ms'] as $col) {
                if (self::diagColumnExists('system_diag_actions', $col)) {
                    $actCols .= ', ' . $col;
                }
            }
            $actCols .= self::clientEnvSelect('system_diag_actions');
            $out['actions'] = db()->fetchAll(
                'SELECT ' . $actCols . ' FROM system_diag_actions ORDER BY id DESC LIMIT ' . (int) $limit
            ) ?: [];
            try {
                if (class_exists('AppLog') && AppLog::tablesReady()) {
                    $out['application'] = db()->fetchAll(
                        "SELECT created_at, log_level, error_id, module, action, message, http_status, duration_ms
                         FROM application_logs ORDER BY id DESC LIMIT " . (int) $limit
                    ) ?: [];
                }
                if (class_exists('AuditLog') && AuditLog::tablesReady()) {
                    $out['audit'] = db()->fetchAll(
                        "SELECT created_at, action, entity_type, entity_id, module
                         FROM audit_logs ORDER BY id DESC LIMIT " . (int) $limit
                    ) ?: [];
                }
                if (class_exists('IntegrationLog') && IntegrationLog::tablesReady()) {
                    $out['integration'] = db()->fetchAll(
                        "SELECT created_at, channel, direction, action, result, duration_ms, external_status
                         FROM integration_logs ORDER BY id DESC LIMIT " . (int) $limit
                    ) ?: [];
                }
            } catch (Throwable $e) {
                // Vorschau der neuen Tabellen optional
            }
            return $out;
        } catch (Throwable $e) {
            return $empty;
        }
    }

    public static function exportFilename(): string
    {
        return 'crm_diagnostics_' . date('Ymd') . '.json';
    }

    /**
     * @return list<array<string,mixed>>
     */
    private static function exportApplicationLogs(string $levelFilter, string $moduleFilter): array
    {
        if (!class_exists('AppLog') || !AppLog::tablesReady()) {
            return [];
        }
        try {
            $sql = 'SELECT created_at, log_level, error_id, correlation_id, user_id, tenant_id, module, action,
                           entity_type, entity_id, message, exception_type, exception_message, exception_inner,
                           request_path, http_method, http_status, duration_ms, server_instance,
                           application_version, environment, fingerprint, user_agent, os, os_version,
                           browser, browser_version, device, screen
                    FROM application_logs';
            $where = [];
            $params = [];
            if ($levelFilter !== '' && in_array($levelFilter, ['DEBUG', 'INFO', 'WARNING', 'ERROR', 'CRITICAL'], true)) {
                $where[] = 'log_level = ?';
                $params[] = $levelFilter;
            }
            if ($moduleFilter !== '') {
                $where[] = 'module = ?';
                $params[] = AppLogRedactor::clip($moduleFilter, 80);
            }
            if ($where) {
                $sql .= ' WHERE ' . implode(' AND ', $where);
            }
            $sql .= ' ORDER BY id DESC LIMIT 300';
            return db()->fetchAll($sql, $params) ?: [];
        } catch (Throwable $e) {
            return [];
        }
    }

    /**
     * @return list<array<string,mixed>>
     */
    private static function exportAuditLogs(string $moduleFilter): array
    {
        if (!class_exists('AuditLog') || !AuditLog::tablesReady()) {
            return [];
        }
        try {
            $sql = 'SELECT created_at, correlation_id, user_id, tenant_id, action, entity_type, entity_id,
                           changed_fields, module, request_path
                    FROM audit_logs';
            $params = [];
            if ($moduleFilter !== '') {
                $sql .= ' WHERE module = ?';
                $params[] = AppLogRedactor::clip($moduleFilter, 80);
            }
            $sql .= ' ORDER BY id DESC LIMIT 400';
            return db()->fetchAll($sql, $params) ?: [];
        } catch (Throwable $e) {
            return [];
        }
    }

    /**
     * @return list<array<string,mixed>>
     */
    private static function exportIntegrationLogs(string $moduleFilter): array
    {
        if (!class_exists('IntegrationLog') || !IntegrationLog::tablesReady()) {
            return [];
        }
        try {
            $sql = 'SELECT created_at, correlation_id, user_id, tenant_id, channel, direction, action,
                           duration_ms, result, external_status, retry, error_id, payload_redacted, module
                    FROM integration_logs';
            $params = [];
            if ($moduleFilter !== '') {
                $sql .= ' WHERE module = ? OR channel = ?';
                $mod = AppLogRedactor::clip($moduleFilter, 80);
                $params[] = $mod;
                $params[] = $mod;
            }
            $sql .= ' ORDER BY id DESC LIMIT 300';
            return db()->fetchAll($sql, $params) ?: [];
        } catch (Throwable $e) {
            return [];
        }
    }

    /**
     * Kompakte Anzeige für die UI-Vorschau.
     *
     * @param array<string,mixed> $row
     */
    public static function formatClientEnv(array $row): string
    {
        $parts = [];
        $os = trim((string) ($row['os'] ?? ''));
        if ($os !== '') {
            $ver = trim((string) ($row['os_version'] ?? ''));
            $parts[] = ($ver !== '' && !preg_match('/\d/', $os)) ? ($os . ' ' . $ver) : $os;
        }
        $browser = trim((string) ($row['browser'] ?? ''));
        if ($browser !== '') {
            $bv = trim((string) ($row['browser_version'] ?? ''));
            if ($bv !== '' && preg_match('/^\d+(?:\.\d+)*/', $bv, $m)) {
                $browser .= ' ' . $m[0];
            }
            $parts[] = $browser;
        }
        $device = trim((string) ($row['device'] ?? ''));
        if ($device !== '') {
            $parts[] = $device;
        }
        $screen = trim((string) ($row['screen'] ?? ''));
        if ($screen !== '') {
            $parts[] = $screen;
        }
        return $parts !== [] ? implode(' · ', $parts) : '–';
    }

    private static function registerErrorHandlers(): void
    {
        static $registered = false;
        if ($registered) {
            return;
        }
        $registered = true;

        set_error_handler(static function ($severity, $message, $file, $line) {
            if (!(error_reporting() & $severity)) {
                return false;
            }
            $level = 'warning';
            if ($severity & (E_ERROR | E_USER_ERROR | E_RECOVERABLE_ERROR)) {
                $level = 'error';
            } elseif ($severity & (E_NOTICE | E_USER_NOTICE)) {
                $level = 'notice';
            }
            if ($level !== 'notice') {
                self::logError($level, (string) $message, (string) $file, (int) $line);
                if (class_exists('AppLog')) {
                    $fn = $level === 'error' ? 'error' : 'warning';
                    AppLog::$fn((string) $message, [
                        'module' => self::moduleFromScript((string) ($_SERVER['SCRIPT_NAME'] ?? '')),
                        'action' => 'php_' . $level,
                    ]);
                }
            }
            return false;
        });

        set_exception_handler(static function (Throwable $e) {
            if (class_exists('AppLog')) {
                AppLog::handleException($e);
                return;
            }
            http_response_code(500);
            self::logError(
                'exception',
                $e->getMessage(),
                $e->getFile(),
                $e->getLine(),
                $e->getTraceAsString(),
                500
            );
            if (!headers_sent()) {
                header('Content-Type: text/html; charset=UTF-8');
            }
            echo '<!DOCTYPE html><html lang="de"><head><meta charset="UTF-8"><title>Fehler</title></head><body>';
            echo '<p>Es ist ein Fehler aufgetreten. Administratoren können das Diagnose-Protokoll unter Systemwartung exportieren.</p>';
            echo '</body></html>';
        });

        register_shutdown_function(static function () {
            $err = error_get_last();
            if ($err) {
                $fatal = [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR];
                if (in_array((int) $err['type'], $fatal, true)) {
                    if (class_exists('AppLog')) {
                        AppLog::handleShutdownFatal();
                    } else {
                        self::logError(
                            'fatal',
                            (string) $err['message'],
                            (string) ($err['file'] ?? ''),
                            (int) ($err['line'] ?? 0),
                            null,
                            500
                        );
                    }
                }
            }
            self::finalizeRequestLog();
        });
    }

    private static function finalizeRequestLog(): void
    {
        if (!self::$lastActionId || !self::tablesReady()) {
            return;
        }
        $status = (int) http_response_code();
        if ($status <= 0) {
            $status = 200;
        }
        $started = (float) ($GLOBALS['crm_request_started'] ?? 0);
        $duration = $started > 0 ? (int) round((microtime(true) - $started) * 1000) : null;
        $patch = [];
        if (self::diagColumnExists('system_diag_actions', 'http_status')) {
            $patch['http_status'] = $status;
        }
        if ($duration !== null && self::diagColumnExists('system_diag_actions', 'duration_ms')) {
            $patch['duration_ms'] = max(0, $duration);
        }
        if ($patch === []) {
            return;
        }
        try {
            db()->update('system_diag_actions', $patch, 'id = ?', [self::$lastActionId]);
        } catch (Throwable $e) {
            // ignore
        }
    }

    private static function isDuplicatePost(string $module, string $action, ?string $entityId): bool
    {
        if (!self::tablesReady()) {
            return false;
        }
        $user = class_exists('Auth') ? Auth::getCurrentUser() : null;
        $uid = (int) ($user['id'] ?? ($_SESSION['user_id'] ?? 0));
        if ($uid <= 0) {
            return false;
        }
        try {
            $row = db()->fetchOne(
                "SELECT id FROM system_diag_actions
                 WHERE user_id = ? AND module = ? AND action = ?
                   AND (entity_id <=> ?)
                   AND url = ?
                   AND created_at >= DATE_SUB(NOW(), INTERVAL 3 SECOND)
                 ORDER BY id DESC LIMIT 1",
                [$uid, $module, $action, $entityId, self::safeUrl()]
            );
            return !empty($row['id']);
        } catch (Throwable $e) {
            return false;
        }
    }

    private static function referrerModule(): string
    {
        $ref = (string) ($_SERVER['HTTP_REFERER'] ?? '');
        if ($ref === '') {
            return '';
        }
        $path = (string) (parse_url($ref, PHP_URL_PATH) ?? '');
        if (preg_match('#/modules/([^/]+)/#', $path, $m)) {
            return $m[1];
        }
        $base = basename($path, '.php');
        return $base !== '' ? $base : '';
    }

    private static function diagColumnExists(string $table, string $column): bool
    {
        static $cache = [];
        $key = $table . '.' . $column;
        if (array_key_exists($key, $cache)) {
            return $cache[$key];
        }
        try {
            $cache[$key] = function_exists('db') && db()->columnExists($table, $column);
        } catch (Throwable $e) {
            $cache[$key] = false;
        }
        return $cache[$key];
    }

    private static function clientEnvSelect(string $table): string
    {
        $sql = '';
        foreach (self::CLIENT_ENV_COLUMNS as $col) {
            if (self::diagColumnExists($table, $col)) {
                $sql .= ', ' . $col;
            }
        }
        return $sql;
    }

    /**
     * @param array<string,mixed> $row
     * @return array<string,mixed>
     */
    private static function applyClientEnvColumns(string $table, array $row, ?string $screen = null): array
    {
        $ctx = self::clientContext($screen);
        $lengths = [
            'user_agent' => 500,
            'os' => 80,
            'os_version' => 40,
            'browser' => 40,
            'browser_version' => 40,
            'device' => 20,
            'screen' => 40,
        ];
        foreach ($lengths as $col => $len) {
            if (!self::diagColumnExists($table, $col)) {
                continue;
            }
            $value = $ctx[$col] ?? null;
            if ($value === null || $value === '') {
                continue;
            }
            $row[$col] = system_control_clip((string) $value, $len);
        }
        return $row;
    }

    /**
     * @return array{user_agent:?string,os:?string,os_version:?string,browser:?string,browser_version:?string,device:?string,screen:?string}
     */
    private static function clientContext(?string $screen = null): array
    {
        static $base = null;
        if ($base === null) {
            $base = self::parseUserAgent((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
        }
        $ctx = $base;
        $clean = $screen !== null ? self::sanitizeScreen($screen) : '';
        if ($clean !== '') {
            $ctx['screen'] = $clean;
        }
        return $ctx;
    }

    /**
     * Einfacher UA-Parser (ohne Library).
     *
     * @return array{user_agent:?string,os:?string,os_version:?string,browser:?string,browser_version:?string,device:?string,screen:?string}
     */
    public static function parseUserAgent(string $ua): array
    {
        $ua = trim($ua);
        $out = [
            'user_agent' => $ua !== '' ? system_control_clip($ua, 500) : null,
            'os' => null,
            'os_version' => null,
            'browser' => null,
            'browser_version' => null,
            'device' => null,
            'screen' => null,
        ];
        if ($ua === '') {
            return $out;
        }

        if (preg_match('/Windows NT 10\.0/i', $ua)) {
            $out['os'] = preg_match('/Windows 11/i', $ua) ? 'Windows 11' : 'Windows 10';
            $out['os_version'] = '10.0';
        } elseif (preg_match('/Windows NT 6\.3/i', $ua)) {
            $out['os'] = 'Windows 8.1';
            $out['os_version'] = '6.3';
        } elseif (preg_match('/Windows NT 6\.2/i', $ua)) {
            $out['os'] = 'Windows 8';
            $out['os_version'] = '6.2';
        } elseif (preg_match('/Windows NT 6\.1/i', $ua)) {
            $out['os'] = 'Windows 7';
            $out['os_version'] = '6.1';
        } elseif (preg_match('/Windows NT (\d+(?:\.\d+)?)/i', $ua, $m)) {
            $out['os'] = 'Windows';
            $out['os_version'] = $m[1];
        } elseif (preg_match('/Windows/i', $ua)) {
            $out['os'] = 'Windows';
        } elseif (preg_match('/Android\s+([0-9.]+)/i', $ua, $m)) {
            $out['os'] = 'Android';
            $out['os_version'] = $m[1];
        } elseif (preg_match('/Android/i', $ua)) {
            $out['os'] = 'Android';
        } elseif (preg_match('/(?:iPhone|iPad|iPod).*OS\s+(\d+(?:[._]\d+)*)/i', $ua, $m)) {
            $out['os'] = preg_match('/iPad/i', $ua) ? 'iPadOS' : 'iOS';
            $out['os_version'] = str_replace('_', '.', $m[1]);
        } elseif (preg_match('/Mac OS X\s+(\d+(?:[._]\d+)*)/i', $ua, $m)) {
            $out['os'] = 'macOS';
            $out['os_version'] = str_replace('_', '.', $m[1]);
        } elseif (preg_match('/Macintosh|Mac OS X/i', $ua)) {
            $out['os'] = 'macOS';
        } elseif (preg_match('/CrOS(?:\s+\S+\s+([0-9.]+))?/i', $ua, $m)) {
            $out['os'] = 'Chrome OS';
            $out['os_version'] = $m[1] ?? null;
        } elseif (preg_match('/Linux/i', $ua)) {
            $out['os'] = 'Linux';
        }

        if (preg_match('/iPad|Tablet|PlayBook|Silk/i', $ua) || (preg_match('/Android/i', $ua) && !preg_match('/Mobile/i', $ua))) {
            $out['device'] = 'tablet';
        } elseif (preg_match('/Mobi|iPhone|iPod|Android.*Mobile|webOS|BlackBerry|IEMobile/i', $ua)) {
            $out['device'] = 'mobile';
        } else {
            $out['device'] = 'desktop';
        }

        if (preg_match('/(?:EdgA|EdgiOS|Edge|Edg)\/([0-9.]+)/i', $ua, $m)) {
            $out['browser'] = 'Edge';
            $out['browser_version'] = $m[1];
        } elseif (preg_match('/(?:OPR|Opera)\/([0-9.]+)/i', $ua, $m)) {
            $out['browser'] = 'Opera';
            $out['browser_version'] = $m[1];
        } elseif (preg_match('/(?:Chrome|CriOS)\/([0-9.]+)/i', $ua, $m) && !preg_match('/Edg/i', $ua)) {
            $out['browser'] = 'Chrome';
            $out['browser_version'] = $m[1];
        } elseif (preg_match('/(?:Firefox|FxiOS)\/([0-9.]+)/i', $ua, $m)) {
            $out['browser'] = 'Firefox';
            $out['browser_version'] = $m[1];
        } elseif (preg_match('/Version\/([0-9.]+).*Safari/i', $ua, $m) || (preg_match('/Safari\//i', $ua) && !preg_match('/Chrome|Chromium|CriOS|Android/i', $ua))) {
            $out['browser'] = 'Safari';
            if (preg_match('/Version\/([0-9.]+)/i', $ua, $v)) {
                $out['browser_version'] = $v[1];
            }
        }

        return $out;
    }

    private static function sanitizeScreen(?string $screen): string
    {
        $screen = trim((string) $screen);
        if ($screen === '') {
            return '';
        }
        if (!preg_match('/^(\d{1,5})\s*[x×]\s*(\d{1,5})(?:\s*@\s*(\d(?:\.\d{1,2})?))?$/u', $screen, $m)) {
            return '';
        }
        $out = $m[1] . '×' . $m[2];
        if (!empty($m[3])) {
            $out .= '@' . $m[3];
        }
        return $out;
    }

    private static function sanitizeMessage(string $message): string
    {
        $message = trim(str_replace(["\0", "\r"], '', $message));
        $message = self::redact($message);
        return system_control_clip($message, 2000);
    }

    private static function normalizeDateTime(string $value): ?string
    {
        $value = trim(str_replace('T', ' ', $value));
        if ($value === '') {
            return null;
        }
        $ts = strtotime($value);
        if ($ts === false) {
            return null;
        }
        return date('Y-m-d H:i:s', $ts);
    }

    private static function ts($value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        $t = strtotime((string) $value);
        return $t === false ? null : $t;
    }

    private static function redact(string $text): string
    {
        if (class_exists('AppLogRedactor')) {
            return AppLogRedactor::text($text);
        }
        $text = preg_replace('/(?i)(password|passwd|passwort|smtp_pass|token|secret|authorization|cookie|api[_-]?key|bearer)\s*[:=]\s*\S+/', '$1=[redacted]', $text) ?? $text;
        $text = preg_replace('/(?i)(PHPSESSID|crm_session)=[^;\s]+/', '$1=[redacted]', $text) ?? $text;
        return $text;
    }

    private static function shouldSkipLogMessage(string $message): bool
    {
        return (bool) preg_match('/(?i)(password_hash|smtp_pass|client_secret|refresh_token|access_token)/', $message);
    }

    private static function shortPath(string $file): string
    {
        $file = str_replace('\\', '/', $file);
        $root = str_replace('\\', '/', (string) dirname(__DIR__));
        if ($root !== '' && strpos($file, $root) === 0) {
            return ltrim(substr($file, strlen($root)), '/');
        }
        return basename($file);
    }

    private static function safeUrl(): string
    {
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? ($_SERVER['SCRIPT_NAME'] ?? ''));
        $uri = strtok($uri, '#') ?: $uri;
        $parts = parse_url($uri);
        $path = (string) ($parts['path'] ?? $uri);
        $query = (string) ($parts['query'] ?? '');
        if ($query !== '') {
            parse_str($query, $q);
            foreach (array_keys($q) as $key) {
                if (preg_match('/(?i)(pass|token|secret|key|cookie|auth)/', (string) $key)) {
                    unset($q[$key]);
                }
            }
            $query = http_build_query($q);
        }
        $out = $path . ($query !== '' ? '?' . $query : '');
        return system_control_clip($out, 500);
    }

    private static function safeUsername($name): ?string
    {
        $name = trim((string) $name);
        return $name !== '' ? system_control_clip($name, 50) : null;
    }

    private static function moduleFromScript(string $script): string
    {
        if (preg_match('#/modules/([^/]+)/#', $script, $m)) {
            return $m[1];
        }
        $base = basename($script, '.php');
        return $base !== '' ? $base : 'app';
    }

    private static function requestActionName(): string
    {
        if (!empty($_POST['save_action'])) {
            return 'save:' . preg_replace('/[^a-z0-9_]/i', '', (string) $_POST['save_action']);
        }
        foreach ($_POST as $key => $value) {
            $key = (string) $key;
            if (preg_match('/(?i)(pass|token|secret|csrf|hash)/', $key)) {
                continue;
            }
            if (preg_match('/^(save_|delete_|create_|import_|run_|start_|reset_|deactivate_)/', $key)) {
                return system_control_clip($key, 80);
            }
        }
        return 'post';
    }

    private static function requestEntityId(): ?string
    {
        foreach (['id', 'entity_id', 'invoice_id', 'offer_id', 'order_id', 'customer_id', 'article_id', 'user_id', 'project_id'] as $key) {
            if (!empty($_POST[$key]) && !is_array($_POST[$key])) {
                return system_control_clip((string) $_POST[$key], 40);
            }
            if (!empty($_GET[$key]) && !is_array($_GET[$key])) {
                return system_control_clip((string) $_GET[$key], 40);
            }
        }
        return null;
    }

    private static function wantsJson(): bool
    {
        $accept = (string) ($_SERVER['HTTP_ACCEPT'] ?? '');
        $xr = (string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '');
        return stripos($accept, 'application/json') !== false
            || strcasecmp($xr, 'XMLHttpRequest') === 0
            || !empty($_SERVER['HTTP_X_CRM_AUTOSAVE']);
    }

    private static function jsonExit(int $code, string $message): void
    {
        http_response_code($code);
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode(['ok' => false, 'message' => $message], JSON_UNESCAPED_UNICODE);
        exit;
    }

    private static function loginUrl(): string
    {
        $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
        if (preg_match('#^(.*?)/modules/#', $script, $m)) {
            return preg_replace('#/+#', '/', $m[1] . '/login.php');
        }
        $dir = rtrim(str_replace('\\', '/', dirname($script)), '/');
        return preg_replace('#/+#', '/', ($dir === '' || $dir === '/' ? '' : $dir) . '/login.php');
    }

    private static function maintenanceEmailHtml(string $message, string $from, string $to): string
    {
        $fromL = date('d.m.Y H:i', strtotime($from));
        $toL = date('d.m.Y H:i', strtotime($to));
        $safe = nl2br(htmlspecialchars($message, ENT_QUOTES, 'UTF-8'));
        return '<p>' . $safe . '</p><p><strong>Zeitraum:</strong> ' . htmlspecialchars($fromL) . ' – ' . htmlspecialchars($toL) . '</p>'
            . '<p>In diesem Zeitraum haben Administratoren und der Masteruser Zugang zum CRM.</p>';
    }

    private static function maintenanceEmailText(string $message, string $from, string $to): string
    {
        $fromL = date('d.m.Y H:i', strtotime($from));
        $toL = date('d.m.Y H:i', strtotime($to));
        return $message . "\n\nZeitraum: " . $fromL . ' – ' . $toL . "\nIn diesem Zeitraum haben Administratoren und der Masteruser Zugang zum CRM.\n";
    }
}
