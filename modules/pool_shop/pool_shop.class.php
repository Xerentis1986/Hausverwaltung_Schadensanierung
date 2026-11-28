<?php
/**
 * Web-Pool-Konfigurator – Daten & Kalkulation (CRM-gesteuert)
 */

require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../settings/settings.class.php';
require_once __DIR__ . '/../articles/article.class.php';
require_once __DIR__ . '/pool_shop_article_sync.php';

class PoolShop
{
    public static function getHeroSettings(): array
    {
        $defaultCheck = [
            'Komplettset + Randsteine + Abdeckung = Poolbau mit System',
            'Individuelle Maße und Ausstattung',
            'Beratung und Angebot direkt aus einer Hand',
        ];
        $checklist = json_decode((string)Settings::get('pool_shop_checklist', '[]'), true) ?: [];
        if ($checklist === []) {
            $checklist = $defaultCheck;
        }

        $sliderRaw = json_decode((string) Settings::get('pool_shop_hero_slider', '[]'), true);
        $sliderImages = is_array($sliderRaw)
            ? array_values(array_filter(array_map('trim', array_map('strval', $sliderRaw))))
            : [];

        return [
            'title' => Settings::get('pool_shop_hero_title', 'Planen Sie Ihren Wunsch-Pool mit unserem Produktkonfigurator'),
            'subtitle' => Settings::get('pool_shop_hero_subtitle', 'Mit wenigen Klicks Ihr Becken oder Zubehör konfigurieren – Gesamtpreis sofort sichtbar, keine versteckten Kosten.'),
            'kicker' => Settings::get('pool_shop_hero_kicker', 'Premium Poolbau'),
            'image' => Settings::get('pool_shop_hero_image', ''),
            'slider_images' => $sliderImages,
            'checklist' => $checklist,
        ];
    }

