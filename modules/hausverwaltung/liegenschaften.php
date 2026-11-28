<?php
require __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../sorglos24/sorglos24.class.php';

$error = '';
$id = (int) ($_GET['id'] ?? $_POST['weg_id'] ?? 0);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        hv_check();
        $action = (string) ($_POST['action'] ?? '');
        if ($action === 'property') {
            $wegId = (int) ($_POST['weg_id'] ?? 0);
            $customer = Hv::customer($wegId);
            if (!$customer || (string) ($customer['org_level'] ?? '') !== 'weg') {
                throw new Exception('Bitte eine WEG wählen.');
            }
            $data = $_POST;
            $data['hv_fields_present'] = 1;
            $update = [];
            Hv::applyCustomerColumns($update, $data);
            db()->update('customers', $update, 'id = ?', [$wegId]);
            hv_flash('ok', 'Liegenschaft gespeichert.');
            hv_redirect('liegenschaften.php?id=' . $wegId);
        } elseif ($action === 'insurance') {
            Hv::saveInsurance($_POST, (int) ($_POST['insurance_id'] ?? 0));
            hv_flash('ok', 'Versicherung gespeichert.');
            hv_redirect('liegenschaften.php?id=' . (int) $_POST['weg_id']);
        } elseif ($action === 'trust') {
            Hv::saveTrust($_POST);
            hv_flash('ok', 'Treuhandkonto gespeichert.');
            hv_redirect('liegenschaften.php?id=' . (int) $_POST['weg_id']);
        } elseif ($action === 'reserve') {
            Hv::addReserve($_POST);
            hv_flash('ok', 'Rücklage gebucht.');
            hv_redirect('liegenschaften.php?id=' . (int) $_POST['weg_id']);
        }
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}

$weg = $id > 0 ? Hv::customer($id) : null;
hv_begin('Liegenschaften');
hv_nav('liegenschaften');
hv_alerts();
if ($error !== '') {
    echo '<div class="alert alert-error">' . hv_h($error) . '</div>';
}
echo '<div class="form-section"><h3>WEG</h3><table class="data-table"><thead><tr><th>Liegenschaft</th><th>Nutzwertsumme</th><th>IBAN</th></tr></thead><tbody>';
foreach (Hv::customersOf('weg') as $row) {
    echo '<tr><td><a href="liegenschaften.php?id=' . (int) $row['id'] . '">' . hv_h(Sorglos24::customerLabel($row)) . '</a></td>';
    echo '<td>' . hv_h((string) ($row['hv_nutzwert_sum'] ?? '')) . '</td>';
    echo '<td>' . hv_h((string) ($row['hv_iban'] ?? '')) . '</td></tr>';
}
echo '</tbody></table></div>';

