<?php
/**
 * Modul-Registry: Discovery, Installation, Aktivierung (Perfex-Style)
 */

require_once __DIR__ . '/Hook.php';
require_once __DIR__ . '/ModuleManifest.php';

class ModuleManager
{
    /** Verzeichnisse ohne eigenes Modul-Paket */
    private static $skipDirs = [
        'addons', '_template', 'documents', 'common', 'layouts',
    ];

    /** Legacy-Kernmodule (bis jedes Modul eine module.json hat) */
    private static $legacyCoreMap = [
        'customers' => 'customers',
        'offers' => 'offers',
        'orders' => 'orders',
        'invoices' => 'invoices',
        'delivery_notes' => 'delivery_notes',
        'issue_slips' => 'issue_slips',
        'warehouse_worker' => 'warehouse_worker',
        'reminders' => 'reminders',
        'expenses' => 'expenses',
        'payments' => 'payments',
        'cashbook' => 'cashbook',
        'projects' => 'projects',
        'time' => 'projects',
        'maintenance' => 'maintenance',
        'trockenlegung' => 'trockenlegung',
        'controlling' => 'controlling',
        'reports' => 'reports',
        'articles' => 'articles',
        'labels' => 'articles',
        'pos' => 'pos',
        'mail' => 'mail',
        'inventur' => 'inventur',
        'preispflege' => 'preispflege',
        'stuecklisten' => 'stuecklisten',
        'mehrlager' => 'mehrlager',
        'kundenpreise' => 'kundenpreise',
        'datev' => 'datev',
        'chargen' => 'chargen',
        'servicevertraege' => 'servicevertraege',
        'aussendienst_pro' => 'aussendienst_pro',
        'disposition' => 'disposition',
        'assistant' => 'assistant',
        'suppliers' => 'suppliers',
        'purchase_orders' => 'purchase_orders',
        'help' => 'help',
        'website' => 'website',
        'pool_shop' => 'website',
        'settings' => 'administration',
        'users' => 'administration',
        'trash' => 'administration',
    ];

    private static $booted = false;

    public static function crmRoot(): string
    {
        return dirname(__DIR__, 2);
    }

    public static function boot(): void
    {
        if (self::$booted) {
            return;
        }
        self::$booted = true;
        self::ensureSchema();
        self::syncBundledModules();

        foreach (self::getActiveModules() as $row) {
            $path = self::resolveModulePath($row['slug']);
            if (!$path) {
                continue;
            }
            $bootstrap = $path . '/bootstrap.php';
            if (is_file($bootstrap)) {
                include_once $bootstrap;
            }
        }

        Hook::doAction('modules_booted');
    }

