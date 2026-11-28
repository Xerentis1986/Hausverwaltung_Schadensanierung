<?php
/**
 * Verzeichnisse, Modul-Registry und abschließende System-Initialisierung nach Schema/Patches
 */

class InstallEnvironmentSetup
{
    /** Aktuelle Ziel-DB-Version (synchron mit database.php) */
    public const TARGET_DB_VERSION = '2.47.0';

    /** @return string[] */
    public static function requiredDirectories(): array
    {
        return [
            'uploads',
            'uploads/logos',
            'uploads/backups',
            'uploads/tmp',
            'tmp_datanorm',
        ];
    }

    public static function run(): array
    {
        $log = [];
        $errorCount = 0;

        foreach (self::requiredDirectories() as $relative) {
            $path = CRM_ROOT . '/' . $relative;
            if (!is_dir($path) && !@mkdir($path, 0755, true)) {
                $log[] = [
                    'label' => 'Verzeichnis ' . $relative,
                    'ok' => false,
                    'detail' => 'Konnte nicht angelegt werden: ' . $path,
                ];
                $errorCount++;
                continue;
            }
            $writable = is_writable($path);
            $log[] = [
                'label' => 'Verzeichnis ' . $relative,
                'ok' => $writable,
                'detail' => $writable ? 'vorhanden & beschreibbar' : 'nicht beschreibbar',
            ];
            if (!$writable) {
                $errorCount++;
            }
        }

        try {
            require_once CRM_ROOT . '/db/database.php';
            Database::resetInstance();
            $repairOk = initDatabase();
            $db = Database::getInstance();
            $version = $db->getDbVersion();
            $versionOk = version_compare($version, self::TARGET_DB_VERSION, '>=');
            $log[] = [
                'label' => 'Schema-Finalisierung',
                'ok' => $repairOk && $versionOk,
                'detail' => 'initDatabase() — Version ' . $version . ' (Ziel: >= ' . self::TARGET_DB_VERSION . ')',
            ];
            if (!$repairOk || !$versionOk) {
                $errorCount++;
            }
        } catch (Throwable $e) {
            $log[] = [
                'label' => 'Schema-Finalisierung',
                'ok' => false,
                'detail' => $e->getMessage(),
            ];
            $errorCount++;
        }

        try {
            $moduleManager = CRM_ROOT . '/core/Module/ModuleManager.php';
            if (!is_file($moduleManager)) {
                throw new RuntimeException('ModuleManager.php fehlt');
            }
            require_once $moduleManager;
            ModuleManager::boot();
            $moduleCount = count(ModuleManager::getInstalledRows());
            $log[] = [
                'label' => 'Modul-Registry (Kernmodule)',
                'ok' => $moduleCount > 0,
                'detail' => $moduleCount . ' Module registriert',
            ];
            if ($moduleCount === 0) {
                $errorCount++;
            }
        } catch (Throwable $e) {
            $log[] = [
                'label' => 'Modul-Registry (Kernmodule)',
                'ok' => false,
                'detail' => $e->getMessage(),
            ];
            $errorCount++;
        }

        foreach (['cron/backup.php', 'cron/crm_jobs.php'] as $relative) {
            $path = CRM_ROOT . '/' . $relative;
            $exists = is_file($path);
            $log[] = [
                'label' => $relative,
                'ok' => $exists,
                'detail' => $exists ? 'Cron-Endpunkt vorhanden' : 'Datei fehlt',
            ];
            if (!$exists) {
                $errorCount++;
            }
        }

        $backupClasses = [
            'modules/settings/backup_settings.class.php',
            'modules/settings/system_backup_service.class.php',
        ];
        foreach ($backupClasses as $relative) {
            $path = CRM_ROOT . '/' . $relative;
            $exists = is_file($path);
            $log[] = [
                'label' => basename($relative),
                'ok' => $exists,
                'detail' => $exists ? 'System-Backup verfügbar' : 'Datei fehlt',
            ];
            if (!$exists) {
                $errorCount++;
            }
        }

        return [
            'success' => $errorCount === 0,
            'message' => $errorCount === 0
                ? 'Umgebung und Systemfunktionen initialisiert.'
                : "{$errorCount} Initialisierungsschritt(e) mit Fehlern.",
            'log' => $log,
        ];
    }
}
