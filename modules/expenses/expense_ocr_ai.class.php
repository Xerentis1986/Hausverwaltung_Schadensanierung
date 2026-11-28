<?php
/**
 * Belegauswertung über die bereits verdrahtete Helix-KI (gleiche Settings + Client).
 */
declare(strict_types=1);

require_once __DIR__ . '/../assistant/assistant_settings.class.php';
require_once __DIR__ . '/../assistant/assistant_llm.class.php';

class ExpenseOcrAi
{
    private const MAX_TEXT_CHARS = 1800;
    private const MAX_IMAGE_BYTES = 3500000;

    public static function isAvailable(): bool
    {
        return AssistantLlm::isConfigured();
    }

    /**
     * @return array{ok:bool,fields?:array<string,mixed>,message?:string,engine?:string}
     */
    public static function extract(string $absolutePath, string $rawText, string $ext): array
    {
        if (!self::isAvailable()) {
            return [
                'ok' => false,
                'message' => 'Helix ist nicht aktiv oder nicht konfiguriert. Bitte Felder manuell prüfen.',
            ];
        }

        $text = self::clipText($rawText);
        $imagePart = self::modelAcceptsImages() ? self::buildImagePart($absolutePath, $ext) : null;
        $prompt = self::userPrompt($text, $imagePart !== null);
        $textMessages = [
            ['role' => 'system', 'content' => self::systemPrompt()],
            ['role' => 'user', 'content' => $prompt],
        ];

        $result = $imagePart === null
            ? AssistantLlm::chat($textMessages, [], 0.1, true)
            : AssistantLlm::chat([
                ['role' => 'system', 'content' => self::systemPrompt()],
                ['role' => 'user', 'content' => [$imagePart, ['type' => 'text', 'text' => $prompt]]],
            ], [], 0.1, true);

        $parsed = !empty($result['ok']) ? self::parseJsonContent($result['content'] ?? null) : null;
        if ($parsed === null) {
            $result = AssistantLlm::chat($textMessages, [], 0.0, true);
            $parsed = !empty($result['ok']) ? self::parseJsonContent($result['content'] ?? null) : null;
        }

        if ($parsed === null) {
            return [
                'ok' => false,
                'message' => trim((string) ($result['message'] ?? '')) !== '' && empty($result['ok'])
                    ? (string) $result['message']
                    : 'Helix-Antwort war kein gültiges JSON. Bitte Felder manuell prüfen.',
            ];
        }

        return [
            'ok' => true,
            'fields' => self::normalizeFields($parsed),
            'engine' => 'helix',
        ];
    }

    private static function modelAcceptsImages(): bool
    {
        $model = strtolower(AssistantSettings::getModel());
        return preg_match('/llava|vision|qwen[0-9.]*-vl|gpt-4o|gpt-4\.1|gemini|pixtral|minicpm-v|moondream/', $model) === 1;
    }

    private static function systemPrompt(): string
    {
        return <<<'PROMPT'
Du liest österreichische Eingangsbelege (Rechnung oder Lieferanten-Gutschrift).
Antworte ausschließlich mit einem JSON-Objekt, ohne Markdown und ohne Erklärung.

Regeln:
- Rechnungsdatum, nicht Fälligkeit, Leistungsdatum oder Zahlungsziel.
- Lieferant ist der Aussteller, nicht der Empfänger.
- Beträge als Zahlen mit Punkt als Dezimaltrenner.
- document_type ist "supplier_credit" nur wenn der Beleg selbst eine Lieferanten-Gutschrift / Credit Note ist.
  Steht "Gutschrift" nur als Hinweis auf einer Rechnung, bleibt document_type "expense".
- iban nur setzen, wenn sie wirklich auf dem Beleg steht (auch aus EPC/QR/Girocode). Sonst null.
- Unsichere Felder als null, nichts erfinden.

Antworte nur mit diesem JSON. Unbekannte Werte bleiben null. Datum als YYYY-MM-DD. document_type ist expense oder supplier_credit. payment_method ist cash, bank_transfer oder null.
{"supplier":null,"supplier_vat_id":null,"receipt_number":null,"invoice_date":null,"net_amount":null,"tax_rate":null,"tax_amount":null,"gross_amount":null,"currency":null,"document_type":"expense","payment_method":null,"iban":null}
PROMPT;
    }

