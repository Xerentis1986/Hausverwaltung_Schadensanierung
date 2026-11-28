<?php
/**
 * OneDrive-Sicherung über Microsoft Graph.
 * Zugangsdaten liegen nur in config/onedrive.local.php und config/onedrive.key.
 */
declare(strict_types=1);

class OneDriveBackup
{
    public const SCOPE = 'offline_access Files.ReadWrite';

    private const DEFAULT_FOLDER = 'Sorglos24/Sicherung';

    /** @var array<string,mixed>|null */
    private static ?array $cache = null;

    /** @var resource|null */
    private static $lockHandle = null;

    public static function configPath(): string
    {
        return dirname(__DIR__) . '/config/onedrive.local.php';
    }

    public static function keyPath(): string
    {
        return dirname(__DIR__) . '/config/onedrive.key';
    }

    public static function csrfToken(): string
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }
        if (empty($_SESSION['onedrive_csrf']) || !is_string($_SESSION['onedrive_csrf'])) {
            $_SESSION['onedrive_csrf'] = bin2hex(random_bytes(16));
        }
        return (string) $_SESSION['onedrive_csrf'];
    }

    public static function csrfCheck(string $token): bool
    {
        $expected = (string) ($_SESSION['onedrive_csrf'] ?? '');
        return $expected !== '' && $token !== '' && hash_equals($expected, $token);
    }

    /**
     * Ansicht für die Seite. Enthält weder Geheimnis noch Token.
     *
     * @return array<string,mixed>
     */
    public static function publicView(): array
    {
        $view = self::blankView();
        try {
            if (is_file(self::configPath()) && !is_readable(self::configPath())) {
                $view['load_error'] = 'Die OneDrive-Konfiguration ist vorhanden, aber für PHP nicht lesbar.';
                return $view;
            }
            $cfg = self::load();
        } catch (Throwable $e) {
            $view['load_error'] = self::safeMessage($e);
            return $view;
        }

        if ($cfg['last_status'] === 'running' && !self::lockHeld()) {
            $cfg['last_status'] = 'error';
            $cfg['last_message'] = 'Der letzte Lauf wurde unterbrochen, bevor ein Ergebnis gespeichert wurde.';
            try {
                self::write($cfg);
            } catch (Throwable $e) {
                $view['load_error'] = self::safeMessage($e);
            }
        }

        $clientId = trim((string) $cfg['client_id']);
        $secretSet = trim((string) $cfg['client_secret_enc']) !== '';
        $connected = trim((string) $cfg['refresh_token_enc']) !== '';
        $redirect = trim((string) $cfg['redirect_uri']);
        if ($redirect === '') {
            $redirect = self::suggestedRedirectUri();
        }
        $folder = trim((string) $cfg['folder']);
        if ($folder === '') {
            $folder = self::DEFAULT_FOLDER;
        }

        $view['client_id'] = $clientId;
        $view['tenant_id'] = trim((string) $cfg['tenant_id']);
        $view['redirect_uri'] = $redirect;
        $view['folder'] = $folder;
        $view['secret_set'] = $secretSet;
        $view['connected'] = $connected;
        $view['connected_at'] = (string) $cfg['connected_at'];
        $view['last_run_at'] = (string) $cfg['last_run_at'];
        $view['last_status'] = (string) $cfg['last_status'];
        $view['last_message'] = (string) $cfg['last_message'];
        $view['last_file'] = (string) $cfg['last_file'];
        $view['last_bytes'] = (int) $cfg['last_bytes'];
        $view['suggested_redirect'] = self::suggestedRedirectUri();
        $view['cron_line'] = self::cronLine();
        if ($clientId === '') {
            $view['phase'] = 'offen';
        } elseif (!$connected) {
            $view['phase'] = 'zugangsdaten';
        } else {
            $view['phase'] = 'verbunden';
        }
        return $view;
    }

    /** @param array<string,mixed> $post */
    public static function saveFromRequest(array $post): void
    {
        $cfg = self::load();
        $clientId = trim((string) ($post['client_id'] ?? ''));
        $tenant = trim((string) ($post['tenant_id'] ?? ''));
        $secret = trim((string) ($post['client_secret'] ?? ''));
        $redirect = trim((string) ($post['redirect_uri'] ?? ''));
        $folder = trim((string) ($post['folder'] ?? ''));

        if ($clientId !== '' && !self::isGuid($clientId)) {
            throw new RuntimeException('Die Anwendungs-ID hat nicht das erwartete Format.');
        }
        if ($tenant !== '' && !self::isTenant($tenant)) {
            throw new RuntimeException('Die Verzeichnis-ID muss eine GUID sein oder common, organizations bzw. consumers.');
        }
        if ($redirect !== '' || $clientId !== '') {
            $redirect = self::cleanRedirect($redirect);
        }
        $folder = $folder === '' ? self::DEFAULT_FOLDER : self::cleanFolder($folder);

        $idChanged = $clientId !== (string) $cfg['client_id'];
        $tenantChanged = $tenant !== (string) $cfg['tenant_id'];
        $secretChanged = $secret !== '';
        $hadConnection = trim((string) $cfg['refresh_token_enc']) !== '';

        $cfg['client_id'] = $clientId;
        $cfg['tenant_id'] = $tenant;
        $cfg['redirect_uri'] = $redirect;
        $cfg['folder'] = $folder;
        if ($secretChanged) {
            $cfg['client_secret_enc'] = self::encrypt($secret);
        }
        if ($clientId === '') {
            $cfg['refresh_token_enc'] = '';
            $cfg['connected_at'] = '';
        } elseif ($hadConnection && ($idChanged || $tenantChanged || $secretChanged)) {
            $cfg['refresh_token_enc'] = '';
            $cfg['connected_at'] = '';
            $cfg['last_status'] = '';
            $cfg['last_message'] = 'Die Zugangsdaten haben sich geändert. Bitte OneDrive erneut verbinden.';
        }
        self::write($cfg);
    }

    public static function beginAuthorization(): string
    {
        $cfg = self::load();
        $clientId = trim((string) $cfg['client_id']);
        $tenant = trim((string) $cfg['tenant_id']);
        $redirect = trim((string) $cfg['redirect_uri']);
        if ($clientId === '') {
            throw new RuntimeException('Die Anwendungs-ID fehlt. Bitte zuerst die Werte aus dem Microsoft-Portal eintragen.');
        }
        if (!self::isGuid($clientId)) {
            throw new RuntimeException('Die Anwendungs-ID hat nicht das erwartete Format.');
        }
        if ($tenant === '') {
            throw new RuntimeException('Die Verzeichnis-ID fehlt. Bitte die Verzeichnis-ID des Microsoft-Mandanten eintragen.');
        }
        if (!self::isTenant($tenant)) {
            throw new RuntimeException('Die Verzeichnis-ID ist ungültig.');
        }
        if (trim((string) $cfg['client_secret_enc']) === '' || self::decrypt((string) $cfg['client_secret_enc']) === '') {
            throw new RuntimeException('Das Client Secret fehlt. Bitte das Geheimnis aus dem Microsoft-Portal eintragen.');
        }
        if ($redirect === '') {
            throw new RuntimeException('Die Redirect-URI fehlt.');
        }

        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }
        $state = bin2hex(random_bytes(16));
        $verifier = bin2hex(random_bytes(32));
        $_SESSION['onedrive_oauth_state'] = $state;
        $_SESSION['onedrive_oauth_verifier'] = $verifier;
        $_SESSION['onedrive_oauth_until'] = time() + 600;

        $query = http_build_query([
            'client_id' => $clientId,
            'response_type' => 'code',
            'redirect_uri' => $redirect,
            'response_mode' => 'query',
            'scope' => self::SCOPE,
            'state' => $state,
            'code_challenge' => self::codeChallenge($verifier),
            'code_challenge_method' => 'S256',
            'prompt' => 'select_account',
        ], '', '&', PHP_QUERY_RFC3986);

        return 'https://login.microsoftonline.com/' . rawurlencode($tenant) . '/oauth2/v2.0/authorize?' . $query;
    }

    /** @param array<string,mixed> $query */
    public static function completeAuthorization(array $query): void
    {
        $error = trim((string) ($query['error'] ?? ''));
        if ($error !== '') {
            $map = [
                'access_denied' => 'Die Anmeldung bei Microsoft wurde abgebrochen.',
                'invalid_client' => 'Microsoft akzeptiert die Anwendungs-ID oder das Client Secret nicht.',
                'unauthorized_client' => 'Die App darf diesen Anmeldevorgang nicht. Im Portal muss die Plattform „Web“ mit derselben Redirect-URI stehen.',
            ];
            $message = $map[$error] ?? 'Microsoft hat die Anmeldung abgelehnt.';
            $detail = trim((string) ($query['error_description'] ?? ''));
            if ($detail !== '' && !isset($map[$error])) {
                $message .= ' ' . self::redact($detail);
            }
            throw new RuntimeException($message);
        }

        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }
        $expected = (string) ($_SESSION['onedrive_oauth_state'] ?? '');
        $verifier = (string) ($_SESSION['onedrive_oauth_verifier'] ?? '');
        $until = (int) ($_SESSION['onedrive_oauth_until'] ?? 0);
        unset($_SESSION['onedrive_oauth_state'], $_SESSION['onedrive_oauth_verifier'], $_SESSION['onedrive_oauth_until']);
        $given = (string) ($query['state'] ?? '');
        if ($expected === '' || $verifier === '' || $until < time() || !hash_equals($expected, $given)) {
            throw new RuntimeException('Die Anmeldung konnte nicht zugeordnet werden. Bitte „Mit OneDrive verbinden“ erneut starten.');
        }
        $code = trim((string) ($query['code'] ?? ''));
        if ($code === '') {
            throw new RuntimeException('Microsoft hat keinen Anmeldecode zurückgegeben.');
        }

        $cfg = self::load();
        $secret = self::decrypt((string) $cfg['client_secret_enc']);
        $body = http_build_query([
            'client_id' => (string) $cfg['client_id'],
            'client_secret' => $secret,
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => (string) $cfg['redirect_uri'],
            'scope' => self::SCOPE,
            'code_verifier' => $verifier,
        ], '', '&', PHP_QUERY_RFC3986);
        $res = self::formPost(self::tokenUrl((string) $cfg['tenant_id']), $body);
        $token = (string) ($res['json']['access_token'] ?? '');
        $refresh = (string) ($res['json']['refresh_token'] ?? '');
        if ((int) $res['code'] !== 200 || $token === '' || $refresh === '') {
            $hint = self::graphError($res);
            throw new RuntimeException($hint !== '' ? $hint : 'Microsoft hat keinen Refresh Token herausgegeben. Die Berechtigung offline_access muss zugelassen sein.');
        }
        $cfg['refresh_token_enc'] = self::encrypt($refresh);
        $cfg['connected_at'] = date('Y-m-d H:i:s');
        $cfg['last_status'] = 'connected';
        $cfg['last_message'] = 'Die Verbindung mit OneDrive steht. Eine Sicherung wurde dabei noch nicht kopiert.';
        self::write($cfg);
    }

    public static function disconnect(): void
    {
        $cfg = self::load();
        $cfg['refresh_token_enc'] = '';
        $cfg['connected_at'] = '';
        $cfg['last_status'] = '';
        $cfg['last_message'] = 'Die Verbindung wurde getrennt. Anwendungs-ID und Geheimnis bleiben gespeichert.';
        self::write($cfg);
    }

    /**
     * @return array{ok:bool,message:string,file?:string}
     */
    public static function run(): array
    {
        try {
            return self::withLock(function (): array {
                self::assertReady();
                self::record('running', 'Sicherung läuft.');
                $archive = null;
                try {
                    $archive = self::createArchive();
                    $token = self::accessToken();
                    self::uploadFile($token, (string) $archive['path'], (string) $archive['name']);
                    $message = 'Sicherung hochgeladen: ' . $archive['name'] . ' (' . self::formatBytes((int) $archive['bytes']) . '). ' . $archive['note'];
                    self::record('success', $message, (string) $archive['name'], (int) $archive['bytes']);
                    return ['ok' => true, 'message' => $message, 'file' => (string) $archive['name']];
                } catch (Throwable $e) {
                    $message = self::safeMessage($e);
                    self::record('error', $message);
                    return ['ok' => false, 'message' => $message];
                } finally {
                    if (is_array($archive) && is_file((string) $archive['path'])) {
                        @unlink((string) $archive['path']);
                    }
                }
            });
        } catch (Throwable $e) {
            $message = self::safeMessage($e);
            try {
                self::record('error', $message);
            } catch (Throwable $ignored) {
            }
            return ['ok' => false, 'message' => $message];
        }
    }

    public static function record(string $status, string $message, string $file = '', int $bytes = 0): void
    {
        $cfg = self::load();
        $cfg['last_status'] = $status;
        $cfg['last_message'] = self::redact($message);
        $cfg['last_run_at'] = date('Y-m-d H:i:s');
        if ($status === 'success') {
            $cfg['last_file'] = $file;
            $cfg['last_bytes'] = $bytes;
        }
        self::write($cfg);
    }

    public static function safeMessage(Throwable $e): string
    {
        $message = self::redact(trim($e->getMessage()));
        if ($message === '') {
            $message = 'Die Sicherung ist fehlgeschlagen.';
        }
        if (strlen($message) > 500) {
            $message = substr($message, 0, 500);
        }
        return $message;
    }

    public static function cronLine(): string
    {
        $script = str_replace('\\', '/', dirname(__DIR__) . '/cron/onedrive_backup.php');
        return '15 2 * * * ' . self::phpCli() . ' ' . $script;
    }

    public static function formatBytes(int $bytes): string
    {
        if ($bytes < 1024) {
            return $bytes . ' B';
        }
        if ($bytes < 1048576) {
            return number_format($bytes / 1024, 1, ',', '.') . ' KB';
        }
        if ($bytes < 1073741824) {
            return number_format($bytes / 1048576, 1, ',', '.') . ' MB';
        }
        return number_format($bytes / 1073741824, 2, ',', '.') . ' GB';
    }

    /** @return array<string,mixed> */
    private static function blankView(): array
    {
        return [
            'phase' => 'offen',
            'client_id' => '',
            'tenant_id' => '',
            'redirect_uri' => self::suggestedRedirectUri(),
            'folder' => self::DEFAULT_FOLDER,
            'secret_set' => false,
            'connected' => false,
            'connected_at' => '',
            'last_run_at' => '',
            'last_status' => '',
            'last_message' => '',
            'last_file' => '',
            'last_bytes' => 0,
            'suggested_redirect' => self::suggestedRedirectUri(),
            'cron_line' => self::cronLine(),
            'load_error' => '',
        ];
    }

    /** @return array<string,mixed> */
    private static function load(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }
        $cfg = self::defaults();
        $path = self::configPath();
        if (!is_file($path)) {
            self::$cache = $cfg;
            return $cfg;
        }
        $data = include $path;
        if (!is_array($data)) {
            throw new RuntimeException('Die OneDrive-Konfiguration konnte nicht gelesen werden.');
        }
        foreach (self::defaults() as $key => $value) {
            if (array_key_exists($key, $data)) {
                $cfg[$key] = $data[$key];
            }
        }
        $cfg['last_bytes'] = (int) $cfg['last_bytes'];
        self::$cache = $cfg;
        return $cfg;
    }

    /** @param array<string,mixed> $cfg */
    private static function write(array $cfg): void
    {
        $path = self::configPath();
        $dir = dirname($path);
        if (!is_dir($dir)) {
            throw new RuntimeException('Der Ordner config fehlt.');
        }
        $store = self::defaults();
        foreach ($store as $key => $value) {
            if (array_key_exists($key, $cfg)) {
                $store[$key] = $cfg[$key];
            }
        }
        $store['last_bytes'] = (int) $store['last_bytes'];
        $php = "<?php\nreturn " . var_export($store, true) . ";\n";
        $tmp = $path . '.tmp';
        if (file_put_contents($tmp, $php, LOCK_EX) === false) {
            throw new RuntimeException('Die OneDrive-Konfiguration konnte nicht gespeichert werden.');
        }
        @chmod($tmp, 0640);
        if (!rename($tmp, $path)) {
            @unlink($tmp);
            throw new RuntimeException('Die OneDrive-Konfiguration konnte nicht gespeichert werden.');
        }
        @chmod($path, 0640);
        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($path, true);
        }
        self::$cache = $store;
    }

    /** @return array<string,mixed> */
    private static function defaults(): array
    {
        return [
            'client_id' => '',
            'tenant_id' => '',
            'client_secret_enc' => '',
            'redirect_uri' => '',
            'folder' => self::DEFAULT_FOLDER,
            'refresh_token_enc' => '',
            'connected_at' => '',
            'last_run_at' => '',
            'last_status' => '',
            'last_message' => '',
            'last_file' => '',
            'last_bytes' => 0,
        ];
    }

    private static function assertReady(): void
    {
        $cfg = self::load();
        if (trim((string) $cfg['client_id']) === '') {
            throw new RuntimeException('OneDrive ist nicht eingerichtet. Die Anwendungs-ID fehlt.');
        }
        if (trim((string) $cfg['refresh_token_enc']) === '' || self::decrypt((string) $cfg['refresh_token_enc']) === '') {
            throw new RuntimeException('OneDrive ist noch nicht verbunden. Auf der Seite Sicherung „Mit OneDrive verbinden“ ausführen.');
        }
    }

    private static function accessToken(): string
    {
        $cfg = self::load();
        $refresh = self::decrypt((string) $cfg['refresh_token_enc']);
        $secret = self::decrypt((string) $cfg['client_secret_enc']);
        if ($refresh === '' || $secret === '') {
            throw new RuntimeException('OneDrive ist noch nicht verbunden.');
        }
        $body = http_build_query([
            'client_id' => (string) $cfg['client_id'],
            'client_secret' => $secret,
            'grant_type' => 'refresh_token',
            'refresh_token' => $refresh,
            'scope' => self::SCOPE,
        ], '', '&', PHP_QUERY_RFC3986);
        $res = self::formPost(self::tokenUrl((string) $cfg['tenant_id']), $body);
        $token = (string) ($res['json']['access_token'] ?? '');
        if ((int) $res['code'] !== 200 || $token === '') {
            $hint = self::graphError($res);
            throw new RuntimeException($hint !== '' ? $hint : 'Das Zugriffstoken konnte nicht erneuert werden. Bitte OneDrive erneut verbinden.');
        }
        $next = (string) ($res['json']['refresh_token'] ?? '');
        if ($next !== '') {
            $cfg['refresh_token_enc'] = self::encrypt($next);
            self::write($cfg);
        }
        return $token;
    }

    /**
     * @return array{path:string,name:string,bytes:int,note:string}
     */
    private static function createArchive(): array
    {
        if (!class_exists('ZipArchive')) {
            throw new RuntimeException('Die PHP-Erweiterung ZipArchive fehlt.');
        }
        $name = 'sorglos24-sicherung-' . date('Ymd-His') . '.zip';
        $sql = self::dumpDatabase();
        $zipPath = $sql . '.zip';
        $zip = new ZipArchive();
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            @unlink($sql);
            throw new RuntimeException('Das Sicherungsarchiv konnte nicht angelegt werden.');
        }
        $docStats = ['files' => 0, 'missing' => []];
        try {
            if (!$zip->addFile($sql, 'datenbank.sql')) {
                throw new RuntimeException('Der Datenbankabzug konnte nicht ins Archiv gelegt werden.');
            }
            $root = dirname(__DIR__);
            foreach (self::documentRoots() as $relative) {
                $abs = $root . '/' . $relative;
                $prefix = 'dokumente/' . basename($relative);
                self::addTree($zip, $abs, $prefix, $docStats);
            }
            $lines = [
                'MasterDesk Pro Sicherung',
                'Erstellt: ' . date('c'),
                'Datenbank: datenbank.sql',
                'Dokumente: ' . implode(', ', array_map(static function (string $relative): string {
                    return 'dokumente/' . basename($relative);
                }, self::documentRoots())),
                'Dokumentdateien: ' . (string) $docStats['files'],
            ];
            if ($docStats['missing'] !== []) {
                $lines[] = 'Nicht vorhanden: ' . implode(', ', $docStats['missing']);
            }
            $zip->addFromString('manifest.txt', implode("\n", $lines) . "\n");
            if ($zip->close() !== true) {
                throw new RuntimeException('Das Sicherungsarchiv konnte nicht geschlossen werden.');
            }
        } catch (Throwable $e) {
            @$zip->close();
            @unlink($zipPath);
            @unlink($sql);
            throw $e;
        }
        @unlink($sql);
        $size = is_file($zipPath) ? (int) filesize($zipPath) : 0;
        if ($size < 20) {
            @unlink($zipPath);
            throw new RuntimeException('Das Sicherungsarchiv ist leer.');
        }
        $note = $docStats['files'] > 0
            ? ('Dokumente: ' . $docStats['files'] . ' Dateien.')
            : 'Der Dokumentenordner ist noch leer oder fehlt.';
        return ['path' => $zipPath, 'name' => $name, 'bytes' => $size, 'note' => $note];
    }

    /** @return list<string> */
    private static function documentRoots(): array
    {
        return [
            'uploads/project_documents',
            'uploads/work_reports',
        ];
    }

    /** @param array{files:int,missing:list<string>} $stats */
    private static function addTree(ZipArchive $zip, string $absRoot, string $zipPrefix, array &$stats): void
    {
        if (!is_dir($absRoot)) {
            $stats['missing'][] = $zipPrefix;
            return;
        }
        $rootReal = realpath($absRoot);
        if ($rootReal === false) {
            $stats['missing'][] = $zipPrefix;
            return;
        }
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($absRoot, FilesystemIterator::SKIP_DOTS)
        );
        foreach ($iterator as $file) {
            if (!$file instanceof SplFileInfo || !$file->isFile() || $file->isLink()) {
                continue;
            }
            $real = realpath($file->getPathname());
            if ($real === false || !self::pathInside($rootReal, $real)) {
                continue;
            }
            $rel = substr(str_replace('\\', '/', $real), strlen(str_replace('\\', '/', $rootReal)) + 1);
            if ($rel === false || $rel === '' || self::excludedRel($rel)) {
                continue;
            }
            if (!$zip->addFile($real, $zipPrefix . '/' . $rel)) {
                throw new RuntimeException('Eine Dokumentdatei konnte nicht ins Archiv gelegt werden.');
            }
            $stats['files']++;
        }
    }

    private static function excludedRel(string $rel): bool
    {
        return (bool) preg_match('#(^|/)(node_modules|vendor|\.git)(/|$)#', str_replace('\\', '/', $rel));
    }

    private static function pathInside(string $root, string $path): bool
    {
        $root = rtrim(str_replace('\\', '/', $root), '/') . '/';
        $path = str_replace('\\', '/', $path);
        return strncmp($path, $root, strlen($root)) === 0;
    }

    private static function dumpDatabase(): string
    {
        $binary = self::mysqldumpBinary();
        if (!is_executable($binary)) {
            throw new RuntimeException('mysqldump wurde auf dem Server nicht gefunden.');
        }
        if (!defined('DB_HOST') || !defined('DB_USER') || !defined('DB_NAME')) {
            throw new RuntimeException('Der Datenbankzugang fehlt.');
        }
        $file = tempnam(sys_get_temp_dir(), 'odsql');
        if ($file === false) {
            throw new RuntimeException('Der Datenbankabzug konnte nicht angelegt werden.');
        }
        $cmd = [
            $binary,
            '--single-transaction',
            '--no-tablespaces',
            '--default-character-set=utf8mb4',
            '--host=' . (string) DB_HOST,
            '--user=' . (string) DB_USER,
            (string) DB_NAME,
        ];
        $descriptors = [0 => ['pipe', 'r'], 1 => ['file', $file, 'w'], 2 => ['pipe', 'w']];
        $proc = proc_open($cmd, $descriptors, $pipes, null, ['MYSQL_PWD' => defined('DB_PASS') ? (string) DB_PASS : '']);
        if (!is_resource($proc)) {
            @unlink($file);
            throw new RuntimeException('Der Datenbankabzug konnte nicht gestartet werden.');
        }
        fclose($pipes[0]);
        $err = stream_get_contents($pipes[2]);
        fclose($pipes[2]);
        $code = proc_close($proc);
        if ($code !== 0 || !is_file($file) || filesize($file) < 20) {
            @unlink($file);
            $detail = self::redact(trim((string) $err));
            if ($detail === '') {
                $detail = 'Der Datenbankabzug ist fehlgeschlagen.';
            }
            throw new RuntimeException($detail);
        }
        return $file;
    }

    private static function mysqldumpBinary(): string
    {
        foreach (['/usr/bin/mysqldump', '/usr/local/bin/mysqldump'] as $bin) {
            if (is_executable($bin)) {
                return $bin;
            }
        }
        $which = trim((string) @shell_exec('command -v mysqldump 2>/dev/null'));
        if ($which !== '' && is_executable($which)) {
            return $which;
        }
        return '/usr/bin/mysqldump';
    }

    private static function uploadFile(string $accessToken, string $path, string $filename): void
    {
        $size = filesize($path);
        if ($size === false) {
            throw new RuntimeException('Das Sicherungsarchiv fehlt.');
        }
        $cfg = self::load();
        $folder = trim((string) $cfg['folder']);
        if ($folder === '') {
            $folder = self::DEFAULT_FOLDER;
        }
        $item = self::graphItemPath(self::cleanFolder($folder), $filename);
        if ($size < 4 * 1024 * 1024) {
            self::simpleUpload($accessToken, $path, $item, (int) $size);
            return;
        }
        self::sessionUpload($accessToken, $path, $item, (int) $size, $filename);
    }

    private static function simpleUpload(string $accessToken, string $path, string $item, int $size): void
    {
        $url = 'https://graph.microsoft.com/v1.0/me/drive/root:/' . $item . ':/content';
        $res = self::putFile($url, $path, $size, [
            'Authorization: Bearer ' . $accessToken,
            'Content-Type: application/zip',
        ]);
        if (!in_array((int) $res['code'], [200, 201], true)) {
            $hint = self::graphError($res);
            throw new RuntimeException($hint !== '' ? $hint : 'Der Upload nach OneDrive wurde abgelehnt.');
        }
    }

    private static function sessionUpload(string $accessToken, string $path, string $item, int $size, string $filename): void
    {
        $url = 'https://graph.microsoft.com/v1.0/me/drive/root:/' . $item . ':/createUploadSession';
        $payload = json_encode([
            'item' => [
                '@microsoft.graph.conflictBehavior' => 'replace',
                'name' => $filename,
            ],
        ], JSON_UNESCAPED_UNICODE);
        if ($payload === false) {
            throw new RuntimeException('Die Upload-Sitzung konnte nicht vorbereitet werden.');
        }
        $res = self::request('POST', $url, [
            'Authorization: Bearer ' . $accessToken,
            'Content-Type: application/json',
        ], $payload, 60);
        $uploadUrl = (string) ($res['json']['uploadUrl'] ?? '');
        if ((int) $res['code'] !== 200 || $uploadUrl === '' || !self::isHttpsUrl($uploadUrl)) {
            $hint = self::graphError($res);
            throw new RuntimeException($hint !== '' ? $hint : 'Die Upload-Sitzung bei OneDrive konnte nicht gestartet werden.');
        }

        $chunkSize = 320 * 1024 * 10;
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw new RuntimeException('Das Sicherungsarchiv konnte nicht gelesen werden.');
        }
        try {
            $offset = 0;
            while ($offset < $size) {
                $data = fread($handle, $chunkSize);
                if ($data === false || $data === '') {
                    throw new RuntimeException('Das Sicherungsarchiv konnte nicht vollständig gelesen werden.');
                }
                $start = $offset;
                $end = $offset + strlen($data) - 1;
                $offset += strlen($data);
                $part = self::request('PUT', $uploadUrl, [
                    'Content-Length: ' . strlen($data),
                    'Content-Range: bytes ' . $start . '-' . $end . '/' . $size,
                ], $data, 300);
                $code = (int) $part['code'];
                if ($offset < $size && $code !== 202) {
                    $hint = self::graphError($part);
                    throw new RuntimeException($hint !== '' ? $hint : 'Der Upload nach OneDrive wurde unterbrochen.');
                }
                if ($offset >= $size && !in_array($code, [200, 201], true)) {
                    $hint = self::graphError($part);
                    throw new RuntimeException($hint !== '' ? $hint : 'Der Upload nach OneDrive wurde nicht abgeschlossen.');
                }
            }
        } finally {
            fclose($handle);
        }
    }

    private static function graphItemPath(string $folder, string $filename): string
    {
        $parts = explode('/', $folder);
        $parts[] = $filename;
        $encoded = [];
        foreach ($parts as $part) {
            if ($part === '' || $part === '.' || $part === '..') {
                throw new RuntimeException('Der Zielordner ist ungültig.');
            }
            $encoded[] = rawurlencode($part);
        }
        return implode('/', $encoded);
    }

    /**
     * @param list<string> $headers
     * @return array{code:int,json:array<string,mixed>|null}
     */
    private static function putFile(string $url, string $path, int $size, array $headers): array
    {
        self::requireCurl();
        if (!self::isHttpsUrl($url)) {
            throw new RuntimeException('Die Upload-Adresse ist ungültig.');
        }
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw new RuntimeException('Das Sicherungsarchiv konnte nicht gelesen werden.');
        }
        $ch = curl_init($url);
        if ($ch === false) {
            fclose($handle);
            throw new RuntimeException('Die Verbindung zu Microsoft konnte nicht aufgebaut werden.');
        }
        $headers[] = 'Expect:';
        curl_setopt_array($ch, [
            CURLOPT_UPLOAD => true,
            CURLOPT_INFILE => $handle,
            CURLOPT_INFILESIZE => $size,
            CURLOPT_CUSTOMREQUEST => 'PUT',
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => false,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT => 3600,
        ]);
        $raw = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $failed = $raw === false;
        curl_close($ch);
        fclose($handle);
        if ($failed) {
            throw new RuntimeException('Die Verbindung zu OneDrive ist abgebrochen.');
        }
        $json = json_decode((string) $raw, true);
        return ['code' => $code, 'json' => is_array($json) ? $json : null];
    }

    /**
     * @param list<string> $headers
     * @return array{code:int,json:array<string,mixed>|null}
     */
    private static function request(string $method, string $url, array $headers, string $body, int $timeout): array
    {
        self::requireCurl();
        if (!self::isHttpsUrl($url)) {
            throw new RuntimeException('Die Adresse für Microsoft Graph ist ungültig.');
        }
        $ch = curl_init($url);
        if ($ch === false) {
            throw new RuntimeException('Die Verbindung zu Microsoft konnte nicht aufgebaut werden.');
        }
        $headers[] = 'Expect:';
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => false,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT => $timeout,
        ]);
        $raw = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $failed = $raw === false;
        curl_close($ch);
        if ($failed) {
            throw new RuntimeException('Die Verbindung zu Microsoft ist abgebrochen.');
        }
        $json = json_decode((string) $raw, true);
        return ['code' => $code, 'json' => is_array($json) ? $json : null];
    }

    /** @return array{code:int,json:array<string,mixed>|null} */
    private static function formPost(string $url, string $body): array
    {
        return self::request('POST', $url, ['Content-Type: application/x-www-form-urlencoded'], $body, 60);
    }

    /** @param array{code:int,json:array<string,mixed>|null} $res */
    private static function graphError(array $res): string
    {
        $json = $res['json'];
        $message = '';
        if (is_array($json)) {
            if (isset($json['error']) && is_array($json['error'])) {
                $message = (string) ($json['error']['message'] ?? '');
            } elseif (isset($json['error_description']) && is_string($json['error_description'])) {
                $message = $json['error_description'];
            }
        }
        $message = self::redact(trim($message));
        if ($message === '' && (int) $res['code'] > 0) {
            return 'Microsoft hat den Aufruf abgelehnt (HTTP ' . (int) $res['code'] . ').';
        }
        if (strlen($message) > 400) {
            $message = substr($message, 0, 400);
        }
        return $message;
    }

    private static function tokenUrl(string $tenant): string
    {
        return 'https://login.microsoftonline.com/' . rawurlencode($tenant) . '/oauth2/v2.0/token';
    }

    private static function requireCurl(): void
    {
        if (!function_exists('curl_init')) {
            throw new RuntimeException('Die PHP-Erweiterung cURL fehlt.');
        }
    }

    private static function isHttpsUrl(string $url): bool
    {
        return (bool) preg_match('#^https://#i', $url);
    }

    private static function encrypt(string $plain): string
    {
        if ($plain === '') {
            return '';
        }
        if (!function_exists('openssl_encrypt')) {
            throw new RuntimeException('OpenSSL fehlt. Das Geheimnis kann nicht gespeichert werden.');
        }
        $iv = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt($plain, 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $iv, $tag);
        if ($cipher === false || strlen($tag) !== 16) {
            throw new RuntimeException('Das Geheimnis konnte nicht verschlüsselt werden.');
        }
        return 'v1:' . base64_encode($iv . $tag . $cipher);
    }

    private static function decrypt(string $stored): string
    {
        $stored = trim($stored);
        if ($stored === '') {
            return '';
        }
        if (!function_exists('openssl_decrypt') || strncmp($stored, 'v1:', 3) !== 0) {
            return '';
        }
        $raw = base64_decode(substr($stored, 3), true);
        if ($raw === false || strlen($raw) < 29) {
            return '';
        }
        $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
        return $plain === false ? '' : $plain;
    }

    private static function key(): string
    {
        $path = self::keyPath();
        if (is_file($path)) {
            $hex = include $path;
            if (!is_string($hex) || !preg_match('/^[a-f0-9]{64}$/', $hex)) {
                throw new RuntimeException('Die Schlüsseldatei für OneDrive ist ungültig.');
            }
            $bin = hex2bin($hex);
            if ($bin === false) {
                throw new RuntimeException('Die Schlüsseldatei für OneDrive ist ungültig.');
            }
            return $bin;
        }
        $hex = bin2hex(random_bytes(32));
        $php = "<?php\nreturn " . var_export($hex, true) . ";\n";
        $tmp = $path . '.tmp';
        if (file_put_contents($tmp, $php, LOCK_EX) === false) {
            throw new RuntimeException('Die Schlüsseldatei für OneDrive konnte nicht angelegt werden.');
        }
        @chmod($tmp, 0640);
        if (!rename($tmp, $path)) {
            @unlink($tmp);
            throw new RuntimeException('Die Schlüsseldatei für OneDrive konnte nicht angelegt werden.');
        }
        @chmod($path, 0640);
        $bin = hex2bin($hex);
        if ($bin === false) {
            throw new RuntimeException('Die Schlüsseldatei für OneDrive konnte nicht angelegt werden.');
        }
        return $bin;
    }

    private static function suggestedRedirectUri(): string
    {
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https')
            || (isset($_SERVER['SERVER_PORT']) && (string) $_SERVER['SERVER_PORT'] === '443');
        $scheme = $https ? 'https' : 'http';
        $host = trim((string) ($_SERVER['HTTP_HOST'] ?? ''));
        if ($host === '') {
            return 'https://masterdesk.codekreativ.at/modules/sorglos24/onedrive_callback.php';
        }
        return $scheme . '://' . $host . '/modules/sorglos24/onedrive_callback.php';
    }

    private static function cleanRedirect(string $uri): string
    {
        if ($uri === '') {
            $uri = self::suggestedRedirectUri();
        }
        $local = (bool) preg_match('#^http://(localhost|127\.0\.0\.1)(:\d+)?/#i', $uri);
        if (!$local && !preg_match('#^https://#i', $uri)) {
            throw new RuntimeException('Die Redirect-URI muss mit https:// beginnen.');
        }
        if (filter_var($uri, FILTER_VALIDATE_URL) === false || strlen($uri) > 500) {
            throw new RuntimeException('Die Redirect-URI ist ungültig.');
        }
        return $uri;
    }

    private static function cleanFolder(string $folder): string
    {
        $folder = trim(str_replace('\\', '/', $folder), '/');
        if ($folder === '') {
            return self::DEFAULT_FOLDER;
        }
        if (strlen($folder) > 200 || preg_match('/[<>:"|?*\x00-\x1f]/', $folder)) {
            throw new RuntimeException('Der Zielordner enthält Zeichen, die OneDrive nicht erlaubt.');
        }
        foreach (explode('/', $folder) as $part) {
            if ($part === '' || $part === '.' || $part === '..') {
                throw new RuntimeException('Der Zielordner ist ungültig.');
            }
        }
        return $folder;
    }

    private static function isGuid(string $value): bool
    {
        return (bool) preg_match('/^[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}$/', $value);
    }

    private static function isTenant(string $value): bool
    {
        return self::isGuid($value) || in_array(strtolower($value), ['common', 'organizations', 'consumers'], true);
    }

    private static function codeChallenge(string $verifier): string
    {
        return rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
    }

    private static function redact(string $message): string
    {
        $message = preg_replace('/Bearer\s+\S+/i', 'Bearer ***', $message) ?? $message;
        $message = preg_replace('/(secret|token|code|password|pwd|verifier)=([^&\s]+)/i', '$1=***', $message) ?? $message;
        $message = preg_replace('#https?://[^\s]*\?[^\s]+#i', '[url]', $message) ?? $message;
        $message = preg_replace('/eyJ[A-Za-z0-9_\-]{10,}\.[A-Za-z0-9_\-]{10,}\.[A-Za-z0-9_\-]{10,}/', '***', $message) ?? $message;
        return trim($message);
    }

    private static function phpCli(): string
    {
        $binary = str_replace('\\', '/', (string) PHP_BINARY);
        if (str_contains($binary, '/sbin/php-fpm')) {
            return dirname($binary, 2) . '/bin/php';
        }
        $candidates = [
            '/opt/plesk/php/' . PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION . '/bin/php',
            '/opt/plesk/php/8.3/bin/php',
            '/usr/bin/php',
        ];
        foreach ($candidates as $bin) {
            if (@is_file($bin)) {
                return $bin;
            }
        }
        if ($binary !== '' && !str_contains($binary, 'fpm') && !str_contains($binary, 'cgi')) {
            return $binary;
        }
        return '/usr/bin/php';
    }

    /** @param callable():array{ok:bool,message:string,file?:string} $fn */
    private static function withLock(callable $fn): array
    {
        $path = sys_get_temp_dir() . '/masterdesk-onedrive-backup.lock';
        $handle = fopen($path, 'c');
        if ($handle === false) {
            throw new RuntimeException('Die Sicherung konnte nicht gesperrt werden.');
        }
        if (!flock($handle, LOCK_EX | LOCK_NB)) {
            fclose($handle);
            throw new RuntimeException('Eine Sicherung läuft bereits.');
        }
        self::$lockHandle = $handle;
        try {
            return $fn();
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
            self::$lockHandle = null;
        }
    }

    private static function lockHeld(): bool
    {
        if (is_resource(self::$lockHandle)) {
            return true;
        }
        $path = sys_get_temp_dir() . '/masterdesk-onedrive-backup.lock';
        $handle = fopen($path, 'c');
        if ($handle === false) {
            return false;
        }
        $held = !flock($handle, LOCK_EX | LOCK_NB);
        if (!$held) {
            flock($handle, LOCK_UN);
        }
        fclose($handle);
        return $held;
    }
}
