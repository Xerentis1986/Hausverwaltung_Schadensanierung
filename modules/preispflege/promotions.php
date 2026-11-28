<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/preispflege_bootstrap.php';
preispflege_bootstrap();

$filters = [
    'status' => trim((string) ($_GET['status'] ?? '')),
    'search' => trim((string) ($_GET['search'] ?? '')),
];
$promotions = PreispflegePromotionService::getPromotions($filters);
$flashSuccess = trim((string) ($_GET['success'] ?? ''));
$flashError = trim((string) ($_GET['error'] ?? ''));

$pageTitle = 'Preisaktionen';
$activeNav = 'list';
$activeTab = 'promotions';
include __DIR__ . '/includes/preispflege_layout_top.php';
?>

<?php if ($flashSuccess !== ''): ?>
<div class="alert alert-success"><?php echo htmlspecialchars($flashSuccess); ?></div>
<?php endif; ?>
<?php if ($flashError !== ''): ?>
<div class="alert alert-error"><?php echo htmlspecialchars($flashError); ?></div>
<?php endif; ?>

<div class="preispflege-intro preispflege-card">
    <p>Zeitlich begrenzte VK-Aktionen für Artikel, Kategorien, Hauptwarengruppen, Lieferanten oder Rabattgruppen.
        Während der Gültigkeit gelten Aktionspreise im Stamm (Angebot, Kasse, Artikel); nach Ablauf oder manuellem Beenden werden die Basispreise wiederhergestellt.</p>
    <?php if (PreispflegeService::isTrialLimited()): ?>
    <p class="hint"><strong>Testversion:</strong> max. <?php echo (int) PreispflegeService::TRIAL_ARTICLE_LIMIT; ?> Artikel (niedrigste IDs).</p>
    <?php endif; ?>
</div>

<div class="preispflege-toolbar">
    <form method="get" class="preispflege-filters">
        <input type="search" name="search" value="<?php echo htmlspecialchars($filters['search']); ?>" placeholder="Nummer oder Name…">
        <select name="status">
            <option value="">Alle Status</option>
            <?php foreach (PreispflegePromotionService::STATUSES as $key => $label): ?>
            <option value="<?php echo htmlspecialchars($key); ?>" <?php echo $filters['status'] === $key ? 'selected' : ''; ?>>
                <?php echo htmlspecialchars($label); ?>
            </option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="btn btn-secondary">Filtern</button>
    </form>
    <?php if (PreispflegeService::canCreate()): ?>
    <a href="promotion_create.php" class="btn btn-primary preispflege-btn-primary">+ Neue Preisaktion</a>
    <?php endif; ?>
</div>

<div class="preispflege-card">
    <table class="data-table preispflege-table">
        <thead>
            <tr>
                <th>Nummer</th>
                <th>Name</th>
                <th>Zeitraum</th>
                <th>Formel</th>
                <th>Status</th>
                <th>Artikel</th>
                <th>Δ VK</th>
                <th>Erstellt</th>
                <th></th>
            </tr>
        </thead>
        <tbody>
        <?php if ($promotions === []): ?>
            <tr><td colspan="9" class="hint">Noch keine Preisaktionen. Legen Sie eine Aktion mit Gültigkeitszeitraum an.</td></tr>
        <?php else: ?>
            <?php foreach ($promotions as $p): ?>
            <tr>
                <td><strong><?php echo htmlspecialchars((string) $p['number']); ?></strong></td>
                <td><?php echo htmlspecialchars((string) $p['name']); ?></td>
                <td><?php echo htmlspecialchars(PreispflegePromotionService::periodLabel($p)); ?></td>
                <td><?php echo htmlspecialchars(PreispflegePromotionService::formulaLabel($p)); ?></td>
                <td><span class="preispflege-status preispflege-status--<?php echo htmlspecialchars((string) $p['status']); ?>">
                    <?php echo htmlspecialchars(PreispflegePromotionService::statusLabel((string) $p['status'])); ?>
                </span></td>
                <td><?php echo (int) ($p['affected_count'] ?? 0); ?>
                    <?php if ((int) ($p['skipped_trial_count'] ?? 0) > 0): ?>
                    <small class="hint">(+<?php echo (int) $p['skipped_trial_count']; ?> Test)</small>
                    <?php endif; ?>
                    <?php if ((int) ($p['skipped_overlap_count'] ?? 0) > 0): ?>
                    <small class="hint">(+<?php echo (int) $p['skipped_overlap_count']; ?> Überlappung)</small>
                    <?php endif; ?>
                </td>
                <td><?php echo number_format((float) ($p['sum_vk_diff'] ?? 0), 2, ',', '.'); ?> €</td>
                <td>
                    <?php echo !empty($p['created_at']) ? date('d.m.Y H:i', strtotime((string) $p['created_at'])) : '–'; ?>
                    <br><small><?php echo htmlspecialchars(trim((string) ($p['created_by_name'] ?? '')) ?: '–'); ?></small>
                </td>
                <td class="preispflege-actions">
                    <a class="btn btn-sm btn-secondary" href="promotion_view.php?id=<?php echo (int) $p['id']; ?>">Öffnen</a>
                </td>
            </tr>
            <?php endforeach; ?>
        <?php endif; ?>
        </tbody>
    </table>
</div>

<?php include __DIR__ . '/includes/preispflege_layout_bottom.php'; ?>
