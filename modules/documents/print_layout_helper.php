<?php
/**
 * Hilfsfunktionen für HTML-Drucklayouts (Template-Editor)
 */

require_once __DIR__ . '/../settings/settings.class.php';

function printLayoutNormalizeFontFamily($font) {
    $f = strtolower(trim((string)$font));
    if ($f === '' || $f === 'arial' || $f === 'arial black' || $f === 'sans-serif') {
        return 'Arial';
    }
    if ($f === 'helvetica') {
        return 'Helvetica';
    }
    if ($f === 'times new roman' || $f === 'times') {
        return '"Times New Roman"';
    }
    if ($f === 'courier new' || $f === 'courier') {
        return '"Courier New"';
    }
    return $font;
}

function isCustomDocumentLayoutActive($docType) {
    return strpos((string)Settings::getDocumentLayoutSelection($docType), 'tpl:') === 0;
}

function layoutTemplateHasElementType($layout, $type) {
    if (!$layout) {
        return false;
    }
    foreach ((array)($layout['elements'] ?? []) as $el) {
        if ((string)($el['type'] ?? '') === (string)$type) {
            return true;
        }
    }
    return false;
}

function getActivePrintLayoutTemplate($docType) {
    $selection = Settings::getDocumentLayoutSelection($docType);
    if (strpos((string)$selection, 'tpl:') !== 0) {
        return null;
    }
    $tplId = (int)substr((string)$selection, 4);
    if ($tplId <= 0) {
        return null;
    }
    $row = db()->fetchOne(
        "SELECT layout_json FROM document_layout_templates WHERE id = ? AND doc_type = ?",
        [$tplId, (string)$docType]
    );
    if (!$row || empty($row['layout_json'])) {
        return null;
    }
    $decoded = json_decode((string)$row['layout_json'], true);
    return is_array($decoded) ? $decoded : null;
}

/**
 * Aktives Layout wie pdf.php (Custom-Template oder Basislayout).
 *
 * @return array{layout:?array,template_mode:bool,base_position_mode:bool,has_formula_totals:bool,has_footer_anchor:bool,has_payment_terms_el:bool}
 */
function resolveActiveDocumentLayout(string $docType): array
{
    $selection = (string)Settings::getDocumentLayoutSelection($docType);
    $templateMode = strpos($selection, 'tpl:') === 0;
    $layout = null;
    $basePositionMode = false;

    if ($templateMode) {
        $layout = getActivePrintLayoutTemplate($docType);
    } else {
        $baseHelper = __DIR__ . '/../layouts/layout_base.helper.php';
        if (is_file($baseHelper)) {
            require_once $baseHelper;
            $baseLayout = defaultBaseLayout($docType);
            if (is_array($baseLayout)) {
                $layout = $baseLayout;
                $basePositionMode = true;
            }
        }
    }

    $hasFooterAnchor = false;
    foreach ((array)($layout['elements'] ?? []) as $el) {
        if ((string)($el['anchor'] ?? '') === 'footer') {
            $hasFooterAnchor = true;
            break;
        }
    }

    return [
        'layout' => $layout,
        'template_mode' => $templateMode && is_array($layout) && !empty($layout['elements']),
        'base_position_mode' => $basePositionMode,
        'has_formula_totals' => $layout && layoutTemplateHasElementType($layout, 'formula'),
        'has_footer_anchor' => $hasFooterAnchor && $templateMode,
        'has_payment_terms_el' => (bool)printLayoutElementByField($layout, 'payment_terms'),
    ];
}

function printLayoutElementByField($layout, $field) {
    $elements = (array)($layout['elements'] ?? []);
    foreach ($elements as $el) {
        if ((string)($el['field'] ?? '') === (string)$field) {
            return $el;
        }
    }
    return null;
}

