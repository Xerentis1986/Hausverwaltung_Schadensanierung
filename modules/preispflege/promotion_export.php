<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/preispflege_bootstrap.php';
preispflege_bootstrap();

$promoId = (int) ($_GET['id'] ?? 0);
$type = trim((string) ($_GET['type'] ?? 'lines'));
$promo = PreispflegePromotionService::getPromotion($promoId);
if (!$promo) {
    header('Location: promotions.php?error=' . urlencode('Preisaktion nicht gefunden.'));
    exit;
}

$filename = preg_replace('/[^A-Za-z0-9_\-]/', '_', (string) $promo['number']) ?: 'preisaktion';

header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $filename . '_' . $type . '.csv"');
echo "\xEF\xBB\xBF";

$out = fopen('php://output', 'w');
if ($out === false) {
    exit;
}

if ($type === 'audit') {
    fputcsv($out, ['Zeit', 'Benutzer', 'Aktion', 'Details'], ';');
    foreach (PreispflegePromotionService::getAudit($promoId, 500) as $row) {
        fputcsv($out, [
            (string) ($row['created_at'] ?? ''),
            trim((string) ($row['user_name'] ?? '')),
            (string) ($row['action'] ?? ''),
            (string) ($row['details'] ?? ''),
        ], ';');
    }
} else {
    fputcsv($out, [
        'Artikelnummer', 'Name', 'VK Basis', 'VK Aktion',
        'Aufschlag Basis %', 'Aufschlag Aktion %', 'Test gesperrt', 'Überlappung', 'Aktiv', 'Wiederhergestellt',
    ], ';');
    foreach (PreispflegePromotionService::getLines($promoId, 20000) as $row) {
        fputcsv($out, [
            (string) ($row['article_number'] ?? ''),
            (string) ($row['article_name'] ?? ''),
            number_format((float) ($row['base_selling_price'] ?? 0), 4, ',', ''),
            number_format((float) ($row['promo_selling_price'] ?? 0), 4, ',', ''),
            $row['base_vk_markup_percent'] !== null && $row['base_vk_markup_percent'] !== ''
                ? number_format((float) $row['base_vk_markup_percent'], 4, ',', '') : '',
            $row['promo_vk_markup_percent'] !== null && $row['promo_vk_markup_percent'] !== ''
                ? number_format((float) $row['promo_vk_markup_percent'], 4, ',', '') : '',
            (int) ($row['skipped_trial'] ?? 0),
            (int) ($row['skipped_overlap'] ?? 0),
            (int) ($row['applied'] ?? 0),
            (int) ($row['restored'] ?? 0),
        ], ';');
    }
}

fclose($out);
exit;
