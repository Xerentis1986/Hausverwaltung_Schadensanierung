<?php
/**
 * Webshop-Preislisten (Rabatte pro Kunde, Kundenart, Kategorie, Artikel)
 */

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../articles/article.class.php';
require_once __DIR__ . '/shop_pricing.class.php';

initDatabase();
Auth::requireLogin();

$message = '';
$error = '';
$hasWebshop = ShopPricing::tableExists();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $hasWebshop) {
    if (isset($_POST['save_rule'])) {
        $result = ShopPricing::saveRule([
            'id' => $_POST['id'] ?? 0,
            'customer_id' => $_POST['customer_id'] ?? '',
            'customer_type' => $_POST['customer_type'] ?? 'all',
            'category_id' => $_POST['category_id'] ?? '',
            'article_id' => $_POST['article_id'] ?? '',
            'discount_percent' => $_POST['discount_percent'] ?? '',
            'fixed_price' => $_POST['fixed_price'] ?? '',
            'note' => $_POST['note'] ?? '',
            'is_active' => !empty($_POST['is_active']),
        ]);
        if ($result['success']) {
            $message = $result['message'];
        } else {
            $error = $result['message'];
        }
    } elseif (isset($_POST['delete_id'])) {
        $result = ShopPricing::deleteRule((int) $_POST['delete_id']);
        $message = $result['success'] ? $result['message'] : '';
        $error = $result['success'] ? '' : ($result['message'] ?? 'Löschen fehlgeschlagen');
    }
}

$filterScope = (string) ($_GET['scope'] ?? '');
$filterCustomerType = (string) ($_GET['customer_type'] ?? '');
$filterCustomerId = (int) ($_GET['customer_id'] ?? 0);
$filterCategoryId = (int) ($_GET['category_id'] ?? 0);

$filters = [];
if ($filterScope === 'global' || $filterScope === 'customer') {
    $filters['scope'] = $filterScope;
}
if (in_array($filterCustomerType, ['private', 'b2b', 'all'], true)) {
    $filters['customer_type'] = $filterCustomerType;
}
if ($filterCustomerId > 0) {
    $filters['customer_id'] = $filterCustomerId;
}
if ($filterCategoryId > 0) {
    $filters['category_id'] = $filterCategoryId;
}

$rules = $hasWebshop ? ShopPricing::listRules($filters) : [];
$categories = Article::getCategoriesFlatTree();
$customers = db()->fetchAll(
    'SELECT id, customer_number, company_name, first_name, last_name, customer_type
     FROM customers ORDER BY company_name, last_name LIMIT 500'
);

