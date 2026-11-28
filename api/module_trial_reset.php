<?php
/**
 * Modul-Testzeitraum zurücksetzen (intern)
 */
header('Content-Type: application/json; charset=UTF-8');

require_once __DIR__ . '/../modules/auth.php';
require_once __DIR__ . '/../includes/License.php';

Auth::requireLogin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['status' => 'error', 'message' => 'Method Not Allowed'], JSON_UNESCAPED_UNICODE);
    exit;
}

if (!Auth::isMasterUser()) {
    http_response_code(403);
    echo json_encode(['status' => 'error', 'message' => 'Keine Berechtigung für diese Aktion.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
$moduleKey = trim((string) ($input['module'] ?? $_POST['module'] ?? ''));

if ($moduleKey === '') {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Modul fehlt.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$result = License::resetModuleTrial($moduleKey);

if ($result['status'] !== 'success') {
    http_response_code(400);
}

echo json_encode($result, JSON_UNESCAPED_UNICODE);
