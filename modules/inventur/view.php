<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/inventur_bootstrap.php';
inventur_bootstrap();

$sessionId = (int) ($_GET['id'] ?? 0);
$session = InventurService::getSession($sessionId);
if (!$session) {
    header('Location: index.php?error=' . urlencode('Inventur nicht gefunden.'));
    exit;
}

// Form-Aktionen (ohne AJAX)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');
    $uid = inventur_user_id();
    $result = ['success' => false, 'message' => 'Unbekannte Aktion.'];
    if ($action === 'start') {
        $result = InventurService::startSession($sessionId, $uid);
        if (!empty($result['success'])) {
            header('Location: ' . InventurService::warehouseScanUrl($sessionId) . '&started=1');
            exit;
        }
    } elseif ($action === 'complete') {
        $result = InventurService::completeSession($sessionId, $uid);
    } elseif ($action === 'cancel') {
        $result = InventurService::cancelSession($sessionId, $uid);
    } elseif ($action === 'apply_stock') {
        $result = InventurService::applyStock($sessionId, $uid);
    } elseif ($action === 'count_zero_open') {
        if (($session['status'] ?? '') === 'running' && InventurService::canCount()) {
            $open = InventurService::getLines($sessionId, ['filter' => 'open']);
            $n = 0;
            foreach ($open as $line) {
                $r = InventurService::countLine((int) $line['id'], 0, $uid, 'set', 'Als 0 erfasst (Bulk)');
                if (!empty($r['success'])) {
                    $n++;
                }
            }
            $result = ['success' => true, 'message' => $n . ' offene Position(en) mit Ist = 0 erfasst.'];
        } else {
            $result = ['success' => false, 'message' => 'Nicht möglich.'];
        }
    }
    $param = !empty($result['success']) ? 'success' : 'error';
    header('Location: view.php?id=' . $sessionId . '&' . $param . '=' . urlencode((string) $result['message']));
    exit;
}

$session = InventurService::getSession($sessionId);
$lineFilters = [
    'filter' => trim((string) ($_GET['filter'] ?? '')),
    'search' => trim((string) ($_GET['search'] ?? '')),
];
$lines = InventurService::getLines($sessionId, $lineFilters);
$progress = InventurService::getProgress($sessionId);
$audit = InventurService::getAudit($sessionId, 40);
$flashSuccess = trim((string) ($_GET['success'] ?? ''));
$flashError = trim((string) ($_GET['error'] ?? ''));
$status = (string) ($session['status'] ?? '');
$canManage = InventurService::canManage();
$isRunning = $status === 'running';
$isCompleted = $status === 'completed';

$pageTitle = 'Inventur ' . (string) $session['number'];
$activeNav = 'list';
include __DIR__ . '/includes/inventur_layout_top.php';
?>

<?php if ($flashSuccess !== ''): ?>
<div class="alert alert-success"><?php echo htmlspecialchars($flashSuccess); ?></div>
<?php endif; ?>
<?php if ($flashError !== ''): ?>
<div class="alert alert-error"><?php echo htmlspecialchars($flashError); ?></div>
<?php endif; ?>

