<?php
/**
 * Zahlungseingang buchen
 * CRM & ERP System
 */

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../settings/settings.class.php';
require_once __DIR__ . '/../invoices/invoice.class.php';

try {
    initDatabase();
} catch (Exception $e) {
    die('<h2>Datenbank-Fehler</h2><p>' . htmlspecialchars($e->getMessage()) . '</p>');
}

Auth::requireLogin();

$invoiceId = $_GET['invoice_id'] ?? null;
$preAmount = $_GET['amount'] ?? '';

$invoice = null;
if ($invoiceId) {
    $invoice = db()->fetchOne("SELECT i.*, c.company_name FROM invoices i 
                               JOIN customers c ON i.customer_id = c.id 
                               WHERE i.id = ?", [$invoiceId]);
}

$openInvoices = db()->fetchAll("SELECT i.id, i.invoice_number, i.total_amount, i.paid_amount,
                                       (i.total_amount - i.paid_amount) as open_amount,
                                       c.company_name
                                FROM invoices i
                                JOIN customers c ON i.customer_id = c.id
                                WHERE i.status IN ('sent', 'partially_paid', 'overdue')
                                AND i.total_amount > i.paid_amount
                                ORDER BY i.due_date ASC");

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $invoiceIdPost = (int)($_POST['invoice_id'] ?? 0);
    $paymentDate = trim((string)($_POST['payment_date'] ?? ''));
    $rawMethod = trim((string)($_POST['payment_method'] ?? 'bank_transfer'));
    $reference = trim((string)($_POST['reference'] ?? ''));
    $hasSkonto = !empty($_POST['has_skonto']) && $_POST['has_skonto'] === '1';

    $allowedMethods = ['bank_transfer', 'cash', 'credit_card', 'paypal', 'other'];
    $paymentMethod = in_array($rawMethod, $allowedMethods, true) ? $rawMethod : 'other';

    if ($invoiceIdPost <= 0) {
        $error = 'Bitte eine Rechnung auswählen.';
    } elseif ($paymentDate === '') {
        $error = 'Bitte ein Zahlungsdatum angeben.';
    } else {
        try {
            if ($hasSkonto) {
                $actualAmount = floatval($_POST['actual_amount'] ?? 0);
                $skontoPercent = isset($_POST['skonto_percent']) && $_POST['skonto_percent'] !== ''
                    ? floatval($_POST['skonto_percent'])
                    : null;
                if ($actualAmount <= 0) {
                    throw new Exception('Bitte eine gültige einbezahlte Summe eingeben.');
                }
                $res = Invoice::addPaymentWithSkonto(
                    $invoiceIdPost,
                    $actualAmount,
                    $paymentDate,
                    $paymentMethod,
                    $reference,
                    $skontoPercent
                );
            } else {
                $amount = floatval($_POST['amount'] ?? 0);
                if ($amount <= 0) {
                    throw new Exception('Bitte einen gültigen Zahlungsbetrag eingeben.');
                }
                $res = Invoice::addPayment($invoiceIdPost, $amount, $paymentDate, $paymentMethod, $reference);
            }
            if (!empty($res['success'])) {
                header('Location: index.php?success=Zahlung gebucht');
                exit;
            }
            $error = $res['message'] ?? 'Zahlung konnte nicht gebucht werden.';
        } catch (Exception $e) {
            $error = 'Fehler: ' . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <title>Zahlungseingang - CRM & ERP System</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <style>
        .skonto-box {
            background: #f8f9fa;
            border-left: 4px solid #0049e6;
            padding: 15px;
            margin-bottom: 20px;
            border-radius: 4px;
        }
    </style>
</head>
<body>
    <?php include __DIR__ . '/../../templates/header.php'; ?>
    <?php include __DIR__ . '/../../templates/navigation.php'; ?>
    
    <main class="main-content">
        <div class="page-header">
            <h1>💰 Zahlungseingang buchen</h1>
            <a href="index.php" class="btn btn-secondary">← Zurück</a>
        </div>
        
        <?php if ($error): ?>
            <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>
        
        <form method="POST" action="">
            <div class="form-section">
                <div class="form-row">
                    <div class="form-group">
                        <label>Rechnung</label>
                        <select name="invoice_id" required>
                            <option value="">- Rechnung wählen -</option>
                            <?php foreach ($openInvoices as $inv): ?>
                                <option value="<?php echo $inv['id']; ?>" 
                                    <?php echo ($invoiceId == $inv['id']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($inv['invoice_number'] . ' - ' . $inv['company_name'] . ' (Offen: ' . number_format($inv['open_amount'], 2, ',', '.') . ' €)'); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="form-group" style="margin-bottom: 16px;">
                    <label style="display: flex; align-items: center; gap: 10px; cursor: pointer; font-weight: bold;">
                        <input type="checkbox" id="has_skonto" name="has_skonto" value="1" onchange="toggleSkonto()" style="width: 18px; height: 18px;">
                        Skonto abgezogen?
                    </label>
                </div>
                
                <div class="form-row" id="amount_row">
                    <div class="form-group">
                        <label>Betrag (€)</label>
                        <input type="number" name="amount" id="amount" step="0.01" 
                               value="<?php echo htmlspecialchars((string)$preAmount); ?>" required>
                    </div>
                    <div class="form-group">
                        <label>Zahlungsdatum</label>
                        <input type="date" name="payment_date" 
                               value="<?php echo date('Y-m-d'); ?>" required>
                    </div>
                </div>

                <div class="skonto-box" id="skonto_container" style="display: none;">
                    <div class="form-row">
                        <div class="form-group">
                            <label for="actual_amount">Tatsächlich einbezahlte Summe *</label>
                            <input type="number" id="actual_amount" name="actual_amount" step="0.01" min="0.01" oninput="calculateSkonto()">
                        </div>
                        <div class="form-group">
                            <label for="skonto_amount">Resultierender Skonto (als bezahlt ausgebucht)</label>
                            <input type="text" id="skonto_amount" readonly style="background: #e9ecef; font-weight: bold;">
                        </div>
                        <div class="form-group">
                            <label for="skonto_percent">Skonto in % (optional, auto wenn leer)</label>
                            <input type="number" id="skonto_percent" name="skonto_percent" step="0.01" placeholder="z. B. 2.00">
                        </div>
                    </div>
                    <small style="color:#6b7280;">Die Rechnung wird auf <strong>Bezahlt mit Skontoabzug</strong> gesetzt (wie bei der Rechnungs-Zahlung).</small>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label>Zahlungsart</label>
                        <select name="payment_method" required>
                            <option value="bank_transfer">Banküberweisung</option>
                            <option value="cash">Bar</option>
                            <option value="credit_card">Kreditkarte</option>
                            <option value="paypal">PayPal</option>
                            <option value="direct_debit">Lastschrift</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Referenz / Verwendungszweck</label>
                        <input type="text" name="reference" placeholder="z.B. Rechnungsnummer">
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label>Notizen</label>
                        <textarea name="notes" rows="3"></textarea>
                    </div>
                </div>
            </div>
            
            <div class="form-actions">
                <button type="submit" class="btn btn-success">✓ Zahlung buchen</button>
            </div>
        </form>
    </main>

    <script>
        function getSelectedOpenAmount() {
            const sel = document.querySelector('select[name="invoice_id"]');
            if (!sel || !sel.selectedOptions.length) return 0;
            const t = sel.selectedOptions[0].textContent || '';
            const m = t.match(/Offen:\s*([\d.,]+)\s*€/);
            if (!m || !m[1]) return 0;
            return parseFloat(m[1].replace(/\./g, '').replace(',', '.')) || 0;
        }

        function toggleSkonto() {
            const hasSkonto = document.getElementById('has_skonto').checked;
            const sContainer = document.getElementById('skonto_container');
            const amountRow = document.getElementById('amount_row');
            const amountInput = document.getElementById('amount');
            const actualInput = document.getElementById('actual_amount');

            if (hasSkonto) {
                sContainer.style.display = 'block';
                amountRow.style.display = 'none';
                if (actualInput && (!actualInput.value || parseFloat(actualInput.value) === 0)) {
                    const open = getSelectedOpenAmount();
                    actualInput.value = open > 0 ? open.toFixed(2) : '';
                }
                if (amountInput) amountInput.removeAttribute('required');
                if (actualInput) actualInput.setAttribute('required', 'required');
                calculateSkonto();
            } else {
                sContainer.style.display = 'none';
                amountRow.style.display = 'flex';
                if (amountInput) amountInput.setAttribute('required', 'required');
                if (actualInput) {
                    actualInput.removeAttribute('required');
                    actualInput.value = '';
                }
            }
        }

        function calculateSkonto() {
            const openAmount = getSelectedOpenAmount();
            const actual = parseFloat(document.getElementById('actual_amount').value) || 0;
            const diff = (openAmount - actual).toFixed(2);
            document.getElementById('skonto_amount').value = (diff > 0 ? diff : '0.00') + ' €';
        }

        document.addEventListener('DOMContentLoaded', function () {
            const sel = document.querySelector('select[name="invoice_id"]');
            if (sel) {
                sel.addEventListener('change', function () {
                    if (document.getElementById('has_skonto').checked) {
                        const actualInput = document.getElementById('actual_amount');
                        const open = getSelectedOpenAmount();
                        if (actualInput) actualInput.value = open > 0 ? open.toFixed(2) : '';
                        calculateSkonto();
                    }
                });
            }
        });
    </script>
    
    <?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
