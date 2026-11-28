<?php
/**
 * Rechnung prüfen
 */
ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/config/db_config.php';

try {
    $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4";
    $pdo = new PDO($dsn, DB_USER, DB_PASS);
    
    $invoice = $pdo->query("SELECT * FROM invoices WHERE invoice_number = 'R20260001'")->fetch(PDO::FETCH_ASSOC);
    
    if ($invoice) {
        echo "<h2>Rechnung R20260001 gefunden</h2>";
        echo "<p>ID: " . $invoice['id'] . "</p>";
        echo "<p>Status: <strong>" . $invoice['status'] . "</strong></p>";
        echo "<p>Betrag: " . $invoice['total_amount'] . " €</p>";
        
        if (in_array($invoice['status'], ['draft', 'sent'])) {
            echo "<p style='color:green'>✓ Kann gelöscht werden</p>";
            echo "<a href='modules/invoices/delete.php?id=" . $invoice['id'] . "' style='background:red;color:white;padding:10px 20px;text-decoration:none;display:inline-block;margin:10px 0;'>JETZT LÖSCHEN</a>";
        } else {
            echo "<p style='color:red'>✗ Kann NICHT gelöscht werden (Status nicht 'draft' oder 'sent')</p>";
        }
    } else {
        echo "<p>Rechnung nicht gefunden</p>";
    }
    
} catch (Exception $e) {
    echo "Fehler: " . $e->getMessage();
}

echo "<p><a href='modules/invoices/'>→ Zurück zu Rechnungen</a></p>";
