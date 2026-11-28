<?php
/**
 * Einheitliche HTML-Druckansicht – gleiche Struktur wie pdf.php / Layout-Vorschau
 */

require_once __DIR__ . '/print_layout_helper.php';
require_once __DIR__ . '/print_master_layout.php';
require_once __DIR__ . '/document_line_items.php';
require_once __DIR__ . '/../layouts/layout_base.helper.php';
require_once __DIR__ . '/../../includes/person_name.php';

function documentPrintSanitizeRichText($html): string
{
    return strip_tags((string)$html, '<p><br><strong><b><em><i><u><ul><ol><li><h1><h2><h3><h4><h5><h6><span><div>');
}

function documentPrintBuildDeliveryBlock(array $document): string
{
    $street = trim((string)($document['delivery_street'] ?? ''));
    $zip = trim((string)($document['delivery_zip_code'] ?? ''));
    $city = trim((string)($document['delivery_city'] ?? ''));
    $country = trim((string)($document['delivery_country'] ?? ''));
    if ($street === '' && $zip === '' && $city === '' && $country === '') {
        return '';
    }
    $lines = [];
    if ($street !== '') {
        $lines[] = $street;
    }
    $zc = trim($zip . ' ' . $city);
    if ($zc !== '') {
        $lines[] = $zc;
    }
    if ($country !== '') {
        $lines[] = $country;
    }
    return implode("\n", $lines);
}

function documentPrintResolveProjectLabel(array $document): string
{
    if (!empty($document['project_id'])) {
        $pRow = db()->fetchOne('SELECT name FROM projects WHERE id = ?', [(int)$document['project_id']]);
        if ($pRow) {
            $name = trim((string)($pRow['name'] ?? ''));
            if ($name !== '') {
                return $name;
            }
        }
    }
    if (!empty($document['order_id'])) {
        $oRow = db()->fetchOne('SELECT title FROM orders WHERE id = ?', [(int)$document['order_id']]);
        if ($oRow) {
            $orderTitle = trim((string)($oRow['title'] ?? ''));
            if ($orderTitle !== '') {
                return $orderTitle;
            }
        }
    }
    return trim((string)($document['title'] ?? ''));
}

function documentPrintResolveCustomerContactFields(array $document, string $docType): array
{
    $phone = trim((string)($document['phone'] ?? ''));
    $email = trim((string)($document['email'] ?? ''));
    $vatId = trim((string)($document['vat_id'] ?? ''));

    if (($phone === '' || $email === '' || $vatId === '') && !empty($document['customer_id'])) {
        $cRow = db()->fetchOne(
            'SELECT phone, email, vat_id FROM customers WHERE id = ?',
            [(int)$document['customer_id']]
        );
        if ($cRow) {
            if ($phone === '') {
                $phone = trim((string)($cRow['phone'] ?? ''));
            }
            if ($email === '') {
                $email = trim((string)($cRow['email'] ?? ''));
            }
            if ($vatId === '') {
                $vatId = trim((string)($cRow['vat_id'] ?? ''));
            }
        }
    }

    return ['phone' => $phone, 'email' => $email, 'vat_id' => $vatId];
}

function documentPrintResolveBearbeiter(array $document): string
{
    $bearbeiter = trim((string)($document['user_first_name'] ?? '') . ' ' . (string)($document['user_last_name'] ?? ''));
    if (class_exists('Auth')) {
        $bearbeiter = Auth::userDisplayName(
            !empty($document['user_id']) ? (int)$document['user_id'] : null,
            $document['user_first_name'] ?? null,
            $document['user_last_name'] ?? null,
            false
        );
    }
    return $bearbeiter !== '' ? $bearbeiter : '-';
}

function documentPrintFormatItemDiscount(array $item, string $itemType): string
{
    if ($itemType !== 'normal') {
        return '';
    }
    $p = (float)($item['discount_percent'] ?? 0);
    $a = (float)($item['discount_amount'] ?? 0);
    if ($p <= 0.0005 && $a <= 0.0005) {
        return '';
    }
    if ($p > 0.0005 && $a > 0.0005) {
        return number_format($p, 2, ',', '.') . ' % + ' . number_format($a, 2, ',', '.') . ' €';
    }
    if ($p > 0.0005) {
        return number_format($p, 2, ',', '.') . ' %';
    }
    return number_format($a, 2, ',', '.') . ' €';
}

