<?php
require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/issue_slip.class.php';

initDatabase();
Auth::requireLogin();

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
    header('Location: index.php?error=Ungültiger Ausfolgeschein');
    exit;
}

$slip = IssueSlip::getById($id);
if (!$slip) {
    header('Location: index.php?error=Ausfolgeschein nicht gefunden');
    exit;
}

$items = IssueSlip::getItems($id);
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedItems = [];
    foreach (($_POST['items'] ?? []) as $row) {
        $postedItems[] = [
            'id' => (int)($row['id'] ?? 0),
            'description' => (string)($row['description'] ?? ''),
            'storage_location' => (string)($row['storage_location'] ?? ''),
            'required_qty' => (float)($row['required_qty'] ?? 0),
        ];
    }
    $result = IssueSlip::update($id, $_POST, $postedItems);
    if (!empty($result['success'])) {
        header('Location: view.php?id=' . $id . '&success=Ausfolgeschein aktualisiert');
        exit;
    }
    $error = (string)($result['message'] ?? 'Ausfolgeschein konnte nicht gespeichert werden.');
    $slip = IssueSlip::getById($id);
    $items = IssueSlip::getItems($id);
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <title>Ausfolgeschein bearbeiten</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
</head>
<body>
<?php include __DIR__ . '/../../templates/header.php'; ?>
<?php include __DIR__ . '/../../templates/navigation.php'; ?>
<main class="main-content">
    <div class="page-header">
        <h1>Ausfolgeschein bearbeiten: <?php echo htmlspecialchars($slip['issue_slip_number']); ?></h1>
        <div class="page-actions">
            <a href="view.php?id=<?php echo (int)$id; ?>" class="btn btn-secondary">← Zur Ansicht</a>
        </div>
    </div>

    <?php if ($error !== ''): ?>
        <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
    <?php endif; ?>

    <form method="post" class="form-container">
        <div class="form-row">
            <div class="form-group">
                <label>Status</label>
                <select name="status">
                    <?php
                    $statuses = [
                        'draft' => 'Entwurf',
                        'released' => 'Freigegeben',
                        'in_progress' => 'In Bearbeitung',
                        'completed' => 'Abgeschlossen',
                        'cancelled' => 'Storniert'
                    ];
                    foreach ($statuses as $value => $label):
                    ?>
                        <option value="<?php echo htmlspecialchars($value); ?>" <?php echo ($slip['status'] ?? '') === $value ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($label); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label>Bemerkungen</label>
                <textarea name="notes" rows="3"><?php echo htmlspecialchars($slip['notes'] ?? ''); ?></textarea>
            </div>
        </div>

        <h3>Positionen</h3>
        <div class="data-table-container">
            <table class="data-table">
                <thead>
                <tr>
                    <th>Artikel</th>
                    <th>Scan-Code</th>
                    <th>Lagerort</th>
                    <th>Menge Soll</th>
                    <th>Menge Ist</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($items as $idx => $it): ?>
                    <tr>
                        <td>
                            <input type="hidden" name="items[<?php echo (int)$idx; ?>][id]" value="<?php echo (int)$it['id']; ?>">
                            <textarea name="items[<?php echo (int)$idx; ?>][description]" rows="2"><?php echo htmlspecialchars($it['description'] ?? ''); ?></textarea>
                        </td>
                        <td><code><?php echo htmlspecialchars($it['scan_code']); ?></code></td>
                        <td><input type="text" name="items[<?php echo (int)$idx; ?>][storage_location]" value="<?php echo htmlspecialchars($it['storage_location'] ?? ''); ?>"></td>
                        <td><input type="number" step="0.01" min="0" name="items[<?php echo (int)$idx; ?>][required_qty]" value="<?php echo htmlspecialchars((string)$it['required_qty']); ?>"></td>
                        <td><?php echo number_format((float)$it['issued_qty'], 2, ',', '.'); ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="form-actions">
            <button type="submit" class="btn btn-primary">Speichern</button>
            <a href="view.php?id=<?php echo (int)$id; ?>" class="btn btn-secondary">Abbrechen</a>
        </div>
    </form>
</main>
<?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
