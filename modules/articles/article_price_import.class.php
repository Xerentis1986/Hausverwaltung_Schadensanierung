<?php
/**
 * Import von Artikel-Preislisten (ERPNext/XLSX, Fluidra/PDF)
 */

require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/article.class.php';
require_once __DIR__ . '/../settings/settings.class.php';

class ArticlePriceImport
{
    public const FORMAT_ERPNEXT_XLSX = 'erpnext_xlsx';
    public const FORMAT_FLUIDRA_PDF = 'fluidra_pdf';
    public const FORMAT_INVERQUARK_XLSX = 'inverquark_xlsx';
    public const FORMAT_TEMPLATE_CSV = 'template_csv';
    public const FORMAT_TEMPLATE_XLSX = 'template_xlsx';

    /** @return list<string> */
    public static function getSupportedFormats(): array
    {
        return [
            self::FORMAT_ERPNEXT_XLSX,
            self::FORMAT_FLUIDRA_PDF,
            self::FORMAT_INVERQUARK_XLSX,
            self::FORMAT_TEMPLATE_CSV,
            self::FORMAT_TEMPLATE_XLSX,
        ];
    }

    /**
     * Spalten der Importvorlage (CSV/XLSX) – Reihenfolge für Download.
     *
     * @return list<string>
     */
    public static function getTemplateHeaders(): array
    {
        return [
            'artikelnummer',
            'bezeichnung',
            'beschreibung',
            'artikelgruppe',
            'lieferant',
            'lieferanten_artikelnummer',
            'hersteller_teile_nr',
            'barcode',
            'einheit',
            'verkaufseinheit',
            'listenpreis',
            'ek_preis',
            'vk_preis',
            'rabatt_prozent',
            'rabattgruppe',
            'mwst_satz',
            'lagerbestand',
            'meldebestand',
            'mindestbestellmenge',
            'mindest_verkaufsmenge',
            'gewicht_kg',
            'einkauf_erlaubt',
            'verkauf_erlaubt',
            'aktiv',
            'dienstleistung',
            'webshop',
            'vk_aufschlag_prozent',
            'preis_rubrik',
            'gueltig_ab',
            'gueltig_bis',
            'staffel1_menge',
            'staffel1_preis',
            'staffel2_menge',
            'staffel2_preis',
            'staffel3_menge',
            'staffel3_preis',
            'notizen',
        ];
    }

    public static function generateTemplateCsv(): string
    {
        $headers = self::getTemplateHeaders();
        $example = [
            'ART-1001',
            'Beispiel-Artikel',
            'Optionale Beschreibung',
            'Pool-Chemie',
            'Muster Lieferant GmbH',
            'LIEF-1001',
            'HER-7788',
            '9001234567890',
            'Stk',
            'Stk',
            '49,90',
            '29,90',
            '39,90',
            '40',
            'A',
            '20',
            '10',
            '2',
            '1',
            '1',
            '0,5',
            'ja',
            'ja',
            'ja',
            'nein',
            'nein',
            '25',
            '',
            '01.01.2026',
            '31.12.2026',
            '',
            '',
            '',
            '',
            '',
            '',
            'Import-Hinweis',
        ];
        $lines = [];
        $lines[] = implode(';', $headers);
        $lines[] = implode(';', array_map(static function ($value) {
            $value = (string) $value;
            if (str_contains($value, ';') || str_contains($value, '"')) {
                return '"' . str_replace('"', '""', $value) . '"';
            }
            return $value;
        }, $example));
        return "\xEF\xBB\xBF" . implode("\r\n", $lines) . "\r\n";
    }

    public static function detectFormat(string $path, ?string $originalName = null): ?string
    {
        $name = strtolower($originalName ?? basename($path));
        if (self::endsWith($name, '.csv')) {
            return self::FORMAT_TEMPLATE_CSV;
        }
        if (self::endsWith($name, '.pdf')) {
            return self::FORMAT_FLUIDRA_PDF;
        }
        if (self::endsWith($name, '.xlsx') || self::endsWith($name, '.xls')) {
            if (self::endsWith($name, 'inverquark') || str_contains($name, 'inverquark')) {
                return self::FORMAT_INVERQUARK_XLSX;
            }
            try {
                $sheet = SimpleXlsxReader::readFirstSheet($path);
                if (self::detectInverquarkSheet($sheet)) {
                    return self::FORMAT_INVERQUARK_XLSX;
                }
                if (self::findErpNextHeaderRowIndex($sheet) !== null) {
                    return self::FORMAT_ERPNEXT_XLSX;
                }
                if (self::findTemplateHeaderRowIndex($sheet) !== null) {
                    return self::FORMAT_TEMPLATE_XLSX;
                }
            } catch (Exception $e) {
                return self::FORMAT_ERPNEXT_XLSX;
            }
            return self::FORMAT_TEMPLATE_XLSX;
        }
        return null;
    }

    private static function endsWith(string $haystack, string $needle): bool
    {
        if ($needle === '') {
            return true;
        }
        $len = strlen($needle);
        return substr($haystack, -$len) === $needle;
    }

    /**
     * @param array<string,mixed> $options
     * @return array<string,mixed>
     */
    public static function importFile(string $path, array $options = [], ?string $originalName = null): array
    {
        if (!is_readable($path)) {
            throw new Exception('Datei nicht lesbar: ' . $path);
        }

        $format = (string)($options['format'] ?? '');
        if ($format === '' || $format === 'auto' || !in_array($format, self::getSupportedFormats(), true)) {
            $format = self::detectFormat($path, $originalName);
        }
        if ($format === null) {
            throw new Exception('Unbekanntes Dateiformat. Unterstützt: CSV/XLSX (Importvorlage), ERPNext-XLSX, Inverquark-XLSX, Fluidra-PDF.');
        }

        $rows = self::parseRowsByFormat($path, $format);

        if ($rows === []) {
            throw new Exception('Keine importierbaren Artikelzeilen in der Datei gefunden.');
        }

        return self::importRows($rows, $options);
    }

    /**
     * @param array<string,mixed> $options
     * @return list<array<string,mixed>>
     */
    public static function parseFileForPreview(string $path, array $options = [], ?string $originalName = null): array
    {
        if (!is_readable($path)) {
            throw new Exception('Datei nicht lesbar: ' . $path);
        }

        $format = (string)($options['format'] ?? '');
        if ($format === '' || $format === 'auto' || !in_array($format, self::getSupportedFormats(), true)) {
            $format = self::detectFormat($path, $originalName);
        }
        if ($format === null) {
            throw new Exception('Unbekanntes Dateiformat.');
        }

        return self::parseRowsByFormat($path, $format);
    }

    public static function getFormatLabel(string $format): string
    {
        return match ($format) {
            self::FORMAT_ERPNEXT_XLSX => 'ERPNext / CF Group (XLSX)',
            self::FORMAT_FLUIDRA_PDF => 'Fluidra Nettopreisliste (PDF)',
            self::FORMAT_INVERQUARK_XLSX => 'Inverquark Preisliste (XLSX)',
            self::FORMAT_TEMPLATE_CSV => 'Importvorlage (CSV)',
            self::FORMAT_TEMPLATE_XLSX => 'Importvorlage (XLSX)',
            default => $format,
        };
    }

    private static function parseRowsByFormat(string $path, string $format): array
    {
        return match ($format) {
            self::FORMAT_ERPNEXT_XLSX => self::parseErpNextXlsx($path),
            self::FORMAT_FLUIDRA_PDF => self::parseFluidraPdf($path),
            self::FORMAT_INVERQUARK_XLSX => self::parseInverquarkXlsx($path),
            self::FORMAT_TEMPLATE_CSV => self::parseTemplateCsv($path),
            self::FORMAT_TEMPLATE_XLSX => self::parseTemplateXlsx($path),
            default => throw new Exception('Importformat nicht unterstützt: ' . $format),
        };
    }

