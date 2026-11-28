<?php
/**
 * CSS/JS für gemeinsame Positionserfassung
 * Optional: $documentItemsConfig (array), $documentItemsAssetBase (default ../../assets)
 */
$documentItemsAssetBase = $documentItemsAssetBase ?? '../../assets';
$documentItemsConfig = array_merge([
    'articleSearchEndpoint' => '../offers/article_search.php',
    'articleCreateEndpoint' => '../offers/create_article.php',
    'articlePurchasePricesEndpoint' => '../offers/article_purchase_prices.php',
    'unitSearchEndpoint' => '../settings/unit_search.php',
    'unitCreateEndpoint' => '../settings/create_unit.php',
    'defaultTaxRate' => (string)($defaultTaxRate ?? '20'),
    'defaultUnit' => (string)($defaultArticleUnit ?? 'Stk'),
    'defaultUnits' => [],
], $documentItemsConfig ?? []);

$unitClassFile = __DIR__ . '/../../modules/settings/article_unit.class.php';
if (empty($documentItemsConfig['defaultUnits']) && is_file($unitClassFile)) {
    require_once $unitClassFile;
    $documentItemsConfig['defaultUnits'] = array_map(static function ($unit) {
        return [
            'code' => (string)($unit['code'] ?? ''),
            'name' => (string)($unit['name'] ?? ''),
        ];
    }, ArticleUnit::getDefaultsForDropdown());
    if (empty($documentItemsConfig['defaultUnit']) || $documentItemsConfig['defaultUnit'] === 'Stk') {
        $documentItemsConfig['defaultUnit'] = ArticleUnit::getDefaultCode();
    }
}
?>
<link rel="stylesheet" href="<?php echo htmlspecialchars($documentItemsAssetBase); ?>/css/document_items.css?v=20260724a">
<script>
window.DocumentItemsConfig = <?php echo json_encode($documentItemsConfig, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
window.UnitFieldConfig = window.DocumentItemsConfig;
</script>
<script src="<?php echo htmlspecialchars($documentItemsAssetBase); ?>/js/unit_fields.js"></script>
<script src="<?php echo htmlspecialchars($documentItemsAssetBase); ?>/js/document_items.js?v=20260728b"></script>
<script src="<?php echo htmlspecialchars($documentItemsAssetBase); ?>/js/calc_modal.js?v=20260715c"></script>
<?php
if (class_exists('Hook')) {
    Hook::doAction('document_items_assets');
}
?>
