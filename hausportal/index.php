<?php
require __DIR__ . '/../modules/hausverwaltung/public_boot.php';
$account = Hv::requirePortal(['eigentuemer', 'mieter']);
$cases = Hv::casesForResident($account);
$wegId = (int) ($account['weg_id'] ?? 0);
$docs = $wegId > 0 ? db()->fetchAll('SELECT id, title, doc_type FROM hv_documents WHERE weg_id = ? ORDER BY id DESC', [$wegId]) : [];
$body = '<div class="card"><p>Angemeldet als ' . hv_pub_h($account['hv_role'] === 'mieter' ? 'Mieter' : 'Eigentümer') . '.</p>';
$body .= '<p><a class="btn" href="/hausportal/neu.php">Anliegen melden</a></p></div>';
$body .= '<div class="card"><h2>Eigene Vorgänge</h2>';
if (!$cases) {
    $body .= '<p>Noch kein Vorgang.</p>';
}
foreach ($cases as $case) {
    $body .= '<p><a href="/hausportal/vorgang.php?id=' . (int) $case['id'] . '">' . hv_pub_h($case['case_number'] . ' · ' . $case['title']) . '</a><br>';
    $body .= hv_pub_h(Hv::label(Hv::PROGRESS, (string) $case['status'])) . '</p>';
}
$body .= '</div>';
if ($docs) {
    $body .= '<div class="card"><h2>Dokumente</h2><ul class="plain">';
    foreach ($docs as $doc) {
        $body .= '<li><a href="/hausportal/dokument.php?id=' . (int) $doc['id'] . '">' . hv_pub_h($doc['title']) . '</a></li>';
    }
    $body .= '</ul></div>';
}
hv_pub_page('Kundenportal', 'Ihre Meldungen', $body);
