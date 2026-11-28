<?php
/**
 * Rechnungen - Fehlende Spalten hinzufügen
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
    <title>Rechnungen - Spalten Update</title>
    <style>
        body { font-family: Arial, sans-serif; max-width: 900px; margin: 30px auto; padding: 20px; }
        .success { color: #28a745; background: #d4edda; padding: 10px; border-radius: 5px; margin: 5px 0; }
        .error { color: #dc3545; background: #f8d7da; padding: 10px; border-radius: 5px; margin: 5px 0; }
        h1 { border-bottom: 2px solid #007bff; padding-bottom: 10px; }
        .btn { display: inline-block; padding: 10px 20px; background: #007bff; color: white; text-decoration: none; border-radius: 5px; margin-top: 20px; }
        code { background: #f4f4f4; padding: 2px 6px; border-radius: 3px; }
    </style>
</head>
<body>
<h1>📄 Rechnungen - Spalten Update</h1>";

try {
    $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4";
    $pdo = new PDO($dsn, DB_USER, DB_PASS);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    echo "<p class='success'>✓ Datenbankverbindung hergestellt</p>";

    // Fehlende Spalten zur invoices Tabelle hinzufügen
    echo "<h2>1. Rechnungstabelle erweitern</h2>";

    $columns = [
        'service_period_from' => 'DATE NULL',
        'service_period_to' => 'DATE NULL',
        'payment_term_id' => 'INT NULL',
        'partial_invoice_number' => 'INT DEFAULT 0',
        'reference_invoice_id' => 'INT NULL',
        'invoice_type' => "VARCHAR(20) DEFAULT 'standard'",
        'paid_date' => 'DATE NULL',
        'cancelled_at' => 'DATETIME NULL',
        'cancelled_by' => 'INT NULL',
        'is_deleted' => 'TINYINT(1) DEFAULT 0',
        'deleted_at' => 'DATETIME NULL',
        'deleted_by' => 'INT NULL'
    ];

    foreach ($columns as $column => $definition) {
        try {
            // Prüfen ob Spalte existiert
            $stmt = $pdo->query("SHOW COLUMNS FROM invoices LIKE '$column'");
            if ($stmt->rowCount() == 0) {
                $pdo->exec("ALTER TABLE invoices ADD COLUMN $column $definition");
                echo "<p class='success'>✓ Spalte <code>$column</code> hinzugefügt</p>";
            } else {
                echo "<p class='success'>✓ Spalte <code>$column</code> existiert bereits</p>";
            }
        } catch (Exception $e) {
            echo "<p class='error'>✗ Fehler bei $column: " . htmlspecialchars($e->getMessage()) . "</p>";
        }
    }

    // Aktuelle Struktur anzeigen
    echo "<h2>2. Aktuelle Tabellenstruktur</h2>";
    $columns = $pdo->query("SHOW COLUMNS FROM invoices")->fetchAll(PDO::FETCH_ASSOC);
    echo "<table border='1' cellpadding='8' style='border-collapse: collapse; width: 100%;'>
            <tr style='background: #007bff; color: white;'>
                <th>Spalte</th><th>Typ</th><th>Null</th><th>Standard</th>
            </tr>";
    foreach ($columns as $col) {
        echo "<tr>
                <td><code>{$col['Field']}</code></td>
                <td>{$col['Type']}</td>
                <td>{$col['Null']}</td>
                <td>{$col['Default']}</td>
              </tr>";
    }
    echo "</table>";

    echo "<hr><h2 style='color: #28a745;'>✓ Update abgeschlossen!</h2>";
    echo "<p><a href='modules/invoices/index.php' class='btn'>→ Zu den Rechnungen</a></p>";

} catch (Exception $e) {
    echo "<p class='error'>✗ Fehler: " . htmlspecialchars($e->getMessage()) . "</p>";
    echo "<pre>" . $e->getTraceAsString() . "</pre>";
}

echo "</body></html>";
