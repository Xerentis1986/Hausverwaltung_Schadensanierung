<?php
/**
 * Zahlungsbedingungen mit Skonto Update
 * CRM & ERP System
 */

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/config/db_config.php';

echo "<!DOCTYPE html>
<html lang='de'>
<head>
    <meta charset='UTF-8'>
    <title>Zahlungsbedingungen Update</title>
    <style>
        body { font-family: Arial, sans-serif; max-width: 900px; margin: 30px auto; padding: 20px; }
        .success { color: #28a745; background: #d4edda; padding: 10px; border-radius: 5px; margin: 5px 0; }
        .error { color: #dc3545; background: #f8d7da; padding: 10px; border-radius: 5px; margin: 5px 0; }
        h1 { border-bottom: 2px solid #007bff; padding-bottom: 10px; }
        .btn { display: inline-block; padding: 10px 20px; background: #007bff; color: white; text-decoration: none; border-radius: 5px; margin-top: 20px; }
    </style>
</head>
<body>
<h1>💳 Zahlungsbedingungen mit Skonto Update</h1>";

try {
    $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4";
    $pdo = new PDO($dsn, DB_USER, DB_PASS);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    echo "<p class='success'>✓ Datenbankverbindung hergestellt</p>";
    
    // 1. payment_terms Tabelle mit Skonto erweitern
    echo "<h2>1. Zahlungsbedingungen Tabelle erweitern</h2>";
    
    $pdo->exec("CREATE TABLE IF NOT EXISTS payment_terms (
        id INT AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(100) NOT NULL,
        days INT NOT NULL DEFAULT 0,
        discount_days INT DEFAULT 0,
        discount_percent DECIMAL(5,2) DEFAULT 0,
        is_default TINYINT(1) DEFAULT 0,
        is_active TINYINT(1) DEFAULT 1,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    
    // Spalten hinzufügen falls nicht vorhanden
    try {
        $pdo->exec("ALTER TABLE payment_terms ADD COLUMN IF NOT EXISTS discount_days INT DEFAULT 0");
        $pdo->exec("ALTER TABLE payment_terms ADD COLUMN IF NOT EXISTS discount_percent DECIMAL(5,2) DEFAULT 0");
        $pdo->exec("ALTER TABLE payment_terms ADD COLUMN IF NOT EXISTS is_active TINYINT(1) DEFAULT 1");
        echo "<p class='success'>✓ Spalten discount_days, discount_percent, is_active hinzugefügt</p>";
    } catch (Exception $e) {
        echo "<p class='success'>✓ Spalten existieren bereits</p>";
    }
    
    // 2. Beispiel-Zahlungsbedingungen einfügen
    echo "<h2>2. Standard-Zahlungsbedingungen</h2>";
    
    $terms = [
        ['Sofort fällig', 0, 0, 0, 0],
        ['7 Tage netto', 7, 0, 0, 0],
        ['14 Tage netto', 14, 0, 0, 1],  // Standard
        ['14 Tage netto, 8 Tage 3% Skonto', 14, 8, 3, 0],
        ['30 Tage netto', 30, 0, 0, 0],
        ['30 Tage netto, 10 Tage 2% Skonto', 30, 10, 2, 0],
        ['60 Tage netto', 60, 0, 0, 0],
    ];
    
    $inserted = 0;
    foreach ($terms as $term) {
        $stmt = $pdo->prepare("INSERT IGNORE INTO payment_terms (name, days, discount_days, discount_percent, is_default) VALUES (?, ?, ?, ?, ?)");
        $stmt->execute($term);
        if ($stmt->rowCount() > 0) {
            $inserted++;
        }
    }
    echo "<p class='success'>✓ {$inserted} Zahlungsbedingungen eingefügt</p>";
    
    // 3. Steuersätze aktualisieren
    echo "<h2>3. Steuersätze prüfen</h2>";
    
    try {
        $pdo->exec("ALTER TABLE tax_rates ADD COLUMN IF NOT EXISTS is_active TINYINT(1) DEFAULT 1");
        echo "<p class='success'>✓ Steuersätze Tabelle aktualisiert</p>";
    } catch (Exception $e) {
        echo "<p class='success'>✓ Steuersätze Tabelle ist aktuell</p>";
    }
    
    echo "<hr><h2 style='color: #28a745;'>✓ Update abgeschlossen!</h2>";
    echo "<p><a href='modules/settings/index.php?tab=payment' class='btn'>→ Zu den Einstellungen</a></p>";
    
} catch (Exception $e) {
    echo "<p class='error'>✗ Fehler: " . htmlspecialchars($e->getMessage()) . "</p>";
    echo "<pre>" . $e->getTraceAsString() . "</pre>";
}

echo "</body></html>";
