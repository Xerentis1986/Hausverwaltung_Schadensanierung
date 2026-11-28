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

if (!Settings::isModuleEnabledForRole('maintenance', $role)) {
    header('Location: index.php?error=' . urlencode('Kein Zugriff'));
    exit;
}

$search = trim((string) ($_GET['q'] ?? ''));
$equipment = FieldApp::getEquipmentForUser($userId, $role, $search !== '' ? $search : null);
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Wartung – Field App</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <link rel="stylesheet" href="field_app.css">
    <style>
        .deployment-card { background:#fff;border:1px solid #e2e8f0;border-radius:8px;padding:1rem;margin-bottom:.75rem; }
        .deployment-card h4 { margin:0 0 .35rem;font-size:1rem; }
        .deployment-card .date { color:#64748b;font-size:.88rem; }
    </style>
</head>
<body>
<?php include __DIR__ . '/../../templates/header.php'; ?>
<main class="main-content field-app">
    <div class="page-header">
        <h1>Wartung</h1>
        <p class="hint"><?php echo htmlspecialchars(FieldApp::scopeHint($role)); ?> – Anlagen zu Ihren Projekten</p>
    </div>

    <form method="get" action="maintenance.php">
        <input type="search" class="field-search" name="q" value="<?php echo htmlspecialchars($search); ?>" placeholder="Anlage oder Projekt suchen …" autocomplete="off">
    </form>

    <?php if (!$equipment): ?>
        <p class="hint">Keine Anlagen zu Ihren Projekten gefunden.</p>
    <?php else: ?>
        <?php foreach ($equipment as $eq): ?>
            <?php
            $label = trim((string) ($eq['name'] ?? 'Anlage'));
            $subtitle = trim((string) ($eq['project_label'] ?? ''));
            ?>
            <button type="button" class="field-entity-card js-field-open-maintenance"
                    data-equipment-id="<?php echo (int) ($eq['id'] ?? 0); ?>"
                    data-label="<?php echo htmlspecialchars($label, ENT_QUOTES, 'UTF-8'); ?>"
                    data-subtitle="<?php echo htmlspecialchars($subtitle, ENT_QUOTES, 'UTF-8'); ?>">
                <h4><?php echo htmlspecialchars($label); ?></h4>
                <?php if ($subtitle !== ''): ?>
                    <div class="meta"><?php echo htmlspecialchars($subtitle); ?></div>
                <?php endif; ?>
                <?php if (!empty($eq['device_type'])): ?>
                    <span class="badge"><?php echo htmlspecialchars((string) $eq['device_type']); ?></span>
                <?php endif; ?>
            </button>
        <?php endforeach; ?>
    <?php endif; ?>

    <p style="margin-top:1rem;"><a href="index.php">← Field App</a></p>
</main>

<?php
$fieldScriptFeatures = ['maintenance'];
include __DIR__ . '/field_scripts.inc.php';
?>
<script>
document.addEventListener('DOMContentLoaded', function() {
    document.querySelectorAll('.js-field-open-maintenance').forEach(function(btn) {
        btn.addEventListener('click', function() {
            if (!window.FieldMaintenanceModal) return;
            FieldMaintenanceModal.open({
                equipment_id: parseInt(btn.getAttribute('data-equipment-id') || '0', 10),
                label: btn.getAttribute('data-label') || 'Wartung',
                subtitle: btn.getAttribute('data-subtitle') || ''
            });
        });
    });
    document.addEventListener('field-maintenance-saved', function() {
        window.location.reload();
    });
});
</script>
</body>
</html>
