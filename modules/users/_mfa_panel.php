<?php
/**
 * MFA-Bereich im Benutzerprofil.
 * Erwartet: $currentUser, optional $mfaBackupCodes, $mfaQrSvg, $mfaOtpUrl, $mfaSetupSecret
 */
require_once __DIR__ . '/../../includes/mfa.php';
$mfaOn = class_exists('Mfa') && Mfa::tablesReady() && Mfa::isEnabledForUser($currentUser);
$mfaMust = class_exists('Mfa') && Mfa::tablesReady() && Mfa::mustEnroll($currentUser);
$account = (string) ($currentUser['username'] ?? $currentUser['email'] ?? 'user');
?>
<div id="mfa" class="form-container" style="margin-top:16px;">
    <div class="form-section">
        <h3>Zwei-Faktor-Authentifizierung (Authenticator)</h3>
        <?php if (!empty($_SESSION['mfa_setup_required']) || $mfaMust): ?>
            <div class="alert alert-error">MFA ist für Ihr Konto verpflichtend. Bitte jetzt einrichten.</div>
        <?php endif; ?>
        <p class="hint">Apps: Microsoft Authenticator, Google Authenticator, Authy u. a. Secrets werden nicht angezeigt, nachdem sie gespeichert sind.</p>

        <?php if (!empty($mfaBackupCodes) && is_array($mfaBackupCodes)): ?>
            <div class="alert alert-success">
                <strong>Backup-Codes (jetzt notieren, werden nicht erneut im Klartext gezeigt):</strong>
                <ul>
                    <?php foreach ($mfaBackupCodes as $bc): ?>
                        <li><code><?php echo htmlspecialchars((string) $bc); ?></code></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <?php if ($mfaOn): ?>
            <p><span class="status-badge status-active">Aktiv</span>
                <?php if (!empty($currentUser['mfa_confirmed_at'])): ?>
                    seit <?php echo htmlspecialchars(date('d.m.Y H:i', strtotime((string) $currentUser['mfa_confirmed_at']))); ?>
                <?php endif; ?>
            </p>
            <form method="POST">
                <input type="hidden" name="mfa_regenerate_backup" value="1">
                <div class="form-row">
                    <div class="form-group">
                        <label for="mfa_regen_code">Authenticator-Code für neue Backup-Codes</label>
                        <input type="text" id="mfa_regen_code" name="mfa_code" inputmode="numeric" autocomplete="one-time-code" required>
                    </div>
                </div>
                <button type="submit" class="btn btn-secondary">Neue Backup-Codes erzeugen</button>
            </form>
            <form method="POST" style="margin-top:16px;" onsubmit="return confirm('MFA wirklich deaktivieren?');">
                <input type="hidden" name="mfa_disable" value="1">
                <div class="form-row">
                    <div class="form-group">
                        <label for="mfa_off_pw">Aktuelles Passwort</label>
                        <input type="password" id="mfa_off_pw" name="password" required>
                    </div>
                    <div class="form-group">
                        <label for="mfa_off_code">App- oder Backup-Code</label>
                        <input type="text" id="mfa_off_code" name="mfa_code" required>
                    </div>
                </div>
                <button type="submit" class="btn btn-danger">MFA deaktivieren</button>
            </form>
        <?php else: ?>
            <?php
            $secret = (string) ($mfaSetupSecret ?? '');
            $otp = (string) ($mfaOtpUrl ?? '');
            $qr = (string) ($mfaQrSvg ?? '');
            ?>
            <?php if ($secret !== ''): ?>
                <p class="hint">QR-Code mit der App scannen oder Geheimnis manuell eintragen, danach den 6-stelligen Code bestätigen.</p>
                <?php if ($qr !== ''): ?>
                    <div class="mfa-qr"><?php echo $qr; ?></div>
                <?php endif; ?>
                <p><strong>Geheimnis:</strong> <code><?php echo htmlspecialchars($secret); ?></code></p>
                <p class="hint">otpauth: <code><?php echo htmlspecialchars($otp); ?></code></p>
                <form method="POST">
                    <input type="hidden" name="mfa_confirm" value="1">
                    <div class="form-group">
                        <label for="mfa_confirm_code">Code aus der App *</label>
                        <input type="text" id="mfa_confirm_code" name="mfa_code" inputmode="numeric" autocomplete="one-time-code" required autofocus>
                    </div>
                    <button type="submit" class="btn btn-primary">MFA aktivieren</button>
                </form>
            <?php else: ?>
                <form method="POST">
                    <input type="hidden" name="mfa_start" value="1">
                    <button type="submit" class="btn btn-primary">MFA einrichten</button>
                </form>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>
