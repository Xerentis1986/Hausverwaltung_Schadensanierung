<?php
declare(strict_types=1);

require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../../modules/website/website.class.php';
require_once __DIR__ . '/../../modules/settings/settings.class.php';

header('Content-Type: text/plain; charset=utf-8');

initDatabase();
$robots = Settings::get('website_seo_robots', 'index, follow');
$sitemapHint = '';
if (!empty($_SERVER['HTTP_HOST'])) {
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $dir = dirname($_SERVER['SCRIPT_NAME'] ?? '');
    $sitemapHint = $scheme . '://' . $_SERVER['HTTP_HOST'] . $dir . '/sitemap.php';
}

echo "User-agent: *\n";
echo 'Disallow: ' . (stripos($robots, 'noindex') !== false ? '/' : '') . "\n";
if ($sitemapHint !== '') {
    echo 'Sitemap: ' . $sitemapHint . "\n";
}
