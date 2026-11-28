<?php
/**
 * Etiketten-Druck (PDF / ZPL)
 */
require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/label_template.class.php';
require_once __DIR__ . '/label_renderer.class.php';

initDatabase();
Auth::requireLogin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

$templateId = (int)($_POST['template_id'] ?? 0);
$copies = max(1, min(999, (int)($_POST['copies'] ?? 1)));
$format = strtolower(trim((string)($_POST['format'] ?? 'pdf')));
$articleIds = $_POST['article_ids'] ?? [];
if (!is_array($articleIds)) {
    $articleIds = array_filter(array_map('intval', explode(',', (string)$articleIds)));
}

$template = $templateId > 0 ? LabelTemplate::getById($templateId) : LabelTemplate::getDefault();
if (!$template) {
    die('Keine Etiketten-Vorlage gefunden.');
}

$articles = LabelRenderer::loadArticles($articleIds);
if ($articles === []) {
    die('Keine Artikel ausgewählt.');
}

LabelTemplate::logPrintJob((int)($_SESSION['user_id'] ?? 0), (int)$template['id'], $articleIds, $copies, $format);

try {
    if ($format === 'zpl') {
        header('Content-Type: text/plain; charset=utf-8');
        header('Content-Disposition: attachment; filename="etiketten_' . date('Y-m-d_His') . '.zpl"');
        echo LabelRenderer::renderZpl($template, $articles, $copies);
        exit;
    }

    LabelRenderer::renderPdf($template, $articles, $copies, !empty($_POST['inline']));
} catch (Throwable $e) {
    header('Content-Type: text/plain; charset=utf-8', true, 500);
    echo 'Druckfehler: ' . $e->getMessage();
}