    public static function saveHeroSettings(array $data): void
    {
        if (isset($data['pool_shop_hero_title'])) {
            Settings::set('pool_shop_hero_title', (string)$data['pool_shop_hero_title']);
        }
        if (isset($data['pool_shop_hero_subtitle'])) {
            Settings::set('pool_shop_hero_subtitle', (string)$data['pool_shop_hero_subtitle']);
        }
        if (isset($data['pool_shop_hero_kicker'])) {
            Settings::set('pool_shop_hero_kicker', (string)$data['pool_shop_hero_kicker']);
        }
        if (isset($data['pool_shop_hero_image'])) {
            Settings::set('pool_shop_hero_image', trim((string)$data['pool_shop_hero_image']));
        }
        if (isset($data['pool_shop_hero_slider'])) {
            $raw = (string) $data['pool_shop_hero_slider'];
            $decoded = json_decode($raw, true);
            if (!is_array($decoded)) {
                $decoded = preg_split('/\r\n|\r|\n/', $raw);
            }
            $urls = array_values(array_filter(array_map('trim', array_map('strval', $decoded ?: []))));
            Settings::set('pool_shop_hero_slider', json_encode($urls, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        }
        if (isset($data['pool_shop_checklist'])) {
            $lines = preg_split('/\r\n|\r|\n/', (string)$data['pool_shop_checklist']);
            $lines = array_values(array_filter(array_map('trim', $lines)));
            Settings::set('pool_shop_checklist', json_encode($lines, JSON_UNESCAPED_UNICODE));
        }
    }

    public static function getCategoriesAdmin(): array
    {
        return db()->fetchAll('SELECT * FROM pool_shop_categories ORDER BY sort_order ASC, id ASC');
    }

    public static function getActiveCategoriesPublic(): array
    {
        return db()->fetchAll(
            'SELECT * FROM pool_shop_categories WHERE is_active = 1 ORDER BY sort_order ASC, id ASC'
        );
    }

    public static function getCategoryById(int $id): ?array
    {
        $row = db()->fetchOne('SELECT * FROM pool_shop_categories WHERE id = ?', [$id]);
        return $row ?: null;
    }

    public static function getCategoryBySlug(string $slug): ?array
    {
        $row = db()->fetchOne('SELECT * FROM pool_shop_categories WHERE slug = ? AND is_active = 1', [$slug]);
        return $row ?: null;
    }

    public static function getItems(int $categoryId, bool $activeOnly = true): array
    {
        $sql = 'SELECT * FROM pool_shop_items WHERE category_id = ?';
        $params = [$categoryId];
        if ($activeOnly) {
            $sql .= ' AND is_active = 1';
        }
        $sql .= " ORDER BY FIELD(kind, 'pool_variant', 'package', 'extra'), extra_group ASC, sort_order ASC, id ASC";
        return db()->fetchAll($sql, $params);
    }

    public static function getItemById(int $id): ?array
    {
        $row = db()->fetchOne('SELECT * FROM pool_shop_items WHERE id = ?', [$id]);
        return $row ?: null;
    }

    /**
     * Kachel-Hintergrund: dieselben Motive wie auf poolandliving.at/konfigurator-Übersicht.
     * URLs zeigen auf deren CDN (Hotlink). Für Produktion eigene Dateien unter poolshop/images/ ablegen und hier anpassen.
     *
     * @see https://www.poolandliving.at/swimming-pool-selbst-konfigurieren.html
     */
    public static function tileImagePathForSlug(string $slug): string
    {
        $slug = trim($slug);
        $base = 'https://www.poolandliving.at';
        $remote = [
            'komplettset-gewebe' => $base . '/media/resized/catalog/category/Anbautreppe_1000x350_1.jpg',
            'komplettset-einhaenge' => $base . '/media/wysiwyg/kategorien/styroporsteinbecken-120-150.jpg',
            'komplettset-lagernd' => $base . '/media/wysiwyg/kategorien/lagernde-swimming-pools-2.jpg',
            'styropor-technik' => $base . '/media/wysiwyg/kategorien/styroporsteine.jpg',
            'stangenabdeckung' => $base . '/media/wysiwyg/kategorien/stangenabdeckung.jpg',
            'randsteine' => $base . '/media/wysiwyg/kategorien/swimming-pool-randsteine.jpg',
        ];
        if (isset($remote[$slug])) {
            return $remote[$slug];
        }
        $rel = 'images/tiles/default.svg';
        $abs = realpath(__DIR__ . '/../../poolshop/' . $rel);
        return ($abs !== false && is_readable($abs)) ? $rel : $rel;
    }

    /**
     * Öffentliche Konfiguration für die Shop-API (JSON).
     */
    public static function getPublicConfigArray(string $locale = 'de'): array
    {
        require_once __DIR__ . '/pool_shop_i18n.class.php';
        $hero = self::getHeroSettings();
        $ui = PoolShopI18n::uiStrings($locale);
        if (!empty($ui['hero_title'])) {
            $hero['title'] = $ui['hero_title'];
        }
        if (!empty($ui['hero_subtitle'])) {
            $hero['subtitle'] = $ui['hero_subtitle'];
        }
        if (!empty($ui['hero_kicker'])) {
            $hero['kicker'] = $ui['hero_kicker'];
        }
        $categories = self::getActiveCategoriesPublic();
        $out = [];
        foreach ($categories as $c) {
            $items = self::getItems((int)$c['id'], true);
            $grouped = ['pool_variant' => [], 'package' => [], 'extra' => []];
            $useVarDim = false;
            foreach ($items as $it) {
                $k = $it['kind'];
                if (isset($grouped[$k])) {
                    $grouped[$k][] = self::publicItemRow($it, $locale);
                }
                if ($it['kind'] === 'pool_variant' && !empty($it['variant_length_m'])) {
                    $useVarDim = true;
                }
            }
            $slug = (string)$c['slug'];
            $out[] = [
                'id' => (int)$c['id'],
                'title' => PoolShopI18n::localizedField($c, 'title', $locale),
                'slug' => $slug,
                'teaser' => PoolShopI18n::localizedField($c, 'teaser', $locale),
                'description' => PoolShopI18n::localizedField($c, 'description', $locale),
                'tile_image' => self::tileImagePathForSlug($slug),
                'use_variant_dimensions' => $useVarDim,
                'dimensions' => [
                    'length' => ['min' => (float)$c['min_length_m'], 'max' => (float)$c['max_length_m'], 'default' => (float)$c['default_length_m']],
                    'width' => ['min' => (float)$c['min_width_m'], 'max' => (float)$c['max_width_m'], 'default' => (float)$c['default_width_m']],
                    'depth' => ['min' => (float)$c['min_depth_m'], 'max' => (float)$c['max_depth_m'], 'default' => (float)$c['default_depth_m']],
                ],
                'items' => $grouped,
            ];
        }
        return [
            'hero' => $hero,
            'categories' => $out,
            'locale' => $locale,
            'ui_strings' => $ui,
            'mollie' => self::getMolliePublicConfig(),
        ];
    }

    /** @return array<string,mixed> */
    public static function getMolliePublicConfig(): array
    {
        require_once __DIR__ . '/mollie.class.php';
        return PoolShopMollie::getPublicConfig();
    }

    private static function publicItemRow(array $it, string $locale = 'de'): array
    {
        require_once __DIR__ . '/pool_shop_i18n.class.php';
        $row = [
            'id' => (int)$it['id'],
            'kind' => $it['kind'],
            'title' => PoolShopI18n::localizedField($it, 'title', $locale),
            'slug' => $it['slug'],
            'description' => PoolShopI18n::localizedField($it, 'description', $locale),
            'extra_group' => isset($it['extra_group']) && $it['extra_group'] !== '' ? (string)$it['extra_group'] : null,
            'sort_order' => (int)($it['sort_order'] ?? 0),
            'price_mode' => $it['price_mode'],
            'price_fixed' => (float)$it['price_fixed'],
            'price_per_sqm' => (float)$it['price_per_sqm'],
            'min_bill_surface_m2' => (float)$it['min_bill_surface_m2'],
        ];
        if (isset($it['variant_length_m']) && $it['variant_length_m'] !== null && $it['variant_length_m'] !== '') {
            $vl = (float)$it['variant_length_m'];
            if ($vl > 0) {
                $row['variant_length_m'] = $vl;
                $row['variant_width_m'] = (float)($it['variant_width_m'] ?? 0);
                $row['variant_depth_m'] = (float)($it['variant_depth_m'] ?? 0);
            }
        }
        if (!empty($it['article_id'])) {
            $row['article_id'] = (int)$it['article_id'];
            $a = Article::getById((int)$it['article_id']);
            if ($a) {
                $row['article_number'] = $a['article_number'];
                $row['article_name'] = $a['name'];
                $row['article_selling_price'] = (float)$a['selling_price'];
            }
        }
        return $row;
    }

    /**
     * Betrag für eine Position inkl. Tiefenzuschlag nur bei pool_variant.
     */
    public static function computeLineAmount(array $item, array $category, float $length, float $width, float $depth): float
    {
        $surface = $length * $width;
        $minBill = max($surface, (float)$item['min_bill_surface_m2']);
        $depthExtra = 0.0;
        if ($item['kind'] === 'pool_variant') {
            $ref = (float)$category['depth_reference_m'];
            $rate = (float)$category['depth_surcharge_per_m_per_m2'];
            if ($depth > $ref) {
                $depthExtra = ($depth - $ref) * $rate * $minBill;
            }
        }
        $mode = $item['price_mode'];
        if ($mode === 'per_sqm_water') {
            return round($minBill * (float)$item['price_per_sqm'] + $depthExtra, 2);
        }
        if ($mode === 'from_article' && !empty($item['article_id'])) {
            $art = Article::getById((int)$item['article_id']);
            $base = $art ? (float)$art['selling_price'] : 0.0;
            return round($base + $depthExtra, 2);
        }
        return round((float)$item['price_fixed'] + $depthExtra, 2);
    }

    /**
     * Validiert Auswahl und liefert Angebotspositionen + Meta.
     *
     * @param list<int> $extraIds
     * @return array{ok:bool,message?:string,lines?:list<array<string,mixed>>,meta?:array<string,mixed>}
     */
    public static function buildLinesFromSelection(
        int $categoryId,
        int $poolItemId,
        int $packageItemId,
        array $extraIds,
        float $length,
        float $width,
        float $depth
    ): array {
        $cat = self::getCategoryById($categoryId);
        if (!$cat || !(int)$cat['is_active']) {
            return ['ok' => false, 'message' => 'Konfigurator-Bereich ungültig oder inaktiv.'];
        }

        $pool = self::getItemById($poolItemId);
        if (!$pool || (int)$pool['category_id'] !== $categoryId || $pool['kind'] !== 'pool_variant' || !(int)$pool['is_active']) {
            return ['ok' => false, 'message' => 'Ungültige Pool-Auswahl.'];
        }
        if (!empty($pool['variant_length_m']) && (float)$pool['variant_length_m'] > 0) {
            $length = (float)$pool['variant_length_m'];
            $width = (float)$pool['variant_width_m'];
            $depth = (float)$pool['variant_depth_m'];
        }
        if ($length < (float)$cat['min_length_m'] || $length > (float)$cat['max_length_m']
            || $width < (float)$cat['min_width_m'] || $width > (float)$cat['max_width_m']
            || $depth < (float)$cat['min_depth_m'] || $depth > (float)$cat['max_depth_m']) {
            return ['ok' => false, 'message' => 'Abmessungen außerhalb des erlaubten Bereichs.'];
        }
        $pkg = self::getItemById($packageItemId);
        if (!$pkg || (int)$pkg['category_id'] !== $categoryId || $pkg['kind'] !== 'package' || !(int)$pkg['is_active']) {
            return ['ok' => false, 'message' => 'Ungültiges Technik-Paket.'];
        }

        $extras = [];
        $groupCounts = [];
        foreach ($extraIds as $eid) {
            $e = self::getItemById((int)$eid);
            if (!$e || (int)$e['category_id'] !== $categoryId || $e['kind'] !== 'extra' || !(int)$e['is_active']) {
                return ['ok' => false, 'message' => 'Ungültiges Extra.'];
            }
            $g = trim((string)($e['extra_group'] ?? ''));
            if ($g !== '') {
                $groupCounts[$g] = ($groupCounts[$g] ?? 0) + 1;
                if ($groupCounts[$g] > 1) {
                    return ['ok' => false, 'message' => 'Pro Optionengruppe ist nur eine Auswahl möglich.'];
                }
            }
            $extras[] = $e;
        }

        $lines = [];
        $pos = 1;
        $dimText = sprintf('ca. %.2f × %.2f m, Tiefe ca. %.2f m', $length, $width, $depth);

        $amountPool = self::computeLineAmount($pool, $cat, $length, $width, $depth);
        $lines[] = self::lineFromPoolItem($pool, $cat['title'] . ' — ' . $pool['title'] . ' (' . $dimText . ')', $amountPool, $pos++);

        $amountPkg = self::computeLineAmount($pkg, $cat, $length, $width, $depth);
        $lines[] = self::lineFromPoolItem($pkg, $pkg['title'], $amountPkg, $pos++);

        foreach ($extras as $e) {
            $am = self::computeLineAmount($e, $cat, $length, $width, $depth);
            $lines[] = self::lineFromPoolItem($e, $e['title'], $am, $pos++);
        }

        return [
            'ok' => true,
            'lines' => $lines,
            'meta' => [
                'category_id' => $categoryId,
                'category_title' => $cat['title'],
                'pool_item_id' => $poolItemId,
                'package_item_id' => $packageItemId,
                'extra_item_ids' => array_map('intval', $extraIds),
                'length_m' => $length,
                'width_m' => $width,
                'depth_m' => $depth,
            ],
        ];
    }

    public static function deleteCategory(int $id): void
    {
        db()->delete('pool_shop_categories', 'id = ?', [$id]);
    }

    public static function saveCategory(array $data, ?int $id = null): int
    {
        $row = [
            'title' => trim((string)($data['title'] ?? '')),
            'slug' => trim((string)($data['slug'] ?? '')),
            'teaser' => trim((string)($data['teaser'] ?? '')) ?: null,
            'description' => trim((string)($data['description'] ?? '')) ?: null,
            'sort_order' => (int)($data['sort_order'] ?? 0),
            'is_active' => !empty($data['is_active']) ? 1 : 0,
            'min_length_m' => (float)($data['min_length_m'] ?? 2),
            'max_length_m' => (float)($data['max_length_m'] ?? 25),
            'min_width_m' => (float)($data['min_width_m'] ?? 2),
            'max_width_m' => (float)($data['max_width_m'] ?? 15),
            'min_depth_m' => (float)($data['min_depth_m'] ?? 1),
            'max_depth_m' => (float)($data['max_depth_m'] ?? 2.5),
            'default_length_m' => (float)($data['default_length_m'] ?? 8),
            'default_width_m' => (float)($data['default_width_m'] ?? 4),
            'default_depth_m' => (float)($data['default_depth_m'] ?? 1.35),
            'depth_reference_m' => (float)($data['depth_reference_m'] ?? 1.2),
            'depth_surcharge_per_m_per_m2' => (float)($data['depth_surcharge_per_m_per_m2'] ?? 200),
        ];
        require_once __DIR__ . '/pool_shop_i18n.class.php';
        if (db()->columnExists('pool_shop_categories', 'translations_json') && array_key_exists('translations_json', $data)) {
            $row['translations_json'] = PoolShopI18n::parseTranslationsFromPost($data);
        }
        if ($row['title'] === '' || $row['slug'] === '') {
            throw new InvalidArgumentException('Titel und Slug sind Pflicht.');
        }
        if ($id) {
            db()->update('pool_shop_categories', $row, 'id = ?', [$id]);
            return $id;
        }
        return (int)db()->insert('pool_shop_categories', $row);
    }

    public static function saveItem(array $data, ?int $id = null): int
    {
        $row = [
            'category_id' => (int)($data['category_id'] ?? 0),
            'kind' => (string)($data['kind'] ?? 'pool_variant'),
            'title' => trim((string)($data['title'] ?? '')),
            'slug' => trim((string)($data['slug'] ?? '')),
            'description' => trim((string)($data['description'] ?? '')) ?: null,
            'extra_group' => trim((string)($data['extra_group'] ?? '')) ?: null,
            'variant_length_m' => ($data['variant_length_m'] ?? '') !== '' && ($data['variant_length_m'] ?? '') !== null
                ? (float)$data['variant_length_m'] : null,
            'variant_width_m' => ($data['variant_width_m'] ?? '') !== '' && ($data['variant_width_m'] ?? '') !== null
                ? (float)$data['variant_width_m'] : null,
            'variant_depth_m' => ($data['variant_depth_m'] ?? '') !== '' && ($data['variant_depth_m'] ?? '') !== null
                ? (float)$data['variant_depth_m'] : null,
            'article_id' => ($data['article_id'] ?? '') !== '' ? (int)$data['article_id'] : null,
            'price_mode' => (string)($data['price_mode'] ?? 'fixed'),
            'price_fixed' => (float)($data['price_fixed'] ?? 0),
            'price_per_sqm' => (float)($data['price_per_sqm'] ?? 0),
            'min_bill_surface_m2' => (float)($data['min_bill_surface_m2'] ?? 15),
            'sort_order' => (int)($data['sort_order'] ?? 0),
            'is_active' => !empty($data['is_active']) ? 1 : 0,
        ];
        require_once __DIR__ . '/pool_shop_i18n.class.php';
        if (db()->columnExists('pool_shop_items', 'translations_json') && array_key_exists('translations_json', $data)) {
            $row['translations_json'] = PoolShopI18n::parseTranslationsFromPost($data);
        }
        if (!in_array($row['kind'], ['pool_variant', 'package', 'extra'], true)) {
            $row['kind'] = 'pool_variant';
        }
        if (!in_array($row['price_mode'], ['from_article', 'fixed', 'per_sqm_water'], true)) {
            $row['price_mode'] = 'fixed';
        }
        if ($row['category_id'] <= 0 || $row['title'] === '' || $row['slug'] === '') {
            throw new InvalidArgumentException('Kategorie, Titel und Slug sind Pflicht.');
        }
        if ($id) {
            db()->update('pool_shop_items', $row, 'id = ?', [$id]);
            $savedId = $id;
        } else {
            $savedId = (int) db()->insert('pool_shop_items', $row);
        }

        self::syncItemArticleLink($savedId, $row, $data);

        return $savedId;
    }

    /**
     * @param array<string,mixed> $row
     * @param array<string,mixed> $data
     */
    private static function syncItemArticleLink(int $itemId, array $row, array $data): void
    {
        $wantsSync = !empty($data['sync_article']);
        $articleId = !empty($row['article_id']) ? (int) $row['article_id'] : 0;

        if ($articleId > 0) {
            PoolShopArticleSync::linkArticleToPoolItem($itemId, $articleId);
            if ($wantsSync) {
                PoolShopArticleSync::ensureArticleForPoolItem($itemId, true);
            }
            return;
        }

        if ($wantsSync) {
            PoolShopArticleSync::ensureArticleForPoolItem($itemId, true);
        }
    }

    /** @return array<string,mixed> */
    private static function lineFromPoolItem(array $item, string $description, float $amount, int $position): array
    {
        $line = [
            'position' => $position,
            'item_type' => 'normal',
            'description' => $description,
            'quantity' => 1,
            'unit' => 'Pauschal',
            'unit_price' => $amount,
            'discount_percent' => 0,
            'discount_amount' => 0,
            'total_price' => $amount,
            'pool_shop_item_id' => (int) ($item['id'] ?? 0),
        ];
        if (!empty($item['article_id'])) {
            $line['article_id'] = (int) $item['article_id'];
        }
        return $line;
    }

    public static function deleteItem(int $id): void
    {
        db()->delete('pool_shop_items', 'id = ?', [$id]);
    }
}
