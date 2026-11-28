<?php
/**
 * E-Mail-Versand Pool-Konfigurator / Website (PHPMailer).
 * SMTP-Einstellungen: Verwaltung → E-Mail (company_settings).
 */

declare(strict_types=1);

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;

function poolshop_require_phpmailer(): ?string
{
    $root = dirname(__DIR__, 2);
    $composer = $root . '/vendor/autoload.php';
    $mini = $root . '/vendor/phpmailer_autoload.php';

    if (is_readable($composer)) {
        require_once $composer;
    }
    if (!class_exists(PHPMailer::class) && is_readable($mini)) {
        require_once $mini;
    }
    if (!class_exists(PHPMailer::class)) {
        return null;
    }

    return $root;
}

/**
 * @return array{
 *   transport:string,
 *   smtp_host:string,
 *   smtp_port:int,
 *   smtp_user:string,
 *   smtp_pass:string,
 *   smtp_from_email:string,
 *   smtp_encryption:string,
 *   smtp_verify_peer:bool,
 *   send_offer_pdf_email:bool
 * }
 */
function poolshop_get_mail_config(): array
{
    static $cfg = null;
    if ($cfg !== null) {
        return $cfg;
    }

    $legacy = [
        'transport' => defined('SHOP_MAIL_TRANSPORT') ? strtolower(trim((string) SHOP_MAIL_TRANSPORT)) : 'mail',
        'smtp_host' => defined('SHOP_SMTP_HOST') ? trim((string) SHOP_SMTP_HOST) : '',
        'smtp_port' => defined('SHOP_SMTP_PORT') ? (int) SHOP_SMTP_PORT : 587,
        'smtp_user' => defined('SHOP_SMTP_USER') ? trim((string) SHOP_SMTP_USER) : '',
        'smtp_pass' => defined('SHOP_SMTP_PASS') ? (string) SHOP_SMTP_PASS : '',
        'smtp_from_email' => defined('SHOP_SMTP_FROM_EMAIL') ? trim((string) SHOP_SMTP_FROM_EMAIL) : '',
        'smtp_from_name' => '',
        'smtp_reply_to_email' => '',
        'smtp_mask_from' => false,
        'smtp_public_from_email' => '',
        'smtp_encryption' => defined('SHOP_SMTP_ENCRYPTION') ? strtolower(trim((string) SHOP_SMTP_ENCRYPTION)) : 'tls',
        'smtp_verify_peer' => ! (defined('SHOP_SMTP_VERIFY_PEER') && ! (bool) SHOP_SMTP_VERIFY_PEER),
        'send_offer_pdf_email' => ! (defined('SHOP_SEND_OFFER_PDF_EMAIL') && ! SHOP_SEND_OFFER_PDF_EMAIL),
    ];
    if ($legacy['transport'] === 'php_mail') {
        $legacy['transport'] = 'mail';
    }

    $settingsFile = dirname(__DIR__) . '/settings/mail_settings.class.php';
    if (is_readable($settingsFile)) {
        require_once $settingsFile;
        if (class_exists('MailSettings', false) && function_exists('db') && db()->tableExists('company_settings')) {
            MailSettings::maybeImportLegacyConfig();
            if (MailSettings::hasStoredConfig()) {
                return $cfg = MailSettings::getAll();
            }
        }
    }

    return $cfg = $legacy;
}

/** @return array{use_smtp:bool,local_mailer:string,transport:string,smtp_host:string} */
function poolshop_resolve_mail_transport(array $mailCfg): array
{
    $transport = $mailCfg['transport'] ?? 'auto';
    $smtpHost = trim((string) ($mailCfg['smtp_host'] ?? ''));

    $useSmtp = false;
    $localMailer = 'sendmail';
    if ($transport === 'smtp') {
        $useSmtp = true;
    } elseif ($transport === 'mail') {
        $useSmtp = false;
        $localMailer = 'mail';
    } elseif ($transport === 'sendmail') {
        $useSmtp = false;
        $localMailer = 'sendmail';
    } elseif ($transport === 'auto') {
        $useSmtp = ($smtpHost !== '');
        if (! $useSmtp) {
            $localMailer = 'mail';
        }
    }

    return [
        'use_smtp' => $useSmtp,
        'local_mailer' => $localMailer,
        'transport' => $transport,
        'smtp_host' => $smtpHost,
    ];
}

