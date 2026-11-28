<?php
/**
 * Webshop-Katalog aus Artikelstamm (is_webshop)
 */

require_once __DIR__ . '/../articles/article.class.php';
require_once __DIR__ . '/shop_pricing.class.php';

class ShopCatalog
{
    public static function isAvailable(): bool
    {
        return function_exists('db')
            && db()->tableExists('articles')
            && db()->columnExists('articles', 'is_webshop');
    }

    public static function publicPhotoUrl(?string $relativePath): ?string
    {
        $relativePath = trim((string) $relativePath);
        if ($relativePath === '') {
            return null;
        }

        $path = ltrim(str_replace('\\', '/', $relativePath), '/');
        if ($path === '' || strpos($path, '..') !== false) {
            return null;
        }

        if (Article::getPhotoAbsolutePath($relativePath) === null) {
            return null;
        }

        return self::crmAssetBaseUrl() . '/' . $path;
    }

    private static function crmAssetBaseUrl(): string
    {
        if (defined('CRM_PUBLIC_URL') && trim((string) CRM_PUBLIC_URL) !== '') {
            return rtrim((string) CRM_PUBLIC_URL, '/');
        }

        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $script = $_SERVER['SCRIPT_NAME'] ?? '';
        $root = preg_replace('#/api/shop(?:/.*)?$#', '', dirname($script));
        if ($root === '.' || $root === '') {
            $root = '';
        }

        return rtrim($scheme . '://' . $host . $root, '/');
    }

    /**
     * Kategoriebaum für Shop-Navigation.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function getCategoryTree(): array
    {
        if (!db()->tableExists('article_categories')) {
            return [];
        }

        $rows = db()->fetchAll(
            'SELECT ac.id, ac.name, ac.description, ac.parent_id,
                    (SELECT COUNT(*) FROM articles a
                     WHERE a.category_id = ac.id AND a.is_webshop = 1) AS product_count
             FROM article_categories ac
             ORDER BY ac.parent_id IS NOT NULL, ac.name'
        );

        $byParent = [];
        foreach ($rows as $row) {
            $pid = $row['parent_id'] !== null ? (int) $row['parent_id'] : 0;
            $byParent[$pid][] = [
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
                'description' => (string) ($row['description'] ?? ''),
                'parent_id' => $row['parent_id'] !== null ? (int) $row['parent_id'] : null,
                'product_count' => (int) ($row['product_count'] ?? 0),
                'children' => [],
            ];
        }

        $build = static function (int $parentId) use (&$build, $byParent): array {
            $nodes = $byParent[$parentId] ?? [];
            foreach ($nodes as &$node) {
                $node['children'] = $build($node['id']);
                $childCount = 0;
                foreach ($node['children'] as $ch) {
                    $childCount += (int) ($ch['product_count'] ?? 0);
                    foreach ($ch['children'] ?? [] as $gch) {
                        $childCount += (int) ($gch['product_count'] ?? 0);
                    }
                }
                $node['product_count'] += $childCount;
            }
            unset($node);
            return $nodes;
        };

        return $build(0);
    }

    /**
     * @return array<int, int> category_id => all descendant ids incl. self
     */
    public static function categorySubtreeIds(int $categoryId): array
    {
        $all = db()->fetchAll('SELECT id, parent_id FROM article_categories');
        $children = [];
        foreach ($all as $r) {
            $pid = $r['parent_id'] !== null ? (int) $r['parent_id'] : 0;
            $children[$pid][] = (int) $r['id'];
        }

        $ids = [];
        $stack = [$categoryId];
        while ($stack) {
            $id = array_pop($stack);
            if (isset($ids[$id])) {
                continue;
            }
            $ids[$id] = $id;
            foreach ($children[$id] ?? [] as $cid) {
                $stack[] = $cid;
            }
        }

        return array_values($ids);
    }

