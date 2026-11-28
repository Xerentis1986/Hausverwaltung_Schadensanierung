<?php
declare(strict_types=1);

require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../projects/project.class.php';
require_once __DIR__ . '/../settings/settings.class.php';
require_once __DIR__ . '/field_app.class.php';
require_once __DIR__ . '/../../includes/ui_icons.php';

initDatabase();
Auth::requireLogin();

$user = Auth::getCurrentUser();
$userId = (int) ($user['id'] ?? 0);
$role = (string) ($user['role'] ?? 'user');

require_once __DIR__ . '/../../includes/ModuleRollout.php';
$canFieldApp = ModuleRollout::canAccess('field_app', is_array($user) ? $user : null)
    && (Auth::isMasterUser($user) || Settings::isModuleEnabledForRole('field_app', $role));

if (!$canFieldApp) {
    header('Location: ../../index.php?error=' . urlencode('Kein Zugriff auf Field App'));
    exit;
}

$today = date('Y-m-d');
$todayDeployments = Project::getDeploymentsForUser($userId, $today, $today);
$fieldTiles = FieldApp::getTilesForRole($role);
$fieldAppOnlyUser = Auth::isFieldAppOnlyUser($user);
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title><?php
        require_once __DIR__ . '/../../includes/upgrade_module_hooks.php';
        echo upgrade_module_is_pro('aussendienst_pro') ? 'Außendienst Pro' : 'Field App';
    ?></title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <link rel="stylesheet" href="field_app.css">
    <style>
        .field-tiles { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin: 1rem 0; }
        .field-tile {
            display: block; background: #fff; border: 1px solid #e2e8f0; border-radius: 10px;
            padding: 1.25rem; text-align: center; text-decoration: none; color: inherit; min-height: 90px;
        }
        .field-tile:hover, .field-tile:focus { border-color: #3b82f6; background: #f8fbff; outline: none; }
        .field-tile-icon { font-size: 1.8rem; display: block; margin-bottom: .35rem; }
        .field-list { background: #fff; border: 1px solid #e2e8f0; border-radius: 8px; padding: 1rem; margin-top: 1rem; }
        .field-list-link { font-size: .85rem; }
    </style>
</head>
<body>
<?php include __DIR__ . '/../../templates/header.php'; ?>
<main class="main-content field-app">
    <div class="page-header">
        <h1><?php echo upgrade_module_is_pro('aussendienst_pro') ? 'Außendienst Pro' : 'Field App'; ?></h1>
        <p class="hint">Mobile Hub für Monteure vor Ort – <?php echo htmlspecialchars(FieldApp::scopeHint($role)); ?></p>
    </div>

    <?php include __DIR__ . '/field_tiles.inc.php'; ?>

    <?php include __DIR__ . '/includes/aussendienst_pro_panel.php'; ?>

    <div class="field-list">
        <h3>Heute (<?php echo count($todayDeployments); ?> Projekteinsätze)</h3>
        <?php if ($todayDeployments): ?>
            <ul style="margin:0;padding-left:1.2rem;">
            <?php foreach ($todayDeployments as $d): ?>
                <?php
                $title = !empty($d['project_name'])
                    ? trim((string)($d['project_number'] ?? '') . ' ' . (string)$d['project_name'])
                    : (!empty($d['company_name']) ? (string)$d['company_name'] : 'Einsatz');
                $projectId = (int)($d['project_id'] ?? 0);
                $timeDesc = '';
                if ($projectId > 0) {
                    $timeDesc = 'Einsatz ' . date('d.m.Y', strtotime((string)$d['deployment_date'])) . ': ' . $title;
                }
                ?>
                <li style="margin-bottom:.5rem;">
                    <?php if ($projectId > 0): ?>
                        <button type="button" class="deployment-project-link js-field-open-project"
                                data-deployment="<?php echo fieldDeploymentModalPayload($d); ?>">
                            <strong><?php echo htmlspecialchars($title); ?></strong>
                        </button>
                    <?php else: ?>
                        <strong><?php echo htmlspecialchars($title); ?></strong>
                    <?php endif; ?>
                    <?php if (!empty($d['general_notes'])): ?>
                        <br><small><?php echo htmlspecialchars((string)$d['general_notes']); ?></small>
                    <?php endif; ?>
                    <br>
                    <button type="button" class="field-list-link js-field-open-time"
                            data-project-id="<?php echo $projectId; ?>"
                            data-description="<?php echo htmlspecialchars($timeDesc, ENT_QUOTES, 'UTF-8'); ?>">
                        Zeit erfassen →
                    </button>
                </li>
            <?php endforeach; ?>
            </ul>
        <?php else: ?>
            <p class="hint">Keine Einsätze für heute.</p>
        <?php endif; ?>
        <a href="deployments.php" class="btn btn-secondary" style="margin-top:.75rem;">Alle Einsätze</a>
    </div>

    <?php if (!$fieldAppOnlyUser): ?>
    <p style="margin-top:1rem;"><a href="../../index.php">← Dashboard</a></p>
    <?php endif; ?>
</main>

<?php
$fieldScriptFeatures = ['project', 'time', 'montage'];
include __DIR__ . '/field_scripts.inc.php';
?>
</body>
</html>
