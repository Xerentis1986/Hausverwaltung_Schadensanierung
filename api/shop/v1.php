<?php
/**
 * Öffentliche Shop-API für Pool-Konfigurator → Kunden + Angebot im CRM
 *
 * POST JSON: { "action": "preview"|"submit_quote", ... }
 * Header: X-Shop-Api-Key: <SHOP_API_KEY>  oder  Authorization: Bearer <key>
 */

declare(strict_types=1);

ini_set('display_errors', '0');
ini_set('log_errors', '1');

header('Content-Type: application/json; charset=utf-8');
if (ob_get_level() === 0) {
    ob_start();
}

$shopConfig = __DIR__ . '/../../config/shop_api.php';
if (!is_readable($shopConfig)) {
    http_response_code(500);
    echo json_encode([
        'ok' => false,
        'error' => 'API nicht konfiguriert. Bitte config/shop_api.php anlegen (siehe config/shop_api.example.php).',
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

require_once $shopConfig;
// Ohne diese Konstante würde bei aktiver Session (z. B. session.auto_start oder Cookie vom CRM)
// data_mode=demo die Shop-Anfragen in die Demo-DB schreiben — im CRM (Live) wäre nichts sichtbar.
if (!defined('CRM_FORCED_DATABASE_MODE')) {
    define('CRM_FORCED_DATABASE_MODE', 'live');
}

require_once __DIR__ . '/../../includes/license_check.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../../modules/customers/customer.class.php';
require_once __DIR__ . '/../../modules/offers/offer.class.php';
require_once __DIR__ . '/../../modules/settings/settings.class.php';
require_once __DIR__ . '/../../modules/pool_shop/pool_shop.class.php';
require_once __DIR__ . '/../../modules/website/website.class.php';
require_once __DIR__ . '/../../modules/website/website_analytics.class.php';
require_once __DIR__ . '/../../modules/website/website_api_cache.class.php';
require_once __DIR__ . '/../../modules/settings/mail_settings.class.php';
require_once __DIR__ . '/../../modules/pool_shop/pool_shop_quote_mailer.php';
require_once __DIR__ . '/../../modules/pool_shop/mollie.class.php';

function poolshop_json_out(array $data, int $code = 200): void
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    http_response_code($code);
    $flags = JSON_UNESCAPED_UNICODE;
    if (defined('JSON_INVALID_UTF8_SUBSTITUTE')) {
        $flags |= JSON_INVALID_UTF8_SUBSTITUTE;
    }
    $json = json_encode($data, $flags);
    if ($json === false) {
        $json = json_encode(['ok' => false, 'error' => 'JSON-Kodierung fehlgeschlagen.'], JSON_UNESCAPED_UNICODE);
    }
    echo $json;
    exit;
}

function poolshop_fatal_json_handler(): void
{
    $err = error_get_last();
    if (!$err || !in_array($err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        return;
    }
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
        http_response_code(500);
    }
    echo json_encode([
        'ok' => false,
        'error' => 'Serverfehler: ' . ($err['message'] ?? 'Unbekannt'),
    ], JSON_UNESCAPED_UNICODE);
}

register_shutdown_function('poolshop_fatal_json_handler');

/** @return list<string> */
function poolshop_cors_allowed_origins(): array
{
    $originCfg = defined('SHOP_CORS_ORIGIN') ? trim((string) SHOP_CORS_ORIGIN) : '';
    if ($originCfg === '*' || $originCfg === '') {
        return ['*'];
    }

    $origins = [];
    foreach (array_map('trim', explode(',', $originCfg)) as $origin) {
        if ($origin !== '') {
            $origins[] = $origin;
        }
    }

    if (defined('SHOP_BASE_URL') && trim((string) SHOP_BASE_URL) !== '') {
        $base = rtrim(trim((string) SHOP_BASE_URL), '/');
        if ($base !== '') {
            $origins[] = $base;
        }
    }

    $expanded = [];
    foreach ($origins as $origin) {
        $expanded[] = $origin;
        if (preg_match('#^https://(.+)$#i', $origin, $m)) {
            $expanded[] = 'http://' . $m[1];
        } elseif (preg_match('#^http://(.+)$#i', $origin, $m)) {
            $expanded[] = 'https://' . $m[1];
        }
    }

    return array_values(array_unique($expanded));
}

function poolshop_cors(): void
{
    $allowed = poolshop_cors_allowed_origins();
    if (in_array('*', $allowed, true)) {
        header('Access-Control-Allow-Origin: *');
    } else {
        $req = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
        if ($req !== '' && in_array($req, $allowed, true)) {
            header('Access-Control-Allow-Origin: ' . $req);
            header('Vary: Origin');
        }
    }
    header('Access-Control-Allow-Methods: POST, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, X-Shop-Api-Key, X-Shop-Session, Authorization');
}

function poolshop_require_key(): void
{
    $key = isset($_SERVER['HTTP_X_SHOP_API_KEY']) ? (string)$_SERVER['HTTP_X_SHOP_API_KEY'] : '';
    if ($key === '' && !empty($_SERVER['HTTP_AUTHORIZATION']) && preg_match('/Bearer\s+(\S+)/i', (string)$_SERVER['HTTP_AUTHORIZATION'], $m)) {
        $key = $m[1];
    }
    if (!defined('SHOP_API_KEY') || SHOP_API_KEY === '' || SHOP_API_KEY === 'HIER_LANGEN_ZUFALLSSCHLUESSEL_EINTRAGEN') {
        poolshop_json_out(['ok' => false, 'error' => 'SHOP_API_KEY in config/shop_api.php ist nicht gesetzt bzw. noch Platzhalter.'], 500);
    }
    if (!hash_equals((string)SHOP_API_KEY, $key)) {
        poolshop_json_out(['ok' => false, 'error' => 'Ungültiger API-Schlüssel.'], 401);
    }
}

function poolshop_upsert_customer(array $c): array
{
    $email = trim((string)($c['email'] ?? ''));
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'message' => 'Bitte eine gültige E-Mail-Adresse angeben.'];
    }

    $data = [
        'salutation' => trim((string)($c['salutation'] ?? '')) ?: null,
        'first_name' => trim((string)($c['first_name'] ?? '')),
        'last_name' => trim((string)($c['last_name'] ?? '')),
        'email' => $email,
        'phone' => trim((string)($c['phone'] ?? '')) ?: null,
        'street' => trim((string)($c['street'] ?? '')) ?: null,
        'zip_code' => trim((string)($c['zip_code'] ?? '')) ?: null,
        'city' => trim((string)($c['city'] ?? '')) ?: null,
        'country' => trim((string)($c['country'] ?? 'Österreich')) ?: 'Österreich',
        'status' => 'prospect',
        'customer_type' => 'private',
    ];

    if ($data['first_name'] === '' || $data['last_name'] === '') {
        return ['ok' => false, 'message' => 'Vor- und Nachname sind erforderlich.'];
    }

    $row = db()->fetchOne('SELECT id FROM customers WHERE LOWER(email) = LOWER(?)', [$email]);
    if ($row) {
        unset($data['status']);
        Customer::update((int)$row['id'], $data);
        return ['ok' => true, 'customer_id' => (int)$row['id']];
    }

    $res = Customer::create($data);
    if (empty($res['success']) || !isset($res['customer_id']) || (int)$res['customer_id'] <= 0) {
        return ['ok' => false, 'message' => 'Kunde konnte nicht angelegt werden.'];
    }
    return ['ok' => true, 'customer_id' => (int)$res['customer_id']];
}

