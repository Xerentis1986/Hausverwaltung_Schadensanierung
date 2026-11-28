<?php
require_once __DIR__ . '/cms_auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/website.class.php';

initDatabase();
cms_require_access();

if (isset($_GET['delete'])) {
    WebsiteCms::deletePage((int) $_GET['delete']);
    header('Location: pages.php?success=Seite+gelöscht');
    exit;
}

if (isset($_GET['duplicate'])) {
    try {
        $newId = WebsiteCms::duplicatePage((int) $_GET['duplicate']);
        header('Location: page_form.php?id=' . $newId . '&success=1');
        exit;
    } catch (Throwable $e) {
        header('Location: pages.php?success=' . urlencode('Duplizieren fehlgeschlagen: ' . $e->getMessage()));
        exit;
    }
}

$status = $_GET['status'] ?? '';
$pages = db()->tableExists('website_pages') ? WebsiteCms::getPagesAdmin($status ?: null) : [];
$success = $_GET['success'] ?? '';
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <title>Website – Seiten</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
</head>
<body>
<?php include __DIR__ . '/../../templates/header.php'; ?>
<?php include __DIR__ . '/../../templates/navigation.php'; ?>

<main class="main-content">
    <div class="page-header">
        <h1>Seiten</h1>
        <div>
            <a href="index.php" class="btn btn-secondary">← CMS</a>
            <a href="page_form.php" class="btn btn-primary">+ Neue Seite</a>
        </div>
    </div>
    <p class="hint">Veröffentlichte Seiten erscheinen im öffentlichen Webshop (über das Menü oder unter <code>#/seite/ihr-slug</code>). Legen Sie die Navigation unter <a href="menus.php">Menüs</a> fest.</p>
    <?php if ($success): ?><div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div><?php endif; ?>

    <form method="get" class="filter-bar" style="margin-bottom:1rem;">
        <label>Status</label>
        <select name="status" onchange="this.form.submit()">
            <option value="">Alle</option>
            <option value="published" <?php echo $status === 'published' ? 'selected' : ''; ?>>Veröffentlicht</option>
            <option value="draft" <?php echo $status === 'draft' ? 'selected' : ''; ?>>Entwurf</option>
            <option value="scheduled" <?php echo $status === 'scheduled' ? 'selected' : ''; ?>>Geplant</option>
        </select>
    </form>

    <table class="data-table">
        <thead>
        <tr>
            <th>Titel</th>
            <th>URL-Slug</th>
            <th>Sprache</th>
            <th>Typ</th>
            <th>Status</th>
            <th></th>
        </tr>
        </thead>
        <tbody>
        <?php foreach ($pages as $p): ?>
            <tr>
                <td><?php echo htmlspecialchars($p['title']); ?></td>
                <td><code>#page/<?php echo htmlspecialchars($p['slug']); ?></code></td>
                <td><?php echo htmlspecialchars((string) ($p['locale'] ?? 'de')); ?></td>
                <td><?php echo htmlspecialchars($p['page_type']); ?></td>
                <td><?php echo $p['status'] === 'published' ? 'Veröffentlicht' : 'Entwurf'; ?></td>
                <td class="actions">
                    <a href="page_form.php?id=<?php echo (int) $p['id']; ?>">Bearbeiten</a>
                    ·
                    <a href="pages.php?duplicate=<?php echo (int) $p['id']; ?>">Duplizieren</a>
                    ·
                    <a href="pages.php?delete=<?php echo (int) $p['id']; ?>" class="text-danger" onclick="return confirm('Seite löschen?');">Löschen</a>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php if (!$pages): ?><p class="text-muted">Noch keine Seiten. Nach DB-Update 2.26.0 werden Impressum, AGB usw. automatisch angelegt.</p><?php endif; ?>
</main>
<?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
