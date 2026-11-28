<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/trockenlegung_bootstrap.php';
require_once __DIR__ . '/../customers/customer.class.php';
trockenlegung_bootstrap();

$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$case = $id ? TrockenlegungService::getCase($id) : null;
if ($id && !$case) {
    header('Location: cases.php?error=' . urlencode('Einsatz nicht gefunden'));
    exit;
}

$prefillCustomer = (int) ($_GET['customer_id'] ?? ($case['customer_id'] ?? 0));
$prefillProject = (int) ($_GET['project_id'] ?? ($case['project_id'] ?? 0));
if ($prefillProject > 0 && $prefillCustomer <= 0) {
    $pr = db()->fetchOne('SELECT customer_id FROM projects WHERE id = ?', [$prefillProject]);
    if ($pr) {
        $prefillCustomer = (int) $pr['customer_id'];
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $savedId = TrockenlegungService::saveCase($_POST + ['created_by' => trockenlegung_user_id()], $id);
        header('Location: case_view.php?id=' . $savedId . '&success=' . urlencode($id ? 'Einsatz aktualisiert' : 'Einsatz angelegt'));
        exit;
    } catch (Throwable $e) {
        $flashError = $e->getMessage();
    }
}

$customers = Customer::getAll(['status' => 'active'], 2000, 0);
$selCustomer = (int) (($_POST['customer_id'] ?? $prefillCustomer) ?: 0);
$lookups = TrockenlegungService::getLookupsForCustomer($selCustomer);
$technicians = db()->fetchAll('SELECT id, first_name, last_name FROM users WHERE is_active = 1 ORDER BY last_name, first_name');

$v = static function (string $key, $default = '') use ($case) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        return (string) ($_POST[$key] ?? $default);
    }
    return (string) ($case[$key] ?? $default);
};

$pageTitle = $case ? 'Einsatz bearbeiten' : 'Einsatz anlegen';
$activeNav = 'cases';
$flashSuccess = '';
include __DIR__ . '/includes/trockenlegung_layout_top.php';
?>