<div class="inventur-meta inventur-card">
    <div class="inventur-meta-grid">
        <div>
            <span class="inventur-meta-label">Name</span>
            <strong><?php echo htmlspecialchars((string) $session['name']); ?></strong>
        </div>
        <div>
            <span class="inventur-meta-label">Typ</span>
            <?php echo htmlspecialchars(InventurService::typeLabel((string) $session['type'])); ?>
        </div>
        <div>
            <span class="inventur-meta-label">Stichtag</span>
            <?php echo !empty($session['stock_date']) ? date('d.m.Y', strtotime((string) $session['stock_date'])) : '–'; ?>
        </div>
        <div>
            <span class="inventur-meta-label">Status</span>
            <span class="inventur-status inventur-status--<?php echo htmlspecialchars($status); ?>">
                <?php echo htmlspecialchars(InventurService::statusLabel($status)); ?>
            </span>
        </div>
        <div>
            <span class="inventur-meta-label">Fortschritt</span>
            <div class="inventur-progress inventur-progress--lg" title="<?php echo (int) $progress['counted']; ?> / <?php echo (int) $progress['total']; ?>">
                <div class="inventur-progress-bar" style="width:<?php echo (float) $progress['progress']; ?>%"></div>
            </div>
            <small><?php echo (int) $progress['counted']; ?> gezählt · <?php echo (int) $progress['open']; ?> offen · <?php echo (int) $progress['with_diff']; ?> Differenzen</small>
        </div>
        <div>
            <span class="inventur-meta-label">Erstellt von</span>
            <?php echo htmlspecialchars((string) ($session['created_by_name'] ?? '–')); ?>
        </div>
    </div>
    <?php if (!empty($session['notes'])): ?>
    <p class="hint" style="margin:12px 0 0;"><?php echo nl2br(htmlspecialchars((string) $session['notes'])); ?></p>
    <?php endif; ?>
    <?php if ($isRunning): ?>
    <p class="hint" style="margin:12px 0 0;">Jede Zählung wird sofort gespeichert. Sie können die Inventur jederzeit unterbrechen und im Lagerscan fortsetzen – ohne Abschluss und ohne Bestandsänderung.</p>
    <?php endif; ?>

    <div class="inventur-form-actions" style="margin-top:16px;">
        <?php if ($canManage && $status === 'draft'): ?>
        <form method="post" style="display:inline;">
            <input type="hidden" name="action" value="start">
            <button type="submit" class="btn btn-primary inventur-btn-primary">Inventur starten &amp; Lagerscan öffnen</button>
        </form>
        <?php endif; ?>
        <?php if ($isRunning): ?>
        <a href="<?php echo htmlspecialchars(InventurService::warehouseScanUrl($sessionId)); ?>" class="btn btn-primary inventur-btn-primary">Im Lagerscan öffnen</a>
        <a href="index.php?status=running" class="btn btn-secondary" title="Zählungen sind bereits gespeichert">Später fortsetzen</a>
        <?php endif; ?>
        <?php if ($canManage && $isRunning): ?>
        <form method="post" style="display:inline;" onsubmit="return confirm('Alle Positionen gezählt? Inventur wirklich abschließen?');">
            <input type="hidden" name="action" value="complete">
            <button type="submit" class="btn btn-secondary">Abschließen</button>
        </form>
        <form method="post" style="display:inline;" onsubmit="return confirm('Offene Positionen mit Ist = 0 erfassen?');">
            <input type="hidden" name="action" value="count_zero_open">
            <button type="submit" class="btn btn-secondary">Offene als 0 setzen</button>
        </form>
        <?php endif; ?>
        <?php if ($canManage && $isCompleted && empty($session['apply_stock'])): ?>
        <form method="post" style="display:inline;" onsubmit="return confirm('Soll-/Ist-Differenzen in den Artikelbestand übernehmen? Dieser Schritt kann nicht rückgängig gemacht werden.');">
            <input type="hidden" name="action" value="apply_stock">
            <button type="submit" class="btn btn-primary inventur-btn-primary">Übernahme in Bestand</button>
        </form>
        <?php elseif ($isCompleted && !empty($session['apply_stock'])): ?>
        <span class="inventur-badge inventur-badge--ok">Bestand übernommen<?php
            if (!empty($session['applied_at'])) {
                echo ' am ' . date('d.m.Y H:i', strtotime((string) $session['applied_at']));
            }
        ?></span>
        <?php endif; ?>
        <?php if ($canManage && in_array($status, ['draft', 'running'], true)): ?>
        <form method="post" style="display:inline;" onsubmit="return confirm('Inventur wirklich stornieren?');">
            <input type="hidden" name="action" value="cancel">
            <button type="submit" class="btn btn-secondary">Stornieren</button>
        </form>
        <?php endif; ?>
        <a class="btn btn-secondary" href="export.php?id=<?php echo $sessionId; ?>&amp;format=csv">CSV</a>
        <a class="btn btn-secondary" href="export.php?id=<?php echo $sessionId; ?>&amp;format=pdf">PDF</a>
        <a class="btn btn-secondary" href="index.php">← Übersicht</a>
    </div>
</div>

<div class="inventur-toolbar">
    <form method="get" class="inventur-filters">
        <input type="hidden" name="id" value="<?php echo $sessionId; ?>">
        <input type="search" name="search" value="<?php echo htmlspecialchars($lineFilters['search']); ?>" placeholder="Artikel suchen…">
        <select name="filter">
            <option value="">Alle Positionen</option>
            <option value="open" <?php echo $lineFilters['filter'] === 'open' ? 'selected' : ''; ?>>Nur offen</option>
            <option value="counted" <?php echo $lineFilters['filter'] === 'counted' ? 'selected' : ''; ?>>Nur gezählt</option>
            <option value="diff" <?php echo $lineFilters['filter'] === 'diff' ? 'selected' : ''; ?>>Nur Differenzen</option>
        </select>
        <button type="submit" class="btn btn-secondary">Filtern</button>
    </form>
