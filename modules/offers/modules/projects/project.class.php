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
        
        $sql .= " ORDER BY p.created_at DESC LIMIT ? OFFSET ?";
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
     */
    public static function addTimeEntry($projectId, $userId, $data) {
        $db = db();

        $project = $db->fetchOne('SELECT id, hourly_rate FROM projects WHERE id = ?', [$projectId]);
        if (!$project) {
            return ['success' => false, 'message' => 'Projekt nicht gefunden.'];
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

        $hourly = floatval($data['hourly_rate'] ?? 0);
        if ($hourly <= 0) {
            $hourly = floatval($project['hourly_rate'] ?? 0);
        }
        if ($hourly <= 0) {
            $hourly = 0;
        }

        $endTime = $end !== '' ? $end : date('Y-m-d H:i:s', strtotime($start) + $durationMin * 60);

        $row = [
            'project_id' => (int)$projectId,
            'task_id' => null,
            'user_id' => (int)$userId,
            'description' => $data['description'] ?? '',
            'start_time' => date('Y-m-d H:i:s', strtotime($start)),
            'end_time' => date('Y-m-d H:i:s', strtotime($endTime)),
            'duration_minutes' => $durationMin,
            'hourly_rate' => $hourly,
            'billable' => array_key_exists('billable', $data) ? (!empty($data['billable']) ? 1 : 0) : 1,
            'invoiced' => 0
        ];

        try {
            $id = $db->insert('time_tracking', $row);
            return ['success' => true, 'id' => $id];
        } catch (Exception $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }
}

?>