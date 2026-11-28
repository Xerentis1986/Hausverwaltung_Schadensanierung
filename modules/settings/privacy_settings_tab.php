<?php
/**
 * Einstellungen – Tab Datenschutz / DSGVO
 * Erwartet: $activeTab, $privacySettings
 */
$p = $privacySettings ?? [];
?>
<div class="tab-content <?php echo $activeTab === 'privacy' ? 'active' : ''; ?>">
    <div class="settings-section">
        <h3>Datenschutz in dieser Installation</h3>
        <p class="hint">
            Funktionen für Auskunft, Export und Anonymisierung. Dies ist <strong>keine Zertifizierung</strong>
            (kein ISO 27001). Standort der Systeme, Rechenzentrumsbetrieb und vertragliche Vereinbarungen
            mit dem Hostinganbieter liegen im Verantwortungsbereich des Hosters.
        </p>
        <div class="alert alert-success" style="background:#eef6ff;border-color:#b6d4fe;color:#1e3a8a;">
            <strong>Mandantentrennung:</strong> Eine Installation = ein Mandant (eine Firma).
            Es gibt keine Multi-Tenant-Cloud. Kundendaten anderer Betreiber liegen nicht in dieser Datenbank.
            Der geografische Speicherort der Daten sowie der physische Rechenzentrumsbetrieb liegen im Verantwortungsbereich des Hosters.
        </div>
    </div>

    <form method="POST" action="?tab=privacy">
        <input type="hidden" name="save_privacy_settings" value="1">
        <div class="form-actions">
            <button type="submit" class="btn btn-primary">Datenschutz speichern</button>
        </div>

        <div class="settings-section">
            <h3>Verantwortlicher / Kontakt</h3>
            <div class="form-row">
                <div class="form-group">
                    <label for="privacy_controller_name">Verantwortlicher (Firma)</label>
                    <input type="text" id="privacy_controller_name" name="privacy_controller_name" value="<?php echo htmlspecialchars($p['privacy_controller_name'] ?? ''); ?>">
                </div>
                <div class="form-group">
                    <label for="privacy_controller_email">Datenschutz-E-Mail</label>
                    <input type="email" id="privacy_controller_email" name="privacy_controller_email" value="<?php echo htmlspecialchars($p['privacy_controller_email'] ?? ''); ?>">
                </div>
            </div>
            <div class="form-group">
                <label for="privacy_controller_address">Adresse</label>
                <input type="text" id="privacy_controller_address" name="privacy_controller_address" value="<?php echo htmlspecialchars($p['privacy_controller_address'] ?? ''); ?>">
            </div>
            <div class="form-group">
                <label for="privacy_avv_processor">Auftragsverarbeiter (falls vorhanden, z. B. IT-Betreuer)</label>
                <input type="text" id="privacy_avv_processor" name="privacy_avv_processor" value="<?php echo htmlspecialchars($p['privacy_avv_processor'] ?? ''); ?>" placeholder="Name des Auftragsverarbeiters">
            </div>
        </div>

        <div class="settings-section">
            <h3>Datenschutzhinweis (öffentlich intern)</h3>
            <p class="hint">Text, den Sie als Betreiber ausfüllen. Wird in der Hilfe und hier gespeichert.</p>
            <div class="form-group">
                <textarea name="privacy_notice_text" rows="8"><?php echo htmlspecialchars($p['privacy_notice_text'] ?? ''); ?></textarea>
            </div>
        </div>

        <div class="settings-section">
            <h3>Auftragsverarbeitung (AVV-Vorlage)</h3>
            <p class="hint">Vorlage zum Ausfüllen. Kein fertiger Anwaltsvertrag.</p>
            <div class="form-group">
                <textarea name="privacy_avv_text" rows="12"><?php echo htmlspecialchars($p['privacy_avv_text'] ?? ''); ?></textarea>
            </div>
            <p><a class="btn btn-secondary" href="../privacy/avv_pdf.php">AVV-Vorlage als PDF herunterladen</a></p>
        </div>

        <div class="settings-section">
            <h3>TOM – technische und organisatorische Maßnahmen (Kurzliste)</h3>
            <div class="form-group">
                <textarea name="privacy_tom_text" rows="10"><?php echo htmlspecialchars($p['privacy_tom_text'] ?? ''); ?></textarea>
            </div>
        </div>

        <div class="form-actions">
            <button type="submit" class="btn btn-primary">Datenschutz speichern</button>
        </div>
    </form>

    <div class="settings-section">
        <h3>Aufbewahrungsfristen und Löschkonzept</h3>
        <p class="hint">
            Automatische Anonymisierung nur wenn ausdrücklich aktiviert. Der Job läuft mit der stündlichen Hintergrundprüfung
            (begrenzte Charge, keine Anonymisierung bei jüngeren Belegen). Diagnose- und Aktivitätsprotokolle werden
            über die bestehende Bereinigung (Prune) gelöscht.
        </p>
        <form method="POST" action="?tab=privacy">
            <input type="hidden" name="save_gdpr_ops" value="1">
            <div class="form-row">
                <div class="form-group">
                    <label for="gdpr_retention_years">Aufbewahrung Stammdaten (Jahre, Orientierung)</label>
                    <input type="number" id="gdpr_retention_years" name="gdpr_retention_years" min="1" max="30" value="<?php echo (int) ($gdprOpsSettings['retention_years'] ?? 10); ?>">
                </div>
                <div class="form-group">
                    <label for="gdpr_auto_anonymize_years">Anonymisierung nach (Jahren)</label>
                    <input type="number" id="gdpr_auto_anonymize_years" name="gdpr_auto_anonymize_years" min="1" max="30" value="<?php echo (int) ($gdprOpsSettings['auto_anonymize_years'] ?? 10); ?>">
                </div>
            </div>
            <div class="form-group">
                <label>
                    <input type="checkbox" name="gdpr_auto_anonymize" value="1" <?php echo !empty($gdprOpsSettings['auto_anonymize']) ? 'checked' : ''; ?>>
                    Automatische Anonymisierung inaktiver Kunden ohne jüngere Belege aktivieren
                </label>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label for="gdpr_diag_retention_days">Löschfrist Diagnoseprotokolle (Tage)</label>
                    <input type="number" id="gdpr_diag_retention_days" name="gdpr_diag_retention_days" min="7" max="730" value="<?php echo (int) ($gdprOpsSettings['diag_days'] ?? 21); ?>">
                </div>
                <div class="form-group">
                    <label for="gdpr_activity_retention_days">Löschfrist Aktivitätsprotokoll (Tage)</label>
                    <input type="number" id="gdpr_activity_retention_days" name="gdpr_activity_retention_days" min="7" max="730" value="<?php echo (int) ($gdprOpsSettings['activity_days'] ?? 90); ?>">
                </div>
            </div>
            <div class="form-group">
                <label for="privacy_vvt_text">VVT-Freitext (Ergänzung zur Tabelle)</label>
                <textarea id="privacy_vvt_text" name="privacy_vvt_text" rows="8"><?php echo htmlspecialchars((string) ($p['privacy_vvt_text'] ?? ($gdprOpsSettings['vvt_text'] ?? ''))); ?></textarea>
            </div>
            <div class="form-actions">
                <button type="submit" class="btn btn-primary">Fristen und VVT-Text speichern</button>
            </div>
        </form>
        <p><a class="btn btn-secondary" href="../privacy/vvt_pdf.php">Verarbeitungsverzeichnis als PDF</a></p>
    </div>

    <?php if (!empty($gdprVvtRows)): ?>
    <div class="settings-section">
        <h3>Verzeichnis der Verarbeitungstätigkeiten (Tabelle)</h3>
        <?php foreach ($gdprVvtRows as $vvt): ?>
            <form method="POST" action="?tab=privacy" style="border:1px solid #e5e7eb;border-radius:8px;padding:12px;margin-bottom:12px;">
                <input type="hidden" name="save_vvt_row" value="1">
                <input type="hidden" name="vvt_id" value="<?php echo (int) $vvt['id']; ?>">
                <div class="form-group">
                    <label>Tätigkeit</label>
                    <input type="text" name="vvt_activity" value="<?php echo htmlspecialchars((string) ($vvt['activity'] ?? '')); ?>" required>
                </div>
                <div class="form-group">
                    <label>Zweck</label>
                    <textarea name="vvt_purpose" rows="2"><?php echo htmlspecialchars((string) ($vvt['purpose'] ?? '')); ?></textarea>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>Datenkategorien</label>
                        <input type="text" name="vvt_data_categories" value="<?php echo htmlspecialchars((string) ($vvt['data_categories'] ?? '')); ?>">
                    </div>
                    <div class="form-group">
                        <label>Betroffene</label>
                        <input type="text" name="vvt_data_subjects" value="<?php echo htmlspecialchars((string) ($vvt['data_subjects'] ?? '')); ?>">
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>Empfänger</label>
                        <input type="text" name="vvt_recipients" value="<?php echo htmlspecialchars((string) ($vvt['recipients'] ?? '')); ?>">
                    </div>
                    <div class="form-group">
                        <label>Rechtsgrundlage</label>
                        <input type="text" name="vvt_legal_basis" value="<?php echo htmlspecialchars((string) ($vvt['legal_basis'] ?? '')); ?>">
                    </div>
                </div>
                <div class="form-group">
                    <label>Speicherdauer</label>
                    <input type="text" name="vvt_retention" value="<?php echo htmlspecialchars((string) ($vvt['retention'] ?? '')); ?>">
                </div>
                <div class="form-group">
                    <label>Hinweise</label>
                    <textarea name="vvt_notes" rows="2"><?php echo htmlspecialchars((string) ($vvt['notes'] ?? '')); ?></textarea>
                </div>
                <button type="submit" class="btn btn-primary">Zeile speichern</button>
            </form>
        <?php endforeach; ?>
        <form method="POST" action="?tab=privacy">
            <input type="hidden" name="save_vvt_row" value="1">
            <input type="hidden" name="vvt_id" value="0">
            <h4>Neue Tätigkeit</h4>
            <div class="form-group">
                <label>Tätigkeit</label>
                <input type="text" name="vvt_activity" required>
            </div>
            <div class="form-group">
                <label>Zweck</label>
                <textarea name="vvt_purpose" rows="2"></textarea>
            </div>
            <button type="submit" class="btn btn-secondary">Hinzufügen</button>
        </form>
    </div>
    <?php endif; ?>

    <div class="settings-section">
        <h3>Auskunft und Löschen</h3>
        <p class="hint">
            Am Kundenstamm: <strong>DSGVO-Export</strong> (JSON/ZIP) und <strong>Anonymisieren</strong>
            (mit Bestätigung, nur Admin/Master). Belege bleiben aus Aufbewahrungsgründen mit anonymisiertem Namen.
            Benutzer: Export und Anonymisieren in der Benutzerverwaltung.
        </p>
        <form method="GET" action="../privacy/export.php" class="form-row">
            <input type="hidden" name="type" value="user">
            <div class="form-group">
                <label for="gdpr_user_id">Benutzer-Auskunft (ZIP)</label>
                <select id="gdpr_user_id" name="id">
                    <option value="">– Benutzer wählen –</option>
                    <?php foreach (($privacyUsers ?? []) as $pu): ?>
                        <option value="<?php echo (int) $pu['id']; ?>"><?php echo htmlspecialchars(trim(($pu['last_name'] ?? '') . ', ' . ($pu['first_name'] ?? '') . ' (' . ($pu['username'] ?? '') . ')')); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group" style="display:flex;align-items:flex-end;">
                <button type="submit" class="btn btn-primary">Benutzer exportieren</button>
            </div>
        </form>
    </div>
</div>
