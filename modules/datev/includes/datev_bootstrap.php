<?php
declare(strict_types=1);

function datev_bootstrap(): void
{
    require_once __DIR__ . '/../../auth.php';
    require_once __DIR__ . '/../../../db/database.php';
    require_once __DIR__ . '/../../../includes/License.php';
    require_once __DIR__ . '/../datev.service.class.php';
    initDatabase();
    Auth::requireLogin();
    License::enforceModule('datev');
}

function datev_trial_banner(): void
{
    $s = License::getModuleTrialStatus('datev');
    if (($s['state'] ?? '') !== 'active') {
        return;
    }
    $used = DatevService::trialExportCount();
    $max = DatevService::TRIAL_MAX_EXPORTS;
    echo '<div class="alert alert-info datev-trial-banner">Testzeitraum BMD-/DATEV-Export: noch '
        . (int) ($s['days_left'] ?? 0)
        . ' Tag(e) · Exporte ' . $used . '/' . $max
        . ' (ohne Lizenz bleiben bestehende Downloads nutzbar).</div>';
}

function datev_nav(string $active = 'index'): void
{
    $items = [
        'index' => ['index.php', 'Protokoll'],
        'upload' => ['upload_list.php', 'Uploadliste'],
        'create' => ['create.php', 'Neuer Export'],
        'settings' => ['settings.php', 'Einstellungen'],
    ];
    echo '<nav class="datev-subnav" aria-label="BMD- und DATEV-Export">';
    foreach ($items as $key => [$href, $label]) {
        $cls = $key === $active ? ' is-active' : '';
        echo '<a class="datev-subnav__link' . $cls . '" href="' . htmlspecialchars($href) . '">'
            . htmlspecialchars($label) . '</a>';
    }
    echo '</nav>';
}
