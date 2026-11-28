<?php
require_once __DIR__ . '/cms_auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/website.class.php';

initDatabase();
cms_require_access();

$site = WebsiteCms::getSiteSettings();
$error = '';
$success = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_theme'])) {
    try {
        $theme = [
            'primary_color' => trim((string) ($_POST['primary_color'] ?? '#1994aa')),
            'accent_color' => trim((string) ($_POST['accent_color'] ?? '#007bff')),
            'font_family' => trim((string) ($_POST['font_family'] ?? 'Manrope, system-ui, sans-serif')),
            'storefront' => WebsiteCms::getStorefrontSkin(),
        ];
        $postedSkin = trim((string) ($_POST['storefront'] ?? ''));
        if (isset(WebsiteCms::storefrontSkins()[$postedSkin])) {
            $theme['storefront'] = $postedSkin;
        }
        WebsiteCms::saveSiteSettings([
            'theme_json' => json_encode($theme, JSON_UNESCAPED_UNICODE),
            'cookie_enabled' => !empty($_POST['cookie_enabled']) ? '1' : '0',
            'cookie_text' => trim((string) ($_POST['cookie_text'] ?? '')),
            'seo_robots' => trim((string) ($_POST['seo_robots'] ?? 'index, follow')),
            'default_locale' => trim((string) ($_POST['default_locale'] ?? 'de')),
            'locales_json' => trim((string) ($_POST['locales_json'] ?? '{"de":"Deutsch"}')),
            'locale_switcher_enabled' => !empty($_POST['locale_switcher_enabled']) ? '1' : '0',
            'references_from_projects' => !empty($_POST['references_from_projects']) ? '1' : '0',
            'cookie_analytics_enabled' => !empty($_POST['cookie_analytics_enabled']) ? '1' : '0',
            'cookie_analytics_text' => trim((string) ($_POST['cookie_analytics_text'] ?? '')),
            'public_base_url' => trim((string) ($_POST['public_base_url'] ?? '')),
            'api_cache_seconds' => (string) max(0, min(3600, (int) ($_POST['api_cache_seconds'] ?? 120))),
        ]);
        if (!empty($_POST['flush_api_cache'])) {
            require_once __DIR__ . '/website_api_cache.class.php';
            WebsiteApiCache::flushAll();
            $success = ($success ? $success . ' ' : '') . 'API-Cache geleert.';
        }
        if (!empty($_POST['sync_references'])) {
            $n = WebsiteCms::syncReferencePagesFromProjects();
            $success = "Theme gespeichert. {$n} Referenz-Seiten synchronisiert.";
        } else {
            $success = 'Theme & SEO gespeichert.';
        }
        $site = WebsiteCms::getSiteSettings();
        require_once __DIR__ . '/website_api_cache.class.php';
        WebsiteApiCache::flushAll();
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}
$t = $site['theme'] ?? [];
?>
<!DOCTYPE html>
<html lang="de">
<head><meta charset="UTF-8"><title>Theme & SEO</title><link rel="stylesheet" href="../../assets/css/style.css"></head>
<body>
<?php include __DIR__ . '/../../templates/header.php'; ?>
<?php include __DIR__ . '/../../templates/navigation.php'; ?>
<main class="main-content">
    <div class="page-header"><h1>Theme, SEO & Sprachen</h1><a href="index.php" class="btn btn-secondary">← CMS</a></div>
    <?php if ($success): ?><div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>
    <form method="post" style="max-width:720px;padding:1.25rem;border:1px solid #ddd;border-radius:8px;background:#fff;">
        <input type="hidden" name="save_theme" value="1">
        <h3>Webshop-Design</h3>
        <p class="hint">Standard-Layouts und hochgeladene CSS-Designs. Umschalten auch auf der <a href="index.php">CMS-Übersicht</a>. Eigene Dateien: <a href="storefronts.php">Designs hochladen</a>.</p>
        <div class="form-group">
            <?php foreach (WebsiteCms::storefrontSkins() as $key => $meta): ?>
                <label style="display:block;margin-bottom:8px;">
                    <input type="radio" name="storefront" value="<?php echo htmlspecialchars($key); ?>" <?php echo WebsiteCms::getStorefrontSkin() === $key ? 'checked' : ''; ?>>
                    <strong><?php echo htmlspecialchars($meta['label']); ?></strong> — <?php echo htmlspecialchars($meta['desc']); ?>
                </label>
            <?php endforeach; ?>
        </div>
        <h3>Theme-Farben</h3>
        <div class="form-row">
            <div class="form-group"><label>Primärfarbe</label><input name="primary_color" type="color" value="<?php echo htmlspecialchars($t['primary_color'] ?? '#1994aa'); ?>"></div>
            <div class="form-group"><label>Akzentfarbe</label><input name="accent_color" type="color" value="<?php echo htmlspecialchars($t['accent_color'] ?? '#007bff'); ?>"></div>
        </div>
        <div class="form-group"><label>Schriftfamilie</label><input name="font_family" class="form-control" value="<?php echo htmlspecialchars($t['font_family'] ?? ''); ?>"></div>
        <h3>Cookie-Banner</h3>
        <div class="form-group"><label><input type="checkbox" name="cookie_enabled" value="1" <?php echo !empty($site['cookie_enabled']) ? 'checked' : ''; ?>> Cookie-Hinweis anzeigen</label></div>
        <div class="form-group"><label>Cookie-Text</label><textarea name="cookie_text" class="form-control" rows="2"><?php echo htmlspecialchars($site['cookie_text'] ?? ''); ?></textarea></div>
        <div class="form-group"><label><input type="checkbox" name="cookie_analytics_enabled" value="1" <?php echo !empty($site['cookie_analytics_enabled']) ? 'checked' : ''; ?>> Statistik-Cookies (optional, separat einwilligen)</label></div>
        <div class="form-group"><label>Statistik-Cookie-Text</label><textarea name="cookie_analytics_text" class="form-control" rows="2"><?php echo htmlspecialchars($site['cookie_analytics_text'] ?? ''); ?></textarea></div>
        <h3>Staging</h3>
        <div class="form-group">
            <label>Staging-Schlüssel (Entwürfe per URL)</label>
            <input name="staging_key" class="form-control" value="<?php echo htmlspecialchars($site['staging_key'] ?? ''); ?>" readonly>
            <p class="hint">URL-Beispiel: <code>poolshop/index.html#page/slug?staging=SCHLÜSSEL</code> — zeigt auch unveröffentlichte Seiten.</p>
        </div>
        <h3>SEO</h3>
        <div class="form-group"><label>Öffentliche Basis-URL (für Sitemap/hreflang)</label><input name="public_base_url" class="form-control" value="<?php echo htmlspecialchars($site['public_base_url'] ?? ''); ?>" placeholder="https://www.ihre-domain.at"></div>
        <p class="hint">Nur die Domain/Shop-Root — <strong>nicht</strong> <code>/page/…</code>. Beispiel: <code>https://www.ihre-domain.at</code></p>
        <div class="form-group"><label>API-Cache (Sekunden, 0 = aus)</label><input type="number" name="api_cache_seconds" class="form-control" min="0" max="3600" value="<?php echo (int) ($site['api_cache_seconds'] ?? 120); ?>"></div>
        <div class="form-group"><label><input type="checkbox" name="flush_api_cache" value="1"> API-Cache beim Speichern leeren</label></div>
        <div class="form-group"><label>Robots (meta)</label><input name="seo_robots" class="form-control" value="<?php echo htmlspecialchars($site['seo_robots'] ?? ''); ?>"></div>
        <p class="hint"><a href="../../api/shop/sitemap.php" target="_blank">sitemap.xml</a> · <a href="../../api/shop/robots.php" target="_blank">robots.txt</a></p>
        <h3>Mehrsprachigkeit</h3>
        <div class="form-group">
            <p class="hint" style="margin:0 0 0.75rem;">Nach dem Hinzufügen neuer Sprachen fehlende Texte für Konfigurator und Poolshop automatisch übersetzen (Google Translate, editierbar speichern).</p>
            <a href="../pool_shop/auto_translate.php" class="btn btn-primary">Automatisch übersetzen</a>
        </div>
        <div class="form-group"><label>Standard-Sprache</label><input name="default_locale" class="form-control" value="<?php echo htmlspecialchars($site['default_locale'] ?? 'de'); ?>"></div>
        <div class="form-group"><label>Sprachen (JSON)</label><textarea name="locales_json" class="form-control" rows="2"><?php echo htmlspecialchars(json_encode($site['locales'] ?? [], JSON_UNESCAPED_UNICODE)); ?></textarea></div>
        <div class="form-group">
            <label><input type="checkbox" name="locale_switcher_enabled" value="1" <?php echo !empty($site['locale_switcher_enabled']) ? 'checked' : ''; ?>> Sprachen-Umschalter im Poolshop anzeigen</label>
            <p class="hint" style="margin:0.35rem 0 0;">Deaktivieren, wenn Besucher die Sprache nicht selbst wählen sollen. Die Standard-Sprache wird weiterhin verwendet.</p>
        </div>
        <h3>Referenzen aus CRM</h3>
        <div class="form-group"><label><input type="checkbox" name="references_from_projects" value="1" <?php echo ($site['references_from_projects'] ?? '0') === '1' ? 'checked' : ''; ?>> Referenzprojekte aus dem CRM auf der Website anzeigen</label></div>
        <p class="hint">Im Projektformular „Referenzprojekt“ aktivieren und Fotos hinterlegen. Optional unten CMS-Seiten synchronisieren.</p>
        <div class="form-group"><label><input type="checkbox" name="sync_references" value="1"> Beim Speichern Referenz-Seiten aus Projekten erzeugen</label></div>
        <button type="submit" class="btn btn-primary">Speichern</button>
    </form>
</main>
<?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
