<?php
/**
 * Projekt Detailansicht mit Tabs
 * CRM & ERP System - Haustechnik/Installationsunternehmen
 */

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/project.class.php';
require_once __DIR__ . '/project_documents.class.php';
require_once __DIR__ . '/../expenses/expense.class.php';
require_once __DIR__ . '/../crm_suite/crm_suite.class.php';

try {
    initDatabase();
} catch (Exception $e) {
    die('<h2>Datenbank-Fehler</h2><p>' . htmlspecialchars($e->getMessage()) . '</p><p><a href="../../update_database.php">Datenbank aktualisieren</a></p>');
}
Auth::requireLogin();
require_once __DIR__ . '/../../includes/project_field_permissions.php';

$projectId = $_GET['id'] ?? null;
if (!$projectId) {
    header('Location: index.php?error=Keine Projekt-ID angegeben');
    exit;
}

$project = Project::getById($projectId);
if (!$project) {
    header('Location: index.php?error=Projekt nicht gefunden');
    exit;
}

$activeTab = $_GET['tab'] ?? 'overview';

require_once __DIR__ . '/../../includes/nav_return.php';
$navReturnUrl = nav_return_current();
$navLink = static function (string $href) use ($navReturnUrl): string {
    return htmlspecialchars(nav_return_append($href, $navReturnUrl), ENT_QUOTES, 'UTF-8');
};

$user = Auth::getCurrentUser();
$userId = (int) ($user['id'] ?? 0);
$pfRole = ProjectFieldPermissions::resolveRole($user);
$pfCanSection = static function (string $section) use ($pfRole, $user): bool {
    return ProjectFieldPermissions::canViewSection($pfRole, $section, $user);
};
$pfAmount = static function ($value, string $docType) use ($pfRole, $user): string {
    return ProjectFieldPermissions::formatAmount($value, $pfRole, $docType, $user);
};
$tabSectionMap = [
    'overview' => 'overview',
    'offers' => 'offers',
    'orders' => 'orders',
    'invoices' => 'invoices',
    'credits' => 'credit_notes',
    'reminders' => 'reminders',
    'materials' => 'purchase_orders',
    'expenses' => 'expenses',
    'time' => 'time_tracking',
    'costs' => 'costing',
];
if (isset($tabSectionMap[$activeTab]) && !$pfCanSection($tabSectionMap[$activeTab])) {
    $activeTab = 'overview';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');
    try {
        if ($action === 'save_checklist_template') {
            $templateId = (int) ($_POST['template_id'] ?? 0);
            CrmSuite::saveChecklistTemplate((string) ($_POST['title'] ?? ''), $templateId > 0 ? $templateId : null);
            $msg = $templateId > 0 ? 'Checklistenpunkt gespeichert.' : 'Checklistenpunkt angelegt.';
            header('Location: view.php?id=' . $projectId . '&tab=checklist&success=' . urlencode($msg));
            exit;
        }
        if ($action === 'delete_checklist_template') {
            CrmSuite::deleteChecklistTemplate((int) ($_POST['template_id'] ?? 0));
            header('Location: view.php?id=' . $projectId . '&tab=checklist&success=' . urlencode('Checklistenpunkt gelöscht.'));
            exit;
        }
        if ($action === 'create_checklist') {
            $postedIds = $_POST['template_ids'] ?? [];
            if (!is_array($postedIds)) {
                $postedIds = [];
            }
            CrmSuite::createChecklistFromPointTemplates(
                (int) $projectId,
                array_map('intval', $postedIds),
                !empty($_POST['use_all_active']),
                $userId
            );
            header('Location: view.php?id=' . $projectId . '&tab=checklist&success=' . urlencode('Checkliste angelegt.'));
            exit;
        }
        if ($action === 'toggle_checklist_item') {
            CrmSuite::toggleChecklistItem((int) ($_POST['item_id'] ?? 0), !empty($_POST['is_done']), $userId);
            header('Location: view.php?id=' . $projectId . '&tab=checklist');
            exit;
        }
    } catch (Throwable $e) {
        $checklistError = $e->getMessage();
    }
}

$projectChecklists = CrmSuite::getProjectChecklists((int) $projectId);
$checklistItemsByRun = [];
$activeChecklistRunId = isset($_GET['run_id']) ? (int) $_GET['run_id'] : 0;
if ($activeChecklistRunId <= 0 && $projectChecklists) {
    $activeChecklistRunId = (int) ($projectChecklists[0]['id'] ?? 0);
}
if ($activeChecklistRunId > 0) {
    $checklistItemsByRun = CrmSuite::getChecklistRunItems($activeChecklistRunId);
}
$checklistTemplates = CrmSuite::listChecklistTemplates(false);
$activeChecklistTemplates = [];
$editingChecklistTemplate = null;
$editChecklistTemplateId = (int) ($_GET['edit_template'] ?? 0);
foreach ($checklistTemplates as $checklistTemplateRow) {
    if (!empty($checklistTemplateRow['is_active'])) {
        $activeChecklistTemplates[] = $checklistTemplateRow;
    }
    if ($editChecklistTemplateId > 0 && (int) ($checklistTemplateRow['id'] ?? 0) === $editChecklistTemplateId) {
        $editingChecklistTemplate = $checklistTemplateRow;
    }
}
$materialSuggestionUrl = CrmSuite::getProjectMaterialSuggestionUrl((int) $projectId);

// Daten für Tabs laden
$tasks = Project::getTasks($projectId);
$timeEntries = Project::getTimeEntries($projectId);
$expenses = Expense::getByProject($projectId);
$costs = Project::calculateCosts($projectId);

// Weitere Daten aus der Datenbank laden
$offers = db()->fetchAll("SELECT * FROM offers WHERE project_id = ? ORDER BY created_at DESC", [$projectId]);
$orders = db()->fetchAll("SELECT * FROM orders WHERE project_id = ? ORDER BY created_at DESC", [$projectId]);
$invoices = db()->fetchAll("SELECT * FROM invoices WHERE project_id = ? ORDER BY created_at DESC", [$projectId]);
$creditNotes = [];
if (db()->tableExists('credit_notes') && db()->columnExists('credit_notes', 'project_id')) {
    $creditNotes = db()->fetchAll("SELECT * FROM credit_notes WHERE project_id = ? ORDER BY created_at DESC", [$projectId]);
}
$purchaseOrders = db()->fetchAll("SELECT po.*, s.company_name as supplier_name FROM purchase_orders po LEFT JOIN suppliers s ON po.supplier_id = s.id WHERE po.project_id = ? ORDER BY po.created_at DESC", [$projectId]);

$reminders = [];
try {
    $reminders = db()->fetchAll("SELECT r.*, i.invoice_number, i.total_amount AS invoice_amount FROM reminders r JOIN invoices i ON r.invoice_id = i.id WHERE i.project_id = ? ORDER BY r.created_at DESC", [$projectId]);
} catch (Exception $e) {}

$deliveryNotes = [];
if (db()->tableExists('delivery_notes')) {
    try {
        $deliveryNotes = db()->fetchAll('SELECT * FROM delivery_notes WHERE project_id = ? ORDER BY delivery_date DESC, id DESC', [$projectId]);
    } catch (Exception $e) {}
}
$issueSlips = [];
if (db()->tableExists('issue_slips')) {
    try {
        $issueSlips = db()->fetchAll('SELECT * FROM issue_slips WHERE project_id = ? ORDER BY id DESC', [$projectId]);
    } catch (Exception $e) {}
}

$docCount = 0;
try {
    if (db()->tableExists('project_doc_files') && db()->tableExists('project_doc_folders')) {
        $docCount = ProjectDocuments::countItems($projectId);
    }
} catch (Exception $e) {}

$handwritingNoteCount = 0;
try {
    if (db()->tableExists('project_handwriting_notes')) {
        $handwritingNoteCount = (int) (db()->fetchOne(
            'SELECT COUNT(*) AS c FROM project_handwriting_notes WHERE project_id = ?',
            [$projectId]
        )['c'] ?? 0);
    }
} catch (Exception $e) {}

$maintenanceEquipment = [];
$maintenanceEquipmentCount = 0;
$hasMaintenanceEquipment = db()->tableExists('equipment');
$maintenanceProjectColumn = $hasMaintenanceEquipment && db()->columnExists('equipment', 'project_id');
if ($hasMaintenanceEquipment && !empty($project['customer_id'])) {
    require_once __DIR__ . '/../maintenance/maintenance.class.php';
    $maintenanceEquipment = MaintenanceManager::getAllEquipment(
        ['customer_id' => (int)$project['customer_id']],
        200,
        0
    );
    $maintenanceEquipmentCount = count($maintenanceEquipment);
}

$dryingCases = [];
$dryingCaseCount = 0;
$hasDryingModule = db()->tableExists('drying_cases');
if ($hasDryingModule) {
    require_once __DIR__ . '/../trockenlegung/trockenlegung.service.class.php';
    $dryingCases = TrockenlegungService::getCases(['project_id' => (int) $projectId], 80, 0);
    $dryingCaseCount = count($dryingCases);
}

// Nachkalkulation (Material = Bestellungen, Einnahmen = Kundenrechnungen/Zahlungseingänge)
$totalCostIst = floatval($costs['total'] ?? 0);
$revenueCustomer = floatval($costs['revenue'] ?? 0);
$deckungsbeitrag = floatval($costs['result'] ?? 0);
$budget = floatval($project['budget'] ?? 0);
$budgetUsed = $budget > 0 ? ($totalCostIst / $budget) * 100 : 0;
$profitPlan = $budget - $totalCostIst;

$statusLabels = [
    'planning' => 'Planung',
    'active' => 'Aktiv',
    'on_hold' => 'Pausiert',
    'completed' => 'Abgeschlossen',
    'cancelled' => 'Storniert'
];

