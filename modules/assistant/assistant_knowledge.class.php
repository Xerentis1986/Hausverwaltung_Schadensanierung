<?php
/**
 * ERP-Knowledge-Index – lernt aus historischen Belegen (Angebote, Aufträge, Rechnungen …)
 */
declare(strict_types=1);

require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/assistant_memory.class.php';
// ERP-Handbuch optional (Cron/Chat) – lazy via class_exists in rebuild

class AssistantKnowledge
{
    private const BATCH_DOCS = 80;
    private const MAX_DOCS_PER_RUN = 400;
    private const MAX_PAIRS_PER_DOC = 40;
    private const INDEX_COOLDOWN_SEC = 1800;

    public static function tablesReady(): bool
    {
        return function_exists('db')
            && db()->tableExists('assistant_knowledge_meta')
            && db()->tableExists('assistant_knowledge_pairs')
            && db()->tableExists('assistant_knowledge_patterns');
    }

    /**
     * @return array{ran:bool,message:string,stats?:array<string,int>}
     */
    public static function maybeIndex(bool $force = false): array
    {
        if (!self::tablesReady()) {
            return ['ran' => false, 'message' => 'Knowledge-Tabellen fehlen (DB-Update).'];
        }
        if (!$force) {
            $last = self::getMeta('last_index_at');
            if ($last !== '' && (time() - strtotime($last)) < self::INDEX_COOLDOWN_SEC) {
                return ['ran' => false, 'message' => 'Index kürzlich aktualisiert.', 'stats' => self::getStats()];
            }
        }
        return self::rebuildIndex($force);
    }

    /**
     * @return array{ran:bool,message:string,stats:array<string,int>}
     */
    public static function rebuildIndex(bool $full = false): array
    {
        if (!self::tablesReady()) {
            return ['ran' => false, 'message' => 'Knowledge-Tabellen fehlen.', 'stats' => []];
        }

        $stats = [
            'documents' => 0,
            'pairs_upserted' => 0,
            'patterns_upserted' => 0,
            'customer_links' => 0,
        ];

        if ($full) {
            db()->query('DELETE FROM assistant_knowledge_pairs');
            db()->query('DELETE FROM assistant_knowledge_patterns');
            self::setMeta('last_doc_id_offers', '0');
            self::setMeta('last_doc_id_orders', '0');
            self::setMeta('last_doc_id_invoices', '0');
        }

        $stats = self::indexDocumentType('offer', 'offers', 'offer_items', 'offer_id', 'last_doc_id_offers', $stats);
        $stats = self::indexDocumentType('order', 'orders', 'order_items', 'order_id', 'last_doc_id_orders', $stats);
        $stats = self::indexDocumentType('invoice', 'invoices', 'invoice_items', 'invoice_id', 'last_doc_id_invoices', $stats);

        // ERP-Handbuch parallel miterzeugen (Module/Flows/Tools)
        $erpChunks = 0;
        try {
            $hbPath = __DIR__ . '/assistant_erp_handbook.class.php';
            if (is_file($hbPath)) {
                require_once $hbPath;
                if (class_exists('AssistantErpHandbook')) {
                    $hb = AssistantErpHandbook::rebuild();
                    $erpChunks = (int) ($hb['stats']['chunks'] ?? 0);
                    $stats['erp_chunks'] = $erpChunks;
                }
            }
        } catch (Throwable $e) {
            error_log('Assistant ERP handbook in rebuildIndex: ' . $e->getMessage());
        }

        self::setMeta('last_index_at', date('Y-m-d H:i:s'));
        self::setMeta('last_stats_json', json_encode($stats, JSON_UNESCAPED_UNICODE) ?: '{}');

        return [
            'ran' => true,
            'message' => sprintf(
                'Wissen aktualisiert: %d Belege, %d Artikel-Paare, %d Muster%s.',
                $stats['documents'],
                $stats['pairs_upserted'],
                $stats['patterns_upserted'],
                $erpChunks > 0 ? (', ' . $erpChunks . ' ERP-Chunks') : ''
            ),
            'stats' => $stats,
        ];
    }

