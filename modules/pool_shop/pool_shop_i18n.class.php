<?php
declare(strict_types=1);

require_once __DIR__ . '/../settings/settings.class.php';

class PoolShopI18n
{
    /** @return array<string,string> */
    public static function uiStrings(string $locale = 'de'): array
    {
        $raw = json_decode((string) Settings::get('website_pool_ui_strings', '{}'), true);
        if (!is_array($raw)) {
            return [];
        }
        $loc = $raw[$locale] ?? $raw['de'] ?? [];
        return is_array($loc) ? $loc : [];
    }

    public static function localizedField(array $row, string $field, string $locale): string
    {
        if ($locale === '' || $locale === 'de') {
            return (string) ($row[$field] ?? '');
        }
        $tr = json_decode((string) ($row['translations_json'] ?? ''), true);
        if (is_array($tr) && !empty($tr[$locale][$field])) {
            return (string) $tr[$locale][$field];
        }
        return (string) ($row[$field] ?? '');
    }

    /** @param array<string,mixed> $data */
    public static function parseTranslationsFromPost(array $data): ?string
    {
        $raw = trim((string) ($data['translations_json'] ?? ''));
        if ($raw === '') {
            return null;
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            throw new InvalidArgumentException('Übersetzungs-JSON ungültig.');
        }
        return json_encode($decoded, JSON_UNESCAPED_UNICODE);
    }
}
