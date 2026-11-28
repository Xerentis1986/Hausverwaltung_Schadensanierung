<?php
/**
 * Diagnose-Export (Administratoren und Masteruser), ohne Secrets.
 */
require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../../includes/system_control.php';

initDatabase();
Auth::requireLogin();
SystemControl::boot();

if (!Auth::canOperateSystemControl()) {
    header('Location: ../../index.php?error=no_permission');
    exit;
}

if (!SystemControl::csrfCheck($_GET['csrf'] ?? '')) {
    header('Location: index.php?error=' . rawurlencode('CSRF-Token ungültig. Bitte erneut exportieren.'));
    exit;
}

$payload = SystemControl::exportPayload(!empty($_GET['errors_only']), [
    'channel' => (string) ($_GET['channel'] ?? 'all'),
    'level' => (string) ($_GET['level'] ?? ''),
    'module' => (string) ($_GET['module'] ?? ''),
]);
$json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
if ($json === false) {
    header('Location: index.php?error=' . rawurlencode('Export fehlgeschlagen.'));
    exit;
}

SystemControl::logAction('system', 'diagnostics_export', null, 'maintenance');

$filename = SystemControl::exportFilename();
header('Content-Type: application/json; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Cache-Control: no-store');
header('Content-Length: ' . strlen($json));
echo $json;
exit;