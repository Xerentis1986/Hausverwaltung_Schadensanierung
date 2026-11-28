<?php
/**
 * Bestand je Lagerort – nur bei aktiver Mehrlager-Lizenz.
 * @var array $article
 */
declare(strict_types=1);

if (!isset($article['id'])) {
    return;
}

require_once __DIR__ . '/../../../includes/upgrade_module_hooks.php';
require_once __DIR__ . '/../../mehrlager/mehrlager.service.class.php';

$mehrlagerPro = upgrade_module_is_pro('mehrlager');
if (!$mehrlagerPro) {
    return;
}

$whRows = MehrlagerService::stockForArticle((int) $article['id']);
$unit = (string) ($article['unit'] ?? '');
?>
<div class="form-section mehrlager-stock-panel" id="mehrlager-bestand">
    <h3>Bestand je Lagerort <span class="badge" style="background:#475569;color:#fff;">Mehrlager</span></h3>
    <p class="hint">
        Gesamtbestand oben bleibt die zentrale Lagerkennzahl.
        Hier sehen Sie die Aufteilung auf Lagerorte.
        <a href="../mehrlager/index.php">Lagerorte &amp; Umlagerungen →</a>
    </p>
    <?php if ($whRows === []): ?>
        <p class="hint">Noch keine aktiven Lagerorte. <a href="../mehrlager/index.php">Mehrlager öffnen</a></p>
    <?php else: ?>
    <div class="data-table-container">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Lager</th>
                    <th>Code</th>
                    <th>Bestand</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($whRows as $row):
                $qty = (float) ($row['qty'] ?? 0);
                ?>
                <tr>
                    <td>
                        <?php echo htmlspecialchars((string) $row['name']); ?>
                        <?php if (!empty($row['is_default'])): ?> <span class="badge">Standard</span><?php endif; ?>
                    </td>
                    <td><?php echo htmlspecialchars((string) $row['code']); ?></td>
                    <td><strong><?php echo number_format($qty, 3, ',', '.'); ?></strong> <?php echo htmlspecialchars($unit); ?></td>
                    <td><a href="../mehrlager/view.php?warehouse_id=<?php echo (int) $row['warehouse_id']; ?>">Lager →</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>
