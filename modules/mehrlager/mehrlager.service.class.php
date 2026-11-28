<?php
declare(strict_types=1);

class MehrlagerService
{
    private static function ready(string $t): bool
    {
        return db()->tableExists($t);
    }

    public static function isAvailable(): bool
    {
        return class_exists('License') && License::isModuleAccessible('mehrlager') && self::ready('wh_locations');
    }

    /** @return list<array<string,mixed>> */
    public static function listWarehouses(bool $activeOnly = false): array
    {
        if (!self::ready('wh_locations')) {
            return [];
        }
        $sql = 'SELECT w.*, COUNT(s.id) AS article_count, COALESCE(SUM(s.qty),0) AS total_qty
                FROM wh_locations w
                LEFT JOIN wh_stock s ON s.warehouse_id = w.id';
        if ($activeOnly) {
            $sql .= ' WHERE w.is_active = 1';
        }
        $sql .= ' GROUP BY w.id ORDER BY w.is_default DESC, w.code';
        return db()->fetchAll($sql);
    }

    public static function getWarehouse(int $id): ?array
    {
        if ($id < 1 || !self::ready('wh_locations')) {
            return null;
        }
        return db()->fetchOne('SELECT * FROM wh_locations WHERE id = ?', [$id]) ?: null;
    }

    /** @return array{success:bool,message:string} */
    public static function saveWarehouse(array $d): array
    {
        if (!self::ready('wh_locations')) {
            return ['success' => false, 'message' => 'Lager-Tabellen sind noch nicht installiert.'];
        }
        if (self::isTrialLimited() && empty($d['id'])) {
            return ['success' => false, 'message' => 'Im Testzeitraum sind maximal 3 Lager möglich.'];
        }
        $code = trim((string) ($d['code'] ?? ''));
        $name = trim((string) ($d['name'] ?? ''));
        if ($code === '' || $name === '') {
            return ['success' => false, 'message' => 'Code und Bezeichnung sind erforderlich.'];
        }
        $row = [
            'code' => mb_substr($code, 0, 40),
            'name' => mb_substr($name, 0, 200),
            'address' => trim((string) ($d['address'] ?? '')) ?: null,
            'is_active' => !empty($d['is_active']) ? 1 : 0,
            'is_default' => !empty($d['is_default']) ? 1 : 0,
        ];
        if (!empty($row['is_default'])) {
            db()->query('UPDATE wh_locations SET is_default = 0');
        }
        if (!empty($d['id'])) {
            db()->update('wh_locations', $row, 'id = ?', [(int) $d['id']]);
        } else {
            db()->insert('wh_locations', $row);
        }
        return ['success' => true, 'message' => 'Lagerort gespeichert.'];
    }

    /** @return list<array<string,mixed>> */
    public static function stockForWarehouse(int $id): array
    {
        if ($id < 1 || !self::ready('wh_stock')) {
            return [];
        }
        return db()->fetchAll(
            'SELECT s.*, a.article_number, a.name, a.unit
             FROM wh_stock s
             JOIN articles a ON a.id = s.article_id
             WHERE s.warehouse_id = ?
             ORDER BY a.article_number',
            [$id]
        );
    }

    /** @return list<array<string,mixed>> */
    public static function stockForArticle(int $articleId): array
    {
        if ($articleId < 1 || !self::ready('wh_stock') || !self::ready('wh_locations')) {
            return [];
        }
        return db()->fetchAll(
            'SELECT s.qty, w.id AS warehouse_id, w.code, w.name, w.is_default, w.is_active
             FROM wh_locations w
             LEFT JOIN wh_stock s ON s.warehouse_id = w.id AND s.article_id = ?
             WHERE w.is_active = 1
             ORDER BY w.is_default DESC, w.code',
            [$articleId]
        );
    }

