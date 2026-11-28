<?php
declare(strict_types=1);

require_once __DIR__ . '/../settings/settings.class.php';
require_once __DIR__ . '/../pool_shop/pool_shop_quote_mailer.php';

class WebsiteMailer
{
    public static function sendHtml(string $to, string $subject, string $htmlBody, ?string $replyTo = null): bool
    {
        $to = trim($to);
        if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return false;
        }
        if (poolshop_require_phpmailer() === null) {
            $headers = "MIME-Version: 1.0\r\nContent-Type: text/html; charset=UTF-8\r\n";
            return @mail($to, $subject, $htmlBody, $headers);
        }

        $company = Settings::getCompanyData();
        $mailCfg = poolshop_get_mail_config();
        $ctx = poolshop_prepare_mail_context($company, $mailCfg);
        if (! empty($ctx['error'])) {
            error_log('WebsiteMailer: ' . $ctx['error']);
            return false;
        }

        $mail = new PHPMailer\PHPMailer\PHPMailer(true);
        try {
            $mail->CharSet = 'UTF-8';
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
            if ($replyTo && filter_var($replyTo, FILTER_VALIDATE_EMAIL)) {
                $mail->clearReplyTos();
                $mail->addReplyTo($replyTo, $ctx['from_name']);
            }
            $mail->addAddress($to);
            $mail->Subject = $subject;
            $mail->isHTML(true);
            $htmlBody = poolshop_append_email_signature_html($htmlBody, $company, $mail);
            $mail->Body = $htmlBody;
            $mail->AltBody = poolshop_html_to_plain_alt($htmlBody) . poolshop_build_email_signature_plain($company);
            return $mail->send();
        } catch (Throwable $e) {
            error_log('WebsiteMailer: ' . $e->getMessage());
            return false;
        }
    }
}