    /**
     * Vorschläge aus historischem Wissen.
     *
     * @param list<string> $keywords
     * @return array{items:list<array<string,mixed>>,evidence:string,score:int,source_count:int}
     */
    public static function suggestFromHistory(string $text, array $keywords = [], int $limit = 12): array
    {
        if (!self::tablesReady()) {
            return ['items' => [], 'evidence' => '', 'score' => 0, 'source_count' => 0];
        }

        $hints = AssistantMemory::extractPatternHints($text);
        $features = array_values(array_unique(array_merge($hints['features'], $keywords)));
        $dimensions = $hints['dimensions'];

        // 1) Pattern-Match
        $patternHits = self::matchPatterns($features, $dimensions, 8);
        $articleScores = [];
        $sourceCount = 0;
        $bestPatternDocs = 0;

        foreach ($patternHits as $hit) {
            $sourceCount += (int) ($hit['support_count'] ?? 0);
            $bestPatternDocs = max($bestPatternDocs, (int) ($hit['support_count'] ?? 0));
            $payload = is_array($hit['payload'] ?? null) ? $hit['payload'] : [];
            $arts = is_array($payload['article_ids'] ?? null) ? $payload['article_ids'] : [];
            foreach ($arts as $aid) {
                $aid = (int) $aid;
                if ($aid <= 0) {
                    continue;
                }
                $articleScores[$aid] = ($articleScores[$aid] ?? 0) + 5 + min(10, (int) ($hit['support_count'] ?? 1));
            }
        }

        // 2) Keyword → häufige Artikel über Patterns/Keys
        foreach ($features as $feat) {
            $rows = db()->fetchAll(
                "SELECT payload_json, support_count FROM assistant_knowledge_patterns
                 WHERE pattern_key LIKE ? OR label LIKE ?
                 ORDER BY support_count DESC LIMIT 10",
                ['%' . AssistantMemory::normalizeKey($feat) . '%', '%' . $feat . '%']
            );
            foreach ($rows as $row) {
                $payload = json_decode((string) ($row['payload_json'] ?? '{}'), true);
                if (!is_array($payload)) {
                    continue;
                }
                $sourceCount += (int) ($row['support_count'] ?? 0);
                foreach ((array) ($payload['article_ids'] ?? []) as $aid) {
                    $aid = (int) $aid;
                    if ($aid > 0) {
                        $articleScores[$aid] = ($articleScores[$aid] ?? 0) + 3 + min(5, (int) ($row['support_count'] ?? 1));
                    }
                }
            }
        }

        // 3) Co-Occurrence: wenn schon starke Artikel, Paare ergänzen
        arsort($articleScores);
        $topSeeds = array_slice(array_keys($articleScores), 0, 5);
        foreach ($topSeeds as $seedId) {
            $pairs = db()->fetchAll(
                "SELECT article_id_b AS other_id, co_count FROM assistant_knowledge_pairs
                 WHERE article_id_a = ?
                 UNION ALL
                 SELECT article_id_a AS other_id, co_count FROM assistant_knowledge_pairs
                 WHERE article_id_b = ?
                 ORDER BY co_count DESC LIMIT 8",
                [(int) $seedId, (int) $seedId]
            );
            foreach ($pairs as $p) {
                $oid = (int) ($p['other_id'] ?? 0);
                if ($oid > 0) {
                    $articleScores[$oid] = ($articleScores[$oid] ?? 0) + min(8, (int) ($p['co_count'] ?? 1));
                }
            }
        }

        arsort($articleScores);
        $ids = array_slice(array_keys($articleScores), 0, max(1, min(30, $limit)));
        $items = [];
        if ($ids !== []) {
            require_once __DIR__ . '/../articles/article.class.php';
            foreach ($ids as $id) {
                $a = Article::getById((int) $id);
                if (!$a || (isset($a['is_active']) && !(int) $a['is_active'])) {
                    continue;
                }
                $items[] = [
                    'article_id' => (int) $a['id'],
                    'article_number' => (string) ($a['article_number'] ?? ''),
                    'name' => (string) ($a['name'] ?? ''),
                    'unit' => (string) ($a['unit'] ?? 'Stk'),
                    'selling_price' => (float) ($a['selling_price'] ?? 0),
                    'score' => (int) ($articleScores[(int) $a['id']] ?? 0),
                    'from_knowledge' => true,
                ];
            }
        }

        $evidence = '';
        if ($bestPatternDocs > 0) {
            $evidence = 'Basierend auf ' . $bestPatternDocs . ' ähnlichen historischen Belegen';
        } elseif ($sourceCount > 0) {
            $evidence = 'Basierend auf historischem Belegwissen (Support ' . $sourceCount . ')';
        } elseif ($items !== []) {
            $evidence = 'Basierend auf Artikel-Häufigkeiten in vergangenen Vorgängen';
        }

        $topScore = $items[0]['score'] ?? 0;
        return [
            'items' => $items,
            'evidence' => $evidence,
            'score' => (int) $topScore,
            'source_count' => $sourceCount,
        ];
    }