    /**
     * @param list<array<string,mixed>> $rows
     * @param array<string,mixed> $options
     * @return array<string,mixed>
     */
    public static function importRows(array $rows, array $options = []): array
    {
        self::ensureSchema();

        $updateExisting = !empty($options['update_existing']);
        $defaultTaxRate = (float)($options['default_tax_rate'] ?? 20);
        $defaultUnit = trim((string)($options['default_unit'] ?? 'Stk')) ?: 'Stk';
        $vkSource = (string)($options['vk_source'] ?? 'calculated');
        if (!in_array($vkSource, ['calculated', 'file'], true)) {
            $vkSource = 'calculated';
        }

        $globalMarkup = self::parsePercent($options['global_markup_percent'] ?? self::globalVkMarkupPercent());
        if (isset($options['global_markup_percent']) && $options['global_markup_percent'] !== '') {
            self::saveGlobalVkMarkupPercent($globalMarkup);
        }

        $supplierMarkup = self::parseNullablePercent($options['supplier_markup_percent'] ?? null);
        $categoryMarkup = self::parseNullablePercent($options['category_markup_percent'] ?? null);
        $articleMarkup = self::parseNullablePercent($options['article_markup_percent'] ?? null);

        $stats = [
            'created' => 0,
            'updated' => 0,
            'skipped' => 0,
            'suppliers_created' => 0,
            'categories_created' => 0,
            'errors' => [],
            'total_rows' => count($rows),
        ];

        $supplierCache = [];
        $categoryCache = [];

        db()->beginTransaction();
        try {
            foreach ($rows as $idx => $row) {
                try {
                    $articleNumber = trim((string)($row['article_number'] ?? ''));
                    $name = trim((string)($row['name'] ?? ''));
                    if ($articleNumber === '' || $name === '') {
                        $stats['skipped']++;
                        continue;
                    }

                    $supplierName = trim((string)($row['supplier_name'] ?? ''));
                    $supplierId = self::resolveSupplierId(
                        $supplierName,
                        $row['supplier_data'] ?? [],
                        $supplierMarkup,
                        $supplierCache,
                        $stats
                    );

                    $categoryName = trim((string)($row['category_name'] ?? ''));
                    $categoryId = self::resolveCategoryId(
                        $categoryName,
                        $categoryMarkup,
                        $categoryCache,
                        $stats
                    );

                    $purchasePrice = self::parseMoney($row['purchase_price'] ?? 0);
                    $fileSellingPrice = self::parseMoney($row['selling_price'] ?? 0);
                    $rowTaxRaw = trim((string)($row['tax_rate'] ?? ''));
                    $rowTaxRate = $rowTaxRaw !== '' ? self::parsePercent($rowTaxRaw) : $defaultTaxRate;
                    $rowArticleMarkup = $articleMarkup;
                    $rowMarkupRaw = trim((string)($row['vk_markup_percent'] ?? ''));
                    if ($rowMarkupRaw !== '') {
                        $rowArticleMarkup = self::parsePercent($rowMarkupRaw);
                    }

                    $markupPercent = Article::resolveVkMarkupPercent(
                        null,
                        $categoryId,
                        $supplierId,
                        $rowArticleMarkup
                    );

                    if ($vkSource === 'file' && $fileSellingPrice > 0) {
                        $sellingPrice = $fileSellingPrice;
                    } else {
                        $sellingPrice = Article::calculateSellingPriceFromPurchase($purchasePrice, $markupPercent);
                    }

                    $importSource = (string)($row['import_source'] ?? $options['format'] ?? '');
                    $articleRow = self::buildArticleRowFromImport(
                        $row,
                        $categoryId,
                        $supplierId,
                        $purchasePrice,
                        $sellingPrice,
                        $rowTaxRate,
                        $defaultUnit,
                        $rowArticleMarkup,
                        $importSource
                    );

                    $existing = db()->fetchOne('SELECT id FROM articles WHERE article_number = ?', [$articleNumber]);
                    if ($existing) {
                        if ($updateExisting) {
                            db()->update('articles', $articleRow, 'id = ?', [(int)$existing['id']]);
                            $stats['updated']++;
                        } else {
                            $stats['skipped']++;
                        }
                    } else {
                        db()->insert('articles', $articleRow);
                        $stats['created']++;
                    }
                } catch (Exception $e) {
                    $stats['errors'][] = 'Zeile ' . ($idx + 1) . ': ' . $e->getMessage();
                    if (count($stats['errors']) > 50) {
                        break;
                    }
                }
            }
            db()->commit();
        } catch (Exception $e) {
            db()->rollback();
            throw $e;
        }

        return $stats;
    }

    /**
     * ERPNext-Export (CF Group Adria o. ä.)
     *
     * @return list<array<string,mixed>>
     */
    public static function parseErpNextXlsx(string $path): array
    {
        $sheet = SimpleXlsxReader::readFirstSheet($path);
        if ($sheet === []) {
            return [];
        }

        $headerIdx = self::findErpNextHeaderRowIndex($sheet);
        if ($headerIdx === null) {
            $sample = array_slice(array_map('trim', $sheet[0] ?? []), 0, 8);
            $sample = array_filter($sample, static fn($v) => $v !== '');
            $hint = $sample !== [] ? ' Erste Zeile: „' . implode('“, „', $sample) . '“.' : '';
            throw new Exception('XLSX-Header unbekannt. Erwartet u. a. „Artikel-Code“ und „Artikelname“.' . $hint);
        }

        $map = self::mapImportHeaders($sheet[$headerIdx]);
        $sheet = array_slice($sheet, $headerIdx + 1);

        $rows = [];
        foreach ($sheet as $cells) {
            $row = self::buildRowFromHeaderMap($map, $cells, self::FORMAT_ERPNEXT_XLSX);
            if ($row !== null) {
                $rows[] = $row;
            }
        }

        return $rows;
    }

    /**
     * Inverquark Händlerpreisliste (Beispiel-XLSX)
     *
     * @return list<array<string,mixed>>
     */
    public static function parseInverquarkXlsx(string $path, ?string $defaultSupplier = 'Inverquark'): array
    {
        $sheet = SimpleXlsxReader::readFirstSheet($path);
        if ($sheet === []) {
            return [];
        }

        $supplierName = $defaultSupplier ?? 'Inverquark';
        foreach (array_slice($sheet, 0, 3) as $metaRow) {
            $line = trim(implode(' ', array_map('trim', $metaRow)));
            if ($line !== '' && preg_match('/inverquark/iu', $line)) {
                $supplierName = 'Inverquark';
                break;
            }
        }

        $headerIdx = self::findInverquarkHeaderRowIndex($sheet);
        if ($headerIdx === null) {
            throw new Exception('Inverquark-Header nicht gefunden. Erwartet: Art.-Nr., Beschreibung, Gruppe, Listenpreis, Rabatt, Ihr Preis.');
        }

        $currentCategory = null;
        $rows = [];
        foreach (array_slice($sheet, $headerIdx + 1) as $cells) {
            $col0 = trim((string)($cells[0] ?? ''));
            if ($col0 === '' || $col0 === '→') {
                continue;
            }

            if (!self::looksLikeArticleNumber($col0)) {
                if (mb_strlen($col0, 'UTF-8') >= 3) {
                    $currentCategory = trim(preg_replace('/\s+/u', ' ', $col0) ?? $col0);
                }
                continue;
            }

            $name = trim((string)($cells[1] ?? ''));
            if ($name === '') {
                continue;
            }

            $discountGroup = trim((string)($cells[2] ?? ''));
            $listPrice = self::parseMoney($cells[3] ?? 0);
            $discountRaw = trim((string)($cells[4] ?? ''));
            $purchasePrice = self::parseMoney($cells[5] ?? 0);
            $discountPercent = self::parseDiscountPercent($discountRaw);

            if ($purchasePrice <= 0 && $listPrice > 0 && $discountPercent !== null) {
                $purchasePrice = round($listPrice * (1 - $discountPercent), 4);
            }

            $rows[] = [
                'import_source' => self::FORMAT_INVERQUARK_XLSX,
                'article_number' => self::normalizeArticleNumber($col0),
                'name' => $name,
                'category_name' => $currentCategory,
                'discount_group' => $discountGroup !== '' ? $discountGroup : null,
                'list_price' => $listPrice,
                'discount_percent' => $discountPercent,
                'purchase_price' => $purchasePrice,
                'selling_price' => 0,
                'supplier_name' => $supplierName,
                'supplier_data' => [
                    'company_name' => $supplierName,
                    'notes' => 'Automatisch aus Inverquark-Preisliste importiert',
                ],
                'unit' => 'Stk',
                'sales_unit' => 'Stk',
                'purchase_allowed' => true,
                'sales_allowed' => true,
                'is_active' => 1,
            ];
        }

        if ($rows === []) {
            throw new Exception('Keine Artikelzeilen in der Inverquark-Preisliste gefunden.');
        }

        return $rows;
    }

