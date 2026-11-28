<?php
require_once __DIR__ . '/cms_auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/website.class.php';

initDatabase();
cms_require_access();

$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$row = $id ? (WebsiteCms::getSnippetsAdmin() ? array_values(array_filter(WebsiteCms::getSnippetsAdmin(), fn($s) => (int)$s['id'] === $id))[0] ?? null : null) : null;
if ($id && !$row) {
    $row = db()->fetchOne('SELECT * FROM website_snippets WHERE id = ?', [$id]);
}
$error = '';
if (isset($_GET['delete'])) {
    WebsiteCms::deleteSnippet((int) $_GET['delete']);
    header('Location: snippets.php?success=Gelöscht');
    exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $newId = WebsiteCms::saveSnippet($_POST, $id ?: null);
        header('Location: snippets.php?id=' . $newId . '&success=1');
        exit;
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}
$d = $row ?: ['title' => '', 'slug' => '', 'content_html' => ''];
$success = !empty($_GET['success']);
$list = WebsiteCms::getSnippetsAdmin();
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <title>Snippets – CMS</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
</head>
<body>
<?php include __DIR__ . '/../../templates/header.php'; ?>
<?php include __DIR__ . '/../../templates/navigation.php'; ?>
<main class="main-content">
    <div class="page-header">
        <h1>Snippets (Bausteine)</h1>
        <a href="index.php" class="btn btn-secondary">← CMS</a>
    </div>
    <?php if ($success): ?><div class="alert alert-success">Gespeichert.</div><?php endif; ?>
    <?php if ($error): ?><div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>
    <p class="hint">In Seiten einbinden: <code>[[snippet:slug]]</code></p>
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:1rem;">
        <div>
            <h2>Liste</h2>
            <ul>
                <?php foreach ($list as $s): ?>
                    <li><a href="snippets.php?id=<?php echo (int)$s['id']; ?>"><?php echo htmlspecialchars($s['title']); ?></a> <code><?php echo htmlspecialchars($s['slug']); ?></code></li>
                <?php endforeach; ?>
            </ul>
            <a href="snippets.php" class="btn btn-secondary">+ Neu</a>
        </div>
        <form method="post" style="padding:1rem;border:1px solid #ddd;border-radius:8px;background:#fff;">
            <div class="form-group"><label>Titel</label><input name="title" class="form-control" required value="<?php echo htmlspecialchars($d['title']); ?>"></div>
            <div class="form-group"><label>Slug</label><input name="slug" class="form-control" required value="<?php echo htmlspecialchars($d['slug']); ?>"></div>
            <div class="form-group"><label>Inhalt (HTML)</label><textarea name="content_html" class="form-control" rows="10"><?php echo htmlspecialchars($d['content_html']); ?></textarea></div>
            <button type="submit" class="btn btn-primary">Speichern</button>
            <?php if ($id): ?><a href="snippets.php?delete=<?php echo $id; ?>" class="btn btn-danger" onclick="return confirm('Löschen?');">Löschen</a><?php endif; ?>
        </form>
    </div>
</main>
<?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
