<?php
/**
 * Arbeitsbericht-PDF (TCPDF). Gliederung wie ein Einsatzbericht, Inhalt Sorglos24.
 */

function sorglos_render_work_report_pdf(array $bundle): string
{
    $tcpdf = __DIR__ . '/../../vendor/tcpdf/tcpdf.php';
    if (!is_file($tcpdf)) {
        return '';
    }
    require_once $tcpdf;
    if (!class_exists('Settings')) {
        require_once __DIR__ . '/../settings/settings.class.php';
    }

    $report = $bundle['report'];
    $project = $bundle['project'] ?? [];
    $context = $bundle['context'] ?? [];
    $company = Settings::getCompanyData();
    $companyName = trim((string) ($company['name'] ?? ''));
    if ($companyName === '' || $companyName === 'Ihr Unternehmen') {
        $companyName = 'Sorglos24';
        $company['name'] = $companyName;
    }

    $docNumber = trim((string) ($report['report_number'] ?? ''));
    if ($docNumber === '') {
        $docNumber = 'Nr. ' . (int) ($report['id'] ?? 0);
    }

    if (!class_exists('SorglosWorkReportPdf')) {
        class SorglosWorkReportPdf extends TCPDF
        {
            public string $footerLine = '';

            public function Header(): void
            {
            }

            public function Footer(): void
            {
                $this->SetY(-14);
                $this->SetFont('dejavusans', '', 8);
                $this->SetTextColor(100, 116, 139);
                $this->Cell(0, 8, $this->footerLine . '  ·  Seite ' . $this->getAliasNumPage() . '/' . $this->getAliasNbPages(), 0, 0, 'C');
            }
        }
    }

    $pdf = new SorglosWorkReportPdf('P', 'mm', 'A4', true, 'UTF-8', false);
    $pdf->footerLine = $companyName;
    $pdf->SetCreator($companyName);
    $pdf->SetAuthor($companyName);
    $pdf->SetTitle('Arbeitsbericht ' . $docNumber);
    $pdf->setPrintHeader(false);
    $pdf->setPrintFooter(true);
    $pdf->SetMargins(15, 14, 15);
    $pdf->SetAutoPageBreak(true, 18);
    $pdf->AddPage();

    $blue = [37, 99, 235];
    $text = [30, 41, 59];
    $muted = [100, 116, 139];

    $logoPath = '';
    $logo = trim((string) ($company['logo'] ?? ''));
    if ($logo !== '') {
        $candidate = __DIR__ . '/../../' . ltrim($logo, '/');
        $ext = strtolower(pathinfo($candidate, PATHINFO_EXTENSION));
        if (is_file($candidate) && in_array($ext, ['jpg', 'jpeg', 'png', 'gif'], true)) {
            $logoPath = $candidate;
        }
    }
    if ($logoPath !== '') {
        $pdf->Image($logoPath, 15, 12, 28, 0, '', '', '', false, 150);
        $textX = 46;
    } else {
        $pdf->SetFillColor($blue[0], $blue[1], $blue[2]);
        $pdf->RoundedRect(15, 12, 16, 16, 2, '1111', 'F');
        $pdf->SetTextColor(255, 255, 255);
        $pdf->SetFont('dejavusans', 'B', 14);
        $pdf->SetXY(15, 12);
        $pdf->Cell(16, 16, mb_substr($companyName, 0, 1), 0, 0, 'C');
        $textX = 34;
    }

    $pdf->SetTextColor($text[0], $text[1], $text[2]);
    $pdf->SetXY($textX, 12);
    $pdf->SetFont('dejavusans', 'B', 12);
    $pdf->Cell(70, 6, $companyName, 0, 1, 'L');
    $pdf->SetFont('dejavusans', '', 8);
    $pdf->SetTextColor($muted[0], $muted[1], $muted[2]);
    $pdf->SetX($textX);
    $street = trim((string) ($company['street'] ?? ''));
    if ($street !== '') {
        $pdf->Cell(70, 4, $street, 0, 1, 'L');
        $pdf->SetX($textX);
    }
    $place = trim(((string) ($company['zip'] ?? '')) . ' ' . ((string) ($company['city'] ?? '')));
    if ($place !== '') {
        $pdf->Cell(70, 4, $place, 0, 1, 'L');
        $pdf->SetX($textX);
    }
    $phone = trim((string) ($company['phone'] ?? ''));
    if ($phone !== '') {
        $pdf->Cell(70, 4, $phone, 0, 1, 'L');
    }

    $pdf->SetXY(120, 12);
    $pdf->SetFont('dejavusans', 'B', 16);
    $pdf->SetTextColor($blue[0], $blue[1], $blue[2]);
    $pdf->Cell(75, 8, 'ARBEITSBERICHT', 0, 1, 'R');
    $pdf->SetX(120);
    $pdf->SetFont('dejavusans', '', 9);
    $pdf->SetTextColor($text[0], $text[1], $text[2]);
    $pdf->Cell(75, 5, $docNumber, 0, 1, 'R');

    $yStart = max(36, $pdf->GetY() + 4);
    $customer = $bundle['customer'] ?? null;
    $customerName = '';
    if (is_array($customer)) {
        $customerName = Sorglos24::customerLabel($customer);
        if ($customerName === '') {
            $customerName = trim((string) ($customer['company_name'] ?? ''));
        }
        if ($customerName === '') {
            $customerName = trim(((string) ($customer['first_name'] ?? '')) . ' ' . ((string) ($customer['last_name'] ?? '')));
        }
    }
    $custStreet = '';
    $custPlace = '';
    if (is_array($customer)) {
        $custStreet = trim(trim((string) ($customer['street'] ?? '')) . ' ' . trim((string) ($customer['house_number'] ?? '')));
        $custPlace = trim(trim((string) ($customer['zip_code'] ?? '')) . ' ' . trim((string) ($customer['city'] ?? '')));
    }

    $weg = trim((string) ($report['weg_label'] ?? ''));
    if ($weg === '') {
        $weg = trim((string) ($context['weg_label'] ?? ''));
    }
    $top = trim((string) ($report['top_label'] ?? ''));
    if ($top === '') {
        $top = trim((string) ($context['top_label'] ?? ''));
    }
    $siteStreet = trim((string) ($report['site_street'] ?? ''));
    if ($siteStreet === '') {
        $siteStreet = trim((string) ($context['site_street'] ?? ''));
    }
    $sitePlace = trim(trim((string) ($report['site_zip'] ?? $context['site_zip'] ?? '')) . ' ' . trim((string) ($report['site_city'] ?? $context['site_city'] ?? '')));

    $yLeft = s24_pdf_party($pdf, 15, $yStart, 90, 'Auftraggeber', array_values(array_filter([$customerName, $custStreet, $custPlace])));
    $objectLines = array_values(array_filter([$weg, $top, $siteStreet, $sitePlace]));
    if ($objectLines === []) {
        $objectLines = [trim((string) (($project['project_number'] ?? '') . ' ' . ($project['name'] ?? '')))];
    }
    $yLeft = s24_pdf_party($pdf, 15, $yLeft + 2, 90, 'Objekt / WEG / Top', $objectLines);

    $contact = trim((string) ($report['customer_contact_name'] ?? ''));
    if ($contact === '') {
        $contact = trim((string) ($context['contact_name'] ?? ''));
    }
    $contactPhone = trim((string) ($report['customer_contact_phone'] ?? ''));
    if ($contactPhone === '') {
        $contactPhone = trim((string) ($context['contact_phone'] ?? ''));
    }
    $tech = '';
    if (!empty($bundle['technician']) && is_array($bundle['technician'])) {
        $tech = trim(((string) ($bundle['technician']['first_name'] ?? '')) . ' ' . ((string) ($bundle['technician']['last_name'] ?? '')));
    }
    $statusKey = (string) ($report['report_status'] ?? 'draft');
    $status = Sorglos24::REPORT_STATUSES[$statusKey] ?? $statusKey;
    $projectLabel = trim((string) (($project['project_number'] ?? '') . ' ' . ($project['name'] ?? '')));
    $info = [
        ['Berichtnummer', $docNumber],
        ['Datum', s24_pdf_date((string) ($report['work_date'] ?? ''))],
        ['Projekt', $projectLabel !== '' ? $projectLabel : '–'],
    ];
    if (!empty($bundle['order']['order_number'])) {
        $info[] = ['Auftrag', (string) $bundle['order']['order_number']];
    }
    $info[] = ['Ansprechperson', $contact !== '' ? $contact : '–'];
    $info[] = ['Telefon', $contactPhone !== '' ? $contactPhone : '–'];
    $info[] = ['Techniker', $tech !== '' ? $tech : '–'];
    $info[] = ['Status', $status !== '' ? $status : '–'];

    $pdf->SetXY(115, $yStart);
    foreach ($info as $row) {
        $pdf->SetX(115);
        $pdf->SetFont('dejavusans', '', 8);
        $pdf->SetTextColor($muted[0], $muted[1], $muted[2]);
        $pdf->Cell(28, 4.6, $row[0], 0, 0, 'L');
        $pdf->SetFont('dejavusans', 'B', 8);
        $pdf->SetTextColor($text[0], $text[1], $text[2]);
        $pdf->MultiCell(52, 4.6, (string) $row[1], 0, 'R', false, 1);
    }
    $pdf->SetY(max($yLeft, $pdf->GetY()) + 4);

    s24_pdf_types($pdf, $report, $project, $text, $muted);
    $titles = Sorglos24::workReportTitles();
    s24_pdf_section($pdf, $titles['leistung'], $blue, $text);
    s24_pdf_text($pdf, (string) ($report['work_description'] ?? $report['notes'] ?? ''), $text);

    if (trim((string) ($report['defects_found'] ?? '')) !== '') {
        s24_pdf_section($pdf, $titles['maengel'], $blue, $text);
        s24_pdf_text($pdf, (string) $report['defects_found'], $text);
    }
    if (trim((string) ($report['recommendations'] ?? '')) !== '') {
        s24_pdf_section($pdf, $titles['empfehlungen'], $blue, $text);
        s24_pdf_text($pdf, (string) $report['recommendations'], $text);
    }

    s24_pdf_section($pdf, $titles['trocken'], $blue, $text);
    s24_pdf_devices($pdf, $bundle['devices'] ?? [], $text, $muted);

    if (trim((string) ($report['equipment_used'] ?? '')) !== '') {
        s24_pdf_section($pdf, $titles['weitere'], $blue, $text);
        s24_pdf_text($pdf, (string) $report['equipment_used'], $text);
    }

    s24_pdf_section($pdf, $titles['zeit'], $blue, $text);
    s24_pdf_times($pdf, $bundle, $text, $muted);

    $travel = [];
    if (($report['travel_km'] ?? '') !== '' && $report['travel_km'] !== null) {
        $travel[] = number_format((float) $report['travel_km'], 1, ',', '.') . ' km';
    }
    if (($report['travel_time_hours'] ?? '') !== '' && $report['travel_time_hours'] !== null) {
        $travel[] = number_format((float) $report['travel_time_hours'], 2, ',', '.') . ' h Wegezeit';
    }
    if (trim((string) ($report['travel_note'] ?? '')) !== '') {
        $travel[] = trim((string) $report['travel_note']);
    }
    if ($travel !== []) {
        $pdf->Ln(1);
        $pdf->SetFont('dejavusans', '', 9);
        $pdf->SetTextColor($text[0], $text[1], $text[2]);
        $pdf->MultiCell(180, 5, 'Anfahrt: ' . implode(' · ', $travel), 0, 'L');
    }
    if (!empty($report['followup_date'])) {
        $pdf->SetFont('dejavusans', 'B', 9);
        $pdf->Cell(0, 5, 'Nächste Kontrolle: ' . s24_pdf_date((string) $report['followup_date']), 0, 1);
    }

    s24_pdf_section($pdf, $titles['material'], $blue, $text);
    $pdf->SetFont('dejavusans', '', 9);
    $pdf->SetTextColor($text[0], $text[1], $text[2]);
    $materials = $bundle['materials'] ?? [];
    if ($materials === []) {
        $pdf->Cell(0, 5, '–', 0, 1);
    } else {
        foreach ($materials as $mat) {
            $line = trim((string) (($mat['quantity'] ?? '') !== '' && $mat['quantity'] !== null ? $mat['quantity'] . ' ' : '') . ($mat['description'] ?? ''));
            if (!empty($mat['article_number'])) {
                $line .= ' (Art.-Nr. ' . $mat['article_number'] . ')';
            }
            $pdf->Cell(5, 5, '•', 0, 0);
            $pdf->MultiCell(175, 5, $line, 0, 'L');
        }
    }

    s24_pdf_section($pdf, $titles['positionen'], $blue, $text);
    s24_pdf_lines($pdf, $bundle['lines'] ?? [], $text, $muted);

    s24_pdf_photos($pdf, $bundle['photos'] ?? [], $blue, $text);
    s24_pdf_signatures($pdf, $report, $tech, $text, $muted);

    return $pdf->Output('', 'S');
}

