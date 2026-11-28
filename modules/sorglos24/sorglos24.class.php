<?php
/**
 * Branchenfunktionen Sorglos24 auf MasterDesk Pro.
 */
class Sorglos24
{
    public const DAMAGE_TYPES = [
        'B' => 'Brandschaden',
        'W' => 'Wasserschaden',
        'S' => 'Sanierung',
        'R' => 'Renovierung',
    ];

    public const MILESTONES = [
        'ms_anfrage' => 'Anfrage',
        'ms_erstkontakt' => 'Erstkontakt',
        'ms_besichtigung' => 'Besichtigung',
        'ms_freigabe' => 'Freigabe',
        'ms_ausfuehrung' => 'in Ausführung',
        'ms_fertig' => 'Fertiggestellt',
    ];

    public const LEVELS = [
        'genossenschaft' => 'Genossenschaft',
        'privatperson' => 'Privatperson',
        'weg' => 'WEG',
        'top' => 'Top',
    ];

    public const LINE_STATUSES = [
        'offen' => 'offen',
        'in_arbeit' => 'in Arbeit',
        'erledigt' => 'erledigt',
        'maengel' => 'Mängel',
    ];

    public const REPORT_STATUSES = [
        'draft' => 'Entwurf',
        'completed' => 'Abgeschlossen',
        'signed' => 'Unterschrieben',
    ];

    public const DOC_FOLDERS = [
        'offer' => 'Angebote',
        'order' => 'Aufträge',
        'invoice' => 'Rechnungen',
        'work_report' => 'Arbeitsberichte',
        'mail' => 'E-Mail',
    ];

    public static function ready(): bool
    {
        return db()->columnExists('customers', 'org_level') && db()->tableExists('project_customers');
    }

    public static function applyCustomerFields(array &$row, array $data, ?int $selfId = null): void
    {
        if (!db()->columnExists('customers', 'org_level')) {
            return;
        }
        $level = trim((string) ($data['org_level'] ?? ''));
        if (!isset(self::LEVELS[$level])) {
            $level = '';
        }
        $parent = (int) ($data['parent_id'] ?? 0);
        if ($selfId !== null && $parent === $selfId) {
            throw new Exception('Ein Datensatz kann nicht unter sich selbst hängen.');
        }
        if ($level === 'genossenschaft' || $level === 'privatperson') {
            $parent = 0;
        }
        if ($level === 'weg') {
            self::assertParentLevel($parent, 'genossenschaft', 'Eine WEG hängt an genau einer Genossenschaft.');
        } elseif ($level === 'top') {
            self::assertParentLevel($parent, 'weg', 'Ein Top hängt an genau einer WEG.');
        } elseif ($parent > 0 && $level === '') {
            throw new Exception('Bitte die Ebene wählen, wenn ein übergeordneter Datensatz gesetzt ist.');
        }
        if ($level === 'privatperson' && $selfId) {
            $child = db()->fetchOne("SELECT id FROM customers WHERE parent_id = ? AND org_level = 'weg' LIMIT 1", [$selfId]);
            if ($child) {
                throw new Exception('Unter einer Privatperson liegt keine WEG.');
            }
        }
        $row['org_level'] = $level !== '' ? $level : null;
        $row['parent_id'] = ($level === 'weg' || $level === 'top') ? $parent : null;
        if (db()->columnExists('customers', 'customer_kind')) {
            $row['customer_kind'] = in_array($level, ['genossenschaft', 'privatperson'], true) ? $level : null;
        }
        $prefix = self::nullTrim($data['org_prefix'] ?? null);
        if (in_array($level, ['genossenschaft', 'privatperson', 'weg', 'top'], true) && $prefix === null) {
            throw new Exception('Das Präfix ist auf dieser Ebene Pflicht.');
        }
        $row['org_prefix'] = $prefix;
        $row['house_number'] = self::nullTrim($data['house_number'] ?? null);
        $row['top_label'] = self::nullTrim($data['top_label'] ?? null);
        if (db()->columnExists('customers', 'staircase')) {
            $row['staircase'] = self::nullTrim($data['staircase'] ?? null);
        }
        if (db()->columnExists('customers', 'floor_label')) {
            $row['floor_label'] = self::nullTrim($data['floor_label'] ?? null);
        }
        $row['district'] = self::nullTrim($data['district'] ?? null);
    }

    private static function assertParentLevel(int $parentId, string $level, string $message): void
    {
        if ($parentId <= 0) {
            throw new Exception($message);
        }
        $parent = db()->fetchOne('SELECT org_level FROM customers WHERE id = ?', [$parentId]);
        if (!$parent || (string) ($parent['org_level'] ?? '') !== $level) {
            throw new Exception($message);
        }
    }

    public static function applyContactFields(array &$row, array $data, bool $isNew): void
    {
        if (db()->columnExists('customer_contacts', 'contact_kind')) {
            $kind = (string) ($data['contact_kind'] ?? 'ansprechpartner');
            $allowed = ['mieter' => 'mieter', 'eigentuemer' => 'eigentuemer'];
            $row['contact_kind'] = $allowed[$kind] ?? 'ansprechpartner';
        }
        if (db()->columnExists('customer_contacts', 'is_active')) {
            if ($isNew && !array_key_exists('is_active', $data)) {
                $row['is_active'] = 1;
            } else {
                $row['is_active'] = !empty($data['is_active']) ? 1 : 0;
            }
        }
    }

    public static function contactKindLabel(string $kind): string
    {
        if ($kind === 'mieter') {
            return 'Mieter';
        }
        if ($kind === 'eigentuemer') {
            return 'Eigentümer';
        }
        return 'Ansprechpartner';
    }

    public static function customerLabel(array $c): string
    {
        $name = trim((string) ($c['company_name'] ?? ''));
        if ($name === '') {
            $name = trim(((string) ($c['first_name'] ?? '')) . ' ' . ((string) ($c['last_name'] ?? '')));
        }
        $prefix = trim((string) ($c['org_prefix'] ?? ''));
        $levelKey = (string) ($c['org_level'] ?? '');
        $level = self::LEVELS[$levelKey] ?? '';
        if ($levelKey === 'top') {
            $topLabel = trim((string) ($c['top_label'] ?? ''));
            if ($topLabel !== '') {
                if (!preg_match('/^top\b/iu', $topLabel)) {
                    $topLabel = 'Top ' . $topLabel;
                }
                $level = $topLabel;
            }
        }
        $bits = array_filter([$prefix, $level, $name]);
        return implode(' · ', $bits);
    }

    /**
     * @param array<string,mixed> $data
     * @return array{customer_ids:list<int>,staff_ids:list<int>}
     */
    public static function pullProjectExtras(array &$data): array
    {
        if (!self::ready()) {
            throw new Exception('Die Datenbank ist noch nicht auf dem Sorglos24-Stand. Seite neu laden.');
        }
        $type = strtoupper(trim((string) ($data['damage_type'] ?? '')));
        if (!self::typeAllowed($type, false)) {
            throw new Exception('Bitte eine aktive Projektart wählen.');
        }
        $data['damage_type'] = $type;
        $data['short_description'] = self::nullTrim($data['short_description'] ?? null);
        $statusIds = self::intList($data['status_ids'] ?? []);
        unset($data['status_ids'], $data['customer_ids_present']);
        if (!db()->tableExists('project_statuses')) {
            foreach (array_keys(self::MILESTONES) as $col) {
                if (db()->columnExists('projects', $col)) {
                    $data[$col] = !empty($data[$col]) ? 1 : 0;
                }
            }
        } else {
            foreach (array_keys(self::MILESTONES) as $col) {
                unset($data[$col]);
            }
        }
        foreach (['site_street', 'site_house_no', 'site_staircase', 'site_floor', 'site_unit', 'site_zip', 'site_city'] as $col) {
            if (!db()->columnExists('projects', $col)) {
                unset($data[$col]);
                continue;
            }
            $data[$col] = self::nullTrim($data[$col] ?? null);
        }
        $customerIds = self::intList($data['customer_ids'] ?? []);
        $staffIds = self::intList($data['staff_ids'] ?? []);
        unset($data['customer_ids'], $data['staff_ids'], $data['return']);
        if ($customerIds === []) {
            $fallback = (int) ($data['customer_id'] ?? 0);
            if ($fallback > 0) {
                $customerIds = [$fallback];
            }
        }
        if ($customerIds === []) {
            throw new Exception('Bitte mindestens einen Kunden, eine WEG oder ein Top auswählen.');
        }
        self::assertProjectCustomers($customerIds);
        if ($staffIds === []) {
            throw new Exception('Bitte mindestens einen Mitarbeiter zuordnen.');
        }
        $data['customer_id'] = self::mainCustomerId($customerIds);
        $data['manager_id'] = $staffIds[0];
        $address = trim((string) ($data['project_address'] ?? ''));
        if ($address === '' && !empty($data['site_street'])) {
            $data['project_address'] = self::composeAddress($data);
        }
        return ['customer_ids' => $customerIds, 'staff_ids' => $staffIds, 'status_ids' => $statusIds];
    }

    public static function allocateProjectNumber(string $type): string
    {
        $type = strtoupper(trim($type));
        if (!self::typeAllowed($type, true)) {
            throw new Exception('Diese Projektart ist für neue Projekte nicht wählbar.');
        }
        $year = (int) date('Y');
        $yy = substr((string) $year, -2);
        $likeNew = $type . $yy . '-%';
        $likeOld = $type . '-' . $year . '-%';
        $ownTx = !db()->inTransaction();
        if ($ownTx) {
            db()->beginTransaction();
        }
        try {
            $rows = db()->fetchAll(
                "SELECT project_number FROM projects
                 WHERE damage_type = ? AND (project_number LIKE ? OR project_number LIKE ?)
                 FOR UPDATE",
                [$type, $likeNew, $likeOld]
            );
            $max = 0;
            foreach ($rows as $row) {
                $number = (string) ($row['project_number'] ?? '');
                if (preg_match('/^(?:' . preg_quote($type, '/') . $yy . '-|' . preg_quote($type, '/') . '-' . $year . '-)(\d+)$/', $number, $m)) {
                    $max = max($max, (int) $m[1]);
                }
            }
            $number = $type . $yy . '-' . str_pad((string) ($max + 1), 3, '0', STR_PAD_LEFT);
            if ($ownTx) {
                db()->commit();
            }
            return $number;
        } catch (Exception $e) {
            if ($ownTx && db()->inTransaction()) {
                db()->rollback();
            }
            throw $e;
        }
    }

    /**
     * @param array{customer_ids:list<int>,staff_ids:list<int>} $extras
     */
    public static function storeProjectExtras(int $projectId, array $extras): void
    {
        db()->delete('project_customers', 'project_id = ?', [$projectId]);
        foreach ($extras['customer_ids'] as $cid) {
            $role = self::linkRole($cid);
            db()->insert('project_customers', [
                'project_id' => $projectId,
                'customer_id' => $cid,
                'link_role' => $role,
            ]);
        }
        db()->delete('project_members', 'project_id = ?', [$projectId]);
        foreach ($extras['staff_ids'] as $uid) {
            db()->insert('project_members', [
                'project_id' => $projectId,
                'user_id' => $uid,
            ]);
        }
        if (array_key_exists('status_ids', $extras)) {
            self::replaceStatusFlags($projectId, $extras['status_ids']);
        }
        self::indexProject($projectId);
    }

    public static function linkRole(int $customerId): string
    {
        $row = db()->fetchOne('SELECT org_level FROM customers WHERE id = ?', [$customerId]);
        $level = (string) ($row['org_level'] ?? '');
        if ($level === 'weg' || $level === 'top') {
            return $level;
        }
        return 'haupt';
    }

