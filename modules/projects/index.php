<?php
/**
 * Projekte Übersicht
 * CRM & ERP System
 */

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../../includes/list_sort.php';
require_once __DIR__ . '/../../includes/list_columns.php';
require_once __DIR__ . '/project.class.php';
require_once __DIR__ . '/../customers/customer.class.php';
require_once __DIR__ . '/../sorglos24/sorglos24.class.php';

initDatabase();
Auth::requireLogin();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['status_id'], $_POST['project_id'])) {
    Sorglos24::toggleStatus((int) $_POST['project_id'], (int) $_POST['status_id'], !empty($_POST['value']) ? 1 : 0);
    $back = 'index.php';
    $ref = (string) ($_SERVER['HTTP_REFERER'] ?? '');
    $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
    $refHost = (string) (parse_url($ref, PHP_URL_HOST) ?? '');
    if ($ref !== '' && $refHost === $host) {
        $back = $ref;
    }
    header('Location: ' . $back);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['milestone'], $_POST['project_id'])) {
    $col = (string) $_POST['milestone'];
    if (isset(Sorglos24::MILESTONES[$col])) {
        Sorglos24::setMilestone((int) $_POST['project_id'], $col, !empty($_POST['value']) ? 1 : 0);
    }
    $back = 'index.php' . (isset($_SERVER['QUERY_STRING']) && $_SERVER['QUERY_STRING'] !== '' ? '' : '');
    $ref = (string) ($_SERVER['HTTP_REFERER'] ?? '');
    $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
    $refHost = (string) (parse_url($ref, PHP_URL_HOST) ?? '');
    if ($ref !== '' && $refHost === $host) {
        $back = $ref;
    }
    header('Location: ' . $back);
    exit;
}

