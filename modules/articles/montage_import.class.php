<?php
/**
 * Import der Montagepreisliste (.xlsx)
 *
 * Liest eine Excel-Datei (Montagepreisliste) ohne externe Bibliotheken ein
 * (ZipArchive + DOMDocument) und legt die Positionen als Dienstleistungs-
 * Artikel an. Die Preise werden als kundenspezifische Preise
 * (customer_article_prices) für den gewählten Kunden hinterlegt.
 */

require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/article_pricing.class.php';

class MontagePreisImporter
{
    /**
     * Liest die XLSX-Datei und liefert die erkannten Positionen.
     *
     * @return array{rows: array<int, array<string, mixed>>, customer_hint: string}
     */
    public static function parseXlsx(string $path): array
    {
        if (!class_exists('ZipArchive')) {
            throw new RuntimeException('Die PHP-Erweiterung "zip" ist nicht aktiviert – XLSX kann nicht gelesen werden.');
        }
        if (!is_file($path)) {
            throw new RuntimeException('Datei nicht gefunden: ' . $path);
        }

        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            throw new RuntimeException('Die Datei konnte nicht geöffnet werden – ist es eine gültige .xlsx-Datei?');
        }

        try {
            $sheetPath = self::firstWorksheetPath($zip);
            $sharedXml = $zip->getFromName('xl/sharedStrings.xml');
            $shared = ($sharedXml !== false) ? self::parseSharedStrings($sharedXml) : [];

            $sheetXml = $zip->getFromName($sheetPath);
            if ($sheetXml === false) {
                throw new RuntimeException('Arbeitsblatt in der XLSX-Datei nicht gefunden.');
            }
            $grid = self::parseSheet($sheetXml, $shared);
        } finally {
            $zip->close();
        }

