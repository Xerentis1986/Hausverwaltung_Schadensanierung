<?php
/**
 * Spaltenlayout lesen und speichern (nur eingeloggte Benutzer).
 * GET  ?list_key=modules/customers/index.php
 * POST {csrf, list_key, columns:[{key,label,visible,extra?}], compact?:bool} oder {csrf, list_key, reset:true}
 */
declare(strict_types=1);

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');

require_once __DIR__ . '/../modules/auth.php';
require_once __DIR__ . '/../db/database.php';
require_once __DIR__ . '/../includes/system_control.php';
require_once __DIR__ . '/../includes/column_layout.php';

try {
    initDatabase();
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'message' => 'Datenbank nicht erreichbar.'], JSON_UNESCAPED_UNICODE);
    exit;
}

Auth::requireLogin();

$userId = (int) ($_SESSION['user_id'] ?? 0);
if ($userId <= 0) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'message' => 'Nicht angemeldet.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));

if ($method === 'GET') {
    $listKey = trim((string) ($_GET['list_key'] ?? ''));
    if (!column_layout_valid_list_key($listKey)) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'message' => 'list_key fehlt oder ist ungültig.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $layouts = column_layout_layouts_for_key($userId, $listKey);
    $entity = '';
    $catalog = [];
    $columnsFile = __DIR__ . '/../includes/list_columns.php';
    if (is_file($columnsFile)) {
        require_once $columnsFile;
        $entity = (string) (list_columns_entity_for_list_key($listKey) ?? '');
        if ($entity !== '') {
            $catalog = list_columns_public_catalog($entity);
        }
    }
    echo json_encode([
        'ok' => true,
        'list_key' => column_layout_base_key($listKey),
        'entity' => $entity,
        'catalog' => $catalog,
        'layouts' => $layouts === [] ? new stdClass() : $layouts,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($method !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'message' => 'Methode nicht erlaubt.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$payload = [];
$raw = file_get_contents('php://input');
if (is_string($raw) && $raw !== '') {
    $decoded = json_decode($raw, true);
    if (is_array($decoded)) {
        $payload = $decoded;
    }
}
if ($payload === [] && $_POST !== []) {
    $payload = $_POST;
}

$token = (string) ($payload['csrf'] ?? ($_SERVER['HTTP_X_CRM_CSRF'] ?? ''));
if (!SystemControl::csrfCheck($token)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'message' => 'Sicherheitsprüfung fehlgeschlagen.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$listKey = trim((string) ($payload['list_key'] ?? ''));
if (!column_layout_valid_list_key($listKey)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'message' => 'list_key fehlt oder ist ungültig.'], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    if (!empty($payload['reset'])) {
        column_layout_reset($userId, $listKey);
        echo json_encode(['ok' => true, 'reset' => true], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $columnsIn = $payload['columns'] ?? null;
    if (!is_array($columnsIn)) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'message' => 'columns fehlt.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $columns = column_layout_normalize_columns($columnsIn, column_layout_extra_allowlist($listKey));
    if ($columns === []) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'message' => 'Keine gültigen Spalten.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $compact = column_layout_flag_true($payload['compact'] ?? false);
    column_layout_save($userId, $listKey, $columns, $compact);
    echo json_encode(['ok' => true, 'columns' => $columns, 'compact' => $compact], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'message' => 'Speichern fehlgeschlagen.'], JSON_UNESCAPED_UNICODE);
}
