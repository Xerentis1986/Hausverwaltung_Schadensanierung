<?php
/**
 * Microsoft Graph (SharePoint-Listen) per App-Registrierung (Client Credentials).
 * Secrets werden verschlüsselt gespeichert und nie protokolliert.
 */
declare(strict_types=1);

require_once __DIR__ . '/sharepoint_import.class.php';
require_once __DIR__ . '/../settings/settings.class.php';
require_once __DIR__ . '/../../includes/settings_crypto.php';

class SharePointGraph
{
    /** @return array<string,mixed> */
    public static function settings(): array
    {
        $secretStored = (string) Settings::get('sp_graph_client_secret', '');
        return [
            'tenant_id' => trim((string) Settings::get('sp_graph_tenant_id', '')),
            'client_id' => trim((string) Settings::get('sp_graph_client_id', '')),
            'has_secret' => $secretStored !== '',
            'site_host' => trim((string) Settings::get('sp_graph_site_host', '')),
            'site_path' => trim((string) Settings::get('sp_graph_site_path', '')),
            'list_customers' => trim((string) Settings::get('sp_graph_list_customers', '')),
            'list_projects' => trim((string) Settings::get('sp_graph_list_projects', '')),
            'on_duplicate' => (string) Settings::get('sp_graph_on_duplicate', 'skip'),
            'map_customers' => self::decodeMap((string) Settings::get('sp_graph_map_customers', '')),
            'map_projects' => self::decodeMap((string) Settings::get('sp_graph_map_projects', '')),
            'last_run' => (string) Settings::get('sp_graph_last_run', ''),
            'last_message' => (string) Settings::get('sp_graph_last_message', ''),
        ];
    }

    /**
     * @param array<string,mixed> $post
     * @return array{ok:bool,message:string}
     */
    public static function saveSettings(array $post): array
    {
        Settings::set('sp_graph_tenant_id', trim((string) ($post['sp_graph_tenant_id'] ?? '')));
        Settings::set('sp_graph_client_id', trim((string) ($post['sp_graph_client_id'] ?? '')));
        Settings::set('sp_graph_site_host', trim((string) ($post['sp_graph_site_host'] ?? '')));
        Settings::set('sp_graph_site_path', ltrim(trim((string) ($post['sp_graph_site_path'] ?? '')), '/'));
        Settings::set('sp_graph_list_customers', trim((string) ($post['sp_graph_list_customers'] ?? '')));
        Settings::set('sp_graph_list_projects', trim((string) ($post['sp_graph_list_projects'] ?? '')));
        $dup = (string) ($post['sp_graph_on_duplicate'] ?? 'skip');
        Settings::set('sp_graph_on_duplicate', in_array($dup, ['skip', 'update', 'create'], true) ? $dup : 'skip');
        $newSecret = trim((string) ($post['sp_graph_client_secret'] ?? ''));
        if ($newSecret !== '') {
            Settings::set('sp_graph_client_secret', SettingsCrypto::encrypt($newSecret));
        }
        if (!empty($post['sp_map_customers']) && is_array($post['sp_map_customers'])) {
            Settings::set('sp_graph_map_customers', json_encode($post['sp_map_customers'], JSON_UNESCAPED_UNICODE));
        }
        if (!empty($post['sp_map_projects']) && is_array($post['sp_map_projects'])) {
            Settings::set('sp_graph_map_projects', json_encode($post['sp_map_projects'], JSON_UNESCAPED_UNICODE));
        }
        return ['ok' => true, 'message' => 'Microsoft-365-Verbindung gespeichert. Das Geheimnis wird nicht angezeigt.'];
    }