function printLayoutInlineStyle($layout, $field, $extra = '') {
    $el = printLayoutElementByField($layout, $field);
    if (!$el) {
        return '';
    }
    $pageW = max(1.0, (float)($layout['page']['width'] ?? 820));
    $pageH = max(1.0, (float)($layout['page']['height'] ?? 1160));
    $x = ((float)($el['x'] ?? 0) / $pageW) * 100.0;
    $y = ((float)($el['y'] ?? 0) / $pageH) * 100.0;
    $w = ((float)($el['w'] ?? 240) / $pageW) * 100.0;
    $fontSize = max(8, (int)($el['fontSize'] ?? 12));
    $fontFamily = printLayoutNormalizeFontFamily((string)($el['fontFamily'] ?? ''));
    $style = 'position:absolute;left:' . round($x, 3) . '%;top:' . round($y, 3) . '%;width:' . round($w, 3) . '%;';
    $style .= 'font-size:' . $fontSize . 'px;';
    if ($fontFamily !== '') {
        $style .= 'font-family:' . htmlspecialchars($fontFamily, ENT_QUOTES, 'UTF-8') . ', Arial, sans-serif;';
    }
    if ($extra !== '') {
        $style .= $extra;
    }
    return $style;
}

function printLayoutResolveFieldValue($field, $context) {
    $field = (string)$field;
    if (isset($context[$field])) {
        return (string)$context[$field];
    }
    if ($field === 'subtotal') {
        return number_format((float)($context['subtotal_raw'] ?? 0), 2, ',', '.') . ' €';
    }
    if ($field === 'tax') {
        return number_format((float)($context['tax_raw'] ?? 0), 2, ',', '.') . ' €';
    }
    if ($field === 'total') {
        return number_format((float)($context['total_raw'] ?? 0), 2, ',', '.') . ' €';
    }
    if ($field === 'payment_qr') {
        return trim((string)($context['company_iban'] ?? '')) . '|'
            . trim((string)($context['doc_number'] ?? '')) . '|'
            . number_format((float)($context['total_raw'] ?? 0), 2, '.', '');
    }
    if ($field === 'payment_terms') {
        return (string)($context['payment_terms'] ?? '');
    }
    return '{' . $field . '}';
}

function printLayoutParseHexColor(?string $hex, array $fallback = [47, 47, 47]): array
{
    $h = trim((string)$hex);
    if ($h === '' || $h === 'transparent') {
        return $fallback;
    }
    $h = ltrim($h, '#');
    if (strlen($h) === 3) {
        $h = $h[0] . $h[0] . $h[1] . $h[1] . $h[2] . $h[2];
    }
    if (!preg_match('/^[0-9a-fA-F]{6}$/', $h)) {
        return $fallback;
    }
    return [hexdec(substr($h, 0, 2)), hexdec(substr($h, 2, 2)), hexdec(substr($h, 4, 2))];
}

function printLayoutIsTransparentColor(?string $hex): bool
{
    $h = strtolower(trim((string)$hex));
    return $h === '' || $h === 'transparent' || $h === '#ffffff00';
}

function printLayoutBuildPositionBoxStyle(array $el, float $pageW, float $pageH, ?string $type = null): string
{
    $x = ((float)($el['x'] ?? 0) / $pageW) * 100.0;
    $y = ((float)($el['y'] ?? 0) / $pageH) * 100.0;
    $w = ((float)($el['w'] ?? 200) / $pageW) * 100.0;
    $h = max(1.0, ((float)($el['h'] ?? 30) / $pageH) * 100.0);
    $style = 'position:absolute;left:' . round($x, 3) . '%;top:' . round($y, 3) . '%;width:' . round($w, 3) . '%;box-sizing:border-box;';
    if ($type !== 'qr' && $type !== 'line') {
        $style .= 'min-height:' . round($h, 3) . '%;';
    }
    return $style;
}

