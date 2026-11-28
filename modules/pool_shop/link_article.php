<?php
/**
 * Artikel-Verknüpfung für Konfigurator-Position (AJAX)
 */
require_once __DIR__ . '/../website/cms_auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/pool_shop_article_sync.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'POST erforderlich']);
    exit;
}

try {
    initDatabase();
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Datenbankfehler']);
    exit;
}

$input = json_decode((string) file_get_contents('php://input'), true);
if (!is_array($input)) {
    $input = $_POST;
}

$itemId = (int) ($input['item_id'] ?? 0);
$articleId = (int) ($input['article_id'] ?? 0);

if ($itemId <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Position ungültig']);
    exit;
}

try {
    if ($articleId > 0) {
        PoolShopArticleSync::linkArticleToPoolItem($itemId, $articleId);
        require_once __DIR__ . '/../articles/article.class.php';
        $article = Article::getById($articleId);
        echo json_encode([
            'success' => true,
            'message' => 'Artikel verknüpft',
            'article' => $article ? [
                'id' => (int) $article['id'],
                'article_number' => $article['article_number'],
                'name' => $article['name'],
                'selling_price' => (float) $article['selling_price'],
            ] : null,
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    PoolShopArticleSync::linkArticleToPoolItem($itemId, 0);
    echo json_encode(['success' => true, 'message' => 'Verknüpfung entfernt'], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
}
