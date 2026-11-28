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
    return '{' . $field . '}';
}

function printLayoutResolveFormulaValue($formula, $context) {
    $parts = array_filter(array_map('trim', explode(',', (string)$formula)));
    if (empty($parts)) {
        $parts = ['subtotal', 'tax', 'total'];
    }
    $lines = [];
    foreach ($parts as $part) {
        if ($part === 'subtotal') {
            $lines[] = 'Netto: ' . number_format((float)($context['subtotal_raw'] ?? 0), 2, ',', '.') . ' €';
        } elseif ($part === 'tax') {
            $lines[] = 'USt: ' . number_format((float)($context['tax_raw'] ?? 0), 2, ',', '.') . ' €';
        } elseif ($part === 'total') {
            $lines[] = 'Brutto: ' . number_format((float)($context['total_raw'] ?? 0), 2, ',', '.') . ' €';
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
        $field = (string)($el['field'] ?? '');
        if ($field !== '' && in_array($field, $skipFields, true)) {
            continue;
        }
        $type = (string)($el['type'] ?? 'text');
        $x = ((float)($el['x'] ?? 0) / $pageW) * 100.0;
        $y = ((float)($el['y'] ?? 0) / $pageH) * 100.0;
        $w = ((float)($el['w'] ?? 200) / $pageW) * 100.0;
        $h = max(12, ((float)($el['h'] ?? 30) / $pageH) * 100.0);
        $fontSize = max(8, (int)($el['fontSize'] ?? 12));
        $fontFamily = printLayoutNormalizeFontFamily((string)($el['fontFamily'] ?? ''));
        $style = 'position:absolute;left:' . round($x, 3) . '%;top:' . round($y, 3) . '%;width:' . round($w, 3) . '%;min-height:' . round($h, 3) . '%;';
        $style .= 'font-size:' . $fontSize . 'px;color:#2f2f2f;z-index:2;';
        if ($fontFamily !== '') {
            $style .= 'font-family:' . htmlspecialchars($fontFamily, ENT_QUOTES, 'UTF-8') . ', Arial, sans-serif;';
        }

        if ($type === 'image' || $type === 'logo') {
            $src = trim((string)($el['src'] ?? ''));
            if ($type === 'logo' && $src === '') {
                $src = (string)($context['company_logo'] ?? '');
            }
            if ($src !== '') {
                $html .= '<img alt="" style="' . $style . 'object-fit:contain;" src="' . htmlspecialchars((strpos($src, '../../') === 0 ? $src : '../../' . ltrim($src, '/')), ENT_QUOTES, 'UTF-8') . '">';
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
            $html .= '<img alt="QR" style="' . $style . 'max-width:120px;max-height:120px;" src="' . htmlspecialchars($qrUrl, ENT_QUOTES, 'UTF-8') . '">';
            continue;
        }
        if ($value !== '') {
            $html .= '<div style="' . $style . '">' . nl2br(htmlspecialchars($value, ENT_QUOTES, 'UTF-8')) . '</div>';
        }
    }
    return $html;
}

function renderPrintLayoutFreeElements($layout, $context) {
    return renderPrintLayoutElements($layout, $context, ['customer_block', 'doc_number', 'items_table', 'totals', 'items_header']);
}

function renderPrintLayoutTemplateElements($layout, $context) {
    return renderPrintLayoutElements($layout, $context, ['items_table']);
}
