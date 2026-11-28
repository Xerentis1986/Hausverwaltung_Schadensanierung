<?php
/**
 * Montagepreisliste importieren (Lager/Artikel – Erweiterung)
 *
 * Ablauf:
 *   1. Datei wählen (Upload oder Serverpfad) → einlesen
 *   2. Vorschau prüfen + Kunde wählen (Kundenpreise)
 *   3. Import ausführen
 */
ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/article_pricing.class.php';
require_once __DIR__ . '/montage_import.class.php';

try {
    initDatabase();
} catch (Exception $e) {
    die('<h2>Datenbank-Fehler</h2><p>' . htmlspecialchars($e->getMessage()) . '</p>');
}

Auth::requireLogin();
ArticlePricing::ensureSchema();

$error = '';
$success = '';
$parsed = null;           // ['rows' => [...], 'customer_hint' => '']
$customerHint = '';
$action = $_POST['action'] ?? '';

// Aktive Kunden für die Auswahl laden
$customerWhere = db()->columnExists('customers', 'is_active')
    ? 'is_active = 1'
    : "status = 'active'";
$customers = db()->fetchAll(
    "SELECT id, COALESCE(NULLIF(TRIM(company_name), ''), CONCAT(TRIM(first_name), ' ', TRIM(last_name))) AS label
     FROM customers WHERE {$customerWhere} ORDER BY label ASC LIMIT 5000"
);

/**
 * Findet den am besten passenden Kunden zum Hinweis aus der Datei (Spalte "Kunde").
 */
function montageMatchCustomer(array $customers, string $hint): int
{
    $hint = mb_strtolower(trim($hint));
    if ($hint === '') {
        return 0;
    }
    foreach ($customers as $c) {
        if (mb_strtolower(trim((string) $c['label'])) === $hint) {
            return (int) $c['id'];
        }
    }
    foreach ($customers as $c) {
        $label = mb_strtolower(trim((string) $c['label']));
        if ($label !== '' && (mb_strpos($label, $hint) !== false || mb_strpos($hint, $label) !== false)) {
            return (int) $c['id'];
        }
    }
    return 0;
}

// Standard-Pfad (Downloads des angemeldeten Windows-Benutzers) vorbelegen
$defaultPath = '';
$userProfile = getenv('USERPROFILE');
if ($userProfile) {
    $candidate = rtrim($userProfile, '\\/') . DIRECTORY_SEPARATOR . 'Downloads' . DIRECTORY_SEPARATOR . 'Montagepreisliste.xlsx';
    if (is_file($candidate)) {
        $defaultPath = $candidate;
    }
}

$preselectCustomer = 0;
$rowsForImport = [];

