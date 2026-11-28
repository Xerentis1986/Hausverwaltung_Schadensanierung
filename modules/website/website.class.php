<?php
/**
 * Website-CMS – Seiten, Menüs, Formulare, SEO (öffentlicher Poolshop)
 */
declare(strict_types=1);

require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../settings/settings.class.php';
require_once __DIR__ . '/website_blocks.class.php';
require_once __DIR__ . '/website_analytics.class.php';
require_once __DIR__ . '/website_form_mailer.php';
require_once __DIR__ . '/website_features.trait.php';
require_once __DIR__ . '/website_menu_tree.trait.php';

class WebsiteCms
{
    use WebsiteCmsFeatures;
    use WebsiteMenuTreeTrait;

    private const PAGE_TYPES = ['standard', 'legal', 'contact', 'home', 'news', 'reference'];

    public static function ensureSchema(): void
    {
        if (function_exists('initDatabase')) {
            initDatabase();
        }
    }

    public static function publishScheduledPages(): void
    {
        if (!db()->tableExists('website_pages') || !db()->columnExists('website_pages', 'published_at')) {
            return;
        }
        db()->query(
            "UPDATE website_pages SET status = 'published'
             WHERE status = 'draft' AND published_at IS NOT NULL AND published_at <= NOW()"
        );
    }

    /** @return array<string, mixed> */
    public static function getSiteSettings(): array
    {
        $keys = [
            'website_site_name', 'website_tagline', 'website_contact_street',
            'website_contact_phone', 'website_contact_email', 'website_contact_hours',
            'website_footer_legal', 'website_logo_url', 'website_beratung_label',
            'website_homepage_mode', 'website_homepage_page_slug', 'website_homepage_sections',
            'website_theme', 'website_cookie_enabled', 'website_cookie_text',
            'website_default_locale', 'website_locales', 'website_locale_switcher_enabled', 'website_seo_robots',
            'website_references_from_projects',
            'website_staging_key', 'website_cookie_analytics_enabled', 'website_cookie_analytics_text',
            'website_api_cache_seconds', 'website_public_base_url', 'website_homepage_variants_json',
        ];
        $out = [];
        foreach ($keys as $k) {
            $short = str_replace('website_', '', $k);
            $out[$short] = (string) Settings::get($k, '');
        }
        if ($out['site_name'] === '') {
            $out['site_name'] = 'MasterDesk';
        }
        $out['homepage_sections'] = json_decode($out['homepage_sections'] ?: '{}', true) ?: [];
        $out['theme'] = json_decode($out['theme'] ?: '{}', true) ?: [];
        $out['locales'] = json_decode($out['locales'] ?: '{"de":"Deutsch"}', true) ?: ['de' => 'Deutsch'];
        $out['cookie_enabled'] = ($out['cookie_enabled'] ?? '1') === '1';
        $out['cookie_analytics_enabled'] = ($out['cookie_analytics_enabled'] ?? '0') === '1';
        $out['locale_switcher_enabled'] = ($out['locale_switcher_enabled'] ?? '1') === '1';
        $out['api_cache_seconds'] = (int) ($out['api_cache_seconds'] ?? 120);
        $out['public_base_url'] = trim((string) ($out['public_base_url'] ?? ''));
        $out['homepage_variants'] = json_decode($out['homepage_variants_json'] ?: '{}', true) ?: [];
        if ($out['default_locale'] === '') {
            $out['default_locale'] = 'de';
        }
        return $out;
    }

    public static function saveSiteSettings(array $data): void
    {
        $map = [
            'site_name' => 'website_site_name',
            'tagline' => 'website_tagline',
            'contact_street' => 'website_contact_street',
            'contact_phone' => 'website_contact_phone',
            'contact_email' => 'website_contact_email',
            'contact_hours' => 'website_contact_hours',
            'footer_legal' => 'website_footer_legal',
            'logo_url' => 'website_logo_url',
            'beratung_label' => 'website_beratung_label',
            'homepage_mode' => 'website_homepage_mode',
            'homepage_page_slug' => 'website_homepage_page_slug',
            'cookie_enabled' => 'website_cookie_enabled',
            'cookie_text' => 'website_cookie_text',
            'default_locale' => 'website_default_locale',
            'locale_switcher_enabled' => 'website_locale_switcher_enabled',
            'seo_robots' => 'website_seo_robots',
            'references_from_projects' => 'website_references_from_projects',
            'staging_key' => 'website_staging_key',
            'cookie_analytics_enabled' => 'website_cookie_analytics_enabled',
            'cookie_analytics_text' => 'website_cookie_analytics_text',
            'api_cache_seconds' => 'website_api_cache_seconds',
            'public_base_url' => 'website_public_base_url',
            'homepage_variants_json' => 'website_homepage_variants_json',
        ];
        foreach ($map as $formKey => $settingKey) {
            if (array_key_exists($formKey, $data)) {
                Settings::set($settingKey, trim((string) $data[$formKey]));
            }
        }
        if (isset($data['homepage_sections_json'])) {
            Settings::set('website_homepage_sections', (string) $data['homepage_sections_json']);
        }
        if (isset($data['theme_json'])) {
            Settings::set('website_theme', (string) $data['theme_json']);
        }
        if (isset($data['locales_json'])) {
            Settings::set('website_locales', (string) $data['locales_json']);
        }
    }

    /** @return array<string, array<string, mixed>> */
    public static function builtinStorefrontSkins(): array
    {
        return [
            'forge' => [
                'label' => 'Forge',
                'desc' => 'Dunkles Studio mit Kupferlicht.',
                'theme_color' => '#07080c',
            ],
            'showroom' => [
                'label' => 'Showroom',
                'desc' => 'Helles Fachhandels-Atelier.',
                'theme_color' => '#f3efe6',
            ],
            'classic' => [
                'label' => 'Klassik',
                'desc' => 'Klassisches Webshop-Layout: hell, Raster, blaue Aktionen.',
                'theme_color' => '#1a56db',
            ],
            'playful' => [
                'label' => 'Atelier',
                'desc' => 'Verspielt wie CodeKreativ – hell, große Typo, versetzte Kanten.',
                'theme_color' => '#fff7f0',
            ],
            'flare' => [
                'label' => 'Flare',
                'desc' => 'Spektakulär und ausgefallen: Lichtbahnen, Shine, Hover und Bewegung.',
                'theme_color' => '#05060a',
            ],
        ];
    }

    public static function customStorefrontDir(): string
    {
        return dirname(__DIR__, 2) . '/uploads/website/storefronts';
    }

    /** @return array<string, array<string, mixed>> */
    public static function customStorefrontSkins(): array
    {
        $dir = self::customStorefrontDir();
        if (!is_dir($dir)) {
            return [];
        }
        $out = [];
        foreach (scandir($dir) ?: [] as $slug) {
            if ($slug === '.' || $slug === '..' || isset(self::builtinStorefrontSkins()[$slug])) {
                continue;
            }
            if (!preg_match('/^[a-z0-9-]{2,32}$/', $slug)) {
                continue;
            }
            $css = $dir . '/' . $slug . '/skin.css';
            if (!is_file($css)) {
                continue;
            }
            $meta = [];
            $metaFile = $dir . '/' . $slug . '/meta.json';
            if (is_file($metaFile)) {
                $decoded = json_decode((string) file_get_contents($metaFile), true);
                $meta = is_array($decoded) ? $decoded : [];
            }
            require_once __DIR__ . '/website_media.class.php';
            $out[$slug] = [
                'label' => (string) ($meta['label'] ?? $slug),
                'desc' => (string) ($meta['desc'] ?? 'Eigenes hochgeladenes Design.'),
                'theme_color' => (string) ($meta['theme_color'] ?? '#111111'),
                'custom' => true,
                'css_url' => WebsiteMedia::crmPublicBaseUrl() . '/uploads/website/storefronts/' . $slug . '/skin.css?v=' . filemtime($css),
            ];
        }
        return $out;
    }

    /** @return array<string, array<string, mixed>> */
    public static function storefrontSkins(): array
    {
        return self::builtinStorefrontSkins() + self::customStorefrontSkins();
    }

    public static function getStorefrontSkin(): string
    {
        $theme = self::getSiteSettings()['theme'] ?? [];
        $skin = trim((string) ($theme['storefront'] ?? 'trade'));
        return isset(self::storefrontSkins()[$skin]) ? $skin : 'trade';
    }

    /** @return array<string, mixed> */
    public static function getStorefrontPublicPayload(): array
    {
        $skin = self::getStorefrontSkin();
        $all = self::storefrontSkins();
        $meta = $all[$skin] ?? $all['trade'] ?? reset($all);
        return [
            'id' => $skin,
            'label' => (string) ($meta['label'] ?? $skin),
            'css_url' => (string) ($meta['css_url'] ?? ''),
            'theme_color' => (string) ($meta['theme_color'] ?? '#102227'),
            'custom' => !empty($meta['custom']),
        ];
    }

    public static function saveStorefrontSkin(string $skin): void
    {
        if (!isset(self::storefrontSkins()[$skin])) {
            $skin = 'trade';
        }
        $theme = self::getSiteSettings()['theme'] ?? [];
        if (!is_array($theme)) {
            $theme = [];
        }
        $theme['storefront'] = $skin;
        Settings::set('website_theme', json_encode($theme, JSON_UNESCAPED_UNICODE));
        require_once __DIR__ . '/website_api_cache.class.php';
        WebsiteApiCache::flushAll();
    }

