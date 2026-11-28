<?php
declare(strict_types=1);

/**
 * Nächtliche OneDrive-Sicherung.
 * Root trägt den Eintrag aus der Seite Sicherung in die Crontab ein.
 * Der Lauf fasst nur Datenbankabzug und Dokumentenordner an.
 */
if (PHP_SAPI !== 'cli' && PHP_SAPI !== 'phpdbg') {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    echo "Nur über die Kommandozeile.\n";
    exit(1);
}

require_once __DIR__ . '/../db/database.php';
require_once __DIR__ . '/../includes/onedrive_backup.php';

if (!initDatabase()) {
    fwrite(STDERR, "Datenbankinitialisierung fehlgeschlagen.\n");
    exit(1);
}

$result = OneDriveBackup::run();
$message = (string) ($result['message'] ?? 'Die Sicherung ist fehlgeschlagen.');
if (!empty($result['ok'])) {
    echo $message . "\n";
    exit(0);
}

fwrite(STDERR, $message . "\n");
exit(1);
