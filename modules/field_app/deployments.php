<?php
declare(strict_types=1);

require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../projects/project.class.php';
require_once __DIR__ . '/../settings/settings.class.php';

initDatabase();
Auth::requireLogin();

$user = Auth::getCurrentUser();
$userId = (int) ($user['id'] ?? 0);
$role = (string) ($user['role'] ?? 'user');

if (!Settings::isModuleEnabledForRole('field_app', $role)) {
    header('Location: ../../index.php?error=' . urlencode('Kein Zugriff auf Field App'));
    exit;
}

$from = date('Y-m-d', strtotime('-7 days'));
$to = date('Y-m-d', strtotime('+21 days'));
$deployments = Project::getDeploymentsForUser($userId, $from, $to);

$today = date('Y-m-d');
$todayDeployments = array_values(array_filter($deployments, static function (array $d) use ($today): bool {
    return (string) ($d['deployment_date'] ?? '') === $today;
}));
$upcomingDeployments = array_values(array_filter($deployments, static function (array $d) use ($today): bool {
    return (string) ($d['deployment_date'] ?? '') > $today;
}));
$pastDeployments = array_values(array_filter($deployments, static function (array $d) use ($today): bool {
    return (string) ($d['deployment_date'] ?? '') < $today;
}));

function fieldDeploymentLabel(array $d): string {
    if (!empty($d['project_name'])) {
        return trim((string) ($d['project_number'] ?? '') . ' ' . (string) $d['project_name']);
    }
    if (!empty($d['company_name'])) {
        return (string) $d['company_name'];
    }
    $fn = trim((string) ($d['first_name'] ?? '') . ' ' . (string) ($d['last_name'] ?? ''));
    return $fn !== '' ? $fn : 'Einsatz ohne Projekt';
}

function fieldDeploymentNotes(array $d): string {
    $parts = array_filter([
        trim((string) ($d['general_notes'] ?? '')),
        trim((string) ($d['tool_notes'] ?? '')),
        trim((string) ($d['material_notes'] ?? '')),
    ]);
    return implode(' · ', $parts);
}

function fieldDeploymentModalPayload(array $d): string {
    $label = fieldDeploymentLabel($d);
    $dateRaw = (string) ($d['deployment_date'] ?? '');
    $montageOrderId = (int) ($d['montage_order_id'] ?? 0);
    $montageStatus = (string) ($d['montage_status'] ?? '');
    $montageVisible = $montageOrderId > 0 && in_array($montageStatus, ['released', 'completed'], true);
    $payload = [
        'deployment_id' => (int) ($d['id'] ?? 0),
        'project_id' => (int) ($d['project_id'] ?? 0),
        'label' => $label,
        'deployment_date' => $dateRaw !== '' ? date('d.m.Y', strtotime($dateRaw)) : '',
        'general_notes' => trim((string) ($d['general_notes'] ?? '')),
        'tool_notes' => trim((string) ($d['tool_notes'] ?? '')),
        'material_notes' => trim((string) ($d['material_notes'] ?? '')),
        'montage_order_id' => $montageVisible ? $montageOrderId : 0,
        'montage_status' => $montageStatus,
    ];
    return htmlspecialchars(json_encode($payload, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Meine Einsätze – Field App</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <link rel="stylesheet" href="field_app.css">
    <style>
        .deployment-card {
            background: #fff; border: 1px solid #e2e8f0; border-radius: 8px;
            padding: 1rem; margin-bottom: .75rem;
        }
        .deployment-card h4 { margin: 0 0 .35rem; font-size: 1rem; }
        .deployment-card .date { color: #3b82f6; font-weight: 600; font-size: .9rem; }
        .deployment-card .notes { color: #64748b; font-size: .88rem; margin-top: .35rem; }
        .deployment-actions { margin-top: .65rem; display: flex; gap: .5rem; flex-wrap: wrap; }
        .deployment-actions .btn { font-size: .85rem; padding: .4rem .75rem; }
        .section-title { margin: 1.25rem 0 .5rem; font-size: 1.05rem; }
        .deployment-project-link {
            background: none; border: none; padding: 0; margin: 0;
            font: inherit; font-weight: 600; color: #0d6efd; cursor: pointer; text-align: left;
        }
        .deployment-project-link:hover { text-decoration: underline; }
    </style>
</head>
<body>
<?php include __DIR__ . '/../../templates/header.php'; ?>
<main class="main-content field-app">
    <div class="page-header">
        <h1>Meine Einsätze</h1>
        <p class="hint">Einsatzplanung – zugewiesene Tageseinsätze</p>
    </div>

    <?php
    $sections = [
        'Heute' => $todayDeployments,
        'Kommend' => $upcomingDeployments,
        'Vergangen (7 Tage)' => array_reverse($pastDeployments),
    ];
    $hasAny = false;
    foreach ($sections as $items) {
        if ($items) { $hasAny = true; break; }
    }
    ?>

    <?php if (!$hasAny): ?>
        <p class="hint">Keine Einsätze im Zeitraum <?php echo htmlspecialchars(date('d.m.Y', strtotime($from))); ?>
            – <?php echo htmlspecialchars(date('d.m.Y', strtotime($to))); ?>.</p>
    <?php else: ?>
        <?php foreach ($sections as $title => $items): ?>
            <?php if (!$items) continue; ?>
            <h2 class="section-title"><?php echo htmlspecialchars($title); ?> (<?php echo count($items); ?>)</h2>
            <?php foreach ($items as $d): ?>
                <?php
                $label = fieldDeploymentLabel($d);
                $notes = fieldDeploymentNotes($d);
                $projectId = (int) ($d['project_id'] ?? 0);
                $montageOrderId = (int) ($d['montage_order_id'] ?? 0);
                $timeDesc = '';
                if ($projectId > 0) {
                    $timeDesc = 'Einsatz ' . date('d.m.Y', strtotime((string)$d['deployment_date'])) . ': ' . $label;
                }
                ?>
                <div class="deployment-card">
                    <div class="date"><?php echo date('d.m.Y', strtotime((string)$d['deployment_date'])); ?></div>
                    <?php if ($projectId > 0): ?>
                        <h4>
                            <button type="button" class="deployment-project-link js-field-open-project"
                                    data-deployment="<?php echo fieldDeploymentModalPayload($d); ?>"
                                    title="Projekt öffnen">
                                <?php echo htmlspecialchars($label); ?>
                            </button>
                        </h4>
                    <?php else: ?>
                        <h4><?php echo htmlspecialchars($label); ?></h4>
                    <?php endif; ?>
                    <?php if ($notes !== ''): ?>
                        <div class="notes"><?php echo htmlspecialchars($notes); ?></div>
                    <?php endif; ?>
                    <div class="deployment-actions">
                        <button type="button" class="btn btn-primary js-field-open-time"
                                data-project-id="<?php echo $projectId; ?>"
                                data-description="<?php echo htmlspecialchars($timeDesc, ENT_QUOTES, 'UTF-8'); ?>">
                            Zeit erfassen
                        </button>
                        <?php if ($montageOrderId > 0 && in_array((string)($d['montage_status'] ?? ''), ['released', 'completed'], true)): ?>
                            <button type="button" class="btn btn-secondary js-field-open-montage"
                                    data-deployment="<?php echo fieldDeploymentModalPayload($d); ?>">
                                Montageauftrag
                            </button>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endforeach; ?>
    <?php endif; ?>

    <p style="margin-top:1rem;"><a href="index.php">← Field App</a></p>
</main>

<?php
$fieldScriptFeatures = ['project', 'time', 'montage'];
include __DIR__ . '/field_scripts.inc.php';
?>
</body>
</html>
