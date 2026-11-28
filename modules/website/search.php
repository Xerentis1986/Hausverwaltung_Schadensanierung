<?php
require_once __DIR__ . '/cms_auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/website.class.php';

initDatabase();
cms_require_access();

$q = trim((string) ($_GET['q'] ?? ''));
$results = $q !== '' ? WebsiteCms::search($q) : [];
?>
<!DOCTYPE html>
<html lang="de">
<head><meta charset="UTF-8"><title>Suche – CMS</title><link rel="stylesheet" href="../../assets/css/style.css"></head>
<body>
<?php include __DIR__ . '/../../templates/header.php'; ?>
<?php include __DIR__ . '/../../templates/navigation.php'; ?>
<main class="main-content">
    <div class="page-header"><h1>CMS-Suche</h1><a href="index.php" class="btn btn-secondary">← CMS</a></div>
    <form method="get" style="margin-bottom:1rem;display:flex;gap:8px;">
        <input name="q" class="form-control" style="max-width:400px;" value="<?php echo htmlspecialchars($q); ?>" placeholder="Seiten, Snippets, Medien…">
        <button type="submit" class="btn btn-primary">Suchen</button>
    </form>
    <?php if ($q !== '' && $results === []): ?><p>Keine Treffer.</p><?php endif; ?>
    <ul>
        <?php foreach ($results as $r): ?>
            <li><strong><?php echo htmlspecialchars($r['type']); ?></strong>: <a href="<?php echo htmlspecialchars($r['url']); ?>"><?php echo htmlspecialchars($r['title']); ?></a> <span class="hint"><?php echo htmlspecialchars($r['meta'] ?? ''); ?></span></li>
        <?php endforeach; ?>
    </ul>
</main>
<?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
