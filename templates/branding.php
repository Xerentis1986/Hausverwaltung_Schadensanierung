<?php
/**
 * Firmen-Branding (Logo / Favicon) – gemeinsame Hilfsfunktionen.
 */
declare(strict_types=1);

if (!function_exists('crm_app_root')) {
    function crm_app_root(): string
    {
        return realpath(__DIR__ . '/..') ?: dirname(__DIR__);
    }
}

if (!function_exists('crm_company_logo_relative')) {
    function crm_company_logo_relative(): string
    {
        if (!class_exists('Settings', false)) {
            $settingsFile = crm_app_root() . '/modules/settings/settings.class.php';
            if (is_readable($settingsFile)) {
                require_once $settingsFile;
            }
        }
        if (class_exists('Settings', false)) {
            $company = Settings::getCompanyData();
            $logo = trim((string) ($company['logo'] ?? ''));
            if ($logo !== '') {
                return ltrim(str_replace('\\', '/', $logo), '/');
            }
        }

        return '';
    }
}

if (!function_exists('crm_company_logo_file_path')) {
    function crm_company_logo_file_path(): ?string
    {
        $relative = crm_company_logo_relative();
        if ($relative !== '') {
            $path = crm_app_root() . '/' . $relative;
            if (is_readable($path)) {
                return $path;
            }
        }

        $fallback = crm_app_root() . '/assets/images/masterdesk-pro-logo.png';

        return is_readable($fallback) ? $fallback : null;
    }
}

if (!function_exists('crm_favicon_mime')) {
    function crm_favicon_mime(string $filePath): string
    {
        $ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
        if ($ext === 'svg') {
            return 'image/svg+xml';
        }
        if ($ext === 'webp') {
            return 'image/webp';
        }
        if ($ext === 'gif') {
            return 'image/gif';
        }
        if ($ext === 'jpg' || $ext === 'jpeg') {
            return 'image/jpeg';
        }
        if (function_exists('mime_content_type')) {
            $detected = mime_content_type($filePath);
            if (is_string($detected) && $detected !== '') {
                return $detected;
            }
        }

        return 'image/png';
    }
}

if (!function_exists('crm_favicon_href')) {
    function crm_favicon_href(): string
    {
        if (!function_exists('crm_path_to_root')) {
            require_once __DIR__ . '/paths.php';
        }

        return crm_path_to_root() . 'favicon.php';
    }
}

if (!function_exists('crm_serve_favicon')) {
    function crm_serve_favicon(): void
    {
        $file = crm_company_logo_file_path();
        if ($file === null) {
            http_response_code(404);
            header('Content-Type: text/plain; charset=UTF-8');
            echo 'Favicon nicht verfügbar.';
            exit;
        }

        $mime = crm_favicon_mime($file);
        $etag = '"' . md5($file . '|' . (string) filemtime($file)) . '"';

        header('Content-Type: ' . $mime);
        header('Cache-Control: public, max-age=86400');
        header('ETag: ' . $etag);

        $ifNoneMatch = $_SERVER['HTTP_IF_NONE_MATCH'] ?? '';
        if ($ifNoneMatch === $etag) {
            http_response_code(304);
            exit;
        }

        readfile($file);
        exit;
    }
}

if (!function_exists('crm_render_favicon_tags')) {
    function crm_render_favicon_tags(): void
    {
        $url = crm_favicon_href();
        $esc = htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
        echo '<link rel="icon" href="' . $esc . '" type="image/png" sizes="32x32" data-crm-favicon="1">' . "\n";
        echo '<link rel="apple-touch-icon" href="' . $esc . '">' . "\n";
    }
}

if (!function_exists('crm_emit_viewport_bootstrap')) {
    function crm_emit_viewport_bootstrap(): void
    {
        echo '<script>(function(){if(document.querySelector("meta[name=viewport]"))return;var m=document.createElement("meta");m.name="viewport";m.content="width=device-width, initial-scale=1.0, viewport-fit=cover";document.head.appendChild(m);})();</script>' . "\n";
    }
}

if (!function_exists('crm_emit_favicon_bootstrap')) {
    function crm_emit_favicon_bootstrap(): void
    {
        if (!function_exists('crm_path_to_root')) {
            require_once __DIR__ . '/paths.php';
        }
        $url = htmlspecialchars(crm_favicon_href(), ENT_QUOTES, 'UTF-8');
        echo '<script>(function(){if(document.querySelector("link[data-crm-favicon]"))return;var h="' . $url . '";var i=document.createElement("link");i.rel="icon";i.type="image/png";i.href=h;i.setAttribute("data-crm-favicon","1");document.head.appendChild(i);var a=document.createElement("link");a.rel="apple-touch-icon";a.href=h;document.head.appendChild(a);})();</script>' . "\n";
    }
}
