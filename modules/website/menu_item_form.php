<?php
require_once __DIR__ . '/cms_auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/website.class.php';

initDatabase();
cms_require_access();

$menuSlug = (string) ($_GET['menu'] ?? $_POST['menu_slug'] ?? 'header');
$menu = WebsiteCms::getMenuBySlug($menuSlug);
if (!$menu) {
    header('Location: menus.php');
    exit;
}
$menuId = (int) $menu['id'];
$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$row = $id ? WebsiteCms::getMenuItemById($id) : null;
if ($id && (!$row || (int) $row['menu_id'] !== $menuId)) {
    header('Location: menus.php?menu=' . urlencode($menuSlug));
    exit;
}

$pages = WebsiteCms::getPagesAdmin('published');
$poolCats = db()->tableExists('pool_shop_categories')
    ? db()->fetchAll('SELECT slug, title FROM pool_shop_categories WHERE is_active = 1 ORDER BY sort_order')
    : [];
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $_POST['menu_id'] = $menuId;
        WebsiteCms::saveMenuItem($_POST, $id ?: null);
        header('Location: menus.php?menu=' . urlencode($menuSlug) . '&success=Menüpunkt+gespeichert');
        exit;
    } catch (Throwable $e) {
        $error = $e->getMessage();
        $row = array_merge($row ?: [], $_POST);
    }
}

$d = $row ?: [
    'label' => '', 'link_type' => 'url', 'page_id' => '', 'url' => '',
    'anchor' => 'konfiguratoren', 'configurator_slug' => '', 'sort_order' => 10,
    'is_active' => 1, 'open_new_tab' => 0, 'parent_id' => '', 'locale' => '',
];
$allItems = WebsiteCms::getMenuItems($menuId);
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <title>Menüpunkt</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
</head>
<body>
<?php include __DIR__ . '/../../templates/header.php'; ?>
<?php include __DIR__ . '/../../templates/navigation.php'; ?>

