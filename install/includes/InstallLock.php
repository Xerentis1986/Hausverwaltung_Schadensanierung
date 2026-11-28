<?php
/**
 * Installations-Sperre nach erfolgreicher Einrichtung
 */

class InstallLock
{
    public static function lockFilePath(): string
    {
        return CRM_ROOT . '/config/.install_complete';
    }

    public static function isInstalled(): bool
    {
        return is_file(self::lockFilePath());
    }

    public static function read(): ?array
    {
        if (!self::isInstalled()) {
            return null;
        }
        $raw = @file_get_contents(self::lockFilePath());
        if ($raw === false || $raw === '') {
            return ['installed_at' => null];
        }
        $data = json_decode($raw, true);
        return is_array($data) ? $data : ['installed_at' => trim($raw)];
    }

    public static function generateReinstallToken(): string
    {
        return bin2hex(random_bytes(16));
    }

    public static function write(array $meta = []): bool
    {
        $payload = array_merge([
            'installed_at' => date('c'),
            'app' => 'MasterDesk Pro / Fenestria CRM',
            'installer_version' => '1.2.0',
            'reinstall_token' => self::generateReinstallToken(),
        ], $meta);

        $dir = dirname(self::lockFilePath());
        if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
            return false;
        }

        $written = file_put_contents(
            self::lockFilePath(),
            json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
        ) !== false;

        if ($written) {
            require_once CRM_INSTALL_DIR . '/includes/InstallDirectoryGuard.php';
            InstallDirectoryGuard::lock();
        }

        return $written;
    }

    public static function remove(): bool
    {
        if (!self::isInstalled()) {
            return true;
        }
        $removed = @unlink(self::lockFilePath());
        if ($removed && defined('CRM_INSTALL_DIR')) {
            require_once CRM_INSTALL_DIR . '/includes/InstallDirectoryGuard.php';
            InstallDirectoryGuard::unlock();
        }
        return $removed;
    }
}
