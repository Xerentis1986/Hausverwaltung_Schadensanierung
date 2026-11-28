<?php
/**
 * Projekte Modul Klasse
 * CRM & ERP System
 */

require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../settings/settings.class.php';

class Project {
    
    public static function getAll($filters = [], $limit = 50, $offset = 0) {
        $sql = "SELECT p.*, c.company_name, c.first_name, c.last_name,
                       u.first_name as manager_first_name, u.last_name as manager_last_name
                FROM projects p 
                JOIN customers c ON p.customer_id = c.id 
                LEFT JOIN users u ON p.manager_id = u.id
                WHERE 1=1";
        $params = [];
        
        if (!empty($filters['status'])) {
            $sql .= " AND p.status = ?";
            $params[] = $filters['status'];
        }
        if (!empty($filters['damage_type']) && db()->columnExists('projects', 'damage_type')) {
            $sql .= " AND p.damage_type = ?";
            $params[] = $filters['damage_type'];
        }
        if (!empty($filters['customer_id'])) {
            $sql .= " AND (p.customer_id = ?";
            $params[] = (int) $filters['customer_id'];
            if (db()->tableExists('project_customers')) {
                $sql .= " OR EXISTS (SELECT 1 FROM project_customers pc WHERE pc.project_id = p.id AND pc.customer_id = ?)";
                $params[] = (int) $filters['customer_id'];
            }
            $sql .= ")";
        }
        if (!empty($filters['staff_id']) && db()->tableExists('project_members')) {
            $sql .= " AND EXISTS (SELECT 1 FROM project_members pm WHERE pm.project_id = p.id AND pm.user_id = ?)";
            $params[] = (int) $filters['staff_id'];
        }
        if (!empty($filters['milestone_id']) && db()->tableExists('project_status_flags')) {
            $sql .= " AND EXISTS (SELECT 1 FROM project_status_flags f WHERE f.project_id = p.id AND f.status_id = ?)";
            $params[] = (int) $filters['milestone_id'];
        }
        if (!empty($filters['q'])) {
            $like = '%' . $filters['q'] . '%';
            $sql .= " AND (p.project_number LIKE ? OR p.name LIKE ? OR p.description LIKE ?";
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            if (db()->columnExists('projects', 'short_description')) {
                $sql .= " OR p.short_description LIKE ?";
                $params[] = $like;
            }
            $sql .= ")";
        }
        
        $orderSql = (isset($filters['order_sql']) && is_string($filters['order_sql']) && $filters['order_sql'] !== '')
            ? $filters['order_sql']
            : 'p.created_at DESC';
        $sql .= " ORDER BY {$orderSql} LIMIT ? OFFSET ?";
        $params[] = $limit;
        $params[] = $offset;
        
        return db()->fetchAll($sql, $params);
    }
    
    public static function getById($id) {
        // Nur explizite Kunden-Spalten (kein c.*): sonst überschreiben id, notes, status, … das Projekt.
        return db()->fetchOne(
            "SELECT p.*,
                    c.company_name,
                    c.salutation,
                    c.first_name,
                    c.last_name,
                    c.email,
                    c.phone,
                    c.mobile,
                    c.fax,
                    c.street,
                    c.zip_code,
                    c.city,
                    c.country,
                    c.vat_id,
                    c.tax_number,
                    c.customer_number,
                    u.first_name AS manager_first_name,
                    u.last_name AS manager_last_name
             FROM projects p
             INNER JOIN customers c ON p.customer_id = c.id
             LEFT JOIN users u ON p.manager_id = u.id
             WHERE p.id = ?",
            [$id]
        );
    }
    
    public static function generateProjectNumber() {
        return Settings::generateCompactYearPrefixedNumber('projects', 'project_number', 'P');
    }
    
    public static function getTasks($projectId) {
        return db()->fetchAll(
            "SELECT t.*, u.first_name, u.last_name 
             FROM project_tasks t 
             LEFT JOIN users u ON t.assigned_to = u.id
             WHERE t.project_id = ? ORDER BY t.created_at DESC",
            [$projectId]
        );
    }
    
    public static function getTimeEntries($projectId) {
        return db()->fetchAll(
            "SELECT t.*, u.first_name, u.last_name 
             FROM time_tracking t 
             JOIN users u ON t.user_id = u.id
             WHERE t.project_id = ? ORDER BY t.start_time DESC",
            [$projectId]
        );
    }

