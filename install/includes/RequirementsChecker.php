<?php
/**
 * Systemvoraussetzungen für Webserver-Installation
 */

class RequirementsChecker
{
    public static function check(): array
    {
        $checks = [];

        $checks[] = self::row(
            'PHP-Version',
            version_compare(PHP_VERSION, '7.4.0', '>='),
            'PHP ' . PHP_VERSION . ' (mindestens 7.4, empfohlen 8.0+)'
        );

        foreach (['pdo', 'pdo_mysql', 'mbstring', 'json', 'session', 'fileinfo', 'zip'] as $ext) {
            $checks[] = self::row(
                'Erweiterung: ' . $ext,
                extension_loaded($ext),
                $ext . ' ist ' . (extension_loaded($ext) ? 'aktiv' : 'nicht geladen')
            );
        }

        $checks[] = self::row(
            'FTP (optional, KAS-Backup-Upload)',
            extension_loaded('ftp'),
            extension_loaded('ftp') ? 'FTP aktiv' : 'FTP fehlt – Backup-Upload auf KAS-FTP nicht möglich',
            true
        );

        $checks[] = self::row(
            'GD (optional, Bilder)',
            extension_loaded('gd'),
            extension_loaded('gd') ? 'GD aktiv' : 'GD fehlt – Logo-Vorschau evtl. eingeschränkt',
            true
        );

        $writable = [
            'config' => CRM_ROOT . '/config',
            'uploads' => CRM_ROOT . '/uploads',
            'uploads/logos' => CRM_ROOT . '/uploads/logos',
            'uploads/backups' => CRM_ROOT . '/uploads/backups',
            'uploads/tmp' => CRM_ROOT . '/uploads/tmp',
            'install' => CRM_INSTALL_DIR,
        ];

        foreach ($writable as $label => $path) {
            if (!is_dir($path)) {
                @mkdir($path, 0755, true);
            }
            $ok = is_dir($path) && is_writable($path);
            $checks[] = self::row(
                'Schreibbar: ' . $label,
                $ok,
                $ok ? $path . ' ist beschreibbar' : $path . ' ist nicht beschreibbar'
            );
        }

        $configWritable = is_writable(CRM_ROOT . '/config') || !file_exists(CRM_ROOT . '/config/db_config.php');
        $checks[] = self::row(
            'db_config.php anlegbar',
            $configWritable,
            $configWritable
                ? 'Konfiguration kann geschrieben werden'
                : 'config/db_config.php ist nicht überschreibbar'
        );

        return $checks;
    }

    public static function allPassed(array $checks): bool
    {
        foreach ($checks as $check) {
            if (!$check['ok'] && empty($check['optional'])) {
                return false;
            }
        }
        return true;
    }

    private static function row(string $label, bool $ok, string $detail, bool $optional = false): array
    {
        return [
            'label' => $label,
            'ok' => $ok,
            'detail' => $detail,
            'optional' => $optional,
        ];
    }
}
