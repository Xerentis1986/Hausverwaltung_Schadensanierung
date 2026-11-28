<?php
/**
 * Kundenliste für kundenbezogene Artikelpreise (JSON)
 */

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';

header('Content-Type: application/json; charset=utf-8');

try {
    initDatabase();
    Auth::requireLogin();

    $customers = db()->fetchAll(
        "SELECT id, customer_number, company_name, first_name, last_name
         FROM customers
         WHERE status = 'active'
         ORDER BY COALESCE(NULLIF(TRIM(company_name), ''), CONCAT(COALESCE(last_name,''), ' ', COALESCE(first_name,''))) ASC"
    );

    echo json_encode([
        'success' => true,
        'customers' => $customers
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Kundenliste konnte nicht geladen werden.'
    ], JSON_UNESCAPED_UNICODE);
}

