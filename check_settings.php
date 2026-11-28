<?php
require_once __DIR__ . '/db/database.php';
$db = Database::getInstance();
$settings = $db->fetchAll("SELECT * FROM company_settings");
foreach ($settings as $s) {
    echo $s['setting_key'] . ": " . $s['setting_value'] . "\n";
}
