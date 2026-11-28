<?php
/**
 * Bestellwesen Übersicht
 * CRM & ERP System
 */

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/purchase_order.class.php';

try {
    initDatabase();
} catch (Exception $e) {
    die('<h2>Datenbank-Fehler</h2><p>' . htmlspecialchars($e->getMessage()) . '</p><p><a href="../../update_database.php">Datenbank aktualisieren</a></p>');
}
Auth::requireLogin();

$filters = [
    'search' => $_GET['search'] ?? '',
    'supplier_id' => $_GET['supplier_id'] ?? '',
    'status' => $_GET['status'] ?? '',
    'project_id' => $_GET['project_id'] ?? '',
    'is_reorder_suggestion' => isset($_GET['suggestion']) && $_GET['suggestion'] === '1' ? '1' : ''
];

$page = intval($_GET['page'] ?? 1);
$limit = 25;
$offset = ($page - 1) * $limit;

$orders = PurchaseOrder::getAll($filters, $limit, $offset);
$suppliers = PurchaseOrder::getSuppliers();
$projects = db()->fetchAll("SELECT id, project_number, name FROM projects ORDER BY created_at DESC");

$statusLabels = [
    'draft' => 'Entwurf',
    'sent' => 'Versendet',
    'confirmed' => 'Bestätigt',
    'partial' => 'Teilweise geliefert',
    'received' => 'Vollständig geliefert',
    'cancelled' => 'Storniert'
];

$statusClasses = [
    'draft' => 'badge-secondary',
    'sent' => 'badge-info',
    'confirmed' => 'badge-primary',
    'partial' => 'badge-warning',
    'received' => 'badge-success',
    'cancelled' => 'badge-danger'
];

$success = $_GET['success'] ?? '';
$error = $_GET['error'] ?? '';
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bestellwesen - CRM & ERP System</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
</head>
<body>
    <?php include __DIR__ . '/../../templates/header.php'; ?>
    <?php include __DIR__ . '/../../templates/navigation.php'; ?>
    
    <main class="main-content">
        <div class="page-header">
            <h1>Bestellwesen</h1>
            <div style="display:flex;gap:8px;flex-wrap:wrap;">
                <a href="index.php?suggestion=1" class="<?php echo ui_action_btn_class('export', false); ?>"><?php echo ui_action_btn('export'); ?></a>
                <a href="form.php" class="btn btn-primary">+ Neue Bestellung</a>
            </div>
        </div>
        
        <?php if ($success): ?>
            <div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>
        
        <!-- Filter -->
        <div class="filter-section">
            <form method="GET" class="filter-form">
                <div class="form-row">
                    <div class="form-group">
                        <input type="text" name="search" value="<?php echo htmlspecialchars($filters['search']); ?>" placeholder="Suche...">
                    </div>
                    <div class="form-group">
                        <select name="supplier_id">
                            <option value="">Alle Lieferanten</option>
                            <?php foreach ($suppliers as $supplier): ?>
                                <option value="<?php echo $supplier['id']; ?>" <?php echo $filters['supplier_id'] == $supplier['id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($supplier['company_name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <select name="status">
                            <option value="">Alle Status</option>
                            <?php foreach ($statusLabels as $key => $label): ?>
                                <option value="<?php echo $key; ?>" <?php echo $filters['status'] == $key ? 'selected' : ''; ?>>
                                    <?php echo $label; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <button type="submit" class="btn btn-secondary">Filtern</button>
                    <a href="index.php" class="btn btn-link">Zurücksetzen</a>
                </div>
            </form>
        </div>
        
        <!-- Bestellliste -->
        <div class="data-table-container">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Bestellnr.</th>
                        <th>Lieferant</th>
                        <th>Projekt</th>
                        <th>Datum</th>
                        <th>Liefertermin</th>
                        <th>Betrag</th>
                        <th>Status</th>
                        <th>Aktionen</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($orders as $order): ?>
                        <tr>
                            <td>
                                <strong><?php echo htmlspecialchars($order['order_number'] ?? '-'); ?></strong>
                                <?php if (!empty($order['is_reorder_suggestion'])): ?>
                                    <span class="badge badge-warning" title="Automatisch aus Artikel/Lager">Vorschlag</span>
                                <?php endif; ?>
                            </td>
                            <td><?php echo htmlspecialchars($order['supplier_name'] ?? '-'); ?></td>
                            <td><?php echo htmlspecialchars($order['project_name'] ?? '-'); ?></td>
                            <td><?php echo !empty($order['order_date']) ? date('d.m.Y', strtotime($order['order_date'])) : '-'; ?></td>
                            <td>
                                <?php if (!empty($order['expected_delivery'])): ?>
                                    <?php echo date('d.m.Y', strtotime($order['expected_delivery'])); ?>
                                    <?php if (strtotime($order['expected_delivery']) < time() && ($order['status'] ?? '') !== 'received'): ?>
                                        <span class="badge badge-danger">überfällig</span>
                                    <?php endif; ?>
                                <?php else: ?>
                                    -
                                <?php endif; ?>
                            </td>
                            <td><?php echo number_format(floatval($order['total_amount'] ?? 0), 2, ',', '.'); ?> €</td>
                            <td>
                                <span class="badge <?php echo $statusClasses[$order['status'] ?? 'draft'] ?? 'badge-secondary'; ?>">
                                    <?php echo $statusLabels[$order['status'] ?? 'draft'] ?? ($order['status'] ?? 'Unbekannt'); ?>
                                </span>
                            </td>
                            <td class="actions">
                                <a href="view.php?id=<?php echo $order['id']; ?>" class="<?php echo ui_action_btn_class('view'); ?>" ><?php echo ui_action_btn('view'); ?></a>
                                <?php if (($order['status'] ?? '') === 'draft'): ?>
                                    <a href="form.php?id=<?php echo $order['id']; ?>" class="<?php echo ui_action_btn_class('edit'); ?>" ><?php echo ui_action_btn('edit'); ?></a>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        
        <?php if (empty($orders)): ?>
            <p class="text-center">Keine Bestellungen gefunden.</p>
        <?php endif; ?>
    </main>
    
    <?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
