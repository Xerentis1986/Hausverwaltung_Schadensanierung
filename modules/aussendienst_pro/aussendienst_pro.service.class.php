<?php
declare(strict_types=1);

/**
 * Außendienst Pro – Einsatzzentrale, Field-Workflow, Protokolle.
 */
class AussendienstProService
{
    public const STATUSES = [
        'planned' => 'Geplant',
        'assigned' => 'Zugewiesen',
        'en_route' => 'Unterwegs',
        'arrived' => 'Angekommen',
        'in_progress' => 'In Arbeit',
        'done' => 'Erledigt',
        'not_done' => 'Nicht erledigt',
        'cancelled' => 'Storniert',
    ];

    public const JOB_TYPES = [
        'wartung' => 'Wartung',
        'montage' => 'Montage',
        'stoerung' => 'Störung',
        'aufmass' => 'Aufmaß',
        'sonstiges' => 'Sonstiges',
    ];

    public const PRIORITIES = [
        'low' => 'Niedrig',
        'normal' => 'Normal',
        'high' => 'Hoch',
        'urgent' => 'Dringend',
    ];

    public const TIME_TYPES = [
        'anfahrt' => 'Anfahrt',
        'arbeit' => 'Arbeit',
        'pause' => 'Pause',
    ];

    public static function ready(): bool
    {
        return db()->tableExists('field_pro_jobs');
    }

    public static function schemaPro(): bool
    {
        return self::ready() && db()->columnExists('field_pro_jobs', 'scheduled_date');
    }

    public static function statusLabel(string $status): string
    {
        if ($status === 'open') {
            return self::STATUSES['planned'];
        }
        return self::STATUSES[$status] ?? $status;
    }

    public static function typeLabel(string $type): string
    {
        return self::JOB_TYPES[$type] ?? $type;
    }

    public static function priorityLabel(string $p): string
    {
        return self::PRIORITIES[$p] ?? $p;
    }

    public static function customerLabel(?array $row): string
    {
        if (!$row) {
            return '–';
        }
        $company = trim((string) ($row['company_name'] ?? ''));
        if ($company !== '') {
            return $company;
        }
        return trim((string) ($row['first_name'] ?? '') . ' ' . (string) ($row['last_name'] ?? '')) ?: '–';
    }

    public static function addressLine(array $job): string
    {
        $parts = array_filter([
            trim((string) ($job['address_street'] ?? '')),
            trim(trim((string) ($job['address_zip'] ?? '')) . ' ' . trim((string) ($job['address_city'] ?? ''))),
        ]);
        return implode(', ', $parts);
    }

    public static function mapsUrl(array $job): string
    {
        $addr = self::addressLine($job);
        if ($addr === '') {
            return '';
        }
        return 'https://www.google.com/maps/dir/?api=1&destination=' . rawurlencode($addr);
    }

    /** @return list<array<string,mixed>> */
    public static function listTechnicians(): array
    {
        if (!db()->tableExists('users')) {
            return [];
        }
        return db()->fetchAll(
            "SELECT id, first_name, last_name, username, role
             FROM users
             WHERE COALESCE(is_active, 1) = 1
             ORDER BY last_name, first_name
             LIMIT 500"
        );
    }

    /** @return list<array<string,mixed>> */
    public static function listChecklistTemplates(?string $jobType = null): array
    {
        if (!db()->tableExists('field_pro_checklist_templates')) {
            return [];
        }
        if ($jobType) {
            return db()->fetchAll(
                'SELECT * FROM field_pro_checklist_templates WHERE is_active = 1 AND (job_type = ? OR job_type = \'sonstiges\') ORDER BY name',
                [$jobType]
            );
        }
        return db()->fetchAll('SELECT * FROM field_pro_checklist_templates WHERE is_active = 1 ORDER BY name');
    }

    private static function nextJobNumber(): string
    {
        $year = date('Y');
        $prefix = 'AD-' . $year . '-';
        $row = db()->fetchOne(
            "SELECT job_number FROM field_pro_jobs WHERE job_number LIKE ? ORDER BY id DESC LIMIT 1",
            [$prefix . '%']
        );
        $seq = 1;
        if ($row && preg_match('/(\d+)$/', (string) $row['job_number'], $m)) {
            $seq = (int) $m[1] + 1;
        }
        return $prefix . str_pad((string) $seq, 5, '0', STR_PAD_LEFT);
    }

