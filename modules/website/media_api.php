<?php
/**
 * Medien-API für TinyMCE & Medienbibliothek (nur Admin)
 */
declare(strict_types=1);

require_once __DIR__ . '/cms_auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/website_media.class.php';

initDatabase();
cms_require_access();

header('Content-Type: application/json; charset=utf-8');

$action = $_GET['action'] ?? $_POST['action'] ?? 'list';

function media_json(array $data, int $code = 200): void
{
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

$userId = isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;

if ($action === 'list') {
    media_json(['ok' => true, 'items' => WebsiteMedia::listAll()]);
}

if ($action === 'upload') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        media_json(['ok' => false, 'message' => 'POST erforderlich'], 405);
    }
    $fileKey = isset($_FILES['file']) ? 'file' : (isset($_FILES['image']) ? 'image' : null);
    if ($fileKey === null) {
        media_json(['ok' => false, 'message' => 'Keine Datei'], 400);
    }
    $alt = trim((string) ($_POST['alt_text'] ?? ''));
    $title = trim((string) ($_POST['title'] ?? ''));
    $res = WebsiteMedia::handleUpload($_FILES[$fileKey], $userId, $alt ?: null, $title ?: null);
    if (!$res['ok']) {
        media_json(['ok' => false, 'message' => $res['message'] ?? 'Upload fehlgeschlagen'], 400);
    }
    $media = $res['media'];
    media_json([
        'ok' => true,
        'media' => $media,
        'location' => $media['public_url'] ?? '',
    ]);
}

if ($action === 'delete') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        media_json(['ok' => false, 'message' => 'POST erforderlich'], 405);
    }
    $id = (int) ($_POST['id'] ?? 0);
    if ($id <= 0) {
        media_json(['ok' => false, 'message' => 'ID fehlt'], 400);
    }
    if (!WebsiteMedia::deleteById($id)) {
        media_json(['ok' => false, 'message' => 'Medium nicht gefunden'], 404);
    }
    media_json(['ok' => true]);
}

if ($action === 'update') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        media_json(['ok' => false, 'message' => 'POST erforderlich'], 405);
    }
    $id = (int) ($_POST['id'] ?? 0);
    if ($id <= 0) {
        media_json(['ok' => false, 'message' => 'ID fehlt'], 400);
    }
    WebsiteMedia::updateMeta(
        $id,
        trim((string) ($_POST['alt_text'] ?? '')),
        trim((string) ($_POST['title'] ?? ''))
    );
    $row = WebsiteMedia::getById($id);
    media_json(['ok' => true, 'media' => $row]);
}

media_json(['ok' => false, 'message' => 'Unbekannte action'], 400);
