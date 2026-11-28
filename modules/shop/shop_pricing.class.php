<?php
/**
 * Webshop-Preislogik: Rabattregeln, kundenspezifische Preise
 */

require_once __DIR__ . '/../articles/article.class.php';
require_once __DIR__ . '/../articles/article_pricing.class.php';

class ShopPricing
{
    public static function tableExists(): bool
    {
        return function_exists('db') && db()->tableExists('shop_price_rules');
    }

    /**
     * Basis-VK für einen Artikel (ohne Kundenrabatt).
     */
    public static function baseUnitPrice(array $article): float
    {
        $selling = (float) ($article['selling_price'] ?? 0);
        if ($selling > 0) {
            return round($selling, 2);
        }
        $purchase = (float) ($article['purchase_price'] ?? 0);
        if ($purchase <= 0) {
            return 0.0;
        }
        $markup = Article::resolveVkMarkupPercent(
            (int) ($article['id'] ?? 0),
            isset($article['category_id']) ? (int) $article['category_id'] : null,
            isset($article['supplier_id']) ? (int) $article['supplier_id'] : null,
            null
        );
        return Article::calculateSellingPriceFromPurchase($purchase, $markup);
    }

    /**
     * Endpreis für Shop-Kunde (Regeln + Festpreise).
     */
    public static function priceForCustomer(array $article, ?array $shopAccount): array
    {
        $articleId = (int) ($article['id'] ?? 0);
        $categoryId = isset($article['category_id']) ? (int) $article['category_id'] : null;
        $base = self::baseUnitPrice($article);
        $result = [
            'base_price' => $base,
            'unit_price' => $base,
            'discount_percent' => null,
            'price_source' => 'list',
        ];

        $customerId = $shopAccount ? (int) ($shopAccount['customer_id'] ?? 0) : 0;
        $customerType = $shopAccount
            ? ((string) ($shopAccount['customer_type'] ?? 'private') === 'b2b' ? 'b2b' : 'private')
            : 'private';

        if ($customerId > 0 && ArticlePricing::tableExists()) {
            $fixed = ArticlePricing::getPrice($customerId, $articleId);
            if ($fixed !== null && $fixed > 0) {
                $result['unit_price'] = round($fixed, 2);
                $result['price_source'] = 'customer_fixed';
                if ($base > 0) {
                    $result['discount_percent'] = round((1 - ($fixed / $base)) * 100, 2);
                }
                return $result;
            }
        }

        if (!self::tableExists()) {
            return $result;
        }

        $rule = self::resolveBestRule($customerId, $customerType, $categoryId, $articleId);
        if (!$rule) {
            return $result;
        }

        if ($rule['fixed_price'] !== null && (float) $rule['fixed_price'] > 0) {
            $fp = round((float) $rule['fixed_price'], 2);
            $result['unit_price'] = $fp;
            $result['price_source'] = 'rule_fixed';
            if ($base > 0) {
                $result['discount_percent'] = round((1 - ($fp / $base)) * 100, 2);
            }
            return $result;
        }

        if ($rule['discount_percent'] !== null && (float) $rule['discount_percent'] != 0.0) {
            $pct = (float) $rule['discount_percent'];
            $discounted = round($base * (1 - ($pct / 100)), 2);
            $result['unit_price'] = max(0, $discounted);
            $result['discount_percent'] = round($pct, 2);
            $result['price_source'] = 'rule_discount';
        }

        return $result;
    }

    /**
     * Spezifischste aktive Regel (Artikel > Kategorie > global, Kunde > Typ).
     */
    public static function resolveBestRule(int $customerId, string $customerType, ?int $categoryId, ?int $articleId): ?array
    {
        if (!self::tableExists()) {
            return null;
        }

        $sql = 'SELECT * FROM shop_price_rules WHERE is_active = 1 AND (
            (customer_id = ? AND article_id = ?)
            OR (customer_id = ? AND category_id = ? AND article_id IS NULL)
            OR (customer_id = ? AND category_id IS NULL AND article_id IS NULL)
            OR (customer_id IS NULL AND customer_type = ? AND article_id = ?)
            OR (customer_id IS NULL AND customer_type = ? AND category_id = ? AND article_id IS NULL)
            OR (customer_id IS NULL AND customer_type = ? AND category_id IS NULL AND article_id IS NULL)
            OR (customer_id IS NULL AND customer_type = ? AND category_id IS NULL AND article_id IS NULL)
        )';

        $params = [
            $customerId, $articleId,
            $customerId, $categoryId,
            $customerId,
            $customerType, $articleId,
            $customerType, $categoryId,
            $customerType,
            'all',
        ];

        $rows = db()->fetchAll($sql, $params);
        if (!$rows) {
            return null;
        }

        $best = null;
        $bestScore = -1;
        foreach ($rows as $row) {
            $score = self::ruleSpecificityScore($row, $customerId, $customerType, $categoryId, $articleId);
            if ($score > $bestScore) {
                $bestScore = $score;
                $best = $row;
            }
        }

