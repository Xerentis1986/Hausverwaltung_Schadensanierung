<?php
/**
 * Verknüpfung Pool-Konfigurator ↔ Artikelstamm
 */

require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../articles/article.class.php';

class PoolShopArticleSync
{
    /** @var array<string,int>|null */
    private static ?array $categoryCache = null;

    /** @return array<string,int> */
    public static function ensurePoolCategories(): array
    {
        if (self::$categoryCache !== null) {
            return self::$categoryCache;
        }

        $categories = [
            'Becken & Sets' => 'Pool-Komplettsets und Beckenvarianten',
            'Technik & Pakete' => 'Filter, Pumpen, Technikpakete',
            'Folie & Abdichtung' => 'Poolfolien, Vlies, Dichtungen',
            'Abdeckung' => 'Stangen- und Rollabdeckungen',
            'Randsteine' => 'Poolumrandung und Randsteine',
            'Zubehör & Extras' => 'LED, Salzelektrolyse, Treppen',
            'Poolchemie' => 'Wasserpflege und Desinfektion',
            'Werkzeuge & Material' => 'Montagematerial und Werkzeug',
            'Montage & Service' => 'Arbeitsleistungen Poolbau',
            'Wartung' => 'Wartungsverträge und Service',
        ];

        $ids = [];
        foreach ($categories as $name => $description) {
            $row = db()->fetchOne('SELECT id FROM article_categories WHERE name = ?', [$name]);
            if ($row) {
                $ids[$name] = (int) $row['id'];
                continue;
            }
            $ids[$name] = (int) db()->insert('article_categories', [
                'name' => $name,
                'description' => $description,
            ]);
        }

        self::$categoryCache = $ids;
        return $ids;
    }

    public static function categoryNameForItem(array $item): string
    {
        $kind = $item['kind'] ?? 'extra';
        $group = strtolower((string) ($item['extra_group'] ?? ''));

        if ($kind === 'pool_variant') {
            return 'Becken & Sets';
        }
        if ($kind === 'package') {
            return 'Technik & Pakete';
        }
        if (str_contains($group, 'folie') || str_contains($group, 'farbe')) {
            return 'Folie & Abdichtung';
        }
        if (str_contains($group, 'abdeck')) {
            return 'Abdeckung';
        }
        if (str_contains($group, 'rand') || str_contains($group, 'stein')) {
            return 'Randsteine';
        }
        return 'Zubehör & Extras';
    }

    public static function sellingPriceForItem(array $item): float
    {
        $mode = $item['price_mode'] ?? 'fixed';
        if ($mode === 'from_article' && !empty($item['article_id'])) {
            $art = Article::getById((int) $item['article_id']);
            if ($art) {
                return round((float) $art['selling_price'], 2);
            }
        }
        if ($mode === 'fixed') {
            return round((float) ($item['price_fixed'] ?? 0), 2);
        }
        if ($mode === 'per_sqm_water') {
            $sqm = max((float) ($item['min_bill_surface_m2'] ?? 0), 12.0);
            return round((float) ($item['price_per_sqm'] ?? 0) * $sqm, 2);
        }
        return 0.0;
    }

    public static function articleNumberForPoolItem(int $poolItemId, ?string $slug = null): string
    {
        $number = 'PS-' . str_pad((string) $poolItemId, 5, '0', STR_PAD_LEFT);
        if (Article::getByArticleNumber($number)) {
            $suffix = preg_replace('/[^a-z0-9-]/', '', strtolower((string) $slug)) ?: 'item';
            $number = 'PS-' . $poolItemId . '-' . substr($suffix, 0, 12);
        }
        return $number;
    }

    /**
     * Legt einen Artikel an oder aktualisiert den verknüpften Artikel.
     */
    public static function ensureArticleForPoolItem(int $poolItemId, bool $updateExisting = true): int
    {
        $item = db()->fetchOne('SELECT * FROM pool_shop_items WHERE id = ?', [$poolItemId]);
        if (!$item) {
            throw new InvalidArgumentException('Konfigurator-Position nicht gefunden.');
        }

        $categories = self::ensurePoolCategories();
        $catName = self::categoryNameForItem($item);
        $catId = $categories[$catName] ?? reset($categories);

        $selling = self::sellingPriceForItem($item);
        $isService = ($item['kind'] === 'package' && $selling <= 0) ? 1 : 0;
        $purchase = $selling > 0 ? round($selling * ($isService ? 0.5 : 0.65), 2) : 0;
        $unit = ($item['price_mode'] ?? '') === 'per_sqm_water' ? 'm²' : 'Stk';
        $notes = 'Pool-Konfigurator #' . $poolItemId . ' (' . ($item['kind'] ?? '') . ')';

        $payload = [
            'name' => trim((string) $item['title']),
            'description' => trim(strip_tags((string) ($item['description'] ?? ''))),
            'category_id' => $catId,
            'purchase_price' => $purchase,
            'selling_price' => $selling,
            'unit' => $unit,
            'is_active' => !empty($item['is_active']) ? 1 : 0,
            'is_service' => $isService,
            'notes' => $notes,
        ];

        if (!empty($item['article_id'])) {
            $articleId = (int) $item['article_id'];
            $existing = Article::getById($articleId);
            if ($existing) {
                if ($updateExisting) {
                    Article::update($articleId, $payload);
                }
                return $articleId;
            }
        }

        $payload['article_number'] = self::articleNumberForPoolItem($poolItemId, $item['slug'] ?? null);
        $result = Article::create($payload);
        if (empty($result['success']) || empty($result['id'])) {
            throw new RuntimeException($result['message'] ?? 'Artikel konnte nicht angelegt werden.');
        }

        $articleId = (int) $result['id'];
        db()->update('pool_shop_items', ['article_id' => $articleId], 'id = ?', [$poolItemId]);
        return $articleId;
    }

    public static function linkArticleToPoolItem(int $poolItemId, int $articleId): void
    {
        if ($articleId <= 0) {
            db()->update('pool_shop_items', ['article_id' => null], 'id = ?', [$poolItemId]);
            return;
        }
        if (!Article::getById($articleId)) {
            throw new InvalidArgumentException('Artikel nicht gefunden.');
        }
        db()->update('pool_shop_items', ['article_id' => $articleId], 'id = ?', [$poolItemId]);
    }

    /** @return list<array<string,mixed>> */
    public static function getLinkedPoolItems(int $articleId): array
    {
        if (!db()->tableExists('pool_shop_items')) {
            return [];
        }
        return db()->fetchAll(
            'SELECT psi.*, psc.title AS category_title
             FROM pool_shop_items psi
             LEFT JOIN pool_shop_categories psc ON psc.id = psi.category_id
             WHERE psi.article_id = ?
             ORDER BY psi.id',
            [$articleId]
        );
    }

    /** @return array{synced:int,skipped:int,errors:list<string>} */
    public static function syncAllUnlinked(): array
    {
        $rows = db()->fetchAll('SELECT id FROM pool_shop_items WHERE article_id IS NULL ORDER BY id');
        $synced = 0;
        $skipped = 0;
        $errors = [];
        foreach ($rows as $row) {
            try {
                self::ensureArticleForPoolItem((int) $row['id']);
                $synced++;
            } catch (Throwable $e) {
                $skipped++;
                $errors[] = 'Position #' . $row['id'] . ': ' . $e->getMessage();
            }
        }
        return ['synced' => $synced, 'skipped' => $skipped, 'errors' => $errors];
    }
}
