<?php
/**
 * Artikel-Neuanlage aus Angebotsformular (AJAX)
 */

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../articles/article.class.php';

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

$name = trim((string)($_POST['name'] ?? ''));
if ($name === '') {
    http_response_code(422);
    echo json_encode(['success' => false, 'message' => 'Bitte eine Bezeichnung eingeben.']);
    exit;
}

$data = [
    'article_number' => trim((string)($_POST['article_number'] ?? '')),
    'name' => $name,
    'description' => trim((string)($_POST['description'] ?? '')),
    'category_id' => trim((string)($_POST['category_id'] ?? '')),
    'supplier_id' => trim((string)($_POST['supplier_id'] ?? '')),
    'supplier_article_number' => trim((string)($_POST['supplier_article_number'] ?? '')),
    'purchase_price' => (float)($_POST['purchase_price'] ?? 0),
    'selling_price' => (float)($_POST['selling_price'] ?? 0),
    'cost_price' => (float)($_POST['cost_price'] ?? 0),
    'unit' => trim((string)($_POST['unit'] ?? 'Stk')),
    'tax_rate' => (float)($_POST['tax_rate'] ?? 20),
    'stock_quantity' => (float)($_POST['stock_quantity'] ?? 0),
    'min_stock' => (float)($_POST['min_stock'] ?? 0),
    'max_stock' => (float)($_POST['max_stock'] ?? 0),
    'reorder_point' => (float)($_POST['reorder_point'] ?? 0),
    'storage_location' => trim((string)($_POST['storage_location'] ?? '')),
    'barcode' => trim((string)($_POST['barcode'] ?? '')),
    'is_active' => 1,
    'is_service' => !empty($_POST['is_service']) ? 1 : 0,
    'notes' => trim((string)($_POST['notes'] ?? '')),
    'user_id' => (int)($_SESSION['user_id'] ?? 0),
];

if ($data['unit'] === '') {
    $data['unit'] = 'Stk';
}

$result = Article::create($data);
if (empty($result['success'])) {
    http_response_code(422);
    echo json_encode(['success' => false, 'message' => $result['message'] ?? 'Artikel konnte nicht erstellt werden.']);
    exit;
}

$articleId = (int)($result['id'] ?? 0);
$article = $articleId > 0 ? Article::getById($articleId) : null;
if (!$article) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Artikel wurde erstellt, konnte aber nicht geladen werden.']);
    exit;
}

$effectivePrice = (float)($article['selling_price'] ?? 0);

echo json_encode([
    'success' => true,
    'article' => [
        'id' => (int)$article['id'],
        'name' => (string)$article['name'],
        'article_number' => (string)($article['article_number'] ?? ''),
        'unit' => (string)($article['unit'] ?? 'Stk'),
        'effective_price' => $effectivePrice,
        'purchase_price' => (float)($article['purchase_price'] ?? 0),
        'cost_price' => (float)($article['cost_price'] ?? 0),
    ]
], JSON_UNESCAPED_UNICODE);

