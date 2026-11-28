<?php
/**
 * Patch: Umlaute im Pool-Konfigurator reparieren (Mojibake)
 *
 * Browser: patch_fix_pool_shop_umlauts.php?dry_run=0
 * CLI:     php patch_fix_pool_shop_umlauts.php --dry-run=0
 */
require_once __DIR__ . '/db/database.php';
require_once __DIR__ . '/modules/auth.php';
require_once __DIR__ . '/modules/pool_shop/pool_shop_utf8.php';

@set_time_limit(0);

$cli = php_sapi_name() === 'cli';
$dryRun = $cli
    ? !in_array(strtolower((string) ($argv[1] ?? '--dry-run=1')), ['--dry-run=0', '0'], true)
    : !in_array(strtolower((string) ($_GET['dry_run'] ?? '1')), ['0', 'false', 'no'], true);

if (!$cli) {
    Auth::requireLogin();
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><meta charset="utf-8"><title>Pool UTF-8 Patch</title><body><pre>';
}

try {
    initDatabase();
    $pdo = db()->getConnection();
    echo 'Modus: ' . ($dryRun ? 'DRY-RUN' : 'APPLY') . "\n";
    if (!$dryRun) {
        $count = poolShopRepairDatabaseTexts($pdo);
        if (is_file(__DIR__ . '/modules/website/website_api_cache.class.php')) {
            require_once __DIR__ . '/modules/website/website_api_cache.class.php';
            if (class_exists('WebsiteApiCache')) {
                WebsiteApiCache::flushAll();
            }
        }
        echo "Repariert: {$count} Datensätze\n";
    } else {
        $sample = db()->fetchOne("SELECT title, description FROM pool_shop_items WHERE title LIKE '%Ã%' OR description LIKE '%Ã%' LIMIT 1");
        echo $sample ? ("Beispiel vor Fix: " . ($sample['title'] ?? '') . " — " . ($sample['description'] ?? '') . "\n") : "Keine offensichtlichen Mojibake-Funde in Stichprobe.\n";
        echo "Zum Anwenden: ?dry_run=0\n";
    }
} catch (Throwable $e) {
    echo 'FEHLER: ' . $e->getMessage() . "\n";
    exit(1);
}

if (!$cli) {
    echo '</pre><p><a href="?dry_run=1">Dry-Run</a> · <a href="?dry_run=0">Jetzt reparieren</a></p></body>';
}
