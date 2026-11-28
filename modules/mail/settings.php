<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/mail_bootstrap.php';
mail_bootstrap();

require_once __DIR__ . '/../settings/settings.class.php';
require_once __DIR__ . '/includes/mail_tinymce_config.php';

// MailService erst NACH Bootstrap – Parse/Fatal darf die Seite nicht komplett killen
$mailServiceReady = false;
try {
    require_once __DIR__ . '/mail.service.class.php';
    $mailServiceReady = class_exists('MailService', false);
} catch (Throwable $e) {
    $mailServiceReady = false;
    error_log('mail/settings.php: MailService load failed: ' . $e->getMessage());
}

$message = '';
$error = '';
$userId = (int) ($_SESSION['user_id'] ?? 0);
$canEditGlobal = Auth::isAdmin() || Auth::isMasterUser();

$signatureHtml = '';
$defaultTemplateHtml = '';
$effectivePreview = '';
$docTypes = ['offer', 'order', 'invoice', 'delivery_note', 'credit_note', 'reminder'];
$docTypeLabels = [
    'offer' => 'Angebot',
    'order' => 'Auftrag',
    'invoice' => 'Rechnung',
    'delivery_note' => 'Lieferschein',
    'credit_note' => 'Gutschrift',
    'reminder' => 'Mahnung',
];
$activeDocType = (string) ($_GET['doc_type'] ?? $_POST['doc_template_type'] ?? 'offer');
$docTplSubject = '';
$docTplBody = '';
$emailFontFamilyKey = 'arial';
$emailFontSize = '15px';
$emailFontFamilyChoices = [
    'arial' => ['label' => 'Arial', 'css' => 'Arial, Helvetica, sans-serif', 'tinymce' => 'arial,helvetica,sans-serif'],
];
$emailFontSizeChoices = ['12px', '13px', '14px', '15px', '16px', '18px'];
$emailBodyInlineStyle = 'font-family:Arial, Helvetica, sans-serif;font-size:15px;line-height:1.55;color:#1a1c1c;';

if ($mailServiceReady) {
    try {
        $signatureHtml = MailService::getUserSignatureHtml($userId);
        $defaultTemplateHtml = MailService::getDefaultSignatureTemplateHtml();
        $effectivePreview = MailService::getEffectiveSignatureHtml($userId);
        $docTypes = MailService::documentTemplateTypes();
        $docTypeLabels = MailService::documentTemplateTypeLabels();
        if (!in_array($activeDocType, $docTypes, true)) {
            $activeDocType = 'offer';
        }
        $docTplSubject = MailService::getDocumentTemplateSubject($activeDocType);
        $docTplBody = MailService::getDocumentTemplateBody($activeDocType);
        if (method_exists('MailService', 'getEmailFontFamilyKey')) {
            $emailFontFamilyKey = MailService::getEmailFontFamilyKey();
            $emailFontSize = MailService::getEmailFontSize();
            $emailFontFamilyChoices = MailService::emailFontFamilyChoices();
            $emailFontSizeChoices = MailService::emailFontSizeChoices();
        }
        if (method_exists('MailService', 'emailBodyInlineStyle')) {
            $emailBodyInlineStyle = MailService::emailBodyInlineStyle();
        }
    } catch (Throwable $e) {
        $error = 'E-Mail-Einstellungen konnten nicht vollständig geladen werden: ' . $e->getMessage();
        error_log('mail/settings.php load: ' . $e->getMessage());
    }
} else {
    $error = 'MailService konnte nicht geladen werden. Bitte mail.service.class.php prüfen (PHP-Error-Log).';
}

