<?php
require __DIR__ . '/bootstrap.php';

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        hv_check();
        $plain = (string) ($_POST['portal_password'] ?? '');
        $id = Hv::saveProfessional($_POST, (int) ($_POST['id'] ?? 0));
        if ($plain !== '') {
            hv_secret($plain);
        }
        hv_flash('ok', 'Professionist gespeichert.');
        hv_redirect('professionisten.php?id=' . $id);
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}
$editId = (int) ($_GET['id'] ?? 0);
$edit = $editId > 0 ? db()->fetchOne('SELECT * FROM hv_professionals WHERE id = ?', [$editId]) : null;
hv_begin('Professionisten');
hv_nav('professionisten');
hv_alerts();
if ($error !== '') {
    echo '<div class="alert alert-error">' . hv_h($error) . '</div>';
}
echo '<div class="form-section"><table class="data-table"><thead><tr><th>Firma</th><th>Gewerk</th><th>Zugang</th><th>Aktiv</th></tr></thead><tbody>';
foreach (db()->fetchAll('SELECT * FROM hv_professionals ORDER BY company_name') as $row) {
    echo '<tr><td><a href="professionisten.php?id=' . (int) $row['id'] . '">' . hv_h($row['company_name']) . '</a></td>';
    echo '<td>' . hv_h($row['trade']) . '</td><td>' . hv_h($row['portal_username'] ?? '') . '</td><td>' . (!empty($row['is_active']) ? 'ja' : 'nein') . '</td></tr>';
}
echo '</tbody></table></div>';
$val = $edit ?: [];
echo '<div class="form-section"><h3>' . ($edit ? 'Professionist bearbeiten' : 'Professionist anlegen') . '</h3>';
echo '<form method="post"><input type="hidden" name="csrf" value="' . hv_h(hv_csrf()) . '"><input type="hidden" name="id" value="' . (int) ($val['id'] ?? 0) . '">';
echo '<input type="hidden" name="is_active" value="0">';
echo '<div class="form-row"><div class="form-group"><label>Firma</label><input name="company_name" required value="' . hv_h($val['company_name'] ?? '') . '"></div>';
echo '<div class="form-group"><label>Ansprechpartner</label><input name="contact_name" value="' . hv_h($val['contact_name'] ?? '') . '"></div>';
echo '<div class="form-group"><label>Gewerk</label><select name="trade">';
foreach (Hv::TRADES as $trade) {
    $sel = ($val['trade'] ?? '') === $trade ? ' selected' : '';
    echo '<option' . $sel . '>' . hv_h($trade) . '</option>';
}
echo '</select></div></div>';
echo '<div class="form-row"><div class="form-group"><label>E-Mail</label><input name="email" value="' . hv_h($val['email'] ?? '') . '"></div>';
echo '<div class="form-group"><label>Telefon</label><input name="phone" value="' . hv_h($val['phone'] ?? '') . '"></div>';
echo '<div class="form-group"><label>Ort</label><input name="city" value="' . hv_h($val['city'] ?? '') . '"></div></div>';
echo '<div class="form-row"><div class="form-group"><label>Portal-Benutzername</label><input name="portal_username" value="' . hv_h($val['portal_username'] ?? '') . '"></div>';
echo '<div class="form-group"><label>Startpasswort</label><input name="portal_password" autocomplete="new-password"><p class="hint">Leer lassen, um das bestehende Passwort zu behalten. Ein neues Passwort wird nur einmal angezeigt.</p></div>';
echo '<div class="form-group"><label>Aktiv</label><input type="checkbox" name="is_active" value="1"' . (!isset($val['is_active']) || !empty($val['is_active']) ? ' checked' : '') . '></div></div>';
echo '<div class="form-group"><label>Notiz</label><textarea name="notes" rows="2">' . hv_h($val['notes'] ?? '') . '</textarea></div>';
echo '<p>Portal: <a href="/professionist/login.php">/professionist/login.php</a></p>';
echo '<button class="btn btn-primary" type="submit">Speichern</button></form></div>';
hv_end();
