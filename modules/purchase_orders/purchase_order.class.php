<?php
/**
 * Bestellung Klasse
 * CRM & ERP System - Bestellwesen
 */

require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../settings/settings.class.php';

class PurchaseOrder {
    
    /**
     * Alle Bestellungen abrufen
     */
    public static function getAll($filters = [], $limit = 50, $offset = 0) {
        $sql = "SELECT po.*, s.company_name as supplier_name, p.name as project_name 
                FROM purchase_orders po 
                LEFT JOIN suppliers s ON po.supplier_id = s.id 
                LEFT JOIN projects p ON po.project_id = p.id 
                WHERE 1=1";
        $params = [];
        
        if (!empty($filters['search'])) {
            $sql .= " AND (po.order_number LIKE ? OR s.company_name LIKE ?)";
            $search = '%' . $filters['search'] . '%';
            $params[] = $search;
            $params[] = $search;
        }
        
        if (!empty($filters['supplier_id'])) {
            $sql .= " AND po.supplier_id = ?";
            $params[] = $filters['supplier_id'];
        }
        
        if (!empty($filters['status'])) {
            $sql .= " AND po.status = ?";
            $params[] = $filters['status'];
        }
        
        if (!empty($filters['project_id'])) {
            $sql .= " AND po.project_id = ?";
            $params[] = $filters['project_id'];
        }

        if (isset($filters['is_reorder_suggestion']) && $filters['is_reorder_suggestion'] !== ''
            && db()->columnExists('purchase_orders', 'is_reorder_suggestion')) {
            $sql .= " AND po.is_reorder_suggestion = ?";
            $params[] = (int) $filters['is_reorder_suggestion'];
        } elseif (db()->columnExists('purchase_orders', 'is_reorder_suggestion')) {
            // Standardliste „Bestellungen“: nur echte Bestellungen, keine Vorschläge
            $sql .= " AND po.is_reorder_suggestion = 0";
        }

        if (!empty($filters['suggestion_kind']) && db()->columnExists('purchase_orders', 'suggestion_kind')) {
            $sql .= " AND po.suggestion_kind = ?";
            $params[] = (string) $filters['suggestion_kind'];
        }

        if (!empty($filters['sales_order_id']) && db()->columnExists('purchase_orders', 'sales_order_id')) {
            $sql .= " AND po.sales_order_id = ?";
            $params[] = (int) $filters['sales_order_id'];
        }
        
        $orderSql = (isset($filters['order_sql']) && is_string($filters['order_sql']) && $filters['order_sql'] !== '')
            ? $filters['order_sql']
            : 'po.created_at DESC';
        $sql .= " ORDER BY {$orderSql} LIMIT ? OFFSET ?";
        $params[] = $limit;
        $params[] = $offset;
        
        return db()->fetchAll($sql, $params);
    }
    
    /**
     * Einzelne Bestellung abrufen
     */
    public static function getById($id) {
        $salesOrderJoin = db()->columnExists('purchase_orders', 'sales_order_id')
            ? ', so.order_number as sales_order_number'
            : ', NULL as sales_order_number';
        $salesOrderTable = db()->columnExists('purchase_orders', 'sales_order_id')
            ? ' LEFT JOIN orders so ON po.sales_order_id = so.id'
            : '';
        $sql = "SELECT po.*, s.company_name as supplier_name, s.street as supplier_street, 
                       s.zip_code as supplier_zip, s.city as supplier_city, s.email as supplier_email,
                       p.name as project_name, p.project_number
                       {$salesOrderJoin}
                FROM purchase_orders po 
                LEFT JOIN suppliers s ON po.supplier_id = s.id 
                LEFT JOIN projects p ON po.project_id = p.id 
                {$salesOrderTable}
                WHERE po.id = ?";
        return db()->fetchOne($sql, [$id]);
    }
    
    /**
     * Bestellpositionen abrufen
     */
    public static function getItems($orderId) {
        $sql = "SELECT poi.*, a.article_number, a.name as article_name 
                FROM purchase_order_items poi 
                LEFT JOIN articles a ON poi.article_id = a.id 
                WHERE poi.order_id = ? 
                ORDER BY poi.position";
        return db()->fetchAll($sql, [$orderId]);
    }
    
