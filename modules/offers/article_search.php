<?php
/**
 * Performante Artikelsuche für Angebotsformular
 * Skalierbar für große Artikelmengen (serverseitig, limitiert, mit Zuschlag)
 */

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../articles/article_pricing.class.php';

header('Content-Type: application/json; charset=utf-8');

try {
    initDatabase();
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Datenbankfehler']);
    exit;
}

if (!Auth::isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Nicht eingeloggt']);
    exit;
}

$query = trim((string)($_GET['q'] ?? ''));
$customerId = (int)($_GET['customer_id'] ?? 0);
$categoryId = (int)($_GET['category_id'] ?? 0);
$limit = intval($_GET['limit'] ?? 200);
$limit = max(1, min($limit, 500));
$offset = (int)($_GET['offset'] ?? 0);
$offset = max(0, $offset);
$includeCategories = isset($_GET['include_categories']) ? (bool)intval($_GET['include_categories']) : false;

$t0 = microtime(true);
$prefix = $query . '%';
$like = '%' . $query . '%';

$hasDatanormExtras = db()->tableExists('datanorm_price_extras');

try {
    $surchargeSelect = $hasDatanormExtras
        ? "COALESCE(ROUND(SUM(
                CASE
                    WHEN CAST(REPLACE(d.raw_6, ',', '.') AS DECIMAL(18,6)) > 0
                        THEN CAST(REPLACE(d.raw_5, ',', '.') AS DECIMAL(18,6)) / CAST(REPLACE(d.raw_6, ',', '.') AS DECIMAL(18,6))
                    ELSE CAST(REPLACE(d.raw_5, ',', '.') AS DECIMAL(18,6)) / 100
                END
            ), 4), 0)"
        : "0";

    $joinClause = $hasDatanormExtras
        ? "LEFT JOIN datanorm_price_extras d ON d.article_number = a.article_number"
        : "";

    $baseSelect = "
        SELECT
            a.id,
            a.article_number,
            a.name,
            a.unit,
            a.purchase_price,
            a.cost_price,
            a.selling_price,
            a.category_id,
            {$surchargeSelect} AS datanorm_surcharge,
            ROUND(a.selling_price + {$surchargeSelect}, 4) AS effective_price
        FROM articles a
        {$joinClause}
        WHERE a.is_active = 1
    ";
    $baseParams = [];
    if ($categoryId > 0) {
        $baseSelect .= " AND a.category_id = ? ";
        $baseParams[] = $categoryId;
    }

    $groupBy = " GROUP BY a.id, a.article_number, a.name, a.unit, a.purchase_price, a.cost_price, a.selling_price, a.category_id ";
    $orderBy = " ORDER BY a.article_number ASC ";

    // Ohne Suchbegriff: alle (ggf. gefilterten) Artikel mit Limit.
    if ($query === '') {
        $sqlAll = $baseSelect . $groupBy . $orderBy . " LIMIT {$limit} OFFSET {$offset}";
        $articles = db()->fetchAll($sqlAll, $baseParams);
        $usedContains = false;
    } else {
        // 1) Schneller Prefix-Suchlauf (indexfreundlich)
        $sqlPrefix = $baseSelect . " AND (a.article_number LIKE ? OR a.name LIKE ?) " . $groupBy . $orderBy . " LIMIT {$limit} OFFSET {$offset}";
        $articles = db()->fetchAll($sqlPrefix, array_merge($baseParams, [$prefix, $prefix]));

        $usedContains = false;
        // 2) Fallback für Teiltreffer (contains), nur falls noch Platz in der Liste
        if (count($articles) < $limit && mb_strlen($query) >= 3) {
            $remaining = $limit - count($articles);
            if ($remaining > 0) {
                $usedContains = true;
                $excludeIds = array_map(static function($row) {
                    return (int)$row['id'];
                }, $articles);

                $excludeSql = '';
                $excludeParams = [];
                if (!empty($excludeIds)) {
                    $excludePlaceholders = implode(',', array_fill(0, count($excludeIds), '?'));
                    $excludeSql = " AND a.id NOT IN ({$excludePlaceholders}) ";
                    $excludeParams = $excludeIds;
                }

                $sqlContains = $baseSelect . " AND (a.article_number LIKE ? OR a.name LIKE ?) " . $excludeSql . $groupBy . $orderBy . " LIMIT {$remaining}";
                $containsRows = db()->fetchAll($sqlContains, array_merge($baseParams, [$like, $like], $excludeParams));
                if (!empty($containsRows)) {
                    $articles = array_merge($articles, $containsRows);
                }
            }
        }
    }

    $durationMs = (int)round((microtime(true) - $t0) * 1000);
    if (db()->tableExists('article_search_log')) {
        try {
            db()->insert('article_search_log', [
                'user_id' => $_SESSION['user_id'] ?? null,
                'query' => mb_substr($query, 0, 255),
                'result_count' => count($articles),
                'duration_ms' => $durationMs,
                'used_contains' => $usedContains ? 1 : 0,
                'created_at' => date('Y-m-d H:i:s'),
            ]);
        } catch (Exception $e) {
            error_log('article_search_log: ' . $e->getMessage());
        }
    }

    if ($customerId > 0) {
        ArticlePricing::ensureSchema();
        $articles = ArticlePricing::applyCustomerPrices($articles, $customerId);
    }

    $response = [
        'success' => true,
        'articles' => $articles,
        'has_more' => count($articles) >= $limit,
        'customer_id' => $customerId > 0 ? $customerId : null,
    ];
    if ($includeCategories) {
        $catSql = 'SELECT id, name FROM article_categories';
        if (db()->columnExists('article_categories', 'is_active')) {
            $catSql .= ' WHERE is_active = 1';
        }
        $catSql .= ' ORDER BY name ASC';
        $response['categories'] = db()->fetchAll($catSql);
    }
    echo json_encode($response, JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    error_log('article_search: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Suche fehlgeschlagen']);
}

