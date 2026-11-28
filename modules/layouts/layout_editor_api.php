<?php
/**
 * Layout-Editor API (nur POST/JSON)
 */

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Content-Type: text/plain; charset=utf-8');
    echo 'layout-editor-api-ready-v7';
    exit;
}

function layoutEditorApiFatal(array $payload, int $code = 500): void {
    if (!headers_sent()) {
        http_response_code($code);
        header('Content-Type: application/json; charset=utf-8');
    }
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    require_once __DIR__ . '/../auth.php';
    require_once __DIR__ . '/../../db/database.php';
    require_once __DIR__ . '/../settings/settings.class.php';
    require_once __DIR__ . '/layout_template.class.php';
    require_once __DIR__ . '/layout_base.helper.php';
    initDatabase();
    if (!Auth::isLoggedIn()) {
        layoutEditorApiFatal(['success' => false, 'message' => 'Nicht angemeldet.'], 401);
    }
    if (!Auth::isAdmin()) {
        layoutEditorApiFatal(['success' => false, 'message' => 'Keine Berechtigung.'], 403);
    }
} catch (Throwable $e) {
    layoutEditorApiFatal(['success' => false, 'message' => $e->getMessage()], 500);
}

require_once __DIR__ . '/layout_editor_functions.inc.php';
require_once __DIR__ . '/layout_editor_api_handlers.inc.php';
layoutEditorHandleApiRequest();
