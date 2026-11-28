<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/trockenlegung_bootstrap.php';
trockenlegung_bootstrap();

$id = (int) ($_GET['id'] ?? 0);
$device = $id ? TrockenlegungService::getDevice($id) : null;
if (!$device) {
    header('Location: devices.php?error=' . urlencode('Gerät nicht gefunden'));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'reading') {
    try {
        TrockenlegungService::addMeterReading([
            'device_id' => $id,
            'hour_meter' => $_POST['hour_meter'] ?? null,
            'energy_meter_kwh' => $_POST['energy_meter_kwh'] ?? null,
            'reading_at' => $_POST['reading_at'] ?? '',
            'notes' => $_POST['notes'] ?? '',
            'recorded_by' => trockenlegung_user_id(),
        ]);
        header('Location: device_view.php?id=' . $id . '&success=' . urlencode('Zählerstand erfasst'));
        exit;
    } catch (Throwable $e) {
        $flashError = $e->getMessage();
    }
}

$assignments = TrockenlegungService::getDeviceAssignments($id);
$readings = TrockenlegungService::getDeviceReadings($id);
$flashSuccess = trim((string) ($_GET['success'] ?? ''));
$pageTitle = $device['inventory_number'] . ' · ' . $device['name'];
$activeNav = 'devices';
include __DIR__ . '/includes/trockenlegung_layout_top.php';
?>

<div class="dry-toolbar">
    <div><?php echo TrockenlegungService::statusChip((string) $device['status']); ?></div>
    <div>
        <a href="device_form.php?id=<?php echo $id; ?>" class="btn btn-primary dry-btn">Bearbeiten</a>
        <a href="../sorglos24/label.php?id=<?php echo $id; ?>" class="btn btn-secondary" target="_blank">Etikett drucken</a>
        <a href="case_form.php" class="btn btn-secondary">Neuer Einsatz</a>
        <?php if (Auth::isAdmin()): ?>
            <a href="devices.php?delete_id=<?php echo $id; ?>" class="btn btn-danger" onclick="return confirm('Gerät wirklich löschen?');">Löschen</a>
        <?php endif; ?>
    </div>
</div>

