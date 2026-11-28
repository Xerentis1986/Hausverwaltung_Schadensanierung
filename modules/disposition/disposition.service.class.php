<?php
/**
 * Disposition & Bestellungen Pro – Service-Schicht
 * Erweitert das bestehende Bestellwesen (purchase_orders).
 */
declare(strict_types=1);

require_once __DIR__ . '/../purchase_orders/purchase_order.class.php';

class DispositionService
{
    private static function ready(): bool
    {
        return db()->tableExists('disp_rules');
    }

    private static function hasSettings(): bool
    {
        return db()->tableExists('disp_settings');
    }

    /** @return array<string,mixed> */
    public static function getSettings(): array
    {
        $defaults = [
            'consumption_days' => 90,
            'default_lead_time_days' => 7,
            'auto_sync_article_stock' => 1,
            'include_open_orders' => 1,
        ];
        if (!self::hasSettings()) {
            return $defaults;
        }
        $row = db()->fetchOne('SELECT * FROM disp_settings WHERE id = 1');
        if (!$row) {
            return $defaults;
        }
        return array_merge($defaults, $row);
    }

    /** @param array<string,mixed> $data */
    public static function saveSettings(array $data): array
    {
        if (!self::hasSettings()) {
            return ['success' => false, 'message' => 'Dispositions-Einstellungen fehlen (DB-Update 2.81.4).'];
        }
        $vals = [
            'consumption_days' => max(7, min(365, (int) ($data['consumption_days'] ?? 90))),
            'default_lead_time_days' => max(0, min(365, (int) ($data['default_lead_time_days'] ?? 7))),
            'auto_sync_article_stock' => !empty($data['auto_sync_article_stock']) ? 1 : 0,
            'include_open_orders' => !empty($data['include_open_orders']) ? 1 : 0,
            'updated_at' => date('Y-m-d H:i:s'),
        ];
        $exists = db()->fetchOne('SELECT id FROM disp_settings WHERE id = 1');
        if ($exists) {
            db()->update('disp_settings', $vals, 'id = 1');
        } else {
            db()->insert('disp_settings', ['id' => 1] + $vals);
        }
        return ['success' => true, 'message' => 'Einstellungen gespeichert.'];
    }

    public static function isTrialLimited(): bool
    {
        if (!class_exists('License') || License::isModuleLicensed('disposition') || !License::isModuleTrialActive('disposition')) {
            return false;
        }
        if (!self::ready()) {
            return false;
        }
        return (int) (db()->fetchOne('SELECT COUNT(*) c FROM disp_rules')['c'] ?? 0) >= 100;
    }

    /** @return list<array<string,mixed>> */
    public static function listRules(?string $search = null): array
    {
        if (!self::ready()) {
            return [];
        }
        $hasRuleSupplier = db()->columnExists('disp_rules', 'supplier_id');
        $supplierExpr = $hasRuleSupplier ? 'COALESCE(r.supplier_id, a.supplier_id)' : 'a.supplier_id';
        $sql = "SELECT r.*, a.article_number, a.name, a.stock_quantity, a.unit, a.supplier_id AS article_supplier_id,
                       a.purchase_price, a.min_stock AS article_min, a.max_stock AS article_max, a.reorder_point,
                       s.company_name AS supplier_name
                FROM disp_rules r
                JOIN articles a ON a.id = r.article_id
                LEFT JOIN suppliers s ON s.id = {$supplierExpr}
                WHERE 1=1";
        $params = [];
        if ($search !== null && trim($search) !== '') {
            $sql .= ' AND (a.article_number LIKE ? OR a.name LIKE ? OR s.company_name LIKE ?)';
            $q = '%' . trim($search) . '%';
            $params = [$q, $q, $q];
        }
        $sql .= ' ORDER BY r.is_active DESC, a.name LIMIT 500';
        return db()->fetchAll($sql, $params);
    }

