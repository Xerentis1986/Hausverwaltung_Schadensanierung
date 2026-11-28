<?php
/**
 * Basislayout-Editor: Koordinaten 1:1 wie pdf.php (820×1160 ↔ 180×252 mm Druckbereich)
 * Hinweis: Kein TCPDF/pdf_branding.php – der Editor läuft ohne PDF-Bibliothek.
 */

/**
 * @return array{0:string,1:string}
 */
function layoutEditorBuildCompanyFooterLines(array $company): array
{
    $parts1 = array_filter([
        trim((string)($company['name'] ?? '')),
        trim((string)($company['street'] ?? '')),
        trim(trim((string)($company['zip'] ?? '') . ' ' . (string)($company['city'] ?? ''))),
    ]);

    $vat = trim((string)($company['vat_id'] ?? ''));
    if ($vat !== '') {
        $parts1[] = (stripos($vat, 'UID:') === 0) ? $vat : 'UID: ' . $vat;
    }

    $cr = trim((string)($company['commercial_register'] ?? ''));
    if ($cr !== '') {
        $parts1[] = 'Firmenbuchnr.: ' . $cr;
    }

    $line1 = implode(' | ', $parts1);

    $bank = trim((string)($company['bank'] ?? ''));
    $iban = trim((string)($company['iban'] ?? ''));
    $bic = trim((string)($company['bic'] ?? ''));
    $line2 = 'Bank: ' . ($bank !== '' ? $bank : '-')
        . ' | IBAN: ' . ($iban !== '' ? $iban : '-')
        . ' | BIC: ' . ($bic !== '' ? $bic : '-');

    return [$line1, $line2];
}

/** @return resource|false */
function layoutEditorLoadRasterImage(string $logoPath)
{
    $ext = strtolower(pathinfo($logoPath, PATHINFO_EXTENSION));
    return match ($ext) {
        'png' => @imagecreatefrompng($logoPath),
        'jpg', 'jpeg' => @imagecreatefromjpeg($logoPath),
        'gif' => @imagecreatefromgif($logoPath),
        'webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($logoPath) : false,
        default => false,
    };
}

/**
 * Markenfarbe für Ribbon-Vorschau (wie pdfResolveBrandDarkBlueFromLogo, ohne TCPDF).
 *
 * @return array{0:int,1:int,2:int}
 */
function layoutEditorResolveBrandRgb(array $company): array
{
    $fallback = [16, 32, 56];
    $candidates = [];
    $logoRel = trim(str_replace('\\', '/', (string)($company['logo'] ?? '')));
    if ($logoRel !== '') {
        $candidates[] = __DIR__ . '/../../' . ltrim($logoRel, '/');
    }
    $candidates[] = __DIR__ . '/../../assets/images/masterdesk-pro-logo.png';

    foreach ($candidates as $logoPath) {
        if (!is_file($logoPath)) {
            continue;
        }
        $img = layoutEditorLoadRasterImage($logoPath);
        if (!$img) {
            continue;
        }
        $w = imagesx($img);
        $h = imagesy($img);
        if ($w <= 0 || $h <= 0) {
            continue;
        }

        $bins = [];
        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                $rgba = imagecolorat($img, $x, $y);
                $alpha = ($rgba >> 24) & 0x7F;
                if ($alpha > 64) {
                    continue;
                }
                $r = ($rgba >> 16) & 0xFF;
                $g = ($rgba >> 8) & 0xFF;
                $b = $rgba & 0xFF;
                if ($b < 40 || $b < max($r, $g) * 0.9) {
                    continue;
                }
                $lum = 0.299 * $r + 0.587 * $g + 0.114 * $b;
                if ($lum < 18 || $lum > 58) {
                    continue;
                }
                $key = ((int)(floor($r / 8) * 8)) . ','
                    . ((int)(floor($g / 8) * 8)) . ','
                    . ((int)(floor($b / 8) * 8));
                $bins[$key] = ($bins[$key] ?? 0) + 1;
            }
        }

        if ($bins === []) {
            continue;
        }
        arsort($bins);
        $topKey = (string)array_key_first($bins);
        [$r, $g, $b] = array_map('intval', explode(',', $topKey));
        return [$r, $g, $b];
    }

    return $fallback;
}

function layoutEditorPageSpec() {
    return [
        'width' => 820.0,
        'height' => 1160.0,
        'marginMm' => 15.0,
        'printableWidthMm' => 180.0,
        'printableHeightMm' => 252.0,
        'pageWidthMm' => 210.0,
        'pageHeightMm' => 297.0,
    ];
}

