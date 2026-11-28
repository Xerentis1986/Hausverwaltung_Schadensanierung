<?php
/**
 * Auswertungen & Reports - Mit erweiterten Filtern und Export
 * CRM & ERP System
 */

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../settings/settings.class.php';

try {
    initDatabase();
} catch (Exception $e) {
    die('<h2>Datenbank-Fehler</h2><p>' . htmlspecialchars($e->getMessage()) . '</p>');
}

Auth::requireLogin();

// Filter-Parameter
$filters = [
    'report_type' => $_GET['report_type'] ?? 'revenue',
    'date_from' => $_GET['date_from'] ?? date('Y-m-01'),
    'date_to' => $_GET['date_to'] ?? date('Y-m-d'),
    'customer_id' => $_GET['customer_id'] ?? '',
    'project_id' => $_GET['project_id'] ?? '',
    'status' => $_GET['status'] ?? '',
    'category' => $_GET['category'] ?? '',
    'tax_rate' => $_GET['tax_rate'] ?? '',
    'user_id' => $_GET['user_id'] ?? '',
    'group_by' => $_GET['group_by'] ?? 'month',
    'year' => $_GET['year'] ?? date('Y'),
    'month' => $_GET['month'] ?? date('m')
];

// Daten für Filter-Dropdowns laden
$customers = db()->fetchAll("SELECT id, company_name, customer_number FROM customers WHERE status = 'active' ORDER BY company_name");
$projects = db()->fetchAll("SELECT id, project_number, name FROM projects ORDER BY name");
$users = Auth::getFilterUsers();
$categories = db()->fetchAll("SELECT DISTINCT category FROM expenses WHERE category IS NOT NULL ORDER BY category");
$taxRates = db()->fetchAll("SELECT DISTINCT tax_rate FROM invoices WHERE tax_rate IS NOT NULL ORDER BY tax_rate");

// Report-Daten basierend auf Typ laden
$reportData = [];
$summary = [];

