<?php
/**
 * Trocknungsprotokoll / Versicherungsbericht
 */
if (!ob_get_level()) {
    ob_start();
}

ini_set('display_errors', '0');
error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);

require_once __DIR__ . '/includes/trockenlegung_bootstrap.php';
trockenlegung_bootstrap();

$id = (int) ($_GET['id'] ?? 0);
$case = $id ? TrockenlegungService::getCase($id) : null;
if (!$case) {
    http_response_code(404);
    die('Einsatz nicht gefunden.');
}

$tcpdfPath = __DIR__ . '/../../vendor/tcpdf/tcpdf.php';
if (!file_exists($tcpdfPath)) {
    die('TCPDF nicht installiert.');
}
require_once $tcpdfPath;
require_once __DIR__ . '/../documents/pdf_branding.php';
require_once __DIR__ . '/../settings/settings.class.php';

$company = Settings::getCompanyData();
$energy = TrockenlegungService::calculateEnergy($case);
$points = TrockenlegungService::getMeasurementPoints($id);
$measurements = TrockenlegungService::getMeasurements($id);
$customer = [
    'company_name' => $case['company_name'] ?? '',
    'first_name' => $case['first_name'] ?? '',
    'last_name' => $case['last_name'] ?? '',
    'street' => $case['street'] ?? '',
    'zip_code' => $case['zip_code'] ?? '',
    'city' => $case['city'] ?? '',
    'phone' => $case['phone'] ?? '',
    'email' => $case['email'] ?? '',
];

$objectLine = trim(($case['object_street'] ?? '') . ', ' . ($case['object_zip'] ?? '') . ' ' . ($case['object_city'] ?? ''), ' ,');
if ($objectLine === '') {
    $objectLine = trim((string) ($case['project_address'] ?? ''));
}

$metaRows = [
    'Protokoll-Nr.:' => (string) $case['case_number'],
    'Erstellt am:' => date('d.m.Y'),
    'Einsatzzeitraum:' => TrockenlegungService::formatDate($case['actual_start'] ?: $case['planned_start'])
        . ' – ' . TrockenlegungService::formatDate($case['actual_end'] ?: $case['planned_end']),
    'Schaden-Nr.:' => (string) ($case['insurance_claim_number'] ?: '–'),
];
if (!empty($case['project_number'])) {
    $metaRows['Projekt:'] = (string) $case['project_number'];
}

$pdf = new MYPDF('P', 'mm', 'A4', true, 'UTF-8', false);
$pdf->company = $company;
$pdf->brandRibbonRgb = pdfResolveBrandDarkBlueFromLogo($company);
$pdf->pdfDocType = 'drying';
$pdf->pdfHeaderTitle = '';
$pdf->SetCreator((string) ($company['name'] ?? 'MasterDesk'));
$pdf->SetAuthor((string) ($company['name'] ?? 'MasterDesk'));
$pdf->SetTitle('Trocknungsprotokoll ' . $case['case_number']);
$pdf->setPrintHeader(true);
$pdf->setPrintFooter(true);
$pdf->SetMargins(15, 15, 15);
$pdf->SetAutoPageBreak(true, 28);
$pdf->AddPage();

$secondary = [];
if ($objectLine !== '') {
    $secondary = ['label' => 'OBJEKT / SCHADENORT', 'text' => $objectLine];
}
$contentStartY = pdfRenderDocumentAddressHeader($pdf, $company, $customer, $metaRows, 'KUNDE', 52.0, $secondary);
$subline = trim((string) $case['title']);
if (!empty($case['insurance_company'])) {
    $subline .= ($subline !== '' ? ' · ' : '') . $case['insurance_company'];
}
$y = pdfRenderDocumentTitleBlock($pdf, 'Trocknungsprotokoll', $subline, $contentStartY);

pdfRenderSectionHeading($pdf, 'SCHADEN & VERSICHERUNG');
pdfRenderLabelValueRows($pdf, [
    ['Versicherer', (string) ($case['insurance_company'] ?: '–')],
    ['Policen-Nr.', (string) ($case['insurance_policy_number'] ?: '–')],
    ['Schadennummer', (string) ($case['insurance_claim_number'] ?: '–')],
    ['Sachbearbeiter', (string) ($case['insurance_contact'] ?: '–')],
    ['Schadendatum', TrockenlegungService::formatDate($case['damage_date'])],
    ['Ursache', TrockenlegungService::DAMAGE_CAUSES[$case['damage_cause']] ?? (string) ($case['damage_cause'] ?: '–')],
    ['Schadenart', (string) ($case['damage_type'] ?: '–')],
    ['Betroffene Fläche', $case['area_m2'] !== null ? number_format((float) $case['area_m2'], 1, ',', '.') . ' m²' : '–'],
    ['Räume / Bereiche', (string) ($case['room_description'] ?: '–')],
    ['Techniker', trim((string) ($case['technician_name'] ?? '')) ?: '–'],
]);
$pdf->Ln(2);

