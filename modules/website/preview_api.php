<?php
declare(strict_types=1);

require_once __DIR__ . '/cms_auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/website.class.php';

initDatabase();
cms_require_access();

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['ok' => false, 'message' => 'POST erforderlich']);
    exit;
}

$raw = file_get_contents('php://input');
$input = json_decode($raw ?: '{}', true);
if (!is_array($input)) {
    echo json_encode(['ok' => false, 'message' => 'Ungültiges JSON']);
    exit;
}

$page = WebsiteCms::previewPageFromDraft($input);
if (!$page) {
    echo json_encode(['ok' => false, 'message' => 'Vorschau fehlgeschlagen']);
    exit;
}

echo json_encode(['ok' => true, 'page' => $page], JSON_UNESCAPED_UNICODE);
