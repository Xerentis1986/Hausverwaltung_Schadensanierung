<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/trockenlegung_bootstrap.php';
trockenlegung_bootstrap();

if (!empty($_GET['delete_id']) && Auth::isAdmin()) {
    TrockenlegungService::deleteCase((int) $_GET['delete_id']);
    header('Location: cases.php?success=' . urlencode('Einsatz gelöscht'));
    exit;
}

$filters = [
    'search' => trim((string) ($_GET['search'] ?? '')),
    'status' => trim((string) ($_GET['status'] ?? '')),
    'customer_id' => (int) ($_GET['customer_id'] ?? 0),
    'project_id' => (int) ($_GET['project_id'] ?? 0),
];
$cases = TrockenlegungService::getCases($filters, 300, 0);
$flashSuccess = trim((string) ($_GET['success'] ?? ''));
$flashError = trim((string) ($_GET['error'] ?? ''));
$pageTitle = 'Trocknungseinsätze';
$activeNav = 'cases';
include __DIR__ . '/includes/trockenlegung_layout_top.php';
?>

<div class="dry-toolbar">
    <form method="get" class="dry-filters">
        <input type="search" name="search" value="<?php echo dry_h($filters['search']); ?>" placeholder="Nummer, Titel, Schaden-Nr.…">
        <select name="status">
            <option value="">Alle Status</option>
            <?php foreach (TrockenlegungService::CASE_STATUSES as $k => $lab): ?>
                <option value="<?php echo dry_h($k); ?>" <?php echo $filters['status'] === $k ? 'selected' : ''; ?>><?php echo dry_h($lab); ?></option>
            <?php endforeach; ?>
        </select>
        <?php if ($filters['customer_id']): ?><input type="hidden" name="customer_id" value="<?php echo (int) $filters['customer_id']; ?>"><?php endif; ?>
        <?php if ($filters['project_id']): ?><input type="hidden" name="project_id" value="<?php echo (int) $filters['project_id']; ?>"><?php endif; ?>
        <button type="submit" class="btn btn-secondary">Filtern</button>
        <a href="cases.php" class="btn btn-link">Zurücksetzen</a>
    </form>
    <a href="case_form.php<?php echo $filters['customer_id'] ? '?customer_id=' . (int) $filters['customer_id'] : ''; ?><?php echo $filters['project_id'] ? ($filters['customer_id'] ? '&' : '?') . 'project_id=' . (int) $filters['project_id'] : ''; ?>" class="btn btn-primary dry-btn">+ Einsatz anlegen</a>
</div>

<div class="dry-card">
    <table class="data-table">
        <thead>
            <tr>
                <th>Nummer</th>
                <th>Kunde / Projekt</th>
                <th>Versicherung</th>
                <th>Zeitraum</th>
                <th>Geräte</th>
                <th>Belege</th>
                <th>Status</th>
                <th></th>
            </tr>
        </thead>
        <tbody>
        <?php if ($cases === []): ?>
            <tr><td colspan="8" class="text-center">Keine Einsätze. Legen Sie einen Trocknungseinsatz für einen Kunden an.</td></tr>
        <?php else: foreach ($cases as $c): ?>
            <tr>
                <td><a href="case_view.php?id=<?php echo (int) $c['id']; ?>"><strong><?php echo dry_h($c['case_number']); ?></strong></a><br><small><?php echo dry_h($c['title']); ?></small></td>
                <td>
                    <a href="../customers/view.php?id=<?php echo (int) $c['customer_id']; ?>"><?php echo dry_h($c['customer_name']); ?></a>
                    <?php if (!empty($c['project_id'])): ?>
                        <br><a href="../projects/view.php?id=<?php echo (int) $c['project_id']; ?>&amp;tab=drying"><small><?php echo dry_h($c['project_number'] . ' · ' . $c['project_name']); ?></small></a>
                    <?php endif; ?>
                </td>
                <td>
                    <?php echo dry_h($c['insurance_company'] ?: '–'); ?>
                    <?php if (!empty($c['insurance_claim_number'])): ?><br><small>Schaden <?php echo dry_h($c['insurance_claim_number']); ?></small><?php endif; ?>
                </td>
                <td><?php echo dry_h(TrockenlegungService::formatDate($c['actual_start'] ?: $c['planned_start']) . ' – ' . TrockenlegungService::formatDate($c['actual_end'] ?: $c['planned_end'])); ?></td>
                <td><?php echo (int) $c['device_count']; ?></td>
                <td>
                    <?php
                    $docs = array_filter([
                        $c['offer_number'] ?? null,
                        $c['order_number'] ?? null,
                        $c['invoice_number'] ?? null,
                    ]);
                    echo $docs ? dry_h(implode(' · ', $docs)) : '–';
                    ?>
                </td>
                <td><?php echo TrockenlegungService::statusChip((string) $c['status'], 'case'); ?></td>
                <td>
                    <a class="btn btn-sm btn-secondary" href="case_view.php?id=<?php echo (int) $c['id']; ?>">Öffnen</a>
                    <a class="btn btn-sm btn-secondary" href="insurance_pdf.php?id=<?php echo (int) $c['id']; ?>" target="_blank">Bericht</a>
                </td>
            </tr>
        <?php endforeach; endif; ?>
        </tbody>
    </table>
</div>

<?php include __DIR__ . '/includes/trockenlegung_layout_bottom.php'; ?>
