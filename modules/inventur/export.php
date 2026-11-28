<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/inventur_bootstrap.php';
require_once __DIR__ . '/../settings/settings.class.php';
inventur_bootstrap();

$sessionId = (int) ($_GET['id'] ?? 0);
$session = InventurService::getSession($sessionId);
if (!$session) {
    header('Location: index.php?error=' . urlencode('Inventur nicht gefunden.'));
    exit;
}

$format = strtolower(trim((string) ($_GET['format'] ?? 'csv')));
$filter = trim((string) ($_GET['filter'] ?? ''));
$lines = InventurService::getLines($sessionId, ['filter' => $filter]);
$progress = InventurService::getProgress($sessionId);
$company = Settings::getCompanyData();
$safeNumber = preg_replace('/[^A-Za-z0-9_-]+/', '_', (string) $session['number']);

if ($format === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="inventur_' . $safeNumber . '_' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fprintf($out, "\xEF\xBB\xBF");
    fputcsv($out, [
        'Inventur', 'Name', 'Typ', 'Status', 'Stichtag',
        'Art.-Nr.', 'Bezeichnung', 'Barcode', 'Lagerort',
        'Soll', 'Ist', 'Differenz', 'Gezählt', 'Gezählt von', 'Gezählt am', 'Notiz',
    ], ';');

    foreach ($lines as $line) {
        $expected = (float) ($line['expected_qty'] ?? 0);
        $counted = !empty($line['is_counted']) ? (float) ($line['counted_qty'] ?? 0) : null;
        $diff = $counted !== null ? ($counted - $expected) : '';
        fputcsv($out, [
            $session['number'],
            $session['name'],
            InventurService::typeLabel((string) $session['type']),
            InventurService::statusLabel((string) $session['status']),
            $session['stock_date'] ?? '',
            $line['article_number'] ?? '',
            $line['article_name'] ?? '',
            $line['barcode'] ?? '',
            $line['storage_location'] ?? '',
            number_format($expected, 2, ',', ''),
            $counted !== null ? number_format($counted, 2, ',', '') : '',
            $diff !== '' ? number_format((float) $diff, 2, ',', '') : '',
            !empty($line['is_counted']) ? 'ja' : 'nein',
            $line['counted_by_name'] ?? '',
            $line['counted_at'] ?? '',
            $line['notes'] ?? '',
        ], ';');
    }
    fclose($out);
    exit;
}

// PDF
$tcpdfPath = __DIR__ . '/../../vendor/tcpdf/tcpdf.php';
if (!file_exists($tcpdfPath)) {
    header('Location: view.php?id=' . $sessionId . '&error=' . urlencode('PDF-Engine (TCPDF) nicht installiert.'));
    exit;
}
require_once $tcpdfPath;

class InventurPdf extends TCPDF
{
    public $footerCompanyName = 'Lutrax CRM';
    public $footerExportedAt = '';

    public function Footer()
    {
        $this->SetY(-12);
        $this->SetFont('helvetica', '', 7);
        $this->SetTextColor(100, 100, 100);
        $this->Cell(0, 3.5, (string) $this->footerCompanyName, 0, 0, 'L');
        $this->Cell(0, 3.5, 'Seite ' . $this->getAliasNumPage() . ' / ' . $this->getAliasNbPages(), 0, 1, 'R');
        $this->SetX(10);
        $this->Cell(0, 3.5, (string) $this->footerExportedAt, 0, 0, 'L');
    }
}

$pdf = new InventurPdf('L', 'mm', 'A4', true, 'UTF-8', false);
$pdf->SetCreator('Lutrax CRM');
$pdf->SetAuthor((string) ($company['name'] ?? 'Lutrax CRM'));
$pdf->SetTitle('Inventur ' . (string) $session['number']);
$pdf->setPrintHeader(false);
$pdf->setPrintFooter(true);
$pdf->footerCompanyName = (string) ($company['name'] ?? 'Lutrax CRM');
$pdf->footerExportedAt = 'Exportiert am ' . date('d.m.Y H:i');
$pdf->SetMargins(10, 10, 10);
$pdf->SetAutoPageBreak(true, 16);
$pdf->AddPage();