    /**
     * @return array<string,int|string>
     */
    public static function getStats(): array
    {
        if (!self::tablesReady()) {
            return [];
        }
        $pairs = (int) (db()->fetchOne('SELECT COUNT(*) AS c FROM assistant_knowledge_pairs')['c'] ?? 0);
        $patterns = (int) (db()->fetchOne('SELECT COUNT(*) AS c FROM assistant_knowledge_patterns')['c'] ?? 0);
        $erpChunks = 0;
        if (db()->tableExists('assistant_erp_knowledge')) {
            $erpChunks = (int) (db()->fetchOne('SELECT COUNT(*) AS c FROM assistant_erp_knowledge')['c'] ?? 0);
        }
        return [
            'pairs' => $pairs,
            'patterns' => $patterns,
            'erp_chunks' => $erpChunks,
            'last_index_at' => self::getMeta('last_index_at'),
            'erp_handbook_at' => self::getMeta('erp_handbook_at'),
        ];
    }

    /**
     * @param array<string,int> $stats
     * @return array<string,int>
     */
    private static function indexDocumentType(
        string $docType,
        string $headerTable,
        string $itemsTable,
        string $fkCol,
        string $metaKey,
        array $stats
    ): array {
        if (!db()->tableExists($headerTable) || !db()->tableExists($itemsTable)) {
            return $stats;
        }

        $lastId = (int) self::getMeta($metaKey);
        $processed = 0;

        while ($processed < self::MAX_DOCS_PER_RUN) {
            $docs = db()->fetchAll(
                "SELECT id, customer_id, title, description FROM {$headerTable}
                 WHERE id > ?
                 ORDER BY id ASC
                 LIMIT " . self::BATCH_DOCS,
                [$lastId]
            );
            if ($docs === []) {
                break;
            }

            foreach ($docs as $doc) {
                $docId = (int) $doc['id'];
                $lastId = $docId;
                $articleIds = self::loadArticleIds($itemsTable, $fkCol, $docId);
                if (count($articleIds) < 1) {
                    $stats['documents']++;
                    $processed++;
                    continue;
                }

                self::upsertPairs($articleIds, $docType);
                $stats['pairs_upserted'] += min(self::MAX_PAIRS_PER_DOC, (int) (count($articleIds) * (count($articleIds) - 1) / 2));

                $text = trim((string) ($doc['title'] ?? '') . ' ' . (string) ($doc['description'] ?? ''));
                // Item-Beschreibungen für Keywords
                $descs = db()->fetchAll(
                    "SELECT description FROM {$itemsTable} WHERE {$fkCol} = ? LIMIT 30",
                    [$docId]
                );
                foreach ($descs as $d) {
                    $text .= ' ' . (string) ($d['description'] ?? '');
                }
                $hints = AssistantMemory::extractPatternHints($text);
                if ($hints['features'] !== [] || ($hints['dimensions'] ?? null)) {
                    self::upsertPattern($hints, $articleIds, $docType, (int) ($doc['customer_id'] ?? 0));
                    $stats['patterns_upserted']++;
                }

                // Kunde → häufige Artikel
                $cid = (int) ($doc['customer_id'] ?? 0);
                if ($cid > 0) {
                    self::upsertCustomerArticles($cid, $articleIds);
                    $stats['customer_links']++;
                }

                $stats['documents']++;
                $processed++;
                if ($processed >= self::MAX_DOCS_PER_RUN) {
                    break;
                }
            }
        }

        self::setMeta($metaKey, (string) $lastId);
        return $stats;
    }

