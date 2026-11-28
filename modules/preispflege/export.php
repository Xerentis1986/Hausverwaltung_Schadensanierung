<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/preispflege_bootstrap.php';
preispflege_bootstrap();

$runId = (int) ($_GET['id'] ?? 0);
$type = trim((string) ($_GET['type'] ?? 'lines'));
$run = PreispflegeService::getRun($runId);
if (!$run) {
    header('Location: index.php?error=' . urlencode('Preisaktion nicht gefunden.'));
    exit;
}

$filename = preg_replace('/[^A-Za-z0-9_\-]/', '_', (string) $run['number']) ?: 'preisaktion';

header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $filename . '_' . $type . '.csv"');
echo "\xEF\xBB\xBF"; // BOM für Excel

$out = fopen('php://output', 'w');
if ($out === false) {
    exit;
}

if ($type === 'audit') {
    fputcsv($out, ['Zeit', 'Benutzer', 'Aktion', 'Details'], ';');
    foreach (PreispflegeService::getAudit($runId, 500) as $row) {
        fputcsv($out, [
            (string) ($row['created_at'] ?? ''),
            trim((string) ($row['user_name'] ?? '')),
            (string) ($row['action'] ?? ''),
            (string) ($row['details'] ?? ''),
        ], ';');
    }
} else {
    fputcsv($out, [
        'Artikelnummer', 'Name', 'EK alt', 'EK neu', 'VK alt', 'VK neu',
        'Aufschlag alt %', 'Aufschlag neu %', 'Test gesperrt', 'Übernommen',
    ], ';');
    foreach (PreispflegeService::getLines($runId, 20000) as $line) {
        fputcsv($out, [
            (string) $line['article_number'],
            (string) $line['article_name'],
            number_format((float) $line['old_purchase_price'], 4, ',', ''),
            number_format((float) $line['new_purchase_price'], 4, ',', ''),
            number_format((float) $line['old_selling_price'], 4, ',', ''),
            number_format((float) $line['new_selling_price'], 4, ',', ''),
            $line['old_vk_markup_percent'] !== null ? number_format((float) $line['old_vk_markup_percent'], 4, ',', '') : '',
            $line['new_vk_markup_percent'] !== null ? number_format((float) $line['new_vk_markup_percent'], 4, ',', '') : '',
            !empty($line['skipped_trial']) ? 'ja' : 'nein',
            !empty($line['applied']) ? 'ja' : 'nein',
        ], ';');
    }
}

fclose($out);
exit;
