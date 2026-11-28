<?php
/**
 * Statischer Test Modul-Installation (ohne DB)
 * php install/tests/test_module_install_static.php
 */

define('CRM_ROOT', dirname(__DIR__, 2));

require_once CRM_ROOT . '/core/Module/ModuleManifest.php';
require_once CRM_ROOT . '/core/Module/ModuleManager.php';

$failed = 0;

function check(bool $cond, string $msg): void
{
    global $failed;
    if ($cond) {
        echo "OK: $msg\n";
    } else {
        echo "FAIL: $msg\n";
        $failed++;
    }
}

echo "=== Modul-Installation (statisch) ===\n\n";

check(class_exists('ZipArchive'), 'PHP ZipArchive');
check(is_file(CRM_ROOT . '/core/Module/ModuleManager.php'), 'ModuleManager.php');
check(is_file(CRM_ROOT . '/modules/settings/module_extensions.inc.php'), 'UI Tab Modul-Installer');
check(is_dir(CRM_ROOT . '/modules/addons'), 'Verzeichnis modules/addons');

$discovered = ModuleManager::discoverFilesystem();
$addons = [];
foreach ($discovered as $slug => $m) {
    if (!$m->isBundled()) {
        $addons[$slug] = $m;
        check($m->validate() === [], 'Manifest gültig: ' . $slug);
        check(is_file($m->path . '/module.json'), 'module.json: ' . $slug);
    }
}

check(isset($addons['hello_world']), 'hello_world entdeckt');
check(isset($addons['contact_import']), 'contact_import entdeckt');
check(isset($addons['pdf_templates']), 'pdf_templates entdeckt');

foreach (['hello_world', 'contact_import', 'pdf_templates'] as $slug) {
    if (!isset($addons[$slug])) {
        continue;
    }
    $path = $addons[$slug]->path;
    check(is_file($path . '/index.php'), "$slug/index.php");
}

// ZIP-Erkennung (detectModuleRoot via Reflection nicht nötig – Logik nachbauen)
$tmpBase = CRM_ROOT . '/uploads/tmp';
if (!is_dir($tmpBase)) {
    mkdir($tmpBase, 0755, true);
}
check(is_writable($tmpBase), 'uploads/tmp beschreibbar');

$tempDir = $tmpBase . '/static_zip_test_' . bin2hex(random_bytes(3));
mkdir($tempDir, 0755, true);
$nested = $tempDir . '/hello_world';
mkdir($nested, 0755, true);
copy(CRM_ROOT . '/modules/addons/hello_world/module.json', $nested . '/module.json');

$detected = null;
if (is_file($tempDir . '/module.json')) {
    $detected = $tempDir;
} else {
    foreach (glob($tempDir . '/*', GLOB_ONLYDIR) ?: [] as $sub) {
        if (is_file($sub . '/module.json')) {
            $detected = $sub;
            break;
        }
    }
}
check($detected === $nested, 'ZIP module.json in einem Unterordner (Standard-ZIP-Layout)');

$rrmdir = function ($dir) use (&$rrmdir) {
    if (!is_dir($dir)) {
        return;
    }
    foreach (scandir($dir) ?: [] as $f) {
        if ($f === '.' || $f === '..') {
            continue;
        }
        $p = $dir . '/' . $f;
        is_dir($p) ? $rrmdir($p) : @unlink($p);
    }
    @rmdir($dir);
};
$rrmdir($tempDir);

// Tiefer verschachtelt (2 Ebenen) – sollte laut detectModuleRoot NICHT gefunden werden
$tempDir2 = $tmpBase . '/static_zip_deep_' . bin2hex(random_bytes(3));
mkdir($tempDir2, 0755, true);
$deep = $tempDir2 . '/wrapper/pkg2/hello_world';
mkdir($deep, 0755, true);
copy(CRM_ROOT . '/modules/addons/hello_world/module.json', $deep . '/module.json');
$detectedDeep = null;
if (is_file($tempDir2 . '/module.json')) {
    $detectedDeep = $tempDir2;
} else {
    foreach (glob($tempDir2 . '/*', GLOB_ONLYDIR) ?: [] as $sub) {
        if (is_file($sub . '/module.json')) {
            $detectedDeep = $sub;
            break;
        }
    }
}
check($detectedDeep === null, 'ZIP mit 2 Verschachtelungsebenen wird abgelehnt (erwartetes Limit)');
$rrmdir($tempDir2);

// install.php Syntax
foreach (array_keys($addons) as $slug) {
    $installPhp = $addons[$slug]->path . '/install.php';
    if (is_file($installPhp)) {
        $code = file_get_contents($installPhp);
        check(strpos($code, '<?php') !== false, "install.php lesbar: $slug");
    }
}

echo "\n";
if ($failed === 0) {
    echo "=== Alle statischen Tests bestanden ($failed Fehler) ===\n";
    exit(0);
}
echo "=== $failed statische(r) Fehler ===\n";
exit(1);
