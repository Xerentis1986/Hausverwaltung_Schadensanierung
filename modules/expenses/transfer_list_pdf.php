<?php
/**
 * Überweisungsliste als PDF (Lutrax-Stil)
 */

if (!ob_get_level()) {
    ob_start();
}

ini_set('display_errors', '0');
error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);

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

function transferPdfFmtEuro($value): string {
    return number_format(floatval($value), 2, ',', '.') . ' €';
}

function transferPdfFmtDate(?string $value): string {
    if ($value === null || $value === '') {
        return '–';
    }
    return date('d.m.Y', strtotime($value));
}

function transferPdfPaymentPurpose(array $group): string {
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

function transferPdfCompactMeta(TCPDF $pdf, array $rows): void
{
    $pdf->SetFont('helvetica', '', 7);
    $colWidth = 88;
    $lineHeight = 4.2;
    $startX = 15.0;
    $startY = $pdf->GetY();
    $left = array_slice($rows, 0, (int) ceil(count($rows) / 2));
    $right = array_slice($rows, (int) ceil(count($rows) / 2));

    foreach ($left as $index => $row) {
        $y = $startY + ($index * $lineHeight);
        $pdf->SetXY($startX, $y);
        $pdf->SetTextColor(120, 120, 120);
        $pdf->Cell(28, $lineHeight, (string) ($row[0] ?? ''), 0, 0, 'L');
        $pdf->SetTextColor(30, 30, 30);
        $pdf->Cell($colWidth - 28, $lineHeight, (string) ($row[1] ?? '—'), 0, 0, 'L');
    }

    foreach ($right as $index => $row) {
        $y = $startY + ($index * $lineHeight);
        $pdf->SetXY($startX + $colWidth + 4, $y);
        $pdf->SetTextColor(120, 120, 120);
        $pdf->Cell(28, $lineHeight, (string) ($row[0] ?? ''), 0, 0, 'L');
        $pdf->SetTextColor(30, 30, 30);
        $pdf->Cell($colWidth - 28, $lineHeight, (string) ($row[1] ?? '—'), 0, 0, 'L');
    }

    $rowsCount = max(count($left), count($right));
    $pdf->SetY($startY + ($rowsCount * $lineHeight) + 1);
}

function transferPdfSectionHeading(TCPDF $pdf, string $title): void
{
    $pdf->SetFillColor(240, 240, 240);
    $pdf->SetTextColor(35, 35, 35);
    $pdf->SetFont('helvetica', 'B', 7);
    $pdf->Cell(0, 5.5, ' ' . $title, 0, 1, 'L', true);
}

function transferPdfSupplierMetaLine(array $group): string
{
    $parts = [];
    $map = [
        'Nr.' => $group['supplier_number'] ?? '',
        'UID' => $group['vat_id'] ?? '',
        'Bank' => $group['bank_name'] ?? '',
        'IBAN' => $group['iban'] ?? '',
        'BIC' => $group['bic'] ?? '',
    ];
    foreach ($map as $label => $value) {
        $value = trim((string) $value);
        if ($value !== '') {
            $parts[] = $label . ' ' . $value;
        }
    }
    $purpose = transferPdfPaymentPurpose($group);
    if ($purpose !== '') {
        $parts[] = 'VZ ' . $purpose;
    }
    return $parts !== [] ? implode(' · ', $parts) : '—';
}

$statusLabels = ['draft' => 'Entw.', 'approved' => 'Genehm.'];
$statusFilterLabel = match ($filters['status']) {
    'approved' => 'Nur genehmigt',
    'draft' => 'Nur Entwürfe',
    default => 'Genehmigt + Entwürfe',
};

$tcpdfPath = __DIR__ . '/../../vendor/tcpdf/tcpdf.php';
if (!file_exists($tcpdfPath)) {
    die('TCPDF nicht installiert.');
}
require_once $tcpdfPath;
require_once __DIR__ . '/../documents/pdf_branding.php';

$pdf = new MYPDF('P', 'mm', 'A4', true, 'UTF-8', false);
$pdf->company = $company;
$pdf->brandRibbonRgb = pdfResolveBrandDarkBlueFromLogo($company);
$pdf->pdfDocType = 'transfer_list';
$pdf->pdfHeaderTitle = 'ÜBERWEISUNGSLISTE';
$pdf->logoAlign = 'right';

$pdf->SetCreator((string) ($company['name'] ?? 'CRM'));
$pdf->SetAuthor((string) ($company['name'] ?? 'CRM'));
$pdf->SetTitle('Überweisungsliste ' . date('Y-m-d'));
$pdf->setPrintHeader(true);
$pdf->setPrintFooter(true);
$pdf->SetMargins(15, 15, 15);
$pdf->SetAutoPageBreak(true, 28);
$pdf->AddPage();

$pdf->SetY(50);
transferPdfSectionHeading($pdf, 'ÜBERSICHT');

$dateRange = 'Alle Daten';
if ($filters['date_from'] !== '' || $filters['date_to'] !== '') {
    $from = $filters['date_from'] !== '' ? transferPdfFmtDate($filters['date_from']) : '…';
    $to = $filters['date_to'] !== '' ? transferPdfFmtDate($filters['date_to']) : '…';
    $dateRange = $from . ' – ' . $to;
}

transferPdfCompactMeta($pdf, [
    ['Erstellt am', date('d.m.Y H:i')],
    ['Statusfilter', $statusFilterLabel],
    ['Rechnungszeitraum', $dateRange],
    ['Lieferanten', (string) count($groups)],
    ['Rechnungen', (string) $invoiceCount],
    ['Gesamtbetrag', transferPdfFmtEuro($grandTotal)],
]);

if ($groups === []) {
    $pdf->Ln(2);
    $pdf->SetFont('helvetica', '', 8);
    $pdf->SetTextColor(100, 100, 100);
    $pdf->MultiCell(0, 4, 'Keine offenen Überweisungs-Ausgaben für die gewählten Filter.', 0, 'L');
} else {
    foreach ($groups as $group) {
        if ($pdf->GetY() > 255) {
            $pdf->AddPage();
            $pdf->SetY(50);
        }

        $pdf->Ln(2);
        transferPdfSectionHeading($pdf, mb_strtoupper((string) ($group['supplier_name'] ?? 'Unbekannt'), 'UTF-8'));

        $pdf->SetFont('helvetica', '', 6.5);
        $pdf->SetTextColor(80, 80, 80);
        $pdf->MultiCell(0, 3.2, transferPdfSupplierMetaLine($group), 0, 'L');
        $pdf->SetTextColor(30, 30, 30);

        if (trim((string) ($group['iban'] ?? '')) === '') {
            $pdf->SetFont('helvetica', 'B', 6.5);
            $pdf->SetTextColor(180, 83, 9);
            $pdf->MultiCell(0, 3.2, 'Hinweis: Keine IBAN hinterlegt.', 0, 'L');
            $pdf->SetTextColor(30, 30, 30);
        }

        $table = '<table border="0" cellpadding="1.5" cellspacing="0" width="100%" style="border-collapse:collapse;line-height:1.15;">';
        $table .= '<thead><tr style="background-color:#f1f5f9;color:#475569;font-size:6.5px;">';
        $table .= '<th width="13%" align="left"><b>Rechnung</b></th>';
        $table .= '<th width="11%" align="left"><b>Ausgabe</b></th>';
        $table .= '<th width="10%" align="left"><b>Datum</b></th>';
        $table .= '<th width="30%" align="left"><b>Beschreibung</b></th>';
        $table .= '<th width="8%" align="right"><b>Status</b></th>';
        $table .= '<th width="9%" align="right"><b>Netto</b></th>';
        $table .= '<th width="8%" align="right"><b>MwSt.</b></th>';
        $table .= '<th width="11%" align="right"><b>Brutto</b></th>';
        $table .= '</tr></thead><tbody>';

        foreach ($group['items'] as $item) {
            $status = $statusLabels[$item['status'] ?? ''] ?? ($item['status'] ?? '');
            $description = (string) ($item['description'] ?? '');
            if (mb_strlen($description) > 55) {
                $description = mb_substr($description, 0, 52) . '…';
            }
            $table .= '<tr style="font-size:6.5px;border-bottom:1px solid #eef2f7;">';
            $table .= '<td>' . htmlspecialchars((string) ($item['receipt_number'] ?? '–')) . '</td>';
            $table .= '<td>' . htmlspecialchars((string) ($item['expense_number'] ?? '–')) . '</td>';
            $table .= '<td>' . htmlspecialchars(transferPdfFmtDate($item['expense_date'] ?? null)) . '</td>';
            $table .= '<td>' . htmlspecialchars($description) . '</td>';
            $table .= '<td align="right">' . htmlspecialchars((string) $status) . '</td>';
            $table .= '<td align="right">' . htmlspecialchars(transferPdfFmtEuro($item['amount'] ?? 0)) . '</td>';
            $table .= '<td align="right">' . htmlspecialchars(transferPdfFmtEuro($item['tax_amount'] ?? 0)) . '</td>';
            $table .= '<td align="right"><b>' . htmlspecialchars(transferPdfFmtEuro($item['total_amount'] ?? 0)) . '</b></td>';
            $table .= '</tr>';
        }

        $table .= '<tr style="background-color:#f8fafc;font-size:7px;font-weight:bold;">';
        $table .= '<td colspan="7" align="right">Summe</td>';
        $table .= '<td align="right">' . htmlspecialchars(transferPdfFmtEuro($group['total'] ?? 0)) . '</td>';
        $table .= '</tr></tbody></table>';

        $pdf->writeHTML($table, true, false, true, false, '');
    }

    if ($pdf->GetY() > 265) {
        $pdf->AddPage();
        $pdf->SetY(50);
    }
    $pdf->Ln(2);
    $pdf->SetFillColor(236, 253, 245);
    $pdf->SetDrawColor(134, 239, 172);
    $pdf->SetFont('helvetica', 'B', 9);
    $pdf->SetTextColor(22, 101, 52);
    $pdf->Cell(130, 7, 'Gesamtsumme aller Überweisungen', 1, 0, 'L', true);
    $pdf->Cell(50, 7, transferPdfFmtEuro($grandTotal), 1, 1, 'R', true);
}

$pdf->Output('ueberweisungsliste_' . date('Y-m-d') . '.pdf', 'I');
exit;
