<?php
declare(strict_types=1);

require_once __DIR__ . '/settings.class.php';

/**
 * Konfiguration für automatische System-Backups (company_settings).
 */
class BackupSettings
{
    public static function settingKeys(): array
    {
        return [
            'backup_enabled',
            'backup_schedule_time',
            'backup_storage_type',
            'backup_include_uploads',
            'backup_include_config',
            'backup_retention_count',
            'backup_smb_host',
            'backup_smb_share',
            'backup_smb_remote_path',
            'backup_smb_user',
            'backup_smb_pass',
            'backup_local_path',
            'backup_kas_ftp_host',
            'backup_kas_ftp_user',
            'backup_kas_ftp_path',
            'backup_kas_ftp_pass',
            'backup_cron_token',
            'backup_last_run_at',
            'backup_last_status',
            'backup_last_message',
            'backup_last_file',
            'backup_configured',
            'backup_notify_email',
            'backup_notify_success',
            'backup_notify_error',
            'backup_encrypt_enabled',
            'backup_encrypt_pass',
        ];
    }

    /** @return array<string,mixed> */
    public static function getAll(): array
    {
        return [
            'enabled' => Settings::get('backup_enabled', '0') === '1',
            'schedule_time' => self::normalizeTime((string) Settings::get('backup_schedule_time', '02:00')),
            'storage_type' => self::normalizeStorageType((string) Settings::get('backup_storage_type', 'kas_ftp')),
            'include_uploads' => Settings::get('backup_include_uploads', '1') !== '0',
            'include_config' => Settings::get('backup_include_config', '1') !== '0',
            'retention_count' => max(1, min(100, (int) Settings::get('backup_retention_count', '10'))),
            'smb_host' => trim((string) Settings::get('backup_smb_host', 's000e5f0.kasserver.com')),
            'smb_share' => trim((string) Settings::get('backup_smb_share', 's000e5f0')),
            'smb_remote_path' => trim((string) Settings::get('backup_smb_remote_path', ''), " \t\n\r\0\x0B/"),
            'smb_user' => trim((string) Settings::get('backup_smb_user', 's000e5f0')),
            'smb_pass' => (string) Settings::get('backup_smb_pass', ''),
            'local_path' => trim((string) Settings::get('backup_local_path', '')),
            'kas_ftp_host' => trim((string) Settings::get('backup_kas_ftp_host', 'w0218130.kasserver.com')),
            'kas_ftp_user' => trim((string) Settings::get('backup_kas_ftp_user', 'w0218130')),
            'kas_ftp_path' => trim((string) Settings::get('backup_kas_ftp_path', '/backups'), " \t\n\r\0\x0B/"),
            'kas_ftp_pass' => (string) Settings::get('backup_kas_ftp_pass', ''),
            'last_run_at' => (string) Settings::get('backup_last_run_at', ''),
            'last_status' => (string) Settings::get('backup_last_status', ''),
            'last_message' => (string) Settings::get('backup_last_message', ''),
            'last_file' => (string) Settings::get('backup_last_file', ''),
            'configured' => Settings::get('backup_configured', '0') === '1',
            'notify_email' => trim((string) Settings::get('backup_notify_email', '')),
            'notify_success' => Settings::get('backup_notify_success', '0') === '1',
            'notify_error' => Settings::get('backup_notify_error', '1') === '1',
            'encrypt_enabled' => Settings::get('backup_encrypt_enabled', '0') === '1',
            'encrypt_pass' => (string) Settings::get('backup_encrypt_pass', ''),
        ];
    }

    /** @return array<string,mixed> */
    public static function getAllForForm(): array
    {
        $cfg = self::getAll();
        $cfg['has_password'] = $cfg['smb_pass'] !== '';
        $cfg['has_kas_ftp_password'] = $cfg['kas_ftp_pass'] !== '';
        $cfg['has_encrypt_password'] = $cfg['encrypt_pass'] !== '';
        $cfg['smb_pass'] = '';
        $cfg['kas_ftp_pass'] = '';
        $cfg['encrypt_pass'] = '';
        $cfg['cron_url'] = self::getCronUrl();
        return $cfg;
    }

