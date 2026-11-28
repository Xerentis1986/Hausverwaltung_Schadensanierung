<?php
/**
 * Post-Install Tests â€“ CLI und Browser
 *
 * CLI:  php install/tests/run_tests.php
 * Web:  /install/tests/run_tests.php
 */

define('CRM_ROOT', dirname(__DIR__, 2));
define('CRM_INSTALL_DIR', dirname(__DIR__));

require_once CRM_INSTALL_DIR . '/includes/InstallLock.php';
require_once __DIR__ . '/PostInstallTestSuite.php';

$isCli = (PHP_SAPI === 'cli');
$format = $isCli ? 'text' : (($_GET['format'] ?? 'html') === 'json' ? 'json' : 'html');

$suite = new PostInstallTestSuite();
$result = $suite->runAll();

if ($format === 'json') {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    exit($result['summary']['success'] ? 0 : 1);
}

if ($isCli) {
    $s = $result['summary'];
    echo "=== Fenestria CRM â€“ Post-Install Tests ===\n";
    echo "Gesamt: {$s['total']} | OK: {$s['passed']} | Warnung: {$s['warnings']} | Fehler: {$s['failed']}\n\n";

    $currentGroup = '';
    foreach ($result['tests'] as $test) {
        if ($test['group'] !== $currentGroup) {
            $currentGroup = $test['group'];
            echo "[{$currentGroup}]\n";
        }
        $icon = $test['status'] === 'pass' ? 'OK' : ($test['status'] === 'warn' ? 'WARN' : 'FAIL');
        echo sprintf("  %-6s %-28s %s\n", $icon, $test['name'], $test['message']);
    }

    echo "\n" . ($s['success'] ? "Alle kritischen Tests bestanden.\n" : "Es liegen Fehler vor.\n");
    exit($s['success'] ? 0 : 1);
}

function test_status_class(string $status): string
{
    return $status === 'pass' ? 'pass' : ($status === 'warn' ? 'warn' : 'fail');
}

?><!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Post-Install Tests</title>
    <link rel="stylesheet" href="../assets/install.css">
    <style>
        .status-pass { color: #16a34a; font-weight: 700; }
        .status-warn { color: #ca8a04; font-weight: 700; }
        .status-fail { color: #dc2626; font-weight: 700; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 8px 10px; border-bottom: 1px solid #e2e8f0; text-align: left; }
        th { background: #f8fafc; }
    </style>
</head>
<body>
<div class="install-wrap">
    <div class="install-header">
        <h1>Funktionstests nach Installation</h1>
        <p>Automatische PrÃ¼fung von Datenbank, Modulen, Patches und Konfiguration</p>
    </div>

    <?php $s = $result['summary']; ?>
    <div class="card">
        <h2>Zusammenfassung</h2>
        <p>
            <strong><?= (int) $s['total'] ?></strong> Tests â€“
            <span class="status-pass"><?= (int) $s['passed'] ?> OK</span>,
            <span class="status-warn"><?= (int) $s['warnings'] ?> Warnungen</span>,
            <span class="status-fail"><?= (int) $s['failed'] ?> Fehler</span>
        </p>
        <?php if ($s['success']): ?>
            <div class="alert alert-success">Alle kritischen Tests bestanden.</div>
        <?php else: ?>
            <div class="alert alert-error">Es wurden Fehler gefunden. Bitte Meldungen unten prÃ¼fen.</div>
        <?php endif; ?>

        <table>
            <thead>
                <tr>
                    <th>Gruppe</th>
                    <th>Test</th>
                    <th>Status</th>
                    <th>Meldung</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($result['tests'] as $test): ?>
                <tr>
                    <td><?= htmlspecialchars($test['group'], ENT_QUOTES, 'UTF-8') ?></td>
                    <td><?= htmlspecialchars($test['name'], ENT_QUOTES, 'UTF-8') ?></td>
                    <td class="status-<?= test_status_class($test['status']) ?>"><?= strtoupper($test['status']) ?></td>
                    <td><?= htmlspecialchars($test['message'], ENT_QUOTES, 'UTF-8') ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>

        <div class="actions">
            <a class="btn" href="run_tests.php">Erneut ausfÃ¼hren</a>
            <a class="btn btn-secondary" href="run_tests.php?format=json" target="_blank">JSON-Export</a>
            <a class="btn btn-secondary" href="../index.php">ZurÃ¼ck zum Installer</a>
            <a class="btn btn-success" href="../../login.php">Zum Login</a>
        </div>
    </div>
</div>
</body>
</html>
