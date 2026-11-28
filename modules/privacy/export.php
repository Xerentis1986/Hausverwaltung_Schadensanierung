<?php
/**
 * DSGVO-Auskunft: Kunde oder Benutzer als JSON-ZIP.
 */
require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/privacy.class.php';

initDatabase();
Auth::requireLogin();

$type = (string) ($_GET['type'] ?? $_POST['type'] ?? 'customer');
$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);

if ($type === 'user') {
    if (!Auth::isAdmin()) {
        header('Location: ../../index.php?error=' . rawurlencode('Keine Berechtigung.'));
        exit;
    }
    if ($id <= 0) {
        header('Location: ../users/index.php?error=' . rawurlencode('Kein Benutzer gewählt.'));
        exit;
    }
    $payload = PrivacyService::exportUser($id);
    if (class_exists('AuditLog')) {
        AuditLog::record(AuditLog::UPDATE, 'user', $id, ['gdpr_export' => 1], ['module' => 'privacy']);
    }
    PrivacyService::sendZip('dsgvo-benutzer-' . $id . '-' . date('Ymd') . '.zip', $payload);
}

if (!Auth::isAdmin()) {
    header('Location: ../customers/index.php?error=' . rawurlencode('Keine Berechtigung.'));
    exit;
}
if ($id <= 0) {
    header('Location: ../customers/index.php?error=' . rawurlencode('Kein Kunde gewählt.'));
    exit;
}
$payload = PrivacyService::exportCustomer($id);
if (class_exists('AuditLog')) {
    AuditLog::record(AuditLog::UPDATE, 'customer', $id, ['gdpr_export' => 1], ['module' => 'privacy']);
}
$num = preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($payload['customer']['customer_number'] ?? $id));
PrivacyService::sendZip('dsgvo-kunde-' . $num . '-' . date('Ymd') . '.zip', $payload);