function documentPrintBuildLayoutContext(string $docType, array $document, array $company, array $options): array
{
    $docNumber = (string)($options['doc_number'] ?? '');
    $paymentTerms = (string)($options['payment_terms'] ?? '');
    if ($paymentTerms === '' && isset($options['payment_term_id'])) {
        $paymentTerms = Settings::getPaymentTermsDisplayTextForDocument($options['payment_term_id']);
    }

    return [
        'doc_number' => $docNumber,
        'doc_title' => (string)($options['doc_title'] ?? ''),
        'doc_subline' => (string)($options['doc_subline'] ?? ''),
        'customer_block' => trim(
            (!empty($document['company_name']) ? $document['company_name'] . "\n" : '')
            . person_format_display_name($document) . "\n"
            . ($document['street'] ?? '') . "\n"
            . trim(($document['zip_code'] ?? $document['zip'] ?? '') . ' ' . ($document['city'] ?? ''))
        ),
        'payment_terms' => $paymentTerms,
        'subtotal_raw' => (float)($document['subtotal'] ?? 0),
        'tax_raw' => (float)($document['tax_amount'] ?? 0),
        'tax_rate' => (int)($document['tax_rate'] ?? 20),
        'discount_raw' => (float)($document['discount_amount'] ?? 0),
        'total_raw' => (float)($document['total_amount'] ?? 0),
        'total' => number_format((float)($document['total_amount'] ?? 0), 2, ',', '.') . ' €',
        'company_iban' => (string)($company['iban'] ?? ''),
        'company_logo' => (string)($company['logo'] ?? ''),
    ];
}

function documentPrintResolveDocDate(array $document, array $options): string
{
    $field = (string)($options['doc_date_field'] ?? 'created_at');
    $raw = $document[$field] ?? $document['created_at'] ?? 'now';
    return date('d.m.Y', strtotime((string)$raw));
}

function documentPrintResolveDueDate(array $document, array $options): string
{
    $field = (string)($options['due_date_field'] ?? 'due_date');
    $raw = $document[$field] ?? $document['valid_until'] ?? $document['due_date'] ?? '';
    if ($raw === '') {
        $base = $document['invoice_date'] ?? $document['order_date'] ?? $document['created_at'] ?? 'now';
        $raw = date('Y-m-d', strtotime((string)$base . ' +14 days'));
    }
    return date('d.m.Y', strtotime((string)$raw));
}

function documentPrintBuildQrUrl(array $company, string $docNumber, float $totalAmount): string
{
    $beneficiary = mb_substr(preg_replace('/[\r\n]+/', ' ', trim((string)($company['name'] ?? ''))), 0, 70, 'UTF-8');
    $iban = strtoupper(str_replace(' ', '', trim((string)($company['iban'] ?? ''))));
    $bic = strtoupper(str_replace(' ', '', trim((string)($company['bic'] ?? ''))));
    $remittance = mb_substr(preg_replace('/[\r\n]+/', ' ', trim($docNumber)), 0, 140, 'UTF-8');
    $amount = number_format($totalAmount, 2, '.', '');
    $epcPayload = implode("\n", ['BCD', '002', '1', 'SCT', $bic, $beneficiary, $iban, 'EUR' . $amount, '', $remittance, '']);
    return 'https://api.qrserver.com/v1/create-qr-code/?size=180x180&data=' . rawurlencode($epcPayload);
}

