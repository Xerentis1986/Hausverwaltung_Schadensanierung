<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/db/database.php';
try {
    initDatabase();
    $db = db();
    
    // Add item_type to offer_items
    try {
        $db->query("ALTER TABLE offer_items ADD COLUMN item_type VARCHAR(50) DEFAULT 'normal' AFTER position");
        echo "Successfully added 'item_type' to offer_items.<br>";
    } catch (Exception $e) {
        echo "Note (offer_items): " . $e->getMessage() . "<br>";
    }
    
    // Add item_type to order_items? (Optional, falls Aufträge auch optionale Positionen übernehmen sollen)
    try {
        $db->query("ALTER TABLE order_items ADD COLUMN item_type VARCHAR(50) DEFAULT 'normal' AFTER position");
        echo "Successfully added 'item_type' to order_items.<br>";
    } catch (Exception $e) {
        echo "Note (order_items): " . $e->getMessage() . "<br>";
    }

    echo "<h3>Update Complete.</h3>";
    echo "<p>Please delete this file for security reasons.</p>";
} catch (Exception $e) {
    echo "Fatal Error: " . $e->getMessage();
}
