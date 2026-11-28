<?php
/**
 * Artikelstamm Übersicht
 * CRM & ERP System - Lagerverwaltung
 */

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../../includes/list_sort.php';
require_once __DIR__ . '/article.class.php';
require_once __DIR__ . '/../purchase_orders/purchase_order.class.php';
require_once __DIR__ . '/../labels/label_template.class.php';

try {
    initDatabase();
} catch (Exception $e) {
    die('<h2>Datenbank-Fehler</h2><p>' . htmlspecialchars($e->getMessage()) . '</p><p><a href="../../update_database.php">Datenbank aktualisieren</a></p>');
}
Auth::requireLogin();

$reorderSync = PurchaseOrder::syncReorderSuggestionsFromLowStock($_SESSION['user_id'] ?? null);

$filters = [
    'search' => trim((string)($_GET['search'] ?? '')),
    'category_id' => (int)($_GET['category_id'] ?? 0) ?: null,
    'supplier_id' => (int)($_GET['supplier_id'] ?? 0) ?: null,
    'hauptwarengruppe' => trim((string)($_GET['hauptwarengruppe'] ?? '')),
    'is_active' => isset($_GET['is_active']) && $_GET['is_active'] !== '' ? $_GET['is_active'] : null,
    'low_stock' => !empty($_GET['low_stock']) ? true : null,
    'is_webshop' => isset($_GET['is_webshop']) && $_GET['is_webshop'] !== '' ? $_GET['is_webshop'] : null,
];

$sort = list_sort_from_request([
    'number' => 'a.article_number',
    'name' => 'a.name',
    'category' => "COALESCE(ac.name, a.datanorm_group_1, '')",
    'stock' => 'a.stock_quantity',
    'purchase' => 'a.purchase_price',
    'sale' => 'a.selling_price',
    'location' => 'a.storage_location',
    'status' => 'a.is_active',
], 'number', 'asc');
$filters['order_sql'] = $sort['sql'];

$webshopSupported = Article::supportsWebshop();
$webshopLivePublished = 0;
if ($webshopSupported) {
    try {
        $webshopLivePublished = Article::publishCurrentWebshopFlagsToLive();
    } catch (Throwable $e) {
        error_log('Webshop Live-Publish: ' . $e->getMessage());
    }
}

$page = intval($_GET['page'] ?? 1);
$limit = 25;
$offset = ($page - 1) * $limit;

$articles = Article::getAll($filters, $limit, $offset);
$stockOverview = Article::getStockOverview();
$categories = Article::getCategories();
$suppliers = db()->fetchAll('SELECT id, company_name FROM suppliers ORDER BY company_name ASC');

$totalArticles = Article::countAll($filters);
$totalStammArticles = Article::countAll([]);
$totalPages = max(1, (int)ceil($totalArticles / $limit));

$paginationQuery = array_filter([
    'search' => $filters['search'] !== '' ? $filters['search'] : null,
    'category_id' => $filters['category_id'] ?: null,
    'supplier_id' => $filters['supplier_id'] ?: null,
    'hauptwarengruppe' => $filters['hauptwarengruppe'] !== '' ? $filters['hauptwarengruppe'] : null,
    'is_active' => $filters['is_active'],
    'is_webshop' => $filters['is_webshop'],
    'low_stock' => !empty($filters['low_stock']) ? '1' : null,
    'sort' => $sort['key'],
    'dir' => strtolower($sort['dir']),
], static fn($value) => $value !== null && $value !== '');
$sortParams = $paginationQuery;
$returnQuery = http_build_query(array_merge($paginationQuery, $page > 1 ? ['page' => $page] : []));

