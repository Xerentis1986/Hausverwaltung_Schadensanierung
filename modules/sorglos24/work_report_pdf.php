<?php
require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/sorglos24.class.php';

initDatabase();
Auth::requireLogin();
$id = (int) ($_GET['id'] ?? 0);
$binary = Sorglos24::renderWorkReportPdf($id);
if ($binary === '') {
    http_response_code(404);
    echo 'Bericht nicht gefunden.';
    exit;
}
$num = (string) $id;
if (db()->columnExists('work_reports', 'report_number')) {
    $row = db()->fetchOne('SELECT report_number FROM work_reports WHERE id = ?', [$id]);
    if (!empty($row['report_number'])) {
        $safe = preg_replace('/[^A-Za-z0-9._-]+/', '_', (string) $row['report_number']);
        if ($safe !== '') {
            $num = $safe;
        }
    }
}
header('Content-Type: application/pdf');
header('Content-Disposition: inline; filename="Arbeitsbericht_' . $num . '.pdf"');
echo $binary;
