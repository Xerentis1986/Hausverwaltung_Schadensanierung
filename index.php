<?php
/**
 * Dashboard
 * MasterDesk Pro
 */

error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once __DIR__ . '/modules/auth.php';
require_once __DIR__ . '/db/database.php';
require_once __DIR__ . '/modules/settings/settings.class.php';
require_once __DIR__ . '/modules/crm_suite/crm_suite.class.php';

// Datenbank zuerst initialisieren
initDatabase();

Auth::requireLogin();

if (Auth::isFieldAppOnlyUser()) {
    header('Location: modules/field_app/index.php');
    exit;
}

$user = Auth::getCurrentUser();
$userRole = (string) ($user['role'] ?? 'user');
$roleWidgets = CrmSuite::getRoleDashboardWidgets($userRole);
$crmFunnelStats = CrmSuite::getFunnelStats();

// Statistiken laden
$db = db();

// Offene Rechnungen
$openInvoices = $db->fetchOne(
    "SELECT COUNT(*) as count, COALESCE(SUM(total_amount - paid_amount), 0) as total 
     FROM invoices 
     WHERE status IN ('sent', 'partially_paid')"
);

// Überfällige Rechnungen
$overdueInvoices = $db->fetchOne(
    "SELECT COUNT(*) as count, COALESCE(SUM(total_amount - paid_amount), 0) as total 
     FROM invoices 
     WHERE status = 'overdue' OR (status = 'sent' AND due_date < CURDATE())"
);

// Mahnungen
$reminders = $db->fetchOne(
    "SELECT COUNT(*) as count FROM reminders WHERE status = 'sent'"
);

// Umsatz diesen Monat
$monthlyRevenue = $db->fetchOne(
    "SELECT COALESCE(SUM(total_amount), 0) as total 
     FROM invoices 
     WHERE status = 'paid' AND MONTH(paid_date) = MONTH(CURRENT_DATE()) AND YEAR(paid_date) = YEAR(CURRENT_DATE())"
);

// Aktive Projekte
$activeProjects = $db->fetchOne(
    "SELECT COUNT(*) as count FROM projects WHERE status = 'active'"
);

// Kundenanzahl
$customerCount = $db->fetchOne("SELECT COUNT(*) as count FROM customers WHERE status = 'active'");

// Angebote diesen Monat
$monthlyOffers = $db->fetchOne(
    "SELECT COUNT(*) as count, COALESCE(SUM(total_amount), 0) as total 
     FROM offers 
     WHERE MONTH(created_at) = MONTH(CURRENT_DATE()) AND YEAR(created_at) = YEAR(CURRENT_DATE())"
);

// Aufträge diesen Monat
$monthlyOrders = $db->fetchOne(
    "SELECT COUNT(*) as count, COALESCE(SUM(total_amount), 0) as total 
     FROM orders 
     WHERE MONTH(created_at) = MONTH(CURRENT_DATE()) AND YEAR(created_at) = YEAR(CURRENT_DATE())"
);

// Status-Übersichten (für Balken-Darstellung)
$invoiceStatusRows = $db->fetchAll(
    "SELECT status, COUNT(*) AS c FROM invoices GROUP BY status"
);
$orderStatusRows = $db->fetchAll(
    "SELECT status, COUNT(*) AS c FROM orders GROUP BY status"
);
$offerStatusRows = $db->fetchAll(
    "SELECT status, COUNT(*) AS c FROM offers GROUP BY status"
);

$invoiceOverviewOrder = ['draft', 'sent', 'overdue', 'partially_paid', 'paid'];
$orderOverviewOrder = ['draft', 'confirmed', 'in_progress', 'completed', 'cancelled'];
$offerOverviewOrder = ['draft', 'sent', 'expired', 'rejected', 'accepted'];

$invoiceOverviewLabels = [
    'draft' => 'Entwurf',
    'sent' => 'Nicht gesendet',
    'overdue' => 'Offen',
    'partially_paid' => 'Teilzahlung eingegangen',
    'paid' => 'Bezahlt'
];
$orderOverviewLabels = [
    'draft' => 'Entwurf',
    'confirmed' => 'Beauftragt',
    'in_progress' => 'In Ausführung',
    'completed' => 'Abgeschlossen',
    'cancelled' => 'Storniert'
];
$offerOverviewLabels = [
    'draft' => 'Entwurf',
    'sent' => 'Gesendet',
    'overdue' => 'Offen',
    'review' => 'Überprüft',
    'rejected' => 'Abgelehnt',
    'accepted' => 'Akzeptiert',
    'expired' => 'Abgelaufen'
];

$toStatusMap = function($rows) {
    $map = [];
    $total = 0;
    foreach ($rows as $r) {
        $k = (string)$r['status'];
        $v = (int)$r['c'];
        $map[$k] = $v;
        $total += $v;
    }
    return [$map, $total];
};
[$invoiceStatusMap, $invoiceStatusTotal] = $toStatusMap($invoiceStatusRows);
[$orderStatusMap, $orderStatusTotal] = $toStatusMap($orderStatusRows);
[$offerStatusMap, $offerStatusTotal] = $toStatusMap($offerStatusRows);