</div>

<div class="inventur-card">
    <table class="data-table inventur-table" id="inventur-lines-table">
        <thead>
            <tr>
                <th>Art.-Nr.</th>
                <th>Bezeichnung</th>
                <th>Barcode</th>
                <th>Lagerort</th>
                <th class="num">Soll</th>
                <th class="num">Ist</th>
                <th class="num">Diff</th>
                <th>Gezählt von</th>
                <?php if ($isRunning): ?><th>Erfassen</th><?php endif; ?>
            </tr>
        </thead>
        <tbody>
        <?php if ($lines === []): ?>
            <tr><td colspan="<?php echo $isRunning ? 9 : 8; ?>" class="hint">Keine Positionen für diesen Filter.</td></tr>
        <?php else: ?>
            <?php foreach ($lines as $line):
                $expected = (float) ($line['expected_qty'] ?? 0);
                $counted = $line['is_counted'] ? (float) ($line['counted_qty'] ?? 0) : null;
                $diff = $counted !== null ? ($counted - $expected) : null;
                $rowClass = '';
                if ($counted !== null && abs($diff) > 0.0001) {
                    $rowClass = 'inventur-row--diff';
                } elseif ($counted !== null) {
                    $rowClass = 'inventur-row--ok';
                }
                ?>
            <tr class="<?php echo $rowClass; ?>" data-line-id="<?php echo (int) $line['id']; ?>">
                <td><?php echo htmlspecialchars((string) $line['article_number']); ?></td>
                <td><?php echo htmlspecialchars((string) $line['article_name']); ?></td>
                <td><?php echo htmlspecialchars((string) ($line['barcode'] ?? '–')); ?></td>
                <td><?php echo htmlspecialchars((string) ($line['storage_location'] ?? '–')); ?></td>
                <td class="num"><?php echo InventurService::fmtQty($expected); ?></td>
                <td class="num inventur-ist"><?php echo $counted !== null ? InventurService::fmtQty($counted) : '–'; ?></td>
                <td class="num inventur-diff"><?php
                    if ($diff === null) {
                        echo '–';
                    } else {
                        echo ($diff > 0 ? '+' : '') . InventurService::fmtQty($diff);
                    }
                ?></td>
                <td class="inventur-counter">
                    <?php
                    if (!empty($line['counted_by_name'])) {
                        echo htmlspecialchars((string) $line['counted_by_name']);
                        if (!empty($line['counted_at'])) {
                            echo '<br><small>' . date('d.m. H:i', strtotime((string) $line['counted_at'])) . '</small>';
                        }
                    } else {
                        echo '–';
                    }
                    ?>
                </td>
                <?php if ($isRunning): ?>
                <td class="inventur-count-cell">
                    <form class="inventur-count-form" data-line-id="<?php echo (int) $line['id']; ?>">
                        <input type="number" step="0.01" min="0" name="qty" class="inventur-qty-input"
                               value="<?php echo $counted !== null ? htmlspecialchars((string) $counted) : ''; ?>"
                               placeholder="Ist">
                        <button type="submit" class="btn btn-sm inventur-btn-primary">OK</button>
                    </form>
                </td>
                <?php endif; ?>
            </tr>
            <?php endforeach; ?>
        <?php endif; ?>
        </tbody>
    </table>
</div>

<details class="inventur-card inventur-audit" <?php echo $audit ? '' : 'hidden'; ?>>
    <summary>Protokoll / Audit (<?php echo count($audit); ?>)</summary>
    <table class="data-table inventur-table">
        <thead>
            <tr><th>Zeit</th><th>Benutzer</th><th>Aktion</th><th>Details</th></tr>
        </thead>
        <tbody>
        <?php foreach ($audit as $a): ?>
            <tr>
                <td><?php echo !empty($a['created_at']) ? date('d.m.Y H:i:s', strtotime((string) $a['created_at'])) : '–'; ?></td>
                <td><?php echo htmlspecialchars((string) ($a['username'] ?? '–')); ?></td>
                <td><?php echo htmlspecialchars(InventurService::actionLabel((string) ($a['action'] ?? ''))); ?></td>
                <td><?php echo htmlspecialchars((string) ($a['details'] ?? '')); ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</details>

<?php include __DIR__ . '/includes/inventur_layout_bottom.php'; ?>
