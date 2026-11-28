<?php
declare(strict_types=1);

require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/crm_task.class.php';
require_once __DIR__ . '/../customers/customer.class.php';
require_once __DIR__ . '/../crm_suite/crm_suite.class.php';

initDatabase();
Auth::requireLogin();

$user = Auth::getCurrentUser();
$userId = (int) ($user['id'] ?? 0);
$taskId = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$isNew = $taskId <= 0 || !empty($_GET['new']);

$users = Auth::getFilterUsers();
$customers = Customer::getAll([], 500, 0);
$pipelineStages = CrmSuite::getPipelineStages();
$statusLabels = CrmTask::statusLabels();
$priorityLabels = CrmTask::priorityLabels();
$sourceLabels = CrmTask::sourceLabels();
$activityLabels = CrmTask::activityLabels();

$error = '';
$success = $_GET['success'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');
    $redirectId = (int) ($_POST['task_id'] ?? $taskId);
    try {
        if ($action === 'save_task') {
            $payload = [
                'title' => $_POST['title'] ?? '',
                'description' => $_POST['description'] ?? '',
                'status' => $_POST['status'] ?? 'open',
                'priority' => $_POST['priority'] ?? 'medium',
                'due_date' => $_POST['due_date'] ?? '',
                'assigned_to' => $_POST['assigned_to'] ?? '',
                'customer_id' => $_POST['customer_id'] ?? '',
                'offer_id' => $_POST['offer_id'] ?? '',
                'pipeline_stage_id' => $_POST['pipeline_stage_id'] ?? '',
                'deal_value' => $_POST['deal_value'] ?? '',
                'score' => $_POST['score'] ?? '',
            ];
            if ($isNew || $redirectId <= 0) {
                $payload['source'] = 'manual';
                $redirectId = CrmTask::create($payload, $userId);
                header('Location: view.php?id=' . $redirectId . '&success=' . urlencode('Lead angelegt.'));
            } else {
                CrmTask::update($redirectId, $payload, $userId);
                header('Location: view.php?id=' . $redirectId . '&success=' . urlencode('Lead gespeichert.'));
            }
            exit;
        }
        if ($action === 'add_note' && $redirectId > 0) {
            CrmTask::addNote($redirectId, (string) ($_POST['note'] ?? ''), $userId);
            header('Location: view.php?id=' . $redirectId . '&success=' . urlencode('Notiz hinzugefügt.'));
            exit;
        }
        if ($action === 'add_step' && $redirectId > 0) {
            $due = trim((string) ($_POST['step_due_at'] ?? ''));
            if ($due !== '') {
                $due = str_replace('T', ' ', $due);
                if (strlen($due) === 16) {
                    $due .= ':00';
                }
            }
            CrmTask::addStep($redirectId, [
                'title' => $_POST['step_title'] ?? '',
                'due_at' => $due,
                'assigned_to' => $_POST['step_assigned_to'] ?? '',
            ], $userId);
            header('Location: view.php?id=' . $redirectId . '&success=' . urlencode('Nächster Schritt geplant.'));
            exit;
        }
        if ($action === 'complete_step' && $redirectId > 0) {
            CrmTask::completeStep((int) ($_POST['step_id'] ?? 0), $userId);
            header('Location: view.php?id=' . $redirectId . '&success=' . urlencode('Schritt erledigt.'));
            exit;
        }
        if ($action === 'create_offer' && $redirectId > 0) {
            $result = CrmSuite::createOfferFromLead($redirectId, $userId);
            if (empty($result['success'])) {
                throw new RuntimeException((string) ($result['message'] ?? 'Angebot konnte nicht erstellt werden.'));
            }
            header('Location: ../offers/view.php?id=' . (int) $result['offer_id'] . '&success=' . urlencode('Angebot aus Lead erstellt.'));
            exit;
        }
        if ($action === 'convert_order' && $redirectId > 0) {
            $result = CrmSuite::convertLeadToOrder($redirectId, $userId);
            if (empty($result['success'])) {
                throw new RuntimeException((string) ($result['message'] ?? 'Auftrag konnte nicht erstellt werden.'));
            }
            header('Location: ../orders/view.php?id=' . (int) $result['order_id'] . '&success=' . urlencode('Auftrag aus Lead erstellt.'));
            exit;
        }
        if ($action === 'delete_task' && $redirectId > 0) {
            CrmTask::delete($redirectId);
            header('Location: index.php?success=' . urlencode('Lead gelöscht.'));
            exit;
        }
    } catch (Throwable $e) {
        $error = $e->getMessage();
        if ($redirectId > 0) {
            $taskId = $redirectId;
            $isNew = false;
        }
    }
}

