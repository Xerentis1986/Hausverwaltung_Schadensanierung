<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/trockenlegung_bootstrap.php';
trockenlegung_bootstrap();

$stats = TrockenlegungService::getDashboardStats();
$activeCases = TrockenlegungService::getCases(['status' => 'active'], 12, 0);
$plannedCases = TrockenlegungService::getCases(['status' => 'planned'], 8, 0);
$deployed = TrockenlegungService::getDevices(['status' => 'deployed'], 20, 0);
$flashSuccess = trim((string) ($_GET['success'] ?? ''));
$flashError = trim((string) ($_GET['error'] ?? ''));
$pageTitle = 'Trockenlegung';
$activeNav = 'dash';
include __DIR__ . '/includes/trockenlegung_layout_top.php';
?>

<div class="dry-stats">
    <div class="dry-stat"><strong><?php echo (int) $stats['devices_total']; ?></strong><span>Geräte gesamt</span></div>
    <div class="dry-stat"><strong><?php echo (int) $stats['available']; ?></strong><span>Verfügbar</span></div>
    <div class="dry-stat"><strong><?php echo (int) $stats['deployed']; ?></strong><span>Im Einsatz</span></div>
    <div class="dry-stat"><strong><?php echo (int) $stats['reserved']; ?></strong><span>Reserviert</span></div>
    <div class="dry-stat"><strong><?php echo (int) $stats['cases_active']; ?></strong><span>Aktive Einsätze</span></div>
    <div class="dry-stat"><strong><?php echo (int) $stats['cases_planned']; ?></strong><span>Geplant</span></div>
</div>

<div class="dry-toolbar">
    <div></div>
    <div>
        <a href="device_form.php" class="btn btn-primary dry-btn">+ Gerät anlegen</a>
        <a href="case_form.php" class="btn btn-primary dry-btn">+ Einsatz anlegen</a>
    </div>
</div>

<div class="dry-grid-2">
    <div class="dry-card">
        <h3>Aktive Einsätze</h3>
        <?php if ($activeCases === []): ?>
            <p class="text-muted">Kein Gerät ist derzeit bei einem Kunden im Einsatz.</p>
        <?php else: ?>
            <table class="data-table">
                <thead><tr><th>Nr.</th><th>Kunde / Projekt</th><th>Zeitraum</th><th>Geräte</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($activeCases as $c): ?>
                    <tr>
                        <td><a href="case_view.php?id=<?php echo (int) $c['id']; ?>"><strong><?php echo dry_h($c['case_number']); ?></strong></a><br><small><?php echo dry_h($c['title']); ?></small></td>
                        <td><?php echo dry_h($c['customer_name']); ?><?php if (!empty($c['project_number'])): ?><br><small class="text-muted"><?php echo dry_h($c['project_number'] . ' · ' . $c['project_name']); ?></small><?php endif; ?></td>
                        <td><?php echo dry_h(TrockenlegungService::formatDate($c['actual_start'] ?: $c['planned_start'])); ?></td>
                        <td><?php echo (int) $c['device_count']; ?></td>
                        <td><a class="btn btn-sm btn-secondary" href="case_view.php?id=<?php echo (int) $c['id']; ?>">Öffnen</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
    <div class="dry-card">
        <h3>Geplante Einsätze</h3>
        <?php if ($plannedCases === []): ?>
            <p class="text-muted">Keine geplanten Einsätze.</p>
        <?php else: ?>
            <table class="data-table">
                <thead><tr><th>Nr.</th><th>Kunde</th><th>Geplant</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($plannedCases as $c): ?>
                    <tr>
                        <td><a href="case_view.php?id=<?php echo (int) $c['id']; ?>"><?php echo dry_h($c['case_number']); ?></a></td>
                        <td><?php echo dry_h($c['customer_name']); ?></td>
                        <td><?php echo dry_h(TrockenlegungService::formatDate($c['planned_start'])); ?></td>
                        <td><a class="btn btn-sm btn-secondary" href="case_view.php?id=<?php echo (int) $c['id']; ?>">Öffnen</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</div>

<div class="dry-card">
    <h3>Geräte aktuell im Einsatz</h3>
    <?php if ($deployed === []): ?>
        <p class="text-muted">Alle Geräte sind im Lager bzw. nicht zugeordnet.</p>
    <?php else: ?>
        <table class="data-table">
            <thead><tr><th>Inventar</th><th>Gerät</th><th>Kunde / Einsatz</th><th>Zähler</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($deployed as $d): ?>
                <tr>
                    <td><strong><?php echo dry_h($d['inventory_number']); ?></strong></td>
                    <td><?php echo dry_h($d['name']); ?><br><small class="text-muted"><?php echo dry_h(($d['brand'] ?? '') . ' ' . ($d['type_model'] ?? '')); ?></small></td>
                    <td>
                        <?php echo dry_h($d['current_customer'] ?? ''); ?>
                        <?php if (!empty($d['current_case_id'])): ?>
                            <br><a href="case_view.php?id=<?php echo (int) $d['current_case_id']; ?>"><?php echo dry_h($d['current_case_number']); ?></a>
                        <?php endif; ?>
                    </td>
                    <td><?php echo dry_h(number_format((float) $d['hour_meter_current'], 1, ',', '.')); ?> h<br><small><?php echo dry_h(number_format((float) $d['energy_meter_current'], 1, ',', '.')); ?> kWh</small></td>
                    <td><a class="btn btn-sm btn-secondary" href="device_view.php?id=<?php echo (int) $d['id']; ?>">Gerät</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>

<?php include __DIR__ . '/includes/trockenlegung_layout_bottom.php'; ?>
