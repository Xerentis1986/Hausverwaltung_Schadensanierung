<?php
declare(strict_types=1);

require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../../includes/list_sort.php';
require_once __DIR__ . '/crm_task.class.php';

initDatabase();
Auth::requireLogin();

$user = Auth::getCurrentUser();
$userId = (int) ($user['id'] ?? 0);

if (isset($_POST['status'], $_POST['task_id']) && empty($_POST['action'])) {
    CrmTask::updateStatus((int) $_POST['task_id'], (string) $_POST['status'], $userId);
    $qs = $_GET;
    unset($qs['success']);
    $qs['success'] = '1';
    header('Location: index.php?' . http_build_query($qs));
    exit;
}

$status = $_GET['status'] ?? 'open';
$customerId = isset($_GET['customer_id']) ? (int) $_GET['customer_id'] : 0;
$assignedFilter = isset($_GET['assigned_to']) ? (int) $_GET['assigned_to'] : 0;
$mine = !empty($_GET['mine']);

$customerFilter = null;
if ($customerId > 0) {
    require_once __DIR__ . '/../customers/customer.class.php';
    $customerFilter = Customer::getById($customerId);
}

if ($mine) {
    $assignedFilter = $userId;
}

$sort = list_sort_from_request([
    'date' => 't.created_at',
    'title' => 't.title',
    'source' => 't.source',
    'customer' => "COALESCE(NULLIF(TRIM(c.company_name), ''), CONCAT(IFNULL(c.last_name,''), ', ', IFNULL(c.first_name,'')))",
    'assigned' => "CONCAT(IFNULL(u.last_name,''), ', ', IFNULL(u.first_name,''))",
    'due' => 't.due_at',
    'next' => 'next_step_due',
    'status' => 't.status',
], 'date', 'desc');
$sortParams = list_sort_query_params([
    'status' => $status,
    'customer_id' => $customerId > 0 ? $customerId : '',
    'assigned_to' => $assignedFilter > 0 ? $assignedFilter : '',
    'mine' => $mine ? '1' : '',
], $sort);

