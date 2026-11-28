<?php
/**
 * Projekte Übersicht
 * CRM & ERP System
 */

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../../includes/list_sort.php';
require_once __DIR__ . '/project.class.php';

initDatabase();
Auth::requireLogin();

$filters = ['status' => $_GET['status'] ?? ''];
$sort = list_sort_from_request([
    'number' => 'p.project_number',
    'name' => 'p.name',
    'customer' => "COALESCE(NULLIF(TRIM(c.company_name), ''), CONCAT(IFNULL(c.last_name,''), ', ', IFNULL(c.first_name,'')))",
    'start' => 'p.start_date',
    'end' => 'p.end_date',
    'status' => 'p.status',
    'budget' => 'p.budget',
    'created' => 'p.created_at',
], 'created', 'desc');
$filters['order_sql'] = $sort['sql'];
$sortParams = list_sort_query_params($filters, $sort);
$projects = Project::getAll($filters, 50, 0);
$showReferenceCol = db()->columnExists('projects', 'is_reference');

$statusLabels = ['planning' => 'Planung', 'active' => 'Aktiv', 'on_hold' => 'Pausiert', 'completed' => 'Abgeschlossen', 'cancelled' => 'Abgebrochen'];
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <title>Projekte - CRM & ERP</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
</head>
<body>
    <?php include __DIR__ . '/../../templates/header.php'; ?>
    <?php include __DIR__ . '/../../templates/navigation.php'; ?>
    
    <main class="main-content">
        <div class="page-header">
            <h1>Projekte</h1>
            <a href="form.php" class="btn btn-primary">+ Neues Projekt</a>
        </div>
        
        <div class="filter-bar">
            <form method="GET">
                <?php echo list_sort_hidden_inputs($sort); ?>
                <select name="status">
                    <option value="">Alle Status</option>
                    <?php foreach ($statusLabels as $key => $label): ?>
                        <option value="<?php echo $key; ?>" <?php echo $filters['status'] === $key ? 'selected' : ''; ?>><?php echo $label; ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="btn btn-secondary">Filtern</button>
            </form>
        </div>
        
        <div class="data-table-container">
            <table class="data-table" data-server-sort="1">
                <thead>
                    <tr>
                        <?php echo list_sort_th('Projekt-Nr.', 'number', $sort, $sortParams); ?>
                        <?php echo list_sort_th('Name', 'name', $sort, $sortParams); ?>
                        <?php echo list_sort_th('Kunde', 'customer', $sort, $sortParams); ?>
                        <?php echo list_sort_th('Start', 'start', $sort, $sortParams); ?>
                        <?php echo list_sort_th('Ende', 'end', $sort, $sortParams); ?>
                        <?php echo list_sort_th('Status', 'status', $sort, $sortParams); ?>
                        <?php if ($showReferenceCol): ?><th>Referenz</th><?php endif; ?>
                        <?php echo list_sort_th('Budget', 'budget', $sort, $sortParams); ?>
                        <th>Aktionen</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($projects as $project): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($project['project_number']); ?></td>
                            <td><?php echo htmlspecialchars($project['name']); ?></td>
                            <td><?php echo htmlspecialchars($project['company_name'] ?? trim($project['first_name'] . ' ' . $project['last_name'])); ?></td>
                            <td><?php echo $project['start_date'] ? date('d.m.Y', strtotime($project['start_date'])) : '-'; ?></td>
                            <td><?php echo $project['end_date'] ? date('d.m.Y', strtotime($project['end_date'])) : '-'; ?></td>
                            <td><span class="status-badge status-<?php echo $project['status']; ?>"><?php echo $statusLabels[$project['status']] ?? $project['status']; ?></span></td>
                            <?php if ($showReferenceCol): ?>
                            <td><?php echo !empty($project['is_reference']) ? '✓' : '—'; ?></td>
                            <?php endif; ?>
                            <td><?php echo number_format($project['budget'], 2, ',', '.'); ?> €</td>
                            <td class="actions">
                                <a href="view.php?id=<?php echo $project['id']; ?>" class="<?php echo ui_action_btn_class('view'); ?>"><?php echo ui_action_btn('view'); ?></a>
                                <a href="form.php?id=<?php echo $project['id']; ?>" class="<?php echo ui_action_btn_class('edit'); ?>"><?php echo ui_action_btn('edit'); ?></a>
                                <a href="delete.php?id=<?php echo (int) $project['id']; ?>" class="<?php echo ui_action_btn_class('delete'); ?>" title="Löschen" onclick="return confirm('Projekt wirklich löschen?');"><?php echo ui_action_btn('delete'); ?></a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </main>
    
    <?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>