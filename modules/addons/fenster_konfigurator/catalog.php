<?php
/**
 * Katalog-Verwaltung (Admin)
 */
require_once __DIR__ . '/../../auth.php';
require_once __DIR__ . '/../../../db/database.php';
require_once __DIR__ . '/includes/FensterKonfigurator.php';

initDatabase();
Auth::requireAdmin();
FensterKonfigurator::ensureSchema();

$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'add') {
        $category = (string) ($_POST['category'] ?? '');
        $code = preg_replace('/[^a-z0-9_]/', '', (string) ($_POST['code'] ?? ''));
        $label = trim((string) ($_POST['label'] ?? ''));
        if ($code === '' || $label === '') {
            $error = 'Code und Bezeichnung sind Pflicht.';
        } else {
            try {
                db()->insert('fk_catalog_items', [
                    'category' => $category,
                    'code' => $code,
                    'label' => $label,
                    'parent_id' => !empty($_POST['parent_id']) ? (int) $_POST['parent_id'] : null,
                    'sort_order' => (int) ($_POST['sort_order'] ?? 0),
                    'is_active' => 1,
                ]);
                $message = 'Eintrag angelegt.';
            } catch (Throwable $e) {
                $error = $e->getMessage();
            }
        }
    }
    if ($action === 'toggle' && !empty($_POST['id'])) {
        $row = db()->fetchOne('SELECT is_active FROM fk_catalog_items WHERE id = ?', [(int) $_POST['id']]);
        if ($row) {
            db()->update('fk_catalog_items', ['is_active' => (int) $row['is_active'] ? 0 : 1], 'id = ?', [(int) $_POST['id']]);
            $message = 'Status geändert.';
        }
    }
}

$filter = (string) ($_GET['category'] ?? 'manufacturer');
$items = FensterKonfigurator::getCatalogByCategory($filter);
$manufacturers = FensterKonfigurator::getCatalogByCategory('manufacturer');
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <title>Katalog – Fenster & Beschattung</title>
    <link rel="stylesheet" href="../../../assets/css/style.css">
</head>
<body>
<?php include __DIR__ . '/../../../templates/header.php'; ?>
<?php include __DIR__ . '/../../../templates/navigation.php'; ?>

<main class="main-content">
    <div class="page-header">
        <h1>Katalog</h1>
        <a href="index.php" class="btn btn-secondary">← Zurück</a>
    </div>
    <?php if ($message): ?><div class="alert alert-success"><?php echo htmlspecialchars($message); ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>

    <div class="form-row" style="margin-bottom:16px;">
        <?php foreach (FensterKonfigurator::CATEGORIES as $cat): ?>
            <a href="?category=<?php echo urlencode($cat); ?>" class="btn btn-sm <?php echo $filter === $cat ? 'btn-primary' : 'btn-secondary'; ?>"><?php echo htmlspecialchars($cat); ?></a>
        <?php endforeach; ?>
    </div>

    <div class="card" style="padding:16px;margin-bottom:20px;">
        <h3>Neuer Eintrag (<?php echo htmlspecialchars($filter); ?>)</h3>
        <form method="post" class="form-row">
            <input type="hidden" name="action" value="add">
            <input type="hidden" name="category" value="<?php echo htmlspecialchars($filter); ?>">
            <div class="form-group"><label>Code</label><input type="text" name="code" pattern="[a-z][a-z0-9_]*" required placeholder="z. B. internorm"></div>
            <div class="form-group"><label>Bezeichnung</label><input type="text" name="label" required></div>
            <?php if ($filter === 'profile_system'): ?>
            <div class="form-group"><label>Hersteller</label>
                <select name="parent_id">
                    <option value="">—</option>
                    <?php foreach ($manufacturers as $m): ?>
                    <option value="<?php echo (int) $m['id']; ?>"><?php echo htmlspecialchars($m['label']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php endif; ?>
            <div class="form-group"><label>Sortierung</label><input type="number" name="sort_order" value="50"></div>
            <div class="form-group" style="align-self:flex-end;"><button type="submit" class="btn btn-primary">Hinzufügen</button></div>
        </form>
    </div>

    <table class="data-table">
        <thead><tr><th>Code</th><th>Label</th><th>Parent</th><th>Aktiv</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($items as $item): ?>
        <tr>
            <td><code><?php echo htmlspecialchars($item['code']); ?></code></td>
            <td><?php echo htmlspecialchars($item['label']); ?></td>
            <td><?php echo (int) ($item['parent_id'] ?? 0) ?: '—'; ?></td>
            <td><?php echo !empty($item['is_active']) ? 'Ja' : 'Nein'; ?></td>
            <td>
                <form method="post" style="display:inline;">
                    <input type="hidden" name="action" value="toggle">
                    <input type="hidden" name="id" value="<?php echo (int) $item['id']; ?>">
                    <button type="submit" class="btn btn-sm btn-secondary">Umschalten</button>
                </form>
            </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</main>
<?php include __DIR__ . '/../../../templates/footer.php'; ?>
</body>
</html>
