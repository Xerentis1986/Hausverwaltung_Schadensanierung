<?php
/**
 * Aufträge Modul Klasse
 * CRM & ERP System
 */

require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../settings/settings.class.php';
require_once __DIR__ . '/../purchase_orders/purchase_order.class.php';
require_once __DIR__ . '/../documents/document_address_helper.php';
require_once __DIR__ . '/../documents/document_line_items.php';
require_once __DIR__ . '/../articles/article.class.php';

class Order {
    private static function isProcurementActiveStatus($status) {
        return in_array((string)$status, ['confirmed', 'in_progress'], true);
    }

    private static function syncProjectOrderDocument(int $orderId): void {
        if ($orderId <= 0) {
            return;
        }
        $classFile = __DIR__ . '/../projects/project_documents.class.php';
        if (!is_file($classFile) || !db()->tableExists('project_doc_files')) {
            return;
        }
        require_once $classFile;
        try {
            ProjectDocuments::syncOrderPdfWithoutPrices($orderId);
        } catch (Throwable $e) {
            error_log('Auftrags-PDF Projektdokumente: ' . $e->getMessage());
        }
    }

    /** @return array{article_id:int,article:array<string,mixed>|null} */
    private static function resolveOrderItemArticle(array $item, $persistLink = false) {
        $db = db();
        $articleId = (int)($item['article_id'] ?? 0);
        $article = null;

        if ($articleId > 0) {
            $article = $db->fetchOne('SELECT * FROM articles WHERE id = ?', [$articleId]);
            if (!$article) {
                $articleId = 0;
            }
        }

        if ($articleId <= 0) {
            $article = Article::resolveFromDescription($item['description'] ?? '');
            if ($article) {
                $articleId = (int)($article['id'] ?? 0);
                if ($persistLink && $articleId > 0 && !empty($item['id'])) {
                    $db->update('order_items', ['article_id' => $articleId], 'id = ?', [(int)$item['id']]);
                }
            }
        }

        return ['article_id' => $articleId, 'article' => $article ?: null];
    }
    private static function getOpenReservedQtyByArticle($articleId, $excludeOrderId = null) {
        $params = [(int)$articleId];
        $sql = "SELECT COALESCE(SUM(reserved_qty - issued_qty), 0) AS q
                FROM stock_reservations
                WHERE article_id = ? AND status = 'reserved'";
        if (!empty($excludeOrderId)) {
            $sql .= " AND order_id <> ?";
            $params[] = (int)$excludeOrderId;
        }
        $row = db()->fetchOne($sql, $params);
        return (float)($row['q'] ?? 0);
    }

    public static function syncReservationsForOrder($orderId) {
        $db = db();
        $order = $db->fetchOne("SELECT * FROM orders WHERE id = ?", [(int)$orderId]);
        if (!$order) {
            return ['shortages' => []];
        }

        if (!self::isProcurementActiveStatus($order['status'] ?? '')) {
            $db->query(
                "UPDATE stock_reservations SET status = 'released', released_at = NOW()
                 WHERE order_id = ? AND status = 'reserved'",
                [(int)$orderId]
            );
            return ['shortages' => []];
        }

        $items = $db->fetchAll("SELECT * FROM order_items WHERE order_id = ?", [(int)$orderId]);
        $shortages = [];
        foreach ($items as $item) {
            $resolved = self::resolveOrderItemArticle($item, true);
            $articleId = (int)($resolved['article_id'] ?? 0);
            $qty = (float)($item['quantity'] ?? 0);
            if ($articleId <= 0 || $qty <= 0) {
                continue;
            }

            $res = $db->fetchOne(
                "SELECT * FROM stock_reservations WHERE order_id = ? AND order_item_id = ? AND article_id = ? LIMIT 1",
                [(int)$orderId, (int)$item['id'], $articleId]
            );
            if ($res) {
                $db->update('stock_reservations', [
                    'reserved_qty' => $qty,
                    'status' => 'reserved',
                    'released_at' => null
                ], 'id = ?', [(int)$res['id']]);
            } else {
                $db->insert('stock_reservations', [
                    'project_id' => !empty($order['project_id']) ? (int)$order['project_id'] : null,
                    'order_id' => (int)$orderId,
                    'order_item_id' => (int)$item['id'],
                    'article_id' => $articleId,
                    'reserved_qty' => $qty,
                    'issued_qty' => 0,
                    'status' => 'reserved'
                ]);
            }

            $article = $db->fetchOne("SELECT id, article_number, name, stock_quantity FROM articles WHERE id = ?", [$articleId]);
            if ($article) {
                $reservedOthers = self::getOpenReservedQtyByArticle($articleId, (int)$orderId);
                $available = (float)$article['stock_quantity'] - $reservedOthers;
                if ($available < $qty) {
                    $db->update('order_items', ['procurement_status' => 'to_order'], 'id = ?', [(int)$item['id']]);
                    $shortages[] = [
                        'article_id' => $articleId,
                        'order_item_id' => (int)$item['id'],
                        'article_number' => $article['article_number'] ?? '',
                        'name' => $article['name'] ?? '',
                        'required_qty' => $qty,
                        'available_qty' => max(0, $available),
                        'missing_qty' => max(0, $qty - max(0, $available))
                    ];
                } else {
                    $db->update('order_items', ['procurement_status' => 'stock_available'], 'id = ?', [(int)$item['id']]);
                }
            }
        }

        $validItemIds = array_values(array_filter(array_map(static function($i){ return (int)($i['id'] ?? 0); }, $items)));
        if (!empty($validItemIds)) {
            $ph = implode(',', array_fill(0, count($validItemIds), '?'));
            $params = array_merge([(int)$orderId], $validItemIds);
            $db->query(
                "UPDATE stock_reservations SET status = 'released', released_at = NOW()
                 WHERE order_id = ? AND status = 'reserved' AND (order_item_id NOT IN ($ph) OR order_item_id IS NULL)",
                $params
            );
        }

        return ['shortages' => $shortages];
    }

