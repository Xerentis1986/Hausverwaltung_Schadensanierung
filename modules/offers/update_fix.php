<?php
/**
 * Datenbank-Fix: Fehlende Spalten hinzufügen
 */

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/config/db_config.php';

echo "<!DOCTYPE html>
<html lang='de'>
<head>
    <meta charset='UTF-8'>
    <title>Datenbank-Fix</title>
    <style>
        body { font-family: Arial, sans-serif; max-width: 800px; margin: 30px auto; padding: 20px; }
        .success { color: #28a745; background: #d4edda; padding: 10px; border-radius: 5px; margin: 5px 0; }
        .error { color: #dc3545; background: #f8d7da; padding: 10px; border-radius: 5px; margin: 5px 0; }
        .warning { color: #856404; background: #fff3cd; padding: 10px; border-radius: 5px; margin: 5px 0; }
        h1 { border-bottom: 2px solid #007bff; padding-bottom: 10px; }
        h2 { color: #555; margin-top: 25px; }
        .btn { display: inline-block; padding: 10px 20px; background: #007bff; color: white; text-decoration: none; border-radius: 5px; }
    </style>
</head>
<body>
<h1>🔧 Datenbank-Fix</h1>";

try {
    $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4";
    $pdo = new PDO($dsn, DB_USER, DB_PASS);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    echo "<p class='success'>✓ Datenbankverbindung hergestellt</p>";
    
    $fixes = [];
    
    // 1. discount_amount in offer_items
    echo "<h2>1. offer_items - discount_amount</h2>";
    try {
        $pdo->exec("ALTER TABLE offer_items ADD COLUMN discount_amount DECIMAL(12,2) DEFAULT 0 AFTER discount_percent");
        echo "<p class='success'>✓ discount_amount hinzugefügt</p>";
        $fixes[] = 'offer_items.discount_amount';
    } catch (PDOException $e) {
        if (strpos($e->getMessage(), 'Duplicate') !== false || strpos($e->getMessage(), 'already exists') !== false) {
            echo "<p class='warning'>⚠ Spalte existiert bereits</p>";
        } else {
            throw $e;
        }
    }
    
    // 2. discount_amount in order_items
    echo "<h2>2. order_items - discount_amount</h2>";
    try {
        $pdo->exec("ALTER TABLE order_items ADD COLUMN discount_amount DECIMAL(12,2) DEFAULT 0 AFTER discount_percent");
        echo "<p class='success'>✓ discount_amount hinzugefügt</p>";
        $fixes[] = 'order_items.discount_amount';
    } catch (PDOException $e) {
        if (strpos($e->getMessage(), 'Duplicate') !== false || strpos($e->getMessage(), 'already exists') !== false) {
            echo "<p class='warning'>⚠ Spalte existiert bereits</p>";
        } else {
            throw $e;
        }
    }
    
    // 3. discount_amount in invoice_items
    echo "<h2>3. invoice_items - discount_amount</h2>";
    try {
        $pdo->exec("ALTER TABLE invoice_items ADD COLUMN discount_amount DECIMAL(12,2) DEFAULT 0 AFTER discount_percent");
        echo "<p class='success'>✓ discount_amount hinzugefügt</p>";
        $fixes[] = 'invoice_items.discount_amount';
    } catch (PDOException $e) {
        if (strpos($e->getMessage(), 'Duplicate') !== false || strpos($e->getMessage(), 'already exists') !== false) {
            echo "<p class='warning'>⚠ Spalte existiert bereits</p>";
        } else {
            throw $e;
        }
    }
    
    // 4. invoices.paid_amount
    echo "<h2>4. invoices - paid_amount</h2>";
    try {
        $pdo->exec("ALTER TABLE invoices ADD COLUMN paid_amount DECIMAL(12,2) DEFAULT 0 AFTER total_amount");
        echo "<p class='success'>✓ paid_amount hinzugefügt</p>";
        $fixes[] = 'invoices.paid_amount';
    } catch (PDOException $e) {
        if (strpos($e->getMessage(), 'Duplicate') !== false || strpos($e->getMessage(), 'already exists') !== false) {
            echo "<p class='warning'>⚠ Spalte existiert bereits</p>";
        } else {
            throw $e;
        }
    }
    
    // 5. invoices.reminder_level
    echo "<h2>5. invoices - reminder_level</h2>";
    try {
        $pdo->exec("ALTER TABLE invoices ADD COLUMN reminder_level INT DEFAULT 0 AFTER paid_amount");
        echo "<p class='success'>✓ reminder_level hinzugefügt</p>";
        $fixes[] = 'invoices.reminder_level';
    } catch (PDOException $e) {
        if (strpos($e->getMessage(), 'Duplicate') !== false || strpos($e->getMessage(), 'already exists') !== false) {
            echo "<p class='warning'>⚠ Spalte existiert bereits</p>";
        } else {
            throw $e;
        }
    }
    
    // 6. invoices.last_reminder_date
    echo "<h2>6. invoices - last_reminder_date</h2>";
    try {
        $pdo->exec("ALTER TABLE invoices ADD COLUMN last_reminder_date DATE AFTER reminder_level");
        echo "<p class='success'>✓ last_reminder_date hinzugefügt</p>";
        $fixes[] = 'invoices.last_reminder_date';
    } catch (PDOException $e) {
        if (strpos($e->getMessage(), 'Duplicate') !== false || strpos($e->getMessage(), 'already exists') !== false) {
            echo "<p class='warning'>⚠ Spalte existiert bereits</p>";
        } else {
            throw $e;
        }
    }
    
    // 7. invoices.invoice_type
    echo "<h2>7. invoices - invoice_type</h2>";
    try {
        $pdo->exec("ALTER TABLE invoices ADD COLUMN invoice_type ENUM('standard', 'partial', 'final') DEFAULT 'standard' AFTER user_id");
        echo "<p class='success'>✓ invoice_type hinzugefügt</p>";
        $fixes[] = 'invoices.invoice_type';
    } catch (PDOException $e) {
        if (strpos($e->getMessage(), 'Duplicate') !== false || strpos($e->getMessage(), 'already exists') !== false) {
            echo "<p class='warning'>⚠ Spalte existiert bereits</p>";
        } else {
            throw $e;
        }
    }
    
    // 8. invoices.reference_invoice_id
    echo "<h2>8. invoices - reference_invoice_id</h2>";
    try {
        $pdo->exec("ALTER TABLE invoices ADD COLUMN reference_invoice_id INT AFTER invoice_type");
        echo "<p class='success'>✓ reference_invoice_id hinzugefügt</p>";
        $fixes[] = 'invoices.reference_invoice_id';
    } catch (PDOException $e) {
        if (strpos($e->getMessage(), 'Duplicate') !== false || strpos($e->getMessage(), 'already exists') !== false) {
            echo "<p class='warning'>⚠ Spalte existiert bereits</p>";
        } else {
            throw $e;
        }
    }
    
    // 9. expenses.ocr_data
    echo "<h2>9. expenses - ocr_data</h2>";
    try {
        $pdo->exec("ALTER TABLE expenses ADD COLUMN ocr_data TEXT AFTER receipt_path");
        echo "<p class='success'>✓ ocr_data hinzugefügt</p>";
        $fixes[] = 'expenses.ocr_data';
    } catch (PDOException $e) {
        if (strpos($e->getMessage(), 'Duplicate') !== false || strpos($e->getMessage(), 'already exists') !== false) {
            echo "<p class='warning'>⚠ Spalte existiert bereits</p>";
        } else {
            throw $e;
        }
    }
    
    // 10. expenses.ocr_confidence
    echo "<h2>10. expenses - ocr_confidence</h2>";
    try {
        $pdo->exec("ALTER TABLE expenses ADD COLUMN ocr_confidence DECIMAL(5,2) DEFAULT 0 AFTER ocr_data");
        echo "<p class='success'>✓ ocr_confidence hinzugefügt</p>";
        $fixes[] = 'expenses.ocr_confidence';
    } catch (PDOException $e) {
        if (strpos($e->getMessage(), 'Duplicate') !== false || strpos($e->getMessage(), 'already exists') !== false) {
            echo "<p class='warning'>⚠ Spalte existiert bereits</p>";
        } else {
            throw $e;
        }
    }
    
    // 11. tax_rates.is_active
    echo "<h2>11. tax_rates - is_active</h2>";
    try {
        $pdo->exec("ALTER TABLE tax_rates ADD COLUMN is_active TINYINT(1) DEFAULT 1");
        echo "<p class='success'>✓ is_active hinzugefügt</p>";
        $fixes[] = 'tax_rates.is_active';
    } catch (PDOException $e) {
        if (strpos($e->getMessage(), 'Duplicate') !== false || strpos($e->getMessage(), 'already exists') !== false) {
            echo "<p class='warning'>⚠ Spalte existiert bereits</p>";
        } else {
            throw $e;
        }
    }
    
    echo "<hr><h2 style='color: #28a745;'>✓ Datenbank-Fix abgeschlossen!</h2>";
    echo "<p><strong>Durchgeführte Änderungen:</strong> " . count($fixes) . "</p>";
    echo "<p><a href='index.php' class='btn'>→ Zum Dashboard</a></p>";
    
} catch (Exception $e) {
    echo "<p class='error'>✗ Fehler: " . htmlspecialchars($e->getMessage()) . "</p>";
    echo "<pre>" . $e->getTraceAsString() . "</pre>";
}

echo "</body></html>";
