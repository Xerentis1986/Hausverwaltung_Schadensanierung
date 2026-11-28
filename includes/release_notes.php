<?php
/**
 * Release Notes – Inhalt pro Version für den Neuerungen-Dialog.
 * Quelle: includes/feature_changelog.php
 */
declare(strict_types=1);

require_once __DIR__ . '/version.php';
require_once __DIR__ . '/feature_changelog.php';

/** @return array<string, array{title:string,date:string,items:list<array{title:string,description:string}>}> */
function release_notes_catalog(): array
{
    return feature_changelog_release_notes_format();
}

/** @return array{title:string,date:string,items:list<array{title:string,description:string}>}|null */
function release_notes_for_version(?string $version = null): ?array
{
    $version = $version ?? CRM_RELEASE_VERSION;
    $catalog = release_notes_catalog();
    return $catalog[$version] ?? null;
}

/** Monatsschlüssel (YYYY-MM) für den aktuellen Release-Stand. */
function release_notes_current_month_key(): string
{
    $catalog = feature_changelog_catalog();
    $current = CRM_RELEASE_VERSION;
    if (isset($catalog[$current]['date']) && trim((string) $catalog[$current]['date']) !== '') {
        return substr((string) $catalog[$current]['date'], 0, 7);
    }
    return date('Y-m');
}

/**
 * Alle Neuerungen des aktuellen Monats (bis einschließlich CRM_RELEASE_VERSION).
 *
 * @return array{title:string,month:string,items:list<array{title:string,description:string,version?:string}>}|null
 */
function release_notes_for_current_period(): ?array
{
    $monthKey = release_notes_current_month_key();
    $catalog = feature_changelog_catalog();
    $currentVersion = CRM_RELEASE_VERSION;

    $title = 'Neuerungen';
    $items = [];
    $seenKeys = [];

    foreach ($catalog as $version => $release) {
        if (version_compare((string) $version, $currentVersion, '>')) {
            continue;
        }
        $date = trim((string) ($release['date'] ?? ''));
        if ($date === '' || substr($date, 0, 7) !== $monthKey) {
            continue;
        }
        if ($title === 'Neuerungen' && trim((string) ($release['title'] ?? '')) !== '') {
            $title = (string) $release['title'];
        }
        foreach ($release['features'] as $feature) {
            if (!is_array($feature) || trim((string) ($feature['title'] ?? '')) === '') {
                continue;
            }
            $dedupeKey = trim((string) ($feature['key'] ?? $feature['title'] ?? ''));
            if ($dedupeKey !== '' && isset($seenKeys[$dedupeKey])) {
                continue;
            }
            $items[] = [
                'title' => (string) ($feature['title'] ?? ''),
                'description' => (string) ($feature['summary'] ?? ''),
                'version' => (string) $version,
            ];
            if ($dedupeKey !== '') {
                $seenKeys[$dedupeKey] = true;
            }
        }
    }

    if ($items === []) {
        return null;
    }

    // Neueste Versionen immer oben (auch wenn Katalog-Reihenfolge abweicht)
    usort($items, static function ($a, $b) {
        $cmp = version_compare((string) ($b['version'] ?? '0'), (string) ($a['version'] ?? '0'));
        if ($cmp !== 0) {
            return $cmp;
        }
        return strcmp((string) ($a['title'] ?? ''), (string) ($b['title'] ?? ''));
    });

    return [
        'title' => $title,
        'month' => $monthKey,
        'items' => $items,
    ];
}

function release_notes_dismissed_month_key(int $userId): string
{
    if ($userId <= 0) {
        return '';
    }
    require_once __DIR__ . '/../modules/users/user_preferences.class.php';
    $month = trim((string) UserPreferences::get($userId, 'dismissed_release_month', ''));
    if ($month !== '') {
        return $month;
    }

    $version = trim((string) UserPreferences::get($userId, 'dismissed_release', ''));
    if ($version === '') {
        return '';
    }

    $catalog = feature_changelog_catalog();
    if (isset($catalog[$version]['date']) && trim((string) $catalog[$version]['date']) !== '') {
        return substr((string) $catalog[$version]['date'], 0, 7);
    }

    return '';
}

function release_notes_should_show(): bool
{
    if (!class_exists('Auth') || !Auth::isLoggedIn()) {
        return false;
    }
    if (Auth::isFieldAppOnlyUser()) {
        return false;
    }

    $monthKey = release_notes_current_month_key();
    $sessionKey = 'release_notes_shown_' . $monthKey;
    if (!empty($_SESSION[$sessionKey])) {
        return false;
    }

    $notes = release_notes_for_current_period();
    if ($notes === null || empty($notes['items'])) {
        return false;
    }

    $userId = (int) ($_SESSION['user_id'] ?? 0);
    if ($userId <= 0) {
        return false;
    }

    return release_notes_dismissed_month_key($userId) !== $monthKey;
}

function release_notes_mark_shown_for_session(): void
{
    $_SESSION['release_notes_shown_' . release_notes_current_month_key()] = true;
}
