<?php
/**
 * Registrierung für Eigentümer, Mieter und Professionisten.
 * Automatik nur bei eindeutigem E-Mail-Treffer und passendem Namen.
 */
class HvRegister
{
    public static function norm(string $value): string
    {
        $value = mb_strtolower(trim($value), 'UTF-8');
        $value = strtr($value, [
            'ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss',
            'á' => 'a', 'à' => 'a', 'â' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e',
            'í' => 'i', 'ó' => 'o', 'ú' => 'u',
        ]);
        $value = preg_replace('/[^a-z0-9]+/u', ' ', $value) ?? '';
        return trim(preg_replace('/\s+/', ' ', $value) ?? '');
    }

    public static function namesMatch(string $first, string $last, string $masterFirst, string $masterLast): bool
    {
        $ef = self::norm($first);
        $el = self::norm($last);
        $mf = self::norm($masterFirst);
        $ml = self::norm($masterLast);
        if ($ef === '' || $el === '' || $ml === '') {
            return false;
        }
        if (trim($ef . ' ' . $el) === trim($mf . ' ' . $ml)) {
            return true;
        }
        $eGiven = explode(' ', $ef)[0];
        $mGiven = explode(' ', $mf)[0] ?? '';
        return $el === $ml && $eGiven !== '' && $eGiven === $mGiven;
    }

    public static function splitName(string $full): array
    {
        $full = trim(preg_replace('/\s+/', ' ', $full) ?? '');
        if ($full === '') {
            return ['', ''];
        }
        $parts = explode(' ', $full);
        if (count($parts) === 1) {
            return ['', $parts[0]];
        }
        $last = array_pop($parts);
        return [implode(' ', $parts), $last];
    }

    /** @return list<array<string,mixed>> */
    public static function masters(string $role): array
    {
        if ($role === 'professionist') {
            $rows = db()->fetchAll('SELECT * FROM hv_professionals WHERE is_active = 1 ORDER BY company_name');
            $out = [];
            foreach ($rows as $row) {
                [$first, $last] = self::splitName((string) ($row['contact_name'] ?: $row['company_name']));
                $out[] = [
                    'kind' => 'professionist',
                    'professional_id' => (int) $row['id'],
                    'contact_id' => null,
                    'ownership_id' => null,
                    'unit_id' => null,
                    'weg_id' => null,
                    'first_name' => $first,
                    'last_name' => $last,
                    'display' => trim((string) ($row['contact_name'] ?: $row['company_name'])),
                    'place' => (string) ($row['trade'] ?? ''),
                    'email' => strtolower(trim((string) ($row['email'] ?? ''))),
                    'has_login' => !empty($row['portal_password_hash']) && !empty($row['portal_username']),
                ];
            }
            return $out;
        }
        $kind = $role === 'eigentuemer' ? 'eigentuemer' : 'mieter';
        $out = [];
        if ($kind === 'mieter' && db()->tableExists('hv_leases')) {
            $leases = db()->fetchAll(
                "SELECT l.*, cc.first_name, cc.last_name, cc.email, cc.contact_kind
                 FROM hv_leases l
                 LEFT JOIN customer_contacts cc ON cc.id = l.contact_id
                 WHERE l.status = 'aktiv'"
            );
            foreach ($leases as $lease) {
                $first = (string) ($lease['first_name'] ?? '');
                $last = (string) ($lease['last_name'] ?? '');
                if (trim($first . $last) === '') {
                    [$first, $last] = self::splitName((string) $lease['tenant_name']);
                }
                $chain = Hv::chain((int) $lease['unit_id']);
                $out[] = self::personRow(
                    'mieter',
                    (int) ($lease['contact_id'] ?? 0),
                    0,
                    (int) $lease['unit_id'],
                    (int) ($chain['weg']['id'] ?? 0),
                    $first,
                    $last,
                    (string) ($lease['email'] ?? ''),
                    (int) $lease['id']
                );
            }
        }
        $contacts = db()->fetchAll(
            "SELECT cc.*, c.org_level, c.parent_id FROM customer_contacts cc
             JOIN customers c ON c.id = cc.customer_id
             WHERE cc.contact_kind = ?" . (db()->columnExists('customer_contacts', 'is_active') ? ' AND cc.is_active = 1' : ''),
            [$kind]
        );
        foreach ($contacts as $contact) {
            $customerId = (int) $contact['customer_id'];
            $customer = Hv::customer($customerId) ?: [];
            $chain = Hv::chain($customerId);
            $unitId = ($chain['unit']['id'] ?? 0) ? (int) $chain['unit']['id'] : 0;
            $wegId = (int) ($chain['weg']['id'] ?? 0);
            $first = (string) $contact['first_name'];
            $last = (string) $contact['last_name'];
            $samePerson = self::samePerson($first, $last, $customer);
            if ($kind === 'eigentuemer') {
                $own = db()->fetchOne(
                    'SELECT id, unit_id FROM hv_ownerships WHERE contact_id = ? AND (valid_to IS NULL OR valid_to >= CURDATE()) ORDER BY id DESC LIMIT 1',
                    [(int) $contact['id']]
                );
                self::pushPeople($out, 'eigentuemer', (int) $contact['id'], (int) ($own['id'] ?? 0), (int) ($own['unit_id'] ?? $unitId), $wegId, $first, $last, self::addressEmails($contact, $customer, $samePerson), 0, $customerId, 'Eigentümerkontakt');
            } else {
                self::pushPeople($out, 'mieter', (int) $contact['id'], 0, $unitId ?: $customerId, $wegId, $first, $last, self::addressEmails($contact, $customer, $samePerson), 0, $customerId, 'Mieterkontakt');
            }
        }
        if ($kind === 'mieter') {
            self::appendTopOccupants($out);
        }
        if ($kind === 'eigentuemer') {
            $owns = db()->fetchAll('SELECT * FROM hv_ownerships WHERE valid_to IS NULL OR valid_to >= CURDATE()');
            foreach ($owns as $own) {
                $unitId = (int) $own['unit_id'];
                $customer = Hv::customer($unitId) ?: [];
                $chain = Hv::chain($unitId);
                $contactId = (int) ($own['contact_id'] ?? 0);
                $contact = $contactId > 0 ? db()->fetchOne('SELECT * FROM customer_contacts WHERE id = ?', [$contactId]) : null;
                if ($contact) {
                    $first = (string) $contact['first_name'];
                    $last = (string) $contact['last_name'];
                } else {
                    [$first, $last] = self::splitName((string) $own['owner_name']);
                }
                $samePerson = self::samePerson($first, $last, $customer);
                self::pushPeople($out, 'eigentuemer', $contactId, (int) $own['id'], $unitId, (int) ($chain['weg']['id'] ?? 0), $first, $last, self::addressEmails($contact ?: [], $customer, $samePerson), 0, $unitId, 'Eigentümerzuordnung');
            }
        }
        return self::uniquePeople($out);
    }

