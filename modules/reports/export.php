<?php
/**
 * Export-Funktionen für Reports
 * CRM & ERP System
 */

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../settings/settings.class.php';
require_once __DIR__ . '/report_pdf_template.php';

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
    require_once __DIR__ . '/../../includes/pdf_generation.php';

    $orientation = isLandscapeReport($reportType) ? 'landscape' : 'portrait';
    $html = generateReportPDFHTML($reportType, $data, $summary, $filters, $company);

    try {
        $pdfBinary = crm_pdf_render_html_binary($html, 'A4', $orientation);
        crm_pdf_output_binary($pdfBinary, $filename . '.pdf', true);
    } catch (Throwable $e) {
        return exportPDFWithTCPDFFallback($filename, $html, $orientation);
    }
}

/**
 * Fallback: TCPDF nutzen, wenn Composer/dompdf nicht vorhanden ist.
 */
function exportPDFWithTCPDFFallback($filename, $html, $orientation = 'landscape') {
    $tcpdfPath = __DIR__ . '/../../vendor/tcpdf/tcpdf.php';
    if (!is_file($tcpdfPath)) {
        header('HTTP/1.1 503 Service Unavailable');
        header('Content-Type: text/plain; charset=UTF-8');
        echo 'PDF-Export ist nicht verfügbar: Weder dompdf (Composer) noch TCPDF gefunden. Bitte `composer install` ausführen oder `vendor/tcpdf` bereitstellen.';
        exit;
    }

    require_once $tcpdfPath;
    $pdf = new TCPDF($orientation === 'portrait' ? 'P' : 'L', 'mm', 'A4', true, 'UTF-8');
    $pdf->setPrintHeader(false);
    $pdf->setPrintFooter(false);
    $pdf->SetMargins(10, 10, 10);
    $pdf->AddPage();
    $pdf->writeHTML($html, true, false, true, false, '');
    $pdf->Output($filename . '.pdf', 'D');
    exit;
}

/**
 * Querformat für breite Tabellen
 */
function isLandscapeReport(string $reportType): bool {
    return in_array($reportType, ['revenue', 'sales', 'expenses', 'projects', 'skonto'], true);
}

/**
 * PDF-Konfiguration je Berichtstyp
 */
function getReportPdfConfig(string $reportType): array {
    $configs = [
        'revenue' => [
            'title' => 'UMSATZREPORT',
            'subtitle' => 'Detaillierte Auflistung aller Rechnungen im Zeitraum',
            'section' => 'Rechnungsübersicht',
            'highlight' => 'Brutto gesamt',
        ],
        'sales' => [
            'title' => 'VERKAUFSREPORT',
            'subtitle' => 'Verkaufsübersicht nach Rechnungen',
            'section' => 'Verkaufsübersicht',
            'highlight' => 'Brutto gesamt',
        ],
        'expenses' => [
            'title' => 'AUSGABENREPORT',
            'subtitle' => 'Übersicht genehmigter und gebuchter Ausgaben',
            'section' => 'Ausgabenliste',
            'highlight' => 'Brutto gesamt',
        ],
        'income_expense' => [
            'title' => 'EINNAHMEN / AUSGABEN',
            'subtitle' => 'Monatlicher Vergleich von Zahlungseingängen und Ausgaben',
            'section' => 'Monatsvergleich',
            'highlight' => 'Saldo',
        ],
        'offers' => [
            'title' => 'ANGEBOTSREPORT',
            'subtitle' => 'Übersicht aller Angebote im Zeitraum',
            'section' => 'Angebotsliste',
            'highlight' => 'Gesamtvolumen',
        ],
        'projects' => [
            'title' => 'PROJEKTREPORT',
            'subtitle' => 'Projektstatus, Budget und Kosten im Überblick',
            'section' => 'Projektliste',
            'highlight' => null,
        ],
        'timesheet' => [
            'title' => 'ZEITERFASSUNG',
            'subtitle' => 'Detaillierte Auflistung aller erfassten Arbeitszeiten',
            'section' => 'Leistungsübersicht nach Mitarbeiter',
            'highlight' => 'Gesamtwert',
            'prefix' => 'Nachfolgend finden Sie die erfassten Leistungen im gewählten Zeitraum, gruppiert nach Mitarbeiter.',
        ],
        'timesheet_overview' => [
            'title' => 'STUNDENZETTEL',
            'subtitle' => 'Übersicht der Arbeitszeiten nach Kalenderwoche und Mitarbeiter',
            'section' => 'Wochenübersicht',
            'highlight' => 'Gesamtwert',
            'prefix' => 'Nachfolgend finden Sie die zusammengefassten Stunden je Kalenderwoche und Mitarbeiter.',
        ],
        'skonto' => [
            'title' => 'SKONTO-REPORT',
            'subtitle' => 'Monitoring von Skonto-Zahlungen auf Rechnungsbasis',
            'section' => 'Skonto-Übersicht',
            'highlight' => 'Zahlungseingang (mit Skonto)',
        ],
    ];

    return $configs[$reportType] ?? [
        'title' => 'AUSWERTUNG',
        'subtitle' => 'Bericht aus dem CRM',
        'section' => 'Detailübersicht',
        'highlight' => null,
    ];
}

