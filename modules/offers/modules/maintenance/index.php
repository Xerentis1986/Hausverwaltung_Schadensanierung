<?php
/**
 * Wartungsmanagement – Übersicht
 */

require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/maintenance.class.php';

try {
    initDatabase();
} catch (Exception $e) {
    die('<h2>Datenbank-Fehler</h2><p>' . htmlspecialchars($e->getMessage()) . '</p>');
}

Auth::requireLogin();

$profileCfg = MaintenanceManager::getProfileConfig();
$stats = MaintenanceManager::getDashboardStats();
$reminders = MaintenanceManager::getPendingReminders(['status' => 'pending']);
$overdue = array_filter($reminders, static function ($r) {
    return intval($r['days_overdue'] ?? 0) < 0;
});
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Wartungsmanagement - CRM & ERP System</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
</head>
<body>
    <?php include __DIR__ . '/../../templates/header.php'; ?>
    <?php include __DIR__ . '/../../templates/navigation.php'; ?>

    <main class="main-content">
        <div class="page-header">
            <div>
                <h1><?php echo htmlspecialchars($profileCfg['module_title']); ?></h1>
                <p class="text-muted" style="margin:0;font-size:0.95rem;"><?php echo htmlspecialchars($profileCfg['module_subtitle']); ?></p>
            </div>
            <div class="page-actions">
                <a href="equipment_form.php" class="btn btn-primary">+ Anlage erfassen</a>
                <a href="equipment.php" class="btn btn-secondary">Anlagenliste</a>
                <a href="templates.php" class="btn btn-secondary">E-Mail-Vorlagen</a>
                <a href="reminders.php" class="btn btn-secondary">Erinnerungen</a>
            </div>
        </div>
        <div class="alert alert-info"><?php echo htmlspecialchars($profileCfg['legal_note']); ?></div>

        <?php
        $maintenanceStats = $stats;
        $maintenanceStatsCompact = false;
        $maintenanceStatLinkPrefix = '';
        include __DIR__ . '/../../templates/partials/maintenance_stat_cards.php';
        ?>

        <div class="detail-grid">
            <div class="detail-card full-width">
                <div class="detail-card-head">
                    <h3>Überfällige Erinnerungen</h3>
                    <a href="reminders.php?filter=overdue" class="btn btn-sm btn-secondary">Alle anzeigen</a>
                </div>
                <?php if (empty($overdue)): ?>
                    <p class="text-muted">Keine überfälligen Erinnerungen.</p>
                <?php else: ?>
                    <div class="data-table-container">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Fällig</th>
                                    <th>Kunde</th>
                                    <th>Anlage</th>
                                    <th>Geplant</th>
                                    <th class="text-right">Aktionen</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach (array_slice($overdue, 0, 8) as $r):
                                    $customerName = $r['company_name'] ?? trim(($r['first_name'] ?? '') . ' ' . ($r['last_name'] ?? ''));
                                    $badge = ($r['contact_method'] ?? '') === 'phone' ? 'Anruf' : 'E-Mail';
                                ?>
                                <tr>
                                    <td><?php echo date('d.m.Y', strtotime($r['scheduled_date'])); ?><br><small class="text-muted"><?php echo abs((int)$r['days_overdue']); ?> T. überfällig</small></td>
                                    <td><strong><?php echo htmlspecialchars($customerName); ?></strong></td>
                                    <td><?php echo htmlspecialchars($r['equipment_name']); ?><br><small class="text-muted"><?php echo htmlspecialchars($r['device_type']); ?></small></td>
                                    <td><span class="status-badge"><?php echo htmlspecialchars($badge); ?></span></td>
                                    <td class="actions text-right">
                                        <a href="send_email.php?id=<?php echo (int)$r['id']; ?>" class="btn btn-sm btn-primary">E-Mail</a>
                                        <a href="call_customer.php?id=<?php echo (int)$r['id']; ?>" class="btn btn-sm btn-secondary">Anruf</a>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>

            <div class="detail-card full-width">
                <div class="detail-card-head">
                    <h3>Kommende Erinnerungen</h3>
                    <a href="reminders.php" class="btn btn-sm btn-secondary">Alle anzeigen</a>
                </div>
                <?php
                $upcoming = array_filter($reminders, static function ($r) {
                    return intval($r['days_overdue'] ?? 0) >= 0;
                });
                ?>
                <?php if (empty($upcoming)): ?>
                    <p class="text-muted">Keine ausstehenden Erinnerungen.</p>
                <?php else: ?>
                    <div class="data-table-container">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Datum</th>
                                    <th>Kunde</th>
                                    <th>Anlage</th>
                                    <th>Geplant</th>
                                    <th class="text-right">Aktionen</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach (array_slice($upcoming, 0, 8) as $r):
                                    $customerName = $r['company_name'] ?? trim(($r['first_name'] ?? '') . ' ' . ($r['last_name'] ?? ''));
                                    $badge = ($r['contact_method'] ?? '') === 'phone' ? 'Anruf' : 'E-Mail';
                                ?>
                                <tr>
                                    <td><?php echo date('d.m.Y', strtotime($r['scheduled_date'])); ?></td>
                                    <td><strong><?php echo htmlspecialchars($customerName); ?></strong></td>
                                    <td><?php echo htmlspecialchars($r['equipment_name']); ?><br><small class="text-muted"><?php echo htmlspecialchars($r['device_type']); ?></small></td>
                                    <td><span class="status-badge"><?php echo htmlspecialchars($badge); ?></span></td>
                                    <td class="actions text-right">
                                        <a href="send_email.php?id=<?php echo (int)$r['id']; ?>" class="btn btn-sm btn-primary">E-Mail</a>
                                        <a href="call_customer.php?id=<?php echo (int)$r['id']; ?>" class="btn btn-sm btn-secondary">Anruf</a>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>

            <?php if (!empty($stats['by_type'])): ?>
            <div class="detail-card full-width">
                <div class="detail-card-head">
                    <h3>Anlagen nach Typ</h3>
                    <a href="equipment.php" class="btn btn-sm btn-secondary">Alle Anlagen</a>
                </div>
                <div class="maintenance-type-grid">
                    <?php foreach ($stats['by_type'] as $type): ?>
                        <div class="detail-card">
                            <strong><?php echo htmlspecialchars($type['device_type']); ?></strong>
                            <div style="font-size:1.35rem;font-weight:600;margin-top:6px;"><?php echo (int)$type['count']; ?></div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </main>

    <?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
