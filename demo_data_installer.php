<?php
/**
 * Demodaten-Installer für einen Installateur- / SHK-Betrieb.
 * Befüllt Live- und Demo-Datenbank (Login demo/demo).
 *
 * Browser:  /demo_data_installer.php
 * Konsole:  php demo_data_installer.php --install [--keep]
 */
declare(strict_types=1);

ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
error_reporting(E_ALL);

require_once __DIR__ . '/config/db_config.php';
if ((!defined('DB_HOST') || DB_HOST === '') && is_file(__DIR__ . '/db_config.php')) {
    require_once __DIR__ . '/db_config.php';
}
if (is_file(__DIR__ . '/config/db_demo_override.php')) {
    require_once __DIR__ . '/config/db_demo_override.php';
}
$demoInstallerInc = __DIR__ . '/includes/demo_data_installer.php';
if (!is_file($demoInstallerInc)) {
    http_response_code(500);
    exit('includes/demo_data_installer.php fehlt.');
}
require_once $demoInstallerInc;

if (!function_exists('demoInstallerConnectionTargets')) {
    function demoInstallerConnectionTargets(): array
    {
        $liveName = (defined('DB_NAME_LIVE') && DB_NAME_LIVE) ? DB_NAME_LIVE : DB_NAME;
        $targets = [[
            'label' => 'Live',
            'host' => DB_HOST,
            'name' => $liveName,
            'user' => DB_USER,
            'pass' => DB_PASS,
        ]];
        $demoName = (defined('DB_NAME_DEMO') && DB_NAME_DEMO) ? DB_NAME_DEMO : '';
        if ($demoName !== '' && $demoName !== $liveName) {
            $targets[] = [
                'label' => 'Demo (Login demo/demo)',
                'host' => (defined('DB_HOST_DEMO') && DB_HOST_DEMO) ? DB_HOST_DEMO : DB_HOST,
                'name' => $demoName,
                'user' => (defined('DB_USER_DEMO') && DB_USER_DEMO) ? DB_USER_DEMO : DB_USER,
                'pass' => (defined('DB_PASS_DEMO') && DB_PASS_DEMO) ? DB_PASS_DEMO : DB_PASS,
            ];
        }
        return $targets;
    }
}

