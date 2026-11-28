<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/trockenlegung_bootstrap.php';
trockenlegung_bootstrap();

$id = (int) ($_GET['id'] ?? 0);
$case = $id ? TrockenlegungService::getCase($id) : null;
if (!$case) {
    header('Location: cases.php?error=' . urlencode('Einsatz nicht gefunden'));
    exit;
}

$flashError = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');
    try {
        if ($action === 'assign') {
            TrockenlegungService::assignDevice([
                'case_id' => $id,
                'device_id' => (int) ($_POST['device_id'] ?? 0),
                'assignment_status' => $_POST['assignment_status'] ?? 'planned',
                'planned_from' => $_POST['planned_from'] ?? null,
                'planned_to' => $_POST['planned_to'] ?? null,
                'room_location' => $_POST['room_location'] ?? null,
                'recorded_by' => trockenlegung_user_id(),
            ]);
            header('Location: case_view.php?id=' . $id . '&success=' . urlencode('Gerät zugeordnet'));
            exit;
        }
        if ($action === 'start_device') {
            TrockenlegungService::startAssignment((int) ($_POST['assignment_id'] ?? 0), trockenlegung_user_id());
            header('Location: case_view.php?id=' . $id . '&success=' . urlencode('Gerät aufgestellt'));
            exit;
        }
        if ($action === 'return_device') {
            TrockenlegungService::returnAssignment(
                (int) ($_POST['assignment_id'] ?? 0),
                trockenlegung_user_id(),
                $_POST['hour_meter_end'] ?? null,
                $_POST['energy_meter_end'] ?? null
            );
            header('Location: case_view.php?id=' . $id . '&success=' . urlencode('Gerät abgebaut'));
            exit;
        }
        if ($action === 'cancel_device') {
            TrockenlegungService::cancelAssignment((int) ($_POST['assignment_id'] ?? 0));
            header('Location: case_view.php?id=' . $id . '&success=' . urlencode('Zuordnung storniert'));
            exit;
        }
        if ($action === 'start_case') {
            TrockenlegungService::startCase($id);
            header('Location: case_view.php?id=' . $id . '&success=' . urlencode('Einsatz gestartet'));
            exit;
        }
        if ($action === 'complete_case') {
            TrockenlegungService::completeCase($id, (string) ($_POST['drying_result'] ?? 'dried'), $_POST['result_notes'] ?? null);
            header('Location: case_view.php?id=' . $id . '&success=' . urlencode('Einsatz abgeschlossen'));
            exit;
        }
        if ($action === 'point') {
            TrockenlegungService::addMeasurementPoint([
                'case_id' => $id,
                'name' => $_POST['name'] ?? '',
                'material' => $_POST['material'] ?? '',
                'is_reference' => !empty($_POST['is_reference']),
                'location_note' => $_POST['location_note'] ?? '',
            ]);
            header('Location: case_view.php?id=' . $id . '&success=' . urlencode('Messstelle angelegt'));
            exit;
        }
        if ($action === 'measure') {
            TrockenlegungService::addMeasurement([
                'case_id' => $id,
                'measurement_point_id' => $_POST['measurement_point_id'] ?? null,
                'measured_at' => $_POST['measured_at'] ?? '',
                'material_moisture' => $_POST['material_moisture'] ?? null,
                'moisture_unit' => $_POST['moisture_unit'] ?? 'digits',
                'air_humidity_rh' => $_POST['air_humidity_rh'] ?? null,
                'air_temp_c' => $_POST['air_temp_c'] ?? null,
                'technician_id' => trockenlegung_user_id(),
                'notes' => $_POST['notes'] ?? '',
            ]);
            header('Location: case_view.php?id=' . $id . '&success=' . urlencode('Messung erfasst'));
            exit;
        }
    } catch (Throwable $e) {
        $flashError = $e->getMessage();
    }
}

