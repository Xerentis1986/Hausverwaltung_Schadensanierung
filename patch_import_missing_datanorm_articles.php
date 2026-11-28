<?php
/**
 * Patch: Fehlende DATANORM-Artikel nachimportieren
 *
 * Zweck:
 * - Prüft DATANORM-Datei(en) auf A-Sätze
 * - Importiert nur Artikelnummern, die im Artikelstamm noch NICHT existieren
 *
 * Nutzung (CLI):
 * php patch_import_missing_datanorm_articles.php --path="C:\tmp_datanorm" --supplier-id=12 --dry-run=1
 * php patch_import_missing_datanorm_articles.php --path="C:\tmp_datanorm" --supplier-id=12 --dry-run=0
 *
 * Parameter:
 * --path=...          Datei ODER Verzeichnis mit DATANORM-Dateien
 * --supplier-id=...   Pflicht (Lieferantenzuordnung)
 * --delimiter=;       Standard ";"
 * --tax-rate=20       Standard 20
 * --unit=Stk          Standard "Stk"
 * --dry-run=1|0       Standard 1
 * --update-existing=0|1  Standard 0 (hier nur relevant bei direktem Update-Fallback)
 */

require_once __DIR__ . '/db/database.php';
require_once __DIR__ . '/modules/settings/settings.class.php';

function isCliModePatch(): bool {
    return php_sapi_name() === 'cli';
}

function outPatch(string $message): void {
    if (isCliModePatch()) {
        echo $message . PHP_EOL;
        return;
    }
    echo htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . "<br>\n";
}

function argPatch(array $argv, string $name, $default = null) {
    foreach ($argv as $arg) {
        if (strpos($arg, '--' . $name . '=') === 0) {
            return substr($arg, strlen($name) + 3);
        }
    }
    return $default;
}

function requestPatch(string $name, $default = null) {
    if (isCliModePatch()) {
        global $argv;
        return argPatch($argv ?? [], $name, $default);
    }
    return $_GET[$name] ?? $_POST[$name] ?? $default;
}

function normalizeTextPatch($value): string {
    if ($value === null) {
        return '';
    }
    $text = (string)$value;
    $text = str_replace("\x1A", '', $text);
    $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $text);
    $converted = @mb_convert_encoding($text, 'UTF-8', 'Windows-1252,ISO-8859-1,UTF-8');
    if ($converted !== false) {
        $text = $converted;
    }
    return trim($text);
}

function parseNumberPatch($value): float {
    $value = normalizeTextPatch($value);
    if ($value === '') {
        return 0.0;
    }
    $value = str_replace([' ', "\t"], '', $value);
    if (strpos($value, ',') !== false && strpos($value, '.') !== false) {
        $value = str_replace('.', '', $value);
        $value = str_replace(',', '.', $value);
    } elseif (strpos($value, ',') !== false) {
        $value = str_replace(',', '.', $value);
    }
    return floatval($value);
}

function discoverDatanormFilesPatch(string $path): array {
    if (is_file($path)) {
        return [$path];
    }
    if (!is_dir($path)) {
        return [];
    }
    $result = [];
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS)
    );
    foreach ($it as $fileInfo) {
        if (!$fileInfo->isFile()) {
            continue;
        }
        $name = strtoupper($fileInfo->getFilename());
        // typische DATANORM-Hauptdateien; .WRG / DATASETS werden hier bewusst ignoriert
        if (strpos($name, 'DATANORM') !== false && substr($name, -4) !== '.WRG') {
            $result[] = $fileInfo->getPathname();
            continue;
        }
        if (preg_match('/\.(DAT|TXT|001|002|003|004|005|501|502|503)$/i', $name)) {
            $result[] = $fileInfo->getPathname();
        }
    }
    sort($result);
    return array_values(array_unique($result));
}

function getExistingArticleNumbersPatch(): array {
    $rows = db()->fetchAll("SELECT article_number FROM articles");
    $set = [];
    foreach ($rows as $row) {
        $n = trim((string)($row['article_number'] ?? ''));
        if ($n !== '') {
            $set[$n] = true;
        }
    }
    return $set;
}

