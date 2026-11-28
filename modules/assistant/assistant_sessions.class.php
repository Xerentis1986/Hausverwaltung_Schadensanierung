<?php
/**
 * Helix – persistente Chat-Sessions (Gedächtnis über Folgefragen)
 */
declare(strict_types=1);

require_once __DIR__ . '/../../db/database.php';

class AssistantSessions
{
    public const CONTEXT_MESSAGES = 24;
    public const LIST_LIMIT = 30;
    public const TITLE_MAX = 80;

    public static function tablesReady(): bool
    {
        return function_exists('db')
            && db()->tableExists('assistant_sessions')
            && db()->tableExists('assistant_messages');
    }

    public static function currentUserId(): int
    {
        return (int) ($_SESSION['user_id'] ?? 0);
    }

    /**
     * Session laden oder neu anlegen. Fremde Sessions → neue.
     */
    public static function ensure(?int $sessionId = null, ?string $title = null): ?array
    {
        if (!self::tablesReady()) {
            return null;
        }
        $uid = self::currentUserId();
        if ($uid <= 0) {
            return null;
        }
        if ($sessionId !== null && $sessionId > 0) {
            $row = self::getOwned($sessionId, $uid);
            if ($row) {
                return $row;
            }
        }
        return self::create($uid, $title);
    }

