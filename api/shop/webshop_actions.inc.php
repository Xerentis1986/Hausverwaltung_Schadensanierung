<?php

/**

 * Webshop-API-Aktionen (Katalog, Registrierung, Login)

 * Wird von api/shop/v1.php eingebunden.

 */



declare(strict_types=1);



require_once __DIR__ . '/../../modules/shop/shop_catalog.class.php';

require_once __DIR__ . '/../../modules/shop/shop_account.class.php';

require_once __DIR__ . '/../../modules/shop/shop_pricing.class.php';

require_once __DIR__ . '/../../modules/shop/shop_order.class.php';

require_once __DIR__ . '/../../modules/shop/shop_mollie.class.php';



function poolshop_resolve_session(array $input): ?array

{

    $token = trim((string) ($input['session_token'] ?? ''));

    if ($token === '' && !empty($_SERVER['HTTP_X_SHOP_SESSION'])) {

        $token = trim((string) $_SERVER['HTTP_X_SHOP_SESSION']);

    }

    return ShopAccount::resolveByToken($token);

}



/** @return array<string,mixed> */

function poolshop_public_account(?array $session): ?array

{

    if (!$session) {

        return null;

    }

    return [

        'email' => $session['email'],

        'account_type' => $session['account_type'],

        'customer_type' => $session['customer_type'] ?? 'private',

        'first_name' => $session['first_name'] ?? '',

        'last_name' => $session['last_name'] ?? '',

        'company_name' => $session['company_name'] ?? '',

        'phone' => $session['phone'] ?? '',

        'street' => $session['street'] ?? '',

        'zip_code' => $session['zip_code'] ?? '',

        'city' => $session['city'] ?? '',

        'country' => $session['country'] ?? '',

    ];

}



$webshopActions = [

    'shop_catalog',

    'shop_product',

    'shop_categories',

    'shop_register',

    'shop_login',

    'shop_logout',

    'shop_account',

    'shop_orders',

    'shop_order',

    'shop_update_profile',

    'shop_checkout',

    'shop_cart',

    'shop_config',

    'shop_payment_status',

];



if (!in_array($action, $webshopActions, true)) {

    return;

}



if ($action === 'shop_config') {

    poolshop_json_out([

        'ok' => true,

        'mollie' => ShopMollie::getPublicConfig(),

        'configurator_enabled' => ShopMollie::isConfiguratorEnabled(),

        'configurator_url' => ShopMollie::configuratorPublicUrl(),

    ]);

}



if ($action === 'shop_translate') {

    require_once __DIR__ . '/../../modules/pool_shop/pool_translate.class.php';

    $target = trim((string) ($input['target'] ?? ''));

    $texts = $input['texts'] ?? [];

    if (!is_array($texts)) {

        $texts = [];

    }

    $source = PoolTranslate::sourceLocale();

    if ($target === '' || $target === $source) {

        poolshop_json_out(['ok' => true, 'map' => (object) []]);

    }

    $map = [];

    $count = 0;

    foreach ($texts as $text) {

        $text = (string) $text;

        $len = function_exists('mb_strlen') ? mb_strlen($text) : strlen($text);

        if ($text === '' || $len > 5000) {

            continue;

        }

        if (array_key_exists($text, $map)) {

            continue;

        }

        if (++$count > 400) {

            break;

        }

        $translated = PoolTranslate::translate($text, $target, 'auto');

        $map[$text] = ($translated !== null && $translated !== '') ? $translated : $text;

    }

    poolshop_json_out(['ok' => true, 'map' => $map === [] ? (object) [] : $map]);

}



if ($action === 'shop_payment_status') {

    $orderId = (int) ($input['order_id'] ?? 0);

    if ($orderId <= 0) {

        poolshop_json_out(['ok' => false, 'message' => 'order_id fehlt'], 400);

    }

    poolshop_json_out([

        'ok' => true,

        'payment' => ShopMollie::getPublicPaymentStatus($orderId),

    ]);

}



if ($action === 'shop_categories') {

    if (!ShopCatalog::isAvailable()) {

        poolshop_json_out(['ok' => false, 'error' => 'Webshop-Katalog nicht verfügbar.'], 503);

    }

    poolshop_json_out([

        'ok' => true,

        'categories' => ShopCatalog::getCategoryTree(),

    ]);

}



if ($action === 'shop_catalog') {

    if (!ShopCatalog::isAvailable()) {

        poolshop_json_out(['ok' => false, 'error' => 'Webshop-Katalog nicht verfügbar.'], 503);

    }

    $session = poolshop_resolve_session($input);

    $result = ShopCatalog::listProducts($session, [

        'page' => (int) ($input['page'] ?? 1),

        'limit' => (int) ($input['limit'] ?? 24),

        'category_id' => (int) ($input['category_id'] ?? 0),

        'search' => (string) ($input['search'] ?? ''),

    ]);

    poolshop_json_out([

        'ok' => true,

        'products' => $result['items'],

        'total' => $result['total'],

        'page' => $result['page'],

        'limit' => $result['limit'],

        'logged_in' => $session !== null,

        'account' => poolshop_public_account($session),

    ]);

}



