<?php
/**
 * Download einer Einsatz-Medien-Datei (mit Berechtigung)
 */
require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/deployment_documents.class.php';

initDatabase();
Auth::requireLogin();

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
    http_response_code(400);
    die('Ungültige ID');
}

$row = DeploymentDocuments::getFileRecord($id);
if (!$row) {
    http_response_code(404);
    die('Datei nicht gefunden');
}

$path = DeploymentDocuments::absolutePathFromRecord($row);
if (!is_file($path)) {
    http_response_code(404);
    die('Datei nicht auf dem Server');
}

$mime = $row['mime_type'] ?: 'application/octet-stream';
$fname = $row['original_filename'] ?: 'download';
$inline = isset($_GET['inline']) && preg_match('#^image/|^application/pdf#', $mime);

header('Content-Type: ' . $mime);
header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . str_replace('"', '', $fname) . '"');
header('Content-Length: ' . filesize($path));
header('Cache-Control: private, max-age=0');
readfile($path);
exit;
