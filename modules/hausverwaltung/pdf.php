<?php
require __DIR__ . '/bootstrap.php';
$id = (int) ($_GET['id'] ?? 0);
$art = (string) ($_GET['art'] ?? '');
try {
    if ($art === 'uebergabe') {
        $binary = Hv::handoverPdf($id);
        $name = 'Uebergabe.pdf';
    } elseif ($art === 'abrechnung') {
        $binary = Hv::settlementPdf($id);
        $name = 'Abrechnung.pdf';
    } else {
        throw new Exception('Unbekanntes PDF.');
    }
} catch (Exception $e) {
    http_response_code(404);
    echo hv_h($e->getMessage());
    exit;
}
header('Content-Type: application/pdf');
header('Content-Disposition: inline; filename="' . $name . '"');
echo $binary;
