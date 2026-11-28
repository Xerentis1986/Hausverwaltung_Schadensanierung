<?php
/**
 * Mahnung erstellen
 * CRM & ERP System
 */

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/reminder.class.php';
require_once __DIR__ . '/../../modules/invoices/invoice.class.php';

initDatabase();
Auth::requireLogin();

$invoiceId = $_GET['invoice_id'] ?? null;

if (!$invoiceId) {
    header('Location: index.php?error=Keine Rechnungs-ID angegeben');
    exit;
}

$invoice = Invoice::getById($invoiceId);

if (!$invoice) {
    header('Location: index.php?error=Rechnung nicht gefunden');
    exit;
}

$nextLevel = Reminder::getNextLevel($invoiceId);
$levels = Reminder::getLevels();

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $level = $_POST['level'] ?? null;
    $notes = $_POST['notes'] ?? '';
    $overrides = [];
    if (!empty($_POST['payment_due_date'])) {
        $overrides['payment_due_date'] = $_POST['payment_due_date'];
    }
    if (isset($_POST['reminder_fee']) && $_POST['reminder_fee'] !== '') {
        $overrides['reminder_fee'] = floatval(str_replace(',', '.', $_POST['reminder_fee']));
    }
    if (!empty($_POST['interest_manual']) && isset($_POST['interest_amount']) && $_POST['interest_amount'] !== '') {
        $overrides['interest_amount'] = floatval(str_replace(',', '.', $_POST['interest_amount']));
    }

    $result = Reminder::create($invoiceId, $level !== null ? (int)$level : null, $notes, $overrides);
    
    if ($result['success']) {
        header('Location: index.php?success=Mahnung erfolgreich erstellt');
        exit;
    } else {
        $error = $result['message'];
    }
}

$openAmount = $invoice['total_amount'] - $invoice['paid_amount'];
$daysOverdue = max(0, intval((time() - strtotime($invoice['due_date'])) / 86400));
$defaultPayUntil = date('Y-m-d', strtotime('+14 days'));
$previewPay = isset($_POST['payment_due_date']) ? $_POST['payment_due_date'] : $defaultPayUntil;
$letterPreview = Reminder::getStandardLetterBody(date('d.m.Y', strtotime($previewPay)));
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mahnung erstellen - CRM & ERP System</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
</head>
<body>
    <?php include __DIR__ . '/../../templates/header.php'; ?>
    <?php include __DIR__ . '/../../templates/navigation.php'; ?>
    
    <main class="main-content">
        <div class="page-header">
            <h1>Mahnung erstellen</h1>
            <a href="index.php" class="btn btn-secondary">← Zurück</a>
        </div>
        
        <?php if ($error): ?>
            <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>
        
        <div class="detail-grid">
            <!-- Rechnungsinfo -->
            <div class="detail-card">
                <h3>Rechnungsinformationen</h3>
                <table class="detail-table">
                    <tr>
                        <th>Rechnungs-Nr.:</th>
                        <td><?php echo htmlspecialchars($invoice['invoice_number']); ?></td>
                    </tr>
                    <tr>
                        <th>Kunde:</th>
                        <td><?php echo htmlspecialchars($invoice['company_name'] ?? trim($invoice['first_name'] . ' ' . $invoice['last_name'])); ?></td>
                    </tr>
                    <tr>
                        <th>Rechnungsdatum:</th>
                        <td><?php echo date('d.m.Y', strtotime($invoice['invoice_date'])); ?></td>
                    </tr>
                    <tr>
                        <th>Fällig am:</th>
                        <td><?php echo date('d.m.Y', strtotime($invoice['due_date'])); ?></td>
                    </tr>
                    <tr>
                        <th>Tage überfällig:</th>
                        <td style="color: var(--danger-color); font-weight: 600;"><?php echo $daysOverdue; ?> Tage</td>
                    </tr>
                    <tr>
                        <th>Rechnungsbetrag:</th>
                        <td><?php echo number_format($invoice['total_amount'], 2, ',', '.'); ?> €</td>
                    </tr>
                    <tr>
                        <th>Bereits bezahlt:</th>
                        <td><?php echo number_format($invoice['paid_amount'], 2, ',', '.'); ?> €</td>
                    </tr>
                    <tr>
                        <th>Offener Betrag:</th>
                        <td style="color: var(--danger-color); font-weight: 600;"><?php echo number_format($openAmount, 2, ',', '.'); ?> €</td>
                    </tr>
                </table>
            </div>
            
            <!-- Mahnung erstellen -->
            <div class="detail-card">
                <h3>Mahnung</h3>
                
                <form method="POST" action="">
                    <div class="form-group">
                        <label for="level">Mahnstufe</label>
                        <select id="level" name="level" class="form-control" required>
                            <?php foreach ($levels as $level): ?>
                                <option value="<?php echo $level['level']; ?>" <?php echo $level['level'] == $nextLevel['level'] ? 'selected' : ''; ?>>
                                    <?php echo $level['name']; ?> (<?php echo $level['days_after_due']; ?> Tage, <?php echo number_format($level['fee'], 2, ',', '.'); ?> € Gebühr)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label for="payment_due_date">Zahlungsziel (bis)</label>
                        <input type="date" id="payment_due_date" name="payment_due_date" value="<?php echo htmlspecialchars($defaultPayUntil); ?>" required>
                        <small class="hint">Frist für den Mahntext (PDF/E-Mail)</small>
                    </div>

                    <div class="form-group">
                        <label for="reminder_fee">Mahngebühr (€)</label>
                        <input type="number" step="0.01" min="0" id="reminder_fee" name="reminder_fee" value="<?php echo htmlspecialchars($nextLevel['fee'] ?? '0'); ?>">
                        <small class="hint">Leer lassen = Standard aus Mahnstufe</small>
                    </div>

                    <div class="form-group">
                        <label><input type="checkbox" name="interest_manual" value="1" id="interest_manual"> Verzugszinsen manuell setzen</label>
                        <input type="number" step="0.01" min="0" name="interest_amount" id="interest_amount" placeholder="nur wenn angehakt" style="margin-top:6px; max-width:200px;">
                    </div>

                    <div class="form-group">
                        <label for="notes">Interne Notizen</label>
                        <textarea id="notes" name="notes" rows="3" placeholder="Intern (nicht im Standard-Mahntext)"></textarea>
                    </div>

                    <div class="form-group" style="background:#f8f9fa;padding:12px;border-radius:6px;">
                        <strong>Vorschau Mahntext</strong>
                        <pre style="white-space:pre-wrap;font-size:0.9em;margin:8px 0 0;"><?php echo htmlspecialchars($letterPreview); ?></pre>
                    </div>
                    
                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary">Mahnung erstellen</button>
                        <a href="index.php" class="btn btn-secondary">Abbrechen</a>
                    </div>
                </form>
            </div>
        </div>
    </main>
    
    <?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>