<?php
/**
 * Navigation Template – Treeview mit Kategorien
 * CRM & ERP System
 */

require_once __DIR__ . '/paths.php';
$r = crm_path_to_root();
require_once __DIR__ . '/../modules/settings/settings.class.php';
require_once __DIR__ . '/../includes/ModuleRollout.php';
require_once __DIR__ . '/../includes/ui_icons.php';
require_once __DIR__ . '/../includes/navigation_config.php';

$currentPage = basename($_SERVER['PHP_SELF'], '.php');
$currentModule = basename(dirname($_SERVER['PHP_SELF']));
$navCurrentUser = Auth::getCurrentUser();
if (!is_array($navCurrentUser)) {
    $navCurrentUser = [];
}
if (Auth::isFieldAppOnlyUser($navCurrentUser)) {
    return;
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

function navEsc($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function navCountSuffix($count) {
    if ((int) $count <= 0) {
        return '';
    }
    $text = (int) $count > 99 ? '99+' : (string) (int) $count;
    return ' (' . $text . ')';
}

function navCatalogHref(string $moduleKey, string $licensedHref): string
{
    require_once __DIR__ . '/../includes/License.php';
    if (License::isModuleAccessible($moduleKey)) {
        return $licensedHref;
    }
    return License::licensePageHref($moduleKey);
}

/**
 * Modul-Status-Badge (nur In Entwicklung / Testphase).
 *
 * @param array<string,mixed> $item
 */
function navItemStatusBadgeHtml(array $item): string
{
    $rolloutKey = trim((string) ($item['rollout_key'] ?? ''));
    if ($rolloutKey === '' && !empty($item['nav_key'])) {
        $rolloutKey = ModuleRollout::resolveKeyFromNavItem((string) $item['nav_key']);
    }
    if ($rolloutKey === '') {
        return '';
    }
    return ModuleRollout::renderStatusBadgeHtml($rolloutKey);
}

/**
 * @param array<int, array{show:bool,active:bool,label:string,href:string,attrs?:string,nav_key?:string,rollout_key?:string}> $items
 */
function navRenderTreeGroup($groupKey, $label, $icon, array $items) {
    global $r;

    $visible = array_values(array_filter($items, static function ($item) {
        return !empty($item['show']);
    }));
    if ($visible === []) {
        return;
    }

    $hasActive = false;
    foreach ($visible as $item) {
        if (!empty($item['active'])) {
            $hasActive = true;
            break;
        }
    }

    $groupClass = 'nav-item nav-item-group';
    if ($hasActive) {
        $groupClass .= ' active is-expanded';
    }
    ?>
    <li class="<?php echo navEsc($groupClass); ?>" data-nav-group="<?php echo navEsc($groupKey); ?>">
        <div class="nav-group-head">
            <span class="nav-link nav-admin-label" role="presentation">
                <span class="nav-icon" aria-hidden="true" title="<?php echo navEsc($label); ?>"><?php echo ui_icon_svg($icon, 20); ?></span>
                <span class="nav-text"><?php echo navEsc($label); ?></span>
            </span>
            <button type="button" class="nav-group-chevron" aria-expanded="<?php echo $hasActive ? 'true' : 'false'; ?>" aria-label="<?php echo navEsc($label . ' ein- oder ausklappen'); ?>"></button>
        </div>
        <ul class="nav-submenu">
            <?php foreach ($visible as $item):
                $statusBadge = navItemStatusBadgeHtml($item);
                ?>
            <li class="nav-subitem<?php echo !empty($item['active']) ? ' active' : ''; ?>">
                <a href="<?php echo navEsc($r . $item['href']); ?>" class="nav-sublink"<?php echo !empty($item['attrs']) ? ' ' . $item['attrs'] : ''; ?>>
                    <span class="nav-sublink-text"><?php echo navEsc($item['label']); ?></span><?php echo $statusBadge; ?>
                </a>
            </li>
            <?php endforeach; ?>
        </ul>
    </li>
    <?php
}

$navAdminAddonItems = [];
$addonNavBootEarly = __DIR__ . '/../core/Module/ModuleManager.php';
if (is_file($addonNavBootEarly)) {
    require_once $addonNavBootEarly;
    $navAdminAddonItems = ModuleManager::getAddonAdminNavigationItems();
}

$navCmsCanAccess = false;
$cmsAuthFile = __DIR__ . '/../modules/website/cms_auth.php';
if (is_file($cmsAuthFile)) {
    require_once $cmsAuthFile;
    $navCmsCanAccess = function_exists('cms_can_access') && cms_can_access();
}

$openLeadsNavCount = 0;
try {
    if (function_exists('db') && db()->tableExists('crm_tasks')) {
        require_once __DIR__ . '/../modules/crm_tasks/crm_task.class.php';
        $openLeadsNavCount = CrmTask::countOpen();
    }
} catch (Throwable $e) {
    $openLeadsNavCount = 0;
}

$maintenanceNavDueCount = 0;
$navMaintenanceLabel = 'Wartung';
try {
    $maintProfile = Settings::getMaintenanceProfile();
    if ($maintProfile === 'pool') {
        $navMaintenanceLabel = 'Pool-Wartung';
    } elseif ($maintProfile === 'fensterbau') {
        $navMaintenanceLabel = 'Fensterwartung';
    }
} catch (Throwable $e) {
    $navMaintenanceLabel = 'Wartung';
}
try {
    require_once __DIR__ . '/../modules/maintenance/maintenance.class.php';
    if (function_exists('db')) {
        $maintenanceNavDueCount = MaintenanceManager::getNavigationDueCount();
    }
} catch (Throwable $e) {
    $maintenanceNavDueCount = 0;
}

$navAddonItems = [];
if (is_file($addonNavBootEarly)) {
    foreach (ModuleManager::getAddonNavigationItems() as $addonNav) {
        if (!empty($addonNav['admin_only']) && !Auth::isAdmin()) {
            continue;
        }
        if (!navModuleVisible($addonNav['permission_key'])) {
            continue;
        }
        $navAddonItems[] = $addonNav;
    }
}

$navAdminSubItems = [];
if (Auth::isAdmin() && navModuleVisible('administration')) {
        $navAdminSubItems[] = [
            'show' => true,
            'active' => isActive('settings') === 'active',
            'label' => 'Einstellungen',
            'href' => 'modules/settings/index.php',
            'rollout_key' => 'administration',
        ];
        $navAdminSubItems[] = [
            'show' => true,
            'active' => isActive('sorglos24', 'backup') === 'active',
            'label' => 'OneDrive-Sicherung',
            'href' => 'modules/sorglos24/backup.php',
            'rollout_key' => 'administration',
        ];
    $navAdminSubItems[] = [
        'show' => true,
        'active' => isActive('users') === 'active',
        'label' => 'Benutzer',
        'href' => 'modules/users/index.php',
        'rollout_key' => 'administration',
    ];
    $navAdminSubItems[] = [
        'show' => true,
        'active' => isActive('trash') === 'active',
        'label' => 'Papierkorb',
        'href' => 'modules/trash/index.php',
        'rollout_key' => 'administration',
    ];
    if (Auth::isAdmin() || Auth::isMasterUser()) {
        $navAdminSubItems[] = [
            'show' => true,
            'active' => isActive('updates') === 'active',
            'label' => 'Updates',
            'href' => 'modules/updates/index.php',
            'rollout_key' => 'administration',
        ];
    }
    if (Auth::isMasterUser()) {
        $navAdminSubItems[] = [
            'show' => true,
            'active' => isActive('users', 'activity') === 'active',
            'label' => 'Aktivitätsprotokoll',
            'href' => 'modules/users/activity.php',
            'rollout_key' => 'administration',
        ];
    }
    if (Auth::canOperateSystemControl()) {
        $navAdminSubItems[] = [
            'show' => true,
            'active' => isActive('system') === 'active',
            'label' => 'Systemwartung',
            'href' => 'modules/system/index.php',
            'rollout_key' => 'administration',
        ];
        $navAdminSubItems[] = [
            'show' => true,
            'active' => isActive('compliance') === 'active',
            'label' => 'Betrieb & Wiederherstellung',
            'href' => 'modules/compliance/index.php',
            'rollout_key' => 'administration',
        ];
    }
    foreach ($navAdminAddonItems as $addonAdminNav) {
        if (!empty($addonAdminNav['admin_only']) && !Auth::isAdmin()) {
            continue;
        }
        if (!navModuleVisible($addonAdminNav['permission_key'])) {
            continue;
        }
        $navAdminSubItems[] = [
            'show' => true,
            'active' => isActive($addonAdminNav['slug']) === 'active',
            'label' => trim(($addonAdminNav['icon'] ?? '') . ' ' . ($addonAdminNav['label'] ?? '')),
            'href' => ltrim((string) ($addonAdminNav['route'] ?? ''), '/'),
            'rollout_key' => (string) ($addonAdminNav['permission_key'] ?? ''),
        ];
    }
}

$navPosShow = navModuleVisible('pos');
$navPosHref = 'modules/pos/license.php';
if ($navPosShow) {
    require_once __DIR__ . '/../includes/License.php';
    if (License::isModuleAccessible('pos')) {
        $psFile = __DIR__ . '/../modules/pos/pos_settings.class.php';
        if (is_file($psFile)) {
            require_once $psFile;
            if (PosSettings::isFullMode() && PosSettings::isConfigured()) {
                $navPosHref = 'modules/pos/register.php';
            } elseif (PosSettings::isFullMode()) {
                $navPosHref = 'modules/settings/index.php?tab=hellocash';
            } else {
                $navPosHref = 'modules/pos/sync.php';
            }
        } else {
            $navPosHref = 'modules/pos/index.php';
        }
    }
}

$navMailShow = navModuleVisible('mail');
$navMailHref = 'modules/mail/license.php';
if ($navMailShow) {
    require_once __DIR__ . '/../includes/License.php';
    if (License::isModuleAccessible('mail')) {
        $navMailHref = 'modules/mail/index.php';
    }
}

// Wie POS/Mail: Menüpunkt immer zeigen (wenn Modulrecht aktiv), auch ohne Lizenz → License-Seite
$navInventurShow = navModuleVisible('inventur');
$navInventurHref = 'modules/inventur/license.php';
if ($navInventurShow) {
    require_once __DIR__ . '/../includes/License.php';
    if (License::isModuleAccessible('inventur')) {
        $navInventurHref = 'modules/inventur/index.php';
    }
}

$navPreispflegeShow = navModuleVisible('preispflege');
$navPreispflegeHref = 'modules/preispflege/license.php';
if ($navPreispflegeShow) {
    require_once __DIR__ . '/../includes/License.php';
    if (License::isModuleAccessible('preispflege')) {
        $navPreispflegeHref = 'modules/preispflege/index.php';
    }
}

$navHelixShow = navModuleVisible('assistant');
$navHelixHref = 'modules/assistant/license.php';
if ($navHelixShow) {
    require_once __DIR__ . '/../includes/License.php';
    if (License::isModuleAccessible('assistant')) {
        $navHelixHref = 'modules/assistant/index.php';
    }
}

// Upgrade-Module: Pro erweitert Kernmodule (Rename/Embed) – keine Doppel-Menüpunkte
require_once __DIR__ . '/../includes/upgrade_module_hooks.php';
$navUpgradeModules = [
    'stuecklisten', 'mehrlager', 'kundenpreise', 'datev',
    'chargen', 'servicevertraege', 'aussendienst_pro', 'disposition',
];
$navUpgradeShow = [];
$navUpgradeHref = [];
foreach ($navUpgradeModules as $navUpKey) {
    $navUpgradeShow[$navUpKey] = navModuleVisible($navUpKey) && upgrade_module_show_standalone_nav($navUpKey);
    $navUpgradeHref[$navUpKey] = upgrade_module_nav_href($navUpKey);
}

// Kernmodule: Menülabel bei aktiver Pro-Lizenz umbenennen
$navFieldAppLabel = upgrade_module_core_nav_label('field_app', 'Field App');
$navMaintenanceLabel = upgrade_module_core_nav_label('maintenance', $navMaintenanceLabel);
$navPurchaseOrdersLabel = upgrade_module_core_nav_label('purchase_orders', 'Bestellungen');
$navMehrlagerLabel = upgrade_module_standalone_nav_label('mehrlager', 'Mehrlager');
$navDatevLabel = upgrade_module_standalone_nav_label('datev', 'BMD-Export');
?>
<nav class="main-navigation" id="main-navigation">
    <ul class="nav-menu nav-menu-tree">
        <?php
        $navLayout = NavigationConfig::getLayout();

        $navItemRegistry = [
            'dashboard' => [
                'show' => navModuleVisible('dashboard'),
                'active' => $currentPage === 'index' && $currentModule === 'crm-erp',
                'label' => 'Dashboard',
                'href' => 'index.php',
                'render' => 'top',
            ],
            'crm_suite' => [
                'show' => navModuleVisible('customers'),
                'active' => isActive('crm_suite') === 'active',
                'label' => 'CRM Suite',
                'href' => navCatalogHref('crm_suite', 'modules/crm_suite/index.php'),
            ],
            'pipeline' => [
                'show' => navModuleVisible('customers'),
                'active' => isActive('crm_suite', 'pipeline.php') === 'active',
                'label' => 'Pipeline',
                'href' => 'modules/crm_suite/pipeline.php',
            ],
            'appointments' => [
                'show' => navModuleVisible('customers'),
                'active' => isActive('crm_suite', 'appointments.php') === 'active',
                'label' => 'Termine',
                'href' => 'modules/crm_suite/appointments.php',
            ],
            'customers' => [
                'show' => navModuleVisible('customers'),
                'active' => isActive('customers') === 'active',
                'label' => 'Kundenstamm',
                'href' => 'modules/customers/index.php',
            ],
            'leads' => [
                'show' => navModuleVisible('customers'),
                'active' => isActive('crm_tasks') === 'active',
                'label' => 'Leads' . navCountSuffix($openLeadsNavCount),
                'href' => navCatalogHref('leads', 'modules/crm_tasks/index.php'),
            ],
            'offers' => [
                'show' => navModuleVisible('offers'),
                'active' => isActive('offers') === 'active',
                'label' => 'Angebote',
                'href' => 'modules/offers/index.php',
            ],
            'field_app' => [
                'show' => navModuleVisible('field_app'),
                'active' => isActive('field_app') === 'active' || $currentModule === 'aussendienst_pro',
                'label' => $navFieldAppLabel,
                'href' => navCatalogHref('field_app', 'modules/field_app/index.php'),
            ],
            'aussendienst_pro' => [
                'show' => !empty($navUpgradeShow['aussendienst_pro']),
                'active' => $currentModule === 'aussendienst_pro',
                'label' => 'Außendienst Pro',
                'href' => $navUpgradeHref['aussendienst_pro'] ?? 'modules/aussendienst_pro/license.php',
            ],
            'mail' => [
                'show' => $navMailShow,
                'active' => $currentModule === 'mail',
                'label' => 'E-Mail',
                'href' => $navMailHref,
            ],
            'orders' => [
                'show' => navModuleVisible('orders'),
                'active' => isActive('orders') === 'active',
                'label' => 'Aufträge',
                'href' => 'modules/orders/index.php',
            ],
            'delivery_notes' => [
                'show' => navModuleVisible('delivery_notes'),
                'active' => isActive('delivery_notes') === 'active',
                'label' => 'Lieferscheine',
                'href' => navCatalogHref('delivery_notes', 'modules/delivery_notes/index.php'),
            ],
            'issue_slips' => [
                'show' => navModuleVisible('issue_slips'),
                'active' => isActive('issue_slips') === 'active',
                'label' => 'Ausfolgescheine',
                'href' => navCatalogHref('issue_slips', 'modules/issue_slips/index.php'),
            ],
            'invoices' => [
                'show' => navModuleVisible('invoices'),
                'active' => isActive('invoices') === 'active',
                'label' => 'Rechnungen',
                'href' => 'modules/invoices/index.php',
            ],
            'reminders' => [
                'show' => navModuleVisible('reminders'),
                'active' => isActive('reminders') === 'active',
                'label' => 'Mahnungen',
                'href' => navCatalogHref('reminders', 'modules/reminders/index.php'),
            ],
            'expenses' => [
                'show' => navModuleVisible('expenses'),
                'active' => isActive('expenses') === 'active',
                'label' => 'Ausgaben & ER',
                'href' => 'modules/expenses/index.php',
            ],
            'payments' => [
                'show' => navModuleVisible('payments'),
                'active' => isActive('payments') === 'active',
                'label' => 'Zahlungen',
                'href' => 'modules/payments/index.php',
            ],
            'cashbook' => [
                'show' => navModuleVisible('cashbook'),
                'active' => isActive('cashbook') === 'active',
                'label' => 'Kassabuch',
                'href' => 'modules/cashbook/index.php',
            ],
            'pos' => [
                'show' => $navPosShow,
                'active' => $currentModule === 'pos',
                'label' => 'Kasse',
                'href' => $navPosHref,
            ],
            'datev' => [
                'show' => !empty($navUpgradeShow['datev']),
                'active' => $currentModule === 'datev',
                'label' => $navDatevLabel,
                'href' => $navUpgradeHref['datev'] ?? 'modules/datev/license.php',
            ],
            'reports' => [
                'show' => navModuleVisible('reports'),
                'active' => isActive('reports') === 'active',
                'label' => 'Auswertungen',
                'href' => 'modules/reports/index.php',
            ],
            'hv_home' => [
                'show' => true,
                'active' => isActive('hausverwaltung', 'index') === 'active',
                'label' => 'Übersicht',
                'href' => 'modules/hausverwaltung/index.php',
            ],
            'hv_property' => [
                'show' => true,
                'active' => isActive('hausverwaltung', 'liegenschaften') === 'active',
                'label' => 'Liegenschaften',
                'href' => 'modules/hausverwaltung/liegenschaften.php',
            ],
            'hv_units' => [
                'show' => true,
                'active' => isActive('hausverwaltung', 'einheit') === 'active',
                'label' => 'Einheiten',
                'href' => 'modules/hausverwaltung/einheit.php',
            ],
            'hv_pros' => [
                'show' => true,
                'active' => isActive('hausverwaltung', 'professionisten') === 'active',
                'label' => 'Professionisten',
                'href' => 'modules/hausverwaltung/professionisten.php',
            ],
            'hv_portals' => [
                'show' => true,
                'active' => isActive('hausverwaltung', 'portale') === 'active',
                'label' => 'Portale',
                'href' => 'modules/hausverwaltung/portale.php',
            ],
            'hv_register' => [
                'show' => true,
                'active' => isActive('hausverwaltung', 'registrierungen') === 'active',
                'label' => 'Registrierungen',
                'href' => 'modules/hausverwaltung/registrierungen.php',
            ],
            'hv_billing' => [
                'show' => true,
                'active' => isActive('hausverwaltung', 'abrechnung') === 'active',
                'label' => 'Abrechnung',
                'href' => 'modules/hausverwaltung/abrechnung.php',
            ],
            'hv_payments' => [
                'show' => true,
                'active' => isActive('hausverwaltung', 'zahlungen') === 'active',
                'label' => 'Zahlungen',
                'href' => 'modules/hausverwaltung/zahlungen.php',
            ],
            'hv_meeting' => [
                'show' => true,
                'active' => isActive('hausverwaltung', 'versammlung') === 'active',
                'label' => 'Versammlung',
                'href' => 'modules/hausverwaltung/versammlung.php',
            ],
            'hv_damages' => [
                'show' => true,
                'active' => isActive('hausverwaltung', 'schaeden') === 'active' || isActive('hausverwaltung', 'schaden') === 'active',
                'label' => 'Schäden',
                'href' => 'modules/hausverwaltung/schaeden.php',
            ],
            'projects' => [
                'show' => navModuleVisible('projects'),
                'active' => $currentModule === 'projects' && $currentPage !== 'calendar',
                'label' => 'Projektliste',
                'href' => 'modules/projects/index.php',
            ],
            'calendar' => [
                'show' => navModuleVisible('projects'),
                'active' => $currentModule === 'projects' && $currentPage === 'calendar',
                'label' => 'Einsatzplanung',
                'href' => navCatalogHref('calendar', 'modules/projects/calendar.php'),
            ],
            'mobile_time' => [
                'show' => navModuleVisible('field_app') || navModuleVisible('projects'),
                'active' => $currentModule === 'time',
                'label' => 'Mobile Zeiterfassung',
                'href' => navCatalogHref('mobile_time', 'modules/time/mobile.php'),
            ],
            'maintenance' => [
                'show' => navModuleVisible('maintenance'),
                'active' => isActive('maintenance') === 'active' || $currentModule === 'servicevertraege',
                'label' => $navMaintenanceLabel . navCountSuffix($maintenanceNavDueCount),
                'href' => navCatalogHref('maintenance', 'modules/maintenance/index.php'),
            ],
            'trockenlegung' => [
                'show' => navModuleVisible('trockenlegung'),
                'active' => isActive('trockenlegung') === 'active',
                'label' => 'Trockenlegung',
                'href' => 'modules/trockenlegung/index.php',
            ],
            'servicevertraege' => [
                'show' => !empty($navUpgradeShow['servicevertraege']),
                'active' => $currentModule === 'servicevertraege',
                'label' => 'Serviceverträge Pro',
                'href' => $navUpgradeHref['servicevertraege'] ?? 'modules/servicevertraege/license.php',
            ],
            'controlling' => [
                'show' => navModuleVisible('controlling'),
                'active' => $currentModule === 'controlling',
                'label' => 'Nachkalkulation',
                'href' => 'modules/controlling/index.php',
            ],
            'articles' => [
                'show' => navModuleVisible('articles'),
                'active' => $currentModule === 'articles' && $currentPage === 'index',
                'label' => 'Artikel & Lagerbestand',
                'href' => 'modules/articles/index.php',
            ],
            'purchase_orders' => [
                'show' => navModuleVisible('purchase_orders'),
                'active' => (isActive('purchase_orders') === 'active' && empty($_GET['suggestion']))
                    || $currentModule === 'disposition',
                'label' => $navPurchaseOrdersLabel,
                'href' => navCatalogHref('purchase_orders', 'modules/purchase_orders/index.php'),
            ],
            'purchase_suggestions' => [
                'show' => navModuleVisible('purchase_orders'),
                'active' => isActive('purchase_orders') === 'active' && !empty($_GET['suggestion']),
                'label' => 'Bestellvorschläge',
                'href' => navCatalogHref('purchase_orders', 'modules/purchase_orders/index.php?suggestion=1&suggestion_kind=sales_order'),
            ],
            'disposition' => [
                'show' => !empty($navUpgradeShow['disposition']),
                'active' => $currentModule === 'disposition',
                'label' => upgrade_module_standalone_nav_label('disposition', 'Disposition & Bestellungen'),
                'href' => $navUpgradeHref['disposition'] ?? 'modules/disposition/license.php',
            ],
            'suppliers' => [
                'show' => navModuleVisible('suppliers'),
                'active' => isActive('suppliers') === 'active',
                'label' => 'Lieferanten',
                'href' => 'modules/suppliers/index.php',
            ],
            'vk_markup' => [
                'show' => navModuleVisible('articles'),
                'active' => $currentModule === 'articles' && $currentPage === 'vk_markup',
                'label' => 'VK-Aufschläge',
                'href' => 'modules/articles/vk_markup.php',
            ],
            'kundenpreise' => [
                'show' => !empty($navUpgradeShow['kundenpreise']),
                'active' => $currentModule === 'kundenpreise',
                'label' => 'Kundenpreise Pro',
                'href' => $navUpgradeHref['kundenpreise'] ?? 'modules/kundenpreise/license.php',
            ],
            'categories' => [
                'show' => navModuleVisible('articles'),
                'active' => $currentModule === 'articles' && $currentPage === 'categories',
                'label' => 'Artikel-Kategorien',
                'href' => 'modules/articles/categories.php',
            ],
            'labels' => [
                'show' => navModuleVisible('labels') || navModuleVisible('articles'),
                'active' => $currentModule === 'labels',
                'label' => 'Artikeletiketten',
                'href' => navCatalogHref('labels', 'modules/labels/index.php'),
            ],
            'warehouse_worker' => [
                'show' => navModuleVisible('warehouse_worker'),
                'active' => isActive('warehouse_worker') === 'active',
                'label' => 'Lager-Scan',
                'href' => navCatalogHref('warehouse_worker', 'modules/warehouse_worker/mobile.php'),
            ],
            'mehrlager' => [
                'show' => !empty($navUpgradeShow['mehrlager']),
                'active' => $currentModule === 'mehrlager',
                'label' => $navMehrlagerLabel,
                'href' => $navUpgradeHref['mehrlager'] ?? 'modules/mehrlager/license.php',
            ],
            'stuecklisten' => [
                'show' => !empty($navUpgradeShow['stuecklisten']),
                'active' => $currentModule === 'stuecklisten',
                'label' => 'Stücklisten Pro',
                'href' => $navUpgradeHref['stuecklisten'] ?? 'modules/stuecklisten/license.php',
            ],
            'chargen' => [
                'show' => !empty($navUpgradeShow['chargen']),
                'active' => $currentModule === 'chargen',
                'label' => 'Chargen Pro',
                'href' => $navUpgradeHref['chargen'] ?? 'modules/chargen/license.php',
            ],
            'preispflege' => [
                'show' => $navPreispflegeShow,
                'active' => $currentModule === 'preispflege',
                'label' => 'Preispflege',
                'href' => $navPreispflegeHref,
            ],
            'assistant' => [
                'show' => $navHelixShow,
                'active' => $currentModule === 'assistant',
                'label' => 'Helix',
                'href' => $navHelixHref,
            ],
            'inventur' => [
                'show' => $navInventurShow,
                'active' => $currentModule === 'inventur',
                'label' => 'Inventur',
                'href' => $navInventurHref,
            ],
            'website' => [
                'show' => $navCmsCanAccess && navModuleVisible('website'),
                'active' => isActive('website') === 'active' && $currentPage !== 'media',
                'label' => 'Website / CMS',
                'href' => navCatalogHref('website', 'modules/website/index.php'),
            ],
            'media' => [
                'show' => $navCmsCanAccess && navModuleVisible('website'),
                'active' => $currentModule === 'website' && $currentPage === 'media',
                'label' => 'Medien',
                'href' => navCatalogHref('website', 'modules/website/media.php'),
            ],
            'pool_shop' => [
                'show' => $navCmsCanAccess && navModuleVisible('website'),
                'active' => isActive('pool_shop') === 'active',
                'label' => 'Produktkonfigurator',
                'href' => navCatalogHref('pool_shop', 'modules/pool_shop/index.php'),
            ],
            'translations' => [
                'show' => $navCmsCanAccess && navModuleVisible('website'),
                'active' => $currentModule === 'pool_shop' && in_array($currentPage, ['auto_translate', 'i18n'], true),
                'label' => 'Übersetzungen',
                'href' => navCatalogHref('pool_shop', 'modules/pool_shop/auto_translate.php'),
            ],
            'shop_settings' => [
                'show' => navModuleVisible('articles'),
                'active' => $currentModule === 'shop' && $currentPage === 'settings',
                'label' => 'Webshop-Einstellungen',
                'href' => navCatalogHref('pool_shop', 'modules/shop/settings.php'),
            ],
            'shop_price_lists' => [
                'show' => navModuleVisible('articles'),
                'active' => $currentModule === 'shop' && $currentPage === 'price_lists',
                'label' => 'Preislisten (Webshop)',
                'href' => navCatalogHref('pool_shop', 'modules/shop/price_lists.php'),
            ],
            'shop_accounts' => [
                'show' => navModuleVisible('articles'),
                'active' => $currentModule === 'shop' && $currentPage === 'accounts',
                'label' => 'Shop-Konten',
                'href' => navCatalogHref('pool_shop', 'modules/shop/accounts.php'),
            ],
            'help' => [
                'show' => navModuleVisible('help'),
                'active' => isActive('help') === 'active',
                'label' => 'Hilfe',
                'href' => 'modules/help/index.php',
                'attrs' => 'onclick="if(window.matchMedia(\'(max-width:768px)\').matches){return true;}window.open(this.href,\'crmHelpManual\',\'width=1400,height=900,left=80,top=60,menubar=no,toolbar=no,location=yes,status=yes,resizable=yes,scrollbars=yes\');return false;"',
                'render' => 'standalone',
            ],
        ];

        foreach (NavigationConfig::collectGroupItems('_top', $navLayout, $navItemRegistry) as $topItem) {
            if (empty($topItem['show'])) {
                continue;
            }
            $topBadge = navItemStatusBadgeHtml($topItem);
            ?>
        <li class="nav-item <?php echo !empty($topItem['active']) ? 'active' : ''; ?>">
            <a href="<?php echo navEsc($r . $topItem['href']); ?>" class="nav-link"<?php echo !empty($topItem['attrs']) ? ' ' . $topItem['attrs'] : ''; ?>>
                <span class="nav-icon" aria-hidden="true"><?php echo ui_icon_svg('dashboard', 20); ?></span>
                <span class="nav-text"><?php echo navEsc($topItem['label']); ?><?php echo $topBadge; ?></span>
            </a>
        </li>
        <?php
        }

        foreach ($navLayout['groups'] as $navGroup) {
            $groupItems = NavigationConfig::collectGroupItems($navGroup['key'], $navLayout, $navItemRegistry);
            navRenderTreeGroup(
                $navGroup['key'],
                $navGroup['label'],
                $navGroup['icon'],
                $groupItems
            );
        }

        if ($navAddonItems !== []) {
            $addonTreeItems = [];
            foreach ($navAddonItems as $addonNav) {
                $addonTreeItems[] = [
                    'show' => true,
                    'active' => isActive($addonNav['slug']) === 'active',
                    'label' => trim(($addonNav['icon'] ?? '') . ' ' . ($addonNav['label'] ?? '')),
                    'href' => ltrim((string) ($addonNav['route'] ?? ''), '/'),
                    'rollout_key' => (string) ($addonNav['permission_key'] ?? ''),
                ];
            }
            navRenderTreeGroup('addons', 'Erweiterungen', 'addons', $addonTreeItems);
        }

        if ($navAdminSubItems !== []) {
            navRenderTreeGroup('admin', 'Verwaltung', 'admin', $navAdminSubItems);
        }

        foreach (NavigationConfig::collectGroupItems('_standalone', $navLayout, $navItemRegistry) as $standaloneItem) {
            if (empty($standaloneItem['show'])) {
                continue;
            }
            $standaloneBadge = navItemStatusBadgeHtml($standaloneItem);
            ?>
        <li class="nav-item nav-item-standalone <?php echo !empty($standaloneItem['active']) ? 'active' : ''; ?>">
            <a href="<?php echo navEsc($r . $standaloneItem['href']); ?>" class="nav-link"<?php echo !empty($standaloneItem['attrs']) ? ' ' . $standaloneItem['attrs'] : ''; ?>>
                <span class="nav-icon" aria-hidden="true"><?php echo ui_icon_svg('help', 20); ?></span>
                <span class="nav-text"><?php echo navEsc($standaloneItem['label']); ?><?php echo $standaloneBadge; ?></span>
            </a>
        </li>
        <?php
        }
        ?>
    </ul>
</nav>
<div class="nav-backdrop" id="nav-backdrop" hidden aria-hidden="true"></div>
<?php
// Für Modul-Header: aktueller Rollout-Key (Footer injiziert Badge in .page-header h1)
$GLOBALS['module_rollout_page_key'] = ModuleRollout::resolveKeyFromModuleDir((string) $currentModule);
?>
