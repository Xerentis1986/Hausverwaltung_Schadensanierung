<?php
require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../../includes/list_sort.php';
require_once __DIR__ . '/delivery_note.class.php';
require_once __DIR__ . '/../../includes/document_mail.php';

initDatabase();
Auth::requireLogin();

$filters = [
    'status' => $_GET['status'] ?? '',
    'customer_id' => $_GET['customer_id'] ?? ''
];
$sort = list_sort_from_request([
    'number' => 'd.delivery_note_number',
    'customer' => "COALESCE(NULLIF(TRIM(c.company_name), ''), CONCAT(IFNULL(c.last_name,''), ', ', IFNULL(c.first_name,'')))",
    'date' => 'COALESCE(d.delivery_date, d.created_at)',
    'status' => 'd.status',
    'created' => 'd.created_at',
], 'created', 'desc');
$filters['order_sql'] = $sort['sql'];
$sortParams = list_sort_query_params($filters, $sort);

$deliveryNotes = DeliveryNote::getAll($filters, 200, 0);
$customers = db()->fetchAll("SELECT id, company_name, first_name, last_name FROM customers ORDER BY company_name, last_name");
$statusLabels = ['draft' => 'Entwurf', 'sent' => 'Versendet', 'in_delivery' => 'In Auslieferung', 'delivered' => 'Geliefert', 'cancelled' => 'Storniert'];
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <title>Lieferscheine</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
</head>
<body>
<?php include __DIR__ . '/../../templates/header.php'; ?>
<?php include __DIR__ . '/../../templates/navigation.php'; ?>
<main class="main-content">
    <div class="page-header">
        <h1>Lieferscheine</h1>
        <a class="btn btn-primary" href="form.php">+ Neuer Lieferschein</a>
    </div>

    <div class="filter-bar">
        <form method="GET">
            <?php echo list_sort_hidden_inputs($sort); ?>
            <select name="status">
                <option value="">Alle Status</option>
                <?php foreach ($statusLabels as $k => $v): ?>
                    <option value="<?php echo htmlspecialchars($k); ?>" <?php echo $filters['status'] === $k ? 'selected' : ''; ?>><?php echo htmlspecialchars($v); ?></option>
                <?php endforeach; ?>
            </select>
            <select name="customer_id">
                <option value="">Alle Kunden</option>
                <?php foreach ($customers as $c): ?>
                    <?php $name = trim(($c['company_name'] ?? '') ?: trim(($c['first_name'] ?? '') . ' ' . ($c['last_name'] ?? ''))); ?>
                    <option value="<?php echo (int)$c['id']; ?>" <?php echo (string)$filters['customer_id'] === (string)$c['id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($name); ?></option>
                <?php endforeach; ?>
            </select>
            <button class="btn btn-secondary" type="submit">Filtern</button>
        </form>
    </div>

    <div class="data-table-container">
        <table class="data-table" data-server-sort="1">
            <thead>
                <tr>
                    <?php echo list_sort_th('Lieferschein-Nr.', 'number', $sort, $sortParams); ?>
                    <?php echo list_sort_th('Kunde', 'customer', $sort, $sortParams); ?>
                    <?php echo list_sort_th('Datum', 'date', $sort, $sortParams); ?>
                    <?php echo list_sort_th('Status', 'status', $sort, $sortParams); ?>
                    <th>Aktionen</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($deliveryNotes as $dn): ?>
                <tr>
                    <td><?php echo htmlspecialchars($dn['delivery_note_number']); ?></td>
                    <td><?php echo htmlspecialchars($dn['company_name'] ?? trim(($dn['first_name'] ?? '') . ' ' . ($dn['last_name'] ?? ''))); ?></td>
                    <td><?php echo !empty($dn['delivery_date']) ? date('d.m.Y', strtotime($dn['delivery_date'])) : '-'; ?></td>
                    <td><span class="status-badge status-<?php echo htmlspecialchars($dn['status']); ?>"><?php echo htmlspecialchars($statusLabels[$dn['status']] ?? $dn['status']); ?></span></td>
                    <td class="actions">
                        <a href="view.php?id=<?php echo (int)$dn['id']; ?>" class="<?php echo ui_action_btn_class('view'); ?>"><?php echo ui_action_btn('view'); ?></a>
                        <a href="form.php?id=<?php echo (int)$dn['id']; ?>" class="<?php echo ui_action_btn_class('edit'); ?>"><?php echo ui_action_btn('edit'); ?></a>
                        <a href="../documents/pdf.php?type=delivery_note&id=<?php echo (int)$dn['id']; ?>" target="_blank" rel="noopener noreferrer" class="<?php echo ui_action_btn_class('preview'); ?>"><?php echo ui_action_btn('preview'); ?></a>
                        <?php document_mail_render_send_button('delivery_note', (int) $dn['id'], true); ?>
                        <a href="delete.php?id=<?php echo (int)$dn['id']; ?>" class="<?php echo ui_action_btn_class('delete'); ?>" onclick="return confirm('Lieferschein wirklich löschen?');"><?php echo ui_action_btn('delete'); ?></a>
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

