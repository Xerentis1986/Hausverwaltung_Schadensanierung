<?php
/**
 * Beleg-OCR: Textgewinnung + Helix-Auswertung (gleiche KI-Settings wie der Assistent).
 * Regex bleibt Fallback, wenn Helix nicht antwortet.
 */

require_once __DIR__ . '/expense_ocr_ai.class.php';

function expense_ocr_scan_file($absolutePath) {
    if (!is_readable($absolutePath)) {
        return expense_ocr_empty_result();
    }

    $ext = strtolower(pathinfo($absolutePath, PATHINFO_EXTENSION));
    $rawText = '';
    $engine = 'none';

    if (in_array($ext, ['png', 'jpg', 'jpeg', 'gif', 'webp', 'tif', 'tiff'], true)) {
        [$rawText, $engine] = expense_ocr_extract_text_from_image($absolutePath);
    } elseif ($ext === 'pdf') {
        [$rawText, $engine] = expense_ocr_extract_text_from_pdf($absolutePath);
    }

    // Cloud-Fallback: Falls lokal keine OCR-Daten erkannt wurden.
    if (trim($rawText) === '') {
        [$cloudText, $cloudEngine] = expense_ocr_extract_text_via_ocr_space($absolutePath, $ext);
        if (trim($cloudText) !== '') {
            $rawText = $cloudText;
            $engine = $cloudEngine;
        }
    }

    $parsed = expense_ocr_parse_text($rawText);
    $parsed['raw_text'] = $rawText;
    $parsed['engine'] = $engine;
    $parsed['ai_used'] = false;
    $parsed['ai_error'] = null;

    $ai = ExpenseOcrAi::extract($absolutePath, $rawText, $ext);
    if (!empty($ai['ok']) && !empty($ai['fields']) && is_array($ai['fields'])) {
        $parsed = expense_ocr_merge_ai_fields($parsed, $ai['fields']);
        $parsed['engine'] = 'helix';
        $parsed['ai_used'] = true;
        $parsed['ai_error'] = null;
    } else {
        $parsed['ai_error'] = expense_ocr_public_ai_error($ai['message'] ?? '');
    }

    $parsed['confidence'] = expense_ocr_calculate_confidence($parsed, $parsed['engine'] ?? $engine);
    return $parsed;
}

function expense_ocr_extract_text_from_image($imagePath) {
    $tess = getenv('TESSERACT_CMD') ?: 'tesseract';
    $null = strtoupper(substr(PHP_OS, 0, 3)) === 'WIN' ? '2>nul' : '2>/dev/null';
    $cmd = escapeshellarg($tess) . ' ' . escapeshellarg($imagePath) . ' stdout -l deu+eng ' . $null;
    $out = [];
    @exec($cmd, $out, $code);
    if (!empty($out)) {
        return [implode("\n", $out), 'tesseract'];
    }
    return ['', 'none'];
}

function expense_ocr_extract_text_from_pdf($pdfPath) {
    // 1) Schnellster Weg: pdftotext
    $txt = expense_ocr_try_pdftotext($pdfPath);
    if (trim($txt) !== '') {
        return [$txt, 'pdftotext'];
    }

    // 2) Fallback: mutool (MuPDF) als Text-Extractor
    $txt = expense_ocr_try_mutool_text($pdfPath);
    if (trim($txt) !== '') {
        return [$txt, 'mutool'];
    }

    // 3) Fallback: interne Stream-Extraktion aus textbasierten PDFs
    $txt = expense_ocr_extract_text_from_pdf_streams($pdfPath);
    if (trim($txt) !== '') {
        return [$txt, 'pdf-stream'];
    }

    // 4) Fallback: erste Seite per Imagick in Bild umwandeln und mit Tesseract lesen
    if (class_exists('Imagick')) {
        try {
            $tmpPng = tempnam(sys_get_temp_dir(), 'ocr_pdf_');
            if ($tmpPng !== false) {
                @unlink($tmpPng);
                $tmpPng .= '.png';
                $img = new Imagick();
                $img->setResolution(220, 220);
                $img->readImage($pdfPath . '[0]');
                $img->setImageFormat('png');
                $img->writeImage($tmpPng);
                $img->clear();
                $img->destroy();
                [$text, $engine] = expense_ocr_extract_text_from_image($tmpPng);
                @unlink($tmpPng);
                if (trim($text) !== '') {
                    return [$text, 'imagick+tesseract'];
                }
            }
        } catch (Exception $e) {
            // Fallback bleibt "none"
        }
    }

    return ['', 'none'];
}

