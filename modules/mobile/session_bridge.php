<?php
declare(strict_types=1);

/**
 * WebView-Session-Brücke: API-Token → PHP-Session → ERP-Webseite
 *
 * Aufruf: modules/mobile/session_bridge.php?token=...&redirect=index.php
 */

require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/mobile_auth.class.php';

initDatabase();

$token = MobileAuth::extractBearerToken();
if ($token === null || $token === '') {
    http_response_code(401);
    die('Token fehlt.');
}

$user = MobileAuth::authenticateBearer($token);
if (!$user) {
    http_response_code(401);
    die('Token ungültig oder abgelaufen.');
}

MobileAuth::bindSessionFromUser($user);

$redirect = (string) ($_GET['redirect'] ?? 'index.php');
$redirect = str_replace(['\\', "\0"], '', $redirect);
if ($redirect === '' || preg_match('#^(https?:)?//#i', $redirect)) {
    $redirect = 'index.php';
}
if (strpos($redirect, '..') !== false) {
    $redirect = 'index.php';
}

$scriptDir = str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '')));
$crmBase = preg_replace('#/modules/mobile$#', '', $scriptDir);
$target = rtrim($crmBase, '/') . '/' . ltrim($redirect, '/');

header('Location: ' . $target, true, 302);
exit;