function s24_pdf_date(string $value): string
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}/', $value)) {
        return '–';
    }
    $ts = strtotime(substr($value, 0, 10));
    return $ts ? date('d.m.Y', $ts) : '–';
}

function s24_pdf_section(TCPDF $pdf, string $title, array $blue, array $text): void
{
    if ($pdf->GetY() > 250) {
        $pdf->AddPage();
    }
    $pdf->Ln(2);
    $pdf->SetFont('dejavusans', 'B', 11);
    $pdf->SetTextColor($blue[0], $blue[1], $blue[2]);
    $pdf->Cell(0, 6, mb_strtoupper($title, 'UTF-8'), 0, 1, 'L');
    $y = $pdf->GetY();
    $pdf->SetDrawColor($blue[0], $blue[1], $blue[2]);
    $pdf->Line(15, $y, 195, $y);
    $pdf->Ln(2);
    $pdf->SetTextColor($text[0], $text[1], $text[2]);
    $pdf->SetFont('dejavusans', '', 9);
}

/** @param list<string> $lines */
function s24_pdf_party(TCPDF $pdf, float $x, float $y, float $w, string $title, array $lines): float
{
    $pdf->SetXY($x, $y);
    $pdf->SetFont('dejavusans', 'B', 8);
    $pdf->SetTextColor(37, 99, 235);
    $pdf->Cell($w, 5, mb_strtoupper($title, 'UTF-8'), 0, 1, 'L');
    $pdf->SetTextColor(30, 41, 59);
    if ($lines === []) {
        $pdf->SetX($x);
        $pdf->SetFont('dejavusans', '', 9);
        $pdf->Cell($w, 5, '–', 0, 1, 'L');
        return $pdf->GetY();
    }
    foreach ($lines as $i => $line) {
        $pdf->SetX($x);
        $pdf->SetFont('dejavusans', $i === 0 ? 'B' : '', 9);
        $pdf->MultiCell($w, 4.5, $line, 0, 'L');
    }
    return $pdf->GetY();
}

