<?php
declare(strict_types=1);

class ChargenService
{
    private static function ready(): bool
    {
        try {
            return db()->tableExists('batch_records') && db()->tableExists('batch_movements');
        } catch (Throwable $e) {
            error_log('ChargenService::ready: ' . $e->getMessage());
            return false;
        }
    }

    private static function clip(string $value, int $max): string
    {
        if (function_exists('mb_substr')) {
            return mb_substr($value, 0, $max);
        }
        return substr($value, 0, $max);
    }

    /** @return list<array<string,mixed>> */
    public static function listBatches(array $f = []): array
    {
        if (!self::ready()) {
            return [];
        }
        try {
            $sql = 'SELECT b.*, a.article_number, a.name AS article_name
                    FROM batch_records b
                    LEFT JOIN articles a ON a.id = b.article_id
                    WHERE 1';
            $p = [];
            if (!empty($f['article_id'])) {
                $sql .= ' AND b.article_id = ?';
                $p[] = (int) $f['article_id'];
            }
            if (!empty($f['search'])) {
                $sql .= ' AND (b.batch_number LIKE ? OR b.serial_number LIKE ? OR a.name LIKE ?)';
                $q = '%' . $f['search'] . '%';
                array_push($p, $q, $q, $q);
            }
            $sql .= ' ORDER BY b.expires_at IS NULL, b.expires_at, b.id DESC LIMIT 300';
            return db()->fetchAll($sql, $p);
        } catch (Throwable $e) {
            error_log('ChargenService::listBatches: ' . $e->getMessage());
            return [];
        }
    }

    /** @return array{success:bool,message:string,id?:int} */
    public static function createBatch(array $d, int $userId): array
    {
        if (!self::ready()) {
            return ['success' => false, 'message' => 'Chargen-Schema ist noch nicht verfügbar (DB-Update 2.81.0).'];
        }
        $article = (int) ($d['article_id'] ?? 0);
        $number = trim((string) ($d['batch_number'] ?? ''));
        if ($article < 1 || $number === '') {
            return ['success' => false, 'message' => 'Artikel und Chargennummer sind erforderlich.'];
        }
        if (self::isTrialLimited()) {
            return ['success' => false, 'message' => 'Testlimit von 50 Chargen erreicht.'];
        }
        try {
            $received = trim((string) ($d['received_at'] ?? ''));
            $expires = trim((string) ($d['expires_at'] ?? ''));
            $id = db()->insert('batch_records', [
                'article_id' => $article,
                'batch_number' => self::clip($number, 100),
                'serial_number' => trim((string) ($d['serial_number'] ?? '')) ?: null,
                'qty' => max(0.0, (float) ($d['qty'] ?? 0)),
                'received_at' => $received !== '' ? $received : null,
                'expires_at' => $expires !== '' ? $expires : null,
                'warehouse_hint' => trim((string) ($d['warehouse_hint'] ?? '')) ?: null,
                'notes' => trim((string) ($d['notes'] ?? '')) ?: null,
                'created_by' => $userId > 0 ? $userId : null,
                'created_at' => date('Y-m-d H:i:s'),
            ]);
            return ['success' => true, 'id' => (int) $id, 'message' => 'Charge angelegt.'];
        } catch (Throwable $e) {
            error_log('ChargenService::createBatch: ' . $e->getMessage());
            return ['success' => false, 'message' => 'Charge konnte nicht angelegt werden.'];
        }
    }

    /** @return array<string,mixed>|null */
    public static function getBatch(int $id): ?array
    {
        if (!self::ready() || $id < 1) {
            return null;
        }
        try {
            $b = db()->fetchOne(
                'SELECT b.*, a.article_number, a.name AS article_name
                 FROM batch_records b
                 LEFT JOIN articles a ON a.id = b.article_id
                 WHERE b.id = ?',
                [$id]
            );
            if (!$b) {
                return null;
            }
            $b['movements'] = db()->fetchAll(
                'SELECT m.*, u.username
                 FROM batch_movements m
                 LEFT JOIN users u ON u.id = m.created_by
                 WHERE m.batch_id = ?
                 ORDER BY m.id DESC',
                [$id]
            );
            return $b;
        } catch (Throwable $e) {
            error_log('ChargenService::getBatch: ' . $e->getMessage());
            return null;
        }
    }

