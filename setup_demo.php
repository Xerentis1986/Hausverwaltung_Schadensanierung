<?php
/**
 * CRM & ERP - Demo-Datenbank Setup
 * Erstellt eine strikt getrennte Demo-Umgebung.
 */

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

session_start();

require_once __DIR__ . '/config/db_config.php';
require_once __DIR__ . '/db/database.php';

function escDbName($name) {
    return str_replace('`', '``', $name);
}

function getPostedOrDefault($key, $default) {
    $val = $_POST[$key] ?? $default;
    return is_string($val) ? trim($val) : $default;
}

function writeDemoOverrideConfig($host, $name, $user, $pass) {
    $overridePath = __DIR__ . '/config/db_demo_override.php';
    $content = "<?php\n"
        . "if (!defined('DB_HOST_DEMO')) define('DB_HOST_DEMO', " . var_export($host, true) . ");\n"
        . "if (!defined('DB_NAME_DEMO')) define('DB_NAME_DEMO', " . var_export($name, true) . ");\n"
        . "if (!defined('DB_USER_DEMO')) define('DB_USER_DEMO', " . var_export($user, true) . ");\n"
        . "if (!defined('DB_PASS_DEMO')) define('DB_PASS_DEMO', " . var_export($pass, true) . ");\n";
    file_put_contents($overridePath, $content);
}

function createDemoDatabaseIfMissing($demoHost, $demoUser, $demoPass, $demoDbName) {
    $dsn = "mysql:host=" . $demoHost . ";charset=" . DB_CHARSET;
    $pdo = new PDO($dsn, $demoUser, $demoPass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
    ]);
    $pdo->exec("CREATE DATABASE IF NOT EXISTS `" . escDbName($demoDbName) . "` CHARACTER SET " . DB_CHARSET . " COLLATE utf8mb4_unicode_ci");
}

function clearDemoData($demoHost, $demoUser, $demoPass, $demoDbName) {
    $dsn = "mysql:host=" . $demoHost . ";dbname=" . $demoDbName . ";charset=" . DB_CHARSET;
    $pdo = new PDO($dsn, $demoUser, $demoPass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
    ]);

    $tables = $pdo->query("SELECT table_name FROM information_schema.tables WHERE table_schema = " . $pdo->quote($demoDbName))->fetchAll();
    $pdo->exec("SET FOREIGN_KEY_CHECKS=0");
    foreach ($tables as $row) {
        $table = $row['table_name'];
        $pdo->exec("TRUNCATE TABLE `" . escDbName($table) . "`");
    }
    $pdo->exec("SET FOREIGN_KEY_CHECKS=1");
}

$defaultDemoHost = (defined('DB_HOST_DEMO') && DB_HOST_DEMO) ? DB_HOST_DEMO : DB_HOST;
$defaultDemoDbName = (defined('DB_NAME_DEMO') && DB_NAME_DEMO) ? DB_NAME_DEMO : (DB_NAME . '_demo');
$defaultDemoUser = (defined('DB_USER_DEMO') && DB_USER_DEMO) ? DB_USER_DEMO : DB_USER;
$defaultDemoPass = (defined('DB_PASS_DEMO') && DB_PASS_DEMO) ? DB_PASS_DEMO : DB_PASS;

$demoHost = getPostedOrDefault('demo_host', $defaultDemoHost);
$demoDbName = getPostedOrDefault('demo_name', $defaultDemoDbName);
$demoUser = getPostedOrDefault('demo_user', $defaultDemoUser);
$demoPass = $_POST['demo_pass'] ?? $defaultDemoPass;

