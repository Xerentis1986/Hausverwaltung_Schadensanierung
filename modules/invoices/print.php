<?php
/**
 * Rechnung Druckansicht (PDF-konform)
 */

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/invoice.class.php';
require_once __DIR__ . '/../settings/settings.class.php';
require_once __DIR__ . '/../documents/document_print_renderer.php';

initDatabase();
Auth::requireLogin();
sendPrintPageNoCacheHeaders();

$invoiceId = (int)($_GET['id'] ?? 0);
if ($invoiceId <= 0) {
    die('Keine Rechnungs-ID angegeben');
}

$invoice = Invoice::getById($invoiceId);
if (!$invoice) {
    die('Rechnung nicht gefunden');
}

$items = Invoice::getItems($invoiceId);
$company = Settings::getCompanyData();

$docTitle = 'Rechnung';
$docSubline = '';
if (($invoice['invoice_type'] ?? '') === 'partial') {
    $partialNum = (int)($invoice['partial_invoice_number'] ?? 0);
    $docTitle = $partialNum > 0 ? ($partialNum . '. Teilrechnung') : 'Teilrechnung';
} elseif (($invoice['invoice_type'] ?? '') === 'down_payment') {
    $docTitle = 'Anzahlungsrechnung';
    $orderNumberForSubline = (string)($invoice['order_number'] ?? '');
    if ($orderNumberForSubline === '' && !empty($invoice['order_id'])) {
        $or = db()->fetchOne('SELECT order_number FROM orders WHERE id = ?', [(int)$invoice['order_id']]);
        $orderNumberForSubline = (string)($or['order_number'] ?? '');
    }
    if ($orderNumberForSubline !== '') {
        $docSubline = 'zu Auftrag ' . $orderNumberForSubline;
    }
} elseif (($invoice['invoice_type'] ?? '') === 'final') {
    $docTitle = 'Schlussrechnung';
} else {
    if (!empty($invoice['order_number'])) {
        $docSubline = 'zu Auftrag ' . (string)$invoice['order_number'];
    } elseif (!empty($invoice['order_id'])) {
        $or = db()->fetchOne('SELECT order_number FROM orders WHERE id = ?', [(int)$invoice['order_id']]);
        if (!empty($or['order_number'])) {
            $docSubline = 'zu Auftrag ' . (string)$or['order_number'];
        }
    }
}

$partialInvoices = [];
$totalPaid = 0.0;
if (($invoice['invoice_type'] ?? '') === 'final' && !empty($invoice['order_id'])) {
    $partialInvoices = Invoice::getPartialInvoicesByOrder((int)$invoice['order_id'], (int)$invoice['id']);
    foreach ($partialInvoices as $pi) {
        $totalPaid += (float)($pi['total_amount'] ?? 0);
    }
}

$appendAfterItems = '';
if (($invoice['invoice_type'] ?? '') === 'final' && !empty($partialInvoices)) {
    ob_start();
    ?>
    <div class="print-notes">
        <strong>Abschlagszahlungen:</strong>
        <table class="print-items-table pdf-like-items" style="margin-top:3mm;">
            <thead>
                <tr>
                    <th>Rechnung</th>
                    <th class="print-number">Datum</th>
                    <th class="print-number">Betrag</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($partialInvoices as $pi): ?>
                <tr>
                    <td><?php echo htmlspecialchars((string)($pi['invoice_number'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
                    <td class="print-number"><?php echo !empty($pi['invoice_date']) ? date('d.m.Y', strtotime((string)$pi['invoice_date'])) : '-'; ?></td>
                    <td class="print-number"><?php echo number_format((float)($pi['total_amount'] ?? 0), 2, ',', '.') . ' €'; ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <p style="margin-top:3mm;"><strong>Bereits gezahlt:</strong> <?php echo number_format($totalPaid, 2, ',', '.') . ' €'; ?></p>
    </div>
    <?php
    $appendAfterItems = ob_get_clean();
}

$extraNotes = '';
if (($invoice['status'] ?? '') === 'paid' && (float)($invoice['skonto_amount'] ?? 0) > 0) {
    $extraNotes .= '<div class="print-notes"><strong>Buchhaltungsvermerk:</strong><br>'
        . htmlspecialchars(
            'Zahlung mit Skontoabzug. Skonto '
            . number_format((float)($invoice['skonto_percent'] ?? 0), 2, ',', '.') . '% ('
            . number_format((float)($invoice['skonto_amount'] ?? 0), 2, ',', '.') . ' €), tatsächlicher Zahlungseingang '
            . number_format((float)($invoice['skonto_paid_amount'] ?? 0), 2, ',', '.') . ' €'
            . (!empty($invoice['skonto_payment_date']) ? ' am ' . date('d.m.Y', strtotime((string)$invoice['skonto_payment_date'])) : '')
            . '.',
            ENT_QUOTES,
            'UTF-8'
        ) . '</div>';
}

$body = documentPrintRenderBody('invoice', $invoice, $items, $company, [
    'doc_number' => (string)($invoice['invoice_number'] ?? ''),
    'doc_title' => $docTitle,
    'doc_subline' => $docSubline,
    'doc_date_field' => 'invoice_date',
    'due_date_field' => 'due_date',
    'payment_term_id' => $invoice['payment_term_id'] ?? null,
    'description' => $invoice['description'] ?? '',
    'notes' => $invoice['notes'] ?? '',
    'zero_tax_notice' => Settings::getZeroTaxNotice(),
    'append_after_items_html' => $appendAfterItems,
    'extra_notes_html' => $extraNotes,
]);

documentPrintRenderHtmlPage(
    $docTitle . ' ' . (string)($invoice['invoice_number'] ?? ''),
    $body,
    '../documents/pdf.php?type=invoice&id=' . $invoiceId
);