poolshop_cors();

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    poolshop_json_out(['ok' => false, 'error' => 'Nur POST erlaubt.'], 405);
}

poolshop_require_key();

// Frische Verbindung zum erzwungenen Modus (falls irgendwo zuvor bereits eine Singleton-Instanz entstanden wäre).
Database::resetInstance();

// Öffentliche Shop-API: nur verbinden. Schema-Updates laufen im CRM (initDatabase),
// ein fehlgeschlagenes Auto-Update darf den Storefront nicht komplett abschalten.
try {
    $db = Database::getInstance();
    $db->fetchOne('SELECT 1 AS ok');
} catch (Throwable $e) {
    error_log('Shop-API DB: ' . $e->getMessage());
    poolshop_json_out(['ok' => false, 'error' => 'Datenbankverbindung fehlgeschlagen.'], 500);
}

$raw = file_get_contents('php://input');
$input = json_decode($raw ?: '[]', true);
if (!is_array($input)) {
    poolshop_json_out(['ok' => false, 'error' => 'Ungültiges JSON.'], 400);
}

$action = (string)($input['action'] ?? '');

if ($action === 'config') {
    try {
    $locale = trim((string) ($input['locale'] ?? '')) ?: 'de';
    $variant = trim((string) ($input['homepage_variant'] ?? '')) ?: null;
    $cacheKey = 'config:' . $locale . ':' . ($variant ?? '');
    $cached = WebsiteApiCache::get($cacheKey);
    if ($cached !== null) {
        $cached['mollie'] = PoolShopMollie::getPublicConfig();
        poolshop_json_out($cached);
    }
    $config = ['hero' => PoolShop::getHeroSettings(), 'categories' => []];
    if (db()->tableExists('pool_shop_categories')) {
        $config = PoolShop::getPublicConfigArray($locale);
    }
    $payload = [
        'ok' => true,
        'config' => $config,
        'cms' => WebsiteCms::getPublicCmsBundle($locale, $variant),
        'mollie' => PoolShopMollie::getPublicConfig(),
    ];
    WebsiteApiCache::set($cacheKey, $payload);
    poolshop_json_out($payload);
    } catch (Throwable $e) {
        error_log('Poolshop config: ' . $e->getMessage());
        poolshop_json_out(['ok' => false, 'error' => 'Konfiguration: ' . $e->getMessage()], 500);
    }
}

