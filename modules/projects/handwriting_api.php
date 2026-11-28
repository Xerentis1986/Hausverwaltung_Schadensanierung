<?php
/**
 * API: Handschriftliche Projektnotizen (JSON)
 */
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/project.class.php';

Auth::requireLogin();

try {
    initDatabase();
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Datenbankfehler']);
    exit;
}

if (!db()->tableExists('project_handwriting_notes')) {
    http_response_code(503);
    echo json_encode(['success' => false, 'error' => 'Bitte Datenbank aktualisieren (Version 2.2.0).']);
    exit;
}

$userId = (int) ($_SESSION['user_id'] ?? 0);

function json_out($data, $code = 200) {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function requireProject($projectId) {
    $p = Project::getById($projectId);
    if (!$p) {
        json_out(['success' => false, 'error' => 'Projekt nicht gefunden'], 404);
    }
    return $p;
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    $action = $_GET['action'] ?? 'list';
    $projectId = (int) ($_GET['project_id'] ?? 0);

    if ($action === 'list') {
        if ($projectId <= 0) {
            json_out(['success' => false, 'error' => 'project_id fehlt'], 400);
        }
        requireProject($projectId);
        $rows = db()->fetchAll(
            'SELECT id, project_id, title, updated_at, created_at FROM project_handwriting_notes WHERE project_id = ? ORDER BY updated_at DESC',
            [$projectId]
        );
        json_out(['success' => true, 'notes' => $rows]);
    }

    if ($action === 'get') {
        $id = (int) ($_GET['id'] ?? 0);
        if ($id <= 0) {
            json_out(['success' => false, 'error' => 'id fehlt'], 400);
        }
        $row = db()->fetchOne('SELECT * FROM project_handwriting_notes WHERE id = ?', [$id]);
        if (!$row) {
            json_out(['success' => false, 'error' => 'Notiz nicht gefunden'], 404);
        }
        requireProject((int) $row['project_id']);
        json_out(['success' => true, 'note' => $row]);
    }

    json_out(['success' => false, 'error' => 'Unbekannte Aktion'], 400);
}

if ($method === 'POST') {
    $raw = file_get_contents('php://input');
    $input = json_decode($raw, true);
    if (!is_array($input)) {
        $input = $_POST;
    }

    $action = $input['action'] ?? '';

    if ($action === 'save') {
        $projectId = (int) ($input['project_id'] ?? 0);
        if ($projectId <= 0) {
            json_out(['success' => false, 'error' => 'project_id fehlt'], 400);
        }
        requireProject($projectId);

        $id = isset($input['id']) ? (int) $input['id'] : 0;
        $title = trim((string) ($input['title'] ?? 'Notiz'));
        if ($title === '') {
            $title = 'Notiz';
        }
        if (mb_strlen($title) > 255) {
            $title = mb_substr($title, 0, 255);
        }

        $strokeData = $input['stroke_data'] ?? '[]';
        if (is_array($strokeData)) {
            $strokeData = json_encode($strokeData, JSON_UNESCAPED_UNICODE);
        }
        if (!is_string($strokeData)) {
            json_out(['success' => false, 'error' => 'stroke_data ungültig'], 400);
        }
        if (strlen($strokeData) > 15 * 1024 * 1024) {
            json_out(['success' => false, 'error' => 'Notiz zu groß'], 413);
        }
        json_decode($strokeData);
        if (json_last_error() !== JSON_ERROR_NONE) {
            json_out(['success' => false, 'error' => 'stroke_data ist kein gültiges JSON'], 400);
        }

        if ($id > 0) {
            $existing = db()->fetchOne('SELECT id, project_id FROM project_handwriting_notes WHERE id = ?', [$id]);
            if (!$existing || (int) $existing['project_id'] !== $projectId) {
                json_out(['success' => false, 'error' => 'Notiz nicht gefunden'], 404);
            }
            db()->update(
                'project_handwriting_notes',
                [
                    'title' => $title,
                    'stroke_data' => $strokeData,
                    'updated_at' => date('Y-m-d H:i:s'),
                ],
                'id = ?',
                [$id]
            );
            json_out(['success' => true, 'id' => $id]);
        }

        $newId = db()->insert('project_handwriting_notes', [
            'project_id' => $projectId,
            'title' => $title,
            'stroke_data' => $strokeData,
            'created_by' => $userId > 0 ? $userId : null,
        ]);
        json_out(['success' => true, 'id' => (int) $newId]);
    }

    if ($action === 'delete') {
        $id = (int) ($input['id'] ?? 0);
        if ($id <= 0) {
            json_out(['success' => false, 'error' => 'id fehlt'], 400);
        }
        $row = db()->fetchOne('SELECT project_id FROM project_handwriting_notes WHERE id = ?', [$id]);
        if (!$row) {
            json_out(['success' => false, 'error' => 'Notiz nicht gefunden'], 404);
        }
        requireProject((int) $row['project_id']);
        db()->query('DELETE FROM project_handwriting_notes WHERE id = ?', [$id]);
        json_out(['success' => true]);
    }

    json_out(['success' => false, 'error' => 'Unbekannte Aktion'], 400);
}

json_out(['success' => false, 'error' => 'Methode nicht erlaubt'], 405);
