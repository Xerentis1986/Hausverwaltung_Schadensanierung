<?php
/**
 * Nachkalkulation (Übersicht) – Ist-Kosten vs. Einnahmen pro Projekt
 */
ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../../includes/list_sort.php';
require_once __DIR__ . '/../projects/project.class.php';
require_once __DIR__ . '/../settings/settings.class.php';

try {
    initDatabase();
} catch (Exception $e) {
    die('<h2>Datenbank-Fehler</h2><p>' . htmlspecialchars($e->getMessage()) . '</p>');
}

Auth::requireLogin();

$statusFilter = $_GET['status'] ?? 'active';
$sort = list_sort_from_request([
    'project' => 'p.project_number',
    'customer' => "COALESCE(NULLIF(TRIM(c.company_name), ''), CONCAT(IFNULL(c.last_name,''), ', ', IFNULL(c.first_name,'')))",
    'revenue' => 'revenue',
    'material' => 'material',
    'labor' => 'labor',
    'expenses' => 'expenses',
    'cost' => 'cost',
    'result' => 'result',
], 'project', 'desc');
$sortParams = list_sort_query_params(['status' => $statusFilter], $sort);
$sqlSortMap = [
    'project' => 'p.project_number',
    'customer' => "COALESCE(NULLIF(TRIM(c.company_name), ''), CONCAT(IFNULL(c.last_name,''), ', ', IFNULL(c.first_name,'')))",
];
$sqlOrder = isset($sqlSortMap[$sort['key']])
    ? $sqlSortMap[$sort['key']] . ' ' . $sort['dir']
    : 'p.project_number DESC';

$sql = "SELECT p.id, p.project_number, p.name, p.status, p.budget,
        c.company_name, c.first_name, c.last_name
        FROM projects p
        JOIN customers c ON p.customer_id = c.id
        WHERE 1=1";
$params = [];
if ($statusFilter !== 'all') {
    $sql .= " AND p.status = ?";
    $params[] = $statusFilter;
}
$sql .= " ORDER BY {$sqlOrder}";

$projects = db()->fetchAll($sql, $params);

$rows = [];
$sumRev = 0;
$sumCost = 0;
foreach ($projects as $p) {
    $calc = Project::calculateCosts((int) $p['id']);
    $sumRev += $calc['revenue'];
    $sumCost += $calc['total'];
    $rows[] = [
        'project' => $p,
        'calc' => $calc,
        'revenue' => (float)$calc['revenue'],
        'material' => (float)($calc['material'] ?? 0),
        'labor' => (float)($calc['time_costs'] ?? 0),
        'expenses' => (float)($calc['expenses'] ?? 0),
        'cost' => (float)$calc['total'],
        'result' => (float)($calc['result'] ?? ((float)$calc['revenue'] - (float)$calc['total'])),
    ];
}
$phpSortKeys = ['revenue', 'material', 'labor', 'expenses', 'cost', 'result'];
if (in_array($sort['key'], $phpSortKeys, true)) {
    $dirMul = strtoupper($sort['dir']) === 'ASC' ? 1 : -1;
    $key = $sort['key'];
    usort($rows, static function ($a, $b) use ($key, $dirMul) {
        return ($a[$key] <=> $b[$key]) * $dirMul;
    });
}