    public static function markShortagesAsOrdered($orderId, $shortages = []) {
        $db = db();
        $itemIds = [];
        foreach ((array)$shortages as $s) {
            $oid = (int)($s['order_item_id'] ?? 0);
            if ($oid > 0) {
                $itemIds[] = $oid;
            }
        }
        if (!empty($itemIds)) {
            $itemIds = array_values(array_unique($itemIds));
            $ph = implode(',', array_fill(0, count($itemIds), '?'));
            $params = array_merge([(int)$orderId], $itemIds);
            $db->query("UPDATE order_items SET procurement_status = 'ordered' WHERE order_id = ? AND id IN ($ph)", $params);
            return;
        }

        $sync = self::syncReservationsForOrder((int)$orderId);
        $byArticle = [];
        foreach (($sync['shortages'] ?? []) as $s) {
            $aid = (int)($s['article_id'] ?? 0);
            if ($aid > 0) {
                $byArticle[$aid] = true;
            }
        }
        foreach (array_keys($byArticle) as $articleId) {
            $db->query(
                "UPDATE order_items SET procurement_status = 'ordered' WHERE order_id = ? AND article_id = ?",
                [(int)$orderId, (int)$articleId]
            );
        }
    }

    /**
     * Bestellzeilen aus Auftrag ermitteln.
     *
     * @param 'shortage'|'full' $quantityMode shortage = nur Fehlmengen, full = komplette Artikelmenge
     * @return array{success:bool,lines?:list<array<string,mixed>>,skipped_no_supplier?:int,message?:string}
     */
    public static function buildProcurementLines($orderId, $quantityMode = 'shortage') {
        $db = db();
        $order = $db->fetchOne('SELECT * FROM orders WHERE id = ?', [(int)$orderId]);
        if (!$order) {
            return ['success' => false, 'message' => 'Auftrag nicht gefunden'];
        }
        if (!in_array($order['status'] ?? '', ['confirmed', 'in_progress'], true)) {
            return ['success' => false, 'message' => 'Nur beauftragte Aufträge (bestätigt/in Ausführung) können Bestellvorschläge erzeugen.'];
        }

        $sync = self::syncReservationsForOrder((int)$orderId);
        $shortageByItem = [];
        foreach (($sync['shortages'] ?? []) as $s) {
            $oid = (int)($s['order_item_id'] ?? 0);
            if ($oid > 0) {
                $shortageByItem[$oid] = $s;
            }
        }

        $items = $db->fetchAll(
            "SELECT oi.*
             FROM order_items oi
             WHERE oi.order_id = ?
             ORDER BY oi.position ASC, oi.id ASC",
            [(int)$orderId]
        );

        $lines = [];
        $skippedNoSupplier = 0;
        $skippedNoArticle = 0;
        $skippedService = 0;
        $skippedNoShortage = 0;
        foreach ($items as $item) {
            $resolved = self::resolveOrderItemArticle($item, true);
            $articleId = (int)($resolved['article_id'] ?? 0);
            $article = $resolved['article'] ?? null;
            if ($articleId <= 0 || !$article) {
                $skippedNoArticle++;
                continue;
            }
            if (!empty($article['is_service'])) {
                $skippedService++;
                continue;
            }
            $supplierId = (int)($article['supplier_id'] ?? 0);
            if ($supplierId <= 0) {
                $skippedNoSupplier++;
                continue;
            }
            $orderItemId = (int)($item['id'] ?? 0);
            $requiredQty = (float)($item['quantity'] ?? 0);
            if ($requiredQty <= 0) {
                continue;
            }
            if (in_array((string)($item['procurement_status'] ?? ''), ['suggested', 'ordered'], true)) {
                continue;
            }

            if ($quantityMode === 'full') {
                $qty = $requiredQty;
            } else {
                $short = $shortageByItem[$orderItemId] ?? null;
                if (!$short) {
                    $skippedNoShortage++;
                    continue;
                }
                $qty = (float)($short['missing_qty'] ?? 0);
            }
            if ($qty <= 0) {
                if ($quantityMode === 'shortage') {
                    $skippedNoShortage++;
                }
                continue;
            }

            $lines[] = [
                'sales_order_item_id' => $orderItemId,
                'article_id' => $articleId,
                'supplier_id' => $supplierId,
                'quantity' => $qty,
                'article_number' => $article['article_number'] ?? '',
                'name' => $article['name'] ?? '',
            ];
        }

        return [
            'success' => true,
            'lines' => $lines,
            'skipped_no_supplier' => $skippedNoSupplier,
            'skipped_no_article' => $skippedNoArticle,
            'skipped_service' => $skippedService,
            'skipped_no_shortage' => $skippedNoShortage,
            'quantity_mode' => $quantityMode,
        ];
    }