function s24_pdf_types(TCPDF $pdf, array $report, array $project, array $text, array $muted): void
{
    $flags = [
        'type_brand' => ['B', 'Brandschaden'],
        'type_water' => ['W', 'Wasserschaden'],
        'type_sanierung' => ['S', 'Sanierung'],
        'type_renovierung' => ['R', 'Renovierung'],
    ];
    $any = !empty($report['type_brand']) || !empty($report['type_water']) || !empty($report['type_sanierung'])
        || !empty($report['type_renovierung']) || !empty($report['type_other']);
    $damage = strtoupper(trim((string) ($project['damage_type'] ?? '')));
    $pdf->SetFont('dejavusans', 'B', 8);
    $pdf->SetTextColor($text[0], $text[1], $text[2]);
    $pdf->Cell(28, 5, 'Schadenart', 0, 0, 'L');
    $pdf->SetFont('dejavusans', '', 8);
    foreach ($flags as $key => [$letter, $label]) {
        $on = !empty($report[$key]) || (!$any && $damage === $letter);
        $pdf->Cell(4, 4, $on ? 'X' : '', 1, 0, 'C');
        $pdf->Cell(2, 4, '', 0, 0);
        $pdf->Cell(32, 4, $label, 0, 0, 'L');
    }
    $pdf->Ln(6);
    $otherOn = !empty($report['type_other']);
    $otherText = trim((string) ($report['type_other_text'] ?? ''));
    $pdf->SetX(43);
    $pdf->Cell(4, 4, $otherOn ? 'X' : '', 1, 0, 'C');
    $pdf->Cell(2, 4, '', 0, 0);
    $pdf->SetTextColor($muted[0], $muted[1], $muted[2]);
    $pdf->Cell(0, 4, 'Sonstiges' . ($otherText !== '' ? ': ' . $otherText : ''), 0, 1, 'L');
    $pdf->Ln(1);
}

