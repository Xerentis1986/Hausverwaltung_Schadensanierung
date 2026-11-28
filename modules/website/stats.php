<?php
require_once __DIR__ . '/cms_auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/website_analytics.class.php';

initDatabase();
cms_require_access();

$days = isset($_GET['days']) ? (int) $_GET['days'] : 30;
$stats = WebsiteAnalytics::getDashboardStats($days);
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <title>Website-Statistik</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <style>
        .stat-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 1rem; margin-bottom: 1.5rem; }
        .stat-card { padding: 1rem 1.25rem; border: 1px solid #ddd; border-radius: 8px; background: #fff; }
        .stat-card strong { display: block; font-size: 1.75rem; color: #1994aa; }
    </style>
</head>
<body>
<?php include __DIR__ . '/../../templates/header.php'; ?>
<?php include __DIR__ . '/../../templates/navigation.php'; ?>
<main class="main-content">
    <div class="page-header">
        <h1>Website-Statistik</h1>
        <a href="index.php" class="btn btn-secondary">← CMS</a>
    </div>

    <form method="get" class="filter-bar" style="margin-bottom:1rem;">
        <label>Zeitraum</label>
        <select name="days" onchange="this.form.submit()">
            <?php foreach ([7, 30, 90, 365] as $d): ?>
                <option value="<?php echo $d; ?>" <?php echo $days === $d ? 'selected' : ''; ?>><?php echo $d; ?> Tage</option>
            <?php endforeach; ?>
        </select>
    </form>

    <div class="stat-grid">
        <div class="stat-card"><span>Seitenaufrufe</span><strong><?php echo (int) ($stats['page_views'] ?? 0); ?></strong></div>
        <div class="stat-card"><span>Formular-Absendungen</span><strong><?php echo (int) ($stats['form_submits'] ?? 0); ?></strong></div>
        <div class="stat-card"><span>Konfigurator-Anfragen</span><strong><?php echo (int) ($stats['quote_submits'] ?? 0); ?></strong></div>
        <div class="stat-card"><span>Offene Leads</span><strong><?php echo (int) ($stats['open_leads'] ?? 0); ?></strong></div>
        <div class="stat-card"><span>Conversion (Form/Views)</span><strong><?php echo htmlspecialchars((string) ($stats['conversion_rate'] ?? 0)); ?>%</strong></div>
    </div>

    <h2>Top-Seiten</h2>
    <table class="data-table">
        <thead><tr><th>Slug</th><th>Aufrufe</th></tr></thead>
        <tbody>
        <?php foreach ($stats['top_pages'] ?? [] as $row): ?>
            <tr>
                <td><code><?php echo htmlspecialchars((string) ($row['page_slug'] ?? '')); ?></code></td>
                <td><?php echo (int) ($row['views'] ?? 0); ?></td>
            </tr>
        <?php endforeach; ?>
        <?php if (empty($stats['top_pages'])): ?>
            <tr><td colspan="2" class="text-muted">Noch keine Daten (DB-Update 2.29.0 und Cookie-Statistik im Poolshop).</td></tr>
        <?php endif; ?>
        </tbody>
    </table>

    <?php if (!empty($stats['daily'])): ?>
        <h2 style="margin-top:2rem;">Tagesverlauf</h2>
        <table class="data-table">
            <thead><tr><th>Datum</th><th>Aufrufe</th></tr></thead>
            <tbody>
            <?php foreach ($stats['daily'] as $row): ?>
                <tr>
                    <td><?php echo htmlspecialchars((string) ($row['d'] ?? '')); ?></td>
                    <td><?php echo (int) ($row['views'] ?? 0); ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</main>
<?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
