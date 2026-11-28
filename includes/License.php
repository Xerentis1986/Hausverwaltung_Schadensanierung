<?php
/**
 * Lizenz-Verwaltung – Anbindung an den License Server
 */

class License
{
    private static ?array $cachedData = null;

    /** @var array<string, bool> */
    private static array $remoteValidCache = [];

    private static function getRemoteCheckInterval(): int
    {
        self::loadConfig();
        if (defined('LICENSE_REMOTE_CHECK_INTERVAL')) {
            return max(0, (int) LICENSE_REMOTE_CHECK_INTERVAL);
        }
        return 60;
    }

    private static function getRemoteGraceSeconds(): int
    {
        self::loadConfig();
        if (defined('LICENSE_REMOTE_GRACE_SECONDS')) {
            return max(3600, (int) LICENSE_REMOTE_GRACE_SECONDS);
        }
        return 259200;
    }

    private static function clearCachedData(): void
    {
        self::$cachedData = null;
        self::$remoteValidCache = [];
    }

    public static function getConfigPath(): string
    {
        return dirname(__DIR__) . '/config/license_config.php';
    }

    public static function getLicenseFilePath(): string
    {
        return dirname(__DIR__) . '/config/license.key';
    }

    public static function loadConfig(): void
    {
        $path = self::getConfigPath();
        if (is_readable($path)) {
            require_once $path;
        }
    }

    public static function getServerUrl(): string
    {
        self::loadConfig();
        return defined('LICENSE_SERVER_URL') ? (string) LICENSE_SERVER_URL : 'http://www.codekreativ.at/license_server/api/verify.php';
    }

    /**
     * Webshop-URL (Website unter /web/shop).
     */
    public static function getShopUrl(): string
    {
        self::loadConfig();
        $url = defined('LICENSE_SHOP_URL')
            ? (string) LICENSE_SHOP_URL
            : 'https://www.codekreativ.at/web/shop/';
        return rtrim($url, '/') . '/';
    }

    public static function getShopProductUrl(string $productId): string
    {
        return self::getShopUrl() . '?product=' . rawurlencode($productId);
    }

    /**
     * Kandidaten-URLs für Erreichbarkeit (HTTP zuerst, dann HTTPS / Host-Varianten).
     *
     * @return list<string>
     */
    public static function getServerUrlCandidates(): array
    {
        $primary = self::getServerUrl();
        $candidates = [$primary];

        $asHttp = preg_replace('#^https:#i', 'http:', $primary);
        $asHttps = preg_replace('#^http:#i', 'https:', $primary);
        if (is_string($asHttp) && $asHttp !== '') {
            $candidates[] = $asHttp;
        }
        if (is_string($asHttps) && $asHttps !== '') {
            $candidates[] = $asHttps;
        }

        $altHost = str_replace('://www.', '://', $primary);
        if ($altHost !== $primary) {
            $candidates[] = $altHost;
            $altHttp = preg_replace('#^https:#i', 'http:', $altHost);
            $altHttps = preg_replace('#^http:#i', 'https:', $altHost);
            if (is_string($altHttp)) {
                $candidates[] = $altHttp;
            }
            if (is_string($altHttps)) {
                $candidates[] = $altHttps;
            }
        }

        $unique = [];
        foreach ($candidates as $url) {
            if (!is_string($url) || $url === '') {
                continue;
            }
            $unique[$url] = true;
        }
        return array_keys($unique);
    }

    /**
     * POST JSON an den Lizenz-Server (mit URL-Fallbacks).
     *
     * @return array{ok:bool,response:?string,error:string,http_code:int,url:string}
     */
    private static function postToLicenseServer(array $payload, int $timeout = 20): array
    {
        if (!function_exists('curl_init')) {
            return ['ok' => false, 'response' => null, 'error' => 'cURL nicht verfügbar.', 'http_code' => 0, 'url' => self::getServerUrl()];
        }

        $body = json_encode($payload);
        $lastErr = '';
        $lastUrl = self::getServerUrl();

        foreach (self::getServerUrlCandidates() as $url) {
            $lastUrl = $url;
            $curl = curl_init();
            $curlOpts = [
                CURLOPT_URL => $url,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $body,
                CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
                CURLOPT_TIMEOUT => $timeout,
                CURLOPT_CONNECTTIMEOUT => min(8, $timeout),
                CURLOPT_FOLLOWLOCATION => true,
            ];
            if (defined('CURLOPT_POSTREDIR')) {
                $curlOpts[CURLOPT_POSTREDIR] = CURL_REDIR_POST_ALL;
            }
            curl_setopt_array($curl, $curlOpts);
            $response = curl_exec($curl);
            $err = curl_error($curl);
            $httpCode = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
            unset($curl);

            if ($err === '' && $response !== false) {
                return [
                    'ok' => true,
                    'response' => (string) $response,
                    'error' => '',
                    'http_code' => $httpCode,
                    'url' => $url,
                ];
            }
            $lastErr = $err !== '' ? $err : 'keine Antwort';
        }

        return [
            'ok' => false,
            'response' => null,
            'error' => $lastErr,
            'http_code' => 0,
            'url' => $lastUrl,
        ];
    }

    public static function getProduct(): string
    {
        self::loadConfig();
        return defined('LICENSE_PRODUCT') ? (string) LICENSE_PRODUCT : 'MasterDeskPro';
    }

