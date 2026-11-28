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

if (!Settings::isModuleEnabledForRole('expenses', $role)) {
    header('Location: index.php?error=' . urlencode('Kein Zugriff'));
    exit;
}

$entries = FieldApp::getExpensesForUser($userId, $role, 30);
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Ausgaben – Field App</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <link rel="stylesheet" href="field_app.css">
</head>
<body>
<?php include __DIR__ . '/../../templates/header.php'; ?>
<main class="main-content field-app">
    <div class="page-header">
        <h1>Ausgaben</h1>
        <p class="hint"><?php echo htmlspecialchars(FieldApp::scopeHint($role)); ?></p>
    </div>

    <button type="button" class="btn btn-primary" style="width:100%;margin-bottom:1rem;" id="btn-open-expense-modal">+ Ausgabe erfassen</button>

    <div class="field-list">
        <h3>Letzte Ausgaben</h3>
        <?php if (!$entries): ?>
            <p class="hint">Noch keine Ausgaben zu Ihren Projekten.</p>
        <?php else: ?>
            <?php foreach ($entries as $entry): ?>
                <div class="deployment-card">
                    <div class="date"><?php echo !empty($entry['expense_date']) ? date('d.m.Y', strtotime((string) $entry['expense_date'])) : '—'; ?></div>
                    <h4><?php echo htmlspecialchars(number_format((float) ($entry['amount'] ?? 0), 2, ',', '.') . ' €'); ?></h4>
                    <?php if (!empty($entry['project_name']) || !empty($entry['project_number'])): ?>
                        <div class="notes"><?php echo htmlspecialchars(trim((string) ($entry['project_number'] ?? '') . ' ' . (string) ($entry['project_name'] ?? ''))); ?></div>
                    <?php endif; ?>
                    <?php if (!empty($entry['description'])): ?>
                        <div class="notes"><?php echo htmlspecialchars((string) $entry['description']); ?></div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <p style="margin-top:1rem;"><a href="index.php">← Field App</a></p>
</main>

<?php
$fieldScriptFeatures = ['expense'];
include __DIR__ . '/field_scripts.inc.php';
?>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const btn = document.getElementById('btn-open-expense-modal');
    if (btn) {
        btn.addEventListener('click', function() {
            if (window.FieldExpenseModal) FieldExpenseModal.open();
        });
    }
    document.addEventListener('field-expense-saved', function() {
        window.location.reload();
    });
});
</script>
</body>
</html>
