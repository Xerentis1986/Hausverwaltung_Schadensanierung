<?php
require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/order.class.php';
require_once __DIR__ . '/../purchase_orders/purchase_order.class.php';

initDatabase();
Auth::requireLogin();

$orderId = (int)($_GET['id'] ?? 0);
if ($orderId <= 0) {
    header('Location: index.php?error=Ungültige Auftrags-ID');
    exit;
}

$sync = Order::syncReservationsForOrder($orderId);
$shortages = $sync['shortages'] ?? [];
if (empty($shortages)) {
    header('Location: view.php?id=' . $orderId . '&success=Keine Fehlmengen vorhanden');
    exit;
}

$result = PurchaseOrder::createSuggestionsForOrderShortages($orderId, $shortages, $_SESSION['user_id'] ?? null);
if (!empty($result['success'])) {
    Order::markShortagesAsOrdered($orderId, $shortages);
    header('Location: ../purchase_orders/index.php?suggestion=1&success=Bestellvorschlag erstellt');
    exit;
}

header('Location: view.php?id=' . $orderId . '&error=' . urlencode($result['message'] ?? 'Fehler'));
exit;

