<?php

/**

 * Montageauftrag PDF (ohne Preise) – für Monteure

 */

ini_set('display_errors', '0');

error_reporting(E_ALL);



require_once __DIR__ . '/../../modules/auth.php';

require_once __DIR__ . '/../../db/database.php';

require_once __DIR__ . '/montage_order.class.php';

require_once __DIR__ . '/montage_order_pdf_generator.php';



initDatabase();

Auth::requireLogin();



$id = (int) ($_GET['id'] ?? 0);

if ($id <= 0) {

    die('Keine Montageauftrag-ID.');

}



$user = Auth::getCurrentUser();

$userId = (int) ($user['id'] ?? 0);

$role = (string) ($user['role'] ?? 'user');



if (!MontageOrder::userCanViewPdf($id, $userId, $role)) {

    http_response_code(403);

    die('Kein Zugriff auf diesen Montageauftrag.');

}



try {

    $binary = MontageOrderPdfGenerator::generateBinary($id);

} catch (Throwable $e) {

    http_response_code(500);

    die('PDF konnte nicht erzeugt werden.');

}



$inline = isset($_GET['inline']) && $_GET['inline'] !== '0';

header('Content-Type: application/pdf');

header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="Montageauftrag.pdf"');

header('Content-Length: ' . strlen($binary));

echo $binary;

exit;

