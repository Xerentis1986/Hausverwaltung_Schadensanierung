<?php
require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/purchase_order.class.php';

initDatabase();
Auth::requireLogin();

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
    header('Location: index.php?suggestion=1&error=' . urlencode('Ungültige ID'));
    exit;
}

$po = PurchaseOrder::getById($id);
if (!$po) {
    header('Location: index.php?suggestion=1&error=' . urlencode('Bestellvorschlag nicht gefunden'));
    exit;
}

$isSuggestion = !empty($po['is_reorder_suggestion']);
$result = $isSuggestion
    ? PurchaseOrder::deleteSuggestion($id)
    : PurchaseOrder::delete($id);

$redirect = 'index.php';
if ($isSuggestion) {
    $redirect = 'index.php?suggestion=1';
    if (($po['suggestion_kind'] ?? '') === 'sales_order') {
        $redirect .= '&suggestion_kind=sales_order';
    }
    if (!empty($po['sales_order_id'])) {
        $redirect .= '&sales_order_id=' . (int)$po['sales_order_id'];
    }
}

if (!empty($result['success'])) {
    header('Location: ' . $redirect . '&success=' . urlencode($result['message'] ?? 'Gelöscht'));
    exit;
}

header('Location: ' . $redirect . '&error=' . urlencode($result['message'] ?? 'Fehler'));
exit;
