<?php
/**
 * PWA-Basispfad und Head-Tags (kein App-Store, installierbar im Browser).
 */
declare(strict_types=1);

if (!function_exists('crm_web_base')) {
    function crm_web_base(): string
    {
        $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
        if (preg_match('#^(.*?)/modules/#', $script, $m)) {
            $base = rtrim($m[1], '/');
            return ($base === '' ? '' : $base) . '/';
        }
        $dir = rtrim(str_replace('\\', '/', dirname($script)), '/');
        if ($dir === '' || $dir === '/' || $dir === '.') {
            return '/';
        }
        return $dir . '/';
    }
}

if (!function_exists('crm_pwa_head_html')) {
    function crm_pwa_head_html(?string $base = null): string
    {
        $base = $base ?? crm_web_base();
        $manifest = htmlspecialchars($base . 'manifest.json', ENT_QUOTES, 'UTF-8');
        $icon = htmlspecialchars($base . 'assets/images/masterdesk-pro-logo.png', ENT_QUOTES, 'UTF-8');
        return '<link rel="manifest" href="' . $manifest . '">'
            . '<meta name="theme-color" content="#2563eb">'
            . '<meta name="mobile-web-app-capable" content="yes">'
            . '<meta name="apple-mobile-web-app-capable" content="yes">'
            . '<meta name="apple-mobile-web-app-status-bar-style" content="default">'
            . '<meta name="apple-mobile-web-app-title" content="MasterDesk">'
            . '<link rel="apple-touch-icon" href="' . $icon . '">'
            . '<link rel="apple-touch-icon" sizes="180x180" href="' . $icon . '">';
    }
}
