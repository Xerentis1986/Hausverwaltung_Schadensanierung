<?php
/**
 * Header Template
 * MasterDesk Pro
 */

require_once __DIR__ . '/paths.php';
require_once __DIR__ . '/../modules/settings/settings.class.php';
require_once __DIR__ . '/branding.php';

if (!isset($currentUser) || !is_array($currentUser)) {
    $currentUser = Auth::getCurrentUser();
}
if (!is_array($currentUser)) {
    $currentUser = [];
}
$fieldAppOnlyUser = Auth::isFieldAppOnlyUser($currentUser);
$r = crm_path_to_root();
$companyData = Settings::getCompanyData();
$companyLogo = trim((string)($companyData['logo'] ?? ''));
$logoPath = __DIR__ . '/../' . ltrim(str_replace('\\', '/', $companyLogo), '/');
$logoUrl = $r . 'assets/images/masterdesk-pro-logo.png';
if ($companyLogo !== '' && is_file($logoPath)) {
    $logoUrl = $r . ltrim(str_replace('\\', '/', $companyLogo), '/');
}
?>
<?php crm_emit_viewport_bootstrap(); ?>
<?php crm_emit_favicon_bootstrap(); ?>
<?php
$pwaFile = __DIR__ . '/../includes/pwa.php';
if (is_file($pwaFile)) {
    require_once $pwaFile;
    echo crm_pwa_head_html($r);
}
?>
<header class="main-header<?php echo $fieldAppOnlyUser ? ' main-header--field-app' : ''; ?>">
    <div class="header-left">
        <?php if (!$fieldAppOnlyUser): ?>
        <button type="button" class="nav-toggle" id="nav-toggle" aria-expanded="false" aria-controls="main-navigation" aria-label="Navigation öffnen">
            <span class="nav-toggle__bar" aria-hidden="true"></span>
            <span class="nav-toggle__bar" aria-hidden="true"></span>
            <span class="nav-toggle__bar" aria-hidden="true"></span>
        </button>
        <?php endif; ?>
        <a href="<?php echo htmlspecialchars($fieldAppOnlyUser ? $r . 'modules/field_app/index.php' : $r . 'index.php'); ?>" class="logo" title="<?php echo $fieldAppOnlyUser ? 'Field App' : 'Zum Dashboard'; ?>">
            <img src="<?php echo htmlspecialchars($logoUrl); ?>" alt="Firmenlogo" class="logo-image">
        </a>
    </div>
    
    <div class="header-right">
        <?php
        $headerUpdateInfo = null;
        $remoteUpdateFile = __DIR__ . '/../includes/RemoteUpdateService.php';
        if (is_file($remoteUpdateFile) && class_exists('Auth') && Auth::isLoggedIn() && (Auth::isAdmin() || Auth::isMasterUser())) {
            require_once $remoteUpdateFile;
            if (isset($_GET['dismiss_updateinfo'])) {
                RemoteUpdateService::dismissNoticeForSession();
                $back = strtok((string) ($_SERVER['REQUEST_URI'] ?? ''), '?');
                if (!is_string($back) || $back === '') {
                    $back = $r . 'index.php';
                }
                header('Location: ' . $back);
                exit;
            }
            RemoteUpdateService::maybeBackgroundCheck(false);
            $headerUpdateInfo = RemoteUpdateService::adminNotice();
            if (is_array($headerUpdateInfo)) {
                echo '<a class="header-update-note" href="' . htmlspecialchars($r . 'modules/updates/index.php', ENT_QUOTES, 'UTF-8') . '" title="Systemupdate verfügbar">';
                echo 'Update ' . htmlspecialchars((string) $headerUpdateInfo['target'], ENT_QUOTES, 'UTF-8');
                echo '</a>';
            }
        }
        ?>
        <div class="user-menu">
            <span class="user-name">
                <?php echo htmlspecialchars(($currentUser['first_name'] ?? '') . ' ' . ($currentUser['last_name'] ?? '')); ?>
                <small>(<?php echo htmlspecialchars($currentUser['username'] ?? ''); ?>)</small>
            </span>
            <div class="user-dropdown">
                <a href="<?php echo htmlspecialchars($r); ?>modules/users/profile.php">Profil</a>
                <?php if (!$fieldAppOnlyUser && Auth::isAdmin()): ?>
                    <a href="<?php echo htmlspecialchars($r); ?>modules/users/index.php">Benutzerverwaltung</a>
                <?php endif; ?>
                <?php if (Auth::isMasterUser()): ?>
                    <a href="<?php echo htmlspecialchars($r); ?>modules/users/activity.php">Aktivitätsprotokoll</a>
                <?php endif; ?>
                <?php if (Auth::canOperateSystemControl()): ?>
                    <a href="<?php echo htmlspecialchars($r); ?>modules/system/index.php">Systemwartung</a>
                    <a href="<?php echo htmlspecialchars($r); ?>modules/compliance/index.php">Betrieb &amp; Wiederherstellung</a>
                <?php endif; ?>
                <a href="<?php echo htmlspecialchars($r); ?>logout.php">Abmelden</a>
            </div>
        </div>
    </div>
</header>
<?php
if (is_array($headerUpdateInfo ?? null)) {
    $updHref = $r . 'modules/updates/index.php';
    $dismissHref = htmlspecialchars((string) strtok((string) ($_SERVER['REQUEST_URI'] ?? ''), '?'), ENT_QUOTES, 'UTF-8');
    $sep = str_contains($dismissHref, '?') ? '&' : '?';
    echo '<div class="alert alert-info updateinfo-banner" role="status">';
    echo '<div class="updateinfo-banner__text"><strong>Benachrichtigung:</strong> Ein Systemupdate ist verfügbar. ';
    echo 'Installiert: <code>' . htmlspecialchars((string) $headerUpdateInfo['current'], ENT_QUOTES, 'UTF-8') . '</code>';
    echo ' · Ziel: <code>' . htmlspecialchars((string) $headerUpdateInfo['target'], ENT_QUOTES, 'UTF-8') . '</code>.';
    if (trim((string) $headerUpdateInfo['changelog']) !== '') {
        echo ' ' . htmlspecialchars((string) $headerUpdateInfo['changelog'], ENT_QUOTES, 'UTF-8');
    }
    echo ' <a href="' . htmlspecialchars($updHref, ENT_QUOTES, 'UTF-8') . '">Zu den Updates</a></div>';
    echo '<a class="updateinfo-banner__dismiss" href="' . $dismissHref . $sep . 'dismiss_updateinfo=1">Für diese Sitzung ausblenden</a>';
    echo '</div>';
}
?>