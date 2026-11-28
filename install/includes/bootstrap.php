<?php
/**
 * Install-Bootstrap
 */

if (!defined('CRM_ROOT')) {
    define('CRM_ROOT', dirname(__DIR__, 2));
}

if (!defined('CRM_INSTALL_DIR')) {
    define('CRM_INSTALL_DIR', dirname(__DIR__));
}

require_once CRM_INSTALL_DIR . '/includes/InstallLock.php';
require_once CRM_INSTALL_DIR . '/includes/InstallDirectoryGuard.php';
require_once CRM_INSTALL_DIR . '/includes/ComposerInstaller.php';
require_once CRM_INSTALL_DIR . '/includes/RequirementsChecker.php';

InstallDirectoryGuard::enforcePhpGuard();
require_once CRM_INSTALL_DIR . '/includes/ConfigWriter.php';
require_once CRM_INSTALL_DIR . '/includes/SchemaInstaller.php';
require_once CRM_INSTALL_DIR . '/includes/PatchRunner.php';
require_once CRM_INSTALL_DIR . '/includes/InstallEnvironmentSetup.php';
require_once CRM_INSTALL_DIR . '/includes/UserSetup.php';
require_once CRM_INSTALL_DIR . '/includes/CompanySetup.php';
require_once CRM_INSTALL_DIR . '/includes/IndustrySetup.php';
require_once CRM_ROOT . '/includes/IndustryCatalog.php';

function install_session_start(): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }
}

function install_h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function install_redirect(string $step, array $query = []): void
{
    $params = array_merge(['step' => $step], $query);
    header('Location: index.php?' . http_build_query($params));
    exit;
}

function install_flash_set(string $type, string $message): void
{
    install_session_start();
    $_SESSION['install_flash'] = ['type' => $type, 'message' => $message];
}

function install_flash_get(): ?array
{
    install_session_start();
    if (!isset($_SESSION['install_flash'])) {
        return null;
    }
    $flash = $_SESSION['install_flash'];
    unset($_SESSION['install_flash']);
    return $flash;
}