function expense_ocr_try_pdftotext($pdfPath) {
    $pdftotext = getenv('PDFTOTEXT_CMD') ?: 'pdftotext';
    $tmpOut = tempnam(sys_get_temp_dir(), 'ocr_pdf_txt_');
    if ($tmpOut === false) {
        return '';
    }
    $null = strtoupper(substr(PHP_OS, 0, 3)) === 'WIN' ? '2>nul' : '2>/dev/null';
    $cmd = escapeshellarg($pdftotext) . ' -layout -enc UTF-8 ' . escapeshellarg($pdfPath) . ' ' . escapeshellarg($tmpOut) . ' ' . $null;
    @exec($cmd, $out, $code);
    $text = '';
    if (is_file($tmpOut)) {
        $text = (string)@file_get_contents($tmpOut);
    }
    @unlink($tmpOut);
    return trim($text);
}

function expense_ocr_try_mutool_text($pdfPath) {
    $mutool = getenv('MUTOOL_CMD') ?: 'mutool';
    $null = strtoupper(substr(PHP_OS, 0, 3)) === 'WIN' ? '2>nul' : '2>/dev/null';
    $cmd = escapeshellarg($mutool) . ' draw -F txt -i ' . escapeshellarg($pdfPath) . ' ' . $null;
    $out = [];
    @exec($cmd, $out, $code);
    if (!empty($out)) {
        return trim(implode("\n", $out));
    }
    return '';
}

function expense_ocr_extract_text_from_pdf_streams($pdfPath) {
    $raw = @file_get_contents($pdfPath);
    if (!is_string($raw) || $raw === '') {
        return '';
    }

    $texts = [];
    if (preg_match_all('/stream[\r\n]+(.*?)endstream/s', $raw, $m)) {
        foreach ($m[1] as $streamData) {
            $decoded = expense_ocr_pdf_try_decode_stream($streamData);
            if ($decoded === '') {
                continue;
            }
            // String-Literale in PDF-Textoperatoren: ( ... )
            if (preg_match_all('/\(([^()]*)\)/s', $decoded, $sm)) {
                foreach ($sm[1] as $candidate) {
                    $candidate = preg_replace('/\\\\([nrtbf\\\\()])/', ' ', $candidate);
                    $candidate = preg_replace('/\\\\\d{1,3}/', ' ', $candidate);
                    $candidate = trim($candidate);
                    if (strlen($candidate) >= 2) {
                        $texts[] = $candidate;
                    }
                }
            }
        }
    }

    $joined = trim(implode("\n", $texts));
    if ($joined === '') {
        return '';
    }
    // Nur wenn genug Textmasse, um falsche Treffer zu vermeiden
    return strlen($joined) >= 80 ? $joined : '';
}

function expense_ocr_pdf_try_decode_stream($streamData) {
    $s = (string)$streamData;
    // Häufig FlateDecode
    $inflated = @gzuncompress($s);
    if (is_string($inflated) && $inflated !== '') {
        return $inflated;
    }
    $inflated = @gzinflate($s);
    if (is_string($inflated) && $inflated !== '') {
        return $inflated;
    }
    // Manche Streams sind bereits lesbar
    return preg_match('/[A-Za-z]{3,}/', $s) ? $s : '';
}

