<?php
declare(strict_types=1);

require_once __DIR__ . '/../website/cms_auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../settings/settings.class.php';
require_once __DIR__ . '/pool_translate.class.php';

initDatabase();
cms_require_access();

$error = '';
$success = '';
$report = null;

$source = PoolTranslate::sourceLocale();
$targets = PoolTranslate::targetLocales();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($targets === []) {
        $error = 'Es sind keine weiteren Sprachen konfiguriert. Bitte zuerst unter Website → Design/Theme zusätzliche Sprachen (Locales) hinterlegen.';
    } else {
        try {
            @set_time_limit(0);
            $cfg = PoolTranslate::prefillConfigurator($targets);
            $ui = PoolTranslate::prefillUiStrings($targets);
            $report = ['cfg' => $cfg, 'ui' => $ui];
            $success = 'Automatische Übersetzung abgeschlossen. Fehlende Texte wurden ergänzt und können unten bzw. in den Formularen manuell nachbearbeitet werden.';
        } catch (Throwable $e) {
            $error = 'Fehler bei der Übersetzung: ' . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <title>Poolshop – Automatische Übersetzung</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
</head>
<body>
<?php include __DIR__ . '/../../templates/header.php'; ?>
<?php include __DIR__ . '/../../templates/navigation.php'; ?>
<main class="main-content">
    <div class="page-header">
        <h1>Automatische Übersetzung</h1>
        <div class="page-actions">
            <a href="i18n.php" class="btn btn-secondary">UI-Texte</a>
            <a href="index.php" class="btn btn-secondary">← Konfigurator</a>
        </div>
    </div>

    <?php if ($success): ?><div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>

    <div class="card" style="max-width:820px;">
        <div class="card-body">
            <p>Übersetzt automatisch alle <strong>fehlenden</strong> Texte des Pool-Konfigurators (Kategorien &amp; Positionen) sowie die UI-Texte des Poolshops. Bereits hinterlegte Übersetzungen bleiben unverändert.</p>
            <p style="color:#64748b;font-size:0.92rem;">
                Quellsprache: <strong><?php echo htmlspecialchars($source); ?></strong> ·
                Zielsprachen: <strong><?php echo $targets === [] ? '— keine —' : htmlspecialchars(implode(', ', $targets)); ?></strong><br>
                Übersetzungsdienst: Google Translate. Ergebnisse werden gespeichert (Prefill) und sind in den Bereichs-/Positionsformularen unter <code>translations_json</code> bzw. unter „UI-Texte“ editierbar.
            </p>
            <form method="post" onsubmit="this.querySelector('button').disabled=true;this.querySelector('button').textContent='Übersetze …';">
                <button type="submit" class="btn btn-primary" <?php echo $targets === [] ? 'disabled' : ''; ?>>🌐 Fehlende Übersetzungen jetzt erzeugen</button>
            </form>

            <?php if ($report !== null): ?>
                <hr style="margin:1.25rem 0;">
                <h3 style="margin-top:0;">Ergebnis</h3>
                <ul style="line-height:1.7;">
                    <li>Kategorien aktualisiert: <strong><?php echo (int) $report['cfg']['categories']; ?></strong></li>
                    <li>Positionen aktualisiert: <strong><?php echo (int) $report['cfg']['items']; ?></strong></li>
                    <li>Übersetzte Felder (Konfigurator): <strong><?php echo (int) $report['cfg']['fields']; ?></strong></li>
                    <li>Übersetzte UI-Texte: <strong><?php echo (int) $report['ui']['keys']; ?></strong></li>
                    <?php $fails = (int) $report['cfg']['failed'] + (int) $report['ui']['failed']; ?>
                    <?php if ($fails > 0): ?>
                        <li style="color:var(--danger-color,#c0392b);">Fehlgeschlagene Übersetzungen: <strong><?php echo $fails; ?></strong> (Übersetzungsdienst evtl. kurzzeitig nicht erreichbar – erneut ausführen).</li>
                    <?php endif; ?>
                </ul>
            <?php endif; ?>
        </div>
    </div>
</main>
<?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