if ($weg && (string) ($weg['org_level'] ?? '') === 'weg') {
    $trust = db()->fetchOne('SELECT * FROM hv_trust_accounts WHERE weg_id = ?', [$id]) ?: [];
    echo '<div class="form-section"><h3>' . hv_h(Sorglos24::customerLabel($weg)) . '</h3>';
    echo '<form method="post" class="form-container"><input type="hidden" name="csrf" value="' . hv_h(hv_csrf()) . '"><input type="hidden" name="action" value="property"><input type="hidden" name="weg_id" value="' . $id . '">';
    echo '<div class="form-row"><div class="form-group"><label>Bank</label><input name="hv_bank_name" value="' . hv_h($weg['hv_bank_name'] ?? '') . '"></div>';
    echo '<div class="form-group"><label>IBAN</label><input name="hv_iban" value="' . hv_h($weg['hv_iban'] ?? '') . '"></div>';
    echo '<div class="form-group"><label>BIC</label><input name="hv_bic" value="' . hv_h($weg['hv_bic'] ?? '') . '"></div>';
    echo '<div class="form-group"><label>Nutzwertsumme</label><input name="hv_nutzwert_sum" value="' . hv_h((string) ($weg['hv_nutzwert_sum'] ?? '')) . '"></div></div>';
    echo '<div class="form-group"><label>Verwaltervertrag</label><textarea name="hv_contract_note" rows="3">' . hv_h($weg['hv_contract_note'] ?? '') . '</textarea></div>';
    echo '<button class="btn btn-primary" type="submit">Liegenschaft speichern</button></form></div>';

    echo '<div class="form-section"><h3>Gebäudeversicherung</h3>';
    echo '<table class="data-table"><thead><tr><th>Versicherer</th><th>Polizze</th><th>Selbstbehalt</th></tr></thead><tbody>';
    foreach (db()->fetchAll('SELECT * FROM hv_insurances WHERE weg_id = ? ORDER BY id DESC', [$id]) as $ins) {
        echo '<tr><td>' . hv_h($ins['insurer']) . '</td><td>' . hv_h($ins['policy_number'] ?? '') . '</td><td>' . hv_h(Hv::euro($ins['deductible'] ?? 0)) . '</td></tr>';
    }
    echo '</tbody></table>';
    echo '<form method="post"><input type="hidden" name="csrf" value="' . hv_h(hv_csrf()) . '"><input type="hidden" name="action" value="insurance"><input type="hidden" name="weg_id" value="' . $id . '">';
    echo '<div class="form-row"><div class="form-group"><label>Versicherer</label><input name="insurer" required></div>';
    echo '<div class="form-group"><label>Polizze</label><input name="policy_number"></div>';
    echo '<div class="form-group"><label>Selbstbehalt</label><input name="deductible"></div>';
    echo '<div class="form-group"><label>von</label><input type="date" name="valid_from"></div>';
    echo '<div class="form-group"><label>bis</label><input type="date" name="valid_to"></div></div>';
    echo '<div class="form-group"><label>Notiz</label><textarea name="notes" rows="2"></textarea></div>';
    echo '<button class="btn btn-primary" type="submit">Versicherung speichern</button></form></div>';

    echo '<div class="form-section"><h3>Treuhandkonto</h3><p class="hint">Getrennt vom Firmenkonto, nur als Zuordnung. Kein Buchhaltungssystem.</p>';
    echo '<form method="post"><input type="hidden" name="csrf" value="' . hv_h(hv_csrf()) . '"><input type="hidden" name="action" value="trust"><input type="hidden" name="weg_id" value="' . $id . '">';
    echo '<div class="form-row"><div class="form-group"><label>Bezeichnung</label><input name="account_label" value="' . hv_h($trust['account_label'] ?? '') . '"></div>';
    echo '<div class="form-group"><label>Bank</label><input name="bank_name" value="' . hv_h($trust['bank_name'] ?? '') . '"></div>';
    echo '<div class="form-group"><label>IBAN</label><input name="iban" value="' . hv_h($trust['iban'] ?? '') . '"></div>';
    echo '<div class="form-group"><label>BIC</label><input name="bic" value="' . hv_h($trust['bic'] ?? '') . '"></div></div>';
    echo '<div class="form-group"><label>Notiz</label><textarea name="notes" rows="2">' . hv_h($trust['notes'] ?? '') . '</textarea></div>';
    echo '<button class="btn btn-primary" type="submit">Treuhandkonto speichern</button></form></div>';

    echo '<div class="form-section"><h3>Rücklage</h3><p>Stand: <strong>' . hv_h(Hv::euro(Hv::reserveBalance($id))) . '</strong></p>';
    echo '<table class="data-table"><thead><tr><th>Datum</th><th>Art</th><th>Betrag</th><th>Notiz</th></tr></thead><tbody>';
    foreach (db()->fetchAll('SELECT * FROM hv_reserves WHERE weg_id = ? ORDER BY entry_date DESC, id DESC', [$id]) as $entry) {
        echo '<tr><td>' . hv_h($entry['entry_date']) . '</td><td>' . hv_h($entry['direction'] === 'entnahme' ? 'Entnahme' : 'Zuführung') . '</td>';
        echo '<td>' . hv_h(Hv::euro($entry['amount'])) . '</td><td>' . hv_h($entry['note'] ?? '') . '</td></tr>';
    }
    echo '</tbody></table>';
    echo '<form method="post"><input type="hidden" name="csrf" value="' . hv_h(hv_csrf()) . '"><input type="hidden" name="action" value="reserve"><input type="hidden" name="weg_id" value="' . $id . '">';
    echo '<div class="form-row"><div class="form-group"><label>Datum</label><input type="date" name="entry_date" value="' . date('Y-m-d') . '"></div>';
    echo '<div class="form-group"><label>Art</label><select name="direction"><option value="zufuehrung">Zuführung</option><option value="entnahme">Entnahme</option></select></div>';
    echo '<div class="form-group"><label>Betrag</label><input name="amount" required></div>';
    echo '<div class="form-group"><label>Notiz</label><input name="note"></div></div>';
    echo '<button class="btn btn-primary" type="submit">Rücklage buchen</button></form></div>';

    echo '<div class="form-section"><h3>Tops</h3><ul>';
    foreach (Hv::topsOf($id) as $top) {
        echo '<li><a href="einheit.php?id=' . (int) $top['id'] . '">' . hv_h(Sorglos24::customerLabel($top)) . '</a></li>';
    }
    echo '</ul></div>';
}
hv_end();