    /**
     * @param array<string,mixed> $filters
     * @return list<array<string,mixed>>
     */
    public static function listJobs(array $filters = []): array
    {
        if (!self::ready()) {
            return [];
        }

        $where = ['1=1'];
        $params = [];

        $status = trim((string) ($filters['status'] ?? ''));
        if ($status === 'open') {
            $where[] = "j.status NOT IN ('done','cancelled','not_done')";
        } elseif ($status === 'board') {
            $where[] = "j.status NOT IN ('cancelled')";
        } elseif ($status !== '') {
            $where[] = 'j.status = ?';
            $params[] = $status;
        }

        if (!empty($filters['date'])) {
            if (self::schemaPro()) {
                $where[] = 'j.scheduled_date = ?';
                $params[] = (string) $filters['date'];
            } else {
                $where[] = 'DATE(j.created_at) = ?';
                $params[] = (string) $filters['date'];
            }
        }
        if (!empty($filters['date_from']) && self::schemaPro()) {
            $where[] = '(j.scheduled_date IS NULL OR j.scheduled_date >= ?)';
            $params[] = (string) $filters['date_from'];
        }
        if (!empty($filters['date_to']) && self::schemaPro()) {
            $where[] = '(j.scheduled_date IS NULL OR j.scheduled_date <= ?)';
            $params[] = (string) $filters['date_to'];
        }
        if (!empty($filters['assigned_user_id'])) {
            $where[] = 'j.assigned_user_id = ?';
            $params[] = (int) $filters['assigned_user_id'];
        }
        if (!empty($filters['customer_id'])) {
            $where[] = 'j.customer_id = ?';
            $params[] = (int) $filters['customer_id'];
        }
        if (!empty($filters['equipment_id'])) {
            $where[] = 'j.equipment_id = ?';
            $params[] = (int) $filters['equipment_id'];
        }
        if (!empty($filters['job_type'])) {
            $where[] = 'j.job_type = ?';
            $params[] = (string) $filters['job_type'];
        }
        if (!empty($filters['q'])) {
            $q = '%' . trim((string) $filters['q']) . '%';
            $where[] = '(j.title LIKE ? OR j.job_number LIKE ? OR c.company_name LIKE ? OR c.last_name LIKE ?)';
            array_push($params, $q, $q, $q, $q);
        }

        $order = self::schemaPro()
            ? "ORDER BY CASE j.priority WHEN 'urgent' THEN 0 WHEN 'high' THEN 1 WHEN 'normal' THEN 2 ELSE 3 END,
                       COALESCE(j.scheduled_date, '9999-12-31') ASC, j.id DESC"
            : "ORDER BY j.status='open' DESC, j.id DESC";

        $sql = "SELECT j.*,
                       c.company_name, c.first_name, c.last_name, c.street AS cust_street,
                       c.zip_code AS cust_zip, c.city AS cust_city, c.phone AS cust_phone,
                       p.name AS project_name,
                       e.name AS equipment_name,
                       CONCAT(TRIM(u.first_name), ' ', TRIM(u.last_name)) AS technician_name
                FROM field_pro_jobs j
                LEFT JOIN customers c ON c.id = j.customer_id
                LEFT JOIN projects p ON p.id = j.project_id
                LEFT JOIN equipment e ON e.id = j.equipment_id
                LEFT JOIN users u ON u.id = j.assigned_user_id
                WHERE " . implode(' AND ', $where) . "
                {$order}
                LIMIT 500";

        try {
            return db()->fetchAll($sql, $params);
        } catch (Throwable $e) {
            // Fallback ohne neue Spalten
            return db()->fetchAll(
                "SELECT j.*, c.company_name, c.first_name, c.last_name, p.name AS project_name
                 FROM field_pro_jobs j
                 LEFT JOIN customers c ON c.id = j.customer_id
                 LEFT JOIN projects p ON p.id = j.project_id
                 ORDER BY j.id DESC LIMIT 300"
            );
        }
    }

    /** @return array<string,int> */
    public static function statusCounts(?string $date = null): array
    {
        $counts = array_fill_keys(array_keys(self::STATUSES), 0);
        $jobs = self::listJobs($date ? ['date' => $date, 'status' => 'board'] : ['status' => 'board']);
        foreach ($jobs as $j) {
            $s = (string) ($j['status'] ?? 'planned');
            if ($s === 'open') {
                $s = 'planned';
            }
            if (isset($counts[$s])) {
                $counts[$s]++;
            }
        }
        return $counts;
    }