function s24_pdf_text(TCPDF $pdf, string $text, array $color): void
{
    $pdf->SetFont('dejavusans', '', 9);
    $pdf->SetTextColor($color[0], $color[1], $color[2]);
    $text = trim($text);
    if ($text === '') {
        $pdf->Cell(0, 5, '–', 0, 1);
        return;
    }
    foreach (preg_split("/\r\n|\n|\r/", $text) ?: [] as $line) {
        $line = trim($line);
        if ($line === '') {
            $pdf->Ln(1);
            continue;
        }
        $bullet = false;
        if (str_starts_with($line, '*')) {
            $bullet = true;
            $line = trim(substr($line, 1));
        }
        if ($bullet) {
            $pdf->Cell(5, 5, '•', 0, 0);
            $pdf->MultiCell(175, 5, $line, 0, 'L');
        } else {
            $pdf->MultiCell(180, 5, $line, 0, 'L');
        }
    }
}

function s24_pdf_devices(TCPDF $pdf, array $devices, array $text, array $muted): void
{
    $pdf->SetFont('dejavusans', '', 9);
    $pdf->SetTextColor($text[0], $text[1], $text[2]);
    $cats = Sorglos24::categories();
    $shown = 0;
    foreach ($devices as $device) {
        $cat = $cats[$device['category'] ?? ''] ?? (string) ($device['category'] ?? '');
        $line = trim((string) ($device['inventory_number'] ?? '') . '  ' . (string) ($device['name'] ?? ''));
        if ($cat !== '') {
            $line .= ' · ' . $cat;
        }
        $line .= ' · MDDRY:' . (string) ($device['inventory_number'] ?? '');
        if (!empty($device['from']) || !empty($device['days'])) {
            $line .= ' · ' . (string) ($device['from'] ?? '') . '–' . (string) ($device['to'] ?? '');
            $line .= ' · ' . (int) ($device['days'] ?? 0) . ' Tage';
            $line .= ' · ' . number_format((float) ($device['kwh_per_day'] ?? 0), 2, ',', '.') . ' kWh/Tag';
            $line .= ' · Energie ' . number_format((float) ($device['energy'] ?? 0), 2, ',', '.') . ' kWh';
        }
        if (!empty($device['returned_at'])) {
            $line .= ' (zurück)';
        }
        $pdf->Cell(5, 5, '•', 0, 0);
        $pdf->MultiCell(175, 5, $line, 0, 'L');
        $shown++;
    }
    if ($shown === 0) {
        $pdf->SetTextColor($muted[0], $muted[1], $muted[2]);
        $pdf->Cell(0, 5, 'Keine Trocknungsgeräte auf diesem Projekt.', 0, 1);
    }
}

