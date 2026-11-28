<?php
/**
 * Wartungserinnerungen (intern: Team erinnert Kunden zu kontaktieren)
 */

require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/maintenance.class.php';

initDatabase();
Auth::requireLogin();
$profileCfg = MaintenanceManager::getProfileConfig();

if (isset($_GET['action'], $_GET['id'])) {
    $id = (int)$_GET['id'];
    switch ($_GET['action']) {
        case 'send_email':
            $result = MaintenanceManager::sendReminderEmail($id);
            header('Location: reminders.php?' . ($result['success'] ? 'success=' . urlencode($result['message']) : 'error=' . urlencode($result['message'])));
            exit;
        case 'skip':
            MaintenanceManager::skipReminder($id);
            header('Location: reminders.php?success=' . urlencode('Erinnerung übersprungen'));
            exit;
        case 'complete':
            MaintenanceManager::completeReminder($id);
            header('Location: reminders.php?success=' . urlencode('Als erledigt markiert'));
            exit;
    }
}

$filter = $_GET['filter'] ?? 'all';
$filters = [];
if ($filter === 'overdue') {
    $filters['status'] = 'pending';
} elseif ($filter === 'today') {
    $filters['from_date'] = date('Y-m-d');
    $filters['to_date'] = date('Y-m-d');
} elseif ($filter === 'week') {
    $filters['from_date'] = date('Y-m-d');
    $filters['to_date'] = date('Y-m-d', strtotime('+7 days'));
}
if (!empty($_GET['equipment_id'])) {
    $filters['equipment_id'] = (int)$_GET['equipment_id'];
}
if (!empty($_GET['customer_id'])) {
    $filters['customer_id'] = (int)$_GET['customer_id'];
}

$tabExtra = [];
if (!empty($_GET['equipment_id'])) {
    $tabExtra['equipment_id'] = (int)$_GET['equipment_id'];
}
if (!empty($_GET['customer_id'])) {
    $tabExtra['customer_id'] = (int)$_GET['customer_id'];
}
$tabUrl = static function ($f) use ($tabExtra) {
    $q = array_merge($tabExtra, ['filter' => $f]);
    return 'reminders.php?' . http_build_query($q);
};

