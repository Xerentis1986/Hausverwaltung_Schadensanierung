<?php
/**
 * Außendienst Pro – eingebettet in der Field App.
 */
declare(strict_types=1);

require_once __DIR__ . '/../../../includes/upgrade_module_hooks.php';

$adpPro = upgrade_module_is_pro('aussendienst_pro');
$adpCssHref = '../aussendienst_pro/assets/aussendienst_pro.css';

if (!$adpPro): ?>
<link rel="stylesheet" href="<?php echo htmlspecialchars($adpCssHref); ?>">
<div class="adp-embed" id="aussendienst-pro">
    <h3>Außendienst Pro <span class="badge">Pro</span></h3>
    <p class="hint" style="margin:0;">
        Einsatzzentrale, Status-Workflow, Checklisten, Zeiterfassung, Material, Fotos und Kundensignatur –
        für Handwerk &amp; Service vor Ort. Die Field App bleibt ohne Lizenz voll nutzbar.
    </p>
    <div class="adp-embed-actions">
        <?php echo upgrade_module_pro_link('aussendienst_pro', 'Freischalten', ['from' => 'field_app', 'class' => 'btn btn-secondary']); ?>
    </div>
</div>
<?php
    return;
endif;

require_once __DIR__ . '/../../aussendienst_pro/aussendienst_pro.service.class.php';

$adpUid = (int) ($_SESSION['user_id'] ?? 0);
$adpToday = date('Y-m-d');
$adpJobs = AussendienstProService::ready()
    ? AussendienstProService::listJobs([
        'date' => $adpToday,
        'assigned_user_id' => $adpUid,
        'status' => 'board',
    ])
    : [];

// Fallback: wenn nichts zugewiesen, offene Einsätze des Tages (Büro/Admin)
if ($adpJobs === [] && AussendienstProService::ready()) {
    $role = (string) ($_SESSION['role'] ?? '');
    if (in_array($role, ['admin', 'manager'], true)) {
        $adpJobs = AussendienstProService::listJobs(['date' => $adpToday, 'status' => 'open']);
    }
}
?>
<link rel="stylesheet" href="<?php echo htmlspecialchars($adpCssHref); ?>">
<div class="adp-embed" id="aussendienst-pro">
    <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:12px;flex-wrap:wrap;">
        <div>
            <h3>Außendienst Pro <span class="badge" style="background:#db2777;color:#fff;">aktiv</span></h3>
            <p class="hint" style="margin:0;">Heutige Einsätze · Status · Navigation · Protokoll</p>
        </div>
        <div class="adp-embed-actions" style="margin:0;">
            <a class="btn btn-primary btn-sm" href="../aussendienst_pro/index.php?action=today">Meine Einsätze</a>
            <a class="btn btn-secondary btn-sm" href="../aussendienst_pro/index.php">Einsatzzentrale</a>
            <a class="btn btn-secondary btn-sm" href="../aussendienst_pro/index.php?action=create">+ Einsatz</a>
        </div>
    </div>

    <?php if (!AussendienstProService::ready()): ?>
        <p class="alert alert-warning" style="margin-top:.75rem;">Schema fehlt – bitte DB-Update 2.81.0 / 2.81.2 ausführen.</p>
    <?php elseif ($adpJobs === []): ?>
        <p class="hint" style="margin-top:.75rem;">Heute keine zugewiesenen Einsätze.</p>
    <?php else: ?>
        <ul style="margin:.75rem 0 0;padding-left:1.1rem;">
            <?php foreach (array_slice($adpJobs, 0, 8) as $aj): ?>
                <?php
                $ast = (string) ($aj['status'] ?? 'planned');
                $aaddr = AussendienstProService::addressLine($aj);
                if ($aaddr === '' && !empty($aj['cust_city'])) {
                    $aaddr = trim(($aj['cust_street'] ?? '') . ', ' . trim(($aj['cust_zip'] ?? '') . ' ' . ($aj['cust_city'] ?? '')));
                }
                ?>
                <li style="margin-bottom:.55rem;">
                    <a href="../aussendienst_pro/index.php?action=view&amp;id=<?= (int) $aj['id'] ?>">
                        <strong><?= htmlspecialchars((string) ($aj['job_number'] ?? '#' . $aj['id']) . ' · ' . $aj['title']) ?></strong>
                    </a>
                    <br>
                    <small>
                        <?= htmlspecialchars(AussendienstProService::statusLabel($ast)) ?>
                        · <?= htmlspecialchars(AussendienstProService::typeLabel((string) ($aj['job_type'] ?? ''))) ?>
                        · <?= htmlspecialchars(AussendienstProService::customerLabel($aj)) ?>
                        <?php if ($aaddr !== ''): ?> · <?= htmlspecialchars($aaddr) ?><?php endif; ?>
                    </small>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</div>
