<?php
/**
 * Heartbeat für eingeloggte Clients (Wartung / Force-Logout).
 */
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

require_once __DIR__ . '/../../modules/auth.php';
if (!class_exists('Auth')) {
    require_once __DIR__ . '/../../modules/auth.php';
}
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../../includes/system_control.php';
require_once __DIR__ . '/../../includes/presence.php';

if (!class_exists('Auth')) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'message' => 'Auth nicht verfügbar.'], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    initDatabase();
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'message' => 'Datenbank nicht bereit.'], JSON_UNESCAPED_UNICODE);
    exit;
}

SystemControl::boot();

if (!class_exists('Auth') || !Auth::isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'logout' => true, 'message' => 'Nicht angemeldet.'], JSON_UNESCAPED_UNICODE);
    exit;
}

if (!Auth::canOperateSystemControl() && SystemControl::shouldKickSession()) {
    SystemControl::kickCurrentSession('force_save_logout');
}

Presence::touch();

$state = SystemControl::clientState();
$state['csrf'] = SystemControl::csrfToken();
if (Auth::canOperateSystemControl()) {
    $state['force_save_logout'] = null;
}

if (Auth::isAdmin() || Auth::isMasterUser()) {
    $ru = dirname(__DIR__, 2) . '/includes/RemoteUpdateService.php';
    if (is_file($ru)) {
        require_once $ru;
        try {
            RemoteUpdateService::maybeBackgroundCheck(true);
            $notice = RemoteUpdateService::adminNotice();
            if (is_array($notice)) {
                $state['update_notice'] = $notice;
            }
        } catch (Throwable $e) {
            // Hintergrundprüfung darf den Heartbeat nicht stören
        }
    }
}

if (!Auth::canOperateSystemControl() && mt_rand(1, 25) === 1) {
    SystemControl::pruneOld();
}

echo json_encode($state, JSON_UNESCAPED_UNICODE);