    public static function getCurrentDomain(): string
    {
        return (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
    }

    public static function readLicenseData(): ?array
    {
        if (self::$cachedData !== null) {
            return self::$cachedData;
        }

        $file = self::getLicenseFilePath();
        if (!is_readable($file)) {
            return null;
        }

        $data = json_decode((string) file_get_contents($file), true);
        if (!is_array($data) || empty($data['key']) || empty($data['domain'])) {
            return null;
        }

        self::$cachedData = $data;
        return $data;
    }

    public static function domainMatches(string $licensedDomain, string $currentDomain): bool
    {
        if ($licensedDomain === $currentDomain) {
            return true;
        }

        $localHosts = ['localhost', '127.0.0.1'];
        return in_array($licensedDomain, $localHosts, true) || in_array($currentDomain, $localHosts, true);
    }

    public static function isLicensed(): bool
    {
        if (self::isFullEdition()) {
            return true;
        }

        $data = self::readLicenseData();
        if (!$data) {
            return false;
        }

        if (!self::domainMatches((string) $data['domain'], self::getCurrentDomain())) {
            return false;
        }

        return self::ensureRemoteLicenseValid(
            $data,
            self::getProduct(),
            static function (array $updated): void {
                self::saveMainLicenseData($updated);
            },
            static function (): void {
                self::revokeMainLicense();
            }
        );
    }

    /**
     * @param callable(array):void $saveCallback
     * @param callable():void $revokeCallback
     */
    private static function ensureRemoteLicenseValid(
        array $data,
        string $product,
        callable $saveCallback,
        callable $revokeCallback
    ): bool {
        $licenseKey = self::normalizeLicenseKey((string) ($data['key'] ?? ''));
        if ($licenseKey === '') {
            return false;
        }

        $cacheKey = $licenseKey . '|' . strtolower(trim($product));
        if (array_key_exists($cacheKey, self::$remoteValidCache)) {
            return self::$remoteValidCache[$cacheKey];
        }

        $interval = self::getRemoteCheckInterval();
        $lastVerifiedTs = strtotime((string) ($data['last_verified_at'] ?? ''));
        $lastStatus = (string) ($data['last_verify_status'] ?? '');

        if (
            $interval > 0
            && $lastVerifiedTs !== false
            && $lastStatus === 'success'
            && (time() - $lastVerifiedTs) < $interval
        ) {
            self::$remoteValidCache[$cacheKey] = true;
            return true;
        }

        $result = self::verifyRemoteLicense($licenseKey, $product);

        if (($result['status'] ?? '') === 'success') {
            $data['last_verified_at'] = date('Y-m-d H:i:s');
            $data['last_verify_status'] = 'success';
            $saveCallback($data);
            self::$remoteValidCache[$cacheKey] = true;
            return true;
        }

        if (($result['status'] ?? '') === 'error') {
            $revokeCallback();
            self::$remoteValidCache[$cacheKey] = false;
            return false;
        }

        $grace = self::getRemoteGraceSeconds();
        if (
            $lastStatus === 'success'
            && $lastVerifiedTs !== false
            && (time() - $lastVerifiedTs) < $grace
        ) {
            self::$remoteValidCache[$cacheKey] = true;
            return true;
        }

        self::$remoteValidCache[$cacheKey] = false;
        return false;
    }

    /**
     * @return array{status:string,message:string,customer?:string}
     */
    private static function verifyRemoteLicense(string $licenseKey, string $product): array
    {
        $remote = self::postToLicenseServer([
            'license_key' => $licenseKey,
            'domain' => self::getCurrentDomain(),
            'product' => $product,
        ], 8);

        if (!$remote['ok']) {
            return ['status' => 'offline', 'message' => 'Lizenz-Server nicht erreichbar. (' . $remote['error'] . ')'];
        }

        $result = json_decode((string) $remote['response'], true);
        if (!is_array($result)) {
            return ['status' => 'offline', 'message' => 'Ungültige Antwort vom Lizenz-Server (HTTP ' . $remote['http_code'] . ').'];
        }

        if (($result['status'] ?? '') === 'success') {
            return [
                'status' => 'success',
                'message' => (string) ($result['message'] ?? 'OK'),
                'customer' => (string) ($result['customer'] ?? ''),
            ];
        }

        return [
            'status' => 'error',
            'message' => (string) ($result['message'] ?? 'Lizenz auf dem Server ungültig.'),
        ];
    }

    private static function saveMainLicenseData(array $data): void
    {
        $file = self::getLicenseFilePath();
        if (@file_put_contents($file, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)) === false) {
            return;
        }
        self::$cachedData = $data;
    }

    private static function revokeMainLicense(): void
    {
        $file = self::getLicenseFilePath();
        if (is_file($file)) {
            @unlink($file);
        }
        self::clearCachedData();
    }

    private static function revokeModuleLicense(string $moduleKey): void
    {
        $all = self::readModuleLicenses();
        if (!isset($all[$moduleKey])) {
            return;
        }
        unset($all[$moduleKey]);
        self::writeModuleLicenses($all);
        unset(self::$remoteValidCache[$moduleKey]);
    }

