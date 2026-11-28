<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/datev_bootstrap.php';
datev_bootstrap();

$id = (int) ($_GET['id'] ?? 0);
$export = DatevService::getExport($id);
if (!$export) {
    header('Location: index.php?error=' . urlencode('Export nicht gefunden.'));
    exit;
}

$items = DatevService::getExportItems($id);
$kind = (string) ($export['export_kind'] ?? $export['doc_type'] ?? 'invoice');
$validation = json_decode((string) ($export['validation_json'] ?? ''), true) ?: [];
$errors = $validation['errors'] ?? [];
$warnings = $validation['warnings'] ?? [];
$success = trim((string) ($_GET['success'] ?? ''));
$hasFile = DatevService::downloadPath($id) !== null;

$target = DatevService::exportTarget($export);
$pageTitle = 'Export ' . (string) $export['number'];
$activeNav = 'index';
include __DIR__ . '/includes/datev_layout_top.php';
?>
<div class="datev-hero">
    <div>
        <h1><?= htmlspecialchars((string) $export['number']) ?></h1>
        <p><?= htmlspecialchars(DatevService::targetSystemLabel($target)) ?> · <?= htmlspecialchars(DatevService::exportKindLabel($kind)) ?> · <?= htmlspecialchars(($export['date_from'] ?? '') . ' – ' . ($export['date_to'] ?? '')) ?> · <?= htmlspecialchars(DatevService::statusLabel((string) ($export['status'] ?? ''))) ?></p>
    </div>
    <div class="datev-hero__actions">
        <?php if ($hasFile): ?>
            <a class="btn btn-primary" href="download.php?id=<?= $id ?>">Download</a>
        <?php elseif (in_array($export['status'] ?? '', ['draft', 'preview'], true)): ?>
            <a class="btn btn-primary" href="preview.php?id=<?= $id ?>">Zur Vorschau</a>
        <?php endif; ?>
        <a class="btn btn-secondary" href="upload_list.php">Uploadliste</a>
        <a class="btn btn-secondary" href="index.php">Protokoll</a>
    </div>
</div>

<?php if ($success !== ''): ?>
    <div class="alert alert-success"><?= htmlspecialchars($success) ?></div>
<?php endif; ?>

<div class="datev-grid">
    <div class="datev-stat">
        <span class="datev-stat__label">Zeilen</span>
        <span class="datev-stat__value"><?= (int) ($export['row_count'] ?? 0) ?></span>
    </div>
    <div class="datev-stat">
        <span class="datev-stat__label">Protokoll-Einträge</span>
        <span class="datev-stat__value"><?= count($items) ?></span>
    </div>
    <div class="datev-stat">
        <span class="datev-stat__label">Datei</span>
        <span class="datev-stat__value" style="font-size:0.95rem"><?= htmlspecialchars((string) (($export['zip_filename'] ?? '') !== '' ? $export['zip_filename'] : ($export['filename'] ?? '–'))) ?></span>
    </div>
    <div class="datev-stat">
        <span class="datev-stat__label">Erzeugt am</span>
        <span class="datev-stat__value" style="font-size:0.95rem"><?= htmlspecialchars((string) ($export['generated_at'] ?? $export['created_at'] ?? '–')) ?></span>
    </div>
</div>

<?php if ($errors): ?>
    <ul class="datev-issues datev-issues--error">
        <?php foreach ($errors as $msg): ?><li><?= htmlspecialchars((string) $msg) ?></li><?php endforeach; ?>
    </ul>
<?php endif; ?>
<?php if ($warnings): ?>
    <ul class="datev-issues datev-issues--warn">
        <?php foreach (array_slice($warnings, 0, 30) as $msg): ?><li><?= htmlspecialchars((string) $msg) ?></li><?php endforeach; ?>
    </ul>
<?php endif; ?>

<div class="datev-panel">
    <h2>Exportierte Belege</h2>
    <?php if (!$items): ?>
        <p class="datev-panel__hint">Noch keine markierten Belege (Export nicht erzeugt oder nur Stammdaten).</p>
    <?php else: ?>
        <div class="datev-preview-scroll">
            <table class="datev-preview-table">
                <thead>
                <tr>
                    <th>Typ</th>
                    <th>Beleg</th>
                    <th>Datum</th>
                    <th>Konto</th>
                    <th>Gegenkonto</th>
                    <th>Betrag</th>
                    <th>USt %</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($items as $it): ?>
                    <tr>
                        <td><?= htmlspecialchars((string) $it['source_type']) ?></td>
                        <td><?= htmlspecialchars((string) ($it['ref_number'] ?? '')) ?></td>
                        <td><?= htmlspecialchars((string) ($it['beleg_date'] ?? '')) ?></td>
                        <td><?= htmlspecialchars((string) ($it['account_no'] ?? '')) ?></td>
                        <td><?= htmlspecialchars((string) ($it['contra_account'] ?? '')) ?></td>
                        <td><?= number_format((float) ($it['amount'] ?? 0), 2, ',', '.') ?></td>
                        <td><?= htmlspecialchars((string) ($it['tax_rate'] ?? '')) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
    <?php if (!empty($export['notes'])): ?>
        <p class="datev-note">Notiz: <?= htmlspecialchars((string) $export['notes']) ?></p>
    <?php endif; ?>
    <?php if ($target === 'bmd' && $hasFile): ?>
        <p class="datev-note">In BMD NTCS: ZIP entpacken → Buchhaltung → Schnittstellen / Import → Fremddatenimport. Zeichensatz Windows-1252, Trennzeichen Semikolon, Datum TT.MM.JJJJ. Die Datei BMD_IMPORT_ANLEITUNG.txt liegt im ZIP.</p>
    <?php endif; ?>
</div>
<?php include __DIR__ . '/includes/datev_layout_bottom.php'; ?>
