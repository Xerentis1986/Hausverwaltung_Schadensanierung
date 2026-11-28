<?php
declare(strict_types=1);

require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../settings/settings.class.php';
require_once __DIR__ . '/../pool_shop/mollie.class.php';

/**
 * Mollie-Zahlungen für den klassischen Webshop (Bestellungen).
 * Nutzt denselben API-Key wie der Produktkonfigurator.
 */
class ShopMollie
{
    /** @return array<string,mixed> */
    public static function getSettings(): array
    {
        $pool = PoolShopMollie::getSettings();
        $mode = (string) Settings::get('webshop_mollie_mode', 'full');
        if (!in_array($mode, ['full', 'percent', 'fixed'], true)) {
            $mode = 'full';
        }
        return [
            'enabled' => (int) Settings::get('webshop_mollie_enabled', 0) === 1,
            'api_key' => $pool['api_key'],
            'mode' => $mode,
            'percent' => max(1, min(100, (float) Settings::get('webshop_mollie_percent', 100))),
            'fixed' => max(1, (float) Settings::get('webshop_mollie_fixed', 500)),
            'max' => max(1, min(100000, (float) Settings::get('webshop_mollie_max', 10000))),
            'description' => trim((string) Settings::get('webshop_mollie_description', 'Webshop-Bestellung'))
                ?: 'Webshop-Bestellung',
        ];
    }

    /** @param array<string,mixed> $data */
    public static function saveSettings(array $data): void
    {
        Settings::set('webshop_mollie_enabled', !empty($data['webshop_mollie_enabled']) ? '1' : '0');
        $mode = (string) ($data['webshop_mollie_mode'] ?? 'full');
        Settings::set('webshop_mollie_mode', in_array($mode, ['full', 'percent', 'fixed'], true) ? $mode : 'full');
        Settings::set('webshop_mollie_percent', (string) max(1, min(100, (float) ($data['webshop_mollie_percent'] ?? 100))));
        Settings::set('webshop_mollie_fixed', (string) max(1, (float) ($data['webshop_mollie_fixed'] ?? 500)));
        Settings::set('webshop_mollie_max', (string) max(1, min(100000, (float) ($data['webshop_mollie_max'] ?? 10000))));
        Settings::set('webshop_mollie_description', trim((string) ($data['webshop_mollie_description'] ?? '')));
        Settings::set('webshop_order_email_customer', !empty($data['webshop_order_email_customer']) ? '1' : '0');
        Settings::set('webshop_order_email_pdf', !empty($data['webshop_order_email_pdf']) ? '1' : '0');
        Settings::set('webshop_order_email_admin', !empty($data['webshop_order_email_admin']) ? '1' : '0');
        Settings::set('webshop_order_admin_email', trim((string) ($data['webshop_order_admin_email'] ?? '')));
        Settings::set('webshop_b2b_register_email_admin', !empty($data['webshop_b2b_register_email_admin']) ? '1' : '0');
        Settings::set('product_configurator_enabled', !empty($data['product_configurator_enabled']) ? '1' : '0');
    }

    public static function isConfiguratorEnabled(): bool
    {
        return (int) Settings::get('product_configurator_enabled', '0') === 1;
    }

    public static function configuratorPublicUrl(): string
    {
        return rtrim(PoolShopMollie::crmBaseUrl(), '/') . '/poolshop/';
    }

    /** @return array<string,mixed> */
    public static function getPublicConfig(): array
    {
        $s = self::getSettings();
        $poolConfigured = PoolShopMollie::isConfigured();
        return [
            'enabled' => $s['enabled'] && $poolConfigured && self::tableReady(),
            'mode' => $s['mode'],
            'percent' => $s['percent'],
            'fixed' => $s['fixed'],
            'max' => $s['max'],
            'label' => $s['description'],
        ];
    }

    public static function tableReady(): bool
    {
        return function_exists('db') && db()->tableExists('shop_mollie_payments');
    }

    public static function isActive(): bool
    {
        $s = self::getSettings();
        return $s['enabled'] && PoolShopMollie::isConfigured() && self::tableReady();
    }