if (!in_array($activeDocType, $docTypes, true)) {
    $activeDocType = $docTypes[0] ?? 'offer';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['form_action'] ?? 'imap');

    if (!$mailServiceReady && !in_array($action, ['imap', 'imap_test', 'imap_from_smtp'], true)) {
        $error = 'Speichern nicht möglich: MailService nicht verfügbar.';
    } elseif ($action === 'email_typography') {
        if (!$canEditGlobal) {
            $error = 'Keine Berechtigung für die Standard-Schrift.';
        } elseif (!method_exists('MailService', 'setEmailTypographyDefaults')) {
            $error = 'Schrift-Einstellungen werden von dieser Version nicht unterstützt.';
        } else {
            try {
                MailService::setEmailTypographyDefaults(
                    (string) ($_POST['mail_email_font_family'] ?? ''),
                    (string) ($_POST['mail_email_font_size'] ?? '')
                );
                $emailFontFamilyKey = MailService::getEmailFontFamilyKey();
                $emailFontSize = MailService::getEmailFontSize();
                $message = 'Standard-Schrift für E-Mails wurde gespeichert.';
            } catch (Throwable $e) {
                $error = 'Standard-Schrift konnte nicht gespeichert werden: ' . $e->getMessage();
            }
        }
    } elseif ($action === 'signature') {
        try {
            $html = (string) ($_POST['mail_signature_html'] ?? '');
            MailService::setUserSignatureHtml($userId, $html);
            $signatureHtml = MailService::getUserSignatureHtml($userId);
            $effectivePreview = MailService::getEffectiveSignatureHtml($userId);
            $message = 'Ihre persönliche E-Mail-Signatur wurde gespeichert.';
        } catch (Throwable $e) {
            $error = 'Signatur konnte nicht gespeichert werden: ' . $e->getMessage();
        }
    } elseif ($action === 'inherit_default') {
        try {
            $tpl = MailService::getDefaultSignatureTemplateHtml();
            if ($tpl === '') {
                $error = 'Es ist keine Standardvorlage hinterlegt.';
            } else {
                MailService::setUserSignatureHtml($userId, $tpl);
                $signatureHtml = MailService::getUserSignatureHtml($userId);
                $effectivePreview = MailService::getEffectiveSignatureHtml($userId);
                $message = 'Standardvorlage übernommen. Sie können sie jetzt anpassen und speichern.';
            }
        } catch (Throwable $e) {
            $error = 'Übernahme fehlgeschlagen: ' . $e->getMessage();
        }
    } elseif ($action === 'default_template') {
        if (!$canEditGlobal) {
            $error = 'Keine Berechtigung für die Standardvorlage.';
        } else {
            try {
                MailService::setDefaultSignatureTemplateHtml((string) ($_POST['mail_signature_template_html'] ?? ''));
                $defaultTemplateHtml = MailService::getDefaultSignatureTemplateHtml();
                $effectivePreview = MailService::getEffectiveSignatureHtml($userId);
                $message = 'Globale Standard-Signaturvorlage gespeichert.';
            } catch (Throwable $e) {
                $error = 'Standardvorlage konnte nicht gespeichert werden: ' . $e->getMessage();
            }
        }
    } elseif ($action === 'doc_template') {
        if (!$canEditGlobal) {
            $error = 'Keine Berechtigung für Belegversand-Vorlagen.';
        } else {
            try {
                $activeDocType = (string) ($_POST['doc_template_type'] ?? 'offer');
                MailService::setDocumentTemplate(
                    $activeDocType,
                    (string) ($_POST['doc_template_subject'] ?? ''),
                    (string) ($_POST['doc_template_body'] ?? '')
                );
                $docTplSubject = MailService::getDocumentTemplateSubject($activeDocType);
                $docTplBody = MailService::getDocumentTemplateBody($activeDocType);
                $label = $docTypeLabels[$activeDocType] ?? $activeDocType;
                $message = 'Belegversand-Vorlage für „' . $label . '“ gespeichert.';
            } catch (Throwable $e) {
                $error = 'Vorlage konnte nicht gespeichert werden: ' . $e->getMessage();
            }
        }
    } elseif ($action === 'imap_test') {
        if (!$mailServiceReady || !method_exists('MailService', 'testInboxConnection')) {
            $error = 'Verbindungstest nicht verfügbar.';
        } else {
            // Aktuelle Formularwerte vor dem Test speichern (ohne leeres Passwort zu überschreiben)
            $provider = (string) ($_POST['mail_provider'] ?? 'imap');
            $allowedProviders = ['imap', 'w4y_imap', 'w4y_exchange', 'exchange_imap', 'exchange_graph'];
            if (!in_array($provider, $allowedProviders, true)) {
                $provider = 'imap';
            }
            Settings::set('mail_provider', $provider);
            Settings::set('mail_imap_host', trim((string) ($_POST['mail_imap_host'] ?? '')));
            Settings::set('mail_imap_port', (string) max(1, (int) ($_POST['mail_imap_port'] ?? 993)));
            Settings::set('mail_imap_user', trim((string) ($_POST['mail_imap_user'] ?? '')));
            if (trim((string) ($_POST['mail_imap_pass'] ?? '')) !== '') {
                Settings::set('mail_imap_pass', (string) $_POST['mail_imap_pass']);
            }
            Settings::set('mail_imap_encryption', in_array($_POST['mail_imap_encryption'] ?? '', ['ssl', 'tls', 'none'], true)
                ? (string) $_POST['mail_imap_encryption'] : 'ssl');
            Settings::set('mail_exchange_tenant_id', trim((string) ($_POST['mail_exchange_tenant_id'] ?? '')));
            Settings::set('mail_exchange_client_id', trim((string) ($_POST['mail_exchange_client_id'] ?? '')));
            if (trim((string) ($_POST['mail_exchange_client_secret'] ?? '')) !== '') {
                Settings::set('mail_exchange_client_secret', (string) $_POST['mail_exchange_client_secret']);
            }
            Settings::set('mail_exchange_mailbox', trim((string) ($_POST['mail_exchange_mailbox'] ?? '')));
            $test = MailService::testInboxConnection();
            if (!empty($test['ok'])) {
                $message = (string) ($test['message'] ?? 'Verbindung OK.');
            } else {
                $error = (string) ($test['message'] ?? 'Verbindung fehlgeschlagen.');
            }
        }
    } elseif ($action === 'imap_from_smtp') {
        $smtpUser = trim((string) Settings::get('shop_smtp_user', ''));
        $smtpPass = (string) Settings::get('shop_smtp_pass', '');
        $smtpFrom = trim((string) Settings::get('shop_smtp_from_email', ''));
        $user = $smtpUser !== '' ? $smtpUser : $smtpFrom;
        if ($user === '' || trim($smtpPass) === '') {
            $error = 'Keine SMTP-Zugangsdaten gefunden. Bitte zuerst unter Verwaltung → E-Mail SMTP speichern.';
        } else {
            Settings::set('mail_imap_user', $user);
            Settings::set('mail_imap_pass', $smtpPass);
            if (trim((string) Settings::get('mail_imap_host', '')) === '') {
                Settings::set('mail_imap_host', 'imap.world4you.com');
                Settings::set('mail_imap_port', '993');
                Settings::set('mail_imap_encryption', 'ssl');
                Settings::set('mail_provider', 'w4y_imap');
            }
            $message = 'SMTP-Benutzer/Passwort für IMAP übernommen. Bitte Provider/Server prüfen und „Verbindung testen“.';
        }
    } else {
        $provider = (string) ($_POST['mail_provider'] ?? 'imap');
        $allowedProviders = ['imap', 'w4y_imap', 'w4y_exchange', 'exchange_imap', 'exchange_graph'];
        if (!in_array($provider, $allowedProviders, true)) {
            $provider = 'imap';
        }
        Settings::set('mail_provider', $provider);

        // Presets automatisch setzen, wenn Felder leer oder Provider gewechselt
        $defaults = method_exists('MailService', 'providerDefaults')
            ? MailService::providerDefaults($provider)
            : [];
        $host = trim((string) ($_POST['mail_imap_host'] ?? ''));
        $port = (int) ($_POST['mail_imap_port'] ?? 0);
        $enc = (string) ($_POST['mail_imap_encryption'] ?? '');
        $presetProviders = ['w4y_imap', 'w4y_exchange', 'exchange_imap', 'exchange_graph'];
        if (in_array($provider, $presetProviders, true) && !empty($defaults['imap_host'])) {
            // Bei Provider-Wechsel auf bekannten World4You/M365-Host immer Preset setzen
            if ($host === ''
                || stripos($host, 'world4you') !== false
                || stripos($host, 'office365') !== false
                || stripos($host, 'outlook.') !== false
            ) {
                $host = (string) $defaults['imap_host'];
            }
            if ($port <= 0 && !empty($defaults['imap_port'])) {
                $port = (int) $defaults['imap_port'];
            }
            if (($enc === '' || in_array($enc, ['ssl', 'tls'], true)) && !empty($defaults['imap_encryption'])) {
                $enc = (string) $defaults['imap_encryption'];
            }
            if ($port <= 0) {
                $port = (int) ($defaults['imap_port'] ?? 993);
            }
        }

        Settings::set('mail_imap_host', $host);
        Settings::set('mail_imap_port', (string) max(1, $port > 0 ? $port : 993));
        Settings::set('mail_imap_user', trim((string) ($_POST['mail_imap_user'] ?? '')));
        if (trim((string) ($_POST['mail_imap_pass'] ?? '')) !== '') {
            Settings::set('mail_imap_pass', (string) $_POST['mail_imap_pass']);
        }
        Settings::set('mail_imap_encryption', in_array($enc, ['ssl', 'tls', 'none'], true) ? $enc : 'ssl');
        Settings::set('mail_exchange_tenant_id', trim((string) ($_POST['mail_exchange_tenant_id'] ?? '')));
        Settings::set('mail_exchange_client_id', trim((string) ($_POST['mail_exchange_client_id'] ?? '')));
        if (trim((string) ($_POST['mail_exchange_client_secret'] ?? '')) !== '') {
            Settings::set('mail_exchange_client_secret', (string) $_POST['mail_exchange_client_secret']);
        }
        $mailbox = trim((string) ($_POST['mail_exchange_mailbox'] ?? ''));
        if ($mailbox === '') {
            $mailbox = trim((string) ($_POST['mail_imap_user'] ?? ''));
        }
        Settings::set('mail_exchange_mailbox', $mailbox);

        // Optional: SMTP auf Exchange Online vorbelegen, wenn leer
        if (($provider === 'exchange_imap' || $provider === 'exchange_graph')
            && trim((string) Settings::get('shop_smtp_host', '')) === ''
            && !empty($defaults['smtp_host'])
        ) {
            Settings::set('shop_smtp_host', (string) $defaults['smtp_host']);
            Settings::set('shop_smtp_port', (string) ($defaults['smtp_port'] ?? 587));
            Settings::set('shop_smtp_encryption', (string) ($defaults['smtp_encryption'] ?? 'tls'));
        }

        $labels = [
            'exchange_graph' => 'Exchange-Graph-Einstellungen gespeichert.',
            'exchange_imap' => 'Microsoft-365-IMAP-Einstellungen gespeichert.',
            'w4y_exchange' => 'World4You-Exchange-Einstellungen gespeichert (Abruf per EWS/HTTPS).',
            'w4y_imap' => 'World4You-IMAP-Einstellungen gespeichert.',
        ];
        $message = $labels[$provider] ?? 'IMAP-Einstellungen gespeichert.';
    }
}

