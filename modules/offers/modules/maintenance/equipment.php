<?php
/**
 * Installierte Anlagen (Geräte)
 */

require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/maintenance.class.php';

initDatabase();
Auth::requireLogin();
$profileCfg = MaintenanceManager::getProfileConfig();

if (!empty($_GET['delete_id']) && Auth::isAdmin()) {
    MaintenanceManager::deleteEquipment((int)$_GET['delete_id']);
    header('Location: equipment.php?success=' . urlencode('Anlage gelöscht'));
    exit;
}

$filters = [
    'search' => $_GET['search'] ?? '',
    'device_type' => $_GET['device_type'] ?? '',
    'status' => $_GET['status'] ?? '',
];
if (!empty($_GET['customer_id'])) {
    $filters['customer_id'] = (int)$_GET['customer_id'];
}

$page = max(1, (int)($_GET['page'] ?? 1));
$limit = 40;
$offset = ($page - 1) * $limit;

$equipment = MaintenanceManager::getAllEquipment($filters, $limit, $offset);
$deviceTypes = MaintenanceManager::getDeviceTypes();
$isTileStoneProfile = (($profileCfg['key'] ?? 'installer') === 'tile_stone');
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Installierte Anlagen - CRM & ERP System</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
</head>
<body>
    <?php include __DIR__ . '/../../templates/header.php'; ?>
    <?php include __DIR__ . '/../../templates/navigation.php'; ?>

    <main class="main-content">
        <div class="page-header">
            <div>
                <h1><?php echo htmlspecialchars($profileCfg['equipment_title']); ?></h1>
                <p class="text-muted" style="margin:0;font-size:0.95rem;"><?php echo htmlspecialchars($profileCfg['equipment_subtitle']); ?></p>
            </div>
            <div class="page-actions">
                <a href="equipment_form.php<?php echo !empty($filters['customer_id']) ? '?customer_id=' . (int)$filters['customer_id'] : ''; ?>" class="btn btn-primary">+ <?php echo htmlspecialchars($profileCfg['item_label']); ?> erfassen</a>
                <a href="index.php" class="btn btn-secondary">← Wartungsübersicht</a>
            </div>
        </div>

        <?php if (!empty($_GET['success'])): ?>
            <div class="alert alert-success"><?php echo htmlspecialchars($_GET['success']); ?></div>
        <?php endif; ?>
        <?php if (!empty($_GET['error'])): ?>
            <div class="alert alert-error"><?php echo htmlspecialchars($_GET['error']); ?></div>
        <?php endif; ?>

        <div class="filter-bar">
            <form method="get" action="">
                <?php if (!empty($filters['customer_id'])): ?>
                    <input type="hidden" name="customer_id" value="<?php echo (int)$filters['customer_id']; ?>">
                <?php endif; ?>
                <div class="filter-group">
                    <input type="text" name="search" placeholder="Suchen…" value="<?php echo htmlspecialchars($filters['search']); ?>">
                </div>
                <div class="filter-group">
                    <select name="device_type">
                        <option value="">Alle Typen</option>
                        <?php foreach ($deviceTypes as $dt): ?>
                            <option value="<?php echo htmlspecialchars($dt['device_type']); ?>" <?php echo $filters['device_type'] === $dt['device_type'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($dt['device_type']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="filter-group">
                    <select name="status">
                        <option value="" <?php echo $filters['status'] === '' ? 'selected' : ''; ?>>Alle Status</option>
                        <option value="active" <?php echo $filters['status'] === 'active' ? 'selected' : ''; ?>>Aktiv</option>
                        <option value="inactive" <?php echo $filters['status'] === 'inactive' ? 'selected' : ''; ?>>Inaktiv</option>
                    </select>
                </div>
                <button type="submit" class="btn btn-secondary">Filtern</button>
                <a href="equipment.php" class="btn btn-link">Zurücksetzen</a>
            </form>
        </div>

        <div class="data-table-container">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Anlage</th>
                        <th>Typ</th>
                        <th>Kunde</th>
                        <th>Installiert</th>
                        <th>Nächste Wartung</th>
                        <th>Status</th>
                        <th class="text-right">Aktionen</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($equipment)): ?>
                        <tr><td colspan="7" class="text-center">Keine Einträge.</td></tr>
                    <?php else: ?>
                        <?php foreach ($equipment as $eq):
                            $customerName = $eq['company_name'] ?? trim(($eq['first_name'] ?? '') . ' ' . ($eq['last_name'] ?? ''));
                            $daysUntil = $eq['days_until_maintenance'];
                            $isOverdue = $daysUntil !== null && (int)$daysUntil < 0;
                        ?>
                        <tr>
                            <td>
                                <strong><?php echo htmlspecialchars($eq['name']); ?></strong>
                                <?php if (!$isTileStoneProfile): ?>
                                    <br><small class="text-muted"><?php echo htmlspecialchars($eq['model'] ?? ''); ?></small>
                                <?php endif; ?>
                            </td>
                            <td><?php echo htmlspecialchars($eq['device_type']); ?></td>
                            <td><?php echo htmlspecialchars($customerName); ?><br><small class="text-muted"><?php echo htmlspecialchars($eq['location'] ?? ''); ?></small></td>
                            <td><?php echo !empty($eq['installation_date']) ? date('d.m.Y', strtotime($eq['installation_date'])) : '-'; ?></td>
                            <td>
                                <?php if (!empty($eq['next_maintenance_date'])): ?>
                                    <?php if ($isOverdue): ?>
                                        <span class="summary-chip-red"><?php echo date('d.m.Y', strtotime($eq['next_maintenance_date'])); ?> (<?php echo abs((int)$daysUntil); ?> T.)</span>
                                    <?php elseif ((int)$daysUntil <= 14): ?>
                                        <span class="summary-chip-yellow"><?php echo date('d.m.Y', strtotime($eq['next_maintenance_date'])); ?></span>
                                    <?php else: ?>
                                        <span class="summary-chip-green"><?php echo date('d.m.Y', strtotime($eq['next_maintenance_date'])); ?></span>
                                    <?php endif; ?>
                                <?php else: ?>-<?php endif; ?>
                            </td>
                            <td><span class="status-badge"><?php echo htmlspecialchars($eq['status']); ?></span></td>
                            <td class="actions text-right">
                                <a href="equipment_form.php?id=<?php echo (int)$eq['id']; ?>" class="btn btn-sm btn-secondary">Bearbeiten</a>
                                <a href="reminders.php?equipment_id=<?php echo (int)$eq['id']; ?>" class="btn btn-sm btn-secondary">Erinnerungen</a>
                                <?php if (Auth::isAdmin()): ?>
                                    <a href="equipment.php?delete_id=<?php echo (int)$eq['id']; ?>" class="btn btn-sm btn-danger" onclick="return confirm('Anlage wirklich löschen?');">Löschen</a>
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
