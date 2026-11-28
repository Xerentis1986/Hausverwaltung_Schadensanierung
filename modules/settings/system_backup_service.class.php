<?php
declare(strict_types=1);

require_once __DIR__ . '/settings.class.php';
require_once __DIR__ . '/backup_settings.class.php';

/**
 * Vollständiges Systembackup: gesamte Datenbank + alle CRM-Dateien und Ordner.
 */
class SystemBackupService
{
    public const BACKUP_VERSION = 3;
    public const FILE_PREFIX = 'MasterDeskPro_backup_';

    public static function crmRoot(): string
    {
        return dirname(__DIR__, 2);
    }

    /**
     * Geplanter Lauf (Cron / Web-Request).
     */
    public static function runScheduled(bool $ignoreSchedule = false): void
    {
        if (!$ignoreSchedule && !BackupSettings::isDue()) {
            return;
        }

        $lockFile = self::crmRoot() . '/uploads/backup_job.lock';
        if (self::isLocked($lockFile, 7200)) {
            return;
        }
        self::acquireLock($lockFile);

        try {
            // Tages-Slot sofort belegen, damit stündliche crm_jobs-Aufrufe nicht parallel starten.
            BackupSettings::recordRun('running', 'Automatisches Backup gestartet…');
            self::createAndStore(true);
        } catch (Throwable $e) {
            $safe = self::sanitizeBackupMessage($e->getMessage());
            error_log('SystemBackup scheduled failed.');
            BackupSettings::recordRun('error', $safe);
        } finally {
            self::releaseLock($lockFile);
        }
    }

    /**
     * @return array{ok:bool,message:string,file?:string}
     */
    public static function createAndStore(bool $isScheduled = false): array
    {
        @set_time_limit(0);
        @ini_set('memory_limit', '2048M');

        try {
            $zipPath = self::createArchive();
            self::storeArchive($zipPath);
            self::applyRetention();
            BackupSettings::recordRun(
                'success',
                'Vollständiges System-Backup erfolgreich erstellt und gespeichert.',
                basename($zipPath)
            );
            self::notifyBackupResult(true, 'Backup erfolgreich: ' . basename($zipPath), basename($zipPath));
            return ['ok' => true, 'message' => 'Backup erfolgreich: ' . basename($zipPath), 'file' => $zipPath];
        } catch (Throwable $e) {
            $safe = self::sanitizeBackupMessage($e->getMessage());
            BackupSettings::recordRun('error', $safe);
            self::notifyBackupResult(false, $safe, '');
            return ['ok' => false, 'message' => $safe];
        }
    }

    public static function createArchive(): string
    {
        if (!class_exists('ZipArchive')) {
            throw new RuntimeException('PHP-Erweiterung ZipArchive ist nicht verfügbar.');
        }

        BackupSettings::ensureLocalBackupDirWritable();
        $dir = BackupSettings::localBackupDir();
        $filename = self::FILE_PREFIX . date('Ymd_His') . '.zip';
        $zipPath = $dir . '/' . $filename;

        $zip = self::openZipForWrite($zipPath, 'Backup-ZIP konnte nicht erstellt werden.');

        $dbInfo = self::getDatabaseConnectionInfo();
        $tables = self::listDatabaseTables();
        $sqlDump = self::exportDatabaseSql();
        $zip->addFromString('database.sql', $sqlDump);

        $fileStats = self::addFullFilesystemToZip($zip, $zipPath);

        $manifest = [
            'backup_version' => self::BACKUP_VERSION,
            'scope' => 'full_system',
            'created_at' => date('c'),
            'app' => 'MasterDesk Pro',
            'database_format' => 'sql',
            'database_mode' => $dbInfo['mode'],
            'database_name' => $dbInfo['name'],
            'database_host' => $dbInfo['host'],
            'filesystem_prefix' => 'files/',
            'excluded_paths' => self::filesystemExcludePrefixes(),
            'tables_count' => count($tables),
            'files_count' => $fileStats['files'],
            'bytes_count' => $fileStats['bytes'],
        ];
        $zip->addFromString('manifest.json', self::encodeZipJson($manifest, 'manifest.json'));

        self::applyOptionalZipEncryption($zip);
        $zip->close();

        if (!is_file($zipPath) || filesize($zipPath) === 0) {
            throw new RuntimeException('Backup-Datei ist leer oder fehlt.');
        }

        return $zipPath;
    }

    /**
     * @return array{host:string,name:string,user:string,mode:string}
     */
    private static function getDatabaseConnectionInfo(): array
    {
        $config = Database::resolveConnectionConfig();
        return [
            'host' => (string) ($config['host'] ?? ''),
            'name' => (string) ($config['name'] ?? ''),
            'user' => (string) ($config['user'] ?? ''),
            'mode' => function_exists('getDatabaseMode') ? (string) getDatabaseMode() : 'live',
        ];
    }

