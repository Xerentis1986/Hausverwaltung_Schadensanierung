<?php
/**
 * Gemeinsamer Positionsblock (Angebots-Layout)
 *
 * Erwartet: $items
 * Optional: $docItemsSectionClass, $docItemsTitle, $docItemsHint, $docItemsFooterHtml,
 *           $docItemsShowArticleList (bool), $docItemsIncludeArticleId (bool)
 */
require_once __DIR__ . '/../../includes/document_items_helpers.php';

$docItemsSectionClass = $docItemsSectionClass ?? 'form-section';
$docItemsTitle = $docItemsTitle ?? '📦 Positionen';
$docItemsHint = $docItemsHint ?? 'Tipp: Normal fließt in die Belegsumme. Zwischensumme addiert die Preiszeilen des aktuellen Blocks und bleibt aus der Gesamtsumme draußen.';
$docItemsShowArticleList = $docItemsShowArticleList ?? true;
$docItemsIncludeArticleId = $docItemsIncludeArticleId ?? false;
$docItemsFooterHtml = $docItemsFooterHtml ?? '';

if (empty($items)) {
    $items = [[
        'position' => 1,
        'item_type' => 'normal',
        'outline_position' => null,
        'description' => '',
        'quantity' => 1,
        'unit' => 'Stk',
        'unit_price' => 0,
        'discount_percent' => 0,
        'discount_amount' => 0,
        'total_price' => 0,
    ]];
}
?>
<div class="<?php echo htmlspecialchars($docItemsSectionClass); ?>">
    <h3><?php echo $docItemsTitle; ?></h3>
    <?php if ($docItemsHint !== ''): ?>
    <p class="hint" style="margin-bottom: 15px;"><?php echo $docItemsHint; ?></p>
    <?php endif; ?>

    <div class="positions-header">
        <div></div>
        <div>Pos.</div>
        <div>Glied.</div>
        <div>Typ</div>
        <div>Art.-Nr.</div>
        <div>Artikel / Beschreibung</div>
        <div>Menge</div>
        <div>Einheit</div>
        <div>Preis</div>
        <div>Rab.%</div>
        <div>Rab.€</div>
        <div>Gesamt</div>
        <div></div>
    </div>

    <div id="items-container" data-custom-items="1"<?php echo $docItemsIncludeArticleId ? ' data-include-article-id="1"' : ''; ?>>
        <?php foreach ($items as $index => $item): ?>
            <?php document_items_render_row($item, $index, $docItemsIncludeArticleId); ?>
        <?php endforeach; ?>
    </div>

    <button type="button" id="add-item-row" class="btn btn-secondary" style="margin-top: 15px;">
        + Position hinzufügen
    </button>
    <?php if ($docItemsShowArticleList): ?>
    <button type="button" class="btn btn-info" style="margin-top: 15px;" onclick="openArticleListModal()">📚 Artikelliste</button>
    <?php endif; ?>
    <?php
    if (class_exists('Hook')) {
        ob_start();
        Hook::doAction('document_items_extra_buttons', [
            'document_type' => $docItemsDocumentType ?? null,
            'document_id' => $docItemsDocumentId ?? null,
        ]);
        $docItemsExtraButtons = trim((string) ob_get_clean());
        if ($docItemsExtraButtons !== '') {
            echo '<div class="doc-items-extra-buttons" style="margin-top:12px;display:flex;gap:8px;flex-wrap:wrap;align-items:center;">' . $docItemsExtraButtons . '</div>';
        }
    }
    ?>

    <?php if ($docItemsFooterHtml !== ''): ?>
        <?php echo $docItemsFooterHtml; ?>
    <?php endif; ?>
</div>
