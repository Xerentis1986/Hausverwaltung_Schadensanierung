<?php
require __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../sorglos24/sorglos24.class.php';
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        hv_check();
        $action = (string) ($_POST['action'] ?? '');
        if ($action === 'plan') {
            $lines = [];
            $types = $_POST['cost_type'] ?? [];
            $keys = $_POST['distribution_key'] ?? [];
            $amounts = $_POST['amount'] ?? [];
            if (is_array($types)) {
                foreach ($types as $i => $type) {
                    $lines[] = ['cost_type' => $type, 'distribution_key' => $keys[$i] ?? 'nutzwert', 'amount' => $amounts[$i] ?? 0];
                }
            }
            $id = Hv::saveBudget($_POST, $lines);
            hv_flash('ok', 'Wirtschaftsplan gespeichert.');
            hv_redirect('abrechnung.php?plan=' . $id);
        } elseif ($action === 'hausgeld') {
            $n = Hv::createHausgeldCharges((int) ($_POST['budget_id'] ?? 0), (int) ($_POST['month'] ?? 0));
            hv_flash('ok', $n . ' Hausgeld-Sollstellungen gespeichert.');
        } elseif ($action === 'miete') {
            $n = Hv::createRentCharges((int) ($_POST['weg_id'] ?? 0), (int) ($_POST['year'] ?? date('Y')), (int) ($_POST['month'] ?? date('n')));
            hv_flash('ok', $n . ' Miet-Sollstellungen gespeichert.');
        } elseif ($action === 'paid') {
            Hv::markChargePaid((int) ($_POST['charge_id'] ?? 0));
            hv_flash('ok', 'Posten als bezahlt gespeichert.');
        } elseif ($action === 'settlement') {
            $id = Hv::saveSettlement($_POST);
            hv_flash('ok', 'Abrechnung angelegt.');
            hv_redirect('abrechnung.php?ab=' . $id);
        } elseif ($action === 'line') {
            Hv::addSettlementLine($_POST);
            hv_flash('ok', 'Kostenzeile gespeichert.');
            hv_redirect('abrechnung.php?ab=' . (int) $_POST['settlement_id']);
        } elseif ($action === 'import') {
            $n = Hv::importExpenseLines((int) ($_POST['settlement_id'] ?? 0));
            hv_flash('ok', $n . ' Zeilen aus Eingangsrechnungen übernommen.');
            hv_redirect('abrechnung.php?ab=' . (int) $_POST['settlement_id']);
        } elseif ($action === 'calc') {
            Hv::calculateSettlement((int) ($_POST['settlement_id'] ?? 0));
            hv_flash('ok', 'Verteilung berechnet.');
            hv_redirect('abrechnung.php?ab=' . (int) $_POST['settlement_id']);
        } elseif ($action === 'invoice') {
            Hv::bookExpense($_POST);
            hv_flash('ok', 'Eingangsrechnung dem Haus zugeordnet.');
        }
        hv_redirect('abrechnung.php');
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}
hv_begin('Abrechnung');
hv_nav('abrechnung');
hv_alerts();
if ($error !== '') {
    echo '<div class="alert alert-error">' . hv_h($error) . '</div>';
}
$wegs = Hv::customersOf('weg');
$wegOptions = '';
foreach ($wegs as $weg) {
    $wegOptions .= '<option value="' . (int) $weg['id'] . '">' . hv_h(Sorglos24::customerLabel($weg)) . '</option>';
}
echo '<div class="form-section"><h3>Wirtschaftsplan</h3><form method="post"><input type="hidden" name="csrf" value="' . hv_h(hv_csrf()) . '"><input type="hidden" name="action" value="plan">';
echo '<div class="form-row"><div class="form-group"><label>WEG</label><select name="weg_id" required>' . $wegOptions . '</select></div>';
echo '<div class="form-group"><label>Jahr</label><input name="year" value="' . date('Y') . '"></div><div class="form-group"><label>Titel</label><input name="title" placeholder="Wirtschaftsplan"></div></div>';
echo '<div class="form-row"><div class="form-group"><label>Kostenart</label><select name="cost_type[]">';
foreach (Hv::COST_TYPES as $key => $label) {
    echo '<option value="' . hv_h($key) . '">' . hv_h($label) . '</option>';
}
echo '</select></div><div class="form-group"><label>Schlüssel</label><select name="distribution_key[]">';
foreach (Hv::DIST_KEYS as $key => $label) {
    echo '<option value="' . hv_h($key) . '">' . hv_h($label) . '</option>';
}
echo '</select></div><div class="form-group"><label>Planbetrag</label><input name="amount[]" required></div></div>';
echo '<button class="btn btn-primary" type="submit">Plan speichern</button></form>';
echo '<table class="data-table"><thead><tr><th>Plan</th><th>Jahr</th><th></th></tr></thead><tbody>';
foreach (db()->fetchAll('SELECT b.*, c.company_name FROM hv_budgets b LEFT JOIN customers c ON c.id = b.weg_id ORDER BY b.id DESC LIMIT 20') as $plan) {
    echo '<tr><td>' . hv_h($plan['title']) . '</td><td>' . (int) $plan['year'] . '</td><td>';
    echo '<form method="post"><input type="hidden" name="csrf" value="' . hv_h(hv_csrf()) . '"><input type="hidden" name="action" value="hausgeld"><input type="hidden" name="budget_id" value="' . (int) $plan['id'] . '">';
    echo '<input name="month" value="' . date('n') . '" style="width:4em"> <button class="btn btn-secondary" type="submit">Sollstellung Hausgeld</button></form></td></tr>';
}
echo '</tbody></table></div>';
echo '<div class="form-section"><h3>Miete aus Vertrag</h3><form method="post"><input type="hidden" name="csrf" value="' . hv_h(hv_csrf()) . '"><input type="hidden" name="action" value="miete">';
echo '<div class="form-row"><div class="form-group"><label>WEG</label><select name="weg_id">' . $wegOptions . '</select></div>';
echo '<div class="form-group"><label>Jahr</label><input name="year" value="' . date('Y') . '"></div><div class="form-group"><label>Monat</label><input name="month" value="' . date('n') . '"></div></div>';
echo '<button class="btn btn-primary" type="submit">Miet-Sollstellung speichern</button></form></div>';
echo '<div class="form-section"><h3>Offene Posten</h3><table class="data-table"><thead><tr><th>Zeitraum</th><th>Art</th><th>Offen</th><th>Zahler</th><th></th></tr></thead><tbody>';
foreach (db()->fetchAll("SELECT * FROM hv_charges WHERE status <> 'bezahlt' ORDER BY due_date, id LIMIT 50") as $charge) {
    echo '<tr><td>' . (int) $charge['period_month'] . '/' . (int) $charge['period_year'] . '</td><td>' . hv_h($charge['kind']) . '</td><td>' . hv_h(Hv::euro($charge['open_amount'])) . '</td><td>' . hv_h($charge['payer_label'] ?? '') . '</td><td>';
    echo '<form method="post"><input type="hidden" name="csrf" value="' . hv_h(hv_csrf()) . '"><input type="hidden" name="action" value="paid"><input type="hidden" name="charge_id" value="' . (int) $charge['id'] . '"><button class="btn btn-secondary" type="submit">bezahlt</button></form></td></tr>';
}
echo '</tbody></table></div>';
$abId = (int) ($_GET['ab'] ?? 0);
echo '<div class="form-section"><h3>Jahres- und Betriebskostenabrechnung</h3><form method="post"><input type="hidden" name="csrf" value="' . hv_h(hv_csrf()) . '"><input type="hidden" name="action" value="settlement">';
echo '<div class="form-row"><div class="form-group"><label>WEG</label><select name="weg_id">' . $wegOptions . '</select></div><div class="form-group"><label>Jahr</label><input name="year" value="' . date('Y') . '"></div>';
echo '<div class="form-group"><label>Art</label><select name="kind"><option value="weg">WEG Jahresabrechnung</option><option value="miete">Betriebskosten Miete</option></select></div></div>';
echo '<button class="btn btn-primary" type="submit">Abrechnung anlegen</button></form>';
if ($abId > 0) {
    $set = db()->fetchOne('SELECT * FROM hv_settlements WHERE id = ?', [$abId]);
    if ($set) {
        echo '<h3>' . hv_h($set['title']) . '</h3>';
        echo '<form method="post"><input type="hidden" name="csrf" value="' . hv_h(hv_csrf()) . '"><input type="hidden" name="action" value="line"><input type="hidden" name="settlement_id" value="' . $abId . '">';
        echo '<div class="form-row"><div class="form-group"><select name="cost_type">';
        foreach (Hv::COST_TYPES as $key => $label) {
            echo '<option value="' . $key . '">' . hv_h($label) . '</option>';
        }
        echo '</select></div><div class="form-group"><select name="distribution_key">';
        foreach (Hv::DIST_KEYS as $key => $label) {
            echo '<option value="' . $key . '">' . hv_h($label) . '</option>';
        }
        echo '</select></div><div class="form-group"><input name="actual_amount" placeholder="Ist-Betrag"></div></div>';
        echo '<label><input type="checkbox" name="is_heating" value="1"> Heizung getrennt</label> ';
        echo '<label><input type="checkbox" name="not_allocatable" value="1"> nicht umlagefähig</label>';
        echo '<button class="btn btn-secondary" type="submit">Zeile speichern</button></form>';
        echo '<form method="post"><input type="hidden" name="csrf" value="' . hv_h(hv_csrf()) . '"><input type="hidden" name="settlement_id" value="' . $abId . '"><button class="btn btn-secondary" name="action" value="import" type="submit">Aus Eingangsrechnungen</button> <button class="btn btn-primary" name="action" value="calc" type="submit">Verteilen</button></form>';
        echo '<p><a href="pdf.php?art=abrechnung&id=' . $abId . '">PDF</a></p>';
        echo '<table class="data-table"><thead><tr><th>Zahler</th><th>Kosten</th><th>Heizung</th><th>Akonto</th><th>Saldo</th></tr></thead><tbody>';
        foreach (db()->fetchAll('SELECT * FROM hv_settlement_results WHERE settlement_id = ?', [$abId]) as $result) {
            echo '<tr><td>' . hv_h($result['owner_label']) . '</td><td>' . hv_h(Hv::euro($result['cost_share'])) . '</td><td>' . hv_h(Hv::euro($result['heating_share'])) . '</td><td>' . hv_h(Hv::euro($result['advance'])) . '</td><td>' . hv_h(Hv::euro($result['balance'])) . '</td></tr>';
        }
        echo '</tbody></table>';
    }
}
echo '</div>';
echo '<div class="form-section"><h3>Eingangsrechnung dem Haus zuordnen</h3><form method="post"><input type="hidden" name="csrf" value="' . hv_h(hv_csrf()) . '"><input type="hidden" name="action" value="invoice">';
echo '<div class="form-row"><div class="form-group"><label>WEG</label><select name="weg_id">' . $wegOptions . '</select></div>';
echo '<div class="form-group"><label>Kostenart</label><select name="hv_cost_type">';
foreach (Hv::COST_TYPES as $key => $label) {
    echo '<option value="' . $key . '">' . hv_h($label) . '</option>';
}
echo '</select></div><div class="form-group"><label>Lieferant</label><input name="supplier_name"></div>';
echo '<div class="form-group"><label>Betrag</label><input name="amount" required></div><div class="form-group"><label>Datum</label><input type="date" name="expense_date" value="' . date('Y-m-d') . '"></div></div>';
echo '<div class="form-group"><label>Text</label><input name="description" required></div><label><input type="checkbox" name="hv_is_heating" value="1"> Heizung</label>';
echo '<button class="btn btn-primary" type="submit">Rechnung speichern</button></form></div>';
hv_end();
