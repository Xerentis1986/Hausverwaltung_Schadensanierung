<?php
/**
 * Helix – Einstellungen (Kernfunktion, Modul-Key: assistant)
 */
declare(strict_types=1);

require_once __DIR__ . '/../settings/settings.class.php';

class AssistantSettings
{
    public const KEY_ENABLED = 'assistant_enabled';
    public const KEY_PROVIDER = 'assistant_llm_provider';
    public const KEY_API_KEY = 'assistant_openai_api_key';
    public const KEY_MODEL = 'assistant_openai_model';
    public const KEY_BASE_URL = 'assistant_openai_base_url';
    public const KEY_PROJECT_ID = 'assistant_openai_project_id';
    public const KEY_ORG_ID = 'assistant_openai_org_id';

    public const PROVIDER_OPENAI = 'openai';
    public const PROVIDER_OLLAMA = 'ollama';

    /** Dummy-Key für Ollama (OpenAI-kompatible API, Auth oft optional). */
    public const OLLAMA_PLACEHOLDER_KEY = 'ollama';

    public static function isEnabled(): bool
    {
        $raw = Settings::get(self::KEY_ENABLED, '1');
        return in_array((string) $raw, ['1', 'true', 'yes', 'on'], true);
    }

    public static function getProvider(): string
    {
        $p = strtolower(trim((string) Settings::get(self::KEY_PROVIDER, self::PROVIDER_OPENAI)));
        return $p === self::PROVIDER_OLLAMA ? self::PROVIDER_OLLAMA : self::PROVIDER_OPENAI;
    }

    public static function isOllama(): bool
    {
        return self::getProvider() === self::PROVIDER_OLLAMA;
    }

    /**
     * @return array{label:string,base_url:string,model:string,api_key:string,hint:string}
     */
    public static function providerDefaults(string $provider): array
    {
        if ($provider === self::PROVIDER_OLLAMA) {
            return [
                'label' => 'Ollama (eigener Server)',
                'base_url' => 'https://ki.codekreativ.at/v1',
                'model' => 'helix',
                'api_key' => self::OLLAMA_PLACEHOLDER_KEY,
                'hint' => 'OpenAI-kompatible API von Ollama. World4You-Webhost erreicht nur HTTPS/443 – daher Reverse-Proxy (Caddy) auf dem KI-Server.',
            ];
        }
        return [
            'label' => 'OpenAI',
            'base_url' => 'https://api.openai.com/v1',
            'model' => 'gpt-4o-mini',
            'api_key' => '',
            'hint' => 'Cloud-API. Key aus dem OpenAI-Dashboard.',
        ];
    }

    public static function getApiKey(): string
    {
        $key = self::normalizeApiKey((string) Settings::get(self::KEY_API_KEY, ''));
        if ($key === '' && self::isOllama()) {
            return self::OLLAMA_PLACEHOLDER_KEY;
        }
        return $key;
    }

    public static function getModel(): string
    {
        $fallback = self::isOllama() ? 'helix' : 'gpt-4o-mini';
        $model = trim((string) Settings::get(self::KEY_MODEL, $fallback));
        return $model !== '' ? $model : $fallback;
    }

    public static function getBaseUrl(): string
    {
        $fallback = self::isOllama() ? 'https://ki.codekreativ.at/v1' : 'https://api.openai.com/v1';
        $url = trim((string) Settings::get(self::KEY_BASE_URL, $fallback));
        return self::normalizeBaseUrl($url !== '' ? $url : $fallback);
    }

    /** cURL-Timeout in Sekunden (lokale Modelle brauchen länger). */
    public static function llmTimeoutSeconds(): int
    {
        return self::isOllama() ? 180 : 90;
    }

    public static function supportsJsonResponseFormat(): bool
    {
        return !self::isOllama();
    }

    /** OpenAI Project ID (proj_…) – optional, für OpenAI-Project Header */
    public static function getProjectId(): string
    {
        return self::normalizeScopeId((string) Settings::get(self::KEY_PROJECT_ID, ''), 'proj_');
    }

