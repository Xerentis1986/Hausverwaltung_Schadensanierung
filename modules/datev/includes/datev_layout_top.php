<?php
declare(strict_types=1);
$pageTitle = $pageTitle ?? 'BMD-Export';
$activeNav = $activeNav ?? 'index';
?><!doctype html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= htmlspecialchars($pageTitle) ?></title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <link rel="stylesheet" href="assets/datev.css">
</head>
<body class="datev-module">
<?php
include __DIR__ . '/../../../templates/header.php';
include __DIR__ . '/../../../templates/navigation.php';
?>
<main class="main-content datev-main">
<?php datev_trial_banner(); ?>
<?php datev_nav($activeNav); ?>