    /** @param array<string,mixed> $d */
    public static function saveRule(array $d, int $u): array
    {
        if (!self::ready()) {
            return ['success' => false, 'message' => 'Dispositions-Schema ist noch nicht verfügbar (DB-Update 2.81.0 / 2.81.4).'];
        }
        $a = (int) ($d['article_id'] ?? 0);
        $min = max(0.0, (float) ($d['min_qty'] ?? 0));
        $max = max($min, (float) ($d['max_qty'] ?? 0));
        if ($a < 1 || $max <= 0) {
            return ['success' => false, 'message' => 'Artikel sowie gültiger Maximalbestand erforderlich.'];
        }
        $article = db()->fetchOne('SELECT id FROM articles WHERE id = ?', [$a]);
        if (!$article) {
            return ['success' => false, 'message' => 'Artikel nicht gefunden.'];
        }

        $old = db()->fetchOne('SELECT id FROM disp_rules WHERE article_id = ?', [$a]);
        if (!$old && self::isTrialLimited()) {
            return ['success' => false, 'message' => 'Testlimit von 100 Regeln erreicht.'];
        }

        $supplierId = (int) ($d['supplier_id'] ?? 0);
        $v = [
            'min_qty' => $min,
            'max_qty' => $max,
            'reorder_qty' => max(0.0, (float) ($d['reorder_qty'] ?? 0)),
            'lead_time_days' => max(0, (int) ($d['lead_time_days'] ?? 0)),
            'is_active' => !empty($d['is_active']) ? 1 : 0,
            'notes' => trim((string) ($d['notes'] ?? '')) ?: null,
            'updated_at' => date('Y-m-d H:i:s'),
        ];
        if (db()->columnExists('disp_rules', 'safety_stock')) {
            $v['safety_stock'] = max(0.0, (float) ($d['safety_stock'] ?? 0));
        }
        if (db()->columnExists('disp_rules', 'supplier_id')) {
            $v['supplier_id'] = $supplierId > 0 ? $supplierId : null;
        }
        if (db()->columnExists('disp_rules', 'sync_to_article')) {
            $v['sync_to_article'] = !isset($d['sync_to_article']) || !empty($d['sync_to_article']) ? 1 : 0;
        }

        if ($old) {
            db()->update('disp_rules', $v, 'id = ?', [(int) $old['id']]);
            $ruleId = (int) $old['id'];
        } else {
            $ruleId = (int) db()->insert('disp_rules', ['article_id' => $a] + $v + [
                'created_by' => $u ?: null,
                'created_at' => date('Y-m-d H:i:s'),
            ]);
        }

        $settings = self::getSettings();
        $doSync = !empty($v['sync_to_article']) || (!isset($v['sync_to_article']) && !empty($settings['auto_sync_article_stock']));
        if ($doSync) {
            self::syncRuleToArticle($a, $min, $max, $v['safety_stock'] ?? 0.0, $supplierId);
        }

        return ['success' => true, 'message' => 'Dispositionsregel gespeichert.', 'id' => $ruleId];
    }

    public static function deleteRule(int $id): array
    {
        if (!self::ready() || $id < 1) {
            return ['success' => false, 'message' => 'Regel nicht gefunden.'];
        }
        db()->query('DELETE FROM disp_rules WHERE id = ?', [$id]);
        return ['success' => true, 'message' => 'Regel gelöscht.'];
    }

    private static function syncRuleToArticle(int $articleId, float $min, float $max, float $safety, int $supplierId): void
    {
        $upd = [
            'min_stock' => $min,
            'max_stock' => $max,
            'reorder_point' => max($min, $min + $safety),
        ];
        if ($supplierId > 0) {
            $upd['supplier_id'] = $supplierId;
        }
        db()->update('articles', $upd, 'id = ?', [$articleId]);
    }

    /**
     * Regeln aus Artikel-Meldebestand (min_stock / reorder_point) anlegen.
     */
    public static function importFromArticles(int $userId): array
    {
        if (!self::ready()) {
            return ['success' => false, 'message' => 'Schema nicht verfügbar.'];
        }
        $settings = self::getSettings();
        $articles = db()->fetchAll(
            "SELECT id, min_stock, max_stock, reorder_point, supplier_id
             FROM articles
             WHERE is_active = 1 AND (is_service = 0 OR is_service IS NULL)
               AND (min_stock > 0 OR reorder_point > 0)
             ORDER BY name LIMIT 2000"
        );
        $created = 0;
        $skipped = 0;
        foreach ($articles as $a) {
            if (self::isTrialLimited()) {
                break;
            }
            $exists = db()->fetchOne('SELECT id FROM disp_rules WHERE article_id = ?', [(int) $a['id']]);
            if ($exists) {
                $skipped++;
                continue;
            }
            $min = max((float) ($a['min_stock'] ?? 0), (float) ($a['reorder_point'] ?? 0));
            if ($min <= 0) {
                continue;
            }
            $max = (float) ($a['max_stock'] ?? 0);
            if ($max < $min) {
                $max = $min * 2;
            }
            $r = self::saveRule([
                'article_id' => (int) $a['id'],
                'min_qty' => $min,
                'max_qty' => $max,
                'reorder_qty' => 0,
                'safety_stock' => 0,
                'lead_time_days' => (int) $settings['default_lead_time_days'],
                'supplier_id' => (int) ($a['supplier_id'] ?? 0),
                'is_active' => 1,
                'sync_to_article' => 0,
            ], $userId);
            if (!empty($r['success'])) {
                $created++;
            }
        }
        return [
            'success' => true,
            'message' => $created . ' Regel(n) aus Artikelstammdaten importiert'
                . ($skipped > 0 ? ', ' . $skipped . ' übersprungen (bereits vorhanden)' : '') . '.',
            'created' => $created,
        ];
    }

