<?php
/**
 * Mahnung an Inkasso übergeben
 * CRM & ERP System
 */

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/reminder.class.php';

Auth::requireManager();

$reminderId = $_GET['id'] ?? null;

if (!$reminderId) {
    header('Location: index.php?error=Keine Mahnungs-ID angegeben');
    exit;
}

$result = Reminder::escalateToCollection($reminderId);

if ($result['success']) {
    header('Location: index.php?success=Mahnung an Inkasso übergeben');
} else {
    header('Location: index.php?error=' . urlencode($result['message']));
}
exit;
?>