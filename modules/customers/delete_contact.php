<?php
/**
 * Kontakt löschen
 * CRM & ERP System
 */

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/customer.class.php';

Auth::requireLogin();

$contactId = $_GET['id'] ?? null;

if (!$contactId) {
    header('Location: index.php?error=Keine Kontakt-ID angegeben');
    exit;
}

$contact = Customer::getContact($contactId);
$customerId = $contact['customer_id'] ?? null;

Customer::deleteContact($contactId);

header('Location: form.php?id=' . $customerId . '&success=Kontakt gelöscht');
exit;
?>