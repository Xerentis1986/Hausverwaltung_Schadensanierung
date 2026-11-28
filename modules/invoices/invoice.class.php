<?php
/**
 * Rechnungen Modul Klasse
 * CRM & ERP System
 */

require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../settings/settings.class.php';
require_once __DIR__ . '/../documents/document_address_helper.php';
require_once __DIR__ . '/../documents/document_line_items.php';

class Invoice {
    private static function sanitizeItemType($itemType) {
        return document_line_item_sanitize_type($itemType);
    }

    private static function lineArticleIdFromItem(array $item): ?int {
        if (!empty($item['article_id'])) {
            return (int)$item['article_id'];
        }
        if (!class_exists('Article')) {
            require_once __DIR__ . '/../articles/article.class.php';
        }
        $resolved = Article::resolveItemArticleId($item);
        return $resolved > 0 ? $resolved : null;
    }

    public static function hasSkonto($invoice) {
        return floatval($invoice['skonto_amount'] ?? 0) > 0;
    }

    /**
     * Gesamtbetrag einer Rechnungszeile/Rechnung brutto → Netto (über gespeicherten Steuersatz).
     */
    public static function totalAmountNet(array $invoiceRow) {
        $gross = floatval($invoiceRow['total_amount'] ?? 0);
        $tax = floatval($invoiceRow['tax_rate'] ?? 0);
        if (abs($tax) < 0.00001) {
            return $gross;
        }
        return $gross / (1 + $tax / 100);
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
        
        $orderSql = (isset($filters['order_sql']) && is_string($filters['order_sql']) && $filters['order_sql'] !== '')
            ? $filters['order_sql']
            : 'i.created_at DESC';
        $sql .= " ORDER BY {$orderSql} LIMIT ? OFFSET ?";
        $params[] = $limit;
        $params[] = $offset;
        
        return db()->fetchAll($sql, $params);
    }
    
