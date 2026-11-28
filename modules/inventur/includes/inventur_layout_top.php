<?php
/** @var string $pageTitle */
/** @var string $activeNav */
require_once __DIR__ . '/../../../includes/version.php';
$inventurAssetV = defined('CRM_RELEASE_VERSION') ? CRM_RELEASE_VERSION : '1';
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($pageTitle); ?> – Lutrax CRM</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <link rel="stylesheet" href="assets/inventur.css?v=<?php echo htmlspecialchars($inventurAssetV); ?>">
</head>
<body class="inventur-module">
<?php include __DIR__ . '/../../../templates/header.php'; ?>
<?php include __DIR__ . '/../../../templates/navigation.php'; ?>
<main class="main-content inventur-main">
    <?php inventur_trial_banner(); ?>
    <div class="page-header inventur-page-header">
        <div>
            <h1><?php echo htmlspecialchars($pageTitle); ?></h1>
        </div>
        <nav class="inventur-subnav">
            <a href="index.php" class="<?php echo ($activeNav ?? '') === 'list' ? 'is-active' : ''; ?>">Übersicht</a>
            <?php if (InventurService::canManage()): ?>
            <a href="create.php" class="<?php echo ($activeNav ?? '') === 'create' ? 'is-active' : ''; ?>">Neue Inventur</a>
            <?php endif; ?>
        </nav>
    </div>