$reminders = MaintenanceManager::getPendingReminders($filters);
$overdueRows = array_filter($reminders, static function ($r) {
    return ($r['status'] ?? '') === 'pending' && intval($r['days_overdue'] ?? 0) < 0;
});
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Wartungserinnerungen - CRM & ERP System</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
</head>
<body>
    <?php include __DIR__ . '/../../templates/header.php'; ?>
    <?php include __DIR__ . '/../../templates/navigation.php'; ?>

    <main class="main-content">
        <div class="page-header">
            <div>
                <h1>Wartungserinnerungen</h1>
                <p class="text-muted" style="margin:0;font-size:0.95rem;"><?php echo htmlspecialchars($profileCfg['module_subtitle']); ?></p>
            </div>
            <div class="page-actions">
                <a href="index.php" class="btn btn-secondary">← Übersicht</a>
                <a href="equipment.php" class="btn btn-secondary"><?php echo htmlspecialchars($profileCfg['item_label_plural'] ?? 'Objekte'); ?></a>
            </div>
        </div>
        <div class="alert alert-info"><?php echo htmlspecialchars($profileCfg['legal_note']); ?></div>

        <?php if (!empty($_GET['success'])): ?>
            <div class="alert alert-success"><?php echo htmlspecialchars($_GET['success']); ?></div>
        <?php endif; ?>
        <?php if (!empty($_GET['error'])): ?>
            <div class="alert alert-error"><?php echo htmlspecialchars($_GET['error']); ?></div>
        <?php endif; ?>

        <div class="filter-bar">
            <div class="maintenance-tab-row">
                <a href="<?php echo htmlspecialchars($tabUrl('all')); ?>" class="btn btn-sm <?php echo $filter === 'all' ? 'btn-primary' : 'btn-secondary'; ?>">Alle</a>
                <a href="<?php echo htmlspecialchars($tabUrl('overdue')); ?>" class="btn btn-sm <?php echo $filter === 'overdue' ? 'btn-primary' : 'btn-secondary'; ?>">Überfällig (<?php echo count($overdueRows); ?>)</a>
                <a href="<?php echo htmlspecialchars($tabUrl('today')); ?>" class="btn btn-sm <?php echo $filter === 'today' ? 'btn-primary' : 'btn-secondary'; ?>">Heute</a>
                <a href="<?php echo htmlspecialchars($tabUrl('week')); ?>" class="btn btn-sm <?php echo $filter === 'week' ? 'btn-primary' : 'btn-secondary'; ?>">Diese Woche</a>
            </div>
        </div>

        <div class="data-table-container">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Status</th>
                        <th>Erinnerung ab</th>
                        <th>Kunde</th>
                        <th><?php echo htmlspecialchars($profileCfg['item_label'] ?? 'Objekt'); ?></th>
                        <th>Kontakt</th>
                        <th>Geplant</th>
                        <th class="text-right">Aktionen</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($reminders)): ?>
                        <tr><td colspan="7" class="text-center">Keine Erinnerungen.</td></tr>
                    <?php else: ?>
                        <?php foreach ($reminders as $r):
                            $customerName = $r['company_name'] ?? trim(($r['first_name'] ?? '') . ' ' . ($r['last_name'] ?? ''));
                            $isOverdue = ($r['status'] ?? '') === 'pending' && intval($r['days_overdue'] ?? 0) < 0;
                            $planned = ($r['contact_method'] ?? '') === 'phone' ? 'Anruf' : (($r['contact_method'] ?? '') === 'both' ? 'E-Mail / Anruf' : 'E-Mail');
                        ?>
                        <tr>
                            <td>
                                <?php if ($r['status'] === 'sent'): ?>
                                    <span class="status-badge">E-Mail gesendet</span>
                                <?php elseif ($r['status'] === 'completed'): ?>
                                    <span class="status-badge">Erledigt</span>
                                <?php elseif ($isOverdue): ?>
                                    <span class="summary-chip-red">Überfällig</span>
                                <?php else: ?>
                                    <span class="status-badge">Ausstehend</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php echo date('d.m.Y', strtotime($r['scheduled_date'])); ?><br>
                                <?php if ($isOverdue): ?>
                                    <small class="text-muted"><?php echo abs((int)$r['days_overdue']); ?> Tage überfällig</small>
                                <?php elseif ((int)$r['days_overdue'] === 0): ?>
                                    <small class="text-muted">Heute</small>
                                <?php else: ?>
                                    <small class="text-muted">in <?php echo (int)$r['days_overdue']; ?> Tagen</small>
                                <?php endif; ?>
                            </td>
                            <td><strong><?php echo htmlspecialchars($customerName); ?></strong><br><small class="text-muted"><?php echo htmlspecialchars($r['email'] ?? ''); ?></small></td>
                            <td><?php echo htmlspecialchars($r['equipment_name']); ?><br><small class="text-muted"><?php echo htmlspecialchars($r['device_type']); ?></small></td>
                            <td>
                                <?php if (!empty($r['email'])): ?><small class="text-muted">E-Mail: <?php echo htmlspecialchars($r['email']); ?></small><br><?php endif; ?>
                                <?php if (!empty($r['phone'])): ?><small class="text-muted">Tel.: <?php echo htmlspecialchars($r['phone']); ?></small><?php endif; ?>
                            </td>
                            <td><small class="text-muted"><?php echo htmlspecialchars($planned); ?></small></td>
                            <td class="actions text-right">
                                <?php if ($r['status'] === 'pending'): ?>
                                    <a href="send_email.php?id=<?php echo (int)$r['id']; ?>" class="btn btn-sm btn-primary">E-Mail</a>
                                    <a href="call_customer.php?id=<?php echo (int)$r['id']; ?>" class="btn btn-sm btn-secondary">Anruf</a>
                                    <a href="service_form.php?reminder_id=<?php echo (int)$r['id']; ?>" class="btn btn-sm btn-secondary">Wartung</a>
                                    <a href="reminders.php?action=skip&id=<?php echo (int)$r['id']; ?>" class="btn btn-sm btn-secondary" onclick="return confirm('Überspringen?');">Überspringen</a>
                                <?php elseif ($r['status'] === 'sent'): ?>
                                    <a href="service_form.php?reminder_id=<?php echo (int)$r['id']; ?>" class="btn btn-sm btn-primary">Wartung protokollieren</a>
                                    <a href="reminders.php?action=complete&id=<?php echo (int)$r['id']; ?>" class="btn btn-sm btn-secondary">Erledigt</a>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </main>

    <?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
