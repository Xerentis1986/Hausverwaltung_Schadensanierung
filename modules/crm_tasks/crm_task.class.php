<?php
declare(strict_types=1);

require_once __DIR__ . '/../../db/database.php';

class CrmTask
{
    /** @return list<array<string,mixed>> */
    public static function getAll(?string $status = null, int $limit = 100, ?int $customerId = null, ?int $assignedTo = null, ?string $orderSql = null): array
    {
        if (!db()->tableExists('crm_tasks')) {
            return [];
        }
        $nextStepSql = db()->tableExists('crm_task_steps')
            ? ", (SELECT s.title FROM crm_task_steps s WHERE s.task_id = t.id AND s.status = 'open'
                 ORDER BY s.due_at IS NULL, s.due_at ASC, s.id ASC LIMIT 1) AS next_step_title,
               (SELECT s.due_at FROM crm_task_steps s WHERE s.task_id = t.id AND s.status = 'open'
                 ORDER BY s.due_at IS NULL, s.due_at ASC, s.id ASC LIMIT 1) AS next_step_due"
            : ', NULL AS next_step_title, NULL AS next_step_due';

        $sql = 'SELECT t.*, c.first_name, c.last_name, c.company_name, c.email AS customer_email,
                       u.first_name AS assign_first, u.last_name AS assign_last'
            . $nextStepSql . '
                FROM crm_tasks t
                LEFT JOIN customers c ON c.id = t.customer_id
                LEFT JOIN users u ON u.id = t.assigned_to
                WHERE 1=1';
        $params = [];
        if ($status !== null && $status !== '') {
            $sql .= ' AND t.status = ?';
            $params[] = $status;
        }
        if ($customerId !== null && $customerId > 0) {
            $sql .= ' AND t.customer_id = ?';
            $params[] = $customerId;
        }
        if ($assignedTo !== null && $assignedTo > 0) {
            $sql .= ' AND t.assigned_to = ?';
            $params[] = $assignedTo;
        }
        $order = ($orderSql !== null && $orderSql !== '') ? $orderSql : 't.created_at DESC';
        $sql .= ' ORDER BY ' . $order . ' LIMIT ' . max(1, min(500, $limit));
        return db()->fetchAll($sql, $params);
    }

    /** @return list<array<string,mixed>> */
    public static function getByCustomerId(int $customerId, int $limit = 50): array
    {
        if ($customerId <= 0) {
            return [];
        }
        return self::getAll(null, $limit, $customerId);
    }

    public static function countOpen(): int
    {
        if (!db()->tableExists('crm_tasks')) {
            return 0;
        }
        $row = db()->fetchOne("SELECT COUNT(*) AS c FROM crm_tasks WHERE status IN ('open','in_progress')");
        return (int) ($row['c'] ?? 0);
    }

    /** @return array<string,string> */
    public static function statusLabels(): array
    {
        return [
            'open' => 'Offen',
            'in_progress' => 'In Bearbeitung',
            'done' => 'Erledigt',
            'cancelled' => 'Abgebrochen',
        ];
    }

    /** @return array<string,string> */
    public static function priorityLabels(): array
    {
        return [
            'low' => 'Niedrig',
            'medium' => 'Mittel',
            'high' => 'Hoch',
        ];
    }

    /** @return array<string,string> */
    public static function sourceLabels(): array
    {
        return [
            'website_form' => 'Website-Formular',
            'website_quote' => 'Konfigurator',
            'website_shop' => 'Webshop',
            'manual' => 'Manuell',
        ];
    }

    /** @return array<string,string> */
    public static function activityLabels(): array
    {
        return [
            'created' => 'Angelegt',
            'updated' => 'Aktualisiert',
            'status_changed' => 'Status geändert',
            'assigned' => 'Zugewiesen',
            'note_added' => 'Notiz',
            'step_added' => 'Nächster Schritt',
            'step_completed' => 'Schritt erledigt',
            'step_cancelled' => 'Schritt abgebrochen',
        ];
    }

    public static function getById(int $id): ?array
    {
        if (!db()->tableExists('crm_tasks') || $id <= 0) {
            return null;
        }
        return db()->fetchOne('SELECT * FROM crm_tasks WHERE id = ?', [$id]) ?: null;
    }

    /** @return array<string,mixed>|null */
    public static function getDetail(int $id): ?array
    {
        if ($id <= 0 || !db()->tableExists('crm_tasks')) {
            return null;
        }
        $task = db()->fetchOne(
            'SELECT t.*, c.first_name, c.last_name, c.company_name, c.email AS customer_email, c.phone AS customer_phone,
                    u.first_name AS assign_first, u.last_name AS assign_last,
                    o.offer_number
             FROM crm_tasks t
             LEFT JOIN customers c ON c.id = t.customer_id
             LEFT JOIN users u ON u.id = t.assigned_to
             LEFT JOIN offers o ON o.id = t.offer_id
             WHERE t.id = ?',
            [$id]
        );
        if (!$task) {
            return null;
        }
        $task['notes'] = self::getNotes($id);
        $task['steps'] = self::getSteps($id);
        $task['activities'] = self::getActivities($id);
        return $task;
    }

    /** @param array<string,mixed> $data */
    public static function create(array $data, ?int $actorUserId = null): int
    {
        if (!db()->tableExists('crm_tasks')) {
            throw new RuntimeException('crm_tasks Tabelle fehlt (DB 2.30.0).');
        }
        $row = self::normalizeTaskRow($data, true);
        if ($row['title'] === '') {
            throw new InvalidArgumentException('Aufgabentitel ist Pflicht.');
        }
        $id = (int) db()->insert('crm_tasks', $row);
        self::logActivity($id, 'created', 'Lead angelegt', $actorUserId);
        if (!empty($row['assigned_to'])) {
            self::logActivity($id, 'assigned', 'Zugewiesen an Benutzer #' . (int) $row['assigned_to'], $actorUserId);
        }
        return $id;
    }

    /** @param array<string,mixed> $data */
    public static function update(int $id, array $data, ?int $actorUserId = null): void
    {
        $existing = self::getById($id);
        if (!$existing) {
            throw new InvalidArgumentException('Lead nicht gefunden.');
        }
        $row = self::normalizeTaskRow($data, false);
        unset($row['source'], $row['source_ref'], $row['form_submission_id']);
        if (db()->columnExists('crm_tasks', 'updated_by') && $actorUserId) {
            $row['updated_by'] = $actorUserId;
        }
        db()->update('crm_tasks', $row, 'id = ?', [$id]);

        $changes = [];
        foreach (['title', 'description', 'status', 'priority', 'due_date', 'assigned_to', 'customer_id', 'offer_id', 'pipeline_stage_id', 'order_id', 'deal_value', 'score'] as $field) {
            if (!array_key_exists($field, $row)) {
                continue;
            }
            $old = (string) ($existing[$field] ?? '');
            $new = (string) ($row[$field] ?? '');
            if ($old !== $new) {
                $changes[] = $field;
            }
        }
        if ($changes) {
            self::logActivity($id, 'updated', 'Felder geändert: ' . implode(', ', $changes), $actorUserId, ['fields' => $changes]);
        }
        if (array_key_exists('assigned_to', $row) && (int) ($row['assigned_to'] ?? 0) !== (int) ($existing['assigned_to'] ?? 0)) {
            $assignId = (int) ($row['assigned_to'] ?? 0);
            self::logActivity(
                $id,
                'assigned',
                $assignId > 0 ? 'Neu zugewiesen an Benutzer #' . $assignId : 'Zuweisung entfernt',
                $actorUserId
            );
        }
        if (array_key_exists('status', $row) && ($row['status'] ?? '') !== ($existing['status'] ?? '')) {
            self::logActivity(
                $id,
                'status_changed',
                'Status: ' . ($existing['status'] ?? '') . ' → ' . ($row['status'] ?? ''),
                $actorUserId
            );
        }
    }

    public static function updateStatus(int $id, string $status, ?int $actorUserId = null): void
    {
        if (!in_array($status, ['open', 'in_progress', 'done', 'cancelled'], true)) {
            throw new InvalidArgumentException('Ungültiger Status.');
        }
        $existing = self::getById($id);
        if (!$existing) {
            throw new InvalidArgumentException('Lead nicht gefunden.');
        }
        db()->update('crm_tasks', ['status' => $status], 'id = ?', [$id]);
        if (($existing['status'] ?? '') !== $status) {
            self::logActivity($id, 'status_changed', 'Status: ' . ($existing['status'] ?? '') . ' → ' . $status, $actorUserId);
        }
    }

    public static function delete(int $id): void
    {
        if ($id <= 0 || !db()->tableExists('crm_tasks')) {
            throw new InvalidArgumentException('Lead nicht gefunden.');
        }
        if (!self::getById($id)) {
            throw new InvalidArgumentException('Lead nicht gefunden.');
        }
        db()->delete('crm_tasks', 'id = ?', [$id]);
    }

    public static function addNote(int $taskId, string $note, ?int $userId = null): int
    {
        if (!db()->tableExists('crm_task_notes')) {
            throw new RuntimeException('Notizen-Tabelle fehlt (DB 2.32.0).');
        }
        $note = trim($note);
        if ($note === '') {
            throw new InvalidArgumentException('Notiz darf nicht leer sein.');
        }
        $id = (int) db()->insert('crm_task_notes', [
            'task_id' => $taskId,
            'user_id' => $userId,
            'note' => $note,
        ]);
        self::logActivity($taskId, 'note_added', mb_substr($note, 0, 200) . (mb_strlen($note) > 200 ? '…' : ''), $userId);
        return $id;
    }

    /** @return list<array<string,mixed>> */
    public static function getNotes(int $taskId): array
    {
        if (!db()->tableExists('crm_task_notes')) {
            return [];
        }
        return db()->fetchAll(
            'SELECT n.*, u.first_name, u.last_name
             FROM crm_task_notes n
             LEFT JOIN users u ON u.id = n.user_id
             WHERE n.task_id = ?
             ORDER BY n.created_at DESC',
            [$taskId]
        );
    }

    /** @param array<string,mixed> $data */
    public static function addStep(int $taskId, array $data, ?int $actorUserId = null): int
    {
        if (!db()->tableExists('crm_task_steps')) {
            throw new RuntimeException('Schritte-Tabelle fehlt (DB 2.32.0).');
        }
        $title = trim((string) ($data['title'] ?? ''));
        if ($title === '') {
            throw new InvalidArgumentException('Titel für nächsten Schritt ist Pflicht.');
        }
        $dueAt = trim((string) ($data['due_at'] ?? ''));
        $id = (int) db()->insert('crm_task_steps', [
            'task_id' => $taskId,
            'title' => $title,
            'due_at' => $dueAt !== '' ? $dueAt : null,
            'assigned_to' => !empty($data['assigned_to']) ? (int) $data['assigned_to'] : null,
            'status' => 'open',
            'created_by' => $actorUserId,
        ]);
        $msg = 'Nächster Schritt: ' . $title;
        if ($dueAt !== '') {
            $msg .= ' (fällig ' . $dueAt . ')';
        }
        self::logActivity($taskId, 'step_added', $msg, $actorUserId, ['step_id' => $id]);
        return $id;
    }

    public static function completeStep(int $stepId, ?int $actorUserId = null): void
    {
        if (!db()->tableExists('crm_task_steps')) {
            return;
        }
        $step = db()->fetchOne('SELECT * FROM crm_task_steps WHERE id = ?', [$stepId]);
        if (!$step || ($step['status'] ?? '') !== 'open') {
            throw new InvalidArgumentException('Schritt nicht gefunden oder bereits erledigt.');
        }
        db()->update('crm_task_steps', [
            'status' => 'done',
            'completed_at' => date('Y-m-d H:i:s'),
        ], 'id = ?', [$stepId]);
        self::logActivity(
            (int) $step['task_id'],
            'step_completed',
            'Schritt erledigt: ' . ($step['title'] ?? ''),
            $actorUserId,
            ['step_id' => $stepId]
        );
    }

    /** @return list<array<string,mixed>> */
    public static function getSteps(int $taskId): array
    {
        if (!db()->tableExists('crm_task_steps')) {
            return [];
        }
        return db()->fetchAll(
            'SELECT s.*, u.first_name AS assign_first, u.last_name AS assign_last,
                    cu.first_name AS creator_first, cu.last_name AS creator_last
             FROM crm_task_steps s
             LEFT JOIN users u ON u.id = s.assigned_to
             LEFT JOIN users cu ON cu.id = s.created_by
             WHERE s.task_id = ?
             ORDER BY s.status ASC, s.due_at IS NULL, s.due_at ASC, s.id ASC',
            [$taskId]
        );
    }

    public static function logActivity(int $taskId, string $type, string $message, ?int $userId = null, ?array $meta = null): void
    {
        if (!db()->tableExists('crm_task_activity')) {
            return;
        }
        db()->insert('crm_task_activity', [
            'task_id' => $taskId,
            'user_id' => $userId,
            'activity_type' => substr($type, 0, 40),
            'message' => $message,
            'meta_json' => $meta ? json_encode($meta, JSON_UNESCAPED_UNICODE) : null,
        ]);
    }

    /** @return list<array<string,mixed>> */
    public static function getActivities(int $taskId, int $limit = 100): array
    {
        if (!db()->tableExists('crm_task_activity')) {
            return [];
        }
        return db()->fetchAll(
            'SELECT a.*, u.first_name, u.last_name
             FROM crm_task_activity a
             LEFT JOIN users u ON u.id = a.user_id
             WHERE a.task_id = ?
             ORDER BY a.created_at DESC
             LIMIT ' . max(1, min(500, $limit)),
            [$taskId]
        );
    }

    /** @param array<string,mixed> $form */
    public static function createFromWebsiteForm(array $form, array $fields, ?int $customerId, ?int $submissionId): ?int
    {
        if (isset($form['create_task']) && (int) $form['create_task'] === 0) {
            return null;
        }
        $title = 'Website: ' . ($form['title'] ?? 'Formular');
        $email = $fields['email'] ?? '';
        if ($email !== '') {
            $title .= ' (' . $email . ')';
        }
        $assign = !empty($form['task_assign_user_id']) ? (int) $form['task_assign_user_id'] : null;
        return self::create([
            'title' => $title,
            'description' => json_encode($fields, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
            'source' => 'website_form',
            'source_ref' => (string) ($form['slug'] ?? ''),
            'customer_id' => $customerId,
            'form_submission_id' => $submissionId,
            'assigned_to' => $assign,
            'priority' => 'high',
            'due_date' => date('Y-m-d', strtotime('+2 days')),
        ]);
    }

    public static function createFromQuote(int $offerId, int $customerId, string $summary): int
    {
        return self::create([
            'title' => 'Konfigurator-Anfrage #' . $offerId,
            'description' => $summary,
            'source' => 'website_quote',
            'source_ref' => 'offer:' . $offerId,
            'customer_id' => $customerId,
            'offer_id' => $offerId,
            'priority' => 'high',
            'due_date' => date('Y-m-d', strtotime('+1 day')),
        ]);
    }

    public static function createFromShopOrder(int $orderId, int $customerId, string $summary): int
    {
        return self::create([
            'title' => 'Webshop-Bestellung #' . $orderId,
            'description' => $summary,
            'source' => 'website_shop',
            'source_ref' => 'order:' . $orderId,
            'customer_id' => $customerId,
            'order_id' => $orderId,
            'priority' => 'high',
            'due_date' => date('Y-m-d', strtotime('+1 day')),
        ]);
    }

    /** @param array<string,mixed> $data */
    private static function normalizeTaskRow(array $data, bool $isCreate): array
    {
        $row = [];
        if ($isCreate || isset($data['title'])) {
            $row['title'] = trim((string) ($data['title'] ?? ''));
        }
        if ($isCreate || array_key_exists('description', $data)) {
            $row['description'] = trim((string) ($data['description'] ?? '')) ?: null;
        }
        if ($isCreate) {
            $row['source'] = in_array($data['source'] ?? '', ['website_form', 'website_quote', 'website_shop', 'manual'], true)
                ? $data['source'] : 'manual';
            $row['source_ref'] = trim((string) ($data['source_ref'] ?? '')) ?: null;
            $row['form_submission_id'] = !empty($data['form_submission_id']) ? (int) $data['form_submission_id'] : null;
        }
        if ($isCreate || array_key_exists('customer_id', $data)) {
            $row['customer_id'] = !empty($data['customer_id']) ? (int) $data['customer_id'] : null;
        }
        if ($isCreate || array_key_exists('offer_id', $data)) {
            $row['offer_id'] = !empty($data['offer_id']) ? (int) $data['offer_id'] : null;
        }
        if ($isCreate || array_key_exists('assigned_to', $data)) {
            $row['assigned_to'] = !empty($data['assigned_to']) ? (int) $data['assigned_to'] : null;
        }
        if ($isCreate || array_key_exists('status', $data)) {
            $row['status'] = in_array($data['status'] ?? '', ['open', 'in_progress', 'done', 'cancelled'], true)
                ? $data['status'] : 'open';
        }
        if ($isCreate || array_key_exists('priority', $data)) {
            $row['priority'] = in_array($data['priority'] ?? '', ['low', 'medium', 'high'], true)
                ? $data['priority'] : 'medium';
        }
        if ($isCreate || array_key_exists('due_date', $data)) {
            $row['due_date'] = trim((string) ($data['due_date'] ?? '')) ?: null;
        }
        if (db()->columnExists('crm_tasks', 'pipeline_stage_id') && ($isCreate || array_key_exists('pipeline_stage_id', $data))) {
            $row['pipeline_stage_id'] = !empty($data['pipeline_stage_id']) ? (int) $data['pipeline_stage_id'] : null;
        }
        if (db()->columnExists('crm_tasks', 'order_id') && ($isCreate || array_key_exists('order_id', $data))) {
            $row['order_id'] = !empty($data['order_id']) ? (int) $data['order_id'] : null;
        }
        if (db()->columnExists('crm_tasks', 'deal_value') && ($isCreate || array_key_exists('deal_value', $data))) {
            $row['deal_value'] = ($data['deal_value'] ?? '') !== '' ? round((float) $data['deal_value'], 2) : null;
        }
        if (db()->columnExists('crm_tasks', 'score') && ($isCreate || array_key_exists('score', $data))) {
            if (($data['score'] ?? '') !== '') {
                $row['score'] = max(0, min(100, (int) $data['score']));
            } elseif ($isCreate) {
                $row['score'] = 0;
            }
        }
        return $row;
    }
}
