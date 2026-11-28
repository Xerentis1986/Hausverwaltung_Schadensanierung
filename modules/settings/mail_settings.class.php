<?php
declare(strict_types=1);

require_once __DIR__ . '/settings.class.php';

/**
 * SMTP / E-Mail für Pool-Konfigurator, Website-Formulare und Tests.
 * Werte in company_settings (Tab Verwaltung → E-Mail).
 */
class MailSettings
{
    /** @var array<string,mixed>|null */
    private static ?array $cache = null;

    public static function settingKeys(): array
    {
        return [
            'shop_mail_transport',
            'shop_smtp_host',
            'shop_smtp_port',
            'shop_smtp_user',
            'shop_smtp_pass',
            'shop_smtp_from_email',
            'shop_smtp_from_name',
            'shop_smtp_reply_to_email',
            'shop_smtp_mask_from',
            'shop_smtp_public_from_email',
            'shop_smtp_encryption',
            'shop_smtp_verify_peer',
            'shop_send_offer_pdf_email',
            'shop_mail_configured',
        ];
    }

    public static function hasStoredConfig(): bool
    {
        if (Settings::get('shop_mail_configured', '0') === '1') {
            return true;
        }
        return trim((string) Settings::get('shop_smtp_host', '')) !== '';
    }

    /**
     * @return array{
     *   transport:string,
     *   smtp_host:string,
     *   smtp_port:int,
     *   smtp_user:string,
     *   smtp_pass:string,
     *   smtp_from_email:string,
     *   smtp_from_name:string,
     *   smtp_reply_to_email:string,
     *   smtp_mask_from:bool,
     *   smtp_public_from_email:string,
     *   smtp_encryption:string,
     *   smtp_verify_peer:bool,
     *   send_offer_pdf_email:bool
     * }
     */
    public static function getAll(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }

        self::$cache = [
            'transport' => self::normalizeTransport((string) Settings::get('shop_mail_transport', 'mail')),
            'smtp_host' => trim((string) Settings::get('shop_smtp_host', '')),
            'smtp_port' => max(1, (int) Settings::get('shop_smtp_port', '587')),
            'smtp_user' => trim((string) Settings::get('shop_smtp_user', '')),
            'smtp_pass' => (string) Settings::get('shop_smtp_pass', ''),
            'smtp_from_email' => trim((string) Settings::get('shop_smtp_from_email', '')),
            'smtp_from_name' => trim((string) Settings::get('shop_smtp_from_name', '')),
            'smtp_reply_to_email' => trim((string) Settings::get('shop_smtp_reply_to_email', '')),
            'smtp_mask_from' => Settings::get('shop_smtp_mask_from', '0') === '1',
            'smtp_public_from_email' => trim((string) Settings::get('shop_smtp_public_from_email', '')),
            'smtp_encryption' => self::normalizeEncryption((string) Settings::get('shop_smtp_encryption', 'tls')),
            'smtp_verify_peer' => Settings::get('shop_smtp_verify_peer', '1') !== '0',
            'send_offer_pdf_email' => Settings::get('shop_send_offer_pdf_email', '1') !== '0',
        ];