function poolshop_apply_smtp_to_mailer(PHPMailer $mail, array $mailCfg): void
{
    $mail->isSMTP();
    $mail->Host = trim((string) ($mailCfg['smtp_host'] ?? ''));
    $mail->Port = (int) ($mailCfg['smtp_port'] ?? 587);
    $enc = strtolower(trim((string) ($mailCfg['smtp_encryption'] ?? 'tls')));
    if ($mail->Port === 465 && $enc === 'tls') {
        $enc = 'ssl';
    }
    if ($enc === 'ssl') {
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
        $mail->SMTPAutoTLS = false;
    } elseif ($enc === 'tls') {
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
    } else {
        $mail->SMTPSecure = '';
    }
    $user = trim((string) ($mailCfg['smtp_user'] ?? ''));
    $pass = (string) ($mailCfg['smtp_pass'] ?? '');
    if ($user !== '' || $pass !== '') {
        $mail->SMTPAuth = true;
        $mail->Username = $user;
        $mail->Password = $pass;
    }
    if (empty($mailCfg['smtp_verify_peer'])) {
        $mail->SMTPOptions = [
            'ssl' => [
                'verify_peer' => false,
                'verify_peer_name' => false,
                'allow_self_signed' => true,
            ],
        ];
    }
    if (defined('SHOP_SMTP_DEBUG') && SHOP_SMTP_DEBUG) {
        $mail->SMTPDebug = SMTP::DEBUG_SERVER;
        $mail->Debugoutput = static function (string $str, int $level): void {
            error_log('Poolshop SMTP [' . $level . ']: ' . trim($str));
        };
    }
}

/**
 * @param array<string,mixed> $company
 * @return array{
 *   envelope_from:string,
 *   visible_from:string,
 *   reply_to:string,
 *   from_name:string,
 *   use_smtp:bool,
 *   local_mailer:string,
 *   transport:string,
 *   smtp_host:string,
 *   mask_from:bool,
 *   error?:string
 * }
 */
