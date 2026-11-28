<?php
/**
 * Angebote Modul Klasse
 * CRM & ERP System
 */

require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../settings/settings.class.php';

class Offer {
    
    /**
     * Alle Angebote holen
     */
    public static function getAll($filters = [], $limit = 50, $offset = 0) {
        $sql = "SELECT o.*, c.company_name, c.first_name, c.last_name, c.email,
                       u.first_name as user_first_name, u.last_name as user_last_name
                FROM offers o 
                JOIN customers c ON o.customer_id = c.id 
                LEFT JOIN users u ON o.user_id = u.id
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
            $sql .= " AND DATE(o.created_at) >= ?";
            $params[] = $filters['date_from'];
        }
        if (!empty($filters['date_to'])) {
            $sql .= " AND DATE(o.created_at) <= ?";
            $params[] = $filters['date_to'];
        }
        
        if (!empty($filters['search'])) {
            $sql .= " AND (o.offer_number LIKE ? OR o.title LIKE ? OR c.company_name LIKE ? OR c.last_name LIKE ?)";
            $search = "%{$filters['search']}%";
            $params = array_merge($params, [$search, $search, $search, $search]);
        }
        
        $sql .= " ORDER BY o.created_at DESC LIMIT ? OFFSET ?";
        $params[] = $limit;
        $params[] = $offset;
        