    /** @param list<array<string,mixed>> $rows @return list<array<string,mixed>> */
    private static function uniquePeople(array $rows): array
    {
        $seen = [];
        $out = [];
        foreach ($rows as $row) {
            $contactId = (int) ($row['contact_id'] ?? 0);
            $key = (string) ($row['kind'] ?? '') . '|'
                . ($contactId > 0 ? 'c' . $contactId : 'o' . (int) ($row['ownership_id'] ?? 0) . 'p' . (int) ($row['professional_id'] ?? 0))
                . '|' . (string) ($row['email'] ?? '');
            if (isset($seen[$key])) {
                $kept = $out[$seen[$key]];
                if ((int) ($row['ownership_id'] ?? 0) > 0 && (int) ($kept['ownership_id'] ?? 0) === 0) {
                    $out[$seen[$key]] = $row;
                }
                continue;
            }
            $seen[$key] = count($out);
            $out[] = $row;
        }
        return $out;
    }

    /** @return array<string,mixed> */
    /** @param array<string,mixed> $extra */
    private static function personRow(string $kind, int $contactId, int $ownershipId, int $unitId, int $wegId, string $first, string $last, string $email, int $leaseId, array $extra = []): array
    {
        $place = self::placeText($unitId, $wegId, '');
        $display = trim($first . ' ' . $last);
        $hasLogin = false;
        if ($contactId > 0) {
            $acc = db()->fetchOne('SELECT id FROM hv_portal_accounts WHERE contact_id = ? AND is_active = 1', [$contactId]);
            $hasLogin = (bool) $acc;
        }
        return [
            'kind' => $kind,
            'professional_id' => null,
            'contact_id' => $contactId ?: null,
            'ownership_id' => $ownershipId ?: null,
            'unit_id' => $unitId ?: null,
            'weg_id' => $wegId ?: null,
            'lease_id' => $leaseId ?: null,
            'customer_id' => (int) ($extra['customer_id'] ?? 0) ?: null,
            'email_source' => (string) ($extra['email_source'] ?? ''),
            'match_reason' => (string) ($extra['match_reason'] ?? ''),
            'first_name' => $first,
            'last_name' => $last,
            'display' => $display,
            'place' => $place,
            'email' => strtolower(trim($email)),
            'has_login' => $hasLogin,
        ];
    }

    /** @param array<string,string> $emails @param list<array<string,mixed>> $out */
    private static function pushPeople(array &$out, string $kind, int $contactId, int $ownershipId, int $unitId, int $wegId, string $first, string $last, array $emails, int $leaseId, int $customerId, string $reason): void
    {
        if (!$emails) {
            $out[] = self::personRow($kind, $contactId, $ownershipId, $unitId, $wegId, $first, $last, '', $leaseId, [
                'customer_id' => $customerId,
                'match_reason' => $reason,
            ]);
            return;
        }
        foreach ($emails as $email => $source) {
            $out[] = self::personRow($kind, $contactId, $ownershipId, $unitId, $wegId, $first, $last, (string) $email, $leaseId, [
                'customer_id' => $customerId,
                'email_source' => (string) $source,
                'match_reason' => $reason,
            ]);
        }
    }

