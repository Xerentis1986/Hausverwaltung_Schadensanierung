<?php
declare(strict_types=1);

require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../offers/offer.class.php';
require_once __DIR__ . '/../orders/order.class.php';
require_once __DIR__ . '/../invoices/invoice.class.php';
require_once __DIR__ . '/../customers/customer.class.php';
require_once __DIR__ . '/../settings/settings.class.php';
require_once __DIR__ . '/pool_shop_quote_mailer.php';

/**
 * Nach erfolgreicher Mollie-Anzahlung: Angebot bestätigen, Auftrag + Anzahlungsrechnung, Versand.
 */
class PoolShopMollieFulfillment
{
    /**
     * Rechtlicher Hinweis auf dem Auftrag (Österreich).
     * Grundlagen: Vertragsannahme § 864 ff. ABGB, Anzahlung § 1070 ABGB, Fernabsatz FAGG.
     */
    public static function buildOrderCommissionNotice(array $ctx): string
    {
        $paidAt = (string) ($ctx['paid_at_formatted'] ?? date('d.m.Y H:i'));
        $offerNo = (string) ($ctx['offer_number'] ?? '');
        $orderNo = (string) ($ctx['order_number'] ?? '');
        $mollieId = (string) ($ctx['mollie_payment_id'] ?? '');
        $amount = number_format((float) ($ctx['deposit_amount'] ?? 0), 2, ',', '.');

        $lines = [
            'AUFTRAGSBESTÄTIGUNG — ONLINE-POOL-KONFIGURATOR',
            '',
            'Mit der eigenständigen Konfiguration im Online-Pool-Konfigurator und der Bezahlung der Anzahlung am '
            . $paidAt . ' in Höhe von EUR ' . $amount
            . ($mollieId !== '' ? ' (Online-Zahlung, Mollie-Referenz ' . $mollieId . ')' : ' (Online-Zahlung)')
            . ' erteilt der Kunde den verbindlichen Auftrag über die in diesem Auftrag aufgeführten Leistungen zu den ausgewiesenen Gesamtpreisen.',
            '',
            'Die vom Kunden eingegebenen Konfigurationsdaten sowie die Positionen des Angebots'
            . ($offerNo !== '' ? ' ' . $offerNo : '')
            . ($orderNo !== '' ? ' / Auftrag ' . $orderNo : '')
            . ' gelten als vereinbarte Leistungsbeschreibung. Die Annahme des Angebots erfolgt durch konkludente Willenserklärung gem. § 864 ff. ABGB.',
            '',
            'Die geleistete Anzahlung stellt gem. § 1070 ABGB einen Teil der vereinbarten Vergütung dar; der Restbetrag wird gemäß den vereinbarten Zahlungsbedingungen fällig.',
            '',
            'Verbraucherhinweis (FAGG): Handelt es sich um ein Fernabsatzgeschäft, gelten die gesetzlichen Informations- und Widerrufsrechte nach dem Fern- und Auswärtsgeschäfte-Gesetz. Bei auf Kundenspezifikation angefertigten Waren (z. B. individuell konfigurierter Pool) kann das Widerrufsrecht gem. § 18 Abs. 1 Z 1 FAGG ausgeschlossen sein, sofern die gesetzlichen Voraussetzungen erfüllt sind.',
        ];

        return implode("\n", $lines);
    }