$mailProvider = (string) Settings::get('mail_provider', 'imap');
if (!in_array($mailProvider, ['imap', 'w4y_imap', 'w4y_exchange', 'exchange_imap', 'exchange_graph'], true)) {
    $mailProvider = 'imap';
}
$mailProviderDefaults = ($mailServiceReady && method_exists('MailService', 'providerDefaults'))
    ? MailService::providerDefaults($mailProvider)
    : ['hint' => ''];
$hasImapPass = trim((string) Settings::get('mail_imap_pass', '')) !== '';
$hasGraphSecret = trim((string) Settings::get('mail_exchange_client_secret', '')) !== '';


$pageTitle = 'E-Mail – Einstellungen';
$activeNav = 'settings';
include __DIR__ . '/includes/mail_layout_top.php';
?>

<?php if ($message): ?><div class="alert alert-success" style="max-width:960px;"><?php echo htmlspecialchars($message); ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert alert-error" style="max-width:960px;"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>

<?php if ($canEditGlobal): ?>
<div class="detail-card" style="max-width:960px;margin-bottom:24px;">
    <h3>Standard-Schrift (Editor)</h3>
    <p class="hint">Gilt für neue E-Mails, Antworten, Signatur- und Vorlagen-Editoren sowie den HTML-Wrapper beim Versand. Ohne Einstellung: Arial, 15px.</p>
    <form method="POST" class="form-grid" id="mail-typography-form">
        <input type="hidden" name="form_action" value="email_typography">
        <div class="form-group">
            <label for="mail_email_font_family">Schriftart</label>
            <select id="mail_email_font_family" name="mail_email_font_family">
                <?php foreach ($emailFontFamilyChoices as $key => $meta): ?>
                    <option value="<?php echo htmlspecialchars((string) $key, ENT_QUOTES, 'UTF-8'); ?>"
                        <?php echo $emailFontFamilyKey === $key ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars((string) ($meta['label'] ?? $key), ENT_QUOTES, 'UTF-8'); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group">
            <label for="mail_email_font_size">Schriftgröße</label>
            <select id="mail_email_font_size" name="mail_email_font_size">
                <?php foreach ($emailFontSizeChoices as $size): ?>
                    <option value="<?php echo htmlspecialchars((string) $size, ENT_QUOTES, 'UTF-8'); ?>"
                        <?php echo $emailFontSize === $size ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars((string) $size, ENT_QUOTES, 'UTF-8'); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group">
            <button type="submit" class="btn btn-primary">Standard-Schrift speichern</button>
        </div>
    </form>
