<?php
/**
 * Ausgaben Übersicht
 * CRM & ERP System
 */

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../../includes/list_sort.php';
require_once __DIR__ . '/expense.class.php';
require_once __DIR__ . '/../projects/project.class.php';

try {
    initDatabase();
} catch (Exception $e) {
    die('<h2>Datenbank-Fehler</h2><p>' . htmlspecialchars($e->getMessage()) . '</p>');
}

Auth::requireLogin();

$filters = [
    'status' => $_GET['status'] ?? '',
    'category' => $_GET['category'] ?? '',
    'project_id' => $_GET['project_id'] ?? '',
    'date_from' => $_GET['date_from'] ?? date('Y-m-01'),
    'date_to' => $_GET['date_to'] ?? date('Y-m-d')
];
$sort = list_sort_from_request([
    'number' => 'e.expense_number',
    'receipt' => 'e.receipt_number',
    'supplier' => "COALESCE(NULLIF(TRIM(e.supplier_name), ''), '')",
    'date' => 'e.expense_date',
    'category' => 'e.category',
    'payment' => 'e.payment_method',
    'description' => 'e.description',
    'project' => 'p.name',
    'amount' => 'e.amount',
    'status' => 'e.status',
], 'date', 'desc');
$filters['order_sql'] = $sort['sql'];
$sortParams = list_sort_query_params($filters, $sort);

$page = intval($_GET['page'] ?? 1);
$limit = 25;
$offset = ($page - 1) * $limit;

$expenses = Expense::getAll($filters, $limit, $offset);
$totalCount = db()->fetchOne("SELECT COUNT(*) as count FROM expenses")['count'];
$totalPages = ceil($totalCount / $limit);

$categories = Expense::getCategories();
$projects = Project::getProjectsForSelect();

// Statistiken
$stats = Expense::getStats(date('Y'));

