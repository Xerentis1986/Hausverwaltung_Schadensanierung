<?php
/**
 * Projekte Übersicht
 * CRM & ERP System
 */

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/project.class.php';

initDatabase();
Auth::requireLogin();

$filters = ['status' => $_GET['status'] ?? ''];
$projects = Project::getAll($filters, 50, 0);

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
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Projekt-Nr.</th>
                        <th>Name</th>
                        <th>Kunde</th>
                        <th>Start</th>
                        <th>Ende</th>
                        <th>Status</th>
                        <th>Budget</th>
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
                            <td><?php echo number_format($project['budget'], 2, ',', '.'); ?> €</td>
                            <td class="actions">
                                <a href="view.php?id=<?php echo $project['id']; ?>" class="<?php echo ui_action_btn_class('view'); ?>"><?php echo ui_action_btn('view'); ?></a>
                                <a href="form.php?id=<?php echo $project['id']; ?>" class="<?php echo ui_action_btn_class('edit'); ?>"><?php echo ui_action_btn('edit'); ?></a>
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