<?php
require_once __DIR__ . '/cms_auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/website.class.php';

initDatabase();
cms_require_access();

$site = WebsiteCms::getSiteSettings();
$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_homepage'])) {
    try {
        $sections = [
            'konfiguratoren_title' => trim((string) ($_POST['konfiguratoren_title'] ?? '')),
            'konfiguratoren_lead' => trim((string) ($_POST['konfiguratoren_lead'] ?? '')),
            'hero_cta_primary' => trim((string) ($_POST['hero_cta_primary'] ?? '')),
            'hero_cta_secondary' => trim((string) ($_POST['hero_cta_secondary'] ?? '')),
            'contact_block' => [
                'enabled' => !empty($_POST['contact_enabled']),
                'title' => trim((string) ($_POST['contact_title'] ?? '')),
                'lead' => trim((string) ($_POST['contact_lead'] ?? '')),
                'aside_title' => trim((string) ($_POST['contact_aside_title'] ?? '')),
                'aside_intro' => trim((string) ($_POST['contact_aside_intro'] ?? '')),
                'image' => trim((string) ($_POST['contact_image'] ?? '')),
            ],
        ];
        WebsiteCms::saveSiteSettings([
            'homepage_mode' => (string) ($_POST['homepage_mode'] ?? 'landing'),
            'homepage_page_slug' => trim((string) ($_POST['homepage_page_slug'] ?? '')),
            'homepage_sections_json' => json_encode($sections, JSON_UNESCAPED_UNICODE),
            'homepage_variants_json' => trim((string) ($_POST['homepage_variants_json'] ?? '{}')),
        ]);
        $success = 'Startseite gespeichert.';
        $site = WebsiteCms::getSiteSettings();
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

$sec = $site['homepage_sections'] ?? [];
$cb = is_array($sec['contact_block'] ?? null) ? $sec['contact_block'] : [];
$pages = WebsiteCms::getPagesAdmin('published');
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <title>Startseite – CMS</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <link rel="stylesheet" href="assets/media-picker.css">
</head>
<body>
<?php include __DIR__ . '/../../templates/header.php'; ?>
<?php include __DIR__ . '/../../templates/navigation.php'; ?>
<main class="main-content">
    <div class="page-header">
        <h1>Startseite</h1>
        <a href="index.php" class="btn btn-secondary">← CMS</a>
    </div>
    <?php if ($success): ?><div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>

    <form method="post" style="max-width:820px;padding:1.25rem;border:1px solid #ddd;border-radius:8px;background:#fff;">
        <input type="hidden" name="save_homepage" value="1">
        <div class="form-group">
            <label>Startseiten-Modus</label>
            <select name="homepage_mode" class="form-control">
                <option value="landing" <?php echo ($site['homepage_mode'] ?? '') === 'landing' ? 'selected' : ''; ?>>Landing (Hero + Konfiguratoren)</option>
                <option value="page" <?php echo ($site['homepage_mode'] ?? '') === 'page' ? 'selected' : ''; ?>>CMS-Seite anzeigen</option>
            </select>
        </div>
        <div class="form-group">
            <label>CMS-Seite (wenn Modus „CMS-Seite“)</label>
            <select name="homepage_page_slug" class="form-control">
                <option value="">— wählen —</option>
                <?php foreach ($pages as $p): ?>
                    <option value="<?php echo htmlspecialchars($p['slug']); ?>" <?php echo ($site['homepage_page_slug'] ?? '') === $p['slug'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($p['title']); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <h3>Hero &amp; Konfiguratoren</h3>
        <div class="form-group"><label>Konfiguratoren-Überschrift</label>
            <input name="konfiguratoren_title" class="form-control" value="<?php echo htmlspecialchars($sec['konfiguratoren_title'] ?? ''); ?>"></div>
        <div class="form-group"><label>Konfiguratoren-Text</label>
            <textarea name="konfiguratoren_lead" class="form-control" rows="2"><?php echo htmlspecialchars($sec['konfiguratoren_lead'] ?? ''); ?></textarea></div>
        <div class="form-row">
            <div class="form-group"><label>Button „Jetzt starten“</label>
                <input name="hero_cta_primary" class="form-control" value="<?php echo htmlspecialchars($sec['hero_cta_primary'] ?? ''); ?>"></div>
            <div class="form-group"><label>Button „Mehr erfahren“</label>
                <input name="hero_cta_secondary" class="form-control" value="<?php echo htmlspecialchars($sec['hero_cta_secondary'] ?? ''); ?>"></div>
        </div>
        <h3>Kontaktblock (Landing)</h3>
        <div class="form-group"><label><input type="checkbox" name="contact_enabled" value="1" <?php echo !empty($cb['enabled']) ? 'checked' : ''; ?>> Kontaktblock auf Startseite</label></div>
        <div class="form-group"><label>Titel</label><input name="contact_title" class="form-control" value="<?php echo htmlspecialchars($cb['title'] ?? ''); ?>"></div>
        <div class="form-group"><label>Lead-Text</label><textarea name="contact_lead" class="form-control" rows="2"><?php echo htmlspecialchars($cb['lead'] ?? ''); ?></textarea></div>
        <div class="form-group"><label>Seitenleiste – Überschrift</label><input name="contact_aside_title" class="form-control" value="<?php echo htmlspecialchars($cb['aside_title'] ?? ''); ?>"></div>
        <div class="form-group"><label>Seitenleiste – Text</label><textarea name="contact_aside_intro" class="form-control" rows="2"><?php echo htmlspecialchars($cb['aside_intro'] ?? ''); ?></textarea></div>
        <div class="form-group">
            <label>Kontakt-Hero-Bild (URL)</label>
            <div style="display:flex;gap:8px;"><input name="contact_image" id="hp-contact-image" class="form-control" value="<?php echo htmlspecialchars($cb['image'] ?? ''); ?>">
            <button type="button" class="btn btn-secondary" id="hp-contact-image-pick">Medien</button></div>
        </div>
        <p class="hint">Hero-Slider und Checkliste: <a href="../pool_shop/index.php">Pool-Konfigurator → Startseite</a></p>
        <h3>A/B-Sektionen (Varianten)</h3>
        <div class="form-group">
            <label>Varianten-JSON</label>
            <textarea name="homepage_variants_json" class="form-control" rows="6" placeholder='{"B":{"hero_cta_primary":"Variante B"}}'><?php echo htmlspecialchars(json_encode($site['homepage_variants'] ?? [], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)); ?></textarea>
            <p class="hint">Schlüssel = Variantenname (z. B. A, B). Besucher erhalten zufällig eine Variante (Cookie <code>pl_home_variant</code>).</p>
        </div>
        <button type="submit" class="btn btn-primary">Speichern</button>
    </form>
</main>
<script src="assets/media-picker.js"></script>
<script>
document.getElementById('hp-contact-image-pick')?.addEventListener('click', () => {
  WebsiteMediaPicker.open({ title: 'Kontakt-Bild', onSelect(it) { document.getElementById('hp-contact-image').value = it.public_url; } });
});
</script>
<?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
