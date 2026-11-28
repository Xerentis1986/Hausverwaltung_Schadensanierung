<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/trockenlegung_bootstrap.php';
trockenlegung_bootstrap();

header('Content-Type: application/json; charset=UTF-8');
$action = (string) ($_GET['action'] ?? '');
if ($action === 'lookups') {
    echo json_encode(TrockenlegungService::getLookupsForCustomer((int) ($_GET['customer_id'] ?? 0)), JSON_UNESCAPED_UNICODE);
    exit;
}
http_response_code(400);
echo json_encode(['error' => 'Unbekannte Aktion']);
