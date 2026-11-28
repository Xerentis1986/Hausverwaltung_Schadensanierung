<?php
/**
 * Zahlungsausgang buchen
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

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $allowedMethods = ['bank_transfer', 'cash', 'credit_card', 'paypal', 'other'];
    $rawMethod = trim((string) ($_POST['payment_method'] ?? 'bank_transfer'));
    $data = [
        'invoice_id' => null,
        'expense_id' => !empty($_POST['expense_id']) ? $_POST['expense_id'] : null,
        'amount' => floatval($_POST['amount']),
        'payment_date' => $_POST['payment_date'],
        'payment_method' => in_array($rawMethod, $allowedMethods, true) ? $rawMethod : 'other',
        'reference' => $_POST['reference'] ?? null,
        'notes' => $_POST['notes'] ?? null
    ];
    
    try {
        $cols = db()->fetchAll('SHOW COLUMNS FROM payments');
        $names = array_column($cols, 'Field');
        if (!in_array('expense_id', $names, true)) {
            db()->query('ALTER TABLE payments ADD COLUMN expense_id INT NULL');
        }
        if (!in_array('cashbook_id', $names, true)) {
            db()->query('ALTER TABLE payments ADD COLUMN cashbook_id INT NULL');
        }
        foreach ($cols as $col) {
            if (($col['Field'] ?? '') === 'invoice_id' && strtoupper((string) ($col['Null'] ?? '')) === 'NO') {
                db()->query('ALTER TABLE payments MODIFY invoice_id INT NULL');
            }
        }
        db()->insert('payments', $data);
        
        // Ausgabe als gebucht markieren wenn vorhanden
        if ($data['expense_id']) {
            db()->update('expenses', ['status' => 'booked'], 'id = ?', [$data['expense_id']]);
        }
        
        header('Location: index.php?success=Zahlung gebucht');
        exit;
    } catch (Exception $e) {
        $error = 'Fehler: ' . $e->getMessage();
    }
}

// Offene Ausgaben
$openExpenses = db()->fetchAll("SELECT id, expense_number, description, supplier_name, total_amount 
                                FROM expenses 
                                WHERE status IN ('draft', 'approved')
                                ORDER BY expense_date ASC");
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <title>Zahlungsausgang - CRM & ERP System</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
</head>
<body>
    <?php include __DIR__ . '/../../templates/header.php'; ?>
    <?php include __DIR__ . '/../../templates/navigation.php'; ?>
    
    <main class="main-content">
        <div class="page-header">
            <h1>💸 Zahlungsausgang buchen</h1>
            <a href="index.php" class="btn btn-secondary">← Zurück</a>
        </div>
        
        <?php if ($error): ?>
            <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>
        
        <form method="POST" action="">
            <div class="form-section">
                <div class="form-row">
                    <div class="form-group">
                        <label>Ausgabe (optional)</label>
                        <select name="expense_id">
                            <option value="">- Keine Ausgabe verknüpfen -</option>
                            <?php foreach ($openExpenses as $exp): ?>
                                <option value="<?php echo $exp['id']; ?>">
                                    <?php echo htmlspecialchars($exp['expense_number'] . ' - ' . $exp['description'] . ' (' . number_format($exp['total_amount'], 2, ',', '.') . ' €)'); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label>Betrag (€)</label>
                        <input type="number" name="amount" step="0.01" required>
                    </div>
                    <div class="form-group">
                        <label>Zahlungsdatum</label>
                        <input type="date" name="payment_date" value="<?php echo date('Y-m-d'); ?>" required>
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label>Zahlungsart</label>
                        <select name="payment_method" required>
                            <option value="bank_transfer">Banküberweisung</option>
                            <option value="cash">Bar</option>
                            <option value="credit_card">Kreditkarte</option>
                            <option value="paypal">PayPal</option>
                            <option value="other">Lastschrift</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Empfänger / Referenz</label>
                        <input type="text" name="reference" placeholder="z.B. Lieferantenname">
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
                <button type="submit" class="btn btn-danger">💸 Zahlung buchen</button>
            </div>
        </form>
    </main>
    
    <?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
