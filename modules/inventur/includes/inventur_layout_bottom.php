<?php
require_once __DIR__ . '/../../../includes/version.php';
$inventurAssetV = defined('CRM_RELEASE_VERSION') ? CRM_RELEASE_VERSION : '1';
?>
</main>
<script src="assets/inventur.js?v=<?php echo htmlspecialchars($inventurAssetV); ?>"></script>
<?php include __DIR__ . '/../../../templates/footer.php'; ?>
</body>
</html>
