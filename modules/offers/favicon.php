<?php
/**
 * Favicon für Offers-Modul (eigenes App-Root).
 */
declare(strict_types=1);

require_once __DIR__ . '/db/database.php';
require_once __DIR__ . '/modules/settings/settings.class.php';

try {
    initDatabase();
} catch (Throwable $e) {
    http_response_code(503);
    header('Content-Type: text/plain; charset=UTF-8');
    echo 'Favicon derzeit nicht verfügbar.';
    exit;
}

$logo = trim((string) (Settings::get('company_logo', '') ?? ''));
$file = null;
if ($logo !== '') {
    $candidate = __DIR__ . '/' . ltrim(str_replace('\\', '/', $logo), '/');
    if (is_readable($candidate)) {
        $file = $candidate;
    }
}
if ($file === null) {
    $fallback = __DIR__ . '/assets/images/masterdesk-pro-logo.png';
    $file = is_readable($fallback) ? $fallback : null;
}
if ($file === null) {
    http_response_code(404);
    exit;
}

$ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
$mime = 'image/png';
if ($ext === 'svg') {
    $mime = 'image/svg+xml';
} elseif ($ext === 'webp') {
    $mime = 'image/webp';
} elseif ($ext === 'gif') {
    $mime = 'image/gif';
} elseif ($ext === 'jpg' || $ext === 'jpeg') {
    $mime = 'image/jpeg';
}

header('Content-Type: ' . $mime);
header('Cache-Control: public, max-age=86400');
readfile($file);
