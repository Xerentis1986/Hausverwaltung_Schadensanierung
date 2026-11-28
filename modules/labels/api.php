<?php
/**
 * Etiketten-Vorlagen API (JSON)
 */
require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/label_template.class.php';
require_once __DIR__ . '/label_presets.php';

header('Content-Type: application/json; charset=utf-8');
initDatabase();
Auth::requireLogin();

$action = $_GET['action'] ?? $_POST['action'] ?? '';

try {
    LabelTemplate::ensureSystemTemplates();

    if ($action === 'list') {
        $templates = LabelTemplate::getAll();
        foreach ($templates as &$t) {
            $t['layout'] = LabelTemplate::decodeLayout($t);
            $t['output_modes'] = LabelTemplate::decodeOutputModes($t);
            $t['sheet_config'] = LabelTemplate::decodeSheetConfig($t);
        }
        echo json_encode(['success' => true, 'templates' => $templates, 'placeholders' => LabelPresets::placeholderList()]);
        exit;
    }

    if ($action === 'save' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $payload = json_decode(file_get_contents('php://input'), true) ?: $_POST;
        $id = !empty($payload['id']) ? (int)$payload['id'] : null;
        if (!empty($payload['duplicate_from'])) {
            $src = LabelTemplate::getById((int)$payload['duplicate_from']);
            if ($src) {
                $payload['layout'] = LabelTemplate::decodeLayout($src);
                $payload['width_mm'] = $src['width_mm'];
                $payload['height_mm'] = $src['height_mm'];
                $payload['output_modes'] = LabelTemplate::decodeOutputModes($src);
                $payload['sheet_preset'] = $src['sheet_preset'];
                $payload['sheet_config'] = LabelTemplate::decodeSheetConfig($src);
                $payload['name'] = ($payload['name'] ?? $src['name']) . ' (Kopie)';
                $id = null;
            }
        }
        $result = LabelTemplate::save($payload, $id);
        echo json_encode($result);
        exit;
    }

    if ($action === 'delete' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $id = (int)($_POST['id'] ?? 0);
        echo json_encode(LabelTemplate::delete($id));
        exit;
    }

    if ($action === 'set_default' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        LabelTemplate::setDefault((int)($_POST['id'] ?? 0));
        echo json_encode(['success' => true]);
        exit;
    }

    if ($action === 'articles') {
        require_once __DIR__ . '/label_renderer.class.php';
        $q = trim((string) ($_GET['q'] ?? ''));
        $idsRaw = trim((string) ($_GET['ids'] ?? ''));
        $ids = $idsRaw !== ''
            ? array_filter(array_map('intval', preg_split('/[,\s]+/', $idsRaw) ?: []))
            : [];
        echo json_encode([
            'success' => true,
            'articles' => LabelRenderer::searchArticlesForPrint($q, 100, $ids),
        ]);
        exit;
    }

    echo json_encode(['success' => false, 'message' => 'Unbekannte Aktion']);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
