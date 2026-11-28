<?php
/**
 * Konfigurator-Modal in Beleg-Formularen (Angebot, Auftrag, Rechnung)
 */
if (!function_exists('fk_doc_options')) {
    function fk_doc_options(string $category, ?int $parentId, string $selected, ?string $parentManufacturer = null): string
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
}

$fkDefaults = [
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
    'division_type' => 'teilig_1',
    'opening_sashes' => ['dreh_kipp_re'],
];

$colorInnerMeta = [];
$colorOuterMeta = [];
foreach (FensterKonfigurator::getCatalogByCategory('color_inner') as $c) {
    $colorInnerMeta[$c['code']] = $c['meta']['hex'] ?? '#f8fafc';
}
foreach (FensterKonfigurator::getCatalogByCategory('color_outer') as $c) {
    $colorOuterMeta[$c['code']] = $c['meta']['hex'] ?? '#64748b';
}
?>
<div class="modal-overlay" id="fenster-konfigurator-modal">
    <div class="modal fk-doc-modal" role="dialog" aria-modal="true" aria-labelledby="fk-doc-modal-title">
        <div class="fk-doc-modal-header">
            <h3 id="fk-doc-modal-title">🪟 Fenster / Tür / Beschattung konfigurieren</h3>
            <p class="hint">Konfiguration wird direkt als neue Belegposition übernommen.</p>
        </div>

        <div class="fk-doc-modal-body">
        <div id="fk-doc-form" class="fk-layout fk-doc-layout">
            <input type="hidden" id="fk-doc-product_type" value="<?php echo htmlspecialchars($fkDefaults['product_type']); ?>">

            <div>
                <div class="fk-product-tabs">
                    <button type="button" class="fk-product-tab active" data-product="fenster">Fenster</button>
                    <button type="button" class="fk-product-tab" data-product="tuer">Tür</button>
                    <button type="button" class="fk-product-tab" data-product="beschattung">Beschattung</button>
                </div>

                <div class="fk-panel fk-section active" data-section="fenster_tuer">
                    <h3>Produktauswahl &amp; Profil</h3>
                    <div class="fk-grid fk-window-only">
                        <div class="fk-field">
                            <label for="fk-doc-manufacturer">Profilhersteller</label>
                            <select id="fk-doc-manufacturer" required>
                                <option value="">— Hersteller —</option>
                                <?php echo fk_doc_options('manufacturer', null, $fkDefaults['manufacturer']); ?>
                            </select>
                        </div>
                        <div class="fk-field">
                            <label for="fk-doc-profile_system">Profilvariante</label>
                            <select id="fk-doc-profile_system">
                                <option value="">— Profil wählen —</option>
                                <?php echo fk_doc_options('profile_system', null, $fkDefaults['profile_system'], $fkDefaults['manufacturer']); ?>
                            </select>
                        </div>
                        <div class="fk-field">
                            <label for="fk-doc-glazing">Verglasung</label>
                            <select id="fk-doc-glazing"><?php echo fk_doc_options('glazing', null, $fkDefaults['glazing']); ?></select>
                        </div>
                        <div class="fk-field">
                            <label for="fk-doc-material">Ausführungsvariante</label>
                            <select id="fk-doc-material"><?php echo fk_doc_options('material', null, $fkDefaults['material']); ?></select>
                        </div>
                    </div>
                </div>

                <div class="fk-panel fk-section" data-section="beschattung">
                    <h3>Beschattung</h3>
                    <div class="fk-grid fk-shade-only fk-hidden">
                        <div class="fk-field">
                            <label for="fk-doc-shading_type">Beschattungsart</label>
                            <select id="fk-doc-shading_type"><?php echo fk_doc_options('shading_type', null, $fkDefaults['shading_type']); ?></select>
                        </div>
                    </div>
                </div>

                <?php
                $fkIdPrefix = 'fk-doc-';
                include __DIR__ . '/config_teilung_fields.php';
                ?>

                <div class="fk-panel fk-section active" data-section="fenster_tuer">
                    <h3>Farben &amp; Ausstattung</h3>
                    <div class="fk-grid fk-window-only">
                        <div class="fk-field">
                            <label for="fk-doc-color_inner">Farbe innen</label>
                            <select id="fk-doc-color_inner"><?php echo fk_doc_options('color_inner', null, $fkDefaults['color_inner']); ?></select>
                        </div>
                        <div class="fk-field">
                            <label for="fk-doc-color_outer">Farbe außen</label>
                            <select id="fk-doc-color_outer"><?php echo fk_doc_options('color_outer', null, $fkDefaults['color_outer']); ?></select>
                        </div>
                        <div class="fk-field">
                            <label for="fk-doc-decor">Dekor / Sonderfarbe</label>
                            <select id="fk-doc-decor"><?php echo fk_doc_options('decor', null, $fkDefaults['decor']); ?></select>
                        </div>
                        <div class="fk-field">
                            <label for="fk-doc-hardware">Beschlagsvariante</label>
                            <select id="fk-doc-hardware"><?php echo fk_doc_options('hardware', null, $fkDefaults['hardware']); ?></select>
                        </div>
                        <div class="fk-field">
                            <label for="fk-doc-handle">Griff</label>
                            <select id="fk-doc-handle"><?php echo fk_doc_options('handle', null, $fkDefaults['handle']); ?></select>
                        </div>
                        <div class="fk-field">
                            <label for="fk-doc-windowsill">Fensterbankanschluss</label>
                            <select id="fk-doc-windowsill"><?php echo fk_doc_options('windowsill', null, $fkDefaults['windowsill']); ?></select>
                        </div>
                        <div class="fk-field">
                            <label for="fk-doc-purenit">Purenitsockel</label>
                            <select id="fk-doc-purenit"><?php echo fk_doc_options('purenit', null, $fkDefaults['purenit']); ?></select>
                        </div>
                        <div class="fk-field fk-door-only fk-hidden">
                            <label for="fk-doc-threshold">Schwellenart</label>
                            <select id="fk-doc-threshold"><?php echo fk_doc_options('threshold', null, $fkDefaults['threshold']); ?></select>
                        </div>
                    </div>
                </div>

                <div class="fk-panel">
                    <h3>Maße &amp; Preis</h3>
                    <div class="fk-grid">
                        <div class="fk-field">
                            <label for="fk-doc-width_mm">Breite (mm)</label>
                            <input type="number" id="fk-doc-width_mm" min="1" step="1" value="<?php echo (int) $fkDefaults['width_mm']; ?>">
                        </div>
                        <div class="fk-field">
                            <label for="fk-doc-height_mm">Höhe (mm)</label>
                            <input type="number" id="fk-doc-height_mm" min="1" step="1" value="<?php echo (int) $fkDefaults['height_mm']; ?>">
                        </div>
                        <div class="fk-field">
                            <label for="fk-doc-quantity">Stückanzahl</label>
                            <input type="number" id="fk-doc-quantity" min="0.01" step="0.01" value="<?php echo htmlspecialchars((string) $fkDefaults['quantity']); ?>">
                        </div>
                        <div class="fk-field">
                            <label for="fk-doc-unit_price">Einzelpreis (€)</label>
                            <input type="number" id="fk-doc-unit_price" min="0" step="0.01" value="<?php echo htmlspecialchars((string) $fkDefaults['unit_price']); ?>">
                        </div>
                    </div>
                    <div class="fk-total-box">Zeilensumme: <strong id="fk-doc-line-total">0,00 €</strong></div>
                    <div class="fk-field" style="margin-top:12px;">
                        <label for="fk-doc-notes">Montagehinweis (in Positionstext)</label>
                        <textarea id="fk-doc-notes" placeholder="z. B. Einbauort, Sonderwünsche"><?php echo htmlspecialchars($fkDefaults['notes']); ?></textarea>
                    </div>
                </div>
            </div>

            <div class="fk-preview-wrap">
                <div class="fk-panel">
                    <h3>Vorschau</h3>
                <div class="fk-preview-box">
                    <div id="fk-doc-sketch-host" class="fk-sketch-host" aria-label="Technische Skizze"></div>
                    <dl class="fk-preview-meta" id="fk-doc-preview-dl"></dl>
                </div>
                </div>
            </div>
        </div>
        </div>

        <div class="fk-doc-modal-footer modal-actions">
            <label class="fk-doc-persist-label">
                <input type="checkbox" id="fk-doc-persist" value="1"> Konfiguration zusätzlich speichern
            </label>
            <div class="fk-doc-modal-footer-btns">
                <button type="button" class="btn btn-secondary" onclick="closeFensterKonfiguratorModal()">Abbrechen</button>
                <button type="button" class="btn btn-success" id="fk-doc-apply-btn">In Position übernehmen</button>
            </div>
        </div>
    </div>
</div>
<script>
window.FK_DOC_COLOR_META = {
    inner: <?php echo json_encode($colorInnerMeta, JSON_UNESCAPED_UNICODE); ?>,
    outer: <?php echo json_encode($colorOuterMeta, JSON_UNESCAPED_UNICODE); ?>
};
</script>
