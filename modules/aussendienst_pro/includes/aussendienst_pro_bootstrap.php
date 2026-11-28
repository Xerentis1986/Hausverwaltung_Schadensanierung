<?php
declare(strict_types=1);

function aussendienst_pro_bootstrap(): void
{
    require_once __DIR__ . '/../../auth.php';
    require_once __DIR__ . '/../../../db/database.php';
    require_once __DIR__ . '/../../../includes/License.php';
    require_once __DIR__ . '/../aussendienst_pro.service.class.php';
    initDatabase();
    Auth::requireLogin();
    License::enforceModule('aussendienst_pro');
}

function aussendienst_pro_trial_banner(): void
{
    $s = License::getModuleTrialStatus('aussendienst_pro');
    if (($s['state'] ?? '') === 'active') {
        echo '<div class="alert alert-info">Außendienst Pro-Testzeitraum: noch '
            . (int) ($s['days_left'] ?? 0)
            . ' Tage · <a href="../settings/index.php?tab=licenses&amp;module=aussendienst_pro">Lizenz aktivieren</a></div>';
    }
}

function aussendienst_pro_is_pro(): bool
{
    return License::isModuleLicensed('aussendienst_pro');
}

function aussendienst_pro_user_id(): int
{
    return (int) ($_SESSION['user_id'] ?? 0);
}
