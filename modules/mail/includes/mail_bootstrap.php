<?php
declare(strict_types=1);

function mail_bootstrap(): void
{
    require_once __DIR__ . '/../../auth.php';
    require_once __DIR__ . '/../../../db/database.php';
    require_once __DIR__ . '/../../../includes/License.php';

    initDatabase();
    Auth::requireLogin();
    License::enforceModule('mail');
}

function mail_trial_banner(): void
{
    $status = License::getModuleTrialStatus('mail');
    if (($status['state'] ?? '') !== 'active') {
        return;
    }
    $days = (int) ($status['days_left'] ?? 0);
    echo '<div class="alert alert-info erp-mail-trial-banner">Testzeitraum E-Mail-Modul: noch '
        . $days . ' Tag(e) · <a href="../settings/index.php?tab=licenses&module=mail">Lizenz aktivieren (399 €)</a></div>';
}