    /** @param array<string,mixed> $contact @param array<string,mixed> $customer @return array<string,string> */
    private static function addressEmails(array $contact, array $customer, bool $samePerson): array
    {
        $emails = [];
        $contactEmail = strtolower(trim((string) ($contact['email'] ?? '')));
        if ($contactEmail !== '') {
            $emails[$contactEmail] = 'customer_contacts.email';
        }
        $customerEmail = strtolower(trim((string) ($customer['email'] ?? '')));
        if ($samePerson && $customerEmail !== '') {
            $emails[$customerEmail] = 'customers.email';
        }
        return $emails;
    }

    /** @param array<string,mixed> $customer */
    private static function samePerson(string $first, string $last, array $customer): bool
    {
        [$cf, $cl] = self::personName($customer);
        return self::namesMatch($first, $last, $cf, $cl);
    }

    /** @param array<string,mixed> $customer @return array{0:string,1:string} */
    private static function personName(array $customer): array
    {
        $first = trim((string) ($customer['first_name'] ?? ''));
        $last = trim((string) ($customer['last_name'] ?? ''));
        if ($first === '' && $last === '') {
            return self::splitName((string) ($customer['company_name'] ?? ''));
        }
        return [$first, $last];
    }

    /** @param list<array<string,mixed>> $out */
    private static function appendTopOccupants(array &$out): void
    {
        if (!db()->columnExists('customers', 'org_level')) {
            return;
        }
        $tops = db()->fetchAll("SELECT * FROM customers WHERE org_level = 'top'");
        foreach ($tops as $top) {
            [$first, $last] = self::personName($top);
            if (trim($first . $last) === '') {
                continue;
            }
            $contacts = db()->fetchAll('SELECT * FROM customer_contacts WHERE customer_id = ?', [(int) $top['id']]);
            $contact = null;
            foreach ($contacts as $row) {
                if (!self::namesMatch($first, $last, (string) $row['first_name'], (string) $row['last_name'])) {
                    continue;
                }
                $contact = $row;
                if ((string) ($row['contact_kind'] ?? '') === 'mieter') {
                    break;
                }
            }
            $chain = Hv::chain((int) $top['id']);
            $emails = self::addressEmails($contact ?: [], $top, true);
            self::pushPeople(
                $out,
                'mieter',
                (int) ($contact['id'] ?? 0),
                0,
                (int) $top['id'],
                (int) ($chain['weg']['id'] ?? 0),
                $first,
                $last,
                $emails,
                0,
                (int) $top['id'],
                'Bewohner des Tops'
            );
        }
    }

    public static function placeText(int $unitId, int $wegId, string $trade): string
    {
        if ($trade !== '') {
            return $trade;
        }
        require_once __DIR__ . '/../sorglos24/sorglos24.class.php';
        $bits = [];
        if ($wegId > 0) {
            $weg = Hv::customer($wegId);
            if ($weg) {
                $bits[] = Sorglos24::customerLabel($weg);
            }
        }
        if ($unitId > 0 && $unitId !== $wegId) {
            $unit = Hv::customer($unitId);
            if ($unit && (string) ($unit['org_level'] ?? '') === 'top') {
                $bits[] = Sorglos24::customerLabel($unit);
            }
        }
        return implode(' · ', $bits);
    }

    public static function isInternalEmail(string $email): bool
    {
        $row = db()->fetchOne('SELECT id FROM users WHERE LOWER(email) = ? AND is_active = 1 LIMIT 1', [strtolower(trim($email))]);
        return (bool) $row;
    }