        return self::$cache;
    }

    /** Für Admin-Formular (Passwort nicht im Klartext anzeigen). */
    public static function getAllForForm(): array
    {
        $cfg = self::getAll();
        $cfg['has_password'] = $cfg['smtp_pass'] !== '';
        $cfg['smtp_pass'] = '';
        return $cfg;
    }

    public static function clearCache(): void
    {
        self::$cache = null;
    }

    /**
     * Einmalig Werte aus config/shop_api.php übernehmen, wenn noch nichts in der DB steht.
     */
    public static function maybeImportLegacyConfig(): void
    {
        if (self::hasStoredConfig()) {
            return;
        }

        $shopApi = dirname(__DIR__, 2) . '/config/shop_api.php';
        if (is_readable($shopApi)) {
            require_once $shopApi;
        }

        $map = [
            'shop_mail_transport' => defined('SHOP_MAIL_TRANSPORT') ? (string) SHOP_MAIL_TRANSPORT : 'mail',
            'shop_smtp_host' => defined('SHOP_SMTP_HOST') ? trim((string) SHOP_SMTP_HOST) : '',
            'shop_smtp_port' => defined('SHOP_SMTP_PORT') ? (string) (int) SHOP_SMTP_PORT : '587',
            'shop_smtp_user' => defined('SHOP_SMTP_USER') ? trim((string) SHOP_SMTP_USER) : '',
            'shop_smtp_pass' => defined('SHOP_SMTP_PASS') ? (string) SHOP_SMTP_PASS : '',
            'shop_smtp_from_email' => defined('SHOP_SMTP_FROM_EMAIL') ? trim((string) SHOP_SMTP_FROM_EMAIL) : '',
            'shop_smtp_encryption' => defined('SHOP_SMTP_ENCRYPTION') ? (string) SHOP_SMTP_ENCRYPTION : 'tls',
            'shop_smtp_verify_peer' => (defined('SHOP_SMTP_VERIFY_PEER') && ! (bool) SHOP_SMTP_VERIFY_PEER) ? '0' : '1',
            'shop_send_offer_pdf_email' => (defined('SHOP_SEND_OFFER_PDF_EMAIL') && ! SHOP_SEND_OFFER_PDF_EMAIL) ? '0' : '1',
        ];

        if ($map['shop_smtp_host'] === '' && $map['shop_smtp_user'] === '') {
            return;
        }

        foreach ($map as $key => $value) {
            Settings::set($key, $value);
        }
        Settings::set('shop_mail_configured', '1');
        self::clearCache();
    }

    /** @param array<string,mixed> $post */
    public static function save(array $post): array
    {
        $transport = self::normalizeTransport((string) ($post['shop_mail_transport'] ?? 'mail'));
        $host = trim((string) ($post['shop_smtp_host'] ?? ''));
        $port = max(1, (int) ($post['shop_smtp_port'] ?? 587));
        $user = trim((string) ($post['shop_smtp_user'] ?? ''));
        $from = trim((string) ($post['shop_smtp_from_email'] ?? ''));
        $fromName = trim((string) ($post['shop_smtp_from_name'] ?? ''));
        $replyTo = trim((string) ($post['shop_smtp_reply_to_email'] ?? ''));
        $maskFrom = ! empty($post['shop_smtp_mask_from']) ? '1' : '0';
        $publicFrom = trim((string) ($post['shop_smtp_public_from_email'] ?? ''));
        $enc = self::normalizeEncryption((string) ($post['shop_smtp_encryption'] ?? 'tls'));
        $verify = ! empty($post['shop_smtp_verify_peer']) ? '1' : '0';
        $sendPdf = ! empty($post['shop_send_offer_pdf_email']) ? '1' : '0';

        if ($transport === 'smtp' && $host === '') {
            return ['ok' => false, 'message' => 'Bei Versand „SMTP“ ist der SMTP-Host Pflicht.'];
        }
        if ($from !== '' && ! filter_var($from, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'message' => 'Technische Absender-E-Mail (SMTP) ist ungültig.'];
        }
        if ($replyTo !== '' && ! filter_var($replyTo, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'message' => 'Antwort-E-Mail (Reply-To) ist ungültig.'];
        }
        if ($maskFrom === '1') {
            if ($publicFrom === '' || ! filter_var($publicFrom, FILTER_VALIDATE_EMAIL)) {
                return ['ok' => false, 'message' => 'Bei maskiertem Absender ist eine gültige sichtbare Absender-E-Mail Pflicht.'];
            }
        } elseif ($publicFrom !== '' && ! filter_var($publicFrom, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'message' => 'Sichtbare Absender-E-Mail ist ungültig.'];
        }

        Settings::set('shop_mail_transport', $transport);
        Settings::set('shop_smtp_host', $host);
        Settings::set('shop_smtp_port', (string) $port);
        Settings::set('shop_smtp_user', $user);
        Settings::set('shop_smtp_from_email', $from);
        Settings::set('shop_smtp_from_name', $fromName);
        Settings::set('shop_smtp_reply_to_email', $replyTo);
        Settings::set('shop_smtp_mask_from', $maskFrom);
        Settings::set('shop_smtp_public_from_email', $publicFrom);
        Settings::set('shop_smtp_encryption', $enc);
        Settings::set('shop_smtp_verify_peer', $verify);
        Settings::set('shop_send_offer_pdf_email', $sendPdf);
        Settings::set('shop_mail_configured', '1');

        $newPass = (string) ($post['shop_smtp_pass'] ?? '');
        if ($newPass !== '') {
            Settings::set('shop_smtp_pass', $newPass);
        }

        self::clearCache();

        return ['ok' => true, 'message' => 'E-Mail-Einstellungen gespeichert.'];
    }

    public static function sendTestEmail(string $toEmail): array
    {
        $toEmail = trim($toEmail);
        if ($toEmail === '' || ! filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'message' => 'Bitte eine gültige Test-E-Mail-Adresse angeben.'];
        }

        require_once __DIR__ . '/../pool_shop/pool_shop_quote_mailer.php';

        $company = Settings::getCompanyData();
        $subject = 'MasterDeskPro SMTP-Test';
        $body = "Dies ist eine Test-E-Mail aus der CRM-Verwaltung (E-Mail-Tab).\n\n"
            . "Zeitpunkt: " . date('c') . "\n"
            . "Transport: " . self::getAll()['transport'] . "\n";
        $cfg = self::getAll();
        $ctxFile = __DIR__ . '/../pool_shop/pool_shop_quote_mailer.php';
        if (is_readable($ctxFile)) {
            require_once $ctxFile;
            $ctx = poolshop_prepare_mail_context($company, $cfg);
            if (empty($ctx['error'])) {
                $body .= "Anzeigename: " . ($ctx['from_name'] ?? '') . "\n";
                $body .= "Sichtbar From: " . ($ctx['visible_from'] ?? '') . "\n";
                $body .= "Technisch (SMTP): " . ($ctx['envelope_from'] ?? '') . "\n";
                $body .= "Reply-To: " . ($ctx['reply_to'] ?? '') . "\n";
            }
        }

        return poolshop_send_plain_email($toEmail, $subject, $body, $company);
    }

    private static function normalizeTransport(string $value): string
    {
        $value = strtolower(trim($value));
        if ($value === 'php_mail') {
            $value = 'mail';
        }
        return in_array($value, ['auto', 'smtp', 'mail', 'sendmail'], true) ? $value : 'auto';
    }

    private static function normalizeEncryption(string $value): string
    {
        $value = strtolower(trim($value));
        return in_array($value, ['tls', 'ssl', ''], true) ? $value : 'tls';
    }
}
