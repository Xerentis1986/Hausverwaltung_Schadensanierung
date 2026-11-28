<?php
/**
 * Composer-Abhängigkeiten (dompdf) während der Installation
 */

class ComposerInstaller
{
    public static function isVendorReady(): bool
    {
        return is_file(CRM_ROOT . '/vendor/autoload.php');
    }

    public static function composerJsonExists(): bool
    {
        return is_file(CRM_ROOT . '/composer.json');
    }

    public static function isFunctionEnabled(string $function): bool
    {
        if (!function_exists($function)) {
            return false;
        }
        $disabled = ini_get('disable_functions');
        if (!is_string($disabled) || trim($disabled) === '') {
            return true;
        }
        $list = array_map('trim', explode(',', strtolower($disabled)));
        return !in_array(strtolower($function), $list, true);
    }

    /** @return string[] */
    public static function getAvailableShellFunctions(): array
    {
        $available = [];
        foreach (['exec', 'shell_exec', 'proc_open', 'passthru', 'system', 'popen'] as $fn) {
            if (self::isFunctionEnabled($fn)) {
                $available[] = $fn;
            }
        }
        return $available;
    }

    public static function canExecuteShell(): bool
    {
        return count(self::getAvailableShellFunctions()) > 0;
    }

    public static function canDownloadFiles(): bool
    {
        if (ini_get('allow_url_fopen')) {
            return true;
        }
        return function_exists('curl_init') && self::isFunctionEnabled('curl_init');
    }

    public static function hostingBlocked(): bool
    {
        return !self::isVendorReady() && !self::canExecuteShell();
    }

    /** @return array<string, bool> */
    public static function checkDompdfExtensions(): array
    {
        return [
            'dom' => extension_loaded('dom'),
            'mbstring' => extension_loaded('mbstring'),
            'gd' => extension_loaded('gd'),
        ];
    }

    public static function getStatus(): array
    {
        $shellFns = self::getAvailableShellFunctions();
        $phpCli = self::resolvePhpBinary();
        return [
            'vendor_ready' => self::isVendorReady(),
            'composer_json' => self::composerJsonExists(),
            'shell_available' => self::canExecuteShell(),
            'shell_functions' => $shellFns,
            'can_download' => self::canDownloadFiles(),
            'composer_phar' => is_file(CRM_ROOT . '/composer.phar'),
            'php_cli' => $phpCli,
            'composer_command' => self::findComposerCommand(),
            'hosting_blocked' => self::hostingBlocked(),
            'extensions' => self::checkDompdfExtensions(),
        ];
    }

    public static function getHostingHint(): string
    {
        if (self::isVendorReady()) {
            return '';
        }
        if (self::hostingBlocked()) {
            return 'Ihr Webhoster hat Shell-Befehle (exec, proc_open, …) deaktiviert. '
                . 'Nutzen Sie „Weiter ohne Composer“ – TCPDF ist bereits im Projekt enthalten.';
        }
        return '';
    }

    public static function run(bool $allowSkip = false): array
    {
        if (self::isVendorReady()) {
            return [
                'success' => true,
                'skipped' => true,
                'message' => 'vendor/autoload.php ist bereits vorhanden.',
                'log' => [],
            ];
        }

        if (!self::composerJsonExists()) {
            return [
                'success' => false,
                'message' => 'composer.json fehlt im Projektroot.',
                'log' => [],
            ];
        }

        if (self::hostingBlocked()) {
            return self::resultSkipOrFail($allowSkip, self::manualInstructions());
        }

        self::ensureComposerHome();
        self::applyComposerEnv();

        if (!is_file(CRM_ROOT . '/composer.phar') && self::canDownloadFiles()) {
            $dl = self::downloadComposerPhar();
            if (!$dl['success'] && !$allowSkip) {
                return [
                    'success' => false,
                    'message' => 'composer.phar Download fehlgeschlagen: ' . $dl['message'],
                    'log' => self::manualInstructions(),
                ];
            }
        }

        $composer = self::findComposerCommand();
        if ($composer === null) {
            return self::resultSkipOrFail($allowSkip, self::manualInstructions());
        }

        $attempt = self::runComposerInstallAttempts($composer);
        $log = $attempt['log'];

        if (self::isVendorReady()) {
            return [
                'success' => true,
                'message' => 'Composer-Abhängigkeiten erfolgreich installiert.',
                'log' => $log,
            ];
        }

        $exitCode = (int) ($attempt['exit_code'] ?? 1);
        $explanation = self::explainExitCode($exitCode, $log);

        if ($allowSkip) {
            return self::resultSkipOrFail(true, array_merge(
                [$explanation, 'Letzter Exit-Code: ' . $exitCode],
                $log,
                self::manualInstructions()
            ));
        }

        return [
            'success' => false,
            'message' => $explanation . ' (Exit-Code ' . $exitCode . ')',
            'log' => $log,
            'suggest_skip' => true,
        ];
    }

