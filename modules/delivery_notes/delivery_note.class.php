<?php
/**
 * Lieferschein Modul Klasse
 */

require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../settings/settings.class.php';
require_once __DIR__ . '/../documents/document_line_items.php';

class DeliveryNote {
    public static function getAll($filters = [], $limit = 50, $offset = 0) {
        $sql = "SELECT d.*, c.company_name, c.first_name, c.last_name
                FROM delivery_notes d
                JOIN customers c ON d.customer_id = c.id
                WHERE 1=1";
        $params = [];

        if (!empty($filters['status'])) {
            $sql .= " AND d.status = ?";
            $params[] = $filters['status'];
        }
        if (!empty($filters['customer_id'])) {
            $sql .= " AND d.customer_id = ?";
            $params[] = (int)$filters['customer_id'];
        }

        $orderSql = (isset($filters['order_sql']) && is_string($filters['order_sql']) && $filters['order_sql'] !== '')
            ? $filters['order_sql']
            : 'd.created_at DESC';
        $sql .= " ORDER BY {$orderSql} LIMIT ? OFFSET ?";
        $params[] = (int)$limit;
        $params[] = (int)$offset;

        return db()->fetchAll($sql, $params);
    }

    public static function getById($id) {
        return db()->fetchOne(
            "SELECT d.*, c.* FROM delivery_notes d
             JOIN customers c ON d.customer_id = c.id
             WHERE d.id = ?",
            [$id]
        );
    }

    public static function getItems($deliveryNoteId) {
        require_once __DIR__ . '/../documents/document_line_items.php';
        return document_line_items_fetch_for_document('delivery_note_items', 'delivery_note_id', (int)$deliveryNoteId);
    }

    public static function generateDeliveryNoteNumber() {
        return Settings::generateDocumentNumber('delivery_note');
    }