function poolshop_public_cms(?string $locale = null): array
{
    return WebsiteCms::getPublicCmsBundle($locale);
}

if ($action === 'page') {
    if (!db()->tableExists('website_pages')) {
        poolshop_json_out(['ok' => false, 'error' => 'CMS nicht installiert.'], 503);
    }
    $slug = trim((string) ($input['slug'] ?? ''));
    if ($slug === '') {
        poolshop_json_out(['ok' => false, 'message' => 'slug fehlt'], 400);
    }
    $locale = trim((string) ($input['locale'] ?? 'de')) ?: 'de';
    $stagingKey = trim((string) ($input['staging_key'] ?? ''));
    if ($stagingKey !== '') {
        $page = WebsiteCms::getPublicPageStagingArray($slug, $stagingKey, $locale);
        if (!$page) {
            poolshop_json_out(['ok' => false, 'message' => 'Staging-Vorschau nicht verfügbar'], 403);
        }
        poolshop_json_out(['ok' => true, 'page' => $page, 'cms' => WebsiteCms::getPublicCmsBundle($locale), 'staging' => true]);
    }
    $page = WebsiteCms::getPublicPageArray($slug, $locale);
    if (!$page) {
        $page = WebsiteCms::getPublicReferenceProjectPageArray($slug, $locale);
    }
    if (!$page) {
        poolshop_json_out(['ok' => false, 'message' => 'Seite nicht gefunden'], 404);
    }
    poolshop_json_out(['ok' => true, 'page' => $page, 'cms' => WebsiteCms::getPublicCmsBundle($locale)]);
}

if ($action === 'references') {
    $locale = trim((string) ($input['locale'] ?? 'de')) ?: 'de';
    $limit = max(1, min(48, (int) ($input['limit'] ?? 24)));
    poolshop_json_out([
        'ok' => true,
        'references' => WebsiteCms::getPublicReferences($limit, $locale),
    ]);
}

if ($action === 'track') {
    $eventType = trim((string) ($input['event_type'] ?? 'page_view'));
    $pageSlug = trim((string) ($input['page_slug'] ?? '')) ?: null;
    $formSlug = trim((string) ($input['form_slug'] ?? '')) ?: null;
    $locale = trim((string) ($input['locale'] ?? '')) ?: null;
    $ip = isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : null;
    WebsiteAnalytics::track($eventType, $pageSlug, $formSlug, $locale, $ip);
    poolshop_json_out(['ok' => true]);
}

if ($action === 'page_preview') {
    if (!db()->tableExists('website_pages')) {
        poolshop_json_out(['ok' => false, 'error' => 'CMS nicht installiert.'], 503);
    }
    $slug = trim((string) ($input['slug'] ?? ''));
    $token = trim((string) ($input['preview_token'] ?? ''));
    if ($slug === '' || $token === '') {
        poolshop_json_out(['ok' => false, 'message' => 'slug und preview_token erforderlich'], 400);
    }
    $page = WebsiteCms::getPublicPagePreviewArray($slug, $token);
    if (!$page) {
        poolshop_json_out(['ok' => false, 'message' => 'Vorschau nicht verfügbar'], 404);
    }
    poolshop_json_out(['ok' => true, 'page' => $page]);
}