    /**
     * @return list<int>
     */
    private static function loadArticleIds(string $itemsTable, string $fkCol, int $docId): array
    {
        if (!db()->columnExists($itemsTable, 'article_id')) {
            return [];
        }
        $rows = db()->fetchAll(
            "SELECT DISTINCT article_id FROM {$itemsTable}
             WHERE {$fkCol} = ? AND article_id IS NOT NULL AND article_id > 0
             LIMIT 40",
            [$docId]
        );
        $ids = [];
        foreach ($rows as $r) {
            $ids[] = (int) $r['article_id'];
        }
        return array_values(array_unique($ids));
    }

    /** @param list<int> $articleIds */
    private static function upsertPairs(array $articleIds, string $docType): void
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $articleIds))));
        sort($ids);
        $n = count($ids);
        if ($n < 2) {
            return;
        }
        $count = 0;
        for ($i = 0; $i < $n; $i++) {
            for ($j = $i + 1; $j < $n; $j++) {
                if ($count >= self::MAX_PAIRS_PER_DOC) {
                    return;
                }
                $a = $ids[$i];
                $b = $ids[$j];
                $existing = db()->fetchOne(
                    'SELECT id, co_count FROM assistant_knowledge_pairs WHERE article_id_a = ? AND article_id_b = ?',
                    [$a, $b]
                );
                if ($existing) {
                    db()->update('assistant_knowledge_pairs', [
                        'co_count' => (int) $existing['co_count'] + 1,
                        'last_doc_type' => $docType,
                        'updated_at' => date('Y-m-d H:i:s'),
                    ], 'id = ?', [(int) $existing['id']]);
                } else {
                    db()->insert('assistant_knowledge_pairs', [
                        'article_id_a' => $a,
                        'article_id_b' => $b,
                        'co_count' => 1,
                        'last_doc_type' => $docType,
                        'created_at' => date('Y-m-d H:i:s'),
                        'updated_at' => date('Y-m-d H:i:s'),
                    ]);
                }
                $count++;
            }
        }
    }

    /**
     * @param array{dimensions:?string,features:list<string>} $hints
     * @param list<int> $articleIds
     */
    private static function upsertPattern(array $hints, array $articleIds, string $docType, int $customerId): void
    {
        $feat = array_values(array_unique(array_map([AssistantMemory::class, 'normalizeKey'], $hints['features'])));
        sort($feat);
        $dim = AssistantMemory::normalizeKey((string) ($hints['dimensions'] ?? ''));
        if ($feat === [] && $dim === '') {
            return;
        }
        $key = 'hist|' . $dim . '|' . implode(',', $feat);
        $key = mb_substr($key, 0, 240);
        $label = trim(($dim !== '' ? $dim . ' ' : '') . implode(', ', array_slice($feat, 0, 6)));
        $payload = [
            'dimensions' => $hints['dimensions'],
            'features' => $hints['features'],
            'article_ids' => array_values(array_unique(array_map('intval', $articleIds))),
            'customer_id' => $customerId > 0 ? $customerId : null,
            'doc_type' => $docType,
        ];
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE);
        if ($json === false) {
            return;
        }
        $existing = db()->fetchOne(
            'SELECT id, support_count FROM assistant_knowledge_patterns WHERE pattern_key = ?',
            [$key]
        );
        if ($existing) {
            $oldPayload = json_decode((string) (db()->fetchOne(
                'SELECT payload_json FROM assistant_knowledge_patterns WHERE id = ?',
                [(int) $existing['id']]
            )['payload_json'] ?? '{}'), true);
            $mergedIds = array_values(array_unique(array_merge(
                is_array($oldPayload['article_ids'] ?? null) ? $oldPayload['article_ids'] : [],
                $payload['article_ids']
            )));
            $payload['article_ids'] = array_slice(array_map('intval', $mergedIds), 0, 40);
            $json = json_encode($payload, JSON_UNESCAPED_UNICODE) ?: $json;
            db()->update('assistant_knowledge_patterns', [
                'support_count' => (int) $existing['support_count'] + 1,
                'payload_json' => $json,
                'label' => mb_substr($label !== '' ? $label : 'Muster', 0, 255),
                'updated_at' => date('Y-m-d H:i:s'),
            ], 'id = ?', [(int) $existing['id']]);
        } else {
            db()->insert('assistant_knowledge_patterns', [
                'pattern_key' => $key,
                'label' => mb_substr($label !== '' ? $label : 'Muster', 0, 255),
                'support_count' => 1,
                'payload_json' => $json,
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
        }
    }

    /** @param list<int> $articleIds */
    private static function upsertCustomerArticles(int $customerId, array $articleIds): void
    {
        $key = 'customer_articles:' . $customerId;
        $existing = db()->fetchOne(
            'SELECT id, support_count, payload_json FROM assistant_knowledge_patterns WHERE pattern_key = ?',
            [$key]
        );
        $counts = [];
        if ($existing) {
            $payload = json_decode((string) ($existing['payload_json'] ?? '{}'), true);
            if (is_array($payload['counts'] ?? null)) {
                $counts = $payload['counts'];
            }
        }
        foreach ($articleIds as $aid) {
            $aid = (int) $aid;
            if ($aid <= 0) {
                continue;
            }
            $k = (string) $aid;
            $counts[$k] = (int) ($counts[$k] ?? 0) + 1;
        }
        arsort($counts);
        $counts = array_slice($counts, 0, 40, true);
        $payload = [
            'customer_id' => $customerId,
            'counts' => $counts,
            'article_ids' => array_map('intval', array_keys($counts)),
        ];
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE);
        if ($json === false) {
            return;
        }
        if ($existing) {
            db()->update('assistant_knowledge_patterns', [
                'support_count' => (int) $existing['support_count'] + 1,
                'payload_json' => $json,
                'updated_at' => date('Y-m-d H:i:s'),
            ], 'id = ?', [(int) $existing['id']]);
        } else {
            db()->insert('assistant_knowledge_patterns', [
                'pattern_key' => $key,
                'label' => 'Kunde #' . $customerId . ' häufige Artikel',
                'support_count' => 1,
                'payload_json' => $json,
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
        }
    }

    /**
     * @param list<string> $features
     * @return list<array<string,mixed>>
     */
    private static function matchPatterns(array $features, ?string $dimensions, int $limit): array
    {
        $featNorm = array_map([AssistantMemory::class, 'normalizeKey'], $features);
        $dimNorm = AssistantMemory::normalizeKey((string) $dimensions);
        $rows = db()->fetchAll(
            "SELECT * FROM assistant_knowledge_patterns
             WHERE pattern_key LIKE 'hist|%'
             ORDER BY support_count DESC
             LIMIT 60"
        );
        $scored = [];
        foreach ($rows as $row) {
            $payload = json_decode((string) ($row['payload_json'] ?? '{}'), true);
            if (!is_array($payload)) {
                continue;
            }
            $score = 0;
            $pDim = AssistantMemory::normalizeKey((string) ($payload['dimensions'] ?? ''));
            if ($dimNorm !== '' && $pDim !== '' && ($dimNorm === $pDim || str_contains($dimNorm, $pDim) || str_contains($pDim, $dimNorm))) {
                $score += 4;
            }
            $pFeat = array_map([AssistantMemory::class, 'normalizeKey'], (array) ($payload['features'] ?? []));
            foreach ($featNorm as $f) {
                if ($f !== '' && in_array($f, $pFeat, true)) {
                    $score += 2;
                }
            }
            if ($score <= 0) {
                continue;
            }
            $scored[] = [
                'score' => $score,
                'support_count' => (int) ($row['support_count'] ?? 0),
                'label' => (string) ($row['label'] ?? ''),
                'payload' => $payload,
            ];
        }
        usort($scored, static function ($a, $b) {
            if ($a['score'] !== $b['score']) {
                return $b['score'] <=> $a['score'];
            }
            return $b['support_count'] <=> $a['support_count'];
        });
        return array_slice($scored, 0, max(1, min(20, $limit)));
    }

    /**
     * Kompakter Kontext für LLM-Prompt / Action-Planning (aktiv bei jeder Aufgabe).
     */
    public static function buildTaskContext(string $userMessage, int $maxItems = 8): string
    {
        $lines = [];
        $hist = self::suggestFromHistory($userMessage, [], $maxItems);
        if (!empty($hist['items'])) {
            $lines[] = ($hist['evidence'] !== '' ? $hist['evidence'] : 'Historisches Belegwissen') . ':';
            foreach (array_slice($hist['items'], 0, $maxItems) as $it) {
                $lines[] = '- #' . (int) $it['article_id'] . ' '
                    . ($it['article_number'] ?? '') . ' ' . ($it['name'] ?? '')
                    . ' (' . number_format((float) ($it['selling_price'] ?? 0), 2, ',', '.') . ' €)';
            }
        }
        if (class_exists('AssistantMemory') || is_file(__DIR__ . '/assistant_memory.class.php')) {
            require_once __DIR__ . '/assistant_memory.class.php';
            $hints = AssistantMemory::extractPatternHints($userMessage);
            $pkgs = AssistantMemory::lookupPackagePatterns($hints['dimensions'], $hints['features'], 3);
            if ($pkgs !== []) {
                $lines[] = 'Gelernte User-Pakete:';
                foreach ($pkgs as $p) {
                    $ids = array_map(static fn($x) => (int) ($x['article_id'] ?? 0), (array) ($p['payload']['items'] ?? []));
                    $ids = array_filter($ids);
                    $lines[] = '- ' . ($p['label'] ?? 'Paket') . ' → Artikel ' . implode(', ', $ids);
                }
            }
        }
        $next = self::suggestNextSteps($userMessage);
        if ($next !== []) {
            $lines[] = 'Typische nächste Schritte: ' . implode('; ', $next);
        }
        return $lines !== [] ? implode("\n", $lines) : '';
    }

    /**
     * @return list<string>
     */
    public static function suggestNextSteps(string $contextText): array
    {
        $lower = mb_strtolower($contextText, 'UTF-8');
        $steps = [];
        if (preg_match('/\bangebot\b/u', $lower)) {
            $steps[] = 'Nach Annahme: Auftrag aus Angebot erzeugen';
            $steps[] = 'Optional: Projekt anlegen und Rechnung stellen';
        }
        if (preg_match('/\bauftrag\b/u', $lower)) {
            $steps[] = 'Lieferschein / Ausfolgeschein prüfen';
            $steps[] = 'Rechnung aus Auftrag erstellen';
        }
        if (preg_match('/\brechnung\b/u', $lower)) {
            $steps[] = 'Zahlung erfassen / offenen Posten prüfen';
        }
        if (preg_match('/\bpool|salzanlage|folie\b/u', $lower)) {
            $steps[] = 'Komplett-Set aus ähnlichen historischen Pool-Angeboten vorschlagen';
        }
        return array_slice($steps, 0, 4);
    }

    private static function getMeta(string $key): string
    {
        if (!db()->tableExists('assistant_knowledge_meta')) {
            return '';
        }
        $row = db()->fetchOne('SELECT meta_value FROM assistant_knowledge_meta WHERE meta_key = ?', [$key]);
        return $row ? (string) $row['meta_value'] : '';
    }

    private static function setMeta(string $key, string $value): void
    {
        $existing = db()->fetchOne('SELECT id FROM assistant_knowledge_meta WHERE meta_key = ?', [$key]);
        if ($existing) {
            db()->update('assistant_knowledge_meta', [
                'meta_value' => $value,
                'updated_at' => date('Y-m-d H:i:s'),
            ], 'meta_key = ?', [$key]);
        } else {
            db()->insert('assistant_knowledge_meta', [
                'meta_key' => $key,
                'meta_value' => $value,
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
        }
    }
}