if ($action === 'preview') {
    // --- Schritt 1: Datei einlesen ---
    $sourcePath = '';
    $cleanupTmp = false;

    if (!empty($_FILES['xlsx_file']['tmp_name']) && is_uploaded_file($_FILES['xlsx_file']['tmp_name'])) {
        if (($_FILES['xlsx_file']['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
            $error = 'Datei-Upload fehlgeschlagen (Fehlercode ' . (int) $_FILES['xlsx_file']['error'] . ').';
        } else {
            $sourcePath = (string) $_FILES['xlsx_file']['tmp_name'];
        }
    } else {
        $serverPath = trim((string) ($_POST['server_path'] ?? ''));
        if ($serverPath !== '') {
            if (is_file($serverPath)) {
                $sourcePath = $serverPath;
            } else {
                $error = 'Pfad nicht gefunden: ' . $serverPath;
            }
        } else {
            $error = 'Bitte eine .xlsx-Datei hochladen oder einen Serverpfad angeben.';
        }
    }

    if ($error === '' && $sourcePath !== '') {
        try {
            $parsed = MontagePreisImporter::parseXlsx($sourcePath);
            $customerHint = (string) ($parsed['customer_hint'] ?? '');
            $rowsForImport = $parsed['rows'] ?? [];
            if (empty($rowsForImport)) {
                $error = 'Es wurden keine Positionen mit Preis in der Datei gefunden.';
                $parsed = null;
            } else {
                $preselectCustomer = montageMatchCustomer($customers, $customerHint);
            }
        } catch (Throwable $e) {
            $error = $e->getMessage();
            $parsed = null;
        }
    }
} elseif ($action === 'import') {
    // --- Schritt 3: Import ausführen ---
    $customerId = (int) ($_POST['customer_id'] ?? 0);
    $payload = (string) ($_POST['rows_payload'] ?? '');
    $decoded = $payload !== '' ? json_decode(base64_decode($payload), true) : null;

    if (!is_array($decoded) || empty($decoded)) {
        $error = 'Die Vorschau-Daten sind ungültig. Bitte die Datei erneut einlesen.';
    } elseif ($customerId <= 0) {
        $error = 'Bitte einen Kunden auswählen.';
        // Vorschau erneut anzeigen
        $parsed = ['rows' => $decoded, 'customer_hint' => ''];
        $rowsForImport = $decoded;
    } else {
        $result = MontagePreisImporter::import($customerId, $decoded, $_SESSION['user_id'] ?? null);
        if ($result['success']) {
            $custLabel = '';
            foreach ($customers as $c) {
                if ((int) $c['id'] === $customerId) {
                    $custLabel = (string) $c['label'];
                    break;
                }
            }
            $success = $result['message'] . ($custLabel !== '' ? ' (Kunde: ' . $custLabel . ')' : '');
        } else {
            $error = $result['message'];
            $parsed = ['rows' => $decoded, 'customer_hint' => ''];
            $rowsForImport = $decoded;
            $preselectCustomer = $customerId;
        }
    }
}

$rowsPayload = !empty($rowsForImport) ? base64_encode(json_encode(array_values($rowsForImport))) : '';

function montageFmtPrice(float $p): string
{
    return number_format($p, 2, ',', '.') . ' €';
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Montagepreise importieren</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <style>
        .import-box { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 18px; margin-bottom: 20px; }
        .import-steps { display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 16px; }
        .import-steps .step { padding: 6px 12px; border-radius: 999px; background: #eef2ff; color: #3730a3; font-size: 0.85rem; }
        .import-steps .step.done { background: #dcfce7; color: #166534; }
        .preview-desc { max-width: 520px; font-size: 0.82rem; color: #475569; white-space: pre-line; }
        .preview-name { font-weight: 600; color: #0f172a; }
        .price-cell { text-align: right; font-weight: 600; color: #0f766e; white-space: nowrap; }
        .price-neg { color: #b91c1c; }
        .customer-pick { background: #fff7ed; border: 1px solid #fed7aa; border-radius: 8px; padding: 14px; margin-bottom: 16px; }
    </style>
</head>
<body>
<?php include __DIR__ . '/../../templates/header.php'; ?>
<?php include __DIR__ . '/../../templates/navigation.php'; ?>
<main class="main-content">
    <div class="page-header">
        <h1>🛠 Montagepreise importieren</h1>
        <div class="page-actions">
            <a href="index.php" class="btn btn-secondary">← Lager / Artikel</a>
        </div>
    </div>

    <p class="hint">
        Importiert die <strong>Montagepreisliste</strong> (.xlsx) als Montage-Dienstleistungsartikel.
        Die Preise werden als <strong>Kundenpreise</strong> für den ausgewählten Kunden hinterlegt und
        greifen dann automatisch in Angeboten, Aufträgen und Rechnungen.
    </p>

    <?php if ($success): ?>
        <div class="alert alert-success">
            <?php echo htmlspecialchars($success); ?>
            <div style="margin-top:8px;">
                <a href="montage_import.php" class="btn btn-sm btn-secondary">Weitere Liste importieren</a>
            </div>
        </div>
    <?php endif; ?>
    <?php if ($error): ?>
        <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
    <?php endif; ?>

    <?php if (empty($parsed) && empty($success)): ?>
        <!-- Schritt 1: Datei wählen -->
        <div class="import-steps">
            <span class="step">1. Datei wählen</span>
            <span class="step">2. Vorschau & Kunde</span>
            <span class="step">3. Import</span>
        </div>
        <div class="import-box">
            <h3>Datei einlesen</h3>
            <form method="post" enctype="multipart/form-data">
                <input type="hidden" name="action" value="preview">
                <div class="form-group">
                    <label>Excel-Datei (.xlsx) hochladen</label>
                    <input type="file" name="xlsx_file" accept=".xlsx">
                </div>
                <p class="hint" style="margin:8px 0;">— oder —</p>
                <div class="form-group">
                    <label>Datei-Pfad auf dem Server</label>
                    <input type="text" name="server_path" value="<?php echo htmlspecialchars($defaultPath); ?>"
                           placeholder="z. B. C:\Users\…\Downloads\Montagepreisliste.xlsx" style="width:100%;max-width:640px;">
                    <?php if ($defaultPath !== ''): ?>
                        <small class="hint">Gefunden im Downloads-Ordner – Pfad ist bereits vorbelegt.</small>
                    <?php endif; ?>
                </div>
                <button type="submit" class="btn btn-primary">Datei einlesen →</button>
            </form>
        </div>
    <?php elseif (!empty($parsed)): ?>
        <!-- Schritt 2: Vorschau + Kundenauswahl -->
        <?php $rows = $parsed['rows']; ?>
        <div class="import-steps">
            <span class="step done">1. Datei gelesen</span>
            <span class="step">2. Vorschau & Kunde</span>
            <span class="step">3. Import</span>
        </div>

        <form method="post">
            <input type="hidden" name="action" value="import">
            <input type="hidden" name="rows_payload" value="<?php echo htmlspecialchars($rowsPayload); ?>">

            <div class="customer-pick">
                <h3 style="margin-top:0;">Zu welchem Kunden gehören diese Preise?</h3>
                <?php if (!empty($customerHint)): ?>
                    <p class="hint">In der Datei vermerkter Kunde: <strong><?php echo htmlspecialchars($customerHint); ?></strong>
                        <?php echo $preselectCustomer > 0 ? '(automatisch vorausgewählt)' : '(kein passender Kunde gefunden – bitte manuell wählen)'; ?>
                    </p>
                <?php endif; ?>
                <div class="form-row" style="align-items:flex-end;">
                    <div class="form-group" style="flex:2;min-width:280px;">
                        <label>Kunde (Kundenpreise) *</label>
                        <select name="customer_id" required>
                            <option value="">— Kunde wählen —</option>
                            <?php foreach ($customers as $c): ?>
                                <option value="<?php echo (int) $c['id']; ?>" <?php echo $preselectCustomer === (int) $c['id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($c['label']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <button type="submit" class="btn btn-primary"><?php echo count($rows); ?> Positionen importieren</button>
                    <a href="montage_import.php" class="btn btn-link">Abbrechen</a>
                </div>
            </div>

            <div class="data-table-container">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Montageart (Name)</th>
                            <th>Beschreibung</th>
                            <th>Einheit</th>
                            <th>Preis</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $i => $row): ?>
                            <?php
                            $price = (float) ($row['price'] ?? 0);
                            $name = (string) ($row['name'] ?? '');
                            $desc = trim((string) ($row['description'] ?? ''));
                            // Beschreibung ohne führende Namenszeile anzeigen (kompakter)
                            $descRest = trim((string) preg_replace('~^' . preg_quote($name, '~') . '~', '', $desc));
                            ?>
                            <tr>
                                <td><?php echo (int) $i + 1; ?></td>
                                <td class="preview-name"><?php echo htmlspecialchars($name); ?></td>
                                <td class="preview-desc"><?php echo htmlspecialchars(mb_substr($descRest, 0, 300)); ?></td>
                                <td><?php echo htmlspecialchars((string) ($row['unit'] ?? '')); ?></td>
                                <td class="price-cell <?php echo $price < 0 ? 'price-neg' : ''; ?>"><?php echo montageFmtPrice($price); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </form>
    <?php endif; ?>
</main>
<?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
