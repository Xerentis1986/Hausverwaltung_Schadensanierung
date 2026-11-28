<?php
/**
 * Projekt-Einsatzplanung PDF Export
 */
ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';

try {
    initDatabase();
} catch (Exception $e) {
    die('<h2>Datenbank-Fehler</h2><p>' . htmlspecialchars($e->getMessage()) . '</p>');
}
Auth::requireLogin();

if (!db()->tableExists('project_deployments')) {
    die('Einsatzplanung ist noch nicht eingerichtet. Bitte Datenbank-Update ausführen.');
}

$month = $_GET['month'] ?? date('Y-m');
if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
    $month = date('Y-m');
}
$from = $month . '-01';
$to = date('Y-m-t', strtotime($from));

$rows = db()->fetchAll(
    "SELECT d.*,
            p.project_number, p.name AS project_name,
            c.company_name, c.first_name, c.last_name,
            u.first_name AS user_first_name, u.last_name AS user_last_name
     FROM project_deployments d
     LEFT JOIN projects p ON d.project_id = p.id
     LEFT JOIN customers c ON d.customer_id = c.id
     LEFT JOIN users u ON d.assigned_user_id = u.id
     WHERE d.deployment_date BETWEEN ? AND ?
     ORDER BY d.deployment_date ASC, d.id ASC",
    [$from, $to]
);

$tcpdfPath = __DIR__ . '/../../vendor/tcpdf/tcpdf.php';
if (!is_file($tcpdfPath)) {
    die('TCPDF nicht gefunden. Bitte vendor/tcpdf installieren.');
}
require_once $tcpdfPath;

$pdf = new TCPDF('L', 'mm', 'A4', true, 'UTF-8');
$pdf->SetCreator('CRM ERP');
$pdf->SetAuthor('CRM ERP');
$pdf->SetTitle('Projekt-Einsatzplanung ' . $month);
$pdf->setPrintHeader(false);
$pdf->setPrintFooter(false);
$pdf->SetMargins(8, 8, 8);
$pdf->AddPage();

$html = '<h2 style="margin:0 0 8px 0;">Projekt-Einsatzplanung ' . htmlspecialchars(date('m.Y', strtotime($from))) . '</h2>';
$html .= '<table border="1" cellpadding="4" cellspacing="0" width="100%">';
$html .= '<thead><tr style="background-color:#f2f2f2;">
<th width="10%"><b>Datum</b></th>
<th width="22%"><b>Projekt</b></th>
<th width="18%"><b>Kunde</b></th>
<th width="12%"><b>Mitarbeiter</b></th>
<th width="12%"><b>Werkzeug</b></th>
<th width="12%"><b>Material</b></th>
<th width="14%"><b>Allg. Info</b></th>
</tr></thead><tbody>';

if (empty($rows)) {
    $html .= '<tr><td colspan="7">Keine Einsätze im gewählten Monat.</td></tr>';
} else {
    foreach ($rows as $r) {
        $projectText = trim(($r['project_number'] ?? '') . ' ' . ($r['project_name'] ?? ''));
        $customerText = trim(($r['company_name'] ?? '') ?: trim(($r['first_name'] ?? '') . ' ' . ($r['last_name'] ?? '')));
        $userText = Auth::userDisplayName(
            !empty($r['assigned_user_id']) ? (int) $r['assigned_user_id'] : null,
            $r['user_first_name'] ?? null,
            $r['user_last_name'] ?? null,
            false
        );
        $html .= '<tr>';
        $html .= '<td>' . htmlspecialchars(date('d.m.Y', strtotime($r['deployment_date']))) . '</td>';
        $html .= '<td>' . htmlspecialchars($projectText) . '</td>';
        $html .= '<td>' . htmlspecialchars($customerText) . '</td>';
        $html .= '<td>' . htmlspecialchars($userText) . '</td>';
        $html .= '<td>' . nl2br(htmlspecialchars((string)($r['tool_notes'] ?? ''))) . '</td>';
        $html .= '<td>' . nl2br(htmlspecialchars((string)($r['material_notes'] ?? ''))) . '</td>';
        $html .= '<td>' . nl2br(htmlspecialchars((string)($r['general_notes'] ?? ''))) . '</td>';
        $html .= '</tr>';
    }
}
$html .= '</tbody></table>';

$pdf->writeHTML($html, true, false, true, false, '');
$pdf->Output('einsatzplanung_' . $month . '.pdf', 'I');
exit;

