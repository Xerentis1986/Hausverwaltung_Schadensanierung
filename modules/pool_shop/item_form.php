<?php

require_once __DIR__ . '/../website/cms_auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/pool_shop.class.php';
require_once __DIR__ . '/pool_shop_article_sync.php';
require_once __DIR__ . '/../articles/article.class.php';

initDatabase();
cms_require_access();

$categoryId = (int)($_GET['category_id'] ?? $_POST['category_id'] ?? 0);
$cat = $categoryId ? PoolShop::getCategoryById($categoryId) : null;
$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$row = $id ? PoolShop::getItemById($id) : null;
if ($id && (!$row || (int)$row['category_id'] !== $categoryId)) {
    header('Location: index.php?error=Position+ungültig');
    exit;
}
if (!$cat) {
    header('Location: index.php');
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $_POST['category_id'] = $categoryId;
        PoolShop::saveItem($_POST, $id ?: null);
        header('Location: items.php?category_id=' . $categoryId . '&success=Position+gespeichert');
        exit;
    } catch (Throwable $e) {
        $error = $e->getMessage();
        $row = array_merge($row ?: [], $_POST);
    }
}

$d = $row ?: [
    'kind' => 'pool_variant', 'title' => '', 'slug' => '', 'description' => '',
    'extra_group' => '', 'variant_length_m' => '', 'variant_width_m' => '', 'variant_depth_m' => '',
    'article_id' => '', 'price_mode' => 'fixed', 'price_fixed' => 0, 'price_per_sqm' => 0,
    'min_bill_surface_m2' => 15, 'sort_order' => 10, 'is_active' => 1,
];
$linkedArticle = !empty($d['article_id']) ? Article::getById((int) $d['article_id']) : null;
$syncArticleDefault = empty($d['article_id']);
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <title>Position - Pool-Konfigurator</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <link rel="stylesheet" href="../../assets/css/document_items.css">
    <link rel="stylesheet" href="../../assets/css/beleg_form.css">
</head>
<body>
<?php include __DIR__ . '/../../templates/header.php'; ?>
<?php include __DIR__ . '/../../templates/navigation.php'; ?>

