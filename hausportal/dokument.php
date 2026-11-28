<?php
require __DIR__ . '/../modules/hausverwaltung/public_boot.php';
$account = Hv::requirePortal(['eigentuemer', 'mieter']);
$doc = db()->fetchOne('SELECT * FROM hv_documents WHERE id = ?', [(int) ($_GET['id'] ?? 0)]);
if (!$doc || (int) ($doc['weg_id'] ?? 0) !== (int) ($account['weg_id'] ?? 0)) {
    http_response_code(404);
    hv_pub_page('Dokument', '', '<div class="card"><p class="err">Dokument nicht gefunden.</p></div>');
    exit;
}
hv_pub_page((string) $doc['title'], 'Ohne Preise', '<div class="card">' . nl2br(hv_pub_h($doc['body'] ?? '')) . '</div>');
