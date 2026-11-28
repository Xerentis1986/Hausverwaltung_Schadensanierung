<?php
require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../../includes/License.php';
require_once __DIR__ . '/../issue_slips/issue_slip.class.php';
require_once __DIR__ . '/../inventur/inventur.service.class.php';
require_once __DIR__ . '/../mehrlager/mehrlager.service.class.php';

initDatabase();
Auth::requireLogin();

$mode = trim((string) ($_GET['mode'] ?? $_POST['mode'] ?? 'issue'));
if (!in_array($mode, ['issue', 'inventur'], true)) {
    $mode = 'issue';
}

$inventurAvailable = License::isModuleAccessible('inventur');
if ($mode === 'inventur' && !$inventurAvailable) {
    $mode = 'issue';
}

$mehrlagerAvailable = MehrlagerService::isAvailable();
$mehrlagerWarehouses = $mehrlagerAvailable ? MehrlagerService::listWarehouses(true) : [];
if (isset($_POST['warehouse_id']) || isset($_GET['warehouse_id'])) {
    $_SESSION['ww_warehouse_id'] = (int) ($_POST['warehouse_id'] ?? $_GET['warehouse_id'] ?? 0);
}
$selectedWarehouseId = (int) ($_SESSION['ww_warehouse_id'] ?? 0);
if ($selectedWarehouseId > 0 && $mehrlagerAvailable) {
    $validWh = false;
    foreach ($mehrlagerWarehouses as $wh) {
        if ((int) $wh['id'] === $selectedWarehouseId) {
            $validWh = true;
            break;
        }
    }
    if (!$validWh) {
        $selectedWarehouseId = 0;
    }
}
if ($selectedWarehouseId < 1 && $mehrlagerAvailable) {
    foreach ($mehrlagerWarehouses as $wh) {
        if (!empty($wh['is_default'])) {
            $selectedWarehouseId = (int) $wh['id'];
            break;
        }
    }
    if ($selectedWarehouseId < 1 && $mehrlagerWarehouses !== []) {
        $selectedWarehouseId = (int) $mehrlagerWarehouses[0]['id'];
    }
}

$selectedSessionId = (int) ($_GET['session_id'] ?? $_POST['session_id'] ?? 0);
$selectedSlipId = (int) ($_GET['issue_slip_id'] ?? $_POST['issue_slip_id'] ?? 0);

$success = '';
$error = '';
$lastProgress = null;
$lastLine = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postMode = trim((string) ($_POST['mode'] ?? $mode));
    if ($postMode === 'inventur' && $inventurAvailable) {
        $sessionId = (int) ($_POST['session_id'] ?? 0);
        $scanCode = trim((string) ($_POST['scan_code'] ?? ''));
        $qty = (float) ($_POST['qty'] ?? 0);
        $countMode = (($_POST['count_mode'] ?? 'set') === 'add') ? 'add' : 'set';
        $selectedSessionId = $sessionId;
        $mode = 'inventur';
        $result = InventurService::countByCode(
            $sessionId,
            $scanCode,
            $qty,
            (int) ($_SESSION['user_id'] ?? 0),
            $countMode
        );
        if (!empty($result['success'])) {
            $success = $result['message'] ?? 'Gezählt.';
            $lastProgress = $result['progress'] ?? null;
            $lastLine = $result['line'] ?? null;
        } else {
            $error = $result['message'] ?? 'Fehler.';
        }
    } else {
        $issueSlipId = (int) ($_POST['issue_slip_id'] ?? 0);
        $scanCode = trim((string) ($_POST['scan_code'] ?? ''));
        $qty = (float) ($_POST['qty'] ?? 1);
        $selectedSlipId = $issueSlipId;
        $mode = 'issue';
        $whId = $mehrlagerAvailable ? (int) ($_POST['warehouse_id'] ?? $selectedWarehouseId) : 0;
        if ($whId > 0) {
            $_SESSION['ww_warehouse_id'] = $whId;
            $selectedWarehouseId = $whId;
        }
        $result = IssueSlip::processScan(
            $issueSlipId,
            $scanCode,
            $qty,
            $_SESSION['user_id'] ?? null,
            $whId > 0 ? $whId : null
        );
        if (!empty($result['success'])) {
            $success = $result['message'] ?? 'Gebucht.';
        } else {
            $error = $result['message'] ?? 'Fehler.';
        }
    }
}

$openSlips = IssueSlip::getOpenForMobile();
$runningInventuren = $inventurAvailable ? InventurService::getRunningForMobile() : [];

