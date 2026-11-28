<?php
/**
 * TCPDF Installation
 * CRM & ERP System
 */

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

$vendorDir = __DIR__ . '/../../vendor';
$tcpdfDir = $vendorDir . '/tcpdf';

echo "<!DOCTYPE html>
<html lang='de'>
<head>
    <meta charset='UTF-8'>
    <title>TCPDF Installation</title>
    <style>
        body { font-family: Arial, sans-serif; max-width: 800px; margin: 30px auto; padding: 20px; }
        .success { color: #28a745; background: #d4edda; padding: 10px; border-radius: 5px; margin: 5px 0; }
        .error { color: #dc3545; background: #f8d7da; padding: 10px; border-radius: 5px; margin: 5px 0; }
        .info { color: #0c5460; background: #d1ecf1; padding: 10px; border-radius: 5px; margin: 5px 0; }
    </style>
</head>
<body>
<h1>📄 TCPDF Installation</h1>";

// Lösche alte Installation
if (is_dir($tcpdfDir)) {
    echo "<p class='info'>Lösche alte Installation...</p>";
    rrmdir($tcpdfDir);
}

// Erstelle Verzeichnis
if (!is_dir($vendorDir)) {
    mkdir($vendorDir, 0755, true);
}

// Lade TCPDF herunter
$url = 'https://github.com/tecnickcom/TCPDF/archive/refs/tags/6.7.4.zip';
$zipFile = $vendorDir . '/tcpdf.zip';

echo "<p class='info'>Lade TCPDF herunter...</p>";

$ch = curl_init($url);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
curl_setopt($ch, CURLOPT_TIMEOUT, 120);
$zipContent = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$error = curl_error($ch);
curl_close($ch);

if (!$zipContent || $httpCode !== 200) {
    echo "<p class='error'>Fehler beim Download: HTTP $httpCode - $error</p>";
    echo "</body></html>";
    exit;
}

file_put_contents($zipFile, $zipContent);
echo "<p class='success'>✓ Download erfolgreich</p>";

// Entpacke ZIP
$zip = new ZipArchive();
if ($zip->open($zipFile) === true) {
    $zip->extractTo($vendorDir);
    $zip->close();
    unlink($zipFile);
    echo "<p class='success'>✓ Entpackt</p>";

    // Umbenennen
    if (is_dir($vendorDir . '/TCPDF-6.7.4')) {
        rename($vendorDir . '/TCPDF-6.7.4', $tcpdfDir);
        echo "<p class='success'>✓ Umbenannt zu tcpdf</p>";
    }
} else {
    echo "<p class='error'>Fehler beim Entpacken</p>";
    exit;
}

// Prüfe Installation
if (file_exists($tcpdfDir . '/tcpdf.php')) {
    echo "<p class='success'>✓ TCPDF erfolgreich installiert!</p>";
    echo "<p><a href='pdf.php?type=offer&id=1' class='btn' target='_blank' rel='noopener noreferrer'>Test PDF</a></p>";
} else {
    echo "<p class='error'>Installation fehlgeschlagen</p>";
}

echo "</body></html>";

function rrmdir($dir) {
    if (is_dir($dir)) {
        $objects = scandir($dir);
        foreach ($objects as $object) {
            if ($object != "." && $object != "..") {
                if (is_dir($dir . "/" . $object)) {
                    rrmdir($dir . "/" . $object);
                } else {
                    unlink($dir . "/" . $object);
                }
            }
        }
        rmdir($dir);
    }
}
