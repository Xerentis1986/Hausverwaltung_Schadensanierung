<?php

require_once __DIR__ . '/includes/pos_layout.php';
require_once __DIR__ . '/pos.service.class.php';
require_once __DIR__ . '/../articles/article.class.php';

pos_bootstrap();

$message = trim((string) ($_GET['success'] ?? ''));
$error = trim((string) ($_GET['error'] ?? ''));

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['sync_article_id'])) {
    $r = PosService::syncArticle((int) $_POST['sync_article_id']);
    $param = $r['success'] ? 'success' : 'error';
    header('Location: articles.php?' . $param . '=' . urlencode((string) $r['message']));
    exit;
}

$search = trim((string) ($_GET['search'] ?? ''));
$filters = ['search' => $search, 'is_active' => 1, 'is_service' => 0];
$articles = Article::getAll($filters, 100, 0);
$ids = array_map(static fn($a) => (int) $a['id'], $articles);
$hcMap = PosService::getArticleHelloCashMap($ids);

pos_layout_start('articles', 'Artikel');

pos_page_header('Artikel', [
    '<a href="../articles/form.php" class="btn btn-primary">Neuer Artikel</a>',
    '<a href="sync.php" class="btn btn-secondary">HelloCash Sync</a>',
    '<a href="../articles/index.php" class="btn btn-secondary" target="_blank">Vollständige Verwaltung</a>',
]);
?>

<?php if ($message !== ''): ?><div class="alert alert-success"><?php echo htmlspecialchars($message); ?></div><?php endif; ?>
<?php if ($error !== ''): ?><div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>

<form method="GET" class="form-row hc-pos-form-row" style="margin-bottom:16px;">
    <div class="form-group"><label>Suche</label><input type="search" name="search" value="<?php echo htmlspecialchars($search); ?>" placeholder="Name, Nummer, Barcode…"></div>
    <button type="submit" class="btn btn-secondary">Suchen</button>
</form>

<div class="data-table-container">
    <table class="data-table">
        <thead>
            <tr>
                <th>Nr.</th>
                <th>Bezeichnung</th>
                <th>Preis</th>
                <th>Bestand</th>
                <th>HelloCash</th>
                <th>Aktionen</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($articles as $a): ?>
                <tr>
                    <td><?php echo htmlspecialchars($a['article_number'] ?? ''); ?></td>
                    <td><?php echo htmlspecialchars($a['name'] ?? ''); ?></td>
                    <td><?php echo number_format((float) ($a['selling_price'] ?? 0), 2, ',', '.'); ?> €</td>
                    <td><?php echo htmlspecialchars((string) ($a['stock_quantity'] ?? '0')); ?></td>
                    <td><?php echo !empty($hcMap[(int) $a['id']]) ? '<span class="badge badge-success">Sync #' . htmlspecialchars($hcMap[(int) $a['id']]) . '</span>' : '<span class="badge">Nicht sync</span>'; ?></td>
                    <td class="actions">
                        <a href="../articles/form.php?id=<?php echo (int) $a['id']; ?>" class="btn btn-sm btn-secondary">Bearbeiten</a>
                        <?php if (PosSettings::isConfigured()): ?>
                            <form method="POST" style="display:inline;">
                                <input type="hidden" name="sync_article_id" value="<?php echo (int) $a['id']; ?>">
                                <button type="submit" class="btn btn-sm btn-primary">→ HC</button>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if ($articles === []): ?>
                <tr><td colspan="6" class="hint">Keine Artikel gefunden.</td></tr>
            <?php endif; ?>
        </tbody>
    </table>
</div>

<?php pos_layout_end(); ?>
