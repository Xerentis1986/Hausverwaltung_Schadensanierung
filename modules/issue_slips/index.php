<?php
require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../../includes/list_sort.php';

initDatabase();
Auth::requireLogin();

$sort = list_sort_from_request([
    'number' => 'i.issue_slip_number',
    'customer' => 'c.company_name',
    'project' => 'p.name',
    'status' => 'i.status',
    'date' => 'i.created_at',
], 'date', 'desc');
$sortParams = list_sort_query_params([], $sort);

$rows = db()->fetchAll(
    "SELECT i.*, c.company_name, p.name AS project_name
     FROM issue_slips i
     LEFT JOIN customers c ON c.id = i.customer_id
     LEFT JOIN projects p ON p.id = i.project_id
     ORDER BY {$sort['sql']}
     LIMIT 300"
);
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <title>Ausfolgescheine</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
</head>
<body>
<?php include __DIR__ . '/../../templates/header.php'; ?>
<?php include __DIR__ . '/../../templates/navigation.php'; ?>
<main class="main-content">
    <div class="page-header"><h1>Ausfolgescheine</h1></div>
    <div class="data-table-container">
        <table class="data-table" data-server-sort="1">
            <thead><tr>
                <?php echo list_sort_th('Nummer', 'number', $sort, $sortParams); ?>
                <?php echo list_sort_th('Kunde', 'customer', $sort, $sortParams); ?>
                <?php echo list_sort_th('Projekt', 'project', $sort, $sortParams); ?>
                <?php echo list_sort_th('Status', 'status', $sort, $sortParams); ?>
                <?php echo list_sort_th('Datum', 'date', $sort, $sortParams); ?>
                <th>Aktionen</th>
            </tr></thead>
            <tbody>
            <?php foreach ($rows as $r): ?>
                <tr>
                    <td><?php echo htmlspecialchars($r['issue_slip_number']); ?></td>
                    <td><?php echo htmlspecialchars($r['company_name'] ?? '-'); ?></td>
                    <td><?php echo htmlspecialchars($r['project_name'] ?? '-'); ?></td>
                    <td><span class="status-badge status-<?php echo htmlspecialchars($r['status']); ?>"><?php echo htmlspecialchars($r['status']); ?></span></td>
                    <td><?php echo date('d.m.Y H:i', strtotime($r['created_at'])); ?></td>
                    <td class="actions">
                        <a class="btn btn-sm btn-info" href="view.php?id=<?php echo (int)$r['id']; ?>">👁</a>
                        <a class="btn btn-sm btn-warning" href="form.php?id=<?php echo (int)$r['id']; ?>">✏</a>
                        <a class="btn btn-sm btn-danger" href="delete.php?id=<?php echo (int)$r['id']; ?>" onclick="return confirm('Ausfolgeschein wirklich löschen?');">🗑</a>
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

