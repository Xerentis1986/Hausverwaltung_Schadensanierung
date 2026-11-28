<?php
/**
 * Helix Artikel-Recherche – LLM-Kurzinfos zum Artikelstamm für Angebotsvorschläge
 */
declare(strict_types=1);

require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../settings/settings.class.php';
require_once __DIR__ . '/assistant_settings.class.php';
require_once __DIR__ . '/assistant_llm.class.php';
require_once __DIR__ . '/assistant_memory.class.php';
require_once __DIR__ . '/../articles/article.class.php';

class AssistantArticleResearch
{
    private const BATCH_SIZE_SETTINGS = 8;
    private const BATCH_SIZE_CRON = 3;
    private const CRON_COOLDOWN_SEC = 900;
    private const MAX_CANDIDATES = 40;
    private const MAX_SELECT = 18;

    public static function tablesReady(): bool
    {
        return function_exists('db') && db()->tableExists('assistant_article_research');
    }

    /**
     * @return array{
     *   ready:bool,
     *   has_llm:bool,
     *   indexed:int,
     *   total_articles:int,
     *   pending:int,
     *   last_run_at:string,
     *   last_stats:array<string,mixed>
     * }
     */
    public static function getStatus(): array
    {
        $hasLlm = AssistantSettings::hasLlm();
        if (!self::tablesReady()) {
            return [
                'ready' => false,
                'has_llm' => $hasLlm,
                'indexed' => 0,
                'total_articles' => 0,
                'pending' => 0,
                'last_run_at' => '',
                'last_stats' => [],
            ];
        }

        $indexed = (int) (db()->fetchOne('SELECT COUNT(*) AS c FROM assistant_article_research')['c'] ?? 0);
        $total = 0;
        if (db()->tableExists('articles')) {
            $total = (int) (db()->fetchOne('SELECT COUNT(*) AS c FROM articles WHERE is_active = 1')['c'] ?? 0);
        }
        $pending = max(0, $total - $indexed);
        $lastAt = self::getMeta('article_research_last_at');
        $statsRaw = self::getMeta('article_research_last_stats');
        $stats = $statsRaw !== '' ? (json_decode($statsRaw, true) ?: []) : [];

        return [
            'ready' => true,
            'has_llm' => $hasLlm,
            'indexed' => $indexed,
            'total_articles' => $total,
            'pending' => $pending,
            'last_run_at' => $lastAt,
            'last_stats' => is_array($stats) ? $stats : [],
        ];
    }

    /**
     * Batch-Lauf (Settings-Button): N Artikel ohne Research.
     *
     * @return array{ran:bool,message:string,stats:array<string,int>}
     */
    public static function runBatch(int $limit = self::BATCH_SIZE_SETTINGS, string $source = 'batch'): array
    {
        if (!self::tablesReady()) {
            return ['ran' => false, 'message' => 'Research-Tabelle fehlt (DB-Update 2.85.0).', 'stats' => []];
        }
        if (!AssistantSettings::hasLlm()) {
            return ['ran' => false, 'message' => 'API-Key erforderlich für Artikel-Recherche.', 'stats' => []];
        }

        $limit = max(1, min(20, $limit));
        $articles = self::fetchArticlesNeedingResearch($limit, false);
        if ($articles === []) {
            self::setMeta('article_research_last_at', date('Y-m-d H:i:s'));
            self::setMeta('article_research_last_stats', json_encode([
                'processed' => 0,
                'ok' => 0,
                'failed' => 0,
                'source' => $source,
            ], JSON_UNESCAPED_UNICODE) ?: '{}');
            $st = self::getStatus();
            return [
                'ran' => true,
                'message' => sprintf(
                    'Alle aktiven Artikel haben bereits Research (%d/%d).',
                    $st['indexed'],
                    $st['total_articles']
                ),
                'stats' => ['processed' => 0, 'ok' => 0, 'failed' => 0],
            ];
        }

        $ok = 0;
        $failed = 0;
        foreach ($articles as $a) {
            $res = self::researchArticle((int) $a['id'], $source, $a);
            if (!empty($res['ok'])) {
                $ok++;
            } else {
                $failed++;
            }
            // leichtes Rate-Limit
            usleep(120000);
        }

        $stats = [
            'processed' => count($articles),
            'ok' => $ok,
            'failed' => $failed,
            'source' => $source,
        ];
        self::setMeta('article_research_last_at', date('Y-m-d H:i:s'));
        self::setMeta('article_research_last_stats', json_encode($stats, JSON_UNESCAPED_UNICODE) ?: '{}');
        $st = self::getStatus();

        return [
            'ran' => true,
            'message' => sprintf(
                'Artikel-Recherche: %d verarbeitet (%d ok, %d Fehler). Stand: %d/%d indexed.',
                $stats['processed'],
                $ok,
                $failed,
                $st['indexed'],
                $st['total_articles']
            ),
            'stats' => $stats,
        ];
    }

