<?php
declare(strict_types=1);

/**
 * Serviceverträge Pro – Verträge, Vorlagen, Positionen, Fälligkeiten.
 */
class ServicevertraegeService
{
    /** @var list<string> */
    private const STATUSES = ['draft', 'active', 'cancelled'];

    /** Status-Labels (DE) */
    public static function statusLabels(): array
    {
        return [
            'draft' => 'Entwurf',
            'active' => 'Aktiv',
            'cancelled' => 'Gekündigt',
            // Legacy (vor 2.81.3)
            'paused' => 'Pausiert',
            'ended' => 'Beendet',
        ];
    }

    public static function statusLabel(string $status): string
    {
        $map = self::statusLabels();
        return $map[$status] ?? $status;
    }

    private static function ready(): bool
    {
        return db()->tableExists('svc_contracts') && db()->tableExists('svc_contract_events');
    }

    private static function hasCol(string $column): bool
    {
        return self::ready() && db()->columnExists('svc_contracts', $column);
    }

    private static function itemsReady(): bool
    {
        return db()->tableExists('svc_contract_items');
    }

    /**
     * Vertragsvorlagen (profilabhängig; Fenestria-Standard: Fensterbau/Montage).
     *
     * @return array<string, array{name:string,contract_type:string,interval_months:int,title:string,body_html:string,items:list<array{description:string,qty:float,unit:?string,unit_price:?float}>}>
     */
    public static function templates(): array
    {
        $profile = 'fensterbau';
        try {
            if (!class_exists('Settings', false)) {
                require_once __DIR__ . '/../settings/settings.class.php';
            }
            $profile = (string) Settings::getMaintenanceProfile();
        } catch (Throwable $e) {
            $profile = 'fensterbau';
        }

        if ($profile === 'pool') {
            return self::templatesPool();
        }

        return self::templatesFensterbau();
    }

    /**
     * @return array<string, array{name:string,contract_type:string,interval_months:int,title:string,body_html:string,items:list<array{description:string,qty:float,unit:?string,unit_price:?float}>}>
     */
    private static function templatesFensterbau(): array
    {
        return [
            'fenster_wartung' => [
                'name' => 'Fenster-/Türen-Wartungsvertrag',
                'contract_type' => 'Fenster-/Türenwartung',
                'interval_months' => 12,
                'title' => 'Wartungsvertrag Fenster/Türen {{objekt}}',
                'body_html' => self::tplBodyFensterWartung(),
                'items' => [
                    ['description' => 'Gängigkeit, Beschläge schmieren und nachstellen', 'qty' => 1, 'unit' => 'pauschal', 'unit_price' => null],
                    ['description' => 'Dichtungen und Entwässerung prüfen', 'qty' => 1, 'unit' => 'pauschal', 'unit_price' => null],
                    ['description' => 'Rahmen-/Glas-/Schließkontrolle inkl. Kurzdokumentation', 'qty' => 1, 'unit' => 'pauschal', 'unit_price' => null],
                ],
            ],
            'beschlag_service' => [
                'name' => 'Beschlags-Servicevertrag',
                'contract_type' => 'Beschlagsservice',
                'interval_months' => 12,
                'title' => 'Beschlags-Service {{objekt}}',
                'body_html' => self::tplBodyBeschlagService(),
                'items' => [
                    ['description' => 'Beschläge reinigen, schmieren, nachjustieren', 'qty' => 1, 'unit' => 'pauschal', 'unit_price' => null],
                    ['description' => 'Schließfunktion / Getriebe Funktionstest', 'qty' => 1, 'unit' => 'pauschal', 'unit_price' => null],
                ],
            ],
            'dichtungs_jahreswartung' => [
                'name' => 'Dichtungs-/Jahreswartung',
                'contract_type' => 'Dichtungswartung',
                'interval_months' => 12,
                'title' => 'Dichtungs- und Jahreswartung {{objekt}}',
                'body_html' => self::tplBodyDichtungWartung(),
                'items' => [
                    ['description' => 'Dichtprofile prüfen und Pflegehinweise', 'qty' => 1, 'unit' => 'pauschal', 'unit_price' => null],
                    ['description' => 'Anschlussfugen / Entwässerung kontrollieren', 'qty' => 1, 'unit' => 'pauschal', 'unit_price' => null],
                ],
            ],
            'montage_nachsorge' => [
                'name' => 'Montage-Nachsorge',
                'contract_type' => 'Montage-Nachsorge',
                'interval_months' => 12,
                'title' => 'Montage-Nachsorge {{objekt}}',
                'body_html' => self::tplBodyMontageNachsorge(),
                'items' => [
                    ['description' => 'Einbauzustand / Anschlüsse prüfen', 'qty' => 1, 'unit' => 'pauschal', 'unit_price' => null],
                    ['description' => 'Nachjustierung nach Bedarf', 'qty' => 1, 'unit' => 'pauschal', 'unit_price' => null],
                ],
            ],
            'vollwartung' => [
                'name' => 'Vollwartung Objekt',
                'contract_type' => 'Vollwartung',
                'interval_months' => 6,
                'title' => 'Vollwartungsvertrag {{objekt}}',
                'body_html' => self::tplBodyFensterVollwartung(),
                'items' => [
                    ['description' => 'Umfassende Fenster-/Türwartung im vereinbarten Intervall', 'qty' => 1, 'unit' => 'Intervall', 'unit_price' => null],
                    ['description' => 'Verschleißteile / Beschläge nach Aufwand', 'qty' => 1, 'unit' => 'nach Aufwand', 'unit_price' => null],
                ],
            ],
            'stoerung_pauschale' => [
                'name' => 'Störungs-/Servicepauschale',
                'contract_type' => 'Servicepauschale',
                'interval_months' => 12,
                'title' => 'Servicepauschale / Bereitschaft {{objekt}}',
                'body_html' => self::tplBodyStoerung(),
                'items' => [
                    ['description' => 'Jährliche Bereitschafts-/Servicepauschale', 'qty' => 1, 'unit' => 'Jahr', 'unit_price' => null],
                    ['description' => 'Anfahrt im Störungsfall (innerhalb Vereinbarung)', 'qty' => 1, 'unit' => 'pauschal', 'unit_price' => null],
                ],
            ],
        ];
    }