if (!function_exists('demoInstallerConnectTarget')) {
    function demoInstallerConnectTarget(array $target): PDO
    {
        $dsn = 'mysql:host=' . $target['host'] . ';dbname=' . $target['name'] . ';charset=utf8mb4';
        return new PDO($dsn, $target['user'], $target['pass'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
    }
}

if (!function_exists('demoSeedInstaller') || !defined('DEMO_INSTALLER_ENGINE') || (int) DEMO_INSTALLER_ENGINE < 5) {
    http_response_code(500);
    exit('includes/demo_data_installer.php ist veraltet. Bitte diese Datei gemeinsam mit demo_data_installer.php hochladen.');
}

$cli = PHP_SAPI === 'cli';

function demoInstallerPrintLogins(bool $html): void
{
    $rows = [
        ['Administrator (Live)', 'admin', 'admin123'],
        ['Demo (eigene DB)', 'demo', 'demo'],
        ['Geschäftsführung', 'andreas.wagner', 'demo123'],
        ['Disposition', 'lisa.hofer', 'demo123'],
        ['Buchhaltung', 'peter.ortner', 'demo123'],
        ['Monteur', 'michael.binder', 'demo123'],
        ['Lager', 'sandra.leitner', 'demo123'],
    ];
    if (!$html) {
        fwrite(STDOUT, "Login:\n");
        foreach ($rows as $r) {
            fwrite(STDOUT, sprintf("  %-22s  %-20s  %s\n", $r[0], $r[1], $r[2]));
        }
        return;
    }
    echo '<h2>Login</h2><table><tr><th>Rolle</th><th>Benutzer</th><th>Passwort</th></tr>';
    foreach ($rows as $r) {
        echo '<tr><td>' . htmlspecialchars($r[0], ENT_QUOTES, 'UTF-8') . '</td><td>'
            . htmlspecialchars($r[1], ENT_QUOTES, 'UTF-8') . '</td><td>'
            . htmlspecialchars($r[2], ENT_QUOTES, 'UTF-8') . '</td></tr>';
    }
    echo '</table>';
}

/**
 * @return list<array{label:string,stats:array<string,int>}>
 */
function demoInstallerRunAll(bool $clear, callable $progress): array
{
    $results = [];
    foreach (demoInstallerConnectionTargets() as $target) {
        $progress('--- ' . $target['label'] . ' (' . $target['name'] . ') ---');
        try {
            $pdo = demoInstallerConnectTarget($target);
        } catch (Throwable $e) {
            $progress('Verbindung fehlgeschlagen: ' . $e->getMessage());
            continue;
        }
        $result = demoSeedInstaller($pdo, $clear, $progress);
        $results[] = ['label' => $target['label'], 'stats' => $result['stats']];
    }
    return $results;
}

if ($cli) {
    $doInstall = in_array('--install', $argv ?? [], true);
    $keep = in_array('--keep', $argv ?? [], true);
    if (!$doInstall) {
        fwrite(STDOUT, "MasterDesk Demodaten Installateur / SHK\n");
        fwrite(STDOUT, "Aufruf: php demo_data_installer.php --install [--keep]\n");
        fwrite(STDOUT, "  --install  Demodaten in Live- und Demo-DB anlegen\n");
        fwrite(STDOUT, "  --keep     Bestehende Daten nicht löschen\n");
        exit(0);
    }
    try {
        $all = demoInstallerRunAll(!$keep, static function (string $msg): void {
            fwrite(STDOUT, $msg . PHP_EOL);
        });
        foreach ($all as $block) {
            fwrite(STDOUT, "\n" . $block['label'] . ":\n");
            foreach ($block['stats'] as $label => $count) {
                fwrite(STDOUT, sprintf("  %-22s %d\n", $label, (int) $count));
            }
        }
        fwrite(STDOUT, "\n");
        demoInstallerPrintLogins(false);
        exit(0);
    } catch (Throwable $e) {
        fwrite(STDERR, $e->getMessage() . PHP_EOL);
        exit(1);
    }
}

header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Demodaten Installateur / SHK</title>
    <style>
        body { font-family: Arial, sans-serif; max-width: 920px; margin: 30px auto; padding: 20px; background: #f4f1eb; color: #1c1917; }
        .box { background: #fff; padding: 28px; border-radius: 10px; box-shadow: 0 2px 12px rgba(0,0,0,.08); }
        h1 { margin-top: 0; border-bottom: 3px solid #c2410c; padding-bottom: 10px; }
        h2 { color: #9a3412; border-left: 4px solid #c2410c; padding-left: 10px; }
        .ok { background: #dcfce7; color: #14532d; padding: 10px; border-radius: 6px; margin: 6px 0; }
        .err { background: #fee2e2; color: #7f1d1d; padding: 10px; border-radius: 6px; }
        .info { background: #ffedd5; color: #7c2d12; padding: 12px; border-radius: 6px; }
        .btn { display: inline-block; padding: 12px 22px; background: #c2410c; color: #fff; border: 0; border-radius: 6px; font-size: 16px; cursor: pointer; text-decoration: none; }
        .btn-ghost { background: #78716c; margin-left: 8px; }
        .stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); gap: 12px; margin: 18px 0; }
        .stat { background: #fff7ed; padding: 14px; border-radius: 8px; text-align: center; }
        .stat b { display: block; font-size: 1.7rem; color: #c2410c; }
        table { width: 100%; border-collapse: collapse; margin-top: 12px; }
        th, td { text-align: left; padding: 8px; border-bottom: 1px solid #e7e5e4; }
        th { background: #fafaf9; }
    </style>
</head>
<body>
<div class="box">
<h1>Installateur-Demodaten (SHK)</h1>
<?php
if (!isset($_POST['confirm'])) {
    $targets = demoInstallerConnectionTargets();
    ?>
    <p>Dieses Skript legt vollständige Demodaten für einen <strong>Installateur- / SHK-Betrieb</strong> an (Heizung, Sanitär, Lüftung, Trockenlegung).</p>
    <div class="info">
        <strong>Es werden befüllt:</strong>
        <ul>
            <?php foreach ($targets as $t): ?>
                <li><?php echo htmlspecialchars($t['label'] . ' – ' . $t['name'], ENT_QUOTES, 'UTF-8'); ?></li>
            <?php endforeach; ?>
        </ul>
        Darunter Geräte <strong>TG-0001 ff.</strong> und Trocknungseinsätze <strong>TL-<?php echo date('Y'); ?>-0001 ff.</strong><br>
        Firma: <strong>Haustechnik Wagner GmbH</strong>, St. Pölten
    </div>
    <form method="post">
        <p><label><input type="checkbox" name="clear_existing" value="1" checked> Bestehende Demodaten zuerst löschen</label></p>
        <button class="btn" type="submit" name="confirm" value="1">Demodaten installieren</button>
        <a class="btn btn-ghost" href="index.php">Abbrechen</a>
    </form>
    <?php
    echo '</div></body></html>';
    exit;
}

try {
    $all = demoInstallerRunAll(!empty($_POST['clear_existing']), static function (string $msg): void {
        echo '<p class="ok">' . htmlspecialchars($msg, ENT_QUOTES, 'UTF-8') . '</p>';
        @ob_flush();
        @flush();
    });
    if ($all === []) {
        echo '<p class="err">Keine Datenbank konnte befüllt werden. Bitte DB-Zugang prüfen.</p>';
    }
    foreach ($all as $block) {
        echo '<h2>' . htmlspecialchars($block['label'], ENT_QUOTES, 'UTF-8') . '</h2><div class="stats">';
        foreach ($block['stats'] as $label => $count) {
            echo '<div class="stat"><b>' . (int) $count . '</b>' . htmlspecialchars((string) $label, ENT_QUOTES, 'UTF-8') . '</div>';
        }
        echo '</div>';
    }
    demoInstallerPrintLogins(true);
    echo '<p style="margin-top:24px"><a class="btn" href="index.php">Zum Dashboard</a> <a class="btn btn-ghost" href="login.php">Zum Login</a></p>';
} catch (Throwable $e) {
    echo '<p class="err">' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . '</p>';
    echo '<pre>' . htmlspecialchars($e->getTraceAsString(), ENT_QUOTES, 'UTF-8') . '</pre>';
}
?>
</div>
</body>
</html>
