<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/preispflege_bootstrap.php';
preispflege_bootstrap();

$filters = [
    'status' => trim((string) ($_GET['status'] ?? '')),
    'search' => trim((string) ($_GET['search'] ?? '')),
];
$runs = PreispflegeService::getRuns($filters);
$flashSuccess = trim((string) ($_GET['success'] ?? ''));
$flashError = trim((string) ($_GET['error'] ?? ''));

$pageTitle = 'Allgemeine Preispflege';
$activeNav = 'list';
$activeTab = 'permanent';
include __DIR__ . '/includes/preispflege_layout_top.php';
?>

<?php if ($flashSuccess !== ''): ?>
<div class="alert alert-success"><?php echo htmlspecialchars($flashSuccess); ?></div>
<?php endif; ?>
<?php if ($flashError !== ''): ?>
<div class="alert alert-error"><?php echo htmlspecialchars($flashError); ?></div>
<?php endif; ?>

<div class="preispflege-intro preispflege-card">
    <p>Dauerhafte Massenanpassung von EK/VK – mit Filtern, Vorschau, Übernahme, Änderungsprotokoll und Rückgängig. Die Preise bleiben im Artikelstamm gespeichert.</p>
    <?php if (PreispflegeService::isTrialLimited()): ?>
    <p class="hint"><strong>Testversion:</strong> Es dürfen nur die ersten <?php echo (int) PreispflegeService::TRIAL_ARTICLE_LIMIT; ?> Artikel (niedrigste IDs im Stamm) angepasst werden. Alle anderen Treffer werden in der Vorschau gesperrt.</p>
    <?php endif; ?>
</div>

<div class="preispflege-toolbar">
    <form method="get" class="preispflege-filters">
        <input type="search" name="search" value="<?php echo htmlspecialchars($filters['search']); ?>" placeholder="Nummer oder Name…">
        <select name="status">
            <option value="">Alle Status</option>
            <?php foreach (PreispflegeService::STATUSES as $key => $label): ?>
            <option value="<?php echo htmlspecialchars($key); ?>" <?php echo $filters['status'] === $key ? 'selected' : ''; ?>>
                <?php echo htmlspecialchars($label); ?>
            </option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="btn btn-secondary">Filtern</button>
    </form>
    <?php if (PreispflegeService::canCreate()): ?>
    <a href="create.php" class="btn btn-primary preispflege-btn-primary">+ Neue Anpassung</a>
    <?php endif; ?>
</div>

<div class="preispflege-card">
    <table class="data-table preispflege-table">
        <thead>
            <tr>
                <th>Nummer</th>
                <th>Name</th>
                <th>Aktion</th>
                <th>Status</th>
                <th>Artikel</th>
                <th>Δ EK</th>
                <th>Δ VK</th>
                <th>Erstellt</th>
                <th></th>
            </tr>
        </thead>
        <tbody>
        <?php if ($runs === []): ?>
            <tr><td colspan="9" class="hint">Noch keine Anpassungen. Legen Sie einen Lauf an und prüfen Sie zuerst die Vorschau.</td></tr>
        <?php else: ?>
            <?php foreach ($runs as $r): ?>
            <tr>
                <td><strong><?php echo htmlspecialchars((string) $r['number']); ?></strong></td>
                <td><?php echo htmlspecialchars((string) $r['name']); ?></td>
                <td><?php echo htmlspecialchars(PreispflegeService::formulaLabel($r)); ?></td>
                <td><span class="preispflege-status preispflege-status--<?php echo htmlspecialchars((string) $r['status']); ?>">
                    <?php echo htmlspecialchars(PreispflegeService::statusLabel((string) $r['status'])); ?>
                </span></td>
                <td><?php echo (int) ($r['affected_count'] ?? 0); ?>
                    <?php if ((int) ($r['skipped_trial_count'] ?? 0) > 0): ?>
                    <small class="hint">(+<?php echo (int) $r['skipped_trial_count']; ?> Test-gesperrt)</small>
                    <?php endif; ?>
                </td>
                <td><?php echo number_format((float) ($r['sum_ek_diff'] ?? 0), 2, ',', '.'); ?> €</td>
                <td><?php echo number_format((float) ($r['sum_vk_diff'] ?? 0), 2, ',', '.'); ?> €</td>
                <td>
                    <?php echo !empty($r['created_at']) ? date('d.m.Y H:i', strtotime((string) $r['created_at'])) : '–'; ?>
                    <br><small><?php echo htmlspecialchars(trim((string) ($r['created_by_name'] ?? '')) ?: '–'); ?></small>
                </td>
                <td class="preispflege-actions">
                    <a class="btn btn-sm btn-secondary" href="view.php?id=<?php echo (int) $r['id']; ?>">Öffnen</a>
                </td>
            </tr>
            <?php endforeach; ?>
        <?php endif; ?>
        </tbody>
    </table>
</div>

<?php include __DIR__ . '/includes/preispflege_layout_bottom.php'; ?>
