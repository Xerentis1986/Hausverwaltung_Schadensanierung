<?php
/**
 * Datenbank-Schema manuell aktualisieren (ruft dasselbe Auto-Update wie index.php auf).
 * Nur für eingeloggte Administratoren. Nach erfolgreichem Lauf ggf. wieder löschen oder absichern.
 */

ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
error_reporting(E_ALL);

require_once __DIR__ . '/modules/auth.php';

if (!Auth::isLoggedIn()) {
    header('Location: login.php');
    exit;
}
if (!Auth::isAdmin()) {
    http_response_code(403);
    die('<h1>Zugriff verweigert</h1><p>Nur Administratoren können das Schema-Update ausführen.</p><p><a href="index.php">Zum Dashboard</a></p>');
}

$ver = '';
$hasEquipment = false;
$hasReminders = false;
$hasEquipmentProject = false;
$hasArticleCategoryDatanorm = false;
$error = null;
try {
    $ok = initDatabase();
    if (!$ok) {
        throw new RuntimeException('initDatabase() meldet Fehler (siehe PHP-Error-Log).');
    }
    $db = db();
    $ver = $db->getDbVersion();
    $hasEquipment = $db->tableExists('equipment');
    $hasReminders = $db->tableExists('maintenance_reminders');
    $hasEquipmentProject = $hasEquipment && $db->columnExists('equipment', 'project_id');
    $hasArticleCategoryDatanorm = $db->tableExists('article_categories') && $db->columnExists('article_categories', 'datanorm_code');
} catch (Throwable $e) {
    $error = $e;
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Schema-Update - CRM & ERP System</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
    <?php include __DIR__ . '/templates/header.php'; ?>
    <?php include __DIR__ . '/templates/navigation.php'; ?>

    <main class="main-content">
        <div class="page-header">
            <h1>Datenbank-Schema aktualisieren</h1>
            <a href="index.php" class="btn btn-secondary">← Dashboard</a>
        </div>

        <?php if ($error): ?>
            <div class="alert alert-error"><strong>Fehler:</strong> <?php echo htmlspecialchars($error->getMessage()); ?></div>
            <pre class="text-muted" style="overflow:auto;font-size:12px;white-space:pre-wrap;"><?php echo htmlspecialchars($error->getTraceAsString()); ?></pre>
        <?php else: ?>
            <div class="alert alert-success">
                <strong>Update durchgelaufen.</strong><br><br>
                Aktuelle <code>db_version</code>: <strong><?php echo htmlspecialchars($ver); ?></strong><br>
                Tabelle <code>equipment</code>: <?php echo $hasEquipment ? '<strong>vorhanden</strong>' : '<strong>fehlt</strong>'; ?><br>
                Tabelle <code>maintenance_reminders</code>: <?php echo $hasReminders ? '<strong>vorhanden</strong>' : '<strong>fehlt</strong>'; ?><br>
                Spalte <code>equipment.project_id</code>: <?php echo $hasEquipmentProject ? '<strong>vorhanden</strong>' : '<strong>fehlt</strong>'; ?><br>
                Spalte <code>article_categories.datanorm_code</code> (Warengruppen = Kategorien): <?php echo $hasArticleCategoryDatanorm ? '<strong>vorhanden</strong>' : '<strong>fehlt</strong>'; ?>
            </div>
            <?php if (version_compare($ver, '2.10.0', '<')): ?>
                <div class="alert alert-error">Die Version ist noch unter 2.10.0 (Artikelkategorien mit DATANORM-Code / Warengruppenimport). Bitte <code>db/database.php</code> deployen und erneut ausführen.</div>
            <?php endif; ?>
            <?php if (version_compare($ver, '2.9.0', '<')): ?>
                <div class="alert alert-error">Die Version ist noch unter 2.9.0 (Projektbezug für Wartungsanlagen). Bitte <code>db/database.php</code> deployen und erneut ausführen.</div>
            <?php endif; ?>
            <?php if (version_compare($ver, '2.8.0', '<')): ?>
                <div class="alert alert-error">Die Version ist noch unter 2.8.0. Liegt auf dem Server evtl. eine alte <code>db/database.php</code> ohne Update 2.8.0? Bitte Dateien deployen und diese Seite erneut aufrufen.</div>
            <?php endif; ?>
            <?php if (!$hasEquipment): ?>
                <div class="alert alert-error">Wartungs-Tabellen fehlen trotz Update. PHP- oder MySQL-Log prüfen (Rechte, fehlgeschlagene Transaktion).</div>
            <?php endif; ?>
        <?php endif; ?>

        <p class="text-muted" style="margin-top:1.5rem;">Jeder Aufruf mit <code>initDatabase()</code> (z. B. Dashboard, Login) führt dasselbe Update aus. Diese Seite zeigt das Ergebnis nur gesammelt an.</p>
        <p><a href="modules/maintenance/index.php" class="btn btn-primary">Zum Wartungsmodul</a></p>
    </main>

    <?php include __DIR__ . '/templates/footer.php'; ?>
</body>
</html>
