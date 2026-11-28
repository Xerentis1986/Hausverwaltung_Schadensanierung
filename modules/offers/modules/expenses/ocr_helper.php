<?php
/**
 * Beleg-OCR mit robusten Fallbacks und Feldextraktion.
 * Best-Practice: Pflichtfelder erkennen, Confidence liefern, manuelle Prüfung ermöglichen.
 */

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
    $parsed['confidence'] = expense_ocr_calculate_confidence($parsed, $engine);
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
    $res = [
        'amount' => null,          // standardmäßig Netto-Betrag
        'total_amount' => null,    // Brutto
        'tax_amount' => null,
        'tax_rate' => null,
        'date' => null,
        'supplier' => null,
        'supplier_vat_id' => null,
        'receipt_number' => null,
        'payment_method' => null
    ];

    $text = (string)$text;
    if (trim($text) === '') {
        return $res;
    }

    // Datum
    if (preg_match('/\b(\d{1,2})[.\-\/](\d{1,2})[.\-\/](20\d{2})\b/u', $text, $dm)) {
        $res['date'] = sprintf('%04d-%02d-%02d', (int)$dm[3], (int)$dm[2], (int)$dm[1]);
    }

    // UID/VAT
    if (preg_match('/\b([A-Z]{2}\s?[A-Z0-9]{8,14})\b/u', strtoupper($text), $vm)) {
        $res['supplier_vat_id'] = preg_replace('/\s+/', '', $vm[1]);
    }

    // Beleg-/Rechnungsnummer
    if (preg_match('/(?:Rechnungs?\s*nr\.?|Beleg\s*nr\.?|Rechnung\s*#|Inv(?:oice)?\s*no\.?)\s*[:#]?\s*([A-Z0-9\-\/]{4,40})/iu', $text, $rm)) {
        $res['receipt_number'] = trim($rm[1]);
    } elseif (preg_match('/\b[A-Z]{1,4}[-\/]\d{3,}\b/u', $text, $rm2)) {
        $res['receipt_number'] = trim($rm2[0]);
    }

    // Beträge
    $amountCandidates = expense_ocr_extract_money_candidates($text);
    if (!empty($amountCandidates)) {
        $res['total_amount'] = max($amountCandidates);
    }
    if (preg_match('/(?:Netto|Zwischensumme|Summe\s*netto)\s*[: ]\s*([0-9\.\,]+)\s*(?:€|EUR)?/iu', $text, $nm)) {
        $res['amount'] = expense_ocr_to_float($nm[1]);
    }
    if (preg_match('/(?:MwSt|USt|Umsatzsteuer|VAT)[^0-9\-]*([0-9\.\,]+)\s*(?:€|EUR)?/iu', $text, $tm)) {
        $res['tax_amount'] = expense_ocr_to_float($tm[1]);
    }
    if (preg_match('/(?:MwSt|USt|Umsatzsteuer|VAT)[^0-9]{0,20}([0-9]{1,2}(?:[\,\.][0-9]{1,2})?)\s*%/iu', $text, $tr)) {
        $res['tax_rate'] = expense_ocr_to_float($tr[1]);
    }
    if (preg_match('/(?:Gesamt|Total|Brutto|Endbetrag)\s*[: ]\s*([0-9\.\,]+)\s*(?:€|EUR)?/iu', $text, $gm)) {
        $res['total_amount'] = expense_ocr_to_float($gm[1]);
    }

    // Plausibilitäts-Fallbacks
    if ($res['amount'] === null && $res['total_amount'] !== null && $res['tax_amount'] !== null) {
        $res['amount'] = max(0, round($res['total_amount'] - $res['tax_amount'], 2));
    }
    if ($res['tax_amount'] === null && $res['amount'] !== null && $res['total_amount'] !== null) {
        $res['tax_amount'] = max(0, round($res['total_amount'] - $res['amount'], 2));
    }
    if ($res['amount'] === null && $res['total_amount'] !== null) {
        // Falls nur ein Betrag erkannt wird, als Netto verwenden (bestehendes Formularverhalten)
        $res['amount'] = $res['total_amount'];
    }
    if ($res['tax_rate'] === null && $res['amount'] && $res['tax_amount']) {
        $res['tax_rate'] = $res['amount'] > 0 ? round(($res['tax_amount'] / $res['amount']) * 100, 2) : null;
    }

    // Zahlungsart heuristisch
    if (preg_match('/\b(bar|cash|barzahlung)\b/iu', $text)) {
        $res['payment_method'] = 'cash';
    } elseif (preg_match('/\b(überweisung|ueberweisung|bank|iban|sepa|wire)\b/iu', $text)) {
        $res['payment_method'] = 'bank_transfer';
    }

    // Lieferant: erste sinnvolle Textzeile
    $lines = preg_split("/\r\n|\n|\r/", $text);
    foreach ($lines as $line) {
        $line = trim((string)$line);
        if (strlen($line) < 3 || strlen($line) > 90) {
            continue;
        }
        if (preg_match('/^\d+$/', $line)) {
            continue;
        }
        if (preg_match('/(rechnung|beleg|summe|gesamt|datum|ust|mwst|kasse|bank|iban)/iu', $line)) {
            continue;
        }
        $res['supplier'] = $line;
        break;
    }

    return $res;
}

function expense_ocr_extract_money_candidates($text) {
    if (!preg_match_all('/\b\d{1,3}(?:\.\d{3})*,\d{2}\b/u', (string)$text, $m)) {
        return [];
    }
    $vals = [];
    foreach ($m[0] as $s) {
        $v = expense_ocr_to_float($s);
        if ($v > 0) {
            $vals[] = $v;
        }
    }
    return $vals;
}

function expense_ocr_to_float($value) {
    $v = trim((string)$value);
    $v = str_replace(['€', 'EUR', ' '], '', $v);
    $v = str_replace('.', '', $v);
    $v = str_replace(',', '.', $v);
    return round(floatval($v), 2);
}

function expense_ocr_calculate_confidence($parsed, $engine) {
    $score = 10;
    if ($engine !== 'none') $score += 20;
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
        'raw_text' => '',
        'engine' => 'none',
        'confidence' => 0
    ];
}
