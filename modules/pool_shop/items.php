<?php

require_once __DIR__ . '/../website/cms_auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/pool_shop.class.php';
require_once __DIR__ . '/pool_shop_article_sync.php';
require_once __DIR__ . '/../articles/article.class.php';

initDatabase();
cms_require_access();

$categoryId = (int)($_GET['category_id'] ?? 0);
$cat = $categoryId ? PoolShop::getCategoryById($categoryId) : null;
if (!$cat) {
    header('Location: index.php?error=Bereich+fehlt');
    exit;
}

if (isset($_GET['delete_item'])) {
    $iid = (int)$_GET['delete_item'];
    if ($iid > 0) {
        PoolShop::deleteItem($iid);
        header('Location: items.php?category_id=' . $categoryId . '&success=Position+gelöscht');
        exit;
    }
}

if (isset($_GET['sync_articles'])) {
    $result = PoolShopArticleSync::syncAllUnlinked();
    $msg = $result['synced'] . ' Positionen mit Artikelstamm verknüpft';
    if ($result['skipped'] > 0) {
        $msg .= ', ' . $result['skipped'] . ' übersprungen';
    }
    header('Location: items.php?category_id=' . $categoryId . '&success=' . urlencode($msg));
    exit;
}

$success = $_GET['success'] ?? '';
$items = PoolShop::getItems($categoryId, false);
$byKind = ['pool_variant' => [], 'package' => [], 'extra' => []];
foreach ($items as $it) {
    $byKind[$it['kind']][] = $it;
}
$labels = ['pool_variant' => 'Pool-Ausführungen', 'package' => 'Technik-Pakete', 'extra' => 'Extras / Zubehör'];
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <title>Positionen - <?php echo htmlspecialchars($cat['title']); ?></title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <link rel="stylesheet" href="../../assets/css/beleg_form.css">
</head>
<body>
<?php include __DIR__ . '/../../templates/header.php'; ?>
<?php include __DIR__ . '/../../templates/navigation.php'; ?>

<main class="main-content">
    <div class="page-header">
        <div>
            <h1>Positionen: <?php echo htmlspecialchars($cat['title']); ?></h1>
            <p class="hint" style="margin:0;">Preis: fest, €/m² Wasserfläche oder Verkaufspreis aus verknüpftem Artikel.</p>
        </div>
        <div style="display:flex;gap:8px;flex-wrap:wrap;">
            <a href="item_form.php?category_id=<?php echo $categoryId; ?>" class="btn btn-primary">+ Position</a>
            <a href="items.php?category_id=<?php echo $categoryId; ?>&sync_articles=1" class="btn btn-info" onclick="return confirm('Alle Positionen ohne Artikel-Verknüpfung in den Artikelstamm übernehmen?');">↔ Artikelstamm sync</a>
            <a href="category_form.php?id=<?php echo $categoryId; ?>" class="btn btn-secondary">Bereich</a>
            <a href="index.php" class="btn btn-secondary">← Alle Bereiche</a>
        </div>
    </div>

    <?php if ($success): ?><div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div><?php endif; ?>

    <?php foreach ($byKind as $kind => $list): ?>
        <h2><?php echo htmlspecialchars($labels[$kind]); ?></h2>
        <?php if (count($list) === 0): ?>
            <p class="text-muted">Keine Einträge.</p>
        <?php else: ?>
            <table class="data-table">
                <thead>
                <tr>
                    <th>Sort</th>
                    <th>Titel</th>
                    <th>Preis-Modus</th>
                    <th>Fix €</th>
                    <th>€/m²</th>
                    <th>Artikel</th>
                    <th>Aktiv</th>
                    <th></th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($list as $it): ?>
                    <tr>
                        <td><?php echo (int)$it['sort_order']; ?></td>
                        <td><?php echo htmlspecialchars($it['title']); ?></td>
                        <td><code><?php echo htmlspecialchars($it['price_mode']); ?></code></td>
                        <td><?php echo number_format((float)$it['price_fixed'], 2, ',', '.'); ?></td>
                        <td><?php echo number_format((float)$it['price_per_sqm'], 2, ',', '.'); ?></td>
                        <td class="pool-item-article" data-item-id="<?php echo (int)$it['id']; ?>">
                            <?php if ($it['article_id']):
                                $art = Article::getById((int)$it['article_id']);
                                if ($art): ?>
                                    <a href="../articles/view.php?id=<?php echo (int)$art['id']; ?>" title="Artikelstamm"><?php echo htmlspecialchars($art['article_number']); ?></a>
                                    <button type="button" class="btn btn-sm btn-secondary pool-pick-article" style="margin-left:6px;padding:2px 8px;font-size:0.85em;">Wechseln</button>
                                <?php else: ?>
                                    #<?php echo (int)$it['article_id']; ?>
                                <?php endif; ?>
                            <?php else: ?>
                                <button type="button" class="btn btn-sm btn-primary pool-pick-article">Artikel wählen</button>
                            <?php endif; ?>
                        </td>
                        <td><?php echo (int)$it['is_active'] ? 'Ja' : 'Nein'; ?></td>
                        <td>
                            <a href="item_form.php?id=<?php echo (int)$it['id']; ?>&category_id=<?php echo $categoryId; ?>">Bearbeiten</a>
                            ·
                            <a href="items.php?category_id=<?php echo $categoryId; ?>&delete_item=<?php echo (int)$it['id']; ?>" onclick="return confirm('Löschen?');">Löschen</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    <?php endforeach; ?>
</main>
<script src="../../assets/js/article_picker.js"></script>
<script>
(function () {
    let activeItemId = 0;

    document.querySelectorAll('.pool-pick-article').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const cell = btn.closest('.pool-item-article');
            activeItemId = parseInt(cell.dataset.itemId, 10) || 0;
            ArticlePicker.open({
                searchEndpoint: 'article_search.php',
                onSelect: async function (article) {
                    if (!activeItemId || !article) {
                        return;
                    }
                    try {
                        const res = await fetch('link_article.php', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            credentials: 'same-origin',
                            body: JSON.stringify({ item_id: activeItemId, article_id: parseInt(article.id, 10) }),
                        });
                        const data = await res.json();
                        if (!data.success) {
                            alert(data.message || 'Speichern fehlgeschlagen');
                            return;
                        }
                        window.location.reload();
                    } catch (e) {
                        alert('Verknüpfung konnte nicht gespeichert werden.');
                    }
                },
            });
        });
    });
})();
</script>
<?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