    public static function getById($id) {
        $db = db();
        $extraCols = documentAddressCustomerJoinExtras($db);
        $row = $db->fetchOne(
            "SELECT i.*, c.company_name, c.salutation, c.first_name, c.last_name,
                    c.street, c.zip_code, c.city, c.country, c.email, c.phone, c.vat_id,
                    c.billing_street, c.billing_zip_code, c.billing_city, c.billing_country
                    {$extraCols},
                    u.first_name as user_first_name, u.last_name as user_last_name
             FROM invoices i
             JOIN customers c ON i.customer_id = c.id
             LEFT JOIN users u ON i.user_id = u.id
             WHERE i.id = ?",
            [$id]
        );
        if ($row) {
            $row = documentAddressMergeRowForDisplay($row);
        }
        return $row;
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

    /**
     * Manuelle Nummer aus dem Formular hat Vorrang; sonst automatische Vergabe wie bisher.
     */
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
            $invoiceData = array_merge($invoiceData, documentAddressExtractFromPost($data));
            
            $invoiceId = $db->insert('invoices', $invoiceData);
            
            foreach ($items as $item) {
                $itemData = [
                    'invoice_id' => $invoiceId,
                    'position' => $item['position'],
                    'item_type' => self::sanitizeItemType($item['item_type'] ?? 'normal'),
                    'outline_position' => document_line_item_outline_nullable($item),
                    'description' => $item['description'],
                    'quantity' => $item['quantity'],
                    'unit' => $item['unit'] ?? 'Stk',
                    'unit_price' => $item['unit_price'],
                    'discount_percent' => $item['discount_percent'] ?? 0,
                    'discount_amount' => $item['discount_amount'] ?? 0,
                    'total_price' => $item['total_price']
                ];
                if ($db->columnExists('invoice_items', 'article_id')) {
                    $itemData['article_id'] = self::lineArticleIdFromItem($item);
                }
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

            // Sobald bezahlt/teilbezahlt und noch Entwurfsnummer: echte Rechnungsnummer vergeben.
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
        require_once __DIR__ . '/../documents/document_line_items.php';
        return document_line_items_fetch_for_document('invoice_items', 'invoice_id', (int)$invoiceId);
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
     * Positionsnummern, die bereits auf einer Rechnung zu diesem Auftrag vorkommen (nicht storniert).
     *
     * @return array<int, true> Keys = Positionsnummer (nur > 0)
     */
    public static function getBilledOrderPositionsMap($orderId) {
        $db = db();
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
            $p = (int)($row['position'] ?? 0);
            if ($p > 0) {
                $billedPositions[$p] = true;
            }
        }
        return $billedPositions;
    }

    /**
     * Auftrag in Rechnung umwandeln
     */
    /**
     * Bereits fakturierte Menge je Auftragsposition (Summe über nicht stornierte Rechnungen).
     *
     * @return array<int,float> position => invoiced quantity
     */
    public static function getInvoicedQuantityByOrderPosition($orderId) {
        $db = db();
        $rows = $db->fetchAll(
            "SELECT oi.position, SUM(ii.quantity) AS invoiced_qty
             FROM invoice_items ii
             INNER JOIN invoices i ON i.id = ii.invoice_id
             INNER JOIN order_items oi ON oi.order_id = i.order_id
                AND oi.position = ii.position
                AND TRIM(oi.description) = TRIM(ii.description)
             WHERE i.order_id = ?
               AND i.status != 'cancelled'
               AND i.invoice_type IN ('partial', 'standard')
             GROUP BY oi.position",
            [(int)$orderId]
        );
        $map = [];
        foreach ($rows as $row) {
            $map[(int)($row['position'] ?? 0)] = (float)($row['invoiced_qty'] ?? 0);
        }
        return $map;
    }

    /** @param array<string,mixed> $item */
    private static function buildInvoiceLineFromOrderItem(array $item, float $invoiceQty) {
        $orderQty = (float)($item['quantity'] ?? 1);
        if ($orderQty <= 0) {
            $orderQty = 1;
        }
        $maxQty = (float)($item['remaining_quantity'] ?? $orderQty);
        $invoiceQty = max(0, min($invoiceQty, $maxQty));
        $factor = $invoiceQty / $orderQty;

        return [
            'position' => $item['position'] ?? 1,
            'item_type' => $item['item_type'] ?? 'normal',
            'outline_position' => document_line_item_outline_nullable($item),
            'article_id' => self::lineArticleIdFromItem($item),
            'description' => $item['description'] ?? 'Position',
            'quantity' => $invoiceQty,
            'unit' => $item['unit'] ?? 'Stk',
            'unit_price' => (float)($item['unit_price'] ?? 0),
            'discount_percent' => (float)($item['discount_percent'] ?? 0),
            'discount_amount' => (float)($item['discount_amount'] ?? 0) * $factor,
            'total_price' => (float)($item['total_price'] ?? 0) * $factor,
        ];
    }

    public static function getOpenOrderItemsForInvoicing($orderId) {
        $db = db();
        $allItems = $db->fetchAll(
            "SELECT * FROM order_items WHERE order_id = ? ORDER BY position ASC, id ASC",
            [$orderId]
        );

        if (empty($allItems)) {
            return [];
        }

        $invoicedQtyByPos = self::getInvoicedQuantityByOrderPosition($orderId);

        $openItems = [];
        foreach ($allItems as $item) {
            $pos = (int)($item['position'] ?? 0);
            if ($pos <= 0) {
                continue;
            }
            $orderQty = (float)($item['quantity'] ?? 0);
            $invoicedQty = (float)($invoicedQtyByPos[$pos] ?? 0);
            $remainingQty = $orderQty - $invoicedQty;
            if ($remainingQty <= 0.00001) {
                continue;
            }
            $factor = $orderQty > 0 ? ($remainingQty / $orderQty) : 1;
            $item['invoiced_quantity'] = $invoicedQty;
            $item['remaining_quantity'] = $remainingQty;
            $item['remaining_total_price'] = (float)($item['total_price'] ?? 0) * $factor;
            $openItems[] = $item;
        }

        return $openItems;
    }

    /** @return list<array<string,mixed>> */
    public static function getInvoicedLinesForOrder($orderId) {
        return db()->fetchAll(
            "SELECT ii.position, ii.description, ii.quantity, ii.unit, ii.total_price,
                    i.id AS invoice_id, i.invoice_number, i.invoice_type, i.invoice_date, i.status AS invoice_status,
                    oi.id AS order_item_id
             FROM invoices i
             INNER JOIN invoice_items ii ON ii.invoice_id = i.id
             LEFT JOIN order_items oi ON oi.order_id = i.order_id
                AND oi.position = ii.position
                AND TRIM(oi.description) = TRIM(ii.description)
             WHERE i.order_id = ?
               AND i.status != 'cancelled'
               AND i.invoice_type IN ('partial', 'down_payment', 'standard')
             ORDER BY i.created_at ASC, ii.position ASC, ii.id ASC",
            [(int)$orderId]
        );
    }

    public static function getBilledOrderItemsForInvoicing($orderId) {
        return self::getInvoicedLinesForOrder((int)$orderId);
    }

    /**
     * Abrechnungsstand eines Auftrags (Teil-, Anzahlungs-, Schlussrechnung).
     *
     * @return array<string,mixed>
     */
    public static function getOrderInvoicingSummary($orderId) {
        $orderId = (int)$orderId;
        $order = db()->fetchOne('SELECT * FROM orders WHERE id = ?', [$orderId]);
        $orderTotal = (float)($order['total_amount'] ?? 0);

        $invoices = db()->fetchAll(
            "SELECT * FROM invoices WHERE order_id = ? AND status != 'cancelled' ORDER BY created_at ASC, id ASC",
            [$orderId]
        );

        $totalInvoiced = 0.0;
        $prepaymentTotal = 0.0;
        $hasFinal = false;
        $hasPrepayments = false;
        $prepaymentCount = 0;

        foreach ($invoices as $invoice) {
            $amount = (float)($invoice['total_amount'] ?? 0);
            $totalInvoiced += $amount;
            $type = (string)($invoice['invoice_type'] ?? 'standard');
            if ($type === 'final') {
                $hasFinal = true;
            }
            if (in_array($type, ['partial', 'down_payment'], true)) {
                $prepaymentTotal += $amount;
                $hasPrepayments = true;
                $prepaymentCount++;
            }
        }

        $openOrderItems = self::getOpenOrderItemsForInvoicing($orderId);
        $invoicedLines = self::getInvoicedLinesForOrder($orderId);
        $remainingAmount = max(0, $orderTotal - $totalInvoiced);
        $deductionForFinal = $hasPrepayments ? $prepaymentTotal : $totalInvoiced;
        $remainingForFinal = max(0, $orderTotal - $deductionForFinal);

        $canCreateFinal = !$hasFinal && $remainingForFinal > 0.00001
            && ($hasPrepayments || $totalInvoiced > 0.00001);
        $canCreateAny = !$hasFinal && ($remainingAmount > 0.00001 || $canCreateFinal);

        return [
            'order_total' => $orderTotal,
            'invoices' => $invoices,
            'total_invoiced' => $totalInvoiced,
            'prepayment_total' => $prepaymentTotal,
            'prepayment_count' => $prepaymentCount,
            'remaining_amount' => $remainingAmount,
            'remaining_for_final' => $remainingForFinal,
            'has_final' => $hasFinal,
            'has_prepayments' => $hasPrepayments,
            'has_open_positions' => $openOrderItems !== [],
            'open_order_items' => $openOrderItems,
            'invoiced_lines' => $invoicedLines,
            'can_create_final' => $canCreateFinal,
            'can_create_any' => $canCreateAny,
        ];
    }

    public static function createFromOrder($orderId, $invoiceType = 'standard', $partialAmount = null, $selectedOrderItemIds = [], $partialMethod = 'items', $downPaymentPercent = null, $downPaymentMethod = 'amount', $selectedOrderItemQuantities = []) {
        $db = db();
        
        try {
            $db->beginTransaction();
            $finalRemainingGross = null;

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
            $orderItems = $db->fetchAll("SELECT * FROM order_items WHERE order_id = ? ORDER BY position ASC, id ASC", [$orderId]);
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
                'discount_percent' => $orderDiscountPercent,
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
                        'article_id' => self::lineArticleIdFromItem($item),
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

                $qtyMap = is_array($selectedOrderItemQuantities) ? $selectedOrderItemQuantities : [];
                $invoiceItems = [];
                foreach ($selectedItems as $item) {
                    $itemId = (int)($item['id'] ?? 0);
                    $maxQty = (float)($item['remaining_quantity'] ?? $item['quantity'] ?? 0);
                    $reqQty = array_key_exists($itemId, $qtyMap)
                        ? (float)$qtyMap[$itemId]
                        : $maxQty;
                    if ($reqQty <= 0) {
                        throw new Exception('Bitte für jede ausgewählte Position eine Menge größer 0 angeben.');
                    }
                    if ($reqQty > $maxQty + 0.0001) {
                        throw new Exception(
                            'Die gewählte Menge für Position ' . (int)($item['position'] ?? 0)
                            . ' übersteigt die offene Restmenge (' . number_format($maxQty, 2, ',', '.') . ').'
                        );
                    }
                    $invoiceItems[] = self::buildInvoiceLineFromOrderItem($item, $reqQty);
                }
                if ($invoiceItems === []) {
                    throw new Exception('Bitte mindestens eine Position mit Menge für die Teilrechnung auswählen.');
                }
            } 
            // Schlussrechnung: alle Auftragspositionen mit Originalbeträgen; Summe brutto = Auftrag − Teil-/Anzahlungsrechnungen
            elseif ($invoiceType === 'final') {
                $prepaymentCountRow = $db->fetchOne(
                    "SELECT COUNT(*) AS c FROM invoices WHERE order_id = ? AND status != 'cancelled' AND invoice_type IN ('partial', 'down_payment')",
                    [$orderId]
                );
                if ((int)($prepaymentCountRow['c'] ?? 0) === 0 && $alreadyInvoiced <= 0.00001) {
                    throw new Exception('Schlussrechnung erfordert zuvor mindestens eine Teil- oder Anzahlungsrechnung.');
                }

                $prepaymentsRow = $db->fetchOne(
                    "SELECT COALESCE(SUM(total_amount), 0) AS total FROM invoices WHERE order_id = ? AND status != 'cancelled' AND invoice_type IN ('partial', 'down_payment')",
                    [$orderId]
                );
                $prepaymentsGross = floatval($prepaymentsRow['total'] ?? 0);
                $remainingGross = $orderTotal - $prepaymentsGross;
                if ($remainingGross <= 0) {
                    throw new Exception('Es ist kein Restbetrag mehr offen.');
                }

                $partialInvoices = $db->fetchAll(
                    "SELECT invoice_number, total_amount, tax_rate FROM invoices WHERE order_id = ? AND invoice_type IN ('partial','down_payment') AND status != 'cancelled' ORDER BY created_at",
                    [$orderId]
                );

                $paymentNote = '';
                $paymentNote .= 'Auftragssumme brutto: ' . number_format($orderTotal, 2, ',', '.') . " €\n";
                if (!empty($partialInvoices)) {
                    $paymentNote .= "Bereits gestellte Teil-/Anzahlungsrechnungen:\n";
                    foreach ($partialInvoices as $idx => $partial) {
                        $netPi = self::totalAmountNet($partial);
                        $paymentNote .= ($idx + 1) . '. Rechnung ' . $partial['invoice_number']
                            . ': brutto ' . number_format((float)($partial['total_amount'] ?? 0), 2, ',', '.') . ' €'
                            . ', netto ' . number_format($netPi, 2, ',', '.') . " €\n";
                    }
                    $paymentNote .= 'Summe Teil-/Anzahlungen brutto: ' . number_format($prepaymentsGross, 2, ',', '.') . " €\n";
                }
                $paymentNote .= 'Restbetrag Schlussrechnung brutto: ' . number_format($remainingGross, 2, ',', '.') . " €\n";
                $invoiceData['internal_notes'] = $paymentNote;

                $invoiceItems = [];
                foreach ($orderItems as $item) {
                    $invoiceItems[] = [
                        'position' => $item['position'] ?? 1,
                        'item_type' => $item['item_type'] ?? 'normal',
                        'outline_position' => document_line_item_outline_nullable($item),
                        'article_id' => self::lineArticleIdFromItem($item),
                        'description' => $item['description'] ?? 'Position',
                        'quantity' => floatval($item['quantity'] ?? 1),
                        'unit' => $item['unit'] ?? 'Stk',
                        'unit_price' => floatval($item['unit_price'] ?? 0),
                        'discount_percent' => floatval($item['discount_percent'] ?? 0),
                        'discount_amount' => floatval($item['discount_amount'] ?? 0),
                        'total_price' => floatval($item['total_price'] ?? 0)
                    ];
                }

                $lineNetSum = 0.0;
                foreach ($invoiceItems as $it) {
                    if (self::sanitizeItemType($it['item_type'] ?? 'normal') === 'normal') {
                        $lineNetSum += floatval($it['total_price'] ?? 0);
                    }
                }
                if ($lineNetSum <= 0.00001) {
                    throw new Exception('Keine bepreisten Positionen für eine Schlussrechnung vorhanden.');
                }

                $invoiceData['discount_percent'] = $orderDiscountPercent;
                $finalRemainingGross = $remainingGross;
            }
            // Standard: Vollständige Rechnung
            else {
                if ($alreadyInvoiced > 0.00001) {
                    $existingPrepay = $db->fetchOne(
                        "SELECT COUNT(*) AS c FROM invoices WHERE order_id = ? AND status != 'cancelled' AND invoice_type IN ('partial', 'down_payment')",
                        [$orderId]
                    );
                    if ((int)($existingPrepay['c'] ?? 0) > 0) {
                        throw new Exception('Nach Teil- oder Anzahlungsrechnungen ist nur noch eine Schlussrechnung möglich.');
                    }
                }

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
                        'outline_position' => document_line_item_outline_nullable($item),
                        'article_id' => self::lineArticleIdFromItem($item),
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
            $discountPercent = floatval($invoiceData['discount_percent'] ?? 0);
            $taxRate = floatval($invoiceData['tax_rate'] ?? 20);
            $discountAmount = $subtotal * ($discountPercent / 100);
            $netAmount = $subtotal - $discountAmount;
            $taxAmount = $netAmount * ($taxRate / 100);
            $totalAmount = $netAmount + $taxAmount;

            if (($invoiceData['invoice_type'] ?? '') === 'final' && $finalRemainingGross !== null) {
                $remainingGross = floatval($finalRemainingGross);
                $discPct = $discountPercent;
                $taxRate = floatval($invoiceData['tax_rate'] ?? 20);
                $totalAmount = $remainingGross;
                $netAfterDiscount = $remainingGross / (1 + $taxRate / 100);
                $taxAmount = $remainingGross - $netAfterDiscount;
                if ($discPct > 0.00001) {
                    $subtotal = $netAfterDiscount / (1 - $discPct / 100);
                    $discountAmount = $subtotal * ($discPct / 100);
                } else {
                    $subtotal = $netAfterDiscount;
                    $discountAmount = 0;
                }
            }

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
            foreach (documentAddressColumnNames() as $col) {
                $finalInvoiceData[$col] = $order[$col] ?? null;
            }
            
            $invoiceId = $db->insert('invoices', $finalInvoiceData);
            
            foreach ($invoiceItems as $item) {
                $itemData = [
                    'invoice_id' => $invoiceId,
                    'position' => $item['position'],
                    'item_type' => self::sanitizeItemType($item['item_type'] ?? 'normal'),
                    'outline_position' => document_line_item_outline_nullable($item),
                    'description' => $item['description'],
                    'quantity' => $item['quantity'],
                    'unit' => $item['unit'] ?? 'Stk',
                    'unit_price' => $item['unit_price'],
                    'discount_percent' => $item['discount_percent'] ?? 0,
                    'discount_amount' => $item['discount_amount'] ?? 0,
                    'total_price' => $item['total_price']
                ];
                if ($db->columnExists('invoice_items', 'article_id')) {
                    $itemData['article_id'] = self::lineArticleIdFromItem($item);
                }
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
        $summary = self::getOrderInvoicingSummary((int)$orderId);
        return [
            'invoices' => $summary['invoices'],
            'total_invoiced' => $summary['total_invoiced'],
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
                'order_id' => $nullIfEmpty($data['order_id'] ?? $invoice['order_id'] ?? null),
                'project_id' => $nullIfEmpty($data['project_id'] ?? $invoice['project_id'] ?? null),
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
            $invoiceData = array_merge($invoiceData, documentAddressExtractFromPost($data));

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
                    'outline_position' => document_line_item_outline_nullable($item),
                    'description' => $item['description'] ?? 'Position',
                    'quantity' => floatval($item['quantity'] ?? 1),
                    'unit' => $item['unit'] ?? 'Stk',
                    'unit_price' => floatval($item['unit_price'] ?? 0),
                    'discount_percent' => floatval($item['discount_percent'] ?? 0),
                    'discount_amount' => floatval($item['discount_amount'] ?? 0),
                    'total_price' => floatval($item['total_price'] ?? 0)
                ];
                if ($db->columnExists('invoice_items', 'article_id')) {
                    $itemData['article_id'] = self::lineArticleIdFromItem($item);
                }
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