    /**
     * Cron: kleine Batches für neue/geänderte Artikel (nur mit API-Key).
     *
     * @return array{ran:bool,message:string,stats?:array<string,int>}
     */
    public static function maybeCronEnrich(bool $force = false): array
    {
        if (!self::tablesReady() || !AssistantSettings::hasLlm()) {
            return ['ran' => false, 'message' => 'Research/Cron übersprungen (Tabelle oder API-Key fehlt).'];
        }
        if (!$force) {
            $last = self::getMeta('article_research_cron_at');
            if ($last !== '' && (time() - strtotime($last)) < self::CRON_COOLDOWN_SEC) {
                return ['ran' => false, 'message' => 'Research-Cron kürzlich gelaufen.'];
            }
        }

        // Zuerst fehlende Research, dann veraltete (Artikel neuer als Research)
        $articles = self::fetchArticlesNeedingResearch(self::BATCH_SIZE_CRON, true);
        if ($articles === []) {
            self::setMeta('article_research_cron_at', date('Y-m-d H:i:s'));
            return ['ran' => false, 'message' => 'Keine Artikel für Research-Cron.', 'stats' => ['processed' => 0]];
        }

        $ok = 0;
        $failed = 0;
        foreach ($articles as $a) {
            $res = self::researchArticle((int) $a['id'], 'cron', $a);
            if (!empty($res['ok'])) {
                $ok++;
            } else {
                $failed++;
            }
            usleep(100000);
        }
        $stats = ['processed' => count($articles), 'ok' => $ok, 'failed' => $failed, 'source' => 'cron'];
        self::setMeta('article_research_cron_at', date('Y-m-d H:i:s'));
        self::setMeta('article_research_last_at', date('Y-m-d H:i:s'));
        self::setMeta('article_research_last_stats', json_encode($stats, JSON_UNESCAPED_UNICODE) ?: '{}');

        return [
            'ran' => true,
            'message' => sprintf('Research-Cron: %d Artikel (%d ok).', count($articles), $ok),
            'stats' => $stats,
        ];
    }

    /**
     * Einzelnen Artikel recherchieren und speichern.
     *
     * @param array<string,mixed>|null $articleRow
     * @return array{ok:bool,message?:string,research?:array<string,mixed>}
     */
    public static function researchArticle(int $articleId, string $source = 'live', ?array $articleRow = null): array
    {
        if ($articleId <= 0 || !self::tablesReady()) {
            return ['ok' => false, 'message' => 'Ungültig.'];
        }
        if (!AssistantSettings::hasLlm()) {
            return ['ok' => false, 'message' => 'Kein API-Key.'];
        }
        $a = $articleRow ?: Article::getById($articleId);
        if (!$a) {
            return ['ok' => false, 'message' => 'Artikel nicht gefunden.'];
        }

        $source = in_array($source, ['batch', 'live', 'cron'], true) ? $source : 'live';
        $cat = trim((string) ($a['article_category_display'] ?? ''));
        $prompt = "Analysiere diesen ERP-Artikel und antworte NUR mit gültigem JSON (Deutsch):\n"
            . "{\n"
            . "  \"summary\": \"1–2 Sätze: wofür der Artikel ist\",\n"
            . "  \"use_cases\": \"typische Einsatzfälle, kommagetrennt\",\n"
            . "  \"typical_qty_hints\": \"Mengenhints z.B. '1 Stk pro Anlage' oder 'm² Folie ≈ Fläche+Überstand'\",\n"
            . "  \"keywords\": [\"suchworte\", \"synonyme\"],\n"
            . "  \"dimensions_hints\": \"relevante Maße/Größen oder leer\"\n"
            . "}\n\n"
            . 'Artikel-Nr: ' . ($a['article_number'] ?? '') . "\n"
            . 'Name: ' . ($a['name'] ?? '') . "\n"
            . 'Beschreibung: ' . mb_substr(trim((string) ($a['description'] ?? '')), 0, 800) . "\n"
            . 'Kategorie: ' . ($cat !== '' ? $cat : '–') . "\n"
            . 'Einheit: ' . ($a['unit'] ?? 'Stk') . "\n"
            . 'EK: ' . number_format((float) ($a['purchase_price'] ?? 0), 2, '.', '') . " €\n"
            . 'VK: ' . number_format((float) ($a['selling_price'] ?? 0), 2, '.', '') . " €\n";

        $parsed = self::llmJson($prompt, 0.2);
        if ($parsed === null) {
            return ['ok' => false, 'message' => 'LLM-Antwort ungültig.'];
        }

        $keywords = $parsed['keywords'] ?? [];
        if (!is_array($keywords)) {
            $keywords = [];
        }
        $keywords = array_values(array_unique(array_filter(array_map(static function ($k) {
            return mb_strtolower(trim((string) $k), 'UTF-8');
        }, $keywords), static fn($k) => $k !== '')));

        $row = [
            'article_id' => $articleId,
            'summary' => mb_substr(trim((string) ($parsed['summary'] ?? '')), 0, 500),
            'use_cases' => mb_substr(trim((string) ($parsed['use_cases'] ?? '')), 0, 2000),
            'typical_qty_hints' => mb_substr(trim((string) ($parsed['typical_qty_hints'] ?? '')), 0, 500),
            'keywords_json' => json_encode($keywords, JSON_UNESCAPED_UNICODE) ?: '[]',
            'dimensions_hints' => mb_substr(trim((string) ($parsed['dimensions_hints'] ?? '')), 0, 255),
            'raw_ai_json' => json_encode($parsed, JSON_UNESCAPED_UNICODE) ?: null,
            'source' => $source,
            'updated_at' => date('Y-m-d H:i:s'),
        ];
        if ($row['summary'] === '') {
            $row['summary'] = mb_substr(trim((string) ($a['name'] ?? 'Artikel')), 0, 500);
        }

        self::upsert($row);
        return ['ok' => true, 'research' => $row];
    }