/** Druckbereich-Koordinaten (wie layoutMmX/Y in pdf.php) */
function layoutEditorMmToPx($mmX, $mmY, $mmW = null, $mmH = null) {
    $spec = layoutEditorPageSpec();
    $base = (float)$spec['marginMm'];
    $out = [
        'x' => (int)round(((float)$mmX - $base) / (float)$spec['printableWidthMm'] * (float)$spec['width']),
        'y' => (int)round(((float)$mmY - $base) / (float)$spec['printableHeightMm'] * (float)$spec['height']),
    ];
    if ($mmW !== null) {
        $out['w'] = (int)round((float)$mmW / (float)$spec['printableWidthMm'] * (float)$spec['width']);
    }
    if ($mmH !== null) {
        $out['h'] = (int)round((float)$mmH / (float)$spec['printableHeightMm'] * (float)$spec['height']);
    }
    return $out;
}

/** Volle A4-Seite (Kopf/Logo oberhalb des 15-mm-Rands) */
function layoutEditorPageMmToPx($mmX, $mmY, $mmW = null, $mmH = null) {
    $spec = layoutEditorPageSpec();
    $out = [
        'x' => (int)round((float)$mmX / (float)$spec['pageWidthMm'] * (float)$spec['width']),
        'y' => (int)round((float)$mmY / (float)$spec['pageHeightMm'] * (float)$spec['height']),
    ];
    if ($mmW !== null) {
        $out['w'] = (int)round((float)$mmW / (float)$spec['pageWidthMm'] * (float)$spec['width']);
    }
    if ($mmH !== null) {
        $out['h'] = (int)round((float)$mmH / (float)$spec['pageHeightMm'] * (float)$spec['height']);
    }
    return $out;
}

function layoutEditorBaseZones() {
    $zonePrint = static function ($id, $label, $color, $mmX, $mmY, $mmW, $mmH, $fullWidth = false) {
        $pos = layoutEditorMmToPx($mmX, $mmY, $mmW, $mmH);
        if ($fullWidth) {
            $pos['x'] = 0;
            $pos['w'] = (int)layoutEditorPageSpec()['width'];
        }
        return [
            'id' => $id,
            'label' => $label,
            'color' => $color,
            'x' => $pos['x'],
            'y' => max(0, $pos['y']),
            'w' => max(24, $pos['w']),
            'h' => max(14, $pos['h']),
            'kind' => 'printable',
        ];
    };
    $zonePage = static function ($id, $label, $color, $mmX, $mmY, $mmW, $mmH, $fullWidth = false) {
        $pos = layoutEditorPageMmToPx($mmX, $mmY, $mmW, $mmH);
        if ($fullWidth) {
            $pos['x'] = 0;
            $pos['w'] = (int)layoutEditorPageSpec()['width'];
        }
        return [
            'id' => $id,
            'label' => $label,
            'color' => $color,
            'x' => max(0, $pos['x']),
            'y' => max(0, $pos['y']),
            'w' => max(24, $pos['w']),
            'h' => max(10, $pos['h']),
            'kind' => 'page',
        ];
    };

    return [
        $zonePage('header', 'Kopfbereich (Logo links / Firma rechts)', '#2563eb', 0, 0, 210, 50, true),
        $zonePage('logo', 'Logo (links)', '#1d4ed8', 15, 10, 28, 20),
        $zonePage('company', 'Firmendaten (rechts, Höhe Logo)', '#0d9488', 120, 10, 75, 22),
        $zonePrint('customer', 'Kundenadresse', '#16a34a', 15, 52, 85, 44),
        $zonePrint('meta', 'Belegdaten (rechts, Höhe Kundenname)', '#0891b2', 120, 62, 75, 72),
        $zonePrint('delivery', 'Lieferadresse', '#15803d', 15, 106, 85, 22),
        $zonePrint('title', 'Belegtitel + Untertitel', '#7c3aed', 15, 93, 120, 18),
        $zonePrint('prefix', 'Vortext (Einstellungen)', '#a855f7', 15, 112, 180, 10),
        $zonePrint('items_header', 'Tabellenkopf Positionen', '#ea580c', 15, 124, 180, 7),
        $zonePrint('items_table', 'Positionsbereich', '#f97316', 15, 132, 180, 74),
        $zonePrint('payment', 'Zahlungsinformationen', '#ca8a04', 15, 212, 90, 40),
        $zonePrint('payment_terms', 'Zahlungsbedingungen', '#eab308', 15, 248, 90, 10),
        $zonePrint('totals', 'Summenbereich', '#9333ea', 115, 212, 80, 40),
        $zonePage('footer', 'Fußzeile (Firmendaten)', '#64748b', 0, 265, 210, 32, true),
    ];
}

