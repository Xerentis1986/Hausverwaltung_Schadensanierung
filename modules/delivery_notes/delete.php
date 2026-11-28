<?php
require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/delivery_note.class.php';

initDatabase();
Auth::requireLogin();

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
    header('Location: index.php?error=Ungültige ID');
    exit;
}

$result = DeliveryNote::delete($id);
if (!empty($result['success'])) {
    header('Location: index.php?success=Lieferschein gelöscht');
    exit;
}

header('Location: index.php?error=' . urlencode($result['message'] ?? 'Löschen fehlgeschlagen'));
exit;

