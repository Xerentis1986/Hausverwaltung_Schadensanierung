<?php
$crmRoot = dirname(__DIR__, 3);
require_once $crmRoot . '/modules/auth.php';
require_once $crmRoot . '/db/database.php';

initDatabase();
Auth::requireLogin();

$pageTitle = 'Mein Modul';
require_once $crmRoot . '/templates/header.php';
?>
<div class="content-wrapper">
    <h1><?php echo htmlspecialchars($pageTitle); ?></h1>
    <p>Dies ist die Startseite Ihres Add-on-Moduls.</p>
</div>
<?php require_once $crmRoot . '/templates/footer.php'; ?>