$case = TrockenlegungService::getCase($id);
$assignments = TrockenlegungService::getCaseDevices($id);
$points = TrockenlegungService::getMeasurementPoints($id);
$measurements = TrockenlegungService::getMeasurements($id);
$energy = TrockenlegungService::calculateEnergy($case);
$available = TrockenlegungService::getAvailableDevices();
$flashSuccess = trim((string) ($_GET['success'] ?? ''));
$pageTitle = $case['case_number'] . ' · ' . $case['title'];
$activeNav = 'cases';
include __DIR__ . '/includes/trockenlegung_layout_top.php';

$objectAddr = trim(($case['object_street'] ?? '') . ', ' . ($case['object_zip'] ?? '') . ' ' . ($case['object_city'] ?? ''), ' ,');
?>

<div class="dry-toolbar">
    <div><?php echo TrockenlegungService::statusChip((string) $case['status'], 'case'); ?> <?php echo TrockenlegungService::statusChip((string) $case['drying_result'], 'case'); ?></div>
    <div>
        <?php if ($case['status'] === 'planned'): ?>
            <form method="post" style="display:inline;"><input type="hidden" name="action" value="start_case"><button class="btn btn-primary dry-btn" type="submit">Einsatz starten</button></form>
        <?php endif; ?>
        <?php if (in_array($case['status'], ['planned', 'active'], true)): ?>
            <form method="post" style="display:inline;" onsubmit="return confirm('Einsatz abschließen und aktive Geräte zurückbuchen?');">
                <input type="hidden" name="action" value="complete_case">
                <input type="hidden" name="drying_result" value="dried">
                <button class="btn btn-secondary" type="submit">Abschließen</button>
            </form>
        <?php endif; ?>
        <a class="btn btn-primary dry-btn" href="insurance_pdf.php?id=<?php echo $id; ?>" target="_blank">Versicherungsbericht</a>
        <a class="btn btn-secondary" href="case_form.php?id=<?php echo $id; ?>">Bearbeiten</a>
    </div>
</div>

<div class="dry-grid-2">
    <div class="dry-card">
        <h3>Kunde &amp; Objekt</h3>
        <table class="dry-kv">
            <tr><th>Kunde</th><td><a href="../customers/view.php?id=<?php echo (int) $case['customer_id']; ?>&amp;tab=drying"><?php echo dry_h(TrockenlegungService::customerLabel($case)); ?></a></td></tr>
            <tr><th>Kunden-Nr.</th><td><?php echo dry_h($case['customer_number'] ?? ''); ?></td></tr>
            <?php if (!empty($case['project_id'])): ?>
            <tr><th>Projekt</th><td><a href="../projects/view.php?id=<?php echo (int) $case['project_id']; ?>&amp;tab=drying"><?php echo dry_h($case['project_number'] . ' · ' . $case['project_name']); ?></a></td></tr>
            <?php endif; ?>
            <tr><th>Objekt</th><td><?php echo dry_h($objectAddr ?: ($case['project_address'] ?? $case['street'] . ', ' . $case['zip_code'] . ' ' . $case['city'])); ?></td></tr>
            <tr><th>Räume</th><td><?php echo nl2br(dry_h($case['room_description'] ?: '–')); ?></td></tr>
            <tr><th>Fläche</th><td><?php echo $case['area_m2'] !== null ? dry_h(number_format((float) $case['area_m2'], 1, ',', '.') . ' m²') : '–'; ?></td></tr>
            <tr><th>Schaden</th><td><?php echo dry_h(TrockenlegungService::DAMAGE_CAUSES[$case['damage_cause']] ?? ($case['damage_cause'] ?: '–')); ?> · <?php echo dry_h(TrockenlegungService::formatDate($case['damage_date'])); ?></td></tr>
        </table>
    </div>
    <div class="dry-card">
        <h3>Versicherung &amp; Belege</h3>
        <table class="dry-kv">
            <tr><th>Versicherer</th><td><?php echo dry_h($case['insurance_company'] ?: '–'); ?></td></tr>
            <tr><th>Police</th><td><?php echo dry_h($case['insurance_policy_number'] ?: '–'); ?></td></tr>
            <tr><th>Schaden-Nr.</th><td><?php echo dry_h($case['insurance_claim_number'] ?: '–'); ?></td></tr>
            <tr><th>Sachbearbeiter</th><td><?php echo dry_h($case['insurance_contact'] ?: '–'); ?></td></tr>
            <tr><th>Angebot</th><td><?php if (!empty($case['offer_id'])): ?><a href="../offers/view.php?id=<?php echo (int) $case['offer_id']; ?>"><?php echo dry_h($case['offer_number']); ?></a><?php else: ?>–<?php endif; ?></td></tr>
            <tr><th>Auftrag</th><td><?php if (!empty($case['order_id'])): ?><a href="../orders/view.php?id=<?php echo (int) $case['order_id']; ?>"><?php echo dry_h($case['order_number']); ?></a><?php else: ?>–<?php endif; ?></td></tr>
            <tr><th>Rechnung</th><td><?php if (!empty($case['invoice_id'])): ?><a href="../invoices/view.php?id=<?php echo (int) $case['invoice_id']; ?>"><?php echo dry_h($case['invoice_number']); ?></a><?php else: ?>–<?php endif; ?></td></tr>
            <tr><th>Strompreis</th><td><?php echo $case['electricity_rate_per_kwh'] !== null ? dry_h(number_format((float) $case['electricity_rate_per_kwh'], 4, ',', '.') . ' €/kWh') : '–'; ?></td></tr>
        </table>
    </div>
