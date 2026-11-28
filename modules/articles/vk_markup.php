<?php
/**
 * VK-Aufschläge zentral verwalten (Global, Lieferant, Artikelgruppe, Artikel)
 */

ini_set('display_errors', '1');
error_reporting(E_ALL);

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/article.class.php';
require_once __DIR__ . '/../settings/settings.class.php';

try {
    initDatabase();
} catch (Exception $e) {
    die('<h2>Datenbank-Fehler</h2><p>' . htmlspecialchars($e->getMessage()) . '</p>');
}

Auth::requireLogin();

$hasMarkup = db()->columnExists('articles', 'vk_markup_percent')
    && db()->columnExists('article_categories', 'vk_markup_percent')
    && db()->columnExists('suppliers', 'vk_markup_percent');

$error = '';
$success = '';
$tab = (string) ($_GET['tab'] ?? 'global');
$articleSearch = trim((string) ($_GET['article_search'] ?? ''));
$filterSupplierId = (int) ($_GET['filter_supplier_id'] ?? 0) ?: null;
$filterCategoryId = (int) ($_GET['filter_category_id'] ?? 0) ?: null;
$articlePage = max(1, (int) ($_GET['page'] ?? 1));
$articleLimit = 100;
$articleOffset = ($articlePage - 1) * $articleLimit;

function vkMarkupFmtPercent($value): string
{
    if ($value === null || $value === '') {
        return '— (vererbt)';
    }
    return number_format((float) $value, 2, ',', '.') . ' %';
}

function vkMarkupFmtEuro($value): string
{
    return number_format((float) $value, 2, ',', '.') . ' €';
}

