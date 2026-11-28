<?php
/**
 * Benutzer-Presence (online / zuletzt gesehen).
 * Getrennt vom Diagnose-/Error-Log. Keine Session-IDs oder IPs.
 */

class Presence
{
    /** Online, wenn last_seen jünger als dieser Wert ist. */
    public const ONLINE_SECONDS = 120;

    /** Heartbeat kommt alle 4s – last_seen nicht jedes Mal schreiben. */
    public const TOUCH_THROTTLE_SECONDS = 20;

    /** @var bool|null */
    private static $ready = null;

    public static function onlineSeconds(): int
    {
        return self::ONLINE_SECONDS;
    }

    public static function canView(): bool
    {
        return class_exists('Auth') && Auth::isLoggedIn() && Auth::isAdmin();
    }

    public static function isReady(): bool
    {
        if (self::$ready !== null) {
            return self::$ready;
        }
        self::$ready = false;
        try {
            self::$ready = function_exists('db')
                && db()->tableExists('users')
                && db()->columnExists('users', 'last_seen');
        } catch (Throwable $e) {
            self::$ready = false;
        }
        return self::$ready;
    }

    /**
     * Heartbeat / Login: last_seen des aktuellen Users setzen.
     * Gekickte Sessions (force_save_logout fällig) dürfen last_seen nicht erneuern.
     */
    public static function touch(bool $force = false): void
    {
        if (!self::isReady() || !class_exists('Auth') || !Auth::isLoggedIn()) {
            return;
        }
        if (self::currentUserMustStayOffline()) {
            return;
        }
        $uid = (int) ($_SESSION['user_id'] ?? 0);
        if ($uid < 1) {
            return;
        }
        $now = time();
        if (!$force && !empty($_SESSION['presence_touched_at'])) {
            if (($now - (int) $_SESSION['presence_touched_at']) < self::TOUCH_THROTTLE_SECONDS) {
                return;
            }
        }
        try {
            db()->update('users', ['last_seen' => date('Y-m-d H:i:s')], 'id = ?', [$uid]);
            $_SESSION['presence_touched_at'] = $now;
        } catch (Throwable $e) {
            // Presence darf den Request nicht killen
        }
    }

    /**
     * last_seen des aktuellen Users löschen (Force-Logout). Master bleibt unberührt.
     */
    public static function markCurrentUserOffline(): void
    {
        if (class_exists('Auth') && Auth::canOperateSystemControl()) {
            return;
        }
        $uid = (int) ($_SESSION['user_id'] ?? 0);
        self::clearLastSeenForUser($uid);
    }

    public static function clearLastSeenForUser(int $uid): void
    {
        if (!self::isReady() || $uid < 1) {
            return;
        }
        try {
            if (class_exists('Auth')) {
                $row = db()->fetchOne('SELECT * FROM users WHERE id = ?', [$uid]);
                if ($row && Auth::canOperateSystemControl($row)) {
                    return;
                }
            }
            db()->update('users', ['last_seen' => null], 'id = ?', [$uid]);
        } catch (Throwable $e) {
            // Presence darf den Request nicht killen
        }
    }

    /**
     * Fällige Zwangsabmeldung: last_seen der gekickten User (nicht Master) auf NULL.
     * Wer sich danach neu angemeldet hat (last_login >= force_logout_at), bleibt online.
     */
    public static function markForcedUsersOffline(): void
    {
        if (!self::isReady() || !self::hasForceLogoutColumn()) {
            return;
        }
        $master = class_exists('Auth') ? Auth::masterUsername() : 'Master';
        try {
            db()->query(
                'UPDATE users SET last_seen = NULL
                 WHERE username <> ?
                   AND (role IS NULL OR role <> ?)
                   AND force_logout_at IS NOT NULL
                   AND force_logout_at <= NOW()
                   AND (last_login IS NULL OR last_login < force_logout_at)',
                [$master, 'admin']
            );
        } catch (Throwable $e) {
            // Presence darf den Request nicht killen
        }
    }

    /**
     * Eine Regel für API und alle Listen:
     * online = last_seen jünger als ONLINE_SECONDS
     *        UND keine fällige Zwangsabmeldung ohne späteren Login.
     */
    public static function isOnlineFromRow(array $row, ?int $now = null): bool
    {
        $now = $now ?? time();
        if (self::isForcedOffline($row, $now)) {
            return false;
        }
        $lastTs = self::ts($row['last_seen'] ?? null);
        if ($lastTs === null) {
            return false;
        }
        $age = $now - $lastTs;
        return $age >= 0 && $age < self::ONLINE_SECONDS;
    }

    /**
     * Offline, wenn force_logout_at fällig ist und last_login nicht danach liegt.
     * Master ist nie forced-offline.
     */
    public static function isForcedOffline(array $row, ?int $now = null): bool
    {
        if (class_exists('Auth') && Auth::isMasterAccount($row)) {
            return false;
        }
        $now = $now ?? time();
        $forceTs = self::ts($row['force_logout_at'] ?? null);
        if ($forceTs === null || $forceTs > $now) {
            return false;
        }
        $loginTs = self::ts($row['last_login'] ?? null);
        return $loginTs === null || $loginTs < $forceTs;
    }

