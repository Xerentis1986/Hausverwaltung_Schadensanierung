<?php
/**
 * ERP-Assistent – JSON API (Lizenzpflichtig)
 */
declare(strict_types=1);

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../settings/settings.class.php';
require_once __DIR__ . '/../../includes/License.php';
require_once __DIR__ . '/assistant.class.php';
require_once __DIR__ . '/assistant_settings.class.php';
require_once __DIR__ . '/assistant_llm.class.php';
require_once __DIR__ . '/assistant_knowledge.class.php';
require_once __DIR__ . '/assistant_memory.class.php';
require_once __DIR__ . '/assistant_learning.class.php';
require_once __DIR__ . '/assistant_sessions.class.php';
require_once __DIR__ . '/assistant_erp_handbook.class.php';
require_once __DIR__ . '/assistant_presets.class.php';
require_once __DIR__ . '/assistant_preset_placeholders.class.php';

header('Content-Type: application/json; charset=utf-8');

try {
    initDatabase();
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Datenbankfehler'], JSON_UNESCAPED_UNICODE);
    exit;
}

if (!Auth::isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Nicht eingeloggt'], JSON_UNESCAPED_UNICODE);
    exit;
}

$action = (string) ($_GET['action'] ?? $_POST['action'] ?? '');
$raw = file_get_contents('php://input');
$input = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
if (!is_array($input)) {
    $input = $_POST;
}

