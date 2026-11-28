<?php
/**
 * Dynamisches Favicon aus Firmenlogo (company_settings).
 */
declare(strict_types=1);

require_once __DIR__ . '/db/database.php';
require_once __DIR__ . '/modules/settings/settings.class.php';
require_once __DIR__ . '/templates/branding.php';

try {
    initDatabase();
} catch (Throwable $e) {
    http_response_code(503);
    header('Content-Type: text/plain; charset=UTF-8');
    echo 'Favicon derzeit nicht verfügbar.';
    exit;
}

crm_serve_favicon();
