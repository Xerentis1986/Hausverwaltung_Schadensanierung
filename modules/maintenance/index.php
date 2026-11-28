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

MaintenanceManager::ensureProfileTemplates();
$profileCfg = MaintenanceManager::getProfileConfig();
$stats = MaintenanceManager::getDashboardStats();
$reminders = MaintenanceManager::getPendingReminders(['status' => 'pending']);
$overdue = array_filter($reminders, static function ($r) {
    return intval($r['days_overdue'] ?? 0) < 0;
});

require_once __DIR__ . '/../../includes/upgrade_module_hooks.php';
$svcProActive = upgrade_module_is_pro('servicevertraege');
$maintTab = (string) ($_GET['tab'] ?? '');
$pageHeading = $svcProActive
    ? 'Wartung & Serviceverträge'
    : (string) $profileCfg['module_title'];

// Serviceverträge-POST muss VOR jeder HTML-Ausgabe laufen (Redirect möglich).
$svcFlash = '';
$svcFlashError = '';
if ($svcProActive && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['svc_action'])) {
    require_once __DIR__ . '/../servicevertraege/servicevertraege.service.class.php';
    $uid = (int) ($_SESSION['user_id'] ?? 0);
    $svcAction = (string) $_POST['svc_action'];
    try {
        if ($svcAction === 'create') {
            $r = ServicevertraegeService::createContract($_POST, $uid);
            if (!empty($r['success']) && !empty($r['id'])) {
                header('Location: index.php?tab=contracts&edit=' . (int) $r['id'] . '&success=' . urlencode((string) $r['message']));
                exit;
            }
            $svcFlashError = (string) ($r['message'] ?? 'Speichern fehlgeschlagen.');
            $maintTab = 'contracts';
            $_GET['tab'] = 'contracts';
            $_GET['new'] = '1';
        } elseif ($svcAction === 'update') {
            $id = (int) ($_POST['id'] ?? 0);
            $r = ServicevertraegeService::updateContract($id, $_POST, $uid);
            if (!empty($r['success'])) {
                header('Location: index.php?tab=contracts&edit=' . $id . '&success=' . urlencode((string) $r['message']));
                exit;
            }
            $svcFlashError = (string) ($r['message'] ?? 'Speichern fehlgeschlagen.');
            $maintTab = 'contracts';
            $_GET['tab'] = 'contracts';
            $_GET['edit'] = (string) $id;
        } elseif ($svcAction === 'done') {
            $id = (int) ($_POST['id'] ?? 0);
            $r = ServicevertraegeService::markDone($id, (string) ($_POST['event_date'] ?? ''), $uid);
            header('Location: index.php?tab=contracts&view=' . $id . '&success=' . urlencode((string) $r['message']));
            exit;
        } elseif ($svcAction === 'invoice') {
            $r = ServicevertraegeService::suggestInvoice((int) ($_POST['id'] ?? 0), $uid);
            if (!empty($r['url'])) {
                header('Location: ' . $r['url']);
                exit;
            }
            header('Location: index.php?tab=contracts&view=' . (int) ($_POST['id'] ?? 0) . '&success=' . urlencode((string) $r['message']));
            exit;
        }
    } catch (Throwable $e) {
        error_log('maintenance servicevertraege POST: ' . $e->getMessage());
        $svcFlashError = 'Aktion fehlgeschlagen. Bitte DB-Update 2.81.3 prüfen oder erneut versuchen.';
        $maintTab = 'contracts';
        $_GET['tab'] = 'contracts';
    }
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($pageHeading); ?> - CRM & ERP System</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
</head>
<body>
    <?php include __DIR__ . '/../../templates/header.php'; ?>
    <?php include __DIR__ . '/../../templates/navigation.php'; ?>

    <main class="main-content">
        <div class="page-header">
            <div>
                <h1><?php echo htmlspecialchars($pageHeading); ?></h1>
                <p class="text-muted" style="margin:0;font-size:0.95rem;"><?php echo htmlspecialchars($profileCfg['module_subtitle']); ?></p>
            </div>
            <div class="page-actions">
                <a href="equipment_form.php" class="btn btn-primary">+ <?php echo htmlspecialchars($profileCfg['item_label']); ?> erfassen</a>
                <a href="service_logs.php" class="btn btn-secondary">Wartungsprotokolle</a>
                <a href="equipment.php" class="btn btn-secondary"><?php echo htmlspecialchars($profileCfg['list_label'] ?? 'Objektliste'); ?></a>
                <a href="templates.php" class="btn btn-secondary">E-Mail-Vorlagen</a>
                <a href="reminders.php" class="btn btn-secondary">Erinnerungen</a>
                <?php if ($svcProActive): ?>
                    <a href="index.php?tab=contracts" class="btn btn-secondary<?php echo $maintTab === 'contracts' ? ' active' : ''; ?>">Serviceverträge</a>
                <?php else: ?>
                    <?php echo upgrade_module_pro_link('servicevertraege', 'Serviceverträge', ['from' => 'maintenance', 'class' => 'btn btn-secondary']); ?>
                <?php endif; ?>
            </div>
        </div>
        <div class="alert alert-info"><?php echo htmlspecialchars($profileCfg['legal_note']); ?></div>

        <?php if ($maintTab === 'contracts' && $svcProActive): ?>
            <?php include __DIR__ . '/includes/servicevertraege_panel.php'; ?>
        <?php else: ?>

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
                                    <th><?php echo htmlspecialchars($profileCfg['item_label'] ?? 'Objekt'); ?></th>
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
                                        <a href="service_form.php?reminder_id=<?php echo (int)$r['id']; ?>" class="btn btn-sm btn-secondary">Wartung</a>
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
                                    <th><?php echo htmlspecialchars($profileCfg['item_label'] ?? 'Objekt'); ?></th>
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
                                        <a href="service_form.php?reminder_id=<?php echo (int)$r['id']; ?>" class="btn btn-sm btn-secondary">Wartung</a>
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
                    <h3><?php echo htmlspecialchars(($profileCfg['item_label_plural'] ?? 'Objekte') . ' nach Typ'); ?></h3>
                    <a href="equipment.php" class="btn btn-sm btn-secondary">Alle <?php echo htmlspecialchars($profileCfg['item_label_plural'] ?? 'Objekte'); ?></a>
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

        <?php include __DIR__ . '/includes/servicevertraege_panel.php'; ?>
        <?php endif; ?>
    </main>

    <?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