function layoutEditorBuildCustomerPreviewText() {
    return "KUNDE\nMUSTER GMBH\nMax Mustermann\nMusterstraße 1\n1010 Wien";
}

function layoutEditorBuildDeliveryPreviewText() {
    return "LIEFERADRESSE\nLagerstraße 9\n4020 Linz";
}

function layoutEditorBuildCompanyPreviewText(array $company) {
    $lines = [];
    if (!empty($company['name'])) {
        $lines[] = (string)$company['name'];
    }
    if (!empty($company['street'])) {
        $lines[] = (string)$company['street'];
    }
    $zipCity = trim((string)($company['zip'] ?? '') . ' ' . (string)($company['city'] ?? ''));
    if ($zipCity !== '') {
        $lines[] = $zipCity;
    }
    if (!empty($company['vat_id'])) {
        $lines[] = 'UID: ' . (string)$company['vat_id'];
    }
    if (!empty($company['email'])) {
        $lines[] = 'E-Mail: ' . (string)$company['email'];
    }
    if (!empty($company['website'])) {
        $lines[] = 'Web: ' . (string)$company['website'];
    }
    return $lines !== [] ? implode("\n", $lines) : 'Firmenadresse';
}

function layoutEditorBuildMetaPreviewText($docType) {
    $rows = [
        'Belegnummer: RE-2026-0042',
        'Belegdatum: 03.07.2026',
        'Projekt: Musterprojekt',
        'Kundennummer: K-00123',
        'Kundentelefonnr.: +43 1 234567',
        'Kunden Email: kunde@example.at',
        'Kunden UID-Nr.: ATU12345678',
        'Bearbeiter: Max Mustermann',
        'Zahlbar bis: 17.07.2026',
    ];
    if (in_array((string)$docType, ['purchase_order', 'issue_slip', 'reminder'], true)) {
        $rows = array_values(array_filter($rows, static function ($line) {
            return strpos($line, 'Projekt:') !== 0;
        }));
    }
    if ((string)$docType === 'invoice') {
        array_splice($rows, 2, 0, ['Leistungszeitraum: 01.06.2026 - 30.06.2026']);
    }
    return implode("\n", $rows);
}

function layoutEditorBuildPaymentPreviewText(array $company) {
    return "Zahlungsinformationen\n"
        . 'Bank: ' . trim((string)($company['bank'] ?? '-')) . "\n"
        . 'IBAN: ' . trim((string)($company['iban'] ?? '-')) . "\n"
        . 'BIC: ' . trim((string)($company['bic'] ?? '-')) . "\n"
        . 'Zweck: RE-2026-0042';
}

function layoutEditorBuildFooterPreviewText(array $company) {
    [$line1, $line2] = layoutEditorBuildCompanyFooterLines($company);
    return $line1 . "\n" . $line2;
}

function layoutEditorBuildPaymentTermsPreviewText() {
    if (!class_exists('Settings')) {
        return '7 Tage netto';
    }
    return trim((string)Settings::getPaymentTermsDisplayTextForDocument(null));
}

function layoutEditorBuildItemsHeaderPreviewText() {
    return 'POS | BEZEICHNUNG | MENGE | EINH. | RABATT | E-PREIS | GESAMT';
}

function layoutEditorBuildItemsTablePreviewText() {
    return "1 | Marmorfliese Carrara | 18,00 | m² | 0,00 % | 69,90 € | 1.258,20 €\n"
        . "2 | Verlegung inkl. Kleber | 18,00 | m² | 0,00 % | 45,00 € | 810,00 €\n"
        . "3 | Silikonfugen | 12,00 | lfm | 0,00 % | 9,50 € | 114,00 €";
}

function layoutElementByAnchor(?array $layout, string $anchor): ?array
{
    if (!is_array($layout)) {
        return null;
    }
    foreach ((array)($layout['elements'] ?? []) as $el) {
        if ((string)($el['anchor'] ?? '') === $anchor) {
            return $el;
        }
    }
    return null;
}

/** Element-Y in PDF-Millimeter (Seiten- oder Druckkoordinaten). */
function layoutEditorElementToPdfMmY(array $el, float $pageHeightPx = 1160.0, float $printableHeightMm = 252.0): float
{
    $y = (float)($el['y'] ?? 0);
    if (($el['coord'] ?? '') === 'page') {
        return ($y / max(1.0, $pageHeightPx)) * 297.0;
    }
    return 15.0 + (($y / max(1.0, $pageHeightPx)) * $printableHeightMm);
}