    public static function isExemptScript(): bool
    {
        $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
        $basename = basename($script);

        $exemptBasenames = [
            'license.php',
            'license_activate.php',
            'setup_demo.php',
            'demo_data.php',
            'demo_data_installer.php',
            'reinstall.php',
            'unlock_install.php',
            'reset_install.php',
            'update_database.php',
            'system_check.php',
            'setup.php',
        ];

        if (in_array($basename, $exemptBasenames, true)) {
            return true;
        }

        if (strpos($script, '/install/') !== false) {
            return true;
        }

        return false;
    }

    public static function isApiRequest(): bool
    {
        $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
        if (strpos($script, '/api/') !== false) {
            return true;
        }
        // Modul-APIs (z. B. modules/mail/mail_api.php) – kein HTML-Redirect bei Lizenzfehlern
        $base = basename($script);
        if ($base !== '' && substr($base, -8) === '_api.php') {
            return true;
        }
        $accept = (string) ($_SERVER['HTTP_ACCEPT'] ?? '');
        if (stripos($accept, 'application/json') !== false) {
            return true;
        }
        $contentType = (string) ($_SERVER['CONTENT_TYPE'] ?? $_SERVER['HTTP_CONTENT_TYPE'] ?? '');
        if (stripos($contentType, 'application/json') !== false) {
            return true;
        }
        return false;
    }

