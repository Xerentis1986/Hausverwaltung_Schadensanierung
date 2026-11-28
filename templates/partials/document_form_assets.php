<?php
/**
 * Gemeinsame Assets für Belegformulare (Kunde, Einheiten)
 */
$documentFormAssetBase = $documentFormAssetBase ?? '../../assets';
$documentFormConfig = array_merge([
    'customerSearchEndpoint' => '../customers/customer_search.php',
    'customerCreateEndpoint' => '../customers/create_customer_ajax.php',
    'unitSearchEndpoint' => '../settings/unit_search.php',
    'unitCreateEndpoint' => '../settings/create_unit.php',
    'defaultUnit' => 'Stk',
], $documentFormConfig ?? []);
if (class_exists('ArticleUnit')) {
    $documentFormConfig['defaultUnit'] = ArticleUnit::getDefaultCode();
}
?>
<link rel="stylesheet" href="<?php echo htmlspecialchars($documentFormAssetBase); ?>/css/document_form.css">
<script>
window.DocumentFormConfig = <?php echo json_encode($documentFormConfig, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
</script>
<script src="<?php echo htmlspecialchars($documentFormAssetBase); ?>/js/document_customer.js"></script>
<script src="<?php echo htmlspecialchars($documentFormAssetBase); ?>/js/document_project.js"></script>
