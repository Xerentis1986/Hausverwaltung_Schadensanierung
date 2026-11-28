<?php
/**
 * Shop-Kundenkonten (B2C / B2B Registrierung, Login, Freigabe)
 */

require_once __DIR__ . '/../customers/customer.class.php';

class ShopAccount
{
    private const SESSION_DAYS = 30;

    public static function tableExists(): bool
    {
        return function_exists('db') && db()->tableExists('shop_accounts');
    }

    public static function register(array $data): array
    {
        if (!self::tableExists()) {
            return ['success' => false, 'message' => 'Webshop ist noch nicht installiert.'];
        }

        $email = strtolower(trim((string) ($data['email'] ?? '')));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'message' => 'Bitte eine gültige E-Mail-Adresse angeben.'];
        }

        $password = (string) ($data['password'] ?? '');
        if (strlen($password) < 8) {
            return ['success' => false, 'message' => 'Das Passwort muss mindestens 8 Zeichen haben.'];
        }

        $accountType = (string) ($data['account_type'] ?? 'b2c');
        if (!in_array($accountType, ['b2c', 'b2b'], true)) {
            $accountType = 'b2c';
        }

        $firstName = trim((string) ($data['first_name'] ?? ''));
        $lastName = trim((string) ($data['last_name'] ?? ''));
        if ($firstName === '' || $lastName === '') {
            return ['success' => false, 'message' => 'Vor- und Nachname sind erforderlich.'];
        }

        $existing = db()->fetchOne('SELECT id FROM shop_accounts WHERE email = ?', [$email]);
        if ($existing) {
            return ['success' => false, 'message' => 'Diese E-Mail ist bereits registriert.'];
        }

        $customerType = $accountType === 'b2b' ? 'b2b' : 'private';
        $companyName = trim((string) ($data['company_name'] ?? ''));
        if ($accountType === 'b2b' && $companyName === '') {
            return ['success' => false, 'message' => 'Für B2B-Registrierung ist der Firmenname erforderlich.'];
        }

        try {
            db()->beginTransaction();

            $customerData = [
                'salutation' => trim((string) ($data['salutation'] ?? '')) ?: null,
                'first_name' => $firstName,
                'last_name' => $lastName,
                'company_name' => $companyName !== '' ? $companyName : null,
                'email' => $email,
                'phone' => trim((string) ($data['phone'] ?? '')) ?: null,
                'street' => trim((string) ($data['street'] ?? '')) ?: null,
                'zip_code' => trim((string) ($data['zip_code'] ?? '')) ?: null,
                'city' => trim((string) ($data['city'] ?? '')) ?: null,
                'country' => trim((string) ($data['country'] ?? 'Österreich')) ?: 'Österreich',
                'status' => 'prospect',
                'customer_type' => $customerType,
            ];

            if ($accountType === 'b2b') {
                $customerData['contact_person'] = trim($firstName . ' ' . $lastName);
            }

            $custResult = Customer::create($customerData);
            if (empty($custResult['success'])) {
                db()->rollback();
                return ['success' => false, 'message' => $custResult['message'] ?? 'Kunde konnte nicht angelegt werden.'];
            }

            $customerId = (int) ($custResult['customer_id'] ?? $custResult['id'] ?? 0);
            if ($customerId <= 0) {
                db()->rollback();
                return ['success' => false, 'message' => 'Kunde konnte nicht angelegt werden (keine Kunden-ID).'];
            }
            $status = $accountType === 'b2c' ? 'active' : 'pending';

            db()->insert('shop_accounts', [
                'customer_id' => $customerId,
                'email' => $email,
                'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                'account_type' => $accountType,
                'status' => $status,
                'approved_at' => $status === 'active' ? date('Y-m-d H:i:s') : null,
            ]);

            db()->commit();

            if ($status === 'pending') {
                require_once __DIR__ . '/shop_order_mailer.php';
                ShopOrderMailer::sendB2bRegistrationNotification($customerId, $email, $companyName, $firstName, $lastName);

                return [
                    'success' => true,
                    'pending' => true,
                    'message' => 'Registrierung eingegangen. Ihr B2B-Konto wird nach Prüfung freigeschaltet.',
                ];
            }

            $login = self::login($email, $password);
            if (!empty($login['success'])) {
                return $login;
            }

            return [
                'success' => true,
                'message' => 'Registrierung erfolgreich. Bitte melden Sie sich an.',
            ];
        } catch (Throwable $e) {
            if (db()->inTransaction()) {
                db()->rollback();
            }
            return ['success' => false, 'message' => 'Registrierung fehlgeschlagen: ' . $e->getMessage()];
        }
    }

    public static function login(string $email, string $password): array
    {
        if (!self::tableExists()) {
            return ['success' => false, 'message' => 'Webshop ist noch nicht installiert.'];
        }

        $email = strtolower(trim($email));
        $row = db()->fetchOne(
            'SELECT sa.*, c.customer_type, c.first_name, c.last_name, c.company_name
             FROM shop_accounts sa
             INNER JOIN customers c ON c.id = sa.customer_id
             WHERE sa.email = ?',
            [$email]
        );

        if (!$row || !password_verify($password, (string) $row['password_hash'])) {
            return ['success' => false, 'message' => 'E-Mail oder Passwort ungültig.'];
        }

        if ($row['status'] === 'pending') {
            return ['success' => false, 'message' => 'Ihr B2B-Konto wartet noch auf Freigabe durch den Administrator.'];
        }
        if ($row['status'] === 'rejected') {
            return ['success' => false, 'message' => 'Ihr Konto wurde abgelehnt. Bitte kontaktieren Sie uns.'];
        }

        $token = bin2hex(random_bytes(32));
        $expires = date('Y-m-d H:i:s', strtotime('+' . self::SESSION_DAYS . ' days'));

        db()->update('shop_accounts', [
            'session_token' => $token,
            'session_expires_at' => $expires,
        ], 'id = ?', [(int) $row['id']]);

        return [
            'success' => true,
            'token' => $token,
            'expires_at' => $expires,
            'account' => self::formatPublicAccount($row),
        ];
    }

    public static function resolveByToken(?string $token): ?array
    {
        if (!self::tableExists() || trim((string) $token) === '') {
            return null;
        }

        $row = db()->fetchOne(
            'SELECT sa.*, c.customer_type, c.first_name, c.last_name, c.company_name,
                    c.phone, c.street, c.zip_code, c.city, c.country
             FROM shop_accounts sa
             INNER JOIN customers c ON c.id = sa.customer_id
             WHERE sa.session_token = ?
               AND sa.status = ?
               AND sa.session_expires_at IS NOT NULL
               AND sa.session_expires_at > NOW()',
            [trim($token), 'active']
        );

        return $row ?: null;
    }

    public static function logout(?string $token): void
    {
        if (!self::tableExists() || trim((string) $token) === '') {
            return;
        }
        db()->update('shop_accounts', [
            'session_token' => null,
            'session_expires_at' => null,
        ], 'session_token = ?', [trim($token)]);
    }

    public static function approve(int $accountId, int $adminUserId): array
    {
        if (!self::tableExists()) {
            return ['success' => false, 'message' => 'Webshop nicht installiert.'];
        }
        $row = db()->fetchOne('SELECT * FROM shop_accounts WHERE id = ?', [$accountId]);
        if (!$row) {
            return ['success' => false, 'message' => 'Konto nicht gefunden.'];
        }
        db()->update('shop_accounts', [
            'status' => 'active',
            'approved_at' => date('Y-m-d H:i:s'),
            'approved_by' => $adminUserId > 0 ? $adminUserId : null,
        ], 'id = ?', [$accountId]);
        return ['success' => true, 'message' => 'B2B-Konto freigeschaltet.'];
    }

    public static function reject(int $accountId, int $adminUserId): array
    {
        if (!self::tableExists()) {
            return ['success' => false, 'message' => 'Webshop nicht installiert.'];
        }
        $row = db()->fetchOne('SELECT * FROM shop_accounts WHERE id = ?', [$accountId]);
        if (!$row) {
            return ['success' => false, 'message' => 'Konto nicht gefunden.'];
        }
        db()->update('shop_accounts', [
            'status' => 'rejected',
            'approved_by' => $adminUserId > 0 ? $adminUserId : null,
        ], 'id = ?', [$accountId]);
        return ['success' => true, 'message' => 'Konto abgelehnt.'];
    }

    public static function getPendingAccounts(): array
    {
        if (!self::tableExists()) {
            return [];
        }
        return db()->fetchAll(
            'SELECT sa.*, c.company_name, c.first_name, c.last_name, c.phone, c.city
             FROM shop_accounts sa
             INNER JOIN customers c ON c.id = sa.customer_id
             WHERE sa.status = ?
             ORDER BY sa.created_at ASC',
            ['pending']
        );
    }

    public static function getByCustomerId(int $customerId): ?array
    {
        if (!self::tableExists() || $customerId <= 0) {
            return null;
        }
        return db()->fetchOne('SELECT * FROM shop_accounts WHERE customer_id = ?', [$customerId]) ?: null;
    }

    /**
     * Gast-Checkout: Kunde im CRM anlegen oder bestehenden (ohne Shop-Konto) verwenden.
     *
     * @param array<string,mixed> $data
     * @return array{success:bool,customer_id?:int,message?:string}
     */
    /**
     * Extrahiert eine optionale Rechnungsadresse (billing_*) aus den Gast-Daten.
     *
     * @param array<string,mixed> $data
     * @return array<string,string>
     */
    private static function extractGuestBillingFields(array $data): array
    {
        $street = trim((string) ($data['billing_street'] ?? ''));
        $zip = trim((string) ($data['billing_zip_code'] ?? ''));
        $city = trim((string) ($data['billing_city'] ?? ''));
        if ($street === '' && $zip === '' && $city === '') {
            return [];
        }
        return [
            'billing_street' => $street,
            'billing_zip_code' => $zip,
            'billing_city' => $city,
            'billing_country' => trim((string) ($data['billing_country'] ?? '')) ?: 'Österreich',
        ];
    }

    public static function createGuestCustomer(array $data): array
    {
        $email = strtolower(trim((string) ($data['email'] ?? '')));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'message' => 'Bitte eine gültige E-Mail-Adresse angeben.'];
        }

        $firstName = trim((string) ($data['first_name'] ?? ''));
        $lastName = trim((string) ($data['last_name'] ?? ''));
        if ($firstName === '' || $lastName === '') {
            return ['success' => false, 'message' => 'Vor- und Nachname sind erforderlich.'];
        }

        $street = trim((string) ($data['street'] ?? ''));
        $zipCode = trim((string) ($data['zip_code'] ?? ''));
        $city = trim((string) ($data['city'] ?? ''));
        if ($street === '' || $zipCode === '' || $city === '') {
            return ['success' => false, 'message' => 'Lieferadresse (Straße, PLZ, Ort) ist erforderlich.'];
        }

        if (self::tableExists()) {
            $shopAcc = db()->fetchOne('SELECT id FROM shop_accounts WHERE email = ?', [$email]);
            if ($shopAcc) {
                return [
                    'success' => false,
                    'message' => 'Diese E-Mail ist bereits registriert. Bitte melden Sie sich an oder nutzen Sie eine andere Adresse.',
                ];
            }
        }

        $billingFields = self::extractGuestBillingFields($data);

        $existing = db()->fetchOne('SELECT id FROM customers WHERE LOWER(email) = ?', [$email]);
        if ($existing) {
            Customer::update((int) $existing['id'], array_merge([
                'first_name' => $firstName,
                'last_name' => $lastName,
                'phone' => trim((string) ($data['phone'] ?? '')) ?: null,
                'street' => $street,
                'zip_code' => $zipCode,
                'city' => $city,
                'country' => trim((string) ($data['country'] ?? 'Österreich')) ?: 'Österreich',
            ], $billingFields));
            return ['success' => true, 'customer_id' => (int) $existing['id']];
        }

        $custResult = Customer::create(array_merge([
            'first_name' => $firstName,
            'last_name' => $lastName,
            'email' => $email,
            'phone' => trim((string) ($data['phone'] ?? '')) ?: null,
            'street' => $street,
            'zip_code' => $zipCode,
            'city' => $city,
            'country' => trim((string) ($data['country'] ?? 'Österreich')) ?: 'Österreich',
            'status' => 'prospect',
            'customer_type' => 'private',
        ], $billingFields));

        if (empty($custResult['success'])) {
            return ['success' => false, 'message' => $custResult['message'] ?? 'Kunde konnte nicht angelegt werden.'];
        }

        $customerId = (int) ($custResult['customer_id'] ?? $custResult['id'] ?? 0);
        if ($customerId <= 0) {
            return ['success' => false, 'message' => 'Kunde konnte nicht angelegt werden (keine Kunden-ID).'];
        }

        return ['success' => true, 'customer_id' => $customerId];
    }

    /** @return array<int,array<string,mixed>> */
    public static function getWebshopOrders(int $customerId, int $limit = 50): array
    {
        if ($customerId <= 0 || !function_exists('db')) {
            return [];
        }
        $limit = max(1, min(100, $limit));
        $trackingCols = self::orderTrackingColumns();
        $rows = db()->fetchAll(
            'SELECT id, order_number, status, order_date, total_amount' . $trackingCols . ', created_at
             FROM orders
             WHERE customer_id = ?
               AND internal_notes LIKE ?
             ORDER BY created_at DESC
             LIMIT ' . $limit,
            [$customerId, 'WEBSHOP-BESTELLUNG%']
        );
        foreach ($rows as &$row) {
            $row['tracking_number'] = (string) ($row['tracking_number'] ?? '');
            $row['tracking_url'] = (string) ($row['tracking_url'] ?? '');
            $row['tracking_carrier'] = (string) ($row['tracking_carrier'] ?? '');
        }
        unset($row);
        return $rows;
    }

    /**
     * Liefert die SQL-Spaltenliste für Tracking-Felder, sofern sie existieren.
     */
    private static function orderTrackingColumns(): string
    {
        if (!function_exists('db')) {
            return '';
        }
        $cols = '';
        foreach (['tracking_number', 'tracking_url', 'tracking_carrier'] as $col) {
            if (db()->columnExists('orders', $col)) {
                $cols .= ', ' . $col;
            }
        }
        return $cols;
    }

    /**
     * Liefert die SQL-Spaltenliste für Beleg-Adressen (doc_billing_*, doc_delivery_*).
     */
    private static function orderDocumentAddressColumns(): string
    {
        if (!function_exists('db')) {
            return '';
        }
        require_once __DIR__ . '/../documents/document_address_helper.php';
        $cols = '';
        foreach (documentAddressColumnNames() as $col) {
            if (db()->columnExists('orders', $col)) {
                $cols .= ', o.' . $col;
            }
        }
        return $cols;
    }

    /**
     * @param array<string,mixed> $order
     * @return array{street:string,zip_code:string,city:string,country:string}
     */
    private static function extractOrderAddress(array $order, string $prefix, ?array $fallback = null): array
    {
        $street = trim((string) ($order[$prefix . '_street'] ?? ''));
        $zip = trim((string) ($order[$prefix . '_zip_code'] ?? ''));
        $city = trim((string) ($order[$prefix . '_city'] ?? ''));
        $country = trim((string) ($order[$prefix . '_country'] ?? ''));

        if ($street === '' && $zip === '' && $city === '' && $fallback !== null) {
            $street = trim((string) ($fallback['street'] ?? ''));
            $zip = trim((string) ($fallback['zip_code'] ?? ''));
            $city = trim((string) ($fallback['city'] ?? ''));
            $country = trim((string) ($fallback['country'] ?? ''));
        }

        return [
            'street' => $street,
            'zip_code' => $zip,
            'city' => $city,
            'country' => $country !== '' ? $country : 'Österreich',
        ];
    }

    /**
     * Einzelne Webshop-Bestellung für den angemeldeten Kunden (inkl. Positionen).
     *
     * @return array<string,mixed>|null
     */
    public static function getWebshopOrderDetail(int $customerId, int $orderId): ?array
    {
        if ($customerId <= 0 || $orderId <= 0 || !function_exists('db')) {
            return null;
        }

        $trackingCols = self::orderTrackingColumns();
        $addressCols = self::orderDocumentAddressColumns();
        $order = db()->fetchOne(
            'SELECT o.id, o.order_number, o.status, o.order_date, o.total_amount, o.subtotal, o.tax_amount, o.tax_rate' . $trackingCols . $addressCols . ', o.created_at,
                    c.first_name, c.last_name, c.company_name, c.street, c.zip_code, c.city, c.country
             FROM orders o
             JOIN customers c ON o.customer_id = c.id
             WHERE o.id = ? AND o.customer_id = ? AND o.internal_notes LIKE ?',
            [$orderId, $customerId, 'WEBSHOP-BESTELLUNG%']
        );
        if (!$order) {
            return null;
        }

        require_once __DIR__ . '/../orders/order.class.php';
        $items = Order::getItems($orderId);
        $publicItems = [];
        foreach ($items as $item) {
            $publicItems[] = [
                'description' => (string) ($item['description'] ?? ''),
                'quantity' => (float) ($item['quantity'] ?? 0),
                'unit' => (string) ($item['unit'] ?? 'Stk'),
                'unit_price' => (float) ($item['unit_price'] ?? 0),
                'total_price' => (float) ($item['total_price'] ?? 0),
            ];
        }

        $customerFallback = [
            'street' => $order['street'] ?? '',
            'zip_code' => $order['zip_code'] ?? '',
            'city' => $order['city'] ?? '',
            'country' => $order['country'] ?? '',
        ];
        $billing = self::extractOrderAddress($order, 'doc_billing', $customerFallback);
        $delivery = self::extractOrderAddress($order, 'doc_delivery', $billing);

        return [
            'id' => (int) $order['id'],
            'order_number' => (string) ($order['order_number'] ?? ''),
            'status' => (string) ($order['status'] ?? ''),
            'order_date' => (string) ($order['order_date'] ?? ''),
            'total_amount' => (float) ($order['total_amount'] ?? 0),
            'subtotal' => (float) ($order['subtotal'] ?? 0),
            'tax_amount' => (float) ($order['tax_amount'] ?? 0),
            'tax_rate' => (float) ($order['tax_rate'] ?? 0),
            'payment_status' => (string) ($order['payment_status'] ?? ''),
            'tracking_number' => (string) ($order['tracking_number'] ?? ''),
            'tracking_url' => (string) ($order['tracking_url'] ?? ''),
            'tracking_carrier' => (string) ($order['tracking_carrier'] ?? ''),
            'customer_name' => trim((string) ($order['first_name'] ?? '') . ' ' . (string) ($order['last_name'] ?? '')),
            'company_name' => (string) ($order['company_name'] ?? ''),
            'billing_address' => $billing,
            'delivery_address' => $delivery,
            'items' => $publicItems,
        ];
    }

    /**
     * @param array<string,mixed> $session
     * @param array<string,mixed> $data
     */
    public static function updateProfile(array $session, array $data): array
    {
        $customerId = (int) ($session['customer_id'] ?? 0);
        if ($customerId <= 0) {
            return ['success' => false, 'message' => 'Kein Kundenprofil verknüpft.'];
        }

        $update = [
            'first_name' => trim((string) ($data['first_name'] ?? '')),
            'last_name' => trim((string) ($data['last_name'] ?? '')),
            'phone' => trim((string) ($data['phone'] ?? '')) ?: null,
            'street' => trim((string) ($data['street'] ?? '')) ?: null,
            'zip_code' => trim((string) ($data['zip_code'] ?? '')) ?: null,
            'city' => trim((string) ($data['city'] ?? '')) ?: null,
            'country' => trim((string) ($data['country'] ?? 'Österreich')) ?: 'Österreich',
        ];

        if ($update['first_name'] === '' || $update['last_name'] === '') {
            return ['success' => false, 'message' => 'Vor- und Nachname sind erforderlich.'];
        }

        $company = trim((string) ($data['company_name'] ?? ''));
        if ($company !== '' || ($session['account_type'] ?? '') === 'b2b') {
            $update['company_name'] = $company !== '' ? $company : null;
        }

        $result = Customer::update($customerId, $update);
        if (empty($result['success'])) {
            return ['success' => false, 'message' => $result['message'] ?? 'Profil konnte nicht gespeichert werden.'];
        }

        return ['success' => true, 'message' => 'Profil gespeichert.'];
    }

    private static function formatPublicAccount(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'customer_id' => (int) $row['customer_id'],
            'email' => (string) $row['email'],
            'account_type' => (string) $row['account_type'],
            'customer_type' => (string) ($row['customer_type'] ?? 'private'),
            'first_name' => (string) ($row['first_name'] ?? ''),
            'last_name' => (string) ($row['last_name'] ?? ''),
            'company_name' => (string) ($row['company_name'] ?? ''),
            'phone' => (string) ($row['phone'] ?? ''),
            'street' => (string) ($row['street'] ?? ''),
            'zip_code' => (string) ($row['zip_code'] ?? ''),
            'city' => (string) ($row['city'] ?? ''),
            'country' => (string) ($row['country'] ?? ''),
        ];
    }
}
