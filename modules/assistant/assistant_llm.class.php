<?php
/**
 * OpenAI-kompatibler LLM-Client mit Tool-/Function-Calling
 */
declare(strict_types=1);

require_once __DIR__ . '/assistant_settings.class.php';

class AssistantLlm
{
    /**
     * True wenn Helix aktiv ist und ein gültiger API-Key in den Settings liegt
     * (General-Chat + Tool-Calling möglich). Badge „KI aktiv“ nutzt denselben Check.
     */
    public static function isConfigured(): bool
    {
        return AssistantSettings::isEnabled() && AssistantSettings::hasLlm();
    }

    /**
     * Minimaler Auth-/Verbindungstest (kein Speichern).
     * Primär: GET {base}/models – einfacher Auth-Check ohne Chat-Kosten.
     * API-Keys werden nicht geloggt.
     *
     * @return array{ok:bool,message:string,model?:string,http?:int,clear_scope_recommended?:bool}
     */
    public static function testConnection(
        ?string $apiKey = null,
        ?string $baseUrl = null,
        ?string $model = null,
        ?string $projectId = null,
        ?string $orgId = null
    ): array {
        $formRaw = $apiKey !== null ? (string) $apiKey : '';
        $formAnalysis = AssistantSettings::analyzeApiKey($formRaw);
        $fromForm = (string) ($formAnalysis['key'] ?? '');

        $stored = AssistantSettings::getApiKey();
        $storedLast4 = $stored !== '' ? AssistantSettings::apiKeyLast4($stored) : '';

        $usedStored = false;
        if ($fromForm !== '') {
            $key = $fromForm;
            $activeAnalysis = $formAnalysis;
        } else {
            $key = $stored;
            $usedStored = $key !== '';
            $activeAnalysis = $usedStored
                ? AssistantSettings::analyzeApiKey($stored)
                : $formAnalysis;
        }

        $baseRaw = $baseUrl !== null && trim($baseUrl) !== '' ? $baseUrl : AssistantSettings::getBaseUrl();
        $base = AssistantSettings::normalizeBaseUrl((string) $baseRaw);
        $mdl = trim((string) ($model !== null && trim($model) !== '' ? $model : AssistantSettings::getModel()));
        if ($mdl === '') {
            $mdl = 'gpt-4o-mini';
        }

        $proj = $projectId !== null
            ? AssistantSettings::normalizeScopeId($projectId, 'proj_')
            : AssistantSettings::getProjectId();
        $org = $orgId !== null
            ? AssistantSettings::normalizeScopeId($orgId, 'org-')
            : AssistantSettings::getOrganizationId();
        $proj = trim($proj);
        $org = trim($org);

        if ($key === '') {
            if (AssistantSettings::isOllama()
                || stripos($base, '11434') !== false
                || stripos($base, 'ollama') !== false
            ) {
                $key = AssistantSettings::OLLAMA_PLACEHOLDER_KEY;
            } else {
                return [
                    'ok' => false,
                    'message' => 'Kein API-Key gespeichert. Neuen Key einfügen, speichern, dann testen'
                        . ' (leeres Formularfeld = gespeicherter Key).',
                ];
            }
        }

        $srcLabel = self::keySourceLabel($usedStored, (string) ($activeAnalysis['suffix4'] ?? ''));
        $diagLine = 'Diagnose: ' . (string) ($activeAnalysis['diagnose'] ?? '');
        $storedWarn = '';
        if ($usedStored && $storedLast4 !== '') {
            $storedWarn = ' WARNUNG: Formularfeld war leer – es wird der gespeicherte Key (…'
                . $storedLast4 . ') verwendet, nicht ein neuer Key aus dem Dashboard.'
                . ' Zum Ersetzen: alten Key entfernen oder neuen Key einfügen und speichern.';
        } elseif (!$usedStored && $stored !== '' && $fromForm !== $stored) {
            $storedWarn = ' Hinweis: Formular-Key (…' . ($activeAnalysis['suffix4'] ?? '')
                . ') ≠ gespeicherter Key (…' . $storedLast4 . ').'
                . ' Getestet wird der Formular-Key (noch nicht gespeichert, außer du hast gerade gespeichert).';
        }

        // Auth-Test: GET /models (kein Chat-Body, klarer 401 vs. Modellfehler)
        $url = $base . '/models';
        $proxyHint = self::detectProxyHint();
        $isProjKey = str_starts_with($key, 'sk-proj-');
        $hasScope = ($proj !== '' || $org !== '');

        // sk-proj- + Project/Org gesetzt: zuerst ohne Scope-Header (falsche IDs → 401)
        if ($isProjKey && $hasScope) {
            $bare = self::runModelsAuthRequest($url, $key, '', '', $proxyHint);
            if ($bare['ok']) {
                return [
                    'ok' => true,
                    'message' => 'Key OK via GET /models (' . $srcLabel . ') – ohne Project/Org-Header.'
                        . ' Bitte Project-ID und Organization-ID leeren und speichern.'
                        . ' Base: ' . $base . '. Gewähltes Modell: ' . $mdl . '.'
                        . ' ' . $diagLine . $storedWarn,
                    'model' => $mdl,
                    'http' => $bare['http'],
                    'clear_scope_recommended' => true,
                ];
            }
        }

        $primary = self::runModelsAuthRequest($url, $key, $proj, $org, $proxyHint);

        if (!$primary['transport_ok']) {
            $proxyMsg = $proxyHint !== '' ? ' Proxy erkannt (' . $proxyHint . ') – ggf. Authorization-Header blockiert.' : '';
            return [
                'ok' => false,
                'message' => 'Netzwerkfehler: API nicht erreichbar (Timeout, DNS, TLS oder OpenSSL).'
                    . ' URL: ' . ($primary['effective'] !== '' ? $primary['effective'] : $url) . '.'
                    . ($primary['errstr'] !== '' ? ' cURL: ' . mb_substr($primary['errstr'], 0, 120) : '')
                    . $proxyMsg . ' (' . $srcLabel . ') ' . $diagLine,
                'http' => $primary['http'],
            ];
        }

        if ($primary['ok']) {
            return [
                'ok' => true,
                'message' => self::formatModelsSuccessMessage(
                    $primary['body'],
                    $usedStored,
                    $base,
                    $mdl,
                    (string) ($activeAnalysis['suffix4'] ?? ''),
                    $diagLine . $storedWarn
                ),
                'model' => $mdl,
                'http' => $primary['http'],
            ];
        }

        // 401 mit Scope-Headern: Retry ohne Project/Org
        if ($hasScope && ($primary['http'] === 401 || self::bodyLooksLikeInvalidApiKey($primary['body']))) {
            $retry = self::runModelsAuthRequest($url, $key, '', '', $proxyHint);
            if ($retry['ok']) {
                return [
                    'ok' => true,
                    'message' => 'Key OK via GET /models (' . $srcLabel . ') – Retry ohne Project/Org-Header erfolgreich.'
                        . ' Bitte Project-ID und Organization-ID leeren und speichern.'
                        . ' Base: ' . $base . '. Gewähltes Modell: ' . $mdl . '.'
                        . ' ' . $diagLine . $storedWarn,
                    'model' => $mdl,
                    'http' => $retry['http'],
                    'clear_scope_recommended' => true,
                ];
            }
        }

        $failMsg = self::friendlyHttpError(
            $primary['http'],
            $primary['body'],
            $key,
            $base,
            $usedStored,
            $proj,
            $org,
            (string) ($activeAnalysis['suffix4'] ?? ''),
            $diagLine . $storedWarn
        );

        // Formular ≠ Speicher: bei 401 auch den anderen Key testen
        if (
            !$usedStored
            && $fromForm !== ''
            && $stored !== ''
            && $fromForm !== $stored
            && ($primary['http'] === 401 || self::bodyLooksLikeInvalidApiKey($primary['body']))
        ) {
            $alt = self::runModelsAuthRequest($url, $stored, '', '', $proxyHint);
            $altLabel = self::keySourceLabel(true, $storedLast4);
            if ($alt['ok']) {
                return [
                    'ok' => true,
                    'message' => 'Formular-Key (…' . ($activeAnalysis['suffix4'] ?? '') . ') abgelehnt,'
                        . ' aber gespeicherter Key OK (' . $altLabel . ').'
                        . ' Speichere den neuen Formular-Key oder entferne den alten.'
                        . ' ' . $diagLine,
                    'model' => $mdl,
                    'http' => $alt['http'],
                ];
            }
            $failMsg .= ' Zusätzlich getestet: ' . $altLabel . ' → ebenfalls HTTP '
                . (int) $alt['http'] . '.';
        } elseif (
            $usedStored
            && $fromForm === ''
            && ($primary['http'] === 401 || self::bodyLooksLikeInvalidApiKey($primary['body']))
        ) {
            $failMsg .= ' Tipp: API-Key entfernen → neuen Key (Dashboard last 4 prüfen) einfügen → speichern'
                . ' → Status muss die neuen last 4 zeigen → erneut testen.';
        }

        return [
            'ok' => false,
            'message' => $failMsg,
            'http' => $primary['http'],
        ];
    }

