</main>
<?php if (($activeNav ?? '') !== 'settings'): ?>
<?php
/**
 * Wichtig: mail.js MUSS vor dem TinyMCE-CDN laufen und darf NIE von
 * MailService-Parse-Errors blockiert werden.
 * Deshalb: Config nur aus bereits geladener Klasse / Fallback – kein require.
 */
require_once __DIR__ . '/mail_tinymce_config.php';
?>
<script>
window.CRM_MAIL_TINYMCE = <?php echo crm_mail_tinymce_json_safe(); ?>;
</script>
<script src="assets/mail_editor.js?v=4"></script>
<script src="assets/mail.js?v=9"></script>
<script src="https://cdn.jsdelivr.net/npm/tinymce@7.6.0/tinymce.min.js" crossorigin="anonymous" async></script>
<?php endif; ?>
<?php include __DIR__ . '/../../../templates/footer.php'; ?>
</body>
</html>