    /** @return list<int> */
    public static function projectCustomerIds(int $projectId): array
    {
        if (!db()->tableExists('project_customers')) {
            return [];
        }
        $rows = db()->fetchAll('SELECT customer_id FROM project_customers WHERE project_id = ? ORDER BY id', [$projectId]);
        return array_map(static fn ($r) => (int) $r['customer_id'], $rows);
    }

    /** @return list<int> */
    public static function projectMemberIds(int $projectId): array
    {
        if (!db()->tableExists('project_members')) {
            return [];
        }
        $rows = db()->fetchAll('SELECT user_id FROM project_members WHERE project_id = ? ORDER BY id', [$projectId]);
        return array_map(static fn ($r) => (int) $r['user_id'], $rows);
    }

    public static function suggestFromCustomers(array $ids): array
    {
        $ids = array_values(array_filter(array_map('intval', $ids)));
        if ($ids === []) {
            return self::emptySuggestion();
        }
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $rows = db()->fetchAll("SELECT * FROM customers WHERE id IN ($ph)", $ids);
        $byId = [];
        foreach ($rows as $row) {
            $byId[(int) $row['id']] = $row;
        }
        $tops = [];
        $wegs = [];
        foreach ($ids as $id) {
            $row = $byId[$id] ?? null;
            if (!$row) {
                continue;
            }
            if (($row['org_level'] ?? '') === 'top') {
                $tops[] = $row;
            } elseif (($row['org_level'] ?? '') === 'weg') {
                $wegs[] = $row;
            }
        }
        if (count($tops) === 1) {
            $top = $tops[0];
            $parent = !empty($top['parent_id']) ? db()->fetchOne('SELECT * FROM customers WHERE id = ?', [(int) $top['parent_id']]) : $top;
            $unit = trim((string) ($top['top_label'] ?? ''));
            $place = $unit !== '' ? ('Top ' . $unit) : trim((string) (($parent['house_number'] ?? '') ?: ($top['house_number'] ?? '')));
            return self::suggestion(
                trim((string) (($parent['street'] ?? '') ?: ($top['street'] ?? ''))),
                trim((string) (($parent['house_number'] ?? '') ?: ($top['house_number'] ?? ''))),
                trim((string) ($top['staircase'] ?? '')),
                trim((string) ($top['floor_label'] ?? '')),
                $unit,
                trim((string) (($parent['zip_code'] ?? '') ?: ($top['zip_code'] ?? ''))),
                trim((string) (($parent['city'] ?? '') ?: ($top['city'] ?? ''))),
                $place
            );
        }
        if (count($tops) > 1) {
            $labels = [];
            $parentId = (int) ($tops[0]['parent_id'] ?? 0);
            foreach ($tops as $top) {
                $label = trim((string) ($top['top_label'] ?? ''));
                if ($label === '') {
                    $label = trim((string) ($top['company_name'] ?? ''));
                }
                if ($label !== '') {
                    $labels[] = $label;
                }
            }
            $weg = $parentId > 0 ? db()->fetchOne('SELECT * FROM customers WHERE id = ?', [$parentId]) : null;
            return self::suggestion(
                trim((string) ($weg['street'] ?? '')),
                trim((string) ($weg['house_number'] ?? '')),
                '',
                '',
                '',
                trim((string) ($weg['zip_code'] ?? '')),
                trim((string) ($weg['city'] ?? '')),
                'Top ' . implode(', ', $labels)
            );
        }
        $src = $wegs[0] ?? ($rows[0] ?? []);
        $person = trim((string) ($src['company_name'] ?? ''));
        if ($person === '') {
            $person = trim(((string) ($src['first_name'] ?? '')) . ' ' . ((string) ($src['last_name'] ?? '')));
        }
        $unit = trim((string) ($src['top_label'] ?? ''));
        $suggestion = self::suggestion(
            trim((string) ($src['street'] ?? '')),
            trim((string) ($src['house_number'] ?? '')),
            trim((string) ($src['staircase'] ?? '')),
            trim((string) ($src['floor_label'] ?? '')),
            $unit,
            trim((string) ($src['zip_code'] ?? '')),
            trim((string) ($src['city'] ?? '')),
            $unit !== '' ? ('Top ' . $unit) : trim((string) ($src['house_number'] ?? ''))
        );
        if (($src['org_level'] ?? '') === 'privatperson' && $person !== '') {
            $suggestion['name'] = trim($person . ($suggestion['name'] !== '' ? ', ' . $suggestion['name'] : ''));
        }
        return $suggestion;
    }

    public static function setMilestone(int $projectId, string $column, int $value): void
    {
        if (!isset(self::MILESTONES[$column]) || !db()->columnExists('projects', $column)) {
            return;
        }
        db()->update('projects', [$column => $value ? 1 : 0], 'id = ?', [$projectId]);
    }

    public static function deploymentVisible(array $row, array $query): bool
    {
        if (!empty($query['f_project']) && (int) ($row['project_id'] ?? 0) !== (int) $query['f_project']) {
            return false;
        }
        if (!empty($query['f_customer']) && (int) ($row['customer_id'] ?? 0) !== (int) $query['f_customer']) {
            $pid = (int) ($row['project_id'] ?? 0);
            $cid = (int) $query['f_customer'];
            $hit = $pid > 0 && db()->fetchOne(
                'SELECT 1 FROM project_customers WHERE project_id = ? AND customer_id = ?',
                [$pid, $cid]
            );
            if (!$hit && (int) ($row['customer_id'] ?? 0) !== $cid) {
                return false;
            }
        }
        if (!empty($query['f_user'])) {
            $uid = (int) $query['f_user'];
            $hit = (int) ($row['assigned_user_id'] ?? 0) === $uid;
            if (!$hit && db()->tableExists('deployment_staff') && !empty($row['id'])) {
                $hit = (bool) db()->fetchOne(
                    'SELECT 1 FROM deployment_staff WHERE deployment_id = ? AND user_id = ?',
                    [(int) $row['id'], $uid]
                );
            }
            if (!$hit) {
                return false;
            }
        }
        $district = trim((string) ($query['f_district'] ?? ''));
        if ($district !== '') {
            $have = self::districtForDeployment($row);
            if (mb_strtolower($have) !== mb_strtolower($district)) {
                return false;
            }
        }
        return true;
    }

    public static function districtForDeployment(array $row): string
    {
        $cid = (int) ($row['customer_id'] ?? 0);
        if ($cid > 0 && db()->columnExists('customers', 'district')) {
            $c = db()->fetchOne('SELECT district FROM customers WHERE id = ?', [$cid]);
            if (trim((string) ($c['district'] ?? '')) !== '') {
                return trim((string) $c['district']);
            }
        }
        $pid = (int) ($row['project_id'] ?? 0);
        if ($pid <= 0 || !db()->columnExists('customers', 'district')) {
            return '';
        }
        $linked = db()->fetchOne(
            "SELECT c.district FROM project_customers pc
             JOIN customers c ON c.id = pc.customer_id
             WHERE pc.project_id = ? AND c.district IS NOT NULL AND c.district <> ''
             ORDER BY FIELD(pc.link_role, 'weg', 'top', 'haupt'), pc.id
             LIMIT 1",
            [$pid]
        );
        if ($linked) {
            return trim((string) $linked['district']);
        }
        $own = db()->fetchOne(
            'SELECT c.district FROM projects p JOIN customers c ON c.id = p.customer_id WHERE p.id = ?',
            [$pid]
        );
        return trim((string) ($own['district'] ?? ''));
    }

    public static function assertUserAvailable(int $userId, string $date): void
    {
        if ($userId <= 0 || !db()->tableExists('staff_absences')) {
            return;
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return;
        }
        if (self::userBlockedOn($userId, $date)) {
            throw new Exception('Der Mitarbeiter ist an diesem Tag nicht einplanbar (Urlaub oder Krankenstand).');
        }
    }

    public static function userBlockedOn(int $userId, string $date): bool
    {
        $vac = db()->fetchOne(
            "SELECT id FROM staff_absences
             WHERE user_id = ? AND kind = 'vacation' AND status = 'approved'
               AND start_date <= ? AND (end_date IS NULL OR end_date >= ?)
             LIMIT 1",
            [$userId, $date, $date]
        );
        if ($vac) {
            return true;
        }
        $hasProv = db()->columnExists('staff_absences', 'provisional_end');
        $provSql = $hasProv
            ? "OR (return_date IS NULL AND provisional_end IS NOT NULL AND provisional_end > ?)"
            : '';
        $params = [$userId, $date, $date];
        if ($hasProv) {
            $params[] = $date;
        }
        $sick = db()->fetchOne(
            "SELECT id FROM staff_absences
             WHERE user_id = ? AND kind = 'sick' AND status IN ('active','closed')
               AND start_date <= ?
               AND (
                    (return_date IS NOT NULL AND return_date > ?)
                    {$provSql}
                    OR (return_date IS NULL" . ($hasProv ? " AND provisional_end IS NULL" : '') . " AND status = 'active')
               )
             LIMIT 1",
            $params
        );
        return (bool) $sick;
    }

    public static function categories(): array
    {
        $file = __DIR__ . '/../trockenlegung/trockenlegung.service.class.php';
        if (is_file($file)) {
            require_once $file;
            if (class_exists('TrockenlegungService')) {
                return TrockenlegungService::CATEGORIES;
            }
        }
        return ['condensation' => 'Kondensationstrockner', 'other' => 'Sonstiges'];
    }

    public static function addDemand(int $projectId, string $category, int $quantity): void
    {
        $cats = self::categories();
        if (!isset($cats[$category])) {
            throw new Exception('Unbekannte Gerätekategorie.');
        }
        if ($quantity < 1) {
            throw new Exception('Die Stückzahl muss mindestens 1 sein.');
        }
        db()->insert('drying_demands', [
            'project_id' => $projectId,
            'category' => $category,
            'quantity' => $quantity,
        ]);
    }

    public static function bookByScan(int $projectId, string $code, int $userId): array
    {
        $code = trim($code);
        $code = preg_replace('/^MDDRY:/i', '', $code) ?? $code;
        $device = db()->fetchOne('SELECT * FROM drying_devices WHERE inventory_number = ?', [$code]);
        if (!$device) {
            throw new Exception('Kein Gerät mit dieser Nummer.');
        }
        $open = db()->fetchOne(
            'SELECT id FROM drying_bookings WHERE device_id = ? AND returned_at IS NULL LIMIT 1',
            [(int) $device['id']]
        );
        if ($open) {
            throw new Exception('Dieses Gerät ist bereits gebucht.');
        }
        $demands = db()->fetchAll(
            'SELECT * FROM drying_demands WHERE project_id = ? AND category = ? ORDER BY id',
            [$projectId, (string) $device['category']]
        );
        $demandId = null;
        foreach ($demands as $demand) {
            $used = db()->fetchOne(
                'SELECT COUNT(*) AS c FROM drying_bookings WHERE demand_id = ? AND returned_at IS NULL',
                [(int) $demand['id']]
            );
            if ((int) ($used['c'] ?? 0) < (int) $demand['quantity']) {
                $demandId = (int) $demand['id'];
                break;
            }
        }
        if ($demandId === null) {
            throw new Exception('Am Projekt ist kein freier Bedarf dieser Kategorie geplant.');
        }
        $id = (int) db()->insert('drying_bookings', [
            'project_id' => $projectId,
            'demand_id' => $demandId,
            'device_id' => (int) $device['id'],
            'booked_by' => $userId > 0 ? $userId : null,
            'booked_at' => date('Y-m-d H:i:s'),
        ]);
        if (db()->columnExists('drying_devices', 'status')) {
            db()->update('drying_devices', ['status' => 'deployed'], 'id = ?', [(int) $device['id']]);
        }
        return ['booking_id' => $id, 'inventory_number' => (string) $device['inventory_number'], 'name' => (string) $device['name']];
    }

