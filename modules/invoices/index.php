<?php
/**
 * Rechnungen Übersicht
 * CRM & ERP System
 */

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../../includes/list_sort.php';
require_once __DIR__ . '/../../includes/list_columns.php';
require_once __DIR__ . '/invoice.class.php';
require_once __DIR__ . '/../../includes/document_mail.php';

initDatabase();
Auth::requireLogin();

// Überfällige Rechnungen prüfen
Invoice::checkOverdue();

$filters = [
    'status' => $_GET['status'] ?? '',
    'search' => $_GET['search'] ?? '',
    'customer_id' => $_GET['customer_id'] ?? '',
    'project_id' => $_GET['project_id'] ?? '',
    'date_from' => $_GET['date_from'] ?? '',
    'date_to' => $_GET['date_to'] ?? ''
];
$sort = list_sort_from_request([
    'number' => 'i.invoice_number',
    'customer' => "COALESCE(NULLIF(TRIM(c.company_name), ''), CONCAT(IFNULL(c.last_name,''), ', ', IFNULL(c.first_name,'')))",
    'date' => 'i.invoice_date',
    'due' => 'i.due_date',
    'amount' => 'i.total_amount',
    'open' => '(i.total_amount - IFNULL(i.paid_amount, 0))',
    'status' => 'i.status',
    'created' => 'i.created_at',
], 'created', 'desc');
$filters['order_sql'] = $sort['sql'];
$sortParams = list_sort_query_params($filters, $sort);
$invoices = Invoice::getAll($filters, 50, 0);
$listColumnExtras = list_columns_bind('invoices', $invoices);
$customers = db()->fetchAll("SELECT id, company_name, first_name, last_name FROM customers ORDER BY company_name, last_name");
$projects = db()->fetchAll("SELECT id, project_number, name FROM projects ORDER BY name");
$selectedYear = max(2020, min(2100, (int)($_GET['year'] ?? date('Y'))));
$yearOptions = [];
for ($y = (int)date('Y') + 1; $y >= 2020; $y--) {
    $yearOptions[] = $y;
}

$invoiceStatsRows = db()->fetchAll(
    "SELECT status, COUNT(*) AS c, COALESCE(SUM(total_amount),0) AS t, COALESCE(SUM(paid_amount),0) AS p
     FROM invoices
     WHERE YEAR(invoice_date) = ?
     GROUP BY status",
    [$selectedYear]
);
$invoiceStats = [];
$invoiceTotalCount = 0;
$paidRevenue = 0.0;
$dueRevenue = 0.0;
$outstandingRevenue = 0.0;
foreach ($invoiceStatsRows as $r) {
    $st = (string)$r['status'];
    $count = (int)$r['c'];
    $total = (float)$r['t'];
    $paid = (float)$r['p'];
    $invoiceStats[$st] = ['count' => $count, 'total' => $total, 'paid' => $paid];
    $invoiceTotalCount += $count;
    if ($st === 'paid') {
        $paidRevenue += $total;
    }
    if (in_array($st, ['sent', 'partially_paid', 'overdue'], true)) {
        $dueRevenue += $total;
        $outstandingRevenue += max(0, $total - $paid);
    }
}
$cardInvoiceStats = [
    'sent' => ['label' => 'Offen', 'class' => 'invoice-card-open'],
    'paid' => ['label' => 'Bezahlt', 'class' => 'invoice-card-paid'],
    'partially_paid' => ['label' => 'Teilzahlung eingegangen', 'class' => 'invoice-card-partial'],
    'overdue' => ['label' => 'Überfällig', 'class' => 'invoice-card-overdue'],
    'draft' => ['label' => 'Entwurf', 'class' => 'invoice-card-draft'],
];

