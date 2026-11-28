<?php
/**
 * WYSIWYG-Vorschau für den Beleglayout-Editor (identische HTML-Struktur wie Druck/PDF)
 */

require_once __DIR__ . '/layout_base.helper.php';
require_once __DIR__ . '/../documents/print_master_layout.php';
require_once __DIR__ . '/../documents/print_layout_helper.php';
require_once __DIR__ . '/../settings/settings.class.php';

function layoutEditorGetSampleDocument($docType) {
    $titleMap = Settings::getDocumentLayoutTypes();
    $docLabel = mb_strtoupper((string)($titleMap[$docType] ?? strtoupper((string)$docType)), 'UTF-8');
    $docNumbers = [
        'offer' => 'AN-2026-0009',
        'order' => 'AU-2026-0013',
        'invoice' => 'RE-2026-0042',
        'reminder' => 'MA-2026-0003',
        'delivery_note' => 'LS-2026-0011',
        'credit_note' => 'GS-2026-0004',
        'purchase_order' => 'BE-2026-0007',
        'issue_slip' => 'AF-2026-0002',
    ];
    $docNumber = $docNumbers[$docType] ?? 'BE-2026-0042';

    return [
        'doc_type' => (string)$docType,
        'doc_label' => $docLabel,
        'doc_number' => $docNumber,
        'doc_subline' => ($docType === 'invoice') ? 'zu Auftrag AU-2026-0013' : '',
        'doc_date' => '03.07.2026',
        'due_date' => '17.07.2026',
        'project' => 'Musterprojekt Poolanlage',
        'customer_number' => 'K-00123',
        'customer_phone' => '+43 1 234567',
        'customer_email' => 'kunde@example.at',
        'customer_vat' => 'ATU12345678',
        'bearbeiter' => 'Max Mustermann',
        'service_period' => '01.06.2026 - 30.06.2026',
        'company_name' => 'MUSTER GMBH',
        'first_name' => 'Max',
        'last_name' => 'Mustermann',
        'street' => 'Musterstraße 1',
        'zip_code' => '1010',
        'city' => 'Wien',
        'delivery_street' => 'Lagerstraße 9',
        'delivery_zip' => '4020',
        'delivery_city' => 'Linz',
        'description' => '',
        'notes' => '',
        'tax_rate' => 20,
        'subtotal' => 1818.50,
        'discount_amount' => 0,
        'tax_amount' => 363.70,
        'total_amount' => 2182.20,
        'items' => [
            ['pos' => '1', 'description' => "Marmorfliese Carrara\n60×60 cm, poliert", 'quantity' => 18, 'unit' => 'm²', 'discount' => '0,00 %', 'unit_price' => 69.90, 'total_price' => 1258.20, 'type' => 'normal'],
            ['pos' => '2', 'description' => 'Verlegung inkl. Kleber', 'quantity' => 18, 'unit' => 'm²', 'discount' => '0,00 %', 'unit_price' => 45.00, 'total_price' => 810.00, 'type' => 'normal'],
            ['pos' => '3', 'description' => 'Silikonfugen', 'quantity' => 12, 'unit' => 'lfm', 'discount' => '0,00 %', 'unit_price' => 9.50, 'total_price' => 114.00, 'type' => 'normal'],
        ],
    ];
}