function poolshop_prepare_mail_context(array $company, array $mailCfg): array
{
    $companyEmail = trim((string) ($company['email'] ?? ''));

    $replyToEmail = trim((string) ($mailCfg['smtp_reply_to_email'] ?? ''));
    if ($replyToEmail === '' || ! filter_var($replyToEmail, FILTER_VALIDATE_EMAIL)) {
        $replyToEmail = $companyEmail;
    }
    if ($replyToEmail === '' || ! filter_var($replyToEmail, FILTER_VALIDATE_EMAIL)) {
        return ['error' => 'Bitte Antwort-E-Mail (Reply-To) oder Firmen-E-Mail unter Verwaltung → Firma setzen.'];
    }

    $fromName = trim((string) ($mailCfg['smtp_from_name'] ?? ''));
    if ($fromName === '') {
        $fromName = (string) ($company['name'] ?? 'CRM');
    }

    $transportInfo = poolshop_resolve_mail_transport($mailCfg);
    $useSmtp = $transportInfo['use_smtp'];
    $transport = $transportInfo['transport'];
    $smtpHost = $transportInfo['smtp_host'];

    if ($transport === 'smtp' && $smtpHost === '') {
        return ['error' => 'Versand „SMTP“ gewählt, aber SMTP-Host fehlt (Verwaltung → E-Mail).'];
    }

    $envelopeFrom = $companyEmail;
    if ($useSmtp) {
        $smtpFrom = trim((string) ($mailCfg['smtp_from_email'] ?? ''));
        if ($smtpFrom === '' || ! filter_var($smtpFrom, FILTER_VALIDATE_EMAIL)) {
            $smtpFrom = trim((string) ($mailCfg['smtp_user'] ?? ''));
        }
        if ($smtpFrom !== '' && filter_var($smtpFrom, FILTER_VALIDATE_EMAIL)) {
            $envelopeFrom = $smtpFrom;
        } else {
            return ['error' => 'Technische SMTP-Absender-Adresse fehlt (Verwaltung → E-Mail).'];
        }
    } elseif ($companyEmail !== '' && filter_var($companyEmail, FILTER_VALIDATE_EMAIL)) {
        $envelopeFrom = $companyEmail;
    } elseif (filter_var($replyToEmail, FILTER_VALIDATE_EMAIL)) {
        $envelopeFrom = $replyToEmail;
    } else {
        return ['error' => 'Keine gültige Absender-E-Mail (Firma, Reply-To oder SMTP).'];
    }

    $maskFrom = ! empty($mailCfg['smtp_mask_from']);
    $publicFrom = trim((string) ($mailCfg['smtp_public_from_email'] ?? ''));
    $visibleFrom = $envelopeFrom;
    if ($maskFrom && $publicFrom !== '' && filter_var($publicFrom, FILTER_VALIDATE_EMAIL)) {
        $visibleFrom = $publicFrom;
    }

    return [
        'envelope_from' => $envelopeFrom,
        'visible_from' => $visibleFrom,
        'reply_to' => $replyToEmail,
        'from_name' => $fromName,
        'use_smtp' => $useSmtp,
        'local_mailer' => $transportInfo['local_mailer'],
        'transport' => $transport,
        'smtp_host' => $smtpHost,
        'mask_from' => $maskFrom,
    ];
}

function poolshop_apply_from_and_reply(PHPMailer $mail, array $ctx): void
{
    $mail->setFrom($ctx['visible_from'], $ctx['from_name'], false);
    if (! empty($ctx['use_smtp'])) {
        $mail->Sender = $ctx['envelope_from'];
    } else {
        $mail->Sender = '';
    }
    if (! empty($ctx['reply_to']) && filter_var($ctx['reply_to'], FILTER_VALIDATE_EMAIL)) {
        $mail->clearReplyTos();
        $mail->addReplyTo($ctx['reply_to'], $ctx['from_name']);
    }
}

function poolshop_crm_root(): string
{
    return dirname(__DIR__, 2);
}

function poolshop_company_logo_path(array $company): ?string
{
    $logo = trim((string) ($company['logo'] ?? ''));
    if ($logo === '' || preg_match('#^https?://#i', $logo)) {
        return null;
    }
    $path = poolshop_crm_root() . '/' . ltrim(str_replace('\\', '/', $logo), '/');

    return is_readable($path) ? $path : null;
}

function poolshop_company_logo_url(array $company): ?string
{
    $logo = trim((string) ($company['logo'] ?? ''));
    if ($logo === '') {
        return null;
    }
    if (preg_match('#^https?://#i', $logo)) {
        return $logo;
    }
    if (defined('CRM_PUBLIC_URL') && trim((string) CRM_PUBLIC_URL) !== '') {
        return rtrim((string) CRM_PUBLIC_URL, '/') . '/' . ltrim($logo, '/');
    }

    return null;
}

function poolshop_embed_company_logo(PHPMailer $mail, array $company): ?string
{
    $path = poolshop_company_logo_path($company);
    if ($path !== null) {
        try {
            $mail->addEmbeddedImage($path, 'poolshop-company-logo', basename($path));

            return 'cid:poolshop-company-logo';
        } catch (Throwable $e) {
            error_log('Poolshop E-Mail-Logo: ' . $e->getMessage());
        }
    }

    return poolshop_company_logo_url($company);
}

