<?php
declare(strict_types=1);

require __DIR__ . '/includes/aussendienst_pro_bootstrap.php';
aussendienst_pro_bootstrap();

$id = (int) ($_GET['id'] ?? 0);
$job = AussendienstProService::getJob($id);
if (!$job) {
    http_response_code(404);
    echo 'Protokoll nicht gefunden.';
    exit;
}

if (empty($job['report_html']) || !empty($_GET['rebuild'])) {
    AussendienstProService::buildAndStoreReport($id);
    $job = AussendienstProService::getJob($id);
}

$html = (string) ($job['report_html'] ?? AussendienstProService::renderReportHtml($job));
$pageTitle = 'Protokoll ' . (string) ($job['job_number'] ?? '#' . $id);
?>
<!doctype html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title><?= htmlspecialchars($pageTitle) ?> – Lutrax CRM</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <link rel="stylesheet" href="assets/aussendienst_pro.css">
</head>
<body class="aussendienst-pro-module">
<main class="main-content" style="max-width:960px;margin:0 auto;">
    <div class="page-header no-print" style="display:flex;justify-content:space-between;align-items:center;gap:1rem;flex-wrap:wrap;">
        <h1><?= htmlspecialchars($pageTitle) ?></h1>
        <div>
            <button class="btn btn-primary" type="button" onclick="window.print()">Drucken / PDF</button>
            <a class="btn btn-secondary" href="report.php?id=<?= $id ?>&amp;rebuild=1">Neu erzeugen</a>
            <a class="btn btn-secondary" href="index.php?action=view&amp;id=<?= $id ?>">Zurück zum Einsatz</a>
        </div>
    </div>
    <div class="adp-report-print">
        <?= $html ?>
    </div>
</main>
</body>
</html>