    /**
     * @return array<string, array{name:string,contract_type:string,interval_months:int,title:string,body_html:string,items:list<array{description:string,qty:float,unit:?string,unit_price:?float}>}>
     */
    private static function templatesPool(): array
    {
        return [
            'pool_wartung' => [
                'name' => 'Pool-Wartungsvertrag',
                'contract_type' => 'Pool-Wartung',
                'interval_months' => 12,
                'title' => 'Pool-Wartungsvertrag {{objekt}}',
                'body_html' => self::tplBodyPoolWartung(),
                'items' => [
                    ['description' => 'Filterreinigung / Rückspülung', 'qty' => 1, 'unit' => 'pauschal', 'unit_price' => null],
                    ['description' => 'Wasserchemie prüfen & einstellen (pH, Desinfektion, Alkalität)', 'qty' => 1, 'unit' => 'pauschal', 'unit_price' => null],
                    ['description' => 'Technik-Check (Pumpe, Steuerung, Heiz-/Filteranlage)', 'qty' => 1, 'unit' => 'pauschal', 'unit_price' => null],
                ],
            ],
            'pool_saison' => [
                'name' => 'Pool-Saisonvertrag',
                'contract_type' => 'Saisonvertrag',
                'interval_months' => 12,
                'title' => 'Pool-Saisonvertrag {{objekt}}',
                'body_html' => self::tplBodyPoolSaison(),
                'items' => [
                    ['description' => 'Frühjahr: Inbetriebnahme inkl. Funktionsprüfung', 'qty' => 1, 'unit' => 'pauschal', 'unit_price' => null],
                    ['description' => 'Herbst: Außerbetriebnahme / Einwinterungsvorbereitung', 'qty' => 1, 'unit' => 'pauschal', 'unit_price' => null],
                ],
            ],
            'vollwartung' => [
                'name' => 'Vollwartungsvertrag',
                'contract_type' => 'Vollwartung',
                'interval_months' => 1,
                'title' => 'Vollwartungsvertrag {{objekt}}',
                'body_html' => self::tplBodyVollwartung(),
                'items' => [
                    ['description' => 'Regelmäßige Vollwartung inkl. Verbrauchsmaterial (lt. Vertrag)', 'qty' => 1, 'unit' => 'Monat', 'unit_price' => null],
                    ['description' => 'Zusatzleistungen / Ersatzteile nach Aufwand', 'qty' => 1, 'unit' => 'nach Aufwand', 'unit_price' => null],
                ],
            ],
            'stoerung_pauschale' => [
                'name' => 'Störungs-/Servicepauschale',
                'contract_type' => 'Servicepauschale',
                'interval_months' => 12,
                'title' => 'Servicepauschale / Bereitschaft {{objekt}}',
                'body_html' => self::tplBodyStoerung(),
                'items' => [
                    ['description' => 'Jährliche Bereitschafts-/Servicepauschale', 'qty' => 1, 'unit' => 'Jahr', 'unit_price' => null],
                    ['description' => 'Anfahrt im Störungsfall (innerhalb Vereinbarung)', 'qty' => 1, 'unit' => 'pauschal', 'unit_price' => null],
                ],
            ],
            'ueberwinterung' => [
                'name' => 'Überwinterung / Einwinterung',
                'contract_type' => 'Überwinterung',
                'interval_months' => 12,
                'title' => 'Überwinterungsvertrag {{objekt}}',
                'body_html' => self::tplBodyUeberwinterung(),
                'items' => [
                    ['description' => 'Einwinterung (Chemie, Technik, Abdeckung)', 'qty' => 1, 'unit' => 'pauschal', 'unit_price' => null],
                    ['description' => 'Auswinterung / Saisonstart (optional laut Vertrag)', 'qty' => 1, 'unit' => 'pauschal', 'unit_price' => null],
                ],
            ],
        ];
    }

    public static function getTemplate(string $key): ?array
    {
        $all = self::templates();
        return $all[$key] ?? null;
    }

    /**
     * Platzhalter im Text ersetzen.
     */
    public static function applyPlaceholders(string $text, array $vars): string
    {
        $map = [
            '{{kunde}}' => (string) ($vars['kunde'] ?? ''),
            '{{objekt}}' => (string) ($vars['objekt'] ?? ''),
            '{{von}}' => (string) ($vars['von'] ?? ''),
            '{{bis}}' => (string) ($vars['bis'] ?? ''),
            '{{betrag}}' => (string) ($vars['betrag'] ?? ''),
            '{{nummer}}' => (string) ($vars['nummer'] ?? ''),
            '{{intervall}}' => (string) ($vars['intervall'] ?? ''),
            '{{vertragstyp}}' => (string) ($vars['vertragstyp'] ?? ''),
        ];
        return str_replace(array_keys($map), array_values($map), $text);
    }

