<?php
/**
 * Angebot Druckansicht (PDF-konform)
 */

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/offer.class.php';
require_once __DIR__ . '/../settings/settings.class.php';
require_once __DIR__ . '/../documents/document_print_renderer.php';

initDatabase();
Auth::requireLogin();
sendPrintPageNoCacheHeaders();

$offerId = (int)($_GET['id'] ?? 0);
if ($offerId <= 0) {
    die('Keine Angebots-ID angegeben');
}

$offer = Offer::getById($offerId);
if (!$offer) {
    die('Angebot nicht gefunden');
}

$items = Offer::getItems($offerId);
$company = Settings::getCompanyData();
$titleSubline = trim((string)($offer['title'] ?? ''));

$body = documentPrintRenderBody('offer', $offer, $items, $company, [
    'doc_number' => (string)($offer['offer_number'] ?? ''),
    'doc_title' => 'ANGEBOT',
    'doc_subline' => $titleSubline,
    'doc_date_field' => 'created_at',
    'due_date_field' => 'valid_until',
    'payment_term_id' => $offer['payment_term_id'] ?? null,
    'description' => $offer['description'] ?? '',
    'notes' => $offer['notes'] ?? '',
    'zero_tax_notice' => Settings::getZeroTaxNotice(),
]);

documentPrintRenderHtmlPage(
    'Angebot ' . (string)($offer['offer_number'] ?? ''),
    $body,
    '../documents/pdf.php?type=offer&id=' . $offerId
);
