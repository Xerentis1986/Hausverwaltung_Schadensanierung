<?php
/**
 * Projekteinsatzplanung (Kalender)
 */
ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/deployment_documents.class.php';
require_once __DIR__ . '/../sorglos24/sorglos24.class.php';
require_once __DIR__ . '/project_documents.class.php';
require_once __DIR__ . '/project_calendar_context.php';
require_once __DIR__ . '/montage_order.class.php';
require_once __DIR__ . '/../../includes/project_field_permissions.php';

try {
    initDatabase();
} catch (Exception $e) {
    die('<h2>Datenbank-Fehler</h2><p>' . htmlspecialchars($e->getMessage()) . '</p>');
}

Auth::requireLogin();

$deploymentsEnabled = db()->tableExists('project_deployments');
$mediaEnabled = $deploymentsEnabled && DeploymentDocuments::ensureTables();
$montageEnabled = $deploymentsEnabled && MontageOrder::tablesEnabled();

if ($deploymentsEnabled && isset($_GET['api'])) {
    header('Content-Type: application/json; charset=utf-8');
    $api = $_GET['api'];
    $userId = (int)($_SESSION['user_id'] ?? 0);
    try {
        if ($api === 'list') {
            $rows = db()->fetchAll(
                "SELECT d.*,
                        p.project_number, p.name AS project_name,
                        c.company_name, c.first_name, c.last_name,
                        u.first_name AS user_first_name, u.last_name AS user_last_name
                 FROM project_deployments d
                 LEFT JOIN projects p ON d.project_id = p.id
                 LEFT JOIN customers c ON d.customer_id = c.id
                 LEFT JOIN users u ON d.assigned_user_id = u.id
                 ORDER BY d.deployment_date ASC, d.id ASC"
            );
            foreach ($rows as &$row) {
                if (Auth::isHiddenFromViewer(!empty($row['assigned_user_id']) ? (int) $row['assigned_user_id'] : null)) {
                    $row['user_first_name'] = '';
                    $row['user_last_name'] = '';
                }
            }
            unset($row);
            $rows = array_values(array_filter($rows, static function ($row) {
                return Sorglos24::deploymentVisible($row, $_GET);
            }));
            echo json_encode(['success' => true, 'items' => $rows], JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($api === 'save' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            $id = intval($_POST['id'] ?? 0);
            $date = trim($_POST['deployment_date'] ?? '');
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
                throw new Exception('Ungültiges Datum.');
            }
            $assigned = ($_POST['assigned_user_id'] ?? '') !== '' ? (int) $_POST['assigned_user_id'] : 0;
            Sorglos24::assertUserAvailable($assigned, $date);
            $data = [
                'deployment_date' => $date,
                'project_id' => ($_POST['project_id'] ?? '') !== '' ? intval($_POST['project_id']) : null,
                'customer_id' => ($_POST['customer_id'] ?? '') !== '' ? intval($_POST['customer_id']) : null,
                'assigned_user_id' => ($_POST['assigned_user_id'] ?? '') !== '' ? intval($_POST['assigned_user_id']) : null,
                'tool_notes' => trim((string)($_POST['tool_notes'] ?? '')) !== '' ? trim((string)$_POST['tool_notes']) : null,
                'material_notes' => trim((string)($_POST['material_notes'] ?? '')) !== '' ? trim((string)$_POST['material_notes']) : null,
                'general_notes' => trim((string)($_POST['general_notes'] ?? '')) !== '' ? trim((string)$_POST['general_notes']) : null,
            ];
            if ($id > 0) {
                db()->update('project_deployments', $data, 'id = ?', [$id]);
            } else {
                $data['created_by'] = $_SESSION['user_id'] ?? null;
                $id = (int)db()->insert('project_deployments', $data);
            }
            $_POST['deployment_date'] = $date;
            Sorglos24::storeDeploymentDetails($id, $_POST);
            echo json_encode(['success' => true, 'id' => $id], JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($api === 'delete' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            $id = intval($_POST['id'] ?? 0);
            if ($id <= 0) {
                throw new Exception('Ungültige Einsatz-ID.');
            }
            if ($mediaEnabled) {
                DeploymentDocuments::deleteAllForDeployment($id);
            }
            db()->delete('project_deployments', 'id = ?', [$id]);
            echo json_encode(['success' => true], JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($mediaEnabled && $api === 'media_list') {
            $deploymentId = (int)($_GET['deployment_id'] ?? 0);
            if ($deploymentId <= 0) {
                throw new Exception('Ungültiger Einsatz.');
            }
            $folderId = isset($_GET['folder']) && $_GET['folder'] !== '' ? (int) $_GET['folder'] : null;
            echo json_encode(['success' => true, 'media' => DeploymentDocuments::mediaPayload($deploymentId, $folderId)], JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($mediaEnabled && $api === 'media_create_folder' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            $deploymentId = (int)($_POST['deployment_id'] ?? 0);
            $folderId = isset($_POST['folder_id']) && $_POST['folder_id'] !== '' ? (int) $_POST['folder_id'] : null;
            $name = trim((string)($_POST['folder_name'] ?? ''));
            $res = DeploymentDocuments::createFolder($deploymentId, $folderId, $name, $userId);
            if (!$res['success']) {
                throw new Exception($res['message'] ?? 'Ordner konnte nicht angelegt werden.');
            }
            echo json_encode([
                'success' => true,
                'media' => DeploymentDocuments::mediaPayload($deploymentId, $folderId),
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($mediaEnabled && $api === 'media_upload' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            $deploymentId = (int)($_POST['deployment_id'] ?? 0);
            $folderId = isset($_POST['folder_id']) && $_POST['folder_id'] !== '' ? (int) $_POST['folder_id'] : null;
            $desc = trim((string)($_POST['description'] ?? ''));
            $filesField = $_FILES['files'] ?? $_FILES['files[]'] ?? null;
            if (empty($filesField)) {
                throw new Exception('Keine Dateien ausgewählt.');
            }
            $res = DeploymentDocuments::uploadFiles($deploymentId, $folderId, $filesField, $userId, $desc);
            if (!$res['success']) {
                throw new Exception($res['message'] ?? 'Upload fehlgeschlagen.');
            }
            echo json_encode([
                'success' => true,
                'message' => $res['message'] ?? 'Hochgeladen.',
                'media' => DeploymentDocuments::mediaPayload($deploymentId, $folderId),
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($mediaEnabled && $api === 'media_delete_file' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            $deploymentId = (int)($_POST['deployment_id'] ?? 0);
            $fileId = (int)($_POST['file_id'] ?? 0);
            $folderId = isset($_POST['folder_id']) && $_POST['folder_id'] !== '' ? (int) $_POST['folder_id'] : null;
            $res = DeploymentDocuments::deleteFile($fileId, $deploymentId);
            if (!$res['success']) {
                throw new Exception($res['message'] ?? 'Löschen fehlgeschlagen.');
            }
            echo json_encode([
                'success' => true,
                'media' => DeploymentDocuments::mediaPayload($deploymentId, $folderId),
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($mediaEnabled && $api === 'media_delete_folder' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            $deploymentId = (int)($_POST['deployment_id'] ?? 0);
            $deleteFolderId = (int)($_POST['folder_id'] ?? 0);
            $currentFolderId = isset($_POST['current_folder_id']) && $_POST['current_folder_id'] !== '' ? (int) $_POST['current_folder_id'] : null;
            $folderBefore = DeploymentDocuments::getFolder($deleteFolderId);
            $res = DeploymentDocuments::deleteFolder($deleteFolderId, $deploymentId);
            if (!$res['success']) {
                throw new Exception($res['message'] ?? 'Löschen fehlgeschlagen.');
            }
            $navFolder = $currentFolderId;
            if ($folderBefore && (int) $folderBefore['deployment_id'] === $deploymentId && $deleteFolderId === $currentFolderId) {
                $navFolder = $folderBefore['parent_id'] !== null ? (int) $folderBefore['parent_id'] : null;
            }
            echo json_encode([
                'success' => true,
                'media' => DeploymentDocuments::mediaPayload($deploymentId, $navFolder),
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($api === 'project_bind') {
            $projectId = (int) ($_GET['project_id'] ?? 0);
            if ($projectId <= 0) {
                echo json_encode(['success' => true, 'offers' => []], JSON_UNESCAPED_UNICODE);
                exit;
            }
            echo json_encode(Sorglos24::calendarBind($projectId), JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($api === 'project_context') {
            $projectId = (int)($_GET['project_id'] ?? 0);
            if ($projectId <= 0) {
                throw new Exception('Kein Projekt gewählt.');
            }
            $user = Auth::getCurrentUser();
            $role = ProjectFieldPermissions::resolveRole($user);
            $context = ProjectCalendarContext::build($projectId, $role, $user);
            if (empty($context['success'])) {
                throw new Exception($context['message'] ?? 'Projektdaten nicht verfügbar.');
            }
            echo json_encode($context, JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($api === 'project_docs_list') {
            $projectId = (int) ($_GET['project_id'] ?? 0);
            if ($projectId <= 0) {
                throw new Exception('Kein Projekt gewählt.');
            }
            $user = Auth::getCurrentUser();
            $role = ProjectFieldPermissions::resolveRole($user);
            if (!ProjectFieldPermissions::canViewSection($role, 'project_documents', $user)) {
                throw new Exception('Keine Berechtigung für Projektdokumente.');
            }
            if (!db()->tableExists('project_doc_files')) {
                throw new Exception('Projektdokumente sind noch nicht aktiv.');
            }
            $folderId = isset($_GET['folder']) && $_GET['folder'] !== '' ? (int) $_GET['folder'] : null;
            echo json_encode([
                'success' => true,
                'docs' => ProjectDocuments::browsePayload($projectId, $folderId),
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($montageEnabled && $api === 'montage_get') {
            $deploymentId = (int) ($_GET['deployment_id'] ?? 0);
            if ($deploymentId <= 0) {
                throw new Exception('Ungültiger Einsatz.');
            }
            echo json_encode(MontageOrder::payloadForDeployment($deploymentId), JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($montageEnabled && $api === 'montage_save' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            $deploymentId = (int) ($_POST['deployment_id'] ?? 0);
            $itemsRaw = $_POST['items_json'] ?? '[]';
            $items = json_decode((string) $itemsRaw, true);
            if (!is_array($items)) {
                $items = [];
            }
            $result = MontageOrder::saveForDeployment($deploymentId, $_POST, $items, $userId);
            if (!$result['success']) {
                throw new Exception($result['message'] ?? 'Speichern fehlgeschlagen.');
            }
            echo json_encode($result, JSON_UNESCAPED_UNICODE);
            exit;
        }
        throw new Exception('Ungültiger API-Aufruf.');
    } catch (Exception $e) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
        exit;
    }
}

$projects = db()->fetchAll(
    "SELECT p.id, p.project_number, p.name, p.customer_id,
            c.company_name, c.first_name, c.last_name,
            " . (db()->columnExists('projects', 'site_color') ? 'p.site_color' : 'NULL AS site_color') . "
     FROM projects p
     LEFT JOIN customers c ON p.customer_id = c.id
     WHERE p.status NOT IN ('cancelled')
     ORDER BY p.project_number DESC"
);
$customers = db()->fetchAll(
    "SELECT id, company_name, first_name, last_name
     FROM customers
     WHERE status != 'inactive'
     ORDER BY company_name, last_name, first_name"
);
$users = Auth::getFilterUsers();

$rangeEvents = db()->fetchAll(
    "SELECT p.id, p.project_number, p.name, p.start_date, p.end_date, p.status,
            " . (db()->columnExists('projects', 'site_color') ? 'p.site_color' : 'NULL AS site_color') . ",
            c.company_name, c.first_name, c.last_name
     FROM projects p
     JOIN customers c ON p.customer_id = c.id
     WHERE p.start_date IS NOT NULL
       AND p.status NOT IN ('cancelled')
     ORDER BY p.start_date ASC"
);

$fcEvents = [];
foreach ($rangeEvents as $e) {
    $start = $e['start_date'];
    $end = $e['end_date'] ?: $e['start_date'];
    $title = trim(($e['project_number'] ?? '') . ' ' . ($e['name'] ?? ''));
    $cust = trim(($e['company_name'] ?? '') ?: trim(($e['first_name'] ?? '') . ' ' . ($e['last_name'] ?? '')));
    $color = $e['site_color'] ?: '#0d6efd';
    $row = [
        'id' => 'project-' . (int)$e['id'],
        'title' => $title . ($cust !== '' ? ' · ' . $cust : ''),
        'start' => $start,
        'allDay' => true,
        'backgroundColor' => $color,
        'borderColor' => $color,
        'textColor' => '#ffffff',
        'url' => 'view.php?id=' . (int)$e['id'],
        'extendedProps' => ['kind' => 'project_range']
    ];
    if ($end && $end !== $start) {
        $row['end'] = date('Y-m-d', strtotime($end . ' +1 day'));
    }
    $fcEvents[] = $row;
}

$deploymentRows = [];
if ($deploymentsEnabled) {
    $deploymentRows = db()->fetchAll(
        "SELECT d.*,
                p.project_number, p.name AS project_name,
                c.company_name, c.first_name, c.last_name,
                u.first_name AS user_first_name, u.last_name AS user_last_name
         FROM project_deployments d
         LEFT JOIN projects p ON d.project_id = p.id
         LEFT JOIN customers c ON d.customer_id = c.id
         LEFT JOIN users u ON d.assigned_user_id = u.id
         ORDER BY d.deployment_date ASC, d.id ASC"
    );
}

$deploymentRows = array_values(array_filter($deploymentRows, static function ($row) {
    return Sorglos24::deploymentVisible($row, $_GET);
}));

$deploymentStaff = [];
$deploymentOffers = [];
if ($deploymentsEnabled && db()->tableExists('deployment_staff') && $deploymentRows !== []) {
    $ids = array_map(static fn ($row) => (int) $row['id'], $deploymentRows);
    $ph = implode(',', array_fill(0, count($ids), '?'));
    foreach (db()->fetchAll("SELECT deployment_id, user_id FROM deployment_staff WHERE deployment_id IN ($ph)", $ids) as $row) {
        $deploymentStaff[(int) $row['deployment_id']][] = (int) $row['user_id'];
    }
    if (db()->tableExists('deployment_offer_items')) {
        foreach (db()->fetchAll("SELECT deployment_id, offer_item_id FROM deployment_offer_items WHERE deployment_id IN ($ph)", $ids) as $row) {
            $deploymentOffers[(int) $row['deployment_id']][] = (int) $row['offer_item_id'];
        }
    }
}
foreach ($deploymentRows as $d) {
    $projectText = trim(($d['project_number'] ?? '') . ' ' . ($d['project_name'] ?? ''));
    $custText = trim(($d['company_name'] ?? '') ?: trim(($d['first_name'] ?? '') . ' ' . ($d['last_name'] ?? '')));
    $userText = Auth::userDisplayName(
        !empty($d['assigned_user_id']) ? (int) $d['assigned_user_id'] : null,
        $d['user_first_name'] ?? null,
        $d['user_last_name'] ?? null,
        false
    );
    $cardTitle = 'Termin';
    if (!empty($d['project_id'])) {
        $pnr = trim((string) (($d['snap_project_number'] ?? '') ?: ($d['project_number'] ?? '')));
        $short = trim((string) (($d['snap_street'] ?? '') . ' ' . ($d['snap_house_no'] ?? '')));
        $cardTitle = trim($pnr . ' ' . $short);
        if ($cardTitle === '') {
            $cardTitle = $projectText !== '' ? $projectText : 'Projekt';
        }
    } else {
        $cardTitle = trim((string) ($d['subject'] ?? ''));
        if ($cardTitle === '') {
            $cardTitle = 'Termin';
        }
        if ($userText !== '') {
            $cardTitle .= ' · ' . $userText;
        }
    }
    $fcEvents[] = [
        'id' => 'deployment-' . (int)$d['id'],
        'title' => $cardTitle,
        'start' => $d['deployment_date'],
        'allDay' => true,
        'backgroundColor' => '#198754',
        'borderColor' => '#198754',
        'textColor' => '#ffffff',
        'extendedProps' => [
            'kind' => 'deployment',
            'deployment_id' => (int)$d['id'],
            'deployment_date' => $d['deployment_date'],
            'project_id' => $d['project_id'] ? (int)$d['project_id'] : '',
            'customer_id' => $d['customer_id'] ? (int)$d['customer_id'] : '',
            'assigned_user_id' => $d['assigned_user_id'] ? (int)$d['assigned_user_id'] : '',
            'project_text' => $projectText,
            'customer_text' => $custText,
            'user_text' => $userText,
            'tool_notes' => (string)($d['tool_notes'] ?? ''),
            'material_notes' => (string)($d['material_notes'] ?? ''),
            'general_notes' => (string)($d['general_notes'] ?? ''),
            'subject' => (string) ($d['subject'] ?? ''),
            'snap_project_number' => (string) ($d['snap_project_number'] ?? ''),
            'snap_street' => (string) ($d['snap_street'] ?? ''),
            'snap_house_no' => (string) ($d['snap_house_no'] ?? ''),
            'snap_staircase' => (string) ($d['snap_staircase'] ?? ''),
            'snap_floor' => (string) ($d['snap_floor'] ?? ''),
            'snap_unit' => (string) ($d['snap_unit'] ?? ''),
            'snap_zip' => (string) ($d['snap_zip'] ?? ''),
            'snap_city' => (string) ($d['snap_city'] ?? ''),
            'snap_contact' => (string) ($d['snap_contact'] ?? ''),
            'snap_phone' => (string) ($d['snap_phone'] ?? ''),
            'staff_ids' => $deploymentStaff[(int) $d['id']] ?? [],
            'offer_item_ids' => $deploymentOffers[(int) $d['id']] ?? []
        ]
    ];
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Einsatzplanung - CRM & ERP</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <script src="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.10/index.global.min.js"></script>
    <style>
        #project-calendar { min-height: 620px; background: #fff; padding: 12px; border-radius: 8px; }
        .fc { --fc-border-color: #dee2e6; }
        .btn-disabled { pointer-events: none; opacity: 0.55; }
        .modal-backdrop {
            position: fixed; inset: 0; background: rgba(0,0,0,0.45);
            display: none; align-items: center; justify-content: center; z-index: 1100;
        }
        .modal-backdrop.is-open { display: flex; }
        .modal-card {
            width: min(920px, 96vw); max-height: 92vh; overflow: auto;
            background: #fff; border-radius: 10px; box-shadow: 0 12px 35px rgba(0,0,0,0.24);
            border: 1px solid #dbe0e6;
        }
        .modal-head, .modal-foot { padding: 14px 18px; border-bottom: 1px solid #eef1f4; }
        .modal-foot { border-top: 1px solid #eef1f4; border-bottom: none; display: flex; gap: 10px; justify-content: flex-end; }
        .modal-body { padding: 16px 18px; }
        .grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
        .modal-card textarea { min-height: 90px; }
        .modal-hint { color: #667085; font-size: 0.9rem; margin: 4px 0 0; }
        .media-section {
            margin-top: 18px; padding-top: 16px; border-top: 1px solid #eef1f4;
        }
        .media-section h4 { margin: 0 0 10px; font-size: 1rem; }
        .media-breadcrumb { font-size: 0.9rem; margin-bottom: 10px; }
        .media-breadcrumb button {
            background: none; border: none; color: #0d6efd; cursor: pointer; padding: 0;
            font: inherit;
        }
        .media-breadcrumb button:hover { text-decoration: underline; }
        .media-toolbar {
            display: flex; flex-wrap: wrap; gap: 10px; align-items: flex-end; margin-bottom: 12px;
        }
        .media-toolbar .form-group { margin: 0; flex: 1; min-width: 140px; }
        .media-list {
            border: 1px solid #e5e7eb; border-radius: 8px; max-height: 220px; overflow: auto;
            background: #fafbfc;
        }
        .media-item {
            display: flex; align-items: center; gap: 10px; padding: 8px 12px;
            border-bottom: 1px solid #eef1f4; font-size: 0.92rem;
        }
        .media-item:last-child { border-bottom: none; }
        .media-item-main { flex: 1; min-width: 0; }
        .media-item-name {
            font-weight: 600; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
        }
        .media-item-meta { color: #667085; font-size: 0.82rem; }
        .media-item-actions { display: flex; gap: 6px; flex-shrink: 0; }
        .media-empty { padding: 16px; text-align: center; color: #667085; font-size: 0.9rem; }
        .media-locked { padding: 12px; background: #f8f9fa; border-radius: 8px; color: #667085; font-size: 0.9rem; }
        .modal-tabs {
            display: flex; gap: 6px; flex-wrap: wrap; margin-bottom: 14px;
            border-bottom: 1px solid #eef1f4; padding-bottom: 8px;
        }
        .modal-tab {
            border: 1px solid #dbe0e6; background: #f8f9fa; color: #334155;
            padding: 8px 14px; border-radius: 8px 8px 0 0; cursor: pointer; font-size: 0.92rem;
        }
        .modal-tab.is-active { background: #fff; border-bottom-color: #fff; font-weight: 600; color: #0d6efd; }
        .modal-pane { display: none; }
        .modal-pane.is-active { display: block; }
        .media-preview-box {
            margin-top: 12px; border: 1px solid #dbe0e6; border-radius: 8px;
            background: #f8fafc; padding: 10px; min-height: 120px;
        }
        .media-preview-box img { max-width: 100%; max-height: 320px; display: block; margin: 0 auto; border-radius: 6px; }
        .media-preview-box iframe { width: 100%; height: 360px; border: none; border-radius: 6px; background: #fff; }
        .project-context-card {
            border: 1px solid #e5e7eb; border-radius: 8px; padding: 12px; margin-bottom: 12px; background: #fafbfc;
        }
        .project-context-card h5 { margin: 0 0 8px; font-size: 0.95rem; }
        .project-context-table { width: 100%; border-collapse: collapse; font-size: 0.9rem; }
        .project-context-table th, .project-context-table td { padding: 6px 8px; border-bottom: 1px solid #eef1f4; text-align: left; }
        .project-context-table th { color: #667085; font-weight: 600; width: 38%; }
        .article-search-container { position: relative; }
        .article-suggestions {
            position: absolute; left: 0; right: 0; top: 100%; z-index: 50;
            background: #fff; border: 1px solid #dbe0e6; border-radius: 6px;
            max-height: 180px; overflow: auto; display: none; box-shadow: 0 6px 16px rgba(0,0,0,0.12);
        }
        .article-suggestion, .customer-suggestion {
            padding: 8px 10px; cursor: pointer; font-size: 0.88rem; border-bottom: 1px solid #f1f5f9;
        }
        .article-suggestion:hover, .customer-suggestion:hover { background: #f0f7ff; }
        .project-docs-quick {
            margin-top: 14px; padding: 12px; border: 1px solid #e2e8f0; border-radius: 8px; background: #f8fafc;
        }
        .project-docs-quick h4 { margin: 0 0 8px; font-size: 0.95rem; }
        .project-docs-quick-list { display: flex; flex-direction: column; gap: 6px; margin-bottom: 8px; }
        .project-docs-quick-item {
            display: flex; align-items: center; gap: 8px; flex-wrap: wrap;
            padding: 6px 8px; background: #fff; border: 1px solid #e5e7eb; border-radius: 6px; font-size: 0.9rem;
        }
        .project-docs-quick-name { flex: 1; min-width: 0; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .project-docs-modal-card { width: min(980px, 96vw); max-height: 92vh; overflow: auto; }
        .project-docs-modal-layout { display: grid; grid-template-columns: 1fr; gap: 12px; }
        @media (min-width: 800px) {
            .project-docs-modal-layout.has-preview { grid-template-columns: 1fr 1fr; }
        }
        .preview-modal {
            position: fixed; inset: 0; background: rgba(0,0,0,0.55); z-index: 1200;
            display: none; align-items: center; justify-content: center; padding: 20px;
        }
        .preview-modal.is-open { display: flex; }
        .preview-modal-card {
            width: min(960px, 96vw); max-height: 92vh; overflow: auto;
            background: #fff; border-radius: 10px; padding: 14px;
        }
        .preview-modal-card img { max-width: 100%; height: auto; display: block; margin: 0 auto; }
        .preview-modal-card iframe { width: 100%; height: min(75vh, 720px); border: none; }
        @media (max-width: 760px) {
            .grid-2 { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>
    <?php include __DIR__ . '/../../templates/header.php'; ?>
    <?php include __DIR__ . '/../../templates/navigation.php'; ?>

    <main class="main-content">
        <div class="page-header">
            <h1>Projekt-Einsatzplanung</h1>
            <p class="hint">Klick auf Datum = Einsatz erfassen. Klick auf grünen Einsatz = bearbeiten. Klick auf Projektbalken = Projektansicht.</p>
            <div class="page-actions">
                <a id="btn-export-pdf" href="calendar_export_pdf.php?month=<?php echo htmlspecialchars(date('Y-m')); ?>" class="btn btn-primary<?php echo $deploymentsEnabled ? '' : ' btn-disabled'; ?>" target="_blank" rel="noopener noreferrer">PDF-Export (Monat)</a>
                <a href="index.php" class="btn btn-secondary">← Projekte</a>
            </div>
        </div>
        <?php if (!$deploymentsEnabled): ?>
            <div class="alert alert-warning" style="margin-bottom:12px;">
                Einsatz-Erfassung ist noch nicht aktiv. Bitte Datenbank-Update ausführen.
            </div>
        <?php elseif (!$mediaEnabled): ?>
            <div class="alert alert-warning" style="margin-bottom:12px;">
                Einsatz-Medien sind nach dem nächsten Datenbank-Update (Version 2.52.0) verfügbar.
            </div>
        <?php elseif (!$montageEnabled): ?>
            <div class="alert alert-warning" style="margin-bottom:12px;">
                Montageaufträge sind nach dem nächsten Datenbank-Update (Version 2.55.0) verfügbar.
            </div>
        <?php endif; ?>

        <?php
        $districts = db()->columnExists('customers', 'district')
            ? db()->fetchAll("SELECT DISTINCT district FROM customers WHERE district IS NOT NULL AND district <> '' ORDER BY district")
            : [];
        $calProjects = db()->fetchAll("SELECT id, project_number, name FROM projects WHERE status <> 'cancelled' ORDER BY name LIMIT 400");
        $calCustomers = db()->fetchAll("SELECT id, company_name, first_name, last_name FROM customers WHERE status = 'active' ORDER BY company_name LIMIT 400");
        $calUsers = Auth::getFilterUsers();
        ?>
        <form method="get" class="filter-bar">
            <select name="f_project">
                <option value="">Alle Projekte</option>
                <?php foreach ($calProjects as $p): ?>
                    <option value="<?php echo (int) $p['id']; ?>" <?php echo (string) ($_GET['f_project'] ?? '') === (string) $p['id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($p['project_number'] . ' ' . $p['name']); ?></option>
                <?php endforeach; ?>
            </select>
            <select name="f_district">
                <option value="">Alle Bezirke</option>
                <?php foreach ($districts as $d): ?>
                    <option value="<?php echo htmlspecialchars((string) $d['district']); ?>" <?php echo ($_GET['f_district'] ?? '') === $d['district'] ? 'selected' : ''; ?>><?php echo htmlspecialchars((string) $d['district']); ?></option>
                <?php endforeach; ?>
            </select>
            <select name="f_customer">
                <option value="">Alle Kunden</option>
                <?php foreach ($calCustomers as $c): ?>
                    <option value="<?php echo (int) $c['id']; ?>" <?php echo (string) ($_GET['f_customer'] ?? '') === (string) $c['id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($c['company_name'] ?: trim($c['first_name'] . ' ' . $c['last_name'])); ?></option>
                <?php endforeach; ?>
            </select>
            <select name="f_user">
                <option value="">Alle Mitarbeiter</option>
                <?php foreach ($calUsers as $u): ?>
                    <option value="<?php echo (int) $u['id']; ?>" <?php echo (string) ($_GET['f_user'] ?? '') === (string) $u['id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($u['last_name'] . ', ' . $u['first_name']); ?></option>
                <?php endforeach; ?>
            </select>
            <button class="btn btn-secondary" type="submit">Filtern</button>
        </form>
        <div id="project-calendar"></div>
    </main>

    <div class="modal-backdrop" id="deployment-modal" aria-hidden="true">
        <div class="modal-card">
            <div class="modal-head">
                <h3 style="margin:0;">Einsatz erfassen</h3>
                <p class="modal-hint" id="deployment-modal-subtitle"></p>
            </div>
            <div class="modal-body">
                <div class="modal-tabs" id="deployment-modal-tabs">
                    <button type="button" class="modal-tab is-active" data-pane="deployment-pane-stammdaten">Einsatz</button>
                    <?php if ($montageEnabled): ?>
                    <button type="button" class="modal-tab" data-pane="deployment-pane-montage">Montageauftrag</button>
                    <?php endif; ?>
                    <?php if ($mediaEnabled): ?>
                    <button type="button" class="modal-tab" data-pane="deployment-pane-medien">Medien</button>
                    <?php endif; ?>
                    <button type="button" class="modal-tab" data-pane="deployment-pane-projekt" id="tab-project-context">Projekt</button>
                </div>

                <div class="modal-pane is-active" id="deployment-pane-stammdaten">
                <form id="deployment-form">
                    <input type="hidden" id="deployment-id" name="id" value="">
                    <div class="grid-2">
                        <div class="form-group">
                            <label for="deployment-date">Datum *</label>
                            <input type="date" id="deployment-date" name="deployment_date" required>
                        </div>
                        <div class="form-group">
                            <label for="assigned-user-id">Benutzer zuweisen</label>
                            <select id="assigned-user-id" name="assigned_user_id">
                                <option value="">—</option>
                                <?php foreach ($users as $u): ?>
                                    <option value="<?php echo (int)$u['id']; ?>"><?php echo htmlspecialchars(trim(($u['first_name'] ?? '') . ' ' . ($u['last_name'] ?? ''))); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="deployment-subject">Betreff</label>
                            <input type="text" id="deployment-subject" name="subject" placeholder="Allgemeiner Termin ohne Projekt">
                        </div>
                        <div class="form-group">
                            <label for="project-id">Projekt</label>
                            <select id="project-id" name="project_id">
                                <option value="">—</option>
                                <?php foreach ($projects as $p): ?>
                                    <option value="<?php echo (int)$p['id']; ?>" data-customer-id="<?php echo (int)($p['customer_id'] ?? 0); ?>">
                                        <?php echo htmlspecialchars(trim(($p['project_number'] ?? '') . ' ' . ($p['name'] ?? ''))); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="customer-id">Kunde</label>
                            <select id="customer-id" name="customer_id">
                                <option value="">—</option>
                                <?php foreach ($customers as $c): ?>
                                    <?php $custName = trim(($c['company_name'] ?? '') ?: trim(($c['first_name'] ?? '') . ' ' . ($c['last_name'] ?? ''))); ?>
                                    <option value="<?php echo (int)$c['id']; ?>"><?php echo htmlspecialchars($custName); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="grid-2">
                        <div class="form-group">
                            <label for="tool-notes">Notizen Werkzeug</label>
                            <textarea id="tool-notes" name="tool_notes" placeholder="Werkzeugliste, Maschinen, Sonderausstattung ..."></textarea>
                        </div>
                        <div class="form-group">
                            <label for="material-notes">Notizen Material</label>
                            <textarea id="material-notes" name="material_notes" placeholder="Benötigte Materialien, Mengen, Lieferstatus ..."></textarea>
                        </div>
                    </div>
                    <div id="project-bind" class="form-section">
                        <p class="hint">Ohne Projekt bleibt es ein allgemeiner Termin. Mit Projekt werden Nummer, Adresse, Ansprechpartner und Telefon übernommen und bleiben änderbar.</p>
                        <input type="hidden" id="snap-project-number" name="snap_project_number">
                        <div class="grid-2">
                            <div class="form-group"><label>Straße</label><input type="text" id="snap-street" name="snap_street"></div>
                            <div class="form-group"><label>Nr.</label><input type="text" id="snap-house" name="snap_house_no"></div>
                            <div class="form-group"><label>Stiege</label><input type="text" id="snap-staircase" name="snap_staircase"></div>
                            <div class="form-group"><label>Stockwerk</label><input type="text" id="snap-floor" name="snap_floor"></div>
                            <div class="form-group"><label>TOP / Hausnummer</label><input type="text" id="snap-unit" name="snap_unit"></div>
                            <div class="form-group"><label>PLZ</label><input type="text" id="snap-zip" name="snap_zip"></div>
                            <div class="form-group"><label>Ort</label><input type="text" id="snap-city" name="snap_city"></div>
                            <div class="form-group"><label>Ansprechpartner</label><input type="text" id="snap-contact" name="snap_contact"></div>
                            <div class="form-group"><label>Telefon</label><input type="text" id="snap-phone" name="snap_phone"></div>
                        </div>
                        <div class="form-group">
                            <label>Weitere Mitarbeiter</label>
                            <div id="deployment-staff">
                                <?php foreach ($users as $u): ?>
                                    <label style="display:block"><input type="checkbox" name="staff_ids[]" value="<?php echo (int) $u['id']; ?>"> <?php echo htmlspecialchars(trim(($u['first_name'] ?? '') . ' ' . ($u['last_name'] ?? ''))); ?></label>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <div class="form-group" id="offer-positions-wrap">
                            <label>Angebotspositionen</label>
                            <div id="offer-positions" class="hint">Erst ein Projekt wählen.</div>
                        </div>
                    </div>
                    <div class="form-group">
                        <label for="general-notes">Allgemeine Projektinfos</label>
                        <textarea id="general-notes" name="general_notes" placeholder="Ablauf, Besonderheiten, Ansprechpartner vor Ort ..."></textarea>
                    </div>
                    <div id="deployment-project-docs-quick" class="project-docs-quick" style="display:none;">
                        <h4>Projektdokumente</h4>
                        <div id="deployment-project-docs-top" class="project-docs-quick-list"></div>
                        <button type="button" class="btn btn-secondary btn-sm" id="btn-open-project-docs-modal">Alle Projektdokumente anzeigen</button>
                    </div>
                </form>
                </div>

                <?php if ($montageEnabled): ?>
                <div class="modal-pane" id="deployment-pane-montage">
                    <div id="montage-locked" class="media-locked">
                        Bitte den Einsatz zuerst speichern, danach können Sie den Montageauftrag erfassen.
                    </div>
                    <div id="montage-panel" style="display:none;">
                        <p class="modal-hint">Montageauftrag für den Monteur – ohne Preise, mit Positionen, Anmerkungen und Anhängen. <strong>Wichtig:</strong> Einsatz zuerst speichern, dann hier „Montageauftrag speichern“ klicken. Beim Speichern wird automatisch ein PDF in den Projektdokumenten abgelegt (mit Anhangvermerk). Status „Freigegeben“ macht den Auftrag für den Monteur in der Field App sichtbar.</p>
                        <input type="hidden" id="montage-source-order-id" value="">
                        <div class="grid-2">
                            <div class="form-group">
                                <label for="montage-title">Titel (optional)</label>
                                <input type="text" id="montage-title" maxlength="255" placeholder="z. B. Montage Heizung OG">
                            </div>
                            <div class="form-group">
                                <label for="montage-status">Status</label>
                                <select id="montage-status">
                                    <option value="draft">Entwurf</option>
                                    <option value="released">Freigegeben</option>
                                    <option value="completed">Erledigt</option>
                                </select>
                            </div>
                        </div>
                        <div class="form-group">
                            <label for="montage-notes">Allgemeine Infos für den Monteur</label>
                            <textarea id="montage-notes" rows="3" placeholder="Ablauf, Sicherheitshinweise, Ansprechpartner vor Ort …"></textarea>
                        </div>
                        <div style="display:flex;flex-wrap:wrap;gap:8px;margin-bottom:10px;">
                            <button type="button" class="btn btn-secondary btn-sm" id="btn-montage-import-toggle">Positionen aus Projektauftrag laden</button>
                            <button type="button" class="btn btn-secondary btn-sm" id="btn-montage-add-row">+ Position</button>
                            <a href="#" id="montage-pdf-link" class="btn btn-secondary btn-sm" target="_blank" rel="noopener" style="display:none;">PDF (ohne Preise)</a>
                            <button type="button" class="btn btn-primary btn-sm" id="btn-save-montage">Montageauftrag speichern</button>
                        </div>
                        <div id="montage-import-panel" style="display:none;border:1px solid #e2e8f0;border-radius:8px;padding:12px;margin-bottom:12px;background:#f8fafc;">
                            <div class="form-group">
                                <label for="montage-import-order">Projektauftrag</label>
                                <select id="montage-import-order"></select>
                            </div>
                            <div id="montage-import-list"></div>
                            <button type="button" class="btn btn-primary btn-sm" id="btn-montage-import-apply" style="margin-top:8px;">Ausgewählte übernehmen</button>
                        </div>
                        <div style="overflow:auto;max-height:280px;">
                            <table class="data-table" style="width:100%;min-width:640px;">
                                <thead>
                                    <tr>
                                        <th style="width:50px;">Pos</th>
                                        <th>Bezeichnung</th>
                                        <th style="width:90px;">Menge</th>
                                        <th style="width:80px;">Einheit</th>
                                        <th>Anmerkung</th>
                                        <th style="width:50px;"></th>
                                    </tr>
                                </thead>
                                <tbody id="montage-items-body"></tbody>
                            </table>
                        </div>
                        <div style="margin-top:16px;padding-top:12px;border-top:1px solid #e2e8f0;">
                            <h4 style="margin:0 0 8px;">Anhänge (Fotos, Montageanleitungen)</h4>
                            <p class="hint">Dateien werden dem Einsatz zugeordnet und sind auch im Tab „Medien“ sichtbar.</p>
                            <div class="media-toolbar">
                                <div class="form-group">
                                    <input type="file" id="montage-files" multiple accept="image/*,.pdf,.doc,.docx">
                                </div>
                                <button type="button" class="btn btn-secondary btn-sm" id="btn-montage-upload">Hochladen</button>
                            </div>
                            <div id="montage-files-list"></div>
                        </div>
                    </div>
                </div>
                <?php endif; ?>

                <?php if ($mediaEnabled): ?>
                <div class="modal-pane" id="deployment-pane-medien">
                <div class="media-section" id="deployment-media-section">
                    <p class="modal-hint">Ordner anlegen und beliebig viele Dateien pro Einsatz hochladen. Bilder und PDFs können direkt angezeigt werden.</p>
                    <div id="deployment-media-locked" class="media-locked" style="display:none;">
                        Bitte den Einsatz zuerst speichern, danach können Medien hochgeladen werden.
                    </div>
                    <div id="deployment-media-panel" style="display:none;">
                        <div class="media-breadcrumb" id="deployment-media-breadcrumb"></div>
                        <div class="media-toolbar">
                            <div class="form-group">
                                <label for="media-folder-name">Neuer Ordner</label>
                                <input type="text" id="media-folder-name" maxlength="200" placeholder="Ordnername">
                            </div>
                            <button type="button" class="btn btn-secondary btn-sm" id="btn-media-create-folder">Ordner anlegen</button>
                        </div>
                        <div class="media-toolbar">
                            <div class="form-group">
                                <label for="media-files">Dateien hochladen</label>
                                <input type="file" id="media-files" multiple>
                            </div>
                            <div class="form-group">
                                <label for="media-description">Bemerkung (optional)</label>
                                <input type="text" id="media-description" maxlength="500" placeholder="optional">
                            </div>
                            <button type="button" class="btn btn-primary btn-sm" id="btn-media-upload">Hochladen</button>
                        </div>
                        <div class="media-list" id="deployment-media-list"></div>
                        <div class="media-preview-box" id="deployment-inline-preview" style="display:none;"></div>
                    </div>
                </div>
                </div>
                <?php endif; ?>

                <div class="modal-pane" id="deployment-pane-projekt">
                    <div id="project-context-locked" class="media-locked">
                        Bitte ein Projekt im Einsatz zuweisen, um Projektdaten zu sehen.
                    </div>
                    <div id="project-context-panel" style="display:none;">
                        <p class="modal-hint" id="project-context-hint"></p>
                        <div id="project-context-content"></div>
                        <div style="margin-top:12px;">
                            <a href="#" id="project-context-full-link" class="btn btn-secondary btn-sm" target="_blank" rel="noopener noreferrer">Vollständige Projektansicht</a>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-foot">
                <button type="button" class="btn btn-danger" id="btn-delete-deployment" style="display:none;">Löschen</button>
                <button type="button" class="btn btn-secondary" id="btn-cancel-deployment">Abbrechen</button>
                <button type="button" class="btn btn-primary" id="btn-save-deployment">Speichern</button>
            </div>
        </div>
    </div>

    <div class="preview-modal" id="project-docs-modal" aria-hidden="true">
        <div class="preview-modal-card project-docs-modal-card">
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;gap:10px;">
                <strong id="project-docs-modal-title">Projektdokumente</strong>
                <button type="button" class="btn btn-secondary btn-sm" id="btn-close-project-docs-modal">Schließen</button>
            </div>
            <div class="project-docs-modal-layout" id="project-docs-modal-layout">
                <div>
                    <div class="media-breadcrumb" id="project-docs-breadcrumb"></div>
                    <div class="media-list" id="project-docs-list" style="max-height:min(50vh,420px);"></div>
                </div>
                <div class="media-preview-box" id="project-docs-preview" style="display:none;min-height:200px;"></div>
            </div>
        </div>
    </div>

    <div class="preview-modal" id="file-preview-modal" aria-hidden="true">
        <div class="preview-modal-card">
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;">
                <strong id="file-preview-title">Vorschau</strong>
                <button type="button" class="btn btn-secondary btn-sm" id="btn-close-preview">Schließen</button>
            </div>
            <div id="file-preview-body"></div>
        </div>
    </div>

    <script src="montage_order.js"></script>
    <script>
    document.addEventListener('DOMContentLoaded', function() {
        const deploymentsEnabled = <?php echo $deploymentsEnabled ? 'true' : 'false'; ?>;
        const mediaEnabled = <?php echo $mediaEnabled ? 'true' : 'false'; ?>;
        const montageEnabled = <?php echo $montageEnabled ? 'true' : 'false'; ?>;
        if (typeof initMontageOrderTab === 'function') {
            initMontageOrderTab({
                enabled: montageEnabled,
                mediaEnabled: mediaEnabled,
                articleSearchEndpoint: '../offers/article_search.php',
            });
        }
        const el = document.getElementById('project-calendar');
        const modal = document.getElementById('deployment-modal');
        const form = document.getElementById('deployment-form');
        const subtitle = document.getElementById('deployment-modal-subtitle');
        const deleteBtn = document.getElementById('btn-delete-deployment');
        const projectSelect = document.getElementById('project-id');
        const customerSelect = document.getElementById('customer-id');
        const pdfBtn = document.getElementById('btn-export-pdf');
        const mediaSection = document.getElementById('deployment-media-section');
        const mediaLocked = document.getElementById('deployment-media-locked');
        const mediaPanel = document.getElementById('deployment-media-panel');
        const mediaBreadcrumb = document.getElementById('deployment-media-breadcrumb');
        const mediaList = document.getElementById('deployment-media-list');
        const mediaFolderInput = document.getElementById('media-folder-name');
        const mediaFilesInput = document.getElementById('media-files');
        const mediaDescInput = document.getElementById('media-description');
        const inlinePreview = document.getElementById('deployment-inline-preview');
        const previewModal = document.getElementById('file-preview-modal');
        const previewBody = document.getElementById('file-preview-body');
        const previewTitle = document.getElementById('file-preview-title');
        const projectContextLocked = document.getElementById('project-context-locked');
        const projectContextPanel = document.getElementById('project-context-panel');
        const projectContextContent = document.getElementById('project-context-content');
        const projectContextHint = document.getElementById('project-context-hint');
        const projectContextFullLink = document.getElementById('project-context-full-link');
        const projectDocsQuick = document.getElementById('deployment-project-docs-quick');
        const projectDocsTop = document.getElementById('deployment-project-docs-top');
        const btnOpenProjectDocsModal = document.getElementById('btn-open-project-docs-modal');
        const projectDocsModal = document.getElementById('project-docs-modal');
        const projectDocsList = document.getElementById('project-docs-list');
        const projectDocsBreadcrumb = document.getElementById('project-docs-breadcrumb');
        const projectDocsPreview = document.getElementById('project-docs-preview');
        const projectDocsModalLayout = document.getElementById('project-docs-modal-layout');
        const projectDocsModalTitle = document.getElementById('project-docs-modal-title');
        let currentMediaFolderId = null;
        let currentPreviewFileId = null;
        let currentProjectDocsProjectId = null;
        let currentProjectDocsFolderId = null;

        const docSectionLabels = {
            offers: 'Angebote',
            orders: 'Aufträge',
            invoices: 'Rechnungen',
            credit_notes: 'Gutschriften',
            purchase_orders: 'Bestellungen',
            expenses: 'Ausgaben',
            time_tracking: 'Zeiterfassung'
        };

        function switchModalTab(paneId) {
            document.querySelectorAll('#deployment-modal-tabs .modal-tab').forEach(function(tab) {
                tab.classList.toggle('is-active', tab.dataset.pane === paneId);
            });
            document.querySelectorAll('.modal-pane').forEach(function(pane) {
                pane.classList.toggle('is-active', pane.id === paneId);
            });
            if (paneId === 'deployment-pane-projekt') {
                loadProjectContext(projectSelect.value || '');
            }
        }

        document.querySelectorAll('#deployment-modal-tabs .modal-tab').forEach(function(tab) {
            tab.addEventListener('click', function() {
                switchModalTab(tab.dataset.pane);
            });
        });

        function showFilePreview(item, inline) {
            if (!item || !item.preview_url) return;
            const target = inline ? inlinePreview : previewBody;
            const title = item.name || 'Vorschau';
            if (!inline) {
                previewTitle.textContent = title;
                previewBody.innerHTML = '';
            } else {
                target.style.display = '';
                target.innerHTML = '<div style="margin-bottom:6px;font-weight:600;">' + title + '</div>';
            }
            const mime = (item.mime_type || '').toLowerCase();
            if (mime.indexOf('image/') === 0) {
                const img = document.createElement('img');
                img.src = item.preview_url;
                img.alt = title;
                target.appendChild(img);
            } else if (mime === 'application/pdf') {
                const iframe = document.createElement('iframe');
                iframe.src = item.preview_url;
                iframe.title = title;
                target.appendChild(iframe);
            }
            if (!inline) {
                previewModal.classList.add('is-open');
                previewModal.setAttribute('aria-hidden', 'false');
            }
            currentPreviewFileId = item.id;
        }

        function showProjectDocPreview(item) {
            if (!item || !item.preview_url || !projectDocsPreview) return;
            projectDocsPreview.style.display = '';
            if (projectDocsModalLayout) {
                projectDocsModalLayout.classList.add('has-preview');
            }
            projectDocsPreview.innerHTML = '<div style="margin-bottom:6px;font-weight:600;">' + (item.name || 'Vorschau') + '</div>';
            const mime = (item.mime_type || '').toLowerCase();
            if (mime.indexOf('image/') === 0) {
                const img = document.createElement('img');
                img.src = item.preview_url;
                img.alt = item.name || 'Vorschau';
                projectDocsPreview.appendChild(img);
            } else if (mime === 'application/pdf') {
                const iframe = document.createElement('iframe');
                iframe.src = item.preview_url;
                iframe.title = item.name || 'Vorschau';
                projectDocsPreview.appendChild(iframe);
            }
        }

        function appendProjectDocFileActions(actions, item, options) {
            options = options || {};
            if (item.previewable) {
                const viewBtn = document.createElement('button');
                viewBtn.type = 'button';
                viewBtn.className = 'btn btn-sm btn-secondary';
                viewBtn.textContent = options.compact ? 'Ansehen' : 'Vorschau';
                viewBtn.addEventListener('click', function() {
                    if (options.useModalPreview) {
                        showProjectDocPreview(item);
                    } else {
                        showFilePreview(item, false);
                    }
                });
                actions.appendChild(viewBtn);
            }
            const dl = document.createElement('a');
            dl.className = 'btn btn-sm btn-info';
            dl.textContent = 'Download';
            dl.href = item.download_url || (item.preview_url ? item.preview_url.replace('&inline=1', '') : '#');
            dl.target = '_blank';
            dl.rel = 'noopener';
            actions.appendChild(dl);
        }

        function renderProjectDocsQuick(projectDocs, projectId) {
            if (!projectDocsQuick || !projectDocsTop) return;
            currentProjectDocsProjectId = projectId ? parseInt(projectId, 10) : null;
            if (!projectDocs || !projectDocs.enabled || !projectId) {
                projectDocsQuick.style.display = 'none';
                projectDocsTop.innerHTML = '';
                return;
            }
            const files = projectDocs.top_files || [];
            projectDocsQuick.style.display = '';
            projectDocsTop.innerHTML = '';
            if (!files.length) {
                projectDocsTop.innerHTML = '<p class="hint" style="margin:0;">Noch keine Projektdokumente vorhanden.</p>';
                return;
            }
            files.forEach(function(item) {
                const row = document.createElement('div');
                row.className = 'project-docs-quick-item';
                const name = document.createElement('span');
                name.className = 'project-docs-quick-name';
                name.textContent = '📄 ' + (item.name || 'Datei');
                name.title = item.name || '';
                row.appendChild(name);
                const actions = document.createElement('div');
                actions.style.display = 'flex';
                actions.style.gap = '6px';
                actions.style.flexWrap = 'wrap';
                appendProjectDocFileActions(actions, item, { compact: true, useModalPreview: false });
                row.appendChild(actions);
                projectDocsTop.appendChild(row);
            });
        }

        function renderProjectDocs(docs) {
            if (!projectDocsList) return;
            currentProjectDocsFolderId = docs.folder_id || null;
            if (projectDocsBreadcrumb) {
                projectDocsBreadcrumb.innerHTML = '';
                (docs.breadcrumb || []).forEach(function(crumb, idx) {
                    if (idx > 0) {
                        const sep = document.createElement('span');
                        sep.textContent = ' / ';
                        projectDocsBreadcrumb.appendChild(sep);
                    }
                    if (idx < (docs.breadcrumb.length - 1)) {
                        const btn = document.createElement('button');
                        btn.type = 'button';
                        btn.textContent = crumb.name;
                        btn.dataset.folderId = crumb.id === null || crumb.id === undefined ? '' : String(crumb.id);
                        btn.addEventListener('click', function() {
                            loadProjectDocs(currentProjectDocsProjectId, btn.dataset.folderId || null);
                        });
                        projectDocsBreadcrumb.appendChild(btn);
                    } else {
                        const strong = document.createElement('strong');
                        strong.textContent = crumb.name;
                        projectDocsBreadcrumb.appendChild(strong);
                    }
                });
            }
            projectDocsList.innerHTML = '';
            const items = docs.items || [];
            if (!items.length) {
                const empty = document.createElement('div');
                empty.className = 'media-empty';
                empty.textContent = 'Noch keine Ordner oder Dateien.';
                projectDocsList.appendChild(empty);
                if (projectDocsPreview) {
                    projectDocsPreview.style.display = 'none';
                    projectDocsPreview.innerHTML = '';
                }
                if (projectDocsModalLayout) projectDocsModalLayout.classList.remove('has-preview');
                return;
            }
            items.forEach(function(item) {
                const row = document.createElement('div');
                row.className = 'media-item';
                const main = document.createElement('div');
                main.className = 'media-item-main';
                const name = document.createElement('div');
                name.className = 'media-item-name';
                name.textContent = (item.kind === 'folder' ? '📂 ' : '📄 ') + item.name;
                if (item.kind === 'file' && item.previewable) {
                    name.style.cursor = 'pointer';
                    name.title = 'Klicken für Vorschau';
                    name.addEventListener('click', function() { showProjectDocPreview(item); });
                }
                main.appendChild(name);
                const meta = document.createElement('div');
                meta.className = 'media-item-meta';
                if (item.kind === 'folder') {
                    meta.textContent = 'Ordner';
                } else {
                    meta.textContent = (item.mime_type || '—') + ' · ' + (item.file_size_label || '');
                }
                main.appendChild(meta);
                row.appendChild(main);
                const actions = document.createElement('div');
                actions.className = 'media-item-actions';
                if (item.kind === 'folder') {
                    const openBtn = document.createElement('button');
                    openBtn.type = 'button';
                    openBtn.className = 'btn btn-sm btn-secondary';
                    openBtn.textContent = 'Öffnen';
                    openBtn.addEventListener('click', function() {
                        loadProjectDocs(currentProjectDocsProjectId, item.id);
                    });
                    actions.appendChild(openBtn);
                } else {
                    appendProjectDocFileActions(actions, item, { useModalPreview: true });
                }
                row.appendChild(actions);
                projectDocsList.appendChild(row);
            });
            const firstPreviewable = items.find(function(item) {
                return item.kind === 'file' && item.previewable;
            });
            if (firstPreviewable) {
                showProjectDocPreview(firstPreviewable);
            } else if (projectDocsPreview) {
                projectDocsPreview.style.display = 'none';
                projectDocsPreview.innerHTML = '';
                if (projectDocsModalLayout) projectDocsModalLayout.classList.remove('has-preview');
            }
        }

        function loadProjectDocs(projectId, folderId) {
            if (!projectId) return Promise.resolve();
            currentProjectDocsProjectId = parseInt(projectId, 10);
            let url = 'calendar.php?api=project_docs_list&project_id=' + encodeURIComponent(projectId);
            if (folderId !== null && folderId !== undefined && folderId !== '') {
                url += '&folder=' + encodeURIComponent(folderId);
            }
            return fetch(url, { credentials: 'same-origin' })
                .then(function(r) { return r.json(); })
                .then(function(data) {
                    if (!data.success) throw new Error(data.message || 'Laden fehlgeschlagen');
                    renderProjectDocs(data.docs || {});
                    return data;
                })
                .catch(function(err) {
                    if (projectDocsList) {
                        projectDocsList.innerHTML = '<div class="media-empty">' + err.message + '</div>';
                    }
                });
        }

        function openProjectDocsModal(projectId) {
            if (!projectDocsModal || !projectId) return;
            if (projectDocsModalTitle) {
                projectDocsModalTitle.textContent = 'Projektdokumente';
            }
            if (projectDocsPreview) {
                projectDocsPreview.style.display = 'none';
                projectDocsPreview.innerHTML = '';
            }
            if (projectDocsModalLayout) projectDocsModalLayout.classList.remove('has-preview');
            projectDocsModal.classList.add('is-open');
            projectDocsModal.setAttribute('aria-hidden', 'false');
            loadProjectDocs(projectId, null);
        }

        function closeProjectDocsModal() {
            if (!projectDocsModal) return;
            projectDocsModal.classList.remove('is-open');
            projectDocsModal.setAttribute('aria-hidden', 'true');
            if (projectDocsPreview) {
                projectDocsPreview.style.display = 'none';
                projectDocsPreview.innerHTML = '';
            }
            if (projectDocsModalLayout) projectDocsModalLayout.classList.remove('has-preview');
        }

        if (btnOpenProjectDocsModal) {
            btnOpenProjectDocsModal.addEventListener('click', function() {
                const pid = projectSelect.value || currentProjectDocsProjectId;
                if (!pid) {
                    alert('Bitte zuerst ein Projekt zuweisen.');
                    return;
                }
                openProjectDocsModal(pid);
            });
        }
        document.getElementById('btn-close-project-docs-modal').addEventListener('click', closeProjectDocsModal);
        if (projectDocsModal) {
            projectDocsModal.addEventListener('click', function(e) {
                if (e.target === projectDocsModal) closeProjectDocsModal();
            });
        }

        function closeFilePreview() {
            previewModal.classList.remove('is-open');
            previewModal.setAttribute('aria-hidden', 'true');
            previewBody.innerHTML = '';
        }

        document.getElementById('btn-close-preview').addEventListener('click', closeFilePreview);
        previewModal.addEventListener('click', function(e) {
            if (e.target === previewModal) closeFilePreview();
        });

        function updateProjectContextVisibility(projectId) {
            if (!projectContextLocked || !projectContextPanel) return;
            if (!projectId) {
                projectContextLocked.style.display = '';
                projectContextPanel.style.display = 'none';
                return;
            }
            projectContextLocked.style.display = 'none';
            projectContextPanel.style.display = '';
        }

        function renderProjectContext(data) {
            if (!projectContextContent) return;
            projectContextContent.innerHTML = '';
            if (projectContextHint) {
                projectContextHint.textContent = 'Angezeigt gemäß Ihrer Rollenrechte (Einstellungen → Projektrechte).';
            }
            if (projectContextFullLink && data.overview && data.overview.view_url) {
                projectContextFullLink.href = data.overview.view_url;
            }
            if (data.overview) {
                const card = document.createElement('div');
                card.className = 'project-context-card';
                const ov = data.overview;
                let html = '<h5>' + (ov.project_number || '') + ' – ' + (ov.name || '') + '</h5>';
                html += '<table class="project-context-table">';
                html += '<tr><th>Kunde</th><td>' + (ov.customer || '—') + '</td></tr>';
                html += '<tr><th>Status</th><td>' + (ov.status || '—') + '</td></tr>';
                html += '<tr><th>Zeitraum</th><td>' + (ov.start_date || '—') + ' – ' + (ov.end_date || '—') + '</td></tr>';
                if (ov.manager) html += '<tr><th>Projektleiter</th><td>' + ov.manager + '</td></tr>';
                if (ov.project_address) html += '<tr><th>Adresse</th><td>' + ov.project_address + '</td></tr>';
                if (ov.budget) html += '<tr><th>Budget</th><td>' + ov.budget + '</td></tr>';
                if (ov.actual_cost) html += '<tr><th>Ist-Kosten</th><td>' + ov.actual_cost + '</td></tr>';
                html += '</table>';
                card.innerHTML = html;
                projectContextContent.appendChild(card);
            }
            const docs = data.documents || {};
            Object.keys(docSectionLabels).forEach(function(key) {
                const rows = docs[key];
                if (!rows || !rows.length) return;
                const card = document.createElement('div');
                card.className = 'project-context-card';
                let html = '<h5>' + docSectionLabels[key] + '</h5>';
                html += '<table class="project-context-table"><thead><tr><th>Nr./Info</th><th>Datum</th><th>Betrag</th><th></th></tr></thead><tbody>';
                rows.forEach(function(row) {
                    html += '<tr>';
                    html += '<td>' + (row.number || row.user || '—') + '</td>';
                    html += '<td>' + (row.date || '—') + '</td>';
                    html += '<td>' + (row.amount || (row.duration_minutes ? row.duration_minutes + ' min' : '—')) + '</td>';
                    html += '<td>' + (row.view_url ? '<a href="' + row.view_url + '" target="_blank" rel="noopener">Öffnen</a>' : '') + '</td>';
                    html += '</tr>';
                });
                html += '</tbody></table>';
                card.innerHTML = html;
                projectContextContent.appendChild(card);
            });
            if (data.costing) {
                const card = document.createElement('div');
                card.className = 'project-context-card';
                let html = '<h5>Nachkalkulation</h5><table class="project-context-table">';
                Object.keys(data.costing).forEach(function(k) {
                    html += '<tr><th>' + k + '</th><td>' + data.costing[k] + '</td></tr>';
                });
                html += '</table>';
                card.innerHTML = html;
                projectContextContent.appendChild(card);
            }
            if (data.project_documents && data.project_documents.enabled) {
                const card = document.createElement('div');
                card.className = 'project-context-card';
                const pd = data.project_documents;
                let html = '<h5>Projektdokumente</h5>';
                const files = pd.top_files || [];
                if (!files.length) {
                    html += '<p class="hint">Noch keine Dateien vorhanden.</p>';
                } else {
                    html += '<ul style="margin:0 0 8px;padding-left:1.2rem;">';
                    files.forEach(function(item) {
                        html += '<li style="margin:.25rem 0;">' + (item.name || 'Datei');
                        if (item.previewable) {
                            html += ' <button type="button" class="btn btn-sm btn-secondary js-pd-preview" data-file-id="' + item.id + '">Ansehen</button>';
                        }
                        html += ' <a href="' + (item.download_url || '#') + '" class="btn btn-sm btn-info" target="_blank" rel="noopener">Download</a>';
                        html += '</li>';
                    });
                    html += '</ul>';
                }
                html += '<button type="button" class="btn btn-secondary btn-sm" id="btn-project-tab-docs-modal">Alle Projektdokumente (' + (pd.total_files || 0) + ')</button>';
                card.innerHTML = html;
                projectContextContent.appendChild(card);
                card.querySelectorAll('.js-pd-preview').forEach(function(btn) {
                    const fileId = parseInt(btn.dataset.fileId, 10);
                    const file = files.find(function(f) { return parseInt(f.id, 10) === fileId; });
                    if (file) {
                        btn.addEventListener('click', function() { showFilePreview(file, false); });
                    }
                });
                const tabBtn = card.querySelector('#btn-project-tab-docs-modal');
                if (tabBtn) {
                    tabBtn.addEventListener('click', function() {
                        openProjectDocsModal(data.project_id);
                    });
                }
            }
            renderProjectDocsQuick(data.project_documents, data.project_id);
        }

        function loadProjectContext(projectId) {
            updateProjectContextVisibility(projectId);
            if (!projectId) {
                renderProjectDocsQuick(null, null);
                if (projectContextContent) projectContextContent.innerHTML = '';
                return;
            }
            fetch('calendar.php?api=project_context&project_id=' + encodeURIComponent(projectId))
                .then(function(r) { return r.json(); })
                .then(function(data) {
                    if (!data.success) throw new Error(data.message || 'Projektdaten nicht verfügbar');
                    renderProjectContext(data);
                })
                .catch(function(err) {
                    projectContextContent.innerHTML = '<div class="media-locked">' + err.message + '</div>';
                });
        }

        function setPdfMonth(date) {
            const d = date || new Date();
            const ym = d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0');
            pdfBtn.href = 'calendar_export_pdf.php?month=' + encodeURIComponent(ym);
        }

        function getDeploymentId() {
            return form.querySelector('#deployment-id').value || '';
        }

        function updateMediaVisibility(deploymentId) {
            if (!mediaEnabled || !mediaSection) return;
            if (!deploymentId) {
                if (mediaLocked) mediaLocked.style.display = '';
                if (mediaPanel) mediaPanel.style.display = 'none';
                return;
            }
            if (mediaLocked) mediaLocked.style.display = 'none';
            if (mediaPanel) mediaPanel.style.display = '';
        }

        function renderMedia(media) {
            if (!mediaEnabled || !mediaList) return;
            currentMediaFolderId = media.folder_id || null;
            if (mediaBreadcrumb) {
                mediaBreadcrumb.innerHTML = '';
                (media.breadcrumb || []).forEach(function(crumb, idx) {
                    if (idx > 0) {
                        const sep = document.createElement('span');
                        sep.textContent = ' / ';
                        mediaBreadcrumb.appendChild(sep);
                    }
                    if (idx < (media.breadcrumb.length - 1)) {
                        const btn = document.createElement('button');
                        btn.type = 'button';
                        btn.textContent = crumb.name;
                        btn.dataset.folderId = crumb.id === null || crumb.id === undefined ? '' : String(crumb.id);
                        btn.addEventListener('click', function() {
                            loadMedia(getDeploymentId(), btn.dataset.folderId || null);
                        });
                        mediaBreadcrumb.appendChild(btn);
                    } else {
                        const strong = document.createElement('strong');
                        strong.textContent = crumb.name;
                        mediaBreadcrumb.appendChild(strong);
                    }
                });
            }
            mediaList.innerHTML = '';
            const items = media.items || [];
            if (!items.length) {
                const empty = document.createElement('div');
                empty.className = 'media-empty';
                empty.textContent = 'Noch keine Ordner oder Dateien.';
                mediaList.appendChild(empty);
                return;
            }
            items.forEach(function(item) {
                const row = document.createElement('div');
                row.className = 'media-item';
                const main = document.createElement('div');
                main.className = 'media-item-main';
                const name = document.createElement('div');
                name.className = 'media-item-name';
                name.textContent = (item.kind === 'folder' ? '📂 ' : '📄 ') + item.name;
                main.appendChild(name);
                const meta = document.createElement('div');
                meta.className = 'media-item-meta';
                if (item.kind === 'folder') {
                    meta.textContent = 'Ordner';
                } else {
                    meta.textContent = (item.mime_type || '—') + ' · ' + (item.file_size_label || '');
                    if (item.uploaded_by) {
                        meta.textContent += ' · ' + item.uploaded_by;
                    }
                }
                main.appendChild(meta);
                row.appendChild(main);
                const actions = document.createElement('div');
                actions.className = 'media-item-actions';
                if (item.kind === 'folder') {
                    const openBtn = document.createElement('button');
                    openBtn.type = 'button';
                    openBtn.className = 'btn btn-sm btn-secondary';
                    openBtn.textContent = 'Öffnen';
                    openBtn.addEventListener('click', function() {
                        loadMedia(getDeploymentId(), item.id);
                    });
                    actions.appendChild(openBtn);
                    const delBtn = document.createElement('button');
                    delBtn.type = 'button';
                    delBtn.className = 'btn btn-sm btn-danger';
                    delBtn.textContent = 'Löschen';
                    delBtn.addEventListener('click', function() {
                        if (!confirm('Ordner mit allen Inhalten löschen?')) return;
                        mediaAction('media_delete_folder', {
                            deployment_id: getDeploymentId(),
                            folder_id: item.id,
                            current_folder_id: currentMediaFolderId || ''
                        });
                    });
                    actions.appendChild(delBtn);
                } else {
                    if (item.previewable) {
                        const viewBtn = document.createElement('button');
                        viewBtn.type = 'button';
                        viewBtn.className = 'btn btn-sm btn-secondary';
                        viewBtn.textContent = 'Ansehen';
                        viewBtn.addEventListener('click', function() {
                            showFilePreview(item, true);
                        });
                        actions.appendChild(viewBtn);
                        const popBtn = document.createElement('button');
                        popBtn.type = 'button';
                        popBtn.className = 'btn btn-sm btn-secondary';
                        popBtn.textContent = 'Groß';
                        popBtn.addEventListener('click', function() {
                            showFilePreview(item, false);
                        });
                        actions.appendChild(popBtn);
                    }
                    const dl = document.createElement('a');
                    dl.className = 'btn btn-sm btn-info';
                    dl.textContent = 'Download';
                    dl.href = 'deployment_document_download.php?id=' + encodeURIComponent(item.id);
                    dl.target = '_blank';
                    dl.rel = 'noopener noreferrer';
                    actions.appendChild(dl);
                    const delBtn = document.createElement('button');
                    delBtn.type = 'button';
                    delBtn.className = 'btn btn-sm btn-danger';
                    delBtn.textContent = 'Löschen';
                    delBtn.addEventListener('click', function() {
                        if (!confirm('Datei endgültig löschen?')) return;
                        mediaAction('media_delete_file', {
                            deployment_id: getDeploymentId(),
                            file_id: item.id,
                            folder_id: currentMediaFolderId || ''
                        });
                    });
                    actions.appendChild(delBtn);
                }
                row.appendChild(actions);
                mediaList.appendChild(row);
            });
        }

        function loadMedia(deploymentId, folderId) {
            if (!mediaEnabled || !deploymentId) return;
            const params = new URLSearchParams({
                api: 'media_list',
                deployment_id: deploymentId
            });
            if (folderId) params.set('folder', folderId);
            fetch('calendar.php?' + params.toString())
                .then(function(r) { return r.json(); })
                .then(function(data) {
                    if (!data.success) throw new Error(data.message || 'Medien konnten nicht geladen werden.');
                    renderMedia(data.media);
                })
                .catch(function(err) { alert(err.message); });
        }

        function mediaAction(api, payload) {
            const fd = new FormData();
            Object.keys(payload).forEach(function(key) {
                if (payload[key] !== undefined && payload[key] !== null) {
                    fd.append(key, payload[key]);
                }
            });
            return fetch('calendar.php?api=' + encodeURIComponent(api), {
                method: 'POST',
                body: fd
            }).then(function(r) { return r.json(); })
              .then(function(data) {
                  if (!data.success) throw new Error(data.message || 'Aktion fehlgeschlagen');
                  if (data.media) renderMedia(data.media);
                  if (data.message) {
                      /* optional feedback */
                  }
                  return data;
              });
        }

        function openModal(seed) {
            form.reset();
            form.querySelector('#deployment-id').value = seed.id || '';
            form.querySelector('#deployment-date').value = seed.deployment_date || '';
            form.querySelector('#project-id').value = seed.project_id || '';
            form.querySelector('#customer-id').value = seed.customer_id || '';
            form.querySelector('#assigned-user-id').value = seed.assigned_user_id || '';
            form.querySelector('#tool-notes').value = seed.tool_notes || '';
            form.querySelector('#material-notes').value = seed.material_notes || '';
            form.querySelector('#general-notes').value = seed.general_notes || '';
            const subject = form.querySelector('#deployment-subject');
            if (subject) subject.value = seed.subject || '';
            const snapMap = {
                '#snap-project-number': 'snap_project_number',
                '#snap-street': 'snap_street',
                '#snap-house': 'snap_house_no',
                '#snap-staircase': 'snap_staircase',
                '#snap-floor': 'snap_floor',
                '#snap-unit': 'snap_unit',
                '#snap-zip': 'snap_zip',
                '#snap-city': 'snap_city',
                '#snap-contact': 'snap_contact',
                '#snap-phone': 'snap_phone'
            };
            Object.keys(snapMap).forEach(function (sel) {
                const el = form.querySelector(sel);
                if (el) el.value = seed[snapMap[sel]] || '';
            });
            form.querySelectorAll('input[name="staff_ids[]"]').forEach(function (box) {
                const ids = seed.staff_ids || [];
                box.checked = ids.map(String).indexOf(String(box.value)) !== -1;
            });
            window.__offerSelected = seed.offer_item_ids || [];
            if (seed.project_id) {
                loadProjectBind(seed.project_id, true);
            } else {
                renderOfferPositions([], [], false);
            }
            subtitle.textContent = seed.id ? 'Einsatz bearbeiten' : 'Neuen Einsatz erstellen';
            deleteBtn.style.display = seed.id ? '' : 'none';
            if (mediaFolderInput) mediaFolderInput.value = '';
            if (mediaFilesInput) mediaFilesInput.value = '';
            if (mediaDescInput) mediaDescInput.value = '';
            if (inlinePreview) { inlinePreview.style.display = 'none'; inlinePreview.innerHTML = ''; }
            switchModalTab('deployment-pane-stammdaten');
            updateMediaVisibility(seed.id || '');
            if (window.MontageOrderTab) {
                window.MontageOrderTab.updateVisibility();
            }
            updateProjectContextVisibility(seed.project_id || '');
            if (seed.id) {
                loadMedia(seed.id, null);
            }
            if (seed.project_id) {
                loadProjectContext(seed.project_id);
            } else {
                loadProjectContext('');
                if (projectContextContent) projectContextContent.innerHTML = '';
            }
            modal.classList.add('is-open');
            modal.setAttribute('aria-hidden', 'false');
        }

        function closeModal() {
            modal.classList.remove('is-open');
            modal.setAttribute('aria-hidden', 'true');
        }

        function renderOfferPositions(items, selected, enabled) {
            const box = document.getElementById('offer-positions');
            if (!box) return;
            if (!enabled) {
                box.innerHTML = 'Ohne Projekt keine Angebotspositionen.';
                return;
            }
            if (!items.length) {
                box.innerHTML = 'Keine Angebotspositionen.';
                return;
            }
            const chosen = (selected || []).map(String);
            box.innerHTML = items.map(function (item) {
                const id = String(item.id);
                const text = (item.offer_number ? item.offer_number + ' · ' : '') + (item.position || '') + ' ' + (item.description || '');
                return '<label style="display:block"><input type="checkbox" name="offer_item_ids[]" value="' + id + '"' + (chosen.indexOf(id) !== -1 ? ' checked' : '') + '> ' + text.replace(/</g, '') + '</label>';
            }).join('');
        }
        function loadProjectBind(projectId, fillEmptyOnly) {
            const wrap = document.getElementById('offer-positions');
            if (!projectId) {
                renderOfferPositions([], [], false);
                return;
            }
            fetch('calendar.php?api=project_bind&project_id=' + encodeURIComponent(projectId))
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    if (!data.success) return;
                    const map = {
                        '#snap-project-number': data.project_number,
                        '#snap-street': data.street,
                        '#snap-house': data.house_no,
                        '#snap-staircase': data.staircase,
                        '#snap-floor': data.floor,
                        '#snap-unit': data.unit,
                        '#snap-zip': data.zip,
                        '#snap-city': data.city,
                        '#snap-contact': data.contact,
                        '#snap-phone': data.phone
                    };
                    Object.keys(map).forEach(function (sel) {
                        const el = form.querySelector(sel);
                        if (!el) return;
                        if (!fillEmptyOnly || !el.value) el.value = map[sel] || '';
                    });
                    let selected = Array.from(form.querySelectorAll('input[name="offer_item_ids[]"]:checked')).map(function (el) { return el.value; });
                    if (!selected.length && window.__offerSelected) selected = window.__offerSelected;
                    window.__offerSelected = [];
                    renderOfferPositions(data.offers || [], selected, true);
                })
                .catch(function () { if (wrap) wrap.textContent = 'Positionen konnten nicht geladen werden.'; });
        }
        projectSelect.addEventListener('change', function() {
            const opt = projectSelect.options[projectSelect.selectedIndex];
            const cid = opt ? (opt.getAttribute('data-customer-id') || '') : '';
            if (cid && !form.querySelector('#customer-id').value) {
                customerSelect.value = cid;
            }
            updateProjectContextVisibility(projectSelect.value || '');
            loadProjectContext(projectSelect.value || '');
            loadProjectBind(projectSelect.value || '', true);
        });

        const calendar = new FullCalendar.Calendar(el, {
            initialView: 'dayGridMonth',
            firstDay: 1,
            height: 'auto',
            buttonText: { today: 'Heute' },
            events: <?php echo json_encode($fcEvents, JSON_UNESCAPED_UNICODE); ?>,
            dateClick: function(info) {
                if (!deploymentsEnabled) return;
                openModal({ deployment_date: info.dateStr });
            },
            eventClick: function(info) {
                const kind = info.event.extendedProps && info.event.extendedProps.kind;
                if (kind === 'deployment') {
                    info.jsEvent.preventDefault();
                    openModal({
                        id: info.event.extendedProps.deployment_id || '',
                        deployment_date: info.event.extendedProps.deployment_date || info.event.startStr,
                        project_id: info.event.extendedProps.project_id || '',
                        customer_id: info.event.extendedProps.customer_id || '',
                        assigned_user_id: info.event.extendedProps.assigned_user_id || '',
                        tool_notes: info.event.extendedProps.tool_notes || '',
                        material_notes: info.event.extendedProps.material_notes || '',
                        general_notes: info.event.extendedProps.general_notes || '',
                        subject: info.event.extendedProps.subject || '',
                        snap_project_number: info.event.extendedProps.snap_project_number || '',
                        snap_street: info.event.extendedProps.snap_street || '',
                        snap_house_no: info.event.extendedProps.snap_house_no || '',
                        snap_staircase: info.event.extendedProps.snap_staircase || '',
                        snap_floor: info.event.extendedProps.snap_floor || '',
                        snap_unit: info.event.extendedProps.snap_unit || '',
                        snap_zip: info.event.extendedProps.snap_zip || '',
                        snap_city: info.event.extendedProps.snap_city || '',
                        snap_contact: info.event.extendedProps.snap_contact || '',
                        snap_phone: info.event.extendedProps.snap_phone || '',
                        staff_ids: info.event.extendedProps.staff_ids || [],
                        offer_item_ids: info.event.extendedProps.offer_item_ids || []
                    });
                    return;
                }
                if (info.event.url) {
                    info.jsEvent.preventDefault();
                    window.location.href = info.event.url;
                }
            },
            datesSet: function(info) {
                setPdfMonth(info.start);
            }
        });
        calendar.render();
        setPdfMonth(new Date());

        modal.addEventListener('click', function(e) {
            if (e.target === modal) {
                closeModal();
            }
        });
        document.getElementById('btn-cancel-deployment').addEventListener('click', closeModal);

        document.getElementById('btn-save-deployment').addEventListener('click', function() {
            if (!deploymentsEnabled) return;
            const fd = new FormData(form);
            fetch('calendar.php?api=save', {
                method: 'POST',
                body: fd
            }).then(function(r) { return r.json(); })
              .then(function(data) {
                  if (!data.success) {
                      throw new Error(data.message || 'Speichern fehlgeschlagen');
                  }
                  if (data.id) {
                      form.querySelector('#deployment-id').value = data.id;
                      deleteBtn.style.display = '';
                      subtitle.textContent = 'Einsatz bearbeiten';
                      updateMediaVisibility(data.id);
                      if (window.MontageOrderTab) {
                          window.MontageOrderTab.updateVisibility();
                      }
                      if (mediaEnabled) {
                          loadMedia(data.id, currentMediaFolderId);
                      }
                      alert('Einsatz gespeichert.' + (mediaEnabled ? ' Sie können jetzt Medien hochladen.' : '') + (montageEnabled ? ' Im Tab „Montageauftrag“ können Sie den Montageauftrag erfassen und speichern.' : ''));
                      return;
                  }
                  window.location.reload();
              })
              .catch(function(err) {
                  alert(err.message);
              });
        });

        if (mediaEnabled) {
            document.getElementById('btn-media-create-folder').addEventListener('click', function() {
                const deploymentId = getDeploymentId();
                if (!deploymentId) {
                    alert('Bitte zuerst den Einsatz speichern.');
                    return;
                }
                const name = (mediaFolderInput.value || '').trim();
                if (!name) {
                    alert('Bitte einen Ordnernamen eingeben.');
                    return;
                }
                mediaAction('media_create_folder', {
                    deployment_id: deploymentId,
                    folder_id: currentMediaFolderId || '',
                    folder_name: name
                }).then(function() {
                    mediaFolderInput.value = '';
                }).catch(function(err) { alert(err.message); });
            });

            document.getElementById('btn-media-upload').addEventListener('click', function() {
                const deploymentId = getDeploymentId();
                if (!deploymentId) {
                    alert('Bitte zuerst den Einsatz speichern.');
                    return;
                }
                if (!mediaFilesInput.files || !mediaFilesInput.files.length) {
                    alert('Bitte mindestens eine Datei auswählen.');
                    return;
                }
                const fd = new FormData();
                fd.append('deployment_id', deploymentId);
                if (currentMediaFolderId) fd.append('folder_id', currentMediaFolderId);
                fd.append('description', mediaDescInput.value || '');
                Array.from(mediaFilesInput.files).forEach(function(file) {
                    fd.append('files[]', file);
                });
                fetch('calendar.php?api=media_upload', { method: 'POST', body: fd })
                    .then(function(r) { return r.json(); })
                    .then(function(data) {
                        if (!data.success) throw new Error(data.message || 'Upload fehlgeschlagen');
                        if (data.media) renderMedia(data.media);
                        mediaFilesInput.value = '';
                        mediaDescInput.value = '';
                        if (data.message) alert(data.message);
                    })
                    .catch(function(err) { alert(err.message); });
            });
        }

        deleteBtn.addEventListener('click', function() {
            if (!deploymentsEnabled) return;
            const id = form.querySelector('#deployment-id').value;
            if (!id) return;
            if (!confirm('Diesen Einsatz wirklich löschen?')) return;
            const fd = new FormData();
            fd.append('id', id);
            fetch('calendar.php?api=delete', { method: 'POST', body: fd })
                .then(function(r) { return r.json(); })
                .then(function(data) {
                    if (!data.success) {
                        throw new Error(data.message || 'Löschen fehlgeschlagen');
                    }
                    window.location.reload();
                })
                .catch(function(err) {
                    alert(err.message);
                });
        });
    });
    </script>
    <?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
