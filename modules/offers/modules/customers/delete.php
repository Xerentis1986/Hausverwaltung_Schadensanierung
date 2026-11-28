<?php
/**
 * Kunde löschen
 * CRM & ERP System
 */

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/customer.class.php';

Auth::requireLogin();

$customerId = $_GET['id'] ?? null;

if (!$customerId) {
    header('Location: index.php?error=Keine Kunden-ID angegeben');
    exit;
}

$result = Customer::delete($customerId);

if ($result['success']) {
    header('Location: index.php?success=' . urlencode($result['message']));
} else {
    header('Location: index.php?error=' . urlencode($result['message']));
}
exit;
?>