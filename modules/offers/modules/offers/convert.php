<?php
/**
 * Angebot in Auftrag umwandeln
 * CRM & ERP System
 */

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/offer.class.php';

try {
    initDatabase();
} catch (Exception $e) {
    die('<h2>Datenbank-Fehler</h2><p>' . htmlspecialchars($e->getMessage()) . '</p>');
}

Auth::requireLogin();

$offerId = $_GET['id'] ?? null;

if (!$offerId) {
    header('Location: index.php?error=Keine Angebots-ID angegeben');
    exit;
}

try {
    $user = Auth::getCurrentUser();
    $result = Offer::convertToOrder($offerId, $user['id']);

    if ($result['success']) {
        header('Location: ../orders/index.php?success=' . urlencode($result['message']));
    } else {
        header('Location: index.php?error=' . urlencode($result['message']));
    }
} catch (Exception $e) {
    header('Location: index.php?error=' . urlencode('Fehler: ' . $e->getMessage()));
}
exit;
?>