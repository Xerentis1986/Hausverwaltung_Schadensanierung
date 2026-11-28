<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/preispflege_bootstrap.php';
preispflege_bootstrap();

$runId = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
$run = PreispflegeService::getRun($runId);
if (!$run) {
    header('Location: index.php?error=' . urlencode('Preisaktion nicht gefunden.'));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['do'] ?? '');
    if ($action === 'apply') {
        $confirm = trim((string) ($_POST['confirm_text'] ?? ''));
        if (strcasecmp($confirm, 'UEBERNEHMEN') !== 0 && strcasecmp($confirm, 'ÜBERNEHMEN') !== 0) {
            header('Location: view.php?id=' . $runId . '&error=' . urlencode('Bitte zur Bestätigung „UEBERNEHMEN“ eingeben.'));
            exit;
        }
        $result = PreispflegeService::applyRun($runId, preispflege_user_id());
        $param = !empty($result['success']) ? 'success' : 'error';
        header('Location: view.php?id=' . $runId . '&' . $param . '=' . urlencode((string) $result['message']));
        exit;
    }
    if ($action === 'undo') {
        $confirm = trim((string) ($_POST['confirm_text'] ?? ''));
        if (strcasecmp($confirm, 'RUECKGAENGIG') !== 0 && strcasecmp($confirm, 'RÜCKGÄNGIG') !== 0) {
            header('Location: view.php?id=' . $runId . '&error=' . urlencode('Bitte zur Bestätigung „RUECKGAENGIG“ eingeben.'));
            exit;
        }
        $result = PreispflegeService::undoRun($runId, preispflege_user_id());
        $param = !empty($result['success']) ? 'success' : 'error';
        header('Location: view.php?id=' . $runId . '&' . $param . '=' . urlencode((string) $result['message']));
        exit;
    }
    if ($action === 'cancel') {
        $result = PreispflegeService::cancelRun($runId, preispflege_user_id());
        $param = !empty($result['success']) ? 'success' : 'error';
        header('Location: index.php?' . $param . '=' . urlencode((string) $result['message']));
        exit;
    }
}

$run = PreispflegeService::getRun($runId);
$lines = PreispflegeService::getLines($runId);
$audit = PreispflegeService::getAudit($runId);
$flashSuccess = trim((string) ($_GET['success'] ?? ''));
$flashError = trim((string) ($_GET['error'] ?? ''));
$status = (string) ($run['status'] ?? '');

$pageTitle = 'Anpassung ' . (string) $run['number'];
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