    public static function createFromOrder($orderId, $userId = null, $options = []) {
        $db = db();
        try {
            $db->beginTransaction();
            $order = $db->fetchOne("SELECT * FROM orders WHERE id = ?", [$orderId]);
            if (!$order) {
                throw new Exception('Auftrag nicht gefunden.');
            }

            $ignoreShortagePrompt = !empty($options['ignore_shortage_prompt']);
            require_once __DIR__ . '/../orders/order.class.php';
            $shortages = Order::getCurrentShortages((int)$orderId);
            if (!empty($shortages) && !$ignoreShortagePrompt) {
                $needsPrompt = false;
                foreach ($shortages as $s) {
                    $orderItemId = (int)($s['order_item_id'] ?? 0);
                    if ($orderItemId <= 0) {
                        $needsPrompt = true;
                        break;
                    }
                    $row = $db->fetchOne("SELECT procurement_status FROM order_items WHERE id = ? AND order_id = ?", [$orderItemId, (int)$orderId]);
                    if (($row['procurement_status'] ?? '') !== 'ordered') {
                        $needsPrompt = true;
                        break;
                    }
                }
                if ($needsPrompt) {
                    throw new Exception('Für diesen Auftrag bestehen Fehlmengen. Bitte zuerst Bestellvorschlag erzeugen oder Umwandlung explizit bestätigen.');
                }
            }

            $deliveryNoteId = $db->insert('delivery_notes', [
                'delivery_note_number' => self::generateDeliveryNoteNumber(),
                'order_id' => (int)$orderId,
                'customer_id' => (int)$order['customer_id'],
                'contact_id' => !empty($order['contact_id']) ? (int)$order['contact_id'] : null,
                'project_id' => !empty($order['project_id']) ? (int)$order['project_id'] : null,
                'user_id' => $userId,
                'title' => $order['title'] ?? null,
                'description' => $order['description'] ?? null,
                'status' => 'draft',
                'delivery_date' => date('Y-m-d'),
                'subtotal' => (float)($order['subtotal'] ?? 0),
                'discount_percent' => (float)($order['discount_percent'] ?? 0),
                'discount_amount' => (float)($order['discount_amount'] ?? 0),
                'tax_rate' => (float)($order['tax_rate'] ?? 20),
                'tax_amount' => (float)($order['tax_amount'] ?? 0),
                'total_amount' => (float)($order['total_amount'] ?? 0),
                'notes' => $order['notes'] ?? null,
                'internal_notes' => $order['internal_notes'] ?? null,
            ]);

            $orderItems = $db->fetchAll("SELECT * FROM order_items WHERE order_id = ? ORDER BY position ASC, id ASC", [$orderId]);
            $insertedRows = 0;
            foreach ($orderItems as $item) {
                $orderItemId = (int)($item['id'] ?? 0);
                if ($orderItemId <= 0) {
                    continue;
                }

                $sanType = document_line_item_sanitize_type($item['item_type'] ?? 'normal');

                // Nur Auftrag/Menge ausliefern; Überschriften/Gliederung/Info als strukturelle Zeilen übernehmen (ohne Lagermenge).
                if ($sanType !== 'normal') {
                    $db->insert('delivery_note_items', [
                        'delivery_note_id' => (int)$deliveryNoteId,
                        'order_item_id' => $orderItemId,
                        'article_id' => null,
                        'position' => (int)($item['position'] ?? 1),
                        'item_type' => $sanType,
                        'outline_position' => document_line_item_outline_nullable($item),
                        'description' => $item['description'] ?? '',
                        'quantity' => 0,
                        'unit' => $item['unit'] ?? '—',
                        'unit_price' => 0,
                        'discount_percent' => 0,
                        'discount_amount' => 0,
                        'total_price' => 0,
                    ]);
                    $insertedRows++;
                    continue;
                }

                $orderedQty = max(0, (float)($item['quantity'] ?? 0));
                if ($orderedQty <= 0) {
                    continue;
                }

                $alreadyDeliveredRow = $db->fetchOne(
                    "SELECT COALESCE(SUM(dni.quantity),0) AS q
                     FROM delivery_note_items dni
                     INNER JOIN delivery_notes dn ON dn.id = dni.delivery_note_id
                     WHERE dn.order_id = ? AND dni.order_item_id = ? AND dn.status <> 'cancelled'",
                    [(int)$orderId, $orderItemId]
                );
                $alreadyDelivered = (float)($alreadyDeliveredRow['q'] ?? 0);
                $remainingQty = max(0, $orderedQty - $alreadyDelivered);
                if ($remainingQty <= 0) {
                    continue;
                }

                $qtyToDeliver = $remainingQty;
                $articleId = (int)($item['article_id'] ?? 0);
                if ($articleId > 0) {
                    $article = $db->fetchOne("SELECT stock_quantity FROM articles WHERE id = ?", [$articleId]);
                    if (!$article) {
                        continue;
                    }
                    $reservedOthersRow = $db->fetchOne(
                        "SELECT COALESCE(SUM(sr.reserved_qty - sr.issued_qty), 0) AS q
                         FROM stock_reservations sr
                         WHERE sr.article_id = ? AND sr.status = 'reserved' AND sr.order_id <> ?",
                        [$articleId, (int)$orderId]
                    );
                    $availableNow = max(0, (float)($article['stock_quantity'] ?? 0) - (float)($reservedOthersRow['q'] ?? 0));
                    $qtyToDeliver = min($remainingQty, $availableNow);
                }

                if ($qtyToDeliver <= 0) {
                    continue;
                }

                $unitPrice = (float)($item['unit_price'] ?? 0);
                $lineSubtotal = $qtyToDeliver * $unitPrice;
                $discPct = (float)($item['discount_percent'] ?? 0);
                $discAmt = (float)($item['discount_amount'] ?? 0);
                $lineTotal = max(0, $lineSubtotal - ($lineSubtotal * $discPct / 100) - $discAmt);

                $db->insert('delivery_note_items', [
                    'delivery_note_id' => (int)$deliveryNoteId,
                    'order_item_id' => $orderItemId,
                    'article_id' => $articleId > 0 ? $articleId : null,
                    'position' => (int)($item['position'] ?? 1),
                    'item_type' => 'normal',
                    'outline_position' => document_line_item_outline_nullable($item),
                    'description' => $item['description'] ?? '',
                    'quantity' => $qtyToDeliver,
                    'unit' => $item['unit'] ?? 'Stk',
                    'unit_price' => $unitPrice,
                    'discount_percent' => $discPct,
                    'discount_amount' => $discAmt,
                    'total_price' => $lineTotal,
                ]);
                $insertedRows++;
            }

            if ($insertedRows <= 0) {
                throw new Exception('Aktuell keine auf Lager verfügbaren Positionen für diesen Auftrag.');
            }

            $sumRow = $db->fetchOne(
                "SELECT COALESCE(SUM(total_price),0) AS subtotal FROM delivery_note_items WHERE delivery_note_id = ? AND item_type = 'normal'",
                [(int)$deliveryNoteId]
            );
            $subtotal = (float)($sumRow['subtotal'] ?? 0);
            $discountPercent = (float)($order['discount_percent'] ?? 0);
            $discountAmount = $subtotal * ($discountPercent / 100);
            $taxRate = (float)($order['tax_rate'] ?? 20);
            $net = $subtotal - $discountAmount;
            $taxAmount = $net * ($taxRate / 100);
            $total = $net + $taxAmount;
            $db->update('delivery_notes', [
                'subtotal' => $subtotal,
                'discount_percent' => $discountPercent,
                'discount_amount' => $discountAmount,
                'tax_rate' => $taxRate,
                'tax_amount' => $taxAmount,
                'total_amount' => $total
            ], 'id = ?', [(int)$deliveryNoteId]);

            $db->commit();
            return ['success' => true, 'delivery_note_id' => $deliveryNoteId];
        } catch (Exception $e) {
            $db->rollback();
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    public static function create($data, $items) {
        return self::persist(null, $data, $items);
    }

    public static function update($id, $data, $items) {
        return self::persist((int)$id, $data, $items);
    }

    private static function persist($id, $data, $items) {
        $db = db();
        try {
            $db->beginTransaction();

            $subtotal = 0.0;
            foreach ($items as $item) {
                if (($item['item_type'] ?? 'normal') === 'normal') {
                    $subtotal += (float)($item['total_price'] ?? 0);
                }
            }
            $discountPercent = (float)($data['discount_percent'] ?? 0);
            $discountAmount = $subtotal * ($discountPercent / 100);
            $taxRate = (float)($data['tax_rate'] ?? 20);
            $net = $subtotal - $discountAmount;
            $taxAmount = $net * ($taxRate / 100);
            $total = $net + $taxAmount;

            $payload = [
                'customer_id' => (int)$data['customer_id'],
                'contact_id' => !empty($data['contact_id']) ? (int)$data['contact_id'] : null,
                'project_id' => !empty($data['project_id']) ? (int)$data['project_id'] : null,
                'title' => $data['title'] ?? null,
                'description' => $data['description'] ?? null,
                'status' => $data['status'] ?? 'draft',
                'delivery_date' => !empty($data['delivery_date']) ? $data['delivery_date'] : date('Y-m-d'),
                'subtotal' => $subtotal,
                'discount_percent' => $discountPercent,
                'discount_amount' => $discountAmount,
                'tax_rate' => $taxRate,
                'tax_amount' => $taxAmount,
                'total_amount' => $total,
                'notes' => $data['notes'] ?? null,
                'internal_notes' => $data['internal_notes'] ?? null,
            ];

            if ($id === null) {
                $payload['delivery_note_number'] = self::generateDeliveryNoteNumber();
                $payload['order_id'] = !empty($data['order_id']) ? (int)$data['order_id'] : null;
                $payload['user_id'] = !empty($data['user_id']) ? (int)$data['user_id'] : null;
                $id = (int)$db->insert('delivery_notes', $payload);
            } else {
                $db->update('delivery_notes', $payload, "id = ?", [$id]);
                $db->delete('delivery_note_items', "delivery_note_id = ?", [$id]);
            }

            foreach ($items as $item) {
                $db->insert('delivery_note_items', [
                    'delivery_note_id' => $id,
                    'article_id' => !empty($item['article_id']) ? (int)$item['article_id'] : null,
                    'position' => (int)($item['position'] ?? 1),
                    'item_type' => document_line_item_sanitize_type($item['item_type'] ?? 'normal'),
                    'outline_position' => document_line_item_outline_nullable($item),
                    'description' => $item['description'] ?? '',
                    'quantity' => (float)($item['quantity'] ?? 1),
                    'unit' => $item['unit'] ?? 'Stk',
                    'unit_price' => (float)($item['unit_price'] ?? 0),
                    'discount_percent' => (float)($item['discount_percent'] ?? 0),
                    'discount_amount' => (float)($item['discount_amount'] ?? 0),
                    'total_price' => (float)($item['total_price'] ?? 0),
                ]);
            }

            $db->commit();
            return ['success' => true, 'delivery_note_id' => $id];
        } catch (Exception $e) {
            $db->rollback();
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    public static function delete($id) {
        $db = db();
        try {
            $db->beginTransaction();
            $db->delete('delivery_note_items', "delivery_note_id = ?", [$id]);
            $db->delete('delivery_notes', "id = ?", [$id]);
            $db->commit();
            return ['success' => true];
        } catch (Exception $e) {
            $db->rollback();
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }
}