    /**
     * Projekte für Dropdowns (Belege, Zeiterfassung, …) – alle außer storniert.
     *
     * @return list<array<string,mixed>>
     */
    public static function getProjectsForSelect(?int $includeProjectId = null): array {
        $rows = db()->fetchAll(
            "SELECT id, project_number, name, customer_id, status, hourly_rate
             FROM projects
             WHERE status NOT IN ('cancelled')
             ORDER BY name"
        );

        if ($includeProjectId !== null && $includeProjectId > 0) {
            $found = false;
            foreach ($rows as $row) {
                if ((int) ($row['id'] ?? 0) === $includeProjectId) {
                    $found = true;
                    break;
                }
            }
            if (!$found) {
                $extra = db()->fetchOne(
                    "SELECT id, project_number, name, customer_id, status, hourly_rate
                     FROM projects WHERE id = ?",
                    [$includeProjectId]
                );
                if ($extra) {
                    array_unshift($rows, $extra);
                }
            }
        }

        return $rows;
    }

    /**
     * @deprecated Alias – bitte getProjectsForSelect() verwenden
     */
    public static function getProjectsForTimeEntry(): array {
        return self::getProjectsForSelect();
    }

    /**
     * Letzte Zeiteinträge eines Benutzers (mit und ohne Projekt).
     *
     * @return list<array<string,mixed>>
     */
    public static function getUserRecentTimeEntries(int $userId, int $limit = 15): array {
        $limit = max(1, min(50, $limit));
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

    /**
     * Einsätze eines Monteurs im Datumsbereich.
     *
     * @return list<array<string,mixed>>
     */
    public static function getDeploymentsForUser(int $userId, string $fromDate, string $toDate): array {
        if (!db()->tableExists('project_deployments')) {
            return [];
        }
        $montageSelect = '';
        $montageJoin = '';
        if (db()->tableExists('montage_orders')) {
            $montageSelect = ', mo.id AS montage_order_id, mo.status AS montage_status';
            $montageJoin = ' LEFT JOIN montage_orders mo ON mo.deployment_id = d.id ';
        }
        return db()->fetchAll(
            "SELECT d.*,
                    p.project_number, p.name AS project_name,
                    c.company_name, c.first_name, c.last_name
                    {$montageSelect}
             FROM project_deployments d
             LEFT JOIN projects p ON d.project_id = p.id
             LEFT JOIN customers c ON d.customer_id = c.id
             {$montageJoin}
             WHERE d.assigned_user_id = ?
               AND d.deployment_date BETWEEN ? AND ?
             ORDER BY d.deployment_date ASC, d.id ASC",
            [$userId, $fromDate, $toDate]
        );
    }
    
    /**
     * Nachkalkulation: Material = Einkauf/Bestellungen (Tab „Material“),
     * Einnahmen = verbuchte Kundenrechnungen (Zahlungseingänge), Kosten = Material + Personal + genehmigte Ausgaben.
     */
    public static function calculateCosts($projectId) {
        $db = db();

        $material = $db->fetchOne(
            "SELECT COALESCE(SUM(total_amount), 0) as total FROM purchase_orders 
             WHERE project_id = ? AND status NOT IN ('draft', 'cancelled')",
            [$projectId]
        );

        $revenue = $db->fetchOne(
            "SELECT COALESCE(SUM(paid_amount), 0) as total FROM invoices 
             WHERE project_id = ? AND status != 'cancelled'",
            [$projectId]
        );

        $timeCosts = $db->fetchOne(
            "SELECT COALESCE(SUM((duration_minutes / 60) * hourly_rate), 0) as total 
             FROM time_tracking WHERE project_id = ? AND billable = 1",
            [$projectId]
        );

        $expenses = $db->fetchOne(
            "SELECT COALESCE(SUM(total_amount), 0) as total FROM expenses WHERE project_id = ? AND status = 'approved'",
            [$projectId]
        );

        $materialTotal = floatval($material['total'] ?? 0);
        $timeTotal = floatval($timeCosts['total'] ?? 0);
        $expenseTotal = floatval($expenses['total'] ?? 0);
        $revenueTotal = floatval($revenue['total'] ?? 0);
        $totalCost = $materialTotal + $timeTotal + $expenseTotal;

        return [
            'material' => $materialTotal,
            'revenue' => $revenueTotal,
            'time_costs' => $timeTotal,
            'expenses' => $expenseTotal,
            'total' => $totalCost,
            'result' => $revenueTotal - $totalCost,
            'invoices' => $revenueTotal
        ];
    }

    /**
     * Zeiteintrag anlegen (Dauer aus Start/Ende oder Minuten).
     * Projekt ist optional (allgemeine Arbeitszeit ohne Projektbezug).
     */
    public static function addTimeEntry(int $userId, array $data, ?int $projectId = null) {
        $db = db();

        $hourly = 0.0;
        if ($projectId !== null && $projectId > 0) {
            $project = $db->fetchOne('SELECT id, hourly_rate FROM projects WHERE id = ?', [$projectId]);
            if (!$project) {
                return ['success' => false, 'message' => 'Projekt nicht gefunden.'];
            }
            $hourly = floatval($project['hourly_rate'] ?? 0);
        }

        $start = trim($data['start_time'] ?? '');
        $end = trim($data['end_time'] ?? '');
        $durationMin = isset($data['duration_minutes']) ? (int)$data['duration_minutes'] : 0;

        if ($start === '') {
            return ['success' => false, 'message' => 'Startzeit erforderlich.'];
        }

        if ($durationMin <= 0 && $end !== '') {
            $durationMin = (int)round((strtotime($end) - strtotime($start)) / 60);
        }
        if ($durationMin <= 0) {
            return ['success' => false, 'message' => 'Endzeit angeben oder Dauer in Minuten.'];
        }

        $postedRate = floatval($data['hourly_rate'] ?? 0);
        if ($postedRate > 0) {
            $hourly = $postedRate;
        }

        $endTime = $end !== '' ? $end : date('Y-m-d H:i:s', strtotime($start) + $durationMin * 60);

        $billableDefault = ($projectId !== null && $projectId > 0) ? 1 : 0;
        $row = [
            'project_id' => ($projectId !== null && $projectId > 0) ? (int)$projectId : null,
            'task_id' => null,
            'user_id' => (int)$userId,
            'description' => $data['description'] ?? '',
            'start_time' => date('Y-m-d H:i:s', strtotime($start)),
            'end_time' => date('Y-m-d H:i:s', strtotime($endTime)),
            'duration_minutes' => $durationMin,
            'hourly_rate' => $hourly,
            'billable' => array_key_exists('billable', $data) ? (!empty($data['billable']) ? 1 : 0) : $billableDefault,
            'invoiced' => 0
        ];

        try {
            $id = $db->insert('time_tracking', $row);
            return ['success' => true, 'id' => $id];
        } catch (Exception $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    public static function delete($id) {
        $id = (int) $id;
        if ($id <= 0) {
            return ['success' => false, 'message' => 'Keine Projekt-ID angegeben'];
        }
        $project = self::getById($id);
        if (!$project) {
            return ['success' => false, 'message' => 'Projekt nicht gefunden'];
        }
        try {
            db()->delete('projects', 'id = ?', [$id]);
            return ['success' => true, 'message' => 'Projekt gelöscht'];
        } catch (Throwable $e) {
            return ['success' => false, 'message' => 'Projekt konnte nicht gelöscht werden: ' . $e->getMessage()];
        }
    }

    /** @return list<string> */
    public static function referenceImages(array $project): array
    {
        $raw = trim((string) ($project['reference_images_json'] ?? ''));
        if ($raw !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                $out = [];
                foreach ($decoded as $url) {
                    $u = trim((string) $url);
                    if ($u !== '') {
                        $out[] = $u;
                    }
                }
                if ($out !== []) {
                    return $out;
                }
            }
        }
        $legacy = trim((string) ($project['featured_image'] ?? ''));
        return $legacy !== '' ? [$legacy] : [];
    }

    /** @param list<string> $urls */
    public static function encodeReferenceImages(array $urls): string
    {
        $clean = [];
        foreach ($urls as $url) {
            $u = trim((string) $url);
            if ($u !== '' && !in_array($u, $clean, true)) {
                $clean[] = $u;
            }
        }
        return json_encode($clean, JSON_UNESCAPED_UNICODE);
    }

    public static function applyReferenceFormData(array &$data, array $post): void
    {
        $db = db();
        if ($db->columnExists('projects', 'is_reference')) {
            $data['is_reference'] = !empty($post['is_reference']) ? 1 : 0;
        } else {
            unset($data['is_reference']);
        }
        if ($db->columnExists('projects', 'reference_images_json')) {
            $raw = trim((string) ($post['reference_images_json'] ?? '[]'));
            $decoded = json_decode($raw, true);
            $urls = is_array($decoded) ? $decoded : [];
            $data['reference_images_json'] = self::encodeReferenceImages($urls);
            if ($db->columnExists('projects', 'featured_image')) {
                $images = self::referenceImages(['reference_images_json' => $data['reference_images_json']]);
                $data['featured_image'] = $images[0] ?? null;
            }
        } else {
            unset($data['reference_images_json']);
        }
    }
}