    public static function getJob(int $id): ?array
    {
        if (!self::ready() || $id < 1) {
            return null;
        }
        try {
            $j = db()->fetchOne(
                "SELECT j.*,
                        c.company_name, c.first_name, c.last_name, c.street AS cust_street,
                        c.zip_code AS cust_zip, c.city AS cust_city, c.phone AS cust_phone, c.email AS cust_email,
                        p.name AS project_name,
                        e.name AS equipment_name, e.device_type, e.serial_number, e.location AS equipment_location,
                        CONCAT(TRIM(u.first_name), ' ', TRIM(u.last_name)) AS technician_name,
                        sc.number AS contract_number, sc.title AS contract_title
                 FROM field_pro_jobs j
                 LEFT JOIN customers c ON c.id = j.customer_id
                 LEFT JOIN projects p ON p.id = j.project_id
                 LEFT JOIN equipment e ON e.id = j.equipment_id
                 LEFT JOIN users u ON u.id = j.assigned_user_id
                 LEFT JOIN svc_contracts sc ON sc.id = j.svc_contract_id
                 WHERE j.id = ?",
                [$id]
            );
        } catch (Throwable $e) {
            $j = db()->fetchOne(
                "SELECT j.*, c.company_name, c.first_name, c.last_name, p.name AS project_name
                 FROM field_pro_jobs j
                 LEFT JOIN customers c ON c.id = j.customer_id
                 LEFT JOIN projects p ON p.id = j.project_id
                 WHERE j.id = ?",
                [$id]
            );
        }
        if (!$j) {
            return null;
        }

        $j['signatures'] = db()->tableExists('field_pro_signatures')
            ? db()->fetchAll('SELECT * FROM field_pro_signatures WHERE job_id = ? ORDER BY id DESC', [$id])
            : [];
        $j['photos'] = db()->tableExists('field_pro_photos')
            ? db()->fetchAll('SELECT * FROM field_pro_photos WHERE job_id = ? ORDER BY id DESC', [$id])
            : [];
        $j['materials'] = db()->tableExists('field_pro_materials')
            ? db()->fetchAll(
                'SELECT m.*, a.article_number, a.name
                 FROM field_pro_materials m
                 LEFT JOIN articles a ON a.id = m.article_id
                 WHERE m.job_id = ? ORDER BY m.id DESC',
                [$id]
            )
            : [];
        $j['checklist'] = db()->tableExists('field_pro_checklist_items')
            ? db()->fetchAll('SELECT * FROM field_pro_checklist_items WHERE job_id = ? ORDER BY sort_order, id', [$id])
            : [];
        $j['time_entries'] = db()->tableExists('field_pro_time_entries')
            ? db()->fetchAll('SELECT * FROM field_pro_time_entries WHERE job_id = ? ORDER BY started_at, id', [$id])
            : [];
        $j['history'] = self::customerObjectHistory(
            (int) ($j['customer_id'] ?? 0),
            (int) ($j['equipment_id'] ?? 0),
            $id
        );

        return $j;
    }

    /**
     * Historie am Kunden/Objekt (andere Einsätze).
     * @return list<array<string,mixed>>
     */
    public static function customerObjectHistory(int $customerId, int $equipmentId, int $excludeId = 0): array
    {
        if (!self::ready() || ($customerId < 1 && $equipmentId < 1)) {
            return [];
        }
        $where = [];
        $params = [];
        if ($equipmentId > 0 && self::schemaPro()) {
            $where[] = 'j.equipment_id = ?';
            $params[] = $equipmentId;
        } elseif ($customerId > 0) {
            $where[] = 'j.customer_id = ?';
            $params[] = $customerId;
        }
        if ($excludeId > 0) {
            $where[] = 'j.id <> ?';
            $params[] = $excludeId;
        }
        if ($where === []) {
            return [];
        }
        return db()->fetchAll(
            'SELECT j.id, j.job_number, j.title, j.job_type, j.status, j.scheduled_date, j.completed_at, j.created_at
             FROM field_pro_jobs j
             WHERE ' . implode(' AND ', $where) . '
             ORDER BY COALESCE(j.completed_at, j.scheduled_date, j.created_at) DESC
             LIMIT 30',
            $params
        );
    }

