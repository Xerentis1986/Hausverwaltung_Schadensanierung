<?php
/**
 * Selbstweiterentwicklung: Erfolgsmetriken, Gewichte, Playbook-Snippets
 */
declare(strict_types=1);

require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/assistant_memory.class.php';

class AssistantLearning
{
    public static function tablesReady(): bool
    {
        return function_exists('db') && db()->tableExists('assistant_learning_stats');
    }

    /**
     * Vorschlag bestätigt → Gewicht hoch.
     */
    public static function recordAccept(string $patternKey, string $kind = 'suggestion', ?array $meta = null): void
    {
        self::bump($patternKey, $kind, 1, 0, $meta);
        self::maybeSavePlaybook($patternKey, $meta, true);
    }

    /**
     * Vorschlag abgelehnt / korrigiert → Downvote.
     */
    public static function recordReject(string $patternKey, string $kind = 'suggestion', ?array $meta = null): void
    {
        self::bump($patternKey, $kind, 0, 1, $meta);
    }

    /**
     * Relatives Gewicht 0.1–3.0 für Ranking.
     */
    public static function weightFor(string $patternKey, string $kind = 'suggestion'): float
    {
        if (!self::tablesReady()) {
            return 1.0;
        }
        $row = db()->fetchOne(
            'SELECT accepts, rejects FROM assistant_learning_stats WHERE pattern_key = ? AND kind = ?',
            [mb_substr($patternKey, 0, 240), mb_substr($kind, 0, 40)]
        );
        if (!$row) {
            return 1.0;
        }
        $a = (int) ($row['accepts'] ?? 0);
        $r = (int) ($row['rejects'] ?? 0);
        $score = ($a + 1) / ($r + 1);
        return max(0.1, min(3.0, $score));
    }

    /**
     * @return list<array<string,mixed>>
     */
    public static function topPlaybooks(int $limit = 8): array
    {
        if (!db()->tableExists('assistant_playbooks')) {
            return [];
        }
        return db()->fetchAll(
            'SELECT * FROM assistant_playbooks WHERE is_active = 1 ORDER BY success_count DESC, updated_at DESC LIMIT '
            . max(1, min(30, $limit))
        );
    }

    /**
     * Playbook-Text für System-Prompt (gelerntes Verhalten).
     */
    public static function playbookPromptBlock(int $limit = 6): string
    {
        $rows = self::topPlaybooks($limit);
        if ($rows === []) {
            return '';
        }
        $lines = ['Gelernte erfolgreiche Verhaltensmuster (Playbooks):'];
        foreach ($rows as $r) {
            $lines[] = '- ' . trim((string) ($r['title'] ?? '')) . ': ' . trim((string) ($r['snippet'] ?? ''));
        }
        return implode("\n", $lines);
    }

    /**
     * @return array{accepts:int,rejects:int,playbooks:int}
     */
    public static function getOverview(): array
    {
        $accepts = 0;
        $rejects = 0;
        if (self::tablesReady()) {
            $row = db()->fetchOne('SELECT COALESCE(SUM(accepts),0) AS a, COALESCE(SUM(rejects),0) AS r FROM assistant_learning_stats');
            $accepts = (int) ($row['a'] ?? 0);
            $rejects = (int) ($row['r'] ?? 0);
        }
        $playbooks = 0;
        if (db()->tableExists('assistant_playbooks')) {
            $playbooks = (int) (db()->fetchOne('SELECT COUNT(*) AS c FROM assistant_playbooks WHERE is_active = 1')['c'] ?? 0);
        }
        return ['accepts' => $accepts, 'rejects' => $rejects, 'playbooks' => $playbooks];
    }

    /** @param array<string,mixed>|null $meta */
    private static function bump(string $patternKey, string $kind, int $addAccept, int $addReject, ?array $meta): void
    {
        if (!self::tablesReady()) {
            return;
        }
        $key = mb_substr(AssistantMemory::normalizeKey($patternKey) ?: $patternKey, 0, 240);
        $kind = mb_substr($kind, 0, 40);
        $existing = db()->fetchOne(
            'SELECT id, accepts, rejects FROM assistant_learning_stats WHERE pattern_key = ? AND kind = ?',
            [$key, $kind]
        );
        $now = date('Y-m-d H:i:s');
        if ($existing) {
            db()->update('assistant_learning_stats', [
                'accepts' => (int) $existing['accepts'] + $addAccept,
                'rejects' => (int) $existing['rejects'] + $addReject,
                'meta_json' => $meta ? (json_encode($meta, JSON_UNESCAPED_UNICODE) ?: null) : null,
                'updated_at' => $now,
            ], 'id = ?', [(int) $existing['id']]);
        } else {
            db()->insert('assistant_learning_stats', [
                'pattern_key' => $key,
                'kind' => $kind,
                'accepts' => $addAccept,
                'rejects' => $addReject,
                'meta_json' => $meta ? (json_encode($meta, JSON_UNESCAPED_UNICODE) ?: null) : null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    /** @param array<string,mixed>|null $meta */
    private static function maybeSavePlaybook(string $patternKey, ?array $meta, bool $success): void
    {
        if (!$success || !db()->tableExists('assistant_playbooks')) {
            return;
        }
        $w = self::weightFor($patternKey, 'suggestion');
        if ($w < 1.5) {
            return;
        }
        $title = mb_substr((string) ($meta['title'] ?? $patternKey), 0, 120);
        $snippet = mb_substr((string) ($meta['snippet'] ?? (
            'Bei ähnlicher Anfrage zuerst gelernte Mappings, dann historische Belegsets, dann Artikelsuche nutzen. '
            . 'Bestätigte Artikelsets priorisieren.'
        )), 0, 500);
        $key = mb_substr(AssistantMemory::normalizeKey($patternKey) ?: $patternKey, 0, 240);
        $existing = db()->fetchOne('SELECT id, success_count FROM assistant_playbooks WHERE pattern_key = ?', [$key]);
        $now = date('Y-m-d H:i:s');
        if ($existing) {
            db()->update('assistant_playbooks', [
                'title' => $title !== '' ? $title : (string) $existing['id'],
                'snippet' => $snippet,
                'success_count' => (int) $existing['success_count'] + 1,
                'updated_at' => $now,
                'is_active' => 1,
            ], 'id = ?', [(int) $existing['id']]);
        } else {
            db()->insert('assistant_playbooks', [
                'pattern_key' => $key,
                'title' => $title !== '' ? $title : $key,
                'snippet' => $snippet,
                'success_count' => 1,
                'is_active' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }
}
