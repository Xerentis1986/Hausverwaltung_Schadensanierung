<?php
/**
 * Online-Liste für Masteruser und Admin (gleicher Endpunkt).
 */
if (!class_exists('Auth') || !Auth::isLoggedIn() || !Auth::isAdmin()) {
    return;
}
if (!function_exists('crm_path_to_root')) {
    $paths = dirname(__DIR__) . '/paths.php';
    if (is_file($paths)) {
        require_once $paths;
    }
}
$crmPresenceRoot = isset($crmJsRoot) ? $crmJsRoot : (function_exists('crm_path_to_root') ? crm_path_to_root() : '');
$presenceTitle = isset($presenceTitle) ? (string) $presenceTitle : 'Benutzer online';
$presenceHint = isset($presenceHint) ? (string) $presenceHint : 'Online = letzte Aktivität vor weniger als 2 Minuten.';
?>
<link rel="stylesheet" href="<?php echo htmlspecialchars($crmPresenceRoot); ?>assets/css/presence.css?v=pres-2">
<div class="presence-panel">
    <div class="presence-head">
        <h3><?php echo htmlspecialchars($presenceTitle); ?></h3>
        <span class="presence-count" data-presence-count></span>
    </div>
    <?php if ($presenceHint !== ''): ?>
        <p class="hint"><?php echo htmlspecialchars($presenceHint); ?></p>
    <?php endif; ?>
    <div class="presence-table-wrap">
        <table class="data-table presence-table" data-enhanced="1">
            <thead>
                <tr>
                    <th class="presence-dot-cell" aria-label="Status"></th>
                    <th class="presence-col-name">Name</th>
                    <th class="presence-col-user">Benutzername</th>
                    <th class="presence-col-role">Rolle</th>
                    <th class="presence-col-seen">Zuletzt gesehen</th>
                </tr>
            </thead>
            <tbody data-presence-list>
                <tr><td colspan="5" class="presence-empty">Lade …</td></tr>
            </tbody>
        </table>
    </div>
</div>
<script>
window.CRM_PRESENCE = {
    url: <?php echo json_encode($crmPresenceRoot . 'modules/system/presence.php', JSON_UNESCAPED_SLASHES); ?>,
    interval: 15000
};
</script>
<script src="<?php echo htmlspecialchars($crmPresenceRoot); ?>assets/js/presence.js?v=pres-2"></script>
