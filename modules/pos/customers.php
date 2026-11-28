<?php

require_once __DIR__ . '/includes/pos_layout.php';
require_once __DIR__ . '/../customers/customer.class.php';

pos_bootstrap();

$filters = [
    'search' => trim((string) ($_GET['search'] ?? '')),
    'status' => $_GET['status'] ?? '',
];
$customers = Customer::getAll($filters, 50, 0);

pos_layout_start('customers', 'Kunden');

pos_page_header('Kunden', [
    '<a href="../customers/form.php" class="btn btn-primary">Neuer Kunde</a>',
    '<a href="../customers/index.php" class="btn btn-secondary" target="_blank">Vollständige Verwaltung</a>',
    '<a href="register.php" class="btn btn-secondary">Zur Kasse</a>',
]);
?>

<form method="GET" class="form-row hc-pos-form-row" style="margin-bottom:16px;">
    <div class="form-group"><label>Suche</label><input type="search" name="search" value="<?php echo htmlspecialchars($filters['search']); ?>" placeholder="Name, Firma, Nummer…"></div>
    <button type="submit" class="btn btn-secondary">Suchen</button>
</form>

<div class="data-table-container">
    <table class="data-table">
        <thead>
            <tr>
                <th>Nr.</th>
                <th>Name / Firma</th>
                <th>E-Mail</th>
                <th>Telefon</th>
                <th>Aktionen</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($customers as $c): ?>
                <?php
                $label = trim((string) ($c['company_name'] ?? ''));
                if ($label === '') {
                    $label = trim((string) ($c['first_name'] ?? '') . ' ' . (string) ($c['last_name'] ?? ''));
                }
                ?>
                <tr>
                    <td><?php echo htmlspecialchars($c['customer_number'] ?? (string) ($c['id'] ?? '')); ?></td>
                    <td><?php echo htmlspecialchars($label); ?></td>
                    <td><?php echo htmlspecialchars($c['email'] ?? ''); ?></td>
                    <td><?php echo htmlspecialchars($c['phone'] ?? $c['mobile'] ?? ''); ?></td>
                    <td>
                        <a href="../customers/form.php?id=<?php echo (int) $c['id']; ?>" class="btn btn-sm btn-secondary">Bearbeiten</a>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if ($customers === []): ?>
                <tr><td colspan="5" class="hint">Keine Kunden gefunden.</td></tr>
            <?php endif; ?>
        </tbody>
    </table>
</div>

<?php pos_layout_end(); ?>