function expense_ocr_extract_text_via_ocr_space($filePath, $ext) {
    if (!function_exists('curl_init') || !class_exists('CURLFile')) {
        return ['', 'none'];
    }
    if (!is_readable($filePath)) {
        return ['', 'none'];
    }

    $apiKey = getenv('OCR_SPACE_API_KEY');
    if ($apiKey === false || trim((string)$apiKey) === '') {
        // Öffentlicher Demo-Key als letzter Fallback (rate-limited)
        $apiKey = 'helloworld';
    }

    $mime = 'application/octet-stream';
    if ($ext === 'pdf') $mime = 'application/pdf';
    if (in_array($ext, ['png'], true)) $mime = 'image/png';
    if (in_array($ext, ['jpg', 'jpeg'], true)) $mime = 'image/jpeg';
    if (in_array($ext, ['gif'], true)) $mime = 'image/gif';
    if (in_array($ext, ['webp'], true)) $mime = 'image/webp';
    if (in_array($ext, ['tif', 'tiff'], true)) $mime = 'image/tiff';

    $postFields = [
        'apikey' => $apiKey,
        'language' => 'ger',
        'isOverlayRequired' => 'false',
        'isTable' => 'true',
        'OCREngine' => '2',
        'file' => new CURLFile($filePath, $mime, basename($filePath))
    ];

    $ch = curl_init('https://api.ocr.space/parse/image');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $postFields,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_SSL_VERIFYPEER => true
    ]);
    $response = curl_exec($ch);
    $httpCode = intval(curl_getinfo($ch, CURLINFO_HTTP_CODE));
    curl_close($ch);

    if (!is_string($response) || $response === '' || $httpCode >= 400) {
        return ['', 'none'];
    }

    $json = json_decode($response, true);
    if (!is_array($json) || !empty($json['IsErroredOnProcessing'])) {
        return ['', 'none'];
    }

    $textParts = [];
    if (!empty($json['ParsedResults']) && is_array($json['ParsedResults'])) {
        foreach ($json['ParsedResults'] as $pr) {
            $t = trim((string)($pr['ParsedText'] ?? ''));
            if ($t !== '') $textParts[] = $t;
        }
    }
    $text = trim(implode("\n\n", $textParts));
    if ($text === '') {
        return ['', 'none'];
    }
    return [$text, 'ocr.space'];
}

function expense_ocr_parse_text($text) {
    $res = expense_ocr_empty_fields();

    $text = (string) $text;
    if (trim($text) === '') {
        return $res;
    }

    $res['date'] = expense_ocr_extract_date($text);
    $res['supplier_vat_id'] = expense_ocr_extract_vat_id($text);
    $res['receipt_number'] = expense_ocr_extract_receipt_number($text);
    $amounts = expense_ocr_extract_labeled_amounts($text);
    $res['amount'] = $amounts['amount'];
    $res['tax_amount'] = $amounts['tax_amount'];
    $res['tax_rate'] = $amounts['tax_rate'];
    $res['total_amount'] = $amounts['total_amount'];
    $res['payment_method'] = expense_ocr_extract_payment_method($text);
    $res['supplier'] = expense_ocr_extract_supplier($text);
    $res['document_type'] = expense_ocr_extract_document_type($text);
    $res['iban'] = expense_ocr_extract_iban($text);
    if ($res['iban'] && $res['payment_method'] === null) {
        $res['payment_method'] = 'bank_transfer';
    }

    return $res;
}

function expense_ocr_empty_fields(): array {
    return [
        'amount' => null,
        'total_amount' => null,
        'tax_amount' => null,
        'tax_rate' => null,
        'date' => null,
        'supplier' => null,
        'supplier_vat_id' => null,
        'receipt_number' => null,
        'payment_method' => null,
        'document_type' => 'expense',
        'iban' => null,
        'currency' => null,
    ];
}

