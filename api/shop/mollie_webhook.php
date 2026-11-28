<?php
/**
 * Mollie Webhook für Pool-Konfigurator-Zahlungen.
 * Wird von Mollie per POST aufgerufen (id=tr_xxx).
 */
declare(strict_types=1);

require_once __DIR__ . '/../../config/shop_api.php';
if (!defined('CRM_FORCED_DATABASE_MODE')) {
    define('CRM_FORCED_DATABASE_MODE', 'live');
}

require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../../modules/pool_shop/mollie.class.php';
require_once __DIR__ . '/../../modules/shop/shop_mollie.class.php';

Database::resetInstance();
initDatabase();

$mollieId = trim((string) ($_POST['id'] ?? ''));
if ($mollieId === '') {
    http_response_code(400);
    echo 'Missing id';
    exit;
}

try {
    PoolShopMollie::syncPaymentFromMollie($mollieId);
    ShopMollie::syncPaymentFromMollie($mollieId);
    http_response_code(200);
    echo 'OK';
} catch (Throwable $e) {
    error_log('Mollie webhook: ' . $e->getMessage());
    http_response_code(500);
    echo 'Error';
}
