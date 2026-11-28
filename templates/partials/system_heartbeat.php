<?php
/**
 * Heartbeat + Sperr-Modal. Minimaler Footer-Include.
 * Masteruser bleibt bedienbar; Nicht-Master werden bei Wartung/Force-Logout gesperrt.
 */
if (!class_exists('Auth') || !Auth::isLoggedIn()) {
    return;
}
if (!class_exists('SystemControl')) {
    $sc = dirname(__DIR__, 2) . '/includes/system_control.php';
    if (is_file($sc)) {
        require_once $sc;
    }
}
if (!class_exists('SystemControl')) {
    return;
}

$crmSysRoot = isset($crmJsRoot) ? $crmJsRoot : (function_exists('crm_path_to_root') ? crm_path_to_root() : '');
$initial = [];
try {
    $initial = SystemControl::clientState();
} catch (Throwable $e) {
    $initial = ['ok' => true, 'is_master' => Auth::isMasterUser(), 'maintenance' => null, 'force_save_logout' => null];
}
$isMaster = !empty($initial['is_master']);
?>
<link rel="stylesheet" href="<?php echo htmlspecialchars($crmSysRoot); ?>assets/css/system_control.css">
<div id="sysctrl-overlay" class="sysctrl-overlay" aria-hidden="true" role="alertdialog" aria-labelledby="sysctrl-title" aria-live="assertive">
    <div class="sysctrl-modal">
        <h2 id="sysctrl-title">Hinweis</h2>
        <p id="sysctrl-message"></p>
        <p id="sysctrl-extra"></p>
        <div id="sysctrl-countdown" class="sysctrl-countdown" aria-hidden="true"></div>
        <p id="sysctrl-status" class="sysctrl-status"></p>
    </div>
</div>
<div id="md-update-notice" class="alert alert-info updateinfo-banner md-update-notice" hidden role="status" aria-hidden="true">
    <div class="md-update-notice__text updateinfo-banner__text"></div>
    <button type="button" class="updateinfo-banner__dismiss" id="md-update-notice-dismiss">Für diese Sitzung ausblenden</button>
</div>
<script>
window.CRM_SYSTEM = {
    heartbeat: <?php echo json_encode($crmSysRoot . 'modules/system/heartbeat.php', JSON_UNESCAPED_SLASHES); ?>,
    logout: <?php echo json_encode($crmSysRoot . 'modules/system/forced_logout.php', JSON_UNESCAPED_SLASHES); ?>,
    clientError: <?php echo json_encode($crmSysRoot . 'modules/system/client_error.php', JSON_UNESCAPED_SLASHES); ?>,
    updateUrl: <?php echo json_encode($crmSysRoot . 'modules/updates/index.php', JSON_UNESCAPED_SLASHES); ?>,
    csrf: <?php echo json_encode(SystemControl::csrfToken(), JSON_UNESCAPED_SLASHES); ?>,
    interval: <?php echo (int) SystemControl::HEARTBEAT_INTERVAL_MS; ?>,
    isMaster: <?php echo $isMaster ? 'true' : 'false'; ?>,
    initial: <?php echo json_encode($initial, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>
};
</script>
<script src="<?php echo htmlspecialchars($crmSysRoot); ?>assets/js/system_heartbeat.js?v=sys-4"></script>
