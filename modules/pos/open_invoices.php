<?php

require_once __DIR__ . '/includes/pos_layout.php';
require_once __DIR__ . '/../invoices/invoice.class.php';

pos_bootstrap();

$filters = [
    'status' => trim((string) ($_GET['status'] ?? 'open')),
    'search' => trim((string) ($_GET['search'] ?? '')),
];

if ($filters['status'] === 'open') {
    $statusFilter = ['sent', 'partially_paid', 'overdue'];
} else {
    $statusFilter = $filters['status'] !== '' ? [$filters['status']] : [];
}

$invoices = [];
if ($statusFilter !== []) {
    foreach ($statusFilter as $st) {
        $batch = Invoice::getAll(['status' => $st, 'search' => $filters['search']], 100, 0);
        $invoices = array_merge($invoices, $batch);
    }
} else {
    $invoices = Invoice::getAll(['search' => $filters['search']], 100, 0);
}

usort($invoices, static function ($a, $b) {
    return strcmp((string) ($b['invoice_date'] ?? ''), (string) ($a['invoice_date'] ?? ''));
});

pos_layout_start('open_invoices', 'Offene Rechnungen');

pos_page_header('Offene Rechnungen', [
    '<a href="../invoices/form.php" class="btn btn-primary">Neue Rechnung</a>',
    '<a href="../invoices/index.php" class="btn btn-secondary">Alle Rechnungen</a>',
]);
?>

<form method="GET" class="form-row hc-pos-form-row" style="margin-bottom:16px;">
    <div class="form-group">
        <label>Status</label>
        <select name="status">
            <option value="open" <?php echo $filters['status'] === 'open' ? 'selected' : ''; ?>>Offen (versendet/teilweise/fällig)</option>
            <option value="sent" <?php echo $filters['status'] === 'sent' ? 'selected' : ''; ?>>Versendet</option>
            <option value="partially_paid" <?php echo $filters['status'] === 'partially_paid' ? 'selected' : ''; ?>>Teilweise bezahlt</option>
            <option value="overdue" <?php echo $filters['status'] === 'overdue' ? 'selected' : ''; ?>>Überfällig</option>
        </select>
    </div>
    <div class="form-group"><label>Suche</label><input type="search" name="search" value="<?php echo htmlspecialchars($filters['search']); ?>" placeholder="Nr., Kunde…"></div>
    <button type="submit" class="btn btn-secondary">Filtern</button>
</form>

<div class="data-table-container">
    <table class="data-table">
        <thead>
            <tr>
                <th>Nr.</th>
                <th>Datum</th>
                <th>Kunde</th>
                <th>Betrag</th>
                <th>Bezahlt</th>
                <th>Status</th>
                <th>Aktionen</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($invoices as $inv): ?>
                <?php
                $open = max(0, (float) ($inv['total_amount'] ?? 0) - (float) ($inv['paid_amount'] ?? 0));
                ?>
                <tr>
                    <td><?php echo htmlspecialchars($inv['invoice_number'] ?? '#' . ($inv['id'] ?? '')); ?></td>
                    <td><?php echo !empty($inv['invoice_date']) ? date('d.m.Y', strtotime($inv['invoice_date'])) : '—'; ?></td>
                    <td><?php
                    $customerLabel = trim((string) ($inv['company_name'] ?? ''));
                    if ($customerLabel === '') {
                        $customerLabel = trim((string) ($inv['first_name'] ?? '') . ' ' . (string) ($inv['last_name'] ?? ''));
                    }
                    echo htmlspecialchars($customerLabel !== '' ? $customerLabel : '-');
                    ?></td>
                    <td><?php echo number_format((float) ($inv['total_amount'] ?? 0), 2, ',', '.'); ?> €</td>
                    <td><?php echo number_format((float) ($inv['paid_amount'] ?? 0), 2, ',', '.'); ?> €<?php if ($open > 0): ?> <small>(offen <?php echo number_format($open, 2, ',', '.'); ?> €)</small><?php endif; ?></td>
                    <td><?php echo htmlspecialchars($inv['status'] ?? ''); ?></td>
                    <td class="actions">
                        <a href="../invoices/view.php?id=<?php echo (int) $inv['id']; ?>" class="btn btn-sm btn-secondary">Anzeigen</a>
                        <?php if ($open > 0): ?>
                            <a href="../invoices/payment.php?id=<?php echo (int) $inv['id']; ?>" class="btn btn-sm btn-primary">Zahlung</a>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if ($invoices === []): ?>
                <tr><td colspan="7" class="hint">Keine offenen Rechnungen gefunden.</td></tr>
            <?php endif; ?>
        </tbody>
    </table>
</div>

<?php pos_layout_end(); ?>