    /**
     * CSV-Import anhand der Importvorlage (Semikolon oder Komma).
     *
     * @return list<array<string,mixed>>
     */
    public static function parseTemplateCsv(string $path): array
    {
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw new Exception('CSV-Datei konnte nicht geöffnet werden.');
        }

        $firstLine = (string) fgets($handle);
        rewind($handle);
        $delimiter = substr_count($firstLine, ';') >= substr_count($firstLine, ',') ? ';' : ',';

        $sheet = [];
        while (($data = fgetcsv($handle, 0, $delimiter)) !== false) {
            if ($data === [null] || $data === false) {
                continue;
            }
            $sheet[] = array_map(static fn($v) => trim((string) $v), $data);
        }
        fclose($handle);

        return self::parseTemplateSheet($sheet);
    }

    /**
     * XLSX-Import anhand der Importvorlage.
     *
     * @return list<array<string,mixed>>
     */
    public static function parseTemplateXlsx(string $path): array
    {
        $sheet = SimpleXlsxReader::readFirstSheet($path);
        return self::parseTemplateSheet($sheet);
    }

    /**
     * @param list<array<int,string>> $sheet
     * @return list<array<string,mixed>>
     */
    private static function parseTemplateSheet(array $sheet): array
    {
        if ($sheet === []) {
            return [];
        }

        $headerIdx = self::findTemplateHeaderRowIndex($sheet);
        if ($headerIdx === null) {
            throw new Exception(
                'Importvorlage: Header unbekannt. Bitte die Vorlage verwenden (mind. Spalten „artikelnummer“ und „bezeichnung“).'
            );
        }

        $map = self::mapImportHeaders($sheet[$headerIdx]);
        if (!isset($map['article_number'], $map['name'])) {
            throw new Exception('Importvorlage: Spalten „artikelnummer“ und „bezeichnung“ sind erforderlich.');
        }

        $rows = [];
        foreach (array_slice($sheet, $headerIdx + 1) as $cells) {
            $row = self::buildRowFromHeaderMap($map, $cells, self::FORMAT_TEMPLATE_XLSX);
            if ($row !== null) {
                $rows[] = $row;
            }
        }

        if ($rows === []) {
            throw new Exception('Keine importierbaren Zeilen in der Importvorlage gefunden.');
        }

        return $rows;
    }

    /**
     * @param list<array<int,string>> $sheet
     */
    private static function detectInverquarkSheet(array $sheet): bool
    {
        return self::findInverquarkHeaderRowIndex($sheet) !== null;
    }

    /**
     * @param list<array<int,string>> $sheet
     */
    private static function findInverquarkHeaderRowIndex(array $sheet): ?int
    {
        $limit = min(20, count($sheet));
        for ($i = 0; $i < $limit; $i++) {
            $norm = array_map([self::class, 'normalizeHeader'], $sheet[$i] ?? []);
            $hasArt = false;
            $hasPrice = false;
            foreach ($norm as $label) {
                if (in_array($label, ['art.-nr.', 'art.-nr', 'artikelnummer', 'artikel-nr'], true)
                    || str_contains($label, 'art.-nr')) {
                    $hasArt = true;
                }
                if (str_contains($label, 'ihr preis') || $label === 'ek' || $label === 'ek-preis') {
                    $hasPrice = true;
                }
            }
            if ($hasArt && (in_array('listenpreis', $norm, true) || in_array('beschreibung', $norm, true))) {
                return $i;
            }
            if ($hasArt && $hasPrice) {
                return $i;
            }
        }
        return null;
    }

    /**
     * @param list<array<int,string>> $sheet
     */
    private static function findTemplateHeaderRowIndex(array $sheet): ?int
    {
        $limit = min(20, count($sheet));
        for ($i = 0; $i < $limit; $i++) {
            $map = self::mapImportHeaders($sheet[$i]);
            if (isset($map['article_number'], $map['name'])) {
                return $i;
            }
        }
        return null;
    }

    private static function looksLikeArticleNumber(string $value): bool
    {
        $value = trim($value);
        if ($value === '') {
            return false;
        }
        return (bool) preg_match('/^\d[\d\s\-]*\*?$/u', $value);
    }

    private static function normalizeArticleNumber(string $value): string
    {
        return trim(preg_replace('/\s+/u', '', $value) ?? $value);
    }

    private static function parseDiscountPercent(string $value): ?float
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        if (str_contains($value, '%')) {
            return round(self::parsePercent(str_replace('%', '', $value)) / 100, 6);
        }
        $num = self::parsePercent($value);
        if ($num > 1) {
            return round($num / 100, 6);
        }
        return round($num, 6);
    }

    /**
     * @param array<string,int> $map
     * @param array<int,string> $cells
     * @return array<string,mixed>|null
     */
    private static function buildRowFromHeaderMap(array $map, array $cells, string $importSource): ?array
    {
        $get = static function (string $key) use ($map, $cells): string {
            if (!isset($map[$key])) {
                return '';
            }
            return trim((string)($cells[$map[$key]] ?? ''));
        };

        $articleNumber = self::normalizeArticleNumber($get('article_number'));
        $name = $get('name');
        if ($articleNumber === '' || $name === '') {
            return null;
        }

        $discountPercentRaw = $get('discount_percent');
        $discountPercent = $discountPercentRaw !== '' ? self::parseDiscountPercent($discountPercentRaw) : null;

        return [
            'import_source' => $importSource,
            'article_number' => $articleNumber,
            'name' => $name,
            'description' => $get('description'),
            'category_name' => $get('category_name'),
            'supplier_name' => $get('supplier_name'),
            'supplier_article_number' => $get('supplier_article_number'),
            'manufacturer_part_number' => $get('manufacturer_part'),
            'barcode' => $get('barcode'),
            'unit' => $get('unit') ?: 'Stk',
            'sales_unit' => $get('sales_unit') ?: ($get('unit') ?: 'Stk'),
            'list_price' => $get('list_price'),
            'purchase_price' => $get('purchase_price'),
            'selling_price' => $get('selling_price'),
            'discount_percent' => $discountPercent,
            'discount_group' => $get('discount_group'),
            'tax_rate' => $get('tax_rate'),
            'stock_quantity' => $get('stock_quantity'),
            'reorder_point' => $get('reorder_point'),
            'min_order_qty' => $get('min_order_qty'),
            'min_sales_qty' => $get('min_sales_qty'),
            'weight_kg' => $get('weight_kg'),
            'purchase_allowed' => self::parseBoolFlag($get('purchase_allowed'), true),
            'sales_allowed' => self::parseBoolFlag($get('sales_allowed'), true),
            'is_active' => self::parseBoolFlag($get('is_active'), true),
            'is_service' => self::parseBoolFlag($get('is_service'), false),
            'is_webshop' => self::parseBoolFlag($get('is_webshop'), false),
            'vk_markup_percent' => $get('vk_markup_percent'),
            'price_rubric' => $get('price_rubric'),
            'price_valid_from' => $get('price_valid_from'),
            'price_valid_to' => $get('price_valid_to'),
            'tier1_min_qty' => $get('tier1_min_qty'),
            'tier1_price' => $get('tier1_price'),
            'tier2_min_qty' => $get('tier2_min_qty'),
            'tier2_price' => $get('tier2_price'),
            'tier3_min_qty' => $get('tier3_min_qty'),
            'tier3_price' => $get('tier3_price'),
            'notes' => $get('notes'),
            'has_variants' => self::parseBoolFlag($get('has_variants'), false),
        ];
    }

    /**
     * Fluidra/SSA Nettopreisliste (PDF)
     *
     * @return list<array<string,mixed>>
     */
    public static function parseFluidraPdf(string $path): array
    {
        $text = self::normalizePdfText(FluidraPdfTextExtractor::extractJoinedText($path));
        if ($text === '') {
            throw new Exception('PDF konnte nicht gelesen werden (kein Text extrahiert).');
        }

        $validFrom = null;
        $validTo = null;
        if (preg_match('/Gültig ab\s+(\d{2}\.\d{2}\.\d{4})\s+bis\s+(\d{2}\.\d{2}\.\d{4})/u', $text, $vm)) {
            $validFrom = self::parseGermanDate($vm[1]);
            $validTo = self::parseGermanDate($vm[2]);
        }

        $customerNumber = null;
        if (preg_match('/Kunden-Nr\.:\s*(\d+)/u', $text, $cm)) {
            $customerNumber = trim($cm[1]);
        }

        $supplierData = [
            'company_name' => 'SSA Fluidra Österreich GmbH',
            'street' => 'Sironastraße 1',
            'zip_code' => '5071',
            'city' => 'Wals-Himmelreich',
            'country' => 'Österreich',
            'email' => 'office_ssa@fluidra.com',
            'phone' => '+43 662 855001',
            'customer_number' => $customerNumber,
            'notes' => 'Automatisch aus Fluidra-Nettopreisliste importiert'
                . ($validFrom && $validTo ? (' (gültig ' . $validFrom . ' – ' . $validTo . ')') : ''),
        ];

        $rows = [];
        $currentCategory = null;
        $offset = 0;
        // Kein /u-Modifier: PDF-Text ist historisch ISO-8859-1; /u bricht sonst preg_match bei Binärbytes.
        $articlePattern = '/(?<!\d)(\d{4,7}N?)(R11)/';
        while (preg_match($articlePattern, $text, $m, PREG_OFFSET_CAPTURE, $offset)) {
            $start = $m[0][1];
            $articleNumber = $m[1][0];
            $rubric = $m[2][0];
            $afterCurrent = $start + strlen($articleNumber) + strlen($rubric);

            if (preg_match($articlePattern, $text, $next, PREG_OFFSET_CAPTURE, $afterCurrent)) {
                $segment = substr($text, $start, $next[0][1] - $start);
            } else {
                $segment = substr($text, $start);
            }
            $offset = $afterCurrent;

            $headerPart = substr($text, max(0, $start - 140), min(140, $start));
            if (preg_match('/(\d{2,3})\d([A-ZÄÖÜa-z][A-Za-zÄÖÜäöü \-]{3,45}?)\s*$/u', $headerPart, $catm)) {
                $currentCategory = trim($catm[2]);
            }

            $rest = substr($segment, strlen($articleNumber) + strlen($rubric));
            $rest = explode("\x00", $rest)[0];
            $rest = trim($rest);
            if (!preg_match('/(\d+),(\d{2})\s*$/', $rest, $pm)) {
                continue;
            }

            $priceInfo = self::parseFluidraTierPrice($pm[1], $pm[2]);
            $descEnd = strrpos($rest, $pm[0]);
            $description = $descEnd !== false ? trim(substr($rest, 0, $descEnd)) : trim($rest);
            $description = preg_replace('/\\\\[\(\)]/', '', $description);
            $manufacturerPart = self::extractManufacturerPartNumber($description);
            $name = $description !== '' ? $description : $articleNumber;

            $rows[] = [
                'import_source' => self::FORMAT_FLUIDRA_PDF,
                'article_number' => $articleNumber,
                'name' => $name,
                'description' => $description,
                'category_name' => $currentCategory,
                'price_rubric' => $rubric,
                'unit' => 'Stk',
                'sales_unit' => 'Stk',
                'purchase_price' => $priceInfo['purchase_price'],
                'selling_price' => 0,
                'tier1_min_qty' => $priceInfo['tier1_min_qty'],
                'tier1_price' => $priceInfo['tier1_price'],
                'tier2_min_qty' => $priceInfo['tier2_min_qty'] ?? null,
                'tier2_price' => $priceInfo['tier2_price'] ?? null,
                'tier3_min_qty' => $priceInfo['tier3_min_qty'] ?? null,
                'tier3_price' => $priceInfo['tier3_price'] ?? null,
                'manufacturer_part_number' => $manufacturerPart,
                'price_valid_from' => $validFrom,
                'price_valid_to' => $validTo,
                'purchase_allowed' => true,
                'sales_allowed' => true,
                'has_variants' => false,
                'supplier_name' => $supplierData['company_name'],
                'supplier_data' => $supplierData,
                'supplier_article_number' => $articleNumber,
                'is_active' => 1,
            ];
        }

        if ($rows === []) {
            throw new Exception('Keine Artikelzeilen in der Fluidra-PDF erkannt. Bitte prüfen, ob es sich um die SSA-Nettopreisliste handelt.');
        }

        return $rows;
    }

    private static function normalizePdfText(string $text): string
    {
        if ($text === '') {
            return '';
        }
        if (function_exists('mb_convert_encoding')) {
            $converted = @mb_convert_encoding($text, 'UTF-8', 'ISO-8859-1');
            if (is_string($converted) && $converted !== '') {
                return $converted;
            }
        }
        if (function_exists('iconv')) {
            $converted = @iconv('ISO-8859-1', 'UTF-8//IGNORE', $text);
            if (is_string($converted) && $converted !== '') {
                return $converted;
            }
        }
        return preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $text) ?? $text;
    }

    /**
     * @param array<int,string> $headerRow
     * @return array<string,int>
     */
    /**
     * @param list<array<int,string>> $sheet
     */
    private static function findErpNextHeaderRowIndex(array $sheet): ?int
    {
        $limit = min(15, count($sheet));
        for ($i = 0; $i < $limit; $i++) {
            $map = self::mapImportHeaders($sheet[$i]);
            if (isset($map['article_number'], $map['name'])) {
                return $i;
            }
        }
        return null;
    }

    /**
     * @return array<string, list<string>>
     */
    private static function getImportFieldAliases(): array
    {
        return [
            'article_number' => ['artikelnummer', 'art.-nr.', 'art.-nr', 'artikel-nr', 'artikel-code', 'artikelcode', 'item code', 'item_code', 'code'],
            'name' => ['bezeichnung', 'artikelname', 'item name', 'name'],
            'description' => ['beschreibung', 'description'],
            'category_name' => ['artikelgruppe', 'item group', 'warengruppe', 'kategorie'],
            'supplier_name' => ['lieferant', 'lieferant (lieferantenartikel)', 'supplier'],
            'supplier_article_number' => ['lieferanten_artikelnummer', 'lieferanten-artikelnummer', 'lieferanten-artikelnummer (lieferantenartikel)', 'supplier sku'],
            'manufacturer_part' => ['hersteller_teile_nr', 'hersteller teile-nr', 'hersteller teile nr', 'standard hersteller teile-nr', 'mpn'],
            'barcode' => ['barcode', 'ean', 'gtin', 'strichcode'],
            'unit' => ['einheit', 'standardmaßeinheit', 'standardmasseinheit', 'standard masseinheit', 'uom'],
            'sales_unit' => ['verkaufseinheit', 'standard masseinheit verkauf', 'standard maßeinheit verkauf', 'sales_uom'],
            'list_price' => ['listenpreis', 'uvp', 'list price', 'list_price'],
            'purchase_price' => ['ek_preis', 'ek-preis', 'ek', 'einkaufspreis', 'ihr preis', 'letzter anschaffungspreis', 'anschaffungspreis', 'netto ek'],
            'selling_price' => ['vk_preis', 'vk-preis', 'verkaufspreis', 'standard-verkaufspreis', 'vk'],
            'discount_percent' => ['rabatt_prozent', 'rabatt', 'rabatt %', 'discount', 'discount_percent'],
            'discount_group' => ['rabattgruppe', 'preisgruppe', 'gruppe'],
            'tax_rate' => ['mwst_satz', 'mwst', 'steuersatz', 'tax rate'],
            'stock_quantity' => ['lagerbestand', 'bestand', 'stock'],
            'reorder_point' => ['meldebestand', 'mindestbestand', 'reorder point'],
            'min_order_qty' => ['mindestbestellmenge', 'min order qty'],
            'min_sales_qty' => ['mindest_verkaufsmenge', 'mindest-verkaufsmenge', 'min. verkaufsmenge'],
            'weight_kg' => ['gewicht_kg', 'gewicht pro einheit', 'gewicht'],
            'purchase_allowed' => ['einkauf_erlaubt', 'einkauf zulassen', 'purchase allowed'],
            'sales_allowed' => ['verkauf_erlaubt', 'verkauf zulassen', 'sales allowed'],
            'is_active' => ['aktiv', 'active', 'is_active'],
            'is_service' => ['dienstleistung', 'is_service', 'service'],
            'is_webshop' => ['webshop', 'is_webshop', 'online shop'],
            'vk_markup_percent' => ['vk_aufschlag_prozent', 'vk aufschlag', 'aufschlag'],
            'price_rubric' => ['preis_rubrik', 'preisrubrik', 'rubrik'],
            'price_valid_from' => ['gueltig_ab', 'gültig ab', 'valid from'],
            'price_valid_to' => ['gueltig_bis', 'gültig bis', 'valid to'],
            'tier1_min_qty' => ['staffel1_menge', 'staffel 1 menge'],
            'tier1_price' => ['staffel1_preis', 'staffel 1 preis'],
            'tier2_min_qty' => ['staffel2_menge', 'staffel 2 menge'],
            'tier2_price' => ['staffel2_preis', 'staffel 2 preis'],
            'tier3_min_qty' => ['staffel3_menge', 'staffel 3 menge'],
            'tier3_price' => ['staffel3_preis', 'staffel 3 preis'],
            'notes' => ['notizen', 'notes', 'bemerkung'],
            'has_variants' => ['hat varianten', 'has variants'],
        ];
    }

    /**
     * @param array<int,string> $headerRow
     * @return array<string,int>
     */
    private static function mapImportHeaders(array $headerRow): array
    {
        $aliases = self::getImportFieldAliases();
        $map = [];
        foreach ($headerRow as $idx => $label) {
            $norm = self::normalizeHeader($label);
            if ($norm === '') {
                continue;
            }
            foreach ($aliases as $field => $options) {
                if (isset($map[$field])) {
                    continue;
                }
                if (in_array($norm, $options, true)) {
                    $map[$field] = $idx;
                    continue;
                }
                foreach ($options as $option) {
                    if ($option !== '' && str_contains($norm, $option)) {
                        $map[$field] = $idx;
                        break;
                    }
                }
            }
        }
        return $map;
    }

    /** @deprecated alias */
    private static function mapErpNextHeaders(array $headerRow): array
    {
        return self::mapImportHeaders($headerRow);
    }

    private static function normalizeHeader(string $label): string
    {
        $label = trim($label);
        if ($label === '') {
            return '';
        }
        $label = preg_replace('/^\xEF\xBB\xBF/u', '', $label) ?? $label;
        $label = mb_strtolower($label, 'UTF-8');
        $label = str_replace(['ä', 'ö', 'ü', 'ß'], ['ae', 'oe', 'ue', 'ss'], $label);
        $label = preg_replace('/\s+/', ' ', $label) ?? $label;
        return trim($label);
    }

    private static function ensureSchema(): void
    {
        if (!db()->columnExists('articles', 'sales_unit') && !db()->columnExists('articles', 'vk_markup_percent')) {
            throw new Exception('Datenbank-Update 2.39.0/2.40.0 erforderlich. Bitte update_database.php ausführen.');
        }
        if (!db()->columnExists('articles', 'list_price')) {
            db()->query("ALTER TABLE articles ADD COLUMN list_price DECIMAL(12,4) DEFAULT NULL COMMENT 'Listenpreis/UVP' AFTER purchase_price");
        }
        if (!db()->columnExists('articles', 'discount_percent')) {
            db()->query("ALTER TABLE articles ADD COLUMN discount_percent DECIMAL(8,6) DEFAULT NULL COMMENT 'Einkaufsrabatt (0.4 = 40%)' AFTER list_price");
        }
    }

    /**
     * @param array<string,mixed> $row
     * @return array<string,mixed>
     */
    private static function buildArticleRowFromImport(
        array $row,
        ?int $categoryId,
        ?int $supplierId,
        float $purchasePrice,
        float $sellingPrice,
        float $defaultTaxRate,
        string $defaultUnit,
        ?float $articleMarkup,
        string $importSource
    ): array {
        $unit = trim((string)($row['unit'] ?? $defaultUnit)) ?: $defaultUnit;
        $salesUnit = trim((string)($row['sales_unit'] ?? ''));
        if ($salesUnit === '') {
            $salesUnit = $unit;
        }

        $purchaseAllowed = self::parseBoolFlag($row['purchase_allowed'] ?? true, true);
        $salesAllowed = self::parseBoolFlag($row['sales_allowed'] ?? true, true);
        $isActive = self::parseBoolFlag($row['is_active'] ?? ($salesAllowed && $purchaseAllowed), true);

        $articleRow = [
            'article_number' => trim((string)$row['article_number']),
            'name' => trim((string)$row['name']),
            'description' => self::nullIfEmpty($row['description'] ?? null),
            'category_id' => $categoryId,
            'supplier_id' => $supplierId,
            'supplier_article_number' => self::nullIfEmpty($row['supplier_article_number'] ?? null),
            'purchase_price' => $purchasePrice,
            'selling_price' => $sellingPrice,
            'cost_price' => $purchasePrice,
            'unit' => $unit,
            'tax_rate' => $defaultTaxRate,
            'stock_quantity' => self::parseMoney($row['stock_quantity'] ?? 0),
            'reorder_point' => self::parseMoney($row['reorder_point'] ?? 0),
            'min_sales_qty' => self::parseNullableNumber($row['min_sales_qty'] ?? null),
            'weight_kg' => self::parseMoney($row['weight_kg'] ?? 0),
            'is_active' => $isActive ? 1 : 0,
            'is_service' => self::parseBoolFlag($row['is_service'] ?? false) ? 1 : 0,
            'notes' => self::nullIfEmpty($row['notes'] ?? null),
        ];

        $listPrice = self::parseMoney($row['list_price'] ?? 0);
        if ($listPrice > 0 && db()->columnExists('articles', 'list_price')) {
            $articleRow['list_price'] = $listPrice;
        }
        if (db()->columnExists('articles', 'discount_percent') && isset($row['discount_percent']) && $row['discount_percent'] !== null && $row['discount_percent'] !== '') {
            $dp = $row['discount_percent'];
            if (is_numeric($dp)) {
                $f = (float) $dp;
                $articleRow['discount_percent'] = $f > 1 ? round($f / 100, 6) : round($f, 6);
            } else {
                $articleRow['discount_percent'] = self::parseDiscountPercent((string) $dp);
            }
        }
        if (db()->columnExists('articles', 'discount_group')) {
            $articleRow['discount_group'] = self::nullIfEmpty($row['discount_group'] ?? null);
        }
        if (db()->columnExists('articles', 'barcode')) {
            $articleRow['barcode'] = self::nullIfEmpty($row['barcode'] ?? null);
        }

        if (db()->columnExists('articles', 'vk_markup_percent') && $articleMarkup !== null) {
            $articleRow['vk_markup_percent'] = $articleMarkup;
        }
        if (db()->columnExists('articles', 'sales_unit')) {
            $articleRow['sales_unit'] = $salesUnit;
        }
        if (db()->columnExists('articles', 'purchase_allowed')) {
            $articleRow['purchase_allowed'] = $purchaseAllowed ? 1 : 0;
        }
        if (db()->columnExists('articles', 'sales_allowed')) {
            $articleRow['sales_allowed'] = $salesAllowed ? 1 : 0;
        }
        if (db()->columnExists('articles', 'has_variants')) {
            $articleRow['has_variants'] = self::parseBoolFlag($row['has_variants'] ?? false) ? 1 : 0;
        }
        if (db()->columnExists('articles', 'manufacturer_part_number')) {
            $articleRow['manufacturer_part_number'] = self::nullIfEmpty($row['manufacturer_part_number'] ?? null);
        }
        if (db()->columnExists('articles', 'price_rubric')) {
            $articleRow['price_rubric'] = self::nullIfEmpty($row['price_rubric'] ?? $row['rubric'] ?? null);
        }
        if (db()->columnExists('articles', 'min_order_qty')) {
            $articleRow['min_order_qty'] = self::parseNullableNumber($row['min_order_qty'] ?? null);
        }
        if (db()->columnExists('articles', 'price_valid_from')) {
            $articleRow['price_valid_from'] = self::nullIfEmpty($row['price_valid_from'] ?? null);
        }
        if (db()->columnExists('articles', 'price_valid_to')) {
            $articleRow['price_valid_to'] = self::nullIfEmpty($row['price_valid_to'] ?? null);
        }
        foreach ([1, 2, 3] as $tier) {
            $qKey = 'tier' . $tier . '_min_qty';
            $pKey = 'tier' . $tier . '_price';
            if (db()->columnExists('articles', $qKey)) {
                $articleRow[$qKey] = self::parseNullableNumber($row[$qKey] ?? null);
            }
            if (db()->columnExists('articles', $pKey)) {
                $val = $row[$pKey] ?? null;
                $articleRow[$pKey] = ($val === null || $val === '') ? null : round(self::parseMoney($val), 4);
            }
        }
        if (db()->columnExists('articles', 'import_source') && $importSource !== '') {
            $articleRow['import_source'] = $importSource;
        }
        if (db()->columnExists('articles', 'is_webshop')) {
            $articleRow['is_webshop'] = self::parseBoolFlag($row['is_webshop'] ?? false) ? 1 : 0;
        }

        return $articleRow;
    }

    /**
     * @return array{purchase_price:float,tier1_min_qty:?float,tier1_price:?float,tier2_min_qty:?float,tier2_price:?float,tier3_min_qty:?float,tier3_price:?float}
     */
    private static function parseFluidraTierPrice(string $raw, string $cents): array
    {
        $fullPrice = (float)($raw . '.' . $cents);
        $purchasePrice = $fullPrice;
        $tierQty = null;

        if (strlen($raw) >= 2) {
            $alt = (float)(substr($raw, 1) . '.' . $cents);
            if ($alt > 0.5 && $alt < $fullPrice) {
                $tierQty = (float)substr($raw, 0, 1);
                $purchasePrice = $alt;
            }
        }

        return [
            'purchase_price' => round($purchasePrice, 4),
            'tier1_min_qty' => $tierQty,
            'tier1_price' => round($purchasePrice, 4),
            'tier2_min_qty' => null,
            'tier2_price' => null,
            'tier3_min_qty' => null,
            'tier3_price' => null,
        ];
    }

    private static function extractManufacturerPartNumber(string $text): ?string
    {
        if (preg_match('/\((\d{3,6}(?:-\d{2,4})?)\)/', $text, $m)) {
            return $m[1];
        }
        if (preg_match('/\((\d{5,8})\)/', $text, $m)) {
            return $m[1];
        }
        return null;
    }

    private static function parseGermanDate(string $value): ?string
    {
        $value = trim($value);
        if (preg_match('/^(\d{2})\.(\d{2})\.(\d{4})$/', $value, $m)) {
            return $m[3] . '-' . $m[2] . '-' . $m[1];
        }
        return null;
    }

    private static function parseBoolFlag($value, bool $default = false): bool
    {
        if ($value === null || $value === '') {
            return $default;
        }
        if (is_bool($value)) {
            return $value;
        }
        $s = strtolower(trim((string)$value));
        if (in_array($s, ['1', 'true', 'yes', 'ja', 'y'], true)) {
            return true;
        }
        if (in_array($s, ['0', 'false', 'no', 'nein', 'n'], true)) {
            return false;
        }
        return (bool)$value;
    }

    /**
     * @param array<string,array<string,mixed>> $cache
     */
    private static function resolveSupplierId(
        string $name,
        array $data,
        ?float $markup,
        array &$cache,
        array &$stats
    ): ?int {
        if ($name === '') {
            return null;
        }
        $key = mb_strtolower($name, 'UTF-8');
        if (isset($cache[$key])) {
            return $cache[$key];
        }

        $existing = db()->fetchOne(
            'SELECT id FROM suppliers WHERE LOWER(company_name) = LOWER(?) LIMIT 1',
            [$name]
        );
        if ($existing) {
            $id = (int)$existing['id'];
            $update = [];
            if ($markup !== null && db()->columnExists('suppliers', 'vk_markup_percent')) {
                $update['vk_markup_percent'] = $markup;
            }
            $custNo = self::nullIfEmpty($data['customer_number'] ?? null);
            if ($custNo !== null && db()->columnExists('suppliers', 'customer_number')) {
                $update['customer_number'] = $custNo;
            }
            if ($update !== []) {
                db()->update('suppliers', $update, 'id = ?', [$id]);
            }
            $cache[$key] = $id;
            return $id;
        }

        $prefix = 'LI' . date('Y');
        $result = db()->fetchOne(
            'SELECT MAX(CAST(SUBSTRING(supplier_number, 7) AS UNSIGNED)) AS max_num FROM suppliers WHERE supplier_number LIKE ?',
            [$prefix . '%']
        );
        $nextNum = ((int)($result['max_num'] ?? 0)) + 1;

        $row = [
            'supplier_number' => $prefix . str_pad((string)$nextNum, 4, '0', STR_PAD_LEFT),
            'company_name' => $name,
            'contact_person' => self::nullIfEmpty($data['contact_person'] ?? null),
            'email' => self::nullIfEmpty($data['email'] ?? null),
            'phone' => self::nullIfEmpty($data['phone'] ?? null),
            'street' => self::nullIfEmpty($data['street'] ?? null),
            'zip_code' => self::nullIfEmpty($data['zip_code'] ?? null),
            'city' => self::nullIfEmpty($data['city'] ?? null),
            'country' => self::nullIfEmpty($data['country'] ?? 'Österreich') ?? 'Österreich',
            'is_active' => 1,
            'notes' => self::nullIfEmpty($data['notes'] ?? 'Automatisch aus Preislisten-Import angelegt'),
        ];
        if ($markup !== null && db()->columnExists('suppliers', 'vk_markup_percent')) {
            $row['vk_markup_percent'] = $markup;
        }
        $custNo = self::nullIfEmpty($data['customer_number'] ?? null);
        if ($custNo !== null && db()->columnExists('suppliers', 'customer_number')) {
            $row['customer_number'] = $custNo;
        }

        $id = (int)db()->insert('suppliers', $row);
        $cache[$key] = $id;
        $stats['suppliers_created']++;
        return $id;
    }

    /**
     * @param array<string,int> $cache
     */
    private static function resolveCategoryId(
        string $name,
        ?float $markup,
        array &$cache,
        array &$stats
    ): ?int {
        if ($name === '') {
            return null;
        }
        $key = mb_strtolower($name, 'UTF-8');
        if (isset($cache[$key])) {
            return $cache[$key];
        }

        $existing = db()->fetchOne(
            'SELECT id FROM article_categories WHERE LOWER(name) = LOWER(?) LIMIT 1',
            [$name]
        );
        if ($existing) {
            $id = (int)$existing['id'];
            if ($markup !== null && db()->columnExists('article_categories', 'vk_markup_percent')) {
                db()->update('article_categories', ['vk_markup_percent' => $markup], 'id = ?', [$id]);
            }
            $cache[$key] = $id;
            return $id;
        }

        $row = [
            'name' => $name,
            'description' => 'Importierte Artikelgruppe',
        ];
        if ($markup !== null && db()->columnExists('article_categories', 'vk_markup_percent')) {
            $row['vk_markup_percent'] = $markup;
        }

        $id = (int)db()->insert('article_categories', $row);
        $cache[$key] = $id;
        $stats['categories_created']++;
        return $id;
    }

    private static function parseMoney($value): float
    {
        if ($value === null || $value === '') {
            return 0.0;
        }
        if (is_numeric($value)) {
            return round((float)$value, 4);
        }
        $s = str_replace([' ', '€', 'EUR'], '', (string)$value);
        $s = str_replace('.', '', $s);
        $s = str_replace(',', '.', $s);
        return round((float)$s, 4);
    }

    private static function parseNullableNumber($value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }
        return self::parseMoney($value);
    }

    private static function parsePercent($value): float
    {
        if ($value === null || $value === '') {
            return 0.0;
        }
        return round((float)str_replace(',', '.', (string)$value), 4);
    }

    private static function parseNullablePercent($value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }
        return self::parsePercent($value);
    }

    private static function nullIfEmpty($value): ?string
    {
        $v = trim((string)($value ?? ''));
        return $v === '' ? null : $v;
    }

    private static function globalVkMarkupPercent(): float
    {
        if (method_exists('Settings', 'getArticleVkGlobalMarkupPercent')) {
            return Settings::getArticleVkGlobalMarkupPercent();
        }
        return round((float) Settings::get('article_vk_global_markup_percent', 0), 4);
    }

    private static function saveGlobalVkMarkupPercent(float $percent): void
    {
        if (method_exists('Settings', 'setArticleVkGlobalMarkupPercent')) {
            Settings::setArticleVkGlobalMarkupPercent($percent);
            return;
        }
        Settings::set('article_vk_global_markup_percent', (string) round($percent, 4));
    }
}

