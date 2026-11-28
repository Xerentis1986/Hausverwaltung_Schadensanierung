<?php
/**
 * Kunden / Lieferanten / Partner – CSV-Import
 */
require_once __DIR__ . '/../../auth.php';
require_once __DIR__ . '/../../../db/database.php';
require_once __DIR__ . '/party_csv_import.class.php';

initDatabase();
Auth::requireAdmin();

$message = '';
$error = '';
$preview = null;
$summary = null;
$importResult = null;

$uploadDir = dirname(__DIR__, 3) . '/uploads/imports';
if (!is_dir($uploadDir)) {
    @mkdir($uploadDir, 0755, true);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'upload' && !empty($_FILES['csv_file']['tmp_name'])) {
        $file = $_FILES['csv_file'];
        if ($file['error'] !== UPLOAD_ERR_OK) {
            $error = 'Upload fehlgeschlagen (Fehlercode ' . (int) $file['error'] . ').';
        } else {
            $ext = strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION));
            if (!in_array($ext, ['csv', 'txt'], true)) {
                $error = 'Bitte eine CSV-Datei hochladen (.csv).';
            } else {
                try {
                    $parsed = PartyCsvImport::parseFile($file['tmp_name']);
                    $token = bin2hex(random_bytes(16));
                    $storePath = $uploadDir . '/preview_' . $token . '.json';
                    file_put_contents($storePath, json_encode($parsed['rows'], JSON_UNESCAPED_UNICODE));
                    $_SESSION['contact_import_preview'] = [
                        'token' => $token,
                        'filename' => (string) $file['name'],
                        'count' => count($parsed['rows']),
                        'headers' => $parsed['headers'],
                    ];
                    $summary = PartyCsvImport::summarizeRows($parsed['rows']);
                    $preview = array_slice($parsed['rows'], 0, 8);
                    $message = count($parsed['rows']) . ' Datensätze erkannt. Bitte Vorschau prüfen und Import starten.';
                } catch (Throwable $e) {
                    $error = $e->getMessage();
                }
            }
        }
    }

    if ($action === 'import') {
        $meta = $_SESSION['contact_import_preview'] ?? null;
        if (!$meta || empty($meta['token'])) {
            $error = 'Keine Vorschau vorhanden. Bitte CSV erneut hochladen.';
        } else {
            $storePath = $uploadDir . '/preview_' . $meta['token'] . '.json';
            if (!is_file($storePath)) {
                $error = 'Vorschau-Datei abgelaufen. Bitte CSV erneut hochladen.';
            } else {
                $rows = json_decode((string) file_get_contents($storePath), true);
                if (!is_array($rows)) {
                    $error = 'Vorschau-Daten ungültig.';
                } else {
                    try {
                        $importResult = PartyCsvImport::importRows($rows, [
                            'dry_run' => !empty($_POST['dry_run']),
                            'update_existing' => !empty($_POST['update_existing']),
                            'import_kunden' => !empty($_POST['import_kunden']),
                            'import_lieferanten' => !empty($_POST['import_lieferanten']),
                            'import_partner' => !empty($_POST['import_partner']),
                        ]);
                        $dry = !empty($_POST['dry_run']);
                        $message = $dry
                            ? 'Testlauf abgeschlossen (keine Daten geschrieben).'
                            : 'Import abgeschlossen.';
                        if (!$dry) {
                            @unlink($storePath);
                            unset($_SESSION['contact_import_preview']);
                        }
                    } catch (Throwable $e) {
                        $error = $e->getMessage();
                    }
                }
            }
        }
    }

    if ($action === 'clear_preview') {
        $meta = $_SESSION['contact_import_preview'] ?? null;
        if ($meta && !empty($meta['token'])) {
            $p = $uploadDir . '/preview_' . $meta['token'] . '.json';
            if (is_file($p)) {
                @unlink($p);
            }
        }
        unset($_SESSION['contact_import_preview']);
        $message = 'Vorschau verworfen.';
    }
}