if ($action === 'shop_product') {

    if (!ShopCatalog::isAvailable()) {

        poolshop_json_out(['ok' => false, 'error' => 'Webshop-Katalog nicht verfügbar.'], 503);

    }

    $articleId = (int) ($input['article_id'] ?? 0);

    if ($articleId <= 0) {

        poolshop_json_out(['ok' => false, 'message' => 'article_id fehlt'], 400);

    }

    $session = poolshop_resolve_session($input);

    $product = ShopCatalog::getProduct($articleId, $session);

    if (!$product) {

        poolshop_json_out(['ok' => false, 'message' => 'Artikel nicht gefunden'], 404);

    }

    poolshop_json_out(['ok' => true, 'product' => $product, 'logged_in' => $session !== null]);

}



if ($action === 'shop_register') {

    $result = ShopAccount::register([

        'email' => $input['email'] ?? '',

        'password' => $input['password'] ?? '',

        'account_type' => $input['account_type'] ?? 'b2c',

        'salutation' => $input['salutation'] ?? '',

        'first_name' => $input['first_name'] ?? '',

        'last_name' => $input['last_name'] ?? '',

        'company_name' => $input['company_name'] ?? '',

        'phone' => $input['phone'] ?? '',

        'street' => $input['street'] ?? '',

        'zip_code' => $input['zip_code'] ?? '',

        'city' => $input['city'] ?? '',

        'country' => $input['country'] ?? 'Österreich',

    ]);

    if (empty($result['success'])) {

        poolshop_json_out(['ok' => false, 'message' => $result['message'] ?? 'Registrierung fehlgeschlagen'], 400);

    }

    $out = ['ok' => true, 'message' => $result['message'] ?? 'OK'];

    if (!empty($result['pending'])) {

        $out['pending'] = true;

    }

    if (!empty($result['token'])) {

        $out['token'] = $result['token'];

        $out['expires_at'] = $result['expires_at'] ?? null;

        $out['account'] = $result['account'] ?? null;

    }

    poolshop_json_out($out);

}



if ($action === 'shop_login') {

    $email = trim((string) ($input['email'] ?? ''));

    $password = (string) ($input['password'] ?? '');

    $result = ShopAccount::login($email, $password);

    if (empty($result['success'])) {

        poolshop_json_out(['ok' => false, 'message' => $result['message'] ?? 'Login fehlgeschlagen'], 401);

    }

    poolshop_json_out([

        'ok' => true,

        'token' => $result['token'],

        'expires_at' => $result['expires_at'] ?? null,

        'account' => $result['account'] ?? null,

    ]);

}



if ($action === 'shop_logout') {

    $session = poolshop_resolve_session($input);

    if ($session && !empty($session['session_token'])) {

        ShopAccount::logout((string) $session['session_token']);

    }

    poolshop_json_out(['ok' => true]);

}



if ($action === 'shop_account') {

    $session = poolshop_resolve_session($input);

    if (!$session) {

        poolshop_json_out(['ok' => false, 'message' => 'Nicht angemeldet'], 401);

    }

    poolshop_json_out([

        'ok' => true,

        'account' => poolshop_public_account($session),

    ]);

}



if ($action === 'shop_orders') {

    $session = poolshop_resolve_session($input);

    if (!$session) {

        poolshop_json_out(['ok' => false, 'message' => 'Nicht angemeldet'], 401);

    }

    $customerId = (int) ($session['customer_id'] ?? 0);

    poolshop_json_out([

        'ok' => true,

        'orders' => ShopAccount::getWebshopOrders($customerId),

    ]);

}



if ($action === 'shop_order') {

    $session = poolshop_resolve_session($input);

    if (!$session) {

        poolshop_json_out(['ok' => false, 'message' => 'Nicht angemeldet'], 401);

    }

    $customerId = (int) ($session['customer_id'] ?? 0);

    $orderId = (int) ($input['order_id'] ?? 0);

    if ($orderId <= 0) {

        poolshop_json_out(['ok' => false, 'message' => 'Ungültige Bestellung.'], 400);

    }

    $order = ShopAccount::getWebshopOrderDetail($customerId, $orderId);

    if (!$order) {

        poolshop_json_out(['ok' => false, 'message' => 'Bestellung nicht gefunden.'], 404);

    }

    poolshop_json_out([

        'ok' => true,

        'order' => $order,

    ]);

}



