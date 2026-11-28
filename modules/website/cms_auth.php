<?php
declare(strict_types=1);

require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../settings/settings.class.php';

if (!function_exists('cms_require_access')) {
function cms_require_access(): void
{
    Auth::requireLogin();
    if (Auth::isAdmin()) {
        return;
    }
    $role = isset($_SESSION['role']) ? (string) $_SESSION['role'] : 'user';
    if (Settings::isModuleEnabledForRole('website', $role)) {
        return;
    }
    http_response_code(403);
    echo 'Kein Zugriff auf Website / CMS.';
    exit;
}

function cms_require_admin(): void
{
    Auth::requireLogin();
    if (!Auth::isAdmin()) {
        http_response_code(403);
        echo 'Nur Administratoren.';
        exit;
    }
}

function cms_can_access(): bool
{
    if (!Auth::isLoggedIn()) {
        return false;
    }
    if (Auth::isAdmin()) {
        return true;
    }
    $role = isset($_SESSION['role']) ? (string) $_SESSION['role'] : 'user';
    return Settings::isModuleEnabledForRole('website', $role);
}
}
