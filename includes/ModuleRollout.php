<?php
/**
 * Modul-Rollout-Status (Master-Steuerung)
 *
 * development  → nur Master
 * testing      → Master + Whitelist (User-IDs)
 * published    → alle (weiterhin Modulrecht + Lizenz)
 *
 * Default für unbekannte/fehlende Keys: published (keine Regression).
 */
declare(strict_types=1);

class ModuleRollout
{
    public const SETTING_KEY = 'module_rollout_status';

    public const STATUS_DEVELOPMENT = 'development';
    public const STATUS_TESTING = 'testing';
    public const STATUS_PUBLISHED = 'published';

    /** @var array<string, array{status:string,testers:list<int>}>|null */
    private static $cache = null;

    /**
     * @return array<string, string> status => Label (DE)
     */
    public static function statusLabels(): array
    {
        return [
            self::STATUS_DEVELOPMENT => 'In Entwicklung',
            self::STATUS_TESTING => 'Testphase',
            self::STATUS_PUBLISHED => 'Veröffentlicht',
        ];
    }

    public static function normalizeStatus(string $status): string
    {
        $status = strtolower(trim($status));
        if ($status === self::STATUS_DEVELOPMENT || $status === self::STATUS_TESTING || $status === self::STATUS_PUBLISHED) {
            return $status;
        }
        return self::STATUS_PUBLISHED;
    }

    /**
     * @return array<string, array{status:string,testers:list<int>}>
     */
    public static function getAll(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }

        require_once dirname(__DIR__) . '/modules/settings/settings.class.php';
        $catalog = Settings::getModulePermissionCatalog();
        $defaults = [];
        foreach (array_keys($catalog) as $moduleKey) {
            $defaults[(string) $moduleKey] = [
                'status' => self::STATUS_PUBLISHED,
                'testers' => [],
            ];
        }

        $raw = (string) Settings::get(self::SETTING_KEY, '');
        if ($raw === '') {
            self::$cache = $defaults;
            return self::$cache;
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            self::$cache = $defaults;
            return self::$cache;
        }

        foreach ($defaults as $moduleKey => $_row) {
            if (!isset($decoded[$moduleKey]) || !is_array($decoded[$moduleKey])) {
                continue;
            }
            $status = self::normalizeStatus((string) ($decoded[$moduleKey]['status'] ?? self::STATUS_PUBLISHED));
            $testers = [];
            $rawTesters = $decoded[$moduleKey]['testers'] ?? [];
            if (is_array($rawTesters)) {
                foreach ($rawTesters as $id) {
                    $id = (int) $id;
                    if ($id > 0) {
                        $testers[$id] = $id;
                    }
                }
            }
            $defaults[$moduleKey] = [
                'status' => $status,
                'testers' => array_values($testers),
            ];
        }