if ($action === 'shop_update_profile') {

    $session = poolshop_resolve_session($input);

    if (!$session) {

        poolshop_json_out(['ok' => false, 'message' => 'Nicht angemeldet'], 401);

    }

    $result = ShopAccount::updateProfile($session, [

        'first_name' => $input['first_name'] ?? '',

        'last_name' => $input['last_name'] ?? '',

        'company_name' => $input['company_name'] ?? '',

        'phone' => $input['phone'] ?? '',

        'street' => $input['street'] ?? '',

        'zip_code' => $input['zip_code'] ?? '',

        'city' => $input['city'] ?? '',

        'country' => $input['country'] ?? 'Österreich',

    ]);

    if (empty($result['success'])) {

        poolshop_json_out(['ok' => false, 'message' => $result['message'] ?? 'Speichern fehlgeschlagen'], 400);

    }

    $fresh = poolshop_resolve_session($input);

    poolshop_json_out([

        'ok' => true,

        'message' => $result['message'] ?? 'OK',

        'account' => poolshop_public_account($fresh),

    ]);

}



if ($action === 'shop_checkout') {

    $session = poolshop_resolve_session($input);

    $guest = $input['guest'] ?? null;



    if (!$session && (empty($guest) || !is_array($guest))) {

        poolshop_json_out(['ok' => false, 'message' => 'Bitte melden Sie sich an oder geben Sie Ihre Kontaktdaten ein.'], 401);

    }



    $items = $input['items'] ?? [];

    if (!is_array($items) || $items === []) {

        poolshop_json_out(['ok' => false, 'message' => 'Warenkorb ist leer.'], 400);

    }



    $result = ShopOrder::checkout($session, $items, [

        'note' => (string) ($input['note'] ?? ''),

        'pay_online' => !empty($input['pay_online']),

        'guest' => is_array($guest) ? $guest : null,

        'delivery' => is_array($input['delivery'] ?? null) ? $input['delivery'] : null,

        'billing' => is_array($input['billing'] ?? null) ? $input['billing'] : null,

        'billing_same' => !empty($input['billing_same']),

    ]);



    if (empty($result['success'])) {

        $code = !empty($result['order_id']) ? 500 : 400;

        poolshop_json_out(['ok' => false, 'message' => $result['message'] ?? 'Bestellung fehlgeschlagen.', 'order_id' => $result['order_id'] ?? null], $code);

    }



    poolshop_json_out([

        'ok' => true,

        'message' => $result['message'],

        'order_id' => $result['order_id'],

        'order_number' => $result['order_number'],

        'total_amount' => $result['total_amount'],

        'email_sent' => !empty($result['email_sent']),

        'pdf_attached' => !empty($result['pdf_attached']),

        'pdf_error' => $result['pdf_error'] ?? null,

        'checkout_url' => $result['checkout_url'] ?? null,

        'payment_amount' => $result['payment_amount'] ?? null,

    ]);

}



if ($action === 'shop_cart') {

    if (!ShopCatalog::isAvailable()) {

        poolshop_json_out(['ok' => false, 'error' => 'Webshop-Katalog nicht verfügbar.'], 503);

    }

    $session = poolshop_resolve_session($input);

    $rawItems = $input['items'] ?? [];

    if (!is_array($rawItems)) {

        poolshop_json_out(['ok' => false, 'message' => 'items fehlt'], 400);

    }

    $items = [];

    foreach ($rawItems as $row) {

        if (!is_array($row)) {

            continue;

        }

        $articleId = (int) ($row['article_id'] ?? 0);

        $qty = (float) str_replace(',', '.', (string) ($row['quantity'] ?? 0));

        if ($articleId <= 0 || $qty <= 0) {

            continue;

        }

        $product = ShopCatalog::getProduct($articleId, $session);

        if (!$product) {

            continue;

        }

        $taxRate = (float) ($product['tax_rate'] ?? 20);

        $baseNet = (float) ($product['base_price'] ?? $product['unit_price']);

        $baseGross = round($baseNet * (1 + ($taxRate / 100)), 2);

        $items[] = [

            'article_id' => $articleId,

            'quantity' => $qty,

            'name' => $product['name'],

            'article_number' => $product['article_number'],

            'unit' => $product['unit'] ?? 'Stk',

            'tax_rate' => $taxRate,

            'photo_url' => $product['photo_url'] ?? null,

            'base_price' => $baseNet,

            'base_price_gross' => $baseGross,

            'unit_price' => (float) $product['unit_price'],

            'unit_price_gross' => (float) $product['unit_price_gross'],

            'discount_percent' => $product['discount_percent'],

            'price_source' => $product['price_source'] ?? 'list',

        ];

    }

    poolshop_json_out([

        'ok' => true,

        'items' => $items,

        'logged_in' => $session !== null,

        'account' => poolshop_public_account($session),

    ]);

}