    /**
     * @return array{success: bool, log: string[], exit_code: int}
     */
    private static function runComposerInstallAttempts(string $composerCmd): array
    {
        $strategies = [
            'Standard' => '--no-dev --optimize-autoloader --no-interaction',
            'Ohne Plattform-Check' => '--no-dev --optimize-autoloader --no-interaction --ignore-platform-reqs',
            'Ohne Scripts' => '--no-dev --optimize-autoloader --no-interaction --no-scripts --ignore-platform-reqs',
        ];

        $allLog = [];
        $lastCode = 1;

        foreach ($strategies as $label => $flags) {
            $cmd = $composerCmd . ' install ' . $flags . ' 2>&1';
            $allLog[] = '=== ' . $label . ' ===';
            $allLog[] = '$ ' . $cmd;
            $result = self::runCommand($cmd, CRM_ROOT);
            $lastCode = $result['exit_code'];
            $allLog = array_merge($allLog, $result['output']);
            $allLog[] = 'Exit-Code: ' . $lastCode;

            if (self::isVendorReady()) {
                return ['success' => true, 'log' => $allLog, 'exit_code' => 0];
            }
        }

        return ['success' => false, 'log' => $allLog, 'exit_code' => $lastCode];
    }

    public static function explainExitCode(int $code, array $log): string
    {
        $text = strtolower(implode("\n", $log));

        if ($code === 64) {
            return 'Composer konnte nicht mit der PHP-Kommandozeile gestartet werden (Exit 64). '
                . 'Auf Webservern wird oft php-cgi statt php-cli verwendet. '
                . 'Bitte „Weiter ohne Composer“ wählen oder vendor/ lokal erzeugen und per FTP hochladen.';
        }

        if ($code === 2 || strpos($text, 'your requirements could not be resolved') !== false) {
            return 'Abhängigkeiten konnten nicht aufgelöst werden – PHP-Version oder Erweiterungen (dom, mbstring) prüfen.';
        }

        if (strpos($text, 'allow_url_fopen') !== false || strpos($text, 'network') !== false || strpos($text, 'curl error') !== false) {
            return 'Composer konnte Pakete nicht aus dem Internet laden (Firewall/open_basedir auf dem Server).';
        }

        if (strpos($text, 'memory') !== false || $code === 255) {
            return 'Nicht genug Speicher für Composer – beim Hoster memory_limit erhöhen oder lokal installieren.';
        }

        if (strpos($text, 'permission denied') !== false || strpos($text, 'could not write') !== false) {
            return 'Keine Schreibrechte im Projektordner – vendor/ und .composer/ müssen beschreibbar sein.';
        }

        return 'composer install fehlgeschlagen';
    }

    public static function findComposerCommand(): ?string
    {
        $phar = CRM_ROOT . '/composer.phar';
        if (is_file($phar)) {
            return self::phpCliCommand($phar);
        }

        if (!self::canExecuteShell()) {
            return null;
        }

        $candidates = DIRECTORY_SEPARATOR === '\\'
            ? ['composer.bat', 'composer']
            : ['composer', '/usr/local/bin/composer', '/usr/bin/composer'];

        foreach ($candidates as $cmd) {
            $result = self::runCommand($cmd . ' --version 2>&1', CRM_ROOT);
            if ($result['exit_code'] === 0) {
                return $cmd;
            }
        }

        return null;
    }

