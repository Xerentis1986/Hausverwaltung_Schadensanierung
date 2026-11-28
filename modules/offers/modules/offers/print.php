<?php
/**
 * Angebot Druckansicht
 * CRM & ERP System
 */

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/offer.class.php';
require_once __DIR__ . '/../settings/settings.class.php';
require_once __DIR__ . '/../documents/print_layout_helper.php';
require_once __DIR__ . '/../documents/print_master_layout.php';

initDatabase();
Auth::requireLogin();

$offerId = $_GET['id'] ?? null;

if (!$offerId) {
    die('Keine Angebots-ID angegeben');
}

$offer = Offer::getById($offerId);
$items = Offer::getItems($offerId);

if (!$offer) {
    die('Angebot nicht gefunden');
}

// Gliederungssummen: outline_position (Kind) -> Summe der total_price
$outlineSums = [];
foreach ($items as $it) {
    if (($it['item_type'] ?? 'normal') !== 'normal') {
        continue;
    }
    $parent = isset($it['outline_position']) ? (int)$it['outline_position'] : 0;
    if ($parent <= 0) {
        continue;
    }
    $outlineSums[$parent] = ($outlineSums[$parent] ?? 0) + (float)($it['total_price'] ?? 0);
}

// Firmendaten aus Einstellungen laden
$company = Settings::getCompanyData();
$defaultTaxRate = Settings::getDefaultTaxRate();

// Zahlungsbedingungen laden
$paymentTerms = Settings::getPaymentTermsText();

