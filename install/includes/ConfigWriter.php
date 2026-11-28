<?php
/**
 * Schreibt config/db_config.php aus Installationsdaten
 */

class ConfigWriter
{
    public static function testConnection(array $cfg): array
    {
        $host = trim($cfg['db_host'] ?? '');
        $name = trim($cfg['db_name'] ?? '');
        $user = trim($cfg['db_user'] ?? '');
        $pass = (string) ($cfg['db_pass'] ?? '');

        if ($host === '' || $name === '' || $user === '') {
            return ['success' => false, 'message' => 'Host, Datenbankname und Benutzer sind Pflichtfelder.'];
        }

        try {
            $dsn = 'mysql:host=' . $host . ';charset=utf8mb4';
            $pdo = new PDO($dsn, $user, $pass, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            ]);
            $pdo->exec('CREATE DATABASE IF NOT EXISTS `' . str_replace('`', '``', $name) . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
            $pdo->exec('USE `' . str_replace('`', '``', $name) . '`');
            return ['success' => true, 'message' => 'Verbindung erfolgreich. Datenbank ist erreichbar.'];
        } catch (PDOException $e) {
            return ['success' => false, 'message' => 'Verbindung fehlgeschlagen: ' . $e->getMessage()];
        }
    }

    public static function write(array $cfg): array
    {
        $host = trim($cfg['db_host'] ?? '');
        $name = trim($cfg['db_name'] ?? '');
        $user = trim($cfg['db_user'] ?? '');
        $pass = (string) ($cfg['db_pass'] ?? '');
        $demoName = trim($cfg['db_name_demo'] ?? ($name . '_demo'));

        if ($host === '' || $name === '' || $user === '') {
            return ['success' => false, 'message' => 'Unvollständige Datenbankangaben.'];
        }

        $content = self::buildConfigContent($host, $name, $user, $pass, $demoName);
        $target = CRM_ROOT . '/config/db_config.php';

        if (file_exists($target) && !is_writable($target) && !is_writable(dirname($target))) {
            return ['success' => false, 'message' => 'config/db_config.php kann nicht geschrieben werden.'];
        }

        if (file_put_contents($target, $content) === false) {
            return ['success' => false, 'message' => 'Speichern von db_config.php fehlgeschlagen.'];
        }

        return ['success' => true, 'message' => 'Datenbankkonfiguration gespeichert.', 'path' => $target];
    }

    private static function buildConfigContent(
        string $host,
        string $name,
        string $user,
        string $pass,
        string $demoName
    ): string {
        $esc = static function (string $value): string {
            return addcslashes($value, "\\'\"");
        };

        return <<<PHP
<?php
/**
 * Datenbank Konfiguration
 * Erstellt durch Web-Installer am {$esc(date('Y-m-d H:i:s'))}
 */

if (!defined('DB_HOST')) define('DB_HOST', '{$esc($host)}');
if (!defined('DB_NAME')) define('DB_NAME', '{$esc($name)}');
if (!defined('DB_USER')) define('DB_USER', '{$esc($user)}');
if (!defined('DB_PASS')) define('DB_PASS', '{$esc($pass)}');
if (!defined('DB_CHARSET')) define('DB_CHARSET', 'utf8mb4');

if (file_exists(__DIR__ . '/db_demo_override.php')) {
    require_once __DIR__ . '/db_demo_override.php';
}

if (!defined('DB_NAME_LIVE')) define('DB_NAME_LIVE', DB_NAME);
if (!defined('DB_NAME_DEMO')) define('DB_NAME_DEMO', '{$esc($demoName)}');

if (!defined('DB_HOST_DEMO')) define('DB_HOST_DEMO', DB_HOST);
if (!defined('DB_USER_DEMO')) define('DB_USER_DEMO', DB_USER);
if (!defined('DB_PASS_DEMO')) define('DB_PASS_DEMO', DB_PASS);

PHP;
    }
}
