<?php
/**
 * Konfigurator: Fenster, Tür, Beschattung
 */
require_once __DIR__ . '/../../auth.php';
require_once __DIR__ . '/../../../db/database.php';
require_once __DIR__ . '/includes/FensterKonfigurator.php';
require_once __DIR__ . '/includes/DocumentImport.php';

initDatabase();
Auth::requireLogin();

FensterKonfigurator::ensureSchema();
FensterKonfigurator::seedCatalogIfEmpty();

$returnType = (string) ($_GET['return_type'] ?? $_POST['return_type'] ?? 'offer');
if (!in_array($returnType, ['offer', 'order', 'invoice'], true)) {
    $returnType = 'offer';
}
$returnId = $_GET['return_id'] ?? $_POST['return_id'] ?? null;
$customerId = $_GET['customer_id'] ?? $_POST['customer_id'] ?? null;

$error = '';
$success = '';
$configId = (int) ($_GET['copy'] ?? 0);
$defaults = [
    'product_type' => FensterKonfigurator::PRODUCT_FENSTER,
    'manufacturer' => '',
    'profile_system' => '',
    'glazing' => '2fach',
    'color_inner' => 'weiss',
    'color_outer' => 'weiss',
    'decor' => 'none',
    'material' => 'kunststoff',
    'hardware' => 'standard',
    'handle' => 'standard',
    'windowsill' => 'mit',
    'purenit' => 'ohne',
    'threshold' => 'flach',
    'shading_type' => 'rollo',
    'width_mm' => 1200,
    'height_mm' => 1400,
    'quantity' => 1,
    'unit_price' => 0,
    'notes' => '',
    'element_shape' => 'rechteck',
    'division_type' => 'teilig_2_stulp',
    'opening_sashes' => ['stulp_passive', 'stulp_active'],
];

if ($configId > 0) {
    $existing = FensterKonfigurator::getConfiguration($configId);
    if ($existing && !empty($existing['config'])) {
        $defaults = array_merge($defaults, $existing['config']);
        $defaults['unit_price'] = (float) ($existing['unit_price'] ?? 0);
        $defaults['quantity'] = (float) ($existing['quantity'] ?? 1);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? 'save');
    $input = array_merge($_POST, [
        'document_type' => $returnType,
        'document_id' => $returnId,
        'customer_id' => $customerId,
    ]);

    if ($action === 'transfer') {
        $result = FensterKonfigurator::saveConfiguration($input);
        if ($result['success'] && !empty($result['line'])) {
            FensterKonfigurator::queueDocumentImport($returnType, $returnId, [$result['line']]);
            FensterKonfiguratorDocumentImport::setFlashMessage(
                'Position wurde für den Beleg vorbereitet. Bitte Beleg speichern.'
            );
            header('Location: ' . FensterKonfigurator::documentFormUrl($returnType, $returnId));
            exit;
        }
        $error = $result['message'] ?? 'Übernahme fehlgeschlagen.';
        $defaults = array_merge($defaults, $_POST);
    } else {
        $result = FensterKonfigurator::saveConfiguration($input);
        if ($result['success']) {
            $success = $result['message'] . ' Position kann nun in einen Beleg übernommen werden.';
            if (!empty($result['line'])) {
                $_SESSION['fk_last_line'] = $result['line'];
            }
        } else {
            $error = $result['message'];
        }
        $defaults = array_merge($defaults, $_POST);
    }
}

function fkOptions(string $category, ?int $parentId, string $selected, ?string $parentManufacturer = null): string
{
    if ($category === 'profile_system' && $parentManufacturer) {
        $m = FensterKonfigurator::findCatalogItem('manufacturer', $parentManufacturer);
        $parentId = $m ? (int) $m['id'] : null;
    }
    $items = FensterKonfigurator::getCatalogByCategory($category, $parentId);
    $html = '';
    foreach ($items as $item) {
        $sel = ((string) $item['code'] === $selected) ? ' selected' : '';
        $html .= '<option value="' . htmlspecialchars($item['code']) . '"' . $sel . '>'
            . htmlspecialchars($item['label']) . '</option>';
    }
    return $html;
}

$colorInnerMeta = [];
$colorOuterMeta = [];
foreach (FensterKonfigurator::getCatalogByCategory('color_inner') as $c) {
    $colorInnerMeta[$c['code']] = $c['meta']['hex'] ?? '#f8fafc';
}
foreach (FensterKonfigurator::getCatalogByCategory('color_outer') as $c) {
    $colorOuterMeta[$c['code']] = $c['meta']['hex'] ?? '#64748b';
}

$docLabels = ['offer' => 'Angebot', 'order' => 'Auftrag', 'invoice' => 'Rechnung'];
$returnLabel = $docLabels[$returnType] ?? 'Beleg';
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Konfiguration – Fenster & Beschattung</title>
    <link rel="stylesheet" href="../../../assets/css/style.css">
    <link rel="stylesheet" href="assets/fenster-konfigurator.css">
