<?php
declare(strict_types=1);

/**
 * Trockenlegungsgeräte: Inventar, Einsätze, Messungen, Stromnachweis
 */
class TrockenlegungService
{
    public const CATEGORIES = [
        'condensation' => 'Kondensationstrockner',
        'adsorption' => 'Adsorptionstrockner',
        'insulation' => 'Dämmschichttrockner',
        'fan' => 'Ventilator / Axiallüfter',
        'hepa' => 'HEPA-Luftreiniger',
        'heater' => 'Heizgerät / Infrarotstrahler',
        'separator' => 'Wasserabscheider',
        'meter' => 'Messgerät / Datenlogger',
        'other' => 'Sonstiges',
    ];

    public const DEVICE_STATUSES = [
        'available' => 'Verfügbar',
        'reserved' => 'Reserviert (geplant)',
        'deployed' => 'Im Einsatz',
        'maintenance' => 'Wartung',
        'defective' => 'Defekt',
        'retired' => 'Ausgemustert',
    ];

    public const CASE_STATUSES = [
        'planned' => 'Geplant',
        'active' => 'Im Einsatz',
        'completed' => 'Abgeschlossen',
        'cancelled' => 'Storniert',
    ];

    public const ASSIGN_STATUSES = [
        'planned' => 'Geplant',
        'active' => 'Im Einsatz',
        'returned' => 'Zurück',
        'cancelled' => 'Storniert',
    ];

    public const RESULTS = [
        'pending' => 'Offen',
        'dried' => 'Vollständig getrocknet',
        'interrupted' => 'Unterbrochen',
        'follow_up' => 'Folgemaßnahmen erforderlich',
    ];

    public const DAMAGE_CAUSES = [
        'leitungswasser' => 'Leitungswasserschaden',
        'rohrbruch' => 'Rohrbruch',
        'hochwasser' => 'Hochwasser / Starkregen',
        'loeschwasser' => 'Löschwasser',
        'undichtigkeit' => 'Undichtigkeit / Leckage',
        'neubau' => 'Neubau-Austrocknung',
        'sonstiges' => 'Sonstiges',
    ];

    public const MOISTURE_UNITS = [
        'digits' => 'Digits',
        'percent' => '% Masse',
        'cm' => 'CM-%',
        'rh' => '% r.F. (Material)',
    ];

    public const VOLTAGES = ['230 V', '400 V', '12 V', '24 V'];

    public static function tablesReady(): bool
    {
        return db()->tableExists('drying_devices')
            && db()->tableExists('drying_cases')
            && db()->tableExists('drying_case_devices');
    }

    public static function customerLabel(array $row): string
    {
        $company = trim((string) ($row['company_name'] ?? ''));
        if ($company !== '') {
            return $company;
        }
        $name = trim((string) ($row['first_name'] ?? '') . ' ' . (string) ($row['last_name'] ?? ''));
        return $name !== '' ? $name : 'Kunde #' . (int) ($row['customer_id'] ?? $row['id'] ?? 0);
    }

    public static function formatDate(?string $value, string $empty = '–'): string
    {
        if ($value === null || $value === '' || $value === '0000-00-00') {
            return $empty;
        }
        $ts = strtotime($value);
        return $ts ? date('d.m.Y', $ts) : $empty;
    }

    public static function formatDateTime(?string $value, string $empty = '–'): string
    {
        if ($value === null || $value === '' || strpos((string) $value, '0000-00-00') === 0) {
            return $empty;
        }
        $ts = strtotime($value);
        return $ts ? date('d.m.Y H:i', $ts) : $empty;
    }

