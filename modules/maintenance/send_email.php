<?php
/**
 * Wartungs-E-Mail (Vorlage bearbeiten & per mail() senden)
 */

require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/maintenance.class.php';
require_once __DIR__ . '/../settings/settings.class.php';

initDatabase();
Auth::requireLogin();

$reminderId = (int)($_GET['id'] ?? 0);
$reminder = MaintenanceManager::getReminderRowForActions($reminderId);

if (!$reminder) {
    header('Location: reminders.php?error=' . urlencode('Erinnerung nicht gefunden'));
    exit;
}

$company = Settings::getCompanyData();
$customerName = trim(($reminder['salutation'] ?? '') . ' ' . ($reminder['first_name'] ?? '') . ' ' . ($reminder['last_name'] ?? ''));

$placeholders = [
    '{customer_name}' => $customerName,
    '{company_name}' => $company['name'] ?? '',
    '{company_phone}' => $company['phone'] ?? '',
    '{company_email}' => $company['email'] ?? '',
    '{company_street}' => $company['street'] ?? '',
    '{company_zip}' => $company['zip'] ?? '',
    '{company_city}' => $company['city'] ?? '',
    '{equipment_name}' => $reminder['equipment_name'] ?? '',
    '{device_type}' => $reminder['device_type'] ?? '',
    '{serial_number}' => $reminder['serial_number'] ?? '',
    '{installation_date}' => !empty($reminder['installation_date']) ? date('d.m.Y', strtotime($reminder['installation_date'])) : '',
    '{next_maintenance_date}' => !empty($reminder['next_maintenance_date']) ? date('d.m.Y', strtotime($reminder['next_maintenance_date'])) : '',
    '{location}' => $reminder['location'] ?? '',
    '{model}' => $reminder['model'] ?? '',
    '{manufacturer}' => $reminder['manufacturer'] ?? '',
];

$subject = $reminder['tmpl_subject'] ?? 'Wartungserinnerung';
$body = $reminder['tmpl_body'] ?? 'Ihre Wartung steht an.';
foreach ($placeholders as $key => $value) {
    $subject = str_replace($key, $value, $subject);
    $body = str_replace($key, $value, $body);
}

$error = '';
$sent = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $subject = trim($_POST['subject'] ?? $subject);
    $body = trim($_POST['body'] ?? $body);
    $result = MaintenanceManager::sendReminderEmail($reminderId, $subject, $body);
    if ($result['success']) {
        $sent = true;
    } else {
        $error = $result['message'];
    }
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Wartungs-E-Mail - CRM & ERP System</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
</head>
<body>
    <?php include __DIR__ . '/../../templates/header.php'; ?>
    <?php include __DIR__ . '/../../templates/navigation.php'; ?>

    <main class="main-content">
        <div class="page-header">
            <h1>E-Mail an Kunden</h1>
            <a href="reminders.php" class="btn btn-secondary">← Zurück</a>
        </div>

        <?php if ($sent): ?>
            <div class="alert alert-success">
                <strong>E-Mail wurde versendet.</strong> Empfänger: <?php echo htmlspecialchars($reminder['email'] ?? ''); ?>
            </div>
            <a href="reminders.php" class="btn btn-primary">Zur Übersicht</a>
        <?php else: ?>
            <?php if ($error): ?>
                <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
            <?php endif; ?>

            <div class="detail-grid">
                <div class="detail-card full-width">
                    <h3>Kunde & Anlage</h3>
                    <table class="detail-table">
                        <tr><th>Kunde</th><td><?php echo htmlspecialchars($customerName); ?></td></tr>
                        <tr><th>E-Mail</th><td><?php echo htmlspecialchars($reminder['email'] ?? '–'); ?></td></tr>
                        <tr><th>Telefon</th><td><?php echo htmlspecialchars($reminder['phone'] ?? '–'); ?></td></tr>
                        <tr><th>Anlage</th><td><?php echo htmlspecialchars($reminder['equipment_name']); ?> (<?php echo htmlspecialchars($reminder['device_type']); ?>)</td></tr>
                        <tr><th>Seriennummer</th><td><?php echo htmlspecialchars($reminder['serial_number'] ?? '–'); ?></td></tr>
                        <tr><th>Nächste Wartung</th><td><?php echo !empty($reminder['next_maintenance_date']) ? date('d.m.Y', strtotime($reminder['next_maintenance_date'])) : '–'; ?></td></tr>
                    </table>
                </div>

                <div class="detail-card full-width">
                    <h3>Nachricht</h3>
                    <form method="post" action="" class="form-container">
                        <div class="form-group">
                            <label for="subject">Betreff</label>
                            <input type="text" id="subject" name="subject" required value="<?php echo htmlspecialchars($subject); ?>">
                        </div>
                        <div class="form-group">
                            <label for="body">Text</label>
                            <textarea id="body" name="body" rows="16" required class="form-textarea-code"><?php echo htmlspecialchars($body); ?></textarea>
                        </div>
                        <p class="text-muted" style="font-size:0.88rem;">Platzhalter: {customer_name}, {company_name}, {company_phone}, {company_email}, {equipment_name}, {device_type}, {serial_number}, {installation_date}, {next_maintenance_date}, {location}</p>
                        <div class="form-actions" style="border-top:none;padding-top:0;margin-top:12px;">
                            <button type="submit" class="btn btn-primary">E-Mail senden</button>
                            <a href="reminders.php" class="btn btn-secondary">Abbrechen</a>
                        </div>
                    </form>
                </div>
            </div>
        <?php endif; ?>
    </main>

    <?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