</div>

<div class="dry-card">
    <h3>Geräte (geplant / im Einsatz / gewesen)</h3>
    <?php if ($case['status'] !== 'completed' && $case['status'] !== 'cancelled'): ?>
    <form method="post" class="dry-inline-form">
        <input type="hidden" name="action" value="assign">
        <div class="form-group">
            <label>Gerät</label>
            <select name="device_id" required>
                <option value="">– verfügbar –</option>
                <?php foreach ($available as $d): ?>
                    <option value="<?php echo (int) $d['id']; ?>"><?php echo dry_h($d['inventory_number'] . ' · ' . $d['name']); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group">
            <label>Zuordnung</label>
            <select name="assignment_status">
                <option value="planned">Geplant</option>
                <option value="active">Sofort aufstellen</option>
            </select>
        </div>
        <div class="form-group">
            <label>Von</label>
            <input type="date" name="planned_from" value="<?php echo dry_h($case['planned_start'] ?: date('Y-m-d')); ?>">
        </div>
        <div class="form-group">
            <label>Bis</label>
            <input type="date" name="planned_to" value="<?php echo dry_h((string) ($case['planned_end'] ?? '')); ?>">
        </div>
        <div class="form-group">
            <label>Raum / Position</label>
            <input type="text" name="room_location" placeholder="z. B. Keller links">
        </div>
        <button type="submit" class="btn btn-primary dry-btn">Gerät zuordnen</button>
    </form>
    <?php endif; ?>

    <table class="data-table">
        <thead><tr><th>Gerät</th><th>Status</th><th>Position</th><th>Zeitraum</th><th>Zähler</th><th>Verbrauch</th><th></th></tr></thead>
        <tbody>
        <?php if ($assignments === []): ?>
            <tr><td colspan="7">Noch keine Geräte zugeordnet.</td></tr>
        <?php else: foreach ($energy['devices'] as $en): $a = $en['row']; ?>
            <tr>
                <td>
                    <a href="device_view.php?id=<?php echo (int) $a['device_id']; ?>"><strong><?php echo dry_h($a['inventory_number']); ?></strong></a>
                    <br><?php echo dry_h($a['name']); ?>
                    <br><small class="text-muted"><?php echo dry_h(trim(($a['brand'] ?? '') . ' ' . ($a['type_model'] ?? ''))); ?></small>
                </td>
                <td><?php echo TrockenlegungService::statusChip((string) $a['assignment_status'], 'assign'); ?></td>
                <td><?php echo dry_h($a['room_location'] ?: '–'); ?></td>
                <td><?php echo dry_h(TrockenlegungService::formatDateTime($a['deployed_at'] ?: $a['planned_from']) . ' → ' . TrockenlegungService::formatDateTime($a['returned_at'] ?: $a['planned_to'])); ?></td>
                <td>
                    <?php echo $a['hour_meter_start'] !== null ? dry_h(number_format((float) $a['hour_meter_start'], 1, ',', '.')) : '–'; ?>
                    →
                    <?php echo $a['hour_meter_end'] !== null ? dry_h(number_format((float) $a['hour_meter_end'], 1, ',', '.')) : '…'; ?> h
                    <br><small>
                    <?php echo $a['energy_meter_start'] !== null ? dry_h(number_format((float) $a['energy_meter_start'], 1, ',', '.')) : '–'; ?>
                    →
                    <?php echo $a['energy_meter_end'] !== null ? dry_h(number_format((float) $a['energy_meter_end'], 1, ',', '.')) : '…'; ?> kWh
                    </small>
                </td>
                <td>
                    <?php echo dry_h(number_format((float) $en['hours'], 1, ',', '.')); ?> h
                    <?php if (!empty($en['kw'])): ?>
                        · <?php echo dry_h(number_format((float) $en['kw'], 2, ',', '.')); ?> kW
                    <?php endif; ?>
                    <br><small><?php echo dry_h(number_format((float) $en['kwh'], 1, ',', '.')); ?> kWh (<?php echo dry_h($en['method']); ?>)</small>
                </td>
                <td>
                    <?php if ($a['assignment_status'] === 'planned'): ?>
                        <form method="post" style="display:inline;"><input type="hidden" name="action" value="start_device"><input type="hidden" name="assignment_id" value="<?php echo (int) $a['id']; ?>"><button class="btn btn-sm btn-primary dry-btn" type="submit">Aufstellen</button></form>
                        <form method="post" style="display:inline;"><input type="hidden" name="action" value="cancel_device"><input type="hidden" name="assignment_id" value="<?php echo (int) $a['id']; ?>"><button class="btn btn-sm btn-secondary" type="submit">Storno</button></form>
                    <?php elseif ($a['assignment_status'] === 'active'): ?>
                        <?php
                        $hourSuggest = $a['hour_meter_start'] !== null
                            ? (float) $a['hour_meter_start'] + (float) $en['hours']
                            : (float) ($a['hour_meter_current'] ?? 0);
                        $kwhSuggest = $a['energy_meter_start'] !== null
                            ? (float) $a['energy_meter_start'] + (float) $en['kwh']
                            : (float) ($a['energy_meter_current'] ?? 0);
                        ?>
                        <form method="post" class="dry-inline-form" style="margin:0;">
                            <input type="hidden" name="action" value="return_device">
                            <input type="hidden" name="assignment_id" value="<?php echo (int) $a['id']; ?>">
                            <input type="text" name="hour_meter_end" placeholder="Std. Ende" style="width:88px;" value="<?php echo dry_h(number_format($hourSuggest, 1, '.', '')); ?>">
                            <input type="text" name="energy_meter_end" placeholder="kWh Ende" style="width:88px;" value="<?php echo dry_h(number_format($kwhSuggest, 1, '.', '')); ?>">
                            <button class="btn btn-sm btn-primary dry-btn" type="submit">Abbauen</button>
                        </form>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; endif; ?>
        </tbody>
    </table>
    <p><strong>Summe:</strong> <?php echo dry_h(number_format((float) $energy['hours'], 1, ',', '.')); ?> Betriebsstunden ·
        <?php echo dry_h(number_format((float) $energy['kwh'], 1, ',', '.')); ?> kWh
        <?php if ($energy['cost'] > 0): ?> · <?php echo dry_h(number_format((float) $energy['cost'], 2, ',', '.')); ?> € Strom<?php endif; ?>
        <?php if ($energy['days'] > 0): ?> · <?php echo (int) $energy['days']; ?> Einsatztage<?php endif; ?>
    </p>