    /**
     * @return list<array<string,mixed>>
     */
    public static function listContracts(array $f = []): array
    {
        if (!self::ready()) {
            return [];
        }
        $sql = "SELECT s.*, c.company_name, c.first_name, c.last_name, e.name AS equipment_name,
                       DATEDIFF(s.next_due, CURDATE()) AS days_due
                FROM svc_contracts s
                LEFT JOIN customers c ON c.id = s.customer_id
                LEFT JOIN equipment e ON e.id = s.equipment_id
                WHERE 1";
        $p = [];
        if (($f['due'] ?? '') === 'due') {
            $sql .= " AND s.status = 'active' AND s.next_due <= DATE_ADD(CURDATE(), INTERVAL 30 DAY)";
        }
        if (!empty($f['status'])) {
            $sql .= ' AND s.status = ?';
            $p[] = (string) $f['status'];
        }
        if (!empty($f['search'])) {
            $sql .= ' AND (s.number LIKE ? OR s.title LIKE ? OR c.company_name LIKE ?)';
            $q = '%' . $f['search'] . '%';
            array_push($p, $q, $q, $q);
        }
        $sql .= ' ORDER BY s.next_due ASC, s.id DESC LIMIT 300';
        return db()->fetchAll($sql, $p);
    }

    public static function getContract(int $id): ?array
    {
        if (!self::ready() || $id < 1) {
            return null;
        }
        $r = db()->fetchOne(
            "SELECT s.*, c.company_name, c.first_name, c.last_name, c.street, c.zip_code, c.city,
                    e.name AS equipment_name, e.location AS equipment_location
             FROM svc_contracts s
             LEFT JOIN customers c ON c.id = s.customer_id
             LEFT JOIN equipment e ON e.id = s.equipment_id
             WHERE s.id = ?",
            [$id]
        );
        if (!$r) {
            return null;
        }
        $r['events'] = db()->fetchAll(
            'SELECT * FROM svc_contract_events WHERE contract_id = ? ORDER BY event_date DESC, id DESC',
            [$id]
        );
        $r['items'] = self::itemsReady()
            ? db()->fetchAll(
                'SELECT * FROM svc_contract_items WHERE contract_id = ? ORDER BY sort_order ASC, id ASC',
                [$id]
            )
            : [];
        $r['customer_label'] = self::customerLabel($r);
        return $r;
    }

    public static function nextNumber(): string
    {
        $p = 'SV-' . date('Y') . '-';
        $r = db()->fetchOne(
            'SELECT number FROM svc_contracts WHERE number LIKE ? ORDER BY id DESC LIMIT 1',
            [$p . '%']
        );
        $n = 1;
        if ($r && preg_match('/(\d+)$/', (string) $r['number'], $m)) {
            $n = (int) $m[1] + 1;
        }
        return $p . str_pad((string) $n, 4, '0', STR_PAD_LEFT);
    }

    public static function normalizeStatus(?string $status): string
    {
        $s = strtolower(trim((string) $status));
        // Legacy-Mapping (UI → neu)
        if ($s === 'paused') {
            $s = 'draft';
        }
        if ($s === 'ended') {
            $s = 'cancelled';
        }
        if ($s === '' || !in_array($s, self::STATUSES, true)) {
            return 'active';
        }
        return $s;
    }

    /**
     * Status für DB-Schreiben: vor 2.81.3 nur active/paused/ended.
     */
    private static function statusForDb(string $status): string
    {
        $status = self::normalizeStatus($status);
        if (self::hasCol('body_html')) {
            return $status;
        }
        // Altes ENUM
        if ($status === 'draft') {
            return 'paused';
        }
        if ($status === 'cancelled') {
            return 'ended';
        }
        return 'active';
    }

    /**
     * Vertrag anlegen.
     *
     * @return array{success:bool,message:string,id?:int}
     */
    public static function createContract(array $d, int $u): array
    {
        if (!self::ready()) {
            return ['success' => false, 'message' => 'Servicevertrags-Schema ist noch nicht verfügbar (DB-Update 2.81.0 / 2.81.3).'];
        }
        if (self::isTrialLimited()) {
            return ['success' => false, 'message' => 'Testlimit von 15 Verträgen erreicht.'];
        }
        $customerId = (int) ($d['customer_id'] ?? 0);
        $title = trim((string) ($d['title'] ?? ''));
        if ($customerId < 1 || $title === '') {
            return ['success' => false, 'message' => 'Kunde und Titel sind erforderlich.'];
        }

        $status = self::statusForDb(isset($d['status']) ? (string) $d['status'] : 'draft');
        $interval = max(1, (int) ($d['interval_months'] ?? 12));
        $validFrom = self::normalizeDate($d['valid_from'] ?? null) ?? date('Y-m-d');
        $validTo = self::normalizeDate($d['valid_to'] ?? null);
        $nextDue = self::normalizeDate($d['next_due'] ?? null) ?? $validFrom;
        $fee = ($d['annual_fee'] ?? '') !== '' && $d['annual_fee'] !== null
            ? (float) $d['annual_fee']
            : null;
        $equipmentId = (int) ($d['equipment_id'] ?? 0);
        $equipmentId = $equipmentId > 0 ? $equipmentId : null;
        $notes = trim((string) ($d['notes'] ?? ''));
        $bodyHtml = (string) ($d['body_html'] ?? '');
        $contractType = mb_substr(trim((string) ($d['contract_type'] ?? '')), 0, 80);
        $templateKey = mb_substr(trim((string) ($d['template_key'] ?? '')), 0, 60);
        $conditions = trim((string) ($d['conditions_text'] ?? ''));

        // Vorlage anwenden, wenn gewählt und Text leer
        $tplKey = $templateKey !== '' ? $templateKey : trim((string) ($d['template'] ?? ''));
        if ($tplKey !== '' && ($bodyHtml === '' || !empty($d['apply_template']))) {
            $filled = self::buildFromTemplate($tplKey, $d);
            if ($filled !== null) {
                if ($title === '' || !empty($d['apply_template'])) {
                    $title = $filled['title'];
                }
                if ($contractType === '' || !empty($d['apply_template'])) {
                    $contractType = $filled['contract_type'];
                }
                if ($bodyHtml === '' || !empty($d['apply_template'])) {
                    $bodyHtml = $filled['body_html'];
                }
                if (empty($d['interval_months']) || !empty($d['apply_template'])) {
                    $interval = $filled['interval_months'];
                }
                if ((empty($d['items']) || !empty($d['apply_template'])) && !empty($filled['items'])) {
                    $d['items'] = $filled['items'];
                }
                $templateKey = $tplKey;
            }
        }

        $title = mb_substr($title, 0, 200);
        $now = date('Y-m-d H:i:s');
        $row = [
            'number' => self::nextNumber(),
            'customer_id' => $customerId,
            'equipment_id' => $equipmentId,
            'title' => $title,
            'interval_months' => $interval,
            'next_due' => $nextDue,
            'annual_fee' => $fee,
            'status' => $status,
            'notes' => $notes !== '' ? $notes : null,
            'created_by' => $u ?: null,
            'created_at' => $now,
            'updated_at' => $now,
        ];

        if (self::hasCol('contract_type')) {
            $row['contract_type'] = $contractType !== '' ? $contractType : null;
        }
        if (self::hasCol('valid_from')) {
            $row['valid_from'] = $validFrom;
        }
        if (self::hasCol('valid_to')) {
            $row['valid_to'] = $validTo;
        }
        if (self::hasCol('body_html')) {
            $row['body_html'] = $bodyHtml !== '' ? $bodyHtml : null;
        }
        if (self::hasCol('template_key')) {
            $row['template_key'] = $templateKey !== '' ? $templateKey : null;
        }
        if (self::hasCol('conditions_text')) {
            $row['conditions_text'] = $conditions !== '' ? $conditions : null;
        }

        try {
            $id = (int) db()->insert('svc_contracts', $row);
            if ($id < 1) {
                return ['success' => false, 'message' => 'Vertrag konnte nicht gespeichert werden.'];
            }
            self::saveItems($id, $d['items'] ?? []);
            db()->insert('svc_contract_events', [
                'contract_id' => $id,
                'event_type' => 'created',
                'event_date' => date('Y-m-d'),
                'notes' => 'Vertrag angelegt' . ($templateKey !== '' ? ' (Vorlage: ' . $templateKey . ')' : ''),
                'created_by' => $u ?: null,
                'created_at' => $now,
            ]);
            return ['success' => true, 'id' => $id, 'message' => 'Servicevertrag angelegt.'];
        } catch (Throwable $e) {
            error_log('ServicevertraegeService::createContract: ' . $e->getMessage());
            return ['success' => false, 'message' => 'Speichern fehlgeschlagen: ' . $e->getMessage()];
        }
    }

