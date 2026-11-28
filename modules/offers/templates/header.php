<?php
/**
 * Header Template
 * MasterDesk Pro
 */

require_once __DIR__ . '/paths.php';
require_once __DIR__ . '/../modules/settings/settings.class.php';

if (!isset($currentUser)) {
    $currentUser = Auth::getCurrentUser();
}
$r = crm_path_to_root();
$companyData = Settings::getCompanyData();
$companyLogo = trim((string)($companyData['logo'] ?? ''));
$logoPath = __DIR__ . '/../' . ltrim(str_replace('\\', '/', $companyLogo), '/');
$logoUrl = $r . 'assets/images/masterdesk-pro-logo.png';
if ($companyLogo !== '' && is_file($logoPath)) {
    $logoUrl = $r . ltrim(str_replace('\\', '/', $companyLogo), '/');
}
?>
<?php
$r = crm_path_to_root();
echo '<script>(function(){if(document.querySelector("link[data-crm-favicon]"))return;var h=' . json_encode($r . 'favicon.php', JSON_UNESCAPED_SLASHES) . ';var i=document.createElement("link");i.rel="icon";i.type="image/png";i.href=h;i.setAttribute("data-crm-favicon","1");document.head.appendChild(i);var a=document.createElement("link");a.rel="apple-touch-icon";a.href=h;document.head.appendChild(a);})();</script>';
?>
<header class="main-header">
    <div class="header-left">
        <a href="<?php echo htmlspecialchars($r); ?>index.php" class="logo" title="Zum Dashboard">
            <img src="<?php echo htmlspecialchars($logoUrl); ?>" alt="Firmenlogo" class="logo-image">
        </a>
    </div>
    
    <div class="header-right">
        <div class="user-menu">
            <span class="user-name">
                <?php echo htmlspecialchars(($currentUser['first_name'] ?? '') . ' ' . ($currentUser['last_name'] ?? '')); ?>
                <small>(<?php echo htmlspecialchars($currentUser['username'] ?? ''); ?>)</small>
            </span>
            <div class="user-dropdown">
                <a href="<?php echo htmlspecialchars($r); ?>modules/users/profile.php">Profil</a>
                <?php if (Auth::isAdmin()): ?>
                    <a href="<?php echo htmlspecialchars($r); ?>modules/users/index.php">Benutzerverwaltung</a>
                <?php endif; ?>
                <a href="<?php echo htmlspecialchars($r); ?>logout.php">Abmelden</a>
            </div>
        </div>
    </div>
</header>