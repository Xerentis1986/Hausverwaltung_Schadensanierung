<?php
require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/project.class.php';
require_once __DIR__ . '/../sorglos24/sorglos24.class.php';
require_once __DIR__ . '/../customers/customer.class.php';

initDatabase();
Auth::requireLogin();
$user = Auth::getCurrentUser();

$tcpdf = __DIR__ . '/../../vendor/tcpdf/tcpdf.php';
if (!is_file($tcpdf)) {
    http_response_code(500);
    echo 'PDF-Bibliothek fehlt.';
    exit;
}
require_once $tcpdf;

$list = isset($_GET['list']);
if ($list) {
    $filters = [
        'status' => $_GET['status'] ?? '',
        'damage_type' => $_GET['damage_type'] ?? '',
        'customer_id' => $_GET['customer_id'] ?? '',
        'staff_id' => $_GET['staff_id'] ?? '',
        'q' => trim((string) ($_GET['q'] ?? '')),
        'milestone_id' => (int) ($_GET['milestone_id'] ?? 0),
        'order_sql' => 'p.project_number ASC',
    ];
    $projects = Project::getAll($filters, 1000, 0);
    $statuses = array_values(array_filter(Sorglos24::projectStatuses(true), static fn ($row) => (int) ($row['id'] ?? 0) > 0));
    $flags = Sorglos24::statusFlagsFor(array_map(static fn ($row) => (int) $row['id'], $projects));
    $pdf = new TCPDF('L', 'mm', 'A4', true, 'UTF-8');
    $pdf->SetCreator('MasterDesk');
    $pdf->setPrintHeader(false);
    $pdf->setPrintFooter(false);
    $pdf->SetMargins(8, 10, 8);
    $pdf->SetAutoPageBreak(true, 12);
    $pdf->AddPage();
    $pdf->SetFont('dejavusans', 'B', 14);
    $pdf->Cell(0, 8, 'Projektliste', 0, 1);
    $pdf->SetFont('dejavusans', '', 8);
    $who = trim(((string) ($user['first_name'] ?? '')) . ' ' . ((string) ($user['last_name'] ?? '')));
    $pdf->Cell(0, 5, date('d.m.Y H:i') . ($who !== '' ? ' · ' . $who : '') . ' · ' . count($projects) . ' Zeilen laut Filter', 0, 1);
    $pdf->Ln(2);
    $heads = array_merge(['Nummer', 'Name', 'Kurzbeschreibung', 'Kunde'], array_map(static fn ($s) => (string) $s['name'], $statuses));
    $w = [28, 55, 48, 40];
    $rest = max(12, (277 - array_sum($w)) / max(1, count($statuses)));
    foreach ($statuses as $_s) {
        $w[] = $rest;
    }
    $pdf->SetFont('dejavusans', 'B', 7);
    $pdf->SetFillColor(241, 245, 249);
    foreach ($heads as $i => $head) {
        $pdf->Cell($w[$i], 6, $head, 0, 0, 'L', true);
    }
    $pdf->Ln();
    $pdf->SetFont('dejavusans', '', 7);
    foreach ($projects as $project) {
        if ($pdf->GetY() > 190) {
            $pdf->AddPage();
        }
        $customer = trim((string) (($project['company_name'] ?? '') ?: trim(($project['first_name'] ?? '') . ' ' . ($project['last_name'] ?? ''))));
        $cells = [
            (string) $project['project_number'],
            (string) $project['name'],
            (string) ($project['short_description'] ?? ''),
            $customer,
        ];
        foreach ($statuses as $status) {
            $cells[] = !empty($flags[(int) $project['id']][(int) $status['id']]) ? 'ja' : '';
        }
        $y = $pdf->GetY();
        $x = $pdf->GetX();
        $h = 6;
        foreach ($cells as $i => $cell) {
            $pdf->MultiCell($w[$i], $h, $cell, 0, 'L', false, 0, '', '', true, 0, false, true, $h, 'M');
        }
        $pdf->Ln();
        if ($pdf->GetY() < $y + $h) {
            $pdf->SetY($y + $h);
        }
    }
    $pdf->Output('projekte-' . date('Ymd') . '.pdf', 'I');
    exit;
}

