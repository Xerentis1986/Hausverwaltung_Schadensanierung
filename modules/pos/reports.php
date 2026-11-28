<?php

require_once __DIR__ . '/includes/pos_layout.php';
require_once __DIR__ . '/pos.service.class.php';

pos_bootstrap();

$dateFrom = trim((string) ($_GET['date_from'] ?? date('Y-m-01')));
$dateTo = trim((string) ($_GET['date_to'] ?? date('Y-m-d')));
$report = PosService::getPosReports($dateFrom, $dateTo);

pos_layout_start('reports', 'Auswertungen');

pos_page_header('Auswertungen', [
    '<a href="../reports/index.php" class="btn btn-secondary" target="_blank">CRM-Auswertungen</a>',
    '<a href="index.php" class="btn btn-secondary">Belege</a>',
]);
?>

<form method="GET" class="form-row hc-pos-form-row" style="margin-bottom:16px;">
    <div class="form-group"><label>Von</label><input type="date" name="date_from" value="<?php echo htmlspecialchars($dateFrom); ?>"></div>
    <div class="form-group"><label>Bis</label><input type="date" name="date_to" value="<?php echo htmlspecialchars($dateTo); ?>"></div>
    <button type="submit" class="btn btn-secondary">Aktualisieren</button>
</form>

<div class="hc-pos-stats">
    <div class="hc-pos-stat-card">
        <div class="hc-pos-stat-value"><?php echo number_format((float) $report['total_gross'], 2, ',', '.'); ?> €</div>
        <div class="hc-pos-stat-label">POS-Umsatz</div>
    </div>
    <div class="hc-pos-stat-card">
        <div class="hc-pos-stat-value"><?php echo (int) $report['receipt_count']; ?></div>
        <div class="hc-pos-stat-label">Belege</div>
    </div>
    <div class="hc-pos-stat-card">
        <div class="hc-pos-stat-value"><?php echo count($report['by_payment']); ?></div>
        <div class="hc-pos-stat-label">Zahlungsarten</div>
    </div>
</div>

<div class="form-section">
    <h3>Umsatz nach Zahlungsart</h3>
    <table class="data-table">
        <thead><tr><th>Zahlungsart</th><th>Betrag</th></tr></thead>
        <tbody>
            <?php foreach ($report['by_payment'] as $method => $total): ?>
                <tr>
                    <td><?php echo htmlspecialchars((string) $method); ?></td>
                    <td><?php echo number_format((float) $total, 2, ',', '.'); ?> €</td>
                </tr>
            <?php endforeach; ?>
            <?php if ($report['by_payment'] === []): ?>
                <tr><td colspan="2" class="hint">Keine Daten im Zeitraum.</td></tr>
            <?php endif; ?>
        </tbody>
    </table>
</div>

<div class="form-section">
    <h3>Tagesumsätze</h3>
    <table class="data-table">
        <thead><tr><th>Tag</th><th>Belege</th><th>Umsatz</th></tr></thead>
        <tbody>
            <?php foreach ($report['by_day'] as $day => $data): ?>
                <tr>
                    <td><?php echo date('d.m.Y', strtotime($day)); ?></td>
                    <td><?php echo (int) $data['count']; ?></td>
                    <td><?php echo number_format((float) $data['total'], 2, ',', '.'); ?> €</td>
                </tr>
            <?php endforeach; ?>
            <?php if ($report['by_day'] === []): ?>
                <tr><td colspan="3" class="hint">Keine Tagesdaten.</td></tr>
            <?php endif; ?>
        </tbody>
    </table>
</div>

<div class="form-section">
    <h3>Top-Artikel (POS)</h3>
    <table class="data-table">
        <thead><tr><th>Artikel</th><th>Menge</th><th>Umsatz</th></tr></thead>
        <tbody>
            <?php foreach ($report['top_articles'] as $row): ?>
                <tr>
                    <td><?php echo htmlspecialchars($row['name'] ?? ''); ?></td>
                    <td><?php echo number_format((float) ($row['qty'] ?? 0), 2, ',', '.'); ?></td>
                    <td><?php echo number_format((float) ($row['total'] ?? 0), 2, ',', '.'); ?> €</td>
                </tr>
            <?php endforeach; ?>
            <?php if ($report['top_articles'] === []): ?>
                <tr><td colspan="3" class="hint">Keine Positionsdaten.</td></tr>
            <?php endif; ?>
        </tbody>
    </table>
</div>

<?php pos_layout_end(); ?>