    /**
     * @return array{ok:bool,message:string,token?:string}
     */
    public static function acquireToken(): array
    {
        $tenant = trim((string) Settings::get('sp_graph_tenant_id', ''));
        $client = trim((string) Settings::get('sp_graph_client_id', ''));
        $secret = SettingsCrypto::decrypt((string) Settings::get('sp_graph_client_secret', ''));
        if ($tenant === '' || $client === '' || $secret === '') {
            return ['ok' => false, 'message' => 'Tenant, Client-ID und Geheimnis sind erforderlich.'];
        }
        $url = 'https://login.microsoftonline.com/' . rawurlencode($tenant) . '/oauth2/v2.0/token';
        $body = http_build_query([
            'client_id' => $client,
            'client_secret' => $secret,
            'scope' => 'https://graph.microsoft.com/.default',
            'grant_type' => 'client_credentials',
        ]);
        $res = self::http('POST', $url, $body, ['Content-Type: application/x-www-form-urlencoded']);
        if (!$res['ok']) {
            return ['ok' => false, 'message' => 'Token konnte nicht geholt werden. App-Registrierung und Berechtigungen prüfen.'];
        }
        $json = json_decode($res['body'], true);
        $token = is_array($json) ? (string) ($json['access_token'] ?? '') : '';
        if ($token === '') {
            $err = is_array($json) ? (string) ($json['error_description'] ?? $json['error'] ?? '') : '';
            return ['ok' => false, 'message' => 'Kein Zugriffstoken. ' . ($err !== '' ? 'Details in der Entra-App prüfen.' : '')];
        }
        return ['ok' => true, 'message' => 'Verbindung zur Microsoft-Identität hergestellt.', 'token' => $token];
    }

    /**
     * @return array{ok:bool,message:string,site_id?:string,lists?:list<array{id:string,name:string}>}
     */
    public static function testAndList(): array
    {
        $tok = self::acquireToken();
        if (empty($tok['ok']) || empty($tok['token'])) {
            return ['ok' => false, 'message' => $tok['message'] ?? 'Tokenfehler.'];
        }
        $host = trim((string) Settings::get('sp_graph_site_host', ''));
        $path = ltrim(trim((string) Settings::get('sp_graph_site_path', '')), '/');
        if ($host === '' || $path === '') {
            return ['ok' => true, 'message' => 'Token gültig. Bitte SharePoint-Host und Site-Pfad angeben, um Listen zu laden.', 'lists' => []];
        }
        $siteUrl = 'https://graph.microsoft.com/v1.0/sites/' . rawurlencode($host) . ':/' . $path;
        $siteRes = self::http('GET', $siteUrl, null, ['Authorization: Bearer ' . $tok['token']]);
        if (!$siteRes['ok']) {
            return ['ok' => false, 'message' => 'Site nicht gefunden. Host (z. B. firma.sharepoint.com) und Pfad (z. B. sites/CRM) prüfen. Berechtigung Sites.Read.All (Anwendung) in Entra erteilen und Admin-Zustimmung setzen.'];
        }
        $site = json_decode($siteRes['body'], true);
        $siteId = is_array($site) ? (string) ($site['id'] ?? '') : '';
        if ($siteId === '') {
            return ['ok' => false, 'message' => 'Site-ID fehlt in der Graph-Antwort.'];
        }
        Settings::set('sp_graph_site_id', $siteId);
        $listRes = self::http(
            'GET',
            'https://graph.microsoft.com/v1.0/sites/' . rawurlencode($siteId) . '/lists?$select=id,displayName,name',
            null,
            ['Authorization: Bearer ' . $tok['token']]
        );
        $lists = [];
        if ($listRes['ok']) {
            $lj = json_decode($listRes['body'], true);
            foreach ((is_array($lj) ? ($lj['value'] ?? []) : []) as $item) {
                if (!is_array($item)) {
                    continue;
                }
                $lists[] = [
                    'id' => (string) ($item['id'] ?? ''),
                    'name' => (string) ($item['displayName'] ?? $item['name'] ?? ''),
                ];
            }
        }
        return [
            'ok' => true,
            'message' => 'Site erreichbar. ' . count($lists) . ' Listen gefunden.',
            'site_id' => $siteId,
            'lists' => $lists,
        ];
    }

