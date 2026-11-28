<?php
/** @var string $pageTitle */
/** @var string $activeNav */
/** @var string $activeTab permanent|promotions */
require_once __DIR__ . '/../../../includes/version.php';
$preispflegeAssetV = defined('CRM_RELEASE_VERSION') ? CRM_RELEASE_VERSION : '1';
$activeTab = $activeTab ?? 'permanent';
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($pageTitle); ?> – Lutrax CRM</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <link rel="stylesheet" href="assets/preispflege.css?v=<?php echo htmlspecialchars($preispflegeAssetV); ?>">
</head>
<body class="preispflege-module">
<?php include __DIR__ . '/../../../templates/header.php'; ?>
<?php include __DIR__ . '/../../../templates/navigation.php'; ?>
<main class="main-content preispflege-main">
    <?php preispflege_trial_banner(); ?>
    <div class="page-header preispflege-page-header">
        <div>
            <h1>Preispflege</h1>
            <p class="preispflege-page-sub"><?php echo htmlspecialchars($pageTitle); ?></p>
        </div>
        <nav class="preispflege-subnav">
            <?php if (($activeTab ?? '') === 'permanent'): ?>
                <a href="index.php" class="<?php echo ($activeNav ?? '') === 'list' ? 'is-active' : ''; ?>">Übersicht</a>
                <?php if (PreispflegeService::canCreate()): ?>
                <a href="create.php" class="<?php echo ($activeNav ?? '') === 'create' ? 'is-active' : ''; ?>">Neue Anpassung</a>
                <?php endif; ?>
            <?php else: ?>
                <a href="promotions.php" class="<?php echo ($activeNav ?? '') === 'list' ? 'is-active' : ''; ?>">Übersicht</a>
                <?php if (PreispflegeService::canCreate()): ?>
                <a href="promotion_create.php" class="<?php echo ($activeNav ?? '') === 'create' ? 'is-active' : ''; ?>">Neue Preisaktion</a>
                <?php endif; ?>
            <?php endif; ?>
        </nav>
    </div>

    <div class="preispflege-mode-tabs" role="tablist">
        <a href="index.php" class="preispflege-mode-tab <?php echo $activeTab === 'permanent' ? 'is-active' : ''; ?>" role="tab">
            Allgemeine Preispflege
        </a>
        <a href="promotions.php" class="preispflege-mode-tab <?php echo $activeTab === 'promotions' ? 'is-active' : ''; ?>" role="tab">
            Preisaktionen
        </a>
    </div>
