<?php
declare(strict_types=1);

/**
 * CMS-Erweiterungen v2.29 (Übersetzungen, Duplikat, Staging, Referenzen)
 */
trait WebsiteCmsFeatures
{
    public static function duplicatePage(int $id): int
    {
        $src = self::getPageById($id);
        if (!$src) {
            throw new InvalidArgumentException('Seite nicht gefunden.');
        }
        $slug = self::normalizeSlug((string) $src['slug'] . '-kopie');
        $n = 1;
        while (db()->fetchOne('SELECT id FROM website_pages WHERE slug = ? AND locale = ?', [$slug, $src['locale'] ?? 'de'])) {
            $n++;
            $slug = self::normalizeSlug((string) $src['slug'] . '-kopie-' . $n);
        }
        $data = $src;
        unset($data['id'], $data['created_at'], $data['updated_at'], $data['preview_token']);
        $data['slug'] = $slug;
        $data['title'] = (string) $src['title'] . ' (Kopie)';
        $data['status'] = 'draft';
        $data['translation_group_id'] = $src['translation_group_id'] ?? null;
        return self::savePage($data, null);
    }

    /** @return array<string,string> locale => slug */
    public static function getTranslationMapForPage(array $page): array
    {
        $map = [];
        $gid = (int) ($page['translation_group_id'] ?? 0);
        if ($gid <= 0 || !db()->tableExists('website_pages')) {
            $loc = (string) ($page['locale'] ?? 'de');
            $map[$loc] = (string) ($page['slug'] ?? '');
            return $map;
        }
        foreach (db()->fetchAll(
            'SELECT locale, slug, status FROM website_pages WHERE translation_group_id = ?',
            [$gid]
        ) as $r) {
            if ($r['status'] === 'published' || (int) ($page['id'] ?? 0) === (int) ($r['id'] ?? 0)) {
                $map[(string) $r['locale']] = (string) $r['slug'];
            }
        }
        return $map;
    }

    /** @return list<array<string,mixed>> */
    public static function listPagesForTranslationPicker(?int $excludeId = null): array
    {
        if (!db()->columnExists('website_pages', 'translation_group_id')) {
            return [];
        }
        $sql = 'SELECT id, title, slug, locale, translation_group_id FROM website_pages ORDER BY title';
        $rows = db()->fetchAll($sql);
        if ($excludeId) {
            $rows = array_values(array_filter($rows, static fn($r) => (int) $r['id'] !== $excludeId));
        }
        return $rows;
    }

    public static function linkToTranslationGroup(int $pageId, int $targetPageId): void
    {
        if (!db()->columnExists('website_pages', 'translation_group_id')) {
            return;
        }
        $target = self::getPageById($targetPageId);
        $page = self::getPageById($pageId);
        if (!$target || !$page) {
            throw new InvalidArgumentException('Seite nicht gefunden.');
        }
        $gid = (int) ($target['translation_group_id'] ?? $targetPageId);
        if ($gid <= 0) {
            $gid = $targetPageId;
            db()->update('website_pages', ['translation_group_id' => $gid], 'id = ?', [$targetPageId]);
        }
        db()->update('website_pages', ['translation_group_id' => $gid], 'id = ?', [$pageId]);
    }

    public static function getPageByStagingAccess(string $slug, string $stagingKey, string $locale = 'de'): ?array
    {
        $global = (string) Settings::get('website_staging_key', '');
        if ($global === '' || !hash_equals($global, $stagingKey)) {
            return null;
        }
        if (db()->columnExists('website_pages', 'locale')) {
            return db()->fetchOne(
                'SELECT * FROM website_pages WHERE slug = ? AND locale = ?',
                [$slug, $locale]
            ) ?: null;
        }
        return db()->fetchOne('SELECT * FROM website_pages WHERE slug = ?', [$slug]) ?: null;
    }

    /** @return list<array<string,string>> */
    public static function getReferenceGallery(int $limit = 12, string $locale = 'de'): array
    {
        return self::getPublicReferences($limit, $locale);
    }

    /** @param array<string,mixed> $draft */
    public static function previewPageFromDraft(array $draft): ?array
    {
        $page = [
            'id' => (int) ($draft['id'] ?? 0),
            'title' => trim((string) ($draft['title'] ?? 'Vorschau')),
            'slug' => self::normalizeSlug((string) ($draft['slug'] ?? 'preview')),
            'locale' => trim((string) ($draft['locale'] ?? 'de')) ?: 'de',
            'excerpt' => (string) ($draft['excerpt'] ?? ''),
            'content_html' => (string) ($draft['content_html'] ?? ''),
            'blocks_json' => (string) ($draft['blocks_json'] ?? ''),
            'page_type' => (string) ($draft['page_type'] ?? 'standard'),
            'show_contact_form' => !empty($draft['show_contact_form']),
            'meta_title' => (string) ($draft['meta_title'] ?? ''),
            'meta_description' => (string) ($draft['meta_description'] ?? ''),
            'featured_image' => (string) ($draft['featured_image'] ?? ''),
            'og_image' => (string) ($draft['og_image'] ?? ''),
            'canonical_url' => (string) ($draft['canonical_url'] ?? ''),
            'status' => 'draft',
        ];
        return self::pageRowToPublic($page, true);
    }

    /** @param array<string,mixed> $site */
    public static function resolveHomepageSections(array $site, ?string $variantKey = null): array
    {
        $base = is_array($site['homepage_sections'] ?? null) ? $site['homepage_sections'] : [];
        $variants = is_array($site['homepage_variants'] ?? null) ? $site['homepage_variants'] : [];
        if ($variantKey && isset($variants[$variantKey]) && is_array($variants[$variantKey])) {
            return array_merge($base, $variants[$variantKey]);
        }
        return $base;
    }
}
