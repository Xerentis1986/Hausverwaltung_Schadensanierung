<?php
/**
 * Kunden Übersicht
 * CRM & ERP System
 */

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../../includes/list_sort.php';
require_once __DIR__ . '/../../includes/list_columns.php';
require_once __DIR__ . '/customer.class.php';

initDatabase();
Auth::requireLogin();

$filters = [
    'status' => $_GET['status'] ?? '',
    'search' => $_GET['search'] ?? '',
    'assigned_to' => $_GET['assigned_to'] ?? ''
];

$sort = list_sort_from_request([
    'number' => 'c.customer_number',
    'company' => "COALESCE(NULLIF(TRIM(c.company_name), ''), CONCAT(IFNULL(c.last_name,''), ', ', IFNULL(c.first_name,'')))",
    'name' => "CONCAT(IFNULL(c.last_name,''), ', ', IFNULL(c.first_name,''))",
    'type' => 'c.customer_type',
    'email' => 'c.email',
    'phone' => 'c.phone',
    'status' => 'c.status',
    'assigned' => "CONCAT(IFNULL(u.last_name,''), ', ', IFNULL(u.first_name,''))",
    'created' => 'c.created_at',
], 'created', 'desc');
$filters['order_sql'] = $sort['sql'];
$sortParams = list_sort_query_params($filters, $sort);

$page = max(1, intval($_GET['page'] ?? 1));
$limit = 20;
$offset = ($page - 1) * $limit;

$customers = Customer::attachParentWegNames(Customer::getAll($filters, $limit, $offset));
$listColumnExtras = list_columns_bind('customers', $customers);
$totalCustomers = Customer::count($filters['status'] ?? null);
$totalPages = ceil($totalCustomers / $limit);

$users = Auth::getFilterUsers();

