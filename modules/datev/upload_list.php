<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/datev_bootstrap.php';
datev_bootstrap();

$settings = DatevService::getSettings();
$error = '';
$filters = [
    'date_from' => trim((string) ($_GET['date_from'] ?? date('Y-m-01'))),
    'date_to' => trim((string) ($_GET['date_to'] ?? date('Y-m-d'))),
    'doc_type' => trim((string) ($_GET['doc_type'] ?? 'all')),
    'upload_state' => trim((string) ($_GET['upload_state'] ?? 'pending')),
];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_export'])) {
    $r = DatevService::createFromUploadList($_POST, (int) ($_SESSION['user_id'] ?? 0));
    if ($r['success']) {
        $p = DatevService::buildPreview((int) $r['id']);
        if ($p['success']) {
            header('Location: preview.php?id=' . (int) $r['id']);
            exit;
        }
        $error = $p['message'] ?? 'Vorschau fehlgeschlagen.';
    } else {
        $error = $r['message'];
    }
}

$queue = DatevService::listUploadQueue($filters);
$filters = $queue['filters'];
$rows = $queue['rows'];
$stats = $queue['stats'];
$print = isset($_GET['print']);

$pageTitle = 'BMD-Uploadliste';
$activeNav = 'upload';
include __DIR__ . '/includes/datev_layout_top.php';

$docStatus = static function (string $status): string {
    return match ($status) {
        'draft' => 'Entwurf',
        'sent' => 'Gesendet',
        'paid' => 'Bezahlt',
        'partially_paid' => 'Teilbezahlt',
        'overdue' => 'Überfällig',
        'approved' => 'Freigegeben',
        'booked' => 'Gebucht',
        default => $status,
    };
};
?>
<div class="datev-hero<?= $print ? ' datev-print-hero' : '' ?>">
    <div>
        <h1>Uploadliste BMD</h1>
        <p>Belege aus MasterDesk, die nach BMD übertragen werden sollen – oder bereits übertragen wurden. Auswahl erzeugen, CSV mitgeben, in BMD abhaken.</p>
    </div>
    <?php if (!$print): ?>
    <div class="datev-hero__actions">
        <a class="btn btn-secondary" href="upload_list_csv.php?<?= htmlspecialchars(http_build_query($filters)) ?>">CSV</a>
        <a class="btn btn-secondary" href="upload_list.php?<?= htmlspecialchars(http_build_query($filters + ['print' => '1'])) ?>" target="_blank">Drucken</a>
        <a class="btn btn-secondary" href="create.php">Zeitraum-Export</a>
    </div>
    <?php endif; ?>
</div>

<?php if ($error !== ''): ?>
    <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
<?php endif; ?>

<?php if (!$print): ?>
<form method="get" class="datev-panel datev-upload-filter">
    <h2>Filter</h2>
    <div class="datev-form datev-form--2">
        <label>Von
            <input type="date" name="date_from" value="<?= htmlspecialchars((string) $filters['date_from']) ?>">
        </label>
        <label>Bis
            <input type="date" name="date_to" value="<?= htmlspecialchars((string) $filters['date_to']) ?>">
        </label>
        <label>Belegart
            <select name="doc_type">
                <option value="all" <?= $filters['doc_type'] === 'all' ? 'selected' : '' ?>>AR + ER</option>
                <option value="invoice" <?= $filters['doc_type'] === 'invoice' ? 'selected' : '' ?>>Ausgangsrechnungen</option>
                <option value="expense" <?= $filters['doc_type'] === 'expense' ? 'selected' : '' ?>>Eingangsrechnungen</option>
            </select>
        </label>
        <label>Upload-Status
            <select name="upload_state">
                <option value="pending" <?= $filters['upload_state'] === 'pending' ? 'selected' : '' ?>>Noch nicht übertragen</option>
                <option value="uploaded" <?= $filters['upload_state'] === 'uploaded' ? 'selected' : '' ?>>Bereits übertragen</option>
                <option value="all" <?= $filters['upload_state'] === 'all' ? 'selected' : '' ?>>Alle</option>
            </select>
        </label>
    </div>
    <div class="datev-form-actions">
        <button type="submit" class="btn btn-primary">Liste aktualisieren</button>
    </div>
</form>
<?php endif; ?>

<div class="datev-grid">
    <div class="datev-stat">
        <span class="datev-stat__label">Belege</span>
        <span class="datev-stat__value"><?= (int) $stats['count'] ?></span>
    </div>
    <div class="datev-stat">
        <span class="datev-stat__label">Offen</span>
        <span class="datev-stat__value"><?= (int) $stats['pending'] ?></span>
    </div>
    <div class="datev-stat">
        <span class="datev-stat__label">Übertragen</span>
        <span class="datev-stat__value"><?= (int) $stats['uploaded'] ?></span>
    </div>
    <div class="datev-stat">
        <span class="datev-stat__label">Summe offen</span>
        <span class="datev-stat__value" style="font-size:1.05rem"><?= number_format((float) $stats['sum_pending'], 2, ',', '.') ?> €</span>
    </div>
</div>

