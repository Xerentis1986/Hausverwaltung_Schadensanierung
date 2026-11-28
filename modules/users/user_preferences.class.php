<?php
/**
 * Benutzerbezogene Einstellungen (JSON in users.preferences)
 */
declare(strict_types=1);

class UserPreferences
{
    /** @param mixed $default */
    public static function get(int $userId, string $key, $default = null)
    {
        if ($userId <= 0 || $key === '') {
            return $default;
        }
        $prefs = self::load($userId);
        return array_key_exists($key, $prefs) ? $prefs[$key] : $default;
    }

    /** @param mixed $value */
    public static function set(int $userId, string $key, $value): void
    {
        if ($userId <= 0 || $key === '') {
            return;
        }
        $prefs = self::load($userId);
        $prefs[$key] = $value;
        self::save($userId, $prefs);
    }

    /** @return array<string,mixed> */
    private static function load(int $userId): array
    {
        if (!function_exists('db')) {
            return [];
        }
        $db = db();
        if (!$db->tableExists('users') || !$db->columnExists('users', 'preferences')) {
            return [];
        }
        $row = $db->fetchOne('SELECT preferences FROM users WHERE id = ?', [$userId]);
        if (!$row || empty($row['preferences'])) {
            return [];
        }
        $decoded = json_decode((string) $row['preferences'], true);
        return is_array($decoded) ? $decoded : [];
    }

    /** @param array<string,mixed> $prefs */
    private static function save(int $userId, array $prefs): void
    {
        if (!function_exists('db')) {
            return;
        }
        $db = db();
        if (!$db->tableExists('users') || !$db->columnExists('users', 'preferences')) {
            return;
        }
        $json = json_encode($prefs, JSON_UNESCAPED_UNICODE);
        $db->update('users', ['preferences' => $json], 'id = ?', [$userId]);
    }
}
