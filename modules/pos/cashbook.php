<?php

require_once __DIR__ . '/includes/pos_layout.php';
require_once __DIR__ . '/pos.service.class.php';
require_once __DIR__ . '/../cashbook/cashbook.class.php';

pos_bootstrap();

$message = trim((string) ($_GET['success'] ?? ''));
$error = trim((string) ($_GET['error'] ?? ''));

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['import_hc_invoices'])) {
    $days = max(1, min(90, (int) ($_POST['import_days'] ?? 30)));
    $r = PosService::pullRecentInvoices($days);
    $param = $r['success'] ? 'success' : 'error';
    header('Location: cashbook.php?' . $param . '=' . urlencode((string) ($r['message'] ?? 'Import abgeschlossen.')));
    exit;
}

$dateFrom = trim((string) ($_GET['date_from'] ?? date('Y-m-01')));
$dateTo = trim((string) ($_GET['date_to'] ?? date('Y-m-d')));
$year = (int) ($_GET['year'] ?? date('Y'));
$month = (int) ($_GET['month'] ?? date('n'));

$hcBook = PosSettings::isConfigured() ? PosService::getHelloCashCashBook($dateFrom, $dateTo) : ['success' => false, 'message' => 'HelloCash nicht konfiguriert.', 'entries' => [], 'saldo' => []];
$hcEntries = $hcBook['entries'] ?? [];
$hcSaldo = $hcBook['saldo'] ?? [];

$crmEntries = db()->fetchAll(
    "SELECT cb.*, u.first_name, u.last_name
     FROM cashbook cb
     LEFT JOIN users u ON cb.user_id = u.id
     WHERE cb.date BETWEEN ? AND ?
     ORDER BY cb.date ASC, cb.id ASC",
    [$dateFrom, $dateTo]
);

$session = PosService::getOpenSession();

pos_layout_start('cashbook', 'Kassabuch');

pos_page_header('Kassabuch', [
    '<a href="../cashbook/index.php?year=' . $year . '&month=' . $month . '" class="btn btn-secondary" target="_blank">CRM-Kassabuch</a>',
    PosSettings::isFullMode() ? '<a href="register.php" class="btn btn-primary">Zur Kasse</a>' : '',
    '<a href="sync.php" class="btn btn-secondary">Sync</a>',
]);
?>

<?php if ($message !== ''): ?><div class="alert alert-success"><?php echo htmlspecialchars($message); ?></div><?php endif; ?>
<?php if ($error !== ''): ?><div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>

<form method="GET" class="form-row hc-pos-form-row" style="margin-bottom:16px;">
    <div class="form-group"><label>Von</label><input type="date" name="date_from" value="<?php echo htmlspecialchars($dateFrom); ?>"></div>
    <div class="form-group"><label>Bis</label><input type="date" name="date_to" value="<?php echo htmlspecialchars($dateTo); ?>"></div>
    <button type="submit" class="btn btn-secondary">Filtern</button>
</form>

<?php if (!$hcBook['success']): ?>
    <div class="alert alert-error"><?php echo htmlspecialchars($hcBook['message'] ?? 'Kassendaten nicht verfügbar.'); ?></div>