function documentPrintRenderItemsTable(array $items, bool $hidePrices = false): string
{
    require_once __DIR__ . '/document_line_items.php';
    $items = document_line_items_enrich_article_numbers($items);
    $outlineSums = document_line_items_outline_child_sums($items, 'total_price');
    ob_start();
    ?>
    <table class="print-items-table pdf-like-items" style="margin-top:5mm;">
        <thead>
            <tr>
                <th style="width:7%;">POS</th>
                <th style="width:42%;">BEZEICHNUNG</th>
                <th style="width:10%;" class="print-number">MENGE</th>
                <th style="width:8%;" class="print-number">EINH.</th>
                <?php if (!$hidePrices): ?>
                <th style="width:10%;" class="print-number">RABATT</th>
                <th style="width:11%;" class="print-number">E-PREIS</th>
                <th style="width:12%;" class="print-number">GESAMT</th>
                <?php endif; ?>
            </tr>
        </thead>
        <tbody>
            <?php $commercialPos = 0; ?>
            <?php $blockSum = 0.0; ?>
            <?php foreach ($items as $item): ?>
                <?php
                $type = (string)($item['item_type'] ?? 'normal');
                if ($type === 'subtotal') {
                    ?>
                <tr class="pdf-like-group">
                    <td></td>
                    <td><strong><?php echo document_line_items_print_description_html($item, true); ?></strong></td>
                    <td class="print-number">-</td>
                    <td class="print-number">-</td>
                    <?php if (!$hidePrices): ?>
                    <td class="print-number">-</td>
                    <td class="print-number">-</td>
                    <td class="print-number"><strong><?php echo number_format($blockSum, 2, ',', '.') . ' €'; ?></strong></td>
                    <?php endif; ?>
                </tr>
                    <?php
                    $blockSum = 0.0;
                    continue;
                }
                if (in_array($type, ['title', 'subtitle', 'header'], true)) {
                    $blockSum = 0.0;
                } elseif ($type === 'normal') {
                    $blockSum += (float)($item['total_price'] ?? 0);
                }
                $isHeading = in_array($type, ['title', 'subtitle', 'header'], true);
                $isNonPriced = $isHeading || $type === 'info' || $type === 'group';
                $belongsToOutline = !empty($item['outline_position']) && (int)$item['outline_position'] > 0;
                if (!$isHeading) {
                    $commercialPos++;
                }
                $positionLabel = $isHeading ? '' : (string)$commercialPos;
                $groupSum = ($type === 'group')
                    ? document_line_items_group_sum_lookup($outlineSums, (int)($item['position'] ?? 0), $isHeading ? 0 : $commercialPos)
                    : 0.0;
                $discountLabel = documentPrintFormatItemDiscount($item, $type);
                ?>
                <tr class="<?php echo $type === 'group' ? 'pdf-like-group' : ''; ?>">
                    <td><?php echo htmlspecialchars($positionLabel, ENT_QUOTES, 'UTF-8'); ?></td>
                    <td>
                        <?php if ($type === 'group' || $isHeading): ?>
                            <?php echo document_line_items_print_description_html($item, true); ?>
                        <?php else: ?>
                            <?php echo document_line_items_print_description_html($item, false); ?>
                        <?php endif; ?>
                    </td>
                    <?php if ($isNonPriced): ?>
                        <td class="print-number">-</td>
                        <td class="print-number">-</td>
                        <?php if (!$hidePrices): ?>
                        <td class="print-number cell-muted">-</td>
                        <td class="print-number">-</td>
                        <td class="print-number"><?php echo ($type === 'group') ? number_format($groupSum, 2, ',', '.') . ' €' : '-'; ?></td>
                        <?php endif; ?>
                    <?php else: ?>
                        <td class="print-number"><?php echo number_format((float)($item['quantity'] ?? 0), 2, ',', '.'); ?></td>
                        <td class="print-number"><?php echo htmlspecialchars((string)($item['unit'] ?? 'Stk'), ENT_QUOTES, 'UTF-8'); ?></td>
                        <?php if (!$hidePrices): ?>
                        <td class="print-number cell-muted"><?php echo htmlspecialchars($discountLabel !== '' ? $discountLabel : '0,00 %', ENT_QUOTES, 'UTF-8'); ?></td>
                        <td class="print-number"><?php echo number_format((float)($item['unit_price'] ?? 0), 2, ',', '.') . ' €'; ?></td>
                        <td class="print-number"><?php echo $belongsToOutline ? '-' : (number_format((float)($item['total_price'] ?? 0), 2, ',', '.') . ' €'); ?></td>
                        <?php endif; ?>
                    <?php endif; ?>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    <?php
    return ob_get_clean();
}

