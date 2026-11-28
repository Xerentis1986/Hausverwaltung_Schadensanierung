<?php
/**
 * Hausverwaltung: Liegenschaft, Einheit, Schaden, Portale, Abrechnung.
 */
class Hv
{
    public const KINDS = [
        'schaden' => 'Schaden',
        'sanierung' => 'Sanierungswunsch',
        'schluessel' => 'Schlüssel',
        'laerm' => 'Lärm',
        'wasserschaden' => 'Wasserschaden-Verdacht',
        'zaehlerstand' => 'Zählerstand',
        'dokument' => 'Dokumentenanfrage',
        'nachricht' => 'Allgemeine Nachricht',
    ];
    public const PROGRESS = [
        'gemeldet' => 'Gemeldet',
        'anfrage' => 'Anfrage gesendet',
        'angenommen' => 'Angenommen',
        'abgelehnt' => 'Abgelehnt',
        'besichtigt' => 'Besichtigt',
        'angebot' => 'Angebot',
        'beauftragt' => 'Beauftragt',
        'in_arbeit' => 'In Arbeit',
        'fertig' => 'Fertig',
    ];
    public const COST_TYPES = [
        'energie' => 'Energie',
        'versicherung' => 'Versicherung',
        'hausbetreuung' => 'Hausbetreuung',
        'lift' => 'Lift',
        'sonstiges' => 'Sonstiges',
    ];
    public const DIST_KEYS = [
        'nutzwert' => 'Nutzwert',
        'qm' => 'm²',
        'personen' => 'Personen',
        'einheiten' => 'Einheiten',
        'verbrauch' => 'Verbrauch',
    ];
    public const USAGES = [
        'wohnung' => 'Wohnung',
        'geschaeft' => 'Geschäft',
        'garage' => 'Garage',
        'keller' => 'Keller',
        'stellplatz' => 'Stellplatz',
    ];
    public const TRADES = [
        'Installateur', 'Elektriker', 'Baumeister', 'Dachdecker', 'Maler',
        'Schlosser', 'Reinigung', 'Aufzug', 'Trocknung', 'Sonstiges',
    ];
    public const METER_KINDS = [
        'kaltwasser' => 'Kaltwasser',
        'warmwasser' => 'Warmwasser',
        'heizung' => 'Heizung',
    ];

    public static function ready(): bool
    {
        return function_exists('db') && db()->tableExists('hv_damage_cases');
    }

    public static function money(mixed $value): float
    {
        $v = trim(str_replace([' ', '€'], '', (string) $value));
        if ($v === '') {
            return 0.0;
        }
        if (str_contains($v, ',')) {
            $v = str_replace('.', '', $v);
            $v = str_replace(',', '.', $v);
        }
        return round((float) $v, 2);
    }

    public static function dec(mixed $value): ?float
    {
        $v = trim(str_replace([' ', '€'], '', (string) $value));
        if ($v === '') {
            return null;
        }
        if (str_contains($v, ',')) {
            $v = str_replace('.', '', $v);
            $v = str_replace(',', '.', $v);
        }
        return (float) $v;
    }

    public static function dateOrNull(mixed $value): ?string
    {
        $v = trim((string) $value);
        if ($v === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) {
            return null;
        }
        return $v;
    }

    public static function iban(mixed $value): ?string
    {
        $v = strtoupper(preg_replace('/\s+/', '', (string) $value) ?? '');
        return $v === '' ? null : substr($v, 0, 42);
    }

    public static function euro(mixed $value): string
    {
        return number_format((float) $value, 2, ',', '.') . ' €';
    }

    public static function label(array $map, string $key): string
    {
        return $map[$key] ?? $key;
    }

