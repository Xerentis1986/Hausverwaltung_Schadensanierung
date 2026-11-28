<?php
/**
 * Diagnose-Script für Sortier-Badge.
 */
require_once __DIR__ . '/modules/auth.php';
Auth::requireLogin();
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Diagnose: Sortier-Badge</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <style>
        .diag-wrap { max-width: 1100px; margin: 0 auto; }
        .diag-log { background:#0f172a; color:#e2e8f0; border-radius:8px; padding:12px; font-family:Consolas,monospace; font-size:12px; min-height:200px; }
        .diag-log .ok { color:#22c55e; }
        .diag-log .warn { color:#f59e0b; }
        .diag-log .err { color:#ef4444; }
        .diag-meta { margin: 14px 0; padding: 10px 12px; background:#f8fafc; border:1px solid #e2e8f0; border-radius:8px; }
        .diag-table { width:100%; border-collapse: collapse; margin-top:8px; }
        .diag-table th, .diag-table td { padding:8px 10px; border-bottom:1px solid #e5e7eb; text-align:left; }
        .diag-table th { background:#f8fafc; }
    </style>
</head>
<body>
<?php include __DIR__ . '/templates/header.php'; ?>
<?php include __DIR__ . '/templates/navigation.php'; ?>

<main class="main-content">
    <div class="diag-wrap">
        <div class="page-header">
            <h1>Diagnose: Sortier-Badge</h1>
            <a href="modules/cashbook/index.php" class="btn btn-secondary">Zum Kassabuch</a>
        </div>

        <div class="diag-meta">
            <strong>Was wird geprüft?</strong>
            <div>1) Wird `assets/js/main.js` geladen?</div>
            <div>2) Sind Sortierfunktionen im Browser verfügbar?</div>
            <div>3) Wird das Badge auf einer Test-Tabelle erzeugt?</div>
        </div>

        <h3>Test-Tabelle</h3>
        <table class="diag-table">
            <thead>
                <tr>
                    <th>Beleg-Nr.</th>
                    <th>Datum</th>
                    <th>Betrag</th>
                    <th>Aktion</th>
                </tr>
            </thead>
            <tbody>
                <tr><td>RE-2026-0005</td><td>25.04.2026</td><td>150,00 €</td><td>-</td></tr>
                <tr><td>ENTW-260427120000-AA</td><td>27.04.2026</td><td>200,00 €</td><td>-</td></tr>
                <tr><td>RE-2026-0010</td><td>27.04.2026</td><td>300,00 €</td><td>-</td></tr>
            </tbody>
        </table>

        <h3 style="margin-top:16px;">Diagnose-Log</h3>
        <div id="diag-log" class="diag-log"></div>
    </div>
</main>

<?php include __DIR__ . '/templates/footer.php'; ?>
<script>
(function () {
    const out = document.getElementById('diag-log');
    function line(msg, cls) {
        const div = document.createElement('div');
        if (cls) div.className = cls;
        div.textContent = msg;
        out.appendChild(div);
    }

    line('Starte Prüfung...');
    line('URL: ' + window.location.href);

    const mainScripts = Array.from(document.querySelectorAll('script[src]'))
        .map(s => s.getAttribute('src'))
        .filter(src => src && src.indexOf('assets/js/main.js') !== -1);

    if (!mainScripts.length) {
        line('Kein Script-Tag für assets/js/main.js gefunden.', 'err');
    } else {
        mainScripts.forEach(function (src) {
            line('Gefundenes main.js Script: ' + src, 'ok');
            const abs = new URL(src, window.location.href).toString();
            fetch(abs, { method: 'GET', credentials: 'same-origin' })
                .then(function (res) {
                    line('Abruf main.js [' + abs + '] -> HTTP ' + res.status, res.ok ? 'ok' : 'err');
                })
                .catch(function (e) {
                    line('Abruf main.js fehlgeschlagen: ' + e.message, 'err');
                });
        });
    }

    const fnData = typeof window.initDataTableEnhancements === 'function';
    const fnGeneric = typeof window.initGenericTableSorting === 'function';
    line('Funktion initDataTableEnhancements: ' + (fnData ? 'OK' : 'FEHLT'), fnData ? 'ok' : 'err');
    line('Funktion initGenericTableSorting: ' + (fnGeneric ? 'OK' : 'FEHLT'), fnGeneric ? 'ok' : 'err');

    // Erneut triggern, falls Seite/Timing den initialen Lauf verhindert hat.
    try {
        if (fnGeneric) {
            window.initGenericTableSorting();
            line('initGenericTableSorting() manuell ausgeführt.', 'ok');
        }
        if (fnData) {
            window.initDataTableEnhancements();
            line('initDataTableEnhancements() manuell ausgeführt.', 'ok');
        }
    } catch (e) {
        line('Fehler beim manuellen Ausführen: ' + e.message, 'err');
    }

    setTimeout(function () {
        const badges = document.querySelectorAll('.table-sort-badge');
        line('Gefundene Sortier-Badges: ' + badges.length, badges.length > 0 ? 'ok' : 'err');
        if (badges.length > 0) {
            line('Badge-Text(e):', 'ok');
            badges.forEach(function (b, i) {
                line('  #' + (i + 1) + ': ' + (b.textContent || '').trim(), 'ok');
            });
        } else {
            line('Kein Badge gerendert. Bitte Browser-Konsole auf JS-Fehler prüfen.', 'warn');
        }
    }, 250);
})();
</script>
</body>
</html>
