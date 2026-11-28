<?php
declare(strict_types=1);

function preispflege_bootstrap(): void
{
    require_once __DIR__ . '/../../auth.php';
    require_once __DIR__ . '/../../../db/database.php';
    require_once __DIR__ . '/../../../includes/License.php';
    require_once __DIR__ . '/../preispflege.service.class.php';
    require_once __DIR__ . '/../preispflege_promotion.service.class.php';

    initDatabase();
    Auth::requireLogin();
    License::enforceModule('preispflege');

    // Fällige Preisaktionen starten / abgelaufene zurücksetzen (gedrosselt)
    preispflege_process_due_throttled();
}

function preispflege_process_due_throttled(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    $lockFile = dirname(__DIR__, 3) . '/uploads/preispflege_due.last';
    $last = is_file($lockFile) ? (int) @file_get_contents($lockFile) : 0;
    if (time() - $last < 120) {
        return;
    }
    $dir = dirname($lockFile);
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    @file_put_contents($lockFile, (string) time());

    try {
        if (class_exists('PreispflegePromotionService')) {
            PreispflegePromotionService::processDuePromotions();
        }
    } catch (Throwable $e) {
        error_log('Preispflege due: ' . $e->getMessage());
    }
}

function preispflege_trial_banner(): void
{
    $status = License::getModuleTrialStatus('preispflege');
    if (($status['state'] ?? '') !== 'active') {
        return;
    }
    $days = (int) ($status['days_left'] ?? 0);
    $info = License::getModuleInfo('preispflege') ?? [];
    $price = (string) ($info['price_label'] ?? '499 € einmalig');
    $limit = PreispflegeService::TRIAL_ARTICLE_LIMIT;
    echo '<div class="alert alert-info preispflege-trial-banner">Testzeitraum Preispflege: noch '
        . $days . ' Tag(e) · nur die ersten ' . $limit
        . ' Artikel (niedrigste IDs) anpassbar · <a href="../settings/index.php?tab=licenses&amp;module=preispflege">Lizenz aktivieren ('
        . htmlspecialchars($price, ENT_QUOTES, 'UTF-8') . ')</a></div>';
}

function preispflege_user_id(): int
{
    return (int) ($_SESSION['user_id'] ?? 0);
}
