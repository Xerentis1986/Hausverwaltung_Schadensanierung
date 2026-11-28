<?php
/**
 * Mail-Anhang: lokale Datei oder bei Bedarf aus Exchange (ohne Speichern).
 */
declare(strict_types=1);

require_once __DIR__ . '/includes/mail_bootstrap.php';
require_once __DIR__ . '/mail.service.class.php';

mail_bootstrap();

$id = (int) ($_GET['id'] ?? 0);
if ($id <= 0) {
    http_response_code(400);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Ungültige ID';
    exit;
}

$resolved = MailService::resolveAttachmentForDownload($id);
if (empty($resolved['ok'])) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo (string) ($resolved['message'] ?? 'Anhang nicht gefunden.');
    exit;
}

$filename = (string) ($resolved['filename'] ?? 'Anhang.bin');
$mime = (string) ($resolved['mime'] ?? 'application/octet-stream');
$ascii = preg_replace('/[^\x20-\x7E]/', '_', $filename) ?: 'download';
$inline = isset($_GET['inline']) && preg_match('#^image/|^application/pdf#i', $mime);

header('Content-Type: ' . $mime);
header(
    'Content-Disposition: ' . ($inline ? 'inline' : 'attachment')
    . '; filename="' . str_replace(['"', '\\'], '', $ascii) . '"'
    . "; filename*=UTF-8''" . rawurlencode($filename)
);
header('Cache-Control: private, max-age=0');
header('X-Content-Type-Options: nosniff');

if (!empty($resolved['path']) && is_file((string) $resolved['path'])) {
    header('Content-Length: ' . (string) filesize((string) $resolved['path']));
    readfile((string) $resolved['path']);
    exit;
}

$data = (string) ($resolved['data'] ?? '');
header('Content-Length: ' . (string) strlen($data));
echo $data;
exit;