    private static function userPrompt(string $text, bool $hasImage): string
    {
        $intro = $hasImage
            ? "Werte den Beleg aus (Bild und/oder Text). Textauszug:"
            : "Werte den folgenden Belegtext aus:";
        if ($text === '') {
            return $hasImage
                ? 'Werte den Beleg aus dem Bild aus. Es liegt kein maschinenlesbarer Text vor.'
                : 'Kein Text erkannt. Gib das JSON mit möglichst vielen null-Feldern zurück.';
        }
        return $intro . "\n\n" . $text;
    }

    private static function clipText(string $text): string
    {
        $text = trim($text);
        if ($text === '') {
            return '';
        }
        if (function_exists('mb_substr')) {
            return mb_substr($text, 0, self::MAX_TEXT_CHARS);
        }
        return substr($text, 0, self::MAX_TEXT_CHARS);
    }

    /**
     * @return array{type:string,image_url:array{url:string}}|null
     */
    private static function buildImagePart(string $absolutePath, string $ext): ?array
    {
        $imagePath = self::resolveImagePath($absolutePath, $ext);
        if ($imagePath === null || !is_readable($imagePath)) {
            return null;
        }

        $bytes = @filesize($imagePath);
        if (!is_int($bytes) || $bytes < 32 || $bytes > self::MAX_IMAGE_BYTES) {
            if ($imagePath !== $absolutePath) {
                @unlink($imagePath);
            }
            return null;
        }

        $raw = @file_get_contents($imagePath);
        if ($imagePath !== $absolutePath) {
            @unlink($imagePath);
        }
        if (!is_string($raw) || $raw === '') {
            return null;
        }

        $mime = self::mimeForExt(strtolower(pathinfo($imagePath, PATHINFO_EXTENSION)));
        return [
            'type' => 'image_url',
            'image_url' => [
                'url' => 'data:' . $mime . ';base64,' . base64_encode($raw),
            ],
        ];
    }

    private static function resolveImagePath(string $absolutePath, string $ext): ?string
    {
        $ext = strtolower($ext);
        if (in_array($ext, ['png', 'jpg', 'jpeg', 'gif', 'webp'], true)) {
            return $absolutePath;
        }
        if ($ext !== 'pdf' || !class_exists('Imagick')) {
            return null;
        }
        try {
            $tmp = tempnam(sys_get_temp_dir(), 'ocr_ai_');
            if ($tmp === false) {
                return null;
            }
            @unlink($tmp);
            $tmp .= '.png';
            $img = new Imagick();
            $img->setResolution(160, 160);
            $img->readImage($absolutePath . '[0]');
            $img->setImageFormat('png');
            $img->writeImage($tmp);
            $img->clear();
            $img->destroy();
            return is_file($tmp) ? $tmp : null;
        } catch (Throwable $e) {
            return null;
        }
    }

    private static function mimeForExt(string $ext): string
    {
        return match ($ext) {
            'jpg', 'jpeg' => 'image/jpeg',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
            default => 'image/png',
        };
    }

    /**
     * @return array<string,mixed>|null
     */
    private static function parseJsonContent(?string $content): ?array
    {
        if (!is_string($content)) {
            return null;
        }
        $content = trim($content);
        if ($content === '') {
            return null;
        }
        $content = preg_replace('/```(?:json)?/i', '', $content) ?? $content;
        $content = trim($content);
        $object = self::extractJsonObject($content);
        if ($object === null) {
            return null;
        }
        $parsed = json_decode($object, true);
        if (!is_array($parsed)) {
            $object = preg_replace('/,\s*([}\]])/', '$1', $object) ?? $object;
            $parsed = json_decode($object, true);
        }
        return is_array($parsed) ? $parsed : null;
    }

