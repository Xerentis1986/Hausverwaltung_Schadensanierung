<?php
require __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../sorglos24/sorglos24.class.php';

$error = '';
$id = (int) ($_GET['id'] ?? 0);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        hv_check();
        $action = (string) ($_POST['action'] ?? '');
        if ($action === 'create') {
            $id = Hv::createCase(array_merge($_POST, [
                'reporter_role' => 'verwaltung',
                'reporter_name' => 'Verwaltung',
            ]));
            if (!empty($_FILES['photos'])) {
                Hv::storeUploads($id, null, 'verwaltung', $_FILES['photos']);
            }
            hv_flash('ok', 'Vorgang gespeichert.');
            hv_redirect('schaden.php?id=' . $id);
        }
        $id = (int) ($_POST['case_id'] ?? $id);
        if ($action === 'save') {
            Hv::updateCaseAdmin($id, $_POST);
            hv_flash('ok', 'Vorgang gespeichert.');
        } elseif ($action === 'upload') {
            Hv::storeUploads($id, null, 'verwaltung', $_FILES['photos'] ?? []);
            hv_flash('ok', 'Fotos gespeichert.');
        } elseif ($action === 'request') {
            Hv::sendRequest($id, (int) ($_POST['professional_id'] ?? 0), (string) ($_POST['message'] ?? ''), (string) ($_POST['appointment_proposal'] ?? ''));
            hv_flash('ok', 'Anfrage gesendet.');
        } elseif ($action === 'commission') {
            Hv::commissionRequest((int) ($_POST['request_id'] ?? 0));
            hv_flash('ok', 'Auftrag erteilt.');
        } elseif ($action === 'message') {
            $user = Auth::getCurrentUser();
            $name = trim(((string) ($user['first_name'] ?? '')) . ' ' . ((string) ($user['last_name'] ?? '')));
            Hv::addMessage($id, 'verwaltung', $name !== '' ? $name : 'Verwaltung', (string) ($_POST['body'] ?? ''));
            hv_flash('ok', 'Nachricht gespeichert.');
        }
        hv_redirect('schaden.php?id=' . $id);
    } catch (Exception $e) {
        $error = $e->getMessage();
        $id = (int) ($_POST['case_id'] ?? $id);
    }
}

$case = $id > 0 ? Hv::case($id) : null;
hv_begin($case ? (string) $case['case_number'] : 'Neuer Vorgang');
hv_nav('schaeden');
hv_alerts();
if ($error !== '') {
    echo '<div class="alert alert-error">' . hv_h($error) . '</div>';
}

$scopes = array_merge(Hv::customersOf('genossenschaft'), Hv::customersOf('weg'), Hv::customersOf('top'));
$selectedScope = 0;
if ($case) {
    $selectedScope = (int) ($case['unit_id'] ?: ($case['weg_id'] ?: $case['genossenschaft_id']));
}
$projects = db()->tableExists('projects')
    ? db()->fetchAll('SELECT id, project_number, name FROM projects ORDER BY id DESC LIMIT 200')
    : [];
$insurances = db()->fetchAll('SELECT i.*, c.company_name FROM hv_insurances i LEFT JOIN customers c ON c.id = i.weg_id ORDER BY i.id DESC');
$pros = db()->fetchAll('SELECT * FROM hv_professionals WHERE is_active = 1 ORDER BY company_name');

