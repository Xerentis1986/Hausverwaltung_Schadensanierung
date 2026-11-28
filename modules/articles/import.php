<?php
/**
 * Artikel-Preislisten Import
 */

ini_set('display_errors', '1');
error_reporting(E_ALL);

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/article.class.php';
require_once __DIR__ . '/article_price_import.class.php';
require_once __DIR__ . '/../settings/settings.class.php';

try {
    initDatabase();
} catch (Exception $e) {
    die('<h2>Datenbank-Fehler</h2><p>' . htmlspecialchars($e->getMessage()) . '</p>');
}
Auth::requireLogin();

if (isset($_GET['download']) && $_GET['download'] === 'template') {
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="artikel_import_vorlage.csv"');
    echo ArticlePriceImport::generateTemplateCsv();
    exit;
}

/**
 * @return float
 */
function article_import_global_markup_percent() {
    if (method_exists('Settings', 'getArticleVkGlobalMarkupPercent')) {
        return Settings::getArticleVkGlobalMarkupPercent();
    }
    return round((float) Settings::get('article_vk_global_markup_percent', 0), 4);
}

/**
 * @param float $percent
 */
function article_import_save_global_markup_percent($percent) {
    if (method_exists('Settings', 'setArticleVkGlobalMarkupPercent')) {
        Settings::setArticleVkGlobalMarkupPercent((float) $percent);
        return;
    }
    Settings::set('article_vk_global_markup_percent', (string) round((float) $percent, 4));
}

$error = '';
$success = '';
$stats = null;
$preview = null;
$previewFormat = null;
$previewTotal = 0;

$globalMarkup = article_import_global_markup_percent();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_global_markup'])) {
    article_import_save_global_markup_percent((float)str_replace(',', '.', (string)($_POST['global_markup_percent'] ?? 0)));
    $globalMarkup = article_import_global_markup_percent();
    $success = 'Globaler VK-Aufschlag gespeichert.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['recalculate_vk'])) {
    $result = Article::recalculateSellingPricesFromMarkup(!empty($_POST['only_zero_vk']));
    $success = 'VK-Preise neu berechnet: ' . (int)$result['updated'] . ' aktualisiert, ' . (int)$result['skipped'] . ' übersprungen.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['preview_import'])) {
    try {
        $formatOpt = (string)($_POST['import_format'] ?? 'auto');
        $options = ['format' => $formatOpt];

        if (!empty($_FILES['price_file']['tmp_name'])) {
            $tmp = $_FILES['price_file']['tmp_name'];
            $name = $_FILES['price_file']['name'] ?? 'import';
            $rows = ArticlePriceImport::parseFileForPreview($tmp, $options, $name);
            $previewFormat = $formatOpt !== '' && $formatOpt !== 'auto'
                ? $formatOpt
                : (ArticlePriceImport::detectFormat($tmp, $name) ?? '');
        } elseif (trim((string)($_POST['server_path'] ?? '')) !== '') {
            $path = trim((string)$_POST['server_path']);
            if (!is_readable($path)) {
                throw new Exception('Server-Datei nicht lesbar: ' . $path);
            }
            $rows = ArticlePriceImport::parseFileForPreview($path, $options, basename($path));
            $previewFormat = $formatOpt !== '' && $formatOpt !== 'auto'
                ? $formatOpt
                : (ArticlePriceImport::detectFormat($path, basename($path)) ?? '');
        } else {
            throw new Exception('Bitte Datei auswählen oder Server-Pfad angeben.');
        }

        if ($rows === []) {
            throw new Exception('Keine importierbaren Artikelzeilen in der Datei gefunden.');
        }
        $previewTotal = count($rows);
        $preview = array_slice($rows, 0, 15);
        $success = 'Vorschau: ' . $previewTotal . ' Artikelzeilen erkannt'
            . ($previewFormat ? ' (' . ArticlePriceImport::getFormatLabel($previewFormat) . ')' : '') . '.';
    } catch (Exception $e) {
        $error = 'Vorschau fehlgeschlagen: ' . $e->getMessage();
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['run_import'])) {
    try {
        $options = [
            'format' => $_POST['import_format'] ?? 'auto',
            'update_existing' => !empty($_POST['update_existing']),
            'default_tax_rate' => (float)($_POST['default_tax_rate'] ?? 20),
            'default_unit' => (string)($_POST['default_unit'] ?? 'Stk'),
            'vk_source' => (string)($_POST['vk_source'] ?? 'calculated'),
            'global_markup_percent' => (string)($_POST['global_markup_percent'] ?? $globalMarkup),
            'supplier_markup_percent' => (string)($_POST['supplier_markup_percent'] ?? ''),
            'category_markup_percent' => (string)($_POST['category_markup_percent'] ?? ''),
            'article_markup_percent' => (string)($_POST['article_markup_percent'] ?? ''),
        ];

        if (!empty($_FILES['price_file']['tmp_name'])) {
            $stats = ArticlePriceImport::importFile(
                $_FILES['price_file']['tmp_name'],
                $options,
                $_FILES['price_file']['name'] ?? null
            );
        } elseif (trim((string)($_POST['server_path'] ?? '')) !== '') {
            $path = trim((string)$_POST['server_path']);
            if (!is_readable($path)) {
                throw new Exception('Server-Datei nicht lesbar: ' . $path);
            }
            $stats = ArticlePriceImport::importFile($path, $options, basename($path));
        } else {
            throw new Exception('Bitte Datei hochladen oder Server-Pfad angeben.');
        }

        $globalMarkup = article_import_global_markup_percent();
        $success = 'Import abgeschlossen: '
            . (int)$stats['created'] . ' neu, '
            . (int)$stats['updated'] . ' aktualisiert, '
            . (int)$stats['skipped'] . ' übersprungen. '
            . 'Lieferanten neu: ' . (int)$stats['suppliers_created'] . ', '
            . 'Kategorien neu: ' . (int)$stats['categories_created'] . '.';
        if (!empty($stats['errors'])) {
            $error = implode(' | ', array_slice($stats['errors'], 0, 5));
        }
    } catch (Exception $e) {
        $error = 'Import fehlgeschlagen: ' . $e->getMessage();
    }
}

