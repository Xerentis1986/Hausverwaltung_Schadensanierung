<?php
/** @var string $pageTitle */
/** @var string $activeNav */
$activeNav = $activeNav ?? '';
?><!doctype html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title><?= htmlspecialchars($pageTitle) ?> – Lutrax CRM</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <link rel="stylesheet" href="assets/aussendienst_pro.css">
</head>
<body class="aussendienst-pro-module">
<?php include __DIR__ . '/../../../templates/header.php'; ?>
<?php include __DIR__ . '/../../../templates/navigation.php'; ?>
<main class="main-content">
    <div class="page-header">
        <h1><?= htmlspecialchars($pageTitle) ?></h1>
        <nav class="module-subnav">
            <a href="index.php" class="<?= $activeNav === 'board' || $activeNav === '' ? 'is-active' : '' ?>">Einsatzzentrale</a>
            <a href="index.php?action=today" class="<?= $activeNav === 'today' ? 'is-active' : '' ?>">Meine Einsätze</a>
            <a href="index.php?action=create" class="<?= $activeNav === 'create' ? 'is-active' : '' ?>">Neuer Einsatz</a>
            <a href="../field_app/index.php">Field App</a>
        </nav>
    </div>
    <?php aussendienst_pro_trial_banner(); ?>