function documentPrintRenderTotalsPaymentRow(string $docType, array $document, array $company, array $options): string
{
    if (!empty($options['hide_prices'])) {
        return '';
    }
    $docNumber = (string)($options['doc_number'] ?? '');
    $showPayment = !in_array($docType, ['credit_note', 'purchase_order', 'delivery_note', 'issue_slip', 'reminder'], true);
    $showQr = $showPayment && in_array($docType, ['invoice', 'offer'], true);
    $subtotal = (float)($document['subtotal'] ?? 0);
    $discount = (float)($document['discount_amount'] ?? 0);
    $discountPct = (float)($document['discount_percent'] ?? 0);
    if ($discountPct > 0.0005 && $discount <= 0.0005) {
        $discount = round($subtotal * ($discountPct / 100.0), 2);
    }

    ob_start();
    ?>
    <div class="totals-payment-row">
        <?php if ($showPayment): ?>
        <div class="payment-box">
            <div class="payment-with-qr">
                <?php if ($showQr): ?>
                    <img class="payment-qr" alt="Zahlungs-QR" src="<?php echo htmlspecialchars(documentPrintBuildQrUrl($company, $docNumber, (float)($document['total_amount'] ?? 0)), ENT_QUOTES, 'UTF-8'); ?>">
                <?php endif; ?>
                <div>
                    <strong>Zahlungsinformationen</strong>
                    Bank: <?php echo htmlspecialchars((string)($company['bank'] ?? '-'), ENT_QUOTES, 'UTF-8'); ?><br>
                    IBAN: <?php echo htmlspecialchars((string)($company['iban'] ?? '-'), ENT_QUOTES, 'UTF-8'); ?><br>
                    BIC: <?php echo htmlspecialchars((string)($company['bic'] ?? '-'), ENT_QUOTES, 'UTF-8'); ?><br>
                    Zweck: <strong style="color:#1f1f1f;"><?php echo htmlspecialchars($docNumber, ENT_QUOTES, 'UTF-8'); ?></strong>
                </div>
            </div>
        </div>
        <?php else: ?>
        <div></div>
        <?php endif; ?>
        <div class="print-totals pdf-like-totals">
            <table>
                <?php if ($discount > 0.005): ?>
                <tr><td>Zwischensumme:</td><td class="print-number"><?php echo number_format($subtotal, 2, ',', '.') . ' €'; ?></td></tr>
                <tr><td>Rabatt:</td><td class="print-number">-<?php echo number_format($discount, 2, ',', '.') . ' €'; ?></td></tr>
                <?php endif; ?>
                <tr><td>MwSt. <?php echo (int)($document['tax_rate'] ?? 20); ?>%:</td><td class="print-number"><?php echo number_format((float)($document['tax_amount'] ?? 0), 2, ',', '.') . ' €'; ?></td></tr>
                <tr class="line"><td><strong>Gesamtbetrag:</strong></td><td class="print-number"><strong><?php echo number_format((float)($document['total_amount'] ?? 0), 2, ',', '.') . ' €'; ?></strong></td></tr>
            </table>
        </div>
    </div>
    <?php
    return ob_get_clean();
}