$success = $_GET['success'] ?? '';
$error = $_GET['error'] ?? '';
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ausgaben &amp; ER - CRM &amp; ERP System</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <style>
        .stats-cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 15px; margin-bottom: 20px; }
        .stat-card { background: #f8f9fa; padding: 15px; border-radius: 8px; text-align: center; }
        .stat-card h4 { margin: 0 0 10px 0; color: #666; font-size: 0.9em; }
        .stat-card .amount { font-size: 1.5em; font-weight: bold; color: #333; }
        .stat-card.total .amount { color: #28a745; }
        
        .filters { background: #f8f9fa; padding: 15px; border-radius: 8px; margin-bottom: 20px; }
        .filters form { display: flex; gap: 10px; flex-wrap: wrap; align-items: flex-end; }
        .filters .form-group { margin: 0; }
        .filters label { font-size: 0.85em; margin-bottom: 3px; }
        .filters input, .filters select { padding: 6px 10px; font-size: 0.9em; }
        
        .status-badge { display: inline-block; padding: 3px 10px; border-radius: 12px; font-size: 0.8em; }
        .status-draft { background: #ffc107; color: #000; }
        .status-approved { background: #17a2b8; color: #fff; }
        .status-booked { background: #28a745; color: #fff; }
        .status-rejected { background: #dc3545; color: #fff; }
        
        .receipt-icon { color: #007bff; font-size: 1.2em; }
    </style>
</head>
<body>
    <?php include __DIR__ . '/../../templates/header.php'; ?>
    <?php include __DIR__ . '/../../templates/navigation.php'; ?>
    
    <main class="main-content">
        <div class="page-header">
            <h1>💸 Ausgaben &amp; ER</h1>
            <div class="page-actions">
                <a href="transfer_list.php" class="btn btn-secondary">Überweisungsliste</a>
                <?php
                require_once __DIR__ . '/../../includes/upgrade_module_hooks.php';
                echo upgrade_module_pro_link('datev', 'BMD-Export', ['from' => 'expenses', 'class' => 'btn btn-secondary']);
                ?>
                <a href="form.php" class="btn btn-primary">+ Neue Ausgabe</a>
            </div>
        </div>
        
        <?php if ($success): ?>
            <div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>
        
        <!-- Statistiken -->
        <div class="stats-cards">
            <div class="stat-card total">
                <h4>Gesamt <?php echo date('Y'); ?></h4>
                <div class="amount"><?php echo number_format($stats['total_amount'] ?? 0, 2, ',', '.'); ?> €</div>
            </div>
            <div class="stat-card">
                <h4>Gebucht</h4>
                <div class="amount"><?php echo number_format($stats['booked_amount'] ?? 0, 2, ',', '.'); ?> €</div>
            </div>
            <div class="stat-card">
                <h4>Genehmigt</h4>
                <div class="amount"><?php echo number_format($stats['approved_amount'] ?? 0, 2, ',', '.'); ?> €</div>
            </div>
            <div class="stat-card">
                <h4>Ausstehend</h4>
                <div class="amount"><?php echo number_format($stats['pending_amount'] ?? 0, 2, ',', '.'); ?> €</div>
            </div>
        </div>
        
        <!-- Filter -->
        <div class="filters">
            <form method="GET" action="">
                <?php echo list_sort_hidden_inputs($sort); ?>
                <div class="form-group">
                    <label>Status</label>
                    <select name="status">
                        <option value="">Alle</option>
                        <option value="draft" <?php echo $filters['status'] === 'draft' ? 'selected' : ''; ?>>Entwurf</option>
                        <option value="approved" <?php echo $filters['status'] === 'approved' ? 'selected' : ''; ?>>Genehmigt</option>
                        <option value="booked" <?php echo $filters['status'] === 'booked' ? 'selected' : ''; ?>>Gebucht</option>
                        <option value="rejected" <?php echo $filters['status'] === 'rejected' ? 'selected' : ''; ?>>Abgelehnt</option>
                    </select>
                </div>
                
                <div class="form-group">
                    <label>Kategorie</label>
                    <select name="category">
                        <option value="">Alle</option>
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?php echo htmlspecialchars($cat['name']); ?>" <?php echo $filters['category'] === $cat['name'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($cat['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="form-group">
                    <label>Projekt</label>
                    <select name="project_id">
                        <option value="">Alle</option>
                        <?php foreach ($projects as $project): ?>
                            <option value="<?php echo $project['id']; ?>" <?php echo $filters['project_id'] == $project['id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($project['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="form-group">
                    <label>Von</label>
                    <input type="date" name="date_from" value="<?php echo $filters['date_from']; ?>">
                </div>
                
                <div class="form-group">
                    <label>Bis</label>
                    <input type="date" name="date_to" value="<?php echo $filters['date_to']; ?>">
                </div>
                
                <button type="submit" class="btn btn-secondary">Filtern</button>
                <a href="index.php" class="btn btn-link">Zurücksetzen</a>
            </form>
        </div>
        
        <!-- Tabelle -->
            <table class="data-table" data-server-sort="1">
                <thead>
                    <tr>
                        <?php echo list_sort_th('Nummer', 'number', $sort, $sortParams); ?>
                        <?php echo list_sort_th('Beleg-Nr.', 'receipt', $sort, $sortParams); ?>
                        <?php echo list_sort_th('Lieferant', 'supplier', $sort, $sortParams); ?>
                        <?php echo list_sort_th('Datum', 'date', $sort, $sortParams); ?>
                        <?php echo list_sort_th('Kategorie', 'category', $sort, $sortParams); ?>
                        <?php echo list_sort_th('Zahlungsart', 'payment', $sort, $sortParams); ?>
                        <?php echo list_sort_th('Beschreibung', 'description', $sort, $sortParams); ?>
                        <?php echo list_sort_th('Projekt', 'project', $sort, $sortParams); ?>
                        <?php echo list_sort_th('Betrag', 'amount', $sort, $sortParams); ?>
                        <?php echo list_sort_th('Status', 'status', $sort, $sortParams); ?>
                        <th>Beleg</th>
                        <th>Aktionen</th>
                    </tr>
                </thead>
            <tbody>
                <?php foreach ($expenses as $expense): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($expense['expense_number']); ?></td>
                        <td><?php echo htmlspecialchars($expense['receipt_number'] ?? '-'); ?></td>
                        <td><?php
                            $supplierLabel = trim((string) ($expense['supplier_master_name'] ?? $expense['supplier_name'] ?? ''));
                            if ($supplierLabel === '') {
                                echo '–';
                            } elseif (!empty($expense['supplier_id'])) {
                                echo '<a href="../suppliers/view.php?id=' . (int) $expense['supplier_id'] . '">' . htmlspecialchars($supplierLabel) . '</a>';
                            } else {
                                echo htmlspecialchars($supplierLabel);
                            }
                        ?></td>
                        <td><?php echo date('d.m.Y', strtotime($expense['expense_date'])); ?></td>
                        <td><?php echo htmlspecialchars($expense['category']); ?></td>
                        <td>
                            <?php
                            $paymentMethodLabel = ($expense['payment_method'] ?? 'bank_transfer') === 'cash'
                                ? 'Bar'
                                : 'Überweisung';
                            echo htmlspecialchars($paymentMethodLabel);
                            ?>
                        </td>
                        <td><?php echo htmlspecialchars($expense['description']); ?></td>
                        <td><?php echo $expense['project_name'] ? htmlspecialchars($expense['project_number'] . ' - ' . $expense['project_name']) : '-'; ?></td>
                        <td style="text-align: right;"><?php echo number_format($expense['total_amount'], 2, ',', '.'); ?> €</td>
                        <td>
                            <span class="status-badge status-<?php echo $expense['status']; ?>">
                                <?php 
                                $statusLabels = ['draft' => 'Entwurf', 'approved' => 'Genehmigt', 'booked' => 'Gebucht', 'rejected' => 'Abgelehnt'];
                                echo $statusLabels[$expense['status']] ?? $expense['status']; 
                                ?>
                            </span>
                        </td>
                        <td style="text-align: center;">
                            <?php if ($expense['receipt_path']): ?>
                                <a href="../../<?php echo htmlspecialchars($expense['receipt_path']); ?>" target="_blank" class="receipt-icon" title="Beleg anzeigen">📎</a>
                            <?php else: ?>
                                -
                            <?php endif; ?>
                        </td>
                        <td class="actions">
                            <a href="form.php?id=<?php echo $expense['id']; ?>" class="<?php echo ui_action_btn_class('edit'); ?>"><?php echo ui_action_btn('edit'); ?></a>
                            <?php if (Auth::isAdmin()): ?>
                                <a href="delete.php?id=<?php echo $expense['id']; ?>" class="<?php echo ui_action_btn_class('delete'); ?>" onclick="return confirm('Löschen?')"><?php echo ui_action_btn('delete'); ?></a>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        
        <!-- Pagination -->
        <?php if ($totalPages > 1): ?>
            <div class="pagination">
                <?php if ($page > 1): ?>
                    <a href="?page=<?php echo $page - 1; ?>&<?php echo http_build_query($sortParams); ?>" class="btn btn-sm">←</a>
                <?php endif; ?>
                
                <span>Seite <?php echo $page; ?> von <?php echo $totalPages; ?></span>
                
                <?php if ($page < $totalPages): ?>
                    <a href="?page=<?php echo $page + 1; ?>&<?php echo http_build_query($sortParams); ?>" class="btn btn-sm">→</a>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </main>
    
    <?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