    /**
     * @return array{outcome:string,message:string,similars:list<array{display:string,place:string}>,registration_id?:int}
     */
    public static function check(string $role, string $first, string $last, string $email): array
    {
        if (!in_array($role, ['mieter', 'eigentuemer', 'professionist'], true)) {
            throw new Exception('Bitte die Rolle wählen.');
        }
        $first = trim($first);
        $last = trim($last);
        $email = strtolower(trim($email));
        if ($first === '' || $last === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new Exception('Name und eine gültige E-Mail sind nötig.');
        }
        if (self::isInternalEmail($email)) {
            throw new Exception('Diese Adresse gehört zu einem internen Zugang. Dafür gibt es dieses Formular nicht.');
        }
        $open = db()->fetchOne(
            "SELECT id, status FROM hv_registrations WHERE LOWER(email) = ? AND status IN ('email_pending','admin_pending','password_pending') ORDER BY id DESC LIMIT 1",
            [$email]
        );
        if ($open) {
            return [
                'outcome' => 'already',
                'message' => 'Für diese E-Mail liegt schon eine offene Registrierung. Bitte den Hinweis in der E-Mail abwarten oder die Verwaltung fragen.',
                'similars' => [],
            ];
        }
        $masters = self::masters($role);
        $emailHits = [];
        foreach ($masters as $master) {
            if ($master['email'] !== '' && $master['email'] === $email) {
                $emailHits[] = $master;
            }
        }
        if (count($emailHits) > 1) {
            self::insertPending($role, $first, $last, $email, null, 'admin_pending', null, 'Mehrdeutige E-Mail, keine Automatik.', null);
            return [
                'outcome' => 'admin',
                'message' => 'Die E-Mail ist mehreren Stammdaten zugeordnet. Die Verwaltung prüft den Zugang. Eine Anmeldung ist davor nicht möglich.',
                'similars' => self::publicHints($emailHits),
            ];
        }
        if (count($emailHits) === 1) {
            $hit = $emailHits[0];
            if (!empty($hit['has_login'])) {
                return [
                    'outcome' => 'exists',
                    'message' => 'Für diese Person gibt es bereits einen Zugang. Bitte die Anmeldung verwenden.',
                    'similars' => [],
                ];
            }
            if (self::personMatches($first, $last, $hit)) {
                $id = self::insertPending($role, $first, $last, $email, null, 'email_pending', $hit, 'E-Mail und Name passen.', null);
                $sent = self::sendConfirmLink($id);
                return [
                    'outcome' => 'mail',
                    'message' => $sent
                        ? 'Wir haben einen Bestätigungslink an diese E-Mail gesendet. Der Zugang wird erst mit dem Link und einem eigenen Passwort aktiv.'
                        : 'Der Bestätigungslink konnte nicht zugestellt werden. Die Verwaltung sieht ihn in der Prüfliste und kann ihn weitergeben. Öffentlich wird er nicht angezeigt.',
                    'similars' => [],
                    'registration_id' => $id,
                ];
            }
            self::insertPending($role, $first, $last, $email, null, 'admin_pending', $hit, 'E-Mail gefunden, Name passt nicht.', null);
            return [
                'outcome' => 'admin',
                'message' => 'Die E-Mail ist hinterlegt, der Name passt nicht eindeutig. Es gibt keine automatische Verknüpfung. Die Verwaltung prüft den Vorgang.',
                'similars' => self::publicHints([$hit]),
            ];
        }
        $otherRoles = self::matchingOtherRoles($role, $first, $last, $email);
        if ($otherRoles) {
            $bits = array_map(static function (string $other): string {
                return 'als ' . self::roleLabel($other);
            }, $otherRoles);
            return [
                'outcome' => 'other_role',
                'message' => 'Diese E-Mail ist ' . implode(' und ', $bits) . ' hinterlegt. Bitte diese Rolle wählen. Verknüpft wird nur, wenn die gewählte Rolle passt und der Name übereinstimmt.',
                'similars' => [],
            ];
        }
        return [
            'outcome' => 'full',
            'message' => 'Zu dieser E-Mail liegt kein passender Stammdatensatz. Bitte die übrigen Angaben ausfüllen. Die Verwaltung gibt den Zugang frei.',
            'similars' => self::similars($first, $last, $masters),
        ];
    }

    /**
     * Seiteneffektfrei: sagt nur, ob die Rolle treffen würde.
     *
     * @return array{hit:bool,id:string,reason:string}
     */
    public static function preview(string $role, string $first, string $last, string $email): array
    {
        $email = strtolower(trim($email));
        $hits = self::emailHits(self::masters($role), $email);
        if (count($hits) > 1) {
            return ['hit' => false, 'id' => self::recordId($hits[0]), 'reason' => 'Mehrdeutige E-Mail in der gewählten Rolle'];
        }
        if (count($hits) === 1) {
            $hit = $hits[0];
            $id = self::recordId($hit);
            if (!self::personMatches($first, $last, $hit)) {
                return ['hit' => false, 'id' => $id, 'reason' => 'E-Mail gefunden, Name passt nicht'];
            }
            $source = (string) ($hit['email_source'] ?? '');
            $why = trim((string) ($hit['match_reason'] ?? 'E-Mail und Name passen'));
            if ($source !== '') {
                $why .= ', Quelle ' . $source;
            }
            if (!empty($hit['has_login'])) {
                $why .= ', Zugang existiert schon';
            }
            return ['hit' => true, 'id' => $id, 'reason' => $why];
        }
        $others = self::matchingOtherRoles($role, $first, $last, $email);
        if ($others) {
            return ['hit' => false, 'id' => '', 'reason' => 'E-Mail liegt unter anderer Rolle: ' . implode(',', $others)];
        }
        return ['hit' => false, 'id' => '', 'reason' => 'Kein Stammdatensatz in dieser Rolle'];
    }

