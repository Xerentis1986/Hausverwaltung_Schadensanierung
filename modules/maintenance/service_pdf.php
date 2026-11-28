<?php
/**
 * Wartungsbericht als PDF (Layout wie Belege)
 */

if (!ob_get_level()) {
    ob_start();
}

ini_set('display_errors', '0');
error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);

require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/maintenance.class.php';
require_once __DIR__ . '/../settings/settings.class.php';

initDatabase();
Auth::requireLogin();

$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$log = $id ? MaintenanceManager::getServiceLogById($id) : null;
if (!$log) {
    http_response_code(404);
    die('Wartungsprotokoll nicht gefunden.');
}

$tcpdfPath = __DIR__ . '/../../vendor/tcpdf/tcpdf.php';
if (!file_exists($tcpdfPath)) {
    die('TCPDF nicht installiert.');
}
require_once $tcpdfPath;
require_once __DIR__ . '/../documents/pdf_branding.php';

$profileCfg = MaintenanceManager::getProfileConfig();
$serviceTypes = $profileCfg['service_types'] ?? ['routine' => 'Regelwartung'];
$company = Settings::getCompanyData();
$isPool = ($profileCfg['key'] ?? '') === 'pool';

$typeLabel = $serviceTypes[$log['service_type']] ?? $log['service_type'];
$checklist = json_decode((string) ($log['checklist_json'] ?? ''), true);
if (!is_array($checklist)) {
    $checklist = [];
}
$allChecklistItems = MaintenanceManager::getChecklistForServiceType($log['service_type']);
if ($allChecklistItems === []) {
    $allChecklistItems = $checklist;
}

$docNumber = 'W-' . str_pad((string) $id, 5, '0', STR_PAD_LEFT);
$customer = [
    'company_name' => $log['company_name'] ?? '',
    'first_name' => $log['first_name'] ?? '',
    'last_name' => $log['last_name'] ?? '',
    'street' => $log['street'] ?? '',
    'zip_code' => $log['zip_code'] ?? '',
    'city' => $log['city'] ?? '',
    'phone' => $log['phone'] ?? '',
    'email' => $log['email'] ?? '',
];

$metaRows = [
    'Protokoll-Nr.:' => $docNumber,
    'Wartungsdatum:' => date('d.m.Y', strtotime($log['performed_at'])),
    (($profileCfg['item_label'] ?? 'Objekt') . ':') => (string) ($log['equipment_name'] ?? '-'),
    'Wartungsart:' => (string) $typeLabel,
    'Techniker:' => !empty($log['performed_by_name']) ? (string) $log['performed_by_name'] : '-',
    'Erstellt am:' => date('d.m.Y'),
];
if (!empty($log['phone'])) {
    $metaRows['Kundentelefonnr.:'] = (string) $log['phone'];
}
if (!empty($log['email'])) {
    $metaRows['Kunden E-Mail:'] = (string) $log['email'];
}
$metaRows['Kunde informiert:'] = !empty($log['customer_notified']) ? 'Ja' : 'Nein';

$pdf = new MYPDF('P', 'mm', 'A4', true, 'UTF-8', false);
$pdf->company = $company;
$pdf->brandRibbonRgb = pdfResolveBrandDarkBlueFromLogo($company);
$pdf->pdfDocType = 'maintenance';
$pdf->pdfHeaderTitle = '';

$pdf->SetCreator((string) ($company['name'] ?? 'CRM'));
$pdf->SetAuthor((string) ($company['name'] ?? 'CRM'));
$pdf->SetTitle('Wartungsbericht ' . $docNumber);
$pdf->setPrintHeader(true);
$pdf->setPrintFooter(true);
$pdf->SetMargins(15, 15, 15);
$pdf->SetAutoPageBreak(true, 30);
$pdf->AddPage();

$contentStartY = pdfRenderDocumentAddressHeader($pdf, $company, $customer, $metaRows, 'KUNDE', 52.0);
$subline = trim((string) ($log['device_type'] ?? ''));
if (!empty($log['location'])) {
    $subline = $subline !== '' ? ($subline . ' · ' . $log['location']) : (string) $log['location'];
}
$y = pdfRenderDocumentTitleBlock($pdf, 'Wartungsbericht', $subline, $contentStartY);

