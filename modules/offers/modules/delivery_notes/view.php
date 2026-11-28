<?php
require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/delivery_note.class.php';

initDatabase();
Auth::requireLogin();

$id = $_GET['id'] ?? null;
if (!$id) {
    header('Location: index.php?error=Keine Lieferschein-ID');
    exit;
}
$deliveryNote = DeliveryNote::getById($id);
if (!$deliveryNote) {
    header('Location: index.php?error=Lieferschein nicht gefunden');
    exit;
}
$items = DeliveryNote::getItems($id);
$statusLabels = ['draft' => 'Entwurf', 'sent' => 'Versendet', 'in_delivery' => 'In Auslieferung', 'delivered' => 'Geliefert', 'cancelled' => 'Storniert'];
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <title>Lieferschein <?php echo htmlspecialchars($deliveryNote['delivery_note_number']); ?></title>
    <link rel="stylesheet" href="../../assets/css/style.css">
</head>
<body>
<?php include __DIR__ . '/../../templates/header.php'; ?>
<?php include __DIR__ . '/../../templates/navigation.php'; ?>
<main class="main-content">
    <?php if (!empty($_GET['error'])): ?>
        <div class="alert alert-error"><?php echo htmlspecialchars((string)$_GET['error']); ?></div>
    <?php endif; ?>
    <?php if (!empty($_GET['success'])): ?>
        <div class="alert alert-success"><?php echo htmlspecialchars((string)$_GET['success']); ?></div>
    <?php endif; ?>

    <div class="page-header">
        <h1>Lieferschein <?php echo htmlspecialchars($deliveryNote['delivery_note_number']); ?></h1>
        <div class="page-actions">
            <a href="../documents/pdf.php?type=delivery_note&id=<?php echo (int)$id; ?>" class="<?php echo ui_action_btn_class('preview', false); ?>" target="_blank" rel="noopener noreferrer"><?php echo ui_action_btn('preview'); ?></a>
            <a href="../issue_slips/create_from_delivery.php?delivery_note_id=<?php echo (int)$id; ?>" class="btn btn-success">📦 Ausfolgeschein erzeugen</a>
            <a href="form.php?id=<?php echo (int)$id; ?>" class="<?php echo ui_action_btn_class('edit', false); ?>"><?php echo ui_action_btn('edit'); ?></a>
            <a href="index.php" class="btn btn-secondary">← Zurück</a>
        </div>
    </div>

    <div class="detail-grid">
        <div class="detail-card">
            <h3>Basisdaten</h3>
            <table class="detail-table">
                <tr><th>Nummer:</th><td><?php echo htmlspecialchars($deliveryNote['delivery_note_number']); ?></td></tr>
                <tr><th>Status:</th><td><span class="status-badge status-<?php echo htmlspecialchars($deliveryNote['status']); ?>"><?php echo htmlspecialchars($statusLabels[$deliveryNote['status']] ?? $deliveryNote['status']); ?></span></td></tr>
                <tr><th>Lieferdatum:</th><td><?php echo !empty($deliveryNote['delivery_date']) ? date('d.m.Y', strtotime($deliveryNote['delivery_date'])) : '-'; ?></td></tr>
            </table>
        </div>
        <div class="detail-card">
            <h3>Kunde</h3>
            <p>
                <?php if (!empty($deliveryNote['company_name'])): ?><strong><?php echo htmlspecialchars($deliveryNote['company_name']); ?></strong><br><?php endif; ?>
                <?php echo htmlspecialchars(trim(($deliveryNote['first_name'] ?? '') . ' ' . ($deliveryNote['last_name'] ?? ''))); ?><br>
                <?php echo htmlspecialchars($deliveryNote['street'] ?? ''); ?><br>
                <?php echo htmlspecialchars(trim(($deliveryNote['zip_code'] ?? '') . ' ' . ($deliveryNote['city'] ?? ''))); ?>
            </p>
        </div>
    </div>

    <div class="detail-card full-width" style="margin-top:20px;">
        <h3>Positionen</h3>
        <table class="data-table">
            <thead><tr><th>Pos.</th><th>Beschreibung</th><th>Menge</th><th>Einheit</th></tr></thead>
            <tbody>
            <?php foreach ($items as $item): ?>
                <tr>
                    <td><?php echo (int)$item['position']; ?></td>
                    <td><?php echo nl2br(htmlspecialchars($item['description'])); ?></td>
                    <td><?php echo number_format((float)$item['quantity'], 2, ',', '.'); ?></td>
                    <td><?php echo htmlspecialchars($item['unit']); ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</main>
<?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>

