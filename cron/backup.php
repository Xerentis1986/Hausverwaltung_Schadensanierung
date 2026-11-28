<?php
declare(strict_types=1);

/**
 * Cron-Einstieg für geplante System-Backups (CLI + KAS-URL-Cronjob).
 *
 * KAS: Tools → Cronjobs → URL eintragen (Einstellungen → System-Backup)
 *   https://IHRE-DOMAIN/cron/backup.php?token=...
 *
 * Diagnose: ?token=...&status=1
 * Test ohne Zeitplan: ?token=...&force=1
 */
require_once __DIR__ . '/../db/database.php';
require_once __DIR__ . '/../modules/settings/backup_settings.class.php';
require_once __DIR__ . '/../modules/settings/system_backup_service.class.php';

$isCli = PHP_SAPI === 'cli' || PHP_SAPI === 'phpdbg';

if (!$isCli) {
    header('Content-Type: text/plain; charset=utf-8');
}

if (!initDatabase()) {
    $message = "Datenbankinitialisierung fehlgeschlagen.\n";
    if ($isCli) {
        fwrite(STDERR, $message);
    } else {
        http_response_code(500);
        echo $message;
    }
    exit(1);
}

$force = false;
if (!$isCli) {
    $token = BackupSettings::ensureCronToken();
    $provided = (string) ($_GET['token'] ?? '');
    if ($provided === '' || !hash_equals($token, $provided)) {
        http_response_code(403);
        echo "Forbidden — ungültiger oder fehlender token-Parameter.\n";
        exit(1);
    }
    $force = isset($_GET['force']) && (string) $_GET['force'] === '1';
    if (isset($_GET['status']) && (string) $_GET['status'] === '1') {
        $status = BackupSettings::getScheduleStatus();
        echo "=== Backup-Status ===\n";
        echo 'Aktiv: ' . ($status['enabled'] ? 'ja' : 'nein') . "\n";
        echo 'Geplant ab: ' . $status['schedule_time'] . " Uhr (Serverzeit)\n";
        echo 'Serverzeit: ' . $status['server_time'] . ' (' . $status['server_timezone'] . ")\n";
        echo 'Fällig: ' . ($status['due'] ? 'ja' : 'nein') . "\n";
        echo 'Grund: ' . $status['reason'] . "\n";
        if ($status['last_run_at'] !== '') {
            echo 'Letzter Lauf: ' . $status['last_run_at'] . ' — ' . $status['last_status'] . "\n";
            echo 'Meldung: ' . $status['last_message'] . "\n";
        }
        echo "\nHinweis: Cronjob prüft nur — Backup max. 1× pro Tag nach der Uhrzeit\n";
        echo "(auch bei Fehler kein stündlicher Auto-Retry; manuell weiterhin möglich).\n";
        exit(0);
    }
}

$before = BackupSettings::getAll();
$statusBefore = BackupSettings::getScheduleStatus();

if (!$force && !$statusBefore['due']) {
    echo "Kein Backup ausgeführt.\n";
    echo 'Grund: ' . $statusBefore['reason'] . "\n";
    echo 'Serverzeit: ' . $statusBefore['server_time'] . ' (' . $statusBefore['server_timezone'] . ")\n";
    exit(0);
}

SystemBackupService::runScheduled($force);
$after = BackupSettings::getAll();

if ($after['last_run_at'] !== $before['last_run_at']) {
    if ($after['last_status'] === 'error') {
        $message = "Backup fehlgeschlagen: " . $after['last_message'] . "\n";
        if ($isCli) {
            fwrite(STDERR, $message);
        } else {
            http_response_code(500);
            echo $message;
        }
        exit(1);
    }
    echo "Backup erfolgreich: " . ($after['last_file'] !== '' ? $after['last_file'] : 'OK') . "\n";
    exit(0);
}

$statusAfter = BackupSettings::getScheduleStatus();
echo "Kein Backup ausgeführt.\n";
echo 'Grund: ' . $statusAfter['reason'] . "\n";
exit(0);
