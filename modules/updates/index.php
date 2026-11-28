<?php
/**
 * System-Updates: Pull vom Update-Hub + manuelles ZIP (Admin / Masteruser).
 */
require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../../includes/UpdateService.php';
require_once __DIR__ . '/../../includes/RemoteUpdateService.php';
require_once __DIR__ . '/../../includes/system_control.php';
require_once __DIR__ . '/../settings/settings.class.php';

initDatabase();
Auth::requireLogin();
if (!Auth::isAdmin() && !Auth::isMasterUser()) {
    http_response_code(403);
    die('Nur Administrator und Masteruser dürfen Updates einspielen.');
}

$csrf = SystemControl::csrfToken();
$result = null;
$checkResult = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!SystemControl::csrfCheck($_POST['csrf'] ?? '')) {
        $result = ['success' => false, 'message' => 'CSRF-Token ungültig. Bitte die Seite neu laden.'];
    } else {
        $action = (string) ($_POST['action'] ?? 'zip');
        if ($action === 'save') {
            try {
                RemoteUpdateService::saveSettings(
                    (string) ($_POST['update_server_url'] ?? ''),
                    (string) Settings::get(RemoteUpdateService::SETTING_INSTANCE, ''),
                    '',
                    (string) ($_POST['update_pubkey'] ?? ''),
                    !empty($_POST['update_auto_apply'])
                );
                $result = ['success' => true, 'message' => 'Update-Einstellungen gespeichert.'];
            } catch (Throwable $e) {
                $result = ['success' => false, 'message' => $e->getMessage()];
            }
        } elseif ($action === 'enroll') {
            $enroll = RemoteUpdateService::ensureRegistered(true);
            $result = !empty($enroll['success']) ? RemoteUpdateService::check(true) : $enroll;
            $checkResult = !empty($result['manifest']) ? $result : $checkResult;
        } elseif ($action === 'check') {
            $checkResult = RemoteUpdateService::check(true);
            $result = $checkResult;
        } elseif ($action === 'apply') {
            $result = RemoteUpdateService::apply(
                !empty($_POST['confirm_unsigned']),
                !empty($_POST['confirm_no_backup'])
            );
        } elseif ($action === 'rollback') {
            $result = RemoteUpdateService::rollback();
        } elseif (isset($_FILES['update_zip'])) {
            $file = $_FILES['update_zip'];
            if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                $result = ['success' => false, 'message' => 'Bitte eine ZIP-Datei auswählen.'];
            } else {
                $ext = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
                if ($ext !== 'zip') {
                    $result = ['success' => false, 'message' => 'Nur ZIP-Dateien sind erlaubt.'];
                } else {
                    $result = UpdateService::applyUploadedZip((string) $file['tmp_name'], (string) $file['name']);
                }
            }
        }
    }
}

$appVersion = RemoteUpdateService::currentAppVersion();
$serverUrl = RemoteUpdateService::apiBase();
$selfUrl = RemoteUpdateService::publicBaseUrl();
$instanceId = (string) Settings::get(RemoteUpdateService::SETTING_INSTANCE, '');
$tokenHint = RemoteUpdateService::tokenHint();
$pubkey = RemoteUpdateService::hubPublicKey();
$autoApply = Settings::get(RemoteUpdateService::SETTING_AUTO, '0') === '1';
$last = RemoteUpdateService::lastCheck();
$lastLog = RemoteUpdateService::lastLog();
$hasBackup = RemoteUpdateService::hasLocalBackup();
$currentVersion = (string) Settings::get('system_update_version', '');
$manifest = is_array($checkResult['manifest'] ?? null) ? $checkResult['manifest'] : ($last ?: []);
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Updates – MasterDesk Pro</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
</head>
<body>
<?php include __DIR__ . '/../../templates/header.php'; ?>
<?php include __DIR__ . '/../../templates/navigation.php'; ?>