/** @return list<string> */
function poolshop_email_signature_lines(array $company): array
{
    $lines = [];
    $name = trim((string) ($company['name'] ?? ''));
    if ($name !== '') {
        $lines[] = $name;
    }
    $street = trim((string) ($company['street'] ?? ''));
    if ($street !== '') {
        $lines[] = $street;
    }
    $cityLine = trim(trim((string) ($company['zip'] ?? '')) . ' ' . trim((string) ($company['city'] ?? '')));
    if ($cityLine !== '') {
        $lines[] = $cityLine;
    }
    $phone = trim((string) ($company['phone'] ?? ''));
    if ($phone !== '') {
        $lines[] = 'Tel: ' . $phone;
    }
    $email = trim((string) ($company['email'] ?? ''));
    if ($email !== '') {
        $lines[] = 'E-Mail: ' . $email;
    }
    $website = trim((string) ($company['website'] ?? ''));
    if ($website !== '') {
        $lines[] = 'Web: ' . preg_replace('#^https?://#i', '', $website);
    }
    $vat = trim((string) ($company['vat_id'] ?? ''));
    if ($vat !== '') {
        $lines[] = 'UID: ' . $vat;
    }
    $reg = trim((string) ($company['commercial_register'] ?? ''));
    if ($reg !== '') {
        $lines[] = 'Firmenbuch: ' . $reg;
    }

    return $lines;
}

function poolshop_build_email_signature_plain(array $company): string
{
    $lines = poolshop_email_signature_lines($company);
    if ($lines === []) {
        return '';
    }

    return "\n\n--\n" . implode("\n", $lines) . "\n";
}

function poolshop_build_email_signature_html(array $company, ?PHPMailer $mail = null): string
{
    $lines = poolshop_email_signature_lines($company);
    $hasLogo = poolshop_company_logo_path($company) !== null || poolshop_company_logo_url($company) !== null;
    if ($lines === [] && ! $hasLogo) {
        return '';
    }

    $logoSrc = null;
    if ($mail !== null) {
        $logoSrc = poolshop_embed_company_logo($mail, $company);
    } else {
        $logoSrc = poolshop_company_logo_url($company);
    }

    $textHtml = '';
    foreach ($lines as $i => $line) {
        if ($i === 0) {
            $textHtml .= '<strong style="color:#000a0f;font-size:14px;">' . htmlspecialchars($line, ENT_QUOTES, 'UTF-8') . '</strong><br>';
            continue;
        }
        if (strncmp($line, 'E-Mail: ', 8) === 0) {
            $addr = substr($line, 8);
            $textHtml .= 'E-Mail: <a href="mailto:' . htmlspecialchars($addr, ENT_QUOTES, 'UTF-8') . '" style="color:#1994aa;text-decoration:none;">'
                . htmlspecialchars($addr, ENT_QUOTES, 'UTF-8') . '</a><br>';
            continue;
        }
        if (strncmp($line, 'Web: ', 5) === 0) {
            $website = trim((string) ($company['website'] ?? ''));
            $label = substr($line, 5);
            if ($website !== '') {
                $href = preg_match('#^https?://#i', $website) ? $website : 'https://' . $website;
                $textHtml .= 'Web: <a href="' . htmlspecialchars($href, ENT_QUOTES, 'UTF-8') . '" style="color:#1994aa;text-decoration:none;">'
                    . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</a><br>';
            } else {
                $textHtml .= htmlspecialchars($line, ENT_QUOTES, 'UTF-8') . '<br>';
            }
            continue;
        }
        $textHtml .= htmlspecialchars($line, ENT_QUOTES, 'UTF-8') . '<br>';
    }

    $logoHtml = '';
    if ($logoSrc !== null && $logoSrc !== '') {
        $alt = htmlspecialchars((string) ($company['name'] ?? 'Logo'), ENT_QUOTES, 'UTF-8');
        $logoHtml = '<img src="' . $logoSrc . '" alt="' . $alt . '" width="140" style="display:block;max-width:140px;max-height:64px;height:auto;border:0;">';
    }

    if ($logoHtml !== '') {
        return '<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin-top:28px;padding-top:20px;border-top:1px solid #e4e7e9;font-family:Manrope,Arial,sans-serif;font-size:13px;line-height:1.55;color:#42484a;width:100%;max-width:520px;">'
            . '<tr><td style="padding:0 16px 8px 0;vertical-align:top;width:150px;">' . $logoHtml . '</td>'
            . '<td style="padding:0;vertical-align:top;">' . $textHtml . '</td></tr></table>';
    }

    return '<div style="margin-top:28px;padding-top:20px;border-top:1px solid #e4e7e9;font-family:Manrope,Arial,sans-serif;font-size:13px;line-height:1.55;color:#42484a;max-width:520px;">'
        . $textHtml . '</div>';
}

