<?php
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../settings/settings.class.php';
require_once __DIR__ . '/../articles/article.class.php';

class IssueSlip {
    private static function resolveArticleFallbackFromDescription($description) {
        $desc = trim((string)$description);
        if ($desc === '') {
            return null;
        }

        // 1) Direkter Match über Artikelnummer im Text (bevorzugt längste Nummer)
        $byNumber = db()->fetchOne(
            "SELECT id, storage_location, barcode
             FROM articles
             WHERE article_number IS NOT NULL
               AND article_number <> ''
               AND ? LIKE CONCAT('%', article_number, '%')
             ORDER BY CHAR_LENGTH(article_number) DESC
             LIMIT 1",
            [$desc]
        );
        if ($byNumber) {
            return $byNumber;
        }

        // 2) Exakter Name
        $byName = db()->fetchOne(
            "SELECT id, storage_location, barcode
             FROM articles
             WHERE TRIM(name) = TRIM(?)
             LIMIT 1",
            [$desc]
        );
        if ($byName) {
            return $byName;
        }

        // 3) Teilstring über Name
        return db()->fetchOne(
            "SELECT id, storage_location, barcode
             FROM articles
             WHERE ? LIKE CONCAT('%', name, '%')
             ORDER BY CHAR_LENGTH(name) DESC
             LIMIT 1",
            [$desc]
        );
    }

    public static function generateNumber() {
        return Settings::generateDocumentNumber('issue_slip');
    }

    public static function getById($id) {
        return db()->fetchOne(
            "SELECT i.*, c.company_name, p.name AS project_name
             FROM issue_slips i
             LEFT JOIN customers c ON c.id = i.customer_id
             LEFT JOIN projects p ON p.id = i.project_id
             WHERE i.id = ?",
            [$id]
        );
    }

    public static function getItems($issueSlipId) {
        return db()->fetchAll(
            "SELECT isi.*, a.article_number, a.name AS article_name
             FROM issue_slip_items isi
             LEFT JOIN articles a ON a.id = isi.article_id
             WHERE isi.issue_slip_id = ?
             ORDER BY isi.id",
            [$issueSlipId]
        );
    }

    public static function getOpenForMobile() {
        return db()->fetchAll(
            "SELECT i.id, i.issue_slip_number, i.status, i.project_id, p.name AS project_name, c.company_name
             FROM issue_slips i
             LEFT JOIN projects p ON p.id = i.project_id
             LEFT JOIN customers c ON c.id = i.customer_id
             WHERE i.status IN ('draft','released','in_progress')
             ORDER BY i.created_at DESC
             LIMIT 200"
        );
    }