/**
 * Helix-Felder haben Vorrang. Datum/Lieferant kommen nur von der KI,
 * weil der Regex-Ersttreffer dort oft falsch ist. Andere Lücken füllt der Text-Fallback.
 *
 * @param array<string,mixed> $base
 * @param array<string,mixed> $ai
 * @return array<string,mixed>
 */
function expense_ocr_merge_ai_fields(array $base, array $ai): array
{
    $base['date'] = $ai['date'] ?? null;
    $base['supplier'] = $ai['supplier'] ?? null;

    $fillIfAiHas = [
        'supplier_vat_id', 'receipt_number', 'amount', 'tax_rate', 'tax_amount',
        'total_amount', 'payment_method', 'iban', 'currency', 'document_type',
    ];
    foreach ($fillIfAiHas as $key) {
        if (isset($ai[$key]) && $ai[$key] !== null && $ai[$key] !== '') {
            $base[$key] = $ai[$key];
        }
    }
    if (!empty($base['iban']) && empty($base['payment_method'])) {
        $base['payment_method'] = 'bank_transfer';
    }
    return $base;
}

function expense_ocr_extract_iban($text): ?string
{
    $raw = (string) $text;
    if (trim($raw) === '') {
        return null;
    }

    if (preg_match(
        '/(?:BCD|SPD)\s*[\r\n]+(?:001|002)\s*[\r\n]+[12]\s*[\r\n]+(?:SCT|INST)[^\r\n]*[\r\n]+[^\r\n]*[\r\n]+[^\r\n]*[\r\n]+([A-Z]{2}\d{2}[A-Z0-9]{10,30})/iu',
        $raw,
        $m
    )) {
        return expense_ocr_normalize_iban($m[1]);
    }

    if (preg_match('/\bIBAN\s*[:\s]*([A-Z]{2}\s*\d{2}(?:[\s]?[A-Z0-9]{4}){2,7}[\s]?[A-Z0-9]{0,4})/iu', $raw, $m)) {
        return expense_ocr_normalize_iban($m[1]);
    }

    if (preg_match('/\b((?:AT|DE|IT|NL|FR|BE|CZ|SK|HU|PL|HR|SI|CH|LI)\d{2}(?:\s?[A-Z0-9]{4}){3,7})\b/u', strtoupper($raw), $m)) {
        return expense_ocr_normalize_iban($m[1]);
    }

    return null;
}

function expense_ocr_public_ai_error($message): string
{
    $text = trim((string) $message);
    $text = preg_replace('#https?://\S+#i', '', $text) ?? $text;
    $text = trim(preg_replace('/\s+/', ' ', $text) ?? $text);
    return $text !== '' ? $text : 'Helix nicht erreichbar. Bitte Felder manuell prüfen.';
}

function expense_ocr_normalize_iban($value): ?string
{
    $iban = strtoupper(preg_replace('/\s+/', '', (string) $value) ?? '');
    if (preg_match('/^[A-Z]{2}\d{2}[A-Z0-9]{10,30}$/', $iban) !== 1) {
        return null;
    }
    return $iban;
}

function expense_ocr_normalize_date($year, $month, $day): ?string {
    $year = (int) $year;
    $month = (int) $month;
    $day = (int) $day;
    if ($year < 2000 || $year > ((int) date('Y') + 1)) {
        return null;
    }
    if (!checkdate($month, $day, $year)) {
        return null;
    }
    return sprintf('%04d-%02d-%02d', $year, $month, $day);
}

