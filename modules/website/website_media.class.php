<?php
/**
 * Website-Medienbibliothek (Uploads für CMS / Poolshop)
 */

require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../settings/settings.class.php';

class WebsiteMedia
{
    public const UPLOAD_SUBDIR = 'uploads/website';

    /** @var list<string> */
    private static $allowedMime = [
        'image/jpeg',
        'image/png',
        'image/gif',
        'image/webp',
        'image/svg+xml',
    ];

    public static function uploadDirAbs(): string
    {
        return dirname(__DIR__, 2) . '/' . self::UPLOAD_SUBDIR;
    }

    public static function ensureUploadDir(): void
    {
        $dir = self::uploadDirAbs();
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
    }

    /**
     * Öffentliche URL für Poolshop (relativ zu poolshop/index.html).
     */
    public static function publicUrlFromPath(string $filePath): string
    {
        $filePath = str_replace('\\', '/', trim($filePath));
        return '../' . ltrim($filePath, '/');
    }

    /**
     * Basis-URL des CRM für absolute Medien-Links (Poolshop-Subdomain).
     */
    public static function crmPublicBaseUrl(): string
    {
        if (defined('CRM_PUBLIC_URL') && trim((string) CRM_PUBLIC_URL) !== '') {
            return rtrim((string) CRM_PUBLIC_URL, '/');
        }
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $script = $_SERVER['SCRIPT_NAME'] ?? '';
        $root = preg_replace('#/api/shop(?:/.*)?$#', '', dirname($script));
        if ($root === '.' || $root === '') {
            $root = '';
        }

        return rtrim($scheme . '://' . $host . $root, '/');
    }

    /**
     * Relative Upload-Pfade in absolute CRM-URLs für den Poolshop umwandeln.
     */
    public static function absolutePoolshopUrl(string $url): string
    {
        $url = trim($url);
        if ($url === '') {
            return '';
        }
        if (preg_match('#^https?://#i', $url)) {
            return $url;
        }
        $path = str_replace('\\', '/', $url);
        while (strpos($path, '../') === 0) {
            $path = substr($path, 3);
        }
        $path = ltrim($path, '/');

        return self::crmPublicBaseUrl() . '/' . $path;
    }

    /**
     * @param list<string> $urls
     * @return list<string>
     */
    public static function absolutePoolshopUrls(array $urls): array
    {
        $out = [];
        foreach ($urls as $url) {
            $abs = self::absolutePoolshopUrl((string) $url);
            if ($abs !== '') {
                $out[] = $abs;
            }
        }

        return $out;
    }

    /**
     * URL für CRM-Backend-Vorschau (modules/website/…).
     */
    public static function adminPreviewUrlFromPath(string $filePath): string
    {
        $filePath = str_replace('\\', '/', trim($filePath));
        return '../../' . ltrim($filePath, '/');
    }

    /**
     * @return array{ok:bool,message?:string,media?:array<string,mixed>}
     */
    public static function handleUpload(array $file, ?int $userId = null, ?string $alt = null, ?string $title = null): array
    {
        self::ensureUploadDir();
        if (empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
            return ['ok' => false, 'message' => 'Keine Datei empfangen.'];
        }
        if (!empty($file['error']) && (int) $file['error'] !== UPLOAD_ERR_OK) {
            return ['ok' => false, 'message' => 'Upload-Fehler (Code ' . (int) $file['error'] . ').'];
        }
        if ((int) ($file['size'] ?? 0) > 8 * 1024 * 1024) {
            return ['ok' => false, 'message' => 'Datei zu groß (max. 8 MB).'];
        }

        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = $finfo ? finfo_file($finfo, $file['tmp_name']) : '';
        if ($finfo) {
            finfo_close($finfo);
        }
        if (!in_array($mime, self::$allowedMime, true)) {
            return ['ok' => false, 'message' => 'Dateityp nicht erlaubt. Erlaubt: JPG, PNG, GIF, WebP, SVG.'];
        }

        $orig = (string) ($file['name'] ?? 'upload');
        $ext = strtolower(pathinfo($orig, PATHINFO_EXTENSION));
        $safeExt = preg_replace('/[^a-z0-9]/', '', $ext) ?: 'jpg';
        $filename = 'web_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $safeExt;
        $relPath = self::UPLOAD_SUBDIR . '/' . $filename;
        $target = self::uploadDirAbs() . '/' . $filename;

        if (!move_uploaded_file($file['tmp_name'], $target)) {
            return ['ok' => false, 'message' => 'Datei konnte nicht gespeichert werden.'];
        }

        $webpRel = null;
        if (in_array($mime, ['image/jpeg', 'image/png'], true) && function_exists('imagewebp')) {
            $webpFilename = preg_replace('/\.[^.]+$/', '.webp', $filename);
            $webpTarget = self::uploadDirAbs() . '/' . $webpFilename;
            $img = $mime === 'image/jpeg' ? @imagecreatefromjpeg($target) : @imagecreatefrompng($target);
            if ($img) {
                if (@imagewebp($img, $webpTarget, 82)) {
                    $webpRel = self::UPLOAD_SUBDIR . '/' . $webpFilename;
                }
                imagedestroy($img);
            }
        }

        if (!db()->tableExists('website_media')) {
            return [
                'ok' => true,
                'media' => self::rowToPublic([
                    'id' => 0,
                    'filename' => $filename,
                    'original_name' => $orig,
                    'file_path' => $relPath,
                    'mime_type' => $mime,
                    'file_size' => (int) $file['size'],
                    'alt_text' => $alt,
                    'title' => $title ?: pathinfo($orig, PATHINFO_FILENAME),
                    'created_at' => date('Y-m-d H:i:s'),
                ]),
            ];
        }

        $id = (int) db()->insert('website_media', [
            'filename' => $filename,
            'original_name' => $orig,
            'file_path' => $relPath,
            'mime_type' => $mime,
            'file_size' => (int) $file['size'],
            'alt_text' => $alt ?: null,
            'title' => $title ?: pathinfo($orig, PATHINFO_FILENAME),
            'user_id' => $userId,
        ] + (db()->columnExists('website_media', 'webp_path') && $webpRel ? ['webp_path' => $webpRel] : []));

        $row = db()->fetchOne('SELECT * FROM website_media WHERE id = ?', [$id]);
        return ['ok' => true, 'media' => self::rowToPublic($row ?: [])];
    }

