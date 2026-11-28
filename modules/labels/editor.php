<?php
require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/label_template.class.php';
require_once __DIR__ . '/label_presets.php';

initDatabase();
Auth::requireLogin();
LabelTemplate::ensureSystemTemplates();

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$template = $id > 0 ? LabelTemplate::getById($id) : null;

if (!$template && $id > 0) {
    header('Location: index.php');
    exit;
}

$boot = [
    'id' => $template ? (int)$template['id'] : null,
    'name' => $template['name'] ?? 'Neue Etiketten-Vorlage',
    'width_mm' => (float)($template['width_mm'] ?? 62),
    'height_mm' => (float)($template['height_mm'] ?? 40),
    'layout' => $template ? LabelTemplate::decodeLayout($template) : LabelPresets::defaultLayout(),
];
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <title>Etiketten-Editor – Lutrax CRM</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <link rel="stylesheet" href="assets/label_editor.css">
</head>
<body>
<?php include __DIR__ . '/../../templates/header.php'; ?>
<?php include __DIR__ . '/../../templates/navigation.php'; ?>
<main class="main-content">
    <div class="page-header">
        <div><h1>Etiketten-Editor</h1></div>
        <div class="page-actions">
            <button type="button" class="btn btn-primary" id="btn-save-template">Speichern</button>
            <a href="index.php" class="btn btn-secondary">← Vorlagen</a>
        </div>
    </div>

    <div class="label-editor-wrap">
        <div class="label-editor-panel label-palette">
            <h3>Vorlage</h3>
            <div class="label-prop-row"><label>Name</label><input type="text" id="tpl-name"></div>
            <div class="label-prop-row"><label>Breite (mm)</label><input type="number" step="0.1" id="tpl-width"></div>
            <div class="label-prop-row"><label>Höhe (mm)</label><input type="number" step="0.1" id="tpl-height"></div>
            <h3 style="margin-top:16px;">Elemente</h3>
            <button type="button" class="btn btn-secondary" data-add-element="text">+ Text</button>
            <button type="button" class="btn btn-secondary" data-add-element="barcode">+ Barcode</button>
            <button type="button" class="btn btn-secondary" data-add-element="qr">+ QR-Code</button>
            <button type="button" class="btn btn-secondary" data-add-element="line">+ Linie</button>
            <h3 style="margin-top:16px;">Platzhalter</h3>
            <ul class="hint" style="font-size:12px;padding-left:16px;">
                <?php foreach (LabelPresets::placeholderList() as $ph => $lbl): ?>
                    <li><code><?php echo htmlspecialchars($ph); ?></code> – <?php echo htmlspecialchars($lbl); ?></li>
                <?php endforeach; ?>
            </ul>
        </div>

        <div class="label-canvas-wrap">
            <div id="label-canvas" class="label-canvas label-canvas-grid"></div>
        </div>

        <div class="label-editor-panel" id="label-props">
            <h3>Eigenschaften</h3>
            <p class="hint">Element auswählen.</p>
        </div>
    </div>
</main>
<script>
window.LABEL_EDITOR_BOOT = <?php echo json_encode($boot, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
window.LABEL_PLACEHOLDERS = <?php echo json_encode(LabelPresets::placeholderList(), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
window.LABEL_EDITOR_ID = <?php echo json_encode($boot['id']); ?>;
</script>
<script src="assets/label_editor.js?v=1"></script>
<?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
