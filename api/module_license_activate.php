<?php
/**
 * Modul-Lizenz aktivieren (z. B. Registrierkasse)
 */
header('Content-Type: application/json; charset=UTF-8');

require_once __DIR__ . '/../includes/License.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['status' => 'error', 'message' => 'Method Not Allowed'], JSON_UNESCAPED_UNICODE);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
$moduleKey = trim((string) ($input['module'] ?? ''));
$key = trim((string) ($input['license_key'] ?? ''));

if ($moduleKey === '') {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Modul fehlt.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$result = License::activateModule($moduleKey, $key);

if ($result['status'] !== 'success') {
    http_response_code(400);
}

echo json_encode($result, JSON_UNESCAPED_UNICODE);