function printLayoutBuildTextDecorationStyle(array $el): string
{
    $style = '';
    $fontSize = max(8, (int)($el['fontSize'] ?? 12));
    $fontFamily = printLayoutNormalizeFontFamily((string)($el['fontFamily'] ?? ''));
    $style .= 'font-size:' . $fontSize . 'px;';
    if ($fontFamily !== '') {
        $style .= 'font-family:' . htmlspecialchars($fontFamily, ENT_QUOTES, 'UTF-8') . ', Arial, sans-serif;';
    }
    if (($el['fontWeight'] ?? '') === 'bold') {
        $style .= 'font-weight:700;';
    }
    if (($el['fontStyle'] ?? '') === 'italic') {
        $style .= 'font-style:italic;';
    }
    if (($el['textDecoration'] ?? '') === 'underline') {
        $style .= 'text-decoration:underline;';
    }
    $align = (string)($el['textAlign'] ?? 'left');
    if (in_array($align, ['left', 'center', 'right', 'justify'], true)) {
        $style .= 'text-align:' . $align . ';';
    }
    $color = trim((string)($el['color'] ?? ''));
    if ($color !== '') {
        $style .= 'color:' . htmlspecialchars($color, ENT_QUOTES, 'UTF-8') . ';';
    } else {
        $style .= 'color:#2f2f2f;';
    }
    $bg = trim((string)($el['backgroundColor'] ?? ''));
    if ($bg !== '' && !printLayoutIsTransparentColor($bg)) {
        $style .= 'background-color:' . htmlspecialchars($bg, ENT_QUOTES, 'UTF-8') . ';';
    }
    return $style;
}

function printLayoutRenderTextHtml(string $value, array $el, string $extraStyle = ''): string
{
    $listStyle = (string)($el['listStyle'] ?? 'none');
    $lines = preg_split('/\r\n|\r|\n/', $value);
    $lines = array_values(array_filter(array_map('trim', $lines), static fn($line) => $line !== ''));
    if ($listStyle === 'bullet' && count($lines) > 1) {
        $items = '';
        foreach ($lines as $line) {
            $items .= '<li>' . htmlspecialchars($line, ENT_QUOTES, 'UTF-8') . '</li>';
        }
        return '<ul style="margin:0;padding-left:1.2em;">' . $items . '</ul>';
    }
    if ($listStyle === 'number' && count($lines) > 1) {
        $items = '';
        foreach ($lines as $line) {
            $items .= '<li>' . htmlspecialchars($line, ENT_QUOTES, 'UTF-8') . '</li>';
        }
        return '<ol style="margin:0;padding-left:1.2em;">' . $items . '</ol>';
    }
    return nl2br(htmlspecialchars($value, ENT_QUOTES, 'UTF-8'));
}

function printLayoutRenderLineHtml(array $el, float $pageW, float $pageH): string
{
    $style = printLayoutBuildPositionBoxStyle($el, $pageW, $pageH, 'line');
    $weight = max(1, min(12, (int)($el['lineWeight'] ?? 1)));
    $color = trim((string)($el['lineColor'] ?? '#e6e6e6'));
    if ($color === '') {
        $color = '#e6e6e6';
    }
    $style .= 'height:0;border:none;border-top:' . $weight . 'px solid ' . htmlspecialchars($color, ENT_QUOTES, 'UTF-8') . ';margin:0;padding:0;z-index:2;';
    return '<hr style="' . $style . '">';
}

function printLayoutTcpdfFontStyle(array $el): string
{
    $style = '';
    if (($el['fontWeight'] ?? '') === 'bold') {
        $style .= 'B';
    }
    if (($el['fontStyle'] ?? '') === 'italic') {
        $style .= 'I';
    }
    return $style;
}

function printLayoutTcpdfTextAlign(array $el): string
{
    return match ((string)($el['textAlign'] ?? 'left')) {
        'center' => 'C',
        'right' => 'R',
        'justify' => 'J',
        default => 'L',
    };
}

function printLayoutFormatListText(string $value, array $el): string
{
    $listStyle = (string)($el['listStyle'] ?? 'none');
    $lines = preg_split('/\r\n|\r|\n/', $value);
    $lines = array_values(array_filter(array_map('trim', $lines), static fn($line) => $line !== ''));
    if (count($lines) <= 1) {
        return $value;
    }
    $out = [];
    $n = 1;
    foreach ($lines as $line) {
        if ($listStyle === 'number') {
            $out[] = $n . '. ' . $line;
            $n++;
        } elseif ($listStyle === 'bullet') {
            $out[] = '• ' . $line;
        } else {
            $out[] = $line;
        }
    }
    return implode("\n", $out);
}

function printLayoutFlowAfterItemsFields(): array
{
    return ['items_table', 'items_header', 'totals', 'payment_terms'];
}

function printLayoutFlowAfterItemsAnchors(): array
{
    return ['items_table', 'items_header', 'payment', 'totals', 'payment_terms'];
}