</head>
<body>
<?php include __DIR__ . '/../../../templates/header.php'; ?>
<?php include __DIR__ . '/../../../templates/navigation.php'; ?>

<main class="main-content">
    <div class="page-header">
        <h1>🪟 Konfiguration</h1>
        <div>
            <?php if ($returnId): ?>
                <a href="<?php echo htmlspecialchars(FensterKonfigurator::documentFormUrl($returnType, $returnId)); ?>" class="btn btn-secondary">← Zurück zum <?php echo htmlspecialchars($returnLabel); ?></a>
            <?php endif; ?>
            <a href="index.php" class="btn btn-secondary">Übersicht</a>
        </div>
    </div>

    <?php if ($error): ?><div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>
    <?php if ($success): ?><div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div><?php endif; ?>

    <?php if ($returnId): ?>
    <p class="hint">Nach „In <?php echo htmlspecialchars($returnLabel); ?> übernehmen“ öffnet sich das Belegformular mit der neuen Position.</p>
    <?php endif; ?>

    <form method="post" id="fk-form" class="fk-layout">
        <input type="hidden" name="product_type" id="product_type" value="<?php echo htmlspecialchars($defaults['product_type']); ?>">
        <input type="hidden" name="return_type" value="<?php echo htmlspecialchars($returnType); ?>">
        <?php if ($returnId): ?><input type="hidden" name="return_id" value="<?php echo (int) $returnId; ?>"><?php endif; ?>
        <?php if ($customerId): ?><input type="hidden" name="customer_id" value="<?php echo (int) $customerId; ?>"><?php endif; ?>

        <div>
            <div class="fk-product-tabs">
                <button type="button" class="fk-product-tab <?php echo $defaults['product_type'] === 'fenster' ? 'active' : ''; ?>" data-product="fenster">Fenster</button>
                <button type="button" class="fk-product-tab <?php echo $defaults['product_type'] === 'tuer' ? 'active' : ''; ?>" data-product="tuer">Tür</button>
                <button type="button" class="fk-product-tab <?php echo $defaults['product_type'] === 'beschattung' ? 'active' : ''; ?>" data-product="beschattung">Beschattung</button>
            </div>

            <div class="fk-panel fk-section <?php echo $defaults['product_type'] !== 'beschattung' ? 'active' : ''; ?>" data-section="fenster_tuer">
                <h3>Produktauswahl &amp; Profil</h3>
                <div class="fk-grid fk-window-only">
                    <div class="fk-field">
                        <label for="manufacturer">Profilhersteller</label>
                        <select name="manufacturer" id="manufacturer"<?php echo $defaults['product_type'] !== 'beschattung' ? ' required' : ''; ?>>
                            <option value="">— Hersteller —</option>
                            <?php echo fkOptions('manufacturer', null, (string) $defaults['manufacturer']); ?>
                        </select>
                    </div>
                    <div class="fk-field">
                        <label for="profile_system">Profilvariante</label>
                        <select name="profile_system" id="profile_system">
                            <option value="">— Profil wählen —</option>
                            <?php echo fkOptions('profile_system', null, (string) $defaults['profile_system'], (string) $defaults['manufacturer']); ?>
                        </select>
                    </div>
                    <div class="fk-field">
                        <label for="glazing">Verglasung</label>
                        <select name="glazing" id="glazing"><?php echo fkOptions('glazing', null, (string) $defaults['glazing']); ?></select>
                    </div>
                    <div class="fk-field">
                        <label for="material">Ausführungsvariante (Material)</label>
                        <select name="material" id="material"><?php echo fkOptions('material', null, (string) $defaults['material']); ?></select>
                    </div>
                </div>
            </div>

            <?php
            $fkIdPrefix = '';
            include __DIR__ . '/includes/config_teilung_fields.php';
            ?>

            <div class="fk-panel fk-section <?php echo $defaults['product_type'] === 'beschattung' ? 'active' : ''; ?>" data-section="beschattung">
                <h3>Beschattung</h3>
                <div class="fk-grid fk-shade-only">
                    <div class="fk-field">
                        <label for="shading_type">Beschattungsart</label>
                        <select name="shading_type" id="shading_type"><?php echo fkOptions('shading_type', null, (string) $defaults['shading_type']); ?></select>
                    </div>
                </div>
            </div>

            <div class="fk-panel fk-section <?php echo $defaults['product_type'] !== 'beschattung' ? 'active' : ''; ?>" data-section="fenster_tuer">
                <h3>Farben &amp; Ausstattung</h3>
                <div class="fk-grid fk-window-only">
                    <div class="fk-field">
                        <label for="color_inner">Farbe innen</label>
                        <select name="color_inner" id="color_inner"><?php echo fkOptions('color_inner', null, (string) $defaults['color_inner']); ?></select>
                    </div>
                    <div class="fk-field">
                        <label for="color_outer">Farbe außen</label>
                        <select name="color_outer" id="color_outer"><?php echo fkOptions('color_outer', null, (string) $defaults['color_outer']); ?></select>
                    </div>
                    <div class="fk-field">
                        <label for="decor">Dekor / Sonderfarbe</label>
                        <select name="decor" id="decor"><?php echo fkOptions('decor', null, (string) $defaults['decor']); ?></select>
                    </div>
                    <div class="fk-field">
                        <label for="hardware">Beschlagsvariante</label>
                        <select name="hardware" id="hardware"><?php echo fkOptions('hardware', null, (string) $defaults['hardware']); ?></select>
                    </div>
                    <div class="fk-field">
                        <label for="handle">Griff</label>
                        <select name="handle" id="handle"><?php echo fkOptions('handle', null, (string) $defaults['handle']); ?></select>
                    </div>
                    <div class="fk-field">
                        <label for="windowsill">Fensterbankanschluss</label>
                        <select name="windowsill" id="windowsill"><?php echo fkOptions('windowsill', null, (string) $defaults['windowsill']); ?></select>
                    </div>
                    <div class="fk-field">
                        <label for="purenit">Purenitsockel</label>
                        <select name="purenit" id="purenit"><?php echo fkOptions('purenit', null, (string) $defaults['purenit']); ?></select>
                    </div>
                    <div class="fk-field fk-door-only <?php echo $defaults['product_type'] !== 'tuer' ? 'fk-hidden' : ''; ?>">
                        <label for="threshold">Schwellenart</label>
                        <select name="threshold" id="threshold"><?php echo fkOptions('threshold', null, (string) $defaults['threshold']); ?></select>
                    </div>
                </div>
            </div>

            <div class="fk-panel">
                <h3>Maße &amp; Preis</h3>
                <div class="fk-grid">
                    <div class="fk-field">
                        <label for="width_mm">Breite (mm)</label>
                        <input type="number" name="width_mm" id="width_mm" min="1" step="1" required value="<?php echo (int) $defaults['width_mm']; ?>">
                    </div>
                    <div class="fk-field">
                        <label for="height_mm">Höhe (mm)</label>
                        <input type="number" name="height_mm" id="height_mm" min="1" step="1" required value="<?php echo (int) $defaults['height_mm']; ?>">
                    </div>
                    <div class="fk-field">
                        <label for="quantity">Stückanzahl</label>
                        <input type="number" name="quantity" id="quantity" min="0.01" step="0.01" required value="<?php echo htmlspecialchars((string) $defaults['quantity']); ?>">
                    </div>
                    <div class="fk-field">
                        <label for="unit_price">Einzelpreis (€)</label>
                        <input type="number" name="unit_price" id="unit_price" min="0" step="0.01" value="<?php echo htmlspecialchars((string) $defaults['unit_price']); ?>">
                    </div>
                </div>
                <div class="fk-total-box">Zeilensumme: <strong id="fk-line-total">0,00 €</strong></div>
                <div class="fk-field" style="margin-top:12px;">
                    <label for="notes">Interne Notiz / Montagehinweis</label>
                    <textarea name="notes" id="notes" placeholder="z. B. Einbauort, Montage, Sonderwünsche"><?php echo htmlspecialchars($defaults['notes']); ?></textarea>
                </div>
                <div class="fk-actions">
                    <button type="submit" name="action" value="save" class="btn btn-primary">Konfiguration speichern</button>
                    <?php if ($returnId): ?>
                    <button type="submit" name="action" value="transfer" class="btn btn-success">In <?php echo htmlspecialchars($returnLabel); ?> übernehmen</button>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="fk-preview-wrap">
            <div class="fk-panel">
                <h3>Live-Vorschau</h3>
                <div class="fk-preview-box">
                    <div id="fk-sketch-host" class="fk-sketch-host" aria-label="Technische Skizze"></div>
                    <dl class="fk-preview-meta" id="fk-preview-dl"></dl>
                </div>
            </div>
        </div>
    </form>
</main>

<?php include __DIR__ . '/../../../templates/footer.php'; ?>
<script>
window.FK_COLOR_META = {
    inner: <?php echo json_encode($colorInnerMeta, JSON_UNESCAPED_UNICODE); ?>,
    outer: <?php echo json_encode($colorOuterMeta, JSON_UNESCAPED_UNICODE); ?>
};
</script>
<script src="assets/fenster-sash-ui.js"></script>
<script src="assets/fenster-konfigurator.js"></script>
</body>
</html>
