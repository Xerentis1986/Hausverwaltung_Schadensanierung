<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/datev_bootstrap.php';
datev_bootstrap();

$exports = DatevService::listExports();
$settings = DatevService::getSettings();
$success = trim((string) ($_GET['success'] ?? ''));
$error = trim((string) ($_GET['error'] ?? ''));

$stats = [
    'total' => count($exports),
    'generated' => 0,
    'rows' => 0,
];
foreach ($exports as $e) {
    if (in_array($e['status'] ?? '', ['generated', 'downloaded'], true)) {
        $stats['generated']++;
    }
    $stats['rows'] += (int) ($e['row_count'] ?? 0);
}

$pageTitle = 'BMD- & DATEV-Export';
$activeNav = 'index';
$target = (string) ($settings['target_system'] ?? 'bmd');
include __DIR__ . '/includes/datev_layout_top.php';
?>
<div class="datev-hero">
    <div>
        <h1>Transfer nach BMD</h1>
        <p>Buchungen und Personenkonten aus MasterDesk nach <strong>BMD NTCS</strong> übertragen (ASCII/CSV-Fremddatenimport). Optional DATEV EXTF. Mit Validierung, Protokoll und Doppel-Export-Schutz.</p>
    </div>
    <div class="datev-hero__actions">
        <a class="btn btn-primary" href="upload_list.php">Uploadliste</a>
        <a class="btn btn-secondary" href="create.php">+ Neuer Export</a>
        <a class="btn btn-secondary" href="settings.php">Einstellungen</a>
    </div>
</div>

<?php if ($success !== ''): ?>
    <div class="alert alert-success"><?= htmlspecialchars($success === '1' ? 'Export erfolgreich erzeugt.' : $success) ?></div>
<?php endif; ?>
<?php if ($error !== ''): ?>
    <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
<?php endif; ?>

<div class="datev-grid">
    <div class="datev-stat">
        <span class="datev-stat__label">Exportläufe</span>
        <span class="datev-stat__value"><?= (int) $stats['total'] ?></span>
    </div>
    <div class="datev-stat">
        <span class="datev-stat__label">Erzeugt / heruntergeladen</span>
        <span class="datev-stat__value"><?= (int) $stats['generated'] ?></span>
    </div>
    <div class="datev-stat">
        <span class="datev-stat__label">Zeilen gesamt</span>
        <span class="datev-stat__value"><?= (int) $stats['rows'] ?></span>
    </div>
    <div class="datev-stat">
        <span class="datev-stat__label">Ziel / Kontenrahmen</span>
        <span class="datev-stat__value" style="font-size:0.95rem"><?= htmlspecialchars(DatevService::targetSystemLabel($target)) ?> · <?= htmlspecialchars($settings['kontenrahmen'] ?? 'EKR') ?></span>
    </div>
</div>

<div class="datev-panel">
    <h2>Export-Protokoll</h2>
    <p class="datev-panel__hint">Jeder Lauf speichert, welche Belege exportiert wurden. Erneuter Export derselben Belege nur mit Override.</p>
    <div class="datev-preview-scroll">
        <table class="data-table datev-preview-table">
            <thead>
            <tr>
                <th>Nummer</th>
                <th>Art / Ziel</th>
                <th>Zeitraum</th>
                <th>Zeilen</th>
                <th>Status</th>
                <th>Hinweise</th>
                <th></th>
            </tr>
            </thead>
            <tbody>
            <?php if (!$exports): ?>
                <tr><td colspan="7">Noch keine Exporte vorhanden. Legen Sie einen Export an oder prüfen Sie, ob DB-Update 2.81.1 gelaufen ist.</td></tr>
            <?php endif; ?>
            <?php foreach ($exports as $e):
                $kind = (string) ($e['export_kind'] ?? $e['doc_type'] ?? 'invoice');
                $warn = (int) ($e['warning_count'] ?? 0);
                $err = (int) ($e['error_count'] ?? 0);
                ?>
                <tr>
                    <td><?= htmlspecialchars((string) $e['number']) ?></td>
                    <td><?= htmlspecialchars(DatevService::exportKindLabel($kind)) ?><br><span class="datev-note" style="margin:0"><?= htmlspecialchars(DatevService::targetSystemLabel(DatevService::exportTarget($e))) ?></span></td>
                    <td><?= htmlspecialchars(($e['date_from'] ?? '') . ' – ' . ($e['date_to'] ?? '')) ?></td>
                    <td><?= (int) ($e['row_count'] ?? 0) ?></td>
                    <td><span class="datev-badge"><?= htmlspecialchars(DatevService::statusLabel((string) ($e['status'] ?? ''))) ?></span></td>
                    <td>
                        <?php if ($err > 0): ?><span class="datev-badge datev-badge--err"><?= $err ?> Fehler</span><?php endif; ?>
                        <?php if ($warn > 0): ?><span class="datev-badge datev-badge--warn"><?= $warn ?> Warnungen</span><?php endif; ?>
                        <?php if ($err === 0 && $warn === 0 && ($e['status'] ?? '') !== 'draft'): ?><span class="datev-badge datev-badge--ok">OK</span><?php endif; ?>
                    </td>
                    <td>
                        <a href="view.php?id=<?= (int) $e['id'] ?>">Details</a>
                        <?php if (!empty($e['filename']) || !empty($e['zip_filename'])): ?>
                            · <a href="download.php?id=<?= (int) $e['id'] ?>">Download</a>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <p class="datev-note">BMD: ZIP entpacken und in NTCS über Fremddatenimport einlesen (Anleitung liegt im ZIP). Keine offizielle BMD- oder DATEV-Zertifizierung. Konten und Steuercodes mit der Steuerberatung abstimmen.</p>
</div>
<?php include __DIR__ . '/includes/datev_layout_bottom.php'; ?>
