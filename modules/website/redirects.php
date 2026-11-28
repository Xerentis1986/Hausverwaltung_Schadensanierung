<?php
require_once __DIR__ . '/cms_auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/website.class.php';

initDatabase();
cms_require_access();

$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$row = $id ? db()->fetchOne('SELECT * FROM website_redirects WHERE id = ?', [$id]) : null;
if (isset($_GET['delete'])) {
    WebsiteCms::deleteRedirect((int) $_GET['delete']);
    header('Location: redirects.php');
    exit;
}
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        WebsiteCms::saveRedirect($_POST, $id ?: null);
        header('Location: redirects.php?success=1');
        exit;
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}
$list = WebsiteCms::getRedirectsAdmin();
$d = $row ?: ['from_path' => '', 'to_url' => '', 'status_code' => 301, 'is_active' => 1];
?>
<!DOCTYPE html>
<html lang="de">
<head><meta charset="UTF-8"><title>Weiterleitungen</title><link rel="stylesheet" href="../../assets/css/style.css"></head>
<body>
<?php include __DIR__ . '/../../templates/header.php'; ?>
<?php include __DIR__ . '/../../templates/navigation.php'; ?>
<main class="main-content">
    <div class="page-header"><h1>Weiterleitungen (301)</h1><a href="index.php" class="btn btn-secondary">← CMS</a></div>
    <?php if (!empty($_GET['success'])): ?><div class="alert alert-success">Gespeichert.</div><?php endif; ?>
    <?php if ($error): ?><div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>
    <table class="data-table"><thead><tr><th>Von</th><th>Nach</th><th>Aktiv</th><th></th></tr></thead><tbody>
    <?php foreach ($list as $r): ?>
        <tr><td><code><?php echo htmlspecialchars($r['from_path']); ?></code></td><td><?php echo htmlspecialchars($r['to_url']); ?></td><td><?php echo $r['is_active'] ? 'Ja' : 'Nein'; ?></td>
        <td><a href="redirects.php?id=<?php echo (int)$r['id']; ?>">Bearbeiten</a> · <a href="redirects.php?delete=<?php echo (int)$r['id']; ?>" onclick="return confirm('Löschen?');">Löschen</a></td></tr>
    <?php endforeach; ?>
    </tbody></table>
    <form method="post" style="max-width:640px;margin-top:1rem;padding:1rem;border:1px solid #ddd;border-radius:8px;background:#fff;">
        <h3><?php echo $id ? 'Bearbeiten' : 'Neue Weiterleitung'; ?></h3>
        <div class="form-group"><label>Von-Pfad (ohne #)</label><input name="from_path" class="form-control" placeholder="page/alter-slug" value="<?php echo htmlspecialchars($d['from_path']); ?>"></div>
        <div class="form-group"><label>Ziel (#page/slug oder URL)</label><input name="to_url" class="form-control" value="<?php echo htmlspecialchars($d['to_url']); ?>"></div>
        <div class="form-group"><label><input type="checkbox" name="is_active" value="1" <?php echo !empty($d['is_active']) ? 'checked' : ''; ?>> Aktiv</label></div>
        <button type="submit" class="btn btn-primary">Speichern</button>
    </form>
</main>
<?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
