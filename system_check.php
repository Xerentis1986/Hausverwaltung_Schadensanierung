<?php
/**
 * Systemprüfung nach Installation (auch wenn install/ gesperrt ist)
 *
 * Aufruf: /system_check.php
 * JSON:  /system_check.php?format=json
 */

define('CRM_ROOT', __DIR__);
define('CRM_INSTALL_DIR', CRM_ROOT . '/install');

require_once CRM_INSTALL_DIR . '/includes/InstallEnvironmentSetup.php';
require_once CRM_INSTALL_DIR . '/tests/PostInstallTestSuite.php';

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
    echo "=== System-Check ===\n";
    echo "Gesamt: {$s['total']} | OK: {$s['passed']} | Warnung: {$s['warnings']} | Fehler: {$s['failed']}\n\n";
    foreach ($result['tests'] as $test) {
        $icon = $test['status'] === 'pass' ? 'OK' : ($test['status'] === 'warn' ? 'WARN' : 'FAIL');
        echo sprintf("[%s] %s - %s: %s\n", $icon, $test['group'], $test['name'], $test['message']);
    }
    exit($s['success'] ? 0 : 1);
}

function sc_status_class(string $status): string
{
    return $status === 'pass' ? 'pass' : ($status === 'warn' ? 'warn' : 'fail');
}
?><!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>System-Check – MasterDesk Pro</title>
    <link rel="stylesheet" href="install/assets/install.css">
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
        <h1>System-Check</h1>
        <p>Funktions- und Integritätsprüfung (unabhängig vom Installationsordner)</p>
    </div>
    <?php $s = $result['summary']; ?>
    <div class="card">
        <h2>Zusammenfassung</h2>
        <p>
            <strong><?= (int) $s['total'] ?></strong> Tests –
            <span class="status-pass"><?= (int) $s['passed'] ?> OK</span>,
            <span class="status-warn"><?= (int) $s['warnings'] ?> Warnungen</span>,
            <span class="status-fail"><?= (int) $s['failed'] ?> Fehler</span>
        </p>
        <?php if ($s['success']): ?>
            <div class="alert alert-success">Alle kritischen Tests bestanden.</div>
        <?php else: ?>
            <div class="alert alert-error">Es wurden Fehler gefunden.</div>
        <?php endif; ?>
        <table>
            <thead>
                <tr><th>Gruppe</th><th>Test</th><th>Status</th><th>Meldung</th></tr>
            </thead>
            <tbody>
            <?php foreach ($result['tests'] as $test): ?>
                <tr>
                    <td><?= htmlspecialchars($test['group'], ENT_QUOTES, 'UTF-8') ?></td>
                    <td><?= htmlspecialchars($test['name'], ENT_QUOTES, 'UTF-8') ?></td>
                    <td class="status-<?= sc_status_class($test['status']) ?>"><?= strtoupper($test['status']) ?></td>
                    <td><?= htmlspecialchars($test['message'], ENT_QUOTES, 'UTF-8') ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <div class="actions">
            <a class="btn" href="system_check.php">Erneut prüfen</a>
            <a class="btn btn-secondary" href="system_check.php?format=json" target="_blank">JSON</a>
            <a class="btn btn-success" href="login.php">Zum Login</a>
        </div>
    </div>
</div>
</body>
</html>
