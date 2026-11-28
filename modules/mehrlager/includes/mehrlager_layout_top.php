<?php
/** @var string $pageTitle */
/** @var string $activeNav */
require_once __DIR__ . '/../../../includes/version.php';
$mehrlagerAssetV = defined('CRM_RELEASE_VERSION') ? CRM_RELEASE_VERSION : '1';
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($pageTitle); ?> – Lutrax CRM</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <link rel="stylesheet" href="assets/mehrlager.css?v=<?php echo htmlspecialchars($mehrlagerAssetV); ?>">
</head>
<body class="mehrlager-module">
<?php include __DIR__ . '/../../../templates/header.php'; ?>
<?php include __DIR__ . '/../../../templates/navigation.php'; ?>
<main class="main-content mehrlager-main">
    <?php mehrlager_trial_banner(); ?>
    <div class="page-header mehrlager-page-header">
        <div>
            <h1><?php echo htmlspecialchars($pageTitle); ?></h1>
            <p class="hint mehrlager-lead">Lagerorte, Bestände je Lager und Umlagerungen – integriert in Einkauf &amp; Lager.</p>
        </div>
        <nav class="mehrlager-subnav">
            <a href="index.php" class="<?php echo ($activeNav ?? '') === 'overview' ? 'is-active' : ''; ?>">Übersicht</a>
            <a href="create.php" class="<?php echo ($activeNav ?? '') === 'transfer' ? 'is-active' : ''; ?>">Umlagerung</a>
            <a href="../articles/index.php" class="">Artikel &amp; Bestand</a>
            <a href="../warehouse_worker/mobile.php" class="">Lager-Scan</a>
        </nav>
    </div>
