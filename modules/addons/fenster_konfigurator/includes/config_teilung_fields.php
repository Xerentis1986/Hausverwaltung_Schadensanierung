<?php
/**
 * Teilung & Öffnungsarten (Fenster/Tür)
 * @var string $fkIdPrefix z. B. fk-doc- oder leer für configure.php IDs
 * @var array<string, mixed> $fkDefaults
 */
require_once __DIR__ . '/opening_definitions.php';

$fkIdPrefix = $fkIdPrefix ?? 'fk-doc-';
$fkDefaults = $fkDefaults ?? [];
$divisionDefault = (string) ($fkDefaults['division_type'] ?? 'teilig_1');
$shapeDefault = (string) ($fkDefaults['element_shape'] ?? 'rechteck');
$productDefault = (string) ($fkDefaults['product_type'] ?? 'fenster');
$sashesDefault = OpeningDefinitions::normalizeOpeningSashes(
    $fkDefaults['opening_sashes'] ?? [],
    $divisionDefault,
    $productDefault
);
?>
<div class="fk-panel fk-section active fk-window-only" data-section="fenster_tuer">
    <h3>Teilung &amp; Öffnungsart</h3>
    <div class="fk-grid">
        <div class="fk-field">
            <label for="<?php echo $fkIdPrefix; ?>element_shape">Elementform</label>
            <select id="<?php echo $fkIdPrefix; ?>element_shape" name="element_shape" class="fk-element-shape">
                <?php
                $shapes = OpeningDefinitions::shapes();
                uasort($shapes, static fn ($a, $b) => ($a['sort'] ?? 0) <=> ($b['sort'] ?? 0));
                foreach ($shapes as $code => $def):
                    ?>
                    <option value="<?php echo htmlspecialchars($code); ?>"<?php echo $shapeDefault === $code ? ' selected' : ''; ?>>
                        <?php echo htmlspecialchars($def['label']); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="fk-field">
            <label for="<?php echo $fkIdPrefix; ?>division_type">Teilung / Elementaufbau</label>
            <select id="<?php echo $fkIdPrefix; ?>division_type" name="division_type" class="fk-division-select">
                <?php foreach (OpeningDefinitions::divisions() as $code => $def): ?>
                    <option value="<?php echo htmlspecialchars($code); ?>"<?php echo $divisionDefault === $code ? ' selected' : ''; ?>
                            title="<?php echo htmlspecialchars((string) ($def['hint'] ?? '')); ?>">
                        <?php echo htmlspecialchars($def['label']); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
    </div>
    <div id="<?php echo $fkIdPrefix; ?>sash-openings" class="fk-sash-openings fk-grid" data-prefix="<?php echo htmlspecialchars($fkIdPrefix); ?>"></div>
    <p class="hint fk-division-hint" id="<?php echo $fkIdPrefix; ?>division-hint"></p>
</div>
<script>
window.FK_SASH_DEFAULTS = <?php echo json_encode([
    'division' => $divisionDefault,
    'element_shape' => $shapeDefault,
    'product' => $productDefault,
    'sashes' => $sashesDefault,
    'prefix' => $fkIdPrefix,
], JSON_UNESCAPED_UNICODE); ?>;
</script>
