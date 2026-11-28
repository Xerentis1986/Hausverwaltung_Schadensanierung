<?php
/**
 * Lizenz-Konfiguration (Vorlage)
 *
 * Kopie nach config/license_config.php anlegen.
 */

if (!defined('LICENSE_SERVER_URL')) {
    define('LICENSE_SERVER_URL', 'http://www.codekreativ.at/license_server/api/verify.php');
}

if (!defined('LICENSE_PRODUCT')) {
    define('LICENSE_PRODUCT', 'MasterDeskPro');
}

if (!defined('LICENSE_PUSH_SECRET')) {
    define('LICENSE_PUSH_SECRET', 'CHANGE_ME_MASTERDESK_SHOP_SECRET');
}

if (!defined('LICENSE_SHOP_URL')) {
    define('LICENSE_SHOP_URL', 'https://www.codekreativ.at/web/shop/');
}

/** Online-Prüfung beim Lizenzserver (Sekunden). 0 = bei jeder Anfrage. */
if (!defined('LICENSE_REMOTE_CHECK_INTERVAL')) {
    define('LICENSE_REMOTE_CHECK_INTERVAL', 60);
}

/** Kulanzzeit wenn Lizenzserver offline ist (Sekunden, Standard 72 h). */
if (!defined('LICENSE_REMOTE_GRACE_SECONDS')) {
    define('LICENSE_REMOTE_GRACE_SECONDS', 259200);
}