<main class="main-content">
    <div class="page-header">
        <h1><?php echo $id ? 'Position bearbeiten' : 'Neue Position'; ?></h1>
        <a href="items.php?category_id=<?php echo $categoryId; ?>" class="btn btn-secondary">← Zurück</a>
    </div>
    <?php if ($error): ?><div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>

    <form method="post" style="padding:1.25rem;border:1px solid #ddd;border-radius:8px;background:#fff;">
        <input type="hidden" name="category_id" value="<?php echo $categoryId; ?>">
        <div class="form-group">
            <label>Art</label>
            <select name="kind" class="form-control">
                <?php foreach (['pool_variant' => 'Pool-Ausführung (eine wählbar)', 'package' => 'Technik-Paket (eine wählbar)', 'extra' => 'Extra (Gruppe = Radio im Shop; leer = Checkbox)'] as $k => $lab): ?>
                    <option value="<?php echo $k; ?>" <?php echo ($d['kind'] ?? '') === $k ? 'selected' : ''; ?>><?php echo htmlspecialchars($lab); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-row">
            <div class="form-group">
                <label>Titel *</label>
                <input name="title" class="form-control" required value="<?php echo htmlspecialchars((string)$d['title']); ?>">
            </div>
            <div class="form-group">
                <label>Slug *</label>
                <input name="slug" class="form-control" required value="<?php echo htmlspecialchars((string)$d['slug']); ?>">
            </div>
        </div>
        <div class="form-group">
            <label>Beschreibung</label>
            <textarea name="description" class="form-control" rows="3"><?php echo htmlspecialchars((string)($d['description'] ?? '')); ?></textarea>
        </div>
        <?php if (db()->columnExists('pool_shop_items', 'translations_json')): ?>
        <div class="form-group">
            <label>Übersetzungen (JSON)</label>
            <textarea name="translations_json" class="form-control" rows="5" placeholder='{"en":{"title":"…","description":"…"}}'><?php echo htmlspecialchars((string)($d['translations_json'] ?? '')); ?></textarea>
        </div>
        <?php endif; ?>
        <div class="form-row">
            <div class="form-group">
                <label>Extra-Gruppe (nur bei „Extra“; gleicher Name = genau eine Option im Konfigurator)</label>
                <input name="extra_group" class="form-control" value="<?php echo htmlspecialchars((string)($d['extra_group'] ?? '')); ?>" placeholder="z. B. folie_farbe">
            </div>
        </div>
        <p class="hint">Bei Pool-Ausführung optional Innenmaß in m (Shop übernimmt diese Werte für Kalkulation &amp; Text):</p>
        <div class="form-row">
            <div class="form-group">
                <label>Variante Länge (m)</label>
                <input name="variant_length_m" class="form-control" type="number" step="0.01" value="<?php echo htmlspecialchars((string)($d['variant_length_m'] ?? '')); ?>" placeholder="leer = frei">
            </div>
            <div class="form-group">
                <label>Variante Breite (m)</label>
                <input name="variant_width_m" class="form-control" type="number" step="0.01" value="<?php echo htmlspecialchars((string)($d['variant_width_m'] ?? '')); ?>">
            </div>
            <div class="form-group">
                <label>Variante Tiefe (m)</label>
                <input name="variant_depth_m" class="form-control" type="number" step="0.01" value="<?php echo htmlspecialchars((string)($d['variant_depth_m'] ?? '')); ?>">
            </div>
        </div>
        <div class="form-group" style="padding:1rem;background:#f8fafc;border:1px solid #e5e7eb;border-radius:8px;">
            <label><strong>Artikel aus Artikelstamm</strong></label>
            <p class="hint" style="margin:0 0 10px;">Position mit einem bestehenden Artikel verknüpfen — für Angebote, Aufträge und Preis „aus Artikel“.</p>
            <input type="hidden" name="article_id" id="article_id" value="<?php echo htmlspecialchars((string)($d['article_id'] ?? '')); ?>">
            <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:flex-start;max-width:720px;">
                <div class="article-search-container" style="flex:1;min-width:260px;">
                    <input type="text" id="article_search" class="form-control" autocomplete="off"
                           placeholder="Artikelnummer oder Name suchen…"
                           value="<?php echo $linkedArticle ? htmlspecialchars($linkedArticle['article_number'] . ' — ' . $linkedArticle['name']) : ''; ?>">
                    <div id="article_suggestions" class="article-suggestions"></div>
                </div>
                <button type="button" class="btn btn-secondary" id="btn-open-article-picker">📋 Artikelstamm öffnen</button>
                <button type="button" class="btn btn-secondary btn-sm" id="btn-clear-article">Verknüpfung lösen</button>
            </div>
            <div id="linked-article-info" style="margin-top:10px;<?php echo $linkedArticle ? '' : 'display:none;'; ?>">
                <?php if ($linkedArticle): ?>
                    Verknüpft: <a href="../articles/view.php?id=<?php echo (int)$linkedArticle['id']; ?>" target="_blank"><?php echo htmlspecialchars($linkedArticle['article_number']); ?></a>
                    · <?php echo htmlspecialchars($linkedArticle['name']); ?>
                    · VK <?php echo number_format((float)$linkedArticle['selling_price'], 2, ',', '.'); ?> €
                <?php endif; ?>
            </div>
            <label style="display:block;margin-top:12px;">
                <input type="checkbox" name="sync_article" value="1" <?php echo $syncArticleDefault ? 'checked' : ''; ?>>
                Beim Speichern Artikel im Stamm anlegen bzw. Preise/Bezeichnung aktualisieren
            </label>
        </div>
        <div class="form-group">
            <label>Preis-Modus</label>
            <select name="price_mode" class="form-control" id="price_mode">
                <option value="fixed" <?php echo ($d['price_mode'] ?? '') === 'fixed' ? 'selected' : ''; ?>>Fester Pauschalpreis</option>
                <option value="per_sqm_water" <?php echo ($d['price_mode'] ?? '') === 'per_sqm_water' ? 'selected' : ''; ?>>€ pro m² Wasserfläche (× max(Istfläche, Mindestfläche))</option>
                <option value="from_article" <?php echo ($d['price_mode'] ?? '') === 'from_article' ? 'selected' : ''; ?>>Preis aus Artikel-Verkaufspreis</option>
            </select>
        </div>
        <div class="form-row">
            <div class="form-group">
                <label>Pauschalpreis (€)</label>
                <input name="price_fixed" class="form-control" type="number" step="0.01" value="<?php echo htmlspecialchars((string)$d['price_fixed']); ?>">
            </div>
            <div class="form-group">
                <label>€ / m² Wasserfläche</label>
                <input name="price_per_sqm" class="form-control" type="number" step="0.01" value="<?php echo htmlspecialchars((string)$d['price_per_sqm']); ?>">
            </div>
            <div class="form-group">
                <label>Mindest-Abrechnungsfläche (m²)</label>
                <input name="min_bill_surface_m2" class="form-control" type="number" step="0.01" value="<?php echo htmlspecialchars((string)$d['min_bill_surface_m2']); ?>">
            </div>
        </div>
        <div class="form-row">
            <div class="form-group">
                <label>Sortierung</label>
                <input name="sort_order" class="form-control" type="number" value="<?php echo (int)($d['sort_order'] ?? 0); ?>">
            </div>
            <div class="form-group" style="align-self:flex-end;">
                <label><input type="checkbox" name="is_active" value="1" <?php echo !empty($d['is_active']) ? 'checked' : ''; ?>> Aktiv</label>
            </div>
        </div>
        <button type="submit" class="btn btn-primary">Speichern</button>
    </form>
</main>
<script src="../../assets/js/article_picker.js"></script>
<script>
(function () {
    const searchEndpoint = 'article_search.php';
    const priceMode = document.getElementById('price_mode');
    const priceFixed = document.querySelector('[name="price_fixed"]');

    function onArticleSelected(article) {
        if (!article) {
            return;
        }
        if (priceMode && priceMode.value !== 'per_sqm_water') {
            const useArticlePrice = confirm(
                'Verkaufspreis aus Artikel übernehmen?\n\n' +
                article.article_number + ' — ' + formatPrice(article.effective_price || article.selling_price) + ' €'
            );
            if (useArticlePrice) {
                priceMode.value = 'from_article';
                if (priceFixed) {
                    priceFixed.value = Number(article.effective_price || article.selling_price || 0).toFixed(2);
                }
            }
        }
    }

    function formatPrice(value) {
        return Number(value || 0).toLocaleString('de-AT', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    const picker = ArticlePicker.bindInlineSearch({
        searchInputId: 'article_search',
        hiddenInputId: 'article_id',
        suggestionsId: 'article_suggestions',
        infoId: 'linked-article-info',
        searchEndpoint: searchEndpoint,
        onSelect: onArticleSelected,
    });

    document.getElementById('btn-open-article-picker').addEventListener('click', function () {
        ArticlePicker.open({
            searchEndpoint: searchEndpoint,
            initialQuery: document.getElementById('article_search').value.trim(),
            onSelect: function (article) {
                picker.applyArticle(article);
                onArticleSelected(article);
            },
        });
    });

    document.getElementById('btn-clear-article').addEventListener('click', function () {
        picker.clear();
    });
})();
</script>
<?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
