<?php
/**
 * Logout
 * CRM & ERP System
 */

require_once __DIR__ . '/modules/auth.php';

Auth::logout();
header('Location: login.php');
exit;
?>