    /** @param array<string,mixed> $post */
    public static function save(array $post): array
    {
        $enabled = !empty($post['backup_enabled']) ? '1' : '0';
        $time = self::normalizeTime((string) ($post['backup_schedule_time'] ?? '02:00'));
        $storage = self::normalizeStorageType((string) ($post['backup_storage_type'] ?? 'smb'));
        $includeUploads = !empty($post['backup_include_uploads']) ? '1' : '0';
        $includeConfig = !empty($post['backup_include_config']) ? '1' : '0';
        $retention = max(1, min(100, (int) ($post['backup_retention_count'] ?? 10)));

        Settings::set('backup_enabled', $enabled);
        Settings::set('backup_schedule_time', $time);
        Settings::set('backup_storage_type', $storage);
        Settings::set('backup_include_uploads', $includeUploads);
        Settings::set('backup_include_config', $includeConfig);
        Settings::set('backup_retention_count', (string) $retention);
        Settings::set('backup_smb_host', trim((string) ($post['backup_smb_host'] ?? '')));
        Settings::set('backup_smb_share', trim((string) ($post['backup_smb_share'] ?? '')));
        Settings::set('backup_smb_remote_path', trim((string) ($post['backup_smb_remote_path'] ?? ''), " \t\n\r\0\x0B/"));
        Settings::set('backup_smb_user', trim((string) ($post['backup_smb_user'] ?? '')));
        Settings::set('backup_local_path', trim((string) ($post['backup_local_path'] ?? '')));
        Settings::set('backup_kas_ftp_host', trim((string) ($post['backup_kas_ftp_host'] ?? '')));
        Settings::set('backup_kas_ftp_user', trim((string) ($post['backup_kas_ftp_user'] ?? '')));
        Settings::set('backup_kas_ftp_path', trim((string) ($post['backup_kas_ftp_path'] ?? ''), " \t\n\r\0\x0B/"));
        Settings::set('backup_configured', '1');
        Settings::set('backup_notify_email', trim((string) ($post['backup_notify_email'] ?? '')));
        Settings::set('backup_notify_success', !empty($post['backup_notify_success']) ? '1' : '0');
        Settings::set('backup_notify_error', !empty($post['backup_notify_error']) ? '1' : '0');
        Settings::set('backup_encrypt_enabled', !empty($post['backup_encrypt_enabled']) ? '1' : '0');
        $encPass = (string) ($post['backup_encrypt_pass'] ?? '');
        if ($encPass !== '') {
            Settings::set('backup_encrypt_pass', $encPass);
        }
        self::ensureCronToken();

        $newPass = (string) ($post['backup_smb_pass'] ?? '');
        if ($newPass !== '') {
            Settings::set('backup_smb_pass', $newPass);
        }
        $newKasPass = (string) ($post['backup_kas_ftp_pass'] ?? '');
        if ($newKasPass !== '') {
            Settings::set('backup_kas_ftp_pass', $newKasPass);
        }

        if ($storage === 'webdesk') {
            $cfg = self::getAll();
            if ($cfg['smb_host'] === '' || $cfg['smb_share'] === '' || $cfg['smb_user'] === '') {
                return ['ok' => false, 'message' => 'Für WebDesk sind Host, Freigabe und Benutzername erforderlich.'];
            }
            if ($cfg['smb_pass'] === '') {
                return ['ok' => false, 'message' => 'Bitte das WebDesk-Passwort hinterlegen.'];
            }
        }

        if ($storage === 'kas_ftp') {
            $cfg = self::getAll();
            if ($cfg['kas_ftp_host'] === '' || $cfg['kas_ftp_user'] === '') {
                return ['ok' => false, 'message' => 'Für KAS-FTP sind Host und Benutzername erforderlich.'];
            }
            if ($cfg['kas_ftp_pass'] === '') {
                return ['ok' => false, 'message' => 'Bitte das KAS-FTP-Passwort hinterlegen.'];
            }
        }

        if ($storage === 'local_path' && trim((string) ($post['backup_local_path'] ?? '')) === '') {
            return ['ok' => false, 'message' => 'Bitte einen lokalen Serverpfad angeben.'];
        }

        return ['ok' => true, 'message' => 'Backup-Einstellungen gespeichert.'];
    }

    public static function recordRun(string $status, string $message, string $file = ''): void
    {
        Settings::set('backup_last_run_at', date('c'));
        Settings::set('backup_last_status', $status);
        Settings::set('backup_last_message', $message);
        Settings::set('backup_last_file', $file);
    }

