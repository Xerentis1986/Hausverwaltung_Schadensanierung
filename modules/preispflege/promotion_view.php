<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/preispflege_bootstrap.php';
preispflege_bootstrap();

$promoId = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
$promo = PreispflegePromotionService::getPromotion($promoId);
if (!$promo) {
    header('Location: promotions.php?error=' . urlencode('Preisaktion nicht gefunden.'));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['do'] ?? '');
    if ($action === 'activate') {
        $confirm = trim((string) ($_POST['confirm_text'] ?? ''));
        if (strcasecmp($confirm, 'AKTIVIEREN') !== 0) {
            header('Location: promotion_view.php?id=' . $promoId . '&error=' . urlencode('Bitte zur Bestätigung „AKTIVIEREN“ eingeben.'));
            exit;
        }
        $result = PreispflegePromotionService::activatePromotion($promoId, preispflege_user_id());
        $param = !empty($result['success']) ? 'success' : 'error';
        header('Location: promotion_view.php?id=' . $promoId . '&' . $param . '=' . urlencode((string) $result['message']));
        exit;
    }
    if ($action === 'end') {
        $confirm = trim((string) ($_POST['confirm_text'] ?? ''));
        if (strcasecmp($confirm, 'BEENDEN') !== 0) {
            header('Location: promotion_view.php?id=' . $promoId . '&error=' . urlencode('Bitte zur Bestätigung „BEENDEN“ eingeben.'));
            exit;
        }
        $result = PreispflegePromotionService::endPromotion($promoId, preispflege_user_id());
        $param = !empty($result['success']) ? 'success' : 'error';
        header('Location: promotion_view.php?id=' . $promoId . '&' . $param . '=' . urlencode((string) $result['message']));
        exit;
    }
    if ($action === 'cancel') {
        $result = PreispflegePromotionService::cancelPromotion($promoId, preispflege_user_id());
        $param = !empty($result['success']) ? 'success' : 'error';
        header('Location: promotions.php?' . $param . '=' . urlencode((string) $result['message']));
        exit;
    }
}

$promo = PreispflegePromotionService::getPromotion($promoId);
$lines = PreispflegePromotionService::getLines($promoId);
$audit = PreispflegePromotionService::getAudit($promoId);
$flashSuccess = trim((string) ($_GET['success'] ?? ''));
$flashError = trim((string) ($_GET['error'] ?? ''));
$status = (string) ($promo['status'] ?? '');

$pageTitle = 'Preisaktion ' . (string) $promo['number'];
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

