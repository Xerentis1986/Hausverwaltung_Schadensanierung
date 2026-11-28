<?php
/**
 * ERP-Assistent – Lernspeicher (strukturierte Fakten, DSGVO-freundlich)
 */
declare(strict_types=1);

require_once __DIR__ . '/../../db/database.php';

class AssistantMemory
{
    public const TYPE_ARTICLE_MAPPING = 'article_mapping';
    public const TYPE_PACKAGE_PATTERN = 'package_pattern';
    public const TYPE_CUSTOMER_PREF = 'customer_pref';
    public const TYPE_CORRECTION = 'correction';

    public static function tableReady(): bool
    {
        return function_exists('db') && db()->tableExists('assistant_memory');
    }

    public static function normalizeKey(string $key): string
    {
        $key = mb_strtolower(trim($key), 'UTF-8');
        $key = preg_replace('/\s+/u', ' ', $key) ?? $key;
        $key = preg_replace('/[„“"\'\`]/u', '', $key) ?? $key;
        return mb_substr($key, 0, 240);
    }

    /**
     * @param array<string,mixed> $payload
     */
    public static function remember(
        string $type,
        string $key,
        array $payload,
        string $scope = 'company',
        ?int $userId = null,
        ?string $label = null
    ): ?int {
        if (!self::tableReady()) {
            return null;
        }
        $keyNorm = self::normalizeKey($key);
        if ($keyNorm === '' || $type === '') {
            return null;
        }
        $scope = $scope === 'user' ? 'user' : 'company';
        if ($scope === 'user' && ($userId === null || $userId <= 0)) {
            $userId = (int) ($_SESSION['user_id'] ?? 0) ?: null;
        }
        if ($scope === 'company') {
            $userId = null;
        }

        $existing = self::findExact($type, $keyNorm, $scope, $userId);
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE);
        if ($json === false) {
            return null;
        }

        $now = date('Y-m-d H:i:s');
        if ($existing) {
            db()->update('assistant_memory', [
                'payload_json' => $json,
                'key_label' => $label !== null ? mb_substr($label, 0, 255) : ($existing['key_label'] ?? null),
                'hit_count' => (int) ($existing['hit_count'] ?? 1) + 1,
                'last_used_at' => $now,
                'updated_at' => $now,
            ], 'id = ?', [(int) $existing['id']]);
            return (int) $existing['id'];
        }

