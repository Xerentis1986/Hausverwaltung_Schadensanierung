<?php
/**
 * Zahlungsmanagement - Übersicht
 * CRM & ERP System
 */

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../../includes/list_sort.php';
require_once __DIR__ . '/../settings/settings.class.php';

try {
    initDatabase();
} catch (Exception $e) {
    die('<h2>Datenbank-Fehler</h2><p>' . htmlspecialchars($e->getMessage()) . '</p>');
}

Auth::requireLogin();

$error = '';

function ensureOutgoingPaymentColumn(): void {
    try {
        $cols = db()->fetchAll('SHOW COLUMNS FROM payments');
        $names = array_column($cols, 'Field');
        if (!in_array('expense_id', $names, true)) {
            db()->query('ALTER TABLE payments ADD COLUMN expense_id INT NULL');
            $names[] = 'expense_id';
        }
        if (!in_array('cashbook_id', $names, true)) {
            db()->query('ALTER TABLE payments ADD COLUMN cashbook_id INT NULL');
        }
        foreach ($cols as $col) {
            if (($col['Field'] ?? '') === 'invoice_id' && strtoupper((string) ($col['Null'] ?? '')) === 'NO') {
                db()->query('ALTER TABLE payments MODIFY invoice_id INT NULL');
            }
        }
    } catch (Throwable $e) {
        error_log('payments schema: ' . $e->getMessage());
    }
}

ensureOutgoingPaymentColumn();