    /** OpenAI Organization ID (org-…) – optional, für OpenAI-Organization Header */
    public static function getOrganizationId(): string
    {
        return self::normalizeScopeId((string) Settings::get(self::KEY_ORG_ID, ''), 'org-');
    }

    public static function hasLlm(): bool
    {
        if (self::isOllama()) {
            $base = self::getBaseUrl();
            return $base !== '' && stripos($base, 'api.openai.com') === false;
        }
        return self::getApiKey() !== '';
    }

    /**
     * Sichere UI-Anzeige: Präfix + letzte 4 Zeichen, nie voller Key.
     * Beispiel: sk-proj-…****ABCD
     */
    public static function maskApiKeyForUi(string $key = ''): string
    {
        $key = $key !== '' ? self::normalizeApiKey($key) : self::getApiKey();
        if ($key === '') {
            return '';
        }
        $prefix = self::keyPrefixLabel($key);
        $suffix = strlen($key) >= 4 ? substr($key, -4) : $key;
        return $prefix . '****' . $suffix;
    }

    /** Letzte 4 Zeichen des normalisierten Keys (Vergleich mit OpenAI-Dashboard). */
    public static function apiKeyLast4(string $key = ''): string
    {
        $key = $key !== '' ? self::normalizeApiKey($key) : self::getApiKey();
        if ($key === '') {
            return '';
        }
        return strlen($key) >= 4 ? substr($key, -4) : $key;
    }

    /**
     * @return array{enabled:bool,has_llm:bool,provider:string,model:string,base_url:string,api_key_set:bool,api_key_display:string,api_key_last4:string,project_id:string,org_id:string}
     */
    public static function getPublicConfig(): array
    {
        $key = self::getApiKey();
        $last4 = $key !== '' ? self::apiKeyLast4($key) : '';
        $ollama = self::isOllama();
        return [
            'enabled' => self::isEnabled(),
            'has_llm' => self::hasLlm(),
            'provider' => self::getProvider(),
            'model' => self::getModel(),
            'base_url' => self::getBaseUrl(),
            'api_key_set' => $key !== '',
            'api_key_display' => $key !== '' ? self::maskApiKeyForUi($key) : '',
            'api_key_last4' => $last4,
            'project_id' => $ollama ? '' : self::getProjectId(),
            'org_id' => $ollama ? '' : self::getOrganizationId(),
        ];
    }

    /**
     * HTTP-Header für OpenAI-kompatible Requests (kein Key-Logging).
     * Leere/Whitespace Project-/Org-IDs → Header werden nicht gesetzt (kein leerer Value).
     *
     * @return list<string>
     */
    public static function buildAuthHeaders(?string $apiKey = null, ?string $projectId = null, ?string $orgId = null): array
    {
        $key = $apiKey !== null ? self::normalizeApiKey($apiKey) : self::getApiKey();
        if ($key === '' && self::isOllama()) {
            $key = self::OLLAMA_PLACEHOLDER_KEY;
        }
        $headers = [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $key,
        ];

        if (self::isOllama()) {
            return $headers;
        }

        // null = gespeicherte ID; '' / Whitespace = bewusst kein Header
        $proj = $projectId !== null
            ? self::normalizeScopeId($projectId, 'proj_')
            : self::getProjectId();
        $proj = trim($proj);
        if ($proj !== '') {
            $headers[] = 'OpenAI-Project: ' . $proj;
        }

        $org = $orgId !== null
            ? self::normalizeScopeId($orgId, 'org-')
            : self::getOrganizationId();
        $org = trim($org);
        if ($org !== '') {
            $headers[] = 'OpenAI-Organization: ' . $org;
        }

        return $headers;
    }

    /**
     * Maskierte Placeholder / UI-Hinweise – nie als echten Key speichern oder zum Test senden.
     */
    public static function isMaskedOrPlaceholderApiKey(string $key): bool
    {
        $k = trim($key);
        if ($k === '') {
            return true;
        }
        if (preg_match('/^[•·.…*]+/u', $k) === 1) {
            return true;
        }
        if (str_contains($k, '****') || str_contains($k, '••••')) {
            return true;
        }
        // typische Masken: sk-**** / sk-proj-xxxx…
        if (preg_match('/^sk-(?:proj-)?[*•xX·.]{4,}$/u', $k) === 1) {
            return true;
        }
        if (stripos($k, 'gesetzt') !== false || stripos($k, 'behalten') !== false) {
            return true;
        }
        if (stripos($k, 'nicht gesetzt') !== false) {
            return true;
        }
        return false;
    }

