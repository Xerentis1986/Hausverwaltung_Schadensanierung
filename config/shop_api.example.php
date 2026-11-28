<?php
/**
 * Poolshop / Konfigurator – API-Konfiguration (Vorlage)
 *
 * Kopie nach config/shop_api.php anlegen und Werte setzen.
 * SMTP-Einstellungen: CRM → Verwaltung → Tab „E-Mail“.
 */

if (!defined('SHOP_API_KEY')) {
    // Projekt-Standard (muss mit webshop/config.js übereinstimmen)
    define('SHOP_API_KEY', '7f2c9ae4b8d1e03f6a5c4b2918e0d7f6a5b4c39281706e5d4c3b2a1908f7e6d');
}

/** CORS: '*' oder kommagetrennte Origins, z. B. 'http://www.codekreativ.at,http://codekreativ.at' */
if (!defined('SHOP_CORS_ORIGIN')) {
    define('SHOP_CORS_ORIGIN', 'http://www.codekreativ.at,http://codekreativ.at');
}

/** 'live' oder 'demo' – Ziel-DB für Shop-Anfragen (Standard: live) */
if (!defined('CRM_FORCED_DATABASE_MODE')) {
    define('CRM_FORCED_DATABASE_MODE', 'live');
}

/**
 * Optional: geheimes Token für Browser-Zugriff auf scripts/check_poolshop_transfer.php?token=...
 * Alternativ im Browser: ?api_key=SHOP_API_KEY (kann in Server-Logs erscheinen).
 */
if (!defined('POOLSHOP_TRANSFER_CHECK_TOKEN')) {
    define('POOLSHOP_TRANSFER_CHECK_TOKEN', '');
}

/** true = Angebot als PDF (pdf_export) automatisch an Kunden-E-Mail senden */
if (!defined('SHOP_SEND_OFFER_PDF_EMAIL')) {
    define('SHOP_SEND_OFFER_PDF_EMAIL', true);
}

/**
 * Öffentliche Basis-URL des Shops (ohne trailing slash), z. B. http://www.codekreativ.at/masterdesk/webshop
 * Wird für Mollie redirectUrl verwendet. Key muss mit webshop/config.js übereinstimmen.
 */
if (!defined('SHOP_BASE_URL')) {
    define('SHOP_BASE_URL', 'http://www.codekreativ.at/masterdesk/webshop');
}

/**
 * Öffentliche CRM-URL für Mollie-Webhooks (API-Host), z. B. http://www.codekreativ.at/masterdesk
 */
if (!defined('CRM_PUBLIC_URL')) {
    define('CRM_PUBLIC_URL', 'http://www.codekreativ.at/masterdesk');
}

/**
 * PHPMailer ohne SMTP-Account:
 * - sendmail = Pipe zu sendmail_path (World4You / viele Shared-Hoster — zuverlässiger als mail())
 * - mail     = PHP mail()
 * - smtp     = SHOP_SMTP_HOST (eigener SMTP)
 * - auto     = smtp wenn SHOP_SMTP_HOST gesetzt, sonst mail()
 */
if (!defined('SHOP_MAIL_TRANSPORT')) {
    define('SHOP_MAIL_TRANSPORT', 'mail');
}

/** SMTP nur bei SHOP_MAIL_TRANSPORT=smtp oder auto mit gesetztem Host */
if (!defined('SHOP_SMTP_HOST')) {
    define('SHOP_SMTP_HOST', '');
}
if (!defined('SHOP_SMTP_PORT')) {
    define('SHOP_SMTP_PORT', 587);
}
if (!defined('SHOP_SMTP_USER')) {
    define('SHOP_SMTP_USER', '');
}
/** SMTP-From (muss bei manchen Hostern zur Login-Domain passen). Leer = wie SHOP_SMTP_USER */
if (!defined('SHOP_SMTP_FROM_EMAIL')) {
    define('SHOP_SMTP_FROM_EMAIL', '');
}
if (!defined('SHOP_SMTP_PASS')) {
    define('SHOP_SMTP_PASS', '');
}
if (!defined('SHOP_SMTP_ENCRYPTION')) {
    define('SHOP_SMTP_ENCRYPTION', 'tls');
}
if (!defined('SHOP_SMTP_VERIFY_PEER')) {
    define('SHOP_SMTP_VERIFY_PEER', true);
}

/** true = SMTP-Dialog in PHP error_log (Poolshop-Angebotsmail), nur zur Fehlersuche */
if (!defined('SHOP_SMTP_DEBUG')) {
    define('SHOP_SMTP_DEBUG', false);
}
