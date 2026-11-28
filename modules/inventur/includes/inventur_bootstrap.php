<?php
declare(strict_types=1);

function inventur_bootstrap(): void
{
    require_once __DIR__ . '/../../auth.php';
    require_once __DIR__ . '/../../../db/database.php';
    require_once __DIR__ . '/../../../includes/License.php';
    require_once __DIR__ . '/../inventur.service.class.php';

    initDatabase();
    Auth::requireLogin();
    License::enforceModule('inventur');
}

function inventur_trial_banner(): void
{
    $status = License::getModuleTrialStatus('inventur');
    if (($status['state'] ?? '') !== 'active') {
        return;
    }
    $days = (int) ($status['days_left'] ?? 0);
    $info = License::getModuleInfo('inventur') ?? [];
    $price = (string) ($info['price_label'] ?? '599 € einmalig');
    echo '<div class="alert alert-info inventur-trial-banner">Testzeitraum Inventur-Modul: noch '
        . $days . ' Tag(e) · <a href="../settings/index.php?tab=licenses&amp;module=inventur">Lizenz aktivieren ('
        . htmlspecialchars($price, ENT_QUOTES, 'UTF-8') . ')</a></div>';
}

function inventur_user_id(): int
{
    return (int) ($_SESSION['user_id'] ?? 0);
}
