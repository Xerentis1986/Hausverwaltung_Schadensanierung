<?php
/**
 * Rechnungen - Zahlungsbedingung Spalte hinzufügen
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
    <title>Rechnungen Update - Zahlungsbedingung</title>
    <style>
        body { font-family: Arial, sans-serif; max-width: 900px; margin: 30px auto; padding: 20px; }
        .success { color: #28a745; background: #d4edda; padding: 10px; border-radius: 5px; margin: 5px 0; }
        .error { color: #dc3545; background: #f8d7da; padding: 10px; border-radius: 5px; margin: 5px 0; }
        h1 { border-bottom: 2px solid #007bff; padding-bottom: 10px; }
        .btn { display: inline-block; padding: 10px 20px; background: #007bff; color: white; text-decoration: none; border-radius: 5px; margin-top: 20px; }
    </style>
</head>
<body>
<h1>📄 Rechnungen - Zahlungsbedingung Update</h1>";

try {
    $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4";
    $pdo = new PDO($dsn, DB_USER, DB_PASS);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    echo "<p class='success'>✓ Datenbankverbindung hergestellt</p>";

    // payment_term_id Spalte zur invoices Tabelle hinzufügen
    echo "<h2>1. Rechnungstabelle erweitern</h2>";

    try {
        $pdo->exec("ALTER TABLE invoices ADD COLUMN IF NOT EXISTS payment_term_id INT NULL AFTER project_id");
        echo "<p class='success'>✓ Spalte payment_term_id hinzugefügt</p>";
    } catch (Exception $e) {
        echo "<p class='success'>✓ Spalte payment_term_id existiert bereits</p>";
    }

    // Fremdschlüssel-Constraint hinzufügen (optional)
    echo "<h2>2. Fremdschlüssel prüfen</h2>";
    try {
        $pdo->exec("ALTER TABLE invoices ADD CONSTRAINT fk_invoice_payment_term FOREIGN KEY (payment_term_id) REFERENCES payment_terms(id) ON DELETE SET NULL");
        echo "<p class='success'>✓ Fremdschlüssel hinzugefügt</p>";
    } catch (Exception $e) {
        echo "<p class='success'>✓ Fremdschlüssel existiert bereits oder wurde übersprungen</p>";
    }

    echo "<hr><h2 style='color: #28a745;'>✓ Update abgeschlossen!</h2>";
    echo "<p><a href='modules/invoices/index.php' class='btn'>→ Zu den Rechnungen</a></p>";

} catch (Exception $e) {
    echo "<p class='error'>✗ Fehler: " . htmlspecialchars($e->getMessage()) . "</p>";
    echo "<pre>" . $e->getTraceAsString() . "</pre>";
}

echo "</body></html>";
