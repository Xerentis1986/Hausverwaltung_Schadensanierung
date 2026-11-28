<?php
/**
 * Zeiteintrag für ein Projekt erfassen
 */

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/project.class.php';

try {
    initDatabase();
} catch (Exception $e) {
    die('<h2>Datenbank-Fehler</h2><p>' . htmlspecialchars($e->getMessage()) . '</p>');
}

Auth::requireLogin();

$projectId = (int)($_GET['project_id'] ?? 0);
if ($projectId <= 0) {
    header('Location: index.php?error=Kein Projekt');
    exit;
}

$project = Project::getById($projectId);
if (!$project) {
    header('Location: index.php?error=Projekt nicht gefunden');
    exit;
}

$error = '';
$defaultRate = floatval($project['hourly_rate'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = $_POST;
    $result = Project::addTimeEntry((int)$_SESSION['user_id'], $data, $projectId);
    if ($result['success']) {
        header('Location: view.php?id=' . $projectId . '&tab=time&success=' . urlencode('Zeiteintrag gespeichert.'));
        exit;
    }
    $error = $result['message'] ?? 'Speichern fehlgeschlagen.';
}

$success = $_GET['success'] ?? '';
$dtLocal = date('Y-m-d\TH:i');
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Zeit erfassen – <?php echo htmlspecialchars($project['name']); ?></title>
    <link rel="stylesheet" href="../../assets/css/style.css">
</head>
<body>
    <?php include __DIR__ . '/../../templates/header.php'; ?>
    <?php include __DIR__ . '/../../templates/navigation.php'; ?>

    <main class="main-content">
        <div class="page-header">
            <h1>Zeiterfassung</h1>
            <a href="view.php?id=<?php echo $projectId; ?>&tab=time" class="btn btn-secondary">← Zurück zum Projekt</a>
        </div>

        <?php if ($success): ?>
            <div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>

        <div class="form-section" style="max-width: 520px;">
            <p class="hint">Projekt <strong><?php echo htmlspecialchars($project['project_number'] . ' ' . $project['name']); ?></strong></p>
            <form method="post" action="">
                <div class="form-group">
                    <label for="start_time">Start *</label>
                    <input type="datetime-local" id="start_time" name="start_time" required value="<?php echo htmlspecialchars($_POST['start_time'] ?? $dtLocal); ?>">
                </div>
                <div class="form-group">
                    <label for="end_time">Ende</label>
                    <input type="datetime-local" id="end_time" name="end_time" value="<?php echo htmlspecialchars($_POST['end_time'] ?? ''); ?>">
                    <small class="hint">Oder Dauer unten angeben, wenn kein Ende bekannt.</small>
                </div>
                <div class="form-group">
                    <label for="duration_minutes">Dauer (Minuten)</label>
                    <input type="number" id="duration_minutes" name="duration_minutes" min="1" step="1" placeholder="z. B. 90" value="<?php echo htmlspecialchars($_POST['duration_minutes'] ?? ''); ?>">
                </div>
                <div class="form-group">
                    <label for="hourly_rate">Stundensatz (€)</label>
                    <input type="number" id="hourly_rate" name="hourly_rate" step="0.01" min="0" value="<?php echo htmlspecialchars($_POST['hourly_rate'] ?? (string)$defaultRate); ?>">
                </div>
                <div class="form-group">
                    <label for="description">Tätigkeit</label>
                    <textarea id="description" name="description" rows="3" placeholder="Kurzbeschreibung"><?php echo htmlspecialchars($_POST['description'] ?? ''); ?></textarea>
                </div>
                <div class="form-group">
                    <label><input type="checkbox" name="billable" value="1" <?php echo !isset($_POST['billable']) || !empty($_POST['billable']) ? 'checked' : ''; ?>> Abrechenbar</label>
                </div>
                <button type="submit" class="btn btn-primary">Speichern</button>
            </form>
        </div>
    </main>

    <?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
