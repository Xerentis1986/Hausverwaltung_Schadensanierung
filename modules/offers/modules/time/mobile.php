<?php
/**
 * Mobile Zeiterfassung (Projekt wählen, Zeiten erfassen)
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

$projects = db()->fetchAll(
    "SELECT id, project_number, name, hourly_rate FROM projects WHERE status IN ('planning','active','on_hold') ORDER BY name"
);

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $projectId = (int)($_POST['project_id'] ?? 0);
    if ($projectId <= 0) {
        $error = 'Bitte Projekt wählen.';
    } else {
        $result = Project::addTimeEntry($projectId, (int)$_SESSION['user_id'], $_POST);
        if ($result['success']) {
            $success = 'Zeiteintrag gespeichert.';
        } else {
            $error = $result['message'] ?? 'Fehler';
        }
    }
}

$dtLocal = date('Y-m-d\TH:i');
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no">
    <title>Mobile Zeiterfassung</title>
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
        }
        .mobile-time-wrap button { width: 100%; padding: 14px; font-size: 1rem; }
    </style>
</head>
<body>
    <div class="mobile-time-wrap">
        <h1>⏱ Zeiterfassung</h1>
        <p class="hint">Projekt wählen und Start/Ende oder Dauer angeben.</p>

        <?php if ($success): ?><div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div><?php endif; ?>
        <?php if ($error): ?><div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>

        <form method="post" action="">
            <div class="form-group">
                <label for="project_id">Projekt *</label>
                <select name="project_id" id="project_id" required>
                    <option value="">— bitte wählen —</option>
                    <?php foreach ($projects as $pr): ?>
                        <option value="<?php echo (int)$pr['id']; ?>"><?php echo htmlspecialchars($pr['project_number'] . ' ' . $pr['name']); ?></option>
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
                <textarea name="description" id="description" rows="2"><?php echo htmlspecialchars($_POST['description'] ?? ''); ?></textarea>
            </div>
            <div class="form-group">
                <label><input type="checkbox" name="billable" value="1" checked> Abrechenbar</label>
            </div>
            <button type="submit" class="btn btn-primary">Speichern</button>
        </form>
        <p style="margin-top:20px;"><a href="../../index.php">← Dashboard</a></p>
    </div>
</body>
</html>