    /** Offene Bestellmenge je Artikel (nicht geliefert). */
    private static function openOrderQtyByArticle(): array
    {
        if (!db()->tableExists('purchase_order_items')) {
            return [];
        }
        $rows = db()->fetchAll(
            "SELECT poi.article_id,
                    SUM(GREATEST(0, poi.quantity - COALESCE(poi.received_quantity, 0))) AS open_qty
             FROM purchase_order_items poi
             INNER JOIN purchase_orders po ON po.id = poi.order_id
             WHERE po.status NOT IN ('cancelled', 'received')
               AND (po.is_reorder_suggestion = 0 OR po.is_reorder_suggestion IS NULL)
               AND poi.article_id IS NOT NULL
             GROUP BY poi.article_id"
        );
        $map = [];
        foreach ($rows as $r) {
            $map[(int) $r['article_id']] = (float) ($r['open_qty'] ?? 0);
        }
        return $map;
    }

    /** Ø-Tagesverbrauch (Abgänge) der letzten N Tage. */
    private static function avgDailyConsumptionMap(int $days): array
    {
        if (!db()->tableExists('stock_movements') || $days < 1) {
            return [];
        }
        $rows = db()->fetchAll(
            "SELECT article_id, SUM(quantity) AS total_out
             FROM stock_movements
             WHERE movement_type = 'out'
               AND created_at >= DATE_SUB(NOW(), INTERVAL ? DAY)
             GROUP BY article_id",
            [$days]
        );
        $map = [];
        foreach ($rows as $r) {
            $map[(int) $r['article_id']] = (float) ($r['total_out'] ?? 0) / $days;
        }
        return $map;
    }

    public static function priorityForRow(float $stock, float $min, float $coverDays, int $leadDays): string
    {
        if ($stock <= 0) {
            return 'critical';
        }
        if ($leadDays > 0 && $coverDays >= 0 && $coverDays < $leadDays) {
            return 'critical';
        }
        if ($min > 0 && $stock <= $min * 0.5) {
            return 'high';
        }
        if ($leadDays > 0 && $coverDays >= 0 && $coverDays < $leadDays * 1.5) {
            return 'high';
        }
        return 'normal';
    }

    public static function priorityLabel(string $p): string
    {
        return match ($p) {
            'critical' => 'Engpass',
            'high' => 'Hoch',
            default => 'Normal',
        };
    }