    public static function resetLastRun(): void
    {
        Settings::set('backup_last_run_at', '');
        Settings::set('backup_last_status', '');
        Settings::set('backup_last_message', '');
        Settings::set('backup_last_file', '');
    }

    public static function isDue(?DateTimeInterface $now = null): bool
    {
        return self::getScheduleStatus($now)['due'];
    }

    /**
     * @return array{
     *   due:bool,
     *   reason:string,
     *   enabled:bool,
     *   schedule_time:string,
     *   server_time:string,
     *   server_timezone:string,
     *   last_run_at:string,
     *   last_status:string,
     *   last_message:string
     * }
     */
    public static function getScheduleStatus(?DateTimeInterface $now = null): array
    {
        $cfg = self::getAll();
        $now = $now ?? new DateTimeImmutable('now');
        $scheduleTime = self::normalizeTime((string) $cfg['schedule_time']);

        $base = [
            'due' => false,
            'reason' => '',
            'enabled' => (bool) $cfg['enabled'],
            'schedule_time' => $scheduleTime,
            'server_time' => $now->format('Y-m-d H:i:s'),
            'server_timezone' => date_default_timezone_get(),
            'last_run_at' => (string) $cfg['last_run_at'],
            'last_status' => (string) $cfg['last_status'],
            'last_message' => (string) $cfg['last_message'],
        ];

        if (!$cfg['enabled']) {
            $base['reason'] = 'Automatisches Backup ist deaktiviert. Bitte Häkchen setzen und Einstellungen speichern.';
            return $base;
        }

        $today = $now->format('Y-m-d');
        $ymd = $now->format('Ymd');
        $lastRun = $cfg['last_run_at'];
        $lastStatus = (string) $cfg['last_status'];
        $lockFile = dirname(__DIR__, 2) . '/uploads/backup_job.lock';

        // Maximal 1 automatischer Versuch pro Kalendertag (nicht nur bei success).
        // Früher: bei error blieb „fällig“ → crm_jobs (stündlich) startete erneut.
        if ($lastRun !== '') {
            $lastTs = strtotime($lastRun);
            if ($lastTs !== false && date('Y-m-d', $lastTs) === $today) {
                if ($lastStatus === 'success') {
                    $base['reason'] = 'Heute bereits erfolgreich gesichert ('
                        . date('H:i', $lastTs)
                        . ' Uhr). Maximal ein automatisches Backup pro Tag.';
                    return $base;
                }

                if ($lastStatus === 'running') {
                    $lockAge = is_file($lockFile) ? time() - (int) @filemtime($lockFile) : null;
                    if ($lockAge !== null && $lockAge >= 0 && $lockAge < 7200) {
                        $base['reason'] = 'Automatisches Backup läuft bereits (seit '
                            . date('H:i', $lastTs)
                            . ' Uhr).';
                        return $base;
                    }
                    // Abgestürzter Lauf: erst nach 2 Stunden erneut versuchen.
                    if ((time() - $lastTs) < 7200) {
                        $base['reason'] = 'Automatisches Backup wurde heute bereits gestartet ('
                            . date('H:i', $lastTs)
                            . ' Uhr). Warte auf Abschluss bzw. Timeout.';
                        return $base;
                    }
                } else {
                    // error / sonstiger Status: Tages-Slot verbraucht (kein stündlicher Retry)
                    $base['reason'] = 'Heute bereits ein automatischer Backup-Versuch ('
                        . date('H:i', $lastTs)
                        . ' Uhr, Status: '
                        . ($lastStatus !== '' ? $lastStatus : 'unbekannt')
                        . '). Maximal 1× täglich — bei Bedarf manuell starten.';
                    return $base;
                }
            }
        }

        // Fallback: lokale ZIP von heute vorhanden (z. B. Upload fehlgeschlagen, Status nicht geschrieben)
        if (self::hasLocalBackupForDate($ymd)) {
            $base['reason'] = 'Heute liegt bereits eine lokale Backup-Datei vor. Maximal ein automatisches Backup pro Tag.';
            return $base;
        }

        [$hour, $minute] = array_map('intval', explode(':', $scheduleTime));
        $scheduled = DateTimeImmutable::createFromFormat('Y-m-d H:i', $today . ' ' . sprintf('%02d:%02d', $hour, $minute));
        if (!$scheduled) {
            $base['reason'] = 'Ungültige Backup-Uhrzeit in den Einstellungen.';
            return $base;
        }

        if ($now < $scheduled) {
            $base['reason'] = 'Noch nicht fällig. Geplant ab '
                . $scheduled->format('H:i')
                . ' Uhr (Serverzeit: '
                . $now->format('H:i')
                . ' Uhr, Zeitzone '
                . date_default_timezone_get()
                . ').';
            return $base;
        }

        if (is_file($lockFile)) {
            $age = time() - (int) @filemtime($lockFile);
            if ($age >= 0 && $age < 7200) {
                $base['reason'] = 'Backup läuft bereits oder vorheriger Lauf wurde abgebrochen (Sperre aktiv seit '
                    . $age
                    . ' Sek.). Bitte einige Minuten warten.';
                return $base;
            }
        }

        $base['due'] = true;
        $base['reason'] = 'Backup ist fällig und wird gestartet.';
        return $base;
    }