    private static function extractJsonObject(string $content): ?string
    {
        $start = strpos($content, '{');
        if ($start === false) {
            return null;
        }
        $depth = 0;
        $length = strlen($content);
        $inString = false;
        $escape = false;
        for ($i = $start; $i < $length; $i++) {
            $char = $content[$i];
            if ($inString) {
                if ($escape) {
                    $escape = false;
                    continue;
                }
                if ($char === '\\') {
                    $escape = true;
                    continue;
                }
                if ($char === '"') {
                    $inString = false;
                }
                continue;
            }
            if ($char === '"') {
                $inString = true;
                continue;
            }
            if ($char === '{') {
                $depth++;
            } elseif ($char === '}') {
                $depth--;
                if ($depth === 0) {
                    return substr($content, $start, $i - $start + 1);
                }
            }
        }
        return null;
    }

    /**
     * @param array<string,mixed> $raw
     * @return array<string,mixed>
     */
    private static function normalizeFields(array $raw): array
    {
        $date = self::normalizeDate($raw['invoice_date'] ?? ($raw['date'] ?? null));
        $docType = strtolower(trim((string) ($raw['document_type'] ?? 'expense')));
        if ($docType !== 'supplier_credit') {
            $docType = 'expense';
        }
        $pay = strtolower(trim((string) ($raw['payment_method'] ?? '')));
        if (!in_array($pay, ['cash', 'bank_transfer'], true)) {
            $pay = null;
        }
        $currency = strtoupper(trim((string) ($raw['currency'] ?? '')));
        if ($currency === '') {
            $currency = null;
        }

        return [
            'supplier' => self::nullableString($raw['supplier'] ?? ($raw['supplier_name'] ?? null)),
            'supplier_vat_id' => self::nullableString($raw['supplier_vat_id'] ?? null),
            'receipt_number' => self::nullableString($raw['receipt_number'] ?? null),
            'date' => $date,
            'amount' => self::nullableNumber($raw['net_amount'] ?? ($raw['amount'] ?? null)),
            'tax_rate' => self::nullableNumber($raw['tax_rate'] ?? null),
            'tax_amount' => self::nullableNumber($raw['tax_amount'] ?? null),
            'total_amount' => self::nullableNumber($raw['gross_amount'] ?? ($raw['total_amount'] ?? null)),
            'currency' => $currency,
            'document_type' => $docType,
            'payment_method' => $pay,
            'iban' => self::normalizeIban($raw['iban'] ?? null),
        ];
    }

    private static function nullableString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $text = trim((string) $value);
        if ($text === '' || strcasecmp($text, 'null') === 0) {
            return null;
        }
        return $text;
    }

    private static function nullableNumber(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (is_string($value)) {
            $value = str_replace([' ', '€', 'EUR'], '', $value);
            if (strpos($value, ',') !== false && strpos($value, '.') !== false) {
                if (strrpos($value, ',') > strrpos($value, '.')) {
                    $value = str_replace('.', '', $value);
                    $value = str_replace(',', '.', $value);
                } else {
                    $value = str_replace(',', '', $value);
                }
            } elseif (strpos($value, ',') !== false) {
                $value = str_replace(',', '.', $value);
            }
        }
        if (!is_numeric($value)) {
            return null;
        }
        return round((float) $value, 2);
    }

    private static function normalizeDate(mixed $value): ?string
    {
        $text = self::nullableString($value);
        if ($text === null) {
            return null;
        }
        if (preg_match('/^(20\d{2})-(\d{2})-(\d{2})$/', $text, $m) === 1) {
            return checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $text : null;
        }
        if (preg_match('/^(\d{1,2})[.\-\/](\d{1,2})[.\-\/](20\d{2})$/', $text, $m) === 1) {
            $year = (int) $m[3];
            $month = (int) $m[2];
            $day = (int) $m[1];
            return checkdate($month, $day, $year)
                ? sprintf('%04d-%02d-%02d', $year, $month, $day)
                : null;
        }
        return null;
    }

    private static function normalizeIban(mixed $value): ?string
    {
        $text = self::nullableString($value);
        if ($text === null) {
            return null;
        }
        $iban = strtoupper(preg_replace('/\s+/', '', $text) ?? '');
        if (preg_match('/^[A-Z]{2}\d{2}[A-Z0-9]{10,30}$/', $iban) !== 1) {
            return null;
        }
        return $iban;
    }
}
