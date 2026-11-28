<?php
declare(strict_types=1);

require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../settings/settings.class.php';

/**
 * Mollie-Zahlungen für den Pool-Konfigurator (Anzahlung).
 */
class PoolShopMollie
{
    private const API_BASE = 'https://api.mollie.com/v2';

    /** @return array<string,mixed> */
    public static function getSettings(): array
    {
        return [
            'enabled' => (int) Settings::get('pool_shop_mollie_enabled', 0) === 1,
            'api_key' => trim((string) Settings::get('pool_shop_mollie_api_key', '')),
            'deposit_mode' => in_array(Settings::get('pool_shop_mollie_deposit_mode', 'fixed'), ['percent', 'fixed', 'full'], true)
                ? (string) Settings::get('pool_shop_mollie_deposit_mode', 'fixed') : 'fixed',
            'deposit_percent' => max(1, min(100, (float) Settings::get('pool_shop_mollie_deposit_percent', 30))),
            'deposit_fixed' => max(1, (float) Settings::get('pool_shop_mollie_deposit_fixed', 500)),
            'deposit_max' => max(1, min(100000, (float) Settings::get('pool_shop_mollie_deposit_max', 2500))),
            'description' => trim((string) Settings::get('pool_shop_mollie_description', 'Anzahlung Pool-Konfigurator'))
                ?: 'Anzahlung Pool-Konfigurator',
        ];
    }

    /** @param array<string,mixed> $data */
    public static function saveSettings(array $data): void
    {
        Settings::set('pool_shop_mollie_enabled', !empty($data['pool_shop_mollie_enabled']) ? '1' : '0');
        if (array_key_exists('pool_shop_mollie_api_key', $data)) {
            $newKey = trim((string) $data['pool_shop_mollie_api_key']);
            if ($newKey !== '') {
                Settings::set('pool_shop_mollie_api_key', $newKey);
            }
        }
        $mode = (string) ($data['pool_shop_mollie_deposit_mode'] ?? 'fixed');
        Settings::set('pool_shop_mollie_deposit_mode', in_array($mode, ['percent', 'fixed', 'full'], true) ? $mode : 'fixed');
        Settings::set('pool_shop_mollie_deposit_percent', (string) max(1, min(100, (float) ($data['pool_shop_mollie_deposit_percent'] ?? 30))));
        Settings::set('pool_shop_mollie_deposit_fixed', (string) max(1, (float) ($data['pool_shop_mollie_deposit_fixed'] ?? 500)));
        Settings::set('pool_shop_mollie_deposit_max', (string) max(1, min(100000, (float) ($data['pool_shop_mollie_deposit_max'] ?? 2500))));
        Settings::set('pool_shop_mollie_description', trim((string) ($data['pool_shop_mollie_description'] ?? '')));
    }

    /** Öffentliche Infos für den Konfigurator (ohne API-Key). */
    /** @return array<string,mixed> */
    public static function getPublicConfig(): array
    {
        $s = self::getSettings();
        return [
            'enabled' => $s['enabled'] && self::isConfigured(),
            'deposit_mode' => $s['deposit_mode'],
            'deposit_percent' => $s['deposit_percent'],
            'deposit_fixed' => $s['deposit_fixed'],
            'deposit_max' => $s['deposit_max'],
            'label' => $s['description'],
        ];
    }

    public static function getMaxDeposit(): float
    {
        return max(1.0, (float) self::getSettings()['deposit_max']);
    }

    /** Berechnet Anzahlung inkl. Mollie-Obergrenze. */
    public static function previewDeposit(float $totalGross): float
    {
        return self::calculateDeposit($totalGross);
    }

    public static function isConfigured(): bool
    {
        $key = self::getSettings()['api_key'];
        return $key !== '' && (strpos($key, 'live_') === 0 || strpos($key, 'test_') === 0);
    }

    public static function isActive(): bool
    {
        $s = self::getSettings();
        return $s['enabled'] && self::isConfigured();
    }

