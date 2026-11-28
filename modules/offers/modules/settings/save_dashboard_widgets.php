<?php
/**
 * Speichert die Reihenfolge der Dashboard-Widgets (JSON in company_settings)
 */
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/settings.class.php';

initDatabase();
Auth::requireLogin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    exit;
}

$raw = file_get_contents('php://input');
$data = json_decode($raw, true);
if (!is_array($data) || empty($data['order']) || !is_array($data['order'])) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Ungültige Daten']);
    exit;
}

$allowed = [
    'widget-stats', 'widget-weather', 'widget-calendar', 'widget-month',
    'widget-maintenance', 'widget-overdue', 'widget-recent', 'widget-quick'
];
$order = array_values(array_filter($data['order'], function ($id) use ($allowed) {
    return in_array($id, $allowed, true);
}));

if (count($order) < 1) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Keine gültigen Widget-IDs']);
    exit;
}

Settings::set('dashboard_widget_order', json_encode($order));
echo json_encode(['ok' => true]);
