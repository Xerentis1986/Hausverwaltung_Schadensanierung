<?php
/**
 * Artikel-Sync CRM → HelloCash (manuell / Cron)
 *
 * Aufruf: article_sync.php?limit=100
 * Optional: article_sync.php?article_id=123
 * JSON-Antwort für Automatisierung
 */
require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../../includes/License.php';
require_once __DIR__ . '/pos_settings.class.php';
require_once __DIR__ . '/pos.service.class.php';

initDatabase();
Auth::requireLogin();
License::enforceModule('pos');

header('Content-Type: application/json; charset=utf-8');

if (!PosSettings::isConfigured()) {
    http_response_code(503);
    echo json_encode(['success' => false, 'message' => 'HelloCash nicht konfiguriert.']);
    exit;
}

$articleId = (int) ($_GET['article_id'] ?? $_POST['article_id'] ?? 0);
$limit = max(1, min(500, (int) ($_GET['limit'] ?? $_POST['limit'] ?? 100)));

if ($articleId > 0) {
    echo json_encode(PosService::syncArticle($articleId));
    exit;
}

echo json_encode(PosService::syncAllArticles($limit));