function s24_pdf_times(TCPDF $pdf, array $bundle, array $text, array $muted): void
{
    $entries = $bundle['time_entries'] ?? [];
    $report = $bundle['report'];
    $w = [62, 22, 22, 22, 52];
    $pdf->SetFillColor(241, 245, 249);
    $pdf->SetFont('dejavusans', 'B', 8);
    $pdf->SetTextColor($muted[0], $muted[1], $muted[2]);
    foreach (['Name', 'Von', 'Bis', 'Stunden', 'Anmerkung'] as $i => $head) {
        $align = $i === 3 ? 'R' : 'L';
        $pdf->Cell($w[$i], 6, mb_strtoupper($head, 'UTF-8'), 0, 0, $align, true);
    }
    $pdf->Ln();
    $pdf->SetFont('dejavusans', '', 8);
    $pdf->SetTextColor($text[0], $text[1], $text[2]);
    $gross = 0.0;
    if ($entries === [] && (float) ($report['hours'] ?? 0) > 0) {
        $entries = [[
            'worker_name' => 'Mitarbeiter',
            'time_from' => '08:00:00',
            'time_to' => null,
            'hours' => $report['hours'],
            'note' => '',
        ]];
    }
    if ($entries === []) {
        $pdf->Cell(0, 5, '–', 0, 1);
    }
    foreach ($entries as $entry) {
        $hours = (float) ($entry['hours'] ?? 0);
        $gross += $hours;
        $pdf->Cell($w[0], 6, (string) ($entry['worker_name'] ?? ''), 0, 0, 'L');
        $pdf->Cell($w[1], 6, s24_pdf_clock($entry['time_from'] ?? ''), 0, 0, 'C');
        $pdf->Cell($w[2], 6, s24_pdf_clock($entry['time_to'] ?? ''), 0, 0, 'C');
        $pdf->Cell($w[3], 6, number_format($hours, 2, ',', '.'), 0, 0, 'R');
        $pdf->Cell($w[4], 6, (string) ($entry['note'] ?? ''), 0, 1, 'L');
    }
    $breakSum = (float) ($report['break_hours'] ?? 0);
    $breaks = $bundle['breaks'] ?? [];
    if ($breaks !== []) {
        $breakSum = 0.0;
        $pdf->Ln(1);
        $pdf->SetFont('dejavusans', 'B', 8);
        $pdf->SetTextColor($muted[0], $muted[1], $muted[2]);
        $pdf->Cell(0, 5, 'PAUSEN', 0, 1, 'L');
        $pdf->SetFont('dejavusans', '', 8);
        $pdf->SetTextColor($text[0], $text[1], $text[2]);
        foreach ($breaks as $break) {
            $dur = (float) ($break['duration_hours'] ?? 0);
            $breakSum += $dur;
            $pdf->Cell($w[0], 5, 'Pause', 0, 0, 'L');
            $pdf->Cell($w[1], 5, s24_pdf_clock($break['time_from'] ?? ''), 0, 0, 'C');
            $pdf->Cell($w[2], 5, s24_pdf_clock($break['time_to'] ?? ''), 0, 0, 'C');
            $pdf->Cell($w[3], 5, number_format($dur, 2, ',', '.'), 0, 0, 'R');
            $pdf->Cell($w[4], 5, (string) ($break['note'] ?? ''), 0, 1, 'L');
        }
    }
    $net = max(0, round($gross - $breakSum, 2));
    if (isset($report['net_hours']) && $report['net_hours'] !== null && $entries !== []) {
        $net = (float) $report['net_hours'];
    }
    $pdf->SetFont('dejavusans', 'B', 8);
    $pdf->Cell($w[0] + $w[1] + $w[2], 6, $breakSum > 0 ? 'Brutto' : 'Gesamt', 0, 0, 'R');
    $pdf->Cell($w[3], 6, number_format($gross, 2, ',', '.'), 0, 1, 'R');
    if ($breakSum > 0) {
        $pdf->Cell($w[0] + $w[1] + $w[2], 6, 'Pausen gesamt', 0, 0, 'R');
        $pdf->Cell($w[3], 6, number_format($breakSum, 2, ',', '.'), 0, 1, 'R');
        $pdf->Cell($w[0] + $w[1] + $w[2], 6, 'Netto-Arbeitszeit', 0, 0, 'R');
        $pdf->Cell($w[3], 6, number_format($net, 2, ',', '.'), 0, 1, 'R');
    }
}