    /**
     * Live-Research nur wenn noch keine Zeile existiert.
     *
     * @return array<string,mixed>|null
     */
    public static function ensureResearch(int $articleId, string $source = 'live'): ?array
    {
        if ($articleId <= 0 || !self::tablesReady()) {
            return null;
        }
        $existing = self::getByArticleId($articleId);
        if ($existing) {
            return $existing;
        }
        if (!AssistantSettings::hasLlm()) {
            return null;
        }
        $res = self::researchArticle($articleId, $source);
        return !empty($res['ok']) ? self::getByArticleId($articleId) : null;
    }

    /** @return array<string,mixed>|null */
    public static function getByArticleId(int $articleId): ?array
    {
        if ($articleId <= 0 || !self::tablesReady()) {
            return null;
        }
        $row = db()->fetchOne('SELECT * FROM assistant_article_research WHERE article_id = ?', [$articleId]);
        return $row ?: null;
    }

    /**
     * Research per Keywords suchen + Artikel-IDs.
     *
     * @param list<string> $keywords
     * @return list<array<string,mixed>>
     */
    public static function searchByKeywords(array $keywords, int $limit = 25): array
    {
        if (!self::tablesReady() || $keywords === []) {
            return [];
        }
        $limit = max(1, min(80, $limit));
        $terms = [];
        foreach ($keywords as $kw) {
            $kw = mb_strtolower(trim((string) $kw), 'UTF-8');
            if (mb_strlen($kw) >= 2) {
                $terms[] = $kw;
            }
        }
        $terms = array_values(array_unique($terms));
        if ($terms === []) {
            return [];
        }

        // LIKE über keywords_json + summary + use_cases (einfach, robust)
        $scores = [];
        $chunks = array_chunk($terms, 8);
        foreach ($chunks as $chunk) {
            $where = [];
            $params = [];
            foreach ($chunk as $t) {
                $like = '%' . $t . '%';
                $where[] = '(LOWER(IFNULL(keywords_json,\'\')) LIKE ? OR LOWER(IFNULL(summary,\'\')) LIKE ?'
                    . ' OR LOWER(IFNULL(use_cases,\'\')) LIKE ? OR LOWER(IFNULL(dimensions_hints,\'\')) LIKE ?)';
                array_push($params, $like, $like, $like, $like);
            }
            $sql = 'SELECT * FROM assistant_article_research WHERE ' . implode(' OR ', $where)
                . ' ORDER BY updated_at DESC LIMIT ' . $limit;
            $rows = db()->fetchAll($sql, $params) ?: [];
            foreach ($rows as $r) {
                $aid = (int) ($r['article_id'] ?? 0);
                if ($aid <= 0) {
                    continue;
                }
                $blob = mb_strtolower(
                    ($r['keywords_json'] ?? '') . ' ' . ($r['summary'] ?? '') . ' '
                    . ($r['use_cases'] ?? '') . ' ' . ($r['dimensions_hints'] ?? ''),
                    'UTF-8'
                );
                $score = 0;
                foreach ($terms as $t) {
                    if (str_contains($blob, $t)) {
                        $score += 2;
                    }
                }
                if ($score <= 0) {
                    continue;
                }
                if (!isset($scores[$aid]) || $score > $scores[$aid]['score']) {
                    $r['score'] = $score;
                    $scores[$aid] = $r;
                }
            }
        }
        usort($scores, static fn($a, $b) => ((int) ($b['score'] ?? 0)) <=> ((int) ($a['score'] ?? 0)));
        return array_values(array_slice($scores, 0, $limit));
    }

