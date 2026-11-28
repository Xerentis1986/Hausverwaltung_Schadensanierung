<?php
/**
 * JSON-API für Katalog & Profil-Kaskade
 */
require_once __DIR__ . '/../../auth.php';
require_once __DIR__ . '/../../../db/database.php';
require_once __DIR__ . '/includes/FensterKonfigurator.php';
require_once __DIR__ . '/includes/opening_definitions.php';

initDatabase();
Auth::requireLogin();

header('Content-Type: application/json; charset=utf-8');

$action = (string) ($_GET['action'] ?? $_POST['action'] ?? '');

try {
    FensterKonfigurator::ensureSchema();
    FensterKonfigurator::seedCatalogIfEmpty();

    if ($action === 'opening_defs') {
        echo json_encode([
            'success' => true,
            'shapes' => OpeningDefinitions::shapes(),
            'divisions' => OpeningDefinitions::divisions(),
            'openings' => OpeningDefinitions::openings(),
            'opening_groups' => [
                'fenster' => OpeningDefinitions::openingOptionsGrouped('fenster'),
                'tuer' => OpeningDefinitions::openingOptionsGrouped('tuer'),
            ],
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'sketch' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $raw = file_get_contents('php://input');
        $body = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
        if (!is_array($body)) {
            $body = $_POST;
        }
        $parsed = FensterKonfigurator::parseConfigInput($body);
        if (!$parsed['success']) {
            echo json_encode(['success' => false, 'message' => $parsed['message']], JSON_UNESCAPED_UNICODE);
            exit;
        }
        echo json_encode([
            'success' => true,
            'svg' => FensterKonfigurator::getSketchSvg($parsed['config']),
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'build_line' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $raw = file_get_contents('php://input');
        $body = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
        if (!is_array($body)) {
            $body = $_POST;
        }
        $result = FensterKonfigurator::buildDocumentLineFromInput($body);
        if ($result['success'] && !empty($body['persist'])) {
            $saveInput = $body;
            if (!empty($result['config']) && is_array($result['config'])) {
                $saveInput = array_merge($saveInput, $result['config']);
            }
            $saved = FensterKonfigurator::saveConfiguration($saveInput);
            if ($saved['success']) {
                $result['config_id'] = $saved['id'] ?? null;
            } else {
                $result['persist_warning'] = $saved['message'] ?? 'Speichern fehlgeschlagen.';
            }
        }
        echo json_encode($result, JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'catalog') {
        $category = (string) ($_GET['category'] ?? '');
        $parentId = isset($_GET['parent_id']) && $_GET['parent_id'] !== '' ? (int) $_GET['parent_id'] : null;
        if ($category === 'profile_system' && !empty($_GET['manufacturer'])) {
            $m = FensterKonfigurator::findCatalogItem('manufacturer', (string) $_GET['manufacturer']);
            $parentId = $m ? (int) $m['id'] : null;
        }
        echo json_encode([
            'success' => true,
            'items' => FensterKonfigurator::getCatalogByCategory($category, $parentId),
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'manufacturers') {
        echo json_encode([
            'success' => true,
            'items' => FensterKonfigurator::getCatalogByCategory('manufacturer'),
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    echo json_encode(['success' => false, 'message' => 'Unbekannte Aktion'], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
}
