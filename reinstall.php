<?php
/**
 * Entsperrt den Installer für eine Neuinstallation (Token von der Abschlussseite)
 *
 * Aufruf: /reinstall.php?token=IHR_TOKEN
 */

define('CRM_ROOT', __DIR__);
define('CRM_INSTALL_DIR', CRM_ROOT . '/install');

require_once CRM_INSTALL_DIR . '/includes/InstallLock.php';
require_once CRM_INSTALL_DIR . '/includes/InstallDirectoryGuard.php';

$token = trim((string) ($_GET['token'] ?? ''));
$lock = InstallLock::read();

if ($token === '' || !$lock) {
    http_response_code(403);
    echo '<!DOCTYPE html><html lang="de"><head><meta charset="UTF-8"><title>Ungültig</title></head><body>';
    echo '<h1>Neuinstallation nicht möglich</h1><p>Token fehlt oder Installation wurde nicht abgeschlossen.</p>';
    echo '<p><a href="login.php">Zum Login</a></p></body></html>';
    exit;
}

$stored = (string) ($lock['reinstall_token'] ?? '');
if ($stored === '' || !hash_equals($stored, $token)) {
    http_response_code(403);
    echo '<!DOCTYPE html><html lang="de"><head><meta charset="UTF-8"><title>Ungültig</title></head><body>';
    echo '<h1>Ungültiger Token</h1><p>Der Neuinstallations-Link ist ungültig oder abgelaufen.</p>';
    echo '<p><a href="login.php">Zum Login</a></p></body></html>';
    exit;
}

InstallDirectoryGuard::unlock();
InstallLock::remove();

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}
$_SESSION['install_reinstall_confirmed'] = true;

header('Location: install/index.php?step=requirements');
exit;
