<?php
declare(strict_types=1);

require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../invoices/invoice.class.php';
require_once __DIR__ . '/../orders/order.class.php';

/**
 * Nach erfolgreicher Mollie-Webshop-Zahlung: Rechnung erstellen und Zahlung buchen.
 */
class ShopMollieFulfillment
{
    /** @param array<string,mixed> $paymentRow */
    public static function processPaidPayment(array $paymentRow): array
    {
        $paymentId = (int) ($paymentRow['id'] ?? 0);
        if ($paymentId <= 0 || !function_exists('db')) {
            return ['success' => false, 'message' => 'Ungültige Zahlungszeile.'];
        }

        if (!db()->tableExists('shop_mollie_payments')) {
            return ['success' => false, 'message' => 'Webshop-Zahlungstabelle fehlt.'];
        }

        $fresh = db()->fetchOne('SELECT * FROM shop_mollie_payments WHERE id = ?', [$paymentId]);
        if (!$fresh) {
            return ['success' => false, 'message' => 'Zahlung nicht gefunden.'];
        }
        if (($fresh['status'] ?? '') !== 'paid') {
            return ['success' => false, 'message' => 'Zahlung ist nicht bezahlt.'];
        }

        $fulfillmentAt = $fresh['fulfillment_at'] ?? null;
        $storedInvoiceId = (int) ($fresh['invoice_id'] ?? 0);
        if ($fulfillmentAt && $storedInvoiceId > 0) {
            return [
                'success' => true,
                'skipped' => true,
                'invoice_id' => $storedInvoiceId,
                'order_id' => (int) ($fresh['order_id'] ?? 0),
            ];
        }

        $orderId = (int) ($fresh['order_id'] ?? 0);
        $amount = (float) ($fresh['amount'] ?? 0);
        $paymentMode = (string) ($fresh['payment_mode'] ?? 'full');
        $molliePaymentId = (string) ($fresh['mollie_payment_id'] ?? '');
        $paidAtRaw = (string) ($fresh['paid_at'] ?? date('Y-m-d H:i:s'));
        $paidAtFormatted = date('d.m.Y H:i', strtotime($paidAtRaw) ?: time());
        $paymentDate = date('Y-m-d', strtotime($paidAtRaw) ?: time());

        if ($orderId <= 0) {
            return ['success' => false, 'message' => 'Auftrag-ID fehlt in der Zahlungszeile.'];
        }
        if ($amount <= 0) {
            return ['success' => false, 'message' => 'Zahlbetrag ist ungültig.'];
        }

        try {
            $order = db()->fetchOne('SELECT * FROM orders WHERE id = ?', [$orderId]);
            if (!$order) {
                throw new RuntimeException('Auftrag #' . $orderId . ' nicht gefunden.');
            }

            $orderTotal = (float) ($fresh['order_total_gross'] ?? 0);
            if ($orderTotal <= 0) {
                $orderTotal = (float) ($order['total_amount'] ?? 0);
            }

            $isFullPayment = $paymentMode === 'full' || abs($amount - $orderTotal) < 0.02;
            $invoiceType = $isFullPayment ? 'standard' : 'down_payment';

            $invoiceId = $storedInvoiceId;
            if ($invoiceId <= 0) {
                $invoiceId = self::findExistingInvoiceId($orderId, $invoiceType, $amount);
            }

            if ($invoiceId <= 0) {
                if ($invoiceType === 'standard') {
                    $invRes = Invoice::createFromOrder($orderId, 'standard');
                } else {
                    $invRes = Invoice::createFromOrder($orderId, 'down_payment', $amount);
                }
                if (empty($invRes['success'])) {
                    throw new RuntimeException((string) ($invRes['message'] ?? 'Rechnung konnte nicht erstellt werden.'));
                }
                $invoiceId = (int) ($invRes['invoice_id'] ?? 0);
            }

            if ($invoiceId <= 0) {
                throw new RuntimeException('Rechnung konnte nicht ermittelt werden.');
            }

            $invoice = Invoice::getById($invoiceId);
            if (!$invoice) {
                throw new RuntimeException('Rechnung #' . $invoiceId . ' nicht gefunden.');
            }

            $orderNo = (string) ($order['order_number'] ?? (string) $orderId);
            $invoiceNote = 'Webshop-Bestellung – Online-Zahlung am ' . $paidAtFormatted . ' über Mollie'
                . ($molliePaymentId !== '' ? ' (Ref. ' . $molliePaymentId . ').' : '.')
                . ' Auftrag ' . $orderNo . '.';

            db()->update('invoices', ['notes' => $invoiceNote], 'id = ?', [$invoiceId]);

            $paidOnInvoice = (float) ($invoice['paid_amount'] ?? 0);
            $openAmount = max(0, (float) ($invoice['total_amount'] ?? 0) - $paidOnInvoice);
            $bookAmount = min($amount, $openAmount > 0 ? $openAmount : $amount);

            if ($bookAmount > 0.009 && $paidOnInvoice + 0.009 < (float) ($invoice['total_amount'] ?? 0)) {
                $payRes = Invoice::addPayment(
                    $invoiceId,
                    $bookAmount,
                    $paymentDate,
                    'credit_card',
                    'Mollie ' . $molliePaymentId
                );
                if (empty($payRes['success'])) {
                    throw new RuntimeException((string) ($payRes['message'] ?? 'Zahlung auf Rechnung konnte nicht gebucht werden.'));
                }
            }

            self::persistFulfillment($paymentId, $invoiceId, null);

            return [
                'success' => true,
                'invoice_id' => $invoiceId,
                'order_id' => $orderId,
                'invoice_type' => $invoiceType,
            ];
        } catch (Throwable $e) {
            $message = $e->getMessage();
            error_log('Webshop Mollie Fulfillment: ' . $message);
            self::persistFulfillment($paymentId, $storedInvoiceId > 0 ? $storedInvoiceId : null, $message);
            return ['success' => false, 'message' => $message];
        }
    }