$docs = [];
if (!empty($case['offer_number'])) {
    $docs[] = ['Angebot', (string) $case['offer_number']];
}
if (!empty($case['order_number'])) {
    $docs[] = ['Auftrag', (string) $case['order_number']];
}
if (!empty($case['invoice_number'])) {
    $docs[] = ['Rechnung', (string) $case['invoice_number']];
}
if (!empty($case['project_number'])) {
    $docs[] = ['Projekt', (string) ($case['project_number'] . ' · ' . $case['project_name'])];
}
if ($docs !== []) {
    pdfRenderSectionHeading($pdf, 'VERKNÜPFTE BELEGE');
    pdfRenderLabelValueRows($pdf, $docs);
    $pdf->Ln(2);
}

pdfRenderSectionHeading($pdf, 'EINGESETZTE GERÄTE & STROMNACHWEIS');
$pdf->SetFillColor(240, 240, 240);
$pdf->SetFont('helvetica', 'B', 7);
$pdf->SetTextColor(30, 30, 30);
$pdf->SetX(15);
$pdf->Cell(22, 6, 'Inventar', 1, 0, 'L', true);
$pdf->Cell(48, 6, 'Gerät / Type', 1, 0, 'L', true);
$pdf->Cell(22, 6, 'kW/h', 1, 0, 'R', true);
$pdf->Cell(22, 6, 'Stunden', 1, 0, 'R', true);
$pdf->Cell(22, 6, 'kWh', 1, 0, 'R', true);
$pdf->Cell(44, 6, 'Nachweis', 1, 1, 'L', true);
$pdf->SetFont('helvetica', '', 7);
if ($energy['devices'] === []) {
    $pdf->SetX(15);
    $pdf->Cell(180, 6, 'Keine Geräte dokumentiert.', 1, 1, 'L');
} else {
    foreach ($energy['devices'] as $en) {
        $d = $en['row'];
        $label = trim((string) ($d['name'] ?? ''));
        $type = trim(($d['brand'] ?? '') . ' ' . ($d['type_model'] ?? ''));
        if ($type !== '') {
            $label .= ' / ' . $type;
        }
        $kw = $d['consumption_kwh_per_hour'] ?? $d['power_kw'];
        $pdf->SetX(15);
        $pdf->Cell(22, 6, (string) $d['inventory_number'], 1, 0, 'L');
        $pdf->Cell(48, 6, mb_substr($label, 0, 42), 1, 0, 'L');
        $pdf->Cell(22, 6, $kw !== null ? number_format((float) $kw, 3, ',', '.') : '–', 1, 0, 'R');
        $pdf->Cell(22, 6, number_format((float) $en['hours'], 1, ',', '.'), 1, 0, 'R');
        $pdf->Cell(22, 6, number_format((float) $en['kwh'], 1, ',', '.'), 1, 0, 'R');
        $pdf->Cell(44, 6, (string) $en['method'], 1, 1, 'L');
    }
}
$pdf->Ln(1);
$stromRows = [
    ['Trocknungsdauer', $energy['days'] > 0 ? $energy['days'] . ' Tage' : '–'],
    ['Betriebsstunden gesamt', number_format((float) $energy['hours'], 1, ',', '.') . ' h'],
    ['Stromverbrauch (Mehrverbrauch)', number_format((float) $energy['kwh'], 1, ',', '.') . ' kWh'],
];
if ($energy['rate'] > 0) {
    $stromRows[] = ['Verbrauchspreis', number_format((float) $energy['rate'], 4, ',', '.') . ' €/kWh'];
    $stromRows[] = ['Stromkosten', number_format((float) $energy['cost'], 2, ',', '.') . ' €'];
}
pdfRenderLabelValueRows($pdf, $stromRows);
$pdf->SetFont('helvetica', '', 7);
$pdf->SetTextColor(90, 90, 90);
$pdf->SetX(15);
$pdf->MultiCell(180, 4, 'kWh aus dokumentierter Zählerdifferenz (Start- und Endstand am Einsatz), sonst Leistungsaufnahme (kW) × Betriebsstunden. Betriebsstunden aus Stundenzähler oder durchgehender Laufzeit (Aufstellung bis Abbau bzw. jetzt). Grundlage für die Erstattung des Mehrverbrauchs durch die Gebäudeversicherung.', 0, 'L');
$pdf->Ln(2);