$filters = [
    'status' => $_GET['status'] ?? '',
    'damage_type' => $_GET['damage_type'] ?? '',
    'customer_id' => $_GET['customer_id'] ?? '',
    'staff_id' => $_GET['staff_id'] ?? '',
    'q' => trim((string) ($_GET['q'] ?? '')),
    'milestone_id' => (int) ($_GET['milestone_id'] ?? 0),
];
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
$statusFlags = Sorglos24::statusFlagsFor(array_map(static fn ($row) => (int) $row['id'], $projects));
$usedStatus = [];
foreach ($statusFlags as $set) {
    foreach (array_keys($set) as $sid) {
        $usedStatus[(int) $sid] = true;
    }
}
$statusColumns = array_values(array_filter(Sorglos24::projectStatuses(false), static function (array $status) use ($usedStatus): bool {
    return !empty($status['is_active']) || isset($usedStatus[(int) ($status['id'] ?? 0)]);
}));
$pdfQuery = $_GET;
unset($pdfQuery['milestone']);
$listColumnExtras = list_columns_bind('projects', $projects);
$filterCustomers = Customer::getAll([], 500, 0);
$filterUsers = Auth::getFilterUsers();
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
            <div>
                <a href="../sorglos24/search.php" class="btn btn-secondary">Suche</a>
                <a href="../sorglos24/project_setup.php" class="btn btn-secondary">Arten und Status</a>
                <a href="pdf_export.php?list=1&amp;<?php echo htmlspecialchars(http_build_query($pdfQuery)); ?>" class="btn btn-secondary">Listen-PDF</a>
                <a href="../sorglos24/drying.php" class="btn btn-secondary">Trockenlegung</a>
                <a href="../sorglos24/absences.php" class="btn btn-secondary">Abwesenheit</a>
                <?php if (Auth::isAdmin()): ?><a href="../sorglos24/backup.php" class="btn btn-secondary">Sicherung</a><?php endif; ?>
                <a href="form.php" class="btn btn-primary">+ Neues Projekt</a>
            </div>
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
                <select name="damage_type">
                    <option value="">Alle Arten</option>
                    <?php foreach (Sorglos24::projectTypes(false) as $type): ?>
                        <option value="<?php echo htmlspecialchars((string) $type['code']); ?>" <?php echo ($filters['damage_type'] ?? '') === ($type['code'] ?? '') ? 'selected' : ''; ?>><?php echo htmlspecialchars((string) $type['name']); ?></option>
                    <?php endforeach; ?>
                </select>
                <select name="milestone_id">
                    <option value="0">Alle Meilensteine</option>
                    <?php foreach ($statusColumns as $status): if ((int) ($status['id'] ?? 0) <= 0) continue; ?>
                        <option value="<?php echo (int) $status['id']; ?>" <?php echo (int) $filters['milestone_id'] === (int) $status['id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars((string) $status['name']); ?></option>
                    <?php endforeach; ?>
                </select>
                <select name="customer_id">
                    <option value="">Alle Kunden</option>
                    <?php foreach ($filterCustomers as $c): ?>
                        <option value="<?php echo (int) $c['id']; ?>" <?php echo (string) ($filters['customer_id'] ?? '') === (string) $c['id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars(Sorglos24::customerLabel($c)); ?></option>
                    <?php endforeach; ?>
                </select>
                <select name="staff_id">
                    <option value="">Alle Mitarbeiter</option>
                    <?php foreach ($filterUsers as $u): ?>
                        <option value="<?php echo (int) $u['id']; ?>" <?php echo (string) ($filters['staff_id'] ?? '') === (string) $u['id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($u['last_name'] . ', ' . $u['first_name']); ?></option>
                    <?php endforeach; ?>
                </select>
                <input type="search" name="q" value="<?php echo htmlspecialchars((string) ($filters['q'] ?? '')); ?>" placeholder="Nummer, Name, Kurzbeschreibung">
                <button type="submit" class="btn btn-secondary">Filtern</button>
            </form>
        </div>
        
        <div class="data-table-container">
            <table class="data-table" data-server-sort="1" data-list-entity="projects">
                <thead>
                    <tr>
                        <?php echo list_sort_th('Projekt-Nr.', 'number', $sort, $sortParams, ['data-db-field' => 'project_number']); ?>
                        <?php echo list_sort_th('Name', 'name', $sort, $sortParams, ['data-db-field' => 'name']); ?>
                        <th data-db-field="short_description">Kurzbeschreibung</th>
                        <?php echo list_sort_th('Kunde', 'customer', $sort, $sortParams); ?>
                        <?php foreach ($statusColumns as $status): ?>
                            <?php $field = Sorglos24::statusColumnMap()[(string) ($status['system_key'] ?? '')] ?? ('st_' . (int) ($status['id'] ?? 0)); ?>
                            <th data-db-field="<?php echo htmlspecialchars($field); ?>"><?php echo htmlspecialchars((string) $status['name']); ?></th>
                        <?php endforeach; ?>
                        <?php echo list_sort_th('Start', 'start', $sort, $sortParams, ['data-db-field' => 'start_date']); ?>
                        <?php echo list_sort_th('Ende', 'end', $sort, $sortParams, ['data-db-field' => 'end_date']); ?>
                        <?php echo list_sort_th('Status', 'status', $sort, $sortParams, ['data-db-field' => 'status']); ?>
                        <?php if ($showReferenceCol): ?><th data-db-field="is_reference">Referenz</th><?php endif; ?>
                        <?php echo list_sort_th('Budget', 'budget', $sort, $sortParams, ['data-db-field' => 'budget']); ?>
                        <?php echo list_columns_heads($listColumnExtras); ?>
                        <th>Aktionen</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($projects as $project): ?>
                        <tr tabindex="0" data-view-href="view.php?id=<?php echo (int) $project['id']; ?>" data-edit-href="form.php?id=<?php echo (int) $project['id']; ?>">
                            <td><?php echo htmlspecialchars($project['project_number']); ?></td>
                            <td><?php echo htmlspecialchars($project['name']); ?></td>
                            <td><?php echo htmlspecialchars((string) ($project['short_description'] ?? '')); ?></td>
                            <td><?php echo htmlspecialchars($project['company_name'] ?? trim($project['first_name'] . ' ' . $project['last_name'])); ?></td>
                            <?php foreach ($statusColumns as $status): ?>
                            <?php
                                $sid = (int) ($status['id'] ?? 0);
                                $on = $sid > 0
                                    ? !empty($statusFlags[(int) $project['id']][$sid])
                                    : !empty($project[Sorglos24::statusColumnMap()[(string) ($status['system_key'] ?? '')] ?? '']);
                            ?>
                            <td>
                                <?php if ($sid > 0): ?>
                                <form method="post">
                                    <input type="hidden" name="project_id" value="<?php echo (int) $project['id']; ?>">
                                    <input type="hidden" name="status_id" value="<?php echo $sid; ?>">
                                    <input type="hidden" name="value" value="<?php echo $on ? '0' : '1'; ?>">
                                    <button type="submit" title="<?php echo htmlspecialchars((string) $status['name']); ?>" style="border:0;background:transparent;cursor:pointer;font-size:16px"><?php echo $on ? '✓' : '☐'; ?></button>
                                </form>
                                <?php else: ?>
                                    <?php echo $on ? '✓' : '☐'; ?>
                                <?php endif; ?>
                            </td>
                            <?php endforeach; ?>
                            <td><?php echo $project['start_date'] ? date('d.m.Y', strtotime($project['start_date'])) : '-'; ?></td>
                            <td><?php echo $project['end_date'] ? date('d.m.Y', strtotime($project['end_date'])) : '-'; ?></td>
                            <td><span class="status-badge status-<?php echo $project['status']; ?>"><?php echo $statusLabels[$project['status']] ?? $project['status']; ?></span></td>
                            <?php if ($showReferenceCol): ?>
                            <td><?php echo !empty($project['is_reference']) ? '✓' : '—'; ?></td>
                            <?php endif; ?>
                            <td><?php echo number_format($project['budget'], 2, ',', '.'); ?> €</td>
                            <?php echo list_columns_cells($project, $listColumnExtras); ?>
                            <td class="actions">
                                <a href="pdf_export.php?id=<?php echo (int) $project['id']; ?>">Stamm</a>
                                <a href="../sorglos24/work_report.php?project_id=<?php echo (int) $project['id']; ?>">Bericht</a>
                                <a href="../sorglos24/mail.php?project_id=<?php echo (int) $project['id']; ?>">E-Mail</a>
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

    <script>
    (function () {
        var interactive = 'a, button, input, select, textarea, label, form';

        function projectRow(target, attr) {
            if (!target || !target.closest) return null;
            if (target.closest(interactive)) return null;
            var row = target.closest('table.data-table tbody tr[' + attr + ']');
            if (!row || !row.closest('.main-content')) return null;
            return row;
        }

        document.addEventListener('click', function (e) {
            if (e.defaultPrevented || e.button !== 0) return;
            if (e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return;
            var row = projectRow(e.target, 'data-view-href');
            if (!row) return;
            var href = row.getAttribute('data-view-href');
            if (href) window.location.href = href;
        });

        document.addEventListener('contextmenu', function (e) {
            if (e.ctrlKey || e.metaKey || e.shiftKey) return;
            var row = projectRow(e.target, 'data-edit-href');
            if (!row) return;
            var href = row.getAttribute('data-edit-href');
            if (!href) return;
            e.preventDefault();
            e.stopImmediatePropagation();
            window.location.href = href;
        }, true);

        document.addEventListener('keydown', function (e) {
            if (e.key !== 'Enter' || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return;
            var row = e.target;
            if (!row || row.tagName !== 'TR' || !row.getAttribute('data-view-href')) return;
            if (!row.closest || !row.closest('table.data-table')) return;
            e.preventDefault();
            window.location.href = row.getAttribute('data-view-href');
        });
    })();
    </script>
    
    <?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>