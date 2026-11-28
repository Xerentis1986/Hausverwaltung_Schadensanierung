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

$q = trim((string)($_GET['q'] ?? ''));
$limit = (int)($_GET['limit'] ?? 15);
$units = ArticleUnit::search($q, $limit);

echo json_encode([
    'success' => true,
    'units' => array_map(static function ($u) {
        return [
            'id' => (int)$u['id'],
            'code' => (string)$u['code'],
            'name' => (string)$u['name'],
            'is_default' => !empty($u['is_default']),
        ];
    }, $units),
], JSON_UNESCAPED_UNICODE);