if ($action === 'submit_contact' || $action === 'submit_form') {
    $formSlug = trim((string) ($input['form_slug'] ?? 'kontakt'));
    $fields = is_array($input['fields'] ?? null) ? $input['fields'] : $input;
    unset($fields['action'], $fields['form_slug']);
    $ip = isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : null;
    $res = WebsiteCms::submitForm($formSlug, $fields, $ip);
    if (!$res['ok']) {
        poolshop_json_out(['ok' => false, 'message' => $res['message'] ?? 'Fehler'], 400);
    }
    poolshop_json_out(['ok' => true, 'message' => $res['message'], 'customer_id' => $res['customer_id'] ?? null]);
}

if ($action === 'resolve_redirect') {
    $path = trim((string) ($input['path'] ?? ''), '/');
    $redir = WebsiteCms::resolveRedirect($path);
    if (!$redir) {
        poolshop_json_out(['ok' => false, 'message' => 'Keine Weiterleitung'], 404);
    }
    poolshop_json_out(['ok' => true, 'to_url' => $redir['to_url'], 'status_code' => (int) $redir['status_code']]);
}

function poolshop_build_from_crm_input(array $input): array
{
    $categoryId = (int)($input['category_id'] ?? 0);
    $poolItemId = (int)($input['pool_item_id'] ?? 0);
    $packageItemId = (int)($input['package_item_id'] ?? 0);
    $extraIds = $input['extra_item_ids'] ?? [];
    if (!is_array($extraIds)) {
        $extraIds = [];
    }
    $extraIds = array_map('intval', $extraIds);
    $length = floatval($input['length_m'] ?? 0);
    $width = floatval($input['width_m'] ?? 0);
    $depth = floatval($input['depth_m'] ?? 0);
    return PoolShop::buildLinesFromSelection($categoryId, $poolItemId, $packageItemId, $extraIds, $length, $width, $depth);
}

if ($action === 'preview') {
    if (!db()->tableExists('pool_shop_categories')) {
        poolshop_json_out(['ok' => false, 'error' => 'Produktkonfigurator nicht installiert.'], 503);
    }
    $built = poolshop_build_from_crm_input($input);
    if (empty($built['ok'])) {
        poolshop_json_out(['ok' => false, 'message' => $built['message'] ?? 'Validierungsfehler'], 400);
    }
    $taxRate = Settings::getDefaultTaxRate();
    $items = $built['lines'];
    $subtotal = 0.0;
    foreach ($items as $it) {
        $subtotal += floatval($it['total_price'] ?? 0);
    }
    $net = $subtotal;
    $tax = round($net * ($taxRate / 100), 2);
    $total = round($net + $tax, 2);
    poolshop_json_out([
        'ok' => true,
        'items' => $items,
        'meta' => $built['meta'],
        'subtotal' => round($subtotal, 2),
        'tax_rate' => $taxRate,
        'tax_amount' => $tax,
        'total' => $total,
    ]);
}