<div class="preispflege-card">
    <div class="preispflege-detail-grid">
        <div>
            <h2><?php echo htmlspecialchars((string) $promo['name']); ?></h2>
            <p class="hint"><?php echo htmlspecialchars((string) ($promo['notes'] ?? '')); ?></p>
            <dl class="preispflege-dl">
                <dt>Status</dt>
                <dd><span class="preispflege-status preispflege-status--<?php echo htmlspecialchars($status); ?>">
                    <?php echo htmlspecialchars(PreispflegePromotionService::statusLabel($status)); ?>
                </span></dd>
                <dt>Zeitraum</dt>
                <dd><?php echo htmlspecialchars(PreispflegePromotionService::periodLabel($promo)); ?></dd>
                <dt>Formel</dt>
                <dd><?php echo htmlspecialchars(PreispflegePromotionService::formulaLabel($promo)); ?></dd>
                <dt>Scope</dt>
                <dd><?php echo htmlspecialchars(PreispflegePromotionService::filterSummary($promo)); ?></dd>
                <dt>Anpassbar / Test / Überlappung</dt>
                <dd>
                    <?php echo (int) ($promo['affected_count'] ?? 0); ?> /
                    <?php echo (int) ($promo['skipped_trial_count'] ?? 0); ?> /
                    <?php echo (int) ($promo['skipped_overlap_count'] ?? 0); ?>
                </dd>
                <dt>Summe Δ VK</dt>
                <dd><?php echo number_format((float) ($promo['sum_vk_diff'] ?? 0), 2, ',', '.'); ?> €</dd>
                <dt>Erstellt</dt>
                <dd>
                    <?php echo !empty($promo['created_at']) ? date('d.m.Y H:i', strtotime((string) $promo['created_at'])) : '–'; ?>
                    · <?php echo htmlspecialchars(trim((string) ($promo['created_by_name'] ?? '')) ?: '–'); ?>
                </dd>
                <?php if (!empty($promo['activated_at'])): ?>
                <dt>Aktiviert / geplant</dt>
                <dd>
                    <?php echo date('d.m.Y H:i', strtotime((string) $promo['activated_at'])); ?>
                    · <?php echo htmlspecialchars(trim((string) ($promo['activated_by_name'] ?? '')) ?: '–'); ?>
                </dd>
                <?php endif; ?>
                <?php if (!empty($promo['ended_at'])): ?>
                <dt>Beendet</dt>
                <dd>
                    <?php echo date('d.m.Y H:i', strtotime((string) $promo['ended_at'])); ?>
                    · <?php echo htmlspecialchars(trim((string) ($promo['ended_by_name'] ?? '')) ?: '–'); ?>
                </dd>
                <?php endif; ?>
            </dl>
        </div>
        <div class="preispflege-side-actions">
            <a class="btn btn-secondary" href="promotion_export.php?id=<?php echo $promoId; ?>&amp;type=lines">CSV Positionen</a>
            <a class="btn btn-secondary" href="promotion_export.php?id=<?php echo $promoId; ?>&amp;type=audit">CSV Protokoll</a>

            <?php if (in_array($status, ['draft', 'scheduled'], true) && PreispflegeService::canManage()): ?>
            <form method="post" class="preispflege-confirm-box" data-pp-confirm>
                <input type="hidden" name="id" value="<?php echo $promoId; ?>">
                <input type="hidden" name="do" value="activate">
                <label for="confirm_activate">Zur Freigabe „AKTIVIEREN“ tippen</label>
                <input type="text" id="confirm_activate" name="confirm_text" autocomplete="off" required>
                <button type="submit" class="btn btn-primary preispflege-btn-primary">
                    <?php echo $status === 'scheduled' ? 'Erneut prüfen / starten' : 'Aktivieren / planen'; ?>
                </button>
            </form>
            <form method="post" onsubmit="return confirm('Preisaktion wirklich stornieren?');">
                <input type="hidden" name="id" value="<?php echo $promoId; ?>">
                <input type="hidden" name="do" value="cancel">
                <button type="submit" class="btn btn-secondary">Stornieren</button>
            </form>
            <?php elseif (in_array($status, ['draft', 'scheduled'], true)): ?>
            <p class="hint">Aktivierung nur mit Manager-Recht.</p>
            <?php endif; ?>

            <?php if ($status === 'active' && PreispflegeService::canManage()): ?>
            <form method="post" class="preispflege-confirm-box" data-pp-confirm>
                <input type="hidden" name="id" value="<?php echo $promoId; ?>">
                <input type="hidden" name="do" value="end">
                <label for="confirm_end">Zum vorzeitigen Beenden „BEENDEN“ tippen</label>
                <input type="text" id="confirm_end" name="confirm_text" autocomplete="off" required>
                <button type="submit" class="btn btn-secondary">Aktion beenden (Basispreise wiederherstellen)</button>
            </form>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="preispflege-card">
    <h2>Positionen (Basis-VK → Aktions-VK)</h2>
    <div class="preispflege-table-wrap">
        <table class="data-table preispflege-table">
            <thead>
                <tr>
                    <th>Art.-Nr.</th>
                    <th>Name</th>
                    <th>VK Basis</th>
                    <th>VK Aktion</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
            <?php if ($lines === []): ?>
                <tr><td colspan="5" class="hint">Keine Positionen.</td></tr>
            <?php else: ?>
                <?php foreach ($lines as $line): ?>
                <tr class="<?php echo (!empty($line['skipped_trial']) || !empty($line['skipped_overlap'])) ? 'is-skipped' : ''; ?>">
                    <td><?php echo htmlspecialchars((string) $line['article_number']); ?></td>
                    <td><?php echo htmlspecialchars((string) $line['article_name']); ?></td>
                    <td><?php echo number_format((float) $line['base_selling_price'], 2, ',', '.'); ?></td>
                    <td><?php echo number_format((float) $line['promo_selling_price'], 2, ',', '.'); ?></td>
                    <td>
                        <?php if (!empty($line['skipped_trial'])): ?>
                            <span class="preispflege-badge preispflege-badge--warn">Test gesperrt</span>
                        <?php elseif (!empty($line['skipped_overlap'])): ?>
                            <span class="preispflege-badge preispflege-badge--warn">Andere Aktion aktiv</span>
                        <?php elseif (!empty($line['restored'])): ?>
                            <span class="preispflege-badge">Wiederhergestellt</span>
                        <?php elseif (!empty($line['applied'])): ?>
                            <span class="preispflege-badge preispflege-badge--ok">Aktiv</span>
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

<p><a href="promotions.php" class="btn btn-secondary">← Zur Preisaktionen-Übersicht</a></p>

<?php include __DIR__ . '/includes/preispflege_layout_bottom.php'; ?>