    /**
     * Haupt-Einstieg: freie Angebotsbeschreibung → echte Artikel + Mengen + Evidence.
     *
     * @return array{
     *   items?:list<array<string,mixed>>,
     *   raw_items?:list<array<string,mixed>>,
     *   evidence?:string,
     *   requirements?:array<string,mixed>,
     *   meta?:array<string,mixed>
     * }
     */
    public static function suggestOfferItemsFromRequest(string $text, int $customerId = 0): array
    {
        $text = trim($text);
        if ($text === '' || !self::tablesReady()) {
            return [];
        }

        $requirements = self::extractRequirements($text);
        $keywords = is_array($requirements['keywords'] ?? null) ? $requirements['keywords'] : [];
        $components = is_array($requirements['components'] ?? null) ? $requirements['components'] : [];
        foreach ($components as $c) {
            $name = trim((string) ($c['name'] ?? $c['query'] ?? ''));
            if ($name !== '') {
                $keywords[] = $name;
            }
            foreach ((array) ($c['synonyms'] ?? []) as $syn) {
                $syn = trim((string) $syn);
                if ($syn !== '') {
                    $keywords[] = $syn;
                }
            }
        }
        $hints = AssistantMemory::extractPatternHints($text);
        foreach ($hints['features'] as $f) {
            $keywords[] = $f;
        }
        if (!empty($hints['dimensions'])) {
            $keywords[] = 'pool';
            $keywords[] = 'folie';
        }
        $keywords = array_values(array_unique(array_filter(array_map(static function ($k) {
            return mb_strtolower(trim((string) $k), 'UTF-8');
        }, $keywords), static fn($k) => mb_strlen($k) >= 2)));

        $candidates = self::collectCandidates($text, $keywords, $components);
        if ($candidates === []) {
            return [];
        }

        $selected = self::selectArticlesWithLlm($text, $requirements, $candidates);
        if ($selected === []) {
            // Fallback ohne LLM: Keyword-Score Top-N
            $selected = self::fallbackSelect($candidates, $keywords, $requirements);
        }

        if ($selected === []) {
            return [];
        }

        $dims = is_array($requirements['dimensions'] ?? null) ? $requirements['dimensions'] : null;
        $rawItems = [];
        $evidenceParts = [];
        $seen = [];

        foreach ($selected as $sel) {
            $aid = (int) ($sel['article_id'] ?? 0);
            if ($aid <= 0 || isset($seen[$aid])) {
                continue;
            }
            // Nur echte IDs aus Kandidaten
            if (!isset($candidates[$aid])) {
                continue;
            }
            $seen[$aid] = true;
            $a = $candidates[$aid]['article'];
            $research = $candidates[$aid]['research'] ?? null;

            // Live-Research nachziehen wenn fehlt
            if (!$research && AssistantSettings::hasLlm()) {
                $research = self::ensureResearch($aid, 'live');
            }

            $qty = isset($sel['quantity']) ? (float) $sel['quantity'] : 0.0;
            if ($qty <= 0) {
                $qty = self::estimateQuantity(
                    (string) ($a['name'] ?? ''),
                    (string) ($a['unit'] ?? 'Stk'),
                    $research,
                    $dims,
                    (string) ($sel['role'] ?? '')
                );
            }

            $reason = trim((string) ($sel['reason'] ?? ''));
            $rawItems[] = [
                'query' => (string) (($a['article_number'] ?? '') !== '' ? $a['article_number'] : ($a['name'] ?? '')),
                'quantity' => $qty,
                'article_id' => $aid,
                'from_research' => true,
                'source_query' => $reason !== '' ? $reason : (string) ($sel['role'] ?? 'research'),
            ];
            if ($reason !== '') {
                $evidenceParts[] = ($a['article_number'] ?? '') . ': ' . $reason;
            } elseif ($research && trim((string) ($research['summary'] ?? '')) !== '') {
                $evidenceParts[] = ($a['article_number'] ?? '') . ': ' . mb_substr((string) $research['summary'], 0, 80);
            }
        }

        if ($rawItems === []) {
            return [];
        }

        $evidence = 'Artikel-Recherche';
        if ($keywords !== []) {
            $evidence .= ' zu: ' . implode(', ', array_slice($keywords, 0, 8));
        }
        if ($evidenceParts !== []) {
            $evidence .= ' · ' . implode('; ', array_slice($evidenceParts, 0, 5));
        }
        if ($customerId > 0) {
            $evidence .= ' · Kunde #' . $customerId;
        }

        return [
            'raw_items' => $rawItems,
            'evidence' => $evidence,
            'requirements' => $requirements,
            'meta' => [
                'dimensions' => $hints['dimensions'] ?? ($dims ? self::formatDimensions($dims) : null),
                'features' => $hints['features'] ?? [],
                'title' => mb_substr($text, 0, 120),
                'snippet' => 'Angebot aus Artikel-Recherche: ' . implode(', ', array_slice($keywords, 0, 6)),
                'from_research' => true,
            ],
        ];
    }