    /**
     * Dispositionszeilen unter Meldebestand (angereichert).
     *
     * @param array{supplier_id?:int|string,priority?:string,search?:string} $filters
     * @return list<array<string,mixed>>
     */
    public static function dashboardRows(array $filters = []): array
    {
        if (!self::ready()) {
            return [];
        }
        $settings = self::getSettings();
        $openMap = !empty($settings['include_open_orders']) ? self::openOrderQtyByArticle() : [];
        $avgMap = self::avgDailyConsumptionMap((int) $settings['consumption_days']);

        $hasRuleSupplier = db()->columnExists('disp_rules', 'supplier_id');
        $supplierExpr = $hasRuleSupplier ? 'COALESCE(r.supplier_id, a.supplier_id)' : 'a.supplier_id';
        $sql = "SELECT r.*, a.article_number, a.name, a.stock_quantity, a.unit, a.purchase_price,
                       a.supplier_id AS article_supplier_id,
                       {$supplierExpr} AS effective_supplier_id,
                       s.company_name AS supplier_name
                FROM disp_rules r
                JOIN articles a ON a.id = r.article_id
                LEFT JOIN suppliers s ON s.id = {$supplierExpr}
                WHERE r.is_active = 1";
        $params = [];
        if (!empty($filters['supplier_id'])) {
            $sql .= " AND {$supplierExpr} = ?";
            $params[] = (int) $filters['supplier_id'];
        }
        if (!empty($filters['search'])) {
            $sql .= ' AND (a.article_number LIKE ? OR a.name LIKE ? OR s.company_name LIKE ?)';
            $q = '%' . trim((string) $filters['search']) . '%';
            $params[] = $q;
            $params[] = $q;
            $params[] = $q;
        }
        $sql .= ' ORDER BY a.name LIMIT 1000';
        $raw = db()->fetchAll($sql, $params);

        $rows = [];
        foreach ($raw as $r) {
            $stock = (float) ($r['stock_quantity'] ?? 0);
            $min = (float) ($r['min_qty'] ?? 0);
            $max = (float) ($r['max_qty'] ?? 0);
            $safety = (float) ($r['safety_stock'] ?? 0);
            $trigger = $min + $safety;
            $openQty = $openMap[(int) $r['article_id']] ?? 0.0;
            $available = $stock + $openQty;
            if ($available >= $trigger && $stock >= $min) {
                continue;
            }
            $suggested = (float) ($r['reorder_qty'] ?? 0);
            if ($suggested <= 0) {
                $suggested = max(0.0, $max - $available);
            }
            if ($suggested <= 0 && $available < $trigger) {
                $suggested = max(1.0, $trigger - $available);
            }
            $avg = $avgMap[(int) $r['article_id']] ?? 0.0;
            $coverDays = $avg > 0.0001 ? round($stock / $avg, 1) : -1.0;
            $lead = (int) ($r['lead_time_days'] ?? 0);
            if ($lead <= 0) {
                $lead = (int) $settings['default_lead_time_days'];
            }
            $priority = self::priorityForRow($stock, $min, $coverDays, $lead);
            if (!empty($filters['priority']) && $filters['priority'] !== $priority) {
                continue;
            }
            $r['open_order_qty'] = $openQty;
            $r['available_qty'] = $available;
            $r['suggested_qty'] = round($suggested, 4);
            $r['avg_daily_use'] = round($avg, 4);
            $r['cover_days'] = $coverDays;
            $r['priority'] = $priority;
            $r['effective_lead_days'] = $lead;
            $r['line_value'] = round($suggested * (float) ($r['purchase_price'] ?? 0), 2);
            $rows[] = $r;
        }

        usort($rows, static function ($a, $b) {
            $rank = ['critical' => 0, 'high' => 1, 'normal' => 2];
            $pa = $rank[$a['priority']] ?? 9;
            $pb = $rank[$b['priority']] ?? 9;
            if ($pa !== $pb) {
                return $pa <=> $pb;
            }
            return ((float) $b['min_qty'] - (float) $b['stock_quantity'])
                <=> ((float) $a['min_qty'] - (float) $a['stock_quantity']);
        });

        return $rows;
    }

    /** @return array{below_min:int,critical:int,high:int,suggested_value:float,suppliers:int,overdue:int} */
    public static function kpiStats(): array
    {
        $rows = self::dashboardRows();
        $critical = 0;
        $high = 0;
        $value = 0.0;
        $suppliers = [];
        foreach ($rows as $r) {
            if (($r['priority'] ?? '') === 'critical') {
                $critical++;
            } elseif (($r['priority'] ?? '') === 'high') {
                $high++;
            }
            $value += (float) ($r['line_value'] ?? 0);
            $sid = (int) ($r['effective_supplier_id'] ?? 0);
            if ($sid > 0) {
                $suppliers[$sid] = true;
            }
        }
        return [
            'below_min' => count($rows),
            'critical' => $critical,
            'high' => $high,
            'suggested_value' => round($value, 2),
            'suppliers' => count($suppliers),
            'overdue' => count(self::overdueOrders()),
        ];
    }

    /**
     * Nach Lieferant gruppieren.
     *
     * @param list<array<string,mixed>> $rows
     * @return array<int|string, array{supplier_id:int,supplier_name:string,lines:list<array>,total_qty:float,total_value:float}>
     */
    public static function groupBySupplier(array $rows): array
    {
        $groups = [];
        foreach ($rows as $r) {
            $sid = (int) ($r['effective_supplier_id'] ?? 0);
            $key = $sid > 0 ? (string) $sid : 'none';
            if (!isset($groups[$key])) {
                $groups[$key] = [
                    'supplier_id' => $sid,
                    'supplier_name' => $sid > 0
                        ? (string) ($r['supplier_name'] ?? ('Lieferant #' . $sid))
                        : 'Ohne Lieferant',
                    'lines' => [],
                    'total_qty' => 0.0,
                    'total_value' => 0.0,
                ];
            }
            $groups[$key]['lines'][] = $r;
            $groups[$key]['total_qty'] += (float) ($r['suggested_qty'] ?? 0);
            $groups[$key]['total_value'] += (float) ($r['line_value'] ?? 0);
        }
        uasort($groups, static fn($a, $b) => $b['total_value'] <=> $a['total_value']);
        return $groups;
    }