$samplePaths = [
    'Inverquark Preisliste 2026' => dirname(__DIR__, 2) . '/Preisliste/Inverquark_Preisliste_2026_Lutrax.xlsx',
    'CF Group Adria (XLSX)' => dirname(__DIR__, 3) . '/Artikel/Artikel_CF_Group_Adria_ERPNext_DE_komplett.xlsx',
    'Fluidra Nettopreisliste (PDF)' => dirname(__DIR__, 3) . '/Artikel/103185 Lutrax Handels Gmbh Nettopreisliste 2026.pdf',
];
$templateHeaders = ArticlePriceImport::getTemplateHeaders();
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Artikel-Preislisten Import</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <link rel="stylesheet" href="../../assets/css/article-form.css">
    <style>
        .import-grid { display:grid; grid-template-columns:1fr 1fr; gap:20px; }
        @media (max-width: 960px) { .import-grid { grid-template-columns:1fr; } }
        .import-card { background:#fff; border:1px solid #e5e7eb; border-radius:10px; padding:18px; }
        .import-card h3 { margin:0 0 10px; }
        .preview-table { width:100%; border-collapse:collapse; font-size:12px; }
        .preview-table th, .preview-table td { border:1px solid #e5e7eb; padding:6px 8px; text-align:left; vertical-align:top; }
        .preview-table th { background:#f8fafc; }
    </style>
</head>
<body>
<?php include __DIR__ . '/../../templates/header.php'; ?>
<?php include __DIR__ . '/../../templates/navigation.php'; ?>

<main class="main-content">
    <div class="page-header">
        <div>
            <h1>Artikel-Preislisten Import</h1>
            <p class="hint">Import für <strong>Inverquark</strong>, <strong>CF Group / ERPNext (XLSX)</strong>, <strong>Fluidra (PDF)</strong> sowie universelle <strong>CSV/XLSX-Importvorlage</strong> mit allen Artikelfeldern.</p>
        </div>
        <div class="page-actions">
            <a href="?download=template" class="btn btn-secondary">📄 Importvorlage (CSV)</a>
            <a href="index.php" class="btn btn-secondary">← Artikelstamm</a>
        </div>
    </div>

    <?php if ($success): ?><div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>

    <div class="import-grid">
        <div class="import-card">
            <h3>VK-Aufschlag (Netto EK → VK)</h3>
            <p class="hint">Priorität: <strong>Artikel</strong> → <strong>Artikelgruppe</strong> → <strong>Lieferant</strong> → <strong>Global</strong> · <a href="vk_markup.php">VK-Aufschläge zentral verwalten</a></p>
            <form method="POST" class="form-row">
                <div class="form-group" style="max-width:180px;">
                    <label for="global_markup_only">Global (%)</label>
                    <input type="number" step="0.01" id="global_markup_only" name="global_markup_percent" value="<?php echo htmlspecialchars((string)$globalMarkup); ?>">
                </div>
                <div class="form-group" style="display:flex;align-items:end;">
                    <button type="submit" name="save_global_markup" value="1" class="btn btn-secondary">Speichern</button>
                </div>
            </form>
            <form method="POST" style="margin-top:12px;">
                <label><input type="checkbox" name="only_zero_vk" value="1"> Nur Artikel ohne VK (&le; 0) neu berechnen</label><br>
                <button type="submit" name="recalculate_vk" value="1" class="btn btn-secondary" style="margin-top:8px;">VK aus EK + Aufschlag neu berechnen</button>
            </form>
        </div>

        <div class="import-card">
            <h3>Unterstützte Listen</h3>
            <ul class="hint" style="margin:0;padding-left:18px;">
                <li><strong>Inverquark XLSX</strong> – Art.-Nr., Beschreibung, Rabattgruppe (A/B), Listenpreis, Rabatt, Ihr Preis (EK); Warengruppen aus Überschriften; Lieferant „Inverquark“</li>
                <li><strong>ERPNext XLSX</strong> – vollständiger Artikelstamm-Export (Code, Gruppe, EK, VK, Lieferant, …)</li>
                <li><strong>Fluidra PDF</strong> – Nettopreisliste mit Staffelpreisen</li>
                <li><strong>Importvorlage CSV/XLSX</strong> – alle Felder: Lieferant, Listenpreis, EK, VK, Rabatt, Lager, Barcode, Webshop, Staffelpreise, …</li>
            </ul>
            <p class="hint" style="margin-top:10px;">
                <a href="?download=template">Importvorlage herunterladen</a> (Semikolon-CSV mit Beispielzeile).
                Spalten: <?php echo htmlspecialchars(implode(', ', $templateHeaders)); ?>
            </p>
        </div>
    </div>

    <div class="import-card" style="margin-top:20px;">
        <h3>Preisliste importieren</h3>
        <form method="POST" enctype="multipart/form-data">
            <div class="form-row">
                <div class="form-group">
                    <label for="import_format">Format</label>
                    <select id="import_format" name="import_format">
                        <option value="auto">Automatisch erkennen</option>
                        <option value="inverquark_xlsx">Inverquark Preisliste (XLSX)</option>
                        <option value="erpnext_xlsx">ERPNext / CF Group (XLSX)</option>
                        <option value="template_csv">Importvorlage (CSV)</option>
                        <option value="template_xlsx">Importvorlage (XLSX)</option>
                        <option value="fluidra_pdf">Fluidra Nettopreisliste (PDF)</option>
                    </select>
                </div>
                <div class="form-group">
                    <label for="price_file">Datei</label>
                    <input type="file" id="price_file" name="price_file" accept=".xlsx,.xls,.csv,.pdf">
                </div>
            </div>

            <div class="form-row">
                <div class="form-group" style="flex:1;">
                    <label for="server_path">Alternativ: Server-Pfad</label>
                    <input type="text" id="server_path" name="server_path" placeholder="C:/Pfad/Artikel_CF_Group_Adria_ERPNext_DE_komplett.xlsx" style="width:100%;max-width:640px;">
                    <?php if (!empty($samplePaths)): ?>
                        <div class="hint" style="margin-top:6px;">
                            Beispielpfade:
                            <?php foreach ($samplePaths as $label => $path): ?>
                                <?php if (is_readable($path)): ?>
                                    <button type="button" class="btn btn-secondary btn-sm" onclick="document.getElementById('server_path').value=<?php echo json_encode(str_replace('\\', '/', $path)); ?>"><?php echo htmlspecialchars($label); ?></button>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group" style="max-width:160px;">
                    <label for="default_tax_rate">MwSt. (%)</label>
                    <input type="number" step="0.01" id="default_tax_rate" name="default_tax_rate" value="20">
                </div>
                <div class="form-group" style="max-width:160px;">
                    <label for="default_unit">Standard-Einheit</label>
                    <input type="text" id="default_unit" name="default_unit" value="Stk">
                </div>
                <div class="form-group" style="max-width:220px;">
                    <label for="vk_source">VK-Preis</label>
                    <select id="vk_source" name="vk_source">
                        <option value="calculated">Aus EK + Aufschlag berechnen</option>
                        <option value="file">Aus Datei übernehmen (XLSX)</option>
                    </select>
                </div>
                <div class="form-group" style="display:flex;align-items:end;">
                    <label><input type="checkbox" name="update_existing" value="1" checked> Bestehende Artikel aktualisieren</label>
                </div>
            </div>

            <fieldset style="border:1px solid #e5e7eb;border-radius:8px;padding:12px 16px;margin:12px 0;">
                <legend>VK-Aufschlag in % (Import)</legend>
                <div class="form-row">
                    <div class="form-group" style="max-width:160px;">
                        <label for="global_markup_percent">Global</label>
                        <input type="number" step="0.01" id="global_markup_percent" name="global_markup_percent" value="<?php echo htmlspecialchars((string)$globalMarkup); ?>">
                    </div>
                    <div class="form-group" style="max-width:160px;">
                        <label for="supplier_markup_percent">Lieferant</label>
                        <input type="number" step="0.01" id="supplier_markup_percent" name="supplier_markup_percent" placeholder="optional">
                    </div>
                    <div class="form-group" style="max-width:160px;">
                        <label for="category_markup_percent">Artikelgruppe</label>
                        <input type="number" step="0.01" id="category_markup_percent" name="category_markup_percent" placeholder="optional">
                    </div>
                    <div class="form-group" style="max-width:160px;">
                        <label for="article_markup_percent">Alle Artikel (Datei)</label>
                        <input type="number" step="0.01" id="article_markup_percent" name="article_markup_percent" placeholder="optional">
                    </div>
                </div>
                <p class="hint" style="margin:0;">Leer lassen = nur die gespeicherten Werte an Lieferant/Kategorie/Artikel bzw. global verwenden. „Alle Artikel“ setzt den Aufschlag direkt am importierten Artikel.</p>
            </fieldset>

            <div class="form-row">
                <button type="submit" name="preview_import" value="1" class="btn btn-secondary">Vorschau</button>
                <button type="submit" name="run_import" value="1" class="btn btn-primary">Import starten</button>
            </div>
        </form>
    </div>

    <?php if ($preview): ?>
        <div class="import-card" style="margin-top:20px;">
            <h3>Vorschau (erste <?php echo count($preview); ?><?php if ($previewTotal > count($preview)): ?> von <?php echo (int)$previewTotal; ?><?php endif; ?> Zeilen)</h3>
            <table class="preview-table">
                <thead>
                    <tr>
                        <th>Art.-Nr.</th>
                        <th>Bezeichnung</th>
                        <th>Gruppe</th>
                        <th>Lieferant</th>
                        <th>Listenpreis</th>
                        <th>EK</th>
                        <th>VK (Datei)</th>
                        <th>Rabatt</th>
                        <th>Einheit</th>
                        <th>Herst.-Nr.</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($preview as $row): ?>
                    <tr>
                        <td><?php echo htmlspecialchars((string)($row['article_number'] ?? '')); ?></td>
                        <td><?php echo htmlspecialchars(mb_substr((string)($row['name'] ?? ''), 0, 60)); ?></td>
                        <td><?php echo htmlspecialchars((string)($row['category_name'] ?? '')); ?><?php if (!empty($row['discount_group'])) echo ' / ' . htmlspecialchars((string)$row['discount_group']); ?></td>
                        <td><?php echo htmlspecialchars((string)($row['supplier_name'] ?? '')); ?></td>
                        <td><?php echo number_format((float)($row['list_price'] ?? 0), 2, ',', '.'); ?></td>
                        <td><?php echo number_format((float)($row['purchase_price'] ?? 0), 2, ',', '.'); ?></td>
                        <td><?php echo number_format((float)($row['selling_price'] ?? 0), 2, ',', '.'); ?></td>
                        <td><?php
                            if (isset($row['discount_percent']) && $row['discount_percent'] !== null && $row['discount_percent'] !== '') {
                                echo number_format((float)$row['discount_percent'] * 100, 0, ',', '.') . ' %';
                            }
                        ?></td>
                        <td><?php echo htmlspecialchars((string)($row['unit'] ?? '')); ?><?php if (!empty($row['sales_unit']) && ($row['sales_unit'] ?? '') !== ($row['unit'] ?? '')) echo ' / ' . htmlspecialchars((string)$row['sales_unit']); ?></td>
                        <td><?php echo htmlspecialchars((string)($row['manufacturer_part_number'] ?? '')); ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>

    <?php if ($stats): ?>
        <div class="import-card" style="margin-top:20px;">
            <h3>Import-Statistik</h3>
            <ul>
                <li>Zeilen gesamt: <?php echo (int)$stats['total_rows']; ?></li>
                <li>Neu angelegt: <?php echo (int)$stats['created']; ?></li>
                <li>Aktualisiert: <?php echo (int)$stats['updated']; ?></li>
                <li>Übersprungen: <?php echo (int)$stats['skipped']; ?></li>
                <li>Lieferanten neu: <?php echo (int)$stats['suppliers_created']; ?></li>
                <li>Artikelgruppen neu: <?php echo (int)$stats['categories_created']; ?></li>
            </ul>
        </div>
    <?php endif; ?>
</main>

<?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
