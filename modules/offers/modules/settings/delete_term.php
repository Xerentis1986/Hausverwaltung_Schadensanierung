<?php
/**
 * Zahlungsbedingung löschen
 * CRM & ERP System
 */

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';

Auth::requireAdmin();
initDatabase();

$id = $_GET['id'] ?? null;

if ($id) {
    db()->delete('payment_terms', 'id = ?', [$id]);
}

header('Location: index.php');
exit;
?>