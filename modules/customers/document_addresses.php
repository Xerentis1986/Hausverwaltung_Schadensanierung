<?php
/**
 * JSON: Rechnungs- und Lieferadresse aus Kundenstamm (für Belegerfassung).
 */

require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/customer.class.php';

header('Content-Type: application/json; charset=utf-8');

Auth::requireLogin();

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
    http_response_code(400);
    echo json_encode(['error' => 'Ungültige Kunden-ID']);
    exit;
}

initDatabase();
$c = Customer::getById($id);
if (!$c) {
    http_response_code(404);
    echo json_encode(['error' => 'Kunde nicht gefunden']);
    exit;
}

echo json_encode([
    'billing' => Customer::getDocumentBillingSnapshot($c),
    'delivery' => Customer::getDocumentDeliverySnapshot($c),
]);
