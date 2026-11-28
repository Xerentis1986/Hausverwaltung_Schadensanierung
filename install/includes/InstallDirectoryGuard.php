<?php
/**
 * Sperrt den Ordner install/ nach abgeschlossener Installation
 * (nur PHP-Guard – keine Apache „Deny all“, um 403-Konflikte auf Shared Hosting zu vermeiden)
 */

class InstallDirectoryGuard
{
    private static function htaccessPath(): string
    {
        return CRM_INSTALL_DIR . '/.htaccess';
    }

    private static function markerPath(): string
    {
        return CRM_INSTALL_DIR . '/.directory_locked';
    }

    public static function isLocked(): bool
    {
        return is_file(self::markerPath());
    }

    public static function lock(): bool
    {
        $content = <<<'HTACCESS'
# AUTO-GENERATED – Installer abgeschlossen
# Zugriff nur noch per PHP-Guard (kein Apache-Block, verhindert 403-Fehler auf manchen Hostern)
Options -Indexes

# Statische Installer-Assets weiterhin erlauben (CSS)
<IfModule mod_authz_core.c>
    <FilesMatch "\.(css|png|jpg|jpeg|gif|svg|webp|ico)$">
        Require all granted
    </FilesMatch>
</IfModule>

HTACCESS;

        if (file_put_contents(self::htaccessPath(), $content) === false) {
            return false;
        }

        return touch(self::markerPath()) !== false;
    }

    public static function unlock(): bool
    {
        $content = <<<'HTACCESS'
# Installer – während der Einrichtung geöffnet
Options -Indexes

HTACCESS;

        if (file_put_contents(self::htaccessPath(), $content) === false) {
            return false;
        }

        if (is_file(self::markerPath())) {
            @unlink(self::markerPath());
        }

        return true;
    }

    /**
     * PHP-Fallback – zeigt Hinweis statt Apache-403
     */
    public static function enforcePhpGuard(): void
    {
        if (!self::isLocked()) {
            return;
        }

        $base = dirname(dirname($_SERVER['SCRIPT_NAME'] ?? ''));
        $base = str_replace('\\', '/', $base);
        if ($base === '/' || $base === '.') {
            $base = '';
        }
        $loginUrl = rtrim($base, '/') . '/login.php';
        $unlockUrl = rtrim($base, '/') . '/unlock_install.php';

        http_response_code(403);
        header('Content-Type: text/html; charset=utf-8');
        echo '<!DOCTYPE html><html lang="de"><head><meta charset="UTF-8"><title>Installer gesperrt</title></head><body>';
        echo '<h1>Installationsordner gesperrt</h1>';
        echo '<p>Die Einrichtung ist abgeschlossen. Der Web-Installer ist nicht mehr verfügbar.</p>';
        echo '<p><a href="' . htmlspecialchars($loginUrl, ENT_QUOTES, 'UTF-8') . '">Zum Login</a></p>';
        echo '<p style="color:#666;font-size:0.9em;">Notfall-Entsperrung: <a href="' . htmlspecialchars($unlockUrl, ENT_QUOTES, 'UTF-8') . '">unlock_install.php</a> (danach Datei löschen)</p>';
        echo '</body></html>';
        exit;
    }
}