$statusClasses = [
    'planning' => 'badge-secondary',
    'active' => 'badge-success',
    'on_hold' => 'badge-warning',
    'completed' => 'badge-primary',
    'cancelled' => 'badge-danger'
];

$customerDisplayName = trim($project['company_name'] ?? '') !== ''
    ? $project['company_name']
    : trim(($project['first_name'] ?? '') . ' ' . ($project['last_name'] ?? ''));

$siteAddressLine = trim(implode(', ', array_filter([
    trim($project['street'] ?? ''),
    trim(($project['zip_code'] ?? '') . ' ' . ($project['city'] ?? '')),
    trim($project['country'] ?? '')
], function ($p) {
    return $p !== '';
})));
$mapsQuery = trim($siteAddressLine !== '' ? $siteAddressLine : trim($customerDisplayName . ' ' . trim($project['city'] ?? '')));
$mapsQueryEncoded = rawurlencode($mapsQuery !== '' ? $mapsQuery : 'Österreich');
$googleMapsDirUrl = 'https://www.google.com/maps/dir/?api=1&destination=' . $mapsQueryEncoded;
$googleMapsPlaceUrl = 'https://www.google.com/maps/search/?api=1&query=' . $mapsQueryEncoded;
$googleMapsEmbedUrl = 'https://www.google.com/maps?q=' . $mapsQueryEncoded . '&output=embed';
$osmSearchUrl = 'https://www.openstreetmap.org/search?query=' . $mapsQueryEncoded;

$overviewTimeTotalMin = 0;
$overviewTimeBillableMin = 0;
foreach ($timeEntries as $te) {
    $dm = (int)($te['duration_minutes'] ?? 0);
    $overviewTimeTotalMin += $dm;
    if (!empty($te['billable'])) {
        $overviewTimeBillableMin += $dm;
    }
}
$overviewTimeRecent = array_slice($timeEntries, 0, 6);

$overviewExpenseTotal = 0.0;
foreach ($expenses as $ex) {
    $overviewExpenseTotal += floatval($ex['total_amount'] ?? 0);
}
$overviewExpenseRecent = array_slice($expenses, 0, 6);

$overviewTasksOpen = [];
foreach ($tasks as $t) {
    if (($t['status'] ?? '') !== 'done') {
        $overviewTasksOpen[] = $t;
    }
}
$overviewTasksOpen = array_slice($overviewTasksOpen, 0, 12);

$invoiceStatusLabels = [
    'draft' => 'Entwurf',
    'sent' => 'Versendet',
    'paid' => 'Bezahlt',
    'partially_paid' => 'Teilweise',
    'overdue' => 'Überfällig',
    'cancelled' => 'Storniert'
];
$offerStatusLabels = [
    'draft' => 'Entwurf',
    'sent' => 'Versendet',
    'accepted' => 'Angenommen',
    'rejected' => 'Abgelehnt',
    'expired' => 'Abgelaufen'
];
$taskStatusLabels = [
    'todo' => 'Offen',
    'in_progress' => 'In Arbeit',
    'review' => 'Review',
    'done' => 'Erledigt'
];
$expenseStatusLabels = [
    'draft' => 'Entwurf',
    'pending' => 'Eingereicht',
    'approved' => 'Genehmigt',
    'rejected' => 'Abgelehnt',
    'booked' => 'Gebucht'
];

$dueOverviewItems = [];
foreach ($invoices as $inv) {
    $st = $inv['status'] ?? '';
    if ($st === 'cancelled' || $st === 'paid' || empty($inv['due_date'])) {
        continue;
    }
    $dueOverviewItems[] = [
        'kind' => 'invoice',
        'entity_id' => (int)($inv['id'] ?? 0),
        'title' => $inv['invoice_number'] ?? ('Rechnung #' . $inv['id']),
        'date' => $inv['due_date'],
        'meta' => number_format(floatval($inv['total_amount'] ?? 0), 2, ',', '.') . ' € · ' . ($invoiceStatusLabels[$st] ?? $st)
    ];
}
foreach ($offers as $of) {
    if (empty($of['valid_until'])) {
        continue;
    }
    $st = $of['status'] ?? '';
    if (!in_array($st, ['draft', 'sent'], true)) {
        continue;
    }
    $dueOverviewItems[] = [
        'kind' => 'offer',
        'entity_id' => (int)($of['id'] ?? 0),
        'title' => $of['offer_number'] ?? ('Angebot #' . $of['id']),
        'date' => $of['valid_until'],
        'meta' => ($offerStatusLabels[$st] ?? $st) . ' · gültig bis'
    ];
}
if (!empty($project['end_date']) && ($project['status'] ?? '') !== 'completed' && ($project['status'] ?? '') !== 'cancelled') {
    $dueOverviewItems[] = [
        'kind' => 'project',
        'entity_id' => 0,
        'title' => 'Projektende (Plan)',
        'date' => $project['end_date'],
        'meta' => 'Projektstatus: ' . ($statusLabels[$project['status'] ?? ''] ?? ($project['status'] ?? ''))
    ];
}
usort($dueOverviewItems, function ($a, $b) {
    return strcmp($a['date'], $b['date']);
});
$dueOverviewItems = array_slice($dueOverviewItems, 0, 15);
$todayYmd = date('Y-m-d');

$pageSuccess = $_GET['success'] ?? '';

