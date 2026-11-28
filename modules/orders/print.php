<?php
/**
 * Auftrag Druckansicht (PDF-konform)
 */

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/order.class.php';
require_once __DIR__ . '/../settings/settings.class.php';
require_once __DIR__ . '/../documents/document_print_renderer.php';

initDatabase();
Auth::requireLogin();
sendPrintPageNoCacheHeaders();

$orderId = (int)($_GET['id'] ?? 0);
if ($orderId <= 0) {
    die('Keine Auftrags-ID angegeben');
}

$order = Order::getById($orderId);
if (!$order) {
    die('Auftrag nicht gefunden');
}

$items = Order::getItems($orderId);
$company = Settings::getCompanyData();

$titleSubline = '';
if (!empty($order['offer_number'])) {
    $titleSubline = 'zu Angebotsnr. ' . (string)$order['offer_number'];
} elseif (!empty($order['offer_id'])) {
    $of = db()->fetchOne('SELECT offer_number FROM offers WHERE id = ?', [(int)$order['offer_id']]);
    if (!empty($of['offer_number'])) {
        $titleSubline = 'zu Angebotsnr. ' . (string)$of['offer_number'];
    }
}

$body = documentPrintRenderBody('order', $order, $items, $company, [
    'doc_number' => (string)($order['order_number'] ?? ''),
    'doc_title' => 'AUFTRAG',
    'doc_subline' => $titleSubline,
    'doc_date_field' => 'order_date',
    'due_date_field' => 'due_date',
    'payment_term_id' => $order['payment_term_id'] ?? null,
    'description' => $order['description'] ?? '',
    'notes' => $order['notes'] ?? '',
    'zero_tax_notice' => Settings::getZeroTaxNotice(),
    'hide_prices' => !empty($_GET['hide_prices']),
]);

documentPrintRenderHtmlPage(
    'Auftrag ' . (string)($order['order_number'] ?? ''),
    $body,
    '../documents/pdf.php?type=order&id=' . $orderId
);
