<?php
require __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../sorglos24/sorglos24.class.php';

$error = '';
$id = (int) ($_GET['id'] ?? $_POST['unit_id'] ?? 0);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        hv_check();
        $action = (string) ($_POST['action'] ?? '');
        $unitId = (int) ($_POST['unit_id'] ?? 0);
        if ($action === 'unit') {
            $data = $_POST;
            $data['hv_fields_present'] = 1;
            $update = [];
            Hv::applyCustomerColumns($update, $data);
            db()->update('customers', $update, 'id = ?', [$unitId]);
            hv_flash('ok', 'Einheit gespeichert.');
        } elseif ($action === 'owner') {
            Hv::addOwnership($_POST);
            hv_flash('ok', 'Eigentümer gespeichert. Ein offener vorheriger Zeitraum wurde beendet.');
        } elseif ($action === 'lease') {
            Hv::saveLease($_POST, (int) ($_POST['lease_id'] ?? 0));
            hv_flash('ok', 'Mietvertrag gespeichert.');
        } elseif ($action === 'deposit') {
            Hv::saveDeposit($_POST, (int) ($_POST['deposit_id'] ?? 0));
            hv_flash('ok', 'Kaution gespeichert.');
        } elseif ($action === 'handover') {
            $meters = [];
            $kinds = $_POST['meter_kind'] ?? [];
            $numbers = $_POST['meter_number'] ?? [];
            $readings = $_POST['reading_value'] ?? [];
            if (is_array($kinds)) {
                foreach ($kinds as $i => $kind) {
                    $meters[] = [
                        'meter_kind' => $kind,
                        'meter_number' => $numbers[$i] ?? '',
                        'reading_value' => $readings[$i] ?? '',
                    ];
                }
            }
            $hid = Hv::saveHandover($_POST, $meters);
            hv_flash('ok', 'Übergabeprotokoll gespeichert.');
            hv_redirect('einheit.php?id=' . $unitId . '&protokoll=' . $hid);
        } elseif ($action === 'meter') {
            Hv::saveMeter($_POST);
            hv_flash('ok', 'Zähler gespeichert.');
        } elseif ($action === 'reading') {
            Hv::addReading($_POST);
            hv_flash('ok', 'Ablesung gespeichert.');
        }
        hv_redirect('einheit.php?id=' . $unitId);
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}

hv_begin('Einheiten');
hv_nav('einheit');
hv_alerts();
if ($error !== '') {
    echo '<div class="alert alert-error">' . hv_h($error) . '</div>';
}

if ($id <= 0) {
    echo '<div class="form-section"><table class="data-table"><thead><tr><th>Top</th><th>Nutzung</th><th>Fläche</th><th>Nutzwert</th></tr></thead><tbody>';
    foreach (Hv::customersOf('top') as $row) {
        echo '<tr><td><a href="einheit.php?id=' . (int) $row['id'] . '">' . hv_h(Sorglos24::customerLabel($row)) . '</a></td>';
        echo '<td>' . hv_h(Hv::label(Hv::USAGES, (string) ($row['unit_usage'] ?? ''))) . '</td>';
        echo '<td>' . hv_h((string) ($row['unit_area_sqm'] ?? '')) . '</td>';
        echo '<td>' . hv_h((string) ($row['unit_nutzwert'] ?? '')) . '</td></tr>';
    }
    echo '</tbody></table></div>';
    hv_end();
    exit;
}

