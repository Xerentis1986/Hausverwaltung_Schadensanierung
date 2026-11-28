<?php
/**
 * Kundenspezifische Artikelpreise (Erweiterung Lager/Artikel)
 */

class ArticlePricing
{
    public static function ensureSchema(): void
    {
        if (!function_exists('db')) {
            return;
        }
        if (db()->tableExists('customer_article_prices')) {
            return;
        }
        db()->getConnection()->exec("CREATE TABLE IF NOT EXISTS customer_article_prices (
            id INT AUTO_INCREMENT PRIMARY KEY,
            customer_id INT NOT NULL,
            article_id INT NOT NULL,
            unit_price DECIMAL(12,4) NOT NULL,
            note VARCHAR(255) NULL,
            valid_from DATE NULL,
            valid_to DATE NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uk_customer_article (customer_id, article_id),
            INDEX idx_customer (customer_id),
            INDEX idx_article (article_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    public static function tableExists(): bool
    {
        if (!function_exists('db')) {
            return false;
        }
        self::ensureSchema();
        return db()->tableExists('customer_article_prices');
    }

    /**
     * @return array<int, float>
     */
    public static function getPriceMapForCustomer(int $customerId, array $articleIds): array
    {
        if (!self::tableExists() || $customerId <= 0 || empty($articleIds)) {
            return [];
        }

        $articleIds = array_values(array_unique(array_map('intval', $articleIds)));
        $placeholders = implode(',', array_fill(0, count($articleIds), '?'));
        $today = date('Y-m-d');

        $rows = db()->fetchAll(
            "SELECT article_id, unit_price
             FROM customer_article_prices
             WHERE customer_id = ?
               AND article_id IN ({$placeholders})
               AND (valid_from IS NULL OR valid_from <= ?)
               AND (valid_to IS NULL OR valid_to >= ?)",
            array_merge([$customerId], $articleIds, [$today, $today])
        );

        $map = [];
        foreach ($rows as $row) {
            $map[(int) $row['article_id']] = (float) $row['unit_price'];
        }

        return $map;
    }

    /**
     * @param array<int, array<string, mixed>> $articles
     * @return array<int, array<string, mixed>>
     */
    public static function applyCustomerPrices(array $articles, int $customerId): array
    {
        if ($customerId <= 0 || empty($articles)) {
            return $articles;
        }

        $ids = [];
        foreach ($articles as $row) {
            if (!empty($row['id'])) {
                $ids[] = (int) $row['id'];
            }
        }

        $priceMap = self::getPriceMapForCustomer($customerId, $ids);

        // Pro-Upgrade: Kundenpreislisten (Staffel) überschreiben einfache Kundenpreise nur mit Lizenz/Trial
        $proService = __DIR__ . '/../kundenpreise/kundenpreise.service.class.php';
        $useProLists = is_file($proService)
            && class_exists('License')
            && License::isModuleAccessible('kundenpreise');
        if ($useProLists) {
            require_once $proService;
        }

        foreach ($articles as &$row) {
            $aid = (int) ($row['id'] ?? 0);
            $qty = (float) ($row['quantity'] ?? $row['qty'] ?? 1);
            if ($qty <= 0) {
                $qty = 1;
            }
            $globalEffective = (float) ($row['effective_price'] ?? $row['selling_price'] ?? 0);
            $row['global_effective_price'] = round($globalEffective, 4);

            $proHit = null;
            if ($useProLists && $aid > 0 && class_exists('KundenpreiseService')) {
                $proHit = KundenpreiseService::resolvePrice($customerId, $aid, $qty);
            }

            if (is_array($proHit) && isset($proHit['price'])) {
                $row['customer_price'] = (float) $proHit['price'];
                $row['effective_price'] = round((float) $proHit['price'], 4);
                $row['is_customer_price'] = true;
                $row['price_source'] = 'kundenpreise_pro';
                $row['price_list_name'] = (string) ($proHit['list_name'] ?? '');
            } elseif ($aid > 0 && isset($priceMap[$aid])) {
                $row['customer_price'] = $priceMap[$aid];
                $row['effective_price'] = round($priceMap[$aid], 4);
                $row['is_customer_price'] = true;
                $row['price_source'] = 'customer';
            } else {
                $row['is_customer_price'] = false;
                $row['price_source'] = 'global';
            }
        }
        unset($row);

        return $articles;
    }

    public static function getPrice(int $customerId, int $articleId): ?float
    {
        $map = self::getPriceMapForCustomer($customerId, [$articleId]);
        return $map[$articleId] ?? null;
    }

    /**
     * @return array{success: bool, message: string}
     */
    public static function savePrice(int $customerId, int $articleId, float $unitPrice, ?string $note = null, ?string $validFrom = null, ?string $validTo = null): array
    {
        if (!self::tableExists()) {
            return ['success' => false, 'message' => 'Datenbank-Update ausführen (Kundenpreise).'];
        }
        if ($customerId <= 0 || $articleId <= 0) {
            return ['success' => false, 'message' => 'Kunde und Artikel sind erforderlich.'];
        }
        if ($unitPrice < 0) {
            return ['success' => false, 'message' => 'Preis darf nicht negativ sein.'];
        }

        $existing = db()->fetchOne(
            'SELECT id FROM customer_article_prices WHERE customer_id = ? AND article_id = ?',
            [$customerId, $articleId]
        );

        $data = [
            'customer_id' => $customerId,
            'article_id' => $articleId,
            'unit_price' => round($unitPrice, 4),
            'note' => $note !== null && $note !== '' ? $note : null,
            'valid_from' => self::normalizeDate($validFrom),
            'valid_to' => self::normalizeDate($validTo),
        ];

        if ($existing) {
            db()->update('customer_article_prices', $data, 'id = ?', [(int) $existing['id']]);
        } else {
            db()->insert('customer_article_prices', $data);
        }

        return ['success' => true, 'message' => 'Kundenpreis gespeichert.'];
    }

    /**
     * @return array{success: bool, message: string}
     */
    public static function deletePrice(int $customerId, int $articleId): array
    {
        if (!self::tableExists()) {
            return ['success' => false, 'message' => 'Datenbank-Update ausführen.'];
        }
        db()->delete('customer_article_prices', 'customer_id = ? AND article_id = ?', [$customerId, $articleId]);
        return ['success' => true, 'message' => 'Kundenpreis entfernt.'];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function listForCustomer(int $customerId, int $limit = 500, int $offset = 0): array
    {
        if (!self::tableExists() || $customerId <= 0) {
            return [];
        }

        return db()->fetchAll(
            "SELECT cap.*, a.article_number, a.name AS article_name, a.selling_price AS global_selling_price, a.unit
             FROM customer_article_prices cap
             INNER JOIN articles a ON a.id = cap.article_id
             WHERE cap.customer_id = ?
             ORDER BY a.article_number ASC
             LIMIT " . (int) $limit . ' OFFSET ' . (int) $offset,
            [$customerId]
        );
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function listForArticle(int $articleId, int $limit = 500): array
    {
        if (!self::tableExists() || $articleId <= 0) {
            return [];
        }

        return db()->fetchAll(
            "SELECT cap.*,
                    COALESCE(NULLIF(TRIM(c.company_name), ''), CONCAT(TRIM(c.first_name), ' ', TRIM(c.last_name))) AS customer_label
             FROM customer_article_prices cap
             INNER JOIN customers c ON c.id = cap.customer_id
             WHERE cap.article_id = ?
             ORDER BY customer_label ASC
             LIMIT " . (int) $limit,
            [$articleId]
        );
    }

    public static function countForCustomer(int $customerId): int
    {
        if (!self::tableExists() || $customerId <= 0) {
            return 0;
        }
        $row = db()->fetchOne(
            'SELECT COUNT(*) AS cnt FROM customer_article_prices WHERE customer_id = ?',
            [$customerId]
        );
        return (int) ($row['cnt'] ?? 0);
    }

    private static function normalizeDate(?string $value): ?string
    {
        if ($value === null || trim($value) === '') {
            return null;
        }
        $ts = strtotime($value);
        return $ts ? date('Y-m-d', $ts) : null;
    }
}