    /**
     * Ob bereits eine lokale System-Backup-ZIP für das Kalenderdatum (Ymd) existiert.
     */
    public static function hasLocalBackupForDate(string $ymd): bool
    {
        if (!preg_match('/^\d{8}$/', $ymd)) {
            return false;
        }
        $dir = self::localBackupDir();
        $files = glob($dir . '/MasterDeskPro_backup_' . $ymd . '_*.zip') ?: [];
        return $files !== [];
    }

    public static function normalizeTime(string $value): string
    {
        if (preg_match('/^(\d{1,2}):(\d{2})$/', trim($value), $m)) {
            $h = max(0, min(23, (int) $m[1]));
            $i = max(0, min(59, (int) $m[2]));
            return sprintf('%02d:%02d', $h, $i);
        }
        return '02:00';
    }

    public static function normalizeStorageType(string $value): string
    {
        $value = strtolower(trim($value));
        if (in_array($value, ['webdesk', 'kas_ftp', 'local_path', 'local', 'ftp', 'smb'], true)) {
            if ($value === 'ftp' || $value === 'smb') {
                return 'webdesk';
            }
            return $value;
        }
        return 'kas_ftp';
    }

    public static function localBackupDir(): string
    {
        $dir = dirname(__DIR__, 2) . '/uploads/backups';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        return $dir;
    }

    public static function ensureLocalBackupDirWritable(): string
    {
        $dir = self::localBackupDir();
        if (!is_dir($dir)) {
            throw new RuntimeException(
                'Backup-Ordner konnte nicht angelegt werden: ' . $dir
                . ' — bitte per FTP den Ordner uploads/backups anlegen (chmod 755 oder 775).'
            );
        }
        if (!is_writable($dir)) {
            throw new RuntimeException(
                'Backup-Ordner ist nicht beschreibbar: ' . $dir
                . ' — bitte Schreibrechte für den Webserver setzen (chmod 775).'
            );
        }

        return $dir;
    }

    public static function ensureCronToken(): string
    {
        $token = trim((string) Settings::get('backup_cron_token', ''));
        if ($token === '') {
            $token = bin2hex(random_bytes(24));
            Settings::set('backup_cron_token', $token);
        }
        return $token;
    }

    public static function getCronUrl(): string
    {
        $token = self::ensureCronToken();
        $base = self::detectCrmBaseUrl();
        return rtrim($base, '/') . '/cron/backup.php?token=' . rawurlencode($token);
    }

    private static function detectCrmBaseUrl(): string
    {
        if (!empty($_SERVER['HTTP_HOST'])) {
            $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            $docRoot = rtrim(str_replace('\\', '/', (string) ($_SERVER['DOCUMENT_ROOT'] ?? '')), '/');
            $crmRoot = rtrim(str_replace('\\', '/', dirname(__DIR__, 2)), '/');
            $path = '';
            if ($docRoot !== '' && str_starts_with($crmRoot, $docRoot)) {
                $path = substr($crmRoot, strlen($docRoot));
            }
            return $scheme . '://' . $_SERVER['HTTP_HOST'] . $path;
        }

        $website = trim((string) Settings::get('company_website', ''));
        if ($website !== '') {
            if (!preg_match('#^https?://#i', $website)) {
                $website = 'https://' . $website;
            }
            return rtrim($website, '/');
        }

        return 'https://IHR-DOMAIN.tld/CRM';
    }
}
