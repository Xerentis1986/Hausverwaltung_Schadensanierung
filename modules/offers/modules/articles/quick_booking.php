<?php
/**
 * Schnellbuchung API für Lagerbestand
 */
ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/article.class.php';

header('Content-Type: application/json; charset=utf-8');

try {
    initDatabase();
    Auth::requireLogin();

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new Exception('Nur POST erlaubt.');
    }

    $articleId = intval($_POST['article_id'] ?? 0);
    $delta = floatval($_POST['delta'] ?? 0);
    if ($articleId <= 0) {
        throw new Exception('Ungültige Artikel-ID.');
    }
    if (abs($delta) < 0.00001) {
        throw new Exception('Ungültige Buchungsmenge.');
    }

    $label = $delta > 0 ? '+' . $delta : (string)$delta;
    $res = Article::quickBook($articleId, $delta, $_SESSION['user_id'] ?? null, 'Schnellbuchung ' . $label);
    if (!$res['success']) {
        throw new Exception($res['message'] ?? 'Buchung fehlgeschlagen.');
    }

    echo json_encode([
        'success' => true,
        'article_id' => $articleId,
        'new_stock' => $res['new_stock'],
        'old_stock' => $res['old_stock']
    ], JSON_UNESCAPED_UNICODE);
    exit;
} catch (Exception $e) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
    exit;
}

