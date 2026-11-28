<?php
/** @var string $pageTitle */
/** @var string $activeNav */
require_once __DIR__ . '/../../../includes/version.php';
$dryAssetV = defined('CRM_RELEASE_VERSION') ? CRM_RELEASE_VERSION : '1';
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo dry_h($pageTitle); ?> – MasterDesk</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <link rel="stylesheet" href="assets/trockenlegung.css?v=<?php echo dry_h($dryAssetV); ?>">
</head>
<body class="dry-module">
<?php include __DIR__ . '/../../../templates/header.php'; ?>
<?php include __DIR__ . '/../../../templates/navigation.php'; ?>
<main class="main-content dry-main">
    <div class="page-header dry-page-header">
        <div>
            <h1><?php echo dry_h($pageTitle); ?></h1>
            <p class="text-muted" style="margin:0;">Geräte, Einsätze und Versicherungsdokumentation</p>
        </div>
        <nav class="dry-subnav">
            <a href="index.php" class="<?php echo ($activeNav ?? '') === 'dash' ? 'is-active' : ''; ?>">Übersicht</a>
            <a href="devices.php" class="<?php echo ($activeNav ?? '') === 'devices' ? 'is-active' : ''; ?>">Geräte</a>
            <a href="cases.php" class="<?php echo ($activeNav ?? '') === 'cases' ? 'is-active' : ''; ?>">Einsätze</a>
        </nav>
    </div>
    <?php if (!empty($flashSuccess)): ?>
        <div class="alert alert-success"><?php echo dry_h($flashSuccess); ?></div>
    <?php endif; ?>
    <?php if (!empty($flashError)): ?>
        <div class="alert alert-error"><?php echo dry_h($flashError); ?></div>
    <?php endif; ?>
