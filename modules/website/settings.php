<?php
require_once __DIR__ . '/cms_auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/website.class.php';
require_once __DIR__ . '/website_media.class.php';

initDatabase();
cms_require_access();

$site = WebsiteCms::getSiteSettings();
$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_site'])) {
    try {
        if (!empty($_FILES['logo_file']['tmp_name'])) {
            $up = WebsiteMedia::handleUpload($_FILES['logo_file'], isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null, 'Logo', 'Website-Logo');
            if (!$up['ok']) {
                throw new RuntimeException($up['message'] ?? 'Logo-Upload fehlgeschlagen');
            }
            $_POST['logo_url'] = $up['media']['public_url'] ?? $_POST['logo_url'] ?? '';
        }
        WebsiteCms::saveSiteSettings($_POST);
        $success = 'Website-Einstellungen gespeichert.';
        $site = WebsiteCms::getSiteSettings();
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <title>Website – Einstellungen</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
</head>
<body>
<?php include __DIR__ . '/../../templates/header.php'; ?>
<?php include __DIR__ . '/../../templates/navigation.php'; ?>

<main class="main-content">
    <div class="page-header">
        <h1>Website-Einstellungen</h1>
        <a href="index.php" class="btn btn-secondary">← CMS</a>
    </div>
    <?php if ($success): ?><div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>

    <form method="post" enctype="multipart/form-data" style="max-width:720px;padding:1.25rem;border:1px solid #ddd;border-radius:8px;background:#fff;">
        <input type="hidden" name="save_site" value="1">
        <div class="form-group">
            <label>Website-Name</label>
            <input name="site_name" class="form-control" value="<?php echo htmlspecialchars($site['site_name']); ?>">
        </div>
        <div class="form-group">
            <label>Logo (Pfad oder URL)</label>
            <input name="logo_url" class="form-control" value="<?php echo htmlspecialchars($site['logo_url']); ?>" placeholder="images/logo.png">
            <?php
            $logoPreview = $site['logo_url'] ?? '';
            if ($logoPreview && !preg_match('#^https?://#i', $logoPreview)) {
                $logoPreview = '../../poolshop/' . ltrim(str_replace('../', '', $logoPreview), '/');
            }
            if ($logoPreview): ?>
                <p style="margin-top:8px;"><img src="<?php echo htmlspecialchars($logoPreview); ?>" alt="Logo" style="max-height:72px;max-width:220px;border:1px solid #ddd;padding:4px;background:#fff;"></p>
            <?php endif; ?>
        </div>
        <div class="form-group">
            <label>Logo hochladen (ersetzt Pfad oben)</label>
            <input type="file" name="logo_file" accept="image/jpeg,image/png,image/gif,image/webp,image/svg+xml">
            <p class="hint">Oder Bild in der <a href="media.php">Medienbibliothek</a> hochladen und URL eintragen.</p>
        </div>
        <div class="form-group">
            <label>Footer-Text / Tagline</label>
            <textarea name="tagline" class="form-control" rows="3"><?php echo htmlspecialchars($site['tagline']); ?></textarea>
        </div>
        <div class="form-group">
            <label>Button „Beratungstermin“</label>
            <input name="beratung_label" class="form-control" value="<?php echo htmlspecialchars($site['beratung_label']); ?>">
        </div>
        <h3>Kontakt (Footer & Kontaktseite)</h3>
        <div class="form-group">
            <label>Adresse</label>
            <input name="contact_street" class="form-control" value="<?php echo htmlspecialchars($site['contact_street']); ?>">
        </div>
        <div class="form-row">
            <div class="form-group">
                <label>Telefon</label>
                <input name="contact_phone" class="form-control" value="<?php echo htmlspecialchars($site['contact_phone']); ?>">
            </div>
            <div class="form-group">
                <label>E-Mail</label>
                <input name="contact_email" class="form-control" type="email" value="<?php echo htmlspecialchars($site['contact_email']); ?>">
            </div>
        </div>
        <div class="form-group">
            <label>Öffnungszeiten</label>
            <input name="contact_hours" class="form-control" value="<?php echo htmlspecialchars($site['contact_hours']); ?>">
        </div>
        <div class="form-group">
            <label>Footer-Rechtshinweis</label>
            <textarea name="footer_legal" class="form-control" rows="2"><?php echo htmlspecialchars($site['footer_legal']); ?></textarea>
        </div>
        <p class="hint">Hero-Texte und Checkliste des Konfigurators: <a href="../pool_shop/index.php">Produktkonfigurator</a></p>
        <button type="submit" class="btn btn-primary">Speichern</button>
    </form>
</main>
<?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
