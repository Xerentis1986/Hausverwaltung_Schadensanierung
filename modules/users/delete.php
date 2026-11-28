<?php
/**
 * Benutzer löschen
 * CRM & ERP System
 */

require_once __DIR__ . '/../../modules/auth.php';

Auth::requireAdmin();

$userId = $_GET['id'] ?? null;

if (!$userId) {
    header('Location: index.php?error=Keine Benutzer-ID angegeben');
    exit;
}

$result = Auth::deleteUser($userId);

if ($result['success']) {
    header('Location: index.php?success=' . urlencode($result['message']));
} else {
    header('Location: index.php?error=' . urlencode($result['message']));
}
exit;
?>