$paidInvoicesTotal = (float)$db->fetchOne("SELECT COALESCE(SUM(total_amount),0) AS t FROM invoices WHERE status='paid'")['t'];
$dueInvoicesTotal = (float)$db->fetchOne("SELECT COALESCE(SUM(total_amount),0) AS t FROM invoices WHERE status IN ('sent','partially_paid','overdue')")['t'];
$outstandingInvoicesTotal = (float)$db->fetchOne("SELECT COALESCE(SUM(total_amount - paid_amount),0) AS t FROM invoices WHERE status IN ('sent','partially_paid','overdue')")['t'];

// Letzte Aktivitäten
$recentInvoices = $db->fetchAll(
    "SELECT i.*, c.company_name, c.first_name, c.last_name 
     FROM invoices i 
     JOIN customers c ON i.customer_id = c.id 
     ORDER BY i.created_at DESC LIMIT 5"
);

$recentOffers = $db->fetchAll(
    "SELECT o.*, c.company_name, c.first_name, c.last_name 
     FROM offers o 
     JOIN customers c ON o.customer_id = c.id 
     ORDER BY o.created_at DESC LIMIT 5"
);

// Überfällige Rechnungen Liste
$overdueList = $db->fetchAll(
    "SELECT i.*, c.company_name, c.first_name, c.last_name,
            DATEDIFF(CURDATE(), i.due_date) as days_overdue
     FROM invoices i 
     JOIN customers c ON i.customer_id = c.id 
     WHERE i.status = 'overdue' OR (i.status = 'sent' AND i.due_date < CURDATE())
     ORDER BY i.due_date ASC LIMIT 10"
);

$maintenanceStats = null;
$maintenanceDueList = [];
if ($db->tableExists('maintenance_reminders')) {
    require_once __DIR__ . '/modules/maintenance/maintenance.class.php';
    try {
        $maintenanceStats = MaintenanceManager::getDashboardStats();
        $maintenanceDueList = MaintenanceManager::getPendingReminders([
            'to_date' => date('Y-m-d'),
            'limit' => 12,
        ]);
    } catch (Throwable $e) {
        $maintenanceStats = [
            'today' => 0,
            'overdue' => 0,
            'this_week' => 0,
            'active_equipment' => 0,
            'by_type' => [],
        ];
        $maintenanceDueList = [];
    }
}

$user = Auth::getCurrentUser();

$lat = floatval(Settings::get('dashboard_weather_lat', '48.2082'));
$lon = floatval(Settings::get('dashboard_weather_lon', '16.3738'));
$weather = null;
$wUrl = 'https://api.open-meteo.com/v1/forecast?latitude=' . rawurlencode((string) $lat) . '&longitude=' . rawurlencode((string) $lon) . '&daily=weathercode,temperature_2m_max,precipitation_probability_max&timezone=Europe%2FBerlin&forecast_days=6';
$wRaw = @file_get_contents($wUrl, false, stream_context_create(['http' => ['timeout' => 5]]));
if ($wRaw !== false) {
    $weather = json_decode($wRaw, true);
}

$siteCol = db()->columnExists('projects', 'site_color') ? 'p.site_color' : 'NULL AS site_color';
$calProjects = $db->fetchAll(
    "SELECT p.id, p.project_number, p.name, p.start_date, p.end_date, $siteCol, c.company_name
     FROM projects p JOIN customers c ON p.customer_id = c.id
     WHERE p.start_date IS NOT NULL AND p.status NOT IN ('cancelled')
     ORDER BY p.start_date ASC LIMIT 14"
);

$defaultWd = ['widget-quick', 'widget-stats', 'widget-crm-funnel', 'widget-website-analytics', 'widget-weather', 'widget-calendar', 'widget-month', 'widget-maintenance', 'widget-overdue', 'widget-recent'];
$wdOrder = json_decode(Settings::get('dashboard_widget_order', ''), true);
if (!is_array($wdOrder) || count($wdOrder) < 3) {
    $wdOrder = array_values(array_unique(array_merge($roleWidgets, $defaultWd)));
}
$allWidgetIds = ['widget-stats', 'widget-crm-funnel', 'widget-website-analytics', 'widget-weather', 'widget-calendar', 'widget-month', 'widget-maintenance', 'widget-overdue', 'widget-recent', 'widget-quick'];
$roleDefaultVisibility = [];
foreach ($allWidgetIds as $wid) {
    $roleDefaultVisibility[$wid] = in_array($wid, $roleWidgets, true);
}

