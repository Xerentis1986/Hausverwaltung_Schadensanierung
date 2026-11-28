<?php
/**
 * Website-Verwaltung (CMS) – Übersicht
 */
require_once __DIR__ . '/cms_auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/website.class.php';

initDatabase();
cms_require_access();

$success = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_storefront'])) {
    WebsiteCms::saveStorefrontSkin((string) ($_POST['storefront'] ?? 'trade'));
    $success = 'Webshop-Design gespeichert. Bitte den öffentlichen Shop neu laden.';
}

$pageCount = db()->tableExists('website_pages')
    ? (int) (db()->fetchOne('SELECT COUNT(*) AS c FROM website_pages')['c'] ?? 0)
    : 0;
$publishedCount = db()->tableExists('website_pages')
    ? (int) (db()->fetchOne("SELECT COUNT(*) AS c FROM website_pages WHERE status = 'published'")['c'] ?? 0)
    : 0;
$menuCount = db()->tableExists('website_menus')
    ? (int) (db()->fetchOne('SELECT COUNT(*) AS c FROM website_menus')['c'] ?? 0)
    : 0;
$activeSkin = WebsiteCms::getStorefrontSkin();
$skins = WebsiteCms::storefrontSkins();
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Website / CMS - CRM</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
</head>
<body>
<?php include __DIR__ . '/../../templates/header.php'; ?>
<?php include __DIR__ . '/../../templates/navigation.php'; ?>

