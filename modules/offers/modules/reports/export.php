<?php
/**
 * Export-Funktionen für Reports
 * CRM & ERP System
 */

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../settings/settings.class.php';

/**
 * Report exportieren
 */
function exportReport($type, $reportType, $data, $summary, $filters) {
    $company = Settings::getCompanyData();
    $filename = $reportType . '_' . date('Y-m-d_H-i-s');
    
    switch ($type) {
        case 'pdf':
            exportPDF($filename, $reportType, $data, $summary, $filters, $company);
            break;
        case 'excel':
            exportExcel($filename, $reportType, $data, $summary, $filters, $company);
            break;
        case 'csv':
            exportCSV($filename, $reportType, $data, $summary, $filters, $company);
            break;
    }
}

/**
 * PDF Export mit dompdf
 */
function exportPDF($filename, $reportType, $data, $summary, $filters, $company) {
    $html = generatePDFHTML($reportType, $data, $summary, $filters, $company);
    $composerAutoload = __DIR__ . '/../../vendor/autoload.php';
    if (!is_file($composerAutoload)) {
        return exportPDFWithTCPDFFallback($filename, $html);
    }
    require_once $composerAutoload;
    if (!class_exists(\Dompdf\Dompdf::class)) {
        return exportPDFWithTCPDFFallback($filename, $html);
    }
    
    // PDF generieren
    $options = new \Dompdf\Options();
    $options->set('isRemoteEnabled', true);
    $options->set('defaultFont', 'Helvetica');
    $options->set('orientation', 'landscape');
    
    $dompdf = new \Dompdf\Dompdf($options);
    $dompdf->loadHtml($html);
    $dompdf->setPaper('A4', 'landscape');
    $dompdf->render();
    
    $dompdf->stream($filename . '.pdf', ['Attachment' => true]);
    exit;
}

/**
 * Fallback: TCPDF nutzen, wenn Composer/dompdf nicht vorhanden ist.
 */
function exportPDFWithTCPDFFallback($filename, $html) {
    $tcpdfPath = __DIR__ . '/../../vendor/tcpdf/tcpdf.php';
    if (!is_file($tcpdfPath)) {
        header('HTTP/1.1 503 Service Unavailable');
        header('Content-Type: text/plain; charset=UTF-8');
        echo 'PDF-Export ist nicht verfügbar: Weder dompdf (Composer) noch TCPDF gefunden. Bitte `composer install` ausführen oder `vendor/tcpdf` bereitstellen.';
        exit;
    }

    require_once $tcpdfPath;
    $pdf = new TCPDF('L', 'mm', 'A4', true, 'UTF-8');
    $pdf->setPrintHeader(false);
    $pdf->setPrintFooter(false);
    $pdf->SetMargins(10, 10, 10);
    $pdf->AddPage();
    $pdf->writeHTML($html, true, false, true, false, '');
    $pdf->Output($filename . '.pdf', 'D');
    exit;
}

/**
 * PDF HTML generieren
 */