$dashMonthStart = date('Y-m-01');
$dashMonthEnd = date('Y-m-t');
$dashOffersMonthUrl = 'modules/offers/index.php?' . http_build_query(['date_from' => $dashMonthStart, 'date_to' => $dashMonthEnd]);
$dashOrdersMonthUrl = 'modules/orders/index.php?' . http_build_query(['date_from' => $dashMonthStart, 'date_to' => $dashMonthEnd]);
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - MasterDesk Pro</title>
    <?php require_once __DIR__ . '/templates/favicon.php'; ?>
    <link rel="stylesheet" href="assets/css/style.css">
    <style>
        #dashboard-widgets { display: flex; flex-direction: column; gap: 16px; }
        .dashboard-widget { position: relative; background: #fff; border-radius: 8px; padding: 16px 40px 16px 16px; box-shadow: 0 1px 3px rgba(0,0,0,.08); }
        .dashboard-widget.is-hidden { display: none; }
        .widget-drag-handle { position: absolute; right: 10px; top: 10px; cursor: grab; user-select: none; font-size: 1.1rem; opacity: .45; }
        .dashboard-widget .dashboard-stats { margin: 0; }
        .dashboard-toolbar { display: flex; justify-content: flex-end; margin-bottom: 12px; position: relative; }
        .widget-settings-toggle { min-width: 44px; padding: 8px 12px; line-height: 1; }
        .widget-settings-panel {
            position: absolute;
            top: calc(100% + 8px);
            right: 0;
            width: min(320px, calc(100vw - 40px));
            background: #fff;
            border: 1px solid #e5e7eb;
            border-radius: 8px;
            box-shadow: 0 10px 20px rgba(0, 0, 0, 0.12);
            padding: 10px 12px;
            z-index: 20;
        }
        .widget-settings-panel h4 { margin: 0 0 8px; font-size: 0.95rem; }
        .widget-settings-panel .hint { margin-bottom: 8px; }
        .widget-settings-list { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: 6px; }
        .widget-settings-list label { display: flex; align-items: center; gap: 8px; cursor: pointer; }
        .weather-row { display: flex; gap: 8px; flex-wrap: wrap; }
        .weather-day { flex: 1; min-width: 72px; text-align: center; padding: 8px; background: #f8f9fa; border-radius: 6px; font-size: 0.85rem; }
        .cal-mini-list { list-style: none; padding: 0; margin: 0; }
        .cal-mini-list li { padding: 6px 0; border-bottom: 1px solid #eee; display: flex; justify-content: space-between; gap: 8px; align-items: center; }
        .cal-mini-list a { color: inherit; text-decoration: none; }
        .cal-mini-list a:hover { text-decoration: underline; }
        .dash-top-cards {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 12px;
            margin-bottom: 14px;
        }
        .dash-mini-card {
            border: 1px solid #e5e7eb;
            border-radius: 8px;
            background: #fff;
            padding: 10px 12px;
        }
        .dash-mini-title { font-size: 0.88rem; color: #374151; margin-bottom: 6px; }
        .dash-mini-val { display:flex; justify-content:space-between; font-weight:700; }
        .dash-mini-bar { height:4px; border-radius:999px; background:#f0f2f5; margin-top:6px; overflow:hidden; }
        .dash-mini-bar > span { display:block; height:100%; }

        .dashboard-overview-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 12px;
            margin-bottom: 10px;
        }
        .overview-col { border:1px solid #e5e7eb; border-radius:8px; padding:10px; background:#fff; }
        .overview-col h4 { margin:0 0 8px; font-size:0.95rem; }
        .ov-line { margin: 8px 0; }
        .ov-line-top { display:flex; justify-content:space-between; font-size:0.86rem; }
        .ov-line-top .pct { color:#9ca3af; }
        .ov-bar { margin-top:4px; height:3px; border-radius:999px; background:#eef1f4; overflow:hidden; }
        .ov-bar span { display:block; height:100%; }
        .overview-footer {
            display:grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 8px;
            margin-top: 10px;
        }
        .overview-footer .pill {
            border:1px solid #e5e7eb; border-radius:6px; padding:8px; font-size:0.84rem; background:#fff;
        }
        @media (max-width: 1000px) {
            .dashboard-overview-grid, .overview-footer { grid-template-columns: 1fr; }
        }
        .dash-overview-head-link {
            color: inherit;
            text-decoration: none;
        }
        .dash-overview-head-link:hover {
            color: var(--primary-color, #2563eb);
            text-decoration: underline;
        }
        .detail-table a {
            color: var(--primary-color, #2563eb);
            text-decoration: none;
        }
        .detail-table a:hover {
            text-decoration: underline;
        }
        #dashboard-widgets .data-table td a:not(.btn) {
            color: var(--primary-color, #2563eb);
            text-decoration: none;
        }
        #dashboard-widgets .data-table td a:not(.btn):hover {
            text-decoration: underline;
        }
    </style>
</head>
<body>
    <?php include __DIR__ . '/templates/header.php'; ?>
    <?php include __DIR__ . '/templates/navigation.php'; ?>
    
    <main class="main-content">
        <div class="page-header">
            <h1>Dashboard</h1>
            <p>Willkommen zurück, <?php echo htmlspecialchars($user['first_name'] ?? $user['username']); ?>! Widgets per Ziehen am Griff verschieben; Reihenfolge wird gespeichert.</p>
        </div>
        <div class="dashboard-toolbar">
            <button type="button" id="widget-settings-toggle" class="btn btn-secondary btn-sm widget-settings-toggle" aria-controls="widget-settings-panel" aria-expanded="false" title="Widgets ein-/ausblenden"><?php echo ui_action_icon('settings', 'Widgets', true, true); ?></button>
            <div id="widget-settings-panel" class="widget-settings-panel" hidden>
                <h4>Widgets anzeigen</h4>
                <p class="hint">Schnellzugriff bleibt immer sichtbar und ganz oben.</p>
                <ul id="widget-settings-list" class="widget-settings-list"></ul>
            </div>
        </div>

        <div id="dashboard-widgets">
        <section id="widget-stats" class="dashboard-widget" data-id="widget-stats">
            <div class="widget-drag-handle" title="Verschieben"><?php echo ui_action_icon('drag', 'Verschieben', true, true); ?></div>
            <h3 style="margin-top:0;">Unternehmensübersicht</h3>

            <div class="dash-top-cards">
                <a href="modules/invoices/index.php" class="dash-mini-card-link" title="Zur Rechnungsübersicht">
                <div class="dash-mini-card">
                    <div class="dash-mini-title">Ausstehende Rechnungen</div>
                    <div class="dash-mini-val"><span><?php echo (int)$openInvoices['count']; ?></span><span><?php echo number_format($openInvoices['total'], 2, ',', '.'); ?> €</span></div>
                    <div class="dash-mini-bar"><span style="width:<?php echo min(100, $openInvoices['count'] * 8); ?>%;background:#ef4444;"></span></div>
                </div>
                </a>
                <a href="modules/projects/index.php?status=active" class="dash-mini-card-link" title="Zu aktiven Projekten">
                <div class="dash-mini-card">
                    <div class="dash-mini-title">Projekte in Arbeit</div>
                    <div class="dash-mini-val"><span><?php echo (int)$activeProjects['count']; ?></span><span><?php echo (int)$customerCount['count']; ?> Kunden</span></div>
                    <div class="dash-mini-bar"><span style="width:<?php echo min(100, $activeProjects['count'] * 7); ?>%;background:#2563eb;"></span></div>
                </div>
                </a>
                <a href="modules/reminders/index.php?status=sent" class="dash-mini-card-link" title="Zu Mahnungen (Status: gesendet)">
                <div class="dash-mini-card">
                    <div class="dash-mini-title">Nicht abgeschlossene Aufgaben</div>
                    <div class="dash-mini-val"><span><?php echo (int)$reminders['count']; ?></span><span>Mahnungen</span></div>
                    <div class="dash-mini-bar"><span style="width:<?php echo min(100, $reminders['count'] * 12); ?>%;background:#f59e0b;"></span></div>
                </div>
                </a>
            </div>

            <?php if ($maintenanceStats !== null): ?>
                <?php
                $maintenanceStatsCompact = true;
                $maintenanceStatLinkPrefix = 'modules/maintenance/';
                include __DIR__ . '/templates/partials/maintenance_stat_cards.php';
                ?>
            <?php endif; ?>

            <div class="dashboard-overview-grid">
                <div class="overview-col">
                    <h4><a href="modules/invoices/index.php" class="dash-overview-head-link">Rechnungs Überblick</a></h4>
                    <?php foreach ($invoiceOverviewOrder as $st):
                        $count = (int)($invoiceStatusMap[$st] ?? 0);
                        $pct = $invoiceStatusTotal > 0 ? ($count / $invoiceStatusTotal) * 100 : 0;
                    ?>
                    <a class="ov-line-link" href="modules/invoices/index.php?status=<?php echo urlencode($st); ?>" title="Rechnungen filtern">
                    <div class="ov-line">
                        <div class="ov-line-top">
                            <span><?php echo $count; ?> <?php echo htmlspecialchars($invoiceOverviewLabels[$st] ?? $st); ?></span>
                            <span class="pct"><?php echo number_format($pct, 2, ',', '.'); ?>%</span>
                        </div>
                        <div class="ov-bar"><span style="width:<?php echo max(1, min(100, $pct)); ?>%;background:<?php echo $st === 'paid' ? '#22c55e' : ($st === 'overdue' ? '#ef4444' : '#2563eb'); ?>;"></span></div>
                    </div>
                    </a>
                    <?php endforeach; ?>
                </div>

                <div class="overview-col">
                    <h4><a href="modules/orders/index.php" class="dash-overview-head-link">Aufträge Überblick</a></h4>
                    <?php foreach ($orderOverviewOrder as $st):
                        $count = (int)($orderStatusMap[$st] ?? 0);
                        $pct = $orderStatusTotal > 0 ? ($count / $orderStatusTotal) * 100 : 0;
                    ?>
                    <a class="ov-line-link" href="modules/orders/index.php?status=<?php echo urlencode($st); ?>" title="Aufträge filtern">
                    <div class="ov-line">
                        <div class="ov-line-top">
                            <span><?php echo $count; ?> <?php echo htmlspecialchars($orderOverviewLabels[$st] ?? $st); ?></span>
                            <span class="pct"><?php echo number_format($pct, 2, ',', '.'); ?>%</span>
                        </div>
                        <div class="ov-bar"><span style="width:<?php echo max(1, min(100, $pct)); ?>%;background:<?php echo $st === 'completed' ? '#22c55e' : ($st === 'cancelled' ? '#ef4444' : '#2563eb'); ?>;"></span></div>
                    </div>
                    </a>
                    <?php endforeach; ?>
                </div>

                <div class="overview-col">
                    <h4><a href="modules/offers/index.php" class="dash-overview-head-link">Angebote Überblick</a></h4>
                    <?php foreach ($offerOverviewOrder as $st):
                        $count = (int)($offerStatusMap[$st] ?? 0);
                        $pct = $offerStatusTotal > 0 ? ($count / $offerStatusTotal) * 100 : 0;
                    ?>
                    <a class="ov-line-link" href="modules/offers/index.php?status=<?php echo urlencode($st); ?>" title="Angebote filtern">
                    <div class="ov-line">
                        <div class="ov-line-top">
                            <span><?php echo $count; ?> <?php echo htmlspecialchars($offerOverviewLabels[$st] ?? $st); ?></span>
                            <span class="pct"><?php echo number_format($pct, 2, ',', '.'); ?>%</span>
                        </div>
                        <div class="ov-bar"><span style="width:<?php echo max(1, min(100, $pct)); ?>%;background:<?php echo $st === 'accepted' ? '#22c55e' : ($st === 'rejected' ? '#ef4444' : '#2563eb'); ?>;"></span></div>
                    </div>
                    </a>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="overview-footer">
                <a href="modules/invoices/index.php" class="pill pill--dash-link"><strong>Ausstehende Rechnungen</strong><br><?php echo number_format($outstandingInvoicesTotal, 2, ',', '.'); ?> €</a>
                <a href="modules/invoices/index.php" class="pill pill--dash-link"><strong>Fällige Rechnungen</strong><br><?php echo number_format($dueInvoicesTotal, 2, ',', '.'); ?> €</a>
                <a href="modules/invoices/index.php?status=paid" class="pill pill--dash-link"><strong>Bezahlte Rechnungen</strong><br><?php echo number_format($paidInvoicesTotal, 2, ',', '.'); ?> €</a>
            </div>
        </section>

        <section id="widget-crm-funnel" class="dashboard-widget" data-id="widget-crm-funnel">
            <div class="widget-drag-handle" title="Verschieben"><?php echo ui_action_icon('drag', 'Verschieben', true, true); ?></div>
            <h3 style="margin-top:0;">CRM-Funnel</h3>
            <div class="detail-grid" style="margin:0;">
                <div class="detail-card" style="margin:0;">
                    <table class="detail-table">
                        <tr><th>Offene Leads:</th><td><a href="modules/crm_tasks/index.php"><?php echo (int) ($crmFunnelStats['leads_open'] ?? 0); ?></a></td></tr>
                        <tr><th>Mit Angebot:</th><td><?php echo (int) ($crmFunnelStats['with_offer'] ?? 0); ?> (<?php echo CrmSuite::formatFunnelPercent(isset($crmFunnelStats['conversion_offer']) && $crmFunnelStats['conversion_offer'] !== null ? (float) $crmFunnelStats['conversion_offer'] : null); ?>)</td></tr>
                        <tr><th>Mit Auftrag:</th><td><?php echo (int) ($crmFunnelStats['with_order'] ?? 0); ?> (<?php echo CrmSuite::formatFunnelPercent(isset($crmFunnelStats['conversion_order']) && $crmFunnelStats['conversion_order'] !== null ? (float) $crmFunnelStats['conversion_order'] : null); ?>)</td></tr>
                    </table>
                </div>
            </div>
            <p style="margin-top:12px;">
                <a href="modules/crm_suite/pipeline.php" class="btn btn-secondary">Pipeline</a>
                <a href="modules/crm_suite/analytics.php" class="btn btn-link">Analytics →</a>
            </p>
        </section>

        <section id="widget-website-analytics" class="dashboard-widget" data-id="widget-website-analytics">
            <div class="widget-drag-handle" title="Verschieben"><?php echo ui_action_icon('drag', 'Verschieben', true, true); ?></div>
            <h3 style="margin-top:0;">Website &amp; Leads</h3>
            <p>Website-Events (30 Tage): <strong><?php echo (int) ($crmFunnelStats['website_events_30d'] ?? 0); ?></strong></p>
            <p class="hint">Konfigurator-Anfragen und Formulare fließen automatisch als Leads ins CRM.</p>
            <a href="modules/crm_suite/index.php" class="btn btn-link">CRM Suite →</a>
        </section>

        <section id="widget-weather" class="dashboard-widget" data-id="widget-weather">
            <div class="widget-drag-handle" title="Verschieben"><?php echo ui_action_icon('drag', 'Verschieben', true, true); ?></div>
            <h3 style="margin-top:0;">Wetterprognose (Open-Meteo)</h3>
            <p class="hint" style="margin:0 0 8px;">Standort: <?php echo number_format($lat, 2, '.', ''); ?>°N / <?php echo number_format($lon, 2, '.', ''); ?>°E · <a href="modules/settings/index.php">Koordinaten in den Einstellungen anpassen (dashboard_weather_lat / lon)</a></p>
            <?php if ($weather && !empty($weather['daily']['time'])): ?>
            <div class="weather-row">
                <?php
                $codes = $weather['daily']['weathercode'] ?? [];
                $temps = $weather['daily']['temperature_2m_max'] ?? [];
                $days = $weather['daily']['time'] ?? [];
                foreach ($days as $i => $day):
                    $wc = (int)($codes[$i] ?? 0);
                    $sym = '☁️';
                    if ($wc === 0) { $sym = '☀️'; }
                    elseif ($wc <= 3) { $sym = '🌤️'; }
                    elseif ($wc <= 48) { $sym = '🌫️'; }
                    elseif ($wc <= 67) { $sym = '🌧️'; }
                    elseif ($wc <= 77) { $sym = '❄️'; }
                    elseif ($wc >= 95) { $sym = '⛈️'; }
                ?>
                <div class="weather-day">
                    <div><?php echo date('D d.m.', strtotime($day)); ?></div>
                    <div style="font-size:1.4rem;"><?php echo $sym; ?></div>
                    <div><?php echo isset($temps[$i]) ? number_format($temps[$i], 0) . '°' : '–'; ?></div>
                </div>
                <?php endforeach; ?>
            </div>
            <?php else: ?>
            <p class="hint">Wetterdaten momentan nicht verfügbar (Netzwerk?).</p>
            <?php endif; ?>
        </section>

        <section id="widget-calendar" class="dashboard-widget" data-id="widget-calendar">
            <div class="widget-drag-handle" title="Verschieben"><?php echo ui_action_icon('drag', 'Verschieben', true, true); ?></div>
            <h3 style="margin-top:0;">Projekt-Einsatz (Auszug)</h3>
            <ul class="cal-mini-list">
                <?php foreach ($calProjects as $cp): ?>
                <li>
                    <a href="modules/projects/view.php?id=<?php echo (int)$cp['id']; ?>">
                        <span style="display:inline-block;width:10px;height:10px;border-radius:2px;background:<?php echo htmlspecialchars($cp['site_color'] ?: '#0d6efd'); ?>;"></span>
                        <?php echo htmlspecialchars($cp['project_number'] . ' ' . $cp['name']); ?>
                    </a>
                    <span class="hint"><?php echo date('d.m.Y', strtotime($cp['start_date'])); ?><?php echo $cp['end_date'] ? ' – ' . date('d.m.Y', strtotime($cp['end_date'])) : ''; ?></span>
                </li>
                <?php endforeach; ?>
                <?php if (empty($calProjects)): ?>
                <li class="hint">Keine Projekte mit Startdatum.</li>
                <?php endif; ?>
            </ul>
            <a href="modules/projects/calendar.php" class="btn btn-link">Kalender öffnen →</a>
        </section>

        <section id="widget-month" class="dashboard-widget" data-id="widget-month">
            <div class="widget-drag-handle" title="Verschieben"><?php echo ui_action_icon('drag', 'Verschieben', true, true); ?></div>
            <h3 style="margin-top:0;">Monatsübersicht</h3>
            <div class="detail-grid" style="margin:0;">
                <div class="detail-card" style="margin:0;">
                    <table class="detail-table">
                        <tr><th>Angebote:</th><td><a href="<?php echo htmlspecialchars($dashOffersMonthUrl); ?>"><?php echo $monthlyOffers['count']; ?> (<?php echo number_format($monthlyOffers['total'], 2, ',', '.'); ?> €)</a></td></tr>
                        <tr><th>Aufträge:</th><td><a href="<?php echo htmlspecialchars($dashOrdersMonthUrl); ?>"><?php echo $monthlyOrders['count']; ?> (<?php echo number_format($monthlyOrders['total'], 2, ',', '.'); ?> €)</a></td></tr>
                        <tr><th>Umsatz:</th><td><a href="modules/invoices/index.php?status=paid"><?php echo number_format($monthlyRevenue['total'], 2, ',', '.'); ?> €</a> <span class="hint">(bezahlte Rechnungen)</span></td></tr>
                    </table>
                </div>
            </div>
        </section>

        <?php if ($maintenanceStats !== null): ?>
        <section id="widget-maintenance" class="dashboard-widget" data-id="widget-maintenance">
            <div class="widget-drag-handle" title="Verschieben"><?php echo ui_action_icon('drag', 'Verschieben', true, true); ?></div>
            <h3 style="margin-top:0;">Wartung – fällige Erinnerungen</h3>
            <?php
            $maintenanceStatsCompact = true;
            $maintenanceStatLinkPrefix = 'modules/maintenance/';
            include __DIR__ . '/templates/partials/maintenance_stat_cards.php';
            ?>
            <?php if (!empty($maintenanceDueList)): ?>
            <div class="data-table-container" style="margin:0;">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Geplant</th>
                            <th>Kunde</th>
                            <th>Anlage</th>
                            <th>Status</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($maintenanceDueList as $mr):
                            $custN = trim($mr['company_name'] ?? '') !== ''
                                ? $mr['company_name']
                                : trim(($mr['first_name'] ?? '') . ' ' . ($mr['last_name'] ?? ''));
                            $dOver = isset($mr['days_overdue']) ? (int)$mr['days_overdue'] : 0;
                            $isPast = $dOver < 0;
                            $actionUrl = ($mr['status'] ?? '') === 'sent'
                                ? 'modules/maintenance/call_customer.php?id=' . (int)$mr['id']
                                : 'modules/maintenance/send_email.php?id=' . (int)$mr['id'];
                            $actionLabel = ($mr['status'] ?? '') === 'sent' ? 'Anruf' : 'E-Mail';
                            $stLabel = ($mr['status'] ?? '') === 'sent' ? 'E-Mail gesendet' : 'Offen';
                        ?>
                        <tr>
                            <td>
                                <?php echo htmlspecialchars(date('d.m.Y', strtotime($mr['scheduled_date']))); ?>
                                <?php if ($isPast): ?>
                                    <span class="summary-chip-red" style="margin-left:4px;"><?php echo abs($dOver); ?> T.</span>
                                <?php elseif ($dOver === 0): ?>
                                    <span class="summary-chip-yellow" style="margin-left:4px;">heute</span>
                                <?php endif; ?>
                            </td>
                            <td><?php if (!empty($mr['customer_id'])): ?><a href="modules/customers/view.php?id=<?php echo (int)$mr['customer_id']; ?>"><?php echo htmlspecialchars($custN); ?></a><?php else: ?><?php echo htmlspecialchars($custN); ?><?php endif; ?></td>
                            <td><?php if (!empty($mr['equipment_id'])): ?><a href="modules/maintenance/equipment_form.php?id=<?php echo (int)$mr['equipment_id']; ?>"><?php echo htmlspecialchars($mr['equipment_name'] ?? ''); ?></a><?php else: ?><?php echo htmlspecialchars($mr['equipment_name'] ?? ''); ?><?php endif; ?><br><small class="text-muted"><?php echo htmlspecialchars($mr['device_type'] ?? ''); ?></small></td>
                            <td><span class="status-badge"><?php echo htmlspecialchars($stLabel); ?></span></td>
                            <td class="actions">
                                <a href="<?php echo htmlspecialchars($actionUrl); ?>" class="btn btn-sm btn-primary"><?php echo htmlspecialchars($actionLabel); ?></a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php else: ?>
            <p class="hint">Keine fälligen oder überfälligen Wartungserinnerungen (bis heute).</p>
            <?php endif; ?>
            <p style="margin-top:12px;">
                <a href="modules/maintenance/index.php" class="btn btn-secondary">Wartungsmodul</a>
                <a href="modules/maintenance/reminders.php" class="btn btn-link">Alle Erinnerungen →</a>
                <a href="modules/maintenance/equipment.php" class="btn btn-link">Anlagen →</a>
            </p>
        </section>
        <?php endif; ?>

        <section id="widget-overdue" class="dashboard-widget" data-id="widget-overdue">
            <div class="widget-drag-handle" title="Verschieben"><?php echo ui_action_icon('drag', 'Verschieben', true, true); ?></div>
            <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;margin-bottom:8px;">
                <h3 style="margin:0;">Überfällige Rechnungen</h3>
                <a href="modules/invoices/index.php?status=overdue" class="btn btn-link" style="margin:0;">Alle überfälligen →</a>
            </div>
            <?php if (!empty($overdueList)): ?>
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Rechnungs-Nr.</th>
                        <th>Kunde</th>
                        <th>Fällig</th>
                        <th>Offen</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($overdueList as $invoice):
                        $openAmount = $invoice['total_amount'] - $invoice['paid_amount'];
                    ?>
                    <tr>
                        <td><?php echo htmlspecialchars($invoice['invoice_number']); ?></td>
                        <td><?php echo htmlspecialchars($invoice['company_name'] ?? trim($invoice['first_name'] . ' ' . $invoice['last_name'])); ?></td>
                        <td><?php echo date('d.m.Y', strtotime($invoice['due_date'])); ?> (<?php echo (int)$invoice['days_overdue']; ?> T.)</td>
                        <td><?php echo number_format($openAmount, 2, ',', '.'); ?> €</td>
                        <td class="actions">
                            <a href="modules/invoices/view.php?id=<?php echo $invoice['id']; ?>" class="<?php echo ui_action_btn_class('view'); ?>"><?php echo ui_action_btn('view'); ?></a>
                            <a href="modules/reminders/create.php?invoice_id=<?php echo $invoice['id']; ?>" class="btn btn-sm btn-warning">Mahnen</a>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php else: ?>
            <p class="hint">Keine überfälligen Rechnungen.</p>
            <?php endif; ?>
        </section>

        <section id="widget-recent" class="dashboard-widget" data-id="widget-recent">
            <div class="widget-drag-handle" title="Verschieben"><?php echo ui_action_icon('drag', 'Verschieben', true, true); ?></div>
            <h3 style="margin-top:0;">Letzte Aktivität</h3>
            <div class="detail-grid" style="margin:0;">
                <div class="detail-card" style="margin:0;">
                    <h4>Rechnungen</h4>
                    <table class="data-table">
                        <thead><tr><th>Nr.</th><th>Kunde</th><th>Betrag</th></tr></thead>
                        <tbody>
                            <?php foreach ($recentInvoices as $invoice): ?>
                            <tr>
                                <td><a href="modules/invoices/view.php?id=<?php echo (int)$invoice['id']; ?>"><?php echo htmlspecialchars($invoice['invoice_number']); ?></a></td>
                                <td><?php echo htmlspecialchars($invoice['company_name'] ?? trim($invoice['first_name'] . ' ' . $invoice['last_name'])); ?></td>
                                <td><?php echo number_format($invoice['total_amount'], 2, ',', '.'); ?> €</td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <a href="modules/invoices/index.php" class="btn btn-link">Alle →</a>
                </div>
                <div class="detail-card" style="margin:0;">
                    <h4>Angebote</h4>
                    <table class="data-table">
                        <thead><tr><th>Nr.</th><th>Kunde</th><th>Betrag</th></tr></thead>
                        <tbody>
                            <?php foreach ($recentOffers as $offer): ?>
                            <tr>
                                <td><a href="modules/offers/view.php?id=<?php echo (int)$offer['id']; ?>"><?php echo htmlspecialchars($offer['offer_number']); ?></a></td>
                                <td><?php echo htmlspecialchars($offer['company_name'] ?? trim($offer['first_name'] . ' ' . $offer['last_name'])); ?></td>
                                <td><?php echo number_format($offer['total_amount'], 2, ',', '.'); ?> €</td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <a href="modules/offers/index.php" class="btn btn-link">Alle →</a>
                </div>
            </div>
        </section>

        <section id="widget-quick" class="dashboard-widget" data-id="widget-quick">
            <div class="widget-drag-handle" title="Verschieben"><?php echo ui_action_icon('drag', 'Verschieben', true, true); ?></div>
            <h3 style="margin-top:0;">Schnellzugriff</h3>
            <div class="quick-links" style="display:flex;flex-wrap:wrap;gap:8px;">
                <a href="modules/customers/form.php" class="btn btn-primary">+ Kunde</a>
                <a href="modules/offers/form.php" class="btn btn-primary">+ Angebot</a>
                <a href="modules/invoices/form.php" class="btn btn-primary">+ Rechnung</a>
                <a href="modules/projects/form.php" class="btn btn-primary">+ Projekt</a>
                <a href="modules/time/mobile.php" class="btn btn-secondary">⏱ Mobile Zeit</a>
                <a href="modules/controlling/index.php" class="btn btn-secondary">📈 Nachkalkulation</a>
                <?php if ($maintenanceStats !== null): ?>
                <a href="modules/maintenance/index.php" class="btn btn-secondary">🔧 Wartung</a>
                <?php endif; ?>
            </div>
        </section>
        </div>
    </main>

    <script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.2/Sortable.min.js"></script>
    <script>
    (function() {
        const root = document.getElementById('dashboard-widgets');
        const saved = <?php echo json_encode($wdOrder); ?>;
        const roleDefaults = <?php echo json_encode($roleDefaultVisibility); ?>;
        const visibilityKey = 'dashboard_widget_visibility';
        const quickWidgetId = 'widget-quick';
        const settingsToggle = document.getElementById('widget-settings-toggle');
        const settingsPanel = document.getElementById('widget-settings-panel');
        const settingsList = document.getElementById('widget-settings-list');

        saved.forEach(function(id) {
            if (id === quickWidgetId) {
                return;
            }
            const el = document.getElementById(id);
            if (el) root.appendChild(el);
        });
        const quickWidget = document.getElementById(quickWidgetId);
        if (quickWidget) {
            root.insertBefore(quickWidget, root.firstChild);
        }

        function readVisibility() {
            try {
                const raw = localStorage.getItem(visibilityKey);
                if (!raw) {
                    return Object.assign({}, roleDefaults);
                }
                const parsed = JSON.parse(raw);
                return parsed && typeof parsed === 'object' ? parsed : Object.assign({}, roleDefaults);
            } catch (e) {
                return Object.assign({}, roleDefaults);
            }
        }

        function persistVisibility(state) {
            localStorage.setItem(visibilityKey, JSON.stringify(state));
        }

        function applyVisibility(state) {
            root.querySelectorAll('.dashboard-widget').forEach(function(widget) {
                const id = widget.getAttribute('data-id') || '';
                if (!id || id === quickWidgetId) {
                    return;
                }
                const isVisible = state[id] !== false;
                widget.classList.toggle('is-hidden', !isVisible);
                widget.setAttribute('aria-hidden', isVisible ? 'false' : 'true');
            });
        }

        function buildSettingsUi(state) {
            if (!settingsList) {
                return;
            }
            settingsList.innerHTML = '';
            root.querySelectorAll('.dashboard-widget').forEach(function(widget) {
                const id = widget.getAttribute('data-id') || '';
                if (!id || id === quickWidgetId) {
                    return;
                }
                const titleEl = widget.querySelector('h3');
                const labelText = titleEl ? titleEl.textContent.trim() : id;
                const checked = state[id] !== false;

                const li = document.createElement('li');
                const label = document.createElement('label');
                const checkbox = document.createElement('input');
                checkbox.type = 'checkbox';
                checkbox.checked = checked;
                checkbox.dataset.widgetId = id;
                checkbox.addEventListener('change', function() {
                    state[id] = checkbox.checked;
                    applyVisibility(state);
                    persistVisibility(state);
                });

                const text = document.createElement('span');
                text.textContent = labelText;
                label.appendChild(checkbox);
                label.appendChild(text);
                li.appendChild(label);
                settingsList.appendChild(li);
            });
        }

        function toggleSettingsPanel(forceOpen) {
            if (!settingsPanel || !settingsToggle) {
                return;
            }
            const shouldOpen = typeof forceOpen === 'boolean' ? forceOpen : settingsPanel.hidden;
            settingsPanel.hidden = !shouldOpen;
            settingsToggle.setAttribute('aria-expanded', shouldOpen ? 'true' : 'false');
        }

        const visibilityState = readVisibility();
        applyVisibility(visibilityState);
        buildSettingsUi(visibilityState);

        if (settingsToggle) {
            settingsToggle.addEventListener('click', function() {
                toggleSettingsPanel();
            });
        }

        document.addEventListener('click', function(ev) {
            if (!settingsPanel || !settingsToggle) {
                return;
            }
            if (settingsPanel.hidden) {
                return;
            }
            if (settingsPanel.contains(ev.target) || settingsToggle.contains(ev.target)) {
                return;
            }
            toggleSettingsPanel(false);
        });

        if (typeof Sortable !== 'undefined') {
            Sortable.create(root, {
                animation: 150,
                handle: '.widget-drag-handle',
                onEnd: function() {
                    const quick = document.getElementById(quickWidgetId);
                    if (quick) {
                        root.insertBefore(quick, root.firstChild);
                    }
                    const order = [].map.call(root.querySelectorAll('.dashboard-widget'), function(w) { return w.getAttribute('data-id'); });
                    fetch('modules/settings/save_dashboard_widgets.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({ order: order }),
                        credentials: 'same-origin'
                    });
                }
            });
        }
    })();
    </script>

    <?php include __DIR__ . '/templates/footer.php'; ?>
</body>
</html>