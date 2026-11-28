<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/preispflege_bootstrap.php';
preispflege_bootstrap();

header('Content-Type: application/json; charset=UTF-8');

$action = trim((string) ($_POST['action'] ?? $_GET['action'] ?? ''));

if ($action === 'preview') {
    if (!PreispflegeService::canCreate()) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Keine Berechtigung.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $result = PreispflegeService::preview($_POST);
    if (empty($result['success'])) {
        echo json_encode($result, JSON_UNESCAPED_UNICODE);
        exit;
    }
    $lines = $result['lines'] ?? [];
    $previewLines = array_slice($lines, 0, 200);
    echo json_encode([
        'success' => true,
        'mode' => 'permanent',
        'summary' => $result['summary'],
        'lines' => $previewLines,
        'lines_truncated' => count($lines) > 200,
        'lines_total' => count($lines),
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($action === 'preview_promotion') {
    if (!PreispflegeService::canCreate()) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Keine Berechtigung.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $result = PreispflegePromotionService::preview($_POST);
    if (empty($result['success'])) {
        echo json_encode($result, JSON_UNESCAPED_UNICODE);
        exit;
    }
    $lines = $result['lines'] ?? [];
    $previewLines = array_slice($lines, 0, 200);
    echo json_encode([
        'success' => true,
        'mode' => 'promotion',
        'summary' => $result['summary'],
        'lines' => $previewLines,
        'lines_truncated' => count($lines) > 200,
        'lines_total' => count($lines),
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

http_response_code(400);
echo json_encode(['success' => false, 'message' => 'Unbekannte Aktion.'], JSON_UNESCAPED_UNICODE);