function poolshop_append_email_signature_html(string $html, array $company, ?PHPMailer $mail = null): string
{
    $sig = poolshop_build_email_signature_html($company, $mail);
    if ($sig === '') {
        return $html;
    }
    if (stripos($html, '</body>') !== false) {
        return preg_replace('/<\/body>/i', $sig . '</body>', $html, 1) ?? ($html . $sig);
    }

    return $html . $sig;
}

function poolshop_apply_email_body(PHPMailer $mail, string $plainBody, array $company): void
{
    $plainBody = rtrim($plainBody);
    $sigPlain = poolshop_build_email_signature_plain($company);
    $sigHtml = poolshop_build_email_signature_html($company, $mail);

    $htmlBody = '<div style="font-family:Manrope,Arial,sans-serif;font-size:15px;line-height:1.55;color:#1a1c1c;">'
        . nl2br(htmlspecialchars($plainBody, ENT_QUOTES, 'UTF-8'))
        . '</div>'
        . $sigHtml;

    $mail->isHTML(true);
    $mail->Body = $htmlBody;
    $mail->AltBody = $plainBody . $sigPlain;
}

function poolshop_html_to_plain_alt(string $html): string
{
    $text = preg_replace('/<br\s*\/?>/i', "\n", $html) ?? $html;
    $text = preg_replace('/<\/p>/i', "\n\n", $text) ?? $text;
    $text = strip_tags($text);
    $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');

    return trim(preg_replace("/\n{3,}/", "\n\n", $text) ?? $text);
}

/**
 * @param array<string,mixed> $company
 * @return array{ok:bool,sent?:bool,message?:string}
 */
function poolshop_send_plain_email(string $toEmail, string $subject, string $body, array $company): array
{
    $toEmail = trim($toEmail);
    if ($toEmail === '' || ! filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'message' => 'Ungültige E-Mail-Adresse.'];
    }
    if (poolshop_require_phpmailer() === null) {
        return ['ok' => false, 'message' => 'PHPMailer fehlt (composer install oder install_phpmailer_web.php).'];
    }

    $mailCfg = poolshop_get_mail_config();
    $ctx = poolshop_prepare_mail_context($company, $mailCfg);
    if (! empty($ctx['error'])) {
        return ['ok' => false, 'message' => (string) $ctx['error']];
    }

    $heloHost = 'localhost';
    $site = trim((string) ($company['website'] ?? ''));
    if ($site !== '') {
        $p = parse_url($site, PHP_URL_HOST);
        if (is_string($p) && $p !== '') {
            $heloHost = $p;
        }
    }
    if ($heloHost === 'localhost' && preg_match('/@([^@]+)$/', $ctx['visible_from'], $hm)) {
        $heloHost = $hm[1];
    }

    $mail = new PHPMailer(true);
    try {
        $mail->CharSet = PHPMailer::CHARSET_UTF8;
        $mail->Hostname = $heloHost;
        $mail->Timeout = 45;

        if ($ctx['use_smtp']) {
            poolshop_apply_smtp_to_mailer($mail, $mailCfg);
        } else {
            if ($ctx['local_mailer'] === 'sendmail') {
                $mail->isSendmail();
            } else {
                $mail->isMail();
            }
        }
        poolshop_apply_from_and_reply($mail, $ctx);

        $mail->addAddress($toEmail);
        $mail->Subject = $subject;
        poolshop_apply_email_body($mail, $body, $company);
        $mail->send();

        return ['ok' => true, 'sent' => true, 'message' => 'Test-E-Mail wurde gesendet.'];
    } catch (Throwable $e) {
        $msg = isset($mail) && $mail->ErrorInfo !== '' ? $mail->ErrorInfo : $e->getMessage();
        if ($ctx['use_smtp']) {
            $msg .= ' — Prüfen Sie Verwaltung → E-Mail (SMTP-Host, Benutzer, Passwort, Absender).';
        }
        return ['ok' => false, 'message' => $msg];
    }
}

