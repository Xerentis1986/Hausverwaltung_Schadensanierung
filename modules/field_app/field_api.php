<?php
declare(strict_types=1);

require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../settings/settings.class.php';
require_once __DIR__ . '/field_app.class.php';
require_once __DIR__ . '/field_customer_context.php';
require_once __DIR__ . '/../projects/project_calendar_context.php';
require_once __DIR__ . '/../projects/project.class.php';
require_once __DIR__ . '/../projects/project_documents.class.php';
require_once __DIR__ . '/../projects/montage_order.class.php';
require_once __DIR__ . '/../../includes/project_field_permissions.php';

$expenseApiBoot = __DIR__ . '/../expenses/expense.class.php';
if (is_file($expenseApiBoot)) {
    require_once $expenseApiBoot;
}
$maintenanceApiBoot = __DIR__ . '/../maintenance/maintenance.class.php';
if (is_file($maintenanceApiBoot)) {
    require_once $maintenanceApiBoot;
}

initDatabase();

$user = null;
if (!Auth::isLoggedIn()) {
    require_once __DIR__ . '/../mobile/mobile_auth.class.php';
    $tokenUser = MobileAuth::authenticateBearer();
    if ($tokenUser) {
        MobileAuth::bindSessionFromUser($tokenUser);
    }
}

Auth::requireLogin();

$user = Auth::getCurrentUser();
$role = (string) ($user['role'] ?? 'user');
if (!Settings::isModuleEnabledForRole('field_app', $role)) {
    http_response_code(403);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'message' => 'Kein Zugriff auf Field App'], JSON_UNESCAPED_UNICODE);
    exit;
}

header('Content-Type: application/json; charset=utf-8');

$userId = (int) ($user['id'] ?? 0);
$api = (string) ($_GET['api'] ?? $_POST['api'] ?? '');