    public static function calculatePaymentAmount(float $totalGross): float
    {
        $s = self::getSettings();
        $max = (float) $s['max'];
        if ($s['mode'] === 'fixed') {
            $amount = (float) $s['fixed'];
        } elseif ($s['mode'] === 'percent') {
            $amount = $totalGross * ((float) $s['percent'] / 100);
        } else {
            $amount = $totalGross;
        }
        return round(min($max, max(0.01, $amount)), 2);
    }

    /** @return array{success:bool,checkout_url?:string,payment_id?:int,amount?:float,message?:string} */
    public static function createPaymentForOrder(int $orderId, int $customerId, float $totalGross): array
    {
        if (!self::isActive()) {
            return ['success' => false, 'message' => 'Online-Zahlung ist nicht aktiviert.'];
        }

        $amount = self::calculatePaymentAmount($totalGross);
        $s = self::getSettings();
        if ($amount > (float) $s['max']) {
            return [
                'success' => false,
                'message' => 'Zahlbetrag überschreitet das konfigurierte Maximum (' . number_format((float) $s['max'], 2, ',', '.') . ' EUR).',
            ];
        }

        require_once __DIR__ . '/../orders/order.class.php';
        $order = db()->fetchOne('SELECT order_number FROM orders WHERE id = ?', [$orderId]);
        $orderNo = (string) ($order['order_number'] ?? (string) $orderId);

        $redirectUrl = PoolShopMollie::poolshopAssetUrl('payment-return.html?order_id=' . $orderId);
        $webhookUrl = PoolShopMollie::crmBaseUrl() . '/api/shop/mollie_webhook.php';
        $description = $s['description'] . ' – Auftrag ' . $orderNo;

        $payload = [
            'amount' => ['currency' => 'EUR', 'value' => PoolShopMollie::formatAmount($amount)],
            'description' => mb_substr($description, 0, 255),
            'redirectUrl' => $redirectUrl,
            'webhookUrl' => $webhookUrl,
            'metadata' => [
                'order_id' => (string) $orderId,
                'customer_id' => (string) $customerId,
                'source' => 'webshop',
            ],
        ];

        $created = PoolShopMollie::requestApi('POST', '/payments', $payload);
        if (empty($created['id'])) {
            $detail = (string) ($created['detail'] ?? $created['title'] ?? 'Mollie-Zahlung konnte nicht erstellt werden.');
            return ['success' => false, 'message' => $detail];
        }

        $checkoutUrl = (string) ($created['_links']['checkout']['href'] ?? '');
        $paymentId = (int) db()->insert('shop_mollie_payments', [
            'order_id' => $orderId,
            'customer_id' => $customerId,
            'mollie_payment_id' => (string) $created['id'],
            'amount' => $amount,
            'currency' => 'EUR',
            'payment_mode' => $s['mode'],
            'order_total_gross' => round($totalGross, 2),
            'status' => (string) ($created['status'] ?? 'open'),
            'checkout_url' => $checkoutUrl ?: null,
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        return [
            'success' => true,
            'payment_id' => $paymentId,
            'mollie_payment_id' => (string) $created['id'],
            'checkout_url' => $checkoutUrl,
            'amount' => $amount,
        ];
    }

    /** @return array<string,mixed>|null */
    public static function syncPaymentFromMollie(string $molliePaymentId): ?array
    {
        if ($molliePaymentId === '' || !self::tableReady()) {
            return null;
        }

        $remote = PoolShopMollie::requestApi('GET', '/payments/' . rawurlencode($molliePaymentId));
        if (empty($remote['id'])) {
            return null;
        }

        $row = db()->fetchOne('SELECT * FROM shop_mollie_payments WHERE mollie_payment_id = ?', [$molliePaymentId]);
        if (!$row) {
            return null;
        }

        $status = (string) ($remote['status'] ?? 'open');
        $paidAt = null;
        if ($status === 'paid' && !empty($remote['paidAt'])) {
            $paidAt = date('Y-m-d H:i:s', strtotime((string) $remote['paidAt']));
        }
        $wasPaid = ($row['status'] ?? '') === 'paid';

        db()->update('shop_mollie_payments', [
            'status' => $status,
            'paid_at' => $paidAt,
            'webhook_payload' => json_encode($remote, JSON_UNESCAPED_UNICODE),
            'updated_at' => date('Y-m-d H:i:s'),
        ], 'id = ?', [(int) $row['id']]);

        if ($status === 'paid' && !$wasPaid) {
            require_once __DIR__ . '/shop_mollie_fulfillment.class.php';
            $fulfillment = ShopMollieFulfillment::processPaidPayment(array_merge($row, ['status' => $status, 'paid_at' => $paidAt]));
            if (empty($fulfillment['success']) && empty($fulfillment['skipped'])) {
                error_log('Webshop Mollie Fulfillment fehlgeschlagen: ' . ($fulfillment['message'] ?? 'Unbekannt'));
            }
            self::onPaymentPaid(
                array_merge($row, ['status' => $status, 'paid_at' => $paidAt]),
                $remote,
                (int) ($fulfillment['invoice_id'] ?? 0)
            );
        }

        return db()->fetchOne('SELECT * FROM shop_mollie_payments WHERE id = ?', [(int) $row['id']]) ?: null;
    }

    /** @param array<string,mixed> $row */
    private static function onPaymentPaid(array $row, array $remote, int $invoiceId = 0): void
    {
        $orderId = (int) ($row['order_id'] ?? 0);
        $customerId = (int) ($row['customer_id'] ?? 0);
        $amount = (float) ($row['amount'] ?? 0);
        $note = sprintf(
            'Mollie-Webshop-Zahlung eingegangen: %.2f EUR (Payment %s)',
            $amount,
            (string) ($row['mollie_payment_id'] ?? '')
        );

        if ($orderId > 0) {
            $order = db()->fetchOne('SELECT internal_notes, status FROM orders WHERE id = ?', [$orderId]);
            if ($order) {
                $internal = trim((string) ($order['internal_notes'] ?? ''));
                $internal .= ($internal !== '' ? "\n\n" : '') . date('d.m.Y H:i') . ' – ' . $note;
                if ($invoiceId > 0) {
                    $inv = db()->fetchOne('SELECT invoice_number FROM invoices WHERE id = ?', [$invoiceId]);
                    if ($inv) {
                        $internal .= "\nRechnung automatisch erstellt: " . (string) ($inv['invoice_number'] ?? $invoiceId);
                    }
                }
                $update = ['internal_notes' => $internal];
                if (($order['status'] ?? '') === 'draft') {
                    $update['status'] = 'confirmed';
                }
                db()->update('orders', $update, 'id = ?', [$orderId]);
            }
        }

        if ($customerId > 0 && db()->tableExists('customer_communications')) {
            require_once __DIR__ . '/../crm_suite/crm_suite.class.php';
            CrmSuite::logCommunication($customerId, [
                'order_id' => $orderId ?: null,
                'channel' => 'system',
                'direction' => 'in',
                'subject' => 'Webshop-Zahlung eingegangen',
                'body' => $note,
            ], null);
        }

        require_once __DIR__ . '/shop_order_mailer.php';
        ShopOrderMailer::sendPaymentConfirmation($orderId, $customerId, $amount, $invoiceId > 0 ? $invoiceId : null);
    }

    /** @return array<string,mixed>|null */
    public static function getLatestPaymentForOrder(int $orderId): ?array
    {
        if ($orderId <= 0 || !self::tableReady()) {
            return null;
        }
        return db()->fetchOne(
            'SELECT * FROM shop_mollie_payments WHERE order_id = ? ORDER BY id DESC LIMIT 1',
            [$orderId]
        ) ?: null;
    }

    /** @return array<string,mixed> */
    public static function getPublicPaymentStatus(int $orderId): array
    {
        $row = self::getLatestPaymentForOrder($orderId);
        if (!$row) {
            return ['found' => false];
        }
        if (!in_array($row['status'] ?? '', ['paid', 'failed', 'expired', 'canceled'], true)) {
            self::syncPaymentFromMollie((string) $row['mollie_payment_id']);
            $row = self::getLatestPaymentForOrder($orderId) ?: $row;
        }
        return [
            'found' => true,
            'status' => (string) ($row['status'] ?? 'open'),
            'amount' => (float) ($row['amount'] ?? 0),
            'currency' => (string) ($row['currency'] ?? 'EUR'),
            'paid_at' => $row['paid_at'] ?? null,
            'order_id' => (int) ($row['order_id'] ?? 0),
        ];
    }
}