    /**
     * @return array{ok:bool,message?:string,online_seconds?:int,online_count?:int,users?:list<array<string,mixed>>}
     */
    public static function payloadForViewer(): array
    {
        if (!class_exists('Auth') || !Auth::isLoggedIn()) {
            return ['ok' => false, 'message' => 'Nicht angemeldet.'];
        }
        if (!Auth::isAdmin()) {
            return ['ok' => false, 'message' => 'Keine Berechtigung.'];
        }
        if (!self::isReady()) {
            return [
                'ok' => true,
                'online_seconds' => self::ONLINE_SECONDS,
                'online_count' => 0,
                'users' => [],
            ];
        }

        self::markForcedUsersOffline();

        $isMaster = Auth::isMasterUser();
        $cols = 'id, username, first_name, last_name, role, is_active, last_seen';
        if (self::hasForceLogoutColumn()) {
            $cols .= ', force_logout_at';
        }
        if (self::hasLastLoginColumn()) {
            $cols .= ', last_login';
        }
        $sql = 'SELECT ' . $cols . ' FROM users';
        if (!$isMaster) {
            $sql .= ' WHERE ' . Auth::sqlExcludeMaster();
        }
        $sql .= ' ORDER BY last_name, first_name, username';

        try {
            $rows = db()->fetchAll($sql) ?: [];
        } catch (Throwable $e) {
            return ['ok' => false, 'message' => 'Presence nicht verfügbar.'];
        }

        $now = time();
        $users = [];
        foreach ($rows as $row) {
            if (!$isMaster && Auth::isMasterAccount($row)) {
                continue;
            }
            $lastSeen = trim((string) ($row['last_seen'] ?? ''));
            $lastTs = $lastSeen !== '' ? strtotime($lastSeen) : false;
            $online = self::isOnlineFromRow($row, $now);
            $name = trim((string) ($row['first_name'] ?? '') . ' ' . (string) ($row['last_name'] ?? ''));
            if ($name === '') {
                $name = (string) ($row['username'] ?? '');
            }
            $users[] = [
                'id' => (int) ($row['id'] ?? 0),
                'name' => $name,
                'username' => (string) ($row['username'] ?? ''),
                'role' => (string) ($row['role'] ?? 'user'),
                'role_label' => self::roleLabel($row),
                'last_seen' => $lastTs !== false ? date('c', $lastTs) : null,
                'last_seen_label' => self::formatLastSeen($lastTs, $now),
                'online' => $online,
            ];
        }

        usort($users, static function ($a, $b) {
            if (!empty($a['online']) !== !empty($b['online'])) {
                return !empty($b['online']) ? 1 : -1;
            }
            $ta = $a['last_seen'] ?? '';
            $tb = $b['last_seen'] ?? '';
            if ($ta !== $tb) {
                return strcmp((string) $tb, (string) $ta);
            }
            return strcasecmp((string) $a['name'], (string) $b['name']);
        });

        $onlineCount = 0;
        foreach ($users as $u) {
            if (!empty($u['online'])) {
                $onlineCount++;
            }
        }

        return [
            'ok' => true,
            'online_seconds' => self::ONLINE_SECONDS,
            'online_count' => $onlineCount,
            'users' => $users,
        ];
    }

    /**
     * @param array<string,mixed> $user
     */
    public static function roleLabel(array $user): string
    {
        if (class_exists('Auth') && Auth::isMasterAccount($user)) {
            return 'Masteruser';
        }
        $labels = [
            'admin' => 'Administrator',
            'manager' => 'Manager',
            'user' => 'Benutzer',
        ];
        $role = (string) ($user['role'] ?? 'user');
        return $labels[$role] ?? $role;
    }

    /**
     * @param int|false|null $lastTs
     */
    public static function formatLastSeen($lastTs, ?int $now = null): string
    {
        if ($lastTs === false || $lastTs === null) {
            return 'noch nie';
        }
        $now = $now ?? time();
        $age = $now - (int) $lastTs;
        if ($age < 15) {
            return 'gerade eben';
        }
        if ($age < 60) {
            return 'vor ' . $age . ' Sekunden';
        }
        if ($age < 120) {
            return 'vor 1 Minute';
        }
        if ($age < 3600) {
            return 'vor ' . (int) floor($age / 60) . ' Minuten';
        }
        if (date('Y-m-d', (int) $lastTs) === date('Y-m-d', $now)) {
            return 'heute, ' . date('H:i', (int) $lastTs);
        }
        if (date('Y-m-d', (int) $lastTs) === date('Y-m-d', $now - 86400)) {
            return 'gestern, ' . date('H:i', (int) $lastTs);
        }
        return date('d.m.Y H:i', (int) $lastTs);
    }

    private static function currentUserMustStayOffline(): bool
    {
        if (!class_exists('Auth') || !Auth::isLoggedIn() || Auth::canOperateSystemControl()) {
            return false;
        }
        if (!class_exists('SystemControl')) {
            return false;
        }
        try {
            return SystemControl::shouldKickSession();
        } catch (Throwable $e) {
            return false;
        }
    }

    private static function hasForceLogoutColumn(): bool
    {
        static $has = null;
        if ($has !== null) {
            return $has;
        }
        $has = false;
        try {
            $has = function_exists('db') && db()->columnExists('users', 'force_logout_at');
        } catch (Throwable $e) {
            $has = false;
        }
        return $has;
    }

    private static function hasLastLoginColumn(): bool
    {
        static $has = null;
        if ($has !== null) {
            return $has;
        }
        $has = false;
        try {
            $has = function_exists('db') && db()->columnExists('users', 'last_login');
        } catch (Throwable $e) {
            $has = false;
        }
        return $has;
    }

    /** @param mixed $value */
    private static function ts($value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        $t = strtotime((string) $value);
        return $t === false ? null : $t;
    }
}
