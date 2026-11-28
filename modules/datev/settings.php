<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/datev_bootstrap.php';
datev_bootstrap();

$message = '';
$error = '';
$settings = DatevService::getSettings();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $r = DatevService::saveSettings($_POST);
    if ($r['success']) {
        $message = $r['message'];
        $settings = $r['settings'] ?? DatevService::getSettings();
    } else {
        $error = $r['message'];
    }
}

$isBmd = DatevService::isBmdTarget($settings);
$pageTitle = 'Buchhaltungsexport-Einstellungen';
$activeNav = 'settings';
include __DIR__ . '/includes/datev_layout_top.php';
?>
<div class="datev-hero">
    <div>
        <h1>Einstellungen MasterDesk → BMD</h1>
        <p>Zielsystem, Konten und Steuercodes – Abstimmung mit Steuerberatung bzw. BMD-Mandant empfohlen. Standard ist der Transfer nach <strong>BMD NTCS</strong>.</p>
    </div>
</div>

<?php if ($message !== ''): ?>
    <div class="alert alert-success"><?= htmlspecialchars($message) ?></div>
<?php endif; ?>
<?php if ($error !== ''): ?>
    <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
<?php endif; ?>

<form method="post">
    <div class="datev-panel">
        <h2>Zielsystem</h2>
        <p class="datev-panel__hint">MasterDesk schreibt eine Importdatei. In BMD: Buchhaltung → Schnittstellen / Import → Fremddatenimport. DATEV EXTF nur, wenn die Kanzlei DATEV statt BMD nutzt.</p>
        <div class="datev-form datev-form--2">
            <label>Übertragen nach
                <select name="target_system">
                    <option value="bmd" <?= ($settings['target_system'] ?? 'bmd') === 'bmd' ? 'selected' : '' ?>>BMD NTCS (Österreich) – empfohlen</option>
                    <option value="datev" <?= ($settings['target_system'] ?? '') === 'datev' ? 'selected' : '' ?>>DATEV EXTF (Deutschland / Kanzlei-DATEV)</option>
                </select>
            </label>
            <label>Kontenrahmen
                <select name="kontenrahmen">
                    <option value="EKR" <?= ($settings['kontenrahmen'] ?? '') === 'EKR' ? 'selected' : '' ?>>EKR (Österreich, BMD)</option>
                    <option value="SKR03" <?= ($settings['kontenrahmen'] ?? '') === 'SKR03' ? 'selected' : '' ?>>SKR03</option>
                    <option value="SKR04" <?= ($settings['kontenrahmen'] ?? '') === 'SKR04' ? 'selected' : '' ?>>SKR04</option>
                </select>
            </label>
        </div>
        <label class="datev-check" style="margin-top:0.75rem"><input type="checkbox" name="apply_skr_defaults" value="1"> Beim Speichern Standardkonten für den gewählten Kontenrahmen setzen (EKR: 4000/4100/4580, Debitor 20000, Kreditor 33000)</label>
    </div>

    <div class="datev-panel">
        <h2>BMD-Mandant</h2>
        <div class="datev-form datev-form--2">
            <label>BMD-Firmennummer
                <input type="text" name="bmd_firmennummer" value="<?= htmlspecialchars($settings['bmd_firmennummer'] ?? '') ?>" maxlength="20">
            </label>
            <label>BMD-Mandant (Kurzzeichen)
                <input type="text" name="bmd_mandant" value="<?= htmlspecialchars($settings['bmd_mandant'] ?? '') ?>" maxlength="20">
            </label>
            <label>Sachkontenlänge
                <input type="number" name="sachkontenlaenge" min="4" max="8" value="<?= htmlspecialchars($settings['sachkontenlaenge']) ?>">
            </label>
            <label>Wirtschaftsjahresbeginn
                <input type="date" name="wj_beginn" value="<?= htmlspecialchars($settings['wj_beginn']) ?>">
            </label>
            <label>Währung
                <input type="text" name="waehrung" value="<?= htmlspecialchars($settings['waehrung']) ?>" maxlength="3">
            </label>
            <label>Kodierung
                <select name="encoding">
                    <option value="cp1252" <?= $settings['encoding'] === 'cp1252' ? 'selected' : '' ?>>Windows-1252 (BMD- und DATEV-üblich)</option>
                    <option value="utf8" <?= $settings['encoding'] === 'utf8' ? 'selected' : '' ?>>UTF-8 mit BOM</option>
                </select>
            </label>
            <label>Betragsbasis
                <select name="amount_basis">
                    <option value="brutto" <?= $settings['amount_basis'] === 'brutto' ? 'selected' : '' ?>>Brutto (empfohlen)</option>
                    <option value="netto" <?= $settings['amount_basis'] === 'netto' ? 'selected' : '' ?>>Netto</option>
                </select>
            </label>
        </div>
    </div>

    <div class="datev-panel">
        <h2>DATEV-Kopf (nur bei Ziel DATEV EXTF)</h2>
        <div class="datev-form datev-form--2">
            <label>Beraternummer (max. 7-stellig)
                <input type="text" name="beraternummer" value="<?= htmlspecialchars($settings['beraternummer']) ?>" maxlength="7" pattern="[0-9]*" inputmode="numeric">
            </label>
            <label>Mandantennummer (max. 5-stellig)
                <input type="text" name="mandantennummer" value="<?= htmlspecialchars($settings['mandantennummer']) ?>" maxlength="5" pattern="[0-9]*" inputmode="numeric">
            </label>
            <label>Diktatzeichen
                <input type="text" name="diktatzeichen" value="<?= htmlspecialchars($settings['diktatzeichen']) ?>" maxlength="4">
            </label>
            <label class="datev-check" style="margin-top:1.6rem"><input type="checkbox" name="festschreibung" value="1" <?= $settings['festschreibung'] === '1' ? 'checked' : '' ?>> Festschreibung im DATEV-Header (1)</label>
        </div>
    </div>

    <div class="datev-panel">
        <h2>Debitoren- / Kreditoren-Nummernkreise</h2>
        <div class="datev-form datev-form--2">
            <label>Debitoren-Basis (BMD/EKR z. B. 20000)
                <input type="number" name="debitor_base" value="<?= htmlspecialchars($settings['debitor_base']) ?>" min="1">
            </label>
            <label>Kreditoren-Basis (BMD/EKR z. B. 33000)
                <input type="number" name="kreditor_base" value="<?= htmlspecialchars($settings['kreditor_base']) ?>" min="1">
            </label>
            <label class="datev-check" style="margin-top:1.6rem"><input type="checkbox" name="use_customer_number" value="1" <?= $settings['use_customer_number'] === '1' ? 'checked' : '' ?>> Kundennummer als Debitorenkonto nutzen (falls numerisch)</label>
        </div>
    </div>

    <div class="datev-panel">
        <h2>Standardkonten &amp; Steuercodes</h2>
        <p class="datev-panel__hint">Österreich: 20 % / 10 % / 13 % / 0 %. Steuercodes müssen zur BMD-Steuertabelle des Mandanten passen (häufig gleich dem Satz: 20, 10, 13, 0).</p>
        <div class="datev-form datev-form--2">
            <label>Erlöskonto USt 20 %
                <input type="text" name="revenue_20" value="<?= htmlspecialchars($settings['revenue_20']) ?>">
            </label>
            <label>Erlöskonto USt 10 %
                <input type="text" name="revenue_10" value="<?= htmlspecialchars($settings['revenue_10'] ?? '') ?>">
            </label>
            <label>Erlöskonto USt 13 %
                <input type="text" name="revenue_13" value="<?= htmlspecialchars($settings['revenue_13'] ?? '') ?>">
            </label>
            <label>Erlöskonto USt 0 %
                <input type="text" name="revenue_0" value="<?= htmlspecialchars($settings['revenue_0']) ?>">
            </label>
            <label>Erlöskonto USt 19 % (DE)
                <input type="text" name="revenue_19" value="<?= htmlspecialchars($settings['revenue_19']) ?>">
            </label>
            <label>Erlöskonto USt 7 % (DE)
                <input type="text" name="revenue_7" value="<?= htmlspecialchars($settings['revenue_7']) ?>">
            </label>
            <label>Standard-Aufwandskonto
                <input type="text" name="expense_default" value="<?= htmlspecialchars($settings['expense_default']) ?>">
            </label>
            <label>BMD-Steuercode 20 %
                <input type="text" name="tax_code_20" value="<?= htmlspecialchars($settings['tax_code_20'] ?? '20') ?>">
            </label>
            <label>BMD-Steuercode 10 %
                <input type="text" name="tax_code_10" value="<?= htmlspecialchars($settings['tax_code_10'] ?? '10') ?>">
            </label>
            <label>BMD-Steuercode 13 %
                <input type="text" name="tax_code_13" value="<?= htmlspecialchars($settings['tax_code_13'] ?? '13') ?>">
            </label>
            <label>BMD-Steuercode 0 %
                <input type="text" name="tax_code_0" value="<?= htmlspecialchars($settings['tax_code_0'] ?? '0') ?>">
            </label>
            <label>BMD-Steuercode 19 %
                <input type="text" name="tax_code_19" value="<?= htmlspecialchars($settings['tax_code_19'] ?? '19') ?>">
            </label>
            <label>BMD-Steuercode 7 %
                <input type="text" name="tax_code_7" value="<?= htmlspecialchars($settings['tax_code_7'] ?? '7') ?>">
            </label>
            <label>BU-Schlüssel 20 % (DATEV)
                <input type="text" name="bu_20" value="<?= htmlspecialchars($settings['bu_20']) ?>">
            </label>
            <label>BU-Schlüssel 10 % (DATEV)
                <input type="text" name="bu_10" value="<?= htmlspecialchars($settings['bu_10'] ?? '2') ?>">
            </label>
            <label>BU-Schlüssel 13 % (DATEV)
                <input type="text" name="bu_13" value="<?= htmlspecialchars($settings['bu_13'] ?? '3') ?>">
            </label>
            <label>BU-Schlüssel 0 % (DATEV)
                <input type="text" name="bu_0" value="<?= htmlspecialchars($settings['bu_0']) ?>">
            </label>
            <label>BU-Schlüssel 19 % (DATEV)
                <input type="text" name="bu_19" value="<?= htmlspecialchars($settings['bu_19']) ?>">
            </label>
            <label>BU-Schlüssel 7 % (DATEV)
                <input type="text" name="bu_7" value="<?= htmlspecialchars($settings['bu_7']) ?>">
            </label>
            <label class="datev-check" style="margin-top:1.6rem"><input type="checkbox" name="use_bu_keys" value="1" <?= $settings['use_bu_keys'] === '1' ? 'checked' : '' ?>> BU-Schlüssel in DATEV-Zeilen setzen</label>
        </div>
        <div class="datev-form-actions">
            <button type="submit" class="btn btn-primary">Einstellungen speichern</button>
            <a class="btn btn-secondary" href="index.php">Zum Protokoll</a>
        </div>
    </div>
</form>
<p class="datev-note"><?= $isBmd ? 'BMD/EKR-Defaults: Erlöse 4000 (20 %), 4100 (10 %), 4580 (0 %), Aufwand 7300, Debitoren ab 20000, Kreditoren ab 33000.' : 'SKR03-Defaults: Erlöse 8400/8300/8100, Aufwand 4900. SKR04: 4400/4300/4100, Aufwand 6300.' ?> Werte mit Steuerberatung / BMD prüfen.</p>
<?php include __DIR__ . '/includes/datev_layout_bottom.php'; ?>
