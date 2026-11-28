<?php
/**
 * Rechnungen Modul Klasse
 * CRM & ERP System
 */

require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../settings/settings.class.php';

class Invoice {
    private static function sanitizeItemType($itemType) {
        $type = (string)$itemType;
        if (in_array($type, ['optional', 'alternative'], true)) {
            return 'normal';
        }
        return in_array($type, ['normal', 'info', 'title'], true) ? $type : 'normal';
    }

    public static function hasSkonto($invoice) {
        return floatval($invoice['skonto_amount'] ?? 0) > 0;
    }

    public static function getStatusLabel($invoice) {
        $status = (string)($invoice['status'] ?? '');
        if ($status === 'paid' && self::hasSkonto($invoice)) {
            return 'Bezahlt mit Skontoabzug';
        }
        $labels = [
            'draft' => 'Entwurf',
            'sent' => 'Versendet',
            'paid' => 'Bezahlt',
            'partially_paid' => 'Teilweise bezahlt',
            'overdue' => 'Überfällig',
            'cancelled' => 'Storniert'
        ];
        return $labels[$status] ?? $status;
    }
    
    public static function getAll($filters = [], $limit = 50, $offset = 0) {
        $sql = "SELECT i.*, c.company_name, c.first_name, c.last_name,
                       u.first_name as user_first_name, u.last_name as user_last_name
                FROM invoices i 
                JOIN customers c ON i.customer_id = c.id 
                LEFT JOIN users u ON i.user_id = u.id
                WHERE 1=1";
        $params = [];
        
        if (!empty($filters['status'])) {
            $sql .= " AND i.status = ?";
            $params[] = $filters['status'];
        }
        
        if (!empty($filters['search'])) {
            $sql .= " AND (i.invoice_number LIKE ? OR i.title LIKE ? OR c.company_name LIKE ?)";
            $search = "%{$filters['search']}%";
            $params = array_merge($params, [$search, $search, $search]);
        }
        if (!empty($filters['customer_id'])) {
            $sql .= " AND i.customer_id = ?";
            $params[] = $filters['customer_id'];
        }
        if (!empty($filters['project_id'])) {
            $sql .= " AND i.project_id = ?";
            $params[] = $filters['project_id'];
        }
        if (!empty($filters['date_from'])) {
            $sql .= " AND DATE(i.invoice_date) >= ?";
            $params[] = $filters['date_from'];
        }
        if (!empty($filters['date_to'])) {
            $sql .= " AND DATE(i.invoice_date) <= ?";
            $params[] = $filters['date_to'];
        }
        
        $sql .= " ORDER BY i.created_at DESC LIMIT ? OFFSET ?";
        $params[] = $limit;
        $params[] = $offset;
        
        return db()->fetchAll($sql, $params);
    }
    
    public static function getById($id) {
        return db()->fetchOne(
            "SELECT i.*, c.*, u.first_name as user_first_name, u.last_name as user_last_name
             FROM invoices i 
             JOIN customers c ON i.customer_id = c.id 
             LEFT JOIN users u ON i.user_id = u.id
             WHERE i.id = ?",
            [$id]
        );
    }
    
    public static function generateInvoiceNumber() {
        return Settings::generateDocumentNumber('invoice');
    }

    /**
     * Entwurfsnummern haben eigene Kennzeichnung und beeinflussen die fortlaufende Rechnungsreihe nicht.
     */
    public static function generateDraftInvoiceNumber() {
        // Maximal 20 Zeichen für bestehende invoice_number-Spalten (VARCHAR(20)).
        // Format: ENTW-YYMMDDHHIISS-XX (genau 20)
        return 'ENTW-' . date('ymdHis') . '-' . strtoupper(substr(bin2hex(random_bytes(2)), 0, 2));
    }

    private static function isDraftInvoiceNumber($invoiceNumber) {
        $num = strtoupper(trim((string)$invoiceNumber));
        return $num === '' || strpos($num, 'ENTW-') === 0 || strpos($num, 'ENTWURF-') === 0;
    }

    private static function normalizeManualInvoiceNumber($value): string
    {
        return trim((string) ($value ?? ''));
    }

    private static function assertInvoiceNumberAvailable(string $invoiceNumber, ?int $excludeId = null): void
    {
        $invoiceNumber = self::normalizeManualInvoiceNumber($invoiceNumber);
        if ($invoiceNumber === '') {
            throw new Exception('Rechnungsnummer darf nicht leer sein.');
        }
        if (strlen($invoiceNumber) > 20) {
            throw new Exception('Rechnungsnummer darf maximal 20 Zeichen haben.');
        }

        $params = [$invoiceNumber];
        $sql = 'SELECT id FROM invoices WHERE invoice_number = ?';
        if ($excludeId !== null && $excludeId > 0) {
            $sql .= ' AND id <> ?';
            $params[] = $excludeId;
        }
        $existing = db()->fetchOne($sql, $params);
        if ($existing) {
            throw new Exception('Rechnungsnummer „' . $invoiceNumber . '“ ist bereits vergeben.');
        }
    }

    private static function resolveInvoiceNumberForSave(array $data, ?array $existing, string $targetStatus): string
    {
        $manual = self::normalizeManualInvoiceNumber($data['invoice_number'] ?? '');
        $excludeId = $existing ? (int) ($existing['id'] ?? 0) : null;

        if ($manual !== '') {
            if (in_array($targetStatus, ['sent', 'paid', 'partially_paid'], true)
                && self::isDraftInvoiceNumber($manual)) {
                return self::generateInvoiceNumber();
            }
            $current = self::normalizeManualInvoiceNumber($existing['invoice_number'] ?? '');
            if ($current === '' || strcasecmp($manual, $current) !== 0) {
                self::assertInvoiceNumberAvailable($manual, $excludeId);
            }
            return $manual;
        }

        if ($existing) {
            $current = (string) ($existing['invoice_number'] ?? '');
            if (in_array($targetStatus, ['sent', 'paid', 'partially_paid'], true)
                && self::isDraftInvoiceNumber($current)) {
                return self::generateInvoiceNumber();
            }
            if ($targetStatus === 'draft' && !self::isDraftInvoiceNumber($current)) {
                return self::generateDraftInvoiceNumber();
            }
            if ($current !== '') {
                return $current;
            }
            return self::generateDraftInvoiceNumber();
        }

        if ($targetStatus === 'draft') {
            return self::generateDraftInvoiceNumber();
        }

        return self::generateInvoiceNumber();
    }
    
