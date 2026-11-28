<?php
require __DIR__ . '/../modules/hausverwaltung/public_boot.php';
$account = Hv::requirePortal(['eigentuemer', 'mieter']);
$id = (int) ($_GET['id'] ?? $_POST['case_id'] ?? 0);
$case = Hv::case($id);
if (!$case || !Hv::portalSeesCase($account, $case)) {
    http_response_code(404);
    hv_pub_page('Vorgang', '', '<div class="card"><p class="err">Dieser Vorgang gehört nicht zu Ihrem Zugang.</p></div>');
    exit;
}
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        hv_pub_check();
        Hv::addMessage($id, (string) $account['hv_role'], (string) $account['username'], (string) ($_POST['body'] ?? ''));
        header('Location: /hausportal/vorgang.php?id=' . $id);
        exit;
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}
$finance = Hv::financeVisible($account);
$body = '<div class="card"><h2>' . hv_pub_h($case['title']) . '</h2>';
$body .= '<p>' . hv_pub_h($case['case_number']) . ' · ' . hv_pub_h(Hv::label(Hv::KINDS, (string) $case['kind'])) . '</p>';
$body .= '<p>' . nl2br(hv_pub_h($case['description'] ?? '')) . '</p>';
$body .= '<p>Stand: <strong>' . hv_pub_h(Hv::label(Hv::PROGRESS, (string) $case['status'])) . '</strong></p>';
if (!empty($case['insurance_claim_no'])) {
    $body .= '<p>Schadennummer Versicherung: ' . hv_pub_h($case['insurance_claim_no']) . '</p>';
}
if (!empty($case['appointment_note'])) {
    $body .= '<p>Termin: ' . hv_pub_h($case['appointment_note']) . '</p>';
}
$body .= '</div>';
$requests = db()->fetchAll('SELECT appointment_proposal FROM hv_damage_requests WHERE case_id = ? AND appointment_proposal IS NOT NULL', [$id]);
if ($requests) {
    $body .= '<div class="card"><h2>Terminvorschläge</h2>';
    foreach ($requests as $req) {
        $body .= '<p>' . hv_pub_h($req['appointment_proposal']) . '</p>';
    }
    $body .= '</div>';
}
$body .= '<div class="card"><h2>Fotos</h2>';
$files = db()->fetchAll('SELECT * FROM hv_damage_files WHERE case_id = ? ORDER BY id', [$id]);
if (!$files) {
    $body .= '<p>Noch keine Fotos.</p>';
}
foreach ($files as $file) {
    $body .= '<p><img class="shot" src="/hausportal/datei.php?id=' . (int) $file['id'] . '" alt=""></p>';
}
$body .= '</div><div class="card"><h2>Berichte</h2>';
$reports = db()->fetchAll('SELECT body, created_at FROM hv_damage_reports WHERE case_id = ? ORDER BY id', [$id]);
if (!$reports) {
    $body .= '<p>Noch kein Bericht.</p>';
}
foreach ($reports as $report) {
    $body .= '<p>' . nl2br(hv_pub_h($report['body'])) . '</p>';
}
$body .= '</div>';
$offers = db()->fetchAll('SELECT title, amount, description FROM hv_damage_offers WHERE case_id = ? ORDER BY id', [$id]);
if ($offers) {
    $body .= '<div class="card"><h2>Angebote</h2>';
    if (!$finance) {
        $body .= '<p>Es liegt ein Angebot vor. Preise sind für Ihren Zugang nicht freigeschaltet.</p>';
    } else {
        foreach ($offers as $offer) {
            $body .= '<p><strong>' . hv_pub_h($offer['title']) . '</strong><br>' . hv_pub_h(Hv::euro($offer['amount']));
            if (!empty($offer['description'])) {
                $body .= '<br>' . hv_pub_h($offer['description']);
            }
            $body .= '</p>';
        }
    }
    $body .= '</div>';
}
$body .= '<div class="card"><h2>Verlauf</h2><ul class="plain">';
foreach (db()->fetchAll('SELECT * FROM hv_case_status_log WHERE case_id = ? ORDER BY id', [$id]) as $log) {
    $body .= '<li>' . hv_pub_h(Hv::label(Hv::PROGRESS, (string) $log['status']) . ' · ' . ($log['note'] ?? '')) . '</li>';
}
$body .= '</ul></div><div class="card"><h2>Nachrichten</h2>';
if ($error !== '') {
    $body .= '<p class="err">' . hv_pub_h($error) . '</p>';
}
foreach (db()->fetchAll('SELECT * FROM hv_case_messages WHERE case_id = ? ORDER BY id', [$id]) as $msg) {
    $body .= '<p><strong>' . hv_pub_h($msg['author_label']) . '</strong><br>' . nl2br(hv_pub_h($msg['body'])) . '</p>';
}
$body .= '<form method="post"><input type="hidden" name="csrf" value="' . hv_pub_h(hv_pub_csrf()) . '"><input type="hidden" name="case_id" value="' . $id . '">';
$body .= '<textarea name="body" rows="3" required></textarea><button type="submit">Nachricht senden</button></form></div>';
hv_pub_page($case['case_number'], 'Fortschritt', $body);