<main class="main-content">
    <div class="page-header">
        <h1>System-Updates</h1>
    </div>
    <p>Diese Instanz <strong>zieht</strong> Pakete vom Update-Hub (License-Server). Instanz-ID, Token und die laufende Version werden über die öffentliche URL automatisch gemeldet.</p>
    <p>
        Installierte Version: <strong><?= htmlspecialchars($appVersion, ENT_QUOTES, 'UTF-8') ?></strong>
        <?php if ($selfUrl !== ''): ?>
            · URL: <code><?= htmlspecialchars($selfUrl, ENT_QUOTES, 'UTF-8') ?></code>
        <?php endif; ?>
        <?php if ($currentVersion !== '' && $currentVersion !== $appVersion): ?>
            · letzte Paket-Version: <strong><?= htmlspecialchars($currentVersion, ENT_QUOTES, 'UTF-8') ?></strong>
        <?php endif; ?>
    </p>

    <?php if (is_array($result)): ?>
        <div class="alert <?= !empty($result['success']) ? 'alert-success' : 'alert-error' ?>">
            <?= htmlspecialchars((string) ($result['message'] ?? ''), ENT_QUOTES, 'UTF-8') ?>
        </div>
        <?php if (!empty($result['log']) && is_array($result['log'])): ?>
            <pre style="background:#0f172a;color:#e2e8f0;padding:12px;border-radius:8px;overflow:auto;"><?= htmlspecialchars(implode("\n", $result['log']), ENT_QUOTES, 'UTF-8') ?></pre>
        <?php endif; ?>
    <?php endif; ?>

    <section class="card" style="padding:20px;margin-bottom:20px;">
        <h2 style="margin-top:0;">Updateserver</h2>
        <form method="post">
            <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="action" value="save">
            <label for="update_server_url"><strong>API-Basis-URL</strong></label>
            <input type="url" id="update_server_url" name="update_server_url" value="<?= htmlspecialchars($serverUrl, ENT_QUOTES, 'UTF-8') ?>" style="width:100%;padding:8px;margin:6px 0 12px;" placeholder="https://www.codekreativ.at/license_server/api">
            <p style="color:#64748b;font-size:0.9rem;">Allowlist: Host des License-Servers. Endpunkte: <code>update_check.php</code>, <code>update_heartbeat.php</code>, <code>update_download.php</code>, <code>update_register.php</code>.</p>

            <p style="margin:12px 0 8px;"><strong>Automatische Anmeldung</strong></p>
            <p style="color:#64748b;font-size:0.9rem;">
                Instanz-ID und Token werden über die URL
                <code><?= htmlspecialchars($selfUrl !== '' ? $selfUrl : 'https://www.codekreativ.at/masterdesk/', ENT_QUOTES, 'UTF-8') ?></code>
                am Hub gesetzt. Die dort installierte Version (<?= htmlspecialchars($appVersion, ENT_QUOTES, 'UTF-8') ?>) wird per Heartbeat gemeldet.
            </p>
            <?php if ($instanceId !== ''): ?>
                <p style="color:#64748b;font-size:0.85rem;">
                    Instanz-ID: <code><?= htmlspecialchars($instanceId, ENT_QUOTES, 'UTF-8') ?></code>
                    <?php if ($tokenHint !== ''): ?> · Token: <?= htmlspecialchars($tokenHint, ENT_QUOTES, 'UTF-8') ?><?php endif; ?>
                </p>
            <?php else: ?>
                <p style="color:#92400e;font-size:0.85rem;">Noch nicht angemeldet – „Prüfen“ oder „Verbindung erneuern“ startet die URL-Anmeldung.</p>
            <?php endif; ?>

            <label for="update_pubkey"><strong>Öffentlicher Schlüssel (optional, Ed25519 Base64 oder PEM)</strong></label>
            <textarea id="update_pubkey" name="update_pubkey" rows="3" style="width:100%;padding:8px;margin:6px 0 12px;"><?= htmlspecialchars($pubkey, ENT_QUOTES, 'UTF-8') ?></textarea>

            <label style="display:flex;gap:8px;align-items:flex-start;margin-bottom:14px;">
                <input type="checkbox" name="update_auto_apply" value="1" <?= $autoApply ? 'checked' : '' ?>>
                <span>Automatisch einspielen, wenn eine Zielversion zugewiesen ist (nur mit Backup und gültiger Signatur, gedrosselt).</span>
            </label>
            <button type="submit" class="btn">Einstellungen speichern</button>
        </form>
        <form method="post" style="margin-top:10px;">
            <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="action" value="enroll">
            <button type="submit" class="btn btn-secondary">Verbindung über URL erneuern</button>
        </form>
    </section>

    <section class="card" style="padding:20px;margin-bottom:20px;">
        <h2 style="margin-top:0;">Prüfung &amp; Einspielen</h2>
        <?php if (!empty($last['at'])): ?>
            <p>Letzter Check: <strong><?= htmlspecialchars((string) $last['at'], ENT_QUOTES, 'UTF-8') ?></strong>
                – <?= htmlspecialchars((string) ($last['message'] ?? ''), ENT_QUOTES, 'UTF-8') ?></p>
        <?php endif; ?>
        <?php if (!empty($manifest['changelog'])): ?>
            <p><strong>Changelog:</strong> <?= htmlspecialchars((string) $manifest['changelog'], ENT_QUOTES, 'UTF-8') ?></p>
        <?php endif; ?>
        <?php if (!empty($manifest['target_version'])): ?>
            <p>Zugewiesene Version: <code><?= htmlspecialchars((string) $manifest['target_version'], ENT_QUOTES, 'UTF-8') ?></code>
                <?php if (!empty($manifest['force'])): ?><span class="badge" style="background:#fef3c7;padding:2px 8px;border-radius:999px;">Force</span><?php endif; ?>
            </p>
        <?php endif; ?>
        <p style="color:#64748b;font-size:0.9rem;">
            <?= $hasBackup
                ? 'System-Backup vorhanden – Rollback möglich.'
                : 'Kein lokales System-Backup. Vor dem Einspielen unter Verwaltung → Einstellungen → System-Backup eine Kopie anlegen.' ?>
        </p>
        <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;">
            <form method="post">
                <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="action" value="check">
                <button type="submit" class="btn">Prüfen</button>
            </form>
            <form method="post" onsubmit="return confirm('Update vom Server einspielen? Dateien werden überschrieben (nicht config/uploads).');">
                <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="action" value="apply">
                <label style="display:inline-flex;gap:6px;align-items:center;margin-right:10px;font-size:0.9rem;">
                    <input type="checkbox" name="confirm_unsigned" value="1"> Unsigniert bestätigen
                </label>
                <label style="display:inline-flex;gap:6px;align-items:center;margin-right:10px;font-size:0.9rem;">
                    <input type="checkbox" name="confirm_no_backup" value="1"> Ohne Backup fortfahren
                </label>
                <button type="submit" class="btn btn-primary">Einspielen</button>
            </form>
            <form method="post" onsubmit="return confirm('Letztes System-Backup wiederherstellen?');">
                <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="action" value="rollback">
                <button type="submit" class="btn btn-secondary">Rollback (letztes Backup)</button>
            </form>
        </div>
        <?php if ($lastLog !== ''): ?>
            <h3 style="margin-top:18px;">Letztes Protokoll</h3>
            <pre style="background:#0f172a;color:#e2e8f0;padding:12px;border-radius:8px;overflow:auto;"><?= htmlspecialchars($lastLog, ENT_QUOTES, 'UTF-8') ?></pre>
        <?php endif; ?>
    </section>

    <section class="card" style="padding:20px;">
        <h2 style="margin-top:0;">Manuelles ZIP (Notfall)</h2>
        <p style="color:#64748b;font-size:0.9rem;">Nur wenn der Updateserver nicht erreichbar ist. Gleiche Pfad-Allowlist, keine config/uploads.</p>
        <form method="post" enctype="multipart/form-data">
            <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="action" value="zip">
            <label for="update_zip"><strong>Update-ZIP</strong></label>
            <input type="file" id="update_zip" name="update_zip" accept=".zip,application/zip" required>
            <p style="color:#64748b;font-size:0.9rem;">Modul-Pakete unter <code>dist/modules/</code>.</p>
            <button type="submit" class="btn">ZIP einspielen</button>
        </form>
    </section>
</main>
<?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