// Status ohne volle Enforce (für Lock-UI)
if ($action === 'status') {
    $cfg = AssistantSettings::getPublicConfig();
    $llmOn = AssistantLlm::isConfigured();
    echo json_encode([
        'success' => true,
        'licensed' => Assistant::isLicensedOrTrial(),
        'can_use' => Assistant::canUse(),
        'config' => $cfg,
        'llm_configured' => $llmOn,
        'chat_mode' => $llmOn ? 'llm' : 'rules',
        'mode' => $llmOn ? 'llm' : 'rules',
        'learning' => AssistantLearning::getOverview(),
        'knowledge' => AssistantKnowledge::getStats(),
        'erp_handbook' => AssistantErpHandbook::getStats(),
        'sessions_ready' => AssistantSessions::tablesReady(),
        'presets_ready' => AssistantPresets::tablesReady(),
        'presets' => AssistantPresets::listForWidget(24),
        'presets_stats' => AssistantPresets::getStats(),
        'can_manage_presets' => AssistantPresets::canManage(),
        'license_url' => 'modules/assistant/license.php',
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// Verbindungstest aus Einstellungen (Admin) – ohne Lizenz-Enforce, speichert nichts
if ($action === 'test_connection') {
    if (!Auth::isAdmin()) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Nur Admin.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $apiKeyRaw = (string) ($input['api_key'] ?? '');
    // Leer / Maske / Placeholder → null = gespeicherten Key nutzen (Rohwert für Diagnose behalten)
    $apiKeyForTest = AssistantSettings::isMaskedOrPlaceholderApiKey($apiKeyRaw)
        ? null
        : $apiKeyRaw;
    $baseUrl = trim((string) ($input['base_url'] ?? ''));
    $model = trim((string) ($input['model'] ?? ''));
    // project_id/org_id im JSON: vorhanden = Formularwert (auch leer = kein Header).
    // Fehlt der Key → gespeicherte Scope-IDs (null an testConnection).
    $projectId = array_key_exists('project_id', $input)
        ? trim((string) $input['project_id'])
        : null;
    $orgId = array_key_exists('org_id', $input)
        ? trim((string) $input['org_id'])
        : null;
    $res = AssistantLlm::testConnection(
        $apiKeyForTest,
        $baseUrl !== '' ? $baseUrl : null,
        $model !== '' ? $model : null,
        $projectId,
        $orgId
    );
    echo json_encode([
        'success' => !empty($res['ok']),
        'message' => (string) ($res['message'] ?? ''),
        'model' => $res['model'] ?? null,
        'http' => $res['http'] ?? null,
        'clear_scope_recommended' => !empty($res['clear_scope_recommended']),
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

License::enforceModule('assistant');

try {
    switch ($action) {
        case 'chat':
            if (!Assistant::canUse()) {
                http_response_code(403);
                echo json_encode(['success' => false, 'message' => 'Helix deaktiviert oder keine Rechte.'], JSON_UNESCAPED_UNICODE);
                break;
            }
            $message = trim((string) ($input['message'] ?? ''));
            $history = is_array($input['history'] ?? null) ? $input['history'] : [];
            $sessionId = isset($input['session_id']) ? (int) $input['session_id'] : null;
            if ($sessionId !== null && $sessionId <= 0) {
                $sessionId = null;
            }
            $presetId = isset($input['preset_id']) ? (int) $input['preset_id'] : null;
            if ($presetId !== null && $presetId <= 0) {
                $presetId = null;
            }
            echo json_encode(Assistant::chat($message, $history, $sessionId, $presetId), JSON_UNESCAPED_UNICODE);
            break;

        case 'confirm':
            $sid = isset($input['session_id']) ? (int) $input['session_id'] : null;
            echo json_encode(Assistant::confirm(trim((string) ($input['token'] ?? '')), $sid > 0 ? $sid : null), JSON_UNESCAPED_UNICODE);
            break;

        case 'cancel':
            $sid = isset($input['session_id']) ? (int) $input['session_id'] : null;
            echo json_encode(Assistant::cancel(trim((string) ($input['token'] ?? '')), $sid > 0 ? $sid : null), JSON_UNESCAPED_UNICODE);
            break;

        case 'sessions_list':
            if (!Assistant::canUse()) {
                http_response_code(403);
                echo json_encode(['success' => false, 'message' => 'Keine Rechte.'], JSON_UNESCAPED_UNICODE);
                break;
            }
            echo json_encode([
                'success' => true,
                'sessions' => AssistantSessions::listForUser(null, 30),
            ], JSON_UNESCAPED_UNICODE);
            break;

        case 'session_create':
            if (!Assistant::canUse()) {
                http_response_code(403);
                echo json_encode(['success' => false, 'message' => 'Keine Rechte.'], JSON_UNESCAPED_UNICODE);
                break;
            }
            $sess = AssistantSessions::create(AssistantSessions::currentUserId(), trim((string) ($input['title'] ?? '')) ?: null);
            echo json_encode([
                'success' => (bool) $sess,
                'session' => $sess,
                'message' => $sess ? 'Neue Session gestartet.' : 'Session konnte nicht angelegt werden (DB-Update 2.85.0?).',
            ], JSON_UNESCAPED_UNICODE);
            break;

        case 'session_load':
            if (!Assistant::canUse()) {
                http_response_code(403);
                echo json_encode(['success' => false, 'message' => 'Keine Rechte.'], JSON_UNESCAPED_UNICODE);
                break;
            }
            $sid = (int) ($input['session_id'] ?? $_GET['session_id'] ?? 0);
            $sess = AssistantSessions::getOwned($sid);
            if (!$sess) {
                echo json_encode(['success' => false, 'message' => 'Session nicht gefunden.'], JSON_UNESCAPED_UNICODE);
                break;
            }
            echo json_encode([
                'success' => true,
                'session' => $sess,
                'messages' => AssistantSessions::getMessages($sid, 100),
            ], JSON_UNESCAPED_UNICODE);
            break;

        case 'session_delete':
            if (!Assistant::canUse()) {
                http_response_code(403);
                echo json_encode(['success' => false, 'message' => 'Keine Rechte.'], JSON_UNESCAPED_UNICODE);
                break;
            }
            $sid = (int) ($input['session_id'] ?? 0);
            echo json_encode([
                'success' => AssistantSessions::delete($sid),
                'message' => 'Session gelöscht.',
            ], JSON_UNESCAPED_UNICODE);
            break;

        case 'refresh_knowledge':
            if (!Auth::isAdmin() && !Auth::isManager()) {
                http_response_code(403);
                echo json_encode(['success' => false, 'message' => 'Keine Berechtigung.'], JSON_UNESCAPED_UNICODE);
                break;
            }
            $full = !empty($input['full']);
            $res = $full ? AssistantKnowledge::rebuildIndex(true) : AssistantKnowledge::maybeIndex(true);
            $hb = AssistantErpHandbook::maybeRebuild(true);
            echo json_encode([
                'success' => !empty($res['ran']) || !empty($hb['ran']),
                'message' => trim(($res['message'] ?? '') . ' ' . ($hb['message'] ?? '')),
                'stats' => array_merge($res['stats'] ?? [], ['erp' => $hb['stats'] ?? []]),
            ], JSON_UNESCAPED_UNICODE);
            break;

        case 'memory_list':
            if (!Auth::isAdmin()) {
                http_response_code(403);
                echo json_encode(['success' => false, 'message' => 'Nur Admin.'], JSON_UNESCAPED_UNICODE);
                break;
            }
            echo json_encode(['success' => true, 'items' => AssistantMemory::listAll(100)], JSON_UNESCAPED_UNICODE);
            break;

        case 'memory_delete':
            if (!Auth::isAdmin()) {
                http_response_code(403);
                echo json_encode(['success' => false, 'message' => 'Nur Admin.'], JSON_UNESCAPED_UNICODE);
                break;
            }
            $id = (int) ($input['id'] ?? 0);
            echo json_encode(['success' => AssistantMemory::delete($id), 'message' => 'Eintrag gelöscht.'], JSON_UNESCAPED_UNICODE);
            break;

        case 'presets_list':
            if (!Assistant::canUse()) {
                http_response_code(403);
                echo json_encode(['success' => false, 'message' => 'Keine Rechte.'], JSON_UNESCAPED_UNICODE);
                break;
            }
            $activeOnly = !isset($input['all']) || empty($input['all']);
            // Manager sehen alle (inkl. inaktive) wenn all=1
            if (!$activeOnly && !AssistantPresets::canManage()) {
                $activeOnly = true;
            }
            echo json_encode([
                'success' => true,
                'ready' => AssistantPresets::tablesReady(),
                'presets' => $activeOnly
                    ? AssistantPresets::listForWidget(50)
                    : AssistantPresets::listAll(false),
                'categories' => AssistantPresets::CATEGORIES,
                'can_manage' => AssistantPresets::canManage(),
                'stats' => AssistantPresets::getStats(),
            ], JSON_UNESCAPED_UNICODE);
            break;

        case 'preset_get':
            if (!Assistant::canUse()) {
                http_response_code(403);
                echo json_encode(['success' => false, 'message' => 'Keine Rechte.'], JSON_UNESCAPED_UNICODE);
                break;
            }
            $pid = (int) ($input['id'] ?? $_GET['id'] ?? 0);
            $preset = AssistantPresets::get($pid);
            if (!$preset || (empty($preset['is_active']) && !AssistantPresets::canManage())) {
                echo json_encode(['success' => false, 'message' => 'Vordefinition nicht gefunden.'], JSON_UNESCAPED_UNICODE);
                break;
            }
            echo json_encode(['success' => true, 'preset' => $preset], JSON_UNESCAPED_UNICODE);
            break;

        case 'preset_save':
            if (!AssistantPresets::canManage()) {
                http_response_code(403);
                echo json_encode(['success' => false, 'message' => 'Nur Manager/Admin/Master.'], JSON_UNESCAPED_UNICODE);
                break;
            }
            $editId = isset($input['id']) ? (int) $input['id'] : 0;
            $res = AssistantPresets::save($input, $editId > 0 ? $editId : null);
            echo json_encode([
                'success' => !empty($res['ok']),
                'message' => (string) ($res['message'] ?? ''),
                'id' => $res['id'] ?? null,
                'preset' => $res['preset'] ?? null,
            ], JSON_UNESCAPED_UNICODE);
            break;

        case 'preset_delete':
            if (!AssistantPresets::canManage()) {
                http_response_code(403);
                echo json_encode(['success' => false, 'message' => 'Nur Manager/Admin/Master.'], JSON_UNESCAPED_UNICODE);
                break;
            }
            $delId = (int) ($input['id'] ?? 0);
            $res = AssistantPresets::delete($delId);
            echo json_encode([
                'success' => !empty($res['ok']),
                'message' => (string) ($res['message'] ?? ''),
            ], JSON_UNESCAPED_UNICODE);
            break;

        case 'preset_placeholders_catalog':
            if (!Assistant::canUse() && !AssistantPresets::canManage()) {
                http_response_code(403);
                echo json_encode(['success' => false, 'message' => 'Keine Rechte.'], JSON_UNESCAPED_UNICODE);
                break;
            }
            echo json_encode([
                'success' => true,
                'catalog' => AssistantPresetPlaceholders::catalog(),
                'help' => AssistantPresetPlaceholders::helpMarkdown(),
                'example_prompt' => AssistantPresetPlaceholders::examplePromptPoolOffer(),
            ], JSON_UNESCAPED_UNICODE);
            break;

        case 'preset_entity_search':
            // Picker für Settings/Widget: Artikel, Kunden, Projekte, Lieferanten, Angebote
            if (!Assistant::canUse() && !AssistantPresets::canManage()) {
                http_response_code(403);
                echo json_encode(['success' => false, 'message' => 'Keine Rechte.'], JSON_UNESCAPED_UNICODE);
                break;
            }
            $entity = trim((string) ($input['entity'] ?? $_GET['entity'] ?? 'artikel'));
            $q = trim((string) ($input['q'] ?? $_GET['q'] ?? ''));
            $limit = (int) ($input['limit'] ?? $_GET['limit'] ?? 12);
            echo json_encode([
                'success' => true,
                'entity' => $entity,
                'q' => $q,
                'results' => AssistantPresetPlaceholders::searchForPicker($entity, $q, $limit),
            ], JSON_UNESCAPED_UNICODE);
            break;

        default:
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Unbekannte Aktion.'], JSON_UNESCAPED_UNICODE);
    }
} catch (Throwable $e) {
    error_log('Assistant API: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Interner Fehler.'], JSON_UNESCAPED_UNICODE);
}