function s24_pdf_clock($value): string
{
    $value = trim((string) $value);
    if ($value === '') {
        return '';
    }
    return substr($value, 0, 5);
}

function s24_pdf_lines(TCPDF $pdf, array $lines, array $text, array $muted): void
{
    $pdf->SetFont('dejavusans', '', 9);
    $pdf->SetTextColor($text[0], $text[1], $text[2]);
    if ($lines === []) {
        $pdf->Cell(0, 5, '–', 0, 1);
        return;
    }
    $pdf->SetFillColor(241, 245, 249);
    $pdf->SetFont('dejavusans', 'B', 8);
    $pdf->SetTextColor($muted[0], $muted[1], $muted[2]);
    $pdf->Cell(100, 6, 'POSITION', 0, 0, 'L', true);
    $pdf->Cell(28, 6, 'STATUS', 0, 0, 'L', true);
    $pdf->Cell(52, 6, 'BEMERKUNG', 0, 1, 'L', true);
    $pdf->SetFont('dejavusans', '', 8);
    $pdf->SetTextColor($text[0], $text[1], $text[2]);
    foreach ($lines as $line) {
        $status = Sorglos24::LINE_STATUSES[$line['line_status'] ?? ''] ?? (string) ($line['line_status'] ?? '');
        $y = $pdf->GetY();
        $pdf->MultiCell(100, 5, (string) ($line['description'] ?? ''), 0, 'L', false, 0);
        $h = max(5, $pdf->GetLastH());
        $pdf->SetXY(115, $y);
        $pdf->Cell(28, $h, $status, 0, 0, 'L');
        $pdf->MultiCell(52, 5, (string) ($line['remark'] ?? ''), 0, 'L', false, 1);
    }
}