?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($project['name']); ?> - Projektdetails</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <style>
        .project-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 30px;
            border-radius: 12px;
            margin-bottom: 20px;
        }
        .project-number {
            font-size: 0.9em;
            opacity: 0.9;
        }
        .project-meta {
            display: flex;
            gap: 30px;
            margin-top: 15px;
            flex-wrap: wrap;
        }
        .project-meta-item {
            display: flex;
            flex-direction: column;
        }
        .project-meta-label {
            font-size: 0.8em;
            opacity: 0.8;
        }
        .project-meta-value {
            font-size: 1.2em;
            font-weight: bold;
        }
        
        .tabs {
            display: flex;
            border-bottom: 2px solid #e0e0e0;
            margin-bottom: 20px;
            overflow-x: auto;
        }
        .tab {
            padding: 15px 20px;
            cursor: pointer;
            border-bottom: 2px solid transparent;
            margin-bottom: -2px;
            white-space: nowrap;
            text-decoration: none;
            color: #666;
        }
        .tab:hover {
            color: #333;
        }
        .tab.active {
            color: #007bff;
            border-bottom-color: #007bff;
            font-weight: 500;
        }
        
        .tab-content {
            display: none;
        }
        .tab-content.active {
            display: block;
        }
        
        .cost-card {
            background: #f8f9fa;
            padding: 20px;
            border-radius: 8px;
            margin-bottom: 15px;
        }
        .cost-label {
            font-size: 0.9em;
            color: #666;
        }
        .cost-value {
            font-size: 1.5em;
            font-weight: bold;
        }
        .cost-positive { color: #28a745; }
        .cost-negative { color: #dc3545; }
        
        .progress-bar {
            height: 20px;
            background: #e9ecef;
            border-radius: 10px;
            overflow: hidden;
            margin-top: 10px;
        }
        .progress-fill {
            height: 100%;
            background: linear-gradient(90deg, #28a745, #20c997);
            transition: width 0.3s;
        }
        .progress-fill.warning {
            background: linear-gradient(90deg, #ffc107, #ff9800);
        }
        .progress-fill.danger {
            background: linear-gradient(90deg, #dc3545, #f44336);
        }
        
        .document-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            gap: 15px;
        }
        .document-card {
            background: white;
            border: 1px solid #e0e0e0;
            border-radius: 8px;
            padding: 15px;
            transition: box-shadow 0.3s;
        }
        .document-card:hover {
            box-shadow: 0 4px 12px rgba(0,0,0,0.1);
        }
        .document-type {
            font-size: 0.8em;
            color: #666;
            text-transform: uppercase;
        }
        .document-number {
            font-weight: bold;
            font-size: 1.1em;
        }
        .document-amount {
            font-size: 1.2em;
            color: #007bff;
            margin-top: 5px;
        }
        
        .time-summary {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 15px;
            margin-bottom: 20px;
        }
        .time-stat {
            text-align: center;
            padding: 15px;
            background: #f8f9fa;
            border-radius: 8px;
        }
        .time-stat-value {
            font-size: 1.8em;
            font-weight: bold;
            color: #333;
        }
        .time-stat-label {
            font-size: 0.85em;
            color: #666;
        }

        /* Handschrift-Notizen */
        .hw-fs-area {
            background: #fafafa;
            border: 1px solid #e0e0e0;
            border-radius: 10px;
            padding: 14px;
            box-sizing: border-box;
        }
        .hw-fs-area.hw-is-fullscreen {
            border: none;
            border-radius: 0;
            min-height: 100vh;
            background: #eceff4;
        }
        .hw-toolbar-row {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 10px;
            margin-bottom: 12px;
        }
        .hw-toolbar-row label {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            font-size: 0.9rem;
            cursor: pointer;
        }
        .hw-shapes-panel {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 6px;
        }
        .hw-tool.active {
            background: #667eea !important;
            color: #fff !important;
            border-color: #667eea !important;
        }
        .hw-canvas-wrap {
            background: #fff;
            border: 1px solid #ccc;
            border-radius: 8px;
            overflow: auto;
            max-width: 100%;
            touch-action: none;
        }
        #hw-canvas {
            display: block;
            width: 100%;
            max-width: 1200px;
            height: auto;
            vertical-align: top;
            cursor: crosshair;
        }

        .overview-dash {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            gap: 18px;
            margin-bottom: 22px;
        }
        .ov-card {
            background: #fff;
            border: 1px solid #e3e6ea;
            border-radius: 10px;
            padding: 16px 18px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.04);
        }
        .ov-card h3 {
            margin: 0 0 12px 0;
            font-size: 1.05rem;
            color: #333;
            border-bottom: 1px solid #eee;
            padding-bottom: 8px;
        }
        .ov-dl {
            margin: 0;
            font-size: 0.92rem;
        }
        .ov-dl dt {
            color: #666;
            font-weight: 600;
            margin-top: 8px;
        }
        .ov-dl dt:first-child { margin-top: 0; }
        .ov-dl dd { margin: 2px 0 0 0; color: #222; }
        .ov-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            margin-top: 12px;
        }
        .ov-actions a.btn-sm {
            font-size: 0.85rem;
            padding: 6px 10px;
        }
        .ov-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.88rem;
        }
        .ov-table th, .ov-table td {
            text-align: left;
            padding: 6px 8px;
            border-bottom: 1px solid #eee;
        }
        .ov-table th { color: #666; font-weight: 600; }
        .ov-muted { color: #888; font-size: 0.85rem; }
        .ov-stat-row {
            display: flex;
            justify-content: space-between;
            gap: 12px;
            margin-bottom: 8px;
            font-size: 0.95rem;
        }
        .ov-due-soon { color: #856404; }
        .ov-due-over { color: #b02a37; font-weight: 600; }
        .ov-due-ok { color: #1e7e34; }
        .ov-map-frame {
            width: 100%;
            height: 240px;
            border: 1px solid #d9dee5;
            border-radius: 8px;
            margin: 8px 0 10px;
        }

        .hw-ocr-box {
            margin-top: 12px;
        }
        .hw-ocr-box textarea {
            width: 100%;
            min-height: 90px;
            font-size: 0.95rem;
            padding: 8px;
            border: 1px solid #ccc;
            border-radius: 6px;
            box-sizing: border-box;
        }
    </style>
</head>
<body>
    <?php include __DIR__ . '/../../templates/header.php'; ?>
    <?php include __DIR__ . '/../../templates/navigation.php'; ?>
    
    <main class="main-content">
        <?php if ($pageSuccess): ?>
            <div class="alert alert-success"><?php echo htmlspecialchars($pageSuccess); ?></div>
        <?php endif; ?>
        <!-- Projekt-Header -->
        <div class="project-header">
            <div style="display: flex; justify-content: space-between; align-items: flex-start;">
                <div>
                    <h1 style="margin: 0;"><?php echo htmlspecialchars($project['name']); ?></h1>
                    <span class="project-number"><?php echo htmlspecialchars($project['project_number']); ?></span>
                    <span class="badge <?php echo $statusClasses[$project['status']] ?? 'badge-secondary'; ?>" style="margin-left: 10px;">
                        <?php echo $statusLabels[$project['status']] ?? $project['status']; ?>
                    </span>
                </div>
                <div class="page-actions">
                    <a href="pdf_export.php?id=<?php echo (int) $project['id']; ?>" class="btn btn-light">Stamm-PDF</a>
                    <a href="form.php?id=<?php echo $project['id']; ?>" class="btn btn-light">Bearbeiten</a>
                    <a href="<?php echo nav_return_href('index.php'); ?>" class="btn btn-light">← Zurück</a>
                </div>
            </div>
            
            <div class="project-meta">
                <div class="project-meta-item">
                    <span class="project-meta-label">Kunde</span>
                    <span class="project-meta-value"><?php echo htmlspecialchars($project['company_name'] ?? trim($project['first_name'] . ' ' . $project['last_name'])); ?></span>
                </div>
                <div class="project-meta-item">
                    <span class="project-meta-label">Projektleiter</span>
                    <span class="project-meta-value"><?php
                        $managerName = Auth::userDisplayName(
                            !empty($project['manager_id']) ? (int) $project['manager_id'] : null,
                            $project['manager_first_name'] ?? null,
                            $project['manager_last_name'] ?? null,
                            false
                        );
                        echo htmlspecialchars($managerName !== '' ? $managerName : '-');
                    ?></span>
                </div>
                <div class="project-meta-item">
                    <span class="project-meta-label">Zeitraum</span>
                    <span class="project-meta-value">
                        <?php 
                        echo $project['start_date'] ? date('d.m.Y', strtotime($project['start_date'])) : '-';
                        echo ' - ';
                        echo $project['end_date'] ? date('d.m.Y', strtotime($project['end_date'])) : 'offen';
                        ?>
                    </span>
                </div>
            </div>
        </div>
        
        <!-- Tabs -->
        <div class="tabs">
            <?php if ($pfCanSection('overview')): ?>
            <a href="?id=<?php echo $projectId; ?>&tab=overview" class="tab <?php echo $activeTab === 'overview' ? 'active' : ''; ?>">Übersicht</a>
            <?php endif; ?>
            <?php if ($pfCanSection('offers')): ?>
            <a href="?id=<?php echo $projectId; ?>&tab=offers" class="tab <?php echo $activeTab === 'offers' ? 'active' : ''; ?>">Angebote (<?php echo count($offers); ?>)</a>
            <?php endif; ?>
            <?php if ($pfCanSection('orders')): ?>
            <a href="?id=<?php echo $projectId; ?>&tab=orders" class="tab <?php echo $activeTab === 'orders' ? 'active' : ''; ?>">Aufträge (<?php echo count($orders); ?>)</a>
            <?php endif; ?>
            <?php if ($pfCanSection('invoices')): ?>
            <a href="?id=<?php echo $projectId; ?>&tab=invoices" class="tab <?php echo $activeTab === 'invoices' ? 'active' : ''; ?>">Rechnungen (<?php echo count($invoices); ?>)</a>
            <?php endif; ?>
            <?php if ($pfCanSection('credit_notes')): ?>
            <a href="?id=<?php echo $projectId; ?>&tab=credits" class="tab <?php echo $activeTab === 'credits' ? 'active' : ''; ?>">Gutschriften (<?php echo count($creditNotes); ?>)</a>
            <?php endif; ?>
            <?php if ($pfCanSection('reminders')): ?>
            <a href="?id=<?php echo $projectId; ?>&tab=reminders" class="tab <?php echo $activeTab === 'reminders' ? 'active' : ''; ?>">Mahnungen (<?php echo count($reminders); ?>)</a>
            <?php endif; ?>
            <?php if ($pfCanSection('purchase_orders')): ?>
            <a href="?id=<?php echo $projectId; ?>&tab=materials" class="tab <?php echo $activeTab === 'materials' ? 'active' : ''; ?>">Material (<?php echo count($purchaseOrders); ?>)</a>
            <?php endif; ?>
            <a href="?id=<?php echo $projectId; ?>&tab=checklist" class="tab <?php echo $activeTab === 'checklist' ? 'active' : ''; ?>">Checkliste (<?php echo count($projectChecklists); ?>)</a>
            <?php if ($pfCanSection('time_tracking')): ?>
            <a href="?id=<?php echo $projectId; ?>&tab=time" class="tab <?php echo $activeTab === 'time' ? 'active' : ''; ?>">Zeiterfassung (<?php echo count($timeEntries); ?>)</a>
            <?php endif; ?>
            <?php if ($pfCanSection('expenses')): ?>
            <a href="?id=<?php echo $projectId; ?>&tab=expenses" class="tab <?php echo $activeTab === 'expenses' ? 'active' : ''; ?>">Ausgaben (<?php echo count($expenses); ?>)</a>
            <?php endif; ?>
            <?php if ($pfCanSection('costing')): ?>
            <a href="?id=<?php echo $projectId; ?>&tab=costs" class="tab <?php echo $activeTab === 'costs' ? 'active' : ''; ?>">Nachkalkulation</a>
            <?php endif; ?>
            <a href="?id=<?php echo $projectId; ?>&tab=maintenance" class="tab <?php echo $activeTab === 'maintenance' ? 'active' : ''; ?>">Wartung (<?php echo (int)$maintenanceEquipmentCount; ?>)</a>
            <?php if ($hasDryingModule): ?>
            <a href="?id=<?php echo $projectId; ?>&tab=drying" class="tab <?php echo $activeTab === 'drying' ? 'active' : ''; ?>">Trockenlegung (<?php echo (int)$dryingCaseCount; ?>)</a>
            <?php endif; ?>
            <a href="?id=<?php echo $projectId; ?>&tab=handwriting" class="tab <?php echo $activeTab === 'handwriting' ? 'active' : ''; ?>">Notizen (<?php echo (int)$handwritingNoteCount; ?>)</a>
            <?php if ($pfCanSection('project_documents')): ?>
            <a href="documents.php?project_id=<?php echo (int)$projectId; ?>" class="tab">Dokumente (<?php echo (int)$docCount; ?>)</a>
            <?php endif; ?>
        </div>
        
        <!-- Tab-Inhalte -->
        <div class="tab-content <?php echo $activeTab === 'overview' ? 'active' : ''; ?>" id="tab-overview">

            <div class="form-section">
                <h3>Projektbeschreibung</h3>
                <p><?php echo nl2br(htmlspecialchars($project['description'] ?? 'Keine Beschreibung vorhanden')); ?></p>
            </div>
            
            <div class="form-section">
                <h3>Interne Notizen (Text)</h3>
                <p><?php echo nl2br(htmlspecialchars($project['notes'] ?? 'Keine Notizen vorhanden')); ?></p>
            </div>
            
            <!-- Schnellübersicht Kosten -->
            <div class="form-section">
                <h3>Kostenübersicht</h3>
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 15px;">
                    <div class="cost-card">
                        <div class="cost-label">Budget</div>
                        <div class="cost-value"><?php echo $pfAmount($budget, 'project_budget'); ?></div>
                    </div>
                    <div class="cost-card">
                        <div class="cost-label">Ist-Kosten</div>
                        <div class="cost-value"><?php echo number_format($totalCostIst, 2, ',', '.'); ?> €</div>
                    </div>
                    <div class="cost-card">
                        <div class="cost-label">Verbleibend</div>
                        <div class="cost-value <?php echo $profitPlan >= 0 ? 'cost-positive' : 'cost-negative'; ?>">
                            <?php echo number_format($profitPlan, 2, ',', '.'); ?> €
                        </div>
                    </div>
                </div>
                
                <?php if ($budget > 0): ?>
                    <div style="margin-top: 20px;">
                        <div style="display: flex; justify-content: space-between;">
                            <span>Budgetauslastung</span>
                            <span><?php echo number_format($budgetUsed, 1, ',', '.'); ?>%</span>
                        </div>
                        <div class="progress-bar">
                            <div class="progress-fill <?php echo $budgetUsed > 90 ? 'danger' : ($budgetUsed > 75 ? 'warning' : ''); ?>" 
                                 style="width: <?php echo min($budgetUsed, 100); ?>%"></div>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <div class="overview-dash">
                <div class="ov-card">
                    <h3>Projekt &amp; Kunde</h3>
                    <dl class="ov-dl">
                        <dt>Projektname</dt>
                        <dd><?php echo htmlspecialchars($project['name'] ?? ''); ?></dd>
                        <dt>Projekt-Nr.</dt>
                        <dd><?php echo htmlspecialchars($project['project_number'] ?? ''); ?></dd>
                        <dt>Kunde</dt>
                        <dd>
                            <?php echo htmlspecialchars($customerDisplayName); ?>
                            <?php if (!empty($project['customer_id'])): ?>
                                <a class="btn btn-sm btn-secondary" href="<?php echo $navLink('../customers/view.php?id=' . (int)$project['customer_id']); ?>">Kundenakte</a>
                            <?php endif; ?>
                        </dd>
                        <?php if ($siteAddressLine !== ''): ?>
                            <dt>Adresse (Kunde / Einsatzort)</dt>
                            <dd><?php echo htmlspecialchars($siteAddressLine); ?></dd>
                        <?php endif; ?>
                        <?php if (!empty($project['email'])): ?>
                            <dt>E-Mail</dt>
                            <dd><a href="mailto:<?php echo htmlspecialchars($project['email']); ?>"><?php echo htmlspecialchars($project['email']); ?></a></dd>
                        <?php endif; ?>
                        <?php if (!empty($project['phone'])): ?>
                            <dt>Telefon</dt>
                            <dd><a href="tel:<?php echo htmlspecialchars(preg_replace('/\s+/', '', $project['phone'])); ?>"><?php echo htmlspecialchars($project['phone']); ?></a></dd>
                        <?php endif; ?>
                        <?php if (!empty($project['mobile'])): ?>
                            <dt>Mobil</dt>
                            <dd><a href="tel:<?php echo htmlspecialchars(preg_replace('/\s+/', '', $project['mobile'])); ?>"><?php echo htmlspecialchars($project['mobile']); ?></a></dd>
                        <?php endif; ?>
                        <?php if (!empty($project['vat_id'])): ?>
                            <dt>USt-IdNr.</dt>
                            <dd><?php echo htmlspecialchars($project['vat_id']); ?></dd>
                        <?php endif; ?>
                    </dl>
                </div>

                <div class="ov-card">
                    <h3>Karte &amp; Route</h3>
                    <p class="ov-muted">Adresse wird an Google Maps bzw. OpenStreetMap übergeben (neues Fenster). Sie können Start und Ziel dort frei wählen.</p>
                    <?php if ($mapsQuery !== ''): ?>
                        <p style="margin: 8px 0; font-size: 0.92rem;"><strong>Suche:</strong> <?php echo htmlspecialchars($mapsQuery); ?></p>
                        <iframe
                            class="ov-map-frame"
                            src="<?php echo htmlspecialchars($googleMapsEmbedUrl); ?>"
                            loading="lazy"
                            referrerpolicy="no-referrer-when-downgrade"
                            allowfullscreen
                            title="Projektkarte">
                        </iframe>
                    <?php endif; ?>
                    <div class="ov-actions">
                        <a class="btn btn-primary btn-sm" href="<?php echo htmlspecialchars($googleMapsDirUrl); ?>" target="_blank" rel="noopener noreferrer">Route planen (Google Maps)</a>
                        <a class="btn btn-secondary btn-sm" href="<?php echo htmlspecialchars($googleMapsPlaceUrl); ?>" target="_blank" rel="noopener noreferrer">Ort anzeigen (Google)</a>
                        <a class="btn btn-secondary btn-sm" href="<?php echo htmlspecialchars($osmSearchUrl); ?>" target="_blank" rel="noopener noreferrer">Karte (OpenStreetMap)</a>
                    </div>
                </div>

                <div class="ov-card">
                    <h3>Fälligkeiten &amp; Termine</h3>
                    <?php if (empty($dueOverviewItems)): ?>
                        <p class="ov-muted">Keine offenen Fälligkeiten (Rechnungen / Angebote) oder Projektende hinterlegt.</p>
                    <?php else: ?>
                        <table class="ov-table">
                            <thead>
                                <tr>
                                    <th>Datum</th>
                                    <th>Was</th>
                                    <th>Hinweis</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($dueOverviewItems as $di):
                                    $d = $di['date'];
                                    $cls = 'ov-due-ok';
                                    if ($d < $todayYmd) {
                                        $cls = 'ov-due-over';
                                    } elseif ($d <= date('Y-m-d', strtotime('+14 days'))) {
                                        $cls = 'ov-due-soon';
                                    }
                                    ?>
                                    <tr>
                                        <td class="<?php echo $cls; ?>"><?php echo htmlspecialchars(date('d.m.Y', strtotime($d))); ?></td>
                                        <td>
                                            <?php if ($di['kind'] === 'invoice' && !empty($di['entity_id'])): ?>
                                                <a href="<?php echo $navLink('../invoices/view.php?id=' . (int)$di['entity_id']); ?>"><?php echo htmlspecialchars($di['title']); ?></a>
                                            <?php elseif ($di['kind'] === 'offer' && !empty($di['entity_id'])): ?>
                                                <a href="<?php echo $navLink('../offers/view.php?id=' . (int)$di['entity_id']); ?>"><?php echo htmlspecialchars($di['title']); ?></a>
                                            <?php else: ?>
                                                <?php echo htmlspecialchars($di['title']); ?>
                                            <?php endif; ?>
                                        </td>
                                        <td class="ov-muted"><?php echo htmlspecialchars($di['meta']); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                    <p class="ov-muted" style="margin-top:10px;">Details: Tabs <strong>Rechnungen</strong>, <strong>Angebote</strong>.</p>
                </div>

                <div class="ov-card">
                    <h3>Aufgaben <?php if (!empty($overviewTasksOpen)): ?><span class="ov-muted">(<?php echo count($overviewTasksOpen); ?> offen)</span><?php endif; ?></h3>
                    <?php if (empty($overviewTasksOpen)): ?>
                        <p class="ov-muted">Keine offenen Aufgaben.</p>
                    <?php else: ?>
                        <table class="ov-table">
                            <thead>
                                <tr>
                                    <th>Aufgabe</th>
                                    <th>Status</th>
                                    <th>Zugewiesen</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($overviewTasksOpen as $tk): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($tk['name'] ?? ''); ?></td>
                                        <td><?php echo htmlspecialchars($taskStatusLabels[$tk['status'] ?? ''] ?? ($tk['status'] ?? '-')); ?></td>
                                        <td class="ov-muted"><?php echo htmlspecialchars(trim(($tk['first_name'] ?? '') . ' ' . ($tk['last_name'] ?? ''))); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                </div>

                <div class="ov-card">
                    <h3>Zeiterfassung</h3>
                    <div class="ov-stat-row">
                        <span>Gesamt (alle Einträge)</span>
                        <strong><?php echo number_format($overviewTimeTotalMin / 60, 1, ',', '.'); ?> h</strong>
                    </div>
                    <div class="ov-stat-row">
                        <span>abrechenbar</span>
                        <strong><?php echo number_format($overviewTimeBillableMin / 60, 1, ',', '.'); ?> h</strong>
                    </div>
                    <p class="ov-muted" style="margin:10px 0 6px;">Letzte Einträge</p>
                    <?php if (empty($overviewTimeRecent)): ?>
                        <p class="ov-muted">Noch keine Zeiten erfasst.</p>
                    <?php else: ?>
                        <table class="ov-table">
                            <thead>
                                <tr>
                                    <th>Datum</th>
                                    <th>Dauer</th>
                                    <th>Wer</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($overviewTimeRecent as $te): ?>
                                    <tr>
                                        <td><?php echo !empty($te['start_time']) ? date('d.m.Y H:i', strtotime($te['start_time'])) : '-'; ?></td>
                                        <td><?php echo (int)($te['duration_minutes'] ?? 0); ?> min</td>
                                        <td class="ov-muted"><?php echo htmlspecialchars(trim(($te['first_name'] ?? '') . ' ' . ($te['last_name'] ?? ''))); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                    <div class="ov-actions">
                        <a class="btn btn-primary btn-sm" href="time_entry.php?project_id=<?php echo (int)$projectId; ?>">+ Zeit erfassen</a>
                        <a class="btn btn-secondary btn-sm" href="?id=<?php echo (int)$projectId; ?>&tab=time">Alle Zeiten</a>
                    </div>
                </div>

                <div class="ov-card">
                    <h3>Ausgaben</h3>
                    <div class="ov-stat-row">
                        <span>Summe (alle Status)</span>
                        <strong><?php echo number_format($overviewExpenseTotal, 2, ',', '.'); ?> €</strong>
                    </div>
                    <?php if (empty($overviewExpenseRecent)): ?>
                        <p class="ov-muted" style="margin-top:8px;">Keine Ausgaben für dieses Projekt.</p>
                    <?php else: ?>
                        <table class="ov-table" style="margin-top:8px;">
                            <thead>
                                <tr>
                                    <th>Datum</th>
                                    <th>Betrag</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($overviewExpenseRecent as $ex): ?>
                                    <tr>
                                        <td><?php echo !empty($ex['expense_date']) ? date('d.m.Y', strtotime($ex['expense_date'])) : '-'; ?></td>
                                        <td><?php echo number_format(floatval($ex['total_amount'] ?? 0), 2, ',', '.'); ?> €</td>
                                        <td class="ov-muted"><?php echo htmlspecialchars($expenseStatusLabels[$ex['status'] ?? ''] ?? ($ex['status'] ?? '-')); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                    <div class="ov-actions">
                        <a class="btn btn-secondary btn-sm" href="?id=<?php echo (int)$projectId; ?>&tab=expenses">Alle Ausgaben</a>
                        <a class="btn btn-primary btn-sm" href="../expenses/mobile.php?project_id=<?php echo (int)$projectId; ?>">+ Ausgabe</a>
                    </div>
                </div>
            </div>

        </div>
        
        <!-- Tab Angebote -->
        <div class="tab-content <?php echo $activeTab === 'offers' ? 'active' : ''; ?>" id="tab-offers">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
                <h3>Angebote</h3>
                <a href="<?php echo $navLink('../offers/form.php?project_id=' . (int)$projectId . '&customer_id=' . (int)$project['customer_id']); ?>" class="btn btn-primary">+ Neues Angebot</a>
            </div>
            <div class="document-grid">
                <?php foreach ($offers as $doc): ?>
                    <div class="document-card">
                        <div style="display: flex; justify-content: space-between;">
                            <div class="document-type">Angebot</div>
                            <div>
                                <a href="<?php echo $navLink('../offers/view.php?id=' . (int)$doc['id']); ?>" class="<?php echo ui_action_btn_class('view'); ?>" ><?php echo ui_action_btn('view'); ?></a>
                                <?php if (in_array($doc['status'], ['draft', 'sent'])): ?>
                                    <a href="<?php echo $navLink('../offers/form.php?id=' . (int)$doc['id'] . '&project_id=' . (int)$projectId . '&customer_id=' . (int)$project['customer_id']); ?>" class="<?php echo ui_action_btn_class('edit'); ?>" ><?php echo ui_action_btn('edit'); ?></a>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="document-number"><?php echo htmlspecialchars($doc['offer_number']); ?></div>
                        <div class="document-amount"><?php echo $pfAmount($doc['total_amount'], 'offer'); ?></div>
                        <div style="margin-top: 10px;">
                            <span class="badge badge-<?php echo $doc['status'] === 'accepted' ? 'success' : ($doc['status'] === 'rejected' ? 'danger' : 'info'); ?>">
                                <?php echo $doc['status']; ?>
                            </span>
                        </div>
                    </div>
                <?php endforeach; ?>
                <?php if(empty($offers)): ?><p>Keine Angebote vorhanden.</p><?php endif; ?>
            </div>
        </div>

        <!-- Tab Aufträge -->
        <div class="tab-content <?php echo $activeTab === 'orders' ? 'active' : ''; ?>" id="tab-orders">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
                <h3>Aufträge</h3>
                <a href="<?php echo $navLink('../orders/form.php?project_id=' . (int)$projectId . '&customer_id=' . (int)$project['customer_id']); ?>" class="btn btn-primary">+ Neuer Auftrag</a>
            </div>
            <div class="document-grid">
                <?php foreach ($orders as $doc): ?>
                    <div class="document-card">
                        <div style="display: flex; justify-content: space-between;">
                            <div class="document-type">Auftrag</div>
                            <div>
                                <a href="<?php echo $navLink('../orders/view.php?id=' . (int)$doc['id']); ?>" class="<?php echo ui_action_btn_class('view'); ?>" ><?php echo ui_action_btn('view'); ?></a>
                                <?php if (in_array($doc['status'], ['draft', 'confirmed'])): ?>
                                    <a href="<?php echo $navLink('../orders/form.php?id=' . (int)$doc['id'] . '&project_id=' . (int)$projectId . '&customer_id=' . (int)$project['customer_id']); ?>" class="<?php echo ui_action_btn_class('edit'); ?>" ><?php echo ui_action_btn('edit'); ?></a>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="document-number"><?php echo htmlspecialchars($doc['order_number']); ?></div>
                        <div class="document-amount"><?php echo $pfAmount($doc['total_amount'], 'order'); ?></div>
                        <div style="margin-top: 10px;">
                            <span class="badge badge-<?php echo $doc['status'] === 'completed' ? 'success' : 'primary'; ?>">
                                <?php echo $doc['status']; ?>
                            </span>
                        </div>
                    </div>
                <?php endforeach; ?>
                <?php if(empty($orders)): ?><p>Keine Aufträge vorhanden.</p><?php endif; ?>
            </div>
        </div>

        <!-- Tab Rechnungen -->
        <div class="tab-content <?php echo $activeTab === 'invoices' ? 'active' : ''; ?>" id="tab-invoices">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
                <h3>Rechnungen</h3>
                <a href="<?php echo $navLink('../invoices/form.php?project_id=' . (int)$projectId . '&customer_id=' . (int)$project['customer_id']); ?>" class="btn btn-primary">+ Neue Rechnung</a>
            </div>
            <div class="document-grid">
                <?php foreach ($invoices as $doc): ?>
                    <div class="document-card">
                        <div style="display: flex; justify-content: space-between;">
                            <div class="document-type"><?php
                            $invType = (string) ($doc['invoice_type'] ?? 'standard');
                            echo $invType === 'partial' ? 'Teilrechnung' : ($invType === 'final' ? 'Schlussrechnung' : ($invType === 'down_payment' ? 'Anzahlung' : 'Rechnung'));
                        ?></div>
                            <div>
                                <a href="<?php echo $navLink('../invoices/view.php?id=' . (int)$doc['id']); ?>" class="<?php echo ui_action_btn_class('view'); ?>" ><?php echo ui_action_btn('view'); ?></a>
                                <?php if (in_array($doc['status'], ['draft', 'sent'])): ?>
                                    <a href="<?php echo $navLink('../invoices/form.php?id=' . (int)$doc['id'] . '&project_id=' . (int)$projectId . '&customer_id=' . (int)$project['customer_id']); ?>" class="<?php echo ui_action_btn_class('edit'); ?>" ><?php echo ui_action_btn('edit'); ?></a>
                                <?php endif; ?>
                                <?php if ($doc['status'] !== 'paid' && $doc['status'] !== 'cancelled'): ?>
                                    <a href="<?php echo $navLink('../invoices/payment.php?id=' . (int)$doc['id']); ?>" class="<?php echo ui_action_btn_class('payment'); ?>" ><?php echo ui_action_btn('payment'); ?></a>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="document-number"><?php echo htmlspecialchars($doc['invoice_number']); ?></div>
                        <div class="document-amount"><?php echo $pfAmount($doc['total_amount'], 'invoice'); ?></div>
                        <div style="margin-top: 10px;">
                            <span class="badge badge-<?php echo $doc['status'] === 'paid' ? 'success' : ($doc['status'] === 'overdue' ? 'danger' : 'warning'); ?>">
                                <?php echo $doc['status']; ?>
                            </span>
                        </div>
                    </div>
                <?php endforeach; ?>
                <?php if(empty($invoices)): ?><p>Keine Rechnungen vorhanden.</p><?php endif; ?>
            </div>
        </div>

        <!-- Tab Gutschriften -->
        <div class="tab-content <?php echo $activeTab === 'credits' ? 'active' : ''; ?>" id="tab-credits">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
                <h3>Gutschriften</h3>
                <a href="../invoices/credit_notes.php" class="btn btn-secondary">Alle Gutschriften</a>
            </div>
            <div class="document-grid">
                <?php foreach ($creditNotes as $doc): ?>
                    <div class="document-card">
                        <div style="display: flex; justify-content: space-between;">
                            <div class="document-type">Gutschrift</div>
                            <div>
                                <a href="<?php echo $navLink('../invoices/credit_note_view.php?id=' . (int)$doc['id']); ?>" class="<?php echo ui_action_btn_class('view'); ?>" ><?php echo ui_action_btn('view'); ?></a>
                            </div>
                        </div>
                        <div class="document-number"><?php echo htmlspecialchars($doc['credit_note_number']); ?></div>
                        <div class="document-amount"><?php echo number_format($doc['total_amount'], 2, ',', '.'); ?> €</div>
                        <div style="margin-top: 10px;">
                            <span class="badge badge-<?php echo $doc['status'] === 'refunded' ? 'success' : 'warning'; ?>">
                                <?php echo htmlspecialchars($doc['status']); ?>
                            </span>
                        </div>
                    </div>
                <?php endforeach; ?>
                <?php if (empty($creditNotes)): ?><p>Keine Gutschriften vorhanden.</p><?php endif; ?>
            </div>
        </div>

        <!-- Tab Mahnungen -->
        <div class="tab-content <?php echo $activeTab === 'reminders' ? 'active' : ''; ?>" id="tab-reminders">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
                <h3>Mahnungen</h3>
                <a href="../reminders/index.php" class="btn btn-secondary">Zu Mahnungen</a>
            </div>
            <div class="document-grid">
                <?php foreach ($reminders as $doc): ?>
                    <div class="document-card">
                        <div style="display: flex; justify-content: space-between;">
                            <div class="document-type">Mahnung / Stufe <?php echo $doc['reminder_level']; ?></div>
                            <div>
                                <a href="<?php echo $navLink('../reminders/view.php?id=' . (int)$doc['id']); ?>" class="<?php echo ui_action_btn_class('view'); ?>" ><?php echo ui_action_btn('view'); ?></a>
                            </div>
                        </div>
                        <div class="document-number"><?php echo htmlspecialchars($doc['invoice_number']); ?></div>
                        <div class="document-amount">Re: <?php echo number_format($doc['invoice_amount'], 2, ',', '.'); ?> €</div>
                        <div style="margin-top: 10px; font-size: 0.9em;">
                            Spesen: <?php echo number_format($doc['reminder_fee'] + $doc['interest_amount'], 2, ',', '.'); ?> €<br>
                            <?php echo date('d.m.Y', strtotime($doc['created_at'])); ?>
                        </div>
                    </div>
                <?php endforeach; ?>
                <?php if(empty($reminders)): ?><p>Keine Mahnungen für dieses Projekt vorhanden.</p><?php endif; ?>
            </div>
        </div>

        
        <div class="tab-content <?php echo $activeTab === 'materials' ? 'active' : ''; ?>" id="tab-materials">
            <h3>Materialbestellungen</h3>
            <?php if (empty($purchaseOrders)): ?>
                <p>Keine Materialbestellungen vorhanden.</p>
            <?php else: ?>
                <div class="data-table-container">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Bestellnr.</th>
                                <th>Lieferant</th>
                                <th>Datum</th>
                                <th>Betrag</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($purchaseOrders as $order): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($order['order_number']); ?></td>
                                    <td><?php echo htmlspecialchars($order['supplier_name']); ?></td>
                                    <td><?php echo $order['order_date'] ? date('d.m.Y', strtotime($order['order_date'])) : '-'; ?></td>
                                    <td><?php echo number_format($order['total_amount'], 2, ',', '.'); ?> €</td>
                                    <td><span class="badge badge-secondary"><?php echo $order['status']; ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
            
            <div style="margin-top: 20px;">
                <a href="../purchase_orders/form.php?project_id=<?php echo $projectId; ?>" class="btn btn-primary">+ Neue Bestellung</a>
                <a href="<?php echo htmlspecialchars($materialSuggestionUrl); ?>" class="btn btn-secondary">Material-Vorschlag aus Auftrag</a>
            </div>

            <?php if ($deliveryNotes !== [] || $issueSlips !== []): ?>
            <h3 style="margin-top: 28px;">Lieferscheine &amp; Ausfolgescheine</h3>
            <div class="document-grid">
                <?php foreach ($deliveryNotes as $doc): ?>
                    <div class="document-card">
                        <div class="document-type">Lieferschein</div>
                        <div class="document-number"><?php echo htmlspecialchars((string) $doc['delivery_note_number']); ?></div>
                        <div class="document-amount"><?php echo number_format((float) $doc['total_amount'], 2, ',', '.'); ?> €</div>
                        <div style="margin-top: 10px;">
                            <span class="badge badge-secondary"><?php echo htmlspecialchars((string) $doc['status']); ?></span>
                        </div>
                        <div style="margin-top: 8px;">
                            <a href="<?php echo $navLink('../delivery_notes/view.php?id=' . (int) $doc['id']); ?>" class="<?php echo ui_action_btn_class('view'); ?>"><?php echo ui_action_btn('view'); ?></a>
                        </div>
                    </div>
                <?php endforeach; ?>
                <?php foreach ($issueSlips as $doc): ?>
                    <div class="document-card">
                        <div class="document-type">Ausfolgeschein</div>
                        <div class="document-number"><?php echo htmlspecialchars((string) $doc['issue_slip_number']); ?></div>
                        <div style="margin-top: 10px;">
                            <span class="badge badge-secondary"><?php echo htmlspecialchars((string) $doc['status']); ?></span>
                        </div>
                        <div style="margin-top: 8px;">
                            <a href="<?php echo $navLink('../issue_slips/view.php?id=' . (int) $doc['id']); ?>" class="<?php echo ui_action_btn_class('view'); ?>"><?php echo ui_action_btn('view'); ?></a>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>

        <div class="tab-content <?php echo $activeTab === 'checklist' ? 'active' : ''; ?>" id="tab-checklist">
            <h3>Projekt-Checkliste</h3>
            <?php if (!empty($_GET['success'])): ?><div class="alert alert-success"><?php echo htmlspecialchars((string) $_GET['success']); ?></div><?php endif; ?>
            <?php if (!empty($checklistError)): ?><div class="alert alert-error"><?php echo htmlspecialchars($checklistError); ?></div><?php endif; ?>

            <div class="form-section">
                <h3>Checklistenpunkte</h3>
                <p>Jeder Punkt wird als Vorlage gespeichert und kann in späteren Projekten wieder verwendet werden.</p>
                <div class="filter-bar">
                    <form method="post">
                        <input type="hidden" name="action" value="save_checklist_template">
                        <?php if ($editingChecklistTemplate): ?>
                            <input type="hidden" name="template_id" value="<?php echo (int) $editingChecklistTemplate['id']; ?>">
                        <?php endif; ?>
                        <div class="filter-group">
                            <input type="text" name="title" id="checklist-template-title" required maxlength="255" placeholder="Bezeichnung des Punkts" value="<?php echo htmlspecialchars((string) ($editingChecklistTemplate['title'] ?? '')); ?>">
                        </div>
                        <button type="submit" class="btn btn-primary"><?php echo $editingChecklistTemplate ? 'Speichern' : 'Punkt anlegen'; ?></button>
                        <?php if ($editingChecklistTemplate): ?>
                            <a href="?id=<?php echo (int) $projectId; ?>&amp;tab=checklist" class="btn btn-secondary">Abbrechen</a>
                        <?php endif; ?>
                    </form>
                </div>
                <?php if ($checklistTemplates === []): ?>
                    <p>Noch keine Checklistenpunkte. Legen Sie oben einen Punkt an.</p>
                <?php else: ?>
                    <div class="data-table-container">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Punkt</th>
                                    <th>Aktionen</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($checklistTemplates as $checklistTemplateRow): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars((string) $checklistTemplateRow['title']); ?></td>
                                        <td class="actions">
                                            <a href="?id=<?php echo (int) $projectId; ?>&amp;tab=checklist&amp;edit_template=<?php echo (int) $checklistTemplateRow['id']; ?>" class="<?php echo ui_action_btn_class('edit'); ?>"><?php echo ui_action_btn('edit'); ?></a>
                                            <form method="post" style="display:inline;" onsubmit="return confirm('Checklistenpunkt aus den Vorlagen löschen? Punkte, die bereits an Projekten hängen, bleiben erhalten.');">
                                                <input type="hidden" name="action" value="delete_checklist_template">
                                                <input type="hidden" name="template_id" value="<?php echo (int) $checklistTemplateRow['id']; ?>">
                                                <button type="submit" class="<?php echo ui_action_btn_class('delete'); ?>"><?php echo ui_action_btn('delete'); ?></button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>

            <div class="form-section">
                <h3>Am Projekt verwenden</h3>
                <?php if ($activeChecklistTemplates === []): ?>
                    <p>Sobald Checklistenpunkte angelegt sind, können sie hier für dieses Projekt übernommen werden.</p>
                <?php else: ?>
                    <form method="post">
                        <input type="hidden" name="action" value="create_checklist">
                        <div style="display:grid;gap:8px;margin-bottom:12px;">
                            <?php foreach ($activeChecklistTemplates as $checklistTemplateRow): ?>
                                <label style="display:flex;align-items:center;gap:8px;">
                                    <input type="checkbox" name="template_ids[]" value="<?php echo (int) $checklistTemplateRow['id']; ?>">
                                    <?php echo htmlspecialchars((string) $checklistTemplateRow['title']); ?>
                                </label>
                            <?php endforeach; ?>
                            <label style="display:flex;align-items:center;gap:8px;font-weight:600;">
                                <input type="checkbox" name="use_all_active" value="1">
                                Alle aktiven Punkte übernehmen
                            </label>
                        </div>
                        <button type="submit" class="btn btn-primary">+ Checkliste erstellen</button>
                    </form>
                <?php endif; ?>
            </div>

            <?php if ($projectChecklists): ?>
                <div style="margin-bottom:1rem;">
                    <?php foreach ($projectChecklists as $run): ?>
                        <a href="?id=<?php echo $projectId; ?>&tab=checklist&run_id=<?php echo (int) $run['id']; ?>" class="btn btn-sm <?php echo $activeChecklistRunId === (int) $run['id'] ? 'btn-primary' : 'btn-secondary'; ?>">
                            <?php echo htmlspecialchars((string) $run['title']); ?> (<?php echo ($run['status'] ?? '') === 'done' ? 'fertig' : 'offen'; ?>)
                        </a>
                    <?php endforeach; ?>
                </div>
                <?php if ($checklistItemsByRun): ?>
                <ul style="list-style:none;padding:0;margin:0;">
                    <?php foreach ($checklistItemsByRun as $item): ?>
                        <li style="padding:.5rem 0;border-bottom:1px solid #eee;">
                            <form method="post" style="display:flex;align-items:center;gap:10px;">
                                <input type="hidden" name="action" value="toggle_checklist_item">
                                <input type="hidden" name="item_id" value="<?php echo (int) $item['id']; ?>">
                                <input type="hidden" name="is_done" value="<?php echo empty($item['is_done']) ? '1' : '0'; ?>">
                                <input type="checkbox" <?php echo !empty($item['is_done']) ? 'checked' : ''; ?> onchange="this.form.submit()">
                                <span <?php echo !empty($item['is_done']) ? 'style="opacity:.6;text-decoration:line-through;"' : ''; ?>>
                                    <?php echo htmlspecialchars((string) $item['title']); ?>
                                </span>
                            </form>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <?php endif; ?>
            <?php else: ?>
                <p>Noch keine Checkliste für dieses Projekt.</p>
            <?php endif; ?>
        </div>
        
        <div class="tab-content <?php echo $activeTab === 'time' ? 'active' : ''; ?>" id="tab-time">
            <h3>Zeiterfassung</h3>
            
            <?php
            $totalMinutes = 0;
            foreach ($timeEntries as $entry) {
                $totalMinutes += $entry['duration_minutes'] ?? 0;
            }
            $totalHours = floor($totalMinutes / 60);
            $remainingMinutes = $totalMinutes % 60;
            ?>
            
            <div class="time-summary">
                <div class="time-stat">
                    <div class="time-stat-value"><?php echo $totalHours; ?>h <?php echo $remainingMinutes; ?>m</div>
                    <div class="time-stat-label">Gesamtstunden</div>
                </div>
                <div class="time-stat">
                    <div class="time-stat-value"><?php echo number_format($costs['time_costs'], 2, ',', '.'); ?> €</div>
                    <div class="time-stat-label">Personalkosten</div>
                </div>
                <div class="time-stat">
                    <div class="time-stat-value"><?php echo count($timeEntries); ?></div>
                    <div class="time-stat-label">Zeiteinträge</div>
                </div>
            </div>
            
            <p style="margin-bottom:15px;">
                <a href="time_entry.php?project_id=<?php echo (int)$projectId; ?>" class="btn btn-primary">+ Zeit erfassen</a>
            </p>

            <?php if (empty($timeEntries)): ?>
                <p>Keine Zeiteinträge vorhanden.</p>
            <?php else: ?>
                <div class="data-table-container">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Datum</th>
                                <th>Mitarbeiter</th>
                                <th>Beschreibung</th>
                                <th>Dauer</th>
                                <th>Stundensatz</th>
                                <th>Betrag</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($timeEntries as $entry): 
                                $hours = floor($entry['duration_minutes'] / 60);
                                $mins = $entry['duration_minutes'] % 60;
                                $amount = ($entry['duration_minutes'] / 60) * $entry['hourly_rate'];
                            ?>
                                <tr>
                                    <td><?php echo date('d.m.Y', strtotime($entry['start_time'])); ?></td>
                                    <td><?php echo htmlspecialchars($entry['first_name'] . ' ' . $entry['last_name']); ?></td>
                                    <td><?php echo htmlspecialchars($entry['description'] ?? '-'); ?></td>
                                    <td><?php echo $hours; ?>h <?php echo $mins; ?>m</td>
                                    <td><?php echo number_format($entry['hourly_rate'], 2, ',', '.'); ?> €</td>
                                    <td><?php echo number_format($amount, 2, ',', '.'); ?> €</td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
        
        <div class="tab-content <?php echo $activeTab === 'expenses' ? 'active' : ''; ?>" id="tab-expenses">
            <h3>Projektausgaben</h3>
            
            <?php
            $totalExpenses = 0;
            foreach ($expenses as $exp) {
                $totalExpenses += $exp['total_amount'];
            }
            ?>
            
            <div class="cost-card" style="margin-bottom: 20px;">
                <div class="cost-label">Gesamtausgaben</div>
                <div class="cost-value"><?php echo number_format($totalExpenses, 2, ',', '.'); ?> €</div>
            </div>
            
            <?php if (empty($expenses)): ?>
                <p>Keine Ausgaben vorhanden.</p>
            <?php else: ?>
                <div class="data-table-container">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Datum</th>
                                <th>Kategorie</th>
                                <th>Beschreibung</th>
                                <th>Betrag</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($expenses as $exp): ?>
                                <tr>
                                    <td><?php echo $exp['expense_date'] ? date('d.m.Y', strtotime($exp['expense_date'])) : '-'; ?></td>
                                    <td><?php echo htmlspecialchars($exp['category']); ?></td>
                                    <td><?php echo htmlspecialchars($exp['description']); ?></td>
                                    <td><?php echo number_format($exp['total_amount'], 2, ',', '.'); ?> €</td>
                                    <td><span class="badge badge-<?php echo $exp['status'] === 'approved' ? 'success' : ($exp['status'] === 'rejected' ? 'danger' : 'warning'); ?>"><?php echo $exp['status']; ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
            
            <div style="margin-top: 20px;">
                <a href="../expenses/mobile.php?project_id=<?php echo $projectId; ?>" class="btn btn-primary">+ Ausgabe erfassen</a>
            </div>
        </div>
        
        <div class="tab-content <?php echo $activeTab === 'costs' ? 'active' : ''; ?>" id="tab-costs">
            <h3>Nachkalkulation</h3>
            
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 20px; margin-bottom: 30px;">
                <div class="cost-card">
                    <div class="cost-label">Budget (Plan)</div>
                    <div class="cost-value"><?php echo number_format($budget, 2, ',', '.'); ?> €</div>
                </div>
                
                <div class="cost-card">
                    <div class="cost-label">Einnahmen (Kundenrechnungen, verbucht)</div>
                    <div class="cost-value cost-positive"><?php echo number_format($revenueCustomer, 2, ',', '.'); ?> €</div>
                </div>

                <div class="cost-card">
                    <div class="cost-label">Materialkosten (Bestellungen / Tab Material)</div>
                    <div class="cost-value"><?php echo number_format($costs['material'], 2, ',', '.'); ?> €</div>
                </div>
                
                <div class="cost-card">
                    <div class="cost-label">Personalkosten</div>
                    <div class="cost-value"><?php echo number_format($costs['time_costs'], 2, ',', '.'); ?> €</div>
                </div>
                
                <div class="cost-card">
                    <div class="cost-label">Sonstige Ausgaben</div>
                    <div class="cost-value"><?php echo number_format($costs['expenses'], 2, ',', '.'); ?> €</div>
                </div>
                
                <div class="cost-card">
                    <div class="cost-label">Gesamtkosten (Ist)</div>
                    <div class="cost-value"><?php echo number_format($totalCostIst, 2, ',', '.'); ?> €</div>
                </div>
                
                <div class="cost-card" style="background: <?php echo $deckungsbeitrag >= 0 ? '#d4edda' : '#f8d7da'; ?>;">
                    <div class="cost-label">Deckungsbeitrag (Einnahmen − Kosten)</div>
                    <div class="cost-value <?php echo $deckungsbeitrag >= 0 ? 'cost-positive' : 'cost-negative'; ?>">
                        <?php echo number_format($deckungsbeitrag, 2, ',', '.'); ?> €
                    </div>
                </div>

                <div class="cost-card" style="background: #e7f1ff;">
                    <div class="cost-label">Abweichung Plan-Budget</div>
                    <div class="cost-value <?php echo $profitPlan >= 0 ? 'cost-positive' : 'cost-negative'; ?>">
                        <?php echo number_format($profitPlan, 2, ',', '.'); ?> €
                    </div>
                </div>
            </div>
            
            <?php if ($budget > 0): ?>
                <div class="form-section">
                    <h4>Budgetauslastung</h4>
                    <div style="display: flex; justify-content: space-between; margin-bottom: 10px;">
                        <span>Auslastung</span>
                        <span><?php echo number_format($budgetUsed, 1, ',', '.'); ?>%</span>
                    </div>
                    <div class="progress-bar">
                        <div class="progress-fill <?php echo $budgetUsed > 90 ? 'danger' : ($budgetUsed > 75 ? 'warning' : ''); ?>" 
                             style="width: <?php echo min($budgetUsed, 100); ?>%"></div>
                    </div>
                    
                    <div style="margin-top: 20px; display: grid; grid-template-columns: repeat(3, 1fr); gap: 15px; text-align: center;">
                        <div>
                            <div style="font-size: 2em; color: #28a745;">●</div>
                            <small>&lt; 75%</small>
                        </div>
                        <div>
                            <div style="font-size: 2em; color: #ffc107;">●</div>
                            <small>75-90%</small>
                        </div>
                        <div>
                            <div style="font-size: 2em; color: #dc3545;">●</div>
                            <small>&gt; 90%</small>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        </div>

        <div class="tab-content <?php echo $activeTab === 'maintenance' ? 'active' : ''; ?>" id="tab-maintenance">
            <h3>Wartung (Anlagen des Projektkunden)</h3>
            <?php if (!$hasMaintenanceEquipment): ?>
                <p class="alert alert-warning">Das Wartungsmodul ist nicht verfügbar oder die Tabelle <code>equipment</code> fehlt. Bitte Datenbank aktualisieren (mindestens Version 2.8.0).</p>
            <?php elseif (empty($project['customer_id'])): ?>
                <p class="alert alert-warning">Diesem Projekt ist kein Kunde zugeordnet. Anlagen werden im Wartungsmodul immer dem Kunden zugeordnet.</p>
            <?php else: ?>
                <?php if (!$maintenanceProjectColumn): ?>
                    <p class="alert alert-info" style="margin-bottom:16px;">Optional: Nach Datenbank-Update auf Version 2.9.0 können neue Anlagen zusätzlich direkt diesem Projekt zugeordnet werden.</p>
                <?php endif; ?>
                <p class="text-muted" style="margin-bottom:16px;">Es werden alle Anlagen des Kunden <strong><?php echo htmlspecialchars($customerDisplayName); ?></strong> aus dem Wartungsmodul angezeigt (unabhängig davon, ob eine Projekt-Zuordnung gesetzt ist).</p>
                <p style="margin-bottom:16px;">
                    <?php if ($maintenanceProjectColumn): ?>
                        <a class="btn btn-primary" href="../maintenance/equipment_form.php?project_id=<?php echo (int)$projectId; ?>&amp;customer_id=<?php echo (int)$project['customer_id']; ?>">+ Anlage zu diesem Projekt</a>
                    <?php else: ?>
                        <a class="btn btn-primary" href="../maintenance/equipment_form.php?customer_id=<?php echo (int)$project['customer_id']; ?>">+ Anlage für diesen Kunden</a>
                    <?php endif; ?>
                    <a class="btn btn-secondary" href="../maintenance/equipment.php?customer_id=<?php echo (int)$project['customer_id']; ?>">Alle Anlagen im Modul</a>
                    <a class="btn btn-secondary" href="../maintenance/reminders.php?customer_id=<?php echo (int)$project['customer_id']; ?>">Kunden-Erinnerungen</a>
                </p>
                <?php if (empty($maintenanceEquipment)): ?>
                    <p>Für diesen Kunden ist noch keine Anlage im Wartungsmodul erfasst.</p>
                <?php else: ?>
                    <div class="data-table-container">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Bezeichnung</th>
                                    <th>Typ</th>
                                    <th>Installiert</th>
                                    <th>Nächste Wartung</th>
                                    <th>Status</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($maintenanceEquipment as $me):
                                    $dUntil = $me['days_until_maintenance'];
                                    $overM = $dUntil !== null && (int)$dUntil < 0;
                                ?>
                                <tr>
                                    <td><strong><?php echo htmlspecialchars($me['name']); ?></strong><br><small class="text-muted"><?php echo htmlspecialchars($me['model'] ?? ''); ?></small></td>
                                    <td><?php echo htmlspecialchars($me['device_type']); ?></td>
                                    <td><?php echo !empty($me['installation_date']) ? date('d.m.Y', strtotime($me['installation_date'])) : '–'; ?></td>
                                    <td>
                                        <?php if (!empty($me['next_maintenance_date'])): ?>
                                            <?php if ($overM): ?>
                                                <span class="summary-chip-red"><?php echo date('d.m.Y', strtotime($me['next_maintenance_date'])); ?></span>
                                            <?php elseif ((int)$dUntil <= 14): ?>
                                                <span class="summary-chip-yellow"><?php echo date('d.m.Y', strtotime($me['next_maintenance_date'])); ?></span>
                                            <?php else: ?>
                                                <span class="summary-chip-green"><?php echo date('d.m.Y', strtotime($me['next_maintenance_date'])); ?></span>
                                            <?php endif; ?>
                                        <?php else: ?>–<?php endif; ?>
                                    </td>
                                    <td><span class="status-badge"><?php echo htmlspecialchars($me['status']); ?></span></td>
                                    <td class="actions">
                                        <a class="btn btn-sm btn-secondary" href="../maintenance/equipment_form.php?id=<?php echo (int)$me['id']; ?>">Bearbeiten</a>
                                        <a class="btn btn-sm btn-secondary" href="../maintenance/reminders.php?equipment_id=<?php echo (int)$me['id']; ?>">Erinnerungen</a>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>

        <div class="tab-content <?php echo $activeTab === 'drying' ? 'active' : ''; ?>" id="tab-drying">
            <h3>Trockenlegung</h3>
            <?php if (!$hasDryingModule): ?>
                <p class="alert alert-warning">Das Trockenlegungsmodul ist noch nicht verfügbar. Bitte Datenbank aktualisieren (Version 2.87.0).</p>
            <?php else: ?>
                <p class="text-muted" style="margin-bottom:16px;">Geräte-Einsätze, Messungen und Versicherungsberichte zu diesem Projekt.</p>
                <p style="margin-bottom:16px;">
                    <a class="btn btn-primary" href="../trockenlegung/case_form.php?project_id=<?php echo (int)$projectId; ?>&amp;customer_id=<?php echo (int)($project['customer_id'] ?? 0); ?>">+ Einsatz zu diesem Projekt</a>
                    <a class="btn btn-secondary" href="../trockenlegung/cases.php?project_id=<?php echo (int)$projectId; ?>">Alle Einsätze im Modul</a>
                </p>
                <?php if ($dryingCases === []): ?>
                    <p>Für dieses Projekt ist noch kein Trocknungseinsatz erfasst.</p>
                <?php else: ?>
                    <div class="data-table-container">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Nummer</th>
                                    <th>Titel</th>
                                    <th>Versicherung</th>
                                    <th>Geräte</th>
                                    <th>Status</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($dryingCases as $dc): ?>
                                <tr>
                                    <td><strong><?php echo htmlspecialchars((string) $dc['case_number']); ?></strong></td>
                                    <td><?php echo htmlspecialchars((string) $dc['title']); ?></td>
                                    <td><?php echo htmlspecialchars((string) ($dc['insurance_claim_number'] ?: ($dc['insurance_company'] ?? '–'))); ?></td>
                                    <td><?php echo (int) $dc['device_count']; ?></td>
                                    <td><?php echo htmlspecialchars(TrockenlegungService::CASE_STATUSES[$dc['status']] ?? $dc['status']); ?></td>
                                    <td class="actions">
                                        <a class="btn btn-sm btn-secondary" href="../trockenlegung/case_view.php?id=<?php echo (int) $dc['id']; ?>">Öffnen</a>
                                        <a class="btn btn-sm btn-secondary" href="../trockenlegung/insurance_pdf.php?id=<?php echo (int) $dc['id']; ?>" target="_blank">Bericht</a>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>

        <!-- Tab Handschriftliche Notizen -->
        <div class="tab-content <?php echo $activeTab === 'handwriting' ? 'active' : ''; ?>" id="tab-handwriting">
            <h3>Handschriftliche Notizen</h3>
            <p style="color:#666; margin-bottom:14px;">Zeichnen Sie Notizen mit Stift oder Radierer; optional Formen (Rechteck, Ellipse, Linie) und Texterkennung (OCR). Speichern legt die Notiz im Projekt ab; als PDF exportieren Sie die aktuelle Zeichenfläche (mit erkanntem Text als zweiter Seite, falls vorhanden).</p>
            <?php if (!db()->tableExists('project_handwriting_notes')): ?>
                <p class="alert alert-warning">Die Datenbank ist noch nicht auf Version 2.2.0 aktualisiert. Bitte <a href="../../update_database.php">Update ausführen</a>, um Notizen speichern zu können.</p>
            <?php else: ?>
            <div id="hw-fullscreen-area" class="hw-fs-area">
                <div class="hw-toolbar-row" style="justify-content: space-between;">
                    <div style="display:flex;flex-wrap:wrap;gap:10px;align-items:center;">
                        <button type="button" class="btn btn-primary" id="hw-btn-fullscreen">Vollbild</button>
                        <button type="button" class="btn btn-secondary" id="hw-btn-exit-fullscreen" style="display:none;">Vollbild schließen</button>
                    </div>
                    <div style="display:flex;flex-wrap:wrap;gap:14px;align-items:center;">
                        <label><input type="checkbox" id="hw-toggle-shapes"> Formen-Werkzeuge</label>
                        <label><input type="checkbox" id="hw-toggle-ocr"> Texterkennung (OCR)</label>
                    </div>
                </div>
                <div id="project-handwriting-root" data-project-id="<?php echo (int)$projectId; ?>" data-api="handwriting_api.php">
                    <div class="hw-toolbar-row">
                        <label>Titel <input type="text" id="hw-title" class="form-control" style="min-width:200px;max-width:280px;display:inline-block;" maxlength="255"></label>
                        <label>Gespeichert
                            <select id="hw-note-select" class="form-control" style="min-width:220px;display:inline-block;">
                                <option value="">— Notiz wählen —</option>
                            </select>
                        </label>
                    </div>
                    <div class="hw-toolbar-row">
                        <span class="text-muted" style="font-size:0.85rem;">Werkzeuge:</span>
                        <button type="button" class="btn btn-sm btn-secondary hw-tool" data-hw-tool="pen">Stift</button>
                        <button type="button" class="btn btn-sm btn-secondary hw-tool" data-hw-tool="eraser">Radierer</button>
                        <span id="hw-shapes-panel" class="hw-shapes-panel" style="display:none;">
                            <button type="button" class="btn btn-sm btn-secondary hw-tool" data-hw-tool="rect">Rechteck</button>
                            <button type="button" class="btn btn-sm btn-secondary hw-tool" data-hw-tool="ellipse">Ellipse</button>
                            <button type="button" class="btn btn-sm btn-secondary hw-tool" data-hw-tool="line">Linie</button>
                        </span>
                        <label style="margin-left:8px;">Farbe <input type="color" id="hw-color" value="#1a1a2e"></label>
                        <label>Strich <input type="number" id="hw-width" class="form-control" style="width:64px;display:inline-block;" min="1" max="40" value="3"></label>
                    </div>
                    <div class="hw-toolbar-row">
                        <button type="button" class="btn btn-secondary" id="hw-btn-new">Neu</button>
                        <button type="button" class="btn btn-primary" id="hw-btn-save">Speichern</button>
                        <button type="button" class="btn btn-danger" id="hw-btn-delete">Löschen</button>
                        <button type="button" class="btn btn-secondary" id="hw-btn-clear">Fläche leeren</button>
                        <button type="button" class="btn btn-success" id="hw-btn-pdf">Als PDF</button>
                    </div>
                    <div class="hw-canvas-wrap">
                        <canvas id="hw-canvas" width="1200" height="800"></canvas>
                    </div>
                    <div id="hw-ocr-panel" class="hw-ocr-box" style="display:none;">
                        <p style="margin:8px 0 4px;"><strong>Texterkennung</strong> <span id="hw-ocr-status" class="text-muted" style="font-size:0.85rem;"></span></p>
                        <button type="button" class="btn btn-sm btn-info" id="hw-btn-ocr">Text aus Zeichenfläche erkennen</button>
                        <p style="margin:10px 0 4px;">Erkanntes Textfeld (bearbeitbar, wird bei PDF mit exportiert):</p>
                        <textarea id="hw-ocr-output" placeholder="Nach „Text erkennen“ erscheint hier der Text …"></textarea>
                    </div>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </main>
    
    <?php include __DIR__ . '/../../templates/footer.php'; ?>
    <?php if ($activeTab === 'handwriting' && db()->tableExists('project_handwriting_notes')): ?>
    <script src="../../assets/js/project_handwriting.js" defer></script>
    <?php endif; ?>
</body>
</html>