// Erfolgsmeldung
$success = $_GET['success'] ?? '';
$error = $_GET['error'] ?? '';
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kunden - CRM & ERP System</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
</head>
<body>
    <?php include __DIR__ . '/../../templates/header.php'; ?>
    <?php include __DIR__ . '/../../templates/navigation.php'; ?>
    
    <main class="main-content">
        <div class="page-header">
            <div>
                <h1>Kundenstamm</h1>
                <p class="hint" style="margin:0;">Übersicht wie im VOP: Nummer, Anzeigename, Kontakt, Typ (Privat/Gewerbe).</p>
            </div>
            <div>
                <a href="tree.php" class="btn btn-secondary">Baum</a>
                <a href="inactive_contacts.php" class="btn btn-secondary">Inaktiv</a>
                <a href="form.php" class="btn btn-primary">+ Neuer Kunde</a>
            </div>
        </div>
        
        <?php if ($success): ?>
            <div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div>
        <?php endif; ?>
        
        <?php if ($error): ?>
            <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>
        
        <div class="filter-bar">
            <form method="GET" action="">
                <?php echo list_sort_hidden_inputs($sort); ?>
                <div class="filter-group">
                    <input type="text" name="search" placeholder="Suchen..." value="<?php echo htmlspecialchars($filters['search']); ?>">
                </div>
                
                <div class="filter-group">
                    <select name="status">
                        <option value="">Alle Status</option>
                        <option value="active" <?php echo $filters['status'] === 'active' ? 'selected' : ''; ?>>Aktiv</option>
                        <option value="inactive" <?php echo $filters['status'] === 'inactive' ? 'selected' : ''; ?>>Inaktiv</option>
                        <option value="prospect" <?php echo $filters['status'] === 'prospect' ? 'selected' : ''; ?>>Interessent</option>
                    </select>
                </div>
                
                <div class="filter-group">
                    <select name="assigned_to">
                        <option value="">Alle Mitarbeiter</option>
                        <?php foreach ($users as $user): ?>
                            <option value="<?php echo $user['id']; ?>" <?php echo $filters['assigned_to'] == $user['id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($user['last_name'] . ', ' . $user['first_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <button type="submit" class="btn btn-secondary">Filtern</button>
                <a href="index.php" class="btn btn-link">Zurücksetzen</a>
            </form>
        </div>
        
        <div class="data-table-container">
            <table class="data-table" data-server-sort="1" data-list-entity="customers">
                <thead>
                    <tr>
                        <?php echo list_sort_th('Kunden-Nr.', 'number', $sort, $sortParams, ['data-db-field' => 'customer_number']); ?>
                        <?php echo list_sort_th('Kunde / Firma', 'company', $sort, $sortParams, ['data-db-field' => 'company_name']); ?>
                        <?php echo list_sort_th('Name', 'name', $sort, $sortParams); ?>
                        <?php echo list_sort_th('Typ', 'type', $sort, $sortParams, ['data-db-field' => 'customer_type']); ?>
                        <?php echo list_sort_th('E-Mail', 'email', $sort, $sortParams, ['data-db-field' => 'email']); ?>
                        <?php echo list_sort_th('Telefon', 'phone', $sort, $sortParams, ['data-db-field' => 'phone']); ?>
                        <?php echo list_sort_th('Status', 'status', $sort, $sortParams, ['data-db-field' => 'status']); ?>
                        <?php echo list_sort_th('Zugewiesen an', 'assigned', $sort, $sortParams); ?>
                        <?php echo list_columns_heads($listColumnExtras); ?>
                        <th>Aktionen</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($customers)): ?>
                        <tr>
                            <td colspan="<?php echo 9 + count($listColumnExtras); ?>" class="text-center">Keine Kunden gefunden.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($customers as $customer): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($customer['customer_number']); ?></td>
                                <td>
                                    <strong><?php echo htmlspecialchars(trim((string) ($customer['org_prefix'] ?? '') . ' ' . ($customer['company_name'] ?: trim($customer['first_name'] . ' ' . $customer['last_name'])))); ?></strong>
                                    <?php if (!empty($customer['company_name']) && (trim($customer['first_name'] . $customer['last_name']) !== '')): ?>
                                        <br><small class="hint"><?php echo htmlspecialchars(trim($customer['first_name'] . ' ' . $customer['last_name'])); ?></small>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php
                                    echo htmlspecialchars(trim($customer['first_name'] . ' ' . $customer['last_name']));
                                    $parentWeg = trim((string) ($customer['parent_weg_name'] ?? ''));
                                    if (($customer['org_level'] ?? '') === 'top' && $parentWeg !== ''):
                                    ?>
                                        <br><small class="hint">WEG: <?php echo htmlspecialchars($parentWeg); ?></small>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php $ct = $customer['customer_type'] ?? 'private'; ?>
                                    <span class="status-badge" style="<?php echo $ct === 'b2b' ? 'background:#e8eaff;color:#3730a3;' : 'background:#ecfdf5;color:#047857;'; ?>">
                                        <?php echo $ct === 'b2b' ? 'Gewerbe' : 'Privat'; ?>
                                    </span>
                                </td>
                                <td><?php echo htmlspecialchars($customer['email'] ?? '-'); ?></td>
                                <td><?php echo htmlspecialchars($customer['phone'] ?? '-'); ?></td>
                                <td>
                                    <span class="status-badge status-<?php echo $customer['status']; ?>">
                                        <?php 
                                        $statusLabels = [
                                            'active' => 'Aktiv',
                                            'inactive' => 'Inaktiv',
                                            'prospect' => 'Interessent'
                                        ];
                                        echo $statusLabels[$customer['status']] ?? $customer['status'];
                                        ?>
                                    </span>
                                </td>
                                <td>
                                    <?php
                                    $assignName = Auth::userDisplayName(
                                        !empty($customer['assigned_to']) ? (int) $customer['assigned_to'] : null,
                                        $customer['assigned_first_name'] ?? null,
                                        $customer['assigned_last_name'] ?? null
                                    );
                                    echo $assignName !== '' ? htmlspecialchars($assignName) : '-';
                                    ?>
                                </td>
                                <?php echo list_columns_cells($customer, $listColumnExtras); ?>
                                <td class="actions">
                                    <a href="view.php?id=<?php echo $customer['id']; ?>" class="<?php echo ui_action_btn_class('view'); ?>" ><?php echo ui_action_btn('view'); ?></a>
                                    <a href="form.php?id=<?php echo $customer['id']; ?>" class="<?php echo ui_action_btn_class('edit'); ?>" ><?php echo ui_action_btn('edit'); ?></a>
                                    <a href="delete.php?id=<?php echo $customer['id']; ?>" class="<?php echo ui_action_btn_class('delete'); ?>" title="Löschen" onclick="return confirm('Möchten Sie diesen Kunden wirklich löschen?');"><?php echo ui_action_btn('delete'); ?></a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        
        <?php if ($totalPages > 1): ?>
            <div class="pagination">
                <?php if ($page > 1): ?>
                    <a href="?page=<?php echo $page - 1; ?>&<?php echo http_build_query($sortParams); ?>" class="btn btn-sm">← Zurück</a>
                <?php endif; ?>
                
                <span class="page-info">Seite <?php echo $page; ?> von <?php echo $totalPages; ?></span>
                
                <?php if ($page < $totalPages): ?>
                    <a href="?page=<?php echo $page + 1; ?>&<?php echo http_build_query($sortParams); ?>" class="btn btn-sm">Weiter →</a>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </main>
    
    <?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>