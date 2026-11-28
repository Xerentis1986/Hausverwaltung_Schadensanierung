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
require_once __DIR__ . '/../../../../includes/document_items_helpers.php';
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

$error = '';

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
            header('Location: index.php?success=' . urlencode($isEdit ? 'Artikel aktualisiert' : 'Artikel erstellt'));
            exit;
        } else {
            $error = $result['message'];
        }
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
</head>
<body>
    <?php include __DIR__ . '/../../templates/header.php'; ?>
    <?php include __DIR__ . '/../../templates/navigation.php'; ?>
    
    <main class="main-content">
        <div class="page-header">
            <h1><?php echo $isEdit ? 'Artikel bearbeiten' : 'Neuer Artikel'; ?></h1>
            <a href="index.php" class="btn btn-secondary">← Zurück</a>
        </div>
        
        <?php if ($error): ?>
            <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>
        
        <form method="POST" action="" class="form-container">
            <div class="form-sections">
                <!-- Basisdaten -->
                <div class="form-section">
                    <h3>Basisdaten</h3>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="article_number">Artikelnummer</label>
                            <input type="text" id="article_number" name="article_number" value="<?php echo htmlspecialchars($article['article_number'] ?? ''); ?>" placeholder="Wird automatisch vergeben">
                            <small>Leer lassen für automatische Vergabe</small>
                        </div>
                        
                        <div class="form-group">
                            <label for="barcode">EAN / GTIN</label>
                            <input type="text" id="barcode" name="barcode" value="<?php echo htmlspecialchars($article['barcode'] ?? ''); ?>" maxlength="50" placeholder="z. B. 4006381333931">
                        </div>
                    </div>

                    <div class="form-row">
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
                            <small>Kategorien aus dem <strong>Hauptwarengruppen-Import (.WRG)</strong>: Feld <strong>DATANORM-Code</strong> = Hauptwarengruppe (A-Satz Spalte 10). Beim Speichern wird <code>datanorm_group_1</code> dazu gesetzt.</small>
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label for="datanorm_group_1">Hauptwarengruppe (DATANORM-Code)</label>
                            <input type="text" id="datanorm_group_1" name="datanorm_group_1" value="<?php echo htmlspecialchars($article['datanorm_group_1'] ?? ''); ?>" maxlength="50">
                            <small>Optional manuell; bei gewählter Kategorie mit Code wird dieser Wert gesetzt. Nach DATANORM-A-Import: gleicher Code wie in der Lieferanten-Datei (Spalte 10); Kategorie wird automatisch verknüpft, wenn Referenz (.WRG) oder Kategorie vorhanden ist.</small>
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
                            <label for="min_sales_qty">Min. Verp. Menge</label>
                            <input type="number" id="min_sales_qty" name="min_sales_qty" value="<?php echo isset($article['min_sales_qty']) && $article['min_sales_qty'] !== null ? htmlspecialchars((string)$article['min_sales_qty']) : ''; ?>" step="0.001" min="0" placeholder="">
                            <small>Mindest-Verkaufsmenge (z. B. aus DATANORM)</small>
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
                            <label for="unit">Einheit</label>
                            <?php document_items_render_unit_field('unit', (string)($article['unit'] ?? $defaultArticleUnit), false, $defaultArticleUnit, 'unit'); ?>
                        </div>
                    </div>
                </div>
                
                <!-- Preise -->
                <div class="form-section">
                    <h3>Preise</h3>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="purchase_price">Einkaufspreis (€)</label>
                            <input type="number" id="purchase_price" name="purchase_price" value="<?php echo $article['purchase_price'] ?? '0'; ?>" step="0.01" min="0">
                        </div>
                        
                        <div class="form-group">
                            <label for="selling_price">Verkaufspreis (€)</label>
                            <input type="number" id="selling_price" name="selling_price" value="<?php echo $article['selling_price'] ?? '0'; ?>" step="0.01" min="0">
                        </div>
                        
                        <div class="form-group">
                            <label for="cost_price">Kostenpreis (€)</label>
                            <input type="number" id="cost_price" name="cost_price" value="<?php echo $article['cost_price'] ?? '0'; ?>" step="0.01" min="0">
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label for="tax_rate">MwSt. (%)</label>
                        <input type="number" id="tax_rate" name="tax_rate" value="<?php echo $article['tax_rate'] ?? '20'; ?>" step="0.01" min="0">
                    </div>
                </div>
                
                <!-- Lager -->
                <div class="form-section">
                    <h3>Lager</h3>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="stock_quantity">Aktueller Bestand</label>
                            <input type="number" id="stock_quantity" name="stock_quantity" value="<?php echo $article['stock_quantity'] ?? '0'; ?>" step="0.01" min="0" <?php echo $isEdit ? '' : ''; ?>>
                            <?php if ($isEdit): ?>
                                <small>Änderung wird als Lagerbewegung protokolliert</small>
                            <?php endif; ?>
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
                </div>
                
                <!-- Lieferant -->
                <div class="form-section">
                    <h3>Lieferant</h3>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="supplier_id">Lieferant</label>
                            <select id="supplier_id" name="supplier_id">
                                <option value="">- Lieferant auswählen -</option>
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
                </div>
                
                <!-- Weitere Daten -->
                <div class="form-section">
                    <h3>Weitere Daten</h3>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="weight_kg">Gewicht (kg)</label>
                            <input type="number" id="weight_kg" name="weight_kg" value="<?php echo $article['weight_kg'] ?? '0'; ?>" step="0.001" min="0">
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label for="notes">Notizen</label>
                        <textarea id="notes" name="notes" rows="3"><?php echo htmlspecialchars($article['notes'] ?? ''); ?></textarea>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>
                                <input type="checkbox" name="is_active" value="1" <?php echo ($article['is_active'] ?? 1) ? 'checked' : ''; ?>>
                                Aktiv
                            </label>
                        </div>
                        
                        <div class="form-group">
                            <label>
                                <input type="checkbox" name="is_service" value="1" <?php echo ($article['is_service'] ?? 0) ? 'checked' : ''; ?>>
                                Dienstleistung (kein Lagerartikel)
                            </label>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="form-actions">
                <button type="submit" class="btn btn-primary">Speichern</button>
                <a href="index.php" class="btn btn-secondary">Abbrechen</a>
            </div>
        </form>
    </main>
    
    <?php include __DIR__ . '/../../templates/footer.php'; ?>
    <?php include __DIR__ . '/../../../../templates/partials/unit_field_modal.php'; ?>
    <?php
    $unitFieldAssetBase = '../../../../assets';
    $unitFieldConfig = [
        'unitCreateEndpoint' => '../../settings/create_unit.php',
    ];
    include __DIR__ . '/../../../../templates/partials/unit_field_assets.php';
    ?>
</body>
</html>