if ($points !== []) {
    pdfRenderSectionHeading($pdf, 'MESSSTELLEN');
    $pointRows = [];
    foreach ($points as $p) {
        $pointRows[] = [
            $p['name'] . (!empty($p['is_reference']) ? ' (Referenz)' : ''),
            trim((string) ($p['material'] ?? '') . ' ' . ($p['location_note'] ?? '')),
        ];
    }
    pdfRenderLabelValueRows($pdf, $pointRows);
    $pdf->Ln(2);
}

pdfRenderSectionHeading($pdf, 'FEUCHTIGKEITSMESSUNGEN');
$pdf->SetFillColor(240, 240, 240);
$pdf->SetFont('helvetica', 'B', 7);
$pdf->SetX(15);
$pdf->Cell(28, 6, 'Datum / Zeit', 1, 0, 'L', true);
$pdf->Cell(42, 6, 'Messstelle', 1, 0, 'L', true);
$pdf->Cell(28, 6, 'Material', 1, 0, 'R', true);
$pdf->Cell(22, 6, '°C', 1, 0, 'R', true);
$pdf->Cell(22, 6, '% rF', 1, 0, 'R', true);
$pdf->Cell(38, 6, 'Bemerkung', 1, 1, 'L', true);
$pdf->SetFont('helvetica', '', 7);
if ($measurements === []) {
    $pdf->SetX(15);
    $pdf->Cell(180, 6, 'Keine Messwerte erfasst.', 1, 1, 'L');
} else {
    $chrono = array_reverse($measurements);
    foreach ($chrono as $m) {
        $mat = $m['material_moisture'] !== null
            ? number_format((float) $m['material_moisture'], 1, ',', '.') . ' ' . (TrockenlegungService::MOISTURE_UNITS[$m['moisture_unit']] ?? '')
            : '–';
        $pdf->SetX(15);
        $pdf->Cell(28, 6, TrockenlegungService::formatDateTime($m['measured_at']), 1, 0, 'L');
        $pdf->Cell(42, 6, mb_substr((string) ($m['point_name'] ?: '–'), 0, 28), 1, 0, 'L');
        $pdf->Cell(28, 6, $mat, 1, 0, 'R');
        $pdf->Cell(22, 6, $m['air_temp_c'] !== null ? number_format((float) $m['air_temp_c'], 1, ',', '.') : '–', 1, 0, 'R');
        $pdf->Cell(22, 6, $m['air_humidity_rh'] !== null ? number_format((float) $m['air_humidity_rh'], 1, ',', '.') : '–', 1, 0, 'R');
        $pdf->Cell(38, 6, mb_substr((string) ($m['notes'] ?? ''), 0, 24), 1, 1, 'L');
    }
}
$pdf->Ln(3);

pdfRenderSectionHeading($pdf, 'TROCKENHEITS-BESCHEINIGUNG');
pdfRenderLabelValueRows($pdf, [
    ['Ergebnis', TrockenlegungService::RESULTS[$case['drying_result']] ?? (string) $case['drying_result']],
    ['Befund', (string) ($case['result_notes'] ?: '–')],
]);
$pdf->Ln(8);
$pdf->SetFont('helvetica', '', 8);
$pdf->SetTextColor(30, 30, 30);
$pdf->SetX(15);
$pdf->Cell(80, 5, '______________________________', 0, 0, 'L');
$pdf->Cell(20, 5, '', 0, 0, 'L');
$pdf->Cell(80, 5, '______________________________', 0, 1, 'L');
$pdf->SetX(15);
$pdf->SetTextColor(100, 100, 100);
$pdf->Cell(80, 5, 'Fachbetrieb / Techniker, Datum', 0, 0, 'L');
$pdf->Cell(20, 5, '', 0, 0, 'L');
$pdf->Cell(80, 5, 'Auftraggeber / Versicherung', 0, 1, 'L');

$pdf->Ln(6);
$pdf->SetFont('helvetica', '', 7);
$pdf->SetTextColor(110, 110, 110);
$pdf->SetX(15);
$pdf->MultiCell(180, 3.6, "Dieses Protokoll dokumentiert die technische Trocknung gemäß branchenüblicher Anforderungen (u. a. VdS-Praxis, DIN 4108-3). Es belegt Notwendigkeit, Gerätelaufzeit, Strommehrverbrauch und den Feuchteverlauf bis zur Ausgleichsfeuchte. Bitte zusammen mit dem Stromtarif (letzte Rechnung) bei der Gebäude- oder Hausratversicherung einreichen.", 0, 'L');

$filename = 'Trocknungsprotokoll_' . preg_replace('/[^A-Za-z0-9_-]/', '_', (string) $case['case_number']) . '.pdf';
while (ob_get_level() > 0) {
    ob_end_clean();
}
$pdf->Output($filename, 'I');
exit;
