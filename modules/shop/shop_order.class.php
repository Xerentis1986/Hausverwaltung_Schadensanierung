<?php
/**
 * Webshop-Bestellung → CRM-Auftrag (+ Mollie, E-Mail)
 */

require_once __DIR__ . '/shop_catalog.class.php';
require_once __DIR__ . '/../orders/order.class.php';
require_once __DIR__ . '/../settings/settings.class.php';
require_once __DIR__ . '/shop_mollie.class.php';
require_once __DIR__ . '/shop_order_mailer.php';

class ShopOrder
{
    /**
     * Warenkorb abschließen und CRM-Auftrag anlegen.
     *
     * @param array<string, mixed>|null $shopAccount Session-Zeile inkl. customer_id (null bei Gast)
     * @param array<int, array{article_id:int, quantity:float|int}> $cartItems
     * @param array<string, mixed> $options note, pay_online, guest
     */
    /**
     * Prüft, ob eine Adress-Eingabe (Straße/PLZ/Ort) Inhalt hat.
     *
     * @param array<string,mixed>|null $a
     */
    private static function addressHasContent(?array $a): bool
    {
        if (!is_array($a)) {
            return false;
        }
        return trim((string) ($a['street'] ?? '')) !== ''
            || trim((string) ($a['zip_code'] ?? '')) !== ''
            || trim((string) ($a['city'] ?? '')) !== '';
    }

    /**
     * Ermittelt Liefer- und Rechnungsadresse als Beleg-Snapshot (doc_delivery_* und doc_billing_* Felder)
     * für den CRM-Auftrag.
     *
     * @param array<string,mixed> $options
     * @return array<string,string|null>
     */
    private static function resolveDocumentAddresses(array $options, int $customerId, bool $isGuest): array
    {
        require_once __DIR__ . '/../customers/customer.class.php';
        require_once __DIR__ . '/../documents/document_address_helper.php';

        $customerRow = db()->fetchOne('SELECT * FROM customers WHERE id = ?', [$customerId]) ?: [];

        $deliveryInput = null;
        if ($isGuest && is_array($options['guest'] ?? null)) {
            $deliveryInput = [
                'street' => $options['guest']['street'] ?? '',
                'zip_code' => $options['guest']['zip_code'] ?? '',
                'city' => $options['guest']['city'] ?? '',
                'country' => $options['guest']['country'] ?? '',
            ];
        } elseif (is_array($options['delivery'] ?? null)) {
            $deliveryInput = $options['delivery'];
        }

        if (self::addressHasContent($deliveryInput)) {
            $delivery = [
                'doc_delivery_street' => trim((string) ($deliveryInput['street'] ?? '')),
                'doc_delivery_zip_code' => trim((string) ($deliveryInput['zip_code'] ?? '')),
                'doc_delivery_city' => trim((string) ($deliveryInput['city'] ?? '')),
                'doc_delivery_country' => trim((string) ($deliveryInput['country'] ?? '')) ?: 'Österreich',
            ];
        } else {
            $delivery = Customer::getDocumentDeliverySnapshot($customerRow);
        }

        $billingSame = !empty($options['billing_same']);
        $billingInput = is_array($options['billing'] ?? null) ? $options['billing'] : null;

        if (!$billingSame && self::addressHasContent($billingInput)) {
            $billing = [
                'doc_billing_street' => trim((string) ($billingInput['street'] ?? '')),
                'doc_billing_zip_code' => trim((string) ($billingInput['zip_code'] ?? '')),
                'doc_billing_city' => trim((string) ($billingInput['city'] ?? '')),
                'doc_billing_country' => trim((string) ($billingInput['country'] ?? '')) ?: 'Österreich',
            ];
        } elseif ($billingSame) {
            $billing = [
                'doc_billing_street' => $delivery['doc_delivery_street'],
                'doc_billing_zip_code' => $delivery['doc_delivery_zip_code'],
                'doc_billing_city' => $delivery['doc_delivery_city'],
                'doc_billing_country' => $delivery['doc_delivery_country'],
            ];
        } else {
            $billing = Customer::getDocumentBillingSnapshot($customerRow);
            $billingEmpty = trim(
                (string) $billing['doc_billing_street']
                . (string) $billing['doc_billing_zip_code']
                . (string) $billing['doc_billing_city']
            ) === '';
            if ($billingEmpty) {
                $billing = [
                    'doc_billing_street' => $delivery['doc_delivery_street'],
                    'doc_billing_zip_code' => $delivery['doc_delivery_zip_code'],
                    'doc_billing_city' => $delivery['doc_delivery_city'],
                    'doc_billing_country' => $delivery['doc_delivery_country'],
                ];
            }
        }

        $merged = array_merge($billing, $delivery);
        $out = [];
        foreach ($merged as $col => $val) {
            $out[$col] = ($val === '' ? null : $val);
        }
        return $out;
    }

