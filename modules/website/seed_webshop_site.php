<?php
/**
 * Quellwerk-Beispielinhalte für den öffentlichen Webshop.
 * Aufruf: /modules/website/seed_webshop_site.php (angemeldet)
 */
declare(strict_types=1);

if (!defined('CRM_FORCED_DATABASE_MODE')) {
    define('CRM_FORCED_DATABASE_MODE', 'live');
}

require_once __DIR__ . '/cms_auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/website.class.php';
require_once __DIR__ . '/website_api_cache.class.php';

initDatabase();
cms_require_access();

$ran = $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['seed_site']);
$replaceMenus = $ran && !empty($_POST['replace_menus']);
$created = 0;
$updated = 0;
$unpublished = 0;
$errors = [];

function seed_site_page_id(string $slug): ?int
{
    $row = db()->fetchOne('SELECT id FROM website_pages WHERE slug = ? ORDER BY id ASC LIMIT 1', [$slug]);
    return $row ? (int) $row['id'] : null;
}

function seed_site_upsert_page(array $data): string
{
    $id = seed_site_page_id((string) $data['slug']);
    $payload = array_merge($data, [
        'status' => 'published',
        'locale' => 'de',
        'published_at' => date('Y-m-d H:i:s', time() - 60),
    ]);
    WebsiteCms::savePage($payload, $id);
    return $id ? 'updated' : 'created';
}

function seed_quellwerk_brand_dir(): string
{
    $rel = 'uploads/website/quellwerk';
    $dest = dirname(__DIR__, 2) . '/' . $rel;
    $src = __DIR__ . '/seed_brand';
    if (!is_dir($dest) && !mkdir($dest, 0755, true) && !is_dir($dest)) {
        throw new RuntimeException('Ordner für Markenfotos konnte nicht angelegt werden.');
    }
    if (is_dir($src)) {
        foreach (scandir($src) ?: [] as $file) {
            if ($file === '.' || $file === '..') {
                continue;
            }
            $from = $src . '/' . $file;
            if (is_file($from)) {
                copy($from, $dest . '/' . $file);
            }
        }
    }
    return $rel;
}

function seed_brand_url(string $dir, string $file): string
{
    return $dir . '/' . $file;
}