function layoutEditorPreviewExtraStyles() {
    return <<<CSS
.layout-editor-preview { background:#e8eaed; padding:16px; min-height:100%; }
.layout-editor-sheet {
    width:210mm; min-height:297mm; margin:0 auto; background:#fff;
    box-shadow:0 8px 32px rgba(0,0,0,.12); position:relative; overflow:hidden;
}
.layout-editor-sheet .print-page-inner { min-height:297mm; }
.layout-print-canvas { min-height:297mm; }
.layout-pdf-brand-ribbon { pointer-events:none; }
.layout-editor-page2-hint {
    position:absolute; right:8mm; bottom:2mm; font-size:7pt; color:#94a3b8; z-index:5;
}
.pdf-head-top { text-align:center; margin-bottom:10mm; padding-top:2mm; }
.pdf-head-top img { max-height:24mm; max-width:58mm; }
.pdf-head-line { border:none; border-top:1px solid #e6e6e6; margin:0 0 8mm 0; }
.pdf-doc-type { display:inline-block; margin-top:2mm; background:#303030; color:#fff; border-radius:2mm; padding:1.2mm 4mm; letter-spacing:.08em; font-weight:700; font-size:9pt; }
.pdf-address-grid { display:flex; justify-content:space-between; align-items:flex-start; gap:10mm; margin-bottom:8mm; }
.pdf-customer { width:58%; }
.pdf-customer .kunde-label { font-size:8pt; font-weight:700; color:#969696; text-transform:uppercase; margin:0 0 2mm 0; letter-spacing:.04em; }
.pdf-company-wrap { width:34%; display:flex; justify-content:flex-end; align-items:stretch; gap:2mm; }
.pdf-company { text-align:right; color:#505050; font-size:8pt; line-height:1.35; }
.pdf-company .name { color:#1e1e1e; font-size:10pt; font-weight:700; margin-bottom:1mm; }
.pdf-company-bar { width:1.4mm; background:#d2d2d2; flex-shrink:0; }
.pdf-meta-wrap { display:flex; justify-content:flex-end; margin-bottom:6mm; }
.delivery-block { margin-top:5mm; margin-bottom:6mm; font-size:9pt; }
.delivery-block .kunde-label { font-size:8pt; font-weight:700; color:#969696; text-transform:uppercase; margin:0 0 2mm 0; }
.payment-box { width:90mm; background:#f5f5f5; border-radius:3mm; padding:4mm 5mm; font-size:8pt; line-height:1.45; margin-top:6mm; }
.payment-box strong { font-size:9pt; display:block; margin-bottom:2mm; }
.payment-with-qr { display:flex; gap:4mm; align-items:flex-start; }
.payment-qr { width:22mm; height:22mm; border:1px solid #ccc; background:repeating-linear-gradient(45deg,#222 0,#222 2px,#fff 2px,#fff 4px); flex-shrink:0; }
.pdf-like-items thead th { background:#f0f0f0; color:#232323; font-weight:700; letter-spacing:.04em; text-transform:uppercase; }
.pdf-like-items tbody td { border-bottom:1px solid #d2d2d2; }
.pdf-like-totals table { border-collapse:collapse; width:100%; }
.pdf-like-totals td { padding:1.4mm 0; font-size:8.5pt; }
.pdf-like-totals tr.line td { border-top:1px solid #232323; padding-top:2.2mm; font-weight:700; font-size:10pt; }
.totals-payment-row { display:flex; justify-content:space-between; align-items:flex-start; gap:8mm; margin-top:6mm; }
.totals-payment-row .print-totals { width:80mm; margin:0; }
.layout-editor-overlay-layer { position:absolute; left:0; top:0; right:0; bottom:0; pointer-events:none; z-index:20; }
.layout-editor-overlay-el {
    position:absolute; border:2px solid #3b82f6; background:rgba(59,130,246,.08);
    border-radius:3px; pointer-events:auto; cursor:move; box-sizing:border-box;
}
.layout-editor-overlay-el.active { border-color:#1d4ed8; background:rgba(29,78,216,.14); box-shadow:0 0 0 2px rgba(59,130,246,.25); }
.layout-editor-overlay-el .ovl-label {
    position:absolute; top:-18px; left:0; font-size:9px; font-weight:700; color:#1d4ed8;
    background:#fff; padding:1px 5px; border-radius:3px; white-space:nowrap;
}
.layout-editor-overlay-el.locked { border-style:dotted; border-color:#94a3b8; background:rgba(148,163,184,.1); cursor:default; }
.layout-editor-mode-edit .layout-editor-sheet { outline:2px dashed #93c5fd; outline-offset:4px; }
.layout-editor-mode-edit .layout-print-canvas > div[style*="position:absolute"],
.layout-editor-mode-edit .layout-print-canvas > img[style*="position:absolute"] { pointer-events:none; }
CSS;
}

function layoutEditorIsProductionBaseLayout(?array $layout) {
    return is_array($layout) && (($layout['meta']['kind'] ?? '') === 'production_base');
}

function layoutEditorLayoutHasPaymentTerms(?array $layout) {
    return (bool)printLayoutElementByField($layout, 'payment_terms');
}

function layoutEditorFilterPreviewElements(?array $layout, array $options = []) {
    if (!is_array($layout)) {
        return [];
    }
    $scenario = (string)($options['scenario'] ?? 'standard');
    $simulatePage2 = in_array($scenario, ['many_items', 'page2'], true);
    $elements = (array)($layout['elements'] ?? []);
    return array_values(array_filter($elements, static function ($el) use ($simulatePage2) {
        $pageMin = (int)($el['pageMin'] ?? 1);
        if ($pageMin > 1 && !$simulatePage2) {
            return false;
        }
        return true;
    }));
}

function layoutEditorApplyPreviewPageLabels(?array $layout, array $options = []) {
    if (!is_array($layout)) {
        return $layout;
    }
    $scenario = (string)($options['scenario'] ?? 'standard');
    $simulatePage2 = in_array($scenario, ['many_items', 'page2'], true);
    if (!$simulatePage2) {
        return $layout;
    }
    $layout = json_decode(json_encode($layout), true);
    foreach ((array)($layout['elements'] ?? []) as &$el) {
        if (($el['type'] ?? '') === 'page_number') {
            $el['text'] = 'Seite 2 von 2';
        }
    }
    unset($el);
    return $layout;
}

function layoutEditorLayoutHasAnchor(?array $layout, $anchor) {
    if (!is_array($layout)) {
        return false;
    }
    foreach ((array)($layout['elements'] ?? []) as $el) {
        if ((string)($el['anchor'] ?? '') === (string)$anchor) {
            return true;
        }
    }
    return false;
}

function layoutEditorShouldUseTemplateShell(?array $layout, array $options = []) {
    if (!is_array($layout) || empty($layout['elements'])) {
        return false;
    }
    if (!empty($options['editor_mode']) || !empty($options['pdf_style'])) {
        return true;
    }
    if (layoutEditorIsProductionBaseLayout($layout)) {
        return false;
    }
    return true;
}

function layoutEditorElementStylePct(?array $el, ?array $layout, bool $autoHeight = false) {
    if (!$el || !$layout) {
        return '';
    }
    $pageW = max(1.0, (float)($layout['page']['width'] ?? 820));
    $pageH = max(1.0, (float)($layout['page']['height'] ?? 1160));
    $x = ((float)($el['x'] ?? 0) / $pageW) * 100.0;
    $y = ((float)($el['y'] ?? 0) / $pageH) * 100.0;
    $w = ((float)($el['w'] ?? 200) / $pageW) * 100.0;
    $style = 'position:absolute;left:' . round($x, 3) . '%;top:' . round($y, 3) . '%;width:' . round($w, 3) . '%;box-sizing:border-box;';
    if (!$autoHeight) {
        $h = max(3.0, ((float)($el['h'] ?? 30) / $pageH) * 100.0);
        $style .= 'min-height:' . round($h, 3) . '%;';
    }
    return $style;
}

function layoutEditorRenderPositionedItemsTable(?array $layout, array $sample) {
    $el = printLayoutElementByField($layout, 'items_table');
    if (!$el || !$layout) {
        return '';
    }
    $style = layoutEditorElementStylePct($el, $layout);
    ob_start();
    ?>
    <div class="layout-editor-items-slot" style="<?php echo $style; ?>">
        <table class="print-items-table pdf-like-items" style="width:100%;margin:0;">
            <thead>
                <tr>
                    <th style="width:7%;">POS</th>
                    <th style="width:42%;">BEZEICHNUNG</th>
                    <th style="width:10%;" class="print-number">MENGE</th>
                    <th style="width:8%;" class="print-number">EINH.</th>
                    <th style="width:10%;" class="print-number">RABATT</th>
                    <th style="width:11%;" class="print-number">E-PREIS</th>
                    <th style="width:12%;" class="print-number">GESAMT</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($sample['items'] as $item): ?>
                <tr>
                    <td><?php echo htmlspecialchars((string)$item['pos'], ENT_QUOTES, 'UTF-8'); ?></td>
                    <td><?php echo nl2br(htmlspecialchars((string)$item['description'], ENT_QUOTES, 'UTF-8')); ?></td>
                    <td class="print-number"><?php echo number_format((float)$item['quantity'], 2, ',', '.'); ?></td>
                    <td class="print-number"><?php echo htmlspecialchars((string)$item['unit'], ENT_QUOTES, 'UTF-8'); ?></td>
                    <td class="print-number" style="color:#6a6a6a;"><?php echo htmlspecialchars((string)$item['discount'], ENT_QUOTES, 'UTF-8'); ?></td>
                    <td class="print-number"><?php echo number_format((float)$item['unit_price'], 2, ',', '.'); ?> €</td>
                    <td class="print-number"><?php echo number_format((float)$item['total_price'], 2, ',', '.'); ?> €</td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php
    return ob_get_clean();
}

function layoutEditorBuildLayoutContext($docType, array $sample) {
    return [
        'doc_number' => (string)$sample['doc_number'],
        'doc_title' => (string)$sample['doc_label'],
        'doc_subline' => (string)$sample['doc_subline'],
        'customer_block' => trim(
            $sample['company_name'] . "\n"
            . trim($sample['first_name'] . ' ' . $sample['last_name']) . "\n"
            . $sample['street'] . "\n"
            . trim($sample['zip_code'] . ' ' . $sample['city'])
        ),
        'subtotal_raw' => (float)$sample['subtotal'],
        'tax_raw' => (float)$sample['tax_amount'],
        'tax_rate' => (int)$sample['tax_rate'],
        'discount_raw' => (float)$sample['discount_amount'],
        'total_raw' => (float)$sample['total_amount'],
        'payment_terms' => trim((string)Settings::getPaymentTermsDisplayTextForDocument(null)),
        'company_iban' => (string)(Settings::getCompanyData()['iban'] ?? ''),
        'company_logo' => (string)(Settings::getCompanyData()['logo'] ?? ''),
    ];
}

function renderLayoutEditorPreview($docType, ?array $layout = null, array $options = []) {
    $layout = is_array($layout) ? $layout : defaultBaseLayout($docType);
    $layout = layoutEditorApplyPreviewPageLabels($layout, $options);
    $embedStyles = !array_key_exists('embed_styles', $options) || !empty($options['embed_styles']);
    $editorMode = !array_key_exists('editor_mode', $options) || !empty($options['editor_mode']);
    $pdfStyle = !array_key_exists('pdf_style', $options) ? $editorMode : !empty($options['pdf_style']);
    $scenario = (string)($options['scenario'] ?? 'standard');
    $previewOptions = array_merge($options, ['editor_mode' => $editorMode, 'pdf_style' => $pdfStyle, 'scenario' => $scenario]);
    $company = Settings::getCompanyData();
    $sample = layoutEditorGetSampleDocument($docType);
    if ($scenario === 'many_items') {
        $extraItems = [];
        for ($i = 4; $i <= 18; $i++) {
            $extraItems[] = [
                'pos' => (string)$i,
                'description' => 'Zusatzposition ' . $i,
                'quantity' => 1,
                'unit' => 'Stk',
                'discount' => '0,00 %',
                'unit_price' => 10.00,
                'total_price' => 10.00,
                'type' => 'normal',
            ];
        }
        $sample['items'] = array_merge($sample['items'], $extraItems);
    }
    $useTemplateShell = layoutEditorShouldUseTemplateShell($layout, $previewOptions);
    $useBaseShell = !$useTemplateShell;
    $hasFooterAnchor = layoutEditorLayoutHasAnchor($layout, 'footer');
    $hasPaymentTermsEl = layoutEditorLayoutHasPaymentTerms($layout);
    $skipFlowTable = false;
    $skipFlowTotalsRow = false;
    $skipFlowFooter = $useTemplateShell && $hasFooterAnchor;
    $skipFlowPaymentTerms = false;
    $layoutContext = layoutEditorBuildLayoutContext($docType, $sample);
    $previewElements = layoutEditorFilterPreviewElements($layout, $previewOptions);
    $previewLayout = $layout;
    $previewLayout['elements'] = $previewElements;
    $logoWeb = !empty($company['logo']) ? '../../' . ltrim((string)$company['logo'], '/') : '';
    $logoExists = !empty($company['logo']) && file_exists(__DIR__ . '/../../' . ltrim((string)$company['logo'], '/'));
    $prefix = trim((string)Settings::getDocumentTextPrefix($docType));
    $showPayment = !in_array($docType, ['credit_note', 'purchase_order', 'delivery_note', 'issue_slip', 'reminder'], true);
    $showQr = $showPayment && in_array($docType, ['invoice', 'offer'], true);
    $hideMetaProject = in_array($docType, ['purchase_order', 'issue_slip', 'reminder'], true);
    $kundeLabel = ($docType === 'purchase_order') ? 'LIEFERANT' : 'KUNDE';
    $hasDelivery = trim($sample['delivery_street'] . $sample['delivery_city']) !== '';
    $paymentTerms = Settings::getPaymentTermsDisplayTextForDocument(null);
    $zeroTaxNotice = Settings::getZeroTaxNotice();

    ob_start();
    if ($embedStyles) {
        echo '<style class="layout-editor-preview-styles">' . renderLayoutEditorPreviewStyles() . '</style>';
    }
    ?>
<div class="layout-editor-preview">
<div class="layout-editor-sheet" id="layoutEditorSheet">
<div class="print-page-inner">
<div class="layout-print-canvas ref-doc-shell" style="position:relative;min-height:297mm;">
<?php if ($useTemplateShell): ?>
    <?php
    $skipFields = ['doc_number'];
    if (function_exists('printLayoutFlowAfterItemsFields')) {
        $skipFields = array_merge($skipFields, printLayoutFlowAfterItemsFields());
    } else {
        $skipFields = array_merge($skipFields, ['items_table', 'items_header', 'totals', 'payment_terms']);
    }
    echo renderPrintLayoutElements($previewLayout, $layoutContext, $skipFields);
    if (in_array($scenario, ['many_items', 'page2'], true)) {
        echo '<div class="layout-editor-page2-hint">Vorschau: Fußbereich ab Seite 2 (mit Ribbon)</div>';
    }
    ?>
<?php elseif ($useBaseShell): ?>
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
            <p class="print-customer-company" style="font-weight:700;font-size:9.5pt;text-transform:uppercase;margin:0 0 1mm 0;">
                <?php echo htmlspecialchars($sample['company_name'], ENT_QUOTES, 'UTF-8'); ?>
            </p>
            <p style="margin:0;"><?php echo htmlspecialchars(trim($sample['first_name'] . ' ' . $sample['last_name']), ENT_QUOTES, 'UTF-8'); ?></p>
            <p style="margin:0;"><?php echo htmlspecialchars($sample['street'], ENT_QUOTES, 'UTF-8'); ?></p>
            <p style="margin:0;"><?php echo htmlspecialchars($sample['zip_code'] . ' ' . $sample['city'], ENT_QUOTES, 'UTF-8'); ?></p>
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

    <?php if ($hasDelivery): ?>
    <div class="delivery-block">
        <p class="kunde-label">LIEFERADRESSE</p>
        <p style="margin:0;"><?php echo htmlspecialchars($sample['delivery_street'], ENT_QUOTES, 'UTF-8'); ?></p>
        <p style="margin:0;"><?php echo htmlspecialchars($sample['delivery_zip'] . ' ' . $sample['delivery_city'], ENT_QUOTES, 'UTF-8'); ?></p>
    </div>
    <?php endif; ?>

    <h1 class="print-doc-title"><?php echo htmlspecialchars($sample['doc_label'], ENT_QUOTES, 'UTF-8'); ?></h1>
    <?php if ($sample['doc_subline'] !== ''): ?>
        <div class="print-doc-subline"><?php echo htmlspecialchars($sample['doc_subline'], ENT_QUOTES, 'UTF-8'); ?></div>
    <?php endif; ?>

    <div class="pdf-meta-wrap">
        <div class="print-meta-grid ref-right-meta" style="max-width:90mm;">
            <div class="print-meta-row">
                <div class="print-meta-label">Belegnummer:</div>
                <div class="print-meta-value"><?php echo htmlspecialchars($sample['doc_number'], ENT_QUOTES, 'UTF-8'); ?></div>
            </div>
            <div class="print-meta-row">
                <div class="print-meta-label">Belegdatum:</div>
                <div class="print-meta-value"><?php echo htmlspecialchars($sample['doc_date'], ENT_QUOTES, 'UTF-8'); ?></div>
            </div>
            <?php if (!$hideMetaProject): ?>
            <div class="print-meta-row">
                <div class="print-meta-label">Projekt:</div>
                <div class="print-meta-value"><?php echo htmlspecialchars($sample['project'], ENT_QUOTES, 'UTF-8'); ?></div>
            </div>
            <?php endif; ?>
            <?php if ($docType === 'invoice'): ?>
            <div class="print-meta-row">
                <div class="print-meta-label">Leistungszeitraum:</div>
                <div class="print-meta-value"><?php echo htmlspecialchars($sample['service_period'], ENT_QUOTES, 'UTF-8'); ?></div>
            </div>
            <?php endif; ?>
            <div class="print-meta-row">
                <div class="print-meta-label">Kundennummer:</div>
                <div class="print-meta-value"><?php echo htmlspecialchars($sample['customer_number'], ENT_QUOTES, 'UTF-8'); ?></div>
            </div>
            <div class="print-meta-row">
                <div class="print-meta-label">Kundentelefonnr.:</div>
                <div class="print-meta-value"><?php echo htmlspecialchars($sample['customer_phone'], ENT_QUOTES, 'UTF-8'); ?></div>
            </div>
            <div class="print-meta-row">
                <div class="print-meta-label">Kunden Email:</div>
                <div class="print-meta-value"><?php echo htmlspecialchars($sample['customer_email'], ENT_QUOTES, 'UTF-8'); ?></div>
            </div>
            <div class="print-meta-row">
                <div class="print-meta-label">Kunden UID-Nr.:</div>
                <div class="print-meta-value"><?php echo htmlspecialchars($sample['customer_vat'], ENT_QUOTES, 'UTF-8'); ?></div>
            </div>
            <div class="print-meta-row">
                <div class="print-meta-label">Bearbeiter:</div>
                <div class="print-meta-value"><?php echo htmlspecialchars($sample['bearbeiter'], ENT_QUOTES, 'UTF-8'); ?></div>
            </div>
            <div class="print-meta-row" style="background:#f5f5f5;padding:1.5mm 2mm;border-radius:1mm;">
                <div class="print-meta-label" style="font-weight:700;color:#1e1e1e;">Zahlbar bis:</div>
                <div class="print-meta-value"><?php echo htmlspecialchars($sample['due_date'], ENT_QUOTES, 'UTF-8'); ?></div>
            </div>
        </div>
    </div>

    <?php if ($prefix !== ''): ?>
        <div class="print-notes" style="margin-top:3mm;font-size:8pt;color:#505050;"><?php echo nl2br(htmlspecialchars($prefix, ENT_QUOTES, 'UTF-8')); ?></div>
    <?php endif; ?>
<?php endif; ?>

    <?php if (!$skipFlowTable): ?>
    <table class="print-items-table pdf-like-items" style="margin-top:5mm;">
        <thead>
            <tr>
                <th style="width:7%;">POS</th>
                <th style="width:42%;">BEZEICHNUNG</th>
                <th style="width:10%;" class="print-number">MENGE</th>
                <th style="width:8%;" class="print-number">EINH.</th>
                <th style="width:10%;" class="print-number">RABATT</th>
                <th style="width:11%;" class="print-number">E-PREIS</th>
                <th style="width:12%;" class="print-number">GESAMT</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($sample['items'] as $item): ?>
            <tr>
                <td><?php echo htmlspecialchars((string)$item['pos'], ENT_QUOTES, 'UTF-8'); ?></td>
                <td><?php echo nl2br(htmlspecialchars((string)$item['description'], ENT_QUOTES, 'UTF-8')); ?></td>
                <td class="print-number"><?php echo number_format((float)$item['quantity'], 2, ',', '.'); ?></td>
                <td class="print-number"><?php echo htmlspecialchars((string)$item['unit'], ENT_QUOTES, 'UTF-8'); ?></td>
                <td class="print-number" style="color:#6a6a6a;"><?php echo htmlspecialchars((string)$item['discount'], ENT_QUOTES, 'UTF-8'); ?></td>
                <td class="print-number"><?php echo number_format((float)$item['unit_price'], 2, ',', '.'); ?> €</td>
                <td class="print-number"><?php echo number_format((float)$item['total_price'], 2, ',', '.'); ?> €</td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>

    <?php if (!$skipFlowTotalsRow): ?>
    <div class="totals-payment-row">
        <?php if ($showPayment): ?>
        <div class="payment-box">
            <div class="payment-with-qr">
                <?php if ($showQr): ?>
                    <div class="payment-qr" title="Zahlungs-QR"></div>
                <?php endif; ?>
                <div>
                    <strong>Zahlungsinformationen</strong>
                    Bank: <?php echo htmlspecialchars((string)($company['bank'] ?? '-'), ENT_QUOTES, 'UTF-8'); ?><br>
                    IBAN: <?php echo htmlspecialchars((string)($company['iban'] ?? '-'), ENT_QUOTES, 'UTF-8'); ?><br>
                    BIC: <?php echo htmlspecialchars((string)($company['bic'] ?? '-'), ENT_QUOTES, 'UTF-8'); ?><br>
                    Zweck: <strong style="color:#1f1f1f;"><?php echo htmlspecialchars($sample['doc_number'], ENT_QUOTES, 'UTF-8'); ?></strong>
                </div>
            </div>
        </div>
        <?php else: ?>
        <div></div>
        <?php endif; ?>
        <div class="print-totals pdf-like-totals">
            <table>
                <tr><td>Zwischensumme:</td><td class="print-number"><?php echo number_format((float)$sample['subtotal'], 2, ',', '.'); ?> €</td></tr>
                <?php if ((float)$sample['discount_amount'] > 0): ?>
                <tr><td>Rabatt:</td><td class="print-number">-<?php echo number_format((float)$sample['discount_amount'], 2, ',', '.'); ?> €</td></tr>
                <?php endif; ?>
                <tr><td>MwSt. <?php echo (int)$sample['tax_rate']; ?>%:</td><td class="print-number"><?php echo number_format((float)$sample['tax_amount'], 2, ',', '.'); ?> €</td></tr>
                <tr class="line"><td><strong>Gesamtbetrag:</strong></td><td class="print-number"><strong><?php echo number_format((float)$sample['total_amount'], 2, ',', '.'); ?> €</strong></td></tr>
            </table>
        </div>
    </div>
    <?php endif; ?>

    <?php if (!$skipFlowPaymentTerms && $paymentTerms !== ''): ?>
        <div class="print-notes" style="margin-top:4mm;font-style:italic;"><?php echo nl2br(htmlspecialchars($paymentTerms, ENT_QUOTES, 'UTF-8')); ?></div>
    <?php endif; ?>

    <?php if (!$skipFlowFooter): ?>
    <div class="print-footer-meta" style="margin-top:12mm;padding-top:3mm;border-top:1px solid #ddd;font-size:7pt;color:#666;">
        <?php
        $footerParts = array_filter([
            trim((string)($company['name'] ?? '')),
            trim((string)($company['street'] ?? '')),
            trim(trim((string)($company['zip'] ?? '')) . ' ' . trim((string)($company['city'] ?? ''))),
        ]);
        echo htmlspecialchars(implode(' | ', $footerParts), ENT_QUOTES, 'UTF-8');
        ?>
        <br>
        <?php if (!empty($company['bank']) || !empty($company['iban'])): ?>
            Bank: <?php echo htmlspecialchars((string)($company['bank'] ?? '-'), ENT_QUOTES, 'UTF-8'); ?>
            | IBAN: <?php echo htmlspecialchars((string)($company['iban'] ?? '-'), ENT_QUOTES, 'UTF-8'); ?>
            <?php if (!empty($company['bic'])): ?> | BIC: <?php echo htmlspecialchars((string)$company['bic'], ENT_QUOTES, 'UTF-8'); ?><?php endif; ?>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <div class="layout-editor-overlay-layer" id="layoutEditorOverlay"></div>
</div>
</div>
</div>
</div>
    <?php
    return ob_get_clean();
}

function renderLayoutEditorPreviewStyles() {
    return printMasterLayoutStyles() . layoutEditorPreviewExtraStyles();
}