        return $best;
    }

    private static function ruleSpecificityScore(array $rule, int $customerId, string $customerType, ?int $categoryId, ?int $articleId): int
    {
        $score = 0;
        $ruleCustomerId = $rule['customer_id'] !== null ? (int) $rule['customer_id'] : 0;
        $ruleArticleId = $rule['article_id'] !== null ? (int) $rule['article_id'] : 0;
        $ruleCategoryId = $rule['category_id'] !== null ? (int) $rule['category_id'] : 0;
        $ruleType = (string) ($rule['customer_type'] ?? 'all');

        if ($ruleCustomerId > 0 && $ruleCustomerId === $customerId) {
            $score += 100;
        } elseif ($ruleCustomerId === 0 && $ruleType === $customerType) {
            $score += 40;
        } elseif ($ruleCustomerId === 0 && $ruleType === 'all') {
            $score += 10;
        } else {
            return -1;
        }

        if ($ruleArticleId > 0 && $articleId !== null && $ruleArticleId === $articleId) {
            $score += 30;
        } elseif ($ruleCategoryId > 0 && $categoryId !== null && $ruleCategoryId === $categoryId && $ruleArticleId === 0) {
            $score += 20;
        } elseif ($ruleCategoryId === 0 && $ruleArticleId === 0) {
            $score += 5;
        } else {
            return -1;
        }

        return $score;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function listRules(array $filters = []): array
    {
        if (!self::tableExists()) {
            return [];
        }

        $sql = 'SELECT spr.*,
                       c.company_name, c.first_name, c.last_name, c.customer_number,
                       ac.name AS category_name,
                       a.article_number, a.name AS article_name
                FROM shop_price_rules spr
                LEFT JOIN customers c ON c.id = spr.customer_id
                LEFT JOIN article_categories ac ON ac.id = spr.category_id
                LEFT JOIN articles a ON a.id = spr.article_id
                WHERE 1=1';
        $params = [];

        if (!empty($filters['customer_id'])) {
            $sql .= ' AND spr.customer_id = ?';
            $params[] = (int) $filters['customer_id'];
        }
        if (!empty($filters['customer_type']) && in_array($filters['customer_type'], ['private', 'b2b', 'all'], true)) {
            $sql .= ' AND spr.customer_type = ?';
            $params[] = $filters['customer_type'];
        }
        if (!empty($filters['category_id'])) {
            $sql .= ' AND spr.category_id = ?';
            $params[] = (int) $filters['category_id'];
        }
        if (isset($filters['scope']) && $filters['scope'] === 'global') {
            $sql .= ' AND spr.customer_id IS NULL';
        }
        if (isset($filters['scope']) && $filters['scope'] === 'customer') {
            $sql .= ' AND spr.customer_id IS NOT NULL';
        }

        $sql .= ' ORDER BY spr.customer_id IS NULL, spr.customer_type, spr.category_id IS NULL, spr.article_id IS NULL, spr.id DESC';

        return db()->fetchAll($sql, $params);
    }

    public static function saveRule(array $data): array
    {
        if (!self::tableExists()) {
            return ['success' => false, 'message' => 'Preislisten-Tabelle fehlt.'];
        }

        $customerId = isset($data['customer_id']) && $data['customer_id'] !== '' ? (int) $data['customer_id'] : null;
        $customerType = (string) ($data['customer_type'] ?? 'all');
        if (!in_array($customerType, ['private', 'b2b', 'all'], true)) {
            $customerType = 'all';
        }
        $categoryId = isset($data['category_id']) && $data['category_id'] !== '' ? (int) $data['category_id'] : null;
        $articleId = isset($data['article_id']) && $data['article_id'] !== '' ? (int) $data['article_id'] : null;

        $discountRaw = trim((string) ($data['discount_percent'] ?? ''));
        $fixedRaw = trim((string) ($data['fixed_price'] ?? ''));
        $discount = $discountRaw !== '' ? (float) str_replace(',', '.', $discountRaw) : null;
        $fixed = $fixedRaw !== '' ? (float) str_replace(',', '.', $fixedRaw) : null;

        if ($discount === null && $fixed === null) {
            return ['success' => false, 'message' => 'Bitte Rabatt (%) oder Festpreis angeben.'];
        }

        $row = [
            'customer_id' => $customerId,
            'customer_type' => $customerType,
            'category_id' => $categoryId,
            'article_id' => $articleId,
            'discount_percent' => $discount,
            'fixed_price' => $fixed,
            'note' => trim((string) ($data['note'] ?? '')) ?: null,
            'is_active' => !empty($data['is_active']) ? 1 : 0,
        ];

        $id = (int) ($data['id'] ?? 0);
        try {
            if ($id > 0) {
                db()->update('shop_price_rules', $row, 'id = ?', [$id]);
                return ['success' => true, 'id' => $id, 'message' => 'Regel gespeichert.'];
            }
            $newId = db()->insert('shop_price_rules', $row);
            return ['success' => true, 'id' => $newId, 'message' => 'Regel angelegt.'];
        } catch (Throwable $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    public static function deleteRule(int $id): array
    {
        if (!self::tableExists() || $id <= 0) {
            return ['success' => false, 'message' => 'Ungültige Regel.'];
        }
        db()->delete('shop_price_rules', 'id = ?', [$id]);
        return ['success' => true, 'message' => 'Regel gelöscht.'];
    }
}
