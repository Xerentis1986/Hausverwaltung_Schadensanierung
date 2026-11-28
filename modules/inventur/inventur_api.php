<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/inventur_bootstrap.php';
inventur_bootstrap();

header('Content-Type: application/json; charset=UTF-8');

$action = trim((string) ($_POST['action'] ?? $_GET['action'] ?? ''));
$userId = inventur_user_id();

try {
    switch ($action) {
        case 'count':
            $lineId = (int) ($_POST['line_id'] ?? 0);
            $qty = (float) ($_POST['qty'] ?? 0);
            $mode = (($_POST['mode'] ?? 'set') === 'add') ? 'add' : 'set';
            $notes = trim((string) ($_POST['notes'] ?? ''));
            echo json_encode(InventurService::countLine($lineId, $qty, $userId, $mode, $notes), JSON_UNESCAPED_UNICODE);
            break;

        case 'scan':
            $sessionId = (int) ($_POST['session_id'] ?? 0);
            $code = trim((string) ($_POST['code'] ?? ''));
            $qty = (float) ($_POST['qty'] ?? 1);
            $mode = (($_POST['mode'] ?? 'add') === 'set') ? 'set' : 'add';
            echo json_encode(InventurService::countByCode($sessionId, $code, $qty, $userId, $mode), JSON_UNESCAPED_UNICODE);
            break;

        case 'progress':
            $sessionId = (int) ($_GET['session_id'] ?? $_POST['session_id'] ?? 0);
            echo json_encode([
                'success' => true,
                'progress' => InventurService::getProgress($sessionId),
            ], JSON_UNESCAPED_UNICODE);
            break;

        case 'start':
            echo json_encode(InventurService::startSession((int) ($_POST['session_id'] ?? 0), $userId), JSON_UNESCAPED_UNICODE);
            break;

        case 'complete':
            echo json_encode(InventurService::completeSession((int) ($_POST['session_id'] ?? 0), $userId), JSON_UNESCAPED_UNICODE);
            break;

        case 'cancel':
            echo json_encode(InventurService::cancelSession((int) ($_POST['session_id'] ?? 0), $userId), JSON_UNESCAPED_UNICODE);
            break;

        case 'apply_stock':
            echo json_encode(InventurService::applyStock((int) ($_POST['session_id'] ?? 0), $userId), JSON_UNESCAPED_UNICODE);
            break;

        default:
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Unbekannte Aktion.'], JSON_UNESCAPED_UNICODE);
    }
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Serverfehler: ' . $e->getMessage()], JSON_UNESCAPED_UNICODE);
}
