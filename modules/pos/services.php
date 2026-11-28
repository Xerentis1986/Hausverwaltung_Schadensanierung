<?php

require_once __DIR__ . '/includes/pos_layout.php';
require_once __DIR__ . '/../articles/article.class.php';

pos_bootstrap();

$search = trim((string) ($_GET['search'] ?? ''));
$filters = ['search' => $search, 'is_active' => 1, 'is_service' => 1];
$services = Article::getAll($filters, 100, 0);

pos_layout_start('services', 'Dienstleistungen');

pos_page_header('Dienstleistungen', [
    '<a href="../articles/form.php?is_service=1" class="btn btn-primary">Neue Dienstleistung</a>',
    '<a href="register.php" class="btn btn-secondary">Zur Kasse</a>',
]);
?>

<form method="GET" class="form-row hc-pos-form-row" style="margin-bottom:16px;">
    <div class="form-group"><label>Suche</label><input type="search" name="search" value="<?php echo htmlspecialchars($search); ?>"></div>
    <button type="submit" class="btn btn-secondary">Suchen</button>
</form>

<div class="data-table-container">
    <table class="data-table">
        <thead><tr><th>Nr.</th><th>Bezeichnung</th><th>Preis</th><th>Aktionen</th></tr></thead>
        <tbody>
            <?php foreach ($services as $s): ?>
                <tr>
                    <td><?php echo htmlspecialchars($s['article_number'] ?? ''); ?></td>
                    <td><?php echo htmlspecialchars($s['name'] ?? ''); ?></td>
                    <td><?php echo number_format((float) ($s['selling_price'] ?? 0), 2, ',', '.'); ?> €</td>
                    <td><a href="../articles/form.php?id=<?php echo (int) $s['id']; ?>" class="btn btn-sm btn-secondary">Bearbeiten</a></td>
                </tr>
            <?php endforeach; ?>
            <?php if ($services === []): ?>
                <tr><td colspan="4" class="hint">Keine Dienstleistungen. Beim Artikel „Dienstleistung (kein Lager)“ aktivieren.</td></tr>
            <?php endif; ?>
        </tbody>
    </table>
</div>

<?php pos_layout_end(); ?>
