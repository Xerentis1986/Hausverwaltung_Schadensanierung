<?php
require __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../sorglos24/sorglos24.class.php';
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        hv_check();
        $action = (string) ($_POST['action'] ?? '');
        if ($action === 'settings') {
            foreach (['interest_rate', 'creditor_name', 'creditor_iban', 'creditor_bic', 'creditor_scheme'] as $key) {
                Hv::saveSetting($key, trim((string) ($_POST[$key] ?? '')));
            }
            hv_flash('ok', 'Zahlungsdaten gespeichert.');
        } elseif ($action === 'mandate') {
            Hv::saveMandate($_POST);
            hv_flash('ok', 'SEPA-Mandat gespeichert.');
        } elseif ($action === 'sepa') {
            $xml = Hv::sepaXml(array_map('intval', (array) ($_POST['charge_ids'] ?? [])));
            header('Content-Type: application/xml; charset=UTF-8');
            header('Content-Disposition: attachment; filename="pain008.xml"');
            echo $xml;
            exit;
        } elseif ($action === 'csv') {
            $file = $_FILES['csv'] ?? null;
            if (!$file || (int) ($file['error'] ?? 1) !== UPLOAD_ERR_OK) {
                throw new Exception('Die CSV fehlt.');
            }
            $csv = (string) file_get_contents((string) $file['tmp_name']);
            $id = Hv::importBankCsv((string) ($file['name'] ?? 'import.csv'), $csv);
            hv_flash('ok', 'Kontoauszug importiert (Lauf ' . $id . ').');
        } elseif ($action === 'dunning') {
            $id = Hv::runDunning((string) ($_POST['note'] ?? ''));
            hv_flash('ok', 'Mahnlauf ' . $id . ' über rückständige Vorschreibungen gespeichert.');
        } elseif ($action === 'rate') {
            Hv::addInstallment($_POST);
            hv_flash('ok', 'Ratenplan gespeichert.');
        }
        hv_redirect('zahlungen.php');
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}
hv_begin('Zahlungen');
hv_nav('zahlungen');
hv_alerts();
if ($error !== '') {
    echo '<div class="alert alert-error">' . hv_h($error) . '</div>';
}
echo '<div class="form-section"><h3>Gläubiger und Verzugszins</h3><p class="hint">Es wird nur eine SEPA-Datei erzeugt, kein echter Bankeinzug. Der Zinssatz gilt für Hausgeld und Miete, nicht für Verkaufsrechnungen.</p>';
echo '<form method="post"><input type="hidden" name="csrf" value="' . hv_h(hv_csrf()) . '"><input type="hidden" name="action" value="settings">';
echo '<div class="form-row"><div class="form-group"><label>Zinssatz %</label><input name="interest_rate" value="' . hv_h(Hv::setting('interest_rate', '4')) . '"></div>';
echo '<div class="form-group"><label>Gläubiger</label><input name="creditor_name" value="' . hv_h(Hv::setting('creditor_name')) . '"></div>';
echo '<div class="form-group"><label>IBAN</label><input name="creditor_iban" value="' . hv_h(Hv::setting('creditor_iban')) . '"></div>';
echo '<div class="form-group"><label>BIC</label><input name="creditor_bic" value="' . hv_h(Hv::setting('creditor_bic')) . '"></div>';
echo '<div class="form-group"><label>Gläubiger-ID</label><input name="creditor_scheme" value="' . hv_h(Hv::setting('creditor_scheme')) . '"></div></div>';
echo '<button class="btn btn-primary" type="submit">Speichern</button></form></div>';
$tops = Hv::customersOf('top');
echo '<div class="form-section"><h3>SEPA-Mandat je Zahler</h3><form method="post"><input type="hidden" name="csrf" value="' . hv_h(hv_csrf()) . '"><input type="hidden" name="action" value="mandate">';
echo '<div class="form-row"><div class="form-group"><label>Top</label><select name="unit_id">';
foreach ($tops as $top) {
    echo '<option value="' . (int) $top['id'] . '">' . hv_h(Sorglos24::customerLabel($top)) . '</option>';
}
echo '</select></div><div class="form-group"><label>Zahler</label><input name="debtor_name" required></div>';
echo '<div class="form-group"><label>IBAN</label><input name="iban" required></div><div class="form-group"><label>Mandatsreferenz</label><input name="mandate_ref" required></div>';
echo '<div class="form-group"><label>Unterschrift</label><input type="date" name="signed_on" value="' . date('Y-m-d') . '"></div></div>';
echo '<button class="btn btn-primary" type="submit">Mandat speichern</button></form></div>';
echo '<div class="form-section"><h3>Lastschrift-Datei aus offenen Sollstellungen</h3><form method="post"><input type="hidden" name="csrf" value="' . hv_h(hv_csrf()) . '"><input type="hidden" name="action" value="sepa">';
$open = db()->fetchAll("SELECT * FROM hv_charges WHERE status <> 'bezahlt' AND open_amount > 0 ORDER BY id DESC LIMIT 30");
if (!$open) {
    echo '<p>Keine offenen Posten.</p>';
}
foreach ($open as $charge) {
    echo '<label><input type="checkbox" name="charge_ids[]" value="' . (int) $charge['id'] . '"> ' . hv_h(($charge['description'] ?? '') . ' ' . Hv::euro($charge['open_amount'])) . '</label>';
}
echo '<button class="btn btn-primary" type="submit">pain.008 herunterladen</button></form></div>';
echo '<div class="form-section"><h3>Kontoauszug</h3><p class="hint">CSV mit Datum, Betrag, Verwendungszweck und Name. Zuordnung, wenn Betrag und Text zum offenen Posten passen.</p>';
echo '<form method="post" enctype="multipart/form-data"><input type="hidden" name="csrf" value="' . hv_h(hv_csrf()) . '"><input type="hidden" name="action" value="csv"><input type="file" name="csv" accept=".csv,text/csv" required><button class="btn btn-primary" type="submit">Importieren</button></form></div>';
echo '<div class="form-section"><h3>Mahnlauf</h3><form method="post"><input type="hidden" name="csrf" value="' . hv_h(hv_csrf()) . '"><input type="hidden" name="action" value="dunning">';
echo '<div class="form-group"><label>Notiz</label><input name="note"></div><button class="btn btn-primary" type="submit">Rückstände mahnen</button></form>';
echo '<h3>Ratenvereinbarung</h3><form method="post"><input type="hidden" name="csrf" value="' . hv_h(hv_csrf()) . '"><input type="hidden" name="action" value="rate">';
echo '<div class="form-row"><div class="form-group"><label>Posten</label><select name="charge_id">';
foreach ($open as $charge) {
    echo '<option value="' . (int) $charge['id'] . '">' . (int) $charge['id'] . ' · ' . hv_h(Hv::euro($charge['open_amount'])) . '</option>';
}
echo '</select></div><div class="form-group"><label>fällig</label><input type="date" name="due_date" required></div><div class="form-group"><label>Betrag</label><input name="amount" required></div><div class="form-group"><label>Notiz</label><input name="note"></div></div>';
echo '<button class="btn btn-secondary" type="submit">Rate speichern</button></form></div>';
hv_end();
