<?php
/**
 * Anwendungsseitige HTTP-Sicherheitsheader.
 * Perimeter-Firewall und WAF liegen im Verantwortungsbereich des Hosters.
 */
declare(strict_types=1);

if (!function_exists('crm_send_security_headers')) {
    function crm_send_security_headers(): void
    {
        if (headers_sent()) {
            return;
        }
        header('X-Frame-Options: SAMEORIGIN');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: same-origin');
        header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
        header('X-XSS-Protection: 0');
    }
}

crm_send_security_headers();