echo '<div class="form-section"><form method="post" enctype="multipart/form-data">';
echo '<input type="hidden" name="csrf" value="' . hv_h(hv_csrf()) . '">';
echo '<input type="hidden" name="action" value="' . ($case ? 'save' : 'create') . '">';
if ($case) {
    echo '<input type="hidden" name="case_id" value="' . (int) $case['id'] . '">';
}
echo '<div class="form-row"><div class="form-group"><label>Art</label><select name="kind">';
foreach (Hv::KINDS as $key => $label) {
    $sel = ($case['kind'] ?? 'schaden') === $key ? ' selected' : '';
    echo '<option value="' . hv_h($key) . '"' . $sel . '>' . hv_h($label) . '</option>';
}
echo '</select></div><div class="form-group"><label>WEG, Top oder Genossenschaft</label><select name="scope_id" required><option value="">—</option>';
foreach ($scopes as $scope) {
    $sel = $selectedScope === (int) $scope['id'] ? ' selected' : '';
    echo '<option value="' . (int) $scope['id'] . '"' . $sel . '>' . hv_h(Sorglos24::customerLabel($scope)) . '</option>';
}
echo '</select></div></div>';
echo '<div class="form-group"><label>Überschrift</label><input name="title" required value="' . hv_h($case['title'] ?? '') . '"></div>';
echo '<div class="form-group"><label>Beschreibung</label><textarea name="description" rows="4" required>' . hv_h($case['description'] ?? '') . '</textarea></div>';
echo '<div class="form-row"><div class="form-group"><label>Versicherung</label><select name="insurance_id"><option value="">—</option>';
foreach ($insurances as $ins) {
    $sel = (int) ($case['insurance_id'] ?? 0) === (int) $ins['id'] ? ' selected' : '';
    echo '<option value="' . (int) $ins['id'] . '"' . $sel . '>' . hv_h(trim((string) ($ins['company_name'] ?? '') . ' · ' . $ins['insurer'] . ' ' . ($ins['policy_number'] ?? ''))) . '</option>';
}
echo '</select></div><div class="form-group"><label>Schadennummer der Versicherung</label><input name="insurance_claim_no" value="' . hv_h($case['insurance_claim_no'] ?? '') . '"></div></div>';
echo '<div class="form-row"><div class="form-group"><label>Sanierungsprojekt</label><select name="project_id"><option value="">— keines —</option>';
foreach ($projects as $project) {
    $sel = (int) ($case['project_id'] ?? 0) === (int) $project['id'] ? ' selected' : '';
    echo '<option value="' . (int) $project['id'] . '"' . $sel . '>' . hv_h(trim((string) $project['project_number'] . ' ' . $project['name'])) . '</option>';
}
echo '</select><p class="hint">Verknüpfung über die Projektnummer. Das Sanierungsprojekt selbst bleibt unverändert.</p></div>';
echo '<div class="form-group"><label>Terminhinweis</label><input name="appointment_note" value="' . hv_h($case['appointment_note'] ?? '') . '"></div></div>';
if (!$case) {
    echo '<div class="form-group"><label>Fotos</label><input type="file" name="photos[]" accept="image/jpeg,image/png,image/webp" multiple></div>';
}
echo '<button class="btn btn-primary" type="submit">Speichern</button></form></div>';

if (!$case) {
    hv_end();
    exit;
}

if (!empty($case['project_id'])) {
    echo '<p><a class="btn btn-secondary" href="../projects/view.php?id=' . (int) $case['project_id'] . '">Sanierungsprojekt öffnen</a></p>';
}
echo '<div class="form-section"><h3>Fotos</h3><form method="post" enctype="multipart/form-data">';
echo '<input type="hidden" name="csrf" value="' . hv_h(hv_csrf()) . '"><input type="hidden" name="action" value="upload"><input type="hidden" name="case_id" value="' . $id . '">';
echo '<input type="file" name="photos[]" accept="image/jpeg,image/png,image/webp" multiple> <button class="btn btn-secondary" type="submit">Hochladen</button></form>';
foreach (db()->fetchAll('SELECT * FROM hv_damage_files WHERE case_id = ? ORDER BY id', [$id]) as $file) {
    echo '<p><a href="datei.php?id=' . (int) $file['id'] . '" target="_blank">' . hv_h($file['original_name'] ?: $file['stored_name']) . '</a> <img src="datei.php?id=' . (int) $file['id'] . '" alt="" style="max-width:160px;display:block;"></p>';
}
echo '</div>';