    public static function create($data, $items) {
        $db = db();
        
        // Hilfsfunktion für NULL-Werte
        $nullIfEmpty = function($value) {
            return (isset($value) && $value !== '') ? $value : null;
        };
        
        try {
            $db->beginTransaction();
            
            $targetStatus = (string)($data['status'] ?? 'draft');
            $data['status'] = $targetStatus;
            $data['invoice_number'] = self::resolveInvoiceNumberForSave($data, null, $targetStatus);
            
            $totals = self::calculateTotals($items, $data['discount_percent'] ?? 0, $data['tax_rate'] ?? 20);
            
            $invoiceData = [
                'invoice_number' => $data['invoice_number'],
                'customer_id' => $data['customer_id'],
                'order_id' => $nullIfEmpty($data['order_id'] ?? null),
                'project_id' => $nullIfEmpty($data['project_id'] ?? null),
                'user_id' => $nullIfEmpty($data['user_id'] ?? null),
                'payment_term_id' => $nullIfEmpty($data['payment_term_id'] ?? null),
                'invoice_type' => $nullIfEmpty($data['invoice_type'] ?? 'standard'),
                'partial_invoice_number' => $data['partial_invoice_number'] ?? 0,
                'reference_invoice_id' => $nullIfEmpty($data['reference_invoice_id'] ?? null),
                'title' => $nullIfEmpty($data['title'] ?? null),
                'description' => $nullIfEmpty($data['description'] ?? null),
                'status' => $nullIfEmpty($data['status'] ?? 'draft'),
                'invoice_date' => $nullIfEmpty($data['invoice_date'] ?? date('Y-m-d')),
                'due_date' => $nullIfEmpty($data['due_date'] ?? date('Y-m-d', strtotime('+14 days'))),
                'service_period_from' => $nullIfEmpty($data['service_period_from'] ?? null),
                'service_period_to' => $nullIfEmpty($data['service_period_to'] ?? null),
                'subtotal' => $totals['subtotal'],
                'discount_percent' => $data['discount_percent'] ?? 0,
                'discount_amount' => $totals['discount_amount'],
                'tax_rate' => $data['tax_rate'] ?? 20,
                'tax_amount' => $totals['tax_amount'],
                'total_amount' => $totals['total_amount'],
                'paid_amount' => 0,
                'notes' => $nullIfEmpty($data['notes'] ?? null),
                'internal_notes' => $nullIfEmpty($data['internal_notes'] ?? null)
            ];
            
            $invoiceId = $db->insert('invoices', $invoiceData);
            
            foreach ($items as $item) {
                $itemData = [
                    'invoice_id' => $invoiceId,
                    'position' => $item['position'],
                    'item_type' => self::sanitizeItemType($item['item_type'] ?? 'normal'),
                    'description' => $item['description'],
                    'quantity' => $item['quantity'],
                    'unit' => $item['unit'] ?? 'Stk',
                    'unit_price' => $item['unit_price'],
                    'discount_percent' => $item['discount_percent'] ?? 0,
                    'discount_amount' => $item['discount_amount'] ?? 0,
                    'total_price' => $item['total_price']
                ];
                $db->insert('invoice_items', $itemData);
            }
            
            $db->commit();
            
            return ['success' => true, 'invoice_id' => $invoiceId];
            
        } catch (Exception $e) {
            $db->rollback();
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }
    
    public static function addPayment($invoiceId, $amount, $paymentDate = null, $method = 'bank_transfer', $reference = '') {
        $db = db();
        
        try {
            $db->beginTransaction();
            
            $invoice = self::getById($invoiceId);
            if (!$invoice) {
                throw new Exception('Rechnung nicht gefunden.');
            }
            if (($invoice['status'] ?? '') === 'cancelled') {
                throw new Exception('Stornierte Rechnungen können keine Zahlungen erhalten.');
            }

            $paymentData = [
                'invoice_id' => $invoiceId,
                'amount' => $amount,
                'payment_date' => $paymentDate ?? date('Y-m-d'),
                'payment_method' => $method,
                'reference' => $reference
            ];
            
            $db->insert('payments', $paymentData);
            
            // Aktualisiere Rechnung
            $newPaidAmount = $invoice['paid_amount'] + $amount;
            $newStatus = $newPaidAmount >= $invoice['total_amount'] ? 'paid' : 'partially_paid';
            
            $updateData = [
                'paid_amount' => $newPaidAmount,
                'status' => $newStatus
            ];

            // Sobald bezahlt und noch Entwurfsnummer vorhanden: echte Rechnungsnummer vergeben.
            if (in_array($newStatus, ['paid', 'partially_paid'], true)
                && self::isDraftInvoiceNumber($invoice['invoice_number'] ?? null)) {
                $updateData['invoice_number'] = self::generateInvoiceNumber();
            }
            
            if ($newStatus === 'paid') {
                $updateData['paid_date'] = $paymentDate ?? date('Y-m-d');
            }
            
            $db->update('invoices', $updateData, 'id = ?', [$invoiceId]);
            
            $db->commit();
            
            return ['success' => true, 'message' => 'Zahlung erfolgreich erfasst.'];
            
        } catch (Exception $e) {
            $db->rollback();
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    public static function addPaymentWithSkonto($invoiceId, $actualAmount, $paymentDate = null, $method = 'bank_transfer', $reference = '', $skontoPercent = null) {
        $db = db();
        try {
            $db->beginTransaction();
            $invoice = self::getById($invoiceId);
            if (!$invoice) {
                throw new Exception('Rechnung nicht gefunden.');
            }
            if (($invoice['status'] ?? '') === 'cancelled') {
                throw new Exception('Stornierte Rechnungen können keine Zahlungen erhalten.');
            }

            $openAmount = max(0, floatval($invoice['total_amount']) - floatval($invoice['paid_amount']));
            $actualAmount = floatval($actualAmount);
            if ($actualAmount <= 0) {
                throw new Exception('Ungültiger Zahlbetrag.');
            }
            if ($actualAmount > $openAmount + 0.01) {
                throw new Exception('Der Zahlbetrag ist höher als der offene Betrag.');
            }

            $skontoAmount = round($openAmount - $actualAmount, 2);
            if ($skontoAmount <= 0) {
                throw new Exception('Kein Skontoabzug erkannt. Bitte normale Zahlung verwenden.');
            }

            if ($skontoPercent === null || $skontoPercent === '') {
                $skontoPercent = $openAmount > 0 ? ($skontoAmount / $openAmount) * 100 : 0;
            }
            $skontoPercent = round(floatval($skontoPercent), 2);

            $paymentDate = $paymentDate ?? date('Y-m-d');
            $paymentData = [
                'invoice_id' => $invoiceId,
                'amount' => $actualAmount,
                'payment_date' => $paymentDate,
                'payment_method' => $method,
                'reference' => trim((string)$reference)
            ];
            $db->insert('payments', $paymentData);

            $skontoNote = 'Skontoabzug bei Zahlung am ' . date('d.m.Y', strtotime($paymentDate))
                . ': ' . number_format($skontoPercent, 2, ',', '.') . '% = '
                . number_format($skontoAmount, 2, ',', '.') . ' €.';
            $existingInternal = trim((string)($invoice['internal_notes'] ?? ''));
            $newInternal = $existingInternal === '' ? $skontoNote : ($existingInternal . "\n\n" . $skontoNote);

            $db->update('invoices', [
                'paid_amount' => floatval($invoice['total_amount']),
                'status' => 'paid',
                'paid_date' => $paymentDate,
                'skonto_percent' => $skontoPercent,
                'skonto_amount' => $skontoAmount,
                'skonto_paid_amount' => $actualAmount,
                'skonto_payment_date' => $paymentDate,
                'internal_notes' => $newInternal,
                // Auch bei Skontozahlung: Entwurfsnummer immer auf echte Rechnungsnummer umstellen.
                'invoice_number' => (self::isDraftInvoiceNumber($invoice['invoice_number'] ?? null))
                    ? self::generateInvoiceNumber()
                    : ($invoice['invoice_number'] ?? null)
            ], 'id = ?', [$invoiceId]);

            $db->commit();
            return [
                'success' => true,
                'message' => 'Zahlung mit Skonto erfolgreich erfasst.',
                'skonto_amount' => $skontoAmount,
                'skonto_percent' => $skontoPercent
            ];
        } catch (Exception $e) {
            $db->rollback();
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }
    
    public static function getItems($invoiceId) {
        return db()->fetchAll(
            "SELECT * FROM invoice_items WHERE invoice_id = ? ORDER BY position",
            [$invoiceId]
        );
    }
    
    public static function getPayments($invoiceId) {
        return db()->fetchAll(
            "SELECT * FROM payments WHERE invoice_id = ? ORDER BY payment_date DESC",
            [$invoiceId]
        );
    }
    
    private static function calculateTotals($items, $discountPercent, $taxRate) {
        $subtotal = 0;
        
        foreach ($items as $item) {
            $type = self::sanitizeItemType($item['item_type'] ?? 'normal');
            if ($type === 'normal') {
                $subtotal += floatval($item['total_price'] ?? 0);
            }
        }
        
        $discountAmount = $subtotal * ($discountPercent / 100);
        $netAmount = $subtotal - $discountAmount;
        $taxAmount = $netAmount * ($taxRate / 100);
        $totalAmount = $netAmount + $taxAmount;
        
        return [
            'subtotal' => $subtotal,
            'discount_amount' => $discountAmount,
            'tax_amount' => $taxAmount,
            'total_amount' => $totalAmount
        ];
    }
    
    public static function checkOverdue() {
        $db = db();
        
        // Markiere überfällige Rechnungen
        $db->query(
            "UPDATE invoices SET status = 'overdue' 
             WHERE status IN ('sent', 'partially_paid') AND due_date < CURDATE()"
        );
        
        return $db->fetchAll(
            "SELECT i.*, c.company_name, c.first_name, c.last_name, c.email,
                    DATEDIFF(CURDATE(), i.due_date) as days_overdue
             FROM invoices i 
             JOIN customers c ON i.customer_id = c.id 
             WHERE i.status = 'overdue'
             ORDER BY i.due_date ASC"
        );
    }
    
    /**
     * Auftrag in Rechnung umwandeln
     */
    public static function getOpenOrderItemsForInvoicing($orderId) {
        $db = db();
        $allItems = $db->fetchAll(
            "SELECT * FROM order_items WHERE order_id = ? ORDER BY position",
            [$orderId]
        );

        if (empty($allItems)) {
            return [];
        }

        $billedRows = $db->fetchAll(
            "SELECT DISTINCT ii.position
             FROM invoices i
             INNER JOIN invoice_items ii ON ii.invoice_id = i.id
             WHERE i.order_id = ?
               AND i.status != 'cancelled'",
            [$orderId]
        );
        $billedPositions = [];
        foreach ($billedRows as $row) {
            $billedPositions[(int)($row['position'] ?? 0)] = true;
        }

        $openItems = [];
        foreach ($allItems as $item) {
            $pos = (int)($item['position'] ?? 0);
            if ($pos <= 0 || isset($billedPositions[$pos])) {
                continue;
            }
            $openItems[] = $item;
        }

        return $openItems;
    }

    public static function getBilledOrderItemsForInvoicing($orderId) {
        $db = db();
        return $db->fetchAll(
            "SELECT oi.*, i.id AS invoice_id, i.invoice_number, i.invoice_type, i.status AS invoice_status
             FROM order_items oi
             INNER JOIN invoice_items ii ON ii.position = oi.position
             INNER JOIN invoices i ON i.id = ii.invoice_id
             WHERE oi.order_id = ?
               AND i.order_id = ?
               AND i.status != 'cancelled'
             ORDER BY oi.position, i.created_at ASC",
            [$orderId, $orderId]
        );
    }

    public static function createFromOrder($orderId, $invoiceType = 'standard', $partialAmount = null, $selectedOrderItemIds = [], $partialMethod = 'items', $downPaymentPercent = null, $downPaymentMethod = 'amount') {
        $db = db();
        
        try {
            $db->beginTransaction();
            
            // Auftrag laden
            $order = $db->fetchOne("SELECT * FROM orders WHERE id = ?", [$orderId]);
            if (!$order) {
                throw new Exception('Auftrag nicht gefunden.');
            }
            
            // Prüfe ob bereits eine Schlussrechnung existiert
            if ($invoiceType === 'final') {
                $existingFinal = $db->fetchOne(
                    "SELECT id FROM invoices WHERE order_id = ? AND invoice_type = 'final'",
                    [$orderId]
                );
                if ($existingFinal) {
                    throw new Exception('Für diesen Auftrag existiert bereits eine Schlussrechnung.');
                }
            }
            
            // Bereits berechnete Beträge ermitteln
            $invoicedAmount = $db->fetchOne(
                "SELECT COALESCE(SUM(total_amount), 0) as total FROM invoices WHERE order_id = ? AND status != 'cancelled'",
                [$orderId]
            );
            $alreadyInvoiced = floatval($invoicedAmount['total'] ?? 0);
            
            // Auftragspositionen laden
            $orderItems = $db->fetchAll("SELECT * FROM order_items WHERE order_id = ? ORDER BY position", [$orderId]);
            $openOrderItems = self::getOpenOrderItemsForInvoicing($orderId);
            
            // Anzahl der bestehenden Teilrechnungen ermitteln
            $partialCount = $db->fetchOne(
                "SELECT COUNT(*) as count FROM invoices WHERE order_id = ? AND invoice_type = 'partial' AND status != 'cancelled'",
                [$orderId]
            );
            $partialInvoiceNumber = intval($partialCount['count'] ?? 0) + 1;
            $downPaymentCount = $db->fetchOne(
                "SELECT COUNT(*) as count FROM invoices WHERE order_id = ? AND invoice_type = 'down_payment' AND status != 'cancelled'",
                [$orderId]
            );
            $downPaymentNumber = intval($downPaymentCount['count'] ?? 0) + 1;
            
            // Entwurf beim Erstellen aus Auftrag: keine produktive Rechnungsnummer ziehen
            $invoiceNumber = self::generateDraftInvoiceNumber();
            
            // Null-Werte sicher behandeln
            $orderTotal = floatval($order['total_amount'] ?? 0);
            $orderSubtotal = floatval($order['subtotal'] ?? 0);
            $orderDiscountPercent = floatval($order['discount_percent'] ?? 0);
            $orderDiscountAmount = floatval($order['discount_amount'] ?? 0);
            $orderTaxRate = floatval($order['tax_rate'] ?? 20);
            $orderTaxAmount = floatval($order['tax_amount'] ?? 0);
            
            // Titel basierend auf Rechnungstyp
            $orderNumber = $order['order_number'] ?? 'Unbekannt';
            if ($invoiceType === 'partial') {
                $title = $partialInvoiceNumber . '. Teilrechnung zu Auftrag ' . $orderNumber;
            } elseif ($invoiceType === 'down_payment') {
                $title = 'Anzahlungsrechnung';
            } elseif ($invoiceType === 'final') {
                $title = 'Schlussrechnung zu Auftrag ' . $orderNumber;
            } else {
                $title = 'Rechnung zu Auftrag ' . $orderNumber;
            }
            
            // Rechnungsdaten vorbereiten
            $invoiceData = [
                'invoice_number' => $invoiceNumber,
                'customer_id' => $order['customer_id'],
                'order_id' => $orderId,
                'project_id' => $order['project_id'] ?? null,
                'user_id' => $_SESSION['user_id'] ?? null,
                'invoice_type' => $invoiceType,
                'partial_invoice_number' => ($invoiceType === 'partial') ? $partialInvoiceNumber : (($invoiceType === 'down_payment') ? $downPaymentNumber : 0),
                'title' => $title,
                'description' => $order['description'] ?? null,
                'status' => 'draft',
                'invoice_date' => date('Y-m-d'),
                'due_date' => date('Y-m-d', strtotime('+14 days')),
                'service_period_from' => $order['start_date'] ?? null,
                'service_period_to' => $order['end_date'] ?? null,
                'tax_rate' => $orderTaxRate,
                'notes' => $order['notes'] ?? null,
                'internal_notes' => $order['internal_notes'] ?? null
            ];
            
            $billingMode = Settings::getInvoiceBillingMode();

            // Teilrechnung: freier Betrag (modusunabhängig)
            if (($invoiceType === 'partial' && $partialMethod === 'amount') || $invoiceType === 'down_payment') {
                if ($invoiceType === 'down_payment' && $downPaymentMethod === 'percent') {
                    if ($downPaymentPercent === null || $downPaymentPercent <= 0 || $downPaymentPercent > 100) {
                        throw new Exception('Bitte einen gültigen Prozentsatz für die Anzahlungsrechnung eingeben (0,01 - 100).');
                    }
                    $partialAmount = ($orderTotal * $downPaymentPercent) / 100;
                }
                if ($partialAmount <= 0) {
                    throw new Exception($invoiceType === 'down_payment'
                        ? 'Bitte einen gültigen Anzahlungsbetrag eingeben.'
                        : 'Bitte einen gültigen Teilbetrag eingeben.');
                }
                $remainingAmount = $orderTotal - $alreadyInvoiced;
                if ($partialAmount > $remainingAmount) {
                    throw new Exception($invoiceType === 'down_payment'
                        ? 'Der Anzahlungsbetrag ist höher als der verbleibende Restbetrag.'
                        : 'Der Teilbetrag ist höher als der verbleibende Restbetrag.');
                }

                $orderDateText = !empty($order['order_date'])
                    ? date('d.m.Y', strtotime($order['order_date']))
                    : date('d.m.Y');
                $lineDescription = ($invoiceType === 'down_payment'
                    ? ($downPaymentMethod === 'percent'
                        ? number_format((float)$downPaymentPercent, 2, ',', '.') . '% Anzahlung zu Auftrag '
                        : 'Anzahlungsbetrag zu Auftrag ')
                    : 'Teilbetrag zu Auftrag ') . $orderNumber . ' vom ' . $orderDateText;

                // Netto-Basis für die spätere Gesamtberechnung (Rabatt/MwSt. der Rechnung bleiben aktiv)
                $discountFactor = max(0, 1 - ($orderDiscountPercent / 100));
                $taxFactor = 1 + ($orderTaxRate / 100);
                $grossFactor = $discountFactor * $taxFactor;
                $netLineTotal = $grossFactor > 0 ? ($partialAmount / $grossFactor) : $partialAmount;

                $invoiceItems = [[
                    'position' => 1,
                    'item_type' => 'normal',
                    'description' => $lineDescription,
                    'quantity' => 1,
                    'unit' => 'Pauschal',
                    'unit_price' => $netLineTotal,
                    'discount_percent' => 0,
                    'discount_amount' => 0,
                    'total_price' => $netLineTotal
                ]];
            }
            // Teilrechnung: je nach Modus
            elseif ($invoiceType === 'partial' && $billingMode === 'legacy') {
                if ($partialAmount <= 0) {
                    throw new Exception('Bitte einen gültigen Teilbetrag eingeben.');
                }
                $percentage = $orderTotal > 0 ? min(100, ($partialAmount / $orderTotal) * 100) : 0;
                $invoiceItems = [];
                foreach ($orderItems as $item) {
                    $itemTotal = floatval($item['total_price'] ?? 0);
                    $itemUnitPrice = floatval($item['unit_price'] ?? 0);
                    $invoiceItems[] = [
                        'position' => $item['position'] ?? 1,
                        'item_type' => $item['item_type'] ?? 'normal',
                        'description' => ($item['description'] ?? 'Position') . ' (Teilrechnung: ' . round($percentage, 0) . '%)',
                        'quantity' => floatval($item['quantity'] ?? 1),
                        'unit' => $item['unit'] ?? 'Stk',
                        'unit_price' => $itemUnitPrice * ($percentage / 100),
                        'discount_percent' => floatval($item['discount_percent'] ?? 0),
                        'discount_amount' => floatval($item['discount_amount'] ?? 0) * ($percentage / 100),
                        'total_price' => $itemTotal * ($percentage / 100)
                    ];
                }
            } elseif ($invoiceType === 'partial') {
                $selectedIds = array_values(array_unique(array_filter(array_map('intval', (array)$selectedOrderItemIds))));
                if (empty($selectedIds)) {
                    throw new Exception('Bitte mindestens eine Position für die Teilrechnung auswählen.');
                }

                $openById = [];
                foreach ($openOrderItems as $item) {
                    $openById[(int)($item['id'] ?? 0)] = $item;
                }

                $selectedItems = [];
                foreach ($selectedIds as $itemId) {
                    if (!isset($openById[$itemId])) {
                        throw new Exception('Eine ausgewählte Position ist nicht mehr offen oder ungültig.');
                    }
                    $selectedItems[] = $openById[$itemId];
                }

                $invoiceItems = [];
                foreach ($selectedItems as $item) {
                    $invoiceItems[] = [
                        'position' => $item['position'] ?? 1,
                        'item_type' => $item['item_type'] ?? 'normal',
                        'description' => $item['description'] ?? 'Position',
                        'quantity' => floatval($item['quantity'] ?? 1),
                        'unit' => $item['unit'] ?? 'Stk',
                        'unit_price' => floatval($item['unit_price'] ?? 0),
                        'discount_percent' => floatval($item['discount_percent'] ?? 0),
                        'discount_amount' => floatval($item['discount_amount'] ?? 0),
                        'total_price' => floatval($item['total_price'] ?? 0)
                    ];
                }
            } 
            // Schlussrechnung: je nach Modus
            elseif ($invoiceType === 'final' && $billingMode === 'legacy') {
                $remainingAmount = $orderTotal - $alreadyInvoiced;
                if ($remainingAmount <= 0) {
                    throw new Exception('Es ist kein Restbetrag mehr offen.');
                }
                $percentage = $orderTotal > 0 ? ($remainingAmount / $orderTotal) * 100 : 0;

                $partialInvoices = $db->fetchAll(
                    "SELECT invoice_number, total_amount FROM invoices WHERE order_id = ? AND invoice_type IN ('partial','down_payment') AND status != 'cancelled' ORDER BY created_at",
                    [$orderId]
                );
                $paymentNote = '';
                if (!empty($partialInvoices)) {
                    $paymentNote = "Bereits geleistete Teilzahlungen/Anzahlungen:\n";
                    foreach ($partialInvoices as $idx => $partial) {
                        $paymentNote .= ($idx + 1) . ". Rechnung " . $partial['invoice_number'] . ": " . number_format($partial['total_amount'], 2, ',', '.') . " €\n";
                    }
                    $paymentNote .= "Gesamte bereits geleistete Zahlungen: " . number_format($alreadyInvoiced, 2, ',', '.') . " €\n";
                    $paymentNote .= "Restbetrag (diese Rechnung): " . number_format($remainingAmount, 2, ',', '.') . " €";
                }
                $invoiceData['internal_notes'] = $paymentNote;

                $invoiceItems = [];
                foreach ($orderItems as $item) {
                    $itemTotal = floatval($item['total_price'] ?? 0);
                    $itemUnitPrice = floatval($item['unit_price'] ?? 0);
                    $invoiceItems[] = [
                        'position' => $item['position'] ?? 1,
                        'item_type' => $item['item_type'] ?? 'normal',
                        'description' => ($item['description'] ?? 'Position') . ' (Schlussrechnung)',
                        'quantity' => floatval($item['quantity'] ?? 1),
                        'unit' => $item['unit'] ?? 'Stk',
                        'unit_price' => $itemUnitPrice * ($percentage / 100),
                        'discount_percent' => floatval($item['discount_percent'] ?? 0),
                        'discount_amount' => floatval($item['discount_amount'] ?? 0) * ($percentage / 100),
                        'total_price' => $itemTotal * ($percentage / 100)
                    ];
                }
            }
            // Bei Schlussrechnung: Alle offenen Positionen übernehmen
            elseif ($invoiceType === 'final') {
                if (empty($openOrderItems)) {
                    throw new Exception('Es sind keine offenen Positionen mehr für eine Schlussrechnung vorhanden.');
                }
                $remainingAmount = $orderTotal - $alreadyInvoiced;
                if ($remainingAmount <= 0) {
                    throw new Exception('Es ist kein Restbetrag mehr offen.');
                }
                
                // Hinweis auf bereits geleistete Teilzahlungen
                $partialInvoices = $db->fetchAll(
                    "SELECT invoice_number, total_amount FROM invoices WHERE order_id = ? AND invoice_type IN ('partial','down_payment') AND status != 'cancelled' ORDER BY created_at",
                    [$orderId]
                );
                
                $paymentNote = '';
                if (!empty($partialInvoices)) {
                    $paymentNote = "Bereits geleistete Teilzahlungen/Anzahlungen:\n";
                    foreach ($partialInvoices as $idx => $partial) {
                        $paymentNote .= ($idx + 1) . ". Rechnung " . $partial['invoice_number'] . ": " . number_format($partial['total_amount'], 2, ',', '.') . " €\n";
                    }
                    $paymentNote .= "Gesamte bereits geleistete Zahlungen: " . number_format($alreadyInvoiced, 2, ',', '.') . " €\n";
                }
                
                $invoiceData['internal_notes'] = $paymentNote;
                
                // Offene Positionen vollständig übernehmen
                $invoiceItems = [];
                foreach ($openOrderItems as $item) {
                    $invoiceItems[] = [
                        'position' => $item['position'] ?? 1,
                        'item_type' => $item['item_type'] ?? 'normal',
                        'description' => $item['description'] ?? 'Position',
                        'quantity' => floatval($item['quantity'] ?? 1),
                        'unit' => $item['unit'] ?? 'Stk',
                        'unit_price' => floatval($item['unit_price'] ?? 0),
                        'discount_percent' => floatval($item['discount_percent'] ?? 0),
                        'discount_amount' => floatval($item['discount_amount'] ?? 0),
                        'total_price' => floatval($item['total_price'] ?? 0)
                    ];
                }

                // Wenn bereits freie Teilbeträge verrechnet wurden, offene Positionen anteilig auf Restbetrag reduzieren.
                $openSubtotal = 0;
                foreach ($invoiceItems as $it) {
                    $itType = self::sanitizeItemType($it['item_type'] ?? 'normal');
                    if ($itType === 'normal') {
                        $openSubtotal += floatval($it['total_price'] ?? 0);
                    }
                }
                $openGross = ($openSubtotal * (1 - ($orderDiscountPercent / 100))) * (1 + ($orderTaxRate / 100));
                if ($openGross > 0 && $remainingAmount < ($openGross - 0.01)) {
                    $ratio = max(0, $remainingAmount / $openGross);
                    foreach ($invoiceItems as &$it) {
                        $itType = self::sanitizeItemType($it['item_type'] ?? 'normal');
                        if ($itType !== 'normal') {
                            continue;
                        }
                        $it['unit_price'] = floatval($it['unit_price'] ?? 0) * $ratio;
                        $it['total_price'] = floatval($it['total_price'] ?? 0) * $ratio;
                        $it['description'] = ($it['description'] ?? 'Position') . ' (anteilig Schlussrechnung)';
                    }
                    unset($it);
                }
            }
            // Standard: Vollständige Rechnung
            else {
                $invoiceData['subtotal'] = $orderSubtotal;
                $invoiceData['discount_percent'] = $orderDiscountPercent;
                $invoiceData['discount_amount'] = $orderDiscountAmount;
                $invoiceData['tax_amount'] = $orderTaxAmount;
                $invoiceData['total_amount'] = $orderTotal;
                
                // Positionen kopieren
                $invoiceItems = [];
                foreach ($orderItems as $item) {
                    $invoiceItems[] = [
                        'position' => $item['position'] ?? 1,
                        'item_type' => $item['item_type'] ?? 'normal',
                        'description' => $item['description'] ?? 'Position',
                        'quantity' => floatval($item['quantity'] ?? 1),
                        'unit' => $item['unit'] ?? 'Stk',
                        'unit_price' => floatval($item['unit_price'] ?? 0),
                        'discount_percent' => floatval($item['discount_percent'] ?? 0),
                        'discount_amount' => floatval($item['discount_amount'] ?? 0),
                        'total_price' => floatval($item['total_price'] ?? 0)
                    ];
                }
            }
            
            // Rechnung direkt erstellen (nicht über self::create() aufrufen, da dies eine eigene Transaktion startet)
            $nullIfEmpty = function($value) {
                return (isset($value) && $value !== '') ? $value : null;
            };
            
            $invoiceData['status'] = 'draft';
            $invoiceData['invoice_number'] = self::generateDraftInvoiceNumber();
            
            // Summen neu berechnen für die Positionen
            $subtotal = 0;
            foreach ($invoiceItems as $item) {
                $type = self::sanitizeItemType($item['item_type'] ?? 'normal');
                if ($type === 'normal') {
                    $subtotal += floatval($item['total_price'] ?? 0);
                }
            }
            $discountAmount = $subtotal * ($invoiceData['discount_percent'] / 100);
            $netAmount = $subtotal - $discountAmount;
            $taxAmount = $netAmount * ($invoiceData['tax_rate'] / 100);
            $totalAmount = $netAmount + $taxAmount;
            
            $finalInvoiceData = [
                'invoice_number' => $invoiceData['invoice_number'],
                'customer_id' => $invoiceData['customer_id'],
                'order_id' => $nullIfEmpty($invoiceData['order_id'] ?? null),
                'project_id' => $nullIfEmpty($invoiceData['project_id'] ?? null),
                'user_id' => $nullIfEmpty($invoiceData['user_id'] ?? null),
                'invoice_type' => $nullIfEmpty($invoiceData['invoice_type'] ?? 'standard'),
                'partial_invoice_number' => $invoiceData['partial_invoice_number'] ?? 0,
                'reference_invoice_id' => $nullIfEmpty($invoiceData['reference_invoice_id'] ?? null),
                'title' => $nullIfEmpty($invoiceData['title'] ?? null),
                'description' => $nullIfEmpty($invoiceData['description'] ?? null),
                'status' => $nullIfEmpty($invoiceData['status'] ?? 'draft'),
                'invoice_date' => $nullIfEmpty($invoiceData['invoice_date'] ?? date('Y-m-d')),
                'due_date' => $nullIfEmpty($invoiceData['due_date'] ?? date('Y-m-d', strtotime('+14 days'))),
                'service_period_from' => $nullIfEmpty($invoiceData['service_period_from'] ?? null),
                'service_period_to' => $nullIfEmpty($invoiceData['service_period_to'] ?? null),
                'subtotal' => $subtotal,
                'discount_percent' => $invoiceData['discount_percent'] ?? 0,
                'discount_amount' => $discountAmount,
                'tax_rate' => $invoiceData['tax_rate'] ?? 20,
                'tax_amount' => $taxAmount,
                'total_amount' => $totalAmount,
                'paid_amount' => 0,
                'notes' => $nullIfEmpty($invoiceData['notes'] ?? null),
                'internal_notes' => $nullIfEmpty($invoiceData['internal_notes'] ?? null)
            ];
            
            $invoiceId = $db->insert('invoices', $finalInvoiceData);
            
            foreach ($invoiceItems as $item) {
                $itemData = [
                    'invoice_id' => $invoiceId,
                    'position' => $item['position'],
                    'item_type' => self::sanitizeItemType($item['item_type'] ?? 'normal'),
                    'description' => $item['description'],
                    'quantity' => $item['quantity'],
                    'unit' => $item['unit'] ?? 'Stk',
                    'unit_price' => $item['unit_price'],
                    'discount_percent' => $item['discount_percent'] ?? 0,
                    'discount_amount' => $item['discount_amount'] ?? 0,
                    'total_price' => $item['total_price']
                ];
                $db->insert('invoice_items', $itemData);
            }
            
            $db->commit();
            
            return [
                'success' => true, 
                'invoice_id' => $invoiceId,
                'message' => 'Rechnung erfolgreich erstellt.'
            ];
            
        } catch (Exception $e) {
            $db->rollback();
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }
    
    /**
     * Teilrechnungen zu einem Auftrag laden (für Schlussrechnung)
     */
    public static function getPartialInvoicesByOrder($orderId, $excludeInvoiceId = null) {
        $sql = "SELECT * FROM invoices 
                WHERE order_id = ? 
                AND invoice_type IN ('partial', 'down_payment') 
                AND status != 'cancelled'";
        $params = [$orderId];

        if ($excludeInvoiceId) {
            $sql .= " AND id != ?";
            $params[] = $excludeInvoiceId;
        }

        $sql .= " ORDER BY invoice_date ASC, created_at ASC";

        return db()->fetchAll($sql, $params);
    }

    /**
     * Rechnungsübersicht für einen Auftrag
     */
    public static function getInvoicesByOrder($orderId) {
        $db = db();
        
        $invoices = $db->fetchAll(
            "SELECT * FROM invoices WHERE order_id = ? AND status != 'cancelled' ORDER BY created_at",
            [$orderId]
        );
        
        $totalInvoiced = 0;
        foreach ($invoices as $invoice) {
            $totalInvoiced += $invoice['total_amount'];
        }
        
        return [
            'invoices' => $invoices,
            'total_invoiced' => $totalInvoiced
        ];
    }
    
    public static function update($id, $data, $items) {
        $db = db();
        
        try {
            $db->beginTransaction();
            
            $nullIfEmpty = function($value) {
                return (isset($value) && $value !== '') ? $value : null;
            };
            
            // Prüfen ob Rechnung existiert
            $invoice = $db->fetchOne("SELECT * FROM invoices WHERE id = ?", [$id]);
            if (!$invoice) {
                throw new Exception('Rechnung nicht gefunden.');
            }
            
            // Nur Entwürfe und versendete Rechnungen können bearbeitet werden
            if (!in_array($invoice['status'], ['draft', 'sent'])) {
                throw new Exception('Nur Entwürfe und versendete Rechnungen können bearbeitet werden.');
            }

            $newStatus = (string)($data['status'] ?? $invoice['status'] ?? 'draft');
            if (!in_array($newStatus, ['draft', 'sent', 'paid', 'partially_paid', 'overdue', 'cancelled'], true)) {
                $newStatus = 'draft';
            }
            
            // Summen berechnen
            $subtotal = 0;
            foreach ($items as $item) {
                $type = self::sanitizeItemType($item['item_type'] ?? 'normal');
                if ($type === 'normal') {
                    $subtotal += floatval($item['total_price'] ?? 0);
                }
            }
            $discountPercent = floatval($data['discount_percent'] ?? 0);
            $discountAmount = $subtotal * ($discountPercent / 100);
            $taxRate = floatval($data['tax_rate'] ?? 20);
            $netAmount = $subtotal - $discountAmount;
            $taxAmount = $netAmount * ($taxRate / 100);
            $totalAmount = $netAmount + $taxAmount;
            
            $invoiceData = [
                'customer_id' => $data['customer_id'],
                'order_id' => $nullIfEmpty($data['order_id'] ?? null),
                'project_id' => $nullIfEmpty($data['project_id'] ?? null),
                'payment_term_id' => $nullIfEmpty($data['payment_term_id'] ?? null),
                'title' => $nullIfEmpty($data['title'] ?? null),
                'description' => $nullIfEmpty($data['description'] ?? null),
                'invoice_date' => $nullIfEmpty($data['invoice_date'] ?? null),
                'due_date' => $nullIfEmpty($data['due_date'] ?? null),
                'service_period_from' => $nullIfEmpty($data['service_period_from'] ?? null),
                'service_period_to' => $nullIfEmpty($data['service_period_to'] ?? null),
                'subtotal' => $subtotal,
                'discount_percent' => $discountPercent,
                'discount_amount' => $discountAmount,
                'tax_rate' => $taxRate,
                'tax_amount' => $taxAmount,
                'total_amount' => $totalAmount,
                'notes' => $nullIfEmpty($data['notes'] ?? null),
                'internal_notes' => $nullIfEmpty($data['internal_notes'] ?? null)
            ];

            $invoiceData['status'] = $newStatus;
            $invoiceData['invoice_number'] = self::resolveInvoiceNumberForSave($data, $invoice, $newStatus);
            
            $db->update('invoices', $invoiceData, "id = ?", [$id]);
            
            // Alte Positionen löschen
            $db->delete('invoice_items', "invoice_id = ?", [$id]);
            
            // Neue Positionen speichern
            foreach ($items as $item) {
                $itemData = [
                    'invoice_id' => $id,
                    'position' => intval($item['position'] ?? 1),
                    'item_type' => self::sanitizeItemType($item['item_type'] ?? 'normal'),
                    'description' => $item['description'] ?? 'Position',
                    'quantity' => floatval($item['quantity'] ?? 1),
                    'unit' => $item['unit'] ?? 'Stk',
                    'unit_price' => floatval($item['unit_price'] ?? 0),
                    'discount_percent' => floatval($item['discount_percent'] ?? 0),
                    'discount_amount' => floatval($item['discount_amount'] ?? 0),
                    'total_price' => floatval($item['total_price'] ?? 0)
                ];
                $db->insert('invoice_items', $itemData);
            }
            
            $db->commit();
            
            return ['success' => true, 'message' => 'Rechnung aktualisiert'];
            
        } catch (Exception $e) {
            $db->rollback();
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }
    
    /**
     * Rechnung als versendet markieren (inkl. echter Rechnungsnummer bei Entwurf).
     */
    public static function markAsSent(int $id): array
    {
        $invoice = db()->fetchOne('SELECT * FROM invoices WHERE id = ?', [$id]);
        if (!$invoice) {
            return ['success' => false, 'message' => 'Rechnung nicht gefunden.'];
        }
        $update = ['status' => 'sent'];
        if (self::isDraftInvoiceNumber($invoice['invoice_number'] ?? null)) {
            $update['invoice_number'] = self::generateInvoiceNumber();
        }
        db()->update('invoices', $update, 'id = ?', [$id]);
        return ['success' => true];
    }

    /**
     * Rechnung stornieren (nur ohne eingegangene Zahlungen).
     */
    public static function cancel($id, $reason = null) {
        $db = db();

        $invoice = $db->fetchOne("SELECT * FROM invoices WHERE id = ?", [$id]);
        if (!$invoice) {
            return ['success' => false, 'message' => 'Rechnung nicht gefunden.'];
        }
        if ($invoice['status'] === 'cancelled') {
            return ['success' => false, 'message' => 'Rechnung ist bereits storniert.'];
        }
        if (floatval($invoice['paid_amount'] ?? 0) > 0) {
            return [
                'success' => false,
                'message' => 'Rechnungen mit Zahlungseingängen können nicht storniert werden. Bitte eine Gutschrift erstellen.'
            ];
        }

        $note = trim((string)($reason ?? ''));
        $internal = (string)($invoice['internal_notes'] ?? '');
        $stamp = '[Stornierung ' . date('d.m.Y H:i') . ']';
        if ($note !== '') {
            $internal = ($internal !== '' ? $internal . "\n\n" : '') . $stamp . ' ' . $note;
        } else {
            $internal = ($internal !== '' ? $internal . "\n\n" : '') . $stamp;
        }

        $db->update('invoices', [
            'status' => 'cancelled',
            'internal_notes' => $internal
        ], 'id = ?', [$id]);

        return ['success' => true, 'message' => 'Rechnung wurde storniert.'];
    }

    public static function delete($id) {
        $db = db();
        
        try {
            $db->beginTransaction();
            
            // Prüfen ob Rechnung existiert
            $invoice = $db->fetchOne("SELECT * FROM invoices WHERE id = ?", [$id]);
            if (!$invoice) {
                throw new Exception('Rechnung nicht gefunden.');
            }
            
            // Positionen löschen
            $db->delete('invoice_items', "invoice_id = ?", [$id]);
            
            // Zahlungen löschen
            $db->delete('payments', "invoice_id = ?", [$id]);
            
            // Rechnung löschen
            $db->delete('invoices', "id = ?", [$id]);
            
            $db->commit();
            
            return ['success' => true, 'message' => 'Rechnung gelöscht'];
            
        } catch (Exception $e) {
            $db->rollback();
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }
}

?>