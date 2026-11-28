<?php
/**
 * Mobile Zeiterfassung (Field App) – ein Formular, Projekt optional
 */
ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../projects/project.class.php';

try {
    initDatabase();
} catch (Exception $e) {
    die('<h2>Datenbank-Fehler</h2><p>' . htmlspecialchars($e->getMessage()) . '</p>');
}

Auth::requireLogin();

$userId = (int)($_SESSION['user_id'] ?? 0);
$projects = Project::getProjectsForTimeEntry();
$recentEntries = Project::getUserRecentTimeEntries($userId, 12);

$prefillProjectId = (int)($_GET['project_id'] ?? ($_POST['project_id'] ?? 0));
$prefillDescription = trim((string)($_GET['description'] ?? ($_POST['description'] ?? '')));

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $projectIdRaw = $_POST['project_id'] ?? '';
    $projectId = ($projectIdRaw === '' || $projectIdRaw === '0') ? null : (int)$projectIdRaw;

    $result = Project::addTimeEntry($userId, $_POST, $projectId);
    if ($result['success']) {
        $success = 'Zeiteintrag gespeichert.';
        $recentEntries = Project::getUserRecentTimeEntries($userId, 12);
        $prefillProjectId = $projectId ?? 0;
        $prefillDescription = '';
    } else {
        $error = $result['message'] ?? 'Fehler';
    }
}

$dtLocal = date('Y-m-d\TH:i');
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no">
    <title>Zeiterfassung – Field App</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <style>
        body { padding-bottom: 2rem; }
        .mobile-time-wrap { max-width: 520px; margin: 0 auto; padding: 12px; }
        .mobile-time-wrap h1 { font-size: 1.25rem; }
        .mobile-time-wrap .form-group { margin-bottom: 14px; }
        .mobile-time-wrap input, .mobile-time-wrap select, .mobile-time-wrap textarea {
            font-size: 16px !important;
            width: 100%;
            padding: 12px;
            box-sizing: border-box;
        }
        .mobile-time-wrap button { width: 100%; padding: 14px; font-size: 1rem; }
        .recent-list { margin-top: 1.5rem; background: #fff; border: 1px solid #e2e8f0; border-radius: 8px; padding: 1rem; }
        .recent-list li { margin-bottom: .65rem; font-size: .92rem; }
        .recent-list .meta { color: #64748b; font-size: .85rem; }
    </style>
</head>
<body>
    <div class="mobile-time-wrap">
        <h1>⏱ Zeiterfassung</h1>
        <p class="hint">Projekt wählen oder „Allgemein“ für Zeit ohne Projektbezug.</p>

        <?php if ($success): ?><div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div><?php endif; ?>
        <?php if ($error): ?><div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>

        <form method="post" action="">
            <div class="form-group">
                <label for="project_id">Projekt</label>
                <select name="project_id" id="project_id">
                    <option value="" <?php echo $prefillProjectId <= 0 ? 'selected' : ''; ?>>— Allgemein / ohne Projekt —</option>
                    <?php foreach ($projects as $pr): ?>
                        <option value="<?php echo (int)$pr['id']; ?>"
                                data-hourly="<?php echo htmlspecialchars((string)($pr['hourly_rate'] ?? '0')); ?>"
                                <?php echo (int)$pr['id'] === $prefillProjectId ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($pr['project_number'] . ' ' . $pr['name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label for="start_time">Start *</label>
                <input type="datetime-local" name="start_time" id="start_time" required value="<?php echo htmlspecialchars($_POST['start_time'] ?? $dtLocal); ?>">
            </div>
            <div class="form-group">
                <label for="end_time">Ende</label>
                <input type="datetime-local" name="end_time" id="end_time" value="<?php echo htmlspecialchars($_POST['end_time'] ?? ''); ?>">
            </div>
            <div class="form-group">
                <label for="duration_minutes">Dauer (Min.)</label>
                <input type="number" name="duration_minutes" id="duration_minutes" min="1" step="1" placeholder="falls kein Ende" value="<?php echo htmlspecialchars($_POST['duration_minutes'] ?? ''); ?>">
            </div>
            <div class="form-group">
                <label for="hourly_rate">Stundensatz (€)</label>
                <input type="number" name="hourly_rate" id="hourly_rate" step="0.01" min="0" value="<?php echo htmlspecialchars($_POST['hourly_rate'] ?? ''); ?>">
            </div>
            <div class="form-group">
                <label for="description">Tätigkeit</label>
                <textarea name="description" id="description" rows="2"><?php echo htmlspecialchars($prefillDescription !== '' ? $prefillDescription : ($_POST['description'] ?? '')); ?></textarea>
            </div>
            <div class="form-group">
                <label><input type="checkbox" name="billable" id="billable" value="1" <?php echo $prefillProjectId > 0 ? 'checked' : ''; ?>> Abrechenbar</label>
            </div>
            <button type="submit" class="btn btn-primary">Speichern</button>
        </form>

        <?php if ($recentEntries): ?>
        <div class="recent-list">
            <h3 style="margin-top:0;font-size:1rem;">Letzte Einträge</h3>
            <ul style="margin:0;padding-left:1.2rem;">
                <?php foreach ($recentEntries as $entry): ?>
                    <li>
                        <strong><?php echo date('d.m.Y H:i', strtotime((string)$entry['start_time'])); ?></strong>
                        – <?php echo (int)($entry['duration_minutes'] ?? 0); ?> Min.
                        <?php if (!empty($entry['project_id'])): ?>
                            <br><?php echo htmlspecialchars(trim((string)($entry['project_number'] ?? '') . ' ' . (string)($entry['project_name'] ?? ''))); ?>
                        <?php else: ?>
                            <br><em>Allgemein</em>
                        <?php endif; ?>
                        <?php if (!empty($entry['description'])): ?>
                            <br><span class="meta"><?php echo htmlspecialchars((string)$entry['description']); ?></span>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
        <?php endif; ?>

        <p style="margin-top:20px;"><a href="../field_app/index.php">← Field App</a></p>
    </div>
    <script>
    (function () {
        var projectSelect = document.getElementById('project_id');
        var hourlyInput = document.getElementById('hourly_rate');
        var billable = document.getElementById('billable');
        if (!projectSelect) return;

        function syncFromProject() {
            var opt = projectSelect.options[projectSelect.selectedIndex];
            var hasProject = projectSelect.value !== '';
            if (hasProject && opt) {
                var rate = opt.getAttribute('data-hourly') || '';
                if (rate !== '' && hourlyInput && hourlyInput.value === '') {
                    hourlyInput.value = rate;
                }
                if (billable) billable.checked = true;
            } else if (billable) {
                billable.checked = false;
            }
        }

        projectSelect.addEventListener('change', syncFromProject);
        syncFromProject();
    })();
    </script>
</body>
</html>