    /** @return list<array<string,mixed>> */
    public static function overdueOrders(int $limit = 50): array
    {
        if (!db()->tableExists('purchase_orders')) {
            return [];
        }
        return db()->fetchAll(
            "SELECT po.*, s.company_name AS supplier_name,
                    DATEDIFF(CURDATE(), po.expected_delivery) AS days_overdue
             FROM purchase_orders po
             LEFT JOIN suppliers s ON s.id = po.supplier_id
             WHERE po.expected_delivery IS NOT NULL
               AND po.expected_delivery < CURDATE()
               AND po.status NOT IN ('received', 'cancelled')
               AND (po.is_reorder_suggestion = 0 OR po.is_reorder_suggestion IS NULL)
             ORDER BY po.expected_delivery ASC
             LIMIT ?",
            [$limit]
        );
    }

    /** Auto-Vorschläge erzeugen und als disp_suggestions + echte PO-Entwürfe anlegen. */
    public static function runAutoSuggestions(int $u, array $filters = []): array
    {
        if (!self::ready()) {
            return ['success' => false, 'message' => 'Dispositions-Schema ist noch nicht verfügbar.'];
        }
        if (!db()->tableExists('disp_suggestions')) {
            return ['success' => false, 'message' => 'Vorschlags-Schema ist noch nicht verfügbar (DB-Update 2.81.0).'];
        }
        $rows = self::dashboardRows($filters);
        if ($rows === []) {
            return ['success' => true, 'message' => 'Keine Unterschreitungen – keine Vorschläge nötig.', 'run_id' => 0, 'count' => 0];
        }

        $run = (int) db()->insert('disp_runs', [
            'created_at' => date('Y-m-d H:i:s'),
            'created_by' => $u ?: null,
            'suggestion_count' => count($rows),
            'notes' => 'Dispositions-Lauf',
        ]);

        $created = 0;
        $poIds = [];
        $noSupplier = 0;
        foreach ($rows as $r) {
            $qty = (float) ($r['suggested_qty'] ?? 0);
            if ($qty <= 0) {
                continue;
            }
            $supplierId = (int) ($r['effective_supplier_id'] ?? 0);
            $articleId = (int) $r['article_id'];
            $priority = (string) ($r['priority'] ?? 'normal');
            $unitPrice = (float) ($r['purchase_price'] ?? 0);

            $sugData = [
                'run_id' => $run,
                'article_id' => $articleId,
                'suggested_qty' => $qty,
                'status' => 'open',
            ];
            if (db()->columnExists('disp_suggestions', 'supplier_id')) {
                $sugData['supplier_id'] = $supplierId > 0 ? $supplierId : null;
            }
            if (db()->columnExists('disp_suggestions', 'priority')) {
                $sugData['priority'] = $priority;
            }
            if (db()->columnExists('disp_suggestions', 'unit_price')) {
                $sugData['unit_price'] = $unitPrice;
            }
            if (db()->columnExists('disp_suggestions', 'notes')) {
                $sugData['notes'] = 'Priorität: ' . self::priorityLabel($priority);
            }
            $sugId = (int) db()->insert('disp_suggestions', $sugData);

            if ($supplierId < 1) {
                $noSupplier++;
                continue;
            }

            $poResult = PurchaseOrder::addDispositionSuggestionLine($articleId, $qty, $supplierId, $u);
            if (!empty($poResult['success']) && !empty($poResult['purchase_order_id'])) {
                $poId = (int) $poResult['purchase_order_id'];
                $poIds[$poId] = true;
                if (db()->columnExists('disp_suggestions', 'purchase_order_id')) {
                    db()->update('disp_suggestions', [
                        'purchase_order_id' => $poId,
                        'status' => 'ordered',
                    ], 'id = ?', [$sugId]);
                } else {
                    db()->update('disp_suggestions', ['status' => 'ordered'], 'id = ?', [$sugId]);
                }
                $created++;
            }
        }

        $msg = $created . ' Bestellvorschlag-Position(en) erzeugt';
        if (count($poIds) > 0) {
            $msg .= ' in ' . count($poIds) . ' Bestellung(en)';
        }
        if ($noSupplier > 0) {
            $msg .= '; ' . $noSupplier . ' ohne Lieferant übersprungen';
        }
        $msg .= '.';

        return [
            'success' => true,
            'message' => $msg,
            'run_id' => $run,
            'count' => $created,
            'purchase_order_ids' => array_keys($poIds),
        ];
    }

