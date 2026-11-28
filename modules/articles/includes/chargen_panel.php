<?php
declare(strict_types=1);
if (!isset($article['id'])) {
    return;
}
require_once __DIR__ . '/../../../includes/upgrade_module_hooks.php';
if (!upgrade_module_is_pro('chargen')) {
    return;
}
require_once __DIR__ . '/../../chargen/chargen.service.class.php';
$batches = ChargenService::listBatches(['article_id' => (int) $article['id']]);
?>
<div class="form-section" id="chargen-pro">
    <h3>Chargen &amp; Serien <span class="badge" style="background:#0f766e;color:#fff;">Pro</span></h3>
    <p class="hint">
        Chargen zu diesem Artikel.
        <a href="../chargen/index.php?action=create">Neue Charge →</a>
        · <a href="../chargen/index.php?action=settings">Artikelregeln →</a>
    </p>
    <?php if ($batches === []): ?>
        <p class="hint">Noch keine Chargen erfasst.</p>
    <?php else: ?>
    <table class="data-table">
        <thead><tr><th>Charge</th><th>Serie</th><th>Menge</th><th>Verfall</th></tr></thead>
        <tbody>
        <?php foreach (array_slice($batches, 0, 20) as $b): ?>
            <tr>
                <td><a href="../chargen/index.php?action=view&amp;id=<?php echo (int) $b['id']; ?>"><?php echo htmlspecialchars((string) $b['batch_number']); ?></a></td>
                <td><?php echo htmlspecialchars((string) ($b['serial_number'] ?? '–')); ?></td>
                <td><?php echo htmlspecialchars((string) ($b['qty'] ?? '')); ?></td>
                <td><?php echo htmlspecialchars((string) ($b['expires_at'] ?? '–')); ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>
</div>
