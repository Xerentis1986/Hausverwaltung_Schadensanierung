<?php
require __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../sorglos24/sorglos24.class.php';
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        hv_check();
        $action = (string) ($_POST['action'] ?? '');
        if ($action === 'assembly') {
            $id = Hv::saveAssembly($_POST, (int) ($_POST['assembly_id'] ?? 0));
            hv_flash('ok', 'Versammlung gespeichert.');
            hv_redirect('versammlung.php?id=' . $id);
        } elseif ($action === 'resolution') {
            Hv::saveResolution($_POST);
            hv_flash('ok', 'Beschluss gespeichert.');
            hv_redirect('versammlung.php?id=' . (int) ($_POST['assembly_id'] ?? 0));
        } elseif ($action === 'document') {
            Hv::saveDocument($_POST);
            hv_flash('ok', 'Dokument ohne Preise gespeichert.');
        } elseif ($action === 'done') {
            db()->update('hv_resolutions', ['status' => 'erledigt'], 'id = ?', [(int) ($_POST['resolution_id'] ?? 0)]);
            hv_flash('ok', 'Beschluss erledigt.');
        }
        hv_redirect('versammlung.php');
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}
hv_begin('Versammlung');
hv_nav('versammlung');
hv_alerts();
if ($error !== '') {
    echo '<div class="alert alert-error">' . hv_h($error) . '</div>';
}
$wegs = Hv::customersOf('weg');
$wegOptions = '';
foreach ($wegs as $weg) {
    $wegOptions .= '<option value="' . (int) $weg['id'] . '">' . hv_h(Sorglos24::customerLabel($weg)) . '</option>';
}
$id = (int) ($_GET['id'] ?? 0);
$meeting = $id > 0 ? db()->fetchOne('SELECT * FROM hv_assemblies WHERE id = ?', [$id]) : null;
echo '<div class="form-section"><h3>Eigentümerversammlung</h3><form method="post"><input type="hidden" name="csrf" value="' . hv_h(hv_csrf()) . '"><input type="hidden" name="action" value="assembly"><input type="hidden" name="assembly_id" value="' . (int) ($meeting['id'] ?? 0) . '">';
echo '<div class="form-row"><div class="form-group"><label>WEG</label><select name="weg_id">' . $wegOptions . '</select></div>';
echo '<div class="form-group"><label>Datum</label><input type="date" name="meeting_date" value="' . hv_h($meeting['meeting_date'] ?? date('Y-m-d')) . '"></div>';
echo '<div class="form-group"><label>Ort</label><input name="location" value="' . hv_h($meeting['location'] ?? '') . '"></div></div>';
echo '<div class="form-group"><label>Einladung</label><textarea name="invitation_text" rows="3">' . hv_h($meeting['invitation_text'] ?? '') . '</textarea></div>';
echo '<div class="form-group"><label>Tagesordnung</label><textarea name="agenda" rows="3">' . hv_h($meeting['agenda'] ?? '') . '</textarea></div>';
echo '<div class="form-group"><label>Anwesenheit</label><textarea name="attendance" rows="2">' . hv_h($meeting['attendance'] ?? '') . '</textarea></div>';
echo '<div class="form-group"><label>Protokoll</label><textarea name="protocol" rows="4">' . hv_h($meeting['protocol'] ?? '') . '</textarea></div>';
echo '<button class="btn btn-primary" type="submit">Versammlung speichern</button></form></div>';
if ($meeting) {
    echo '<div class="form-section"><h3>Beschluss aus dieser Versammlung</h3><form method="post"><input type="hidden" name="csrf" value="' . hv_h(hv_csrf()) . '"><input type="hidden" name="action" value="resolution"><input type="hidden" name="assembly_id" value="' . $id . '"><input type="hidden" name="weg_id" value="' . (int) $meeting['weg_id'] . '">';
    echo '<div class="form-group"><label>Wortlaut</label><textarea name="wording" rows="3" required></textarea></div>';
    echo '<div class="form-row"><div class="form-group"><label>Mehrheit</label><input name="majority" placeholder="z. B. Stimmenmehrheit"></div><div class="form-group"><label>Datum</label><input type="date" name="resolution_date" value="' . hv_h($meeting['meeting_date'] ?? '') . '"></div></div>';
    echo '<button class="btn btn-primary" type="submit">Beschluss anlegen</button></form></div>';
}
echo '<div class="form-section"><h3>Beschlussregister</h3><table class="data-table"><thead><tr><th>Datum</th><th>Wortlaut</th><th>Mehrheit</th><th>Status</th></tr></thead><tbody>';
foreach (db()->fetchAll('SELECT * FROM hv_resolutions ORDER BY id DESC LIMIT 30') as $res) {
    echo '<tr><td>' . hv_h($res['resolution_date'] ?? '') . '</td><td>' . hv_h($res['wording']) . '</td><td>' . hv_h($res['majority'] ?? '') . '</td><td>' . hv_h($res['status']);
    if ((string) $res['status'] === 'offen') {
        echo ' <form method="post" style="display:inline"><input type="hidden" name="csrf" value="' . hv_h(hv_csrf()) . '"><input type="hidden" name="action" value="done"><input type="hidden" name="resolution_id" value="' . (int) $res['id'] . '"><button class="btn btn-secondary" type="submit">erledigt</button></form>';
    }
    echo '</td></tr>';
}
echo '</tbody></table></div>';
echo '<div class="form-section"><h3>Dokument ohne Preise</h3><form method="post"><input type="hidden" name="csrf" value="' . hv_h(hv_csrf()) . '"><input type="hidden" name="action" value="document">';
echo '<div class="form-row"><div class="form-group"><label>WEG</label><select name="weg_id">' . $wegOptions . '</select></div>';
echo '<div class="form-group"><label>Art</label><select name="doc_type"><option value="hausordnung">Hausordnung</option><option value="protokoll">Protokoll</option><option value="sonstiges">Sonstiges</option></select></div>';
echo '<div class="form-group"><label>Titel</label><input name="title" required></div></div>';
echo '<div class="form-group"><label>Text</label><textarea name="body" rows="4"></textarea></div><button class="btn btn-primary" type="submit">Dokument speichern</button></form></div>';
hv_end();