<main class="main-content">
    <div class="page-header">
        <div>
            <h1>Website / CMS</h1>
            <p class="hint" style="margin:0;">Seiten, Menüs und Einstellungen gelten für den öffentlichen <strong>Webshop</strong> – und optional für den eingebetteten Produktkonfigurator.</p>
        </div>
        <div>
            <a href="../../webshop/" class="btn btn-primary" target="_blank" rel="noopener">Webshop öffnen ↗</a>
            <a href="../../poolshop/index.html" class="btn btn-secondary" target="_blank" rel="noopener">Konfigurator (einzeln) ↗</a>
        </div>
    </div>

    <?php if ($success): ?><div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div><?php endif; ?>

    <form method="post" class="form-section" style="margin-bottom:1.5rem;padding:1.25rem;border:1px solid #ddd;border-radius:8px;background:#fff;">
        <input type="hidden" name="save_storefront" value="1">
        <h2 style="margin-top:0;">Webshop-Design</h2>
        <p class="hint">Sechs Standard-Layouts inklusive <strong>Flare</strong> (spektakulär, Animationen) plus eigene CSS-Dateien. Die Umschaltung gilt sofort für den öffentlichen Webshop.</p>
        <div class="detail-grid">
            <?php foreach ($skins as $key => $meta): ?>
                <label class="detail-card" style="cursor:pointer;<?php echo $activeSkin === $key ? 'outline:2px solid #1e60d5;' : ''; ?>">
                    <h3><?php echo htmlspecialchars($meta['label']); ?><?php echo $activeSkin === $key ? ' · aktiv' : ''; ?></h3>
                    <p><?php echo htmlspecialchars($meta['desc']); ?></p>
                    <p><input type="radio" name="storefront" value="<?php echo htmlspecialchars($key); ?>" <?php echo $activeSkin === $key ? 'checked' : ''; ?>> Dieses Design verwenden</p>
                </label>
            <?php endforeach; ?>
        </div>
        <p style="margin:1rem 0 0;"><button type="submit" class="btn btn-primary">Design übernehmen</button>
            <a class="btn btn-secondary" href="storefronts.php">Eigenes Design hochladen</a>
            <a class="btn btn-secondary" href="../../webshop/" target="_blank" rel="noopener">Vorschau ↗</a></p>
    </form>

    <div class="detail-grid" style="margin-bottom:1.5rem;">
        <div class="detail-card">
            <h3>Seiten</h3>
            <p><strong><?php echo $pageCount; ?></strong> gesamt · <?php echo $publishedCount; ?> veröffentlicht</p>
            <a href="pages.php" class="btn btn-primary">Seiten verwalten</a>
            <a href="page_form.php" class="btn btn-secondary">+ Neue Seite</a>
        </div>
        <div class="detail-card">
            <h3>Menüs</h3>
            <p><strong><?php echo $menuCount; ?></strong> Menübereiche (Header, Footer …)</p>
            <a href="menus.php" class="btn btn-primary">Menüs verwalten</a>
        </div>
        <div class="detail-card">
            <h3>Medienbibliothek</h3>
            <p>Bilder für Seiten und den öffentlichen Webshop</p>
            <a href="media.php" class="btn btn-primary">Medien verwalten</a>
        </div>
        <div class="detail-card">
            <h3>Website-Einstellungen</h3>
            <p>Logo, Footer, Kontaktdaten, Rechtstext</p>
            <a href="settings.php" class="btn btn-primary">Einstellungen</a>
        </div>
        <div class="detail-card">
            <h3>Startseite</h3>
            <p>Hero-Texte, Kontaktblock, CMS-Startseite</p>
            <a href="homepage.php" class="btn btn-primary">Startseite</a>
        </div>
        <div class="detail-card">
            <h3>Formulare</h3>
            <p>Kontakt → CRM, Formular-Builder</p>
            <a href="forms.php" class="btn btn-primary">Formulare</a>
        </div>
        <div class="detail-card">
            <h3>Snippets &amp; Blöcke</h3>
            <p>Wiederverwendbare Bausteine</p>
            <a href="snippets.php" class="btn btn-primary">Snippets</a>
        </div>
        <div class="detail-card">
            <h3>Theme &amp; SEO</h3>
            <p>Farben, Cookie-Banner, Sitemap</p>
            <a href="theme.php" class="btn btn-primary">Theme / SEO</a>
        </div>
        <div class="detail-card">
            <h3>Weiterleitungen</h3>
            <p>301 bei geänderten URLs</p>
            <a href="redirects.php" class="btn btn-secondary">Redirects</a>
        </div>
        <div class="detail-card">
            <h3>Suche</h3>
            <p>Seiten, Medien, Snippets</p>
            <a href="search.php" class="btn btn-secondary">CMS-Suche</a>
        </div>
        <div class="detail-card">
            <h3>Leads &amp; Aufgaben</h3>
            <p>Website-Formulare &amp; Konfigurator</p>
            <a href="../crm_tasks/index.php" class="btn btn-primary">Lead-Pipeline</a>
        </div>
        <div class="detail-card">
            <h3>Statistik</h3>
            <p>Seitenaufrufe &amp; Formulare (letzte 30 Tage)</p>
            <a href="stats.php" class="btn btn-primary">Dashboard</a>
        </div>
        <div class="detail-card">
            <h3>Eigene Designs</h3>
            <p>CSS selbst programmieren und als Webshop-Skin hochladen</p>
            <a href="storefronts.php" class="btn btn-primary">Designs verwalten</a>
        </div>
        <div class="detail-card">
            <h3>Beispielinhalte</h3>
            <p>Quellwerk-Demoseiten, Logo, Fotos und Menüs für Installateur &amp; Poolbauer</p>
            <a href="seed_webshop_site.php" class="btn btn-primary">Inhalte anlegen</a>
        </div>
        <div class="detail-card">
            <h3>Produktkonfigurator</h3>
            <p>Kacheln, Preise, Technik-Pakete – im Webshop einbindbar</p>
            <a href="../pool_shop/index.php" class="btn btn-secondary">Konfigurator verwalten</a>
        </div>
    </div>

    <?php if (!db()->tableExists('website_pages')): ?>
        <div class="alert alert-warning">
            CMS-Tabellen fehlen noch. Bitte einmal CRM laden (Datenbank-Update <strong>2.28.0</strong>).
        </div>
    <?php endif; ?>
</main>
<?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
