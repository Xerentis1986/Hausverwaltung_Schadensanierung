<?php
require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/article_unit.class.php';

header('Content-Type: application/json; charset=utf-8');

try {
    initDatabase();
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Datenbankfehler']);
    exit;
}

if (!Auth::isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Nicht eingeloggt']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Methode nicht erlaubt']);
    exit;
}

$code = trim((string)($_POST['code'] ?? ''));
$name = trim((string)($_POST['name'] ?? ''));
$result = ArticleUnit::createQuick($code, $name);

if (empty($result['success'])) {
    http_response_code(422);
    echo json_encode(['success' => false, 'message' => $result['message'] ?? 'Einheit konnte nicht erstellt werden.']);
    exit;
}

$unit = $result['unit'] ?? ArticleUnit::findByCode($code);
echo json_encode([
    'success' => true,
    'created' => !empty($result['created']),
    'unit' => [
        'id' => (int)($unit['id'] ?? $result['id'] ?? 0),
        'code' => (string)($unit['code'] ?? $code),
        'name' => (string)($unit['name'] ?? ($name !== '' ? $name : $code)),
    ],
], JSON_UNESCAPED_UNICODE);