function s24_pdf_photos(TCPDF $pdf, array $photos, array $blue, array $text): void
{
    $usable = [];
    $root = __DIR__ . '/../../';
    foreach ($photos as $photo) {
        $abs = $root . ltrim((string) ($photo['storage_relative'] ?? ''), '/');
        if (is_file($abs) && @getimagesize($abs)) {
            $usable[] = ['path' => $abs, 'caption' => (string) ($photo['caption'] ?? '')];
        }
    }
    if ($usable === []) {
        return;
    }
    s24_pdf_section($pdf, Sorglos24::workReportTitles()['fotos'], $blue, $text);
    $colW = 85;
    $imgH = 52;
    $rowY = $pdf->GetY();
    foreach ($usable as $i => $photo) {
        if ($i % 2 === 0) {
            if ($pdf->GetY() > 220) {
                $pdf->AddPage();
            }
            $rowY = $pdf->GetY();
        }
        $x = 15 + ($i % 2) * ($colW + 10);
        try {
            $pdf->Image($photo['path'], $x, $rowY, $colW, $imgH, '', '', '', true, 120, '', false, false, 0, 'CM');
        } catch (Throwable $e) {
            continue;
        }
        $pdf->SetXY($x, $rowY + $imgH + 1);
        $pdf->SetFont('dejavusans', '', 8);
        $pdf->SetTextColor($text[0], $text[1], $text[2]);
        $caption = trim($photo['caption']);
        $pdf->MultiCell($colW, 4, $caption !== '' ? $caption : ' ', 0, 'C');
        if ($i % 2 === 1) {
            $pdf->SetY($rowY + $imgH + 10);
        }
    }
    if (count($usable) % 2 === 1) {
        $pdf->SetY($rowY + $imgH + 10);
    }
}

function s24_pdf_signatures(TCPDF $pdf, array $report, string $tech, array $text, array $muted): void
{
    if ($pdf->GetY() > 230) {
        $pdf->AddPage();
    }
    $pdf->Ln(4);
    $y = $pdf->GetY();
    $boxW = 80;
    s24_pdf_one_signature($pdf, 15, $y, $boxW, 'Unterschrift Auftragnehmer', s24_pdf_data_image($report['signature_contractor'] ?? null), $tech, s24_pdf_date((string) ($report['work_date'] ?? '')), $text, $muted);
    s24_pdf_one_signature($pdf, 110, $y, $boxW, 'Unterschrift Auftraggeber', s24_pdf_data_image($report['signature_customer'] ?? null), 'Leistungs- und Materialfreigabe', '', $text, $muted);
    $pdf->SetY($y + 42);
}

function s24_pdf_one_signature(TCPDF $pdf, float $x, float $y, float $w, string $title, ?string $bytes, string $sub, string $dateLine, array $text, array $muted): void
{
    $pdf->SetXY($x, $y);
    $pdf->SetFont('dejavusans', 'B', 8);
    $pdf->SetTextColor($text[0], $text[1], $text[2]);
    $pdf->Cell($w, 4, mb_strtoupper($title, 'UTF-8'), 0, 1, 'C');
    $imgY = $y + 6;
    if ($bytes !== null) {
        try {
            $pdf->Image('@' . $bytes, $x + 5, $imgY, $w - 10, 18, '', '', '', false, 150);
        } catch (Throwable $e) {
            $bytes = null;
        }
    }
    $pdf->Line($x + 5, $imgY + 20, $x + $w - 5, $imgY + 20);
    $pdf->SetXY($x, $imgY + 22);
    $pdf->SetFont('dejavusans', '', 8);
    $pdf->SetTextColor($muted[0], $muted[1], $muted[2]);
    $pdf->Cell($w, 4, $sub, 0, 1, 'C');
    if ($dateLine !== '' && $dateLine !== '–') {
        $pdf->SetX($x);
        $pdf->Cell($w, 4, 'Datum: ' . $dateLine, 0, 1, 'C');
    }
}

function s24_pdf_data_image($value): ?string
{
    $value = trim((string) $value);
    if ($value === '' || !str_contains($value, ',')) {
        return null;
    }
    $raw = base64_decode(substr($value, strpos($value, ',') + 1), true);
    return ($raw !== false && $raw !== '') ? $raw : null;
}
