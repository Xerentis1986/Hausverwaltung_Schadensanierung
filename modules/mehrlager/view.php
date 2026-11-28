<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/mehrlager_bootstrap.php';
mehrlager_bootstrap();

$transferId = (int) ($_GET['id'] ?? 0);
$warehouseId = (int) ($_GET['warehouse_id'] ?? 0);
$flash = trim((string) ($_GET['success'] ?? ''));
$resultMsg = '';

$transfer = $transferId > 0 ? MehrlagerService::getTransfer($transferId) : null;

if ($transfer && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['post'])) {
    $r = MehrlagerService::postTransfer($transferId, (int) ($_SESSION['user_id'] ?? 0));
    $resultMsg = $r['message'];
    $transfer = MehrlagerService::getTransfer($transferId);
}

if ($transfer) {
    $pageTitle = 'Umlagerung ' . (string) $transfer['number'];
    $activeNav = 'transfer';
    $lines = MehrlagerService::getTransferLines($transferId);
} else {
    $warehouse = MehrlagerService::getWarehouse($warehouseId);
    if (!$warehouse) {
        header('Location: index.php?error=' . urlencode('Lagerort nicht gefunden.'));
        exit;
    }
    $pageTitle = 'Bestand · ' . (string) $warehouse['name'];
    $activeNav = 'overview';
    $stock = MehrlagerService::stockForWarehouse($warehouseId);

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['adjust_stock'])) {
        $r = MehrlagerService::setStock(
            $warehouseId,
            (int) ($_POST['article_id'] ?? 0),
            (float) ($_POST['qty'] ?? 0)
        );
        $resultMsg = $r['message'];
        $stock = MehrlagerService::stockForWarehouse($warehouseId);
    }
}

include __DIR__ . '/includes/mehrlager_layout_top.php';
?>

<?php if ($flash !== ''): ?>
<div class="alert alert-success"><?php echo htmlspecialchars($flash); ?></div>
<?php endif; ?>
<?php if ($resultMsg !== ''): ?>
<div class="alert alert-info"><?php echo htmlspecialchars($resultMsg); ?></div>
<?php endif; ?>

<?php if ($transfer): ?>
<section class="mehrlager-card">
    <div class="mehrlager-card-head">
        <h2><?php echo htmlspecialchars((string) $transfer['number']); ?></h2>
        <span class="mehrlager-badge <?php echo ($transfer['status'] ?? '') === 'posted' ? 'is-posted' : 'is-draft'; ?>">
            <?php echo htmlspecialchars(MehrlagerService::statusLabel((string) ($transfer['status'] ?? ''))); ?>
        </span>
    </div>
    <div class="info-grid" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:12px;margin-bottom:1rem;">
        <div><div class="hint">Von</div><strong><?php echo htmlspecialchars(($transfer['from_code'] ?? '') . ' · ' . ($transfer['from_name'] ?? '')); ?></strong></div>
        <div><div class="hint">Nach</div><strong><?php echo htmlspecialchars(($transfer['to_code'] ?? '') . ' · ' . ($transfer['to_name'] ?? '')); ?></strong></div>
        <?php if (!empty($transfer['notes'])): ?>
        <div style="grid-column:1/-1;"><div class="hint">Notiz</div><?php echo nl2br(htmlspecialchars((string) $transfer['notes'])); ?></div>
        <?php endif; ?>
    </div>
    <table class="data-table">
        <thead><tr><th>Art.-Nr.</th><th>Bezeichnung</th><th>Menge</th><th>Einheit</th></tr></thead>
        <tbody>
        <?php if ($lines === []): ?>
            <tr><td colspan="4" class="hint">Keine Positionen.</td></tr>
        <?php else: ?>
            <?php foreach ($lines as $l): ?>
            <tr>
                <td><?php echo htmlspecialchars((string) $l['article_number']); ?></td>
                <td><?php echo htmlspecialchars((string) $l['name']); ?></td>
                <td><?php echo number_format((float) $l['quantity'], 3, ',', '.'); ?></td>
                <td><?php echo htmlspecialchars((string) ($l['unit'] ?? '')); ?></td>
            </tr>
            <?php endforeach; ?>
        <?php endif; ?>
        </tbody>
    </table>
    <div style="margin-top:1rem;display:flex;gap:8px;">
        <?php if (($transfer['status'] ?? '') === 'draft'): ?>
        <form method="post" onsubmit="return confirm('Umlagerung jetzt buchen? Bestände je Lager werden aktualisiert.');">
            <button type="submit" name="post" value="1" class="btn btn-primary">Umlagerung buchen</button>
        </form>
        <?php endif; ?>
        <a href="index.php" class="btn btn-secondary">← Übersicht</a>
        <a href="create.php" class="btn btn-secondary">Neue Umlagerung</a>
    </div>
</section>
<?php else: ?>
<section class="mehrlager-card">
    <div class="mehrlager-card-head">
        <h2><?php echo htmlspecialchars((string) ($warehouse['code'] ?? '') . ' · ' . (string) ($warehouse['name'] ?? '')); ?></h2>
        <a href="index.php" class="btn btn-secondary">← Übersicht</a>
    </div>
    <table class="data-table">
        <thead><tr><th>Art.-Nr.</th><th>Bezeichnung</th><th>Bestand</th><th>Einheit</th></tr></thead>
        <tbody>
        <?php if (empty($stock)): ?>
            <tr><td colspan="4" class="hint">Noch kein Bestand in diesem Lager. Über Umlagerung oder manuelle Korrektur befüllen.</td></tr>
        <?php else: ?>
            <?php foreach ($stock as $r): ?>
            <tr>
                <td><a href="../articles/view.php?id=<?php echo (int) $r['article_id']; ?>"><?php echo htmlspecialchars((string) $r['article_number']); ?></a></td>
                <td><?php echo htmlspecialchars((string) $r['name']); ?></td>
                <td><?php echo number_format((float) $r['qty'], 3, ',', '.'); ?></td>
                <td><?php echo htmlspecialchars((string) ($r['unit'] ?? '')); ?></td>
            </tr>
            <?php endforeach; ?>
        <?php endif; ?>
        </tbody>
    </table>

    <h3 style="margin-top:1.25rem;">Bestand setzen</h3>
    <form method="post" class="mehrlager-form-inline">
        <input type="hidden" name="adjust_stock" value="1">
        <label>Artikel-ID
            <input type="number" name="article_id" min="1" required placeholder="ID">
        </label>
        <label>Menge
            <input type="number" name="qty" step="0.001" required>
        </label>
        <button type="submit" class="btn btn-primary">Setzen</button>
    </form>
    <p class="hint">Tipp: Artikel-ID finden Sie in der Artikeldetailansicht. Für Umbuchungen zwischen Lagern nutzen Sie den <a href="create.php">Umlagerungsbeleg</a>.</p>
</section>
<?php endif; ?>

<?php include __DIR__ . '/includes/mehrlager_layout_bottom.php'; ?>