function defaultBaseLayout($docType) {
    $titleMap = Settings::getDocumentLayoutTypes();
    $docLabel = mb_strtoupper((string)($titleMap[$docType] ?? strtoupper((string)$docType)), 'UTF-8');
    $company = Settings::getCompanyData();
    $companyPreview = layoutEditorBuildCompanyPreviewText($company);
    $metaPreview = layoutEditorBuildMetaPreviewText($docType);
    $paymentPreview = layoutEditorBuildPaymentPreviewText($company);
    $footerPreview = layoutEditorBuildFooterPreviewText($company);
    $customerPreview = layoutEditorBuildCustomerPreviewText();
    $deliveryPreview = layoutEditorBuildDeliveryPreviewText();
    $itemsHeaderPreview = layoutEditorBuildItemsHeaderPreviewText();
    $itemsTablePreview = layoutEditorBuildItemsTablePreviewText();
    $paymentTermsPreview = layoutEditorBuildPaymentTermsPreviewText();
    $prefixPreview = trim((string)Settings::getDocumentTextPrefix($docType));
    if ($prefixPreview === '') {
        $prefixPreview = '(Vortext aus Einstellungen → Belegtexte)';
    }

    $elPrint = static function ($id, $type, $mmX, $mmY, $mmW, $mmH, array $extra = []) {
        $pos = layoutEditorMmToPx($mmX, $mmY, $mmW, $mmH);
        return array_merge([
            'id' => $id,
            'type' => $type,
            'x' => $pos['x'],
            'y' => max(0, $pos['y']),
            'w' => max(24, $pos['w'] ?? 120),
            'h' => max(14, $pos['h'] ?? 40),
            'fontSize' => 10,
            'fontFamily' => 'Arial',
            'text' => '',
        ], $extra);
    };
    $elPage = static function ($id, $type, $mmX, $mmY, $mmW, $mmH, array $extra = []) {
        $pos = layoutEditorPageMmToPx($mmX, $mmY, $mmW, $mmH);
        return array_merge([
            'id' => $id,
            'type' => $type,
            'x' => max(0, $pos['x']),
            'y' => max(0, $pos['y']),
            'w' => max(24, $pos['w'] ?? 120),
            'h' => max(10, $pos['h'] ?? 40),
            'fontSize' => 10,
            'fontFamily' => 'Arial',
            'text' => '',
        ], $extra);
    };

    $logoW = 28.0;
    $logoPageX = 15.0;
    $companyPageX = 120.0;
    $companyPageW = 75.0;
    $headerPageY = 10.0;
    $metaPrintY = 62.0;

    $elements = [
        $elPage('el-header-line', 'line', 15, 48, 180, 0.4, [
            'anchor' => 'header',
            'label' => 'Trennlinie Kopf',
            'lineWeight' => 1,
            'lineColor' => '#e6e6e6',
            'coord' => 'page',
        ]),
        $elPage('el-logo', 'logo', $logoPageX, $headerPageY, $logoW, 20, [
            'text' => 'Firmenlogo',
            'fontSize' => 11,
            'anchor' => 'header',
            'label' => 'Logo',
            'coord' => 'page',
        ]),
        $elPage('el-company', 'text', $companyPageX, $headerPageY, $companyPageW, 22, [
            'text' => $companyPreview,
            'fontSize' => 8,
            'anchor' => 'company',
            'label' => 'Firmendaten',
            'textAlign' => 'right',
            'coord' => 'page',
        ]),
        $elPrint('el-customer', 'field', 15, 52, 85, 44, [
            'field' => 'customer_block',
            'text' => $customerPreview,
            'fontSize' => 9,
            'anchor' => 'customer',
            'label' => 'Kundenadresse',
        ]),
        $elPrint('el-meta', 'text', $companyPageX, $metaPrintY, $companyPageW, 72, [
            'text' => $metaPreview,
            'fontSize' => 8,
            'anchor' => 'meta',
            'label' => 'Belegdaten',
            'textAlign' => 'right',
        ]),
        $elPrint('el-delivery', 'text', 15, 106, 85, 22, [
            'text' => $deliveryPreview,
            'fontSize' => 9,
            'anchor' => 'delivery',
            'label' => 'Lieferadresse',
        ]),
        $elPrint('el-docno-anchor', 'field', 15, 85, 110, 8, [
            'field' => 'doc_number',
            'text' => '{doc_number}',
            'fontSize' => 8,
            'anchor' => 'title',
            'label' => 'Titel-Anker (doc_number)',
            'hidden' => true,
        ]),
        $elPrint('el-title', 'field', 15, 93, 110, 10, [
            'field' => 'doc_title',
            'text' => $docLabel,
            'fontSize' => 20,
            'fontFamily' => 'Arial Black',
            'anchor' => 'title',
            'label' => 'Belegtitel',
        ]),
        $elPrint('el-subline', 'field', 15, 103, 110, 6, [
            'field' => 'doc_subline',
            'text' => '',
            'fontSize' => 10,
            'anchor' => 'title',
            'label' => 'Untertitel',
        ]),
        $elPrint('el-prefix', 'text', 15, 112, 180, 10, [
            'text' => $prefixPreview,
            'fontSize' => 8,
            'anchor' => 'prefix',
            'label' => 'Vortext',
        ]),
        $elPrint('el-items-header', 'field', 15, 124, 180, 7, [
            'field' => 'items_header',
            'text' => $itemsHeaderPreview,
            'fontSize' => 8,
            'fontFamily' => 'Arial',
            'anchor' => 'items_header',
            'label' => 'Tabellenkopf',
        ]),
        $elPrint('el-items-table', 'field', 15, 132, 180, 74, [
            'field' => 'items_table',
            'text' => $itemsTablePreview,
            'fontSize' => 8,
            'anchor' => 'items_table',
            'label' => 'Positionen',
        ]),
        $elPrint('el-payment', 'text', 15, 212, 90, 40, [
            'text' => $paymentPreview,
            'fontSize' => 8,
            'anchor' => 'payment',
            'label' => 'Zahlungsinfo',
        ]),
        $elPrint('el-totals', 'formula', 115, 212, 80, 40, [
            'field' => 'totals',
            'formula' => 'subtotal,tax,total',
            'text' => "Zwischensumme: 1.818,50 €\nMwSt. 20%: 363,70 €\nGESAMTBETRAG: 2.182,20 €",
            'fontSize' => 10,
            'anchor' => 'totals',
            'label' => 'Summen',
        ]),
        $elPage('el-footer', 'text', 15, 265, 180, 8, [
            'text' => $footerPreview,
            'fontSize' => 7,
            'anchor' => 'footer',
            'label' => 'Fußzeile Zeile 1+2',
        ]),
        $elPage('el-page-number', 'page_number', 15, 287, 80, 5, [
            'text' => 'Seite 1 von 2',
            'fontSize' => 8,
            'anchor' => 'footer',
            'label' => 'Seitennummer',
        ]),
        $elPage('el-brand-ribbon', 'ribbon', 120, 283, 90, 14, [
            'anchor' => 'footer',
            'label' => 'Marken-Ribbon (ab Seite 2)',
            'pageMin' => 2,
        ]),
    ];

    if (in_array((string)$docType, ['offer', 'order', 'invoice'], true) && $paymentTermsPreview !== '') {
        $elements[] = $elPrint('el-payment-terms', 'field', 15, 248, 90, 10, [
            'field' => 'payment_terms',
            'text' => $paymentTermsPreview,
            'fontSize' => 8,
            'fontStyle' => 'italic',
            'anchor' => 'payment_terms',
            'label' => 'Zahlungsbedingungen',
        ]);
    }

    $showQr = ((string)$docType === 'invoice');
    if ($showQr) {
        $elements[] = $elPrint('el-qr', 'qr', 79, 219, 22, 22, [
            'text' => '{payment_qr}',
            'fontSize' => 8,
            'anchor' => 'payment',
            'label' => 'Zahlungs-QR',
        ]);
    }

    if (in_array((string)$docType, ['credit_note', 'purchase_order', 'delivery_note', 'issue_slip'], true)) {
        $elements = array_values(array_filter($elements, static function ($el) {
            return ($el['id'] ?? '') !== 'el-payment'
                && ($el['id'] ?? '') !== 'el-qr'
                && ($el['id'] ?? '') !== 'el-payment-terms';
        }));
    }

    $brandRgb = layoutEditorResolveBrandRgb($company);
    $hex = sprintf('#%02x%02x%02x', $brandRgb[0], $brandRgb[1], $brandRgb[2]);
    foreach ($elements as &$element) {
        if (($element['id'] ?? '') === 'el-brand-ribbon') {
            $element['fillColor'] = $hex;
        }
    }
    unset($element);

    return [
        'page' => ['width' => 820, 'height' => 1160, 'bg' => '#ffffff'],
        'zones' => layoutEditorBaseZones(),
        'elements' => $elements,
        'meta' => [
            'kind' => 'production_base',
            'doc_type' => (string)$docType,
            'description' => 'Basislayout: Logo links, Firmendaten rechts (Logo-Höhe), Belegdaten rechts (Kundenname-Höhe)',
        ],
    ];
}