$editId = (int) ($_GET['edit'] ?? 0);
$editRule = null;
if ($editId > 0) {
    foreach ($rules as $r) {
        if ((int) $r['id'] === $editId) {
            $editRule = $r;
            break;
        }
    }
    if (!$editRule) {
        $editRule = db()->fetchOne('SELECT * FROM shop_price_rules WHERE id = ?', [$editId]);
    }
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Preislisten (Webshop) - CRM</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
</head>
<body>
<?php include __DIR__ . '/../../templates/header.php'; ?>
<?php include __DIR__ . '/../../templates/navigation.php'; ?>

<main class="main-content">
    <div class="page-header">
        <h1>Preislisten (Webshop)</h1>
        <div class="page-actions">
            <a href="../articles/index.php" class="btn btn-secondary">← Artikelstamm</a>
            <a href="accounts.php" class="btn btn-secondary">Shop-Konten</a>
        </div>
    </div>

    <?php if (!$hasWebshop): ?>
        <div class="alert alert-error">Webshop-Tabellen fehlen. Bitte CRM öffnen / Datenbank-Update 2.43.0 ausführen.</div>
    <?php else: ?>

    <?php if ($message): ?><div class="alert alert-success"><?php echo htmlspecialchars($message); ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>

    <div class="form-section" style="margin-bottom:24px;">
        <h3>Filter</h3>
        <form method="get" class="form-row" style="flex-wrap:wrap;gap:12px;align-items:flex-end;">
            <div class="form-group">
                <label>Geltungsbereich</label>
                <select name="scope">
                    <option value="">Alle</option>
                    <option value="global" <?php echo $filterScope === 'global' ? 'selected' : ''; ?>>Global (B2B/B2C)</option>
                    <option value="customer" <?php echo $filterScope === 'customer' ? 'selected' : ''; ?>>Einzelkunden</option>
                </select>
            </div>
            <div class="form-group">
                <label>Kundenart</label>
                <select name="customer_type">
                    <option value="">Alle</option>
                    <option value="private" <?php echo $filterCustomerType === 'private' ? 'selected' : ''; ?>>B2C (Privat)</option>
                    <option value="b2b" <?php echo $filterCustomerType === 'b2b' ? 'selected' : ''; ?>>B2B</option>
                    <option value="all" <?php echo $filterCustomerType === 'all' ? 'selected' : ''; ?>>Alle Kunden</option>
                </select>
            </div>
            <div class="form-group">
                <label>Kunde</label>
                <select name="customer_id">
                    <option value="0">—</option>
                    <?php foreach ($customers as $c): ?>
                        <?php
                        $label = trim(($c['company_name'] ?? '') !== '' ? $c['company_name'] : ($c['first_name'] . ' ' . $c['last_name']));
                        $label .= ' (' . ($c['customer_number'] ?? '') . ')';
                        ?>
                        <option value="<?php echo (int)$c['id']; ?>" <?php echo $filterCustomerId === (int)$c['id'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($label); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label>Artikelkategorie</label>
                <select name="category_id">
                    <option value="0">—</option>
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?php echo (int)$cat['id']; ?>" <?php echo $filterCategoryId === (int)$cat['id'] ? 'selected' : ''; ?>>
                            <?php echo str_repeat('— ', (int)($cat['_depth'] ?? 0)) . htmlspecialchars($cat['name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button type="submit" class="btn btn-primary">Filtern</button>
            <a href="price_lists.php" class="btn btn-secondary">Zurücksetzen</a>
        </form>
    </div>

    <div class="form-section" style="max-width:720px;margin-bottom:30px;">
        <h3><?php echo $editRule ? 'Regel bearbeiten' : 'Neue Preisregel'; ?></h3>
        <form method="post">
            <?php if ($editRule): ?>
                <input type="hidden" name="id" value="<?php echo (int)$editRule['id']; ?>">
            <?php endif; ?>
            <input type="hidden" name="save_rule" value="1">
            <div class="form-row">
                <div class="form-group">
                    <label>Kunde (optional — leer = global nach Kundenart)</label>
                    <select name="customer_id">
                        <option value="">— Global —</option>
                        <?php foreach ($customers as $c): ?>
                            <?php
                            $label = trim(($c['company_name'] ?? '') !== '' ? $c['company_name'] : ($c['first_name'] . ' ' . $c['last_name']));
                            ?>
                            <option value="<?php echo (int)$c['id']; ?>" <?php echo (int)($editRule['customer_id'] ?? $filterCustomerId) === (int)$c['id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($label); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Kundenart (wenn kein Einzelkunde)</label>
                    <select name="customer_type">
                        <option value="all" <?php echo ($editRule['customer_type'] ?? 'all') === 'all' ? 'selected' : ''; ?>>Alle</option>
                        <option value="private" <?php echo ($editRule['customer_type'] ?? '') === 'private' ? 'selected' : ''; ?>>B2C</option>
                        <option value="b2b" <?php echo ($editRule['customer_type'] ?? '') === 'b2b' ? 'selected' : ''; ?>>B2B</option>
                    </select>
                </div>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label>Artikelkategorie (optional)</label>
                    <select name="category_id">
                        <option value="">— Alle Kategorien —</option>
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?php echo (int)$cat['id']; ?>" <?php echo (int)($editRule['category_id'] ?? $filterCategoryId) === (int)$cat['id'] ? 'selected' : ''; ?>>
                                <?php echo str_repeat('— ', (int)($cat['_depth'] ?? 0)) . htmlspecialchars($cat['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Einzelner Artikel (optional)</label>
                    <input type="hidden" name="article_id" id="price_rule_article_id" value="<?php echo htmlspecialchars((string)($editRule['article_id'] ?? '')); ?>">
                    <div class="form-row" style="gap:8px;align-items:center;flex-wrap:wrap;">
                        <input type="text" id="price_rule_article_label" class="form-control" readonly
                               style="flex:1;min-width:220px;background:#f8f9fa;"
                               value="<?php
                               if (!empty($editRule['article_id'])) {
                                   $lbl = trim(($editRule['article_number'] ?? '') . ' – ' . ($editRule['article_name'] ?? ''));
                                   echo htmlspecialchars($lbl !== ' – ' ? $lbl : 'Artikel #' . (int)$editRule['article_id']);
                               }
                               ?>"
                               placeholder="Kein Artikel gewählt">
                        <button type="button" class="btn btn-secondary" id="price_rule_pick_article">Artikel wählen…</button>
                        <button type="button" class="btn btn-secondary" id="price_rule_clear_article">Leeren</button>
                    </div>
                    <small class="hint">Rabatt/Festpreis nur für diesen Artikel. Suche im Artikelstamm.</small>
                </div>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label>Rabatt (%)</label>
                    <input type="text" name="discount_percent" value="<?php echo htmlspecialchars((string)($editRule['discount_percent'] ?? '')); ?>" placeholder="z. B. 10">
                </div>
                <div class="form-group">
                    <label>Festpreis netto (€, optional statt %)</label>
                    <input type="text" name="fixed_price" value="<?php echo htmlspecialchars((string)($editRule['fixed_price'] ?? '')); ?>" placeholder="z. B. 49,90">
                </div>
            </div>
            <div class="form-group">
                <label>Notiz</label>
                <input type="text" name="note" maxlength="255" value="<?php echo htmlspecialchars((string)($editRule['note'] ?? '')); ?>">
            </div>
            <div class="form-group">
                <label><input type="checkbox" name="is_active" value="1" <?php echo !isset($editRule['is_active']) || !empty($editRule['is_active']) ? 'checked' : ''; ?>> Aktiv</label>
            </div>
            <button type="submit" class="btn btn-primary"><?php echo $editRule ? 'Speichern' : 'Regel anlegen'; ?></button>
            <?php if ($editRule): ?>
                <a href="price_lists.php" class="btn btn-secondary">Abbrechen</a>
            <?php endif; ?>
        </form>
        <p class="card-hint">Priorität: Einzelkunde + Artikel &gt; Einzelkunde + Kategorie &gt; Kundenart + Kategorie &gt; global. Zusätzlich: Festpreise im Artikelstamm unter Kundenpreise.</p>
    </div>

    <div class="data-table-container">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Kunde / Art</th>
                    <th>Kategorie / Artikel</th>
                    <th>Rabatt</th>
                    <th>Festpreis</th>
                    <th>Status</th>
                    <th>Aktion</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$rules): ?>
                    <tr><td colspan="6">Keine Regeln für die Filterauswahl.</td></tr>
                <?php else: ?>
                    <?php foreach ($rules as $rule): ?>
                        <tr>
                            <td>
                                <?php if ($rule['customer_id']): ?>
                                    <?php echo htmlspecialchars(trim(($rule['company_name'] ?? '') ?: ($rule['first_name'] . ' ' . $rule['last_name']))); ?>
                                <?php else: ?>
                                    Global · <?php echo htmlspecialchars(strtoupper((string)$rule['customer_type'])); ?>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($rule['article_id']): ?>
                                    Artikel #<?php echo (int)$rule['article_id']; ?>
                                    <?php if ($rule['article_name']): ?> — <?php echo htmlspecialchars($rule['article_name']); ?><?php endif; ?>
                                <?php elseif ($rule['category_id']): ?>
                                    <?php echo htmlspecialchars($rule['category_name'] ?? 'Kategorie'); ?>
                                <?php else: ?>
                                    Alle Kategorien
                                <?php endif; ?>
                            </td>
                            <td><?php echo $rule['discount_percent'] !== null ? htmlspecialchars((string)$rule['discount_percent']) . ' %' : '—'; ?></td>
                            <td><?php echo $rule['fixed_price'] !== null ? number_format((float)$rule['fixed_price'], 2, ',', '.') . ' €' : '—'; ?></td>
                            <td><?php echo !empty($rule['is_active']) ? 'Aktiv' : 'Inaktiv'; ?></td>
                            <td>
                                <a href="price_lists.php?edit=<?php echo (int)$rule['id']; ?>" class="btn btn-sm btn-primary">Bearbeiten</a>
                                <form method="post" style="display:inline;" onsubmit="return confirm('Regel löschen?');">
                                    <input type="hidden" name="delete_id" value="<?php echo (int)$rule['id']; ?>">
                                    <button type="submit" class="btn btn-sm btn-danger">Löschen</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</main>
<script src="../../assets/js/article_picker.js"></script>
<script>
(function () {
    var pickBtn = document.getElementById('price_rule_pick_article');
    var clearBtn = document.getElementById('price_rule_clear_article');
    var idInput = document.getElementById('price_rule_article_id');
    var labelInput = document.getElementById('price_rule_article_label');
    if (!pickBtn || !window.ArticlePicker) return;

    pickBtn.addEventListener('click', function () {
        ArticlePicker.open({
            searchEndpoint: 'article_search.php',
            initialQuery: labelInput.value.trim(),
            onSelect: function (article) {
                idInput.value = article.id;
                labelInput.value = (article.article_number || '') + ' – ' + (article.name || '');
            }
        });
    });

    if (clearBtn) {
        clearBtn.addEventListener('click', function () {
            idInput.value = '';
            labelInput.value = '';
        });
    }
})();
</script>
</body>
</html>