$unit = Hv::customer($id);
if (!$unit || (string) ($unit['org_level'] ?? '') !== 'top') {
    echo '<div class="alert alert-error">Dieses Top gibt es nicht.</div>';
    hv_end();
    exit;
}
$contacts = db()->fetchAll('SELECT * FROM customer_contacts WHERE customer_id = ? ORDER BY last_name, first_name', [$id]);
echo '<div class="form-section"><h3>' . hv_h(Sorglos24::customerLabel($unit)) . '</h3>';
echo '<form method="post"><input type="hidden" name="csrf" value="' . hv_h(hv_csrf()) . '"><input type="hidden" name="action" value="unit"><input type="hidden" name="unit_id" value="' . $id . '">';
echo '<div class="form-row"><div class="form-group"><label>Nutzungsart</label><select name="unit_usage"><option value="">—</option>';
foreach (Hv::USAGES as $key => $label) {
    $sel = ($unit['unit_usage'] ?? '') === $key ? ' selected' : '';
    echo '<option value="' . hv_h($key) . '"' . $sel . '>' . hv_h($label) . '</option>';
}
echo '</select></div><div class="form-group"><label>Fläche m²</label><input name="unit_area_sqm" value="' . hv_h((string) ($unit['unit_area_sqm'] ?? '')) . '"></div>';
echo '<div class="form-group"><label>Nutzwert</label><input name="unit_nutzwert" value="' . hv_h((string) ($unit['unit_nutzwert'] ?? '')) . '"></div>';
echo '<div class="form-group"><label>Personen</label><input name="unit_persons" value="' . hv_h((string) ($unit['unit_persons'] ?? '')) . '"></div></div>';
echo '<button class="btn btn-primary" type="submit">Einheit speichern</button></form></div>';

echo '<div class="form-section"><h3>Eigentümer</h3><p class="hint">Der Mieter bleibt eine Kontaktart. Ein neuer Eigentümer beendet den offenen Zeitraum des vorherigen.</p>';
echo '<table class="data-table"><thead><tr><th>Name</th><th>Anteil</th><th>von</th><th>bis</th></tr></thead><tbody>';
foreach (db()->fetchAll('SELECT * FROM hv_ownerships WHERE unit_id = ? ORDER BY valid_from DESC, id DESC', [$id]) as $own) {
    $share = rtrim(rtrim(number_format((float) $own['share_value'], 2, ',', ''), '0'), ',');
    $share .= ($own['share_basis'] ?? '') === 'promille' ? ' ‰' : ' %';
    echo '<tr><td>' . hv_h($own['owner_name']) . '</td><td>' . hv_h($share) . '</td><td>' . hv_h($own['valid_from']) . '</td><td>' . hv_h($own['valid_to'] ?? 'offen') . '</td></tr>';
}
echo '</tbody></table>';
echo '<form method="post"><input type="hidden" name="csrf" value="' . hv_h(hv_csrf()) . '"><input type="hidden" name="action" value="owner"><input type="hidden" name="unit_id" value="' . $id . '">';
echo '<div class="form-row"><div class="form-group"><label>Kontakt</label><select name="contact_id"><option value="">— frei —</option>';
foreach ($contacts as $contact) {
    $cname = trim($contact['first_name'] . ' ' . $contact['last_name']);
    echo '<option value="' . (int) $contact['id'] . '">' . hv_h($cname . ' (' . Sorglos24::contactKindLabel((string) ($contact['contact_kind'] ?? '')) . ')') . '</option>';
}
echo '</select></div><div class="form-group"><label>Name</label><input name="owner_name"></div>';
echo '<div class="form-group"><label>Anteil</label><input name="share_value" value="100"></div>';
echo '<div class="form-group"><label>Basis</label><select name="share_basis"><option value="prozent">Prozent</option><option value="promille">Promille</option></select></div>';
echo '<div class="form-group"><label>von</label><input type="date" name="valid_from" required value="' . date('Y-m-d') . '"></div></div>';
echo '<button class="btn btn-primary" type="submit">Eigentümer speichern</button></form></div>';

