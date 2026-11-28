<?php
/**
 * Zahlung erfassen
 * CRM & ERP System
 */

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/invoice.class.php';
require_once __DIR__ . '/../../includes/nav_return.php';

initDatabase();
Auth::requireLogin();

$invoiceId = $_GET['id'] ?? null;

if (!$invoiceId) {
    header('Location: index.php?error=Keine Rechnungs-ID');
    exit;
}

$invoice = Invoice::getById($invoiceId);
if (!$invoice) {
    header('Location: index.php?error=Rechnung nicht gefunden');
    exit;
}
if (($invoice['status'] ?? '') === 'cancelled') {
    nav_redirect('view.php?id=' . (int)$invoiceId);
}

$openAmount = $invoice['total_amount'] - $invoice['paid_amount'];
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $paymentDate = $_POST['payment_date'] ?? date('Y-m-d');
    $method = $_POST['payment_method'] ?? 'bank_transfer';
    $reference = $_POST['reference'] ?? '';
    
    $hasSkonto = isset($_POST['has_skonto']) && $_POST['has_skonto'] == '1';
    
    if ($hasSkonto) {
        $actualAmount = floatval($_POST['actual_amount'] ?? 0);
        $skontoPercent = floatval($_POST['skonto_percent'] ?? 0);
        
        if ($actualAmount <= 0) {
            $error = 'Bitte geben Sie eine gültige einbezahlte Summe ein.';
        } else {
            $res1 = Invoice::addPaymentWithSkonto($invoiceId, $actualAmount, $paymentDate, $method, $reference, $skontoPercent);
            if ($res1['success']) {
                nav_redirect('view.php?id=' . (int)$invoiceId . '&success=' . urlencode('Zahlung mit Skonto erfasst'));
            } else {
                $error = $res1['message'];
            }
        }
    } else {
        $amount = floatval($_POST['amount'] ?? 0);
        if ($amount <= 0) {
            $error = 'Bitte geben Sie einen gültigen Betrag ein.';
        } else {
            $result = Invoice::addPayment($invoiceId, $amount, $paymentDate, $method, $reference);
            if ($result['success']) {
                nav_redirect('view.php?id=' . (int)$invoiceId . '&success=' . urlencode('Zahlung erfasst'));
            } else {
                $error = $result['message'];
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <title>Zahlung erfassen - CRM & ERP</title>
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
            <h1>Zahlung erfassen</h1>
            <a href="<?php echo htmlspecialchars(nav_return_append('view.php?id=' . (int)$invoiceId), ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-secondary">← Zurück</a>
        </div>
        
        <?php if ($error): ?>
            <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>
        
        <div class="detail-card">
            <h3>Rechnungsinformationen</h3>
            <p>Rechnung: <?php echo htmlspecialchars($invoice['invoice_number']); ?></p>
            <p>Kunde: <?php echo htmlspecialchars($invoice['company_name'] ?? trim($invoice['first_name'] . ' ' . $invoice['last_name'])); ?></p>
            <p>Rechnungsbetrag: <?php echo number_format($invoice['total_amount'], 2, ',', '.'); ?> €</p>
            <p>Bereits bezahlt: <?php echo number_format($invoice['paid_amount'], 2, ',', '.'); ?> €</p>
            <p>Offener Betrag: <strong><?php echo number_format($openAmount, 2, ',', '.'); ?> €</strong></p>
        </div>
        
        <form method="POST" class="form-container" style="margin-top: 20px;">
            <?php echo nav_return_hidden_input(); ?>
            <div class="form-section">
                <h3>Zahlungsdetails</h3>
                
                <div class="form-group" style="margin-bottom: 20px;">
                    <label style="display: flex; align-items: center; gap: 10px; cursor: pointer; font-weight: bold; font-size: 1.1em;">
                        <input type="checkbox" id="has_skonto" name="has_skonto" value="1" onchange="toggleSkonto()" style="width: 20px; height: 20px;">
                        Skonto abgezogen?
                    </label>
                </div>
                
                <div class="form-row" id="amount_row">
                    <div class="form-group">
                        <label for="amount">Zahlungsbetrag *</label>
                        <input type="number" id="amount" name="amount" value="<?php echo $openAmount; ?>" step="0.01">
                    </div>
                </div>
                
                <div class="skonto-box" id="skonto_container" style="display: none;">
                    <div class="form-row">
                        <div class="form-group">
                            <label for="actual_amount">Tatsächlich einbezahlte Summe *</label>
                            <input type="number" id="actual_amount" name="actual_amount" value="<?php echo $openAmount; ?>" step="0.01" oninput="calculateSkonto()">
                        </div>
                        <div class="form-group">
                            <label for="skonto_amount">Resultierender Skonto (wird als bezahlt ausgebucht)</label>
                            <input type="text" id="skonto_amount" readonly style="background: #e9ecef; color: #495057; font-weight: bold;">
                        </div>
                        <div class="form-group">
                            <label for="skonto_percent">Skonto in % (optional, auto wenn leer)</label>
                            <input type="number" id="skonto_percent" name="skonto_percent" value="" step="0.01" placeholder="z. B. 2.00">
                        </div>
                    </div>
                    <small style="color:#6b7280;">Die Rechnung wird auf <strong>Bezahlt mit Skontoabzug</strong> gesetzt und ein Buchhaltungsvermerk automatisch hinterlegt.</small>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="payment_date">Zahlungsdatum</label>
                        <input type="date" id="payment_date" name="payment_date" value="<?php echo date('Y-m-d'); ?>">
                    </div>
                    <div class="form-group">
                        <label for="payment_method">Zahlungsmethode</label>
                        <select id="payment_method" name="payment_method">
                            <option value="bank_transfer">Überweisung</option>
                            <option value="cash">Bar</option>
                            <option value="credit_card">Kreditkarte</option>
                            <option value="paypal">PayPal</option>
                            <option value="other">Sonstiges</option>
                        </select>
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group" style="width: 100%;">
                        <label for="reference">Referenz</label>
                        <input type="text" id="reference" name="reference" placeholder="z.B. Transaktionsnummer">
                    </div>
                </div>
            </div>
            
            <div class="form-actions">
                <button type="submit" class="btn btn-primary">Zahlung speichern</button>
                <a href="<?php echo htmlspecialchars(nav_return_append('view.php?id=' . (int)$invoiceId), ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-secondary">Abbrechen</a>
            </div>
        </form>
    </main>
    
    <script>
        function toggleSkonto() {
            const hasSkonto = document.getElementById('has_skonto').checked;
            const sContainer = document.getElementById('skonto_container');
            const amountRow = document.getElementById('amount_row');
            
            if (hasSkonto) {
                sContainer.style.display = 'block';
                amountRow.style.display = 'none';
                calculateSkonto();
            } else {
                sContainer.style.display = 'none';
                amountRow.style.display = 'flex';
            }
        }
        
        function calculateSkonto() {
            const openAmount = <?php echo number_format($openAmount, 2, '.', ''); ?>;
            const actual = parseFloat(document.getElementById('actual_amount').value) || 0;
            const diff = (openAmount - actual).toFixed(2);
            document.getElementById('skonto_amount').value = (diff > 0 ? diff : 0) + ' €';
        }
    </script>
    
    
    <?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>