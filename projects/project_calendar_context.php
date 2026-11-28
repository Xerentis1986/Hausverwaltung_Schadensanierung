<?php
/**
 * Projektdaten für Einsatzplanung (rollenbasiert gefiltert).
 */

require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../../includes/project_field_permissions.php';
require_once __DIR__ . '/project.class.php';
require_once __DIR__ . '/project_documents.class.php';

class ProjectCalendarContext {

    private static function statusLabel(string $type, string $status): string {
        $maps = [
            'offer' => ['draft' => 'Entwurf', 'sent' => 'Gesendet', 'accepted' => 'Angenommen', 'rejected' => 'Abgelehnt', 'expired' => 'Abgelaufen'],
            'order' => ['draft' => 'Entwurf', 'confirmed' => 'Bestätigt', 'in_progress' => 'In Arbeit', 'completed' => 'Abgeschlossen', 'cancelled' => 'Storniert'],
            'invoice' => ['draft' => 'Entwurf', 'sent' => 'Gesendet', 'paid' => 'Bezahlt', 'partial' => 'Teilbezahlt', 'overdue' => 'Überfällig', 'cancelled' => 'Storniert'],
            'purchase_order' => ['draft' => 'Entwurf', 'ordered' => 'Bestellt', 'partial' => 'Teilgeliefert', 'received' => 'Erhalten', 'cancelled' => 'Storniert'],
            'expense' => ['draft' => 'Entwurf', 'submitted' => 'Eingereicht', 'approved' => 'Freigegeben', 'paid' => 'Bezahlt', 'rejected' => 'Abgelehnt'],
        ];
        return $maps[$type][$status] ?? $status;
    }