    /** @return array{success:bool,message:string} */
    public static function adjustStock(int $warehouse, int $article, float $delta): array
    {
        if (!self::ready('wh_stock')) {
            return ['success' => false, 'message' => 'Lager-Tabellen sind noch nicht installiert.'];
        }
        if ($warehouse < 1 || $article < 1) {
            return ['success' => false, 'message' => 'Lager und Artikel erforderlich.'];
        }
        $row = db()->fetchOne(
            'SELECT id, qty FROM wh_stock WHERE warehouse_id = ? AND article_id = ?',
            [$warehouse, $article]
        );
        if ($row) {
            db()->update(
                'wh_stock',
                ['qty' => (float) $row['qty'] + $delta, 'updated_at' => date('Y-m-d H:i:s')],
                'id = ?',
                [(int) $row['id']]
            );
        } else {
            db()->insert('wh_stock', [
                'warehouse_id' => $warehouse,
                'article_id' => $article,
                'qty' => $delta,
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
        }
        return ['success' => true, 'message' => 'Bestand aktualisiert.'];
    }

    /** @return array{success:bool,message:string} */
    public static function setStock(int $warehouse, int $article, float $qty): array
    {
        if (!self::ready('wh_stock')) {
            return ['success' => false, 'message' => 'Lager-Tabellen sind noch nicht installiert.'];
        }
        $row = db()->fetchOne(
            'SELECT id FROM wh_stock WHERE warehouse_id = ? AND article_id = ?',
            [$warehouse, $article]
        );
        if ($row) {
            db()->update(
                'wh_stock',
                ['qty' => $qty, 'updated_at' => date('Y-m-d H:i:s')],
                'id = ?',
                [(int) $row['id']]
            );
        } else {
            db()->insert('wh_stock', [
                'warehouse_id' => $warehouse,
                'article_id' => $article,
                'qty' => $qty,
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
        }
        return ['success' => true, 'message' => 'Bestand gesetzt.'];
    }

    /** @return list<array<string,mixed>> */
    public static function listTransfers(): array
    {
        if (!self::ready('wh_transfers')) {
            return [];
        }
        return db()->fetchAll(
            'SELECT t.*, f.name AS from_name, d.name AS to_name
             FROM wh_transfers t
             LEFT JOIN wh_locations f ON f.id = t.from_warehouse_id
             LEFT JOIN wh_locations d ON d.id = t.to_warehouse_id
             ORDER BY t.id DESC
             LIMIT 200'
        );
    }

    /** @return array{success:bool,message:string,id?:int} */
    public static function createTransfer(array $d, int $user): array
    {
        if (!self::ready('wh_transfers')) {
            return ['success' => false, 'message' => 'Lager-Tabellen sind noch nicht installiert.'];
        }
        $from = (int) ($d['from_warehouse_id'] ?? 0);
        $to = (int) ($d['to_warehouse_id'] ?? 0);
        if ($from < 1 || $to < 1 || $from === $to) {
            return ['success' => false, 'message' => 'Bitte unterschiedliche Quell- und Ziellager wählen.'];
        }
        $last = db()->fetchOne(
            "SELECT number FROM wh_transfers WHERE number LIKE ? ORDER BY id DESC LIMIT 1",
            ['UL-' . date('Y') . '-%']
        );
        $n = preg_match('/(\d+)$/', (string) ($last['number'] ?? ''), $m) ? (int) $m[1] + 1 : 1;
        $id = (int) db()->insert('wh_transfers', [
            'number' => 'UL-' . date('Y') . '-' . str_pad((string) $n, 4, '0', STR_PAD_LEFT),
            'from_warehouse_id' => $from,
            'to_warehouse_id' => $to,
            'status' => 'draft',
            'notes' => trim((string) ($d['notes'] ?? '')) ?: null,
            'created_by' => $user ?: null,
        ]);
        foreach (($d['lines'] ?? []) as $line) {
            if ((int) ($line['article_id'] ?? 0) > 0 && (float) ($line['quantity'] ?? 0) > 0) {
                db()->insert('wh_transfer_lines', [
                    'transfer_id' => $id,
                    'article_id' => (int) $line['article_id'],
                    'quantity' => (float) $line['quantity'],
                ]);
            }
        }
        return ['success' => true, 'id' => $id, 'message' => 'Umlagerung angelegt.'];
    }

    public static function getTransfer(int $id): ?array
    {
        if ($id < 1 || !self::ready('wh_transfers')) {
            return null;
        }
        $t = db()->fetchOne(
            'SELECT t.*, f.name AS from_name, f.code AS from_code, d.name AS to_name, d.code AS to_code
             FROM wh_transfers t
             LEFT JOIN wh_locations f ON f.id = t.from_warehouse_id
             LEFT JOIN wh_locations d ON d.id = t.to_warehouse_id
             WHERE t.id = ?',
            [$id]
        );
        return $t ?: null;
    }

    /** @return list<array<string,mixed>> */
    public static function getTransferLines(int $id): array
    {
        if ($id < 1 || !self::ready('wh_transfer_lines')) {
            return [];
        }
        return db()->fetchAll(
            'SELECT l.*, a.article_number, a.name, a.unit
             FROM wh_transfer_lines l
             JOIN articles a ON a.id = l.article_id
             WHERE l.transfer_id = ?',
            [$id]
        );
    }

    /** @return array{success:bool,message:string} */
    public static function postTransfer(int $id, int $user): array
    {
        $t = self::getTransfer($id);
        if (!$t || ($t['status'] ?? '') !== 'draft') {
            return ['success' => false, 'message' => 'Nur Entwürfe können gebucht werden.'];
        }
        if (!self::ready('wh_stock') || !self::ready('wh_transfer_lines')) {
            return ['success' => false, 'message' => 'Lager-Tabellen sind noch nicht installiert.'];
        }
        db()->beginTransaction();
        try {
            foreach (self::getTransferLines($id) as $l) {
                self::adjustStock((int) $t['from_warehouse_id'], (int) $l['article_id'], -(float) $l['quantity']);
                self::adjustStock((int) $t['to_warehouse_id'], (int) $l['article_id'], (float) $l['quantity']);
            }
            db()->update(
                'wh_transfers',
                [
                    'status' => 'posted',
                    'posted_by' => $user ?: null,
                    'posted_at' => date('Y-m-d H:i:s'),
                ],
                'id = ?',
                [$id]
            );
            db()->commit();
            return ['success' => true, 'message' => 'Umlagerung gebucht.'];
        } catch (Throwable $e) {
            if (db()->inTransaction()) {
                db()->rollback();
            }
            return ['success' => false, 'message' => 'Buchung fehlgeschlagen.'];
        }
    }

    public static function statusLabel(string $status): string
    {
        return [
            'draft' => 'Entwurf',
            'posted' => 'Gebucht',
            'cancelled' => 'Storniert',
        ][$status] ?? $status;
    }

    private static function isTrialLimited(): bool
    {
        if (!self::ready('wh_locations')) {
            return false;
        }
        $s = class_exists('License') ? License::getModuleTrialStatus('mehrlager') : [];
        return ($s['state'] ?? '') === 'active'
            && (int) (db()->fetchOne('SELECT COUNT(*) c FROM wh_locations')['c'] ?? 0) >= 3;
    }
}
