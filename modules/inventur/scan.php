<?php
/**
 * Inventur-Scan leitet in den Lagerscan (Inventur-Modus) weiter.
 */
declare(strict_types=1);

require_once __DIR__ . '/includes/inventur_bootstrap.php';
inventur_bootstrap();

$sessionId = (int) ($_GET['id'] ?? 0);
$session = InventurService::getSession($sessionId);
if (!$session) {
    header('Location: index.php?error=' . urlencode('Inventur nicht gefunden.'));
    exit;
}
if (($session['status'] ?? '') !== 'running') {
    header('Location: view.php?id=' . $sessionId . '&error=' . urlencode('Scan nur bei laufender Inventur möglich.'));
    exit;
}

header('Location: ' . InventurService::warehouseScanUrl($sessionId));
exit;
