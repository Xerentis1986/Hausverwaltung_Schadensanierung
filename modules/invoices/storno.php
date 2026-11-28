<?php
/**
 * Rechnung stornieren (ohne Zahlungseingang)
 */

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/invoice.class.php';

initDatabase();
Auth::requireLogin();

$invoiceId = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
if ($invoiceId <= 0) {
    header('Location: index.php?error=' . urlencode('Keine Rechnungs-ID'));
    exit;
}

$invoice = Invoice::getById($invoiceId);
if (!$invoice) {
    header('Location: index.php?error=' . urlencode('Rechnung nicht gefunden'));
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $result = Invoice::cancel($invoiceId, $_POST['reason'] ?? '');
    if ($result['success']) {
        header('Location: view.php?id=' . $invoiceId . '&success=' . urlencode('Rechnung wurde storniert.'));
        exit;
    }
    $error = $result['message'] ?? 'Stornierung fehlgeschlagen.';
}

$canCancel = $invoice['status'] !== 'cancelled' && floatval($invoice['paid_amount'] ?? 0) <= 0;
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <title>Rechnung stornieren - CRM & ERP</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
</head>
<body>
    <?php include __DIR__ . '/../../templates/header.php'; ?>
    <?php include __DIR__ . '/../../templates/navigation.php'; ?>

    <main class="main-content">
        <div class="page-header">
            <h1>Rechnung stornieren</h1>
            <a href="view.php?id=<?php echo $invoiceId; ?>" class="btn btn-secondary">← Zurück</a>
        </div>

        <?php if ($error): ?>
            <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>

        <?php if (!$canCancel): ?>
            <div class="alert alert-error">
                Diese Rechnung kann hier nicht storniert werden
                (bereits Zahlungseingang oder bereits storniert).
                Bei gebuchten Zahlungen bitte eine <a href="credit_note_create.php?id=<?php echo $invoiceId; ?>">Gutschrift</a> erstellen.
            </div>
        <?php else: ?>
            <div class="form-section" style="max-width: 560px;">
                <p>Rechnung <strong><?php echo htmlspecialchars($invoice['invoice_number']); ?></strong>,
                    Betrag <?php echo number_format($invoice['total_amount'], 2, ',', '.'); ?> €</p>
                <p class="hint">Die Rechnung wird auf den Status „Storniert“ gesetzt und fließt nicht mehr in offene Posten ein.</p>
                <form method="post" action="">
                    <input type="hidden" name="id" value="<?php echo $invoiceId; ?>">
                    <div class="form-group">
                        <label for="reason">Grund (optional)</label>
                        <textarea id="reason" name="reason" rows="3" placeholder="z. B. Doppelte Rechnung, Kundenstorno vor Zahlung"></textarea>
                    </div>
                    <button type="submit" class="btn btn-danger" onclick="return confirm('Rechnung wirklich stornieren?');">Stornieren</button>
                    <a href="view.php?id=<?php echo $invoiceId; ?>" class="btn btn-secondary">Abbrechen</a>
                </form>
            </div>
        <?php endif; ?>
    </main>

    <?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
