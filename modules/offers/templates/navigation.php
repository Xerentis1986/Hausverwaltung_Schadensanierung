<?php
/**
 * Navigation Template
 * CRM & ERP System
 */

require_once __DIR__ . '/paths.php';
$r = crm_path_to_root();
require_once __DIR__ . '/../modules/settings/settings.class.php';
require_once __DIR__ . '/../../../includes/ModuleRollout.php';

$currentPage = basename($_SERVER['PHP_SELF'], '.php');
$currentModule = basename(dirname($_SERVER['PHP_SELF']));
$navCurrentUser = Auth::getCurrentUser();
if (!is_array($navCurrentUser)) {
    $navCurrentUser = [];
}
$navCurrentRole = $navCurrentUser['role'] ?? ($_SESSION['role'] ?? 'user');

function navModuleVisible($moduleKey) {
    global $navCurrentRole, $navCurrentUser;
    if (Auth::isMasterUser()) {
        return true;
    }
    if (!ModuleRollout::isVisibleInNav((string) $moduleKey, $navCurrentUser)) {
        return false;
    }
    return Settings::isModuleEnabledForRole($moduleKey, $navCurrentRole);
}

function isActive($module, $page = null) {
    global $currentModule, $currentPage;
    if ($page === null) {
        return $currentModule === $module ? 'active' : '';
    }
    return ($currentModule === $module && $currentPage === $page) ? 'active' : '';
}

$showProjectTabs = ($currentModule === 'projects' || $currentModule === 'time');
$showArticleTabs = ($currentModule === 'articles');
$showAdminTabs = Auth::isAdmin() && in_array($currentModule, ['trash', 'users', 'settings'], true);