<div class="dry-grid-2">
    <div class="dry-card">
        <h3>Spezifikation</h3>
        <table class="dry-kv">
            <tr><th>Inventar</th><td><?php echo dry_h($device['inventory_number']); ?></td></tr>
            <tr><th>Kategorie</th><td><?php echo dry_h(TrockenlegungService::CATEGORIES[$device['category']] ?? $device['category']); ?></td></tr>
            <tr><th>Marke / Type</th><td><?php echo dry_h(trim(($device['brand'] ?? '') . ' ' . ($device['type_model'] ?? '')) ?: '–'); ?></td></tr>
            <tr><th>Seriennummer</th><td><?php echo dry_h($device['serial_number'] ?: '–'); ?></td></tr>
            <tr><th>Baujahr</th><td><?php echo dry_h($device['year_of_manufacture'] ?: '–'); ?></td></tr>
            <tr><th>Verbrauch kW/h</th><td><?php echo $device['consumption_kwh_per_hour'] !== null ? dry_h(number_format((float) $device['consumption_kwh_per_hour'], 3, ',', '.')) : '–'; ?></td></tr>
            <tr><th>Leistung kW</th><td><?php echo $device['power_kw'] !== null ? dry_h(number_format((float) $device['power_kw'], 3, ',', '.')) : '–'; ?></td></tr>
            <tr><th>Entfeuchtung</th><td><?php echo $device['dehumidification_l_per_day'] !== null ? dry_h(number_format((float) $device['dehumidification_l_per_day'], 1, ',', '.') . ' l/24h') : '–'; ?></td></tr>
            <tr><th>Luftleistung</th><td><?php echo $device['air_flow_m3h'] !== null ? dry_h(number_format((float) $device['air_flow_m3h'], 0, ',', '.') . ' m³/h') : '–'; ?></td></tr>
            <tr><th>Spannung</th><td><?php echo dry_h($device['voltage'] ?: '–'); ?></td></tr>
            <tr><th>Lagerplatz</th><td><?php echo dry_h($device['warehouse_location'] ?: '–'); ?></td></tr>
            <tr><th>Tagessatz</th><td><?php echo $device['daily_rate'] !== null ? dry_h(number_format((float) $device['daily_rate'], 2, ',', '.') . ' €') : '–'; ?></td></tr>
        </table>
        <?php if (!empty($device['notes'])): ?>
            <p class="text-muted"><?php echo nl2br(dry_h($device['notes'])); ?></p>
        <?php endif; ?>
    </div>
    <div class="dry-card">
        <h3>Aktuelle Zählerstände</h3>
        <p><strong><?php echo dry_h(number_format((float) $device['hour_meter_current'], 1, ',', '.')); ?> h</strong>
            · <?php echo dry_h(number_format((float) $device['energy_meter_current'], 1, ',', '.')); ?> kWh</p>
        <form method="post" class="dry-inline-form">
            <input type="hidden" name="action" value="reading">
            <div class="form-group">
                <label>Datum / Uhrzeit</label>
                <input type="datetime-local" name="reading_at" value="<?php echo dry_h(date('Y-m-d\TH:i')); ?>">
            </div>
            <div class="form-group">
                <label>Betriebsstunden</label>
                <input type="text" name="hour_meter" value="<?php echo dry_h($device['hour_meter_current']); ?>">
            </div>
            <div class="form-group">
                <label>kWh</label>
                <input type="text" name="energy_meter_kwh" value="<?php echo dry_h($device['energy_meter_current']); ?>">
            </div>
            <div class="form-group">
                <label>Hinweis</label>
                <input type="text" name="notes" placeholder="optional">
            </div>
            <button type="submit" class="btn btn-primary dry-btn">Zählerstand speichern</button>
        </form>
        <table class="data-table">
            <thead><tr><th>Zeitpunkt</th><th>Stunden</th><th>kWh</th><th>Einsatz</th></tr></thead>
            <tbody>
            <?php if ($readings === []): ?>
                <tr><td colspan="4">Noch keine Ablesungen.</td></tr>
            <?php else: foreach ($readings as $r): ?>
                <tr>
                    <td><?php echo dry_h(TrockenlegungService::formatDateTime($r['reading_at'])); ?></td>
                    <td><?php echo $r['hour_meter'] !== null ? dry_h(number_format((float) $r['hour_meter'], 1, ',', '.')) : '–'; ?></td>
                    <td><?php echo $r['energy_meter_kwh'] !== null ? dry_h(number_format((float) $r['energy_meter_kwh'], 1, ',', '.')) : '–'; ?></td>
                    <td><?php echo dry_h($r['case_number'] ?? ''); ?></td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="dry-card">
    <h3>Einsatzhistorie (geplant · aktuell · gewesen)</h3>
    <table class="data-table">
        <thead><tr><th>Einsatz</th><th>Kunde / Projekt</th><th>Status</th><th>Zeitraum</th><th>Zähler Start/Ende</th></tr></thead>
        <tbody>
        <?php if ($assignments === []): ?>
            <tr><td colspan="5">Dieses Gerät war noch keinem Kunden zugeordnet.</td></tr>
        <?php else: foreach ($assignments as $a): ?>
            <tr>
                <td><a href="case_view.php?id=<?php echo (int) $a['case_id']; ?>"><?php echo dry_h($a['case_number']); ?></a><br><small><?php echo dry_h($a['title']); ?></small></td>
                <td>
                    <?php echo dry_h($a['customer_name']); ?>
                    <?php if (!empty($a['project_number'])): ?><br><small class="text-muted"><?php echo dry_h($a['project_number'] . ' · ' . $a['project_name']); ?></small><?php endif; ?>
                </td>
                <td><?php echo TrockenlegungService::statusChip((string) $a['assignment_status'], 'assign'); ?></td>
                <td>
                    <?php
                    $from = $a['deployed_at'] ?: $a['planned_from'];
                    $to = $a['returned_at'] ?: $a['planned_to'];
                    echo dry_h(TrockenlegungService::formatDateTime($from) . ' → ' . TrockenlegungService::formatDateTime($to));
                    ?>
                </td>
                <td>
                    <?php echo $a['hour_meter_start'] !== null ? dry_h(number_format((float) $a['hour_meter_start'], 1, ',', '.')) : '–'; ?>
                    /
                    <?php echo $a['hour_meter_end'] !== null ? dry_h(number_format((float) $a['hour_meter_end'], 1, ',', '.')) : '–'; ?> h
                </td>
            </tr>
        <?php endforeach; endif; ?>
        </tbody>
    </table>
</div>

<?php include __DIR__ . '/includes/trockenlegung_layout_bottom.php'; ?>
