<?php
/**
 * Mahnungen Übersicht
 * CRM & ERP System
 */

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../../includes/list_sort.php';
require_once __DIR__ . '/reminder.class.php';
require_once __DIR__ . '/../../modules/invoices/invoice.class.php';
require_once __DIR__ . '/../../includes/document_mail.php';

initDatabase();
Auth::requireLogin();

// Überfällige Rechnungen prüfen und aktualisieren
Invoice::checkOverdue();

$filters = [
    'status' => $_GET['status'] ?? 'sent',
    'level' => $_GET['level'] ?? ''
];
$sort = list_sort_from_request([
    'number' => 'r.reminder_number',
    'invoice' => 'i.invoice_number',
    'customer' => "COALESCE(NULLIF(TRIM(c.company_name), ''), CONCAT(IFNULL(c.last_name,''), ', ', IFNULL(c.first_name,'')))",
    'level' => 'r.reminder_level',
    'date' => 'r.reminder_date',
    'fee' => 'r.reminder_fee',
    'interest' => 'r.interest_amount',
    'total' => 'r.total_amount',
    'status' => 'r.status',
], 'date', 'desc');
$filters['order_sql'] = $sort['sql'];
$sortParams = list_sort_query_params($filters, $sort);

$page = max(1, intval($_GET['page'] ?? 1));
$limit = 20;
$offset = ($page - 1) * $limit;

$reminders = Reminder::getAll($filters, $limit, $offset);
$statistics = Reminder::getStatistics();

// Rechnungen die gemahnt werden sollten
$pendingInvoices = Reminder::checkInvoicesForReminder();

$success = $_GET['success'] ?? '';
$error = $_GET['error'] ?? '';