try {
    initDatabase();

    $path = trim((string)requestPatch('path', ''));
    $supplierId = intval(requestPatch('supplier-id', 0));
    $delimiter = (string)requestPatch('delimiter', ';');
    $defaultTaxRate = floatval(requestPatch('tax-rate', 20));
    $defaultUnit = trim((string)requestPatch('unit', 'Stk'));
    $dryRun = !in_array(strtolower((string)requestPatch('dry-run', '1')), ['0', 'false', 'no'], true);
    $updateExisting = in_array(strtolower((string)requestPatch('update-existing', '0')), ['1', 'true', 'yes'], true);

    if ($path === '') {
        throw new RuntimeException('Bitte --path angeben (Datei oder Verzeichnis).');
    }
    if ($supplierId <= 0) {
        throw new RuntimeException('Bitte --supplier-id mitgeben.');
    }

    $supplier = db()->fetchOne("SELECT id FROM suppliers WHERE id = ?", [$supplierId]);
    if (!$supplier) {
        throw new RuntimeException('Ungültiger supplier-id Wert.');
    }

    $files = discoverDatanormFilesPatch($path);
    if (empty($files)) {
        throw new RuntimeException('Keine DATANORM-Datei(en) gefunden.');
    }

    outPatch('Patch gestartet (' . ($dryRun ? 'DRY-RUN' : 'APPLY') . ')');
    outPatch('Pfad: ' . $path);
    outPatch('Gefundene Dateien: ' . count($files));
    foreach ($files as $f) {
        outPatch(' - ' . $f);
    }

    $existing = getExistingArticleNumbersPatch();

    $stats = [
        'lines_total' => 0,
        'a_total' => 0,
        'skipped_invalid' => 0,
        'already_existing' => 0,
        'to_import' => 0,
        'imported' => 0,
        'updated' => 0,
        'errors' => 0
    ];

    if (!$dryRun) {
        db()->beginTransaction();
    }

    foreach ($files as $filePath) {
        $h = fopen($filePath, 'r');
        if (!$h) {
            $stats['errors']++;
            outPatch('FEHLER: Datei nicht lesbar: ' . $filePath);
            continue;
        }

        $fileVersion = 0;
        if (preg_match('/\.50[1-9]$/i', $filePath)) {
            $fileVersion = 5;
        } elseif (preg_match('/\.00[1-9]$/i', $filePath)) {
            $fileVersion = 4;
        }

        while (($line = fgets($h)) !== false) {
            $stats['lines_total']++;
            $line = Settings::normalizeDatanormTextPublic($line);
            if ($line === '') {
                continue;
            }
            if ($fileVersion === 0 && strtoupper(substr($line, 0, 1)) === 'V') {
                if (preg_match('/^V\s*;\s*0?5/i', $line)) {
                    $fileVersion = 5;
                } elseif (preg_match('/^V\s*;\s*0?4/i', $line) || preg_match('/0?4\s*EUR/i', $line)) {
                    $fileVersion = 4;
                }
                continue;
            }
            $cols = array_map([Settings::class, 'normalizeDatanormTextPublic'], explode($delimiter, $line));
            $recordType = strtoupper(substr($cols[0] ?? '', 0, 1));
            if ($recordType !== 'A') {
                continue;
            }

            $stats['a_total']++;
            $version = $fileVersion > 0 ? $fileVersion : 4;
            $parsed = Settings::parseDatanormArticleARecord($cols, $version, $defaultUnit);
            if ($parsed === null || !empty($parsed['is_replacement'])) {
                $stats['skipped_invalid']++;
                continue;
            }

            $articleNumber = (string) $parsed['article_number'];
            $articleName = (string) $parsed['name'];
            $purchaseAndSell = (float) $parsed['price'];
            $unit = (string) $parsed['unit'];
            $group1 = (string) ($parsed['group_1'] ?? '');
            $group2 = (string) ($parsed['group_2'] ?? '');
            $discountGroup = (string) ($parsed['discount_group'] ?? '');
            $priceIndicator = (string) ($parsed['price_indicator'] ?? '');
            $minSalesQty = $parsed['min_sales_qty'];

            if (isset($existing[$articleNumber])) {
                $stats['already_existing']++;
                if ($updateExisting && !$dryRun) {
                    try {
                        $updateData = [
                            'name' => $articleName,
                            'unit' => $unit,
                            'purchase_price' => $purchaseAndSell,
                            'selling_price' => $purchaseAndSell,
                            'cost_price' => $purchaseAndSell,
                            'tax_rate' => $defaultTaxRate,
                            'supplier_id' => $supplierId,
                            'datanorm_group_1' => $group1 !== '' ? $group1 : null,
                            'datanorm_group_2' => $group2 !== '' ? $group2 : null,
                            'discount_group' => $discountGroup !== '' ? $discountGroup : null,
                            'price_indicator' => $priceIndicator !== '' ? $priceIndicator : null,
                            'min_sales_qty' => $minSalesQty,
                            'is_active' => 1
                        ];
                        if (method_exists('Settings', 'resolveOrCreateArticleCategoryForHauptwarengruppe')) {
                            $catId = Settings::resolveOrCreateArticleCategoryForHauptwarengruppe($group1);
                            if ($catId) {
                                $updateData['category_id'] = $catId;
                            }
                        }
                        db()->update('articles', $updateData, 'article_number = ?', [$articleNumber]);
                        $stats['updated']++;
                    } catch (Throwable $e) {
                        $stats['errors']++;
                        outPatch('FEHLER Update ' . $articleNumber . ': ' . $e->getMessage());
                    }
                }
                continue;
            }

            $stats['to_import']++;
            if ($dryRun) {
                continue;
            }

            try {
                $insertData = [
                    'article_number' => $articleNumber,
                    'name' => $articleName,
                    'unit' => $unit,
                    'purchase_price' => $purchaseAndSell,
                    'selling_price' => $purchaseAndSell,
                    'cost_price' => $purchaseAndSell,
                    'tax_rate' => $defaultTaxRate,
                    'stock_quantity' => 0,
                    'is_active' => 1,
                    'is_service' => 0,
                    'supplier_id' => $supplierId,
                    'datanorm_group_1' => $group1 !== '' ? $group1 : null,
                    'datanorm_group_2' => $group2 !== '' ? $group2 : null,
                    'discount_group' => $discountGroup !== '' ? $discountGroup : null,
                    'price_indicator' => $priceIndicator !== '' ? $priceIndicator : null,
                    'min_sales_qty' => $minSalesQty
                ];
                if (method_exists('Settings', 'resolveOrCreateArticleCategoryForHauptwarengruppe')) {
                    $catId = Settings::resolveOrCreateArticleCategoryForHauptwarengruppe($group1);
                    if ($catId) {
                        $insertData['category_id'] = $catId;
                    }
                }
                db()->insert('articles', $insertData);
                $existing[$articleNumber] = true;
                $stats['imported']++;
            } catch (Throwable $e) {
                $stats['errors']++;
                outPatch('FEHLER Import ' . $articleNumber . ': ' . $e->getMessage());
            }
        }
        fclose($h);
    }

    if (!$dryRun) {
        if ($stats['errors'] > 0) {
            db()->rollback();
            outPatch('Rollback wegen Fehlern durchgeführt.');
        } else {
            db()->commit();
        }
    }

    outPatch('--- Ergebnis ---');
    outPatch('Zeilen gesamt: ' . $stats['lines_total']);
    outPatch('A-Sätze: ' . $stats['a_total']);
    outPatch('Ungültig/leer übersprungen: ' . $stats['skipped_invalid']);
    outPatch('Bereits vorhanden: ' . $stats['already_existing']);
    outPatch('Fehlend (kandidiert): ' . $stats['to_import']);
    outPatch('Neu importiert: ' . $stats['imported']);
    outPatch('Aktualisiert: ' . $stats['updated']);
    outPatch('Fehler: ' . $stats['errors']);
    outPatch('Fertig.');
} catch (Throwable $e) {
    outPatch('FEHLER: ' . $e->getMessage());
    exit(1);
}