function printLayoutShouldSkipFlowAfterItemsElement(array $el, array $skipFields): bool
{
    $field = (string)($el['field'] ?? '');
    if ($field !== '' && in_array($field, $skipFields, true)) {
        return true;
    }
    if (!in_array('items_table', $skipFields, true)) {
        return false;
    }
    $anchor = (string)($el['anchor'] ?? '');
    if (in_array($anchor, printLayoutFlowAfterItemsAnchors(), true)) {
        return true;
    }
    $type = (string)($el['type'] ?? '');
    if ($type === 'qr' && $anchor === 'payment') {
        return true;
    }
    if ($type === 'formula' && ($anchor === 'totals' || $field === 'totals')) {
        return true;
    }
    return false;
}

function printLayoutResolveFormulaValue($formula, $context) {
    $parts = array_filter(array_map('trim', explode(',', (string)$formula)));
    if (empty($parts)) {
        $parts = ['subtotal', 'tax', 'total'];
    }
    $lines = [];
    foreach ($parts as $part) {
        if ($part === 'subtotal') {
            $lines[] = 'Zwischensumme: ' . number_format((float)($context['subtotal_raw'] ?? 0), 2, ',', '.') . ' €';
        } elseif ($part === 'tax') {
            $taxRate = (int)($context['tax_rate'] ?? 20);
            $lines[] = 'MwSt. ' . $taxRate . '%: ' . number_format((float)($context['tax_raw'] ?? 0), 2, ',', '.') . ' €';
        } elseif ($part === 'total') {
            $lines[] = 'GESAMTBETRAG: ' . number_format((float)($context['total_raw'] ?? 0), 2, ',', '.') . ' €';
        } elseif ($part === 'discount') {
            $lines[] = 'Rabatt: ' . number_format((float)($context['discount_raw'] ?? 0), 2, ',', '.') . ' €';
        }
    }
    return implode("\n", $lines);
}

