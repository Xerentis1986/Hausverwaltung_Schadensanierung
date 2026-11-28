<?php
declare(strict_types=1);

require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/crm_suite.class.php';
require_once __DIR__ . '/../crm_tasks/crm_task.class.php';

initDatabase();
Auth::requireLogin();

$user = Auth::getCurrentUser();
$userId = (int) ($user['id'] ?? 0);
$error = '';
$success = $_GET['success'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');
    try {
        if ($action === 'move_stage') {
            $taskId = (int) ($_POST['task_id'] ?? 0);
            $stageId = (int) ($_POST['stage_id'] ?? 0);
            if ($taskId > 0 && $stageId > 0) {
                CrmSuite::moveTaskToStage($taskId, $stageId, $userId);
            }
            header('Location: pipeline.php?success=' . urlencode('Lead verschoben.'));
            exit;
        }
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

$mineOnly = !empty($_GET['mine']);
$assignedTo = $mineOnly ? $userId : (isset($_GET['assigned_to']) ? (int) $_GET['assigned_to'] : 0);
$stages = CrmSuite::getPipelineStages();
$board = CrmSuite::getPipelineBoard($assignedTo > 0 ? $assignedTo : null);
$users = Auth::getFilterUsers();
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <title>CRM Pipeline</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <style>
        .kanban { display: flex; gap: 12px; overflow-x: auto; padding-bottom: 1rem; align-items: flex-start; }
        .kanban-col { min-width: 240px; max-width: 280px; flex: 0 0 260px; background: #f1f5f9; border-radius: 8px; padding: 10px; }
        .kanban-col h3 { margin: 0 0 10px; font-size: .95rem; }
        .kanban-card { background: #fff; border: 1px solid #e2e8f0; border-radius: 6px; padding: 10px; margin-bottom: 8px; }
        .kanban-card strong { display: block; margin-bottom: 4px; }
        .kanban-meta { font-size: .8rem; color: #64748b; }
        @media (max-width: 768px) {
            .kanban { flex-direction: column; overflow-x: visible; }
            .kanban-col { min-width: 0; max-width: none; flex: 1 1 auto; width: 100%; }
        }
    </style>
</head>
<body>
<?php include __DIR__ . '/../../templates/header.php'; ?>
<?php include __DIR__ . '/../../templates/navigation.php'; ?>
<main class="main-content">
    <div class="page-header">
        <h1>Verkaufs-Pipeline</h1>
        <div class="page-actions">
            <a href="index.php" class="btn btn-secondary">← CRM Suite</a>
            <a href="../crm_tasks/view.php?new=1" class="btn btn-primary">+ Lead</a>
        </div>
    </div>

    <?php if ($success): ?><div class="alert alert-success"><?php echo htmlspecialchars((string) $success); ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>

    <form method="get" class="filter-bar" style="margin-bottom:1rem;display:flex;flex-wrap:wrap;gap:.75rem;align-items:flex-end;">
        <label>Zuständig
            <select name="assigned_to" onchange="this.form.mine.value='';this.form.submit()">
                <option value="">Alle</option>
                <?php foreach ($users as $u): ?>
                    <option value="<?php echo (int) $u['id']; ?>" <?php echo $assignedTo === (int) $u['id'] && !$mineOnly ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($u['last_name'] . ', ' . $u['first_name']); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>
        <input type="hidden" name="mine" value="">
        <label><input type="checkbox" name="mine" value="1" <?php echo $mineOnly ? 'checked' : ''; ?> onchange="this.form.assigned_to.value='';this.form.submit()"> Nur meine</label>
    </form>

    <div class="kanban">
        <?php foreach ($stages as $stage): ?>
            <?php $slug = (string) $stage['slug']; $cards = $board[$slug] ?? []; ?>
            <div class="kanban-col">
                <h3><?php echo htmlspecialchars((string) $stage['title']); ?> (<?php echo count($cards); ?>)</h3>
                <?php foreach ($cards as $card): ?>
                    <?php
                    $cust = trim(($card['company_name'] ?? '') !== '' ? $card['company_name'] : ($card['last_name'] . ', ' . $card['first_name']));
                    ?>
                    <div class="kanban-card">
                        <strong><a href="../crm_tasks/view.php?id=<?php echo (int) $card['id']; ?>"><?php echo htmlspecialchars((string) ($card['title'] ?? 'Lead')); ?></a></strong>
                        <div class="kanban-meta"><?php echo htmlspecialchars($cust); ?></div>
                        <?php if (!empty($card['deal_value'])): ?>
                            <div class="kanban-meta"><?php echo number_format((float) $card['deal_value'], 2, ',', '.'); ?> €</div>
                        <?php endif; ?>
                        <form method="post" style="margin-top:8px;">
                            <input type="hidden" name="action" value="move_stage">
                            <input type="hidden" name="task_id" value="<?php echo (int) $card['id']; ?>">
                            <select name="stage_id" onchange="this.form.submit()" style="width:100%;font-size:.8rem;">
                                <?php foreach ($stages as $s): ?>
                                    <option value="<?php echo (int) $s['id']; ?>" <?php echo (int) ($card['pipeline_stage_id'] ?? 0) === (int) $s['id'] ? 'selected' : ''; ?>>
                                        → <?php echo htmlspecialchars((string) $s['title']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </form>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endforeach; ?>
    </div>
</main>
<?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