    /** @return list<string> */
    private static function listDatabaseTables(): array
    {
        $pdo = db()->getConnection();
        $tablesRaw = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_NUM);
        $tables = [];
        foreach ($tablesRaw as $row) {
            if (!empty($row[0])) {
                $tables[] = (string) $row[0];
            }
        }
        sort($tables);
        return $tables;
    }

    private static function exportDatabaseSql(): string
    {
        $pdo = db()->getConnection();
        $info = self::getDatabaseConnectionInfo();
        $tables = self::listDatabaseTables();
        $lines = [
            '-- MasterDesk System Backup (MySQL)',
            '-- Database: ' . $info['name'],
            '-- Host: ' . $info['host'],
            '-- User: ' . $info['user'],
            '-- Mode: ' . $info['mode'],
            '-- Created: ' . date('c'),
            'SET NAMES utf8mb4;',
            'SET FOREIGN_KEY_CHECKS=0;',
            '',
        ];

        foreach ($tables as $table) {
            if (!preg_match('/^[a-z0-9_]+$/i', $table)) {
                continue;
            }

            $createRow = $pdo->query("SHOW CREATE TABLE `{$table}`")->fetch(PDO::FETCH_ASSOC);
            if (!$createRow || empty($createRow['Create Table'])) {
                continue;
            }

            $binaryCols = self::getBinaryColumns($table);
            $lines[] = 'DROP TABLE IF EXISTS `' . $table . '`;';
            $lines[] = $createRow['Create Table'] . ';';
            $lines[] = '';

            $offset = 0;
            $batchSize = 200;
            while (true) {
                $rows = db()->fetchAll("SELECT * FROM `{$table}` LIMIT {$batchSize} OFFSET {$offset}");
                if ($rows === []) {
                    break;
                }

                foreach ($rows as $row) {
                    $columns = array_keys($row);
                    $values = [];
                    foreach ($columns as $column) {
                        $values[] = self::sqlFormatValue(
                            $pdo,
                            $row[$column],
                            in_array($column, $binaryCols, true)
                        );
                    }
                    $lines[] = 'INSERT INTO `' . $table . '` (`'
                        . implode('`,`', $columns) . '`) VALUES ('
                        . implode(',', $values) . ');';
                }

                if (count($rows) < $batchSize) {
                    break;
                }
                $offset += $batchSize;
            }

            $lines[] = '';
        }

        $lines[] = 'SET FOREIGN_KEY_CHECKS=1;';
        return implode("\n", $lines);
    }

    private static function sqlFormatValue(PDO $pdo, mixed $value, bool $isBinary): string
    {
        if ($value === null) {
            return 'NULL';
        }
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }
        if (is_int($value) || is_float($value)) {
            if (is_nan($value) || is_infinite($value)) {
                return 'NULL';
            }
            return (string) $value;
        }
        if (!is_string($value)) {
            $value = (string) $value;
        }
        if ($isBinary) {
            return '0x' . bin2hex($value);
        }
        return $pdo->quote($value);
    }

    /** @return list<string> */
    private static function getBinaryColumns(string $table): array
    {
        static $cache = [];
        if (isset($cache[$table])) {
            return $cache[$table];
        }

        $columns = db()->fetchAll("SHOW COLUMNS FROM `{$table}`");
        $binary = [];
        foreach ($columns as $column) {
            $name = (string) ($column['Field'] ?? '');
            $type = strtolower((string) ($column['Type'] ?? ''));
            if ($name === '' || !preg_match('/blob|binary/', $type)) {
                continue;
            }
            $binary[] = $name;
        }

        $cache[$table] = $binary;
        return $binary;
    }

    private static function encodeZipJson(mixed $data, string $context): string
    {
        $json = json_encode(
            $data,
            JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR
        );
        if ($json === false) {
            throw new RuntimeException(
                'JSON-Kodierung fehlgeschlagen (' . $context . '): ' . (json_last_error_msg() ?: 'unbekannt')
            );
        }
        return $json;
    }

    /** @return list<string> */
    private static function filesystemExcludePrefixes(): array
    {
        return [
            'uploads/backups/',
        ];
    }

    private static function shouldExcludeFromFilesystemBackup(string $relativePath, string $currentZipBasename): bool
    {
        $relativePath = str_replace('\\', '/', $relativePath);
        if ($relativePath === '' || $relativePath === '.') {
            return true;
        }

        foreach (self::filesystemExcludePrefixes() as $prefix) {
            $prefix = str_replace('\\', '/', $prefix);
            if ($relativePath === rtrim($prefix, '/') || strncmp($relativePath, $prefix, strlen($prefix)) === 0) {
                return true;
            }
        }

        if (basename($relativePath) === $currentZipBasename) {
            return true;
        }

        if (in_array(basename($relativePath), ['backup_job.lock', 'crm_jobs_last.run'], true)) {
            return true;
        }

        return false;
    }

    /**
     * @return array{files:int,bytes:int}
     */
    private static function addFullFilesystemToZip(ZipArchive $zip, string $currentZipPath): array
    {
        $root = str_replace('\\', '/', self::crmRoot());
        $currentBasename = basename($currentZipPath);
        $stats = ['files' => 0, 'bytes' => 0];

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)
        );

        foreach ($iterator as $fileInfo) {
            if (!$fileInfo->isFile()) {
                continue;
            }
            $full = str_replace('\\', '/', $fileInfo->getPathname());
            $rel = substr($full, strlen($root) + 1);
            if (self::shouldExcludeFromFilesystemBackup($rel, $currentBasename)) {
                continue;
            }
            if (!$zip->addFile($full, 'files/' . $rel)) {
                throw new RuntimeException('Datei konnte nicht ins Backup aufgenommen werden: ' . $rel);
            }
            $stats['files']++;
            $stats['bytes'] += (int) $fileInfo->getSize();
        }

        return $stats;
    }

    public static function storeArchive(string $zipPath): void
    {
        if (!is_file($zipPath)) {
            throw new RuntimeException('Backup-Datei nicht gefunden.');
        }

        $cfg = BackupSettings::getAll();
        $basename = basename($zipPath);

        if ($cfg['storage_type'] === 'local') {
            return;
        }

        if ($cfg['storage_type'] === 'local_path') {
            $copied = false;
            foreach (self::localPathCandidates($cfg) as $dir) {
                if (is_dir($dir) && is_writable($dir)) {
                    self::copyToLocalPath($zipPath, $dir, $basename);
                    $copied = true;
                    break;
                }
            }
            if (!$copied) {
                throw new RuntimeException(
                    'Kein beschreibbarer Serverpfad gefunden. Bitte Pfad prüfen oder „Nur lokal“ / „KAS-FTP“ wählen.'
                );
            }
            return;
        }

        self::uploadToRemote($zipPath, $basename, $cfg);
    }

    private static function copyToLocalPath(string $zipPath, string $targetDir, string $basename): void
    {
        $targetDir = rtrim(str_replace('\\', '/', $targetDir), '/');
        if ($targetDir === '') {
            throw new RuntimeException('Kein Zielpfad konfiguriert.');
        }
        if (!is_dir($targetDir) && !@mkdir($targetDir, 0755, true)) {
            throw new RuntimeException('Zielverzeichnis nicht erreichbar: ' . $targetDir);
        }
        if (!is_writable($targetDir)) {
            throw new RuntimeException('Zielverzeichnis nicht beschreibbar: ' . $targetDir);
        }
        $dest = $targetDir . '/' . $basename;
        if (!@copy($zipPath, $dest)) {
            throw new RuntimeException('Kopieren nach ' . $targetDir . ' fehlgeschlagen.');
        }
    }

    /** @param array<string,mixed> $cfg */
    private static function uploadToRemote(string $localPath, string $remoteName, array $cfg): void
    {
        $type = (string) ($cfg['storage_type'] ?? 'webdesk');
        if ($type === 'kas_ftp') {
            self::uploadViaKasFtp($localPath, $remoteName, $cfg);
            return;
        }

        self::uploadToWebdesk($localPath, $remoteName, $cfg);
    }

    /** @param array<string,mixed> $cfg */
    private static function uploadToWebdesk(string $localPath, string $remoteName, array $cfg): void
    {
        $errors = [];

        if (function_exists('curl_init')) {
            try {
                self::uploadViaCurlSmb($localPath, $remoteName, $cfg);
                return;
            } catch (Throwable $e) {
                $errors[] = 'cURL-SMB: ' . $e->getMessage();
            }
        } else {
            $errors[] = 'cURL-SMB: PHP-cURL nicht verfügbar.';
        }

        $smbclient = self::findExecutable('smbclient');
        if ($smbclient !== null) {
            try {
                self::uploadViaSmbExec($localPath, $remoteName, $cfg, $smbclient);
                return;
            } catch (Throwable $e) {
                $errors[] = 'smbclient: ' . $e->getMessage();
            }
        } else {
            $errors[] = 'smbclient: auf dem Server nicht verfügbar.';
        }

        throw new RuntimeException(
            "WebDesk-Upload fehlgeschlagen (Netzlaufwerk = nur SMB, kein FTP).\n"
            . implode("\n", $errors)
            . "\n\nAlternativen:\n"
            . "• Speicherort „KAS-FTP (Webspace)“ mit Ihren w0218130-Zugangsdaten\n"
            . "• Speicherort „Nur lokal“ (Backups bleiben auf dem Server unter uploads/backups)"
        );
    }

    /** @param array<string,mixed> $cfg */
    private static function uploadViaKasFtp(string $localPath, string $remoteName, array $cfg): void
    {
        $ftpCfg = [
            'smb_host' => (string) ($cfg['kas_ftp_host'] ?? ''),
            'smb_user' => (string) ($cfg['kas_ftp_user'] ?? ''),
            'smb_pass' => (string) ($cfg['kas_ftp_pass'] ?? ''),
            'smb_remote_path' => (string) ($cfg['kas_ftp_path'] ?? 'backups'),
        ];
        self::uploadViaFtp($localPath, $remoteName, $ftpCfg);
    }

    /** @param array<string,mixed> $cfg */
    private static function uploadViaCurlSmb(string $localPath, string $remoteName, array $cfg): void
    {
        $pass = (string) ($cfg['smb_pass'] ?? '');
        $lastError = '';

        foreach (self::webdeskPathVariants($cfg) as $remotePath) {
            foreach (self::smbUsernameVariants((string) ($cfg['smb_user'] ?? ''), (string) ($cfg['smb_share'] ?? '')) as $user) {
                $url = self::buildSmbUrl($cfg, $remotePath, $remoteName);
                $fp = @fopen($localPath, 'rb');
                if (!$fp) {
                    throw new RuntimeException('Backup-Datei konnte nicht gelesen werden.');
                }
                $curl = curl_init();
                curl_setopt_array($curl, [
                    CURLOPT_URL => $url,
                    CURLOPT_UPLOAD => true,
                    CURLOPT_INFILE => $fp,
                    CURLOPT_INFILESIZE => filesize($localPath),
                    CURLOPT_USERPWD => $user . ':' . $pass,
                    CURLOPT_TIMEOUT => 600,
                ]);
                $ok = curl_exec($curl);
                $lastError = curl_error($curl);
                curl_close($curl);
                fclose($fp);
                if ($ok) {
                    return;
                }
            }
        }

        throw new RuntimeException($lastError !== '' ? $lastError : 'cURL-SMB-Upload fehlgeschlagen.');
    }

    /** @param array<string,mixed> $cfg */
    private static function testCurlSmb(array $cfg): string
    {
        $pass = (string) ($cfg['smb_pass'] ?? '');
        $lastError = '';

        foreach (self::webdeskPathVariants($cfg) as $remotePath) {
            foreach (self::smbUsernameVariants((string) ($cfg['smb_user'] ?? ''), (string) ($cfg['smb_share'] ?? '')) as $user) {
                $url = self::buildSmbUrl($cfg, $remotePath, '');
                $curl = curl_init();
                curl_setopt_array($curl, [
                    CURLOPT_URL => $url,
                    CURLOPT_USERPWD => $user . ':' . $pass,
                    CURLOPT_DIRLISTONLY => true,
                    CURLOPT_TIMEOUT => 30,
                ]);
                $ok = curl_exec($curl);
                $lastError = curl_error($curl);
                curl_close($curl);
                if ($ok) {
                    $pathHint = $remotePath === '' ? 'Freigabe-Wurzel' : $remotePath;
                    return 'WebDesk/SMB-Verbindung erfolgreich (cURL, Benutzer: ' . $user . ', Pfad: ' . $pathHint . ').';
                }
            }
        }

        if (stripos($lastError, 'protocol') !== false || stripos($lastError, 'unsupported') !== false) {
            throw new RuntimeException(
                'cURL wurde ohne SMB-Unterstützung kompiliert. Bitte Speicherort „KAS-FTP“ oder „Nur lokal“ verwenden.'
            );
        }

        throw new RuntimeException($lastError !== '' ? $lastError : 'cURL-SMB-Verbindung fehlgeschlagen.');
    }

    /** @param array<string,mixed> $cfg */
    private static function buildSmbUrl(array $cfg, string $remotePath, string $fileName): string
    {
        $host = (string) ($cfg['smb_host'] ?? '');
        $share = (string) ($cfg['smb_share'] ?? '');
        $url = 'smb://' . $host . '/' . $share . '/';
        $remotePath = trim($remotePath, '/');
        if ($remotePath !== '') {
            $url .= $remotePath . '/';
        }
        if ($fileName !== '') {
            $url .= ltrim($fileName, '/');
        }
        return $url;
    }

    /** @param array<string,mixed> $cfg
     * @return list<string>
     */
    private static function webdeskPathVariants(array $cfg): array
    {
        $configured = trim((string) ($cfg['smb_remote_path'] ?? ''), '/');
        $variants = [''];
        if ($configured !== '') {
            $variants[] = $configured;
        }
        return array_values(array_unique($variants));
    }

    /** @return list<string> */
    private static function smbUsernameVariants(string $rawUser, string $share): array
    {
        $rawUser = trim($rawUser);
        $share = trim($share);
        $parsed = self::parseRemoteUsername($rawUser);
        $variants = array_filter([
            $share,
            $parsed,
            $rawUser,
            str_replace('\\', '/', $rawUser),
        ]);
        $out = [];
        foreach ($variants as $variant) {
            $variant = trim((string) $variant);
            if ($variant !== '' && !in_array($variant, $out, true)) {
                $out[] = $variant;
            }
        }
        return $out;
    }

    /** @param array<string,mixed> $cfg */
    private static function uploadViaSmbExec(string $localPath, string $remoteName, array $cfg, string $smbclient): void
    {
        $pass = (string) ($cfg['smb_pass'] ?? '');
        $lastError = '';

        foreach (self::webdeskPathVariants($cfg) as $remotePath) {
            foreach (self::smbUsernameVariants((string) ($cfg['smb_user'] ?? ''), (string) ($cfg['smb_share'] ?? '')) as $user) {
                $shareUrl = '//' . $cfg['smb_host'] . '/' . $cfg['smb_share'];
                $commands = [];
                if ($remotePath !== '') {
                    foreach (explode('/', $remotePath) as $segment) {
                        $segment = trim($segment);
                        if ($segment === '') {
                            continue;
                        }
                        $commands[] = 'mkdir ' . self::smbQuote($segment);
                        $commands[] = 'cd ' . self::smbQuote($segment);
                    }
                }
                $commands[] = 'put ' . self::smbQuote($localPath) . ' ' . self::smbQuote($remoteName);

                $cmd = escapeshellarg($smbclient)
                    . ' ' . escapeshellarg($shareUrl)
                    . ' -U ' . escapeshellarg($user . '%' . $pass)
                    . ' -c ' . escapeshellarg(implode('; ', $commands))
                    . ' 2>&1';

                $output = [];
                $exitCode = 0;
                @exec($cmd, $output, $exitCode);
                if ($exitCode === 0) {
                    return;
                }
                $lastError = implode("\n", $output);
            }
        }

        throw new RuntimeException($lastError !== '' ? $lastError : 'SMB-Upload fehlgeschlagen.');
    }

    /** @param array<string,mixed> $cfg */
    private static function uploadViaFtp(string $localPath, string $remoteName, array $cfg): void
    {
        if (function_exists('ftp_connect')) {
            self::withFtpConnection($cfg, static function ($conn) use ($localPath, $remoteName): void {
                if (!@ftp_put($conn, $remoteName, $localPath, FTP_BINARY)) {
                    throw new RuntimeException('Datei konnte nicht per FTP hochgeladen werden.');
                }
            });
            return;
        }

        if (!function_exists('curl_init')) {
            throw new RuntimeException('Weder PHP-FTP noch cURL sind auf dem Server verfügbar.');
        }

        $host = (string) ($cfg['smb_host'] ?? '');
        $pass = (string) ($cfg['smb_pass'] ?? '');
        $remotePath = trim((string) ($cfg['smb_remote_path'] ?? ''), '/');
        $lastError = '';

        foreach (self::ftpUsernameVariants((string) ($cfg['smb_user'] ?? '')) as $tryUser) {
            try {
                self::curlFtpUpload($localPath, $remoteName, $host, $tryUser, $pass, $remotePath);
                return;
            } catch (Throwable $e) {
                $lastError = $e->getMessage();
            }
        }

        throw new RuntimeException($lastError !== '' ? $lastError : 'cURL-FTP-Upload fehlgeschlagen.');
    }

    /** @param array<string,mixed> $cfg */
    private static function testFtpConnection(array $cfg): string
    {
        if (function_exists('ftp_connect')) {
            self::withFtpConnection($cfg, static function ($conn): void {
                if (@ftp_nlist($conn, '.') === false) {
                    throw new RuntimeException('FTP-Zielverzeichnis nicht lesbar.');
                }
            });
            return 'WebDesk/FTP-Verbindung erfolgreich.';
        }

        if (!function_exists('curl_init')) {
            throw new RuntimeException('Weder PHP-FTP noch cURL sind auf dem Server verfügbar.');
        }

        $host = (string) ($cfg['smb_host'] ?? '');
        $pass = (string) ($cfg['smb_pass'] ?? '');
        $remotePath = trim((string) ($cfg['smb_remote_path'] ?? ''), '/');
        $remoteDir = $remotePath !== '' ? $remotePath . '/' : '';
        $lastError = '';

        foreach (self::ftpUsernameVariants((string) ($cfg['smb_user'] ?? '')) as $tryUser) {
            $curl = curl_init();
            curl_setopt_array($curl, [
                CURLOPT_URL => 'ftp://' . $host . '/' . $remoteDir,
                CURLOPT_USERPWD => $tryUser . ':' . $pass,
                CURLOPT_FTPLISTONLY => true,
                CURLOPT_TIMEOUT => 30,
            ]);
            $ok = curl_exec($curl);
            $lastError = curl_error($curl);
            curl_close($curl);
            if ($ok) {
                return 'WebDesk/FTP-Verbindung erfolgreich (cURL, Benutzer: ' . $tryUser . ').';
            }
        }

        throw new RuntimeException('cURL-FTP-Verbindung fehlgeschlagen: ' . $lastError);
    }

    /**
     * @param array<string,mixed> $cfg
     * @param callable(resource):void $callback
     */
    private static function withFtpConnection(array $cfg, callable $callback): void
    {
        $host = (string) ($cfg['smb_host'] ?? '');
        $pass = (string) ($cfg['smb_pass'] ?? '');
        $remotePath = trim((string) ($cfg['smb_remote_path'] ?? ''), '/');

        if ($host === '' || $pass === '') {
            throw new RuntimeException('FTP-Zugangsdaten unvollständig.');
        }

        $conn = @ftp_ssl_connect($host, 21, 30);
        if (!$conn) {
            $conn = @ftp_connect($host, 21, 30);
        }
        if (!$conn) {
            throw new RuntimeException('FTP-Verbindung zu ' . $host . ' fehlgeschlagen.');
        }

        $loggedIn = false;
        $lastUser = '';
        foreach (self::ftpUsernameVariants((string) ($cfg['smb_user'] ?? '')) as $tryUser) {
            if (@ftp_login($conn, $tryUser, $pass)) {
                $loggedIn = true;
                break;
            }
            $lastUser = $tryUser;
        }
        if (!$loggedIn) {
            @ftp_close($conn);
            throw new RuntimeException('FTP-Anmeldung fehlgeschlagen (zuletzt: ' . $lastUser . ').');
        }
        @ftp_pasv($conn, true);
        self::ftpEnsureRemotePath($conn, $remotePath);
        try {
            $callback($conn);
        } finally {
            @ftp_close($conn);
        }
    }

    private static function curlFtpUpload(
        string $localPath,
        string $remoteName,
        string $host,
        string $user,
        string $pass,
        string $remotePath
    ): void {
        $remoteDir = $remotePath !== '' ? $remotePath . '/' : '';
        $attempts = [
            'ftps://' . $host . '/' . $remoteDir . rawurlencode($remoteName),
            'ftp://' . $host . '/' . $remoteDir . rawurlencode($remoteName),
        ];

        $lastError = '';
        foreach ($attempts as $url) {
            $fp = @fopen($localPath, 'rb');
            if (!$fp) {
                throw new RuntimeException('Backup-Datei konnte nicht gelesen werden.');
            }
            $curl = curl_init();
            $opts = [
                CURLOPT_URL => $url,
                CURLOPT_UPLOAD => true,
                CURLOPT_INFILE => $fp,
                CURLOPT_INFILESIZE => filesize($localPath),
                CURLOPT_TIMEOUT => 600,
            ];
            if (stripos($url, 'ftps://') === 0) {
                $opts[CURLOPT_SSL_VERIFYPEER] = false;
                $opts[CURLOPT_SSL_VERIFYHOST] = 0;
                $opts[CURLOPT_USERPWD] = $user . ':' . $pass;
            } else {
                $opts[CURLOPT_USERPWD] = $user . ':' . $pass;
            }
            curl_setopt_array($curl, $opts);
            $ok = curl_exec($curl);
            $lastError = curl_error($curl);
            curl_close($curl);
            fclose($fp);
            if ($ok) {
                return;
            }
        }

        throw new RuntimeException('cURL-FTP-Upload fehlgeschlagen: ' . $lastError);
    }

    /** @param resource $conn */
    private static function ftpEnsureRemotePath($conn, string $remotePath): void
    {
        if ($remotePath === '') {
            return;
        }
        foreach (explode('/', $remotePath) as $segment) {
            $segment = trim($segment);
            if ($segment === '') {
                continue;
            }
            if (!@ftp_chdir($conn, $segment)) {
                @ftp_mkdir($conn, $segment);
                if (!@ftp_chdir($conn, $segment)) {
                    throw new RuntimeException('FTP-Zielordner nicht erreichbar: ' . $segment);
                }
            }
        }
    }

    private static function parseRemoteUsername(string $user): string
    {
        $user = trim($user);
        if (strpos($user, '\\') !== false) {
            $parts = explode('\\', $user);
            $user = (string) end($parts);
        }
        if (strpos($user, '/') !== false) {
            $parts = explode('/', $user);
            $user = (string) end($parts);
        }
        if (strpos($user, '@') === false && preg_match('/^s\d+[a-z0-9]*$/i', $user)) {
            return $user;
        }
        return $user;
    }

    /** @return list<string> */
    private static function ftpUsernameVariants(string $rawUser): array
    {
        $rawUser = trim($rawUser);
        $parsed = self::parseRemoteUsername($rawUser);
        $variants = [
            $parsed,
            $rawUser,
            str_replace('\\', '@', $rawUser),
            preg_replace('/^[^\\\\]+\\\\/', '', $rawUser) ?? $parsed,
        ];
        $out = [];
        foreach ($variants as $variant) {
            $variant = trim((string) $variant);
            if ($variant !== '' && !in_array($variant, $out, true)) {
                $out[] = $variant;
            }
        }
        return $out;
    }

    /** @param array<string,mixed> $cfg */
    private static function uploadViaSmb(string $localPath, string $remoteName, array $cfg): void
    {
        $smbclient = self::findExecutable('smbclient');
        if ($smbclient === null) {
            throw new RuntimeException(
                'smbclient ist auf dem Server nicht verfügbar. '
                . 'Bitte Speicherort „Lokaler Serverpfad“ verwenden oder smbclient beim Hoster aktivieren.'
            );
        }

        $host = (string) $cfg['smb_host'];
        $share = (string) $cfg['smb_share'];
        $user = (string) $cfg['smb_user'];
        $pass = (string) $cfg['smb_pass'];
        $remotePath = trim((string) $cfg['smb_remote_path'], '/');

        if ($host === '' || $share === '' || $user === '' || $pass === '') {
            throw new RuntimeException('SMB-Zugangsdaten unvollständig.');
        }

        $shareUrl = '//' . $host . '/' . $share;
        $commands = [];
        if ($remotePath !== '') {
            foreach (explode('/', $remotePath) as $segment) {
                $segment = trim($segment);
                if ($segment === '') {
                    continue;
                }
                $commands[] = 'mkdir ' . self::smbQuote($segment);
                $commands[] = 'cd ' . self::smbQuote($segment);
            }
        }
        $commands[] = 'put ' . self::smbQuote($localPath) . ' ' . self::smbQuote($remoteName);

        $cmd = escapeshellarg($smbclient)
            . ' ' . escapeshellarg($shareUrl)
            . ' -U ' . escapeshellarg($user . '%' . $pass)
            . ' -c ' . escapeshellarg(implode('; ', $commands))
            . ' 2>&1';

        $output = [];
        $exitCode = 0;
        @exec($cmd, $output, $exitCode);
        if ($exitCode !== 0) {
            throw new RuntimeException('SMB-Upload fehlgeschlagen: ' . implode("\n", $output));
        }
    }

    private static function smbQuote(string $value): string
    {
        return '"' . str_replace('"', '\\"', $value) . '"';
    }

    /**
     * @return array{ok:bool,message:string}
     */
    public static function testConnection(): array
    {
        $cfg = BackupSettings::getAll();

        try {
            if ($cfg['storage_type'] === 'local') {
                $dir = BackupSettings::localBackupDir();
                if (!is_writable($dir)) {
                    throw new RuntimeException('Lokales Backup-Verzeichnis nicht beschreibbar.');
                }
                return ['ok' => true, 'message' => 'Lokales Verzeichnis ' . $dir . ' ist beschreibbar.'];
            }

            if ($cfg['storage_type'] === 'local_path') {
                return ['ok' => true, 'message' => self::testLocalPath($cfg)];
            }

            if ($cfg['storage_type'] === 'kas_ftp') {
                return ['ok' => true, 'message' => self::testKasFtp($cfg)];
            }

            return ['ok' => true, 'message' => self::testWebdesk($cfg)];
        } catch (Throwable $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }
    }

    /** @param array<string,mixed> $cfg */
    private static function testLocalPath(array $cfg): string
    {
        foreach (self::localPathCandidates($cfg) as $dir) {
            if (is_dir($dir) && is_writable($dir)) {
                return 'Serverpfad ' . $dir . ' ist erreichbar und beschreibbar.';
            }
        }
        throw new RuntimeException(
            'Kein beschreibbarer Serverpfad gefunden. Bitte „Nur lokal“ oder „KAS-FTP“ verwenden.'
        );
    }

    /** @param array<string,mixed> $cfg
     * @return list<string>
     */
    public static function localPathCandidates(array $cfg): array
    {
        $paths = [];
        $configured = rtrim((string) ($cfg['local_path'] ?? ''), '/');
        if ($configured !== '') {
            $paths[] = $configured;
        }
        $paths[] = '/w0218130/Backup';
        $home = getenv('HOME') ?: '';
        if ($home !== '') {
            $paths[] = rtrim($home, '/') . '/Backup';
        }
        $paths[] = self::crmRoot() . '/../backups';
        $paths[] = BackupSettings::localBackupDir();

        $out = [];
        foreach ($paths as $path) {
            $path = rtrim(str_replace('\\', '/', (string) $path), '/');
            if ($path !== '' && !in_array($path, $out, true)) {
                $out[] = $path;
            }
        }
        return $out;
    }

    /** @param array<string,mixed> $cfg */
    private static function testKasFtp(array $cfg): string
    {
        $ftpCfg = [
            'smb_host' => (string) ($cfg['kas_ftp_host'] ?? ''),
            'smb_user' => (string) ($cfg['kas_ftp_user'] ?? ''),
            'smb_pass' => (string) ($cfg['kas_ftp_pass'] ?? ''),
            'smb_remote_path' => (string) ($cfg['kas_ftp_path'] ?? 'backups'),
        ];
        self::withFtpConnection($ftpCfg, static function ($conn): void {
            if (@ftp_nlist($conn, '.') === false) {
                throw new RuntimeException('FTP-Zielverzeichnis nicht lesbar.');
            }
        });
        return 'KAS-FTP-Verbindung erfolgreich (' . $ftpCfg['smb_host'] . ').';
    }

    /** @param array<string,mixed> $cfg */
    private static function testWebdesk(array $cfg): string
    {
        $errors = [];

        if (function_exists('curl_init')) {
            try {
                return self::testCurlSmb($cfg);
            } catch (Throwable $e) {
                $errors[] = $e->getMessage();
            }
        }

        $smbclient = self::findExecutable('smbclient');
        if ($smbclient !== null) {
            try {
                self::testSmbConnection($cfg, $smbclient);
                return 'WebDesk/SMB-Verbindung erfolgreich (smbclient).';
            } catch (Throwable $e) {
                $errors[] = $e->getMessage();
            }
        }

        throw new RuntimeException(
            "WebDesk ist kein FTP-Dienst — nur SMB vom Netzlaufwerk.\n"
            . implode("\n", $errors)
            . "\n\nBitte Speicherort „KAS-FTP (Webspace)“ oder „Nur lokal“ wählen."
        );
    }

    /** @param array<string,mixed> $cfg */
    private static function testSmbConnection(array $cfg, string $smbclient): void
    {
        $pass = (string) ($cfg['smb_pass'] ?? '');
        $lastError = '';

        foreach (self::webdeskPathVariants($cfg) as $remotePath) {
            foreach (self::smbUsernameVariants((string) ($cfg['smb_user'] ?? ''), (string) ($cfg['smb_share'] ?? '')) as $user) {
                $shareUrl = '//' . $cfg['smb_host'] . '/' . $cfg['smb_share'];
                $commands = ['ls'];
                if ($remotePath !== '') {
                    $commands = [];
                    foreach (explode('/', $remotePath) as $segment) {
                        $segment = trim($segment);
                        if ($segment === '') {
                            continue;
                        }
                        $commands[] = 'cd ' . self::smbQuote($segment);
                    }
                    $commands[] = 'ls';
                }

                $cmd = escapeshellarg($smbclient)
                    . ' ' . escapeshellarg($shareUrl)
                    . ' -U ' . escapeshellarg($user . '%' . $pass)
                    . ' -c ' . escapeshellarg(implode('; ', $commands))
                    . ' 2>&1';

                $output = [];
                $exitCode = 0;
                @exec($cmd, $output, $exitCode);
                if ($exitCode === 0) {
                    return;
                }
                $lastError = implode("\n", $output);
            }
        }

        throw new RuntimeException($lastError !== '' ? $lastError : 'SMB-Verbindung fehlgeschlagen.');
    }

    /**
     * @return array{ok:bool,message:string}
     */
    public static function restoreFromZip(string $zipPath): array
    {
        @set_time_limit(0);
        @ini_set('memory_limit', '2048M');

        if (!is_file($zipPath)) {
            return ['ok' => false, 'message' => 'Backup-Datei nicht gefunden.'];
        }

        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) {
            return ['ok' => false, 'message' => 'Backup-ZIP konnte nicht geöffnet werden.'];
        }
        self::applyZipReadPassword($zip);

        $dbSqlInZip = $zip->getFromName('database.sql') !== false;
        $dbJsonInZip = $zip->getFromName('database.json');
        if (!$dbSqlInZip && $dbJsonInZip === false) {
            $zip->close();
            return ['ok' => false, 'message' => 'Weder database.sql noch database.json im Backup gefunden.'];
        }

        $database = null;
        if ($dbJsonInZip !== false) {
            $database = json_decode($dbJsonInZip, true);
            if (!is_array($database) || empty($database['tables']) || !is_array($database['tables'])) {
                $database = null;
            }
        }

        if (!$dbSqlInZip && $database === null) {
            $zip->close();
            return ['ok' => false, 'message' => 'Ungültige Datenbankdatei im Backup.'];
        }

        $tempDir = self::crmRoot() . '/uploads/backups/restore_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4));
        if (!@mkdir($tempDir, 0755, true) && !is_dir($tempDir)) {
            $zip->close();
            return ['ok' => false, 'message' => 'Temporäres Verzeichnis konnte nicht erstellt werden.'];
        }

        try {
            if (!$zip->extractTo($tempDir)) {
                throw new RuntimeException('Backup konnte nicht entpackt werden.');
            }
            $zip->close();

            $filesDir = $tempDir . '/files';
            if (is_dir($filesDir)) {
                self::restoreFilesystem($filesDir);
            } else {
                $configDir = $tempDir . '/config';
                if (is_dir($configDir)) {
                    self::restoreConfigDirectory($configDir);
                }

                $uploadsDir = $tempDir . '/uploads';
                if (is_dir($uploadsDir)) {
                    self::restoreUploadsDirectory($uploadsDir);
                }
            }

            if (is_file($tempDir . '/database.sql')) {
                self::restoreDatabaseFromSql($tempDir . '/database.sql');
            } elseif ($database !== null) {
                self::restoreDatabase($database);
            } else {
                throw new RuntimeException('Datenbank-Restore nicht möglich: keine gültige SQL- oder JSON-Datei.');
            }

            return ['ok' => true, 'message' => 'System-Backup wurde erfolgreich wiederhergestellt.'];
        } catch (Throwable $e) {
            return ['ok' => false, 'message' => 'Restore fehlgeschlagen: ' . $e->getMessage()];
        } finally {
            self::deleteDirectory($tempDir);
        }
    }

    /**
     * ZIP-Integrität: Archive öffnen, Manifest und database.sql/.json prüfen. Kein Restore.
     * @return array{ok:bool,message:string,details?:list<string>}
     */
    public static function verifyArchive(string $zipPath): array
    {
        if (!is_file($zipPath)) {
            return ['ok' => false, 'message' => 'Backup-Datei nicht gefunden.'];
        }
        $zip = new ZipArchive();
        $opened = $zip->open($zipPath);
        if ($opened !== true) {
            return ['ok' => false, 'message' => 'ZIP konnte nicht geöffnet werden (beschädigt oder kein ZIP).'];
        }
        self::applyZipReadPassword($zip);
        $details = [];
        $hasSql = $zip->locateName('database.sql') !== false;
        $hasJson = $zip->locateName('database.json') !== false;
        $hasManifest = $zip->locateName('manifest.json') !== false;
        if ($hasSql) {
            $details[] = 'database.sql vorhanden';
        }
        if ($hasJson) {
            $details[] = 'database.json vorhanden';
        }
        if ($hasManifest) {
            $raw = $zip->getFromName('manifest.json');
            $man = is_string($raw) ? json_decode($raw, true) : null;
            if (is_array($man)) {
                $details[] = 'manifest.json gültig (Stand ' . (string) ($man['created_at'] ?? '–') . ')';
            } else {
                $zip->close();
                return ['ok' => false, 'message' => 'manifest.json ist ungültig.', 'details' => $details];
            }
        }
        $zip->close();
        if (!$hasSql && !$hasJson) {
            return ['ok' => false, 'message' => 'Weder database.sql noch database.json in der ZIP.', 'details' => $details];
        }
        if (!$hasManifest) {
            $details[] = 'Kein manifest.json (ältere Generation) – Datenbankdatei ist vorhanden.';
        }
        return [
            'ok' => true,
            'message' => 'Integrität in Ordnung: ' . implode('; ', $details),
            'details' => $details,
        ];
    }

    /**
     * Wiederherstellungstest: prüfen und in Temp entpacken, Produktivdaten unangetastet.
     * @return array{ok:bool,message:string}
     */
    public static function testRestoreWithoutApply(string $zipPath): array
    {
        $check = self::verifyArchive($zipPath);
        if (empty($check['ok'])) {
            return $check;
        }
        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) {
            return ['ok' => false, 'message' => 'ZIP konnte nicht geöffnet werden.'];
        }
        self::applyZipReadPassword($zip);
        $tempDir = self::crmRoot() . '/uploads/backups/verify_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4));
        if (!@mkdir($tempDir, 0755, true) && !is_dir($tempDir)) {
            $zip->close();
            return ['ok' => false, 'message' => 'Temporäres Prüfverzeichnis nicht anlegbar.'];
        }
        try {
            if (!$zip->extractTo($tempDir)) {
                throw new RuntimeException('Entpacken zur Prüfung fehlgeschlagen (Passwort oder beschädigte Datei).');
            }
            $zip->close();
            $sqlFile = $tempDir . '/database.sql';
            $jsonFile = $tempDir . '/database.json';
            if (is_file($sqlFile)) {
                $head = (string) file_get_contents($sqlFile, false, null, 0, 200);
                if (trim($head) === '') {
                    throw new RuntimeException('database.sql ist leer.');
                }
            } elseif (is_file($jsonFile)) {
                $j = json_decode((string) file_get_contents($jsonFile), true);
                if (!is_array($j) || empty($j['tables'])) {
                    throw new RuntimeException('database.json ohne Tabellen.');
                }
            } else {
                throw new RuntimeException('Nach dem Entpacken keine Datenbankdatei gefunden.');
            }
            return [
                'ok' => true,
                'message' => 'Wiederherstellungstest erfolgreich: Archiv vollständig und entpackbar. Die Produktivdatenbank wurde nicht verändert.',
            ];
        } catch (Throwable $e) {
            return ['ok' => false, 'message' => 'Wiederherstellungstest fehlgeschlagen: ' . $e->getMessage()];
        } finally {
            self::deleteDirectory($tempDir);
        }
    }

    private static function restoreDatabaseFromSql(string $sqlPath): void
    {
        $sql = file_get_contents($sqlPath);
        if ($sql === false || trim($sql) === '') {
            throw new RuntimeException('database.sql ist leer oder nicht lesbar.');
        }

        $pdo = db()->getConnection();
        foreach (self::splitSqlStatements($sql) as $statement) {
            $statement = trim($statement);
            if ($statement === '' || str_starts_with($statement, '--')) {
                continue;
            }
            $pdo->exec($statement);
        }
    }

    /** @return list<string> */
    private static function splitSqlStatements(string $sql): array
    {
        $statements = [];
        $buffer = '';
        $inString = false;
        $stringChar = '';
        $len = strlen($sql);

        for ($i = 0; $i < $len; $i++) {
            $char = $sql[$i];
            $prev = $i > 0 ? $sql[$i - 1] : '';

            if (!$inString && ($char === '"' || $char === "'")) {
                $inString = true;
                $stringChar = $char;
                $buffer .= $char;
                continue;
            }

            if ($inString) {
                $buffer .= $char;
                if ($char === $stringChar && $prev !== '\\') {
                    if ($stringChar === "'" && ($i + 1) < $len && $sql[$i + 1] === "'") {
                        $buffer .= $sql[++$i];
                        continue;
                    }
                    $inString = false;
                    $stringChar = '';
                }
                continue;
            }

            if ($char === ';') {
                $statements[] = $buffer;
                $buffer = '';
                continue;
            }

            $buffer .= $char;
        }

        if (trim($buffer) !== '') {
            $statements[] = $buffer;
        }

        return $statements;
    }

    /** @param array<string,mixed> $database */
    private static function restoreDatabase(array $database): void
    {
        $tables = $database['tables'] ?? [];
        if (!is_array($tables)) {
            throw new RuntimeException('Ungültige Tabellendaten im Backup.');
        }

        $binaryColumns = $database['binary_columns'] ?? [];
        if (!is_array($binaryColumns)) {
            $binaryColumns = [];
        }

        $pdo = db()->getConnection();
        $pdo->beginTransaction();
        try {
            $pdo->exec('SET FOREIGN_KEY_CHECKS=0');

            $tableNames = array_keys($tables);
            sort($tableNames);

            foreach ($tableNames as $table) {
                if (!preg_match('/^[a-z0-9_]+$/i', $table) || !db()->tableExists($table)) {
                    continue;
                }
                $pdo->exec("DELETE FROM `{$table}`");
            }

            foreach ($tableNames as $table) {
                if (!preg_match('/^[a-z0-9_]+$/i', $table) || !db()->tableExists($table)) {
                    continue;
                }
                $rows = $tables[$table] ?? [];
                if (!is_array($rows) || $rows === []) {
                    continue;
                }
                $tableBinaryCols = $binaryColumns[$table] ?? [];
                foreach ($rows as $row) {
                    if (!is_array($row) || $row === []) {
                        continue;
                    }
                    if ($tableBinaryCols !== []) {
                        $row = self::decodeRowForRestore($row, $tableBinaryCols);
                    }
                    $columns = array_keys($row);
                    $placeholders = implode(',', array_fill(0, count($columns), '?'));
                    $columnSql = implode(',', array_map(static fn($c) => '`' . str_replace('`', '', $c) . '`', $columns));
                    $sql = "INSERT INTO `{$table}` ({$columnSql}) VALUES ({$placeholders})";
                    $stmt = $pdo->prepare($sql);
                    $stmt->execute(array_values($row));
                }
            }

            $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
            throw $e;
        }
    }

    /**
     * @param array<string,mixed> $row
     * @param list<string> $binaryCols
     * @return array<string,mixed>
     */
    private static function decodeRowForRestore(array $row, array $binaryCols): array
    {
        foreach ($binaryCols as $column) {
            if (!array_key_exists($column, $row) || $row[$column] === null) {
                continue;
            }
            if (!is_string($row[$column])) {
                continue;
            }
            $decoded = base64_decode($row[$column], true);
            if ($decoded === false) {
                throw new RuntimeException('Binärdaten konnten nicht dekodiert werden: ' . $column);
            }
            $row[$column] = $decoded;
        }
        return $row;
    }

    private static function restoreFilesystem(string $sourceRoot): void
    {
        $sourceRoot = rtrim(str_replace('\\', '/', $sourceRoot), '/');
        $targetRoot = rtrim(str_replace('\\', '/', self::crmRoot()), '/');

        if (!is_dir($sourceRoot)) {
            throw new RuntimeException('Dateibereich im Backup nicht gefunden.');
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($sourceRoot, FilesystemIterator::SKIP_DOTS)
        );

        foreach ($iterator as $fileInfo) {
            if (!$fileInfo->isFile()) {
                continue;
            }
            $full = str_replace('\\', '/', $fileInfo->getPathname());
            $rel = substr($full, strlen($sourceRoot) + 1);
            if ($rel === '') {
                continue;
            }
            $dest = $targetRoot . '/' . $rel;
            $destDir = dirname($dest);
            if (!is_dir($destDir) && !@mkdir($destDir, 0755, true) && !is_dir($destDir)) {
                throw new RuntimeException('Zielordner konnte nicht erstellt werden: ' . $destDir);
            }
            if (!@copy($full, $dest)) {
                throw new RuntimeException('Datei konnte nicht wiederhergestellt werden: ' . $rel);
            }
        }
    }

    private static function restoreConfigDirectory(string $configDir): void
    {
        $targetRoot = self::crmRoot() . '/config';
        if (!is_dir($targetRoot)) {
            @mkdir($targetRoot, 0755, true);
        }
        foreach (glob($configDir . '/*') ?: [] as $file) {
            if (!is_file($file)) {
                continue;
            }
            $basename = basename($file);
            @copy($file, $targetRoot . '/' . $basename);
        }
    }

    private static function restoreUploadsDirectory(string $uploadsDir): void
    {
        $targetRoot = self::crmRoot() . '/uploads';
        if (!is_dir($targetRoot)) {
            @mkdir($targetRoot, 0755, true);
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($uploadsDir, FilesystemIterator::SKIP_DOTS)
        );

        foreach ($iterator as $fileInfo) {
            if (!$fileInfo->isFile()) {
                continue;
            }
            $full = str_replace('\\', '/', $fileInfo->getPathname());
            $rel = substr($full, strlen(str_replace('\\', '/', $uploadsDir)) + 1);
            if ($rel === '' || strpos($rel, 'backups/') === 0) {
                continue;
            }
            $dest = $targetRoot . '/' . $rel;
            $destDir = dirname($dest);
            if (!is_dir($destDir)) {
                @mkdir($destDir, 0755, true);
            }
            @copy($full, $dest);
        }
    }

    public static function applyRetention(): void
    {
        $cfg = BackupSettings::getAll();
        $keep = $cfg['retention_count'];
        $dir = BackupSettings::localBackupDir();
        $files = glob($dir . '/' . self::FILE_PREFIX . '*.zip') ?: [];
        usort($files, static fn($a, $b) => filemtime($b) <=> filemtime($a));
        foreach (array_slice($files, $keep) as $old) {
            @unlink($old);
        }
    }

    /** @return array<int,array{name:string,size:int,date:string,path:string}> */
    public static function listLocalBackups(): array
    {
        $dir = BackupSettings::localBackupDir();
        $files = glob($dir . '/' . self::FILE_PREFIX . '*.zip') ?: [];
        usort($files, static fn($a, $b) => filemtime($b) <=> filemtime($a));
        $list = [];
        foreach ($files as $path) {
            $list[] = [
                'name' => basename($path),
                'size' => (int) filesize($path),
                'date' => date('d.m.Y H:i', (int) filemtime($path)),
                'path' => $path,
            ];
        }
        return $list;
    }

    /**
     * @return array{ok:bool,message:string,deleted?:string}
     */
    public static function deleteLastBackupForTest(): array
    {
        $cfg = BackupSettings::getAll();
        $deletedNames = [];

        $candidates = [];
        if ($cfg['last_file'] !== '') {
            $candidates[] = basename($cfg['last_file']);
        }
        // Alle heutigen lokalen ZIPs entfernen, sonst blockiert der Tages-Fallback den Auto-Lauf.
        $todayPrefix = self::FILE_PREFIX . date('Ymd') . '_';
        foreach (self::listLocalBackups() as $entry) {
            $name = $entry['name'];
            if (str_starts_with($name, $todayPrefix) || $name === ($candidates[0] ?? null)) {
                $candidates[] = $name;
            }
        }
        if ($candidates === []) {
            foreach (self::listLocalBackups() as $entry) {
                $candidates[] = $entry['name'];
                break;
            }
        }

        foreach (array_unique($candidates) as $name) {
            if (!preg_match('/^' . preg_quote(self::FILE_PREFIX, '/') . '[0-9_]+\\.zip$/', $name)) {
                continue;
            }
            $path = BackupSettings::localBackupDir() . '/' . $name;
            if (is_file($path) && @unlink($path)) {
                $deletedNames[] = $name;
            }
        }

        BackupSettings::resetLastRun();

        if ($deletedNames !== []) {
            return [
                'ok' => true,
                'message' => 'Backup(s) gelöscht: ' . implode(', ', $deletedNames)
                    . '. Automatisches Backup kann heute erneut laufen.',
                'deleted' => $deletedNames[0],
            ];
        }

        return [
            'ok' => true,
            'message' => 'Keine lokale Backup-Datei gefunden — Status zurückgesetzt. Automatisches Backup kann heute erneut laufen.',
        ];
    }

    public static function backupSyncDir(): ?string
    {
        $candidates = [
            dirname(self::crmRoot()) . '/backup-sync',
            self::crmRoot() . '/backup-sync',
        ];

        $docRoot = rtrim(str_replace('\\', '/', (string) ($_SERVER['DOCUMENT_ROOT'] ?? '')), '/');
        if ($docRoot !== '') {
            $candidates[] = $docRoot . '/backup-sync';
        }

        foreach ($candidates as $candidate) {
            $real = realpath($candidate);
            if ($real !== false && is_dir($real)) {
                return str_replace('\\', '/', $real);
            }
        }

        return null;
    }

    public static function createBackupSyncArchive(): string
    {
        if (!class_exists('ZipArchive')) {
            throw new RuntimeException('PHP-Erweiterung ZipArchive ist nicht verfügbar.');
        }

        $sourceDir = self::backupSyncDir();
        if ($sourceDir === null) {
            throw new RuntimeException(
                'Ordner backup-sync nicht gefunden. Bitte unter /backup-sync auf dem Server ablegen.'
            );
        }

        BackupSettings::ensureLocalBackupDirWritable();
        $zipPath = BackupSettings::localBackupDir() . '/MasterDeskBackupSync_download_' . date('Ymd_His') . '.zip';
        $zip = self::openZipForWrite($zipPath, 'Download-ZIP konnte nicht erstellt werden.');

        $sourceDir = rtrim($sourceDir, '/');
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($sourceDir, FilesystemIterator::SKIP_DOTS)
        );

        $added = 0;
        foreach ($iterator as $fileInfo) {
            if (!$fileInfo->isFile()) {
                continue;
            }
            $full = str_replace('\\', '/', $fileInfo->getPathname());
            $rel = substr($full, strlen($sourceDir) + 1);
            if (self::shouldExcludeFromBackupSyncZip($rel)) {
                continue;
            }
            if (!$zip->addFile($full, 'backup-sync/' . $rel)) {
                throw new RuntimeException('Datei konnte nicht ins ZIP aufgenommen werden: ' . $rel);
            }
            $added++;
        }

        $zip->close();

        if ($added === 0 || !is_file($zipPath) || filesize($zipPath) === 0) {
            @unlink($zipPath);
            throw new RuntimeException('Keine Dateien für die Windows-App gefunden.');
        }

        $sourceConfig = $sourceDir . '/config.json';
        if (!is_file($sourceConfig)) {
            @unlink($zipPath);
            throw new RuntimeException(
                'config.json fehlt im Ordner backup-sync auf dem Server. Bitte dort anlegen.'
            );
        }

        return $zipPath;
    }

    private static function shouldExcludeFromBackupSyncZip(string $relativePath): bool
    {
        $relativePath = str_replace('\\', '/', $relativePath);
        if ($relativePath === 'config.example.json') {
            return true;
        }
        if (str_contains($relativePath, '__pycache__/') || str_contains($relativePath, '/__pycache__/')) {
            return true;
        }
        if (preg_match('/\\.pyc$/i', $relativePath)) {
            return true;
        }
        if (str_starts_with($relativePath, 'logs/') || str_contains($relativePath, '/logs/')) {
            return true;
        }
        if (str_starts_with($relativePath, 'staging/') || str_contains($relativePath, '/staging/')) {
            return true;
        }
        if (str_starts_with($relativePath, '.git/') || str_contains($relativePath, '/.git/')) {
            return true;
        }
        if ($relativePath === 'Start-Hidden.vbs') {
            return true;
        }

        return false;
    }

    private static function findExecutable(string $name): ?string
    {
        if (function_exists('shell_exec')) {
            $disabled = array_map('trim', explode(',', (string) ini_get('disable_functions')));
            if (in_array('shell_exec', $disabled, true) && in_array('exec', $disabled, true)) {
                return null;
            }
        }

        $paths = ['smbclient', '/usr/bin/smbclient', '/usr/local/bin/smbclient'];
        foreach ($paths as $path) {
            if ($path === 'smbclient') {
                $out = [];
                @exec('command -v smbclient 2>/dev/null', $out);
                if (!empty($out[0]) && is_executable($out[0])) {
                    return $out[0];
                }
                continue;
            }
            if (is_executable($path)) {
                return $path;
            }
        }
        return null;
    }

    private static function applyOptionalZipEncryption(ZipArchive $zip): void
    {
        $cfg = BackupSettings::getAll();
        if (empty($cfg['encrypt_enabled'])) {
            return;
        }
        $pass = (string) ($cfg['encrypt_pass'] ?? '');
        if ($pass === '') {
            throw new RuntimeException('Backup-Verschlüsselung ist aktiv, aber kein Passwort hinterlegt.');
        }
        if (!method_exists($zip, 'setPassword')) {
            throw new RuntimeException('Diese PHP-Version unterstützt keine ZIP-Passwörter.');
        }
        $zip->setPassword($pass);
        $algo = defined('ZipArchive::EM_AES_256') ? ZipArchive::EM_AES_256 : (defined('ZipArchive::EM_TRAD_PKWARE') ? ZipArchive::EM_TRAD_PKWARE : 0);
        if ($algo === 0 || !method_exists($zip, 'setEncryptionName')) {
            throw new RuntimeException('ZIP-Verschlüsselung (AES) ist auf diesem PHP/libzip nicht verfügbar.');
        }
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            if ($name === false || $name === '' || str_ends_with($name, '/')) {
                continue;
            }
            $zip->setEncryptionName($name, $algo);
        }
    }

    private static function applyZipReadPassword(ZipArchive $zip): void
    {
        $pass = (string) (BackupSettings::getAll()['encrypt_pass'] ?? '');
        if ($pass !== '' && method_exists($zip, 'setPassword')) {
            $zip->setPassword($pass);
        }
    }

    private static function sanitizeBackupMessage(string $message): string
    {
        $message = preg_replace('/(?i)(password|passwd|secret|token)=[^\s&]+/', '$1=[redacted]', $message) ?? $message;
        return mb_substr($message, 0, 500);
    }

    private static function notifyBackupResult(bool $success, string $message, string $file): void
    {
        $cfg = BackupSettings::getAll();
        $want = $success ? !empty($cfg['notify_success']) : !empty($cfg['notify_error']);
        $to = trim((string) ($cfg['notify_email'] ?? ''));
        if (!$want || $to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return;
        }
        $mailer = dirname(__DIR__) . '/crm_suite/crm_mailer.class.php';
        if (!is_file($mailer)) {
            return;
        }
        require_once $mailer;
        $subject = $success
            ? 'MasterDesk: System-Backup erfolgreich'
            : 'MasterDesk: System-Backup fehlgeschlagen';
        $body = ($success ? "Das System-Backup wurde erstellt.\n" : "Das System-Backup ist fehlgeschlagen.\n")
            . "Zeit: " . date('d.m.Y H:i') . "\n"
            . ($file !== '' ? "Datei: " . $file . "\n" : '')
            . "Hinweis: " . $message . "\n\n"
            . "Es werden keine Zugangsdaten in dieser Nachricht mitgeschickt.";
        try {
            if (class_exists('CrmMailer')) {
                CrmMailer::send($to, $subject, $body);
            }
        } catch (Throwable $e) {
            error_log('Backup-Hinweismail konnte nicht gesendet werden.');
        }
    }

    private static function openZipForWrite(string $zipPath, string $label): ZipArchive
    {
        $zip = new ZipArchive();
        $result = $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        if ($result === true) {
            return $zip;
        }

        throw new RuntimeException(self::formatZipOpenError($zipPath, $label, $result));
    }

    private static function formatZipOpenError(string $zipPath, string $label, int|false $result): string
    {
        $dir = dirname($zipPath);
        $details = [];

        if (!is_dir($dir)) {
            $details[] = 'Ordner fehlt: ' . $dir;
        } elseif (!is_writable($dir)) {
            $details[] = 'Ordner nicht beschreibbar: ' . $dir;
        }

        if (is_file($zipPath) && !is_writable($zipPath)) {
            $details[] = 'Bestehende ZIP-Datei kann nicht überschrieben werden: ' . basename($zipPath);
        }

        $free = @disk_free_space($dir);
        if ($free !== false && $free < 50 * 1024 * 1024) {
            $details[] = 'Wenig Speicherplatz (frei: ca. ' . max(0, (int) round($free / 1048576)) . ' MB)';
        }

        if (!class_exists('ZipArchive')) {
            $details[] = 'PHP-Erweiterung ZipArchive fehlt';
        } elseif (is_int($result)) {
            $details[] = 'ZipArchive-Code ' . $result;
        }

        $message = rtrim($label);
        if ($details !== []) {
            $message .= ' ' . implode('. ', $details) . '.';
        }

        return $message;
    }

    private static function isLocked(string $lockFile, int $maxAgeSeconds): bool
    {
        if (!is_file($lockFile)) {
            return false;
        }
        $age = time() - (int) @filemtime($lockFile);
        return $age >= 0 && $age < $maxAgeSeconds;
    }

    private static function acquireLock(string $lockFile): void
    {
        @file_put_contents($lockFile, (string) time());
    }

    private static function releaseLock(string $lockFile): void
    {
        @unlink($lockFile);
    }

    private static function deleteDirectory(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $item) {
            if ($item->isDir()) {
                @rmdir($item->getPathname());
            } else {
                @unlink($item->getPathname());
            }
        }
        @rmdir($dir);
    }
}
