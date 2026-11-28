<?php

declare(strict_types=1);



/**

 * CRM-Hintergrundjobs (Follow-ups, Backup). Wird gedrosselt aus initDatabase() aufgerufen.

 * Für zuverlässige Backups zusätzlich cron/backup.php per KAS-Cronjob einplanen.

 */

function crm_jobs_maybe_run(): void

{

    $lockFile = dirname(__DIR__) . '/uploads/crm_jobs_last.run';

    $last = is_file($lockFile) ? (int) @file_get_contents($lockFile) : 0;

    if (time() - $last < 3600) {

        return;

    }



    $dir = dirname($lockFile);

    if (!is_dir($dir)) {

        @mkdir($dir, 0755, true);

    }

    @file_put_contents($lockFile, (string) time());



    $suite = dirname(__DIR__) . '/modules/crm_suite/crm_suite.class.php';

    if (is_file($suite)) {

        require_once $suite;

        if (CrmSuite::tablesReady()) {

            try {

                CrmSuite::runFollowupJobs();

            } catch (Throwable $e) {

                error_log('CRM Jobs: ' . $e->getMessage());

            }

        }

    }



    $backupService = dirname(__DIR__) . '/modules/settings/system_backup_service.class.php';

    if (is_file($backupService)) {

        require_once dirname(__DIR__) . '/modules/settings/backup_settings.class.php';

        require_once $backupService;

        try {

            SystemBackupService::runScheduled(false);

        } catch (Throwable $e) {

            error_log('CRM Backup: ' . $e->getMessage());

        }

    }

    $promoService = dirname(__DIR__) . '/modules/preispflege/preispflege_promotion.service.class.php';
    $ppService = dirname(__DIR__) . '/modules/preispflege/preispflege.service.class.php';
    if (is_file($promoService) && is_file($ppService)) {
        require_once $ppService;
        require_once $promoService;
        try {
            if (class_exists('PreispflegePromotionService')) {
                PreispflegePromotionService::processDuePromotions();
            }
        } catch (Throwable $e) {
            error_log('CRM Preisaktionen: ' . $e->getMessage());
        }
    }

    // Helix Knowledge-Index + ERP-Handbuch (gedrosselt)
    $helixKnowledge = dirname(__DIR__) . '/modules/assistant/assistant_knowledge.class.php';
    if (is_file($helixKnowledge)) {
        require_once $helixKnowledge;
        try {
            if (class_exists('AssistantKnowledge')) {
                AssistantKnowledge::maybeIndex(false);
            }
        } catch (Throwable $e) {
            error_log('Helix Knowledge: ' . $e->getMessage());
        }
    }
    $helixHandbook = dirname(__DIR__) . '/modules/assistant/assistant_erp_handbook.class.php';
    if (is_file($helixHandbook)) {
        require_once $helixHandbook;
        try {
            if (class_exists('AssistantErpHandbook')) {
                AssistantErpHandbook::maybeRebuild(false);
            }
        } catch (Throwable $e) {
            error_log('Helix ERP Handbook: ' . $e->getMessage());
        }
    }

    // Helix Artikel-Recherche (kleine Batches, nur mit API-Key)
    $helixResearch = dirname(__DIR__) . '/modules/assistant/assistant_article_research.class.php';
    if (is_file($helixResearch)) {
        require_once $helixResearch;
        try {
            if (class_exists('AssistantArticleResearch')) {
                AssistantArticleResearch::maybeCronEnrich(false);
            }
        } catch (Throwable $e) {
            error_log('Helix Article Research: ' . $e->getMessage());
        }
    }

    $gdprOps = dirname(__DIR__) . '/modules/privacy/gdpr_ops.class.php';
    if (is_file($gdprOps)) {
        require_once $gdprOps;
        try {
            if (class_exists('GdprOps')) {
                GdprOps::pruneLogs();
                GdprOps::runAutoAnonymize(15);
            }
        } catch (Throwable $e) {
            error_log('DSGVO-Job: Auftrag ausgeführt mit Hinweis.');
        }
    }

    $remoteUpdate = dirname(__DIR__) . '/includes/RemoteUpdateService.php';
    if (is_file($remoteUpdate)) {
        require_once dirname(__DIR__) . '/includes/version.php';
        require_once dirname(__DIR__) . '/includes/UpdateService.php';
        require_once dirname(__DIR__) . '/includes/License.php';
        require_once $remoteUpdate;
        try {
            if (class_exists('RemoteUpdateService')) {
                RemoteUpdateService::maybeAutoApply();
            }
        } catch (Throwable $e) {
            error_log('Fern-Update-Job: Hinweis beim automatischen Lauf.');
        }
    }

}