$itemLabel = (string) ($profileCfg['item_label'] ?? 'Objekt');
pdfRenderSectionHeading($pdf, mb_strtoupper($itemLabel, 'UTF-8'));
$anlageRows = [
    [$itemLabel, (string) ($log['equipment_name'] ?? '')],
    [rtrim((string) ($profileCfg['type_label'] ?? 'Objekttyp'), ' *'), (string) ($log['device_type'] ?? '')],
    ['Standort', (string) ($log['location'] ?? '')],
];
if ($isPool && !empty($log['pool_volume_m3'])) {
    $anlageRows[] = ['Volumen', (string) $log['pool_volume_m3'] . ' m³'];
}
pdfRenderLabelValueRows($pdf, $anlageRows);
$pdf->Ln(3);

if ($isPool) {
    pdfRenderSectionHeading($pdf, 'WASSERWERTE');
    pdfRenderLabelValueRows($pdf, [
        ['pH-Wert', $log['ph_value'] !== null && $log['ph_value'] !== '' ? (string) $log['ph_value'] : ''],
        ['Freies Chlor', $log['free_chlorine'] !== null && $log['free_chlorine'] !== '' ? (string) $log['free_chlorine'] . ' mg/l' : ''],
        ['Gesamtalkalität', $log['total_alkalinity'] !== null && $log['total_alkalinity'] !== '' ? (string) $log['total_alkalinity'] . ' mg/l' : ''],
        ['Cyanursäure', $log['cyanuric_acid'] !== null && $log['cyanuric_acid'] !== '' ? (string) $log['cyanuric_acid'] . ' mg/l' : ''],
        ['Wassertemperatur', $log['water_temp_c'] !== null && $log['water_temp_c'] !== '' ? (string) $log['water_temp_c'] . ' °C' : ''],
    ]);
    $pdf->Ln(3);
}

pdfRenderSectionHeading($pdf, 'CHECKLISTE');
$pdf->SetFont('helvetica', '', 8);
$pdf->SetTextColor(30, 30, 30);
if ($allChecklistItems === [] && $checklist === []) {
    $pdf->SetX(15);
    $pdf->Cell(0, 6, 'Keine Checkliste hinterlegt.', 0, 1, 'L');
} else {
    $pdf->SetFillColor(240, 240, 240);
    $pdf->SetFont('helvetica', 'B', 8);
    $pdf->SetX(15);
    $pdf->Cell(12, 7, 'OK', 1, 0, 'C', true);
    $pdf->Cell(168, 7, 'Prüfpunkt', 1, 1, 'L', true);
    $pdf->SetFont('helvetica', '', 8);
    foreach ($allChecklistItems as $item) {
        $checked = in_array($item, $checklist, true);
        $pdf->SetX(15);
        $pdf->Cell(12, 7, $checked ? 'X' : '', 1, 0, 'C');
        $pdf->Cell(168, 7, (string) $item, 1, 1, 'L');
    }
    foreach ($checklist as $item) {
        if (in_array($item, $allChecklistItems, true)) {
            continue;
        }
        $pdf->SetX(15);
        $pdf->Cell(12, 7, 'X', 1, 0, 'C');
        $pdf->Cell(168, 7, (string) $item, 1, 1, 'L');
    }
}
$pdf->Ln(3);

pdfRenderSectionHeading($pdf, 'NOTIZEN / BEFUND');
$pdf->SetFont('helvetica', '', 8);
$pdf->SetTextColor(60, 60, 60);
$pdf->SetX(15);
$notes = trim((string) ($log['notes'] ?? ''));
$pdf->MultiCell(180, 5, $notes !== '' ? $notes : 'Keine Notizen.', 0, 'L');

if (!empty($profileCfg['legal_note'])) {
    $pdf->Ln(4);
    $pdf->SetFont('helvetica', '', 7);
    $pdf->SetTextColor(100, 100, 100);
    $pdf->SetX(15);
    $pdf->MultiCell(180, 4, (string) $profileCfg['legal_note'], 0, 'L');
}

$filename = 'Wartungsbericht_' . $docNumber . '_' . date('Y-m-d', strtotime($log['performed_at'])) . '.pdf';

while (ob_get_level() > 0) {
    ob_end_clean();
}
$pdf->Output($filename, 'I');
exit;
