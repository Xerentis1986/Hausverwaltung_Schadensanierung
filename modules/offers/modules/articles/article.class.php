<?php
/**
 * Artikel Klasse
 * CRM & ERP System - Lagerverwaltung
 */

require_once __DIR__ . '/../../db/database.php';

class Article {
    
    /**
     * Alle Artikel abrufen
     */
    public static function getAll($filters = [], $limit = 50, $offset = 0) {
        $sql = "SELECT a.*, ac.name AS article_category_display FROM articles a LEFT JOIN article_categories ac ON a.category_id = ac.id WHERE 1=1";
        $params = [];
        
        if (!empty($filters['search'])) {
            $sql .= " AND (a.article_number LIKE ? OR a.name LIKE ? OR a.description LIKE ? OR IFNULL(a.barcode,'') LIKE ? OR IFNULL(a.datanorm_matchcode,'') LIKE ? OR IFNULL(a.discount_group,'') LIKE ? OR IFNULL(a.datanorm_group_1,'') LIKE ? OR IFNULL(a.datanorm_group_2,'') LIKE ? OR IFNULL(ac.name,'') LIKE ?)";
            $search = '%' . $filters['search'] . '%';
            $params[] = $search;
            $params[] = $search;
            $params[] = $search;
            $params[] = $search;
            $params[] = $search;
            $params[] = $search;
            $params[] = $search;
            $params[] = $search;
            $params[] = $search;
        }
        
        if (!empty($filters['hauptwarengruppe'])) {
            $hw = '%' . $filters['hauptwarengruppe'] . '%';
            $sql .= " AND (IFNULL(a.datanorm_group_1,'') LIKE ? OR IFNULL(ac.name,'') LIKE ? OR IFNULL(ac.datanorm_code,'') LIKE ?)";
            $params[] = $hw;
            $params[] = $hw;
            $params[] = $hw;
        }
        
        if (isset($filters['is_active'])) {
            $sql .= " AND a.is_active = ?";
            $params[] = $filters['is_active'];
        }
        
        if (isset($filters['low_stock'])) {
            $sql .= " AND a.stock_quantity <= a.reorder_point AND a.reorder_point > 0";
        }
        
        $sql .= " ORDER BY a.article_number LIMIT ? OFFSET ?";
        $params[] = $limit;
        $params[] = $offset;
        
        return db()->fetchAll($sql, $params);
    }
    
    /**
     * Einzelnen Artikel abrufen
     */
    public static function getById($id) {
        $sql = "SELECT a.*, ac.name AS article_category_display, ac.datanorm_code AS article_category_datanorm_code
                FROM articles a
                LEFT JOIN article_categories ac ON a.category_id = ac.id
                WHERE a.id = ?";
        return db()->fetchOne($sql, [$id]);
    }

    /**
     * Kategorie und DATANORM-Hauptwarengruppencode aus Formular abgleichen.
     */
    private static function syncCategoryAndDatanormFromInput(array &$data) {
        if (!db()->tableExists('article_categories') || !db()->columnExists('article_categories', 'datanorm_code')) {
            return;
        }
        $cid = isset($data['category_id']) ? (int)$data['category_id'] : 0;
        if ($cid > 0) {
            $cat = db()->fetchOne('SELECT datanorm_code FROM article_categories WHERE id = ?', [$cid]);
            if ($cat && isset($cat['datanorm_code']) && $cat['datanorm_code'] !== null && trim((string)$cat['datanorm_code']) !== '') {
                $data['datanorm_group_1'] = trim((string)$cat['datanorm_code']);
            }
            return;
        }
        $code = trim((string)($data['datanorm_group_1'] ?? ''));
        if ($code !== '') {
            $c = db()->fetchOne('SELECT id FROM article_categories WHERE datanorm_code = ?', [$code]);
            if ($c) {
                $data['category_id'] = (int)$c['id'];
            }
        }
    }
    
    /**
     * Artikel nach Artikelnummer finden
     */
    public static function getByArticleNumber($articleNumber) {
        $sql = "SELECT * FROM articles WHERE article_number = ?";
        return db()->fetchOne($sql, [$articleNumber]);
    }
    
