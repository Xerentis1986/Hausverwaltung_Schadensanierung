<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/datev_bootstrap.php';
datev_bootstrap();

$queue = DatevService::listUploadQueue([
    'date_from' => trim((string) ($_GET['date_from'] ?? date('Y-m-01'))),
    'date_to' => trim((string) ($_GET['date_to'] ?? date('Y-m-d'))),
    'doc_type' => trim((string) ($_GET['doc_type'] ?? 'all')),
    'upload_state' => trim((string) ($_GET['upload_state'] ?? 'pending')),
]);

$dir = sys_get_temp_dir();
$path = $dir . '/BMD_UPLOADLISTE_' . date('YmdHis') . '.csv';
DatevService::writeUploadQueueCsv($path, $queue['rows'], $queue['filters']);

header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="BMD_UPLOADLISTE_' . date('Ymd') . '.csv"');
header('Content-Length: ' . (string) filesize($path));
header('Cache-Control: no-store');
readfile($path);
@unlink($path);
exit;
