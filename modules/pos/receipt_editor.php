<?php
require_once __DIR__ . '/includes/pos_layout.php';
require_once __DIR__ . '/pos_receipt_template.class.php';
require_once __DIR__ . '/pos_settings.class.php';
require_once __DIR__ . '/../labels/label_presets.php';

pos_bootstrap();
PosReceiptTemplate::ensureDefault();

$tpl = PosReceiptTemplate::getDefault();
$id = $tpl ? (int) $tpl['id'] : null;
$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_receipt_layout'])) {
    $layoutJson = $_POST['layout_json'] ?? '{}';
    $decoded = json_decode($layoutJson, true);
    if (!is_array($decoded)) {
        $error = 'Ungültiges Layout-JSON.';
    } else {
        $r = PosReceiptTemplate::save([
            'name' => trim((string) ($_POST['name'] ?? 'Kassenbon 80 mm')),
            'width_mm' => 80,
            'layout' => $decoded,
        ], $id);
        if ($r['success']) {
            $message = 'Beleglayout gespeichert.';
            $tpl = PosReceiptTemplate::getDefault();
            $id = (int) ($tpl['id'] ?? $r['id']);
        }
    }
}

$boot = [
    'id' => $id,
    'name' => $tpl['name'] ?? 'Kassenbon 80 mm',
    'width_mm' => 80,
    'height_mm' => 120,
    'layout' => PosReceiptTemplate::decodeLayout($tpl),
];

$receiptPlaceholders = [
    '{company_name}' => 'Firmenname',
    '{company_address}' => 'Firmenadresse',
    '{receipt_number}' => 'Belegnummer',
    '{receipt_date}' => 'Datum/Uhrzeit',
    '{items_block}' => 'Positionen (Textblock)',
    '{total_gross}' => 'Bruttosumme',
    '{payment_method}' => 'Zahlungsart',
    '{footer_text}' => 'Fußzeile',
    '{rksv_qr}' => 'RKSV-QR (HelloCash)',
];
pos_layout_start('settings', 'Beleg-Layout', [
    'title' => 'Belegeditor',
    'extra_css' => ['../labels/assets/label_editor.css'],
]);
pos_page_header('Kassenbon-Layout (80 mm)', [
    '<a href="register.php" class="btn btn-secondary">Zur Kasse</a>',
    '<a href="index.php" class="btn btn-secondary">Belege</a>',
]);
?>

    <?php if ($message): ?><div class="alert alert-success"><?php echo htmlspecialchars($message); ?></div><?php endif; ?>
    <?php if (!empty($error)): ?><div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>

    <p class="hint">RKSV-Signatur und QR-Code kommen vom HelloCash-Response – Lutrax speichert nur das Layout für Nachdruck/Vorschau.</p>

    <form method="POST" id="receipt-editor-form">
        <input type="hidden" name="save_receipt_layout" value="1">
        <input type="hidden" name="layout_json" id="receipt-layout-json">
        <div class="label-editor-wrap">
            <div class="label-editor-panel">
                <div class="label-prop-row"><label>Name</label><input type="text" name="name" id="tpl-name" value="<?php echo htmlspecialchars($boot['name']); ?>"></div>
                <h3>Elemente</h3>
                <button type="button" class="btn btn-secondary" data-add-element="text">+ Text</button>
                <button type="button" class="btn btn-secondary" data-add-element="qr">+ QR (RKSV)</button>
                <button type="button" class="btn btn-secondary" data-add-element="line">+ Linie</button>
                <h3 style="margin-top:16px;">Platzhalter</h3>
                <ul class="hint" style="font-size:12px;padding-left:16px;">
                    <?php foreach ($receiptPlaceholders as $ph => $lbl): ?>
                        <li><code><?php echo htmlspecialchars($ph); ?></code> – <?php echo htmlspecialchars($lbl); ?></li>
                    <?php endforeach; ?>
                </ul>
                <button type="submit" class="btn btn-primary" style="margin-top:16px;" id="btn-save-template">Speichern</button>
            </div>
            <div class="label-canvas-wrap">
                <div id="label-canvas" class="label-canvas label-canvas-grid"></div>
            </div>
            <div class="label-editor-panel" id="label-props"><p class="hint">Element auswählen.</p></div>
        </div>
    </form>
<script>
window.LABEL_EDITOR_BOOT = <?php echo json_encode($boot, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
window.LABEL_PLACEHOLDERS = <?php echo json_encode($receiptPlaceholders, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
document.getElementById('receipt-editor-form')?.addEventListener('submit', function () {
    const boot = window.LABEL_EDITOR_BOOT || {};
    document.getElementById('receipt-layout-json').value = JSON.stringify({ elements: boot.layout?.elements || [] });
});
</script>
<script src="../labels/assets/label_editor.js?v=1"></script>
<script>
document.getElementById('btn-save-template')?.addEventListener('click', function () {
    const els = window.LABEL_EDITOR_BOOT?.layout?.elements;
    if (els) document.getElementById('receipt-layout-json').value = JSON.stringify({ elements: els });
});
</script>
<?php pos_layout_end(); ?>
