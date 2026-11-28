<?php
/**
 * Rechnung löschen - Admin-Bestätigung
 */

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../../db/trash_system.php';

try {
    initDatabase();
} catch (Exception $e) {
    die('<h2>Datenbank-Fehler</h2><p>' . htmlspecialchars($e->getMessage()) . '</p>');
}

Auth::requireLogin();

$invoiceId = isset($_GET['id']) ? intval($_GET['id']) : 0;

if ($invoiceId <= 0) {
    header('Location: index.php?error=Keine gültige Rechnungs-ID');
    exit;
}

// Rechnung laden
$invoice = db()->fetchOne("SELECT i.*, c.company_name, c.first_name, c.last_name 
                           FROM invoices i 
                           LEFT JOIN customers c ON i.customer_id = c.id 
                           WHERE i.id = ?", [$invoiceId]);

if (!$invoice) {
    header('Location: index.php?error=Rechnung nicht gefunden');
    exit;
}

$warnings = [];
$relatedInfo = [];

// Prüfen auf Zahlungen
$payments = db()->fetchAll("SELECT * FROM payments WHERE invoice_id = ?", [$invoiceId]);
if (!empty($payments)) {
    $totalPaid = array_sum(array_column($payments, 'amount'));
    $warnings[] = "Diese Rechnung hat " . count($payments) . " Zahlung(en) im Gesamtbetrag von " . number_format($totalPaid, 2, ',', '.') . " €.";
    $relatedInfo['payments'] = $payments;
}

// Prüfen auf Gutschrift (bei stornierten Rechnungen)
if ($invoice['status'] === 'cancelled') {
    $creditNote = db()->fetchOne("SELECT * FROM credit_notes WHERE invoice_id = ?", [$invoiceId]);
    if ($creditNote) {
        $warnings[] = "Es existiert eine Gutschrift (Nr.: " . $creditNote['credit_note_number'] . ") zu dieser Rechnung.";
        $relatedInfo['credit_note'] = $creditNote;
    }
}

$error = '';
$passwordRequired = TrashSystem::isDeletePasswordRequired();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $adminPassword = $_POST['admin_password'] ?? '';
    
    if (!TrashSystem::verifyAdminPassword($adminPassword)) {
        $error = 'Falsches Admin-Passwort!';
    } else {
        header('Location: delete_process.php?id=' . $invoiceId . '&confirmed=1');
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Rechnung löschen - Bestätigung</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <style>
        .warning-box { background: #fff3cd; border: 2px solid #ffc107; padding: 20px; margin: 20px 0; border-radius: 8px; }
        .danger-box { background: #f8d7da; border: 2px solid #dc3545; padding: 20px; margin: 20px 0; border-radius: 8px; }
    </style>
</head>
<body>
    <?php include __DIR__ . '/../../templates/header.php'; ?>
    <?php include __DIR__ . '/../../templates/navigation.php'; ?>
    
    <main class="main-content">
        <div class="page-header">
            <h1>⚠️ Rechnung löschen</h1>
        </div>
        
        <div class="danger-box">
            <h2>Sie sind dabei, folgende Rechnung zu löschen:</h2>
            <p><strong>Rechnungsnummer:</strong> <?php echo htmlspecialchars($invoice['invoice_number']); ?></p>
            <p><strong>Kunde:</strong> <?php echo htmlspecialchars($invoice['company_name'] ?? trim($invoice['first_name'] . ' ' . $invoice['last_name'])); ?></p>
            <p><strong>Betrag:</strong> <?php echo number_format($invoice['total_amount'], 2, ',', '.'); ?> €</p>
            <p><strong>Status:</strong> <?php echo $invoice['status']; ?></p>
        </div>
        
        <?php if (!empty($warnings)): ?>
            <div class="warning-box">
                <h3>⚠️ Hinweise:</h3>
                <ul>
                    <?php foreach ($warnings as $warning): ?>
                        <li><?php echo htmlspecialchars($warning); ?></li>
                    <?php endforeach; ?>
                </ul>
                <p><strong>Folgende Daten werden ebenfalls in den Papierkorb verschoben:</strong></p>
                <ul>
                    <?php if (isset($relatedInfo['payments'])): ?>
                        <li><?php echo count($relatedInfo['payments']); ?> Zahlung(en)</li>
                    <?php endif; ?>
                    <?php if (isset($relatedInfo['credit_note'])): ?>
                        <li>Gutschrift <?php echo htmlspecialchars($relatedInfo['credit_note']['credit_note_number']); ?></li>
                    <?php endif; ?>
                </ul>
            </div>
        <?php endif; ?>
        
        <?php if ($error): ?>
            <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>
        
        <form method="POST" action="" class="form-container">
            <div class="form-section">
                <?php if ($passwordRequired): ?>
                <h3>Admin-Bestätigung erforderlich</h3>
                <p>Um diese Rechnung zu löschen, geben Sie bitte das Admin-Passwort ein:</p>
                
                <div class="form-group">
                    <label for="admin_password">Admin-Passwort</label>
                    <input type="password" id="admin_password" name="admin_password" required autofocus>
                </div>
                <?php else: ?>
                <h3>Löschen bestätigen</h3>
                <p class="hint">Sie können ohne Passwort bestätigen.</p>
                <?php endif; ?>
            </div>
            
            <div class="form-actions">
                <button type="submit" class="<?php echo ui_action_btn_class('trash', false); ?>"><?php echo ui_action_btn('trash'); ?></button>
                <a href="index.php" class="btn btn-secondary">Abbrechen</a>
            </div>
        </form>
    </main>
    
    <?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