function documentPrintRenderBaseShell(
    string $docType,
    array $document,
    array $company,
    array $options
): string {
    $docTitle = (string)($options['doc_title'] ?? '');
    $docSubline = (string)($options['doc_subline'] ?? '');
    $docNumber = (string)($options['doc_number'] ?? '');
    $docDate = documentPrintResolveDocDate($document, $options);
    $dueDate = documentPrintResolveDueDate($document, $options);
    $kundeLabel = ($docType === 'purchase_order') ? 'LIEFERANT' : 'KUNDE';
    $hideMetaProject = in_array($docType, ['purchase_order', 'issue_slip', 'reminder'], true);
    $deliveryBlock = documentPrintBuildDeliveryBlock($document);
    $customerNumber = trim((string)($document['customer_number'] ?? ''));
    if ($customerNumber === '' && !empty($document['customer_id'])) {
        $customerNumber = 'K-' . str_pad((string)$document['customer_id'], 5, '0', STR_PAD_LEFT);
    }
    $contact = documentPrintResolveCustomerContactFields($document, $docType);
    $bearbeiter = documentPrintResolveBearbeiter($document);
    $projectLabel = documentPrintResolveProjectLabel($document);
    $prefix = trim((string)Settings::getDocumentTextPrefix($docType));
    $logoWeb = !empty($company['logo']) ? '../../' . ltrim((string)$company['logo'], '/') : '';
    $logoExists = !empty($company['logo']) && file_exists(__DIR__ . '/../../' . ltrim((string)$company['logo'], '/'));

    ob_start();
    ?>
    <div class="pdf-head-top">
        <?php if ($logoExists): ?>
            <img src="<?php echo htmlspecialchars($logoWeb, ENT_QUOTES, 'UTF-8'); ?>" alt="Logo">
        <?php else: ?>
            <div style="font-size:14pt;font-weight:700;"><?php echo htmlspecialchars((string)($company['name'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></div>
        <?php endif; ?>
    </div>
    <hr class="pdf-head-line">

    <div class="pdf-address-grid">
        <div class="pdf-customer">
            <p class="kunde-label"><?php echo htmlspecialchars($kundeLabel, ENT_QUOTES, 'UTF-8'); ?></p>
            <?php if (!empty($document['company_name'])): ?>
                <p class="print-customer-company" style="font-weight:700;font-size:9.5pt;text-transform:uppercase;margin:0 0 1mm 0;">
                    <?php echo htmlspecialchars((string)$document['company_name'], ENT_QUOTES, 'UTF-8'); ?>
                </p>
            <?php endif; ?>
            <p style="margin:0;"><?php echo htmlspecialchars(person_format_display_name($document), ENT_QUOTES, 'UTF-8'); ?></p>
            <p style="margin:0;"><?php echo htmlspecialchars((string)($document['street'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></p>
            <p style="margin:0;"><?php echo htmlspecialchars(trim(($document['zip_code'] ?? $document['zip'] ?? '') . ' ' . ($document['city'] ?? '')), ENT_QUOTES, 'UTF-8'); ?></p>
        </div>
        <div class="pdf-company-wrap">
            <div class="pdf-company">
                <div class="name"><?php echo htmlspecialchars((string)($company['name'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></div>
                <?php if (!empty($company['street'])): ?><div><?php echo htmlspecialchars((string)$company['street'], ENT_QUOTES, 'UTF-8'); ?></div><?php endif; ?>
                <div><?php echo htmlspecialchars(trim((string)($company['zip'] ?? '') . ' ' . (string)($company['city'] ?? '')), ENT_QUOTES, 'UTF-8'); ?></div>
                <?php if (!empty($company['vat_id'])): ?><div>UID: <?php echo htmlspecialchars((string)$company['vat_id'], ENT_QUOTES, 'UTF-8'); ?></div><?php endif; ?>
                <?php if (!empty($company['email'])): ?><div>E-Mail: <?php echo htmlspecialchars((string)$company['email'], ENT_QUOTES, 'UTF-8'); ?></div><?php endif; ?>
                <?php if (!empty($company['website'])): ?><div>Web: <?php echo htmlspecialchars((string)$company['website'], ENT_QUOTES, 'UTF-8'); ?></div><?php endif; ?>
            </div>
            <div class="pdf-company-bar"></div>
        </div>
    </div>

    <?php if ($deliveryBlock !== ''): ?>
    <div class="delivery-block">
        <p class="kunde-label">LIEFERADRESSE</p>
        <?php foreach (preg_split('/\r\n|\r|\n/', $deliveryBlock) as $line): ?>
            <?php if (trim($line) !== ''): ?><p style="margin:0;"><?php echo htmlspecialchars(trim($line), ENT_QUOTES, 'UTF-8'); ?></p><?php endif; ?>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <h1 class="print-doc-title"><?php echo htmlspecialchars(mb_strtoupper($docTitle, 'UTF-8'), ENT_QUOTES, 'UTF-8'); ?></h1>
    <?php if ($docSubline !== ''): ?>
    <p class="print-doc-subline"><?php echo htmlspecialchars($docSubline, ENT_QUOTES, 'UTF-8'); ?></p>
    <?php endif; ?>

    <div class="pdf-meta-wrap">
        <div class="print-meta-grid ref-right-meta" style="max-width:90mm;">
            <div class="print-meta-row">
                <div class="print-meta-label">Belegnummer:</div>
                <div class="print-meta-value"><?php echo htmlspecialchars($docNumber, ENT_QUOTES, 'UTF-8'); ?></div>
            </div>
            <div class="print-meta-row">
                <div class="print-meta-label">Belegdatum:</div>
                <div class="print-meta-value"><?php echo htmlspecialchars($docDate, ENT_QUOTES, 'UTF-8'); ?></div>
            </div>
            <?php if (!$hideMetaProject): ?>
            <div class="print-meta-row">
                <div class="print-meta-label">Projekt:</div>
                <div class="print-meta-value"><?php echo htmlspecialchars($projectLabel !== '' ? $projectLabel : '-', ENT_QUOTES, 'UTF-8'); ?></div>
            </div>
            <?php endif; ?>
            <?php if ($docType === 'invoice'): ?>
            <div class="print-meta-row">
                <div class="print-meta-label">Leistungszeitraum:</div>
                <div class="print-meta-value">
                    <?php
                    $perf = '';
                    if (!empty($document['service_period_from'])) {
                        $perf = date('d.m.Y', strtotime((string)$document['service_period_from']));
                        if (!empty($document['service_period_to'])) {
                            $perf .= ' - ' . date('d.m.Y', strtotime((string)$document['service_period_to']));
                        }
                    }
                    echo htmlspecialchars($perf !== '' ? $perf : '-', ENT_QUOTES, 'UTF-8');
                    ?>
                </div>
            </div>
            <?php endif; ?>
            <div class="print-meta-row">
                <div class="print-meta-label">Kundennummer:</div>
                <div class="print-meta-value"><?php echo htmlspecialchars($customerNumber !== '' ? $customerNumber : '-', ENT_QUOTES, 'UTF-8'); ?></div>
            </div>
            <div class="print-meta-row">
                <div class="print-meta-label">Kundentelefonnr.:</div>
                <div class="print-meta-value"><?php echo htmlspecialchars($contact['phone'] !== '' ? $contact['phone'] : '-', ENT_QUOTES, 'UTF-8'); ?></div>
            </div>
            <div class="print-meta-row">
                <div class="print-meta-label">Kunden Email:</div>
                <div class="print-meta-value"><?php echo htmlspecialchars($contact['email'] !== '' ? $contact['email'] : '-', ENT_QUOTES, 'UTF-8'); ?></div>
            </div>
            <div class="print-meta-row">
                <div class="print-meta-label">Kunden UID-Nr.:</div>
                <div class="print-meta-value"><?php echo htmlspecialchars($contact['vat_id'] !== '' ? $contact['vat_id'] : '-', ENT_QUOTES, 'UTF-8'); ?></div>
            </div>
            <div class="print-meta-row">
                <div class="print-meta-label">Bearbeiter:</div>
                <div class="print-meta-value"><?php echo htmlspecialchars($bearbeiter, ENT_QUOTES, 'UTF-8'); ?></div>
            </div>
            <div class="print-meta-row meta-due-highlight">
                <div class="print-meta-label">Zahlbar bis:</div>
                <div class="print-meta-value"><?php echo htmlspecialchars($dueDate, ENT_QUOTES, 'UTF-8'); ?></div>
            </div>
        </div>
    </div>

    <?php if ($prefix !== ''): ?>
        <div class="print-notes" style="margin-top:3mm;font-size:8pt;color:#505050;"><?php echo nl2br(htmlspecialchars($prefix, ENT_QUOTES, 'UTF-8')); ?></div>
    <?php endif; ?>
    <?php
    return ob_get_clean();
}

function documentPrintRenderBody(string $docType, array $document, array $items, array $company, array $options = []): string
{
    $layoutInfo = resolveActiveDocumentLayout($docType);
    $layout = $layoutInfo['layout'];
    $layoutContext = documentPrintBuildLayoutContext($docType, $document, $company, $options);
    $hidePrices = !empty($options['hide_prices']);
    $skipFlowTable = false;
    $skipFlowTotals = !empty($layoutInfo['has_formula_totals']);
    $skipFlowPaymentTerms = $layoutInfo['template_mode'] && $layoutInfo['has_payment_terms_el'];
    $skipFlowFooter = $layoutInfo['template_mode'] && $layoutInfo['has_footer_anchor'];

    ob_start();
    ?>
    <div class="layout-print-canvas ref-doc-shell" style="position:relative;min-height:297mm;">
    <?php if ($layoutInfo['template_mode']): ?>
        <?php
        $skipFields = ['doc_number'];
        if (function_exists('printLayoutFlowAfterItemsFields')) {
            $skipFields = array_merge($skipFields, printLayoutFlowAfterItemsFields());
        }
        echo renderPrintLayoutElements($layout, $layoutContext, $skipFields);
        ?>
    <?php else: ?>
        <?php echo documentPrintRenderBaseShell($docType, $document, $company, $options); ?>
    <?php endif; ?>

    <?php if (!empty($options['description'])): ?>
        <div class="print-notes">
            <strong>Leistungsbeschreibung:</strong><br>
            <?php echo documentPrintSanitizeRichText($options['description']); ?>
        </div>
    <?php endif; ?>

    <?php if (!$skipFlowTable && !empty($items)): ?>
        <?php echo documentPrintRenderItemsTable($items, $hidePrices); ?>
    <?php endif; ?>

    <?php echo (string)($options['append_after_items_html'] ?? ''); ?>

    <?php if (!$skipFlowTotals): ?>
        <?php echo documentPrintRenderTotalsPaymentRow($docType, $document, $company, $options); ?>
    <?php endif; ?>

    <?php if (!empty($options['notes'])): ?>
        <div class="print-notes">
            <strong>Bemerkungen:</strong><br>
            <?php echo nl2br(htmlspecialchars((string)$options['notes'], ENT_QUOTES, 'UTF-8')); ?>
        </div>
    <?php endif; ?>

    <?php if (!empty($options['extra_notes_html'])): ?>
        <?php echo (string)$options['extra_notes_html']; ?>
    <?php endif; ?>

    <?php
    $paymentTerms = (string)($layoutContext['payment_terms'] ?? '');
    if (!$skipFlowPaymentTerms && $paymentTerms !== ''): ?>
        <div class="print-notes" style="margin-top:4mm;font-style:italic;"><?php echo nl2br(htmlspecialchars($paymentTerms, ENT_QUOTES, 'UTF-8')); ?></div>
    <?php endif; ?>

    <?php if (!empty($options['zero_tax_notice']) && (float)($document['tax_rate'] ?? 0) == 0): ?>
        <div class="print-notes" style="font-style:italic;color:#666;"><?php echo htmlspecialchars((string)$options['zero_tax_notice'], ENT_QUOTES, 'UTF-8'); ?></div>
    <?php endif; ?>

    <?php if (!$skipFlowFooter): ?>
        <?php [$footerLine1, $footerLine2] = layoutEditorBuildCompanyFooterLines($company); ?>
        <div class="print-footer-meta" style="margin-top:12mm;padding-top:3mm;border-top:1px solid #ddd;font-size:7pt;color:#666;">
            <?php echo htmlspecialchars($footerLine1, ENT_QUOTES, 'UTF-8'); ?><br>
            <?php echo htmlspecialchars($footerLine2, ENT_QUOTES, 'UTF-8'); ?>
        </div>
    <?php endif; ?>
    </div>
    <?php
    return ob_get_clean();
}

function documentPrintRenderHtmlPage(string $pageTitle, string $bodyHtml, string $pdfUrl): void
{
    ?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8'); ?></title>
    <style>
        <?php echo printMasterLayoutStyles(); ?>
        <?php echo printPdfLikeDocumentStyles(); ?>
        body { font-size: 10pt; line-height: 1.4; color: #333; }
    </style>
</head>
<body>
    <div class="no-print">
        <button type="button" class="<?php echo ui_action_btn_class('print', false); ?>" onclick="window.print()"><?php echo ui_action_btn('print'); ?></button>
        <button type="button" class="<?php echo ui_action_btn_class('pdf', false); ?>" onclick="window.open('<?php echo htmlspecialchars($pdfUrl, ENT_QUOTES, 'UTF-8'); ?>','_blank')"><?php echo ui_action_btn('pdf'); ?></button>
        <button type="button" onclick="window.close()">Schließen</button>
    </div>
    <div class="pdf24_02">
        <div class="print-page-inner">
            <?php echo $bodyHtml; ?>
        </div>
    </div>
</body>
</html>
    <?php
}
