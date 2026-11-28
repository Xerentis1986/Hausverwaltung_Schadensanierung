<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/datev_bootstrap.php';
datev_bootstrap();

$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
$export = DatevService::getExport($id);
if (!$export) {
    header('Location: index.php?error=' . urlencode('Export nicht gefunden.'));
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['generate'])) {
    $force = !empty($_POST['force_despite_errors']);
    $r = DatevService::generateExport($id, $force);
    if ($r['success']) {
        header('Location: view.php?id=' . $id . '&success=' . urlencode($r['message']));
        exit;
    }
    $error = $r['message'];
}

$preview = DatevService::buildPreview($id);
$bookings = $preview['bookings'] ?? [];
$master = $preview['master'] ?? [];
$errors = $preview['errors'] ?? [];
$warnings = $preview['warnings'] ?? [];
$kind = (string) ($export['export_kind'] ?? $export['doc_type'] ?? 'invoice');

$target = DatevService::exportTarget($export);
$pageTitle = 'Export-Vorschau';
$activeNav = 'create';
include __DIR__ . '/includes/datev_layout_top.php';
?>
<div class="datev-hero">
    <div>
        <h1>Vorschau &amp; Validierung</h1>
        <p><?= htmlspecialchars((string) $export['number']) ?> · <?= htmlspecialchars(DatevService::targetSystemLabel($target)) ?> · <?= htmlspecialchars(DatevService::exportKindLabel($kind)) ?> · <?= htmlspecialchars(($export['date_from'] ?? '') . ' – ' . ($export['date_to'] ?? '')) ?></p>
    </div>
    <div class="datev-hero__actions">
        <a class="btn btn-secondary" href="create.php">Zurück</a>
    </div>
</div>

<?php if ($error !== ''): ?>
    <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
<?php endif; ?>

<div class="datev-grid">
    <div class="datev-stat">
        <span class="datev-stat__label">Buchungszeilen</span>
        <span class="datev-stat__value"><?= count($bookings) ?></span>
    </div>
    <div class="datev-stat">
        <span class="datev-stat__label">Stammdaten</span>
        <span class="datev-stat__value"><?= count($master) ?></span>
    </div>
    <div class="datev-stat">
        <span class="datev-stat__label">Fehler</span>
        <span class="datev-stat__value"><?= count($errors) ?></span>
    </div>
    <div class="datev-stat">
        <span class="datev-stat__label">Warnungen</span>
        <span class="datev-stat__value"><?= count($warnings) ?></span>
    </div>
</div>

<?php if ($errors): ?>
    <ul class="datev-issues datev-issues--error">
        <?php foreach ($errors as $msg): ?>
            <li><?= htmlspecialchars($msg) ?></li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>
<?php if ($warnings): ?>
    <ul class="datev-issues datev-issues--warn">
        <?php foreach (array_slice($warnings, 0, 40) as $msg): ?>
            <li><?= htmlspecialchars($msg) ?></li>
        <?php endforeach; ?>
        <?php if (count($warnings) > 40): ?>
            <li>… und <?= count($warnings) - 40 ?> weitere Warnungen</li>
        <?php endif; ?>
    </ul>
<?php endif; ?>

<?php if ($bookings): ?>
<div class="datev-panel">
    <h2>Buchungsstapel (Vorschau)</h2>
    <div class="datev-preview-scroll">
        <table class="datev-preview-table">
            <thead>
            <tr>
                <th>Umsatz</th>
                <th>S/H</th>
                <th>Konto</th>
                <th>Gegenkonto</th>
                <th><?= $target === 'bmd' ? 'Code' : 'BU' ?></th>
                <th>Datum</th>
                <th>Beleg</th>
                <th>Text</th>
                <th>USt %</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach (array_slice($bookings, 0, 200) as $b): ?>
                <tr>
                    <td><?= htmlspecialchars((string) $b['umsatz']) ?></td>
                    <td><?= htmlspecialchars((string) $b['sh']) ?></td>
                    <td><?= htmlspecialchars((string) $b['konto']) ?></td>
                    <td><?= htmlspecialchars((string) $b['gegenkonto']) ?></td>
                    <td><?= htmlspecialchars((string) ($target === 'bmd' ? ($b['steuercode'] ?? $b['bu'] ?? '') : ($b['bu'] ?? ''))) ?></td>
                    <td><?= htmlspecialchars((string) ($target === 'bmd' ? ($b['belegdatum_bmd'] ?? $b['belegdatum']) : $b['belegdatum'])) ?></td>
                    <td><?= htmlspecialchars((string) $b['belegfeld1']) ?></td>
                    <td><?= htmlspecialchars((string) $b['buchungstext']) ?></td>
                    <td><?= htmlspecialchars((string) ($b['tax_rate'] ?? '')) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php if (count($bookings) > 200): ?>
        <p class="datev-note">Anzeige auf 200 Zeilen begrenzt (Export enthält alle <?= count($bookings) ?>).</p>
    <?php endif; ?>
</div>
<?php endif; ?>

<?php if ($master): ?>
<div class="datev-panel">
    <h2>Stammdaten (Vorschau)</h2>
    <div class="datev-preview-scroll">
        <table class="datev-preview-table">
            <thead>
            <tr>
                <th>Konto</th>
                <th>Name</th>
                <th>Kurzbez.</th>
                <th>Ort</th>
                <th>USt-IdNr.</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach (array_slice($master, 0, 150) as $m): ?>
                <tr>
                    <td><?= htmlspecialchars((string) ($m['konto'] ?? '')) ?></td>
                    <td><?= htmlspecialchars((string) (($m['name_unternehmen'] ?? '') !== '' ? $m['name_unternehmen'] : trim(($m['vorname'] ?? '') . ' ' . ($m['name_person'] ?? '')))) ?></td>
                    <td><?= htmlspecialchars((string) ($m['kurzbezeichnung'] ?? '')) ?></td>
                    <td><?= htmlspecialchars(trim(($m['plz'] ?? '') . ' ' . ($m['ort'] ?? ''))) ?></td>
                    <td><?= htmlspecialchars((string) ($m['ustid'] ?? '')) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<div class="datev-panel">
    <h2>2. Export erzeugen</h2>
    <p class="datev-panel__hint"><?= $target === 'bmd' ? 'Beim Erzeugen werden Belege als exportiert markiert und die BMD-CSV plus Import-Anleitung geschrieben. Anschließend in BMD NTCS über Fremddatenimport einlesen.' : 'Beim Erzeugen werden Belege als exportiert markiert und die DATEV-Datei(en) geschrieben.' ?></p>
    <form method="post" class="datev-form">
        <input type="hidden" name="id" value="<?= $id ?>">
        <?php if ($errors): ?>
            <label class="datev-check"><input type="checkbox" name="force_despite_errors" value="1"> Trotz Fehler erzeugen (nicht empfohlen)</label>
        <?php endif; ?>
        <div class="datev-form-actions">
            <button type="submit" name="generate" value="1" class="btn btn-primary" <?= ($bookings === [] && $master === []) ? 'disabled' : '' ?>>
                Export erzeugen &amp; Belege markieren
            </button>
            <a class="btn btn-secondary" href="index.php">Zum Protokoll</a>
        </div>
    </form>
</div>
<?php include __DIR__ . '/includes/datev_layout_bottom.php'; ?>