    /** @return array{success:bool,message:string} */
    public static function addMovement(int $id, array $d, int $u): array
    {
        if (!self::getBatch($id)) {
            return ['success' => false, 'message' => 'Charge nicht gefunden.'];
        }
        $type = in_array($d['movement_type'] ?? '', ['we', 'inventur', 'adjust', 'out'], true)
            ? (string) $d['movement_type']
            : 'adjust';
        $q = (float) ($d['qty'] ?? 0);
        if ($q <= 0) {
            return ['success' => false, 'message' => 'Menge muss größer als 0 sein.'];
        }
        try {
            db()->insert('batch_movements', [
                'batch_id' => $id,
                'movement_type' => $type,
                'qty' => $q,
                'ref_type' => trim((string) ($d['ref_type'] ?? '')) ?: null,
                'ref_id' => ((int) ($d['ref_id'] ?? 0)) ?: null,
                'note' => trim((string) ($d['note'] ?? '')) ?: null,
                'created_by' => $u > 0 ? $u : null,
                'created_at' => date('Y-m-d H:i:s'),
            ]);
            return ['success' => true, 'message' => 'Bewegung gespeichert.'];
        } catch (Throwable $e) {
            error_log('ChargenService::addMovement: ' . $e->getMessage());
            return ['success' => false, 'message' => 'Bewegung konnte nicht gespeichert werden.'];
        }
    }

    /** @return list<array<string,mixed>> */
    public static function listArticleSettings(): array
    {
        try {
            if (!db()->tableExists('batch_article_settings')) {
                return db()->fetchAll(
                    'SELECT id, article_number, name, 0 AS track_batch, 0 AS track_serial
                     FROM articles ORDER BY name LIMIT 500'
                );
            }
            return db()->fetchAll(
                'SELECT a.id, a.article_number, a.name,
                        COALESCE(s.track_batch, 0) AS track_batch,
                        COALESCE(s.track_serial, 0) AS track_serial
                 FROM articles a
                 LEFT JOIN batch_article_settings s ON s.article_id = a.id
                 ORDER BY a.name LIMIT 500'
            );
        } catch (Throwable $e) {
            error_log('ChargenService::listArticleSettings: ' . $e->getMessage());
            return [];
        }
    }

    /** @return array{success:bool,message:string} */
    public static function saveArticleSetting(int $a, bool $b, bool $s): array
    {
        if ($a < 1) {
            return ['success' => false, 'message' => 'Ungültiger Artikel.'];
        }
        try {
            if (!db()->tableExists('batch_article_settings')) {
                return ['success' => false, 'message' => 'Artikelregeln-Schema ist noch nicht verfügbar.'];
            }
            $e = db()->fetchOne('SELECT article_id FROM batch_article_settings WHERE article_id = ?', [$a]);
            $d = ['track_batch' => $b ? 1 : 0, 'track_serial' => $s ? 1 : 0];
            if ($e) {
                db()->update('batch_article_settings', $d, 'article_id = ?', [$a]);
            } else {
                db()->insert('batch_article_settings', ['article_id' => $a] + $d);
            }
            return ['success' => true, 'message' => 'Artikelregel gespeichert.'];
        } catch (Throwable $e) {
            error_log('ChargenService::saveArticleSetting: ' . $e->getMessage());
            return ['success' => false, 'message' => 'Artikelregel konnte nicht gespeichert werden.'];
        }
    }

    public static function isTrialLimited(): bool
    {
        try {
            if (!class_exists('License') || License::isModuleLicensed('chargen') || !License::isModuleTrialActive('chargen')) {
                return false;
            }
            if (!db()->tableExists('batch_records')) {
                return false;
            }
            return (int) (db()->fetchOne('SELECT COUNT(*) AS c FROM batch_records')['c'] ?? 0) >= 50;
        } catch (Throwable $e) {
            error_log('ChargenService::isTrialLimited: ' . $e->getMessage());
            return false;
        }
    }
}