/**
 * @param array<string, mixed> $customerPayload
 * @param array<string, mixed> $company
 * @return array{sent: bool, message?: string}
 */
function poolshop_send_offer_pdf_email(string $toEmail, array $customerPayload, array $company, string $offerNumber, string $pdfBinary): array
{
    $toEmail = trim($toEmail);
    if ($toEmail === '' || ! filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
        return ['sent' => false, 'message' => 'Ungültige E-Mail-Adresse'];
    }
    if ($pdfBinary === '') {
        return ['sent' => false, 'message' => 'PDF ist leer'];
    }
    if (poolshop_require_phpmailer() === null) {
        return [
            'sent' => false,
            'message' => 'PHPMailer fehlt. Einmalig install_phpmailer_web.php oder composer install auf dem Server.',
        ];
    }

    $mailCfg = poolshop_get_mail_config();
    $ctx = poolshop_prepare_mail_context($company, $mailCfg);
    if (! empty($ctx['error'])) {
        return ['sent' => false, 'message' => (string) $ctx['error']];
    }

    $fn = trim((string) ($customerPayload['first_name'] ?? ''));
    $ln = trim((string) ($customerPayload['last_name'] ?? ''));
    $greetName = trim($fn . ' ' . $ln);
    $greeting = $greetName !== '' ? ('Guten Tag ' . $greetName . ',') : 'Guten Tag,';

    $plain = $greeting . "\n\n";
    $plain .= "vielen Dank für Ihre Anfrage über unseren Pool-Konfigurator.\n\n";
    $plain .= 'Im Anhang finden Sie Ihr unverbindliches Angebot';
    if ($offerNumber !== '') {
        $plain .= ' (Belegnummer ' . $offerNumber . ')';
    }
    $plain .= " als PDF.\n\n";
    $plain .= "Bei Rückfragen stehen wir Ihnen gerne zur Verfügung.\n\n";
    $plain .= "Freundliche Grüße\n";

    $subject = 'Ihr unverbindliches Angebot' . ($offerNumber !== '' ? ' ' . $offerNumber : '');
    require_once __DIR__ . '/../../includes/document_pdf_filename.php';
    $safeFile = document_pdf_build_filename(
        $offerNumber !== '' ? $offerNumber : 'Angebot',
        is_array($customerPayload) ? $customerPayload : []
    );

    $heloHost = 'localhost';
    $site = trim((string) ($company['website'] ?? ''));
    if ($site !== '') {
        $p = parse_url($site, PHP_URL_HOST);
        if (is_string($p) && $p !== '') {
            $heloHost = $p;
        }
    }
    if ($heloHost === 'localhost' && preg_match('/@([^@]+)$/', $ctx['visible_from'], $hm)) {
        $heloHost = $hm[1];
    }

    $mail = new PHPMailer(true);
    try {
        $mail->CharSet = PHPMailer::CHARSET_UTF8;
        $mail->Hostname = $heloHost;
        $mail->Timeout = 45;

        if ($ctx['use_smtp']) {
            poolshop_apply_smtp_to_mailer($mail, $mailCfg);
        } else {
            if ($ctx['local_mailer'] === 'sendmail') {
                $mail->isSendmail();
            } else {
                $mail->isMail();
            }
        }
        poolshop_apply_from_and_reply($mail, $ctx);

        $midDomain = preg_match('/@([^@]+)$/', $ctx['visible_from'], $midM) ? $midM[1] : $heloHost;
        $mail->MessageID = sprintf('<%s@%s>', bin2hex(random_bytes(8)), $midDomain);

        $mail->addAddress($toEmail);
        $mail->Subject = $subject;
        poolshop_apply_email_body($mail, $plain, $company);
        $mail->addStringAttachment($pdfBinary, $safeFile, PHPMailer::ENCODING_BASE64, 'application/pdf');
        $mail->send();

        return ['sent' => true];
    } catch (Throwable $e) {
        $msg = isset($mail) && $mail->ErrorInfo !== '' ? $mail->ErrorInfo : $e->getMessage();
        if ($ctx['use_smtp']) {
            $msg .= ' — Prüfen Sie Verwaltung → E-Mail (SMTP).';
        } elseif ($ctx['transport'] === 'auto' && $ctx['smtp_host'] === '' && stripos((string) PHP_OS, 'WIN') === 0) {
            $msg .= ' — Unter Windows mail() oft unbrauchbar: Verwaltung → E-Mail → SMTP konfigurieren.';
        }
        return ['sent' => false, 'message' => $msg];
    }
}

