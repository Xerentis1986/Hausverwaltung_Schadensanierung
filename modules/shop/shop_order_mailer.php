<?php
declare(strict_types=1);

require_once __DIR__ . '/../settings/settings.class.php';
require_once __DIR__ . '/../pool_shop/pool_shop_quote_mailer.php';

/**
 * E-Mails für Webshop-Bestellungen (Bestätigung mit PDF, Zahlung, Admin).
 */
class ShopOrderMailer
{
    public static function customerEmailsEnabled(): bool
    {
        return (int) Settings::get('webshop_order_email_customer', 1) === 1;
    }

    public static function pdfAttachmentEnabled(): bool
    {
        return (int) Settings::get('webshop_order_email_pdf', 1) === 1;
    }

    public static function adminEmailsEnabled(): bool
    {
        return (int) Settings::get('webshop_order_email_admin', 1) === 1;
    }

    public static function adminEmail(): string
    {
        $custom = trim((string) Settings::get('webshop_order_admin_email', ''));
        if ($custom !== '' && filter_var($custom, FILTER_VALIDATE_EMAIL)) {
            return $custom;
        }
        $company = Settings::getCompanyData();
        $email = trim((string) ($company['email'] ?? ''));
        return filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : '';
    }

    public static function b2bRegisterAdminEmailsEnabled(): bool
    {
        return (int) Settings::get('webshop_b2b_register_email_admin', 1) === 1;
    }

    /** @return array{sent:bool,message?:string} */
    public static function sendB2bRegistrationNotification(
        int $customerId,
        string $email,
        string $companyName,
        string $firstName,
        string $lastName
    ): array {
        if (!self::b2bRegisterAdminEmailsEnabled()) {
            return ['sent' => false, 'message' => 'Admin-Benachrichtigung deaktiviert.'];
        }

        $to = self::adminEmail();
        if ($to === '') {
            return ['sent' => false, 'message' => 'Keine Admin-E-Mail konfiguriert.'];
        }

        $company = Settings::getCompanyData();
        $name = trim($firstName . ' ' . $lastName);
        $subject = 'Neue B2B-Shop-Registrierung: ' . ($companyName !== '' ? $companyName : $name);

        $body = "Neue B2B-Registrierung im Webshop\n\n";
        $body .= "Firma: " . ($companyName !== '' ? $companyName : '—') . "\n";
        $body .= "Ansprechpartner: " . $name . "\n";
        $body .= "E-Mail: " . $email . "\n";
        $body .= "Kunden-ID: " . $customerId . "\n\n";
        $body .= "Bitte im CRM unter Shop-Konten freigeben oder ablehnen.\n";

        $result = poolshop_send_plain_email($to, $subject, $body, $company);
        return ['sent' => !empty($result['ok']), 'message' => $result['message'] ?? ''];
    }

    /**
     * @return array{sent:bool,message?:string,pdf_attached?:bool,pdf_error?:string|null}
     */
    public static function sendOrderConfirmation(int $orderId, int $customerId, ?array $paymentInfo = null): array
    {
        if (!self::customerEmailsEnabled()) {
            return ['sent' => false, 'message' => 'Kunden-E-Mail deaktiviert.'];
        }

        $customer = db()->fetchOne('SELECT * FROM customers WHERE id = ?', [$customerId]);
        $order = db()->fetchOne('SELECT * FROM orders WHERE id = ?', [$orderId]);
        if (!$customer || !$order) {
            return ['sent' => false, 'message' => 'Kunde oder Auftrag nicht gefunden.'];
        }

        $to = trim((string) ($customer['email'] ?? ''));
        if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return ['sent' => false, 'message' => 'Keine Kunden-E-Mail hinterlegt.'];
        }

        $company = Settings::getCompanyData();
        $name = self::customerDisplayName($customer);
        $orderNo = (string) ($order['order_number'] ?? $orderId);
        $subject = 'Bestellbestätigung – Auftrag ' . $orderNo;
        $body = self::buildOrderConfirmationBody($order, $customer, $name, $paymentInfo, false);

        $pdfBinary = null;
        $pdfError = null;
        if (self::pdfAttachmentEnabled()) {
            $pdfBinary = self::generateOrderPdf($orderId, $pdfError);
        }

        if ($pdfBinary !== null && $pdfBinary !== '') {
            $bodyWithPdf = self::buildOrderConfirmationBody($order, $customer, $name, $paymentInfo, true);
            $mailRes = poolshop_send_order_pdf_email($to, $subject, $bodyWithPdf, $company, $orderNo, $pdfBinary, $orderId, $customer);
            $sent = !empty($mailRes['sent']);
            if ($sent) {
                self::notifyAdmin($orderId, $customerId, $orderNo, self::formatTotal($order), false, $pdfBinary);
            }
            return [
                'sent' => $sent,
                'message' => $mailRes['message'] ?? '',
                'pdf_attached' => true,
                'pdf_error' => $pdfError,
            ];
        }

