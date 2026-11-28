<?php
/**
 * Mahnung Druckansicht (PDF-konform)
 */

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/reminder.class.php';
require_once __DIR__ . '/../settings/settings.class.php';
require_once __DIR__ . '/../documents/document_print_renderer.php';

initDatabase();
Auth::requireLogin();
sendPrintPageNoCacheHeaders();

$reminderId = (int)($_GET['id'] ?? 0);
if ($reminderId <= 0) {
    die('Keine Mahnungs-ID angegeben');
}

$reminder = Reminder::getById($reminderId);
if (!$reminder) {
    die('Mahnung nicht gefunden');
}

$company = Settings::getCompanyData();
$levelNames = [1 => 'Erste Mahnung', 2 => 'Zweite Mahnung', 3 => 'Dritte Mahnung', 4 => 'Inkasso'];
$docTitle = (string)($levelNames[(int)($reminder['reminder_level'] ?? 1)] ?? 'Mahnung');

$extraNotes = '<div class="print-notes">' . nl2br(htmlspecialchars((string)($reminder['reminder_text'] ?? ''), ENT_QUOTES, 'UTF-8')) . '</div>';
if ((float)($reminder['reminder_fee'] ?? 0) > 0 || (float)($reminder['interest_amount'] ?? 0) > 0) {
    $extraNotes .= '<div class="print-totals pdf-like-totals" style="width:90mm;margin-left:auto;margin-top:4mm;"><table>';
    if ((float)($reminder['reminder_fee'] ?? 0) > 0) {
        $extraNotes .= '<tr><td>Mahngebühr:</td><td class="print-number">' . number_format((float)$reminder['reminder_fee'], 2, ',', '.') . ' €</td></tr>';
    }
    if ((float)($reminder['interest_amount'] ?? 0) > 0) {
        $extraNotes .= '<tr><td>Verzugszinsen:</td><td class="print-number">' . number_format((float)$reminder['interest_amount'], 2, ',', '.') . ' €</td></tr>';
    }
    $extraNotes .= '<tr class="line"><td><strong>Gesamtbetrag:</strong></td><td class="print-number"><strong>' . number_format((float)($reminder['total_amount'] ?? 0), 2, ',', '.') . ' €</strong></td></tr></table></div>';
}

$body = documentPrintRenderBody('reminder', $reminder, [], $company, [
    'doc_number' => (string)($reminder['reminder_number'] ?? ''),
    'doc_title' => $docTitle,
    'doc_subline' => !empty($reminder['invoice_number']) ? ('zu Rechnung ' . (string)$reminder['invoice_number']) : '',
    'doc_date_field' => 'reminder_date',
    'due_date_field' => 'due_date',
    'hide_prices' => true,
    'extra_notes_html' => $extraNotes,
]);

documentPrintRenderHtmlPage(
    $docTitle . ' ' . (string)($reminder['reminder_number'] ?? ''),
    $body,
    '../documents/pdf.php?type=reminder&id=' . $reminderId
);
