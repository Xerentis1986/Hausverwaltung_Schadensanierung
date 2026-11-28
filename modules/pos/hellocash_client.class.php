<?php
/**
 * HelloCash REST API Client (Bearer Token)
 */

require_once __DIR__ . '/pos_settings.class.php';

class HelloCashClient
{
    private string $baseUrl;
    private string $token;
    private int $requestCount = 0;
    private int $windowStart = 0;

    public function __construct(?string $token = null, ?string $baseUrl = null)
    {
        $this->token = $token ?? PosSettings::getApiToken();
        $this->baseUrl = rtrim($baseUrl ?? PosSettings::getBaseUrl(), '/');
    }

    public function isConfigured(): bool
    {
        return $this->token !== '';
    }

    public function testConnection(): array
    {
        $res = $this->get('/employees');
        if (!empty($res['error'])) {
            return ['success' => false, 'message' => self::mapError($res)];
        }
        return ['success' => true, 'message' => 'Verbindung erfolgreich.', 'data' => $res];
    }

    public function getEmployees(): array
    {
        return $this->get('/employees');
    }

    public function getPaymentMethods(): array
    {
        return $this->get('/payment-methods');
    }

    public function getArticles(array $query = []): array
    {
        return $this->get('/articles', $query);
    }

    public function getArticle(int $id): array
    {
        return $this->get('/articles/' . $id);
    }

    public function createOrUpdateArticle(array $body): array
    {
        return $this->post('/articles', $body);
    }

    public function getInvoices(array $query = []): array
    {
        return $this->get('/invoices', $query);
    }

    public function getInvoice(int $id): array
    {
        return $this->get('/invoices/' . $id);
    }

    public function createInvoice(array $body): array
    {
        return $this->post('/invoices', $body);
    }

    public function cancelInvoice(int $id, array $body = []): array
    {
        return $this->post('/invoices/' . $id . '/cancel', $body);
    }

    public function getInvoicePdf(int $id, array $query = []): array
    {
        if (!array_key_exists('cancellation', $query)) {
            $query['cancellation'] = false;
        }
        if (!array_key_exists('locale', $query)) {
            $query['locale'] = PosSettings::getPdfLocale();
        }

        $url = $this->baseUrl . '/invoices/' . $id . '/pdf';
        if ($query !== []) {
            $url .= '?' . http_build_query($query);
        }

        $attempts = [];
        $cancellationValues = [$query['cancellation']];
        if ($query['cancellation'] === false) {
            $cancellationValues[] = true;
        }

        foreach ($cancellationValues as $cancellation) {
            $attemptUrl = $this->baseUrl . '/invoices/' . $id . '/pdf?' . http_build_query([
                'cancellation' => $cancellation,
                'locale' => $query['locale'],
            ]);

            $this->throttle();
            $jsonResponse = $this->requestOnceRaw('GET', $attemptUrl, [], 'application/json', true);
            $attempts[] = $jsonResponse;

            if (!empty($jsonResponse['error'])) {
                continue;
            }
            if (self::containsPdfData($jsonResponse)) {
                return $jsonResponse;
            }
        }

        $this->throttle();
        $binaryResponse = $this->requestOnceRaw('GET', $url, [], 'application/pdf', true);
        if (empty($binaryResponse['error']) && self::containsPdfData($binaryResponse)) {
            return $binaryResponse;
        }

        foreach ($attempts as $attempt) {
            if (!empty($attempt['error'])) {
                return $attempt;
            }
        }

        return [
            'error' => 'Kein PDF für Beleg #' . $id . ' erhalten.',
            'http_code' => $binaryResponse['http_code'] ?? 0,
            'content_type' => $binaryResponse['content_type'] ?? '',
        ];
    }

    public static function containsPdfData(array $response): bool
    {
        if (self::extractPdfBinary($response) !== null) {
            return true;
        }

        return self::extractPdfUrl($response) !== null;
    }

