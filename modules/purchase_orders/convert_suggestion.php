<?php
require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/purchase_order.class.php';

initDatabase();
Auth::requireLogin();

$id = (int)($_GET['id'] ?? 0);
$allForOrder = (int)($_GET['sales_order_id'] ?? 0);

if ($allForOrder > 0) {
    $result = PurchaseOrder::convertAllSuggestionsForSalesOrder($allForOrder);
    if (!empty($result['success'])) {
        header('Location: ../orders/view.php?id=' . $allForOrder . '&success=' . urlencode($result['message'] ?? 'Umgewandelt'));
    } else {
        header('Location: ../orders/view.php?id=' . $allForOrder . '&error=' . urlencode($result['message'] ?? 'Fehler'));
    }
    exit;
}

if ($id <= 0) {
    header('Location: index.php?error=Ungültige ID');
    exit;
}

$po = PurchaseOrder::getById($id);
$result = PurchaseOrder::convertSuggestionToOrder($id);
if (!empty($result['success'])) {
    header('Location: view.php?id=' . $id . '&success=' . urlencode($result['message'] ?? 'Umgewandelt'));
    exit;
}

$back = !empty($po['sales_order_id'])
    ? '../orders/view.php?id=' . (int)$po['sales_order_id']
    : 'index.php?suggestion=1';
header('Location: ' . $back . '&error=' . urlencode($result['message'] ?? 'Fehler'));
exit;
