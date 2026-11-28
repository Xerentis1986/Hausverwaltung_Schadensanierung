<?php
/**
 * Einmaliger Patch für dompdf unter PHP 8.5 (imagedestroy-Deprecation).
 * Aufruf per SSH: php scripts/patch_dompdf_php85.php
 */
declare(strict_types=1);

$root = dirname(__DIR__);
$files = [
    $root . '/vendor/dompdf/dompdf/lib/Cpdf.php',
    $root . '/vendor/dompdf/dompdf/src/Adapter/CPDF.php',
    $root . '/vendor/dompdf/dompdf/src/Adapter/GD.php',
    $root . '/vendor/dompdf/dompdf/src/Adapter/PDFLib.php',
    $root . '/vendor/dompdf/dompdf/src/Renderer/AbstractRenderer.php',
    $root . '/vendor/phenx/php-svg-lib/src/Svg/Surface/CPdf.php',
];

$patched = 0;
$skipped = 0;
$missing = 0;

foreach ($files as $file) {
    if (!is_file($file)) {
        $missing++;
        continue;
    }
    $content = file_get_contents($file);
    if ($content === false) {
        continue;
    }
    if (strpos($content, 'CRM_DOMPDF_PHP85_PATCH') !== false) {
        $skipped++;
        continue;
    }

    $replacement = 'if (PHP_VERSION_ID < 80000) { /* CRM_DOMPDF_PHP85_PATCH */ imagedestroy($1); }';
    $newContent = preg_replace('/\bimagedestroy\s*\(\s*([^)]+)\s*\)\s*;/', $replacement, $content);
    if ($newContent === null || $newContent === $content) {
        $skipped++;
        continue;
    }

    if (file_put_contents($file, $newContent) !== false) {
        $patched++;
    }
}

echo "dompdf PHP 8.5 Patch abgeschlossen.\n";
echo "Gepatcht: {$patched}\n";
echo "Übersprungen: {$skipped}\n";
echo "Nicht gefunden: {$missing}\n";