$task = null;
if (!$isNew && $taskId > 0) {
    $task = CrmTask::getDetail($taskId);
    if (!$task) {
        header('Location: index.php?error=' . urlencode('Lead nicht gefunden.'));
        exit;
    }
}

$form = $task ?: [
    'title' => '',
    'description' => '',
    'status' => 'open',
    'priority' => 'medium',
    'due_date' => '',
    'assigned_to' => '',
    'customer_id' => isset($_GET['customer_id']) ? (int) $_GET['customer_id'] : '',
    'offer_id' => isset($_GET['offer_id']) ? (int) $_GET['offer_id'] : '',
    'source' => 'manual',
    'notes' => [],
    'steps' => [],
    'activities' => [],
];
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <title><?php echo $isNew ? 'Neuer Lead' : 'Lead #' . (int) $taskId; ?> – CRM</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <style>
        .lead-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 1.5rem; align-items: start; }
        @media (max-width: 960px) { .lead-grid { grid-template-columns: 1fr; } }
        .lead-panel { background: #fff; border: 1px solid #e2e8f0; border-radius: 8px; padding: 1.25rem; margin-bottom: 1rem; }
        .lead-panel h3 { margin: 0 0 1rem; font-size: 1.05rem; }
        .activity-item { border-left: 3px solid #3b82f6; padding: .5rem .75rem; margin-bottom: .75rem; background: #f8fafc; }
        .activity-meta { font-size: .85rem; color: #64748b; margin-bottom: .25rem; }
        .step-row { display: flex; gap: .75rem; align-items: flex-start; padding: .75rem 0; border-bottom: 1px solid #eee; }
        .step-row.done { opacity: .65; }
        .note-item { padding: .75rem 0; border-bottom: 1px solid #eee; }
        .badge-open { background: #fef3c7; color: #92400e; padding: 2px 8px; border-radius: 4px; font-size: .8rem; }
        .badge-done { background: #d1fae5; color: #065f46; padding: 2px 8px; border-radius: 4px; font-size: .8rem; }
    </style>
</head>
<body>
<?php include __DIR__ . '/../../templates/header.php'; ?>
<?php include __DIR__ . '/../../templates/navigation.php'; ?>
<main class="main-content">
    <div class="page-header">
        <h1><?php echo $isNew ? 'Neuer Lead' : 'Lead bearbeiten'; ?></h1>
        <div class="page-actions">
            <a href="index.php" class="btn btn-secondary">← Pipeline</a>
            <?php if (!$isNew && !empty($form['customer_id'])): ?>
                <a href="../customers/view.php?id=<?php echo (int) $form['customer_id']; ?>#website-leads" class="btn btn-secondary">Kunde</a>
            <?php endif; ?>
            <?php if (!$isNew && !empty($form['offer_id'])): ?>
                <a href="../offers/view.php?id=<?php echo (int) $form['offer_id']; ?>" class="btn btn-secondary">Angebot</a>
            <?php endif; ?>
            <?php if (!$isNew && !empty($form['order_id'])): ?>
                <a href="../orders/view.php?id=<?php echo (int) $form['order_id']; ?>" class="btn btn-secondary">Auftrag</a>
            <?php endif; ?>
            <?php if (!$isNew): ?>
                <a href="../crm_suite/pipeline.php" class="btn btn-secondary">Pipeline</a>
                <form method="post" style="display:inline;" onsubmit="return confirm('Lead wirklich unwiderruflich löschen?');">
                    <input type="hidden" name="action" value="delete_task">
                    <input type="hidden" name="task_id" value="<?php echo (int) $taskId; ?>">
                    <button type="submit" class="btn btn-danger">Löschen</button>
                </form>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($success): ?><div class="alert alert-success"><?php echo htmlspecialchars((string) $success); ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>

    <?php if (!$isNew && !empty($form['customer_id'])): ?>
    <div class="lead-panel" style="margin-bottom:1rem;">
        <h3>Lead → Angebot → Auftrag</h3>
        <div style="display:flex;flex-wrap:wrap;gap:.5rem;">
            <?php if (empty($form['offer_id'])): ?>
            <form method="post">
                <input type="hidden" name="action" value="create_offer">
                <input type="hidden" name="task_id" value="<?php echo (int) $taskId; ?>">
                <button type="submit" class="btn btn-primary">Angebot erstellen</button>
            </form>
            <?php endif; ?>
            <?php if (empty($form['order_id'])): ?>
            <form method="post">
                <input type="hidden" name="action" value="convert_order">
                <input type="hidden" name="task_id" value="<?php echo (int) $taskId; ?>">
                <button type="submit" class="btn btn-secondary">In Auftrag umwandeln</button>
            </form>
            <?php endif; ?>
            <a href="../crm_suite/appointments.php?customer_id=<?php echo (int) $form['customer_id']; ?>&task_id=<?php echo (int) $taskId; ?>" class="btn btn-secondary">Termin planen</a>
        </div>
    </div>
    <?php endif; ?>

    <div class="lead-grid">
        <div>
            <div class="lead-panel">
                <h3>Stammdaten</h3>
                <form method="post">
                    <input type="hidden" name="action" value="save_task">
                    <input type="hidden" name="task_id" value="<?php echo (int) $taskId; ?>">
                    <div class="form-group">
                        <label>Titel *</label>
                        <input type="text" name="title" required value="<?php echo htmlspecialchars((string) ($form['title'] ?? '')); ?>">
                    </div>
                    <div class="form-group">
                        <label>Beschreibung</label>
                        <textarea name="description" rows="5"><?php echo htmlspecialchars((string) ($form['description'] ?? '')); ?></textarea>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label>Status</label>
                            <select name="status">
                                <?php foreach ($statusLabels as $k => $lab): ?>
                                    <option value="<?php echo $k; ?>" <?php echo ($form['status'] ?? '') === $k ? 'selected' : ''; ?>><?php echo htmlspecialchars($lab); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Priorität</label>
                            <select name="priority">
                                <?php foreach ($priorityLabels as $k => $lab): ?>
                                    <option value="<?php echo $k; ?>" <?php echo ($form['priority'] ?? '') === $k ? 'selected' : ''; ?>><?php echo htmlspecialchars($lab); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Fällig (Lead)</label>
                            <input type="date" name="due_date" value="<?php echo htmlspecialchars(substr((string) ($form['due_date'] ?? ''), 0, 10)); ?>">
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label>Zuständig (delegieren)</label>
                            <select name="assigned_to">
                                <option value="">— nicht zugewiesen —</option>
                                <?php foreach ($users as $u): ?>
                                    <option value="<?php echo (int) $u['id']; ?>" <?php echo (string) ($form['assigned_to'] ?? '') === (string) $u['id'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($u['last_name'] . ', ' . $u['first_name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Kunde</label>
                            <select name="customer_id">
                                <option value="">—</option>
                                <?php foreach ($customers as $c): ?>
                                    <?php
                                    $cLabel = trim(($c['company_name'] ?? '') !== '' ? $c['company_name'] : ($c['last_name'] . ' ' . $c['first_name']));
                                    ?>
                                    <option value="<?php echo (int) $c['id']; ?>" <?php echo (string) ($form['customer_id'] ?? '') === (string) $c['id'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($cLabel . ' (' . ($c['email'] ?? '') . ')'); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Angebot-ID</label>
                            <input type="number" name="offer_id" min="0" value="<?php echo !empty($form['offer_id']) ? (int) $form['offer_id'] : ''; ?>">
                        </div>
                    </div>
                    <?php if ($pipelineStages): ?>
                    <div class="form-row">
                        <div class="form-group">
                            <label>Pipeline-Stufe</label>
                            <select name="pipeline_stage_id">
                                <option value="">—</option>
                                <?php foreach ($pipelineStages as $st): ?>
                                    <option value="<?php echo (int) $st['id']; ?>" <?php echo (string) ($form['pipeline_stage_id'] ?? '') === (string) $st['id'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars((string) $st['title']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Deal-Wert (€)</label>
                            <input type="number" step="0.01" name="deal_value" value="<?php echo htmlspecialchars((string) ($form['deal_value'] ?? '')); ?>">
                        </div>
                        <div class="form-group">
                            <label>Score (0–100)</label>
                            <input type="number" min="0" max="100" name="score" value="<?php echo htmlspecialchars((string) ($form['score'] ?? '')); ?>">
                        </div>
                    </div>
                    <?php endif; ?>
                    <?php if (!$isNew): ?>
                        <p class="hint">Quelle: <?php
                            $src = (string) ($form['source'] ?? '');
                            echo htmlspecialchars($sourceLabels[$src] ?? $src);
                            if (!empty($form['source_ref'])) {
                                echo ' · ' . htmlspecialchars((string) $form['source_ref']);
                            }
                        ?></p>
                    <?php endif; ?>
                    <button type="submit" class="btn btn-primary"><?php echo $isNew ? 'Lead anlegen' : 'Speichern'; ?></button>
                </form>
            </div>

            <?php if (!$isNew): ?>
            <div class="lead-panel">
                <h3>Nächste Schritte</h3>
                <?php foreach ($form['steps'] as $step): ?>
                    <?php $done = ($step['status'] ?? '') === 'done'; ?>
                    <div class="step-row <?php echo $done ? 'done' : ''; ?>">
                        <div style="flex:1;">
                            <strong><?php echo htmlspecialchars((string) ($step['title'] ?? '')); ?></strong>
                            <?php if ($done): ?><span class="badge-done">Erledigt</span><?php else: ?><span class="badge-open">Offen</span><?php endif; ?>
                            <div class="hint">
                                <?php if (!empty($step['due_at'])): ?>Fällig: <?php echo date('d.m.Y H:i', strtotime((string) $step['due_at'])); ?> · <?php endif; ?>
                                <?php
                                $stepAssign = Auth::userDisplayName(
                                    !empty($step['assigned_to']) ? (int) $step['assigned_to'] : null,
                                    $step['assign_first'] ?? null,
                                    $step['assign_last'] ?? null
                                );
                                if ($stepAssign !== ''): ?>
                                    Zuständig: <?php echo htmlspecialchars($stepAssign); ?>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php if (!$done): ?>
                        <form method="post">
                            <input type="hidden" name="action" value="complete_step">
                            <input type="hidden" name="task_id" value="<?php echo (int) $taskId; ?>">
                            <input type="hidden" name="step_id" value="<?php echo (int) $step['id']; ?>">
                            <button type="submit" class="btn btn-sm btn-secondary">Erledigt</button>
                        </form>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
                <?php if (empty($form['steps'])): ?><p class="text-muted">Noch keine Schritte geplant.</p><?php endif; ?>

                <form method="post" style="margin-top:1rem;padding-top:1rem;border-top:1px solid #eee;">
                    <input type="hidden" name="action" value="add_step">
                    <input type="hidden" name="task_id" value="<?php echo (int) $taskId; ?>">
                    <div class="form-group">
                        <label>Neuer Schritt</label>
                        <input type="text" name="step_title" placeholder="z. B. Rückruf, Angebot nachfassen, Vor-Ort-Termin" required>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label>Fällig am</label>
                            <input type="datetime-local" name="step_due_at">
                        </div>
                        <div class="form-group">
                            <label>Zuständig</label>
                            <select name="step_assigned_to">
                                <option value="">— wie Lead —</option>
                                <?php foreach ($users as $u): ?>
                                    <option value="<?php echo (int) $u['id']; ?>"><?php echo htmlspecialchars($u['last_name'] . ', ' . $u['first_name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-secondary">Schritt planen</button>
                </form>
            </div>
            <?php endif; ?>
        </div>

        <div>
            <?php if (!$isNew): ?>
            <div class="lead-panel">
                <h3>Notizen</h3>
                <?php foreach ($form['notes'] as $note): ?>
                    <div class="note-item">
                        <div class="activity-meta">
                            <?php echo htmlspecialchars(trim(($note['first_name'] ?? '') . ' ' . ($note['last_name'] ?? '')) ?: 'System'); ?>
                            · <?php echo date('d.m.Y H:i', strtotime((string) $note['created_at'])); ?>
                        </div>
                        <div><?php echo nl2br(htmlspecialchars((string) ($note['note'] ?? ''))); ?></div>
                    </div>
                <?php endforeach; ?>
                <?php if (empty($form['notes'])): ?><p class="text-muted">Noch keine Notizen.</p><?php endif; ?>
                <form method="post" style="margin-top:1rem;">
                    <input type="hidden" name="action" value="add_note">
                    <input type="hidden" name="task_id" value="<?php echo (int) $taskId; ?>">
                    <div class="form-group">
                        <textarea name="note" rows="3" placeholder="Neue Notiz…" required></textarea>
                    </div>
                    <button type="submit" class="btn btn-secondary">Notiz speichern</button>
                </form>
            </div>

            <div class="lead-panel">
                <h3>Aktivitätenlog</h3>
                <?php foreach ($form['activities'] as $act): ?>
                    <?php
                    $type = (string) ($act['activity_type'] ?? '');
                    $typeLabel = $activityLabels[$type] ?? $type;
                    ?>
                    <div class="activity-item">
                        <div class="activity-meta">
                            <strong><?php echo htmlspecialchars($typeLabel); ?></strong>
                            · <?php echo htmlspecialchars(trim(($act['first_name'] ?? '') . ' ' . ($act['last_name'] ?? '')) ?: 'System'); ?>
                            · <?php echo date('d.m.Y H:i', strtotime((string) $act['created_at'])); ?>
                        </div>
                        <div><?php echo nl2br(htmlspecialchars((string) ($act['message'] ?? ''))); ?></div>
                    </div>
                <?php endforeach; ?>
                <?php if (empty($form['activities'])): ?><p class="text-muted">Noch keine Aktivitäten.</p><?php endif; ?>
            </div>
            <?php else: ?>
            <div class="lead-panel">
                <p class="hint">Nach dem Anlegen können Sie Notizen, nächste Schritte und das Aktivitätenlog nutzen.</p>
            </div>
            <?php endif; ?>
        </div>
    </div>
</main>
<?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
