<?php
/**
 * Client-Logout nach Force-Save (Nicht-Master).
 */
require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../../includes/system_control.php';
require_once __DIR__ . '/../../includes/presence.php';

initDatabase();
SystemControl::boot();

$wantsJson = stripos((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json') !== false
    || strcasecmp((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? ''), 'XMLHttpRequest') === 0;

if (Auth::isLoggedIn() && !Auth::canOperateSystemControl()) {
    Presence::markCurrentUserOffline();
    SystemControl::logAction('system', 'forced_client_logout', null, 'logout');
    Auth::logout();
}

if ($wantsJson) {
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode(['ok' => true, 'logout' => true], JSON_UNESCAPED_UNICODE);
    exit;
}

header('Location: ../../login.php?forced=1');
exit;