if ($ran && db()->tableExists('website_pages')) {
    try {
        $brand = seed_quellwerk_brand_dir();

        WebsiteCms::saveSiteSettings([
            'site_name' => 'Quellwerk Installationen',
            'tagline' => 'Heizung. Sanitär. Pool. – Fachbetrieb in Tulln an der Donau.',
            'contact_street' => 'Donaulände 18, 3430 Tulln an der Donau',
            'contact_phone' => '+43 2272 641 80',
            'contact_email' => 'office@quellwerk.at',
            'contact_hours' => 'Mo–Do 07:00–16:30, Fr 07:00–12:00 Uhr',
            'beratung_label' => 'Beratung anfragen',
            'footer_legal' => '© 2026 Quellwerk Installationen GmbH · FN 498221 a · UID ATU68344128 · Unverbindliche Demo.',
            'logo_url' => seed_brand_url($brand, 'quellwerk-logo.svg'),
            'cookie_enabled' => '1',
            'cookie_text' => 'Wir speichern den Warenkorb lokal und nutzen technisch nötige Cookies.',
            'homepage_sections_json' => json_encode([
                'hero_cta_primary' => 'Ins Sortiment',
                'hero_cta_secondary' => 'Pool planen',
                'konfiguratoren_title' => 'Pool konfigurieren',
                'konfiguratoren_lead' => 'Form, Technik und Ausstattung – aus demselben Betrieb, der auch heizt und installiert.',
                'contact_block' => [
                    'enabled' => true,
                    'title' => 'Werkstatt und Büro in Tulln',
                    'lead' => 'Donaulände 18 – Beratung zu Heizung, Sanitär und Poolbau.',
                    'aside_title' => 'Quellwerk Installationen GmbH',
                    'aside_intro' => 'Geschäftsführung Markus Quellner. Termine nach Vereinbarung.',
                    'image' => seed_brand_url($brand, 'quellwerk-kontakt.jpg'),
                ],
            ], JSON_UNESCAPED_UNICODE),
        ]);
        WebsiteCms::saveStorefrontSkin('trade');

        $pages = [
            [
                'slug' => 'ueber-uns',
                'title' => 'Über uns',
                'excerpt' => 'Familienbetrieb in Tulln: Installation, Heizung und Poolbau unter einem Dach.',
                'page_type' => 'standard',
                'sort_order' => 20,
                'featured_image' => seed_brand_url($brand, 'quellwerk-about.jpg'),
                'meta_title' => 'Über uns – Quellwerk Installationen, Tulln',
                'meta_description' => 'Quellwerk Installationen GmbH: Heizung, Sanitär und Poolbau in Tulln an der Donau.',
                'content_html' => '<p><strong>Quellwerk Installationen GmbH</strong> ist ein Installationsbetrieb an der Donau. Wir heizen Häuser, führen Sanitär, und bauen Schwimmbecken – vom Technikraum bis zur Wasserlinie.</p>
<p>Gegründet hat den Betrieb <strong>Markus Quellner</strong>. Heute arbeiten Montage, Planung und Materialverkauf aus derselben Werkstatt in Tulln. Was Sie im Webshop bestellen, kennen unsere Monteure von der Baustelle.</p>
<h2>Was uns ausmacht</h2>
<ul>
<li>Ein Ansprechpartner für Wärme, Wasser und Pool</li>
<li>Eigene Monteure, kein reiner Versandhandel</li>
<li>Materiallager für den Alltag auf der Baustelle</li>
<li>Poolplanung mit Technik, die zum Haus passt</li>
</ul>
<p>Diese Website ist eine unverbindliche Demonstration. Preise und Bestände sind Beispieldaten.</p>',
            ],
            [
                'slug' => 'leistungen',
                'title' => 'Leistungen',
                'excerpt' => 'Heizung, Sanitär, Installation – und der Pool als eigenes Gewerk.',
                'page_type' => 'standard',
                'sort_order' => 30,
                'featured_image' => seed_brand_url($brand, 'quellwerk-leistungen.jpg'),
                'meta_title' => 'Leistungen – Heizung, Sanitär, Pool',
                'meta_description' => 'Wärmepumpe, Bäder, Leitungen und Poolbau aus einem Betrieb in Tulln.',
                'content_html' => '<p>Ob Bestandshaus oder Neubau: Wir liefern Material und Montage aus einer Hand.</p>
<h2>Heizung</h2>
<p>Wärmepumpe, Gas-Austausch, Fußbodenheizung, Heizkörper, Regelung. Technikräume, die man später noch warten kann.</p>
<h2>Sanitär</h2>
<p>Bäder, Armaturen, Entwässerung, Trinkwasser. Presssysteme und das Werkzeug dazu finden Sie auch im Shop.</p>
<h2>Pool</h2>
<p>Becken, Filter, Wärmepumpe fürs Wasser, Überlauf, Beleuchtung. Der Pool hängt am Haus – deshalb sitzt er bei uns nicht in einem anderen Gewerk.</p>
<p>Staffelpreise und Lagerstände kommen aus dem Artikelstamm. Interessenten sehen denselben Katalog wie das Büro.</p>',
            ],
            [
                'slug' => 'pools',
                'title' => 'Pools',
                'excerpt' => 'Schwimmbecken planen, bauen und technisch an Heizung und Haus anbinden.',
                'page_type' => 'standard',
                'sort_order' => 35,
                'featured_image' => seed_brand_url($brand, 'quellwerk-pool.jpg'),
                'meta_title' => 'Poolbau – Quellwerk Installationen',
                'meta_description' => 'Poolbau in Tulln: Becken, Technik, Wärmepumpe und Anschluss an das Haus.',
                'content_html' => '<p>Ein Pool ist Wassertechnik plus Garten. Wir planen Beckenform, Filter, Wärme und den Weg vom Technikraum ins Wasser.</p>
<h2>Was wir bauen</h2>
<ul>
<li>Rechteck- und Überlaufbecken im Garten</li>
<li>Filteranlage, Pumpe, Gegenstrom, Beleuchtung</li>
<li>Pool-Wärmepumpe, angebunden an die Hausheizung wo sinnvoll</li>
<li>Abdeckung, Überlauf und Winterbetrieb</li>
</ul>
<p>Im Shop liegen die Artikel für Betrieb und Wartung. Die Form des Beckens konfigurieren Sie optional im Produktkonfigurator.</p>
<p><img src="uploads/website/quellwerk/quellwerk-hero.jpg" alt="Gartenpool mit Hausanschluss" style="width:100%;height:auto;border-radius:8px;"></p>',
            ],
            [
                'slug' => 'heizung',
                'title' => 'Heizung',
                'excerpt' => 'Wärmepumpe, Fußbodenheizung und der Technikraum, der zum Haus passt.',
                'page_type' => 'standard',
                'sort_order' => 36,
                'featured_image' => seed_brand_url($brand, 'quellwerk-heizung.jpg'),
                'meta_title' => 'Heizung – Quellwerk Tulln',
                'meta_description' => 'Heizungstausch und Wärmepumpe durch Quellwerk Installationen in Tulln.',
                'content_html' => '<p>Wärme beginnt im Technikraum. Wir tauschen Kessel, legen Verteiler und stellen die Regelung so ein, dass Bad und Pool nicht gegeneinander arbeiten.</p>
<p>Material für Regelung, Pumpen und Sicherheit finden Sie im Sortiment – dieselben Teile, die auf unseren Baustellen liegen.</p>',
            ],
            [
                'slug' => 'kontakt',
                'title' => 'Kontakt',
                'excerpt' => 'Donaulände 18, 3430 Tulln – Büro, Lager und Werkstatt.',
                'page_type' => 'contact',
                'show_contact_form' => 1,
                'sort_order' => 40,
                'featured_image' => seed_brand_url($brand, 'quellwerk-kontakt.jpg'),
                'meta_title' => 'Kontakt – Quellwerk Installationen',
                'meta_description' => 'Quellwerk Installationen GmbH, Donaulände 18, 3430 Tulln. Telefon +43 2272 641 80.',
                'content_html' => '<p>Fragen zu Montage, Material oder einem Pool? Das Formular legt eine Anfrage im Büro an.</p>
<p><strong>Quellwerk Installationen GmbH</strong><br>Donaulände 18<br>3430 Tulln an der Donau<br>Österreich</p>
<p>Telefon: <a href="tel:+43227264180">+43 2272 641 80</a><br>E-Mail: <a href="mailto:office@quellwerk.at">office@quellwerk.at</a></p>
<p>Mo–Do 07:00–16:30 Uhr, Fr 07:00–12:00 Uhr</p>
<p>Geschäftsführung: Markus Quellner</p>',
            ],
            [
                'slug' => 'versand-zahlung',
                'title' => 'Versand &amp; Zahlung',
                'excerpt' => 'Abholung in Tulln oder Lieferung – in der Demo unverbindlich.',
                'page_type' => 'standard',
                'sort_order' => 50,
                'featured_image' => seed_brand_url($brand, 'quellwerk-empty.jpg'),
                'content_html' => '<p>In dieser Demo können Sie den Checkout durchspielen. Es entsteht <strong>kein verbindlicher Kaufvertrag</strong>.</p>
<h2>Zahlung</h2>
<p>Online-Zahlung ist optional und nur aktiv, wenn im Backend ein Test-Key hinterlegt ist. Alternativ bleibt die Bestellung als Auftrag im CRM.</p>
<h2>Lieferung</h2>
<p>Im echten Betrieb holen Sie Material an der Donaulände 18 ab oder wir liefern auf die Baustelle. Versandkosten sind in der Demo nicht kalkuliert.</p>',
            ],
            [
                'slug' => 'impressum',
                'title' => 'Impressum',
                'excerpt' => 'Angaben gemäß § 5 ECG / Mediengesetz.',
                'page_type' => 'legal',
                'sort_order' => 80,
                'content_html' => '<p><strong>Quellwerk Installationen GmbH</strong><br>Geschäftsführung: Markus Quellner<br>Donaulände 18<br>3430 Tulln an der Donau<br>Österreich</p>
<p>E-Mail: office@quellwerk.at<br>Telefon: +43 2272 641 80</p>
<p>Firmenbuch: FN 498221 a, Landesgericht St. Pölten<br>UID: ATU68344128</p>
<p>Diese Website ist eine Software-Demonstration. Dargestellte Artikel, Preise und Bestände sind Beispieldaten. Quellwerk ist ein fiktives Demo-Unternehmen.</p>',
            ],
            [
                'slug' => 'datenschutz',
                'title' => 'Datenschutz',
                'excerpt' => 'Welche Daten diese Demo verarbeitet.',
                'page_type' => 'legal',
                'sort_order' => 90,
                'content_html' => '<p>Verantwortlich (Demo): Quellwerk Installationen GmbH, Donaulände 18, 3430 Tulln, office@quellwerk.at.</p>
<h2>Shop-Konto und Bestellung</h2>
<p>Wenn Sie sich registrieren oder bestellen, speichern wir Name, Adresse, E-Mail und Bestellpositionen, damit der Ablauf testbar ist.</p>
<h2>Kontaktformular</h2>
<p>Einsendungen werden als Lead gespeichert und per E-Mail an die hinterlegte Büroadresse geschickt.</p>
<h2>Cookies</h2>
<p>Technisch nötig: Warenkorb und Sitzung im Browser. Statistik-Cookies nur nach Einwilligung, sofern im CMS aktiviert.</p>
<p>Auskunft und Löschung: office@quellwerk.at.</p>',
            ],
            [
                'slug' => 'agb',
                'title' => 'AGB',
                'excerpt' => 'Demo-Bedingungen, kein realer Versandhandel.',
                'page_type' => 'legal',
                'sort_order' => 100,
                'content_html' => '<p>Die Nutzung dieses Webshops dient der Demonstration. Angebote, Warenkorb und Checkout erzeugen Testdaten.</p>
<p>Es kommt kein Kaufvertrag über die dargestellten Musterartikel zustande. Preise sind unverbindlich.</p>
<p>Es gilt österreichisches Recht. Gerichtsstand für Unternehmer: St. Pölten.</p>',
            ],
            [
                'slug' => 'widerruf',
                'title' => 'Widerruf',
                'excerpt' => 'Hinweis für Verbraucher in der Demo.',
                'page_type' => 'legal',
                'sort_order' => 110,
                'content_html' => '<p>Da in dieser Demo kein echter Versandhandel stattfindet, entsteht kein gesetzliches Widerrufsrecht aus einem Kauf. Sobald der Shop produktiv mit echten Artikeln läuft, pflegen Sie hier die gesetzliche Widerrufsbelehrung.</p>',
            ],
            [
                'slug' => 'news-pool-saison',
                'title' => 'Die Poolsaison beginnt an der Donau',
                'excerpt' => 'Filter, Wärme und Wasserlinie – jetzt Technik prüfen, bevor der Garten voll ist.',
                'page_type' => 'news',
                'sort_order' => 200,
                'featured_image' => seed_brand_url($brand, 'quellwerk-news-1.jpg'),
                'content_html' => '<p>Wer den Pool im Mai schwimmen will, plant die Technik im Winter. Wärmepumpe, Filtertausch und die Anbindung an die Hausheizung gehören zusammen – deshalb sitzt der Pool bei Quellwerk nicht in einem anderen Betrieb.</p>
<p>Im Shop liegen Filter, Pflege und Kleinteile. Für ein neues Becken vereinbaren Sie einen Termin an der Donaulände 18.</p>',
            ],
            [
                'slug' => 'news-waermepumpe',
                'title' => 'Wärmepumpe und Fußbodenheizung',
                'excerpt' => 'Tausch im Bestand: Verteiler, Dämmung und ein Technikraum, der später noch Platz hat.',
                'page_type' => 'news',
                'sort_order' => 210,
                'featured_image' => seed_brand_url($brand, 'quellwerk-news-2.jpg'),
                'content_html' => '<p>Viele Häuser in Tulln tauschen den Kessel gegen eine Wärmepumpe. Wir legen den Verteiler so, dass Bad und – falls vorhanden – Pool-Wärmetauscher nicht gegeneinander arbeiten.</p>
<p>Regelung, Pumpen und Sicherheit finden Sie im Sortiment, Montage über das Büro.</p>',
            ],
        ];

        foreach ($pages as $page) {
            $result = seed_site_upsert_page($page);
            if ($result === 'created') {
                $created++;
            } else {
                $updated++;
            }
        }

        $lutraxSlugs = ['warum-lutrax', 'unsere-geschichte', 'standort', 'leistungsspektrum'];
        foreach ($lutraxSlugs as $slug) {
            $row = db()->fetchOne("SELECT id, status FROM website_pages WHERE slug = ?", [$slug]);
            if ($row && ($row['status'] ?? '') === 'published') {
                db()->update('website_pages', ['status' => 'draft'], 'id = ?', [(int) $row['id']]);
                $unpublished++;
            }
        }
        $lutraxRows = db()->fetchAll("SELECT id FROM website_pages WHERE title LIKE '%Lutrax%' OR slug LIKE '%lutrax%'");
        foreach ($lutraxRows as $row) {
            db()->update('website_pages', ['status' => 'draft'], 'id = ?', [(int) $row['id']]);
            $unpublished++;
        }

        if ($replaceMenus && db()->tableExists('website_menu_items')) {
            $ids = [
                'ueber-uns' => seed_site_page_id('ueber-uns'),
                'leistungen' => seed_site_page_id('leistungen'),
                'pools' => seed_site_page_id('pools'),
                'heizung' => seed_site_page_id('heizung'),
                'kontakt' => seed_site_page_id('kontakt'),
                'impressum' => seed_site_page_id('impressum'),
                'datenschutz' => seed_site_page_id('datenschutz'),
                'agb' => seed_site_page_id('agb'),
                'widerruf' => seed_site_page_id('widerruf'),
                'versand-zahlung' => seed_site_page_id('versand-zahlung'),
            ];
            foreach (['header', 'footer_recht', 'footer_unternehmen', 'footer_konfig'] as $menuSlug) {
                $menu = WebsiteCms::getMenuBySlug($menuSlug);
                if (!$menu && $menuSlug === 'footer_unternehmen' && db()->tableExists('website_menus')) {
                    db()->insert('website_menus', ['slug' => 'footer_unternehmen', 'title' => 'Footer – Unternehmen']);
                    $menu = WebsiteCms::getMenuBySlug($menuSlug);
                }
                if (!$menu) {
                    continue;
                }
                db()->query('DELETE FROM website_menu_items WHERE menu_id = ?', [(int) $menu['id']]);
                $menuId = (int) $menu['id'];
                $items = [];
                if ($menuSlug === 'header') {
                    $items = [
                        ['label' => 'Sortiment', 'link_type' => 'shop', 'sort_order' => 10],
                        ['label' => 'Pools', 'link_type' => 'page', 'page_id' => $ids['pools'], 'sort_order' => 20],
                        ['label' => 'Leistungen', 'link_type' => 'page', 'page_id' => $ids['leistungen'], 'sort_order' => 30],
                        ['label' => 'Über uns', 'link_type' => 'page', 'page_id' => $ids['ueber-uns'], 'sort_order' => 40],
                        ['label' => 'Kontakt', 'link_type' => 'contact', 'sort_order' => 50],
                    ];
                } elseif ($menuSlug === 'footer_unternehmen') {
                    $items = [
                        ['label' => 'Über uns', 'link_type' => 'page', 'page_id' => $ids['ueber-uns'], 'sort_order' => 10],
                        ['label' => 'Leistungen', 'link_type' => 'page', 'page_id' => $ids['leistungen'], 'sort_order' => 20],
                        ['label' => 'Pools', 'link_type' => 'page', 'page_id' => $ids['pools'], 'sort_order' => 30],
                        ['label' => 'Heizung', 'link_type' => 'page', 'page_id' => $ids['heizung'], 'sort_order' => 40],
                        ['label' => 'Kontakt', 'link_type' => 'contact', 'sort_order' => 50],
                        ['label' => 'News', 'link_type' => 'url', 'url' => '/news', 'sort_order' => 60],
                    ];
                } elseif ($menuSlug === 'footer_recht') {
                    $items = [
                        ['label' => 'Impressum', 'link_type' => 'page', 'page_id' => $ids['impressum'], 'sort_order' => 10],
                        ['label' => 'Datenschutz', 'link_type' => 'page', 'page_id' => $ids['datenschutz'], 'sort_order' => 20],
                        ['label' => 'AGB', 'link_type' => 'page', 'page_id' => $ids['agb'], 'sort_order' => 30],
                        ['label' => 'Widerruf', 'link_type' => 'page', 'page_id' => $ids['widerruf'], 'sort_order' => 40],
                        ['label' => 'Versand & Zahlung', 'link_type' => 'page', 'page_id' => $ids['versand-zahlung'], 'sort_order' => 50],
                    ];
                } elseif ($menuSlug === 'footer_konfig') {
                    $items = [
                        ['label' => 'Sortiment', 'link_type' => 'shop', 'sort_order' => 10],
                        ['label' => 'News', 'link_type' => 'url', 'url' => '/news', 'sort_order' => 20],
                    ];
                }
                foreach ($items as $it) {
                    $it['menu_id'] = $menuId;
                    $it['is_active'] = 1;
                    if (isset($it['page_id']) && !$it['page_id']) {
                        continue;
                    }
                    WebsiteCms::saveMenuItem($it);
                }
            }
        }

        WebsiteApiCache::flushAll();
    } catch (Throwable $e) {
        $errors[] = $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <title>Webshop-Beispielinhalte</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
</head>
<body>
<?php include __DIR__ . '/../../templates/header.php'; ?>
<?php include __DIR__ . '/../../templates/navigation.php'; ?>
<main class="main-content">
    <div class="page-header">
        <h1>Webshop-Beispielinhalte</h1>
        <a href="index.php" class="btn btn-secondary">← CMS</a>
    </div>
    <p class="hint">Legt die Demo-Firma <strong>Quellwerk Installationen GmbH</strong> an (Tulln, Heizung / Sanitär / Pool): Seiten, Logo, Fotos, Menüs. Lutrax-Reste werden auf Entwurf gesetzt.</p>
    <?php if ($ran && !$errors): ?>
        <div class="alert alert-success">
            <?php echo (int) $created; ?> Seiten neu, <?php echo (int) $updated; ?> aktualisiert,
            <?php echo (int) $unpublished; ?> Lutrax-/Altseiten auf Entwurf gesetzt.
            <?php echo $replaceMenus ? ' Menüs ersetzt.' : ''; ?>
        </div>
        <p><a class="btn btn-primary" href="../../webshop/" target="_blank" rel="noopener">Webshop öffnen</a>
            <a class="btn btn-secondary" href="pages.php">Seiten prüfen</a></p>
    <?php endif; ?>
    <?php foreach ($errors as $err): ?>
        <div class="alert alert-error"><?php echo htmlspecialchars($err); ?></div>
    <?php endforeach; ?>
    <?php if (!$ran): ?>
        <form method="post">
            <input type="hidden" name="seed_site" value="1">
            <label style="display:block;margin:1rem 0;">
                <input type="checkbox" name="replace_menus" value="1" checked>
                Header- und Footer-Menüs durch Quellwerk-Navigation ersetzen
            </label>
            <button type="submit" class="btn btn-primary">Beispielinhalte anlegen</button>
        </form>
    <?php endif; ?>
</main>
<?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