switch ($filters['report_type']) {
    case 'revenue':
    case 'sales':
        // Umsatz- / Verkaufsreport (Rechnungen)
        $sql = "SELECT 
            i.id, i.invoice_number, i.invoice_date, i.due_date, i.status,
            i.subtotal, i.tax_rate, i.tax_amount, i.total_amount, i.paid_amount,
            c.company_name, c.customer_number,
            p.project_number, p.name as project_name,
            u.first_name, u.last_name
        FROM invoices i
        LEFT JOIN customers c ON i.customer_id = c.id
        LEFT JOIN projects p ON i.project_id = p.id
        LEFT JOIN users u ON i.user_id = u.id
        WHERE i.invoice_date BETWEEN ? AND ?
        AND i.status != 'cancelled'";
        
        $params = [$filters['date_from'], $filters['date_to']];
        
        if ($filters['customer_id']) {
            $sql .= " AND i.customer_id = ?";
            $params[] = $filters['customer_id'];
        }
        if ($filters['project_id']) {
            $sql .= " AND i.project_id = ?";
            $params[] = $filters['project_id'];
        }
        if ($filters['status']) {
            $sql .= " AND i.status = ?";
            $params[] = $filters['status'];
        }
        if ($filters['tax_rate'] !== '') {
            $sql .= " AND i.tax_rate = ?";
            $params[] = $filters['tax_rate'];
        }
        if ($filters['user_id']) {
            $sql .= " AND i.user_id = ?";
            $params[] = $filters['user_id'];
        }
        
        $sql .= " ORDER BY i.invoice_date DESC, i.id DESC";
        $reportData = db()->fetchAll($sql, $params);
        
        // Summary
        $summary = db()->fetchOne("SELECT 
            COUNT(*) as count,
            SUM(subtotal) as net_total,
            SUM(tax_amount) as tax_total,
            SUM(total_amount) as gross_total,
            SUM(paid_amount) as paid_total,
            SUM(total_amount - paid_amount) as open_total
        FROM invoices i
        WHERE i.invoice_date BETWEEN ? AND ?
        AND i.status != 'cancelled'" . 
        ($filters['customer_id'] ? " AND i.customer_id = {$filters['customer_id']}" : "") .
        ($filters['project_id'] ? " AND i.project_id = {$filters['project_id']}" : "") .
        ($filters['status'] ? " AND i.status = '{$filters['status']}'" : ""),
        [$filters['date_from'], $filters['date_to']]);
        break;

    case 'income_expense':
        // Zahlungseingänge vs. gebuchte Ausgaben (nach Monat)
        $incomeRows = db()->fetchAll(
            "SELECT DATE_FORMAT(payment_date, '%Y-%m') AS period_key, SUM(amount) AS income_total
             FROM payments
             WHERE payment_date BETWEEN ? AND ?
             GROUP BY period_key ORDER BY period_key",
            [$filters['date_from'], $filters['date_to']]
        );
        $expenseRows = db()->fetchAll(
            "SELECT DATE_FORMAT(expense_date, '%Y-%m') AS period_key, SUM(total_amount) AS expense_total
             FROM expenses
             WHERE expense_date BETWEEN ? AND ?
               AND status IN ('approved', 'booked')
             GROUP BY period_key ORDER BY period_key",
            [$filters['date_from'], $filters['date_to']]
        );
        $incMap = [];
        foreach ($incomeRows as $r) {
            $incMap[$r['period_key']] = (float) $r['income_total'];
        }
        $expMap = [];
        foreach ($expenseRows as $r) {
            $expMap[$r['period_key']] = (float) $r['expense_total'];
        }
        $reportData = [];
        $cur = new DateTime(substr($filters['date_from'], 0, 7) . '-01');
        $endM = new DateTime(substr($filters['date_to'], 0, 7) . '-01');
        while ($cur <= $endM) {
            $key = $cur->format('Y-m');
            $inc = $incMap[$key] ?? 0;
            $exp = $expMap[$key] ?? 0;
            $reportData[] = [
                'period_key' => $key,
                'period_label' => $cur->format('m/Y'),
                'income_total' => $inc,
                'expense_total' => $exp,
                'balance' => $inc - $exp,
            ];
            $cur->modify('+1 month');
        }
        $ti = db()->fetchOne(
            'SELECT COALESCE(SUM(amount), 0) AS t FROM payments WHERE payment_date BETWEEN ? AND ?',
            [$filters['date_from'], $filters['date_to']]
        );
        $te = db()->fetchOne(
            "SELECT COALESCE(SUM(total_amount), 0) AS t FROM expenses WHERE expense_date BETWEEN ? AND ?
             AND status IN ('approved', 'booked')",
            [$filters['date_from'], $filters['date_to']]
        );
        $summary = [
            'income_total' => (float) ($ti['t'] ?? 0),
            'expense_total' => (float) ($te['t'] ?? 0),
            'balance' => (float) ($ti['t'] ?? 0) - (float) ($te['t'] ?? 0),
        ];
        break;

    case 'timesheet_overview':
        $sql = "SELECT 
            u.id AS user_id, u.first_name, u.last_name,
            YEARWEEK(DATE(t.start_time), 3) AS yearweek,
            MIN(DATE(t.start_time)) AS week_anchor,
            SUM(t.duration_minutes) AS duration_minutes,
            SUM((t.duration_minutes / 60.0) * COALESCE(t.hourly_rate, 0)) AS total_value
        FROM time_tracking t
        JOIN users u ON t.user_id = u.id
        WHERE DATE(t.start_time) BETWEEN ? AND ?";
        $params = [$filters['date_from'], $filters['date_to']];
        if (!empty($filters['project_id'])) {
            $sql .= ' AND t.project_id = ?';
            $params[] = $filters['project_id'];
        }
        if (!empty($filters['user_id'])) {
            $sql .= ' AND t.user_id = ?';
            $params[] = $filters['user_id'];
        }
        $sql .= ' GROUP BY u.id, YEARWEEK(DATE(t.start_time), 3)
                  ORDER BY yearweek ASC, u.last_name ASC, u.first_name ASC';
        $raw = db()->fetchAll($sql, $params);
        $reportData = [];
        foreach ($raw as $r) {
            $ts = strtotime($r['week_anchor'] ?? 'now');
            $kw = date('W', $ts);
            $yr = date('o', $ts);
            $reportData[] = array_merge($r, [
                'week_label' => 'KW ' . $kw . '/' . $yr,
                'hours' => ($r['duration_minutes'] ?? 0) / 60.0,
            ]);
        }
        $sumSql = "SELECT 
            COUNT(*) AS cnt,
            SUM(t.duration_minutes) / 60 AS total_hours,
            SUM((t.duration_minutes / 60.0) * COALESCE(t.hourly_rate, 0)) AS total_value
            FROM time_tracking t
            WHERE DATE(t.start_time) BETWEEN ? AND ?";
        $sumParams = [$filters['date_from'], $filters['date_to']];
        if (!empty($filters['project_id'])) {
            $sumSql .= ' AND t.project_id = ?';
            $sumParams[] = $filters['project_id'];
        }
        if (!empty($filters['user_id'])) {
            $sumSql .= ' AND t.user_id = ?';
            $sumParams[] = $filters['user_id'];
        }
        $summary = db()->fetchOne($sumSql, $sumParams);
        $summary['count'] = count($reportData);
        break;
        
    case 'expenses':
        // Ausgaben-Report
        $sql = "SELECT 
            e.id, e.expense_number, e.expense_date, e.category, e.description,
            e.amount, e.tax_rate, e.tax_amount, e.total_amount, e.status,
            e.supplier_name, e.receipt_path,
            p.project_number, p.name as project_name,
            u.first_name, u.last_name
        FROM expenses e
        LEFT JOIN projects p ON e.project_id = p.id
        LEFT JOIN users u ON e.user_id = u.id
        WHERE e.expense_date BETWEEN ? AND ?";
        
        $params = [$filters['date_from'], $filters['date_to']];
        
        if ($filters['category']) {
            $sql .= " AND e.category = ?";
            $params[] = $filters['category'];
        }
        if ($filters['project_id']) {
            $sql .= " AND e.project_id = ?";
            $params[] = $filters['project_id'];
        }
        if ($filters['status']) {
            $sql .= " AND e.status = ?";
            $params[] = $filters['status'];
        }
        
        $sql .= " ORDER BY e.expense_date DESC, e.id DESC";
        $reportData = db()->fetchAll($sql, $params);
        
        // Summary
        $summary = db()->fetchOne("SELECT 
            COUNT(*) as count,
            SUM(amount) as net_total,
            SUM(tax_amount) as tax_total,
            SUM(total_amount) as gross_total
        FROM expenses e
        WHERE e.expense_date BETWEEN ? AND ?" .
        ($filters['category'] ? " AND e.category = '{$filters['category']}'" : "") .
        ($filters['project_id'] ? " AND e.project_id = {$filters['project_id']}" : "") .
        ($filters['status'] ? " AND e.status = '{$filters['status']}'" : ""),
        [$filters['date_from'], $filters['date_to']]);
        break;
        
    case 'offers':
        // Angebots-Report
        $sql = "SELECT 
            o.id, o.offer_number, o.created_at, o.valid_until, o.status,
            o.subtotal, o.tax_rate, o.tax_amount, o.total_amount,
            c.company_name, c.customer_number,
            u.first_name, u.last_name
        FROM offers o
        LEFT JOIN customers c ON o.customer_id = c.id
        LEFT JOIN users u ON o.user_id = u.id
        WHERE DATE(o.created_at) BETWEEN ? AND ?";
        
        $params = [$filters['date_from'], $filters['date_to']];
        
        if ($filters['customer_id']) {
            $sql .= " AND o.customer_id = ?";
            $params[] = $filters['customer_id'];
        }
        if ($filters['status']) {
            $sql .= " AND o.status = ?";
            $params[] = $filters['status'];
        }
        
        $sql .= " ORDER BY o.created_at DESC, o.id DESC";
        $reportData = db()->fetchAll($sql, $params);
        
        // Summary
        $summary = db()->fetchOne("SELECT 
            COUNT(*) as count,
            SUM(CASE WHEN status = 'accepted' THEN total_amount ELSE 0 END) as accepted_total,
            SUM(CASE WHEN status = 'rejected' THEN total_amount ELSE 0 END) as rejected_total,
            SUM(total_amount) as total
        FROM offers o
        WHERE DATE(o.created_at) BETWEEN ? AND ?" .
        ($filters['customer_id'] ? " AND o.customer_id = {$filters['customer_id']}" : "") .
        ($filters['status'] ? " AND o.status = '{$filters['status']}'" : ""),
        [$filters['date_from'], $filters['date_to']]);
        break;
        
    case 'projects':
        // Projekt-Report
        $sql = "SELECT 
            p.id, p.project_number, p.name, p.status, p.start_date, p.end_date,
            p.budget, p.actual_cost, p.hourly_rate,
            c.company_name,
            (SELECT COUNT(*) FROM time_tracking WHERE project_id = p.id) as time_entries,
            (SELECT SUM(duration_minutes)/60 FROM time_tracking WHERE project_id = p.id) as total_hours
        FROM projects p
        LEFT JOIN customers c ON p.customer_id = c.id
        WHERE 1=1";
        
        $params = [];
        
        if ($filters['date_from'] && $filters['date_to']) {
            $sql .= " AND (p.start_date BETWEEN ? AND ? OR p.end_date BETWEEN ? AND ? OR (p.start_date <= ? AND (p.end_date >= ? OR p.end_date IS NULL)))";
            $params = array_merge($params, [$filters['date_from'], $filters['date_to'], $filters['date_from'], $filters['date_to'], $filters['date_from'], $filters['date_to']]);
        }
        if ($filters['customer_id']) {
            $sql .= " AND p.customer_id = ?";
            $params[] = $filters['customer_id'];
        }
        if ($filters['status']) {
            $sql .= " AND p.status = ?";
            $params[] = $filters['status'];
        }
        
        $sql .= " ORDER BY p.created_at DESC";
        $reportData = db()->fetchAll($sql, $params);
        break;
        
    case 'timesheet':
        // Zeiterfassungs-Report
        $sql = "SELECT 
            t.id, t.start_time, t.end_time, t.duration_minutes, t.hourly_rate,
            t.description, t.billable, t.invoiced,
            p.project_number, p.name as project_name,
            u.first_name, u.last_name,
            c.company_name
        FROM time_tracking t
        LEFT JOIN projects p ON t.project_id = p.id
        LEFT JOIN users u ON t.user_id = u.id
        LEFT JOIN customers c ON p.customer_id = c.id
        WHERE DATE(t.start_time) BETWEEN ? AND ?";
        
        $params = [$filters['date_from'], $filters['date_to']];
        
        if ($filters['project_id']) {
            $sql .= " AND t.project_id = ?";
            $params[] = $filters['project_id'];
        }
        if ($filters['user_id']) {
            $sql .= " AND t.user_id = ?";
            $params[] = $filters['user_id'];
        }
        
        $sql .= " ORDER BY t.start_time DESC";
        $reportData = db()->fetchAll($sql, $params);
        
        // Summary
        $summary = db()->fetchOne("SELECT 
            COUNT(*) as count,
            SUM(duration_minutes)/60 as total_hours,
            SUM((duration_minutes/60) * hourly_rate) as total_value
        FROM time_tracking t
        WHERE DATE(t.start_time) BETWEEN ? AND ?" .
        ($filters['project_id'] ? " AND t.project_id = {$filters['project_id']}" : "") .
        ($filters['user_id'] ? " AND t.user_id = {$filters['user_id']}" : ""),
        [$filters['date_from'], $filters['date_to']]);
        break;

    case 'skonto':
        // Skonto-Monitoring (auf Rechnungsbasis)
        if (!empty($filters['year']) && !empty($filters['month'])) {
            $month = str_pad((string)$filters['month'], 2, '0', STR_PAD_LEFT);
            $filters['date_from'] = $filters['year'] . '-' . $month . '-01';
            $filters['date_to'] = date('Y-m-t', strtotime($filters['date_from']));
        }

        $sql = "SELECT 
            i.id, i.invoice_number, i.invoice_date, i.skonto_payment_date,
            i.total_amount as invoice_total, i.skonto_percent, i.skonto_amount, i.skonto_paid_amount,
            c.company_name, c.customer_number
        FROM invoices i
        LEFT JOIN customers c ON i.customer_id = c.id
        WHERE i.skonto_amount > 0
        AND i.status = 'paid'
        AND i.skonto_payment_date BETWEEN ? AND ?";
        
        $params = [$filters['date_from'], $filters['date_to']];
        
        if ($filters['customer_id']) {
            $sql .= " AND i.customer_id = ?";
            $params[] = $filters['customer_id'];
        }
        
        $sql .= " ORDER BY i.skonto_payment_date DESC, i.invoice_number DESC";
        $reportData = db()->fetchAll($sql, $params);
        
        // Summary
        $summary = db()->fetchOne("SELECT 
            COUNT(*) as count,
            SUM(i.invoice_total_amount) as total_invoice_amount,
            SUM(i.skonto_amount) as total_skonto,
            SUM(i.skonto_paid_amount) as total_paid_with_skonto,
            AVG(i.skonto_percent) as avg_skonto_percent
        FROM (
            SELECT id, customer_id, total_amount AS invoice_total_amount, skonto_amount, skonto_paid_amount, skonto_percent, skonto_payment_date
            FROM invoices
            WHERE skonto_amount > 0
              AND status = 'paid'
        ) i
        WHERE i.skonto_payment_date BETWEEN ? AND ?" .
        ($filters['customer_id'] ? " AND i.customer_id = {$filters['customer_id']}" : ""),
        [$filters['date_from'], $filters['date_to']]);
        break;
}

