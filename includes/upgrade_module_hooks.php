<?php
/**
 * Upgrade-Module: Pro erweitert Kernmodule (Rename + Embed), kein Parallel-Tool.
 * enforceModule wird hier NICHT aufgerufen – Core bleibt immer offen.
 */
declare(strict_types=1);

require_once __DIR__ . '/License.php';

/**
 * Upgrade-Paare: Pro-Modul → Kernmodul (Menü-Umbenennung + Embed).
 *
 * @return array<string, array{core:string,label_licensed:string,embed_path:string,standalone_when_unlicensed?:bool}>
 */
function upgrade_module_pairs(): array
{
    return [
        'aussendienst_pro' => [
            'core' => 'field_app',
            'label_licensed' => 'Außendienst Pro',
            // Field App bleibt Hub; Pro-Einsatzzentrale ist von dort erreichbar
            'embed_path' => 'modules/field_app/index.php#aussendienst-pro',
            'standalone_when_unlicensed' => false,
        ],
        'servicevertraege' => [
            'core' => 'maintenance',
            'label_licensed' => 'Wartung & Serviceverträge',
            'embed_path' => 'modules/maintenance/index.php?tab=contracts',
            'standalone_when_unlicensed' => false,
        ],
        'disposition' => [
            'core' => 'purchase_orders',
            'label_licensed' => 'Disposition & Bestellungen',
            'embed_path' => 'modules/purchase_orders/index.php?tab=disposition',
            'standalone_when_unlicensed' => false,
        ],
        'kundenpreise' => [
            'core' => 'articles',
            'label_licensed' => 'Artikel & Lagerbestand',
            'embed_path' => 'modules/articles/index.php',
            'standalone_when_unlicensed' => true,
        ],
        'stuecklisten' => [
            'core' => 'articles',
            'label_licensed' => 'Artikel & Lagerbestand',
            'embed_path' => 'modules/articles/index.php',
            'standalone_when_unlicensed' => true,
        ],
        'chargen' => [
            'core' => 'articles',
            'label_licensed' => 'Artikel & Lagerbestand',
            'embed_path' => 'modules/articles/index.php',
            // Eigenständige Chargen-UI (Übersicht/Anlegen/Bewegungen) bleibt erreichbar
            'standalone_when_unlicensed' => true,
            'keep_standalone_when_licensed' => true,
            'standalone_label' => 'Chargen Pro',
        ],
        'mehrlager' => [
            'core' => 'articles',
            'label_licensed' => 'Artikel & Lagerbestand',
            'embed_path' => 'modules/mehrlager/index.php',
            // Eigenständiger Menüpunkt unter Einkauf & Lager (Stammdaten/Umlagerung)
            'standalone_when_unlicensed' => true,
            'keep_standalone_when_licensed' => true,
            'standalone_label' => 'Mehrlager',
        ],
        'datev' => [
            'core' => 'invoices',
            'label_licensed' => 'Rechnungen',
            'embed_path' => 'modules/datev/index.php',
            'standalone_when_unlicensed' => true,
            'keep_standalone_when_licensed' => true,
            'standalone_label' => 'BMD-Export',
        ],
    ];
}

function upgrade_module_is_pro(string $moduleKey): bool
{
    return License::isModuleAccessible($moduleKey);
}

/**
 * Pro-Modul-Schlüssel, das dieses Kernmodul erweitert (oder null).
 */
function upgrade_module_pro_for_core(string $coreKey): ?string
{
    foreach (upgrade_module_pairs() as $proKey => $pair) {
        if (($pair['core'] ?? '') === $coreKey) {
            // Mehrere Pro-Module können articles erweitern – für Nav-Rename nur echte Renames
            if (in_array($proKey, ['aussendienst_pro', 'servicevertraege', 'disposition'], true)) {
                return $proKey;
            }
        }
    }
    return null;
}

/**
 * Menülabel für Kernmodul: Pro-Name wenn Lizenz/Trial aktiv.
 */
function upgrade_module_core_nav_label(string $coreKey, string $defaultLabel): string
{
    $proKey = upgrade_module_pro_for_core($coreKey);
    if ($proKey === null || !upgrade_module_is_pro($proKey)) {
        return $defaultLabel;
    }
    $pair = upgrade_module_pairs()[$proKey] ?? [];
    $label = trim((string) ($pair['label_licensed'] ?? ''));
    return $label !== '' ? $label : $defaultLabel;
}

