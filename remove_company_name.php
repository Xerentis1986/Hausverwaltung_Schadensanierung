<?php
require_once __DIR__ . '/db/database.php';
$db = Database::getInstance();
$db->query("UPDATE company_settings SET setting_value = '' WHERE setting_key = 'company_name' AND setting_value = 'ZM Gebäudetechnik GmbH'");
echo "Company name updated in database.\n";
