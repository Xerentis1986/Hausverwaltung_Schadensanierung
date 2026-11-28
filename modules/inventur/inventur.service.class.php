<?php
/**
 * Inventur-Modul – Geschäftslogik
 */
declare(strict_types=1);

require_once __DIR__ . '/../articles/article.class.php';

class InventurService
{
    public const STATUSES = [
        'draft' => 'Entwurf',
        'running' => 'Laufend',
        'completed' => 'Abgeschlossen',
        'cancelled' => 'Storniert',
    ];

    public const TYPES = [
        'full' => 'Vollinventur',
        'partial' => 'Teilinventur',
    ];

    public static function canManage(): bool
    {
        return Auth::isManager();
    }

    public static function canCount(): bool
    {
        return Auth::isLoggedIn();
    }

    /** Deep-Link in den Lagerscan (Inventur-Modus). */
    public static function warehouseScanUrl(int $sessionId = 0): string
    {
        $url = '../warehouse_worker/mobile.php?mode=inventur';
        if ($sessionId > 0) {
            $url .= '&session_id=' . $sessionId;
        }
        return $url;
    }

    /**
     * Laufende Inventuren für den Lagerscan (mit Fortschritt).
     * @return list<array<string,mixed>>
     */
    public static function getRunningForMobile(): array
    {
        if (!self::canCount()) {
            return [];
        }
        if (class_exists('License') && method_exists('License', 'isModuleAccessible')
            && !License::isModuleAccessible('inventur')) {
            return [];
        }
        return self::getSessions(['status' => 'running']);
    }

    public static function statusLabel(string $status): string
    {
        return self::STATUSES[$status] ?? $status;
    }

    public static function typeLabel(string $type): string
    {
        return self::TYPES[$type] ?? $type;
    }

    public static function nextNumber(): string
    {
        $year = date('Y');
        $prefix = 'INV-' . $year . '-';
        $row = db()->fetchOne(
            "SELECT number FROM inventory_sessions WHERE number LIKE ? ORDER BY id DESC LIMIT 1",
            [$prefix . '%']
        );
        $seq = 1;
        if ($row && preg_match('/(\d+)$/', (string) $row['number'], $m)) {
            $seq = (int) $m[1] + 1;
        }
        return $prefix . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
    }

    /** @return list<array<string,mixed>> */
    public static function getSessions(array $filters = []): array
    {
        $sql = "SELECT s.*,
                       u.username AS created_by_name,
                       (SELECT COUNT(*) FROM inventory_lines l WHERE l.session_id = s.id) AS line_count,
                       (SELECT COUNT(*) FROM inventory_lines l WHERE l.session_id = s.id AND l.is_counted = 1) AS counted_count,
                       (SELECT COUNT(*) FROM inventory_lines l WHERE l.session_id = s.id AND l.is_counted = 1
                            AND ABS(IFNULL(l.counted_qty,0) - IFNULL(l.expected_qty,0)) > 0.0001) AS diff_count
                FROM inventory_sessions s
                LEFT JOIN users u ON u.id = s.created_by
                WHERE 1=1";
        $params = [];
        if (!empty($filters['status'])) {
            $sql .= ' AND s.status = ?';
            $params[] = $filters['status'];
        }
        if (!empty($filters['search'])) {
            $sql .= ' AND (s.number LIKE ? OR s.name LIKE ?)';
            $q = '%' . $filters['search'] . '%';
            $params[] = $q;
            $params[] = $q;
        }
        $sql .= ' ORDER BY s.id DESC LIMIT 200';
        return db()->fetchAll($sql, $params);
    }