$id = (int) ($_GET['id'] ?? 0);
$project = $id > 0 ? Project::getById($id) : null;
if (!$project) {
    http_response_code(404);
    echo 'Projekt nicht gefunden.';
    exit;
}
$customers = [];
foreach (Sorglos24::projectCustomerIds($id) as $cid) {
    $row = db()->fetchOne('SELECT * FROM customers WHERE id = ?', [$cid]);
    if ($row) {
        $customers[] = $row;
    }
}
$staff = [];
foreach (Sorglos24::projectMemberIds($id) as $uid) {
    $row = db()->fetchOne('SELECT first_name, last_name FROM users WHERE id = ?', [$uid]);
    if ($row) {
        $staff[] = trim($row['first_name'] . ' ' . $row['last_name']);
    }
}
$statuses = Sorglos24::projectStatuses(false);
$flags = array_flip(Sorglos24::projectStatusIds($id));
$typeName = (string) ($project['damage_type'] ?? '');
foreach (Sorglos24::projectTypes(false) as $type) {
    if (($type['code'] ?? '') === ($project['damage_type'] ?? '')) {
        $typeName = (string) $type['name'] . ' (' . $type['code'] . ')';
    }
}
$contacts = [];
foreach ($customers as $customer) {
    if (!db()->tableExists('customer_contacts')) {
        break;
    }
    $rows = db()->fetchAll('SELECT * FROM customer_contacts WHERE customer_id = ? ORDER BY id', [(int) $customer['id']]);
    foreach ($rows as $row) {
        $contacts[] = trim($row['first_name'] . ' ' . $row['last_name'])
            . ' · ' . ((($row['contact_kind'] ?? '') === 'mieter') ? 'Mieter' : 'Ansprechpartner')
            . ((isset($row['is_active']) && (int) $row['is_active'] === 0) ? ' · inaktiv' : '')
            . ' · ' . Sorglos24::customerLabel($customer);
    }
}

$pdf = new TCPDF('P', 'mm', 'A4', true, 'UTF-8');
$pdf->SetCreator('MasterDesk');
$pdf->setPrintHeader(false);
$pdf->setPrintFooter(false);
$pdf->SetMargins(15, 14, 15);
$pdf->AddPage();
$pdf->SetFont('dejavusans', 'B', 16);
$pdf->Cell(0, 8, 'Projektstamm ' . $project['project_number'], 0, 1);
$pdf->SetFont('dejavusans', '', 10);
$pdf->Ln(2);
$lines = [
    'Nummer' => (string) $project['project_number'],
    'Art' => $typeName,
    'Name' => (string) $project['name'],
    'Kurzbeschreibung' => (string) ($project['short_description'] ?? ''),
    'Straße' => (string) ($project['site_street'] ?? ''),
    'Nr.' => (string) ($project['site_house_no'] ?? ''),
    'Stiege' => (string) ($project['site_staircase'] ?? ''),
    'Stockwerk' => (string) ($project['site_floor'] ?? ''),
    'TOP / Hausnummer' => (string) ($project['site_unit'] ?? ''),
    'PLZ' => (string) ($project['site_zip'] ?? ''),
    'Ort' => (string) ($project['site_city'] ?? ''),
    'Adresse' => (string) ($project['project_address'] ?? ''),
    'Kunden' => implode('; ', array_map(static fn ($c) => Sorglos24::customerLabel($c), $customers)),
    'Mitarbeiter' => implode(', ', $staff),
];
foreach ($lines as $label => $value) {
    $pdf->SetFont('dejavusans', 'B', 9);
    $pdf->Cell(42, 6, $label, 0, 0);
    $pdf->SetFont('dejavusans', '', 9);
    $pdf->MultiCell(0, 6, $value !== '' ? $value : '–', 0, 'L');
}
$pdf->Ln(2);
$pdf->SetFont('dejavusans', 'B', 11);
$pdf->Cell(0, 7, 'Meilensteine', 0, 1);
$pdf->SetFont('dejavusans', '', 9);
foreach ($statuses as $status) {
    if ((int) ($status['id'] ?? 0) <= 0) {
        continue;
    }
    if (empty($status['is_active']) && !isset($flags[(int) $status['id']])) {
        continue;
    }
    $mark = isset($flags[(int) $status['id']]) ? 'ja' : 'nein';
    $pdf->Cell(0, 5, $mark . '  ' . $status['name'], 0, 1);
}
if ($contacts !== []) {
    $pdf->Ln(2);
    $pdf->SetFont('dejavusans', 'B', 11);
    $pdf->Cell(0, 7, 'Kontakte', 0, 1);
    $pdf->SetFont('dejavusans', '', 9);
    foreach ($contacts as $line) {
        $pdf->MultiCell(0, 5, $line, 0, 'L');
    }
}
$safe = preg_replace('/[^A-Za-z0-9_-]+/', '-', (string) $project['project_number']) ?: 'projekt';
$pdf->Output($safe . '-stamm.pdf', 'I');