<main class="main-content">
    <div class="page-header">
        <h1><?php echo $id ? 'Menüpunkt bearbeiten' : 'Neuer Menüpunkt'; ?></h1>
        <a href="menus.php?menu=<?php echo urlencode($menuSlug); ?>" class="btn btn-secondary">← Zurück</a>
    </div>
    <?php if ($error): ?><div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>
    <?php
    $shopDbReady = WebsiteCms::menuLinkTypeShopSupportedPublic();
    $refsDbReady = WebsiteCms::menuLinkTypeReferencesSupportedPublic();
    if (!$shopDbReady):
    ?>
        <div class="alert alert-error">
            Datenbank-Update <strong>2.46.0</strong> fehlt — Webshop-Menüpunkte können nicht gespeichert werden.
            Bitte CRM-Hauptseite einmal aufrufen (Migration läuft automatisch), dann diese Seite neu laden.
        </div>
    <?php endif; ?>
    <?php if (!$refsDbReady): ?>
        <div class="alert alert-error">
            Datenbank-Update <strong>2.51.0</strong> fehlt — Referenzen-Menüpunkte können nicht gespeichert werden.
            Bitte CRM-Hauptseite einmal aufrufen (Migration läuft automatisch), dann diese Seite neu laden.
        </div>
    <?php endif; ?>

    <form method="post" style="max-width:720px;padding:1.25rem;border:1px solid #ddd;border-radius:8px;background:#fff;">
        <input type="hidden" name="menu_slug" value="<?php echo htmlspecialchars($menuSlug); ?>">
        <div class="form-group">
            <label>Bezeichnung *</label>
            <input name="label" class="form-control" required value="<?php echo htmlspecialchars((string) $d['label']); ?>">
        </div>
        <?php if (db()->columnExists('website_menu_items', 'locale')): ?>
        <div class="form-group">
            <label>Sprache (leer = alle Sprachen)</label>
            <input name="locale" class="form-control" value="<?php echo htmlspecialchars((string) ($d['locale'] ?? '')); ?>" placeholder="de oder en">
            <p class="hint">Nur in dieser Sprache anzeigen, wenn gesetzt.</p>
        </div>
        <?php endif; ?>
        <?php if (db()->columnExists('website_menu_items', 'parent_id')): ?>
        <div class="form-group">
            <label>Übergeordneter Menüpunkt</label>
            <select name="parent_id" class="form-control">
                <option value="">— Top-Level —</option>
                <?php foreach ($allItems as $pi): ?>
                    <?php if ($id && (int) $pi['id'] === $id) continue; ?>
                    <option value="<?php echo (int) $pi['id']; ?>" <?php echo (string) ($d['parent_id'] ?? '') === (string) $pi['id'] ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($pi['label']); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <?php endif; ?>
        <div class="form-group">
            <label>Link-Typ</label>
            <select name="link_type" class="form-control" id="link-type">
                <?php foreach ([
                    'home' => 'Start / Konfigurator-Übersicht',
                    'contact' => 'Kontaktseite',
                    'page' => 'CMS-Seite',
                    'anchor' => 'Anker auf Startseite',
                    'configurator' => 'Pool-Konfigurator',
                    'shop' => 'Webshop',
                    'references' => 'Referenzen (Übersicht)',
                    'url' => 'Externe URL',
                ] as $k => $lab): ?>
                    <option value="<?php echo $k; ?>" <?php echo ($d['link_type'] ?? '') === $k ? 'selected' : ''; ?>><?php echo $lab; ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group" data-for="page">
            <label>Seite</label>
            <select name="page_id" class="form-control">
                <option value="">—</option>
                <?php foreach ($pages as $p): ?>
                    <option value="<?php echo (int) $p['id']; ?>" <?php echo (string) ($d['page_id'] ?? '') === (string) $p['id'] ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($p['title']); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group" data-for="url">
            <label>URL</label>
            <input name="url" class="form-control" data-link-field="url" value="<?php echo htmlspecialchars((string) ($d['url'] ?? '')); ?>" placeholder="https://…">
        </div>
        <div class="form-group" data-for="shop">
            <label>Shop-Unterseite (optional)</label>
            <select name="shop_path" class="form-control" data-link-field="shop">
                <option value="">Shop-Start (/shop)</option>
                <option value="cart" <?php echo ($d['url'] ?? '') === 'cart' ? 'selected' : ''; ?>>Warenkorb (/shop/cart)</option>
                <option value="login" <?php echo ($d['url'] ?? '') === 'login' ? 'selected' : ''; ?>>Anmelden (/shop/login)</option>
                <option value="register" <?php echo ($d['url'] ?? '') === 'register' ? 'selected' : ''; ?>>Registrieren (/shop/register)</option>
                <option value="account" <?php echo ($d['url'] ?? '') === 'account' ? 'selected' : ''; ?>>Mein Konto (/shop/account)</option>
            </select>
            <p class="hint">Link-Typ muss „Webshop“ sein — Ziel ist immer <code>/shop</code>, nicht <code>/page/shop</code>.</p>
        </div>
        <div class="form-group" data-for="references">
            <p class="hint">Öffnet die Referenz-Übersicht mit allen Referenzprojekten (<code>/referenzen</code>). Einzelne Projekte verlinken zur Detailseite mit Fotos und Beschreibung.</p>
        </div>
        <div class="form-group" data-for="anchor">
            <label>Anker-ID (ohne #)</label>
            <input name="anchor" class="form-control" value="<?php echo htmlspecialchars((string) ($d['anchor'] ?? 'konfiguratoren')); ?>" placeholder="konfiguratoren">
        </div>
        <div class="form-group" data-for="configurator">
            <label>Konfigurator-Slug</label>
            <select name="configurator_slug" class="form-control">
                <option value="">—</option>
                <?php foreach ($poolCats as $c): ?>
                    <option value="<?php echo htmlspecialchars($c['slug']); ?>" <?php echo ($d['configurator_slug'] ?? '') === $c['slug'] ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($c['title']); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-row">
            <div class="form-group">
                <label>Sortierung</label>
                <input type="number" name="sort_order" class="form-control" value="<?php echo (int) ($d['sort_order'] ?? 10); ?>">
            </div>
            <div class="form-group">
                <label><input type="checkbox" name="is_active" value="1" <?php echo !empty($d['is_active']) ? 'checked' : ''; ?>> Aktiv</label><br>
                <label><input type="checkbox" name="open_new_tab" value="1" <?php echo !empty($d['open_new_tab']) ? 'checked' : ''; ?>> Neuer Tab</label>
            </div>
        </div>
        <button type="submit" class="btn btn-primary">Speichern</button>
    </form>
    <script>
    (function () {
        const sel = document.getElementById('link-type');
        function sync() {
            const t = sel.value;
            document.querySelectorAll('[data-for]').forEach(el => {
                const active = el.getAttribute('data-for') === t;
                el.style.display = active ? '' : 'none';
                el.querySelectorAll('input, select, textarea').forEach(field => {
                    field.disabled = !active;
                });
            });
        }
        sel.addEventListener('change', sync);
        sync();
    })();
    </script>
</main>
<?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