<div class="preispflege-card">
    <div class="preispflege-detail-grid">
        <div>
            <h2><?php echo htmlspecialchars((string) $run['name']); ?></h2>
            <p class="hint"><?php echo htmlspecialchars((string) ($run['notes'] ?? '')); ?></p>
            <dl class="preispflege-dl">
                <dt>Status</dt>
                <dd><span class="preispflege-status preispflege-status--<?php echo htmlspecialchars($status); ?>">
                    <?php echo htmlspecialchars(PreispflegeService::statusLabel($status)); ?>
                </span></dd>
                <dt>Formel</dt>
                <dd><?php echo htmlspecialchars(PreispflegeService::formulaLabel($run)); ?></dd>
                <dt>Filter</dt>
                <dd><?php echo htmlspecialchars(PreispflegeService::filterSummary($run)); ?></dd>
                <dt>Anpassbar / Test-gesperrt</dt>
                <dd><?php echo (int) ($run['affected_count'] ?? 0); ?> / <?php echo (int) ($run['skipped_trial_count'] ?? 0); ?></dd>
                <dt>Summe Δ EK / Δ VK</dt>
                <dd>
                    <?php echo number_format((float) ($run['sum_ek_diff'] ?? 0), 2, ',', '.'); ?> € /
                    <?php echo number_format((float) ($run['sum_vk_diff'] ?? 0), 2, ',', '.'); ?> €
                </dd>
                <dt>Erstellt</dt>
                <dd>
                    <?php echo !empty($run['created_at']) ? date('d.m.Y H:i', strtotime((string) $run['created_at'])) : '–'; ?>
                    · <?php echo htmlspecialchars(trim((string) ($run['created_by_name'] ?? '')) ?: '–'); ?>
                </dd>
                <?php if (!empty($run['applied_at'])): ?>
                <dt>Übernommen</dt>
                <dd>
                    <?php echo date('d.m.Y H:i', strtotime((string) $run['applied_at'])); ?>
                    · <?php echo htmlspecialchars(trim((string) ($run['applied_by_name'] ?? '')) ?: '–'); ?>
                </dd>
                <?php endif; ?>
                <?php if (!empty($run['undone_at'])): ?>
                <dt>Rückgängig</dt>
                <dd>
                    <?php echo date('d.m.Y H:i', strtotime((string) $run['undone_at'])); ?>
                    · <?php echo htmlspecialchars(trim((string) ($run['undone_by_name'] ?? '')) ?: '–'); ?>
                </dd>
                <?php endif; ?>
            </dl>
        </div>
        <div class="preispflege-side-actions">
            <a class="btn btn-secondary" href="export.php?id=<?php echo $runId; ?>&amp;type=lines">CSV Positionen</a>
            <a class="btn btn-secondary" href="export.php?id=<?php echo $runId; ?>&amp;type=audit">CSV Protokoll</a>
            <?php if ($status === 'previewed' && PreispflegeService::canManage()): ?>
            <form method="post" class="preispflege-confirm-box" data-pp-confirm>
                <input type="hidden" name="id" value="<?php echo $runId; ?>">
                <input type="hidden" name="do" value="apply">
                <label for="confirm_apply">Zur Übernahme „UEBERNEHMEN“ tippen</label>
                <input type="text" id="confirm_apply" name="confirm_text" autocomplete="off" required>
                <button type="submit" class="btn btn-primary preispflege-btn-primary">Preise übernehmen</button>
            </form>
            <form method="post" onsubmit="return confirm('Preisaktion wirklich stornieren?');">
                <input type="hidden" name="id" value="<?php echo $runId; ?>">
                <input type="hidden" name="do" value="cancel">
                <button type="submit" class="btn btn-secondary">Stornieren</button>
            </form>
            <?php elseif ($status === 'previewed'): ?>
            <p class="hint">Übernahme nur mit Manager-Recht.</p>
            <?php endif; ?>

            <?php if ($status === 'applied' && PreispflegeService::canManage()): ?>
            <form method="post" class="preispflege-confirm-box" data-pp-confirm>
                <input type="hidden" name="id" value="<?php echo $runId; ?>">
                <input type="hidden" name="do" value="undo">
                <label for="confirm_undo">Zum Rückgängig „RUECKGAENGIG“ tippen</label>
                <input type="text" id="confirm_undo" name="confirm_text" autocomplete="off" required>
                <button type="submit" class="btn btn-secondary">Letzte Übernahme rückgängig</button>
            </form>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="preispflege-card">
    <h2>Positionen (Alt → Neu)</h2>
    <div class="preispflege-table-wrap">
        <table class="data-table preispflege-table">
            <thead>
                <tr>
                    <th>Art.-Nr.</th>
                    <th>Name</th>
                    <th>EK alt</th>
                    <th>EK neu</th>
                    <th>VK alt</th>
                    <th>VK neu</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
            <?php if ($lines === []): ?>
                <tr><td colspan="7" class="hint">Keine Positionen.</td></tr>
            <?php else: ?>
                <?php foreach ($lines as $line): ?>
                <tr class="<?php echo !empty($line['skipped_trial']) ? 'is-skipped' : ''; ?>">
                    <td><?php echo htmlspecialchars((string) $line['article_number']); ?></td>
                    <td><?php echo htmlspecialchars((string) $line['article_name']); ?></td>
                    <td><?php echo number_format((float) $line['old_purchase_price'], 2, ',', '.'); ?></td>
                    <td><?php echo number_format((float) $line['new_purchase_price'], 2, ',', '.'); ?></td>
                    <td><?php echo number_format((float) $line['old_selling_price'], 2, ',', '.'); ?></td>
                    <td><?php echo number_format((float) $line['new_selling_price'], 2, ',', '.'); ?></td>
                    <td>
                        <?php if (!empty($line['skipped_trial'])): ?>
                            <span class="preispflege-badge preispflege-badge--warn">Test gesperrt</span>
                        <?php elseif (!empty($line['applied'])): ?>
                            <span class="preispflege-badge preispflege-badge--ok">Übernommen</span>
                        <?php else: ?>
                            <span class="preispflege-badge">Vorschau</span>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="preispflege-card">
    <h2>Änderungsprotokoll</h2>
    <table class="data-table preispflege-table">
        <thead>
            <tr>
                <th>Zeit</th>
                <th>Benutzer</th>
                <th>Aktion</th>
                <th>Details</th>
            </tr>
        </thead>
        <tbody>
        <?php if ($audit === []): ?>
            <tr><td colspan="4" class="hint">Noch keine Protokolleinträge.</td></tr>
        <?php else: ?>
            <?php foreach ($audit as $a): ?>
            <tr>
                <td><?php echo !empty($a['created_at']) ? date('d.m.Y H:i:s', strtotime((string) $a['created_at'])) : '–'; ?></td>
                <td><?php echo htmlspecialchars(trim((string) ($a['user_name'] ?? '')) ?: '–'); ?></td>
                <td><?php echo htmlspecialchars((string) $a['action']); ?></td>
                <td><?php echo htmlspecialchars((string) ($a['details'] ?? '')); ?></td>
            </tr>
            <?php endforeach; ?>
        <?php endif; ?>
        </tbody>
    </table>
</div>

<p><a href="index.php" class="btn btn-secondary">← Zur Allgemeinen Preispflege</a></p>

<?php include __DIR__ . '/includes/preispflege_layout_bottom.php'; ?>
