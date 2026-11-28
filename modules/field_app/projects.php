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

if (!Settings::isModuleEnabledForRole('field_app', $role)) {
    header('Location: ../../index.php?error=' . urlencode('Kein Zugriff auf Field App'));
    exit;
}

$search = trim((string) ($_GET['q'] ?? ''));
$projects = FieldApp::getProjectsForUser($userId, $role, $search !== '' ? $search : null);
$seesAll = FieldApp::seesAllRecords($role);
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Projekte – Field App</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <link rel="stylesheet" href="field_app.css">
</head>
<body>
<?php include __DIR__ . '/../../templates/header.php'; ?>
<main class="main-content field-app">
    <div class="page-header">
        <h1>Projekte</h1>
        <p class="hint"><?php echo htmlspecialchars(FieldApp::scopeHint($role)); ?> – tippen zum Öffnen</p>
    </div>

    <form method="get" action="projects.php">
        <input type="search" class="field-search" name="q" value="<?php echo htmlspecialchars($search); ?>" placeholder="Projekt oder Kunde suchen …" autocomplete="off">
    </form>

    <?php if (!$projects): ?>
        <p class="hint">Keine Projekte gefunden.</p>
    <?php else: ?>
        <?php foreach ($projects as $p): ?>
            <?php
            $label = FieldApp::projectDisplayName($p);
            $customer = FieldApp::customerDisplayName($p);
            $subtitle = trim((string) ($p['project_address'] ?? ''));
            if ($subtitle === '' && $customer !== '') {
                $subtitle = $customer;
            }
            ?>
            <button type="button" class="field-entity-card js-field-open-project-id"
                    data-project-id="<?php echo (int) $p['id']; ?>"
                    data-project-label="<?php echo htmlspecialchars($label, ENT_QUOTES, 'UTF-8'); ?>"
                    data-project-subtitle="<?php echo htmlspecialchars($subtitle, ENT_QUOTES, 'UTF-8'); ?>">
                <h4><?php echo htmlspecialchars($label); ?></h4>
                <?php if ($customer !== ''): ?>
                    <div class="meta"><?php echo htmlspecialchars($customer); ?></div>
                <?php endif; ?>
                <?php if (!empty($p['status'])): ?>
                    <span class="badge"><?php echo htmlspecialchars((string) $p['status']); ?></span>
                <?php endif; ?>
            </button>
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