    /** Für Admin: warum Zahlung im Shop (noch) unsichtbar ist. */
    public static function getActivationStatus(): array
    {
        $s = self::getSettings();
        $reasons = [];
        if (!$s['enabled']) {
            $reasons[] = 'Checkbox „Mollie aktivieren“ ist nicht gesetzt.';
        }
        if ($s['api_key'] === '') {
            $reasons[] = 'Kein API-Key hinterlegt.';
        } elseif (!self::isConfigured()) {
            $reasons[] = 'API-Key muss mit test_ oder live_ beginnen.';
        }
        if (!db()->tableExists('pool_shop_mollie_payments')) {
            $reasons[] = 'Datenbank-Update 2.35.0 fehlt (Tabelle pool_shop_mollie_payments).';
        }
        if (!function_exists('curl_init')) {
            $reasons[] = 'PHP-Erweiterung cURL fehlt auf dem Server.';
        }
        return [
            'active' => self::isActive(),
            'reasons' => $reasons,
            'has_api_key' => $s['api_key'] !== '',
        ];
    }

    public static function formatAmount(float $amount): string
    {
        return number_format(max(0.01, round($amount, 2)), 2, '.', '');
    }

    public static function calculateDeposit(float $totalGross): float
    {
        $s = self::getSettings();
        $max = self::getMaxDeposit();
        if ($s['deposit_mode'] === 'fixed') {
            $amount = (float) $s['deposit_fixed'];
        } elseif ($s['deposit_mode'] === 'full') {
            $amount = $totalGross;
        } else {
            $amount = $totalGross * ((float) $s['deposit_percent'] / 100);
        }
        return round(min($max, max(0.01, $amount)), 2);
    }

    public static function shopBaseUrl(): string
    {
        if (defined('SHOP_BASE_URL') && trim((string) SHOP_BASE_URL) !== '') {
            return rtrim((string) SHOP_BASE_URL, '/');
        }
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $script = $_SERVER['SCRIPT_NAME'] ?? '';
        $root = preg_replace('#/api/shop(?:/.*)?$#', '', dirname($script));
        if ($root === '.' || $root === '') {
            $root = '';
        }
        return rtrim($scheme . '://' . $host . $root, '/');
    }

    /** CRM-Root für Webhooks (API-Host, nicht Poolshop-Subdomain). */
    public static function crmBaseUrl(): string
    {
        if (defined('CRM_PUBLIC_URL') && trim((string) CRM_PUBLIC_URL) !== '') {
            return rtrim((string) CRM_PUBLIC_URL, '/');
        }
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $script = $_SERVER['SCRIPT_NAME'] ?? '';
        $root = preg_replace('#/api/shop(?:/.*)?$#', '', dirname($script));
        if ($root === '.' || $root === '') {
            $root = '';
        }
        return rtrim($scheme . '://' . $host . $root, '/');
    }

    /** Öffentliche URL zu Poolshop-Dateien (payment-return.html …). */
    public static function poolshopAssetUrl(string $file): string
    {
        $base = self::shopBaseUrl();
        $file = ltrim($file, '/');
        if (defined('SHOP_BASE_URL') && trim((string) SHOP_BASE_URL) !== '') {
            return rtrim($base, '/') . '/' . $file;
        }
        return rtrim($base, '/') . '/poolshop/' . $file;
    }