    /**
     * @param array<string,mixed> $d
     * @return array{success:bool,message:string,id?:int}
     */
    public static function createJob(array $d, int $userId): array
    {
        if (!self::ready()) {
            return ['success' => false, 'message' => 'Außendienst-Pro-Schema ist noch nicht verfügbar (DB-Update 2.81.0 / 2.81.2).'];
        }

        $title = trim((string) ($d['title'] ?? ''));
        if ($title === '') {
            return ['success' => false, 'message' => 'Bitte einen Einsatztitel angeben.'];
        }

        $customerId = (int) ($d['customer_id'] ?? 0);
        $jobType = (string) ($d['job_type'] ?? 'wartung');
        if (!isset(self::JOB_TYPES[$jobType])) {
            $jobType = 'sonstiges';
        }
        $priority = (string) ($d['priority'] ?? 'normal');
        if (!isset(self::PRIORITIES[$priority])) {
            $priority = 'normal';
        }

        $assigned = (int) ($d['assigned_user_id'] ?? 0);
        $status = $assigned > 0 ? 'assigned' : 'planned';
        if (!empty($d['status']) && isset(self::STATUSES[(string) $d['status']])) {
            $status = (string) $d['status'];
        }

        // Adresse aus Kunde übernehmen, falls leer
        $street = trim((string) ($d['address_street'] ?? ''));
        $zip = trim((string) ($d['address_zip'] ?? ''));
        $city = trim((string) ($d['address_city'] ?? ''));
        if ($customerId > 0 && $street === '' && $city === '') {
            $c = db()->fetchOne('SELECT street, zip_code, city FROM customers WHERE id = ?', [$customerId]);
            if ($c) {
                $street = trim((string) ($c['street'] ?? ''));
                $zip = trim((string) ($c['zip_code'] ?? ''));
                $city = trim((string) ($c['city'] ?? ''));
            }
        }

        $data = [
            'project_id' => (int) ($d['project_id'] ?? 0) ?: null,
            'customer_id' => $customerId ?: null,
            'title' => mb_substr($title, 0, 200),
            'require_signature' => !empty($d['require_signature']) ? 1 : 0,
            'require_photo' => !empty($d['require_photo']) ? 1 : 0,
            'material_booking_pro' => !empty($d['material_booking_pro']) ? 1 : 0,
            'status' => self::schemaPro() ? $status : 'open',
            'created_by' => $userId ?: null,
            'created_at' => date('Y-m-d H:i:s'),
        ];

        if (self::schemaPro()) {
            $data['job_number'] = self::nextJobNumber();
            $data['job_type'] = $jobType;
            $data['priority'] = $priority;
            $data['assigned_user_id'] = $assigned ?: null;
            $data['equipment_id'] = (int) ($d['equipment_id'] ?? 0) ?: null;
            $data['svc_contract_id'] = (int) ($d['svc_contract_id'] ?? 0) ?: null;
            $data['scheduled_date'] = trim((string) ($d['scheduled_date'] ?? '')) ?: null;
            $data['scheduled_time'] = trim((string) ($d['scheduled_time'] ?? '')) ?: null;
            $data['address_street'] = $street !== '' ? mb_substr($street, 0, 255) : null;
            $data['address_zip'] = $zip !== '' ? mb_substr($zip, 0, 20) : null;
            $data['address_city'] = $city !== '' ? mb_substr($city, 0, 120) : null;
            $data['office_notes'] = trim((string) ($d['office_notes'] ?? '')) ?: null;
            $data['updated_at'] = date('Y-m-d H:i:s');
        }

        $id = (int) db()->insert('field_pro_jobs', $data);

        $templateId = (int) ($d['checklist_template_id'] ?? 0);
        if ($templateId < 1 && self::schemaPro()) {
            $tpl = db()->fetchOne(
                'SELECT id FROM field_pro_checklist_templates WHERE is_active = 1 AND job_type = ? ORDER BY id ASC LIMIT 1',
                [$jobType]
            );
            $templateId = (int) ($tpl['id'] ?? 0);
        }
        if ($templateId > 0) {
            self::applyChecklistTemplate($id, $templateId);
        }

        if (!empty($d['svc_contract_id']) && db()->tableExists('svc_contract_events')) {
            db()->insert('svc_contract_events', [
                'contract_id' => (int) $d['svc_contract_id'],
                'event_type' => 'field_job_created',
                'event_date' => date('Y-m-d'),
                'notes' => 'Außendienst-Einsatz #' . ($data['job_number'] ?? $id) . ' angelegt.',
                'created_by' => $userId ?: null,
                'created_at' => date('Y-m-d H:i:s'),
            ]);
        }

        return ['success' => true, 'id' => $id, 'message' => 'Einsatz angelegt.'];
    }

    /**
     * Einsatz aus Servicevertrag erzeugen.
     * @return array{success:bool,message:string,id?:int}
     */
    public static function createFromContract(int $contractId, int $userId, array $extra = []): array
    {
        if (!db()->tableExists('svc_contracts')) {
            return ['success' => false, 'message' => 'Serviceverträge nicht verfügbar.'];
        }
        $c = db()->fetchOne('SELECT * FROM svc_contracts WHERE id = ?', [$contractId]);
        if (!$c) {
            return ['success' => false, 'message' => 'Vertrag nicht gefunden.'];
        }
        $payload = array_merge([
            'title' => 'Wartung: ' . (string) ($c['title'] ?? 'Servicevertrag'),
            'customer_id' => (int) ($c['customer_id'] ?? 0),
            'equipment_id' => (int) ($c['equipment_id'] ?? 0),
            'svc_contract_id' => $contractId,
            'job_type' => 'wartung',
            'priority' => 'normal',
            'scheduled_date' => (string) ($c['next_due'] ?? date('Y-m-d')),
            'require_signature' => 1,
            'require_photo' => 1,
            'material_booking_pro' => 1,
            'office_notes' => 'Erzeugt aus Servicevertrag ' . (string) ($c['number'] ?? $contractId),
        ], $extra);
        return self::createJob($payload, $userId);
    }