    private static function keySourceLabel(bool $usedStored, string $last4): string
    {
        $src = $usedStored ? 'Key aus Speicher' : 'Key aus Formular';
        if ($last4 !== '') {
            $src .= ' …' . $last4;
        }
        return $src;
    }

    /**
     * GET /models Auth-Request.
     *
     * @return array{ok:bool,transport_ok:bool,http:int,body:string,errstr:string,effective:string,errno:int}
     */
    private static function runModelsAuthRequest(
        string $url,
        string $key,
        string $proj,
        string $org,
        string $proxyHint
    ): array {
        $headers = AssistantSettings::buildAuthHeaders($key, $proj, $org);
        // GET braucht kein Content-Type/JSON-Body
        $headers = array_values(array_filter(
            $headers,
            static fn(string $h): bool => !str_starts_with(strtolower($h), 'content-type:')
        ));

        $ch = curl_init($url);
        if ($ch === false) {
            return [
                'ok' => false,
                'transport_ok' => false,
                'http' => 0,
                'body' => '',
                'errstr' => 'cURL init fehlgeschlagen',
                'effective' => $url,
                'errno' => -1,
            ];
        }

        curl_setopt_array($ch, [
            CURLOPT_HTTPGET => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_TIMEOUT => 25,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_FOLLOWLOCATION => false,
        ]);

        $body = curl_exec($ch);
        $errno = curl_errno($ch);
        $errstr = curl_error($ch);
        $http = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $effective = (string) curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);

