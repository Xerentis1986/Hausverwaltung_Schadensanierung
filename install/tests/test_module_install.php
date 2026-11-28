<?php
/**
 * CLI-Test: Modul-Installation (Discovery, Install, Activate, Uninstall)
 * Aufruf: php install/tests/test_module_install.php
 */

define('CRM_ROOT', dirname(__DIR__, 2));

require_once CRM_ROOT . '/db/database.php';
require_once CRM_ROOT . '/core/Module/ModuleManager.php';

$isCli = (PHP_SAPI === 'cli');
if (!$isCli) {
    header('Content-Type: text/plain; charset=utf-8');
}

function out(string $line): void
{
    echo $line . PHP_EOL;
}

function fail(string $msg): void
{
    out('FAIL: ' . $msg);
    exit(1);
}

function ok(string $msg): void
{
    out('OK: ' . $msg);
}

try {
    initDatabase();
} catch (Throwable $e) {
    fail('Datenbank: ' . $e->getMessage());
}

if (!class_exists('ZipArchive')) {
    out('WARN: ZipArchive nicht verfügbar – ZIP-Installation kann nicht getestet werden.');
} else {
    ok('ZipArchive verfügbar');
}

if (!db()->tableExists('installed_modules')) {
    fail('Tabelle installed_modules fehlt – DB-Update 2.20.0 ausführen (Seite laden oder update_database.php).');
}
ok('Tabelle installed_modules vorhanden');

$discovered = ModuleManager::discoverFilesystem();
$addonSlugs = [];
foreach ($discovered as $slug => $manifest) {
    if (!$manifest->isBundled()) {
        $addonSlugs[] = $slug;
        $errors = $manifest->validate();
        if ($errors) {
            fail('Manifest ' . $slug . ': ' . implode(' ', $errors));
        }
    }
}
ok('Discovery: ' . count($addonSlugs) . ' Add-on(s): ' . implode(', ', $addonSlugs));

if (!in_array('hello_world', $addonSlugs, true)) {
    fail('hello_world nicht im Dateisystem gefunden');
}

$testSlug = 'hello_world';

if (ModuleManager::isInstalled($testSlug)) {
    $un = ModuleManager::uninstall($testSlug);
    if (!$un['success']) {
        fail('Vorbereitung uninstall: ' . $un['message']);
    }
    ok('Vorbereitung: bestehende Installation entfernt');
}

$install = ModuleManager::install($testSlug);
if (!$install['success']) {
    fail('install: ' . $install['message']);
}
ok('install: ' . $install['message']);

if (!ModuleManager::isInstalled($testSlug)) {
    fail('Nach install: isInstalled=false');
}
if (!ModuleManager::isActive($testSlug)) {
    fail('Nach install: isActive=false (sollte auto-aktiviert sein)');
}
ok('Installiert und aktiv');

$deact = ModuleManager::deactivate($testSlug);
if (!$deact['success']) {
    fail('deactivate: ' . $deact['message']);
}
if (ModuleManager::isActive($testSlug)) {
    fail('Nach deactivate: noch aktiv');
}
ok('deactivate: ' . $deact['message']);

$act = ModuleManager::activate($testSlug);
if (!$act['success']) {
    fail('activate: ' . $act['message']);
}
ok('activate: ' . $act['message']);

$uninstall = ModuleManager::uninstall($testSlug);
if (!$uninstall['success']) {
    fail('uninstall: ' . $uninstall['message']);
}
if (ModuleManager::isInstalled($testSlug)) {
    fail('Nach uninstall: noch installiert');
}
ok('uninstall: ' . $uninstall['message']);

// ZIP-Test mit eigenem Slug (zip_test_mod), damit kein Konflikt mit hello_world-Ordner
if (class_exists('ZipArchive')) {
    $zipSlug = 'zip_test_mod';
    if (ModuleManager::isInstalled($zipSlug)) {
        ModuleManager::uninstall($zipSlug);
    }
    $zipTarget = CRM_ROOT . '/modules/addons/' . $zipSlug;
    if (is_dir($zipTarget)) {
        $rrmdirPre = function ($dir) use (&$rrmdirPre) {
            foreach (scandir($dir) ?: [] as $f) {
                if ($f === '.' || $f === '..') {
                    continue;
                }
                $p = $dir . '/' . $f;
                is_dir($p) ? $rrmdirPre($p) : @unlink($p);
            }
            @rmdir($dir);
        };
        $rrmdirPre($zipTarget);
    }

    $zipPath = CRM_ROOT . '/uploads/tmp/test_zip_mod_' . bin2hex(random_bytes(4)) . '.zip';
    $srcDir = CRM_ROOT . '/modules/addons/hello_world';
    $zip = new ZipArchive();
    if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        fail('Test-ZIP konnte nicht erstellt werden');
    }
    $manifest = json_decode((string) file_get_contents($srcDir . '/module.json'), true);
    if (!is_array($manifest)) {
        fail('hello_world module.json nicht lesbar');
    }
    $manifest['slug'] = $zipSlug;
    $manifest['name'] = 'ZIP Test Modul';
    $manifest['permission_key'] = $zipSlug;
    $zip->addFromString($zipSlug . '/module.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    foreach (['index.php', 'bootstrap.php', 'install.php'] as $file) {
        $full = $srcDir . '/' . $file;
        if (is_file($full)) {
            $zip->addFile($full, $zipSlug . '/' . $file);
        }
    }
    $zip->close();

    $zipInstall = ModuleManager::installFromZip($zipPath);
    @unlink($zipPath);

    if (!$zipInstall['success']) {
        fail('installFromZip: ' . $zipInstall['message']);
    }
    ok('installFromZip: ' . $zipInstall['message']);

    ModuleManager::uninstall($zipSlug);
    if (is_dir($zipTarget)) {
        $rrmdir = function ($dir) use (&$rrmdir) {
            foreach (scandir($dir) ?: [] as $f) {
                if ($f === '.' || $f === '..') {
                    continue;
                }
                $p = $dir . '/' . $f;
                is_dir($p) ? $rrmdir($p) : @unlink($p);
            }
            @rmdir($dir);
        };
        $rrmdir($zipTarget);
    }
    ok('ZIP-Test aufgeräumt');
}

out('');
out('=== Modul-Installation: alle Tests bestanden ===');
exit(0);