if ($action === 'submit_quote') {
    try {
        if (!db()->tableExists('pool_shop_categories')) {
            poolshop_json_out(['ok' => false, 'error' => 'Produktkonfigurator nicht installiert.'], 503);
        }
        $built = poolshop_build_from_crm_input($input);
        if (empty($built['ok'])) {
            poolshop_json_out(['ok' => false, 'message' => $built['message'] ?? 'Validierungsfehler'], 400);
        }

        $cust = poolshop_upsert_customer($input['customer'] ?? []);
        if (!$cust['ok']) {
            poolshop_json_out(['ok' => false, 'message' => $cust['message'] ?? 'Kundendaten ungültig'], 400);
        }

        $customerId = (int)$cust['customer_id'];
        $taxRate = Settings::getDefaultTaxRate();
        $payDeposit = !empty($input['pay_deposit']) || (($input['payment'] ?? '') === 'mollie_deposit');

        $paymentTerms = Settings::getPaymentTermsForDropdown();
        $defaultPaymentTermId = null;
        foreach ($paymentTerms as $pt) {
            if (!empty($pt['is_default'])) {
                $defaultPaymentTermId = $pt['id'];
                break;
            }
        }

        $validUntil = Settings::calculateOfferValidUntil(date('Y-m-d'), Settings::getDefaultOfferValidityDays());

        $meta = $built['meta'] ?? [];
        $catTitle = (string)($meta['category_title'] ?? 'Konfigurator');
        $summary = sprintf(
            'Web-Konfigurator: %s — %.2f × %.2f m, Tiefe %.2f m',
            $catTitle,
            floatval($meta['length_m'] ?? 0),
            floatval($meta['width_m'] ?? 0),
            floatval($meta['depth_m'] ?? 0)
        );

        $payload = [
            'category_id' => $meta['category_id'] ?? null,
            'pool_item_id' => $meta['pool_item_id'] ?? null,
            'package_item_id' => $meta['package_item_id'] ?? null,
            'extra_item_ids' => $meta['extra_item_ids'] ?? [],
            'length_m' => $meta['length_m'] ?? null,
            'width_m' => $meta['width_m'] ?? null,
            'depth_m' => $meta['depth_m'] ?? null,
        ];
        $internal = "WEB-KONFIGURATOR (CRM-gesteuert)\n" . json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

        $offerData = [
            'customer_id' => $customerId,
            'contact_id' => null,
            'project_id' => null,
            'user_id' => null,
            'title' => $catTitle . ' – Anfrage ' . date('d.m.Y'),
            'description' => $summary,
            'status' => 'draft',
            'valid_until' => $validUntil,
            'discount_percent' => 0,
            'tax_rate' => $taxRate,
            'notes' => 'Unverbindliches Angebot – erstellt über den Pool-Konfigurator. Bitte prüfen und freigeben.',
            'internal_notes' => $internal,
            'payment_term_id' => $defaultPaymentTermId,
        ];

        $result = Offer::create($offerData, $built['lines']);
        if (empty($result['success'])) {
            poolshop_json_out(['ok' => false, 'message' => (string)($result['message'] ?? 'Angebot konnte nicht gespeichert werden.')], 500);
        }

        $offerId = (int)$result['offer_id'];
        $taskId = null;
        $taskError = null;
        if (db()->tableExists('crm_tasks')) {
            try {
                require_once __DIR__ . '/../../modules/crm_tasks/crm_task.class.php';
                $taskId = CrmTask::createFromQuote($offerId, $customerId, $summary);
            } catch (Throwable $taskEx) {
                $taskError = $taskEx->getMessage();
                error_log('Poolshop Lead-Task: ' . $taskError);
            }
            try {
                WebsiteAnalytics::track('quote_submit', null, null, null, isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : null);
            } catch (Throwable $trackEx) {
                error_log('Poolshop Analytics: ' . $trackEx->getMessage());
            }
        }
        $emailSent = false;
        $emailError = null;
        $pdfError = null;
        $pdfSize = 0;
        $mailAttempted = false;
        $sendPdfEnabled = poolshop_should_send_offer_pdf_email();
        // Bei Mollie-Checkout kein PDF erzeugen (vermeidet Session/PDF-Output in JSON-API)
        if ($payDeposit && PoolShopMollie::isActive()) {
            $sendPdfEnabled = false;
        }
        if ($sendPdfEnabled) {
            $pdfBinary = '';
            try {
                if (!defined('CRM_PDF_EXPORT_NO_SESSION')) {
                    define('CRM_PDF_EXPORT_NO_SESSION', true);
                }
                require_once __DIR__ . '/../../modules/documents/pdf_export.php';
                $pdfBinary = generateDocumentPdfBinary('offer', $offerId);
            } catch (Throwable $pdfEx) {
                $pdfError = $pdfEx->getMessage();
                error_log('Poolshop Angebots-PDF: ' . $pdfError);
            }
            $pdfSize = strlen($pdfBinary);
            $offRow = Offer::getById($offerId);
            if ($offRow && $pdfBinary !== '') {
                $offerNo = (string)($offRow['offer_number'] ?? (string)$offerId);
                $mailAttempted = true;
                try {
                    $mailRes = poolshop_send_offer_pdf_email(
                        (string)($input['customer']['email'] ?? ''),
                        is_array($input['customer'] ?? null) ? $input['customer'] : [],
                        Settings::getCompanyData(),
                        $offerNo,
                        $pdfBinary
                    );
                    $emailSent = !empty($mailRes['sent']);
                    if (!$emailSent && !empty($mailRes['message'])) {
                        $emailError = (string)$mailRes['message'];
                        error_log('Poolshop Angebots-E-Mail: ' . $emailError);
                    }
                } catch (Throwable $e) {
                    $emailError = $e->getMessage();
                    error_log('Poolshop PHPMailer: ' . $emailError);
                }
            } elseif ($offRow && $pdfBinary === '' && $pdfError === null) {
                $pdfError = 'PDF-Engine lieferte keine Daten.';
            } elseif (!$offRow) {
                $pdfError = 'Angebot nach Speichern nicht wieder lesbar.';
            }
            if ($pdfError !== null && $emailError === null && !$emailSent) {
                $emailError = 'PDF: ' . $pdfError;
            }
        }

        $mollieCheckoutUrl = null;
        $mollieAmount = null;
        $mollieError = null;
        if ($payDeposit && PoolShopMollie::isActive()) {
            $offRow = Offer::getById($offerId);
            $totalGross = (float) ($offRow['total_amount'] ?? 0);
            if ($totalGross <= 0) {
                foreach ($built['lines'] as $line) {
                    $totalGross += (float) ($line['total_price'] ?? 0);
                }
                $totalGross = round($totalGross * (1 + ($taxRate / 100)), 2);
            }
            $mollieRes = PoolShopMollie::createPaymentForOffer($offerId, $customerId, $totalGross);
            if (!empty($mollieRes['success'])) {
                $mollieCheckoutUrl = (string) ($mollieRes['checkout_url'] ?? '');
                $mollieAmount = (float) ($mollieRes['amount'] ?? 0);
            } else {
                $mollieError = (string) ($mollieRes['message'] ?? 'Mollie-Zahlung fehlgeschlagen.');
            }
        }

        poolshop_json_out([
            'ok' => true,
            'customer_id' => $customerId,
            'offer_id' => $offerId,
            'task_id' => $taskId,
            'task_error' => $taskError,
            'send_pdf_enabled' => $sendPdfEnabled,
            'email_sent' => $emailSent,
            'email_error' => $emailError,
            'pdf_error' => $pdfError,
            'pdf_size' => $pdfSize,
            'mail_attempted' => $mailAttempted,
            'mollie_checkout_url' => $mollieCheckoutUrl,
            'mollie_amount' => $mollieAmount,
            'mollie_error' => $mollieError,
            'crm_database_mode' => getDatabaseMode(),
            'message' => 'Vielen Dank. Ihre Konfiguration wurde übermittelt. Wir melden uns bei Ihnen.',
        ]);
    } catch (Throwable $e) {
        error_log('Poolshop submit_quote: ' . $e->getMessage());
        poolshop_json_out([
            'ok' => false,
            'message' => 'Anfrage konnte nicht verarbeitet werden: ' . $e->getMessage(),
        ], 500);
    }
}