    /**
     * Bereinigt Paste-Artefakte und erlaubt für OpenAI-Keys nur [A-Za-z0-9_-].
     * Entfernt: Whitespace, BOM, Zero-Width, HTML-Entities, Quotes, „Bearer“, sonstige Zeichen.
     */
    public static function normalizeApiKey(string $key): string
    {
        return (string) (self::analyzeApiKey($key)['key'] ?? '');
    }

    /**
     * Diagnose + Sanitizing eines Roh-Keys (kein voller Key in Logs/UI).
     *
     * @return array{
     *   key:string,
     *   len_before:int,
     *   len_after:int,
     *   chars_removed:bool,
     *   prefix7:string,
     *   suffix4:string,
     *   sha12:string,
     *   kind:string,
     *   diagnose:string
     * }
     */
    public static function analyzeApiKey(string $raw): array
    {
        $lenBefore = strlen($raw);
        $key = html_entity_decode($raw, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $key = preg_replace('/^\xEF\xBB\xBF/u', '', $key) ?? $key;
        $key = preg_replace('/[\x{200B}-\x{200D}\x{FEFF}]/u', '', $key) ?? $key;
        // API-Keys enthalten kein Whitespace – Zeilenumbrüche/Spaces aus Paste entfernen
        $key = preg_replace('/\s+/u', '', $key) ?? $key;
        $key = trim($key, "\"'");

        // „Bearer sk-…“ aus Header-Kopien entfernen (sonst Authorization: Bearer Bearer …)
        if (preg_match('/^Bearer(.+)$/i', $key, $m) === 1) {
            $key = $m[1];
            $key = trim($key, "\"'");
        }

        if (self::isMaskedOrPlaceholderApiKey($key)) {
            return [
                'key' => '',
                'len_before' => $lenBefore,
                'len_after' => 0,
                'chars_removed' => $lenBefore > 0,
                'prefix7' => '',
                'suffix4' => '',
                'sha12' => '',
                'kind' => 'leer',
                'diagnose' => 'leer/Maske (len_before=' . $lenBefore . ')',
            ];
        }

        $beforeCharset = $key;
        // Aggressiv: nur OpenAI-kompatible Key-Zeichen behalten
        $key = preg_replace('/[^A-Za-z0-9_-]/', '', $key) ?? $key;
        $charsRemoved = ($lenBefore !== strlen($key)) || ($beforeCharset !== $key);
        $lenAfter = strlen($key);

        if ($charsRemoved) {
            error_log('Assistant API-Key normalize: in_len=' . $lenBefore . ' out_len=' . $lenAfter
                . ' prefix=' . self::keyPrefixLabel($key) . ' chars_removed=1');
        }

        $prefix7 = $lenAfter > 0 ? substr($key, 0, min(7, $lenAfter)) : '';
        $suffix4 = $lenAfter >= 4 ? substr($key, -4) : $key;
        $sha12 = $lenAfter > 0 ? substr(hash('sha256', $key), 0, 12) : '';
        $kind = self::keyKindLabel($key);

        $diagnose = 'len ' . $lenBefore . '→' . $lenAfter
            . ($charsRemoved ? ' (Zeichen entfernt)' : ' (unverändert)')
            . ', prefix7=' . ($prefix7 !== '' ? $prefix7 : '–')
            . ', suffix4=' . ($suffix4 !== '' ? $suffix4 : '–')
            . ', sha12=' . ($sha12 !== '' ? $sha12 : '–')
            . ', typ=' . $kind;

        return [
            'key' => $key,
            'len_before' => $lenBefore,
            'len_after' => $lenAfter,
            'chars_removed' => $charsRemoved,
            'prefix7' => $prefix7,
            'suffix4' => $suffix4,
            'sha12' => $sha12,
            'kind' => $kind,
            'diagnose' => $diagnose,
        ];
    }

    /**
     * Kurze, nicht-sensitive Beschreibung für Fehlermeldungen (kein Key-Inhalt).
     */
    public static function describeApiKey(string $key): string
    {
        $a = self::analyzeApiKey($key);
        if ($a['key'] === '') {
            return 'leer';
        }
        return 'Länge ' . $a['len_after'] . ', Präfix ' . self::keyPrefixLabel($a['key'])
            . ', endet auf ' . $a['suffix4'];
    }

    private static function keyPrefixLabel(string $key): string
    {
        if (str_starts_with($key, 'sk-proj-')) {
            return 'sk-proj-…';
        }
        if (str_starts_with($key, 'sk-svcacct-')) {
            return 'sk-svcacct-…';
        }
        if (str_starts_with($key, 'sk-')) {
            return 'sk-…';
        }
        return 'sonstig';
    }

    /** Kurztyp für Diagnose (sk-proj / sk classic / sonstig). */
    private static function keyKindLabel(string $key): string
    {
        if (str_starts_with($key, 'sk-proj-')) {
            return 'sk-proj';
        }
        if (str_starts_with($key, 'sk-svcacct-')) {
            return 'sk-svcacct';
        }
        if (str_starts_with($key, 'sk-')) {
            return 'sk-classic';
        }
        if (strcasecmp($key, 'ollama') === 0) {
            return 'ollama';
        }
        return 'sonstig';
    }

    /**
     * Normalisiert Scope-IDs (proj_… / org-…). Leerer String = Header nicht senden.
     */
    public static function normalizeScopeId(string $id, string $expectedPrefix): string
    {
        $id = trim(html_entity_decode($id, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $id = preg_replace('/[\x{200B}-\x{200D}\x{FEFF}\s]+/u', '', $id) ?? $id;
        $id = trim($id, "\"'");
        if ($id === '' || str_contains($id, '••••') || str_contains($id, '****')) {
            return '';
        }
        // Falsches Format → lieber weglassen als falschen Header senden (sonst 401)
        if ($expectedPrefix !== '' && !str_starts_with($id, $expectedPrefix)) {
            error_log('Assistant scope-id ignored (expected prefix ' . $expectedPrefix . ', got len=' . strlen($id) . ')');
            return '';
        }
        return $id;
    }

    public static function normalizeBaseUrl(string $url): string
    {
        $url = trim(html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $url = rtrim($url, '/');
        if ($url === '') {
            return 'https://api.openai.com/v1';
        }

        // OpenAI-Host: immer exakt https://api.openai.com/v1 (kein doppeltes /v1, kein fehlendes /v1)
        if (preg_match('#^https?://api\.openai\.com(?:/v1)*$#i', $url) === 1
            || preg_match('#^https?://api\.openai\.com$#i', $url) === 1) {
            return 'https://api.openai.com/v1';
        }

        // Andere kompatible Endpoints: versehentliches /v1/v1 am Ende kollabieren
        while (preg_match('#/v1/v1$#i', $url) === 1) {
            $url = (string) preg_replace('#/v1$#i', '', $url);
            $url = rtrim($url, '/');
        }

        return $url !== '' ? $url : 'https://api.openai.com/v1';
    }

    /**
     * @param array<string,mixed> $post
     * @return array{ok:bool,message:string}
     */
    public static function save(array $post): array
    {
        // Nur aus dem Hauptformular (Hidden-Marker) – Memory-Löschen darf enabled nicht auf 0 setzen
        if (!empty($post['assistant_settings_form'])) {
            Settings::set(self::KEY_ENABLED, !empty($post['assistant_enabled']) ? '1' : '0');
            $provider = strtolower(trim((string) ($post['assistant_llm_provider'] ?? self::PROVIDER_OPENAI)));
            if ($provider !== self::PROVIDER_OLLAMA) {
                $provider = self::PROVIDER_OPENAI;
            }
            Settings::set(self::KEY_PROVIDER, $provider);
            $defaults = self::providerDefaults($provider);

            $model = trim((string) ($post['assistant_openai_model'] ?? ''));
            Settings::set(self::KEY_MODEL, $model !== '' ? $model : $defaults['model']);
            $base = trim((string) ($post['assistant_openai_base_url'] ?? ''));
            Settings::set(self::KEY_BASE_URL, self::normalizeBaseUrl($base !== '' ? $base : $defaults['base_url']));

            if ($provider === self::PROVIDER_OLLAMA) {
                Settings::set(self::KEY_PROJECT_ID, '');
                Settings::set(self::KEY_ORG_ID, '');
            } else {
                $project = self::normalizeScopeId((string) ($post['assistant_openai_project_id'] ?? ''), 'proj_');
                Settings::set(self::KEY_PROJECT_ID, $project);
                $org = self::normalizeScopeId((string) ($post['assistant_openai_org_id'] ?? ''), 'org-');
                Settings::set(self::KEY_ORG_ID, $org);
            }

            // Clear hat Vorrang vor Formular-Wert (Password-Manager darf nicht neu speichern)
            if (!empty($post['assistant_clear_api_key'])) {
                Settings::set(self::KEY_API_KEY, '');
                if ($provider === self::PROVIDER_OLLAMA) {
                    Settings::set(self::KEY_API_KEY, self::OLLAMA_PLACEHOLDER_KEY);
                    return [
                        'ok' => true,
                        'message' => 'Ollama: Platzhalter-Key „ollama“ gesetzt (kein OpenAI-Key nötig).',
                        'api_key_cleared' => false,
                    ];
                }
                $still = trim((string) Settings::get(self::KEY_API_KEY, ''));
                if ($still !== '') {
                    return [
                        'ok' => false,
                        'message' => 'API-Key konnte nicht entfernt werden.',
                        'api_key_cleared' => false,
                    ];
                }
                return [
                    'ok' => true,
                    'message' => 'API-Key entfernt. Status: Kein Key gespeichert.',
                    'api_key_cleared' => true,
                ];
            }

            $rawKey = (string) ($post['assistant_openai_api_key'] ?? '');
            $newKey = self::normalizeApiKey($rawKey);

            if ($newKey === '' && $provider === self::PROVIDER_OLLAMA) {
                $existing = self::normalizeApiKey((string) Settings::get(self::KEY_API_KEY, ''));
                if ($existing === '') {
                    Settings::set(self::KEY_API_KEY, self::OLLAMA_PLACEHOLDER_KEY);
                }
                return [
                    'ok' => true,
                    'message' => 'Helix auf Ollama gestellt. Base-URL muss den eigenen Server per HTTPS erreichen (Port 443). Modell: '
                        . self::getModel() . '.',
                ];
            }

            if ($newKey !== '') {
                // Neuer Key überschreibt den alten zuverlässig
                Settings::set(self::KEY_API_KEY, $newKey);
                $stored = self::normalizeApiKey((string) Settings::get(self::KEY_API_KEY, ''));
                $last4 = self::apiKeyLast4($stored);
                if ($stored !== $newKey) {
                    return [
                        'ok' => false,
                        'message' => 'API-Key Speichern fehlgeschlagen (DB-Wert weicht ab, endet auf: '
                            . ($last4 !== '' ? $last4 : '–') . ').',
                    ];
                }
                $msg = $provider === self::PROVIDER_OLLAMA
                    ? 'Helix-Einstellungen gespeichert (Ollama). Key-Länge ' . strlen($stored) . '.'
                    : 'Helix-Einstellungen gespeichert. Gespeicherter Key endet auf: '
                        . $last4 . ' (Länge ' . strlen($stored) . '). Mit OpenAI-Dashboard (last 4) vergleichen.';
                return [
                    'ok' => true,
                    'message' => $msg,
                ];
            }
            // else: Feld leer oder maskiert → bestehenden Key unverändert lassen
            $kept = self::getApiKey();
            if ($kept !== '') {
                return [
                    'ok' => true,
                    'message' => 'Helix-Einstellungen gespeichert. Gespeicherter Key unverändert, endet auf: '
                        . self::apiKeyLast4($kept) . '.',
                ];
            }
        }

        return ['ok' => true, 'message' => 'Helix-Einstellungen gespeichert. Kein Key gespeichert.'];
    }
}