// Export-Handler
if (isset($_GET['export'])) {
    $exportType = $_GET['export'];
    require_once __DIR__ . '/export.php';
    exportReport($exportType, $filters['report_type'], $reportData, $summary, $filters);
    exit;
}

// Status-Labels
$statusLabels = [
    'draft' => 'Entwurf',
    'sent' => 'Versendet',
    'accepted' => 'Angenommen',
    'rejected' => 'Abgelehnt',
    'expired' => 'Abgelaufen',
    'paid' => 'Bezahlt',
    'partially_paid' => 'Teilweise bezahlt',
    'overdue' => 'Überfällig',
    'cancelled' => 'Storniert',
    'confirmed' => 'Beauftragt',
    'in_progress' => 'In Ausführung',
    'completed' => 'Abgeschlossen',
    'approved' => 'Genehmigt',
    'booked' => 'Gebucht'
];

$projectStatusLabels = [
    'planning' => 'Planung',
    'active' => 'Aktiv',
    'on_hold' => 'Pausiert',
    'completed' => 'Abgeschlossen',
    'cancelled' => 'Abgebrochen'
];
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Auswertungen - CRM & ERP System</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <style>
        .filters-panel { background: #f8f9fa; padding: 20px; border-radius: 8px; margin-bottom: 20px; }
        .filters-panel h3 { margin-top: 0; border-bottom: 2px solid #007bff; padding-bottom: 10px; }
        .filter-row { display: flex; gap: 15px; margin-bottom: 15px; flex-wrap: wrap; }
        .filter-group { flex: 1; min-width: 180px; }
        .filter-group label { display: block; margin-bottom: 5px; font-weight: 500; font-size: 0.9em; }
        .filter-group input, .filter-group select { width: 100%; padding: 8px 12px; border: 1px solid #ddd; border-radius: 4px; }
        
        .report-type-selector { display: flex; gap: 10px; margin-bottom: 20px; flex-wrap: wrap; }
        .report-type-btn { 
            padding: 10px 20px; border: 2px solid #007bff; background: white; 
            color: #007bff; border-radius: 5px; cursor: pointer; text-decoration: none;
        }
        .report-type-btn:hover, .report-type-btn.active { background: #007bff; color: white; }
        
        .summary-cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 15px; margin-bottom: 20px; }
        .summary-card { background: white; padding: 20px; border-radius: 8px; box-shadow: 0 2px 4px rgba(0,0,0,0.1); text-align: center; }
        .summary-card h4 { margin: 0 0 10px 0; color: #666; font-size: 0.85em; text-transform: uppercase; }
        .summary-card .value { font-size: 1.8em; font-weight: bold; color: #333; }
        .summary-card.positive .value { color: #28a745; }
        .summary-card.negative .value { color: #dc3545; }
        .summary-card.info .value { color: #007bff; }
        
        .export-bar { background: #e9ecef; padding: 15px; border-radius: 8px; margin-bottom: 20px; display: flex; gap: 10px; align-items: center; }
        .export-bar span { font-weight: 500; margin-right: 10px; }
        
        .data-table { width: 100%; border-collapse: collapse; font-size: 0.9em; }
        .data-table th { background: #007bff; color: white; padding: 12px; text-align: left; }
        .data-table td { padding: 10px 12px; border-bottom: 1px solid #ddd; }
        .data-table tr:hover { background: #f8f9fa; }
        .data-table .number { text-align: right; }
        .data-table .status-badge { display: inline-block; padding: 3px 10px; border-radius: 12px; font-size: 0.8em; }
        .status-draft { background: #ffc107; color: #000; }
        .status-sent { background: #17a2b8; color: #fff; }
        .status-paid, .status-accepted, .status-approved, .status-booked { background: #28a745; color: #fff; }
        .status-rejected, .status-cancelled { background: #dc3545; color: #fff; }
        .status-overdue { background: #fd7e14; color: #fff; }
        
        .no-data { text-align: center; padding: 50px; color: #666; }
        
        .chart-container { background: white; padding: 20px; border-radius: 8px; margin-bottom: 20px; }
    </style>
</head>
<body>
    <?php include __DIR__ . '/../../templates/header.php'; ?>
    <?php include __DIR__ . '/../../templates/navigation.php'; ?>
    
    <main class="main-content">
        <div class="page-header">
            <h1>📊 Auswertungen</h1>
            <a href="../documents/tax_export.php" class="btn btn-primary">📦 Steuerberater-Export</a>
        </div>
        
        <!-- Report-Typ Auswahl -->
        <div class="report-type-selector">
            <a href="?report_type=sales" class="report-type-btn <?php echo $filters['report_type'] === 'sales' ? 'active' : ''; ?>">🛒 Verkauf</a>
            <a href="?report_type=revenue" class="report-type-btn <?php echo $filters['report_type'] === 'revenue' ? 'active' : ''; ?>">💶 Umsatz (Detail)</a>
            <a href="?report_type=expenses" class="report-type-btn <?php echo $filters['report_type'] === 'expenses' ? 'active' : ''; ?>">💸 Ausgaben</a>
            <a href="?report_type=income_expense" class="report-type-btn <?php echo $filters['report_type'] === 'income_expense' ? 'active' : ''; ?>">⚖️ Ausgaben vs. Einnahmen</a>
            <a href="?report_type=offers" class="report-type-btn <?php echo $filters['report_type'] === 'offers' ? 'active' : ''; ?>">📄 Angebote</a>
            <a href="?report_type=projects" class="report-type-btn <?php echo $filters['report_type'] === 'projects' ? 'active' : ''; ?>">📁 Projekte</a>
            <a href="?report_type=timesheet_overview" class="report-type-btn <?php echo $filters['report_type'] === 'timesheet_overview' ? 'active' : ''; ?>">📋 Übersicht Stundenzettel</a>
            <a href="?report_type=timesheet" class="report-type-btn <?php echo $filters['report_type'] === 'timesheet' ? 'active' : ''; ?>">⏱ Zeiterfassung (Detail)</a>
            <a href="?report_type=skonto" class="report-type-btn <?php echo $filters['report_type'] === 'skonto' ? 'active' : ''; ?>">✂️ Skonto</a>
        </div>
        
        <!-- Filter Panel -->
        <div class="filters-panel">
            <h3>🔍 Filter</h3>
            <form method="GET" action="">
                <input type="hidden" name="report_type" value="<?php echo $filters['report_type']; ?>">
                
                <div class="filter-row">
                    <div class="filter-group" style="flex: 0 0 150px;">
                        <label>Von</label>
                        <input type="date" name="date_from" value="<?php echo $filters['date_from']; ?>">
                    </div>
                    <div class="filter-group" style="flex: 0 0 150px;">
                        <label>Bis</label>
                        <input type="date" name="date_to" value="<?php echo $filters['date_to']; ?>">
                    </div>
                    
                    <?php if (in_array($filters['report_type'], ['revenue', 'sales', 'offers', 'projects'])): ?>
                    <div class="filter-group">
                        <label>Kunde</label>
                        <select name="customer_id">
                            <option value="">Alle Kunden</option>
                            <?php foreach ($customers as $c): ?>
                                <option value="<?php echo $c['id']; ?>" <?php echo $filters['customer_id'] == $c['id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($c['company_name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <?php endif; ?>

                    <?php if ($filters['report_type'] === 'skonto'): ?>
                    <div class="filter-group" style="flex: 0 0 140px;">
                        <label>Jahr</label>
                        <select name="year">
                            <?php for ($y = date('Y') + 1; $y >= 2020; $y--): ?>
                                <option value="<?php echo $y; ?>" <?php echo (string)$filters['year'] === (string)$y ? 'selected' : ''; ?>><?php echo $y; ?></option>
                            <?php endfor; ?>
                        </select>
                    </div>
                    <div class="filter-group" style="flex: 0 0 160px;">
                        <label>Monat</label>
                        <select name="month">
                            <?php
                            $months = [
                                '01' => 'Januar', '02' => 'Februar', '03' => 'März', '04' => 'April',
                                '05' => 'Mai', '06' => 'Juni', '07' => 'Juli', '08' => 'August',
                                '09' => 'September', '10' => 'Oktober', '11' => 'November', '12' => 'Dezember'
                            ];
                            foreach ($months as $mVal => $mLabel):
                            ?>
                                <option value="<?php echo $mVal; ?>" <?php echo str_pad((string)$filters['month'], 2, '0', STR_PAD_LEFT) === $mVal ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($mLabel); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="filter-group">
                        <label>Kunde</label>
                        <select name="customer_id">
                            <option value="">Alle Kunden</option>
                            <?php foreach ($customers as $c): ?>
                                <option value="<?php echo $c['id']; ?>" <?php echo $filters['customer_id'] == $c['id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($c['company_name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <?php endif; ?>
                    
                    <?php if (in_array($filters['report_type'], ['revenue', 'sales', 'expenses', 'timesheet', 'timesheet_overview', 'projects'])): ?>
                    <div class="filter-group">
                        <label>Projekt</label>
                        <select name="project_id">
                            <option value="">Alle Projekte</option>
                            <?php foreach ($projects as $p): ?>
                                <option value="<?php echo $p['id']; ?>" <?php echo $filters['project_id'] == $p['id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($p['project_number'] . ' - ' . $p['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <?php endif; ?>
                    
                    <?php if (in_array($filters['report_type'], ['revenue', 'sales'])): ?>
                    <div class="filter-group">
                        <label>Rechnungsstatus</label>
                        <select name="status">
                            <option value="">Alle Status</option>
                            <option value="draft" <?php echo $filters['status'] === 'draft' ? 'selected' : ''; ?>>Entwurf</option>
                            <option value="sent" <?php echo $filters['status'] === 'sent' ? 'selected' : ''; ?>>Versendet</option>
                            <option value="paid" <?php echo $filters['status'] === 'paid' ? 'selected' : ''; ?>>Bezahlt</option>
                            <option value="partially_paid" <?php echo $filters['status'] === 'partially_paid' ? 'selected' : ''; ?>>Teilweise bezahlt</option>
                            <option value="overdue" <?php echo $filters['status'] === 'overdue' ? 'selected' : ''; ?>>Überfällig</option>
                        </select>
                    </div>
                    <div class="filter-group">
                        <label>MwSt.-Satz</label>
                        <select name="tax_rate">
                            <option value="">Alle Sätze</option>
                            <?php foreach ($taxRates as $tr): ?>
                                <option value="<?php echo $tr['tax_rate']; ?>" <?php echo $filters['tax_rate'] === (string)$tr['tax_rate'] ? 'selected' : ''; ?>>
                                    <?php echo $tr['tax_rate']; ?>%
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <?php endif; ?>
                    
                    <?php if ($filters['report_type'] === 'expenses'): ?>
                    <div class="filter-group">
                        <label>Kategorie</label>
                        <select name="category">
                            <option value="">Alle Kategorien</option>
                            <?php foreach ($categories as $cat): ?>
                                <option value="<?php echo htmlspecialchars($cat['category']); ?>" <?php echo $filters['category'] === $cat['category'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($cat['category']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="filter-group">
                        <label>Status</label>
                        <select name="status">
                            <option value="">Alle Status</option>
                            <option value="draft" <?php echo $filters['status'] === 'draft' ? 'selected' : ''; ?>>Entwurf</option>
                            <option value="approved" <?php echo $filters['status'] === 'approved' ? 'selected' : ''; ?>>Genehmigt</option>
                            <option value="booked" <?php echo $filters['status'] === 'booked' ? 'selected' : ''; ?>>Gebucht</option>
                        </select>
                    </div>
                    <?php endif; ?>
                    
                    <?php if ($filters['report_type'] === 'offers'): ?>
                    <div class="filter-group">
                        <label>Angebotsstatus</label>
                        <select name="status">
                            <option value="">Alle Status</option>
                            <option value="draft" <?php echo $filters['status'] === 'draft' ? 'selected' : ''; ?>>Entwurf</option>
                            <option value="sent" <?php echo $filters['status'] === 'sent' ? 'selected' : ''; ?>>Versendet</option>
                            <option value="accepted" <?php echo $filters['status'] === 'accepted' ? 'selected' : ''; ?>>Angenommen</option>
                            <option value="rejected" <?php echo $filters['status'] === 'rejected' ? 'selected' : ''; ?>>Abgelehnt</option>
                        </select>
                    </div>
                    <?php endif; ?>
                    
                    <?php if (in_array($filters['report_type'], ['timesheet', 'timesheet_overview'])): ?>
                    <div class="filter-group">
                        <label>Mitarbeiter</label>
                        <select name="user_id">
                            <option value="">Alle Mitarbeiter</option>
                            <?php foreach ($users as $u): ?>
                                <option value="<?php echo $u['id']; ?>" <?php echo $filters['user_id'] == $u['id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($u['first_name'] . ' ' . $u['last_name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <?php endif; ?>
                </div>
                
                <div class="filter-row">
                    <button type="submit" class="btn btn-primary">🔍 Filter anwenden</button>
                    <a href="?report_type=<?php echo $filters['report_type']; ?>" class="btn btn-secondary">Zurücksetzen</a>
                </div>
            </form>
        </div>
        
        <!-- Summary Cards -->
        <?php if (!empty($summary) || !empty($reportData)): ?>
        <div class="summary-cards">
            <?php if (in_array($filters['report_type'], ['revenue', 'sales'])): ?>
                <div class="summary-card">
                    <h4>Anzahl Rechnungen</h4>
                    <div class="value"><?php echo number_format($summary['count'] ?? 0, 0, ',', '.'); ?></div>
                </div>
                <div class="summary-card">
                    <h4>Netto-Umsatz</h4>
                    <div class="value"><?php echo number_format($summary['net_total'] ?? 0, 2, ',', '.'); ?> €</div>
                </div>
                <div class="summary-card">
                    <h4>MwSt.</h4>
                    <div class="value"><?php echo number_format($summary['tax_total'] ?? 0, 2, ',', '.'); ?> €</div>
                </div>
                <div class="summary-card info">
                    <h4>Brutto-Umsatz</h4>
                    <div class="value"><?php echo number_format($summary['gross_total'] ?? 0, 2, ',', '.'); ?> €</div>
                </div>
                <div class="summary-card positive">
                    <h4>Bereits bezahlt</h4>
                    <div class="value"><?php echo number_format($summary['paid_total'] ?? 0, 2, ',', '.'); ?> €</div>
                </div>
                <div class="summary-card negative">
                    <h4>Noch offen</h4>
                    <div class="value"><?php echo number_format($summary['open_total'] ?? 0, 2, ',', '.'); ?> €</div>
                </div>
            <?php elseif ($filters['report_type'] === 'income_expense'): ?>
                <div class="summary-card positive">
                    <h4>Einnahmen (Zahlungseingänge)</h4>
                    <div class="value"><?php echo number_format($summary['income_total'] ?? 0, 2, ',', '.'); ?> €</div>
                </div>
                <div class="summary-card negative">
                    <h4>Ausgaben (genehmigt/gebucht)</h4>
                    <div class="value"><?php echo number_format($summary['expense_total'] ?? 0, 2, ',', '.'); ?> €</div>
                </div>
                <div class="summary-card <?php echo ($summary['balance'] ?? 0) >= 0 ? 'positive' : 'negative'; ?>">
                    <h4>Saldo</h4>
                    <div class="value"><?php echo number_format($summary['balance'] ?? 0, 2, ',', '.'); ?> €</div>
                </div>
                <div class="summary-card info" style="grid-column: 1 / -1;">
                    <h4>Hinweis</h4>
                    <div class="value" style="font-size:0.95rem;">Einnahmen = Summe Zahlungen im Zeitraum. Ausgaben = Summe brutto (Status genehmigt oder gebucht).</div>
                </div>
            <?php elseif ($filters['report_type'] === 'expenses'): ?>
                <div class="summary-card">
                    <h4>Anzahl Ausgaben</h4>
                    <div class="value"><?php echo number_format($summary['count'] ?? 0, 0, ',', '.'); ?></div>
                </div>
                <div class="summary-card">
                    <h4>Netto</h4>
                    <div class="value"><?php echo number_format($summary['net_total'] ?? 0, 2, ',', '.'); ?> €</div>
                </div>
                <div class="summary-card">
                    <h4>MwSt.</h4>
                    <div class="value"><?php echo number_format($summary['tax_total'] ?? 0, 2, ',', '.'); ?> €</div>
                </div>
                <div class="summary-card negative">
                    <h4>Gesamt</h4>
                    <div class="value"><?php echo number_format($summary['gross_total'] ?? 0, 2, ',', '.'); ?> €</div>
                </div>
            <?php elseif ($filters['report_type'] === 'offers'): ?>
                <div class="summary-card">
                    <h4>Anzahl Angebote</h4>
                    <div class="value"><?php echo number_format($summary['count'] ?? 0, 0, ',', '.'); ?></div>
                </div>
                <div class="summary-card positive">
                    <h4>Angenommen</h4>
                    <div class="value"><?php echo number_format($summary['accepted_total'] ?? 0, 2, ',', '.'); ?> €</div>
                </div>
                <div class="summary-card negative">
                    <h4>Abgelehnt</h4>
                    <div class="value"><?php echo number_format($summary['rejected_total'] ?? 0, 2, ',', '.'); ?> €</div>
                </div>
                <div class="summary-card info">
                    <h4>Gesamtvolumen</h4>
                    <div class="value"><?php echo number_format($summary['total'] ?? 0, 2, ',', '.'); ?> €</div>
                </div>
            <?php elseif (in_array($filters['report_type'], ['timesheet', 'timesheet_overview'])): ?>
                <div class="summary-card">
                    <h4><?php echo $filters['report_type'] === 'timesheet_overview' ? 'Aggregat-Zeilen' : 'Zeiteinträge'; ?></h4>
                    <div class="value"><?php echo number_format($summary['count'] ?? 0, 0, ',', '.'); ?></div>
                </div>
                <div class="summary-card info">
                    <h4>Gesamtstunden</h4>
                    <div class="value"><?php echo number_format($summary['total_hours'] ?? 0, 2, ',', '.'); ?> h</div>
                </div>
                <div class="summary-card positive">
                    <h4>Wert</h4>
                    <div class="value"><?php echo number_format($summary['total_value'] ?? 0, 2, ',', '.'); ?> €</div>
                </div>
            <?php elseif ($filters['report_type'] === 'skonto'): ?>
                <div class="summary-card">
                    <h4>Anzahl Rechnungen mit Skonto</h4>
                    <div class="value"><?php echo number_format($summary['count'] ?? 0, 0, ',', '.'); ?></div>
                </div>
                <div class="summary-card">
                    <h4>Rechnungsvolumen</h4>
                    <div class="value"><?php echo number_format($summary['total_invoice_amount'] ?? 0, 2, ',', '.'); ?> €</div>
                </div>
                <div class="summary-card negative">
                    <h4>Gesamt Skonto</h4>
                    <div class="value"><?php echo number_format($summary['total_skonto'] ?? 0, 2, ',', '.'); ?> €</div>
                </div>
                <div class="summary-card positive">
                    <h4>Zahlungseingang (mit Skonto)</h4>
                    <div class="value"><?php echo number_format($summary['total_paid_with_skonto'] ?? 0, 2, ',', '.'); ?> €</div>
                </div>
                <div class="summary-card info">
                    <h4>Ø Skonto-Satz</h4>
                    <div class="value"><?php echo number_format($summary['avg_skonto_percent'] ?? 0, 2, ',', '.'); ?> %</div>
                </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>
        
        <!-- Export Bar -->
        <?php if (!empty($reportData)): ?>
        <div class="export-bar">
            <span>📥 Exportieren:</span>
            <a href="?<?php echo http_build_query(array_merge($filters, ['export' => 'pdf'])); ?>" class="btn btn-danger">PDF</a>
            <a href="?<?php echo http_build_query(array_merge($filters, ['export' => 'excel'])); ?>" class="btn btn-success">Excel</a>
            <a href="?<?php echo http_build_query(array_merge($filters, ['export' => 'csv'])); ?>" class="btn btn-secondary">CSV</a>
        </div>
        <?php endif; ?>
        
        <!-- Daten-Tabelle -->
        <?php if (empty($reportData)): ?>
            <div class="no-data">
                <h3>Keine Daten gefunden</h3>
                <p>Bitte passen Sie die Filter an oder wählen Sie einen anderen Zeitraum.</p>
            </div>
        <?php else: ?>
            <table class="data-table">
                <thead>
                    <tr>
                        <?php if (in_array($filters['report_type'], ['revenue', 'sales'])): ?>
                            <th>Rechnung</th>
                            <th>Datum</th>
                            <th>Kunde</th>
                            <th>Projekt</th>
                            <th class="number">Netto</th>
                            <th class="number">MwSt.</th>
                            <th class="number">Brutto</th>
                            <th>Status</th>
                        <?php elseif ($filters['report_type'] === 'expenses'): ?>
                            <th>Nummer</th>
                            <th>Datum</th>
                            <th>Kategorie</th>
                            <th>Beschreibung</th>
                            <th>Lieferant</th>
                            <th class="number">Betrag</th>
                            <th>Status</th>
                        <?php elseif ($filters['report_type'] === 'offers'): ?>
                            <th>Angebot</th>
                            <th>Datum</th>
                            <th>Kunde</th>
                            <th class="number">Betrag</th>
                            <th>Status</th>
                        <?php elseif ($filters['report_type'] === 'projects'): ?>
                            <th>Projekt</th>
                            <th>Kunde</th>
                            <th>Status</th>
                            <th class="number">Budget</th>
                            <th class="number">Kosten</th>
                            <th class="number">Verbleibend</th>
                            <th class="number">Stunden</th>
                        <?php elseif ($filters['report_type'] === 'income_expense'): ?>
                            <th>Monat</th>
                            <th class="number">Einnahmen</th>
                            <th class="number">Ausgaben</th>
                            <th class="number">Saldo</th>
                        <?php elseif ($filters['report_type'] === 'timesheet_overview'): ?>
                            <th>Kalenderwoche</th>
                            <th>Mitarbeiter</th>
                            <th class="number">Stunden</th>
                            <th class="number">Wert</th>
                        <?php elseif ($filters['report_type'] === 'timesheet'): ?>
                            <th>Datum</th>
                            <th>Mitarbeiter</th>
                            <th>Projekt</th>
                            <th>Beschreibung</th>
                            <th class="number">Stunden</th>
                            <th class="number">Satz</th>
                            <th class="number">Wert</th>
                        <?php elseif ($filters['report_type'] === 'skonto'): ?>
                            <th>Skonto-Datum</th>
                            <th>Rechnung</th>
                            <th>Kunde</th>
                            <th class="number">Rechnungsbetrag</th>
                            <th class="number">Skonto %</th>
                            <th class="number">Skonto-Betrag</th>
                            <th class="number">Zahlungseingang</th>
                        <?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($reportData as $row): ?>
                        <tr>
                            <?php if (in_array($filters['report_type'], ['revenue', 'sales'])): ?>
                                <td><?php echo htmlspecialchars($row['invoice_number']); ?></td>
                                <td><?php echo date('d.m.Y', strtotime($row['invoice_date'])); ?></td>
                                <td><?php echo htmlspecialchars($row['company_name'] ?? '-'); ?></td>
                                <td><?php echo htmlspecialchars($row['project_name'] ?? '-'); ?></td>
                                <td class="number"><?php echo number_format($row['subtotal'], 2, ',', '.'); ?> €</td>
                                <td class="number"><?php echo number_format($row['tax_amount'], 2, ',', '.'); ?> €</td>
                                <td class="number"><?php echo number_format($row['total_amount'], 2, ',', '.'); ?> €</td>
                                <td><span class="status-badge status-<?php echo $row['status']; ?>"><?php echo $statusLabels[$row['status']] ?? $row['status']; ?></span></td>
                            <?php elseif ($filters['report_type'] === 'income_expense'): ?>
                                <td><?php echo htmlspecialchars($row['period_label'] ?? $row['period_key']); ?></td>
                                <td class="number"><?php echo number_format($row['income_total'], 2, ',', '.'); ?> €</td>
                                <td class="number"><?php echo number_format($row['expense_total'], 2, ',', '.'); ?> €</td>
                                <td class="number" style="color: <?php echo $row['balance'] >= 0 ? '#28a745' : '#dc3545'; ?>"><?php echo number_format($row['balance'], 2, ',', '.'); ?> €</td>
                            <?php elseif ($filters['report_type'] === 'timesheet_overview'): ?>
                                <td><?php echo htmlspecialchars($row['week_label'] ?? ''); ?></td>
                                <td><?php echo htmlspecialchars(trim(($row['first_name'] ?? '') . ' ' . ($row['last_name'] ?? ''))); ?></td>
                                <td class="number"><?php echo number_format($row['hours'] ?? 0, 2, ',', '.'); ?> h</td>
                                <td class="number"><?php echo number_format($row['total_value'] ?? 0, 2, ',', '.'); ?> €</td>
                            <?php elseif ($filters['report_type'] === 'expenses'): ?>
                                <td><?php echo htmlspecialchars($row['expense_number']); ?></td>
                                <td><?php echo date('d.m.Y', strtotime($row['expense_date'])); ?></td>
                                <td><?php echo htmlspecialchars($row['category']); ?></td>
                                <td><?php echo htmlspecialchars($row['description']); ?></td>
                                <td><?php echo htmlspecialchars($row['supplier_name'] ?? '-'); ?></td>
                                <td class="number"><?php echo number_format($row['total_amount'], 2, ',', '.'); ?> €</td>
                                <td><span class="status-badge status-<?php echo $row['status']; ?>"><?php echo $statusLabels[$row['status']] ?? $row['status']; ?></span></td>
                            <?php elseif ($filters['report_type'] === 'offers'): ?>
                                <td><?php echo htmlspecialchars($row['offer_number']); ?></td>
                                <td><?php echo date('d.m.Y', strtotime($row['created_at'])); ?></td>
                                <td><?php echo htmlspecialchars($row['company_name'] ?? '-'); ?></td>
                                <td class="number"><?php echo number_format($row['total_amount'], 2, ',', '.'); ?> €</td>
                                <td><span class="status-badge status-<?php echo $row['status']; ?>"><?php echo $statusLabels[$row['status']] ?? $row['status']; ?></span></td>
                            <?php elseif ($filters['report_type'] === 'projects'): ?>
                                <td><?php echo htmlspecialchars($row['project_number'] . ' - ' . $row['name']); ?></td>
                                <td><?php echo htmlspecialchars($row['company_name'] ?? '-'); ?></td>
                                <td><span class="status-badge status-<?php echo $row['status']; ?>"><?php echo $projectStatusLabels[$row['status']] ?? $row['status']; ?></span></td>
                                <td class="number"><?php echo number_format($row['budget'], 2, ',', '.'); ?> €</td>
                                <td class="number"><?php echo number_format($row['actual_cost'], 2, ',', '.'); ?> €</td>
                                <td class="number" style="color: <?php echo ($row['budget'] - $row['actual_cost']) >= 0 ? '#28a745' : '#dc3545'; ?>"><?php echo number_format($row['budget'] - $row['actual_cost'], 2, ',', '.'); ?> €</td>
                                <td class="number"><?php echo number_format($row['total_hours'] ?? 0, 2, ',', '.'); ?> h</td>
                            <?php elseif ($filters['report_type'] === 'timesheet'): ?>
                                <td><?php echo date('d.m.Y H:i', strtotime($row['start_time'])); ?></td>
                                <td><?php echo htmlspecialchars($row['first_name'] . ' ' . $row['last_name']); ?></td>
                                <td><?php echo htmlspecialchars($row['project_name'] ?? '-'); ?></td>
                                <td><?php echo htmlspecialchars($row['description'] ?? '-'); ?></td>
                                <td class="number"><?php echo number_format(($row['duration_minutes'] ?? 0) / 60, 2, ',', '.'); ?> h</td>
                                <td class="number"><?php echo number_format($row['hourly_rate'], 2, ',', '.'); ?> €</td>
                                <td class="number"><?php echo number_format((($row['duration_minutes'] ?? 0) / 60) * $row['hourly_rate'], 2, ',', '.'); ?> €</td>
                            <?php elseif ($filters['report_type'] === 'skonto'): ?>
                                <td><?php echo date('d.m.Y', strtotime($row['skonto_payment_date'])); ?></td>
                                <td><?php echo htmlspecialchars($row['invoice_number']); ?></td>
                                <td><?php echo htmlspecialchars($row['company_name'] ?? '-'); ?></td>
                                <td class="number"><?php echo number_format($row['invoice_total'], 2, ',', '.'); ?> €</td>
                                <td class="number"><?php echo number_format($row['skonto_percent'], 2, ',', '.'); ?> %</td>
                                <td class="number" style="color: #dc3545;">- <?php echo number_format($row['skonto_amount'], 2, ',', '.'); ?> €</td>
                                <td class="number"><?php echo number_format($row['skonto_paid_amount'], 2, ',', '.'); ?> €</td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </main>
    
    <?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