        return db()->fetchAll($sql, $params);
    }
    
    /**
     * Einzelnes Angebot holen
     */
    public static function getById($id) {
        return db()->fetchOne(
            "SELECT o.*, c.company_name, c.salutation, c.first_name, c.last_name, 
                    c.street, c.zip_code, c.city, c.country, c.email, c.phone, c.vat_id,
                    u.first_name as user_first_name, u.last_name as user_last_name
             FROM offers o 
             JOIN customers c ON o.customer_id = c.id 
             LEFT JOIN users u ON o.user_id = u.id
             WHERE o.id = ?",
            [$id]
        );
    }
    
    /**
     * Angebotsnummer generieren
     */
    public static function generateOfferNumber() {
        return Settings::generateDocumentNumber('offer');
    }
    
    /**
     * Angebot erstellen
     */
    public static function create($data, $items) {
        $db = db();
        
        // Hilfsfunktion für NULL-Werte
        $nullIfEmpty = function($value) {
            return (isset($value) && $value !== '') ? $value : null;
        };
        
        try {
            $db->beginTransaction();
            
            // Angebotsnummer immer aus der zentralen Vergabe (inkl. aktuellem Jahr).
            $data['offer_number'] = self::generateOfferNumber();
            
            // Summen berechnen
            $totals = self::calculateTotals($items, $data['discount_percent'] ?? 0, $data['tax_rate'] ?? 20);
            
            $offerData = [
                'offer_number' => $data['offer_number'],
                'customer_id' => $data['customer_id'],
                'contact_id' => $nullIfEmpty($data['contact_id'] ?? null),
                'project_id' => $nullIfEmpty($data['project_id'] ?? null),
                'user_id' => $nullIfEmpty($data['user_id'] ?? null),
                'title' => $nullIfEmpty($data['title'] ?? null),
                'description' => $nullIfEmpty($data['description'] ?? null),
                'status' => $nullIfEmpty($data['status'] ?? 'draft'),
                'valid_until' => $nullIfEmpty($data['valid_until'] ?? null),
                'subtotal' => $totals['subtotal'],
                'discount_percent' => $data['discount_percent'] ?? 0,
                'discount_amount' => $totals['discount_amount'],
                'tax_rate' => $data['tax_rate'] ?? 20,
                'tax_amount' => $totals['tax_amount'],
                'total_amount' => $totals['total_amount'],
                'notes' => $nullIfEmpty($data['notes'] ?? null),
                'internal_notes' => $nullIfEmpty($data['internal_notes'] ?? null),
                'payment_term_id' => $nullIfEmpty($data['payment_term_id'] ?? null)
            ];
            
            $offerId = $db->insert('offers', $offerData);
            
            // Positionen speichern
            foreach ($items as $item) {
                $itemData = [
                    'offer_id' => $offerId,
                    'position' => $item['position'],
                    'item_type' => $item['item_type'] ?? 'normal',
                    'outline_position' => isset($item['outline_position']) && $item['outline_position'] !== '' ? intval($item['outline_position']) : null,
                    'description' => $item['description'],
                    'quantity' => $item['quantity'],
                    'unit' => $item['unit'] ?? 'Stk',
                    'unit_price' => $item['unit_price'],
                    'discount_percent' => $item['discount_percent'] ?? 0,
                    'discount_amount' => $item['discount_amount'] ?? 0,
                    'total_price' => $item['total_price']
                ];
                $db->insert('offer_items', $itemData);
            }
            
            $db->commit();
            
            return ['success' => true, 'offer_id' => $offerId];
            
        } catch (Exception $e) {
            $db->rollback();
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }
    
    /**
     * Angebot aktualisieren
     */
    public static function update($id, $data, $items) {
        $db = db();
        
        // Hilfsfunktion für NULL-Werte
        $nullIfEmpty = function($value) {
            return (isset($value) && $value !== '') ? $value : null;
        };
        
        try {
            $db->beginTransaction();
            
            // Summen berechnen
            $totals = self::calculateTotals($items, $data['discount_percent'] ?? 0, $data['tax_rate'] ?? 20);
            
            $offerData = [
                'customer_id' => $data['customer_id'],
                'contact_id' => $nullIfEmpty($data['contact_id'] ?? null),
                'project_id' => $nullIfEmpty($data['project_id'] ?? null),
                'user_id' => $nullIfEmpty($data['user_id'] ?? null),
                'title' => $nullIfEmpty($data['title'] ?? null),
                'description' => $nullIfEmpty($data['description'] ?? null),
                'status' => $nullIfEmpty($data['status'] ?? 'draft'),
                'valid_until' => $nullIfEmpty($data['valid_until'] ?? null),
                'subtotal' => $totals['subtotal'],
                'discount_percent' => $data['discount_percent'] ?? 0,
                'discount_amount' => $totals['discount_amount'],
                'tax_rate' => $data['tax_rate'] ?? 20,
                'tax_amount' => $totals['tax_amount'],
                'total_amount' => $totals['total_amount'],
                'notes' => $nullIfEmpty($data['notes'] ?? null),
                'internal_notes' => $nullIfEmpty($data['internal_notes'] ?? null),
                'payment_term_id' => $nullIfEmpty($data['payment_term_id'] ?? null)
            ];
            
            $db->update('offers', $offerData, 'id = ?', [$id]);
            
            // Alte Positionen löschen
            $db->delete('offer_items', 'offer_id = ?', [$id]);
            
            // Neue Positionen speichern
            foreach ($items as $item) {
                $itemData = [
                    'offer_id' => $id,
                    'position' => $item['position'],
                    'item_type' => $item['item_type'] ?? 'normal',
                    'outline_position' => isset($item['outline_position']) && $item['outline_position'] !== '' ? intval($item['outline_position']) : null,
                    'description' => $item['description'],
                    'quantity' => $item['quantity'],
                    'unit' => $item['unit'] ?? 'Stk',
                    'unit_price' => $item['unit_price'],
                    'discount_percent' => $item['discount_percent'] ?? 0,
                    'discount_amount' => $item['discount_amount'] ?? 0,
                    'total_price' => $item['total_price']
                ];
                $db->insert('offer_items', $itemData);
            }
            
            $db->commit();
            
            return ['success' => true, 'message' => 'Angebot erfolgreich aktualisiert.'];
            
        } catch (Exception $e) {
            $db->rollback();
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }
    
    /**
     * Angebot löschen
     */
    public static function delete($id) {
        $db = db();
        
        try {
            $db->beginTransaction();
            
            // Prüfe ob Angebot in Auftrag umgewandelt wurde
            $order = $db->fetchOne("SELECT id FROM orders WHERE offer_id = ?", [$id]);
            if ($order) {
                $db->rollback();
                return ['success' => false, 'message' => 'Angebot kann nicht gelöscht werden. Es wurde bereits in einen Auftrag umgewandelt.'];
            }
            
            $db->delete('offer_items', 'offer_id = ?', [$id]);
            $db->delete('offers', 'id = ?', [$id]);
            
            $db->commit();
            
            return ['success' => true, 'message' => 'Angebot erfolgreich gelöscht.'];
            
        } catch (Exception $e) {
            $db->rollback();
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }
    
    /**
     * Positionen eines Angebots holen
     */
    public static function getItems($offerId) {
        return db()->fetchAll(
            "SELECT * FROM offer_items WHERE offer_id = ? ORDER BY id ASC",
            [$offerId]
        );
    }
    
    /**
     * Angebot in Auftrag umwandeln
     */
    public static function convertToOrder($offerId, $userId = null) {
        $db = db();
        
        try {
            $db->beginTransaction();
            
            $offer = self::getById($offerId);
            if (!$offer) {
                throw new Exception('Angebot nicht gefunden.');
            }
            
            if ($offer['status'] !== 'accepted') {
                throw new Exception('Nur akzeptierte Angebote können in Aufträge umgewandelt werden.');
            }
            
            // Prüfe ob bereits umgewandelt
            $existingOrder = $db->fetchOne("SELECT id FROM orders WHERE offer_id = ?", [$offerId]);
            if ($existingOrder) {
                throw new Exception('Dieses Angebot wurde bereits in einen Auftrag umgewandelt.');
            }
            
            require_once __DIR__ . '/../orders/order.class.php';
            $orderNumber = Order::generateOrderNumber();
            
            // Null-Werte sicher behandeln
            $nullIfEmpty = function($value) {
                return (isset($value) && $value !== '') ? $value : null;
            };
            
            // Auftrag erstellen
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
                'tax_rate' => floatval($offer['tax_rate'] ?? 19),
                'tax_amount' => floatval($offer['tax_amount'] ?? 0),
                'total_amount' => floatval($offer['total_amount'] ?? 0),
                'notes' => $nullIfEmpty($offer['notes'] ?? null),
                'internal_notes' => $nullIfEmpty($offer['internal_notes'] ?? null)
            ];
            
            $orderId = $db->insert('orders', $orderData);
            
            // Positionen kopieren
            $items = self::getItems($offerId);
            foreach ($items as $item) {
                $itemData = [
                    'order_id' => $orderId,
                    'position' => intval($item['position'] ?? 1),
                    'item_type' => $item['item_type'] ?? 'normal',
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
            
            return ['success' => true, 'order_id' => $orderId, 'message' => 'Angebot erfolgreich in Auftrag umgewandelt.'];
            
        } catch (Exception $e) {
            $db->rollback();
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }
    
    /**
     * Summen berechnen
     */
    private static function calculateTotals($items, $discountPercent, $taxRate) {
        $subtotal = 0;
        
        foreach ($items as $item) {
            $type = $item['item_type'] ?? 'normal';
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
    
    /**
     * Anzahl der Angebote zählen
     */
    public static function count($status = null) {
        $sql = "SELECT COUNT(*) as count FROM offers";
        $params = [];
        
        if ($status) {
            $sql .= " WHERE status = ?";
            $params[] = $status;
        }
        
        $result = db()->fetchOne($sql, $params);
        return $result['count'];
    }
}

?>