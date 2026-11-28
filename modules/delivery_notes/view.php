<?php
require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/delivery_note.class.php';
require_once __DIR__ . '/../../includes/nav_return.php';
require_once __DIR__ . '/../../includes/document_mail.php';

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
$outlineSums = document_line_items_outline_child_sums($items, 'quantity');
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
            <?php document_mail_render_send_button('delivery_note', (int) $id); ?>
            <a href="../issue_slips/create_from_delivery.php?delivery_note_id=<?php echo (int)$id; ?>" class="btn btn-success">📦 Ausfolgeschein erzeugen</a>
            <a href="<?php echo htmlspecialchars(nav_return_append('form.php?id=' . (int)$id), ENT_QUOTES, 'UTF-8'); ?>" class="<?php echo ui_action_btn_class('edit', false); ?>"><?php echo ui_action_btn('edit'); ?></a>
            <a href="<?php echo nav_return_href('index.php'); ?>" class="btn btn-secondary">← Zurück</a>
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
            <thead><tr><th>Pos.</th><th>Art.-Nr.</th><th>Beschreibung</th><th>Menge</th><th>Einheit</th></tr></thead>
            <tbody>
            <?php $commercialPos = 0; ?>
            <?php foreach ($items as $item): ?>
                <?php
                $type = $item['item_type'] ?? 'normal';
                $isHeading = in_array($type, ['title', 'subtitle', 'header'], true);
                $isNonQty = $isHeading || $type === 'info' || $type === 'group';
                $belongsToOutline = !empty($item['outline_position']) && (int)$item['outline_position'] > 0;
                if (!$isHeading) {
                    $commercialPos++;
                }
                $positionLabel = $isHeading ? '' : (string)$commercialPos;
                $groupQtySum = ($type === 'group')
                    ? document_line_items_group_sum_lookup($outlineSums, (int)($item['position'] ?? 0), $isHeading ? 0 : $commercialPos)
                    : 0.0;
                ?>
                <tr>
                    <td><?php echo htmlspecialchars($positionLabel); ?></td>
                    <td><?php echo ($isNonQty && $type !== 'normal') ? '' : htmlspecialchars(trim((string)($item['article_number'] ?? ''))); ?></td>
                    <td>
                        <?php if ($type === 'group'): ?>
                            <strong><?php echo nl2br(htmlspecialchars($item['description'])); ?></strong>
                        <?php elseif ($isHeading): ?>
                            <strong><?php echo nl2br(htmlspecialchars($item['description'])); ?></strong>
                        <?php else: ?>
                            <?php echo nl2br(htmlspecialchars($item['description'])); ?>
                        <?php endif; ?>
                    </td>
                    <?php if ($isNonQty): ?>
                        <td><?php echo ($type === 'group') ? number_format($groupQtySum, 2, ',', '.') : '-'; ?></td>
                        <td>-</td>
                    <?php else: ?>
                        <td><?php echo $belongsToOutline ? '-' : number_format((float)$item['quantity'], 2, ',', '.'); ?></td>
                        <td><?php echo htmlspecialchars($item['unit']); ?></td>
                    <?php endif; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</main>
<?php include __DIR__ . '/../../templates/footer.php'; ?>
<?php document_mail_render_assets(); ?>
</body>
</html>

