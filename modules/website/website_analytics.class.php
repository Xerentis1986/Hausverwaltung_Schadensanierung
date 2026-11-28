<?php
declare(strict_types=1);

require_once __DIR__ . '/../../db/database.php';

class WebsiteAnalytics
{
    public static function track(string $eventType, ?string $pageSlug = null, ?string $formSlug = null, ?string $locale = null, ?string $ip = null): void
    {
        if (!db()->tableExists('website_analytics')) {
            return;
        }
        $hash = $ip ? hash('sha256', $ip . date('Y-m-d')) : null;
        db()->insert('website_analytics', [
            'event_type' => substr($eventType, 0, 40),
            'page_slug' => $pageSlug ? substr($pageSlug, 0, 120) : null,
            'form_slug' => $formSlug ? substr($formSlug, 0, 80) : null,
            'locale' => $locale ? substr($locale, 0, 5) : null,
            'ip_hash' => $hash,
        ]);
    }

    /** @return array<string,mixed> */
    public static function getDashboardStats(int $days = 30): array
    {
        if (!db()->tableExists('website_analytics')) {
            return ['page_views' => 0, 'form_submits' => 0, 'top_pages' => [], 'daily' => []];
        }
        $since = date('Y-m-d H:i:s', strtotime('-' . max(1, min(365, $days)) . ' days'));
        $pv = db()->fetchOne(
            "SELECT COUNT(*) AS c FROM website_analytics WHERE event_type = 'page_view' AND created_at >= ?",
            [$since]
        );
        $fs = db()->fetchOne(
            "SELECT COUNT(*) AS c FROM website_analytics WHERE event_type = 'form_submit' AND created_at >= ?",
            [$since]
        );
        $top = db()->fetchAll(
            "SELECT page_slug, COUNT(*) AS views FROM website_analytics
             WHERE event_type = 'page_view' AND page_slug IS NOT NULL AND created_at >= ?
             GROUP BY page_slug ORDER BY views DESC LIMIT 10",
            [$since]
        );
        $daily = db()->fetchAll(
            "SELECT DATE(created_at) AS d, COUNT(*) AS views FROM website_analytics
             WHERE event_type = 'page_view' AND created_at >= ?
             GROUP BY DATE(created_at) ORDER BY d ASC",
            [$since]
        );
        $formSubs = 0;
        if (db()->tableExists('website_form_submissions')) {
            $f = db()->fetchOne('SELECT COUNT(*) AS c FROM website_form_submissions WHERE created_at >= ?', [$since]);
            $formSubs = (int) ($f['c'] ?? 0);
        }
        $qs = db()->fetchOne(
            "SELECT COUNT(*) AS c FROM website_analytics WHERE event_type = 'quote_submit' AND created_at >= ?",
            [$since]
        );
        $leads = ['c' => 0];
        if (db()->tableExists('crm_tasks')) {
            $leads = db()->fetchOne("SELECT COUNT(*) AS c FROM crm_tasks WHERE status = 'open'") ?: ['c' => 0];
        }
        return [
            'page_views' => (int) ($pv['c'] ?? 0),
            'form_submits' => max((int) ($fs['c'] ?? 0), $formSubs),
            'quote_submits' => (int) ($qs['c'] ?? 0),
            'open_leads' => (int) ($leads['c'] ?? 0),
            'conversion_rate' => ($pv && (int) $pv['c'] > 0)
                ? round(100 * max((int) ($fs['c'] ?? 0), $formSubs) / (int) $pv['c'], 1)
                : 0,
            'top_pages' => $top,
            'daily' => $daily,
            'days' => $days,
        ];
    }

    /** Alle Website-Analytics-Einträge löschen (nur für Master-Reset). */
    public static function resetAll(): int
    {
        if (!db()->tableExists('website_analytics')) {
            return 0;
        }
        $count = (int) (db()->fetchOne('SELECT COUNT(*) AS c FROM website_analytics')['c'] ?? 0);
        if ($count > 0) {
            db()->query('DELETE FROM website_analytics');
        }
        return $count;
    }
}
