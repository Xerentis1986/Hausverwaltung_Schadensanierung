<?php
/**
 * Element aus Papierkorb wiederherstellen
 */

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../../db/trash_system.php';

try {
    initDatabase();
} catch (Exception $e) {
    die('<h2>Datenbank-Fehler</h2><p>' . htmlspecialchars($e->getMessage()) . '</p>');
}

Auth::requireLogin();
Auth::requireAdmin();

$trashId = isset($_GET['id']) ? intval($_GET['id']) : 0;

if ($trashId <= 0) {
    header('Location: index.php?error=Keine gültige ID');
    exit;
}

$result = TrashSystem::restore($trashId);

if ($result['success']) {
    header('Location: index.php?success=Element wiederhergestellt (neue ID: ' . $result['new_id'] . ')');
} else {
    header('Location: index.php?error=' . urlencode($result['message']));
}
exit;