    /**
     * Vertrag aktualisieren.
     *
     * @return array{success:bool,message:string,id?:int}
     */
    public static function updateContract(int $id, array $d, int $u): array
    {
        if (!self::ready()) {
            return ['success' => false, 'message' => 'Servicevertrags-Schema ist noch nicht verfügbar.'];
        }
        $existing = self::getContract($id);
        if (!$existing) {
            return ['success' => false, 'message' => 'Vertrag nicht gefunden.'];
        }

        $customerId = (int) ($d['customer_id'] ?? $existing['customer_id']);
        $title = trim((string) ($d['title'] ?? $existing['title']));
        if ($customerId < 1 || $title === '') {
            return ['success' => false, 'message' => 'Kunde und Titel sind erforderlich.'];
        }

        $status = self::statusForDb(isset($d['status']) ? (string) $d['status'] : (string) $existing['status']);
        $interval = max(1, (int) ($d['interval_months'] ?? $existing['interval_months'] ?? 12));
        $validFrom = self::normalizeDate($d['valid_from'] ?? $existing['valid_from'] ?? null);
        $validTo = self::normalizeDate($d['valid_to'] ?? $existing['valid_to'] ?? null);
        $nextDue = self::normalizeDate($d['next_due'] ?? $existing['next_due'] ?? null) ?? date('Y-m-d');
        $feeRaw = $d['annual_fee'] ?? $existing['annual_fee'] ?? '';
        $fee = ($feeRaw !== '' && $feeRaw !== null) ? (float) $feeRaw : null;
        $equipmentId = (int) ($d['equipment_id'] ?? $existing['equipment_id'] ?? 0);
        $equipmentId = $equipmentId > 0 ? $equipmentId : null;
        $notes = trim((string) ($d['notes'] ?? $existing['notes'] ?? ''));
        $bodyHtml = (string) ($d['body_html'] ?? $existing['body_html'] ?? '');
        $contractType = mb_substr(trim((string) ($d['contract_type'] ?? $existing['contract_type'] ?? '')), 0, 80);
        $templateKey = mb_substr(trim((string) ($d['template_key'] ?? $existing['template_key'] ?? '')), 0, 60);
        $conditions = trim((string) ($d['conditions_text'] ?? $existing['conditions_text'] ?? ''));

        if (!empty($d['apply_template'])) {
            $tplKey = trim((string) ($d['template'] ?? $d['template_key'] ?? ''));
            $filled = $tplKey !== '' ? self::buildFromTemplate($tplKey, array_merge($existing, $d)) : null;
            if ($filled !== null) {
                $title = $filled['title'];
                $contractType = $filled['contract_type'];
                $bodyHtml = $filled['body_html'];
                $interval = $filled['interval_months'];
                $templateKey = $tplKey;
                if (!empty($filled['items'])) {
                    $d['items'] = $filled['items'];
                }
            }
        }

        $row = [
            'customer_id' => $customerId,
            'equipment_id' => $equipmentId,
            'title' => mb_substr($title, 0, 200),
            'interval_months' => $interval,
            'next_due' => $nextDue,
            'annual_fee' => $fee,
            'status' => $status,
            'notes' => $notes !== '' ? $notes : null,
            'updated_at' => date('Y-m-d H:i:s'),
        ];
        if (self::hasCol('contract_type')) {
            $row['contract_type'] = $contractType !== '' ? $contractType : null;
        }
        if (self::hasCol('valid_from')) {
            $row['valid_from'] = $validFrom;
        }
        if (self::hasCol('valid_to')) {
            $row['valid_to'] = $validTo;
        }
        if (self::hasCol('body_html')) {
            $row['body_html'] = $bodyHtml !== '' ? $bodyHtml : null;
        }
        if (self::hasCol('template_key')) {
            $row['template_key'] = $templateKey !== '' ? $templateKey : null;
        }
        if (self::hasCol('conditions_text')) {
            $row['conditions_text'] = $conditions !== '' ? $conditions : null;
        }

        try {
            db()->update('svc_contracts', $row, 'id = ?', [$id]);
            if (array_key_exists('items', $d)) {
                self::saveItems($id, $d['items']);
            }
            db()->insert('svc_contract_events', [
                'contract_id' => $id,
                'event_type' => 'updated',
                'event_date' => date('Y-m-d'),
                'notes' => 'Vertrag bearbeitet',
                'created_by' => $u ?: null,
                'created_at' => date('Y-m-d H:i:s'),
            ]);
            return ['success' => true, 'id' => $id, 'message' => 'Servicevertrag gespeichert.'];
        } catch (Throwable $e) {
            error_log('ServicevertraegeService::updateContract: ' . $e->getMessage());
            return ['success' => false, 'message' => 'Speichern fehlgeschlagen: ' . $e->getMessage()];
        }
    }

