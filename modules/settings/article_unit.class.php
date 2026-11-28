<?php
/**
 * Artikeleinheiten (Stammdaten)
 */

class ArticleUnit {
    public static function ensureTable(): void {
        if (!function_exists('db')) {
            return;
        }
        if (!db()->tableExists('article_units')) {
            db()->getConnection()->exec("CREATE TABLE IF NOT EXISTS article_units (
                id INT AUTO_INCREMENT PRIMARY KEY,
                code VARCHAR(20) NOT NULL,
                name VARCHAR(100) NOT NULL,
                is_default TINYINT(1) NOT NULL DEFAULT 0,
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                sort_order INT NOT NULL DEFAULT 0,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uk_article_units_code (code)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            self::seedDefaults();
        }
    }

    public static function seedDefaults(): void {
        $defaults = [
            ['code' => 'Stk', 'name' => 'Stück', 'is_default' => 1, 'sort_order' => 10],
            ['code' => 'm', 'name' => 'Meter', 'is_default' => 0, 'sort_order' => 20],
            ['code' => 'm²', 'name' => 'Quadratmeter', 'is_default' => 0, 'sort_order' => 30],
            ['code' => 'lfm', 'name' => 'Laufender Meter', 'is_default' => 0, 'sort_order' => 40],
            ['code' => 'kg', 'name' => 'Kilogramm', 'is_default' => 0, 'sort_order' => 50],
            ['code' => 'h', 'name' => 'Stunde', 'is_default' => 0, 'sort_order' => 60],
            ['code' => 'Pauschal', 'name' => 'Pauschal', 'is_default' => 0, 'sort_order' => 70],
        ];
        foreach ($defaults as $row) {
            $exists = db()->fetchOne('SELECT id FROM article_units WHERE code = ?', [$row['code']]);
            if (!$exists) {
                db()->insert('article_units', array_merge($row, ['is_active' => 1]));
            }
        }
    }

    public static function getAll(): array {
        self::ensureTable();
        return db()->fetchAll('SELECT * FROM article_units ORDER BY sort_order ASC, name ASC, id ASC');
    }

    public static function getActiveForDropdown(): array {
        self::ensureTable();
        return db()->fetchAll(
            'SELECT id, code, name, is_default FROM article_units WHERE is_active = 1 ORDER BY sort_order ASC, name ASC, id ASC'
        );
    }

    /**
     * Standard-Einheiten für Dropdown in der Belegerfassung (mehrere möglich).
     */
    public static function getDefaultsForDropdown(): array {
        self::ensureTable();
        $rows = db()->fetchAll(
            'SELECT id, code, name, is_default FROM article_units WHERE is_active = 1 AND is_default = 1 ORDER BY sort_order ASC, name ASC, id ASC'
        );
        if (!empty($rows)) {
            return $rows;
        }
        return db()->fetchAll(
            'SELECT id, code, name, is_default FROM article_units WHERE is_active = 1 ORDER BY sort_order ASC, name ASC, id ASC LIMIT 20'
        );
    }

    public static function getDefaultCode(): string {
        self::ensureTable();
        $row = db()->fetchOne('SELECT code FROM article_units WHERE is_default = 1 AND is_active = 1 ORDER BY id ASC LIMIT 1');
        if ($row && !empty($row['code'])) {
            return (string)$row['code'];
        }
        $fallback = db()->fetchOne('SELECT code FROM article_units WHERE is_active = 1 ORDER BY sort_order ASC, id ASC LIMIT 1');
        return (string)($fallback['code'] ?? 'Stk');
    }

    public static function search(string $query, int $limit = 15): array {
        self::ensureTable();
        $query = trim($query);
        if ($query === '') {
            return self::getActiveForDropdown();
        }
        $like = '%' . $query . '%';
        return db()->fetchAll(
            'SELECT id, code, name, is_default
             FROM article_units
             WHERE is_active = 1 AND (code LIKE ? OR name LIKE ?)
             ORDER BY sort_order ASC, name ASC
             LIMIT ?',
            [$like, $like, max(1, min(50, $limit))]
        );
    }

    public static function findByCode(string $code): ?array {
        self::ensureTable();
        $code = trim($code);
        if ($code === '') {
            return null;
        }
        $row = db()->fetchOne('SELECT * FROM article_units WHERE code = ? LIMIT 1', [$code]);
        return $row ?: null;
    }

    public static function save(array $data, ?int $id = null): array {
        self::ensureTable();
        $code = trim((string)($data['code'] ?? ''));
        $name = trim((string)($data['name'] ?? ''));
        if ($code === '' || $name === '') {
            return ['success' => false, 'message' => 'Kürzel und Bezeichnung sind Pflicht.'];
        }
        if (mb_strlen($code) > 20) {
            return ['success' => false, 'message' => 'Kürzel darf maximal 20 Zeichen haben.'];
        }

        $payload = [
            'code' => $code,
            'name' => $name,
            'is_default' => !empty($data['is_default']) ? 1 : 0,
            'is_active' => !empty($data['is_active']) ? 1 : 0,
            'sort_order' => (int)($data['sort_order'] ?? 0),
        ];

        if ($id) {
            $dup = db()->fetchOne('SELECT id FROM article_units WHERE code = ? AND id != ?', [$code, $id]);
            if ($dup) {
                return ['success' => false, 'message' => 'Kürzel ist bereits vergeben.'];
            }
            db()->update('article_units', $payload, 'id = ?', [$id]);
        } else {
            $dup = db()->fetchOne('SELECT id FROM article_units WHERE code = ?', [$code]);
            if ($dup) {
                return ['success' => false, 'message' => 'Kürzel ist bereits vergeben.'];
            }
            $id = (int)db()->insert('article_units', $payload);
        }

        return ['success' => true, 'id' => $id];
    }

    public static function createQuick(string $code, string $name = ''): array {
        $code = trim($code);
        if ($code === '') {
            return ['success' => false, 'message' => 'Bitte ein Kürzel eingeben.'];
        }
        $existing = self::findByCode($code);
        if ($existing) {
            return ['success' => true, 'id' => (int)$existing['id'], 'unit' => $existing, 'created' => false];
        }
        $result = self::save([
            'code' => $code,
            'name' => $name !== '' ? $name : $code,
            'is_active' => 1,
            'is_default' => 0,
            'sort_order' => 999,
        ]);
        if (!empty($result['success'])) {
            $result['unit'] = self::findByCode($code);
            $result['created'] = true;
        }
        return $result;
    }

    public static function delete(int $id): bool {
        self::ensureTable();
        $row = db()->fetchOne('SELECT id FROM article_units WHERE id = ?', [$id]);
        if (!$row) {
            return false;
        }
        db()->delete('article_units', 'id = ?', [$id]);
        return true;
    }
}
