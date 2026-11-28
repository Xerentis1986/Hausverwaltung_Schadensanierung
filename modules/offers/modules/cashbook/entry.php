<?php
/**
 * Kassabuch Eintrag
 * CRM & ERP System
 */

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/cashbook.class.php';

try {
    initDatabase();
} catch (Exception $e) {
    die('<h2>Datenbank-Fehler</h2><p>' . htmlspecialchars($e->getMessage()) . '</p>');
}

Auth::requireLogin();

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $taxRate = floatval($_POST['tax_rate'] ?? 0);
    $amount = floatval($_POST['amount']);
    $taxAmount = round($amount * ($taxRate / 100), 2);
    $data = [
        'date' => $_POST['date'],
        'receipt_number' => trim((string)($_POST['receipt_number'] ?? '')),
        'description' => $_POST['description'],
        'type' => $_POST['type'],
        'amount' => $amount,
        'tax_rate' => $taxRate,
        'tax_amount' => $taxAmount,
        'category' => $_POST['category'] ?? null,
        'user_id' => $_SESSION['user_id'],
        'notes' => $_POST['notes'] ?? null
    ];
    
    try {
        Cashbook::addEntry($data);
        header('Location: index.php?success=Eintrag erstellt');
        exit;
    } catch (Exception $e) {
        $error = 'Fehler: ' . $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <title>Kassabuch Eintrag - CRM & ERP System</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
</head>
<body>
    <?php include __DIR__ . '/../../templates/header.php'; ?>
    <?php include __DIR__ . '/../../templates/navigation.php'; ?>
    
    <main class="main-content">
        <div class="page-header">
            <h1>📒 Kassabuch Eintrag</h1>
            <a href="index.php" class="btn btn-secondary">← Zurück</a>
        </div>
        
        <?php if ($error): ?>
            <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>
        
        <form method="POST" action="">
            <div class="form-section">
                <div class="form-row">
                    <div class="form-group" style="flex: 0 0 150px;">
                        <label>Typ</label>
                        <select name="type" required>
                            <option value="income">Einnahme</option>
                            <option value="expense">Ausgabe</option>
                        </select>
                    </div>
                    <div class="form-group" style="flex: 0 0 200px;">
                        <label>Datum</label>
                        <input type="date" name="date" value="<?php echo date('Y-m-d'); ?>" required>
                    </div>
                    <div class="form-group">
                        <label>Belegnummer</label>
                        <input type="text" name="receipt_number" placeholder="z.B. K-001" required>
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label>Beschreibung</label>
                        <input type="text" name="description" placeholder="Was wurde ein-/ausgezahlt?" required>
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group" style="flex: 0 0 200px;">
                        <label>Betrag (€)</label>
                        <input type="number" name="amount" step="0.01" required>
                    </div>
                    <div class="form-group" style="flex: 0 0 200px;">
                        <label>Steuersatz (%)</label>
                        <input type="number" name="tax_rate" step="0.01" value="0">
                    </div>
                    <div class="form-group">
                        <label>Kategorie</label>
                        <input type="text" name="category" placeholder="z.B. Verkauf, Betriebsausgabe">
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
                <button type="submit" class="btn btn-primary">💾 Speichern</button>
            </div>
        </form>
    </main>
    
    <?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
