<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/mehrlager_bootstrap.php';
mehrlager_bootstrap();

$warehouses = MehrlagerService::listWarehouses(true);
$articles = db()->fetchAll('SELECT id, article_number, name FROM articles WHERE is_active = 1 ORDER BY article_number LIMIT 500');
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $r = MehrlagerService::createTransfer($_POST, (int) ($_SESSION['user_id'] ?? 0));
    if (!empty($r['success'])) {
        header('Location: view.php?id=' . (int) $r['id'] . '&success=' . urlencode($r['message']));
        exit;
    }
    $error = $r['message'];
}

$pageTitle = 'Neue Umlagerung';
$activeNav = 'transfer';
include __DIR__ . '/includes/mehrlager_layout_top.php';
?>

<?php if ($error !== ''): ?>
<div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
<?php endif; ?>

<?php if (count($warehouses) < 2): ?>
<div class="alert alert-info">Für Umlagerungen brauchen Sie mindestens zwei aktive Lagerorte. <a href="index.php">Lagerorte anlegen</a></div>
<?php else: ?>

<section class="mehrlager-card">
    <h2>Umlagerungsbeleg</h2>
    <p class="hint">Wählen Sie Quell- und Ziellager sowie Positionen. Der Beleg startet als Entwurf und wird erst beim Buchen wirksam.</p>
    <form method="post">
        <div class="mehrlager-form-inline" style="margin-bottom:1rem;">
            <label>Von-Lager
                <select name="from_warehouse_id" required>
                    <option value="">— wählen —</option>
                    <?php foreach ($warehouses as $w): ?>
                    <option value="<?php echo (int) $w['id']; ?>"><?php echo htmlspecialchars($w['code'] . ' · ' . $w['name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Nach-Lager
                <select name="to_warehouse_id" required>
                    <option value="">— wählen —</option>
                    <?php foreach ($warehouses as $w): ?>
                    <option value="<?php echo (int) $w['id']; ?>"><?php echo htmlspecialchars($w['code'] . ' · ' . $w['name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label style="grid-column:1/-1;">Notiz
                <textarea name="notes" rows="2" placeholder="optional"></textarea>
            </label>
        </div>

        <h3>Positionen</h3>
        <div class="data-table-container">
            <table class="data-table">
                <thead>
                    <tr><th>Artikel</th><th style="width:140px;">Menge</th></tr>
                </thead>
                <tbody>
                <?php for ($i = 0; $i < 8; $i++): ?>
                    <tr>
                        <td>
                            <select name="lines[<?php echo $i; ?>][article_id]" style="width:100%;">
                                <option value="">— Position <?php echo $i + 1; ?> —</option>
                                <?php foreach ($articles as $a): ?>
                                <option value="<?php echo (int) $a['id']; ?>"><?php echo htmlspecialchars($a['article_number'] . ' – ' . $a['name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                        <td>
                            <input type="number" step="0.001" min="0" name="lines[<?php echo $i; ?>][quantity]" placeholder="0">
                        </td>
                    </tr>
                <?php endfor; ?>
                </tbody>
            </table>
        </div>
        <div style="margin-top:1rem;display:flex;gap:8px;">
            <button type="submit" class="btn btn-primary">Beleg anlegen</button>
            <a href="index.php" class="btn btn-secondary">Abbrechen</a>
        </div>
    </form>
</section>
<?php endif; ?>

<?php include __DIR__ . '/includes/mehrlager_layout_bottom.php'; ?>
