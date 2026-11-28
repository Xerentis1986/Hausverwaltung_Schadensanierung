<?php
/**
 * Anruf zur Wartungsvereinbarung protokollieren
 */

require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/maintenance.class.php';

initDatabase();
Auth::requireLogin();

$reminderId = (int)($_GET['id'] ?? 0);
$reminder = MaintenanceManager::getReminderRowForActions($reminderId);

if (!$reminder) {
    header('Location: reminders.php?error=' . urlencode('Erinnerung nicht gefunden'));
    exit;
}

$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $notes = trim($_POST['call_notes'] ?? '');
    $response = $_POST['customer_response'] ?? 'no_response';
    $markCompleted = !empty($_POST['mark_completed']);

    db()->update('maintenance_reminders', [
        'phone_called_at' => date('Y-m-d H:i:s'),
        'phone_called_by' => $_SESSION['user_id'] ?? null,
        'phone_notes' => $notes,
        'customer_response' => $response,
        'updated_at' => date('Y-m-d H:i:s'),
    ], 'id = ?', [$reminderId]);

    db()->insert('reminder_logs', [
        'reminder_id' => $reminderId,
        'action' => 'phone_called',
        'action_by' => $_SESSION['user_id'] ?? null,
        'details' => 'Telefonat, Reaktion: ' . $response . ' — ' . $notes,
        'created_at' => date('Y-m-d H:i:s'),
    ]);

    if ($markCompleted) {
        MaintenanceManager::completeReminder($reminderId);
        $success = 'Anruf gespeichert und Erinnerung als erledigt markiert.';
    } else {
        $success = 'Anruf gespeichert. Sie können die Erinnerung später noch als erledigt markieren.';
    }
}

$customerName = trim(($reminder['salutation'] ?? '') . ' ' . ($reminder['first_name'] ?? '') . ' ' . ($reminder['last_name'] ?? ''));
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Anruf erfassen - CRM & ERP System</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
</head>
<body>
    <?php include __DIR__ . '/../../templates/header.php'; ?>
    <?php include __DIR__ . '/../../templates/navigation.php'; ?>

    <main class="main-content">
        <div class="page-header">
            <h1>Anruf erfassen</h1>
            <a href="reminders.php" class="btn btn-secondary">← Zurück</a>
        </div>

        <?php if ($success): ?>
            <div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div>
            <a href="reminders.php" class="btn btn-primary">Zur Übersicht</a>
        <?php else: ?>
            <div class="detail-grid">
                <div class="detail-card full-width">
                    <h3>Kunde & Anlage</h3>
                    <table class="detail-table">
                        <tr><th>Kunde</th><td><?php echo htmlspecialchars($customerName); ?></td></tr>
                        <tr><th>Telefon</th><td>
                            <strong style="font-size:1.1rem;"><?php echo htmlspecialchars($reminder['phone'] ?: 'Keine Nummer'); ?></strong>
                            <?php if (!empty($reminder['phone'])): ?>
                                <br><a href="tel:<?php echo htmlspecialchars(preg_replace('/\s+/', '', $reminder['phone'])); ?>">Jetzt wählen</a>
                            <?php endif; ?>
                        </td></tr>
                        <tr><th>E-Mail</th><td><?php echo htmlspecialchars($reminder['email'] ?? '–'); ?></td></tr>
                        <tr><th>Anlage</th><td><?php echo htmlspecialchars($reminder['equipment_name']); ?> (<?php echo htmlspecialchars($reminder['device_type']); ?>)</td></tr>
                    </table>
                </div>

                <div class="detail-card full-width">
                    <h3>Protokoll</h3>
                    <form method="post" action="" class="form-container">
                        <div class="form-group">
                            <label for="customer_response">Kundenreaktion</label>
                            <select id="customer_response" name="customer_response">
                                <option value="no_response">Nicht erreicht / keine Antwort</option>
                                <option value="confirmed">Termin zugesagt / bestätigt</option>
                                <option value="postponed">Verschoben / später melden</option>
                                <option value="declined">Abgelehnt</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="call_notes">Notizen</label>
                            <textarea id="call_notes" name="call_notes" rows="5" placeholder="Gesprächsverlauf, Terminvorschläge…"></textarea>
                        </div>
                        <div class="form-group">
                            <label><input type="checkbox" name="mark_completed" value="1"> Erinnerung direkt als erledigt markieren</label>
                        </div>
                        <div class="form-actions" style="border-top:none;padding-top:0;margin-top:8px;">
                            <button type="submit" class="btn btn-primary">Speichern</button>
                            <a href="reminders.php" class="btn btn-secondary">Abbrechen</a>
                        </div>
                    </form>
                </div>
            </div>
        <?php endif; ?>
    </main>

    <?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