/**
 * KPI- und Summen-Einträge aus Summary bauen
 */
function buildReportMetricItems(array $summary): array {
    $items = [];
    foreach ($summary as $key => $value) {
        if (!is_numeric($value)) {
            continue;
        }
        $items[] = [
            'key' => $key,
            'label' => getSummaryLabel($key),
            'value' => formatSummaryValue($key, $value),
        ];
    }
    return $items;
}

/**
 * Wichtigste Kennzahlen für die Kopfzeile (Highlight zuerst, max. N Einträge)
 */
function buildReportTopKpis(array $metricItems, ?string $highlightLabel, int $max = 4): array {
    if (empty($metricItems)) {
        return [];
    }

    $highlight = null;
    $rest = [];
    foreach ($metricItems as $item) {
        if ($highlightLabel && ($item['label'] ?? '') === $highlightLabel) {
            $highlight = $item;
        } else {
            $rest[] = $item;
        }
    }

    $ordered = $highlight ? array_merge([$highlight], $rest) : $metricItems;

    return array_slice($ordered, 0, $max);
}

/**
 * Kontext-Metadaten für alle Berichte
 */
function getReportContextMeta(array $filters, string $reportType): array {
    $meta = [
        'Berichtszeitraum' => date('d.m.Y', strtotime($filters['date_from'])) . ' – ' . date('d.m.Y', strtotime($filters['date_to'])),
        'Berichtstyp' => getReportTitle($reportType),
    ];

    if (!empty($filters['user_id'])) {
        $user = db()->fetchOne('SELECT first_name, last_name FROM users WHERE id = ?', [$filters['user_id']]);
        if ($user) {
            $meta['Mitarbeiter'] = trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? ''));
        }
    } elseif (in_array($reportType, ['timesheet', 'timesheet_overview'], true)) {
        $meta['Mitarbeiter'] = 'Alle Mitarbeiter';
    }

    if (!empty($filters['project_id'])) {
        $project = db()->fetchOne('SELECT project_number, name FROM projects WHERE id = ?', [$filters['project_id']]);
        if ($project) {
            $meta['Projekt'] = trim(($project['project_number'] ?? '') . ' - ' . ($project['name'] ?? ''));
        }
    } elseif (in_array($reportType, ['timesheet', 'timesheet_overview', 'projects', 'expenses'], true)) {
        $meta['Projekt'] = 'Alle Projekte';
    }

    if (!empty($filters['customer_id'])) {
        $customer = db()->fetchOne('SELECT company_name, first_name, last_name FROM customers WHERE id = ?', [$filters['customer_id']]);
        if ($customer) {
            $meta['Kunde'] = trim($customer['company_name'] ?? '') ?: trim(($customer['first_name'] ?? '') . ' ' . ($customer['last_name'] ?? ''));
        }
    }

    if (!empty($filters['category'])) {
        $meta['Kategorie'] = (string) $filters['category'];
    }

    if (!empty($filters['status'])) {
        $meta['Status-Filter'] = (string) $filters['status'];
    }

    $currentUser = Auth::getCurrentUser();
    if ($currentUser) {
        $meta['Erstellt von'] = Auth::userDisplayName(
            (int)($currentUser['id'] ?? 0),
            $currentUser['first_name'] ?? null,
            $currentUser['last_name'] ?? null
        );
    }
    $meta['Erstellt am'] = date('d.m.Y H:i') . ' Uhr';

    return $meta;
}

