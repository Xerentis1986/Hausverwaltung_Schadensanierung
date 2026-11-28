<?php
declare(strict_types=1);

require_once __DIR__ . '/../../db/database.php';

/**
 * Field App – Filter und Zugriffsprüfungen für Monteure.
 */
class FieldApp {

    /** Admin und Manager sehen alle Datensätze. */
    public static function seesAllRecords(string $role): bool {
        return in_array($role, ['admin', 'manager'], true);
    }

    /**
     * Monteure sehen nur Projekte/Einsätze mit direkter Zuweisung (kein Projektleiter-Zugriff).
     */
    public static function usesDeploymentOnlyScope(string $role): bool {
        return $role === 'monteur';
    }

    private static function projectAccessSql(string $role, string $tableAlias = 'p'): string {
        if (self::seesAllRecords($role)) {
            return '1=1';
        }
        if (self::usesDeploymentOnlyScope($role)) {
            if (!db()->tableExists('project_deployments')) {
                return '0=1';
            }
            return "EXISTS (
                SELECT 1 FROM project_deployments d
                WHERE d.project_id = {$tableAlias}.id AND d.assigned_user_id = ?
            )";
        }
        $deploymentClause = db()->tableExists('project_deployments')
            ? "OR EXISTS (
                SELECT 1 FROM project_deployments d
                WHERE d.project_id = {$tableAlias}.id AND d.assigned_user_id = ?
              )"
            : '';
        return "({$tableAlias}.manager_id = ? {$deploymentClause})";
    }

    private static function bindProjectAccessParams(string $role, int $userId, array $params = []): array {
        if (self::seesAllRecords($role)) {
            return $params;
        }
        $params[] = $userId;
        if (!self::usesDeploymentOnlyScope($role) && db()->tableExists('project_deployments')) {
            $params[] = $userId;
        }
        return $params;
    }

    public static function userCanAccessProject(int $userId, string $role, int $projectId): bool {
        if ($projectId <= 0) {
            return false;
        }
        if (self::seesAllRecords($role)) {
            return (bool) db()->fetchOne('SELECT id FROM projects WHERE id = ?', [$projectId]);
        }
        return (bool) self::getProjectAccessRow($userId, $role, $projectId);
    }

    public static function userCanAccessCustomer(int $userId, string $role, int $customerId): bool {
        if ($customerId <= 0) {
            return false;
        }
        if (self::seesAllRecords($role)) {
            return (bool) db()->fetchOne('SELECT id FROM customers WHERE id = ?', [$customerId]);
        }
        return (bool) self::getCustomerAccessRow($userId, $role, $customerId);
    }

    private static function getProjectAccessRow(int $userId, string $role, int $projectId): ?array {
        $where = self::projectAccessSql($role, 'p');
        $params = self::bindProjectAccessParams($role, $userId, [$projectId]);
        return db()->fetchOne(
            "SELECT p.id FROM projects p WHERE p.id = ? AND {$where} LIMIT 1",
            $params
        ) ?: null;
    }

    private static function getCustomerAccessRow(int $userId, string $role, int $customerId): ?array {
        if (self::usesDeploymentOnlyScope($role)) {
            if (!db()->tableExists('projects')) {
                return null;
            }
            $projectWhere = self::projectAccessSql($role, 'p');
            $params = self::bindProjectAccessParams($role, $userId, [$customerId]);
            return db()->fetchOne(
                "SELECT c.id FROM customers c
                 WHERE c.id = ?
                   AND EXISTS (
                        SELECT 1 FROM projects p
                        WHERE p.customer_id = c.id AND {$projectWhere}
                   )
                 LIMIT 1",
                $params
            ) ?: null;
        }

        $projectClause = db()->tableExists('projects')
            ? 'OR EXISTS (
                SELECT 1 FROM projects p
                WHERE p.customer_id = c.id
                  AND (
                        p.manager_id = ?
                        ' . (db()->tableExists('project_deployments')
                ? 'OR EXISTS (
                            SELECT 1 FROM project_deployments d
                            WHERE d.project_id = p.id AND d.assigned_user_id = ?
                          )'
                : '') . '
                  )
              )'
            : '';
        $params = [$customerId, $userId];
        if ($projectClause !== '') {
            $params[] = $userId;
            if (db()->tableExists('project_deployments')) {
                $params[] = $userId;
            }
        }
        return db()->fetchOne(
            "SELECT c.id
             FROM customers c
             WHERE c.id = ?
               AND (
                    c.assigned_to = ?
                    {$projectClause}
               )
             LIMIT 1",
            $params
        ) ?: null;
    }

    /**
     * @return list<array<string,mixed>>
     */
    public static function getProjectsForUser(int $userId, string $role, ?string $search = null): array {
        $params = [];
        $where = "p.status NOT IN ('cancelled')";
        if (!self::seesAllRecords($role)) {
            $where .= ' AND ' . self::projectAccessSql($role, 'p');
            $params = self::bindProjectAccessParams($role, $userId, $params);
        }
        if ($search !== null && trim($search) !== '') {
            $like = '%' . trim($search) . '%';
            $where .= ' AND (p.project_number LIKE ? OR p.name LIKE ? OR c.company_name LIKE ? OR c.first_name LIKE ? OR c.last_name LIKE ?)';
            array_push($params, $like, $like, $like, $like, $like);
        }
        return db()->fetchAll(
            "SELECT DISTINCT p.id, p.project_number, p.name, p.status, p.start_date, p.end_date,
                    p.project_address, p.customer_id, p.hourly_rate,
                    c.company_name, c.first_name, c.last_name
             FROM projects p
             INNER JOIN customers c ON c.id = p.customer_id
             WHERE {$where}
             ORDER BY p.project_number DESC, p.name ASC",
            $params
        );
    }

    /**
     * @return list<array<string,mixed>>
     */
    public static function getCustomersForUser(int $userId, string $role, ?string $search = null): array {
        $params = [];
        $where = "c.status != 'inactive'";
        if (!self::seesAllRecords($role)) {
            if (self::usesDeploymentOnlyScope($role)) {
                if (!db()->tableExists('projects')) {
                    $where .= ' AND 0=1';
                } else {
                    $projectWhere = self::projectAccessSql($role, 'p');
                    $where .= " AND EXISTS (
                        SELECT 1 FROM projects p
                        WHERE p.customer_id = c.id AND {$projectWhere}
                    )";
                    $params = self::bindProjectAccessParams($role, $userId, $params);
                }
            } else {
                $deploymentExists = db()->tableExists('project_deployments')
                    ? 'OR EXISTS (
                            SELECT 1 FROM project_deployments d
                            WHERE d.project_id = p.id AND d.assigned_user_id = ?
                          )'
                    : '';
                $where .= " AND (
                    c.assigned_to = ?
                    OR EXISTS (
                        SELECT 1 FROM projects p
                        WHERE p.customer_id = c.id
                          AND (p.manager_id = ? {$deploymentExists})
                    )
                )";
                $params[] = $userId;
                $params[] = $userId;
                if ($deploymentExists !== '') {
                    $params[] = $userId;
                }
            }
        }
        if ($search !== null && trim($search) !== '') {
            $like = '%' . trim($search) . '%';
            $where .= ' AND (c.company_name LIKE ? OR c.first_name LIKE ? OR c.last_name LIKE ? OR c.email LIKE ? OR c.customer_number LIKE ? OR c.city LIKE ?)';
            array_push($params, $like, $like, $like, $like, $like, $like);
        }
        return db()->fetchAll(
            "SELECT DISTINCT c.id, c.customer_number, c.company_name, c.salutation,
                    c.first_name, c.last_name, c.email, c.phone, c.mobile, c.city, c.status
             FROM customers c
             WHERE {$where}
             ORDER BY c.company_name ASC, c.last_name ASC, c.first_name ASC",
            $params
        );
    }

    public static function customerDisplayName(array $row): string {
        $company = trim((string) ($row['company_name'] ?? ''));
        if ($company !== '') {
            return $company;
        }
        return trim((string) ($row['first_name'] ?? '') . ' ' . (string) ($row['last_name'] ?? ''));
    }

    public static function projectDisplayName(array $row): string {
        return trim((string) ($row['project_number'] ?? '') . ' ' . (string) ($row['name'] ?? ''));
    }

    /**
     * Projekte für Zeiterfassung (nur zugängliche Projekte).
     *
     * @return list<array<string,mixed>>
     */
    public static function getProjectsForTimeEntry(int $userId, string $role): array {
        return self::getProjectsForUser($userId, $role);
    }

    /**
     * Letzte Zeiteinträge – nur Einträge zu zugänglichen Projekten (oder ohne Projekt).
     *
     * @return list<array<string,mixed>>
     */
    public static function getUserRecentTimeEntries(int $userId, string $role, int $limit = 15): array {
        $limit = max(1, min(50, $limit));
        if (self::seesAllRecords($role)) {
            return db()->fetchAll(
                "SELECT t.*, p.project_number, p.name AS project_name
                 FROM time_tracking t
                 LEFT JOIN projects p ON t.project_id = p.id
                 WHERE t.user_id = ?
                 ORDER BY t.start_time DESC
                 LIMIT {$limit}",
                [$userId]
            );
        }
        $accessible = self::getProjectsForUser($userId, $role);
        $projectIds = array_values(array_filter(array_map(static function (array $p): int {
            return (int) ($p['id'] ?? 0);
        }, $accessible)));
        if ($projectIds === []) {
            return db()->fetchAll(
                "SELECT t.*, p.project_number, p.name AS project_name
                 FROM time_tracking t
                 LEFT JOIN projects p ON t.project_id = p.id
                 WHERE t.user_id = ? AND (t.project_id IS NULL OR t.project_id = 0)
                 ORDER BY t.start_time DESC
                 LIMIT {$limit}",
                [$userId]
            );
        }
        $placeholders = implode(',', array_fill(0, count($projectIds), '?'));
        $params = array_merge([$userId], $projectIds);
        return db()->fetchAll(
            "SELECT t.*, p.project_number, p.name AS project_name
             FROM time_tracking t
             LEFT JOIN projects p ON t.project_id = p.id
             WHERE t.user_id = ?
               AND (t.project_id IS NULL OR t.project_id = 0 OR t.project_id IN ({$placeholders}))
             ORDER BY t.start_time DESC
             LIMIT {$limit}",
            $params
        );
    }

    /**
     * Ausgaben des Benutzers zu zugänglichen Projekten.
     *
     * @return list<array<string,mixed>>
     */
    public static function getExpensesForUser(int $userId, string $role, int $limit = 30): array {
        if (!db()->tableExists('expenses')) {
            return [];
        }
        $limit = max(1, min(100, $limit));
        if (self::seesAllRecords($role)) {
            return db()->fetchAll(
                "SELECT e.*, p.project_number, p.name AS project_name
                 FROM expenses e
                 LEFT JOIN projects p ON e.project_id = p.id
                 WHERE e.user_id = ?
                 ORDER BY e.expense_date DESC, e.id DESC
                 LIMIT {$limit}",
                [$userId]
            );
        }
        $accessible = self::getProjectsForUser($userId, $role);
        $projectIds = array_values(array_filter(array_map(static function (array $p): int {
            return (int) ($p['id'] ?? 0);
        }, $accessible)));
        if ($projectIds === []) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($projectIds), '?'));
        $params = array_merge([$userId], $projectIds);
        return db()->fetchAll(
            "SELECT e.*, p.project_number, p.name AS project_name
             FROM expenses e
             LEFT JOIN projects p ON e.project_id = p.id
             WHERE e.user_id = ? AND e.project_id IN ({$placeholders})
             ORDER BY e.expense_date DESC, e.id DESC
             LIMIT {$limit}",
            $params
        );
    }

    /**
     * Wartungs-Anlagen zu zugänglichen Projekten.
     *
     * @return list<array<string,mixed>>
     */
    public static function getEquipmentForUser(int $userId, string $role, ?string $search = null): array {
        if (!db()->tableExists('equipment')) {
            return [];
        }
        require_once __DIR__ . '/../maintenance/maintenance.class.php';
        $projects = self::getProjectsForUser($userId, $role, $search);
        $items = [];
        foreach ($projects as $project) {
            $projectId = (int) ($project['id'] ?? 0);
            if ($projectId <= 0) {
                continue;
            }
            $filters = ['project_id' => $projectId];
            if ($search !== null && trim($search) !== '') {
                $filters['search'] = trim($search);
            }
            if (!db()->columnExists('equipment', 'project_id')) {
                $filters = ['customer_id' => (int) ($project['customer_id'] ?? 0)];
                if ($filters['customer_id'] <= 0) {
                    continue;
                }
            }
            foreach (MaintenanceManager::getAllEquipment($filters, 50, 0) as $row) {
                $row['project_label'] = self::projectDisplayName($project);
                $row['project_id'] = $projectId;
                $items[(int) ($row['id'] ?? 0)] = $row;
            }
        }
        return array_values($items);
    }

    public static function userCanAccessEquipment(int $userId, string $role, int $equipmentId): bool {
        if ($equipmentId <= 0) {
            return false;
        }
        require_once __DIR__ . '/../maintenance/maintenance.class.php';
        $equipment = MaintenanceManager::getEquipmentById($equipmentId);
        if (!$equipment) {
            return false;
        }
        $projectId = (int) ($equipment['project_id'] ?? 0);
        if ($projectId > 0) {
            return self::userCanAccessProject($userId, $role, $projectId);
        }
        $customerId = (int) ($equipment['customer_id'] ?? 0);
        return $customerId > 0 && self::userCanAccessCustomer($userId, $role, $customerId);
    }

    public static function scopeHint(string $role): string {
        if (self::seesAllRecords($role)) {
            return 'Alle Projekte';
        }
        if (self::usesDeploymentOnlyScope($role)) {
            return 'Ihre zugewiesenen Einsätze und Projekte';
        }
        return 'Ihre zugewiesenen Projekte';
    }

    /**
     * Field-App-native Seiten (kein CRM-Sprung).
     *
     * @return list<array{id:string,label:string,icon:string,href:string,sort:int,modules:list<string>}>
     */
    public static function getFieldNativeTileDefinitions(): array {
        return [
            ['id' => 'time', 'label' => 'Zeiterfassung', 'icon' => 'time', 'href' => 'time.php', 'sort' => 10, 'modules' => ['field_app', 'projects']],
            ['id' => 'deployments', 'label' => 'Meine Einsätze', 'icon' => 'calendar', 'href' => 'deployments.php', 'sort' => 20, 'modules' => ['field_app']],
            ['id' => 'projects', 'label' => 'Projekte', 'icon' => 'construction', 'href' => 'projects.php', 'sort' => 30, 'modules' => ['projects']],
            ['id' => 'customers', 'label' => 'Kunden', 'icon' => 'customer', 'href' => 'customers.php', 'sort' => 40, 'modules' => ['customers']],
            ['id' => 'expenses', 'label' => 'Ausgaben', 'icon' => 'payment', 'href' => 'expenses.php', 'sort' => 50, 'modules' => ['expenses']],
            ['id' => 'maintenance', 'label' => 'Wartung', 'icon' => 'maintenance', 'href' => 'maintenance.php', 'sort' => 60, 'modules' => ['maintenance']],
            ['id' => 'work_report', 'label' => 'Arbeitsbericht', 'icon' => 'list', 'href' => '../sorglos24/work_report.php?field=1', 'sort' => 15, 'modules' => ['field_app', 'projects']],
            ['id' => 'drying_scan', 'label' => 'Gerät scannen', 'icon' => 'construction', 'href' => '../sorglos24/drying.php?field=1', 'sort' => 16, 'modules' => ['field_app', 'projects']],
            ['id' => 'absence', 'label' => 'Urlaub / Krank', 'icon' => 'calendar', 'href' => '../sorglos24/absences.php?field=1', 'sort' => 17, 'modules' => ['field_app', 'projects']],
        ];
    }

    private static function isAnyModuleEnabledForRole(array $moduleKeys, string $role): bool {
        foreach ($moduleKeys as $moduleKey) {
            if (self::isModuleEnabledForRole((string) $moduleKey, $role)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Field-App-Kacheln – nur native Seiten, kein CRM-Sprung.
     *
     * @return list<array{id:string,label:string,icon:string,href:string,sort:int}>
     */
    public static function getTilesForRole(string $role): array {
        $tiles = [];
        foreach (self::getFieldNativeTileDefinitions() as $def) {
            $modules = $def['modules'] ?? [];
            if ($modules === [] || !self::isAnyModuleEnabledForRole($modules, $role)) {
                continue;
            }
            $tiles[] = [
                'id' => (string) $def['id'],
                'label' => (string) $def['label'],
                'icon' => (string) $def['icon'],
                'href' => (string) $def['href'],
                'sort' => (int) ($def['sort'] ?? 100),
            ];
        }
        usort($tiles, static function (array $a, array $b): int {
            return ($a['sort'] ?? 0) <=> ($b['sort'] ?? 0);
        });
        return $tiles;
    }

    private static function isModuleEnabledForRole(string $moduleKey, string $role): bool {
        require_once __DIR__ . '/../settings/settings.class.php';
        require_once __DIR__ . '/../../includes/ModuleRollout.php';
        if (!ModuleRollout::canAccess($moduleKey)) {
            return false;
        }
        return Settings::isModuleEnabledForRole($moduleKey, $role);
    }
}
