<?php
/**
 * Eigenes Benutzerprofil
 */
declare(strict_types=1);

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../settings/settings.class.php';

initDatabase();
Auth::requireLogin();

$user = Auth::getCurrentUser();
if (!$user) {
    header('Location: ../../login.php');
    exit;
}

$error = '';
$success = '';
$mfaBackupCodes = [];
$mfaQrSvg = '';
$mfaOtpUrl = '';
$mfaSetupSecret = '';
$currentUser = $user;
$mfaLib = __DIR__ . '/../../includes/mfa.php';
if (is_file($mfaLib)) {
    require_once $mfaLib;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['mfa_start']) && class_exists('Mfa')) {
    $mfaSetupSecret = Mfa::generateSecret();
    $_SESSION['mfa_setup_secret'] = $mfaSetupSecret;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['mfa_confirm']) && class_exists('Mfa')) {
    $secret = (string) ($_SESSION['mfa_setup_secret'] ?? '');
    $res = Mfa::enableForUser((int) $user['id'], $secret, (string) ($_POST['mfa_code'] ?? ''));
    if (!empty($res['ok'])) {
        unset($_SESSION['mfa_setup_secret'], $_SESSION['mfa_setup_required']);
        $mfaBackupCodes = $res['backup_codes'] ?? [];
        $success = $res['message'];
        $user = Auth::getCurrentUser();
        $currentUser = $user;
    } else {
        $error = $res['message'] ?? 'MFA konnte nicht aktiviert werden.';
        $mfaSetupSecret = $secret;
    }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['mfa_disable']) && class_exists('Mfa')) {
    $res = Mfa::disableForUser((int) $user['id'], (string) ($_POST['password'] ?? ''), (string) ($_POST['mfa_code'] ?? ''), $user);
    if (!empty($res['ok'])) {
        $success = $res['message'];
        $user = Auth::getCurrentUser();
        $currentUser = $user;
        if (class_exists('Mfa') && Mfa::mustEnroll($user)) {
            $_SESSION['mfa_setup_required'] = 1;
        }
    } else {
        $error = $res['message'] ?? 'Deaktivieren fehlgeschlagen.';
    }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['mfa_regenerate_backup']) && class_exists('Mfa')) {
    $res = Mfa::regenerateBackupCodes((int) $user['id'], (string) ($_POST['mfa_code'] ?? ''), $user);
    if (!empty($res['ok'])) {
        $mfaBackupCodes = $res['backup_codes'] ?? [];
        $success = $res['message'];
    } else {
        $error = $res['message'] ?? 'Backup-Codes konnten nicht erzeugt werden.';
    }
}

if ($mfaSetupSecret !== '' && class_exists('Mfa')) {
    $account = (string) ($user['username'] ?? $user['email'] ?? 'user');
    $mfaOtpUrl = Mfa::otpAuthUrl($mfaSetupSecret, $account);
    $mfaQrSvg = Mfa::qrSvg($mfaOtpUrl);
} elseif (!empty($_SESSION['mfa_setup_secret']) && class_exists('Mfa') && !isset($_POST['save_profile'])) {
    $mfaSetupSecret = (string) $_SESSION['mfa_setup_secret'];
    $account = (string) ($user['username'] ?? $user['email'] ?? 'user');
    $mfaOtpUrl = Mfa::otpAuthUrl($mfaSetupSecret, $account);
    $mfaQrSvg = Mfa::qrSvg($mfaOtpUrl);
}

$roles = Settings::getUserRoles();
$roleLabel = $roles[$user['role'] ?? ''] ?? ($user['role'] ?? '');

