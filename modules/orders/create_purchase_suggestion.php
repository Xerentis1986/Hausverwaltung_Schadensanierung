<?php
require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/order.class.php';
require_once __DIR__ . '/../purchase_orders/purchase_order.class.php';

initDatabase();
Auth::requireLogin();

$orderId = (int)($_GET['id'] ?? 0);
$mode = (string)($_GET['mode'] ?? 'shortage');
if (!in_array($mode, ['shortage', 'full'], true)) {
    $mode = 'shortage';
}

if ($orderId <= 0) {
    header('Location: index.php?error=Ungültige Auftrags-ID');
    exit;
}

$result = PurchaseOrder::createSuggestionsFromSalesOrder($orderId, $_SESSION['user_id'] ?? null, $mode);
if (!empty($result['success'])) {
    $msg = 'Bestellvorschlag erstellt (' . (int)($result['added'] ?? 0) . ' Position(en))';
    if (!empty($result['skipped_no_supplier'])) {
        $msg .= ' — ' . (int)$result['skipped_no_supplier'] . ' ohne Lieferant übersprungen';
    }
    header('Location: ../purchase_orders/index.php?suggestion=1&suggestion_kind=sales_order&sales_order_id=' . $orderId . '&success=' . urlencode($msg));
    exit;
}

header('Location: view.php?id=' . $orderId . '&error=' . urlencode($result['message'] ?? 'Fehler'));
exit;
