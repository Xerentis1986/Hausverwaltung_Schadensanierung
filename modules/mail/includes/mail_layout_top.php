<?php
/** @var string $pageTitle */
/** @var string $activeNav */
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($pageTitle); ?> – Lutrax CRM</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <link rel="stylesheet" href="assets/mail.css?v=3">
</head>
<body>
<?php include __DIR__ . '/../../../templates/header.php'; ?>
<?php include __DIR__ . '/../../../templates/navigation.php'; ?>
<main class="main-content erp-mail-main">
    <?php mail_trial_banner(); ?>
    <div class="page-header">
        <h1><?php echo htmlspecialchars($pageTitle); ?></h1>
    </div>