    /** @param array<string,mixed> $paymentRow */
    public static function processPaidPayment(array $paymentRow): array
    {
        $paymentId = (int) ($paymentRow['id'] ?? 0);
        if ($paymentId <= 0) {
            return ['success' => false, 'message' => 'Ungültige Zahlungszeile.'];
        }

        $fresh = db()->fetchOne('SELECT * FROM pool_shop_mollie_payments WHERE id = ?', [$paymentId]);
        if (!$fresh) {
            return ['success' => false, 'message' => 'Zahlung nicht gefunden.'];
        }
        if (($fresh['status'] ?? '') !== 'paid') {
            return ['success' => false, 'message' => 'Zahlung ist nicht bezahlt.'];
        }
        if (!empty($fresh['fulfillment_at'])) {
            if (empty($fresh['documents_email_sent'])) {
                return self::retryDocumentsEmail($fresh);
            }
            return [
                'success' => true,
                'skipped' => true,
                'order_id' => (int) ($fresh['order_id'] ?? 0),
                'invoice_id' => (int) ($fresh['invoice_id'] ?? 0),
            ];
        }

        $offerId = (int) ($fresh['offer_id'] ?? 0);
        $customerId = (int) ($fresh['customer_id'] ?? 0);
        $depositAmount = (float) ($fresh['amount'] ?? 0);
        $molliePaymentId = (string) ($fresh['mollie_payment_id'] ?? '');
        $paidAtRaw = (string) ($fresh['paid_at'] ?? date('Y-m-d H:i:s'));
        $paidAtFormatted = date('d.m.Y H:i', strtotime($paidAtRaw) ?: time());

        try {
            if ($offerId <= 0) {
                throw new RuntimeException('Angebot-ID fehlt in der Zahlungszeile.');
            }

            $offer = Offer::getById($offerId);
            if (!$offer) {
                throw new RuntimeException('Angebot #' . $offerId . ' nicht gefunden.');
            }

            $customer = $customerId > 0 ? Customer::getById($customerId) : null;
            if (!$customer) {
                throw new RuntimeException('Kunde nicht gefunden.');
            }

            $offerNo = (string) ($offer['offer_number'] ?? (string) $offerId);
            $acceptNote = 'Angebot vom ' . $paidAtFormatted
                . ' durch Online-Anzahlung im Pool-Konfigurator angenommen (verbindliche Auftragserteilung).';

            db()->update('offers', [
                'status' => 'accepted',
                'notes' => trim($acceptNote . "\n\n" . preg_replace(
                    '/Unverbindliches Angebot[^\n]*\n?/u',
                    '',
                    (string) ($offer['notes'] ?? '')
                )),
            ], 'id = ?', [$offerId]);

            $orderId = (int) ($fresh['order_id'] ?? 0);
            if ($orderId <= 0) {
                $existingOrder = db()->fetchOne('SELECT id FROM orders WHERE offer_id = ? ORDER BY id DESC LIMIT 1', [$offerId]);
                if ($existingOrder) {
                    $orderId = (int) $existingOrder['id'];
                } else {
                    $orderRes = Order::createFromOffer($offerId, null);
                    if (empty($orderRes['success'])) {
                        throw new RuntimeException((string) ($orderRes['message'] ?? 'Auftrag konnte nicht erstellt werden.'));
                    }
                    $orderId = (int) ($orderRes['order_id'] ?? 0);
                }
            }

            if ($orderId <= 0) {
                throw new RuntimeException('Auftrag konnte nicht ermittelt werden.');
            }

            $order = db()->fetchOne('SELECT * FROM orders WHERE id = ?', [$orderId]);
            if (!$order) {
                throw new RuntimeException('Auftrag #' . $orderId . ' nicht gefunden.');
            }

            $orderNo = (string) ($order['order_number'] ?? (string) $orderId);
            $commissionNotice = self::buildOrderCommissionNotice([
                'paid_at_formatted' => $paidAtFormatted,
                'offer_number' => $offerNo,
                'order_number' => $orderNo,
                'mollie_payment_id' => $molliePaymentId,
                'deposit_amount' => $depositAmount,
            ]);

            db()->update('orders', [
                'status' => 'confirmed',
                'notes' => $commissionNotice,
            ], 'id = ?', [$orderId]);

            $invoiceId = (int) ($fresh['invoice_id'] ?? 0);
            if ($invoiceId <= 0) {
                $existingInv = db()->fetchOne(
                    "SELECT id FROM invoices WHERE order_id = ? AND invoice_type = 'down_payment' AND status != 'cancelled' ORDER BY id DESC LIMIT 1",
                    [$orderId]
                );
                if ($existingInv) {
                    $invoiceId = (int) $existingInv['id'];
                } else {
                    if ($depositAmount <= 0) {
                        throw new RuntimeException('Anzahlungsbetrag ist ungültig.');
                    }
                    $invRes = Invoice::createFromOrder($orderId, 'down_payment', $depositAmount);
                    if (empty($invRes['success'])) {
                        throw new RuntimeException((string) ($invRes['message'] ?? 'Anzahlungsrechnung konnte nicht erstellt werden.'));
                    }
                    $invoiceId = (int) ($invRes['invoice_id'] ?? 0);
                }
            }

            if ($invoiceId <= 0) {
                throw new RuntimeException('Anzahlungsrechnung konnte nicht ermittelt werden.');
            }

            $invoice = Invoice::getById($invoiceId);
            if (!$invoice) {
                throw new RuntimeException('Anzahlungsrechnung #' . $invoiceId . ' nicht gefunden.');
            }

            $invoiceNote = 'Anzahlung gemäß Online-Bestellung im Pool-Konfigurator. '
                . 'Zahlungseingang am ' . $paidAtFormatted . ' über Mollie'
                . ($molliePaymentId !== '' ? ' (Ref. ' . $molliePaymentId . ').' : '.');

            db()->update('invoices', ['notes' => $invoiceNote], 'id = ?', [$invoiceId]);

            $paidOnInvoice = (float) ($invoice['paid_amount'] ?? 0);
            if ($paidOnInvoice + 0.009 < $depositAmount) {
                $payRes = Invoice::addPayment(
                    $invoiceId,
                    $depositAmount - $paidOnInvoice,
                    date('Y-m-d', strtotime($paidAtRaw) ?: time()),
                    'credit_card',
                    'Mollie ' . $molliePaymentId
                );
                if (empty($payRes['success'])) {
                    throw new RuntimeException((string) ($payRes['message'] ?? 'Zahlung auf Rechnung konnte nicht gebucht werden.'));
                }
            }

            $emailResult = self::sendDocumentsToCustomer($customer, $offerId, $orderId, $invoiceId, $offerNo, $orderNo);

            db()->update('pool_shop_mollie_payments', [
                'order_id' => $orderId,
                'invoice_id' => $invoiceId,
                'fulfillment_at' => date('Y-m-d H:i:s'),
                'fulfillment_error' => !empty($emailResult['sent']) ? null : ($emailResult['message'] ?? null),
                'documents_email_sent' => !empty($emailResult['sent']) ? 1 : 0,
            ], 'id = ?', [$paymentId]);

            if (db()->tableExists('customer_communications')) {
                if (!class_exists('CrmSuite', false)) {
                    require_once __DIR__ . '/../crm_suite/crm_suite.class.php';
                }
                if (class_exists('CrmSuite')) {
                    CrmSuite::logCommunication($customerId, [
                        'offer_id' => $offerId,
                        'order_id' => $orderId,
                        'channel' => 'email',
                        'direction' => 'out',
                        'subject' => 'Auftrag & Anzahlungsrechnung (Pool-Konfigurator)',
                        'body' => 'Automatischer Versand nach Mollie-Anzahlung: Angebot ' . $offerNo
                            . ', Auftrag ' . $orderNo
                            . ', Anzahlungsrechnung'
                            . (!empty($emailResult['sent']) ? ' — E-Mail versendet.' : ' — E-Mail fehlgeschlagen: ' . ($emailResult['message'] ?? '')),
                    ], null);
                }
            }

            return [
                'success' => true,
                'offer_id' => $offerId,
                'order_id' => $orderId,
                'invoice_id' => $invoiceId,
                'email_sent' => !empty($emailResult['sent']),
                'email_error' => $emailResult['message'] ?? null,
            ];
        } catch (Throwable $e) {
            error_log('PoolShop Mollie Fulfillment #' . $paymentId . ': ' . $e->getMessage());
            if (db()->tableExists('pool_shop_mollie_payments')) {
                db()->update('pool_shop_mollie_payments', [
                    'fulfillment_error' => mb_substr($e->getMessage(), 0, 2000),
                ], 'id = ?', [$paymentId]);
            }
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /** @param array<string,mixed> $customer */
    private static function sendDocumentsToCustomer(
        array $customer,
        int $offerId,
        int $orderId,
        int $invoiceId,
        string $offerNo,
        string $orderNo
    ): array {
        $toEmail = trim((string) ($customer['email'] ?? ''));
        if ($toEmail === '' || !filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
            return ['sent' => false, 'message' => 'Keine gültige Kunden-E-Mail.'];
        }

        if (!defined('CRM_PDF_EXPORT_NO_SESSION')) {
            define('CRM_PDF_EXPORT_NO_SESSION', true);
        }
        require_once __DIR__ . '/../documents/pdf_export.php';
        require_once __DIR__ . '/../../includes/document_pdf_filename.php';

        $attachments = [];
        $defs = [
            ['type' => 'offer', 'id' => $offerId],
            ['type' => 'order', 'id' => $orderId],
            ['type' => 'invoice', 'id' => $invoiceId],
        ];

        foreach ($defs as $def) {
            try {
                $bin = generateDocumentPdfBinary($def['type'], $def['id']);
                if ($bin !== '') {
                    $attachments[] = [
                        'filename' => document_pdf_filename_for($def['type'], (int) $def['id']),
                        'binary' => $bin,
                    ];
                }
            } catch (Throwable $e) {
                error_log('PoolShop Fulfillment PDF ' . $def['type'] . ': ' . $e->getMessage());
            }
        }

        if ($attachments === []) {
            return ['sent' => false, 'message' => 'Keine PDF-Dokumente erzeugt.'];
        }

        return poolshop_send_document_bundle_email(
            $toEmail,
            [
                'first_name' => $customer['first_name'] ?? '',
                'last_name' => $customer['last_name'] ?? '',
            ],
            Settings::getCompanyData(),
            $attachments,
            'Ihr Auftrag und Ihre Anzahlungsrechnung — Pool-Konfigurator',
            self::buildEmailBody($customer, $offerNo, $orderNo)
        );
    }

    /** @param array<string,mixed> $customer */
    private static function buildEmailBody(array $customer, string $offerNo, string $orderNo): string
    {
        $fn = trim((string) ($customer['first_name'] ?? ''));
        $ln = trim((string) ($customer['last_name'] ?? ''));
        $name = trim($fn . ' ' . $ln);
        $greeting = $name !== '' ? ('Guten Tag ' . $name . ',') : 'Guten Tag,';

        $body = $greeting . "\n\n";
        $body .= "vielen Dank für Ihre Online-Anzahlung im Pool-Konfigurator.\n\n";
        $body .= "Ihr Auftrag gilt als erteilt. Im Anhang finden Sie:\n";
        $body .= "- Ihr Angebot" . ($offerNo !== '' ? ' (' . $offerNo . ')' : '') . "\n";
        $body .= "- Ihre Auftragsbestätigung" . ($orderNo !== '' ? ' (' . $orderNo . ')' : '') . "\n";
        $body .= "- Ihre Anzahlungsrechnung\n\n";
        $body .= "Bei Rückfragen stehen wir Ihnen gerne zur Verfügung.\n\n";
        $body .= "Freundliche Grüße\n";

        return $body;
    }

    /** @param array<string,mixed> $paymentRow */
    private static function retryDocumentsEmail(array $paymentRow): array
    {
        $paymentId = (int) ($paymentRow['id'] ?? 0);
        $customerId = (int) ($paymentRow['customer_id'] ?? 0);
        $offerId = (int) ($paymentRow['offer_id'] ?? 0);
        $orderId = (int) ($paymentRow['order_id'] ?? 0);
        $invoiceId = (int) ($paymentRow['invoice_id'] ?? 0);

        if ($customerId <= 0 || $offerId <= 0 || $orderId <= 0 || $invoiceId <= 0) {
            return ['success' => false, 'message' => 'Fulfillment unvollständig — erneuter Gesamtversuch nötig.'];
        }

        $customer = Customer::getById($customerId);
        $offer = Offer::getById($offerId);
        $order = db()->fetchOne('SELECT order_number FROM orders WHERE id = ?', [$orderId]);
        if (!$customer || !$offer || !$order) {
            return ['success' => false, 'message' => 'Daten für E-Mail-Versand nicht gefunden.'];
        }

        $emailResult = self::sendDocumentsToCustomer(
            $customer,
            $offerId,
            $orderId,
            $invoiceId,
            (string) ($offer['offer_number'] ?? ''),
            (string) ($order['order_number'] ?? '')
        );

        db()->update('pool_shop_mollie_payments', [
            'documents_email_sent' => !empty($emailResult['sent']) ? 1 : 0,
            'fulfillment_error' => !empty($emailResult['sent']) ? null : ($emailResult['message'] ?? null),
        ], 'id = ?', [$paymentId]);

        return [
            'success' => !empty($emailResult['sent']),
            'email_sent' => !empty($emailResult['sent']),
            'email_error' => $emailResult['message'] ?? null,
            'retried' => true,
        ];
    }
}