/**
 * Einheitliches PDF – neues tabellenbasiertes Layout
 */
function generateReportPDFHTML($reportType, $data, $summary, $filters, $company) {
    $config = getReportPdfConfig($reportType);
    $config['landscape'] = isLandscapeReport($reportType);

    $reportNumber = 'BER-' . strtoupper(str_replace('_', '-', $reportType)) . '-' . date('Ymd-His');
    $contextMeta = getReportContextMeta($filters, $reportType);
    $metricItems = buildReportMetricItems($summary ?? []);
    $kpiItems = buildReportTopKpis($metricItems, $config['highlight'] ?? null, 4);
    $kpiLabels = array_column($kpiItems, 'label');
    $summaryItems = array_values(array_filter(
        $metricItems,
        static fn(array $item): bool => !in_array($item['label'] ?? '', $kpiLabels, true)
    ));

    if ($reportType === 'timesheet') {
        $contentHtml = reportPdfRenderTimesheetDetail(groupTimesheetDetailData($data));
    } elseif ($reportType === 'timesheet_overview') {
        $contentHtml = reportPdfRenderTimesheetOverview(groupTimesheetOverviewData($data));
    } else {
        $tableRows = [];
        foreach ($data as $row) {
            $tableRows[] = formatRowForPDF($reportType, $row);
        }
        $contentHtml = reportPdfRenderDataTable(getReportHeaders($reportType), $tableRows, $config['section']);
    }

    return reportPdfRenderDocument(
        $company,
        $config,
        $reportNumber,
        $contextMeta,
        $kpiItems,
        $contentHtml,
        $summaryItems,
        $config['highlight'] ?? null
    );
}

/**
 * @deprecated Verwende generateReportPDFHTML()
 */
function generateTimesheetPDFHTML($reportType, $data, $summary, $filters, $company) {
    return generateReportPDFHTML($reportType, $data, $summary, $filters, $company);
}

/**
 * Detaildaten nach Mitarbeiter gruppieren
 */
function groupTimesheetDetailData($data) {
    $groups = [];

    foreach ($data as $row) {
        $name = trim(($row['first_name'] ?? '') . ' ' . ($row['last_name'] ?? ''));
        if ($name === '') {
            $name = 'Unbekannt';
        }

        if (!isset($groups[$name])) {
            $groups[$name] = [
                'name' => $name,
                'rows' => [],
                'hours' => 0.0,
                'value' => 0.0,
            ];
        }

        $hours = ($row['duration_minutes'] ?? 0) / 60;
        $value = $hours * ($row['hourly_rate'] ?? 0);
        $groups[$name]['rows'][] = $row;
        $groups[$name]['hours'] += $hours;
        $groups[$name]['value'] += $value;
    }

    uasort($groups, static function ($a, $b) {
        return strcasecmp($a['name'], $b['name']);
    });

    foreach ($groups as &$group) {
        usort($group['rows'], static function ($a, $b) {
            return strtotime($a['start_time'] ?? 'now') <=> strtotime($b['start_time'] ?? 'now');
        });
    }
    unset($group);

    return array_values($groups);
}

/**
 * Übersichtsdaten nach Kalenderwoche gruppieren
 */
function groupTimesheetOverviewData($data) {
    $groups = [];

    foreach ($data as $row) {
        $label = $row['week_label'] ?? 'Unbekannt';
        if (!isset($groups[$label])) {
            $groups[$label] = [
                'label' => $label,
                'rows' => [],
                'hours' => 0.0,
                'value' => 0.0,
            ];
        }

        $groups[$label]['rows'][] = $row;
        $groups[$label]['hours'] += (float)($row['hours'] ?? 0);
        $groups[$label]['value'] += (float)($row['total_value'] ?? 0);
    }

    return array_values($groups);
}

/**
 * @deprecated Alias für getReportContextMeta()
 */
function getTimesheetReportContextMeta($filters) {
    return getReportContextMeta($filters, 'timesheet');
}

/**
 * Filter-Labels für Report-Kopf
 */