<?php else: ?>
    <?php if (!empty($hcBook['hint'])): ?>
        <div class="alert alert-success" style="background:#eff6ff;border-color:#bfdbfe;color:#1e40af;">
            <?php echo htmlspecialchars((string) $hcBook['hint']); ?>
        </div>
    <?php endif; ?>

    <div class="hc-pos-stats">
        <div class="hc-pos-stat-card">
            <div class="hc-pos-stat-value"><?php echo number_format((float) ($hcSaldo['income'] ?? 0), 2, ',', '.'); ?> €</div>
            <div class="hc-pos-stat-label">Kasseneinnahmen</div>
        </div>
        <div class="hc-pos-stat-card">
            <div class="hc-pos-stat-value"><?php echo number_format((float) ($hcSaldo['cancelled'] ?? 0), 2, ',', '.'); ?> €</div>
            <div class="hc-pos-stat-label">Stornos</div>
        </div>
        <div class="hc-pos-stat-card">
            <div class="hc-pos-stat-value"><?php echo number_format((float) ($hcSaldo['net'] ?? 0), 2, ',', '.'); ?> €</div>
            <div class="hc-pos-stat-label">Netto (Kasse)</div>
        </div>
    </div>

    <?php if (PosSettings::isConfigured()): ?>
        <form method="POST" class="form-row hc-pos-form-row" style="margin-bottom:16px;">
            <input type="hidden" name="import_hc_invoices" value="1">
            <div class="form-group">
                <label>Belege von HelloCash importieren (Tage)</label>
                <input type="number" name="import_days" value="30" min="1" max="90">
            </div>
            <button type="submit" class="btn btn-secondary">Belege importieren</button>
        </form>
    <?php endif; ?>

    <div class="form-section">
        <h3>Kassenbelege (HelloCash / MasterDesk)</h3>
        <div class="data-table-container">
            <table class="data-table">
                <thead><tr><th>Datum/Zeit</th><th>Vorgang</th><th>Betrag</th><th>Status</th><th></th></tr></thead>
                <tbody>
                    <?php foreach ($hcEntries as $entry): ?>
                        <?php
                        $row = is_array($entry) ? $entry : [];
                        $amount = (float) ($row['amount'] ?? 0);
                        ?>
                        <tr>
                            <td><?php echo !empty($row['date']) ? date('d.m.Y H:i', strtotime((string) $row['date'])) : '—'; ?></td>
                            <td><?php echo htmlspecialchars((string) ($row['text'] ?? '-')); ?></td>
                            <td style="<?php echo $amount < 0 ? 'color:#c62828;' : ''; ?>"><?php echo number_format($amount, 2, ',', '.'); ?> €</td>
                            <td><?php echo htmlspecialchars((string) ($row['status'] ?? '')); ?></td>
                            <td>
                                <?php if (!empty($row['receipt_id'])): ?>
                                    <a href="receipt_pdf.php?id=<?php echo (int) $row['receipt_id']; ?>" class="btn btn-sm btn-secondary" target="_blank">PDF</a>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if ($hcEntries === []): ?>
                        <tr><td colspan="5" class="hint">Keine Kassenbelege im Zeitraum. Belege entstehen an der Kasse oder per Import.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>

<div class="form-section">
    <h3>MasterDesk Kassabuch (CRM)</h3>
    <div class="data-table-container">
        <table class="data-table">
            <thead><tr><th>Datum</th><th>Typ</th><th>Text</th><th>Betrag</th><th>Benutzer</th></tr></thead>
            <tbody>
                <?php foreach ($crmEntries as $e): ?>
                    <tr>
                        <td><?php echo date('d.m.Y', strtotime($e['date'])); ?></td>
                        <td><?php echo htmlspecialchars($e['type']); ?></td>
                        <td><?php echo htmlspecialchars($e['description'] ?? ''); ?></td>
                        <td><?php echo number_format((float) $e['amount'], 2, ',', '.'); ?> €</td>
                        <td><?php echo htmlspecialchars(trim(($e['first_name'] ?? '') . ' ' . ($e['last_name'] ?? ''))); ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if ($crmEntries === []): ?>
                    <tr><td colspan="5" class="hint">Keine CRM-Kassabuch-Einträge im Zeitraum.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php if ($session): ?>
    <p class="hint">Aktive POS-Sitzung seit <?php echo date('d.m.Y H:i', strtotime($session['opened_at'])); ?> · Anfangsbestand <?php echo number_format((float) $session['opening_balance'], 2, ',', '.'); ?> €</p>
<?php endif; ?>

<?php pos_layout_end(); ?>
