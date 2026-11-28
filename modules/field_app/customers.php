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
$customers = FieldApp::getCustomersForUser($userId, $role, $search !== '' ? $search : null);
$seesAll = FieldApp::seesAllRecords($role);
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Kunden – Field App</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <link rel="stylesheet" href="field_app.css">
</head>
<body>
<?php include __DIR__ . '/../../templates/header.php'; ?>
<main class="main-content field-app">
    <div class="page-header">
        <h1>Kunden</h1>
        <p class="hint"><?php echo htmlspecialchars(FieldApp::scopeHint($role)); ?> – tippen zum Öffnen</p>
    </div>

    <form method="get" action="customers.php">
        <input type="search" class="field-search" name="q" value="<?php echo htmlspecialchars($search); ?>" placeholder="Kunde suchen …" autocomplete="off">
    </form>

    <?php if (!$customers): ?>
        <p class="hint">Keine Kunden gefunden.</p>
    <?php else: ?>
        <?php foreach ($customers as $c): ?>
            <?php
            $label = FieldApp::customerDisplayName($c);
            $subtitle = trim(implode(' · ', array_filter([
                trim((string) ($c['city'] ?? '')),
                trim((string) ($c['phone'] ?? '')),
                trim((string) ($c['mobile'] ?? '')),
            ])));
            ?>
            <button type="button" class="field-entity-card js-field-open-customer"
                    data-customer-id="<?php echo (int) $c['id']; ?>"
                    data-customer-label="<?php echo htmlspecialchars($label, ENT_QUOTES, 'UTF-8'); ?>"
                    data-customer-subtitle="<?php echo htmlspecialchars($subtitle, ENT_QUOTES, 'UTF-8'); ?>">
                <h4><?php echo htmlspecialchars($label); ?></h4>
                <?php if ($subtitle !== ''): ?>
                    <div class="meta"><?php echo htmlspecialchars($subtitle); ?></div>
                <?php endif; ?>
                <?php if (!empty($c['customer_number'])): ?>
                    <span class="badge"><?php echo htmlspecialchars((string) $c['customer_number']); ?></span>
                <?php endif; ?>
            </button>
        <?php endforeach; ?>
    <?php endif; ?>

    <p style="margin-top:1rem;"><a href="index.php">← Field App</a></p>
</main>

<?php
$fieldScriptFeatures = ['project', 'customer'];
include __DIR__ . '/field_scripts.inc.php';
?>
</body>
</html>