// 0% MwSt. Hinweis
$zeroTaxNotice = Settings::getZeroTaxNotice();
function sanitizeRichTextLocal($html) {
    return strip_tags((string)$html, '<p><br><strong><b><em><i><u><ul><ol><li><h1><h2><h3><h4><h5><h6><span><div>');
}
$layoutTemplate = getActivePrintLayoutTemplate('offer');
$layoutContext = [
    'doc_number' => (string)($offer['offer_number'] ?? ''),
    'doc_title' => 'ANGEBOT',
    'customer_block' => trim(
        (!empty($offer['company_name']) ? $offer['company_name'] . "\n" : '')
        . trim(($offer['first_name'] ?? '') . ' ' . ($offer['last_name'] ?? '')) . "\n"
        . ($offer['street'] ?? '') . "\n"
        . trim(($offer['zip_code'] ?? '') . ' ' . ($offer['city'] ?? ''))
    ),
    'total' => number_format((float)($offer['total_amount'] ?? 0), 2, ',', '.') . ' €',
    'subtotal_raw' => (float)($offer['subtotal'] ?? 0),
    'tax_raw' => (float)($offer['tax_amount'] ?? 0),
    'discount_raw' => (float)($offer['discount_amount'] ?? 0),
    'total_raw' => (float)($offer['total_amount'] ?? 0),
    'company_iban' => (string)($company['iban'] ?? ''),
    'company_logo' => (string)($company['logo'] ?? ''),
];
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <title>Angebot <?php echo htmlspecialchars($offer['offer_number']); ?></title>
    <style>
        <?php echo printMasterLayoutStyles(); ?>
        body { font-size: 10pt; line-height: 1.4; color: #333; }
        .layout-print-canvas { position: relative; min-height: 1120px; }
    </style>
</head>
<body>
    <div class="no-print">
        <button onclick="window.open('../documents/pdf.php?type=offer&id=<?php echo $offerId; ?>','_blank')">🖨 Vorschau</button>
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
        <?php if ($offer['company_name']): ?>
            <p class="print-customer-company"><?php echo htmlspecialchars($offer['company_name']); ?></p>
        <?php endif; ?>
        <p><?php echo htmlspecialchars(trim($offer['first_name'] . ' ' . $offer['last_name'])); ?></p>
        <p><?php echo htmlspecialchars($offer['street']); ?></p>
        <p><?php echo htmlspecialchars($offer['zip_code'] . ' ' . $offer['city']); ?></p>
    </div>

    <h1 class="print-doc-title" style="<?php echo htmlspecialchars(printLayoutInlineStyle($layoutTemplate, 'doc_number'), ENT_QUOTES, 'UTF-8'); ?>">ANGEBOT</h1>
    <div class="print-meta-grid print-doc-info ref-right-meta">
        <div class="print-meta-row">
            <div class="print-meta-label">Belegnummer:</div>
            <div class="print-meta-value"><?php echo htmlspecialchars($offer['offer_number']); ?></div>
        </div>
        <div class="print-meta-row">
            <div class="print-meta-label">Belegdatum:</div>
            <div class="print-meta-value"><?php echo date('d.m.Y', strtotime($offer['created_at'])); ?></div>
        </div>
        <?php if ($offer['valid_until']): ?>
            <div class="print-meta-row">
                <div class="print-meta-label">Zahlbar bis:</div>
                <div class="print-meta-value"><?php echo date('d.m.Y', strtotime($offer['valid_until'])); ?></div>
            </div>
        <?php endif; ?>
        <?php if ($offer['title']): ?>
            <div class="print-meta-row">
                <div class="print-meta-label">Projekt:</div>
                <div class="print-meta-value"><?php echo htmlspecialchars($offer['title']); ?></div>
            </div>
        <?php endif; ?>
    </div>
    <?php if (!empty($offer['description'])): ?>
        <div class="print-notes">
            <strong>Leistungsbeschreibung:</strong><br>
            <?php echo sanitizeRichTextLocal($offer['description']); ?>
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
                <?php
                $type = $item['item_type'] ?? 'normal';
                $isHeading = in_array($type, ['title', 'subtitle'], true);
                $isNonPriced = $isHeading || $type === 'info' || $type === 'group';
                $belongsToOutline = !empty($item['outline_position']) && (int)$item['outline_position'] > 0;
                $groupSum = ($type === 'group') ? ($outlineSums[(int)$item['position']] ?? 0.0) : 0.0;
                $positionLabel = $isHeading ? '' : (string)((int)$item['position']);
                ?>
                <tr>
                    <td><?php echo htmlspecialchars($positionLabel); ?></td>
                    <td>
                        <?php if ($type === 'group'): ?>
                            <strong><?php echo nl2br(htmlspecialchars($item['description'])); ?></strong>
                        <?php elseif ($isHeading): ?>
                            <strong><?php echo nl2br(htmlspecialchars($item['description'])); ?></strong>
                        <?php else: ?>
                            <?php echo nl2br(htmlspecialchars($item['description'])); ?>
                        <?php endif; ?>
                    </td>
                    <?php if ($isNonPriced): ?>
                        <td class="print-number">-</td>
                        <td class="print-number">-</td>
                        <td class="print-number"><?php echo ($type === 'group') ? number_format($groupSum, 2, ',', '.') . ' €' : '-'; ?></td>
                    <?php else: ?>
                        <td class="print-number"><?php echo number_format($item['quantity'], 2, ',', '.'); ?></td>
                        <td class="print-number"><?php echo number_format($item['unit_price'], 2, ',', '.'); ?> €</td>
                        <td class="print-number"><?php echo $belongsToOutline ? '-' : (number_format($item['total_price'], 2, ',', '.') . ' €'); ?></td>
                    <?php endif; ?>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <div class="print-totals" style="<?php echo htmlspecialchars(printLayoutInlineStyle($layoutTemplate, 'totals'), ENT_QUOTES, 'UTF-8'); ?>">
        <table>
            <tr>
                <td>Nettobetrag:</td>
                <td class="print-number"><?php echo number_format($offer['subtotal'], 2, ',', '.'); ?> €</td>
            </tr>
            <?php if ($offer['discount_amount'] > 0): ?>
                <tr>
                    <td>Rabatt:</td>
                    <td class="print-number">-<?php echo number_format($offer['discount_amount'], 2, ',', '.'); ?> €</td>
                </tr>
            <?php endif; ?>
            <tr>
                <td>zzgl. MwSt. (<?php echo $offer['tax_rate']; ?>%):</td>
                <td class="print-number"><?php echo number_format($offer['tax_amount'], 2, ',', '.'); ?> €</td>
            </tr>
            <tr>
                <td><strong>Gesamtbetrag:</strong></td>
                <td class="print-number"><strong><?php echo number_format($offer['total_amount'], 2, ',', '.'); ?> €</strong></td>
            </tr>
        </table>
    </div>

    <?php if ($offer['notes']): ?>
        <div class="print-notes">
            <strong>Bemerkungen:</strong><br>
            <?php echo nl2br(htmlspecialchars($offer['notes'])); ?>
        </div>
    <?php endif; ?>
    <?php
    $offerPaymentTerms = Settings::getPaymentTermsDisplayTextForDocument($offer['payment_term_id'] ?? null);
    if ($offerPaymentTerms !== ''):
    ?>
        <div class="print-notes">
            <strong>Zahlungsbedingungen:</strong><br>
            <?php echo htmlspecialchars($offerPaymentTerms); ?>
        </div>
    <?php endif; ?>

    <?php if ($offer['tax_rate'] == 0): ?>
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


