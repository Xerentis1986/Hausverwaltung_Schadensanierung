<?php
/**
 * Artikel Klasse
 * CRM & ERP System - Lagerverwaltung
 */

require_once __DIR__ . '/../../db/database.php';

class Article {
    
    private const ARTICLE_NUMBER_MIN_DIGITS = 4;
    private const ARTICLE_NUMBER_MAX_DIGITS = 12;
    private const ARTICLE_NUMBER_MAX_LENGTH = 50;
    /**
     * Alle Artikel abrufen
     */
    public static function getAll($filters = [], $limit = 50, $offset = 0) {
        $sql = "SELECT a.*, ac.name AS article_category_display, s.company_name AS supplier_company_name
                FROM articles a
                LEFT JOIN article_categories ac ON a.category_id = ac.id
                LEFT JOIN suppliers s ON a.supplier_id = s.id
                WHERE 1=1";
        $params = [];
        self::applyListFilters($sql, $params, $filters);

        $orderSql = (isset($filters['order_sql']) && is_string($filters['order_sql']) && $filters['order_sql'] !== '')
            ? $filters['order_sql']
            : 'a.article_number ASC';
        $sql .= " ORDER BY {$orderSql} LIMIT ? OFFSET ?";
        $params[] = $limit;
        $params[] = $offset;

        return db()->fetchAll($sql, $params);
    }

    public static function countAll($filters = []) {
        $sql = "SELECT COUNT(*) AS total
                FROM articles a
                LEFT JOIN article_categories ac ON a.category_id = ac.id
                LEFT JOIN suppliers s ON a.supplier_id = s.id
                WHERE 1=1";
        $params = [];
        self::applyListFilters($sql, $params, $filters);
        $row = db()->fetchOne($sql, $params);
        return (int)($row['total'] ?? 0);
    }

    private static function applyListFilters(string &$sql, array &$params, array $filters): void {
        if (!empty($filters['search'])) {
            $sql .= " AND (a.article_number LIKE ? OR a.name LIKE ? OR a.description LIKE ? OR IFNULL(a.barcode,'') LIKE ? OR IFNULL(a.datanorm_matchcode,'') LIKE ? OR IFNULL(a.discount_group,'') LIKE ? OR IFNULL(a.datanorm_group_1,'') LIKE ? OR IFNULL(a.datanorm_group_2,'') LIKE ? OR IFNULL(ac.name,'') LIKE ? OR IFNULL(s.company_name,'') LIKE ?)";
            $search = '%' . $filters['search'] . '%';
            for ($i = 0; $i < 10; $i++) {
                $params[] = $search;
            }
        }

        if (!empty($filters['category_id'])) {
            $sql .= " AND a.category_id = ?";
            $params[] = (int)$filters['category_id'];
        }

        if (!empty($filters['supplier_id'])) {
            $sql .= " AND a.supplier_id = ?";
            $params[] = (int)$filters['supplier_id'];
        }

        if (!empty($filters['hauptwarengruppe'])) {
            $hw = '%' . $filters['hauptwarengruppe'] . '%';
            $sql .= " AND (IFNULL(a.datanorm_group_1,'') LIKE ? OR IFNULL(ac.name,'') LIKE ? OR IFNULL(ac.datanorm_code,'') LIKE ?)";
            $params[] = $hw;
            $params[] = $hw;
            $params[] = $hw;
        }

        if (isset($filters['is_active']) && $filters['is_active'] !== '' && $filters['is_active'] !== null) {
            $sql .= " AND a.is_active = ?";
            $params[] = $filters['is_active'];
        }

        if (!empty($filters['low_stock'])) {
            $sql .= " AND a.stock_quantity <= a.reorder_point AND a.reorder_point > 0";
        }

        if (isset($filters['is_service']) && $filters['is_service'] !== '' && $filters['is_service'] !== null) {
            if (db()->columnExists('articles', 'is_service')) {
                $sql .= " AND COALESCE(a.is_service, 0) = ?";
                $params[] = (int) $filters['is_service'];
            }
        }

        if (isset($filters['is_webshop']) && $filters['is_webshop'] !== '' && $filters['is_webshop'] !== null) {
            if (db()->columnExists('articles', 'is_webshop')) {
                $sql .= " AND a.is_webshop = ?";
                $params[] = (int) $filters['is_webshop'];
            }
        }
    }

    public static function supportsWebshop(): bool
    {
        return function_exists('db') && db()->columnExists('articles', 'is_webshop');
    }