    /**
     * @return array{ok:bool,message:string,headers?:list<string>,rows?:list<list<string>>}
     */
    public static function fetchListRows(string $listId): array
    {
        $listId = trim($listId);
        if ($listId === '') {
            return ['ok' => false, 'message' => 'Keine Listen-ID.'];
        }
        $tok = self::acquireToken();
        if (empty($tok['ok']) || empty($tok['token'])) {
            return ['ok' => false, 'message' => $tok['message'] ?? 'Tokenfehler.'];
        }
        $siteId = trim((string) Settings::get('sp_graph_site_id', ''));
        if ($siteId === '') {
            $test = self::testAndList();
            $siteId = (string) ($test['site_id'] ?? '');
        }
        if ($siteId === '') {
            return ['ok' => false, 'message' => 'Site-ID unbekannt. Zuerst Verbindung testen.'];
        }
        $url = 'https://graph.microsoft.com/v1.0/sites/' . rawurlencode($siteId)
            . '/lists/' . rawurlencode($listId) . '/items?$expand=fields&$top=200';
        $headers = [];
        $rows = [];
        $guard = 0;
        while ($url !== '' && $guard < 20) {
            $res = self::http('GET', $url, null, [
                'Authorization: Bearer ' . $tok['token'],
                'Prefer: HonorNonIndexedQueriesWarningMayFailRandomly',
            ]);
            if (!$res['ok']) {
                return ['ok' => false, 'message' => 'Listeneinträge konnten nicht gelesen werden.'];
            }
            $json = json_decode($res['body'], true);
            $items = is_array($json) ? ($json['value'] ?? []) : [];
            foreach ($items as $item) {
                if (!is_array($item)) {
                    continue;
                }
                $fields = is_array($item['fields'] ?? null) ? $item['fields'] : [];
                unset($fields['@odata.etag']);
                if ($headers === []) {
                    $headers = array_map('strval', array_keys($fields));
                }
                $line = [];
                foreach ($headers as $h) {
                    $val = $fields[$h] ?? '';
                    if (is_array($val)) {
                        $val = json_encode($val, JSON_UNESCAPED_UNICODE);
                    }
                    $line[] = (string) $val;
                }
                $rows[] = $line;
            }
            $next = is_array($json) ? (string) ($json['@odata.nextLink'] ?? '') : '';
            $url = $next;
            $guard++;
        }
        if ($headers === [] || $rows === []) {
            return ['ok' => false, 'message' => 'Die Liste enthält keine Einträge oder keine Felder.'];
        }
        return [
            'ok' => true,
            'message' => count($rows) . ' Zeilen aus Microsoft 365 gelesen.',
            'headers' => $headers,
            'rows' => $rows,
        ];
    }

    /**
     * @param array<string,string> $map
     * @return array{ok:bool,message:string,created?:int,updated?:int,skipped?:int}
     */
    public static function importType(string $type, array $map, string $onDuplicate): array
    {
        $listId = $type === SharePointImport::TYPE_PROJECTS
            ? trim((string) Settings::get('sp_graph_list_projects', ''))
            : trim((string) Settings::get('sp_graph_list_customers', ''));
        $fetched = self::fetchListRows($listId);
        if (empty($fetched['ok'])) {
            return ['ok' => false, 'message' => $fetched['message'] ?? 'Lesen fehlgeschlagen.'];
        }
        $map = $map !== [] ? $map : (
            $type === SharePointImport::TYPE_PROJECTS
                ? self::decodeMap((string) Settings::get('sp_graph_map_projects', ''))
                : self::decodeMap((string) Settings::get('sp_graph_map_customers', ''))
        );
        if ($map === []) {
            $map = SharePointImport::suggestMapping($fetched['headers'], $type);
        }
        $result = SharePointImport::execute(
            $type,
            $fetched['headers'],
            $fetched['rows'],
            $map,
            $onDuplicate
        );
        $msg = (string) ($result['message'] ?? '');
        Settings::set('sp_graph_last_run', date('c'));
        Settings::set('sp_graph_last_message', mb_substr($msg, 0, 500));
        if ($type === SharePointImport::TYPE_PROJECTS) {
            Settings::set('sp_graph_map_projects', json_encode($map, JSON_UNESCAPED_UNICODE));
        } else {
            Settings::set('sp_graph_map_customers', json_encode($map, JSON_UNESCAPED_UNICODE));
        }
        return $result;
    }

    /**
     * @return array<string,string>
     */
    private static function decodeMap(string $json): array
    {
        $arr = json_decode($json, true);
        if (!is_array($arr)) {
            return [];
        }
        $out = [];
        foreach ($arr as $k => $v) {
            $out[(string) $k] = (string) $v;
        }
        return $out;
    }

    /**
     * @param list<string> $headers
     * @return array{ok:bool,body:string}
     */
    private static function http(string $method, string $url, ?string $body, array $headers): array
    {
        if (!function_exists('curl_init')) {
            return ['ok' => false, 'body' => ''];
        }
        $ch = curl_init($url);
        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT => 45,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_CUSTOMREQUEST => $method,
        ];
        if ($body !== null) {
            $opts[CURLOPT_POSTFIELDS] = $body;
        }
        curl_setopt_array($ch, $opts);
        $raw = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($raw === false) {
            return ['ok' => false, 'body' => ''];
        }
        return ['ok' => $code >= 200 && $code < 300, 'body' => (string) $raw];
    }
}
