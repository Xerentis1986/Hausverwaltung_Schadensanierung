<?php
/**
 * Papierkorb Übersicht
 * CRM & ERP System
 */

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../../db/trash_system.php';
require_once __DIR__ . '/../../includes/list_sort.php';

try {
    initDatabase();
} catch (Exception $e) {
    die('<h2>Datenbank-Fehler</h2><p>' . htmlspecialchars($e->getMessage()) . '</p>');
}

Auth::requireLogin();
Auth::requireAdmin(); // Nur Admins dürfen Papierkorb sehen

$filter = $_GET['filter'] ?? '';
$sort = list_sort_from_request([
    'type' => 't.original_table',
    'deleted' => 't.deleted_at',
    'user' => "CONCAT(IFNULL(u.last_name,''), ', ', IFNULL(u.first_name,''))",
], 'deleted', 'desc');
$sortParams = list_sort_query_params(['filter' => $filter], $sort);
$items = TrashSystem::getTrashItems(['table' => $filter, 'order_sql' => $sort['sql']]);

$success = $_GET['success'] ?? '';
$error = $_GET['error'] ?? '';

// Tabellen-Namen übersetzen
$tableLabels = [
    'invoices' => 'Rechnungen',
    'orders' => 'Aufträge',
    'offers' => 'Angebote',
    'customers' => 'Kunden',
    'projects' => 'Projekte',
    'articles' => 'Artikel',
    'suppliers' => 'Lieferanten',
    'purchase_orders' => 'Bestellungen',
    'expenses' => 'Ausgaben'
];
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Papierkorb - CRM & ERP System</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <style>
        .trash-item { background: #fff3cd; border-left: 4px solid #ffc107; }
        .trash-item:hover { background: #ffeeba; }
    </style>
</head>
<body>
    <?php include __DIR__ . '/../../templates/header.php'; ?>
    <?php include __DIR__ . '/../../templates/navigation.php'; ?>
    
    <main class="main-content">
        <div class="page-header">
            <h1>🗑 Papierkorb</h1>
            <div class="page-actions">
                <a href="empty.php" class="btn btn-danger" onclick="return confirm('Papierkorb wirklich leeren? Alle Elemente werden endgültig gelöscht!');">Papierkorb leeren</a>
                <a href="../../index.php" class="btn btn-secondary">← Dashboard</a>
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
                <?php echo list_sort_hidden_inputs($sort); ?>
                <div class="form-row">
                    <div class="form-group">
                        <select name="filter">
                            <option value="">Alle Typen</option>
                            <?php foreach ($tableLabels as $table => $label): ?>
                                <option value="<?php echo $table; ?>" <?php echo $filter === $table ? 'selected' : ''; ?>><?php echo $label; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <button type="submit" class="btn btn-secondary">Filtern</button>
                    <a href="index.php" class="btn btn-link">Zurücksetzen</a>
                </div>
            </form>
        </div>
        
        <!-- Papierkorb-Inhalt -->
        <div class="data-table-container">
            <table class="data-table" data-server-sort="1">
                <thead>
                    <tr>
                        <?php echo list_sort_th('Typ', 'type', $sort, $sortParams); ?>
                        <th>Bezeichnung</th>
                        <?php echo list_sort_th('Gelöscht am', 'deleted', $sort, $sortParams); ?>
                        <?php echo list_sort_th('Gelöscht von', 'user', $sort, $sortParams); ?>
                        <th>Aktionen</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($items as $item): 
                        $data = json_decode($item['data_json'], true);
                        $title = $data['title'] ?? $data['name'] ?? $data['invoice_number'] ?? $data['order_number'] ?? $data['offer_number'] ?? 'Unbekannt';
                    ?>
                        <tr class="trash-item">
                            <td><?php echo $tableLabels[$item['original_table']] ?? $item['original_table']; ?></td>
                            <td><strong><?php echo htmlspecialchars($title); ?></strong></td>
                            <td><?php echo date('d.m.Y H:i', strtotime($item['deleted_at'])); ?></td>
                            <td><?php echo htmlspecialchars(($item['first_name'] ?? '') . ' ' . ($item['last_name'] ?? '')); ?></td>
                            <td class="actions">
                                <a href="view.php?id=<?php echo $item['id']; ?>" class="<?php echo ui_action_btn_class('view'); ?>" ><?php echo ui_action_btn('view'); ?></a>
                                <a href="restore.php?id=<?php echo $item['id']; ?>" class="btn btn-sm btn-success" title="Wiederherstellen">↩</a>
                                <a href="delete.php?id=<?php echo $item['id']; ?>" class="<?php echo ui_action_btn_class('purge'); ?>" title="Endgültig löschen" onclick="return confirm('Endgültig löschen? Dies kann nicht rückgängig gemacht werden!');"><?php echo ui_action_btn('purge'); ?></a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        
        <?php if (empty($items)): ?>
            <p class="text-center">Der Papierkorb ist leer.</p>
        <?php endif; ?>
    </main>
    
    <?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