$maintenanceNavDueCount = 0;
try {
    require_once __DIR__ . '/../modules/maintenance/maintenance.class.php';
    if (function_exists('db')) {
        $maintenanceNavDueCount = MaintenanceManager::getNavigationDueCount();
    }
} catch (Throwable $e) {
    $maintenanceNavDueCount = 0;
}
?>
<nav class="main-navigation">
    <ul class="nav-menu">
        <?php if (navModuleVisible('dashboard')): ?>
        <li class="nav-item <?php echo $currentPage === 'index' && $currentModule === 'crm-erp' ? 'active' : ''; ?>">
            <a href="<?php echo htmlspecialchars($r); ?>index.php" class="nav-link">
                <span class="nav-icon">🏠</span>
                <span class="nav-text">Dashboard</span>
            </a>
        </li>
        <?php endif; ?>
        
        <?php if (navModuleVisible('customers')): ?>
        <li class="nav-item <?php echo isActive('customers'); ?>">
            <a href="<?php echo htmlspecialchars($r); ?>modules/customers/index.php" class="nav-link">
                <span class="nav-icon">👥</span>
                <span class="nav-text">Kundenstamm</span>
            </a>
        </li>
        <?php endif; ?>
        
        <?php if (navModuleVisible('offers')): ?>
        <li class="nav-item <?php echo isActive('offers'); ?>">
            <a href="<?php echo htmlspecialchars($r); ?>modules/offers/index.php" class="nav-link">
                <span class="nav-icon">📄</span>
                <span class="nav-text">Angebote</span>
            </a>
        </li>
        <?php endif; ?>
        
        <?php if (navModuleVisible('orders')): ?>
        <li class="nav-item <?php echo isActive('orders'); ?>">
            <a href="<?php echo htmlspecialchars($r); ?>modules/orders/index.php" class="nav-link">
                <span class="nav-icon">📋</span>
                <span class="nav-text">Aufträge</span>
            </a>
        </li>
        <?php endif; ?>

        <?php if (navModuleVisible('delivery_notes')): ?>
        <li class="nav-item <?php echo isActive('delivery_notes'); ?>">
            <a href="<?php echo htmlspecialchars($r); ?>modules/delivery_notes/index.php" class="nav-link">
                <span class="nav-icon">🚛</span>
                <span class="nav-text">Lieferscheine</span>
            </a>
        </li>
        <?php endif; ?>

        <?php if (navModuleVisible('issue_slips')): ?>
        <li class="nav-item <?php echo isActive('issue_slips'); ?>">
            <a href="<?php echo htmlspecialchars($r); ?>modules/issue_slips/index.php" class="nav-link">
                <span class="nav-icon">📦</span>
                <span class="nav-text">Ausfolgescheine</span>
            </a>
        </li>
        <?php endif; ?>
        
        <?php if (navModuleVisible('invoices')): ?>
        <li class="nav-item <?php echo isActive('invoices'); ?>">
            <a href="<?php echo htmlspecialchars($r); ?>modules/invoices/index.php" class="nav-link">
                <span class="nav-icon">💶</span>
                <span class="nav-text">Rechnungen</span>
            </a>
        </li>
        <?php endif; ?>
        
        <?php if (navModuleVisible('reminders')): ?>
        <li class="nav-item <?php echo isActive('reminders'); ?>">
            <a href="<?php echo htmlspecialchars($r); ?>modules/reminders/index.php" class="nav-link">
                <span class="nav-icon">⚠</span>
                <span class="nav-text">Mahnungen</span>
            </a>
        </li>
        <?php endif; ?>
        
        <?php if (navModuleVisible('expenses')): ?>
        <li class="nav-item <?php echo isActive('expenses'); ?>">
            <a href="<?php echo htmlspecialchars($r); ?>modules/expenses/index.php" class="nav-link">
                <span class="nav-icon">💸</span>
                <span class="nav-text">Ausgaben & ER</span>
            </a>
        </li>
        <?php endif; ?>
        
        <?php if (navModuleVisible('payments')): ?>
        <li class="nav-item <?php echo isActive('payments'); ?>">
            <a href="<?php echo htmlspecialchars($r); ?>modules/payments/index.php" class="nav-link">
                <span class="nav-icon">💰</span>
                <span class="nav-text">Zahlungen</span>
            </a>
        </li>
        <?php endif; ?>
        
        <?php if (navModuleVisible('cashbook')): ?>
        <li class="nav-item <?php echo isActive('cashbook'); ?>">
            <a href="<?php echo htmlspecialchars($r); ?>modules/cashbook/index.php" class="nav-link">
                <span class="nav-icon">📒</span>
                <span class="nav-text">Kassabuch</span>
            </a>
        </li>
        <?php endif; ?>
        
        <?php if (navModuleVisible('projects')): ?>
        <li class="nav-item <?php echo ($currentModule === 'projects' || $currentModule === 'time') ? 'active' : ''; ?>">
            <a href="<?php echo htmlspecialchars($r); ?>modules/projects/index.php" class="nav-link">
                <span class="nav-icon">📁</span>
                <span class="nav-text">Projekte</span>
            </a>
        </li>
        <?php endif; ?>

        <?php if (navModuleVisible('maintenance')): ?>
        <li class="nav-item <?php echo isActive('maintenance'); ?>">
            <a href="<?php echo htmlspecialchars($r); ?>modules/maintenance/index.php" class="nav-link">
                <span class="nav-icon-wrap">
                    <span class="nav-icon" aria-hidden="true">🔧</span>
                    <?php if ($maintenanceNavDueCount > 0): ?>
                        <?php
                        $badgeLabel = $maintenanceNavDueCount === 1
                            ? '1 fällige Wartungserinnerung'
                            : (int)$maintenanceNavDueCount . ' fällige Wartungserinnerungen';
                        $badgeText = $maintenanceNavDueCount > 99 ? '99+' : (string)(int)$maintenanceNavDueCount;
                        ?>
                        <span class="nav-count-badge" title="<?php echo htmlspecialchars($badgeLabel); ?>" aria-label="<?php echo htmlspecialchars($badgeLabel); ?>"><?php echo htmlspecialchars($badgeText); ?></span>
                    <?php endif; ?>
                </span>
                <span class="nav-text">Wartung</span>
            </a>
        </li>
        <?php endif; ?>

        <?php if (navModuleVisible('controlling')): ?>
        <li class="nav-item <?php echo $currentModule === 'controlling' ? 'active' : ''; ?>">
            <a href="<?php echo htmlspecialchars($r); ?>modules/controlling/index.php" class="nav-link">
                <span class="nav-icon">📈</span>
                <span class="nav-text">Nachkalkulation</span>
            </a>
        </li>
        <?php endif; ?>
        
        <?php if (navModuleVisible('reports')): ?>
        <li class="nav-item <?php echo isActive('reports'); ?>">
            <a href="<?php echo htmlspecialchars($r); ?>modules/reports/index.php" class="nav-link">
                <span class="nav-icon">📊</span>
                <span class="nav-text">Auswertungen</span>
            </a>
        </li>
        <?php endif; ?>

        <?php if (navModuleVisible('articles')): ?>
        <li class="nav-item <?php echo ($currentModule === 'articles') ? 'active' : ''; ?>">
            <a href="<?php echo htmlspecialchars($r); ?>modules/articles/index.php" class="nav-link">
                <span class="nav-icon">📦</span>
                <span class="nav-text">Lager / Artikel</span>
            </a>
        </li>
        <?php endif; ?>

        <?php if (navModuleVisible('inventur')):
            require_once __DIR__ . '/../../../includes/License.php';
            $navInventurHref = License::isModuleAccessible('inventur')
                ? 'modules/inventur/index.php'
                : 'modules/inventur/license.php';
        ?>
        <li class="nav-item <?php echo ($currentModule === 'inventur') ? 'active' : ''; ?>">
            <a href="<?php echo htmlspecialchars($r . $navInventurHref); ?>" class="nav-link">
                <span class="nav-icon">📋</span>
                <span class="nav-text">Inventur</span>
            </a>
        </li>
        <?php endif; ?>
        
        <?php if (navModuleVisible('suppliers')): ?>
        <li class="nav-item <?php echo isActive('suppliers'); ?>">
            <a href="<?php echo htmlspecialchars($r); ?>modules/suppliers/index.php" class="nav-link">
                <span class="nav-icon">🏭</span>
                <span class="nav-text">Lieferanten</span>
            </a>
        </li>
        <?php endif; ?>
        
        <?php if (navModuleVisible('purchase_orders')): ?>
        <li class="nav-item <?php echo isActive('purchase_orders'); ?>">
            <a href="<?php echo htmlspecialchars($r); ?>modules/purchase_orders/index.php" class="nav-link">
                <span class="nav-icon">🚚</span>
                <span class="nav-text">Bestellungen</span>
            </a>
        </li>
        <?php endif; ?>
        
        <?php if (Auth::isAdmin() && navModuleVisible('administration')): ?>
        <li class="nav-item <?php echo $showAdminTabs ? 'active' : ''; ?>" style="border-top: 1px solid rgba(255,255,255,0.1); margin-top: 10px; padding-top: 10px;">
            <a href="<?php echo htmlspecialchars($r); ?>modules/settings/index.php" class="nav-link">
                <span class="nav-icon">🔐</span>
                <span class="nav-text">Verwaltung</span>
            </a>
        </li>
        <?php endif; ?>

        <?php if (navModuleVisible('help')): ?>
        <li class="nav-item <?php echo isActive('help'); ?>">
            <a href="<?php echo htmlspecialchars($r); ?>modules/help/index.php" class="nav-link"
               onclick="window.open(this.href,'crmHelpManual','width=1400,height=900,left=80,top=60,menubar=no,toolbar=no,location=yes,status=yes,resizable=yes,scrollbars=yes'); return false;">
                <span class="nav-icon">❓</span>
                <span class="nav-text">Hilfe</span>
            </a>
        </li>
        <?php endif; ?>

        <?php if (navModuleVisible('warehouse_worker')): ?>
        <li class="nav-item <?php echo isActive('warehouse_worker'); ?>">
            <a href="<?php echo htmlspecialchars($r); ?>modules/warehouse_worker/mobile.php" class="nav-link">
                <span class="nav-icon">📱</span>
                <span class="nav-text">Lager-Scan</span>
            </a>
        </li>
        <?php endif; ?>
    </ul>

    <?php if ($showProjectTabs || $showArticleTabs || $showAdminTabs): ?>
    <div class="nav-inline-tabs">
        <?php if ($showProjectTabs): ?>
            <a href="<?php echo htmlspecialchars($r); ?>modules/projects/index.php" class="nav-inline-tab <?php echo ($currentModule === 'projects' && $currentPage !== 'calendar') ? 'active' : ''; ?>">Projektliste</a>
            <a href="<?php echo htmlspecialchars($r); ?>modules/projects/calendar.php" class="nav-inline-tab <?php echo ($currentModule === 'projects' && $currentPage === 'calendar') ? 'active' : ''; ?>">Einsatzplanung</a>
            <a href="<?php echo htmlspecialchars($r); ?>modules/time/mobile.php" class="nav-inline-tab <?php echo $currentModule === 'time' ? 'active' : ''; ?>">Mobile Zeiterfassung</a>
        <?php endif; ?>
        <?php if ($showArticleTabs): ?>
            <a href="<?php echo htmlspecialchars($r); ?>modules/articles/index.php" class="nav-inline-tab <?php echo ($currentModule === 'articles' && $currentPage === 'index') ? 'active' : ''; ?>">Lagerbestand</a>
            <a href="<?php echo htmlspecialchars($r); ?>modules/purchase_orders/index.php?suggestion=1" class="nav-inline-tab">Bestellvorschläge</a>
            <a href="<?php echo htmlspecialchars($r); ?>modules/suppliers/index.php" class="nav-inline-tab">Lieferanten</a>
            <a href="<?php echo htmlspecialchars($r); ?>modules/articles/categories.php" class="nav-inline-tab <?php echo ($currentModule === 'articles' && $currentPage === 'categories') ? 'active' : ''; ?>">Kategorien</a>
        <?php endif; ?>
        <?php if ($showAdminTabs): ?>
            <a href="<?php echo htmlspecialchars($r); ?>modules/trash/index.php" class="nav-inline-tab <?php echo isActive('trash'); ?>">Papierkorb</a>
            <a href="<?php echo htmlspecialchars($r); ?>modules/users/index.php" class="nav-inline-tab <?php echo isActive('users'); ?>">Benutzer</a>
            <a href="<?php echo htmlspecialchars($r); ?>modules/settings/index.php" class="nav-inline-tab <?php echo isActive('settings'); ?>">Einstellungen</a>
        <?php endif; ?>
    </div>
    <?php endif; ?>
</nav>
