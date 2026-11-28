<?php
declare(strict_types=1);

require_once __DIR__ . '/../settings/settings.class.php';
require_once __DIR__ . '/website_mailer.php';

class WebsiteFormMailer
{
    /**
     * @param array<string,string> $fields
     * @param array<string,mixed> $form
     */
    public static function sendNotification(array $form, array $fields, ?int $customerId = null): bool
    {
        $to = trim((string) ($form['notify_email'] ?? ''));
        if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
            $to = trim((string) Settings::get('website_contact_email', ''));
        }
        if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return false;
        }

        $title = (string) ($form['title'] ?? 'Website-Formular');
        $site = (string) Settings::get('website_site_name', 'MasterDesk');
        $rows = '';
        foreach ($fields as $k => $v) {
            $rows .= '<tr><td style="padding:8px;border:1px solid #eee;font-weight:600;">'
                . htmlspecialchars($k, ENT_QUOTES, 'UTF-8')
                . '</td><td style="padding:8px;border:1px solid #eee;">'
                . nl2br(htmlspecialchars($v, ENT_QUOTES, 'UTF-8'))
                . '</td></tr>';
        }
        $crmLink = $customerId ? 'Kunde #' . $customerId . ' im CRM prüfen.' : '';
        $html = '<!DOCTYPE html><html><body style="font-family:Manrope,Arial,sans-serif;color:#111;">'
            . '<div style="max-width:560px;margin:0 auto;padding:24px;">'
            . '<h2 style="color:#1994aa;">' . htmlspecialchars($site, ENT_QUOTES, 'UTF-8') . ' — ' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</h2>'
            . '<p>Neue Anfrage über die Website:</p>'
            . '<table style="width:100%;border-collapse:collapse;">' . $rows . '</table>'
            . ($crmLink ? '<p style="margin-top:16px;color:#666;">' . htmlspecialchars($crmLink, ENT_QUOTES, 'UTF-8') . '</p>' : '')
            . '</div></body></html>';

        $reply = $fields['email'] ?? null;
        return WebsiteMailer::sendHtml($to, 'Website: ' . $title, $html, is_string($reply) ? $reply : null);
    }

    /** @param array<string,string> $fields @param array<string,mixed> $form */
    public static function sendCustomerConfirmation(array $form, array $fields): bool
    {
        if (empty($form['send_customer_confirm'])) {
            return false;
        }
        $email = trim((string) ($fields['email'] ?? ''));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return false;
        }
        $site = (string) Settings::get('website_site_name', 'MasterDesk');
        $subject = trim((string) ($form['confirm_email_subject'] ?? ''));
        if ($subject === '') {
            $subject = 'Ihre Anfrage bei ' . $site;
        }
        $body = trim((string) ($form['confirm_email_body'] ?? ''));
        if ($body === '') {
            $name = trim((string) ($fields['name'] ?? ''));
            $body = '<p>Guten Tag' . ($name !== '' ? ' ' . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') : '') . ',</p>'
                . '<p>vielen Dank für Ihre Nachricht. Wir haben Ihre Anfrage erhalten und melden uns in Kürze.</p>'
                . '<p>Freundliche Grüße</p>';
        } else {
            $body = nl2br(htmlspecialchars($body, ENT_QUOTES, 'UTF-8'));
        }
        return WebsiteMailer::sendHtml($email, $subject, $body);
    }
}