    /**
     * Requirements aus Freitext (LLM wenn Key, sonst Heuristik).
     *
     * @return array<string,mixed>
     */
    public static function extractRequirements(string $text): array
    {
        $text = trim($text);
        $fallback = self::heuristicRequirements($text);
        if (!AssistantSettings::hasLlm() || $text === '') {
            return $fallback;
        }

        $prompt = "Extrahiere Angebots-Anforderungen aus dem deutschen Text. NUR JSON:\n"
            . "{\n"
            . "  \"product_type\": \"z.B. pool|filter|sonstiges\",\n"
            . "  \"dimensions\": {\"length_m\":null,\"width_m\":null,\"depth_m\":null} oder null,\n"
            . "  \"keywords\": [\"suche\"],\n"
            . "  \"components\": [{\"name\":\"Komponente\",\"synonyms\":[\"…\"],\"qty_hint\":\"optional\"}],\n"
            . "  \"notes\": \"kurz\"\n"
            . "}\n\nText: " . $text;

        $parsed = self::llmJson($prompt, 0.1);
        if ($parsed === null) {
            return $fallback;
        }

        // Merge: Heuristik-Keywords behalten
        $kw = array_merge(
            is_array($parsed['keywords'] ?? null) ? $parsed['keywords'] : [],
            $fallback['keywords'] ?? []
        );
        $parsed['keywords'] = array_values(array_unique(array_filter(array_map(
            static fn($k) => mb_strtolower(trim((string) $k), 'UTF-8'),
            $kw
        ), static fn($k) => $k !== '')));

        if (empty($parsed['components']) && !empty($fallback['components'])) {
            $parsed['components'] = $fallback['components'];
        }
        if (empty($parsed['dimensions']) && !empty($fallback['dimensions'])) {
            $parsed['dimensions'] = $fallback['dimensions'];
        }
        return $parsed;
    }

    /**
     * @param array<string,mixed> $row
     */
    public static function upsert(array $row): void
    {
        if (!self::tablesReady()) {
            return;
        }
        $aid = (int) ($row['article_id'] ?? 0);
        if ($aid <= 0) {
            return;
        }
        $existing = db()->fetchOne('SELECT id FROM assistant_article_research WHERE article_id = ?', [$aid]);
        $data = [
            'article_id' => $aid,
            'summary' => (string) ($row['summary'] ?? ''),
            'use_cases' => $row['use_cases'] ?? null,
            'typical_qty_hints' => $row['typical_qty_hints'] ?? null,
            'keywords_json' => $row['keywords_json'] ?? '[]',
            'dimensions_hints' => $row['dimensions_hints'] ?? null,
            'raw_ai_json' => $row['raw_ai_json'] ?? null,
            'source' => (string) ($row['source'] ?? 'batch'),
            'updated_at' => $row['updated_at'] ?? date('Y-m-d H:i:s'),
        ];
        if ($existing) {
            db()->update('assistant_article_research', $data, 'id = ?', [(int) $existing['id']]);
        } else {
            $data['created_at'] = date('Y-m-d H:i:s');
            db()->insert('assistant_article_research', $data);
        }
    }

    // ─── intern ───────────────────────────────────────────────────────────

    /**
     * @return list<array<string,mixed>>
     */
    private static function fetchArticlesNeedingResearch(int $limit, bool $includeStale): array
    {
        if (!db()->tableExists('articles')) {
            return [];
        }
        $limit = max(1, min(30, $limit));

        // Ohne Research
        $sql = 'SELECT a.*, ac.name AS article_category_display
                FROM articles a
                LEFT JOIN article_categories ac ON a.category_id = ac.id
                LEFT JOIN assistant_article_research r ON r.article_id = a.id
                WHERE a.is_active = 1 AND r.id IS NULL
                ORDER BY a.id ASC
                LIMIT ' . $limit;
        $rows = db()->fetchAll($sql) ?: [];
        if ($rows !== [] || !$includeStale) {
            return $rows;
        }

        // Veraltet: Artikel geändert nach Research
        $sql2 = 'SELECT a.*, ac.name AS article_category_display
                 FROM articles a
                 LEFT JOIN article_categories ac ON a.category_id = ac.id
                 INNER JOIN assistant_article_research r ON r.article_id = a.id
                 WHERE a.is_active = 1 AND a.updated_at > r.updated_at
                 ORDER BY a.updated_at DESC
                 LIMIT ' . $limit;
        try {
            return db()->fetchAll($sql2) ?: [];
        } catch (Throwable $e) {
            return [];
        }
    }