    private static function ensureComposerHome(): string
    {
        $home = CRM_ROOT . '/.composer';
        if (!is_dir($home)) {
            @mkdir($home, 0755, true);
        }
        $cache = $home . '/cache';
        if (!is_dir($cache)) {
            @mkdir($cache, 0755, true);
        }
        return $home;
    }

    private static function applyComposerEnv(): void
    {
        $home = self::ensureComposerHome();
        putenv('COMPOSER_HOME=' . $home);
        putenv('COMPOSER_CACHE_DIR=' . $home . '/cache');
        putenv('COMPOSER_ALLOW_SUPERUSER=1');
        putenv('COMPOSER_MEMORY_LIMIT=-1');
        putenv('HOME=' . CRM_ROOT);
    }

    public static function resolvePhpBinary(): string
    {
        $candidates = [];

        if (self::canExecuteShell()) {
            foreach (['command -v php 2>/dev/null', 'which php 2>/dev/null', 'type -p php 2>/dev/null'] as $finder) {
                $result = self::runCommand($finder, CRM_ROOT);
                if ($result['exit_code'] === 0 && !empty($result['output'][0])) {
                    $path = trim($result['output'][0]);
                    if ($path !== '' && self::isUsablePhpCli($path)) {
                        $candidates[] = $path;
                    }
                }
            }
        }

        if (defined('PHP_BINARY') && PHP_BINARY && self::isUsablePhpCli(PHP_BINARY)) {
            $candidates[] = PHP_BINARY;
        }

        foreach (['php8.2', 'php8.1', 'php8.0', 'php7.4', 'php'] as $name) {
            $candidates[] = $name;
        }
        if (DIRECTORY_SEPARATOR !== '\\') {
            $candidates[] = '/usr/bin/php';
            $candidates[] = '/usr/local/bin/php';
        }

        foreach (array_unique($candidates) as $php) {
            if (self::testPhpBinary($php)) {
                return $php;
            }
        }

        return 'php';
    }

    private static function isUsablePhpCli(string $path): bool
    {
        $lower = strtolower($path);
        if (strpos($lower, 'php-cgi') !== false) {
            return false;
        }
        if (strpos($lower, 'php-fpm') !== false) {
            return false;
        }
        return true;
    }

    private static function testPhpBinary(string $php): bool
    {
        if (!self::isUsablePhpCli($php)) {
            return false;
        }
        $cmd = escapeshellarg($php) . ' -r "echo PHP_SAPI;" 2>&1';
        $result = self::runCommand($cmd, CRM_ROOT);
        if ($result['exit_code'] !== 0 || empty($result['output'])) {
            return false;
        }
        $sapi = strtolower(trim($result['output'][0]));
        return $sapi === 'cli' || $sapi === 'phpdbg';
    }

    private static function phpCliCommand(string $script): string
    {
        $php = self::resolvePhpBinary();
        return escapeshellarg($php) . ' -d memory_limit=-1 ' . escapeshellarg($script);
    }

    /**
     * @return array{exit_code: int, output: string[]}
     */
    public static function runCommand(string $command, ?string $cwd = null): array
    {
        $cwd = $cwd ?? CRM_ROOT;

        if (self::isFunctionEnabled('proc_open')) {
            $result = self::runCommandProcOpen($command, $cwd);
            if ($result !== null) {
                return $result;
            }
        }

        if (self::isFunctionEnabled('exec')) {
            $output = [];
            $exitCode = 1;
            $full = 'cd ' . escapeshellarg($cwd) . ' && ' . $command;
            @exec($full, $output, $exitCode);
            return ['exit_code' => $exitCode, 'output' => $output];
        }

        if (self::isFunctionEnabled('shell_exec')) {
            $full = 'cd ' . escapeshellarg($cwd) . ' && ' . $command . ' 2>&1; echo __EXIT__$?';
            $raw = shell_exec($full);
            if ($raw === null) {
                return ['exit_code' => 1, 'output' => ['shell_exec lieferte keine Ausgabe']];
            }
            $exitCode = 1;
            if (preg_match('/__EXIT__(\d+)\s*$/s', $raw, $m)) {
                $exitCode = (int) $m[1];
                $raw = preg_replace('/__EXIT__\d+\s*$/s', '', $raw);
            }
            $lines = trim($raw) !== '' ? preg_split('/\r\n|\r|\n/', trim($raw)) : [];
            return ['exit_code' => $exitCode, 'output' => $lines];
        }

        return ['exit_code' => 1, 'output' => ['Keine Shell-Funktion verfügbar']];
    }

