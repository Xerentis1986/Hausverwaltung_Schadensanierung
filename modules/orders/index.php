<?php
/**
 * Aufträge Übersicht
 * CRM & ERP System
 */

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../../includes/list_sort.php';
require_once __DIR__ . '/../../includes/list_columns.php';
require_once __DIR__ . '/order.class.php';
require_once __DIR__ . '/../../includes/document_mail.php';

initDatabase();
Auth::requireLogin();

$filters = [
    'status' => $_GET['status'] ?? '',
    'search' => $_GET['search'] ?? '',
    'customer_id' => $_GET['customer_id'] ?? '',
    'project_id' => $_GET['project_id'] ?? '',
    'date_from' => $_GET['date_from'] ?? '',
    'date_to' => $_GET['date_to'] ?? ''
];
$sort = list_sort_from_request([
    'number' => 'o.order_number',
    'customer' => "COALESCE(NULLIF(TRIM(c.company_name), ''), CONCAT(IFNULL(c.last_name,''), ', ', IFNULL(c.first_name,'')))",
    'title' => 'o.title',
    'date' => 'COALESCE(o.order_date, o.created_at)',
    'amount' => 'o.total_amount',
    'status' => 'o.status',
    'created' => 'o.created_at',
], 'created', 'desc');
$filters['order_sql'] = $sort['sql'];
$sortParams = list_sort_query_params($filters, $sort);
$orders = Order::getAll($filters, 50, 0);
$listColumnExtras = list_columns_bind('orders', $orders);
$customers = db()->fetchAll("SELECT id, company_name, first_name, last_name FROM customers ORDER BY company_name, last_name");
$projects = db()->fetchAll("SELECT id, project_number, name FROM projects ORDER BY name");
$selectedYear = max(2020, min(2100, (int)($_GET['year'] ?? date('Y'))));
$yearOptions = [];
for ($y = (int)date('Y') + 1; $y >= 2020; $y--) {
    $yearOptions[] = $y;
}

$orderStatRows = db()->fetchAll(
    "SELECT status, COUNT(*) AS c, COALESCE(SUM(total_amount),0) AS t
     FROM orders
     WHERE YEAR(COALESCE(order_date, created_at)) = ?
     GROUP BY status",
    [$selectedYear]
);
$orderStats = [];
$orderTotalCount = 0;
$orderTotalAmount = 0.0;
$orderOpenAmount = 0.0;
$orderCompletedAmount = 0.0;
foreach ($orderStatRows as $r) {
    $st = (string)$r['status'];
    $count = (int)$r['c'];
    $total = (float)$r['t'];
    $orderStats[$st] = ['count' => $count, 'total' => $total];
    $orderTotalCount += $count;
    $orderTotalAmount += $total;
    if (in_array($st, ['draft', 'confirmed', 'in_progress'], true)) {
        $orderOpenAmount += $total;
    }
    if ($st === 'completed') {
        $orderCompletedAmount += $total;
    }
}
$cardOrderStats = [
    'draft' => ['label' => 'Entwurf', 'class' => 'order-card-draft'],
    'confirmed' => ['label' => 'Beauftragt', 'class' => 'order-card-confirmed'],
    'in_progress' => ['label' => 'In Ausführung', 'class' => 'order-card-progress'],
    'completed' => ['label' => 'Abgeschlossen', 'class' => 'order-card-completed'],
    'cancelled' => ['label' => 'Storniert', 'class' => 'order-card-cancelled'],
];