    /**
     * Neue Bestellung erstellen
     */
    public static function create($data, $items) {
        try {
            db()->beginTransaction();
            
            // Bestellnummer generieren
            $orderNumber = self::generateOrderNumber();
            
            $nullIfEmpty = function($value) {
                return (isset($value) && $value !== '') ? $value : null;
            };
            
            $orderData = [
                'order_number' => $orderNumber,
                'supplier_id' => $data['supplier_id'],
                'project_id' => $nullIfEmpty($data['project_id'] ?? null),
                'status' => $data['status'] ?? 'draft',
                'order_date' => $nullIfEmpty($data['order_date'] ?? null),
                'expected_delivery' => $nullIfEmpty($data['expected_delivery'] ?? null),
                'notes' => $nullIfEmpty($data['notes'] ?? null),
                'internal_notes' => $nullIfEmpty($data['internal_notes'] ?? null),
                'user_id' => $data['user_id'] ?? null
            ];
            
            // Positionen berechnen
            $subtotal = 0;
            foreach ($items as $item) {
                $subtotal += floatval($item['total_price']);
            }
            
            $taxRate = floatval($data['tax_rate'] ?? 20);
            $taxAmount = $subtotal * ($taxRate / 100);
            $totalAmount = $subtotal + $taxAmount;
            
            $orderData['subtotal'] = $subtotal;
            $orderData['tax_rate'] = $taxRate;
            $orderData['tax_amount'] = $taxAmount;
            $orderData['total_amount'] = $totalAmount;
            
            $orderId = db()->insert('purchase_orders', $orderData);
            
            // Positionen speichern
            foreach ($items as $item) {
                $itemData = [
                    'order_id' => $orderId,
                    'article_id' => $nullIfEmpty($item['article_id'] ?? null),
                    'position' => $item['position'],
                    'description' => $item['description'],
                    'quantity' => floatval($item['quantity']),
                    'unit' => $item['unit'] ?? 'Stk',
                    'unit_price' => floatval($item['unit_price']),
                    'total_price' => floatval($item['total_price'])
                ];
                db()->insert('purchase_order_items', $itemData);
            }
            
            db()->commit();
            
            return ['success' => true, 'id' => $orderId, 'order_number' => $orderNumber];
            
        } catch (Exception $e) {
            db()->rollback();
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }
    
    /**
     * Bestellung aktualisieren
     */
    public static function update($id, $data, $items) {
        try {
            db()->beginTransaction();
            
            $order = self::getById($id);
            if (!$order) {
                db()->rollback();
                return ['success' => false, 'message' => 'Bestellung nicht gefunden'];
            }
            
            // Nur Entwürfe können bearbeitet werden
            if ($order['status'] !== 'draft') {
                db()->rollback();
                return ['success' => false, 'message' => 'Nur Entwürfe können bearbeitet werden'];
            }
            
            $nullIfEmpty = function($value) {
                return (isset($value) && $value !== '') ? $value : null;
            };
            
            $orderData = [
                'supplier_id' => $data['supplier_id'],
                'project_id' => $nullIfEmpty($data['project_id'] ?? null),
                'status' => $data['status'] ?? 'draft',
                'order_date' => $nullIfEmpty($data['order_date'] ?? null),
                'expected_delivery' => $nullIfEmpty($data['expected_delivery'] ?? null),
                'notes' => $nullIfEmpty($data['notes'] ?? null),
                'internal_notes' => $nullIfEmpty($data['internal_notes'] ?? null)
            ];
            
            // Positionen berechnen
            $subtotal = 0;
            foreach ($items as $item) {
                $subtotal += floatval($item['total_price']);
            }
            
            $taxRate = floatval($data['tax_rate'] ?? 20);
            $taxAmount = $subtotal * ($taxRate / 100);
            $totalAmount = $subtotal + $taxAmount;
            
            $orderData['subtotal'] = $subtotal;
            $orderData['tax_rate'] = $taxRate;
            $orderData['tax_amount'] = $taxAmount;
            $orderData['total_amount'] = $totalAmount;
            
            db()->update('purchase_orders', $orderData, "id = ?", [$id]);
            
            // Alte Positionen löschen
            db()->delete('purchase_order_items', "order_id = ?", [$id]);
            
            // Neue Positionen speichern
            foreach ($items as $item) {
                $itemData = [
                    'order_id' => $id,
                    'article_id' => $nullIfEmpty($item['article_id'] ?? null),
                    'position' => $item['position'],
                    'description' => $item['description'],
                    'quantity' => floatval($item['quantity']),
                    'unit' => $item['unit'] ?? 'Stk',
                    'unit_price' => floatval($item['unit_price']),
                    'total_price' => floatval($item['total_price'])
                ];
                db()->insert('purchase_order_items', $itemData);
            }
            
            db()->commit();
            
            return ['success' => true, 'message' => 'Bestellung aktualisiert'];
            
        } catch (Exception $e) {
            db()->rollback();
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }
    
    /**
     * Bestellung löschen (alle Status inkl. Vorschläge)
     */
    public static function delete($id) {
        try {
            $order = self::getById($id);
            if (!$order) {
                return ['success' => false, 'message' => 'Bestellung nicht gefunden'];
            }

            db()->beginTransaction();
            self::revertReceivedStockForPurchaseOrder((int)$id, $order);
            self::revertLinkedSalesOrderProcurement((int)$id, $order);
            db()->delete('purchase_order_items', 'order_id = ?', [(int)$id]);
            db()->delete('purchase_orders', 'id = ?', [(int)$id]);
            db()->commit();

            $label = !empty($order['is_reorder_suggestion']) ? 'Bestellvorschlag' : 'Bestellung';
            return ['success' => true, 'message' => $label . ' gelöscht'];
            
        } catch (Exception $e) {
            if (db()->inTransaction()) {
                db()->rollback();
            }
            error_log('PurchaseOrder::delete: ' . $e->getMessage());
            return ['success' => false, 'message' => 'Löschen fehlgeschlagen: ' . $e->getMessage()];
        }
    }

    /** @param array<string,mixed> $order */
    private static function revertReceivedStockForPurchaseOrder($purchaseOrderId, array $order) {
        $items = self::getItems((int)$purchaseOrderId);
        $hasReceived = false;
        foreach ($items as $item) {
            if ((float)($item['received_quantity'] ?? 0) > 0) {
                $hasReceived = true;
                break;
            }
        }
        if (!$hasReceived) {
            return;
        }

        require_once __DIR__ . '/../articles/article.class.php';
        $orderNumber = (string)($order['order_number'] ?? $purchaseOrderId);
        foreach ($items as $item) {
            $received = (float)($item['received_quantity'] ?? 0);
            $articleId = (int)($item['article_id'] ?? 0);
            if ($received <= 0 || $articleId <= 0) {
                continue;
            }
            $article = Article::getById($articleId);
            if (!$article) {
                continue;
            }
            $oldStock = (float)($article['stock_quantity'] ?? 0);
            $newStock = max(0, $oldStock - $received);
            db()->update('articles', ['stock_quantity' => $newStock], 'id = ?', [$articleId]);
            Article::addStockMovement(
                $articleId,
                'out',
                $received,
                $oldStock,
                $newStock,
                'purchase_delete',
                (int)$purchaseOrderId,
                'Storno Wareneingang Bestellung ' . $orderNumber,
                null
            );
        }
    }

    /** @param array<string,mixed> $po */
    private static function revertLinkedSalesOrderProcurement($purchaseOrderId, array $po) {
        $salesOrderId = (int)($po['sales_order_id'] ?? 0);
        if ($salesOrderId <= 0 || !db()->columnExists('order_items', 'procurement_status')) {
            return;
        }

        $items = self::getItems((int)$purchaseOrderId);
        $orderItemIds = [];
        $hasSalesOrderItemLink = db()->columnExists('purchase_order_items', 'sales_order_item_id');

        foreach ($items as $it) {
            if ($hasSalesOrderItemLink) {
                $linkedId = (int)($it['sales_order_item_id'] ?? 0);
                if ($linkedId > 0) {
                    $orderItemIds[] = $linkedId;
                    continue;
                }
            }
            $articleId = (int)($it['article_id'] ?? 0);
            if ($articleId > 0) {
                $row = db()->fetchOne(
                    'SELECT id FROM order_items WHERE order_id = ? AND article_id = ? LIMIT 1',
                    [$salesOrderId, $articleId]
                );
                if ($row) {
                    $orderItemIds[] = (int)$row['id'];
                }
            }
        }

        $orderItemIds = array_values(array_unique(array_filter($orderItemIds)));
        if ($orderItemIds === []) {
            return;
        }

        $ph = implode(',', array_fill(0, count($orderItemIds), '?'));
        db()->query(
            "UPDATE order_items SET procurement_status = 'to_order'
             WHERE order_id = ? AND id IN ($ph) AND procurement_status IN ('suggested', 'ordered')",
            array_merge([$salesOrderId], $orderItemIds)
        );
    }

    /** @param list<int> $salesOrderItemIds */
    private static function markLinkedSalesOrderProcurementSuggested($salesOrderId, array $salesOrderItemIds) {
        $salesOrderId = (int)$salesOrderId;
        if ($salesOrderId <= 0 || !db()->columnExists('order_items', 'procurement_status')) {
            return;
        }
        $salesOrderItemIds = array_values(array_unique(array_filter(array_map('intval', $salesOrderItemIds))));
        if ($salesOrderItemIds === []) {
            return;
        }
        $ph = implode(',', array_fill(0, count($salesOrderItemIds), '?'));
        db()->query(
            "UPDATE order_items SET procurement_status = 'suggested' WHERE order_id = ? AND id IN ($ph)",
            array_merge([$salesOrderId], $salesOrderItemIds)
        );
    }

    /** @param list<int> $salesOrderItemIds */
    private static function markLinkedSalesOrderProcurementOrdered($salesOrderId, array $salesOrderItemIds) {
        $salesOrderId = (int)$salesOrderId;
        if ($salesOrderId <= 0 || !db()->columnExists('order_items', 'procurement_status')) {
            return;
        }
        $salesOrderItemIds = array_values(array_unique(array_filter(array_map('intval', $salesOrderItemIds))));
        if ($salesOrderItemIds === []) {
            return;
        }
        $ph = implode(',', array_fill(0, count($salesOrderItemIds), '?'));
        db()->query(
            "UPDATE order_items SET procurement_status = 'ordered' WHERE order_id = ? AND id IN ($ph)",
            array_merge([$salesOrderId], $salesOrderItemIds)
        );
    }
    
    /**
     * Bestellung als versendet markieren
     */
    public static function send($id) {
        try {
            db()->update('purchase_orders', ['status' => 'sent'], "id = ?", [$id]);
            return ['success' => true];
        } catch (Exception $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }
    
    /**
     * Wareneingang buchen
     */
    public static function receiveGoods($id, $items, $userId = null) {
        try {
            db()->beginTransaction();
            
            $order = self::getById($id);
            if (!$order) {
                db()->rollback();
                return ['success' => false, 'message' => 'Bestellung nicht gefunden'];
            }
            
            require_once __DIR__ . '/../articles/article.class.php';
            
            $allReceived = true;
            $partialReceived = false;
            
            foreach ($items as $itemId => $receivedQty) {
                $item = db()->fetchOne("SELECT * FROM purchase_order_items WHERE id = ?", [$itemId]);
                if (!$item) continue;
                
                $newReceived = floatval($item['received_quantity']) + floatval($receivedQty);
                
                db()->update('purchase_order_items', 
                    ['received_quantity' => $newReceived], 
                    "id = ?", 
                    [$itemId]
                );
                
                // Lagerbestand aktualisieren
                if ($item['article_id'] && $receivedQty > 0) {
                    $article = Article::getById($item['article_id']);
                    if ($article) {
                        $oldStock = $article['stock_quantity'];
                        $newStock = $oldStock + $receivedQty;
                        
                        db()->update('articles', 
                            ['stock_quantity' => $newStock], 
                            "id = ?", 
                            [$item['article_id']]
                        );
                        
                        // Lagerbewegung protokollieren
                        Article::addStockMovement(
                            $item['article_id'], 
                            'in', 
                            $receivedQty, 
                            $oldStock, 
                            $newStock, 
                            'purchase', 
                            $id, 
                            'Wareneingang Bestellung ' . $order['order_number'],
                            $userId
                        );
                    }
                }
                
                if ($newReceived < $item['quantity']) {
                    $allReceived = false;
                }
                if ($newReceived > 0) {
                    $partialReceived = true;
                }
            }
            
            // Status aktualisieren
            $newStatus = $allReceived ? 'received' : ($partialReceived ? 'partial' : 'confirmed');
            db()->update('purchase_orders', 
                ['status' => $newStatus, 'actual_delivery' => date('Y-m-d')], 
                "id = ?", 
                [$id]
            );
            
            db()->commit();
            
            return ['success' => true, 'message' => 'Wareneingang gebucht'];
            
        } catch (Exception $e) {
            db()->rollback();
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }
    
    /**
     * Bestellnummer generieren (echte Bestellung)
     */
    public static function generateOrderNumber() {
        return Settings::generateDocumentNumber('purchase');
    }

    /**
     * Nummer für Bestellvorschlag (eigener Nummernkreis BV-…)
     */
    public static function generateSuggestionOrderNumber() {
        $year = date('y');
        $prefix = 'BV';
        $like = $prefix . '-' . $year . '-%';
        $row = db()->fetchOne(
            "SELECT MAX(CAST(SUBSTRING_INDEX(order_number, '-', -1) AS UNSIGNED)) AS max_num
             FROM purchase_orders
             WHERE order_number LIKE ?",
            [$like]
        );
        $seq = max(1, (int)($row['max_num'] ?? 0) + 1);
        $guard = 0;
        do {
            $number = $prefix . '-' . $year . '-' . str_pad((string)$seq, 4, '0', STR_PAD_LEFT);
            $exists = db()->fetchOne('SELECT id FROM purchase_orders WHERE order_number = ? LIMIT 1', [$number]);
            if (!$exists) {
                return $number;
            }
            $seq++;
            $guard++;
        } while ($guard < 100);
        return $number;
    }
    
    /**
     * Lieferanten abrufen
     */
    public static function getSuppliers() {
        return db()->fetchAll("SELECT * FROM suppliers WHERE is_active = 1 ORDER BY company_name");
    }
    
    /**
     * Lieferant erstellen
     */
    /**
     * Summen der Bestellung aus Positionen neu berechnen
     */
    public static function recalculateOrderTotals($orderId) {
        $items = self::getItems($orderId);
        $subtotal = 0;
        foreach ($items as $it) {
            $subtotal += floatval($it['total_price']);
        }
        $order = self::getById($orderId);
        if (!$order) {
            return;
        }
        $taxRate = floatval($order['tax_rate'] ?? 20);
        $taxAmount = $subtotal * ($taxRate / 100);
        $total = $subtotal + $taxAmount;
        db()->update('purchase_orders', [
            'subtotal' => $subtotal,
            'tax_amount' => $taxAmount,
            'total_amount' => $total
        ], 'id = ?', [$orderId]);
    }

    /**
     * Entwurfs-Bestellung pro Lieferant für Nachbestellvorschläge (eine aktive pro Lieferant)
     */
    public static function getOrCreateReorderDraftPo($supplierId, $userId = null) {
        $row = db()->fetchOne(
            'SELECT id FROM purchase_orders WHERE supplier_id = ? AND status = ? AND is_reorder_suggestion = 1 ORDER BY id DESC LIMIT 1',
            [$supplierId, 'draft']
        );
        if ($row) {
            return (int) $row['id'];
        }
        $orderNumber = self::generateSuggestionOrderNumber();
        $id = (int) db()->insert('purchase_orders', [
            'order_number' => $orderNumber,
            'supplier_id' => $supplierId,
            'project_id' => null,
            'status' => 'draft',
            'order_date' => date('Y-m-d'),
            'subtotal' => 0,
            'tax_rate' => 20,
            'tax_amount' => 0,
            'total_amount' => 0,
            'notes' => null,
            'internal_notes' => 'Nachbestellvorschlag (Mindestbestand) – bitte prüfen und freigeben.',
            'user_id' => $userId,
            'is_reorder_suggestion' => 1
        ]);
        if (db()->columnExists('purchase_orders', 'suggestion_kind')) {
            db()->update('purchase_orders', ['suggestion_kind' => 'min_stock'], 'id = ?', [$id]);
        }
        return $id;
    }

    /**
     * Entwurfs-Bestellvorschlag pro Lieferant + Kundenauftrag (getrennt vom Mindestbestand).
     */
    public static function getOrCreateSalesOrderSuggestionPo($supplierId, $salesOrderId, $projectId = null, $userId = null) {
        $db = db();
        if (!$db->columnExists('purchase_orders', 'sales_order_id')) {
            return self::getOrCreateReorderDraftPo($supplierId, $userId);
        }
        $row = $db->fetchOne(
            'SELECT id FROM purchase_orders WHERE supplier_id = ? AND status = ? AND is_reorder_suggestion = 1 AND sales_order_id = ? ORDER BY id DESC LIMIT 1',
            [(int)$supplierId, 'draft', (int)$salesOrderId]
        );
        if ($row) {
            $poId = (int)$row['id'];
            if ($projectId) {
                $db->update('purchase_orders', ['project_id' => (int)$projectId], 'id = ?', [$poId]);
            }
            return $poId;
        }
        $salesOrder = $db->fetchOne('SELECT order_number, project_id FROM orders WHERE id = ?', [(int)$salesOrderId]);
        $orderNo = (string)($salesOrder['order_number'] ?? (string)$salesOrderId);
        $projId = $projectId ?: (int)($salesOrder['project_id'] ?? 0) ?: null;
        $orderNumber = self::generateSuggestionOrderNumber();
        $insert = [
            'order_number' => $orderNumber,
            'supplier_id' => (int)$supplierId,
            'project_id' => $projId,
            'sales_order_id' => (int)$salesOrderId,
            'status' => 'draft',
            'order_date' => date('Y-m-d'),
            'subtotal' => 0,
            'tax_rate' => 20,
            'tax_amount' => 0,
            'total_amount' => 0,
            'notes' => null,
            'internal_notes' => 'Bestellvorschlag aus Auftrag ' . $orderNo . ' — bitte prüfen und in Bestellung umwandeln.',
            'user_id' => $userId,
            'is_reorder_suggestion' => 1,
        ];
        if ($db->columnExists('purchase_orders', 'suggestion_kind')) {
            $insert['suggestion_kind'] = 'sales_order';
        }
        return (int)$db->insert('purchase_orders', $insert);
    }

    /** @return list<array<string,mixed>> */
    public static function getSuggestionsForSalesOrder($salesOrderId) {
        if (!db()->columnExists('purchase_orders', 'sales_order_id')) {
            return [];
        }
        return db()->fetchAll(
            "SELECT po.*, s.company_name AS supplier_name
             FROM purchase_orders po
             LEFT JOIN suppliers s ON po.supplier_id = s.id
             WHERE po.sales_order_id = ? AND po.is_reorder_suggestion = 1 AND po.status = 'draft'
             ORDER BY po.id ASC",
            [(int)$salesOrderId]
        );
    }

    /**
     * Position zu Bestellvorschlag hinzufügen oder Menge erhöhen.
     */
    private static function addOrMergeSuggestionLine($poId, $article, $qty, $salesOrderItemId = null) {
        $db = db();
        $articleId = (int)($article['id'] ?? 0);
        $unitPrice = (float)($article['purchase_price'] ?? 0);
        $existingLine = null;
        if ($salesOrderItemId && $db->columnExists('purchase_order_items', 'sales_order_item_id')) {
            $existingLine = $db->fetchOne(
                'SELECT * FROM purchase_order_items WHERE order_id = ? AND sales_order_item_id = ? LIMIT 1',
                [(int)$poId, (int)$salesOrderItemId]
            );
        }
        if (!$existingLine) {
            $existingLine = $db->fetchOne(
                'SELECT * FROM purchase_order_items WHERE order_id = ? AND article_id = ? LIMIT 1',
                [(int)$poId, $articleId]
            );
        }
        if ($existingLine) {
            $newQty = (float)$existingLine['quantity'] + (float)$qty;
            $db->update('purchase_order_items', [
                'quantity' => $newQty,
                'total_price' => round($newQty * $unitPrice, 2),
            ], 'id = ?', [(int)$existingLine['id']]);
            return (int)$existingLine['id'];
        }
        $pos = $db->fetchOne('SELECT COALESCE(MAX(position),0)+1 AS p FROM purchase_order_items WHERE order_id = ?', [(int)$poId]);
        $line = [
            'order_id' => (int)$poId,
            'article_id' => $articleId,
            'position' => (int)($pos['p'] ?? 1),
            'description' => trim(($article['article_number'] ?? '') . ' ' . ($article['name'] ?? '')),
            'quantity' => (float)$qty,
            'received_quantity' => 0,
            'unit' => $article['unit'] ?? 'Stk',
            'unit_price' => $unitPrice,
            'total_price' => round((float)$qty * $unitPrice, 2),
        ];
        if ($salesOrderItemId && $db->columnExists('purchase_order_items', 'sales_order_item_id')) {
            $line['sales_order_item_id'] = (int)$salesOrderItemId;
        }
        $lineId = (int)$db->insert('purchase_order_items', $line);
        self::recalculateOrderTotals((int)$poId);
        return $lineId;
    }

    /**
     * Bestellvorschlag aus beauftragtem Auftrag (Fehlmengen oder alle Artikelpositionen).
     *
     * @param 'shortage'|'full' $quantityMode
     */
    public static function createSuggestionsFromSalesOrder($salesOrderId, $userId = null, $quantityMode = 'shortage') {
        require_once __DIR__ . '/../orders/order.class.php';
        $built = Order::buildProcurementLines((int)$salesOrderId, $quantityMode);
        if (empty($built['success'])) {
            return ['success' => false, 'message' => (string)($built['message'] ?? 'Keine Positionen')];
        }
        $lines = $built['lines'] ?? [];
        if ($lines === []) {
            $parts = [];
            if ((int)($built['skipped_no_article'] ?? 0) > 0) {
                $parts[] = (int)$built['skipped_no_article'] . ' Position(en) ohne Artikel-Verknüpfung';
            }
            if ((int)($built['skipped_no_supplier'] ?? 0) > 0) {
                $parts[] = (int)$built['skipped_no_supplier'] . ' Artikel ohne Lieferant';
            }
            if (($built['quantity_mode'] ?? 'shortage') === 'shortage' && (int)($built['skipped_no_shortage'] ?? 0) > 0) {
                $parts[] = (int)$built['skipped_no_shortage'] . ' Position(en) mit ausreichendem Lagerbestand (keine Fehlmenge)';
            }
            if ((int)($built['skipped_service'] ?? 0) > 0) {
                $parts[] = (int)$built['skipped_service'] . ' Dienstleistung(en) übersprungen';
            }
            $detail = $parts !== [] ? implode('; ', $parts) . '.' : 'Artikel mit Lieferant erforderlich.';
            $hint = (($built['quantity_mode'] ?? 'shortage') === 'shortage')
                ? ' Tipp: «Vorschlag (alle Artikel)» nutzen, wenn unabhängig vom Lager bestellt werden soll.'
                : '';
            return ['success' => false, 'message' => 'Keine bestellbaren Positionen gefunden. ' . $detail . $hint];
        }
        $order = db()->fetchOne('SELECT * FROM orders WHERE id = ?', [(int)$salesOrderId]);
        $projectId = !empty($order['project_id']) ? (int)$order['project_id'] : null;
        $added = 0;
        $poIds = [];
        $skippedNoSupplier = (int)($built['skipped_no_supplier'] ?? 0);

        foreach ($lines as $line) {
            $supplierId = (int)($line['supplier_id'] ?? 0);
            $articleId = (int)($line['article_id'] ?? 0);
            $qty = (float)($line['quantity'] ?? 0);
            if ($supplierId <= 0 || $articleId <= 0 || $qty <= 0) {
                continue;
            }
            $article = db()->fetchOne('SELECT * FROM articles WHERE id = ?', [$articleId]);
            if (!$article) {
                continue;
            }
            $poId = self::getOrCreateSalesOrderSuggestionPo($supplierId, (int)$salesOrderId, $projectId, $userId);
            self::addOrMergeSuggestionLine($poId, $article, $qty, (int)($line['sales_order_item_id'] ?? 0));
            $poIds[$poId] = true;
            $added++;
        }

        if ($added === 0) {
            return ['success' => false, 'message' => 'Keine Positionen konnten angelegt werden.'];
        }

        $procItemIds = [];
        foreach ($lines as $line) {
            $salesItemId = (int)($line['sales_order_item_id'] ?? 0);
            if ($salesItemId > 0) {
                $procItemIds[] = $salesItemId;
            }
        }
        if ($procItemIds !== []) {
            self::markLinkedSalesOrderProcurementSuggested((int)$salesOrderId, $procItemIds);
        }

        return [
            'success' => true,
            'added' => $added,
            'purchase_order_ids' => array_keys($poIds),
            'skipped_no_supplier' => $skippedNoSupplier,
        ];
    }

    /** Vorschlag in echte Bestellung umwandeln (pro Lieferant). */
    public static function convertSuggestionToOrder($purchaseOrderId) {
        $po = self::getById((int)$purchaseOrderId);
        if (!$po) {
            return ['success' => false, 'message' => 'Bestellvorschlag nicht gefunden.'];
        }
        if (empty($po['is_reorder_suggestion'])) {
            return ['success' => false, 'message' => 'Dieser Datensatz ist kein Bestellvorschlag.'];
        }
        if (($po['status'] ?? '') !== 'draft') {
            return ['success' => false, 'message' => 'Nur Entwürfe können umgewandelt werden.'];
        }
        $items = self::getItems((int)$purchaseOrderId);
        if ($items === []) {
            return ['success' => false, 'message' => 'Bestellvorschlag ohne Positionen kann nicht umgewandelt werden.'];
        }

        $internal = trim((string)($po['internal_notes'] ?? ''));
        $internal .= ($internal !== '' ? "\n\n" : '') . date('d.m.Y H:i') . ' — In Bestellung umgewandelt.';
        $update = [
            'is_reorder_suggestion' => 0,
            'order_number' => self::generateOrderNumber(),
            'internal_notes' => $internal,
        ];
        if (db()->columnExists('purchase_orders', 'suggestion_kind')) {
            $update['suggestion_kind'] = null;
        }
        db()->update('purchase_orders', $update, 'id = ?', [(int)$purchaseOrderId]);

        if (!empty($po['sales_order_id'])) {
            $procItemIds = [];
            foreach ($items as $it) {
                if (db()->columnExists('purchase_order_items', 'sales_order_item_id')) {
                    $salesItemId = (int)($it['sales_order_item_id'] ?? 0);
                    if ($salesItemId > 0) {
                        $procItemIds[] = $salesItemId;
                    }
                }
            }
            if ($procItemIds !== []) {
                self::markLinkedSalesOrderProcurementOrdered((int)$po['sales_order_id'], $procItemIds);
            }
        }

        return ['success' => true, 'message' => 'Bestellvorschlag wurde in eine Bestellung umgewandelt.', 'id' => (int)$purchaseOrderId];
    }

    /** Alle offenen Vorschläge eines Auftrags in Bestellungen umwandeln. */
    public static function convertAllSuggestionsForSalesOrder($salesOrderId) {
        $rows = self::getSuggestionsForSalesOrder((int)$salesOrderId);
        if ($rows === []) {
            return ['success' => false, 'message' => 'Keine offenen Bestellvorschläge für diesen Auftrag.'];
        }
        $converted = 0;
        foreach ($rows as $row) {
            $res = self::convertSuggestionToOrder((int)$row['id']);
            if (!empty($res['success'])) {
                $converted++;
            }
        }
        return ['success' => $converted > 0, 'converted' => $converted, 'message' => $converted . ' Bestellvorschlag/Vorschläge umgewandelt.'];
    }

    public static function deleteSuggestion($purchaseOrderId) {
        try {
            $po = self::getById((int)$purchaseOrderId);
            if (!$po || empty($po['is_reorder_suggestion'])) {
                return ['success' => false, 'message' => 'Bestellvorschlag nicht gefunden.'];
            }

            return self::delete((int)$purchaseOrderId);
        } catch (Throwable $e) {
            if (db()->inTransaction()) {
                db()->rollback();
            }
            error_log('PurchaseOrder::deleteSuggestion: ' . $e->getMessage());
            return ['success' => false, 'message' => 'Löschen fehlgeschlagen: ' . $e->getMessage()];
        }
    }

    /**
     * Dispositions-Vorschlag: Position in Entwurfs-Bestellvorschlag des Lieferanten legen/erhöhen.
     *
     * @return array{success:bool,message?:string,purchase_order_id?:int,order_number?:string}
     */
    public static function addDispositionSuggestionLine($articleId, $qty, $supplierId, $userId = null) {
        $db = db();
        if (!$db->columnExists('purchase_orders', 'is_reorder_suggestion')) {
            return ['success' => false, 'message' => 'Schema bitte aktualisieren (is_reorder_suggestion).'];
        }
        $articleId = (int) $articleId;
        $supplierId = (int) $supplierId;
        $qty = (float) $qty;
        if ($articleId < 1 || $supplierId < 1 || $qty <= 0) {
            return ['success' => false, 'message' => 'Artikel, Lieferant und Menge erforderlich.'];
        }
        $article = $db->fetchOne('SELECT * FROM articles WHERE id = ?', [$articleId]);
        if (!$article) {
            return ['success' => false, 'message' => 'Artikel nicht gefunden.'];
        }
        $poId = self::getOrCreateReorderDraftPo($supplierId, $userId);
        if ($db->columnExists('purchase_orders', 'suggestion_kind')) {
            $db->update('purchase_orders', ['suggestion_kind' => 'min_stock'], 'id = ?', [$poId]);
        }
        $internal = (string) ($db->fetchOne('SELECT internal_notes FROM purchase_orders WHERE id = ?', [$poId])['internal_notes'] ?? '');
        if (stripos($internal, 'Disposition') === false) {
            $note = trim($internal . ($internal !== '' ? "\n" : '') . 'Dispositions-Vorschlag (Meldebestand / Min-Max).');
            $db->update('purchase_orders', ['internal_notes' => $note], 'id = ?', [$poId]);
        }
        self::addOrMergeSuggestionLine($poId, $article, $qty, null);
        $po = self::getById($poId);
        return [
            'success' => true,
            'purchase_order_id' => $poId,
            'order_number' => (string) ($po['order_number'] ?? ''),
            'message' => 'Position im Bestellvorschlag hinterlegt.',
        ];
    }

    /**
     * Artikel unter Mindestbestand: je Lieferant eine Bestellung (Entwurf) mit Positionen anlegen/ergänzen.
     * Orientierung: VOP warehouse / create_po_from_suggestion – eine offene Draft-PO pro Lieferant.
     */
    public static function syncReorderSuggestionsFromLowStock($userId = null) {
        $db = db();
        if (!$db->columnExists('purchase_orders', 'is_reorder_suggestion')) {
            return ['lines_added' => 0, 'articles_checked' => 0, 'message' => 'Schema bitte aktualisieren (DB 2.0.0).'];
        }
        $articles = $db->fetchAll(
            "SELECT * FROM articles WHERE is_active = 1 AND (is_service = 0 OR is_service IS NULL)
             AND min_stock > 0 AND supplier_id IS NOT NULL
             AND stock_quantity <= min_stock"
        );
        $linesAdded = 0;
        foreach ($articles as $a) {
            $supplierId = (int) $a['supplier_id'];
            $exists = $db->fetchOne(
                'SELECT poi.id FROM purchase_order_items poi
                 INNER JOIN purchase_orders po ON poi.order_id = po.id
                 WHERE po.supplier_id = ? AND po.status = ? AND po.is_reorder_suggestion = 1
                 AND poi.article_id = ?',
                [$supplierId, 'draft', $a['id']]
            );
            if ($exists) {
                continue;
            }
            $need = max(0, (float) $a['min_stock'] - (float) $a['stock_quantity']);
            $qty = $need > 0 ? (int) ceil($need) : 1;
            if (!empty($a['max_stock']) && (float) $a['max_stock'] > 0) {
                $room = max(0, (float) $a['max_stock'] - (float) $a['stock_quantity']);
                if ($room < 1) {
                    continue;
                }
                $qty = min($qty, max(1, (int) ceil($room)));
            }
            $unitPrice = floatval($a['purchase_price'] ?? 0);
            $desc = trim(($a['article_number'] ?? '') . ' ' . ($a['name'] ?? ''));
            if ($desc === '') {
                $desc = 'Artikel #' . $a['id'];
            }
            $posRow = null;
            $poId = self::getOrCreateReorderDraftPo($supplierId, $userId);
            $posRow = $db->fetchOne(
                'SELECT COALESCE(MAX(position), 0) + 1 AS p FROM purchase_order_items WHERE order_id = ?',
                [$poId]
            );
            $position = (int) ($posRow['p'] ?? 1);
            $totalPrice = round($qty * $unitPrice, 2);
            db()->insert('purchase_order_items', [
                'order_id' => $poId,
                'article_id' => $a['id'],
                'position' => $position,
                'description' => $desc,
                'quantity' => $qty,
                'received_quantity' => 0,
                'unit' => $a['unit'] ?? 'Stk',
                'unit_price' => $unitPrice,
                'total_price' => $totalPrice
            ]);
            self::recalculateOrderTotals($poId);
            $linesAdded++;
        }
        return ['lines_added' => $linesAdded, 'articles_checked' => count($articles)];
    }

    /**
     * Bestellvorschlag gezielt aus Fehlmengen eines Auftrags erzeugen.
     *
     * @param int $orderId
     * @param array<int,array<string,mixed>> $shortages
     * @param int|null $userId
     */
    public static function createSuggestionsForOrderShortages($orderId, $shortages, $userId = null) {
        return self::createSuggestionsFromSalesOrder((int)$orderId, $userId, 'shortage');
    }

    public static function createSupplier($data) {
        try {
            $nullIfEmpty = function($value) {
                return (isset($value) && $value !== '') ? $value : null;
            };
            
            $supplierData = [
                'company_name' => $data['company_name'],
                'contact_person' => $nullIfEmpty($data['contact_person'] ?? null),
                'email' => $nullIfEmpty($data['email'] ?? null),
                'phone' => $nullIfEmpty($data['phone'] ?? null),
                'street' => $nullIfEmpty($data['street'] ?? null),
                'zip_code' => $nullIfEmpty($data['zip_code'] ?? null),
                'city' => $nullIfEmpty($data['city'] ?? null),
                'country' => $data['country'] ?? 'Deutschland',
                'vat_id' => $nullIfEmpty($data['vat_id'] ?? null),
                'payment_terms' => $nullIfEmpty($data['payment_terms'] ?? null),
                'delivery_time_days' => intval($data['delivery_time_days'] ?? 0),
                'notes' => $nullIfEmpty($data['notes'] ?? null)
            ];
            
            $id = db()->insert('suppliers', $supplierData);
            return ['success' => true, 'id' => $id];
            
        } catch (Exception $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }
}