    /**
     * @param array<int,int|string> $ids
     * @return array{success:bool,updated:int,message:string}
     */
    public static function setWebshopBulk(array $ids, bool $enabled): array
    {
        if (!self::supportsWebshop()) {
            return ['success' => false, 'updated' => 0, 'message' => 'Webshop-Funktion fehlt (Datenbank-Update 2.43.0 ausführen).'];
        }

        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn($id) => $id > 0)));
        if ($ids === []) {
            return ['success' => false, 'updated' => 0, 'message' => 'Keine Artikel ausgewählt.'];
        }

        $value = $enabled ? 1 : 0;
        $setSql = self::webshopFlagSetSql($enabled);
        $chunks = array_chunk($ids, 500);
        $updated = 0;
        foreach ($chunks as $chunk) {
            $ph = implode(',', array_fill(0, count($chunk), '?'));
            $stmt = db()->query(
                "UPDATE articles SET $setSql WHERE id IN ($ph)",
                array_merge([$value], $chunk)
            );
            $updated += (int) $stmt->rowCount();
        }

        $numberRows = [];
        foreach (array_chunk($ids, 500) as $chunk) {
            $ph = implode(',', array_fill(0, count($chunk), '?'));
            $numberRows = array_merge(
                $numberRows,
                db()->fetchAll("SELECT article_number FROM articles WHERE id IN ($ph)", $chunk)
            );
        }
        self::syncWebshopFlagsToLive(array_column($numberRows, 'article_number'), $enabled);

        return [
            'success' => true,
            'updated' => $updated,
            'message' => $updated . ' Artikel ' . ($enabled ? 'für den Webshop markiert' : 'vom Webshop entfernt') . '.',
        ];
    }

    /**
     * @param array<string,mixed> $filters
     * @return array{success:bool,updated:int,message:string}
     */
    public static function setWebshopByFilters(array $filters, bool $enabled): array
    {
        if (!self::supportsWebshop()) {
            return ['success' => false, 'updated' => 0, 'message' => 'Webshop-Funktion fehlt (Datenbank-Update 2.43.0 ausführen).'];
        }

        $setSql = 'a.' . str_replace(', ', ', a.', self::webshopFlagSetSql($enabled));
        $sql = "UPDATE articles a
                LEFT JOIN article_categories ac ON a.category_id = ac.id
                LEFT JOIN suppliers s ON a.supplier_id = s.id
                SET $setSql
                WHERE 1=1";
        $params = [$enabled ? 1 : 0];
        self::applyListFilters($sql, $params, $filters);
        $stmt = db()->query($sql, $params);
        $updated = (int) $stmt->rowCount();

        $numberSql = "SELECT a.article_number
                FROM articles a
                LEFT JOIN article_categories ac ON a.category_id = ac.id
                LEFT JOIN suppliers s ON a.supplier_id = s.id
                WHERE 1=1";
        $numberParams = [];
        self::applyListFilters($numberSql, $numberParams, $filters);
        if ($enabled) {
            $numberSql .= ' AND a.is_webshop = 1';
        }
        $numberRows = db()->fetchAll($numberSql, $numberParams);
        self::syncWebshopFlagsToLive(array_column($numberRows, 'article_number'), $enabled);

        return [
            'success' => true,
            'updated' => $updated,
            'message' => $updated . ' Artikel ' . ($enabled ? 'für den Webshop markiert' : 'vom Webshop entfernt') . '.',
        ];
    }

    private static function webshopFlagSetSql(bool $enabled): string
    {
        $sql = 'is_webshop = ?';
        if ($enabled) {
            $sql .= ', is_active = 1';
            if (db()->columnExists('articles', 'sales_allowed')) {
                $sql .= ', sales_allowed = 1';
            }
        }
        return $sql;
    }

    /**
     * Übernimmt Webshop-Markierungen in die Live-DB (öffentlicher Shop).
     *
     * @param array<int,string> $articleNumbers
     */
    public static function syncWebshopFlagsToLive(array $articleNumbers, bool $enabled): int
    {
        $numbers = [];
        foreach ($articleNumbers as $number) {
            $number = trim((string) $number);
            if ($number !== '') {
                $numbers[$number] = $number;
            }
        }
        $numbers = array_values($numbers);
        if ($numbers === [] || !function_exists('getDatabaseMode') || getDatabaseMode() === 'live') {
            return 0;
        }

        $pdo = Database::openLivePdo();
        if (!$pdo) {
            return 0;
        }

        try {
            $colStmt = $pdo->prepare(
                'SELECT COUNT(*) AS cnt FROM information_schema.columns
                 WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?'
            );
            $colStmt->execute(['articles', 'is_webshop']);
            $hasWebshop = (int) ($colStmt->fetch()['cnt'] ?? 0) > 0;
            if (!$hasWebshop) {
                $pdo->exec('ALTER TABLE articles ADD COLUMN is_webshop TINYINT(1) NOT NULL DEFAULT 0');
            }
            $colStmt->execute(['articles', 'sales_allowed']);
            $hasSales = (int) ($colStmt->fetch()['cnt'] ?? 0) > 0;
        } catch (Throwable $e) {
            error_log('Webshop Live-Sync Schema: ' . $e->getMessage());
            return 0;
        }

        $set = 'is_webshop = ?';
        if ($enabled) {
            $set .= ', is_active = 1';
            if ($hasSales) {
                $set .= ', sales_allowed = 1';
            }
        }

        $updated = 0;
        foreach (array_chunk($numbers, 500) as $chunk) {
            $ph = implode(',', array_fill(0, count($chunk), '?'));
            try {
                $stmt = $pdo->prepare("UPDATE articles SET $set WHERE article_number IN ($ph)");
                $stmt->execute(array_merge([$enabled ? 1 : 0], $chunk));
                $updated += (int) $stmt->rowCount();
            } catch (Throwable $e) {
                error_log('Webshop Live-Sync: ' . $e->getMessage());
            }
        }

        return $updated;
    }

    /**
     * Alle aktuell markierten Webshop-Artikel ins Live-System übernehmen.
     */
    public static function publishCurrentWebshopFlagsToLive(): int
    {
        if (!self::supportsWebshop() || !function_exists('getDatabaseMode') || getDatabaseMode() === 'live') {
            return 0;
        }
        $rows = db()->fetchAll('SELECT article_number FROM articles WHERE is_webshop = 1');
        return self::syncWebshopFlagsToLive(array_column($rows, 'article_number'), true);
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
     * Artikel anhand Positionsbeschreibung ermitteln (Artikelnummer, exakter Name, Teilstring).
     */
    public static function resolveFromDescription($description) {
        $desc = trim((string)$description);
        if ($desc === '') {
            return null;
        }

        $byNumber = db()->fetchOne(
            "SELECT *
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

        $byName = db()->fetchOne(
            "SELECT *
             FROM articles
             WHERE TRIM(name) = TRIM(?)
             LIMIT 1",
            [$desc]
        );
        if ($byName) {
            return $byName;
        }

        return db()->fetchOne(
            "SELECT *
             FROM articles
             WHERE ? LIKE CONCAT('%', name, '%')
             ORDER BY CHAR_LENGTH(name) DESC
             LIMIT 1",
            [$desc]
        );
    }
    
    /**
     * Artikelnummer formatieren (mind. 4 Stellen, bei Bedarf 5, 6, …).
     */
    public static function formatArticleNumber(int $num): string {
        if ($num < 1) {
            throw new Exception('Artikelnummer muss mindestens 1 sein.');
        }

        $length = max(self::ARTICLE_NUMBER_MIN_DIGITS, strlen((string) $num));
        if ($length > self::ARTICLE_NUMBER_MAX_DIGITS) {
            throw new Exception('Keine freie Artikelnummer mehr verfügbar (Maximum erreicht).');
        }

        return str_pad((string) $num, $length, '0', STR_PAD_LEFT);
    }

    /**
     * Artikelnummer prüfen und normalisieren (Freitext, max. 50 Zeichen).
     */
    public static function validateArticleNumber($value): array {
        $raw = trim((string)($value ?? ''));
        if ($raw === '') {
            return ['valid' => true, 'normalized' => null];
        }

        if (mb_strlen($raw) > self::ARTICLE_NUMBER_MAX_LENGTH) {
            return [
                'valid' => false,
                'message' => 'Artikelnummer darf maximal ' . self::ARTICLE_NUMBER_MAX_LENGTH . ' Zeichen lang sein.',
            ];
        }

        return [
            'valid' => true,
            'normalized' => $raw,
        ];
    }

    /**
     * Artikelnummer aus Formulardaten auflösen (auto oder manuell), inkl. Duplikatprüfung.
     */
    private static function resolveArticleNumberFromInput(array $data, ?int $excludeArticleId = null): array {
        $raw = trim((string)($data['article_number'] ?? ''));

        if ($raw === '') {
            if ($excludeArticleId !== null) {
                return ['success' => true, 'article_number' => null];
            }
            return ['success' => true, 'article_number' => self::generateArticleNumber()];
        }

        $numberCheck = self::validateArticleNumber($raw);
        if (!$numberCheck['valid']) {
            return ['success' => false, 'message' => $numberCheck['message']];
        }

        $articleNumber = $numberCheck['normalized'];
        $existing = self::getByArticleNumber($articleNumber);
        if ($existing && ($excludeArticleId === null || (int)$existing['id'] !== $excludeArticleId)) {
            return ['success' => false, 'message' => 'Artikelnummer existiert bereits'];
        }

        return ['success' => true, 'article_number' => $articleNumber];
    }

    /**
     * Artikel erstellen
     */
    public static function create($data) {
        try {
            db()->beginTransaction();
            
            // Artikelnummer generieren oder validieren
            $numberResult = self::resolveArticleNumberFromInput($data);
            if (!$numberResult['success']) {
                db()->rollback();
                return ['success' => false, 'message' => $numberResult['message']];
            }
            $data['article_number'] = $numberResult['article_number'];
            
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
            if (db()->columnExists('articles', 'vk_markup_percent')) {
                self::applyArticlePricingRules($articleData, $data);
            }
            self::applyExtendedArticleFields($articleData, $data);
            
            $id = db()->insert('articles', $articleData);
            
            // Lagerbewegung protokollieren falls Bestand > 0
            if ($articleData['stock_quantity'] > 0) {
                self::addStockMovement($id, 'in', $articleData['stock_quantity'], 0, $articleData['stock_quantity'], 'adjustment', null, 'Initialer Bestand', $data['user_id'] ?? null);
            }
            
            db()->commit();

            if (array_key_exists('is_webshop', $articleData) && !empty($articleData['article_number'])) {
                self::syncWebshopFlagsToLive([(string) $articleData['article_number']], !empty($articleData['is_webshop']));
            }
            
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

            $numberResult = self::resolveArticleNumberFromInput($data, (int)$id);
            if (!$numberResult['success']) {
                db()->rollback();
                return ['success' => false, 'message' => $numberResult['message']];
            }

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
            if (db()->columnExists('articles', 'vk_markup_percent')) {
                self::applyArticlePricingRules($articleData, $data);
            }
            self::applyExtendedArticleFields($articleData, $data);

            if ($numberResult['article_number'] !== null) {
                $articleData['article_number'] = $numberResult['article_number'];
            }
            
            // Bestandsanpassung
            $newStock = floatval($data['stock_quantity'] ?? $article['stock_quantity']);
            if ($newStock != $article['stock_quantity']) {
                $difference = $newStock - $article['stock_quantity'];
                $movementType = $difference > 0 ? 'in' : 'out';
                self::addStockMovement($id, $movementType, abs($difference), $article['stock_quantity'], $newStock, 'adjustment', null, 'Bestandsanpassung', $data['user_id'] ?? null);
            }
            
            db()->update('articles', $articleData, "id = ?", [$id]);
            
            db()->commit();

            if (array_key_exists('is_webshop', $articleData)) {
                $number = (string) ($articleData['article_number'] ?? $article['article_number'] ?? '');
                if ($number !== '') {
                    self::syncWebshopFlagsToLive([$number], !empty($articleData['is_webshop']));
                }
            }
            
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
            
            self::deletePhotoFiles($id);
            db()->delete('articles', "id = ?", [$id]);
            return ['success' => true, 'message' => 'Artikel gelöscht'];
            
        } catch (Exception $e) {
            return ['success' => false, 'message' => 'Fehler: ' . $e->getMessage()];
        }
    }
    
    /**
     * Gültigen Zahlenbereich für eine Stellenanzahl (4 → 1–9999, 5 → 10000–99999, …).
     *
     * @return array{0:int,1:int}
     */
    private static function articleNumberRangeForDigits(int $digits): array {
        if ($digits < self::ARTICLE_NUMBER_MIN_DIGITS || $digits > self::ARTICLE_NUMBER_MAX_DIGITS) {
            throw new Exception('Ungültige Stellenanzahl für Artikelnummern.');
        }

        $max = (int) str_repeat('9', $digits);
        if ($digits === self::ARTICLE_NUMBER_MIN_DIGITS) {
            return [1, $max];
        }

        $min = (int) pow(10, $digits - 1);
        return [$min, $max];
    }

    /**
     * Kleinste freie Zahl in einem Bereich (Lücken werden zuerst vergeben).
     */
    private static function findFirstFreeArticleNumberInRange(int $min, int $max): ?int {
        if ($min > $max) {
            return null;
        }

        $rows = db()->fetchAll(
            "SELECT CAST(article_number AS UNSIGNED) AS num
             FROM articles
             WHERE article_number REGEXP '^[0-9]+$'
               AND CAST(article_number AS UNSIGNED) BETWEEN ? AND ?
             ORDER BY num",
            [$min, $max]
        );

        $expected = $min;
        foreach ($rows as $row) {
            $num = (int) ($row['num'] ?? 0);
            if ($num < $expected) {
                continue;
            }
            if ($num > $expected) {
                return $expected;
            }
            $expected++;
        }

        return $expected <= $max ? $expected : null;
    }

    /**
     * Nächste freie numerische Artikelnummer (0001, …, 9999, 10000, …).
     * Pro Stellenanzahl wird die kleinste freie Nummer vergeben, erst danach die nächste Stellenlänge.
     */
    public static function generateArticleNumber() {
        for ($digits = self::ARTICLE_NUMBER_MIN_DIGITS; $digits <= self::ARTICLE_NUMBER_MAX_DIGITS; $digits++) {
            [$min, $max] = self::articleNumberRangeForDigits($digits);
            $free = self::findFirstFreeArticleNumberInRange($min, $max);
            if ($free !== null) {
                return self::formatArticleNumber($free);
            }
        }

        throw new Exception('Keine freie Artikelnummer mehr verfügbar (Maximum erreicht).');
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
        return db()->fetchAll("SELECT * FROM article_categories ORDER BY parent_id IS NOT NULL, name");
    }

    /**
     * Kategorien als flache Liste mit Einrückungstiefe (für Dropdowns).
     *
     * @return array<int, array<string, mixed>>
     */
    public static function getCategoriesFlatTree(): array
    {
        $all = self::getCategories();
        $byParent = [];
        foreach ($all as $c) {
            $pid = $c['parent_id'] !== null ? (int) $c['parent_id'] : 0;
            $byParent[$pid][] = $c;
        }
        $out = [];
        $walk = static function (int $parentId, int $depth) use (&$walk, &$out, $byParent): void {
            foreach ($byParent[$parentId] ?? [] as $cat) {
                $cat['_depth'] = $depth;
                $out[] = $cat;
                $walk((int) $cat['id'], $depth + 1);
            }
        };
        $walk(0, 0);
        return $out;
    }

    private static function categoryWouldCreateCycle(int $categoryId, ?int $newParentId): bool
    {
        if ($newParentId === null || $newParentId <= 0) {
            return false;
        }
        if ($newParentId === $categoryId) {
            return true;
        }
        $all = db()->fetchAll('SELECT id, parent_id FROM article_categories');
        $parentMap = [];
        foreach ($all as $r) {
            $parentMap[(int) $r['id']] = $r['parent_id'] !== null ? (int) $r['parent_id'] : null;
        }
        $current = $newParentId;
        $guard = 0;
        while ($current !== null && $guard < 100) {
            if ($current === $categoryId) {
                return true;
            }
            $current = $parentMap[$current] ?? null;
            $guard++;
        }
        return false;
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
            $parentId = isset($data['parent_id']) && $data['parent_id'] !== '' ? (int) $data['parent_id'] : null;
            if ($parentId !== null && $parentId <= 0) {
                $parentId = null;
            }
            $row = [
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
                'parent_id' => $parentId,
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
            if (db()->columnExists('article_categories', 'vk_markup_percent')) {
                $row['vk_markup_percent'] = self::parseNullableMarkupPercent($data['vk_markup_percent'] ?? null);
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
            if (db()->columnExists('article_categories', 'parent_id')) {
                $parentId = isset($data['parent_id']) && $data['parent_id'] !== '' ? (int) $data['parent_id'] : null;
                if ($parentId !== null && $parentId <= 0) {
                    $parentId = null;
                }
                if ($parentId !== null && self::categoryWouldCreateCycle($id, $parentId)) {
                    return ['success' => false, 'message' => 'Ungültige übergeordnete Kategorie (Zyklus).'];
                }
                $row['parent_id'] = $parentId;
            }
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
            if (db()->columnExists('article_categories', 'vk_markup_percent')) {
                $row['vk_markup_percent'] = self::parseNullableMarkupPercent($data['vk_markup_percent'] ?? null);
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
            // Unterkategorien zuerst prüfen
            if (db()->columnExists('article_categories', 'parent_id')) {
                $child = db()->fetchOne('SELECT COUNT(*) AS n FROM article_categories WHERE parent_id = ?', [$id]);
                if ((int) ($child['n'] ?? 0) > 0) {
                    return ['success' => false, 'message' => 'Kategorie hat Unterkategorien — zuerst diese löschen oder verschieben.'];
                }
            }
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

    /**
     * VK-Aufschlag in % ermitteln (Priorität: Artikel > Kategorie > Lieferant > global).
     */
    public static function resolveVkMarkupPercent(
        ?int $articleId,
        ?int $categoryId,
        ?int $supplierId,
        ?float $articleMarkupOverride = null
    ): float {
        if ($articleMarkupOverride !== null) {
            return round($articleMarkupOverride, 4);
        }

        if ($articleId !== null && $articleId > 0 && db()->columnExists('articles', 'vk_markup_percent')) {
            $row = db()->fetchOne('SELECT vk_markup_percent, category_id, supplier_id FROM articles WHERE id = ?', [$articleId]);
            if ($row && $row['vk_markup_percent'] !== null && $row['vk_markup_percent'] !== '') {
                return round((float)$row['vk_markup_percent'], 4);
            }
            if ($categoryId === null && !empty($row['category_id'])) {
                $categoryId = (int)$row['category_id'];
            }
            if ($supplierId === null && !empty($row['supplier_id'])) {
                $supplierId = (int)$row['supplier_id'];
            }
        }

        if ($categoryId !== null && $categoryId > 0 && db()->columnExists('article_categories', 'vk_markup_percent')) {
            $cat = db()->fetchOne('SELECT vk_markup_percent FROM article_categories WHERE id = ?', [$categoryId]);
            if ($cat && $cat['vk_markup_percent'] !== null && $cat['vk_markup_percent'] !== '') {
                return round((float)$cat['vk_markup_percent'], 4);
            }
        }

        if ($supplierId !== null && $supplierId > 0 && db()->columnExists('suppliers', 'vk_markup_percent')) {
            $sup = db()->fetchOne('SELECT vk_markup_percent FROM suppliers WHERE id = ?', [$supplierId]);
            if ($sup && $sup['vk_markup_percent'] !== null && $sup['vk_markup_percent'] !== '') {
                return round((float)$sup['vk_markup_percent'], 4);
            }
        }

        $settings = self::settingsClass();
        if (method_exists($settings, 'getArticleVkGlobalMarkupPercent')) {
            return $settings::getArticleVkGlobalMarkupPercent();
        }
        return round((float) $settings::get('article_vk_global_markup_percent', 0), 4);
    }

    public static function calculateSellingPriceFromPurchase(float $purchasePrice, float $markupPercent): float
    {
        if ($purchasePrice <= 0) {
            return 0.0;
        }
        return round($purchasePrice * (1 + ($markupPercent / 100)), 2);
    }

    /**
     * VK-Aufschlag aus EK und VK ableiten.
     */
    public static function calculateMarkupFromPrices(float $purchasePrice, float $sellingPrice): ?float
    {
        if ($purchasePrice <= 0 || $sellingPrice <= 0) {
            return null;
        }

        return round((($sellingPrice / $purchasePrice) - 1) * 100, 4);
    }

    /**
     * Preislogik beim Speichern: expliziter VK bleibt, Aufschlag wird daraus berechnet.
     * Globaler/vererbter Aufschlag greift nur, wenn kein VK gesetzt ist – oder Aufschlag explizit eingegeben wurde.
     */
    public static function applyArticlePricingRules(array &$articleData, array $input = []): void
    {
        if (!db()->columnExists('articles', 'vk_markup_percent')) {
            return;
        }

        $purchasePrice = (float)($articleData['purchase_price'] ?? 0);
        $sellingPrice = (float)($articleData['selling_price'] ?? 0);
        $markupRaw = $input['vk_markup_percent'] ?? null;
        $markupFieldProvided = array_key_exists('vk_markup_percent', $input)
            && trim((string)($markupRaw ?? '')) !== '';

        if ($markupFieldProvided) {
            $markup = self::parseNullableMarkupPercent($markupRaw);
            $articleData['vk_markup_percent'] = $markup;
            if ($purchasePrice > 0 && $markup !== null) {
                $articleData['selling_price'] = self::calculateSellingPriceFromPurchase($purchasePrice, $markup);
            }
            return;
        }

        if ($purchasePrice > 0 && $sellingPrice > 0) {
            $derivedMarkup = self::calculateMarkupFromPrices($purchasePrice, $sellingPrice);
            if ($derivedMarkup !== null) {
                $articleData['vk_markup_percent'] = $derivedMarkup;
            }
            return;
        }

        $articleData['vk_markup_percent'] = null;
        if ($purchasePrice > 0 && $sellingPrice <= 0) {
            self::applySellingPriceFromMarkup($articleData);
        }
    }

    /**
     * Verkaufspreis aus Einkauf + effektivem Aufschlag setzen (nur für Massen-Neuberechnung / reine EK-Erfassung).
     * Leeres Aufschlagsfeld = vererbt von Gruppe, Lieferant oder global (nicht alter DB-Artikelwert).
     */
    public static function applySellingPriceFromMarkup(array &$articleData): void
    {
        if (!db()->columnExists('articles', 'vk_markup_percent')) {
            return;
        }

        $purchasePrice = (float)($articleData['purchase_price'] ?? 0);
        if ($purchasePrice <= 0) {
            return;
        }

        $articleMarkup = $articleData['vk_markup_percent'] ?? null;
        if ($articleMarkup !== null && $articleMarkup !== '') {
            $markup = round((float)$articleMarkup, 4);
        } else {
            $categoryId = !empty($articleData['category_id']) ? (int)$articleData['category_id'] : null;
            $supplierId = !empty($articleData['supplier_id']) ? (int)$articleData['supplier_id'] : null;
            $markup = self::resolveVkMarkupPercent(null, $categoryId, $supplierId, null);
        }

        $articleData['selling_price'] = self::calculateSellingPriceFromPurchase($purchasePrice, $markup);
    }

    /**
     * VK-Preise aus EK + Aufschlagsregeln neu berechnen.
     *
     * @param array{only_zero_vk?:bool,supplier_id?:int,category_id?:int,article_id?:int}|bool $options
     * @return array{updated:int,skipped:int}
     */
    public static function recalculateSellingPricesFromMarkup($options = []): array
    {
        if (is_bool($options)) {
            $options = ['only_zero_vk' => $options];
        }
        if (!is_array($options)) {
            $options = [];
        }

        if (!db()->columnExists('articles', 'vk_markup_percent')) {
            return ['updated' => 0, 'skipped' => 0];
        }

        $sql = 'SELECT id, purchase_price, selling_price, category_id, supplier_id, vk_markup_percent FROM articles WHERE is_active = 1';
        $params = [];

        if (!empty($options['supplier_id'])) {
            $sql .= ' AND supplier_id = ?';
            $params[] = (int) $options['supplier_id'];
        }
        if (!empty($options['category_id'])) {
            $sql .= ' AND category_id = ?';
            $params[] = (int) $options['category_id'];
        }
        if (!empty($options['article_id'])) {
            $sql .= ' AND id = ?';
            $params[] = (int) $options['article_id'];
        }
        if (!empty($options['only_zero_vk'])) {
            $sql .= ' AND (selling_price IS NULL OR selling_price <= 0)';
        }

        $rows = $params === [] ? db()->fetchAll($sql) : db()->fetchAll($sql, $params);
        $updated = 0;
        $skipped = 0;

        foreach ($rows as $row) {
            $ek = (float)($row['purchase_price'] ?? 0);
            if ($ek <= 0) {
                $skipped++;
                continue;
            }
            $articleMarkup = ($row['vk_markup_percent'] !== null && $row['vk_markup_percent'] !== '')
                ? (float)$row['vk_markup_percent'] : null;
            $markup = self::resolveVkMarkupPercent(
                (int)$row['id'],
                !empty($row['category_id']) ? (int)$row['category_id'] : null,
                !empty($row['supplier_id']) ? (int)$row['supplier_id'] : null,
                $articleMarkup
            );
            $vk = self::calculateSellingPriceFromPurchase($ek, $markup);
            if (abs($vk - (float)$row['selling_price']) < 0.001) {
                $skipped++;
                continue;
            }
            db()->update('articles', ['selling_price' => $vk, 'cost_price' => $ek], 'id = ?', [(int)$row['id']]);
            $updated++;
        }

        return ['updated' => $updated, 'skipped' => $skipped];
    }

    public static function parseVkMarkupPercent($value): ?float
    {
        return self::parseNullableMarkupPercent($value);
    }

    public static function saveSupplierVkMarkup(int $supplierId, $markupPercent): bool
    {
        if ($supplierId <= 0 || !db()->columnExists('suppliers', 'vk_markup_percent')) {
            return false;
        }
        db()->update('suppliers', ['vk_markup_percent' => self::parseNullableMarkupPercent($markupPercent)], 'id = ?', [$supplierId]);
        return true;
    }

    public static function saveCategoryVkMarkup(int $categoryId, $markupPercent): bool
    {
        if ($categoryId <= 0 || !db()->columnExists('article_categories', 'vk_markup_percent')) {
            return false;
        }
        db()->update('article_categories', ['vk_markup_percent' => self::parseNullableMarkupPercent($markupPercent)], 'id = ?', [$categoryId]);
        return true;
    }

    public static function saveArticleVkMarkup(int $articleId, $markupPercent): bool
    {
        if ($articleId <= 0 || !db()->columnExists('articles', 'vk_markup_percent')) {
            return false;
        }
        db()->update('articles', ['vk_markup_percent' => self::parseNullableMarkupPercent($markupPercent)], 'id = ?', [$articleId]);
        return true;
    }

    public static function resetGlobalVkMarkup(): void
    {
        $settings = self::settingsClass();
        if (method_exists($settings, 'setArticleVkGlobalMarkupPercent')) {
            $settings::setArticleVkGlobalMarkupPercent(0);
            return;
        }
        $settings::set('article_vk_global_markup_percent', '0');
    }

    public static function resetSupplierVkMarkup(int $supplierId): bool
    {
        return self::saveSupplierVkMarkup($supplierId, null);
    }

    public static function resetCategoryVkMarkup(int $categoryId): bool
    {
        return self::saveCategoryVkMarkup($categoryId, null);
    }

    public static function resetArticleVkMarkup(int $articleId): bool
    {
        return self::saveArticleVkMarkup($articleId, null);
    }

    public static function resetAllSupplierVkMarkups(): int
    {
        if (!db()->columnExists('suppliers', 'vk_markup_percent')) {
            return 0;
        }
        return (int) db()->query(
            'UPDATE suppliers SET vk_markup_percent = NULL WHERE vk_markup_percent IS NOT NULL'
        )->rowCount();
    }

    public static function resetAllCategoryVkMarkups(): int
    {
        if (!db()->columnExists('article_categories', 'vk_markup_percent')) {
            return 0;
        }
        return (int) db()->query(
            'UPDATE article_categories SET vk_markup_percent = NULL WHERE vk_markup_percent IS NOT NULL'
        )->rowCount();
    }

    /**
     * @param array{supplier_id?:int,category_id?:int} $filters
     */
    public static function resetArticleVkMarkups(array $filters = []): int
    {
        if (!db()->columnExists('articles', 'vk_markup_percent')) {
            return 0;
        }
        $sql = 'UPDATE articles SET vk_markup_percent = NULL WHERE is_active = 1 AND vk_markup_percent IS NOT NULL';
        $params = [];
        if (!empty($filters['supplier_id'])) {
            $sql .= ' AND supplier_id = ?';
            $params[] = (int) $filters['supplier_id'];
        }
        if (!empty($filters['category_id'])) {
            $sql .= ' AND category_id = ?';
            $params[] = (int) $filters['category_id'];
        }
        return (int) db()->query($sql, $params)->rowCount();
    }

    /**
     * @return array{sql:string,params:list<mixed>}
     */
    private static function vkMarkupManagerFilterSql(string $search = '', ?int $supplierId = null, ?int $categoryId = null): array
    {
        $sql = '';
        $params = [];

        if ($search !== '') {
            $sql .= ' AND (a.article_number LIKE ? OR a.name LIKE ? OR a.manufacturer_part_number LIKE ?)';
            $like = '%' . $search . '%';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }
        if ($supplierId !== null && $supplierId > 0) {
            $sql .= ' AND a.supplier_id = ?';
            $params[] = $supplierId;
        }
        if ($categoryId !== null && $categoryId > 0) {
            $sql .= ' AND a.category_id = ?';
            $params[] = $categoryId;
        }

        return ['sql' => $sql, 'params' => $params];
    }

    public static function countArticlesForVkMarkupManager(string $search = '', ?int $supplierId = null, ?int $categoryId = null): int
    {
        $filter = self::vkMarkupManagerFilterSql($search, $supplierId, $categoryId);
        $row = db()->fetchOne(
            'SELECT COUNT(*) AS cnt FROM articles a WHERE a.is_active = 1' . $filter['sql'],
            $filter['params']
        );

        return (int) ($row['cnt'] ?? 0);
    }

    /**
     * @return list<array<string,mixed>>
     */
    public static function getArticlesForVkMarkupManager(string $search = '', ?int $supplierId = null, ?int $categoryId = null, int $limit = 50, int $offset = 0): array
    {
        $filter = self::vkMarkupManagerFilterSql($search, $supplierId, $categoryId);
        $limit = max(1, min(500, $limit));
        $offset = max(0, $offset);

        $sql = 'SELECT a.id, a.article_number, a.name, a.purchase_price, a.selling_price, a.vk_markup_percent,
                       a.category_id, a.supplier_id,
                       c.name AS category_name, s.company_name AS supplier_name
                FROM articles a
                LEFT JOIN article_categories c ON a.category_id = c.id
                LEFT JOIN suppliers s ON a.supplier_id = s.id
                WHERE a.is_active = 1' . $filter['sql']
            . ' ORDER BY a.name ASC LIMIT ' . $limit . ' OFFSET ' . $offset;

        return db()->fetchAll($sql, $filter['params']);
    }

    private static function parseNullableMarkupPercent($value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }
        return round((float)str_replace(',', '.', (string)$value), 4);
    }

    /**
     * Zusatzfelder aus Preislisten-Import / erweitertem Artikelstamm.
     */
    private static function applyExtendedArticleFields(array &$articleData, array $data): void
    {
        $nullIfEmpty = static function ($value) {
            return (isset($value) && $value !== '') ? $value : null;
        };

        if (db()->columnExists('articles', 'sales_unit')) {
            $articleData['sales_unit'] = $nullIfEmpty($data['sales_unit'] ?? null);
        }
        if (db()->columnExists('articles', 'purchase_allowed')) {
            if (array_key_exists('purchase_allowed', $data)) {
                $articleData['purchase_allowed'] = !empty($data['purchase_allowed']) ? 1 : 0;
            }
        }
        if (db()->columnExists('articles', 'sales_allowed')) {
            if (array_key_exists('sales_allowed', $data)) {
                $articleData['sales_allowed'] = !empty($data['sales_allowed']) ? 1 : 0;
            }
        }
        if (db()->columnExists('articles', 'is_webshop')) {
            if (array_key_exists('is_webshop', $data)) {
                $articleData['is_webshop'] = !empty($data['is_webshop']) ? 1 : 0;
            }
        }
        if (db()->columnExists('articles', 'has_variants')) {
            if (array_key_exists('has_variants', $data)) {
                $articleData['has_variants'] = !empty($data['has_variants']) ? 1 : 0;
            }
        }
        if (db()->columnExists('articles', 'manufacturer_part_number')) {
            $articleData['manufacturer_part_number'] = $nullIfEmpty($data['manufacturer_part_number'] ?? null);
        }
        if (db()->columnExists('articles', 'price_rubric')) {
            $articleData['price_rubric'] = $nullIfEmpty($data['price_rubric'] ?? null);
        }
        if (db()->columnExists('articles', 'min_order_qty')) {
            $moq = $data['min_order_qty'] ?? null;
            $articleData['min_order_qty'] = ($moq === null || $moq === '') ? null : floatval(str_replace(',', '.', (string)$moq));
        }
        if (db()->columnExists('articles', 'price_valid_from')) {
            $articleData['price_valid_from'] = $nullIfEmpty($data['price_valid_from'] ?? null);
        }
        if (db()->columnExists('articles', 'price_valid_to')) {
            $articleData['price_valid_to'] = $nullIfEmpty($data['price_valid_to'] ?? null);
        }
        foreach ([1, 2, 3] as $tier) {
            $qKey = 'tier' . $tier . '_min_qty';
            $pKey = 'tier' . $tier . '_price';
            if (db()->columnExists('articles', $qKey)) {
                $v = $data[$qKey] ?? null;
                $articleData[$qKey] = ($v === null || $v === '') ? null : floatval(str_replace(',', '.', (string)$v));
            }
            if (db()->columnExists('articles', $pKey)) {
                $v = $data[$pKey] ?? null;
                $articleData[$pKey] = ($v === null || $v === '') ? null : floatval(str_replace(',', '.', (string)$v));
            }
        }
        if (db()->columnExists('articles', 'import_source')) {
            $articleData['import_source'] = $nullIfEmpty($data['import_source'] ?? null);
        }
    }

    private static function settingsClass(): string {
        if (!class_exists('Settings')) {
            require_once __DIR__ . '/../settings/settings.class.php';
        }
        return 'Settings';
    }

    /**
     * Soll das Artikelbild auf dem angegebenen Belegtyp gedruckt werden? (global über Einstellungen)
     */
    public static function shouldPrintPhotoOnDocument(array $article, string $docType): bool {
        $path = trim((string)($article['photo_path'] ?? ''));
        if ($path === '') {
            return false;
        }
        $settings = self::settingsClass();
        return $settings::shouldPrintArticlePhotoOnDocument($docType);
    }

    /** @deprecated Nur noch für Abwärtskompatibilität – Einstellungen unter Belegtexte */
    public static function getPhotoPrintDocTypes(): array {
        $settings = self::settingsClass();
        return $settings::getDocumentTextTypes();
    }

    /**
     * Beschreibung der globalen Foto-Druckeinstellung.
     */
    public static function getPhotoPrintSummary(array $article = []): string {
        $settings = self::settingsClass();
        return $settings::getDocumentArticlePhotoSummary();
    }

    /**
     * Artikel-ID einer Belegposition (explizit oder aus Beschreibung).
     */
    public static function resolveItemArticleId(array $item): int {
        $aid = (int)($item['article_id'] ?? 0);
        if ($aid > 0) {
            return $aid;
        }

        $desc = trim((string)($item['description'] ?? $item['title'] ?? ''));
        if ($desc === '') {
            return 0;
        }

        $desc = preg_replace('/\n?\{\{FK:[A-Za-z0-9_\-]+\}\}\s*$/', '', $desc);
        $desc = trim($desc);
        if ($desc === '') {
            return 0;
        }

        $resolved = self::resolveFromDescription($desc);
        if ($resolved) {
            return (int)($resolved['id'] ?? 0);
        }

        $lines = preg_split('/\r\n|\r|\n/', $desc) ?: [];
        $firstLine = trim((string)($lines[0] ?? ''));
        if ($firstLine !== '' && $firstLine !== $desc) {
            $resolved = self::resolveFromDescription($firstLine);
            if ($resolved) {
                return (int)($resolved['id'] ?? 0);
            }
        }

        return 0;
    }

    /**
     * Absoluter Pfad zum Artikel-Foto für eine Belegposition (null = nicht drucken).
     */
    public static function getPdfPhotoPathForItem(array $item, string $docType): ?string {
        if (($item['item_type'] ?? 'normal') !== 'normal') {
            return null;
        }
        if (!db()->columnExists('articles', 'photo_path')) {
            return null;
        }

        $aid = self::resolveItemArticleId($item);
        if ($aid <= 0) {
            return null;
        }

        static $cache = [];
        $cacheKey = $aid . '|' . $docType;
        if (array_key_exists($cacheKey, $cache)) {
            return $cache[$cacheKey];
        }

        $settings = self::settingsClass();
        if (!$settings::shouldPrintArticlePhotoOnDocument($docType)) {
            $cache[$cacheKey] = null;
            return null;
        }

        $row = db()->fetchOne(
            'SELECT photo_path FROM articles WHERE id = ?',
            [$aid]
        );
        if (!$row || trim((string)($row['photo_path'] ?? '')) === '') {
            $cache[$cacheKey] = null;
            return null;
        }

        $abs = self::getPhotoAbsolutePath($row['photo_path'] ?? '');
        $cache[$cacheKey] = $abs;
        return $abs;
    }

    public static function getUploadsRoot(): string {
        return self::getAppRoot();
    }

    /**
     * Projekt-Stammverzeichnis (CRM-Root) – für Schreibzugriffe, nicht DOCUMENT_ROOT.
     */
    public static function getAppRoot(): string {
        static $root = null;
        if ($root !== null) {
            return $root;
        }
        $root = realpath(dirname(__DIR__, 2));
        if ($root === false || $root === '') {
            $root = dirname(__DIR__, 2);
        }
        return $root;
    }

    /**
     * @return list<string>
     */
    private static function getUploadRootCandidates(): array {
        static $roots = null;
        if ($roots !== null) {
            return $roots;
        }

        $roots = [];
        $add = static function (string $path) use (&$roots): void {
            $real = realpath($path);
            $candidate = ($real !== false && $real !== '') ? $real : rtrim($path, '/\\');
            if ($candidate !== '' && is_dir($candidate) && !in_array($candidate, $roots, true)) {
                $roots[] = $candidate;
            }
        };

        $add(self::getAppRoot());
        if (!empty($_SERVER['DOCUMENT_ROOT'])) {
            $add((string)$_SERVER['DOCUMENT_ROOT']);
        }

        if ($roots === []) {
            $roots[] = self::getAppRoot();
        }

        return $roots;
    }

    private static function detectUploadMime(array $file, string $tmp): string {
        $mime = '';
        if (function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo) {
                $mime = (string)finfo_file($finfo, $tmp);
            }
        }
        if ($mime === '' && function_exists('mime_content_type')) {
            $mime = (string)@mime_content_type($tmp);
        }
        if ($mime === '') {
            $mime = (string)($file['type'] ?? '');
        }
        return strtolower(trim($mime));
    }

    private static function extensionForUploadMime(string $mime, string $originalName = ''): ?string {
        $map = [
            'image/jpeg' => 'jpg',
            'image/pjpeg' => 'jpg',
            'image/jpg' => 'jpg',
            'image/png' => 'png',
            'image/x-png' => 'png',
            'image/gif' => 'gif',
            'image/webp' => 'webp',
        ];
        if (isset($map[$mime])) {
            return $map[$mime];
        }
        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        if (in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true)) {
            return $ext === 'jpeg' ? 'jpg' : $ext;
        }
        return null;
    }

    /** Upload-Handler-Version ( zur Verifikation auf dem Live-Server ). */
    public const PHOTO_UPLOAD_VERSION = '2.1';

    /**
     * Schreibbaren Speicherort für Artikelbilder ermitteln (articles → logos → uploads).
     *
     * @return array{dir:string,prefix:string}|null
     */
    private static function resolvePhotoStorage(): ?array {
        $root = self::getAppRoot();
        $candidates = [
            ['dir' => $root . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'articles', 'prefix' => 'uploads/articles'],
            ['dir' => $root . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'logos', 'prefix' => 'uploads/logos'],
            ['dir' => $root . DIRECTORY_SEPARATOR . 'uploads', 'prefix' => 'uploads'],
        ];

        foreach ($candidates as $candidate) {
            $dir = $candidate['dir'];
            if (!is_dir($dir)) {
                @mkdir($dir, 0775, true);
                if (!is_dir($dir)) {
                    @mkdir($dir, 0777, true);
                }
            }
            if (self::canWriteToDirectory($dir)) {
                return $candidate;
            }
        }

        return null;
    }

    private static function ensureArticlesUploadBase(): ?string {
        $storage = self::resolvePhotoStorage();
        if ($storage === null) {
            return null;
        }
        if ($storage['prefix'] !== 'uploads/articles') {
            return $storage['dir'];
        }
        return $storage['dir'];
    }

    private static function canWriteToDirectory(string $dir): bool {
        if (!is_dir($dir) || !is_writable($dir)) {
            return false;
        }
        $testFile = $dir . DIRECTORY_SEPARATOR . '.write_test_' . getmypid();
        $written = @file_put_contents($testFile, 'ok');
        if ($written === false) {
            return false;
        }
        @unlink($testFile);
        return true;
    }

    private static function articlePhotoFilename(int $articleId, string $ext): string {
        return 'article_' . $articleId . '.' . $ext;
    }

    private static function saveUploadedImageFile(string $tmp, string $targetPath): bool {
        $parent = dirname($targetPath);
        if (!is_dir($parent) && !@mkdir($parent, 0775, true) && !is_dir($parent)) {
            @mkdir($parent, 0777, true);
        }
        if (!is_dir($parent)) {
            return false;
        }

        if (@move_uploaded_file($tmp, $targetPath)) {
            @chmod($targetPath, 0644);
            return is_file($targetPath);
        }
        if (@copy($tmp, $targetPath)) {
            @unlink($tmp);
            @chmod($targetPath, 0644);
            return is_file($targetPath);
        }
        return false;
    }

    private static function uploadFailureMessage(string $uploadDir, string $targetPath = ''): string {
        $parts = ['Foto konnte nicht gespeichert werden (Upload v' . self::PHOTO_UPLOAD_VERSION . ')'];
        if ($targetPath !== '') {
            $parts[] = 'Ziel: ' . $targetPath;
        }
        if (!is_dir($uploadDir)) {
            $parts[] = 'Ordner fehlt: ' . $uploadDir;
        } elseif (!self::canWriteToDirectory($uploadDir)) {
            $parts[] = 'Ordner nicht beschreibbar für den Webserver';
            $parts[] = 'Lösung: uploads/articles/ und uploads/logos/ auf chmod 775 oder 777 setzen (755 reicht oft nicht, wenn der FTP-Benutzer ≠ Webserver-Benutzer ist)';
        }
        $last = error_get_last();
        if (is_array($last) && !empty($last['message'])) {
            $parts[] = trim((string)$last['message']);
        }
        return implode(' – ', $parts);
    }

    public static function getPhotoAbsolutePath(?string $relativePath): ?string {
        $relativePath = trim((string)$relativePath);
        if ($relativePath === '') {
            return null;
        }
        $relativePath = ltrim(str_replace('\\', '/', $relativePath), '/');
        if (strpos($relativePath, '..') !== false) {
            return null;
        }

        foreach (self::getUploadRootCandidates() as $root) {
            $abs = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
            if (is_readable($abs)) {
                return $abs;
            }
        }

        return null;
    }

    public static function getPhotoWebPath(?string $relativePath): ?string {
        $relativePath = trim((string)$relativePath);
        if ($relativePath === '') {
            return null;
        }
        return '../../' . ltrim(str_replace('\\', '/', $relativePath), '/');
    }

    /**
     * Artikel-Fotos für PDF-Positionsliste vorladen (article_id => absoluter Dateipfad).
     */
    public static function buildPdfPhotoMap(array $items, string $docType): array {
        if (!db()->columnExists('articles', 'photo_path')) {
            return [];
        }
        $settings = self::settingsClass();
        if (!$settings::shouldPrintArticlePhotoOnDocument($docType)) {
            return [];
        }

        $ids = [];
        foreach ($items as $item) {
            if (($item['item_type'] ?? 'normal') !== 'normal') {
                continue;
            }
            $aid = self::resolveItemArticleId($item);
            if ($aid > 0) {
                $ids[$aid] = true;
            }
        }
        if (empty($ids)) {
            return [];
        }

        $idList = array_keys($ids);
        $placeholders = implode(',', array_fill(0, count($idList), '?'));
        $rows = db()->fetchAll(
            "SELECT id, photo_path FROM articles WHERE id IN ($placeholders) AND photo_path IS NOT NULL AND TRIM(photo_path) <> ''",
            $idList
        );

        $map = [];
        foreach ($rows as $row) {
            $abs = self::getPhotoAbsolutePath($row['photo_path'] ?? '');
            if ($abs !== null) {
                $map[(int)$row['id']] = $abs;
            }
        }

        return $map;
    }

    /**
     * Artikel-Foto hochladen oder ersetzen.
     */
    public static function uploadPhoto(int $articleId, array $file): array {
        if ($articleId <= 0) {
            return ['success' => false, 'message' => 'Ungültige Artikel-ID'];
        }
        if (!db()->columnExists('articles', 'photo_path')) {
            return ['success' => false, 'message' => 'Datenbank-Update erforderlich (Artikel-Fotos)'];
        }

        $error = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($error === UPLOAD_ERR_NO_FILE) {
            return ['success' => true, 'message' => 'Kein Foto'];
        }
        if ($error !== UPLOAD_ERR_OK) {
            return ['success' => false, 'message' => 'Upload-Fehler (Code ' . $error . ')'];
        }

        $tmp = (string)($file['tmp_name'] ?? '');
        if ($tmp === '' || !is_uploaded_file($tmp)) {
            return ['success' => false, 'message' => 'Ungültige Upload-Datei'];
        }

        $maxBytes = 5 * 1024 * 1024;
        if ((int)($file['size'] ?? 0) > $maxBytes) {
            return ['success' => false, 'message' => 'Datei zu groß (max. 5 MB)'];
        }

        $mime = self::detectUploadMime($file, $tmp);

        $ext = self::extensionForUploadMime($mime, (string)($file['name'] ?? ''));
        if ($ext === null) {
            return ['success' => false, 'message' => 'Nur JPG, PNG, GIF oder WebP erlaubt'];
        }

        $storage = self::resolvePhotoStorage();
        if ($storage === null) {
            $root = self::getAppRoot();
            return [
                'success' => false,
                'message' => 'Kein beschreibbarer Upload-Ordner (Upload v' . self::PHOTO_UPLOAD_VERSION . '). '
                    . 'Bitte Schreibrechte setzen für: '
                    . $root . '/uploads/articles/ oder ' . $root . '/uploads/logos/ (chmod 775 oder 777). '
                    . 'Hinweis: Bei chmod 755 kann der Webserver nicht schreiben, wenn der Ordner einem anderen Benutzer gehört.',
            ];
        }

        self::deletePhotoFiles($articleId, false);

        $filename = self::articlePhotoFilename($articleId, $ext);
        $uploadDir = $storage['dir'];
        $targetPath = $uploadDir . DIRECTORY_SEPARATOR . $filename;
        if (!self::saveUploadedImageFile($tmp, $targetPath)) {
            return ['success' => false, 'message' => self::uploadFailureMessage($uploadDir, $targetPath)];
        }

        $relative = $storage['prefix'] . '/' . $filename;
        db()->update('articles', ['photo_path' => $relative], 'id = ?', [$articleId]);

        return ['success' => true, 'message' => 'Foto gespeichert', 'path' => $relative];
    }

    /**
     * Artikel-Foto löschen (Datei + DB-Eintrag).
     */
    public static function deletePhoto(int $articleId): array {
        if ($articleId <= 0) {
            return ['success' => false, 'message' => 'Ungültige Artikel-ID'];
        }
        self::deletePhotoFiles($articleId);
        if (db()->columnExists('articles', 'photo_path')) {
            db()->update('articles', ['photo_path' => null], 'id = ?', [$articleId]);
        }
        return ['success' => true, 'message' => 'Foto gelöscht'];
    }

    /**
     * Physische Foto-Dateien eines Artikels entfernen.
     */
    private static function deletePhotoFiles(int $articleId, bool $clearDb = true): void {
        $root = self::getAppRoot();
        $articlesBase = $root . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'articles';
        $logosBase = $root . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'logos';
        $uploadsBase = $root . DIRECTORY_SEPARATOR . 'uploads';

        foreach ([$articlesBase, $logosBase, $uploadsBase] as $base) {
            if (!is_dir($base)) {
                continue;
            }
            foreach (glob($base . DIRECTORY_SEPARATOR . 'article_' . $articleId . '.*') ?: [] as $filePath) {
                if (is_file($filePath)) {
                    @unlink($filePath);
                }
            }
        }

        // Altes Format: uploads/articles/{id}/photo.*
        $legacyDir = $articlesBase . DIRECTORY_SEPARATOR . (string)$articleId;
        if (is_dir($legacyDir)) {
            foreach (glob($legacyDir . DIRECTORY_SEPARATOR . '*') ?: [] as $filePath) {
                if (is_file($filePath)) {
                    @unlink($filePath);
                }
            }
            @rmdir($legacyDir);
        }

        if ($clearDb && db()->columnExists('articles', 'photo_path')) {
            db()->update('articles', ['photo_path' => null], 'id = ?', [$articleId]);
        }
    }
}
