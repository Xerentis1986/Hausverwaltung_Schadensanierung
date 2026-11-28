<?php
/**
 * Aufträge Modul Klasse
 * CRM & ERP System
 */

require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../settings/settings.class.php';
require_once __DIR__ . '/../purchase_orders/purchase_order.class.php';

class Order {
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

        if (($order['status'] ?? '') !== 'confirmed') {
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
            $articleId = (int)($item['article_id'] ?? 0);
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

    public static function getCurrentShortages($orderId) {
        $sync = self::syncReservationsForOrder((int)$orderId);
        return $sync['shortages'] ?? [];
    }
    private static function sanitizeItemType($itemType) {
        $type = (string)$itemType;
        if (in_array($type, ['optional', 'alternative'], true)) {
            return 'normal';
        }
        return in_array($type, ['normal', 'info', 'title'], true) ? $type : 'normal';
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
        
        $sql .= " ORDER BY o.created_at DESC LIMIT ? OFFSET ?";
        $params[] = $limit;
        $params[] = $offset;
        
        return db()->fetchAll($sql, $params);
    }
    
    public static function getById($id) {
        return db()->fetchOne(
            "SELECT o.*, c.* FROM orders o 
             JOIN customers c ON o.customer_id = c.id 
             WHERE o.id = ?",
            [$id]
        );
    }
    
    public static function generateOrderNumber() {
        return Settings::generateDocumentNumber('order');
    }
    
    public static function getItems($orderId) {
        return db()->fetchAll(
            "SELECT * FROM order_items WHERE order_id = ? ORDER BY position",
            [$orderId]
        );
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
            
            $orderId = $db->insert('orders', $orderData);
            
            // Positionen kopieren
            $items = $db->fetchAll("SELECT * FROM offer_items WHERE offer_id = ?", [$offerId]);
            foreach ($items as $item) {
                $itemData = [
                    'order_id' => $orderId,
                    'article_id' => !empty($item['article_id']) ? (int)$item['article_id'] : null,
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
                $db->insert('order_items', $itemData);
            }
            
            $db->commit();

            $reservationResult = self::syncReservationsForOrder($orderId);
            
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
            
            $orderId = $db->insert('orders', $orderData);
            
            // Positionen speichern
            foreach ($items as $item) {
                $itemData = [
                    'order_id' => $orderId,
                    'article_id' => !empty($item['article_id']) ? (int)$item['article_id'] : null,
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
                $db->insert('order_items', $itemData);
            }
            
            $db->commit();

            $reservationResult = self::syncReservationsForOrder($orderId);
            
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
            $db->delete('orders', "id = ?", [$id]);
            
            $db->commit();
            
            return ['success' => true, 'message' => 'Auftrag gelöscht'];
            
        } catch (Exception $e) {
            $db->rollback();
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }
}

?>