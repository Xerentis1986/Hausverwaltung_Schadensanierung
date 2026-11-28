<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/datev_bootstrap.php';
datev_bootstrap();

$id = (int) ($_GET['id'] ?? 0);
$path = DatevService::downloadPath($id, true);
if ($path === null) {
    http_response_code(404);
    exit('Exportdatei nicht gefunden.');
}

DatevService::markDownloaded($id);

$filename = basename($path);
$isZip = str_ends_with(strtolower($filename), '.zip');
header('Content-Type: ' . ($isZip ? 'application/zip' : 'text/csv; charset=UTF-8'));
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Content-Length: ' . (string) filesize($path));
header('Cache-Control: no-store');
readfile($path);
exit;
