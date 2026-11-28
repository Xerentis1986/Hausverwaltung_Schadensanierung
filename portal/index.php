<?php
declare(strict_types=1);

require_once __DIR__ . '/../db/database.php';
require_once __DIR__ . '/../modules/crm_suite/crm_suite.class.php';
require_once __DIR__ . '/../modules/offers/offer.class.php';

initDatabase();

$token = trim((string) ($_GET['token'] ?? ''));
if ($token === '') {
    require __DIR__ . '/auswahl.php';
    portal_auswahl('login');
    exit;
}
$session = CrmSuite::validatePortalToken($token);

if (!$session) {
    http_response_code(403);
    ?>
    <!DOCTYPE html>
    <html lang="de">
    <head><meta charset="UTF-8"><title>Kundenportal</title>
    <link rel="icon" href="../favicon.php" type="image/png">
    <link rel="stylesheet" href="assets/css/style.css"></head>
    <body style="padding:2rem;max-width:480px;margin:0 auto;">
        <h1>Kundenportal</h1>
        <p class="alert alert-error">Ungültiger oder abgelaufener Zugangslink. Bitte wenden Sie sich an Ihren Ansprechpartner.</p>
    </body></html>
    <?php
    exit;
}

$customerId = (int) $session['customer_id'];
$customerName = trim(($session['company_name'] ?? '') !== '' ? $session['company_name'] : ($session['first_name'] . ' ' . $session['last_name']));

$offers = Offer::getAll(['customer_id' => $customerId], 50, 0);
$serviceLogs = [];
if (db()->tableExists('maintenance_service_logs')) {
    require_once __DIR__ . '/../modules/maintenance/maintenance.class.php';
    $serviceLogs = MaintenanceManager::getServiceLogs(['customer_id' => $customerId], 30, 0);
}

CrmSuite::logCommunication($customerId, [
    'channel' => 'portal',
    'direction' => 'in',
    'subject' => 'Portal-Zugriff',
    'body' => 'Kunde hat das Portal geöffnet.',
], null);
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kundenportal – <?php echo htmlspecialchars($customerName); ?></title>
    <link rel="icon" href="../favicon.php" type="image/png">
    <link rel="stylesheet" href="assets/css/style.css">
    <style>
        body { background: #f8fafc; }
        .portal-wrap { max-width: 900px; margin: 0 auto; padding: 1.5rem; }
        .portal-header { background: #fff; border-radius: 8px; padding: 1.25rem; margin-bottom: 1rem; border: 1px solid #e2e8f0; }
    </style>
</head>
<body>
<div class="portal-wrap">
    <div class="portal-header">
        <h1 style="margin:0 0 .25rem;">Willkommen, <?php echo htmlspecialchars($customerName); ?></h1>
        <p class="hint" style="margin:0;">Ihre Angebote und Wartungsprotokolle auf einen Blick.</p>
    </div>

    <div class="detail-card" style="margin-bottom:1rem;">
        <h3>Ihre Angebote</h3>
        <?php if ($offers): ?>
        <table class="data-table">
            <thead><tr><th>Nummer</th><th>Titel</th><th>Datum</th><th>Status</th><th>Betrag</th></tr></thead>
            <tbody>
            <?php foreach ($offers as $o): ?>
                <tr>
                    <td><?php echo htmlspecialchars((string) ($o['offer_number'] ?? '')); ?></td>
                    <td><?php echo htmlspecialchars((string) ($o['title'] ?? '')); ?></td>
                    <td><?php echo !empty($o['created_at']) ? date('d.m.Y', strtotime((string) $o['created_at'])) : '—'; ?></td>
                    <td><?php echo htmlspecialchars((string) ($o['status'] ?? '')); ?></td>
                    <td><?php echo number_format((float) ($o['total_amount'] ?? 0), 2, ',', '.'); ?> €</td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php else: ?>
        <p>Aktuell liegen keine Angebote vor.</p>
        <?php endif; ?>
    </div>

    <?php if ($serviceLogs): ?>
    <div class="detail-card">
        <h3>Wartungsprotokolle</h3>
        <table class="data-table">
            <thead><tr><th>Datum</th><th>Anlage</th><th>Art</th><th>Techniker</th></tr></thead>
            <tbody>
            <?php foreach ($serviceLogs as $log): ?>
                <tr>
                    <td><?php echo !empty($log['service_date']) ? date('d.m.Y', strtotime((string) $log['service_date'])) : '—'; ?></td>
                    <td><?php echo htmlspecialchars((string) ($log['equipment_name'] ?? '')); ?></td>
                    <td><?php echo htmlspecialchars((string) ($log['service_type'] ?? '')); ?></td>
                    <td><?php echo htmlspecialchars((string) ($log['technician_name'] ?? '')); ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>
</body>
</html>
