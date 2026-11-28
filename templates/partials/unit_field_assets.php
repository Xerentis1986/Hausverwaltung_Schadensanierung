<?php
/**
 * CSS/JS für Einheiten-Dropdown (Artikelstamm, Bestellungen, etc.)
 * Optional: $unitFieldConfig (array), $unitFieldAssetBase (default ../../assets)
 */
$unitFieldAssetBase = $unitFieldAssetBase ?? '../../assets';
$unitFieldConfig = array_merge([
    'unitCreateEndpoint' => '../settings/create_unit.php',
    'defaultUnit' => 'Stk',
    'defaultUnits' => [],
], $unitFieldConfig ?? []);

$unitClassFile = __DIR__ . '/../../modules/settings/article_unit.class.php';
if (empty($unitFieldConfig['defaultUnits']) && is_file($unitClassFile)) {
    require_once $unitClassFile;
    $unitFieldConfig['defaultUnits'] = array_map(static function ($unit) {
        return [
            'code' => (string)($unit['code'] ?? ''),
            'name' => (string)($unit['name'] ?? ''),
        ];
    }, ArticleUnit::getDefaultsForDropdown());
    if (empty($unitFieldConfig['defaultUnit']) || $unitFieldConfig['defaultUnit'] === 'Stk') {
        $unitFieldConfig['defaultUnit'] = ArticleUnit::getDefaultCode();
    }
}
?>
<link rel="stylesheet" href="<?php echo htmlspecialchars($unitFieldAssetBase); ?>/css/document_items.css">
<script>
window.UnitFieldConfig = <?php echo json_encode($unitFieldConfig, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
</script>
<script src="<?php echo htmlspecialchars($unitFieldAssetBase); ?>/js/unit_fields.js"></script>
