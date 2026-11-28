<?php
declare(strict_types=1);
if (!isset($article['id'])) {
    return;
}
require_once __DIR__ . '/../../../includes/upgrade_module_hooks.php';
if (!upgrade_module_is_pro('stuecklisten')) {
    return;
}
require_once __DIR__ . '/../../stuecklisten/stuecklisten.service.class.php';
$bom = StuecklistenService::resolveForArticle((int) $article['id']);
?>
<div class="form-section" id="stuecklisten-pro">
    <h3>Stückliste <span class="badge" style="background:#0f766e;color:#fff;">Pro</span></h3>
    <?php if (!$bom): ?>
        <p class="hint">Keine aktive Stückliste für diesen Artikel.
            <a href="../stuecklisten/create.php">Stückliste anlegen →</a>
        </p>
    <?php else: ?>
        <p class="hint">
            <?php echo htmlspecialchars((string) $bom['name']); ?>
            · <a href="../stuecklisten/view.php?id=<?php echo (int) $bom['id']; ?>">Bearbeiten →</a>
        </p>
        <table class="data-table">
            <thead><tr><th>Komponente</th><th>Menge</th><th>Einheit</th></tr></thead>
            <tbody>
            <?php foreach (($bom['components'] ?? []) as $c): ?>
                <tr>
                    <td><?php echo htmlspecialchars(($c['article_number'] ?? '') . ' · ' . ($c['name'] ?? '')); ?></td>
                    <td><?php echo number_format((float) ($c['quantity'] ?? 0), 3, ',', '.'); ?></td>
                    <td><?php echo htmlspecialchars((string) ($c['unit'] ?? '')); ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>
