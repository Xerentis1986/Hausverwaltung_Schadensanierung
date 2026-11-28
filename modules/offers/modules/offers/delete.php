<?php
/**
 * Angebot löschen
 * CRM & ERP System
 */

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/offer.class.php';

Auth::requireLogin();

$offerId = $_GET['id'] ?? null;

if (!$offerId) {
    header('Location: index.php?error=Keine Angebots-ID angegeben');
    exit;
}

$result = Offer::delete($offerId);

if ($result['success']) {
    header('Location: index.php?success=' . urlencode($result['message']));
} else {
    header('Location: index.php?error=' . urlencode($result['message']));
}
exit;
?>