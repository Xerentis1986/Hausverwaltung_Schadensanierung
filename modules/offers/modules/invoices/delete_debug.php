<?php
/**
 * Rechnung löschen - DEBUG VERSION
 */

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

echo "<h1>Debug: Rechnung löschen</h1>";

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';

try {
    initDatabase();
    echo "<p style='color:green'>✓ Datenbank initialisiert</p>";
} catch (Exception $e) {
    die("<p style='color:red'>✗ Datenbank-Fehler: " . $e->getMessage() . "</p>");
}

Auth::requireLogin();
echo "<p style='color:green'>✓ Authentifiziert</p>";

// Rechnungsnummer aus URL oder Standard
$invoiceNumber = $_GET['num'] ?? 'R20260001';
$invoiceId = isset($_GET['id']) ? intval($_GET['id']) : 0;

echo "<h2>Suche Rechnung: $invoiceNumber</h2>";

try {
    if ($invoiceId > 0) {
        $invoice = db()->fetchOne("SELECT * FROM invoices WHERE id = ?", [$invoiceId]);
    } else {
        $invoice = db()->fetchOne("SELECT * FROM invoices WHERE invoice_number = ?", [$invoiceNumber]);
    }
    
    if (!$invoice) {
        die("<p style='color:red'>✗ Rechnung nicht gefunden</p>");
    }
    
    echo "<p style='color:green'>✓ Rechnung gefunden:</p>";
    echo "<pre>";
    print_r($invoice);
    echo "</pre>";
    
    echo "<h2>Status-Prüfung</h2>";
    echo "<p>Status: " . $invoice['status'] . "</p>";
    
    $deletableStatuses = ['draft', 'sent'];
    if (in_array($invoice['status'], $deletableStatuses)) {
        echo "<p style='color:green'>✓ Status erlaubt Löschen</p>";
    } else {
        echo "<p style='color:red'>✗ Status erlaubt KEIN Löschen (nur draft/sent)</p>";
    }
    
    echo "<h2>Zugehörige Daten</h2>";
    
    // Positionen
    $items = db()->fetchAll("SELECT COUNT(*) as count FROM invoice_items WHERE invoice_id = ?", [$invoice['id']]);
    echo "<p>Positionen: " . $items[0]['count'] . "</p>";
    
    // Zahlungen
    $payments = db()->fetchAll("SELECT COUNT(*) as count FROM payments WHERE invoice_id = ?", [$invoice['id']]);
    echo "<p>Zahlungen: " . $payments[0]['count'] . "</p>";
    
    // Löschen-Button
    echo "<h2>Löschen</h2>";
    echo "<form method='POST' action='delete.php'>";
    echo "<input type='hidden' name='id' value='" . $invoice['id'] . "'>";
    echo "<button type='submit' style='padding:10px 20px;background:red;color:white;border:none;cursor:pointer;'>RECHNUNG JETZT LÖSCHEN</button>";
    echo "</form>";
    
    echo "<p><a href='index.php'>→ Zurück zur Übersicht</a></p>";
    
} catch (Exception $e) {
    echo "<p style='color:red'><strong>✗ Fehler: " . $e->getMessage() . "</strong></p>";
    echo "<pre>" . $e->getTraceAsString() . "</pre>";
}
