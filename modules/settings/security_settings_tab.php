<?php
/**
 * Einstellungen – Tab Sicherheit (MFA, Sitzung, Passwort, IP, Login-Hinweise)
 * Erwartet: $activeTab, $mfaGlobalRequired, $securitySettings
 */
$sec = $securitySettings ?? [];
$pwMin = (int) ($sec['password_min_length'] ?? 8);
?>
<div class="tab-content <?php echo $activeTab === 'security' ? 'active' : ''; ?>">
    <div class="settings-section">
        <h3>Zwei-Faktor-Authentifizierung (TOTP)</h3>
        <p class="hint">
            Authenticator-Apps (z. B. Microsoft Authenticator, Google Authenticator, Authy).
            Jeder Benutzer richtet MFA unter <strong>Profil</strong> ein. Backup-Codes werden einmalig angezeigt.
            Secrets werden verschlüsselt gespeichert und nicht protokolliert.
        </p>
        <form method="POST" action="?tab=security">
            <input type="hidden" name="save_security_settings" value="1">
            <div class="form-group">
                <label>
                    <input type="checkbox" name="mfa_required_global" value="1" <?php echo !empty($sec['mfa_required_global']) || !empty($mfaGlobalRequired) ? 'checked' : ''; ?>>
                    MFA für alle Benutzer verpflichtend
                </label>
                <p class="hint">Ohne eingerichtete App müssen sich Benutzer nach dem Passwort einmalig im Profil anmelden und MFA aktivieren. Zusätzlich kann MFA je Benutzer in der Benutzerverwaltung erzwungen werden.</p>
            </div>

            <h3>Sitzungs-Timeout</h3>
            <p class="hint">Nach Inaktivität wird die Sitzung serverseitig ungültig. 0 = kein Timeout durch die Anwendung (Session des PHP-Servers bleibt maßgeblich).</p>
            <div class="form-group">
                <label for="security_session_timeout_minutes">Timeout in Minuten</label>
                <input type="number" id="security_session_timeout_minutes" name="security_session_timeout_minutes" min="0" max="10080" value="<?php echo (int) ($sec['session_timeout_minutes'] ?? 120); ?>">
            </div>

            <h3>Passwortregeln</h3>
            <p class="hint">Gelten beim Anlegen und Ändern von Benutzerpasswörtern (Profil und Benutzerverwaltung).</p>
            <div class="form-row">
                <div class="form-group">
                    <label for="security_password_min_length">Mindestlänge</label>
                    <input type="number" id="security_password_min_length" name="security_password_min_length" min="6" max="128" value="<?php echo $pwMin; ?>">
                </div>
            </div>
            <div class="form-group">
                <label><input type="checkbox" name="security_password_require_upper" value="1" <?php echo !empty($sec['password_require_upper']) ? 'checked' : ''; ?>> Großbuchstabe erforderlich</label>
            </div>
            <div class="form-group">
                <label><input type="checkbox" name="security_password_require_lower" value="1" <?php echo !empty($sec['password_require_lower']) ? 'checked' : ''; ?>> Kleinbuchstabe erforderlich</label>
            </div>
            <div class="form-group">
                <label><input type="checkbox" name="security_password_require_digit" value="1" <?php echo !empty($sec['password_require_digit']) ? 'checked' : ''; ?>> Ziffer erforderlich</label>
            </div>
            <div class="form-group">
                <label><input type="checkbox" name="security_password_require_special" value="1" <?php echo !empty($sec['password_require_special']) ? 'checked' : ''; ?>> Sonderzeichen erforderlich</label>
            </div>

            <h3>IP-Freigabe für die Administration</h3>
            <p class="hint">
                Optional: Nur diese IPv4/IPv6-Adressen oder CIDR-Netze dürfen die Admin-Oberfläche nutzen.
                Leer = keine Einschränkung. Der <strong>Masteruser wird nie ausgesperrt</strong>.
                Eine Perimeter-Firewall bzw. WAF liegt im Verantwortungsbereich des Hosters.
            </p>
            <div class="form-group">
                <label for="security_admin_ip_allowlist">Freigabeliste (Komma oder Zeile)</label>
                <textarea id="security_admin_ip_allowlist" name="security_admin_ip_allowlist" rows="3" placeholder="192.0.2.10, 2001:db8::/32"><?php echo htmlspecialchars((string) ($sec['admin_ip_allowlist'] ?? '')); ?></textarea>
            </div>

            <h3>Hinweis bei wiederholten Fehlanmeldungen</h3>
            <p class="hint">E-Mail über den hinterlegten SMTP-Versand, ohne Passwörter und ohne Klartext-IP.</p>
            <div class="form-row">
                <div class="form-group">
                    <label for="security_login_alert_email">Empfänger</label>
                    <input type="email" id="security_login_alert_email" name="security_login_alert_email" value="<?php echo htmlspecialchars((string) ($sec['login_alert_email'] ?? '')); ?>" placeholder="leer = Firmen-E-Mail">
                </div>
                <div class="form-group">
                    <label for="security_login_alert_threshold">Schwelle (Fehlversuche)</label>
                    <input type="number" id="security_login_alert_threshold" name="security_login_alert_threshold" min="3" max="20" value="<?php echo (int) ($sec['login_alert_threshold'] ?? 5); ?>">
                </div>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary">Sicherheit speichern</button>
            </div>
        </form>
    </div>
</div>
