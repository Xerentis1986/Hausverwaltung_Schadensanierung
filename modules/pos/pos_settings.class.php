<?php
/**
 * HelloCash / POS Einstellungen
 */

require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../settings/settings.class.php';

class PosSettings
{
    public static function getApiToken(): string
    {
        return trim((string) Settings::get('hellocash_api_token', ''));
    }

    public static function getBaseUrl(): string
    {
        $url = trim((string) Settings::get('hellocash_base_url', 'https://api.hellocash.business/api/v1'));
        return $url !== '' ? rtrim($url, '/') : 'https://api.hellocash.business/api/v1';
    }

    public static function isTestMode(): bool
    {
        return Settings::get('hellocash_test_mode', '1') === '1';
    }

    public static function getCashierId(): int
    {
        return (int) Settings::get('hellocash_cashier_id', '0');
    }

    public static function getRegisterId(): string
    {
        return trim((string) Settings::get('hellocash_register_id', ''));
    }

    public static function getPdfLocale(): string
    {
        $locale = trim((string) Settings::get('hellocash_pdf_locale', 'de_AT'));
        $allowed = ['de_AT', 'de_DE', 'en_GB', 'es_ES', 'fr_FR', 'cs_CZ', 'pl_PL'];
        return in_array($locale, $allowed, true) ? $locale : 'de_AT';
    }

    public static function getMode(): string
    {
        $mode = trim((string) Settings::get('pos_mode', 'full'));
        return in_array($mode, ['full', 'sync_only'], true) ? $mode : 'full';
    }

    public static function isConfigured(): bool
    {
        return self::getApiToken() !== '' && self::getCashierId() > 0;
    }

    public static function isFullMode(): bool
    {
        return self::isConfigured() && self::getMode() === 'full';
    }

    public static function save(array $data): void
    {
        if (array_key_exists('hellocash_api_token', $data)) {
            Settings::set('hellocash_api_token', trim((string) $data['hellocash_api_token']));
        }
        if (array_key_exists('hellocash_base_url', $data)) {
            Settings::set('hellocash_base_url', trim((string) $data['hellocash_base_url']));
        }
        Settings::set('hellocash_test_mode', !empty($data['hellocash_test_mode']) ? '1' : '0');
        Settings::set('hellocash_cashier_id', (string) ((int) ($data['hellocash_cashier_id'] ?? 0)));
        Settings::set('hellocash_register_id', trim((string) ($data['hellocash_register_id'] ?? '')));
        $mode = trim((string) ($data['pos_mode'] ?? 'full'));
        Settings::set('pos_mode', in_array($mode, ['full', 'sync_only'], true) ? $mode : 'full');
    }

    public static function getArticleMap(): array
    {
        $raw = Settings::get('pos_hc_article_map', '{}');
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }

    public static function setArticleHcId(int $articleId, int $hcId): void
    {
        $map = self::getArticleMap();
        $map[(string) $articleId] = $hcId;
        Settings::set('pos_hc_article_map', json_encode($map));
    }

    public static function getArticleHcId(int $articleId): ?int
    {
        $map = self::getArticleMap();
        return isset($map[(string) $articleId]) ? (int) $map[(string) $articleId] : null;
    }
}
