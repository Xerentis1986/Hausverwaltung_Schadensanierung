<?php
declare(strict_types=1);

require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/crm_suite.class.php';

initDatabase();
Auth::requireLogin();

$stats = CrmSuite::getFunnelStats();
$appointments = CrmSuite::getAppointments(['from' => date('Y-m-d 00:00:00'), 'to' => date('Y-m-d 23:59:59', strtotime('+7 days'))]);
$contracts = CrmSuite::getMaintenanceContracts();
$activeContracts = array_filter($contracts, static fn($c) => ($c['status'] ?? '') === 'active');
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <title>CRM Suite</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <style>
        .crm-hub-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(220px, 1fr)); gap: 1rem; margin-bottom: 1.5rem; }
        .crm-stat-card { background: #fff; border: 1px solid #e2e8f0; border-radius: 8px; padding: 1rem 1.25rem; }
        .crm-stat-card strong { display: block; font-size: 1.6rem; color: #1d4ed8; }
        .crm-links { display: flex; flex-wrap: wrap; gap: .5rem; margin-bottom: 1.5rem; }
    </style>
</head>
<body>
<?php include __DIR__ . '/../../templates/header.php'; ?>
<?php include __DIR__ . '/../../templates/navigation.php'; ?>
<main class="main-content">
    <div class="page-header">
        <h1>CRM Suite</h1>
        <div class="page-actions">
            <a href="pipeline.php" class="btn btn-primary">Pipeline</a>
            <a href="appointments.php" class="btn btn-secondary">Termine</a>
            <a href="../field_app/index.php" class="btn btn-secondary">Field App</a>
        </div>
    </div>

    <div class="crm-hub-grid">
        <div class="crm-stat-card"><span>Offene Leads</span><strong><?php echo (int) ($stats['leads_open'] ?? 0); ?></strong></div>
        <div class="crm-stat-card"><span>Mit Angebot</span><strong><?php echo (int) ($stats['with_offer'] ?? 0); ?></strong></div>
        <div class="crm-stat-card"><span>Mit Auftrag</span><strong><?php echo (int) ($stats['with_order'] ?? 0); ?></strong></div>
        <div class="crm-stat-card"><span>Konversion Angebot</span><strong><?php echo CrmSuite::formatFunnelPercent(isset($stats['conversion_offer']) && $stats['conversion_offer'] !== null ? (float) $stats['conversion_offer'] : null); ?></strong></div>
        <div class="crm-stat-card"><span>Termine (7 T.)</span><strong><?php echo count($appointments); ?></strong></div>
        <div class="crm-stat-card"><span>Aktive Wartungsverträge</span><strong><?php echo count($activeContracts); ?></strong></div>
    </div>

    <div class="crm-links">
        <a href="pipeline.php" class="btn btn-secondary">Pipeline-Board</a>
        <a href="appointments.php" class="btn btn-secondary">Monteurplanung</a>
        <a href="contracts.php" class="btn btn-secondary">Wartungsverträge</a>
        <a href="analytics.php" class="btn btn-secondary">Analytics</a>
        <a href="integrations.php" class="btn btn-secondary">Schnittstellen</a>
        <a href="../crm_tasks/index.php" class="btn btn-secondary">Leads</a>
    </div>

    <?php if ($appointments): ?>
    <div class="detail-card">
        <h3>Nächste Termine</h3>
        <table class="data-table">
            <thead><tr><th>Datum</th><th>Titel</th><th>Kunde</th><th>Monteur</th><th></th></tr></thead>
            <tbody>
            <?php foreach (array_slice($appointments, 0, 8) as $a): ?>
                <?php
                $cust = trim(($a['company_name'] ?? '') !== '' ? $a['company_name'] : ($a['last_name'] . ', ' . $a['first_name']));
                $tech = Auth::userDisplayName(
                    !empty($a['assigned_to']) ? (int) $a['assigned_to'] : null,
                    $a['assign_first'] ?? null,
                    $a['assign_last'] ?? null
                );
                ?>
                <tr>
                    <td><?php echo date('d.m.Y H:i', strtotime((string) $a['starts_at'])); ?></td>
                    <td><?php echo htmlspecialchars((string) $a['title']); ?></td>
                    <td><?php echo htmlspecialchars($cust); ?></td>
                    <td><?php echo htmlspecialchars(trim($tech, ', ')); ?></td>
                    <td><a href="appointments.php?edit=<?php echo (int) $a['id']; ?>" class="btn btn-sm btn-secondary">Bearbeiten</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</main>
<?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