function expense_ocr_extract_date($text): ?string {
    $labeled = [];
    $dueDates = [];
    $plain = [];

    $labelPattern = '/(?:Rechnungsdatum|Belegdatum|Rechnungsdatum|Invoice\s*date|Datum(?:\s*der\s*Rechnung)?)\s*[:\s]*'
        . '(\d{1,2})[.\-\/](\d{1,2})[.\-\/](20\d{2})/iu';
    if (preg_match_all($labelPattern, $text, $m, PREG_SET_ORDER)) {
        foreach ($m as $row) {
            $norm = expense_ocr_normalize_date($row[3], $row[2], $row[1]);
            if ($norm) {
                $labeled[] = $norm;
            }
        }
    }

    $isoLabel = '/(?:Rechnungsdatum|Belegdatum|Invoice\s*date|Datum)\s*[:\s]*(20\d{2})-(\d{2})-(\d{2})/iu';
    if (preg_match_all($isoLabel, $text, $m, PREG_SET_ORDER)) {
        foreach ($m as $row) {
            $norm = expense_ocr_normalize_date($row[1], $row[2], $row[3]);
            if ($norm) {
                $labeled[] = $norm;
            }
        }
    }

    if (preg_match_all(
        '/(?:Fälligkeit|Faelligkeit|Zahlbar\s*bis|Due\s*date|Leistungsdatum)\s*[:\s]*(\d{1,2})[.\-\/](\d{1,2})[.\-\/](20\d{2})/iu',
        $text,
        $m,
        PREG_SET_ORDER
    )) {
        foreach ($m as $row) {
            $norm = expense_ocr_normalize_date($row[3], $row[2], $row[1]);
            if ($norm) {
                $dueDates[] = $norm;
            }
        }
    }

    if (preg_match_all('/\b(\d{1,2})[.\-\/](\d{1,2})[.\-\/](20\d{2})\b/u', $text, $m, PREG_SET_ORDER)) {
        foreach ($m as $row) {
            $norm = expense_ocr_normalize_date($row[3], $row[2], $row[1]);
            if ($norm) {
                $plain[] = $norm;
            }
        }
    }

    if ($labeled !== []) {
        return $labeled[0];
    }

    $plain = array_values(array_diff($plain, $dueDates));
    if ($plain !== []) {
        return $plain[0];
    }
    if ($dueDates !== []) {
        return $dueDates[0];
    }
    return null;
}

function expense_ocr_extract_vat_id($text): ?string {
    $upper = strtoupper((string) $text);
    if (preg_match('/\b((?:ATU|DE|IT|NL|FR|BE|CZ|SK|HU|PL|HR|SI)\s?[A-Z0-9]{8,12})\b/u', $upper, $vm)) {
        return preg_replace('/\s+/', '', $vm[1]);
    }
    if (preg_match('/(?:UID|USt[-\s]?Id(?:Nr)?|VAT(?:\s*ID)?|Umsatzsteuer(?:identifikations)?(?:nummer)?)\s*[:\s]*([A-Z]{2}\s?[A-Z0-9]{8,12})/u', $upper, $vm)) {
        return preg_replace('/\s+/', '', $vm[1]);
    }
    return null;
}

function expense_ocr_extract_receipt_number($text): ?string {
    $patterns = [
        '/(?:Rechnungs(?:nummer|nr\.?|nr)|Rechnungs-?Nr\.?|Beleg(?:nummer|nr\.?|nr)|Beleg-?Nr\.?|RNr\.?|RN(?:r)?\.?|Invoice\s*(?:number|no\.?|nr\.?)|Inv(?:oice)?\s*#)\s*[:#]?\s*([A-Z0-9][A-Z0-9\-\/.]{2,39})/iu',
        '/\b((?:RE|RG|RN|AR|ER)[\s\-\/]?\d{2,4}[\s\-\/]?\d{2,8})\b/iu',
        '/\b([A-Z]{1,4}[-\/]\d{3,})\b/u',
    ];
    foreach ($patterns as $pattern) {
        if (preg_match($pattern, $text, $rm)) {
            $value = trim($rm[1]);
            if (!preg_match('/^(ATU|DE|IBAN|BIC|UID|UST|MWST)$/iu', $value)) {
                return $value;
            }
        }
    }
    return null;
}

