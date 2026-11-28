<?php
/**
 * Wartungsprotokolle – Historie
 */

require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/maintenance.class.php';

initDatabase();
Auth::requireLogin();

$profileCfg = MaintenanceManager::getProfileConfig();
$serviceTypes = $profileCfg['service_types'] ?? ['routine' => 'Regelwartung'];

$filters = [];
if (!empty($_GET['equipment_id'])) {
    $filters['equipment_id'] = (int) $_GET['equipment_id'];
}
if (!empty($_GET['customer_id'])) {
    $filters['customer_id'] = (int) $_GET['customer_id'];
}
if (!empty($_GET['service_type'])) {
    $filters['service_type'] = $_GET['service_type'];
}

$logs = MaintenanceManager::getServiceLogs($filters, 100, 0);
$equipment = !empty($filters['equipment_id']) ? MaintenanceManager::getEquipmentById($filters['equipment_id']) : null;
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Wartungsprotokolle - CRM & ERP</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
</head>
<body>
<?php include __DIR__ . '/../../templates/header.php'; ?>
<?php include __DIR__ . '/../../templates/navigation.php'; ?>

<main class="main-content">
    <div class="page-header">
        <div>
            <h1>Wartungsprotokolle</h1>
            <?php if ($equipment): ?>
                <p class="text-muted" style="margin:0;"><?php echo htmlspecialchars($equipment['name']); ?></p>
            <?php else: ?>
                <p class="text-muted" style="margin:0;">Dokumentierte Wartungen und Protokolle</p>
            <?php endif; ?>
        </div>
        <div class="page-actions">
            <?php if ($equipment): ?>
                <a href="service_form.php?equipment_id=<?php echo (int) $equipment['id']; ?>" class="btn btn-primary">+ Wartung durchführen</a>
            <?php endif; ?>
            <a href="index.php" class="btn btn-secondary">← Übersicht</a>
        </div>
    </div>

    <?php if (!empty($_GET['error'])): ?>
        <div class="alert alert-error"><?php echo htmlspecialchars($_GET['error']); ?></div>
    <?php endif; ?>

    <?php if (!empty($_GET['success'])): ?>
        <div class="alert alert-success"><?php echo htmlspecialchars($_GET['success']); ?></div>
    <?php endif; ?>

    <form method="get" class="filter-bar" style="margin-bottom:1rem;">
        <?php if (!empty($filters['equipment_id'])): ?>
            <input type="hidden" name="equipment_id" value="<?php echo (int) $filters['equipment_id']; ?>">
        <?php endif; ?>
        <?php if (!empty($filters['customer_id'])): ?>
            <input type="hidden" name="customer_id" value="<?php echo (int) $filters['customer_id']; ?>">
        <?php endif; ?>
        <label>Art</label>
        <select name="service_type" onchange="this.form.submit()">
            <option value="">Alle</option>
            <?php foreach ($serviceTypes as $key => $label): ?>
                <option value="<?php echo htmlspecialchars($key); ?>" <?php echo ($filters['service_type'] ?? '') === $key ? 'selected' : ''; ?>><?php echo htmlspecialchars($label); ?></option>
            <?php endforeach; ?>
        </select>
    </form>

    <?php if ($logs === []): ?>
        <p class="text-muted">Noch keine Wartungsprotokolle vorhanden.</p>
        <?php if ($equipment): ?>
            <a href="service_form.php?equipment_id=<?php echo (int) $equipment['id']; ?>" class="btn btn-primary">Erste Wartung protokollieren</a>
        <?php endif; ?>
    <?php else: ?>
        <div class="data-table-container">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Datum</th>
                        <th>Kunde</th>
                        <th><?php echo htmlspecialchars($profileCfg['item_label'] ?? 'Objekt'); ?></th>
                        <th>Art</th>
                        <th><?php echo ($profileCfg['key'] ?? '') === 'pool' ? 'Wasserwerte' : 'Details'; ?></th>
                        <th>Checkliste</th>
                        <th>Notizen</th>
                        <th class="text-right">Aktionen</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($logs as $log):
                        $cust = $log['company_name'] ?? trim(($log['first_name'] ?? '') . ' ' . ($log['last_name'] ?? ''));
                        $typeLabel = $serviceTypes[$log['service_type']] ?? $log['service_type'];
                        $checklist = json_decode((string) ($log['checklist_json'] ?? ''), true);
                        $checkCount = is_array($checklist) ? count($checklist) : 0;
                        $water = [];
                        if ($log['ph_value'] !== null && $log['ph_value'] !== '') {
                            $water[] = 'pH ' . $log['ph_value'];
                        }
                        if ($log['free_chlorine'] !== null && $log['free_chlorine'] !== '') {
                            $water[] = 'Cl ' . $log['free_chlorine'];
                        }
                    ?>
                    <tr>
                        <td><?php echo date('d.m.Y', strtotime($log['performed_at'])); ?></td>
                        <td><?php echo htmlspecialchars($cust); ?></td>
                        <td>
                            <strong><?php echo htmlspecialchars($log['equipment_name']); ?></strong><br>
                            <small class="text-muted"><?php echo htmlspecialchars($log['device_type']); ?></small>
                        </td>
                        <td><?php echo htmlspecialchars($typeLabel); ?></td>
                        <td><?php echo $water !== [] ? htmlspecialchars(implode(' · ', $water)) : '—'; ?></td>
                        <td><?php echo $checkCount > 0 ? (int) $checkCount . ' Punkte' : '—'; ?></td>
                        <td><?php echo !empty($log['notes']) ? htmlspecialchars(mb_strimwidth($log['notes'], 0, 80, '…')) : '—'; ?></td>
                        <td class="actions text-right">
                            <a href="service_pdf.php?id=<?php echo (int) $log['id']; ?>" class="btn btn-sm btn-info" target="_blank" title="PDF-Bericht">PDF</a>
                            <a href="service_form.php?id=<?php echo (int) $log['id']; ?>" class="<?php echo ui_action_btn_class('edit'); ?>" ><?php echo ui_action_btn('edit'); ?></a>
                            <a href="service_delete.php?id=<?php echo (int) $log['id']; ?>" class="<?php echo ui_action_btn_class('delete'); ?>" ><?php echo ui_action_btn('delete'); ?></a>
                        </td>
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