/**
 * E-Mail mit Auftrags-PDF (Webshop-Bestellbestätigung).
 *
 * @param array<string, mixed> $company
 * @return array{sent: bool, message?: string}
 */
function poolshop_send_order_pdf_email(
    string $toEmail,
    string $subject,
    string $body,
    array $company,
    string $orderNumber,
    string $pdfBinary,
    ?int $orderId = null,
    ?array $customerPayload = null
): array {
    $toEmail = trim($toEmail);
    if ($toEmail === '' || !filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
        return ['sent' => false, 'message' => 'Ungültige E-Mail-Adresse'];
    }
    if ($pdfBinary === '') {
        return ['sent' => false, 'message' => 'PDF ist leer'];
    }
    if (poolshop_require_phpmailer() === null) {
        return [
            'sent' => false,
            'message' => 'PHPMailer fehlt. Einmalig install_phpmailer_web.php oder composer install auf dem Server.',
        ];
    }

    $mailCfg = poolshop_get_mail_config();
    $ctx = poolshop_prepare_mail_context($company, $mailCfg);
    if (!empty($ctx['error'])) {
        return ['sent' => false, 'message' => (string) $ctx['error']];
    }

    require_once __DIR__ . '/../../includes/document_pdf_filename.php';
    if ($orderId !== null && $orderId > 0) {
        $safeFile = document_pdf_filename_for('order', $orderId, null, $orderNumber);
    } else {
        $safeFile = document_pdf_build_filename(
            $orderNumber !== '' ? $orderNumber : 'Auftrag',
            is_array($customerPayload) ? $customerPayload : []
        );
    }

    $heloHost = 'localhost';
    $site = trim((string) ($company['website'] ?? ''));
    if ($site !== '') {
        $p = parse_url($site, PHP_URL_HOST);
        if (is_string($p) && $p !== '') {
            $heloHost = $p;
        }
    }
    if ($heloHost === 'localhost' && preg_match('/@([^@]+)$/', $ctx['visible_from'], $hm)) {
        $heloHost = $hm[1];
    }

    $mail = new PHPMailer(true);
    try {
        $mail->CharSet = PHPMailer::CHARSET_UTF8;
        $mail->Hostname = $heloHost;
        $mail->Timeout = 45;

        if ($ctx['use_smtp']) {
            poolshop_apply_smtp_to_mailer($mail, $mailCfg);
        } else {
            if ($ctx['local_mailer'] === 'sendmail') {
                $mail->isSendmail();
            } else {
                $mail->isMail();
            }
        }
        poolshop_apply_from_and_reply($mail, $ctx);

        $midDomain = preg_match('/@([^@]+)$/', $ctx['visible_from'], $midM) ? $midM[1] : $heloHost;
        $mail->MessageID = sprintf('<%s@%s>', bin2hex(random_bytes(8)), $midDomain);

        $mail->addAddress($toEmail);
        $mail->Subject = $subject;
        poolshop_apply_email_body($mail, $body, $company);
        $mail->addStringAttachment($pdfBinary, $safeFile, PHPMailer::ENCODING_BASE64, 'application/pdf');
        $mail->send();

        return ['sent' => true];
    } catch (Throwable $e) {
        $msg = isset($mail) && $mail->ErrorInfo !== '' ? $mail->ErrorInfo : $e->getMessage();
        if ($ctx['use_smtp']) {
            $msg .= ' — Prüfen Sie Verwaltung → E-Mail (SMTP).';
        }
        return ['sent' => false, 'message' => $msg];
    }
}