    /** @param list<array<string,mixed>> $lines */
    public static function markProcurementLinesAsOrdered($orderId, array $lines) {
        $itemIds = [];
        foreach ($lines as $line) {
            $oid = (int)($line['sales_order_item_id'] ?? 0);
            if ($oid > 0) {
                $itemIds[] = $oid;
            }
        }
        if ($itemIds === []) {
            return;
        }
        $itemIds = array_values(array_unique($itemIds));
        $ph = implode(',', array_fill(0, count($itemIds), '?'));
        $params = array_merge([(int)$orderId], $itemIds);
        db()->query("UPDATE order_items SET procurement_status = 'ordered' WHERE order_id = ? AND id IN ($ph)", $params);
    }

    /** @param list<array<string,mixed>> $lines */
    public static function markProcurementLinesAsSuggested($orderId, array $lines) {
        $itemIds = [];
        foreach ($lines as $line) {
            $oid = (int)($line['sales_order_item_id'] ?? 0);
            if ($oid > 0) {
                $itemIds[] = $oid;
            }
        }
        if ($itemIds === []) {
            return;
        }
        $itemIds = array_values(array_unique($itemIds));
        $ph = implode(',', array_fill(0, count($itemIds), '?'));
        $params = array_merge([(int)$orderId], $itemIds);
        db()->query("UPDATE order_items SET procurement_status = 'suggested' WHERE order_id = ? AND id IN ($ph)", $params);
    }

    /** @param list<array<string,mixed>> $lines */
    public static function revertProcurementLinesFromSuggestion($orderId, array $lines) {
        $itemIds = [];
        foreach ($lines as $line) {
            $oid = (int)($line['sales_order_item_id'] ?? 0);
            if ($oid > 0) {
                $itemIds[] = $oid;
            }
        }
        if ($itemIds === []) {
            return;
        }
        $itemIds = array_values(array_unique($itemIds));
        $ph = implode(',', array_fill(0, count($itemIds), '?'));
        $params = array_merge([(int)$orderId], $itemIds);
        db()->query(
            "UPDATE order_items SET procurement_status = 'to_order' WHERE order_id = ? AND id IN ($ph) AND procurement_status = 'suggested'",
            $params
        );
    }

    public static function getCurrentShortages($orderId) {
        $sync = self::syncReservationsForOrder((int)$orderId);
        return $sync['shortages'] ?? [];
    }
    private static function sanitizeItemType($itemType) {
        return document_line_item_sanitize_type($itemType);
    }
    
