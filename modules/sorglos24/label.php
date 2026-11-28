<?php
require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/sorglos24.class.php';

initDatabase();
Auth::requireLogin();

try {
    $binary = Sorglos24::deviceLabelPdf((int) ($_GET['id'] ?? 0));
} catch (Exception $e) {
    http_response_code(404);
    echo htmlspecialchars($e->getMessage());
    exit;
}
header('Content-Type: application/pdf');
header('Content-Disposition: inline; filename="geraeteetikett.pdf"');
echo $binary;
