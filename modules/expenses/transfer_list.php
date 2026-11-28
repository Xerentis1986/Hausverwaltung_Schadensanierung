<?php
/**
 * Überweisungsliste – offene Ausgaben (Eingangsrechnungen) gruppiert nach Lieferant
 */

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/expense.class.php';
require_once __DIR__ . '/../settings/settings.class.php';

initDatabase();
Auth::requireLogin();

$filters = [
    'status' => $_GET['status'] ?? 'approved',
    'date_from' => trim((string) ($_GET['date_from'] ?? '')),
    'date_to' => trim((string) ($_GET['date_to'] ?? '')),
];

$rows = Expense::getUnpaidBankTransfers($filters);
$groups = Expense::groupTransferListBySupplier($rows);
$grandTotal = array_reduce($groups, static function ($sum, $group) {
    return $sum + floatval($group['total'] ?? 0);
}, 0.0);
$invoiceCount = count($rows);
$company = Settings::getCompanyData();

function transferFmtEuro($value): string {
    return number_format(floatval($value), 2, ',', '.') . ' €';
}

function transferFmtDate(?string $value): string {
    if ($value === null || $value === '') {
        return '–';
    }
    return date('d.m.Y', strtotime($value));
}

function transferPaymentPurpose(array $group): string {
    $parts = [];
    foreach ($group['items'] as $item) {
        $ref = trim((string) ($item['receipt_number'] ?? ''));
        if ($ref === '') {
            $ref = trim((string) ($item['expense_number'] ?? ''));
        }
        if ($ref !== '') {
            $parts[] = $ref;
        }
    }
    $parts = array_values(array_unique($parts));
    if ($parts === []) {
        return 'Rechnungen ' . ($group['supplier_name'] ?? '');
    }
    return implode(', ', $parts);
}

if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="ueberweisungsliste_' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fprintf($out, "\xEF\xBB\xBF");
    fputcsv($out, [
        'Lieferant', 'Lieferanten-Nr.', 'Bank', 'IBAN', 'BIC', 'UID',
        'Rechnungs-Nr.', 'Ausgaben-Nr.', 'Rechnungsdatum', 'Beschreibung', 'Status',
        'Netto', 'MwSt.', 'Brutto', 'Verwendungszweck (Sammel)', 'Summe Lieferant',
    ], ';');

    foreach ($groups as $group) {
        $purpose = transferPaymentPurpose($group);
        $itemCount = count($group['items']);
        foreach ($group['items'] as $index => $item) {
            fputcsv($out, [
                $group['supplier_name'],
                $group['supplier_number'] ?? '',
                $group['bank_name'] ?? '',
                $group['iban'] ?? '',
                $group['bic'] ?? '',
                $group['vat_id'] ?? '',
                $item['receipt_number'] ?? '',
                $item['expense_number'] ?? '',
                $item['expense_date'] ?? '',
                $item['description'] ?? '',
                $item['status'] ?? '',
                number_format(floatval($item['amount'] ?? 0), 2, '.', ''),
                number_format(floatval($item['tax_amount'] ?? 0), 2, '.', ''),
                number_format(floatval($item['total_amount'] ?? 0), 2, '.', ''),
                $index === 0 ? $purpose : '',
                $index === $itemCount - 1 ? number_format(floatval($group['total']), 2, '.', '') : '',
            ], ';');
        }
    }

    fputcsv($out, ['', '', '', '', '', '', '', '', '', '', '', '', '', number_format($grandTotal, 2, '.', ''), 'Gesamtsumme', ''], ';');
    fclose($out);
    exit;
}