        error_log(
            'Assistant LLM auth-test: url=' . $url
            . ' http=' . $http
            . ' errno=' . $errno
            . ' key=' . AssistantSettings::describeApiKey($key)
            . ' project_header=' . ($proj !== '' ? 'yes' : 'no')
            . ' org_header=' . ($org !== '' ? 'yes' : 'no')
            . ($proxyHint !== '' ? ' proxy=' . $proxyHint : '')
        );

        $transportOk = ($errno === 0 && is_string($body) && $body !== '');
        if (!$transportOk) {
            error_log('Assistant LLM test cURL errno=' . $errno . ' err=' . $errstr . ' http=' . $http);
        }

        return [
            'ok' => $transportOk && $http >= 200 && $http < 300,
            'transport_ok' => $transportOk,
            'http' => $http,
            'body' => is_string($body) ? $body : '',
            'errstr' => $errstr,
            'effective' => $effective,
            'errno' => $errno,
        ];
    }

    private static function formatModelsSuccessMessage(
        string $body,
        bool $usedStored,
        string $base,
        string $mdl,
        string $last4 = '',
        string $extra = ''
    ): string {
        $decoded = json_decode($body, true);
        $src = self::keySourceLabel($usedStored, $last4);
        $modelHint = $mdl;
        if (is_array($decoded) && !empty($decoded['data']) && is_array($decoded['data'])) {
            foreach ($decoded['data'] as $row) {
                if (is_array($row) && (string) ($row['id'] ?? '') === $mdl) {
                    $modelHint = $mdl . ' (in /models gelistet)';
                    break;
                }
            }
        }
        return 'Auth OK via GET /models (' . $src . '). Base: ' . $base
            . '. Gewähltes Modell: ' . $modelHint . '.'
            . ($extra !== '' ? ' ' . $extra : '');
    }

    private static function bodyLooksLikeInvalidApiKey(string $body): bool
    {
        $snippet = mb_strtolower(mb_substr($body, 0, 800));
        $decoded = json_decode($body, true);
        if (is_array($decoded)) {
            $err = $decoded['error'] ?? null;
            if (is_array($err)) {
                $code = (string) ($err['code'] ?? '');
                $type = (string) ($err['type'] ?? '');
                if ($code === 'invalid_api_key') {
                    return true;
                }
                if ($type === 'invalid_request_error' && str_contains($snippet, 'incorrect api key')) {
                    return true;
                }
            }
        }
        return str_contains($snippet, 'incorrect api key');
    }

    private static function detectProxyHint(): string
    {
        foreach (['HTTPS_PROXY', 'HTTP_PROXY', 'https_proxy', 'http_proxy', 'ALL_PROXY', 'all_proxy'] as $env) {
            $v = getenv($env);
            if (is_string($v) && trim($v) !== '') {
                // Host ohne Credentials
                $host = preg_replace('#^\w+://([^@]+@)?#', '', trim($v)) ?? trim($v);
                return $env . '=' . mb_substr($host, 0, 80);
            }
        }
        return '';
    }

    /**
     * OpenAI-Fehlertext bereinigen (keine Keys spiegeln).
     */
    private static function sanitizeApiMessage(string $msg): string
    {
        $msg = preg_replace('/sk-[A-Za-z0-9_\-]{8,}/', 'sk-…', $msg) ?? $msg;
        $msg = preg_replace('/\bproj_[A-Za-z0-9]+/', 'proj_…', $msg) ?? $msg;
        $msg = preg_replace('/\borg-[A-Za-z0-9]+/', 'org-…', $msg) ?? $msg;
        $msg = preg_replace('/\s+/u', ' ', trim($msg)) ?? trim($msg);
        return mb_substr($msg, 0, 280);
    }

    private static function friendlyHttpError(
        int $http,
        string $body,
        string $key = '',
        string $base = '',
        bool $usedStored = false,
        string $projectId = '',
        string $orgId = '',
        string $last4 = '',
        string $extra = ''
    ): string {
        $snippet = mb_strtolower(mb_substr($body, 0, 800));
        $apiCode = '';
        $apiType = '';
        $apiMsg = '';
        $decoded = json_decode($body, true);
        if (is_array($decoded)) {
            $err = $decoded['error'] ?? null;
            if (is_array($err)) {
                $apiCode = (string) ($err['code'] ?? '');
                $apiType = (string) ($err['type'] ?? '');
                $apiMsg = self::sanitizeApiMessage((string) ($err['message'] ?? ''));
            }
        }

        if ($last4 === '' && $key !== '') {
            $last4 = AssistantSettings::apiKeyLast4($key);
        }
        $src = self::keySourceLabel($usedStored, $last4);
        $keyMeta = $key !== '' ? AssistantSettings::describeApiKey($key) : 'leer';
        $scope = [];
        if ($projectId !== '') {
            $scope[] = 'OpenAI-Project gesetzt';
        }
        if ($orgId !== '') {
            $scope[] = 'OpenAI-Organization gesetzt';
        }
        $scopeTxt = $scope !== [] ? ' · ' . implode(', ', $scope) : ' · keine Project/Org-Header';

        $openaiDetail = '';
        if ($apiMsg !== '') {
            $openaiDetail = ' OpenAI: „' . $apiMsg . '“';
            if ($apiCode !== '' || $apiType !== '') {
                $openaiDetail .= ' [' . trim($apiType . '/' . $apiCode, '/') . ']';
            }
        }

        error_log('Assistant LLM test HTTP ' . $http . ' base=' . $base
            . ' code=' . $apiCode . ' type=' . $apiType
            . ' msg=' . mb_substr($apiMsg, 0, 200));

        if ($http === 401 || $apiCode === 'invalid_api_key'
            || ($apiType === 'invalid_request_error' && str_contains($snippet, 'incorrect api key'))) {
            $hint = ' Key im Dashboard prüfen (last 4 müssen zu …' . ($last4 !== '' ? $last4 : '?')
                . ' passen; nicht widerrufen).';
            if ($projectId !== '' || $orgId !== '') {
                $hint .= ' Project/Org-Header sind gesetzt – Felder leeren, speichern, erneut testen.';
            }
            if ($usedStored) {
                $hint .= ' Gespeicherter Key ist vermutlich alt – entfernen und neuen speichern.';
            }
            return 'Ungültiger oder widerrufener API-Key (HTTP 401, ' . $src . ': ' . $keyMeta . $scopeTxt . ').'
                . $openaiDetail . $hint
                . ($extra !== '' ? ' ' . $extra : '');
        }
        if ($http === 403 || str_contains($snippet, 'mismatched_project')) {
            return 'Zugriff verweigert (HTTP 403). Key-Berechtigung, Organisation oder Project-Zugriff prüfen.'
                . $openaiDetail . $scopeTxt . '. (' . $src . ')'
                . ($extra !== '' ? ' ' . $extra : '');
        }
        if ($apiCode === 'insufficient_quota' || $apiType === 'insufficient_quota' || str_contains($snippet, 'insufficient_quota')) {
            return 'Billing/Kontingent erschöpft (insufficient_quota). OpenAI-Guthaben & Zahlungsart prüfen – das ist kein ungültiger Key.'
                . $openaiDetail . ' (' . $src . ')';
        }
        if ($http === 429) {
            return 'Rate-Limit (HTTP 429). Kurz warten oder Limits/Usage prüfen – oft kein Key-Problem.'
                . $openaiDetail . ' (' . $src . ')';
        }
        if ($http === 404) {
            return 'Endpoint nicht gefunden (HTTP 404). Base-URL prüfen (aktuell: ' . $base
                . ' – bei OpenAI exakt https://api.openai.com/v1, Test-URL: ' . $base . '/models).'
                . $openaiDetail;
        }
        if ($http === 400 && (str_contains($snippet, 'model') || $apiCode === 'model_not_found')) {
            return 'Modell ungültig oder nicht verfügbar. Modellnamen prüfen.' . $openaiDetail;
        }

        return 'LLM-Fehler (HTTP ' . $http . ')' . ($openaiDetail !== '' ? ' –' . $openaiDetail : '')
            . ' (' . $src . ')'
            . ($extra !== '' ? ' ' . $extra : '');
    }

    /**
     * @param list<array<string,mixed>> $messages
     * @param list<array<string,mixed>> $tools OpenAI tools schema
     * @return array{ok:bool,message?:string,content?:?string,tool_calls?:list<array<string,mixed>>,raw?:array<string,mixed>}
     */
    public static function chat(array $messages, array $tools = [], float $temperature = 0.2, bool $jsonObject = false): array
    {
        if (!self::isConfigured()) {
            return ['ok' => false, 'message' => AssistantSettings::isOllama()
                ? 'Ollama ist nicht erreichbar konfiguriert (Provider + HTTPS-Base-URL prüfen).'
                : 'Kein API-Key konfiguriert.'];
        }

        $payload = [
            'model' => AssistantSettings::getModel(),
            'temperature' => $temperature,
            'messages' => $messages,
        ];
        if ($jsonObject && $tools === []) {
            $payload['response_format'] = ['type' => 'json_object'];
            // Helix auf dem vServer ist auf 120 Ausgabetokens begrenzt. Ein Beleg-JSON braucht mehr.
            $payload['max_tokens'] = 500;
        }
        if ($tools !== []) {
            $payload['tools'] = $tools;
            $payload['tool_choice'] = 'auto';
        }

        $url = AssistantSettings::getBaseUrl() . '/chat/completions';
        $ch = curl_init($url);
        if ($ch === false) {
            return ['ok' => false, 'message' => 'cURL nicht verfügbar.'];
        }

        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => AssistantSettings::buildAuthHeaders(),
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
            CURLOPT_TIMEOUT => AssistantSettings::llmTimeoutSeconds(),
            CURLOPT_CONNECTTIMEOUT => 15,
        ]);

        $body = curl_exec($ch);
        $errno = curl_errno($ch);
        $http = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $errstr = curl_error($ch);

        if ($errno !== 0 || !is_string($body) || $body === '') {
            error_log('Assistant LLM cURL: ' . $errstr);
            return ['ok' => false, 'message' => 'LLM-Verbindung fehlgeschlagen.'];
        }
        if ($jsonObject && $http === 400) {
            return self::chat($messages, $tools, $temperature, false);
        }
        if ($http < 200 || $http >= 300) {
            $detail = self::friendlyHttpError(
                $http,
                $body,
                AssistantSettings::getApiKey(),
                AssistantSettings::getBaseUrl(),
                true,
                AssistantSettings::getProjectId(),
                AssistantSettings::getOrganizationId()
            );
            error_log('Assistant LLM HTTP ' . $http . ': ' . mb_substr($body, 0, 500));
            return ['ok' => false, 'message' => $detail];
        }

        $decoded = json_decode($body, true);
        if (!is_array($decoded)) {
            return ['ok' => false, 'message' => 'Ungültige LLM-Antwort.'];
        }

        $choice = $decoded['choices'][0]['message'] ?? null;
        if (!is_array($choice)) {
            return ['ok' => false, 'message' => 'Leere LLM-Antwort.'];
        }

        $toolCalls = [];
        if (!empty($choice['tool_calls']) && is_array($choice['tool_calls'])) {
            foreach ($choice['tool_calls'] as $tc) {
                if (!is_array($tc)) {
                    continue;
                }
                $fn = $tc['function'] ?? [];
                $argsRaw = (string) ($fn['arguments'] ?? '{}');
                $args = json_decode($argsRaw, true);
                if (!is_array($args)) {
                    $args = [];
                }
                $toolCalls[] = [
                    'id' => (string) ($tc['id'] ?? ''),
                    'name' => (string) ($fn['name'] ?? ''),
                    'arguments' => $args,
                ];
            }
        }

        return [
            'ok' => true,
            'content' => self::messageText($choice),
            'tool_calls' => $toolCalls,
            'raw' => $choice,
        ];
    }

    /**
     * @param array<string,mixed> $choice
     */
    private static function messageText(array $choice): ?string
    {
        $content = $choice['content'] ?? null;
        if (is_string($content)) {
            return $content;
        }
        if (!is_array($content)) {
            return null;
        }
        $parts = [];
        foreach ($content as $part) {
            if (is_string($part)) {
                $parts[] = $part;
            } elseif (is_array($part) && isset($part['text'])) {
                $parts[] = (string) $part['text'];
            }
        }
        $text = trim(implode("\n", $parts));
        return $text !== '' ? $text : null;
    }
}