    /** @param array<string,mixed> $data */
    public static function submitManual(array $data): void
    {
        $role = (string) ($data['role'] ?? '');
        $first = trim((string) ($data['first_name'] ?? ''));
        $last = trim((string) ($data['last_name'] ?? ''));
        $email = strtolower(trim((string) ($data['email'] ?? '')));
        $phone = trim((string) ($data['phone'] ?? ''));
        $reason = trim((string) ($data['reason'] ?? ''));
        if (!in_array($role, ['mieter', 'eigentuemer', 'professionist'], true)) {
            throw new Exception('Bitte die Rolle wählen.');
        }
        if ($first === '' || $last === '' || $phone === '' || $reason === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new Exception('Name, E-Mail, Telefon und eine kurze Begründung sind nötig.');
        }
        if (self::isInternalEmail($email)) {
            throw new Exception('Diese Adresse gehört zu einem internen Zugang.');
        }
        $plain = (string) ($data['password'] ?? '');
        if ($plain === '' || $plain !== (string) ($data['password2'] ?? '')) {
            throw new Exception('Die Passwörter stimmen nicht überein.');
        }
        $hash = Hv::hashPassword($plain);
        $company = trim((string) ($data['company_name'] ?? ''));
        $trade = trim((string) ($data['trade'] ?? ''));
        $unitId = (int) ($data['unit_id'] ?? 0);
        $wegId = (int) ($data['weg_id'] ?? 0);
        if ($role === 'professionist' && ($company === '' || $trade === '')) {
            throw new Exception('Firma und Gewerk fehlen.');
        }
        if ($role !== 'professionist' && $unitId <= 0 && $wegId <= 0) {
            throw new Exception('Bitte die gewünschte WEG oder das Top angeben.');
        }
        $masters = self::masters($role);
        $suggestion = null;
        foreach ($masters as $master) {
            if ($master['email'] !== '' && $master['email'] === $email) {
                $suggestion = $master;
                break;
            }
        }
        if ($suggestion === null) {
            $ranked = self::ranked($first, $last, $masters);
            if ($ranked && $ranked[0]['score'] >= 5) {
                $suggestion = $ranked[0]['person'];
            }
        }
        self::insertPending($role, $first, $last, $email, $hash, 'admin_pending', $suggestion, 'Keine automatische E-Mail-Zuordnung.', [
            'phone' => $phone,
            'company_name' => $company,
            'trade' => $trade,
            'unit_id' => $unitId ?: null,
            'weg_id' => $wegId ?: null,
            'reason' => $reason,
        ]);
    }

    /** @param array<string,mixed>|null $target @param array<string,mixed>|null $extra */
    private static function insertPending(string $role, string $first, string $last, string $email, ?string $passwordHash, string $status, ?array $target, string $note, ?array $extra): int
    {
        $row = [
            'role' => $role,
            'status' => $status,
            'first_name' => $first,
            'last_name' => $last,
            'email' => $email,
            'phone' => $extra['phone'] ?? null,
            'company_name' => $extra['company_name'] ?? null,
            'trade' => $extra['trade'] ?? ($target['place'] ?? null),
            'weg_id' => $extra['weg_id'] ?? ($target['weg_id'] ?? null),
            'unit_id' => $extra['unit_id'] ?? ($target['unit_id'] ?? null),
            'reason' => $extra['reason'] ?? null,
            'target_contact_id' => $target['contact_id'] ?? null,
            'target_professional_id' => $target['professional_id'] ?? null,
            'target_ownership_id' => $target['ownership_id'] ?? null,
            'target_unit_id' => $target['unit_id'] ?? null,
            'target_weg_id' => $target['weg_id'] ?? null,
            'suggestion_label' => $target ? trim((string) $target['display'] . ' · ' . (string) $target['place']) : null,
            'match_note' => $note,
            'password_hash' => $passwordHash,
            'mail_sent' => 0,
        ];
        return (int) db()->insert('hv_registrations', $row);
    }

    public static function sendConfirmLink(int $id): bool
    {
        $reg = db()->fetchOne('SELECT * FROM hv_registrations WHERE id = ?', [$id]);
        if (!$reg) {
            return false;
        }
        $token = bin2hex(random_bytes(32));
        db()->update('hv_registrations', [
            'token_hash' => hash('sha256', $token),
            'token_expires' => date('Y-m-d H:i:s', time() + 48 * 3600),
            'delivery_token' => null,
            'mail_sent' => 0,
        ], 'id = ?', [$id]);
        $link = self::baseUrl() . '/hausportal/bestaetigen.php?token=' . urlencode($token);
        $body = "Guten Tag " . $reg['first_name'] . " " . $reg['last_name'] . ",\n\n"
            . "bitte schließen Sie die Registrierung innerhalb von 48 Stunden ab:\n" . $link . "\n\n"
            . "Der Link gilt einmal. Danach setzen Sie Ihr Passwort. Vorher ist kein Zugang aktiv.\n";
        $sent = false;
        try {
            require_once __DIR__ . '/../crm_suite/crm_mailer.class.php';
            $result = CrmMailer::send((string) $reg['email'], 'Registrierung bestätigen', $body);
            $sent = !empty($result['ok']) || !empty($result['sent']);
        } catch (Throwable $e) {
            $sent = false;
        }
        if ($sent) {
            db()->update('hv_registrations', ['mail_sent' => 1, 'delivery_token' => null], 'id = ?', [$id]);
            return true;
        }
        db()->update('hv_registrations', ['mail_sent' => 0, 'delivery_token' => $token], 'id = ?', [$id]);
        return false;
    }

