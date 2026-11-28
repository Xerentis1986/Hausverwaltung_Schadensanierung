<?php
/**
 * Wartungsprotokoll löschen
 */

require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/maintenance.class.php';

initDatabase();
Auth::requireLogin();

$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$log = $id ? MaintenanceManager::getServiceLogById($id) : null;

if (!$log) {
    header('Location: service_logs.php?error=' . urlencode('Wartungsprotokoll nicht gefunden'));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $result = MaintenanceManager::deleteServiceLog($id);
    if (!empty($result['success'])) {
        $redirect = 'service_logs.php?success=' . urlencode('Wartungsprotokoll gelöscht.');
        if (!empty($log['equipment_id'])) {
            $redirect = 'service_logs.php?equipment_id=' . (int) $log['equipment_id'] . '&success=' . urlencode('Wartungsprotokoll gelöscht.');
        }
        header('Location: ' . $redirect);
        exit;
    }
    $error = $result['message'] ?? 'Löschen fehlgeschlagen';
} else {
    $error = '';
}

$customerName = trim(($log['company_name'] ?? '') ?: (($log['first_name'] ?? '') . ' ' . ($log['last_name'] ?? '')));
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Wartung löschen - CRM & ERP</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
</head>
<body>
<?php include __DIR__ . '/../../templates/header.php'; ?>
<?php include __DIR__ . '/../../templates/navigation.php'; ?>

<main class="main-content">
    <div class="page-header">
        <h1>Wartungsprotokoll löschen</h1>
        <a href="service_logs.php<?php echo !empty($log['equipment_id']) ? '?equipment_id=' . (int) $log['equipment_id'] : ''; ?>" class="btn btn-secondary">← Zurück</a>
    </div>

    <?php if ($error): ?><div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>

    <div class="detail-card" style="max-width:640px;">
        <p>Möchten Sie dieses Wartungsprotokoll unwiderruflich löschen?</p>
        <ul>
            <li><strong>Datum:</strong> <?php echo date('d.m.Y', strtotime($log['performed_at'])); ?></li>
            <li><strong>Kunde:</strong> <?php echo htmlspecialchars($customerName); ?></li>
            <li><strong>Objekt:</strong> <?php echo htmlspecialchars($log['equipment_name']); ?></li>
        </ul>
        <form method="post" class="form-actions" style="margin-top:1rem;">
            <button type="submit" class="btn btn-danger">Endgültig löschen</button>
            <a href="service_logs.php<?php echo !empty($log['equipment_id']) ? '?equipment_id=' . (int) $log['equipment_id'] : ''; ?>" class="btn btn-secondary">Abbrechen</a>
        </form>
    </div>
</main>

<?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
