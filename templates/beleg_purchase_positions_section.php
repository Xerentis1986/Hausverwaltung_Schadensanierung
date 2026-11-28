<?php
/**
 * Positionsblock für Einkaufsbelege (Bestellung)
 *
 * @var array $items
 * @var string $addRowButtonId
 * @var string $positionsHint
 */
$items = $items ?? [];
$addRowButtonId = $addRowButtonId ?? 'add-purchase-item-row';
$positionsHint = $positionsHint ?? 'Tipp: In der Beschreibung tippen Sie den Artikelnamen ein – Vorschläge erscheinen automatisch. Der EK-Preis wird aus dem Artikelstamm übernommen.';
if (!function_exists('document_items_render_unit_field')) {
    require_once __DIR__ . '/../includes/document_items_helpers.php';
    document_items_load_modal_data();
}
?>
<div class="form-section">
    <h3>📦 Positionen</h3>
    <?php if ($positionsHint !== ''): ?>
        <p class="hint" style="margin-bottom: 15px;">💡 <?php echo htmlspecialchars($positionsHint); ?></p>
    <?php endif; ?>

    <div class="positions-header purchase-positions">
        <div>Pos.</div>
        <div>Artikel / Beschreibung</div>
        <div>Menge</div>
        <div>Einheit</div>
        <div>EK-Preis</div>
        <div>Gesamt</div>
        <div></div>
    </div>

    <div id="items-container">
        <?php foreach ($items as $index => $item): ?>
            <div class="item-row purchase-positions is-normal" data-index="<?php echo (int)$index; ?>">
                <input type="number" name="items[<?php echo $index; ?>][position]"
                       value="<?php echo (int)$item['position']; ?>" class="item-position">
                <input type="hidden" name="items[<?php echo $index; ?>][item_type]" value="normal">
                <input type="hidden" name="items[<?php echo $index; ?>][article_id]"
                       value="<?php echo htmlspecialchars($item['article_id'] ?? ''); ?>" class="item-article-id">

                <div class="article-search-container">
                    <textarea name="items[<?php echo $index; ?>][description]" rows="2"
                              class="article-search" placeholder="Artikel suchen oder Beschreibung eingeben..."
                              required><?php echo htmlspecialchars($item['description'] ?? ''); ?></textarea>
                    <div class="article-suggestions"></div>
                </div>

                <input type="number" name="items[<?php echo $index; ?>][quantity]"
                       value="<?php echo htmlspecialchars((string)($item['quantity'] ?? 1)); ?>" step="0.01" class="item-quantity" required>

                <?php document_items_render_unit_field('items[' . (int)$index . '][unit]', (string)($item['unit'] ?? $defaultArticleUnit), false, $defaultArticleUnit); ?>

                <input type="number" name="items[<?php echo $index; ?>][unit_price]"
                       value="<?php echo htmlspecialchars((string)($item['unit_price'] ?? 0)); ?>" step="0.01"
                       class="item-unit-price" required>

                <input type="number" name="items[<?php echo $index; ?>][total_price]"
                       value="<?php echo htmlspecialchars((string)($item['total_price'] ?? 0)); ?>" step="0.01"
                       class="item-total" readonly>

                <button type="button" class="btn btn-sm btn-danger remove-item">×</button>
            </div>
        <?php endforeach; ?>
    </div>

    <button type="button" id="<?php echo htmlspecialchars($addRowButtonId); ?>" class="btn btn-secondary" style="margin-top: 15px;">
        + Position hinzufügen
    </button>
</div>
