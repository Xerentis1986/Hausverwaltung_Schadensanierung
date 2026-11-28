<?php
declare(strict_types=1);

require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../settings/settings.class.php';
require_once __DIR__ . '/field_app.class.php';

initDatabase();
Auth::requireLogin();

$user = Auth::getCurrentUser();
$userId = (int) ($user['id'] ?? 0);
$role = (string) ($user['role'] ?? 'user');

if (!Settings::isModuleEnabledForRole('field_app', $role)
    && !Settings::isModuleEnabledForRole('projects', $role)) {
    header('Location: index.php?error=' . urlencode('Kein Zugriff'));
    exit;
}

$entries = FieldApp::getUserRecentTimeEntries($userId, $role, 20);
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Zeiterfassung – Field App</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <link rel="stylesheet" href="field_app.css">
</head>
<body>
<?php include __DIR__ . '/../../templates/header.php'; ?>
<main class="main-content field-app">
    <div class="page-header">
        <h1>Zeiterfassung</h1>
        <p class="hint"><?php echo htmlspecialchars(FieldApp::scopeHint($role)); ?></p>
    </div>

    <button type="button" class="btn btn-primary" style="width:100%;margin-bottom:1rem;" id="btn-open-time-modal">+ Zeit erfassen</button>

    <div class="field-list" id="field-time-list">
        <h3>Letzte Einträge</h3>
        <?php if (!$entries): ?>
            <p class="hint">Noch keine Zeiteinträge.</p>
        <?php else: ?>
            <ul style="margin:0;padding-left:1.2rem;">
                <?php foreach ($entries as $entry): ?>
                    <li style="margin-bottom:.65rem;">
                        <strong><?php echo date('d.m.Y H:i', strtotime((string) $entry['start_time'])); ?></strong>
                        – <?php echo (int) ($entry['duration_minutes'] ?? 0); ?> Min.
                        <?php if (!empty($entry['project_id'])): ?>
                            <br><?php echo htmlspecialchars(trim((string) ($entry['project_number'] ?? '') . ' ' . (string) ($entry['project_name'] ?? ''))); ?>
                        <?php else: ?>
                            <br><em>Allgemein</em>
                        <?php endif; ?>
                        <?php if (!empty($entry['description'])): ?>
                            <br><small class="hint"><?php echo htmlspecialchars((string) $entry['description']); ?></small>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>

    <p style="margin-top:1rem;"><a href="index.php">← Field App</a></p>
</main>

<?php
$fieldScriptFeatures = ['project', 'time'];
include __DIR__ . '/field_scripts.inc.php';
?>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const btn = document.getElementById('btn-open-time-modal');
    if (btn) {
        btn.addEventListener('click', function() {
            if (window.FieldTimeModal) FieldTimeModal.open();
        });
    }
    document.addEventListener('field-time-saved', function() {
        window.location.reload();
    });
});
</script>
</body>
</html>