$pdf->SetFont('helvetica', 'B', 11);
$pdf->Cell(0, 6, strtoupper((string) ($company['name'] ?? '')), 0, 1, 'L');
$pdf->SetFont('helvetica', '', 8);
$pdf->Cell(0, 5, trim((string) ($company['street'] ?? '') . ', ' . (string) ($company['zip'] ?? '') . ' ' . (string) ($company['city'] ?? '')), 0, 1, 'L');
$pdf->Ln(1);

$pdf->SetFont('helvetica', 'B', 14);
$pdf->SetTextColor(15, 118, 110);
$pdf->Cell(0, 8, 'INVENTUR ' . (string) $session['number'], 0, 1, 'L');
$pdf->SetTextColor(0, 0, 0);
$pdf->SetFont('helvetica', '', 9);
$pdf->Cell(0, 5, (string) $session['name']
    . ' | ' . InventurService::typeLabel((string) $session['type'])
    . ' | Status: ' . InventurService::statusLabel((string) $session['status'])
    . ' | Stichtag: ' . (!empty($session['stock_date']) ? date('d.m.Y', strtotime((string) $session['stock_date'])) : '–'), 0, 1, 'L');
$pdf->Cell(0, 5, 'Gezählt: ' . (int) $progress['counted'] . ' / ' . (int) $progress['total']
    . ' | Offen: ' . (int) $progress['open']
    . ' | Differenzen: ' . (int) $progress['with_diff'], 0, 1, 'L');
$pdf->Ln(2);

$pdf->SetFont('helvetica', 'B', 8);
$pdf->SetFillColor(15, 118, 110);
$pdf->SetTextColor(255, 255, 255);
$w = [28, 70, 28, 28, 22, 22, 22, 40];
$headers = ['Art.-Nr.', 'Bezeichnung', 'Barcode', 'Lagerort', 'Soll', 'Ist', 'Diff', 'Gezählt von'];
foreach ($headers as $i => $h) {
    $pdf->Cell($w[$i], 7, $h, 1, $i === count($headers) - 1 ? 1 : 0, 'L', true);
}
$pdf->SetTextColor(0, 0, 0);
$pdf->SetFont('helvetica', '', 8);

foreach ($lines as $line) {
    $expected = (float) ($line['expected_qty'] ?? 0);
    $counted = !empty($line['is_counted']) ? (float) ($line['counted_qty'] ?? 0) : null;
    $diff = $counted !== null ? ($counted - $expected) : null;
    if ($diff !== null && abs($diff) > 0.0001) {
        $pdf->SetFillColor(255, 243, 224);
        $fill = true;
    } elseif ($counted !== null) {
        $pdf->SetFillColor(236, 253, 245);
        $fill = true;
    } else {
        $fill = false;
    }

    $cells = [
        mb_substr((string) ($line['article_number'] ?? ''), 0, 18),
        mb_substr((string) ($line['article_name'] ?? ''), 0, 42),
        mb_substr((string) ($line['barcode'] ?? ''), 0, 18),
        mb_substr((string) ($line['storage_location'] ?? ''), 0, 16),
        InventurService::fmtQty($expected),
        $counted !== null ? InventurService::fmtQty($counted) : '–',
        $diff !== null ? (($diff > 0 ? '+' : '') . InventurService::fmtQty($diff)) : '–',
        mb_substr((string) ($line['counted_by_name'] ?? ''), 0, 22),
    ];
    foreach ($cells as $i => $val) {
        $align = $i >= 4 && $i <= 6 ? 'R' : 'L';
        $pdf->Cell($w[$i], 6, $val, 1, $i === count($cells) - 1 ? 1 : 0, $align, $fill);
    }
}

$pdf->Output('inventur_' . $safeNumber . '.pdf', 'D');
exit;
