<?php
/**
 * Mahnung als bezahlt markieren
 * CRM & ERP System
 */

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/reminder.class.php';

Auth::requireLogin();

$reminderId = $_GET['id'] ?? null;

if (!$reminderId) {
    header('Location: index.php?error=Keine Mahnungs-ID angegeben');
    exit;
}

$result = Reminder::markAsPaid($reminderId);

if ($result['success']) {
    header('Location: index.php?success=Mahnung als bezahlt markiert');
} else {
    header('Location: index.php?error=' . urlencode($result['message']));
}
exit;
?>