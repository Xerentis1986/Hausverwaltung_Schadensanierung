<?php
declare(strict_types=1);

require_once __DIR__ . '/../settings/settings.class.php';

class WebsiteApiCache
{
    private static function cacheDir(): string
    {
        $dir = dirname(__DIR__, 2) . '/uploads/website_api_cache';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        return $dir;
    }

    public static function ttl(): int
    {
        $v = (int) Settings::get('website_api_cache_seconds', '120');
        return max(0, min(3600, $v));
    }

    public static function get(string $key): ?array
    {
        if (self::ttl() <= 0) {
            return null;
        }
        $path = self::cacheDir() . '/' . hash('sha256', $key) . '.json';
        if (!is_readable($path)) {
            return null;
        }
        $raw = file_get_contents($path);
        if ($raw === false) {
            return null;
        }
        $data = json_decode($raw, true);
        if (!is_array($data) || empty($data['expires']) || (int) $data['expires'] < time()) {
            @unlink($path);
            return null;
        }
        return is_array($data['payload'] ?? null) ? $data['payload'] : null;
    }

    /** @param array<string,mixed> $payload */
    public static function set(string $key, array $payload): void
    {
        if (self::ttl() <= 0) {
            return;
        }
        $path = self::cacheDir() . '/' . hash('sha256', $key) . '.json';
        file_put_contents($path, json_encode([
            'expires' => time() + self::ttl(),
            'payload' => $payload,
        ], JSON_UNESCAPED_UNICODE));
    }

    public static function flushAll(): void
    {
        $dir = self::cacheDir();
        foreach (glob($dir . '/*.json') ?: [] as $f) {
            @unlink($f);
        }
    }
}
