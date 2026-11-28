<?php
require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/customer.class.php';

header('Content-Type: application/json; charset=utf-8');

try {
    initDatabase();
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Datenbankfehler']);
    exit;
}

if (!Auth::isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Nicht eingeloggt']);
    exit;
}

$q = trim((string)($_GET['q'] ?? ''));
$limit = max(1, min(30, (int)($_GET['limit'] ?? 15)));

if (mb_strlen($q) < 2) {
    echo json_encode(['success' => true, 'customers' => []], JSON_UNESCAPED_UNICODE);
    exit;
}

$rows = Customer::getAll(['search' => $q], $limit, 0);
$customers = array_map(static function ($c) {
    $label = trim((string)($c['company_name'] ?? ''));
    if ($label === '') {
        $label = trim((string)($c['first_name'] ?? '') . ' ' . (string)($c['last_name'] ?? ''));
    }
    $number = trim((string)($c['customer_number'] ?? ''));
    if ($number !== '') {
        $label = $number . ' – ' . $label;
    }
    return [
        'id' => (int)$c['id'],
        'label' => $label,
        'company_name' => (string)($c['company_name'] ?? ''),
        'customer_number' => (string)($c['customer_number'] ?? ''),
    ];
}, $rows);

echo json_encode(['success' => true, 'customers' => $customers], JSON_UNESCAPED_UNICODE);