$statusLabels = ['draft' => 'Entwurf', 'approved' => 'Genehmigt'];
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Überweisungsliste - Ausgaben &amp; ER</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <style>
        .transfer-toolbar { display: flex; flex-wrap: wrap; gap: 0.75rem; align-items: flex-end; margin-bottom: 1.25rem; }
        .transfer-toolbar .form-group { margin: 0; }
        .transfer-summary { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 0.75rem; margin-bottom: 1.25rem; }
        .transfer-summary-card { background: #f8f9fa; border: 1px solid #e5e7eb; border-radius: 8px; padding: 0.85rem 1rem; }
        .transfer-summary-card strong { display: block; font-size: 1.15rem; margin-top: 0.25rem; }
        .transfer-group { margin-bottom: 1.5rem; border: 1px solid #dbe3ea; border-radius: 10px; overflow: hidden; background: #fff; }
        .transfer-group-head { background: #f1f5f9; padding: 1rem 1.1rem; border-bottom: 1px solid #dbe3ea; }
        .transfer-group-head h2 { margin: 0 0 0.65rem; font-size: 1.05rem; }
        .transfer-bank-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 0.5rem 1rem; font-size: 0.92rem; }
        .transfer-bank-grid span { color: #64748b; display: block; font-size: 0.78rem; text-transform: uppercase; letter-spacing: 0.04em; }
        .transfer-warning { margin-top: 0.65rem; padding: 0.55rem 0.75rem; background: #fff7ed; border: 1px solid #fdba74; border-radius: 6px; color: #9a3412; font-size: 0.88rem; }
        .transfer-purpose { margin-top: 0.65rem; font-size: 0.9rem; color: #334155; }
        .transfer-table { width: 100%; border-collapse: collapse; font-size: 0.92rem; }
        .transfer-table th, .transfer-table td { padding: 0.65rem 0.85rem; border-bottom: 1px solid #eef2f7; text-align: left; vertical-align: top; }
        .transfer-table th { background: #fafbfc; font-size: 0.78rem; text-transform: uppercase; letter-spacing: 0.04em; color: #64748b; }
        .transfer-table td.num, .transfer-table th.num { text-align: right; white-space: nowrap; }
        .transfer-group-foot { display: flex; justify-content: space-between; gap: 1rem; padding: 0.85rem 1.1rem; background: #f8fafc; font-weight: 700; }
        .transfer-grand { margin-top: 1rem; padding: 1rem 1.1rem; background: #ecfdf5; border: 1px solid #86efac; border-radius: 10px; display: flex; justify-content: space-between; align-items: center; font-size: 1.05rem; font-weight: 700; }
        .transfer-empty { padding: 2rem; text-align: center; color: #64748b; background: #f8fafc; border-radius: 10px; }
        @media print {
            .sidebar, .top-header, .transfer-no-print, .page-actions { display: none !important; }
            .main-content { margin: 0 !important; padding: 0 !important; }
            .transfer-group { break-inside: avoid; page-break-inside: avoid; }
        }
    </style>
</head>
<body>
    <?php include __DIR__ . '/../../templates/header.php'; ?>
    <?php include __DIR__ . '/../../templates/navigation.php'; ?>

    <main class="main-content">
        <div class="page-header">
            <h1>Überweisungsliste</h1>
            <div class="page-actions transfer-no-print">
                <button type="button" class="btn btn-secondary" onclick="window.print()">Drucken</button>
                <a href="transfer_list_pdf.php?<?php echo htmlspecialchars(http_build_query($filters)); ?>" class="btn btn-secondary" target="_blank" rel="noopener">PDF-Bericht</a>
                <a href="?<?php echo htmlspecialchars(http_build_query(array_merge($filters, ['export' => 'csv']))); ?>" class="btn btn-secondary">CSV exportieren</a>
                <a href="index.php" class="btn btn-secondary">← Ausgaben &amp; ER</a>
            </div>
        </div>

        <p class="transfer-no-print" style="color:#64748b; margin-top:-0.5rem;">
            Offene Eingangsrechnungen mit Zahlungsart <strong>Überweisung</strong>, gruppiert nach Lieferant inkl. Bankverbindung.
        </p>

        <form method="GET" class="transfer-toolbar transfer-no-print">
            <div class="form-group">
                <label>Status</label>
                <select name="status">
                    <option value="approved" <?php echo $filters['status'] === 'approved' ? 'selected' : ''; ?>>Nur genehmigt</option>
                    <option value="draft" <?php echo $filters['status'] === 'draft' ? 'selected' : ''; ?>>Nur Entwürfe</option>
                    <option value="" <?php echo $filters['status'] === '' ? 'selected' : ''; ?>>Genehmigt + Entwürfe</option>
                </select>
            </div>
            <div class="form-group">
                <label>Rechnungsdatum von</label>
                <input type="date" name="date_from" value="<?php echo htmlspecialchars($filters['date_from']); ?>">
            </div>
            <div class="form-group">
                <label>bis</label>
                <input type="date" name="date_to" value="<?php echo htmlspecialchars($filters['date_to']); ?>">
            </div>
            <button type="submit" class="btn btn-primary">Aktualisieren</button>
        </form>

        <div class="transfer-summary">
            <div class="transfer-summary-card">
                <div>Erstellt am</div>
                <strong><?php echo date('d.m.Y H:i'); ?></strong>
            </div>
            <div class="transfer-summary-card">
                <div>Lieferanten</div>
                <strong><?php echo count($groups); ?></strong>
            </div>
            <div class="transfer-summary-card">
                <div>Rechnungen</div>
                <strong><?php echo $invoiceCount; ?></strong>
            </div>
            <div class="transfer-summary-card">
                <div>Gesamtbetrag</div>
                <strong><?php echo transferFmtEuro($grandTotal); ?></strong>
            </div>
        </div>

        <?php if ($groups === []): ?>
            <div class="transfer-empty">Keine offenen Überweisungs-Ausgaben für die gewählten Filter.</div>
        <?php else: ?>
            <?php foreach ($groups as $group): ?>
                <?php
                $missingBank = trim((string) ($group['iban'] ?? '')) === '';
                $purpose = transferPaymentPurpose($group);
                ?>
                <section class="transfer-group">
                    <div class="transfer-group-head">
                        <h2><?php echo htmlspecialchars($group['supplier_name']); ?></h2>
                        <div class="transfer-bank-grid">
                            <div>
                                <span>Lieferanten-Nr.</span>
                                <?php echo htmlspecialchars($group['supplier_number'] ?? '–'); ?>
                            </div>
                            <div>
                                <span>UID</span>
                                <?php echo htmlspecialchars($group['vat_id'] ?? '–'); ?>
                            </div>
                            <div>
                                <span>Bank</span>
                                <?php echo htmlspecialchars($group['bank_name'] ?? '–'); ?>
                            </div>
                            <div>
                                <span>IBAN</span>
                                <?php echo htmlspecialchars($group['iban'] ?? '–'); ?>
                            </div>
                            <div>
                                <span>BIC</span>
                                <?php echo htmlspecialchars($group['bic'] ?? '–'); ?>
                            </div>
                        </div>
                        <?php if ($missingBank): ?>
                            <div class="transfer-warning">Keine Bankverbindung hinterlegt – bitte im Lieferantenstamm ergänzen.</div>
                        <?php endif; ?>
                        <div class="transfer-purpose"><strong>Verwendungszweck (Sammelüberweisung):</strong> <?php echo htmlspecialchars($purpose); ?></div>
                    </div>
                    <table class="transfer-table">
                        <thead>
                            <tr>
                                <th>Rechnungs-Nr.</th>
                                <th>Ausgaben-Nr.</th>
                                <th>Rechnungsdatum</th>
                                <th>Beschreibung</th>
                                <th>Status</th>
                                <th class="num">Netto</th>
                                <th class="num">MwSt.</th>
                                <th class="num">Überweisungsbetrag</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($group['items'] as $item): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($item['receipt_number'] ?? '–'); ?></td>
                                    <td>
                                        <a href="form.php?id=<?php echo (int) $item['id']; ?>"><?php echo htmlspecialchars($item['expense_number'] ?? ''); ?></a>
                                    </td>
                                    <td><?php echo transferFmtDate($item['expense_date'] ?? null); ?></td>
                                    <td><?php echo htmlspecialchars($item['description'] ?? ''); ?></td>
                                    <td><?php echo htmlspecialchars($statusLabels[$item['status'] ?? ''] ?? ($item['status'] ?? '')); ?></td>
                                    <td class="num"><?php echo transferFmtEuro($item['amount'] ?? 0); ?></td>
                                    <td class="num"><?php echo transferFmtEuro($item['tax_amount'] ?? 0); ?></td>
                                    <td class="num"><?php echo transferFmtEuro($item['total_amount'] ?? 0); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <div class="transfer-group-foot">
                        <span><?php echo count($group['items']); ?> Rechnung(en) – Summe für Lieferant</span>
                        <span><?php echo transferFmtEuro($group['total']); ?></span>
                    </div>
                </section>
            <?php endforeach; ?>

            <div class="transfer-grand">
                <span>Gesamtsumme aller Überweisungen</span>
                <span><?php echo transferFmtEuro($grandTotal); ?></span>
            </div>

            <?php if (!empty($company['name'])): ?>
                <p style="margin-top:1rem; color:#64748b; font-size:0.88rem;">
                    Auftraggeber: <?php echo htmlspecialchars($company['name']); ?>
                </p>
            <?php endif; ?>
        <?php endif; ?>
    </main>

    <?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