    /**
     * @return array{exit_code: int, output: string[]}|null
     */
    private static function runCommandProcOpen(string $command, string $cwd): ?array
    {
        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $env = [];
        foreach (array('COMPOSER_HOME', 'COMPOSER_CACHE_DIR', 'COMPOSER_ALLOW_SUPERUSER', 'COMPOSER_MEMORY_LIMIT', 'HOME', 'PATH') as $key) {
            $val = getenv($key);
            if ($val !== false) {
                $env[$key] = $val;
            }
        }

        $full = 'cd ' . escapeshellarg($cwd) . ' && ' . $command;
        $envArg = !empty($env) ? $env : null;
        $process = @proc_open($full, $descriptors, $pipes, $cwd, $envArg);

        if (!is_resource($process)) {
            return null;
        }

        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exitCode = proc_close($process);
        $combined = trim($stdout . "\n" . $stderr);
        $output = $combined !== '' ? preg_split('/\r\n|\r|\n/', $combined) : [];

        return ['exit_code' => $exitCode, 'output' => $output];
    }

    public static function downloadComposerPhar(): array
    {
        $target = CRM_ROOT . '/composer.phar';
        if (is_file($target)) {
            return ['success' => true, 'message' => 'composer.phar bereits vorhanden'];
        }

        $url = 'https://getcomposer.org/download/latest-stable/composer.phar';

        if (ini_get('allow_url_fopen')) {
            $ctx = stream_context_create([
                'http' => ['timeout' => 120, 'follow_location' => 1],
                'ssl' => ['verify_peer' => true, 'verify_peer_name' => true],
            ]);
            $data = @file_get_contents($url, false, $ctx);
            if ($data !== false && strlen($data) > 1000 && file_put_contents($target, $data) !== false) {
                return ['success' => true, 'message' => 'composer.phar heruntergeladen'];
            }
        }

        if (function_exists('curl_init') && self::isFunctionEnabled('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_TIMEOUT => 120,
                CURLOPT_SSL_VERIFYPEER => true,
            ]);
            $data = curl_exec($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if ($data !== false && $code === 200 && strlen($data) > 1000 && file_put_contents($target, $data) !== false) {
                return ['success' => true, 'message' => 'composer.phar per cURL heruntergeladen'];
            }
        }

        return ['success' => false, 'message' => 'Download nicht möglich'];
    }

    /**
     * @param string[] $log
     * @return array<string, mixed>
     */
    private static function resultSkipOrFail(bool $allowSkip, array $log): array
    {
        if ($allowSkip) {
            return [
                'success' => true,
                'skipped' => true,
                'warning' => true,
                'message' => 'Composer übersprungen – Dompdf kann später nachinstalliert werden. TCPDF ist bereits enthalten.',
                'log' => $log,
            ];
        }

        return [
            'success' => false,
            'message' => 'Composer auf diesem Server nicht automatisch ausführbar. Bitte „Weiter ohne Composer“ wählen.',
            'log' => $log,
            'suggest_skip' => true,
        ];
    }

    /** @return string[] */
    public static function manualInstructions(): array
    {
        return [
            'Empfohlen bei Exit-Code 64 oder Hosting-Limits:',
            '  1. Lokal am PC: composer install --no-dev --optimize-autoloader',
            '  2. Ordner vendor/ per FTP in das CRM-Root hochladen',
            '',
            'Oder im Installer: „Weiter ohne Composer“ (TCPDF ist bereits vorhanden).',
        ];
    }
}