function expense_ocr_extract_labeled_amounts($text): array {
    $res = [
        'amount' => null,
        'tax_amount' => null,
        'tax_rate' => null,
        'total_amount' => null,
    ];

    $money = '([0-9]{1,3}(?:\.[0-9]{3})*,[0-9]{2}|[0-9]+,[0-9]{2}|[0-9]{1,3}(?:,[0-9]{3})*\.[0-9]{2}|[0-9]+\.[0-9]{2})';

    if (preg_match('/(?:Netto(?:betrag)?|Zwischensumme|Summe\s*netto|Net\s*amount)\s*[:\s]*' . $money . '\s*(?:€|EUR)?/iu', $text, $nm)) {
        $res['amount'] = expense_ocr_to_float($nm[1]);
    }
    if (preg_match('/(?:Gesamt(?:betrag)?|Endbetrag|Brutto(?:betrag)?|Rechnungsbetrag|Zahlbetrag|zu\s*zahlen|Total|Amount\s*due|Gross)\s*[:\s]*' . $money . '\s*(?:€|EUR)?/iu', $text, $gm)) {
        $res['total_amount'] = expense_ocr_to_float($gm[1]);
    }
    if (preg_match('/(?:MwSt|USt|Umsatzsteuer|VAT)[^0-9]{0,24}([0-9]{1,2}(?:[,\.][0-9]{1,2})?)\s*%/iu', $text, $tr)) {
        $rate = expense_ocr_to_float($tr[1]);
        if ($rate >= 0 && $rate <= 25) {
            $res['tax_rate'] = $rate;
        }
    }
    if (preg_match('/(?:MwSt|USt|Umsatzsteuer|VAT)(?:[^%\n]{0,24})' . $money . '\s*(?:€|EUR)/iu', $text, $tm)) {
        $tax = expense_ocr_to_float($tm[1]);
        if ($tax > 25 || ($res['tax_rate'] !== null && abs($tax - $res['tax_rate']) > 0.05)) {
            $res['tax_amount'] = $tax;
        }
    }

    $candidates = expense_ocr_extract_money_candidates($text);
    if ($res['total_amount'] === null && $candidates !== []) {
        $res['total_amount'] = max($candidates);
    }

    if ($res['amount'] === null && $res['total_amount'] !== null && $res['tax_amount'] !== null) {
        $res['amount'] = max(0, round($res['total_amount'] - $res['tax_amount'], 2));
    }
    if ($res['tax_amount'] === null && $res['amount'] !== null && $res['total_amount'] !== null) {
        $res['tax_amount'] = max(0, round($res['total_amount'] - $res['amount'], 2));
    }
    if ($res['amount'] === null && $res['total_amount'] !== null && $res['tax_rate'] !== null && $res['tax_rate'] > 0) {
        $res['amount'] = round($res['total_amount'] / (1 + ($res['tax_rate'] / 100)), 2);
        $res['tax_amount'] = max(0, round($res['total_amount'] - $res['amount'], 2));
    }
    if ($res['amount'] === null && $res['total_amount'] !== null) {
        $res['amount'] = $res['total_amount'];
    }
    if ($res['tax_rate'] === null && $res['amount'] && $res['tax_amount'] && $res['amount'] > 0) {
        $res['tax_rate'] = round(($res['tax_amount'] / $res['amount']) * 100, 2);
    }

    return $res;
}

function expense_ocr_extract_payment_method($text): ?string {
    if (preg_match('/\b(bar|cash|barzahlung)\b/iu', $text)) {
        return 'cash';
    }
    if (preg_match('/\b(überweisung|ueberweisung|banküberweisung|sepa|wire\s*transfer)\b/iu', $text)) {
        return 'bank_transfer';
    }
    if (preg_match('/\bIBAN\b/iu', $text) || preg_match('/\bAT\d{2}\s?\d{4}/u', $text)) {
        return 'bank_transfer';
    }
    return null;
}