    /**
     * @return array{items: array<int, array<string, mixed>>, total: int}
     */
    public static function listProducts(?array $shopAccount, array $filters = []): array
    {
        if (!self::isAvailable()) {
            return ['items' => [], 'total' => 0];
        }

        $page = max(1, (int) ($filters['page'] ?? 1));
        $limit = min(500, max(1, (int) ($filters['limit'] ?? 24)));
        $offset = ($page - 1) * $limit;
        $search = trim((string) ($filters['search'] ?? ''));
        $categoryId = isset($filters['category_id']) ? (int) $filters['category_id'] : 0;

        $where = 'a.is_webshop = 1';
        $params = [];

        if ($categoryId > 0) {
            $catIds = self::categorySubtreeIds($categoryId);
            if ($catIds) {
                $ph = implode(',', array_fill(0, count($catIds), '?'));
                $where .= " AND a.category_id IN ($ph)";
                $params = array_merge($params, $catIds);
            }
        }

        if ($search !== '') {
            $where .= ' AND (a.name LIKE ? OR a.article_number LIKE ? OR a.description LIKE ?)';
            $like = '%' . $search . '%';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }

        $countRow = db()->fetchOne("SELECT COUNT(*) AS n FROM articles a WHERE $where", $params);
        $total = (int) ($countRow['n'] ?? 0);

        $extraCols = '';
        if (db()->columnExists('articles', 'sales_unit')) {
            $extraCols .= ', a.sales_unit';
        }
        if (db()->columnExists('articles', 'min_order_qty')) {
            $extraCols .= ', a.min_order_qty';
        }
        if (db()->columnExists('articles', 'manufacturer_part_number')) {
            $extraCols .= ', a.manufacturer_part_number';
        }

        $sql = "SELECT a.id, a.article_number, a.name, a.description, a.category_id,
                       a.selling_price, a.purchase_price, a.unit, a.tax_rate, a.stock_quantity,
                       a.photo_path, a.weight_kg, a.barcode, ac.name AS category_name
                       $extraCols
                FROM articles a
                LEFT JOIN article_categories ac ON ac.id = a.category_id
                WHERE $where
                ORDER BY ac.name, a.name
                LIMIT $limit OFFSET $offset";

        $rows = db()->fetchAll($sql, $params);
        $items = [];
        foreach ($rows as $row) {
            $items[] = self::formatProduct($row, $shopAccount);
        }

        return ['items' => $items, 'total' => $total, 'page' => $page, 'limit' => $limit];
    }

    public static function getProduct(int $articleId, ?array $shopAccount): ?array
    {
        if (!self::isAvailable() || $articleId <= 0) {
            return null;
        }

        $extraCols = '';
        if (db()->columnExists('articles', 'sales_unit')) {
            $extraCols .= ', a.sales_unit';
        }
        if (db()->columnExists('articles', 'min_order_qty')) {
            $extraCols .= ', a.min_order_qty';
        }
        if (db()->columnExists('articles', 'min_sales_qty')) {
            $extraCols .= ', a.min_sales_qty';
        }
        if (db()->columnExists('articles', 'manufacturer_part_number')) {
            $extraCols .= ', a.manufacturer_part_number';
        }
        if (db()->columnExists('articles', 'notes')) {
            $extraCols .= ', a.notes';
        }

        $row = db()->fetchOne(
            "SELECT a.*, ac.name AS category_name
             FROM articles a
             LEFT JOIN article_categories ac ON ac.id = a.category_id
             WHERE a.id = ? AND a.is_webshop = 1",
            [$articleId]
        );

        if (!$row) {
            return null;
        }

        return self::formatProduct($row, $shopAccount, true);
    }

    private static function formatProduct(array $row, ?array $shopAccount, bool $detail = false): array
    {
        $price = ShopPricing::priceForCustomer($row, $shopAccount);
        $taxRate = (float) ($row['tax_rate'] ?? 20);
        $net = (float) $price['unit_price'];
        $gross = round($net * (1 + ($taxRate / 100)), 2);

        $item = [
            'id' => (int) $row['id'],
            'article_number' => (string) ($row['article_number'] ?? ''),
            'name' => (string) ($row['name'] ?? ''),
            'description' => (string) ($row['description'] ?? ''),
            'category_id' => isset($row['category_id']) ? (int) $row['category_id'] : null,
            'category_name' => (string) ($row['category_name'] ?? ''),
            'unit' => (string) ($row['unit'] ?? 'Stk'),
            'tax_rate' => $taxRate,
            'stock_quantity' => (float) ($row['stock_quantity'] ?? 0),
            'in_stock' => ((float) ($row['stock_quantity'] ?? 0)) > 0,
            'photo_url' => self::publicPhotoUrl($row['photo_path'] ?? null),
            'base_price' => (float) $price['base_price'],
            'unit_price' => $net,
            'unit_price_gross' => $gross,
            'discount_percent' => $price['discount_percent'],
            'price_source' => $price['price_source'],
            'barcode' => (string) ($row['barcode'] ?? ''),
            'weight_kg' => (float) ($row['weight_kg'] ?? 0),
        ];

        if (isset($row['sales_unit'])) {
            $item['sales_unit'] = (string) $row['sales_unit'];
        }
        if (isset($row['min_order_qty'])) {
            $item['min_order_qty'] = $row['min_order_qty'] !== null ? (float) $row['min_order_qty'] : null;
        }
        if (isset($row['min_sales_qty'])) {
            $item['min_sales_qty'] = $row['min_sales_qty'] !== null ? (float) $row['min_sales_qty'] : null;
        }
        if (isset($row['manufacturer_part_number'])) {
            $item['manufacturer_part_number'] = (string) $row['manufacturer_part_number'];
        }

        if ($detail && isset($row['notes'])) {
            $item['internal_note_hidden'] = true;
        }

        return $item;
    }
}
