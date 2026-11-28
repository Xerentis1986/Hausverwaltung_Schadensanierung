<?php
declare(strict_types=1);

require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../field_app/field_app.class.php';

/**
 * Sync-Daten für die Mobile App (Bootstrap + Delta).
 */
class MobileSync {

    public static function serverTime(): string {
        return date('c');
    }

    /**
     * Initialer Datenpull nach Login.
     */
    public static function bootstrap(int $userId, string $role): array {
        $deployments = self::fetchDeployments($userId, $role, null);
        $projects = self::fetchProjects($userId, $role, null);

        $timeEntries = self::fetchTimeEntries($userId, $role, null, 60);
        $expenses = self::fetchExpenses($userId, $role, null, 60);
        $customers = self::fetchEntityList('customers', 80);
        $offers = self::fetchEntityList('offers', 50);

        return [
            'server_time' => self::serverTime(),
            'deployments' => $deployments,
            'projects' => $projects,
            'time_entries' => $timeEntries,
            'expenses' => $expenses,
            'customers' => $customers,
            'offers' => $offers,
            'counts' => [
                'deployments' => count($deployments),
                'projects' => count($projects),
                'time_entries' => count($timeEntries),
                'expenses' => count($expenses),
                'customers' => count($customers),
                'offers' => count($offers),
            ],
        ];
    }

    /**
     * Änderungen seit Timestamp (ISO 8601 oder MySQL-Datetime).
     */
    public static function delta(int $userId, string $role, ?string $since): array {
        $sinceSql = self::normalizeSince($since);

        return [
            'server_time' => self::serverTime(),
            'since' => $sinceSql,
            'deployments' => self::fetchDeployments($userId, $role, $sinceSql),
            'projects' => self::fetchProjects($userId, $role, $sinceSql),
            'time_entries' => self::fetchTimeEntries($userId, $role, $sinceSql),
            'expenses' => self::fetchExpenses($userId, $role, $sinceSql),
        ];
    }

    private static function normalizeSince(?string $since): ?string {
        if ($since === null || trim($since) === '') {
            return null;
        }
        $ts = strtotime($since);
        if ($ts === false) {
            return null;
        }
        return date('Y-m-d H:i:s', $ts);
    }

    private static function fetchDeployments(int $userId, string $role, ?string $since): array {
        if (!db()->tableExists('project_deployments')) {
            return [];
        }

        $sql = "SELECT d.id, d.deployment_date, d.project_id, d.customer_id, d.assigned_user_id,
                       d.tool_notes, d.material_notes, d.general_notes, d.updated_at,
                       p.project_number, p.name AS project_name,
                       c.company_name
                FROM project_deployments d
                LEFT JOIN projects p ON p.id = d.project_id
                LEFT JOIN customers c ON c.id = d.customer_id
                WHERE 1=1";
        $params = [];

        if (!FieldApp::seesAllRecords($role)) {
            if (FieldApp::usesDeploymentOnlyScope($role)) {
                $sql .= ' AND d.assigned_user_id = ?';
                $params[] = $userId;
            } else {
                $sql .= ' AND (d.assigned_user_id = ? OR p.manager_id = ?)';
                $params[] = $userId;
                $params[] = $userId;
            }
        }

        if ($since !== null) {
            $sql .= ' AND d.updated_at >= ?';
            $params[] = $since;
        } else {
            $sql .= ' AND d.deployment_date >= DATE_SUB(CURDATE(), INTERVAL 90 DAY)';
        }

        $sql .= ' ORDER BY d.deployment_date DESC, d.id DESC LIMIT 500';

        return db()->fetchAll($sql, $params);
    }

    private static function fetchProjects(int $userId, string $role, ?string $since): array {
        if (!db()->tableExists('projects')) {
            return [];
        }

        $where = FieldApp::seesAllRecords($role) ? '1=1' : (
            FieldApp::usesDeploymentOnlyScope($role)
                ? "EXISTS (SELECT 1 FROM project_deployments d WHERE d.project_id = p.id AND d.assigned_user_id = ?)"
                : "(p.manager_id = ? OR EXISTS (SELECT 1 FROM project_deployments d WHERE d.project_id = p.id AND d.assigned_user_id = ?))"
        );

        $sql = "SELECT p.id, p.project_number, p.name, p.status, p.project_address, p.updated_at,
                       c.company_name
                FROM projects p
                LEFT JOIN customers c ON c.id = p.customer_id
                WHERE {$where}";
        $params = FieldApp::seesAllRecords($role) ? [] : (
            FieldApp::usesDeploymentOnlyScope($role) ? [$userId] : [$userId, $userId]
        );

        if ($since !== null) {
            $sql .= ' AND p.updated_at >= ?';
            $params[] = $since;
        }

        $sql .= ' ORDER BY p.updated_at DESC LIMIT 300';

        return db()->fetchAll($sql, $params);
    }

    private static function fetchTimeEntries(int $userId, string $role, ?string $since, int $limit = 200): array {
        if (!db()->tableExists('time_tracking')) {
            return [];
        }

        $sql = "SELECT t.id, t.project_id, t.user_id, t.description, t.start_time, t.end_time,
                       t.duration_minutes, t.hourly_rate, t.created_at
                FROM time_tracking t
                WHERE 1=1";
        $params = [];

        if ($since !== null) {
            $sql .= ' AND t.start_time >= ?';
            $params[] = $since;
        } else {
            $sql .= ' AND t.start_time >= DATE_SUB(NOW(), INTERVAL 90 DAY)';
        }

        if (!FieldApp::seesAllRecords($role)) {
            $sql .= ' AND t.user_id = ?';
            $params[] = $userId;
        }

        $sql .= ' ORDER BY t.start_time DESC LIMIT ' . max(1, min($limit, 500));

        return db()->fetchAll($sql, $params);
    }

    private static function fetchExpenses(int $userId, string $role, ?string $since, int $limit = 200): array {
        if (!db()->tableExists('expenses')) {
            return [];
        }

        $sql = "SELECT e.id, e.expense_number, e.expense_date, e.project_id, e.total_amount,
                       e.status, e.description, e.updated_at
                FROM expenses e
                WHERE 1=1";
        $params = [];

        if ($since !== null) {
            $sql .= ' AND e.updated_at >= ?';
            $params[] = $since;
        } else {
            $sql .= ' AND e.expense_date >= DATE_SUB(CURDATE(), INTERVAL 90 DAY)';
        }

        if (!FieldApp::seesAllRecords($role)) {
            $sql .= ' AND e.user_id = ?';
            $params[] = $userId;
        }

        $sql .= ' ORDER BY e.updated_at DESC LIMIT ' . max(1, min($limit, 500));

        return db()->fetchAll($sql, $params);
    }

    private static function fetchEntityList(string $table, int $limit): array {
        if (!db()->tableExists($table)) {
            return [];
        }
        $allowed = ['customers', 'offers', 'orders', 'invoices', 'articles'];
        if (!in_array($table, $allowed, true)) {
            return [];
        }
        return db()->fetchAll("SELECT * FROM {$table} ORDER BY id DESC LIMIT " . max(1, min($limit, 200)));
    }
}