    public static function returnDevice(int $bookingId, int $userId): void
    {
        $row = db()->fetchOne('SELECT * FROM drying_bookings WHERE id = ?', [$bookingId]);
        if (!$row || $row['returned_at']) {
            throw new Exception('Buchung nicht gefunden oder bereits zurückgegeben.');
        }
        db()->update('drying_bookings', [
            'returned_at' => date('Y-m-d H:i:s'),
            'returned_by' => $userId > 0 ? $userId : null,
        ], 'id = ?', [$bookingId]);
        $still = db()->fetchOne(
            'SELECT id FROM drying_bookings WHERE device_id = ? AND returned_at IS NULL LIMIT 1',
            [(int) $row['device_id']]
        );
        if (!$still && db()->columnExists('drying_devices', 'status')) {
            db()->update('drying_devices', ['status' => 'available'], 'id = ?', [(int) $row['device_id']]);
        }
    }

    /** @return list<array<string,mixed>> */
    public static function projectDevices(int $projectId, ?string $asOf = null): array
    {
        if (!db()->tableExists('drying_bookings') || !db()->tableExists('drying_devices')) {
            return [];
        }
        $kwh = db()->columnExists('drying_devices', 'kwh_per_day') ? ', d.kwh_per_day' : '';
        $rows = db()->fetchAll(
            "SELECT b.*, d.inventory_number, d.name, d.category {$kwh}
             FROM drying_bookings b
             JOIN drying_devices d ON d.id = b.device_id
             WHERE b.project_id = ?
             ORDER BY b.booked_at DESC",
            [$projectId]
        );
        foreach ($rows as &$row) {
            $row = array_merge($row, self::bookingEnergy($row, $asOf));
        }
        unset($row);
        return $rows;
    }

    public static function saveWorkReport(array $post, int $userId, array $files, ?int &$savedId = null): int
    {
        $projectId = (int) ($post['project_id'] ?? 0);
        $date = (string) ($post['work_date'] ?? '');
        if ($projectId <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            throw new Exception('Projekt und Datum sind erforderlich.');
        }
        $reportId = (int) ($post['report_id'] ?? 0);
        $existing = null;
        if ($reportId > 0) {
            $existing = db()->fetchOne('SELECT * FROM work_reports WHERE id = ?', [$reportId]);
            if (!$existing) {
                throw new Exception('Arbeitsbericht nicht gefunden.');
            }
        }

        [$timeEntries, $breaks, $breakSum, $net] = self::collectTimes($post);
        if ($timeEntries === []) {
            $fallback = self::parseDecimal($post['hours'] ?? null);
            if ($fallback !== null && $fallback >= 0) {
                $net = $fallback;
                $breakSum = 0.0;
            }
        }
        if ($net < 0) {
            throw new Exception('Stunden dürfen nicht negativ sein.');
        }

        $technician = (int) ($post['technician_id'] ?? 0);
        $description = self::nullTrim($post['work_description'] ?? ($post['notes'] ?? null));
        $status = (string) ($post['report_status'] ?? 'draft');
        if (!isset(self::REPORT_STATUSES[$status])) {
            $status = 'draft';
        }
        $payload = [
            'project_id' => $projectId,
            'order_id' => ((int) ($post['order_id'] ?? 0)) > 0 ? (int) $post['order_id'] : null,
            'work_date' => $date,
            'hours' => $net,
            'notes' => $description,
            'customer_id' => ((int) ($post['customer_id'] ?? 0)) > 0 ? (int) $post['customer_id'] : null,
            'weg_label' => self::nullTrim($post['weg_label'] ?? null),
            'top_label' => self::nullTrim($post['top_label'] ?? null),
            'site_street' => self::nullTrim($post['site_street'] ?? null),
            'site_zip' => self::nullTrim($post['site_zip'] ?? null),
            'site_city' => self::nullTrim($post['site_city'] ?? null),
            'type_brand' => !empty($post['type_brand']) ? 1 : 0,
            'type_water' => !empty($post['type_water']) ? 1 : 0,
            'type_sanierung' => !empty($post['type_sanierung']) ? 1 : 0,
            'type_renovierung' => !empty($post['type_renovierung']) ? 1 : 0,
            'type_other' => !empty($post['type_other']) ? 1 : 0,
            'type_other_text' => self::nullTrim($post['type_other_text'] ?? null),
            'customer_contact_name' => self::nullTrim($post['customer_contact_name'] ?? null),
            'customer_contact_phone' => self::nullTrim($post['customer_contact_phone'] ?? null),
            'work_description' => $description,
            'defects_found' => self::nullTrim($post['defects_found'] ?? null),
            'recommendations' => self::nullTrim($post['recommendations'] ?? null),
            'equipment_used' => self::nullTrim($post['equipment_used'] ?? null),
            'travel_km' => self::parseDecimal($post['travel_km'] ?? null),
            'travel_time_hours' => self::parseDecimal($post['travel_time_hours'] ?? null),
            'travel_note' => self::nullTrim($post['travel_note'] ?? null),
            'followup_date' => self::dateOrNull($post['followup_date'] ?? null),
            'technician_id' => $technician > 0 ? $technician : null,
            'signature_contractor' => self::normalizeSignature($post['signature_contractor'] ?? ''),
            'signature_customer' => self::normalizeSignature($post['signature_customer'] ?? ''),
            'report_status' => $status,
            'internal_notes' => self::nullTrim($post['internal_notes'] ?? null),
            'break_hours' => $breakSum,
            'net_hours' => $net,
        ];

        if ($existing) {
            if ($technician > 0) {
                $payload['user_id'] = $technician;
            }
            if (db()->columnExists('work_reports', 'report_number') && trim((string) ($existing['report_number'] ?? '')) === '') {
                $payload['report_number'] = self::nextReportNumber();
            }
            db()->update('work_reports', self::onlyColumns('work_reports', $payload), 'id = ?', [$reportId]);
        } else {
            $owner = $technician > 0 ? $technician : $userId;
            if ($owner <= 0) {
                throw new Exception('Kein Benutzer für die Zeiterfassung.');
            }
            $payload['user_id'] = $owner;
            if (db()->columnExists('work_reports', 'report_number')) {
                $payload['report_number'] = self::nextReportNumber();
            }
            $reportId = (int) db()->insert('work_reports', self::onlyColumns('work_reports', $payload));
        }

        $savedId = $reportId;
        try {
            self::saveTimeEntries($reportId, $timeEntries);
            self::saveBreaks($reportId, $breaks);
            self::saveMaterials($reportId, $post);
            $lineIds = self::saveLines($reportId, $post);
            self::syncPhotoMeta($reportId, $post);
            self::storeNewPhotos($reportId, $files, $post, $lineIds);
        } finally {
            self::syncReportHours($reportId);
            self::archiveWorkReportPdf($reportId);
        }

        return $reportId;
    }

    public static function syncReportHours(int $reportId): void
    {
        $report = db()->fetchOne('SELECT * FROM work_reports WHERE id = ?', [$reportId]);
        if (!$report || (int) ($report['user_id'] ?? 0) <= 0) {
            return;
        }
        $minutes = (int) round(((float) $report['hours']) * 60);
        $clock = '08:00:00';
        if (db()->tableExists('work_report_time_entries')) {
            $first = db()->fetchOne(
                'SELECT time_from FROM work_report_time_entries WHERE report_id = ? AND time_from IS NOT NULL ORDER BY sort_order, id LIMIT 1',
                [$reportId]
            );
            if ($first && !empty($first['time_from'])) {
                $clock = substr((string) $first['time_from'], 0, 8);
            }
        }
        $start = $report['work_date'] . ' ' . $clock;
        $endTs = strtotime($start);
        $end = date('Y-m-d H:i:s', ($endTs ?: time()) + ($minutes * 60));
        $label = 'Arbeitsbericht';
        if (!empty($report['report_number'])) {
            $label .= ' ' . $report['report_number'];
        }
        $entry = [
            'project_id' => (int) $report['project_id'],
            'user_id' => (int) $report['user_id'],
            'description' => $label,
            'start_time' => $start,
            'end_time' => $end,
            'duration_minutes' => $minutes,
            'billable' => 1,
        ];
        $existing = (int) ($report['time_entry_id'] ?? 0);
        if ($existing > 0 && db()->fetchOne('SELECT id FROM time_tracking WHERE id = ?', [$existing])) {
            db()->update('time_tracking', $entry, 'id = ?', [$existing]);
            return;
        }
        $newId = (int) db()->insert('time_tracking', $entry);
        db()->update('work_reports', ['time_entry_id' => $newId], 'id = ?', [$reportId]);
    }

    public static function orderItemsForProject(int $projectId): array
    {
        $order = db()->fetchOne(
            "SELECT id, order_number FROM orders WHERE project_id = ? AND status <> 'cancelled' ORDER BY id DESC LIMIT 1",
            [$projectId]
        );
        if (!$order) {
            return ['order' => null, 'items' => []];
        }
        $items = db()->fetchAll(
            'SELECT id, description, quantity, unit FROM order_items WHERE order_id = ? ORDER BY position, id',
            [(int) $order['id']]
        );
        return ['order' => $order, 'items' => $items];
    }

    public static function saveProjectMail(int $projectId, array $data, int $userId, ?int $mailId = null): int
    {
        $subject = trim((string) ($data['subject'] ?? ''));
        if ($projectId <= 0 || $subject === '') {
            throw new Exception('Projekt und Betreff sind erforderlich.');
        }
        $row = [
            'project_id' => $projectId,
            'subject' => mb_substr($subject, 0, 255),
            'body' => (string) ($data['body'] ?? ''),
            'from_addr' => self::nullTrim($data['from_addr'] ?? null),
            'to_addr' => self::nullTrim($data['to_addr'] ?? null),
            'created_by' => $userId > 0 ? $userId : null,
        ];
        if ($mailId) {
            unset($row['created_by']);
            db()->update('project_mails', $row, 'id = ? AND project_id = ?', [$mailId, $projectId]);
            $id = $mailId;
        } else {
            $id = (int) db()->insert('project_mails', $row);
        }
        $mail = db()->fetchOne('SELECT * FROM project_mails WHERE id = ?', [$id]);
        $eml = self::mailToEml($mail);
        self::storeProjectFile($projectId, self::DOC_FOLDERS['mail'], 'mail_' . $id . '.eml', $eml, 'message/rfc822', 'mail-' . $id);
        self::upsertIndex('mail', $id, $projectId, $subject, (string) ($mail['body'] ?? ''), 'mail.php?id=' . $id);
        return $id;
    }

