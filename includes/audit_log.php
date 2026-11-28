<?php
/**
 * Leichtes Audit-Protokoll für Datenschutz/MFA. Keine Secrets.
 */
declare(strict_types=1);

class AuditLog
{
    public const LOGIN = 'login';
    public const CREATE = 'create';
    public const UPDATE = 'update';
    public const DELETE = 'delete';

    public static function record(string $action, string $entityType, $entityId, array $changes = [], array $meta = []): void
    {
        if (!function_exists('db')) {
            return;
        }
        try {
            if (!db()->tableExists('system_diag_actions')) {
                return;
            }
            $user = class_exists('Auth') ? Auth::getCurrentUser() : null;
            $row = [
                'user_id' => $user['id'] ?? ($_SESSION['user_id'] ?? null),
                'username' => isset($user['username']) ? substr((string) $user['username'], 0, 50) : ($_SESSION['username'] ?? null),
                'module' => substr((string) ($meta['module'] ?? $entityType), 0, 80),
                'action' => substr($action, 0, 80),
                'entity_id' => $entityId !== null && $entityId !== '' ? substr((string) $entityId, 0, 40) : null,
                'event_type' => 'audit',
                'url' => substr((string) ($_SERVER['REQUEST_URI'] ?? ''), 0, 500),
            ];
            unset($changes);
            db()->insert('system_diag_actions', $row);
        } catch (Throwable $e) {
            // Audit darf den Request nicht unterbrechen
        }
    }

    public static function prune(): void
    {
        $days = self::retentionDays();
        try {
            if (!function_exists('db') || !db()->tableExists('system_diag_actions')) {
                return;
            }
            $cut = date('Y-m-d H:i:s', time() - ($days * 86400));
            db()->query("DELETE FROM system_diag_actions WHERE event_type = 'audit' AND created_at < ?", [$cut]);
        } catch (Throwable $e) {
            // ignore
        }
    }

    public static function retentionDays(): int
    {
        $days = 365;
        try {
            if (class_exists('Settings')) {
                $days = max(30, min(730, (int) Settings::get('gdpr_diag_retention_days', '365')));
            }
        } catch (Throwable $e) {
            $days = 365;
        }
        return $days;
    }
}