function expense_ocr_extract_supplier($text): ?string {
    $lines = preg_split("/\r\n|\n|\r/", (string) $text);
    $company = null;
    $fallback = null;
    foreach ($lines as $index => $line) {
        $line = trim(preg_replace('/\s+/', ' ', (string) $line));
        if (strlen($line) < 3 || strlen($line) > 90) {
            continue;
        }
        if (preg_match('/^\d+([.,]\d+)?$/', $line)) {
            continue;
        }
        if (preg_match('/(rechnung|beleg|summe|gesamt|datum|ust|mwst|kasse|bank|iban|seite|page|uid|tel\.?|fax|www\.|http|zahlbar|netto|brutto|gutschrift)/iu', $line)) {
            continue;
        }
        if (preg_match('/\b(GmbH|OG|KG|AG|e\.?\s*U\.?|GesmbH|s\.r\.o\.|d\.o\.o\.|Ltd|Inc)\b/iu', $line)) {
            $company = $line;
            break;
        }
        if ($fallback === null && $index < 12) {
            $fallback = $line;
        }
    }
    return $company ?: $fallback;
}

function expense_ocr_extract_document_type($text): string {
    $head = substr((string) $text, 0, 500);
    $headCredit = (bool) preg_match('/\b(lieferanten[-\s]?gutschrift|gutschrift|credit\s*note|gutschriftsanzeige)\b/iu', $head);
    $headInvoice = (bool) preg_match('/\b(rechnung|invoice|eingangsrechnung|faktura)\b/iu', $head);
    if ($headCredit && !$headInvoice) {
        return 'supplier_credit';
    }
    return 'expense';
}

function expense_ocr_extract_money_candidates($text) {
    $vals = [];
    if (preg_match_all('/\b\d{1,3}(?:\.\d{3})*,\d{2}\b/u', (string) $text, $m)) {
        foreach ($m[0] as $s) {
            $v = expense_ocr_to_float($s);
            if ($v > 0) {
                $vals[] = $v;
            }
        }
    }
    if ($vals === [] && preg_match_all('/\b\d+,\d{2}\b/u', (string) $text, $m)) {
        foreach ($m[0] as $s) {
            $v = expense_ocr_to_float($s);
            if ($v > 0) {
                $vals[] = $v;
            }
        }
    }
    return $vals;
}

function expense_ocr_to_float($value) {
    $v = trim((string) $value);
    $v = preg_replace('/\s*(?:€|EUR)\s*/iu', '', $v);
    $v = str_replace(' ', '', $v);
    if (strpos($v, ',') !== false && strpos($v, '.') !== false) {
        if (strrpos($v, ',') > strrpos($v, '.')) {
            $v = str_replace('.', '', $v);
            $v = str_replace(',', '.', $v);
        } else {
            $v = str_replace(',', '', $v);
        }
    } elseif (strpos($v, ',') !== false) {
        $v = str_replace(',', '.', $v);
    }
    return round(floatval($v), 2);
}

function expense_ocr_calculate_confidence($parsed, $engine) {
    $score = 10;
    if ($engine === 'helix') $score += 35;
    elseif ($engine !== 'none') $score += 20;
    if (!empty($parsed['receipt_number'])) $score += 15;
    if (!empty($parsed['date'])) $score += 10;
    if (!empty($parsed['supplier'])) $score += 10;
    if (!empty($parsed['supplier_vat_id'])) $score += 10;
    if (!empty($parsed['amount'])) $score += 15;
    if (!empty($parsed['tax_amount'])) $score += 5;
    if (!empty($parsed['total_amount'])) $score += 5;
    if (!empty($parsed['tax_rate'])) $score += 5;
    return min(98, $score);
}

function expense_ocr_empty_result() {
    return array_merge(expense_ocr_empty_fields(), [
        'raw_text' => '',
        'engine' => 'none',
        'confidence' => 0,
        'ai_used' => false,
        'ai_error' => null,
    ]);
}
