<?php
require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/issue_slip.class.php';

initDatabase();
Auth::requireLogin();

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
    header('Location: index.php?error=Ungültiger Ausfolgeschein');
    exit;
}

$result = IssueSlip::delete($id);
if (!empty($result['success'])) {
    header('Location: index.php?success=Ausfolgeschein gelöscht');
    exit;
}

header('Location: view.php?id=' . $id . '&error=' . urlencode($result['message'] ?? 'Löschen fehlgeschlagen'));
exit;