$labHourRate = floatval(Settings::get('controlling_default_hour_rate', '55'));
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Nachkalkulation - CRM & ERP</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <style>
        .kpi-row { display: flex; gap: 16px; flex-wrap: wrap; margin-bottom: 20px; }
        .kpi { background: #f8f9fa; padding: 16px 20px; border-radius: 8px; min-width: 160px; }
        .kpi strong { display: block; font-size: 1.4rem; }
        .pos { color: #198754; }
        .neg { color: #dc3545; }
    </style>
</head>
<body>
    <?php include __DIR__ . '/../../templates/header.php'; ?>
    <?php include __DIR__ . '/../../templates/navigation.php'; ?>

    <main class="main-content">
        <div class="page-header">
            <h1>Nachkalkulation</h1>
            <p class="hint">Material = Bestellungen (ohne Entwurf/Storno), Einnahmen = Summe Zahlungseingänge (paid_amount) je Projekt, Kosten = Material + abrechenbare Zeiten + genehmigte Ausgaben.</p>
        </div>

        <form method="get" class="filter-bar" style="margin-bottom:16px;">
            <?php echo list_sort_hidden_inputs($sort); ?>
            <label>Projektstatus</label>
            <select name="status" onchange="this.form.submit()">
                <option value="active" <?php echo $statusFilter === 'active' ? 'selected' : ''; ?>>Aktiv</option>
                <option value="planning" <?php echo $statusFilter === 'planning' ? 'selected' : ''; ?>>Planung</option>
                <option value="completed" <?php echo $statusFilter === 'completed' ? 'selected' : ''; ?>>Abgeschlossen</option>
                <option value="all" <?php echo $statusFilter === 'all' ? 'selected' : ''; ?>>Alle</option>
            </select>
        </form>

        <div class="kpi-row">
            <div class="kpi"><small>Einnahmen (Σ)</small><strong class="pos"><?php echo number_format($sumRev, 2, ',', '.'); ?> €</strong></div>
            <div class="kpi"><small>Ist-Kosten (Σ)</small><strong><?php echo number_format($sumCost, 2, ',', '.'); ?> €</strong></div>
            <div class="kpi"><small>Deckungsbeitrag (Σ)</small><strong class="<?php echo ($sumRev - $sumCost) >= 0 ? 'pos' : 'neg'; ?>"><?php echo number_format($sumRev - $sumCost, 2, ',', '.'); ?> €</strong></div>
            <div class="kpi"><small>Referenz-Stundensatz (Hinweis)</small><strong><?php echo number_format($labHourRate, 2, ',', '.'); ?> €/h</strong> <small class="hint">(Einstellung controlling_default_hour_rate)</small></div>
        </div>

        <div class="data-table-container">
            <table class="data-table" data-server-sort="1">
                <thead>
                    <tr>
                        <?php echo list_sort_th('Projekt', 'project', $sort, $sortParams); ?>
                        <?php echo list_sort_th('Kunde', 'customer', $sort, $sortParams); ?>
                        <?php echo str_replace('<th class="sortable-th', '<th class="number sortable-th', list_sort_th('Einnahmen', 'revenue', $sort, $sortParams)); ?>
                        <?php echo str_replace('<th class="sortable-th', '<th class="number sortable-th', list_sort_th('Material', 'material', $sort, $sortParams)); ?>
                        <?php echo str_replace('<th class="sortable-th', '<th class="number sortable-th', list_sort_th('Personal (Zeit)', 'labor', $sort, $sortParams)); ?>
                        <?php echo str_replace('<th class="sortable-th', '<th class="number sortable-th', list_sort_th('Ausgaben', 'expenses', $sort, $sortParams)); ?>
                        <?php echo str_replace('<th class="sortable-th', '<th class="number sortable-th', list_sort_th('Σ Kosten', 'cost', $sort, $sortParams)); ?>
                        <?php echo str_replace('<th class="sortable-th', '<th class="number sortable-th', list_sort_th('Ergebnis', 'result', $sort, $sortParams)); ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $r):
                        $p = $r['project'];
                        $c = $r['calc'];
                        $cust = $p['company_name'] ?: trim(($p['first_name'] ?? '') . ' ' . ($p['last_name'] ?? ''));
                    ?>
                    <tr>
                        <td><a href="../projects/view.php?id=<?php echo (int)$p['id']; ?>"><?php echo htmlspecialchars($p['project_number'] . ' ' . $p['name']); ?></a></td>
                        <td><?php echo htmlspecialchars($cust); ?></td>
                        <td class="number"><?php echo number_format($c['revenue'], 2, ',', '.'); ?> €</td>
                        <td class="number"><?php echo number_format($c['material'], 2, ',', '.'); ?> €</td>
                        <td class="number"><?php echo number_format($c['time_costs'], 2, ',', '.'); ?> €</td>
                        <td class="number"><?php echo number_format($c['expenses'], 2, ',', '.'); ?> €</td>
                        <td class="number"><?php echo number_format($c['total'], 2, ',', '.'); ?> €</td>
                        <td class="number" style="font-weight:600;color:<?php echo $c['result'] >= 0 ? '#198754' : '#dc3545'; ?>"><?php echo number_format($c['result'], 2, ',', '.'); ?> €</td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </main>
    <?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
