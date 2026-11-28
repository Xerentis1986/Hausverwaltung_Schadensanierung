<?php
/**
 * Installationsstatus zurücksetzen (Neuinstallation möglich)
 *
 * Aufruf: /reset_install.php?confirm=yes
 * Danach diese Datei vom Server löschen!
 */

define('CRM_ROOT', __DIR__);
define('CRM_INSTALL_DIR', CRM_ROOT . '/install');

require_once CRM_INSTALL_DIR . '/includes/InstallLock.php';
require_once CRM_INSTALL_DIR . '/includes/InstallDirectoryGuard.php';

$confirm = strtolower(trim((string) ($_GET['confirm'] ?? ''))) === 'yes';

header('Content-Type: text/html; charset=utf-8');

if (!$confirm) {
    ?>
    <!DOCTYPE html>
    <html lang="de">
    <head>
        <meta charset="UTF-8">
        <title>Install zurücksetzen</title>
        <style>
            body { font-family: system-ui, sans-serif; max-width: 640px; margin: 40px auto; padding: 0 16px; line-height: 1.5; }
            .warn { background: #fef9c3; color: #854d0e; padding: 14px; border-radius: 8px; margin: 16px 0; }
            .btn { display: inline-block; padding: 10px 18px; background: #b91c1c; color: #fff; text-decoration: none; border-radius: 6px; font-weight: 600; }
            .btn-secondary { background: #64748b; margin-left: 8px; }
            code { background: #f1f5f9; padding: 2px 6px; border-radius: 4px; }
        </style>
    </head>
    <body>
        <h1>Installation zurücksetzen</h1>
        <p>Damit können Sie den Web-Installer erneut durchlaufen.</p>
        <div class="warn">
            <strong>Hinweis:</strong> Die Datenbank und <code>config/db_config.php</code> bleiben unverändert.
            Für eine komplett leere Datenbank müssen Sie die Tabellen separat leeren oder die DB neu anlegen.
        </div>
        <p>
            <a class="btn" href="reset_install.php?confirm=yes">Ja, Installer freigeben</a>
            <a class="btn btn-secondary" href="login.php">Abbrechen</a>
        </p>
    </body>
    </html>
    <?php
    exit;
}

$hadLock = InstallLock::isInstalled();
$wasDirLocked = InstallDirectoryGuard::isLocked();

InstallDirectoryGuard::unlock();
InstallLock::remove();

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}
$_SESSION['install_reinstall_confirmed'] = true;

?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <title>Installer freigegeben</title>
    <meta http-equiv="refresh" content="2;url=install/index.php?step=requirements">
    <style>
        body { font-family: system-ui, sans-serif; max-width: 640px; margin: 40px auto; padding: 0 16px; }
        .ok { background: #dcfce7; color: #166534; padding: 12px; border-radius: 8px; }
        .warn { background: #fef9c3; color: #854d0e; padding: 12px; margin-top: 16px; border-radius: 8px; font-size: 0.95rem; }
    </style>
</head>
<body>
    <h1>Install zurückgesetzt</h1>
    <p class="ok">
        <?php if ($hadLock): ?>Installations-Sperre (<code>config/.install_complete</code>) wurde entfernt.<?php else: ?>Es war keine Installations-Sperre aktiv.<?php endif; ?>
        <?php if ($wasDirLocked): ?><br>Der Ordner <code>install/</code> wurde entsperrt.<?php endif; ?>
    </p>
    <p>Weiterleitung zum Installer … <a href="install/index.php?step=requirements">Jetzt starten</a></p>
    <p class="warn"><strong>Sicherheit:</strong> Löschen Sie <code>reset_install.php</code> nach der Neuinstallation vom Server.</p>
</body>
</html>
