<?php
/**
 * Ausgabe löschen
 * CRM & ERP System
 */

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/expense.class.php';

try {
    initDatabase();
} catch (Exception $e) {
    die('<h2>Datenbank-Fehler</h2><p>' . htmlspecialchars($e->getMessage()) . '</p>');
}

Auth::requireLogin();
Auth::requireAdmin();

$expenseId = $_GET['id'] ?? null;

if (!$expenseId) {
    header('Location: index.php?error=Keine ID angegeben');
    exit;
}

$expense = Expense::getById($expenseId);

if (!$expense) {
    header('Location: index.php?error=Ausgabe nicht gefunden');
    exit;
}

// Löschen bestätigt
if (isset($_POST['confirm'])) {
    $result = Expense::delete($expenseId);
    if ($result['success']) {
        header('Location: index.php?success=Ausgabe in Papierkorb verschoben');
        exit;
    } else {
        header('Location: index.php?error=' . urlencode($result['message']));
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <title>Ausgabe löschen - CRM & ERP System</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <style>
        .warning-box { background: #fff3cd; border: 2px solid #ffc107; padding: 20px; border-radius: 8px; margin: 20px 0; }
        .expense-info { background: #f8f9fa; padding: 15px; border-radius: 8px; margin: 15px 0; }
    </style>
</head>
<body>
    <?php include __DIR__ . '/../../templates/header.php'; ?>
    <?php include __DIR__ . '/../../templates/navigation.php'; ?>
    
    <main class="main-content">
        <div class="page-header">
            <h1>🗑 Ausgabe löschen</h1>
        </div>
        
        <div class="warning-box">
            <h3>⚠️ Achtung!</h3>
            <p>Sie sind dabei, folgende Ausgabe in den Papierkorb zu verschieben:</p>
        </div>
        
        <div class="expense-info">
            <p><strong>Nummer:</strong> <?php echo htmlspecialchars($expense['expense_number']); ?></p>
            <p><strong>Datum:</strong> <?php echo date('d.m.Y', strtotime($expense['expense_date'])); ?></p>
            <p><strong>Beschreibung:</strong> <?php echo htmlspecialchars($expense['description']); ?></p>
            <p><strong>Betrag:</strong> <?php echo number_format($expense['total_amount'], 2, ',', '.'); ?> €</p>
            <p><strong>Status:</strong> <?php echo $expense['status']; ?></p>
        </div>
        
        <form method="POST" action="">
            <input type="hidden" name="confirm" value="1">
            
            <div class="form-actions">
                <button type="submit" class="<?php echo ui_action_btn_class('trash', false); ?>"><?php echo ui_action_btn('trash'); ?></button>
                <a href="index.php" class="btn btn-secondary">Abbrechen</a>
            </div>
        </form>
    </main>
    
    <?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