    /**
     * Artikel nach Barcode finden
     */
    public static function getByBarcode($barcode) {
        $sql = "SELECT * FROM articles WHERE barcode = ?";
        return db()->fetchOne($sql, [$barcode]);
    }
    
    /**
     * Neuen Artikel erstellen
     */
    public static function create($data) {
        try {
            db()->beginTransaction();
            
            // Artikelnummer generieren falls nicht angegeben
            if (empty($data['article_number'])) {
                $data['article_number'] = self::generateArticleNumber();
            }
            
            // Prüfen ob Artikelnummer bereits existiert
            if (self::getByArticleNumber($data['article_number'])) {
                db()->rollback();
                return ['success' => false, 'message' => 'Artikelnummer existiert bereits'];
            }
            
            $nullIfEmpty = function($value) {
                return (isset($value) && $value !== '') ? $value : null;
            };
            
            $minSales = null;
            if (isset($data['min_sales_qty']) && $data['min_sales_qty'] !== '') {
                $minSales = floatval(str_replace(',', '.', (string) $data['min_sales_qty']));
            }

            self::syncCategoryAndDatanormFromInput($data);

            $articleData = [
                'article_number' => $data['article_number'],
                'name' => $data['name'],
                'description' => $nullIfEmpty($data['description'] ?? null),
                'category_id' => $nullIfEmpty($data['category_id'] ?? null),
                'supplier_id' => $nullIfEmpty($data['supplier_id'] ?? null),
                'supplier_article_number' => $nullIfEmpty($data['supplier_article_number'] ?? null),
                'purchase_price' => floatval($data['purchase_price'] ?? 0),
                'selling_price' => floatval($data['selling_price'] ?? 0),
                'cost_price' => floatval($data['cost_price'] ?? 0),
                'unit' => $data['unit'] ?? 'Stk',
                'tax_rate' => floatval($data['tax_rate'] ?? 20),
                'stock_quantity' => floatval($data['stock_quantity'] ?? 0),
                'min_stock' => floatval($data['min_stock'] ?? 0),
                'max_stock' => floatval($data['max_stock'] ?? 0),
                'reorder_point' => floatval($data['reorder_point'] ?? 0),
                'storage_location' => $nullIfEmpty($data['storage_location'] ?? null),
                'barcode' => $nullIfEmpty($data['barcode'] ?? null),
                'datanorm_matchcode' => $nullIfEmpty($data['datanorm_matchcode'] ?? null),
                'datanorm_group_1' => $nullIfEmpty($data['datanorm_group_1'] ?? null),
                'datanorm_group_2' => $nullIfEmpty($data['datanorm_group_2'] ?? null),
                'discount_group' => $nullIfEmpty($data['discount_group'] ?? null),
                'price_indicator' => $nullIfEmpty($data['price_indicator'] ?? null),
                'min_sales_qty' => $minSales,
                'weight_kg' => floatval($data['weight_kg'] ?? 0),
                'is_active' => isset($data['is_active']) ? 1 : 0,
                'is_service' => isset($data['is_service']) ? 1 : 0,
                'notes' => $nullIfEmpty($data['notes'] ?? null)
            ];
            
            $id = db()->insert('articles', $articleData);
            
            // Lagerbewegung protokollieren falls Bestand > 0
            if ($articleData['stock_quantity'] > 0) {
                self::addStockMovement($id, 'in', $articleData['stock_quantity'], 0, $articleData['stock_quantity'], 'adjustment', null, 'Initialer Bestand', $data['user_id'] ?? null);
            }
            
            db()->commit();
            
            return ['success' => true, 'id' => $id, 'message' => 'Artikel erstellt'];
            
        } catch (Exception $e) {
            db()->rollback();
            return ['success' => false, 'message' => 'Fehler: ' . $e->getMessage()];
        }
    }
    
