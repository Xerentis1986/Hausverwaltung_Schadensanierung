<?php
declare(strict_types=1);

require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../../modules/website/website.class.php';
require_once __DIR__ . '/../../modules/settings/settings.class.php';

header('Content-Type: application/xml; charset=utf-8');

if (!initDatabase() || !db()->tableExists('website_pages')) {
    echo '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"></urlset>';
    exit;
}

$site = WebsiteCms::getSiteSettings();
$configuredBase = rtrim(trim((string) ($site['public_base_url'] ?? '')), '/');
if ($configuredBase !== '') {
    $base = $configuredBase;
} elseif (!empty($_SERVER['HTTP_HOST'])) {
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $scriptDir = dirname(dirname(dirname($_SERVER['SCRIPT_NAME'] ?? '')));
    $base = rtrim($scheme . '://' . $_SERVER['HTTP_HOST'] . $scriptDir . '/poolshop/index.html', '/');
} else {
    $base = '';
}

$locales = $site['locales'] ?? ['de' => 'Deutsch'];
if (!is_array($locales) || $locales === []) {
    $locales = ['de' => 'Deutsch'];
}

echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">' . "\n";

foreach (array_keys($locales) as $loc) {
    foreach (WebsiteCms::getSitemapEntriesForLocale($loc) as $e) {
        $hash = $e['loc'] !== '' ? '#' . $e['loc'] : '';
        $locUrl = $base . $hash . ($loc !== ($site['default_locale'] ?? 'de') ? '?lang=' . rawurlencode($loc) : '');
        echo '  <url><loc>' . htmlspecialchars($locUrl, ENT_XML1) . '</loc>';
        echo '<changefreq>' . htmlspecialchars($e['changefreq'], ENT_XML1) . '</changefreq>';
        echo '<priority>' . htmlspecialchars($e['priority'], ENT_XML1) . '</priority>';
        $alts = is_array($e['alternates'] ?? null) ? $e['alternates'] : [];
        if ($alts !== [] && $e['loc'] !== '' && str_starts_with((string) $e['loc'], 'page/')) {
            foreach ($alts as $altLoc => $altSlug) {
                $altHash = '#page/' . $altSlug;
                $altUrl = $base . $altHash . ($altLoc !== ($site['default_locale'] ?? 'de') ? '?lang=' . rawurlencode($altLoc) : '');
                echo '<xhtml:link rel="alternate" hreflang="' . htmlspecialchars($altLoc, ENT_XML1) . '" href="' . htmlspecialchars($altUrl, ENT_XML1) . '" />';
            }
        }
        echo '</url>' . "\n";
    }
}

echo '</urlset>';
