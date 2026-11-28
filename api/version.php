<?php
/**
 * Öffentliche Versionsangabe für den Update-Hub (kein Token, keine DB, keine Secrets).
 */
declare(strict_types=1);

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: public, max-age=60');
header('X-Content-Type-Options: nosniff');

require_once dirname(__DIR__) . '/includes/version.php';

$version = defined('CRM_RELEASE_VERSION') ? (string) CRM_RELEASE_VERSION : '0.0.0';
echo json_encode(
    [
        'product' => 'MasterDeskPro',
        'version' => $version,
    ],
    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
);