    /**
     * Artikel aktualisieren
     */
    public static function update($id, $data) {
        try {
            db()->beginTransaction();
            
            $article = self::getById($id);
            if (!$article) {
                db()->rollback();
                return ['success' => false, 'message' => 'Artikel nicht gefunden'];
            }
            
            $nullIfEmpty = function($value) {
                return (isset($value) && $value !== '') ? $value : null;
            };
            
            $minSales = null;
            if (isset($data['min_sales_qty']) && $data['min_sales_qty'] !== '') {
                $minSales = floatval(str_replace(',', '.', (string) $data['min_sales_qty']));
            }

            self::syncCategoryAndDatanormFromInput($data);

            $articleData = [
                'name' => $data['name'],
                'description' => $nullIfEmpty($data['description'] ?? null),
                'category_id' => $nullIfEmpty($data['category_id'] ?? null),
                'supplier_id' => $nullIfEmpty($data['supplier_id'] ?? null),
                'supplier_article_number' => $nullIfEmpty($data['supplier_article_number'] ?? null),
                'purchase_price' => floatval($data['purchase_price'] ?? 0),
                'selling_price' => floatval($data['selling_price'] ?? 0),
                'cost_price' => floatval($data['cost_price'] ?? 0),
                'unit' => $data['unit'] ?? 'Stk',
                'tax_rate' => floatval($data['tax_rate'] ?? 20),
                'min_stock' => floatval($data['min_stock'] ?? 0),
                'max_stock' => floatval($data['max_stock'] ?? 0),
                'reorder_point' => floatval($data['reorder_point'] ?? 0),
                'storage_location' => $nullIfEmpty($data['storage_location'] ?? null),
                'barcode' => $nullIfEmpty($data['barcode'] ?? null),
                'datanorm_matchcode' => $nullIfEmpty($data['datanorm_matchcode'] ?? null),
                'datanorm_group_1' => $nullIfEmpty($data['datanorm_group_1'] ?? null),
                'datanorm_group_2' => $nullIfEmpty($data['datanorm_group_2'] ?? null),
                'discount_group' => $nullIfEmpty($data['discount_group'] ?? null),
                'price_indicator' => $nullIfEmpty($data['price_indicator'] ?? null),
                'min_sales_qty' => $minSales,
                'weight_kg' => floatval($data['weight_kg'] ?? 0),
                'is_active' => isset($data['is_active']) ? 1 : 0,
                'is_service' => isset($data['is_service']) ? 1 : 0,
                'notes' => $nullIfEmpty($data['notes'] ?? null)
            ];
            
            // Bestandsanpassung
            $newStock = floatval($data['stock_quantity'] ?? $article['stock_quantity']);
            if ($newStock != $article['stock_quantity']) {
                $difference = $newStock - $article['stock_quantity'];
                $movementType = $difference > 0 ? 'in' : 'out';
                self::addStockMovement($id, $movementType, abs($difference), $article['stock_quantity'], $newStock, 'adjustment', null, 'Bestandsanpassung', $data['user_id'] ?? null);
            }
            
            db()->update('articles', $articleData, "id = ?", [$id]);
            
            db()->commit();
            
            return ['success' => true, 'message' => 'Artikel aktualisiert'];
            
        } catch (Exception $e) {
            db()->rollback();
            return ['success' => false, 'message' => 'Fehler: ' . $e->getMessage()];
        }
    }
    
    /**
     * Artikel löschen
     */
    public static function delete($id) {
        try {
            $article = self::getById($id);
            if (!$article) {
                return ['success' => false, 'message' => 'Artikel nicht gefunden'];
            }
            
            // Prüfen ob Artikel in Bestellungen oder anderen Belegen verwendet wird
            // Hier könnten weitere Prüfungen hinzugefügt werden
            
            db()->delete('articles', "id = ?", [$id]);
            return ['success' => true, 'message' => 'Artikel gelöscht'];
            
        } catch (Exception $e) {
            return ['success' => false, 'message' => 'Fehler: ' . $e->getMessage()];
        }
    }
    
    /**
     * Artikelnummer generieren
     */
    public static function generateArticleNumber() {
        $prefix = 'ART';
        $year = date('Y');
        
        $sql = "SELECT MAX(CAST(SUBSTRING(article_number, 8) AS UNSIGNED)) as max_num 
                FROM articles 
                WHERE article_number LIKE ?";
        $result = db()->fetchOne($sql, [$prefix . $year . '%']);
        
        $nextNum = ($result['max_num'] ?? 0) + 1;
        return $prefix . $year . str_pad($nextNum, 5, '0', STR_PAD_LEFT);
    }
    
