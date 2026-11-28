<?php
/**
 * Presence-API: wer ist online.
 * Master: alle inkl. Admins und Masteruser.
 * Admin: alle außer Masteruser.
 * Andere Rollen: 403. Keine Session-IDs oder IPs.
 */
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../../includes/system_control.php';
require_once __DIR__ . '/../../includes/presence.php';

try {
    initDatabase();
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'message' => 'Datenbank nicht bereit.'], JSON_UNESCAPED_UNICODE);
    exit;
}

if (!Auth::isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'message' => 'Nicht angemeldet.'], JSON_UNESCAPED_UNICODE);
    exit;
}

if (!Presence::canView()) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'message' => 'Keine Berechtigung.'], JSON_UNESCAPED_UNICODE);
    exit;
}

if (!Auth::isMasterUser() && SystemControl::shouldKickSession()) {
    SystemControl::kickCurrentSession('force_save_logout');
}

Presence::touch();
$payload = Presence::payloadForViewer();
if (empty($payload['ok'])) {
    $msg = (string) ($payload['message'] ?? 'Keine Berechtigung.');
    if ($msg === 'Nicht angemeldet.') {
        http_response_code(401);
    } elseif ($msg === 'Presence nicht verfügbar.') {
        http_response_code(500);
    } else {
        http_response_code(403);
    }
}

echo json_encode($payload, JSON_UNESCAPED_UNICODE);
