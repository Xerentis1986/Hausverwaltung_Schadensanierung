<?php
require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/sorglos24.class.php';

initDatabase();
Auth::requireLogin();
$user = Auth::getCurrentUser();
$userId = (int) ($user['id'] ?? 0);
$field = isset($_GET['field']);
$error = '';
$info = '';

try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $action = (string) ($_POST['action'] ?? '');
        if ($action === 'vacation') {
            Sorglos24::requestVacation($userId, (string) $_POST['start_date'], (string) $_POST['end_date'], (string) ($_POST['note'] ?? ''));
            $info = 'Urlaubsantrag ist beim Empfänger. Die Sperre gilt erst nach Freigabe.';
        } elseif ($action === 'sick') {
            Sorglos24::reportSick($userId, (string) $_POST['start_date'], (string) ($_POST['note'] ?? ''));
            $info = 'Krankmeldung ist gesendet. Die Einsatzplanung ist ab diesem Tag gesperrt.';
        } elseif ($action === 'healthy') {
            Sorglos24::reportHealthy((int) $_POST['id'], (string) $_POST['return_date'], $userId);
            $info = 'Die Gesundmeldung setzt das Ende. Ab dem Arbeitsbeginn ist der Mitarbeiter wieder einplanbar.';
        } elseif ($action === 'provisional' && Sorglos24::isOffice($userId)) {
            Sorglos24::setProvisionalEnd((int) $_POST['id'], (string) $_POST['provisional_end'], $userId);
            $info = 'Ab dem vorläufigen Ende ist der Mitarbeiter wieder einplanbar, bis eine Gesundmeldung das Datum ersetzt.';
        } elseif ($action === 'sick_for' && Sorglos24::isOffice($userId)) {
            Sorglos24::reportSickFor((int) $_POST['user_id'], (string) $_POST['start_date'], (string) ($_POST['note'] ?? ''), $userId);
            $info = 'Krankmeldung angelegt. Die Einsatzplanung ist ab diesem Tag gesperrt.';
        } elseif ($action === 'decide') {
            Sorglos24::decideVacation((int) $_POST['id'], (string) $_POST['decision'], $userId);
            $info = 'Entscheidung gespeichert.';
        } elseif ($action === 'settings' && ($user['role'] ?? '') === 'admin') {
            Sorglos24::saveSetting('absence_recipient_user_id', (string) (int) ($_POST['recipient_user_id'] ?? 0));
            Sorglos24::saveSetting('absence_recipient_role', (string) ($_POST['recipient_role'] ?? ''));
            $info = 'Empfänger gespeichert.';
        }
    }
} catch (Exception $e) {
    $error = $e->getMessage();
}

$mine = db()->tableExists('staff_absences')
    ? db()->fetchAll('SELECT * FROM staff_absences WHERE user_id = ? ORDER BY id DESC LIMIT 30', [$userId])
    : [];
$office = Sorglos24::isOffice($userId);
$inbox = ($office || Sorglos24::isAbsenceRecipient($userId))
    ? db()->fetchAll("SELECT a.*, u.first_name, u.last_name FROM staff_absences a JOIN users u ON u.id = a.user_id ORDER BY a.id DESC LIMIT 80")
    : [];