    /**
     * @param array<string,mixed> $d
     * @return array{success:bool,message:string}
     */
    public static function updateJob(int $id, array $d, int $userId): array
    {
        $job = self::getJob($id);
        if (!$job) {
            return ['success' => false, 'message' => 'Einsatz nicht gefunden.'];
        }

        $title = trim((string) ($d['title'] ?? $job['title']));
        if ($title === '') {
            return ['success' => false, 'message' => 'Titel erforderlich.'];
        }

        $jobType = (string) ($d['job_type'] ?? $job['job_type'] ?? 'wartung');
        if (!isset(self::JOB_TYPES[$jobType])) {
            $jobType = 'sonstiges';
        }
        $priority = (string) ($d['priority'] ?? $job['priority'] ?? 'normal');
        if (!isset(self::PRIORITIES[$priority])) {
            $priority = 'normal';
        }
        $assigned = (int) ($d['assigned_user_id'] ?? $job['assigned_user_id'] ?? 0);

        $data = [
            'title' => mb_substr($title, 0, 200),
            'customer_id' => (int) ($d['customer_id'] ?? $job['customer_id'] ?? 0) ?: null,
            'project_id' => (int) ($d['project_id'] ?? $job['project_id'] ?? 0) ?: null,
            'require_signature' => !empty($d['require_signature']) ? 1 : 0,
            'require_photo' => !empty($d['require_photo']) ? 1 : 0,
            'material_booking_pro' => !empty($d['material_booking_pro']) ? 1 : 0,
        ];
        if (self::schemaPro()) {
            $data['job_type'] = $jobType;
            $data['priority'] = $priority;
            $data['assigned_user_id'] = $assigned ?: null;
            $data['equipment_id'] = (int) ($d['equipment_id'] ?? 0) ?: null;
            $data['scheduled_date'] = trim((string) ($d['scheduled_date'] ?? '')) ?: null;
            $data['scheduled_time'] = trim((string) ($d['scheduled_time'] ?? '')) ?: null;
            $data['address_street'] = trim((string) ($d['address_street'] ?? '')) ?: null;
            $data['address_zip'] = trim((string) ($d['address_zip'] ?? '')) ?: null;
            $data['address_city'] = trim((string) ($d['address_city'] ?? '')) ?: null;
            $data['office_notes'] = trim((string) ($d['office_notes'] ?? '')) ?: null;
            $data['updated_at'] = date('Y-m-d H:i:s');
            $cur = (string) ($job['status'] ?? 'planned');
            if ($assigned > 0 && in_array($cur, ['planned', 'open'], true)) {
                $data['status'] = 'assigned';
            }
        }

        db()->update('field_pro_jobs', $data, 'id = ?', [$id]);
        return ['success' => true, 'message' => 'Einsatz gespeichert.'];
    }

    /**
     * @return array{success:bool,message:string}
     */
    public static function setStatus(int $id, string $status, int $userId, array $extra = []): array
    {
        $job = self::getJob($id);
        if (!$job) {
            return ['success' => false, 'message' => 'Einsatz nicht gefunden.'];
        }
        if ($status === 'open') {
            $status = 'planned';
        }
        if (!isset(self::STATUSES[$status])) {
            return ['success' => false, 'message' => 'Ungültiger Status.'];
        }

        $data = ['status' => $status];
        if (self::schemaPro()) {
            $data['updated_at'] = date('Y-m-d H:i:s');
            $now = date('Y-m-d H:i:s');
            if ($status === 'en_route' && empty($job['started_at'])) {
                $data['started_at'] = $now;
            }
            if ($status === 'arrived') {
                $data['arrived_at'] = $now;
                if (empty($job['started_at'])) {
                    $data['started_at'] = $now;
                }
            }
            if ($status === 'in_progress' && empty($job['arrived_at'])) {
                $data['arrived_at'] = $now;
            }
            if ($status === 'done') {
                $data['completed_at'] = $now;
                $data['completion_notes'] = trim((string) ($extra['completion_notes'] ?? $job['completion_notes'] ?? '')) ?: null;
                $data['failure_reason'] = null;
            }
            if ($status === 'not_done') {
                $reason = trim((string) ($extra['failure_reason'] ?? ''));
                if ($reason === '') {
                    return ['success' => false, 'message' => 'Bitte einen Grund angeben (nicht erledigt).'];
                }
                $data['failure_reason'] = mb_substr($reason, 0, 500);
                $data['completed_at'] = $now;
            }
            if ($status === 'cancelled') {
                $data['completed_at'] = $now;
            }
        }

        // Pflichtprüfung bei Abschluss
        if ($status === 'done') {
            if (!empty($job['require_signature']) && empty($job['signatures'])) {
                return ['success' => false, 'message' => 'Kundensignatur ist erforderlich, bevor der Einsatz abgeschlossen werden kann.'];
            }
            if (!empty($job['require_photo']) && empty($job['photos'])) {
                return ['success' => false, 'message' => 'Mindestens ein Foto ist erforderlich.'];
            }
        }

        db()->update('field_pro_jobs', $data, 'id = ?', [$id]);

        if ($status === 'done' && self::schemaPro()) {
            self::buildAndStoreReport($id);
        }

        return ['success' => true, 'message' => 'Status: ' . self::statusLabel($status)];
    }

    public static function applyChecklistTemplate(int $jobId, int $templateId, bool $replace = false): void
    {
        if (!db()->tableExists('field_pro_checklist_items') || !db()->tableExists('field_pro_checklist_templates')) {
            return;
        }
        $tpl = db()->fetchOne('SELECT * FROM field_pro_checklist_templates WHERE id = ?', [$templateId]);
        if (!$tpl) {
            return;
        }
        $items = json_decode((string) ($tpl['items_json'] ?? '[]'), true);
        if (!is_array($items)) {
            return;
        }
        $existing = db()->fetchOne('SELECT COUNT(*) AS c FROM field_pro_checklist_items WHERE job_id = ?', [$jobId]);
        if ((int) ($existing['c'] ?? 0) > 0) {
            if (!$replace) {
                return;
            }
            db()->query('DELETE FROM field_pro_checklist_items WHERE job_id = ?', [$jobId]);
        }
        $sort = 0;
        foreach ($items as $label) {
            $label = trim((string) $label);
            if ($label === '') {
                continue;
            }
            db()->insert('field_pro_checklist_items', [
                'job_id' => $jobId,
                'sort_order' => $sort++,
                'label' => mb_substr($label, 0, 255),
                'is_done' => 0,
            ]);
        }
    }