</div>

<div class="detail-card" style="max-width:960px;margin-bottom:24px;">
    <h3>Standard-Signaturvorlage (global)</h3>
    <p class="hint">Gilt für alle Benutzer ohne eigene Signatur. Platzhalter werden beim Versand mit den Daten des Absenders ersetzt:
        <code>{first_name}</code>, <code>{last_name}</code>, <code>{full_name}</code>, <code>{email}</code>,
        <code>{username}</code>, <code>{position}</code>, <code>{phone}</code>, <code>{mobile}</code>, <code>{role}</code>
    </p>
    <form method="POST" class="form-grid" id="mail-default-sig-form" onsubmit="if (window.tinymce) { tinymce.triggerSave(); }">
        <input type="hidden" name="form_action" value="default_template">
        <div class="form-group" style="grid-column:1/-1;">
            <label for="mail_signature_template_html">Standardvorlage</label>
            <textarea id="mail_signature_template_html" name="mail_signature_template_html" rows="10"><?php echo htmlspecialchars($defaultTemplateHtml, ENT_QUOTES, 'UTF-8'); ?></textarea>
        </div>
        <div class="form-group">
            <button type="submit" class="btn btn-primary">Standardvorlage speichern</button>
        </div>
    </form>
</div>
<?php endif; ?>