    public static function saveCustomStorefront(string $slug, string $label, string $css, string $desc = ''): void
    {
        $slug = strtolower(trim($slug));
        if (!preg_match('/^[a-z0-9-]{2,32}$/', $slug)) {
            throw new InvalidArgumentException('Slug: 2–32 Zeichen, nur Kleinbuchstaben, Zahlen, Bindestrich.');
        }
        if (isset(self::builtinStorefrontSkins()[$slug])) {
            throw new InvalidArgumentException('Dieser Name ist für ein Standard-Design reserviert.');
        }
        $css = str_replace(["\0"], '', $css);
        if (preg_match('/<\?(php|=)|<script/i', $css)) {
            throw new InvalidArgumentException('CSS darf keinen PHP- oder Script-Code enthalten.');
        }
        if (strlen($css) > 250000) {
            throw new InvalidArgumentException('CSS ist zu groß (max. 250 KB).');
        }
        $dir = self::customStorefrontDir() . '/' . $slug;
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new RuntimeException('Ordner für das Design konnte nicht angelegt werden.');
        }
        if (strpos($css, 'data-ws-skin') === false) {
            $css = "html[data-ws-skin=\"" . $slug . "\"] {\n}\n" . $css;
        }
        file_put_contents($dir . '/skin.css', $css);
        file_put_contents($dir . '/meta.json', json_encode([
            'label' => $label !== '' ? $label : $slug,
            'desc' => $desc !== '' ? $desc : 'Eigenes Design',
            'updated_at' => date('c'),
        ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        require_once __DIR__ . '/website_api_cache.class.php';
        WebsiteApiCache::flushAll();
    }

    public static function deleteCustomStorefront(string $slug): void
    {
        $slug = strtolower(trim($slug));
        if (!preg_match('/^[a-z0-9-]{2,32}$/', $slug) || isset(self::builtinStorefrontSkins()[$slug])) {
            throw new InvalidArgumentException('Dieses Design kann nicht gelöscht werden.');
        }
        $dir = self::customStorefrontDir() . '/' . $slug;
        foreach (['skin.css', 'meta.json'] as $file) {
            $path = $dir . '/' . $file;
            if (is_file($path)) {
                @unlink($path);
            }
        }
        if (is_dir($dir)) {
            @rmdir($dir);
        }
        if (self::getStorefrontSkin() === $slug) {
            self::saveStorefrontSkin('trade');
        }
        require_once __DIR__ . '/website_api_cache.class.php';
        WebsiteApiCache::flushAll();
    }

    /** @return array<int, array<string, mixed>> */
    public static function getPagesAdmin(?string $status = null, ?string $locale = null): array
    {
        self::publishScheduledPages();
        $sql = 'SELECT * FROM website_pages WHERE 1=1';
        $params = [];
        if ($status !== null && $status !== '') {
            if ($status === 'scheduled' && db()->columnExists('website_pages', 'published_at')) {
                $sql .= " AND status = 'draft' AND published_at IS NOT NULL AND published_at > NOW()";
            } else {
                $sql .= ' AND status = ?';
                $params[] = $status;
            }
        }
        if ($locale !== null && $locale !== '') {
            $sql .= ' AND locale = ?';
            $params[] = $locale;
        }
        $sql .= ' ORDER BY sort_order ASC, title ASC';
        return db()->fetchAll($sql, $params);
    }

    public static function getPageById(int $id): ?array
    {
        $row = db()->fetchOne('SELECT * FROM website_pages WHERE id = ?', [$id]);
        return $row ?: null;
    }

    public static function getPublishedPageBySlug(string $slug, string $locale = 'de'): ?array
    {
        self::publishScheduledPages();
        if (!db()->columnExists('website_pages', 'locale')) {
            $row = db()->fetchOne(
                "SELECT * FROM website_pages WHERE slug = ? AND status = 'published'",
                [$slug]
            );
            return $row ?: null;
        }
        $row = db()->fetchOne(
            "SELECT * FROM website_pages WHERE slug = ? AND locale = ? AND status = 'published'",
            [$slug, $locale]
        );
        if (!$row) {
            $row = db()->fetchOne(
                "SELECT * FROM website_pages WHERE slug = ? AND status = 'published' ORDER BY locale ASC LIMIT 1",
                [$slug]
            );
        }
        return $row ?: null;
    }

    public static function getPageByPreviewToken(string $slug, string $token): ?array
    {
        if ($token === '' || !db()->columnExists('website_pages', 'preview_token')) {
            return null;
        }
        return db()->fetchOne(
            'SELECT * FROM website_pages WHERE slug = ? AND preview_token = ?',
            [$slug, $token]
        ) ?: null;
    }

    public static function savePage(array $data, ?int $id = null): int
    {
        $pageTypes = self::PAGE_TYPES;
        $locale = trim((string) ($data['locale'] ?? 'de')) ?: 'de';
        $status = ($data['status'] ?? '') === 'published' ? 'published' : 'draft';
        $publishedAt = trim((string) ($data['published_at'] ?? ''));
        if ($publishedAt !== '' && strtotime($publishedAt) !== false) {
            if (strtotime($publishedAt) > time()) {
                $status = 'draft';
            }
        } else {
            $publishedAt = null;
        }

        $blocks = trim((string) ($data['blocks_json'] ?? ''));
        if ($blocks !== '' && json_decode($blocks, true) === null) {
            throw new InvalidArgumentException('Blöcke-JSON ist ungültig.');
        }

        $row = [
            'title' => trim((string) ($data['title'] ?? '')),
            'slug' => self::normalizeSlug((string) ($data['slug'] ?? '')),
            'excerpt' => trim((string) ($data['excerpt'] ?? '')) ?: null,
            'content_html' => (string) ($data['content_html'] ?? ''),
            'page_type' => in_array($data['page_type'] ?? '', $pageTypes, true) ? $data['page_type'] : 'standard',
            'status' => $status,
            'meta_title' => trim((string) ($data['meta_title'] ?? '')) ?: null,
            'meta_description' => trim((string) ($data['meta_description'] ?? '')) ?: null,
            'show_contact_form' => !empty($data['show_contact_form']) ? 1 : 0,
            'sort_order' => (int) ($data['sort_order'] ?? 0),
        ];

        if (db()->columnExists('website_pages', 'locale')) {
            $row['locale'] = $locale;
            $row['featured_image'] = trim((string) ($data['featured_image'] ?? '')) ?: null;
            $row['blocks_json'] = $blocks !== '' ? $blocks : null;
            $row['og_image'] = trim((string) ($data['og_image'] ?? '')) ?: null;
            $row['canonical_url'] = trim((string) ($data['canonical_url'] ?? '')) ?: null;
            $row['published_at'] = $publishedAt;
            $row['author_id'] = isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
            if ($status === 'draft' || ($publishedAt && strtotime($publishedAt) > time())) {
                $row['preview_token'] = self::ensurePreviewToken($id);
            }
            if (db()->columnExists('website_pages', 'reference_project_id') && ($data['reference_project_id'] ?? '') !== '') {
                $row['reference_project_id'] = (int) $data['reference_project_id'];
            }
            if (db()->columnExists('website_pages', 'translation_group_id')) {
                $gid = ($data['translation_group_id'] ?? '') !== '' ? (int) $data['translation_group_id'] : null;
                if ($gid !== null && $gid > 0) {
                    $row['translation_group_id'] = $gid;
                }
            }
        }

        if ($row['title'] === '' || $row['slug'] === '') {
            throw new InvalidArgumentException('Titel und URL-Slug sind Pflicht.');
        }

        if ($id) {
            $old = self::getPageById($id);
            if ($old) {
                self::savePageRevision($id, $old);
            }
            db()->update('website_pages', $row, 'id = ?', [$id]);
            if ($status === 'published') {
                self::maybeCreateRedirectOnSlugChange($old, $row);
            }
            return $id;
        }
        $newId = (int) db()->insert('website_pages', $row);
        if ($status === 'draft' && db()->columnExists('website_pages', 'preview_token')) {
            db()->update('website_pages', ['preview_token' => bin2hex(random_bytes(16))], 'id = ?', [$newId]);
        }
        if (db()->columnExists('website_pages', 'translation_group_id')) {
            $check = self::getPageById($newId);
            if ($check && empty($check['translation_group_id'])) {
                db()->update('website_pages', ['translation_group_id' => $newId], 'id = ?', [$newId]);
            }
        }
        return $newId;
    }

    /** @param array<string,mixed>|null $old @param array<string,mixed> $new */
    private static function maybeCreateRedirectOnSlugChange(?array $old, array $new): void
    {
        if (!$old || !db()->tableExists('website_redirects')) {
            return;
        }
        $oldSlug = (string) ($old['slug'] ?? '');
        $newSlug = (string) ($new['slug'] ?? '');
        if ($oldSlug === '' || $oldSlug === $newSlug) {
            return;
        }
        $from = 'page/' . $oldSlug;
        $to = '#page/' . $newSlug;
        $ex = db()->fetchOne('SELECT id FROM website_redirects WHERE from_path = ?', [$from]);
        if (!$ex) {
            db()->insert('website_redirects', [
                'from_path' => $from,
                'to_url' => $to,
                'status_code' => 301,
                'is_active' => 1,
            ]);
        }
    }

    private static function ensurePreviewToken(?int $pageId): string
    {
        if ($pageId) {
            $row = self::getPageById($pageId);
            if (!empty($row['preview_token'])) {
                return (string) $row['preview_token'];
            }
        }
        return bin2hex(random_bytes(16));
    }

    /** @param array<string,mixed> $page */
    private static function savePageRevision(int $pageId, array $page): void
    {
        if (!db()->tableExists('website_page_revisions')) {
            return;
        }
        db()->insert('website_page_revisions', [
            'page_id' => $pageId,
            'title' => (string) ($page['title'] ?? ''),
            'excerpt' => $page['excerpt'] ?? null,
            'content_html' => $page['content_html'] ?? '',
            'blocks_json' => $page['blocks_json'] ?? null,
            'meta_title' => $page['meta_title'] ?? null,
            'meta_description' => $page['meta_description'] ?? null,
            'created_by' => isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null,
        ]);
        $cnt = db()->fetchOne('SELECT COUNT(*) AS c FROM website_page_revisions WHERE page_id = ?', [$pageId]);
        if ($cnt && (int) $cnt['c'] > 10) {
            $old = db()->fetchOne(
                'SELECT id FROM website_page_revisions WHERE page_id = ? ORDER BY created_at ASC LIMIT 1',
                [$pageId]
            );
            if ($old) {
                db()->delete('website_page_revisions', 'id = ?', [(int) $old['id']]);
            }
        }
    }

    /** @return list<array<string,mixed>> */
    public static function getPageRevisions(int $pageId): array
    {
        if (!db()->tableExists('website_page_revisions')) {
            return [];
        }
        return db()->fetchAll(
            'SELECT * FROM website_page_revisions WHERE page_id = ? ORDER BY created_at DESC LIMIT 10',
            [$pageId]
        );
    }

    public static function restoreRevision(int $revisionId): bool
    {
        if (!db()->tableExists('website_page_revisions')) {
            return false;
        }
        $rev = db()->fetchOne('SELECT * FROM website_page_revisions WHERE id = ?', [$revisionId]);
        if (!$rev) {
            return false;
        }
        $pageId = (int) $rev['page_id'];
        db()->update('website_pages', [
            'title' => $rev['title'],
            'excerpt' => $rev['excerpt'],
            'content_html' => $rev['content_html'],
            'blocks_json' => $rev['blocks_json'],
            'meta_title' => $rev['meta_title'],
            'meta_description' => $rev['meta_description'],
        ], 'id = ?', [$pageId]);
        return true;
    }

    public static function deletePage(int $id): void
    {
        db()->delete('website_pages', 'id = ?', [$id]);
        db()->update('website_menu_items', ['page_id' => null], 'page_id = ?', [$id]);
    }

    public static function normalizeSlug(string $slug): string
    {
        $slug = strtolower(trim($slug));
        $slug = preg_replace('/[^a-z0-9\-_\/]+/', '-', $slug) ?? '';
        return trim($slug, '-');
    }

    /** @return array<int, array<string, mixed>> */
    public static function getMenusAdmin(): array
    {
        return db()->fetchAll('SELECT * FROM website_menus ORDER BY id ASC');
    }

    public static function getMenuBySlug(string $slug): ?array
    {
        $row = db()->fetchOne('SELECT * FROM website_menus WHERE slug = ?', [$slug]);
        return $row ?: null;
    }

    /** @return array<int, array<string, mixed>> */
    public static function getMenuItems(int $menuId, bool $activeOnly = false): array
    {
        $sql = 'SELECT mi.*, p.slug AS page_slug, p.title AS page_title
                FROM website_menu_items mi
                LEFT JOIN website_pages p ON p.id = mi.page_id
                WHERE mi.menu_id = ?';
        if ($activeOnly) {
            $sql .= ' AND mi.is_active = 1';
        }
        $sql .= ' ORDER BY mi.sort_order ASC, mi.id ASC';
        return db()->fetchAll($sql, [$menuId]);
    }

    public static function getMenuItemById(int $id): ?array
    {
        $row = db()->fetchOne('SELECT * FROM website_menu_items WHERE id = ?', [$id]);
        return $row ?: null;
    }

    public static function saveMenuItem(array $data, ?int $id = null): int
    {
        $linkType = (string) ($data['link_type'] ?? 'url');
        $allowed = ['page', 'url', 'anchor', 'configurator', 'home', 'contact', 'shop', 'references'];
        if (!in_array($linkType, $allowed, true)) {
            $linkType = 'url';
        }

        $shopSub = trim((string) ($data['shop_path'] ?? $data['url'] ?? ''));

        $row = [
            'menu_id' => (int) ($data['menu_id'] ?? 0),
            'parent_id' => ($data['parent_id'] ?? '') !== '' ? (int) $data['parent_id'] : null,
            'label' => trim((string) ($data['label'] ?? '')),
            'link_type' => $linkType,
            'page_id' => ($data['page_id'] ?? '') !== '' ? (int) $data['page_id'] : null,
            'url' => trim((string) ($data['url'] ?? '')) ?: null,
            'anchor' => trim((string) ($data['anchor'] ?? '')) ?: null,
            'configurator_slug' => trim((string) ($data['configurator_slug'] ?? '')) ?: null,
            'sort_order' => (int) ($data['sort_order'] ?? 0),
            'is_active' => !empty($data['is_active']) ? 1 : 0,
            'open_new_tab' => !empty($data['open_new_tab']) ? 1 : 0,
        ];

        if ($linkType === 'shop') {
            $row['page_id'] = null;
            $row['url'] = $shopSub !== '' ? $shopSub : null;
        } elseif ($linkType === 'references') {
            $row['page_id'] = null;
            $row['url'] = null;
        } elseif ($linkType !== 'url') {
            $row['url'] = null;
        }
        if (db()->columnExists('website_menu_items', 'locale')) {
            $row['locale'] = trim((string) ($data['locale'] ?? ''));
        }
        if ($row['menu_id'] <= 0 || $row['label'] === '') {
            throw new InvalidArgumentException('Menü und Bezeichnung sind Pflicht.');
        }
        if ($linkType === 'shop' && !self::menuLinkTypeShopSupported()) {
            throw new InvalidArgumentException(
                'Webshop-Menüpunkt benötigt Datenbank-Update 2.46.0. Bitte CRM einmal aufrufen, damit die Migration läuft.'
            );
        }
        if ($linkType === 'references' && !self::menuLinkTypeReferencesSupported()) {
            throw new InvalidArgumentException(
                'Referenzen-Menüpunkt benötigt Datenbank-Update 2.51.0. Bitte CRM einmal aufrufen, damit die Migration läuft.'
            );
        }
        if ($id) {
            db()->update('website_menu_items', $row, 'id = ?', [$id]);
            self::flushPublicApiCache();
            return $id;
        }
        $newId = (int) db()->insert('website_menu_items', $row);
        self::flushPublicApiCache();
        return $newId;
    }

    /** @param list<int> $orderedIds */
    public static function reorderMenuItems(int $menuId, array $orderedIds): void
    {
        $sort = 10;
        foreach ($orderedIds as $itemId) {
            $itemId = (int) $itemId;
            if ($itemId <= 0) {
                continue;
            }
            db()->update('website_menu_items', ['sort_order' => $sort], 'id = ? AND menu_id = ?', [$itemId, $menuId]);
            $sort += 10;
        }
    }

    public static function deleteMenuItem(int $id): void
    {
        db()->delete('website_menu_items', 'id = ?', [$id]);
        self::flushPublicApiCache();
    }

    private static function flushPublicApiCache(): void
    {
        require_once __DIR__ . '/website_api_cache.class.php';
        WebsiteApiCache::flushAll();
    }

    public static function menuLinkTypeShopSupportedPublic(): bool
    {
        return self::menuLinkTypeEnumContains('shop');
    }

    public static function menuLinkTypeReferencesSupportedPublic(): bool
    {
        return self::menuLinkTypeEnumContains('references');
    }

    private static function menuLinkTypeShopSupported(): bool
    {
        return self::menuLinkTypeEnumContains('shop');
    }

    private static function menuLinkTypeReferencesSupported(): bool
    {
        return self::menuLinkTypeEnumContains('references');
    }

    private static function menuLinkTypeEnumContains(string $needle): bool
    {
        if (!function_exists('db') || !db()->tableExists('website_menu_items')) {
            return false;
        }
        try {
            $row = db()->fetchOne(
                "SELECT COLUMN_TYPE FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE()
                   AND TABLE_NAME = 'website_menu_items'
                   AND COLUMN_NAME = 'link_type'
                 LIMIT 1"
            );
            $type = strtolower((string) ($row['COLUMN_TYPE'] ?? ''));

            return str_contains($type, "'" . $needle . "'");
        } catch (Throwable $e) {
            return false;
        }
    }

    /** @return array<string, list<array<string, mixed>>> */
    public static function getPublicMenusArray(?string $locale = null): array
    {
        if (!db()->tableExists('website_menus')) {
            return [];
        }
        $out = [];
        foreach (db()->fetchAll('SELECT * FROM website_menus ORDER BY id') as $menu) {
            $items = [];
            foreach (self::getMenuItems((int) $menu['id'], true) as $it) {
                if ($locale !== null && $locale !== '' && db()->columnExists('website_menu_items', 'locale')) {
                    $itemLoc = (string) ($it['locale'] ?? '');
                    if ($itemLoc !== '' && $itemLoc !== $locale) {
                        continue;
                    }
                }
                $items[] = self::publicMenuItemRow($it, $locale);
            }
            $out[(string) $menu['slug']] = $items;
        }
        return $out;
    }

    /** Pfad-Präfix für öffentliche SPA-URLs (z. B. /poolshop oder leer bei Subdomain). */
    private static function publicPathPrefix(): string
    {
        $site = self::getSiteSettings();
        $base = trim((string) ($site['public_base_url'] ?? ''));
        if ($base === '') {
            return '';
        }
        $path = parse_url($base, PHP_URL_PATH);
        if (!is_string($path) || $path === '' || $path === '/') {
            return '';
        }
        $path = preg_replace('#/index\.html$#', '', $path) ?? $path;
        $path = rtrim($path, '/');
        // Kein CMS-Seitenpfad als App-Root (sonst /page/shop statt /shop)
        if (preg_match('#/page(/|$)#', $path)) {
            return '';
        }
        return $path;
    }

    /** Interne SPA-Pfade immer absolut (führender Slash). */
    private static function publicSpaPath(string $segment): string
    {
        $segment = trim($segment);
        if ($segment === '' || $segment === '/') {
            $prefix = self::publicPathPrefix();
            return $prefix !== '' ? $prefix . '/' : '/';
        }
        if ($segment[0] !== '/') {
            $segment = '/' . $segment;
        }
        $prefix = self::publicPathPrefix();
        return ($prefix !== '' ? $prefix : '') . $segment;
    }

    /** @param array<string, mixed> $it */
    private static function publicMenuItemRow(array $it, ?string $locale = null): array
    {
        $prefix = self::publicPathPrefix();
        $href = '#';
        switch ($it['link_type']) {
            case 'home':
                $href = self::publicSpaPath('/');
                break;
            case 'contact':
                $href = self::publicSpaPath('/page/kontakt');
                break;
            case 'page':
                $slug = (string) ($it['page_slug'] ?? '');
                if ($locale && !empty($it['page_id']) && db()->columnExists('website_pages', 'translation_group_id')) {
                    $page = db()->fetchOne('SELECT * FROM website_pages WHERE id = ?', [(int) $it['page_id']]);
                    if ($page) {
                        $map = self::getTranslationMapForPage($page);
                        if (!empty($map[$locale])) {
                            $slug = (string) $map[$locale];
                        }
                    }
                }
                $href = $slug !== '' ? self::publicSpaPath('/page/' . $slug) : self::publicSpaPath('/');
                break;
            case 'anchor':
                $href = '#' . ($it['anchor'] ?? '');
                break;
            case 'configurator':
                $href = self::publicSpaPath('/' . ltrim((string) ($it['configurator_slug'] ?? ''), '/'));
                break;
            case 'shop':
                $sub = trim((string) ($it['url'] ?? ''));
                $href = self::publicSpaPath('/shop' . ($sub !== '' ? '/' . ltrim($sub, '/') : ''));
                break;
            case 'references':
                $href = self::publicSpaPath('/referenzen');
                break;
            case 'url':
                $href = trim((string) ($it['url'] ?? '#'));
                if ($href !== '' && $href !== '#' && preg_match('#^(?:https?://[^/]+)?/(?:page/)?shop(?:/|$)#i', $href)) {
                    $href = preg_replace('#^https?://[^/]+#i', '', $href);
                    $href = preg_replace('#^/page/#', '/', $href);
                    if ($href[0] !== '/') {
                        $href = '/' . $href;
                    }
                    $href = self::publicSpaPath($href);
                    break;
                }
                if ($href !== '' && $href !== '#' && preg_match('#^(?:https?://[^/]+)?/(?:page/)?referenzen(?:/|$)#i', $href)) {
                    $href = self::publicSpaPath('/referenzen');
                    break;
                }
                if ($href !== '' && $href !== '#' && !preg_match('#^[a-z][a-z0-9+.-]*://#i', $href) && $href[0] !== '/') {
                    $href = self::publicSpaPath('/' . ltrim($href, '/'));
                }
                break;
        }
        return [
            'id' => (int) $it['id'],
            'label' => (string) $it['label'],
            'link_type' => (string) $it['link_type'],
            'href' => $href,
            'open_new_tab' => (bool) $it['open_new_tab'],
            'children' => [],
        ];
    }

    /** @return array<string, mixed>|null */
    public static function getPublicPageStagingArray(string $slug, string $stagingKey, string $locale = 'de'): ?array
    {
        $page = self::getPageByStagingAccess($slug, $stagingKey, $locale);
        return $page ? self::pageRowToPublic($page, true) : null;
    }

    /** @return array<string, mixed>|null */
    public static function getPublicPageArray(string $slug, string $locale = 'de'): ?array
    {
        $page = self::getPublishedPageBySlug($slug, $locale);
        return $page ? self::pageRowToPublic($page) : null;
    }

    /** @return array<string, mixed>|null */
    public static function getPublicPagePreviewArray(string $slug, string $token): ?array
    {
        $page = self::getPageByPreviewToken($slug, $token);
        return $page ? self::pageRowToPublic($page, true) : null;
    }

    /** @param array<string,mixed> $page */
    private static function pageRowToPublic(array $page, bool $isPreview = false): array
    {
        require_once __DIR__ . '/website_media.class.php';
        $content = WebsiteMedia::normalizeContentForPoolshop((string) ($page['content_html'] ?? ''));
        $content = WebsiteMedia::absolutizeContentMediaUrls($content);
        $content = self::expandSnippetsInHtml($content);
        $blocks = WebsiteBlocks::parseJson($page['blocks_json'] ?? null);
        $blocksHtml = WebsiteBlocks::blocksToHtml($blocks, (string) ($page['locale'] ?? 'de'));
        if ($blocksHtml !== '') {
            $content = $blocksHtml . $content;
        }

        if (($page['page_type'] ?? '') === 'reference') {
            $content = self::sanitizeReferenceContentHtml($content);
        }

        $faqSchema = [];
        foreach ($blocks as $b) {
            if (($b['type'] ?? '') !== 'faq' || !is_array($b['items'] ?? null)) {
                continue;
            }
            foreach ($b['items'] as $it) {
                if (!is_array($it)) {
                    continue;
                }
                $q = trim((string) ($it['q'] ?? ''));
                if ($q === '') {
                    continue;
                }
                $faqSchema[] = [
                    'q' => $q,
                    'a' => trim(strip_tags((string) ($it['a'] ?? ''))),
                ];
            }
        }

        $galleryImages = [];
        if (!empty($page['reference_project_id']) && db()->tableExists('projects')) {
            $projCols = 'id';
            if (db()->columnExists('projects', 'featured_image')) {
                $projCols .= ', featured_image';
            }
            if (db()->columnExists('projects', 'reference_images_json')) {
                $projCols .= ', reference_images_json';
            }
            $proj = db()->fetchOne(
                'SELECT ' . $projCols . ' FROM projects WHERE id = ?',
                [(int) $page['reference_project_id']]
            );
            if ($proj) {
                $galleryImages = self::projectReferenceImages($proj);
            }
        }
        if ($galleryImages === [] && !empty($page['featured_image'])) {
            $galleryImages = [(string) $page['featured_image']];
        }
        $galleryImages = WebsiteMedia::absolutePoolshopUrls($galleryImages);
        $featuredAbs = WebsiteMedia::absolutePoolshopUrl((string) ($page['featured_image'] ?? ''));

        $referenceMeta = [];
        $projectPayload = null;
        if (($page['page_type'] ?? '') === 'reference' && db()->tableExists('projects')) {
            $projRow = null;
            if (!empty($page['reference_project_id'])) {
                $projSelect = 'p.id, p.name, p.description, p.project_number';
                foreach (['project_address', 'start_date', 'end_date', 'status', 'budget', 'planned_hours'] as $col) {
                    if (db()->columnExists('projects', $col)) {
                        $projSelect .= ', p.' . $col;
                    }
                }
                $projRow = db()->fetchOne(
                    'SELECT ' . $projSelect . ' FROM projects p WHERE p.id = ?',
                    [(int) $page['reference_project_id']]
                );
            }
            if ($projRow) {
                $referenceMeta = self::buildReferenceProjectMetaRows($projRow);
                $projectPayload = [
                    'id' => (int) $projRow['id'],
                    'number' => (string) ($projRow['project_number'] ?? ''),
                    'address' => (string) ($projRow['project_address'] ?? ''),
                    'start_date' => (string) ($projRow['start_date'] ?? ''),
                    'end_date' => (string) ($projRow['end_date'] ?? ''),
                    'description' => trim(strip_tags((string) ($projRow['description'] ?? ''))),
                    'budget' => isset($projRow['budget']) ? (float) $projRow['budget'] : 0,
                    'planned_hours' => isset($projRow['planned_hours']) ? (float) $projRow['planned_hours'] : 0,
                ];
            }
        }

        return [
            'id' => (int) $page['id'],
            'title' => (string) $page['title'],
            'slug' => (string) $page['slug'],
            'locale' => (string) ($page['locale'] ?? 'de'),
            'excerpt' => (string) ($page['excerpt'] ?? ''),
            'content_html' => $content,
            'page_type' => (string) $page['page_type'],
            'show_contact_form' => (bool) $page['show_contact_form'],
            'meta_title' => (string) ($page['meta_title'] ?? ''),
            'meta_description' => (string) ($page['meta_description'] ?? ''),
            'featured_image' => $featuredAbs,
            'gallery_images' => $galleryImages,
            'og_image' => WebsiteMedia::absolutePoolshopUrl((string) ($page['og_image'] ?? $page['featured_image'] ?? '')),
            'canonical_url' => (string) ($page['canonical_url'] ?? ''),
            'blocks' => $blocks,
            'is_preview' => $isPreview,
            'translations' => self::getTranslationMapForPage($page),
            'faq_schema' => $faqSchema,
            'published_at' => (string) ($page['published_at'] ?? ''),
            'reference_meta' => $referenceMeta,
            'project' => $projectPayload,
        ];
    }

    public static function expandSnippetsInHtml(string $html): string
    {
        if ($html === '' || !db()->tableExists('website_snippets')) {
            return $html;
        }
        return (string) preg_replace_callback(
            '/\[\[snippet:([a-z0-9\-]+)\]\]/i',
            static function ($m) {
                $sn = WebsiteCms::getSnippetBySlug($m[1]);
                return $sn ? (string) ($sn['content_html'] ?? '') : '';
            },
            $html
        );
    }

    /** @return list<array<string, mixed>> */
    public static function getPublishedPagesIndex(?string $locale = null): array
    {
        if (!db()->tableExists('website_pages')) {
            return [];
        }
        self::publishScheduledPages();
        $sql = "SELECT id, title, slug, page_type, excerpt, locale, featured_image, published_at
                FROM website_pages WHERE status = 'published'";
        $params = [];
        if ($locale !== null && $locale !== '' && db()->columnExists('website_pages', 'locale')) {
            $sql .= ' AND locale = ?';
            $params[] = $locale;
        }
        $sql .= ' ORDER BY sort_order, title';
        $rows = db()->fetchAll($sql, $params);
        $out = [];
        foreach ($rows as $r) {
            $out[] = [
                'id' => (int) $r['id'],
                'title' => (string) $r['title'],
                'slug' => (string) $r['slug'],
                'page_type' => (string) $r['page_type'],
                'excerpt' => (string) ($r['excerpt'] ?? ''),
                'locale' => (string) ($r['locale'] ?? 'de'),
                'featured_image' => (string) ($r['featured_image'] ?? ''),
            ];
        }
        return $out;
    }

    /** @return list<array<string,mixed>> */
    public static function getNewsPages(int $limit = 12, string $locale = 'de'): array
    {
        if (!db()->tableExists('website_pages')) {
            return [];
        }
        $sql = "SELECT id, title, slug, excerpt, featured_image, published_at, created_at
                FROM website_pages WHERE status = 'published' AND page_type = 'news'";
        $params = [];
        if (db()->columnExists('website_pages', 'locale')) {
            $sql .= ' AND locale = ?';
            $params[] = $locale;
        }
        $sql .= ' ORDER BY COALESCE(published_at, created_at) DESC LIMIT ' . max(1, min(50, $limit));
        $rows = db()->fetchAll($sql, $params);
        require_once __DIR__ . '/website_media.class.php';
        foreach ($rows as &$row) {
            $row['featured_image'] = WebsiteMedia::absolutePoolshopUrl((string) ($row['featured_image'] ?? ''));
        }
        unset($row);
        return $rows;
    }

    /** @return list<array<string,string>> */
    public static function getPublicReferences(int $limit = 6, string $locale = 'de'): array
    {
        require_once __DIR__ . '/website_media.class.php';
        $max = max(1, min(48, $limit));
        $ordered = [];
        $seen = [];

        if (Settings::get('website_references_from_projects', '0') === '1' && db()->tableExists('projects')) {
            require_once __DIR__ . '/../projects/project.class.php';
            $hasRefFlag = db()->columnExists('projects', 'is_reference');
            $selectExtra = '';
            foreach (['featured_image', 'reference_images_json', 'project_address', 'start_date', 'end_date', 'status'] as $col) {
                if (db()->columnExists('projects', $col)) {
                    $selectExtra .= ', p.' . $col;
                }
            }
            $where = $hasRefFlag
                ? "p.is_reference = 1 AND p.status <> 'cancelled'"
                : "p.status = 'completed'";
            $rows = db()->fetchAll(
                "SELECT p.id, p.name, p.description, p.project_number{$selectExtra}
                 FROM projects p
                 WHERE {$where}
                 ORDER BY p.end_date DESC, p.id DESC LIMIT {$max}"
            );
            foreach ($rows as $r) {
                $slug = self::normalizeSlug('referenz-' . (string) $r['project_number']);
                $images = Project::referenceImages($r);
                $excerpt = mb_substr(strip_tags((string) ($r['description'] ?? '')), 0, 220);
                if ($excerpt === '' && !empty($r['project_address'])) {
                    $excerpt = mb_substr(strip_tags((string) $r['project_address']), 0, 120);
                }
                $entry = self::normalizeReferenceForPoolshop([
                    'title' => (string) $r['name'],
                    'excerpt' => $excerpt,
                    'slug' => $slug,
                    'image' => $images[0] ?? '',
                    'featured_image' => $images[0] ?? '',
                    'images' => $images,
                    'project_id' => (int) $r['id'],
                    'project_number' => (string) $r['project_number'],
                    'project_address' => (string) ($r['project_address'] ?? ''),
                    'start_date' => (string) ($r['start_date'] ?? ''),
                    'end_date' => (string) ($r['end_date'] ?? ''),
                    'source' => 'project',
                ]);
                $ordered[] = $entry;
                $seen[$slug] = true;
            }
        }

        if (db()->tableExists('website_pages')) {
            $sql = "SELECT title, excerpt, slug, featured_image, locale
                    FROM website_pages
                    WHERE status = 'published' AND page_type = 'reference'";
            $params = [];
            if (db()->columnExists('website_pages', 'locale')) {
                $sql .= ' AND locale = ?';
                $params[] = $locale;
            }
            $sql .= ' ORDER BY sort_order, title LIMIT ' . $max;
            foreach (db()->fetchAll($sql, $params) as $r) {
                $slug = (string) $r['slug'];
                if (isset($seen[$slug])) {
                    continue;
                }
                $entry = [
                    'title' => (string) $r['title'],
                    'excerpt' => (string) ($r['excerpt'] ?? ''),
                    'slug' => $slug,
                    'image' => (string) ($r['featured_image'] ?? ''),
                    'featured_image' => (string) ($r['featured_image'] ?? ''),
                    'images' => (string) ($r['featured_image'] ?? '') !== '' ? [(string) $r['featured_image']] : [],
                    'source' => 'cms',
                ];
                if (!self::isUsableReferenceEntry($entry)) {
                    continue;
                }
                $ordered[] = self::normalizeReferenceForPoolshop($entry);
                $seen[$slug] = true;
            }
        }

        return array_slice($ordered, 0, $max);
    }

    /** @param array<string,mixed> $entry */
    private static function isUsableReferenceEntry(array $entry): bool
    {
        $slug = (string) ($entry['slug'] ?? '');
        if ($slug === '' || in_array($slug, ['anchor', 'konfiguratoren'], true)) {
            return false;
        }
        $title = trim((string) ($entry['title'] ?? ''));
        $img = trim((string) ($entry['image'] ?? $entry['featured_image'] ?? ''));
        $excerpt = trim(strip_tags((string) ($entry['excerpt'] ?? '')));
        if ($title === '' && $img === '' && $excerpt === '') {
            return false;
        }

        return $title !== '';
    }

    /** @param array<string,mixed> $ref */
    public static function normalizeReferenceForPoolshop(array $ref): array
    {
        require_once __DIR__ . '/website_media.class.php';
        $images = [];
        if (!empty($ref['images']) && is_array($ref['images'])) {
            $images = WebsiteMedia::absolutePoolshopUrls($ref['images']);
        }
        if ($images === []) {
            $single = WebsiteMedia::absolutePoolshopUrl((string) ($ref['image'] ?? $ref['featured_image'] ?? ''));
            if ($single !== '') {
                $images = [$single];
            }
        }
        $ref['images'] = $images;
        $ref['image'] = $images[0] ?? '';
        $ref['featured_image'] = $ref['image'];
        if (!empty($ref['slug'])) {
            $ref['href'] = '/page/' . (string) $ref['slug'];
        }

        return $ref;
    }

    /** @return list<string> */
    private static function splitReferenceDescriptionParagraphs(string $text): array
    {
        $text = trim(str_replace("\r\n", "\n", $text));
        if ($text === '') {
            return [];
        }

        $blocks = preg_split('/\n\s*\n/u', $text) ?: [];
        $blocks = array_values(array_filter(array_map('trim', $blocks), static fn ($b) => $b !== ''));
        if ($blocks === []) {
            $blocks = [$text];
        }

        $paragraphs = [];
        foreach ($blocks as $block) {
            $block = trim(preg_replace('/[ \t]+/u', ' ', str_replace("\n", ' ', $block)) ?? '');
            if ($block === '') {
                continue;
            }

            if (mb_strlen($block) <= 240 && !preg_match('/[.!?…]/u', $block)) {
                $paragraphs[] = $block;
                continue;
            }

            $sentences = preg_split('/(?<=[.!?…])\s+(?=[A-ZÄÖÜ„"(«\-0-9])/u', $block) ?: [];
            $sentences = array_values(array_filter(array_map('trim', $sentences), static fn ($s) => $s !== ''));
            if (count($sentences) <= 1) {
                $paragraphs[] = $block;
                continue;
            }

            $chunk = '';
            foreach ($sentences as $i => $sentence) {
                $chunk = $chunk === '' ? $sentence : $chunk . ' ' . $sentence;
                if (mb_strlen($chunk) >= 220 || (($i + 1) % 2 === 0)) {
                    $paragraphs[] = $chunk;
                    $chunk = '';
                }
            }
            if ($chunk !== '') {
                $paragraphs[] = $chunk;
            }
        }

        return $paragraphs;
    }

    /** Fließtext aus Projektbeschreibung in strukturiertes HTML (Absätze, Listen, Zwischenüberschriften). */
    public static function formatReferenceDescriptionHtml(string $text): string
    {
        $text = trim(strip_tags($text));
        if ($text === '') {
            return '';
        }

        if (preg_match('/^(\s*[-*•#]|\s*\d+[.)])/m', $text)) {
            return self::formatReferenceDescriptionStructuredHtml($text);
        }

        $html = '';
        foreach (self::splitReferenceDescriptionParagraphs($text) as $para) {
            $html .= '<p>' . htmlspecialchars($para, ENT_QUOTES, 'UTF-8') . '</p>';
        }

        return $html;
    }

    private static function formatReferenceDescriptionStructuredHtml(string $text): string
    {
        $lines = preg_split('/\R/', $text) ?: [];
        $html = '';
        $buffer = [];
        $listItems = [];
        $listType = null;

        $flushParagraph = static function () use (&$buffer, &$html): void {
            if ($buffer === []) {
                return;
            }
            foreach (WebsiteCms::splitReferenceDescriptionParagraphs(implode("\n", $buffer)) as $para) {
                $html .= '<p>' . htmlspecialchars($para, ENT_QUOTES, 'UTF-8') . '</p>';
            }
            $buffer = [];
        };

        $flushList = static function () use (&$listItems, &$listType, &$html): void {
            if ($listItems === []) {
                return;
            }
            $tag = $listType === 'ol' ? 'ol' : 'ul';
            $html .= '<' . $tag . ' class="pl-ref-detail__list">';
            foreach ($listItems as $item) {
                $html .= '<li>' . htmlspecialchars($item, ENT_QUOTES, 'UTF-8') . '</li>';
            }
            $html .= '</' . $tag . '>';
            $listItems = [];
            $listType = null;
        };

        foreach ($lines as $line) {
            $line = trim((string) $line);
            if ($line === '') {
                $flushList();
                $flushParagraph();
                continue;
            }
            if (preg_match('/^#{1,3}\s+(.+)$/', $line, $m)) {
                $flushList();
                $flushParagraph();
                $html .= '<h3 class="pl-ref-detail__subhead">' . htmlspecialchars($m[1], ENT_QUOTES, 'UTF-8') . '</h3>';
                continue;
            }
            if (preg_match('/^[-*•–—]\s+(.+)$/', $line, $m)) {
                $flushParagraph();
                if ($listType === 'ol') {
                    $flushList();
                }
                $listType = 'ul';
                $listItems[] = $m[1];
                continue;
            }
            if (preg_match('/^\d+[.)]\s+(.+)$/', $line, $m)) {
                $flushParagraph();
                if ($listType === 'ul') {
                    $flushList();
                }
                $listType = 'ol';
                $listItems[] = $m[1];
                continue;
            }
            $flushList();
            $buffer[] = $line;
        }

        $flushList();
        $flushParagraph();

        return $html;
    }

    /** @return list<array{label:string,value:string}> */
    private static function buildReferenceProjectMetaRows(array $row): array
    {
        $metaRows = [];
        $statusLabels = [
            'planning' => 'Planung',
            'active' => 'Aktiv',
            'on_hold' => 'Pausiert',
            'completed' => 'Abgeschlossen',
            'cancelled' => 'Abgebrochen',
        ];

        if (!empty($row['project_address'])) {
            $metaRows[] = [
                'label' => 'Standort',
                'value' => trim(strip_tags((string) $row['project_address'])),
            ];
        }

        $startFormatted = !empty($row['start_date']) ? date('d.m.Y', strtotime((string) $row['start_date'])) : '';
        $endFormatted = !empty($row['end_date']) ? date('d.m.Y', strtotime((string) $row['end_date'])) : '';
        if ($startFormatted !== '' && $endFormatted !== '') {
            $metaRows[] = ['label' => 'Zeitraum', 'value' => $startFormatted . ' – ' . $endFormatted];
            $startTs = strtotime((string) $row['start_date']);
            $endTs = strtotime((string) $row['end_date']);
            if ($startTs && $endTs && $endTs >= $startTs) {
                $days = (int) round(($endTs - $startTs) / 86400);
                $duration = '';
                if ($days >= 60) {
                    $duration = max(1, (int) round($days / 30)) . ' Monate';
                } elseif ($days >= 14) {
                    $duration = max(1, (int) round($days / 7)) . ' Wochen';
                } elseif ($days > 0) {
                    $duration = $days . ' Tage';
                }
                if ($duration !== '') {
                    $metaRows[] = ['label' => 'Projektdauer', 'value' => $duration];
                }
            }
        } elseif ($startFormatted !== '') {
            $metaRows[] = ['label' => 'Projektstart', 'value' => $startFormatted];
        } elseif ($endFormatted !== '') {
            $metaRows[] = ['label' => 'Fertigstellung', 'value' => $endFormatted];
        }

        if (isset($row['planned_hours']) && (float) $row['planned_hours'] > 0) {
            $metaRows[] = [
                'label' => 'Planungsumfang',
                'value' => number_format((float) $row['planned_hours'], 0, ',', '.') . ' Stunden',
            ];
        }

        if (isset($row['budget']) && (float) $row['budget'] > 0) {
            $metaRows[] = [
                'label' => 'Budget',
                'value' => number_format((float) $row['budget'], 0, ',', '.') . ' €',
            ];
        }

        if (!empty($row['status'])) {
            $metaRows[] = [
                'label' => 'Status',
                'value' => $statusLabels[(string) $row['status']] ?? (string) $row['status'],
            ];
        }

        if (!empty($row['project_number'])) {
            $metaRows[] = ['label' => 'Projekt-Nr.', 'value' => (string) $row['project_number']];
        }

        return $metaRows;
    }

    private static function stripAddressFromReferenceDescription(string $description, string $address): string
    {
        $description = trim($description);
        $address = trim(strip_tags($address));
        if ($description === '' || $address === '') {
            return $description;
        }

        $description = preg_replace('/' . preg_quote($address, '/') . '/iu', '', $description) ?? $description;
        $lines = preg_split('/\R/', $description) ?: [];
        $kept = [];
        foreach ($lines as $line) {
            $line = trim((string) $line);
            if ($line === '') {
                $kept[] = '';
                continue;
            }
            if (mb_strtolower($line) === mb_strtolower($address)) {
                continue;
            }
            if (mb_strlen($line) <= 120 && mb_stripos($address, $line) !== false) {
                continue;
            }
            if (mb_strlen($line) <= 120 && mb_stripos($line, $address) !== false) {
                continue;
            }
            $kept[] = $line;
        }

        $description = trim(preg_replace('/\R{2,}/', "\n\n", implode("\n", $kept)) ?? '');

        return preg_replace('/\s{2,}/u', ' ', $description) ?? $description;
    }

    /** Entfernt Galerie-/Block-Markup aus Referenz-HTML (Bilder werden separat angezeigt). */
    public static function sanitizeReferenceContentHtml(string $html): string
    {
        if ($html === '') {
            return '';
        }
        $html = preg_replace('#<div class="pl-ref-gallery[^"]*">.*?</div>#is', '', $html) ?? $html;
        $html = preg_replace('#<figure[^>]*>.*?</figure>#is', '', $html) ?? $html;
        $plain = trim(strip_tags($html));
        if ($plain === '') {
            return '';
        }

        return self::formatReferenceDescriptionHtml($plain);
    }

    /** @return array<string,mixed>|null */
    public static function getPublicReferenceProjectPageArray(string $slug, string $locale = 'de'): ?array
    {
        if (strpos($slug, 'referenz-') !== 0 || !db()->tableExists('projects')) {
            return null;
        }
        require_once __DIR__ . '/../projects/project.class.php';
        require_once __DIR__ . '/website_media.class.php';

        $projectNumber = substr($slug, strlen('referenz-'));
        if ($projectNumber === '') {
            return null;
        }

        $hasRefFlag = db()->columnExists('projects', 'is_reference');
        $selectExtra = '';
        foreach (['featured_image', 'reference_images_json', 'project_address', 'start_date', 'end_date', 'status', 'budget', 'planned_hours'] as $col) {
            if (db()->columnExists('projects', $col)) {
                $selectExtra .= ', p.' . $col;
            }
        }
        $where = $hasRefFlag
            ? 'p.is_reference = 1 AND p.status <> \'cancelled\''
            : 'p.status = \'completed\'';
        $row = db()->fetchOne(
            "SELECT p.id, p.name, p.description, p.project_number{$selectExtra}
             FROM projects p
             WHERE {$where} AND p.project_number = ?
             LIMIT 1",
            [$projectNumber]
        );
        if (!$row) {
            return null;
        }

        $images = WebsiteMedia::absolutePoolshopUrls(Project::referenceImages($row));
        $address = trim(strip_tags((string) ($row['project_address'] ?? '')));
        $description = self::stripAddressFromReferenceDescription(
            trim(strip_tags((string) ($row['description'] ?? ''))),
            $address
        );
        $excerpt = mb_substr($description, 0, 220);

        $metaRows = self::buildReferenceProjectMetaRows($row);

        $contentHtml = self::formatReferenceDescriptionHtml($description);

        return [
            'id' => 0,
            'title' => (string) $row['name'],
            'slug' => $slug,
            'locale' => $locale,
            'excerpt' => $excerpt,
            'content_html' => $contentHtml,
            'page_type' => 'reference',
            'show_contact_form' => false,
            'meta_title' => (string) $row['name'],
            'meta_description' => $excerpt,
            'featured_image' => $images[0] ?? '',
            'gallery_images' => $images,
            'og_image' => $images[0] ?? '',
            'canonical_url' => '',
            'blocks' => [],
            'is_preview' => false,
            'translations' => null,
            'faq_schema' => [],
            'published_at' => (string) ($row['end_date'] ?? ''),
            'reference_meta' => $metaRows,
            'project' => [
                'id' => (int) $row['id'],
                'number' => (string) $row['project_number'],
                'address' => (string) ($row['project_address'] ?? ''),
                'start_date' => (string) ($row['start_date'] ?? ''),
                'end_date' => (string) ($row['end_date'] ?? ''),
                'description' => $description,
                'budget' => isset($row['budget']) ? (float) $row['budget'] : 0,
                'planned_hours' => isset($row['planned_hours']) ? (float) $row['planned_hours'] : 0,
            ],
        ];
    }

    /** @param array<string,mixed> $project */
    public static function projectReferenceImages(array $project): array
    {
        require_once __DIR__ . '/../projects/project.class.php';
        return Project::referenceImages($project);
    }

    public static function syncReferencePagesFromProjects(): int
    {
        if (!db()->tableExists('projects') || !db()->tableExists('website_pages')) {
            return 0;
        }
        require_once __DIR__ . '/../projects/project.class.php';
        $hasRefFlag = db()->columnExists('projects', 'is_reference');
        $selectExtra = db()->columnExists('projects', 'featured_image') ? ', p.featured_image' : '';
        if (db()->columnExists('projects', 'reference_images_json')) {
            $selectExtra .= ', p.reference_images_json';
        }
        if (db()->columnExists('projects', 'project_address')) {
            $selectExtra .= ', p.project_address';
        }
        $where = $hasRefFlag
            ? "p.is_reference = 1 AND p.status <> 'cancelled'"
            : "p.status = 'completed'";
        $rows = db()->fetchAll(
            "SELECT p.id, p.name, p.description, p.project_number{$selectExtra}
             FROM projects p
             WHERE {$where}
             ORDER BY p.end_date DESC, p.id DESC LIMIT 50"
        );
        $count = 0;
        foreach ($rows as $p) {
            $slug = self::normalizeSlug('referenz-' . (string) $p['project_number']);
            $ex = db()->fetchOne('SELECT id FROM website_pages WHERE slug = ?', [$slug]);
            $images = Project::referenceImages($p);
            $descPlain = trim(strip_tags((string) ($p['description'] ?? '')));
            $address = trim(strip_tags((string) ($p['project_address'] ?? '')));
            $descPlain = self::stripAddressFromReferenceDescription($descPlain, $address);
            $data = [
                'title' => (string) $p['name'],
                'slug' => $slug,
                'excerpt' => mb_substr($descPlain, 0, 300),
                'content_html' => self::formatReferenceDescriptionHtml($descPlain),
                'page_type' => 'reference',
                'status' => 'published',
            ];
            if (db()->columnExists('website_pages', 'reference_project_id')) {
                $data['reference_project_id'] = (int) $p['id'];
            }
            if ($images !== []) {
                $data['featured_image'] = $images[0];
            }
            if ($ex) {
                db()->update('website_pages', $data, 'id = ?', [(int) $ex['id']]);
            } else {
                db()->insert('website_pages', $data);
            }
            $count++;
        }
        return $count;
    }

    /** @return list<array<string,mixed>> */
    public static function getSnippetsAdmin(): array
    {
        if (!db()->tableExists('website_snippets')) {
            return [];
        }
        return db()->fetchAll('SELECT * FROM website_snippets ORDER BY title ASC');
    }

    public static function getSnippetBySlug(string $slug): ?array
    {
        if (!db()->tableExists('website_snippets')) {
            return null;
        }
        return db()->fetchOne('SELECT * FROM website_snippets WHERE slug = ?', [$slug]) ?: null;
    }

    public static function saveSnippet(array $data, ?int $id = null): int
    {
        $row = [
            'slug' => self::normalizeSlug((string) ($data['slug'] ?? '')),
            'title' => trim((string) ($data['title'] ?? '')),
            'content_html' => (string) ($data['content_html'] ?? ''),
        ];
        if ($row['slug'] === '' || $row['title'] === '') {
            throw new InvalidArgumentException('Slug und Titel sind Pflicht.');
        }
        if ($id) {
            db()->update('website_snippets', $row, 'id = ?', [$id]);
            return $id;
        }
        return (int) db()->insert('website_snippets', $row);
    }

    public static function deleteSnippet(int $id): void
    {
        db()->delete('website_snippets', 'id = ?', [$id]);
    }

    /** @return list<array<string,mixed>> */
    public static function getRedirectsAdmin(): array
    {
        if (!db()->tableExists('website_redirects')) {
            return [];
        }
        return db()->fetchAll('SELECT * FROM website_redirects ORDER BY from_path ASC');
    }

    public static function saveRedirect(array $data, ?int $id = null): int
    {
        $row = [
            'from_path' => trim((string) ($data['from_path'] ?? ''), '/'),
            'to_url' => trim((string) ($data['to_url'] ?? '')),
            'status_code' => (int) ($data['status_code'] ?? 301),
            'is_active' => !empty($data['is_active']) ? 1 : 0,
        ];
        if ($row['from_path'] === '' || $row['to_url'] === '') {
            throw new InvalidArgumentException('Von-Pfad und Ziel-URL sind Pflicht.');
        }
        if ($id) {
            db()->update('website_redirects', $row, 'id = ?', [$id]);
            return $id;
        }
        return (int) db()->insert('website_redirects', $row);
    }

    public static function deleteRedirect(int $id): void
    {
        db()->delete('website_redirects', 'id = ?', [$id]);
    }

    public static function resolveRedirect(string $path): ?array
    {
        if (!db()->tableExists('website_redirects')) {
            return null;
        }
        $path = trim($path, '/');
        $row = db()->fetchOne(
            'SELECT * FROM website_redirects WHERE from_path = ? AND is_active = 1',
            [$path]
        );
        return $row ?: null;
    }

    /** @return list<array<string,mixed>> */
    public static function getFormsAdmin(): array
    {
        if (!db()->tableExists('website_forms')) {
            return [];
        }
        return db()->fetchAll('SELECT * FROM website_forms ORDER BY title ASC');
    }

    public static function getFormBySlug(string $slug): ?array
    {
        if (!db()->tableExists('website_forms')) {
            return null;
        }
        return db()->fetchOne("SELECT * FROM website_forms WHERE slug = ? AND is_active = 1", [$slug]) ?: null;
    }

    public static function saveForm(array $data, ?int $id = null): int
    {
        $fields = (string) ($data['fields_json'] ?? '[]');
        if (json_decode($fields, true) === null) {
            throw new InvalidArgumentException('Felder-JSON ungültig.');
        }
        $row = [
            'slug' => self::normalizeSlug((string) ($data['slug'] ?? '')),
            'title' => trim((string) ($data['title'] ?? '')),
            'fields_json' => $fields,
            'success_message' => trim((string) ($data['success_message'] ?? '')) ?: null,
            'notify_email' => trim((string) ($data['notify_email'] ?? '')) ?: null,
            'create_customer' => !empty($data['create_customer']) ? 1 : 0,
            'is_active' => !empty($data['is_active']) ? 1 : 0,
        ];
        if (db()->columnExists('website_forms', 'create_task')) {
            $row['create_task'] = !empty($data['create_task']) ? 1 : 0;
            $row['send_customer_confirm'] = !empty($data['send_customer_confirm']) ? 1 : 0;
            $row['task_assign_user_id'] = ($data['task_assign_user_id'] ?? '') !== '' ? (int) $data['task_assign_user_id'] : null;
            $row['confirm_email_subject'] = trim((string) ($data['confirm_email_subject'] ?? '')) ?: null;
            $row['confirm_email_body'] = trim((string) ($data['confirm_email_body'] ?? '')) ?: null;
        }
        if ($row['slug'] === '' || $row['title'] === '') {
            throw new InvalidArgumentException('Slug und Titel sind Pflicht.');
        }
        if ($id) {
            db()->update('website_forms', $row, 'id = ?', [$id]);
            return $id;
        }
        return (int) db()->insert('website_forms', $row);
    }

    /** @param array<string,string> $fields */
    public static function submitForm(string $slug, array $fields, ?string $ip = null): array
    {
        $form = self::getFormBySlug($slug);
        if (!$form) {
            return ['ok' => false, 'message' => 'Formular nicht gefunden.'];
        }
        $schema = json_decode((string) $form['fields_json'], true);
        if (!is_array($schema)) {
            return ['ok' => false, 'message' => 'Formular-Konfiguration fehlerhaft.'];
        }
        $clean = [];
        foreach ($schema as $f) {
            if (!is_array($f)) {
                continue;
            }
            $name = (string) ($f['name'] ?? '');
            if ($name === '') {
                continue;
            }
            $val = trim((string) ($fields[$name] ?? ''));
            if (!empty($f['required']) && $val === '') {
                return ['ok' => false, 'message' => 'Bitte Feld „' . ($f['label'] ?? $name) . '“ ausfüllen.'];
            }
            $clean[$name] = $val;
        }

        $customerId = null;
        if (!empty($form['create_customer'])) {
            require_once __DIR__ . '/../customers/customer.class.php';
            $email = $clean['email'] ?? '';
            $name = $clean['name'] ?? '';
            $parts = preg_split('/\s+/', $name, 2);
            $cust = [
                'email' => $email,
                'first_name' => $parts[0] ?? $name,
                'last_name' => $parts[1] ?? '-',
                'phone' => $clean['phone'] ?? null,
                'status' => 'prospect',
            ];
            if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $row = db()->fetchOne('SELECT id FROM customers WHERE LOWER(email) = LOWER(?)', [$email]);
                if ($row) {
                    $customerId = (int) $row['id'];
                    Customer::addNote($customerId, 'Website-Kontakt: ' . json_encode($clean, JSON_UNESCAPED_UNICODE), null);
                } else {
                    $res = Customer::create($cust);
                    if (!empty($res['customer_id'])) {
                        $customerId = (int) $res['customer_id'];
                        Customer::addNote($customerId, 'Kontaktformular: ' . json_encode($clean, JSON_UNESCAPED_UNICODE), null);
                    }
                }
            }
        }

        $submissionId = null;
        if (db()->tableExists('website_form_submissions')) {
            $submissionId = (int) db()->insert('website_form_submissions', [
                'form_id' => (int) $form['id'],
                'data_json' => json_encode($clean, JSON_UNESCAPED_UNICODE),
                'customer_id' => $customerId,
                'ip_address' => $ip,
            ]);
        }

        $taskId = null;
        if (db()->tableExists('crm_tasks')) {
            require_once __DIR__ . '/../crm_tasks/crm_task.class.php';
            $taskId = CrmTask::createFromWebsiteForm($form, $clean, $customerId, $submissionId);
            if ($taskId && $submissionId && db()->columnExists('website_form_submissions', 'task_id')) {
                db()->update('website_form_submissions', ['task_id' => $taskId], 'id = ?', [$submissionId]);
            }
        }

        WebsiteFormMailer::sendNotification($form, $clean, $customerId);
        WebsiteFormMailer::sendCustomerConfirmation($form, $clean);

        WebsiteAnalytics::track('form_submit', null, $slug, null, $ip);

        return [
            'ok' => true,
            'message' => (string) ($form['success_message'] ?? 'Vielen Dank!'),
            'customer_id' => $customerId,
            'task_id' => $taskId,
        ];
    }

    /** @return list<array<string,mixed>> */
    public static function search(string $q, int $limit = 30): array
    {
        $q = trim($q);
        if ($q === '') {
            return [];
        }
        $like = '%' . $q . '%';
        $out = [];
        if (db()->tableExists('website_pages')) {
            foreach (db()->fetchAll(
                'SELECT id, title, slug, page_type FROM website_pages WHERE title LIKE ? OR slug LIKE ? OR excerpt LIKE ? LIMIT ' . max(1, min(50, $limit)),
                [$like, $like, $like]
            ) as $r) {
                $out[] = ['type' => 'page', 'title' => $r['title'], 'url' => 'page_form.php?id=' . $r['id'], 'meta' => $r['slug']];
            }
        }
        if (db()->tableExists('website_snippets')) {
            foreach (db()->fetchAll(
                'SELECT id, title, slug FROM website_snippets WHERE title LIKE ? OR slug LIKE ? LIMIT 10',
                [$like, $like]
            ) as $r) {
                $out[] = ['type' => 'snippet', 'title' => $r['title'], 'url' => 'snippets.php?id=' . $r['id'], 'meta' => $r['slug']];
            }
        }
        if (db()->tableExists('website_media')) {
            foreach (db()->fetchAll(
                'SELECT id, title, original_name FROM website_media WHERE title LIKE ? OR original_name LIKE ? LIMIT 10',
                [$like, $like]
            ) as $r) {
                $out[] = ['type' => 'media', 'title' => $r['title'] ?: $r['original_name'], 'url' => 'media.php', 'meta' => 'Medien'];
            }
        }
        return $out;
    }

    /** @return array<string,mixed> */
    public static function getPublicCmsBundle(?string $locale = null, ?string $homepageVariant = null): array
    {
        require_once __DIR__ . '/../pool_shop/pool_shop_i18n.class.php';
        $site = self::getSiteSettings();
        $loc = $locale ?: ($site['default_locale'] ?? 'de');
        $sections = self::resolveHomepageSections($site, $homepageVariant);
        require_once __DIR__ . '/website_media.class.php';
        $site['media_base_url'] = WebsiteMedia::crmPublicBaseUrl();
        if (!empty($site['logo_url'])) {
            $site['logo_url'] = WebsiteMedia::absolutePoolshopUrl((string) $site['logo_url']);
        }
        $site['storefront'] = self::getStorefrontPublicPayload();
        return [
            'site' => $site,
            'menus' => self::getPublicMenusNested($loc),
            'pages' => self::getPublishedPagesIndex($loc),
            'news' => self::getNewsPages(12, $loc),
            'references' => self::getPublicReferences(6, $loc),
            'redirects' => self::getPublicRedirectsMap(),
            'forms' => self::getPublicFormsIndex(),
            'ui_strings' => PoolShopI18n::uiStrings($loc),
            'homepage' => [
                'mode' => $site['homepage_mode'] ?? 'landing',
                'page_slug' => $site['homepage_page_slug'] ?? '',
                'sections' => $sections,
                'variant' => $homepageVariant,
            ],
            'hreflang' => self::getHreflangMap(),
        ];
    }

    /** @return array<string,string> */
    public static function getPublicRedirectsMap(): array
    {
        if (!db()->tableExists('website_redirects')) {
            return [];
        }
        $map = [];
        foreach (db()->fetchAll('SELECT from_path, to_url FROM website_redirects WHERE is_active = 1') as $r) {
            $map[(string) $r['from_path']] = (string) $r['to_url'];
        }
        return $map;
    }

    /** @return list<array<string,mixed>> */
    public static function getPublicFormsIndex(): array
    {
        if (!db()->tableExists('website_forms')) {
            return [];
        }
        $out = [];
        foreach (db()->fetchAll("SELECT slug, title, fields_json, success_message FROM website_forms WHERE is_active = 1") as $f) {
            $fields = json_decode((string) $f['fields_json'], true) ?: [];
            $out[] = [
                'slug' => (string) $f['slug'],
                'title' => (string) $f['title'],
                'fields' => $fields,
                'success_message' => (string) ($f['success_message'] ?? ''),
            ];
        }
        return $out;
    }

    /** @return list<array<string,string>> */
    public static function getSitemapEntries(): array
    {
        return self::getSitemapEntriesForLocale(null);
    }

    /** @return list<array<string,mixed>> */
    public static function getSitemapEntriesForLocale(?string $locale): array
    {
        $entries = [];
        $entries[] = ['loc' => '', 'changefreq' => 'weekly', 'priority' => '1.0', 'locale' => $locale ?: ''];
        $entries[] = ['loc' => 'news', 'changefreq' => 'weekly', 'priority' => '0.8', 'locale' => $locale ?: ''];
        foreach (self::getPublishedPagesIndex($locale) as $p) {
            $entries[] = [
                'loc' => 'page/' . $p['slug'],
                'changefreq' => 'monthly',
                'priority' => ($p['page_type'] ?? '') === 'home' ? '1.0' : '0.7',
                'locale' => (string) ($p['locale'] ?? 'de'),
                'alternates' => self::getPageHreflangAlternates((int) ($p['id'] ?? 0), $p),
            ];
        }
        return $entries;
    }

    /** @return array<string,string> locale => hash path */
    public static function getHreflangMap(): array
    {
        $site = self::getSiteSettings();
        $base = trim((string) ($site['public_base_url'] ?? ''));
        $map = [];
        foreach ($site['locales'] ?? ['de' => 'Deutsch'] as $loc => $_) {
            $map[$loc] = $base !== '' ? $base . '?lang=' . $loc : '#?lang=' . $loc;
        }
        return $map;
    }

    /** @param array<string,mixed> $pageRow */
    private static function getPageHreflangAlternates(int $pageId, array $pageRow): array
    {
        if ($pageId <= 0) {
            return [];
        }
        $full = self::getPageById($pageId);
        if (!$full) {
            $full = $pageRow;
        }
        return self::getTranslationMapForPage($full);
    }
}