if ($mode === 'inventur' && $selectedSessionId > 0 && $lastProgress === null) {
    $lastProgress = InventurService::getProgress($selectedSessionId);
}

$startedFlash = trim((string) ($_GET['started'] ?? '')) !== '';
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title><?php echo $mode === 'inventur' ? 'Lagerscan · Inventur' : 'Lagerarbeiter Scanner'; ?></title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <script src="https://cdn.jsdelivr.net/npm/@zxing/library@0.21.3/umd/index.min.js"></script>
    <style>
        body{background:#f5f7fb}.wrap{max-width:560px;margin:0 auto;padding:14px}
        .card{background:#fff;border-radius:12px;padding:16px;box-shadow:0 2px 8px rgba(0,0,0,.08);margin-bottom:12px}
        input,select{width:100%;padding:12px;font-size:16px}.btn{width:100%;padding:14px}
        #scanner-wrap{display:none;margin-top:10px}
        #scanner-video{width:100%;border-radius:10px;border:1px solid #d1d5db;background:#000}
        #scanner-hint{margin-top:8px;font-size:13px;color:#6b7280}
        #image-scan-preview{display:none;width:100%;margin-top:10px;border:1px solid #d1d5db;border-radius:10px}
        .mode-tabs{display:flex;gap:8px;margin-bottom:14px}
        .mode-tabs a{flex:1;text-align:center;padding:12px 10px;border-radius:10px;text-decoration:none;font-weight:700;border:1px solid #d1d5db;color:#374151;background:#f9fafb}
        .mode-tabs a.is-active{background:#0f766e;border-color:#0f766e;color:#fff}
        .mode-tabs a.mode-issue.is-active{background:#2563eb;border-color:#2563eb}
        .inv-progress{height:10px;background:#e5e7eb;border-radius:999px;overflow:hidden;margin:8px 0}
        .inv-progress > span{display:block;height:100%;background:#0f766e}
        .inv-feedback{margin-top:12px;padding:12px;border-radius:10px;background:#ccfbf1;border:1px solid #99f6e4;color:#0f766e}
        .hint{color:#6b7280;font-size:14px;line-height:1.4}
        .form-row{display:flex;gap:10px}.form-row .form-group{flex:1}
    </style>
</head>
<body>
<div class="wrap">
    <div class="card">
        <div class="mode-tabs">
            <a class="mode-issue<?php echo $mode === 'issue' ? ' is-active' : ''; ?>"
               href="?mode=issue<?php echo $selectedSlipId > 0 ? '&amp;issue_slip_id=' . $selectedSlipId : ''; ?>">Ausgabe</a>
            <?php if ($inventurAvailable): ?>
            <a class="<?php echo $mode === 'inventur' ? ' is-active' : ''; ?>"
               href="?mode=inventur<?php echo $selectedSessionId > 0 ? '&amp;session_id=' . $selectedSessionId : ''; ?>">Inventur</a>
            <?php endif; ?>
        </div>

        <?php if ($mode === 'inventur'): ?>
            <h2 style="margin-top:0;color:#0f766e;">Inventur per Scan</h2>
            <p class="hint">Artikel scannen, Ist-Menge eingeben und speichern. Keine Lagerbuchung – Bestand erst nach Inventur-Abschluss.</p>
            <?php if ($startedFlash): ?>
                <div class="alert alert-success">Inventur gestartet. Zählung kann jederzeit unterbrochen und später fortgesetzt werden.</div>
            <?php endif; ?>
        <?php else: ?>
            <h2 style="margin-top:0;">Lagerausgabe per Scan</h2>
            <p class="hint">Nur Scan-Codes aus freigegebenen Ausfolgescheinen sind gültig.</p>
            <?php if ($mehrlagerAvailable && $mehrlagerWarehouses !== []): ?>
            <p class="hint" style="margin-top:6px;color:#334155;">Mehrlager aktiv – bitte Ausgabelager wählen. Die Ausgabe mindert Gesamtbestand und Bestand am gewählten Lagerort.</p>
            <?php endif; ?>
        <?php endif; ?>

        <?php if ($success): ?><div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div><?php endif; ?>
        <?php if ($error): ?><div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>

        <?php if ($mode === 'inventur'): ?>
            <?php if ($runningInventuren === []): ?>
                <div class="alert alert-error">Keine laufende Inventur. Bitte im Inventur-Modul eine Inventur starten.</div>
                <a class="btn btn-secondary" href="../inventur/index.php">Zur Inventur-Übersicht</a>
            <?php else: ?>
            <form method="post" autocomplete="off">
                <input type="hidden" name="mode" value="inventur">
                <div class="form-group">
                    <label>Laufende Inventur</label>
                    <select name="session_id" id="inventur_session_id" required>
                        <option value="">- wählen -</option>
                        <?php foreach ($runningInventuren as $inv):
                            $sid = (int) $inv['id'];
                            $total = (int) ($inv['line_count'] ?? 0);
                            $counted = (int) ($inv['counted_count'] ?? 0);
                            $pct = $total > 0 ? round(($counted / $total) * 100) : 0;
                            ?>
                        <option value="<?php echo $sid; ?>" <?php echo $selectedSessionId === $sid ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars(
                                ($inv['number'] ?? '') . ' | ' . ($inv['name'] ?? '')
                                . ' | ' . $counted . '/' . $total . ' (' . $pct . '%)'
                            ); ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <?php if (is_array($lastProgress)): ?>
                <div class="inv-progress" title="<?php echo (int) $lastProgress['counted']; ?> / <?php echo (int) $lastProgress['total']; ?>">
                    <span style="width:<?php echo (float) ($lastProgress['progress'] ?? 0); ?>%"></span>
                </div>
                <p class="hint" style="margin-top:0;">
                    <?php echo (int) $lastProgress['counted']; ?> / <?php echo (int) $lastProgress['total']; ?> gezählt ·
                    <?php echo (int) $lastProgress['open']; ?> offen ·
                    <?php echo (int) $lastProgress['with_diff']; ?> Differenzen
                </p>
                <?php endif; ?>

                <?php if (is_array($lastLine) && $lastLine !== []): ?>
                <div class="inv-feedback">
                    <strong><?php echo htmlspecialchars((string) ($lastLine['article_number'] ?? '')); ?></strong>
                    · <?php echo htmlspecialchars((string) ($lastLine['article_name'] ?? '')); ?><br>
                    Soll <?php echo htmlspecialchars(InventurService::fmtQty($lastLine['expected_qty'] ?? 0)); ?>
                    → Ist <?php echo htmlspecialchars(InventurService::fmtQty($lastLine['counted_qty'] ?? 0)); ?>
                </div>
                <?php endif; ?>

                <div class="form-group">
                    <label>Barcode / Artikelnummer</label>
                    <input type="text" name="scan_code" id="scan_code" autofocus required placeholder="Artikel scannen">
                </div>
                <div class="form-group">
                    <button class="btn btn-secondary" type="button" id="start-camera-scan">📷 Barcode-Scanner starten</button>
                    <div id="scanner-wrap">
                        <video id="scanner-video" playsinline autoplay muted></video>
                        <div id="scanner-hint">Kamera auf den Artikel-Barcode richten…</div>
                    </div>
                </div>
                <div class="form-group">
                    <label for="barcode-image-input">Fallback: Barcode fotografieren</label>
                    <input type="file" id="barcode-image-input" accept="image/*" capture="environment">
                    <img id="image-scan-preview" alt="Barcode Vorschau">
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>Ist-Menge</label>
                        <input type="number" name="qty" min="0" step="0.01" value="1" required>
                    </div>
                    <div class="form-group">
                        <label>Modus</label>
                        <select name="count_mode">
                            <option value="set" selected>Ist-Menge setzen</option>
                            <option value="add">+ hinzuaddieren</option>
                        </select>
                    </div>
                </div>
                <button class="btn btn-primary" type="submit" style="background:#0f766e;border-color:#0f766e;">Zählung speichern</button>
            </form>
            <p class="hint" style="margin-top:12px;">Fortschritt wird sofort gespeichert. Sie können den Scan jederzeit verlassen und später fortsetzen.</p>
            <div style="display:flex;gap:8px;margin-top:10px;">
                <a class="btn btn-secondary" href="?mode=issue" style="flex:1;">Zur Ausgabe</a>
                <?php if ($selectedSessionId > 0): ?>
                <a class="btn btn-secondary" href="../inventur/view.php?id=<?php echo $selectedSessionId; ?>" style="flex:1;">Inventur-Details</a>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        <?php else: ?>
        <form method="post">
            <input type="hidden" name="mode" value="issue">
            <?php if ($mehrlagerAvailable && $mehrlagerWarehouses !== []): ?>
            <div class="form-group">
                <label>Ausgabelager</label>
                <select name="warehouse_id" required>
                    <?php foreach ($mehrlagerWarehouses as $w): ?>
                    <option value="<?php echo (int) $w['id']; ?>" <?php echo $selectedWarehouseId === (int) $w['id'] ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars(($w['code'] ?? '') . ' · ' . ($w['name'] ?? '')); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php endif; ?>
            <div class="form-group">
                <label>Ausfolgeschein</label>
                <select name="issue_slip_id" required>
                    <option value="">- wählen -</option>
                    <?php foreach ($openSlips as $s): ?>
                        <option value="<?php echo (int)$s['id']; ?>" <?php echo $selectedSlipId === (int)$s['id'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($s['issue_slip_number'] . ' | ' . ($s['project_name'] ?? '-') . ' | ' . ($s['company_name'] ?? '-') . ' | ' . $s['status']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label>Scan-Code (Barcode vom Ausfolgeschein)</label>
                <input type="text" name="scan_code" id="scan_code" autofocus required placeholder="Barcode scannen">
            </div>
            <div class="form-group">
                <button class="btn btn-secondary" type="button" id="start-camera-scan">📷 Barcode-Scanner starten</button>
                <div id="scanner-wrap">
                    <video id="scanner-video" playsinline autoplay muted></video>
                    <div id="scanner-hint">Kamera auf den Barcode am Ausfolgeschein richten…</div>
                </div>
            </div>
            <div class="form-group">
                <label for="barcode-image-input">Fallback: Barcode fotografieren (wenn Live-Scanner nicht verfügbar)</label>
                <input type="file" id="barcode-image-input" accept="image/*" capture="environment">
                <img id="image-scan-preview" alt="Barcode Vorschau">
            </div>
            <div class="form-group">
                <label>Menge</label>
                <input type="number" name="qty" min="0.01" step="0.01" value="1">
            </div>
            <button class="btn btn-primary" type="submit">Ausgabe buchen</button>
        </form>
        <?php endif; ?>
    </div>
    <div class="card">
        <h3 style="margin-top:0;">🔎 Scanner-Diagnose</h3>
        <div id="scanner-diagnostics" style="font-size:14px;line-height:1.5;">
            <div><strong>Browser:</strong> <span id="diag-browser">-</span></div>
            <div><strong>HTTPS/secure context:</strong> <span id="diag-secure">-</span></div>
            <div><strong>mediaDevices:</strong> <span id="diag-media">-</span></div>
            <div><strong>BarcodeDetector:</strong> <span id="diag-detector">-</span></div>
            <div><strong>ZXing geladen:</strong> <span id="diag-zxing">-</span></div>
            <div><strong>Kamerastatus:</strong> <span id="diag-camera">-</span></div>
            <div><strong>Letzter Fehler:</strong> <span id="diag-error">-</span></div>
        </div>
    </div>
    <div class="card">
        <a href="../../index.php">← Dashboard</a>
    </div>
</div>
<script>
(() => {
    const startBtn = document.getElementById('start-camera-scan');
    const wrap = document.getElementById('scanner-wrap');
    const video = document.getElementById('scanner-video');
    const hint = document.getElementById('scanner-hint');
    const scanInput = document.getElementById('scan_code');
    const imageInput = document.getElementById('barcode-image-input');
    const imagePreview = document.getElementById('image-scan-preview');
    const diagBrowser = document.getElementById('diag-browser');
    const diagSecure = document.getElementById('diag-secure');
    const diagMedia = document.getElementById('diag-media');
    const diagDetector = document.getElementById('diag-detector');
    const diagZxing = document.getElementById('diag-zxing');
    const diagCamera = document.getElementById('diag-camera');
    const diagError = document.getElementById('diag-error');
    if (!startBtn || !wrap || !video || !hint || !scanInput) return;

    let stream = null;
    let timer = null;
    let detector = null;
    let zxingReader = null;
    let lastError = '-';

    function setDiag(el, value) {
        if (el) el.textContent = value;
    }

    function updateDiagnostics() {
        setDiag(diagBrowser, navigator.userAgent || '-');
        setDiag(diagSecure, window.isSecureContext ? 'ja' : 'nein');
        setDiag(diagMedia, (navigator.mediaDevices && navigator.mediaDevices.getUserMedia) ? 'verfügbar' : 'nicht verfügbar');
        setDiag(diagDetector, ('BarcodeDetector' in window) ? 'verfügbar' : 'nicht verfügbar');
        setDiag(diagZxing, (window.ZXing && window.ZXing.BrowserMultiFormatReader) ? 'ja' : 'nein');
        setDiag(diagCamera, stream ? 'aktiv' : 'inaktiv');
        setDiag(diagError, lastError || '-');
    }

    async function stopScanner() {
        if (timer) {
            clearInterval(timer);
            timer = null;
        }
        if (zxingReader) {
            try {
                zxingReader.reset();
            } catch (e) {}
            zxingReader = null;
        }
        if (stream) {
            stream.getTracks().forEach(t => t.stop());
            stream = null;
        }
        wrap.style.display = 'none';
        startBtn.textContent = '📷 Barcode-Scanner starten';
        updateDiagnostics();
    }

    async function startScanner() {
        try {
            if (stream) {
                await stopScanner();
                return;
            }
            lastError = '-';
            if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
                throw new Error('getUserMedia nicht verfügbar (meist wegen fehlendem HTTPS).');
            }
            stream = await navigator.mediaDevices.getUserMedia({
                video: { facingMode: { ideal: 'environment' } },
                audio: false
            });
            video.srcObject = stream;
            wrap.style.display = 'block';
            startBtn.textContent = '⏹ Scanner stoppen';

            if ('BarcodeDetector' in window) {
                detector = new BarcodeDetector({ formats: ['code_128', 'ean_13', 'ean_8', 'code_39', 'codabar', 'upc_a', 'upc_e'] });
                timer = setInterval(async () => {
                    if (!video.videoWidth || !video.videoHeight) return;
                    try {
                        const barcodes = await detector.detect(video);
                        if (barcodes && barcodes.length > 0 && barcodes[0].rawValue) {
                            scanInput.value = String(barcodes[0].rawValue).trim();
                            hint.textContent = 'Barcode erkannt.';
                            await stopScanner();
                            scanInput.focus();
                        }
                    } catch (e) {
                        hint.textContent = 'Suche Barcode...';
                    }
                }, 350);
            } else {
                if (!window.ZXing || !window.ZXing.BrowserMultiFormatReader) {
                    hint.textContent = 'Scanner-Bibliothek konnte nicht geladen werden. Bitte Hardware-Scanner verwenden.';
                    lastError = 'ZXing Bibliothek nicht verfügbar';
                    updateDiagnostics();
                    return;
                }
                hint.textContent = 'Suche Barcode (ZXing-Fallback)...';
                zxingReader = new window.ZXing.BrowserMultiFormatReader();
                zxingReader.decodeFromVideoDevice(null, video, (result, err) => {
                    if (result && result.text) {
                        scanInput.value = String(result.text).trim();
                        hint.textContent = 'Barcode erkannt.';
                        stopScanner();
                        scanInput.focus();
                        return;
                    }
                    if (err && err.name && err.name !== 'NotFoundException') {
                        hint.textContent = 'Scanner aktiv, bitte Kamera ruhig halten.';
                    }
                });
            }
            updateDiagnostics();
        } catch (e) {
            hint.textContent = 'Kamera konnte nicht gestartet werden. Bitte Berechtigung prüfen.';
            lastError = (e && e.message) ? e.message : 'Unbekannter Startfehler';
            updateDiagnostics();
            await stopScanner();
        }
    }

    startBtn.addEventListener('click', startScanner);
    window.addEventListener('beforeunload', stopScanner);

    if (imageInput && imagePreview) {
        imageInput.addEventListener('change', async (e) => {
            const file = e.target.files && e.target.files[0] ? e.target.files[0] : null;
            if (!file) return;
            try {
                const objectUrl = URL.createObjectURL(file);
                imagePreview.src = objectUrl;
                imagePreview.style.display = 'block';

                const img = new Image();
                img.src = objectUrl;
                await new Promise((resolve, reject) => {
                    img.onload = resolve;
                    img.onerror = reject;
                });

                if (!window.ZXing || !window.ZXing.BrowserMultiFormatReader) {
                    throw new Error('ZXing nicht verfügbar.');
                }
                const reader = new window.ZXing.BrowserMultiFormatReader();
                const result = await reader.decodeFromImageElement(img);
                if (!result || !result.text) {
                    throw new Error('Kein Barcode im Bild gefunden.');
                }
                scanInput.value = String(result.text).trim();
                hint.textContent = 'Barcode aus Foto erkannt.';
                lastError = '-';
                updateDiagnostics();
                scanInput.focus();
                URL.revokeObjectURL(objectUrl);
            } catch (err) {
                lastError = (err && err.message) ? err.message : 'Foto-Scan fehlgeschlagen';
                hint.textContent = 'Foto-Scan fehlgeschlagen. Bitte anderes Bild versuchen.';
                updateDiagnostics();
            }
        });
    }
    updateDiagnostics();
})();
</script>
</body>
</html>