<div class="detail-card" style="max-width:960px;margin-bottom:24px;">
    <h3>Meine E-Mail-Signatur</h3>
    <p class="hint">Persönliche Signatur für Ihr Konto. Ist keine hinterlegt, wird die aufgelöste Standardvorlage verwendet.</p>
    <form method="POST" class="form-grid" id="mail-signature-form" onsubmit="if (window.tinymce) { tinymce.triggerSave(); }">
        <input type="hidden" name="form_action" value="signature">
        <div class="form-group" style="grid-column:1/-1;">
            <label for="mail_signature_html">Signatur</label>
            <textarea id="mail_signature_html" name="mail_signature_html" rows="12"><?php echo htmlspecialchars($signatureHtml, ENT_QUOTES, 'UTF-8'); ?></textarea>
        </div>
        <div class="form-group" style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;">
            <button type="submit" class="btn btn-primary">Persönliche Signatur speichern</button>
            <a href="index.php" class="btn btn-secondary">← Zurück</a>
        </div>
    </form>
    <?php if ($defaultTemplateHtml !== ''): ?>
    <form method="POST" style="margin-top:10px;" onsubmit="return confirm('Persönliche Signatur durch die Standardvorlage ersetzen?');">
        <input type="hidden" name="form_action" value="inherit_default">
        <button type="submit" class="btn btn-secondary">Standardvorlage übernehmen</button>
    </form>
    <?php endif; ?>
    <?php if ($effectivePreview !== ''): ?>
        <div style="margin-top:16px;">
            <h4>Effektive Vorschau<?php echo $signatureHtml === '' ? ' (Standardvorlage)' : ''; ?></h4>
            <div class="erp-mail-signature-preview" style="border:1px solid #e4e7e9;border-radius:8px;padding:14px;background:#fff;<?php echo htmlspecialchars($emailBodyInlineStyle, ENT_QUOTES, 'UTF-8'); ?>">
                <?php echo $effectivePreview; ?>
            </div>
        </div>
    <?php endif; ?>
