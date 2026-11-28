<?php
/**
 * Auftrag löschen
 * CRM & ERP System
 */

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';

try {
    initDatabase();
} catch (Exception $e) {
    die('Datenbank-Fehler: ' . $e->getMessage());
}

Auth::requireLogin();

$orderId = isset($_GET['id']) ? intval($_GET['id']) : 0;

if ($orderId <= 0) {
    header('Location: index.php?error=Keine gültige Auftrags-ID');
    exit;
}

try {
    // Prüfen ob bereits Rechnungen existieren
    $existingInvoices = db()->fetchOne("SELECT COUNT(*) as count FROM invoices WHERE order_id = ?", [$orderId]);
    if ($existingInvoices['count'] > 0) {
        header('Location: index.php?error=Auftrag kann nicht gelöscht werden - bereits Rechnungen vorhanden');
        exit;
    }
    
    // Transaktion starten
    db()->beginTransaction();
    
    // Positionen löschen
    db()->delete('order_items', "order_id = ?", [$orderId]);
    
    // Auftrag löschen
    db()->delete('orders', "id = ?", [$orderId]);
    
    db()->commit();
    
    header('Location: index.php?success=Auftrag gelöscht');
    exit;
    
} catch (Exception $e) {
    db()->rollback();
    header('Location: index.php?error=' . urlencode('Fehler beim Löschen: ' . $e->getMessage()));
    exit;
}
