<?php
/**
 * Kassenbon-PDF von HelloCash (Nachdruck)
 */
require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../../includes/License.php';
require_once __DIR__ . '/pos_settings.class.php';
require_once __DIR__ . '/hellocash_client.class.php';

initDatabase();
Auth::requireLogin();
License::enforceModule('pos');

if (!PosSettings::isConfigured()) {
    http_response_code(503);
    die('HelloCash nicht konfiguriert.');
}

$receiptId = (int) ($_GET['id'] ?? 0);
$hcId = (int) ($_GET['hellocash_id'] ?? 0);
$isCancelled = false;

if ($receiptId > 0) {
    $row = db()->fetchOne('SELECT hellocash_receipt_id, receipt_number, status FROM pos_receipts WHERE id = ?', [$receiptId]);
    if (!$row || empty($row['hellocash_receipt_id'])) {
        http_response_code(404);
        die('Beleg nicht gefunden oder ohne HelloCash-ID.');
    }
    $hcId = (int) $row['hellocash_receipt_id'];
    $isCancelled = ($row['status'] ?? '') === 'cancelled';
    $filename = 'bon_' . ($row['receipt_number'] ?? $hcId) . '.pdf';
} else {
    $filename = 'bon_' . $hcId . '.pdf';
}

if ($hcId <= 0) {
    http_response_code(400);
    die('Keine gültige HelloCash-Beleg-ID.');
}

$client = new HelloCashClient();
$response = $client->getInvoicePdf($hcId, [
    'cancellation' => $isCancelled,
]);

if (!empty($response['error'])) {
    http_response_code(502);
    die(HelloCashClient::mapError($response));
}

$pdfUrl = HelloCashClient::extractPdfUrl($response);
if ($pdfUrl !== null) {
    header('Location: ' . $pdfUrl);
    exit;
}

$pdf = HelloCashClient::extractPdfBinary($response);
if ($pdf !== null) {
    header('Content-Type: application/pdf');
    header('Content-Disposition: inline; filename="' . preg_replace('/[^a-zA-Z0-9._-]/', '_', $filename) . '"');
    echo $pdf;
    exit;
}

http_response_code(502);
die('Kein PDF in der HelloCash-Antwort (Beleg #' . $hcId . ').');
