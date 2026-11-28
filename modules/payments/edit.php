<?php
/**
 * Zahlung bearbeiten
 * CRM & ERP System
 */

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';

try {
    initDatabase();
} catch (Exception $e) {
    die('<h2>Datenbank-Fehler</h2><p>' . htmlspecialchars($e->getMessage()) . '</p>');
}

Auth::requireLogin();

function recalcInvoicePaymentStateForPaymentEdit($invoiceId) {
    $invoiceId = (int)$invoiceId;
    if ($invoiceId <= 0) {
        return;
    }
    $invoice = db()->fetchOne("SELECT id, total_amount, due_date FROM invoices WHERE id = ?", [$invoiceId]);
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
        'paid_date' => $newPaidDate,
    ], 'id = ?', [$invoiceId]);
}

$paymentId = (int)($_GET['id'] ?? $_POST['payment_id'] ?? 0);
if ($paymentId <= 0) {
    header('Location: index.php?error=Ungültige Zahlung');
    exit;
}

$payment = db()->fetchOne(
    "SELECT p.*, i.invoice_number, c.company_name AS customer_name, e.expense_number
     FROM payments p
     LEFT JOIN invoices i ON p.invoice_id = i.id
     LEFT JOIN customers c ON i.customer_id = c.id
     LEFT JOIN expenses e ON p.expense_id = e.id
     WHERE p.id = ?",
    [$paymentId]
);
if (!$payment) {
    header('Location: index.php?error=Zahlung nicht gefunden');
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $amount = floatval($_POST['amount'] ?? 0);
    $paymentDate = trim((string)($_POST['payment_date'] ?? ''));
    $paymentMethod = trim((string)($_POST['payment_method'] ?? ''));
    $reference = trim((string)($_POST['reference'] ?? ''));
    $notes = trim((string)($_POST['notes'] ?? ''));

    if ($amount <= 0) {
        $error = 'Betrag muss größer als 0 sein.';
    } elseif ($paymentDate === '') {
        $error = 'Bitte Zahlungsdatum angeben.';
    } else {
        try {
            db()->beginTransaction();

            db()->update('payments', [
                'amount' => $amount,
                'payment_date' => $paymentDate,
                'payment_method' => ($paymentMethod !== '' ? $paymentMethod : 'bank_transfer'),
                'reference' => ($reference !== '' ? $reference : null),
                'notes' => ($notes !== '' ? $notes : null),
            ], 'id = ?', [$paymentId]);

            if (!empty($payment['invoice_id'])) {
                recalcInvoicePaymentStateForPaymentEdit((int)$payment['invoice_id']);
            }

            db()->commit();
            header('Location: index.php?success=Zahlung aktualisiert');
            exit;
        } catch (Exception $e) {
            if (db()->inTransaction()) {
                db()->rollback();
            }
            $error = 'Fehler beim Speichern: ' . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <title>Zahlung bearbeiten - CRM & ERP</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
</head>
<body>
    <?php include __DIR__ . '/../../templates/header.php'; ?>
    <?php include __DIR__ . '/../../templates/navigation.php'; ?>

    <main class="main-content">
        <div class="page-header">
            <h1>Zahlung bearbeiten</h1>
            <a href="index.php" class="btn btn-secondary">← Zurück</a>
        </div>

        <?php if ($error): ?>
            <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>

        <div class="detail-card" style="margin-bottom: 20px;">
            <h3>Referenz</h3>
            <p>
                <?php if (!empty($payment['invoice_id'])): ?>
                    Rechnung <?php echo htmlspecialchars($payment['invoice_number'] ?? ''); ?> (<?php echo htmlspecialchars($payment['customer_name'] ?? '-'); ?>)
                <?php elseif (!empty($payment['expense_id'])): ?>
                    Ausgabe <?php echo htmlspecialchars($payment['expense_number'] ?? ''); ?>
                <?php else: ?>
                    Sonstige Zahlung
                <?php endif; ?>
            </p>
        </div>

        <form method="POST" class="form-container">
            <input type="hidden" name="payment_id" value="<?php echo (int)$payment['id']; ?>">
            <div class="form-section">
                <div class="form-row">
                    <div class="form-group">
                        <label for="amount">Betrag *</label>
                        <input type="number" step="0.01" min="0.01" id="amount" name="amount" value="<?php echo htmlspecialchars((string)$payment['amount']); ?>" required>
                    </div>
                    <div class="form-group">
                        <label for="payment_date">Zahlungsdatum *</label>
                        <input type="date" id="payment_date" name="payment_date" value="<?php echo htmlspecialchars((string)$payment['payment_date']); ?>" required>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label for="payment_method">Methode</label>
                        <select id="payment_method" name="payment_method">
                            <?php $method = (string)($payment['payment_method'] ?? 'bank_transfer'); ?>
                            <option value="bank_transfer" <?php echo $method === 'bank_transfer' ? 'selected' : ''; ?>>Überweisung</option>
                            <option value="cash" <?php echo $method === 'cash' ? 'selected' : ''; ?>>Bar</option>
                            <option value="credit_card" <?php echo $method === 'credit_card' ? 'selected' : ''; ?>>Kreditkarte</option>
                            <option value="paypal" <?php echo $method === 'paypal' ? 'selected' : ''; ?>>PayPal</option>
                            <option value="direct_debit" <?php echo $method === 'direct_debit' ? 'selected' : ''; ?>>Lastschrift</option>
                            <option value="other" <?php echo $method === 'other' ? 'selected' : ''; ?>>Sonstiges</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="reference">Referenz</label>
                        <input type="text" id="reference" name="reference" value="<?php echo htmlspecialchars((string)($payment['reference'] ?? '')); ?>">
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label for="notes">Notizen</label>
                        <textarea id="notes" name="notes" rows="4"><?php echo htmlspecialchars((string)($payment['notes'] ?? '')); ?></textarea>
                    </div>
                </div>
            </div>
            <div class="form-actions">
                <button type="submit" class="btn btn-primary">💾 Änderungen speichern</button>
                <a href="index.php" class="btn btn-secondary">Abbrechen</a>
            </div>
        </form>
    </main>

    <?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
