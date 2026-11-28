<?php
declare(strict_types=1);

require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/crm_mailer.class.php';

/**
 * CRM-Suite: Flow, Pipeline, Termine, Timeline, Follow-ups, Analytics, Portal, Checklisten.
 */
class CrmSuite
{
    public static function tablesReady(): bool
    {
        return function_exists('db')
            && db()->tableExists('crm_pipeline_stages')
            && db()->tableExists('crm_appointments');
    }

    // ─── Pipeline ───────────────────────────────────────────────

    /** @return list<array<string,mixed>> */
    public static function getPipelineStages(): array
    {
        if (!db()->tableExists('crm_pipeline_stages')) {
            return [];
        }
        return db()->fetchAll('SELECT * FROM crm_pipeline_stages WHERE is_active = 1 ORDER BY sort_order, id');
    }

    public static function getStageIdBySlug(string $slug): ?int
    {
        if ($slug === '' || !db()->tableExists('crm_pipeline_stages')) {
            return null;
        }
        $row = db()->fetchOne('SELECT id FROM crm_pipeline_stages WHERE slug = ?', [$slug]);
        return $row ? (int) $row['id'] : null;
    }

    /** @return array<string,list<array<string,mixed>>> */
    public static function getPipelineBoard(?int $assignedTo = null): array
    {
        require_once __DIR__ . '/../crm_tasks/crm_task.class.php';
        $stages = self::getPipelineStages();
        $board = [];
        foreach ($stages as $stage) {
            $board[(string) $stage['slug']] = [];
        }
        if (!db()->tableExists('crm_tasks') || !db()->columnExists('crm_tasks', 'pipeline_stage_id')) {
            return $board;
        }
        $sql = 'SELECT t.*, c.company_name, c.first_name, c.last_name, s.slug AS stage_slug, s.title AS stage_title
                FROM crm_tasks t
                LEFT JOIN customers c ON c.id = t.customer_id
                LEFT JOIN crm_pipeline_stages s ON s.id = t.pipeline_stage_id
                WHERE t.status IN (\'open\',\'in_progress\')';
        $params = [];
        if ($assignedTo) {
            $sql .= ' AND t.assigned_to = ?';
            $params[] = $assignedTo;
        }
        $sql .= ' ORDER BY t.updated_at DESC LIMIT 500';
        foreach (db()->fetchAll($sql, $params) as $row) {
            $slug = $row['stage_slug'] ?? 'new';
            if (!isset($board[$slug])) {
                $board['new'][] = $row;
            } else {
                $board[$slug][] = $row;
            }
        }
        return $board;
    }

    // ─── Lead → Angebot → Auftrag ─────────────────────────────

    /** @return array{success:bool,offer_id?:int,message?:string} */
    public static function createOfferFromLead(int $taskId, ?int $userId = null): array
    {
        require_once __DIR__ . '/../crm_tasks/crm_task.class.php';
        require_once __DIR__ . '/../offers/offer.class.php';
        require_once __DIR__ . '/../settings/settings.class.php';

        $task = CrmTask::getDetail($taskId);
        if (!$task || empty($task['customer_id'])) {
            return ['success' => false, 'message' => 'Lead oder Kunde fehlt.'];
        }
        if (!empty($task['offer_id'])) {
            return ['success' => true, 'offer_id' => (int) $task['offer_id'], 'message' => 'Angebot existiert bereits.'];
        }

        $offerData = [
            'customer_id' => (int) $task['customer_id'],
            'user_id' => $userId,
            'title' => $task['title'] ?: 'Angebot aus Lead #' . $taskId,
            'description' => $task['description'] ?? '',
            'status' => 'draft',
            'valid_until' => Settings::calculateOfferValidUntil(),
            'discount_percent' => 0,
            'tax_rate' => (float) Settings::get('default_tax_rate', 20),
            'notes' => 'Erstellt aus Lead #' . $taskId,
        ];
        $result = Offer::create($offerData, []);
        if (empty($result['success'])) {
            return ['success' => false, 'message' => (string) ($result['message'] ?? 'Angebot konnte nicht erstellt werden.')];
        }
        $offerId = (int) $result['offer_id'];
        $update = ['offer_id' => $offerId];
        if ($stageId = self::getStageIdBySlug('offer')) {
            $update['pipeline_stage_id'] = $stageId;
        }
        CrmTask::update($taskId, $update, $userId);
        self::logCommunication((int) $task['customer_id'], [
            'task_id' => $taskId,
            'offer_id' => $offerId,
            'channel' => 'system',
            'subject' => 'Angebot aus Lead erstellt',
            'body' => 'Angebot #' . $offerId . ' wurde aus Lead #' . $taskId . ' angelegt.',
        ], $userId);
        return ['success' => true, 'offer_id' => $offerId];
    }

    /** @return array{success:bool,order_id?:int,message?:string} */
    public static function convertLeadToOrder(int $taskId, ?int $userId = null): array
    {
        require_once __DIR__ . '/../crm_tasks/crm_task.class.php';
        require_once __DIR__ . '/../offers/offer.class.php';

        $task = CrmTask::getDetail($taskId);
        if (!$task) {
            return ['success' => false, 'message' => 'Lead nicht gefunden.'];
        }
        if (!empty($task['order_id']) && db()->columnExists('crm_tasks', 'order_id')) {
            return ['success' => true, 'order_id' => (int) $task['order_id'], 'message' => 'Auftrag existiert bereits.'];
        }
        $offerId = (int) ($task['offer_id'] ?? 0);
        if ($offerId <= 0) {
            $created = self::createOfferFromLead($taskId, $userId);
            if (empty($created['success'])) {
                return $created;
            }
            $offerId = (int) $created['offer_id'];
            $task = CrmTask::getDetail($taskId);
        }
        $offer = Offer::getById($offerId);
        if (!$offer) {
            return ['success' => false, 'message' => 'Angebot nicht gefunden.'];
        }
        if (($offer['status'] ?? '') !== 'accepted') {
            db()->update('offers', ['status' => 'accepted'], 'id = ?', [$offerId]);
        }
        try {
            $result = Offer::convertToOrder($offerId, $userId);
        } catch (Throwable $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
        if (empty($result['success'])) {
            return ['success' => false, 'message' => (string) ($result['message'] ?? 'Umwandlung fehlgeschlagen.')];
        }
        $orderId = (int) ($result['order_id'] ?? 0);
        $update = ['status' => 'done'];
        if (db()->columnExists('crm_tasks', 'order_id')) {
            $update['order_id'] = $orderId;
        }
        if ($stageId = self::getStageIdBySlug('won')) {
            $update['pipeline_stage_id'] = $stageId;
        }
        CrmTask::update($taskId, $update, $userId);
        self::logCommunication((int) $task['customer_id'], [
            'task_id' => $taskId,
            'offer_id' => $offerId,
            'order_id' => $orderId,
            'channel' => 'system',
            'subject' => 'Auftrag aus Lead',
            'body' => 'Auftrag #' . $orderId . ' aus Lead #' . $taskId . ' erstellt.',
        ], $userId);
        return ['success' => true, 'order_id' => $orderId];
    }

    // ─── Termine ────────────────────────────────────────────────

    /** @param array<string,mixed> $data */
    public static function saveAppointment(array $data, ?int $id = null): int
    {
        if (!db()->tableExists('crm_appointments')) {
            throw new RuntimeException('Termine-Tabelle fehlt (DB 2.34.0).');
        }
        $row = [
            'customer_id' => !empty($data['customer_id']) ? (int) $data['customer_id'] : null,
            'task_id' => !empty($data['task_id']) ? (int) $data['task_id'] : null,
            'equipment_id' => !empty($data['equipment_id']) ? (int) $data['equipment_id'] : null,
            'project_id' => !empty($data['project_id']) ? (int) $data['project_id'] : null,
            'title' => trim((string) ($data['title'] ?? '')),
            'starts_at' => (string) ($data['starts_at'] ?? ''),
            'ends_at' => !empty($data['ends_at']) ? (string) $data['ends_at'] : null,
            'assigned_to' => !empty($data['assigned_to']) ? (int) $data['assigned_to'] : null,
            'location' => trim((string) ($data['location'] ?? '')) ?: null,
            'status' => in_array($data['status'] ?? '', ['planned', 'confirmed', 'done', 'cancelled'], true) ? $data['status'] : 'planned',
            'notes' => trim((string) ($data['notes'] ?? '')) ?: null,
            'updated_at' => date('Y-m-d H:i:s'),
        ];
        if ($row['title'] === '' || $row['starts_at'] === '') {
            throw new InvalidArgumentException('Titel und Startzeit sind Pflicht.');
        }
        if ($id) {
            db()->update('crm_appointments', $row, 'id = ?', [$id]);
            return $id;
        }
        $row['created_by'] = $_SESSION['user_id'] ?? null;
        $row['created_at'] = date('Y-m-d H:i:s');
        return (int) db()->insert('crm_appointments', $row);
    }

    /** @return list<array<string,mixed>> */
    public static function getAppointments(array $filters = []): array
    {
        if (!db()->tableExists('crm_appointments')) {
            return [];
        }
        $sql = 'SELECT a.*, c.company_name, c.first_name, c.last_name,
                       u.first_name AS assign_first, u.last_name AS assign_last
                FROM crm_appointments a
                LEFT JOIN customers c ON c.id = a.customer_id
                LEFT JOIN users u ON u.id = a.assigned_to
                WHERE 1=1';
        $params = [];
        if (!empty($filters['from'])) {
            $sql .= ' AND a.starts_at >= ?';
            $params[] = $filters['from'];
        }
        if (!empty($filters['to'])) {
            $sql .= ' AND a.starts_at <= ?';
            $params[] = $filters['to'];
        }
        if (!empty($filters['assigned_to'])) {
            $sql .= ' AND a.assigned_to = ?';
            $params[] = (int) $filters['assigned_to'];
        }
        $sql .= ' ORDER BY a.starts_at ASC LIMIT 500';
        return db()->fetchAll($sql, $params);
    }

    // ─── Wartungsverträge ───────────────────────────────────────

    /** @param array<string,mixed> $data */
    public static function saveMaintenanceContract(array $data, ?int $id = null): int
    {
        if (!db()->tableExists('maintenance_contracts')) {
            throw new RuntimeException('Wartungsverträge fehlen (DB 2.34.0).');
        }
        $row = [
            'customer_id' => (int) ($data['customer_id'] ?? 0),
            'equipment_id' => !empty($data['equipment_id']) ? (int) $data['equipment_id'] : null,
            'title' => trim((string) ($data['title'] ?? '')),
            'start_date' => (string) ($data['start_date'] ?? date('Y-m-d')),
            'end_date' => !empty($data['end_date']) ? (string) $data['end_date'] : null,
            'visits_per_year' => max(1, (int) ($data['visits_per_year'] ?? 4)),
            'amount_net' => round((float) ($data['amount_net'] ?? 0), 2),
            'billing_interval' => in_array($data['billing_interval'] ?? '', ['monthly', 'quarterly', 'yearly', 'once'], true)
                ? $data['billing_interval'] : 'yearly',
            'status' => in_array($data['status'] ?? '', ['draft', 'active', 'paused', 'ended'], true) ? $data['status'] : 'active',
            'next_billing_date' => !empty($data['next_billing_date']) ? (string) $data['next_billing_date'] : null,
            'notes' => trim((string) ($data['notes'] ?? '')) ?: null,
            'updated_at' => date('Y-m-d H:i:s'),
        ];
        if ($row['customer_id'] <= 0 || $row['title'] === '') {
            throw new InvalidArgumentException('Kunde und Titel sind Pflicht.');
        }
        if ($id) {
            db()->update('maintenance_contracts', $row, 'id = ?', [$id]);
            return $id;
        }
        $row['created_at'] = date('Y-m-d H:i:s');
        return (int) db()->insert('maintenance_contracts', $row);
    }

    /** @return list<array<string,mixed>> */
    public static function getMaintenanceContracts(?int $customerId = null): array
    {
        if (!db()->tableExists('maintenance_contracts')) {
            return [];
        }
        $sql = 'SELECT mc.*, c.company_name, c.first_name, c.last_name, e.name AS equipment_name
                FROM maintenance_contracts mc
                JOIN customers c ON c.id = mc.customer_id
                LEFT JOIN equipment e ON e.id = mc.equipment_id
                WHERE 1=1';
        $params = [];
        if ($customerId) {
            $sql .= ' AND mc.customer_id = ?';
            $params[] = $customerId;
        }
        $sql .= ' ORDER BY mc.start_date DESC';
        return db()->fetchAll($sql, $params);
    }

    // ─── Kunden-Timeline & Dokumente ────────────────────────────

    /** @param array<string,mixed> $data */
    public static function logCommunication(int $customerId, array $data, ?int $userId = null): int
    {
        if (!db()->tableExists('customer_communications') || $customerId <= 0) {
            return 0;
        }
        return (int) db()->insert('customer_communications', [
            'customer_id' => $customerId,
            'task_id' => !empty($data['task_id']) ? (int) $data['task_id'] : null,
            'offer_id' => !empty($data['offer_id']) ? (int) $data['offer_id'] : null,
            'order_id' => !empty($data['order_id']) ? (int) $data['order_id'] : null,
            'channel' => in_array($data['channel'] ?? '', ['note', 'email', 'phone', 'meeting', 'system', 'portal'], true) ? $data['channel'] : 'note',
            'direction' => in_array($data['direction'] ?? '', ['in', 'out', 'internal'], true) ? $data['direction'] : 'internal',
            'subject' => trim((string) ($data['subject'] ?? '')) ?: null,
            'body' => trim((string) ($data['body'] ?? '')) ?: null,
            'meta_json' => !empty($data['meta']) ? json_encode($data['meta'], JSON_UNESCAPED_UNICODE) : null,
            'created_by' => $userId ?? ($_SESSION['user_id'] ?? null),
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }

    /** @return list<array<string,mixed>> */
    public static function getCustomerTimeline(int $customerId, int $limit = 100): array
    {
        $items = [];
        if (db()->tableExists('customer_communications')) {
            $items = array_merge($items, db()->fetchAll(
                'SELECT *, \'communication\' AS entry_type FROM customer_communications WHERE customer_id = ? ORDER BY created_at DESC LIMIT ?',
                [$customerId, $limit]
            ));
        }
        if (db()->tableExists('crm_tasks')) {
            require_once __DIR__ . '/../crm_tasks/crm_task.class.php';
            foreach (CrmTask::getByCustomerId($customerId, 30) as $task) {
                foreach (CrmTask::getActivities((int) $task['id']) as $act) {
                    $items[] = [
                        'entry_type' => 'lead_activity',
                        'created_at' => $act['created_at'] ?? '',
                        'subject' => 'Lead: ' . ($task['title'] ?? ''),
                        'body' => $act['message'] ?? '',
                        'channel' => 'system',
                    ];
                }
            }
        }
        usort($items, static function ($a, $b) {
            return strcmp((string) ($b['created_at'] ?? ''), (string) ($a['created_at'] ?? ''));
        });
        return array_slice($items, 0, $limit);
    }

    public static function storeCustomerDocument(int $customerId, array $file, string $category = 'general', ?int $userId = null): int
    {
        if (!db()->tableExists('customer_documents') || $customerId <= 0) {
            throw new RuntimeException('Kunden-Dokumente nicht verfügbar.');
        }
        if (empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
            throw new InvalidArgumentException('Keine gültige Datei.');
        }
        $dir = dirname(__DIR__, 2) . '/uploads/customer_documents/' . $customerId;
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new RuntimeException('Upload-Verzeichnis konnte nicht erstellt werden.');
        }
        $safe = preg_replace('/[^a-zA-Z0-9._-]/', '_', (string) ($file['name'] ?? 'file'));
        $stored = $dir . '/' . time() . '_' . $safe;
        if (!move_uploaded_file($file['tmp_name'], $stored)) {
            throw new RuntimeException('Datei konnte nicht gespeichert werden.');
        }
        $rel = 'uploads/customer_documents/' . $customerId . '/' . basename($stored);
        return (int) db()->insert('customer_documents', [
            'customer_id' => $customerId,
            'category' => $category,
            'original_name' => (string) ($file['name'] ?? $safe),
            'stored_path' => $rel,
            'mime_type' => (string) ($file['type'] ?? ''),
            'file_size' => (int) ($file['size'] ?? 0),
            'uploaded_by' => $userId ?? ($_SESSION['user_id'] ?? null),
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }

    /** @return list<array<string,mixed>> */
    public static function getCustomerDocuments(int $customerId): array
    {
        if (!db()->tableExists('customer_documents')) {
            return [];
        }
        return db()->fetchAll(
            'SELECT * FROM customer_documents WHERE customer_id = ? ORDER BY created_at DESC',
            [$customerId]
        );
    }

    // ─── Projekt-Checklisten ────────────────────────────────────

    public static function createChecklistFromTemplate(int $projectId, string $templateSlug = 'pool_standard', ?int $userId = null): int
    {
        if (!db()->tableExists('project_checklist_runs')) {
            throw new RuntimeException('Checklisten fehlen (DB 2.34.0).');
        }
        $tpl = db()->fetchOne('SELECT * FROM project_checklist_templates WHERE slug = ? AND is_active = 1', [$templateSlug]);
        if (!$tpl) {
            throw new InvalidArgumentException('Checklisten-Vorlage nicht gefunden.');
        }
        $runId = (int) db()->insert('project_checklist_runs', [
            'project_id' => $projectId,
            'template_id' => (int) $tpl['id'],
            'title' => (string) $tpl['title'],
            'status' => 'open',
            'created_by' => $userId ?? ($_SESSION['user_id'] ?? null),
            'created_at' => date('Y-m-d H:i:s'),
        ]);
        $items = db()->fetchAll(
            'SELECT * FROM project_checklist_template_items WHERE template_id = ? ORDER BY sort_order',
            [(int) $tpl['id']]
        );
        foreach ($items as $item) {
            db()->insert('project_checklist_run_items', [
                'run_id' => $runId,
                'title' => (string) $item['title'],
                'sort_order' => (int) $item['sort_order'],
                'is_done' => 0,
            ]);
        }
        return $runId;
    }

    /** @return list<array<string,mixed>> */
    public static function listChecklistTemplates(bool $activeOnly = false): array
    {
        if (!db()->tableExists('checklist_templates')) {
            return [];
        }
        $sql = 'SELECT * FROM checklist_templates';
        if ($activeOnly) {
            $sql .= ' WHERE is_active = 1';
        }
        $sql .= ' ORDER BY sort_order, id';
        return db()->fetchAll($sql);
    }

    public static function saveChecklistTemplate(string $title, ?int $id = null): int
    {
        if (!db()->tableExists('checklist_templates')) {
            throw new RuntimeException('Checklisten-Vorlagen fehlen (DB 2.94.0).');
        }
        $title = trim($title);
        if ($title === '') {
            throw new InvalidArgumentException('Bitte eine Bezeichnung für den Checklistenpunkt eingeben.');
        }
        $length = function_exists('mb_strlen') ? mb_strlen($title) : strlen($title);
        if ($length > 255) {
            throw new InvalidArgumentException('Die Bezeichnung darf höchstens 255 Zeichen lang sein.');
        }
        if ($id) {
            $existing = db()->fetchOne('SELECT id FROM checklist_templates WHERE id = ?', [$id]);
            if (!$existing) {
                throw new InvalidArgumentException('Checklistenpunkt nicht gefunden.');
            }
            db()->update('checklist_templates', [
                'title' => $title,
            ], 'id = ?', [$id]);
            return $id;
        }
        $max = (int) (db()->fetchOne('SELECT COALESCE(MAX(sort_order), 0) AS m FROM checklist_templates')['m'] ?? 0);
        return (int) db()->insert('checklist_templates', [
            'title' => $title,
            'sort_order' => $max + 10,
            'is_active' => 1,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }

    public static function deleteChecklistTemplate(int $id): void
    {
        if ($id <= 0 || !db()->tableExists('checklist_templates')) {
            throw new InvalidArgumentException('Checklistenpunkt nicht gefunden.');
        }
        $existing = db()->fetchOne('SELECT id FROM checklist_templates WHERE id = ?', [$id]);
        if (!$existing) {
            throw new InvalidArgumentException('Checklistenpunkt nicht gefunden.');
        }
        db()->delete('checklist_templates', 'id = ?', [$id]);
    }

    /**
     * Legt eine Projekt-Checkliste aus frei gewählten Punkt-Vorlagen an.
     * Der Titel wird in project_checklist_run_items kopiert und bleibt dort erhalten.
     *
     * @param list<int> $templateIds
     */
    public static function createChecklistFromPointTemplates(int $projectId, array $templateIds, bool $allActive, ?int $userId = null): int
    {
        if (!db()->tableExists('project_checklist_runs') || !db()->tableExists('checklist_templates')) {
            throw new RuntimeException('Checklisten fehlen (DB 2.94.0).');
        }
        if ($allActive) {
            $items = self::listChecklistTemplates(true);
        } else {
            $ids = array_values(array_unique(array_filter(array_map('intval', $templateIds))));
            if ($ids === []) {
                throw new InvalidArgumentException('Bitte mindestens einen Checklistenpunkt auswählen oder alle aktiven Punkte übernehmen.');
            }
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $items = db()->fetchAll(
                "SELECT * FROM checklist_templates WHERE is_active = 1 AND id IN ($placeholders) ORDER BY sort_order, id",
                $ids
            );
        }
        if ($items === []) {
            throw new InvalidArgumentException('Keine aktiven Checklistenpunkte vorhanden.');
        }
        $runId = (int) db()->insert('project_checklist_runs', [
            'project_id' => $projectId,
            'template_id' => null,
            'title' => 'Projekt-Checkliste',
            'status' => 'open',
            'created_by' => $userId ?? ($_SESSION['user_id'] ?? null),
            'created_at' => date('Y-m-d H:i:s'),
        ]);
        $sort = 0;
        foreach ($items as $item) {
            $sort += 10;
            db()->insert('project_checklist_run_items', [
                'run_id' => $runId,
                'title' => (string) $item['title'],
                'sort_order' => $sort,
                'is_done' => 0,
            ]);
        }
        return $runId;
    }

    /** @return list<array<string,mixed>> */
    public static function getProjectChecklists(int $projectId): array
    {
        if (!db()->tableExists('project_checklist_runs')) {
            return [];
        }
        return db()->fetchAll(
            'SELECT * FROM project_checklist_runs WHERE project_id = ? ORDER BY created_at DESC',
            [$projectId]
        );
    }

    // ─── Follow-up Automation ───────────────────────────────────

    public static function runFollowupJobs(): int
    {
        if (!db()->tableExists('crm_followup_rules')) {
            return 0;
        }
        require_once __DIR__ . '/../crm_tasks/crm_task.class.php';
        $processed = 0;
        $rules = db()->fetchAll('SELECT * FROM crm_followup_rules WHERE is_active = 1');
        foreach ($rules as $rule) {
            if (($rule['trigger_type'] ?? '') === 'offer_stale') {
                $days = max(1, (int) ($rule['trigger_days'] ?? 7));
                $offers = db()->fetchAll(
                    "SELECT o.id, o.customer_id, o.offer_number FROM offers o
                     WHERE o.status IN ('sent','draft') AND o.created_at < DATE_SUB(NOW(), INTERVAL ? DAY)
                     AND NOT EXISTS (SELECT 1 FROM crm_followup_queue q WHERE q.offer_id = o.id AND q.rule_id = ? AND q.status = 'pending')",
                    [$days, (int) $rule['id']]
                );
                foreach ($offers as $off) {
                    db()->insert('crm_followup_queue', [
                        'rule_id' => (int) $rule['id'],
                        'customer_id' => (int) $off['customer_id'],
                        'offer_id' => (int) $off['id'],
                        'scheduled_at' => date('Y-m-d H:i:s'),
                        'status' => 'pending',
                        'created_at' => date('Y-m-d H:i:s'),
                    ]);
                    $processed++;
                }
            }
        }
        $pending = db()->fetchAll("SELECT * FROM crm_followup_queue WHERE status = 'pending' AND scheduled_at <= NOW() LIMIT 50");
        foreach ($pending as $job) {
            $rule = db()->fetchOne('SELECT * FROM crm_followup_rules WHERE id = ?', [(int) ($job['rule_id'] ?? 0)]);
            if (!$rule) {
                continue;
            }
            if (($rule['action_type'] ?? '') === 'create_task_step' && !empty($job['offer_id'])) {
                $task = db()->fetchOne('SELECT id FROM crm_tasks WHERE offer_id = ? ORDER BY id DESC LIMIT 1', [(int) $job['offer_id']]);
                if ($task) {
                    CrmTask::addStep((int) $task['id'], ['title' => 'Nachfassen: Angebot ohne Rückmeldung'], null);
                }
            }
            db()->update('crm_followup_queue', [
                'status' => 'done',
                'executed_at' => date('Y-m-d H:i:s'),
                'result_message' => 'Automatisch verarbeitet',
            ], 'id = ?', [(int) $job['id']]);
            $processed++;
        }
        return $processed;
    }

    // ─── Analytics ──────────────────────────────────────────────

    /** @return array<string,mixed> */
    public static function getFunnelStats(): array
    {
        $stats = [
            'leads_open' => 0,
            'with_offer' => 0,
            'with_order' => 0,
            'conversion_offer' => null,
            'conversion_order' => null,
            'website_events_30d' => 0,
        ];
        if (!db()->tableExists('crm_tasks')) {
            return $stats;
        }
        $activeWhere = "status IN ('open','in_progress')";
        $stats['leads_open'] = (int) (db()->fetchOne("SELECT COUNT(*) AS c FROM crm_tasks WHERE {$activeWhere}")['c'] ?? 0);
        $stats['with_offer'] = (int) (db()->fetchOne(
            "SELECT COUNT(*) AS c FROM crm_tasks WHERE {$activeWhere} AND offer_id IS NOT NULL AND offer_id > 0"
        )['c'] ?? 0);
        if (db()->columnExists('crm_tasks', 'order_id')) {
            $stats['with_order'] = (int) (db()->fetchOne(
                "SELECT COUNT(*) AS c FROM crm_tasks WHERE {$activeWhere} AND order_id IS NOT NULL AND order_id > 0"
            )['c'] ?? 0);
        }
        $total = $stats['leads_open'];
        if ($total > 0) {
            $stats['conversion_offer'] = round(100 * $stats['with_offer'] / $total, 1);
            $stats['conversion_order'] = round(100 * $stats['with_order'] / $total, 1);
        }
        if (db()->tableExists('website_analytics')) {
            $stats['website_events_30d'] = (int) (db()->fetchOne(
                'SELECT COUNT(*) AS c FROM website_analytics WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)'
            )['c'] ?? 0);
        }
        return $stats;
    }

    public static function formatFunnelPercent(?float $value): string
    {
        if ($value === null) {
            return '—';
        }
        return number_format($value, 1, ',', '.') . '%';
    }

    // ─── Kundenportal ───────────────────────────────────────────

    public static function createPortalToken(int $customerId, int $validDays = 30): string
    {
        if (!db()->tableExists('customer_portal_tokens')) {
            throw new RuntimeException('Portal nicht verfügbar (DB 2.34.0).');
        }
        $token = bin2hex(random_bytes(24));
        db()->insert('customer_portal_tokens', [
            'customer_id' => $customerId,
            'token_hash' => hash('sha256', $token),
            'expires_at' => date('Y-m-d H:i:s', strtotime('+' . $validDays . ' days')),
            'created_at' => date('Y-m-d H:i:s'),
        ]);
        return $token;
    }

    /** @return array<string,mixed>|null */
    public static function validatePortalToken(string $token): ?array
    {
        if ($token === '' || !db()->tableExists('customer_portal_tokens')) {
            return null;
        }
        $row = db()->fetchOne(
            'SELECT t.*, c.company_name, c.first_name, c.last_name, c.email
             FROM customer_portal_tokens t
             JOIN customers c ON c.id = t.customer_id
             WHERE t.token_hash = ? AND t.expires_at > NOW()',
            [hash('sha256', $token)]
        );
        if ($row) {
            db()->update('customer_portal_tokens', ['last_access_at' => date('Y-m-d H:i:s')], 'id = ?', [(int) $row['id']]);
        }
        return $row ?: null;
    }

    // ─── Rollen-Dashboard ───────────────────────────────────────

    /** @return list<string> */
    public static function getRoleDashboardWidgets(string $role): array
    {
        $fallback = ['widget-stats', 'widget-maintenance', 'widget-recent', 'widget-quick'];
        if (!db()->tableExists('role_dashboard_widgets')) {
            return $fallback;
        }
        $rows = db()->fetchAll(
            'SELECT widget_key FROM role_dashboard_widgets WHERE role = ? AND is_visible = 1 ORDER BY sort_order',
            [$role]
        );
        if (!$rows) {
            return $fallback;
        }
        return array_column($rows, 'widget_key');
    }

    /** @return list<array<string,mixed>> */
    public static function getIntegrations(): array
    {
        if (!db()->tableExists('integration_endpoints')) {
            return [];
        }
        return db()->fetchAll('SELECT * FROM integration_endpoints ORDER BY title');
    }

    public static function saveIntegration(int $id, array $config, bool $active): void
    {
        if (!db()->tableExists('integration_endpoints')) {
            return;
        }
        db()->update('integration_endpoints', [
            'config_json' => json_encode($config, JSON_UNESCAPED_UNICODE),
            'is_active' => $active ? 1 : 0,
            'updated_at' => date('Y-m-d H:i:s'),
        ], 'id = ?', [$id]);
    }

    /** Material-Bedarf aus Projekt-Auftrag */
    public static function getProjectMaterialSuggestionUrl(int $projectId): string
    {
        return '../purchase_orders/index.php?suggestion=1&project_id=' . $projectId;
    }

    public static function moveTaskToStage(int $taskId, int $stageId, ?int $userId = null): void
    {
        require_once __DIR__ . '/../crm_tasks/crm_task.class.php';
        CrmTask::update($taskId, ['pipeline_stage_id' => $stageId], $userId);
    }

    /** @return list<array<string,mixed>> */
    public static function getChecklistRunItems(int $runId): array
    {
        if (!db()->tableExists('project_checklist_run_items')) {
            return [];
        }
        return db()->fetchAll(
            'SELECT * FROM project_checklist_run_items WHERE run_id = ? ORDER BY sort_order, id',
            [$runId]
        );
    }

    public static function toggleChecklistItem(int $itemId, bool $done, ?int $userId = null): void
    {
        if (!db()->tableExists('project_checklist_run_items')) {
            throw new RuntimeException('Checklisten nicht verfügbar.');
        }
        db()->update('project_checklist_run_items', [
            'is_done' => $done ? 1 : 0,
            'done_at' => $done ? date('Y-m-d H:i:s') : null,
            'done_by' => $done ? ($userId ?? ($_SESSION['user_id'] ?? null)) : null,
        ], 'id = ?', [$itemId]);
        $item = db()->fetchOne('SELECT run_id FROM project_checklist_run_items WHERE id = ?', [$itemId]);
        if (!$item) {
            return;
        }
        $runId = (int) $item['run_id'];
        $open = (int) (db()->fetchOne(
            'SELECT COUNT(*) AS c FROM project_checklist_run_items WHERE run_id = ? AND is_done = 0',
            [$runId]
        )['c'] ?? 0);
        db()->update('project_checklist_runs', [
            'status' => $open === 0 ? 'done' : 'open',
            'completed_at' => $open === 0 ? date('Y-m-d H:i:s') : null,
        ], 'id = ?', [$runId]);
    }
}