</div>

<?php if ($canEditGlobal): ?>
<div class="detail-card" style="max-width:960px;margin-bottom:24px;">
    <h3>Belegversand-Vorlagen</h3>
    <p class="hint">Pro Belegtyp Betreff und Nachrichtentext (WYSIWYG). Leer lassen = System-Standard.
        Platzhalter: <code>{document_number}</code>, <code>{document_type}</code>, <code>{document_label}</code>,
        <code>{customer_name}</code>, <code>{company_name}</code>, <code>{date}</code>, <code>{total}</code>,
        <code>{user_first_name}</code>, <code>{user_last_name}</code>, <code>{user_full_name}</code>, <code>{user_email}</code>,
        <code>{invoice_number}</code> (Mahnung).
    </p>
    <form method="GET" style="margin-bottom:12px;">
        <label for="doc_type_select">Belegtyp
            <select id="doc_type_select" name="doc_type" onchange="this.form.submit()">
                <?php foreach ($docTypeLabels as $key => $lbl): ?>
                    <option value="<?php echo htmlspecialchars($key); ?>" <?php echo $activeDocType === $key ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($lbl); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>
    </form>
    <form method="POST" class="form-grid" id="mail-doc-template-form" onsubmit="if (window.tinymce) { tinymce.triggerSave(); }">
        <input type="hidden" name="form_action" value="doc_template">
        <input type="hidden" name="doc_template_type" value="<?php echo htmlspecialchars($activeDocType); ?>">
        <div class="form-group" style="grid-column:1/-1;">
            <label for="doc_template_subject">Betreff</label>
            <input type="text" id="doc_template_subject" name="doc_template_subject"
                   value="<?php echo htmlspecialchars($docTplSubject, ENT_QUOTES, 'UTF-8'); ?>"
                   placeholder="z. B. Rechnung {document_number} – {company_name}">
        </div>
        <div class="form-group" style="grid-column:1/-1;">
            <label for="doc_template_body">Nachricht</label>
            <textarea id="doc_template_body" name="doc_template_body" rows="12"><?php echo htmlspecialchars($docTplBody, ENT_QUOTES, 'UTF-8'); ?></textarea>
        </div>
        <div class="form-group">
            <button type="submit" class="btn btn-primary">Vorlage speichern</button>
        </div>
    </form>
</div>
<?php endif; ?>