$isMfaPost = isset($_POST['mfa_start']) || isset($_POST['mfa_confirm'])
    || isset($_POST['mfa_disable']) || isset($_POST['mfa_regenerate_backup']);
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$isMfaPost) {
    $result = Auth::updateOwnProfile($_POST);
    if ($result['success']) {
        $success = $result['message'];
        $user = Auth::getCurrentUser();
    } else {
        $error = $result['message'];
    }
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mein Profil - CRM & ERP</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
</head>
<body>
    <?php include __DIR__ . '/../../templates/header.php'; ?>
    <?php include __DIR__ . '/../../templates/navigation.php'; ?>

    <main class="main-content">
        <div class="page-header">
            <h1>Mein Profil</h1>
            <a href="../../index.php" class="btn btn-secondary">← Dashboard</a>
        </div>

        <?php if ($success): ?>
            <div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>

        <form method="POST" class="form-container" style="max-width:720px;">
            <div class="form-section">
                <h3>Kontodaten</h3>

                <div class="form-group">
                    <label>Benutzername</label>
                    <input type="text" class="form-control" value="<?php echo htmlspecialchars($user['username'] ?? ''); ?>" readonly disabled>
                    <small class="hint">Der Benutzername kann nur durch einen Administrator geändert werden.</small>
                </div>

                <div class="form-group">
                    <label for="email">E-Mail *</label>
                    <input type="email" id="email" name="email" class="form-control" required
                           value="<?php echo htmlspecialchars($user['email'] ?? ''); ?>">
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="first_name">Vorname</label>
                        <input type="text" id="first_name" name="first_name" class="form-control"
                               value="<?php echo htmlspecialchars($user['first_name'] ?? ''); ?>">
                    </div>
                    <div class="form-group">
                        <label for="last_name">Nachname</label>
                        <input type="text" id="last_name" name="last_name" class="form-control"
                               value="<?php echo htmlspecialchars($user['last_name'] ?? ''); ?>">
                    </div>
                </div>

                <?php if (db()->columnExists('users', 'job_position')): ?>
                <div class="form-group">
                    <label for="job_position">Position / Funktion</label>
                    <input type="text" id="job_position" name="job_position" class="form-control"
                           value="<?php echo htmlspecialchars($user['job_position'] ?? ''); ?>"
                           placeholder="z. B. Projektleiter">
                </div>
                <?php endif; ?>

                <?php if (db()->columnExists('users', 'phone') || db()->columnExists('users', 'mobile')): ?>
                <div class="form-row">
                    <?php if (db()->columnExists('users', 'phone')): ?>
                    <div class="form-group">
                        <label for="phone">Telefon (Festnetz)</label>
                        <input type="text" id="phone" name="phone" class="form-control"
                               value="<?php echo htmlspecialchars($user['phone'] ?? ''); ?>">
                    </div>
                    <?php endif; ?>
                    <?php if (db()->columnExists('users', 'mobile')): ?>
                    <div class="form-group">
                        <label for="mobile">Mobil</label>
                        <input type="text" id="mobile" name="mobile" class="form-control"
                               value="<?php echo htmlspecialchars($user['mobile'] ?? ''); ?>">
                    </div>
                    <?php endif; ?>
                </div>
                <?php endif; ?>

                <div class="form-group">
                    <label>Rolle</label>
                    <input type="text" class="form-control" value="<?php echo htmlspecialchars($roleLabel); ?>" readonly disabled>
                </div>

                <?php if (!empty($user['last_login'])): ?>
                <div class="form-group">
                    <label>Letzter Login</label>
                    <input type="text" class="form-control" value="<?php echo htmlspecialchars(date('d.m.Y H:i', strtotime((string) $user['last_login']))); ?>" readonly disabled>
                </div>
                <?php endif; ?>
            </div>

            <div class="form-section">
                <h3>Passwort ändern</h3>
                <p class="hint" style="margin-top:0;">Felder leer lassen, wenn das Passwort unverändert bleiben soll.<?php
                    if (class_exists('AppSecurity')) {
                        echo ' Regeln: ' . htmlspecialchars(AppSecurity::passwordHint()) . '.';
                    }
                ?></p>

                <div class="form-group">
                    <label for="current_password">Aktuelles Passwort</label>
                    <input type="password" id="current_password" name="current_password" class="form-control" autocomplete="current-password">
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="new_password">Neues Passwort</label>
                        <input type="password" id="new_password" name="new_password" class="form-control" autocomplete="new-password" minlength="<?php echo class_exists('AppSecurity') ? (int) AppSecurity::passwordMinLength() : 6; ?>">
                    </div>
                    <div class="form-group">
                        <label for="new_password_confirm">Neues Passwort (Bestätigung)</label>
                        <input type="password" id="new_password_confirm" name="new_password_confirm" class="form-control" autocomplete="new-password" minlength="<?php echo class_exists('AppSecurity') ? (int) AppSecurity::passwordMinLength() : 6; ?>">
                    </div>
                </div>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary">Speichern</button>
                <a href="../../index.php" class="btn btn-secondary">Abbrechen</a>
            </div>
        </form>
        <?php include __DIR__ . '/_mfa_panel.php'; ?>
    </main>

    <?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
