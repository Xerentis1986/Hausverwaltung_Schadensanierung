<?php
declare(strict_types=1);

require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/crm_suite.class.php';
require_once __DIR__ . '/../customers/customer.class.php';

initDatabase();
Auth::requireLogin();

$user = Auth::getCurrentUser();
$userId = (int) ($user['id'] ?? 0);
$error = '';
$success = $_GET['success'] ?? '';
$editId = isset($_GET['edit']) ? (int) $_GET['edit'] : 0;
$mineOnly = !empty($_GET['mine']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');
    try {
        if ($action === 'save') {
            $starts = str_replace('T', ' ', (string) ($_POST['starts_at'] ?? ''));
            if (strlen($starts) === 16) {
                $starts .= ':00';
            }
            $ends = trim(str_replace('T', ' ', (string) ($_POST['ends_at'] ?? '')));
            if ($ends !== '' && strlen($ends) === 16) {
                $ends .= ':00';
            }
            $id = CrmSuite::saveAppointment([
                'customer_id' => $_POST['customer_id'] ?? '',
                'task_id' => $_POST['task_id'] ?? '',
                'project_id' => $_POST['project_id'] ?? '',
                'title' => $_POST['title'] ?? '',
                'starts_at' => $starts,
                'ends_at' => $ends,
                'assigned_to' => $_POST['assigned_to'] ?? '',
                'location' => $_POST['location'] ?? '',
                'status' => $_POST['status'] ?? 'planned',
                'notes' => $_POST['notes'] ?? '',
            ], !empty($_POST['id']) ? (int) $_POST['id'] : null);
            header('Location: appointments.php?success=' . urlencode('Termin gespeichert.') . '&edit=' . $id);
            exit;
        }
        if ($action === 'delete' && !empty($_POST['id'])) {
            db()->delete('crm_appointments', 'id = ?', [(int) $_POST['id']]);
            header('Location: appointments.php?success=' . urlencode('Termin gelöscht.'));
            exit;
        }
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

$from = $_GET['from'] ?? date('Y-m-d 00:00:00', strtotime('-7 days'));
$to = $_GET['to'] ?? date('Y-m-d 23:59:59', strtotime('+30 days'));
$assignedFilter = $mineOnly ? $userId : (isset($_GET['assigned_to']) ? (int) $_GET['assigned_to'] : 0);
$filters = ['from' => $from, 'to' => $to];
if ($assignedFilter > 0) {
    $filters['assigned_to'] = $assignedFilter;
}
$appointments = CrmSuite::getAppointments($filters);
$customers = Customer::getAll([], 500, 0);
$users = Auth::getFilterUsers();
$form = [
    'id' => '',
    'title' => '',
    'customer_id' => $_GET['customer_id'] ?? '',
    'task_id' => $_GET['task_id'] ?? '',
    'project_id' => $_GET['project_id'] ?? '',
    'starts_at' => date('Y-m-d\TH:i'),
    'ends_at' => '',
    'assigned_to' => $userId ?: '',
    'location' => '',
    'status' => 'planned',
    'notes' => '',
];
if ($editId > 0) {
    $row = db()->fetchOne('SELECT * FROM crm_appointments WHERE id = ?', [$editId]);
    if ($row) {
        $form = array_merge($form, $row);
        $form['starts_at'] = date('Y-m-d\TH:i', strtotime((string) $row['starts_at']));
        if (!empty($row['ends_at'])) {
            $form['ends_at'] = date('Y-m-d\TH:i', strtotime((string) $row['ends_at']));
        }
    }
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <title>Terminplanung</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
</head>
<body>
<?php include __DIR__ . '/../../templates/header.php'; ?>
<?php include __DIR__ . '/../../templates/navigation.php'; ?>
<main class="main-content">
    <div class="page-header">
        <h1>Termin- &amp; Monteurplanung</h1>
        <div class="page-actions">
            <a href="index.php" class="btn btn-secondary">← CRM Suite</a>
            <a href="../field_app/index.php" class="btn btn-secondary">Field App</a>
        </div>
    </div>

    <?php if ($success): ?><div class="alert alert-success"><?php echo htmlspecialchars((string) $success); ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>

    <div class="detail-grid">
        <div class="detail-card">
            <h3><?php echo $editId ? 'Termin bearbeiten' : 'Neuer Termin'; ?></h3>
            <form method="post">
                <input type="hidden" name="action" value="save">
                <?php if ($editId): ?><input type="hidden" name="id" value="<?php echo $editId; ?>"><?php endif; ?>
                <div class="form-group">
                    <label>Titel *</label>
                    <input type="text" name="title" required value="<?php echo htmlspecialchars((string) $form['title']); ?>">
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>Start *</label>
                        <input type="datetime-local" name="starts_at" required value="<?php echo htmlspecialchars((string) $form['starts_at']); ?>">
                    </div>
                    <div class="form-group">
                        <label>Ende</label>
                        <input type="datetime-local" name="ends_at" value="<?php echo htmlspecialchars((string) ($form['ends_at'] ?? '')); ?>">
                    </div>
                </div>
                <div class="form-group">
                    <label>Kunde</label>
                    <select name="customer_id">
                        <option value="">—</option>
                        <?php foreach ($customers as $c): ?>
                            <?php $lab = trim(($c['company_name'] ?? '') !== '' ? $c['company_name'] : ($c['last_name'] . ', ' . $c['first_name'])); ?>
                            <option value="<?php echo (int) $c['id']; ?>" <?php echo (string) ($form['customer_id'] ?? '') === (string) $c['id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($lab); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Monteur / Zuständig</label>
                    <select name="assigned_to">
                        <option value="">—</option>
                        <?php foreach ($users as $u): ?>
                            <option value="<?php echo (int) $u['id']; ?>" <?php echo (string) ($form['assigned_to'] ?? '') === (string) $u['id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($u['last_name'] . ', ' . $u['first_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Ort</label>
                    <input type="text" name="location" value="<?php echo htmlspecialchars((string) ($form['location'] ?? '')); ?>">
                </div>
                <div class="form-group">
                    <label>Status</label>
                    <select name="status">
                        <?php foreach (['planned' => 'Geplant', 'confirmed' => 'Bestätigt', 'done' => 'Erledigt', 'cancelled' => 'Abgesagt'] as $k => $lab): ?>
                            <option value="<?php echo $k; ?>" <?php echo ($form['status'] ?? '') === $k ? 'selected' : ''; ?>><?php echo $lab; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Notizen</label>
                    <textarea name="notes" rows="3"><?php echo htmlspecialchars((string) ($form['notes'] ?? '')); ?></textarea>
                </div>
                <button type="submit" class="btn btn-primary">Speichern</button>
                <?php if ($editId): ?>
                    <a href="appointments.php" class="btn btn-secondary">Neu</a>
                <?php endif; ?>
            </form>
            <?php if ($editId): ?>
            <form method="post" style="margin-top:1rem;" onsubmit="return confirm('Termin wirklich löschen?');">
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" value="<?php echo $editId; ?>">
                <button type="submit" class="btn btn-danger">Löschen</button>
            </form>
            <?php endif; ?>
        </div>

        <div class="detail-card">
            <h3>Terminliste</h3>
            <table class="data-table">
                <thead><tr><th>Datum</th><th>Titel</th><th>Kunde</th><th>Monteur</th><th>Status</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($appointments as $a): ?>
                    <?php
                    $cust = trim(($a['company_name'] ?? '') !== '' ? $a['company_name'] : ($a['last_name'] . ', ' . $a['first_name']));
                    $tech = Auth::userDisplayName(
                        !empty($a['assigned_to']) ? (int) $a['assigned_to'] : null,
                        $a['assign_first'] ?? null,
                        $a['assign_last'] ?? null
                    );
                    ?>
                    <tr>
                        <td><?php echo date('d.m.Y H:i', strtotime((string) $a['starts_at'])); ?></td>
                        <td><?php echo htmlspecialchars((string) $a['title']); ?></td>
                        <td><?php echo htmlspecialchars($cust); ?></td>
                        <td><?php echo htmlspecialchars(trim($tech, ', ')); ?></td>
                        <td><?php echo htmlspecialchars((string) $a['status']); ?></td>
                        <td><a href="?edit=<?php echo (int) $a['id']; ?>" class="btn btn-sm btn-secondary">Bearbeiten</a></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$appointments): ?><tr><td colspan="6">Keine Termine im Zeitraum.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</main>
<?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