    public static function enforce(): void
    {
        if (self::isExemptScript()) {
            return;
        }

        if (self::isLicensed()) {
            return;
        }

        if (self::isApiRequest()) {
            // license_activate.php ist über isExemptScript() freigeschaltet
            http_response_code(402);
            header('Content-Type: application/json; charset=UTF-8');
            echo json_encode([
                'status' => 'license_required',
                'message' => 'Diese Software benötigt eine gültige Lizenz.',
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $script = basename((string) ($_SERVER['SCRIPT_NAME'] ?? ''));
        if ($script !== 'license.php') {
            // App-Root bestimmen (wichtig bei Installation unter /crmnew/)
            $scriptName = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
            if (preg_match('#^(.*?)/(modules|api|install|cron)/#', $scriptName, $m)) {
                $appRoot = $m[1];
            } else {
                $appRoot = rtrim(dirname($scriptName), '/');
            }
            if ($appRoot === '/' || $appRoot === '\\' || $appRoot === '.') {
                $appRoot = '';
            }
            header('Location: ' . $appRoot . '/license.php');
            exit;
        }
    }

    /** Format wie vom License Server: PRÄFIX-XXXX-XXXX-XXXX */
    public const KEY_PATTERN = '/^[A-Z0-9]{2,20}-[A-F0-9]{4}-[A-F0-9]{4}-[A-F0-9]{4}$/';

    public static function normalizeLicenseKey(string $licenseKey): string
    {
        $licenseKey = strtoupper(trim($licenseKey));
        return (string) preg_replace('/\s+/', '', $licenseKey);
    }

    public static function isValidLicenseKeyFormat(string $licenseKey): bool
    {
        return (bool) preg_match(self::KEY_PATTERN, self::normalizeLicenseKey($licenseKey));
    }

    /**
     * @return array{status:string,message:string,customer?:string}
     */
    public static function activate(string $licenseKey): array
    {
        $licenseKey = self::normalizeLicenseKey($licenseKey);
        if ($licenseKey === '') {
            return ['status' => 'error', 'message' => 'Bitte einen Lizenzschlüssel eingeben.'];
        }

        if (!self::isValidLicenseKeyFormat($licenseKey)) {
            return [
                'status' => 'error',
                'message' => 'Ungültiges Lizenzschlüssel-Format. Erwartet: PRÄFIX-XXXX-XXXX-XXXX (z. B. MASTERDESKPR-7654-FFF8-AC5C).',
            ];
        }

        $product = self::getProduct();
        $domain = self::getCurrentDomain();

        $remote = self::postToLicenseServer([
            'license_key' => $licenseKey,
            'domain' => $domain,
            'product' => $product,
        ], 20);

        if (!$remote['ok']) {
            return ['status' => 'error', 'message' => 'Lizenz-Server nicht erreichbar. (' . $remote['error'] . ')'];
        }

        $response = (string) $remote['response'];
        $result = json_decode($response, true);
        if (!is_array($result)) {
            $snippet = trim(strip_tags($response));
            if (strlen($snippet) > 180) {
                $snippet = substr($snippet, 0, 180) . '…';
            }
            return [
                'status' => 'error',
                'message' => $snippet !== ''
                    ? 'Ungültige Antwort vom Lizenz-Server: ' . $snippet
                    : 'Ungültige Antwort vom Lizenz-Server (kein JSON). URL prüfen: ' . $remote['url'],
            ];
        }
        if (($result['status'] ?? '') !== 'success') {
            return [
                'status' => 'error',
                'message' => (string) ($result['message'] ?? 'Lizenzschlüssel ungültig oder bereits vergeben.'),
            ];
        }

        $licenseData = [
            'key' => $licenseKey,
            'domain' => $domain,
            'product' => $product,
            'activated_at' => date('Y-m-d H:i:s'),
            'last_verified_at' => date('Y-m-d H:i:s'),
            'last_verify_status' => 'success',
            'customer' => (string) ($result['customer'] ?? ''),
        ];

        $file = self::getLicenseFilePath();
        if (@file_put_contents($file, json_encode($licenseData, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)) === false) {
            return ['status' => 'error', 'message' => 'Lizenzdatei konnte nicht gespeichert werden. Schreibrechte für config/ prüfen.'];
        }

        self::$cachedData = $licenseData;

        return [
            'status' => 'success',
            'message' => (string) ($result['message'] ?? 'Software erfolgreich lizenziert.'),
            'customer' => $licenseData['customer'],
        ];
    }

    public static function getPushSecret(): string
    {
        self::loadConfig();
        return defined('LICENSE_PUSH_SECRET') ? (string) LICENSE_PUSH_SECRET : '';
    }

    public static function pushToken(string $licenseKey, string $moduleKey = 'core'): string
    {
        $secret = self::getPushSecret();
        if ($secret === '') {
            return '';
        }
        $licenseKey = self::normalizeLicenseKey($licenseKey);
        $moduleKey = trim($moduleKey) !== '' ? trim($moduleKey) : 'core';
        return hash_hmac('sha256', $licenseKey . '|' . $moduleKey, $secret);
    }

    /**
     * @param array<string, mixed> $input
     */
    public static function isValidPushAuth(array $input): bool
    {
        $secret = self::getPushSecret();
        if ($secret === '') {
            return false;
        }

        $provided = (string) ($input['secret'] ?? ($_SERVER['HTTP_X_SHOP_SECRET'] ?? ''));
        if ($provided !== '' && hash_equals($secret, $provided)) {
            return true;
        }

        $token = (string) ($input['token'] ?? ($_SERVER['HTTP_X_LICENSE_TOKEN'] ?? ''));
        $licenseKey = self::normalizeLicenseKey((string) ($input['license_key'] ?? ''));
        $moduleKey = trim((string) ($input['module'] ?? $input['module_key'] ?? 'core'));
        if ($moduleKey === '') {
            $moduleKey = 'core';
        }
        if ($token === '' || $licenseKey === '') {
            return false;
        }

        $expected = self::pushToken($licenseKey, $moduleKey);
        return $expected !== '' && hash_equals($expected, $token);
    }

    /**
     * Shop / Lizenzserver trägt den Schlüssel lokal ein, ohne Rückfrage nach außen.
     *
     * @return array{status:string,message:string,customer?:string,domain?:string,module?:string}
     */
    public static function installIssuedLicense(
        string $licenseKey,
        string $moduleKey = 'core',
        string $customer = '',
        string $product = ''
    ): array {
        $licenseKey = self::normalizeLicenseKey($licenseKey);
        if (!self::isValidLicenseKeyFormat($licenseKey)) {
            return ['status' => 'error', 'message' => 'Ungültiges Lizenzschlüssel-Format.'];
        }

        $moduleKey = trim($moduleKey);
        if ($moduleKey === '' || in_array($moduleKey, ['core', 'masterdesk_pro', 'masterdesk'], true)) {
            $moduleKey = 'core';
        }

        $domain = self::getCurrentDomain();
        $now = date('Y-m-d H:i:s');

        if ($moduleKey === 'core') {
            $product = $product !== '' ? $product : self::getProduct();
            $licenseData = [
                'key' => $licenseKey,
                'domain' => $domain,
                'product' => $product,
                'activated_at' => $now,
                'last_verified_at' => $now,
                'last_verify_status' => 'success',
                'customer' => $customer,
                'source' => 'shop_push',
            ];
            $file = self::getLicenseFilePath();
            if (@file_put_contents($file, json_encode($licenseData, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)) === false) {
                return ['status' => 'error', 'message' => 'Lizenzdatei konnte nicht gespeichert werden. Schreibrechte für config/ prüfen.'];
            }
            self::$cachedData = $licenseData;
            return [
                'status' => 'success',
                'message' => 'Lizenzschlüssel wurde automatisch im CRM eingetragen.',
                'customer' => $customer,
                'domain' => $domain,
                'module' => 'core',
            ];
        }

        $catalog = self::getModuleCatalog();
        if (!isset($catalog[$moduleKey])) {
            return ['status' => 'error', 'message' => 'Unbekanntes Modul.'];
        }
        $module = $catalog[$moduleKey];
        $product = $product !== '' ? $product : (string) $module['product'];
        $licenseData = [
            'key' => $licenseKey,
            'domain' => $domain,
            'product' => $product,
            'module' => $moduleKey,
            'label' => (string) $module['label'],
            'activated_at' => $now,
            'last_verified_at' => $now,
            'last_verify_status' => 'success',
            'customer' => $customer,
            'source' => 'shop_push',
        ];
        $all = self::readModuleLicenses();
        $all[$moduleKey] = $licenseData;
        if (!self::writeModuleLicenses($all)) {
            return ['status' => 'error', 'message' => 'Modul-Lizenz konnte nicht gespeichert werden (config/ Schreibrechte).'];
        }

        return [
            'status' => 'success',
            'message' => 'Modul-Lizenz wurde automatisch im CRM eingetragen.',
            'customer' => $customer,
            'domain' => $domain,
            'module' => $moduleKey,
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @return array{status:string,message:string,customer?:string,domain?:string,module?:string}
     */
    public static function activateFromShop(array $input): array
    {
        $licenseKey = self::normalizeLicenseKey((string) ($input['license_key'] ?? ''));
        $moduleKey = trim((string) ($input['module'] ?? $input['module_key'] ?? 'core'));
        $customer = trim((string) ($input['customer_name'] ?? $input['customer'] ?? ''));
        $product = trim((string) ($input['product'] ?? ''));

        if ($licenseKey === '') {
            return ['status' => 'error', 'message' => 'license_key fehlt.'];
        }

        if (self::isValidPushAuth($input)) {
            return self::installIssuedLicense($licenseKey, $moduleKey, $customer, $product);
        }

        if ($moduleKey === '' || in_array($moduleKey, ['core', 'masterdesk_pro', 'masterdesk'], true)) {
            $result = self::activate($licenseKey);
        } else {
            $result = self::activateModule($moduleKey, $licenseKey);
        }
        $result['domain'] = self::getCurrentDomain();
        return $result;
    }

    /**
     * Im Hauptpaket enthalten – keine Zusatzlizenz.
     *
     * @return list<string>
     */
    public static function getCoreModuleKeys(): array
    {
        return [
            'dashboard',
            'pipeline',
            'appointments',
            'customers',
            'offers',
            'orders',
            'invoices',
            'expenses',
            'payments',
            'cashbook',
            'reports',
            'projects',
            'trockenlegung',
            'controlling',
            'articles',
            'suppliers',
            'categories',
        ];
    }

    public static function isCoreModule(string $moduleKey): bool
    {
        return in_array($moduleKey, self::getCoreModuleKeys(), true);
    }

    /**
     * @return array{label:string,product:string,price_eur:int,price_label:string,trial_days:int,contact_email:string,contact_url:string}
     */
    private static function catalogEntry(string $label, string $product, int $priceEur): array
    {
        return [
            'label' => $label,
            'product' => $product,
            'price_eur' => $priceEur,
            'price_label' => $priceEur . ' € einmalig',
            'trial_days' => 14,
            'contact_email' => 'office@codekreativ.at',
            'contact_url' => self::getShopUrl(),
        ];
    }

    /**
     * Zusatzmodule mit eigener Lizenz (License Server Produktname).
     *
     * @return array<string, array{label:string,product:string,price_eur:int,price_label:string,trial_days:int,contact_email:string,contact_url:string}>
     */
    public static function getModuleCatalog(): array
    {
        return [
            'pos' => self::catalogEntry('Registrierkasse (HelloCash)', 'MasterDeskPro-POS', 699),
            'mail' => self::catalogEntry('E-Mail / Belegversand', 'MasterDeskPro-Mail', 399),
            'inventur' => self::catalogEntry('Inventur', 'MasterDeskPro-Inventur', 599),
            'preispflege' => self::catalogEntry('Preispflege', 'MasterDeskPro-Preispflege', 499),
            'stuecklisten' => self::catalogEntry('Stücklisten & Set-Artikel', 'MasterDeskPro-Stuecklisten', 599),
            'mehrlager' => self::catalogEntry('Mehrlager & Umlagerung', 'MasterDeskPro-Mehrlager', 599),
            'kundenpreise' => self::catalogEntry('Kundenpreislisten / Konditionen', 'MasterDeskPro-Kundenpreise', 499),
            'datev' => self::catalogEntry('DATEV- & BMD-Export', 'MasterDeskPro-DATEV', 499),
            'chargen' => self::catalogEntry('Chargen- & Seriennummern', 'MasterDeskPro-Chargen', 599),
            'servicevertraege' => self::catalogEntry('Wartungs- & Serviceverträge', 'MasterDeskPro-Servicevertraege', 599),
            'aussendienst_pro' => self::catalogEntry('Außendienst Pro', 'MasterDeskPro-AussendienstPro', 699),
            'disposition' => self::catalogEntry('Disposition & Bestellungen', 'MasterDeskPro-Disposition', 549),
            'assistant' => self::catalogEntry('Helix – selbstlernende ERP-KI', 'MasterDeskPro-Helix', 499),
            'website' => self::catalogEntry('Website / CMS', 'MasterDeskPro-Website', 449),
            'field_app' => self::catalogEntry('Field App (Monteure)', 'MasterDeskPro-FieldApp', 449),
            'maintenance' => self::catalogEntry('Wartung', 'MasterDeskPro-Wartung', 449),
            'delivery_notes' => self::catalogEntry('Lieferscheine', 'MasterDeskPro-Lieferscheine', 299),
            'issue_slips' => self::catalogEntry('Ausfolgescheine', 'MasterDeskPro-Ausfolgescheine', 249),
            'warehouse_worker' => self::catalogEntry('Lagerarbeiter (Mobile Scan)', 'MasterDeskPro-Lagerarbeiter', 349),
            'reminders' => self::catalogEntry('Mahnungen', 'MasterDeskPro-Mahnungen', 299),
            'labels' => self::catalogEntry('Artikeletiketten', 'MasterDeskPro-Etiketten', 199),
            'purchase_orders' => self::catalogEntry('Bestellungen', 'MasterDeskPro-Bestellungen', 349),
            'leads' => self::catalogEntry('Leads', 'MasterDeskPro-Leads', 249),
            'crm_suite' => self::catalogEntry('CRM-Suite', 'MasterDeskPro-CRMSuite', 399),
            'calendar' => self::catalogEntry('Einsatzplanung', 'MasterDeskPro-Einsatzplanung', 349),
            'mobile_time' => self::catalogEntry('Mobile Zeiterfassung', 'MasterDeskPro-MobileTime', 299),
            'pool_shop' => self::catalogEntry('Online-Shop / Konfigurator', 'MasterDeskPro-Shop', 599),
        ];
    }

    /**
     * @return array<string, array{status:string,message:string,expires_at?:string,days_left?:int}>
     */
    public static function startAllPremiumTrials(bool $allowWithoutMainLicense = false): array
    {
        $out = [];
        foreach (array_keys(self::getModuleCatalog()) as $moduleKey) {
            $out[$moduleKey] = self::startModuleTrial($moduleKey, $allowWithoutMainLicense);
        }
        return $out;
    }

    public static function getModuleLicensesFilePath(): string
    {
        return dirname(__DIR__) . '/config/module_licenses.json';
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function readModuleLicenses(): array
    {
        $file = self::getModuleLicensesFilePath();
        if (!is_readable($file)) {
            return [];
        }
        $decoded = json_decode((string) file_get_contents($file), true);
        return is_array($decoded) ? $decoded : [];
    }

    private static function writeModuleLicenses(array $licenses): bool
    {
        $file = self::getModuleLicensesFilePath();
        return @file_put_contents(
            $file,
            json_encode($licenses, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)
        ) !== false;
    }

    public static function isFullEdition(): bool
    {
        static $loaded = false;
        if (!$loaded) {
            $path = dirname(__DIR__) . '/config/edition.php';
            if (is_readable($path)) {
                require_once $path;
            }
            $loaded = true;
        }
        if (!defined('MASTERDESK_EDITION') || (string) MASTERDESK_EDITION !== 'full') {
            return false;
        }
        $hosts = defined('MASTERDESK_FULL_EDITION_HOSTS') ? (string) MASTERDESK_FULL_EDITION_HOSTS : '';
        $current = strtolower((string) preg_replace('/:\d+$/', '', self::getCurrentDomain()));
        foreach (explode(',', strtolower($hosts)) as $host) {
            if (trim($host) !== '' && trim($host) === $current) {
                return true;
            }
        }
        return false;
    }

    public static function isModuleLicensed(string $moduleKey): bool
    {
        if (self::isFullEdition()) {
            $catalog = self::getModuleCatalog();
            if (isset($catalog[$moduleKey])) {
                return true;
            }
        }

        if (!self::isLicensed()) {
            return false;
        }

        $catalog = self::getModuleCatalog();
        if (!isset($catalog[$moduleKey])) {
            return false;
        }

        $all = self::readModuleLicenses();
        if (!isset($all[$moduleKey]) || !is_array($all[$moduleKey])) {
            return false;
        }

        $data = $all[$moduleKey];
        if (empty($data['key']) || empty($data['domain'])) {
            return false;
        }

        if (!self::domainMatches((string) $data['domain'], self::getCurrentDomain())) {
            return false;
        }

        $moduleProduct = (string) ($data['product'] ?? $catalog[$moduleKey]['product'] ?? '');

        return self::ensureRemoteLicenseValid(
            $data,
            $moduleProduct,
            static function (array $updated) use ($moduleKey, $all): void {
                $all[$moduleKey] = $updated;
                self::writeModuleLicenses($all);
            },
            static function () use ($moduleKey): void {
                self::revokeModuleLicense($moduleKey);
            }
        );
    }

    public static function getModuleTrialsFilePath(): string
    {
        return dirname(__DIR__) . '/config/module_trials.json';
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function readModuleTrials(): array
    {
        $file = self::getModuleTrialsFilePath();
        if (!is_readable($file)) {
            return [];
        }
        $decoded = json_decode((string) file_get_contents($file), true);
        return is_array($decoded) ? $decoded : [];
    }

    private static function writeModuleTrials(array $trials): bool
    {
        $file = self::getModuleTrialsFilePath();
        return @file_put_contents(
            $file,
            json_encode($trials, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)
        ) !== false;
    }

    public static function getModuleTrialDays(string $moduleKey): int
    {
        $catalog = self::getModuleCatalog();
        return max(1, (int) ($catalog[$moduleKey]['trial_days'] ?? 14));
    }

    /**
     * @return array{state:string,started_at?:string,expires_at?:string,days_left?:int,message?:string}
     */
    public static function getModuleTrialStatus(string $moduleKey): array
    {
        if (self::isModuleLicensed($moduleKey)) {
            return ['state' => 'licensed'];
        }

        $all = self::readModuleTrials();
        if (!isset($all[$moduleKey]) || !is_array($all[$moduleKey])) {
            return ['state' => 'none'];
        }

        $trial = $all[$moduleKey];
        if (!self::domainMatches((string) ($trial['domain'] ?? ''), self::getCurrentDomain())) {
            return ['state' => 'none'];
        }

        $expiresAt = (string) ($trial['expires_at'] ?? '');
        $expiresTs = strtotime($expiresAt);
        if ($expiresTs === false) {
            return ['state' => 'expired', 'started_at' => (string) ($trial['started_at'] ?? ''), 'expires_at' => $expiresAt];
        }

        $now = time();
        if ($now <= $expiresTs) {
            $daysLeft = (int) ceil(($expiresTs - $now) / 86400);
            return [
                'state' => 'active',
                'started_at' => (string) ($trial['started_at'] ?? ''),
                'expires_at' => $expiresAt,
                'days_left' => max(0, $daysLeft),
            ];
        }

        return [
            'state' => 'expired',
            'started_at' => (string) ($trial['started_at'] ?? ''),
            'expires_at' => $expiresAt,
            'message' => 'Der 14-tägige Testzeitraum ist abgelaufen.',
        ];
    }

    public static function isModuleTrialActive(string $moduleKey): bool
    {
        return self::getModuleTrialStatus($moduleKey)['state'] === 'active';
    }

    public static function isModuleAccessible(string $moduleKey): bool
    {
        if (self::isCoreModule($moduleKey)) {
            return true;
        }
        return self::isModuleLicensed($moduleKey) || self::isModuleTrialActive($moduleKey);
    }

    /**
     * @return array{status:string,message:string,expires_at?:string,days_left?:int}
     */
    public static function startModuleTrial(string $moduleKey, bool $allowWithoutMainLicense = false): array
    {
        $catalog = self::getModuleCatalog();
        if (!isset($catalog[$moduleKey])) {
            return ['status' => 'error', 'message' => 'Unbekanntes Modul.'];
        }

        if (!$allowWithoutMainLicense && !self::isLicensed()) {
            return ['status' => 'error', 'message' => 'Bitte zuerst die Hauptlizenz von MasterDesk Pro aktivieren.'];
        }

        if (self::isModuleLicensed($moduleKey)) {
            return ['status' => 'error', 'message' => 'Modul ist bereits lizenziert.'];
        }

        $status = self::getModuleTrialStatus($moduleKey);
        if ($status['state'] === 'active') {
            return [
                'status' => 'error',
                'message' => 'Testzeitraum läuft bereits (noch ' . (int) ($status['days_left'] ?? 0) . ' Tag(e)).',
            ];
        }
        if ($status['state'] === 'expired') {
            $price = (string) ($catalog[$moduleKey]['price_label'] ?? '699 € einmalig');
            return [
                'status' => 'error',
                'message' => 'Testzeitraum wurde bereits genutzt. Kauflizenz erforderlich (' . $price . ').',
            ];
        }

        $days = self::getModuleTrialDays($moduleKey);
        $started = time();
        $expires = $started + ($days * 86400);
        $trialData = [
            'module' => $moduleKey,
            'domain' => self::getCurrentDomain(),
            'started_at' => date('Y-m-d H:i:s', $started),
            'expires_at' => date('Y-m-d H:i:s', $expires),
        ];

        $all = self::readModuleTrials();
        $all[$moduleKey] = $trialData;
        if (!self::writeModuleTrials($all)) {
            return ['status' => 'error', 'message' => 'Testzeitraum konnte nicht gespeichert werden (config/ Schreibrechte).'];
        }

        return [
            'status' => 'success',
            'message' => 'Testzeitraum gestartet – ' . $days . ' Tage kostenlos.',
            'expires_at' => $trialData['expires_at'],
            'days_left' => $days,
        ];
    }

    /**
     * Testzeitraum zurücksetzen (Master-Benutzer), damit der Test erneut gestartet werden kann.
     *
     * @return array{status:string,message:string}
     */
    public static function resetModuleTrial(string $moduleKey): array
    {
        $catalog = self::getModuleCatalog();
        if (!isset($catalog[$moduleKey])) {
            return ['status' => 'error', 'message' => 'Unbekanntes Modul.'];
        }

        if (self::isModuleLicensed($moduleKey)) {
            return ['status' => 'error', 'message' => 'Modul ist lizenziert – Testzeitraum kann nicht zurückgesetzt werden.'];
        }

        $all = self::readModuleTrials();
        if (!isset($all[$moduleKey]) || !is_array($all[$moduleKey])) {
            return ['status' => 'error', 'message' => 'Kein Testzeitraum zum Zurücksetzen vorhanden.'];
        }

        unset($all[$moduleKey]);
        if (!self::writeModuleTrials($all)) {
            return ['status' => 'error', 'message' => 'Testzeitraum konnte nicht zurückgesetzt werden (config/ Schreibrechte).'];
        }

        $days = self::getModuleTrialDays($moduleKey);
        return [
            'status' => 'success',
            'message' => 'Testzeitraum zurückgesetzt – ' . $days . '-Tage-Test kann erneut gestartet werden.',
        ];
    }

    /**
     * @return array{status:string,message:string,customer?:string}
     */
    public static function activateModule(string $moduleKey, string $licenseKey): array
    {
        $catalog = self::getModuleCatalog();
        if (!isset($catalog[$moduleKey])) {
            return ['status' => 'error', 'message' => 'Unbekanntes Modul.'];
        }

        if (!self::isLicensed()) {
            return ['status' => 'error', 'message' => 'Bitte zuerst die Hauptlizenz von MasterDesk Pro aktivieren.'];
        }

        $licenseKey = self::normalizeLicenseKey($licenseKey);
        if ($licenseKey === '') {
            return ['status' => 'error', 'message' => 'Bitte einen Lizenzschlüssel eingeben.'];
        }

        if (!self::isValidLicenseKeyFormat($licenseKey)) {
            return [
                'status' => 'error',
                'message' => 'Ungültiges Lizenzschlüssel-Format. Erwartet: PRÄFIX-XXXX-XXXX-XXXX.',
            ];
        }

        $module = $catalog[$moduleKey];
        $domain = self::getCurrentDomain();
        $remote = self::postToLicenseServer([
            'license_key' => $licenseKey,
            'domain' => $domain,
            'product' => (string) $module['product'],
        ], 20);

        if (!$remote['ok']) {
            return ['status' => 'error', 'message' => 'Lizenz-Server nicht erreichbar. (' . $remote['error'] . ')'];
        }

        $result = json_decode((string) $remote['response'], true);
        if (!is_array($result)) {
            return ['status' => 'error', 'message' => 'Ungültige Antwort vom Lizenz-Server.'];
        }
        if (($result['status'] ?? '') !== 'success') {
            return [
                'status' => 'error',
                'message' => (string) ($result['message'] ?? 'Modul-Lizenz ungültig oder bereits vergeben.'),
            ];
        }

        $licenseData = [
            'key' => $licenseKey,
            'domain' => $domain,
            'product' => (string) $module['product'],
            'module' => $moduleKey,
            'label' => (string) $module['label'],
            'activated_at' => date('Y-m-d H:i:s'),
            'last_verified_at' => date('Y-m-d H:i:s'),
            'last_verify_status' => 'success',
            'customer' => (string) ($result['customer'] ?? ''),
        ];

        $all = self::readModuleLicenses();
        $all[$moduleKey] = $licenseData;
        if (!self::writeModuleLicenses($all)) {
            return ['status' => 'error', 'message' => 'Modul-Lizenz konnte nicht gespeichert werden (config/ Schreibrechte).'];
        }

        return [
            'status' => 'success',
            'message' => (string) ($result['message'] ?? 'Modul-Lizenz aktiviert.'),
            'customer' => $licenseData['customer'],
        ];
    }

    public static function deactivateModule(string $moduleKey): array
    {
        $catalog = self::getModuleCatalog();
        if (!isset($catalog[$moduleKey])) {
            return ['status' => 'error', 'message' => 'Unbekanntes Modul.'];
        }

        $all = self::readModuleLicenses();
        if (!isset($all[$moduleKey])) {
            return ['status' => 'error', 'message' => 'Keine gespeicherte Modul-Lizenz.'];
        }

        unset($all[$moduleKey]);
        if (!self::writeModuleLicenses($all)) {
            return ['status' => 'error', 'message' => 'Lizenz konnte nicht entfernt werden.'];
        }

        return ['status' => 'success', 'message' => 'Modul-Lizenz entfernt.'];
    }

    /**
     * @return array{label:string,contact_email:string,contact_url:string}|null
     */
    public static function getModuleInfo(string $moduleKey): ?array
    {
        $catalog = self::getModuleCatalog();
        return $catalog[$moduleKey] ?? null;
    }

    /**
     * Katalog-Schlüssel zum aktuellen Request, oder null (keine Zusatzlizenz nötig).
     */
    public static function catalogKeyFromRequest(): ?string
    {
        $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
        $base = basename($script);
        if ($base === 'license.php') {
            return null;
        }
        if (!preg_match('~/modules/([^/]+)/~', $script, $m)) {
            return null;
        }
        $dir = (string) $m[1];
        if ($dir === 'addons' || $dir === 'offers') {
            return null;
        }

        if ($dir === 'projects' && (strpos($base, 'calendar') === 0)) {
            return 'calendar';
        }
        if ($dir === 'crm_suite' && in_array($base, ['pipeline.php', 'appointments.php'], true)) {
            return null;
        }
        if ($dir === 'field_app' && class_exists('Auth') && Auth::isFieldAppOnlyUser()) {
            return null;
        }

        $map = [
            'crm_tasks' => 'leads',
            'time' => 'mobile_time',
            'shop' => 'pool_shop',
        ];
        $key = $map[$dir] ?? $dir;
        if (self::isCoreModule($key)) {
            return null;
        }
        $catalog = self::getModuleCatalog();
        return isset($catalog[$key]) ? $key : null;
    }

    public static function licensePageHref(string $moduleKey): string
    {
        return 'modules/' . $moduleKey . '/license.php';
    }

    public static function enforceModule(string $moduleKey): void
    {
        if (self::isModuleAccessible($moduleKey)) {
            return;
        }

        $trialStatus = self::getModuleTrialStatus($moduleKey);
        $info = self::getModuleInfo($moduleKey);
        $priceLabel = is_array($info) ? (string) ($info['price_label'] ?? '699 € einmalig') : '699 € einmalig';

        if (self::isApiRequest()) {
            http_response_code(402);
            header('Content-Type: application/json; charset=UTF-8');
            echo json_encode([
                'status' => 'module_license_required',
                'module' => $moduleKey,
                'message' => $trialStatus['state'] === 'expired'
                    ? 'Testzeitraum abgelaufen. Kauflizenz erforderlich (' . $priceLabel . ').'
                    : 'Für dieses Modul ist eine gültige Lizenz oder ein Testzeitraum erforderlich.',
                'contact_email' => $info['contact_email'] ?? 'office@codekreativ.at',
                'price_label' => $priceLabel,
                'trial_state' => $trialStatus['state'],
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
        $base = basename($script);
        if ($base === 'license.php') {
            return;
        }

        if (preg_match('~/modules/([^/]+)/~', $script, $m)) {
            $currentDir = (string) $m[1];
            if ($currentDir === $moduleKey) {
                header('Location: license.php');
                exit;
            }
            header('Location: ../' . rawurlencode($moduleKey) . '/license.php');
            exit;
        }

        header('Location: modules/' . rawurlencode($moduleKey) . '/license.php');
        exit;
    }
}
