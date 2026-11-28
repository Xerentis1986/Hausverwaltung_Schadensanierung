<?php

require_once __DIR__ . '/includes/pos_layout.php';
require_once __DIR__ . '/../expenses/expense.class.php';

pos_bootstrap();

$filters = [
    'status' => $_GET['status'] ?? '',
    'date_from' => $_GET['date_from'] ?? date('Y-m-01'),
    'date_to' => $_GET['date_to'] ?? date('Y-m-d'),
];

$expenses = Expense::getAll($filters, 50, 0);

pos_layout_start('expenses', 'Eingangsrechnungen');

pos_page_header('Eingangsrechnungen', [
    '<a href="../expenses/form.php" class="btn btn-primary">Neue Eingangsrechnung</a>',
    '<a href="../expenses/index.php" class="btn btn-secondary" target="_blank">Vollständige Verwaltung</a>',
]);
?>

<form method="GET" class="form-row hc-pos-form-row" style="margin-bottom:16px;">
    <div class="form-group"><label>Von</label><input type="date" name="date_from" value="<?php echo htmlspecialchars((string) $filters['date_from']); ?>"></div>
    <div class="form-group"><label>Bis</label><input type="date" name="date_to" value="<?php echo htmlspecialchars((string) $filters['date_to']); ?>"></div>
    <button type="submit" class="btn btn-secondary">Filtern</button>
</form>

<div class="data-table-container">
    <table class="data-table">
        <thead>
            <tr>
                <th>Datum</th>
                <th>Beleg-Nr.</th>
                <th>Lieferant</th>
                <th>Betrag</th>
                <th>Status</th>
                <th>Aktionen</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($expenses as $e): ?>
                <tr>
                    <td><?php echo !empty($e['expense_date']) ? date('d.m.Y', strtotime($e['expense_date'])) : '—'; ?></td>
                    <td><?php echo htmlspecialchars($e['invoice_number'] ?? $e['reference'] ?? '-'); ?></td>
                    <td><?php echo htmlspecialchars($e['vendor_name'] ?? $e['supplier_name'] ?? '-'); ?></td>
                    <td><?php echo number_format((float) ($e['amount'] ?? 0), 2, ',', '.'); ?> €</td>
                    <td><?php echo htmlspecialchars($e['status'] ?? ''); ?></td>
                    <td><a href="../expenses/form.php?id=<?php echo (int) $e['id']; ?>" class="btn btn-sm btn-secondary">Bearbeiten</a></td>
                </tr>
            <?php endforeach; ?>
            <?php if ($expenses === []): ?>
                <tr><td colspan="6" class="hint">Keine Eingangsrechnungen im Zeitraum.</td></tr>
            <?php endif; ?>
        </tbody>
    </table>
</div>

<?php pos_layout_end(); ?>
