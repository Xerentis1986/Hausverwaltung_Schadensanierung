<?php
/**
 * System- und Modul-Updates per ZIP (nur Admin / Masteruser).
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/core/Module/ModuleManager.php';

class UpdateService
{
    /** @var list<string> */
    private const PROTECTED_PREFIXES = [
        'config/db_config.php',
        'config/license.key',
        'config/license_config.php',
        'config/module_licenses.json',
        'config/module_trials.json',
        'install/.htaccess',
        'install/installed.lock',
        '.env',
        '.deploy.local.json',
    ];

    /** @var list<string> */
    private const ALLOWED_PREFIXES = [
        'modules/',
        'includes/',
        'db/',
        'assets/',
        'templates/',
        'core/',
        'api/',
        'cron/',
        'tools/',
    ];

    /** @var list<string> */
    private const ALLOWED_ROOT_EXT = ['php', 'js', 'css', 'json', 'md', 'txt', 'htaccess'];

    /**
     * @return array{success:bool,message:string,type?:string,log?:list<string>}
     */
    public static function applyUploadedZip(string $tmpPath, string $originalName = ''): array
    {
        if (!class_exists('ZipArchive')) {
            return ['success' => false, 'message' => 'PHP ZipArchive ist nicht verfügbar.'];
        }
        if (!is_readable($tmpPath)) {
            return ['success' => false, 'message' => 'Upload konnte nicht gelesen werden.'];
        }

        $zip = new ZipArchive();
        if ($zip->open($tmpPath) !== true) {
            return ['success' => false, 'message' => 'ZIP konnte nicht geöffnet werden.'];
        }

        $tempDir = dirname(__DIR__) . '/uploads/tmp/update_' . bin2hex(random_bytes(8));
        if (!mkdir($tempDir, 0755, true) && !is_dir($tempDir)) {
            $zip->close();
            return ['success' => false, 'message' => 'Temporärverzeichnis fehlgeschlagen.'];
        }

        self::extractZip($zip, $tempDir);
        $zip->close();

        $root = self::detectRoot($tempDir);
        $updateMeta = self::readJson($root . '/update.json');
        $moduleMeta = self::readJson($root . '/module.json');

        try {
            if (is_array($updateMeta) && (($updateMeta['type'] ?? '') === 'system')) {
                return self::applySystemUpdate($root, $updateMeta);
            }
            if (is_array($moduleMeta)) {
                return self::applyModuleUpdate($tmpPath, $root, $moduleMeta);
            }
            return ['success' => false, 'message' => 'Weder update.json (System) noch module.json (Modul) gefunden.'];
        } finally {
            self::rrmdir($tempDir);
        }
    }

    /**
     * @param array<string, mixed> $meta
     * @return array{success:bool,message:string,type:string,log:list<string>}
     */
    private static function applySystemUpdate(string $root, array $meta): array
    {
        $crmRoot = dirname(__DIR__);
        $log = [];
        $copied = 0;
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)
        );

        foreach ($iterator as $file) {
            if (!$file instanceof SplFileInfo || !$file->isFile()) {
                continue;
            }
            $relative = ltrim(str_replace('\\', '/', substr($file->getPathname(), strlen($root))), '/');
            if ($relative === 'update.json' || self::isProtected($relative)) {
                $log[] = 'Übersprungen (geschützt): ' . $relative;
                continue;
            }
            if (!self::isAllowedWritePath($relative)) {
                $log[] = 'Übersprungen (nicht in Allowlist): ' . $relative;
                continue;
            }
            $target = $crmRoot . '/' . $relative;
            $dir = dirname($target);
            if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
                return ['success' => false, 'message' => 'Ordner nicht anlegbar: ' . $relative, 'type' => 'system', 'log' => $log];
            }
            $crmReal = realpath($crmRoot);
            $dirReal = realpath($dir);
            if ($crmReal === false || $dirReal === false || !str_starts_with(str_replace('\\', '/', $dirReal), str_replace('\\', '/', $crmReal))) {
                return ['success' => false, 'message' => 'Pfad außerhalb des CRM-Roots: ' . $relative, 'type' => 'system', 'log' => $log];
            }
            if (!copy($file->getPathname(), $target)) {
                return ['success' => false, 'message' => 'Datei nicht kopierbar: ' . $relative, 'type' => 'system', 'log' => $log];
            }
            $copied++;
        }

        $version = (string) ($meta['version'] ?? '');
        if ($version !== '' && class_exists('Settings')) {
            Settings::set('system_update_version', $version);
        }

        $log[] = $copied . ' Dateien aktualisiert.';
        if ($copied === 0) {
            return [
                'success' => false,
                'message' => 'Keine erlaubten Dateien im Paket.',
                'type' => 'system',
                'log' => $log,
            ];
        }
        return [
            'success' => true,
            'message' => 'System-Update' . ($version !== '' ? ' ' . $version : '') . ' eingespielt.',
            'type' => 'system',
            'log' => $log,
        ];
    }

    /**
     * @param array<string, mixed> $meta
     * @return array{success:bool,message:string,type:string}
     */
    private static function applyModuleUpdate(string $zipPath, string $extractedRoot, array $meta): array
    {
        $slug = preg_replace('/[^a-z0-9_]/', '', (string) ($meta['slug'] ?? '')) ?? '';
        if ($slug === '') {
            return ['success' => false, 'message' => 'module.json ohne gültigen slug.', 'type' => 'module'];
        }

        $crmRoot = dirname(__DIR__);
        $bundled = $crmRoot . '/modules/' . $slug;
        $addon = $crmRoot . '/modules/addons/' . $slug;

        if (is_dir($bundled)) {
            self::copyDir($extractedRoot, $bundled);
            if (method_exists('ModuleManager', 'install')) {
                ModuleManager::install($slug);
            }
            return [
                'success' => true,
                'message' => 'Gebündeltes Modul „' . $slug . '“ aktualisiert.',
                'type' => 'module',
            ];
        }

        if (is_dir($addon)) {
            self::copyDir($extractedRoot, $addon);
            ModuleManager::install($slug);
            return [
                'success' => true,
                'message' => 'Add-on „' . $slug . '“ aktualisiert.',
                'type' => 'module',
            ];
        }

        $fresh = ModuleManager::installFromZip($zipPath);
        $fresh['type'] = 'module';
        return $fresh;
    }

    private static function isProtected(string $relative): bool
    {
        $relative = strtolower(str_replace('\\', '/', $relative));
        foreach (self::PROTECTED_PREFIXES as $prefix) {
            if ($relative === $prefix || str_starts_with($relative, $prefix)) {
                return true;
            }
        }
        if (str_starts_with($relative, 'uploads/') || str_starts_with($relative, 'config/')) {
            return true;
        }
        if (str_starts_with($relative, '.git/') || str_starts_with($relative, 'vendor/')) {
            return true;
        }
        $base = basename($relative);
        if ($base === '.env' || str_starts_with($base, '.env.') || str_ends_with($base, '.local.php') || str_ends_with($base, '.local.json')) {
            return true;
        }
        if ($base === '.deploy.local.json') {
            return true;
        }
        return false;
    }

    public static function isAllowedWritePath(string $relative): bool
    {
        $relative = strtolower(str_replace('\\', '/', $relative));
        $relative = ltrim($relative, '/');
        if ($relative === '' || str_contains($relative, '..') || str_contains($relative, "\0")) {
            return false;
        }
        if (preg_match('#^[a-z]:/#', $relative) || str_starts_with($relative, '/')) {
            return false;
        }
        foreach (self::ALLOWED_PREFIXES as $prefix) {
            if (str_starts_with($relative, $prefix)) {
                return true;
            }
        }
        if (!str_contains($relative, '/')) {
            $ext = pathinfo($relative, PATHINFO_EXTENSION);
            return in_array($ext, self::ALLOWED_ROOT_EXT, true);
        }
        return false;
    }

    private static function detectRoot(string $tempDir): string
    {
        if (is_file($tempDir . '/update.json') || is_file($tempDir . '/module.json')) {
            return $tempDir;
        }
        $dirs = glob($tempDir . '/*', GLOB_ONLYDIR) ?: [];
        foreach ($dirs as $dir) {
            if (is_file($dir . '/update.json') || is_file($dir . '/module.json')) {
                return $dir;
            }
        }
        return $tempDir;
    }

    /** @return array<string, mixed>|null */
    private static function readJson(string $path): ?array
    {
        if (!is_readable($path)) {
            return null;
        }
        $decoded = json_decode((string) file_get_contents($path), true);
        return is_array($decoded) ? $decoded : null;
    }

    private static function extractZip(ZipArchive $zip, string $destDir): void
    {
        $destDir = rtrim(str_replace('\\', '/', $destDir), '/') . '/';
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = str_replace('\\', '/', (string) $zip->getNameIndex($i));
            if ($name === '' || str_contains($name, '../') || str_contains($name, '..\\') || str_contains($name, "\0")) {
                continue;
            }
            if (preg_match('#^[a-zA-Z]:/#', $name) || str_starts_with($name, '/')) {
                continue;
            }
            $target = $destDir . $name;
            if (str_ends_with($name, '/')) {
                if (!is_dir($target)) {
                    mkdir($target, 0755, true);
                }
                continue;
            }
            $parent = dirname($target);
            if (!is_dir($parent)) {
                mkdir($parent, 0755, true);
            }
            $contents = $zip->getFromIndex($i);
            if ($contents !== false) {
                file_put_contents($target, $contents);
            }
        }
    }

    private static function copyDir(string $src, string $dst): void
    {
        $src = rtrim($src, '/\\');
        $dst = rtrim($dst, '/\\');
        if (!is_dir($dst)) {
            mkdir($dst, 0755, true);
        }
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($src, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );
        foreach ($it as $item) {
            $rel = substr($item->getPathname(), strlen($src) + 1);
            $target = $dst . DIRECTORY_SEPARATOR . $rel;
            if ($item->isDir()) {
                if (!is_dir($target)) {
                    mkdir($target, 0755, true);
                }
            } else {
                copy($item->getPathname(), $target);
            }
        }
    }

    private static function rrmdir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($it as $item) {
            $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
        }
        @rmdir($dir);
    }
}
