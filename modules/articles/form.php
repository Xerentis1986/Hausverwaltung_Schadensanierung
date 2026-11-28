<?php
/**
 * Artikel Formular (Erstellen/Bearbeiten)
 * CRM & ERP System - Lagerverwaltung
 */

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/article.class.php';
require_once __DIR__ . '/../settings/settings.class.php';
require_once __DIR__ . '/../../includes/document_items_helpers.php';
document_items_load_modal_data();

try {
    initDatabase();
} catch (Exception $e) {
    die('<h2>Datenbank-Fehler</h2><p>' . htmlspecialchars($e->getMessage()) . '</p><p><a href="../../update_database.php">Datenbank aktualisieren</a></p>');
}
Auth::requireLogin();

$articleId = $_GET['id'] ?? null;
$article = null;
$isEdit = false;

if ($articleId) {
    $article = Article::getById($articleId);
    if (!$article) {
        header('Location: index.php?error=Artikel nicht gefunden');
        exit;
    }
    $isEdit = true;
}

$suppliers = db()->fetchAll("SELECT id, company_name FROM suppliers WHERE is_active = 1 ORDER BY company_name");
$categories = Article::getCategories();

$hasVkMarkup = db()->columnExists('articles', 'vk_markup_percent');
$vkPricingConfig = [
    'globalMarkup' => $hasVkMarkup ? Settings::getArticleVkGlobalMarkupPercent() : 0,
    'categoryMarkups' => [],
    'supplierMarkups' => [],
];
if ($hasVkMarkup && db()->columnExists('article_categories', 'vk_markup_percent')) {
    foreach ($categories as $cat) {
        if ($cat['vk_markup_percent'] !== null && $cat['vk_markup_percent'] !== '') {
            $vkPricingConfig['categoryMarkups'][(int)$cat['id']] = (float)$cat['vk_markup_percent'];
        }
    }
}
if ($hasVkMarkup && db()->columnExists('suppliers', 'vk_markup_percent')) {
    foreach (db()->fetchAll('SELECT id, vk_markup_percent FROM suppliers WHERE is_active = 1') as $sup) {
        if ($sup['vk_markup_percent'] !== null && $sup['vk_markup_percent'] !== '') {
            $vkPricingConfig['supplierMarkups'][(int)$sup['id']] = (float)$sup['vk_markup_percent'];
        }
    }
}

$error = $_GET['photo_error'] ?? '';
$successMsg = $_GET['success'] ?? '';