    public static function baseUrl(): string
    {
        $host = (string) ($_SERVER['HTTP_HOST'] ?? 'masterdesk.codekreativ.at');
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
        return ($https ? 'https' : 'http') . '://' . $host;
    }

    /** @return array<string,mixed>|null */
    public static function findByToken(string $token): ?array
    {
        $token = trim($token);
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
            return null;
        }
        $row = db()->fetchOne('SELECT * FROM hv_registrations WHERE token_hash = ?', [hash('sha256', $token)]);
        if (!$row || empty($row['token_expires']) || strtotime((string) $row['token_expires']) < time()) {
            return null;
        }
        if (!in_array((string) $row['status'], ['email_pending', 'password_pending'], true)) {
            return null;
        }
        return $row;
    }

    public static function completeWithPassword(string $token, string $password): array
    {
        $reg = self::findByToken($token);
        if (!$reg) {
            throw new Exception('Der Link ist ungültig oder abgelaufen.');
        }
        $hash = Hv::hashPassword($password);
        self::activate($reg, $hash);
        db()->update('hv_registrations', [
            'status' => 'completed',
            'password_hash' => $hash,
            'token_hash' => null,
            'token_expires' => null,
            'delivery_token' => null,
            'decided_at' => date('Y-m-d H:i:s'),
        ], 'id = ?', [(int) $reg['id']]);
        return [
            'role' => (string) $reg['role'],
            'username' => strtolower((string) $reg['email']),
        ];
    }

    /** @param array<string,mixed> $reg */
    public static function approve(int $id, array $choice): void
    {
        $reg = db()->fetchOne('SELECT * FROM hv_registrations WHERE id = ?', [$id]);
        if (!$reg || (string) $reg['status'] !== 'admin_pending') {
            throw new Exception('Diese Registrierung ist nicht mehr offen.');
        }
        $mode = (string) ($choice['assign'] ?? '');
        if ($mode === 'new') {
            $reg = self::createMaster($reg, $choice);
        } elseif ($mode === 'suggestion' || $mode === 'keep') {
            if (empty($reg['target_contact_id']) && empty($reg['target_professional_id']) && empty($reg['target_ownership_id'])) {
                throw new Exception('Es gibt keinen Zuordnungsvorschlag. Bitte den Stamm wählen oder neu anlegen.');
            }
        } else {
            self::applyChosenTarget($reg, $choice);
            $reg = db()->fetchOne('SELECT * FROM hv_registrations WHERE id = ?', [$id]);
        }
        if (!empty($reg['password_hash'])) {
            self::activate($reg, (string) $reg['password_hash']);
            db()->update('hv_registrations', [
                'status' => 'completed',
                'token_hash' => null,
                'delivery_token' => null,
                'decided_at' => date('Y-m-d H:i:s'),
            ], 'id = ?', [$id]);
            return;
        }
        db()->update('hv_registrations', [
            'status' => 'password_pending',
            'decided_at' => date('Y-m-d H:i:s'),
        ], 'id = ?', [$id]);
        self::sendConfirmLink($id);
    }

    public static function reject(int $id): void
    {
        $reg = db()->fetchOne('SELECT id, status FROM hv_registrations WHERE id = ?', [$id]);
        if (!$reg || !in_array((string) $reg['status'], ['admin_pending', 'email_pending', 'password_pending'], true)) {
            throw new Exception('Diese Registrierung kann nicht abgelehnt werden.');
        }
        db()->update('hv_registrations', [
            'status' => 'rejected',
            'token_hash' => null,
            'delivery_token' => null,
            'decided_at' => date('Y-m-d H:i:s'),
        ], 'id = ?', [$id]);
    }

    /** @param array<string,mixed> $reg @param array<string,mixed> $choice @return array<string,mixed> */
    private static function createMaster(array $reg, array $choice): array
    {
        $role = (string) $reg['role'];
        if ($role === 'professionist') {
            $company = trim((string) ($choice['company_name'] ?? $reg['company_name'] ?? ''));
            $trade = trim((string) ($choice['trade'] ?? $reg['trade'] ?? 'Sonstiges'));
            if ($company === '') {
                $company = trim($reg['first_name'] . ' ' . $reg['last_name']);
            }
            $pid = Hv::saveProfessional([
                'company_name' => $company,
                'contact_name' => trim($reg['first_name'] . ' ' . $reg['last_name']),
                'trade' => in_array($trade, Hv::TRADES, true) ? $trade : 'Sonstiges',
                'email' => $reg['email'],
                'phone' => $reg['phone'] ?? '',
                'is_active' => 1,
            ]);
            db()->update('hv_registrations', [
                'target_professional_id' => $pid,
                'suggestion_label' => $company,
            ], 'id = ?', [(int) $reg['id']]);
        } else {
            $unitId = (int) ($choice['unit_id'] ?? $reg['unit_id'] ?? 0);
            if ($unitId <= 0) {
                throw new Exception('Für einen neuen Mieter oder Eigentümer braucht es ein Top.');
            }
            $contactId = (int) db()->insert('customer_contacts', [
                'customer_id' => $unitId,
                'first_name' => $reg['first_name'],
                'last_name' => $reg['last_name'],
                'email' => $reg['email'],
                'phone' => $reg['phone'] ?? null,
                'contact_kind' => $role === 'eigentuemer' ? 'eigentuemer' : 'mieter',
                'is_active' => 1,
                'is_main_contact' => 0,
            ]);
            $ownId = null;
            if ($role === 'eigentuemer') {
                $ownId = Hv::addOwnership([
                    'unit_id' => $unitId,
                    'contact_id' => $contactId,
                    'owner_name' => trim($reg['first_name'] . ' ' . $reg['last_name']),
                    'share_value' => '100',
                    'share_basis' => 'prozent',
                    'valid_from' => date('Y-m-d'),
                ]);
            }
            $chain = Hv::chain($unitId);
            db()->update('hv_registrations', [
                'target_contact_id' => $contactId,
                'target_ownership_id' => $ownId,
                'target_unit_id' => $unitId,
                'target_weg_id' => (int) ($chain['weg']['id'] ?? 0) ?: null,
            ], 'id = ?', [(int) $reg['id']]);
        }
        $fresh = db()->fetchOne('SELECT * FROM hv_registrations WHERE id = ?', [(int) $reg['id']]);
        return $fresh ?: $reg;
    }

    /** @param array<string,mixed> $reg @param array<string,mixed> $choice */
    private static function applyChosenTarget(array $reg, array $choice): void
    {
        $role = (string) $reg['role'];
        if ($role === 'professionist') {
            $pid = (int) ($choice['professional_id'] ?? 0);
            $pro = db()->fetchOne('SELECT id, company_name FROM hv_professionals WHERE id = ?', [$pid]);
            if (!$pro) {
                throw new Exception('Der Professionist fehlt.');
            }
            db()->update('hv_registrations', [
                'target_professional_id' => $pid,
                'suggestion_label' => (string) $pro['company_name'],
            ], 'id = ?', [(int) $reg['id']]);
            return;
        }
        $contactId = (int) ($choice['contact_id'] ?? 0);
        $contact = db()->fetchOne('SELECT * FROM customer_contacts WHERE id = ?', [$contactId]);
        if (!$contact) {
            throw new Exception('Der Kontakt fehlt.');
        }
        $chain = Hv::chain((int) $contact['customer_id']);
        $own = db()->fetchOne(
            'SELECT id FROM hv_ownerships WHERE contact_id = ? AND (valid_to IS NULL OR valid_to >= CURDATE()) ORDER BY id DESC LIMIT 1',
            [$contactId]
        );
        db()->update('hv_registrations', [
            'target_contact_id' => $contactId,
            'target_ownership_id' => (int) ($own['id'] ?? 0) ?: null,
            'target_unit_id' => (int) ($chain['unit']['id'] ?? $contact['customer_id']),
            'target_weg_id' => (int) ($chain['weg']['id'] ?? 0) ?: null,
            'suggestion_label' => trim($contact['first_name'] . ' ' . $contact['last_name']),
        ], 'id = ?', [(int) $reg['id']]);
    }

    /** @param array<string,mixed> $reg */
    private static function activate(array $reg, string $passwordHash): void
    {
        $email = strtolower((string) $reg['email']);
        $role = (string) $reg['role'];
        if ($role === 'professionist') {
            $pid = (int) ($reg['target_professional_id'] ?? 0);
            if ($pid <= 0) {
                throw new Exception('Die Registrierung ist keinem Professionisten zugeordnet.');
            }
            $taken = db()->fetchOne('SELECT id FROM hv_professionals WHERE portal_username = ? AND id <> ?', [$email, $pid]);
            if ($taken) {
                throw new Exception('Dieser Benutzername ist schon vergeben.');
            }
            db()->update('hv_professionals', [
                'portal_username' => $email,
                'portal_password_hash' => $passwordHash,
                'email' => $email,
                'is_active' => 1,
            ], 'id = ?', [$pid]);
            return;
        }
        $contactId = (int) ($reg['target_contact_id'] ?? 0);
        if ($contactId <= 0 && $role === 'mieter' && (int) ($reg['target_unit_id'] ?? 0) <= 0) {
            throw new Exception('Die Registrierung ist keinem Mieter zugeordnet.');
        }
        if ($contactId <= 0 && (int) ($reg['target_ownership_id'] ?? 0) <= 0) {
            throw new Exception('Die Registrierung ist keinem Eigentümer zugeordnet.');
        }
        $exists = db()->fetchOne('SELECT id FROM hv_portal_accounts WHERE username = ?', [$email]);
        $row = [
            'role' => $role,
            'contact_id' => $contactId ?: null,
            'unit_id' => (int) ($reg['target_unit_id'] ?? 0) ?: null,
            'weg_id' => (int) ($reg['target_weg_id'] ?? 0) ?: null,
            'username' => $email,
            'password_hash' => $passwordHash,
            'finance_visible' => 0,
            'is_active' => 1,
        ];
        if ($exists) {
            db()->update('hv_portal_accounts', $row, 'id = ?', [(int) $exists['id']]);
            return;
        }
        db()->insert('hv_portal_accounts', $row);
    }

    /** @param list<array<string,mixed>> $masters @return list<array<string,mixed>> */
    private static function emailHits(array $masters, string $email): array
    {
        $hits = [];
        foreach ($masters as $master) {
            if ($master['email'] !== '' && $master['email'] === $email) {
                $hits[] = $master;
            }
        }
        return $hits;
    }

    /** @return list<string> */
    private static function matchingOtherRoles(string $role, string $first, string $last, string $email): array
    {
        $found = [];
        foreach (['mieter', 'eigentuemer', 'professionist'] as $other) {
            if ($other === $role) {
                continue;
            }
            foreach (self::emailHits(self::masters($other), $email) as $hit) {
                if (self::personMatches($first, $last, $hit)) {
                    $found[] = $other;
                    break;
                }
            }
        }
        return $found;
    }

    private static function roleLabel(string $role): string
    {
        return ['mieter' => 'Mieter', 'eigentuemer' => 'Eigentümer', 'professionist' => 'Professionist'][$role] ?? $role;
    }

    /** @param array<string,mixed> $hit */
    private static function recordId(array $hit): string
    {
        $source = (string) ($hit['email_source'] ?? '');
        if ($source === 'customers.email' && !empty($hit['customer_id'])) {
            return 'customers:' . (int) $hit['customer_id'];
        }
        if (!empty($hit['contact_id']) && $source === 'customer_contacts.email') {
            return 'customer_contacts:' . (int) $hit['contact_id'];
        }
        if (!empty($hit['customer_id'])) {
            return 'customers:' . (int) $hit['customer_id'];
        }
        if (!empty($hit['contact_id'])) {
            return 'customer_contacts:' . (int) $hit['contact_id'];
        }
        if (!empty($hit['ownership_id'])) {
            return 'hv_ownerships:' . (int) $hit['ownership_id'];
        }
        if (!empty($hit['professional_id'])) {
            return 'hv_professionals:' . (int) $hit['professional_id'];
        }
        return '';
    }

    /** @param array<string,mixed> $person */
    private static function personMatches(string $first, string $last, array $person): bool
    {
        if (self::namesMatch($first, $last, (string) $person['first_name'], (string) $person['last_name'])) {
            return true;
        }
        if (($person['kind'] ?? '') === 'professionist') {
            [$cf, $cl] = self::splitName((string) $person['display']);
            return self::namesMatch($first, $last, $cf, $cl);
        }
        return false;
    }

    /** @param list<array<string,mixed>> $people @return list<array{display:string,place:string}> */
    private static function similars(string $first, string $last, array $people): array
    {
        $ranked = self::ranked($first, $last, $people);
        $out = [];
        foreach ($ranked as $row) {
            if ($row['score'] < 3) {
                continue;
            }
            $out[] = [
                'display' => (string) $row['person']['display'],
                'place' => (string) $row['person']['place'],
            ];
            if (count($out) >= 6) {
                break;
            }
        }
        return $out;
    }

    /** @param list<array<string,mixed>> $people @return list<array{score:int,person:array<string,mixed>}> */
    private static function ranked(string $first, string $last, array $people): array
    {
        $ranked = [];
        $ef = self::norm($first);
        $el = self::norm($last);
        $full = trim($ef . ' ' . $el);
        foreach ($people as $person) {
            $pf = self::norm((string) $person['first_name']);
            $pl = self::norm((string) $person['last_name']);
            $pfull = trim($pf . ' ' . $pl);
            $score = 0;
            if ($el !== '' && $el === $pl) {
                $score += 5;
            }
            if ($ef !== '' && explode(' ', $ef)[0] === explode(' ', $pf)[0]) {
                $score += 3;
            }
            if ($full !== '' && $pfull !== '' && levenshtein($full, $pfull) <= 2) {
                $score += 4;
            }
            if ($score > 0) {
                $ranked[] = ['score' => $score, 'person' => $person];
            }
        }
        usort($ranked, static function ($a, $b) {
            return $b['score'] <=> $a['score'];
        });
        return $ranked;
    }

    /** @param list<array<string,mixed>> $people @return list<array{display:string,place:string}> */
    private static function publicHints(array $people): array
    {
        $out = [];
        foreach ($people as $person) {
            $out[] = [
                'display' => (string) ($person['display'] ?? ''),
                'place' => (string) ($person['place'] ?? ''),
            ];
        }
        return $out;
    }
}