function recalcInvoicePaymentState($invoiceId) {
    $invoiceId = (int)$invoiceId;
    if ($invoiceId <= 0) {
        return;
    }
    $invoice = db()->fetchOne("SELECT id, total_amount, due_date, status FROM invoices WHERE id = ?", [$invoiceId]);
    if (!$invoice) {
        return;
    }
    $sumRow = db()->fetchOne("SELECT COALESCE(SUM(amount), 0) AS total_paid, MAX(payment_date) AS last_payment_date FROM payments WHERE invoice_id = ?", [$invoiceId]);
    $paidAmount = floatval($sumRow['total_paid'] ?? 0);
    $totalAmount = floatval($invoice['total_amount'] ?? 0);
    $lastPaymentDate = $sumRow['last_payment_date'] ?? null;

    if ($paidAmount >= $totalAmount && $totalAmount > 0) {
        $newStatus = 'paid';
        $newPaidDate = $lastPaymentDate ?: date('Y-m-d');
    } elseif ($paidAmount > 0) {
        $newStatus = 'partially_paid';
        $newPaidDate = null;
    } else {
        $isOverdue = !empty($invoice['due_date']) && strtotime((string)$invoice['due_date']) < strtotime(date('Y-m-d'));
        $newStatus = $isOverdue ? 'overdue' : 'sent';
        $newPaidDate = null;
    }

    db()->update('invoices', [
        'paid_amount' => $paidAmount,
        'status' => $newStatus,
        'paid_date' => $newPaidDate
    ], 'id = ?', [$invoiceId]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_payment'])) {
    $paymentId = intval($_POST['payment_id'] ?? 0);
    if ($paymentId <= 0) {
        $error = 'Ungültige Zahlung.';
    } else {
        try {
            db()->beginTransaction();
            $payment = db()->fetchOne("SELECT * FROM payments WHERE id = ?", [$paymentId]);
            if (!$payment) {
                throw new Exception('Zahlung nicht gefunden.');
            }

            $amount = floatval($_POST['amount'] ?? 0);
            $paymentDate = trim((string)($_POST['payment_date'] ?? ''));
            $paymentMethod = trim((string)($_POST['payment_method'] ?? ''));
            $reference = trim((string)($_POST['reference'] ?? ''));
            $notes = trim((string)($_POST['notes'] ?? ''));

            if ($amount <= 0) {
                throw new Exception('Betrag muss größer als 0 sein.');
            }
            if ($paymentDate === '') {
                throw new Exception('Bitte Zahlungsdatum angeben.');
            }
            if ($paymentMethod === '') {
                $paymentMethod = 'bank_transfer';
            }

            db()->update('payments', [
                'amount' => $amount,
                'payment_date' => $paymentDate,
                'payment_method' => $paymentMethod,
                'reference' => ($reference !== '' ? $reference : null),
                'notes' => ($notes !== '' ? $notes : null),
            ], 'id = ?', [$paymentId]);

            if (!empty($payment['invoice_id'])) {
                recalcInvoicePaymentState((int)$payment['invoice_id']);
            }

            db()->commit();
            header('Location: index.php?success=Zahlung aktualisiert');
            exit;
        } catch (Exception $e) {
            if (db()->inTransaction()) {
                db()->rollback();
            }
            $error = 'Fehler beim Aktualisieren: ' . $e->getMessage();
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_payment'])) {
    $paymentId = intval($_POST['payment_id'] ?? 0);
    if ($paymentId <= 0) {
        $error = 'Ungültige Zahlung.';
    } else {
        try {
            db()->beginTransaction();

            $payment = db()->fetchOne("SELECT * FROM payments WHERE id = ?", [$paymentId]);
            if (!$payment) {
                throw new Exception('Zahlung nicht gefunden.');
            }

            db()->delete('payments', 'id = ?', [$paymentId]);

            // Falls Zahlung zu Rechnung gehört: paid_amount und Status neu berechnen
            if (!empty($payment['invoice_id'])) {
                recalcInvoicePaymentState((int)$payment['invoice_id']);
            }

            // Falls Zahlung zu Ausgabe gehört: bei letzter Zahlung wieder auf "approved"
            if (!empty($payment['expense_id'])) {
                $expenseId = (int)$payment['expense_id'];
                $remaining = db()->fetchOne("SELECT COUNT(*) AS cnt FROM payments WHERE expense_id = ?", [$expenseId]);
                $remainingCount = intval($remaining['cnt'] ?? 0);
                if ($remainingCount === 0) {
                    db()->query("UPDATE expenses SET status = 'approved' WHERE id = ? AND status = 'booked'", [$expenseId]);
                }
            }

            db()->commit();
            header('Location: index.php?success=Zahlung gelöscht');
            exit;
        } catch (Exception $e) {
            db()->rollback();
            $error = 'Fehler beim Löschen: ' . $e->getMessage();
        }
    }
}

$filters = [
    'type' => $_GET['type'] ?? '',
    'date_from' => $_GET['date_from'] ?? '',
    'date_to' => $_GET['date_to'] ?? '',
    'invoice_status' => $_GET['invoice_status'] ?? '',
    'invoice_search' => trim((string)($_GET['invoice_search'] ?? ''))
];

$paySort = list_sort_from_request([
    'date' => 'p.payment_date',
    'type' => 'CASE WHEN p.invoice_id IS NOT NULL THEN 0 ELSE 1 END',
    'reference' => "COALESCE(i.invoice_number, e.expense_number, p.reference, '')",
    'party' => "COALESCE(c.company_name, e.description, '')",
    'method' => 'p.payment_method',
    'amount' => 'p.amount',
], 'date', 'desc');
$invSort = list_sort_from_request([
    'number' => 'i.invoice_number',
    'customer' => 'c.company_name',
    'date' => 'COALESCE(i.invoice_date, i.created_at)',
    'due' => 'i.due_date',
    'total' => 'i.total_amount',
    'paid' => 'i.paid_amount',
    'open' => '(i.total_amount - COALESCE(i.paid_amount, 0))',
    'status' => 'i.status',
], 'date', 'desc', 'inv_sort', 'inv_dir');
$sortParams = list_sort_query_params($filters, $paySort);
$sortParams = list_sort_query_params($sortParams, $invSort);

// Zahlungen laden
$sql = "SELECT p.*, i.invoice_number, i.customer_id, c.company_name as customer_name,
               e.expense_number, e.description as expense_description
        FROM payments p
        LEFT JOIN invoices i ON p.invoice_id = i.id
        LEFT JOIN customers c ON i.customer_id = c.id
        LEFT JOIN expenses e ON p.expense_id = e.id
        WHERE 1=1";
$params = [];
if ($filters['date_from'] !== '') {
    $sql .= " AND p.payment_date >= ?";
    $params[] = $filters['date_from'];
}
if ($filters['date_to'] !== '') {
    $sql .= " AND p.payment_date <= ?";
    $params[] = $filters['date_to'];
}
$sql .= " ORDER BY {$paySort['sql']}, p.id DESC";
$payments = db()->fetchAll($sql, $params);

// Statistiken
$statsWhere = " WHERE 1=1";
$statsParams = [];
if ($filters['date_from'] !== '') {
    $statsWhere .= " AND payment_date >= ?";
    $statsParams[] = $filters['date_from'];
}
if ($filters['date_to'] !== '') {
    $statsWhere .= " AND payment_date <= ?";
    $statsParams[] = $filters['date_to'];
}
$income = db()->fetchOne("SELECT SUM(amount) as total FROM payments " . $statsWhere . " AND invoice_id IS NOT NULL", $statsParams);
$expensePayments = db()->fetchOne("SELECT SUM(amount) as total FROM payments " . $statsWhere . " AND expense_id IS NOT NULL", $statsParams);

$balance = ($income['total'] ?? 0) - ($expensePayments['total'] ?? 0);

$allInvoicesSql = "SELECT i.*, c.company_name as customer_name,
                          (i.total_amount - COALESCE(i.paid_amount, 0)) AS open_amount
                   FROM invoices i
                   LEFT JOIN customers c ON i.customer_id = c.id
                   WHERE 1=1";
$allInvoicesParams = [];
if ($filters['invoice_status'] !== '') {
    $allInvoicesSql .= " AND i.status = ?";
    $allInvoicesParams[] = $filters['invoice_status'];
}
if ($filters['invoice_search'] !== '') {
    $allInvoicesSql .= " AND (i.invoice_number LIKE ? OR i.title LIKE ? OR c.company_name LIKE ?)";
    $s = '%' . $filters['invoice_search'] . '%';
    $allInvoicesParams[] = $s;
    $allInvoicesParams[] = $s;
    $allInvoicesParams[] = $s;
}
$allInvoicesSql .= " ORDER BY {$invSort['sql']}, i.id DESC";
$allInvoices = db()->fetchAll($allInvoicesSql, $allInvoicesParams);

// Offene Rechnungen
$openInvoices = db()->fetchAll("SELECT i.*, c.company_name as customer_name 
                                FROM invoices i 
                                LEFT JOIN customers c ON i.customer_id = c.id 
                                WHERE i.status IN ('sent', 'partially_paid', 'overdue')
                                AND i.total_amount > i.paid_amount
                                ORDER BY i.due_date ASC 
                                LIMIT 10");

$success = $_GET['success'] ?? '';
$errorGet = trim((string)($_GET['error'] ?? ''));
if ($errorGet !== '') {
    $error = $error === '' ? $errorGet : ($error . ' ' . $errorGet);
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Zahlungsmanagement - CRM & ERP System</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <style>
        .stats-cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 15px; margin-bottom: 20px; }
        .stat-card { background: #f8f9fa; padding: 15px; border-radius: 8px; text-align: center; }
        .stat-card h4 { margin: 0 0 10px 0; color: #666; font-size: 0.9em; }
        .stat-card .amount { font-size: 1.5em; font-weight: bold; }
        .stat-card.income .amount { color: #28a745; }
        .stat-card.expense .amount { color: #dc3545; }
        .stat-card.balance .amount { color: #007bff; }
        
        .filters { background: #f8f9fa; padding: 15px; border-radius: 8px; margin-bottom: 20px; }
        .filters form { display: flex; gap: 10px; flex-wrap: wrap; align-items: flex-end; }
        
        .section { margin-bottom: 30px; }
        .section h3 { border-bottom: 2px solid #007bff; padding-bottom: 10px; margin-bottom: 15px; }
        
        .type-income { color: #28a745; }
        .type-expense { color: #dc3545; }
    </style>
</head>
<body>
    <?php include __DIR__ . '/../../templates/header.php'; ?>
    <?php include __DIR__ . '/../../templates/navigation.php'; ?>
    
    <main class="main-content">
        <div class="page-header">
            <h1>💰 Zahlungsmanagement</h1>
            <div>
                <a href="income.php" class="btn btn-success">+ Eingang buchen</a>
                <a href="expense.php" class="btn btn-danger">+ Ausgang buchen</a>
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
            <div class="stat-card income">
                <h4>Einnahmen</h4>
                <div class="amount"><?php echo number_format($income['total'] ?? 0, 2, ',', '.'); ?> €</div>
            </div>
            <div class="stat-card expense">
                <h4>Ausgaben</h4>
                <div class="amount"><?php echo number_format($expensePayments['total'] ?? 0, 2, ',', '.'); ?> €</div>
            </div>
            <div class="stat-card balance">
                <h4>Saldo</h4>
                <div class="amount"><?php echo number_format($balance, 2, ',', '.'); ?> €</div>
            </div>
        </div>
        
        <!-- Filter -->
        <div class="filters">
            <form method="GET" action="">
                <?php echo list_sort_hidden_inputs($paySort); ?>
                <?php echo list_sort_hidden_inputs($invSort); ?>
                <div class="form-group">
                    <label>Von</label>
                    <input type="date" name="date_from" value="<?php echo $filters['date_from']; ?>">
                </div>
                <div class="form-group">
                    <label>Bis</label>
                    <input type="date" name="date_to" value="<?php echo $filters['date_to']; ?>">
                </div>
                <div class="form-group">
                    <label>Rechnungsstatus</label>
                    <select name="invoice_status">
                        <option value="">Alle</option>
                        <option value="draft" <?php echo $filters['invoice_status'] === 'draft' ? 'selected' : ''; ?>>Entwurf</option>
                        <option value="sent" <?php echo $filters['invoice_status'] === 'sent' ? 'selected' : ''; ?>>Versendet</option>
                        <option value="partially_paid" <?php echo $filters['invoice_status'] === 'partially_paid' ? 'selected' : ''; ?>>Teilweise bezahlt</option>
                        <option value="paid" <?php echo $filters['invoice_status'] === 'paid' ? 'selected' : ''; ?>>Bezahlt</option>
                        <option value="overdue" <?php echo $filters['invoice_status'] === 'overdue' ? 'selected' : ''; ?>>Überfällig</option>
                        <option value="cancelled" <?php echo $filters['invoice_status'] === 'cancelled' ? 'selected' : ''; ?>>Storniert</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Rechnung suchen</label>
                    <input type="text" name="invoice_search" value="<?php echo htmlspecialchars($filters['invoice_search']); ?>" placeholder="Nr., Titel oder Kunde">
                </div>
                <button type="submit" class="btn btn-secondary">Filtern</button>
            </form>
        </div>
        
        <!-- Zahlungen -->
        <div class="section">
            <h3>📋 Zahlungen</h3>
            <table class="data-table" data-server-sort="1">
                <thead>
                    <tr>
                        <?php echo list_sort_th('Datum', 'date', $paySort, $sortParams); ?>
                        <?php echo list_sort_th('Typ', 'type', $paySort, $sortParams); ?>
                        <?php echo list_sort_th('Referenz', 'reference', $paySort, $sortParams); ?>
                        <?php echo list_sort_th('Kunde/Lieferant', 'party', $paySort, $sortParams); ?>
                        <?php echo list_sort_th('Methode', 'method', $paySort, $sortParams); ?>
                        <?php echo list_sort_th('Betrag', 'amount', $paySort, $sortParams); ?>
                        <th>Aktionen</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($payments)): ?>
                        <tr><td colspan="7">Keine Zahlungen gefunden.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($payments as $payment): ?>
                        <tr>
                            <td><?php echo !empty($payment['payment_date']) ? date('d.m.Y', strtotime($payment['payment_date'])) : '-'; ?></td>
                            <td>
                                <?php if ($payment['invoice_id']): ?>
                                    <span class="type-income">Eingang</span>
                                <?php else: ?>
                                    <span class="type-expense">Ausgang</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($payment['invoice_id']): ?>
                                    Rechnung <?php echo htmlspecialchars($payment['invoice_number']); ?>
                                <?php elseif ($payment['expense_id']): ?>
                                    Ausgabe <?php echo htmlspecialchars($payment['expense_number']); ?>
                                <?php else: ?>
                                    <?php echo htmlspecialchars($payment['reference'] ?? '-'); ?>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php echo htmlspecialchars($payment['customer_name'] ?? $payment['expense_description'] ?? '-'); ?>
                            </td>
                            <td><?php echo htmlspecialchars((string) ($payment['payment_method'] ?? '')); ?></td>
                            <td style="text-align: right; font-weight: bold;">
                                <?php echo number_format($payment['amount'], 2, ',', '.'); ?> €
                            </td>
                            <td class="actions">
                                <a href="edit.php?id=<?php echo (int)$payment['id']; ?>" class="<?php echo ui_action_btn_class('edit'); ?>"><?php echo ui_action_btn('edit'); ?></a>
                                <form method="POST" action="" onsubmit="return confirm('Zahlung wirklich löschen?');" style="display:inline;">
                                    <input type="hidden" name="payment_id" value="<?php echo (int)$payment['id']; ?>">
                                    <button type="submit" name="delete_payment" value="1" class="<?php echo ui_action_btn_class('delete'); ?>"><?php echo ui_action_btn('delete'); ?></button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <!-- Alle Rechnungen -->
        <div class="section">
            <h3>🧾 Alle Rechnungen (bezahlt, unbezahlt, etc.)</h3>
            <table class="data-table" data-server-sort="1">
                <thead>
                    <tr>
                        <?php echo list_sort_th('Rechnung', 'number', $invSort, $sortParams); ?>
                        <?php echo list_sort_th('Kunde', 'customer', $invSort, $sortParams); ?>
                        <?php echo list_sort_th('Datum', 'date', $invSort, $sortParams); ?>
                        <?php echo list_sort_th('Fällig', 'due', $invSort, $sortParams); ?>
                        <?php echo list_sort_th('Gesamt', 'total', $invSort, $sortParams); ?>
                        <?php echo list_sort_th('Bezahlt', 'paid', $invSort, $sortParams); ?>
                        <?php echo list_sort_th('Offen', 'open', $invSort, $sortParams); ?>
                        <?php echo list_sort_th('Status', 'status', $invSort, $sortParams); ?>
                        <th>Aktion</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($allInvoices)): ?>
                        <tr><td colspan="9">Keine Rechnungen gefunden.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($allInvoices as $inv): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($inv['invoice_number']); ?></td>
                            <td><?php echo htmlspecialchars($inv['customer_name'] ?? '-'); ?></td>
                            <td><?php echo !empty($inv['invoice_date']) ? date('d.m.Y', strtotime($inv['invoice_date'])) : '-'; ?></td>
                            <td><?php echo !empty($inv['due_date']) ? date('d.m.Y', strtotime($inv['due_date'])) : '-'; ?></td>
                            <td style="text-align:right;"><?php echo number_format((float)$inv['total_amount'], 2, ',', '.'); ?> €</td>
                            <td style="text-align:right;"><?php echo number_format((float)$inv['paid_amount'], 2, ',', '.'); ?> €</td>
                            <td style="text-align:right; font-weight:bold;"><?php echo number_format(max(0, (float)$inv['open_amount']), 2, ',', '.'); ?> €</td>
                            <td><?php echo htmlspecialchars((string)$inv['status']); ?></td>
                            <td class="actions">
                                <a href="../invoices/view.php?id=<?php echo (int)$inv['id']; ?>" class="<?php echo ui_action_btn_class('view'); ?>"><?php echo ui_action_btn('view'); ?></a>
                                <?php if (!in_array((string)$inv['status'], ['paid', 'cancelled'], true)): ?>
                                    <a href="income.php?invoice_id=<?php echo (int)$inv['id']; ?>&amount=<?php echo max(0, (float)$inv['open_amount']); ?>" class="btn btn-sm btn-success">Zahlung</a>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        
        <!-- Offene Rechnungen -->
        <div class="section">
            <h3>⚠ Offene Rechnungen</h3>
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Rechnung</th>
                        <th>Kunde</th>
                        <th>Rechnungsdatum</th>
                        <th>Fällig</th>
                        <th>Betrag</th>
                        <th>Offen</th>
                        <th>Aktion</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($openInvoices as $inv): 
                        $openAmount = $inv['total_amount'] - $inv['paid_amount'];
                        $isOverdue = !empty($inv['due_date']) && strtotime($inv['due_date']) < strtotime(date('Y-m-d'));
                    ?>
                        <tr <?php echo $isOverdue ? 'style="background: #fff3cd;"' : ''; ?>>
                            <td><?php echo htmlspecialchars((string) ($inv['invoice_number'] ?? '')); ?></td>
                            <td><?php echo htmlspecialchars((string) (($inv['customer_name'] ?? '') !== '' ? $inv['customer_name'] : '-')); ?></td>
                            <td><?php echo !empty($inv['invoice_date']) ? date('d.m.Y', strtotime($inv['invoice_date'])) : '-'; ?></td>
                            <td <?php echo $isOverdue ? 'style="color: #dc3545; font-weight: bold;"' : ''; ?>>
                                <?php echo !empty($inv['due_date']) ? date('d.m.Y', strtotime($inv['due_date'])) : '-'; ?>
                                <?php if ($isOverdue): ?> (überfällig)<?php endif; ?>
                            </td>
                            <td style="text-align: right;"><?php echo number_format($inv['total_amount'], 2, ',', '.'); ?> €</td>
                            <td style="text-align: right; font-weight: bold;"><?php echo number_format($openAmount, 2, ',', '.'); ?> €</td>
                            <td>
                                <a href="income.php?invoice_id=<?php echo $inv['id']; ?>&amount=<?php echo $openAmount; ?>" class="btn btn-sm btn-success">Zahlung</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </main>
    
    <?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
