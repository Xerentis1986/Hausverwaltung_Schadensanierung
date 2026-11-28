<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/trockenlegung_bootstrap.php';
trockenlegung_bootstrap();

if (!empty($_GET['delete_id']) && Auth::isAdmin()) {
    try {
        TrockenlegungService::deleteDevice((int) $_GET['delete_id']);
        header('Location: devices.php?success=' . urlencode('Gerät gelöscht'));
        exit;
    } catch (Throwable $e) {
        header('Location: devices.php?error=' . urlencode($e->getMessage()));
        exit;
    }
}

$filters = [
    'search' => trim((string) ($_GET['search'] ?? '')),
    'category' => trim((string) ($_GET['category'] ?? '')),
    'status' => trim((string) ($_GET['status'] ?? '')),
];
$devices = TrockenlegungService::getDevices($filters, 300, 0);
$flashSuccess = trim((string) ($_GET['success'] ?? ''));
$flashError = trim((string) ($_GET['error'] ?? ''));
$pageTitle = 'Trockenlegungsgeräte';
$activeNav = 'devices';
include __DIR__ . '/includes/trockenlegung_layout_top.php';
?>

<div class="dry-toolbar">
    <form method="get" class="dry-filters">
        <input type="search" name="search" value="<?php echo dry_h($filters['search']); ?>" placeholder="Inventar, Marke, Type, Serie…">
        <select name="category">
            <option value="">Alle Kategorien</option>
            <?php foreach (TrockenlegungService::CATEGORIES as $k => $lab): ?>
                <option value="<?php echo dry_h($k); ?>" <?php echo $filters['category'] === $k ? 'selected' : ''; ?>><?php echo dry_h($lab); ?></option>
            <?php endforeach; ?>
        </select>
        <select name="status">
            <option value="">Alle Status</option>
            <?php foreach (TrockenlegungService::DEVICE_STATUSES as $k => $lab): ?>
                <option value="<?php echo dry_h($k); ?>" <?php echo $filters['status'] === $k ? 'selected' : ''; ?>><?php echo dry_h($lab); ?></option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="btn btn-secondary">Filtern</button>
        <a href="devices.php" class="btn btn-link">Zurücksetzen</a>
    </form>
    <a href="device_form.php" class="btn btn-primary dry-btn">+ Gerät anlegen</a>
</div>

<div class="dry-card">
    <table class="data-table">
        <thead>
            <tr>
                <th>Inventar</th>
                <th>Bezeichnung</th>
                <th>Marke / Type</th>
                <th>Leistung</th>
                <th>Zählerstand</th>
                <th>Status / Einsatz</th>
                <th></th>
            </tr>
        </thead>
        <tbody>
        <?php if ($devices === []): ?>
            <tr><td colspan="7" class="text-center">Noch keine Geräte. Legen Sie das erste Trockenlegungsgerät an.</td></tr>
        <?php else: ?>
            <?php foreach ($devices as $d): ?>
                <tr>
                    <td><a href="device_view.php?id=<?php echo (int) $d['id']; ?>"><strong><?php echo dry_h($d['inventory_number']); ?></strong></a></td>
                    <td><?php echo dry_h($d['name']); ?><br><small class="text-muted"><?php echo dry_h(TrockenlegungService::CATEGORIES[$d['category']] ?? $d['category']); ?></small></td>
                    <td><?php echo dry_h(trim(($d['brand'] ?? '') . ' ' . ($d['type_model'] ?? ''))); ?><?php if (!empty($d['serial_number'])): ?><br><small class="text-muted">SN <?php echo dry_h($d['serial_number']); ?></small><?php endif; ?></td>
                    <td>
                        <?php if ($d['consumption_kwh_per_hour'] !== null || $d['power_kw'] !== null): ?>
                            <?php echo dry_h(number_format((float) ($d['consumption_kwh_per_hour'] ?? $d['power_kw']), 3, ',', '.')); ?> kW/h
                        <?php else: ?>–<?php endif; ?>
                        <?php if ($d['dehumidification_l_per_day'] !== null): ?>
                            <br><small><?php echo dry_h(number_format((float) $d['dehumidification_l_per_day'], 1, ',', '.')); ?> l/24h</small>
                        <?php endif; ?>
                    </td>
                    <td><?php echo dry_h(number_format((float) $d['hour_meter_current'], 1, ',', '.')); ?> h<br><small><?php echo dry_h(number_format((float) $d['energy_meter_current'], 1, ',', '.')); ?> kWh</small></td>
                    <td>
                        <?php echo TrockenlegungService::statusChip((string) $d['status']); ?>
                        <?php if (!empty($d['current_case_id'])): ?>
                            <br><small><a href="case_view.php?id=<?php echo (int) $d['current_case_id']; ?>"><?php echo dry_h($d['current_customer'] . ' · ' . $d['current_case_number']); ?></a></small>
                        <?php endif; ?>
                    </td>
                    <td class="text-right">
                        <a class="btn btn-sm btn-secondary" href="device_view.php?id=<?php echo (int) $d['id']; ?>">Details</a>
                        <a class="btn btn-sm btn-secondary" href="device_form.php?id=<?php echo (int) $d['id']; ?>">Bearbeiten</a>
                        <a class="btn btn-sm btn-secondary" href="../sorglos24/label.php?id=<?php echo (int) $d['id']; ?>" target="_blank">Etikett</a>
                    </td>
                </tr>
            <?php endforeach; ?>
        <?php endif; ?>
        </tbody>
    </table>
</div>

<?php include __DIR__ . '/includes/trockenlegung_layout_bottom.php'; ?>