function renderPrintLayoutElements($layout, $context, array $skipFields) {
    if (!$layout) {
        return '';
    }
    $pageW = max(1.0, (float)($layout['page']['width'] ?? 820));
    $pageH = max(1.0, (float)($layout['page']['height'] ?? 1160));
    $html = '';
    foreach ((array)($layout['elements'] ?? []) as $el) {
        if (printLayoutShouldSkipFlowAfterItemsElement($el, $skipFields)) {
            continue;
        }
        $field = (string)($el['field'] ?? '');
        $type = (string)($el['type'] ?? 'text');
        $x = ((float)($el['x'] ?? 0) / $pageW) * 100.0;
        $y = ((float)($el['y'] ?? 0) / $pageH) * 100.0;
        $w = ((float)($el['w'] ?? 200) / $pageW) * 100.0;
        $h = max(12, ((float)($el['h'] ?? 30) / $pageH) * 100.0);
        $fontSize = max(8, (int)($el['fontSize'] ?? 12));
        $fontFamily = printLayoutNormalizeFontFamily((string)($el['fontFamily'] ?? ''));
        $anchor = (string)($el['anchor'] ?? '');

        if ($type === 'line') {
            $html .= printLayoutRenderLineHtml($el, $pageW, $pageH);
            continue;
        }

        if ($type === 'ribbon') {
            $fill = (string)($el['fillColor'] ?? '#102038');
            $ribbonStyle = 'position:absolute;left:' . round($x, 3) . '%;top:' . round($y, 3) . '%;width:' . round($w, 3) . '%;height:' . round($h, 3) . '%;';
            $ribbonStyle .= 'background:' . htmlspecialchars($fill, ENT_QUOTES, 'UTF-8') . ';clip-path:polygon(28% 0,0 100%,100% 100%,100% 0);z-index:3;';
            $html .= '<div class="layout-pdf-brand-ribbon" style="' . $ribbonStyle . '" aria-hidden="true"></div>';
            continue;
        }

        if ($type === 'page_number') {
            $pageStyle = printLayoutBuildPositionBoxStyle($el, $pageW, $pageH, 'page_number');
            $pageStyle .= printLayoutBuildTextDecorationStyle($el) . 'z-index:4;';
            if (!isset($el['color']) || trim((string)$el['color']) === '') {
                $pageStyle .= 'color:#646464;';
            }
            $pageLabel = (string)($el['text'] ?? 'Seite 1 von 2');
            $html .= '<div style="' . $pageStyle . '">' . htmlspecialchars($pageLabel, ENT_QUOTES, 'UTF-8') . '</div>';
            continue;
        }

        $style = printLayoutBuildPositionBoxStyle($el, $pageW, $pageH, $type);
        $style .= printLayoutBuildTextDecorationStyle($el) . 'z-index:2;line-height:1.4;overflow:hidden;';
        if ($anchor === 'payment' && printLayoutIsTransparentColor($el['backgroundColor'] ?? '')) {
            $style .= 'background:#f5f5f5;border-radius:3mm;padding:4mm 5mm;';
        } elseif ($anchor !== 'payment') {
            $style .= 'padding:1px 2px;';
        }

        if ($type === 'image' || $type === 'logo') {
            $src = trim((string)($el['src'] ?? ''));
            if ($type === 'logo' && $src === '') {
                $src = (string)($context['company_logo'] ?? '');
            }
            if ($src !== '') {
                $imgStyle = $style . 'object-fit:contain;';
                if ($anchor === 'header' || $type === 'logo') {
                    $imgStyle .= 'object-position:left top;';
                }
                $html .= '<img alt="" style="' . $imgStyle . '" src="' . htmlspecialchars((strpos($src, '../../') === 0 ? $src : '../../' . ltrim($src, '/')), ENT_QUOTES, 'UTF-8') . '">';
            }
            continue;
        }

        $value = trim((string)($el['text'] ?? ''));
        if ($field !== '' && isset($context[$field])) {
            $value = (string)$context[$field];
        } elseif (preg_match('/^\{([a-zA-Z0-9_]+)\}$/', $value, $m)) {
            $value = printLayoutResolveFieldValue($m[1], $context);
        }
        if ($type === 'field' && $field !== '') {
            $value = printLayoutResolveFieldValue($field, $context);
        }
        if ($type === 'formula') {
            $value = printLayoutResolveFormulaValue((string)($el['formula'] ?? ''), $context);
        }
        if ($type === 'qr' && $value !== '') {
            if ($value === '{qr}' || $value === '{payment_qr}') {
                $value = printLayoutResolveFieldValue('payment_qr', $context);
            }
            $qrUrl = 'https://api.qrserver.com/v1/create-qr-code/?size=180x180&data=' . rawurlencode($value);
            $html .= '<div style="' . $style . 'display:flex;align-items:center;justify-content:center;overflow:hidden;padding:0;">'
                . '<img alt="QR" style="width:100%;height:100%;object-fit:contain;aspect-ratio:1/1;" src="' . htmlspecialchars($qrUrl, ENT_QUOTES, 'UTF-8') . '">'
                . '</div>';
            continue;
        }
        if ($value !== '') {
            if ($anchor === 'payment') {
                $lines = preg_split('/\r\n|\r|\n/', $value);
                $headline = trim((string)array_shift($lines));
                $body = trim(implode("\n", $lines));
                $html .= '<div style="' . $style . '">';
                if ($headline !== '') {
                    $html .= '<strong style="font-size:9pt;display:block;margin-bottom:2mm;">' . htmlspecialchars($headline, ENT_QUOTES, 'UTF-8') . '</strong>';
                }
                if ($body !== '') {
                    $html .= nl2br(htmlspecialchars($body, ENT_QUOTES, 'UTF-8'));
                }
                $html .= '</div>';
                continue;
            }
            $value = printLayoutFormatListText($value, $el);
            $html .= '<div style="' . $style . '">' . printLayoutRenderTextHtml($value, $el) . '</div>';
        }
    }
    return $html;
}

function renderPrintLayoutFreeElements($layout, $context) {
    return renderPrintLayoutElements($layout, $context, ['customer_block', 'doc_number', 'items_table', 'totals', 'items_header']);
}

function renderPrintLayoutTemplateElements($layout, $context) {
    return renderPrintLayoutElements($layout, $context, printLayoutFlowAfterItemsFields());
}