</div>

<div class="dry-grid-2">
    <div class="dry-card">
        <h3>Messstellen</h3>
        <form method="post" class="dry-inline-form">
            <input type="hidden" name="action" value="point">
            <div class="form-group"><label>Bezeichnung</label><input type="text" name="name" required placeholder="Wand Wohnzimmer links"></div>
            <div class="form-group"><label>Material</label><input type="text" name="material" placeholder="Estrich, Mauerwerk"></div>
            <div class="form-group"><label>Lage</label><input type="text" name="location_note" placeholder="optional"></div>
            <div class="form-group"><label><input type="checkbox" name="is_reference" value="1"> Referenzstelle</label></div>
            <button class="btn btn-primary dry-btn" type="submit">Messstelle</button>
        </form>
        <?php if ($points === []): ?>
            <p class="text-muted">Legen Sie feste Messpunkte an (inkl. unbeschädigter Referenzstelle).</p>
        <?php else: ?>
            <ul>
                <?php foreach ($points as $p): ?>
                    <li><?php echo dry_h($p['name']); ?><?php if (!empty($p['material'])): ?> <small>(<?php echo dry_h($p['material']); ?>)</small><?php endif; ?><?php if (!empty($p['is_reference'])): ?> <?php echo TrockenlegungService::statusChip('planned', 'assign'); ?> Referenz<?php endif; ?></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>
    <div class="dry-card">
        <h3>Feuchtigkeitsmessung</h3>
        <form method="post" class="dry-inline-form">
            <input type="hidden" name="action" value="measure">
            <div class="form-group">
                <label>Messstelle</label>
                <select name="measurement_point_id">
                    <option value="">–</option>
                    <?php foreach ($points as $p): ?>
                        <option value="<?php echo (int) $p['id']; ?>"><?php echo dry_h($p['name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group"><label>Zeitpunkt</label><input type="datetime-local" name="measured_at" value="<?php echo dry_h(date('Y-m-d\TH:i')); ?>"></div>
            <div class="form-group"><label>Materialfeuchte</label><input type="text" name="material_moisture"></div>
            <div class="form-group">
                <label>Einheit</label>
                <select name="moisture_unit">
                    <?php foreach (TrockenlegungService::MOISTURE_UNITS as $k => $lab): ?>
                        <option value="<?php echo dry_h($k); ?>"><?php echo dry_h($lab); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group"><label>Raumfeuchte % rF</label><input type="text" name="air_humidity_rh"></div>
            <div class="form-group"><label>Temperatur °C</label><input type="text" name="air_temp_c"></div>
            <div class="form-group"><label>Bemerkung</label><input type="text" name="notes"></div>
            <button class="btn btn-primary dry-btn" type="submit">Messung speichern</button>
        </form>
    </div>
</div>

<div class="dry-card">
    <h3>Messprotokoll</h3>
    <table class="data-table">
        <thead><tr><th>Datum</th><th>Messstelle</th><th>Material</th><th>Raumklima</th><th>Techniker</th><th>Bemerkung</th></tr></thead>
        <tbody>
        <?php if ($measurements === []): ?>
            <tr><td colspan="6">Noch keine Messungen. Versicherer erwarten lückenlose Werte (üblich alle 48 Stunden).</td></tr>
        <?php else: foreach ($measurements as $m): ?>
            <tr>
                <td><?php echo dry_h(TrockenlegungService::formatDateTime($m['measured_at'])); ?></td>
                <td><?php echo dry_h($m['point_name'] ?: '–'); ?><?php if (!empty($m['is_reference'])): ?> <small>(Referenz)</small><?php endif; ?></td>
                <td><?php echo $m['material_moisture'] !== null ? dry_h(number_format((float) $m['material_moisture'], 1, ',', '.') . ' ' . (TrockenlegungService::MOISTURE_UNITS[$m['moisture_unit']] ?? '')) : '–'; ?></td>
                <td>
                    <?php echo $m['air_temp_c'] !== null ? dry_h(number_format((float) $m['air_temp_c'], 1, ',', '.') . ' °C') : '–'; ?>
                    /
                    <?php echo $m['air_humidity_rh'] !== null ? dry_h(number_format((float) $m['air_humidity_rh'], 1, ',', '.') . ' % rF') : '–'; ?>
                </td>
                <td><?php echo dry_h(trim((string) ($m['technician_name'] ?? ''))); ?></td>
                <td><?php echo dry_h($m['notes'] ?? ''); ?></td>
            </tr>
        <?php endforeach; endif; ?>
        </tbody>
    </table>
</div>

<?php include __DIR__ . '/includes/trockenlegung_layout_bottom.php'; ?>