    public static function checkout(?array $shopAccount, array $cartItems, array $options = []): array
    {
        if (!ShopCatalog::isAvailable()) {
            return ['success' => false, 'message' => 'Webshop nicht verfügbar.'];
        }

        $customerId = 0;
        $pricingAccount = $shopAccount;
        $isGuest = false;

        if ($shopAccount && !empty($shopAccount['customer_id'])) {
            $customerId = (int) $shopAccount['customer_id'];
        } elseif (!empty($options['guest']) && is_array($options['guest'])) {
            require_once __DIR__ . '/shop_account.class.php';
            $guestData = $options['guest'];
            if (empty($options['billing_same']) && is_array($options['billing'] ?? null)) {
                $guestData['billing_street'] = (string) ($options['billing']['street'] ?? '');
                $guestData['billing_zip_code'] = (string) ($options['billing']['zip_code'] ?? '');
                $guestData['billing_city'] = (string) ($options['billing']['city'] ?? '');
                $guestData['billing_country'] = (string) ($options['billing']['country'] ?? '');
            }
            $guestResult = ShopAccount::createGuestCustomer($guestData);
            if (empty($guestResult['success'])) {
                return ['success' => false, 'message' => $guestResult['message'] ?? 'Gastdaten unvollständig.'];
            }
            $customerId = (int) $guestResult['customer_id'];
            $isGuest = true;
            $shopAccount = [
                'id' => 0,
                'customer_id' => $customerId,
                'email' => strtolower(trim((string) ($options['guest']['email'] ?? ''))),
                'account_type' => 'guest',
            ];
            $pricingAccount = null;
        } else {
            return ['success' => false, 'message' => 'Bitte melden Sie sich an oder geben Sie Ihre Kontaktdaten ein.'];
        }

        if ($customerId <= 0) {
            return ['success' => false, 'message' => 'Kein Kundenkonto verknüpft.'];
        }
        if (empty($cartItems)) {
            return ['success' => false, 'message' => 'Der Warenkorb ist leer.'];
        }

        $payOnline = !empty($options['pay_online']);
        if ($payOnline && !ShopMollie::isActive()) {
            return ['success' => false, 'message' => 'Online-Zahlung ist derzeit nicht verfügbar.'];
        }

        $lines = [];
        $position = 1;
        $taxRates = [];

        foreach ($cartItems as $row) {
            $articleId = (int) ($row['article_id'] ?? 0);
            $qty = (float) str_replace(',', '.', (string) ($row['quantity'] ?? 0));
            if ($articleId <= 0 || $qty <= 0) {
                continue;
            }

            $product = ShopCatalog::getProduct($articleId, $pricingAccount);
            if (!$product) {
                return [
                    'success' => false,
                    'message' => 'Artikel #' . $articleId . ' ist nicht mehr im Shop verfügbar.',
                ];
            }

            $minQty = (float) ($product['min_order_qty'] ?? $product['min_sales_qty'] ?? 0);
            if ($minQty > 0 && $qty < $minQty) {
                return [
                    'success' => false,
                    'message' => sprintf(
                        'Mindestmenge für „%s“: %s %s.',
                        $product['name'],
                        rtrim(rtrim(number_format($minQty, 3, ',', '.'), '0'), ','),
                        $product['unit'] ?? 'Stk'
                    ),
                ];
            }

            $unitPrice = (float) $product['unit_price'];
            $lineTotal = round($unitPrice * $qty, 2);
            $taxRates[(float) ($product['tax_rate'] ?? 20)] = true;

            $lines[] = [
                'article_id' => $articleId,
                'position' => $position++,
                'item_type' => 'normal',
                'description' => trim($product['article_number'] . ' – ' . $product['name']),
                'quantity' => $qty,
                'unit' => $product['unit'] ?? 'Stk',
                'unit_price' => $unitPrice,
                'discount_percent' => 0,
                'discount_amount' => 0,
                'total_price' => $lineTotal,
            ];
        }

        if ($lines === []) {
            return ['success' => false, 'message' => 'Keine gültigen Positionen im Warenkorb.'];
        }

        $taxRate = Settings::getDefaultTaxRate();
        if (count($taxRates) === 1) {
            $taxRate = (float) array_key_first($taxRates);
        }

        $paymentTerms = Settings::getPaymentTermsForDropdown();
        $defaultPaymentTermId = null;
        foreach ($paymentTerms as $pt) {
            if (!empty($pt['is_default'])) {
                $defaultPaymentTermId = $pt['id'];
                break;
            }
        }

        $customerNote = trim((string) ($options['note'] ?? ''));
        $accountLabel = trim((string) ($shopAccount['email'] ?? ''));
        $accountType = strtoupper((string) ($shopAccount['account_type'] ?? 'b2c'));

        $internal = ($isGuest ? "WEBSHOP-BESTELLUNG (Gast)\n" : "WEBSHOP-BESTELLUNG\n")
            . 'Konto: ' . $accountLabel . ' (' . $accountType . ")\n"
            . 'Shop-Account-ID: ' . (int) ($shopAccount['id'] ?? 0) . "\n"
            . 'Zeitpunkt: ' . date('c') . "\n"
            . 'Positionen: ' . count($lines);
        if ($payOnline) {
            $internal .= "\nOnline-Zahlung: ausstehend (Mollie)";
        }

        $orderData = [
            'customer_id' => $customerId,
            'contact_id' => null,
            'project_id' => null,
            'user_id' => null,
            'title' => 'Webshop-Bestellung ' . date('d.m.Y H:i'),
            'description' => 'Online-Bestellung über den Poolshop-Webshop.',
            'status' => 'draft',
            'order_date' => date('Y-m-d'),
            'discount_percent' => 0,
            'tax_rate' => $taxRate,
            'notes' => $customerNote !== '' ? $customerNote : 'Bestellung über Webshop — bitte prüfen und freigeben.',
            'internal_notes' => $internal,
            'payment_term_id' => $defaultPaymentTermId,
        ];

        $orderData = array_merge($orderData, self::resolveDocumentAddresses($options, $customerId, $isGuest));

        $result = Order::create($orderData, $lines);
        if (empty($result['success'])) {
            return ['success' => false, 'message' => $result['message'] ?? 'Auftrag konnte nicht angelegt werden.'];
        }

        $orderId = (int) $result['order_id'];
        $orderRow = db()->fetchOne('SELECT order_number, total_amount FROM orders WHERE id = ?', [$orderId]);

        $taskId = null;
        if (db()->tableExists('crm_tasks')) {
            try {
                require_once __DIR__ . '/../crm_tasks/crm_task.class.php';
                $taskId = CrmTask::createFromShopOrder(
                    $orderId,
                    $customerId,
                    count($lines) . ' Position(en), Summe ' . number_format((float) ($orderRow['total_amount'] ?? 0), 2, ',', '.') . ' €'
                );
            } catch (Throwable $e) {
                error_log('Webshop CRM-Task: ' . $e->getMessage());
            }
        }

        $paymentInfo = null;
        $checkoutUrl = null;
        $paymentAmount = null;

        if ($payOnline) {
            $mollieRes = ShopMollie::createPaymentForOrder(
                $orderId,
                $customerId,
                (float) ($orderRow['total_amount'] ?? 0)
            );
            if (empty($mollieRes['success'])) {
                return [
                    'success' => false,
                    'message' => $mollieRes['message'] ?? 'Auftrag angelegt, aber Online-Zahlung fehlgeschlagen.',
                    'order_id' => $orderId,
                ];
            }
            $checkoutUrl = (string) ($mollieRes['checkout_url'] ?? '');
            $paymentAmount = (float) ($mollieRes['amount'] ?? 0);
            $paymentInfo = [
                'checkout_url' => $checkoutUrl,
                'amount' => $paymentAmount,
            ];
        }

        $emailResult = ShopOrderMailer::sendOrderConfirmation($orderId, $customerId, $paymentInfo);

        $response = [
            'success' => true,
            'order_id' => $orderId,
            'order_number' => (string) ($orderRow['order_number'] ?? (string) $orderId),
            'total_amount' => (float) ($orderRow['total_amount'] ?? 0),
            'task_id' => $taskId,
            'email_sent' => !empty($emailResult['sent']),
            'email_error' => empty($emailResult['sent']) ? ($emailResult['message'] ?? null) : null,
            'pdf_attached' => !empty($emailResult['pdf_attached']),
            'pdf_error' => $emailResult['pdf_error'] ?? null,
            'message' => $payOnline && $checkoutUrl
                ? 'Bestellung angelegt. Bitte schließen Sie die Online-Zahlung ab.'
                : 'Vielen Dank! Ihre Bestellung wurde übermittelt.',
        ];

        if ($checkoutUrl) {
            $response['checkout_url'] = $checkoutUrl;
            $response['payment_amount'] = $paymentAmount;
        }

        return $response;
    }
}
