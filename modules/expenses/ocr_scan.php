<?php
/**
 * Beleg hochladen → OCR → Vorbefüllung der Ausgabenmaske (Prüfschritt)
 */

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/ocr_helper.php';

try {
    initDatabase();
} catch (Exception $e) {
    die('<h2>Datenbank-Fehler</h2><p>' . htmlspecialchars($e->getMessage()) . '</p>');
}

Auth::requireLogin();

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_FILES['receipt']['tmp_name'])) {
    $uploadDir = __DIR__ . '/../../uploads/receipts/';
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0755, true);
    }

    $filename = 'ocr_' . time() . '_' . preg_replace('/[^a-zA-Z0-9._-]/', '', basename($_FILES['receipt']['name']));
    $targetPath = $uploadDir . $filename;

    if (!move_uploaded_file($_FILES['receipt']['tmp_name'], $targetPath)) {
        $error = 'Upload fehlgeschlagen.';
    } else {
        $absolute = $targetPath;
        $parsed = expense_ocr_scan_file($absolute);
        $rel = 'uploads/receipts/' . $filename;

        $iban = trim((string) ($parsed['iban'] ?? ''));
        $notes = $iban !== '' ? 'IBAN laut Beleg: ' . $iban : '';

        $_SESSION['expense_ocr_pending'] = [
            'receipt_path' => $rel,
            'amount' => $parsed['amount'],
            'total_amount' => $parsed['total_amount'] ?? null,
            'tax_amount' => $parsed['tax_amount'] ?? null,
            'tax_rate' => $parsed['tax_rate'] ?? null,
            'expense_date' => $parsed['date'] ?? date('Y-m-d'),
            'supplier_name' => $parsed['supplier'],
            'supplier_vat_id' => $parsed['supplier_vat_id'] ?? null,
            'receipt_number' => $parsed['receipt_number'] ?? null,
            'payment_method' => $parsed['payment_method'] ?? null,
            'notes' => $notes !== '' ? $notes : null,
            'ocr_data' => json_encode(array_merge($parsed, ['raw' => substr($parsed['raw_text'] ?? '', 0, 4000)])),
            'ocr_confidence' => $parsed['confidence'] ?? 0,
            'engine' => $parsed['engine'] ?? 'none',
            'ai_used' => !empty($parsed['ai_used']),
            'ai_error' => $parsed['ai_error'] ?? null,
        ];

        header('Location: form.php?from_ocr=1');
        exit;
    }
}

?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <title>Beleg scannen (OCR)</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
</head>
<body>
    <?php include __DIR__ . '/../../templates/header.php'; ?>
    <?php include __DIR__ . '/../../templates/navigation.php'; ?>

    <main class="main-content">
        <div class="page-header">
            <h1>Beleg scannen</h1>
            <a href="form.php" class="btn btn-secondary">Zur Ausgabe ohne OCR</a>
        </div>

        <?php if ($error): ?>
            <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>

        <div class="form-section" style="max-width: 520px;">
            <p class="hint">Laden Sie einen Beleg als Bild oder PDF hoch. Helix wertet Lieferant, UID, Belegnummer, Rechnungsdatum, Beträge und Zahlungsart aus. Anschließend können Sie alle Felder prüfen und korrigieren.</p>
            <form method="post" enctype="multipart/form-data">
                <div class="form-group">
                    <label for="receipt">Belegdatei *</label>
                    <input type="file" id="receipt" name="receipt" accept="image/*,.pdf,.tif,.tiff" required>
                </div>
                <button type="submit" class="btn btn-primary">Scannen &amp; zur Prüfung</button>
            </form>
        </div>
    </main>

    <?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
