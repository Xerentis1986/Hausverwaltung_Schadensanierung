<?php
/**
 * Footer Template
 * MasterDesk Pro
 */
require_once __DIR__ . '/paths.php';
$r = crm_path_to_root();
require_once __DIR__ . '/branding.php';
require_once __DIR__ . '/../includes/version.php';

$showReleaseNotesModal = false;
$releaseNotesData = null;
if (class_exists('Auth') && Auth::isLoggedIn()) {
    require_once __DIR__ . '/../includes/release_notes.php';
    if (release_notes_should_show()) {
        $releaseNotesData = release_notes_for_current_period();
        if ($releaseNotesData !== null) {
            $showReleaseNotesModal = true;
            release_notes_mark_shown_for_session();
        }
    }
}
?>
<footer class="main-footer">
    <div class="footer-content">
        <p>&copy; <?php echo date('Y'); ?> MasterDesk Pro. Alle Rechte vorbehalten.</p>
        <p class="footer-version">Version <?php echo htmlspecialchars(CRM_RELEASE_VERSION); ?></p>
    </div>
</footer>

<?php if ($showReleaseNotesModal && is_array($releaseNotesData)): ?>
    <?php
    $releaseNotes = $releaseNotesData;
    include __DIR__ . '/partials/release_notes_modal.php';
    ?>
<?php endif; ?>

<?php crm_emit_favicon_bootstrap(); ?>
<script src="<?php echo htmlspecialchars($r); ?>assets/js/main.js"></script>
<script src="<?php echo htmlspecialchars($r); ?>assets/js/table-actions.js"></script>
<?php
$columnLayoutInc = __DIR__ . '/../includes/column_layout.php';
if (class_exists('Auth') && Auth::isLoggedIn() && is_file($columnLayoutInc)) {
    require_once $columnLayoutInc;
    echo column_layout_assets_html($r);
}
?>
<?php
// Modul-Status-Badge im Page-Header (nur In Entwicklung / Testphase)
if (class_exists('Auth') && Auth::isLoggedIn()) {
    $rolloutBadgePath = __DIR__ . '/../includes/ModuleRollout.php';
    if (is_file($rolloutBadgePath)) {
        require_once $rolloutBadgePath;
        $pageRolloutKey = (string) ($GLOBALS['module_rollout_page_key'] ?? '');
        if ($pageRolloutKey === '') {
            $pageRolloutKey = ModuleRollout::resolveKeyFromModuleDir(basename(dirname((string) ($_SERVER['PHP_SELF'] ?? ''))));
        }
        $pageRolloutBadgeHtml = ModuleRollout::renderStatusBadgeHtml($pageRolloutKey);
        if ($pageRolloutBadgeHtml !== '') {
            ?>
<script>
(function () {
    var html = <?php echo json_encode($pageRolloutBadgeHtml, JSON_UNESCAPED_UNICODE); ?>;
    if (!html) return;
    function inject() {
        var h1 = document.querySelector('.main-content .page-header h1');
        if (!h1 || h1.querySelector('.module-status-badge')) return;
        h1.insertAdjacentHTML('beforeend', ' ' + html);
    }
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', inject);
    } else {
        inject();
    }
})();
</script>
            <?php
        }
    }
}

// Helix Floating-Button (global, nach Footer – position:fixed)
if (class_exists('Auth') && Auth::isLoggedIn()) {
    $helixWidget = __DIR__ . '/partials/assistant_widget.php';
    if (is_file($helixWidget)) {
        include $helixWidget;
    }
}
$systemHeartbeat = __DIR__ . '/partials/system_heartbeat.php';
if (class_exists('Auth') && Auth::isLoggedIn() && is_file($systemHeartbeat)) {
    include $systemHeartbeat;
}
if (is_file(__DIR__ . '/../assets/js/pwa.js')) {
    $rPwa = isset($r) ? $r : (function_exists('crm_path_to_root') ? crm_path_to_root() : '');
    $pwaBase = function_exists('crm_web_base') ? crm_web_base() : $rPwa;
    echo '<script>document.documentElement.setAttribute("data-crm-base", ' . json_encode($pwaBase) . ');</script>';
    echo '<script src="' . htmlspecialchars($rPwa) . 'assets/js/pwa.js"></script>';
}
?>