    public static function getSession(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }
        $row = db()->fetchOne(
            "SELECT s.*, u.username AS created_by_name
             FROM inventory_sessions s
             LEFT JOIN users u ON u.id = s.created_by
             WHERE s.id = ?",
            [$id]
        );
        return $row ?: null;
    }

    /** @return array{total:int,counted:int,open:int,with_diff:int,progress:float} */
    public static function getProgress(int $sessionId): array
    {
        $row = db()->fetchOne(
            "SELECT
                COUNT(*) AS total,
                SUM(CASE WHEN is_counted = 1 THEN 1 ELSE 0 END) AS counted,
                SUM(CASE WHEN is_counted = 0 THEN 1 ELSE 0 END) AS open_count,
                SUM(CASE WHEN is_counted = 1 AND ABS(IFNULL(counted_qty,0) - IFNULL(expected_qty,0)) > 0.0001 THEN 1 ELSE 0 END) AS with_diff
             FROM inventory_lines WHERE session_id = ?",
            [$sessionId]
        );
        $total = (int) ($row['total'] ?? 0);
        $counted = (int) ($row['counted'] ?? 0);
        return [
            'total' => $total,
            'counted' => $counted,
            'open' => (int) ($row['open_count'] ?? 0),
            'with_diff' => (int) ($row['with_diff'] ?? 0),
            'progress' => $total > 0 ? round(($counted / $total) * 100, 1) : 0.0,
        ];
    }

    /**
     * @return list<array<string,mixed>>
     */
    public static function getLines(int $sessionId, array $filters = []): array
    {
        $sql = "SELECT l.*,
                       cu.username AS counted_by_name,
                       a.stock_quantity AS current_stock
                FROM inventory_lines l
                LEFT JOIN users cu ON cu.id = l.counted_by
                LEFT JOIN articles a ON a.id = l.article_id
                WHERE l.session_id = ?";
        $params = [$sessionId];

        if (($filters['filter'] ?? '') === 'open') {
            $sql .= ' AND l.is_counted = 0';
        } elseif (($filters['filter'] ?? '') === 'counted') {
            $sql .= ' AND l.is_counted = 1';
        } elseif (($filters['filter'] ?? '') === 'diff') {
            $sql .= ' AND l.is_counted = 1 AND ABS(IFNULL(l.counted_qty,0) - IFNULL(l.expected_qty,0)) > 0.0001';
        }

        if (!empty($filters['search'])) {
            $sql .= ' AND (l.article_number LIKE ? OR l.article_name LIKE ? OR IFNULL(l.barcode,\'\') LIKE ? OR IFNULL(l.storage_location,\'\') LIKE ?)';
            $q = '%' . $filters['search'] . '%';
            $params[] = $q;
            $params[] = $q;
            $params[] = $q;
            $params[] = $q;
        }

        $sql .= ' ORDER BY l.storage_location ASC, l.article_number ASC';
        return db()->fetchAll($sql, $params);
    }

    public static function getLine(int $lineId): ?array
    {
        $row = db()->fetchOne('SELECT * FROM inventory_lines WHERE id = ?', [$lineId]);
        return $row ?: null;
    }

    public static function getLineByArticle(int $sessionId, int $articleId): ?array
    {
        $row = db()->fetchOne(
            'SELECT * FROM inventory_lines WHERE session_id = ? AND article_id = ?',
            [$sessionId, $articleId]
        );
        return $row ?: null;
    }

    /** @return list<string> */
    public static function distinctStorageLocations(): array
    {
        $rows = db()->fetchAll(
            "SELECT DISTINCT storage_location FROM articles
             WHERE storage_location IS NOT NULL AND TRIM(storage_location) <> ''
             ORDER BY storage_location ASC LIMIT 500"
        );
        return array_values(array_map(static fn($r) => (string) $r['storage_location'], $rows));
    }

    /**
     * @param array<string,mixed> $data
     * @return array{success:bool,message:string,id?:int}
     */
    public static function createSession(array $data, int $userId): array
    {
        if (!self::canManage()) {
            return ['success' => false, 'message' => 'Keine Berechtigung zum Anlegen einer Inventur.'];
        }

        $name = trim((string) ($data['name'] ?? ''));
        if ($name === '') {
            return ['success' => false, 'message' => 'Bitte einen Namen angeben.'];
        }

        $type = (($data['type'] ?? 'full') === 'partial') ? 'partial' : 'full';
        $stockDate = trim((string) ($data['stock_date'] ?? date('Y-m-d')));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $stockDate)) {
            $stockDate = date('Y-m-d');
        }

        $filterLocation = trim((string) ($data['filter_storage_location'] ?? ''));
        $filterCategoryId = (int) ($data['filter_category_id'] ?? 0);
        $filterSearch = trim((string) ($data['filter_search'] ?? ''));
        $notes = trim((string) ($data['notes'] ?? ''));
        $includeInactive = !empty($data['include_inactive']);

        if ($type === 'full') {
            $filterLocation = '';
            $filterCategoryId = 0;
            $filterSearch = '';
        }

        if ($type === 'partial' && $filterLocation === '' && $filterCategoryId <= 0 && $filterSearch === '') {
            return ['success' => false, 'message' => 'Für eine Teilinventur bitte Lagerort, Warengruppe oder Suche angeben.'];
        }

        $articleFilters = ['is_service' => 0];
        if (!$includeInactive) {
            $articleFilters['is_active'] = 1;
        }
        if ($type === 'partial') {
            if ($filterCategoryId > 0) {
                $articleFilters['category_id'] = $filterCategoryId;
            }
            if ($filterSearch !== '') {
                $articleFilters['search'] = $filterSearch;
            }
        }

        $articles = self::fetchArticlesForInventur($articleFilters, $filterLocation);
        if ($articles === []) {
            return ['success' => false, 'message' => 'Keine Artikel für die Inventurliste gefunden.'];
        }

        try {
            db()->beginTransaction();
            $sessionId = (int) db()->insert('inventory_sessions', [
                'number' => self::nextNumber(),
                'name' => $name,
                'type' => $type,
                'status' => 'draft',
                'stock_date' => $stockDate,
                'filter_storage_location' => $filterLocation !== '' ? $filterLocation : null,
                'filter_category_id' => $filterCategoryId > 0 ? $filterCategoryId : null,
                'filter_search' => $filterSearch !== '' ? $filterSearch : null,
                'notes' => $notes !== '' ? $notes : null,
                'created_by' => $userId > 0 ? $userId : null,
            ]);

            foreach ($articles as $article) {
                db()->insert('inventory_lines', [
                    'session_id' => $sessionId,
                    'article_id' => (int) $article['id'],
                    'article_number' => (string) ($article['article_number'] ?? ''),
                    'article_name' => (string) ($article['name'] ?? ''),
                    'barcode' => $article['barcode'] ?? null,
                    'storage_location' => $article['storage_location'] ?? null,
                    'expected_qty' => (float) ($article['stock_quantity'] ?? 0),
                    'counted_qty' => null,
                    'is_counted' => 0,
                ]);
            }

            self::audit($sessionId, null, $userId, 'created', 'Inventur angelegt mit ' . count($articles) . ' Positionen.');
            db()->commit();
            return ['success' => true, 'message' => 'Inventur angelegt.', 'id' => $sessionId];
        } catch (Throwable $e) {
            if (db()->inTransaction()) {
                db()->rollback();
            }
            error_log('Inventur create: ' . $e->getMessage());
            return ['success' => false, 'message' => 'Inventur konnte nicht angelegt werden.'];
        }
    }

    /**
     * @param array<string,mixed> $filters
     * @return list<array<string,mixed>>
     */
    private static function fetchArticlesForInventur(array $filters, string $storageLocation): array
    {
        $sql = "SELECT a.id, a.article_number, a.name, a.barcode, a.storage_location, a.stock_quantity
                FROM articles a
                LEFT JOIN article_categories ac ON a.category_id = ac.id
                WHERE 1=1";
        $params = [];

        if (isset($filters['is_active'])) {
            $sql .= ' AND a.is_active = ?';
            $params[] = (int) $filters['is_active'];
        }
        if (db()->columnExists('articles', 'is_service')) {
            $sql .= ' AND COALESCE(a.is_service, 0) = 0';
        }
        if (!empty($filters['category_id'])) {
            $sql .= ' AND a.category_id = ?';
            $params[] = (int) $filters['category_id'];
        }
        if (!empty($filters['search'])) {
            $sql .= ' AND (a.article_number LIKE ? OR a.name LIKE ? OR IFNULL(a.barcode,\'\') LIKE ? OR IFNULL(a.datanorm_matchcode,\'\') LIKE ?)';
            $q = '%' . $filters['search'] . '%';
            $params[] = $q;
            $params[] = $q;
            $params[] = $q;
            $params[] = $q;
        }
        if ($storageLocation !== '') {
            $sql .= ' AND IFNULL(a.storage_location,\'\') = ?';
            $params[] = $storageLocation;
        }

        $sql .= ' ORDER BY a.storage_location ASC, a.article_number ASC LIMIT 20000';
        return db()->fetchAll($sql, $params);
    }

    /** @return array{success:bool,message:string} */
    public static function startSession(int $sessionId, int $userId): array
    {
        if (!self::canManage()) {
            return ['success' => false, 'message' => 'Keine Berechtigung zum Starten.'];
        }
        $session = self::getSession($sessionId);
        if (!$session) {
            return ['success' => false, 'message' => 'Inventur nicht gefunden.'];
        }
        if (($session['status'] ?? '') !== 'draft') {
            return ['success' => false, 'message' => 'Nur Entwürfe können gestartet werden.'];
        }

        // Sollbestand beim Start aktualisieren
        $lines = db()->fetchAll('SELECT id, article_id FROM inventory_lines WHERE session_id = ?', [$sessionId]);
        foreach ($lines as $line) {
            $article = Article::getById((int) $line['article_id']);
            if ($article) {
                db()->update('inventory_lines', [
                    'expected_qty' => (float) ($article['stock_quantity'] ?? 0),
                    'article_number' => (string) ($article['article_number'] ?? ''),
                    'article_name' => (string) ($article['name'] ?? ''),
                    'barcode' => $article['barcode'] ?? null,
                    'storage_location' => $article['storage_location'] ?? null,
                ], 'id = ?', [(int) $line['id']]);
            }
        }

        db()->update('inventory_sessions', [
            'status' => 'running',
            'started_at' => date('Y-m-d H:i:s'),
        ], 'id = ?', [$sessionId]);
        self::audit($sessionId, null, $userId, 'started', 'Inventur gestartet.');
        return [
            'success' => true,
            'message' => 'Inventur gestartet – bereit für den Lagerscan.',
            'warehouse_scan_url' => self::warehouseScanUrl($sessionId),
        ];
    }

    /** @return array{success:bool,message:string} */
    public static function cancelSession(int $sessionId, int $userId): array
    {
        if (!self::canManage()) {
            return ['success' => false, 'message' => 'Keine Berechtigung zum Stornieren.'];
        }
        $session = self::getSession($sessionId);
        if (!$session) {
            return ['success' => false, 'message' => 'Inventur nicht gefunden.'];
        }
        if (!in_array($session['status'] ?? '', ['draft', 'running'], true)) {
            return ['success' => false, 'message' => 'Diese Inventur kann nicht storniert werden.'];
        }
        db()->update('inventory_sessions', [
            'status' => 'cancelled',
        ], 'id = ?', [$sessionId]);
        self::audit($sessionId, null, $userId, 'cancelled', 'Inventur storniert.');
        return ['success' => true, 'message' => 'Inventur storniert.'];
    }

    /** @return array{success:bool,message:string} */
    public static function completeSession(int $sessionId, int $userId): array
    {
        if (!self::canManage()) {
            return ['success' => false, 'message' => 'Keine Berechtigung zum Abschließen.'];
        }
        $session = self::getSession($sessionId);
        if (!$session) {
            return ['success' => false, 'message' => 'Inventur nicht gefunden.'];
        }
        if (($session['status'] ?? '') !== 'running') {
            return ['success' => false, 'message' => 'Nur laufende Inventuren können abgeschlossen werden.'];
        }
        $progress = self::getProgress($sessionId);
        if ($progress['open'] > 0) {
            return ['success' => false, 'message' => 'Es sind noch ' . $progress['open'] . ' Position(en) offen. Bitte alle zählen oder als 0 erfassen.'];
        }
        db()->update('inventory_sessions', [
            'status' => 'completed',
            'completed_at' => date('Y-m-d H:i:s'),
        ], 'id = ?', [$sessionId]);
        self::audit($sessionId, null, $userId, 'completed', 'Inventur abgeschlossen.');
        return ['success' => true, 'message' => 'Inventur abgeschlossen.'];
    }

    /**
     * Menge setzen (manuell oder Scan). $mode: set | add
     * @return array{success:bool,message:string,line?:array<string,mixed>}
     */
    public static function countLine(int $lineId, float $qty, int $userId, string $mode = 'set', string $notes = ''): array
    {
        if (!self::canCount()) {
            return ['success' => false, 'message' => 'Keine Berechtigung.'];
        }
        $line = self::getLine($lineId);
        if (!$line) {
            return ['success' => false, 'message' => 'Position nicht gefunden.'];
        }
        $session = self::getSession((int) $line['session_id']);
        if (!$session || ($session['status'] ?? '') !== 'running') {
            return ['success' => false, 'message' => 'Zählung nur bei laufender Inventur möglich.'];
        }
        if ($qty < 0) {
            return ['success' => false, 'message' => 'Menge darf nicht negativ sein.'];
        }

        $newQty = $qty;
        if ($mode === 'add') {
            $base = !empty($line['is_counted']) ? (float) ($line['counted_qty'] ?? 0) : 0.0;
            $newQty = $base + $qty;
        }

        $expected = (float) ($line['expected_qty'] ?? 0);
        $diff = $newQty - $expected;
        $update = [
            'counted_qty' => $newQty,
            'is_counted' => 1,
            'difference' => $diff,
            'counted_by' => $userId > 0 ? $userId : null,
            'counted_at' => date('Y-m-d H:i:s'),
        ];
        if ($notes !== '') {
            $update['notes'] = mb_substr($notes, 0, 500);
        }
        db()->update('inventory_lines', $update, 'id = ?', [$lineId]);
        self::audit(
            (int) $line['session_id'],
            $lineId,
            $userId,
            $mode === 'add' ? 'scan_count' : 'manual_count',
            'Artikel ' . ($line['article_number'] ?? '') . ': Ist = ' . self::fmtQty($newQty)
            . ' (Soll ' . self::fmtQty($expected) . ', Diff ' . self::fmtQty($diff) . ')'
        );

        $fresh = self::getLine($lineId);
        $progress = self::getProgress((int) $line['session_id']);
        return [
            'success' => true,
            'message' => 'Menge gespeichert.',
            'line' => $fresh ?: [],
            'progress' => $progress,
        ];
    }

    /**
     * Artikel per Barcode/Artikelnummer in laufender Inventur zählen.
     * @return array{success:bool,message:string,line?:array<string,mixed>,progress?:array<string,mixed>}
     */
    public static function countByCode(int $sessionId, string $code, float $qty, int $userId, string $mode = 'add'): array
    {
        $code = trim($code);
        if ($code === '') {
            return ['success' => false, 'message' => 'Bitte Barcode oder Artikelnummer scannen.'];
        }
        $session = self::getSession($sessionId);
        if (!$session || ($session['status'] ?? '') !== 'running') {
            return ['success' => false, 'message' => 'Zählung nur bei laufender Inventur möglich.'];
        }

        $article = Article::getByBarcode($code);
        if (!$article) {
            $article = Article::getByArticleNumber($code);
        }
        if (!$article) {
            return ['success' => false, 'message' => 'Artikel nicht gefunden: ' . $code];
        }

        $line = self::getLineByArticle($sessionId, (int) $article['id']);
        if (!$line) {
            return ['success' => false, 'message' => 'Artikel ist nicht in dieser Inventurliste.'];
        }

        $result = self::countLine((int) $line['id'], $qty, $userId, $mode);
        if (!empty($result['success'])) {
            $expected = (float) ($result['line']['expected_qty'] ?? $line['expected_qty'] ?? 0);
            $counted = (float) ($result['line']['counted_qty'] ?? 0);
            $result['message'] = ($line['article_number'] ?? '') . ' · ' . ($line['article_name'] ?? '')
                . ' → Ist ' . self::fmtQty($counted)
                . ' (Soll ' . self::fmtQty($expected) . ')';
            $result['session'] = [
                'id' => $sessionId,
                'number' => (string) ($session['number'] ?? ''),
                'name' => (string) ($session['name'] ?? ''),
            ];
        }
        return $result;
    }

    /**
     * Differenzen in den Artikelbestand übernehmen (nur abgeschlossene Inventur).
     * @return array{success:bool,message:string,applied?:int}
     */
    public static function applyStock(int $sessionId, int $userId): array
    {
        if (!self::canManage()) {
            return ['success' => false, 'message' => 'Keine Berechtigung für Bestandsübernahme.'];
        }
        $session = self::getSession($sessionId);
        if (!$session) {
            return ['success' => false, 'message' => 'Inventur nicht gefunden.'];
        }
        if (($session['status'] ?? '') !== 'completed') {
            return ['success' => false, 'message' => 'Bestand kann nur nach Abschluss übernommen werden.'];
        }
        if (!empty($session['apply_stock'])) {
            return ['success' => false, 'message' => 'Bestand wurde bereits übernommen.'];
        }

        $lines = db()->fetchAll(
            'SELECT * FROM inventory_lines WHERE session_id = ? AND is_counted = 1 AND stock_applied = 0',
            [$sessionId]
        );
        $applied = 0;
        $number = (string) ($session['number'] ?? ('#' . $sessionId));

        try {
            db()->beginTransaction();
            foreach ($lines as $line) {
                $articleId = (int) $line['article_id'];
                $article = Article::getById($articleId);
                if (!$article) {
                    continue;
                }
                $oldStock = (float) ($article['stock_quantity'] ?? 0);
                $newStock = (float) ($line['counted_qty'] ?? 0);
                if ($newStock < 0) {
                    $newStock = 0;
                }
                $delta = $newStock - $oldStock;
                if (abs($delta) < 0.00001) {
                    db()->update('inventory_lines', ['stock_applied' => 1], 'id = ?', [(int) $line['id']]);
                    continue;
                }

                db()->update('articles', ['stock_quantity' => $newStock], 'id = ?', [$articleId]);
                Article::addStockMovement(
                    $articleId,
                    'adjustment',
                    abs($delta),
                    $oldStock,
                    $newStock,
                    'inventur',
                    $sessionId,
                    'Inventur ' . $number . ' – Soll/Ist-Übernahme',
                    $userId
                );

                db()->update('inventory_lines', [
                    'stock_applied' => 1,
                    'difference' => $newStock - (float) ($line['expected_qty'] ?? 0),
                ], 'id = ?', [(int) $line['id']]);
                $applied++;
            }

            db()->update('inventory_sessions', [
                'apply_stock' => 1,
                'applied_at' => date('Y-m-d H:i:s'),
                'applied_by' => $userId > 0 ? $userId : null,
            ], 'id = ?', [$sessionId]);
            self::audit($sessionId, null, $userId, 'stock_applied', $applied . ' Bestandsänderung(en) übernommen.');
            db()->commit();
            return [
                'success' => true,
                'message' => $applied . ' Artikelbestand(e) angepasst.',
                'applied' => $applied,
            ];
        } catch (Throwable $e) {
            if (db()->inTransaction()) {
                db()->rollback();
            }
            error_log('Inventur applyStock: ' . $e->getMessage());
            return ['success' => false, 'message' => 'Bestandsübernahme fehlgeschlagen: ' . $e->getMessage()];
        }
    }

    /** @return list<array<string,mixed>> */
    public static function getAudit(int $sessionId, int $limit = 100): array
    {
        return db()->fetchAll(
            "SELECT a.*, u.username
             FROM inventory_audit a
             LEFT JOIN users u ON u.id = a.user_id
             WHERE a.session_id = ?
             ORDER BY a.id DESC
             LIMIT ?",
            [$sessionId, $limit]
        );
    }

    public static function audit(int $sessionId, ?int $lineId, int $userId, string $action, string $details = ''): void
    {
        try {
            db()->insert('inventory_audit', [
                'session_id' => $sessionId,
                'line_id' => $lineId,
                'user_id' => $userId > 0 ? $userId : null,
                'action' => mb_substr($action, 0, 50),
                'details' => $details !== '' ? mb_substr($details, 0, 1000) : null,
            ]);
        } catch (Throwable $e) {
            error_log('Inventur audit: ' . $e->getMessage());
        }
    }

    public static function fmtQty($value): string
    {
        $n = (float) $value;
        if (abs($n - round($n)) < 0.00001) {
            return (string) (int) round($n);
        }
        return number_format($n, 2, ',', '.');
    }

    public static function actionLabel(string $action): string
    {
        $map = [
            'created' => 'Angelegt',
            'started' => 'Gestartet',
            'cancelled' => 'Storniert',
            'completed' => 'Abgeschlossen',
            'manual_count' => 'Manuelle Zählung',
            'scan_count' => 'Scan-Zählung',
            'stock_applied' => 'Bestandsübernahme',
        ];
        return $map[$action] ?? $action;
    }
}