    public static function ensureSchema(): void
    {
        if (!function_exists('db')) {
            return;
        }
        if (db()->tableExists('installed_modules')) {
            return;
        }
        db()->getConnection()->exec("CREATE TABLE installed_modules (
            id INT AUTO_INCREMENT PRIMARY KEY,
            slug VARCHAR(64) NOT NULL UNIQUE,
            name VARCHAR(120) NOT NULL,
            version VARCHAR(32) NOT NULL DEFAULT '1.0.0',
            is_active TINYINT(1) NOT NULL DEFAULT 0,
            is_bundled TINYINT(1) NOT NULL DEFAULT 0,
            manifest_json LONGTEXT NULL,
            installed_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            activated_at DATETIME NULL,
            INDEX idx_active (is_active)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function getInstalledRows(): array
    {
        self::ensureSchema();
        if (!db()->tableExists('installed_modules')) {
            return [];
        }
        return db()->fetchAll('SELECT * FROM installed_modules ORDER BY name ASC');
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function getActiveModules(): array
    {
        self::ensureSchema();
        if (!db()->tableExists('installed_modules')) {
            return [];
        }
        return db()->fetchAll('SELECT * FROM installed_modules WHERE is_active = 1 ORDER BY name ASC');
    }

    public static function isInstalled(string $slug): bool
    {
        $row = db()->fetchOne('SELECT id FROM installed_modules WHERE slug = ?', [$slug]);
        return (bool) $row;
    }

    public static function isActive(string $slug): bool
    {
        $row = db()->fetchOne('SELECT is_active FROM installed_modules WHERE slug = ?', [$slug]);
        return $row && (int) $row['is_active'] === 1;
    }

    /**
     * @return ModuleManifest[]
     */
    public static function discoverFilesystem(): array
    {
        $found = [];
        $roots = [
            self::crmRoot() . '/modules',
            self::crmRoot() . '/modules/addons',
        ];

        foreach ($roots as $root) {
            if (!is_dir($root)) {
                continue;
            }
            foreach (glob($root . '/*', GLOB_ONLYDIR) ?: [] as $dir) {
                $base = basename($dir);
                if (in_array($base, self::$skipDirs, true)) {
                    continue;
                }
                if (strpos(str_replace('\\', '/', $dir), '/modules/offers/modules/') !== false) {
                    continue;
                }
                $manifest = ModuleManifest::fromPath($dir);
                if ($manifest) {
                    $found[$manifest->slug] = $manifest;
                }
            }
        }

        return $found;
    }

    public static function syncBundledModules(): void
    {
        $catalog = self::getLegacyPermissionCatalog();
        foreach (array_keys($catalog) as $key) {
            if ($key === 'dashboard' || $key === 'administration') {
                continue;
            }
            $dir = self::crmRoot() . '/modules/' . self::permissionKeyToDir($key);
            if (!is_dir($dir)) {
                continue;
            }
            if (!self::isInstalled($key)) {
                self::registerModule($key, $catalog[$key], '1.0.0', true, true);
                self::seedPermissionForModule($key);
            }
        }

        foreach (self::discoverFilesystem() as $slug => $manifest) {
            if ($manifest->isBundled() && !self::isInstalled($slug)) {
                self::registerModule(
                    $slug,
                    $manifest->name(),
                    $manifest->version(),
                    true,
                    true,
                    json_encode($manifest->data, JSON_UNESCAPED_UNICODE)
                );
                self::seedPermissionForModule($slug);
            }
        }

        // Neue Catalog-Keys (z. B. inventur) für bestehende Installationen nachziehen
        require_once self::crmRoot() . '/modules/settings/settings.class.php';
        Settings::ensureMissingModulePermissionKeys();
    }

    private static function permissionKeyToDir(string $key): string
    {
        $reverse = array_flip(self::$legacyCoreMap);
        return $reverse[$key] ?? $key;
    }

    private static function registerModule(
        string $slug,
        string $name,
        string $version,
        bool $active,
        bool $bundled,
        ?string $manifestJson = null
    ): void {
        db()->insert('installed_modules', [
            'slug' => $slug,
            'name' => $name,
            'version' => $version,
            'is_active' => $active ? 1 : 0,
            'is_bundled' => $bundled ? 1 : 0,
            'manifest_json' => $manifestJson,
            'activated_at' => $active ? date('Y-m-d H:i:s') : null,
        ]);
    }

    /**
     * @return array{success: bool, message: string}
     */
    public static function install(string $slug): array
    {
        $manifest = self::getManifestBySlug($slug);
        if (!$manifest) {
            return ['success' => false, 'message' => 'Modul nicht gefunden: ' . $slug];
        }

        $errors = $manifest->validate();
        if ($errors) {
            return ['success' => false, 'message' => implode(' ', $errors)];
        }

        if (self::isInstalled($slug)) {
            return ['success' => false, 'message' => 'Modul ist bereits installiert.'];
        }

        $installScript = $manifest->path . '/install.php';
        if (is_file($installScript)) {
            try {
                $result = include $installScript;
                if (is_array($result) && isset($result['success']) && !$result['success']) {
                    return ['success' => false, 'message' => (string) ($result['message'] ?? 'install.php fehlgeschlagen')];
                }
            } catch (Throwable $e) {
                return ['success' => false, 'message' => 'install.php: ' . $e->getMessage()];
            }
        }

        self::registerModule(
            $slug,
            $manifest->name(),
            $manifest->version(),
            false,
            $manifest->isBundled(),
            json_encode($manifest->data, JSON_UNESCAPED_UNICODE)
        );

        Hook::doAction('module_installed', $slug, $manifest);

        $activate = self::activate($slug);
        $msg = 'Modul „' . $manifest->name() . '“ installiert.';
        if ($activate['success']) {
            $msg .= ' ' . $activate['message'];
        }

        return ['success' => true, 'message' => $msg];
    }

    /**
     * @return array{success: bool, message: string}
     */
    public static function activate(string $slug): array
    {
        if (!self::isInstalled($slug)) {
            return ['success' => false, 'message' => 'Modul ist nicht installiert.'];
        }

        $path = self::resolveModulePath($slug);
        if ($path && is_file($path . '/activate.php')) {
            include $path . '/activate.php';
        }

        $manifest = self::getManifestBySlug($slug);
        $updatePayload = [
            'is_active' => 1,
            'activated_at' => date('Y-m-d H:i:s'),
        ];
        if ($manifest) {
            $updatePayload['name'] = $manifest->name();
            $updatePayload['version'] = $manifest->version();
            $updatePayload['manifest_json'] = json_encode($manifest->data, JSON_UNESCAPED_UNICODE);
        }
        db()->update('installed_modules', $updatePayload, 'slug = ?', [$slug]);

        self::seedPermissionForModule($slug);
        Hook::doAction('module_activated', $slug);

        return ['success' => true, 'message' => 'Modul aktiviert.'];
    }

    /**
     * @return array{success: bool, message: string}
     */
    public static function deactivate(string $slug): array
    {
        $row = db()->fetchOne('SELECT is_bundled FROM installed_modules WHERE slug = ?', [$slug]);
        if (!$row) {
            return ['success' => false, 'message' => 'Modul nicht gefunden.'];
        }
        if ((int) $row['is_bundled'] === 1) {
            return ['success' => false, 'message' => 'Kernmodule können nicht deaktiviert werden.'];
        }

        $path = self::resolveModulePath($slug);
        if ($path && is_file($path . '/deactivate.php')) {
            include $path . '/deactivate.php';
        }

        db()->update('installed_modules', ['is_active' => 0], 'slug = ?', [$slug]);
        Hook::doAction('module_deactivated', $slug);

        return ['success' => true, 'message' => 'Modul deaktiviert.'];
    }

    /**
     * @return array{success: bool, message: string}
     */
    public static function uninstall(string $slug): array
    {
        $row = db()->fetchOne('SELECT is_bundled FROM installed_modules WHERE slug = ?', [$slug]);
        if (!$row) {
            return ['success' => false, 'message' => 'Modul nicht gefunden.'];
        }
        if ((int) $row['is_bundled'] === 1) {
            return ['success' => false, 'message' => 'Kernmodule können nicht deinstalliert werden.'];
        }

        $path = self::resolveModulePath($slug);
        if ($path && is_file($path . '/uninstall.php')) {
            include $path . '/uninstall.php';
        }

        db()->delete('installed_modules', 'slug = ?', [$slug]);
        Hook::doAction('module_uninstalled', $slug);

        return ['success' => true, 'message' => 'Modul deinstalliert (Dateien bleiben auf dem Server).'];
    }

    /**
     * ZIP nach modules/addons/{slug}/ entpacken und installieren
     *
     * @return array{success: bool, message: string}
     */
    public static function installFromZip(string $zipPath): array
    {
        if (!class_exists('ZipArchive')) {
            return ['success' => false, 'message' => 'PHP ZipArchive ist nicht verfügbar.'];
        }

        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) {
            return ['success' => false, 'message' => 'ZIP konnte nicht geöffnet werden.'];
        }

        $tempDir = self::crmRoot() . '/uploads/tmp/module_' . bin2hex(random_bytes(8));
        if (!mkdir($tempDir, 0755, true) && !is_dir($tempDir)) {
            $zip->close();
            return ['success' => false, 'message' => 'Temporärverzeichnis konnte nicht erstellt werden.'];
        }

        self::extractZipNormalized($zip, $tempDir);
        $zip->close();

        $moduleRoot = self::detectModuleRoot($tempDir);
        if (!$moduleRoot) {
            self::rrmdir($tempDir);
            return ['success' => false, 'message' => 'Keine module.json im ZIP gefunden.'];
        }

        $manifest = ModuleManifest::fromPath($moduleRoot);
        if (!$manifest) {
            self::rrmdir($tempDir);
            return ['success' => false, 'message' => 'module.json ungültig.'];
        }

        $target = self::crmRoot() . '/modules/addons/' . $manifest->slug;
        if (is_dir($target)) {
            if (self::isInstalled($manifest->slug)) {
                self::rrmdir($tempDir);
                return ['success' => false, 'message' => 'Modul-Ordner existiert bereits: ' . $manifest->slug];
            }
            // Deinstalliert, Dateien noch vorhanden: Temp-Inhalt verwerfen, bestehenden Ordner nutzen
            self::rrmdir($tempDir);
            return self::install($manifest->slug);
        }

        if (!rename($moduleRoot, $target)) {
            self::copyDir($moduleRoot, $target);
            self::rrmdir($tempDir);
        } else {
            @rmdir($tempDir);
        }

        return self::install($manifest->slug);
    }

    /**
     * ZIP entpacken mit normalisierten Pfaden (/) – Windows-ZIPs mit \ funktionieren auf Linux.
     */
    private static function extractZipNormalized(ZipArchive $zip, string $destDir): void
    {
        $destDir = rtrim(str_replace('\\', '/', $destDir), '/') . '/';
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = str_replace('\\', '/', (string) $zip->getNameIndex($i));
            if ($name === '' || strpos($name, '../') !== false) {
                continue;
            }
            if (substr($name, -1) === '/') {
                $dir = $destDir . $name;
                if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
                    throw new RuntimeException('Verzeichnis konnte nicht erstellt werden: ' . $dir);
                }
                continue;
            }
            $target = $destDir . $name;
            $parent = dirname($target);
            if (!is_dir($parent) && !mkdir($parent, 0755, true) && !is_dir($parent)) {
                throw new RuntimeException('Verzeichnis konnte nicht erstellt werden: ' . $parent);
            }
            $contents = $zip->getFromIndex($i);
            if ($contents === false) {
                continue;
            }
            file_put_contents($target, $contents);
        }
    }

