<?php
require_once __DIR__ . '/cms_auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/website.class.php';

initDatabase();
cms_require_access();

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_skin'])) {
    try {
        WebsiteCms::deleteCustomStorefront((string) $_POST['delete_skin']);
        $success = 'Eigenes Design gelöscht.';
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['upload_skin'])) {
    try {
        $slug = strtolower(trim((string) ($_POST['slug'] ?? '')));
        $label = trim((string) ($_POST['label'] ?? ''));
        $desc = trim((string) ($_POST['desc'] ?? ''));
        $css = '';
        if (!empty($_FILES['css_file']['tmp_name']) && is_uploaded_file($_FILES['css_file']['tmp_name'])) {
            $name = strtolower((string) ($_FILES['css_file']['name'] ?? ''));
            if (substr($name, -4) !== '.css') {
                throw new InvalidArgumentException('Bitte eine .css-Datei hochladen.');
            }
            $css = (string) file_get_contents($_FILES['css_file']['tmp_name']);
        } else {
            $css = (string) ($_POST['css_source'] ?? '');
        }
        if (trim($css) === '') {
            throw new InvalidArgumentException('Keine CSS-Datei und kein CSS-Text.');
        }
        WebsiteCms::saveCustomStorefront($slug, $label !== '' ? $label : $slug, $css, $desc);
        $success = 'Design „' . $slug . '“ gespeichert. Unter Website / CMS aktivieren.';
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

$example = is_file(__DIR__ . '/../../webshop/skins/beispiel.css')
    ? (string) file_get_contents(__DIR__ . '/../../webshop/skins/beispiel.css')
    : '';
$custom = WebsiteCms::customStorefrontSkins();
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <title>Eigene Webshop-Designs</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
</head>
<body>
<?php include __DIR__ . '/../../templates/header.php'; ?>
<?php include __DIR__ . '/../../templates/navigation.php'; ?>
<main class="main-content">
    <div class="page-header">
        <h1>Eigene Webshop-Designs</h1>
        <div>
            <a href="index.php" class="btn btn-secondary">← CMS</a>
            <a href="../../webshop/skins/beispiel.css" class="btn btn-secondary" download>Vorlage herunterladen</a>
        </div>
    </div>
    <?php if ($success): ?><div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>

    <p class="hint">Sie programmieren CSS für die bestehenden Shop-Klassen (<code>.ws-header</code>, <code>.ws-card</code>, <code>.ws-btn</code> …) und laden die Datei hoch. Wichtig: Selektoren mit <code>html[data-ws-skin="ihr-slug"]</code> schreiben, sonst gilt das Design global.</p>

    <form method="post" enctype="multipart/form-data" style="max-width:760px;padding:1.25rem;border:1px solid #ddd;border-radius:8px;background:#fff;margin-bottom:1.5rem;">
        <input type="hidden" name="upload_skin" value="1">
        <h3 style="margin-top:0;">Design hochladen</h3>
        <div class="form-row">
            <div class="form-group">
                <label>Interner Name (Slug)</label>
                <input name="slug" class="form-control" required pattern="[a-z0-9-]{2,32}" placeholder="z. B. sommer-2026">
            </div>
            <div class="form-group">
                <label>Anzeigename</label>
                <input name="label" class="form-control" placeholder="Sommer 2026">
            </div>
        </div>
        <div class="form-group">
            <label>Kurzbeschreibung</label>
            <input name="desc" class="form-control" placeholder="Helles Saison-Layout">
        </div>
        <div class="form-group">
            <label>CSS-Datei (.css)</label>
            <input type="file" name="css_file" accept=".css,text/css">
        </div>
        <div class="form-group">
            <label>oder CSS direkt einfügen</label>
            <textarea name="css_source" class="form-control" rows="12" placeholder="<?php echo htmlspecialchars(substr($example, 0, 400)); ?>"></textarea>
        </div>
        <button type="submit" class="btn btn-primary">Speichern</button>
    </form>

    <h3>Hochgeladene Designs</h3>
    <?php if (!$custom): ?>
        <p class="text-muted">Noch keine eigenen Designs.</p>
    <?php else: ?>
        <table class="data-table">
            <thead><tr><th>Slug</th><th>Name</th><th>Beschreibung</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($custom as $slug => $meta): ?>
                <tr>
                    <td><code><?php echo htmlspecialchars($slug); ?></code></td>
                    <td><?php echo htmlspecialchars((string) $meta['label']); ?></td>
                    <td><?php echo htmlspecialchars((string) $meta['desc']); ?></td>
                    <td>
                        <form method="post" style="display:inline" onsubmit="return confirm('Design löschen?');">
                            <input type="hidden" name="delete_skin" value="<?php echo htmlspecialchars($slug); ?>">
                            <button type="submit" class="btn btn-secondary">Löschen</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</main>
<?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
