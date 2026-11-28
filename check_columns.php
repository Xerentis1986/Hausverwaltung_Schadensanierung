<?php
require_once __DIR__ . '/db/database.php';
$db = Database::getInstance();
$tables = ['offer_items', 'order_items', 'invoice_items'];
foreach ($tables as $table) {
    echo "Table: $table\n";
    try {
        $cols = $db->fetchAll("SHOW COLUMNS FROM $table");
        foreach ($cols as $col) {
            echo " - " . $col['Field'] . " (" . $col['Type'] . ")\n";
        }
    } catch (Exception $e) {
        echo " Error: " . $e->getMessage() . "\n";
    }
    echo "\n";
}
