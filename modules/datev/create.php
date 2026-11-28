<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/datev_bootstrap.php';
datev_bootstrap();

$error = '';
$settings = DatevService::getSettings();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $r = DatevService::createExport($_POST, (int) ($_SESSION['user_id'] ?? 0));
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

$pageTitle = 'Export nach BMD erstellen';
$activeNav = 'create';
$target = (string) ($settings['target_system'] ?? 'bmd');
include __DIR__ . '/includes/datev_layout_top.php';
?>
<div class="datev-hero">
    <div>
        <h1>Transfer MasterDesk → BMD</h1>
        <p>Zeitraum wählen, Vorschau prüfen, danach CSV/ZIP erzeugen und in BMD NTCS über Fremddatenimport einlesen.</p>
    </div>
</div>

<?php if ($error !== ''): ?>
    <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
<?php endif; ?>

<?php if ($target === 'bmd' && trim($settings['bmd_firmennummer'] ?? '') === ''): ?>
    <div class="alert alert-info">Empfehlung: Unter <a href="settings.php">Einstellungen</a> BMD-Firmennummer, EKR-Konten und Steuercodes hinterlegen.</div>
<?php elseif ($target === 'datev' && (trim($settings['beraternummer'] ?? '') === '' || trim($settings['mandantennummer'] ?? '') === '')): ?>
    <div class="alert alert-info">Empfehlung: Zuerst unter <a href="settings.php">Einstellungen</a> Berater- und Mandantennummer sowie Kontenrahmen hinterlegen.</div>
<?php endif; ?>

<div class="datev-panel">
    <h2>1. Export konfigurieren</h2>
    <form method="post" class="datev-form">
        <div class="datev-form datev-form--2">
            <label>Zielsystem
                <select name="target_system">
                    <option value="bmd" <?= $target === 'bmd' ? 'selected' : '' ?>>BMD NTCS (Österreich)</option>
                    <option value="datev" <?= $target === 'datev' ? 'selected' : '' ?>>DATEV EXTF</option>
                </select>
            </label>
            <label>Export-Art
                <select name="export_kind" required>
                    <option value="invoice">Buchungsstapel Ausgangsrechnungen (Erlöse)</option>
                    <option value="expense">Buchungsstapel Eingangsrechnungen / Ausgaben</option>
                    <option value="mixed">Uploadliste (AR + ER gemischt)</option>
                    <option value="debtors">Debitoren-Stammdaten</option>
                    <option value="creditors">Kreditoren-Stammdaten</option>
                </select>
            </label>
            <label>Belegstatus
                <select name="status_filter">
                    <option value="all">Alle (ohne storniert/abgelehnt)</option>
                    <option value="paid">Bezahlt / gebucht</option>
                    <option value="open">Offen</option>
                </select>
            </label>
            <label>Von
                <input type="date" name="date_from" value="<?= htmlspecialchars(date('Y-m-01')) ?>" required>
            </label>
            <label>Bis
                <input type="date" name="date_to" value="<?= htmlspecialchars(date('Y-m-d')) ?>" required>
            </label>
        </div>

        <label class="datev-check"><input type="checkbox" name="only_unexported" value="1" checked> Nur noch nicht exportierte Belege</label>
        <label class="datev-check"><input type="checkbox" name="include_master_data" value="1"> Stammdaten (Debitoren/Kreditoren) zusätzlich exportieren</label>
        <label class="datev-check"><input type="checkbox" name="include_pdfs" value="1"> Beleg-PDFs / Belegbilder als ZIP beilegen (wenn vorhanden)</label>
        <label class="datev-check"><input type="checkbox" name="override_reexport" value="1"> Erneuten Export bereits exportierter Belege erlauben (Override)</label>

        <label>Notiz
            <textarea name="notes" rows="2" placeholder="Optional für das Protokoll"></textarea>
        </label>

        <div class="datev-form-actions">
            <button type="submit" class="btn btn-primary">Weiter zur Vorschau</button>
            <a class="btn btn-secondary" href="upload_list.php">Zur Uploadliste</a>
            <a class="btn btn-secondary" href="index.php">Abbrechen</a>
        </div>
    </form>
    <p class="datev-note">Aktuell: <?= htmlspecialchars(DatevService::targetSystemLabel($target)) ?> · <?= htmlspecialchars($settings['kontenrahmen']) ?> · Sachkontenlänge <?= htmlspecialchars($settings['sachkontenlaenge']) ?> · Betragsbasis <?= htmlspecialchars($settings['amount_basis']) ?></p>
</div>
<?php include __DIR__ . '/includes/datev_layout_bottom.php'; ?>