        self::$cache = $defaults;
        return self::$cache;
    }

    public static function getStatus(string $moduleKey): string
    {
        $all = self::getAll();
        if (!isset($all[$moduleKey])) {
            return self::STATUS_PUBLISHED;
        }
        return self::normalizeStatus((string) ($all[$moduleKey]['status'] ?? self::STATUS_PUBLISHED));
    }

    /**
     * Deutsches Status-Label (inkl. „Veröffentlicht“).
     */
    public static function getStatusLabel(string $moduleKey): string
    {
        $labels = self::statusLabels();
        $status = self::getStatus($moduleKey);
        return $labels[$status] ?? $labels[self::STATUS_PUBLISHED];
    }

    /**
     * Badge nur bei In Entwicklung / Testphase (nicht bei Veröffentlicht).
     */
    public static function shouldShowStatusBadge(string $moduleKey): bool
    {
        $moduleKey = trim($moduleKey);
        if ($moduleKey === '') {
            return false;
        }
        $status = self::getStatus($moduleKey);
        return $status === self::STATUS_DEVELOPMENT || $status === self::STATUS_TESTING;
    }

    /**
     * Kurzes DE-Label für Badge, oder leer wenn veröffentlicht / unbekannt.
     */
    public static function getBadgeLabel(string $moduleKey): string
    {
        if (!self::shouldShowStatusBadge($moduleKey)) {
            return '';
        }
        return self::getStatusLabel($moduleKey);
    }

    /**
     * HTML-Badge für Navigation / Modul-Header (leer wenn veröffentlicht).
     */
    public static function renderStatusBadgeHtml(string $moduleKey): string
    {
        $label = self::getBadgeLabel($moduleKey);
        if ($label === '') {
            return '';
        }
        $status = self::getStatus($moduleKey);
        $escLabel = htmlspecialchars($label, ENT_QUOTES, 'UTF-8');
        $escStatus = htmlspecialchars($status, ENT_QUOTES, 'UTF-8');
        return '<span class="module-status-badge module-status-badge--' . $escStatus
            . '" title="' . $escLabel . '">' . $escLabel . '</span>';
    }

    /**
     * Nav-Item-Key → Modulrecht-/Rollout-Key (z. B. pipeline → customers).
     */
    public static function resolveKeyFromNavItem(string $navKey): string
    {
        $navKey = trim($navKey);
        if ($navKey === '') {
            return '';
        }
        static $map = [
            'crm_suite' => 'customers',
            'pipeline' => 'customers',
            'appointments' => 'customers',
            'leads' => 'customers',
            'calendar' => 'projects',
            'mobile_time' => 'projects',
            'vk_markup' => 'articles',
            'categories' => 'articles',
            'purchase_suggestions' => 'purchase_orders',
            'media' => 'website',
            'pool_shop' => 'website',
            'translations' => 'website',
            'shop_settings' => 'articles',
            'shop_price_lists' => 'articles',
            'shop_accounts' => 'articles',
        ];
        return $map[$navKey] ?? $navKey;
    }

    /**
     * Modul-Ordner (basename von dirname(PHP_SELF)) → Rollout-Key.
     */
    public static function resolveKeyFromModuleDir(string $moduleDir): string
    {
        $moduleDir = trim($moduleDir);
        if ($moduleDir === '' || $moduleDir === '.' || $moduleDir === '..') {
            return '';
        }
        static $map = [
            'crm_suite' => 'customers',
            'crm_tasks' => 'customers',
            'crm-erp' => 'dashboard',
            'time' => 'projects',
            'shop' => 'articles',
            'pool_shop' => 'website',
            'trash' => 'administration',
            'users' => 'administration',
            'settings' => 'administration',
            'labels' => 'labels',
        ];
        return $map[$moduleDir] ?? $moduleDir;
    }

    /**
     * @return list<int>
     */
    public static function getTesters(string $moduleKey): array
    {
        $all = self::getAll();
        if (!isset($all[$moduleKey])) {
            return [];
        }
        $testers = $all[$moduleKey]['testers'] ?? [];
        return is_array($testers) ? array_values(array_map('intval', $testers)) : [];
    }

    /**
     * Rollout erlaubt Zugriff? (unabhängig von Modulrecht/Lizenz)
     * Master bypassed immer.
     *
     * @param array<string,mixed>|null $user
     */
    public static function canAccess(string $moduleKey, ?array $user = null): bool
    {
        $moduleKey = trim($moduleKey);
        if ($moduleKey === '') {
            return true;
        }

        if (class_exists('Auth') && method_exists('Auth', 'isMasterUser') && Auth::isMasterUser($user)) {
            return true;
        }

        $status = self::getStatus($moduleKey);
        if ($status === self::STATUS_PUBLISHED) {
            return true;
        }
        if ($status === self::STATUS_DEVELOPMENT) {
            return false;
        }

        // testing
        $userId = self::resolveUserId($user);
        if ($userId <= 0) {
            return false;
        }
        return in_array($userId, self::getTesters($moduleKey), true);
    }

    /**
     * Sichtbarkeit in Navigation – gleiche Logik wie canAccess.
     *
     * @param array<string,mixed>|null $user
     */
    public static function isVisibleInNav(string $moduleKey, ?array $user = null): bool
    {
        return self::canAccess($moduleKey, $user);
    }

    /**
     * Speichern aus Master-UI.
     * Erwartet: module_rollout[moduleKey][status], module_rollout[moduleKey][testers][]
     *
     * @param array<string,mixed> $posted
     */
    public static function saveFromPost(array $posted): bool
    {
        require_once dirname(__DIR__) . '/modules/settings/settings.class.php';
        $catalog = Settings::getModulePermissionCatalog();
        $normalized = [];

        foreach (array_keys($catalog) as $moduleKey) {
            $moduleKey = (string) $moduleKey;
            $row = $posted[$moduleKey] ?? [];
            if (!is_array($row)) {
                $row = [];
            }
            $status = self::normalizeStatus((string) ($row['status'] ?? self::STATUS_PUBLISHED));
            $testers = [];
            if ($status === self::STATUS_TESTING) {
                $rawTesters = $row['testers'] ?? [];
                if (is_array($rawTesters)) {
                    foreach ($rawTesters as $id) {
                        $id = (int) $id;
                        if ($id > 0) {
                            $testers[$id] = $id;
                        }
                    }
                }
            }
            $normalized[$moduleKey] = [
                'status' => $status,
                'testers' => array_values($testers),
            ];
        }

        $ok = Settings::set(self::SETTING_KEY, json_encode($normalized, JSON_UNESCAPED_UNICODE));
        self::$cache = null;
        return (bool) $ok;
    }

    /**
     * Fehlende Keys mit Default „published“ persistieren (Migration / neue Module).
     */
    public static function ensureDefaults(): void
    {
        require_once dirname(__DIR__) . '/modules/settings/settings.class.php';
        $catalog = Settings::getModulePermissionCatalog();
        $raw = (string) Settings::get(self::SETTING_KEY, '');
        $decoded = [];
        if ($raw !== '') {
            $tmp = json_decode($raw, true);
            if (is_array($tmp)) {
                $decoded = $tmp;
            }
        }

        $changed = ($raw === '' || !is_array(json_decode($raw, true)));
        foreach (array_keys($catalog) as $moduleKey) {
            $moduleKey = (string) $moduleKey;
            if (isset($decoded[$moduleKey]) && is_array($decoded[$moduleKey]) && isset($decoded[$moduleKey]['status'])) {
                continue;
            }
            $decoded[$moduleKey] = [
                'status' => self::STATUS_PUBLISHED,
                'testers' => [],
            ];
            $changed = true;
        }

        if ($changed) {
            Settings::set(self::SETTING_KEY, json_encode($decoded, JSON_UNESCAPED_UNICODE));
            self::$cache = null;
        }
    }

    public static function clearCache(): void
    {
        self::$cache = null;
    }

    /**
     * @param array<string,mixed>|null $user
     */
    private static function resolveUserId(?array $user): int
    {
        if (is_array($user) && isset($user['id'])) {
            return (int) $user['id'];
        }
        if (isset($_SESSION['user_id'])) {
            return (int) $_SESSION['user_id'];
        }
        if (class_exists('Auth') && method_exists('Auth', 'getCurrentUser')) {
            $current = Auth::getCurrentUser();
            if (is_array($current) && isset($current['id'])) {
                return (int) $current['id'];
            }
        }
        return 0;
    }
}
