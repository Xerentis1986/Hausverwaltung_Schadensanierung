<?php
require_once __DIR__ . '/cms_auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/website.class.php';

initDatabase();
cms_require_access();

$menus = db()->tableExists('website_menus') ? WebsiteCms::getMenusAdmin() : [];
$selectedSlug = $_GET['menu'] ?? ($menus[0]['slug'] ?? 'header');
$menu = WebsiteCms::getMenuBySlug($selectedSlug);
$flatItems = $menu ? WebsiteCms::getMenuItems((int) $menu['id']) : [];
$treeItems = WebsiteCms::buildMenuTree($flatItems);

if (isset($_GET['delete_item'])) {
    WebsiteCms::deleteMenuItem((int) $_GET['delete_item']);
    header('Location: menus.php?menu=' . urlencode($selectedSlug) . '&success=Eintrag+gelöscht');
    exit;
}
$success = $_GET['success'] ?? '';
$menuId = $menu ? (int) $menu['id'] : 0;

function menuTargetLabel(array $it): string
{
    switch ($it['link_type'] ?? '') {
        case 'page':
            return (string) ($it['page_title'] ?? 'Seite');
        case 'configurator':
            return (string) ($it['configurator_slug'] ?? '');
        case 'anchor':
            return '#' . (string) ($it['anchor'] ?? '');
        case 'url':
            return (string) ($it['url'] ?? '');
        case 'shop':
            $sub = trim((string) ($it['url'] ?? ''));
            return '/shop' . ($sub !== '' ? '/' . $sub : '');
        case 'references':
            return '/referenzen';
        default:
            return (string) ($it['link_type'] ?? '');
    }
}

function renderMenuTreeNodes(array $nodes, string $menuSlug, int $depth = 0): void
{
    foreach ($nodes as $it) {
        $pad = max(0, $depth) * 20;
        echo '<li class="menu-tree__item" draggable="true" data-id="' . (int) $it['id'] . '" style="padding-left:' . $pad . 'px">';
        echo '<span class="menu-tree__handle" title="Verschieben">⋮⋮</span>';
        echo '<span class="menu-tree__label">' . htmlspecialchars((string) $it['label']) . '</span>';
        echo '<span class="menu-tree__meta">' . htmlspecialchars(menuTargetLabel($it));
        if (!empty($it['locale'])) {
            echo ' · ' . htmlspecialchars((string) $it['locale']);
        }
        echo '</span>';
        echo '<span class="menu-tree__status">' . ((int) ($it['is_active'] ?? 0) ? 'aktiv' : 'inaktiv') . '</span>';
        echo '<span class="menu-tree__actions">';
        echo '<a href="menu_item_form.php?menu=' . urlencode($menuSlug) . '&id=' . (int) $it['id'] . '">Bearbeiten</a>';
        echo ' · <a href="menus.php?menu=' . urlencode($menuSlug) . '&delete_item=' . (int) $it['id'] . '" class="text-danger" onclick="return confirm(\'Löschen?\');">Löschen</a>';
        echo '</span>';
        $children = $it['children'] ?? [];
        if (is_array($children) && $children !== []) {
            echo '<ul class="menu-tree__children">';
            renderMenuTreeNodes($children, $menuSlug, $depth + 1);
            echo '</ul>';
        }
        echo '</li>';
    }
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <title>Website – Menüs</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <link rel="stylesheet" href="assets/menus-tree.css">
</head>
<body>
<?php include __DIR__ . '/../../templates/header.php'; ?>
<?php include __DIR__ . '/../../templates/navigation.php'; ?>

<main class="main-content">
    <div class="page-header">
        <h1>Menüs (Treeview)</h1>
        <div>
            <a href="index.php" class="btn btn-secondary">← CMS</a>
            <a href="menu_item_form.php?menu=<?php echo urlencode($selectedSlug); ?>" class="btn btn-primary">+ Menüpunkt</a>
        </div>
    </div>
    <?php if ($success): ?><div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div><?php endif; ?>

    <form method="get" class="filter-bar" style="margin-bottom:1rem;">
        <label>Menübereich</label>
        <select name="menu" onchange="this.form.submit()">
            <?php foreach ($menus as $m): ?>
                <option value="<?php echo htmlspecialchars($m['slug']); ?>" <?php echo $selectedSlug === $m['slug'] ? 'selected' : ''; ?>>
                    <?php echo htmlspecialchars($m['title']); ?>
                </option>
            <?php endforeach; ?>
        </select>
    </form>

    <?php if ($menu): ?>
    <p class="hint">Einträge per Drag &amp; Drop sortieren. Nach rechts ziehen = Unterpunkt (Einrückung). Änderungen werden automatisch gespeichert. Header- und Footer-Menüs erscheinen im öffentlichen <strong>Webshop</strong>. Linktyp „Konfigurator“ öffnet den Konfigurator eingebettet im Shop (sofern unter Webshop-Einstellungen aktiviert). Linktyp „Shop“ führt zum Sortiment.</p>
    <ul id="menu-tree-root" class="menu-tree" data-menu-id="<?php echo $menuId; ?>">
        <?php renderMenuTreeNodes($treeItems, $selectedSlug); ?>
    </ul>
    <?php endif; ?>
</main>
<script src="assets/menus-tree.js"></script>
<?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