        return self::extractRows($grid);
    }

    /**
     * Importiert die Positionen als Montage-Artikel + Kundenpreise.
     *
     * @param array<int, array<string, mixed>> $rows
     * @return array<string, mixed>
     */
    public static function import(int $customerId, array $rows, ?int $userId = null): array
    {
        if ($customerId <= 0) {
            return ['success' => false, 'message' => 'Bitte einen Kunden auswählen.'];
        }
        if (empty($rows)) {
            return ['success' => false, 'message' => 'Keine Positionen zum Importieren gefunden.'];
        }

        ArticlePricing::ensureSchema();
        $hasCustomerPrices = db()->tableExists('customer_article_prices');
        $categoryId = self::ensureMontageCategory();

        $created = 0;
        $updated = 0;
        $priceRows = 0;

        db()->beginTransaction();
        try {
            foreach ($rows as $row) {
                $name = trim((string) ($row['name'] ?? ''));
                if ($name === '') {
                    continue;
                }
                $price = round((float) ($row['price'] ?? 0), 4);
                $unit = trim((string) ($row['unit'] ?? 'Stk'));
                if ($unit === '') {
                    $unit = 'Stk';
                }
                if (mb_strlen($unit) > 20) {
                    $unit = mb_substr($unit, 0, 20);
                }
                $description = trim((string) ($row['description'] ?? ''));

                $existing = db()->fetchOne(
                    'SELECT id, article_number FROM articles WHERE name = ? AND is_service = 1 LIMIT 1',
                    [$name]
                );

                if ($existing) {
                    $articleId = (int) $existing['id'];
                    // Nur durch diesen Import verwaltete Artikel (MON…) im Stamm aktualisieren,
                    // fremde Dienstleistungsartikel nicht überschreiben.
                    if (strncmp((string) $existing['article_number'], 'MON', 3) === 0) {
                        db()->update('articles', [
                            'description'   => $description !== '' ? $description : null,
                            'unit'          => $unit,
                            'selling_price' => $price,
                            'category_id'   => $categoryId,
                            'is_service'    => 1,
                            'is_active'     => 1,
                        ], 'id = ?', [$articleId]);
                        $updated++;
                    }
                } else {
                    $articleNumber = self::nextArticleNumber();
                    $articleId = (int) db()->insert('articles', [
                        'article_number' => $articleNumber,
                        'name'           => $name,
                        'description'    => $description !== '' ? $description : null,
                        'category_id'    => $categoryId,
                        'purchase_price' => 0,
                        'selling_price'  => $price,
                        'cost_price'     => 0,
                        'unit'           => $unit,
                        'tax_rate'       => 20,
                        'stock_quantity' => 0,
                        'is_active'      => 1,
                        'is_service'     => 1,
                    ]);
                    $created++;
                }

                if ($hasCustomerPrices && $articleId > 0) {
                    $existsPrice = db()->fetchOne(
                        'SELECT id FROM customer_article_prices WHERE customer_id = ? AND article_id = ?',
                        [$customerId, $articleId]
                    );
                    $priceData = [
                        'customer_id' => $customerId,
                        'article_id'  => $articleId,
                        'unit_price'  => $price,
                        'note'        => 'Import Montagepreisliste',
                    ];
                    if ($existsPrice) {
                        db()->update('customer_article_prices', $priceData, 'id = ?', [(int) $existsPrice['id']]);
                    } else {
                        db()->insert('customer_article_prices', $priceData);
                    }
                    $priceRows++;
                }
            }
            db()->commit();
        } catch (Exception $e) {
            db()->rollback();
            return ['success' => false, 'message' => 'Import-Fehler: ' . $e->getMessage()];
        }

        return [
            'success'  => true,
            'created'  => $created,
            'updated'  => $updated,
            'prices'   => $priceRows,
            'message'  => sprintf(
                '%d Montageartikel neu angelegt, %d aktualisiert, %d Kundenpreise gesetzt.',
                $created,
                $updated,
                $priceRows
            ),
        ];
    }

    // ------------------------------------------------------------------
    // XLSX-Parsing (intern)
    // ------------------------------------------------------------------

    private static function firstWorksheetPath(ZipArchive $zip): string
    {
        $candidates = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = (string) $zip->getNameIndex($i);
            if (preg_match('~^xl/worksheets/sheet\d+\.xml$~', $name)) {
                $candidates[] = $name;
            }
        }
        if (empty($candidates)) {
            throw new RuntimeException('Keine Arbeitsblätter in der XLSX-Datei gefunden.');
        }
        natsort($candidates);
        return (string) reset($candidates);
    }

    /**
     * @return array<int, string>
     */
    private static function parseSharedStrings(string $xml): array
    {
        $dom = self::loadXml($xml);
        $out = [];
        foreach ($dom->getElementsByTagName('si') as $si) {
            $text = '';
            foreach ($si->getElementsByTagName('t') as $t) {
                $text .= $t->textContent;
            }
            $out[] = $text;
        }
        return $out;
    }

    /**
     * @param array<int, string> $shared
     * @return array<int, array<string, string>> row-number => (column-letter => value)
     */
    private static function parseSheet(string $xml, array $shared): array
    {
        $dom = self::loadXml($xml);
        $rows = [];
        foreach ($dom->getElementsByTagName('row') as $rowEl) {
            /** @var DOMElement $rowEl */
            $r = (int) $rowEl->getAttribute('r');
            if ($r <= 0) {
                continue;
            }
            $cells = [];
            foreach ($rowEl->getElementsByTagName('c') as $c) {
                /** @var DOMElement $c */
                $ref = (string) $c->getAttribute('r');
                $col = preg_replace('~\d+~', '', $ref);
                if ($col === '') {
                    continue;
                }
                $value = self::cellValue($c, (string) $c->getAttribute('t'), $shared);
                if ($value !== '') {
                    $cells[$col] = $value;
                }
            }
            if (!empty($cells)) {
                $rows[$r] = $cells;
            }
        }
        ksort($rows);
        return $rows;
    }

    /**
     * @param array<int, string> $shared
     */
    private static function cellValue(DOMElement $c, string $type, array $shared): string
    {
        if ($type === 'inlineStr') {
            $text = '';
            foreach ($c->getElementsByTagName('t') as $t) {
                $text .= $t->textContent;
            }
            return $text;
        }

        $vNodes = $c->getElementsByTagName('v');
        if ($vNodes->length === 0) {
            if ($c->getElementsByTagName('is')->length > 0) {
                $text = '';
                foreach ($c->getElementsByTagName('t') as $t) {
                    $text .= $t->textContent;
                }
                return $text;
            }
            return '';
        }

        $raw = (string) $vNodes->item(0)->textContent;
        if ($type === 's') {
            return $shared[(int) $raw] ?? '';
        }
        return $raw;
    }

    private static function loadXml(string $xml): DOMDocument
    {
        $dom = new DOMDocument();
        $prev = libxml_use_internal_errors(true);
        $dom->loadXML($xml, LIBXML_NOENT | LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        return $dom;
    }

    /**
     * Erkennt die Kopfzeile (Beschreibung/Einheit/Preis/Kunde) und liest die Positionen.
     *
     * @param array<int, array<string, string>> $grid
     * @return array{rows: array<int, array<string, mixed>>, customer_hint: string}
     */
    private static function extractRows(array $grid): array
    {
        $headerRow = null;
        $cols = ['desc' => null, 'unit' => null, 'price' => null, 'cust' => null];

        foreach ($grid as $r => $cells) {
            $map = ['desc' => null, 'unit' => null, 'price' => null, 'cust' => null];
            foreach ($cells as $col => $val) {
                $norm = mb_strtolower(trim($val));
                if ($norm === 'preis') {
                    $map['price'] = $col;
                } elseif ($norm === 'einheit') {
                    $map['unit'] = $col;
                } elseif (mb_strpos($norm, 'beschreibung') !== false) {
                    $map['desc'] = $col;
                } elseif ($norm === 'kunde') {
                    $map['cust'] = $col;
                }
            }
            if ($map['price'] !== null && ($map['unit'] !== null || $map['desc'] !== null)) {
                $headerRow = $r;
                $cols = $map;
                break;
            }
        }

        if ($headerRow === null) {
            throw new RuntimeException('Kopfzeile mit "Beschreibung der Montageart" / "Einheit" / "Preis" nicht gefunden.');
        }

        $descCol = $cols['desc'] ?? 'A';
        $priceCol = $cols['price'];
        $unitCol = $cols['unit'];
        $custCol = $cols['cust'];

        $rows = [];
        $customerHint = '';
        foreach ($grid as $r => $cells) {
            if ($r <= $headerRow) {
                continue;
            }
            $descRaw = trim((string) ($cells[$descCol] ?? ''));
            if ($descRaw === '') {
                continue;
            }
            $priceRaw = $priceCol !== null ? trim((string) ($cells[$priceCol] ?? '')) : '';
            if ($priceRaw === '') {
                continue; // Zeilen ohne Preis (z. B. Zwischenüberschriften) überspringen
            }

            $unit = $unitCol !== null ? trim((string) ($cells[$unitCol] ?? '')) : '';
            if ($custCol !== null && $customerHint === '') {
                $customerHint = trim((string) ($cells[$custCol] ?? ''));
            }

            $rows[] = [
                'name'        => self::firstLine($descRaw),
                'description' => $descRaw,
                'unit'        => $unit !== '' ? $unit : 'Stk',
                'price'       => self::parseNumber($priceRaw),
            ];
        }

        return ['rows' => $rows, 'customer_hint' => $customerHint];
    }

    private static function firstLine(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        foreach (explode("\n", $text) as $line) {
            $line = trim($line);
            if ($line !== '') {
                return mb_substr($line, 0, 200);
            }
        }
        return mb_substr(trim($text), 0, 200);
    }

    private static function parseNumber(string $s): float
    {
        $s = trim($s);
        if ($s === '') {
            return 0.0;
        }
        // Währungszeichen und (geschützte) Leerzeichen entfernen
        $s = str_replace(["\xc2\xa0", '€', ' '], '', $s);
        if (strpos($s, ',') !== false) {
            // Deutsches Format: Komma = Dezimaltrenner, Punkt = Tausendertrenner
            $s = str_replace('.', '', $s);
            $s = str_replace(',', '.', $s);
        }
        if (!is_numeric($s)) {
            $s = preg_replace('~[^0-9.\-]~', '', $s);
        }
        return ($s === '' || !is_numeric($s)) ? 0.0 : (float) $s;
    }

    // ------------------------------------------------------------------
    // Stammdaten-Helfer
    // ------------------------------------------------------------------

    private static function ensureMontageCategory(): ?int
    {
        if (!db()->tableExists('article_categories')) {
            return null;
        }
        $row = db()->fetchOne('SELECT id FROM article_categories WHERE name = ? LIMIT 1', ['Montage']);
        if ($row) {
            return (int) $row['id'];
        }
        try {
            return (int) db()->insert('article_categories', [
                'name'        => 'Montage',
                'description' => 'Montageleistungen (Import Montagepreisliste)',
            ]);
        } catch (Exception $e) {
            return null;
        }
    }

    private static function nextArticleNumber(): string
    {
        $row = db()->fetchOne(
            "SELECT MAX(CAST(SUBSTRING(article_number, 4) AS UNSIGNED)) AS m
             FROM articles WHERE article_number REGEXP '^MON[0-9]+$'"
        );
        $next = (int) ($row['m'] ?? 0) + 1;
        return 'MON' . str_pad((string) $next, 5, '0', STR_PAD_LEFT);
    }
}