$users = db()->fetchAll("SELECT id, first_name, last_name, role FROM users WHERE is_active = 1 ORDER BY last_name");
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Abwesenheit</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <?php if ($field): ?><link rel="stylesheet" href="../field_app/field_app.css"><?php endif; ?>
</head>
<body>
<?php include __DIR__ . '/../../templates/header.php'; ?>
<?php if (!$field) { include __DIR__ . '/../../templates/navigation.php'; } ?>
<main class="main-content<?php echo $field ? ' field-app' : ''; ?>">
    <div class="page-header">
        <h1>Urlaub und Krankenstand</h1>
        <?php if ($field): ?><a class="btn btn-secondary" href="../field_app/index.php">← Field App</a><?php endif; ?>
    </div>
    <?php if ($error): ?><div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>
    <?php if ($info): ?><div class="alert alert-success"><?php echo htmlspecialchars($info); ?></div><?php endif; ?>

    <form method="post" class="form-section">
        <h3>Urlaubsantrag</h3>
        <input type="hidden" name="action" value="vacation">
        <input type="date" name="start_date" required>
        <input type="date" name="end_date" required>
        <input type="text" name="note" placeholder="Notiz">
        <button class="btn btn-primary" type="submit">Antrag senden</button>
    </form>
    <form method="post" class="form-section">
        <h3>Krankmeldung</h3>
        <input type="hidden" name="action" value="sick">
        <input type="date" name="start_date" required value="<?php echo date('Y-m-d'); ?>">
        <input type="text" name="note" placeholder="Notiz">
        <button class="btn btn-primary" type="submit">Krank melden</button>
    </form>

    <h3>Meine Meldungen</h3>
    <?php foreach ($mine as $row): ?>
        <p>
            <?php echo htmlspecialchars($row['kind'] . ' ' . $row['status'] . ' ab ' . $row['start_date']); ?>
            <?php if ($row['kind'] === 'sick' && $row['status'] === 'active'): ?>
            <form method="post" style="display:inline">
                <input type="hidden" name="action" value="healthy">
                <input type="hidden" name="id" value="<?php echo (int) $row['id']; ?>">
                <label>Arbeitsbeginn ab <input type="date" name="return_date" required></label>
                <button class="btn btn-secondary" type="submit">Gesundmeldung</button>
            </form>
            <?php endif; ?>
        </p>
    <?php endforeach; ?>

    <?php if ($inbox): ?>
    <h3>Eingang</h3>
    <?php foreach ($inbox as $row): ?>
        <p><?php echo htmlspecialchars(trim($row['first_name'] . ' ' . $row['last_name']) . ' · ' . $row['kind'] . ' · ' . $row['start_date']); ?>
            <?php if ($row['kind'] === 'sick' && $office && !$field): ?>
            <form method="post" style="display:inline">
                <input type="hidden" name="action" value="provisional">
                <input type="hidden" name="id" value="<?php echo (int) $row['id']; ?>">
                <label>Vorläufiges Ende <input type="date" name="provisional_end" value="<?php echo htmlspecialchars((string) ($row['provisional_end'] ?? '')); ?>" required></label>
                <button class="btn btn-secondary" type="submit">Speichern</button>
            </form>
            <form method="post" style="display:inline">
                <input type="hidden" name="action" value="healthy">
                <input type="hidden" name="id" value="<?php echo (int) $row['id']; ?>">
                <label>Arbeitsbeginn ab <input type="date" name="return_date" value="<?php echo htmlspecialchars((string) ($row['return_date'] ?? '')); ?>" required></label>
                <button class="btn btn-secondary" type="submit">Gesundmeldung</button>
            </form>
            <?php endif; ?>
            <?php if ($row['kind'] === 'vacation' && $row['status'] === 'pending'): ?>
            <form method="post" style="display:inline">
                <input type="hidden" name="action" value="decide">
                <input type="hidden" name="id" value="<?php echo (int) $row['id']; ?>">
                <button class="btn btn-primary" name="decision" value="approved" type="submit">Freigeben</button>
                <button class="btn btn-secondary" name="decision" value="rejected" type="submit">Ablehnen</button>
            </form>
            <?php endif; ?>
        </p>
    <?php endforeach; ?>
    <?php endif; ?>

    <?php if ($office && !$field): ?>
    <form method="post" class="form-section">
        <h3>Krankmeldung für einen Mitarbeiter</h3>
        <input type="hidden" name="action" value="sick_for">
        <select name="user_id" required>
            <?php foreach ($users as $u): ?>
                <option value="<?php echo (int) $u['id']; ?>"><?php echo htmlspecialchars($u['last_name'] . ', ' . $u['first_name']); ?></option>
            <?php endforeach; ?>
        </select>
        <input type="date" name="start_date" required value="<?php echo date('Y-m-d'); ?>">
        <input type="text" name="note" placeholder="Notiz">
        <button class="btn btn-primary" type="submit">Anlegen</button>
    </form>
    <?php endif; ?>
    <?php if (($user['role'] ?? '') === 'admin' && !$field): ?>
    <form method="post" class="form-section">
        <h3>Empfänger</h3>
        <input type="hidden" name="action" value="settings">
        <label>Benutzer
            <select name="recipient_user_id">
                <option value="0">kein einzelner Benutzer</option>
                <?php foreach ($users as $u): ?>
                    <option value="<?php echo (int) $u['id']; ?>" <?php echo (int) Sorglos24::setting('absence_recipient_user_id', '0') === (int) $u['id'] ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($u['last_name'] . ', ' . $u['first_name']); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>oder Rolle
            <select name="recipient_role">
                <?php foreach (['' => 'keine Rolle', 'admin' => 'Administrator', 'manager' => 'Chef / Leitung', 'buero' => 'Büro / Disposition'] as $key => $label): ?>
                    <option value="<?php echo htmlspecialchars($key); ?>" <?php echo Sorglos24::setting('absence_recipient_role') === $key ? 'selected' : ''; ?>><?php echo htmlspecialchars($label); ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <button class="btn btn-primary" type="submit">Speichern</button>
        <p class="hint">Administratoren können immer freigeben. Zusätzlich gilt der gewählte Benutzer oder die Rolle.</p>
    </form>
    <?php endif; ?>
</main>
<?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