$statusLabels = ['draft' => 'Entwurf', 'sent' => 'Versendet', 'paid' => 'Bezahlt', 'partially_paid' => 'Teilweise bezahlt', 'overdue' => 'Überfällig', 'cancelled' => 'Storniert'];
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <title>Rechnungen - CRM & ERP</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
</head>
<body>
    <?php include __DIR__ . '/../../templates/header.php'; ?>
    <?php include __DIR__ . '/../../templates/navigation.php'; ?>
    
    <main class="main-content">
        <div class="page-header">
            <h1>Rechnungen</h1>
            <div class="page-actions">
                <a href="credit_notes.php" class="btn btn-secondary">Gutschriften</a>
                <a href="../reports/index.php?report_type=skonto" class="btn btn-secondary">Skonto-Monitoring</a>
                <?php
                require_once __DIR__ . '/../../includes/upgrade_module_hooks.php';
                echo upgrade_module_pro_link('datev', 'BMD-Export', ['from' => 'invoices', 'class' => 'btn btn-secondary']);
                ?>
                <a href="form.php" class="btn btn-primary">+ Neue Rechnung</a>
            </div>
        </div>

        <div class="invoice-summary-head">
            <div class="invoice-summary-year">
                <form method="GET" class="inline-form">
                    <input type="hidden" name="status" value="<?php echo htmlspecialchars($filters['status']); ?>">
                    <input type="hidden" name="search" value="<?php echo htmlspecialchars($filters['search']); ?>">
                    <input type="hidden" name="customer_id" value="<?php echo htmlspecialchars($filters['customer_id']); ?>">
                    <input type="hidden" name="project_id" value="<?php echo htmlspecialchars($filters['project_id']); ?>">
                    <input type="hidden" name="date_from" value="<?php echo htmlspecialchars($filters['date_from']); ?>">
                    <input type="hidden" name="date_to" value="<?php echo htmlspecialchars($filters['date_to']); ?>">
                    <label for="year">Jahr</label>
                    <select name="year" id="year" onchange="this.form.submit()">
                        <?php foreach ($yearOptions as $y): ?>
                            <option value="<?php echo $y; ?>" <?php echo $selectedYear === $y ? 'selected' : ''; ?>><?php echo $y; ?></option>
                        <?php endforeach; ?>
                    </select>
                </form>
            </div>
            <div class="invoice-summary-chips">
                <span class="summary-chip summary-chip-green">Bezahlte Rechnungen <?php echo number_format($paidRevenue, 2, ',', '.'); ?> €</span>
                <span class="summary-chip summary-chip-red">Fällige Rechnungen <?php echo number_format($dueRevenue, 2, ',', '.'); ?> €</span>
                <span class="summary-chip summary-chip-yellow">Ausstehende Rechnungen <?php echo number_format($outstandingRevenue, 2, ',', '.'); ?> €</span>
            </div>
        </div>
        <div class="invoice-status-grid">
            <?php foreach ($cardInvoiceStats as $st => $meta):
                $cnt = (int)($invoiceStats[$st]['count'] ?? 0);
                $pct = $invoiceTotalCount > 0 ? ($cnt / $invoiceTotalCount) * 100 : 0;
            ?>
                <div class="invoice-status-card <?php echo $meta['class']; ?>">
                    <div class="invoice-status-label"><?php echo htmlspecialchars($meta['label']); ?> <span>(<?php echo number_format($pct, 2, ',', '.'); ?>%)</span></div>
                    <div class="invoice-status-value"><?php echo $cnt; ?> / <?php echo $invoiceTotalCount; ?></div>
                </div>
            <?php endforeach; ?>
        </div>
        
        <div class="filter-bar">
            <form method="GET">
                <?php echo list_sort_hidden_inputs($sort); ?>
                <input type="hidden" name="year" value="<?php echo (int)$selectedYear; ?>">
                <input type="text" name="search" placeholder="Suchen..." value="<?php echo htmlspecialchars($filters['search']); ?>">
                <select name="status">
                    <option value="">Alle Status</option>
                    <?php foreach ($statusLabels as $key => $label): ?>
                        <option value="<?php echo $key; ?>" <?php echo $filters['status'] === $key ? 'selected' : ''; ?>><?php echo $label; ?></option>
                    <?php endforeach; ?>
                </select>
                <select name="customer_id">
                    <option value="">Alle Kunden</option>
                    <?php foreach ($customers as $c): ?>
                        <?php $cn = trim(($c['company_name'] ?? '') ?: trim(($c['first_name'] ?? '') . ' ' . ($c['last_name'] ?? ''))); ?>
                        <option value="<?php echo (int)$c['id']; ?>" <?php echo (string)$filters['customer_id'] === (string)$c['id'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($cn); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <select name="project_id">
                    <option value="">Alle Projekte</option>
                    <?php foreach ($projects as $p): ?>
                        <option value="<?php echo (int)$p['id']; ?>" <?php echo (string)$filters['project_id'] === (string)$p['id'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars(($p['project_number'] ?? '') . ' - ' . ($p['name'] ?? '')); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <input type="date" name="date_from" value="<?php echo htmlspecialchars($filters['date_from']); ?>">
                <input type="date" name="date_to" value="<?php echo htmlspecialchars($filters['date_to']); ?>">
                <button type="submit" class="btn btn-secondary">Filtern</button>
            </form>
        </div>

        <form method="POST" action="../documents/bulk_pdf_export.php?doc_type=invoice" class="bulk-pdf-form">
            <input type="hidden" name="selected_ids" value="">
            <input type="hidden" name="status" value="<?php echo htmlspecialchars($filters['status']); ?>">
            <input type="hidden" name="customer_id" value="<?php echo htmlspecialchars($filters['customer_id']); ?>">
            <input type="hidden" name="project_id" value="<?php echo htmlspecialchars($filters['project_id']); ?>">
            <input type="hidden" name="date_from" value="<?php echo htmlspecialchars($filters['date_from']); ?>">
            <input type="hidden" name="date_to" value="<?php echo htmlspecialchars($filters['date_to']); ?>">
            <div class="table-bulk-toolbar" style="margin-bottom:10px;">
                <div class="table-bulk-left"><strong>Massen-PDF Export</strong> (ZIP mit Unterordnern nach Status/Kunde)</div>
                <div class="table-bulk-actions">
                    <button type="button" class="btn btn-sm btn-primary bulk-pdf-selected">Markierte exportieren</button>
                    <button type="submit" class="btn btn-sm btn-secondary">Gefilterte exportieren</button>
                </div>
            </div>
        </form>
        
        <div class="data-table-container">
            <table class="data-table" data-server-sort="1" data-list-entity="invoices">
                <thead>
                    <tr>
                        <?php echo list_sort_th('Rechnungs-Nr.', 'number', $sort, $sortParams, ['data-db-field' => 'invoice_number']); ?>
                        <?php echo list_sort_th('Kunde', 'customer', $sort, $sortParams); ?>
                        <?php echo list_sort_th('Datum', 'date', $sort, $sortParams, ['data-db-field' => 'invoice_date']); ?>
                        <?php echo list_sort_th('Fällig', 'due', $sort, $sortParams, ['data-db-field' => 'due_date']); ?>
                        <?php echo list_sort_th('Betrag', 'amount', $sort, $sortParams, ['data-db-field' => 'total_amount']); ?>
                        <?php echo list_sort_th('Offen', 'open', $sort, $sortParams); ?>
                        <?php echo list_sort_th('Status', 'status', $sort, $sortParams, ['data-db-field' => 'status']); ?>
                        <?php echo list_columns_heads($listColumnExtras); ?>
                        <th>Aktionen</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($invoices as $inv): 
                        $openAmount = $inv['total_amount'] - $inv['paid_amount'];
                        $displayStatus = Invoice::getStatusLabel($inv);
                        $statusClass = (($inv['status'] ?? '') === 'paid' && Invoice::hasSkonto($inv)) ? 'status-paid-skonto' : ('status-' . ($inv['status'] ?? ''));
                    ?>
                        <tr data-doc-id="<?php echo (int)$inv['id']; ?>"<?php
                            $directDelete = Auth::isMasterUser() || (($inv['status'] ?? '') === 'draft');
                            if ($directDelete):
                        ?> data-delete-url="delete_process.php?id=<?php echo (int)$inv['id']; ?>&amp;confirmed=1"<?php endif; ?>>
                            <td><?php echo htmlspecialchars($inv['invoice_number']); ?></td>
                            <td><?php echo htmlspecialchars($inv['company_name'] ?? trim($inv['first_name'] . ' ' . $inv['last_name'])); ?></td>
                            <td><?php echo date('d.m.Y', strtotime($inv['invoice_date'])); ?></td>
                            <td><?php echo date('d.m.Y', strtotime($inv['due_date'])); ?></td>
                            <td><?php echo number_format($inv['total_amount'], 2, ',', '.'); ?> €</td>
                            <td <?php echo $openAmount > 0 ? 'style="color: var(--danger-color);"' : ''; ?>><?php echo number_format($openAmount, 2, ',', '.'); ?> €</td>
                            <td><span class="status-badge <?php echo htmlspecialchars($statusClass); ?>"><?php echo htmlspecialchars($displayStatus); ?></span></td>
                            <?php echo list_columns_cells($inv, $listColumnExtras); ?>
                            <td class="actions">
                                <a href="view.php?id=<?php echo $inv['id']; ?>" class="<?php echo ui_action_btn_class('view'); ?>" ><?php echo ui_action_btn('view'); ?></a>
                                <a href="print.php?id=<?php echo (int)$inv['id']; ?>" class="<?php echo ui_action_btn_class('print'); ?>" target="_blank" rel="noopener noreferrer" ><?php echo ui_action_btn('print'); ?></a>
                                <a href="../documents/pdf.php?type=invoice&id=<?php echo (int)$inv['id']; ?>" class="<?php echo ui_action_btn_class('pdf'); ?>" ><?php echo ui_action_btn('pdf'); ?></a>
                                <?php document_mail_render_send_button('invoice', (int) $inv['id'], true); ?>
                                <?php if (in_array($inv['status'], ['draft', 'sent'])): ?>
                                    <a href="form.php?id=<?php echo $inv['id']; ?>" class="<?php echo ui_action_btn_class('edit'); ?>" ><?php echo ui_action_btn('edit'); ?></a>
                                <?php endif; ?>
                                <a href="copy.php?id=<?php echo $inv['id']; ?>" class="<?php echo ui_action_btn_class('copy'); ?>" ><?php echo ui_action_btn('copy'); ?></a>
                                <?php if ($inv['status'] !== 'paid' && $inv['status'] !== 'cancelled'): ?>
                                    <a href="payment.php?id=<?php echo $inv['id']; ?>" class="<?php echo ui_action_btn_class('payment'); ?>" ><?php echo ui_action_btn('payment'); ?></a>
                                <?php endif; ?>
                                <a href="delete.php?id=<?php echo $inv['id']; ?>" class="<?php echo ui_action_btn_class('trash'); ?>" ><?php echo ui_action_btn('trash'); ?></a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </main>
    
    <?php document_mail_render_assets(); ?>
    <?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>


