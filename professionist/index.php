<?php
require __DIR__ . '/../modules/hausverwaltung/public_boot.php';
$account = Hv::requirePortal(['professionist']);
$rows = db()->fetchAll(
    'SELECT r.*, c.case_number, c.title, c.status AS case_status
     FROM hv_damage_requests r
     JOIN hv_damage_cases c ON c.id = r.case_id
     WHERE r.professional_id = ?
     ORDER BY r.id DESC',
    [(int) $account['id']]
);
$body = '<div class="card"><p>' . hv_pub_h($account['display_name']) . ' · ' . hv_pub_h($account['trade'] ?? '') . '</p></div>';
$body .= '<div class="card"><h2>Ihre Anfragen</h2>';
if (!$rows) {
    $body .= '<p>Keine Anfragen.</p>';
}
foreach ($rows as $row) {
    $body .= '<p><a href="/professionist/anfrage.php?id=' . (int) $row['id'] . '">' . hv_pub_h($row['case_number'] . ' · ' . $row['title']) . '</a><br>';
    $body .= hv_pub_h(Hv::label(Hv::PROGRESS, (string) $row['progress'])) . '</p>';
}
$body .= '</div>';
hv_pub_page('Professionistenportal', 'Nur eigene Aufträge', $body);