    public static function getAll($filters = [], $limit = 50, $offset = 0) {
        $sql = "SELECT o.*, c.company_name, c.first_name, c.last_name
                FROM orders o 
                JOIN customers c ON o.customer_id = c.id 
                WHERE 1=1";
        $params = [];
        
        if (!empty($filters['status'])) {
            $sql .= " AND o.status = ?";
            $params[] = $filters['status'];
        }
        if (!empty($filters['customer_id'])) {
            $sql .= " AND o.customer_id = ?";
            $params[] = $filters['customer_id'];
        }
        if (!empty($filters['project_id'])) {
            $sql .= " AND o.project_id = ?";
            $params[] = $filters['project_id'];
        }
        if (!empty($filters['date_from'])) {
            $sql .= " AND DATE(COALESCE(o.order_date, o.created_at)) >= ?";
            $params[] = $filters['date_from'];
        }
        if (!empty($filters['date_to'])) {
            $sql .= " AND DATE(COALESCE(o.order_date, o.created_at)) <= ?";
            $params[] = $filters['date_to'];
        }
        
        $orderSql = (isset($filters['order_sql']) && is_string($filters['order_sql']) && $filters['order_sql'] !== '')
            ? $filters['order_sql']
            : 'o.created_at DESC';
        $sql .= " ORDER BY {$orderSql} LIMIT ? OFFSET ?";
        $params[] = $limit;
        $params[] = $offset;
        
        return db()->fetchAll($sql, $params);
    }
    
    public static function getById($id) {
        $db = db();
        $extraCols = documentAddressCustomerJoinExtras($db);
        $row = $db->fetchOne(
            "SELECT o.*, c.company_name, c.salutation, c.first_name, c.last_name,
                    c.street, c.zip_code, c.city, c.country, c.email, c.phone, c.vat_id,
                    c.billing_street, c.billing_zip_code, c.billing_city, c.billing_country
                    {$extraCols}
             FROM orders o
             JOIN customers c ON o.customer_id = c.id
             WHERE o.id = ?",
            [$id]
        );
        if ($row) {
            $row = documentAddressMergeRowForDisplay($row);
        }
        return $row;
    }
    
    public static function generateOrderNumber() {
        return Settings::generateDocumentNumber('order');
    }

    /** Auftrag als versendet/bestätigt markieren (Entwurf → bestätigt). */
    public static function markAsSent(int $id): array
    {
        $order = db()->fetchOne('SELECT id, status FROM orders WHERE id = ?', [$id]);
        if (!$order) {
            return ['success' => false, 'message' => 'Auftrag nicht gefunden.'];
        }
        if (($order['status'] ?? '') === 'draft') {
            db()->update('orders', ['status' => 'confirmed'], 'id = ?', [$id]);
        }
        return ['success' => true];
    }
    
    public static function getItems($orderId) {
        require_once __DIR__ . '/../documents/document_line_items.php';
        return document_line_items_fetch_for_document('order_items', 'order_id', (int)$orderId);
    }

    /**
     * Stellt sicher, dass die Spalten für die Sendungsverfolgung existieren.
     */
    public static function ensureTrackingColumns() {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;
        $db = db();
        try {
            if (!$db->columnExists('orders', 'tracking_number')) {
                $db->query("ALTER TABLE orders ADD COLUMN tracking_number VARCHAR(120) NULL AFTER internal_notes");
            }
            if (!$db->columnExists('orders', 'tracking_url')) {
                $db->query("ALTER TABLE orders ADD COLUMN tracking_url VARCHAR(500) NULL AFTER tracking_number");
            }
            if (!$db->columnExists('orders', 'tracking_carrier')) {
                $db->query("ALTER TABLE orders ADD COLUMN tracking_carrier VARCHAR(120) NULL AFTER tracking_url");
            }
        } catch (Exception $e) {
            // Migration ist best-effort; Fehler nicht hart durchreichen.
        }
    }

    /**
     * Speichert Sendungsverfolgungs-Daten (Nummer, Link, Versanddienst) zu einem Auftrag.
     */
    public static function updateTracking($id, $trackingNumber, $trackingUrl, $trackingCarrier = '') {
        self::ensureTrackingColumns();
        $db = db();
        $tn = trim((string) $trackingNumber);
        $tu = trim((string) $trackingUrl);
        $tc = trim((string) $trackingCarrier);
        if ($tu !== '' && !preg_match('#^https?://#i', $tu)) {
            $tu = 'https://' . $tu;
        }
        $db->update('orders', [
            'tracking_number' => $tn !== '' ? $tn : null,
            'tracking_url' => $tu !== '' ? $tu : null,
            'tracking_carrier' => $tc !== '' ? $tc : null,
        ], "id = ?", [(int) $id]);
        return ['success' => true];
    }
    