/**
 * @param array<string, mixed> $customerPayload
 * @param array<string, mixed> $company
 * @param list<array{filename:string,binary:string}> $attachments
 * @return array{sent: bool, message?: string}
 */
function poolshop_send_document_bundle_email(
    string $toEmail,
    array $customerPayload,
    array $company,
    array $attachments,
    string $subject,
    string $body
): array {
    $toEmail = trim($toEmail);
    if ($toEmail === '' || !filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
        return ['sent' => false, 'message' => 'Ungültige E-Mail-Adresse'];
    }
    if ($attachments === []) {
        return ['sent' => false, 'message' => 'Keine Anhänge'];
    }
    if (poolshop_require_phpmailer() === null) {
        return [
            'sent' => false,
            'message' => 'PHPMailer fehlt. Einmalig install_phpmailer_web.php oder composer install auf dem Server.',
        ];
    }

    $mailCfg = poolshop_get_mail_config();
    $ctx = poolshop_prepare_mail_context($company, $mailCfg);
    if (!empty($ctx['error'])) {
        return ['sent' => false, 'message' => (string) $ctx['error']];
    }

    $heloHost = 'localhost';
    $site = trim((string) ($company['website'] ?? ''));
    if ($site !== '') {
        $p = parse_url($site, PHP_URL_HOST);
        if (is_string($p) && $p !== '') {
            $heloHost = $p;
        }
    }
    if ($heloHost === 'localhost' && preg_match('/@([^@]+)$/', $ctx['visible_from'], $hm)) {
        $heloHost = $hm[1];
    }

    $mail = new PHPMailer(true);
    try {
        $mail->CharSet = PHPMailer::CHARSET_UTF8;
        $mail->Hostname = $heloHost;
        $mail->Timeout = 45;

        if ($ctx['use_smtp']) {
            poolshop_apply_smtp_to_mailer($mail, $mailCfg);
        } elseif ($ctx['local_mailer'] === 'sendmail') {
            $mail->isSendmail();
        } else {
            $mail->isMail();
        }
        poolshop_apply_from_and_reply($mail, $ctx);

        $midDomain = preg_match('/@([^@]+)$/', $ctx['visible_from'], $midM) ? $midM[1] : $heloHost;
        $mail->MessageID = sprintf('<%s@%s>', bin2hex(random_bytes(8)), $midDomain);

        $mail->addAddress($toEmail);
        $mail->Subject = $subject;
        poolshop_apply_email_body($mail, $body, $company);

        foreach ($attachments as $att) {
            $fn = (string) ($att['filename'] ?? 'Dokument.pdf');
            $bin = (string) ($att['binary'] ?? '');
            if ($bin !== '') {
                $mail->addStringAttachment($bin, $fn, PHPMailer::ENCODING_BASE64, 'application/pdf');
            }
        }

        $mail->send();

        return ['sent' => true];
    } catch (Throwable $e) {
        $msg = isset($mail) && $mail->ErrorInfo !== '' ? $mail->ErrorInfo : $e->getMessage();
        if ($ctx['use_smtp']) {
            $msg .= ' — Prüfen Sie Verwaltung → E-Mail (SMTP).';
        }
        return ['sent' => false, 'message' => $msg];
    }
}

function poolshop_should_send_offer_pdf_email(): bool
{
    return ! empty(poolshop_get_mail_config()['send_offer_pdf_email']);
}