    public static function create(int $userId, ?string $title = null): ?array
    {
        if (!self::tablesReady() || $userId <= 0) {
            return null;
        }
        $now = date('Y-m-d H:i:s');
        $t = trim((string) $title);
        if ($t === '') {
            $t = 'Neue Unterhaltung';
        }
        $id = (int) db()->insert('assistant_sessions', [
            'user_id' => $userId,
            'title' => mb_substr($t, 0, self::TITLE_MAX),
            'status' => 'active',
            'meta_json' => '{}',
            'last_message_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        return self::getOwned($id, $userId);
    }

    /** @return array<string,mixed>|null */
    public static function getOwned(int $sessionId, ?int $userId = null): ?array
    {
        if (!self::tablesReady() || $sessionId <= 0) {
            return null;
        }
        $uid = $userId ?? self::currentUserId();
        $row = db()->fetchOne(
            'SELECT * FROM assistant_sessions WHERE id = ? AND user_id = ? AND status <> ? LIMIT 1',
            [$sessionId, $uid, 'deleted']
        );
        return $row ?: null;
    }

    /**
     * @return list<array<string,mixed>>
     */
    public static function listForUser(?int $userId = null, int $limit = self::LIST_LIMIT): array
    {
        if (!self::tablesReady()) {
            return [];
        }
        $uid = $userId ?? self::currentUserId();
        if ($uid <= 0) {
            return [];
        }
        $lim = max(1, min(100, $limit));
        return db()->fetchAll(
            "SELECT id, title, status, last_message_at, created_at, updated_at
             FROM assistant_sessions
             WHERE user_id = ? AND status <> 'deleted'
             ORDER BY COALESCE(last_message_at, updated_at) DESC
             LIMIT {$lim}",
            [$uid]
        );
    }

    /**
     * @param array<string,mixed>|null $meta
     */
    public static function addMessage(
        int $sessionId,
        string $role,
        string $content,
        ?array $meta = null,
        string $intent = '',
        ?string $confirmToken = null,
        string $status = 'ok'
    ): ?int {
        if (!self::tablesReady() || $sessionId <= 0) {
            return null;
        }
        $uid = self::currentUserId() ?: null;
        $role = in_array($role, ['user', 'assistant', 'system', 'tool'], true) ? $role : 'assistant';
        $now = date('Y-m-d H:i:s');
        $data = [
            'session_id' => $sessionId,
            'user_id' => $uid,
            'role' => $role,
            'content' => mb_substr($content, 0, 8000),
            'intent' => $intent !== '' ? mb_substr($intent, 0, 64) : null,
            'confirm_token' => $confirmToken,
            'status' => mb_substr($status, 0, 32),
            'created_at' => $now,
        ];
        if (db()->columnExists('assistant_messages', 'meta_json')) {
            $data['meta_json'] = $meta !== null
                ? (json_encode($meta, JSON_UNESCAPED_UNICODE) ?: '{}')
                : null;
        }
        $id = (int) db()->insert('assistant_messages', $data);
        db()->update('assistant_sessions', [
            'last_message_at' => $now,
            'updated_at' => $now,
        ], 'id = ?', [$sessionId]);

        // Auto-Titel aus erster User-Nachricht
        if ($role === 'user') {
            $sess = db()->fetchOne('SELECT title, created_at FROM assistant_sessions WHERE id = ?', [$sessionId]);
            if ($sess && ((string) ($sess['title'] ?? '') === 'Neue Unterhaltung' || trim((string) ($sess['title'] ?? '')) === '')) {
                $auto = self::makeTitle($content);
                if ($auto !== '') {
                    db()->update('assistant_sessions', ['title' => $auto, 'updated_at' => $now], 'id = ?', [$sessionId]);
                }
            }
        }
        return $id > 0 ? $id : null;
    }

    /**
     * Letzte N Nachrichten als LLM-History (user/assistant).
     *
     * @return list<array{role:string,content:string}>
     */
    public static function getHistory(int $sessionId, int $limit = self::CONTEXT_MESSAGES): array
    {
        if (!self::tablesReady() || $sessionId <= 0) {
            return [];
        }
        $lim = max(2, min(60, $limit));
        $rows = db()->fetchAll(
            "SELECT role, content FROM assistant_messages
             WHERE session_id = ? AND role IN ('user','assistant')
             ORDER BY id DESC
             LIMIT {$lim}",
            [$sessionId]
        );
        $rows = array_reverse($rows);
        $out = [];
        foreach ($rows as $r) {
            $c = trim((string) ($r['content'] ?? ''));
            if ($c === '') {
                continue;
            }
            $out[] = [
                'role' => ($r['role'] ?? '') === 'assistant' ? 'assistant' : 'user',
                'content' => $c,
            ];
        }
        return $out;
    }

    /**
     * @return list<array<string,mixed>>
     */
    public static function getMessages(int $sessionId, int $limit = 100): array
    {
        if (!self::tablesReady() || $sessionId <= 0) {
            return [];
        }
        $lim = max(1, min(200, $limit));
        $uid = self::currentUserId();
        if (!self::getOwned($sessionId, $uid)) {
            return [];
        }
        return db()->fetchAll(
            "SELECT id, role, content, intent, status, meta_json, created_at
             FROM assistant_messages
             WHERE session_id = ?
             ORDER BY id ASC
             LIMIT {$lim}",
            [$sessionId]
        );
    }

    public static function rename(int $sessionId, string $title): bool
    {
        $row = self::getOwned($sessionId);
        if (!$row) {
            return false;
        }
        $t = mb_substr(trim($title), 0, self::TITLE_MAX);
        if ($t === '') {
            return false;
        }
        db()->update('assistant_sessions', [
            'title' => $t,
            'updated_at' => date('Y-m-d H:i:s'),
        ], 'id = ?', [$sessionId]);
        return true;
    }

    public static function delete(int $sessionId): bool
    {
        $row = self::getOwned($sessionId);
        if (!$row) {
            return false;
        }
        db()->update('assistant_sessions', [
            'status' => 'deleted',
            'updated_at' => date('Y-m-d H:i:s'),
        ], 'id = ?', [$sessionId]);
        return true;
    }

    /** @return array<string,mixed> */
    public static function getMeta(int $sessionId): array
    {
        $row = self::getOwned($sessionId);
        if (!$row) {
            return [];
        }
        $decoded = json_decode((string) ($row['meta_json'] ?? '{}'), true);
        return is_array($decoded) ? $decoded : [];
    }

    /** @param array<string,mixed> $meta */
    public static function setMeta(int $sessionId, array $meta): void
    {
        if (!self::getOwned($sessionId)) {
            return;
        }
        db()->update('assistant_sessions', [
            'meta_json' => json_encode($meta, JSON_UNESCAPED_UNICODE) ?: '{}',
            'updated_at' => date('Y-m-d H:i:s'),
        ], 'id = ?', [$sessionId]);
    }

    /** @param array<string,mixed> $patch */
    public static function patchMeta(int $sessionId, array $patch): void
    {
        $meta = self::getMeta($sessionId);
        foreach ($patch as $k => $v) {
            if ($v === null) {
                unset($meta[$k]);
            } else {
                $meta[$k] = $v;
            }
        }
        self::setMeta($sessionId, $meta);
    }

    private static function makeTitle(string $content): string
    {
        $t = preg_replace('/\s+/u', ' ', trim($content)) ?? '';
        $t = mb_substr($t, 0, self::TITLE_MAX);
        return $t;
    }
}