    public static function forwardProjectMail(int $mailId, string $to, int $userId): void
    {
        $mail = db()->fetchOne('SELECT * FROM project_mails WHERE id = ?', [$mailId]);
        if (!$mail) {
            throw new Exception('E-Mail nicht gefunden.');
        }
        $to = trim($to);
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            throw new Exception('Bitte eine gültige Empfängeradresse angeben.');
        }
        $body = "Weiterleitung\n\n" . (string) $mail['body'];
        @mail($to, 'Fwd: ' . (string) $mail['subject'], $body, 'Content-Type: text/plain; charset=UTF-8');
        self::saveProjectMail((int) $mail['project_id'], [
            'subject' => 'Fwd: ' . (string) $mail['subject'],
            'body' => $body,
            'from_addr' => (string) ($mail['from_addr'] ?? ''),
            'to_addr' => $to,
        ], $userId);
    }

    public static function archiveDocumentPdf(string $type, int $id, string $binary, string $number): void
    {
        if (!isset(self::DOC_FOLDERS[$type]) || $binary === '' || !db()->tableExists('project_doc_files')) {
            return;
        }
        $table = $type === 'offer' ? 'offers' : ($type === 'order' ? 'orders' : ($type === 'invoice' ? 'invoices' : ''));
        if ($table === '' || !db()->columnExists($table, 'project_id')) {
            return;
        }
        $doc = db()->fetchOne("SELECT project_id FROM {$table} WHERE id = ?", [$id]);
        $projectId = (int) ($doc['project_id'] ?? 0);
        if ($projectId <= 0) {
            return;
        }
        $safe = preg_replace('/[^A-Za-z0-9._-]+/', '_', $number) ?: (string) $id;
        self::storeProjectFile(
            $projectId,
            self::DOC_FOLDERS[$type],
            $type . '_' . $safe . '.pdf',
            $binary,
            'application/pdf',
            $type . '-' . $id
        );
    }

    public static function archiveWorkReportPdf(int $reportId): void
    {
        try {
            $binary = self::renderWorkReportPdf($reportId);
        } catch (Throwable $e) {
            error_log('Arbeitsbericht-PDF: ' . $e->getMessage());
            return;
        }
        $report = db()->fetchOne('SELECT * FROM work_reports WHERE id = ?', [$reportId]);
        if (!$report || $binary === '') {
            return;
        }
        $name = trim((string) ($report['report_number'] ?? ''));
        if ($name === '') {
            $name = (string) $reportId;
        }
        $safe = preg_replace('/[^A-Za-z0-9._-]+/', '_', $name) ?: (string) $reportId;
        self::storeProjectFile(
            (int) $report['project_id'],
            self::DOC_FOLDERS['work_report'],
            'Arbeitsbericht_' . $safe . '.pdf',
            $binary,
            'application/pdf',
            'work-report-' . $reportId
        );
    }

    public static function renderWorkReportPdf(int $reportId): string
    {
        $bundle = self::workReportBundle($reportId);
        if (!$bundle) {
            return '';
        }
        $lib = __DIR__ . '/work_report_pdf_render.php';
        if (!is_file($lib)) {
            return '';
        }
        require_once $lib;
        return sorglos_render_work_report_pdf($bundle);
    }

    public static function workReportBundle(int $reportId): ?array
    {
        $report = db()->fetchOne('SELECT * FROM work_reports WHERE id = ?', [$reportId]);
        if (!$report) {
            return null;
        }
        $projectId = (int) $report['project_id'];
        $context = self::workReportProjectContext($projectId);
        $customerId = (int) ($report['customer_id'] ?? 0);
        if ($customerId <= 0) {
            $customerId = (int) ($context['customer_id'] ?? 0);
        }
        $customer = $customerId > 0 ? db()->fetchOne('SELECT * FROM customers WHERE id = ?', [$customerId]) : null;
        $techId = (int) ($report['technician_id'] ?? 0);
        if ($techId <= 0) {
            $techId = (int) ($report['user_id'] ?? 0);
        }
        $technician = $techId > 0
            ? db()->fetchOne('SELECT id, first_name, last_name FROM users WHERE id = ?', [$techId])
            : null;
        $order = null;
        if (!empty($report['order_id'])) {
            $order = db()->fetchOne('SELECT id, order_number FROM orders WHERE id = ?', [(int) $report['order_id']]);
        }
        return [
            'report' => $report,
            'project' => $context['project'] ?? [],
            'context' => $context,
            'customer' => $customer,
            'technician' => $technician,
            'order' => $order,
            'lines' => db()->fetchAll('SELECT * FROM work_report_lines WHERE report_id = ? ORDER BY id', [$reportId]),
            'photos' => db()->fetchAll('SELECT * FROM work_report_photos WHERE report_id = ? ORDER BY id', [$reportId]),
            'devices' => self::projectDevices($projectId, (string) ($report['work_date'] ?? date('Y-m-d'))),
            'time_entries' => db()->tableExists('work_report_time_entries')
                ? db()->fetchAll('SELECT * FROM work_report_time_entries WHERE report_id = ? ORDER BY sort_order, id', [$reportId])
                : [],
            'breaks' => db()->tableExists('work_report_breaks')
                ? db()->fetchAll('SELECT * FROM work_report_breaks WHERE report_id = ? ORDER BY sort_order, id', [$reportId])
                : [],
            'materials' => db()->tableExists('work_report_materials')
                ? db()->fetchAll('SELECT * FROM work_report_materials WHERE report_id = ? ORDER BY sort_order, id', [$reportId])
                : [],
        ];
    }

    /** @return array<string,mixed> */
    public static function workReportProjectContext(int $projectId): array
    {
        $empty = [
            'project' => [],
            'customer' => null,
            'weg' => null,
            'top' => null,
            'genossenschaft' => null,
            'weg_label' => '',
            'top_label' => '',
            'site_street' => '',
            'site_zip' => '',
            'site_city' => '',
            'contact_name' => '',
            'contact_phone' => '',
            'damage_type' => '',
            'customer_id' => 0,
            'devices' => [],
            'order' => null,
        ];
        if ($projectId <= 0) {
            return $empty;
        }
        $project = db()->fetchOne('SELECT * FROM projects WHERE id = ?', [$projectId]);
        if (!$project) {
            return $empty;
        }
        $links = [];
        if (db()->tableExists('project_customers')) {
            $links = db()->fetchAll(
                'SELECT c.*, pc.link_role FROM project_customers pc JOIN customers c ON c.id = pc.customer_id WHERE pc.project_id = ? ORDER BY pc.id',
                [$projectId]
            );
        }
        $weg = null;
        $top = null;
        $primary = null;
        foreach ($links as $row) {
            $level = (string) ($row['org_level'] ?? '');
            $role = (string) ($row['link_role'] ?? '');
            if (!$weg && ($level === 'weg' || $role === 'weg')) {
                $weg = $row;
            }
            if (!$top && ($level === 'top' || $role === 'top')) {
                $top = $row;
            }
            if (!$primary) {
                $primary = $row;
            }
        }
        if (!$primary && !empty($project['customer_id'])) {
            $primary = db()->fetchOne('SELECT * FROM customers WHERE id = ?', [(int) $project['customer_id']]);
        }
        if ($primary && !$weg && (($primary['org_level'] ?? '') === 'weg')) {
            $weg = $primary;
        }
        if ($primary && !$top && (($primary['org_level'] ?? '') === 'top')) {
            $top = $primary;
        }
        if ($top && !$weg && !empty($top['parent_id'])) {
            $parent = db()->fetchOne('SELECT * FROM customers WHERE id = ?', [(int) $top['parent_id']]);
            if ($parent && (($parent['org_level'] ?? '') === 'weg')) {
                $weg = $parent;
            }
        }
        $gen = null;
        if ($weg && !empty($weg['parent_id'])) {
            $parent = db()->fetchOne('SELECT * FROM customers WHERE id = ?', [(int) $weg['parent_id']]);
            if ($parent && (($parent['org_level'] ?? '') === 'genossenschaft')) {
                $gen = $parent;
            }
        }
        $client = $gen ?: ($weg ?: $primary);
        $addr = self::addressParts($weg ?: $top);
        if ($addr['street'] === '') {
            $addr = self::parseProjectAddress((string) ($project['project_address'] ?? ''));
        }
        if ($addr['street'] === '') {
            $addr = self::addressParts($client);
        }
        $contactName = '';
        $contactPhone = '';
        if ($top) {
            $person = trim(((string) ($top['first_name'] ?? '')) . ' ' . ((string) ($top['last_name'] ?? '')));
            $topLabel = self::formatTopLabel($top);
            if ($person === '') {
                $company = trim((string) ($top['company_name'] ?? ''));
                if ($company !== '' && mb_strtolower($company) !== mb_strtolower($topLabel)) {
                    $person = $company;
                }
            }
            $contactName = $person;
            $contactPhone = trim((string) ($top['phone'] ?? ''));
            if ($contactName === '' || $contactPhone === '') {
                $mc = self::mainContact((int) $top['id']);
                if ($contactName === '') {
                    $contactName = $mc['name'];
                }
                if ($contactPhone === '') {
                    $contactPhone = $mc['phone'];
                }
            }
        }
        if ($contactName === '' && $weg) {
            $mc = self::mainContact((int) $weg['id']);
            $contactName = $mc['name'];
            if ($contactPhone === '') {
                $contactPhone = $mc['phone'];
            }
        }
        if ($contactPhone === '' && $client) {
            $contactPhone = trim((string) ($client['phone'] ?? ''));
        }
        $order = self::orderItemsForProject($projectId);
        return [
            'project' => $project,
            'customer' => $client,
            'weg' => $weg,
            'top' => $top,
            'genossenschaft' => $gen,
            'weg_label' => self::formatWegLabel($weg),
            'top_label' => self::formatTopLabel($top),
            'site_street' => $addr['street'],
            'site_zip' => $addr['zip'],
            'site_city' => $addr['city'],
            'contact_name' => $contactName,
            'contact_phone' => $contactPhone,
            'damage_type' => strtoupper(trim((string) ($project['damage_type'] ?? ''))),
            'customer_id' => (int) ($client['id'] ?? 0),
            'devices' => self::projectDevices($projectId),
            'order' => $order['order'] ?? null,
        ];
    }

    public static function deviceLabelPdf(int $deviceId): string
    {
        $device = db()->fetchOne('SELECT * FROM drying_devices WHERE id = ?', [$deviceId]);
        if (!$device) {
            throw new Exception('Gerät nicht gefunden.');
        }
        $tcpdf = __DIR__ . '/../../vendor/tcpdf/tcpdf.php';
        if (!is_file($tcpdf)) {
            throw new Exception('PDF-Bibliothek fehlt.');
        }
        require_once $tcpdf;
        $pdf = new TCPDF('L', 'mm', [90, 50], true, 'UTF-8');
        $pdf->SetCreator('MasterDesk');
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(4, 4, 4);
        $pdf->AddPage();
        $pdf->SetFont('helvetica', 'B', 12);
        $cats = self::categories();
        $pdf->Write(0, (string) $device['inventory_number'], '', false, 'L', true);
        $pdf->SetFont('helvetica', '', 9);
        $pdf->Write(0, (string) $device['name'], '', false, 'L', true);
        $pdf->Write(0, $cats[$device['category']] ?? (string) $device['category'], '', false, 'L', true);
        $pdf->write2DBarcode('MDDRY:' . $device['inventory_number'], 'QRCODE,M', 62, 8, 22, 22);
        return $pdf->Output('', 'S');
    }

    public static function requestVacation(int $userId, string $start, string $end, string $note): void
    {
        self::assertDate($start);
        self::assertDate($end);
        if ($end < $start) {
            throw new Exception('Das Urlaubsende liegt vor dem Beginn.');
        }
        db()->insert('staff_absences', [
            'user_id' => $userId,
            'kind' => 'vacation',
            'status' => 'pending',
            'start_date' => $start,
            'end_date' => $end,
            'note' => self::nullTrim($note),
        ]);
    }

    public static function reportSick(int $userId, string $start, string $note): void
    {
        self::assertDate($start);
        db()->insert('staff_absences', [
            'user_id' => $userId,
            'kind' => 'sick',
            'status' => 'active',
            'start_date' => $start,
            'note' => self::nullTrim($note),
        ]);
    }

    public static function reportHealthy(int $absenceId, string $returnDate, int $userId): void
    {
        self::assertDate($returnDate);
        $row = db()->fetchOne('SELECT * FROM staff_absences WHERE id = ? AND kind = ?', [$absenceId, 'sick']);
        if (!$row) {
            throw new Exception('Krankmeldung nicht gefunden.');
        }
        if ((int) $row['user_id'] !== $userId && !self::isAbsenceRecipient($userId)) {
            throw new Exception('Diese Gesundmeldung darf nur der Mitarbeiter oder der Empfänger setzen.');
        }
        db()->update('staff_absences', [
            'return_date' => $returnDate,
            'status' => 'closed',
        ], 'id = ?', [$absenceId]);
    }

    public static function setProvisionalEnd(int $absenceId, string $date, int $userId): void
    {
        if (!self::isOffice($userId)) {
            throw new Exception('Das vorläufige Ende pflegt das Büro.');
        }
        self::assertDate($date);
        if (!db()->columnExists('staff_absences', 'provisional_end')) {
            throw new Exception('Die Datenbank ist noch nicht auf dem Stand für das vorläufige Ende.');
        }
        $row = db()->fetchOne('SELECT id FROM staff_absences WHERE id = ? AND kind = ?', [$absenceId, 'sick']);
        if (!$row) {
            throw new Exception('Krankmeldung nicht gefunden.');
        }
        db()->update('staff_absences', ['provisional_end' => $date], 'id = ?', [$absenceId]);
    }

    public static function reportSickFor(int $targetUserId, string $start, string $note, int $actorId): void
    {
        if ($targetUserId !== $actorId && !self::isOffice($actorId)) {
            throw new Exception('Krankmeldungen für andere legt das Büro an.');
        }
        self::reportSick($targetUserId, $start, $note);
    }

    public static function decideVacation(int $absenceId, string $decision, int $userId): void
    {
        if (!self::isAbsenceRecipient($userId)) {
            throw new Exception('Nur der festgelegte Empfänger darf Urlaub freigeben.');
        }
        if (!in_array($decision, ['approved', 'rejected'], true)) {
            throw new Exception('Unbekannte Entscheidung.');
        }
        db()->update('staff_absences', [
            'status' => $decision,
            'decided_by' => $userId,
        ], 'id = ? AND kind = ?', [$absenceId, 'vacation']);
    }

    public static function isAbsenceRecipient(int $userId): bool
    {
        $user = db()->fetchOne('SELECT id, role FROM users WHERE id = ?', [$userId]);
        if (!$user) {
            return false;
        }
        if (self::roleIsOffice((string) ($user['role'] ?? ''))) {
            return true;
        }
        $wantedUser = (int) self::setting('absence_recipient_user_id', '0');
        $wantedRole = (string) self::setting('absence_recipient_role', '');
        if ($wantedUser > 0 && $wantedUser === $userId) {
            return true;
        }
        return $wantedRole !== '' && $wantedRole === (string) $user['role'];
    }

    public static function roleIsOffice(string $role): bool
    {
        return in_array($role, ['admin', 'manager', 'buero'], true);
    }

    public static function isOffice(int $userId): bool
    {
        $user = db()->fetchOne('SELECT role FROM users WHERE id = ?', [$userId]);
        return $user && self::roleIsOffice((string) ($user['role'] ?? ''));
    }

    public static function isFieldUser(?array $user = null): bool
    {
        if ($user === null && class_exists('Auth')) {
            $user = Auth::getCurrentUser();
        }
        return (string) ($user['role'] ?? '') === 'monteur';
    }

    public static function denyFieldMasterData(): void
    {
        if (!self::isFieldUser()) {
            return;
        }
        http_response_code(403);
        echo 'Stammdaten werden im Büro gepflegt.';
        exit;
    }

    public static function denyFieldPrices(): void
    {
        if (!self::isFieldUser()) {
            return;
        }
        http_response_code(403);
        echo 'Die Field App zeigt keine Belegpreise.';
        exit;
    }

    public static function typeAllowed(string $code, bool $forNew): bool
    {
        $code = strtoupper(trim($code));
        if ($code === '' || strlen($code) > 4) {
            return false;
        }
        if (!db()->tableExists('project_types')) {
            return isset(self::DAMAGE_TYPES[$code]);
        }
        $row = db()->fetchOne('SELECT is_active FROM project_types WHERE code = ?', [$code]);
        if (!$row) {
            return isset(self::DAMAGE_TYPES[$code]);
        }
        return $forNew ? (int) $row['is_active'] === 1 : true;
    }

    /** @return list<array<string,mixed>> */
    public static function projectTypes(bool $activeOnly = false): array
    {
        if (!db()->tableExists('project_types')) {
            $rows = [];
            $sort = 0;
            foreach (self::DAMAGE_TYPES as $code => $name) {
                $rows[] = ['id' => 0, 'code' => $code, 'name' => $name, 'is_active' => 1, 'sort_order' => $sort];
                $sort += 10;
            }
            return $rows;
        }
        $sql = 'SELECT * FROM project_types';
        if ($activeOnly) {
            $sql .= ' WHERE is_active = 1';
        }
        $sql .= ' ORDER BY sort_order, name';
        return db()->fetchAll($sql);
    }

    public static function typeHasNumbersThisYear(string $code): bool
    {
        $code = strtoupper(trim($code));
        $year = date('Y');
        $yy = substr($year, -2);
        $row = db()->fetchOne(
            'SELECT id FROM projects WHERE damage_type = ? AND (project_number LIKE ? OR project_number LIKE ?) LIMIT 1',
            [$code, $code . $yy . '-%', $code . '-' . $year . '-%']
        );
        return (bool) $row;
    }

    /** @return list<array<string,mixed>> */
    public static function projectStatuses(bool $activeOnly = false): array
    {
        if (!db()->tableExists('project_statuses')) {
            $rows = [];
            $sort = 0;
            foreach (self::MILESTONES as $col => $name) {
                $rows[] = ['id' => 0, 'name' => $name, 'system_key' => $col, 'is_active' => 1, 'sort_order' => $sort, 'column' => $col];
                $sort += 10;
            }
            return $rows;
        }
        $sql = 'SELECT * FROM project_statuses';
        if ($activeOnly) {
            $sql .= ' WHERE is_active = 1';
        }
        $sql .= ' ORDER BY sort_order, id';
        return db()->fetchAll($sql);
    }

    /** @param list<int> $projectIds @return array<int,array<int,true>> */
    public static function statusFlagsFor(array $projectIds): array
    {
        $projectIds = array_values(array_filter(array_map('intval', $projectIds)));
        if ($projectIds === [] || !db()->tableExists('project_status_flags')) {
            return [];
        }
        $ph = implode(',', array_fill(0, count($projectIds), '?'));
        $rows = db()->fetchAll("SELECT project_id, status_id FROM project_status_flags WHERE project_id IN ($ph)", $projectIds);
        $map = [];
        foreach ($rows as $row) {
            $map[(int) $row['project_id']][(int) $row['status_id']] = true;
        }
        return $map;
    }

    /** @return list<int> */
    public static function projectStatusIds(int $projectId): array
    {
        $map = self::statusFlagsFor([$projectId]);
        return array_map('intval', array_keys($map[$projectId] ?? []));
    }

    public static function toggleStatus(int $projectId, int $statusId, int $value): void
    {
        if ($projectId <= 0 || $statusId <= 0 || !db()->tableExists('project_status_flags')) {
            return;
        }
        if ($value) {
            $exists = db()->fetchOne('SELECT 1 FROM project_status_flags WHERE project_id = ? AND status_id = ?', [$projectId, $statusId]);
            if (!$exists) {
                db()->insert('project_status_flags', ['project_id' => $projectId, 'status_id' => $statusId]);
            }
        } else {
            db()->delete('project_status_flags', 'project_id = ? AND status_id = ?', [$projectId, $statusId]);
        }
        self::syncStatusColumns($projectId);
    }

    /** @param list<int> $statusIds */
    public static function replaceStatusFlags(int $projectId, array $statusIds): void
    {
        if (!db()->tableExists('project_status_flags')) {
            return;
        }
        db()->delete('project_status_flags', 'project_id = ?', [$projectId]);
        foreach (array_values(array_unique(array_map('intval', $statusIds))) as $statusId) {
            if ($statusId > 0) {
                db()->insert('project_status_flags', ['project_id' => $projectId, 'status_id' => $statusId]);
            }
        }
        self::syncStatusColumns($projectId);
    }

    /** @return array<string,string> */
    public static function statusColumnMap(): array
    {
        return [
            'anfrage' => 'ms_anfrage',
            'erstkontakt' => 'ms_erstkontakt',
            'besichtigung' => 'ms_besichtigung',
            'freigabe' => 'ms_freigabe',
            'ausfuehrung' => 'ms_ausfuehrung',
            'fertig' => 'ms_fertig',
        ];
    }

    /** @param list<int> $customerIds */
    public static function assertProjectCustomers(array $customerIds): void
    {
        $ph = implode(',', array_fill(0, count($customerIds), '?'));
        $rows = db()->fetchAll("SELECT id, org_level, parent_id FROM customers WHERE id IN ($ph)", $customerIds);
        $privat = false;
        $topParents = [];
        foreach ($rows as $row) {
            $level = (string) ($row['org_level'] ?? '');
            if ($level === 'privatperson') {
                $privat = true;
            }
            if ($level === 'top') {
                $topParents[(int) ($row['parent_id'] ?? 0)] = true;
            }
        }
        if ($privat) {
            foreach ($rows as $row) {
                if (in_array((string) ($row['org_level'] ?? ''), ['weg', 'top'], true)) {
                    throw new Exception('Ein Privatprojekt hängt nur an der Person.');
                }
            }
        }
        if (count($topParents) > 1) {
            throw new Exception('Mehrere Tops müssen zur selben WEG gehören.');
        }
    }

    /** @param list<int> $customerIds */
    public static function mainCustomerId(array $customerIds): int
    {
        $ph = implode(',', array_fill(0, count($customerIds), '?'));
        $rows = db()->fetchAll("SELECT id, org_level FROM customers WHERE id IN ($ph)", $customerIds);
        $byLevel = [];
        foreach ($rows as $row) {
            $byLevel[(string) ($row['org_level'] ?? '')][] = (int) $row['id'];
        }
        foreach (['genossenschaft', 'privatperson', 'weg', 'top', ''] as $level) {
            if (!empty($byLevel[$level])) {
                return $byLevel[$level][0];
            }
        }
        return $customerIds[0];
    }

    /** @return array<string,string> */
    public static function emptySuggestion(): array
    {
        return self::suggestion('', '', '', '', '', '', '', '');
    }

    public static function suggestion(string $street, string $house, string $staircase, string $floor, string $unit, string $zip, string $city, string $namePlace): array
    {
        $name = trim($street . ' ' . $house);
        if ($namePlace !== '') {
            $name = trim($name . ($name !== '' ? ', ' : '') . $namePlace);
        }
        $place = trim($zip . ' ' . $city);
        if ($place !== '') {
            $name = trim($name . ($name !== '' ? ', ' : '') . $place);
        }
        $address = trim($street . ' ' . $house);
        if ($staircase !== '') {
            $address = trim($address . ', Stiege ' . $staircase);
        }
        if ($floor !== '') {
            $address = trim($address . ', Stock ' . $floor);
        }
        if ($unit !== '') {
            $address = trim($address . ', Top ' . $unit);
        }
        if ($place !== '') {
            $address .= ($address !== '' ? "\n" : '') . $place;
        }
        return [
            'name' => trim($name, " ,\n"),
            'address' => trim($address),
            'street' => $street,
            'house_no' => $house,
            'staircase' => $staircase,
            'floor' => $floor,
            'unit' => $unit,
            'zip' => $zip,
            'city' => $city,
        ];
    }

    /** @param array<string,mixed> $data */
    public static function composeAddress(array $data): string
    {
        return self::suggestion(
            (string) ($data['site_street'] ?? ''),
            (string) ($data['site_house_no'] ?? ''),
            (string) ($data['site_staircase'] ?? ''),
            (string) ($data['site_floor'] ?? ''),
            (string) ($data['site_unit'] ?? ''),
            (string) ($data['site_zip'] ?? ''),
            (string) ($data['site_city'] ?? ''),
            (string) ($data['site_unit'] ?? '') !== '' ? 'Top ' . $data['site_unit'] : (string) ($data['site_house_no'] ?? '')
        )['address'];
    }

    /** @param array<string,mixed> $booking @return array{from:string,to:string,days:int,kwh_per_day:float,energy:float} */
    public static function bookingEnergy(array $booking, ?string $asOf = null): array
    {
        $from = substr((string) ($booking['booked_at'] ?? ''), 0, 10);
        $returned = substr((string) ($booking['returned_at'] ?? ''), 0, 10);
        $to = $returned !== '' ? $returned : (($asOf && preg_match('/^\d{4}-\d{2}-\d{2}$/', $asOf)) ? $asOf : date('Y-m-d'));
        $days = 1;
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
            $diff = (int) floor((strtotime($to) - strtotime($from)) / 86400);
            $days = max(1, $diff + 1);
        }
        $kwh = (float) ($booking['kwh_per_day'] ?? 0);
        return [
            'from' => $from,
            'to' => $to,
            'days' => $days,
            'kwh_per_day' => $kwh,
            'energy' => round($days * $kwh, 2),
        ];
    }

    /** @return array<string,mixed> */
    public static function calendarBind(int $projectId): array
    {
        $project = db()->fetchOne('SELECT * FROM projects WHERE id = ?', [$projectId]);
        if (!$project) {
            throw new Exception('Projekt nicht gefunden.');
        }
        $suggestion = self::suggestFromCustomers(self::projectCustomerIds($projectId));
        if (trim((string) ($project['site_street'] ?? '')) !== '') {
            $suggestion = self::suggestion(
                (string) ($project['site_street'] ?? ''),
                (string) ($project['site_house_no'] ?? ''),
                (string) ($project['site_staircase'] ?? ''),
                (string) ($project['site_floor'] ?? ''),
                (string) ($project['site_unit'] ?? ''),
                (string) ($project['site_zip'] ?? ''),
                (string) ($project['site_city'] ?? ''),
                (string) ($project['site_unit'] ?? '')
            );
        }
        $contact = '';
        $phone = '';
        $customerId = (int) ($project['customer_id'] ?? 0);
        if ($customerId > 0 && db()->tableExists('customer_contacts')) {
            $active = db()->columnExists('customer_contacts', 'is_active') ? ' AND is_active = 1' : '';
            $kind = db()->columnExists('customer_contacts', 'contact_kind') ? " AND contact_kind = 'ansprechpartner'" : '';
            $order = db()->columnExists('customer_contacts', 'is_main_contact') ? 'is_main_contact DESC, id' : 'id';
            $row = db()->fetchOne(
                "SELECT first_name, last_name, phone, mobile FROM customer_contacts WHERE customer_id = ? {$kind} {$active} ORDER BY {$order} LIMIT 1",
                [$customerId]
            );
            if (!$row) {
                $row = db()->fetchOne(
                    "SELECT first_name, last_name, phone, mobile FROM customer_contacts WHERE customer_id = ? {$active} ORDER BY id LIMIT 1",
                    [$customerId]
                );
            }
            if ($row) {
                $contact = trim(((string) ($row['first_name'] ?? '')) . ' ' . ((string) ($row['last_name'] ?? '')));
                $phone = trim((string) (($row['phone'] ?? '') ?: ($row['mobile'] ?? '')));
            }
        }
        if ($phone === '' && $customerId > 0) {
            $cust = db()->fetchOne('SELECT phone, mobile, contact_person FROM customers WHERE id = ?', [$customerId]);
            if ($contact === '') {
                $contact = trim((string) ($cust['contact_person'] ?? ''));
            }
            $phone = trim((string) (($cust['phone'] ?? '') ?: ($cust['mobile'] ?? '')));
        }
        $offers = [];
        if (db()->tableExists('offer_items') && db()->tableExists('offers') && db()->columnExists('offers', 'project_id')) {
            $offers = db()->fetchAll(
                "SELECT oi.id, oi.position, oi.description, oi.quantity, oi.item_type, o.offer_number
                 FROM offer_items oi
                 JOIN offers o ON o.id = oi.offer_id
                 WHERE o.project_id = ? AND (oi.item_type IS NULL OR oi.item_type IN ('normal','article',''))
                 ORDER BY o.id, oi.position, oi.id",
                [$projectId]
            );
        }
        return [
            'success' => true,
            'project_number' => (string) ($project['project_number'] ?? ''),
            'street' => $suggestion['street'],
            'house_no' => $suggestion['house_no'],
            'staircase' => $suggestion['staircase'],
            'floor' => $suggestion['floor'],
            'unit' => $suggestion['unit'],
            'zip' => $suggestion['zip'],
            'city' => $suggestion['city'],
            'contact' => $contact,
            'phone' => $phone,
            'offers' => $offers,
        ];
    }

    /** @param array<string,mixed> $post */
    public static function storeDeploymentDetails(int $deploymentId, array $post): void
    {
        if ($deploymentId <= 0 || !db()->tableExists('project_deployments')) {
            return;
        }
        $data = [];
        $map = [
            'subject' => 'subject',
            'snap_project_number' => 'snap_project_number',
            'snap_street' => 'snap_street',
            'snap_house_no' => 'snap_house_no',
            'snap_staircase' => 'snap_staircase',
            'snap_floor' => 'snap_floor',
            'snap_unit' => 'snap_unit',
            'snap_zip' => 'snap_zip',
            'snap_city' => 'snap_city',
            'snap_contact' => 'snap_contact',
            'snap_phone' => 'snap_phone',
        ];
        foreach ($map as $column => $key) {
            if (db()->columnExists('project_deployments', $column)) {
                $data[$column] = self::nullTrim($post[$key] ?? null);
            }
        }
        if ($data !== []) {
            db()->update('project_deployments', $data, 'id = ?', [$deploymentId]);
        }
        $date = (string) ($post['deployment_date'] ?? '');
        if (db()->tableExists('deployment_staff')) {
            db()->delete('deployment_staff', 'deployment_id = ?', [$deploymentId]);
            foreach (self::intList($post['staff_ids'] ?? []) as $uid) {
                if ($date !== '') {
                    self::assertUserAvailable($uid, $date);
                }
                db()->insert('deployment_staff', ['deployment_id' => $deploymentId, 'user_id' => $uid]);
            }
        }
        if (db()->tableExists('deployment_offer_items')) {
            db()->delete('deployment_offer_items', 'deployment_id = ?', [$deploymentId]);
            $ids = self::intList($post['offer_item_ids'] ?? []);
            if ($ids !== [] && !empty($post['project_id'])) {
                $ph = implode(',', array_fill(0, count($ids), '?'));
                $rows = db()->fetchAll(
                    "SELECT oi.id, oi.position, oi.description, oi.quantity
                     FROM offer_items oi JOIN offers o ON o.id = oi.offer_id
                     WHERE oi.id IN ($ph) AND o.project_id = ?",
                    array_merge($ids, [(int) $post['project_id']])
                );
                foreach ($rows as $row) {
                    db()->insert('deployment_offer_items', [
                        'deployment_id' => $deploymentId,
                        'offer_item_id' => (int) $row['id'],
                        'position_label' => (string) ($row['position'] ?? ''),
                        'description' => mb_substr((string) $row['description'], 0, 500),
                        'quantity' => $row['quantity'],
                    ]);
                }
            }
        }
    }

    /** @return array<string,string> */
    public static function workReportTitles(): array
    {
        $defaults = [
            'leistung' => 'Erbrachte Leistung',
            'maengel' => 'Festgestellte Mängel',
            'empfehlungen' => 'Empfehlungen',
            'trocken' => 'Trocknungsgeräte am Projekt',
            'weitere' => 'Weitere Geräte und Maschinen',
            'zeit' => 'Arbeitszeit',
            'material' => 'Benötigtes Material',
            'positionen' => 'Ausgeführte Arbeiten',
            'fotos' => 'Fotodokumentation',
        ];
        $raw = self::setting('work_report_blocks', '');
        $custom = json_decode($raw, true);
        if (!is_array($custom)) {
            return $defaults;
        }
        foreach ($defaults as $key => $label) {
            $value = trim((string) ($custom[$key] ?? ''));
            if ($value !== '') {
                $defaults[$key] = $value;
            }
        }
        return $defaults;
    }

    public static function setting(string $key, string $default = ''): string
    {
        if (!db()->tableExists('company_settings')) {
            return $default;
        }
        $row = db()->fetchOne('SELECT setting_value FROM company_settings WHERE setting_key = ?', [$key]);
        if (!$row) {
            return $default;
        }
        return (string) $row['setting_value'];
    }

    public static function saveSetting(string $key, string $value): void
    {
        if (!db()->tableExists('company_settings')) {
            return;
        }
        $exists = db()->fetchOne('SELECT setting_key FROM company_settings WHERE setting_key = ?', [$key]);
        if ($exists) {
            db()->update('company_settings', ['setting_value' => $value], 'setting_key = ?', [$key]);
        } else {
            db()->insert('company_settings', ['setting_key' => $key, 'setting_value' => $value]);
        }
    }

    /** @return list<array<string,mixed>> */
    public static function search(string $q, int $limit = 50): array
    {
        $q = trim($q);
        if ($q === '' || !db()->tableExists('search_index')) {
            return [];
        }
        $like = '%' . $q . '%';
        return db()->fetchAll(
            'SELECT * FROM search_index WHERE title LIKE ? OR body LIKE ? ORDER BY updated_at DESC LIMIT ' . (int) $limit,
            [$like, $like]
        );
    }

    public static function rebuildIndex(): int
    {
        if (!db()->tableExists('search_index')) {
            return 0;
        }
        db()->query('DELETE FROM search_index');
        $n = 0;
        $projects = db()->fetchAll('SELECT id FROM projects');
        foreach ($projects as $p) {
            self::indexProject((int) $p['id']);
            $n++;
        }
        if (db()->columnExists('customers', 'org_prefix')) {
            $customerColumns = 'id, company_name, first_name, last_name, street, city, org_prefix, notes';
            if (db()->columnExists('customers', 'org_level')) {
                $customerColumns .= ', org_level';
            }
            if (db()->columnExists('customers', 'top_label')) {
                $customerColumns .= ', top_label';
            }
            $customers = db()->fetchAll('SELECT ' . $customerColumns . ' FROM customers');
            foreach ($customers as $c) {
                $title = self::customerLabel($c);
                $body = trim(implode("\n", [
                    (string) ($c['street'] ?? ''),
                    (string) ($c['city'] ?? ''),
                    (string) ($c['notes'] ?? ''),
                ]));
                self::upsertIndex('customer', (int) $c['id'], null, $title, $body, '../customers/form.php?id=' . (int) $c['id']);
                $n++;
            }
        }
        if (db()->tableExists('project_doc_files')) {
            $files = db()->fetchAll('SELECT * FROM project_doc_files');
            foreach ($files as $file) {
                self::indexStoredFile($file);
                $n++;
            }
        }
        return $n;
    }

    public static function indexProject(int $projectId): void
    {
        if (!db()->tableExists('search_index')) {
            return;
        }
        $p = db()->fetchOne('SELECT * FROM projects WHERE id = ?', [$projectId]);
        if (!$p) {
            return;
        }
        $body = trim(implode("\n", [
            (string) ($p['short_description'] ?? ''),
            (string) ($p['description'] ?? ''),
            (string) ($p['project_address'] ?? ''),
            (string) ($p['notes'] ?? ''),
        ]));
        self::upsertIndex(
            'project',
            $projectId,
            $projectId,
            trim((string) $p['project_number'] . ' ' . (string) $p['name']),
            $body,
            '../projects/view.php?id=' . $projectId
        );
    }

    public static function storeProjectFile(int $projectId, string $folderName, string $filename, string $binary, string $mime, string $marker): void
    {
        require_once __DIR__ . '/../projects/project_documents.class.php';
        $folderId = self::ensureFolder($projectId, $folderName);
        $existing = db()->fetchOne(
            'SELECT * FROM project_doc_files WHERE project_id = ? AND description = ?',
            [$projectId, 'auto:' . $marker]
        );
        $relDir = 'uploads/project_documents/' . $projectId . '/';
        $absDir = __DIR__ . '/../../' . $relDir;
        if (!is_dir($absDir)) {
            mkdir($absDir, 0755, true);
        }
        if ($existing) {
            $abs = __DIR__ . '/../../' . ltrim((string) $existing['storage_relative'], '/');
            file_put_contents($abs, $binary);
            db()->update('project_doc_files', [
                'folder_id' => $folderId,
                'original_filename' => $filename,
                'file_size' => strlen($binary),
                'mime_type' => $mime,
            ], 'id = ?', [(int) $existing['id']]);
            $existing['original_filename'] = $filename;
            $existing['folder_id'] = $folderId;
            self::indexStoredFile($existing);
            return;
        }
        $stored = 'auto_' . preg_replace('/[^a-z0-9_-]+/i', '', $marker) . '_' . bin2hex(random_bytes(4));
        $ext = pathinfo($filename, PATHINFO_EXTENSION);
        if ($ext !== '') {
            $stored .= '.' . $ext;
        }
        file_put_contents($absDir . $stored, $binary);
        $id = (int) db()->insert('project_doc_files', [
            'project_id' => $projectId,
            'folder_id' => $folderId,
            'original_filename' => $filename,
            'storage_relative' => $relDir . $stored,
            'file_size' => strlen($binary),
            'mime_type' => $mime,
            'description' => 'auto:' . $marker,
            'uploaded_by' => null,
        ]);
        $row = db()->fetchOne('SELECT * FROM project_doc_files WHERE id = ?', [$id]);
        if ($row) {
            self::indexStoredFile($row);
        }
    }

    private static function syncStatusColumns(int $projectId): void
    {
        if (!db()->tableExists('project_statuses') || !db()->tableExists('project_status_flags')) {
            return;
        }
        $flags = self::projectStatusIds($projectId);
        $rows = db()->fetchAll('SELECT id, system_key FROM project_statuses');
        $selected = array_flip($flags);
        $update = [];
        foreach ($rows as $row) {
            $column = self::statusColumnMap()[(string) ($row['system_key'] ?? '')] ?? '';
            if ($column === '' || !db()->columnExists('projects', $column)) {
                continue;
            }
            $update[$column] = isset($selected[(int) $row['id']]) ? 1 : 0;
        }
        if ($update !== []) {
            db()->update('projects', $update, 'id = ?', [$projectId]);
        }
    }

    private static function ensureFolder(int $projectId, string $name): int
    {
        $row = db()->fetchOne(
            'SELECT id FROM project_doc_folders WHERE project_id = ? AND parent_id IS NULL AND name = ?',
            [$projectId, $name]
        );
        if ($row) {
            return (int) $row['id'];
        }
        return (int) db()->insert('project_doc_folders', [
            'project_id' => $projectId,
            'parent_id' => null,
            'name' => $name,
            'created_by' => null,
        ]);
    }

    private static function indexStoredFile(array $file): void
    {
        $path = __DIR__ . '/../../' . ltrim((string) ($file['storage_relative'] ?? ''), '/');
        $text = (string) ($file['original_filename'] ?? '');
        if (is_file($path) && str_ends_with(strtolower($path), '.pdf')) {
            $text .= "\n" . self::pdfText($path);
        } elseif (is_file($path) && str_ends_with(strtolower($path), '.eml')) {
            $text .= "\n" . (string) file_get_contents($path);
        }
        $fileId = (int) ($file['id'] ?? 0);
        self::upsertIndex(
            'file',
            $fileId,
            (int) ($file['project_id'] ?? 0) ?: null,
            (string) ($file['original_filename'] ?? 'Datei'),
            $text,
            '../projects/document_download.php?id=' . $fileId
        );
    }

    private static function pdfText(string $path): string
    {
        $which = trim((string) @shell_exec('command -v pdftotext 2>/dev/null'));
        if ($which === '') {
            return '';
        }
        $cmd = escapeshellarg($which) . ' -q -enc UTF-8 ' . escapeshellarg($path) . ' -';
        $out = (string) @shell_exec($cmd);
        return trim($out);
    }

    private static function upsertIndex(string $type, int $id, ?int $projectId, string $title, string $body, string $url): void
    {
        if (!db()->tableExists('search_index') || $id <= 0) {
            return;
        }
        $existing = db()->fetchOne('SELECT id FROM search_index WHERE source_type = ? AND source_id = ?', [$type, $id]);
        $row = [
            'title' => mb_substr($title, 0, 255),
            'body' => $body,
            'url' => $url,
            'project_id' => $projectId,
        ];
        if ($existing) {
            db()->update('search_index', $row, 'id = ?', [(int) $existing['id']]);
            return;
        }
        $row['source_type'] = $type;
        $row['source_id'] = $id;
        db()->insert('search_index', $row);
    }

    /** @return list<array<string,mixed>> */
    private static function uploadList($file): array
    {
        if (!is_array($file) || !isset($file['name'])) {
            return [];
        }
        if (!is_array($file['name'])) {
            return [$file];
        }
        $out = [];
        foreach ($file['name'] as $i => $name) {
            $out[] = [
                'name' => $name,
                'type' => $file['type'][$i] ?? '',
                'tmp_name' => $file['tmp_name'][$i] ?? '',
                'error' => $file['error'][$i] ?? UPLOAD_ERR_NO_FILE,
                'size' => $file['size'][$i] ?? 0,
            ];
        }
        return $out;
    }

    private static function storeReportPhotos(int $reportId, ?int $lineId, $file, string $caption): void
    {
        if (!is_array($file) || empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
            return;
        }
        $ext = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
        if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
            throw new Exception('Fotos nur als JPG, PNG oder WebP.');
        }
        $relDir = 'uploads/work_reports/' . $reportId . '/';
        $absDir = __DIR__ . '/../../' . $relDir;
        if (!is_dir($absDir)) {
            mkdir($absDir, 0755, true);
        }
        $name = bin2hex(random_bytes(8)) . '.' . $ext;
        if (!move_uploaded_file($file['tmp_name'], $absDir . $name)) {
            throw new Exception('Foto konnte nicht gespeichert werden.');
        }
        db()->insert('work_report_photos', [
            'report_id' => $reportId,
            'line_id' => $lineId,
            'storage_relative' => $relDir . $name,
            'caption' => self::nullTrim($caption),
        ]);
    }

    private static function mailToEml(array $mail): string
    {
        $headers = [
            'From: ' . ((string) ($mail['from_addr'] ?? 'projekt@localhost')),
            'To: ' . ((string) ($mail['to_addr'] ?? '')),
            'Subject: ' . ((string) ($mail['subject'] ?? '')),
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
            'Date: ' . date(DATE_RFC2822),
        ];
        return implode("\r\n", $headers) . "\r\n\r\n" . (string) ($mail['body'] ?? '');
    }

    /** @param array<string,mixed> $data */
    private static function onlyColumns(string $table, array $data): array
    {
        $out = [];
        foreach ($data as $key => $value) {
            if (db()->columnExists($table, $key)) {
                $out[$key] = $value;
            }
        }
        return $out;
    }

    /** @param mixed $value */
    private static function parseDecimal($value): ?float
    {
        if ($value === null) {
            return null;
        }
        $v = trim((string) $value);
        if ($v === '') {
            return null;
        }
        $v = str_replace(',', '.', $v);
        if (!is_numeric($v)) {
            return null;
        }
        return round((float) $v, 2);
    }

    /** @param mixed $value */
    private static function dateOrNull($value): ?string
    {
        $v = trim((string) $value);
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : null;
    }

    /** @param mixed $value */
    private static function normalizeTime($value): ?string
    {
        $v = trim((string) $value);
        if (!preg_match('/^(\d{1,2}):(\d{2})/', $v, $m)) {
            return null;
        }
        $h = max(0, min(23, (int) $m[1]));
        $i = max(0, min(59, (int) $m[2]));
        return sprintf('%02d:%02d:00', $h, $i);
    }

    private static function calcHours(?string $from, ?string $to): float
    {
        if ($from === null || $to === null || $from === '' || $to === '') {
            return 0.0;
        }
        $a = strtotime('1970-01-01 ' . substr($from, 0, 8));
        $b = strtotime('1970-01-01 ' . substr($to, 0, 8));
        if ($a === false || $b === false) {
            return 0.0;
        }
        $diff = $b - $a;
        if ($diff < 0) {
            $diff += 86400;
        }
        return round($diff / 3600, 2);
    }

    /** @param mixed $value */
    private static function normalizeSignature($value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }
        if (!preg_match('#^data:image/(png|jpeg);base64,#', $value)) {
            return null;
        }
        if (strlen($value) > 1500000) {
            return null;
        }
        return $value;
    }

    private static function nextReportNumber(): string
    {
        $prefix = 'AB-' . date('Y') . '-';
        $row = db()->fetchOne(
            'SELECT report_number FROM work_reports WHERE report_number LIKE ? ORDER BY report_number DESC LIMIT 1',
            [$prefix . '%']
        );
        $n = 0;
        if ($row && preg_match('/(\d+)$/', (string) ($row['report_number'] ?? ''), $m)) {
            $n = (int) $m[1];
        }
        return $prefix . str_pad((string) ($n + 1), 4, '0', STR_PAD_LEFT);
    }

    /**
     * @param array<string,mixed> $post
     * @return array{0:list<array<string,mixed>>,1:list<array<string,mixed>>,2:float,3:float}
     */
    private static function collectTimes(array $post): array
    {
        $entries = [];
        $names = is_array($post['time_worker_name'] ?? null) ? $post['time_worker_name'] : [];
        $froms = is_array($post['time_from'] ?? null) ? $post['time_from'] : [];
        $tos = is_array($post['time_to'] ?? null) ? $post['time_to'] : [];
        $hours = is_array($post['time_hours'] ?? null) ? $post['time_hours'] : [];
        $notes = is_array($post['time_note'] ?? null) ? $post['time_note'] : [];
        $userIds = is_array($post['time_user_id'] ?? null) ? $post['time_user_id'] : [];
        $gross = 0.0;
        foreach ($names as $i => $name) {
            $from = self::normalizeTime($froms[$i] ?? null);
            $to = self::normalizeTime($tos[$i] ?? null);
            $h = self::parseDecimal($hours[$i] ?? null);
            if ($h === null || $h <= 0) {
                $h = self::calcHours($from, $to);
            }
            $worker = trim((string) $name);
            if ($worker === '' && $h <= 0) {
                continue;
            }
            if ($worker === '') {
                $worker = 'Mitarbeiter';
            }
            $gross += $h;
            $entries[] = [
                'worker_name' => $worker,
                'user_id' => (int) ($userIds[$i] ?? 0) ?: null,
                'time_from' => $from,
                'time_to' => $to,
                'hours' => round($h, 2),
                'note' => self::nullTrim($notes[$i] ?? null),
            ];
        }

        $breaks = [];
        $breakSum = 0.0;
        $breakFroms = is_array($post['break_from'] ?? null) ? $post['break_from'] : [];
        $breakTos = is_array($post['break_to'] ?? null) ? $post['break_to'] : [];
        $breakHours = is_array($post['break_hours'] ?? null) ? $post['break_hours'] : [];
        $breakNotes = is_array($post['break_note'] ?? null) ? $post['break_note'] : [];
        foreach ($breakFroms as $i => $rawFrom) {
            $from = self::normalizeTime($rawFrom);
            $to = self::normalizeTime($breakTos[$i] ?? null);
            $h = self::parseDecimal($breakHours[$i] ?? null);
            if ($h === null || $h <= 0) {
                $h = self::calcHours($from, $to);
            }
            if ($h <= 0) {
                continue;
            }
            $breakSum += $h;
            $breaks[] = [
                'time_from' => $from,
                'time_to' => $to,
                'duration_hours' => round($h, 2),
                'note' => self::nullTrim($breakNotes[$i] ?? null),
            ];
        }
        $gross = round($gross, 2);
        $breakSum = round($breakSum, 2);
        $net = max(0, round($gross - $breakSum, 2));
        return [$entries, $breaks, $breakSum, $net];
    }

    /** @param list<array<string,mixed>> $entries */
    private static function saveTimeEntries(int $reportId, array $entries): void
    {
        if (!db()->tableExists('work_report_time_entries')) {
            return;
        }
        db()->delete('work_report_time_entries', 'report_id = ?', [$reportId]);
        $sort = 0;
        foreach ($entries as $entry) {
            db()->insert('work_report_time_entries', [
                'report_id' => $reportId,
                'worker_name' => mb_substr((string) $entry['worker_name'], 0, 160),
                'user_id' => $entry['user_id'],
                'time_from' => $entry['time_from'],
                'time_to' => $entry['time_to'],
                'hours' => $entry['hours'],
                'note' => $entry['note'],
                'sort_order' => $sort++,
            ]);
        }
    }

    /** @param list<array<string,mixed>> $breaks */
    private static function saveBreaks(int $reportId, array $breaks): void
    {
        if (!db()->tableExists('work_report_breaks')) {
            return;
        }
        db()->delete('work_report_breaks', 'report_id = ?', [$reportId]);
        $sort = 0;
        foreach ($breaks as $break) {
            db()->insert('work_report_breaks', [
                'report_id' => $reportId,
                'time_from' => $break['time_from'],
                'time_to' => $break['time_to'],
                'duration_hours' => $break['duration_hours'],
                'note' => $break['note'],
                'sort_order' => $sort++,
            ]);
        }
    }

    /** @param array<string,mixed> $post */
    private static function saveMaterials(int $reportId, array $post): void
    {
        if (!db()->tableExists('work_report_materials')) {
            return;
        }
        db()->delete('work_report_materials', 'report_id = ?', [$reportId]);
        $descs = is_array($post['mat_description'] ?? null) ? $post['mat_description'] : [];
        $qtys = is_array($post['mat_quantity'] ?? null) ? $post['mat_quantity'] : [];
        $arts = is_array($post['mat_article_number'] ?? null) ? $post['mat_article_number'] : [];
        $sort = 0;
        foreach ($descs as $i => $desc) {
            $desc = trim((string) $desc);
            if ($desc === '') {
                continue;
            }
            db()->insert('work_report_materials', [
                'report_id' => $reportId,
                'description' => mb_substr($desc, 0, 500),
                'quantity' => ($q = self::nullTrim($qtys[$i] ?? null)) !== null ? mb_substr($q, 0, 40) : null,
                'article_number' => ($a = self::nullTrim($arts[$i] ?? null)) !== null ? mb_substr($a, 0, 80) : null,
                'sort_order' => $sort++,
            ]);
        }
    }

    /**
     * @param array<string,mixed> $post
     * @return array<int,int>
     */
    private static function saveLines(int $reportId, array $post): array
    {
        $descs = is_array($post['line_desc'] ?? null) ? $post['line_desc'] : [];
        $stats = is_array($post['line_status'] ?? null) ? $post['line_status'] : [];
        $remarks = is_array($post['line_remark'] ?? null) ? $post['line_remark'] : [];
        $itemIds = is_array($post['line_item'] ?? null) ? $post['line_item'] : [];
        $lineIds = is_array($post['line_id'] ?? null) ? $post['line_id'] : [];
        $kept = [];
        $byIndex = [];
        foreach ($descs as $i => $desc) {
            $desc = trim((string) $desc);
            if ($desc === '') {
                continue;
            }
            $status = (string) ($stats[$i] ?? 'offen');
            if (!isset(self::LINE_STATUSES[$status])) {
                $status = 'offen';
            }
            $data = [
                'report_id' => $reportId,
                'order_item_id' => (int) ($itemIds[$i] ?? 0) ?: null,
                'description' => mb_substr($desc, 0, 500),
                'line_status' => $status,
                'remark' => self::nullTrim($remarks[$i] ?? null),
            ];
            $id = (int) ($lineIds[$i] ?? 0);
            if ($id > 0) {
                $own = db()->fetchOne('SELECT id FROM work_report_lines WHERE id = ? AND report_id = ?', [$id, $reportId]);
                if ($own) {
                    db()->update('work_report_lines', $data, 'id = ?', [$id]);
                    $kept[] = $id;
                    $byIndex[(int) $i] = $id;
                    continue;
                }
            }
            $id = (int) db()->insert('work_report_lines', $data);
            $kept[] = $id;
            $byIndex[(int) $i] = $id;
        }
        $existing = db()->fetchAll('SELECT id FROM work_report_lines WHERE report_id = ?', [$reportId]);
        foreach ($existing as $row) {
            $id = (int) $row['id'];
            if (in_array($id, $kept, true)) {
                continue;
            }
            db()->update('work_report_photos', ['line_id' => null], 'line_id = ?', [$id]);
            db()->delete('work_report_lines', 'id = ?', [$id]);
        }
        return $byIndex;
    }

    /** @param array<string,mixed> $post */
    private static function syncPhotoMeta(int $reportId, array $post): void
    {
        $captions = $post['existing_photo_caption'] ?? null;
        if (is_array($captions)) {
            foreach ($captions as $photoId => $caption) {
                $photoId = (int) $photoId;
                if ($photoId <= 0) {
                    continue;
                }
                db()->update(
                    'work_report_photos',
                    ['caption' => self::nullTrim($caption)],
                    'id = ? AND report_id = ?',
                    [$photoId, $reportId]
                );
            }
        }
        $delete = $post['delete_photo'] ?? null;
        if (!is_array($delete)) {
            return;
        }
        foreach ($delete as $photoId) {
            self::deleteWorkReportPhoto((int) $photoId, $reportId);
        }
    }

    private static function deleteWorkReportPhoto(int $photoId, int $reportId): void
    {
        if ($photoId <= 0) {
            return;
        }
        $photo = db()->fetchOne('SELECT * FROM work_report_photos WHERE id = ? AND report_id = ?', [$photoId, $reportId]);
        if (!$photo) {
            return;
        }
        $abs = __DIR__ . '/../../' . ltrim((string) $photo['storage_relative'], '/');
        if (is_file($abs)) {
            @unlink($abs);
        }
        db()->delete('work_report_photos', 'id = ?', [$photoId]);
    }

    /**
     * @param array<string,mixed> $files
     * @param array<string,mixed> $post
     * @param array<int,int> $lineIds
     */
    private static function storeNewPhotos(int $reportId, array $files, array $post, array $lineIds): void
    {
        $captions = is_array($post['photo_captions'] ?? null) ? $post['photo_captions'] : [];
        $fallback = (string) ($post['photo_caption'] ?? '');
        foreach (self::uploadList($files['photos'] ?? null) as $i => $photo) {
            self::storeReportPhotos($reportId, null, $photo, (string) ($captions[$i] ?? $fallback));
        }
        $lineFiles = $files['line_photos'] ?? null;
        if (!is_array($lineFiles) || !isset($lineFiles['name']) || !is_array($lineFiles['name'])) {
            return;
        }
        $lineCaptions = is_array($post['line_photo_caption'] ?? null) ? $post['line_photo_caption'] : [];
        foreach ($lineFiles['name'] as $idx => $name) {
            if ($name === '' || !isset($lineIds[(int) $idx])) {
                continue;
            }
            $one = [
                'name' => $lineFiles['name'][$idx],
                'type' => $lineFiles['type'][$idx] ?? '',
                'tmp_name' => $lineFiles['tmp_name'][$idx] ?? '',
                'error' => $lineFiles['error'][$idx] ?? UPLOAD_ERR_NO_FILE,
                'size' => $lineFiles['size'][$idx] ?? 0,
            ];
            self::storeReportPhotos($reportId, (int) $lineIds[(int) $idx], $one, (string) ($lineCaptions[$idx] ?? ''));
        }
    }

    /** @param array<string,mixed>|null $row */
    private static function addressParts(?array $row): array
    {
        if (!$row) {
            return ['street' => '', 'zip' => '', 'city' => ''];
        }
        $street = trim(trim((string) ($row['street'] ?? '')) . ' ' . trim((string) ($row['house_number'] ?? '')));
        return [
            'street' => $street,
            'zip' => trim((string) ($row['zip_code'] ?? '')),
            'city' => trim((string) ($row['city'] ?? '')),
        ];
    }

    /** @return array{street:string,zip:string,city:string} */
    private static function parseProjectAddress(string $address): array
    {
        $lines = preg_split('/\r\n|\n|\r/', trim($address)) ?: [];
        $street = trim((string) ($lines[0] ?? ''));
        $zip = '';
        $city = '';
        $second = trim((string) ($lines[1] ?? ''));
        if (preg_match('/^(\d{4,5})\s+(.+)$/u', $second, $m)) {
            $zip = $m[1];
            $city = trim($m[2]);
        } elseif ($second !== '') {
            $city = $second;
        }
        return ['street' => $street, 'zip' => $zip, 'city' => $city];
    }

    /** @param array<string,mixed>|null $weg */
    private static function formatWegLabel(?array $weg): string
    {
        if (!$weg) {
            return '';
        }
        $name = trim((string) ($weg['company_name'] ?? ''));
        return $name !== '' ? $name : self::customerLabel($weg);
    }

    /** @param array<string,mixed>|null $top */
    private static function formatTopLabel(?array $top): string
    {
        if (!$top) {
            return '';
        }
        $label = trim((string) ($top['top_label'] ?? ''));
        if ($label !== '') {
            if (!preg_match('/^top\b/iu', $label)) {
                $label = 'Top ' . $label;
            }
            return $label;
        }
        return self::customerLabel($top);
    }

    /** @return array{name:string,phone:string} */
    private static function mainContact(int $customerId): array
    {
        if ($customerId <= 0 || !db()->tableExists('customer_contacts')) {
            return ['name' => '', 'phone' => ''];
        }
        $sql = 'SELECT first_name, last_name, phone, mobile FROM customer_contacts WHERE customer_id = ?';
        if (db()->columnExists('customer_contacts', 'is_active')) {
            $sql .= ' AND is_active = 1';
        }
        $sql .= ' ORDER BY is_main_contact DESC, id LIMIT 1';
        $row = db()->fetchOne($sql, [$customerId]);
        if (!$row) {
            return ['name' => '', 'phone' => ''];
        }
        $phone = trim((string) ($row['mobile'] ?? ''));
        if ($phone === '') {
            $phone = trim((string) ($row['phone'] ?? ''));
        }
        return [
            'name' => trim(((string) ($row['first_name'] ?? '')) . ' ' . ((string) ($row['last_name'] ?? ''))),
            'phone' => $phone,
        ];
    }

    /** @param mixed $value */
    private static function nullTrim($value): ?string
    {
        $v = trim((string) $value);
        return $v === '' ? null : $v;
    }

    /** @return list<int> */
    private static function intList($value): array
    {
        if (!is_array($value)) {
            return [];
        }
        $out = [];
        foreach ($value as $item) {
            $n = (int) $item;
            if ($n > 0) {
                $out[] = $n;
            }
        }
        return array_values(array_unique($out));
    }

    private static function assertDate(string $date): void
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            throw new Exception('Bitte ein gültiges Datum angeben.');
        }
    }
}