        $result = poolshop_send_plain_email($to, $subject, $body, $company);
        if (!empty($result['ok'])) {
            self::notifyAdmin($orderId, $customerId, $orderNo, self::formatTotal($order), false, null);
        }

        return [
            'sent' => !empty($result['ok']),
            'message' => $result['message'] ?? '',
            'pdf_attached' => false,
            'pdf_error' => $pdfError,
        ];
    }

    /** @return array{sent:bool,message?:string} */
    public static function sendPaymentConfirmation(int $orderId, int $customerId, float $amount, ?int $invoiceId = null): array
    {
        if (!self::customerEmailsEnabled()) {
            return ['sent' => false];
        }

        $customer = db()->fetchOne('SELECT * FROM customers WHERE id = ?', [$customerId]);
        $order = db()->fetchOne('SELECT order_number FROM orders WHERE id = ?', [$orderId]);
        if (!$customer || !$order) {
            return ['sent' => false];
        }

        $to = trim((string) ($customer['email'] ?? ''));
        if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return ['sent' => false];
        }

        $company = Settings::getCompanyData();
        $orderNo = (string) ($order['order_number'] ?? $orderId);
        $name = self::customerDisplayName($customer);
        $amountFmt = number_format($amount, 2, ',', '.');

        $invoiceNo = '';
        if ($invoiceId !== null && $invoiceId > 0) {
            $invoice = db()->fetchOne('SELECT invoice_number FROM invoices WHERE id = ?', [$invoiceId]);
            $invoiceNo = (string) ($invoice['invoice_number'] ?? '');
        }

        $body = "Guten Tag " . $name . ",\n\n";
        $body .= "Ihre Online-Zahlung für Auftrag " . $orderNo . " ist bei uns eingegangen.\n";
        $body .= "Betrag: " . $amountFmt . " EUR\n";
        if ($invoiceNo !== '') {
            $body .= "Rechnung: " . $invoiceNo . "\n";
        }
        $body .= "\nVielen Dank!\n\n";
        $body .= "Mit freundlichen Grüßen\n";

        $pdfError = null;
        $pdfBinary = null;
        $pdfLabel = 'Auftrag';
        if (self::pdfAttachmentEnabled()) {
            if ($invoiceId !== null && $invoiceId > 0) {
                $pdfBinary = self::generateInvoicePdf($invoiceId, $pdfError);
                $pdfLabel = 'Rechnung';
            }
            if ($pdfBinary === null || $pdfBinary === '') {
                $pdfBinary = self::generateOrderPdf($orderId, $pdfError);
                $pdfLabel = 'Auftrag';
            }
        }

        $subject = $invoiceNo !== ''
            ? 'Zahlungsbestätigung – Rechnung ' . $invoiceNo
            : 'Zahlungsbestätigung – Auftrag ' . $orderNo;

        if ($pdfBinary !== null && $pdfBinary !== '') {
            $body .= "\nIm Anhang finden Sie Ihre " . $pdfLabel . " als PDF.\n";
            $mailRes = poolshop_send_order_pdf_email(
                $to,
                $subject,
                $body,
                $company,
                $invoiceNo !== '' ? $invoiceNo : $orderNo,
                $pdfBinary
            );
            return ['sent' => !empty($mailRes['sent']), 'message' => $mailRes['message'] ?? ''];
        }

        $result = poolshop_send_plain_email($to, $subject, $body, $company);
        return ['sent' => !empty($result['ok']), 'message' => $result['message'] ?? ''];
    }

    /**
     * @param array<string,mixed> $order
     * @param array<string,mixed> $customer
     * @param array<string,mixed>|null $paymentInfo
     */
    private static function buildOrderConfirmationBody(
        array $order,
        array $customer,
        string $name,
        ?array $paymentInfo,
        bool $mentionPdf
    ): string {
        $orderId = (int) ($order['id'] ?? 0);
        $orderNo = (string) ($order['order_number'] ?? $orderId);
        $total = self::formatTotal($order);
        $company = Settings::getCompanyData();

        $items = db()->fetchAll(
            'SELECT description, quantity, unit, unit_price, total_price FROM order_items WHERE order_id = ? ORDER BY position',
            [$orderId]
        );

        $body = "Guten Tag " . $name . ",\n\n";
        $body .= "vielen Dank für Ihre Bestellung im Webshop.\n\n";
        $body .= "Auftragsnummer: " . $orderNo . "\n";
        $body .= "Datum: " . date('d.m.Y H:i') . "\n";
        $body .= "Gesamtbetrag (inkl. MwSt.): " . $total . " EUR\n\n";

        if ($items) {
            $body .= "Positionen:\n";
            foreach ($items as $it) {
                $body .= sprintf(
                    "- %s — %s %s à %s EUR = %s EUR\n",
                    $it['description'],
                    rtrim(rtrim(number_format((float) $it['quantity'], 3, ',', '.'), '0'), ','),
                    $it['unit'] ?? 'Stk',
                    number_format((float) $it['unit_price'], 2, ',', '.'),
                    number_format((float) $it['total_price'], 2, ',', '.')
                );
            }
            $body .= "\n";
        }

        if ($mentionPdf) {
            $body .= "Im Anhang finden Sie Ihre Auftragsbestätigung als PDF.\n\n";
        }

        if (!empty($order['notes'])) {
            $body .= "Ihre Anmerkung:\n" . trim((string) $order['notes']) . "\n\n";
        }

        if ($paymentInfo && !empty($paymentInfo['checkout_url'])) {
            $payAmount = number_format((float) ($paymentInfo['amount'] ?? 0), 2, ',', '.');
            $body .= "Online-Zahlung:\n";
            $body .= "Bitte schließen Sie die Zahlung über Mollie ab (Betrag: " . $payAmount . " EUR):\n";
            $body .= $paymentInfo['checkout_url'] . "\n\n";
        } elseif (!$mentionPdf) {
            $body .= "Wir prüfen Ihre Bestellung und melden uns bei Ihnen.\n\n";
        }

        $body .= "Mit freundlichen Grüßen\n";

        return $body;
    }

    private static function generateOrderPdf(int $orderId, ?string &$error = null): ?string
    {
        try {
            if (!defined('CRM_PDF_EXPORT_NO_SESSION')) {
                define('CRM_PDF_EXPORT_NO_SESSION', true);
            }
            require_once __DIR__ . '/../documents/pdf_export.php';
            $binary = generateDocumentPdfBinary('order', $orderId);
            if ($binary === '') {
                $error = 'PDF-Engine lieferte keine Daten.';
                return null;
            }
            return $binary;
        } catch (Throwable $e) {
            $error = $e->getMessage();
            error_log('Webshop Auftrags-PDF: ' . $error);
            return null;
        }
    }

    private static function generateInvoicePdf(int $invoiceId, ?string &$error = null): ?string
    {
        try {
            if (!defined('CRM_PDF_EXPORT_NO_SESSION')) {
                define('CRM_PDF_EXPORT_NO_SESSION', true);
            }
            require_once __DIR__ . '/../documents/pdf_export.php';
            $binary = generateDocumentPdfBinary('invoice', $invoiceId);
            if ($binary === '') {
                $error = 'PDF-Engine lieferte keine Rechnungsdaten.';
                return null;
            }
            return $binary;
        } catch (Throwable $e) {
            $error = $e->getMessage();
            error_log('Webshop Rechnungs-PDF: ' . $error);
            return null;
        }
    }

    /** @param array<string,mixed> $order */
    private static function formatTotal(array $order): string
    {
        return number_format((float) ($order['total_amount'] ?? 0), 2, ',', '.');
    }

    private static function notifyAdmin(
        int $orderId,
        int $customerId,
        string $orderNo,
        string $total,
        bool $paymentOnly,
        ?string $pdfBinary
    ): void {
        if (!self::adminEmailsEnabled()) {
            return;
        }
        $to = self::adminEmail();
        if ($to === '') {
            return;
        }

        $customer = db()->fetchOne(
            'SELECT company_name, first_name, last_name, email FROM customers WHERE id = ?',
            [$customerId]
        );
        $company = Settings::getCompanyData();
        $custLabel = $customer
            ? trim(($customer['company_name'] ?? '') ?: ($customer['first_name'] . ' ' . $customer['last_name']))
            : 'Kunde #' . $customerId;

        $body = $paymentOnly
            ? "Webshop: Zahlung eingegangen für Auftrag " . $orderNo . ".\n"
            : "Neue Webshop-Bestellung\n\n";
        if (!$paymentOnly) {
            $body .= "Auftrag: " . $orderNo . "\n";
            $body .= "Kunde: " . $custLabel . "\n";
            if ($customer && !empty($customer['email'])) {
                $body .= "E-Mail: " . $customer['email'] . "\n";
            }
            $body .= "Summe: " . $total . " EUR\n";
        }

        $subject = $paymentOnly ? 'Webshop-Zahlung ' . $orderNo : 'Neue Webshop-Bestellung ' . $orderNo;

        if ($pdfBinary !== null && $pdfBinary !== '' && !$paymentOnly) {
            poolshop_send_order_pdf_email($to, $subject, $body, $company, $orderNo, $pdfBinary);
            return;
        }

        poolshop_send_plain_email($to, $subject, $body, $company);
    }

    /** @param array<string,mixed> $customer */
    private static function customerDisplayName(array $customer): string
    {
        $company = trim((string) ($customer['company_name'] ?? ''));
        if ($company !== '') {
            return $company;
        }
        return trim(($customer['first_name'] ?? '') . ' ' . ($customer['last_name'] ?? '')) ?: 'Kunde';
    }
}