    private static function detectModuleRoot(string $dir): ?string
    {
        $dir = rtrim(str_replace('\\', '/', $dir), '/');
        if (is_file($dir . '/module.json')) {
            return $dir;
        }
        foreach (glob($dir . '/*', GLOB_ONLYDIR) ?: [] as $sub) {
            $sub = str_replace('\\', '/', $sub);
            if (is_file($sub . '/module.json')) {
                return $sub;
            }
        }
        $candidates = [];
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)
        );
        foreach ($iterator as $file) {
            if ($file->isFile() && $file->getFilename() === 'module.json') {
                $candidates[] = str_replace('\\', '/', $file->getPath());
            }
        }
        if (!$candidates) {
            return null;
        }
        usort($candidates, static function (string $a, string $b): int {
            return substr_count($a, '/') <=> substr_count($b, '/');
        });

        return $candidates[0];
    }

    public static function getManifestBySlug(string $slug): ?ModuleManifest
    {
        foreach (self::discoverFilesystem() as $manifest) {
            if ($manifest->slug === $slug) {
                return $manifest;
            }
        }
        return null;
    }

    public static function resolveModulePath(string $slug): ?string
    {
        $addon = self::crmRoot() . '/modules/addons/' . $slug;
        if (is_dir($addon)) {
            return $addon;
        }
        $core = self::crmRoot() . '/modules/' . self::permissionKeyToDir($slug);
        if (is_dir($core)) {
            return $core;
        }
        $core2 = self::crmRoot() . '/modules/' . $slug;
        return is_dir($core2) ? $core2 : null;
    }

    public static function resolvePermissionKeyFromDirectory(string $dir): ?string
    {
        $paths = [
            self::crmRoot() . '/modules/addons/' . $dir,
            self::crmRoot() . '/modules/' . $dir,
        ];
        foreach ($paths as $path) {
            $manifest = ModuleManifest::fromPath($path);
            if ($manifest) {
                return $manifest->permissionKey();
            }
        }
        return self::$legacyCoreMap[$dir] ?? null;
    }

    /**
     * Slug des aktuell aufgerufenen Moduls aus der Request-URL.
     */
    public static function resolveCurrentModuleSlugFromRequest(): ?string
    {
        $scriptName = isset($_SERVER['SCRIPT_NAME']) ? str_replace('\\', '/', (string) $_SERVER['SCRIPT_NAME']) : '';
        if ($scriptName === '') {
            return null;
        }
        if (preg_match('~/modules/addons/([^/]+)/~', $scriptName, $m)) {
            return (string) ($m[1] ?? '');
        }
        if (preg_match('~/modules/([^/]+)/~', $scriptName, $m)) {
            $dir = (string) ($m[1] ?? '');
            return $dir !== 'addons' ? $dir : null;
        }
        return null;
    }

    public static function canAccessPermissionKey(string $permissionKey, string $role): bool
    {
        require_once self::crmRoot() . '/modules/settings/settings.class.php';
        require_once self::crmRoot() . '/includes/ModuleRollout.php';

        if (!ModuleRollout::canAccess($permissionKey)) {
            return false;
        }

        // Nur das tatsächlich aufgerufene Add-on prüfen – nicht alle Module mit gleichem permission_key.
        $currentSlug = self::resolveCurrentModuleSlugFromRequest();
        if ($currentSlug !== null && $currentSlug !== '' && self::isInstalled($currentSlug)) {
            $row = db()->fetchOne(
                'SELECT is_active, is_bundled FROM installed_modules WHERE slug = ?',
                [$currentSlug]
            );
            if ($row && (int) $row['is_bundled'] === 0 && (int) $row['is_active'] !== 1) {
                return false;
            }
        }

        return Settings::isModuleEnabledForRole($permissionKey, $role);
    }

    /**
     * @return array<string, string>
     */
    public static function getLegacyPermissionCatalog(): array
    {
        require_once self::crmRoot() . '/modules/settings/settings.class.php';
        return Settings::getBuiltinModulePermissionCatalog();
    }

    /**
     * @param array<string, string> $catalog
     * @return array<string, string>
     */
    public static function mergePermissionCatalog(array $catalog): array
    {
        foreach (self::getInstalledRows() as $row) {
            if ((int) $row['is_active'] !== 1) {
                continue;
            }
            $manifest = json_decode((string) ($row['manifest_json'] ?? ''), true);
            $key = is_array($manifest) ? (string) ($manifest['permission_key'] ?? $row['slug']) : $row['slug'];
            $label = is_array($manifest) ? (string) ($manifest['name'] ?? $row['name']) : $row['name'];
            if (!isset($catalog[$key])) {
                $catalog[$key] = $label;
            }
        }

        return Hook::applyFilters('module_permission_catalog', $catalog);
    }

    /**
     * @return array<string, string>
     */
    public static function getPermissionCatalog(): array
    {
        return self::mergePermissionCatalog(self::getLegacyPermissionCatalog());
    }

    /**
     * Navigationseinträge für Add-on-Module (Hauptmenü)
     *
     * @return array<int, array<string, mixed>>
     */
    public static function getAddonNavigationItems(): array
    {
        return Hook::applyFilters('module_navigation_items', self::collectAddonMenuItems('main'));
    }

    /**
     * Navigationseinträge unter Verwaltung (Inline-Tabs)
     *
     * @return array<int, array<string, mixed>>
     */
    public static function getAddonAdminNavigationItems(): array
    {
        return Hook::applyFilters('module_admin_navigation_items', self::collectAddonMenuItems('admin'));
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private static function collectAddonMenuItems(string $placement): array
    {
        $items = [];
        foreach (self::getActiveModules() as $row) {
            if ((int) $row['is_bundled'] === 1) {
                continue;
            }
            $manifestData = json_decode((string) ($row['manifest_json'] ?? ''), true);
            if (!is_array($manifestData) || empty($manifestData['menu'])) {
                continue;
            }
            $menu = $manifestData['menu'];
            $menuPlacement = (string) ($menu['placement'] ?? 'main');
            if ($menuPlacement !== $placement) {
                continue;
            }
            $items[] = [
                'slug' => $row['slug'],
                'permission_key' => (string) ($manifestData['permission_key'] ?? $row['slug']),
                'label' => (string) ($menu['label'] ?? $row['name']),
                'icon' => (string) ($menu['icon'] ?? '📦'),
                'route' => (string) ($menu['route'] ?? ('modules/addons/' . $row['slug'] . '/index.php')),
                'order' => (int) ($menu['order'] ?? 500),
                'admin_only' => !empty($menu['admin_only']),
                'placement' => $menuPlacement,
            ];
        }

        usort($items, function ($a, $b) {
            return $a['order'] <=> $b['order'];
        });

        return $items;
    }

    private static function seedPermissionForModule(string $slug): void
    {
        require_once self::crmRoot() . '/modules/settings/settings.class.php';
        $manifest = self::getManifestBySlug($slug);
        $key = $manifest ? $manifest->permissionKey() : $slug;
        if ($key === '') {
            return;
        }
        // Persistiert fehlende Keys in der gespeicherten JSON (getModulePermissions
        // liefert fehlende Keys nur transient als Default).
        Settings::ensureMissingModulePermissionKeys();
    }

    private static function copyDir(string $src, string $dst): void
    {
        if (!is_dir($dst)) {
            mkdir($dst, 0755, true);
        }
        foreach (scandir($src) ?: [] as $file) {
            if ($file === '.' || $file === '..') {
                continue;
            }
            $from = $src . '/' . $file;
            $to = $dst . '/' . $file;
            if (is_dir($from)) {
                self::copyDir($from, $to);
            } else {
                copy($from, $to);
            }
        }
    }

    private static function rrmdir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (scandir($dir) ?: [] as $file) {
            if ($file === '.' || $file === '..') {
                continue;
            }
            $path = $dir . '/' . $file;
            is_dir($path) ? self::rrmdir($path) : @unlink($path);
        }
        @rmdir($dir);
    }
}