$statusLabels = ['draft' => 'Entwurf', 'confirmed' => 'Beauftragt', 'in_progress' => 'In Ausführung', 'completed' => 'Abgeschlossen', 'cancelled' => 'Storniert'];
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <title>Aufträge - CRM & ERP</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
</head>
<body>
    <?php include __DIR__ . '/../../templates/header.php'; ?>
    <?php include __DIR__ . '/../../templates/navigation.php'; ?>
    
    <main class="main-content">
        <div class="page-header">
            <h1>Aufträge</h1>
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
                <span class="summary-chip summary-chip-blue">Auftragsvolumen <?php echo number_format($orderTotalAmount, 2, ',', '.'); ?> €</span>
                <span class="summary-chip summary-chip-yellow">Offene Aufträge <?php echo number_format($orderOpenAmount, 2, ',', '.'); ?> €</span>
                <span class="summary-chip summary-chip-green">Abgeschlossen <?php echo number_format($orderCompletedAmount, 2, ',', '.'); ?> €</span>
            </div>
        </div>
        <div class="invoice-status-grid">
            <?php foreach ($cardOrderStats as $st => $meta):
                $cnt = (int)($orderStats[$st]['count'] ?? 0);
                $pct = $orderTotalCount > 0 ? ($cnt / $orderTotalCount) * 100 : 0;
            ?>
                <div class="invoice-status-card <?php echo $meta['class']; ?>">
                    <div class="invoice-status-label"><?php echo htmlspecialchars($meta['label']); ?> <span>(<?php echo number_format($pct, 2, ',', '.'); ?>%)</span></div>
                    <div class="invoice-status-value"><?php echo $cnt; ?> / <?php echo $orderTotalCount; ?></div>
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

        <form method="POST" action="../documents/bulk_pdf_export.php?doc_type=order" class="bulk-pdf-form">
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
            <table class="data-table" data-server-sort="1" data-list-entity="orders">
                <thead>
                    <tr>
                        <?php echo list_sort_th('Auftrags-Nr.', 'number', $sort, $sortParams, ['data-db-field' => 'order_number']); ?>
                        <?php echo list_sort_th('Kunde', 'customer', $sort, $sortParams); ?>
                        <?php echo list_sort_th('Titel', 'title', $sort, $sortParams, ['data-db-field' => 'title']); ?>
                        <?php echo list_sort_th('Datum', 'date', $sort, $sortParams, ['data-db-field' => 'order_date']); ?>
                        <?php echo list_sort_th('Betrag', 'amount', $sort, $sortParams, ['data-db-field' => 'total_amount']); ?>
                        <?php echo list_sort_th('Status', 'status', $sort, $sortParams, ['data-db-field' => 'status']); ?>
                        <?php echo list_columns_heads($listColumnExtras); ?>
                        <th>Aktionen</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($orders as $order): ?>
                        <tr data-doc-id="<?php echo (int)$order['id']; ?>">
                            <td><?php echo htmlspecialchars($order['order_number']); ?></td>
                            <td><?php echo htmlspecialchars($order['company_name'] ?? trim($order['first_name'] . ' ' . $order['last_name'])); ?></td>
                            <td><?php echo htmlspecialchars($order['title'] ?? '-'); ?></td>
                            <td><?php echo date('d.m.Y', strtotime($order['order_date'] ?? $order['created_at'])); ?></td>
                            <td><?php echo number_format($order['total_amount'], 2, ',', '.'); ?> €</td>
                            <td><span class="status-badge status-<?php echo $order['status']; ?>"><?php echo $statusLabels[$order['status']] ?? $order['status']; ?></span></td>
                            <?php echo list_columns_cells($order, $listColumnExtras); ?>
                            <td class="actions">
                                <a href="view.php?id=<?php echo $order['id']; ?>" class="<?php echo ui_action_btn_class('view'); ?>" ><?php echo ui_action_btn('view'); ?></a>
                                <a href="form.php?id=<?php echo $order['id']; ?>" class="<?php echo ui_action_btn_class('edit'); ?>" ><?php echo ui_action_btn('edit'); ?></a>
                                <a href="copy.php?id=<?php echo $order['id']; ?>" class="<?php echo ui_action_btn_class('copy'); ?>" ><?php echo ui_action_btn('copy'); ?></a>
                                <a href="print.php?id=<?php echo (int)$order['id']; ?>" class="<?php echo ui_action_btn_class('print'); ?>" title="Druckansicht (HTML)" target="_blank" rel="noopener noreferrer"><?php echo ui_action_btn('print'); ?></a>
                                <a href="../documents/pdf.php?type=order&id=<?php echo (int)$order['id']; ?>" class="<?php echo ui_action_btn_class('pdf'); ?>" ><?php echo ui_action_btn('pdf'); ?></a>
                                <?php document_mail_render_send_button('order', (int) $order['id'], true); ?>
                                <?php if ($order['status'] !== 'completed'): ?>
                                <a href="delete.php?id=<?php echo $order['id']; ?>" class="<?php echo ui_action_btn_class('delete'); ?>" title="Löschen" onclick="return confirm('Auftrag wirklich löschen?');"><?php echo ui_action_btn('delete'); ?></a>
                                <?php endif; ?>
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


