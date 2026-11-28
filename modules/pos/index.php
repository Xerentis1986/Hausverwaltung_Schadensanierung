<?php

require_once __DIR__ . '/includes/pos_layout.php';
require_once __DIR__ . '/../../includes/list_sort.php';
require_once __DIR__ . '/pos.service.class.php';

pos_bootstrap();

$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['open_session'])) {
        $r = PosService::openSession((float) ($_POST['opening_balance'] ?? 0));
        $message = $r['message'] ?? ($r['success'] ? 'Sitzung geöffnet.' : 'Fehler');
        if (!$r['success']) {
            $error = $message;
        }
    }
    if (isset($_POST['close_session'])) {
        $r = PosService::closeSession((float) ($_POST['closing_balance'] ?? 0), trim((string) ($_POST['notes'] ?? '')));
        $message = $r['message'] ?? '';
        if (!$r['success']) {
            $error = $message;
        }
    }
    if (isset($_POST['storno_id'])) {
        $r = PosService::storno((int) $_POST['storno_id'], trim((string) ($_POST['storno_reason'] ?? '')));
        if ($r['success']) {
            $message = $r['message'];
        } else {
            $error = $r['message'];
        }
    }
    if (isset($_POST['process_queue'])) {
        $r = PosService::processOfflineQueue(20);
        $message = 'Offline-Warteschlange: ' . ($r['processed'] ?? 0) . ' verarbeitet.';
    }
}

$session = PosService::getOpenSession();
$summary = PosService::getDaySummary($_GET['date'] ?? date('Y-m-d'));
$receipts = $summary['receipts'];
$receiptSort = list_sort_from_request([
    'date' => 'created_at',
    'number' => 'receipt_number',
    'amount' => 'total_gross',
    'payment' => 'payment_method',
    'status' => 'status',
], 'date', 'desc');
$sessionSort = list_sort_from_request([
    'opened' => 'opened_at',
    'closed' => 'closed_at',
    'status' => 'status',
    'opening' => 'opening_balance',
    'closing' => 'closing_balance',
], 'opened', 'desc', 'sess_sort', 'sess_dir');
$sortParams = list_sort_query_params(['date' => $summary['date']], $receiptSort);
$sortParams = list_sort_query_params($sortParams, $sessionSort);
$dirMul = strtoupper($receiptSort['dir']) === 'ASC' ? 1 : -1;
$rKey = $receiptSort['key'];
usort($receipts, static function ($a, $b) use ($rKey, $dirMul) {
    $av = $a[$rKey === 'number' ? 'receipt_number' : ($rKey === 'date' ? 'created_at' : ($rKey === 'amount' ? 'total_gross' : ($rKey === 'payment' ? 'payment_method' : 'status')))] ?? '';
    $bv = $b[$rKey === 'number' ? 'receipt_number' : ($rKey === 'date' ? 'created_at' : ($rKey === 'amount' ? 'total_gross' : ($rKey === 'payment' ? 'payment_method' : 'status')))] ?? '';
    if (is_numeric($av) && is_numeric($bv)) {
        return (((float)$av) <=> ((float)$bv)) * $dirMul;
    }
    return strcasecmp((string)$av, (string)$bv) * $dirMul;
});
$sessions = db()->tableExists('pos_cash_sessions')
    ? db()->fetchAll('SELECT * FROM pos_cash_sessions ORDER BY ' . $sessionSort['sql'] . ' LIMIT 30')
    : [];
$queueCount = db()->tableExists('pos_offline_queue')
    ? (int) (db()->fetchOne("SELECT COUNT(*) AS c FROM pos_offline_queue WHERE status = 'pending'")['c'] ?? 0)
    : 0;

pos_layout_start('receipts', 'Rechnungen verwalten');

pos_page_header('Rechnungen verwalten', [
    PosSettings::isFullMode() ? '<a href="register.php" class="btn btn-primary">Rechnung erstellen</a>' : '',
    '<a href="sync.php" class="btn btn-secondary">Sync</a>',
]);

if ($message !== '') {
    echo '<div class="alert alert-success">' . htmlspecialchars($message) . '</div>';
}
if ($error !== '') {
    echo '<div class="alert alert-error">' . htmlspecialchars($error) . '</div>';
}
?>

<div class="hc-pos-stats">
    <div class="hc-pos-stat-card">
        <div class="hc-pos-stat-value"><?php echo number_format($summary['total_gross'], 2, ',', '.'); ?> €</div>
        <div class="hc-pos-stat-label">Umsatz <?php echo date('d.m.Y', strtotime($summary['date'])); ?></div>
    </div>
    <div class="hc-pos-stat-card">
        <div class="hc-pos-stat-value"><?php echo (int) $summary['count']; ?></div>
        <div class="hc-pos-stat-label">Belege</div>
    </div>
    <div class="hc-pos-stat-card">
        <div class="hc-pos-stat-value"><?php echo $queueCount; ?></div>
        <div class="hc-pos-stat-label">Offline-Warteschlange</div>
    </div>
</div>

