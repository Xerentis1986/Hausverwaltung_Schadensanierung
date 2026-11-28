<?php
require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../../includes/onedrive_backup.php';

initDatabase();
Auth::requireLogin();
if (!Auth::isAdmin()) {
    http_response_code(403);
    echo 'Nur für Administratoren.';
    exit;
}

try {
    OneDriveBackup::completeAuthorization($_GET);
    header('Location: backup.php?connected=1');
} catch (Throwable $e) {
    $message = OneDriveBackup::safeMessage($e);
    try {
        OneDriveBackup::record('error', $message);
    } catch (Throwable $ignored) {
    }
    header('Location: backup.php?connected=0');
}
exit;