    public static function dec(?string $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }
        $value = str_replace(',', '.', $value);
        return is_numeric($value) ? $value : null;
    }

    public static function nextInventoryNumber(): string
    {
        $row = db()->fetchOne(
            "SELECT inventory_number FROM drying_devices WHERE inventory_number LIKE 'TG-%' ORDER BY id DESC LIMIT 1"
        );
        $n = 1;
        if ($row && preg_match('/TG-(\d+)/', (string) $row['inventory_number'], $m)) {
            $n = ((int) $m[1]) + 1;
        }
        return 'TG-' . str_pad((string) $n, 4, '0', STR_PAD_LEFT);
    }

    public static function nextCaseNumber(): string
    {
        $year = date('Y');
        $row = db()->fetchOne(
            'SELECT case_number FROM drying_cases WHERE case_number LIKE ? ORDER BY id DESC LIMIT 1',
            ['TL-' . $year . '-%']
        );
        $n = 1;
        if ($row && preg_match('/TL-\d{4}-(\d+)/', (string) $row['case_number'], $m)) {
            $n = ((int) $m[1]) + 1;
        }
        return 'TL-' . $year . '-' . str_pad((string) $n, 4, '0', STR_PAD_LEFT);
    }

    /** @param array<string,mixed> $filters */
    private static function deviceWhere(array $filters): array
    {
        $where = ['1=1'];
        $params = [];
        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            $where[] = '(d.inventory_number LIKE ? OR d.name LIKE ? OR d.brand LIKE ? OR d.type_model LIKE ? OR d.serial_number LIKE ?)';
            $like = '%' . $search . '%';
            array_push($params, $like, $like, $like, $like, $like);
        }
        if (($filters['category'] ?? '') !== '') {
            $where[] = 'd.category = ?';
            $params[] = $filters['category'];
        }
        if (($filters['status'] ?? '') !== '') {
            $where[] = 'd.status = ?';
            $params[] = $filters['status'];
        }
        return [implode(' AND ', $where), $params];
    }

    /** @param array<string,mixed> $filters */
    public static function getDevices(array $filters = [], int $limit = 200, int $offset = 0): array
    {
        [$where, $params] = self::deviceWhere($filters);
        $sql = "SELECT d.*,
            (SELECT c.case_number FROM drying_case_devices cd
             JOIN drying_cases c ON c.id = cd.case_id
             WHERE cd.device_id = d.id AND cd.assignment_status IN ('planned','active')
             ORDER BY FIELD(cd.assignment_status,'active','planned') LIMIT 1) AS current_case_number,
            (SELECT cd.case_id FROM drying_case_devices cd
             WHERE cd.device_id = d.id AND cd.assignment_status IN ('planned','active')
             ORDER BY FIELD(cd.assignment_status,'active','planned') LIMIT 1) AS current_case_id,
            (SELECT COALESCE(NULLIF(TRIM(cu.company_name),''), CONCAT(IFNULL(cu.first_name,''),' ',IFNULL(cu.last_name,'')))
             FROM drying_case_devices cd
             JOIN drying_cases c ON c.id = cd.case_id
             JOIN customers cu ON cu.id = c.customer_id
             WHERE cd.device_id = d.id AND cd.assignment_status IN ('planned','active')
             ORDER BY FIELD(cd.assignment_status,'active','planned') LIMIT 1) AS current_customer
            FROM drying_devices d
            WHERE {$where}
            ORDER BY d.inventory_number ASC
            LIMIT " . (int) $limit . ' OFFSET ' . (int) $offset;
        return db()->fetchAll($sql, $params);
    }

    /** @param array<string,mixed> $filters */
    public static function countDevices(array $filters = []): int
    {
        [$where, $params] = self::deviceWhere($filters);
        $row = db()->fetchOne("SELECT COUNT(*) AS c FROM drying_devices d WHERE {$where}", $params);
        return (int) ($row['c'] ?? 0);
    }

    public static function getDevice(int $id): ?array
    {
        $row = db()->fetchOne('SELECT * FROM drying_devices WHERE id = ?', [$id]);
        return $row ?: null;
    }

    /** @param array<string,mixed> $data */
    public static function saveDevice(array $data, int $id = 0): int
    {
        $inv = trim((string) ($data['inventory_number'] ?? ''));
        if ($inv === '') {
            $inv = self::nextInventoryNumber();
        }
        $payload = [
            'inventory_number' => $inv,
            'name' => trim((string) ($data['name'] ?? '')),
            'category' => (string) ($data['category'] ?? 'condensation'),
            'brand' => self::nullIfEmpty($data['brand'] ?? null),
            'type_model' => self::nullIfEmpty($data['type_model'] ?? null),
            'serial_number' => self::nullIfEmpty($data['serial_number'] ?? null),
            'year_of_manufacture' => self::intOrNull($data['year_of_manufacture'] ?? null),
            'power_kw' => self::dec($data['power_kw'] ?? null),
            'consumption_kwh_per_hour' => self::dec($data['consumption_kwh_per_hour'] ?? null),
            'dehumidification_l_per_day' => self::dec($data['dehumidification_l_per_day'] ?? null),
            'air_flow_m3h' => self::dec($data['air_flow_m3h'] ?? null),
            'voltage' => self::nullIfEmpty($data['voltage'] ?? null),
            'current_a' => self::dec($data['current_a'] ?? null),
            'noise_db' => self::dec($data['noise_db'] ?? null),
            'weight_kg' => self::dec($data['weight_kg'] ?? null),
            'has_condensate_pump' => !empty($data['has_condensate_pump']) ? 1 : 0,
            'has_hygrostat' => !empty($data['has_hygrostat']) ? 1 : 0,
            'has_energy_meter' => !empty($data['has_energy_meter']) ? 1 : 0,
            'hour_meter_current' => self::dec($data['hour_meter_current'] ?? '0') ?? '0',
            'energy_meter_current' => self::dec($data['energy_meter_current'] ?? '0') ?? '0',
            'purchase_date' => self::nullIfEmpty($data['purchase_date'] ?? null),
            'purchase_price' => self::dec($data['purchase_price'] ?? null),
            'supplier_id' => self::intOrNull($data['supplier_id'] ?? null),
            'article_id' => self::intOrNull($data['article_id'] ?? null),
            'daily_rate' => self::dec($data['daily_rate'] ?? null),
            'warehouse_location' => self::nullIfEmpty($data['warehouse_location'] ?? null),
            'status' => (string) ($data['status'] ?? 'available'),
            'next_maintenance_date' => self::nullIfEmpty($data['next_maintenance_date'] ?? null),
            'notes' => self::nullIfEmpty($data['notes'] ?? null),
        ];
        if ($payload['name'] === '') {
            throw new InvalidArgumentException('Bezeichnung ist Pflicht.');
        }
        if (db()->columnExists('drying_devices', 'kwh_per_day')) {
            $kwhDay = self::dec($data['kwh_per_day'] ?? null);
            if ($kwhDay === null || (float) $kwhDay <= 0) {
                throw new InvalidArgumentException('Verbrauch kWh je Tag ist Pflicht und muss größer als 0 sein.');
            }
            $payload['kwh_per_day'] = $kwhDay;
        }
        if (!isset(self::CATEGORIES[$payload['category']])) {
            $payload['category'] = 'other';
        }
        if (!isset(self::DEVICE_STATUSES[$payload['status']])) {
            $payload['status'] = 'available';
        }
        if ($id > 0) {
            db()->update('drying_devices', $payload, 'id = ?', [$id]);
            return $id;
        }
        $payload['created_by'] = (int) ($data['created_by'] ?? 0) ?: null;
        return (int) db()->insert('drying_devices', $payload);
    }

    public static function deleteDevice(int $id): void
    {
        $open = db()->fetchOne(
            'SELECT id FROM drying_case_devices WHERE device_id = ? LIMIT 1',
            [$id]
        );
        if ($open) {
            throw new RuntimeException('Gerät hat eine Einsatzhistorie und kann nicht gelöscht werden.');
        }
        db()->delete('drying_devices', 'id = ?', [$id]);
    }

    public static function getDeviceAssignments(int $deviceId): array
    {
        return db()->fetchAll(
            "SELECT cd.*, c.case_number, c.title, c.status AS case_status, c.customer_id, c.project_id,
                    COALESCE(NULLIF(TRIM(cu.company_name),''), CONCAT(IFNULL(cu.first_name,''),' ',IFNULL(cu.last_name,''))) AS customer_name,
                    p.project_number, p.name AS project_name
             FROM drying_case_devices cd
             JOIN drying_cases c ON c.id = cd.case_id
             JOIN customers cu ON cu.id = c.customer_id
             LEFT JOIN projects p ON p.id = c.project_id
             WHERE cd.device_id = ?
             ORDER BY COALESCE(cd.deployed_at, cd.planned_from, cd.created_at) DESC",
            [$deviceId]
        );
    }

    public static function getDeviceReadings(int $deviceId, int $limit = 50): array
    {
        return db()->fetchAll(
            'SELECT r.*, c.case_number
             FROM drying_meter_readings r
             LEFT JOIN drying_cases c ON c.id = r.case_id
             WHERE r.device_id = ?
             ORDER BY r.reading_at DESC
             LIMIT ' . (int) $limit,
            [$deviceId]
        );
    }

    /** @param array<string,mixed> $data */
    public static function addMeterReading(array $data): int
    {
        $deviceId = (int) ($data['device_id'] ?? 0);
        $device = self::getDevice($deviceId);
        if (!$device) {
            throw new InvalidArgumentException('Gerät nicht gefunden.');
        }
        $hours = self::dec($data['hour_meter'] ?? null);
        $kwh = self::dec($data['energy_meter_kwh'] ?? null);
        $at = trim((string) ($data['reading_at'] ?? ''));
        if ($at === '') {
            $at = date('Y-m-d H:i:s');
        } else {
            $at = str_replace('T', ' ', $at);
            if (strlen($at) === 16) {
                $at .= ':00';
            }
        }
        $id = (int) db()->insert('drying_meter_readings', [
            'device_id' => $deviceId,
            'case_id' => self::intOrNull($data['case_id'] ?? null),
            'case_device_id' => self::intOrNull($data['case_device_id'] ?? null),
            'reading_at' => $at,
            'hour_meter' => $hours,
            'energy_meter_kwh' => $kwh,
            'recorded_by' => self::intOrNull($data['recorded_by'] ?? null),
            'notes' => self::nullIfEmpty($data['notes'] ?? null),
        ]);
        $upd = [];
        if ($hours !== null) {
            $upd['hour_meter_current'] = $hours;
        }
        if ($kwh !== null) {
            $upd['energy_meter_current'] = $kwh;
        }
        if ($upd !== []) {
            db()->update('drying_devices', $upd, 'id = ?', [$deviceId]);
        }
        return $id;
    }

    /** @param array<string,mixed> $filters */
    private static function caseWhere(array $filters): array
    {
        $where = ['1=1'];
        $params = [];
        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            $where[] = '(c.case_number LIKE ? OR c.title LIKE ? OR c.insurance_claim_number LIKE ? OR c.insurance_company LIKE ?)';
            $like = '%' . $search . '%';
            array_push($params, $like, $like, $like, $like);
        }
        if (($filters['status'] ?? '') !== '') {
            $where[] = 'c.status = ?';
            $params[] = $filters['status'];
        }
        if (!empty($filters['customer_id'])) {
            $where[] = 'c.customer_id = ?';
            $params[] = (int) $filters['customer_id'];
        }
        if (!empty($filters['project_id'])) {
            $where[] = 'c.project_id = ?';
            $params[] = (int) $filters['project_id'];
        }
        return [implode(' AND ', $where), $params];
    }

    /** @param array<string,mixed> $filters */
    public static function getCases(array $filters = [], int $limit = 200, int $offset = 0): array
    {
        [$where, $params] = self::caseWhere($filters);
        return db()->fetchAll(
            "SELECT c.*,
                    COALESCE(NULLIF(TRIM(cu.company_name),''), CONCAT(IFNULL(cu.first_name,''),' ',IFNULL(cu.last_name,''))) AS customer_name,
                    p.project_number, p.name AS project_name,
                    o.offer_number, ord.order_number, i.invoice_number,
                    (SELECT COUNT(*) FROM drying_case_devices cd WHERE cd.case_id = c.id AND cd.assignment_status IN ('planned','active','returned')) AS device_count
             FROM drying_cases c
             JOIN customers cu ON cu.id = c.customer_id
             LEFT JOIN projects p ON p.id = c.project_id
             LEFT JOIN offers o ON o.id = c.offer_id
             LEFT JOIN orders ord ON ord.id = c.order_id
             LEFT JOIN invoices i ON i.id = c.invoice_id
             WHERE {$where}
             ORDER BY c.created_at DESC
             LIMIT " . (int) $limit . ' OFFSET ' . (int) $offset,
            $params
        );
    }

    /** @param array<string,mixed> $filters */
    public static function countCases(array $filters = []): int
    {
        [$where, $params] = self::caseWhere($filters);
        $row = db()->fetchOne("SELECT COUNT(*) AS c FROM drying_cases c WHERE {$where}", $params);
        return (int) ($row['c'] ?? 0);
    }

    public static function getCase(int $id): ?array
    {
        $row = db()->fetchOne(
            "SELECT c.*,
                    cu.company_name, cu.first_name, cu.last_name, cu.street, cu.zip_code, cu.city,
                    cu.phone, cu.email, cu.customer_number,
                    p.project_number, p.name AS project_name, p.project_address,
                    o.offer_number, ord.order_number, i.invoice_number,
                    CONCAT(IFNULL(u.first_name,''),' ',IFNULL(u.last_name,'')) AS technician_name
             FROM drying_cases c
             JOIN customers cu ON cu.id = c.customer_id
             LEFT JOIN projects p ON p.id = c.project_id
             LEFT JOIN offers o ON o.id = c.offer_id
             LEFT JOIN orders ord ON ord.id = c.order_id
             LEFT JOIN invoices i ON i.id = c.invoice_id
             LEFT JOIN users u ON u.id = c.technician_id
             WHERE c.id = ?",
            [$id]
        );
        return $row ?: null;
    }

    /** @param array<string,mixed> $data */
    public static function saveCase(array $data, int $id = 0): int
    {
        $customerId = (int) ($data['customer_id'] ?? 0);
        if ($customerId <= 0) {
            throw new InvalidArgumentException('Kunde ist Pflicht.');
        }
        $title = trim((string) ($data['title'] ?? ''));
        if ($title === '') {
            $title = 'Trocknungseinsatz';
        }
        $nr = trim((string) ($data['case_number'] ?? ''));
        if ($nr === '') {
            $nr = self::nextCaseNumber();
        }
        $payload = [
            'case_number' => $nr,
            'customer_id' => $customerId,
            'project_id' => self::intOrNull($data['project_id'] ?? null),
            'offer_id' => self::intOrNull($data['offer_id'] ?? null),
            'order_id' => self::intOrNull($data['order_id'] ?? null),
            'invoice_id' => self::intOrNull($data['invoice_id'] ?? null),
            'status' => (string) ($data['status'] ?? 'planned'),
            'title' => $title,
            'object_street' => self::nullIfEmpty($data['object_street'] ?? null),
            'object_zip' => self::nullIfEmpty($data['object_zip'] ?? null),
            'object_city' => self::nullIfEmpty($data['object_city'] ?? null),
            'room_description' => self::nullIfEmpty($data['room_description'] ?? null),
            'area_m2' => self::dec($data['area_m2'] ?? null),
            'damage_date' => self::nullIfEmpty($data['damage_date'] ?? null),
            'damage_cause' => self::nullIfEmpty($data['damage_cause'] ?? null),
            'damage_type' => self::nullIfEmpty($data['damage_type'] ?? null),
            'insurance_company' => self::nullIfEmpty($data['insurance_company'] ?? null),
            'insurance_policy_number' => self::nullIfEmpty($data['insurance_policy_number'] ?? null),
            'insurance_claim_number' => self::nullIfEmpty($data['insurance_claim_number'] ?? null),
            'insurance_contact' => self::nullIfEmpty($data['insurance_contact'] ?? null),
            'electricity_rate_per_kwh' => self::dec($data['electricity_rate_per_kwh'] ?? null),
            'planned_start' => self::nullIfEmpty($data['planned_start'] ?? null),
            'planned_end' => self::nullIfEmpty($data['planned_end'] ?? null),
            'actual_start' => self::nullIfEmpty($data['actual_start'] ?? null),
            'actual_end' => self::nullIfEmpty($data['actual_end'] ?? null),
            'drying_result' => (string) ($data['drying_result'] ?? 'pending'),
            'result_notes' => self::nullIfEmpty($data['result_notes'] ?? null),
            'technician_id' => self::intOrNull($data['technician_id'] ?? null),
            'notes' => self::nullIfEmpty($data['notes'] ?? null),
        ];
        if (!isset(self::CASE_STATUSES[$payload['status']])) {
            $payload['status'] = 'planned';
        }
        if (!isset(self::RESULTS[$payload['drying_result']])) {
            $payload['drying_result'] = 'pending';
        }
        if ($id > 0) {
            db()->update('drying_cases', $payload, 'id = ?', [$id]);
            return $id;
        }
        $payload['created_by'] = (int) ($data['created_by'] ?? 0) ?: null;
        return (int) db()->insert('drying_cases', $payload);
    }

    public static function deleteCase(int $id): void
    {
        db()->delete('drying_cases', 'id = ?', [$id]);
    }

    public static function getCaseDevices(int $caseId): array
    {
        return db()->fetchAll(
            'SELECT cd.*, d.inventory_number, d.name, d.category, d.brand, d.type_model,
                    d.serial_number, d.power_kw, d.consumption_kwh_per_hour, d.daily_rate,
                    d.hour_meter_current, d.energy_meter_current, d.has_energy_meter, d.status AS device_status
             FROM drying_case_devices cd
             JOIN drying_devices d ON d.id = cd.device_id
             WHERE cd.case_id = ?
             ORDER BY FIELD(cd.assignment_status,\'active\',\'planned\',\'returned\',\'cancelled\'), d.inventory_number',
            [$caseId]
        );
    }

    /** @param array<string,mixed> $data */
    public static function assignDevice(array $data): int
    {
        $caseId = (int) ($data['case_id'] ?? 0);
        $deviceId = (int) ($data['device_id'] ?? 0);
        $case = self::getCase($caseId);
        $device = self::getDevice($deviceId);
        if (!$case || !$device) {
            throw new InvalidArgumentException('Einsatz oder Gerät nicht gefunden.');
        }
        $busy = db()->fetchOne(
            "SELECT id FROM drying_case_devices WHERE device_id = ? AND assignment_status IN ('planned','active') LIMIT 1",
            [$deviceId]
        );
        if ($busy) {
            throw new RuntimeException('Gerät ist bereits geplant oder im Einsatz.');
        }
        $status = (string) ($data['assignment_status'] ?? 'planned');
        if (!isset(self::ASSIGN_STATUSES[$status]) || $status === 'returned' || $status === 'cancelled') {
            $status = 'planned';
        }
        $id = (int) db()->insert('drying_case_devices', [
            'case_id' => $caseId,
            'device_id' => $deviceId,
            'assignment_status' => $status,
            'planned_from' => self::nullIfEmpty($data['planned_from'] ?? null) ?: ($case['planned_start'] ?? null),
            'planned_to' => self::nullIfEmpty($data['planned_to'] ?? null) ?: ($case['planned_end'] ?? null),
            'deployed_at' => $status === 'active' ? date('Y-m-d H:i:s') : null,
            'hour_meter_start' => $status === 'active' ? $device['hour_meter_current'] : null,
            'energy_meter_start' => $status === 'active' ? $device['energy_meter_current'] : null,
            'room_location' => self::nullIfEmpty($data['room_location'] ?? null),
            'notes' => self::nullIfEmpty($data['notes'] ?? null),
        ]);
        if ($status === 'active') {
            self::addMeterReading([
                'device_id' => $deviceId,
                'case_id' => $caseId,
                'case_device_id' => $id,
                'hour_meter' => $device['hour_meter_current'],
                'energy_meter_kwh' => $device['energy_meter_current'],
                'recorded_by' => $data['recorded_by'] ?? null,
                'notes' => 'Startzählerstand bei Aufstellung',
            ]);
        }
        self::syncDeviceStatus($deviceId);
        return $id;
    }

    public static function startAssignment(int $assignmentId, ?int $userId = null): void
    {
        $row = db()->fetchOne('SELECT * FROM drying_case_devices WHERE id = ?', [$assignmentId]);
        if (!$row) {
            throw new InvalidArgumentException('Zuordnung nicht gefunden.');
        }
        $device = self::getDevice((int) $row['device_id']);
        if (!$device) {
            throw new InvalidArgumentException('Gerät nicht gefunden.');
        }
        db()->update('drying_case_devices', [
            'assignment_status' => 'active',
            'deployed_at' => $row['deployed_at'] ?: date('Y-m-d H:i:s'),
            'hour_meter_start' => $row['hour_meter_start'] ?? $device['hour_meter_current'],
            'energy_meter_start' => $row['energy_meter_start'] ?? $device['energy_meter_current'],
        ], 'id = ?', [$assignmentId]);
        $case = self::getCase((int) $row['case_id']);
        if ($case && $case['status'] === 'planned') {
            db()->update('drying_cases', [
                'status' => 'active',
                'actual_start' => $case['actual_start'] ?: date('Y-m-d'),
            ], 'id = ?', [$row['case_id']]);
        }
        self::addMeterReading([
            'device_id' => (int) $row['device_id'],
            'case_id' => (int) $row['case_id'],
            'case_device_id' => $assignmentId,
            'hour_meter' => $device['hour_meter_current'],
            'energy_meter_kwh' => $device['energy_meter_current'],
            'recorded_by' => $userId,
            'notes' => 'Startzählerstand bei Aufstellung',
        ]);
        self::syncDeviceStatus((int) $row['device_id']);
    }

    public static function returnAssignment(int $assignmentId, ?int $userId = null, ?string $hourEnd = null, ?string $kwhEnd = null): void
    {
        $row = db()->fetchOne('SELECT * FROM drying_case_devices WHERE id = ?', [$assignmentId]);
        if (!$row) {
            throw new InvalidArgumentException('Zuordnung nicht gefunden.');
        }
        $device = self::getDevice((int) $row['device_id']);
        $hours = self::dec($hourEnd) ?? ($device['hour_meter_current'] ?? null);
        $kwh = self::dec($kwhEnd) ?? ($device['energy_meter_current'] ?? null);
        db()->update('drying_case_devices', [
            'assignment_status' => 'returned',
            'returned_at' => date('Y-m-d H:i:s'),
            'hour_meter_end' => $hours,
            'energy_meter_end' => $kwh,
        ], 'id = ?', [$assignmentId]);
        self::addMeterReading([
            'device_id' => (int) $row['device_id'],
            'case_id' => (int) $row['case_id'],
            'case_device_id' => $assignmentId,
            'hour_meter' => $hours,
            'energy_meter_kwh' => $kwh,
            'recorded_by' => $userId,
            'notes' => 'Endzählerstand bei Abbau',
        ]);
        self::syncDeviceStatus((int) $row['device_id']);
    }

    public static function cancelAssignment(int $assignmentId): void
    {
        $row = db()->fetchOne('SELECT * FROM drying_case_devices WHERE id = ?', [$assignmentId]);
        if (!$row) {
            return;
        }
        db()->update('drying_case_devices', ['assignment_status' => 'cancelled'], 'id = ?', [$assignmentId]);
        self::syncDeviceStatus((int) $row['device_id']);
    }

    public static function syncDeviceStatus(int $deviceId): void
    {
        $device = self::getDevice($deviceId);
        if (!$device || in_array($device['status'], ['defective', 'retired', 'maintenance'], true)) {
            return;
        }
        $active = db()->fetchOne(
            "SELECT assignment_status FROM drying_case_devices WHERE device_id = ? AND assignment_status IN ('planned','active') ORDER BY FIELD(assignment_status,'active','planned') LIMIT 1",
            [$deviceId]
        );
        $status = 'available';
        if ($active) {
            $status = $active['assignment_status'] === 'active' ? 'deployed' : 'reserved';
        }
        db()->update('drying_devices', ['status' => $status], 'id = ?', [$deviceId]);
    }

    public static function startCase(int $caseId): void
    {
        $case = self::getCase($caseId);
        if (!$case) {
            throw new InvalidArgumentException('Einsatz nicht gefunden.');
        }
        db()->update('drying_cases', [
            'status' => 'active',
            'actual_start' => $case['actual_start'] ?: date('Y-m-d'),
        ], 'id = ?', [$caseId]);
    }

    public static function completeCase(int $caseId, string $result = 'dried', ?string $notes = null): void
    {
        foreach (self::getCaseDevices($caseId) as $asg) {
            if (($asg['assignment_status'] ?? '') === 'active') {
                self::returnAssignment((int) $asg['id']);
            } elseif (($asg['assignment_status'] ?? '') === 'planned') {
                self::cancelAssignment((int) $asg['id']);
            }
        }
        if (!isset(self::RESULTS[$result])) {
            $result = 'dried';
        }
        db()->update('drying_cases', [
            'status' => 'completed',
            'actual_end' => date('Y-m-d'),
            'drying_result' => $result,
            'result_notes' => $notes,
        ], 'id = ?', [$caseId]);
    }

    public static function getMeasurementPoints(int $caseId): array
    {
        return db()->fetchAll(
            'SELECT * FROM drying_measurement_points WHERE case_id = ? ORDER BY sort_order ASC, id ASC',
            [$caseId]
        );
    }

    /** @param array<string,mixed> $data */
    public static function addMeasurementPoint(array $data): int
    {
        $name = trim((string) ($data['name'] ?? ''));
        if ($name === '') {
            throw new InvalidArgumentException('Messstelle ist Pflicht.');
        }
        $max = db()->fetchOne('SELECT MAX(sort_order) AS m FROM drying_measurement_points WHERE case_id = ?', [(int) $data['case_id']]);
        return (int) db()->insert('drying_measurement_points', [
            'case_id' => (int) $data['case_id'],
            'name' => $name,
            'material' => self::nullIfEmpty($data['material'] ?? null),
            'is_reference' => !empty($data['is_reference']) ? 1 : 0,
            'location_note' => self::nullIfEmpty($data['location_note'] ?? null),
            'sort_order' => ((int) ($max['m'] ?? 0)) + 10,
        ]);
    }

    public static function getMeasurements(int $caseId): array
    {
        return db()->fetchAll(
            "SELECT m.*, p.name AS point_name, p.material, p.is_reference,
                    CONCAT(IFNULL(u.first_name,''),' ',IFNULL(u.last_name,'')) AS technician_name
             FROM drying_measurements m
             LEFT JOIN drying_measurement_points p ON p.id = m.measurement_point_id
             LEFT JOIN users u ON u.id = m.technician_id
             WHERE m.case_id = ?
             ORDER BY m.measured_at DESC, m.id DESC",
            [$caseId]
        );
    }

    /** @param array<string,mixed> $data */
    public static function addMeasurement(array $data): int
    {
        $at = trim((string) ($data['measured_at'] ?? ''));
        if ($at === '') {
            $at = date('Y-m-d H:i:s');
        } else {
            $at = str_replace('T', ' ', $at);
            if (strlen($at) === 16) {
                $at .= ':00';
            }
        }
        $unit = (string) ($data['moisture_unit'] ?? 'digits');
        if (!isset(self::MOISTURE_UNITS[$unit])) {
            $unit = 'digits';
        }
        return (int) db()->insert('drying_measurements', [
            'case_id' => (int) $data['case_id'],
            'measurement_point_id' => self::intOrNull($data['measurement_point_id'] ?? null),
            'measured_at' => $at,
            'material_moisture' => self::dec($data['material_moisture'] ?? null),
            'moisture_unit' => $unit,
            'air_humidity_rh' => self::dec($data['air_humidity_rh'] ?? null),
            'air_temp_c' => self::dec($data['air_temp_c'] ?? null),
            'technician_id' => self::intOrNull($data['technician_id'] ?? null),
            'notes' => self::nullIfEmpty($data['notes'] ?? null),
        ]);
    }

    /**
     * Strom- und Laufzeitnachweis für Versicherung.
     *
     * Betriebsstunden: dokumentierter Stundenzähler (Start/Ende am Einsatz),
     * sonst durchgehende Laufzeit von Aufstellung bis Abbau bzw. jetzt.
     * kWh: dokumentierte Zählerdifferenz am Einsatz, sonst kW × Betriebsstunden.
     * Der Geräte-Gesamtzähler darf nicht als Einsatz-Ende gelten.
     *
     * @return array{devices:list<array<string,mixed>>,hours:float,kwh:float,cost:float,days:int,rate:float}
     */
    public static function calculateEnergy(array $case): array
    {
        $devices = isset($case['id']) ? self::getCaseDevices((int) $case['id']) : [];
        $rate = (float) ($case['electricity_rate_per_kwh'] ?? 0);
        $out = [];
        $sumHours = 0.0;
        $sumKwh = 0.0;
        foreach ($devices as $d) {
            $status = (string) ($d['assignment_status'] ?? '');
            if ($status === 'cancelled' || $status === 'planned') {
                $out[] = [
                    'row' => $d,
                    'hours' => 0.0,
                    'kwh' => 0.0,
                    'kwh_meter' => 0.0,
                    'kwh_calc' => 0.0,
                    'kw' => self::devicePowerKw($d),
                    'method' => $status === 'planned' ? 'Noch nicht aufgestellt' : '–',
                    'days' => 0,
                    'cost' => 0.0,
                ];
                continue;
            }

            $startH = self::toFloatOrNull($d['hour_meter_start'] ?? null);
            $endH = self::toFloatOrNull($d['hour_meter_end'] ?? null);
            $hoursMeter = ($startH !== null && $endH !== null) ? max(0.0, $endH - $startH) : 0.0;
            $hoursRuntime = self::assignmentElapsedHours($d);
            $hours = $hoursMeter > 0 ? $hoursMeter : $hoursRuntime;

            $startK = self::toFloatOrNull($d['energy_meter_start'] ?? null);
            $endK = self::toFloatOrNull($d['energy_meter_end'] ?? null);
            $kwhMeter = ($startK !== null && $endK !== null) ? max(0.0, $endK - $startK) : 0.0;

            $kw = self::devicePowerKw($d);
            $kwhCalc = round($hours * $kw, 2);
            $kwh = $kwhMeter > 0 ? round($kwhMeter, 2) : $kwhCalc;
            if ($kwhMeter > 0) {
                $method = 'Zählerstand';
            } elseif ($hoursMeter > 0 && $kw > 0) {
                $method = 'Berechnung (kW × Betriebsstunden-Zähler)';
            } elseif ($hoursRuntime > 0 && $kw > 0) {
                $method = 'Berechnung (kW × Laufzeit)';
            } else {
                $method = '–';
            }

            $from = $d['deployed_at'] ?: ($d['planned_from'] ?? null);
            $to = $d['returned_at'] ?: null;
            $days = 0;
            if ($from) {
                $endTs = $to ? strtotime((string) $to) : time();
                $days = max(1, (int) ceil(($endTs - strtotime((string) $from)) / 86400));
            }

            $out[] = [
                'row' => $d,
                'hours' => $hours,
                'kwh' => $kwh,
                'kwh_meter' => $kwhMeter,
                'kwh_calc' => $kwhCalc,
                'kw' => $kw,
                'method' => $method,
                'days' => $days,
                'cost' => $rate > 0 ? $kwh * $rate : 0.0,
            ];
            $sumHours += $hours;
            $sumKwh += $kwh;
        }

        $start = $case['actual_start'] ?: ($case['planned_start'] ?? null);
        $end = $case['actual_end'] ?: date('Y-m-d');
        $caseDays = 0;
        if ($start) {
            $caseDays = max(1, (int) ceil((strtotime((string) $end) - strtotime((string) $start)) / 86400) + 1);
        }

        return [
            'devices' => $out,
            'hours' => $sumHours,
            'kwh' => $sumKwh,
            'cost' => $rate > 0 ? $sumKwh * $rate : 0.0,
            'days' => $caseDays,
            'rate' => $rate,
        ];
    }

    public static function getDashboardStats(): array
    {
        $devices = db()->fetchOne(
            "SELECT COUNT(*) AS total,
                    SUM(status = 'available') AS available,
                    SUM(status = 'reserved') AS reserved,
                    SUM(status = 'deployed') AS deployed,
                    SUM(status IN ('maintenance','defective')) AS blocked
             FROM drying_devices"
        ) ?: [];
        $cases = db()->fetchOne(
            "SELECT SUM(status = 'planned') AS planned,
                    SUM(status = 'active') AS active,
                    SUM(status = 'completed') AS completed
             FROM drying_cases"
        ) ?: [];
        return [
            'devices_total' => (int) ($devices['total'] ?? 0),
            'available' => (int) ($devices['available'] ?? 0),
            'reserved' => (int) ($devices['reserved'] ?? 0),
            'deployed' => (int) ($devices['deployed'] ?? 0),
            'blocked' => (int) ($devices['blocked'] ?? 0),
            'cases_planned' => (int) ($cases['planned'] ?? 0),
            'cases_active' => (int) ($cases['active'] ?? 0),
            'cases_completed' => (int) ($cases['completed'] ?? 0),
        ];
    }

    public static function getAvailableDevices(): array
    {
        return db()->fetchAll(
            "SELECT * FROM drying_devices WHERE status IN ('available') ORDER BY inventory_number"
        );
    }

    public static function getLookupsForCustomer(int $customerId): array
    {
        $projects = [];
        $offers = [];
        $orders = [];
        $invoices = [];
        if ($customerId > 0) {
            $projects = db()->fetchAll(
                'SELECT id, project_number, name, project_address FROM projects WHERE customer_id = ? ORDER BY created_at DESC',
                [$customerId]
            );
            if (db()->tableExists('offers')) {
                $offers = db()->fetchAll(
                    'SELECT id, offer_number FROM offers WHERE customer_id = ? ORDER BY created_at DESC LIMIT 80',
                    [$customerId]
                );
            }
            if (db()->tableExists('orders')) {
                $orders = db()->fetchAll(
                    'SELECT id, order_number FROM orders WHERE customer_id = ? ORDER BY created_at DESC LIMIT 80',
                    [$customerId]
                );
            }
            if (db()->tableExists('invoices')) {
                $invoices = db()->fetchAll(
                    'SELECT id, invoice_number FROM invoices WHERE customer_id = ? ORDER BY created_at DESC LIMIT 80',
                    [$customerId]
                );
            }
        }
        return compact('projects', 'offers', 'orders', 'invoices');
    }

    public static function statusChip(string $status, string $kind = 'device'): string
    {
        $map = $kind === 'case' ? self::CASE_STATUSES : ($kind === 'assign' ? self::ASSIGN_STATUSES : self::DEVICE_STATUSES);
        $label = $map[$status] ?? (self::RESULTS[$status] ?? $status);
        $cls = 'dry-chip';
        if (in_array($status, ['available', 'completed', 'returned', 'dried'], true)) {
            $cls .= ' dry-chip-ok';
        } elseif (in_array($status, ['deployed', 'active'], true)) {
            $cls .= ' dry-chip-on';
        } elseif (in_array($status, ['reserved', 'planned', 'pending'], true)) {
            $cls .= ' dry-chip-plan';
        } elseif (in_array($status, ['defective', 'cancelled', 'interrupted'], true)) {
            $cls .= ' dry-chip-bad';
        } else {
            $cls .= ' dry-chip-muted';
        }
        return '<span class="' . $cls . '">' . htmlspecialchars($label) . '</span>';
    }

    private static function toFloatOrNull($value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }
        return (float) $value;
    }

    private static function devicePowerKw(array $device): float
    {
        $kw = self::toFloatOrNull($device['consumption_kwh_per_hour'] ?? null);
        if ($kw !== null) {
            return $kw;
        }
        return self::toFloatOrNull($device['power_kw'] ?? null) ?? 0.0;
    }

    /** Durchgehende Laufzeit in Stunden (Bautrockner laufen 24 h/Tag). */
    private static function assignmentElapsedHours(array $assignment): float
    {
        $from = $assignment['deployed_at'] ?? null;
        if ($from === null || $from === '') {
            return 0.0;
        }
        $to = $assignment['returned_at'] ?? null;
        if ($to === null || $to === '') {
            $to = date('Y-m-d H:i:s');
        }
        $sec = strtotime((string) $to) - strtotime((string) $from);
        return $sec > 0 ? round($sec / 3600, 2) : 0.0;
    }

    private static function nullIfEmpty($value): ?string
    {
        $value = trim((string) $value);
        return $value === '' ? null : $value;
    }

    private static function intOrNull($value): ?int
    {
        if ($value === null || $value === '' || (int) $value <= 0) {
            return null;
        }
        return (int) $value;
    }
}
