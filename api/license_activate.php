<?php
/**
 * Server-zu-Server und Browser: Shop / License-Server trägt eine bezahlte Lizenz ein.
 */
declare(strict_types=1);

$origin = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
if ($origin !== '') {
    header('Access-Control-Allow-Origin: ' . $origin);
    header('Vary: Origin');
} else {
    header('Access-Control-Allow-Origin: *');
}
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, X-Shop-Secret, X-License-Token');
header('Access-Control-Max-Age: 600');
header('Content-Type: application/json; charset=UTF-8');

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

require_once dirname(__DIR__) . '/includes/License.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['status' => 'error', 'message' => 'Method Not Allowed']);
    exit;
}

$raw = file_get_contents('php://input');
$input = json_decode((string) $raw, true);
if (!is_array($input)) {
    $input = $_POST;
}

$result = License::activateFromShop($input);
$result['domain'] = $result['domain'] ?? License::getCurrentDomain();

http_response_code(($result['status'] ?? '') === 'success' ? 200 : 400);
echo json_encode($result, JSON_UNESCAPED_UNICODE);
