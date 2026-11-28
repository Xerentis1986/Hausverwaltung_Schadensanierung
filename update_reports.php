<?php
/**
 * Reports Update - Neue Tabellen und Spalten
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
    <title>Reports Update</title>
    <style>
        body { font-family: Arial, sans-serif; max-width: 900px; margin: 30px auto; padding: 20px; }
        .success { color: #28a745; background: #d4edda; padding: 10px; border-radius: 5px; margin: 5px 0; }
        .error { color: #dc3545; background: #f8d7da; padding: 10px; border-radius: 5px; margin: 5px 0; }
        h1 { border-bottom: 2px solid #007bff; padding-bottom: 10px; }
        .btn { display: inline-block; padding: 10px 20px; background: #007bff; color: white; text-decoration: none; border-radius: 5px; margin-top: 20px; }
    </style>
</head>
<body>
<h1>📊 Reports Update</h1>";

try {
    $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4";
    $pdo = new PDO($dsn, DB_USER, DB_PASS);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    echo "<p class='success'>✓ Datenbankverbindung hergestellt</p>";
    
    // 1. cashbook Tabelle
    echo "<h2>1. Kassabuch Tabelle</h2>";
    $pdo->exec("CREATE TABLE IF NOT EXISTS cashbook (
        id INT AUTO_INCREMENT PRIMARY KEY,
        date DATE NOT NULL,
        receipt_number VARCHAR(50),
        description TEXT NOT NULL,
        type ENUM('income', 'expense') NOT NULL,
        amount DECIMAL(12,2) NOT NULL,
        opening_balance DECIMAL(12,2) DEFAULT 0,
        closing_balance DECIMAL(12,2) DEFAULT 0,
        category VARCHAR(50),
        user_id INT,
        notes TEXT,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_date (date),
        INDEX idx_type (type),
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    echo "<p class='success'>✓ Kassabuch-Tabelle erstellt</p>";
    
    // 2. expense_categories
    echo "<h2>2. Ausgaben-Kategorien</h2>";
    $pdo->exec("CREATE TABLE IF NOT EXISTS expense_categories (
        id INT AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(50) NOT NULL UNIQUE,
        description TEXT,
        is_active TINYINT(1) DEFAULT 1,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    
    $categories = ['Büromaterial', 'Reisekosten', 'Software', 'Hardware', 'Marketing', 
                   'Telekommunikation', 'Miete', 'Versicherung', 'Fortbildung', 'Sonstiges'];
    foreach ($categories as $cat) {
        $pdo->prepare("INSERT IGNORE INTO expense_categories (name) VALUES (?)")->execute([$cat]);
    }
    echo "<p class='success'>✓ Ausgaben-Kategorien erstellt</p>";
    
    // 3. payment_terms
    echo "<h2>3. Zahlungsbedingungen</h2>";
    $pdo->exec("CREATE TABLE IF NOT EXISTS payment_terms (
        id INT AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(50) NOT NULL,
        days INT NOT NULL,
        is_default TINYINT(1) DEFAULT 0,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    
    $terms = [
        ['Sofort fällig', 0, 0],
        ['7 Tage netto', 7, 0],
        ['14 Tage netto', 14, 1],
        ['30 Tage netto', 30, 0],
        ['60 Tage netto', 60, 0]
    ];
    foreach ($terms as $term) {
        $pdo->prepare("INSERT IGNORE INTO payment_terms (name, days, is_default) VALUES (?, ?, ?)")
            ->execute($term);
    }
    echo "<p class='success'>✓ Zahlungsbedingungen erstellt</p>";
    
    // 4. company_settings
    echo "<h2>4. Firmeneinstellungen</h2>";
    $pdo->exec("CREATE TABLE IF NOT EXISTS company_settings (
        id INT AUTO_INCREMENT PRIMARY KEY,
        setting_key VARCHAR(100) NOT NULL UNIQUE,
        setting_value TEXT,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    
    $defaultSettings = [
        ['company_name', 'Ihr Unternehmen'],
        ['default_tax_rate', '20'],
        ['default_payment_terms', '14'],
        ['invoice_prefix', 'RE'],
        ['offer_prefix', 'AN'],
        ['order_prefix', 'AU'],
        ['expense_prefix', 'AUS'],
        ['purchase_prefix', 'BE']
    ];
    foreach ($defaultSettings as $setting) {
        $pdo->prepare("INSERT IGNORE INTO company_settings (setting_key, setting_value) VALUES (?, ?)")
            ->execute($setting);
    }
    echo "<p class='success'>✓ Firmeneinstellungen erstellt</p>";
    
    // 5. Tabellen erweitern
    echo "<h2>5. Tabellen erweitern</h2>";
    
    try {
        $pdo->exec("ALTER TABLE expenses ADD COLUMN IF NOT EXISTS approved_by INT AFTER user_id");
        $pdo->exec("ALTER TABLE expenses ADD COLUMN IF NOT EXISTS approved_at DATETIME AFTER approved_by");
        echo "<p class='success'>✓ expenses erweitert</p>";
    } catch (Exception $e) {
        echo "<p class='error'>⚠ expenses: " . $e->getMessage() . "</p>";
    }
    
    try {
        $pdo->exec("ALTER TABLE payments ADD COLUMN IF NOT EXISTS expense_id INT AFTER invoice_id");
        echo "<p class='success'>✓ payments erweitert</p>";
    } catch (Exception $e) {
        echo "<p class='error'>⚠ payments: " . $e->getMessage() . "</p>";
    }
    
    try {
        $pdo->exec("ALTER TABLE tax_rates ADD COLUMN IF NOT EXISTS is_active TINYINT(1) DEFAULT 1");
        echo "<p class='success'>✓ tax_rates erweitert</p>";
    } catch (Exception $e) {
        echo "<p class='error'>⚠ tax_rates: " . $e->getMessage() . "</p>";
    }
    
    // 6. Upload-Verzeichnisse
    echo "<h2>6. Upload-Verzeichnisse</h2>";
    $dirs = ['uploads/receipts', 'uploads/logos', 'uploads/documents'];
    foreach ($dirs as $dir) {
        $path = __DIR__ . '/' . $dir;
        if (!is_dir($path)) {
            mkdir($path, 0755, true);
            echo "<p class='success'>✓ {$dir} erstellt</p>";
        }
    }
    
    echo "<hr><h2 style='color: #28a745;'>✓ Update abgeschlossen!</h2>";
    echo "<p><a href='modules/reports/index.php' class='btn'>→ Zu den Auswertungen</a></p>";
    
} catch (Exception $e) {
    echo "<p class='error'>✗ Fehler: " . htmlspecialchars($e->getMessage()) . "</p>";
    echo "<pre>" . $e->getTraceAsString() . "</pre>";
}

echo "</body></html>";