$messages = [];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['run_setup'])) {
    try {
        if ($demoHost === '' || $demoDbName === '' || $demoUser === '') {
            throw new Exception('Bitte Host, Datenbankname und Benutzer fuer die Demo-Datenbank ausfuellen.');
        }

        writeDemoOverrideConfig($demoHost, $demoDbName, $demoUser, $demoPass);
        $messages[] = "Demo-Zugangsdaten wurden gespeichert.";

        createDemoDatabaseIfMissing($demoHost, $demoUser, $demoPass, $demoDbName);
        $messages[] = "Demo-Datenbank `{$demoDbName}` ist vorhanden.";

        setDatabaseMode('demo');
        Database::resetInstance();

        if (!empty($_POST['reset_demo'])) {
            clearDemoData($demoHost, $demoUser, $demoPass, $demoDbName);
            $messages[] = "Demo-Datenbank wurde geleert.";
        }

        try {
            db()->updateDatabase();
        } catch (Exception $e) {
            throw new Exception(
                'Demo-Schema konnte nicht initialisiert werden. '
                . 'Bitte pruefe SQL-Rechte (CREATE/ALTER/INDEX/REFERENCES) fuer die Demo-Datenbank. '
                . 'Technischer Fehler: ' . $e->getMessage()
            );
        }
        $messages[] = "Demo-Schema wurde initialisiert/aktualisiert.";

        // Demo-Benutzer sicherstellen
        $demoUser = db()->fetchOne("SELECT id FROM users WHERE username = ?", ['demo']);
        $demoHash = password_hash('demo', PASSWORD_DEFAULT);
        if ($demoUser) {
            db()->update('users', [
                'email' => 'demo@crm.local',
                'password_hash' => $demoHash,
                'first_name' => 'Demo',
                'last_name' => 'Benutzer',
                'role' => 'admin',
                'is_active' => 1
            ], 'id = ?', [$demoUser['id']]);
        } else {
            db()->insert('users', [
                'username' => 'demo',
                'email' => 'demo@crm.local',
                'password_hash' => $demoHash,
                'first_name' => 'Demo',
                'last_name' => 'Benutzer',
                'role' => 'admin',
                'is_active' => 1
            ]);
        }
        $messages[] = "Demo-Login `Demo` / `Demo` wurde eingerichtet.";

        // Demo-Firmendaten (ohne Secrets)
        $demoCompanySettings = [
            'company_name' => 'MasterDesk',
            'company_street' => 'Schubertgasse 6c',
            'company_zip' => '3435',
            'company_city' => 'Erpersdorf',
            'company_phone' => '+43 660 490 19 08',
            'company_email' => 'office@codekreativ.at',
            'company_website' => 'http://www.codekreativ.at',
            'default_tax_rate' => '20',
            'default_payment_terms' => '14',
            'default_offer_validity_days' => '14',
            'maintenance_profile' => 'pool',
            'pool_shop_hero_title' => 'Planen Sie Ihren Wunsch-Pool mit unserem Pool-Konfigurator',
            'pool_shop_hero_subtitle' => 'Mit wenigen Klicks Ihr Becken oder Zubehör konfigurieren – Gesamtpreis sofort sichtbar.',
            'website_site_name' => 'MasterDesk',
        ];
        foreach ($demoCompanySettings as $key => $value) {
            $exists = db()->fetchOne("SELECT id FROM company_settings WHERE setting_key = ?", [$key]);
            if ($exists) {
                db()->update('company_settings', ['setting_value' => $value], 'setting_key = ?', [$key]);
            } else {
                db()->insert('company_settings', ['setting_key' => $key, 'setting_value' => $value]);
            }
        }
        $messages[] = "Demo-Firmeneinstellungen wurden gesetzt.";

        require_once __DIR__ . '/includes/demo_data_installer.php';
        $seeded = demoSeedInstaller(db()->getConnection(), !empty($_POST['reset_demo']));
        $messages[] = 'Installateur-Demodaten in der Demo-Datenbank angelegt ('
            . (int) ($seeded['stats']['Kunden'] ?? 0) . ' Kunden, '
            . (int) ($seeded['stats']['Trockenlegung'] ?? 0) . ' Trocknungseinsätze).';

        // Nach Setup wieder auf live für Admin-Sicherheit
        setDatabaseMode('live');
        Database::resetInstance();
    } catch (Exception $e) {
        $errors[] = $e->getMessage();
        setDatabaseMode('live');
        Database::resetInstance();
    }
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Demo Setup</title>
    <style>
        body { font-family: Arial, sans-serif; max-width: 900px; margin: 40px auto; padding: 20px; background: #f5f6f7; }
        .card { background: #fff; border-radius: 10px; padding: 24px; box-shadow: 0 2px 10px rgba(0,0,0,0.08); }
        h1 { margin-top: 0; }
        .ok { background: #d1f3df; color: #0f5132; padding: 10px; border-radius: 6px; margin: 8px 0; }
        .err { background: #f8d7da; color: #842029; padding: 10px; border-radius: 6px; margin: 8px 0; }
        .info { background: #e8f1ff; color: #113a77; padding: 10px; border-radius: 6px; margin: 8px 0; }
        .actions { margin-top: 16px; }
        button { padding: 10px 16px; border: 0; border-radius: 6px; background: #0049e6; color: #fff; cursor: pointer; }
        a { margin-left: 12px; color: #0049e6; text-decoration: none; }
        label { display: block; margin: 10px 0; }
        code { background: #eef1f3; padding: 2px 6px; border-radius: 4px; }
    </style>
</head>
<body>
    <div class="card">
        <h1>Demo-Datenbank Setup</h1>
        <div class="info">
            <strong>Ziel:</strong> Vollständig getrennte Demo-Umgebung für den Login <code>Demo</code> / <code>Demo</code>.<br>
            <strong>Demo-Datenbank:</strong> <code><?php echo htmlspecialchars($demoDbName); ?></code><br>
            <strong>Demo-Host/User:</strong> <code><?php echo htmlspecialchars($demoHost); ?></code> / <code><?php echo htmlspecialchars($demoUser); ?></code>
        </div>

        <?php foreach ($messages as $msg): ?>
            <div class="ok"><?php echo htmlspecialchars($msg); ?></div>
        <?php endforeach; ?>
        <?php foreach ($errors as $err): ?>
            <div class="err"><?php echo htmlspecialchars($err); ?></div>
        <?php endforeach; ?>

        <form method="post" class="actions">
            <label>Demo SQL Host
                <input type="text" name="demo_host" value="<?php echo htmlspecialchars($demoHost); ?>" style="width:100%;padding:8px;margin-top:4px;">
            </label>
            <label>Demo SQL Datenbankname
                <input type="text" name="demo_name" value="<?php echo htmlspecialchars($demoDbName); ?>" style="width:100%;padding:8px;margin-top:4px;">
            </label>
            <label>Demo SQL Benutzer
                <input type="text" name="demo_user" value="<?php echo htmlspecialchars($demoUser); ?>" style="width:100%;padding:8px;margin-top:4px;">
            </label>
            <label>Demo SQL Passwort
                <input type="password" name="demo_pass" value="<?php echo htmlspecialchars($demoPass); ?>" style="width:100%;padding:8px;margin-top:4px;">
            </label>
            <label>
                <input type="checkbox" name="reset_demo" value="1">
                Vorher alle Daten in der Demo-Datenbank löschen (nur Demo-DB).
            </label>
            <button type="submit" name="run_setup" value="1">Demo-Setup ausführen</button>
            <a href="login.php">Zum Login</a>
        </form>
    </div>
</body>
</html>

