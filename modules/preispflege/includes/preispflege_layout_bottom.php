<?php
require_once __DIR__ . '/../../../includes/version.php';
$preispflegeAssetV = defined('CRM_RELEASE_VERSION') ? CRM_RELEASE_VERSION : '1';
?>
</main>
<script src="assets/preispflege.js?v=<?php echo htmlspecialchars($preispflegeAssetV); ?>"></script>
<?php include __DIR__ . '/../../../templates/footer.php'; ?>
</body>
</html>