$lease = db()->fetchOne("SELECT * FROM hv_leases WHERE unit_id = ? ORDER BY id DESC LIMIT 1", [$id]) ?: [];
echo '<div class="form-section"><h3>Mietvertrag</h3>';
echo '<form method="post"><input type="hidden" name="csrf" value="' . hv_h(hv_csrf()) . '"><input type="hidden" name="action" value="lease"><input type="hidden" name="unit_id" value="' . $id . '"><input type="hidden" name="lease_id" value="' . (int) ($lease['id'] ?? 0) . '">';
echo '<div class="form-row"><div class="form-group"><label>Mieter</label><input name="tenant_name" required value="' . hv_h($lease['tenant_name'] ?? '') . '"></div>';
echo '<div class="form-group"><label>Mietzins</label><input name="rent_amount" value="' . hv_h((string) ($lease['rent_amount'] ?? '')) . '"></div>';
echo '<div class="form-group"><label>BK-Akonto</label><input name="bk_advance" value="' . hv_h((string) ($lease['bk_advance'] ?? '')) . '"></div>';
echo '<div class="form-group"><label>Status</label><select name="status"><option value="aktiv">aktiv</option><option value="beendet"' . (($lease['status'] ?? '') === 'beendet' ? ' selected' : '') . '>beendet</option></select></div></div>';
echo '<div class="form-group"><label>Wertsicherung</label><input name="indexation_note" value="' . hv_h($lease['indexation_note'] ?? '') . '" placeholder="z. B. VPI 2020, Schwelle 5 %"></div>';
echo '<div class="form-row"><div class="form-group"><label>Beginn</label><input type="date" name="start_date" value="' . hv_h($lease['start_date'] ?? '') . '"></div>';
echo '<div class="form-group"><label>Befristung bis</label><input type="date" name="fixed_until" value="' . hv_h($lease['fixed_until'] ?? '') . '"></div>';
echo '<div class="form-group"><label>Kündigung erklärt</label><input type="date" name="notice_given_on" value="' . hv_h($lease['notice_given_on'] ?? '') . '"></div>';
echo '<div class="form-group"><label>Kündigung wirksam</label><input type="date" name="notice_effective" value="' . hv_h($lease['notice_effective'] ?? '') . '"></div></div>';
echo '<div class="form-group"><label>Kündigungsnotiz</label><textarea name="notice_note" rows="2">' . hv_h($lease['notice_note'] ?? '') . '</textarea></div>';
echo '<button class="btn btn-primary" type="submit">Mietvertrag speichern</button></form></div>';

$deposit = db()->fetchOne('SELECT * FROM hv_deposits WHERE unit_id = ? ORDER BY id DESC LIMIT 1', [$id]) ?: [];
echo '<div class="form-section"><h3>Kaution</h3>';
echo '<form method="post"><input type="hidden" name="csrf" value="' . hv_h(hv_csrf()) . '"><input type="hidden" name="action" value="deposit"><input type="hidden" name="unit_id" value="' . $id . '"><input type="hidden" name="lease_id" value="' . (int) ($lease['id'] ?? 0) . '"><input type="hidden" name="deposit_id" value="' . (int) ($deposit['id'] ?? 0) . '">';
echo '<div class="form-row"><div class="form-group"><label>Betrag</label><input name="amount" value="' . hv_h((string) ($deposit['amount'] ?? '')) . '"></div>';
echo '<div class="form-group"><label>Eingezahlt</label><input name="paid_amount" value="' . hv_h((string) ($deposit['paid_amount'] ?? '')) . '"></div>';
echo '<div class="form-group"><label>am</label><input type="date" name="paid_on" value="' . hv_h($deposit['paid_on'] ?? '') . '"></div>';
echo '<div class="form-group"><label>Status</label><select name="status">';
foreach (['offen' => 'offen', 'eingezahlt' => 'eingezahlt', 'teilweise' => 'teilweise', 'rueckgezahlt' => 'rückgezahlt'] as $key => $label) {
    echo '<option value="' . $key . '"' . (($deposit['status'] ?? 'offen') === $key ? ' selected' : '') . '>' . hv_h($label) . '</option>';
}
echo '</select></div></div><div class="form-group"><label>Notiz</label><textarea name="notes" rows="2">' . hv_h($deposit['notes'] ?? '') . '</textarea></div>';
echo '<button class="btn btn-primary" type="submit">Kaution speichern</button></form></div>';

