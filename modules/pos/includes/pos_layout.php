<?php
/**
 * Gemeinsames HelloCash-POS-Layout (Sidebar + Seitenrahmen)
 */

declare(strict_types=1);

function pos_bootstrap(): void
{
    require_once __DIR__ . '/../../auth.php';
    require_once __DIR__ . '/../../../db/database.php';
    require_once __DIR__ . '/../../../includes/License.php';
    require_once __DIR__ . '/../pos_settings.class.php';
    require_once __DIR__ . '/../pos.service.class.php';

    initDatabase();
    Auth::requireLogin();
    License::enforceModule('pos');
}

/**
 * @return list<array{title?:string,items:list<array{id:string,label:string,href:string}>}>
 */
function pos_nav_sections(): array
{
    return [
        [
            'items' => [
                ['id' => 'register', 'label' => 'Rechnung erstellen', 'href' => 'register.php'],
                ['id' => 'receipts', 'label' => 'Rechnungen verwalten', 'href' => 'index.php'],
                ['id' => 'cashbook', 'label' => 'Kassabuch', 'href' => 'cashbook.php'],
                ['id' => 'open_invoices', 'label' => 'Offene Rechnungen', 'href' => 'open_invoices.php'],
                ['id' => 'articles', 'label' => 'Artikel', 'href' => 'articles.php'],
                ['id' => 'services', 'label' => 'Dienstleistungen', 'href' => 'services.php'],
                ['id' => 'vouchers', 'label' => 'Gutscheinverwaltung', 'href' => 'vouchers.php'],
                ['id' => 'reports', 'label' => 'Auswertungen', 'href' => 'reports.php'],
                ['id' => 'settings', 'label' => 'Einstellungen', 'href' => 'settings.php'],
            ],
        ],
        [
            'title' => 'Weitere Bereiche',
            'items' => [
                ['id' => 'card_payment', 'label' => 'Kartenzahlung neu', 'href' => 'card_payment.php'],
                ['id' => 'expenses', 'label' => 'Eingangsrechnungen', 'href' => 'expenses.php'],
                ['id' => 'employees', 'label' => 'Mitarbeiter', 'href' => 'employees.php'],
                ['id' => 'customers', 'label' => 'Kunden', 'href' => 'customers.php'],
            ],
        ],
    ];
}

function pos_render_sidebar(string $activeId): void
{
    $session = null;
    if (class_exists('PosService')) {
        $session = PosService::getOpenSession();
    }

    ?>
    <nav class="hc-pos-sidebar">
        <div class="hc-pos-sidebar-brand">
            <span class="hc-brand-hello">hello</span><span class="hc-brand-cash">Cash</span>
        </div>

        <?php foreach (pos_nav_sections() as $section): ?>
            <?php if (!empty($section['title'])): ?>
                <div class="hc-pos-nav-section"><?php echo htmlspecialchars($section['title']); ?></div>
            <?php endif; ?>
            <ul class="hc-pos-nav">
                <?php foreach ($section['items'] as $item): ?>
                    <li>
                        <a href="<?php echo htmlspecialchars($item['href']); ?>"
                           class="hc-pos-nav-link<?php echo $activeId === $item['id'] ? ' is-active' : ''; ?>">
                            <?php echo htmlspecialchars($item['label']); ?>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endforeach; ?>

        <div class="hc-pos-sidebar-foot">
            <?php if (PosSettings::isTestMode()): ?>
                <span class="hc-pos-badge hc-pos-badge-test">Testmodus</span>
            <?php endif; ?>
            <?php if ($session): ?>
                <span class="hc-pos-sidebar-meta">Sitzung seit <?php echo date('H:i', strtotime($session['opened_at'])); ?></span>
            <?php endif; ?>
            <a href="sync.php" class="hc-pos-nav-link hc-pos-nav-sub">Synchronisation</a>
            <a href="receipt_editor.php" class="hc-pos-nav-link hc-pos-nav-sub">Beleg-Layout</a>
            <a href="../../index.php" class="hc-pos-nav-link hc-pos-nav-back">← MasterDesk Pro</a>
        </div>
    </nav>
    <?php
}

function pos_trial_banner(): void
{
    if (!class_exists('License')) {
        return;
    }
    $isLicensed = License::isModuleLicensed('pos');
    $trialStatus = License::getModuleTrialStatus('pos');
    if ($isLicensed || ($trialStatus['state'] ?? '') !== 'active') {
        return;
    }
    ?>
    <div class="hc-pos-trial-banner">
        <strong>Testzeitraum aktiv</strong> – noch <?php echo (int) ($trialStatus['days_left'] ?? 0); ?> Tag(e)
        (bis <?php echo htmlspecialchars(date('d.m.Y', strtotime((string) $trialStatus['expires_at']))); ?>).
        Danach Kauflizenz <strong>699 € einmalig</strong> erforderlich.
        <a href="license.php">Details</a>
    </div>
    <?php
}

/**
 * @param array{mode?:string,title?:string,css_version?:int,extra_css?:list<string>} $options
 */
function pos_layout_start(string $activeId, string $pageTitle, array $options = []): void
{
    $mode = $options['mode'] ?? 'page';
    $cssVersion = (int) ($options['css_version'] ?? 5);
    $title = $options['title'] ?? $pageTitle;
    $extraCss = $options['extra_css'] ?? [];

    ?><!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($title); ?> – helloCash</title>
    <link rel="stylesheet" href="assets/pos.css?v=<?php echo $cssVersion; ?>">
    <?php if ($mode === 'page'): ?>
        <link rel="stylesheet" href="../../assets/css/style.css">
    <?php endif; ?>
    <?php foreach ($extraCss as $cssHref): ?>
        <link rel="stylesheet" href="<?php echo htmlspecialchars($cssHref); ?>">
    <?php endforeach; ?>
</head>
<body class="hc-pos-body<?php echo $mode === 'register' ? ' hc-pos-body-register' : ''; ?>">
<div class="hc-pos-app">
    <?php pos_trial_banner(); ?>
    <div class="hc-pos-shell<?php echo $mode === 'page' ? ' hc-pos-shell-page' : ''; ?>">
        <?php pos_render_sidebar($activeId); ?>
    <?php
    if ($mode === 'register') {
        return;
    }
    ?>
        <div class="hc-pos-page">
    <?php
}

function pos_page_header(string $heading, array $actionsHtml = []): void
{
    ?>
    <header class="hc-pos-page-head">
        <h1><?php echo htmlspecialchars($heading); ?></h1>
        <?php if ($actionsHtml !== []): ?>
            <div class="hc-pos-page-actions">
                <?php echo implode("\n", $actionsHtml); ?>
            </div>
        <?php endif; ?>
    </header>
    <?php
}

function pos_layout_end(array $options = []): void
{
    $mode = $options['mode'] ?? 'page';
    $scripts = $options['scripts'] ?? [];

    if ($mode === 'page') {
        echo '</div></div></div>';
    } elseif ($mode === 'register') {
        echo '</div></div>';
    }

    foreach ($scripts as $script) {
        echo '<script src="' . htmlspecialchars($script) . '"></script>';
    }

    echo '</body></html>';
}