    public static function createFromOffer($offerId, $userId = null) {
        $db = db();
        
        try {
            $db->beginTransaction();
            
            $offer = $db->fetchOne("SELECT * FROM offers WHERE id = ?", [$offerId]);
            if (!$offer) {
                throw new Exception('Angebot nicht gefunden.');
            }
            
            $nullIfEmpty = function($value) {
                return (isset($value) && $value !== '') ? $value : null;
            };
            
            $orderNumber = self::generateOrderNumber();
            
            $orderData = [
                'order_number' => $orderNumber,
                'offer_id' => $offerId,
                'customer_id' => $offer['customer_id'],
                'contact_id' => $nullIfEmpty($offer['contact_id'] ?? null),
                'project_id' => $nullIfEmpty($offer['project_id'] ?? null),
                'user_id' => $userId,
                'title' => $nullIfEmpty($offer['title'] ?? null),
                'description' => $nullIfEmpty($offer['description'] ?? null),
                'status' => 'confirmed',
                'order_date' => date('Y-m-d'),
                'subtotal' => floatval($offer['subtotal'] ?? 0),
                'discount_percent' => floatval($offer['discount_percent'] ?? 0),
                'discount_amount' => floatval($offer['discount_amount'] ?? 0),
                'tax_rate' => floatval($offer['tax_rate'] ?? 20),
                'tax_amount' => floatval($offer['tax_amount'] ?? 0),
                'total_amount' => floatval($offer['total_amount'] ?? 0),
                'notes' => $nullIfEmpty($offer['notes'] ?? null),
                'internal_notes' => $nullIfEmpty($offer['internal_notes'] ?? null),
                'payment_term_id' => $nullIfEmpty($offer['payment_term_id'] ?? null)
            ];
            foreach (documentAddressColumnNames() as $col) {
                if (array_key_exists($col, $offer)) {
                    $orderData[$col] = $offer[$col];
                }
            }
            
            $orderId = $db->insert('orders', $orderData);
            
            // Positionen kopieren (gleiche Reihenfolge wie Angebotslogik)
            $items = $db->fetchAll(
                "SELECT * FROM offer_items WHERE offer_id = ? ORDER BY position ASC, id ASC",
                [$offerId]
            );
            foreach ($items as $item) {
                $itemData = [
                    'order_id' => $orderId,
                    'article_id' => !empty($item['article_id']) ? (int)$item['article_id'] : null,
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
                $db->insert('order_items', $itemData);
            }
            
            $db->commit();

            $reservationResult = self::syncReservationsForOrder($orderId);
            self::syncProjectOrderDocument($orderId);
            
            return ['success' => true, 'order_id' => $orderId, 'shortages' => $reservationResult['shortages'] ?? []];
            
        } catch (Exception $e) {
            $db->rollback();
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }
    
    public static function create($data, $items) {
        $db = db();
        
        try {
            $db->beginTransaction();
            
            $nullIfEmpty = function($value) {
                return (isset($value) && $value !== '') ? $value : null;
            };
            
            $orderNumber = self::generateOrderNumber();
            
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
            
            $orderData = [
                'order_number' => $orderNumber,
                'customer_id' => $data['customer_id'],
                'contact_id' => $nullIfEmpty($data['contact_id'] ?? null),
                'project_id' => $nullIfEmpty($data['project_id'] ?? null),
                'user_id' => $data['user_id'] ?? null,
                'title' => $nullIfEmpty($data['title'] ?? null),
                'description' => $nullIfEmpty($data['description'] ?? null),
                'status' => $data['status'] ?? 'draft',
                'order_date' => $nullIfEmpty($data['order_date'] ?? date('Y-m-d')),
                'subtotal' => $subtotal,
                'discount_percent' => $discountPercent,
                'discount_amount' => $discountAmount,
                'tax_rate' => $taxRate,
                'tax_amount' => $taxAmount,
                'total_amount' => $totalAmount,
                'notes' => $nullIfEmpty($data['notes'] ?? null),
                'internal_notes' => $nullIfEmpty($data['internal_notes'] ?? null),
                'payment_term_id' => $nullIfEmpty($data['payment_term_id'] ?? null)
            ];
            $orderData = array_merge($orderData, documentAddressExtractFromPost($data));
            
            $orderId = $db->insert('orders', $orderData);
            
            // Positionen speichern
            foreach ($items as $item) {
                $itemData = [
                    'order_id' => $orderId,
                    'article_id' => !empty($item['article_id']) ? (int)$item['article_id'] : null,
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
                $db->insert('order_items', $itemData);
            }
            
            $db->commit();

            $reservationResult = self::syncReservationsForOrder($orderId);
            self::syncProjectOrderDocument($orderId);
            
            return ['success' => true, 'order_id' => $orderId, 'shortages' => $reservationResult['shortages'] ?? []];
            
        } catch (Exception $e) {
            $db->rollback();
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }
    
    public static function update($id, $data, $items) {
        $db = db();
        
        try {
            $db->beginTransaction();
            
            $nullIfEmpty = function($value) {
                return (isset($value) && $value !== '') ? $value : null;
            };
            
            // Prüfen ob Auftrag existiert
            $order = $db->fetchOne("SELECT * FROM orders WHERE id = ?", [$id]);
            if (!$order) {
                throw new Exception('Auftrag nicht gefunden.');
            }
            
            // Nur Entwürfe und beauftragte Aufträge können bearbeitet werden
            if (!in_array($order['status'], ['draft', 'confirmed'])) {
                throw new Exception('Nur Entwürfe und beauftragte Aufträge können bearbeitet werden.');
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
            
            $orderData = [
                'customer_id' => $data['customer_id'],
                'contact_id' => $nullIfEmpty($data['contact_id'] ?? null),
                'project_id' => $nullIfEmpty($data['project_id'] ?? null),
                'title' => $nullIfEmpty($data['title'] ?? null),
                'description' => $nullIfEmpty($data['description'] ?? null),
                'status' => $data['status'] ?? 'draft',
                'order_date' => $nullIfEmpty($data['order_date'] ?? null),
                'subtotal' => $subtotal,
                'discount_percent' => $discountPercent,
                'discount_amount' => $discountAmount,
                'tax_rate' => $taxRate,
                'tax_amount' => $taxAmount,
                'total_amount' => $totalAmount,
                'notes' => $nullIfEmpty($data['notes'] ?? null),
                'internal_notes' => $nullIfEmpty($data['internal_notes'] ?? null),
                'payment_term_id' => $nullIfEmpty($data['payment_term_id'] ?? null)
            ];
            $orderData = array_merge($orderData, documentAddressExtractFromPost($data));
            
            $db->update('orders', $orderData, "id = ?", [$id]);
            
            // Alte Positionen löschen
            $db->delete('order_items', "order_id = ?", [$id]);
            
            // Neue Positionen speichern
            foreach ($items as $item) {
                $itemData = [
                    'order_id' => $id,
                    'article_id' => !empty($item['article_id']) ? (int)$item['article_id'] : null,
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
                $db->insert('order_items', $itemData);
            }
            
            $db->commit();

            $reservationResult = self::syncReservationsForOrder($id);
            self::syncProjectOrderDocument((int) $id);
            
            return ['success' => true, 'message' => 'Auftrag aktualisiert', 'shortages' => $reservationResult['shortages'] ?? []];
            
        } catch (Exception $e) {
            $db->rollback();
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }
    
    public static function delete($id) {
        $db = db();
        
        try {
            $db->beginTransaction();
            
            // Prüfen ob Auftrag existiert
            $order = $db->fetchOne("SELECT * FROM orders WHERE id = ?", [$id]);
            if (!$order) {
                throw new Exception('Auftrag nicht gefunden.');
            }
            
            // Positionen löschen
            $db->delete('order_items', "order_id = ?", [$id]);
            if ($db->tableExists('stock_reservations')) {
                $db->query("UPDATE stock_reservations SET status = 'released', released_at = NOW() WHERE order_id = ?", [$id]);
            }
            
            // Auftrag löschen
            $orderId = (int) $id;
            $db->delete('orders', "id = ?", [$id]);
            
            $db->commit();

            self::syncProjectOrderDocument($orderId);
            
            return ['success' => true, 'message' => 'Auftrag gelöscht'];
            
        } catch (Exception $e) {
            $db->rollback();
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }
}

?>