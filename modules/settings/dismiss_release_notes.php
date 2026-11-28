<?php
/**
 * Neuerungen-Dialog: „Bei diesen Neuerungen nicht mehr anzeigen“ (pro Monat)
 */
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../../includes/version.php';
require_once __DIR__ . '/../users/user_preferences.class.php';

initDatabase();
Auth::requireLogin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    exit;
}

$userId = (int) ($_SESSION['user_id'] ?? 0);
if ($userId <= 0) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Nicht angemeldet']);
    exit;
}

$raw = file_get_contents('php://input');
$data = json_decode($raw ?: '', true);
if (!is_array($data) || empty($data['dismiss'])) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Ungültige Daten']);
    exit;
}

$version = trim((string) ($data['version'] ?? ''));
$month = trim((string) ($data['month'] ?? ''));
if ($month === '') {
    require_once __DIR__ . '/../../includes/release_notes.php';
    $month = release_notes_current_month_key();
}
if ($month === '' || !preg_match('/^\d{4}-\d{2}$/', $month)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Ungültiger Monat']);
    exit;
}
if ($version !== '' && $version !== CRM_RELEASE_VERSION) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Ungültige Version']);
    exit;
}

UserPreferences::set($userId, 'dismissed_release_month', $month);
UserPreferences::set($userId, 'dismissed_release', CRM_RELEASE_VERSION);
$_SESSION['release_notes_shown_' . $month] = true;

echo json_encode(['ok' => true]);
