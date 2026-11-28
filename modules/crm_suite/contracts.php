<?php
declare(strict_types=1);

require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/crm_suite.class.php';
require_once __DIR__ . '/../customers/customer.class.php';

initDatabase();
Auth::requireLogin();

$error = '';
$success = $_GET['success'] ?? '';
$editId = isset($_GET['edit']) ? (int) $_GET['edit'] : 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');
    try {
        if ($action === 'save') {
            $id = CrmSuite::saveMaintenanceContract([
                'customer_id' => $_POST['customer_id'] ?? '',
                'equipment_id' => $_POST['equipment_id'] ?? '',
                'title' => $_POST['title'] ?? '',
                'start_date' => $_POST['start_date'] ?? '',
                'end_date' => $_POST['end_date'] ?? '',
                'visits_per_year' => $_POST['visits_per_year'] ?? 4,
                'amount_net' => $_POST['amount_net'] ?? 0,
                'billing_interval' => $_POST['billing_interval'] ?? 'yearly',
                'status' => $_POST['status'] ?? 'active',
                'next_billing_date' => $_POST['next_billing_date'] ?? '',
                'notes' => $_POST['notes'] ?? '',
            ], !empty($_POST['id']) ? (int) $_POST['id'] : null);
            header('Location: contracts.php?success=' . urlencode('Vertrag gespeichert.') . '&edit=' . $id);
            exit;
        }
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

$contracts = CrmSuite::getMaintenanceContracts();
$customers = Customer::getAll([], 500, 0);
$form = [
    'customer_id' => $_GET['customer_id'] ?? '',
    'equipment_id' => '',
    'title' => '',
    'start_date' => date('Y-m-d'),
    'end_date' => '',
    'visits_per_year' => 4,
    'amount_net' => '',
    'billing_interval' => 'yearly',
    'status' => 'active',
    'next_billing_date' => '',
    'notes' => '',
];
if ($editId > 0) {
    $row = db()->fetchOne('SELECT * FROM maintenance_contracts WHERE id = ?', [$editId]);
    if ($row) {
        $form = array_merge($form, $row);
    }
}
$statusLabels = ['draft' => 'Entwurf', 'active' => 'Aktiv', 'paused' => 'Pausiert', 'ended' => 'Beendet'];
$intervalLabels = ['monthly' => 'Monatlich', 'quarterly' => 'Quartalsweise', 'yearly' => 'Jährlich', 'once' => 'Einmalig'];
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <title>Wartungsverträge</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
</head>
<body>
<?php include __DIR__ . '/../../templates/header.php'; ?>
<?php include __DIR__ . '/../../templates/navigation.php'; ?>
<main class="main-content">
    <div class="page-header">
        <h1>Wartungsverträge</h1>
        <a href="index.php" class="btn btn-secondary">← CRM Suite</a>
    </div>

    <?php if ($success): ?><div class="alert alert-success"><?php echo htmlspecialchars((string) $success); ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>

    <div class="detail-grid">
        <div class="detail-card">
            <h3><?php echo $editId ? 'Vertrag bearbeiten' : 'Neuer Wartungsvertrag'; ?></h3>
            <form method="post">
                <input type="hidden" name="action" value="save">
                <?php if ($editId): ?><input type="hidden" name="id" value="<?php echo $editId; ?>"><?php endif; ?>
                <div class="form-group">
                    <label>Kunde *</label>
                    <select name="customer_id" required>
                        <option value="">—</option>
                        <?php foreach ($customers as $c): ?>
                            <?php $lab = trim(($c['company_name'] ?? '') !== '' ? $c['company_name'] : ($c['last_name'] . ', ' . $c['first_name'])); ?>
                            <option value="<?php echo (int) $c['id']; ?>" <?php echo (string) ($form['customer_id'] ?? '') === (string) $c['id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($lab); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Titel *</label>
                    <input type="text" name="title" required value="<?php echo htmlspecialchars((string) $form['title']); ?>">
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>Start</label>
                        <input type="date" name="start_date" value="<?php echo htmlspecialchars(substr((string) ($form['start_date'] ?? ''), 0, 10)); ?>">
                    </div>
                    <div class="form-group">
                        <label>Ende</label>
                        <input type="date" name="end_date" value="<?php echo htmlspecialchars(substr((string) ($form['end_date'] ?? ''), 0, 10)); ?>">
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>Besuche/Jahr</label>
                        <input type="number" name="visits_per_year" min="1" value="<?php echo (int) ($form['visits_per_year'] ?? 4); ?>">
                    </div>
                    <div class="form-group">
                        <label>Betrag netto (€)</label>
                        <input type="number" step="0.01" name="amount_net" value="<?php echo htmlspecialchars((string) ($form['amount_net'] ?? '')); ?>">
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>Abrechnung</label>
                        <select name="billing_interval">
                            <?php foreach ($intervalLabels as $k => $lab): ?>
                                <option value="<?php echo $k; ?>" <?php echo ($form['billing_interval'] ?? '') === $k ? 'selected' : ''; ?>><?php echo $lab; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Status</label>
                        <select name="status">
                            <?php foreach ($statusLabels as $k => $lab): ?>
                                <option value="<?php echo $k; ?>" <?php echo ($form['status'] ?? '') === $k ? 'selected' : ''; ?>><?php echo $lab; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="form-group">
                    <label>Nächste Abrechnung</label>
                    <input type="date" name="next_billing_date" value="<?php echo htmlspecialchars(substr((string) ($form['next_billing_date'] ?? ''), 0, 10)); ?>">
                </div>
                <div class="form-group">
                    <label>Notizen</label>
                    <textarea name="notes" rows="3"><?php echo htmlspecialchars((string) ($form['notes'] ?? '')); ?></textarea>
                </div>
                <button type="submit" class="btn btn-primary">Speichern</button>
                <?php if ($editId): ?><a href="contracts.php" class="btn btn-secondary">Neu</a><?php endif; ?>
            </form>
        </div>

        <div class="detail-card">
            <h3>Alle Verträge</h3>
            <table class="data-table">
                <thead><tr><th>Kunde</th><th>Titel</th><th>Start</th><th>Betrag</th><th>Status</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($contracts as $mc): ?>
                    <?php $cust = trim(($mc['company_name'] ?? '') !== '' ? $mc['company_name'] : ($mc['last_name'] . ', ' . $mc['first_name'])); ?>
                    <tr>
                        <td><?php echo htmlspecialchars($cust); ?></td>
                        <td><?php echo htmlspecialchars((string) $mc['title']); ?></td>
                        <td><?php echo !empty($mc['start_date']) ? date('d.m.Y', strtotime((string) $mc['start_date'])) : '—'; ?></td>
                        <td><?php echo number_format((float) ($mc['amount_net'] ?? 0), 2, ',', '.'); ?> €</td>
                        <td><?php echo htmlspecialchars($statusLabels[$mc['status'] ?? ''] ?? (string) ($mc['status'] ?? '')); ?></td>
                        <td><a href="?edit=<?php echo (int) $mc['id']; ?>" class="btn btn-sm btn-secondary">Bearbeiten</a></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$contracts): ?><tr><td colspan="6">Noch keine Wartungsverträge.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</main>
<?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