    /** @return array{success:bool,checkout_url?:string,payment_id?:int,mollie_payment_id?:string,amount?:float,message?:string} */
    public static function createPaymentForOffer(int $offerId, int $customerId, float $totalGross): array
    {
        if (!self::isActive()) {
            return ['success' => false, 'message' => 'Mollie ist nicht aktiviert oder konfiguriert.'];
        }
        if (!db()->tableExists('pool_shop_mollie_payments')) {
            return ['success' => false, 'message' => 'Zahlungstabelle fehlt (DB 2.35.0).'];
        }
        $amount = self::calculateDeposit($totalGross);
        if ($amount > self::getMaxDeposit()) {
            return [
                'success' => false,
                'message' => 'Anzahlungsbetrag überschreitet das konfigurierte Maximum (' . self::formatAmount(self::getMaxDeposit()) . ' EUR). Bitte in den Mollie-Einstellungen anpassen.',
            ];
        }

        $s = self::getSettings();
        $redirectUrl = self::poolshopAssetUrl('payment-return.html?offer_id=' . $offerId);
        $webhookUrl = self::crmBaseUrl() . '/api/shop/mollie_webhook.php';

        require_once __DIR__ . '/../offers/offer.class.php';
        $offer = Offer::getById($offerId);
        $offerNo = (string) ($offer['offer_number'] ?? (string) $offerId);
        $description = $s['description'] . ' – Angebot ' . $offerNo;

        $payload = [
            'amount' => ['currency' => 'EUR', 'value' => self::formatAmount($amount)],
            'description' => mb_substr($description, 0, 255),
            'redirectUrl' => $redirectUrl,
            'webhookUrl' => $webhookUrl,
            'metadata' => [
                'offer_id' => (string) $offerId,
                'customer_id' => (string) $customerId,
            ],
        ];

        $created = self::apiRequest('POST', '/payments', $payload);
        if (empty($created['id'])) {
            $detail = (string) ($created['detail'] ?? $created['title'] ?? 'Mollie-Zahlung konnte nicht erstellt werden.');
            if (stripos($detail, 'higher than the maximum') !== false) {
                $detail = 'Betrag ' . self::formatAmount($amount) . ' EUR ist für Ihr Mollie-Konto zu hoch. '
                    . 'In CRM → Pool-Konfigurator → Mollie den Modus „Fester Betrag“ wählen oder „Maximalbetrag online“ senken (z. B. 500–2500 EUR). '
                    . 'Bei Mollie können Sie das Kartenlimit erhöhen lassen.';
            }
            return ['success' => false, 'message' => $detail];
        }

        $checkoutUrl = (string) ($created['_links']['checkout']['href'] ?? '');
        $paymentId = (int) db()->insert('pool_shop_mollie_payments', [
            'offer_id' => $offerId,
            'customer_id' => $customerId,
            'mollie_payment_id' => (string) $created['id'],
            'amount' => $amount,
            'currency' => 'EUR',
            'deposit_mode' => $s['deposit_mode'],
            'deposit_percent' => $s['deposit_mode'] === 'percent' ? $s['deposit_percent'] : null,
            'offer_total_gross' => round($totalGross, 2),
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
        if ($molliePaymentId === '' || !db()->tableExists('pool_shop_mollie_payments')) {
            return null;
        }
        $remote = self::apiRequest('GET', '/payments/' . rawurlencode($molliePaymentId));
        if (empty($remote['id'])) {
            return null;
        }
        $row = db()->fetchOne('SELECT * FROM pool_shop_mollie_payments WHERE mollie_payment_id = ?', [$molliePaymentId]);
        if (!$row) {
            return null;
        }
        $status = (string) ($remote['status'] ?? 'open');
        $paidAt = null;
        if ($status === 'paid' && !empty($remote['paidAt'])) {
            $paidAt = date('Y-m-d H:i:s', strtotime((string) $remote['paidAt']));
        }
        $wasPaid = ($row['status'] ?? '') === 'paid';
        db()->update('pool_shop_mollie_payments', [
            'status' => $status,
            'paid_at' => $paidAt,
            'webhook_payload' => json_encode($remote, JSON_UNESCAPED_UNICODE),
            'updated_at' => date('Y-m-d H:i:s'),
        ], 'id = ?', [(int) $row['id']]);

        if ($status === 'paid' && !$wasPaid) {
            self::onPaymentPaid(array_merge($row, ['status' => $status, 'paid_at' => $paidAt]), $remote);
        } elseif ($status === 'paid' && !empty($row['id'])) {
            self::maybeFulfillPaidPayment((int) $row['id']);
        }

        return db()->fetchOne('SELECT * FROM pool_shop_mollie_payments WHERE id = ?', [(int) $row['id']]) ?: null;
    }

    private static function maybeFulfillPaidPayment(int $paymentRowId): void
    {
        $row = db()->fetchOne('SELECT * FROM pool_shop_mollie_payments WHERE id = ?', [$paymentRowId]);
        if (!$row || ($row['status'] ?? '') !== 'paid') {
            return;
        }
        require_once __DIR__ . '/poolshop_mollie_fulfillment.class.php';
        if (empty($row['fulfillment_at']) || empty($row['documents_email_sent'])) {
            PoolShopMollieFulfillment::processPaidPayment($row);
        }
    }

    /** @param array<string,mixed> $row */
    private static function onPaymentPaid(array $row, array $remote): void
    {
        $offerId = (int) ($row['offer_id'] ?? 0);
        $customerId = (int) ($row['customer_id'] ?? 0);
        $amount = (float) ($row['amount'] ?? 0);
        $note = sprintf(
            "Mollie-Anzahlung bezahlt: %.2f EUR (Payment %s)",
            $amount,
            (string) ($row['mollie_payment_id'] ?? '')
        );

        if ($offerId > 0) {
            require_once __DIR__ . '/../offers/offer.class.php';
            $offer = Offer::getById($offerId);
            if ($offer) {
                $internal = trim((string) ($offer['internal_notes'] ?? ''));
                $internal .= ($internal !== '' ? "\n\n" : '') . date('d.m.Y H:i') . ' – ' . $note;
                db()->update('offers', ['internal_notes' => $internal], 'id = ?', [$offerId]);
            }
        }

        if ($customerId > 0 && db()->tableExists('customer_communications')) {
            require_once __DIR__ . '/../crm_suite/crm_suite.class.php';
            CrmSuite::logCommunication($customerId, [
                'offer_id' => $offerId ?: null,
                'channel' => 'system',
                'direction' => 'in',
                'subject' => 'Mollie-Anzahlung eingegangen',
                'body' => $note,
            ], null);
        }

        if (class_exists('WebsiteAnalytics')) {
            try {
                require_once __DIR__ . '/../website/website_analytics.class.php';
                WebsiteAnalytics::track('mollie_payment_paid', null, null, null, null);
            } catch (Throwable $e) {
                error_log('Mollie Analytics: ' . $e->getMessage());
            }
        }

        require_once __DIR__ . '/poolshop_mollie_fulfillment.class.php';
        PoolShopMollieFulfillment::processPaidPayment($row);
    }

    /** @return array<string,mixed>|null */
    public static function getLatestPaymentForOffer(int $offerId): ?array
    {
        if ($offerId <= 0 || !db()->tableExists('pool_shop_mollie_payments')) {
            return null;
        }
        return db()->fetchOne(
            'SELECT * FROM pool_shop_mollie_payments WHERE offer_id = ? ORDER BY id DESC LIMIT 1',
            [$offerId]
        ) ?: null;
    }

    /** @return array<string,mixed> */
    public static function getPublicPaymentStatus(int $offerId): array
    {
        $row = self::getLatestPaymentForOffer($offerId);
        if (!$row) {
            return ['found' => false];
        }
        if (!in_array($row['status'] ?? '', ['paid', 'failed', 'expired', 'canceled'], true)) {
            self::syncPaymentFromMollie((string) $row['mollie_payment_id']);
            $row = self::getLatestPaymentForOffer($offerId) ?: $row;
        }
        return [
            'found' => true,
            'status' => (string) ($row['status'] ?? 'open'),
            'amount' => (float) ($row['amount'] ?? 0),
            'currency' => (string) ($row['currency'] ?? 'EUR'),
            'paid_at' => $row['paid_at'] ?? null,
            'offer_id' => (int) ($row['offer_id'] ?? 0),
        ];
    }

    /** @param array<string,mixed>|null $body */
    public static function requestApi(string $method, string $path, ?array $body = null): array
    {
        return self::apiRequest($method, $path, $body);
    }

    /** @param array<string,mixed>|null $body */
    private static function apiRequest(string $method, string $path, ?array $body = null): array
    {
        $key = self::getSettings()['api_key'];
        if ($key === '') {
            return ['detail' => 'Mollie API-Key fehlt'];
        }
        $url = self::API_BASE . $path;
        $ch = curl_init($url);
        if ($ch === false) {
            return ['detail' => 'cURL nicht verfügbar'];
        }
        $headers = [
            'Authorization: Bearer ' . $key,
            'Content-Type: application/json',
        ];
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_TIMEOUT => 30,
        ]);
        if ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body ?? [], JSON_UNESCAPED_UNICODE));
        }
        $raw = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $data = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($data)) {
            return ['detail' => 'Ungültige Mollie-Antwort', 'http_code' => $code];
        }
        if ($code >= 400) {
            error_log('Mollie API ' . $code . ': ' . $raw);
        }
        return $data;
    }
}