function getReportFilterLabels($filters) {
    $info = [
        'Zeitraum' => date('d.m.Y', strtotime($filters['date_from'])) . ' – ' . date('d.m.Y', strtotime($filters['date_to'])),
    ];

    if (!empty($filters['user_id'])) {
        $user = db()->fetchOne('SELECT first_name, last_name FROM users WHERE id = ?', [$filters['user_id']]);
        if ($user) {
            $info['Mitarbeiter'] = trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? ''));
        }
    }

    if (!empty($filters['project_id'])) {
        $project = db()->fetchOne('SELECT project_number, name FROM projects WHERE id = ?', [$filters['project_id']]);
        if ($project) {
            $info['Projekt'] = trim(($project['project_number'] ?? '') . ' - ' . ($project['name'] ?? ''));
        }
    }

    return $info;
}

/**
 * Summary-Wert mit korrekter Einheit formatieren
 */
function formatSummaryValue($key, $value) {
    if (!is_numeric($value)) {
        return htmlspecialchars((string)$value);
    }

    if ($key === 'count') {
        return number_format((float)$value, 0, ',', '.');
    }

    if ($key === 'total_hours') {
        return number_format((float)$value, 2, ',', '.') . ' h';
    }

    if ($key === 'avg_skonto_percent') {
        return number_format((float)$value, 2, ',', '.') . ' %';
    }

    return number_format((float)$value, 2, ',', '.') . ' €';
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
                    <td><?php echo htmlspecialchars(formatSummaryValue($key, $value)); ?></td>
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
                fputcsv($output, [getSummaryLabel($key), formatSummaryValue($key, $value)]);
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
        'timesheet' => ['Datum', 'Mitarbeiter', 'Projekt', 'Kunde', 'Tätigkeit', 'Stunden', 'Satz', 'Betrag'],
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
                reportPdfStatusBadge((string) $row['status'], $statusLabels[$row['status']] ?? $row['status'])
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
                reportPdfStatusBadge((string) $row['status'], $statusLabels[$row['status']] ?? $row['status'])
            ];
        case 'offers':
            return [
                $row['offer_number'],
                date('d.m.Y', strtotime($row['created_at'])),
                $row['company_name'] ?? '-',
                number_format($row['total_amount'], 2, ',', '.') . ' €',
                reportPdfStatusBadge((string) $row['status'], $statusLabels[$row['status']] ?? $row['status'])
            ];
        case 'projects':
            return [
                $row['project_number'] . ' - ' . $row['name'],
                $row['company_name'] ?? '-',
                reportPdfStatusBadge((string) $row['status'], $statusLabels[$row['status']] ?? $row['status']),
                number_format($row['budget'], 2, ',', '.') . ' €',
                number_format($row['actual_cost'], 2, ',', '.') . ' €',
                number_format($row['budget'] - $row['actual_cost'], 2, ',', '.') . ' €',
                number_format($row['total_hours'] ?? 0, 2, ',', '.') . ' h'
            ];
        case 'timesheet':
            $projectLabel = trim(
                ($row['project_number'] ?? '') .
                (!empty($row['project_number']) && !empty($row['project_name']) ? ' - ' : '') .
                ($row['project_name'] ?? '')
            );
            if ($projectLabel === '') {
                $projectLabel = '-';
            }
            return [
                date('d.m.Y H:i', strtotime($row['start_time'])),
                trim(($row['first_name'] ?? '') . ' ' . ($row['last_name'] ?? '')),
                $projectLabel,
                $row['company_name'] ?? '-',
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
            $projectLabel = trim(
                ($row['project_number'] ?? '') .
                (!empty($row['project_number']) && !empty($row['project_name']) ? ' - ' : '') .
                ($row['project_name'] ?? '')
            );
            if ($projectLabel === '') {
                $projectLabel = '-';
            }
            return [
                date('d.m.Y H:i', strtotime($row['start_time'])),
                trim(($row['first_name'] ?? '') . ' ' . ($row['last_name'] ?? '')),
                $projectLabel,
                $row['company_name'] ?? '-',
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
    $pdfRow = formatRowForPDF($reportType, $row);

    return array_map(static function ($cell) {
        if (!is_string($cell)) {
            return $cell;
        }
        if (strpos($cell, '<table') !== false) {
            return trim(strip_tags($cell));
        }

        return $cell;
    }, $pdfRow);
}