    /**
     * @param list<array<string,mixed>>|array<string,mixed> $items
     */
    public static function saveItems(int $contractId, $items): void
    {
        if (!self::itemsReady() || $contractId < 1) {
            return;
        }
        db()->query('DELETE FROM svc_contract_items WHERE contract_id = ?', [$contractId]);
        if (!is_array($items) || $items === []) {
            return;
        }

        // Formular: items[description][], items[qty][] …
        if (isset($items['description']) && is_array($items['description'])) {
            $normalized = [];
            foreach ($items['description'] as $i => $desc) {
                $normalized[] = [
                    'description' => $desc,
                    'qty' => $items['qty'][$i] ?? 1,
                    'unit' => $items['unit'][$i] ?? null,
                    'unit_price' => $items['unit_price'][$i] ?? null,
                ];
            }
            $items = $normalized;
        }

        $sort = 0;
        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }
            $desc = trim((string) ($item['description'] ?? ''));
            if ($desc === '') {
                continue;
            }
            $qty = (float) ($item['qty'] ?? 1);
            if ($qty <= 0) {
                $qty = 1;
            }
            $unit = trim((string) ($item['unit'] ?? ''));
            $priceRaw = $item['unit_price'] ?? '';
            $price = ($priceRaw !== '' && $priceRaw !== null) ? (float) $priceRaw : null;
            db()->insert('svc_contract_items', [
                'contract_id' => $contractId,
                'sort_order' => $sort++,
                'description' => mb_substr($desc, 0, 500),
                'qty' => $qty,
                'unit' => $unit !== '' ? mb_substr($unit, 0, 40) : null,
                'unit_price' => $price,
            ]);
        }
    }

    /**
     * @return array{success:bool,message:string}
     */
    public static function markDone(int $id, string $date, int $u): array
    {
        $c = self::getContract($id);
        if (!$c) {
            return ['success' => false, 'message' => 'Vertrag nicht gefunden.'];
        }
        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? $date : date('Y-m-d');
        $next = date('Y-m-d', strtotime($date . ' +' . max(1, (int) $c['interval_months']) . ' months'));
        db()->insert('svc_contract_events', [
            'contract_id' => $id,
            'event_type' => 'done',
            'event_date' => $date,
            'notes' => 'Wartung erledigt; nächster Termin ' . $next,
            'created_by' => $u ?: null,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
        db()->update(
            'svc_contracts',
            ['last_done' => $date, 'next_due' => $next, 'updated_at' => date('Y-m-d H:i:s')],
            'id = ?',
            [$id]
        );
        return ['success' => true, 'message' => 'Erledigung gespeichert.'];
    }

    /**
     * @return array{success:bool,message:string,url?:string}
     */
    public static function suggestInvoice(int $id, int $u): array
    {
        $c = self::getContract($id);
        if (!$c) {
            return ['success' => false, 'message' => 'Vertrag nicht gefunden.'];
        }
        db()->insert('svc_contract_events', [
            'contract_id' => $id,
            'event_type' => 'invoice_suggested',
            'event_date' => date('Y-m-d'),
            'notes' => 'Rechnungsvorschlag erstellt.',
            'created_by' => $u ?: null,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
        return [
            'success' => true,
            'url' => '../invoices/create.php?customer_id=' . (int) $c['customer_id'],
            'message' => 'Rechnungsvorschlag protokolliert.',
        ];
    }

    public static function isTrialLimited(): bool
    {
        if (!class_exists('License') || License::isModuleLicensed('servicevertraege') || !License::isModuleTrialActive('servicevertraege')) {
            return false;
        }
        if (!db()->tableExists('svc_contracts')) {
            return false;
        }
        return (int) (db()->fetchOne('SELECT COUNT(*) c FROM svc_contracts')['c'] ?? 0) >= 15;
    }

    /**
     * HTML für Druckansicht (sanitized).
     */
    public static function sanitizeBodyHtml(string $html): string
    {
        return strip_tags(
            $html,
            '<p><br><strong><b><em><i><u><ul><ol><li><h1><h2><h3><h4><h5><h6><span><div><table><thead><tbody><tr><th><td>'
        );
    }

    public static function formatMoney(?float $amount): string
    {
        if ($amount === null) {
            return '—';
        }
        return number_format($amount, 2, ',', '.') . ' €';
    }

    public static function customerLabel(array $row): string
    {
        $company = trim((string) ($row['company_name'] ?? ''));
        if ($company !== '') {
            return $company;
        }
        return trim(trim((string) ($row['first_name'] ?? '')) . ' ' . trim((string) ($row['last_name'] ?? '')));
    }

    private static function normalizeDate($value): ?string
    {
        $v = trim((string) ($value ?? ''));
        if ($v === '') {
            return null;
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) {
            return $v;
        }
        $ts = strtotime($v);
        return $ts ? date('Y-m-d', $ts) : null;
    }

    /**
     * Vorlage mit Platzhaltern aus Formular-/Kundendaten füllen.
     *
     * @return array{title:string,contract_type:string,interval_months:int,body_html:string,items:list<array<string,mixed>>}|null
     */
    public static function buildFromTemplate(string $key, array $d): ?array
    {
        $tpl = self::getTemplate($key);
        if ($tpl === null) {
            return null;
        }

        $kunde = trim((string) ($d['customer_label'] ?? ''));
        if ($kunde === '' && !empty($d['customer_id'])) {
            $c = db()->fetchOne(
                "SELECT company_name, first_name, last_name FROM customers WHERE id = ?",
                [(int) $d['customer_id']]
            );
            if ($c) {
                $kunde = self::customerLabel($c);
            }
        }
        $objekt = trim((string) ($d['equipment_name'] ?? $d['objekt'] ?? ''));
        if ($objekt === '' && !empty($d['equipment_id'])) {
            $e = db()->fetchOne('SELECT name FROM equipment WHERE id = ?', [(int) $d['equipment_id']]);
            $objekt = trim((string) ($e['name'] ?? ''));
        }
        if ($objekt === '') {
            $objekt = 'Fenster-/Türobjekt';
        }

        $von = self::normalizeDate($d['valid_from'] ?? null) ?? date('Y-m-d');
        $bis = self::normalizeDate($d['valid_to'] ?? null) ?? '';
        $betrag = '';
        if (($d['annual_fee'] ?? '') !== '' && $d['annual_fee'] !== null) {
            $betrag = self::formatMoney((float) $d['annual_fee']);
        }

        $vars = [
            'kunde' => $kunde !== '' ? $kunde : 'Kunde',
            'objekt' => $objekt,
            'von' => $von,
            'bis' => $bis !== '' ? $bis : 'unbefristet',
            'betrag' => $betrag !== '' ? $betrag : '[Betrag]',
            'nummer' => (string) ($d['number'] ?? ''),
            'intervall' => (string) ($tpl['interval_months'] ?? 12),
            'vertragstyp' => $tpl['contract_type'],
        ];

        return [
            'title' => self::applyPlaceholders($tpl['title'], $vars),
            'contract_type' => $tpl['contract_type'],
            'interval_months' => (int) $tpl['interval_months'],
            'body_html' => self::applyPlaceholders($tpl['body_html'], $vars),
            'items' => $tpl['items'],
        ];
    }

    private static function tplBodyFensterWartung(): string
    {
        return <<<'HTML'
<h2>Wartungsvertrag Fenster / Türen</h2>
<p>zwischen dem Auftragnehmer und <strong>{{kunde}}</strong> für das Objekt <strong>{{objekt}}</strong>.</p>
<p><strong>Laufzeit:</strong> {{von}} bis {{bis}}<br>
<strong>Vergütung:</strong> {{betrag}} (zzgl. gesetzlicher Umsatzsteuer, sofern nicht anders vereinbart)<br>
<strong>Wartungsintervall:</strong> alle {{intervall}} Monate</p>
<h3>§ 1 Leistungsgegenstand</h3>
<p>Der Auftragnehmer führt turnusmäßige Wartungsarbeiten an den genannten Fenstern, Türen bzw. Montageobjekten durch. Der Leistungsumfang umfasst insbesondere:</p>
<ul>
<li>Prüfung der Gängigkeit und Leichtgängigkeit</li>
<li>Schmieren und Nachstellen der Beschläge sowie Funktionsprüfung der Verriegelung</li>
<li>Kontrolle von Dichtungen, Entwässerungsschlitzen, Rahmen und Verglasung</li>
<li>Kurzdokumentation der Arbeiten und Pflegehinweise an den Kunden</li>
</ul>
<h3>§ 2 Termine</h3>
<p>Die Wartungstermine werden einvernehmlich geplant. Der Kunde gewährleistet den Zugang zu den Objekten.</p>
<h3>§ 3 Nicht enthaltene Leistungen</h3>
<p>Reparaturen, Ersatz von Glas, Beschlägen oder Dichtungen sowie Umbauten sind nicht Bestandteil dieses Vertrags und werden gesondert angeboten.</p>
<h3>§ 4 Kündigung</h3>
<p>Der Vertrag kann von beiden Seiten mit einer Frist von vier Wochen zum Monatsende schriftlich gekündigt werden, sofern nichts anderes vereinbart ist.</p>
HTML;
    }

    private static function tplBodyBeschlagService(): string
    {
        return <<<'HTML'
<h2>Beschlags-Servicevertrag</h2>
<p>zwischen dem Auftragnehmer und <strong>{{kunde}}</strong> für das Objekt <strong>{{objekt}}</strong>.</p>
<p><strong>Laufzeit:</strong> {{von}} bis {{bis}}<br>
<strong>Vergütung:</strong> {{betrag}}<br>
<strong>Intervall:</strong> alle {{intervall}} Monate</p>
<h3>§ 1 Leistungsumfang</h3>
<ul>
<li>Reinigen, Schmieren und Nachjustieren der Beschläge</li>
<li>Prüfung von Schließblech, Riegel und Getriebe</li>
<li>Dokumentation von Verschleiß und Empfehlungen</li>
</ul>
<h3>§ 2 Ausschlüsse</h3>
<p>Austausch von Beschlagsteilen, Glas und Dichtungen erfolgt nach Aufwand bzw. gesondertem Angebot.</p>
HTML;
    }

    private static function tplBodyDichtungWartung(): string
    {
        return <<<'HTML'
<h2>Dichtungs- und Jahreswartung</h2>
<p>zwischen dem Auftragnehmer und <strong>{{kunde}}</strong> für das Objekt <strong>{{objekt}}</strong>.</p>
<p><strong>Laufzeit:</strong> {{von}} bis {{bis}}<br>
<strong>Vergütung:</strong> {{betrag}}</p>
<h3>§ 1 Leistungsumfang</h3>
<ul>
<li>Prüfung der Dichtprofile auf Sitz, Elastizität und Vollständigkeit</li>
<li>Kontrolle der Entwässerung und Anschlussfugen</li>
<li>Pflegehinweise und Empfehlungen zum Austausch</li>
</ul>
<h3>§ 2 Material</h3>
<p>Ersatzdichtungen und Verbrauchsmaterial werden – soweit nicht pauschal vereinbart – gesondert berechnet.</p>
HTML;
    }

    private static function tplBodyMontageNachsorge(): string
    {
        return <<<'HTML'
<h2>Montage-Nachsorge</h2>
<p>zwischen dem Auftragnehmer und <strong>{{kunde}}</strong> für das Objekt <strong>{{objekt}}</strong>.</p>
<p><strong>Leistungszeitraum:</strong> {{von}} bis {{bis}}<br>
<strong>Vergütung:</strong> {{betrag}}</p>
<h3>§ 1 Leistungsumfang</h3>
<p>Nach erfolgter Montage prüft der Auftragnehmer den Einbauzustand und führt bei Bedarf eine Nachjustierung durch:</p>
<ul>
<li>Kontrolle von Lot/Waage, Befestigung und Anschlüssen</li>
<li>Prüfung von Dampf-/Schlagregendichtung im sichtbaren Bereich</li>
<li>Funktionstest und Übergabe von Bedienhinweisen</li>
</ul>
<h3>§ 2 Mitwirkung</h3>
<p>Der Kunde stellt den Zugang sicher und meldet erkennbare Mängel unverzüglich.</p>
HTML;
    }

    private static function tplBodyFensterVollwartung(): string
    {
        return <<<'HTML'
<h2>Vollwartungsvertrag Fenster / Türen</h2>
<p>zwischen dem Auftragnehmer und <strong>{{kunde}}</strong> für das Objekt <strong>{{objekt}}</strong>.</p>
<p><strong>Laufzeit:</strong> {{von}} bis {{bis}}<br>
<strong>Vergütung:</strong> {{betrag}} (intervallbezogen, alle {{intervall}} Monat(e))</p>
<h3>§ 1 Leistungsumfang</h3>
<p>Der Auftragnehmer übernimmt die umfassende Betreuung der Fenster-/Türobjekte im vereinbarten Intervall. Enthalten sind:</p>
<ul>
<li>Regelwartung inkl. Beschläge, Dichtungen und Funktionsprüfung</li>
<li>Dokumentation der Einsätze und Pflegehinweise</li>
<li>Verschleißteile nach Aufwand bzw. gemäß Leistungspositionen</li>
</ul>
<h3>§ 2 Ausschlüsse</h3>
<p>Nicht enthalten sind bauliche Maßnahmen, Glasbruch, Neubeschaffung kompletter Elemente sowie Schäden durch unsachgemäße Nutzung oder höhere Gewalt.</p>
HTML;
    }

    private static function tplBodyPoolWartung(): string
    {
        return <<<'HTML'
<h2>Pool-Wartungsvertrag</h2>
<p>zwischen dem Auftragnehmer und <strong>{{kunde}}</strong> für die Anlage <strong>{{objekt}}</strong>.</p>
<p><strong>Laufzeit:</strong> {{von}} bis {{bis}}<br>
<strong>Vergütung:</strong> {{betrag}} (zzgl. gesetzlicher Umsatzsteuer, sofern nicht anders vereinbart)<br>
<strong>Wartungsintervall:</strong> alle {{intervall}} Monate</p>
<h3>§ 1 Leistungsgegenstand</h3>
<p>Der Auftragnehmer führt turnusmäßige Wartungsarbeiten an der genannten Poolanlage durch. Der Leistungsumfang umfasst insbesondere:</p>
<ul>
<li>Prüfung und Einstellung der Wasserchemie (pH-Wert, Desinfektion, Alkalität)</li>
<li>Reinigung bzw. Rückspülung der Filteranlage sowie Kontrolle von Skimmer und Siebkörben</li>
<li>Sicht- und Funktionsprüfung der Anlagentechnik (Pumpe, Steuerung, Heiz-/Filtertechnik)</li>
<li>Kurzdokumentation der durchgeführten Arbeiten und Empfehlungen an den Kunden</li>
</ul>
<h3>§ 2 Termine</h3>
<p>Die Wartungstermine werden einvernehmlich geplant. Der Kunde gewährleistet den Zugang zur Anlage.</p>
<h3>§ 3 Nicht enthaltene Leistungen</h3>
<p>Reparaturen, Ersatzteile, größere Chemie-Nachfüllungen außerhalb des üblichen Wartungsbedarfs sowie Umbauten sind nicht Bestandteil dieses Vertrags und werden gesondert angeboten.</p>
<h3>§ 4 Kündigung</h3>
<p>Der Vertrag kann von beiden Seiten mit einer Frist von vier Wochen zum Monatsende schriftlich gekündigt werden, sofern nichts anderes vereinbart ist.</p>
HTML;
    }

    private static function tplBodyPoolSaison(): string
    {
        return <<<'HTML'
<h2>Pool-Saisonvertrag</h2>
<p>zwischen dem Auftragnehmer und <strong>{{kunde}}</strong> für die Anlage <strong>{{objekt}}</strong>.</p>
<p><strong>Saison / Laufzeit:</strong> {{von}} bis {{bis}}<br>
<strong>Pauschale:</strong> {{betrag}}</p>
<h3>§ 1 Leistungsumfang</h3>
<p>Dieser Vertrag umfasst die saisonale Betreuung der Poolanlage:</p>
<ul>
<li><strong>Frühjahr – Inbetriebnahme:</strong> Funktionsprüfung, Inbetriebnahme der Technik, erste Wasserchemie-Einstellung, Sichtkontrolle Becken und Umfeld</li>
<li><strong>Herbst – Außerbetriebnahme:</strong> Vorbereitung der Anlage auf die ruhende Saison, empfohlene Maßnahmen zur Schonung von Technik und Becken</li>
</ul>
<h3>§ 2 Terminabstimmung</h3>
<p>Die Termine für Inbetriebnahme und Außerbetriebnahme werden rechtzeitig vor Saisonbeginn bzw. -ende vereinbart.</p>
<h3>§ 3 Zusatzleistungen</h3>
<p>Zwischenbesuche, Störungseinsätze und Materiallieferungen sind nicht enthalten und werden nach Aufwand bzw. Angebot berechnet.</p>
HTML;
    }

    private static function tplBodyVollwartung(): string
    {
        return <<<'HTML'
<h2>Vollwartungsvertrag</h2>
<p>zwischen dem Auftragnehmer und <strong>{{kunde}}</strong> für die Anlage <strong>{{objekt}}</strong>.</p>
<p><strong>Laufzeit:</strong> {{von}} bis {{bis}}<br>
<strong>Vergütung:</strong> {{betrag}} (intervallbezogen, alle {{intervall}} Monat(e))</p>
<h3>§ 1 Leistungsumfang</h3>
<p>Der Auftragnehmer übernimmt die umfassende Betreuung der Poolanlage im vereinbarten Intervall. Enthalten sind:</p>
<ul>
<li>Regelmäßige Wartung der Anlagentechnik und Wasserpflege</li>
<li>Verbrauchsmaterial im Rahmen der vereinbarten Pauschale bzw. nach Aufwand (siehe Leistungspositionen)</li>
<li>Dokumentation der Einsätze und Hinweise zum Anlagenbetrieb</li>
</ul>
<h3>§ 2 Verbrauchsmaterial</h3>
<p>Übliche Betriebsmittel der Wasserpflege können pauschal vereinbart oder nach tatsächlichem Aufwand abgerechnet werden. Der gewählte Modus ergibt sich aus den Vertragspositionen und der Vergütung.</p>
<h3>§ 3 Ausschlüsse</h3>
<p>Nicht enthalten sind bauliche Maßnahmen, Neubeschaffungen größerer Anlagenteile sowie Schäden durch unsachgemäße Nutzung oder höhere Gewalt.</p>
HTML;
    }

    private static function tplBodyStoerung(): string
    {
        return <<<'HTML'
<h2>Störungs-/Servicepauschale (Bereitschaft)</h2>
<p>zwischen dem Auftragnehmer und <strong>{{kunde}}</strong> für die Anlage <strong>{{objekt}}</strong>.</p>
<p><strong>Laufzeit:</strong> {{von}} bis {{bis}}<br>
<strong>Jahres-/Servicepauschale:</strong> {{betrag}}</p>
<h3>§ 1 Gegenstand</h3>
<p>Mit der Servicepauschale sichert sich der Kunde eine bevorzugte Bearbeitung von Störungsmeldungen sowie die vereinbarte Anfahrtsregelung im Störungsfall.</p>
<ul>
<li>Annahme und Koordination von Störungsmeldungen während der üblichen Geschäftszeiten</li>
<li>Priorisierte Terminierung im Rahmen der betrieblichen Möglichkeiten</li>
<li>Anfahrt gemäß vereinbarter Pauschale / Konditionen</li>
</ul>
<h3>§ 2 Arbeitszeit und Material</h3>
<p>Arbeitszeit vor Ort, Ersatzteile und Verbrauchsmaterial werden – soweit nicht ausdrücklich in der Pauschale enthalten – gesondert nach Aufwand bzw. Preisliste berechnet.</p>
<h3>§ 3 Keine Verfügbarkeitsgarantie 24/7</h3>
<p>Sofern keine gesonderte Rufbereitschaft vereinbart wurde, gilt die Bearbeitung innerhalb der üblichen Geschäftszeiten.</p>
HTML;
    }

    private static function tplBodyUeberwinterung(): string
    {
        return <<<'HTML'
<h2>Überwinterungs- / Einwinterungsvertrag</h2>
<p>zwischen dem Auftragnehmer und <strong>{{kunde}}</strong> für die Anlage <strong>{{objekt}}</strong>.</p>
<p><strong>Leistungszeitraum:</strong> {{von}} bis {{bis}}<br>
<strong>Vergütung:</strong> {{betrag}}</p>
<h3>§ 1 Einwinterung</h3>
<p>Der Auftragnehmer führt die fachgerechte Einwinterung der Poolanlage durch. Dazu gehören insbesondere:</p>
<ul>
<li>Wasserchemie für die Überwinterung einstellen</li>
<li>Technik gemäß Empfehlung außer Betrieb nehmen bzw. winterfest machen</li>
<li>Hinweise zur Abdeckung und zum Schutz vor Frostschäden</li>
</ul>
<h3>§ 2 Auswinterung (optional)</h3>
<p>Sofern vereinbart, umfasst der Vertrag auch die Auswinterung / den Saisonstart inklusive Funktionsprüfung.</p>
<h3>§ 3 Mitwirkung des Kunden</h3>
<p>Der Kunde stellt den Zugang sicher und beachtet die Hinweise des Auftragnehmers zum winterfesten Betrieb.</p>
HTML;
    }
}
