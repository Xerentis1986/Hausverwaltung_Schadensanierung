<?php
/**
 * Angebote Übersicht
 * CRM & ERP System
 */

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../../includes/list_sort.php';
require_once __DIR__ . '/../../includes/list_columns.php';
require_once __DIR__ . '/offer.class.php';
require_once __DIR__ . '/../../includes/document_mail.php';

initDatabase();
Auth::requireLogin();

$filters = [
    'status' => $_GET['status'] ?? '',
    'search' => $_GET['search'] ?? '',
    'customer_id' => $_GET['customer_id'] ?? '',
    'project_id' => $_GET['project_id'] ?? '',
    'date_from' => $_GET['date_from'] ?? '',
    'date_to' => $_GET['date_to'] ?? ''
];

$sort = list_sort_from_request([
    'number' => 'o.offer_number',
    'customer' => "COALESCE(NULLIF(TRIM(c.company_name), ''), CONCAT(IFNULL(c.last_name,''), ', ', IFNULL(c.first_name,'')))",
    'title' => 'o.title',
    'date' => 'o.created_at',
    'valid' => 'o.valid_until',
    'amount' => 'o.total_amount',
    'status' => 'o.status',
], 'date', 'desc');
$filters['order_sql'] = $sort['sql'];
$sortParams = list_sort_query_params($filters, $sort);

$page = max(1, intval($_GET['page'] ?? 1));
$limit = 20;
$offset = ($page - 1) * $limit;

$offers = Offer::getAll($filters, $limit, $offset);
$listColumnExtras = list_columns_bind('offers', $offers);
$customers = db()->fetchAll("SELECT id, company_name, first_name, last_name FROM customers ORDER BY company_name, last_name");
$projects = db()->fetchAll("SELECT id, project_number, name FROM projects ORDER BY name");

// Gesamtanzahl für Pagination
$db = db();
$countSql = "SELECT COUNT(*) as count FROM offers o WHERE 1=1";
$countParams = [];
if ($filters['status']) {
    $countSql .= " AND o.status = ?";
    $countParams[] = $filters['status'];
}
if (!empty($filters['customer_id'])) {
    $countSql .= " AND o.customer_id = ?";
    $countParams[] = (int)$filters['customer_id'];
}
if (!empty($filters['project_id'])) {
    $countSql .= " AND o.project_id = ?";
    $countParams[] = (int)$filters['project_id'];
}
if (!empty($filters['date_from'])) {
    $countSql .= " AND DATE(o.created_at) >= ?";
    $countParams[] = $filters['date_from'];
}
if (!empty($filters['date_to'])) {
    $countSql .= " AND DATE(o.created_at) <= ?";
    $countParams[] = $filters['date_to'];
}
$totalResult = $db->fetchOne($countSql, $countParams);
$totalOffers = $totalResult['count'];
$totalPages = ceil($totalOffers / $limit);

$success = $_GET['success'] ?? '';
$error = $_GET['error'] ?? '';