<div class="detail-card" style="max-width:960px;">
    <h3>Posteingang (IMAP / Exchange)</h3>
    <p class="hint">SMTP für den Versand: <a href="../settings/index.php?tab=email">Verwaltung → E-Mail</a>. Bei Microsoft 365 mit Auth-Fehler bevorzugt <strong>Exchange (Microsoft Graph)</strong> nutzen.</p>
    <?php if (!empty($mailProviderDefaults['hint'])): ?>
        <p class="hint" id="mail-provider-hint"><?php echo htmlspecialchars((string) $mailProviderDefaults['hint']); ?></p>
    <?php endif; ?>
    <form method="POST" class="form-grid" id="mail-inbox-form">
        <input type="hidden" name="form_action" id="mail-inbox-form-action" value="imap">
        <div class="form-group" style="grid-column:1/-1;">
            <label for="mail_provider">Provider</label>
            <select id="mail_provider" name="mail_provider">
                <option value="imap" <?php echo $mailProvider === 'imap' ? 'selected' : ''; ?>>Standard IMAP (manuell)</option>
                <option value="w4y_imap" <?php echo $mailProvider === 'w4y_imap' ? 'selected' : ''; ?>>World4You IMAP (imap.world4you.com)</option>
                <option value="w4y_exchange" <?php echo $mailProvider === 'w4y_exchange' ? 'selected' : ''; ?>>World4You Exchange (EWS/HTTPS – empfohlen)</option>
                <option value="exchange_imap" <?php echo $mailProvider === 'exchange_imap' ? 'selected' : ''; ?>>Microsoft 365 Exchange (IMAP)</option>
                <option value="exchange_graph" <?php echo $mailProvider === 'exchange_graph' ? 'selected' : ''; ?>>Microsoft 365 Exchange (Microsoft Graph)</option>
            </select>
        </div>

        <div id="mail-imap-fields" style="<?php echo $mailProvider === 'exchange_graph' ? 'display:none;' : ''; ?>">
            <div class="form-group">
                <label for="mail_imap_host">IMAP-Server</label>
                <input type="text" id="mail_imap_host" name="mail_imap_host"
                       value="<?php echo htmlspecialchars((string) Settings::get('mail_imap_host', '')); ?>"
                       placeholder="z. B. outlook.office365.com oder imap.world4you.com">
            </div>
            <div class="form-group">
                <label for="mail_imap_port">Port</label>
                <input type="number" id="mail_imap_port" name="mail_imap_port" value="<?php echo htmlspecialchars((string) Settings::get('mail_imap_port', '993')); ?>">
            </div>
            <div class="form-group">
                <label for="mail_imap_encryption">Verschlüsselung</label>
                <select id="mail_imap_encryption" name="mail_imap_encryption">
                    <?php foreach (['ssl' => 'SSL', 'tls' => 'TLS', 'none' => 'Keine'] as $k => $lbl): ?>
                        <option value="<?php echo $k; ?>" <?php echo Settings::get('mail_imap_encryption', 'ssl') === $k ? 'selected' : ''; ?>><?php echo $lbl; ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label for="mail_imap_user">Benutzer (E-Mail)</label>
                <input type="text" id="mail_imap_user" name="mail_imap_user" autocomplete="username"
                       value="<?php echo htmlspecialchars((string) Settings::get('mail_imap_user', '')); ?>"
                       placeholder="name@firma.at">
            </div>
            <div class="form-group">
                <label for="mail_imap_pass">Passwort / App-Kennwort</label>
                <input type="password" id="mail_imap_pass" name="mail_imap_pass" autocomplete="new-password"
                       placeholder="<?php echo $hasImapPass ? '•••••••• (gespeichert — leer lassen zum Beibehalten)' : 'Passwort'; ?>">
            </div>
        </div>

        <div id="mail-graph-fields" style="<?php echo $mailProvider === 'exchange_graph' ? '' : 'display:none;'; ?>">
            <div class="form-group" style="grid-column:1/-1;">
                <p class="hint" style="margin:0;">
                    Azure-Portal → App-Registrierung → Anwendungsberechtigung <code>Mail.Read</code> (Application) → Admin-Zustimmung.
                    Client-Secret unter „Zertifikate & Geheimnisse“ erzeugen.
                </p>
            </div>
            <div class="form-group">
                <label for="mail_exchange_tenant_id">Directory (Tenant) ID</label>
                <input type="text" id="mail_exchange_tenant_id" name="mail_exchange_tenant_id"
                       value="<?php echo htmlspecialchars((string) Settings::get('mail_exchange_tenant_id', '')); ?>"
                       placeholder="xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx">
            </div>
            <div class="form-group">
                <label for="mail_exchange_client_id">Anwendungs (Client) ID</label>
                <input type="text" id="mail_exchange_client_id" name="mail_exchange_client_id"
                       value="<?php echo htmlspecialchars((string) Settings::get('mail_exchange_client_id', '')); ?>">
            </div>
            <div class="form-group">
                <label for="mail_exchange_client_secret">Client-Secret</label>
                <input type="password" id="mail_exchange_client_secret" name="mail_exchange_client_secret" autocomplete="new-password"
                       placeholder="<?php echo $hasGraphSecret ? '•••••••• (gespeichert — leer lassen zum Beibehalten)' : 'Secret-Wert'; ?>">
            </div>
            <div class="form-group">
                <label for="mail_exchange_mailbox">Mailbox (UPN / E-Mail)</label>
                <input type="email" id="mail_exchange_mailbox" name="mail_exchange_mailbox"
                       value="<?php echo htmlspecialchars((string) Settings::get('mail_exchange_mailbox', Settings::get('mail_imap_user', ''))); ?>"
                       placeholder="office@firma.at">
            </div>
        </div>

        <div class="form-group" style="grid-column:1/-1;">
            <button type="submit" class="btn btn-primary" onclick="document.getElementById('mail-inbox-form-action').value='imap';">Speichern</button>
            <button type="submit" class="btn btn-secondary" onclick="document.getElementById('mail-inbox-form-action').value='imap_test';">Verbindung testen</button>
            <button type="submit" class="btn btn-secondary" onclick="document.getElementById('mail-inbox-form-action').value='imap_from_smtp';">SMTP-Zugangsdaten übernehmen</button>
            <a href="index.php" class="btn btn-secondary">← Zurück</a>
        </div>
    </form>
