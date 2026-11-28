<?php
/**
 * Auftrag löschen - DEBUG VERSION
 */

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

echo "<h1>Debug: Auftrag löschen</h1>";

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';

try {
    initDatabase();
    echo "<p style='color:green'>✓ Datenbank initialisiert</p>";
} catch (Exception $e) {
    die("<p style='color:red'>✗ Datenbank-Fehler: " . $e->getMessage() . "</p>");
}

Auth::requireLogin();
echo "<p style='color:green'>✓ Authentifiziert als: " . ($_SESSION['user_name'] ?? 'Unbekannt') . "</p>";

$orderId = $_GET['id'] ?? null;
echo "<p>Auftrags-ID: " . htmlspecialchars($orderId ?? 'nicht gesetzt') . "</p>";

if (!$orderId) {
    die("<p style='color:red'>✗ Keine Auftrags-ID</p>");
}

try {
    // Auftrag prüfen
    $order = db()->fetchOne("SELECT * FROM orders WHERE id = ?", [$orderId]);
    if (!$order) {
        die("<p style='color:red'>✗ Auftrag nicht gefunden</p>");
    }
    echo "<p style='color:green'>✓ Auftrag gefunden: " . htmlspecialchars($order['order_number']) . "</p>";
    
    // Rechnungen prüfen
    $existingInvoices = db()->fetchOne("SELECT COUNT(*) as count FROM invoices WHERE order_id = ?", [$orderId]);
    echo "<p>Vorhandene Rechnungen: " . $existingInvoices['count'] . "</p>";
    
    if ($existingInvoices['count'] > 0) {
        die("<p style='color:red'>✗ Kann nicht löschen - Rechnungen vorhanden</p>");
    }
    
    // Löschen versuchen
    echo "<h2>Löschen wird gestartet...</h2>";
    
    db()->beginTransaction();
    echo "<p>✓ Transaktion gestartet</p>";
    
    // Positionen löschen
    $result = db()->delete('order_items', "order_id = ?", [$orderId]);
    echo "<p>✓ Positionen gelöscht (oder keine vorhanden)</p>";
    
    // Auftrag löschen
    $result = db()->delete('orders', "id = ?", [$orderId]);
    echo "<p>✓ Auftrag gelöscht</p>";
    
    db()->commit();
    echo "<p style='color:green'><strong>✓ Erfolgreich gelöscht!</strong></p>";
    
    echo "<p><a href='index.php'>→ Zurück zur Übersicht</a></p>";
    
} catch (Exception $e) {
    db()->rollback();
    echo "<p style='color:red'><strong>✗ Fehler: " . $e->getMessage() . "</strong></p>";
    echo "<pre>" . $e->getTraceAsString() . "</pre>";
}