$photoWeb = Article::getPhotoWebPath($article['photo_path'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = $_POST;
    $data['user_id'] = $_SESSION['user_id'];

    try {
        if ($isEdit) {
            $result = Article::update($articleId, $data);
        } else {
            $result = Article::create($data);
        }

        if ($result['success']) {
            $targetId = $isEdit ? (int)$articleId : (int)($result['id'] ?? 0);
            $photoWarning = '';

            if ($targetId > 0 && !empty($_POST['delete_photo'])) {
                $del = Article::deletePhoto($targetId);
                if (!$del['success']) {
                    $photoWarning = $del['message'];
                }
            }
            if ($targetId > 0 && !empty($_FILES['photo']['tmp_name'])) {
                $up = Article::uploadPhoto($targetId, $_FILES['photo']);
                if (!$up['success']) {
                    $photoWarning = $up['message'];
                }
            }

            $baseMsg = $isEdit ? 'Artikel aktualisiert' : 'Artikel erstellt';
            if ($photoWarning !== '') {
                header('Location: form.php?id=' . $targetId . '&success=' . urlencode($baseMsg) . '&photo_error=' . urlencode($photoWarning));
                exit;
            }
            header('Location: view.php?id=' . $targetId . '&success=' . urlencode($baseMsg));
            exit;
        }
        $error = $result['message'];
    } catch (Exception $e) {
        $error = 'Fehler: ' . $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $isEdit ? 'Artikel bearbeiten' : 'Neuer Artikel'; ?> - CRM & ERP System</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <link rel="stylesheet" href="../../assets/css/article-form.css">
</head>
<body>
    <?php include __DIR__ . '/../../templates/header.php'; ?>
    <?php include __DIR__ . '/../../templates/navigation.php'; ?>

    <main class="main-content">
        <div class="page-header">
            <div>
                <h1><?php echo $isEdit ? 'Artikel bearbeiten' : 'Neuer Artikel'; ?></h1>
                <?php if ($isEdit && !empty($article['article_number'])): ?>
                    <p class="hint" style="margin:4px 0 0;">Art.-Nr. <?php echo htmlspecialchars($article['article_number']); ?></p>
                <?php endif; ?>
            </div>
            <div class="page-actions">
                <?php if ($isEdit): ?>
                    <button type="button" class="btn btn-secondary" data-label-print-open data-article-id="<?php echo (int) $articleId; ?>">🏷 Etikett drucken</button>
                    <a href="view.php?id=<?php echo (int)$articleId; ?>" class="btn btn-secondary">Detailansicht</a>
                <?php endif; ?>
                <a href="index.php" class="btn btn-secondary">← Zurück</a>
            </div>
        </div>

        <?php if ($successMsg): ?>
            <div class="alert alert-success"><?php echo htmlspecialchars($successMsg); ?></div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>

        <form method="POST" action="" class="form-container" enctype="multipart/form-data">
            <div class="article-form-layout">
                <div class="article-form-main">
                    <!-- Stammdaten -->
                    <section class="article-form-card">
                        <h3>Stammdaten</h3>
                        <div class="form-row">
                            <div class="form-group">
                                <label for="article_number">Artikelnummer</label>
                                <input type="text" id="article_number" name="article_number" value="<?php echo htmlspecialchars($article['article_number'] ?? ''); ?>"
                                       placeholder="z. B. 0001, ART-12/A" maxlength="50">
                                <small>Freitext (Buchstaben, Zahlen, Sonderzeichen). Leer bei Neuanlage = kleinste freie Nummer (4-stellig, sonst 5, 6, …).</small>
                            </div>
                            <div class="form-group">
                                <label for="unit">Einheit</label>
                                <?php document_items_render_unit_field('unit', (string)($article['unit'] ?? $defaultArticleUnit), false, $defaultArticleUnit, 'unit'); ?>
                            </div>
                        </div>
                        <div class="form-group">
                            <label for="name">Bezeichnung *</label>
                            <input type="text" id="name" name="name" value="<?php echo htmlspecialchars($article['name'] ?? ''); ?>" required>
                        </div>
                        <div class="form-group">
                            <label for="description">Beschreibung</label>
                            <textarea id="description" name="description" rows="3"><?php echo htmlspecialchars($article['description'] ?? ''); ?></textarea>
                        </div>
                        <div class="form-row">
                            <div class="form-group">
                                <label for="category_id">Artikelkategorie</label>
                                <select id="category_id" name="category_id">
                                    <option value="">— keine —</option>
                                    <?php foreach ($categories as $cat): ?>
                                        <?php
                                        $dc = isset($cat['datanorm_code']) ? trim((string)$cat['datanorm_code']) : '';
                                        $optLabel = $cat['name'] . ($dc !== '' ? ' (' . $dc . ')' : '');
                                        ?>
                                        <option value="<?php echo (int)$cat['id']; ?>" <?php echo (int)($article['category_id'] ?? 0) === (int)$cat['id'] ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($optLabel); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="form-group">
                                <label for="barcode">EAN / GTIN</label>
                                <input type="text" id="barcode" name="barcode" value="<?php echo htmlspecialchars($article['barcode'] ?? ''); ?>" maxlength="50">
                            </div>
                        </div>
                        <div class="article-form-status-row">
                            <label>
                                <input type="checkbox" name="is_active" value="1" <?php echo ($article['is_active'] ?? 1) ? 'checked' : ''; ?>>
                                Aktiv
                            </label>
                            <?php if (db()->columnExists('articles', 'is_webshop')): ?>
                            <label>
                                <input type="hidden" name="is_webshop" value="0">
                                <input type="checkbox" name="is_webshop" value="1" <?php echo !empty($article['is_webshop']) ? 'checked' : ''; ?>>
                                Im Webshop anzeigen
                            </label>
                            <?php endif; ?>
                            <label>
                                <input type="checkbox" name="is_service" value="1" <?php echo ($article['is_service'] ?? 0) ? 'checked' : ''; ?>>
                                Dienstleistung (kein Lager)
                            </label>
                        </div>
                    </section>

                    <!-- Preise -->
                    <section class="article-form-card">
                        <h3>Preise</h3>
                        <div class="form-row">
                            <div class="form-group">
                                <label for="purchase_price">Einkauf (€)</label>
                                <input type="number" id="purchase_price" name="purchase_price" value="<?php echo $article['purchase_price'] ?? '0'; ?>" step="0.01" min="0">
                                <small>Netto-Einkaufspreis vom Lieferanten (Basis für VK-Aufschlag)</small>
                            </div>
                            <div class="form-group">
                                <label for="selling_price">Verkauf (€)</label>
                                <input type="number" id="selling_price" name="selling_price" value="<?php echo $article['selling_price'] ?? '0'; ?>" step="0.01" min="0">
                            </div>
                            <?php if ($hasVkMarkup): ?>
                            <div class="form-group">
                                <label for="vk_markup_percent">VK-Aufschlag (%)</label>
                                <input type="number" id="vk_markup_percent" name="vk_markup_percent" value="<?php echo htmlspecialchars((string)($article['vk_markup_percent'] ?? '')); ?>" step="0.01" placeholder="vererbt">
                                <small id="vk-markup-hint" class="card-hint">Leer = aus EK/VK berechnet; nur bei explizitem Aufschlag wird der VK daraus gesetzt</small>
                            </div>
                            <?php endif; ?>
                            <div class="form-group">
                                <label for="cost_price">Kosten (€)</label>
                                <input type="number" id="cost_price" name="cost_price" value="<?php echo $article['cost_price'] ?? '0'; ?>" step="0.01" min="0">
                                <small>Interne Kostenbasis (z. B. für Deckungsbeitrag); unabhängig vom Lieferanten-EK</small>
                            </div>
                        </div>
                        <div class="form-group">
                            <label for="tax_rate">MwSt. (%)</label>
                            <input type="number" id="tax_rate" name="tax_rate" value="<?php echo $article['tax_rate'] ?? '20'; ?>" step="0.01" min="0" style="max-width:120px;">
                        </div>
                        <?php if ($isEdit && !empty($article['id'])): ?>
                            <p class="card-hint">
                                Kundenspezifische Sonderpreise: <a href="view.php?id=<?php echo (int)$article['id']; ?>#kundenpreise">Detailansicht → Kundenpreise</a>
                            </p>
                        <?php endif; ?>
                    </section>

                    <!-- Lager -->
                    <section class="article-form-card">
                        <h3>Lager</h3>
                        <div class="form-row">
                            <div class="form-group">
                                <label for="stock_quantity">Aktueller Bestand</label>
                                <input type="number" id="stock_quantity" name="stock_quantity" value="<?php echo $article['stock_quantity'] ?? '0'; ?>" step="0.01" min="0">
                                <?php if ($isEdit): ?><small>Änderung wird als Lagerbewegung protokolliert</small><?php endif; ?>
                            </div>
                            <div class="form-group">
                                <label for="storage_location">Lagerort</label>
                                <input type="text" id="storage_location" name="storage_location" value="<?php echo htmlspecialchars($article['storage_location'] ?? ''); ?>" placeholder="z.B. Regal A3">
                            </div>
                        </div>
                        <div class="form-row">
                            <div class="form-group">
                                <label for="min_stock">Mindestbestand</label>
                                <input type="number" id="min_stock" name="min_stock" value="<?php echo $article['min_stock'] ?? '0'; ?>" step="0.01" min="0">
                            </div>
                            <div class="form-group">
                                <label for="max_stock">Höchstbestand</label>
                                <input type="number" id="max_stock" name="max_stock" value="<?php echo $article['max_stock'] ?? '0'; ?>" step="0.01" min="0">
                            </div>
                            <div class="form-group">
                                <label for="reorder_point">Meldebestand</label>
                                <input type="number" id="reorder_point" name="reorder_point" value="<?php echo $article['reorder_point'] ?? '0'; ?>" step="0.01" min="0">
                            </div>
                        </div>
                        <div class="form-row">
                            <div class="form-group">
                                <label for="weight_kg">Gewicht (kg)</label>
                                <input type="number" id="weight_kg" name="weight_kg" value="<?php echo $article['weight_kg'] ?? '0'; ?>" step="0.001" min="0">
                            </div>
                        </div>
                    </section>

                    <!-- Lieferant -->
                    <section class="article-form-card">
                        <h3>Lieferant</h3>
                        <div class="form-row">
                            <div class="form-group">
                                <label for="supplier_id">Lieferant</label>
                                <select id="supplier_id" name="supplier_id">
                                    <option value="">— Lieferant wählen —</option>
                                    <?php foreach ($suppliers as $supplier): ?>
                                        <option value="<?php echo $supplier['id']; ?>" <?php echo ($article['supplier_id'] ?? '') == $supplier['id'] ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($supplier['company_name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="form-group">
                                <label for="supplier_article_number">Lieferanten-Artikelnr.</label>
                                <input type="text" id="supplier_article_number" name="supplier_article_number" value="<?php echo htmlspecialchars($article['supplier_article_number'] ?? ''); ?>">
                            </div>
                        </div>
                    </section>

                    <!-- DATANORM -->
                    <section class="article-form-card">
                        <details>
                            <summary>DATANORM / Erweiterte Stammdaten</summary>
                            <div class="form-row" style="margin-top:12px;">
                                <div class="form-group">
                                    <label for="datanorm_matchcode">Matchcode</label>
                                    <input type="text" id="datanorm_matchcode" name="datanorm_matchcode" value="<?php echo htmlspecialchars($article['datanorm_matchcode'] ?? ''); ?>" maxlength="20">
                                </div>
                                <div class="form-group">
                                    <label for="discount_group">Rabattgruppe</label>
                                    <input type="text" id="discount_group" name="discount_group" value="<?php echo htmlspecialchars($article['discount_group'] ?? ''); ?>" maxlength="50">
                                </div>
                            </div>
                            <div class="form-row">
                                <div class="form-group">
                                    <label for="datanorm_group_1">Hauptwarengruppe (Code)</label>
                                    <input type="text" id="datanorm_group_1" name="datanorm_group_1" value="<?php echo htmlspecialchars($article['datanorm_group_1'] ?? ''); ?>" maxlength="50">
                                </div>
                                <div class="form-group">
                                    <label for="datanorm_group_2">Warengruppe</label>
                                    <input type="text" id="datanorm_group_2" name="datanorm_group_2" value="<?php echo htmlspecialchars($article['datanorm_group_2'] ?? ''); ?>" maxlength="50">
                                </div>
                            </div>
                            <div class="form-row">
                                <div class="form-group">
                                    <label for="price_indicator">Preiskennzeichen</label>
                                    <input type="text" id="price_indicator" name="price_indicator" value="<?php echo htmlspecialchars($article['price_indicator'] ?? ''); ?>" maxlength="30">
                                </div>
                                <div class="form-group">
                                    <label for="min_sales_qty">Min. Verpackungsmenge</label>
                                    <input type="number" id="min_sales_qty" name="min_sales_qty" value="<?php echo isset($article['min_sales_qty']) && $article['min_sales_qty'] !== null ? htmlspecialchars((string)$article['min_sales_qty']) : ''; ?>" step="0.001" min="0">
                                </div>
                            </div>
                            <?php if (db()->columnExists('articles', 'sales_unit')): ?>
                            <div class="form-row">
                                <div class="form-group">
                                    <label for="sales_unit">Verkaufsmaßeinheit</label>
                                    <?php document_items_render_unit_field('sales_unit', (string)($article['sales_unit'] ?? ''), false, $defaultArticleUnit, 'sales_unit', true); ?>
                                </div>
                                <div class="form-group">
                                    <label for="min_order_qty">Mindestbestellmenge (Einkauf)</label>
                                    <input type="number" id="min_order_qty" name="min_order_qty" value="<?php echo isset($article['min_order_qty']) && $article['min_order_qty'] !== null ? htmlspecialchars((string)$article['min_order_qty']) : ''; ?>" step="0.001" min="0">
                                </div>
                            </div>
                            <div class="form-row">
                                <div class="form-group">
                                    <label for="manufacturer_part_number">Hersteller-Teilenummer</label>
                                    <input type="text" id="manufacturer_part_number" name="manufacturer_part_number" value="<?php echo htmlspecialchars($article['manufacturer_part_number'] ?? ''); ?>" maxlength="100">
                                </div>
                                <div class="form-group">
                                    <label for="price_rubric">Preislisten-Rubrik</label>
                                    <input type="text" id="price_rubric" name="price_rubric" value="<?php echo htmlspecialchars($article['price_rubric'] ?? ''); ?>" maxlength="50" placeholder="z. B. R11">
                                </div>
                            </div>
                            <div class="form-row">
                                <div class="form-group">
                                    <label><input type="checkbox" name="purchase_allowed" value="1" <?php echo !isset($article['purchase_allowed']) || !empty($article['purchase_allowed']) ? 'checked' : ''; ?>> Einkauf erlaubt</label>
                                </div>
                                <div class="form-group">
                                    <label><input type="checkbox" name="sales_allowed" value="1" <?php echo !isset($article['sales_allowed']) || !empty($article['sales_allowed']) ? 'checked' : ''; ?>> Verkauf erlaubt</label>
                                </div>
                                <div class="form-group">
                                    <label><input type="checkbox" name="has_variants" value="1" <?php echo !empty($article['has_variants']) ? 'checked' : ''; ?>> Hat Varianten</label>
                                </div>
                            </div>
                            <div class="form-row">
                                <div class="form-group">
                                    <label for="price_valid_from">Preis gültig ab</label>
                                    <input type="date" id="price_valid_from" name="price_valid_from" value="<?php echo htmlspecialchars($article['price_valid_from'] ?? ''); ?>">
                                </div>
                                <div class="form-group">
                                    <label for="price_valid_to">Preis gültig bis</label>
                                    <input type="date" id="price_valid_to" name="price_valid_to" value="<?php echo htmlspecialchars($article['price_valid_to'] ?? ''); ?>">
                                </div>
                            </div>
                            <?php endif; ?>
                            <p class="card-hint">Bei gewählter Kategorie mit DATANORM-Code wird die Hauptwarengruppe beim Speichern gesetzt.</p>
                        </details>
                    </section>

                    <!-- Notizen -->
                    <section class="article-form-card">
                        <h3>Interne Notizen</h3>
                        <div class="form-group">
                            <textarea id="notes" name="notes" rows="3" placeholder="Interne Hinweise…"><?php echo htmlspecialchars($article['notes'] ?? ''); ?></textarea>
                        </div>
                    </section>
                </div>

                <aside class="article-form-sidebar">
                    <section class="article-form-card article-photo-card">
                        <h3>Artikelbild</h3>
                        <?php if ($photoWeb): ?>
                            <img src="<?php echo htmlspecialchars($photoWeb); ?>?v=<?php echo time(); ?>" alt="Artikelbild" class="article-photo-preview">
                            <label style="display:block;text-align:left;margin-bottom:12px;font-size:0.9rem;">
                                <input type="checkbox" name="delete_photo" value="1">
                                Foto entfernen
                            </label>
                        <?php else: ?>
                            <div class="article-photo-placeholder">
                                <span>📷</span>
                                <span>Noch kein Bild</span>
                            </div>
                        <?php endif; ?>
                        <div class="form-group" style="text-align:left;">
                            <label for="photo"><?php echo $photoWeb ? 'Neues Foto' : 'Foto hochladen'; ?></label>
                            <input type="file" id="photo" name="photo" accept="image/jpeg,image/png,image/gif,image/webp">
                            <small>JPG, PNG, GIF, WebP · max. 5 MB</small>
                            <p class="card-hint" style="margin-top:10px;text-align:left;">
                                Ob Fotos auf Belegen erscheinen, stellen Sie unter
                                <a href="../settings/index.php?tab=belegtexte">Einstellungen → Belegtexte</a> ein.
                            </p>
                        </div>
                    </section>
                </aside>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary">Speichern</button>
                <a href="<?php echo $isEdit ? 'view.php?id=' . (int)$articleId : 'index.php'; ?>" class="btn btn-secondary">Abbrechen</a>
            </div>
        </form>
    </main>

    <?php include __DIR__ . '/../../templates/footer.php'; ?>
    <?php include __DIR__ . '/../../templates/partials/unit_field_modal.php'; ?>
    <?php
    $unitFieldConfig = [
        'unitCreateEndpoint' => '../settings/create_unit.php',
    ];
    include __DIR__ . '/../../templates/partials/unit_field_assets.php';
    ?>
    <script>
    (function () {
        var photoInput = document.getElementById('photo');
        if (photoInput) {
            photoInput.addEventListener('change', function () {
                if (!this.files || !this.files[0]) return;
                var reader = new FileReader();
                reader.onload = function (e) {
                    var box = document.querySelector('.article-photo-card');
                    if (!box) return;
                    var img = box.querySelector('.article-photo-preview');
                    var ph = box.querySelector('.article-photo-placeholder');
                    if (!img) {
                        if (ph) ph.remove();
                        img = document.createElement('img');
                        img.className = 'article-photo-preview';
                        img.alt = 'Vorschau';
                        box.insertBefore(img, box.querySelector('.form-group'));
                    }
                    img.src = e.target.result;
                };
                reader.readAsDataURL(this.files[0]);
            });
        }

        var vkConfig = <?php echo json_encode($vkPricingConfig, JSON_UNESCAPED_UNICODE); ?>;
        var purchaseEl = document.getElementById('purchase_price');
        var sellingEl = document.getElementById('selling_price');
        var markupEl = document.getElementById('vk_markup_percent');
        var categoryEl = document.getElementById('category_id');
        var supplierEl = document.getElementById('supplier_id');
        var hintEl = document.getElementById('vk-markup-hint');
        if (!purchaseEl || !sellingEl || !markupEl) return;

        var vkManual = false;
        var markupManual = false;

        function parseNum(value) {
            if (value === null || value === undefined || value === '') return null;
            var n = parseFloat(String(value).replace(',', '.'));
            return isNaN(n) ? null : n;
        }

        function resolveMarkup() {
            var articleMarkup = parseNum(markupEl.value);
            if (articleMarkup !== null) return articleMarkup;
            var catId = categoryEl ? parseInt(categoryEl.value, 10) : 0;
            if (catId > 0 && vkConfig.categoryMarkups[catId] != null) {
                return vkConfig.categoryMarkups[catId];
            }
            var supId = supplierEl ? parseInt(supplierEl.value, 10) : 0;
            if (supId > 0 && vkConfig.supplierMarkups[supId] != null) {
                return vkConfig.supplierMarkups[supId];
            }
            return vkConfig.globalMarkup || 0;
        }

        function calcSellingPrice(ek, markup) {
            if (ek <= 0) return 0;
            return Math.round(ek * (1 + markup / 100) * 100) / 100;
        }

        function formatEuro(value) {
            return value.toLocaleString('de-AT', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        }

        function updateMarkupFromManualVk() {
            var ek = parseNum(purchaseEl.value) || 0;
            var vk = parseNum(sellingEl.value) || 0;
            if (ek > 0 && vk > 0) {
                var markup = ((vk / ek) - 1) * 100;
                markupEl.value = markup.toFixed(2);
                if (hintEl) {
                    hintEl.textContent = 'Aus EK/VK berechnet: ' + markup.toFixed(2).replace('.', ',') + ' % → VK ' + formatEuro(vk) + ' €';
                }
            }
        }

        function updateSellingFromMarkup() {
            var ek = parseNum(purchaseEl.value) || 0;
            var markup = resolveMarkup();
            var vk = calcSellingPrice(ek, markup);
            if (!vkManual) {
                sellingEl.value = vk > 0 ? vk.toFixed(2) : '0';
            }
            if (hintEl && !vkManual) {
                var source = 'global';
                if (parseNum(markupEl.value) !== null) source = 'Artikel';
                else if (categoryEl && parseInt(categoryEl.value, 10) > 0 && vkConfig.categoryMarkups[parseInt(categoryEl.value, 10)] != null) source = 'Gruppe';
                else if (supplierEl && parseInt(supplierEl.value, 10) > 0 && vkConfig.supplierMarkups[parseInt(supplierEl.value, 10)] != null) source = 'Lieferant';
                hintEl.textContent = 'Vorschlag aus ' + source + ': ' + markup.toFixed(2).replace('.', ',') + ' % → VK ' + formatEuro(vk) + ' €';
            }
        }

        function trimMarkupProvided() {
            return String(markupEl.value || '').trim() !== '';
        }

        purchaseEl.addEventListener('input', function () {
            if (vkManual) {
                updateMarkupFromManualVk();
            } else if (!markupManual) {
                markupEl.value = '';
                updateSellingFromMarkup();
            } else {
                updateSellingFromMarkup();
            }
        });
        markupEl.addEventListener('input', function () {
            markupManual = trimMarkupProvided();
            vkManual = false;
            updateSellingFromMarkup();
        });
        if (categoryEl) {
            categoryEl.addEventListener('change', function () {
                if (!vkManual && !markupManual) {
                    markupEl.value = '';
                    updateSellingFromMarkup();
                }
            });
        }
        if (supplierEl) {
            supplierEl.addEventListener('change', function () {
                if (!vkManual && !markupManual) {
                    markupEl.value = '';
                    updateSellingFromMarkup();
                }
            });
        }
        sellingEl.addEventListener('input', function () {
            vkManual = true;
            markupManual = false;
            markupEl.value = '';
            updateMarkupFromManualVk();
        });

        markupManual = trimMarkupProvided();
        if (markupManual) {
            updateSellingFromMarkup();
        } else if ((parseNum(purchaseEl.value) || 0) > 0 && (parseNum(sellingEl.value) || 0) > 0) {
            vkManual = true;
            updateMarkupFromManualVk();
        } else {
            updateSellingFromMarkup();
        }
    })();
    </script>
    <?php if ($isEdit): ?>
    <link rel="stylesheet" href="../labels/assets/label_print.css">
    <?php
    require_once __DIR__ . '/../../templates/paths.php';
    $r = crm_path_to_root();
    include __DIR__ . '/../labels/includes/label_print_dialog.php';
    ?>
    <script src="../labels/assets/label_print.js?v=4"></script>
    <?php endif; ?>
</body>
</html>
