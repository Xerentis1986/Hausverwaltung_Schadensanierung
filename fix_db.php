<?php
require_once __DIR__ . '/db/database.php';
initDatabase();
$db = Database::getInstance();

echo "Checking schema...\n";

$tables = ['offer_items', 'order_items', 'invoice_items'];
foreach ($tables as $table) {
    if (!$db->tableExists($table)) {
        echo "Table $table does not exist.\n";
        continue;
    }
    
    if (!$db->columnExists($table, 'item_type')) {
        echo "Column item_type missing in $table. Attempting to add...\n";
        try {
            $db->getConnection()->exec("ALTER TABLE $table ADD COLUMN item_type VARCHAR(50) DEFAULT 'normal' AFTER position");
            echo "Successfully added item_type to $table.\n";
        } catch (Exception $e) {
            echo "Failed to add item_type to $table: " . $e->getMessage() . "\n";
        }
    } else {
        echo "Column item_type already exists in $table.\n";
    }
    
    if (!$db->columnExists($table, 'discount_amount')) {
        echo "Column discount_amount missing in $table. Attempting to add...\n";
        try {
            $db->getConnection()->exec("ALTER TABLE $table ADD COLUMN discount_amount DECIMAL(12,2) DEFAULT 0");
            echo "Successfully added discount_amount to $table.\n";
        } catch (Exception $e) {
            echo "Failed to add discount_amount to $table: " . $e->getMessage() . "\n";
        }
    }
}

echo "Done.\n";
