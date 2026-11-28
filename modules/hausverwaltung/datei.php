<?php
require __DIR__ . '/bootstrap.php';
$file = Hv::file((int) ($_GET['id'] ?? 0));
if (!$file) {
    http_response_code(404);
    echo 'Datei nicht gefunden.';
    exit;
}
Hv::outputFile($file);
