<?php
/**
 * Datenbank-Konfiguration (Vorlage)
 * Kopieren nach db_config.php oder über install/ einrichten.
 */

if (!defined('DB_HOST')) define('DB_HOST', 'localhost');
if (!defined('DB_NAME')) define('DB_NAME', 'fenestria_crm');
if (!defined('DB_USER')) define('DB_USER', 'crm_user');
if (!defined('DB_PASS')) define('DB_PASS', 'IHR_PASSWORT');
if (!defined('DB_CHARSET')) define('DB_CHARSET', 'utf8mb4');

if (!defined('DB_NAME_LIVE')) define('DB_NAME_LIVE', DB_NAME);
if (!defined('DB_NAME_DEMO')) define('DB_NAME_DEMO', DB_NAME . '_demo');

if (!defined('DB_HOST_DEMO')) define('DB_HOST_DEMO', DB_HOST);
if (!defined('DB_USER_DEMO')) define('DB_USER_DEMO', DB_USER);
if (!defined('DB_PASS_DEMO')) define('DB_PASS_DEMO', DB_PASS);