/**
 * Minimaler XLSX-Reader (ohne Composer-Abhängigkeit)
 */
class SimpleXlsxReader
{
    private const MAIN_NS = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    /**
     * @return list<array<int,string>>
     */
    public static function readFirstSheet(string $path): array
    {
        if (!class_exists('ZipArchive')) {
            throw new Exception('PHP-Erweiterung ZipArchive fehlt (für XLSX-Import erforderlich).');
        }
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            throw new Exception('XLSX-Datei konnte nicht geöffnet werden.');
        }

        $shared = [];
        $sharedXml = $zip->getFromName('xl/sharedStrings.xml');
        if ($sharedXml !== false) {
            $shared = self::parseSharedStrings($sharedXml);
        }

        $sheetPath = self::resolveFirstSheetPath($zip);
        $sheetXml = $zip->getFromName($sheetPath);
        $zip->close();
        if ($sheetXml === false) {
            throw new Exception('Arbeitsblatt in XLSX nicht gefunden (' . $sheetPath . ').');
        }

        return self::parseSheet($sheetXml, $shared);
    }

    private static function resolveFirstSheetPath(ZipArchive $zip): string
    {
        $fallback = 'xl/worksheets/sheet1.xml';
        $workbook = $zip->getFromName('xl/workbook.xml');
        $rels = $zip->getFromName('xl/_rels/workbook.xml.rels');
        if ($workbook === false || $rels === false) {
            return $fallback;
        }
        if (!preg_match('/<sheet\b[^>]*\br:id="([^"]+)"/', $workbook, $sheetMatch)) {
            return $fallback;
        }
        $rId = $sheetMatch[1];
        $patterns = [
            '/Id="' . preg_quote($rId, '/') . '"[^>]*Target="([^"]+)"/',
            '/Target="([^"]+)"[^>]*Id="' . preg_quote($rId, '/') . '"/',
        ];
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $rels, $relMatch)) {
                $target = str_replace('\\', '/', $relMatch[1]);
                if ($target[0] === '/') {
                    return ltrim($target, '/');
                }
                return 'xl/' . ltrim($target, '/');
            }
        }
        return $fallback;
    }

    private static function loadSpreadsheetXml(string $xml): ?SimpleXMLElement
    {
        $stripped = preg_replace(
            '/\sxmlns="http:\/\/schemas\.openxmlformats\.org\/spreadsheetml\/2006\/main"/',
            '',
            $xml,
            1
        );
        if (!is_string($stripped)) {
            $stripped = $xml;
        }
        $doc = simplexml_load_string($stripped, 'SimpleXMLElement', LIBXML_NONET);
        return $doc === false ? null : $doc;
    }

    /** @return list<string> */
    private static function parseSharedStrings(string $xml): array
    {
        $doc = self::loadSpreadsheetXml($xml);
        if ($doc === null) {
            return self::parseSharedStringsWithNamespace($xml);
        }
        $out = [];
        foreach ($doc->si as $si) {
            $out[] = self::collectSpreadsheetText($si);
        }
        if ($out !== []) {
            return $out;
        }
        return self::parseSharedStringsWithNamespace($xml);
    }

    /** @return list<string> */
    private static function parseSharedStringsWithNamespace(string $xml): array
    {
        $doc = simplexml_load_string($xml, 'SimpleXMLElement', LIBXML_NONET);
        if ($doc === false) {
            return [];
        }
        $out = [];
        foreach ($doc->children(self::MAIN_NS) as $si) {
            $out[] = self::collectSpreadsheetTextNamespaced($si);
        }
        return $out;
    }

    /**
     * @return list<array<int,string>>
     */
    private static function parseSheet(string $xml, array $shared): array
    {
        $doc = self::loadSpreadsheetXml($xml);
        if ($doc !== null && isset($doc->sheetData)) {
            $rows = self::parseSheetData($doc->sheetData, $shared);
            if ($rows !== []) {
                return $rows;
            }
        }
        return self::parseSheetWithNamespace($xml, $shared);
    }

    /**
     * @return list<array<int,string>>
     */
    private static function parseSheetWithNamespace(string $xml, array $shared): array
    {
        $doc = simplexml_load_string($xml, 'SimpleXMLElement', LIBXML_NONET);
        if ($doc === false) {
            return [];
        }
        foreach ($doc->children(self::MAIN_NS) as $child) {
            if ($child->getName() === 'sheetData') {
                return self::parseSheetDataNamespaced($child, $shared);
            }
        }
        return [];
    }

    /**
     * @return list<array<int,string>>
     */
    private static function parseSheetData(SimpleXMLElement $sheetData, array $shared): array
    {
        $rows = [];
        foreach ($sheetData->row as $row) {
            $line = self::parseRow($row, $shared, false);
            if ($line !== null) {
                $rows[] = $line;
            }
        }
        return $rows;
    }

    /**
     * @return list<array<int,string>>
     */
    private static function parseSheetDataNamespaced(SimpleXMLElement $sheetData, array $shared): array
    {
        $rows = [];
        foreach ($sheetData->children(self::MAIN_NS) as $row) {
            if ($row->getName() !== 'row') {
                continue;
            }
            $line = self::parseRow($row, $shared, true);
            if ($line !== null) {
                $rows[] = $line;
            }
        }
        return $rows;
    }

    /**
     * @return array<int,string>|null
     */
    private static function parseRow(SimpleXMLElement $row, array $shared, bool $namespaced): ?array
    {
        $cells = [];
        $cellNodes = $namespaced ? $row->children(self::MAIN_NS) : $row->c;
        foreach ($cellNodes as $c) {
            if ($namespaced && $c->getName() !== 'c') {
                continue;
            }
            $ref = (string)($c['r'] ?? '');
            $idx = self::columnIndexFromCellRef($ref);
            $cells[$idx] = self::readCellValue($c, $shared, $namespaced);
        }
        if ($cells === []) {
            return null;
        }
        $max = max(array_keys($cells));
        $line = [];
        for ($i = 0; $i <= $max; $i++) {
            $line[$i] = $cells[$i] ?? '';
        }
        return $line;
    }

    private static function readCellValue(SimpleXMLElement $cell, array $shared, bool $namespaced): string
    {
        $type = (string)($cell['t'] ?? '');
        if ($type === 'inlineStr') {
            if ($namespaced) {
                foreach ($cell->children(self::MAIN_NS) as $child) {
                    if ($child->getName() === 'is') {
                        return self::collectSpreadsheetTextNamespaced($child);
                    }
                }
                return self::collectSpreadsheetTextNamespaced($cell);
            }
            return isset($cell->is) ? self::collectSpreadsheetText($cell->is) : self::collectSpreadsheetText($cell);
        }
        $value = '';
        if ($namespaced) {
            foreach ($cell->children(self::MAIN_NS) as $child) {
                if ($child->getName() === 'v') {
                    $value = (string)$child;
                    break;
                }
            }
        } elseif (isset($cell->v)) {
            $value = (string)$cell->v;
        }
        if ($type === 's' && $value !== '') {
            return $shared[(int)$value] ?? $value;
        }
        return $value;
    }

    private static function collectSpreadsheetText(SimpleXMLElement $node): string
    {
        $text = '';
        if (isset($node->t)) {
            $text .= (string)$node->t;
        }
        foreach ($node->r as $run) {
            if (isset($run->t)) {
                $text .= (string)$run->t;
            }
        }
        foreach ($node->children() as $child) {
            $name = $child->getName();
            if ($name === 't') {
                continue;
            }
            if ($name === 'r') {
                continue;
            }
            $text .= self::collectSpreadsheetText($child);
        }
        return $text;
    }

    private static function collectSpreadsheetTextNamespaced(SimpleXMLElement $node): string
    {
        $text = '';
        foreach ($node->children(self::MAIN_NS) as $child) {
            $name = $child->getName();
            if ($name === 't') {
                $text .= (string)$child;
            } else {
                $text .= self::collectSpreadsheetTextNamespaced($child);
            }
        }
        return $text;
    }

    private static function columnIndexFromCellRef(string $ref): int
    {
        if (!preg_match('/^([A-Z]+)/', $ref, $m)) {
            return 0;
        }
        $col = $m[1];
        $idx = 0;
        for ($i = 0, $len = strlen($col); $i < $len; $i++) {
            $idx = $idx * 26 + (ord($col[$i]) - 64);
        }
        return $idx - 1;
    }
}