<form method="post" id="datev-upload-form">
    <input type="hidden" name="target_system" value="<?= htmlspecialchars((string) ($settings['target_system'] ?? 'bmd')) ?>">
    <div class="datev-panel">
        <h2>Belege <?= htmlspecialchars((string) $filters['date_from']) ?> – <?= htmlspecialchars((string) $filters['date_to']) ?></h2>
        <p class="datev-panel__hint">Offene Belege ankreuzen und nach BMD exportieren. Die Uploadliste liegt anschließend als CSV im ZIP (BMD_UPLOADLISTE).</p>
        <div class="datev-preview-scroll datev-upload-scroll">
            <table class="datev-preview-table datev-upload-table">
                <thead>
                <tr>
                    <?php if (!$print): ?><th class="datev-col-check"><input type="checkbox" id="datev-check-all" aria-label="Alle auswählen"></th><?php endif; ?>
                    <th>Status</th>
                    <th>Typ</th>
                    <th>Datum</th>
                    <th>Beleg</th>
                    <th>Partner</th>
                    <th>Betrag</th>
                    <th>USt</th>
                    <th>Konto</th>
                    <th>Gegenkonto</th>
                    <th>Belegstatus</th>
                    <th>Letzter Export</th>
                </tr>
                </thead>
                <tbody>
                <?php if (!$rows): ?>
                    <tr><td colspan="<?= $print ? 11 : 12 ?>">Keine Belege für diesen Filter. Zeitraum oder Status anpassen.</td></tr>
                <?php endif; ?>
                <?php foreach ($rows as $r):
                    $isUp = !empty($r['uploaded']);
                    $typ = ($r['source_type'] ?? '') === 'expense' ? 'ER' : 'AR';
                    ?>
                    <tr class="<?= $isUp ? 'is-uploaded' : 'is-pending' ?>">
                        <?php if (!$print): ?>
                        <td>
                            <input type="checkbox" name="selected[]" value="<?= htmlspecialchars((string) $r['key']) ?>"
                                <?= $isUp ? '' : 'checked' ?>>
                        </td>
                        <?php endif; ?>
                        <td>
                            <?php if ($isUp): ?>
                                <span class="datev-badge datev-badge--ok">übertragen</span>
                            <?php else: ?>
                                <span class="datev-badge datev-badge--warn">offen</span>
                            <?php endif; ?>
                        </td>
                        <td><?= $typ ?></td>
                        <td><?= htmlspecialchars((string) $r['beleg_date']) ?></td>
                        <td><?= htmlspecialchars((string) $r['ref_number']) ?></td>
                        <td><?= htmlspecialchars((string) $r['partner']) ?></td>
                        <td><?= number_format((float) $r['amount'], 2, ',', '.') ?></td>
                        <td><?= htmlspecialchars((string) $r['tax_rate']) ?></td>
                        <td><?= htmlspecialchars((string) $r['konto']) ?></td>
                        <td><?= htmlspecialchars((string) $r['gegenkonto']) ?></td>
                        <td><?= htmlspecialchars($docStatus((string) $r['doc_status'])) ?></td>
                        <td>
                            <?php if (!empty($r['export_id'])): ?>
                                <a href="view.php?id=<?= (int) $r['export_id'] ?>"><?= htmlspecialchars((string) $r['export_number']) ?></a>
                            <?php else: ?>
                                –
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if (!$print && $rows): ?>
            <div class="datev-form datev-form--2" style="margin-top:1rem">
                <label class="datev-check"><input type="checkbox" name="include_master_data" value="1" checked> Personenkonten mit exportieren</label>
                <label class="datev-check"><input type="checkbox" name="include_pdfs" value="1"> Beleg-PDFs ins ZIP</label>
            </div>
            <label>Notiz
                <input type="text" name="notes" value="Uploadliste <?= htmlspecialchars((string) $filters['date_from']) ?>–<?= htmlspecialchars((string) $filters['date_to']) ?>">
            </label>
            <div class="datev-form-actions">
                <button type="submit" name="create_export" value="1" class="btn btn-primary">Markierte nach BMD übertragen</button>
            </div>
        <?php endif; ?>
        <p class="datev-note">Zeitraum <?= htmlspecialchars((string) $filters['date_from']) ?> – <?= htmlspecialchars((string) $filters['date_to']) ?> · Ziel <?= htmlspecialchars(DatevService::targetSystemLabel((string) ($settings['target_system'] ?? 'bmd'))) ?> · <?= htmlspecialchars((string) ($settings['kontenrahmen'] ?? 'EKR')) ?></p>
    </div>
</form>

<?php if ($print): ?>
<script>window.addEventListener('load', function () { window.print(); });</script>
<?php else: ?>
<script>
(function () {
    var all = document.getElementById('datev-check-all');
    var form = document.getElementById('datev-upload-form');
    if (!all || !form) return;
    all.addEventListener('change', function () {
        form.querySelectorAll('input[name="selected[]"]').forEach(function (box) {
            box.checked = all.checked;
        });
    });
})();
</script>
<?php endif; ?>
<?php include __DIR__ . '/includes/datev_layout_bottom.php'; ?>