<form method="post" class="form-container dry-card" id="dry-case-form">
    <div class="form-sections">
        <div class="form-section">
            <h3>Kunde, Projekt &amp; Belege</h3>
            <div class="form-row">
                <div class="form-group">
                    <label for="customer_id">Kunde *</label>
                    <select id="customer_id" name="customer_id" required>
                        <option value="">– Kunde wählen –</option>
                        <?php foreach ($customers as $c): ?>
                            <option value="<?php echo (int) $c['id']; ?>" <?php echo $selCustomer === (int) $c['id'] ? 'selected' : ''; ?>><?php echo dry_h(TrockenlegungService::customerLabel($c)); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="project_id">Projekt</label>
                    <select id="project_id" name="project_id">
                        <option value="">– optional –</option>
                        <?php foreach ($lookups['projects'] as $p): ?>
                            <option value="<?php echo (int) $p['id']; ?>" <?php echo (int) $v('project_id', (string) $prefillProject) === (int) $p['id'] ? 'selected' : ''; ?>><?php echo dry_h($p['project_number'] . ' · ' . $p['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="status">Status</label>
                    <select id="status" name="status">
                        <?php foreach (TrockenlegungService::CASE_STATUSES as $k => $lab): ?>
                            <option value="<?php echo dry_h($k); ?>" <?php echo $v('status', 'planned') === $k ? 'selected' : ''; ?>><?php echo dry_h($lab); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label for="offer_id">Angebot</label>
                    <select id="offer_id" name="offer_id">
                        <option value="">–</option>
                        <?php foreach ($lookups['offers'] as $o): ?>
                            <option value="<?php echo (int) $o['id']; ?>" <?php echo (int) $v('offer_id') === (int) $o['id'] ? 'selected' : ''; ?>><?php echo dry_h($o['offer_number']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="order_id">Auftrag</label>
                    <select id="order_id" name="order_id">
                        <option value="">–</option>
                        <?php foreach ($lookups['orders'] as $o): ?>
                            <option value="<?php echo (int) $o['id']; ?>" <?php echo (int) $v('order_id') === (int) $o['id'] ? 'selected' : ''; ?>><?php echo dry_h($o['order_number']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="invoice_id">Rechnung</label>
                    <select id="invoice_id" name="invoice_id">
                        <option value="">–</option>
                        <?php foreach ($lookups['invoices'] as $o): ?>
                            <option value="<?php echo (int) $o['id']; ?>" <?php echo (int) $v('invoice_id') === (int) $o['id'] ? 'selected' : ''; ?>><?php echo dry_h($o['invoice_number']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label for="case_number">Einsatznummer</label>
                    <input type="text" id="case_number" name="case_number" value="<?php echo dry_h($v('case_number')); ?>" placeholder="leer = automatisch">
                </div>
                <div class="form-group" style="flex:2;">
                    <label for="title">Titel *</label>
                    <input type="text" id="title" name="title" required value="<?php echo dry_h($v('title', 'Technische Trocknung')); ?>">
                </div>
            </div>
        </div>

        <div class="form-section">
            <h3>Objekt &amp; Schaden</h3>
            <div class="form-row">
                <div class="form-group">
                    <label for="object_street">Objektstraße</label>
                    <input type="text" id="object_street" name="object_street" value="<?php echo dry_h($v('object_street')); ?>">
                </div>
                <div class="form-group">
                    <label for="object_zip">PLZ</label>
                    <input type="text" id="object_zip" name="object_zip" value="<?php echo dry_h($v('object_zip')); ?>">
                </div>
                <div class="form-group">
                    <label for="object_city">Ort</label>
                    <input type="text" id="object_city" name="object_city" value="<?php echo dry_h($v('object_city')); ?>">
                </div>
                <div class="form-group">
                    <label for="area_m2">Betroffene Fläche m²</label>
                    <input type="text" id="area_m2" name="area_m2" value="<?php echo dry_h($v('area_m2')); ?>">
                </div>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label for="damage_date">Schadendatum</label>
                    <input type="date" id="damage_date" name="damage_date" value="<?php echo dry_h($v('damage_date')); ?>">
                </div>
                <div class="form-group">
                    <label for="damage_cause">Schadenursache</label>
                    <select id="damage_cause" name="damage_cause">
                        <option value="">–</option>
                        <?php foreach (TrockenlegungService::DAMAGE_CAUSES as $k => $lab): ?>
                            <option value="<?php echo dry_h($k); ?>" <?php echo $v('damage_cause') === $k ? 'selected' : ''; ?>><?php echo dry_h($lab); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="damage_type">Schadenart / Hinweis</label>
                    <input type="text" id="damage_type" name="damage_type" value="<?php echo dry_h($v('damage_type')); ?>" placeholder="z. B. Estrich, Kellerwand">
                </div>
            </div>
            <div class="form-group">
                <label for="room_description">Betroffene Räume / Messbereiche</label>
                <textarea id="room_description" name="room_description" rows="2"><?php echo dry_h($v('room_description')); ?></textarea>
            </div>
        </div>

        <div class="form-section">
            <h3>Versicherung</h3>
            <div class="form-row">
                <div class="form-group">
                    <label for="insurance_company">Versicherer</label>
                    <input type="text" id="insurance_company" name="insurance_company" value="<?php echo dry_h($v('insurance_company')); ?>">
                </div>
                <div class="form-group">
                    <label for="insurance_policy_number">Policen-Nr.</label>
                    <input type="text" id="insurance_policy_number" name="insurance_policy_number" value="<?php echo dry_h($v('insurance_policy_number')); ?>">
                </div>
                <div class="form-group">
                    <label for="insurance_claim_number">Schadennummer</label>
                    <input type="text" id="insurance_claim_number" name="insurance_claim_number" value="<?php echo dry_h($v('insurance_claim_number')); ?>">
                </div>
                <div class="form-group">
                    <label for="insurance_contact">Sachbearbeiter</label>
                    <input type="text" id="insurance_contact" name="insurance_contact" value="<?php echo dry_h($v('insurance_contact')); ?>">
                </div>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label for="electricity_rate_per_kwh">Strompreis €/kWh</label>
                    <input type="text" id="electricity_rate_per_kwh" name="electricity_rate_per_kwh" value="<?php echo dry_h($v('electricity_rate_per_kwh')); ?>" placeholder="z. B. 0,395">
                </div>
                <div class="form-group">
                    <label for="technician_id">Verantwortlicher Techniker</label>
                    <select id="technician_id" name="technician_id">
                        <option value="">–</option>
                        <?php foreach ($technicians as $u): ?>
                            <option value="<?php echo (int) $u['id']; ?>" <?php echo (int) $v('technician_id') === (int) $u['id'] ? 'selected' : ''; ?>><?php echo dry_h(trim($u['first_name'] . ' ' . $u['last_name'])); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
        </div>

        <div class="form-section">
            <h3>Zeitraum</h3>
            <div class="form-row">
                <div class="form-group">
                    <label for="planned_start">Geplant von</label>
                    <input type="date" id="planned_start" name="planned_start" value="<?php echo dry_h($v('planned_start')); ?>">
                </div>
                <div class="form-group">
                    <label for="planned_end">Geplant bis</label>
                    <input type="date" id="planned_end" name="planned_end" value="<?php echo dry_h($v('planned_end')); ?>">
                </div>
                <div class="form-group">
                    <label for="actual_start">Tatsächlich von</label>
                    <input type="date" id="actual_start" name="actual_start" value="<?php echo dry_h($v('actual_start')); ?>">
                </div>
                <div class="form-group">
                    <label for="actual_end">Tatsächlich bis</label>
                    <input type="date" id="actual_end" name="actual_end" value="<?php echo dry_h($v('actual_end')); ?>">
                </div>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label for="drying_result">Trocknungsergebnis</label>
                    <select id="drying_result" name="drying_result">
                        <?php foreach (TrockenlegungService::RESULTS as $k => $lab): ?>
                            <option value="<?php echo dry_h($k); ?>" <?php echo $v('drying_result', 'pending') === $k ? 'selected' : ''; ?>><?php echo dry_h($lab); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="form-group">
                <label for="result_notes">Ergebnis / Befund</label>
                <textarea id="result_notes" name="result_notes" rows="2"><?php echo dry_h($v('result_notes')); ?></textarea>
            </div>
            <div class="form-group">
                <label for="notes">Interne Notizen</label>
                <textarea id="notes" name="notes" rows="2"><?php echo dry_h($v('notes')); ?></textarea>
            </div>
        </div>
    </div>
    <div class="form-actions">
        <button type="submit" class="btn btn-primary dry-btn"><?php echo $case ? 'Speichern' : 'Einsatz anlegen'; ?></button>
        <a href="<?php echo $case ? 'case_view.php?id=' . (int) $case['id'] : 'cases.php'; ?>" class="btn btn-secondary">Abbrechen</a>
    </div>
</form>
<script>
(function () {
    var customer = document.getElementById('customer_id');
    if (!customer) return;
    customer.addEventListener('change', function () {
        var id = this.value;
        fetch('api.php?action=lookups&customer_id=' + encodeURIComponent(id))
            .then(function (r) { return r.json(); })
            .then(function (data) {
                function fill(selId, rows, labelKey) {
                    var sel = document.getElementById(selId);
                    if (!sel) return;
                    var keep = sel.value;
                    sel.innerHTML = '<option value="">–</option>';
                    (rows || []).forEach(function (row) {
                        var opt = document.createElement('option');
                        opt.value = row.id;
                        opt.textContent = row[labelKey] || (row.project_number ? (row.project_number + ' · ' + row.name) : '');
                        if (String(keep) === String(row.id)) opt.selected = true;
                        sel.appendChild(opt);
                    });
                }
                fill('project_id', data.projects, null);
                var pSel = document.getElementById('project_id');
                if (pSel) {
                    pSel.innerHTML = '<option value="">– optional –</option>';
                    (data.projects || []).forEach(function (row) {
                        var opt = document.createElement('option');
                        opt.value = row.id;
                        opt.textContent = (row.project_number || '') + ' · ' + (row.name || '');
                        pSel.appendChild(opt);
                    });
                }
                fill('offer_id', data.offers, 'offer_number');
                fill('order_id', data.orders, 'order_number');
                fill('invoice_id', data.invoices, 'invoice_number');
            });
    });
})();
</script>
<?php include __DIR__ . '/includes/trockenlegung_layout_bottom.php'; ?>
