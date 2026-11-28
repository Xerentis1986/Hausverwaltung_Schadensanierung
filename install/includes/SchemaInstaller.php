<?php
/**
 * Basis-Schema (setup.php) und Auto-Migrationen (database.php)
 */

class SchemaInstaller
{
    public static function run(): array
    {
        $log = [];

        $setupPath = CRM_ROOT . '/setup.php';
        if (!is_file($setupPath)) {
            return ['success' => false, 'message' => 'setup.php nicht gefunden.', 'log' => $log];
        }

        if (!is_file(CRM_ROOT . '/config/db_config.php')) {
            return ['success' => false, 'message' => 'db_config.php fehlt. Bitte zuerst Datenbank konfigurieren.', 'log' => $log];
        }

        ob_start();
        try {
            define('CRM_INSTALL_SILENT', true);
            include $setupPath;
            $output = ob_get_clean();
            $log[] = ['label' => 'Basis-Installation (setup.php)', 'ok' => true, 'detail' => self::summarizeHtml($output)];
        } catch (Throwable $e) {
            ob_end_clean();
            return [
                'success' => false,
                'message' => 'setup.php Fehler: ' . $e->getMessage(),
                'log' => $log,
            ];
        }

        require_once CRM_ROOT . '/db/database.php';
        Database::resetInstance();

        try {
            $db = Database::getInstance();
            $before = $db->getDbVersion();
            $db->updateDatabase();
            $after = $db->getDbVersion();
            $log[] = [
                'label' => 'Schema-Auto-Update (database.php)',
                'ok' => true,
                'detail' => "Version {$before} → {$after}",
            ];
        } catch (Throwable $e) {
            return [
                'success' => false,
                'message' => 'Auto-Update fehlgeschlagen: ' . $e->getMessage(),
                'log' => $log,
            ];
        }

        return ['success' => true, 'message' => 'Datenbankschema installiert.', 'log' => $log];
    }

    private static function summarizeHtml(string $html): string
    {
        if (preg_match_all('/class=[\'"]success[\'"][^>]*>([^<]+)/', $html, $m)) {
            $count = count($m[1]);
            return $count . ' erfolgreiche Schritte in setup.php';
        }
        return 'setup.php ausgeführt';
    }
}
