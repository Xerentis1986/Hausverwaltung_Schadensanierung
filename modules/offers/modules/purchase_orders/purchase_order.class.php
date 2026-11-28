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
        }
        
        $sql .= " ORDER BY po.created_at DESC LIMIT ? OFFSET ?";
        $params[] = $limit;
        $params[] = $offset;
        
        return db()->fetchAll($sql, $params);
    }
    
    /**
     * Einzelne Bestellung abrufen
     */
    public static function getById($id) {
        $sql = "SELECT po.*, s.company_name as supplier_name, s.street as supplier_street, 
                       s.zip_code as supplier_zip, s.city as supplier_city, s.email as supplier_email,
                       p.name as project_name, p.project_number
                FROM purchase_orders po 
                LEFT JOIN suppliers s ON po.supplier_id = s.id 
                LEFT JOIN projects p ON po.project_id = p.id 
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
     * Bestellung löschen
     */
    public static function delete($id) {
        try {
            $order = self::getById($id);
            if (!$order) {
                return ['success' => false, 'message' => 'Bestellung nicht gefunden'];
            }
            
            // Nur Entwürfe können gelöscht werden
            if ($order['status'] !== 'draft') {
                return ['success' => false, 'message' => 'Nur Entwürfe können gelöscht werden'];
            }
            
            db()->delete('purchase_orders', "id = ?", [$id]);
            return ['success' => true, 'message' => 'Bestellung gelöscht'];
            
        } catch (Exception $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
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
     * Bestellnummer generieren
     */
    public static function generateOrderNumber() {
        return Settings::generateDocumentNumber('purchase');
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
        $orderNumber = self::generateOrderNumber();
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
        return $id;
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
        $db = db();
        $added = 0;
        $order = $db->fetchOne("SELECT * FROM orders WHERE id = ?", [(int)$orderId]);
        if (!$order) {
            return ['success' => false, 'message' => 'Auftrag nicht gefunden'];
        }

        foreach ($shortages as $s) {
            $articleId = (int)($s['article_id'] ?? 0);
            $missing = max(0, (float)($s['missing_qty'] ?? 0));
            if ($articleId <= 0 || $missing <= 0) {
                continue;
            }
            $article = $db->fetchOne("SELECT * FROM articles WHERE id = ?", [$articleId]);
            if (!$article || empty($article['supplier_id'])) {
                continue;
            }

            $poId = self::getOrCreateReorderDraftPo((int)$article['supplier_id'], $userId);
            if (!empty($order['project_id'])) {
                $db->update('purchase_orders', ['project_id' => (int)$order['project_id']], 'id = ?', [$poId]);
            }

            $existingLine = $db->fetchOne(
                "SELECT * FROM purchase_order_items WHERE order_id = ? AND article_id = ? LIMIT 1",
                [$poId, $articleId]
            );
            $qtyToOrder = (float)ceil($missing);
            $unitPrice = (float)($article['purchase_price'] ?? 0);
            if ($existingLine) {
                $newQty = (float)$existingLine['quantity'] + $qtyToOrder;
                $db->update('purchase_order_items', [
                    'quantity' => $newQty,
                    'total_price' => round($newQty * $unitPrice, 2)
                ], 'id = ?', [(int)$existingLine['id']]);
            } else {
                $pos = $db->fetchOne("SELECT COALESCE(MAX(position),0)+1 AS p FROM purchase_order_items WHERE order_id = ?", [$poId]);
                $db->insert('purchase_order_items', [
                    'order_id' => $poId,
                    'article_id' => $articleId,
                    'position' => (int)($pos['p'] ?? 1),
                    'description' => trim(($article['article_number'] ?? '') . ' ' . ($article['name'] ?? '')),
                    'quantity' => $qtyToOrder,
                    'received_quantity' => 0,
                    'unit' => $article['unit'] ?? 'Stk',
                    'unit_price' => $unitPrice,
                    'total_price' => round($qtyToOrder * $unitPrice, 2)
                ]);
            }
            self::recalculateOrderTotals($poId);
            $added++;
        }

        return ['success' => true, 'added' => $added];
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
