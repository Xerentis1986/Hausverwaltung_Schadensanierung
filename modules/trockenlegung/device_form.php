<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/trockenlegung_bootstrap.php';
trockenlegung_bootstrap();

$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$device = $id ? TrockenlegungService::getDevice($id) : null;
if ($id && !$device) {
    header('Location: devices.php?error=' . urlencode('Gerät nicht gefunden'));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $savedId = TrockenlegungService::saveDevice($_POST + ['created_by' => trockenlegung_user_id()], $id);
        header('Location: device_view.php?id=' . $savedId . '&success=' . urlencode($id ? 'Gerät aktualisiert' : 'Gerät angelegt'));
        exit;
    } catch (Throwable $e) {
        $flashError = $e->getMessage();
    }
}

$v = static function (string $key, $default = '') use ($device) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        return (string) ($_POST[$key] ?? $default);
    }
    return (string) ($device[$key] ?? $default);
};

$pageTitle = $device ? 'Gerät bearbeiten' : 'Gerät anlegen';
$activeNav = 'devices';
$flashSuccess = '';
include __DIR__ . '/includes/trockenlegung_layout_top.php';
?>

<form method="post" class="form-container dry-card">
    <div class="form-sections">
        <div class="form-section">
            <h3>Identifikation</h3>
            <div class="form-row">
                <div class="form-group">
                    <label for="inventory_number">Inventarnummer</label>
                    <input type="text" id="inventory_number" name="inventory_number" value="<?php echo dry_h($v('inventory_number')); ?>" placeholder="leer = automatisch TG-0001">
                </div>
                <div class="form-group">
                    <label for="name">Bezeichnung *</label>
                    <input type="text" id="name" name="name" required value="<?php echo dry_h($v('name')); ?>" placeholder="z. B. Kondenstrockner Keller 1">
                </div>
                <div class="form-group">
                    <label for="category">Kategorie *</label>
                    <select id="category" name="category" required>
                        <?php foreach (TrockenlegungService::CATEGORIES as $k => $lab): ?>
                            <option value="<?php echo dry_h($k); ?>" <?php echo $v('category', 'condensation') === $k ? 'selected' : ''; ?>><?php echo dry_h($lab); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label for="brand">Marke</label>
                    <input type="text" id="brand" name="brand" value="<?php echo dry_h($v('brand')); ?>" placeholder="Trotec, Aerial, Dantherm, Remko…">
                </div>
                <div class="form-group">
                    <label for="type_model">Type / Modell</label>
                    <input type="text" id="type_model" name="type_model" value="<?php echo dry_h($v('type_model')); ?>" placeholder="z. B. TTK 175 S">
                </div>
                <div class="form-group">
                    <label for="serial_number">Seriennummer</label>
                    <input type="text" id="serial_number" name="serial_number" value="<?php echo dry_h($v('serial_number')); ?>">
                </div>
                <div class="form-group">
                    <label for="year_of_manufacture">Baujahr</label>
                    <input type="number" id="year_of_manufacture" name="year_of_manufacture" min="1980" max="2100" value="<?php echo dry_h($v('year_of_manufacture')); ?>">
                </div>
            </div>
        </div>

        <div class="form-section">
            <h3>Technische Daten (Versicherung / Auslegung)</h3>
            <div class="form-row">
                <div class="form-group">
                    <label for="power_kw">Leistungsaufnahme kW</label>
                    <input type="text" id="power_kw" name="power_kw" value="<?php echo dry_h($v('power_kw')); ?>" placeholder="z. B. 0,85">
                </div>
                <div class="form-group">
                    <label for="consumption_kwh_per_hour">Verbrauch kW/Stunde *</label>
                    <input type="text" id="consumption_kwh_per_hour" name="consumption_kwh_per_hour" value="<?php echo dry_h($v('consumption_kwh_per_hour')); ?>" placeholder="für Stromnachweis">
                </div>
                <div class="form-group">
                    <label for="kwh_per_day">Verbrauch kWh je Tag *</label>
                    <input type="text" id="kwh_per_day" name="kwh_per_day" value="<?php echo dry_h($v('kwh_per_day')); ?>" placeholder="z. B. 18,5" required>
                    <small class="text-muted">Grundlage, falls kein Zwischenzähler vorhanden ist.</small>
                </div>
                <div class="form-group">
                    <label for="dehumidification_l_per_day">Entfeuchtungsleistung l/24h</label>
                    <input type="text" id="dehumidification_l_per_day" name="dehumidification_l_per_day" value="<?php echo dry_h($v('dehumidification_l_per_day')); ?>">
                </div>
                <div class="form-group">
                    <label for="air_flow_m3h">Luftleistung m³/h</label>
                    <input type="text" id="air_flow_m3h" name="air_flow_m3h" value="<?php echo dry_h($v('air_flow_m3h')); ?>">
                </div>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label for="voltage">Spannung</label>
                    <select id="voltage" name="voltage">
                        <option value="">–</option>
                        <?php foreach (TrockenlegungService::VOLTAGES as $volt): ?>
                            <option value="<?php echo dry_h($volt); ?>" <?php echo $v('voltage') === $volt ? 'selected' : ''; ?>><?php echo dry_h($volt); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="current_a">Stromaufnahme A</label>
                    <input type="text" id="current_a" name="current_a" value="<?php echo dry_h($v('current_a')); ?>">
                </div>
                <div class="form-group">
                    <label for="noise_db">Schalldruck dB(A)</label>
                    <input type="text" id="noise_db" name="noise_db" value="<?php echo dry_h($v('noise_db')); ?>">
                </div>
                <div class="form-group">
                    <label for="weight_kg">Gewicht kg</label>
                    <input type="text" id="weight_kg" name="weight_kg" value="<?php echo dry_h($v('weight_kg')); ?>">
                </div>
            </div>
            <div class="form-row">
                <?php
                $chk = static function (string $key) use ($device): bool {
                    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
                        return !empty($_POST[$key]);
                    }
                    return !empty($device[$key]);
                };
                ?>
                <div class="form-group">
                    <label><input type="checkbox" name="has_condensate_pump" value="1" <?php echo $chk('has_condensate_pump') ? 'checked' : ''; ?>> Kondensatpumpe</label>
                </div>
                <div class="form-group">
                    <label><input type="checkbox" name="has_hygrostat" value="1" <?php echo $chk('has_hygrostat') ? 'checked' : ''; ?>> Hygrostat</label>
                </div>
                <div class="form-group">
                    <label><input type="checkbox" name="has_energy_meter" value="1" <?php echo $chk('has_energy_meter') ? 'checked' : ''; ?>> Integrierter Stromzähler</label>
                </div>
            </div>
        </div>

        <div class="form-section">
            <h3>Zählerstände</h3>
            <div class="form-row">
                <div class="form-group">
                    <label for="hour_meter_current">Betriebsstunden-Zähler</label>
                    <input type="text" id="hour_meter_current" name="hour_meter_current" value="<?php echo dry_h($v('hour_meter_current', '0')); ?>">
                </div>
                <div class="form-group">
                    <label for="energy_meter_current">kWh-Zählerstand</label>
                    <input type="text" id="energy_meter_current" name="energy_meter_current" value="<?php echo dry_h($v('energy_meter_current', '0')); ?>">
                </div>
                <div class="form-group">
                    <label for="next_maintenance_date">Nächste Wartung</label>
                    <input type="date" id="next_maintenance_date" name="next_maintenance_date" value="<?php echo dry_h($v('next_maintenance_date')); ?>">
                </div>
                <div class="form-group">
                    <label for="status">Betriebsstatus</label>
                    <select id="status" name="status">
                        <?php foreach (TrockenlegungService::DEVICE_STATUSES as $k => $lab): ?>
                            <option value="<?php echo dry_h($k); ?>" <?php echo $v('status', 'available') === $k ? 'selected' : ''; ?>><?php echo dry_h($lab); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <small class="text-muted">Bei laufendem Einsatz wird der Status automatisch gesetzt.</small>
                </div>
            </div>
        </div>

        <div class="form-section">
            <h3>Kauf &amp; Verrechnung</h3>
            <div class="form-row">
                <div class="form-group">
                    <label for="purchase_date">Kaufdatum</label>
                    <input type="date" id="purchase_date" name="purchase_date" value="<?php echo dry_h($v('purchase_date')); ?>">
                </div>
                <div class="form-group">
                    <label for="purchase_price">Kaufpreis €</label>
                    <input type="text" id="purchase_price" name="purchase_price" value="<?php echo dry_h($v('purchase_price')); ?>">
                </div>
                <div class="form-group">
                    <label for="daily_rate">Tagessatz €</label>
                    <input type="text" id="daily_rate" name="daily_rate" value="<?php echo dry_h($v('daily_rate')); ?>">
                </div>
                <div class="form-group">
                    <label for="warehouse_location">Lagerplatz</label>
                    <input type="text" id="warehouse_location" name="warehouse_location" value="<?php echo dry_h($v('warehouse_location')); ?>" placeholder="z. B. Lager A / Stellplatz 3">
                </div>
            </div>
            <div class="form-group">
                <label for="notes">Notizen</label>
                <textarea id="notes" name="notes" rows="3"><?php echo dry_h($v('notes')); ?></textarea>
            </div>
        </div>
    </div>
    <div class="form-actions">
        <button type="submit" class="btn btn-primary dry-btn"><?php echo $device ? 'Speichern' : 'Gerät anlegen'; ?></button>
        <a href="<?php echo $device ? 'device_view.php?id=' . (int) $device['id'] : 'devices.php'; ?>" class="btn btn-secondary">Abbrechen</a>
    </div>
</form>

<?php include __DIR__ . '/includes/trockenlegung_layout_bottom.php'; ?>
