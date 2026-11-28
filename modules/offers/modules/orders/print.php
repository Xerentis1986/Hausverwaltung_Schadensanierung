<?php
/**
 * Auftrag Druckansicht
 * CRM & ERP System
 */

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/order.class.php';
require_once __DIR__ . '/../settings/settings.class.php';
require_once __DIR__ . '/../documents/print_layout_helper.php';
require_once __DIR__ . '/../documents/print_master_layout.php';

initDatabase();
Auth::requireLogin();

$orderId = $_GET['id'] ?? null;

if (!$orderId) {
    die('Keine Auftrags-ID angegeben');
}

$order = Order::getById($orderId);
$items = Order::getItems($orderId);

if (!$order) {
    die('Auftrag nicht gefunden');
}

// Firmendaten aus Einstellungen laden
$company = Settings::getCompanyData();
$defaultTaxRate = Settings::getDefaultTaxRate();

// 0% MwSt. Hinweis
$zeroTaxNotice = Settings::getZeroTaxNotice();

// Status-Label
$statusLabels = [
    'draft' => 'Entwurf',
    'confirmed' => 'Beauftragt',
    'in_progress' => 'In Ausführung',
    'completed' => 'Abgeschlossen',
    'cancelled' => 'Storniert'
];
function sanitizeRichTextLocal($html) {
    return strip_tags((string)$html, '<p><br><strong><b><em><i><u><ul><ol><li><h1><h2><h3><h4><h5><h6><span><div>');
}
$layoutTemplate = getActivePrintLayoutTemplate('order');
$layoutContext = [
    'doc_number' => (string)($order['order_number'] ?? ''),
    'doc_title' => 'AUFTRAG',
    'customer_block' => trim(
        (!empty($order['company_name']) ? $order['company_name'] . "\n" : '')
        . trim(($order['first_name'] ?? '') . ' ' . ($order['last_name'] ?? '')) . "\n"
        . ($order['street'] ?? '') . "\n"
        . trim(($order['zip_code'] ?? '') . ' ' . ($order['city'] ?? ''))
    ),
    'total' => number_format((float)($order['total_amount'] ?? 0), 2, ',', '.') . ' €',
    'subtotal_raw' => (float)($order['subtotal'] ?? 0),
    'tax_raw' => (float)($order['tax_amount'] ?? 0),
    'discount_raw' => (float)($order['discount_amount'] ?? 0),
    'total_raw' => (float)($order['total_amount'] ?? 0),
    'company_iban' => (string)($company['iban'] ?? ''),
    'company_logo' => (string)($company['logo'] ?? ''),
];
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <title>Auftrag <?php echo htmlspecialchars($order['order_number']); ?></title>
    <style>
        <?php echo printMasterLayoutStyles(); ?>
        body { font-size: 10pt; line-height: 1.4; color: #333; }
        .layout-print-canvas { position: relative; min-height: 1120px; }
    </style>
</head>
<body>
    <div class="no-print">
        <button onclick="window.open('../documents/pdf.php?type=order&id=<?php echo $orderId; ?>','_blank')">🖨 Vorschau</button>
        <button onclick="window.close()">Schließen</button>
    </div>

    <div class="pdf24_02">
    <div class="print-page-inner">
    <div class="layout-print-canvas ref-doc-shell">
    <div class="print-header">
        <div class="logo">
            <?php if (!empty($company['logo']) && file_exists(__DIR__ . '/../../' . $company['logo'])): ?>
                <img src="<?php echo '../../' . htmlspecialchars($company['logo']); ?>" style="max-height: 60px; max-width: 200px;" alt="Logo">
            <?php else: ?>
                <h2><?php echo htmlspecialchars($company['name']); ?></h2>
            <?php endif; ?>
        </div>
        <div class="print-company-info">
            <p><?php echo htmlspecialchars($company['street']); ?></p>
            <p><?php echo htmlspecialchars($company['zip'] . ' ' . $company['city']); ?></p>
            <?php if ($company['phone']): ?><p>Tel: <?php echo htmlspecialchars($company['phone']); ?></p><?php endif; ?>
            <?php if ($company['email']): ?><p><?php echo htmlspecialchars($company['email']); ?></p><?php endif; ?>
        </div>
    </div>

    <div class="print-customer-block" style="<?php echo htmlspecialchars(printLayoutInlineStyle($layoutTemplate, 'customer_block'), ENT_QUOTES, 'UTF-8'); ?>">
        <?php if ($order['company_name']): ?>
            <p class="print-customer-company"><?php echo htmlspecialchars($order['company_name']); ?></p>
        <?php endif; ?>
        <p><?php echo htmlspecialchars(trim($order['first_name'] . ' ' . $order['last_name'])); ?></p>
        <p><?php echo htmlspecialchars($order['street']); ?></p>
        <p><?php echo htmlspecialchars($order['zip_code'] . ' ' . $order['city']); ?></p>
    </div>

    <h1 class="print-doc-title" style="<?php echo htmlspecialchars(printLayoutInlineStyle($layoutTemplate, 'doc_number'), ENT_QUOTES, 'UTF-8'); ?>">AUFTRAG</h1>
    <div class="print-meta-grid print-doc-info ref-right-meta">
        <div class="print-meta-row">
            <div class="print-meta-label">Belegnummer:</div>
            <div class="print-meta-value"><?php echo htmlspecialchars($order['order_number']); ?></div>
        </div>
        <div class="print-meta-row">
            <div class="print-meta-label">Belegdatum:</div>
            <div class="print-meta-value"><?php echo date('d.m.Y', strtotime($order['order_date'] ?? $order['created_at'])); ?></div>
        </div>
        <div class="print-meta-row">
            <div class="print-meta-label">Status:</div>
            <div class="print-meta-value"><?php echo htmlspecialchars($statusLabels[$order['status']] ?? $order['status']); ?></div>
        </div>
        <?php if ($order['title']): ?>
            <div class="print-meta-row">
                <div class="print-meta-label">Projekt:</div>
                <div class="print-meta-value"><?php echo htmlspecialchars($order['title']); ?></div>
            </div>
        <?php endif; ?>
    </div>
    <?php if (!empty($order['description'])): ?>
        <div class="print-notes">
            <strong>Leistungsbeschreibung:</strong><br>
            <?php echo sanitizeRichTextLocal($order['description']); ?>
        </div>
    <?php endif; ?>

    <table class="print-items-table" style="<?php echo htmlspecialchars(printLayoutInlineStyle($layoutTemplate, 'items_table'), ENT_QUOTES, 'UTF-8'); ?>">
        <thead>
            <tr>
                <th style="width: 9%;">Pos</th>
                <th style="width: 49%;">Bezeichnung</th>
                <th style="width: 12%;" class="print-number">Menge</th>
                <th style="width: 15%;" class="print-number">E-Preis</th>
                <th style="width: 15%;" class="print-number">Gesamt</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($items as $item): ?>
                <tr>
                    <td><?php echo $item['position']; ?></td>
                    <td>
                        <?php if (($item['item_type'] ?? 'normal') === 'title'): ?>
                            <strong><?php echo nl2br(htmlspecialchars($item['description'])); ?></strong>
                        <?php else: ?>
                            <?php echo nl2br(htmlspecialchars($item['description'])); ?>
                        <?php endif; ?>
                    </td>
                    <?php if (in_array(($item['item_type'] ?? 'normal'), ['title', 'info'], true)): ?>
                        <td class="print-number">-</td>
                        <td class="print-number">-</td>
                        <td class="print-number">-</td>
                    <?php else: ?>
                        <td class="print-number"><?php echo number_format($item['quantity'], 2, ',', '.'); ?></td>
                        <td class="print-number"><?php echo number_format($item['unit_price'], 2, ',', '.'); ?> €</td>
                        <td class="print-number"><?php echo number_format($item['total_price'], 2, ',', '.'); ?> €</td>
                    <?php endif; ?>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <div class="print-totals" style="<?php echo htmlspecialchars(printLayoutInlineStyle($layoutTemplate, 'totals'), ENT_QUOTES, 'UTF-8'); ?>">
        <table>
            <tr>
                <td>Nettobetrag:</td>
                <td class="print-number"><?php echo number_format($order['subtotal'], 2, ',', '.'); ?> €</td>
            </tr>
            <?php if ($order['discount_amount'] > 0): ?>
                <tr>
                    <td>Rabatt:</td>
                    <td class="print-number">-<?php echo number_format($order['discount_amount'], 2, ',', '.'); ?> €</td>
                </tr>
            <?php endif; ?>
            <tr>
                <td>zzgl. MwSt. (<?php echo $order['tax_rate']; ?>%):</td>
                <td class="print-number"><?php echo number_format($order['tax_amount'], 2, ',', '.'); ?> €</td>
            </tr>
            <tr>
                <td><strong>Gesamtbetrag:</strong></td>
                <td class="print-number"><strong><?php echo number_format($order['total_amount'], 2, ',', '.'); ?> €</strong></td>
            </tr>
        </table>
    </div>

    <?php if ($order['notes']): ?>
        <div class="print-notes">
            <strong>Bemerkungen:</strong><br>
            <?php echo nl2br(htmlspecialchars($order['notes'])); ?>
        </div>
    <?php endif; ?>
    <?php
    $orderPaymentTerms = Settings::getPaymentTermsDisplayTextForDocument($order['payment_term_id'] ?? null);
    if ($orderPaymentTerms !== ''):
    ?>
        <div class="print-notes">
            <strong>Zahlungsbedingungen:</strong><br>
            <?php echo htmlspecialchars($orderPaymentTerms); ?>
        </div>
    <?php endif; ?>

    <?php if ($order['tax_rate'] == 0): ?>
        <div class="print-notes" style="font-style: italic; color: #666;">
            <?php echo htmlspecialchars($zeroTaxNotice); ?>
        </div>
    <?php endif; ?>

    <div class="print-footer-meta">
        <?php if ($company['vat_id']): ?>UID: <?php echo htmlspecialchars($company['vat_id']); ?> | <?php endif; ?>
        <?php if ($company['bank']): ?>Bank: <?php echo htmlspecialchars($company['bank']); ?> | <?php endif; ?>
        <?php if ($company['iban']): ?>IBAN: <?php echo htmlspecialchars($company['iban']); ?> | <?php endif; ?>
        <?php if ($company['bic']): ?>BIC: <?php echo htmlspecialchars($company['bic']); ?><?php endif; ?>
    </div>
    <?php echo renderPrintLayoutFreeElements($layoutTemplate, $layoutContext); ?>
    </div>
    </div>
    </div>
</body>
</html>