echo '<div class="form-section"><h3>Übergabeprotokoll</h3><ul>';
foreach (db()->fetchAll('SELECT * FROM hv_handovers WHERE unit_id = ? ORDER BY id DESC', [$id]) as $hand) {
    echo '<li>' . hv_h($hand['protocol_date'] . ' · ' . ($hand['direction'] === 'auszug' ? 'Auszug' : 'Einzug')) . ' <a href="pdf.php?art=uebergabe&id=' . (int) $hand['id'] . '">PDF</a></li>';
}
echo '</ul><form method="post"><input type="hidden" name="csrf" value="' . hv_h(hv_csrf()) . '"><input type="hidden" name="action" value="handover"><input type="hidden" name="unit_id" value="' . $id . '"><input type="hidden" name="lease_id" value="' . (int) ($lease['id'] ?? 0) . '">';
echo '<div class="form-row"><div class="form-group"><label>Richtung</label><select name="direction"><option value="einzug">Einzug</option><option value="auszug">Auszug</option></select></div>';
echo '<div class="form-group"><label>Datum</label><input type="date" name="protocol_date" value="' . date('Y-m-d') . '"></div></div>';
echo '<div class="form-group"><label>Mängel</label><textarea name="defects" rows="3"></textarea></div>';
echo '<div class="form-group"><label>Notiz</label><textarea name="notes" rows="2"></textarea></div>';
echo '<p>Zählerstände im Protokoll, getrennt von den laufenden Wohnungszählern.</p>';
for ($i = 0; $i < 3; $i++) {
    echo '<div class="form-row"><div class="form-group"><label>Art</label><select name="meter_kind[]"><option value="">—</option>';
    foreach (Hv::METER_KINDS as $key => $label) {
        echo '<option value="' . $key . '">' . hv_h($label) . '</option>';
    }
    echo '</select></div><div class="form-group"><label>Nummer</label><input name="meter_number[]"></div><div class="form-group"><label>Stand</label><input name="reading_value[]"></div></div>';
}
echo '<button class="btn btn-primary" type="submit">Protokoll speichern</button></form></div>';

echo '<div class="form-section"><h3>Zähler der Einheit</h3><p class="hint">Kaltwasser, Warmwasser und Heizung. Trocknungsgeräte bleiben im Modul Trockenlegung.</p>';
$meters = db()->fetchAll('SELECT * FROM hv_meters WHERE unit_id = ? ORDER BY id', [$id]);
foreach ($meters as $meter) {
    $last = db()->fetchOne('SELECT * FROM hv_meter_readings WHERE meter_id = ? ORDER BY reading_date DESC, id DESC LIMIT 1', [(int) $meter['id']]);
    echo '<p><strong>' . hv_h(Hv::label(Hv::METER_KINDS, (string) $meter['kind'])) . '</strong> ' . hv_h($meter['meter_number'] ?? '') . ' ';
    echo $last ? 'letzter Stand ' . hv_h($last['reading_date'] . ': ' . $last['value']) : 'noch ohne Ablesung';
    echo '</p><form method="post"><input type="hidden" name="csrf" value="' . hv_h(hv_csrf()) . '"><input type="hidden" name="action" value="reading"><input type="hidden" name="unit_id" value="' . $id . '"><input type="hidden" name="meter_id" value="' . (int) $meter['id'] . '">';
    echo '<div class="form-row"><div class="form-group"><label>Datum</label><input type="date" name="reading_date" value="' . date('Y-m-d') . '"></div>';
    echo '<div class="form-group"><label>Stand</label><input name="value" required></div>';
    echo '<div class="form-group"><label>Notiz</label><input name="note"></div></div>';
    echo '<button class="btn btn-secondary" type="submit">Ablesung speichern</button></form>';
}
echo '<form method="post"><input type="hidden" name="csrf" value="' . hv_h(hv_csrf()) . '"><input type="hidden" name="action" value="meter"><input type="hidden" name="unit_id" value="' . $id . '">';
echo '<div class="form-row"><div class="form-group"><label>Art</label><select name="kind">';
foreach (Hv::METER_KINDS as $key => $label) {
    echo '<option value="' . $key . '">' . hv_h($label) . '</option>';
}
echo '</select></div><div class="form-group"><label>Nummer</label><input name="meter_number"></div><div class="form-group"><label>Ort</label><input name="location_note"></div></div>';
echo '<button class="btn btn-primary" type="submit">Zähler anlegen</button></form></div>';
hv_end();
