<?php
/**
 * Papierkorb-System installieren
 */

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/config/db_config.php';

echo "<h1>Papierkorb-System installieren</h1>";

try {
    $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4";
    $pdo = new PDO($dsn, DB_USER, DB_PASS);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    // Papierkorb-Tabelle erstellen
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
    
    // System-Version aktualisieren
    $pdo->exec("INSERT INTO system_settings (setting_key, setting_value) VALUES ('trash_system', '1.0.0') ON DUPLICATE KEY UPDATE setting_value = '1.0.0'");
    
    echo "<p style='color:green'><strong>✓ Installation abgeschlossen!</strong></p>";
    
} catch (Exception $e) {
    echo "<p style='color:red'>✗ Fehler: " . $e->getMessage() . "</p>";
}

echo "<p><a href='modules/trash/index.php'>→ Zum Papierkorb</a></p>";
echo "<p><a href='index.php'>→ Zum Dashboard</a></p>";
