<?php
require __DIR__ . '/../modules/hausverwaltung/public_boot.php';
$account = Hv::requirePortal(['professionist']);
$id = (int) ($_GET['id'] ?? $_POST['request_id'] ?? 0);
$req = db()->fetchOne('SELECT * FROM hv_damage_requests WHERE id = ? AND professional_id = ?', [$id, (int) $account['id']]);
if (!$req) {
    http_response_code(404);
    hv_pub_page('Anfrage', '', '<div class="card"><p class="err">Diese Anfrage gehört nicht zu Ihrem Zugang.</p></div>');
    exit;
}
$case = Hv::case((int) $req['case_id']);
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        hv_pub_check();
        $action = (string) ($_POST['action'] ?? '');
        $pid = (int) $account['id'];
        if ($action === 'accept') {
            Hv::respondRequest($id, $pid, true);
        } elseif ($action === 'reject') {
            Hv::respondRequest($id, $pid, false);
        } elseif ($action === 'progress') {
            Hv::setProgress($id, $pid, (string) ($_POST['progress'] ?? ''));
        } elseif ($action === 'offer') {
            Hv::addOffer($_POST, $pid);
        } elseif ($action === 'report') {
            Hv::addReport($id, $pid, (string) ($_POST['body'] ?? ''));
            if (!empty($_FILES['photos']['name'])) {
                Hv::storeUploads((int) $req['case_id'], $id, 'professionist', $_FILES['photos']);
            }
        } elseif ($action === 'appointment') {
            Hv::proposeAppointment($id, $pid, (string) ($_POST['appointment_proposal'] ?? ''));
        } elseif ($action === 'message') {
            Hv::addMessage((int) $req['case_id'], 'professionist', (string) $account['display_name'], (string) ($_POST['body'] ?? ''));
        }
        header('Location: /professionist/anfrage.php?id=' . $id);
        exit;
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}
$csrf = hv_pub_h(hv_pub_csrf());
$body = '<div class="card"><h2>' . hv_pub_h($case['title'] ?? '') . '</h2><p>' . nl2br(hv_pub_h($case['description'] ?? '')) . '</p>';
$body .= '<p>Stand: ' . hv_pub_h(Hv::label(Hv::PROGRESS, (string) $req['progress'])) . '</p>';
if ($error !== '') {
    $body .= '<p class="err">' . hv_pub_h($error) . '</p>';
}
if ((string) $req['status'] === 'offen') {
    $body .= '<form method="post"><input type="hidden" name="csrf" value="' . $csrf . '"><input type="hidden" name="request_id" value="' . $id . '"><input type="hidden" name="action" value="accept"><button type="submit">Annehmen</button></form>';
    $body .= '<form method="post"><input type="hidden" name="csrf" value="' . $csrf . '"><input type="hidden" name="request_id" value="' . $id . '"><input type="hidden" name="action" value="reject"><button class="btn alt" type="submit">Ablehnen</button></form>';
}
$body .= '</div>';
if (in_array((string) $req['status'], ['angenommen', 'beauftragt'], true)) {
    $body .= '<div class="card"><h2>Fortschritt</h2><form method="post"><input type="hidden" name="csrf" value="' . $csrf . '"><input type="hidden" name="request_id" value="' . $id . '"><input type="hidden" name="action" value="progress">';
    $body .= '<select name="progress"><option value="besichtigt">Besichtigt</option><option value="angebot">Angebot</option><option value="in_arbeit">In Arbeit</option><option value="fertig">Fertig</option></select><button type="submit">Setzen</button></form></div>';
    $body .= '<div class="card"><h2>Angebot</h2><p>Preise gehören hierher, nicht in den Bericht.</p><form method="post"><input type="hidden" name="csrf" value="' . $csrf . '"><input type="hidden" name="request_id" value="' . $id . '"><input type="hidden" name="action" value="offer">';
    $body .= '<label>Bezeichnung</label><input name="title" required><label>Betrag</label><input name="amount" required><label>Text</label><textarea name="description" rows="3"></textarea><button type="submit">Angebot speichern</button></form></div>';
    $body .= '<div class="card"><h2>Bericht und Fotos</h2><form method="post" enctype="multipart/form-data"><input type="hidden" name="csrf" value="' . $csrf . '"><input type="hidden" name="request_id" value="' . $id . '"><input type="hidden" name="action" value="report">';
    $body .= '<textarea name="body" rows="4" required></textarea><input type="file" name="photos[]" accept="image/jpeg,image/png,image/webp" multiple><button type="submit">Bericht speichern</button></form></div>';
}
$body .= '<div class="card"><h2>Termin</h2><form method="post"><input type="hidden" name="csrf" value="' . $csrf . '"><input type="hidden" name="request_id" value="' . $id . '"><input type="hidden" name="action" value="appointment">';
$body .= '<input name="appointment_proposal" value="' . hv_pub_h($req['appointment_proposal'] ?? '') . '"><button type="submit">Vorschlag speichern</button></form></div>';
$body .= '<div class="card"><h2>Rückfrage an die Verwaltung</h2><form method="post"><input type="hidden" name="csrf" value="' . $csrf . '"><input type="hidden" name="request_id" value="' . $id . '"><input type="hidden" name="action" value="message">';
$body .= '<textarea name="body" rows="3" required></textarea><button type="submit">Senden</button></form></div>';
hv_pub_page('Anfrage', (string) ($case['case_number'] ?? ''), $body);
