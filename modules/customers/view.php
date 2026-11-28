<?php
/**
 * Kunden Detailansicht
 * CRM & ERP System
 */

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/customer.class.php';
require_once __DIR__ . '/../crm_suite/crm_suite.class.php';
if (file_exists(__DIR__ . '/../shop/shop_account.class.php')) {
    require_once __DIR__ . '/../shop/shop_account.class.php';
}

initDatabase();
Auth::requireLogin();

$gdprOpsFile = __DIR__ . '/../privacy/gdpr_ops.class.php';
if (is_file($gdprOpsFile)) {
    require_once $gdprOpsFile;
}

$customerId = $_GET['id'] ?? null;

if (!$customerId) {
    header('Location: index.php?error=Keine Kunden-ID angegeben');
    exit;
}

$customer = Customer::getById($customerId);

if (!$customer) {
    header('Location: index.php?error=Kunde nicht gefunden');
    exit;
}

$contacts = Customer::getContacts($customerId);
$notes = Customer::getNotes($customerId);
$statistics = Customer::getStatistics($customerId);
$customerDocs = Customer::getAllDocumentsForCustomer($customerId);
$activeTab = $_GET['tab'] ?? 'overview';
$allowedTabs = ['overview', 'offers', 'orders', 'invoices', 'delivery_notes', 'credit_notes', 'payments', 'reminders', 'projects', 'issue_slips', 'drying'];
if (!in_array($activeTab, $allowedTabs, true)) {
    $activeTab = 'overview';
}
if ($activeTab === 'issue_slips' && empty($customerDocs['issue_slips'])) {
    $activeTab = 'overview';
}
require_once __DIR__ . '/../../includes/ui_icons.php';
require_once __DIR__ . '/../../includes/nav_return.php';
$navReturnUrl = nav_return_current();
$websiteActivity = Customer::getWebsiteActivity($customerId);
$hasWebsiteActivity = !empty($websiteActivity['tasks'])
    || !empty($websiteActivity['form_submissions'])
    || !empty($websiteActivity['web_offers']);

$taskStatusLabels = [];
$taskSourceLabels = [];
if (db()->tableExists('crm_tasks')) {
    require_once __DIR__ . '/../crm_tasks/crm_task.class.php';
    $taskStatusLabels = CrmTask::statusLabels();
    $taskSourceLabels = CrmTask::sourceLabels();
}

$customerEquipment = [];
if (db()->tableExists('equipment')) {
    require_once __DIR__ . '/../maintenance/maintenance.class.php';
    $customerEquipment = MaintenanceManager::getAllEquipment(['customer_id' => (int)$customerId], 80, 0);
}

$customerDryingCases = [];
if (db()->tableExists('drying_cases')) {
    require_once __DIR__ . '/../trockenlegung/trockenlegung.service.class.php';
    $customerDryingCases = TrockenlegungService::getCases(['customer_id' => (int)$customerId], 80, 0);
}

// Neue Notiz hinzufügen
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $user = Auth::getCurrentUser();
    $userId = (int) ($user['id'] ?? 0);

    if (!empty($_POST['note'])) {
        Customer::addNote($customerId, $_POST['note'], $userId);
        header('Location: view.php?id=' . $customerId . '#notes');
        exit;
    }
    if (($_POST['action'] ?? '') === 'add_communication') {
        CrmSuite::logCommunication((int) $customerId, [
            'channel' => $_POST['channel'] ?? 'note',
            'direction' => $_POST['direction'] ?? 'internal',
            'subject' => $_POST['subject'] ?? '',
            'body' => $_POST['comm_body'] ?? '',
        ], $userId);
        header('Location: view.php?id=' . $customerId . '#timeline&success=' . urlencode('Eintrag gespeichert.'));
        exit;
    }
    if (($_POST['action'] ?? '') === 'upload_document' && !empty($_FILES['document'])) {
        try {
            CrmSuite::storeCustomerDocument((int) $customerId, $_FILES['document'], (string) ($_POST['doc_category'] ?? 'general'), $userId);
            header('Location: view.php?id=' . $customerId . '#documents&success=' . urlencode('Dokument hochgeladen.'));
        } catch (Throwable $e) {
            header('Location: view.php?id=' . $customerId . '#documents&error=' . urlencode($e->getMessage()));
        }
        exit;
    }
    if (($_POST['action'] ?? '') === 'create_portal_link') {
        try {
            $token = CrmSuite::createPortalToken((int) $customerId, max(1, (int) ($_POST['valid_days'] ?? 30)));
            $root = dirname(dirname(dirname($_SERVER['SCRIPT_NAME'] ?? '')));
            $fullPortal = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http')
                . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost')
                . rtrim($root, '/') . '/portal/index.php?token=' . urlencode($token);
            $_SESSION['portal_link_' . $customerId] = $fullPortal;
            header('Location: view.php?id=' . $customerId . '#portal&success=' . urlencode('Portal-Link erstellt.'));
        } catch (Throwable $e) {
            header('Location: view.php?id=' . $customerId . '#portal&error=' . urlencode($e->getMessage()));
        }
        exit;
    }
    if (class_exists('ShopAccount') && ShopAccount::tableExists()) {
        $user = Auth::getCurrentUser();
        $adminId = (int) ($user['id'] ?? 0);
        $shopAcc = ShopAccount::getByCustomerId((int) $customerId);
        if ($shopAcc && ($_POST['action'] ?? '') === 'approve_shop_account') {
            ShopAccount::approve((int) $shopAcc['id'], $adminId);
            header('Location: view.php?id=' . $customerId . '&success=' . urlencode('Shop-Konto freigeschaltet.'));
            exit;
        }
        if ($shopAcc && ($_POST['action'] ?? '') === 'reject_shop_account') {
            ShopAccount::reject((int) $shopAcc['id'], $adminId);
            header('Location: view.php?id=' . $customerId . '&success=' . urlencode('Shop-Konto abgelehnt.'));
            exit;
        }
    }
}

