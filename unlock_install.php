<?php
/**
 * Notfall: Installationsordner wieder freigeben
 *
 * Aufruf einmal im Browser: /unlock_install.php
 * Danach diese Datei vom Server löschen!
 */

define('CRM_ROOT', __DIR__);
define('CRM_INSTALL_DIR', CRM_ROOT . '/install');

require_once CRM_INSTALL_DIR . '/includes/InstallDirectoryGuard.php';
require_once CRM_INSTALL_DIR . '/includes/InstallLock.php';

$wasLocked = InstallDirectoryGuard::isLocked();
$hadInstallLock = InstallLock::isInstalled();
InstallDirectoryGuard::unlock();
InstallLock::remove();

header('Content-Type: text/html; charset=utf-8');
?><!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <title>Installer entsperrt</title>
    <style>
        body { font-family: system-ui, sans-serif; max-width: 640px; margin: 40px auto; padding: 0 16px; }
        .ok { background: #dcfce7; color: #166534; padding: 12px; border-radius: 8px; }
        .warn { background: #fef9c3; color: #854d0e; padding: 12px; margin-top: 16px; border-radius: 8px; }
    </style>
</head>
<body>
    <h1>Installer entsperrt</h1>
    <p class="ok">
        <?php if ($hadInstallLock): ?>
            Die Installations-Sperre wurde entfernt.<br>
        <?php endif; ?>
        <?php if ($wasLocked): ?>
            Der Ordner <code>install/</code> wurde entsperrt. Sie können den Installer wieder aufrufen.
        <?php else: ?>
            Der Installer-Ordner war bereits offen.
        <?php endif; ?>
    </p>
    <p class="warn">
        <strong>Wichtig:</strong> Löschen Sie die Datei <code>unlock_install.php</code> jetzt vom Server (Sicherheit).
    </p>
    <p>
        <a href="install/index.php">Zum Installer</a> |
        <a href="login.php">Zum Login</a>
    </p>
</body>
</html>
