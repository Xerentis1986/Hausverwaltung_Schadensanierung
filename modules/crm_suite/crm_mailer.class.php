<?php
declare(strict_types=1);

/**
 * Einheitlicher E-Mail-Versand für CRM (SMTP aus Verwaltung → E-Mail).
 */
class CrmMailer
{
    /** @return array{ok:bool,sent?:bool,message?:string} */
    public static function send(string $toEmail, string $subject, string $body, ?array $company = null): array
    {
        $mailer = dirname(__DIR__) . '/pool_shop/pool_shop_quote_mailer.php';
        if (!is_file($mailer)) {
            return ['ok' => false, 'message' => 'Mailer nicht gefunden.'];
        }
        require_once $mailer;
        if ($company === null) {
            require_once dirname(__DIR__) . '/settings/settings.class.php';
            $company = Settings::getCompanyData();
        }
        return poolshop_send_plain_email($toEmail, $subject, $body, $company);
    }
}