    public static function createFromDeliveryNote($deliveryNoteId, $userId = null) {
        $db = db();
        try {
            $db->beginTransaction();
            $dn = $db->fetchOne("SELECT * FROM delivery_notes WHERE id = ?", [$deliveryNoteId]);
            if (!$dn) {
                throw new Exception('Lieferschein nicht gefunden.');
            }
            $items = $db->fetchAll(
                "SELECT dni.*,
                        COALESCE(dni.article_id, oi.article_id, oi_pos.article_id) AS effective_article_id,
                        a.storage_location,
                        a.barcode
                 FROM delivery_note_items dni
                 INNER JOIN delivery_notes dn ON dn.id = dni.delivery_note_id
                 LEFT JOIN order_items oi ON oi.id = dni.order_item_id
                 LEFT JOIN order_items oi_pos ON oi_pos.order_id = dn.order_id AND oi_pos.position = dni.position
                 LEFT JOIN articles a ON a.id = COALESCE(dni.article_id, oi.article_id, oi_pos.article_id)
                 WHERE dni.delivery_note_id = ?
                 ORDER BY dni.position",
                [$deliveryNoteId]
            );
            if (empty($items)) {
                throw new Exception('Lieferschein enthält keine Positionen.');
            }

            $issueSlipId = $db->insert('issue_slips', [
                'issue_slip_number' => self::generateNumber(),
                'delivery_note_id' => (int)$deliveryNoteId,
                'order_id' => !empty($dn['order_id']) ? (int)$dn['order_id'] : null,
                'project_id' => !empty($dn['project_id']) ? (int)$dn['project_id'] : null,
                'customer_id' => !empty($dn['customer_id']) ? (int)$dn['customer_id'] : null,
                'status' => 'draft',
                'created_by' => $userId
            ]);

            foreach ($items as $it) {
                $effectiveArticleId = (int)($it['effective_article_id'] ?? 0);
                $fallbackArticle = null;
                if ($effectiveArticleId <= 0) {
                    $fallbackArticle = self::resolveArticleFallbackFromDescription($it['description'] ?? '');
                    $effectiveArticleId = (int)($fallbackArticle['id'] ?? 0);
                }
                if ($effectiveArticleId <= 0 || ($it['item_type'] ?? 'normal') !== 'normal') {
                    continue;
                }
                $scanCode = strtoupper(bin2hex(random_bytes(6)));
                $db->insert('issue_slip_items', [
                    'issue_slip_id' => (int)$issueSlipId,
                    'delivery_note_item_id' => (int)$it['id'],
                    'article_id' => $effectiveArticleId,
                    'description' => $it['description'] ?? '',
                    'storage_location' => $it['storage_location'] ?? ($fallbackArticle['storage_location'] ?? null),
                    'article_barcode' => $it['barcode'] ?? ($fallbackArticle['barcode'] ?? null),
                    'scan_code' => $scanCode,
                    'required_qty' => (float)($it['quantity'] ?? 0),
                    'issued_qty' => 0
                ]);
            }

            $createdItemsRow = $db->fetchOne(
                "SELECT COUNT(*) AS c FROM issue_slip_items WHERE issue_slip_id = ?",
                [(int)$issueSlipId]
            );
            $createdItemsCount = (int)($createdItemsRow['c'] ?? 0);
            if ($createdItemsCount <= 0) {
                $normalRowsRow = $db->fetchOne(
                    "SELECT COUNT(*) AS c FROM delivery_note_items WHERE delivery_note_id = ? AND item_type = 'normal'",
                    [(int)$deliveryNoteId]
                );
                $normalRows = (int)($normalRowsRow['c'] ?? 0);
                if ($normalRows > 0) {
                    throw new Exception('Es konnten keine Artikelpositionen übergeben werden. Bitte Auftragspositionen mit Artikeln verknüpfen und den Lieferschein danach neu erzeugen.');
                }
                throw new Exception('Lieferschein enthält keine artikelrelevanten Positionen für einen Ausfolgeschein.');
            }

            if (($dn['status'] ?? '') !== 'delivered' && ($dn['status'] ?? '') !== 'cancelled') {
                $db->update('delivery_notes', ['status' => 'in_delivery'], 'id = ?', [(int)$deliveryNoteId]);
            }

            if (!empty($dn['order_id'])) {
                self::markReservationsForIssueSlip((int)$dn['order_id']);
            }

            $db->commit();
            return ['success' => true, 'id' => (int)$issueSlipId];
        } catch (Exception $e) {
            $db->rollback();
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    public static function markReservationsForIssueSlip($orderId) {
        db()->query(
            "UPDATE stock_reservations SET status = 'reserved'
             WHERE order_id = ? AND status IN ('reserved','released')",
            [(int)$orderId]
        );
    }

    public static function setReleased($id) {
        db()->update('issue_slips', ['status' => 'released'], 'id = ?', [(int)$id]);
    }

    public static function saveSignature($id, $name, $dataUrl) {
        db()->update('issue_slips', [
            'signature_name' => trim((string)$name) !== '' ? trim((string)$name) : null,
            'signature_data' => trim((string)$dataUrl) !== '' ? (string)$dataUrl : null,
            'signed_at' => date('Y-m-d H:i:s')
        ], 'id = ?', [(int)$id]);
    }

    public static function update($id, array $data, array $items) {
        $db = db();
        try {
            $db->beginTransaction();
            $slip = $db->fetchOne("SELECT * FROM issue_slips WHERE id = ?", [(int)$id]);
            if (!$slip) {
                throw new Exception('Ausfolgeschein nicht gefunden.');
            }

            $allowedStatuses = ['draft', 'released', 'in_progress', 'completed', 'cancelled'];
            $status = in_array((string)($data['status'] ?? ''), $allowedStatuses, true)
                ? (string)$data['status']
                : (string)$slip['status'];

            $db->update('issue_slips', [
                'status' => $status,
                'notes' => trim((string)($data['notes'] ?? '')) !== '' ? trim((string)$data['notes']) : null
            ], 'id = ?', [(int)$id]);

            foreach ($items as $item) {
                $itemId = (int)($item['id'] ?? 0);
                if ($itemId <= 0) {
                    continue;
                }
                $current = $db->fetchOne(
                    "SELECT id, issued_qty FROM issue_slip_items WHERE id = ? AND issue_slip_id = ?",
                    [$itemId, (int)$id]
                );
                if (!$current) {
                    continue;
                }

                $requiredQty = max((float)$current['issued_qty'], (float)($item['required_qty'] ?? 0));
                $db->update('issue_slip_items', [
                    'description' => trim((string)($item['description'] ?? '')),
                    'storage_location' => trim((string)($item['storage_location'] ?? '')) !== '' ? trim((string)$item['storage_location']) : null,
                    'required_qty' => $requiredQty
                ], 'id = ?', [$itemId]);
            }

            $db->commit();
            return ['success' => true];
        } catch (Exception $e) {
            if ($db->inTransaction()) {
                $db->rollback();
            }
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    public static function delete($id) {
        $db = db();
        try {
            $db->beginTransaction();
            $slip = $db->fetchOne("SELECT * FROM issue_slips WHERE id = ?", [(int)$id]);
            if (!$slip) {
                throw new Exception('Ausfolgeschein nicht gefunden.');
            }

            $issuedRow = $db->fetchOne(
                "SELECT COALESCE(SUM(issued_qty),0) AS q FROM issue_slip_items WHERE issue_slip_id = ?",
                [(int)$id]
            );
            if ((float)($issuedRow['q'] ?? 0) > 0) {
                throw new Exception('Ausfolgeschein kann nicht gelöscht werden, da bereits Lagerbewegungen gebucht wurden.');
            }

            $db->delete('issue_slip_items', "issue_slip_id = ?", [(int)$id]);
            $db->delete('issue_slips', "id = ?", [(int)$id]);
            $db->commit();
            return ['success' => true];
        } catch (Exception $e) {
            if ($db->inTransaction()) {
                $db->rollback();
            }
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    public static function processScan($issueSlipId, $scanCode, $qty, $userId = null, $warehouseId = null) {
        $db = db();
        try {
            $db->beginTransaction();
            $slip = $db->fetchOne("SELECT * FROM issue_slips WHERE id = ?", [(int)$issueSlipId]);
            if (!$slip) {
                throw new Exception('Ausfolgeschein nicht gefunden.');
            }
            if (!in_array($slip['status'], ['draft', 'released', 'in_progress'], true)) {
                throw new Exception('Ausfolgeschein ist nicht für Ausgabe freigegeben.');
            }

            $item = $db->fetchOne(
                "SELECT * FROM issue_slip_items WHERE issue_slip_id = ? AND scan_code = ?",
                [(int)$issueSlipId, trim((string)$scanCode)]
            );
            if (!$item) {
                throw new Exception('Ungültiger Barcode für diesen Ausfolgeschein.');
            }
            $qty = max(0.01, (float)$qty);
            $remaining = (float)$item['required_qty'] - (float)$item['issued_qty'];
            if ($remaining <= 0) {
                throw new Exception('Position bereits vollständig ausgegeben.');
            }
            $issueQty = min($qty, $remaining);

            $article = Article::getById((int)$item['article_id']);
            if (!$article) {
                throw new Exception('Artikel nicht gefunden.');
            }
            $oldStock = (float)($article['stock_quantity'] ?? 0);
            if ($oldStock < $issueQty) {
                throw new Exception('Nicht genug Lagerbestand für Ausbuchung.');
            }
            $newStock = $oldStock - $issueQty;
            $db->update('articles', ['stock_quantity' => $newStock], 'id = ?', [(int)$item['article_id']]);
            $whNote = '';
            $warehouseId = $warehouseId !== null ? (int) $warehouseId : 0;
            if ($warehouseId > 0) {
                $svc = __DIR__ . '/../mehrlager/mehrlager.service.class.php';
                if (is_file($svc)) {
                    require_once $svc;
                    if (class_exists('MehrlagerService') && MehrlagerService::isAvailable()) {
                        MehrlagerService::adjustStock($warehouseId, (int) $item['article_id'], -$issueQty);
                        $wh = MehrlagerService::getWarehouse($warehouseId);
                        if ($wh) {
                            $whNote = ' · Lager ' . (string) ($wh['code'] ?? $warehouseId);
                        }
                    }
                }
            }
            Article::addStockMovement(
                (int)$item['article_id'],
                'out',
                $issueQty,
                $oldStock,
                $newStock,
                'issue_slip',
                (int)$issueSlipId,
                'Ausgabe per Ausfolgeschein ' . ($slip['issue_slip_number'] ?? ('#' . $issueSlipId)) . $whNote,
                $userId
            );

            $db->update('issue_slip_items', ['issued_qty' => (float)$item['issued_qty'] + $issueQty], 'id = ?', [(int)$item['id']]);

            if (!empty($slip['order_id'])) {
                $res = $db->fetchOne(
                    "SELECT * FROM stock_reservations WHERE order_id = ? AND article_id = ? AND status = 'reserved' ORDER BY id ASC LIMIT 1",
                    [(int)$slip['order_id'], (int)$item['article_id']]
                );
                if ($res) {
                    $newIssued = (float)$res['issued_qty'] + $issueQty;
                    $status = $newIssued >= (float)$res['reserved_qty'] ? 'issued' : 'reserved';
                    $db->update('stock_reservations', ['issued_qty' => $newIssued, 'status' => $status], 'id = ?', [(int)$res['id']]);
                }
            }

            $open = $db->fetchOne(
                "SELECT COUNT(*) AS c FROM issue_slip_items WHERE issue_slip_id = ? AND issued_qty < required_qty",
                [(int)$issueSlipId]
            );
            if ((int)($open['c'] ?? 0) === 0) {
                $db->update('issue_slips', ['status' => 'completed'], 'id = ?', [(int)$issueSlipId]);
            } else {
                $db->update('issue_slips', ['status' => 'in_progress'], 'id = ?', [(int)$issueSlipId]);
            }

            $db->commit();
            return ['success' => true, 'message' => 'Ausgabe gebucht (' . number_format($issueQty, 2, ',', '.') . ').'];
        } catch (Exception $e) {
            $db->rollback();
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }
}