    /**
     * Einzelne Dashboard-Zeile (Artikel) in Bestellvorschlag umwandeln.
     */
    public static function createOrderFromArticle(int $articleId, float $qty, int $userId): array
    {
        if ($articleId < 1 || $qty <= 0) {
            return ['success' => false, 'message' => 'Artikel und Menge erforderlich.'];
        }
        $rule = self::ready()
            ? db()->fetchOne(
                'SELECT r.*, a.supplier_id AS article_supplier_id, a.purchase_price, a.stock_quantity
                 FROM disp_rules r JOIN articles a ON a.id = r.article_id WHERE r.article_id = ?',
                [$articleId]
            )
            : null;
        if (!$rule) {
            $article = db()->fetchOne('SELECT * FROM articles WHERE id = ?', [$articleId]);
            if (!$article) {
                return ['success' => false, 'message' => 'Artikel nicht gefunden.'];
            }
            $supplierId = (int) ($article['supplier_id'] ?? 0);
        } else {
            $supplierId = (int) ($rule['supplier_id'] ?? 0) ?: (int) ($rule['article_supplier_id'] ?? 0);
        }
        if ($supplierId < 1) {
            return ['success' => false, 'message' => 'Kein Lieferant zugeordnet – bitte in der Regel oder am Artikel hinterlegen.'];
        }
        $result = PurchaseOrder::addDispositionSuggestionLine($articleId, $qty, $supplierId, $userId);
        if (empty($result['success'])) {
            return $result;
        }
        return [
            'success' => true,
            'message' => 'Bestellvorschlag aktualisiert (PO #' . ($result['order_number'] ?? $result['purchase_order_id']) . ').',
            'purchase_order_id' => $result['purchase_order_id'] ?? null,
            'url' => 'index.php?suggestion=1&suggestion_kind=min_stock',
        ];
    }

    /**
     * Alle gefilterten Dashboard-Zeilen eines Lieferanten bestellen.
     */
    public static function createOrdersForSupplier(int $supplierId, int $userId, array $filters = []): array
    {
        $filters['supplier_id'] = $supplierId;
        $rows = self::dashboardRows($filters);
        if ($rows === []) {
            return ['success' => false, 'message' => 'Keine Positionen für diesen Lieferanten.'];
        }
        $added = 0;
        $poId = null;
        foreach ($rows as $r) {
            $qty = (float) ($r['suggested_qty'] ?? 0);
            if ($qty <= 0) {
                continue;
            }
            $res = PurchaseOrder::addDispositionSuggestionLine((int) $r['article_id'], $qty, $supplierId, $userId);
            if (!empty($res['success'])) {
                $added++;
                $poId = $res['purchase_order_id'] ?? $poId;
            }
        }
        if ($added === 0) {
            return ['success' => false, 'message' => 'Keine Positionen konnten angelegt werden.'];
        }
        return [
            'success' => true,
            'message' => $added . ' Position(en) als Bestellvorschlag für den Lieferanten erzeugt.',
            'purchase_order_id' => $poId,
            'url' => 'index.php?suggestion=1&suggestion_kind=min_stock',
        ];
    }

    /** @return list<array<string,mixed>> */
    public static function recentRuns(int $limit = 10): array
    {
        if (!db()->tableExists('disp_runs')) {
            return [];
        }
        return db()->fetchAll(
            'SELECT * FROM disp_runs ORDER BY created_at DESC LIMIT ?',
            [$limit]
        );
    }

    /** Optionaler Mehrlager-Hinweis (wenn lizenziert). */
    public static function mehrlagerHintHtml(): string
    {
        if (!class_exists('License') || !method_exists('License', 'isModuleAccessible')) {
            return '';
        }
        if (!License::isModuleAccessible('mehrlager')) {
            return '';
        }
        if (!db()->tableExists('ml_warehouses')) {
            return '';
        }
        return '<p class="hint disp-mehrlager-hint">Mehrlager ist aktiv – Bestände werden derzeit am Gesamtbestand disponiert. '
            . 'Lagerbezogene Nachschubplanung folgt bei Bedarf über <a href="../mehrlager/index.php">Mehrlager</a>.</p>';
    }
}
