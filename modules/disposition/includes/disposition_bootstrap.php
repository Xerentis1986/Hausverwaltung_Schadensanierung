<?php
declare(strict_types=1);

function disposition_bootstrap(): void
{
    require_once __DIR__ . '/../../auth.php';
    require_once __DIR__ . '/../../../db/database.php';
    require_once __DIR__ . '/../../../includes/License.php';
    require_once __DIR__ . '/../disposition.service.class.php';
    initDatabase();
    Auth::requireLogin();
    License::enforceModule('disposition');
}

function disposition_trial_banner(): void
{
    $s = License::getModuleTrialStatus('disposition');
    if (($s['state'] ?? '') === 'active') {
        echo '<div class="alert alert-info">Disposition &amp; Bestellungen – Testzeitraum: noch '
            . (int) ($s['days_left'] ?? 0)
            . ' Tage · <a href="../settings/index.php?tab=licenses&amp;module=disposition">Lizenz aktivieren</a></div>';
    }
}

function disposition_is_pro(): bool
{
    return License::isModuleLicensed('disposition');
}

function disposition_user_id(): int
{
    return (int) ($_SESSION['user_id'] ?? 0);
}
