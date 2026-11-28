<?php
/**
 * Einstellungen-Update
 * Fügt fehlende Standard-Einstellungen hinzu
 */

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/config/db_config.php';

echo "<!DOCTYPE html>
<html lang='de'>
<head>
    <meta charset='UTF-8'>
    <title>Einstellungen-Update</title>
    <style>
        body { font-family: Arial, sans-serif; max-width: 800px; margin: 30px auto; padding: 20px; }
        .success { color: #28a745; background: #d4edda; padding: 10px; border-radius: 5px; margin: 5px 0; }
        .error { color: #dc3545; background: #f8d7da; padding: 10px; border-radius: 5px; margin: 5px 0; }
        h1 { border-bottom: 2px solid #007bff; padding-bottom: 10px; }
        .btn { display: inline-block; padding: 10px 20px; background: #007bff; color: white; text-decoration: none; border-radius: 5px; margin-top: 20px; }
    </style>
</head>
<body>
<h1>⚙ Einstellungen-Update</h1>";

try {
    $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4";
    $pdo = new PDO($dsn, DB_USER, DB_PASS);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    echo "<p class='success'>✓ Datenbankverbindung hergestellt</p>";
    
    // Tabelle erstellen falls nicht vorhanden
    $pdo->exec("CREATE TABLE IF NOT EXISTS company_settings (
        id INT AUTO_INCREMENT PRIMARY KEY,
        setting_key VARCHAR(100) NOT NULL UNIQUE,
        setting_value TEXT,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    
    echo "<p class='success'>✓ Tabelle company_settings geprüft/erstellt</p>";
    
    // Standard-Einstellungen
    $defaultSettings = [
        ['company_name', 'Ihr Unternehmen'],
        ['company_street', ''],
        ['company_zip', ''],
        ['company_city', ''],
        ['company_phone', ''],
        ['company_email', ''],
        ['company_website', ''],
        ['company_vat_id', ''],
        ['company_tax_number', ''],
        ['company_bank', ''],
        ['company_iban', ''],
        ['company_bic', ''],
        ['company_logo', ''],
        ['invoice_prefix', 'RE'],
        ['offer_prefix', 'AN'],
        ['order_prefix', 'AU'],
        ['default_tax_rate', '20'],
        ['default_payment_terms', '14']
    ];
    
    $inserted = 0;
    foreach ($defaultSettings as $setting) {
        $stmt = $pdo->prepare("INSERT IGNORE INTO company_settings (setting_key, setting_value) VALUES (?, ?)");
        $stmt->execute([$setting[0], $setting[1]]);
        if ($stmt->rowCount() > 0) {
            $inserted++;
        }
    }
    
    echo "<p class='success'>✓ {$inserted} Standard-Einstellungen hinzugefügt</p>";
    
    // tax_rates is_active Spalte prüfen/hinzufügen
    echo "<h2>tax_rates - is_active Spalte</h2>";
    try {
        $pdo->exec("ALTER TABLE tax_rates ADD COLUMN IF NOT EXISTS is_active TINYINT(1) DEFAULT 1");
        echo "<p class='success'>✓ is_active Spalte in tax_rates hinzugefügt</p>";
    } catch (PDOException $e) {
        echo "<p class='warning'>⚠ " . (strpos($e->getMessage(), 'Duplicate') ? 'Spalte existiert bereits' : $e->getMessage()) . "</p>";
    }
    
    echo "<hr><h2 style='color: #28a745;'>✓ Update abgeschlossen!</h2>";
    echo "<p><a href='modules/settings/index.php' class='btn'>→ Zu den Einstellungen</a></p>";
    
} catch (Exception $e) {
    echo "<p class='error'>✗ Fehler: " . htmlspecialchars($e->getMessage()) . "</p>";
}

echo "</body></html>";
