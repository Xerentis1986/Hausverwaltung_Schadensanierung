<?php
/**
 * Packt Premium-Module als installierbare ZIP-Dateien nach dist/modules/.
 * Aufruf: php tools/pack_modules.php
 */
declare(strict_types=1);

$root = dirname(__DIR__);
$outDir = $root . '/dist/modules';
if (!is_dir($outDir) && !mkdir($outDir, 0755, true) && !is_dir($outDir)) {
    fwrite(STDERR, "Kann dist/modules nicht anlegen.\n");
    exit(1);
}

$modules = [
    'pos' => 'Registrierkasse',
    'mail' => 'E-Mail / Belegversand',
    'inventur' => 'Inventur',
    'preispflege' => 'Preispflege',
    'stuecklisten' => 'Stücklisten',
    'mehrlager' => 'Mehrlager',
    'kundenpreise' => 'Kundenpreise',
    'datev' => 'BMD- & DATEV-Export',
    'chargen' => 'Chargen',
    'servicevertraege' => 'Serviceverträge',
    'aussendienst_pro' => 'Außendienst Pro',
    'disposition' => 'Disposition',
    'assistant' => 'Helix',
    'website' => 'Website / CMS',
    'field_app' => 'Field App',
    'maintenance' => 'Wartung',
    'delivery_notes' => 'Lieferscheine',
    'issue_slips' => 'Ausfolgescheine',
    'warehouse_worker' => 'Lagerarbeiter',
    'reminders' => 'Mahnungen',
    'labels' => 'Artikeletiketten',
    'purchase_orders' => 'Bestellungen',
    'crm_suite' => 'CRM-Suite',
    'pool_shop' => 'Online-Shop',
];

if (!class_exists('ZipArchive')) {
    fwrite(STDERR, "ZipArchive fehlt. Nutzen Sie tools/pack_modules.ps1\n");
    exit(1);
}

$packed = 0;
foreach ($modules as $slug => $name) {
    $src = $root . '/modules/' . $slug;
    if (!is_dir($src)) {
        echo "Übersprungen (kein Ordner): {$slug}\n";
        continue;
    }
    $manifest = $src . '/module.json';
    if (!is_file($manifest)) {
        file_put_contents($manifest, json_encode([
            'slug' => $slug,
            'name' => $name,
            'version' => '1.0.0',
            'description' => $name . ' für MasterDesk Pro',
            'permission_key' => $slug,
            'bundled' => true,
        ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    }

    $zipPath = $outDir . '/' . $slug . '.zip';
    if (is_file($zipPath)) {
        unlink($zipPath);
    }
    $zip = new ZipArchive();
    if ($zip->open($zipPath, ZipArchive::CREATE) !== true) {
        echo "ZIP fehlgeschlagen: {$slug}\n";
        continue;
    }
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($src, FilesystemIterator::SKIP_DOTS)
    );
    foreach ($iterator as $file) {
        if (!$file->isFile()) {
            continue;
        }
        $rel = $slug . '/' . str_replace('\\', '/', substr($file->getPathname(), strlen($src) + 1));
        $zip->addFile($file->getPathname(), $rel);
    }
    $zip->close();
    $packed++;
    echo "OK {$slug}.zip\n";
}

echo "Fertig: {$packed} Pakete in dist/modules/\n";