$timeline = CrmSuite::getCustomerTimeline((int) $customerId, 80);
$customerDocuments = CrmSuite::getCustomerDocuments((int) $customerId);
$portalLink = $_SESSION['portal_link_' . $customerId] ?? '';
$crmSuccess = $_GET['success'] ?? '';
$crmError = $_GET['error'] ?? '';
$shopAccount = (class_exists('ShopAccount') && ShopAccount::tableExists())
    ? ShopAccount::getByCustomerId((int) $customerId)
    : null;
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($customer['company_name'] ?? $customer['last_name']); ?> - CRM & ERP System</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <style>
        .tabs { display:flex; border-bottom:2px solid #e0e0e0; margin-bottom:20px; overflow-x:auto; flex-wrap:wrap; gap:2px; }
        .tab { padding:12px 16px; border-bottom:2px solid transparent; margin-bottom:-2px; white-space:nowrap; text-decoration:none; color:#666; }
        .tab:hover { color:#333; }
        .tab.active { color:#007bff; border-bottom-color:#007bff; font-weight:500; }
        .tab-content { display:none; }
        .tab-content.active { display:block; }
        .customer-doc-header { display:flex; justify-content:space-between; align-items:center; margin-bottom:16px; flex-wrap:wrap; gap:10px; }
        .customer-doc-header h3 { margin:0; }
        .actions-cell { white-space:nowrap; }
        .page-actions-create { display:flex; flex-wrap:wrap; gap:6px; align-items:center; }
    </style>
</head>
<body>
    <?php include __DIR__ . '/../../templates/header.php'; ?>
    <?php include __DIR__ . '/../../templates/navigation.php'; ?>
    
    <main class="main-content">
        <div class="page-header">
            <h1>
                <?php 
                if ($customer['company_name']) {
                    echo htmlspecialchars($customer['company_name']);
                } else {
                    echo htmlspecialchars(trim($customer['first_name'] . ' ' . $customer['last_name']));
                }
                ?>
            </h1>
            <div class="page-actions">
                <div class="page-actions-create">
                    <a href="<?php echo htmlspecialchars(nav_return_append('../offers/form.php?customer_id=' . (int)$customerId, $navReturnUrl), ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-primary btn-sm">+ Angebot</a>
                    <a href="<?php echo htmlspecialchars(nav_return_append('../orders/form.php?customer_id=' . (int)$customerId, $navReturnUrl), ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-primary btn-sm">+ Auftrag</a>
                    <a href="<?php echo htmlspecialchars(nav_return_append('../invoices/form.php?customer_id=' . (int)$customerId, $navReturnUrl), ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-primary btn-sm">+ Rechnung</a>
                    <a href="<?php echo htmlspecialchars(nav_return_append('../delivery_notes/form.php?customer_id=' . (int)$customerId, $navReturnUrl), ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-secondary btn-sm">+ Lieferschein</a>
                    <a href="<?php echo htmlspecialchars(nav_return_append('../projects/form.php?customer_id=' . (int)$customerId, $navReturnUrl), ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-secondary btn-sm">+ Projekt</a>
                </div>
                <a href="form.php?id=<?php echo $customerId; ?>" class="btn btn-warning">Bearbeiten</a>
                <?php
                require_once __DIR__ . '/../articles/article_pricing.class.php';
                ArticlePricing::ensureSchema();
                $priceCount = ArticlePricing::countForCustomer((int) $customerId);
                ?>
                <a href="../articles/customer_prices.php?customer_id=<?php echo (int) $customerId; ?>" class="btn btn-primary">
                    💰 Kundenpreise<?php echo $priceCount > 0 ? ' (' . $priceCount . ')' : ''; ?>
                </a>
                <?php if (class_exists('ShopAccount') && ShopAccount::tableExists()): ?>
                <a href="../shop/price_lists.php?customer_id=<?php echo (int) $customerId; ?>" class="btn btn-secondary">Preislisten (Shop)</a>
                <?php endif; ?>
                <?php if (db()->tableExists('crm_tasks')): ?>
                <a href="../crm_tasks/index.php?customer_id=<?php echo (int) $customerId; ?>" class="btn btn-secondary">📥 Leads</a>
                <?php endif; ?>
                <a href="index.php" class="btn btn-secondary">← Zurück</a>
            </div>
        </div>

        <div class="tabs">
            <a href="?id=<?php echo (int)$customerId; ?>&tab=overview" class="tab <?php echo $activeTab === 'overview' ? 'active' : ''; ?>">Übersicht</a>
            <a href="?id=<?php echo (int)$customerId; ?>&tab=offers" class="tab <?php echo $activeTab === 'offers' ? 'active' : ''; ?>">Angebote (<?php echo count($customerDocs['offers']); ?>)</a>
            <a href="?id=<?php echo (int)$customerId; ?>&tab=orders" class="tab <?php echo $activeTab === 'orders' ? 'active' : ''; ?>">Aufträge (<?php echo count($customerDocs['orders']); ?>)</a>
            <a href="?id=<?php echo (int)$customerId; ?>&tab=invoices" class="tab <?php echo $activeTab === 'invoices' ? 'active' : ''; ?>">Rechnungen (<?php echo count($customerDocs['invoices']); ?>)</a>
            <a href="?id=<?php echo (int)$customerId; ?>&tab=delivery_notes" class="tab <?php echo $activeTab === 'delivery_notes' ? 'active' : ''; ?>">Lieferscheine (<?php echo count($customerDocs['delivery_notes']); ?>)</a>
            <a href="?id=<?php echo (int)$customerId; ?>&tab=credit_notes" class="tab <?php echo $activeTab === 'credit_notes' ? 'active' : ''; ?>">Gutschriften (<?php echo count($customerDocs['credit_notes']); ?>)</a>
            <a href="?id=<?php echo (int)$customerId; ?>&tab=payments" class="tab <?php echo $activeTab === 'payments' ? 'active' : ''; ?>">Zahlungen (<?php echo count($customerDocs['payments']); ?>)</a>
            <a href="?id=<?php echo (int)$customerId; ?>&tab=reminders" class="tab <?php echo $activeTab === 'reminders' ? 'active' : ''; ?>">Mahnungen (<?php echo count($customerDocs['reminders']); ?>)</a>
            <a href="?id=<?php echo (int)$customerId; ?>&tab=projects" class="tab <?php echo $activeTab === 'projects' ? 'active' : ''; ?>">Projekte (<?php echo count($customerDocs['projects']); ?>)</a>
            <?php if (db()->tableExists('drying_cases')): ?>
            <a href="?id=<?php echo (int)$customerId; ?>&tab=drying" class="tab <?php echo $activeTab === 'drying' ? 'active' : ''; ?>">Trockenlegung (<?php echo count($customerDryingCases); ?>)</a>
            <?php endif; ?>
            <?php if (!empty($customerDocs['issue_slips'])): ?>
            <a href="?id=<?php echo (int)$customerId; ?>&tab=issue_slips" class="tab <?php echo $activeTab === 'issue_slips' ? 'active' : ''; ?>">Ausfolgescheine (<?php echo count($customerDocs['issue_slips']); ?>)</a>
            <?php endif; ?>
        </div>

        <div class="tab-content <?php echo $activeTab === 'overview' ? 'active' : ''; ?>" id="tab-overview">
        <div class="detail-grid">
            <!-- Basisdaten -->
            <div class="detail-card">
                <h3>Basisdaten</h3>
                <table class="detail-table">
                    <tr>
                        <th>Kundennummer:</th>
                        <td><?php echo htmlspecialchars($customer['customer_number']); ?></td>
                    </tr>
                    <tr>
                        <th>Status:</th>
                        <td>
                            <span class="status-badge status-<?php echo $customer['status']; ?>">
                                <?php 
                                $statusLabels = ['active' => 'Aktiv', 'inactive' => 'Inaktiv', 'prospect' => 'Interessent'];
                                echo $statusLabels[$customer['status']] ?? $customer['status'];
                                ?>
                            </span>
                        </td>
                    </tr>
                    <tr>
                        <th>Name:</th>
                        <td><?php echo htmlspecialchars(trim($customer['salutation'] . ' ' . $customer['first_name'] . ' ' . $customer['last_name'])); ?></td>
                    </tr>
                    <tr>
                        <th>E-Mail:</th>
                        <td><a href="mailto:<?php echo htmlspecialchars($customer['email']); ?>"><?php echo htmlspecialchars($customer['email']); ?></a></td>
                    </tr>
                    <tr>
                        <th>Telefon:</th>
                        <td><?php echo htmlspecialchars($customer['phone'] ?? '-'); ?></td>
                    </tr>
                    <tr>
                        <th>Mobil:</th>
                        <td><?php echo htmlspecialchars($customer['mobile'] ?? '-'); ?></td>
                    </tr>
                    <tr>
                        <th>Fax:</th>
                        <td><?php echo htmlspecialchars($customer['fax'] ?? '-'); ?></td>
                    </tr>
                    <tr>
                        <th>Website:</th>
                        <td>
                            <?php if ($customer['website']): ?>
                                <a href="<?php echo htmlspecialchars($customer['website']); ?>" target="_blank"><?php echo htmlspecialchars($customer['website']); ?></a>
                            <?php else: ?>
                                -
                            <?php endif; ?>
                        </td>
                    </tr>
                </table>
            </div>
            
            <?php if ($shopAccount): ?>
            <div class="detail-card">
                <h3>Webshop-Konto</h3>
                <table class="detail-table">
                    <tr><th>E-Mail</th><td><?php echo htmlspecialchars($shopAccount['email']); ?></td></tr>
                    <tr><th>Typ</th><td><?php echo strtoupper(htmlspecialchars($shopAccount['account_type'])); ?></td></tr>
                    <tr><th>Status</th><td><?php echo htmlspecialchars($shopAccount['status']); ?></td></tr>
                    <tr><th>Registriert</th><td><?php echo htmlspecialchars($shopAccount['created_at'] ?? '—'); ?></td></tr>
                </table>
                <?php if ($shopAccount['status'] === 'pending'): ?>
                <div style="margin-top:12px;display:flex;gap:8px;">
                    <form method="post">
                        <input type="hidden" name="action" value="approve_shop_account">
                        <button type="submit" class="btn btn-primary btn-sm">B2B freischalten</button>
                    </form>
                    <form method="post" onsubmit="return confirm('Shop-Konto ablehnen?');">
                        <input type="hidden" name="action" value="reject_shop_account">
                        <button type="submit" class="btn btn-danger btn-sm">Ablehnen</button>
                    </form>
                </div>
                <?php endif; ?>
            </div>
            <?php endif; ?>
            
            <!-- Adresse -->
            <div class="detail-card">
                <h3>Adresse</h3>
                <p>
                    <?php echo htmlspecialchars($customer['street'] ?? ''); ?><br>
                    <?php echo htmlspecialchars($customer['zip_code'] ?? ''); ?> <?php echo htmlspecialchars($customer['city'] ?? ''); ?><br>
                    <?php echo htmlspecialchars($customer['country'] ?? 'Deutschland'); ?>
                </p>
            </div>
            
            <!-- Steuerliche Informationen -->
            <div class="detail-card">
                <h3>Steuerliche Informationen</h3>
                <table class="detail-table">
                    <tr>
                        <th>Steuernummer:</th>
                        <td><?php echo htmlspecialchars($customer['tax_number'] ?? '-'); ?></td>
                    </tr>
                    <tr>
                        <th>USt-IdNr.:</th>
                        <td><?php echo htmlspecialchars($customer['vat_id'] ?? '-'); ?></td>
                    </tr>
                </table>
            </div>
            
            <!-- Statistik -->
            <div class="detail-card">
                <h3>Statistik</h3>
                <table class="detail-table">
                    <tr>
                        <th>Angebote:</th>
                        <td><?php echo $statistics['offers']['count']; ?> (<?php echo number_format($statistics['offers']['total'], 2, ',', '.'); ?> €)</td>
                    </tr>
                    <tr>
                        <th>Aufträge:</th>
                        <td><?php echo $statistics['orders']['count']; ?> (<?php echo number_format($statistics['orders']['total'], 2, ',', '.'); ?> €)</td>
                    </tr>
                    <tr>
                        <th>Rechnungen:</th>
                        <td><?php echo $statistics['invoices']['count']; ?> (<?php echo number_format($statistics['invoices']['total'], 2, ',', '.'); ?> €)</td>
                    </tr>
                    <tr>
                        <th>Bereits bezahlt:</th>
                        <td><?php echo number_format($statistics['invoices']['paid'], 2, ',', '.'); ?> €</td>
                    </tr>
                    <tr>
                        <th>Projekte:</th>
                        <td><?php echo $statistics['projects']['count']; ?></td>
                    </tr>
                    <?php if (!empty($statistics['delivery_notes'])): ?>
                    <tr>
                        <th>Lieferscheine:</th>
                        <td><?php echo (int)($statistics['delivery_notes']['count'] ?? 0); ?></td>
                    </tr>
                    <?php endif; ?>
                    <?php if (!empty($statistics['credit_notes'])): ?>
                    <tr>
                        <th>Gutschriften:</th>
                        <td><?php echo (int)($statistics['credit_notes']['count'] ?? 0); ?> (<?php echo number_format((float)($statistics['credit_notes']['total'] ?? 0), 2, ',', '.'); ?> €)</td>
                    </tr>
                    <?php endif; ?>
                    <?php if (!empty($statistics['payments'])): ?>
                    <tr>
                        <th>Zahlungen:</th>
                        <td><?php echo (int)($statistics['payments']['count'] ?? 0); ?> (<?php echo number_format((float)($statistics['payments']['total'] ?? 0), 2, ',', '.'); ?> €)</td>
                    </tr>
                    <?php endif; ?>
                    <?php if (!empty($statistics['reminders'])): ?>
                    <tr>
                        <th>Mahnungen:</th>
                        <td><?php echo (int)($statistics['reminders']['count'] ?? 0); ?></td>
                    </tr>
                    <?php endif; ?>
                </table>
            </div>

            <?php if ($hasWebsiteActivity || db()->tableExists('crm_tasks')): ?>
            <div class="detail-card full-width" id="website-leads">
                <h3>Website &amp; Leads</h3>
                <?php if (!$hasWebsiteActivity): ?>
                    <p>Noch keine Website-Anfragen oder Formular-Einsendungen für diesen Kunden.</p>
                <?php else: ?>

                <?php if (!empty($websiteActivity['tasks'])): ?>
                <h4>Leads &amp; Aufgaben</h4>
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Datum</th>
                            <th>Titel</th>
                            <th>Quelle</th>
                            <th>Status</th>
                            <th>Angebot</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($websiteActivity['tasks'] as $task): ?>
                        <tr>
                            <td><?php echo !empty($task['created_at']) ? date('d.m.Y H:i', strtotime($task['created_at'])) : '—'; ?></td>
                            <td><?php echo htmlspecialchars((string) ($task['title'] ?? '')); ?></td>
                            <td><?php
                                $src = (string) ($task['source'] ?? '');
                                echo htmlspecialchars($taskSourceLabels[$src] ?? $src);
                            ?></td>
                            <td>
                                <span class="status-badge status-<?php echo htmlspecialchars((string) ($task['status'] ?? 'open')); ?>">
                                    <?php echo htmlspecialchars($taskStatusLabels[$task['status'] ?? ''] ?? ($task['status'] ?? '—')); ?>
                                </span>
                            </td>
                            <td><?php
                                if (!empty($task['offer_id'])) {
                                    echo '<a href="../offers/view.php?id=' . (int) $task['offer_id'] . '">#' . (int) $task['offer_id'] . '</a>';
                                } else {
                                    echo '—';
                                }
                            ?></td>
                            <td><a href="../crm_tasks/view.php?id=<?php echo (int) ($task['id'] ?? 0); ?>" class="btn btn-sm btn-secondary">Bearbeiten</a></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <?php endif; ?>

                <?php if (!empty($websiteActivity['web_offers'])): ?>
                <h4>Konfigurator-Angebote</h4>
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Datum</th>
                            <th>Nummer</th>
                            <th>Titel</th>
                            <th>Status</th>
                            <th>Betrag</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($websiteActivity['web_offers'] as $offer): ?>
                        <tr>
                            <td><?php echo !empty($offer['created_at']) ? date('d.m.Y', strtotime($offer['created_at'])) : '—'; ?></td>
                            <td><?php echo htmlspecialchars((string) ($offer['offer_number'] ?? '—')); ?></td>
                            <td><?php echo htmlspecialchars((string) ($offer['title'] ?? '')); ?></td>
                            <td><?php echo htmlspecialchars((string) ($offer['status'] ?? '')); ?></td>
                            <td><?php echo number_format((float) ($offer['total_amount'] ?? 0), 2, ',', '.') . ' €'; ?></td>
                            <td><a href="../offers/view.php?id=<?php echo (int) $offer['id']; ?>" class="btn btn-sm btn-secondary">Ansehen</a></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <?php endif; ?>

                <?php if (!empty($websiteActivity['form_submissions'])): ?>
                <h4>Formular-Einsendungen</h4>
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Datum</th>
                            <th>Formular</th>
                            <th>Inhalt</th>
                            <th>Lead</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($websiteActivity['form_submissions'] as $submission): ?>
                        <?php
                            $fields = json_decode((string) ($submission['data_json'] ?? ''), true);
                            $previewParts = [];
                            if (is_array($fields)) {
                                foreach ($fields as $key => $value) {
                                    if (is_scalar($value) && trim((string) $value) !== '') {
                                        $previewParts[] = htmlspecialchars((string) $key) . ': ' . htmlspecialchars((string) $value);
                                    }
                                    if (count($previewParts) >= 3) {
                                        break;
                                    }
                                }
                            }
                            $preview = $previewParts ? implode(' · ', $previewParts) : '—';
                        ?>
                        <tr>
                            <td><?php echo !empty($submission['created_at']) ? date('d.m.Y H:i', strtotime($submission['created_at'])) : '—'; ?></td>
                            <td><?php echo htmlspecialchars((string) ($submission['form_title'] ?? $submission['form_slug'] ?? 'Formular')); ?></td>
                            <td><?php echo $preview; ?></td>
                            <td><?php
                                if (!empty($submission['task_id'])) {
                                    echo '<a href="../crm_tasks/view.php?id=' . (int) $submission['task_id'] . '">Lead #' . (int) $submission['task_id'] . '</a>';
                                } else {
                                    echo '—';
                                }
                            ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <?php endif; ?>

                <?php endif; ?>
                <a href="../crm_tasks/index.php?customer_id=<?php echo (int) $customerId; ?>" class="btn btn-secondary">Alle Leads anzeigen</a>
            </div>
            <?php endif; ?>

            <?php if (!empty($customerEquipment)): ?>
            <div class="detail-card full-width">
                <h3>Installierte Anlagen & Wartung</h3>
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Bezeichnung</th>
                            <th>Typ</th>
                            <th>Nächste Wartung</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($customerEquipment as $eq): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($eq['name']); ?></td>
                            <td><?php echo htmlspecialchars($eq['device_type']); ?></td>
                            <td><?php echo !empty($eq['next_maintenance_date']) ? date('d.m.Y', strtotime($eq['next_maintenance_date'])) : '–'; ?></td>
                            <td><a href="../maintenance/equipment_form.php?id=<?php echo (int)$eq['id']; ?>" class="btn btn-sm btn-secondary">Bearbeiten</a></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <a href="../maintenance/equipment_form.php?customer_id=<?php echo (int)$customerId; ?>" class="btn btn-secondary">+ Anlage erfassen</a>
                <a href="../maintenance/reminders.php?customer_id=<?php echo (int)$customerId; ?>" class="btn btn-secondary">Erinnerungen</a>
            </div>
            <?php elseif (db()->tableExists('equipment')): ?>
            <div class="detail-card full-width">
                <h3>Installierte Anlagen & Wartung</h3>
                <p>Noch keine Anlage hinterlegt.</p>
                <a href="../maintenance/equipment_form.php?customer_id=<?php echo (int)$customerId; ?>" class="btn btn-primary">+ Anlage erfassen</a>
            </div>
            <?php endif; ?>
            
            <!-- Kommunikations-Timeline -->
            <div class="detail-card full-width" id="timeline">
                <h3>Kommunikations-Timeline</h3>
                <?php if ($crmSuccess): ?><div class="alert alert-success"><?php echo htmlspecialchars((string) $crmSuccess); ?></div><?php endif; ?>
                <form method="post" style="margin-bottom:1rem;padding-bottom:1rem;border-bottom:1px solid #eee;">
                    <input type="hidden" name="action" value="add_communication">
                    <div class="form-row">
                        <div class="form-group">
                            <label>Kanal</label>
                            <select name="channel">
                                <?php foreach (['note' => 'Notiz', 'email' => 'E-Mail', 'phone' => 'Telefon', 'meeting' => 'Meeting'] as $k => $lab): ?>
                                    <option value="<?php echo $k; ?>"><?php echo $lab; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Richtung</label>
                            <select name="direction">
                                <option value="internal">Intern</option>
                                <option value="in">Eingehend</option>
                                <option value="out">Ausgehend</option>
                            </select>
                        </div>
                    </div>
                    <div class="form-group">
                        <label>Betreff</label>
                        <input type="text" name="subject" placeholder="Kurzbeschreibung">
                    </div>
                    <div class="form-group">
                        <label>Inhalt</label>
                        <textarea name="comm_body" rows="3" required placeholder="Gespräch, E-Mail, …"></textarea>
                    </div>
                    <button type="submit" class="btn btn-secondary">Eintrag speichern</button>
                </form>
                <?php if (empty($timeline)): ?>
                    <p>Noch keine Kommunikationseinträge.</p>
                <?php else: ?>
                    <div class="notes-list">
                        <?php foreach ($timeline as $entry): ?>
                            <div class="note-item">
                                <div class="note-meta">
                                    <span><?php echo htmlspecialchars((string) ($entry['channel'] ?? 'system')); ?></span>
                                    · <?php echo !empty($entry['created_at']) ? date('d.m.Y H:i', strtotime((string) $entry['created_at'])) : '—'; ?>
                                    <?php if (!empty($entry['subject'])): ?>
                                        · <strong><?php echo htmlspecialchars((string) $entry['subject']); ?></strong>
                                    <?php endif; ?>
                                </div>
                                <div class="note-content"><?php echo nl2br(htmlspecialchars((string) ($entry['body'] ?? ''))); ?></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Kunden-Dokumentenmappe -->
            <div class="detail-card full-width" id="documents">
                <h3>Dokumentenmappe</h3>
                <?php if ($crmError): ?><div class="alert alert-error"><?php echo htmlspecialchars((string) $crmError); ?></div><?php endif; ?>
                <form method="post" enctype="multipart/form-data" style="margin-bottom:1rem;">
                    <input type="hidden" name="action" value="upload_document">
                    <div class="form-row">
                        <div class="form-group">
                            <label>Datei</label>
                            <input type="file" name="document" required>
                        </div>
                        <div class="form-group">
                            <label>Kategorie</label>
                            <select name="doc_category">
                                <option value="general">Allgemein</option>
                                <option value="contract">Vertrag</option>
                                <option value="offer">Angebot</option>
                                <option value="plan">Plan / Skizze</option>
                                <option value="maintenance">Wartung</option>
                            </select>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-secondary">Hochladen</button>
                </form>
                <?php if (empty($customerDocuments)): ?>
                    <p>Noch keine Dokumente.</p>
                <?php else: ?>
                    <table class="data-table">
                        <thead><tr><th>Datum</th><th>Name</th><th>Kategorie</th><th>Größe</th></tr></thead>
                        <tbody>
                        <?php foreach ($customerDocuments as $doc): ?>
                            <tr>
                                <td><?php echo !empty($doc['created_at']) ? date('d.m.Y', strtotime((string) $doc['created_at'])) : '—'; ?></td>
                                <td><a href="../../<?php echo htmlspecialchars((string) $doc['stored_path']); ?>" target="_blank" rel="noopener"><?php echo htmlspecialchars((string) $doc['original_name']); ?></a></td>
                                <td><?php echo htmlspecialchars((string) $doc['category']); ?></td>
                                <td><?php echo number_format(((int) ($doc['file_size'] ?? 0)) / 1024, 0, ',', '.'); ?> KB</td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>

            <!-- Kundenportal -->
            <div class="detail-card full-width" id="portal">
                <h3>Kundenportal</h3>
                <p class="hint">Erzeugen Sie einen zeitlich begrenzten Link, über den der Kunde Angebote und Wartungsprotokolle einsehen kann.</p>
                <form method="post" style="display:flex;flex-wrap:wrap;gap:.75rem;align-items:flex-end;">
                    <input type="hidden" name="action" value="create_portal_link">
                    <div class="form-group" style="margin:0;">
                        <label>Gültigkeit (Tage)</label>
                        <input type="number" name="valid_days" min="1" max="365" value="30" style="width:100px;">
                    </div>
                    <button type="submit" class="btn btn-primary">Portal-Link erstellen</button>
                </form>
                <?php if ($portalLink): ?>
                    <p style="margin-top:1rem;"><strong>Link (kopieren und an Kunden senden):</strong><br>
                    <code style="word-break:break-all;"><?php echo htmlspecialchars($portalLink); ?></code></p>
                <?php endif; ?>
            </div>
            
            <!-- Kontakte -->
            <div class="detail-card full-width">
                <h3>Kontakte</h3>
                <?php if (empty($contacts)): ?>
                    <p>Keine Kontakte vorhanden.</p>
                <?php else: ?>
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Name</th>
                                <th>E-Mail</th>
                                <th>Telefon</th>
                                <th>Mobil</th>
                                <th>Abteilung</th>
                                <th>Position</th>
                                <th>Hauptkontakt</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($contacts as $contact): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars(trim($contact['salutation'] . ' ' . $contact['first_name'] . ' ' . $contact['last_name'])); ?></td>
                                    <td><?php echo htmlspecialchars($contact['email'] ?? '-'); ?></td>
                                    <td><?php echo htmlspecialchars($contact['phone'] ?? '-'); ?></td>
                                    <td><?php echo htmlspecialchars($contact['mobile'] ?? '-'); ?></td>
                                    <td><?php echo htmlspecialchars($contact['department'] ?? '-'); ?></td>
                                    <td><?php echo htmlspecialchars($contact['position'] ?? '-'); ?></td>
                                    <td><?php echo $contact['is_main_contact'] ? '✓' : '-'; ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
                <a href="contact_form.php?customer_id=<?php echo $customerId; ?>" class="btn btn-secondary">+ Kontakt hinzufügen</a>
            </div>
            
            <?php if (Auth::isAdmin()): ?>
            <div class="detail-card full-width" id="dsgvo">
                <h3>Datenschutz (DSGVO)</h3>
                <?php if ($crmError): ?><div class="alert alert-error"><?php echo htmlspecialchars((string) $crmError); ?></div><?php endif; ?>
                <p class="hint">Personenbezogene Felder und Kontakte können unkenntlich gemacht werden. Belege bleiben mit anonymisiertem Namen (Aufbewahrung).</p>
                <?php if ($crmSuccess): ?><div class="alert alert-success"><?php echo htmlspecialchars((string) $crmSuccess); ?></div><?php endif; ?>
                <?php if (!empty($customer['gdpr_anonymized_at'])): ?>
                    <p>Bereits anonymisiert am <?php echo htmlspecialchars(date('d.m.Y H:i', strtotime((string) $customer['gdpr_anonymized_at']))); ?>.</p>
                <?php endif; ?>
                <p><a class="btn btn-secondary" href="../privacy/export.php?type=customer&amp;id=<?php echo (int) $customerId; ?>">DSGVO-Auskunft (ZIP)</a></p>
                <form method="POST" action="../privacy/anonymize.php" onsubmit="return confirm('Kunde und Kontaktdaten anonymisieren?');">
                    <input type="hidden" name="type" value="customer">
                    <input type="hidden" name="id" value="<?php echo (int) $customerId; ?>">
                    <div class="form-group">
                        <label for="gdpr_reason">Grund *</label>
                        <input type="text" id="gdpr_reason" name="reason" required placeholder="z. B. Antrag der betroffenen Person">
                    </div>
                    <div class="form-group">
                        <label for="gdpr_confirm">Zur Bestätigung ANONYMISIEREN eingeben *</label>
                        <input type="text" id="gdpr_confirm" name="confirm_text" required placeholder="ANONYMISIEREN">
                    </div>
                    <button type="submit" class="btn btn-danger">Kunde anonymisieren</button>
                </form>
                <h4 style="margin-top:20px;">Berichtigung (Art. 16 DSGVO)</h4>
                <p class="hint">Stammdaten über <a href="form.php?id=<?php echo (int) $customerId; ?>">Bearbeiten</a> korrigieren und den Vorgang hier protokollieren.</p>
                <form method="POST" action="../privacy/rectify.php">
                    <input type="hidden" name="customer_id" value="<?php echo (int) $customerId; ?>">
                    <div class="form-group">
                        <label for="rectify_summary">Was wurde berichtigt? *</label>
                        <input type="text" id="rectify_summary" name="rectify_summary" required placeholder="z. B. Adresse und E-Mail aktualisiert">
                    </div>
                    <div class="form-group">
                        <label for="rectify_reason">Anlass</label>
                        <input type="text" id="rectify_reason" name="rectify_reason" placeholder="z. B. Mitteilung des Kunden">
                    </div>
                    <div class="form-group">
                        <label for="rectify_fields">Felder / Hinweis</label>
                        <textarea id="rectify_fields" name="rectify_fields" rows="2"></textarea>
                    </div>
                    <button type="submit" class="btn btn-secondary">Berichtigung protokollieren</button>
                </form>
                <?php
                $rectRows = class_exists('GdprOps') ? GdprOps::listRectifications((int) $customerId) : [];
                if ($rectRows !== []):
                ?>
                    <ul class="hint" style="margin-top:12px;">
                        <?php foreach ($rectRows as $rr): ?>
                            <li><?php echo htmlspecialchars(date('d.m.Y H:i', strtotime((string) ($rr['requested_at'] ?? 'now')))); ?>:
                                <?php echo htmlspecialchars((string) ($rr['summary'] ?? '')); ?></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
            <?php endif; ?>

            <!-- Notizen -->
            <div class="detail-card full-width" id="notes">
                <h3>Notizen</h3>
                
                <form method="POST" action="" class="note-form">
                    <div class="form-group">
                        <textarea name="note" rows="3" placeholder="Neue Notiz hinzufügen..." required></textarea>
                    </div>
                    <button type="submit" class="btn btn-primary">Notiz speichern</button>
                </form>
                
                <?php if (empty($notes)): ?>
                    <p>Keine Notizen vorhanden.</p>
                <?php else: ?>
                    <div class="notes-list">
                        <?php foreach ($notes as $note): ?>
                            <div class="note-item">
                                <div class="note-meta">
                                    <span class="note-author">
                                        <?php echo htmlspecialchars($note['first_name'] . ' ' . $note['last_name']); ?>
                                    </span>
                                    <span class="note-date">
                                        <?php echo date('d.m.Y H:i', strtotime($note['created_at'])); ?>
                                    </span>
                                </div>
                                <div class="note-content">
                                    <?php echo nl2br(htmlspecialchars($note['note'])); ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        </div>

        <?php include __DIR__ . '/../../templates/partials/customer_erp_documents.php'; ?>
    </main>
    
    <?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>