    public static function customer(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }
        $row = db()->fetchOne('SELECT * FROM customers WHERE id = ?', [$id]);
        return $row ?: null;
    }

    public static function customerName(int $id): string
    {
        $row = self::customer($id);
        if (!$row) {
            return '';
        }
        require_once __DIR__ . '/../sorglos24/sorglos24.class.php';
        return Sorglos24::customerLabel($row);
    }

    /** @return array{genossenschaft:?array,weg:?array,unit:?array} */
    public static function chain(int $customerId): array
    {
        $out = ['genossenschaft' => null, 'weg' => null, 'unit' => null];
        $row = self::customer($customerId);
        if (!$row) {
            return $out;
        }
        $level = (string) ($row['org_level'] ?? '');
        if ($level === 'top') {
            $out['unit'] = $row;
            $weg = self::customer((int) ($row['parent_id'] ?? 0));
            if ($weg && (string) ($weg['org_level'] ?? '') === 'weg') {
                $out['weg'] = $weg;
                $gen = self::customer((int) ($weg['parent_id'] ?? 0));
                if ($gen) {
                    $out['genossenschaft'] = $gen;
                }
            }
        } elseif ($level === 'weg') {
            $out['weg'] = $row;
            $gen = self::customer((int) ($row['parent_id'] ?? 0));
            if ($gen) {
                $out['genossenschaft'] = $gen;
            }
        } elseif ($level === 'genossenschaft') {
            $out['genossenschaft'] = $row;
        }
        return $out;
    }

    /** @param array<string,mixed> $row @param array<string,mixed> $data */
    public static function applyCustomerColumns(array &$row, array $data): void
    {
        $db = db();
        $text = static function (string $key) use ($data): ?string {
            $v = trim((string) ($data[$key] ?? ''));
            return $v === '' ? null : $v;
        };
        $put = static function (string $col, mixed $value) use (&$row, $db): void {
            if ($db->columnExists('customers', $col)) {
                $row[$col] = $value;
            }
        };
        $put('hv_bank_name', $text('hv_bank_name'));
        $put('hv_iban', self::iban($data['hv_iban'] ?? ''));
        $put('hv_bic', $text('hv_bic') !== null ? strtoupper((string) $text('hv_bic')) : null);
        $put('hv_nutzwert_sum', self::dec($data['hv_nutzwert_sum'] ?? ''));
        $put('hv_contract_note', $text('hv_contract_note'));
        $usage = (string) ($data['unit_usage'] ?? '');
        $put('unit_usage', isset(self::USAGES[$usage]) ? $usage : null);
        $put('unit_area_sqm', self::dec($data['unit_area_sqm'] ?? ''));
        $put('unit_nutzwert', self::dec($data['unit_nutzwert'] ?? ''));
        $put('unit_persons', self::dec($data['unit_persons'] ?? ''));
    }

    /** @return list<array<string,mixed>> */
    public static function customersOf(string $level): array
    {
        return db()->fetchAll(
            "SELECT * FROM customers WHERE org_level = ? ORDER BY company_name, last_name, id",
            [$level]
        );
    }

    public static function setting(string $key, string $default = ''): string
    {
        $row = db()->fetchOne('SELECT setting_value FROM hv_settings WHERE setting_key = ?', [$key]);
        return $row ? (string) $row['setting_value'] : $default;
    }

    public static function saveSetting(string $key, string $value): void
    {
        $exists = db()->fetchOne('SELECT setting_key FROM hv_settings WHERE setting_key = ?', [$key]);
        if ($exists) {
            db()->update('hv_settings', ['setting_value' => $value], 'setting_key = ?', [$key]);
            return;
        }
        db()->insert('hv_settings', ['setting_key' => $key, 'setting_value' => $value]);
    }

    public static function hashPassword(string $plain): string
    {
        if (strlen($plain) < 8) {
            throw new Exception('Das Passwort braucht mindestens 8 Zeichen.');
        }
        return password_hash($plain, PASSWORD_DEFAULT);
    }

    /** @param array<string,mixed> $data */
    public static function saveProfessional(array $data, int $id = 0): int
    {
        $trade = trim((string) ($data['trade'] ?? 'Sonstiges'));
        if (!in_array($trade, self::TRADES, true)) {
            $trade = 'Sonstiges';
        }
        $user = trim((string) ($data['portal_username'] ?? ''));
        $row = [
            'company_name' => trim((string) ($data['company_name'] ?? '')),
            'contact_name' => trim((string) ($data['contact_name'] ?? '')) ?: null,
            'trade' => $trade,
            'email' => trim((string) ($data['email'] ?? '')) ?: null,
            'phone' => trim((string) ($data['phone'] ?? '')) ?: null,
            'street' => trim((string) ($data['street'] ?? '')) ?: null,
            'zip_code' => trim((string) ($data['zip_code'] ?? '')) ?: null,
            'city' => trim((string) ($data['city'] ?? '')) ?: null,
            'notes' => trim((string) ($data['notes'] ?? '')) ?: null,
            'is_active' => !empty($data['is_active']) ? 1 : 0,
            'portal_username' => $user !== '' ? $user : null,
        ];
        if ($row['company_name'] === '') {
            throw new Exception('Der Firmenname fehlt.');
        }
        $plain = (string) ($data['portal_password'] ?? '');
        if ($plain !== '') {
            $row['portal_password_hash'] = self::hashPassword($plain);
        }
        if ($id > 0) {
            if ($plain === '') {
                unset($row['portal_password_hash']);
            }
            db()->update('hv_professionals', $row, 'id = ?', [$id]);
            return $id;
        }
        if ($plain === '') {
            $row['portal_password_hash'] = null;
        }
        return (int) db()->insert('hv_professionals', $row);
    }

    /** @param array<string,mixed> $data */
    public static function savePortalAccount(array $data, int $id = 0): int
    {
        $role = (string) ($data['role'] ?? '');
        if (!in_array($role, ['eigentuemer', 'mieter'], true)) {
            throw new Exception('Die Rolle muss Eigentümer oder Mieter sein.');
        }
        $username = trim((string) ($data['username'] ?? ''));
        if ($username === '') {
            throw new Exception('Der Benutzername fehlt.');
        }
        $unitId = (int) ($data['unit_id'] ?? 0);
        $wegId = (int) ($data['weg_id'] ?? 0);
        if ($unitId > 0 && $wegId <= 0) {
            $chain = self::chain($unitId);
            $wegId = (int) ($chain['weg']['id'] ?? 0);
        }
        $row = [
            'role' => $role,
            'contact_id' => (int) ($data['contact_id'] ?? 0) ?: null,
            'unit_id' => $unitId ?: null,
            'weg_id' => $wegId ?: null,
            'username' => $username,
            'finance_visible' => !empty($data['finance_visible']) ? 1 : 0,
            'is_active' => !empty($data['is_active']) ? 1 : 0,
        ];
        $plain = (string) ($data['password'] ?? '');
        if ($id <= 0 && $plain === '') {
            throw new Exception('Bitte ein Startpasswort setzen.');
        }
        if ($plain !== '') {
            $row['password_hash'] = self::hashPassword($plain);
        }
        if ($id > 0) {
            db()->update('hv_portal_accounts', $row, 'id = ?', [$id]);
            return $id;
        }
        return (int) db()->insert('hv_portal_accounts', $row);
    }

    public static function setFinanceVisible(int $id, bool $visible): void
    {
        db()->update('hv_portal_accounts', ['finance_visible' => $visible ? 1 : 0], 'id = ?', [$id]);
    }

    /** @param array<string,mixed> $data */
    public static function addOwnership(array $data): int
    {
        $unitId = (int) ($data['unit_id'] ?? 0);
        $from = self::dateOrNull($data['valid_from'] ?? '');
        if ($unitId <= 0 || $from === null) {
            throw new Exception('Einheit und Beginn fehlen.');
        }
        $name = trim((string) ($data['owner_name'] ?? ''));
        $contactId = (int) ($data['contact_id'] ?? 0);
        if ($name === '' && $contactId > 0) {
            $contact = db()->fetchOne('SELECT first_name, last_name FROM customer_contacts WHERE id = ?', [$contactId]);
            $name = trim(((string) ($contact['first_name'] ?? '')) . ' ' . ((string) ($contact['last_name'] ?? '')));
        }
        if ($name === '') {
            throw new Exception('Der Name des Eigentümers fehlt.');
        }
        $open = db()->fetchOne(
            'SELECT id, valid_from FROM hv_ownerships WHERE unit_id = ? AND valid_to IS NULL ORDER BY valid_from DESC, id DESC LIMIT 1',
            [$unitId]
        );
        if ($open) {
            $end = date('Y-m-d', strtotime($from . ' -1 day'));
            if ($end < (string) $open['valid_from']) {
                $end = (string) $open['valid_from'];
            }
            db()->update('hv_ownerships', ['valid_to' => $end], 'id = ?', [(int) $open['id']]);
        }
        $basis = (string) ($data['share_basis'] ?? 'prozent');
        if (!in_array($basis, ['prozent', 'promille'], true)) {
            $basis = 'prozent';
        }
        return (int) db()->insert('hv_ownerships', [
            'unit_id' => $unitId,
            'contact_id' => $contactId ?: null,
            'owner_name' => $name,
            'share_value' => self::dec($data['share_value'] ?? '100') ?? 100,
            'share_basis' => $basis,
            'valid_from' => $from,
            'valid_to' => self::dateOrNull($data['valid_to'] ?? ''),
            'notes' => trim((string) ($data['notes'] ?? '')) ?: null,
        ]);
    }

    /** @param array<string,mixed> $data */
    public static function saveLease(array $data, int $id = 0): int
    {
        $unitId = (int) ($data['unit_id'] ?? 0);
        $name = trim((string) ($data['tenant_name'] ?? ''));
        if ($unitId <= 0 || $name === '') {
            throw new Exception('Einheit und Mieter fehlen.');
        }
        $status = (string) ($data['status'] ?? 'aktiv');
        if (!in_array($status, ['aktiv', 'beendet'], true)) {
            $status = 'aktiv';
        }
        $row = [
            'unit_id' => $unitId,
            'contact_id' => (int) ($data['contact_id'] ?? 0) ?: null,
            'tenant_name' => $name,
            'rent_amount' => self::money($data['rent_amount'] ?? 0),
            'bk_advance' => self::money($data['bk_advance'] ?? 0),
            'indexation_note' => trim((string) ($data['indexation_note'] ?? '')) ?: null,
            'start_date' => self::dateOrNull($data['start_date'] ?? ''),
            'fixed_until' => self::dateOrNull($data['fixed_until'] ?? ''),
            'notice_given_on' => self::dateOrNull($data['notice_given_on'] ?? ''),
            'notice_effective' => self::dateOrNull($data['notice_effective'] ?? ''),
            'notice_note' => trim((string) ($data['notice_note'] ?? '')) ?: null,
            'status' => $status,
        ];
        if ($id > 0) {
            db()->update('hv_leases', $row, 'id = ?', [$id]);
            return $id;
        }
        return (int) db()->insert('hv_leases', $row);
    }

    /** @param array<string,mixed> $data */
    public static function saveDeposit(array $data, int $id = 0): int
    {
        $unitId = (int) ($data['unit_id'] ?? 0);
        if ($unitId <= 0) {
            throw new Exception('Die Einheit fehlt.');
        }
        $amount = self::money($data['amount'] ?? 0);
        $paid = self::money($data['paid_amount'] ?? 0);
        $status = (string) ($data['status'] ?? 'offen');
        if (!in_array($status, ['offen', 'eingezahlt', 'teilweise', 'rueckgezahlt'], true)) {
            $status = 'offen';
        }
        if ($status === 'offen' && $paid > 0 && $amount > 0) {
            $status = $paid + 0.001 >= $amount ? 'eingezahlt' : 'teilweise';
        }
        $row = [
            'lease_id' => (int) ($data['lease_id'] ?? 0) ?: null,
            'unit_id' => $unitId,
            'amount' => $amount,
            'paid_amount' => $paid,
            'paid_on' => self::dateOrNull($data['paid_on'] ?? ''),
            'status' => $status,
            'notes' => trim((string) ($data['notes'] ?? '')) ?: null,
        ];
        if ($id > 0) {
            db()->update('hv_deposits', $row, 'id = ?', [$id]);
            return $id;
        }
        return (int) db()->insert('hv_deposits', $row);
    }

    /** @param array<string,mixed> $data @param list<array<string,mixed>> $meters */
    public static function saveHandover(array $data, array $meters): int
    {
        $unitId = (int) ($data['unit_id'] ?? 0);
        $direction = (string) ($data['direction'] ?? '');
        if ($unitId <= 0 || !in_array($direction, ['einzug', 'auszug'], true)) {
            throw new Exception('Einheit und Richtung fehlen.');
        }
        $id = (int) db()->insert('hv_handovers', [
            'unit_id' => $unitId,
            'lease_id' => (int) ($data['lease_id'] ?? 0) ?: null,
            'direction' => $direction,
            'protocol_date' => self::dateOrNull($data['protocol_date'] ?? '') ?: date('Y-m-d'),
            'defects' => trim((string) ($data['defects'] ?? '')) ?: null,
            'notes' => trim((string) ($data['notes'] ?? '')) ?: null,
        ]);
        foreach ($meters as $meter) {
            $kind = (string) ($meter['meter_kind'] ?? '');
            $number = trim((string) ($meter['meter_number'] ?? ''));
            $reading = trim((string) ($meter['reading_value'] ?? ''));
            if (!isset(self::METER_KINDS[$kind]) && $number === '' && $reading === '') {
                continue;
            }
            if (!isset(self::METER_KINDS[$kind])) {
                continue;
            }
            if ($number === '' && $reading === '') {
                continue;
            }
            db()->insert('hv_handover_meters', [
                'handover_id' => $id,
                'meter_kind' => $kind,
                'meter_number' => $number ?: null,
                'reading_value' => $reading === '' ? null : self::dec($reading),
            ]);
        }
        return $id;
    }

    /** @param array<string,mixed> $data */
    public static function saveInsurance(array $data, int $id = 0): int
    {
        $wegId = (int) ($data['weg_id'] ?? 0);
        $insurer = trim((string) ($data['insurer'] ?? ''));
        if ($wegId <= 0 || $insurer === '') {
            throw new Exception('WEG und Versicherer fehlen.');
        }
        $row = [
            'weg_id' => $wegId,
            'insurer' => $insurer,
            'policy_number' => trim((string) ($data['policy_number'] ?? '')) ?: null,
            'deductible' => self::dec($data['deductible'] ?? ''),
            'valid_from' => self::dateOrNull($data['valid_from'] ?? ''),
            'valid_to' => self::dateOrNull($data['valid_to'] ?? ''),
            'notes' => trim((string) ($data['notes'] ?? '')) ?: null,
        ];
        if ($id > 0) {
            db()->update('hv_insurances', $row, 'id = ?', [$id]);
            return $id;
        }
        return (int) db()->insert('hv_insurances', $row);
    }

    /** @param array<string,mixed> $data */
    public static function saveTrust(array $data): void
    {
        $wegId = (int) ($data['weg_id'] ?? 0);
        if ($wegId <= 0) {
            throw new Exception('Die WEG fehlt.');
        }
        $row = [
            'weg_id' => $wegId,
            'bank_name' => trim((string) ($data['bank_name'] ?? '')) ?: null,
            'iban' => self::iban($data['iban'] ?? ''),
            'bic' => trim((string) ($data['bic'] ?? '')) ?: null,
            'account_label' => trim((string) ($data['account_label'] ?? '')) ?: null,
            'notes' => trim((string) ($data['notes'] ?? '')) ?: null,
        ];
        $exists = db()->fetchOne('SELECT id FROM hv_trust_accounts WHERE weg_id = ?', [$wegId]);
        if ($exists) {
            unset($row['weg_id']);
            db()->update('hv_trust_accounts', $row, 'weg_id = ?', [$wegId]);
            return;
        }
        db()->insert('hv_trust_accounts', $row);
    }

    /** @param array<string,mixed> $data */
    public static function addReserve(array $data): int
    {
        $wegId = (int) ($data['weg_id'] ?? 0);
        $direction = (string) ($data['direction'] ?? '');
        if ($wegId <= 0 || !in_array($direction, ['zufuehrung', 'entnahme'], true)) {
            throw new Exception('WEG und Richtung fehlen.');
        }
        return (int) db()->insert('hv_reserves', [
            'weg_id' => $wegId,
            'entry_date' => self::dateOrNull($data['entry_date'] ?? '') ?: date('Y-m-d'),
            'direction' => $direction,
            'amount' => self::money($data['amount'] ?? 0),
            'note' => trim((string) ($data['note'] ?? '')) ?: null,
        ]);
    }

    public static function reserveBalance(int $wegId): float
    {
        $row = db()->fetchOne(
            "SELECT COALESCE(SUM(CASE WHEN direction = 'zufuehrung' THEN amount ELSE -amount END), 0) AS balance
             FROM hv_reserves WHERE weg_id = ?",
            [$wegId]
        );
        return (float) ($row['balance'] ?? 0);
    }

    public static function nextCaseNumber(): string
    {
        $year = date('Y');
        $row = db()->fetchOne(
            "SELECT case_number FROM hv_damage_cases WHERE case_number LIKE ? ORDER BY id DESC LIMIT 1",
            ['HV-' . $year . '-%']
        );
        $n = 1;
        if ($row && preg_match('/(\d+)$/', (string) $row['case_number'], $m)) {
            $n = (int) $m[1] + 1;
        }
        return sprintf('HV-%s-%04d', $year, $n);
    }

    /**
     * Resolve Genossenschaft/WEG/Top for a new damage case.
     * Portal Mieter/Eigentümer use their assigned Top/WEG when scope_id is empty
     * or does not resolve; Admin continues to require an explicit scope.
     *
     * @param array<string,mixed> $data
     * @return array{genossenschaft_id:int,weg_id:int,unit_id:int}
     */
    public static function resolveCaseScope(array $data): array
    {
        $applyChain = static function (int $scopeId): array {
            if ($scopeId <= 0) {
                return ['genossenschaft_id' => 0, 'weg_id' => 0, 'unit_id' => 0];
            }
            $chain = self::chain($scopeId);
            return [
                'genossenschaft_id' => (int) ($chain['genossenschaft']['id'] ?? 0),
                'weg_id' => (int) ($chain['weg']['id'] ?? 0),
                'unit_id' => (int) ($chain['unit']['id'] ?? 0),
            ];
        };

        $scope = $applyChain((int) ($data['scope_id'] ?? 0));

        // Explicit ids from caller (e.g. hausportal) fill gaps without overriding chain.
        foreach (['unit_id', 'weg_id', 'genossenschaft_id'] as $key) {
            $extra = (int) ($data[$key] ?? 0);
            if ($extra > 0 && $scope[$key] === 0) {
                $filled = $applyChain($extra);
                foreach ($filled as $k => $v) {
                    if ($v > 0 && $scope[$k] === 0) {
                        $scope[$k] = $v;
                    }
                }
            }
        }

        $empty = ($scope['genossenschaft_id'] === 0 && $scope['weg_id'] === 0 && $scope['unit_id'] === 0);
        $role = (string) ($data['reporter_role'] ?? 'verwaltung');
        $accountId = (int) ($data['reporter_account_id'] ?? 0);
        if ($empty && $accountId > 0 && in_array($role, ['mieter', 'eigentuemer'], true)) {
            $acc = db()->fetchOne(
                'SELECT unit_id, weg_id FROM hv_portal_accounts WHERE id = ? AND is_active = 1',
                [$accountId]
            );
            if ($acc) {
                $fallback = (int) ($acc['unit_id'] ?? 0);
                if ($fallback <= 0) {
                    $fallback = (int) ($acc['weg_id'] ?? 0);
                }
                if ($fallback > 0) {
                    $scope = $applyChain($fallback);
                }
            }
        }

        return $scope;
    }

    /** @param array<string,mixed> $data */
    public static function createCase(array $data): int
    {
        $kind = (string) ($data['kind'] ?? 'schaden');
        if (!isset(self::KINDS[$kind])) {
            $kind = 'schaden';
        }
        $title = trim((string) ($data['title'] ?? ''));
        if ($title === '') {
            throw new Exception('Die Überschrift fehlt.');
        }
        $role = (string) ($data['reporter_role'] ?? 'verwaltung');
        if (!in_array($role, ['verwaltung', 'eigentuemer', 'mieter', 'professionist'], true)) {
            $role = 'verwaltung';
        }
        $scope = self::resolveCaseScope(array_merge($data, ['reporter_role' => $role]));
        $genId = $scope['genossenschaft_id'];
        $wegId = $scope['weg_id'];
        $unitId = $scope['unit_id'];
        if ($genId === 0 && $wegId === 0 && $unitId === 0) {
            if (in_array($role, ['mieter', 'eigentuemer'], true)) {
                throw new Exception('Ihrem Konto ist noch kein Top oder keine WEG zugeordnet. Bitte die Verwaltung kontaktieren.');
            }
            throw new Exception('Bitte eine Genossenschaft, eine WEG oder ein Top wählen.');
        }
        $id = (int) db()->insert('hv_damage_cases', [
            'case_number' => self::nextCaseNumber(),
            'genossenschaft_id' => $genId ?: null,
            'weg_id' => $wegId ?: null,
            'unit_id' => $unitId ?: null,
            'reporter_role' => $role,
            'reporter_account_id' => (int) ($data['reporter_account_id'] ?? 0) ?: null,
            'reporter_name' => trim((string) ($data['reporter_name'] ?? '')) ?: null,
            'kind' => $kind,
            'title' => $title,
            'description' => trim((string) ($data['description'] ?? '')) ?: null,
            'status' => 'gemeldet',
            'insurance_id' => (int) ($data['insurance_id'] ?? 0) ?: null,
            'insurance_claim_no' => trim((string) ($data['insurance_claim_no'] ?? '')) ?: null,
            'project_id' => (int) ($data['project_id'] ?? 0) ?: null,
            'appointment_note' => trim((string) ($data['appointment_note'] ?? '')) ?: null,
        ]);
        self::logStatus($id, 'gemeldet', $role, 'Vorgang angelegt');
        return $id;
    }

    /** @param array<string,mixed> $data */
    public static function updateCaseAdmin(int $id, array $data): void
    {
        $case = self::case($id);
        if (!$case) {
            throw new Exception('Der Vorgang fehlt.');
        }
        $scopeId = (int) ($data['scope_id'] ?? 0);
        $fields = [
            'title' => trim((string) ($data['title'] ?? $case['title'])),
            'description' => trim((string) ($data['description'] ?? '')) ?: null,
            'insurance_claim_no' => trim((string) ($data['insurance_claim_no'] ?? '')) ?: null,
            'insurance_id' => (int) ($data['insurance_id'] ?? 0) ?: null,
            'project_id' => (int) ($data['project_id'] ?? 0) ?: null,
            'appointment_note' => trim((string) ($data['appointment_note'] ?? '')) ?: null,
        ];
        $kind = (string) ($data['kind'] ?? $case['kind']);
        if (isset(self::KINDS[$kind])) {
            $fields['kind'] = $kind;
        }
        if ($scopeId > 0) {
            $chain = self::chain($scopeId);
            $fields['genossenschaft_id'] = (int) ($chain['genossenschaft']['id'] ?? 0) ?: null;
            $fields['weg_id'] = (int) ($chain['weg']['id'] ?? 0) ?: null;
            $fields['unit_id'] = (int) ($chain['unit']['id'] ?? 0) ?: null;
        }
        if ($fields['title'] === '') {
            throw new Exception('Die Überschrift fehlt.');
        }
        db()->update('hv_damage_cases', $fields, 'id = ?', [$id]);
    }

    public static function case(int $id): ?array
    {
        $row = db()->fetchOne('SELECT * FROM hv_damage_cases WHERE id = ?', [$id]);
        return $row ?: null;
    }

    public static function logStatus(int $caseId, string $status, string $role, string $note = ''): void
    {
        db()->update('hv_damage_cases', ['status' => $status], 'id = ?', [$caseId]);
        db()->insert('hv_case_status_log', [
            'case_id' => $caseId,
            'status' => $status,
            'note' => $note !== '' ? $note : null,
            'actor_role' => $role,
        ]);
    }

    public static function addMessage(int $caseId, string $role, string $label, string $body): void
    {
        $body = trim($body);
        if ($body === '') {
            throw new Exception('Die Nachricht ist leer.');
        }
        db()->insert('hv_case_messages', [
            'case_id' => $caseId,
            'author_role' => $role,
            'author_label' => $label !== '' ? $label : $role,
            'body' => $body,
        ]);
    }

    public static function sendRequest(int $caseId, int $professionalId, string $message, string $appointment): int
    {
        $case = self::case($caseId);
        $pro = db()->fetchOne('SELECT * FROM hv_professionals WHERE id = ? AND is_active = 1', [$professionalId]);
        if (!$case || !$pro) {
            throw new Exception('Vorgang oder Professionist fehlt.');
        }
        $id = (int) db()->insert('hv_damage_requests', [
            'case_id' => $caseId,
            'professional_id' => $professionalId,
            'status' => 'offen',
            'progress' => 'anfrage',
            'message' => trim($message) ?: null,
            'appointment_proposal' => trim($appointment) ?: null,
        ]);
        self::logStatus($caseId, 'anfrage', 'verwaltung', 'Anfrage an ' . (string) $pro['company_name']);
        return $id;
    }

    public static function respondRequest(int $requestId, int $professionalId, bool $accept): void
    {
        $req = db()->fetchOne('SELECT * FROM hv_damage_requests WHERE id = ? AND professional_id = ?', [$requestId, $professionalId]);
        if (!$req || (string) $req['status'] !== 'offen') {
            throw new Exception('Diese Anfrage kann nicht mehr beantwortet werden.');
        }
        if ($accept) {
            db()->update('hv_damage_requests', [
                'status' => 'angenommen',
                'progress' => 'angenommen',
                'responded_at' => date('Y-m-d H:i:s'),
            ], 'id = ?', [$requestId]);
            self::logStatus((int) $req['case_id'], 'angenommen', 'professionist', 'Anfrage angenommen');
            return;
        }
        db()->update('hv_damage_requests', [
            'status' => 'abgelehnt',
            'progress' => 'abgelehnt',
            'responded_at' => date('Y-m-d H:i:s'),
        ], 'id = ?', [$requestId]);
        self::logStatus((int) $req['case_id'], 'abgelehnt', 'professionist', 'Anfrage abgelehnt');
    }

    public static function commissionRequest(int $requestId): void
    {
        $req = db()->fetchOne('SELECT * FROM hv_damage_requests WHERE id = ?', [$requestId]);
        if (!$req || (string) $req['status'] !== 'angenommen') {
            throw new Exception('Beauftragen geht erst nach der Annahme.');
        }
        db()->update('hv_damage_requests', [
            'status' => 'beauftragt',
            'progress' => 'beauftragt',
        ], 'id = ?', [$requestId]);
        self::logStatus((int) $req['case_id'], 'beauftragt', 'verwaltung', 'Auftrag erteilt');
    }

    public static function setProgress(int $requestId, int $professionalId, string $progress): void
    {
        $allowed = ['besichtigt', 'angebot', 'in_arbeit', 'fertig'];
        if (!in_array($progress, $allowed, true)) {
            throw new Exception('Dieser Fortschritt ist hier nicht wählbar.');
        }
        $req = db()->fetchOne('SELECT * FROM hv_damage_requests WHERE id = ? AND professional_id = ?', [$requestId, $professionalId]);
        if (!$req || !in_array((string) $req['status'], ['angenommen', 'beauftragt'], true)) {
            throw new Exception('Der Fortschritt setzt eine angenommene Anfrage voraus.');
        }
        db()->update('hv_damage_requests', ['progress' => $progress], 'id = ?', [$requestId]);
        self::logStatus((int) $req['case_id'], $progress, 'professionist', self::PROGRESS[$progress]);
    }

    /** @param array<string,mixed> $data */
    public static function addOffer(array $data, int $professionalId): int
    {
        $requestId = (int) ($data['request_id'] ?? 0);
        $req = db()->fetchOne('SELECT * FROM hv_damage_requests WHERE id = ? AND professional_id = ?', [$requestId, $professionalId]);
        if (!$req || !in_array((string) $req['status'], ['angenommen', 'beauftragt'], true)) {
            throw new Exception('Ein Angebot setzt eine angenommene Anfrage voraus.');
        }
        $title = trim((string) ($data['title'] ?? ''));
        if ($title === '') {
            throw new Exception('Die Angebotsbezeichnung fehlt.');
        }
        $id = (int) db()->insert('hv_damage_offers', [
            'request_id' => $requestId,
            'case_id' => (int) $req['case_id'],
            'professional_id' => $professionalId,
            'title' => $title,
            'amount' => self::money($data['amount'] ?? 0),
            'description' => trim((string) ($data['description'] ?? '')) ?: null,
            'valid_until' => self::dateOrNull($data['valid_until'] ?? ''),
        ]);
        if (!in_array((string) $req['progress'], ['beauftragt', 'in_arbeit', 'fertig'], true)) {
            db()->update('hv_damage_requests', ['progress' => 'angebot'], 'id = ?', [$requestId]);
            self::logStatus((int) $req['case_id'], 'angebot', 'professionist', 'Angebot hinterlegt');
        }
        return $id;
    }

    public static function addReport(int $requestId, int $professionalId, string $body): int
    {
        $req = db()->fetchOne('SELECT * FROM hv_damage_requests WHERE id = ? AND professional_id = ?', [$requestId, $professionalId]);
        if (!$req) {
            throw new Exception('Die Anfrage fehlt.');
        }
        $body = trim($body);
        if ($body === '') {
            throw new Exception('Der Bericht ist leer.');
        }
        return (int) db()->insert('hv_damage_reports', [
            'request_id' => $requestId,
            'case_id' => (int) $req['case_id'],
            'professional_id' => $professionalId,
            'body' => $body,
        ]);
    }

    public static function proposeAppointment(int $requestId, int $professionalId, string $text): void
    {
        $req = db()->fetchOne('SELECT id FROM hv_damage_requests WHERE id = ? AND professional_id = ?', [$requestId, $professionalId]);
        if (!$req) {
            throw new Exception('Die Anfrage fehlt.');
        }
        db()->update('hv_damage_requests', [
            'appointment_proposal' => trim($text) ?: null,
        ], 'id = ?', [$requestId]);
    }

    public static function uploadDir(): string
    {
        $dir = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'damage_cases';
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new Exception('Der Upload-Ordner konnte nicht angelegt werden.');
        }
        return $dir;
    }

    /** @param array<string,mixed> $files $_FILES entry */
    public static function storeUploads(int $caseId, ?int $requestId, string $role, array $files): int
    {
        if ($caseId <= 0 || empty($files['name']) || !is_array($files['name'])) {
            return 0;
        }
        $count = 0;
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $map = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
        ];
        $n = count($files['name']);
        if ($n > 8) {
            throw new Exception('Höchstens 8 Fotos auf einmal.');
        }
        for ($i = 0; $i < $n; $i++) {
            if ((int) ($files['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            if ((int) $files['error'][$i] !== UPLOAD_ERR_OK) {
                throw new Exception('Ein Foto konnte nicht hochgeladen werden.');
            }
            $size = (int) ($files['size'][$i] ?? 0);
            if ($size <= 0 || $size > 8 * 1024 * 1024) {
                throw new Exception('Fotos dürfen höchstens 8 MB groß sein.');
            }
            $tmp = (string) ($files['tmp_name'][$i] ?? '');
            $mime = (string) $finfo->file($tmp);
            if (!isset($map[$mime]) || @getimagesize($tmp) === false) {
                throw new Exception('Erlaubt sind nur JPG, PNG und WEBP.');
            }
            $stored = bin2hex(random_bytes(16)) . '.' . $map[$mime];
            $target = self::uploadDir() . DIRECTORY_SEPARATOR . $stored;
            if (!move_uploaded_file($tmp, $target)) {
                throw new Exception('Das Foto konnte nicht gespeichert werden.');
            }
            chmod($target, 0644);
            db()->insert('hv_damage_files', [
                'case_id' => $caseId,
                'request_id' => $requestId,
                'stored_name' => $stored,
                'original_name' => substr(basename((string) $files['name'][$i]), 0, 180),
                'mime' => $mime,
                'size_bytes' => $size,
                'uploaded_by_role' => $role,
            ]);
            $count++;
        }
        return $count;
    }

    public static function file(int $id): ?array
    {
        $row = db()->fetchOne('SELECT * FROM hv_damage_files WHERE id = ?', [$id]);
        return $row ?: null;
    }

    public static function outputFile(array $file): void
    {
        $name = basename((string) ($file['stored_name'] ?? ''));
        $path = self::uploadDir() . DIRECTORY_SEPARATOR . $name;
        $real = realpath($path);
        $root = realpath(self::uploadDir());
        if ($real === false || $root === false || !str_starts_with($real, $root) || !is_file($real)) {
            http_response_code(404);
            echo 'Datei nicht gefunden.';
            return;
        }
        $mime = (string) ($file['mime'] ?? 'application/octet-stream');
        if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            $mime = 'application/octet-stream';
        }
        header('Content-Type: ' . $mime);
        header('X-Content-Type-Options: nosniff');
        header('Content-Disposition: inline; filename="' . $name . '"');
        readfile($real);
    }

    public static function portalLogin(string $username, string $password, string $area): ?array
    {
        $username = trim($username);
        if ($username === '' || $password === '') {
            return null;
        }
        if ($area === 'professionist') {
            $row = db()->fetchOne(
                'SELECT * FROM hv_professionals WHERE portal_username = ? AND is_active = 1',
                [$username]
            );
            if (!$row || empty($row['portal_password_hash']) || !password_verify($password, (string) $row['portal_password_hash'])) {
                return null;
            }
            return [
                'role' => 'professionist',
                'id' => (int) $row['id'],
                'name' => (string) $row['company_name'],
            ];
        }
        $row = db()->fetchOne(
            'SELECT * FROM hv_portal_accounts WHERE username = ? AND is_active = 1',
            [$username]
        );
        if (!$row || !password_verify($password, (string) $row['password_hash'])) {
            return null;
        }
        if (!in_array((string) $row['role'], ['eigentuemer', 'mieter'], true)) {
            return null;
        }
        return [
            'role' => (string) $row['role'],
            'id' => (int) $row['id'],
            'name' => (string) $row['username'],
        ];
    }

    public static function rememberPortal(array $login): void
    {
        session_regenerate_id(true);
        $_SESSION['hv_role'] = $login['role'];
        $_SESSION['hv_account_id'] = $login['id'];
        $_SESSION['hv_name'] = $login['name'];
    }

    public static function clearPortal(): void
    {
        unset($_SESSION['hv_role'], $_SESSION['hv_account_id'], $_SESSION['hv_name']);
    }

    public static function currentPortal(): ?array
    {
        $role = (string) ($_SESSION['hv_role'] ?? '');
        $id = (int) ($_SESSION['hv_account_id'] ?? 0);
        if ($id <= 0) {
            return null;
        }
        if ($role === 'professionist') {
            $row = db()->fetchOne('SELECT * FROM hv_professionals WHERE id = ? AND is_active = 1', [$id]);
            if (!$row) {
                return null;
            }
            $row['hv_role'] = 'professionist';
            $row['display_name'] = (string) $row['company_name'];
            $row['finance_visible'] = 1;
            return $row;
        }
        if (!in_array($role, ['eigentuemer', 'mieter'], true)) {
            return null;
        }
        $row = db()->fetchOne('SELECT * FROM hv_portal_accounts WHERE id = ? AND is_active = 1', [$id]);
        if (!$row || (string) $row['role'] !== $role) {
            return null;
        }
        $row['hv_role'] = $role;
        $row['display_name'] = (string) ($_SESSION['hv_name'] ?? $row['username']);
        return $row;
    }

    /** @param list<string> $roles */
    public static function requirePortal(array $roles): array
    {
        $portal = self::currentPortal();
        if (!$portal || !in_array((string) $portal['hv_role'], $roles, true)) {
        $target = in_array('professionist', $roles, true) && count($roles) === 1
            ? '/professionist/login.php'
            : '/hausportal/login.php';
            header('Location: ' . $target);
            exit;
        }
        return $portal;
    }

    public static function portalSeesCase(array $account, array $case): bool
    {
        if ((string) ($case['reporter_role'] ?? '') === (string) $account['hv_role']
            && (int) ($case['reporter_account_id'] ?? 0) === (int) $account['id']) {
            return true;
        }
        $unit = (int) ($account['unit_id'] ?? 0);
        $weg = (int) ($account['weg_id'] ?? 0);
        if ($unit > 0 && (int) ($case['unit_id'] ?? 0) === $unit) {
            return true;
        }
        if ($weg > 0 && (int) ($case['weg_id'] ?? 0) === $weg && (int) ($case['unit_id'] ?? 0) === 0) {
            return true;
        }
        return false;
    }

    /** @return list<array<string,mixed>> */
    public static function casesForResident(array $account): array
    {
        $unit = (int) ($account['unit_id'] ?? 0);
        $weg = (int) ($account['weg_id'] ?? 0);
        return db()->fetchAll(
            'SELECT * FROM hv_damage_cases
             WHERE (reporter_account_id = ? AND reporter_role = ?)
                OR (? > 0 AND unit_id = ?)
                OR (? > 0 AND weg_id = ? AND (unit_id IS NULL OR unit_id = 0))
             ORDER BY id DESC',
            [(int) $account['id'], (string) $account['hv_role'], $unit, $unit, $weg, $weg]
        );
    }

    public static function financeVisible(array $account): bool
    {
        return (string) ($account['hv_role'] ?? '') === 'professionist' || !empty($account['finance_visible']);
    }

    /** @param array<string,mixed> $data */
    public static function saveBudget(array $data, array $lines): int
    {
        $wegId = (int) ($data['weg_id'] ?? 0);
        $year = (int) ($data['year'] ?? 0);
        if ($wegId <= 0 || $year < 2000) {
            throw new Exception('WEG und Jahr fehlen.');
        }
        $id = (int) db()->insert('hv_budgets', [
            'weg_id' => $wegId,
            'year' => $year,
            'title' => trim((string) ($data['title'] ?? '')) ?: ('Wirtschaftsplan ' . $year),
            'notes' => trim((string) ($data['notes'] ?? '')) ?: null,
        ]);
        self::insertBudgetLines($id, $lines);
        return $id;
    }

    /** @param list<array<string,mixed>> $lines */
    private static function insertBudgetLines(int $budgetId, array $lines): void
    {
        foreach ($lines as $line) {
            $type = (string) ($line['cost_type'] ?? '');
            $amount = self::money($line['amount'] ?? 0);
            if (!isset(self::COST_TYPES[$type]) || $amount == 0.0) {
                continue;
            }
            $key = (string) ($line['distribution_key'] ?? 'nutzwert');
            if (!isset(self::DIST_KEYS[$key])) {
                $key = 'nutzwert';
            }
            db()->insert('hv_budget_lines', [
                'budget_id' => $budgetId,
                'cost_type' => $type,
                'distribution_key' => $key,
                'amount' => $amount,
            ]);
        }
    }

    public static function createHausgeldCharges(int $budgetId, int $month): int
    {
        $budget = db()->fetchOne('SELECT * FROM hv_budgets WHERE id = ?', [$budgetId]);
        if (!$budget || $month < 1 || $month > 12) {
            throw new Exception('Plan oder Monat fehlt.');
        }
        $sumRow = db()->fetchOne('SELECT COALESCE(SUM(amount), 0) AS total FROM hv_budget_lines WHERE budget_id = ?', [$budgetId]);
        $monthly = ((float) ($sumRow['total'] ?? 0)) / 12;
        $units = self::topsOf((int) $budget['weg_id']);
        if (!$units) {
            throw new Exception('Unter dieser WEG liegt kein Top.');
        }
        $weights = [];
        $sum = 0.0;
        foreach ($units as $unit) {
            $w = (float) ($unit['unit_nutzwert'] ?? 0);
            $weights[(int) $unit['id']] = $w;
            $sum += $w;
        }
        if ($sum <= 0) {
            $sum = count($units);
            foreach ($units as $unit) {
                $weights[(int) $unit['id']] = 1;
            }
        }
        $made = 0;
        $due = sprintf('%04d-%02d-05', (int) $budget['year'], $month);
        foreach ($units as $unit) {
            $uid = (int) $unit['id'];
            $amount = round($monthly * ($weights[$uid] / $sum), 2);
            if (self::insertCharge((int) $budget['weg_id'], $uid, 'hausgeld', (int) $budget['year'], $month, $amount, $due, 'Hausgeld ' . $month . '/' . $budget['year'], self::payerName($uid, 'eigentuemer'))) {
                $made++;
            }
        }
        return $made;
    }

    public static function createRentCharges(int $wegId, int $year, int $month): int
    {
        $units = self::topsOf($wegId);
        $made = 0;
        $due = sprintf('%04d-%02d-05', $year, $month);
        foreach ($units as $unit) {
            $lease = db()->fetchOne(
                "SELECT * FROM hv_leases WHERE unit_id = ? AND status = 'aktiv' ORDER BY id DESC LIMIT 1",
                [(int) $unit['id']]
            );
            if (!$lease) {
                continue;
            }
            $amount = round((float) $lease['rent_amount'] + (float) $lease['bk_advance'], 2);
            if (self::insertCharge($wegId, (int) $unit['id'], 'miete', $year, $month, $amount, $due, 'Miete ' . $month . '/' . $year, (string) $lease['tenant_name'])) {
                $made++;
            }
        }
        return $made;
    }

    private static function insertCharge(int $wegId, int $unitId, string $kind, int $year, int $month, float $amount, string $due, string $description, string $payer): bool
    {
        $exists = db()->fetchOne(
            'SELECT id FROM hv_charges WHERE unit_id = ? AND kind = ? AND period_year = ? AND period_month = ?',
            [$unitId, $kind, $year, $month]
        );
        if ($exists) {
            return false;
        }
        db()->insert('hv_charges', [
            'weg_id' => $wegId,
            'unit_id' => $unitId,
            'kind' => $kind,
            'period_year' => $year,
            'period_month' => $month,
            'amount' => $amount,
            'open_amount' => $amount,
            'due_date' => $due,
            'description' => $description,
            'payer_label' => $payer,
            'status' => 'offen',
        ]);
        return true;
    }

    private static function payerName(int $unitId, string $prefer): string
    {
        if ($prefer === 'eigentuemer') {
            $own = db()->fetchOne(
                'SELECT owner_name FROM hv_ownerships WHERE unit_id = ? AND valid_to IS NULL ORDER BY valid_from DESC LIMIT 1',
                [$unitId]
            );
            if ($own) {
                return (string) $own['owner_name'];
            }
        }
        return self::customerName($unitId);
    }

    /** @return list<array<string,mixed>> */
    public static function topsOf(int $wegId): array
    {
        return db()->fetchAll(
            "SELECT * FROM customers WHERE parent_id = ? AND org_level = 'top' ORDER BY top_label, id",
            [$wegId]
        );
    }

    public static function markChargePaid(int $id): void
    {
        $charge = db()->fetchOne('SELECT * FROM hv_charges WHERE id = ?', [$id]);
        if (!$charge) {
            throw new Exception('Die Sollstellung fehlt.');
        }
        db()->update('hv_charges', [
            'open_amount' => 0,
            'status' => 'bezahlt',
        ], 'id = ?', [$id]);
    }

    /** @param array<string,mixed> $data */
    public static function saveSettlement(array $data): int
    {
        $wegId = (int) ($data['weg_id'] ?? 0);
        $year = (int) ($data['year'] ?? 0);
        $kind = (string) ($data['kind'] ?? 'weg');
        if ($wegId <= 0 || $year < 2000 || !in_array($kind, ['weg', 'miete'], true)) {
            throw new Exception('WEG, Jahr oder Art fehlen.');
        }
        $title = $kind === 'weg' ? 'Jahresabrechnung ' . $year : 'Betriebskostenabrechnung ' . $year;
        return (int) db()->insert('hv_settlements', [
            'weg_id' => $wegId,
            'year' => $year,
            'kind' => $kind,
            'title' => trim((string) ($data['title'] ?? '')) ?: $title,
            'notes' => trim((string) ($data['notes'] ?? '')) ?: null,
        ]);
    }

    /** @param array<string,mixed> $data */
    public static function addSettlementLine(array $data): void
    {
        $sid = (int) ($data['settlement_id'] ?? 0);
        $type = (string) ($data['cost_type'] ?? '');
        if ($sid <= 0 || !isset(self::COST_TYPES[$type])) {
            throw new Exception('Abrechnung oder Kostenart fehlt.');
        }
        $key = (string) ($data['distribution_key'] ?? 'nutzwert');
        if (!isset(self::DIST_KEYS[$key])) {
            $key = 'nutzwert';
        }
        db()->insert('hv_settlement_lines', [
            'settlement_id' => $sid,
            'cost_type' => $type,
            'distribution_key' => $key,
            'actual_amount' => self::money($data['actual_amount'] ?? 0),
            'is_heating' => !empty($data['is_heating']) ? 1 : 0,
            'allocatable' => empty($data['not_allocatable']) ? 1 : 0,
        ]);
    }

    public static function importExpenseLines(int $settlementId): int
    {
        $set = db()->fetchOne('SELECT * FROM hv_settlements WHERE id = ?', [$settlementId]);
        if (!$set || !db()->columnExists('expenses', 'hv_weg_id')) {
            throw new Exception('Die Abrechnung oder die Zuordnung der Eingangsrechnungen fehlt.');
        }
        $rows = db()->fetchAll(
            "SELECT COALESCE(hv_cost_type, 'sonstiges') AS cost_type, hv_is_heating, SUM(total_amount) AS amt
             FROM expenses
             WHERE hv_weg_id = ? AND YEAR(expense_date) = ? AND hv_allocatable = 1
             GROUP BY COALESCE(hv_cost_type, 'sonstiges'), hv_is_heating",
            [(int) $set['weg_id'], (int) $set['year']]
        );
        $n = 0;
        foreach ($rows as $row) {
            $type = (string) $row['cost_type'];
            if (!isset(self::COST_TYPES[$type])) {
                $type = 'sonstiges';
            }
            db()->insert('hv_settlement_lines', [
                'settlement_id' => $settlementId,
                'cost_type' => $type,
                'distribution_key' => !empty($row['hv_is_heating']) ? 'verbrauch' : 'nutzwert',
                'actual_amount' => round((float) $row['amt'], 2),
                'is_heating' => !empty($row['hv_is_heating']) ? 1 : 0,
                'allocatable' => 1,
            ]);
            $n++;
        }
        return $n;
    }

    public static function calculateSettlement(int $id): void
    {
        $set = db()->fetchOne('SELECT * FROM hv_settlements WHERE id = ?', [$id]);
        if (!$set) {
            throw new Exception('Die Abrechnung fehlt.');
        }
        $lines = db()->fetchAll('SELECT * FROM hv_settlement_lines WHERE settlement_id = ?', [$id]);
        $units = self::topsOf((int) $set['weg_id']);
        if (!$units) {
            throw new Exception('Unter dieser WEG liegt kein Top.');
        }
        $year = (int) $set['year'];
        $unitCost = [];
        $unitHeat = [];
        foreach ($units as $unit) {
            $uid = (int) $unit['id'];
            $unitCost[$uid] = 0.0;
            $unitHeat[$uid] = 0.0;
        }
        foreach ($lines as $line) {
            if (empty($line['allocatable'])) {
                continue;
            }
            $key = (string) $line['distribution_key'];
            if (!isset(self::DIST_KEYS[$key])) {
                $key = 'einheiten';
            }
            $heating = !empty($line['is_heating']);
            $weights = [];
            $sum = 0.0;
            foreach ($units as $unit) {
                $uid = (int) $unit['id'];
                $w = self::distributionWeight($unit, $key, $year, $heating);
                $weights[$uid] = $w;
                $sum += $w;
            }
            if ($sum <= 0) {
                foreach ($units as $unit) {
                    $weights[(int) $unit['id']] = 1;
                }
                $sum = count($units);
            }
            $amount = (float) $line['actual_amount'];
            foreach ($units as $unit) {
                $uid = (int) $unit['id'];
                $share = $amount * ($weights[$uid] / $sum);
                if ($heating) {
                    $unitHeat[$uid] += $share;
                } else {
                    $unitCost[$uid] += $share;
                }
            }
        }
        db()->delete('hv_settlement_results', 'settlement_id = ?', [$id]);
        foreach ($units as $unit) {
            $uid = (int) $unit['id'];
            if ((string) $set['kind'] === 'miete') {
                $lease = db()->fetchOne(
                    "SELECT * FROM hv_leases WHERE unit_id = ? AND status = 'aktiv' ORDER BY id DESC LIMIT 1",
                    [$uid]
                );
                $advance = $lease ? round((float) $lease['bk_advance'] * 12, 2) : 0.0;
                $label = $lease ? (string) $lease['tenant_name'] : 'Mieter';
                self::insertResult($id, $uid, $label, 1, $unitCost[$uid], $unitHeat[$uid], $advance);
                continue;
            }
            $owners = self::ownersForYear($uid, $year);
            if (!$owners) {
                self::insertResult($id, $uid, 'Eigentümer', 1, $unitCost[$uid], $unitHeat[$uid], self::hausgeldAdvance($uid, $year));
                continue;
            }
            $advance = self::hausgeldAdvance($uid, $year);
            foreach ($owners as $owner) {
                self::insertResult(
                    $id,
                    $uid,
                    (string) $owner['owner_name'],
                    (float) $owner['ratio'],
                    $unitCost[$uid],
                    $unitHeat[$uid],
                    $advance
                );
            }
        }
    }

    /** @param array<string,mixed> $unit */
    private static function distributionWeight(array $unit, string $key, int $year, bool $heating): float
    {
        $uid = (int) $unit['id'];
        if ($key === 'nutzwert') {
            return (float) ($unit['unit_nutzwert'] ?? 0);
        }
        if ($key === 'qm') {
            return (float) ($unit['unit_area_sqm'] ?? 0);
        }
        if ($key === 'personen') {
            return (float) ($unit['unit_persons'] ?? 0);
        }
        if ($key === 'verbrauch') {
            return self::consumption($uid, $year, $heating);
        }
        return 1.0;
    }

    private static function consumption(int $unitId, int $year, bool $heating): float
    {
        $kinds = $heating ? ['heizung'] : ['kaltwasser', 'warmwasser'];
        $placeholders = implode(',', array_fill(0, count($kinds), '?'));
        $params = array_merge([$unitId], $kinds);
        $meters = db()->fetchAll(
            "SELECT id FROM hv_meters WHERE unit_id = ? AND is_active = 1 AND kind IN ($placeholders)",
            $params
        );
        $sum = 0.0;
        foreach ($meters as $meter) {
            $readings = db()->fetchAll(
                'SELECT value FROM hv_meter_readings WHERE meter_id = ? AND YEAR(reading_date) = ? ORDER BY reading_date, id',
                [(int) $meter['id'], $year]
            );
            if (count($readings) >= 2) {
                $delta = (float) $readings[count($readings) - 1]['value'] - (float) $readings[0]['value'];
                if ($delta > 0) {
                    $sum += $delta;
                }
            }
        }
        return $sum;
    }

    /** @return list<array{owner_name:string,ratio:float}> */
    private static function ownersForYear(int $unitId, int $year): array
    {
        $day = $year . '-12-31';
        $rows = db()->fetchAll(
            'SELECT * FROM hv_ownerships WHERE unit_id = ? AND valid_from <= ? AND (valid_to IS NULL OR valid_to >= ?)',
            [$unitId, $day, $day]
        );
        $out = [];
        $sum = 0.0;
        foreach ($rows as $row) {
            $value = (float) $row['share_value'];
            $ratio = (string) $row['share_basis'] === 'promille' ? $value / 1000 : $value / 100;
            if ($ratio < 0) {
                $ratio = 0;
            }
            $out[] = ['owner_name' => (string) $row['owner_name'], 'ratio' => $ratio];
            $sum += $ratio;
        }
        if ($sum <= 0) {
            return [];
        }
        foreach ($out as $i => $row) {
            $out[$i]['ratio'] = $row['ratio'] / $sum;
        }
        return $out;
    }

    private static function hausgeldAdvance(int $unitId, int $year): float
    {
        $row = db()->fetchOne(
            "SELECT COALESCE(SUM(amount), 0) AS total FROM hv_charges WHERE unit_id = ? AND kind = 'hausgeld' AND period_year = ?",
            [$unitId, $year]
        );
        return (float) ($row['total'] ?? 0);
    }

    private static function insertResult(int $settlementId, int $unitId, string $label, float $ratio, float $cost, float $heat, float $advance): void
    {
        $costShare = round($cost * $ratio, 2);
        $heatShare = round($heat * $ratio, 2);
        $adv = round($advance * $ratio, 2);
        db()->insert('hv_settlement_results', [
            'settlement_id' => $settlementId,
            'unit_id' => $unitId,
            'owner_label' => $label,
            'share_base' => $ratio,
            'cost_share' => $costShare,
            'heating_share' => $heatShare,
            'advance' => $adv,
            'balance' => round($costShare + $heatShare - $adv, 2),
        ]);
    }

    /** @param array<string,mixed> $data */
    public static function saveMeter(array $data): int
    {
        $unitId = (int) ($data['unit_id'] ?? 0);
        $kind = (string) ($data['kind'] ?? '');
        if ($unitId <= 0 || !isset(self::METER_KINDS[$kind])) {
            throw new Exception('Einheit oder Zählerart fehlt.');
        }
        return (int) db()->insert('hv_meters', [
            'unit_id' => $unitId,
            'kind' => $kind,
            'meter_number' => trim((string) ($data['meter_number'] ?? '')) ?: null,
            'location_note' => trim((string) ($data['location_note'] ?? '')) ?: null,
            'is_active' => 1,
        ]);
    }

    /** @param array<string,mixed> $data */
    public static function addReading(array $data): int
    {
        $meterId = (int) ($data['meter_id'] ?? 0);
        $date = self::dateOrNull($data['reading_date'] ?? '');
        if ($meterId <= 0 || $date === null) {
            throw new Exception('Zähler oder Datum fehlt.');
        }
        return (int) db()->insert('hv_meter_readings', [
            'meter_id' => $meterId,
            'reading_date' => $date,
            'value' => self::dec($data['value'] ?? '0') ?? 0,
            'note' => trim((string) ($data['note'] ?? '')) ?: null,
        ]);
    }

    /** @param array<string,mixed> $data */
    public static function bookExpense(array $data): int
    {
        require_once __DIR__ . '/../expenses/expense.class.php';
        $type = (string) ($data['hv_cost_type'] ?? 'sonstiges');
        if (!isset(self::COST_TYPES[$type])) {
            $type = 'sonstiges';
        }
        $result = Expense::create([
            'description' => trim((string) ($data['description'] ?? '')) ?: self::COST_TYPES[$type],
            'amount' => self::money($data['amount'] ?? 0),
            'tax_rate' => 0,
            'expense_date' => self::dateOrNull($data['expense_date'] ?? '') ?: date('Y-m-d'),
            'supplier_name' => trim((string) ($data['supplier_name'] ?? '')),
            'receipt_number' => trim((string) ($data['receipt_number'] ?? '')),
            'category' => 'Hausverwaltung',
            'status' => 'booked',
            'payment_method' => 'bank_transfer',
            'hv_weg_id' => (int) ($data['weg_id'] ?? 0) ?: null,
            'hv_cost_type' => $type,
            'hv_is_heating' => !empty($data['hv_is_heating']) ? 1 : 0,
            'hv_allocatable' => empty($data['not_allocatable']) ? 1 : 0,
            'notes' => 'Eingangsrechnung Hausverwaltung',
        ]);
        if (empty($result['success'])) {
            throw new Exception((string) ($result['message'] ?? 'Die Eingangsrechnung konnte nicht gespeichert werden.'));
        }
        return (int) ($result['id'] ?? 0);
    }

    /** @param array<string,mixed> $data */
    public static function saveMandate(array $data): int
    {
        $unitId = (int) ($data['unit_id'] ?? 0);
        $name = trim((string) ($data['debtor_name'] ?? ''));
        $iban = self::iban($data['iban'] ?? '');
        $ref = trim((string) ($data['mandate_ref'] ?? ''));
        if ($unitId <= 0 || $name === '' || $iban === null || $ref === '') {
            throw new Exception('Zahler, IBAN und Mandatsreferenz fehlen.');
        }
        return (int) db()->insert('hv_sepa_mandates', [
            'unit_id' => $unitId,
            'debtor_name' => $name,
            'iban' => $iban,
            'bic' => trim((string) ($data['bic'] ?? '')) ?: null,
            'mandate_ref' => substr($ref, 0, 35),
            'signed_on' => self::dateOrNull($data['signed_on'] ?? ''),
            'status' => 'aktiv',
        ]);
    }

    /** @param list<int> $chargeIds */
    public static function sepaXml(array $chargeIds): string
    {
        $ids = array_values(array_filter(array_map('intval', $chargeIds)));
        if (!$ids) {
            throw new Exception('Keine offenen Sollstellungen gewählt.');
        }
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $charges = db()->fetchAll(
            "SELECT * FROM hv_charges WHERE id IN ($placeholders) AND status <> 'bezahlt' AND open_amount > 0",
            $ids
        );
        if (!$charges) {
            throw new Exception('Die gewählten Posten sind nicht offen.');
        }
        $creditorName = self::setting('creditor_name');
        $creditorIban = self::iban(self::setting('creditor_iban')) ?? '';
        $creditorBic = self::setting('creditor_bic');
        $scheme = self::setting('creditor_scheme');
        if ($creditorName === '' || $creditorIban === '' || $scheme === '') {
            throw new Exception('Gläubigername, IBAN und Gläubiger-ID müssen unter Zahlungen hinterlegt sein.');
        }
        $tx = [];
        $sum = 0.0;
        foreach ($charges as $charge) {
            $mandate = db()->fetchOne(
                "SELECT * FROM hv_sepa_mandates WHERE unit_id = ? AND status = 'aktiv' ORDER BY id DESC LIMIT 1",
                [(int) $charge['unit_id']]
            );
            if (!$mandate) {
                continue;
            }
            $amount = round((float) $charge['open_amount'], 2);
            if ($amount <= 0) {
                continue;
            }
            $sum += $amount;
            $tx[] = [
                'charge' => $charge,
                'mandate' => $mandate,
                'amount' => $amount,
            ];
        }
        if (!$tx) {
            throw new Exception('Zu den offenen Posten gibt es kein aktives SEPA-Mandat.');
        }
        $esc = static function (string $value): string {
            return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        };
        $msgId = 'HV' . date('YmdHis');
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= '<Document xmlns="urn:iso:std:iso:20022:tech:xsd:pain.008.001.02">' . "\n";
        $xml .= '<CstmrDrctDbtInitn><GrpHdr>';
        $xml .= '<MsgId>' . $esc($msgId) . '</MsgId>';
        $xml .= '<CreDtTm>' . date('c') . '</CreDtTm>';
        $xml .= '<NbOfTxs>' . count($tx) . '</NbOfTxs>';
        $xml .= '<CtrlSum>' . number_format($sum, 2, '.', '') . '</CtrlSum>';
        $xml .= '<InitgPty><Nm>' . $esc($creditorName) . '</Nm></InitgPty>';
        $xml .= '</GrpHdr><PmtInf>';
        $xml .= '<PmtInfId>' . $esc($msgId . '-1') . '</PmtInfId>';
        $xml .= '<PmtMtd>DD</PmtMtd><BtchBookg>true</BtchBookg>';
        $xml .= '<NbOfTxs>' . count($tx) . '</NbOfTxs>';
        $xml .= '<CtrlSum>' . number_format($sum, 2, '.', '') . '</CtrlSum>';
        $xml .= '<PmtTpInf><SvcLvl><Cd>SEPA</Cd></SvcLvl><LclInstrm><Cd>CORE</Cd></LclInstrm><SeqTp>RCUR</SeqTp></PmtTpInf>';
        $xml .= '<ReqdColltnDt>' . date('Y-m-d', strtotime('+5 days')) . '</ReqdColltnDt>';
        $xml .= '<Cdtr><Nm>' . $esc($creditorName) . '</Nm></Cdtr>';
        $xml .= '<CdtrAcct><Id><IBAN>' . $esc($creditorIban) . '</IBAN></Id></CdtrAcct>';
        if ($creditorBic !== '') {
            $xml .= '<CdtrAgt><FinInstnId><BIC>' . $esc($creditorBic) . '</BIC></FinInstnId></CdtrAgt>';
        } else {
            $xml .= '<CdtrAgt><FinInstnId><Othr><Id>NOTPROVIDED</Id></Othr></FinInstnId></CdtrAgt>';
        }
        $xml .= '<CdtrSchmeId><Id><PrvtId><Othr><Id>' . $esc($scheme) . '</Id><SchmeNm><Prtry>SEPA</Prtry></SchmeNm></Othr></PrvtId></Id></CdtrSchmeId>';
        foreach ($tx as $item) {
            $charge = $item['charge'];
            $mandate = $item['mandate'];
            $xml .= '<DrctDbtTxInf>';
            $xml .= '<PmtId><EndToEndId>' . $esc('HV' . (int) $charge['id']) . '</EndToEndId></PmtId>';
            $xml .= '<InstdAmt Ccy="EUR">' . number_format((float) $item['amount'], 2, '.', '') . '</InstdAmt>';
            $xml .= '<DrctDbtTx><MndtRltdInf>';
            $xml .= '<MndtId>' . $esc((string) $mandate['mandate_ref']) . '</MndtId>';
            $xml .= '<DtOfSgntr>' . $esc((string) ($mandate['signed_on'] ?: date('Y-m-d'))) . '</DtOfSgntr>';
            $xml .= '</MndtRltdInf></DrctDbtTx>';
            $xml .= '<DbtrAgt><FinInstnId><Othr><Id>NOTPROVIDED</Id></Othr></FinInstnId></DbtrAgt>';
            $xml .= '<Dbtr><Nm>' . $esc((string) $mandate['debtor_name']) . '</Nm></Dbtr>';
            $xml .= '<DbtrAcct><Id><IBAN>' . $esc((string) $mandate['iban']) . '</IBAN></Id></DbtrAcct>';
            $xml .= '<RmtInf><Ustrd>' . $esc((string) ($charge['description'] ?: 'Sollstellung')) . '</Ustrd></RmtInf>';
            $xml .= '</DrctDbtTxInf>';
        }
        $xml .= '</PmtInf></CstmrDrctDbtInitn></Document>';
        return $xml;
    }

    public static function importBankCsv(string $filename, string $csv): int
    {
        $lines = preg_split('/\r\n|\n|\r/', $csv) ?: [];
        $rows = [];
        foreach ($lines as $line) {
            if (trim($line) === '') {
                continue;
            }
            $delim = substr_count($line, ';') >= substr_count($line, ',') ? ';' : ',';
            $rows[] = str_getcsv($line, $delim);
        }
        if (!$rows) {
            throw new Exception('Die Datei ist leer.');
        }
        $start = 0;
        $head = array_map(static function ($cell) {
            return strtolower(trim((string) $cell));
        }, $rows[0]);
        $colDate = 0;
        $colAmount = 1;
        $colPurpose = 2;
        $colName = 3;
        if (in_array('betrag', $head, true) || in_array('amount', $head, true)) {
            $start = 1;
            foreach ($head as $i => $name) {
                if (in_array($name, ['datum', 'date', 'buchungstag'], true)) {
                    $colDate = $i;
                }
                if (in_array($name, ['betrag', 'amount'], true)) {
                    $colAmount = $i;
                }
                if (in_array($name, ['verwendungszweck', 'zweck', 'purpose', 'text'], true)) {
                    $colPurpose = $i;
                }
                if (in_array($name, ['name', 'auftraggeber', 'gegenkonto'], true)) {
                    $colName = $i;
                }
            }
        }
        $importId = (int) db()->insert('hv_bank_imports', [
            'filename' => substr(basename($filename), 0, 180),
            'row_count' => 0,
        ]);
        $open = db()->fetchAll("SELECT c.*, cu.top_label, cu.company_name, cu.first_name, cu.last_name
            FROM hv_charges c
            LEFT JOIN customers cu ON cu.id = c.unit_id
            WHERE c.status <> 'bezahlt' AND c.open_amount > 0");
        $count = 0;
        for ($i = $start; $i < count($rows); $i++) {
            $cells = $rows[$i];
            $amount = self::money($cells[$colAmount] ?? 0);
            if ($amount == 0.0) {
                continue;
            }
            $purpose = trim((string) ($cells[$colPurpose] ?? ''));
            $name = trim((string) ($cells[$colName] ?? ''));
            $dateRaw = trim((string) ($cells[$colDate] ?? ''));
            $date = null;
            if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $dateRaw)) {
                $date = $dateRaw;
            } elseif (preg_match('/^(\d{1,2})\.(\d{1,2})\.(\d{4})$/', $dateRaw, $m)) {
                $date = sprintf('%04d-%02d-%02d', (int) $m[3], (int) $m[2], (int) $m[1]);
            }
            $matchedId = null;
            $hay = strtolower($purpose . ' ' . $name);
            foreach ($open as $charge) {
                if (abs($amount - (float) $charge['open_amount']) > 0.009) {
                    continue;
                }
                $needles = array_filter([
                    strtolower((string) ($charge['payer_label'] ?? '')),
                    strtolower((string) ($charge['top_label'] ?? '')),
                    strtolower(trim((string) ($charge['first_name'] ?? '') . ' ' . (string) ($charge['last_name'] ?? ''))),
                    strtolower((string) ($charge['description'] ?? '')),
                ]);
                $hit = false;
                foreach ($needles as $needle) {
                    if (strlen($needle) >= 3 && str_contains($hay, $needle)) {
                        $hit = true;
                        break;
                    }
                }
                if ($hit) {
                    $matchedId = (int) $charge['id'];
                    self::markChargePaid($matchedId);
                    break;
                }
            }
            db()->insert('hv_bank_lines', [
                'import_id' => $importId,
                'booking_date' => $date,
                'amount' => $amount,
                'purpose' => $purpose ?: null,
                'counterpart' => $name ?: null,
                'charge_id' => $matchedId,
                'matched' => $matchedId ? 1 : 0,
            ]);
            $count++;
        }
        db()->update('hv_bank_imports', ['row_count' => $count], 'id = ?', [$importId]);
        return $importId;
    }

    public static function runDunning(string $note = ''): int
    {
        $rate = (float) str_replace(',', '.', self::setting('interest_rate', '4'));
        $rows = db()->fetchAll(
            "SELECT * FROM hv_charges WHERE status <> 'bezahlt' AND open_amount > 0 AND due_date IS NOT NULL AND due_date < CURDATE()"
        );
        $runId = (int) db()->insert('hv_dunning_runs', [
            'run_date' => date('Y-m-d'),
            'interest_rate' => $rate,
            'note' => trim($note) ?: null,
        ]);
        foreach ($rows as $row) {
            $days = (int) floor((time() - strtotime((string) $row['due_date'])) / 86400);
            if ($days < 1) {
                $days = 1;
            }
            $interest = round((float) $row['open_amount'] * ($rate / 100) * ($days / 365), 2);
            db()->insert('hv_dunning_items', [
                'run_id' => $runId,
                'charge_id' => (int) $row['id'],
                'open_amount' => (float) $row['open_amount'],
                'days_overdue' => $days,
                'interest_amount' => $interest,
                'note' => null,
            ]);
        }
        return $runId;
    }

    /** @param array<string,mixed> $data */
    public static function addInstallment(array $data): int
    {
        $chargeId = (int) ($data['charge_id'] ?? 0);
        $due = self::dateOrNull($data['due_date'] ?? '');
        if ($chargeId <= 0 || $due === null) {
            throw new Exception('Posten oder Fälligkeit fehlt.');
        }
        return (int) db()->insert('hv_installments', [
            'charge_id' => $chargeId,
            'due_date' => $due,
            'amount' => self::money($data['amount'] ?? 0),
            'note' => trim((string) ($data['note'] ?? '')) ?: null,
            'paid' => 0,
        ]);
    }

    /** @param array<string,mixed> $data */
    public static function saveAssembly(array $data, int $id = 0): int
    {
        $wegId = (int) ($data['weg_id'] ?? 0);
        if ($wegId <= 0) {
            throw new Exception('Die WEG fehlt.');
        }
        $row = [
            'weg_id' => $wegId,
            'meeting_date' => self::dateOrNull($data['meeting_date'] ?? ''),
            'location' => trim((string) ($data['location'] ?? '')) ?: null,
            'invitation_text' => trim((string) ($data['invitation_text'] ?? '')) ?: null,
            'agenda' => trim((string) ($data['agenda'] ?? '')) ?: null,
            'attendance' => trim((string) ($data['attendance'] ?? '')) ?: null,
            'protocol' => trim((string) ($data['protocol'] ?? '')) ?: null,
        ];
        if ($id > 0) {
            unset($row['weg_id']);
            db()->update('hv_assemblies', $row, 'id = ?', [$id]);
            return $id;
        }
        return (int) db()->insert('hv_assemblies', $row);
    }

    /** @param array<string,mixed> $data */
    public static function saveResolution(array $data, int $id = 0): int
    {
        $wegId = (int) ($data['weg_id'] ?? 0);
        $wording = trim((string) ($data['wording'] ?? ''));
        if ($wegId <= 0 || $wording === '') {
            throw new Exception('WEG und Wortlaut fehlen.');
        }
        $status = (string) ($data['status'] ?? 'offen');
        if (!in_array($status, ['offen', 'erledigt'], true)) {
            $status = 'offen';
        }
        $row = [
            'weg_id' => $wegId,
            'assembly_id' => (int) ($data['assembly_id'] ?? 0) ?: null,
            'resolution_date' => self::dateOrNull($data['resolution_date'] ?? ''),
            'wording' => $wording,
            'majority' => trim((string) ($data['majority'] ?? '')) ?: null,
            'status' => $status,
        ];
        if ($id > 0) {
            db()->update('hv_resolutions', $row, 'id = ?', [$id]);
            return $id;
        }
        return (int) db()->insert('hv_resolutions', $row);
    }

    /** @param array<string,mixed> $data */
    public static function saveDocument(array $data): int
    {
        $title = trim((string) ($data['title'] ?? ''));
        if ($title === '') {
            throw new Exception('Der Titel fehlt.');
        }
        $type = (string) ($data['doc_type'] ?? 'sonstiges');
        if (!in_array($type, ['hausordnung', 'protokoll', 'sonstiges'], true)) {
            $type = 'sonstiges';
        }
        return (int) db()->insert('hv_documents', [
            'weg_id' => (int) ($data['weg_id'] ?? 0) ?: null,
            'title' => $title,
            'doc_type' => $type,
            'body' => trim((string) ($data['body'] ?? '')) ?: null,
        ]);
    }

    public static function pdfBinary(string $title, string $body): string
    {
        $tcpdf = dirname(__DIR__, 2) . '/vendor/tcpdf/tcpdf.php';
        if (!is_file($tcpdf)) {
            throw new Exception('PDF-Bibliothek fehlt.');
        }
        require_once $tcpdf;
        $pdf = new TCPDF('P', 'mm', 'A4', true, 'UTF-8');
        $pdf->SetCreator('MasterDesk');
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(15, 15, 15);
        $pdf->AddPage();
        $pdf->SetFont('dejavusans', 'B', 14);
        $pdf->MultiCell(0, 8, $title, 0, 'L');
        $pdf->Ln(2);
        $pdf->SetFont('dejavusans', '', 10);
        $pdf->writeHTML($body, true, false, true, false, '');
        return $pdf->Output('', 'S');
    }

    public static function handoverPdf(int $id): string
    {
        $row = db()->fetchOne('SELECT * FROM hv_handovers WHERE id = ?', [$id]);
        if (!$row) {
            throw new Exception('Das Protokoll fehlt.');
        }
        $meters = db()->fetchAll('SELECT * FROM hv_handover_meters WHERE handover_id = ?', [$id]);
        $html = '<p>Einheit: ' . htmlspecialchars(self::customerName((int) $row['unit_id'])) . '</p>';
        $html .= '<p>Art: ' . htmlspecialchars((string) $row['direction'] === 'auszug' ? 'Auszug' : 'Einzug') . '</p>';
        $html .= '<p>Datum: ' . htmlspecialchars((string) $row['protocol_date']) . '</p>';
        $html .= '<p>Mängel: ' . nl2br(htmlspecialchars((string) ($row['defects'] ?? ''))) . '</p>';
        $html .= '<p>Notizen: ' . nl2br(htmlspecialchars((string) ($row['notes'] ?? ''))) . '</p>';
        $html .= '<table border="1" cellpadding="4"><tr><th>Zähler</th><th>Nummer</th><th>Stand</th></tr>';
        foreach ($meters as $meter) {
            $html .= '<tr><td>' . htmlspecialchars(self::label(self::METER_KINDS, (string) $meter['meter_kind'])) . '</td>';
            $html .= '<td>' . htmlspecialchars((string) ($meter['meter_number'] ?? '')) . '</td>';
            $html .= '<td>' . htmlspecialchars((string) ($meter['reading_value'] ?? '')) . '</td></tr>';
        }
        $html .= '</table>';
        return self::pdfBinary('Übergabeprotokoll', $html);
    }

    public static function settlementPdf(int $id): string
    {
        $set = db()->fetchOne('SELECT * FROM hv_settlements WHERE id = ?', [$id]);
        if (!$set) {
            throw new Exception('Die Abrechnung fehlt.');
        }
        $lines = db()->fetchAll('SELECT * FROM hv_settlement_lines WHERE settlement_id = ?', [$id]);
        $results = db()->fetchAll('SELECT * FROM hv_settlement_results WHERE settlement_id = ? ORDER BY unit_id, id', [$id]);
        $html = '<p>' . htmlspecialchars(self::customerName((int) $set['weg_id'])) . ' · ' . (int) $set['year'] . '</p>';
        $html .= '<h3>Ist-Kosten</h3><table border="1" cellpadding="4"><tr><th>Art</th><th>Schlüssel</th><th>Betrag</th><th>Heizung</th></tr>';
        foreach ($lines as $line) {
            $html .= '<tr><td>' . htmlspecialchars(self::label(self::COST_TYPES, (string) $line['cost_type'])) . '</td>';
            $html .= '<td>' . htmlspecialchars(self::label(self::DIST_KEYS, (string) $line['distribution_key'])) . '</td>';
            $html .= '<td>' . htmlspecialchars(self::euro($line['actual_amount'])) . '</td>';
            $html .= '<td>' . (!empty($line['is_heating']) ? 'ja' : '') . '</td></tr>';
        }
        $html .= '</table><h3>Ergebnis</h3><table border="1" cellpadding="4"><tr><th>Einheit</th><th>Zahler</th><th>Kosten</th><th>Heizung</th><th>Akonto</th><th>Saldo</th></tr>';
        foreach ($results as $result) {
            $html .= '<tr><td>' . htmlspecialchars(self::customerName((int) $result['unit_id'])) . '</td>';
            $html .= '<td>' . htmlspecialchars((string) $result['owner_label']) . '</td>';
            $html .= '<td>' . htmlspecialchars(self::euro($result['cost_share'])) . '</td>';
            $html .= '<td>' . htmlspecialchars(self::euro($result['heating_share'])) . '</td>';
            $html .= '<td>' . htmlspecialchars(self::euro($result['advance'])) . '</td>';
            $html .= '<td>' . htmlspecialchars(self::euro($result['balance'])) . '</td></tr>';
        }
        $html .= '</table>';
        return self::pdfBinary((string) $set['title'], $html);
    }
}