echo '<div class="form-section"><h3>Professionist anfragen</h3>';
$requests = db()->fetchAll('SELECT r.*, p.company_name, p.trade FROM hv_damage_requests r JOIN hv_professionals p ON p.id = r.professional_id WHERE r.case_id = ? ORDER BY r.id DESC', [$id]);
echo '<table class="data-table"><thead><tr><th>Firma</th><th>Gewerk</th><th>Status</th><th>Fortschritt</th><th></th></tr></thead><tbody>';
foreach ($requests as $req) {
    echo '<tr><td>' . hv_h($req['company_name']) . '</td><td>' . hv_h($req['trade']) . '</td><td>' . hv_h($req['status']) . '</td><td>' . hv_h(Hv::label(Hv::PROGRESS, (string) $req['progress'])) . '</td><td>';
    if ((string) $req['status'] === 'angenommen') {
        echo '<form method="post"><input type="hidden" name="csrf" value="' . hv_h(hv_csrf()) . '"><input type="hidden" name="action" value="commission"><input type="hidden" name="case_id" value="' . $id . '"><input type="hidden" name="request_id" value="' . (int) $req['id'] . '"><button class="btn btn-primary" type="submit">Beauftragen</button></form>';
    }
    echo '</td></tr>';
    if (!empty($req['appointment_proposal'])) {
        echo '<tr><td colspan="5">Terminvorschlag: ' . hv_h($req['appointment_proposal']) . '</td></tr>';
    }
}
echo '</tbody></table>';
echo '<form method="post"><input type="hidden" name="csrf" value="' . hv_h(hv_csrf()) . '"><input type="hidden" name="action" value="request"><input type="hidden" name="case_id" value="' . $id . '">';
echo '<div class="form-row"><div class="form-group"><label>Professionist</label><select name="professional_id" required><option value="">—</option>';
foreach ($pros as $pro) {
    echo '<option value="' . (int) $pro['id'] . '">' . hv_h($pro['company_name'] . ' · ' . $pro['trade']) . '</option>';
}
echo '</select></div><div class="form-group"><label>Terminvorschlag</label><input name="appointment_proposal" placeholder="z. B. Dienstag 9 Uhr"></div></div>';
echo '<div class="form-group"><label>Nachricht</label><textarea name="message" rows="3"></textarea></div>';
echo '<button class="btn btn-primary" type="submit">Anfrage senden</button></form></div>';

echo '<div class="form-section"><h3>Angebote</h3><table class="data-table"><thead><tr><th>Titel</th><th>Betrag</th><th>gültig bis</th></tr></thead><tbody>';
foreach (db()->fetchAll('SELECT * FROM hv_damage_offers WHERE case_id = ? ORDER BY id DESC', [$id]) as $offer) {
    echo '<tr><td>' . hv_h($offer['title']) . '<br><small>' . hv_h($offer['description'] ?? '') . '</small></td><td>' . hv_h(Hv::euro($offer['amount'])) . '</td><td>' . hv_h($offer['valid_until'] ?? '') . '</td></tr>';
}
echo '</tbody></table></div>';
echo '<div class="form-section"><h3>Berichte</h3>';
foreach (db()->fetchAll('SELECT * FROM hv_damage_reports WHERE case_id = ? ORDER BY id', [$id]) as $report) {
    echo '<p>' . nl2br(hv_h($report['body'])) . '</p>';
}
echo '</div>';
echo '<div class="form-section"><h3>Nachrichten</h3>';
foreach (db()->fetchAll('SELECT * FROM hv_case_messages WHERE case_id = ? ORDER BY id', [$id]) as $msg) {
    echo '<p><strong>' . hv_h($msg['author_label']) . '</strong> ' . hv_h($msg['created_at']) . '<br>' . nl2br(hv_h($msg['body'])) . '</p>';
}
echo '<form method="post"><input type="hidden" name="csrf" value="' . hv_h(hv_csrf()) . '"><input type="hidden" name="action" value="message"><input type="hidden" name="case_id" value="' . $id . '">';
echo '<textarea name="body" rows="3" required></textarea><br><button class="btn btn-secondary" type="submit">Nachricht speichern</button></form></div>';
echo '<div class="form-section"><h3>Statusverlauf</h3><ul>';
foreach (db()->fetchAll('SELECT * FROM hv_case_status_log WHERE case_id = ? ORDER BY id', [$id]) as $log) {
    echo '<li>' . hv_h($log['created_at'] . ' · ' . Hv::label(Hv::PROGRESS, (string) $log['status']) . ' · ' . ($log['note'] ?? '')) . '</li>';
}
echo '</ul></div>';
hv_end();