/**
 * Separaten Pro-Menüpunkt zeigen? (vermeidet Doppel-Einträge bei Upgrades)
 */
function upgrade_module_show_standalone_nav(string $moduleKey): bool
{
    $pairs = upgrade_module_pairs();
    if (!isset($pairs[$moduleKey])) {
        return true;
    }
    $pair = $pairs[$moduleKey];
    $isPro = upgrade_module_is_pro($moduleKey);
    if ($isPro) {
        return !empty($pair['keep_standalone_when_licensed']);
    }
    return !empty($pair['standalone_when_unlicensed']);
}

/**
 * Label für Standalone-Nav (wenn sichtbar).
 */
function upgrade_module_standalone_nav_label(string $moduleKey, string $fallback): string
{
    $pair = upgrade_module_pairs()[$moduleKey] ?? [];
    $custom = trim((string) ($pair['standalone_label'] ?? ''));
    return $custom !== '' ? $custom : $fallback;
}

/**
 * Einstieg wenn lizenziert: Embed im Kernmodul, sonst Lizenzseite.
 * Absolute Pfade ab CRM-Root (für Navigation).
 */
function upgrade_module_nav_href(string $moduleKey): string
{
    $pair = upgrade_module_pairs()[$moduleKey] ?? null;
    if (upgrade_module_is_pro($moduleKey)) {
        if ($pair && empty($pair['keep_standalone_when_licensed']) && !empty($pair['embed_path'])) {
            return (string) $pair['embed_path'];
        }
        return 'modules/' . $moduleKey . '/index.php';
    }
    return 'modules/' . $moduleKey . '/license.php';
}

/**
 * Link-Ziel relativ aus modules/{from}/ heraus.
 */
function upgrade_module_entry_href(string $moduleKey, string $from = ''): string
{
    $isPro = upgrade_module_is_pro($moduleKey);
    $pair = upgrade_module_pairs()[$moduleKey] ?? null;

    if ($isPro && $pair && empty($pair['keep_standalone_when_licensed']) && !empty($pair['embed_path'])) {
        // Relativ von modules/X/ → ../Y/...
        $path = (string) $pair['embed_path'];
        if (str_starts_with($path, 'modules/')) {
            return '../' . substr($path, strlen('modules/'));
        }
        return '../../' . ltrim($path, '/');
    }

    $file = $isPro ? 'index.php' : 'license.php';
    if ($from !== '') {
        return '../' . $moduleKey . '/' . $file;
    }
    return '../' . $moduleKey . '/' . $file;
}

/**
 * Kleiner Pro-Button/Link für Core-Screens.
 *
 * @param array{class?:string,from?:string} $opts
 */
function upgrade_module_pro_link(string $moduleKey, string $label, array $opts = []): string
{
    $isPro = upgrade_module_is_pro($moduleKey);
    $from = (string) ($opts['from'] ?? '');
    $href = upgrade_module_entry_href($moduleKey, $from);
    $class = trim((string) ($opts['class'] ?? 'btn btn-secondary btn-sm'));
    $badge = $isPro
        ? '<span class="badge" style="background:#0f766e;color:#fff;margin-left:4px;">Pro aktiv</span>'
        : '<span class="badge" style="background:#64748b;color:#fff;margin-left:4px;">Pro</span>';
    return '<a class="' . htmlspecialchars($class, ENT_QUOTES, 'UTF-8') . '" href="'
        . htmlspecialchars($href, ENT_QUOTES, 'UTF-8') . '">'
        . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . ' ' . $badge . '</a>';
}

/**
 * Redirect von Pro-index.php ins erweiterte Kernmodul (wenn Pair ohne Standalone).
 */
function upgrade_module_redirect_to_core_if_embedded(string $moduleKey): void
{
    if (!upgrade_module_is_pro($moduleKey)) {
        return;
    }
    $pair = upgrade_module_pairs()[$moduleKey] ?? null;
    if (!$pair || !empty($pair['keep_standalone_when_licensed'])) {
        return;
    }
    $path = (string) ($pair['embed_path'] ?? '');
    if ($path === '') {
        return;
    }
    // Von modules/pro/ → ../../ + path ohne modules/ Prefix relativ
    if (str_starts_with($path, 'modules/')) {
        header('Location: ../' . substr($path, strlen('modules/')));
    } else {
        header('Location: ../../' . ltrim($path, '/'));
    }
    exit;
}