    private static function findExistingInvoiceId(int $orderId, string $invoiceType, float $amount): int
    {
        if ($invoiceType === 'standard') {
            $row = db()->fetchOne(
                "SELECT id FROM invoices WHERE order_id = ? AND invoice_type = 'standard' AND status != 'cancelled' ORDER BY id DESC LIMIT 1",
                [$orderId]
            );
            return $row ? (int) $row['id'] : 0;
        }

        $row = db()->fetchOne(
            "SELECT id FROM invoices
             WHERE order_id = ?
               AND invoice_type = 'down_payment'
               AND status != 'cancelled'
               AND ABS(total_amount - ?) < 0.02
             ORDER BY id DESC LIMIT 1",
            [$orderId, $amount]
        );
        if ($row) {
            return (int) $row['id'];
        }

        $row = db()->fetchOne(
            "SELECT id FROM invoices WHERE order_id = ? AND invoice_type = 'down_payment' AND status != 'cancelled' ORDER BY id DESC LIMIT 1",
            [$orderId]
        );
        return $row ? (int) $row['id'] : 0;
    }

    private static function persistFulfillment(int $paymentId, ?int $invoiceId, ?string $error): void
    {
        $update = ['updated_at' => date('Y-m-d H:i:s')];
        if (db()->columnExists('shop_mollie_payments', 'invoice_id') && $invoiceId !== null && $invoiceId > 0) {
            $update['invoice_id'] = $invoiceId;
        }
        if (db()->columnExists('shop_mollie_payments', 'fulfillment_error')) {
            $update['fulfillment_error'] = $error;
        }
        if ($error === null && db()->columnExists('shop_mollie_payments', 'fulfillment_at')) {
            $update['fulfillment_at'] = date('Y-m-d H:i:s');
        }
        db()->update('shop_mollie_payments', $update, 'id = ?', [$paymentId]);
    }
}
