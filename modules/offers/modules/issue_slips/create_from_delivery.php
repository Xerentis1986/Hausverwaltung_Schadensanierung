<?php
require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/issue_slip.class.php';

initDatabase();
Auth::requireLogin();

$deliveryNoteId = (int)($_GET['delivery_note_id'] ?? 0);
if ($deliveryNoteId <= 0) {
    header('Location: ../delivery_notes/index.php?error=Ungültige Lieferschein-ID');
    exit;
}

$result = IssueSlip::createFromDeliveryNote($deliveryNoteId, $_SESSION['user_id'] ?? null);
if (!empty($result['success'])) {
    header('Location: view.php?id=' . (int)$result['id'] . '&success=Ausfolgeschein erstellt');
    exit;
}
header('Location: ../delivery_notes/view.php?id=' . $deliveryNoteId . '&error=' . urlencode($result['message'] ?? 'Fehler'));
exit;

