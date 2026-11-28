<?php
/**
 * Ausgabe Detailansicht
 * CRM & ERP System
 */

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/expense.class.php';

initDatabase();
Auth::requireLogin();

$expenseId = $_GET['id'] ?? null;

if (!$expenseId) {
    header('Location: index.php?error=Keine Ausgaben-ID');
    exit;
}

$expense = Expense::getById($expenseId);
if (!$expense) {
    header('Location: index.php?error=Ausgabe nicht gefunden');
    exit;
}

$statusLabels = ['draft' => 'Entwurf', 'approved' => 'Genehmigt', 'rejected' => 'Abgelehnt', 'booked' => 'Gebucht'];
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <title>Ausgabe - CRM & ERP</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
</head>
<body>
    <?php include __DIR__ . '/../../templates/header.php'; ?>
    <?php include __DIR__ . '/../../templates/navigation.php'; ?>
    
    <main class="main-content">
        <div class="page-header">
            <h1>Ausgabe <?php echo htmlspecialchars($expense['expense_number'] ?? ''); ?></h1>
            <div class="page-actions">
                <a href="index.php" class="btn btn-secondary">← Zurück</a>
            </div>
        </div>
        
        <div class="detail-grid">
            <div class="detail-card">
                <h3>Basisdaten</h3>
                <table class="detail-table">
                    <tr><th>Ausgabennummer:</th><td><?php echo htmlspecialchars($expense['expense_number'] ?? '-'); ?></td></tr>
                    <tr><th>Belegnummer:</th><td><?php echo htmlspecialchars($expense['receipt_number'] ?? '-'); ?></td></tr>
                    <tr><th>Status:</th><td><span class="status-badge status-<?php echo $expense['status']; ?>"><?php echo $statusLabels[$expense['status']] ?? $expense['status']; ?></span></td></tr>
                    <tr><th>Datum:</th><td><?php echo $expense['expense_date'] ? date('d.m.Y', strtotime($expense['expense_date'])) : '-'; ?></td></tr>
                    <tr><th>Kategorie:</th><td><?php echo htmlspecialchars($expense['category_name'] ?? $expense['category'] ?? '-'); ?></td></tr>
                    <tr>
                        <th>Zahlungsart:</th>
                        <td><?php echo (($expense['payment_method'] ?? 'bank_transfer') === 'cash') ? 'Bar' : 'Überweisung'; ?></td>
                    </tr>
                </table>
            </div>
            
            <div class="detail-card">
                <h3>Beträge</h3>
                <table class="detail-table">
                    <tr><th>Netto:</th><td><?php echo number_format($expense['amount'], 2, ',', '.'); ?> €</td></tr>
                    <tr><th>MwSt. (<?php echo $expense['tax_rate']; ?>%):</th><td><?php echo number_format($expense['tax_amount'], 2, ',', '.'); ?> €</td></tr>
                    <tr><th>Brutto:</th><td style="font-weight: bold;"><?php echo number_format($expense['total_amount'], 2, ',', '.'); ?> €</td></tr>
                </table>
            </div>
            
            <div class="detail-card">
                <h3>Lieferant</h3>
                <table class="detail-table">
                    <tr><th>Name:</th><td><?php
                        $supplierLabel = trim((string) ($expense['supplier_master_name'] ?? $expense['supplier_name'] ?? ''));
                        if ($supplierLabel === '') {
                            echo '–';
                        } elseif (!empty($expense['supplier_id'])) {
                            echo '<a href="../suppliers/view.php?id=' . (int) $expense['supplier_id'] . '">' . htmlspecialchars($supplierLabel) . '</a>';
                            if (!empty($expense['supplier_master_number'])) {
                                echo ' <span class="hint">(' . htmlspecialchars($expense['supplier_master_number']) . ')</span>';
                            }
                        } else {
                            echo htmlspecialchars($supplierLabel);
                        }
                    ?></td></tr>
                    <tr><th>USt-IdNr.:</th><td><?php echo htmlspecialchars($expense['supplier_vat_id'] ?? '-'); ?></td></tr>
                </table>
            </div>
        </div>
        
        <?php if ($expense['notes']): ?>
        <div class="detail-card full-width" style="margin-top: 20px;">
            <h3>Notizen</h3>
            <p><?php echo nl2br(htmlspecialchars($expense['notes'])); ?></p>
        </div>
        <?php endif; ?>
    </main>
    
    <?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>