<div class="form-section">
    <h3>Kassensitzung</h3>
    <?php if ($session): ?>
        <p class="hint">Offen seit <?php echo date('d.m.Y H:i', strtotime($session['opened_at'])); ?> · Anfangsbestand: <?php echo number_format((float) $session['opening_balance'], 2, ',', '.'); ?> €</p>
        <form method="POST" class="form-row hc-pos-form-row">
            <div class="form-group"><label>Schlussbestand (€)</label><input type="number" step="0.01" name="closing_balance"></div>
            <div class="form-group"><label>Notiz</label><input type="text" name="notes"></div>
            <button type="submit" name="close_session" value="1" class="btn btn-warning">Tagesabschluss</button>
        </form>
    <?php else: ?>
        <form method="POST" class="form-row hc-pos-form-row">
            <div class="form-group"><label>Anfangsbestand (€)</label><input type="number" step="0.01" name="opening_balance" value="0"></div>
            <button type="submit" name="open_session" value="1" class="btn btn-primary">Kasse öffnen</button>
        </form>
    <?php endif; ?>
    <?php if ($queueCount > 0): ?>
        <form method="POST" style="margin-top:10px;">
            <button type="submit" name="process_queue" value="1" class="btn btn-secondary">Offline-Warteschlange verarbeiten (<?php echo $queueCount; ?>)</button>
        </form>
    <?php endif; ?>
</div>

<div class="form-section">
    <h3>Belege</h3>
    <form method="GET" class="hc-pos-form-row" style="margin-bottom:12px;">
        <?php echo list_sort_hidden_inputs($receiptSort); ?>
        <?php echo list_sort_hidden_inputs($sessionSort); ?>
        <input type="date" name="date" value="<?php echo htmlspecialchars($summary['date']); ?>">
        <button type="submit" class="btn btn-secondary btn-sm">Anzeigen</button>
    </form>
    <div class="data-table-container">
        <table class="data-table" data-server-sort="1">
            <thead>
                <tr>
                    <?php echo list_sort_th('Datum/Zeit', 'date', $receiptSort, $sortParams); ?>
                    <?php echo list_sort_th('Nr.', 'number', $receiptSort, $sortParams); ?>
                    <?php echo list_sort_th('Betrag', 'amount', $receiptSort, $sortParams); ?>
                    <?php echo list_sort_th('Zahlung', 'payment', $receiptSort, $sortParams); ?>
                    <?php echo list_sort_th('Status', 'status', $receiptSort, $sortParams); ?>
                    <th>Aktionen</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($receipts as $r): ?>
                    <tr>
                        <td><?php echo date('d.m.Y H:i', strtotime($r['created_at'])); ?></td>
                        <td><?php echo htmlspecialchars($r['receipt_number'] ?? $r['hellocash_receipt_id'] ?? '-'); ?></td>
                        <td><?php echo number_format((float) $r['total_gross'], 2, ',', '.'); ?> €</td>
                        <td><?php echo htmlspecialchars($r['payment_method'] ?? '-'); ?></td>
                        <td><?php echo htmlspecialchars($r['status']); ?><?php echo !empty($r['test_mode']) ? ' (Test)' : ''; ?></td>
                        <td class="actions">
                            <?php if (!empty($r['hellocash_receipt_id'])): ?>
                                <a href="receipt_pdf.php?id=<?php echo (int) $r['id']; ?>" class="btn btn-sm btn-secondary" target="_blank">PDF</a>
                            <?php endif; ?>
                            <?php if (!empty($r['hellocash_receipt_id']) && $r['status'] !== 'cancelled'): ?>
                                <form method="POST" style="display:inline;" onsubmit="return confirm('Beleg stornieren?');">
                                    <input type="hidden" name="storno_id" value="<?php echo (int) $r['id']; ?>">
                                    <input type="hidden" name="storno_reason" value="Storno MasterDesk">
                                    <button type="submit" class="btn btn-sm btn-danger">Storno</button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if ($receipts === []): ?>
                    <tr><td colspan="6" class="hint">Keine Belege an diesem Tag.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php if ($sessions !== []): ?>
<div class="form-section">
    <h3>Letzte Kassensitzungen</h3>
    <table class="data-table" data-server-sort="1">
        <thead><tr>
            <?php echo list_sort_th('Geöffnet', 'opened', $sessionSort, $sortParams); ?>
            <?php echo list_sort_th('Geschlossen', 'closed', $sessionSort, $sortParams); ?>
            <?php echo list_sort_th('Status', 'status', $sessionSort, $sortParams); ?>
            <?php echo list_sort_th('Anfang', 'opening', $sessionSort, $sortParams); ?>
            <?php echo list_sort_th('Schluss', 'closing', $sessionSort, $sortParams); ?>
        </tr></thead>
        <tbody>
            <?php foreach ($sessions as $s): ?>
                <tr>
                    <td><?php echo date('d.m.Y H:i', strtotime($s['opened_at'])); ?></td>
                    <td><?php echo $s['closed_at'] ? date('d.m.Y H:i', strtotime($s['closed_at'])) : '—'; ?></td>
                    <td><?php echo htmlspecialchars($s['status']); ?></td>
                    <td><?php echo number_format((float) $s['opening_balance'], 2, ',', '.'); ?> €</td>
                    <td><?php echo $s['closing_balance'] !== null ? number_format((float) $s['closing_balance'], 2, ',', '.') . ' €' : '—'; ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php endif; ?>

<?php pos_layout_end(); ?>
