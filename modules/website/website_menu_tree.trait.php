<?php
declare(strict_types=1);

trait WebsiteMenuTreeTrait
{
    /** @param list<array<string,mixed>> $items */
    public static function buildMenuTree(array $items): array
    {
        $byId = [];
        foreach ($items as $it) {
            $it['children'] = [];
            $byId[(int) $it['id']] = $it;
        }
        $roots = [];
        foreach ($byId as $id => $it) {
            $pid = (int) ($it['parent_id'] ?? 0);
            if ($pid > 0 && isset($byId[$pid])) {
                $byId[$pid]['children'][] = &$byId[$id];
            } else {
                $roots[] = &$byId[$id];
            }
        }
        self::sortMenuTreeNodes($roots);
        return $roots;
    }

    /** @param list<array<string,mixed>> $nodes */
    private static function sortMenuTreeNodes(array &$nodes): void
    {
        usort($nodes, static fn($a, $b) => ((int) ($a['sort_order'] ?? 0)) <=> ((int) ($b['sort_order'] ?? 0))
            ?: ((int) ($a['id'] ?? 0)) <=> ((int) ($b['id'] ?? 0)));
        foreach ($nodes as &$n) {
            if (!empty($n['children'])) {
                self::sortMenuTreeNodes($n['children']);
            }
        }
    }

    /** @param list<array{id:int,parent_id:?int,sort_order:int}> $flat */
    public static function saveMenuTreeStructure(int $menuId, array $flat): void
    {
        foreach ($flat as $row) {
            $id = (int) ($row['id'] ?? 0);
            if ($id <= 0) {
                continue;
            }
            $parent = ($row['parent_id'] ?? null);
            $parentId = ($parent === null || $parent === '' || (int) $parent <= 0) ? null : (int) $parent;
            db()->update('website_menu_items', [
                'parent_id' => $parentId,
                'sort_order' => (int) ($row['sort_order'] ?? 0),
            ], 'id = ? AND menu_id = ?', [$id, $menuId]);
        }
    }

    /** @param list<array<string,mixed>> $nested */
    public static function saveMenuTreeFromNested(int $menuId, array $nested, ?int $parentId = null): void
    {
        $flat = [];
        self::flattenMenuTreeInput($nested, $parentId, $flat, 10);
        self::saveMenuTreeStructure($menuId, $flat);
    }

    /**
     * @param list<array<string,mixed>> $nodes
     * @param list<array{id:int,parent_id:?int,sort_order:int}> $out
     */
    private static function flattenMenuTreeInput(array $nodes, ?int $parentId, array &$out, int $sortStart): void
    {
        $sort = $sortStart;
        foreach ($nodes as $node) {
            $id = (int) ($node['id'] ?? 0);
            if ($id <= 0) {
                continue;
            }
            $out[] = ['id' => $id, 'parent_id' => $parentId, 'sort_order' => $sort];
            $sort += 10;
            $children = $node['children'] ?? [];
            if (is_array($children) && $children !== []) {
                self::flattenMenuTreeInput($children, $id, $out, 10);
            }
        }
    }

    /** @return array<string, list<array<string,mixed>>> */
    public static function getPublicMenusNested(?string $locale = null): array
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
                $items[] = $it;
            }
            $tree = self::buildMenuTree($items);
            $out[(string) $menu['slug']] = self::publicMenuTreeToArray($tree, $locale);
        }
        return $out;
    }

    /** @param list<array<string,mixed>> $nodes */
    private static function publicMenuTreeToArray(array $nodes, ?string $locale): array
    {
        $out = [];
        foreach ($nodes as $n) {
            $row = self::publicMenuItemRow($n, $locale);
            $children = $n['children'] ?? [];
            if (is_array($children) && $children !== []) {
                $row['children'] = self::publicMenuTreeToArray($children, $locale);
            } else {
                $row['children'] = [];
            }
            $out[] = $row;
        }
        return $out;
    }
}
