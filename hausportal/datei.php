<?php
require __DIR__ . '/../modules/hausverwaltung/public_boot.php';
$account = Hv::requirePortal(['eigentuemer', 'mieter']);
$file = Hv::file((int) ($_GET['id'] ?? 0));
$case = $file ? Hv::case((int) $file['case_id']) : null;
if (!$file || !$case || !Hv::portalSeesCase($account, $case)) {
    http_response_code(404);
    echo 'Datei nicht gefunden.';
    exit;
}
Hv::outputFile($file);