    /**
     * @param list<string> $keywords
     * @param list<array<string,mixed>> $components
     * @return array<int,array{article:array<string,mixed>,research:?array<string,mixed>,score:int}>
     */
    private static function collectCandidates(string $text, array $keywords, array $components): array
    {
        require_once __DIR__ . '/assistant_actions.class.php';
        $map = [];

        $add = static function (array $article, ?array $research, int $scoreBoost) use (&$map): void {
            $aid = (int) ($article['id'] ?? 0);
            if ($aid <= 0) {
                return;
            }
            if (!isset($map[$aid])) {
                $map[$aid] = [
                    'article' => $article,
                    'research' => $research,
                    'score' => 0,
                ];
            }
            $map[$aid]['score'] += $scoreBoost;
            if ($research && empty($map[$aid]['research'])) {
                $map[$aid]['research'] = $research;
            }
        };

        // Research-Treffer
        foreach (self::searchByKeywords($keywords, 30) as $r) {
            $aid = (int) ($r['article_id'] ?? 0);
            $a = Article::getById($aid);
            if ($a && (int) ($a['is_active'] ?? 0) === 1) {
                $add($a, $r, 4 + (int) ($r['score'] ?? 0));
            }
        }

        // Artikelsuche pro Keyword/Komponente
        $queries = $keywords;
        foreach ($components as $c) {
            $n = trim((string) ($c['name'] ?? ''));
            if ($n !== '') {
                $queries[] = $n;
            }
        }
        // Gesamter Freitext (gekürzt) als Suche
        $short = preg_replace('/\b(erstelle|angebot|für|kunde|mit|einen|einem|eine)\b/ui', ' ', $text) ?? $text;
        $short = trim(preg_replace('/\s+/u', ' ', $short) ?? $short);
        if (mb_strlen($short) >= 4) {
            $queries[] = $short;
        }
        $queries = array_values(array_unique(array_filter($queries)));

        foreach (array_slice($queries, 0, 12) as $q) {
            $hits = AssistantActions::searchArticles($q, 8);
            foreach ($hits as $a) {
                $aid = (int) ($a['id'] ?? 0);
                $research = self::getByArticleId($aid);
                $add($a, $research, 2);
            }
        }

        // Score-Sortierung, Cap
        uasort($map, static fn($x, $y) => ($y['score'] <=> $x['score']));
        if (count($map) > self::MAX_CANDIDATES) {
            $map = array_slice($map, 0, self::MAX_CANDIDATES, true);
        }
        return $map;
    }