        return (int) db()->insert('assistant_memory', [
            'scope' => $scope,
            'user_id' => $userId,
            'memory_type' => mb_substr($type, 0, 40),
            'key_norm' => $keyNorm,
            'key_label' => $label !== null ? mb_substr($label, 0, 255) : mb_substr($key, 0, 255),
            'payload_json' => $json,
            'hit_count' => 1,
            'last_used_at' => $now,
            'created_by' => (int) ($_SESSION['user_id'] ?? 0) ?: null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    /**
     * Artikel-Mapping speichern („Salzanlage“ → Artikel-ID).
     */
    public static function rememberArticleMapping(string $phrase, int $articleId, ?string $articleLabel = null): ?int
    {
        if ($articleId <= 0 || trim($phrase) === '') {
            return null;
        }
        return self::remember(
            self::TYPE_ARTICLE_MAPPING,
            $phrase,
            ['article_id' => $articleId, 'label' => $articleLabel],
            'company',
            null,
            $articleLabel ?? $phrase
        );
    }

    /**
     * Pool-/Paket-Muster speichern.
     *
     * @param list<array{article_id:int,quantity?:float}> $items
     * @param list<string> $features
     */
    public static function rememberPackagePattern(
        string $patternLabel,
        array $items,
        ?string $dimensions = null,
        array $features = [],
        ?int $customerId = null
    ): ?int {
        $cleanItems = [];
        foreach ($items as $it) {
            $aid = (int) ($it['article_id'] ?? 0);
            if ($aid <= 0) {
                continue;
            }
            $cleanItems[] = [
                'article_id' => $aid,
                'quantity' => isset($it['quantity']) ? (float) $it['quantity'] : 1.0,
            ];
        }
        if ($cleanItems === []) {
            return null;
        }
        $featNorm = array_values(array_filter(array_map(static function ($f) {
            return self::normalizeKey((string) $f);
        }, $features)));
        sort($featNorm);
        $key = 'pkg|' . self::normalizeKey((string) $dimensions) . '|' . implode(',', $featNorm);
        if ($key === 'pkg||') {
            $key = 'pkg|' . self::normalizeKey($patternLabel);
        }

        return self::remember(
            self::TYPE_PACKAGE_PATTERN,
            $key,
            [
                'label' => $patternLabel,
                'dimensions' => $dimensions,
                'features' => $features,
                'customer_id' => $customerId,
                'items' => $cleanItems,
            ],
            'company',
            null,
            $patternLabel
        );
    }

    public static function rememberCustomerPref(int $customerId, string $note): ?int
    {
        if ($customerId <= 0 || trim($note) === '') {
            return null;
        }
        $note = mb_substr(trim($note), 0, 500);
        return self::remember(
            self::TYPE_CUSTOMER_PREF,
            'customer:' . $customerId,
            ['customer_id' => $customerId, 'note' => $note],
            'company',
            null,
            'Kunde #' . $customerId
        );
    }

    public static function rememberCorrection(string $phrase, int $articleId, ?string $label = null): ?int
    {
        $id = self::rememberArticleMapping($phrase, $articleId, $label);
        self::remember(
            self::TYPE_CORRECTION,
            $phrase,
            ['article_id' => $articleId, 'label' => $label, 'source' => 'user_correction'],
            'company',
            null,
            $label ?? $phrase
        );
        return $id;
    }

    /**
     * @return array{article_id:int,label:?string,from_memory:bool}|null
     */
    public static function lookupArticleMapping(string $phrase): ?array
    {
        if (!self::tableReady()) {
            return null;
        }
        $key = self::normalizeKey($phrase);
        if ($key === '') {
            return null;
        }
        $row = self::findExact(self::TYPE_ARTICLE_MAPPING, $key, 'company', null);
        if (!$row) {
            $row = self::findExact(self::TYPE_CORRECTION, $key, 'company', null);
        }
        if (!$row) {
            // Teiltreffer
            $row = db()->fetchOne(
                "SELECT * FROM assistant_memory
                 WHERE memory_type IN (?, ?) AND scope = 'company'
                   AND (key_norm = ? OR ? LIKE CONCAT('%', key_norm, '%') OR key_norm LIKE ?)
                 ORDER BY hit_count DESC, last_used_at DESC
                 LIMIT 1",
                [self::TYPE_ARTICLE_MAPPING, self::TYPE_CORRECTION, $key, $key, '%' . $key . '%']
            );
        }
        if (!$row) {
            return null;
        }
        $payload = self::decodePayload($row);
        $aid = (int) ($payload['article_id'] ?? 0);
        if ($aid <= 0) {
            return null;
        }
        self::touch((int) $row['id']);
        return [
            'article_id' => $aid,
            'label' => isset($payload['label']) ? (string) $payload['label'] : ($row['key_label'] ?? null),
            'from_memory' => true,
            'memory_id' => (int) $row['id'],
            'key_label' => (string) ($row['key_label'] ?? $phrase),
        ];
    }

    /**
     * Ähnliche Paket-Muster finden.
     *
     * @param list<string> $features
     * @return list<array<string,mixed>>
     */
    public static function lookupPackagePatterns(?string $dimensions, array $features = [], int $limit = 5): array
    {
        if (!self::tableReady()) {
            return [];
        }
        $rows = db()->fetchAll(
            "SELECT * FROM assistant_memory
             WHERE memory_type = ? AND scope = 'company'
             ORDER BY hit_count DESC, last_used_at DESC
             LIMIT 40",
            [self::TYPE_PACKAGE_PATTERN]
        );
        $featNorm = array_values(array_filter(array_map(static function ($f) {
            return self::normalizeKey((string) $f);
        }, $features)));
        $dimNorm = self::normalizeKey((string) $dimensions);
        $scored = [];
        foreach ($rows as $row) {
            $payload = self::decodePayload($row);
            $score = 0;
            $pDim = self::normalizeKey((string) ($payload['dimensions'] ?? ''));
            if ($dimNorm !== '' && $pDim !== '' && ($dimNorm === $pDim || str_contains($dimNorm, $pDim) || str_contains($pDim, $dimNorm))) {
                $score += 3;
            }
            $pFeat = is_array($payload['features'] ?? null) ? $payload['features'] : [];
            $pFeatNorm = array_map(static fn($f) => self::normalizeKey((string) $f), $pFeat);
            foreach ($featNorm as $f) {
                if (in_array($f, $pFeatNorm, true)) {
                    $score += 2;
                }
            }
            if ($score <= 0 && $featNorm === [] && $dimNorm === '') {
                continue;
            }
            if ($score > 0) {
                $scored[] = [
                    'score' => $score,
                    'memory_id' => (int) $row['id'],
                    'label' => (string) ($row['key_label'] ?? $payload['label'] ?? 'Paket'),
                    'payload' => $payload,
                    'from_memory' => true,
                ];
            }
        }
        usort($scored, static fn($a, $b) => $b['score'] <=> $a['score']);
        $out = array_slice($scored, 0, max(1, min(20, $limit)));
        foreach ($out as $item) {
            self::touch((int) $item['memory_id']);
        }
        return $out;
    }

    /**
     * @return list<array<string,mixed>>
     */
    public static function listAll(int $limit = 100, ?string $type = null): array
    {
        if (!self::tableReady()) {
            return [];
        }
        $sql = 'SELECT * FROM assistant_memory WHERE 1=1';
        $params = [];
        if ($type !== null && $type !== '') {
            $sql .= ' AND memory_type = ?';
            $params[] = $type;
        }
        $sql .= ' ORDER BY updated_at DESC LIMIT ' . max(1, min(500, $limit));
        $rows = db()->fetchAll($sql, $params);
        foreach ($rows as &$row) {
            $row['payload'] = self::decodePayload($row);
        }
        unset($row);
        return $rows;
    }

    public static function delete(int $id): bool
    {
        if (!self::tableReady() || $id <= 0) {
            return false;
        }
        db()->delete('assistant_memory', 'id = ?', [$id]);
        return true;
    }

    public static function clearAll(): int
    {
        if (!self::tableReady()) {
            return 0;
        }
        $cnt = (int) (db()->fetchOne('SELECT COUNT(*) AS c FROM assistant_memory')['c'] ?? 0);
        db()->query('DELETE FROM assistant_memory');
        return $cnt;
    }

    /**
     * Nach bestätigtem Angebot lernen.
     *
     * @param list<array<string,mixed>> $resolvedItems items mit article_id + optional source_query
     * @param array<string,mixed> $meta
     */
    public static function learnFromConfirmedOffer(array $resolvedItems, array $meta = []): void
    {
        $pkgItems = [];
        foreach ($resolvedItems as $it) {
            $aid = (int) ($it['article_id'] ?? 0);
            $q = trim((string) ($it['source_query'] ?? ''));
            if ($aid > 0 && $q !== '') {
                self::rememberArticleMapping($q, $aid, (string) ($it['description'] ?? $q));
            }
            if ($aid > 0) {
                $pkgItems[] = [
                    'article_id' => $aid,
                    'quantity' => (float) ($it['quantity'] ?? 1),
                ];
            }
        }
        $features = is_array($meta['features'] ?? null) ? $meta['features'] : [];
        $dimensions = isset($meta['dimensions']) ? (string) $meta['dimensions'] : null;
        $label = trim((string) ($meta['title'] ?? 'Angebotspaket'));
        if ($pkgItems !== [] && ($features !== [] || ($dimensions !== null && $dimensions !== ''))) {
            self::rememberPackagePattern(
                $label,
                $pkgItems,
                $dimensions,
                $features,
                !empty($meta['customer_id']) ? (int) $meta['customer_id'] : null
            );
        }
        if (!empty($meta['customer_id']) && !empty($meta['customer_note'])) {
            self::rememberCustomerPref((int) $meta['customer_id'], (string) $meta['customer_note']);
        }
    }

    /**
     * @return array<string,mixed>|null
     */
    private static function findExact(string $type, string $keyNorm, string $scope, ?int $userId): ?array
    {
        if ($scope === 'user' && $userId) {
            $row = db()->fetchOne(
                'SELECT * FROM assistant_memory WHERE memory_type = ? AND key_norm = ? AND scope = ? AND user_id = ? LIMIT 1',
                [$type, $keyNorm, $scope, $userId]
            );
            return $row ?: null;
        }
        $row = db()->fetchOne(
            "SELECT * FROM assistant_memory WHERE memory_type = ? AND key_norm = ? AND scope = 'company' LIMIT 1",
            [$type, $keyNorm]
        );
        return $row ?: null;
    }

    /** @param array<string,mixed> $row */
    private static function decodePayload(array $row): array
    {
        $decoded = json_decode((string) ($row['payload_json'] ?? '{}'), true);
        return is_array($decoded) ? $decoded : [];
    }

    private static function touch(int $id): void
    {
        if ($id <= 0) {
            return;
        }
        try {
            db()->query(
                'UPDATE assistant_memory SET hit_count = hit_count + 1, last_used_at = ?, updated_at = ? WHERE id = ?',
                [date('Y-m-d H:i:s'), date('Y-m-d H:i:s'), $id]
            );
        } catch (Throwable $e) {
            // ignore
        }
    }

    /**
     * Merkmale/Dimensionen grob aus Freitext extrahieren (für Memory-Lookup).
     *
     * @return array{dimensions:?string,features:list<string>}
     */
    public static function extractPatternHints(string $text): array
    {
        $features = [];
        $dimensions = null;
        if (preg_match('/(\d+(?:[.,]\d+)?)\s*[x×]\s*(\d+(?:[.,]\d+)?)\s*[x×]\s*(\d+(?:[.,]\d+)?)/ui', $text, $m)) {
            $dimensions = str_replace(',', '.', $m[1]) . 'x' . str_replace(',', '.', $m[2]) . 'x' . str_replace(',', '.', $m[3]);
        }
        $keywords = [
            '3d-folie', '3d folie', 'sandfolie', 'sand folie', 'folie', 'salzanlage', 'salzfilter',
            'salzfilteranlage', 'salzwasser', 'wärmepumpe', 'waermepumpe',
            'filteranlage', 'filter', 'filtersand', 'quarzsand', 'led', 'abdeckung', 'skimmer',
            'gegenstrom', 'pool', 'becken', 'schwimmbecken',
        ];
        $lower = mb_strtolower($text, 'UTF-8');
        foreach ($keywords as $kw) {
            if (str_contains($lower, $kw)) {
                $features[] = $kw;
            }
        }
        return ['dimensions' => $dimensions, 'features' => array_values(array_unique($features))];
    }
}
