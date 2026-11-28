<?php
/**
 * Gedrosselter JS-Clientfehler (eingeloggt, ohne Secrets).
 */
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../../includes/system_control.php';

try {
    initDatabase();
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false], JSON_UNESCAPED_UNICODE);
    exit;
}

SystemControl::boot();

if (!Auth::isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['ok' => false], JSON_UNESCAPED_UNICODE);
    exit;
}

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false], JSON_UNESCAPED_UNICODE);
    exit;
}

$raw = file_get_contents('php://input');
$payload = [];
if (is_string($raw) && $raw !== '') {
    $decoded = json_decode($raw, true);
    if (is_array($decoded)) {
        $payload = $decoded;
    }
}
if ($payload === []) {
    $payload = $_POST;
}

$token = (string) ($payload['csrf'] ?? ($_SERVER['HTTP_X_CRM_CSRF'] ?? ''));
if (!SystemControl::csrfCheck($token)) {
    http_response_code(403);
    echo json_encode(['ok' => false], JSON_UNESCAPED_UNICODE);
    exit;
}

$message = trim((string) ($payload['message'] ?? ''));
$file = isset($payload['file']) ? (string) $payload['file'] : null;
$line = isset($payload['line']) && $payload['line'] !== '' ? (int) $payload['line'] : null;
$stack = isset($payload['stack']) ? (string) $payload['stack'] : null;
$screen = isset($payload['screen']) ? (string) $payload['screen'] : null;

if ($message === '') {
    echo json_encode(['ok' => true, 'ignored' => true], JSON_UNESCAPED_UNICODE);
    exit;
}

$ok = SystemControl::logClientError($message, $file, $line, $stack, $screen);
echo json_encode(['ok' => $ok], JSON_UNESCAPED_UNICODE);