$meta = $_SESSION['contact_import_preview'] ?? null;
if ($meta && $summary === null && is_file($uploadDir . '/preview_' . $meta['token'] . '.json')) {
    $rows = json_decode((string) file_get_contents($uploadDir . '/preview_' . $meta['token'] . '.json'), true);
    if (is_array($rows)) {
        $summary = PartyCsvImport::summarizeRows($rows);
        $preview = array_slice($rows, 0, 8);
    }
}

$previewLabels = [
    'kunden_nr' => 'Kunden-Nr.',
    'organisation' => 'Organisation',
    'vorname' => 'Vorname',
    'nachname' => 'Nachname',
    'kategorie' => 'Kategorie',
    'strasse' => 'Straße',
    'plz' => 'PLZ',
    'ort' => 'Ort',
    'email' => 'E-Mail',
];
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kontakt-Import – CRM</title>
    <link rel="stylesheet" href="../../../assets/css/style.css">
    <style>
        .import-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; }
        @media (max-width: 900px) { .import-grid { grid-template-columns: 1fr; } }
        .import-card { background: #fff; border: 1px solid #e2e8f0; border-radius: 10px; padding: 16px; }
        .import-card h3 { margin-top: 0; }
        .stat-row { display: flex; gap: 12px; flex-wrap: wrap; margin: 12px 0; }
        .stat-pill { background: #f1f5f9; padding: 8px 14px; border-radius: 8px; font-size: 0.95em; }
        .preview-table { width: 100%; font-size: 0.85em; border-collapse: collapse; }
        .preview-table th, .preview-table td { border: 1px solid #e2e8f0; padding: 6px 8px; text-align: left; }
        .preview-table th { background: #f8fafc; }
        .result-box { background: #f0fdf4; border: 1px solid #86efac; border-radius: 8px; padding: 14px; margin-top: 16px; }
        .error-list { margin-top: 10px; font-size: 0.9em; color: #b91c1c; }
        ul.cols { columns: 2; margin: 8px 0; padding-left: 18px; font-size: 0.9em; }
    </style>
</head>
<body>
<?php include __DIR__ . '/../../../templates/header.php'; ?>
<?php include __DIR__ . '/../../../templates/navigation.php'; ?>
<main class="main-content">
    <div class="page-header">
        <h1>📥 Kunden / Lieferanten / Partner – CSV-Import</h1>
        <a href="../../settings/index.php" class="btn btn-secondary">← Verwaltung</a>
    </div>

    <?php if ($message): ?><div class="alert alert-success"><?php echo htmlspecialchars($message); ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>

    <div class="import-grid">
        <div class="import-card">
            <h3>1. CSV hochladen</h3>
            <p>Semikolon-getrennt (<code>;</code>), UTF-8, mit Kopfzeile wie im Export Ihrer Quellsoftware.</p>
            <form method="post" enctype="multipart/form-data">
                <input type="hidden" name="action" value="upload">
                <div class="form-group">
                    <input type="file" name="csv_file" accept=".csv,.txt,text/csv" required>
                </div>
                <button type="submit" class="btn btn-primary">Datei analysieren</button>
            </form>

            <?php if ($meta): ?>
            <p style="margin-top:14px;"><strong>Bereit:</strong> <?php echo htmlspecialchars($meta['filename']); ?>
                (<?php echo (int) $meta['count']; ?> Zeilen)</p>
            <form method="post" style="display:inline;">
                <input type="hidden" name="action" value="clear_preview">
                <button type="submit" class="btn btn-sm btn-secondary">Vorschau verwerfen</button>
            </form>
            <?php endif; ?>
        </div>

        <div class="import-card">
            <h3>Erwartete Spalten</h3>
            <ul class="cols">
                <li>Kunden-Nr.</li>
                <li>Anrede, Titel, Vor-/Nachname</li>
                <li>Organisation, Namenszusatz</li>
                <li><strong>Kategorie</strong> (Kunde / Lieferant / Partner)</li>
                <li>Adresse, PLZ, Ort, Land</li>
                <li>Telefon, Mobil, Fax, E-Mail</li>
                <li>Umsatzsteuer-ID, Steuernummer</li>
                <li>Debitoren-Nr. / Kreditoren-Nr.</li>
                <li>Skonto, Zahlungsziel, Kundenrabatt</li>
            </ul>
            <p class="hint"><strong>Partner</strong> werden als Kunden mit Vermerk „Kategorie: Partner“ angelegt (kein separates Modul).</p>
            <p class="hint"><strong>Nummern:</strong> Kunden → Spalte <em>Kunden-Nr.</em> (wird als Kundennummer übernommen); optional Debitoren-Nr. Lieferanten → Kreditoren-Nr., sonst Kunden-Nr.</p>
        </div>
    </div>

    <?php if ($summary): ?>
    <div class="import-card" style="margin-top:20px;">
        <h3>2. Auswertung</h3>
        <div class="stat-row">
            <span class="stat-pill">Gesamt: <strong><?php echo (int) $summary['gesamt']; ?></strong></span>
            <span class="stat-pill">Kunden: <strong><?php echo (int) $summary['kunde']; ?></strong></span>
            <span class="stat-pill">Lieferanten: <strong><?php echo (int) $summary['lieferant']; ?></strong></span>
            <span class="stat-pill">Partner: <strong><?php echo (int) $summary['partner']; ?></strong></span>
            <?php if ($summary['leer'] > 0): ?>
            <span class="stat-pill">Leer/übersprungen: <strong><?php echo (int) $summary['leer']; ?></strong></span>
            <?php endif; ?>
        </div>

        <?php if ($preview): ?>
        <h4>Vorschau (erste Zeilen)</h4>
        <div style="overflow-x:auto;">
            <table class="preview-table">
                <thead>
                    <tr>
                        <?php foreach ($previewLabels as $key => $label): ?>
                        <th><?php echo htmlspecialchars($label); ?></th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($preview as $row): ?>
                    <tr>
                        <?php foreach ($previewLabels as $key => $_): ?>
                        <td><?php echo htmlspecialchars((string) ($row[$key] ?? '')); ?></td>
                        <?php endforeach; ?>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>

        <?php if ($meta): ?>
        <h3 style="margin-top:20px;">3. Import ausführen</h3>
        <form method="post">
            <input type="hidden" name="action" value="import">
            <div class="form-group">
                <label><input type="checkbox" name="import_kunden" value="1" checked> Kunden importieren</label><br>
                <label><input type="checkbox" name="import_lieferanten" value="1" checked> Lieferanten importieren</label><br>
                <label><input type="checkbox" name="import_partner" value="1" checked> Partner importieren</label><br>
                <label><input type="checkbox" name="update_existing" value="1"> Bestehende Datensätze aktualisieren (gleiche Nummer)</label><br>
                <label><input type="checkbox" name="dry_run" value="1"> Nur Testlauf (nichts speichern)</label>
            </div>
            <button type="submit" class="btn btn-primary" onclick="return confirm('Import jetzt starten?');">Import starten</button>
        </form>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <?php if ($importResult): ?>
    <div class="result-box">
        <h3>Ergebnis</h3>
        <ul>
            <li>Kunden neu: <strong><?php echo (int) $importResult['customers_created']; ?></strong></li>
            <li>Kunden aktualisiert: <strong><?php echo (int) $importResult['customers_updated']; ?></strong></li>
            <li>Lieferanten neu: <strong><?php echo (int) $importResult['suppliers_created']; ?></strong></li>
            <li>Lieferanten aktualisiert: <strong><?php echo (int) $importResult['suppliers_updated']; ?></strong></li>
            <li>Übersprungen: <strong><?php echo (int) $importResult['skipped']; ?></strong></li>
        </ul>
        <?php if (!empty($importResult['errors'])): ?>
        <div class="error-list">
            <strong>Fehler:</strong>
            <ul>
                <?php foreach ($importResult['errors'] as $err): ?>
                <li>Zeile <?php echo (int) $err['row']; ?>: <?php echo htmlspecialchars($err['message']); ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
        <?php endif; ?>
        <p>
            <a href="../../customers/index.php" class="btn btn-sm btn-secondary">Kunden</a>
            <a href="../../suppliers/index.php" class="btn btn-sm btn-secondary">Lieferanten</a>
        </p>
    </div>
    <?php endif; ?>
</main>
<?php include __DIR__ . '/../../../templates/footer.php'; ?>
</body>
</html>