</div>
<script>
(function () {
  var provider = document.getElementById('mail_provider');
  var imapFields = document.getElementById('mail-imap-fields');
  var graphFields = document.getElementById('mail-graph-fields');
  var host = document.getElementById('mail_imap_host');
  var port = document.getElementById('mail_imap_port');
  var enc = document.getElementById('mail_imap_encryption');
  var hint = document.getElementById('mail-provider-hint');
  var presets = {
    imap: {
      host: '',
      port: '993',
      enc: 'ssl',
      forceHost: false,
      hint: 'Klassisches IMAP. Benutzer = vollständige E-Mail-Adresse. Passwort mit Webmail prüfen.'
    },
    w4y_imap: {
      host: 'imap.world4you.com',
      port: '993',
      enc: 'ssl',
      forceHost: true,
      hint: 'World4You Standard-Mail: imap.world4you.com:993 SSL. Bei Hosted Exchange bitte „World4You Exchange“ wählen.'
    },
    w4y_exchange: {
      host: 'exchange.world4you.com',
      port: '993',
      enc: 'ssl',
      forceHost: true,
      hint: 'World4You Hosted Exchange: Abruf über EWS/HTTPS (Port 443). IMAP Port 993 ist vom Webhost oft gesperrt. Passwort wie bei OWA (https://exchange.world4you.com).'
    },
    exchange_imap: {
      host: 'outlook.office365.com',
      port: '993',
      enc: 'ssl',
      forceHost: true,
      hint: 'Microsoft 365 per IMAP. Bei AUTHENTICATIONFAILED oft Basic Auth deaktiviert – dann „Microsoft Graph“ wählen.'
    },
    exchange_graph: {
      host: 'outlook.office365.com',
      port: '993',
      enc: 'ssl',
      forceHost: false,
      hint: 'Empfohlen für Microsoft 365: Abruf über Microsoft Graph (App-Registrierung mit Mail.Read).'
    }
  };
  function applyProvider() {
    if (!provider) return;
    var key = provider.value || 'imap';
    var p = presets[key] || presets.imap;
    if (imapFields) imapFields.style.display = key === 'exchange_graph' ? 'none' : '';
    if (graphFields) graphFields.style.display = key === 'exchange_graph' ? '' : 'none';
    if (hint) hint.textContent = p.hint;
    if (p.host && (p.forceHost || !host.value)) {
      if (host) host.value = p.host;
      if (port) port.value = p.port;
      if (enc) enc.value = p.enc;
    }
  }
  if (provider) provider.addEventListener('change', applyProvider);
})();
</script>

<script>
window.CRM_MAIL_TINYMCE = <?php echo crm_mail_tinymce_json_safe(); ?>;
</script>
<script src="assets/mail_editor.js?v=4"></script>
<script src="https://cdn.jsdelivr.net/npm/tinymce@7.6.0/tinymce.min.js" crossorigin="anonymous" async></script>
<script>
(function () {
  function startEditors() {
    if (typeof CrmMailEditor === 'undefined') return;
    var selectors = ['#mail_signature_html'];
    <?php if ($canEditGlobal): ?>
    selectors.push('#mail_signature_template_html', '#doc_template_body');
    <?php endif; ?>
    selectors.forEach(function (sel) {
      if (!document.querySelector(sel)) return;
      CrmMailEditor.init(sel, {
        height: sel === '#doc_template_body' ? 360 : 300
      }).catch(function (err) { console.error('signature editor:', err); });
    });
  }
  // TinyMCE async – Settings-Formular bleibt ohne Editor nutzbar
  if (typeof CrmMailEditor !== 'undefined' && CrmMailEditor.whenTinyMceReady) {
    CrmMailEditor.whenTinyMceReady().then(startEditors);
  } else {
    startEditors();
  }
})();
</script>

<?php include __DIR__ . '/includes/mail_layout_bottom.php'; ?>