/**
 * Fluidra-PDF Text-Extraktion (FlateDecode + TJ-Arrays)
 */
class FluidraPdfTextExtractor
{
    public static function extractJoinedText(string $path): string
    {
        $binary = file_get_contents($path);
        if ($binary === false || $binary === '') {
            return '';
        }

        $streams = [];
        if (preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $binary, $matches)) {
            $streams = $matches[1];
        }

        $content = '';
        foreach ($streams as $stream) {
            $decoded = self::decodePdfStream($stream);
            if ($decoded !== null) {
                $content .= $decoded;
            }
        }

        $chunks = self::extractTextChunks($content);

        return self::joinPdfTextChunks($chunks);
    }

    /**
     * @return list<string>
     */
    private static function extractTextChunks(string $content): array
    {
        $chunks = [];
        if (preg_match_all('/\[(.*?)\]\s*TJ/s', $content, $tjMatches)) {
            foreach ($tjMatches[1] as $inner) {
                foreach (self::parsePdfTextArrayInner($inner) as $part) {
                    $chunks[] = $part;
                }
            }
        }

        if ($chunks === [] && preg_match_all('/\((.*?)\)\s*Tj/s', $content, $tj)) {
            foreach ($tj[1] as $part) {
                $chunks[] = self::decodePdfText($part);
            }
        }

        return $chunks;
    }

    /**
     * @return list<string>
     */
    private static function parsePdfTextArrayInner(string $inner): array
    {
        $parts = [];
        $len = strlen($inner);
        $i = 0;
        while ($i < $len) {
            $ch = $inner[$i];
            if ($ch === '(') {
                [$literal, $next] = self::readPdfParentheticalString($inner, $i + 1);
                $parts[] = self::decodePdfText($literal);
                $i = $next;
                continue;
            }
            if ($ch === '<' && $i + 1 < $len && $inner[$i + 1] !== '<') {
                $end = strpos($inner, '>', $i + 1);
                if ($end === false) {
                    break;
                }
                $hex = substr($inner, $i + 1, $end - $i - 1);
                $hex = preg_replace('/\s+/', '', $hex) ?? $hex;
                if ($hex !== '' && ctype_xdigit($hex)) {
                    if (strlen($hex) % 2 === 1) {
                        $hex .= '0';
                    }
                    $parts[] = @hex2bin($hex) ?: '';
                }
                $i = $end + 1;
                continue;
            }
            $i++;
        }
        return $parts;
    }

    /**
     * @return array{0:string,1:int}
     */
    private static function readPdfParentheticalString(string $inner, int $start): array
    {
        $buf = '';
        $len = strlen($inner);
        $depth = 1;
        $i = $start;
        while ($i < $len && $depth > 0) {
            $ch = $inner[$i];
            if ($ch === '\\' && $i + 1 < $len) {
                $buf .= $ch . $inner[$i + 1];
                $i += 2;
                continue;
            }
            if ($ch === '(') {
                $depth++;
                $buf .= $ch;
            } elseif ($ch === ')') {
                $depth--;
                if ($depth > 0) {
                    $buf .= $ch;
                }
            } else {
                $buf .= $ch;
            }
            $i++;
        }
        return [$buf, $i];
    }

    /**
     * @param list<string> $chunks
     */
    private static function joinPdfTextChunks(array $chunks): string
    {
        return $chunks === [] ? '' : implode('', $chunks);
    }

    private static function decodePdfStream(string $stream): ?string
    {
        $attempts = [
            static fn($s) => @gzuncompress($s),
            static fn($s) => @gzdecode($s),
            static fn($s) => @gzinflate($s),
            static fn($s) => @gzinflate(substr($s, 2)),
        ];
        foreach ($attempts as $decode) {
            $decoded = $decode($stream);
            if (is_string($decoded) && $decoded !== '') {
                return $decoded;
            }
        }
        return null;
    }

    private static function decodePdfText(string $text): string
    {
        $text = preg_replace_callback('/\\\\([\\\\nrtbf()])/', static function ($m) {
            $map = ['\\' => '\\', 'n' => "\n", 'r' => "\r", 't' => "\t", 'b' => "\b", 'f' => "\f", '(' => '(', ')' => ')'];
            return $map[$m[1]] ?? $m[1];
        }, $text) ?? $text;

        return preg_replace_callback('/\\\\(\d{1,3})/', static function ($m) {
            return chr((int)octdec($m[1]));
        }, $text) ?? $text;
    }
}