$levelNames = [
    1 => 'Erste Mahnung',
    2 => 'Zweite Mahnung',
    3 => 'Dritte Mahnung',
    4 => 'Inkasso'
];
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mahnungen - CRM & ERP System</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
</head>
<body>
    <?php include __DIR__ . '/../../templates/header.php'; ?>
    <?php include __DIR__ . '/../../templates/navigation.php'; ?>
    
    <main class="main-content">
        <div class="page-header">
            <h1>Mahnungen</h1>
        </div>
        
        <?php if ($success): ?>
            <div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div>
        <?php endif; ?>
        
        <?php if ($error): ?>
            <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>
        
        <!-- Statistik -->
        <div class="dashboard-stats" style="margin-bottom: 20px;">
            <div class="stat-card">
                <div class="stat-icon yellow">📨</div>
                <div class="stat-info">
                    <h4>Aktive Mahnungen</h4>
                    <p><?php echo $statistics['total']['count'] ?? 0; ?></p>
                    <small><?php echo number_format($statistics['total']['amount'] ?? 0, 2, ',', '.'); ?> €</small>
                </div>
            </div>
            
            <div class="stat-card">
                <div class="stat-icon red">⚠</div>
                <div class="stat-info">
                    <h4>Inkasso</h4>
                    <p><?php echo $statistics['escalated']['count'] ?? 0; ?></p>
                    <small><?php echo number_format($statistics['escalated']['amount'] ?? 0, 2, ',', '.'); ?> €</small>
                </div>
            </div>
        </div>
        
        <!-- Zu mahnende Rechnungen -->
        <?php if (!empty($pendingInvoices)): ?>
        <div class="detail-card full-width" style="margin-bottom: 20px;">
            <h3>Rechnungen zur Mahnung</h3>
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Rechnungs-Nr.</th>
                        <th>Kunde</th>
                        <th>Fällig seit</th>
                        <th>Tage überfällig</th>
                        <th>Offener Betrag</th>
                        <th>Aktuelle Mahnstufe</th>
                        <th>Aktionen</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($pendingInvoices as $invoice): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($invoice['invoice_number']); ?></td>
                            <td><?php echo htmlspecialchars($invoice['company_name']); ?></td>
                            <td><?php echo date('d.m.Y', strtotime($invoice['due_date'])); ?></td>
                            <td style="color: var(--danger-color); font-weight: 600;"><?php echo $invoice['days_overdue']; ?> Tage</td>
                            <td><?php echo number_format($invoice['total_amount'] - $invoice['paid_amount'], 2, ',', '.'); ?> €</td>
                            <td><?php echo $invoice['current_level']; ?>. Mahnung</td>
                            <td class="actions">
                                <a href="create.php?invoice_id=<?php echo $invoice['id']; ?>" class="btn btn-sm btn-warning">Mahnen</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
        
        <!-- Filter -->
        <div class="filter-bar">
            <form method="GET" action="">
                <?php echo list_sort_hidden_inputs($sort); ?>
                <div class="filter-group">
                    <select name="status">
                        <option value="">Alle Status</option>
                        <option value="sent" <?php echo $filters['status'] === 'sent' ? 'selected' : ''; ?>>Versendet</option>
                        <option value="paid" <?php echo $filters['status'] === 'paid' ? 'selected' : ''; ?>>Bezahlt</option>
                        <option value="escalated" <?php echo $filters['status'] === 'escalated' ? 'selected' : ''; ?>>Inkasso</option>
                    </select>
                </div>
                
                <div class="filter-group">
                    <select name="level">
                        <option value="">Alle Stufen</option>
                        <option value="1" <?php echo $filters['level'] === '1' ? 'selected' : ''; ?>>1. Mahnung</option>
                        <option value="2" <?php echo $filters['level'] === '2' ? 'selected' : ''; ?>>2. Mahnung</option>
                        <option value="3" <?php echo $filters['level'] === '3' ? 'selected' : ''; ?>>3. Mahnung</option>
                        <option value="4" <?php echo $filters['level'] === '4' ? 'selected' : ''; ?>>Inkasso</option>
                    </select>
                </div>
                
                <button type="submit" class="btn btn-secondary">Filtern</button>
                <a href="index.php" class="btn btn-link">Zurücksetzen</a>
            </form>
        </div>
        
        <!-- Mahnungen Liste -->
        <div class="data-table-container">
            <table class="data-table" data-server-sort="1">
                <thead>
                    <tr>
                        <?php echo list_sort_th('Mahnungs-Nr.', 'number', $sort, $sortParams); ?>
                        <?php echo list_sort_th('Rechnungs-Nr.', 'invoice', $sort, $sortParams); ?>
                        <?php echo list_sort_th('Kunde', 'customer', $sort, $sortParams); ?>
                        <?php echo list_sort_th('Stufe', 'level', $sort, $sortParams); ?>
                        <?php echo list_sort_th('Mahndatum', 'date', $sort, $sortParams); ?>
                        <?php echo list_sort_th('Mahngebühr', 'fee', $sort, $sortParams); ?>
                        <?php echo list_sort_th('Zinsen', 'interest', $sort, $sortParams); ?>
                        <?php echo list_sort_th('Gesamt', 'total', $sort, $sortParams); ?>
                        <?php echo list_sort_th('Status', 'status', $sort, $sortParams); ?>
                        <th>Aktionen</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($reminders)): ?>
                        <tr>
                            <td colspan="10" class="text-center">Keine Mahnungen gefunden.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($reminders as $reminder): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($reminder['reminder_number']); ?></td>
                                <td><?php echo htmlspecialchars($reminder['invoice_number']); ?></td>
                                <td><?php echo htmlspecialchars($reminder['company_name'] ?? trim($reminder['first_name'] . ' ' . $reminder['last_name'])); ?></td>
                                <td><?php echo $levelNames[$reminder['reminder_level']] ?? $reminder['reminder_level'] . '. Mahnung'; ?></td>
                                <td><?php echo date('d.m.Y', strtotime($reminder['reminder_date'])); ?></td>
                                <td><?php echo number_format($reminder['reminder_fee'], 2, ',', '.'); ?> €</td>
                                <td><?php echo number_format($reminder['interest_amount'], 2, ',', '.'); ?> €</td>
                                <td><?php echo number_format($reminder['total_amount'], 2, ',', '.'); ?> €</td>
                                <td>
                                    <span class="status-badge status-<?php echo $reminder['status']; ?>">
                                        <?php 
                                        $statusLabels = ['sent' => 'Versendet', 'paid' => 'Bezahlt', 'escalated' => 'Inkasso'];
                                        echo $statusLabels[$reminder['status']] ?? $reminder['status'];
                                        ?>
                                    </span>
                                </td>
                                <td class="actions">
                                    <a href="view.php?id=<?php echo $reminder['id']; ?>" class="<?php echo ui_action_btn_class('view'); ?>"><?php echo ui_action_btn('view'); ?></a>
                                    <a href="print.php?id=<?php echo (int)$reminder['id']; ?>" class="<?php echo ui_action_btn_class('print'); ?>" title="Druckansicht (HTML)" target="_blank" rel="noopener noreferrer"><?php echo ui_action_btn('print'); ?></a>
                                    <a href="../documents/pdf.php?type=reminder&id=<?php echo (int)$reminder['id']; ?>" class="<?php echo ui_action_btn_class('pdf'); ?>" ><?php echo ui_action_btn('pdf'); ?></a>
                                    <?php document_mail_render_send_button('reminder', (int) $reminder['id'], true); ?>
                                    <?php if ($reminder['status'] === 'sent'): ?>
                                        <a href="mark_paid.php?id=<?php echo $reminder['id']; ?>" class="<?php echo ui_action_btn_class('payment'); ?>" onclick="return confirm('Mahnung als bezahlt markieren?');"><?php echo ui_action_btn('payment'); ?></a>
                                        <?php if ($reminder['reminder_level'] < 4): ?>
                                            <a href="escalate.php?id=<?php echo $reminder['id']; ?>" class="btn btn-sm btn-danger" onclick="return confirm('An Inkasso übergeben?');">⚠</a>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </main>
    
    <?php document_mail_render_assets(); ?>
    <?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>