    /**
     * @return array{success:bool,message:string}
     */
    public static function toggleChecklistItem(int $itemId, bool $done, string $notes = ''): array
    {
        if (!db()->tableExists('field_pro_checklist_items')) {
            return ['success' => false, 'message' => 'Checkliste nicht verfügbar.'];
        }
        $item = db()->fetchOne('SELECT * FROM field_pro_checklist_items WHERE id = ?', [$itemId]);
        if (!$item) {
            return ['success' => false, 'message' => 'Eintrag nicht gefunden.'];
        }
        db()->update('field_pro_checklist_items', [
            'is_done' => $done ? 1 : 0,
            'notes' => trim($notes) !== '' ? mb_substr(trim($notes), 0, 500) : ($item['notes'] ?? null),
            'done_at' => $done ? date('Y-m-d H:i:s') : null,
        ], 'id = ?', [$itemId]);
        return ['success' => true, 'message' => $done ? 'Checkpunkt erledigt.' : 'Checkpunkt zurückgesetzt.'];
    }

    /**
     * @return array{success:bool,message:string}
     */
    public static function saveTechNotes(int $jobId, string $notes): array
    {
        if (!self::getJob($jobId) || !self::schemaPro()) {
            return ['success' => false, 'message' => 'Notiz nicht speicherbar.'];
        }
        db()->update('field_pro_jobs', [
            'tech_notes' => trim($notes) ?: null,
            'updated_at' => date('Y-m-d H:i:s'),
        ], 'id = ?', [$jobId]);
        return ['success' => true, 'message' => 'Notizen gespeichert.'];
    }

