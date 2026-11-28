<?php
/**
 * Datenbank-Update Script
 * CRM & ERP System
 * 
 * HINWEIS: Dieses Skript ist optional. Das System aktualisiert die Datenbank
 * automatisch beim Aufruf jeder Seite (Auto-Update).
 * 
 * Falls dieses Skript nicht funktioniert, ruf einfach index.php auf.
 */

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/config/db_config.php';

echo "<h1>CRM & ERP - Datenbank-Update</h1>";

// Versuche verschiedene Verbindungsmethoden
$hosts = [DB_HOST, 'localhost', '127.0.0.1'];
$pdo = null;
$lastError = null;

foreach ($hosts as $host) {
    if (empty($host)) continue;
    try {
        $dsn = "mysql:host=" . $host . ";dbname=" . DB_NAME . ";charset=utf8mb4";
        $pdo = new PDO($dsn, DB_USER, DB_PASS);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        echo "<p style='color:green'>✓ Verbindung hergestellt (Host: {$host})</p>";
        break;
    } catch (PDOException $e) {
        $lastError = $e->getMessage();
        echo "<p style='color:orange'>⚠ Verbindung mit {$host} fehlgeschlagen, versuche Alternative...</p>";
    }
}

if (!$pdo) {
    echo "<h2 style='color:red'>✗ Datenbankverbindung fehlgeschlagen</h2>";
    echo "<p>Fehler: " . htmlspecialchars($lastError) . "</p>";
    echo "<hr>";
    echo "<h3>Alternative: Auto-Update verwenden</h3>";
    echo "<p>Das System aktualisiert die Datenbank <strong>automatisch</strong> beim Aufruf jeder Seite.</p>";
    echo "<p><a href='index.php' style='font-size: 1.2em; padding: 10px 20px; background: #007bff; color: white; text-decoration: none; border-radius: 5px;'>→ Zum Dashboard (Auto-Update starten)</a></p>";
    exit;
}

try {
    // 1. Papierkorb-Tabelle erstellen
    echo "<h2>1. Papierkorb-System</h2>";
    $pdo->exec("CREATE TABLE IF NOT EXISTS trash (
        id INT AUTO_INCREMENT PRIMARY KEY,
        original_table VARCHAR(50) NOT NULL,
        original_id INT NOT NULL,
        data_json LONGTEXT NOT NULL,
        related_data_json LONGTEXT,
        deleted_by INT,
        deleted_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (deleted_by) REFERENCES users(id) ON DELETE SET NULL,
        INDEX idx_table (original_table),
        INDEX idx_deleted_at (deleted_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    echo "<p style='color:green'>✓ Papierkorb-Tabelle erstellt</p>";
    
    // 2. Steuersätze aktualisieren (AT: 20% Standard)
    echo "<h2>2. Steuersätze (Österreich)</h2>";
    
    // Prüfen ob tax_rates Tabelle existiert
    $tableExists = $pdo->query("SHOW TABLES LIKE 'tax_rates'")->rowCount() > 0;
    
    if ($tableExists) {
        // Alte deutsche Steuersätze auf inaktiv setzen
        $pdo->exec("UPDATE tax_rates SET is_default = 0 WHERE name LIKE '19% MwSt.' OR name LIKE '7% MwSt.'");
        
        // Neue österreichische Steuersätze einfügen
        $pdo->exec("INSERT IGNORE INTO tax_rates (name, rate, is_default) VALUES
            ('20% MwSt.', 20.00, 1),
            ('10% MwSt.', 10.00, 0),
            ('13% MwSt.', 13.00, 0)");
        
        // 20% als Standard setzen
        $pdo->exec("UPDATE tax_rates SET is_default = 1 WHERE rate = 20.00");
        
        echo "<p style='color:green'>✓ Steuersätze aktualisiert (20% Standard)</p>";
    } else {
        echo "<p style='color:orange'>⚠ Steuersatz-Tabelle nicht gefunden - wird beim nächsten Seitenaufruf erstellt</p>";
    }
    
    // 3. Datenbank-Version aktualisieren
    echo "<h2>3. Versions-Update</h2>";
    
    $pdo->exec("CREATE TABLE IF NOT EXISTS system_settings (
        id INT AUTO_INCREMENT PRIMARY KEY,
        setting_key VARCHAR(100) NOT NULL UNIQUE,
        setting_value TEXT,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    
    $pdo->exec("INSERT INTO system_settings (setting_key, setting_value) 
        VALUES ('db_version', '1.8.0') 
        ON DUPLICATE KEY UPDATE setting_value = '1.8.0'");
    
    $pdo->exec("INSERT INTO system_settings (setting_key, setting_value) 
        VALUES ('trash_system', '1.0.0') 
        ON DUPLICATE KEY UPDATE setting_value = '1.0.0'");
    
    echo "<p style='color:green'>✓ Datenbank-Version auf 1.8.0 aktualisiert</p>";
    
    // 4. Beleg-Positionen erweitern (item_type)
    echo "<h2>4. Beleg-Positionen</h2>";
    $tables = ['offer_items', 'order_items', 'invoice_items'];
    foreach ($tables as $table) {
        // Prüfen ob Spalte existiert (via DESCRIBE)
        $cols = $pdo->query("DESCRIBE $table")->fetchAll(PDO::FETCH_COLUMN);
        
        if (!in_array('item_type', $cols)) {
            $pdo->exec("ALTER TABLE $table ADD COLUMN item_type VARCHAR(50) DEFAULT 'normal'");
            echo "<p style='color:green'>✓ Spalte item_type in $table hinzugefügt</p>";
        } else {
            echo "<p style='color:blue'>i Spalte item_type in $table existiert bereits</p>";
        }
        
        if (!in_array('discount_amount', $cols)) {
            $pdo->exec("ALTER TABLE $table ADD COLUMN discount_amount DECIMAL(12,2) DEFAULT 0");
            echo "<p style='color:green'>✓ Spalte discount_amount in $table hinzugefügt</p>";
        }
    }

    // 5. Zusammenfassung
    echo "<hr>";
    echo "<h2 style='color:green'>✓ Update abgeschlossen!</h2>";
    echo "<p><strong>Neue Funktionen:</strong></p>";
    echo "<ul>";
    echo "<li>🗑 <strong>Papierkorb-System:</strong> Alle Löschungen werden jetzt zuerst in den Papierkorb verschoben</li>";
    echo "<li>🔐 <strong>Admin-Bestätigung:</strong> Kritische Löschungen (bezahlte/stornierte Rechnungen) erfordern Admin-Passwort</li>";
    echo "<li>↩ <strong>Wiederherstellen:</strong> Gelöschte Elemente können aus dem Papierkorb wiederhergestellt werden</li>";
    echo "<li>💶 <strong>Steuersatz:</strong> Standard-Steuersatz jetzt 20% (Österreich)</li>";
    echo "</ul>";
    
    echo "<p>";
    echo "<a href='modules/trash/index.php' style='margin-right: 10px; padding: 10px 20px; background: #28a745; color: white; text-decoration: none; border-radius: 5px;'>→ Zum Papierkorb</a>";
    echo "<a href='index.php' style='padding: 10px 20px; background: #6c757d; color: white; text-decoration: none; border-radius: 5px;'>→ Zum Dashboard</a>";
    echo "</p>";
    
} catch (Exception $e) {
    echo "<p style='color:red'>✗ Fehler: " . htmlspecialchars($e->getMessage()) . "</p>";
    echo "<pre>" . $e->getTraceAsString() . "</pre>";
}
