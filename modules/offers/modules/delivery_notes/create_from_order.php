<?php
require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/delivery_note.class.php';

initDatabase();
Auth::requireLogin();

$orderId = (int)($_GET['order_id'] ?? 0);
 $ignoreShortagePrompt = isset($_GET['ignore_shortage']) && $_GET['ignore_shortage'] === '1';
if ($orderId <= 0) {
    header('Location: ../orders/index.php?error=Ungültige Auftrags-ID');
    exit;
}

$result = DeliveryNote::createFromOrder($orderId, $_SESSION['user_id'] ?? null, [
    'ignore_shortage_prompt' => $ignoreShortagePrompt
]);
if (!empty($result['success'])) {
    header('Location: view.php?id=' . (int)$result['delivery_note_id'] . '&success=Lieferschein erstellt');
    exit;
}

header('Location: ../orders/view.php?id=' . $orderId . '&error=' . urlencode($result['message'] ?? 'Umwandlung fehlgeschlagen'));
exit;