    /**
     * @return array{success:bool,message:string}
     */
    public static function startTime(int $jobId, string $type, int $userId, string $notes = ''): array
    {
        if (!db()->tableExists('field_pro_time_entries') || !self::getJob($jobId)) {
            return ['success' => false, 'message' => 'Zeiterfassung nicht verfügbar.'];
        }
        if (!isset(self::TIME_TYPES[$type])) {
            $type = 'arbeit';
        }
        $open = db()->fetchOne(
            'SELECT id FROM field_pro_time_entries WHERE job_id = ? AND ended_at IS NULL ORDER BY id DESC LIMIT 1',
            [$jobId]
        );
        if ($open) {
            self::stopTime((int) $open['id']);
        }
        db()->insert('field_pro_time_entries', [
            'job_id' => $jobId,
            'user_id' => $userId ?: null,
            'entry_type' => $type,
            'started_at' => date('Y-m-d H:i:s'),
            'notes' => trim($notes) !== '' ? mb_substr(trim($notes), 0, 255) : null,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
        return ['success' => true, 'message' => self::TIME_TYPES[$type] . ' gestartet.'];
    }

    /**
     * @return array{success:bool,message:string}
     */
    public static function stopTime(int $entryId): array
    {
        if (!db()->tableExists('field_pro_time_entries')) {
            return ['success' => false, 'message' => 'Zeiterfassung nicht verfügbar.'];
        }
        $e = db()->fetchOne('SELECT * FROM field_pro_time_entries WHERE id = ?', [$entryId]);
        if (!$e) {
            return ['success' => false, 'message' => 'Zeiteintrag nicht gefunden.'];
        }
        if (!empty($e['ended_at'])) {
            return ['success' => true, 'message' => 'Bereits gestoppt.'];
        }
        $end = time();
        $start = strtotime((string) $e['started_at']) ?: $end;
        $minutes = max(0, (int) round(($end - $start) / 60));
        db()->update('field_pro_time_entries', [
            'ended_at' => date('Y-m-d H:i:s', $end),
            'minutes' => $minutes,
        ], 'id = ?', [$entryId]);
        return ['success' => true, 'message' => 'Zeit gestoppt (' . $minutes . ' Min.).'];
    }

    /**
     * @return array{success:bool,message:string}
     */
    public static function saveSignature(int $jobId, string $name, string $data, int $userId): array
    {
        if (!db()->tableExists('field_pro_signatures') || !self::getJob($jobId)) {
            return ['success' => false, 'message' => 'Signatur nicht verfügbar.'];
        }
        if (!str_starts_with($data, 'data:image/')) {
            return ['success' => false, 'message' => 'Ungültige Signatur.'];
        }
        db()->insert('field_pro_signatures', [
            'job_id' => $jobId,
            'signer_name' => mb_substr(trim($name) !== '' ? trim($name) : 'Unbekannt', 0, 150),
            'signature_data' => $data,
            'signed_at' => date('Y-m-d H:i:s'),
            'created_by' => $userId ?: null,
        ]);
        return ['success' => true, 'message' => 'Signatur gespeichert.'];
    }

    /**
     * @param array<string,mixed> $file
     * @return array{success:bool,message:string}
     */
    public static function addPhoto(int $jobId, array $file, string $caption, int $userId, string $kind = 'other'): array
    {
        if (!db()->tableExists('field_pro_photos') || !self::getJob($jobId)) {
            return ['success' => false, 'message' => 'Foto nicht verfügbar.'];
        }
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'] ?? '')) {
            return ['success' => false, 'message' => 'Bitte ein Bild auswählen.'];
        }
        $mime = (string) @mime_content_type($file['tmp_name']);
        if (!str_starts_with($mime, 'image/')) {
            return ['success' => false, 'message' => 'Nur Bilddateien sind erlaubt.'];
        }
        $dir = __DIR__ . '/../../uploads/field_pro';
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            return ['success' => false, 'message' => 'Upload-Ordner nicht verfügbar.'];
        }
        $ext = strtolower((string) pathinfo((string) $file['name'], PATHINFO_EXTENSION)) ?: 'jpg';
        if (!in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true)) {
            $ext = 'jpg';
        }
        $name = bin2hex(random_bytes(12)) . '.' . $ext;
        if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $name)) {
            return ['success' => false, 'message' => 'Foto konnte nicht gespeichert werden.'];
        }
        if (!in_array($kind, ['before', 'after', 'other'], true)) {
            $kind = 'other';
        }
        $row = [
            'job_id' => $jobId,
            'file_path' => 'uploads/field_pro/' . $name,
            'caption' => mb_substr(trim($caption), 0, 250) ?: null,
            'created_by' => $userId ?: null,
            'created_at' => date('Y-m-d H:i:s'),
        ];
        if (db()->columnExists('field_pro_photos', 'photo_kind')) {
            $row['photo_kind'] = $kind;
        }
        db()->insert('field_pro_photos', $row);
        return ['success' => true, 'message' => 'Foto hochgeladen.'];
    }

    /**
     * @return array{success:bool,message:string}
     */
    public static function addMaterial(int $jobId, int $articleId, float $qty, string $note, int $userId, bool $bookStock = false): array
    {
        if (!db()->tableExists('field_pro_materials') || $articleId < 1 || $qty <= 0) {
            return ['success' => false, 'message' => 'Artikel und Menge erforderlich.'];
        }
        $job = self::getJob($jobId);
        if (!$job) {
            return ['success' => false, 'message' => 'Einsatz nicht gefunden.'];
        }

        $movementId = null;
        $booked = 0;
        $shouldBook = $bookStock || !empty($job['material_booking_pro']);
        if ($shouldBook && class_exists('Article', false) === false) {
            $articleFile = __DIR__ . '/../articles/article.class.php';
            if (is_file($articleFile)) {
                require_once $articleFile;
            }
        }
        if ($shouldBook && class_exists('Article')) {
            $article = Article::getById($articleId);
            if ($article) {
                $old = (float) ($article['stock_quantity'] ?? 0);
                $new = max(0.0, $old - $qty);
                db()->update('articles', ['stock_quantity' => $new], 'id = ?', [$articleId]);
                $movementId = Article::addStockMovement(
                    $articleId,
                    'out',
                    $qty,
                    $old,
                    $new,
                    'field_pro_job',
                    $jobId,
                    'Außendienst Pro Verbrauch' . ($note !== '' ? ': ' . $note : ''),
                    $userId
                );
                $booked = 1;
            }
        }

        $row = [
            'job_id' => $jobId,
            'article_id' => $articleId,
            'qty' => $qty,
            'note' => trim($note) !== '' ? mb_substr(trim($note), 0, 255) : null,
            'created_by' => $userId ?: null,
            'created_at' => date('Y-m-d H:i:s'),
        ];
        if (db()->columnExists('field_pro_materials', 'booked_to_stock')) {
            $row['booked_to_stock'] = $booked;
            $row['stock_movement_id'] = $movementId;
        }
        db()->insert('field_pro_materials', $row);

        $msg = 'Material gespeichert.';
        if ($booked) {
            $msg .= ' Lagerbewegung gebucht.';
        }
        return ['success' => true, 'message' => $msg];
    }

    /** @deprecated use setStatus */
    public static function completeJob(int $jobId): array
    {
        return self::setStatus($jobId, 'done', (int) ($_SESSION['user_id'] ?? 0));
    }

    public static function buildAndStoreReport(int $jobId): void
    {
        $job = self::getJob($jobId);
        if (!$job || !self::schemaPro()) {
            return;
        }
        $html = self::renderReportHtml($job);
        db()->update('field_pro_jobs', [
            'report_html' => $html,
            'updated_at' => date('Y-m-d H:i:s'),
        ], 'id = ?', [$jobId]);
    }

    public static function renderReportHtml(array $job): string
    {
        $esc = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $customer = self::customerLabel($job);
        $addr = self::addressLine($job);
        if ($addr === '' && !empty($job['cust_street'])) {
            $addr = trim((string) $job['cust_street'] . ', ' . trim((string) ($job['cust_zip'] ?? '') . ' ' . (string) ($job['cust_city'] ?? '')));
        }

        $chkRows = '';
        foreach ($job['checklist'] ?? [] as $c) {
            $chkRows .= '<tr><td>' . (!empty($c['is_done']) ? '✓' : '–') . '</td><td>'
                . $esc($c['label']) . '</td><td>' . $esc($c['notes'] ?? '') . '</td></tr>';
        }
        $matRows = '';
        foreach ($job['materials'] ?? [] as $m) {
            $matRows .= '<tr><td>' . $esc(($m['article_number'] ?? '') . ' ' . ($m['name'] ?? ''))
                . '</td><td>' . $esc($m['qty']) . '</td><td>' . $esc($m['note'] ?? '') . '</td></tr>';
        }
        $timeRows = '';
        $totalMin = 0;
        foreach ($job['time_entries'] ?? [] as $t) {
            $min = (int) ($t['minutes'] ?? 0);
            $totalMin += $min;
            $timeRows .= '<tr><td>' . $esc(self::TIME_TYPES[$t['entry_type'] ?? ''] ?? $t['entry_type'])
                . '</td><td>' . $esc($t['started_at'] ?? '') . '</td><td>'
                . $esc($t['ended_at'] ?? 'läuft') . '</td><td>' . $esc((string) $min) . '</td></tr>';
        }
        $sigHtml = '';
        foreach ($job['signatures'] ?? [] as $s) {
            $sigHtml .= '<p><strong>' . $esc($s['signer_name'] ?? '') . '</strong> · '
                . $esc($s['signed_at'] ?? '') . '</p>';
            if (!empty($s['signature_data'])) {
                $sigHtml .= '<img src="' . $esc($s['signature_data']) . '" alt="Signatur" style="max-width:320px;border:1px solid #ccc;">';
            }
        }
        $photoHtml = '';
        foreach ($job['photos'] ?? [] as $p) {
            $kind = $p['photo_kind'] ?? 'other';
            $photoHtml .= '<figure style="display:inline-block;margin:0 12px 12px 0;max-width:200px;">'
                . '<img src="../../' . $esc($p['file_path']) . '" style="max-width:200px;border:1px solid #ddd;">'
                . '<figcaption>' . $esc(($kind !== 'other' ? $kind . ': ' : '') . ($p['caption'] ?? 'Foto')) . '</figcaption></figure>';
        }

        return '<article class="adp-report">'
            . '<h1>Abschlussbericht</h1>'
            . '<p><strong>' . $esc($job['job_number'] ?? ('#' . $job['id'])) . '</strong> · '
            . $esc($job['title'] ?? '') . '</p>'
            . '<p>Typ: ' . $esc(self::typeLabel((string) ($job['job_type'] ?? '')))
            . ' · Status: ' . $esc(self::statusLabel((string) ($job['status'] ?? '')))
            . ' · Techniker: ' . $esc($job['technician_name'] ?? '–') . '</p>'
            . '<h2>Kunde / Objekt</h2>'
            . '<p>' . $esc($customer) . '<br>' . $esc($addr)
            . ($job['equipment_name'] ? '<br>Anlage: ' . $esc($job['equipment_name']) : '')
            . '</p>'
            . '<h2>Durchführung</h2>'
            . '<p>' . nl2br($esc($job['completion_notes'] ?? $job['tech_notes'] ?? '–')) . '</p>'
            . ($job['failure_reason'] ? '<p><strong>Grund nicht erledigt:</strong> ' . $esc($job['failure_reason']) . '</p>' : '')
            . '<h2>Checkliste</h2><table border="1" cellpadding="6" cellspacing="0" width="100%"><tr><th>✓</th><th>Punkt</th><th>Notiz</th></tr>'
            . ($chkRows !== '' ? $chkRows : '<tr><td colspan="3">Keine Checkliste</td></tr>')
            . '</table>'
            . '<h2>Zeit</h2><table border="1" cellpadding="6" cellspacing="0" width="100%"><tr><th>Art</th><th>Start</th><th>Ende</th><th>Min</th></tr>'
            . ($timeRows !== '' ? $timeRows : '<tr><td colspan="4">Keine Zeiten</td></tr>')
            . '</table><p>Summe: ' . $esc((string) $totalMin) . ' Minuten</p>'
            . '<h2>Material</h2><table border="1" cellpadding="6" cellspacing="0" width="100%"><tr><th>Artikel</th><th>Menge</th><th>Notiz</th></tr>'
            . ($matRows !== '' ? $matRows : '<tr><td colspan="3">Kein Material</td></tr>')
            . '</table>'
            . '<h2>Fotos</h2>' . ($photoHtml !== '' ? $photoHtml : '<p>–</p>')
            . '<h2>Kundensignatur</h2>' . ($sigHtml !== '' ? $sigHtml : '<p>–</p>')
            . '<p class="muted">Erstellt ' . $esc(date('d.m.Y H:i')) . ' · Lutrax Außendienst Pro</p>'
            . '</article>';
    }
}