    public static function build(int $projectId, ?string $role = null, ?array $user = null): array {
        $project = Project::getById($projectId);
        if (!$project) {
            return ['success' => false, 'message' => 'Projekt nicht gefunden.'];
        }

        $role = $role ?? ProjectFieldPermissions::resolveRole($user);
        $sections = [];
        $payload = [
            'success' => true,
            'project_id' => $projectId,
            'permissions' => [
                'sections' => [],
                'amounts' => [],
            ],
            'overview' => null,
            'documents' => [],
        ];

        $perms = ProjectFieldPermissions::getPermissions();
        $payload['permissions']['sections'] = $perms[$role]['sections'] ?? [];
        $payload['permissions']['amounts'] = $perms[$role]['amounts'] ?? [];

        if (ProjectFieldPermissions::canViewSection($role, 'overview', $user)) {
            $customerName = trim(($project['company_name'] ?? '') ?: trim(($project['first_name'] ?? '') . ' ' . ($project['last_name'] ?? '')));
            $managerName = trim(($project['manager_first_name'] ?? '') . ' ' . ($project['manager_last_name'] ?? ''));
            $overview = [
                'project_number' => $project['project_number'] ?? '',
                'name' => $project['name'] ?? '',
                'status' => $project['status'] ?? '',
                'customer' => $customerName,
                'manager' => $managerName,
                'start_date' => $project['start_date'] ?? null,
                'end_date' => $project['end_date'] ?? null,
                'project_address' => $project['project_address'] ?? '',
                'description' => $project['description'] ?? '',
                'view_url' => 'view.php?id=' . $projectId,
            ];
            if (ProjectFieldPermissions::canViewAmounts($role, 'project_budget', $user)) {
                $overview['budget'] = ProjectFieldPermissions::formatAmount($project['budget'] ?? null, $role, 'project_budget', $user);
                $overview['actual_cost'] = ProjectFieldPermissions::formatAmount($project['actual_cost'] ?? null, $role, 'project_budget', $user);
            }
            $payload['overview'] = $overview;
            $sections['overview'] = true;
        }

        $docBuilders = [
            'offers' => ['table' => 'offers', 'type' => 'offer', 'number' => 'offer_number', 'date' => 'offer_date', 'view' => '../offers/view.php?id='],
            'orders' => ['table' => 'orders', 'type' => 'order', 'number' => 'order_number', 'date' => 'order_date', 'view' => '../orders/view.php?id='],
            'invoices' => ['table' => 'invoices', 'type' => 'invoice', 'number' => 'invoice_number', 'date' => 'invoice_date', 'view' => '../invoices/view.php?id='],
        ];

        foreach ($docBuilders as $sectionKey => $cfg) {
            if (!ProjectFieldPermissions::canViewSection($role, $sectionKey, $user)) {
                continue;
            }
            $rows = db()->fetchAll(
                'SELECT * FROM ' . $cfg['table'] . ' WHERE project_id = ? ORDER BY created_at DESC LIMIT 50',
                [$projectId]
            );
            $items = [];
            foreach ($rows as $row) {
                $items[] = [
                    'id' => (int) $row['id'],
                    'number' => $row[$cfg['number']] ?? '',
                    'date' => $row[$cfg['date']] ?? ($row['created_at'] ?? ''),
                    'status' => self::statusLabel($cfg['type'], (string) ($row['status'] ?? '')),
                    'amount' => ProjectFieldPermissions::formatAmount($row['total_amount'] ?? null, $role, $cfg['type'], $user),
                    'view_url' => $cfg['view'] . (int) $row['id'],
                ];
            }
            $payload['documents'][$sectionKey] = $items;
            $sections[$sectionKey] = true;
        }

        if (ProjectFieldPermissions::canViewSection($role, 'credit_notes', $user) && db()->tableExists('credit_notes') && db()->columnExists('credit_notes', 'project_id')) {
            $rows = db()->fetchAll('SELECT * FROM credit_notes WHERE project_id = ? ORDER BY created_at DESC LIMIT 50', [$projectId]);
            $items = [];
            foreach ($rows as $row) {
                $items[] = [
                    'id' => (int) $row['id'],
                    'number' => $row['credit_note_number'] ?? '',
                    'date' => $row['credit_note_date'] ?? ($row['created_at'] ?? ''),
                    'status' => (string) ($row['status'] ?? ''),
                    'amount' => ProjectFieldPermissions::formatAmount($row['total_amount'] ?? null, $role, 'credit_note', $user),
                    'view_url' => '../invoices/credit_note_view.php?id=' . (int) $row['id'],
                ];
            }
            $payload['documents']['credit_notes'] = $items;
            $sections['credit_notes'] = true;
        }

        if (ProjectFieldPermissions::canViewSection($role, 'purchase_orders', $user)) {
            $rows = db()->fetchAll(
                'SELECT po.*, s.company_name AS supplier_name FROM purchase_orders po
                 LEFT JOIN suppliers s ON po.supplier_id = s.id
                 WHERE po.project_id = ? ORDER BY po.created_at DESC LIMIT 50',
                [$projectId]
            );
            $items = [];
            foreach ($rows as $row) {
                $items[] = [
                    'id' => (int) $row['id'],
                    'number' => $row['order_number'] ?? '',
                    'date' => $row['order_date'] ?? ($row['created_at'] ?? ''),
                    'status' => self::statusLabel('purchase_order', (string) ($row['status'] ?? '')),
                    'supplier' => $row['supplier_name'] ?? '',
                    'amount' => ProjectFieldPermissions::formatAmount($row['total_amount'] ?? null, $role, 'purchase_order', $user),
                    'view_url' => '../purchase_orders/view.php?id=' . (int) $row['id'],
                ];
            }
            $payload['documents']['purchase_orders'] = $items;
            $sections['purchase_orders'] = true;
        }

        if (ProjectFieldPermissions::canViewSection($role, 'expenses', $user)) {
            require_once __DIR__ . '/../expenses/expense.class.php';
            $rows = Expense::getByProject($projectId);
            $items = [];
            foreach (array_slice($rows, 0, 50) as $row) {
                $items[] = [
                    'id' => (int) $row['id'],
                    'number' => $row['expense_number'] ?? ('#' . $row['id']),
                    'date' => $row['expense_date'] ?? '',
                    'status' => self::statusLabel('expense', (string) ($row['status'] ?? '')),
                    'amount' => ProjectFieldPermissions::formatAmount($row['total_amount'] ?? null, $role, 'expense', $user),
                    'view_url' => '../expenses/view.php?id=' . (int) $row['id'],
                ];
            }
            $payload['documents']['expenses'] = $items;
            $sections['expenses'] = true;
        }

        if (ProjectFieldPermissions::canViewSection($role, 'time_tracking', $user)) {
            $rows = Project::getTimeEntries($projectId);
            $items = [];
            foreach (array_slice($rows, 0, 30) as $row) {
                $entry = [
                    'id' => (int) ($row['id'] ?? 0),
                    'date' => !empty($row['start_time']) ? date('d.m.Y H:i', strtotime($row['start_time'])) : '—',
                    'duration_minutes' => (int) ($row['duration_minutes'] ?? 0),
                    'user' => trim(($row['first_name'] ?? '') . ' ' . ($row['last_name'] ?? '')),
                    'description' => $row['description'] ?? '',
                ];
                if (ProjectFieldPermissions::canViewAmounts($role, 'time_tracking', $user)) {
                    $entry['hourly_rate'] = ProjectFieldPermissions::formatAmount($row['hourly_rate'] ?? null, $role, 'time_tracking', $user);
                    $hours = ((int) ($row['duration_minutes'] ?? 0)) / 60;
                    $amount = $hours * (float) ($row['hourly_rate'] ?? 0);
                    $entry['amount'] = ProjectFieldPermissions::formatAmount($amount, $role, 'time_tracking', $user);
                }
                $items[] = $entry;
            }
            $payload['documents']['time_tracking'] = $items;
            $sections['time_tracking'] = true;
        }

        if (ProjectFieldPermissions::canViewSection($role, 'costing', $user)) {
            $costs = Project::calculateCosts($projectId);
            $costing = [];
            if (ProjectFieldPermissions::canViewAmounts($role, 'project_costing', $user)) {
                foreach ($costs as $key => $val) {
                    if (is_numeric($val)) {
                        $costing[$key] = ProjectFieldPermissions::formatAmount($val, $role, 'project_costing', $user);
                    } else {
                        $costing[$key] = $val;
                    }
                }
            } else {
                $costing['hint'] = 'Nachkalkulation ohne Beträge (Rollenrecht).';
            }
            $payload['costing'] = $costing;
            $sections['costing'] = true;
        }

        if (ProjectFieldPermissions::canViewSection($role, 'project_documents', $user)
            && db()->tableExists('project_doc_files')) {
            $payload['project_documents'] = [
                'enabled' => true,
                'top_files' => ProjectDocuments::getTopFiles($projectId, 3),
                'total_files' => ProjectDocuments::countFiles($projectId),
            ];
            $sections['project_documents'] = true;
        }

        $payload['sections'] = $sections;
        return $payload;
    }
}
