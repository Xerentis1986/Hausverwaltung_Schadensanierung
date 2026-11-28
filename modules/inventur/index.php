<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/inventur_bootstrap.php';
inventur_bootstrap();

$filters = [
    'status' => trim((string) ($_GET['status'] ?? '')),
    'search' => trim((string) ($_GET['search'] ?? '')),
];
$sessions = InventurService::getSessions($filters);
$flashSuccess = trim((string) ($_GET['success'] ?? ''));
$flashError = trim((string) ($_GET['error'] ?? ''));

$pageTitle = 'Inventur';
$activeNav = 'list';
include __DIR__ . '/includes/inventur_layout_top.php';
?>

<?php if ($flashSuccess !== ''): ?>
<div class="alert alert-success"><?php echo htmlspecialchars($flashSuccess); ?></div>
<?php endif; ?>
<?php if ($flashError !== ''): ?>
<div class="alert alert-error"><?php echo htmlspecialchars($flashError); ?></div>
<?php endif; ?>

<?php
$runningCount = 0;
foreach ($sessions as $_s) {
    if (($_s['status'] ?? '') === 'running') {
        $runningCount++;
    }
}
?>
<?php if ($runningCount > 0 && ($filters['status'] === '' || $filters['status'] === 'running')): ?>
<div class="alert alert-info inventur-trial-banner">
    <?php echo (int) $runningCount; ?> laufende Inventur(en) – Zählungen sind zwischengespeichert.
    <a href="<?php echo htmlspecialchars(InventurService::warehouseScanUrl()); ?>">Im Lagerscan fortsetzen</a>
</div>
<?php endif; ?>

<div class="inventur-toolbar">
    <form method="get" class="inventur-filters">
        <input type="search" name="search" value="<?php echo htmlspecialchars($filters['search']); ?>" placeholder="Nummer oder Name…">
        <select name="status">
            <option value="">Alle Status</option>
            <?php foreach (InventurService::STATUSES as $key => $label): ?>
            <option value="<?php echo htmlspecialchars($key); ?>" <?php echo $filters['status'] === $key ? 'selected' : ''; ?>>
                <?php echo htmlspecialchars($label); ?>
            </option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="btn btn-secondary">Filtern</button>
    </form>
    <?php if (InventurService::canManage()): ?>
    <a href="create.php" class="btn btn-primary inventur-btn-primary">+ Neue Inventur</a>
    <?php endif; ?>
</div>

<div class="inventur-card">
    <table class="data-table inventur-table">
        <thead>
            <tr>
                <th>Nummer</th>
                <th>Name</th>
                <th>Typ</th>
                <th>Stichtag</th>
                <th>Status</th>
                <th>Fortschritt</th>
                <th>Differenzen</th>
                <th>Erstellt von</th>
                <th></th>
            </tr>
        </thead>
        <tbody>
        <?php if ($sessions === []): ?>
            <tr><td colspan="9" class="hint">Noch keine Inventuren. Legen Sie eine Voll- oder Teilinventur an.</td></tr>
        <?php else: ?>
            <?php foreach ($sessions as $s):
                $total = (int) ($s['line_count'] ?? 0);
                $counted = (int) ($s['counted_count'] ?? 0);
                $pct = $total > 0 ? round(($counted / $total) * 100) : 0;
                ?>
            <tr>
                <td><strong><?php echo htmlspecialchars((string) $s['number']); ?></strong></td>
                <td><?php echo htmlspecialchars((string) $s['name']); ?></td>
                <td><?php echo htmlspecialchars(InventurService::typeLabel((string) $s['type'])); ?></td>
                <td><?php echo !empty($s['stock_date']) ? date('d.m.Y', strtotime((string) $s['stock_date'])) : '–'; ?></td>
                <td><span class="inventur-status inventur-status--<?php echo htmlspecialchars((string) $s['status']); ?>">
                    <?php echo htmlspecialchars(InventurService::statusLabel((string) $s['status'])); ?>
                </span></td>
                <td>
                    <div class="inventur-progress" title="<?php echo $counted; ?> / <?php echo $total; ?>">
                        <div class="inventur-progress-bar" style="width:<?php echo (int) $pct; ?>%"></div>
                    </div>
                    <small><?php echo $counted; ?> / <?php echo $total; ?></small>
                </td>
                <td><?php echo (int) ($s['diff_count'] ?? 0); ?></td>
                <td><?php echo htmlspecialchars((string) ($s['created_by_name'] ?? '–')); ?></td>
                <td class="inventur-actions">
                    <a class="btn btn-sm btn-secondary" href="view.php?id=<?php echo (int) $s['id']; ?>">Öffnen</a>
                    <?php if (($s['status'] ?? '') === 'running'): ?>
                    <a class="btn btn-sm btn-primary inventur-btn-primary" href="<?php echo htmlspecialchars(InventurService::warehouseScanUrl((int) $s['id'])); ?>">Im Lagerscan fortsetzen</a>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
        <?php endif; ?>
        </tbody>
    </table>
</div>

<?php include __DIR__ . '/includes/inventur_layout_bottom.php'; ?>