try {
    if ($api === 'time_projects') {
        $projects = FieldApp::getProjectsForTimeEntry($userId, $role);
        $payload = array_map(static function (array $p): array {
            return [
                'id' => (int) ($p['id'] ?? 0),
                'label' => FieldApp::projectDisplayName($p),
                'hourly_rate' => (float) ($p['hourly_rate'] ?? 0),
            ];
        }, $projects);
        echo json_encode(['success' => true, 'projects' => $payload], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($api === 'time_recent') {
        $limit = (int) ($_GET['limit'] ?? 15);
        $entries = FieldApp::getUserRecentTimeEntries($userId, $role, $limit);
        echo json_encode(['success' => true, 'entries' => $entries], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($api === 'time_save' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $projectIdRaw = $_POST['project_id'] ?? '';
        $projectId = ($projectIdRaw === '' || $projectIdRaw === '0') ? null : (int) $projectIdRaw;
        if ($projectId !== null && $projectId > 0 && !FieldApp::userCanAccessProject($userId, $role, $projectId)) {
            throw new Exception('Kein Zugriff auf dieses Projekt.');
        }
        $result = Project::addTimeEntry($userId, $_POST, $projectId);
        if (empty($result['success'])) {
            throw new Exception($result['message'] ?? 'Speichern fehlgeschlagen.');
        }
        echo json_encode(['success' => true, 'message' => 'Zeiteintrag gespeichert.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($api === 'expense_projects') {
        $projects = FieldApp::getProjectsForUser($userId, $role);
        $payload = array_map(static function (array $p): array {
            return [
                'id' => (int) ($p['id'] ?? 0),
                'label' => FieldApp::projectDisplayName($p),
            ];
        }, $projects);
        echo json_encode(['success' => true, 'projects' => $payload], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($api === 'expense_recent') {
        $entries = FieldApp::getExpensesForUser($userId, $role, (int) ($_GET['limit'] ?? 30));
        echo json_encode(['success' => true, 'entries' => $entries], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($api === 'expense_save' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!class_exists('Expense')) {
            throw new Exception('Ausgabenmodul nicht verfügbar.');
        }
        $projectId = (int) ($_POST['project_id'] ?? 0);
        if ($projectId <= 0 || !FieldApp::userCanAccessProject($userId, $role, $projectId)) {
            throw new Exception('Bitte ein zugängliches Projekt wählen.');
        }
        $data = $_POST;
        $data['user_id'] = $userId;
        $data['project_id'] = $projectId;
        $data['status'] = $data['status'] ?? 'pending';
        $receiptPath = null;
        if (!empty($_FILES['receipt_image']['tmp_name'])) {
            $uploadDir = dirname(__DIR__, 2) . '/uploads/expenses/';
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0755, true);
            }
            $filename = uniqid('', true) . '_' . basename((string) $_FILES['receipt_image']['name']);
            $target = $uploadDir . $filename;
            if (move_uploaded_file($_FILES['receipt_image']['tmp_name'], $target)) {
                $receiptPath = 'uploads/expenses/' . $filename;
            }
        }
        $data['receipt_path'] = $receiptPath;
        $result = Expense::create($data);
        if (empty($result['success'])) {
            throw new Exception($result['message'] ?? 'Speichern fehlgeschlagen.');
        }
        echo json_encode(['success' => true, 'message' => 'Ausgabe gespeichert.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($api === 'maintenance_equipment') {
        $search = trim((string) ($_GET['q'] ?? ''));
        $items = FieldApp::getEquipmentForUser($userId, $role, $search !== '' ? $search : null);
        echo json_encode(['success' => true, 'equipment' => $items], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($api === 'maintenance_save' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!class_exists('MaintenanceManager')) {
            throw new Exception('Wartungsmodul nicht verfügbar.');
        }
        $equipmentId = (int) ($_POST['equipment_id'] ?? 0);
        if ($equipmentId <= 0 || !FieldApp::userCanAccessEquipment($userId, $role, $equipmentId)) {
            throw new Exception('Kein Zugriff auf diese Anlage.');
        }
        MaintenanceManager::ensureProfileTemplates();
        $payload = [
            'equipment_id' => $equipmentId,
            'service_type' => $_POST['service_type'] ?? 'routine',
            'performed_at' => $_POST['performed_at'] ?? date('Y-m-d'),
            'notes' => trim((string) ($_POST['notes'] ?? '')),
            'checklist' => $_POST['checklist'] ?? [],
        ];
        $result = MaintenanceManager::recordServiceLog($payload);
        if (empty($result['success'])) {
            throw new Exception($result['message'] ?? 'Speichern fehlgeschlagen.');
        }
        echo json_encode(['success' => true, 'message' => 'Wartung gespeichert.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($api === 'project_context') {
        $projectId = (int) ($_GET['project_id'] ?? 0);
        if ($projectId <= 0) {
            throw new Exception('Kein Projekt gewählt.');
        }
        if (!FieldApp::userCanAccessProject($userId, $role, $projectId)) {
            throw new Exception('Kein Zugriff auf dieses Projekt.');
        }
        $ctxRole = ProjectFieldPermissions::resolveRole($user);
        $context = ProjectCalendarContext::build($projectId, $ctxRole, $user);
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
        if (!FieldApp::userCanAccessProject($userId, $role, $projectId)) {
            throw new Exception('Kein Zugriff auf dieses Projekt.');
        }
        if (!ProjectFieldPermissions::canViewSection(ProjectFieldPermissions::resolveRole($user), 'project_documents', $user)) {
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

    if ($api === 'montage_get') {
        $deploymentId = (int) ($_GET['deployment_id'] ?? 0);
        if ($deploymentId <= 0) {
            throw new Exception('Ungültiger Einsatz.');
        }
        if (!MontageOrder::tablesEnabled()) {
            throw new Exception('Montageaufträge sind noch nicht aktiv.');
        }
        if (!MontageOrder::userCanEditDeployment($deploymentId, $userId, $role)) {
            throw new Exception('Kein Zugriff auf diesen Einsatz.');
        }
        $payload = MontageOrder::payloadForDeployment($deploymentId);
        if (empty($payload['success'])) {
            throw new Exception($payload['message'] ?? 'Laden fehlgeschlagen.');
        }
        $montage = $payload['montage'] ?? null;
        if ($montage && !in_array($role, ['admin', 'manager'], true) && !MontageOrder::isVisibleForFieldMonteur($montage)) {
            throw new Exception('Der Montageauftrag ist noch nicht freigegeben.');
        }
        echo json_encode($payload, JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($api === 'montage_save' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $deploymentId = (int) ($_POST['deployment_id'] ?? 0);
        if ($deploymentId <= 0) {
            throw new Exception('Ungültiger Einsatz.');
        }
        if (!MontageOrder::tablesEnabled()) {
            throw new Exception('Montageaufträge sind noch nicht aktiv.');
        }
        $result = MontageOrder::saveFieldNotes($deploymentId, $_POST, $userId, $role);
        if (empty($result['success'])) {
            throw new Exception($result['message'] ?? 'Speichern fehlgeschlagen.');
        }
        echo json_encode($result, JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($api === 'customer_context') {
        $customerId = (int) ($_GET['customer_id'] ?? 0);
        if ($customerId <= 0) {
            throw new Exception('Kein Kunde gewählt.');
        }
        $context = FieldCustomerContext::build($customerId, $userId, $role);
        if (empty($context['success'])) {
            throw new Exception($context['message'] ?? 'Kundendaten nicht verfügbar.');
        }
        echo json_encode($context, JSON_UNESCAPED_UNICODE);
        exit;
    }

    throw new Exception('Ungültiger API-Aufruf.');
} catch (Exception $e) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
    exit;
}
