<?php
/**
 * Admin Beleglayout-Editor (MVP)
 */

if (isset($_GET['ping'])) {
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    echo 'layout-editor-ping-v5';
    exit;
}

if (isset($_GET['probe'])) {
    header('Content-Type: text/plain; charset=utf-8');
    echo 'layout-editor-probe-v6';
    exit;
}

if (isset($_GET['trace'])) {
    header('Content-Type: text/plain; charset=utf-8');
    $trace = ['start'];
    try {
        require_once __DIR__ . '/../auth.php';
        $trace[] = 'auth';
        require_once __DIR__ . '/../../db/database.php';
        $trace[] = 'database';
        initDatabase();
        $trace[] = 'initDatabase';
        require_once __DIR__ . '/../settings/settings.class.php';
        require_once __DIR__ . '/layout_template.class.php';
        require_once __DIR__ . '/layout_base.helper.php';
        $trace[] = 'includes';
        $trace[] = 'docTypes=' . count(Settings::getDocumentLayoutTypes());
        $trace[] = 'zones=' . count(layoutEditorBaseZones());
        $trace[] = 'done';
    } catch (Throwable $e) {
        $trace[] = 'ERROR: ' . $e->getMessage();
    }
    echo implode("\n", $trace);
    exit;
}

function layoutEditorShowFatalError($message, $file = '', $line = 0) {
    if (!headers_sent()) {
        header('Content-Type: text/html; charset=utf-8');
        http_response_code(500);
    }
    echo '<!DOCTYPE html><html lang="de"><head><meta charset="UTF-8"><title>Layout-Editor Fehler</title></head>';
    echo '<body style="font-family:Arial,sans-serif;padding:24px;max-width:900px;margin:0 auto;">';
    echo '<h1>Beleglayout-Editor – Fehler</h1>';
    echo '<p style="color:#b91c1c;">' . htmlspecialchars((string)$message, ENT_QUOTES, 'UTF-8') . '</p>';
    if ($file !== '') {
        echo '<pre style="background:#fef2f2;padding:12px;border-radius:8px;overflow:auto;">';
        echo htmlspecialchars($file . ($line > 0 ? ':' . $line : ''), ENT_QUOTES, 'UTF-8');
        echo '</pre>';
    }
    echo '<p><a href="layout_diag.php">Diagnose-Seite öffnen</a></p>';
    echo '</body></html>';
}

register_shutdown_function(static function () {
    $error = error_get_last();
    if (!$error) {
        return;
    }
    $fatalTypes = [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR];
    if (!in_array((int)$error['type'], $fatalTypes, true)) {
        return;
    }
    layoutEditorShowFatalError(
        (string)($error['message'] ?? 'Unbekannter Fehler'),
        (string)($error['file'] ?? ''),
        (int)($error['line'] ?? 0)
    );
});

if (isset($_GET['layout_diag'])) {
    require __DIR__ . '/layout_diag.php';
    exit;
}

$layoutEditorRequiredFiles = [
    'layout_base.helper.php',
    'layout_template.class.php',
    'layout_preview_renderer.php',
    'layout_editor_app.js',
];
$layoutEditorMissing = [];
foreach ($layoutEditorRequiredFiles as $layoutEditorFile) {
    if (!is_file(__DIR__ . '/' . $layoutEditorFile)) {
        $layoutEditorMissing[] = $layoutEditorFile;
    }
}
if ($layoutEditorMissing !== []) {
    layoutEditorShowFatalError('Fehlende Dateien im Ordner modules/layouts/: ' . implode(', ', $layoutEditorMissing));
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
        header('Location: ../../login.php');
        exit;
    }
    if (!Auth::isAdmin()) {
        header('Location: ../../index.php?error=no_permission');
        exit;
    }
} catch (Throwable $e) {
    layoutEditorShowFatalError($e->getMessage(), $e->getFile(), $e->getLine());
    exit;
}

require_once __DIR__ . '/layout_editor_functions.inc.php';
require_once __DIR__ . '/layout_editor_api_handlers.inc.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    layoutEditorHandleApiRequest();
}

require_once __DIR__ . '/layout_editor_data.inc.php';

if (defined('LAYOUT_EDITOR_API_ONLY') && LAYOUT_EDITOR_API_ONLY === true) {
    return;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $query = (string)($_SERVER['QUERY_STRING'] ?? '');
    $target = 'layout_editor.php';
    if ($query !== '') {
        $target .= '?' . $query;
    }
    header('Location: ' . $target);
    exit;
}