    public static function extractPdfBinary(array $response): ?string
    {
        if (!empty($response['raw']) && is_string($response['raw'])) {
            $fromRaw = self::decodePdfPayload($response['raw']);
            if ($fromRaw !== null) {
                return $fromRaw;
            }
        }

        $json = is_array($response['json'] ?? null) ? $response['json'] : $response;
        foreach (['pdf_base64_encoded', 'pdf', 'invoice_pdf', 'file', 'data', 'content', 'document'] as $key) {
            if (empty($json[$key]) || !is_string($json[$key])) {
                continue;
            }
            $decoded = self::decodePdfPayload($json[$key]);
            if ($decoded !== null) {
                return $decoded;
            }
        }

        return null;
    }

    private static function decodePdfPayload(string $value): ?string
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }

        if (self::isPdfBinary($value)) {
            return $value;
        }

        if (str_contains($value, ',')) {
            $parts = explode(',', $value, 2);
            if (count($parts) === 2 && stripos($parts[0], 'base64') !== false) {
                $value = $parts[1];
            }
        }

        $clean = preg_replace('/\s+/', '', $value);
        if ($clean === '') {
            return null;
        }

        $decoded = base64_decode($clean, true);
        if ($decoded !== false && self::isPdfBinary($decoded)) {
            return $decoded;
        }

        return null;
    }

    public static function extractPdfUrl(array $response): ?string
    {
        $json = is_array($response['json'] ?? null) ? $response['json'] : $response;
        foreach (['pdf_url', 'url', 'download_url'] as $key) {
            if (!empty($json[$key]) && is_string($json[$key])) {
                return $json[$key];
            }
        }
        return null;
    }

    private static function isPdfBinary(string $data): bool
    {
        return $data !== '' && strncmp($data, '%PDF', 4) === 0;
    }

    /**
     * Nicht in der HelloCash-API dokumentiert – liefert „unknown endpoint“.
     * Kassabuch-Daten kommen aus lokalen POS-Belegen (PosService::getHelloCashCashBook).
     */
    public function getCashBook(array $query = []): array
    {
        return $this->get('/cashbook', $query);
    }

    /**
     * @deprecated HelloCash-API-Endpunkt nicht verfügbar
     */
    public function getCashBookSaldo(array $query = []): array
    {
        return $this->get('/cashbook/saldo', $query);
    }

    private function get(string $path, array $query = []): array
    {
        $url = $this->baseUrl . $path;
        if ($query !== []) {
            $url .= '?' . http_build_query($query);
        }
        return $this->request('GET', $url);
    }

    private function post(string $path, array $body = []): array
    {
        return $this->request('POST', $this->baseUrl . $path, $body);
    }

    private function requestWithRetry(string $method, string $url, array $body, int $attempt): array
    {
        if ($attempt > 3) {
            return ['error' => 'HelloCash: Rate-Limit/Serverfehler nach mehreren Versuchen.'];
        }
        usleep((int) (500000 * $attempt));
        $this->throttle();
        return $this->requestOnce($method, $url, $body, false);
    }

    private function request(string $method, string $url, array $body = []): array
    {
        $this->throttle();
        return $this->requestOnce($method, $url, $body, true);
    }

    /**
     * @return array{raw?:string,json?:array,error?:string,http_code?:int,content_type?:string}
     */
    private function requestOnceRaw(string $method, string $url, array $body, string $accept, bool $allowRetry): array
    {
        if ($this->token === '') {
            return ['error' => 'HelloCash API-Token fehlt. Bitte in den Einstellungen hinterlegen.'];
        }

        $ch = curl_init($url);
        $headers = [
            'Authorization: Bearer ' . $this->token,
            'Accept: ' . $accept,
        ];
        if ($method === 'POST') {
            $headers[] = 'Content-Type: application/json';
        }
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_TIMEOUT => 45,
            CURLOPT_CONNECTTIMEOUT => 15,
        ]);
        if ($method === 'POST' && $body !== []) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_UNICODE));
        }

        $raw = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $contentType = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
        $curlErr = curl_error($ch);
        unset($ch);

        if ($allowRetry && ($httpCode === 429 || ($httpCode >= 500 && $httpCode < 600))) {
            return $this->requestWithRetryRaw($method, $url, $body, $accept, 1);
        }

        if ($raw === false) {
            return ['error' => 'Netzwerkfehler: ' . ($curlErr ?: 'Unbekannt')];
        }

        if ($httpCode >= 400) {
            $decoded = json_decode((string) $raw, true);
            if (is_array($decoded)) {
                $message = (string) ($decoded['error'] ?? $decoded['message'] ?? ('HTTP ' . $httpCode));
                return [
                    'error' => $message,
                    'json' => $decoded,
                    'raw' => (string) $raw,
                    'http_code' => $httpCode,
                    'content_type' => $contentType,
                ];
            }
            return [
                'error' => 'HTTP ' . $httpCode . ': ' . trim((string) $raw),
                'raw' => (string) $raw,
                'http_code' => $httpCode,
                'content_type' => $contentType,
            ];
        }

        if (self::isPdfBinary((string) $raw) || stripos($contentType, 'application/pdf') !== false) {
            return [
                'raw' => (string) $raw,
                'http_code' => $httpCode,
                'content_type' => $contentType,
            ];
        }

        $decoded = json_decode((string) $raw, true);
        if (is_array($decoded)) {
            $result = $decoded;
            $result['json'] = $decoded;
            $result['http_code'] = $httpCode;
            $result['content_type'] = $contentType;
            if (!empty($decoded['error'])) {
                $result['error'] = (string) $decoded['error'];
            }
            return $result;
        }

        return [
            'raw' => (string) $raw,
            'http_code' => $httpCode,
            'content_type' => $contentType,
        ];
    }

    private function requestWithRetryRaw(string $method, string $url, array $body, string $accept, int $attempt): array
    {
        if ($attempt > 3) {
            return ['error' => 'HelloCash: Rate-Limit/Serverfehler nach mehreren Versuchen.'];
        }
        usleep((int) (500000 * $attempt));
        $this->throttle();
        return $this->requestOnceRaw($method, $url, $body, $accept, false);
    }

    private function requestOnce(string $method, string $url, array $body, bool $allowRetry): array
    {
        if ($this->token === '') {
            return ['error' => 'HelloCash API-Token fehlt. Bitte in den Einstellungen hinterlegen.'];
        }

        $ch = curl_init($url);
        $headers = [
            'Authorization: Bearer ' . $this->token,
            'Accept: application/json',
            'Content-Type: application/json',
        ];
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_TIMEOUT => 45,
            CURLOPT_CONNECTTIMEOUT => 15,
        ]);
        if ($method === 'POST' && $body !== []) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_UNICODE));
        }

        $raw = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = curl_error($ch);
        unset($ch);

        if ($allowRetry && ($httpCode === 429 || ($httpCode >= 500 && $httpCode < 600))) {
            return $this->requestWithRetry($method, $url, $body, 1);
        }

        if ($raw === false) {
            return ['error' => 'Netzwerkfehler: ' . ($curlErr ?: 'Unbekannt')];
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            if ($httpCode >= 400) {
                return ['error' => 'HTTP ' . $httpCode . ': ' . trim($raw), 'raw' => $raw, 'http_code' => $httpCode];
            }
            return ['raw' => $raw, 'http_code' => $httpCode];
        }

        if ($httpCode >= 400) {
            $decoded['error'] = $decoded['error'] ?? ('HTTP ' . $httpCode);
        }

        return $decoded;
    }

    private function throttle(): void
    {
        $now = time();
        if ($this->windowStart === 0 || ($now - $this->windowStart) >= 60) {
            $this->windowStart = $now;
            $this->requestCount = 0;
        }
        $this->requestCount++;
        if ($this->requestCount > 55) {
            $sleep = max(1, 60 - ($now - $this->windowStart));
            sleep($sleep);
            $this->windowStart = time();
            $this->requestCount = 1;
        }
    }

    public static function mapError(array $response): string
    {
        if (!empty($response['error']) && is_string($response['error'])) {
            $msg = $response['error'];
            if (stripos($msg, 'Unauthorized') !== false || stripos($msg, '401') !== false) {
                return 'HelloCash: Ungültiger API-Token.';
            }
            if (stripos($msg, 'rate') !== false) {
                return 'HelloCash: Rate-Limit erreicht. Bitte kurz warten.';
            }
            if (stripos($msg, 'HelloCash:') === 0) {
                return $msg;
            }
            return 'HelloCash: ' . $msg;
        }
        return 'HelloCash: Unbekannter Fehler.';
    }
}