$statusLabels = [
    'draft' => 'Entwurf',
    'sent' => 'Versendet',
    'accepted' => 'Angenommen',
    'rejected' => 'Abgelehnt',
    'expired' => 'Abgelaufen'
];
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Angebote - CRM & ERP System</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
</head>
<body>
    <?php include __DIR__ . '/../../templates/header.php'; ?>
    <?php include __DIR__ . '/../../templates/navigation.php'; ?>
    
    <main class="main-content">
        <div class="page-header">
            <h1>Angebote</h1>
            <a href="form.php" class="btn btn-primary">+ Neues Angebot</a>
        </div>
        
        <?php if ($success): ?>
            <div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div>
        <?php endif; ?>
        
        <?php if ($error): ?>
            <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>
        
        <div class="filter-bar">
            <form method="GET" action="">
                <?php echo list_sort_hidden_inputs($sort); ?>
                <div class="filter-group">
                    <input type="text" name="search" placeholder="Suchen..." value="<?php echo htmlspecialchars($filters['search']); ?>">
                </div>
                
                <div class="filter-group">
                    <select name="status">
                        <option value="">Alle Status</option>
                        <option value="draft" <?php echo $filters['status'] === 'draft' ? 'selected' : ''; ?>>Entwurf</option>
                        <option value="sent" <?php echo $filters['status'] === 'sent' ? 'selected' : ''; ?>>Versendet</option>
                        <option value="accepted" <?php echo $filters['status'] === 'accepted' ? 'selected' : ''; ?>>Angenommen</option>
                        <option value="rejected" <?php echo $filters['status'] === 'rejected' ? 'selected' : ''; ?>>Abgelehnt</option>
                        <option value="expired" <?php echo $filters['status'] === 'expired' ? 'selected' : ''; ?>>Abgelaufen</option>
                    </select>
                </div>
                <div class="filter-group">
                    <select name="customer_id">
                        <option value="">Alle Kunden</option>
                        <?php foreach ($customers as $c): ?>
                            <?php $cn = trim(($c['company_name'] ?? '') ?: trim(($c['first_name'] ?? '') . ' ' . ($c['last_name'] ?? ''))); ?>
                            <option value="<?php echo (int)$c['id']; ?>" <?php echo (string)$filters['customer_id'] === (string)$c['id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($cn); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="filter-group">
                    <select name="project_id">
                        <option value="">Alle Projekte</option>
                        <?php foreach ($projects as $p): ?>
                            <option value="<?php echo (int)$p['id']; ?>" <?php echo (string)$filters['project_id'] === (string)$p['id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars(($p['project_number'] ?? '') . ' - ' . ($p['name'] ?? '')); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="filter-group"><input type="date" name="date_from" value="<?php echo htmlspecialchars($filters['date_from']); ?>"></div>
                <div class="filter-group"><input type="date" name="date_to" value="<?php echo htmlspecialchars($filters['date_to']); ?>"></div>
                
                <button type="submit" class="btn btn-secondary">Filtern</button>
                <a href="index.php" class="btn btn-link">Zurücksetzen</a>
            </form>
        </div>

        <form method="POST" action="../documents/bulk_pdf_export.php?doc_type=offer" class="bulk-pdf-form">
            <input type="hidden" name="selected_ids" value="">
            <input type="hidden" name="status" value="<?php echo htmlspecialchars($filters['status']); ?>">
            <input type="hidden" name="customer_id" value="<?php echo htmlspecialchars($filters['customer_id']); ?>">
            <input type="hidden" name="project_id" value="<?php echo htmlspecialchars($filters['project_id']); ?>">
            <input type="hidden" name="date_from" value="<?php echo htmlspecialchars($filters['date_from']); ?>">
            <input type="hidden" name="date_to" value="<?php echo htmlspecialchars($filters['date_to']); ?>">
            <div class="table-bulk-toolbar" style="margin-bottom:10px;">
                <div class="table-bulk-left"><strong>Massen-PDF Export</strong> (ZIP mit Unterordnern nach Status/Kunde)</div>
                <div class="table-bulk-actions">
                    <button type="button" class="btn btn-sm btn-primary bulk-pdf-selected">Markierte exportieren</button>
                    <button type="submit" class="btn btn-sm btn-secondary">Gefilterte exportieren</button>
                </div>
            </div>
        </form>
        
        <div class="data-table-container">
            <table class="data-table" data-server-sort="1" data-list-entity="offers">
                <thead>
                    <tr>
                        <?php echo list_sort_th('Angebots-Nr.', 'number', $sort, $sortParams, ['data-db-field' => 'offer_number']); ?>
                        <?php echo list_sort_th('Kunde', 'customer', $sort, $sortParams); ?>
                        <?php echo list_sort_th('Titel', 'title', $sort, $sortParams, ['data-db-field' => 'title']); ?>
                        <?php echo list_sort_th('Datum', 'date', $sort, $sortParams, ['data-db-field' => 'created_at']); ?>
                        <?php echo list_sort_th('Gültig bis', 'valid', $sort, $sortParams, ['data-db-field' => 'valid_until']); ?>
                        <?php echo list_sort_th('Betrag', 'amount', $sort, $sortParams, ['data-db-field' => 'total_amount']); ?>
                        <?php echo list_sort_th('Status', 'status', $sort, $sortParams, ['data-db-field' => 'status']); ?>
                        <?php echo list_columns_heads($listColumnExtras); ?>
                        <th>Aktionen</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($offers)): ?>
                        <tr>
                            <td colspan="<?php echo 8 + count($listColumnExtras); ?>" class="text-center">Keine Angebote gefunden.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($offers as $offer): ?>
                            <tr data-doc-id="<?php echo (int)$offer['id']; ?>">
                                <td><?php echo htmlspecialchars($offer['offer_number']); ?></td>
                                <td><?php echo htmlspecialchars($offer['company_name'] ?? trim($offer['first_name'] . ' ' . $offer['last_name'])); ?></td>
                                <td><?php echo htmlspecialchars($offer['title'] ?? '-'); ?></td>
                                <td><?php echo date('d.m.Y', strtotime($offer['created_at'])); ?></td>
                                <td><?php echo $offer['valid_until'] ? date('d.m.Y', strtotime($offer['valid_until'])) : '-'; ?></td>
                                <td><?php echo number_format($offer['total_amount'], 2, ',', '.'); ?> €</td>
                                <td>
                                    <span class="status-badge status-<?php echo $offer['status']; ?>">
                                        <?php echo $statusLabels[$offer['status']] ?? $offer['status']; ?>
                                    </span>
                                </td>
                                <?php echo list_columns_cells($offer, $listColumnExtras); ?>
                                <td class="actions">
                                    <a href="view.php?id=<?php echo $offer['id']; ?>" class="<?php echo ui_action_btn_class('view'); ?>" ><?php echo ui_action_btn('view'); ?></a>
                                    <a href="form.php?id=<?php echo $offer['id']; ?>" class="<?php echo ui_action_btn_class('edit'); ?>" ><?php echo ui_action_btn('edit'); ?></a>
                                    <a href="copy.php?id=<?php echo $offer['id']; ?>" class="<?php echo ui_action_btn_class('copy'); ?>" ><?php echo ui_action_btn('copy'); ?></a>
                                    <?php if ($offer['status'] === 'accepted'): ?>
                                        <a href="convert.php?id=<?php echo $offer['id']; ?>" class="<?php echo ui_action_btn_class('convert'); ?>" title="In Auftrag umwandeln" onclick="return confirm('Angebot in Auftrag umwandeln?');"><?php echo ui_action_btn('convert'); ?></a>
                                    <?php endif; ?>
                                    <a href="print.php?id=<?php echo (int)$offer['id']; ?>" class="<?php echo ui_action_btn_class('print'); ?>" title="Druckansicht (HTML)" target="_blank" rel="noopener noreferrer"><?php echo ui_action_btn('print'); ?></a>
                                    <a href="../documents/pdf.php?type=offer&id=<?php echo (int)$offer['id']; ?>" class="<?php echo ui_action_btn_class('pdf'); ?>" title="PDF" target="_blank" rel="noopener noreferrer"><?php echo ui_action_btn('pdf'); ?></a>
                                    <?php document_mail_render_send_button('offer', (int) $offer['id'], true); ?>
                                    <a href="delete.php?id=<?php echo $offer['id']; ?>" class="<?php echo ui_action_btn_class('delete'); ?>" title="Löschen" onclick="return confirm('Möchten Sie dieses Angebot wirklich löschen?');"><?php echo ui_action_btn('delete'); ?></a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        
        <?php if ($totalPages > 1): ?>
            <div class="pagination">
                <?php if ($page > 1): ?>
                    <a href="?page=<?php echo $page - 1; ?>&<?php echo http_build_query($sortParams); ?>" class="btn btn-sm">← Zurück</a>
                <?php endif; ?>
                
                <span class="page-info">Seite <?php echo $page; ?> von <?php echo $totalPages; ?></span>
                
                <?php if ($page < $totalPages): ?>
                    <a href="?page=<?php echo $page + 1; ?>&<?php echo http_build_query($sortParams); ?>" class="btn btn-sm">Weiter →</a>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </main>
    
    <?php document_mail_render_assets(); ?>
    <?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>


