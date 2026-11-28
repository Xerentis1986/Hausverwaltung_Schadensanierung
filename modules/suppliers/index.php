<?php
/**
 * Lieferantenstamm Übersicht
 * CRM & ERP System
 */

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../../includes/list_sort.php';

try {
    initDatabase();
} catch (Exception $e) {
    die('<h2>Datenbank-Fehler</h2><p>' . htmlspecialchars($e->getMessage()) . '</p><p><a href="../../update_database.php">Datenbank aktualisieren</a></p>');
}

Auth::requireLogin();

$search = $_GET['search'] ?? '';
$isActive = isset($_GET['is_active']) ? $_GET['is_active'] : null;

$sort = list_sort_from_request([
    'company' => 'company_name',
    'contact' => 'contact_person',
    'email' => 'email',
    'phone' => 'phone',
    'city' => 'city',
    'delivery' => 'delivery_time_days',
    'status' => 'is_active',
], 'company', 'asc');
$sortParams = list_sort_query_params(['search' => $search, 'is_active' => $isActive], $sort);

$sql = "SELECT * FROM suppliers WHERE 1=1";
$params = [];

if ($search) {
    $sql .= " AND (company_name LIKE ? OR contact_person LIKE ? OR email LIKE ?)";
    $searchParam = '%' . $search . '%';
    $params[] = $searchParam;
    $params[] = $searchParam;
    $params[] = $searchParam;
}

if ($isActive !== null && $isActive !== '') {
    $sql .= " AND is_active = ?";
    $params[] = $isActive;
}

$sql .= " ORDER BY " . $sort['sql'];

$suppliers = db()->fetchAll($sql, $params);

$success = $_GET['success'] ?? '';
$error = $_GET['error'] ?? '';
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Lieferantenstamm - CRM & ERP System</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
</head>
<body>
    <?php include __DIR__ . '/../../templates/header.php'; ?>
    <?php include __DIR__ . '/../../templates/navigation.php'; ?>
    
    <main class="main-content">
        <div class="page-header">
            <h1>Lieferantenstamm</h1>
            <a href="form.php" class="btn btn-primary">+ Neuer Lieferant</a>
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
                <?php echo list_sort_hidden_inputs($sort); ?>
                <div class="form-row">
                    <div class="form-group">
                        <input type="text" name="search" value="<?php echo htmlspecialchars($search); ?>" placeholder="Suche...">
                    </div>
                    <div class="form-group">
                        <select name="is_active">
                            <option value="">Alle Status</option>
                            <option value="1" <?php echo $isActive === '1' ? 'selected' : ''; ?>>Aktiv</option>
                            <option value="0" <?php echo $isActive === '0' ? 'selected' : ''; ?>>Inaktiv</option>
                        </select>
                    </div>
                    <button type="submit" class="btn btn-secondary">Filtern</button>
                    <a href="index.php" class="btn btn-link">Zurücksetzen</a>
                </div>
            </form>
        </div>
        
        <!-- Lieferantenliste -->
        <div class="data-table-container">
            <table class="data-table" data-server-sort="1">
                <thead>
                    <tr>
                        <?php echo list_sort_th('Firma', 'company', $sort, $sortParams); ?>
                        <?php echo list_sort_th('Ansprechpartner', 'contact', $sort, $sortParams); ?>
                        <?php echo list_sort_th('Email', 'email', $sort, $sortParams); ?>
                        <?php echo list_sort_th('Telefon', 'phone', $sort, $sortParams); ?>
                        <?php echo list_sort_th('Ort', 'city', $sort, $sortParams); ?>
                        <?php echo list_sort_th('Lieferzeit', 'delivery', $sort, $sortParams); ?>
                        <?php echo list_sort_th('Status', 'status', $sort, $sortParams); ?>
                        <th>Aktionen</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($suppliers as $supplier): ?>
                        <tr>
                            <td><strong><?php echo htmlspecialchars($supplier['company_name']); ?></strong></td>
                            <td><?php echo htmlspecialchars($supplier['contact_person'] ?? '-'); ?></td>
                            <td><?php echo htmlspecialchars($supplier['email'] ?? '-'); ?></td>
                            <td><?php echo htmlspecialchars($supplier['phone'] ?? '-'); ?></td>
                            <td><?php echo htmlspecialchars(($supplier['zip_code'] ?? '') . ' ' . ($supplier['city'] ?? '')); ?></td>
                            <td><?php echo intval($supplier['delivery_time_days'] ?? 0); ?> Tage</td>
                            <td>
                                <?php if ($supplier['is_active']): ?>
                                    <span class="badge badge-success">Aktiv</span>
                                <?php else: ?>
                                    <span class="badge badge-secondary">Inaktiv</span>
                                <?php endif; ?>
                            </td>
                            <td class="actions">
                                <a href="view.php?id=<?php echo $supplier['id']; ?>" class="<?php echo ui_action_btn_class('view'); ?>" ><?php echo ui_action_btn('view'); ?></a>
                                <a href="form.php?id=<?php echo $supplier['id']; ?>" class="<?php echo ui_action_btn_class('edit'); ?>" ><?php echo ui_action_btn('edit'); ?></a>
                                <a href="delete.php?id=<?php echo (int) $supplier['id']; ?>" class="<?php echo ui_action_btn_class('delete'); ?>" title="Löschen" onclick="return confirm('Lieferant wirklich löschen?');"><?php echo ui_action_btn('delete'); ?></a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        
        <?php if (empty($suppliers)): ?>
            <p class="text-center">Keine Lieferanten gefunden.</p>
        <?php endif; ?>
    </main>
    
    <?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
