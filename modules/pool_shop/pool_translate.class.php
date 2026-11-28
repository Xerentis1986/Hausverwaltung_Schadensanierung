<?php
declare(strict_types=1);

require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../settings/settings.class.php';

/**
 * Automatische Übersetzung (Google Translate – kostenloser gtx-Endpoint) mit DB-Cache.
 *
 * Strategie "Prefill": Texte werden einmalig übersetzt und persistiert
 * (translations_json / UI-Strings). Ergebnisse können danach im CRM manuell
 * nachbearbeitet werden. Der Cache verhindert doppelte API-Aufrufe.
 */
class PoolTranslate
{
    private static function ensureCacheTable(): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;
        try {
            db()->query(
                'CREATE TABLE IF NOT EXISTS translation_cache (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    source_locale VARCHAR(10) NOT NULL,
                    target_locale VARCHAR(10) NOT NULL,
                    source_hash CHAR(40) NOT NULL,
                    translated_text MEDIUMTEXT NULL,
                    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                    UNIQUE KEY uniq_tr (source_locale, target_locale, source_hash)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
            );
        } catch (Throwable $e) {
            // best effort
        }
    }

    /**
     * Standard-/Quellsprache des CRM (nicht übersetzt).
     */
    public static function sourceLocale(): string
    {
        $l = trim((string) Settings::get('website_default_locale', 'de'));
        return $l !== '' ? $l : 'de';
    }

    /**
     * Zielsprachen (alle konfigurierten Locales außer der Quellsprache).
     *
     * @return array<int,string>
     */
    public static function targetLocales(): array
    {
        $source = self::sourceLocale();
        $raw = json_decode((string) Settings::get('website_locales', '{}'), true);
        $out = [];
        if (is_array($raw)) {
            foreach ($raw as $code => $_label) {
                $code = trim((string) $code);
                if ($code !== '' && $code !== $source) {
                    $out[] = $code;
                }
            }
        }
        return $out;
    }

    /**
     * Übersetzt einen Text (mit Cache). Gibt null zurück, wenn die Übersetzung fehlschlägt.
     */
    public static function translate(string $text, string $target, ?string $source = null): ?string
    {
        $source = $source ?: self::sourceLocale();
        $text = trim($text);
        if ($text === '' || $target === '' || $target === $source) {
            return $text;
        }

        self::ensureCacheTable();
        $hash = sha1($source . '|' . $text);

        try {
            $row = db()->fetchOne(
                'SELECT translated_text FROM translation_cache WHERE source_locale = ? AND target_locale = ? AND source_hash = ?',
                [$source, $target, $hash]
            );
            if ($row && isset($row['translated_text']) && $row['translated_text'] !== null && $row['translated_text'] !== '') {
                return (string) $row['translated_text'];
            }
        } catch (Throwable $e) {
            // Cache-Lesefehler ignorieren
        }

        $translated = self::callGoogle($text, $target, $source);
        if ($translated === null || trim($translated) === '') {
            return null;
        }

        try {
            db()->query(
                'INSERT INTO translation_cache (source_locale, target_locale, source_hash, translated_text)
                 VALUES (?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE translated_text = VALUES(translated_text)',
                [$source, $target, $hash, $translated]
            );
        } catch (Throwable $e) {
            // Cache-Schreibfehler ignorieren
        }

        return $translated;
    }

    /**
     * Prefill: Fehlende Übersetzungen für Pool-Konfigurator (Kategorien + Items) erzeugen.
     *
     * @param array<int,string> $targets
     * @return array{categories:int,items:int,fields:int,failed:int}
     */
    public static function prefillConfigurator(array $targets): array
    {
        $stats = ['categories' => 0, 'items' => 0, 'fields' => 0, 'failed' => 0];
        if ($targets === []) {
            return $stats;
        }
        $source = self::sourceLocale();

        try {
            $categories = db()->fetchAll('SELECT * FROM pool_shop_categories');
        } catch (Throwable $e) {
            $categories = [];
        }
        foreach ($categories as $c) {
            self::prefillRow('pool_shop_categories', $c, ['title', 'teaser', 'description'], $targets, $source, $stats, 'categories');
        }

        try {
            $items = db()->fetchAll('SELECT * FROM pool_shop_items');
        } catch (Throwable $e) {
            $items = [];
        }
        foreach ($items as $it) {
            self::prefillRow('pool_shop_items', $it, ['title', 'description'], $targets, $source, $stats, 'items');
        }

        return $stats;
    }

    /**
     * @param array<string,mixed> $row
     * @param array<int,string> $fields
     * @param array<int,string> $targets
     * @param array<string,int> $stats
     */
    private static function prefillRow(string $table, array $row, array $fields, array $targets, string $source, array &$stats, string $counterKey): void
    {
        $tr = json_decode((string) ($row['translations_json'] ?? ''), true);
        if (!is_array($tr)) {
            $tr = [];
        }
        $changed = false;

        foreach ($targets as $loc) {
            if (!isset($tr[$loc]) || !is_array($tr[$loc])) {
                $tr[$loc] = [];
            }
            foreach ($fields as $field) {
                $base = trim((string) ($row[$field] ?? ''));
                if ($base === '') {
                    continue;
                }
                if (!empty($tr[$loc][$field])) {
                    continue; // bereits hinterlegt – nicht überschreiben
                }
                $translated = self::translate($base, $loc, $source);
                if ($translated === null) {
                    $stats['failed']++;
                    continue;
                }
                $tr[$loc][$field] = $translated;
                $stats['fields']++;
                $changed = true;
            }
        }

        if ($changed) {
            try {
                db()->update($table, ['translations_json' => json_encode($tr, JSON_UNESCAPED_UNICODE)], 'id = ?', [(int) $row['id']]);
                $stats[$counterKey]++;
            } catch (Throwable $e) {
                $stats['failed']++;
            }
        }
    }

    /**
     * Prefill: Fehlende UI-Texte je Zielsprache aus der Quellsprache erzeugen.
     *
     * @param array<int,string> $targets
     * @return array{keys:int,failed:int}
     */
    public static function prefillUiStrings(array $targets): array
    {
        $stats = ['keys' => 0, 'failed' => 0];
        if ($targets === []) {
            return $stats;
        }
        $source = self::sourceLocale();

        $raw = json_decode((string) Settings::get('website_pool_ui_strings', '{}'), true);
        if (!is_array($raw)) {
            $raw = [];
        }
        $base = [];
        if (isset($raw[$source]) && is_array($raw[$source])) {
            $base = $raw[$source];
        } elseif (isset($raw['de']) && is_array($raw['de'])) {
            $base = $raw['de'];
        }
        if ($base === []) {
            return $stats;
        }

        $changed = false;
        foreach ($targets as $loc) {
            if (!isset($raw[$loc]) || !is_array($raw[$loc])) {
                $raw[$loc] = [];
            }
            foreach ($base as $key => $val) {
                $val = (string) $val;
                if (trim($val) === '') {
                    continue;
                }
                if (!empty($raw[$loc][$key])) {
                    continue;
                }
                $translated = self::translate($val, $loc, $source);
                if ($translated === null) {
                    $stats['failed']++;
                    continue;
                }
                $raw[$loc][$key] = $translated;
                $stats['keys']++;
                $changed = true;
            }
        }

        if ($changed) {
            Settings::set('website_pool_ui_strings', json_encode($raw, JSON_UNESCAPED_UNICODE));
        }
        return $stats;
    }

    private static function callGoogle(string $text, string $target, string $source): ?string
    {
        $url = 'https://translate.googleapis.com/translate_a/single?client=gtx'
            . '&sl=' . rawurlencode($source)
            . '&tl=' . rawurlencode($target)
            . '&dt=t&q=' . rawurlencode($text);

        $resp = self::httpGet($url);
        if ($resp === null) {
            return null;
        }

        $data = json_decode($resp, true);
        if (!is_array($data) || !isset($data[0]) || !is_array($data[0])) {
            return null;
        }

        $out = '';
        foreach ($data[0] as $segment) {
            if (is_array($segment) && isset($segment[0]) && is_string($segment[0])) {
                $out .= $segment[0];
            }
        }
        return $out !== '' ? $out : null;
    }

    private static function httpGet(string $url): ?string
    {
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 20,
                CURLOPT_CONNECTTIMEOUT => 10,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; MasterDeskBot/1.0)',
                CURLOPT_SSL_VERIFYPEER => false,
                CURLOPT_SSL_VERIFYHOST => 0,
            ]);
            $result = curl_exec($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if ($result !== false && $code >= 200 && $code < 300) {
                return (string) $result;
            }
            return null;
        }

        $ctx = stream_context_create([
            'http' => ['timeout' => 20, 'header' => "User-Agent: Mozilla/5.0 (compatible; MasterDeskBot/1.0)\r\n"],
            'ssl' => ['verify_peer' => false, 'verify_peer_name' => false],
        ]);
        $result = @file_get_contents($url, false, $ctx);
        return $result !== false ? (string) $result : null;
    }
}
