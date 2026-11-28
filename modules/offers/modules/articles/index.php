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
require_once __DIR__ . '/article.class.php';
require_once __DIR__ . '/../purchase_orders/purchase_order.class.php';

try {
    initDatabase();
} catch (Exception $e) {
    die('<h2>Datenbank-Fehler</h2><p>' . htmlspecialchars($e->getMessage()) . '</p><p><a href="../../update_database.php">Datenbank aktualisieren</a></p>');
}
Auth::requireLogin();

$reorderSync = PurchaseOrder::syncReorderSuggestionsFromLowStock($_SESSION['user_id'] ?? null);

$filters = [
    'search' => $_GET['search'] ?? '',
    'hauptwarengruppe' => $_GET['hauptwarengruppe'] ?? '',
    'is_active' => isset($_GET['is_active']) ? $_GET['is_active'] : null,
    'low_stock' => isset($_GET['low_stock']) ? true : null
];

$page = intval($_GET['page'] ?? 1);
$limit = 25;
$offset = ($page - 1) * $limit;

$articles = Article::getAll($filters, $limit, $offset);
$stockOverview = Article::getStockOverview();

// Gesamtzahl für Pagination
$countSql = "SELECT COUNT(*) as total FROM articles a LEFT JOIN article_categories ac ON a.category_id = ac.id WHERE 1=1";
$countParams = [];
if (!empty($filters['search'])) {
    $countSql .= " AND (a.article_number LIKE ? OR a.name LIKE ? OR IFNULL(a.description,'') LIKE ? OR IFNULL(a.barcode,'') LIKE ? OR IFNULL(a.datanorm_matchcode,'') LIKE ? OR IFNULL(a.discount_group,'') LIKE ? OR IFNULL(a.datanorm_group_1,'') LIKE ? OR IFNULL(a.datanorm_group_2,'') LIKE ? OR IFNULL(ac.name,'') LIKE ?)";
    $search = '%' . $filters['search'] . '%';
    $countParams[] = $search;
    $countParams[] = $search;
    $countParams[] = $search;
    $countParams[] = $search;
    $countParams[] = $search;
    $countParams[] = $search;
    $countParams[] = $search;
    $countParams[] = $search;
    $countParams[] = $search;
}
if (!empty($filters['hauptwarengruppe'])) {
    $hw = '%' . $filters['hauptwarengruppe'] . '%';
    $countSql .= " AND (IFNULL(a.datanorm_group_1,'') LIKE ? OR IFNULL(ac.name,'') LIKE ? OR IFNULL(ac.datanorm_code,'') LIKE ?)";
    $countParams[] = $hw;
    $countParams[] = $hw;
    $countParams[] = $hw;
}
if (isset($filters['is_active'])) {
    $countSql .= " AND a.is_active = ?";
    $countParams[] = $filters['is_active'];
}
if (isset($filters['low_stock'])) {
    $countSql .= " AND a.stock_quantity <= a.reorder_point AND a.reorder_point > 0";
}
$totalResult = db()->fetchOne($countSql, $countParams);
$totalPages = ceil($totalResult['total'] / $limit);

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
    </style>
</head>
<body>
    <?php include __DIR__ . '/../../templates/header.php'; ?>
    <?php include __DIR__ . '/../../templates/navigation.php'; ?>
    
    <main class="main-content">
        <div class="page-header">
            <h1>Artikelstamm</h1>
            <div class="page-actions">
                <a href="../purchase_orders/form.php" class="btn btn-success">⚡ Schnelle Zubuchung</a>
                <a href="form.php" class="btn btn-primary">+ Neuer Artikel</a>
                <a href="?low_stock=1" class="btn btn-warning">⚠ Niedriger Bestand</a>
            </div>
        </div>

        <div class="article-topbar">
            <h2>Professionelle Lagerverwaltung</h2>
            <p class="hint">Bestandsführung, Lieferanten-Mapping und automatischer Bestellvorschlag.</p>
            <div class="article-subtabs">
                <a class="tab active" href="index.php">Lagerbestand</a>
                <a class="tab" href="../purchase_orders/index.php?suggestion=1">Bestellvorschläge</a>
                <a class="tab" href="../suppliers/index.php">Lieferanten</a>
                <a class="tab" href="categories.php">Kategorien</a>
            </div>
        </div>
        
        <?php if ($success): ?>
            <div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div>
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
                <div class="form-row">
                    <div class="form-group">
                        <input type="text" name="search" value="<?php echo htmlspecialchars($filters['search']); ?>" placeholder="Suche...">
                    </div>
                    <div class="form-group">
                        <input type="text" name="hauptwarengruppe" value="<?php echo htmlspecialchars($filters['hauptwarengruppe']); ?>" placeholder="Kategorie oder DATANORM-Code" style="min-width:180px;">
                    </div>
                    <div class="form-group">
                        <select name="is_active">
                            <option value="">Alle Status</option>
                            <option value="1" <?php echo $filters['is_active'] === '1' ? 'selected' : ''; ?>>Aktiv</option>
                            <option value="0" <?php echo $filters['is_active'] === '0' ? 'selected' : ''; ?>>Inaktiv</option>
                        </select>
                    </div>
                    <button type="submit" class="btn btn-secondary">Filtern</button>
                    <a href="index.php" class="btn btn-link">Zurücksetzen</a>
                </div>
            </form>
        </div>
        
        <!-- Artikelliste -->
        <div class="data-table-container">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Art.-Nr.</th>
                        <th>Name</th>
                        <th>Kategorie / HWG</th>
                        <th>Bestand</th>
                        <th>Einkauf</th>
                        <th>Verkauf</th>
                        <th>Lagerort</th>
                        <th>Schnell-Buchung</th>
                        <th>Status</th>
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
                            </td>
                            <td class="actions">
                                <a href="view.php?id=<?php echo $article['id']; ?>" class="<?php echo ui_action_btn_class('view'); ?>" ><?php echo ui_action_btn('view'); ?></a>
                                <a href="form.php?id=<?php echo $article['id']; ?>" class="<?php echo ui_action_btn_class('edit'); ?>" ><?php echo ui_action_btn('edit'); ?></a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        
        <!-- Pagination -->
        <?php if ($totalPages > 1): ?>
            <div class="pagination">
                <?php if ($page > 1): ?>
                    <a href="?page=<?php echo $page - 1; ?>&<?php echo http_build_query(array_diff_key($filters, ['page' => ''])); ?>" class="btn btn-sm btn-secondary">← Zurück</a>
                <?php endif; ?>
                
                <span class="page-info">Seite <?php echo $page; ?> von <?php echo $totalPages; ?></span>
                
                <?php if ($page < $totalPages): ?>
                    <a href="?page=<?php echo $page + 1; ?>&<?php echo http_build_query(array_diff_key($filters, ['page' => ''])); ?>" class="btn btn-sm btn-secondary">Weiter →</a>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </main>
    <script>
    document.addEventListener('DOMContentLoaded', function () {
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
    </script>
    <?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
