<?php
/**
 * Teilrechnungsnummern korrigieren
 * Setzt alle partial_invoice_number auf fortlaufende Nummern pro Auftrag
 */

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/config/db_config.php';

echo "<h1>Teilrechnungsnummern korrigieren</h1>";

try {
    $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4";
    $pdo = new PDO($dsn, DB_USER, DB_PASS);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    // Alle Aufträge mit Teilrechnungen abrufen
    $orders = $pdo->query("SELECT DISTINCT order_id FROM invoices WHERE invoice_type = 'partial' AND order_id IS NOT NULL ORDER BY order_id")->fetchAll(PDO::FETCH_COLUMN);
    
    echo "<p>Gefundene Aufträge mit Teilrechnungen: " . count($orders) . "</p>";
    
    foreach ($orders as $orderId) {
        // Teilrechnungen dieses Auftrags nach Erstellungsdatum sortieren
        $stmt = $pdo->prepare("SELECT id, created_at FROM invoices WHERE order_id = ? AND invoice_type = 'partial' ORDER BY created_at ASC");
        $stmt->execute([$orderId]);
        $invoices = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        echo "<h3>Auftrag ID: $orderId</h3>";
        echo "<ul>";
        
        $counter = 1;
        foreach ($invoices as $invoice) {
            $updateStmt = $pdo->prepare("UPDATE invoices SET partial_invoice_number = ? WHERE id = ?");
            $updateStmt->execute([$counter, $invoice['id']]);
            
            // Titel aktualisieren
            $orderStmt = $pdo->prepare("SELECT order_number FROM orders WHERE id = ?");
            $orderStmt->execute([$orderId]);
            $order = $orderStmt->fetch(PDO::FETCH_ASSOC);
            $orderNumber = $order['order_number'] ?? 'Unbekannt';
            
            $newTitle = $counter . '. Teilrechnung zu Auftrag ' . $orderNumber;
            $titleStmt = $pdo->prepare("UPDATE invoices SET title = ? WHERE id = ?");
            $titleStmt->execute([$newTitle, $invoice['id']]);
            
            echo "<li>Rechnung ID {$invoice['id']}: Nummer = $counter, Titel = '$newTitle'</li>";
            $counter++;
        }
        
        echo "</ul>";
    }
    
    // Prüfen ob Spalte existiert, falls nicht erstellen
    $stmt = $pdo->query("SHOW COLUMNS FROM invoices LIKE 'partial_invoice_number'");
    if ($stmt->rowCount() == 0) {
        $pdo->exec("ALTER TABLE invoices ADD COLUMN partial_invoice_number INT DEFAULT 0 AFTER invoice_type");
        echo "<p style='color:green'>✓ Spalte partial_invoice_number erstellt</p>";
    }
    
    // Prüfen ob Leistungszeitraum-Spalten existieren
    $stmt = $pdo->query("SHOW COLUMNS FROM invoices LIKE 'service_period_from'");
    if ($stmt->rowCount() == 0) {
        $pdo->exec("ALTER TABLE invoices ADD COLUMN service_period_from DATE AFTER due_date");
        echo "<p style='color:green'>✓ Spalte service_period_from erstellt</p>";
    }
    
    $stmt = $pdo->query("SHOW COLUMNS FROM invoices LIKE 'service_period_to'");
    if ($stmt->rowCount() == 0) {
        $pdo->exec("ALTER TABLE invoices ADD COLUMN service_period_to DATE AFTER service_period_from");
        echo "<p style='color:green'>✓ Spalte service_period_to erstellt</p>";
    }
    
    echo "<p style='color:green'><strong>✓ Update abgeschlossen!</strong></p>";
    
} catch (Exception $e) {
    echo "<p style='color:red'>✗ Fehler: " . $e->getMessage() . "</p>";
}

echo "<p><a href='index.php'>→ Zum Dashboard</a></p>";
