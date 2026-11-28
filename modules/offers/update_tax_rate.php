<?php
/**
 * Steuersatz auf 20% aktualisieren
 * CRM & ERP System
 */

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/config/db_config.php';

echo "<h1>Steuersatz auf 20% aktualisieren</h1>";

try {
    $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4";
    $pdo = new PDO($dsn, DB_USER, DB_PASS);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    // Steuersätze aktualisieren
    $pdo->exec("UPDATE tax_rates SET rate = 20.00, name = '20% MwSt.' WHERE is_default = 1");
    $pdo->exec("UPDATE tax_rates SET rate = 10.00, name = '10% MwSt.' WHERE rate = 7.00");
    
    // System-Einstellung aktualisieren
    $pdo->exec("UPDATE system_settings SET setting_value = '20' WHERE setting_key = 'default_tax_rate'");
    
    // Tabellen-Defaults aktualisieren
    $pdo->exec("ALTER TABLE articles ALTER COLUMN tax_rate SET DEFAULT 20");
    $pdo->exec("ALTER TABLE offers ALTER COLUMN tax_rate SET DEFAULT 20");
    $pdo->exec("ALTER TABLE orders ALTER COLUMN tax_rate SET DEFAULT 20");
    $pdo->exec("ALTER TABLE invoices ALTER COLUMN tax_rate SET DEFAULT 20");
    $pdo->exec("ALTER TABLE purchase_orders ALTER COLUMN tax_rate SET DEFAULT 20");
    $pdo->exec("ALTER TABLE expenses ALTER COLUMN tax_rate SET DEFAULT 20");
    
    echo "<p style='color:green'>✓ Steuersatz erfolgreich auf 20% aktualisiert!</p>";
    
    // Aktuelle Steuersätze anzeigen
    $stmt = $pdo->query("SELECT * FROM tax_rates");
    $taxRates = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo "<h2>Aktuelle Steuersätze:</h2>";
    echo "<table border='1' cellpadding='10'>";
    echo "<tr><th>Name</th><th>Satz</th><th>Standard</th></tr>";
    foreach ($taxRates as $rate) {
        echo "<tr>";
        echo "<td>" . htmlspecialchars($rate['name']) . "</td>";
        echo "<td>" . $rate['rate'] . "%</td>";
        echo "<td>" . ($rate['is_default'] ? 'Ja' : 'Nein') . "</td>";
        echo "</tr>";
    }
    echo "</table>";
    
} catch (Exception $e) {
    echo "<p style='color:red'>✗ Fehler: " . $e->getMessage() . "</p>";
}

echo "<p><a href='index.php'>→ Zum Dashboard</a></p>";