if ($action === 'payment_status') {
    $offerId = (int) ($input['offer_id'] ?? 0);
    if ($offerId <= 0) {
        poolshop_json_out(['ok' => false, 'message' => 'offer_id fehlt'], 400);
    }
    poolshop_json_out([
        'ok' => true,
        'payment' => PoolShopMollie::getPublicPaymentStatus($offerId),
        'mollie' => PoolShopMollie::getPublicConfig(),
    ]);
}

if ($action === 'create_mollie_payment') {
    $offerId = (int) ($input['offer_id'] ?? 0);
    if ($offerId <= 0) {
        poolshop_json_out(['ok' => false, 'message' => 'offer_id fehlt'], 400);
    }
    if (!PoolShopMollie::isActive()) {
        poolshop_json_out(['ok' => false, 'message' => 'Online-Zahlung ist derzeit nicht verfügbar.'], 503);
    }
    $offRow = Offer::getById($offerId);
    if (!$offRow) {
        poolshop_json_out(['ok' => false, 'message' => 'Angebot nicht gefunden.'], 404);
    }
    $totalGross = (float) ($offRow['total_amount'] ?? 0);
    $mollieRes = PoolShopMollie::createPaymentForOffer($offerId, (int) ($offRow['customer_id'] ?? 0), $totalGross);
    if (empty($mollieRes['success'])) {
        poolshop_json_out(['ok' => false, 'message' => (string) ($mollieRes['message'] ?? 'Zahlung fehlgeschlagen.')], 500);
    }
    poolshop_json_out([
        'ok' => true,
        'checkout_url' => $mollieRes['checkout_url'] ?? '',
        'amount' => $mollieRes['amount'] ?? 0,
    ]);
}

require_once __DIR__ . '/webshop_actions.inc.php';

poolshop_json_out(['ok' => false, 'error' => 'Unbekannte action. Erlaubt: config, page, page_preview, preview, submit_quote, submit_contact, submit_form, resolve_redirect, track, payment_status, create_mollie_payment, shop_catalog, shop_product, shop_categories, shop_register, shop_login, shop_logout, shop_account, shop_checkout, shop_config, shop_payment_status'], 400);