$tasks = CrmTask::getAll(
    $status === 'all' ? null : $status,
    100,
    $customerId > 0 ? $customerId : null,
    $assignedFilter > 0 ? $assignedFilter : null,
    $sort['sql']
);
$statusLabels = CrmTask::statusLabels();
$sourceLabels = CrmTask::sourceLabels();
$priorityLabels = CrmTask::priorityLabels();
$users = Auth::getFilterUsers();
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <title>CRM-Aufgaben (Leads)</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
</head>
<body>
<?php include __DIR__ . '/../../templates/header.php'; ?>
<?php include __DIR__ . '/../../templates/navigation.php'; ?>
<main class="main-content">
    <div class="page-header">
        <h1>Leads &amp; Aufgaben</h1>
        <div class="page-actions">
            <a href="view.php?new=1" class="btn btn-primary">+ Neuer Lead</a>
            <?php if ($customerFilter): ?>
                <a href="../customers/view.php?id=<?php echo (int) $customerId; ?>" class="btn btn-secondary">← Kunde: <?php
                    echo htmlspecialchars(trim(
                        ($customerFilter['company_name'] ?? '') !== ''
                            ? $customerFilter['company_name']
                            : ($customerFilter['first_name'] . ' ' . $customerFilter['last_name'])
                    ));
                ?></a>
            <?php endif; ?>
        </div>
    </div>
    <?php if (!empty($_GET['success'])): ?><div class="alert alert-success">Aktualisiert.</div><?php endif; ?>
    <?php if (!empty($_GET['error'])): ?><div class="alert alert-error"><?php echo htmlspecialchars((string) $_GET['error']); ?></div><?php endif; ?>

    <form method="get" class="filter-bar" style="margin-bottom:1rem;display:flex;flex-wrap:wrap;gap:.75rem;align-items:flex-end;">
        <?php echo list_sort_hidden_inputs($sort); ?>
        <label>Status
        <select name="status" onchange="this.form.submit()">
            <?php foreach (['open' => 'Offen', 'in_progress' => 'In Bearbeitung', 'done' => 'Erledigt', 'all' => 'Alle'] as $k => $lab): ?>
                <option value="<?php echo $k; ?>" <?php echo $status === $k ? 'selected' : ''; ?>><?php echo $lab; ?></option>
            <?php endforeach; ?>
        </select></label>
        <label>Zuständig
        <select name="assigned_to" onchange="this.form.submit()">
            <option value="">Alle</option>
            <?php foreach ($users as $u): ?>
                <option value="<?php echo (int) $u['id']; ?>" <?php echo $assignedFilter === (int) $u['id'] && !$mine ? 'selected' : ''; ?>>
                    <?php echo htmlspecialchars($u['last_name'] . ', ' . $u['first_name']); ?>
                </option>
            <?php endforeach; ?>
        </select></label>
        <?php if ($customerId > 0): ?>
            <input type="hidden" name="customer_id" value="<?php echo (int) $customerId; ?>">
        <?php endif; ?>
        <a href="index.php?status=<?php echo urlencode($status); ?>&amp;assigned_to=<?php echo (int) $userId; ?>&amp;mine=1&amp;<?php echo http_build_query(['sort' => $sort['key'], 'dir' => strtolower($sort['dir'])]); ?>" class="btn btn-sm btn-secondary">Meine Leads</a>
        <?php if ($customerId > 0 || $assignedFilter > 0 || $mine): ?>
            <a href="index.php?status=<?php echo urlencode($status); ?>&amp;<?php echo http_build_query(['sort' => $sort['key'], 'dir' => strtolower($sort['dir'])]); ?>" class="btn btn-sm btn-secondary">Filter aufheben</a>
        <?php endif; ?>
    </form>

    <table class="data-table" data-server-sort="1">
        <thead>
        <tr>
            <?php echo list_sort_th('Datum', 'date', $sort, $sortParams); ?>
            <?php echo list_sort_th('Titel', 'title', $sort, $sortParams); ?>
            <?php echo list_sort_th('Quelle', 'source', $sort, $sortParams); ?>
            <?php echo list_sort_th('Kunde', 'customer', $sort, $sortParams); ?>
            <?php echo list_sort_th('Zuständig', 'assigned', $sort, $sortParams); ?>
            <?php echo list_sort_th('Fällig', 'due', $sort, $sortParams); ?>
            <?php echo list_sort_th('Nächster Schritt', 'next', $sort, $sortParams); ?>
            <?php echo list_sort_th('Status', 'status', $sort, $sortParams); ?>
            <th></th>
        </tr>
        </thead>
        <tbody>
        <?php foreach ($tasks as $t): ?>
            <tr>
                <td><?php echo !empty($t['created_at']) ? date('d.m.Y', strtotime((string) $t['created_at'])) : '—'; ?></td>
                <td><a href="view.php?id=<?php echo (int) $t['id']; ?>"><?php echo htmlspecialchars((string) $t['title']); ?></a></td>
                <td><?php
                    $src = (string) ($t['source'] ?? '');
                    echo htmlspecialchars($sourceLabels[$src] ?? $src);
                ?></td>
                <td><?php
                    if (!empty($t['customer_id'])) {
                        $cn = trim(($t['company_name'] ?? '') !== '' ? $t['company_name'] : ($t['first_name'] . ' ' . $t['last_name']));
                        echo '<a href="../customers/view.php?id=' . (int) $t['customer_id'] . '">' . htmlspecialchars($cn ?: '#' . (int) $t['customer_id']) . '</a>';
                    } else {
                        echo '—';
                    }
                ?></td>
                <td><?php
                    $assignName = Auth::userDisplayName(
                        !empty($t['assigned_to']) ? (int) $t['assigned_to'] : null,
                        $t['assign_first'] ?? null,
                        $t['assign_last'] ?? null
                    );
                    echo $assignName !== '' ? htmlspecialchars($assignName) : '—';
                ?></td>
                <td><?php echo !empty($t['due_date']) ? date('d.m.Y', strtotime((string) $t['due_date'])) : '—'; ?></td>
                <td><?php
                    if (!empty($t['next_step_title'])) {
                        echo htmlspecialchars((string) $t['next_step_title']);
                        if (!empty($t['next_step_due'])) {
                            echo ' <span class="hint">(' . date('d.m.Y H:i', strtotime((string) $t['next_step_due'])) . ')</span>';
                        }
                    } else {
                        echo '—';
                    }
                ?></td>
                <td>
                    <form method="post" style="display:inline;">
                        <input type="hidden" name="task_id" value="<?php echo (int) $t['id']; ?>">
                        <select name="status" onchange="this.form.submit()">
                            <?php foreach ($statusLabels as $k => $lab): ?>
                                <option value="<?php echo $k; ?>" <?php echo ($t['status'] ?? '') === $k ? 'selected' : ''; ?>><?php echo $lab; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </form>
                </td>
                <td><a href="view.php?id=<?php echo (int) $t['id']; ?>" class="btn btn-sm btn-primary">Bearbeiten</a></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php if (!$tasks): ?>
        <p class="text-muted">Keine Leads in dieser Ansicht.</p>
    <?php endif; ?>
</main>
<?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