function vkMarkupRecalcMessage(array $result): string
{
    return (int) ($result['updated'] ?? 0) . ' VK aktualisiert, ' . (int) ($result['skipped'] ?? 0) . ' unverändert/übersprungen';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $hasMarkup) {
    $action = (string) ($_POST['action'] ?? '');
    $recalculate = !empty($_POST['recalculate_vk']);

    try {
        if ($action === 'save_global') {
            Settings::setArticleVkGlobalMarkupPercent((float) str_replace(',', '.', (string) ($_POST['global_markup_percent'] ?? 0)));
            $success = 'Globaler VK-Aufschlag gespeichert.';
            if ($recalculate) {
                $result = Article::recalculateSellingPricesFromMarkup([]);
                $success .= ' ' . vkMarkupRecalcMessage($result) . '.';
            }
            $tab = 'global';
        } elseif ($action === 'save_supplier') {
            $supplierId = (int) ($_POST['supplier_id'] ?? 0);
            if ($supplierId <= 0) {
                throw new Exception('Ungültiger Lieferant.');
            }
            Article::saveSupplierVkMarkup($supplierId, $_POST['vk_markup_percent'] ?? null);
            $success = 'Lieferanten-Aufschlag gespeichert.';
            if ($recalculate) {
                $result = Article::recalculateSellingPricesFromMarkup(['supplier_id' => $supplierId]);
                $success .= ' ' . vkMarkupRecalcMessage($result) . '.';
            }
            $tab = 'suppliers';
        } elseif ($action === 'save_category') {
            $categoryId = (int) ($_POST['category_id'] ?? 0);
            if ($categoryId <= 0) {
                throw new Exception('Ungültige Artikelgruppe.');
            }
            Article::saveCategoryVkMarkup($categoryId, $_POST['vk_markup_percent'] ?? null);
            $success = 'Gruppen-Aufschlag gespeichert.';
            if ($recalculate) {
                $result = Article::recalculateSellingPricesFromMarkup(['category_id' => $categoryId]);
                $success .= ' ' . vkMarkupRecalcMessage($result) . '.';
            }
            $tab = 'categories';
        } elseif ($action === 'save_article') {
            $articleId = (int) ($_POST['article_id'] ?? 0);
            if ($articleId <= 0) {
                throw new Exception('Ungültiger Artikel.');
            }
            Article::saveArticleVkMarkup($articleId, $_POST['vk_markup_percent'] ?? null);
            $success = 'Artikel-Aufschlag gespeichert.';
            if ($recalculate) {
                $result = Article::recalculateSellingPricesFromMarkup(['article_id' => $articleId]);
                $success .= ' ' . vkMarkupRecalcMessage($result) . '.';
            }
            $tab = 'articles';
        } elseif ($action === 'recalculate_filtered') {
            $options = ['only_zero_vk' => !empty($_POST['only_zero_vk'])];
            if (!empty($_POST['recalc_supplier_id'])) {
                $options['supplier_id'] = (int) $_POST['recalc_supplier_id'];
            }
            if (!empty($_POST['recalc_category_id'])) {
                $options['category_id'] = (int) $_POST['recalc_category_id'];
            }
            $result = Article::recalculateSellingPricesFromMarkup($options);
            $success = 'VK-Neuberechnung: ' . vkMarkupRecalcMessage($result) . '.';
            $tab = 'global';
        } elseif ($action === 'reset_global') {
            Article::resetGlobalVkMarkup();
            $success = 'Globaler VK-Aufschlag auf 0 % zurückgesetzt.';
            if ($recalculate) {
                $result = Article::recalculateSellingPricesFromMarkup([]);
                $success .= ' ' . vkMarkupRecalcMessage($result) . '.';
            }
            $tab = 'global';
        } elseif ($action === 'reset_supplier') {
            $supplierId = (int) ($_POST['supplier_id'] ?? 0);
            if ($supplierId <= 0) {
                throw new Exception('Ungültiger Lieferant.');
            }
            Article::resetSupplierVkMarkup($supplierId);
            $success = 'Lieferanten-Aufschlag zurückgesetzt (vererbt wieder global).';
            if ($recalculate) {
                $result = Article::recalculateSellingPricesFromMarkup(['supplier_id' => $supplierId]);
                $success .= ' ' . vkMarkupRecalcMessage($result) . '.';
            }
            $tab = 'suppliers';
        } elseif ($action === 'reset_all_suppliers') {
            $count = Article::resetAllSupplierVkMarkups();
            $success = $count . ' Lieferanten-Aufschläge zurückgesetzt.';
            if ($recalculate) {
                $result = Article::recalculateSellingPricesFromMarkup([]);
                $success .= ' ' . vkMarkupRecalcMessage($result) . '.';
            }
            $tab = 'suppliers';
        } elseif ($action === 'reset_category') {
            $categoryId = (int) ($_POST['category_id'] ?? 0);
            if ($categoryId <= 0) {
                throw new Exception('Ungültige Artikelgruppe.');
            }
            Article::resetCategoryVkMarkup($categoryId);
            $success = 'Gruppen-Aufschlag zurückgesetzt (vererbt wieder).';
            if ($recalculate) {
                $result = Article::recalculateSellingPricesFromMarkup(['category_id' => $categoryId]);
                $success .= ' ' . vkMarkupRecalcMessage($result) . '.';
            }
            $tab = 'categories';
        } elseif ($action === 'reset_all_categories') {
            $count = Article::resetAllCategoryVkMarkups();
            $success = $count . ' Gruppen-Aufschläge zurückgesetzt.';
            if ($recalculate) {
                $result = Article::recalculateSellingPricesFromMarkup([]);
                $success .= ' ' . vkMarkupRecalcMessage($result) . '.';
            }
            $tab = 'categories';
        } elseif ($action === 'reset_article') {
            $articleId = (int) ($_POST['article_id'] ?? 0);
            if ($articleId <= 0) {
                throw new Exception('Ungültiger Artikel.');
            }
            Article::resetArticleVkMarkup($articleId);
            $success = 'Artikel-Aufschlag zurückgesetzt (vererbt wieder).';
            if ($recalculate) {
                $result = Article::recalculateSellingPricesFromMarkup(['article_id' => $articleId]);
                $success .= ' ' . vkMarkupRecalcMessage($result) . '.';
            }
            $tab = 'articles';
        } elseif ($action === 'reset_articles_filtered') {
            $filters = [];
            if (!empty($_POST['filter_supplier_id'])) {
                $filters['supplier_id'] = (int) $_POST['filter_supplier_id'];
            }
            if (!empty($_POST['filter_category_id'])) {
                $filters['category_id'] = (int) $_POST['filter_category_id'];
            }
            $count = Article::resetArticleVkMarkups($filters);
            $success = $count . ' Artikel-Aufschläge zurückgesetzt.';
            if ($recalculate) {
                $result = Article::recalculateSellingPricesFromMarkup($filters);
                $success .= ' ' . vkMarkupRecalcMessage($result) . '.';
            }
            $tab = 'articles';
        }
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}

$globalMarkup = Settings::getArticleVkGlobalMarkupPercent();

$suppliers = $hasMarkup
    ? db()->fetchAll(
        "SELECT s.id, s.supplier_number, s.company_name, s.vk_markup_percent,
                (SELECT COUNT(*) FROM articles a WHERE a.supplier_id = s.id AND a.is_active = 1) AS article_count
         FROM suppliers s
         WHERE s.is_active = 1
         ORDER BY s.company_name ASC"
    )
    : [];

$categories = $hasMarkup ? Article::getCategories() : [];

$totalVkArticles = $hasMarkup
    ? Article::countArticlesForVkMarkupManager($articleSearch, $filterSupplierId, $filterCategoryId)
    : 0;
$totalVkArticlePages = max(1, (int) ceil($totalVkArticles / $articleLimit));

$articles = $hasMarkup
    ? Article::getArticlesForVkMarkupManager($articleSearch, $filterSupplierId, $filterCategoryId, $articleLimit, $articleOffset)
    : [];

$vkArticlePaginationQuery = array_filter([
    'tab' => 'articles',
    'article_search' => $articleSearch !== '' ? $articleSearch : null,
    'filter_supplier_id' => $filterSupplierId ?: null,
    'filter_category_id' => $filterCategoryId ?: null,
], static fn ($value) => $value !== null && $value !== '');

$allSuppliers = db()->fetchAll('SELECT id, company_name FROM suppliers WHERE is_active = 1 ORDER BY company_name ASC');
$allCategories = Article::getCategories();
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>VK-Aufschläge - Artikelstamm</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <style>
        .vk-tabs { display: flex; flex-wrap: wrap; gap: 0.35rem; margin-bottom: 1.25rem; }
        .vk-tabs a {
            padding: 0.45rem 0.85rem;
            border-radius: 999px;
            border: 1px solid #dbe3ea;
            text-decoration: none;
            color: #334155;
            font-size: 0.92rem;
        }
        .vk-tabs a.active { background: #0f172a; border-color: #0f172a; color: #fff; }
        .vk-card { background: #fff; border: 1px solid #e5e7eb; border-radius: 10px; padding: 1rem 1.1rem; margin-bottom: 1rem; }
        .vk-card h3 { margin: 0 0 0.65rem; font-size: 1.02rem; }
        .vk-priority { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 0.75rem 1rem; margin-bottom: 1rem; font-size: 0.92rem; color: #475569; }
        .vk-inline-form { display: flex; flex-wrap: wrap; gap: 0.5rem; align-items: center; }
        .vk-inline-form input[type="number"] { width: 110px; }
        .vk-table td.num, .vk-table th.num { text-align: right; white-space: nowrap; }
        .vk-table .actions { white-space: nowrap; }
        .vk-muted { color: #64748b; font-size: 0.88rem; }
        .vk-effective { font-size: 0.82rem; color: #64748b; }
    </style>
</head>
<body>
<?php include __DIR__ . '/../../templates/header.php'; ?>
<?php include __DIR__ . '/../../templates/navigation.php'; ?>

<main class="main-content">
    <div class="page-header">
        <div>
            <h1>VK-Aufschläge</h1>
            <p class="hint">Verkaufspreise aus Einkaufspreis + prozentualem Aufschlag steuern</p>
        </div>
        <div class="page-actions">
            <a href="import.php" class="btn btn-secondary">Preislisten-Import</a>
            <a href="index.php" class="btn btn-secondary">← Artikelstamm</a>
        </div>
    </div>

    <?php if (!$hasMarkup): ?>
        <div class="alert alert-error">VK-Aufschlagsfelder fehlen in der Datenbank. Bitte <a href="../../update_database.php">Datenbank-Update</a> ausführen.</div>
    <?php else: ?>

    <?php if ($success): ?><div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>

    <div class="vk-priority">
        <strong>Priorität:</strong> Artikel-Aufschlag → Artikelgruppe → Lieferant → Global &nbsp;|&nbsp;
        <strong>Formel:</strong> VK = EK × (1 + Aufschlag% / 100)
    </div>

    <nav class="vk-tabs">
        <a href="?tab=global" class="<?php echo $tab === 'global' ? 'active' : ''; ?>">Global</a>
        <a href="?tab=suppliers" class="<?php echo $tab === 'suppliers' ? 'active' : ''; ?>">Lieferanten</a>
        <a href="?tab=categories" class="<?php echo $tab === 'categories' ? 'active' : ''; ?>">Artikelgruppen</a>
        <a href="?tab=articles" class="<?php echo $tab === 'articles' ? 'active' : ''; ?>">Artikel</a>
    </nav>

    <?php if ($tab === 'global'): ?>
        <div class="vk-card">
            <h3>Globaler Standard-Aufschlag</h3>
            <p class="vk-muted">Gilt für alle Artikel ohne eigenen, Gruppen- oder Lieferanten-Aufschlag.</p>
            <form method="POST" class="vk-inline-form">
                <input type="hidden" name="action" value="save_global">
                <label>Aufschlag (%)</label>
                <input type="number" step="0.01" name="global_markup_percent" value="<?php echo htmlspecialchars((string) $globalMarkup); ?>" required>
                <label><input type="checkbox" name="recalculate_vk" value="1"> VK für alle Artikel neu berechnen</label>
                <button type="submit" class="btn btn-primary">Speichern</button>
            </form>
            <form method="POST" class="vk-inline-form" style="margin-top:0.75rem;" onsubmit="return confirm('Globalen VK-Aufschlag auf 0 % zurücksetzen?');">
                <input type="hidden" name="action" value="reset_global">
                <label><input type="checkbox" name="recalculate_vk" value="1"> VK danach neu berechnen</label>
                <button type="submit" class="btn btn-danger">Aufschlag zurücksetzen (0 %)</button>
            </form>
        </div>

        <div class="vk-card">
            <h3>Massen-Neuberechnung</h3>
            <form method="POST">
                <input type="hidden" name="action" value="recalculate_filtered">
                <div class="form-row">
                    <div class="form-group">
                        <label>Lieferant (optional)</label>
                        <select name="recalc_supplier_id">
                            <option value="">Alle Lieferanten</option>
                            <?php foreach ($allSuppliers as $supplier): ?>
                                <option value="<?php echo (int) $supplier['id']; ?>"><?php echo htmlspecialchars($supplier['company_name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Artikelgruppe (optional)</label>
                        <select name="recalc_category_id">
                            <option value="">Alle Gruppen</option>
                            <?php foreach ($allCategories as $category): ?>
                                <option value="<?php echo (int) $category['id']; ?>"><?php echo htmlspecialchars($category['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <label><input type="checkbox" name="only_zero_vk" value="1"> Nur Artikel ohne VK (≤ 0)</label>
                <div style="margin-top:0.75rem;">
                    <button type="submit" class="btn btn-secondary">VK neu berechnen</button>
                </div>
            </form>
        </div>
    <?php endif; ?>

    <?php if ($tab === 'suppliers'): ?>
        <div class="vk-card">
            <div style="display:flex;justify-content:space-between;align-items:center;gap:1rem;flex-wrap:wrap;margin-bottom:0.75rem;">
                <h3 style="margin:0;">Aufschlag pro Lieferant</h3>
                <form method="POST" onsubmit="return confirm('Alle Lieferanten-Aufschläge zurücksetzen?');">
                    <input type="hidden" name="action" value="reset_all_suppliers">
                    <label style="margin-right:0.5rem;"><input type="checkbox" name="recalculate_vk" value="1"> VK neu berechnen</label>
                    <button type="submit" class="btn btn-danger btn-sm">Alle zurücksetzen</button>
                </form>
            </div>
            <table class="data-table vk-table">
                <thead>
                    <tr>
                        <th>Lieferant</th>
                        <th class="num">Artikel</th>
                        <th class="num">Aufschlag (%)</th>
                        <th>Aktion</th>
                    </tr>
                </thead>
                <tbody>
                <?php if ($suppliers === []): ?>
                    <tr><td colspan="4" class="vk-muted">Keine aktiven Lieferanten.</td></tr>
                <?php else: ?>
                    <?php foreach ($suppliers as $supplier): ?>
                        <tr>
                            <td>
                                <strong><?php echo htmlspecialchars($supplier['company_name']); ?></strong>
                                <?php if (!empty($supplier['supplier_number'])): ?>
                                    <div class="vk-muted"><?php echo htmlspecialchars($supplier['supplier_number']); ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="num"><?php echo (int) ($supplier['article_count'] ?? 0); ?></td>
                            <td class="num">
                                <form method="POST" class="vk-inline-form" id="sup-<?php echo (int) $supplier['id']; ?>">
                                    <input type="hidden" name="action" value="save_supplier">
                                    <input type="hidden" name="supplier_id" value="<?php echo (int) $supplier['id']; ?>">
                                    <input type="number" step="0.01" name="vk_markup_percent"
                                           value="<?php echo htmlspecialchars((string) ($supplier['vk_markup_percent'] ?? '')); ?>"
                                           placeholder="<?php echo htmlspecialchars(number_format($globalMarkup, 2, '.', '')); ?>">
                                </form>
                            </td>
                            <td class="actions">
                                <button type="submit" form="sup-<?php echo (int) $supplier['id']; ?>" class="btn btn-secondary btn-sm">Speichern</button>
                                <button type="submit" form="sup-<?php echo (int) $supplier['id']; ?>" name="recalculate_vk" value="1" class="btn btn-primary btn-sm">Speichern + VK</button>
                                <form method="POST" style="display:inline;" onsubmit="return confirm('Lieferanten-Aufschlag zurücksetzen?');">
                                    <input type="hidden" name="action" value="reset_supplier">
                                    <input type="hidden" name="supplier_id" value="<?php echo (int) $supplier['id']; ?>">
                                    <input type="hidden" name="recalculate_vk" value="1">
                                    <button type="submit" class="btn btn-danger btn-sm">Zurücksetzen</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
            <p class="hint" style="margin-top:0.75rem;">Leer lassen = globaler Aufschlag (<?php echo vkMarkupFmtPercent($globalMarkup); ?>) wird verwendet. <strong>Zurücksetzen</strong> entfernt den eigenen Lieferanten-Aufschlag.</p>
        </div>
    <?php endif; ?>

    <?php if ($tab === 'categories'): ?>
        <div class="vk-card">
            <div style="display:flex;justify-content:space-between;align-items:center;gap:1rem;flex-wrap:wrap;margin-bottom:0.75rem;">
                <h3 style="margin:0;">Aufschlag pro Artikelgruppe</h3>
                <form method="POST" onsubmit="return confirm('Alle Gruppen-Aufschläge zurücksetzen?');">
                    <input type="hidden" name="action" value="reset_all_categories">
                    <label style="margin-right:0.5rem;"><input type="checkbox" name="recalculate_vk" value="1"> VK neu berechnen</label>
                    <button type="submit" class="btn btn-danger btn-sm">Alle zurücksetzen</button>
                </form>
            </div>
            <table class="data-table vk-table">
                <thead>
                    <tr>
                        <th>Gruppe</th>
                        <th class="num">Aufschlag (%)</th>
                        <th>Aktion</th>
                    </tr>
                </thead>
                <tbody>
                <?php if ($categories === []): ?>
                    <tr><td colspan="3" class="vk-muted">Keine Artikelgruppen vorhanden.</td></tr>
                <?php else: ?>
                    <?php foreach ($categories as $category): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($category['name']); ?></td>
                            <td class="num">
                                <form method="POST" class="vk-inline-form" id="cat-<?php echo (int) $category['id']; ?>">
                                    <input type="hidden" name="action" value="save_category">
                                    <input type="hidden" name="category_id" value="<?php echo (int) $category['id']; ?>">
                                    <input type="number" step="0.01" name="vk_markup_percent"
                                           value="<?php echo htmlspecialchars((string) ($category['vk_markup_percent'] ?? '')); ?>"
                                           placeholder="vererbt">
                                </form>
                            </td>
                            <td class="actions">
                                <button type="submit" form="cat-<?php echo (int) $category['id']; ?>" class="btn btn-secondary btn-sm">Speichern</button>
                                <button type="submit" form="cat-<?php echo (int) $category['id']; ?>" name="recalculate_vk" value="1" class="btn btn-primary btn-sm">Speichern + VK</button>
                                <form method="POST" style="display:inline;" onsubmit="return confirm('Gruppen-Aufschlag zurücksetzen?');">
                                    <input type="hidden" name="action" value="reset_category">
                                    <input type="hidden" name="category_id" value="<?php echo (int) $category['id']; ?>">
                                    <input type="hidden" name="recalculate_vk" value="1">
                                    <button type="submit" class="btn btn-danger btn-sm">Zurücksetzen</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
            <p class="hint" style="margin-top:0.75rem;"><strong>Zurücksetzen</strong> entfernt den Gruppen-Aufschlag – es gilt wieder Lieferant oder global.</p>
        </div>
    <?php endif; ?>

    <?php if ($tab === 'articles'): ?>
        <div class="vk-card">
            <div style="display:flex;justify-content:space-between;align-items:center;gap:1rem;flex-wrap:wrap;margin-bottom:0.75rem;">
                <h3 style="margin:0;">Aufschlag pro Artikel</h3>
                <form method="POST" onsubmit="return confirm('Artikel-Aufschläge für den gewählten Filter zurücksetzen?');">
                    <input type="hidden" name="action" value="reset_articles_filtered">
                    <?php if ($filterSupplierId): ?><input type="hidden" name="filter_supplier_id" value="<?php echo (int) $filterSupplierId; ?>"><?php endif; ?>
                    <?php if ($filterCategoryId): ?><input type="hidden" name="filter_category_id" value="<?php echo (int) $filterCategoryId; ?>"><?php endif; ?>
                    <label style="margin-right:0.5rem;"><input type="checkbox" name="recalculate_vk" value="1" checked> VK neu berechnen</label>
                    <button type="submit" class="btn btn-danger btn-sm">Gefilterte Artikel zurücksetzen</button>
                </form>
            </div>
            <form method="GET" class="form-row" style="margin-bottom:1rem;">
                <input type="hidden" name="tab" value="articles">
                <div class="form-group" style="flex:1;min-width:200px;">
                    <label>Suche</label>
                    <input type="text" name="article_search" value="<?php echo htmlspecialchars($articleSearch); ?>" placeholder="Artikelnummer, Name, Hersteller-Nr.">
                </div>
                <div class="form-group">
                    <label>Lieferant</label>
                    <select name="filter_supplier_id">
                        <option value="">Alle</option>
                        <?php foreach ($allSuppliers as $supplier): ?>
                            <option value="<?php echo (int) $supplier['id']; ?>" <?php echo $filterSupplierId === (int) $supplier['id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($supplier['company_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Gruppe</label>
                    <select name="filter_category_id">
                        <option value="">Alle</option>
                        <?php foreach ($allCategories as $category): ?>
                            <option value="<?php echo (int) $category['id']; ?>" <?php echo $filterCategoryId === (int) $category['id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($category['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group" style="display:flex;align-items:end;">
                    <button type="submit" class="btn btn-secondary">Filtern</button>
                </div>
            </form>

            <table class="data-table vk-table">
                <thead>
                    <tr>
                        <th>Artikel</th>
                        <th>Lieferant / Gruppe</th>
                        <th class="num">EK</th>
                        <th class="num">VK</th>
                        <th class="num">Eff. %</th>
                        <th class="num">Artikel %</th>
                        <th>Aktion</th>
                    </tr>
                </thead>
                <tbody>
                <?php if ($articles === []): ?>
                    <tr><td colspan="7" class="vk-muted">Keine Artikel gefunden. Suche oder Filter anpassen.</td></tr>
                <?php else: ?>
                    <?php foreach ($articles as $article): ?>
                        <?php
                        $articleMarkup = ($article['vk_markup_percent'] !== null && $article['vk_markup_percent'] !== '')
                            ? (float) $article['vk_markup_percent'] : null;
                        $effectiveMarkup = Article::resolveVkMarkupPercent(
                            (int) $article['id'],
                            !empty($article['category_id']) ? (int) $article['category_id'] : null,
                            !empty($article['supplier_id']) ? (int) $article['supplier_id'] : null,
                            $articleMarkup
                        );
                        $calcVk = Article::calculateSellingPriceFromPurchase((float) ($article['purchase_price'] ?? 0), $effectiveMarkup);
                        ?>
                        <tr>
                            <td>
                                <strong><?php echo htmlspecialchars($article['name']); ?></strong>
                                <div class="vk-muted"><?php echo htmlspecialchars($article['article_number'] ?? ''); ?></div>
                            </td>
                            <td>
                                <div><?php echo htmlspecialchars($article['supplier_name'] ?? '—'); ?></div>
                                <div class="vk-muted"><?php echo htmlspecialchars($article['category_name'] ?? '—'); ?></div>
                            </td>
                            <td class="num"><?php echo vkMarkupFmtEuro($article['purchase_price'] ?? 0); ?></td>
                            <td class="num">
                                <?php echo vkMarkupFmtEuro($article['selling_price'] ?? 0); ?>
                                <?php if ((float) ($article['purchase_price'] ?? 0) > 0): ?>
                                    <div class="vk-effective">→ <?php echo vkMarkupFmtEuro($calcVk); ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="num"><?php echo number_format($effectiveMarkup, 2, ',', '.'); ?> %</td>
                            <td class="num">
                                <form method="POST" class="vk-inline-form" id="art-<?php echo (int) $article['id']; ?>">
                                    <input type="hidden" name="action" value="save_article">
                                    <input type="hidden" name="article_id" value="<?php echo (int) $article['id']; ?>">
                                    <input type="number" step="0.01" name="vk_markup_percent"
                                           value="<?php echo htmlspecialchars((string) ($article['vk_markup_percent'] ?? '')); ?>"
                                           placeholder="vererbt">
                                </form>
                            </td>
                            <td class="actions">
                                <a href="form.php?id=<?php echo (int) $article['id']; ?>" class="btn btn-secondary btn-sm">Bearbeiten</a>
                                <button type="submit" form="art-<?php echo (int) $article['id']; ?>" class="btn btn-secondary btn-sm">Speichern</button>
                                <button type="submit" form="art-<?php echo (int) $article['id']; ?>" name="recalculate_vk" value="1" class="btn btn-primary btn-sm">+ VK</button>
                                <form method="POST" style="display:inline;" onsubmit="return confirm('Artikel-Aufschlag zurücksetzen?');">
                                    <input type="hidden" name="action" value="reset_article">
                                    <input type="hidden" name="article_id" value="<?php echo (int) $article['id']; ?>">
                                    <input type="hidden" name="recalculate_vk" value="1">
                                    <button type="submit" class="btn btn-danger btn-sm">Zurücksetzen</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
            <?php if ($totalVkArticles > 0): ?>
                <?php
                $rangeFrom = $articleOffset + 1;
                $rangeTo = min($articleOffset + count($articles), $totalVkArticles);
                ?>
                <p class="hint" style="margin-top:0.75rem;">
                    Zeige <?php echo (int) $rangeFrom; ?>–<?php echo (int) $rangeTo; ?> von <?php echo (int) $totalVkArticles; ?> Artikeln
                    (<?php echo (int) $articleLimit; ?> pro Seite).
                </p>
            <?php endif; ?>
            <?php if ($totalVkArticlePages > 1): ?>
                <div class="pagination" style="margin-top:0.75rem;display:flex;align-items:center;gap:0.75rem;flex-wrap:wrap;">
                    <?php if ($articlePage > 1): ?>
                        <a href="?<?php echo htmlspecialchars(http_build_query(array_merge($vkArticlePaginationQuery, ['page' => $articlePage - 1]))); ?>" class="btn btn-sm btn-secondary">← Zurück</a>
                    <?php endif; ?>
                    <span class="page-info">Seite <?php echo (int) $articlePage; ?> von <?php echo (int) $totalVkArticlePages; ?></span>
                    <?php if ($articlePage < $totalVkArticlePages): ?>
                        <a href="?<?php echo htmlspecialchars(http_build_query(array_merge($vkArticlePaginationQuery, ['page' => $articlePage + 1]))); ?>" class="btn btn-sm btn-secondary">Weiter →</a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <?php endif; ?>
</main>

<?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
