<?php
require_once __DIR__ . '/db/database.php';
$db = Database::getInstance();
$searchTerm = '%ZM Gebäudetechnik%';
$tables = ['company_settings', 'projects', 'offers', 'orders', 'invoices'];
foreach ($tables as $table) {
    echo "Searching in $table...\n";
    try {
        $cols = $db->fetchAll("SHOW COLUMNS FROM $table");
        foreach ($cols as $col) {
            $colName = $col['Field'];
            $results = $db->fetchAll("SELECT * FROM $table WHERE $colName LIKE ?", [$searchTerm]);
            if (!empty($results)) {
                echo " Found in $table.$colName!\n";
                foreach ($results as $r) {
                    echo "  - ID: " . ($r['id'] ?? 'N/A') . " Value: " . substr(json_encode($r), 0, 100) . "...\n";
                }
            }
        }
    } catch (Exception $e) {}
}
