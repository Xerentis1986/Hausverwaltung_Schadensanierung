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

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Methode nicht erlaubt']);
    exit;
}

$companyName = trim((string)($_POST['company_name'] ?? ''));
$firstName = trim((string)($_POST['first_name'] ?? ''));
$lastName = trim((string)($_POST['last_name'] ?? ''));
if ($companyName === '' && $firstName === '' && $lastName === '') {
    http_response_code(422);
    echo json_encode(['success' => false, 'message' => 'Bitte Firmenname oder Vor-/Nachname eingeben.']);
    exit;
}

$data = $_POST;
$data['status'] = $data['status'] ?? 'active';
$data['country'] = trim((string)($data['country'] ?? 'Österreich'));
if (empty($data['assigned_to']) && !empty($_SESSION['user_id'])) {
    $data['assigned_to'] = (int)$_SESSION['user_id'];
}

$result = Customer::create($data);
if (empty($result['success'])) {
    http_response_code(422);
    echo json_encode(['success' => false, 'message' => $result['message'] ?? 'Kunde konnte nicht erstellt werden.']);
    exit;
}

$customerId = (int)($result['customer_id'] ?? $result['id'] ?? 0);
$customer = $customerId > 0 ? Customer::getById($customerId) : null;
if (!$customer) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Kunde wurde erstellt, konnte aber nicht geladen werden.']);
    exit;
}

$label = trim((string)($customer['company_name'] ?? ''));
if ($label === '') {
    $label = trim((string)($customer['first_name'] ?? '') . ' ' . (string)($customer['last_name'] ?? ''));
}
$number = trim((string)($customer['customer_number'] ?? ''));
if ($number !== '') {
    $label = $number . ' – ' . $label;
}

echo json_encode([
    'success' => true,
    'customer' => [
        'id' => (int)$customer['id'],
        'label' => $label,
        'company_name' => (string)($customer['company_name'] ?? ''),
        'customer_number' => (string)($customer['customer_number'] ?? ''),
    ],
], JSON_UNESCAPED_UNICODE);