$success = $_GET['success'] ?? '';
$error = $_GET['error'] ?? '';
$reorderHint = '';
if (!empty($reorderSync['lines_added'])) {
    $reorderHint = (int) $reorderSync['lines_added'] . ' Position(en) in Bestellvorschlägen (Entwürfe pro Lieferant) ergänzt.';
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Artikelstamm - CRM & ERP System</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <link rel="stylesheet" href="../../assets/css/article-form.css">
    <style>
        .stock-low { color: #dc3545; font-weight: bold; }
        .stock-ok { color: #28a745; }
        .stock-warning { color: #ffc107; }
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
            margin-bottom: 20px;
        }
        .stat-card {
            background: #f8f9fa;
            padding: 15px;
            border-radius: 8px;
            text-align: center;
        }
        .stat-value {
            font-size: 2em;
            font-weight: bold;
            color: #333;
        }
        .stat-label {
            color: #666;
            font-size: 0.9em;
        }
        .article-topbar {
            border: 1px solid #e5e7eb;
            border-radius: 10px;
            padding: 10px 12px;
            background: #fff;
            margin-bottom: 14px;
        }
        .article-topbar h2 {
            margin: 0;
            font-size: 1.05rem;
        }
        .article-topbar .hint {
            margin: 4px 0 0;
            font-size: 0.9rem;
        }
        .article-subtabs {
            display: flex;
            gap: 8px;
            margin-top: 10px;
            flex-wrap: wrap;
        }
        .article-subtabs .tab {
            display: inline-block;
            padding: 6px 10px;
            border: 1px solid #dbe0e6;
            border-radius: 999px;
            background: #fff;
            text-decoration: none;
            color: #374151;
            font-size: 0.86rem;
        }
        .article-subtabs .tab.active {
            background: #1d4ed8;
            border-color: #1d4ed8;
            color: #fff;
        }
        .quick-booking {
            display: inline-flex;
            gap: 4px;
        }
        .quick-book-btn {
            border: 1px solid #d1d5db;
            background: #fff;
            border-radius: 999px;
            padding: 2px 7px;
            font-size: 0.75rem;
            cursor: pointer;
        }
        .quick-book-btn:hover { background: #eef2ff; border-color: #a5b4fc; }
        .badge-webshop { background: #0ea5e9; color: #fff; margin-left: 4px; }
        .webshop-bulk-all { border: 1px solid #cbd5e1; background: #fff; }
    </style>
</head>
<body>
    <?php include __DIR__ . '/../../templates/header.php'; ?>
    <?php include __DIR__ . '/../../templates/navigation.php'; ?>
    
    <main class="main-content">
        <div class="page-header">
            <h1>Artikelstamm</h1>
            <div class="page-actions">
                <a href="vk_markup.php" class="btn btn-secondary">📈 VK-Aufschläge</a>
                <a href="import.php" class="btn btn-secondary">📥 Preislisten-Import</a>
                <?php
                require_once __DIR__ . '/../../includes/upgrade_module_hooks.php';
                if (upgrade_module_is_pro('mehrlager')) {
                    echo '<a class="btn btn-secondary" href="../mehrlager/index.php">Mehrlager</a> ';
                } else {
                    echo upgrade_module_pro_link('mehrlager', 'Mehrlager', ['from' => 'articles', 'class' => 'btn btn-secondary']) . ' ';
                }
                echo upgrade_module_pro_link('stuecklisten', 'Stücklisten', ['from' => 'articles', 'class' => 'btn btn-secondary']);
                echo ' ';
                echo upgrade_module_pro_link('kundenpreise', 'Kundenpreise Pro', ['from' => 'articles', 'class' => 'btn btn-secondary']);
                ?>
                <a href="../purchase_orders/form.php" class="btn btn-success">⚡ Schnelle Zubuchung</a>
                <a href="form.php" class="btn btn-primary">+ Neuer Artikel</a>
                <button type="button" class="btn btn-secondary" data-label-print-open data-label-checkbox=".article-row-check, .webshop-row-check">🏷 Etiketten drucken</button>
                <a href="?low_stock=1" class="btn btn-warning">⚠ Niedriger Bestand</a>
            </div>
        </div>

        <div class="article-topbar">
            <h2>Professionelle Lagerverwaltung</h2>
            <p class="hint">Bestandsführung, Lieferanten-Mapping und automatischer Bestellvorschlag.</p>
            <div class="article-subtabs">
                <a class="tab active" href="index.php">Artikel & Lagerbestand</a>
                <a class="tab" href="../purchase_orders/index.php?suggestion=1">Bestellvorschläge</a>
                <a class="tab" href="../suppliers/index.php">Lieferanten</a>
                <a class="tab" href="categories.php">Kategorien</a>
                <a class="tab" href="import.php">Preislisten-Import</a>
            </div>
        </div>
        
        <?php if ($success): ?>
            <div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div>
        <?php endif; ?>
        <?php if ($webshopSupported && $webshopLivePublished > 0): ?>
            <div class="alert alert-success"><?php echo (int) $webshopLivePublished; ?> Webshop-Artikel wurden in den öffentlichen Shop (Live) übernommen.</div>
        <?php endif; ?>
        <?php if ($webshopSupported && function_exists('getDatabaseMode') && getDatabaseMode() === 'demo'): ?>
            <div class="alert alert-info">Der öffentliche Webshop liest die Live-Datenbank. Markierungen werden automatisch dorthin übernommen (gleiche Artikelnummer).</div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>
        <?php if (!empty($reorderHint)): ?>
            <div class="alert alert-success"><?php echo htmlspecialchars($reorderHint); ?> <a href="../purchase_orders/index.php?suggestion=1">Zu den Bestellvorschlägen →</a></div>
        <?php endif; ?>
        <?php if (!empty($reorderSync['message'])): ?>
            <div class="alert alert-error"><?php echo htmlspecialchars($reorderSync['message']); ?></div>
        <?php endif; ?>
        
        <!-- Statistiken -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-value"><?php echo intval($stockOverview['total_articles'] ?? 0); ?></div>
                <div class="stat-label">Aktive Artikel</div>
            </div>
            <div class="stat-card">
                <div class="stat-value <?php echo ($stockOverview['low_stock_count'] ?? 0) > 0 ? 'stock-low' : ''; ?>">
                    <?php echo intval($stockOverview['low_stock_count'] ?? 0); ?>
                </div>
                <div class="stat-label">Niedriger Bestand</div>
            </div>
            <div class="stat-card">
                <div class="stat-value"><?php echo number_format(floatval($stockOverview['stock_value'] ?? 0), 2, ',', '.'); ?> €</div>
                <div class="stat-label">Lagerwert</div>
            </div>
        </div>
        
        <!-- Filter -->
        <div class="filter-section">
            <form method="GET" class="filter-form">
                <?php echo list_sort_hidden_inputs($sort); ?>
                <?php if (!empty($filters['low_stock'])): ?>
                    <input type="hidden" name="low_stock" value="1">
                <?php endif; ?>
                <div class="form-row">
                    <div class="form-group">
                        <input type="text" name="search" value="<?php echo htmlspecialchars($filters['search']); ?>" placeholder="Suche (Nr., Name, Barcode …)">
                    </div>
                    <div class="form-group">
                        <select name="category_id">
                            <option value="">Alle Artikelgruppen</option>
                            <?php foreach ($categories as $category): ?>
                                <option value="<?php echo (int)$category['id']; ?>" <?php echo (int)($filters['category_id'] ?? 0) === (int)$category['id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($category['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <select name="supplier_id">
                            <option value="">Alle Lieferanten</option>
                            <?php foreach ($suppliers as $supplier): ?>
                                <option value="<?php echo (int)$supplier['id']; ?>" <?php echo (int)($filters['supplier_id'] ?? 0) === (int)$supplier['id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($supplier['company_name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <input type="text" name="hauptwarengruppe" value="<?php echo htmlspecialchars($filters['hauptwarengruppe']); ?>" placeholder="DATANORM / HWG" style="min-width:160px;">
                    </div>
                    <div class="form-group">
                        <select name="is_active">
                            <option value="">Alle Status</option>
                            <option value="1" <?php echo $filters['is_active'] === '1' ? 'selected' : ''; ?>>Aktiv</option>
                            <option value="0" <?php echo $filters['is_active'] === '0' ? 'selected' : ''; ?>>Inaktiv</option>
                        </select>
                    </div>
                    <?php if ($webshopSupported): ?>
                    <div class="form-group">
                        <select name="is_webshop">
                            <option value="">Webshop: alle</option>
                            <option value="1" <?php echo $filters['is_webshop'] === '1' ? 'selected' : ''; ?>>Im Webshop</option>
                            <option value="0" <?php echo $filters['is_webshop'] === '0' ? 'selected' : ''; ?>>Nicht im Webshop</option>
                        </select>
                    </div>
                    <?php endif; ?>
                    <button type="submit" class="btn btn-secondary">Filtern</button>
                    <a href="index.php" class="btn btn-link">Zurücksetzen</a>
                </div>
            </form>
        </div>
        
        <!-- Artikelliste -->
        <?php if ($webshopSupported): ?>
        <form method="POST" action="webshop_bulk.php" id="webshop-bulk-form">
            <input type="hidden" name="return_query" value="<?php echo htmlspecialchars($returnQuery); ?>">
            <input type="hidden" name="filter_search" value="<?php echo htmlspecialchars($filters['search']); ?>">
            <input type="hidden" name="filter_category_id" value="<?php echo (int)($filters['category_id'] ?? 0); ?>">
            <input type="hidden" name="filter_supplier_id" value="<?php echo (int)($filters['supplier_id'] ?? 0); ?>">
            <input type="hidden" name="filter_hauptwarengruppe" value="<?php echo htmlspecialchars($filters['hauptwarengruppe']); ?>">
            <input type="hidden" name="filter_is_active" value="<?php echo htmlspecialchars((string)($filters['is_active'] ?? '')); ?>">
            <input type="hidden" name="filter_is_webshop" value="<?php echo htmlspecialchars((string)($filters['is_webshop'] ?? '')); ?>">
            <?php if (!empty($filters['low_stock'])): ?>
                <input type="hidden" name="filter_low_stock" value="1">
            <?php endif; ?>
            <input type="hidden" name="select_scope" id="webshop-select-scope" value="">
            <div class="table-bulk-toolbar" style="margin-bottom:10px;">
                <div class="table-bulk-left">
                    <strong>Webshop:</strong>
                    <span class="bulk-selected-count">0</span> markiert
                    <span class="hint">(<?php echo (int)$totalStammArticles; ?> Artikel im Stamm<?php if ($totalArticles !== $totalStammArticles): ?>, <?php echo (int)$totalArticles; ?> im Filter<?php endif; ?>)</span>
                </div>
                <div class="table-bulk-actions">
                    <button type="button" class="btn btn-sm btn-secondary bulk-mark-all-stamm">Alle</button>
                    <button type="button" class="btn btn-sm btn-secondary bulk-unmark-all">Keine</button>
                    <button type="submit" name="action" value="enable_selected" class="btn btn-sm btn-primary">Ausgewählte → Webshop</button>
                    <button type="submit" name="action" value="disable_selected" class="btn btn-sm btn-secondary">Ausgewählte entfernen</button>
                    <button type="submit" name="action" value="enable_filtered" class="btn btn-sm btn-success webshop-bulk-filtered" data-count="<?php echo (int)$totalArticles; ?>" data-mode="enable">Alle gefilterten → Webshop</button>
                    <button type="submit" name="action" value="disable_filtered" class="btn btn-sm btn-warning webshop-bulk-filtered" data-count="<?php echo (int)$totalArticles; ?>" data-mode="disable">Alle gefilterten entfernen</button>
                    <button type="submit" name="action" value="enable_all" class="btn btn-sm btn-secondary webshop-bulk-all" data-mode="enable">Alle Artikel → Webshop</button>
                    <button type="submit" name="action" value="disable_all" class="btn btn-sm btn-secondary webshop-bulk-all" data-mode="disable">Alle vom Webshop entfernen</button>
                    <button type="button" class="btn btn-sm btn-secondary" data-label-print-open data-label-checkbox=".webshop-row-check">🏷 Etiketten (Auswahl)</button>
                </div>
            </div>
        <?php endif; ?>
        <div class="data-table-container">
            <table class="data-table" data-server-sort="1"<?php echo $webshopSupported ? ' data-no-enhance="1"' : ''; ?>>
                <thead>
                    <tr>
                        <?php if ($webshopSupported): ?>
                            <th style="width:36px;"><input type="checkbox" id="webshop-select-all" title="Alle Artikel im Stamm markieren"></th>
                        <?php else: ?>
                            <th style="width:36px;"><input type="checkbox" id="article-select-all" title="Alle markieren"></th>
                        <?php endif; ?>
                        <th style="width:52px;"></th>
                        <?php echo list_sort_th('Art.-Nr.', 'number', $sort, $sortParams); ?>
                        <?php echo list_sort_th('Name', 'name', $sort, $sortParams); ?>
                        <?php echo list_sort_th('Kategorie / HWG', 'category', $sort, $sortParams); ?>
                        <?php echo list_sort_th('Bestand', 'stock', $sort, $sortParams); ?>
                        <?php echo list_sort_th('Einkauf', 'purchase', $sort, $sortParams); ?>
                        <?php echo list_sort_th('Verkauf', 'sale', $sort, $sortParams); ?>
                        <?php echo list_sort_th('Lagerort', 'location', $sort, $sortParams); ?>
                        <th>Schnell-Buchung</th>
                        <?php echo list_sort_th('Status', 'status', $sort, $sortParams); ?>
                        <th>Aktionen</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($articles as $article): ?>
                        <?php 
                        $stockQty = floatval($article['stock_quantity'] ?? 0);
                        $reorderPoint = floatval($article['reorder_point'] ?? 0);
                        $stockClass = 'stock-ok';
                        if ($reorderPoint > 0 && $stockQty <= $reorderPoint) {
                            $stockClass = 'stock-low';
                        } elseif ($reorderPoint > 0 && $stockQty <= $reorderPoint * 1.5) {
                            $stockClass = 'stock-warning';
                        }
                        ?>
                        <tr data-article-id="<?php echo (int)$article['id']; ?>" data-article-unit="<?php echo htmlspecialchars($article['unit'] ?? 'Stk'); ?>">
                            <?php if ($webshopSupported): ?>
                            <td>
                                <input type="checkbox" class="webshop-row-check article-row-check" name="article_ids[]" value="<?php echo (int)$article['id']; ?>">
                            </td>
                            <?php else: ?>
                            <td>
                                <input type="checkbox" class="article-row-check" value="<?php echo (int)$article['id']; ?>">
                            </td>
                            <?php endif; ?>
                            <td>
                                <?php
                                $thumbWeb = Article::getPhotoWebPath($article['photo_path'] ?? '');
                                $thumbOk = $thumbWeb && Article::getPhotoAbsolutePath($article['photo_path'] ?? '');
                                if ($thumbOk): ?>
                                    <img src="<?php echo htmlspecialchars($thumbWeb); ?>" alt="" class="article-list-thumb">
                                <?php else: ?>
                                    <span class="article-list-thumb-empty" title="Kein Bild">📷</span>
                                <?php endif; ?>
                            </td>
                            <td><strong><?php echo htmlspecialchars($article['article_number'] ?? '-'); ?></strong></td>
                            <td><?php echo htmlspecialchars($article['name'] ?? '-'); ?></td>
                            <td><?php
                                $disp = trim((string)($article['article_category_display'] ?? ''));
                                $code = trim((string)($article['datanorm_group_1'] ?? ''));
                                if ($disp !== '') {
                                    echo htmlspecialchars($disp);
                                    if ($code !== '' && strcasecmp($code, $disp) !== 0) {
                                        echo ' <span class="hint" title="DATANORM-Code">(' . htmlspecialchars($code) . ')</span>';
                                    }
                                } elseif ($code !== '') {
                                    echo htmlspecialchars($code);
                                } else {
                                    echo '—';
                                }
                            ?></td>
                            <td class="<?php echo $stockClass; ?> stock-cell">
                                <?php echo number_format($stockQty, 2, ',', '.'); ?> <?php echo htmlspecialchars($article['unit'] ?? 'Stk'); ?>
                                <?php if ($reorderPoint > 0): ?>
                                    <small>(Min: <?php echo number_format($reorderPoint, 2, ',', '.'); ?>)</small>
                                <?php endif; ?>
                            </td>
                            <td><?php echo number_format(floatval($article['purchase_price'] ?? 0), 2, ',', '.'); ?> €</td>
                            <td><?php echo number_format(floatval($article['selling_price'] ?? 0), 2, ',', '.'); ?> €</td>
                            <td><?php echo htmlspecialchars($article['storage_location'] ?? '-'); ?></td>
                            <td>
                                <div class="quick-booking">
                                    <button type="button" class="quick-book-btn" data-delta="-1">-1</button>
                                    <button type="button" class="quick-book-btn" data-delta="1">+1</button>
                                    <button type="button" class="quick-book-btn" data-delta="10">+10</button>
                                </div>
                            </td>
                            <td>
                                <?php if ($article['is_active'] ?? true): ?>
                                    <span class="badge badge-success">Aktiv</span>
                                <?php else: ?>
                                    <span class="badge badge-secondary">Inaktiv</span>
                                <?php endif; ?>
                                <?php if ($webshopSupported && !empty($article['is_webshop'])): ?>
                                    <span class="badge badge-webshop" title="Im Webshop sichtbar">Webshop</span>
                                <?php endif; ?>
                            </td>
                            <td class="actions">
                                <a href="view.php?id=<?php echo $article['id']; ?>" class="<?php echo ui_action_btn_class('view'); ?>" ><?php echo ui_action_btn('view'); ?></a>
                                <a href="form.php?id=<?php echo $article['id']; ?>" class="<?php echo ui_action_btn_class('edit'); ?>" ><?php echo ui_action_btn('edit'); ?></a>
                                <a href="delete.php?id=<?php echo (int) $article['id']; ?>" class="<?php echo ui_action_btn_class('delete'); ?>" title="Löschen" onclick="return confirm('Artikel wirklich löschen?');"><?php echo ui_action_btn('delete'); ?></a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php if ($webshopSupported): ?>
        </form>
        <?php endif; ?>
        
        <!-- Pagination -->
        <?php if ($totalPages > 1): ?>
            <div class="pagination">
                <?php if ($page > 1): ?>
                    <a href="?page=<?php echo $page - 1; ?>&<?php echo http_build_query($paginationQuery); ?>" class="btn btn-sm btn-secondary">← Zurück</a>
                <?php endif; ?>

                <span class="page-info">Seite <?php echo $page; ?> von <?php echo $totalPages; ?> (<?php echo $totalArticles; ?> Artikel)</span>

                <?php if ($page < $totalPages): ?>
                    <a href="?page=<?php echo $page + 1; ?>&<?php echo http_build_query($paginationQuery); ?>" class="btn btn-sm btn-secondary">Weiter →</a>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </main>
    <script>
    document.addEventListener('DOMContentLoaded', function () {
        const bulkForm = document.getElementById('webshop-bulk-form');
        if (bulkForm) {
            const totalStamm = <?php echo (int)$totalStammArticles; ?>;
            const checks = () => Array.from(document.querySelectorAll('.webshop-row-check'));
            const countEl = bulkForm.querySelector('.bulk-selected-count');
            const allToggle = document.getElementById('webshop-select-all');
            const scopeInput = document.getElementById('webshop-select-scope');

            function setAllStammSelection(active) {
                if (scopeInput) {
                    scopeInput.value = active ? 'all_stamm' : '';
                }
                checks().forEach(function (c) { c.checked = active; });
                if (allToggle) {
                    allToggle.checked = active;
                    allToggle.indeterminate = false;
                }
                refreshCount();
            }

            function refreshCount() {
                if (!countEl) return;
                if (scopeInput && scopeInput.value === 'all_stamm') {
                    countEl.textContent = String(totalStamm);
                    return;
                }
                countEl.textContent = String(checks().filter(function (c) { return c.checked; }).length);
            }

            checks().forEach(function (c) {
                c.addEventListener('change', function () {
                    if (scopeInput) scopeInput.value = '';
                    if (allToggle) {
                        allToggle.checked = false;
                        allToggle.indeterminate = checks().some(function (x) { return x.checked; });
                    }
                    refreshCount();
                });
            });

            bulkForm.querySelector('.bulk-mark-all-stamm')?.addEventListener('click', function () {
                setAllStammSelection(true);
            });
            bulkForm.querySelector('.bulk-unmark-all')?.addEventListener('click', function () {
                setAllStammSelection(false);
            });
            allToggle?.addEventListener('change', function () {
                setAllStammSelection(allToggle.checked);
            });

            bulkForm.querySelectorAll('.webshop-bulk-filtered').forEach(function (btn) {
                btn.addEventListener('click', function (ev) {
                    const n = parseInt(btn.getAttribute('data-count') || '0', 10);
                    const mode = btn.getAttribute('data-mode') === 'disable' ? 'vom Webshop entfernen' : 'für den Webshop markieren';
                    if (!window.confirm(n + ' Artikel (alle gefilterten) wirklich ' + mode + '?')) {
                        ev.preventDefault();
                    }
                });
            });
            bulkForm.querySelectorAll('.webshop-bulk-all').forEach(function (btn) {
                btn.addEventListener('click', function (ev) {
                    const mode = btn.getAttribute('data-mode') === 'disable' ? 'vom Webshop entfernen' : 'für den Webshop markieren';
                    if (!window.confirm('Wirklich ALLE Artikel im Artikelstamm ' + mode + '?')) {
                        ev.preventDefault();
                    }
                });
            });
            bulkForm.querySelectorAll('button[name="action"][value="enable_selected"], button[name="action"][value="disable_selected"]').forEach(function (btn) {
                btn.addEventListener('click', function (ev) {
                    const allStamm = scopeInput && scopeInput.value === 'all_stamm';
                    if (!allStamm && !checks().some(function (c) { return c.checked; })) {
                        ev.preventDefault();
                        alert('Bitte mindestens einen Artikel auswählen oder „Alle“ klicken.');
                    }
                });
            });
        }

        document.querySelectorAll('.quick-book-btn').forEach(function (btn) {
            btn.addEventListener('click', function () {
                const row = btn.closest('tr[data-article-id]');
                if (!row) return;
                const articleId = row.getAttribute('data-article-id');
                const delta = btn.getAttribute('data-delta');
                const fd = new FormData();
                fd.append('article_id', articleId);
                fd.append('delta', delta);
                fetch('quick_booking.php', { method: 'POST', body: fd, credentials: 'same-origin' })
                    .then(r => r.json())
                    .then(data => {
                        if (!data.success) throw new Error(data.message || 'Buchung fehlgeschlagen');
                        window.location.reload();
                    })
                    .catch(err => alert(err.message));
            });
        });
    });

    const articleSelectAll = document.getElementById('article-select-all');
    if (articleSelectAll) {
        articleSelectAll.addEventListener('change', function () {
            document.querySelectorAll('.article-row-check').forEach(function (c) {
                c.checked = articleSelectAll.checked;
            });
        });
    }
    </script>
    <link rel="stylesheet" href="../labels/assets/label_print.css">
    <?php
    require_once __DIR__ . '/../../templates/paths.php';
    $r = crm_path_to_root();
    include __DIR__ . '/../labels/includes/label_print_dialog.php';
    ?>
    <script src="../labels/assets/label_print.js?v=4"></script>
    <?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
