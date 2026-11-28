<?php
/**
 * Exportiert Poolshop-CMS-Daten (Seiten, Menüs, relevante Einstellungen) als JSON.
 *
 * Aufruf: php scripts/export_poolshop_cms.php [ziel.json]
 */
declare(strict_types=1);

require_once __DIR__ . '/../db/database.php';

if (!initDatabase()) {
    fwrite(STDERR, "Datenbank nicht verfügbar.\n");
    exit(1);
}

$out = [
    'exported_at' => date('c'),
    'pages' => db()->tableExists('website_pages')
        ? db()->fetchAll('SELECT * FROM website_pages ORDER BY sort_order, id')
        : [],
    'menus' => db()->tableExists('website_menus')
        ? db()->fetchAll('SELECT * FROM website_menus ORDER BY id')
        : [],
    'menu_items' => db()->tableExists('website_menu_items')
        ? db()->fetchAll('SELECT * FROM website_menu_items ORDER BY menu_id, sort_order, id')
        : [],
    'settings' => db()->tableExists('company_settings')
        ? db()->fetchAll(
            "SELECT setting_key, setting_value FROM company_settings
             WHERE setting_key LIKE 'website_%' OR setting_key LIKE 'pool_shop_%'
             ORDER BY setting_key"
        )
        : [],
];

$target = $argv[1] ?? (__DIR__ . '/../backups/poolshop_cms_' . date('Ymd_His') . '.json');
$json = json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
if ($json === false || file_put_contents($target, $json) === false) {
    fwrite(STDERR, "Export fehlgeschlagen.\n");
    exit(1);
}

echo "Export OK: {$target}\n";
