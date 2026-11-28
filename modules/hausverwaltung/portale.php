<?php
require __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../sorglos24/sorglos24.class.php';

$error = '';
$editId = (int) ($_GET['id'] ?? 0);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        hv_check();
        $action = (string) ($_POST['action'] ?? 'save');
        if ($action === 'finance') {
            Hv::setFinanceVisible((int) ($_POST['id'] ?? 0), !empty($_POST['finance_visible']));
            hv_flash('ok', 'Berechtigung gespeichert.');
            hv_redirect('portale.php');
        }
        $plain = (string) ($_POST['password'] ?? '');
        $id = Hv::savePortalAccount($_POST, (int) ($_POST['id'] ?? 0));
        if ($plain !== '') {
            hv_secret($plain);
        }
        hv_flash('ok', 'Portalzugang gespeichert.');
        hv_redirect('portale.php?id=' . $id);
    } catch (Exception $e) {
        $error = $e->getMessage();
        $editId = (int) ($_POST['id'] ?? $editId);
    }
}
$edit = $editId > 0
    ? (db()->fetchOne('SELECT * FROM hv_portal_accounts WHERE id = ?', [$editId]) ?: [])
    : [];
hv_begin('Portale');
hv_nav('portale');
hv_alerts();
if ($error !== '') {
    echo '<div class="alert alert-error">' . hv_h($error) . '</div>';
}
echo '<p>Einstieg: <a href="/portal/login.php">/portal/login.php</a>. Mieter und Eigentümer: <a href="/hausportal/login.php">/hausportal/login.php</a>. Professionisten: <a href="/professionist/login.php">/professionist/login.php</a>.</p>';
echo '<div class="form-section"><table class="data-table"><thead><tr><th>Benutzer</th><th>Rolle</th><th>Einheit</th><th>Finanzen</th><th></th></tr></thead><tbody>';
foreach (db()->fetchAll('SELECT * FROM hv_portal_accounts ORDER BY username') as $row) {
    echo '<tr><td>' . hv_h($row['username']) . '</td><td>' . hv_h($row['role'] === 'mieter' ? 'Mieter' : 'Eigentümer') . '</td>';
    echo '<td>' . hv_h((int) $row['unit_id'] > 0 ? Sorglos24::customerLabel(Hv::customer((int) $row['unit_id']) ?: []) : '') . '</td><td>';
    echo '<form method="post"><input type="hidden" name="csrf" value="' . hv_h(hv_csrf()) . '"><input type="hidden" name="action" value="finance"><input type="hidden" name="id" value="' . (int) $row['id'] . '">';
    echo '<input type="hidden" name="finance_visible" value="0">';
    echo '<label><input type="checkbox" name="finance_visible" value="1"' . (!empty($row['finance_visible']) ? ' checked' : '') . '> Finanzen sichtbar</label> ';
    echo '<button class="btn btn-secondary" type="submit">setzen</button></form></td>';
    echo '<td><a class="btn btn-secondary" href="portale.php?id=' . (int) $row['id'] . '">Top zuweisen</a></td></tr>';
}
echo '</tbody></table></div>';

$isEdit = !empty($edit);
echo '<div class="form-section"><h3>' . ($isEdit ? 'Portalzugang bearbeiten' : 'Zugang anlegen') . '</h3>';
echo '<form method="post"><input type="hidden" name="csrf" value="' . hv_h(hv_csrf()) . '"><input type="hidden" name="action" value="save">';
echo '<input type="hidden" name="id" value="' . (int) ($edit['id'] ?? 0) . '">';
echo '<input type="hidden" name="is_active" value="1">';
echo '<div class="form-row"><div class="form-group"><label>Rolle</label><select name="role">';
foreach (['mieter' => 'Mieter', 'eigentuemer' => 'Eigentümer'] as $key => $label) {
    $sel = ((string) ($edit['role'] ?? 'mieter') === $key) ? ' selected' : '';
    echo '<option value="' . hv_h($key) . '"' . $sel . '>' . hv_h($label) . '</option>';
}
echo '</select></div>';
echo '<div class="form-group"><label>Top</label><select name="unit_id"><option value="">—</option>';
foreach (Hv::customersOf('top') as $top) {
    $sel = ((int) ($edit['unit_id'] ?? 0) === (int) $top['id']) ? ' selected' : '';
    echo '<option value="' . (int) $top['id'] . '"' . $sel . '>' . hv_h(Sorglos24::customerLabel($top)) . '</option>';
}
echo '</select></div>';
echo '<div class="form-group"><label>oder nur WEG</label><select name="weg_id"><option value="">—</option>';
foreach (Hv::customersOf('weg') as $weg) {
    $sel = ((int) ($edit['weg_id'] ?? 0) === (int) $weg['id']) ? ' selected' : '';
    echo '<option value="' . (int) $weg['id'] . '"' . $sel . '>' . hv_h(Sorglos24::customerLabel($weg)) . '</option>';
}
echo '</select></div></div>';
echo '<div class="form-row"><div class="form-group"><label>Benutzername</label><input name="username" required value="' . hv_h($edit['username'] ?? '') . '"></div>';
echo '<div class="form-group"><label>' . ($isEdit ? 'Neues Passwort (optional)' : 'Startpasswort') . '</label>';
echo '<input name="password"' . ($isEdit ? '' : ' required') . ' autocomplete="new-password"></div></div>';
echo '<p class="hint">Mieter mit zugewiesenem Top können im Hausportal Schäden melden, ohne Genossenschaft/WEG/Top zu wählen. Das Passwort wird gehasht gespeichert' . ($isEdit ? '' : ' und nur jetzt im Klartext gezeigt') . '. Finanzen bleiben verborgen, bis die Berechtigung gesetzt wird.</p>';
echo '<button class="btn btn-primary" type="submit">Zugang speichern</button>';
if ($isEdit) {
    echo ' <a class="btn btn-secondary" href="portale.php">Abbrechen</a>';
}
echo '</form></div>';
hv_end();