    /**
     * Lagerbewegung hinzufügen
     */
    public static function addStockMovement($articleId, $type, $quantity, $oldStock, $newStock, $referenceType, $referenceId = null, $notes = '', $userId = null) {
        $data = [
            'article_id' => $articleId,
            'movement_type' => $type,
            'quantity' => $quantity,
            'old_stock' => $oldStock,
            'new_stock' => $newStock,
            'reference_type' => $referenceType,
            'reference_id' => $referenceId,
            'notes' => $notes,
            'user_id' => $userId
        ];
        
        return db()->insert('stock_movements', $data);
    }

    /**
     * Schnellbuchung: Bestand direkt in kleinen Schritten buchen (+/-).
     */
    public static function quickBook($articleId, $delta, $userId = null, $notes = 'Schnellbuchung') {
        $db = db();
        try {
            $db->beginTransaction();
            $article = self::getById($articleId);
            if (!$article) {
                throw new Exception('Artikel nicht gefunden.');
            }

            $oldStock = floatval($article['stock_quantity'] ?? 0);
            $deltaVal = floatval($delta);
            if (abs($deltaVal) < 0.00001) {
                throw new Exception('Buchungsmenge ist 0.');
            }
            $newStock = $oldStock + $deltaVal;
            if ($newStock < 0) {
                $newStock = 0;
            }
            $actualDelta = $newStock - $oldStock;
            if (abs($actualDelta) < 0.00001) {
                throw new Exception('Buchung führt zu keiner Änderung.');
            }

            $db->update('articles', ['stock_quantity' => $newStock], 'id = ?', [$articleId]);
            self::addStockMovement(
                $articleId,
                $actualDelta > 0 ? 'in' : 'out',
                abs($actualDelta),
                $oldStock,
                $newStock,
                'adjustment',
                null,
                $notes,
                $userId
            );
            $db->commit();
            return ['success' => true, 'old_stock' => $oldStock, 'new_stock' => $newStock];
        } catch (Exception $e) {
            $db->rollback();
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }
    
    /**
     * Lagerbewegungen eines Artikels abrufen
     */
    public static function getStockMovements($articleId, $limit = 50) {
        $sql = "SELECT sm.*, u.first_name, u.last_name 
                FROM stock_movements sm 
                LEFT JOIN users u ON sm.user_id = u.id 
                WHERE sm.article_id = ? 
                ORDER BY sm.created_at DESC 
                LIMIT ?";
        return db()->fetchAll($sql, [$articleId, $limit]);
    }
    
    /**
     * Artikelkategorien abrufen
     */
    public static function getCategories() {
        return db()->fetchAll("SELECT * FROM article_categories ORDER BY name");
    }

    /**
     * Eine Artikelkategorie per ID (für Bearbeitung).
     */
    public static function getCategoryById($id) {
        $id = (int) $id;
        if ($id <= 0) {
            return null;
        }
        return db()->fetchOne('SELECT * FROM article_categories WHERE id = ?', [$id]);
    }

    /**
     * Prüft, ob ein DATANORM-Code bereits einer anderen Kategorie gehört.
     */
    public static function categoryDatanormCodeTaken($code, $excludeCategoryId = null) {
        $code = trim((string) $code);
        if ($code === '' || !db()->columnExists('article_categories', 'datanorm_code')) {
            return null;
        }
        $exclude = $excludeCategoryId !== null ? (int) $excludeCategoryId : 0;
        if ($exclude > 0) {
            $r = db()->fetchOne(
                'SELECT id, name FROM article_categories WHERE datanorm_code = ? AND id <> ?',
                [$code, $exclude]
            );
        } else {
            $r = db()->fetchOne('SELECT id, name FROM article_categories WHERE datanorm_code = ?', [$code]);
        }
        return $r ?: null;
    }
    
    /**
     * Kategorie erstellen
     */
    public static function createCategory($data) {
        try {
            $row = [
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
                'parent_id' => $data['parent_id'] ?? null,
            ];
            if (db()->columnExists('article_categories', 'datanorm_code')) {
                $dc = trim((string)($data['datanorm_code'] ?? ''));
                if ($dc !== '') {
                    $taken = self::categoryDatanormCodeTaken($dc, null);
                    if ($taken) {
                        return [
                            'success' => false,
                            'message' => 'Der DATANORM-Code ist bereits der Kategorie „' . $taken['name'] . '“ zugeordnet.',
                        ];
                    }
                    $row['datanorm_code'] = $dc;
                }
            }
            $id = db()->insert('article_categories', $row);
            return ['success' => true, 'id' => $id];
        } catch (Exception $e) {
            $msg = $e->getMessage();
            if (stripos($msg, 'Duplicate') !== false || stripos($msg, '1062') !== false || stripos($msg, 'UNIQUE') !== false) {
                return ['success' => false, 'message' => 'Der DATANORM-Code ist bereits vergeben (eindeutige Zuordnung).'];
            }
            return ['success' => false, 'message' => $msg];
        }
    }

    /**
     * Kategorie bearbeiten (Name, Beschreibung, optional DATANORM-Code).
     */
    public static function updateCategory($id, $data) {
        try {
            $id = (int) $id;
            if ($id <= 0) {
                return ['success' => false, 'message' => 'Ungültige Kategorie.'];
            }
            $existing = db()->fetchOne('SELECT id FROM article_categories WHERE id = ?', [$id]);
            if (!$existing) {
                return ['success' => false, 'message' => 'Kategorie nicht gefunden.'];
            }
            $name = trim((string) ($data['name'] ?? ''));
            if ($name === '') {
                return ['success' => false, 'message' => 'Bitte einen Kategorienamen eingeben.'];
            }
            $row = [
                'name' => $name,
                'description' => trim((string) ($data['description'] ?? '')) !== ''
                    ? trim((string) $data['description'])
                    : null,
            ];
            if (db()->columnExists('article_categories', 'datanorm_code')) {
                $dc = trim((string) ($data['datanorm_code'] ?? ''));
                if ($dc !== '') {
                    $taken = self::categoryDatanormCodeTaken($dc, $id);
                    if ($taken) {
                        return [
                            'success' => false,
                            'message' => 'Der DATANORM-Code ist bereits der Kategorie „' . $taken['name'] . '“ zugeordnet.',
                        ];
                    }
                    $row['datanorm_code'] = $dc;
                } else {
                    $row['datanorm_code'] = null;
                }
            }
            db()->update('article_categories', $row, 'id = ?', [$id]);
            return ['success' => true];
        } catch (Exception $e) {
            $msg = $e->getMessage();
            if (stripos($msg, 'Duplicate') !== false || stripos($msg, '1062') !== false || stripos($msg, 'UNIQUE') !== false) {
                return ['success' => false, 'message' => 'Der DATANORM-Code ist bereits vergeben (eindeutige Zuordnung).'];
            }
            return ['success' => false, 'message' => $msg];
        }
    }
    
    /**
     * Kategorie löschen
     */
    public static function deleteCategory($id) {
        try {
            // Prüfen ob Kategorie verwendet wird
            $count = db()->fetchOne("SELECT COUNT(*) as count FROM articles WHERE category_id = ?", [$id]);
            if ($count['count'] > 0) {
                return ['success' => false, 'message' => 'Kategorie wird noch verwendet'];
            }
            
            db()->delete('article_categories', "id = ?", [$id]);
            return ['success' => true];
        } catch (Exception $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }
    
    /**
     * Artikel mit niedrigem Bestand abrufen
     */
    public static function getLowStockItems() {
        $sql = "SELECT a.* FROM articles a 
                WHERE a.stock_quantity <= a.reorder_point 
                AND a.reorder_point > 0 
                AND a.is_active = 1 
                ORDER BY a.stock_quantity / a.reorder_point ASC";
        return db()->fetchAll($sql);
    }
    
    /**
     * Bestandsübersicht
     */
    public static function getStockOverview() {
        $sql = "SELECT 
                    COUNT(*) as total_articles,
                    SUM(CASE WHEN stock_quantity <= reorder_point AND reorder_point > 0 THEN 1 ELSE 0 END) as low_stock_count,
                    COALESCE(SUM(stock_quantity * purchase_price), 0) as stock_value
                FROM articles 
                WHERE is_active = 1";
        $result = db()->fetchOne($sql);
        return [
            'total_articles' => intval($result['total_articles'] ?? 0),
            'low_stock_count' => intval($result['low_stock_count'] ?? 0),
            'stock_value' => floatval($result['stock_value'] ?? 0)
        ];
    }
}