function generatePDFHTML($reportType, $data, $summary, $filters, $company) {
    $logoHtml = '';
    if (!empty($company['logo']) && file_exists(__DIR__ . '/../../' . $company['logo'])) {
        $logoPath = __DIR__ . '/../../' . $company['logo'];
        $logoData = base64_encode(file_get_contents($logoPath));
        $logoHtml = '<img src="data:image/png;base64,' . $logoData . '" style="max-height: 60px; max-width: 150px;">';
    }
    
    $headers = getReportHeaders($reportType);
    
    ob_start();
    ?>
    <!DOCTYPE html>
    <html>
    <head>
        <meta charset="UTF-8">
        <style>
            @page { margin: 15mm; size: A4 landscape; }
            * { box-sizing: border-box; }
            body { 
                font-family: Helvetica, Arial, sans-serif; 
                font-size: 9pt; 
                line-height: 1.4;
                color: #333;
            }
            .header { 
                border-bottom: 2px solid #007bff; 
                padding-bottom: 10px; 
                margin-bottom: 15px;
                overflow: hidden;
            }
            .logo-area { float: left; width: 40%; }
            .company-info { float: right; width: 40%; text-align: right; }
            .company-info h2 { margin: 0; font-size: 14pt; color: #007bff; }
            .company-info p { margin: 2px 0; font-size: 9pt; color: #666; }
            h1 { font-size: 16pt; margin: 0 0 5px 0; color: #333; }
            .period { color: #666; font-size: 10pt; margin-bottom: 15px; }
            
            .summary-box { 
                background: #f8f9fa; 
                border: 1px solid #dee2e6;
                padding: 10px; 
                margin-bottom: 15px; 
                border-radius: 5px;
            }
            .summary-box h3 { margin: 0 0 10px 0; font-size: 11pt; color: #007bff; }
            .summary-grid { display: flex; flex-wrap: wrap; }
            .summary-item { width: 33.33%; padding: 5px 0; }
            .summary-item strong { display: block; font-size: 8pt; color: #666; }
            .summary-item span { font-size: 11pt; font-weight: bold; }
            
            table { 
                width: 100%; 
                border-collapse: collapse; 
                margin-top: 10px;
                font-size: 8pt;
            }
            th { 
                background: #007bff; 
                color: white; 
                padding: 8px 6px; 
                text-align: left; 
                font-weight: bold;
                border: 1px solid #0056b3;
            }
            td { 
                padding: 6px; 
                border: 1px solid #dee2e6;
                vertical-align: top;
            }
            tr:nth-child(even) { background: #f8f9fa; }
            .number { text-align: right; }
            
            .status {
                display: inline-block;
                padding: 2px 8px;
                border-radius: 10px;
                font-size: 7pt;
                font-weight: bold;
            }
            .status-paid, .status-accepted, .status-approved, .status-booked { 
                background: #28a745; color: white; 
            }
            .status-draft { background: #ffc107; color: #000; }
            .status-sent { background: #17a2b8; color: white; }
            .status-overdue { background: #fd7e14; color: white; }
            .status-rejected, .status-cancelled { background: #dc3545; color: white; }
            
            .footer { 
                margin-top: 20px; 
                padding-top: 10px; 
                border-top: 1px solid #dee2e6; 
                font-size: 8pt; 
                color: #666; 
                text-align: center;
            }
        </style>
    </head>
    <body>
        <div class="header">
            <div class="logo-area">
                <?php echo $logoHtml; ?>
            </div>
            <div class="company-info">
                <h2><?php echo htmlspecialchars($company['name']); ?></h2>
                <p><?php echo htmlspecialchars($company['street']); ?></p>
                <p><?php echo htmlspecialchars($company['zip'] . ' ' . $company['city']); ?></p>
                <?php if ($company['phone']): ?><p>Tel: <?php echo htmlspecialchars($company['phone']); ?></p><?php endif; ?>
                <?php if ($company['email']): ?><p><?php echo htmlspecialchars($company['email']); ?></p><?php endif; ?>
            </div>
            <div style="clear: both;"></div>
        </div>
        
        <h1><?php echo getReportTitle($reportType); ?></h1>
        <p class="period">Zeitraum: <?php echo date('d.m.Y', strtotime($filters['date_from'])); ?> - <?php echo date('d.m.Y', strtotime($filters['date_to'])); ?></p>
        
        <?php if (!empty($summary)): ?>
        <div class="summary-box">
            <h3>Zusammenfassung</h3>
            <div class="summary-grid">
                <?php foreach ($summary as $key => $value): ?>
                    <?php if (is_numeric($value)): ?>
                    <div class="summary-item">
                        <strong><?php echo getSummaryLabel($key); ?></strong>
                        <span><?php echo number_format($value, 2, ',', '.'); ?> €</span>
                    </div>
                    <?php endif; ?>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>
        
        <table>
            <thead>
                <tr>
                    <?php foreach ($headers as $header): ?>
                        <th><?php echo $header; ?></th>
                    <?php endforeach; ?>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($data as $row): ?>
                    <?php $rowData = formatRowForPDF($reportType, $row); ?>
                    <tr>
                        <?php foreach ($rowData as $i => $cell): ?>
                            <td <?php echo (strpos($cell, '€') !== false || strpos($cell, 'h') !== false) ? 'class="number"' : ''; ?>>
                                <?php echo $cell; ?>
                            </td>
                        <?php endforeach; ?>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        
        <div class="footer">
            Erstellt am <?php echo date('d.m.Y H:i'); ?> | <?php echo htmlspecialchars($company['name']); ?> | CRM & ERP System
        </div>
    </body>
    </html>
    <?php
    return ob_get_clean();
}

/**
 * Excel Export - Einfache XML-basierte XLS
 */
function exportExcel($filename, $reportType, $data, $summary, $filters, $company) {
    header('Content-Type: application/vnd.ms-excel; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '.xls"');
    header('Cache-Control: max-age=0');
    
    // BOM für UTF-8
    echo chr(0xEF) . chr(0xBB) . chr(0xBF);
    ?>
    <html xmlns:o="urn:schemas-microsoft-com:office:office" 
          xmlns:x="urn:schemas-microsoft-com:office:excel" 
          xmlns="http://www.w3.org/TR/REC-html40">
    <head>
        <meta charset="UTF-8">
        <style>
            td, th { mso-number-format: "\@"; }
            .number { mso-number-format: "#,##0.00"; }
        </style>
    </head>
    <body>
        <table>
            <tr><td colspan="10"><b><?php echo htmlspecialchars($company['name']); ?></b></td></tr>
            <tr><td colspan="10"><?php echo htmlspecialchars($company['street']); ?></td></tr>
            <tr><td colspan="10"><?php echo htmlspecialchars($company['zip'] . ' ' . $company['city']); ?></td></tr>
            <tr><td colspan="10"></td></tr>
            <tr><td colspan="10"><b><?php echo getReportTitle($reportType); ?></b></td></tr>
            <tr><td colspan="10">Zeitraum: <?php echo date('d.m.Y', strtotime($filters['date_from'])); ?> - <?php echo date('d.m.Y', strtotime($filters['date_to'])); ?></td></tr>
            <tr><td colspan="10"></td></tr>
            
            <?php if (!empty($summary)): ?>
            <tr><td colspan="10"><b>Zusammenfassung</b></td></tr>
            <?php foreach ($summary as $key => $value): ?>
                <?php if (is_numeric($value)): ?>
                <tr>
                    <td><?php echo getSummaryLabel($key); ?>:</td>
                    <td class="number"><?php echo number_format($value, 2, ',', ''); ?></td>
                </tr>
                <?php endif; ?>
            <?php endforeach; ?>
            <tr><td colspan="10"></td></tr>
            <?php endif; ?>
            
            <tr>
                <?php foreach (getReportHeaders($reportType) as $header): ?>
                    <td style="background-color: #007bff; color: white; font-weight: bold;"><?php echo $header; ?></td>
                <?php endforeach; ?>
            </tr>
            
            <?php foreach ($data as $row): ?>
                <?php $rowData = formatRowForExcel($reportType, $row); ?>
                <tr>
                    <?php foreach ($rowData as $i => $cell): ?>
                        <td <?php echo is_numeric($cell) && $cell > 100 ? 'class="number"' : ''; ?>>
                            <?php echo is_numeric($cell) ? number_format($cell, 2, ',', '') : htmlspecialchars($cell); ?>
                        </td>
                    <?php endforeach; ?>
                </tr>
            <?php endforeach; ?>
        </table>
    </body>
    </html>
    <?php
    exit;
}

/**
 * CSV Export
 */
function exportCSV($filename, $reportType, $data, $summary, $filters, $company) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '.csv"');
    
    $output = fopen('php://output', 'w');
    
    // BOM für UTF-8
    fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));
    
    // Firmeninfo
    fputcsv($output, [$company['name']]);
    fputcsv($output, [$company['street']]);
    fputcsv($output, [$company['zip'] . ' ' . $company['city']]);
    fputcsv($output, []);
    
    // Titel
    fputcsv($output, [getReportTitle($reportType)]);
    fputcsv($output, ['Zeitraum: ' . date('d.m.Y', strtotime($filters['date_from'])) . ' - ' . date('d.m.Y', strtotime($filters['date_to']))]);
    fputcsv($output, []);
    
    // Summary
    if (!empty($summary)) {
        fputcsv($output, ['Zusammenfassung']);
        foreach ($summary as $key => $value) {
            if (is_numeric($value)) {
                fputcsv($output, [getSummaryLabel($key), number_format($value, 2, ',', '.') . ' €']);
            }
        }
        fputcsv($output, []);
    }
    
    // Header
    fputcsv($output, getReportHeaders($reportType));
    
    // Daten
    foreach ($data as $row) {
        fputcsv($output, formatRowForCSV($reportType, $row));
    }
    
    fclose($output);
    exit;
}

/**
 * Report-Titel
 */
function getReportTitle($reportType) {
    $titles = [
        'revenue' => 'Umsatzreport (Detail)',
        'sales' => 'Verkaufsreport',
        'expenses' => 'Ausgabenreport',
        'income_expense' => 'Ausgaben vs. Einnahmen',
        'offers' => 'Angebotsreport',
        'projects' => 'Projektreport',
        'timesheet' => 'Zeiterfassung (Detail)',
        'timesheet_overview' => 'Übersicht Stundenzettel',
        'skonto' => 'Skonto-Report'
    ];
    return $titles[$reportType] ?? 'Report';
}

/**
 * Summary-Label
 */
function getSummaryLabel($key) {
    $labels = [
        'count' => 'Anzahl',
        'net_total' => 'Netto gesamt',
        'tax_total' => 'MwSt. gesamt',
        'gross_total' => 'Brutto gesamt',
        'paid_total' => 'Bereits bezahlt',
        'open_total' => 'Noch offen',
        'total_hours' => 'Gesamtstunden',
        'total_value' => 'Gesamtwert',
        'accepted_total' => 'Angenommen',
        'rejected_total' => 'Abgelehnt',
        'total' => 'Gesamtvolumen',
        'income_total' => 'Einnahmen (Zahlungseingänge)',
        'expense_total' => 'Ausgaben (genehmigt/gebucht)',
        'balance' => 'Saldo',
        'total_skonto' => 'Skonto gesamt',
        'total_invoice_amount' => 'Rechnungsvolumen',
        'total_paid_with_skonto' => 'Zahlungseingang (mit Skonto)',
        'avg_skonto_percent' => 'Ø Skonto-Satz'
    ];
    return $labels[$key] ?? $key;
}

/**
 * Report-Header
 */
function getReportHeaders($reportType) {
    $headers = [
        'revenue' => ['Rechnung', 'Datum', 'Kunde', 'Projekt', 'Netto', 'MwSt.', 'Brutto', 'Status'],
        'sales' => ['Rechnung', 'Datum', 'Kunde', 'Projekt', 'Netto', 'MwSt.', 'Brutto', 'Status'],
        'expenses' => ['Nummer', 'Datum', 'Kategorie', 'Beschreibung', 'Lieferant', 'Betrag', 'Status'],
        'income_expense' => ['Monat', 'Einnahmen', 'Ausgaben', 'Saldo'],
        'offers' => ['Angebot', 'Datum', 'Kunde', 'Betrag', 'Status'],
        'projects' => ['Projekt', 'Kunde', 'Status', 'Budget', 'Kosten', 'Verbleibend', 'Stunden'],
        'timesheet' => ['Datum', 'Mitarbeiter', 'Projekt', 'Beschreibung', 'Stunden', 'Satz', 'Wert'],
        'timesheet_overview' => ['Kalenderwoche', 'Mitarbeiter', 'Stunden', 'Wert'],
        'skonto' => ['Skonto-Datum', 'Rechnung', 'Kunde', 'Rechnungsbetrag', 'Skonto %', 'Skonto-Betrag', 'Zahlungseingang']
    ];
    return $headers[$reportType] ?? [];
}

/**
 * Zeile für PDF formatieren
 */
function formatRowForPDF($reportType, $row) {
    $statusLabels = [
        'draft' => 'Entwurf', 'sent' => 'Versendet', 'accepted' => 'Angenommen',
        'rejected' => 'Abgelehnt', 'expired' => 'Abgelaufen', 'paid' => 'Bezahlt',
        'partially_paid' => 'Teilweise bezahlt', 'overdue' => 'Überfällig',
        'cancelled' => 'Storniert', 'confirmed' => 'Bestätigt',
        'in_progress' => 'In Bearbeitung', 'completed' => 'Abgeschlossen',
        'approved' => 'Genehmigt', 'booked' => 'Gebucht',
        'planning' => 'Planung', 'active' => 'Aktiv', 'on_hold' => 'Pausiert'
    ];
    
    switch ($reportType) {
        case 'sales':
        case 'revenue':
            return [
                $row['invoice_number'],
                date('d.m.Y', strtotime($row['invoice_date'])),
                $row['company_name'] ?? '-',
                $row['project_name'] ?? '-',
                number_format($row['subtotal'], 2, ',', '.') . ' €',
                number_format($row['tax_amount'], 2, ',', '.') . ' €',
                number_format($row['total_amount'], 2, ',', '.') . ' €',
                '<span class="status status-' . $row['status'] . '">' . ($statusLabels[$row['status']] ?? $row['status']) . '</span>'
            ];
        case 'income_expense':
            return [
                $row['period_label'] ?? $row['period_key'] ?? '',
                number_format($row['income_total'] ?? 0, 2, ',', '.') . ' €',
                number_format($row['expense_total'] ?? 0, 2, ',', '.') . ' €',
                number_format($row['balance'] ?? 0, 2, ',', '.') . ' €'
            ];
        case 'timesheet_overview':
            return [
                $row['week_label'] ?? '',
                trim(($row['first_name'] ?? '') . ' ' . ($row['last_name'] ?? '')),
                number_format($row['hours'] ?? 0, 2, ',', '.') . ' h',
                number_format($row['total_value'] ?? 0, 2, ',', '.') . ' €'
            ];
        case 'skonto':
            return [
                date('d.m.Y', strtotime($row['skonto_payment_date'])),
                $row['invoice_number'] ?? '',
                $row['company_name'] ?? '-',
                number_format($row['invoice_total'] ?? 0, 2, ',', '.') . ' €',
                number_format($row['skonto_percent'] ?? 0, 2, ',', '.') . ' %',
                '- ' . number_format($row['skonto_amount'] ?? 0, 2, ',', '.') . ' €',
                number_format($row['skonto_paid_amount'] ?? 0, 2, ',', '.') . ' €'
            ];
        case 'expenses':
            return [
                $row['expense_number'],
                date('d.m.Y', strtotime($row['expense_date'])),
                $row['category'],
                $row['description'],
                $row['supplier_name'] ?? '-',
                number_format($row['total_amount'], 2, ',', '.') . ' €',
                '<span class="status status-' . $row['status'] . '">' . ($statusLabels[$row['status']] ?? $row['status']) . '</span>'
            ];
        case 'offers':
            return [
                $row['offer_number'],
                date('d.m.Y', strtotime($row['created_at'])),
                $row['company_name'] ?? '-',
                number_format($row['total_amount'], 2, ',', '.') . ' €',
                '<span class="status status-' . $row['status'] . '">' . ($statusLabels[$row['status']] ?? $row['status']) . '</span>'
            ];
        case 'projects':
            return [
                $row['project_number'] . ' - ' . $row['name'],
                $row['company_name'] ?? '-',
                '<span class="status status-' . $row['status'] . '">' . ($statusLabels[$row['status']] ?? $row['status']) . '</span>',
                number_format($row['budget'], 2, ',', '.') . ' €',
                number_format($row['actual_cost'], 2, ',', '.') . ' €',
                number_format($row['budget'] - $row['actual_cost'], 2, ',', '.') . ' €',
                number_format($row['total_hours'] ?? 0, 2, ',', '.') . ' h'
            ];
        case 'timesheet':
            return [
                date('d.m.Y H:i', strtotime($row['start_time'])),
                $row['first_name'] . ' ' . $row['last_name'],
                $row['project_name'] ?? '-',
                $row['description'] ?? '-',
                number_format(($row['duration_minutes'] ?? 0) / 60, 2, ',', '.') . ' h',
                number_format($row['hourly_rate'], 2, ',', '.') . ' €',
                number_format((($row['duration_minutes'] ?? 0) / 60) * $row['hourly_rate'], 2, ',', '.') . ' €'
            ];
    }
    return [];
}

/**
 * Zeile für Excel formatieren
 */
function formatRowForExcel($reportType, $row) {
    switch ($reportType) {
        case 'sales':
        case 'revenue':
            return [
                $row['invoice_number'],
                date('d.m.Y', strtotime($row['invoice_date'])),
                $row['company_name'] ?? '-',
                $row['project_name'] ?? '-',
                $row['subtotal'],
                $row['tax_amount'],
                $row['total_amount'],
                $row['status']
            ];
        case 'income_expense':
            return [
                $row['period_label'] ?? $row['period_key'] ?? '',
                $row['income_total'] ?? 0,
                $row['expense_total'] ?? 0,
                $row['balance'] ?? 0
            ];
        case 'timesheet_overview':
            return [
                $row['week_label'] ?? '',
                trim(($row['first_name'] ?? '') . ' ' . ($row['last_name'] ?? '')),
                $row['hours'] ?? 0,
                $row['total_value'] ?? 0
            ];
        case 'skonto':
            return [
                date('d.m.Y', strtotime($row['skonto_payment_date'])),
                $row['invoice_number'] ?? '',
                $row['company_name'] ?? '-',
                $row['invoice_total'] ?? 0,
                $row['skonto_percent'] ?? 0,
                $row['skonto_amount'] ?? 0,
                $row['skonto_paid_amount'] ?? 0
            ];
        case 'expenses':
            return [
                $row['expense_number'],
                date('d.m.Y', strtotime($row['expense_date'])),
                $row['category'],
                $row['description'],
                $row['supplier_name'] ?? '-',
                $row['total_amount'],
                $row['status']
            ];
        case 'offers':
            return [
                $row['offer_number'],
                date('d.m.Y', strtotime($row['created_at'])),
                $row['company_name'] ?? '-',
                $row['total_amount'],
                $row['status']
            ];
        case 'projects':
            return [
                $row['project_number'] . ' - ' . $row['name'],
                $row['company_name'] ?? '-',
                $row['status'],
                $row['budget'],
                $row['actual_cost'],
                $row['budget'] - $row['actual_cost'],
                $row['total_hours'] ?? 0
            ];
        case 'timesheet':
            return [
                date('d.m.Y H:i', strtotime($row['start_time'])),
                $row['first_name'] . ' ' . $row['last_name'],
                $row['project_name'] ?? '-',
                $row['description'] ?? '-',
                ($row['duration_minutes'] ?? 0) / 60,
                $row['hourly_rate'],
                (($row['duration_minutes'] ?? 0) / 60) * $row['hourly_rate']
            ];
    }
    return [];
}

/**
 * Zeile für CSV formatieren
 */
function formatRowForCSV($reportType, $row) {
    return formatRowForPDF($reportType, $row);
}
