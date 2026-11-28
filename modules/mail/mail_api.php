<?php
/**
 * ERP Mail API
 */
declare(strict_types=1);

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../../includes/License.php';
require_once __DIR__ . '/mail.service.class.php';
require_once __DIR__ . '/../../includes/document_mail.php';

initDatabase();
Auth::requireLogin();
License::enforceModule('mail');

header('Content-Type: application/json; charset=utf-8');
ob_start();
register_shutdown_function(static function (): void {
    $out = '';
    while (ob_get_level() > 0) {
        $out .= (string) ob_get_clean();
    }
    $trim = ltrim($out);
    $jsonStart = strpos($trim, '{');
    if ($jsonStart !== false) {
        $jsonPart = $jsonStart === 0 ? $trim : substr($trim, $jsonStart);
        $decoded = json_decode($jsonPart, true);
        if (is_array($decoded)) {
            echo $jsonPart;
            return;
        }
    }
    if ($trim !== '' && $trim[0] === '[') {
        echo $out;
        return;
    }

    $flags = JSON_UNESCAPED_UNICODE;
    if (defined('JSON_INVALID_UTF8_SUBSTITUTE')) {
        $flags |= JSON_INVALID_UTF8_SUBSTITUTE;
    }
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: application/json; charset=utf-8');
    }

    $msg = 'Ungültige Server-Antwort.';
    $last = error_get_last();
    $fatalTypes = [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR];
    if (defined('E_RECOVERABLE_ERROR')) {
        $fatalTypes[] = E_RECOVERABLE_ERROR;
    }

    if ($trim === '') {
        if (is_array($last) && in_array((int) ($last['type'] ?? 0), $fatalTypes, true)) {
            $msg = 'PHP-Fehler: ' . (string) ($last['message'] ?? '')
                . ' (' . basename((string) ($last['file'] ?? '')) . ':' . (int) ($last['line'] ?? 0) . ')';
        } else {
            $msg = 'Leere Server-Antwort (Timeout, Speicherlimit oder PHP-Abbruch).';
        }
    } elseif (strncmp($trim, '%PDF', 4) === 0) {
        $msg = 'PDF-Erzeugung hat die API-Antwort überschrieben.';
    } else {
        $plain = trim((string) preg_replace('/\s+/', ' ', strip_tags($trim)));
        if ($plain !== '') {
            $msg = function_exists('mb_substr') ? mb_substr($plain, 0, 220) : substr($plain, 0, 220);
        }
    }
    echo json_encode(['ok' => false, 'message' => $msg], $flags);
});

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'message' => 'POST erforderlich'], JSON_UNESCAPED_UNICODE);
    exit;
}

$contentType = (string) ($_SERVER['CONTENT_TYPE'] ?? $_SERVER['HTTP_CONTENT_TYPE'] ?? '');
if (stripos($contentType, 'multipart/form-data') !== false || !empty($_FILES)) {
    $payload = $_POST;
} else {
    $raw = file_get_contents('php://input');
    $payload = json_decode($raw ?: '{}', true);
    if (!is_array($payload)) {
        $payload = $_POST;
    }
}

$action = (string) ($payload['action'] ?? '');
$userId = (int) ($_SESSION['user_id'] ?? 0);

try {
    switch ($action) {
        case 'list':
            $folder = (string) ($payload['folder'] ?? 'inbox');
            $search = trim((string) ($payload['q'] ?? ''));
            $messages = MailService::listMessages($folder, $userId, $search);
            echo json_encode(['ok' => true, 'messages' => $messages], JSON_UNESCAPED_UNICODE);
            break;

        case 'get':
            $id = (int) ($payload['id'] ?? 0);
            $msg = MailService::getMessage($id);
            if (!$msg) {
                throw new RuntimeException('Nachricht nicht gefunden.');
            }
            MailService::markRead($id);
            echo json_encode(['ok' => true, 'message' => $msg], JSON_UNESCAPED_UNICODE);
            break;

        case 'save_draft':
            $result = MailService::saveDraft($payload, $userId);
            echo json_encode($result, JSON_UNESCAPED_UNICODE);
            break;

        case 'send':
            $result = MailService::sendMessage($payload, $userId);
            echo json_encode($result, JSON_UNESCAPED_UNICODE);
            break;

        case 'send_document':
            $result = MailService::sendDocument($payload, $userId);
            echo json_encode($result, JSON_UNESCAPED_UNICODE);
            break;

        case 'delete':
            $id = (int) ($payload['id'] ?? 0);
            $result = MailService::moveToTrash($id);
            echo json_encode($result, JSON_UNESCAPED_UNICODE);
            break;

        case 'sync_inbox':
            $result = MailService::syncInbox($userId);
            echo json_encode($result, JSON_UNESCAPED_UNICODE);
            break;

        case 'test_inbox':
            $result = MailService::testInboxConnection();
            echo json_encode($result, JSON_UNESCAPED_UNICODE);
            break;

        case 'document_context':
            $type = (string) ($payload['document_type'] ?? '');
            $id = (int) ($payload['document_id'] ?? 0);
            $ctx = document_mail_context($type, $id);
            if (!$ctx) {
                throw new RuntimeException('Beleg nicht gefunden.');
            }
            echo json_encode(['ok' => true, 'context' => $ctx], JSON_UNESCAPED_UNICODE);
            break;

        case 'get_signature':
            $personal = MailService::getUserSignatureHtml($userId);
            $effective = MailService::getEffectiveSignatureHtml($userId);
            echo json_encode([
                'ok' => true,
                'signature_html' => $effective,
                'personal_signature_html' => $personal,
                'has_signature' => $effective !== '',
                'has_personal' => $personal !== '',
            ], JSON_UNESCAPED_UNICODE);
            break;

        case 'upload_attachment':
            if (empty($_FILES['file'])) {
                throw new RuntimeException('Keine Datei übermittelt.');
            }
            $file = $_FILES['file'];
            if (is_array($file['name'] ?? null)) {
                throw new RuntimeException('Bitte Dateien einzeln hochladen.');
            }
            $result = MailService::stageUploadedFile($file, $userId);
            if (empty($result['ok'])) {
                http_response_code(400);
            }
            echo json_encode($result, JSON_UNESCAPED_UNICODE);
            break;

        case 'stage_document':
            $type = (string) ($payload['document_type'] ?? '');
            $id = (int) ($payload['document_id'] ?? 0);
            $result = MailService::stageDocumentPdf($type, $id, $userId);
            if (empty($result['ok'])) {
                http_response_code(400);
            }
            echo json_encode($result, JSON_UNESCAPED_UNICODE);
            break;

        case 'remove_attachment':
            $token = trim((string) ($payload['token'] ?? ''));
            $result = MailService::removeStagedAttachment($token, $userId);
            if (empty($result['ok'])) {
                http_response_code(400);
            }
            echo json_encode($result, JSON_UNESCAPED_UNICODE);
            break;

        case 'search_documents':
            $type = (string) ($payload['document_type'] ?? 'invoice');
            $q = trim((string) ($payload['q'] ?? ''));
            $docs = MailService::searchDocuments($type, $q, 30);
            echo json_encode([
                'ok' => true,
                'documents' => $docs,
                'types' => MailService::documentTemplateTypeLabels(),
                // Listen/Auswertungen: siehe MailService::listExportAttachmentSources()
                'export_sources' => MailService::listExportAttachmentSources(),
            ], JSON_UNESCAPED_UNICODE);
            break;

        default:
            http_response_code(400);
            echo json_encode(['ok' => false, 'message' => 'Unbekannte Aktion.'], JSON_UNESCAPED_UNICODE);
    }
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'message' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
}
