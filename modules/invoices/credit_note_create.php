<?php
/**
 * Gutschrift zu einer Rechnung erstellen (bei Zahlungseingang / Ausgleich)
 */

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/invoice.class.php';
require_once __DIR__ . '/credit_note.class.php';
require_once __DIR__ . '/../projects/project.class.php';

initDatabase();
Auth::requireLogin();

$invoiceId = (int)($_GET['id'] ?? $_POST['invoice_id'] ?? 0);
if ($invoiceId <= 0) {
    header('Location: index.php?error=' . urlencode('Keine Rechnungs-ID'));
    exit;
}

$invoice = Invoice::getById($invoiceId);
if (!$invoice) {
    header('Location: index.php?error=' . urlencode('Rechnung nicht gefunden'));
    exit;
}

$existing = CreditNote::getByInvoiceId($invoiceId);
$error = '';
$projects = Project::getProjectsForSelect((int) ($invoice['project_id'] ?? 0) ?: null);
$selectedProjectId = $invoice['project_id'] ?? null;

$paidAmount = floatval($invoice['paid_amount'] ?? 0);
$canCreate = $invoice['status'] !== 'cancelled'
    && empty($existing)
    && ($paidAmount > 0 || in_array($invoice['status'], ['paid', 'partially_paid'], true));

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canCreate) {
    $reason = trim((string)($_POST['reason'] ?? ''));
    $selectedProjectId = isset($_POST['project_id']) && $_POST['project_id'] !== '' ? (int)$_POST['project_id'] : null;
    if ($reason === '') {
        $error = 'Bitte einen Grund angeben.';
    } else {
        $result = CreditNote::createFullFromInvoice($invoiceId, $reason, 'sent', $selectedProjectId);
        if ($result['success']) {
            header('Location: credit_note_view.php?id=' . (int)$result['credit_note_id'] . '&success=' . urlencode('Gutschrift wurde erstellt.'));
            exit;
        }
        $error = $result['message'] ?? 'Erstellung fehlgeschlagen.';
    }
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <title>Gutschrift erstellen - CRM & ERP</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
</head>
<body>
    <?php include __DIR__ . '/../../templates/header.php'; ?>
    <?php include __DIR__ . '/../../templates/navigation.php'; ?>

    <main class="main-content">
        <div class="page-header">
            <h1>Gutschrift erstellen</h1>
            <a href="view.php?id=<?php echo $invoiceId; ?>" class="btn btn-secondary">← Zurück zur Rechnung</a>
        </div>

        <?php if ($error): ?>
            <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>

        <?php if (!$canCreate): ?>
            <div class="alert alert-error">
                <?php if (!empty($existing)): ?>
                    Zu dieser Rechnung existiert bereits eine Gutschrift.
                    <a href="credit_note_view.php?id=<?php echo (int)$existing[0]['id']; ?>">Zur Gutschrift</a>
                <?php elseif ($invoice['status'] === 'cancelled'): ?>
                    Rechnung ist storniert.
                <?php else: ?>
                    Gutschriften sind vorgesehen, wenn bereits Zahlungen zur Rechnung verbucht wurden.
                    Ohne Zahlungseingang können Sie die Rechnung <a href="storno.php?id=<?php echo $invoiceId; ?>">stornieren</a>.
                <?php endif; ?>
            </div>
        <?php else: ?>
            <div class="form-section" style="max-width: 560px;">
                <p>Vollständige Gutschrift zu Rechnung
                    <strong><?php echo htmlspecialchars($invoice['invoice_number']); ?></strong>
                    (<?php echo number_format($invoice['total_amount'], 2, ',', '.'); ?> €,
                    bezahlt <?php echo number_format($paidAmount, 2, ',', '.'); ?> €).</p>
                <p class="hint">Es werden alle Rechnungspositionen als Gutschrift übernommen. Die Summe entspricht der Rechnungssumme inkl. MwSt.</p>
                <form method="post" action="">
                    <input type="hidden" name="invoice_id" value="<?php echo $invoiceId; ?>">
                    <div class="form-group">
                        <label for="project_id">Projektzuordnung (optional)</label>
                        <select id="project_id" name="project_id">
                            <option value="">- Kein Projekt -</option>
                            <?php foreach ($projects as $project): ?>
                                <option value="<?php echo (int)$project['id']; ?>" <?php echo (string)$selectedProjectId === (string)$project['id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($project['project_number'] . ' - ' . $project['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <small class="hint">Standard ist das Projekt der Rechnung; Sie können es bei Bedarf manuell ändern.</small>
                    </div>
                    <div class="form-group">
                        <label for="reason">Grund *</label>
                        <textarea id="reason" name="reason" rows="4" required placeholder="z. B. Retoure, Minderung, Kulanz"></textarea>
                    </div>
                    <button type="submit" class="btn btn-primary">Gutschrift anlegen</button>
                    <a href="view.php?id=<?php echo $invoiceId; ?>" class="btn btn-secondary">Abbrechen</a>
                </form>
            </div>
        <?php endif; ?>
    </main>

    <?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