    /** @return list<array<string,mixed>> */
    public static function listAll(int $limit = 200): array
    {
        if (!db()->tableExists('website_media')) {
            return [];
        }
        $rows = db()->fetchAll(
            'SELECT * FROM website_media ORDER BY created_at DESC, id DESC LIMIT ' . max(1, min(500, $limit))
        );
        return array_map([self::class, 'rowToPublic'], $rows);
    }

    public static function getById(int $id): ?array
    {
        if (!db()->tableExists('website_media') || $id <= 0) {
            return null;
        }
        $row = db()->fetchOne('SELECT * FROM website_media WHERE id = ?', [$id]);
        return $row ? self::rowToPublic($row) : null;
    }

    public static function deleteById(int $id): bool
    {
        if (!db()->tableExists('website_media') || $id <= 0) {
            return false;
        }
        $row = db()->fetchOne('SELECT * FROM website_media WHERE id = ?', [$id]);
        if (!$row) {
            return false;
        }
        $abs = dirname(__DIR__, 2) . '/' . str_replace('\\', '/', $row['file_path']);
        if (is_file($abs)) {
            @unlink($abs);
        }
        if (!empty($row['webp_path'])) {
            $webpAbs = dirname(__DIR__, 2) . '/' . str_replace('\\', '/', $row['webp_path']);
            if (is_file($webpAbs)) {
                @unlink($webpAbs);
            }
        }
        db()->delete('website_media', 'id = ?', [$id]);
        return true;
    }

    public static function updateMeta(int $id, ?string $alt, ?string $title): void
    {
        if (!db()->tableExists('website_media') || $id <= 0) {
            return;
        }
        db()->update('website_media', [
            'alt_text' => $alt !== null && $alt !== '' ? $alt : null,
            'title' => $title !== null && $title !== '' ? $title : null,
        ], 'id = ?', [$id]);
    }

    /**
     * @param array<string,mixed> $row
     * @return array<string,mixed>
     */
    public static function rowToPublic(array $row): array
    {
        $path = (string) ($row['file_path'] ?? '');
        $webpPath = (string) ($row['webp_path'] ?? '');
        $publicPath = ($webpPath !== '' && is_file(dirname(__DIR__, 2) . '/' . str_replace('\\', '/', $webpPath)))
            ? $webpPath
            : $path;
        return [
            'id' => (int) ($row['id'] ?? 0),
            'filename' => (string) ($row['filename'] ?? ''),
            'original_name' => (string) ($row['original_name'] ?? ''),
            'file_path' => $path,
            'webp_path' => $webpPath,
            'public_url' => self::publicUrlFromPath($publicPath),
            'admin_url' => self::adminPreviewUrlFromPath($path),
            'mime_type' => (string) ($row['mime_type'] ?? ''),
            'file_size' => (int) ($row['file_size'] ?? 0),
            'alt_text' => (string) ($row['alt_text'] ?? ''),
            'title' => (string) ($row['title'] ?? ''),
            'created_at' => (string) ($row['created_at'] ?? ''),
        ];
    }

    /** Normalisiert Bild-URLs für die Poolshop-Anzeige. */
    public static function normalizeContentForPoolshop(string $html): string
    {
        if ($html === '') {
            return $html;
        }
        $html = preg_replace(
            '#\ssrc=(["\'])\.\./\.\./' . preg_quote(self::UPLOAD_SUBDIR, '#') . '/([^"\']+)\1#i',
            ' src="../' . self::UPLOAD_SUBDIR . '/$2"',
            $html
        ) ?? $html;
        $prefix = self::UPLOAD_SUBDIR . '/';
        return preg_replace_callback(
            '/\ssrc=(["\'])(?!https?:\/\/|\/|\\.\\.\\/)([^"\']+)\1/i',
            static function ($m) use ($prefix) {
                $src = $m[2];
                if (strpos($src, $prefix) === 0) {
                    return ' src="' . self::publicUrlFromPath($src) . '"';
                }
                return $m[0];
            },
            $html
        ) ?? $html;
    }

    /** Bild-URLs im HTML für den Poolshop absolut setzen (Subdomain-tauglich). */
    public static function absolutizeContentMediaUrls(string $html): string
    {
        if ($html === '') {
            return $html;
        }

        return preg_replace_callback(
            '/\ssrc=(["\'])([^"\']+)\1/i',
            static function (array $m): string {
                $src = trim($m[2]);
                if ($src === '' || preg_match('#^https?://#i', $src) || strpos($src, 'data:') === 0) {
                    return $m[0];
                }
                if (strpos($src, 'uploads/') !== false) {
                    return ' src="' . htmlspecialchars(self::absolutePoolshopUrl($src), ENT_QUOTES, 'UTF-8') . '"';
                }

                return $m[0];
            },
            $html
        ) ?? $html;
    }
}
