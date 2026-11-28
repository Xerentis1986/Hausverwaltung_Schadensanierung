<?php
/**
 * Einheitliches Dokumenten-Template für alle Belege
 * CRM & ERP System
 */

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../settings/settings.class.php';

if (!function_exists('sanitizeRichText')) {
    function sanitizeRichText($html) {
        $html = (string)$html;
        if ($html === '') return '';
        $allowed = '<p><br><strong><b><em><i><u><ul><ol><li><h1><h2><h3><h4><h5><h6><span><div>';
        return strip_tags($html, $allowed);
    }
}

/**
 * Dokumenten-Header mit seitlichem Banner (rechts)
 */
function renderDocumentHeader($company, $customer, $documentType, $documentNumber, $documentDate, $additionalInfo = []) {
    $logoHtml = '';
    if (!empty($company['logo']) && file_exists(__DIR__ . '/../../' . $company['logo'])) {
        $logoPath = __DIR__ . '/../../' . $company['logo'];
        $logoData = base64_encode(file_get_contents($logoPath));
        $logoHtml = '<img src="data:image/png;base64,' . $logoData . '" class="company-logo" alt="Logo">';
    }

    $typeLabels = [
        'offer' => 'ANGEBOT',
        'order' => 'AUFTRAG',
        'invoice' => 'RECHNUNG',
        'partial' => 'TEILRECHNUNG',
        'final' => 'SCHLUSSRECHNUNG',
        'delivery' => 'LIEFERSCHEIN'
    ];
    $typeLabel = $typeLabels[$documentType] ?? 'BELEG';

    ob_start();
    ?>
    <div class="document-container">
        <!-- Header mit Logo und Firmendaten -->
        <div class="doc-header">
            <div class="header-left">
                <?php if ($logoHtml): ?>
                    <?php echo $logoHtml; ?>
                <?php else: ?>
                    <h2 class="company-name"><?php echo htmlspecialchars($company['name']); ?></h2>
                <?php endif; ?>
            </div>
            <div class="header-right">
                <div class="company-info">
                    <p><?php echo htmlspecialchars($company['street']); ?></p>
                    <p><?php echo htmlspecialchars($company['zip'] . ' ' . $company['city']); ?></p>
                    <?php if ($company['phone']): ?><p>Tel: <?php echo htmlspecialchars($company['phone']); ?></p><?php endif; ?>
                    <?php if ($company['email']): ?><p><?php echo htmlspecialchars($company['email']); ?></p><?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Kundenadresse -->
        <div class="customer-section">
            <div class="customer-address">
                <?php if (!empty($customer['company_name'])): ?>
                    <p class="company"><?php echo htmlspecialchars($customer['company_name']); ?></p>
                <?php endif; ?>
                <p><?php echo htmlspecialchars(($customer['first_name'] ?? '') . ' ' . ($customer['last_name'] ?? '')); ?></p>
                <p><?php echo htmlspecialchars($customer['street'] ?? ''); ?></p>
                <p><?php echo htmlspecialchars(($customer['zip_code'] ?? $customer['zip'] ?? '') . ' ' . ($customer['city'] ?? '')); ?></p>
                <?php if (!empty($customer['phone'])): ?><p><?php echo htmlspecialchars($customer['phone']); ?></p><?php endif; ?>
                <?php if (!empty($customer['email'])): ?><p><?php echo htmlspecialchars($customer['email']); ?></p><?php endif; ?>
            </div>
            <?php if (!empty($customer['customer_number'])): ?>
                <div class="customer-number">Kundennummer: <?php echo htmlspecialchars($customer['customer_number']); ?></div>
            <?php endif; ?>
        </div>

        <!-- Dokumenten-Titel und Info -->
        <div class="doc-title-section">
            <table class="doc-info-table">
                <tr>
                    <td class="doc-type"><?php echo $typeLabel; ?> - <?php echo htmlspecialchars($documentNumber); ?></td>
                    <td class="doc-date">Datum: <?php echo date('d.m.Y', strtotime($documentDate)); ?></td>
                </tr>
            </table>

            <?php if (!empty($additionalInfo)): ?>
                <div class="additional-info">
                    <?php foreach ($additionalInfo as $label => $value): ?>
                        <?php if ($value): ?>
                            <div class="info-row">
                                <span class="info-label"><?php echo htmlspecialchars($label); ?>:</span>
                                <span class="info-value"><?php echo ($label === 'Projektadresse') ? nl2br(htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8')) : htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    <?php
    return ob_get_clean();
}

/**
 * Positionen-Tabelle
 */
function renderItemsTable($items, $showTax = true) {
    ob_start();
    ?>
        <table class="items-table">
            <thead>
                <tr>
                    <th style="width: 30px;">#</th>
                    <th>Produkt</th>
                    <th style="width: 60px;" class="number">Menge</th>
                    <th style="width: 80px;" class="number">Preis</th>
                    <?php if ($showTax): ?>
                        <th style="width: 60px;" class="number">Rabatt %</th>
                        <th style="width: 70px;" class="number">Steuer</th>
                    <?php endif; ?>
                    <th style="width: 100px;" class="number">Gesamt</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($items as $item): ?>
                    <?php $rowType = (string)($item['item_type'] ?? 'normal'); ?>
                    <?php if ($rowType === 'title' || $rowType === 'subtitle'): ?>
                        <tr>
                            <td></td>
                            <td colspan="<?php echo $showTax ? '5' : '3'; ?>" class="product-desc"><strong><?php echo htmlspecialchars($item['description']); ?></strong></td>
                            <td class="number">-</td>
                        </tr>
                    <?php elseif ($rowType === 'info'): ?>
                        <tr>
                            <td><?php echo $item['position']; ?></td>
                            <td colspan="<?php echo $showTax ? '5' : '3'; ?>" class="product-desc"><?php echo nl2br(htmlspecialchars($item['description'])); ?></td>
                            <td class="number">-</td>
                        </tr>
                    <?php else: ?>
                        <tr>
                            <td><?php echo $item['position']; ?></td>
                            <td class="product-desc"><?php echo nl2br(htmlspecialchars($item['description'])); ?></td>
                            <td class="number"><?php echo number_format($item['quantity'], 0, ',', '.'); ?></td>
                            <td class="number"><?php echo number_format($item['unit_price'], 2, ',', '.'); ?></td>
                            <?php if ($showTax): ?>
                                <td class="number"><?php echo $item['discount_percent'] > 0 ? number_format($item['discount_percent'], 0) . '%' : ''; ?></td>
                                <td class="number"><?php echo number_format($item['tax_rate'] ?? 20, 2, ',', '.'); ?>%</td>
                            <?php endif; ?>
                            <td class="number"><?php echo number_format($item['total_price'], 2, ',', '.'); ?></td>
                        </tr>
                    <?php endif; ?>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php
    return ob_get_clean();
}

/**
 * Summen-Bereich
 */
function renderTotals($subtotal, $taxRate, $taxAmount, $total, $discountAmount = 0) {
    ob_start();
    ?>
        <div class="totals-section">
            <table class="totals-table">
                <tr>
                    <td>Netto Gesamt</td>
                    <td class="number">€<?php echo number_format($subtotal, 2, ',', '.'); ?></td>
                </tr>
                <?php if ($discountAmount > 0): ?>
                    <tr>
                        <td>Rabatt</td>
                        <td class="number">-€<?php echo number_format($discountAmount, 2, ',', '.'); ?></td>
                    </tr>
                <?php endif; ?>
                <tr>
                    <td>MwSt. <?php echo $taxRate; ?>%</td>
                    <td class="number">€<?php echo number_format($taxAmount, 2, ',', '.'); ?></td>
                </tr>
                <tr class="total-row">
                    <td><strong>Kosten Gesamt</strong></td>
                    <td class="number"><strong>€<?php echo number_format($total, 2, ',', '.'); ?></strong></td>
                </tr>
            </table>
        </div>
    <?php
    return ob_get_clean();
}

function renderDocumentDescription($html) {
    $clean = sanitizeRichText($html);
    if (trim(strip_tags($clean)) === '') {
        return '';
    }
    return '<div style="margin: 14px 0 18px; font-size: 9pt; line-height: 1.5;">'
        . '<strong>Leistungsbeschreibung:</strong><br>' . $clean . '</div>';
}

/**
 * Dokumenten-Footer mit Bild
 */
function renderDocumentFooter($company, $page = 1, $totalPages = 1) {
    // Footer-Bild als Base64 einbetten
    $footerPath = __DIR__ . '/../../assets/images/footer-bg.jpg';
    $footerData = '';
    if (file_exists($footerPath)) {
        $footerData = base64_encode(file_get_contents($footerPath));
    }

    ob_start();
    ?>
        <div class="doc-footer">
            <?php if ($footerData): ?>
                <img src="data:image/jpeg;base64,<?php echo $footerData; ?>" class="footer-image" alt="Footer">
            <?php endif; ?>
        </div>
    </div><!-- document-container -->
    <?php
    return ob_get_clean();
}

/**
 * CSS Styles für alle Dokumente
 */
function getDocumentStyles() {
    return '
    <style>
        @page { margin: 0; size: A4; }
        * { margin: 0; padding: 0; box-sizing: border-box; }

        body {
            font-family: Arial, "Helvetica Neue", Helvetica, sans-serif;
            font-size: 10pt;
            line-height: 1.4;
            color: #333;
            background: white;
        }

        /* Dokument-Container */
        .document-container {
            margin-right: 0;
            padding: 16mm 15mm 70mm 15mm;
            min-height: 100vh;
            position: relative;
            border-top: 4mm solid #1f4e5f;
        }

        /* Header */
        .doc-header {
            display: flex;
            justify-content: space-between;
            margin-bottom: 30px;
            min-height: 60px;
        }

        .header-left {
            flex: 1;
        }

        .company-logo {
            max-height: 60px;
            max-width: 200px;
        }

        .company-name {
            font-size: 18pt;
            font-weight: bold;
            color: #1e3a8a;
        }

        .header-right {
            text-align: right;
        }

        .company-info {
            font-size: 9pt;
            line-height: 1.5;
            color: #555;
        }

        .company-info p {
            margin: 2px 0;
        }

        /* Kundenbereich */
        .customer-section {
            margin-bottom: 30px;
            position: relative;
        }

        .customer-address {
            font-size: 10pt;
            line-height: 1.5;
        }

        .customer-address .company {
            font-weight: bold;
            margin-bottom: 3px;
        }

        .customer-number {
            margin-top: 10px;
            font-size: 9pt;
            color: #666;
        }

        /* Dokumententitel */
        .doc-title-section {
            margin-bottom: 25px;
        }

        .doc-info-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 15px;
        }

        .doc-info-table td {
            padding: 8px 0;
            font-size: 12pt;
            font-weight: bold;
        }

        .doc-type {
            color: #1e3a8a;
            text-transform: uppercase;
        }

        .doc-date {
            text-align: right;
            color: #333;
        }

        .additional-info {
            font-size: 9pt;
            line-height: 1.8;
        }

        .info-row {
            display: flex;
        }

        .info-label {
            width: 120px;
            color: #666;
        }

        .info-value {
            color: #333;
        }

        /* Positionen-Tabelle */
        .items-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 20px;
            font-size: 9pt;
        }

        .items-table thead th {
            background: #1e3a8a !important;
            color: white !important;
            padding: 10px 8px;
            text-align: left;
            font-weight: bold;
            border-bottom: 2px solid #1e3a8a;
            font-size: 9pt;
        }

        .items-table tbody td {
            padding: 8px 5px;
            border-bottom: 1px solid #ddd;
            vertical-align: top;
        }

        .items-table .number {
            text-align: right;
        }

        .items-table .product-desc {
            line-height: 1.4;
        }

        /* Summen */
        .totals-section {
            width: 280px;
            margin-left: auto;
            margin-bottom: 30px;
        }

        .totals-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 10pt;
        }

        .totals-table td {
            padding: 5px 0;
        }

        .totals-table .number {
            text-align: right;
        }

        .totals-table .total-row {
            border-top: 2px solid #333;
            font-size: 11pt;
        }

        .totals-table .total-row td {
            padding-top: 8px;
        }

        /* Footer mit Bild */
        .doc-footer {
            position: absolute;
            bottom: 0;
            left: 0;
            right: 0;
            height: 60px;
            overflow: hidden;
        }

        .footer-image {
            width: 100%;
            height: 100%;
            object-fit: cover;
            object-position: center bottom;
        }

        /* Druck-Buttons */
        .no-print {
            position: fixed;
            top: 10px;
            right: 10px;
            z-index: 2000;
            background: white;
            padding: 10px;
            border-radius: 5px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.2);
        }

        .no-print button {
            padding: 8px 16px;
            margin: 0 5px;
            cursor: pointer;
            background: #1e3a8a;
            color: white;
            border: none;
            border-radius: 4px;
        }

        .no-print button:hover {
            background: #c41e3a;
        }

        @media print {
            .no-print { display: none !important; }
            .document-container { margin-right: 0; margin-left: 0; padding-bottom: 60mm; border-top: 4mm solid #1f4e5f; }
            .doc-footer { right: 0; height: 50mm; }
            body { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        }

        /* Teilzahlungs-Tabelle für Schlussrechnung */
        .partial-payments {
            margin: 20px 0;
            page-break-inside: avoid;
        }

        .partial-payments h4 {
            font-size: 10pt;
            margin-bottom: 10px;
            color: #333;
            border-bottom: 1px solid #ddd;
            padding-bottom: 5px;
        }

        .partial-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 9pt;
            margin-bottom: 10px;
        }

        .partial-table th {
            background: #f0f0f0;
            padding: 6px 5px;
            text-align: left;
            font-size: 8pt;
            border-bottom: 1px solid #999;
        }

        .partial-table td {
            padding: 5px;
            border-bottom: 1px solid #eee;
        }

        .partial-table .number {
            text-align: right;
        }

        .partial-table tfoot td {
            border-top: 2px solid #333;
            font-weight: bold;
            padding-top: 8px;
        }

        .final-total {
            margin-top: 15px;
            padding: 15px;
            background: #f9f9f9;
            border: 2px solid #1e3a8a;
        }

        .final-total table {
            width: 100%;
        }

        .final-total td {
            padding: 3px 0;
        }

        .final-total .total-row {
            font-size: 12pt;
            font-weight: bold;
            color: #1e3a8a;
        }
    </style>
    ';
}
