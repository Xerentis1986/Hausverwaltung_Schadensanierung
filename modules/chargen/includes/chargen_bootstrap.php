<?php
declare(strict_types=1);

function chargen_bootstrap(): void
{
    require_once __DIR__ . '/../../auth.php';
    require_once __DIR__ . '/../../../db/database.php';
    require_once __DIR__ . '/../../../includes/License.php';
    require_once __DIR__ . '/../chargen.service.class.php';

    initDatabase();
    Auth::requireLogin();
    License::enforceModule('chargen');
}

function chargen_trial_banner(): void
{
    try {
        $s = License::getModuleTrialStatus('chargen');
        if (($s['state'] ?? '') !== 'active') {
            return;
        }
        echo '<div class="alert alert-info">Chargen-Testzeitraum: noch '
            . (int) ($s['days_left'] ?? 0)
            . ' Tage · <a href="../settings/index.php?tab=licenses&amp;module=chargen">Lizenz aktivieren</a></div>';
    } catch (Throwable $e) {
        error_log('chargen_trial_banner: ' . $e->getMessage());
    }
}

function chargen_is_pro(): bool
{
    try {
        return License::isModuleLicensed('chargen');
    } catch (Throwable $e) {
        return false;
    }
}

function chargen_user_id(): int
{
    return (int) ($_SESSION['user_id'] ?? 0);
}
