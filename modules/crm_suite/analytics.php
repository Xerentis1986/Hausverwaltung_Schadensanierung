<?php
declare(strict_types=1);

require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/crm_suite.class.php';
require_once __DIR__ . '/../website/website_analytics.class.php';

initDatabase();
Auth::requireLogin();

$isMaster = Auth::isMasterUser();
$resetMessage = '';
$resetError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'reset_website_analytics') {
    if (!$isMaster) {
        http_response_code(403);
        $resetError = 'Keine Berechtigung für diese Aktion.';
    } elseif (empty($_POST['confirm_reset'])) {
        $resetError = 'Bitte die Zurücksetzung bestätigen.';
    } else {
        $deleted = WebsiteAnalytics::resetAll();
        header('Location: analytics.php?reset_success=' . (int) $deleted);
        exit;
    }
}

if (!empty($_GET['reset_success'])) {
    $resetMessage = 'Website-Events zurückgesetzt (' . (int) $_GET['reset_success'] . ' Einträge gelöscht).';
}

$stats = CrmSuite::getFunnelStats();
$pipeline = CrmSuite::getPipelineBoard();
$stageTotals = [];
foreach ($pipeline as $slug => $cards) {
    $stageTotals[$slug] = count($cards);
}
$stages = CrmSuite::getPipelineStages();
$websiteEvents = (int) ($stats['website_events_30d'] ?? 0);
$hasActiveLeads = (int) ($stats['leads_open'] ?? 0) > 0;
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <title>CRM Analytics</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <style>
        .analytics-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(180px, 1fr)); gap: 1rem; margin-bottom: 1.5rem; }
        .analytics-card { background: #fff; border: 1px solid #e2e8f0; border-radius: 8px; padding: 1rem; text-align: center; }
        .analytics-card strong { display: block; font-size: 1.8rem; color: #1d4ed8; }
        .analytics-card.is-empty strong { color: #94a3b8; }
        .master-reset-panel { margin-top: 1.5rem; padding: 1rem; border: 1px dashed #cbd5e1; border-radius: 8px; background: #f8fafc; }
    </style>
</head>
<body>
<?php include __DIR__ . '/../../templates/header.php'; ?>
<?php include __DIR__ . '/../../templates/navigation.php'; ?>
<main class="main-content">
    <div class="page-header">
        <h1>CRM Analytics &amp; Funnel</h1>
        <a href="index.php" class="btn btn-secondary">← CRM Suite</a>
    </div>

    <?php if ($resetMessage): ?><div class="alert alert-success"><?php echo htmlspecialchars($resetMessage); ?></div><?php endif; ?>
    <?php if ($resetError): ?><div class="alert alert-error"><?php echo htmlspecialchars($resetError); ?></div><?php endif; ?>

    <div class="analytics-grid">
        <div class="analytics-card<?php echo $hasActiveLeads ? '' : ' is-empty'; ?>"><span>Offene Leads</span><strong><?php echo (int) ($stats['leads_open'] ?? 0); ?></strong></div>
        <div class="analytics-card<?php echo $hasActiveLeads ? '' : ' is-empty'; ?>"><span>Mit Angebot</span><strong><?php echo (int) ($stats['with_offer'] ?? 0); ?></strong></div>
        <div class="analytics-card<?php echo $hasActiveLeads ? '' : ' is-empty'; ?>"><span>Mit Auftrag</span><strong><?php echo (int) ($stats['with_order'] ?? 0); ?></strong></div>
        <div class="analytics-card<?php echo $hasActiveLeads ? '' : ' is-empty'; ?>"><span>Konversion Angebot</span><strong><?php echo CrmSuite::formatFunnelPercent(isset($stats['conversion_offer']) && $stats['conversion_offer'] !== null ? (float) $stats['conversion_offer'] : null); ?></strong></div>
        <div class="analytics-card<?php echo $hasActiveLeads ? '' : ' is-empty'; ?>"><span>Konversion Auftrag</span><strong><?php echo CrmSuite::formatFunnelPercent(isset($stats['conversion_order']) && $stats['conversion_order'] !== null ? (float) $stats['conversion_order'] : null); ?></strong></div>
        <div class="analytics-card<?php echo $websiteEvents > 0 ? '' : ' is-empty'; ?>"><span>Website-Events (30 T.)</span><strong><?php echo $websiteEvents; ?></strong></div>
    </div>

    <div class="detail-card">
        <h3>Pipeline-Verteilung</h3>
        <table class="data-table">
            <thead><tr><th>Stufe</th><th>Leads</th><th>Gewinnwahrscheinlichkeit</th></tr></thead>
            <tbody>
            <?php foreach ($stages as $stage): ?>
                <?php
                $slug = (string) $stage['slug'];
                $leadCount = (int) ($stageTotals[$slug] ?? 0);
                ?>
                <tr>
                    <td><?php echo htmlspecialchars((string) $stage['title']); ?></td>
                    <td><?php echo $leadCount; ?></td>
                    <td><?php echo $leadCount > 0 ? (int) ($stage['win_probability'] ?? 0) . '%' : '—'; ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <p style="margin-top:1rem;"><a href="pipeline.php" class="btn btn-primary">Pipeline öffnen</a></p>
    </div>

    <?php if ($isMaster): ?>
    <div class="master-reset-panel">
        <h3 style="margin-top:0;">Website-Events zurücksetzen</h3>
        <p class="hint">Löscht alle Einträge in der Tabelle <code>website_analytics</code>.</p>
        <form method="post" onsubmit="return confirm('Alle Website-Events unwiderruflich löschen?');">
            <input type="hidden" name="action" value="reset_website_analytics">
            <input type="hidden" name="confirm_reset" value="1">
            <button type="submit" class="btn btn-danger">Website-Events zurücksetzen</button>
        </form>
    </div>
    <?php endif; ?>
</main>
<?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