    /**
     * LLM wählt nur aus übergebenen echten IDs.
     *
     * @param array<string,mixed> $requirements
     * @param array<int,array{article:array<string,mixed>,research:?array<string,mixed>,score:int}> $candidates
     * @return list<array{article_id:int,quantity:float,reason:string,role:string}>
     */
    private static function selectArticlesWithLlm(string $text, array $requirements, array $candidates): array
    {
        if (!AssistantSettings::hasLlm() || $candidates === []) {
            return [];
        }

        $lines = [];
        foreach ($candidates as $aid => $c) {
            $a = $c['article'];
            $r = $c['research'];
            $line = '#' . $aid . ' | ' . ($a['article_number'] ?? '') . ' | ' . ($a['name'] ?? '')
                . ' | VK ' . number_format((float) ($a['selling_price'] ?? 0), 2, '.', '') . ' €'
                . ' | Einheit ' . ($a['unit'] ?? 'Stk');
            if ($r) {
                $line .= ' | Research: ' . mb_substr((string) ($r['summary'] ?? ''), 0, 120);
                if (!empty($r['typical_qty_hints'])) {
                    $line .= ' | Menge: ' . mb_substr((string) $r['typical_qty_hints'], 0, 80);
                }
            }
            $lines[] = $line;
        }

        $reqJson = json_encode($requirements, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $prompt = "Du erstellst Angebotspositionen für ein deutsches ERP.\n"
            . "WICHTIG: Du darfst NUR article_id aus der Kandidatenliste verwenden – keine erfundenen IDs.\n"
            . "Antworte NUR mit JSON:\n"
            . "{\"items\":[{\"article_id\":123,\"quantity\":1,\"role\":\"folie|filter|becken|zubehoer|sonstiges\",\"reason\":\"kurz warum\"}]}\n"
            . "Mengen: bei Folie m² grob schätzen wenn Maße bekannt; sonst 1.\n"
            . "Maximal " . self::MAX_SELECT . " Positionen, nur passende.\n\n"
            . "Anfrage: " . $text . "\n"
            . "Requirements: " . ($reqJson ?: '{}') . "\n\n"
            . "Kandidaten:\n" . implode("\n", $lines);

        $parsed = self::llmJson($prompt, 0.15);
        if ($parsed === null || !is_array($parsed['items'] ?? null)) {
            return [];
        }

        $out = [];
        $allowed = array_fill_keys(array_keys($candidates), true);
        foreach ($parsed['items'] as $it) {
            if (!is_array($it)) {
                continue;
            }
            $aid = (int) ($it['article_id'] ?? 0);
            if ($aid <= 0 || !isset($allowed[$aid])) {
                continue;
            }
            $qty = (float) ($it['quantity'] ?? 1);
            if ($qty <= 0) {
                $qty = 1.0;
            }
            $out[] = [
                'article_id' => $aid,
                'quantity' => $qty,
                'reason' => mb_substr(trim((string) ($it['reason'] ?? '')), 0, 200),
                'role' => mb_substr(trim((string) ($it['role'] ?? '')), 0, 40),
            ];
            if (count($out) >= self::MAX_SELECT) {
                break;
            }
        }
        return $out;
    }

    /**
     * @param array<int,array{article:array<string,mixed>,research:?array<string,mixed>,score:int}> $candidates
     * @param list<string> $keywords
     * @param array<string,mixed> $requirements
     * @return list<array{article_id:int,quantity:float,reason:string,role:string}>
     */
    private static function fallbackSelect(array $candidates, array $keywords, array $requirements): array
    {
        $dims = is_array($requirements['dimensions'] ?? null) ? $requirements['dimensions'] : null;
        $out = [];
        $n = 0;
        foreach ($candidates as $aid => $c) {
            if ($n >= 8) {
                break;
            }
            if ((int) ($c['score'] ?? 0) < 2) {
                continue;
            }
            $a = $c['article'];
            $qty = self::estimateQuantity(
                (string) ($a['name'] ?? ''),
                (string) ($a['unit'] ?? 'Stk'),
                $c['research'] ?? null,
                $dims,
                ''
            );
            $out[] = [
                'article_id' => (int) $aid,
                'quantity' => $qty,
                'reason' => 'Keyword-/Research-Treffer',
                'role' => 'sonstiges',
            ];
            $n++;
        }
        return $out;
    }

    /**
     * @param array<string,mixed>|null $research
     * @param array<string,mixed>|null $dims
     */
    private static function estimateQuantity(
        string $name,
        string $unit,
        ?array $research,
        ?array $dims,
        string $role
    ): float {
        $unitL = mb_strtolower($unit, 'UTF-8');
        $nameL = mb_strtolower($name . ' ' . $role, 'UTF-8');
        $hint = mb_strtolower((string) ($research['typical_qty_hints'] ?? ''), 'UTF-8');

        $isArea = str_contains($unitL, 'm²') || str_contains($unitL, 'm2')
            || str_contains($nameL, 'folie') || str_contains($role, 'folie')
            || str_contains($hint, 'm²') || str_contains($hint, 'm2');

        if ($isArea && is_array($dims)) {
            $l = (float) ($dims['length_m'] ?? 0);
            $w = (float) ($dims['width_m'] ?? 0);
            $d = (float) ($dims['depth_m'] ?? 0);
            if ($l > 0 && $w > 0) {
                // Poolfolie grob: Boden + Wände + kleiner Überstand
                $area = ($l * $w);
                if ($d > 0) {
                    $area += 2 * ($l * $d + $w * $d);
                }
                $area *= 1.1;
                return max(1.0, round($area, 1));
            }
        }

        if (preg_match('/(\d+(?:[.,]\d+)?)\s*(stk|stück|st\b)/ui', $hint, $m)) {
            return max(0.1, (float) str_replace(',', '.', $m[1]));
        }

        return 1.0;
    }

    /**
     * @return array<string,mixed>
     */
    private static function heuristicRequirements(string $text): array
    {
        $hints = AssistantMemory::extractPatternHints($text);
        $lower = mb_strtolower($text, 'UTF-8');
        $keywords = $hints['features'];
        $components = [];
        $map = [
            'sandfolie' => ['sandfolie', 'sand folie', 'folie'],
            'sand folie' => ['sandfolie', 'folie'],
            'folie' => ['folie', 'poolfolie', 'liner'],
            'salzfilter' => ['salzfilter', 'salzanlage', 'salzwasser'],
            'salzfilteranlage' => ['salzfilter', 'salzanlage', 'filteranlage'],
            'filteranlage' => ['filteranlage', 'filter'],
            'sand' => ['filtersand', 'quarzsand', 'sand'],
            'wärmepumpe' => ['wärmepumpe', 'waermepumpe'],
            'pool' => ['pool', 'becken', 'schwimmbecken'],
        ];
        foreach ($map as $needle => $syns) {
            if (str_contains($lower, $needle)) {
                foreach ($syns as $s) {
                    $keywords[] = $s;
                }
                $components[] = ['name' => $syns[0], 'synonyms' => $syns, 'qty_hint' => ''];
            }
        }
        $dims = null;
        if (!empty($hints['dimensions']) && preg_match(
            '/(\d+(?:\.\d+)?)x(\d+(?:\.\d+)?)x(\d+(?:\.\d+)?)/',
            (string) $hints['dimensions'],
            $m
        )) {
            $dims = [
                'length_m' => (float) $m[1],
                'width_m' => (float) $m[2],
                'depth_m' => (float) $m[3],
            ];
            $keywords[] = 'pool';
        }

        return [
            'product_type' => str_contains($lower, 'pool') || str_contains($lower, 'becken') ? 'pool' : 'sonstiges',
            'dimensions' => $dims,
            'keywords' => array_values(array_unique($keywords)),
            'components' => $components,
            'notes' => '',
        ];
    }

    /** @param array<string,mixed> $dims */
    private static function formatDimensions(array $dims): string
    {
        $l = $dims['length_m'] ?? null;
        $w = $dims['width_m'] ?? null;
        $d = $dims['depth_m'] ?? null;
        if ($l === null || $w === null) {
            return '';
        }
        $s = $l . 'x' . $w;
        if ($d !== null && $d !== '') {
            $s .= 'x' . $d;
        }
        return $s;
    }

    /** @return array<string,mixed>|null */
    private static function llmJson(string $userPrompt, float $temperature = 0.2): ?array
    {
        if (!AssistantSettings::hasLlm()) {
            return null;
        }
        $payload = [
            'model' => AssistantSettings::getModel(),
            'temperature' => $temperature,
            'messages' => [
                [
                    'role' => 'system',
                    'content' => 'Du bist ein präziser Assistent für ein deutsches Handwerks-/Pool-ERP. Antworte nur mit gültigem JSON.',
                ],
                ['role' => 'user', 'content' => $userPrompt],
            ],
            'response_format' => ['type' => 'json_object'],
        ];
        if (!AssistantSettings::supportsJsonResponseFormat()) {
            unset($payload['response_format']);
        }
        $url = AssistantSettings::getBaseUrl() . '/chat/completions';
        $ch = curl_init($url);
        if ($ch === false) {
            return null;
        }
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => AssistantSettings::buildAuthHeaders(),
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
            CURLOPT_TIMEOUT => AssistantSettings::llmTimeoutSeconds(),
            CURLOPT_CONNECTTIMEOUT => 12,
        ]);
        $body = curl_exec($ch);
        $errno = curl_errno($ch);
        $http = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if ($errno !== 0 || $http < 200 || $http >= 300 || !is_string($body) || $body === '') {
            error_log('AssistantArticleResearch LLM HTTP ' . $http . ' errno=' . $errno);
            return null;
        }
        $decoded = json_decode($body, true);
        $content = $decoded['choices'][0]['message']['content'] ?? null;
        if (!is_string($content) || trim($content) === '') {
            return null;
        }
        $content = trim($content);
        if (str_starts_with($content, '```')) {
            $content = preg_replace('/^```(?:json)?\s*/i', '', $content) ?? $content;
            $content = preg_replace('/\s*```$/', '', $content) ?? $content;
        }
        $parsed = json_decode($content, true);
        return is_array($parsed) ? $parsed : null;
    }

    private static function getMeta(string $key): string
    {
        if (!function_exists('db') || !db()->tableExists('assistant_knowledge_meta')) {
            return (string) Settings::get('helix_' . $key, '');
        }
        $row = db()->fetchOne('SELECT meta_value FROM assistant_knowledge_meta WHERE meta_key = ?', [$key]);
        return $row ? (string) $row['meta_value'] : '';
    }

    private static function setMeta(string $key, string $value): void
    {
        if (!function_exists('db') || !db()->tableExists('assistant_knowledge_meta')) {
            require_once __DIR__ . '/../settings/settings.class.php';
            Settings::set('helix_' . $key, $value);
            return;
        }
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
