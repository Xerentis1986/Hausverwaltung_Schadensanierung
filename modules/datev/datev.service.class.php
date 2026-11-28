<?php
declare(strict_types=1);

/**
 * DATEV- & BMD-Export – Buchungsstapel, Stammdaten, Validierung, Protokoll.
 * Ziel BMD NTCS (ASCII/CSV Fremddatenimport) oder DATEV-kompatibles EXTF.
 * Keine DATEV- oder BMD-Zertifizierung.
 */
class DatevService
{
    public const TRIAL_MAX_EXPORTS = 2;

    /** @var list<string> */
    private const BOOKING_HEADERS = [
        'Umsatz (ohne Soll/Haben-Kz)',
        'Soll/Haben-Kennzeichen',
        'WKZ Umsatz',
        'Kurs',
        'Basisumsatz',
        'WKZ Basisumsatz',
        'Konto',
        'Gegenkonto (ohne BU-Schlüssel)',
        'BU-Schlüssel',
        'Belegdatum',
        'Belegfeld 1',
        'Belegfeld 2',
        'Skonto',
        'Buchungstext',
        'Postensperre',
        'Diverse Adressnummer',
        'Geschäftspartnerbank',
        'Sachverhalt',
        'Zinssperre',
        'Beleglink',
        'Beleginfo - Art 1',
        'Beleginfo - Inhalt 1',
        'Beleginfo - Art 2',
        'Beleginfo - Inhalt 2',
        'Beleginfo - Art 3',
        'Beleginfo - Inhalt 3',
        'Beleginfo - Art 4',
        'Beleginfo - Inhalt 4',
        'Beleginfo - Art 5',
        'Beleginfo - Inhalt 5',
        'Beleginfo - Art 6',
        'Beleginfo - Inhalt 6',
        'Beleginfo - Art 7',
        'Beleginfo - Inhalt 7',
        'Beleginfo - Art 8',
        'Beleginfo - Inhalt 8',
        'KOST1 - Kostenstelle',
        'KOST2 - Kostenträger',
        'Kost-Menge',
        'EU-Land u. UStID (Bestimmung)',
        'EU-Steuersatz (Bestimmung)',
        'Abw. Versteuerungsart',
        'Sachverhalt L+L',
        'Funktionsergänzung L+L',
        'BU 49 Hauptfunktionstyp',
        'BU 49 Hauptfunktionsnummer',
        'BU 49 Funktionsergänzung',
        'Zusatzinformation - Art 1',
        'Zusatzinformation - Inhalt 1',
        'Stück',
        'Gewicht',
        'Zahlweise',
        'Forderungsart',
        'Veranlagungsjahr',
        'Zugeordnete Fälligkeit',
        'Skontotyp',
        'Auftragsnummer',
        'Buchungstyp',
        'USt-Schlüssel (Anzahlungen)',
        'EU-Land (Anzahlungen)',
        'Sachverhalt L+L (Anzahlungen)',
        'EU-Steuersatz (Anzahlungen)',
        'Erlöskonto (Anzahlungen)',
        'Herkunft-Kz',
        'Buchungs GUID',
        'KOST-Datum',
        'SEPA-Mandatsreferenz',
        'Skontosperre',
        'Gesellschaftername',
        'Beteiligtennummer',
        'Identifikationsnummer',
        'Zeichnernummer',
        'Postensperre bis',
        'Bezeichnung SoBil-Sachverhalt',
        'Kennzeichen SoBil-Buchung',
        'Festschreibung',
        'Leistungsdatum',
        'Datum Zuord. Steuerperiode',
        'Fälligkeit',
        'Generalumkehr (GU)',
        'Steuersatz',
        'Land',
        'Abrechnungsreferenz',
        'BVV-Position',
        'EU-Land u. UStID (Ursprung)',
        'EU-Steuersatz (Ursprung)',
        'Abw. Skontokonto',
    ];

    /** @var list<string> */
    private const MASTER_HEADERS = [
        'Konto',
        'Name (Adressattyp Unternehmen)',
        'Unternehmensgegenstand',
        'Name (Adressattyp natürl. Person)',
        'Vorname (Adressattyp natürl. Person)',
        'Name (Adressattyp keine Angabe)',
        'Adressattyp',
        'Kurzbezeichnung',
        'EU-Land',
        'EU-UStID',
        'Anrede',
        'Titel/Akad. Grad',
        'Adelstitel',
        'Namensvorsatz',
        'Adressart',
        'Straße',
        'Postfach',
        'Postleitzahl',
        'Ort',
        'Land',
        'Versandmethode',
        'Adresszusatz',
        'Abweichende Anrede',
        'Abw. Zustellbezeichnung 1',
        'Abw. Zustellbezeichnung 2',
        'Kennz. Korrespondenzadresse',
        'Adresse Gültig von',
        'Adresse Gültig bis',
        'Telefon',
        'Bemerkung (Adresse)',
        'E-Mail',
        'Internet',
        'Fax',
        'Sonstige',
    ];

    private static function ready(string $table): bool
    {
        return db()->tableExists($table);
    }

    /** @return array<string, string> */
    public static function defaultSettings(): array
    {
        return [
            'target_system' => 'bmd',
            'beraternummer' => '',
            'mandantennummer' => '',
            'bmd_firmennummer' => '',
            'bmd_mandant' => '',
            'kontenrahmen' => 'EKR',
            'sachkontenlaenge' => '4',
            'wj_beginn' => date('Y') . '-01-01',
            'diktatzeichen' => 'LTX',
            'festschreibung' => '0',
            'waehrung' => 'EUR',
            'debitor_base' => '20000',
            'kreditor_base' => '33000',
            'use_customer_number' => '1',
            'revenue_19' => '4000',
            'revenue_7' => '4100',
            'revenue_10' => '4100',
            'revenue_13' => '4000',
            'revenue_0' => '4580',
            'revenue_20' => '4000',
            'expense_default' => '7300',
            'bu_19' => '3',
            'bu_20' => '3',
            'bu_7' => '2',
            'bu_10' => '2',
            'bu_13' => '3',
            'bu_0' => '0',
            'tax_code_20' => '20',
            'tax_code_19' => '19',
            'tax_code_13' => '13',
            'tax_code_10' => '10',
            'tax_code_7' => '7',
            'tax_code_0' => '0',
            'use_bu_keys' => '1',
            'amount_basis' => 'brutto',
            'encoding' => 'cp1252',
        ];
    }

    public static function targetSystemLabel(string $target): string
    {
        return $target === 'datev' ? 'DATEV EXTF (DE)' : 'BMD NTCS (AT)';
    }

    public static function isBmdTarget(array $settings): bool
    {
        return ($settings['target_system'] ?? 'bmd') !== 'datev';
    }

    /** @param array<string, mixed> $export */
    public static function exportTarget(array $export): string
    {
        $t = strtolower(trim((string) ($export['target_system'] ?? '')));
        if (in_array($t, ['bmd', 'datev'], true)) {
            return $t;
        }
        $snap = json_decode((string) ($export['settings_snapshot'] ?? ''), true);
        if (is_array($snap) && in_array((string) ($snap['target_system'] ?? ''), ['bmd', 'datev'], true)) {
            return (string) $snap['target_system'];
        }
        $hint = (string) ($export['filename'] ?? '') . ' ' . (string) ($export['zip_filename'] ?? '') . ' ' . (string) ($export['number'] ?? '');
        if (preg_match('/BMD[_-]/i', $hint)) {
            return 'bmd';
        }
        if (preg_match('/EXTF_|DATEV[_-]/i', $hint)) {
            return 'datev';
        }
        return 'bmd';
    }

    /** SKR-/EKR-Standardkonten (wenn Kontenrahmen gewechselt wird). */
    public static function skrDefaults(string $skr): array
    {
        $skr = strtoupper($skr);
        if ($skr === 'EKR') {
            return [
                'revenue_19' => '4000',
                'revenue_7' => '4100',
                'revenue_10' => '4100',
                'revenue_13' => '4000',
                'revenue_0' => '4580',
                'revenue_20' => '4000',
                'expense_default' => '7300',
                'debitor_base' => '20000',
                'kreditor_base' => '33000',
            ];
        }
        if ($skr === 'SKR04') {
            return [
                'revenue_19' => '4400',
                'revenue_7' => '4300',
                'revenue_10' => '4300',
                'revenue_13' => '4400',
                'revenue_0' => '4100',
                'revenue_20' => '4400',
                'expense_default' => '6300',
            ];
        }
        return [
            'revenue_19' => '8400',
            'revenue_7' => '8300',
            'revenue_10' => '8300',
            'revenue_13' => '8400',
            'revenue_0' => '8100',
            'revenue_20' => '8400',
            'expense_default' => '4900',
        ];
    }

    /** @return array<string, string> */
    public static function getSettings(): array
    {
        $settings = self::defaultSettings();
        if (!self::ready('datev_settings')) {
            return $settings;
        }
        $rows = db()->fetchAll('SELECT setting_key, setting_value FROM datev_settings');
        foreach ($rows as $row) {
            $key = (string) ($row['setting_key'] ?? '');
            if ($key !== '' && array_key_exists($key, $settings)) {
                $settings[$key] = (string) ($row['setting_value'] ?? '');
            }
        }
        return $settings;
    }

    /** @param array<string, mixed> $input */
    public static function saveSettings(array $input): array
    {
        if (!self::ready('datev_settings')) {
            return ['success' => false, 'message' => 'DATEV-Einstellungen sind noch nicht installiert (DB-Update 2.81.1).'];
        }
        $defaults = self::defaultSettings();
        $skr = strtoupper(trim((string) ($input['kontenrahmen'] ?? 'EKR')));
        if (!in_array($skr, ['EKR', 'SKR03', 'SKR04'], true)) {
            $skr = 'EKR';
        }
        $target = strtolower(trim((string) ($input['target_system'] ?? 'bmd')));
        if (!in_array($target, ['bmd', 'datev'], true)) {
            $target = 'bmd';
        }
        $applySkrDefaults = !empty($input['apply_skr_defaults']);

        $current = self::getSettings();
        $values = [];
        foreach ($defaults as $key => $default) {
            if ($key === 'kontenrahmen') {
                $values[$key] = $skr;
                continue;
            }
            if ($key === 'target_system') {
                $values[$key] = $target;
                continue;
            }
            if ($applySkrDefaults && isset(self::skrDefaults($skr)[$key])) {
                $values[$key] = self::skrDefaults($skr)[$key];
                continue;
            }
            if (in_array($key, ['use_customer_number', 'use_bu_keys', 'festschreibung'], true)) {
                $values[$key] = !empty($input[$key]) ? '1' : '0';
                continue;
            }
            if (!array_key_exists($key, $input)) {
                $values[$key] = $current[$key] ?? $default;
                continue;
            }
            $raw = trim((string) $input[$key]);
            if ($key === 'amount_basis') {
                $values[$key] = $raw === 'netto' ? 'netto' : 'brutto';
                continue;
            }
            if ($key === 'encoding') {
                $values[$key] = $raw === 'utf8' ? 'utf8' : 'cp1252';
                continue;
            }
            if ($key === 'sachkontenlaenge') {
                $values[$key] = (string) max(4, min(8, (int) $raw));
                continue;
            }
            if (in_array($key, ['debitor_base', 'kreditor_base'], true)) {
                $values[$key] = (string) max(1, (int) $raw);
                continue;
            }
            if ($key === 'wj_beginn') {
                $values[$key] = preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw) ? $raw : $default;
                continue;
            }
            if ($key === 'beraternummer') {
                $digits = preg_replace('/\D+/', '', $raw) ?? '';
                $values[$key] = mb_substr($digits, 0, 7);
                continue;
            }
            if ($key === 'mandantennummer') {
                $digits = preg_replace('/\D+/', '', $raw) ?? '';
                $values[$key] = mb_substr($digits, 0, 5);
                continue;
            }
            $values[$key] = mb_substr($raw, 0, 40);
        }

        foreach ($values as $key => $value) {
            $exists = db()->fetchOne('SELECT setting_key FROM datev_settings WHERE setting_key = ?', [$key]);
            if ($exists) {
                db()->update('datev_settings', ['setting_value' => $value], 'setting_key = ?', [$key]);
            } else {
                db()->insert('datev_settings', ['setting_key' => $key, 'setting_value' => $value]);
            }
        }

        return ['success' => true, 'message' => 'Einstellungen für den Transfer nach BMD/DATEV gespeichert.', 'settings' => $values];
    }

    public static function listExports(): array
    {
        if (!self::ready('datev_exports')) {
            return [];
        }
        return db()->fetchAll('SELECT * FROM datev_exports ORDER BY id DESC');
    }

    public static function getExport(int $id): ?array
    {
        if ($id < 1 || !self::ready('datev_exports')) {
            return null;
        }
        $row = db()->fetchOne('SELECT * FROM datev_exports WHERE id = ?', [$id]);
        return $row ?: null;
    }

    public static function getExportItems(int $exportId): array
    {
        if ($exportId < 1 || !self::ready('datev_export_items')) {
            return [];
        }
        return db()->fetchAll(
            'SELECT * FROM datev_export_items WHERE export_id = ? ORDER BY beleg_date, id',
            [$exportId]
        );
    }

    /**
     * @param list<string|int> $keys
     * @return array{invoice:list<int>,expense:list<int>}
     */
    public static function parseSelectedKeys(array $keys): array
    {
        $out = ['invoice' => [], 'expense' => []];
        foreach ($keys as $key) {
            if (!preg_match('/^(invoice|expense):(\d+)$/', trim((string) $key), $m)) {
                continue;
            }
            $id = (int) $m[2];
            if ($id > 0 && !in_array($id, $out[$m[1]], true)) {
                $out[$m[1]][] = $id;
            }
        }
        return $out;
    }

    /**
     * Belege für die BMD-Uploadliste (offen / bereits übertragen).
     *
     * @param array<string, mixed> $filters
     * @return array{rows:list<array<string,mixed>>,stats:array<string,int|float>}
     */
    public static function listUploadQueue(array $filters): array
    {
        $from = (string) ($filters['date_from'] ?? date('Y-m-01'));
        $to = (string) ($filters['date_to'] ?? date('Y-m-d'));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) {
            $from = date('Y-m-01');
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $to) || $to < $from) {
            $to = date('Y-m-d');
        }
        $type = (string) ($filters['doc_type'] ?? 'all');
        if (!in_array($type, ['all', 'invoice', 'expense'], true)) {
            $type = 'all';
        }
        $state = (string) ($filters['upload_state'] ?? 'pending');
        if (!in_array($state, ['all', 'pending', 'uploaded'], true)) {
            $state = 'pending';
        }
        $latest = self::latestExportMap();
        $settings = self::getSettings();
        $rows = [];

        if ($type !== 'expense' && db()->tableExists('invoices')) {
            $invoices = db()->fetchAll(
                "SELECT i.id, i.invoice_number, i.invoice_date, i.due_date, i.status, i.total_amount, i.tax_rate,
                        i.customer_id, c.company_name, c.first_name, c.last_name, c.customer_number
                 FROM invoices i
                 LEFT JOIN customers c ON c.id = i.customer_id
                 WHERE i.invoice_date BETWEEN ? AND ? AND i.status <> 'cancelled'
                 ORDER BY i.invoice_date, i.id",
                [$from, $to]
            );
            foreach ($invoices as $inv) {
                $name = trim((string) (($inv['company_name'] ?? '') !== ''
                    ? $inv['company_name']
                    : trim(($inv['first_name'] ?? '') . ' ' . ($inv['last_name'] ?? ''))));
                $key = 'invoice:' . (int) $inv['id'];
                $exp = $latest[$key] ?? null;
                $rows[] = [
                    'key' => $key,
                    'source_type' => 'invoice',
                    'source_id' => (int) $inv['id'],
                    'beleg_date' => (string) ($inv['invoice_date'] ?? ''),
                    'due_date' => (string) ($inv['due_date'] ?? ''),
                    'ref_number' => (string) ($inv['invoice_number'] ?? ''),
                    'partner' => $name !== '' ? $name : ('Kunde #' . (int) ($inv['customer_id'] ?? 0)),
                    'amount' => (float) ($inv['total_amount'] ?? 0),
                    'tax_rate' => (float) ($inv['tax_rate'] ?? 0),
                    'doc_status' => (string) ($inv['status'] ?? ''),
                    'uploaded' => $exp !== null,
                    'export_number' => (string) ($exp['number'] ?? ''),
                    'export_id' => (int) ($exp['export_id'] ?? 0),
                    'export_at' => (string) ($exp['generated_at'] ?? ''),
                    'konto' => self::resolveDebitorAccount($inv + ['customer_id' => $inv['customer_id']], $settings),
                    'gegenkonto' => self::revenueAccountForTax((float) ($inv['tax_rate'] ?? 0), $settings),
                    'has_file' => true,
                ];
            }
        }

        if ($type !== 'invoice' && db()->tableExists('expenses')) {
            $expenses = db()->fetchAll(
                "SELECT e.id, e.expense_number, e.expense_date, e.status, e.total_amount, e.tax_rate,
                        e.supplier_name, e.description, e.receipt_path, e.receipt_number
                 FROM expenses e
                 WHERE e.expense_date BETWEEN ? AND ? AND e.status <> 'rejected'
                 ORDER BY e.expense_date, e.id",
                [$from, $to]
            );
            foreach ($expenses as $ex) {
                $name = trim((string) ($ex['supplier_name'] ?? ''));
                if ($name === '') {
                    $name = trim((string) ($ex['description'] ?? 'Ausgabe'));
                }
                $key = 'expense:' . (int) $ex['id'];
                $exp = $latest[$key] ?? null;
                $rows[] = [
                    'key' => $key,
                    'source_type' => 'expense',
                    'source_id' => (int) $ex['id'],
                    'beleg_date' => (string) ($ex['expense_date'] ?? ''),
                    'due_date' => '',
                    'ref_number' => (string) (($ex['expense_number'] ?? '') !== '' ? $ex['expense_number'] : ($ex['receipt_number'] ?? ('A' . $ex['id']))),
                    'partner' => $name,
                    'amount' => (float) ($ex['total_amount'] ?? 0),
                    'tax_rate' => (float) ($ex['tax_rate'] ?? 0),
                    'doc_status' => (string) ($ex['status'] ?? ''),
                    'uploaded' => $exp !== null,
                    'export_number' => (string) ($exp['number'] ?? ''),
                    'export_id' => (int) ($exp['export_id'] ?? 0),
                    'export_at' => (string) ($exp['generated_at'] ?? ''),
                    'konto' => trim((string) ($settings['expense_default'] ?? '7300')),
                    'gegenkonto' => self::resolveKreditorAccount($ex, $settings),
                    'has_file' => trim((string) ($ex['receipt_path'] ?? '')) !== '',
                ];
            }
        }

        usort($rows, static function (array $a, array $b): int {
            $d = strcmp((string) $a['beleg_date'], (string) $b['beleg_date']);
            return $d !== 0 ? $d : strcmp((string) $a['key'], (string) $b['key']);
        });

        if ($state === 'pending') {
            $rows = array_values(array_filter($rows, static fn(array $r): bool => empty($r['uploaded'])));
        } elseif ($state === 'uploaded') {
            $rows = array_values(array_filter($rows, static fn(array $r): bool => !empty($r['uploaded'])));
        }

        $pending = 0;
        $uploaded = 0;
        $sumPending = 0.0;
        $sumUploaded = 0.0;
        foreach ($rows as $r) {
            if (!empty($r['uploaded'])) {
                $uploaded++;
                $sumUploaded += (float) $r['amount'];
            } else {
                $pending++;
                $sumPending += (float) $r['amount'];
            }
        }

        return [
            'rows' => $rows,
            'stats' => [
                'count' => count($rows),
                'pending' => $pending,
                'uploaded' => $uploaded,
                'sum_pending' => $sumPending,
                'sum_uploaded' => $sumUploaded,
                'sum' => $sumPending + $sumUploaded,
            ],
            'filters' => [
                'date_from' => $from,
                'date_to' => $to,
                'doc_type' => $type,
                'upload_state' => $state,
            ],
        ];
    }

    /**
     * @param array<string, mixed> $post
     * @return array{success:bool,message:string,id?:int}
     */
    public static function createFromUploadList(array $post, int $user): array
    {
        $sel = self::parseSelectedKeys((array) ($post['selected'] ?? []));
        if ($sel['invoice'] === [] && $sel['expense'] === []) {
            return ['success' => false, 'message' => 'Bitte mindestens einen Beleg in der Uploadliste ankreuzen.'];
        }
        $kind = ($sel['invoice'] !== [] && $sel['expense'] !== [])
            ? 'mixed'
            : ($sel['invoice'] !== [] ? 'invoice' : 'expense');
        $span = self::datesForSelection($sel);
        $from = $span['from'] ?? trim((string) ($post['date_from'] ?? ''));
        $to = $span['to'] ?? trim((string) ($post['date_to'] ?? ''));
        if ($from === '' || $to === '') {
            return ['success' => false, 'message' => 'Für die Auswahl konnte kein Belegdatum ermittelt werden.'];
        }

        return self::createExport([
            'export_kind' => $kind,
            'target_system' => $post['target_system'] ?? null,
            'date_from' => $from,
            'date_to' => $to,
            'status_filter' => 'all',
            'only_unexported' => 0,
            'override_reexport' => 1,
            'include_master_data' => !empty($post['include_master_data']) ? 1 : 0,
            'include_pdfs' => !empty($post['include_pdfs']) ? 1 : 0,
            'notes' => trim((string) ($post['notes'] ?? 'Uploadliste')),
            'selection' => $sel,
        ], $user);
    }

    /** @return array<string, array<string, mixed>> */
    private static function latestExportMap(): array
    {
        $map = [];
        if (!self::ready('datev_export_items')) {
            return $map;
        }
        $rows = db()->fetchAll(
            "SELECT i.source_type, i.source_id, e.id AS export_id, e.number, e.generated_at, e.status
             FROM datev_export_items i
             INNER JOIN datev_exports e ON e.id = i.export_id
             WHERE e.status IN ('generated','downloaded')
               AND i.source_type IN ('invoice','expense')
             ORDER BY e.id DESC"
        );
        foreach ($rows as $r) {
            $key = (string) $r['source_type'] . ':' . (int) $r['source_id'];
            if (!isset($map[$key])) {
                $map[$key] = $r;
            }
        }
        return $map;
    }

    /**
     * @param array{invoice:list<int>,expense:list<int>} $sel
     * @return array{from:?string,to:?string}
     */
    private static function datesForSelection(array $sel): array
    {
        $dates = [];
        if ($sel['invoice'] !== [] && db()->tableExists('invoices')) {
            $ph = implode(',', array_fill(0, count($sel['invoice']), '?'));
            $rows = db()->fetchAll(
                "SELECT invoice_date AS d FROM invoices WHERE id IN ({$ph})",
                $sel['invoice']
            );
            foreach ($rows as $r) {
                if (!empty($r['d'])) {
                    $dates[] = (string) $r['d'];
                }
            }
        }
        if ($sel['expense'] !== [] && db()->tableExists('expenses')) {
            $ph = implode(',', array_fill(0, count($sel['expense']), '?'));
            $rows = db()->fetchAll(
                "SELECT expense_date AS d FROM expenses WHERE id IN ({$ph})",
                $sel['expense']
            );
            foreach ($rows as $r) {
                if (!empty($r['d'])) {
                    $dates[] = (string) $r['d'];
                }
            }
        }
        if ($dates === []) {
            return ['from' => null, 'to' => null];
        }
        sort($dates);
        return ['from' => $dates[0], 'to' => $dates[array_key_last($dates)]];
    }

    /** @return array{invoice:list<int>,expense:list<int>}|null */
    private static function normalizeSelection(mixed $raw): ?array
    {
        if (is_string($raw) && $raw !== '') {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : (preg_split('/[\s,]+/', $raw) ?: []);
        }
        if (!is_array($raw) || $raw === []) {
            return null;
        }
        if (isset($raw['invoice']) || isset($raw['expense'])) {
            $inv = array_values(array_unique(array_map('intval', (array) ($raw['invoice'] ?? []))));
            $exp = array_values(array_unique(array_map('intval', (array) ($raw['expense'] ?? []))));
            $inv = array_values(array_filter($inv, static fn(int $i): bool => $i > 0));
            $exp = array_values(array_filter($exp, static fn(int $i): bool => $i > 0));
            if ($inv === [] && $exp === []) {
                return null;
            }
            return ['invoice' => $inv, 'expense' => $exp];
        }
        $parsed = self::parseSelectedKeys($raw);
        if ($parsed['invoice'] === [] && $parsed['expense'] === []) {
            return null;
        }
        return $parsed;
    }

    /** @return array{invoice?:list<int>,expense?:list<int>} */
    private static function selectionFromExport(array $export): array
    {
        return self::normalizeSelection($export['selection_json'] ?? null) ?? [];
    }

    public static function exportKindLabel(string $kind): string
    {
        return match ($kind) {
            'invoice' => 'Ausgangsrechnungen (Erlöse)',
            'expense' => 'Eingangsrechnungen / Ausgaben',
            'mixed' => 'Uploadliste (AR + ER)',
            'debtors' => 'Debitoren-Stammdaten',
            'creditors' => 'Kreditoren-Stammdaten',
            default => $kind,
        };
    }

    public static function statusLabel(string $status): string
    {
        return match ($status) {
            'draft' => 'Entwurf',
            'preview' => 'Vorschau',
            'generated' => 'Erzeugt',
            'downloaded' => 'Heruntergeladen',
            default => $status,
        };
    }

    /** @param array<string, mixed> $d */
    public static function createExport(array $d, int $user): array
    {
        if (!self::ready('datev_exports')) {
            return ['success' => false, 'message' => 'DATEV-Exporttabelle ist noch nicht installiert.'];
        }
        if (self::isTrialLimited()) {
            return ['success' => false, 'message' => 'Im Testzeitraum sind maximal ' . self::TRIAL_MAX_EXPORTS . ' Exporte möglich.'];
        }

        $kind = (string) ($d['export_kind'] ?? $d['doc_type'] ?? 'invoice');
        if (!in_array($kind, ['invoice', 'expense', 'mixed', 'debtors', 'creditors'], true)) {
            $kind = 'invoice';
        }
        $docType = in_array($kind, ['expense', 'creditors'], true) ? 'expense' : 'invoice';

        $from = trim((string) ($d['date_from'] ?? ''));
        $to = trim((string) ($d['date_to'] ?? ''));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $to) || $from > $to) {
            return ['success' => false, 'message' => 'Bitte einen gültigen Zeitraum wählen.'];
        }

        $statusFilter = (string) ($d['status_filter'] ?? 'all');
        if (!in_array($statusFilter, ['all', 'paid', 'open'], true)) {
            $statusFilter = 'all';
        }

        $settings = self::getSettings();
        $target = strtolower(trim((string) ($d['target_system'] ?? $settings['target_system'] ?? 'bmd')));
        if (!in_array($target, ['bmd', 'datev'], true)) {
            $target = 'bmd';
        }
        $settings['target_system'] = $target;

        $prefix = $target === 'datev' ? 'DATEV-' : 'BMD-';
        $number = $prefix . date('Y') . '-' . str_pad(
            (string) ((int) (db()->fetchOne('SELECT COUNT(*) c FROM datev_exports')['c'] ?? 0) + 1),
            4,
            '0',
            STR_PAD_LEFT
        );

        $payload = [
            'number' => $number,
            'doc_type' => $docType,
            'date_from' => $from,
            'date_to' => $to,
            'status' => 'draft',
            'created_by' => $user ?: null,
            'notes' => trim((string) ($d['notes'] ?? '')) ?: null,
        ];

        if (db()->columnExists('datev_exports', 'export_kind')) {
            $payload['export_kind'] = $kind;
            $payload['status_filter'] = $statusFilter;
            $payload['only_unexported'] = !empty($d['only_unexported']) ? 1 : 0;
            $payload['include_master_data'] = !empty($d['include_master_data']) ? 1 : 0;
            $payload['include_pdfs'] = !empty($d['include_pdfs']) ? 1 : 0;
            $payload['override_reexport'] = !empty($d['override_reexport']) ? 1 : 0;
        }
        if (db()->columnExists('datev_exports', 'target_system')) {
            $payload['target_system'] = $target;
        }
        $selection = self::normalizeSelection($d['selection'] ?? $d['selected'] ?? null);
        if ($selection !== null && db()->columnExists('datev_exports', 'selection_json')) {
            $payload['selection_json'] = json_encode($selection, JSON_UNESCAPED_UNICODE);
        }
        if (db()->columnExists('datev_exports', 'settings_snapshot')) {
            $payload['settings_snapshot'] = json_encode($settings, JSON_UNESCAPED_UNICODE);
        }

        $id = (int) db()->insert('datev_exports', $payload);
        return ['success' => true, 'id' => $id, 'message' => 'Export vorbereitet.'];
    }

    /**
     * Belege laden, validieren und Vorschau speichern (ohne Datei).
     *
     * @return array{success:bool,message:string,export?:array,bookings?:list<array>,master?:list<array>,errors?:list<string>,warnings?:list<string>}
     */
    public static function buildPreview(int $id): array
    {
        $export = self::getExport($id);
        if (!$export) {
            return ['success' => false, 'message' => 'Export nicht gefunden.'];
        }
        $settings = self::settingsFromExport($export);
        $kind = (string) ($export['export_kind'] ?? $export['doc_type'] ?? 'invoice');

        $errors = [];
        $warnings = [];
        self::validateSettings($settings, $errors, $warnings);

        $bookings = [];
        $master = [];

        if (in_array($kind, ['invoice', 'expense', 'mixed'], true)) {
            $docs = self::fetchSourceDocuments($export, $settings);
            foreach ($docs as $doc) {
                $lineKind = $kind === 'mixed'
                    ? (string) ($doc['_source_type'] ?? 'invoice')
                    : $kind;
                $line = self::buildBookingLine($doc, $lineKind, $settings, $errors, $warnings);
                if ($line !== null) {
                    $bookings[] = $line;
                }
            }
            if ($bookings === []) {
                $warnings[] = 'Keine Belege im gewählten Zeitraum / Filter gefunden.';
            }
            if (!empty($export['include_master_data'])) {
                $master = self::buildMasterRowsForBookings($bookings, $kind, $settings);
            }
        } elseif ($kind === 'debtors') {
            $master = self::buildDebtorMaster($export, $settings, $errors, $warnings);
        } elseif ($kind === 'creditors') {
            $master = self::buildCreditorMaster($export, $settings, $errors, $warnings);
        }

        if (db()->columnExists('datev_exports', 'validation_json')) {
            db()->update('datev_exports', [
                'status' => 'preview',
                'row_count' => count($bookings) + count($master),
                'warning_count' => count($warnings),
                'error_count' => count($errors),
                'validation_json' => json_encode([
                    'bookings' => $bookings,
                    'master' => $master,
                    'errors' => $errors,
                    'warnings' => $warnings,
                ], JSON_UNESCAPED_UNICODE),
            ], 'id = ?', [$id]);
        }

        return [
            'success' => true,
            'message' => 'Vorschau erstellt.',
            'export' => self::getExport($id) ?? $export,
            'bookings' => $bookings,
            'master' => $master,
            'errors' => $errors,
            'warnings' => $warnings,
        ];
    }

    /**
     * Dateien erzeugen, Belege markieren, optional ZIP mit PDFs.
     *
     * @return array{success:bool,message:string,filename?:string,zip_filename?:string,rows?:int}
     */
    public static function generateExport(int $id, bool $forceDespiteErrors = false): array
    {
        $preview = self::buildPreview($id);
        if (!$preview['success']) {
            return $preview;
        }
        $errors = $preview['errors'] ?? [];
        if ($errors !== [] && !$forceDespiteErrors) {
            return [
                'success' => false,
                'message' => 'Export blockiert: ' . count($errors) . ' Fehler. Bitte korrigieren oder mit Override fortfahren.',
                'errors' => $errors,
            ];
        }

        $export = self::getExport($id);
        if (!$export) {
            return ['success' => false, 'message' => 'Export nicht gefunden.'];
        }
        $settings = self::settingsFromExport($export);
        $kind = (string) ($export['export_kind'] ?? $export['doc_type'] ?? 'invoice');
        $bookings = $preview['bookings'] ?? [];
        $master = $preview['master'] ?? [];

        $dir = self::uploadDir();
        if ($dir === null) {
            return ['success' => false, 'message' => 'Exportordner konnte nicht erstellt werden.'];
        }

        $stamp = date('YmdHis');
        $files = [];
        $mainFile = null;
        $bmd = self::isBmdTarget($settings);

        if ($bmd) {
            if (in_array($kind, ['invoice', 'expense', 'mixed'], true)) {
                $mainFile = 'BMD_Buchungen_' . $id . '_' . $stamp . '.csv';
                $path = $dir . '/' . $mainFile;
                self::writeBmdBookings($path, $export, $settings, $bookings);
                $files[] = $path;
                $listName = 'BMD_UPLOADLISTE_' . $id . '_' . $stamp . '.csv';
                $listPath = $dir . '/' . $listName;
                self::writeBmdUploadList($listPath, $export, $settings, $bookings);
                $files[] = $listPath;
            } elseif ($kind === 'debtors') {
                $mainFile = 'BMD_Debitoren_' . $id . '_' . $stamp . '.csv';
                $path = $dir . '/' . $mainFile;
                self::writeBmdMaster($path, $settings, $master, 'D');
                $files[] = $path;
            } elseif ($kind === 'creditors') {
                $mainFile = 'BMD_Kreditoren_' . $id . '_' . $stamp . '.csv';
                $path = $dir . '/' . $mainFile;
                self::writeBmdMaster($path, $settings, $master, 'K');
                $files[] = $path;
            }
            if (!empty($export['include_master_data']) && $master !== [] && in_array($kind, ['invoice', 'expense', 'mixed'], true)) {
                $debitoren = array_values(array_filter($master, static fn(array $m): bool => ($m['source_type'] ?? '') === 'customer'));
                $kreditoren = array_values(array_filter($master, static fn(array $m): bool => ($m['source_type'] ?? '') !== 'customer'));
                if ($kind !== 'expense' && $debitoren !== []) {
                    $masterPath = $dir . '/BMD_Debitoren_' . $id . '_' . $stamp . '.csv';
                    self::writeBmdMaster($masterPath, $settings, $debitoren, 'D');
                    $files[] = $masterPath;
                }
                if ($kind !== 'invoice' && $kreditoren !== []) {
                    $masterPath = $dir . '/BMD_Kreditoren_' . $id . '_' . $stamp . '.csv';
                    self::writeBmdMaster($masterPath, $settings, $kreditoren, 'K');
                    $files[] = $masterPath;
                }
                if ($kind === 'invoice' && $debitoren === [] && $master !== []) {
                    $masterPath = $dir . '/BMD_Debitoren_' . $id . '_' . $stamp . '.csv';
                    self::writeBmdMaster($masterPath, $settings, $master, 'D');
                    $files[] = $masterPath;
                }
                if ($kind === 'expense' && $kreditoren === [] && $master !== []) {
                    $masterPath = $dir . '/BMD_Kreditoren_' . $id . '_' . $stamp . '.csv';
                    self::writeBmdMaster($masterPath, $settings, $master, 'K');
                    $files[] = $masterPath;
                }
            }
            $guideName = 'BMD_IMPORT_ANLEITUNG.txt';
            $guidePath = $dir . '/' . $guideName;
            self::writeBmdImportGuide($guidePath, $export, $settings, $mainFile);
            $files[] = $guidePath;
        } elseif (in_array($kind, ['invoice', 'expense', 'mixed'], true)) {
            $mainFile = 'EXTF_Buchungsstapel_' . $id . '_' . $stamp . '.csv';
            $path = $dir . '/' . $mainFile;
            self::writeExtfBookings($path, $export, $settings, $bookings);
            $files[] = $path;
        } elseif ($kind === 'debtors') {
            $mainFile = 'EXTF_Debitoren_' . $id . '_' . $stamp . '.csv';
            $path = $dir . '/' . $mainFile;
            self::writeExtfMaster($path, $export, $settings, $master, 'Debitoren/Kreditoren');
            $files[] = $path;
        } elseif ($kind === 'creditors') {
            $mainFile = 'EXTF_Kreditoren_' . $id . '_' . $stamp . '.csv';
            $path = $dir . '/' . $mainFile;
            self::writeExtfMaster($path, $export, $settings, $master, 'Debitoren/Kreditoren');
            $files[] = $path;
        }

        if (!$bmd && !empty($export['include_master_data']) && $master !== [] && in_array($kind, ['invoice', 'expense', 'mixed'], true)) {
            $masterName = ($kind === 'invoice' ? 'EXTF_Debitoren_' : 'EXTF_Kreditoren_') . $id . '_' . $stamp . '.csv';
            $masterPath = $dir . '/' . $masterName;
            self::writeExtfMaster($masterPath, $export, $settings, $master, 'Debitoren/Kreditoren');
            $files[] = $masterPath;
        }

        $zipName = null;
        $includePdfs = !empty($export['include_pdfs']) && in_array($kind, ['invoice', 'expense', 'mixed'], true);
        if ($includePdfs || count($files) > 1) {
            if (!class_exists('ZipArchive')) {
                return ['success' => false, 'message' => 'PHP ZipArchive fehlt – ZIP-Export nicht möglich.'];
            }
            $zipName = ($bmd ? 'BMD_Export_' : 'DATEV_Export_') . $id . '_' . $stamp . '.zip';
            $zipPath = $dir . '/' . $zipName;
            $zip = new ZipArchive();
            if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                return ['success' => false, 'message' => 'ZIP-Datei konnte nicht erstellt werden.'];
            }
            foreach ($files as $filePath) {
                $zip->addFile($filePath, basename($filePath));
            }
            if ($includePdfs) {
                self::addBelegPdfsToZip($zip, $bookings, $kind);
            }
            $zip->close();
        }

        if (self::ready('datev_export_items')) {
            db()->query('DELETE FROM datev_export_items WHERE export_id = ?', [$id]);
            foreach ($bookings as $line) {
                db()->insert('datev_export_items', [
                    'export_id' => $id,
                    'source_type' => (string) $line['source_type'],
                    'source_id' => (int) $line['source_id'],
                    'account_no' => (string) ($line['konto'] ?? ''),
                    'contra_account' => (string) ($line['gegenkonto'] ?? ''),
                    'amount' => (float) ($line['amount_raw'] ?? 0),
                    'tax_rate' => isset($line['tax_rate']) ? (float) $line['tax_rate'] : null,
                    'ref_number' => (string) ($line['belegfeld1'] ?? ''),
                    'beleg_date' => (string) ($line['beleg_date_iso'] ?? null),
                ]);
            }
            foreach ($master as $row) {
                if (($row['source_type'] ?? '') === '' || (int) ($row['source_id'] ?? 0) < 1) {
                    continue;
                }
                $exists = db()->fetchOne(
                    'SELECT id FROM datev_export_items WHERE export_id = ? AND source_type = ? AND source_id = ?',
                    [$id, $row['source_type'], (int) $row['source_id']]
                );
                if ($exists) {
                    continue;
                }
                db()->insert('datev_export_items', [
                    'export_id' => $id,
                    'source_type' => (string) $row['source_type'],
                    'source_id' => (int) $row['source_id'],
                    'account_no' => (string) ($row['konto'] ?? ''),
                    'contra_account' => null,
                    'amount' => 0,
                    'tax_rate' => null,
                    'ref_number' => (string) ($row['kurzbezeichnung'] ?? ''),
                    'beleg_date' => null,
                ]);
            }
        }

        $update = [
            'filename' => $mainFile,
            'row_count' => count($bookings) + count($master),
            'status' => 'generated',
        ];
        if (db()->columnExists('datev_exports', 'zip_filename')) {
            $update['zip_filename'] = $zipName;
            $update['warning_count'] = count($preview['warnings'] ?? []);
            $update['error_count'] = count($errors);
            $update['generated_at'] = date('Y-m-d H:i:s');
        }
        db()->update('datev_exports', $update, 'id = ?', [$id]);

        return [
            'success' => true,
            'filename' => (string) $mainFile,
            'zip_filename' => $zipName,
            'rows' => count($bookings) + count($master),
            'message' => $bmd
                ? 'BMD-Export wurde erzeugt. Datei in BMD NTCS über Fremddatenimport einlesen.'
                : 'DATEV-Export wurde erzeugt.',
        ];
    }

    /** @deprecated Kompatibilität zum alten MVP-Flow */
    public static function generateCsv(int $id): array
    {
        return self::generateExport($id, true);
    }

    public static function downloadPath(int $id, bool $preferZip = true): ?string
    {
        $e = self::getExport($id);
        if (!$e) {
            return null;
        }
        $dir = dirname(__DIR__, 2) . '/uploads/datev';
        if ($preferZip && !empty($e['zip_filename'])) {
            $zip = $dir . '/' . basename((string) $e['zip_filename']);
            if (is_file($zip)) {
                return $zip;
            }
        }
        $file = basename((string) ($e['filename'] ?? ''));
        if ($file === '') {
            return null;
        }
        $path = $dir . '/' . $file;
        return is_file($path) ? $path : null;
    }

    public static function markDownloaded(int $id): void
    {
        $e = self::getExport($id);
        if ($e && ($e['status'] ?? '') === 'generated') {
            db()->update('datev_exports', ['status' => 'downloaded'], 'id = ?', [$id]);
        }
    }

    public static function isDocumentExported(string $sourceType, int $sourceId): bool
    {
        if ($sourceId < 1 || !self::ready('datev_export_items')) {
            return false;
        }
        $row = db()->fetchOne(
            "SELECT i.id FROM datev_export_items i
             INNER JOIN datev_exports e ON e.id = i.export_id
             WHERE i.source_type = ? AND i.source_id = ?
               AND e.status IN ('generated','downloaded')
             LIMIT 1",
            [$sourceType, $sourceId]
        );
        return (bool) $row;
    }

    public static function isTrialLimited(): bool
    {
        if (!self::ready('datev_exports')) {
            return false;
        }
        $s = class_exists('License') ? License::getModuleTrialStatus('datev') : [];
        if (($s['state'] ?? '') !== 'active') {
            return false;
        }
        $count = (int) (db()->fetchOne('SELECT COUNT(*) c FROM datev_exports')['c'] ?? 0);
        return $count >= self::TRIAL_MAX_EXPORTS;
    }

    public static function trialExportCount(): int
    {
        if (!self::ready('datev_exports')) {
            return 0;
        }
        return (int) (db()->fetchOne('SELECT COUNT(*) c FROM datev_exports')['c'] ?? 0);
    }

    // -------------------------------------------------------------------------
    // Internals
    // -------------------------------------------------------------------------

    /** @return array<string, string> */
    private static function settingsFromExport(array $export): array
    {
        $settings = self::getSettings();
        $snap = json_decode((string) ($export['settings_snapshot'] ?? ''), true);
        if (is_array($snap)) {
            foreach ($snap as $k => $v) {
                if (array_key_exists((string) $k, $settings)) {
                    $settings[(string) $k] = (string) $v;
                }
            }
        }
        $settings['target_system'] = self::exportTarget($export);
        return $settings;
    }

    /** @param list<string> $errors @param list<string> $warnings */
    private static function validateSettings(array $settings, array &$errors, array &$warnings): void
    {
        if (self::isBmdTarget($settings)) {
            $firma = trim($settings['bmd_firmennummer'] ?? '');
            if ($firma === '') {
                $warnings[] = 'BMD-Firmennummer fehlt – in BMD unter Stammdaten prüfen und hier hinterlegen.';
            }
            $rev20 = trim($settings['revenue_20'] ?? '');
            if ($rev20 === '') {
                $errors[] = 'Erlöskonto 20 % fehlt – für den österreichischen EKR typisch 4000.';
            }
            $rahmen = strtoupper(trim((string) ($settings['kontenrahmen'] ?? '')));
            if ($rahmen !== '' && $rahmen !== 'EKR') {
                $warnings[] = 'Für BMD ist der österreichische EKR üblich. Aktuell: ' . $rahmen . ' – unter Einstellungen EKR-Standardkonten setzen.';
            }
        } else {
            $berater = trim($settings['beraternummer'] ?? '');
            $mandant = trim($settings['mandantennummer'] ?? '');
            if ($berater === '') {
                $warnings[] = 'Beraternummer fehlt – Import in DATEV kann scheitern.';
            } elseif (!preg_match('/^\d{1,7}$/', $berater)) {
                $errors[] = 'Beraternummer muss 1–7-stellig numerisch sein.';
            }
            if ($mandant === '') {
                $warnings[] = 'Mandantennummer fehlt – Import in DATEV kann scheitern.';
            } elseif (!preg_match('/^\d{1,5}$/', $mandant)) {
                $errors[] = 'Mandantennummer muss 1–5-stellig numerisch sein.';
            }
        }
        $len = (int) ($settings['sachkontenlaenge'] ?? 4);
        if ($len < 4 || $len > 8) {
            $errors[] = 'Sachkontenlänge muss zwischen 4 und 8 liegen.';
        }
    }

    private static function uploadDir(): ?string
    {
        $dir = dirname(__DIR__, 2) . '/uploads/datev';
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            return null;
        }
        return $dir;
    }

    /** @return list<array<string,mixed>> */
    private static function fetchSourceDocuments(array $export, array $settings): array
    {
        $kind = (string) ($export['export_kind'] ?? $export['doc_type'] ?? 'invoice');
        $from = (string) $export['date_from'];
        $to = (string) $export['date_to'];
        $statusFilter = (string) ($export['status_filter'] ?? 'all');
        $onlyUnexported = !empty($export['only_unexported']);
        $override = !empty($export['override_reexport']);
        $selection = self::selectionFromExport($export);

        if ($kind === 'mixed') {
            $invoices = self::fetchSourceDocuments(array_merge($export, ['export_kind' => 'invoice']), $settings);
            $expenses = self::fetchSourceDocuments(array_merge($export, ['export_kind' => 'expense']), $settings);
            return array_merge($invoices, $expenses);
        }

        if ($kind === 'invoice') {
            if (!db()->tableExists('invoices')) {
                return [];
            }
            $sql = "SELECT i.*, c.customer_number, c.company_name, c.first_name, c.last_name,
                           c.street, c.zip_code, c.city, c.country, c.vat_id, c.email, c.phone
                    FROM invoices i
                    LEFT JOIN customers c ON c.id = i.customer_id
                    WHERE i.invoice_date BETWEEN ? AND ?
                      AND i.status <> 'cancelled'";
            $params = [$from, $to];
            if ($statusFilter === 'paid') {
                $sql .= " AND i.status IN ('paid','partially_paid')";
            } elseif ($statusFilter === 'open') {
                $sql .= " AND i.status IN ('draft','sent','overdue','partially_paid')";
            }
            $sql .= ' ORDER BY i.invoice_date, i.id';
            $rows = db()->fetchAll($sql, $params);
            $out = [];
            $wanted = $selection['invoice'] ?? null;
            foreach ($rows as $r) {
                $rid = (int) $r['id'];
                if (is_array($wanted) && !in_array($rid, $wanted, true)) {
                    continue;
                }
                if ($onlyUnexported && !$override && self::isDocumentExported('invoice', $rid)) {
                    continue;
                }
                $r['_source_type'] = 'invoice';
                $out[] = $r;
            }
            return $out;
        }

        if ($kind === 'expense') {
            if (!db()->tableExists('expenses')) {
                return [];
            }
            $sql = "SELECT e.* FROM expenses e
                    WHERE e.expense_date BETWEEN ? AND ?
                      AND e.status <> 'rejected'";
            $params = [$from, $to];
            if ($statusFilter === 'paid' || $statusFilter === 'open') {
                // Ausgaben: „bezahlt“ ≈ gebucht/genehmigt, „offen“ ≈ Entwurf
                if ($statusFilter === 'paid') {
                    $sql .= " AND e.status IN ('approved','booked')";
                } else {
                    $sql .= " AND e.status IN ('draft','approved')";
                }
            }
            $sql .= ' ORDER BY e.expense_date, e.id';
            $rows = db()->fetchAll($sql, $params);
            $out = [];
            $wanted = $selection['expense'] ?? null;
            foreach ($rows as $r) {
                $rid = (int) $r['id'];
                if (is_array($wanted) && !in_array($rid, $wanted, true)) {
                    continue;
                }
                if ($onlyUnexported && !$override && self::isDocumentExported('expense', $rid)) {
                    continue;
                }
                $r['_source_type'] = 'expense';
                $out[] = $r;
            }
            return $out;
        }

        return [];
    }

    /**
     * @param list<string> $errors
     * @param list<string> $warnings
     * @return array<string,mixed>|null
     */
    private static function buildBookingLine(array $doc, string $kind, array $settings, array &$errors, array &$warnings): ?array
    {
        if ($kind === 'invoice') {
            $id = (int) ($doc['id'] ?? 0);
            $date = (string) ($doc['invoice_date'] ?? '');
            $brutto = (float) ($doc['total_amount'] ?? 0);
            $netto = (float) ($doc['subtotal'] ?? 0);
            $tax = (float) ($doc['tax_rate'] ?? 0);
            $number = (string) ($doc['invoice_number'] ?? '');
            $name = trim((string) (($doc['company_name'] ?? '') !== ''
                ? $doc['company_name']
                : trim(($doc['first_name'] ?? '') . ' ' . ($doc['last_name'] ?? ''))));
            if ($name === '') {
                $name = 'Kunde #' . (int) ($doc['customer_id'] ?? 0);
            }
            $debitor = self::resolveDebitorAccount($doc, $settings);
            $erloes = self::revenueAccountForTax($tax, $settings);
            $bu = self::buKeyForTax($tax, $settings);
            $amount = ($settings['amount_basis'] ?? 'brutto') === 'netto'
                ? ($netto > 0 ? $netto : ($brutto / (1 + $tax / 100)))
                : $brutto;

            if ($amount <= 0) {
                $errors[] = "Rechnung {$number}: Betrag ungültig ({$amount}).";
                return null;
            }
            if ($debitor === '') {
                $errors[] = "Rechnung {$number}: Debitorenkonto fehlt.";
                return null;
            }
            if ($erloes === '') {
                $errors[] = "Rechnung {$number}: Erlöskonto für Steuersatz {$tax}% fehlt.";
                return null;
            }
            if ($date === '') {
                $errors[] = "Rechnung {$number}: Belegdatum fehlt.";
                return null;
            }
            if (self::isDocumentExported('invoice', $id) && empty($GLOBALS['datev_override_ok'])) {
                // Hinweis nur wenn Override gesetzt wurde
            }
            if (self::isDocumentExported('invoice', $id)) {
                $warnings[] = "Rechnung {$number} wurde bereits exportiert (erneuter Export).";
            }

            return [
                'source_type' => 'invoice',
                'source_id' => $id,
                'customer_id' => (int) ($doc['customer_id'] ?? 0),
                'amount_raw' => round($amount, 2),
                'umsatz' => self::formatAmount($amount),
                'sh' => 'S',
                'konto' => $debitor,
                'gegenkonto' => $erloes,
                'bu' => $bu,
                'steuercode' => self::bmdTaxCode($tax, $settings),
                'belegdatum' => self::formatBelegdatum($date),
                'belegdatum_bmd' => self::formatBmdDate($date),
                'beleg_date_iso' => $date,
                'belegfeld1' => self::sanitizeField($number, 36),
                'belegfeld2' => self::sanitizeField((string) ($doc['status'] ?? ''), 12),
                'buchungstext' => self::sanitizeField($name, 60),
                'tax_rate' => $tax,
                'partner_name' => $name,
                'partner_row' => $doc,
                'partner_uid' => self::sanitizeField((string) ($doc['vat_id'] ?? ''), 20),
                'partner_land' => self::countryCode((string) ($doc['country'] ?? 'AT')),
                'belegart' => 'AR',
                'receipt_path' => null,
                'faelligkeit' => self::formatBelegdatum((string) ($doc['due_date'] ?? '')),
                'faelligkeit_bmd' => self::formatBmdDate((string) ($doc['due_date'] ?? '')),
            ];
        }

        // expense
        $id = (int) ($doc['id'] ?? 0);
        $number = (string) ($doc['expense_number'] ?? ('A' . $id));
        $date = (string) ($doc['expense_date'] ?? '');
        $brutto = (float) ($doc['total_amount'] ?? 0);
        $tax = (float) ($doc['tax_rate'] ?? 0);
        $netto = $brutto > 0 && $tax > 0 ? $brutto / (1 + $tax / 100) : (float) ($doc['amount'] ?? $brutto);
        $amount = ($settings['amount_basis'] ?? 'brutto') === 'netto' ? $netto : $brutto;
        $name = trim((string) ($doc['supplier_name'] ?? ''));
        if ($name === '') {
            $name = trim((string) ($doc['description'] ?? 'Ausgabe'));
        }
        $kreditor = self::resolveKreditorAccount($doc, $settings);
        $aufwand = trim((string) ($settings['expense_default'] ?? '4900'));
        $bu = self::buKeyForTax($tax, $settings);

        if ($amount <= 0) {
            $errors[] = "Ausgabe {$number}: Betrag ungültig.";
            return null;
        }
        if ($kreditor === '') {
            $errors[] = "Ausgabe {$number}: Kreditorenkonto fehlt.";
            return null;
        }
        if ($aufwand === '') {
            $errors[] = "Ausgabe {$number}: Aufwandskonto fehlt in den Einstellungen.";
            return null;
        }
        if ($date === '') {
            $errors[] = "Ausgabe {$number}: Belegdatum fehlt.";
            return null;
        }
        if (self::isDocumentExported('expense', $id)) {
            $warnings[] = "Ausgabe {$number} wurde bereits exportiert (erneuter Export).";
        }

        return [
            'source_type' => 'expense',
            'source_id' => $id,
            'customer_id' => 0,
            'amount_raw' => round($amount, 2),
            'umsatz' => self::formatAmount($amount),
            'sh' => 'S',
            'konto' => $aufwand,
            'gegenkonto' => $kreditor,
            'bu' => $bu,
            'steuercode' => self::bmdTaxCode($tax, $settings),
            'belegdatum' => self::formatBelegdatum($date),
            'belegdatum_bmd' => self::formatBmdDate($date),
            'beleg_date_iso' => $date,
            'belegfeld1' => self::sanitizeField($number !== '' ? $number : (string) ($doc['receipt_number'] ?? $id), 36),
            'belegfeld2' => self::sanitizeField((string) ($doc['category'] ?? ''), 12),
            'buchungstext' => self::sanitizeField($name, 60),
            'tax_rate' => $tax,
            'partner_name' => $name,
            'partner_row' => $doc,
            'partner_uid' => self::sanitizeField((string) ($doc['supplier_vat_id'] ?? ''), 20),
            'partner_land' => self::countryCode((string) ($doc['supplier_country'] ?? 'AT')),
            'belegart' => 'ER',
            'receipt_path' => (string) ($doc['receipt_path'] ?? ''),
            'faelligkeit' => '',
            'faelligkeit_bmd' => '',
        ];
    }

    private static function resolveDebitorAccount(array $doc, array $settings): string
    {
        $base = (int) ($settings['debitor_base'] ?? 10000);
        $useCustNo = ($settings['use_customer_number'] ?? '1') === '1';
        $custNo = preg_replace('/\D+/', '', (string) ($doc['customer_number'] ?? '')) ?? '';
        if ($useCustNo && $custNo !== '' && (int) $custNo >= $base) {
            return (string) (int) $custNo;
        }
        if ($useCustNo && $custNo !== '') {
            return (string) ($base + (int) $custNo);
        }
        $cid = (int) ($doc['customer_id'] ?? 0);
        return $cid > 0 ? (string) ($base + $cid) : '';
    }

    private static function resolveKreditorAccount(array $doc, array $settings): string
    {
        $base = (int) ($settings['kreditor_base'] ?? 70000);
        // Keine Lieferanten-ID an expenses – stabile Ableitung aus Name/Nummer
        $seed = trim((string) ($doc['supplier_name'] ?? ''));
        if ($seed === '') {
            $seed = (string) ($doc['expense_number'] ?? $doc['id'] ?? '0');
        }
        $hash = abs(crc32(mb_strtolower($seed))) % 19999;
        return (string) ($base + $hash);
    }

    private static function revenueAccountForTax(float $tax, array $settings): string
    {
        $t = round($tax, 2);
        if ($t >= 18.5 && $t <= 19.5) {
            return trim((string) ($settings['revenue_19'] ?? $settings['revenue_20'] ?? '4000'));
        }
        if ($t >= 19.5 && $t <= 20.5) {
            return trim((string) ($settings['revenue_20'] ?? $settings['revenue_19'] ?? '4000'));
        }
        if ($t >= 12.5 && $t <= 13.5) {
            return trim((string) ($settings['revenue_13'] ?? $settings['revenue_20'] ?? '4000'));
        }
        if ($t >= 9.5 && $t <= 10.5) {
            return trim((string) ($settings['revenue_10'] ?? $settings['revenue_7'] ?? '4100'));
        }
        if ($t >= 6.5 && $t <= 7.5) {
            return trim((string) ($settings['revenue_7'] ?? $settings['revenue_10'] ?? '4100'));
        }
        if ($t <= 0.01) {
            return trim((string) ($settings['revenue_0'] ?? '4580'));
        }
        return trim((string) ($settings['revenue_20'] ?? $settings['revenue_19'] ?? '4000'));
    }

    private static function buKeyForTax(float $tax, array $settings): string
    {
        if (($settings['use_bu_keys'] ?? '1') !== '1') {
            return '';
        }
        $t = round($tax, 2);
        if ($t >= 18.5 && $t <= 19.5) {
            return trim((string) ($settings['bu_19'] ?? '3'));
        }
        if ($t >= 19.5 && $t <= 20.5) {
            return trim((string) ($settings['bu_20'] ?? '3'));
        }
        if ($t >= 12.5 && $t <= 13.5) {
            return trim((string) ($settings['bu_13'] ?? '3'));
        }
        if ($t >= 9.5 && $t <= 10.5) {
            return trim((string) ($settings['bu_10'] ?? '2'));
        }
        if ($t >= 6.5 && $t <= 7.5) {
            return trim((string) ($settings['bu_7'] ?? '2'));
        }
        if ($t <= 0.01) {
            return trim((string) ($settings['bu_0'] ?? '0'));
        }
        return trim((string) ($settings['bu_20'] ?? '3'));
    }

    /** @return list<array<string,mixed>> */
    private static function buildMasterRowsForBookings(array $bookings, string $kind, array $settings): array
    {
        $seen = [];
        $rows = [];
        foreach ($bookings as $b) {
            $lineKind = (string) ($b['source_type'] ?? $kind);
            if ($lineKind === 'invoice') {
                $cid = (int) ($b['customer_id'] ?? 0);
                $key = 'c:' . $cid;
                if ($cid < 1 || isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;
                $doc = $b['partner_row'] ?? [];
                $rows[] = self::masterRowFromCustomer($doc, (string) $b['konto'], $settings);
            } else {
                $konto = (string) ($b['gegenkonto'] ?? '');
                $key = 'k:' . $konto;
                if ($konto === '' || isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;
                $doc = $b['partner_row'] ?? [];
                $rows[] = [
                    'source_type' => 'expense_partner',
                    'source_id' => (int) ($b['source_id'] ?? 0),
                    'konto' => $konto,
                    'name_unternehmen' => self::sanitizeField((string) ($b['partner_name'] ?? ''), 50),
                    'kurzbezeichnung' => self::sanitizeField((string) ($b['partner_name'] ?? ''), 15),
                    'adressattyp' => '2',
                    'strasse' => '',
                    'plz' => '',
                    'ort' => '',
                    'land' => self::countryCode((string) ($doc['supplier_country'] ?? 'AT')),
                    'ustid' => self::sanitizeField((string) ($doc['supplier_vat_id'] ?? ''), 15),
                    'email' => '',
                    'telefon' => '',
                    'eu_land' => '',
                ];
            }
        }
        return $rows;
    }

    /** @return list<array<string,mixed>> */
    private static function buildDebtorMaster(array $export, array $settings, array &$errors, array &$warnings): array
    {
        if (!db()->tableExists('customers')) {
            $errors[] = 'Kundentabelle nicht gefunden.';
            return [];
        }
        $rows = db()->fetchAll(
            "SELECT * FROM customers WHERE status <> 'inactive' OR status IS NULL ORDER BY id"
        );
        $out = [];
        foreach ($rows as $c) {
            $konto = self::resolveDebitorAccount($c + ['customer_id' => $c['id']], $settings);
            if ($konto === '') {
                $warnings[] = 'Kunde #' . (int) $c['id'] . ' ohne Debitorenkonto übersprungen.';
                continue;
            }
            $out[] = self::masterRowFromCustomer($c, $konto, $settings);
        }
        if ($out === []) {
            $warnings[] = 'Keine Debitoren-Stammdaten gefunden.';
        }
        return $out;
    }

    /** @return list<array<string,mixed>> */
    private static function buildCreditorMaster(array $export, array $settings, array &$errors, array &$warnings): array
    {
        $out = [];
        $seen = [];
        if (db()->tableExists('suppliers')) {
            $suppliers = db()->fetchAll('SELECT * FROM suppliers WHERE is_active = 1 OR is_active IS NULL ORDER BY id');
            $base = (int) ($settings['kreditor_base'] ?? 70000);
            foreach ($suppliers as $s) {
                $sid = (int) $s['id'];
                $num = preg_replace('/\D+/', '', (string) ($s['supplier_number'] ?? '')) ?? '';
                $konto = $num !== '' && (int) $num >= $base
                    ? (string) (int) $num
                    : (string) ($base + $sid);
                if (isset($seen[$konto])) {
                    continue;
                }
                $seen[$konto] = true;
                $out[] = [
                    'source_type' => 'supplier',
                    'source_id' => $sid,
                    'konto' => $konto,
                    'name_unternehmen' => self::sanitizeField((string) ($s['company_name'] ?? ''), 50),
                    'kurzbezeichnung' => self::sanitizeField((string) ($s['company_name'] ?? ''), 15),
                    'adressattyp' => '2',
                    'strasse' => self::sanitizeField((string) ($s['street'] ?? ''), 36),
                    'plz' => self::sanitizeField((string) ($s['zip_code'] ?? ''), 10),
                    'ort' => self::sanitizeField((string) ($s['city'] ?? ''), 30),
                    'land' => self::countryCode((string) ($s['country'] ?? 'AT')),
                    'ustid' => self::sanitizeField((string) ($s['vat_id'] ?? ''), 15),
                    'email' => self::sanitizeField((string) ($s['email'] ?? ''), 60),
                    'telefon' => self::sanitizeField((string) ($s['phone'] ?? ''), 20),
                    'eu_land' => '',
                ];
            }
        }
        // Zusätzlich Lieferantennamen aus Ausgaben im Zeitraum
        if (db()->tableExists('expenses')) {
            $expenses = db()->fetchAll(
                "SELECT MIN(id) AS id, supplier_name, MAX(supplier_vat_id) AS supplier_vat_id FROM expenses
                 WHERE expense_date BETWEEN ? AND ? AND supplier_name IS NOT NULL AND supplier_name <> ''
                 GROUP BY supplier_name",
                [$export['date_from'], $export['date_to']]
            );
            foreach ($expenses as $e) {
                $pseudo = ['supplier_name' => $e['supplier_name'], 'expense_number' => '', 'id' => $e['id']];
                $konto = self::resolveKreditorAccount($pseudo, $settings);
                if (isset($seen[$konto])) {
                    continue;
                }
                $seen[$konto] = true;
                $out[] = [
                    'source_type' => 'expense_partner',
                    'source_id' => (int) $e['id'],
                    'konto' => $konto,
                    'name_unternehmen' => self::sanitizeField((string) $e['supplier_name'], 50),
                    'kurzbezeichnung' => self::sanitizeField((string) $e['supplier_name'], 15),
                    'adressattyp' => '2',
                    'strasse' => '',
                    'plz' => '',
                    'ort' => '',
                    'land' => 'AT',
                    'ustid' => self::sanitizeField((string) ($e['supplier_vat_id'] ?? ''), 15),
                    'email' => '',
                    'telefon' => '',
                    'eu_land' => '',
                ];
            }
        }
        if ($out === []) {
            $warnings[] = 'Keine Kreditoren-Stammdaten gefunden.';
        }
        return $out;
    }

    /** @return array<string,mixed> */
    private static function masterRowFromCustomer(array $c, string $konto, array $settings): array
    {
        $company = trim((string) ($c['company_name'] ?? ''));
        $first = trim((string) ($c['first_name'] ?? ''));
        $last = trim((string) ($c['last_name'] ?? ''));
        $isCompany = $company !== '';
        $ustid = trim((string) ($c['vat_id'] ?? ''));
        $euLand = '';
        if (preg_match('/^([A-Z]{2})/i', $ustid, $m)) {
            $euLand = strtoupper($m[1]);
        }
        return [
            'source_type' => 'customer',
            'source_id' => (int) ($c['id'] ?? $c['customer_id'] ?? 0),
            'konto' => $konto,
            'name_unternehmen' => $isCompany ? self::sanitizeField($company, 50) : '',
            'name_person' => !$isCompany ? self::sanitizeField($last, 30) : '',
            'vorname' => !$isCompany ? self::sanitizeField($first, 30) : '',
            'kurzbezeichnung' => self::sanitizeField($isCompany ? $company : trim($first . ' ' . $last), 15),
            'adressattyp' => $isCompany ? '2' : '1',
            'strasse' => self::sanitizeField((string) ($c['street'] ?? ''), 36),
            'plz' => self::sanitizeField((string) ($c['zip_code'] ?? ''), 10),
            'ort' => self::sanitizeField((string) ($c['city'] ?? ''), 30),
            'land' => self::countryCode((string) ($c['country'] ?? 'AT')),
            'ustid' => self::sanitizeField($ustid, 15),
            'email' => self::sanitizeField((string) ($c['email'] ?? ''), 60),
            'telefon' => self::sanitizeField((string) ($c['phone'] ?? ''), 20),
            'eu_land' => $euLand,
        ];
    }

    /** @param list<array<string,mixed>> $bookings */
    private static function writeExtfBookings(string $path, array $export, array $settings, array $bookings): void
    {
        $header = self::buildExtfHeader($export, $settings, 21, 'Buchungsstapel', 13, (string) ($export['number'] ?? 'Buchungsstapel'));
        $lines = [$header, self::csvLine(self::BOOKING_HEADERS)];
        foreach ($bookings as $b) {
            $row = array_fill(0, count(self::BOOKING_HEADERS), '');
            $row[0] = $b['umsatz'];
            $row[1] = $b['sh'];
            $row[2] = $settings['waehrung'] ?? 'EUR';
            $row[6] = $b['konto'];
            $row[7] = $b['gegenkonto'];
            $row[8] = $b['bu'] ?? '';
            $row[9] = $b['belegdatum'];
            $row[10] = $b['belegfeld1'];
            $row[11] = $b['belegfeld2'] ?? '';
            $row[13] = $b['buchungstext'];
            $row[19] = 'Bediener'; // Beleglink-Platzhalter / Herkunftshinweis
            if (!empty($b['faelligkeit'])) {
                // Fälligkeit-Spalte im erweiterten Satz (Index abhängig – als Beleginfo)
                $row[21] = 'Fälligkeit';
                $row[22] = $b['faelligkeit'];
            }
            $row[64] = 'LTX'; // Herkunft-Kz (frei)
            $lines[] = self::csvLine($row);
        }
        self::writeEncodedFile($path, implode("\r\n", $lines) . "\r\n", $settings);
    }

    /** @param list<array<string,mixed>> $master */
    private static function writeExtfMaster(string $path, array $export, array $settings, array $master, string $formatName): void
    {
        $header = self::buildExtfHeader($export, $settings, 16, $formatName, 5, (string) ($export['number'] ?? 'Stammdaten'));
        $lines = [$header, self::csvLine(self::MASTER_HEADERS)];
        foreach ($master as $m) {
            $row = array_fill(0, count(self::MASTER_HEADERS), '');
            $row[0] = (string) ($m['konto'] ?? '');
            $row[1] = (string) ($m['name_unternehmen'] ?? '');
            $row[3] = (string) ($m['name_person'] ?? '');
            $row[4] = (string) ($m['vorname'] ?? '');
            $row[6] = (string) ($m['adressattyp'] ?? '2');
            $row[7] = (string) ($m['kurzbezeichnung'] ?? '');
            $row[8] = (string) ($m['eu_land'] ?? '');
            $row[9] = (string) ($m['ustid'] ?? '');
            $row[14] = 'STR';
            $row[15] = (string) ($m['strasse'] ?? '');
            $row[17] = (string) ($m['plz'] ?? '');
            $row[18] = (string) ($m['ort'] ?? '');
            $row[19] = (string) ($m['land'] ?? 'DE');
            $row[28] = (string) ($m['telefon'] ?? '');
            $row[30] = (string) ($m['email'] ?? '');
            $lines[] = self::csvLine($row);
        }
        self::writeEncodedFile($path, implode("\r\n", $lines) . "\r\n", $settings);
    }

    private static function buildExtfHeader(
        array $export,
        array $settings,
        int $category,
        string $formatName,
        int $formatVersion,
        string $label
    ): string {
        $now = date('YmdHis') . '000';
        $wj = preg_replace('/\D+/', '', (string) ($settings['wj_beginn'] ?? (date('Y') . '0101'))) ?? (date('Y') . '0101');
        if (strlen($wj) === 8) {
            // ok
        } else {
            $wj = date('Y') . '0101';
        }
        $from = str_replace('-', '', (string) $export['date_from']);
        $to = str_replace('-', '', (string) $export['date_to']);
        $fields = [
            'EXTF',
            '700',
            (string) $category,
            $formatName,
            (string) $formatVersion,
            $now,
            '',
            'RE',
            '',
            '',
            (string) ($settings['beraternummer'] ?? ''),
            (string) ($settings['mandantennummer'] ?? ''),
            $wj,
            (string) ((int) ($settings['sachkontenlaenge'] ?? 4)),
            $from,
            $to,
            self::sanitizeField($label, 30),
            self::sanitizeField((string) ($settings['diktatzeichen'] ?? 'LTX'), 2),
            '1',
            '0',
            (string) ((int) ($settings['festschreibung'] ?? 0)),
            (string) ($settings['waehrung'] ?? 'EUR'),
        ];
        return self::csvLine($fields);
    }

    /** @param list<string|int|float|null> $fields */
    private static function csvLine(array $fields): string
    {
        $out = [];
        foreach ($fields as $f) {
            $s = str_replace(["\r", "\n", "\t"], ' ', (string) ($f ?? ''));
            $isNumeric = $s !== '' && preg_match('/^-?\d+(,\d+)?$/', $s);
            if (!$isNumeric && $s !== '') {
                $s = '"' . str_replace('"', '""', $s) . '"';
            }
            $out[] = $s;
        }
        return implode(';', $out);
    }

    /** @param array<string,string> $settings */
    private static function writeEncodedFile(string $path, string $content, array $settings): void
    {
        $enc = ($settings['encoding'] ?? 'cp1252') === 'utf8' ? 'UTF-8' : 'Windows-1252';
        if ($enc === 'UTF-8') {
            file_put_contents($path, "\xEF\xBB\xBF" . $content);
            return;
        }
        $converted = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $content);
        file_put_contents($path, $converted !== false ? $converted : $content);
    }

    /** @param list<array<string,mixed>> $bookings */
    private static function addBelegPdfsToZip(ZipArchive $zip, array $bookings, string $kind): void
    {
        $snapFile = dirname(__DIR__, 2) . '/modules/documents/pdf_snapshot_store.php';
        $pdfExport = dirname(__DIR__, 2) . '/modules/documents/pdf_export.php';
        if (is_file($snapFile)) {
            require_once $snapFile;
        }

        $added = 0;
        foreach ($bookings as $b) {
            $ref = preg_replace('/[^A-Za-z0-9_\-]/', '_', (string) ($b['belegfeld1'] ?? $b['source_id'])) ?? (string) $b['source_id'];
            $pdfBinary = null;

            $docKind = (string) ($b['source_type'] ?? $kind);
            if ($docKind === 'invoice' && function_exists('getDocumentPdfSnapshot')) {
                $snap = getDocumentPdfSnapshot('invoice', (int) $b['source_id']);
                if (!empty($snap['pdf_blob'])) {
                    $pdfBinary = (string) $snap['pdf_blob'];
                }
            }

            if ($pdfBinary === null && $docKind === 'invoice' && is_file($pdfExport)) {
                try {
                    require_once $pdfExport;
                    if (function_exists('generateDocumentPdfBinary')) {
                        $pdfBinary = generateDocumentPdfBinary('invoice', (int) $b['source_id']);
                    }
                } catch (Throwable $e) {
                    // PDF optional – Export trotzdem gültig
                    $pdfBinary = null;
                }
            }

            if ($docKind === 'expense') {
                $rp = (string) ($b['receipt_path'] ?? '');
                if ($rp !== '') {
                    $abs = $rp;
                    if (!is_file($abs)) {
                        $abs = dirname(__DIR__, 2) . '/' . ltrim(str_replace('\\', '/', $rp), '/');
                    }
                    if (!is_file($abs)) {
                        $abs = dirname(__DIR__, 2) . '/uploads/' . ltrim(str_replace('\\', '/', $rp), '/');
                    }
                    if (is_file($abs)) {
                        $zip->addFile($abs, 'Belege/' . $ref . '_' . basename($abs));
                        $added++;
                        continue;
                    }
                }
            }

            if ($pdfBinary !== null && $pdfBinary !== '') {
                $zip->addFromString('Belege/' . $ref . '.pdf', $pdfBinary);
                $added++;
            }
        }
        if ($added > 0) {
            $zip->addFromString(
                'Belege/README.txt',
                "Belegbilder zum DATEV-Buchungsstapel\r\nAnzahl: {$added}\r\nDateiname entspricht Belegfeld 1 (Rechnungs-/Ausgabennummer).\r\n"
            );
        }
    }

    private static function formatAmount(float $amount): string
    {
        return number_format(abs($amount), 2, ',', '');
    }

    private static function formatBelegdatum(string $iso): string
    {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $iso, $m)) {
            return '';
        }
        // DATEV Belegdatum klassisch TTMM
        return $m[3] . $m[2];
    }

    private static function sanitizeField(string $value, int $max): string
    {
        $value = str_replace(["\r", "\n", "\t", ';', '"'], [' ', ' ', ' ', ',', ''], $value);
        $value = trim($value);
        if (function_exists('mb_substr')) {
            return mb_substr($value, 0, $max);
        }
        return substr($value, 0, $max);
    }

    private static function countryCode(string $country): string
    {
        $c = trim($country);
        if (strlen($c) === 2) {
            return strtoupper($c);
        }
        $map = [
            'deutschland' => 'DE',
            'germany' => 'DE',
            'österreich' => 'AT',
            'austria' => 'AT',
            'schweiz' => 'CH',
            'switzerland' => 'CH',
        ];
        return $map[mb_strtolower($c)] ?? (strlen($c) >= 2 ? strtoupper(substr($c, 0, 2)) : 'AT');
    }

    private static function bmdTaxCode(float $tax, array $settings): string
    {
        $t = round($tax, 2);
        if ($t >= 19.5 && $t <= 20.5) {
            return trim((string) ($settings['tax_code_20'] ?? '20'));
        }
        if ($t >= 18.5 && $t <= 19.5) {
            return trim((string) ($settings['tax_code_19'] ?? '19'));
        }
        if ($t >= 12.5 && $t <= 13.5) {
            return trim((string) ($settings['tax_code_13'] ?? '13'));
        }
        if ($t >= 9.5 && $t <= 10.5) {
            return trim((string) ($settings['tax_code_10'] ?? '10'));
        }
        if ($t >= 6.5 && $t <= 7.5) {
            return trim((string) ($settings['tax_code_7'] ?? '7'));
        }
        if ($t <= 0.01) {
            return trim((string) ($settings['tax_code_0'] ?? '0'));
        }
        return trim((string) ($settings['tax_code_20'] ?? '20'));
    }

    private static function formatBmdDate(string $iso): string
    {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $iso, $m)) {
            return '';
        }
        return $m[3] . '.' . $m[2] . '.' . $m[1];
    }

    /** @param list<array<string,mixed>> $bookings */
    private static function writeBmdBookings(string $path, array $export, array $settings, array $bookings): void
    {
        $headers = [
            'Satzart',
            'Belegdatum',
            'Buchungsdatum',
            'Belegnummer',
            'Konto',
            'Gegenkonto',
            'Betrag',
            'SollHaben',
            'Steuersatz',
            'Steuercode',
            'Buchungstext',
            'Kostenstelle',
            'Kostentraeger',
            'OPNummer',
            'Faelligkeit',
            'Waehrung',
            'UID',
            'Land',
            'Belegart',
            'Herkunft',
            'Firmennummer',
            'Mandant',
        ];
        $firma = self::sanitizeField((string) ($settings['bmd_firmennummer'] ?? ''), 20);
        $mandant = self::sanitizeField((string) ($settings['bmd_mandant'] ?? ''), 20);
        $waehrung = (string) ($settings['waehrung'] ?? 'EUR');
        $lines = [self::csvLine($headers)];
        foreach ($bookings as $b) {
            $date = (string) ($b['belegdatum_bmd'] ?? self::formatBmdDate((string) ($b['beleg_date_iso'] ?? '')));
            $lines[] = self::csvLine([
                '0',
                $date,
                $date,
                (string) ($b['belegfeld1'] ?? ''),
                (string) ($b['konto'] ?? ''),
                (string) ($b['gegenkonto'] ?? ''),
                (string) ($b['umsatz'] ?? ''),
                (string) ($b['sh'] ?? 'S'),
                self::formatAmount((float) ($b['tax_rate'] ?? 0)),
                (string) ($b['steuercode'] ?? self::bmdTaxCode((float) ($b['tax_rate'] ?? 0), $settings)),
                (string) ($b['buchungstext'] ?? ''),
                '',
                '',
                (string) ($b['belegfeld1'] ?? ''),
                (string) ($b['faelligkeit_bmd'] ?? ''),
                $waehrung,
                (string) ($b['partner_uid'] ?? ''),
                (string) ($b['partner_land'] ?? 'AT'),
                (string) ($b['belegart'] ?? 'AR'),
                'MasterDesk',
                $firma,
                $mandant,
            ]);
        }
        self::writeEncodedFile($path, implode("\r\n", $lines) . "\r\n", $settings);
    }

    /**
     * @param list<array<string,mixed>> $bookings
     */
    private static function writeBmdUploadList(string $path, array $export, array $settings, array $bookings): void
    {
        $headers = [
            'Lfd',
            'Typ',
            'Belegnummer',
            'Belegdatum',
            'Partner',
            'Betrag',
            'USt',
            'Konto',
            'Gegenkonto',
            'Steuercode',
            'Belegart',
            'Export',
        ];
        $lines = [self::csvLine($headers)];
        $i = 0;
        foreach ($bookings as $b) {
            $i++;
            $typ = (($b['source_type'] ?? '') === 'expense') ? 'ER' : 'AR';
            $lines[] = self::csvLine([
                (string) $i,
                $typ,
                (string) ($b['belegfeld1'] ?? ''),
                (string) ($b['belegdatum_bmd'] ?? self::formatBmdDate((string) ($b['beleg_date_iso'] ?? ''))),
                (string) ($b['partner_name'] ?? $b['buchungstext'] ?? ''),
                (string) ($b['umsatz'] ?? ''),
                self::formatAmount((float) ($b['tax_rate'] ?? 0)),
                (string) ($b['konto'] ?? ''),
                (string) ($b['gegenkonto'] ?? ''),
                (string) ($b['steuercode'] ?? ''),
                (string) ($b['belegart'] ?? $typ),
                (string) ($export['number'] ?? ''),
            ]);
        }
        self::writeEncodedFile($path, implode("\r\n", $lines) . "\r\n", $settings);
    }

    /**
     * @param list<array<string,mixed>> $rows
     * @param array<string, mixed> $filters
     */
    public static function writeUploadQueueCsv(string $path, array $rows, array $filters): void
    {
        $headers = [
            'Lfd',
            'Status',
            'Typ',
            'Belegnummer',
            'Belegdatum',
            'Partner',
            'Betrag',
            'USt',
            'Konto',
            'Gegenkonto',
            'Belegstatus',
            'Letzter Export',
        ];
        $lines = [self::csvLine($headers)];
        $i = 0;
        foreach ($rows as $r) {
            $i++;
            $lines[] = self::csvLine([
                (string) $i,
                !empty($r['uploaded']) ? 'übertragen' : 'offen',
                (($r['source_type'] ?? '') === 'expense') ? 'ER' : 'AR',
                (string) ($r['ref_number'] ?? ''),
                self::formatBmdDate((string) ($r['beleg_date'] ?? '')),
                (string) ($r['partner'] ?? ''),
                self::formatAmount((float) ($r['amount'] ?? 0)),
                self::formatAmount((float) ($r['tax_rate'] ?? 0)),
                (string) ($r['konto'] ?? ''),
                (string) ($r['gegenkonto'] ?? ''),
                (string) ($r['doc_status'] ?? ''),
                (string) ($r['export_number'] ?? ''),
            ]);
        }
        $settings = self::getSettings();
        self::writeEncodedFile($path, implode("\r\n", $lines) . "\r\n", $settings);
    }

    /**
     * @param list<array<string,mixed>> $master
     */
    private static function writeBmdMaster(string $path, array $settings, array $master, string $kontoTyp): void
    {
        $headers = [
            'Konto',
            'Kontotyp',
            'Name',
            'Name2',
            'Strasse',
            'PLZ',
            'Ort',
            'Land',
            'UID',
            'Telefon',
            'Email',
            'Kurzbezeichnung',
        ];
        $lines = [self::csvLine($headers)];
        foreach ($master as $m) {
            $company = trim((string) ($m['name_unternehmen'] ?? ''));
            $person = trim((string) ($m['name_person'] ?? ''));
            $first = trim((string) ($m['vorname'] ?? ''));
            $name = $company !== '' ? $company : trim($first . ' ' . $person);
            $name2 = $company !== '' ? trim($first . ' ' . $person) : '';
            $lines[] = self::csvLine([
                (string) ($m['konto'] ?? ''),
                $kontoTyp,
                self::sanitizeField($name, 80),
                self::sanitizeField($name2, 80),
                (string) ($m['strasse'] ?? ''),
                (string) ($m['plz'] ?? ''),
                (string) ($m['ort'] ?? ''),
                (string) ($m['land'] ?? 'AT'),
                (string) ($m['ustid'] ?? ''),
                (string) ($m['telefon'] ?? ''),
                (string) ($m['email'] ?? ''),
                (string) ($m['kurzbezeichnung'] ?? ''),
            ]);
        }
        self::writeEncodedFile($path, implode("\r\n", $lines) . "\r\n", $settings);
    }

    private static function writeBmdImportGuide(string $path, array $export, array $settings, ?string $mainFile): void
    {
        $from = (string) ($export['date_from'] ?? '');
        $to = (string) ($export['date_to'] ?? '');
        $number = (string) ($export['number'] ?? '');
        $firma = trim((string) ($settings['bmd_firmennummer'] ?? '')) ?: '(nicht hinterlegt)';
        $mandant = trim((string) ($settings['bmd_mandant'] ?? '')) ?: '(nicht hinterlegt)';
        $rahmen = (string) ($settings['kontenrahmen'] ?? 'EKR');
        $file = $mainFile ?? 'BMD_Buchungen_….csv';
        $text = <<<TXT
MasterDesk → BMD NTCS
=====================
Export: {$number}
Zeitraum: {$from} – {$to}
Firmennummer: {$firma}
Mandant: {$mandant}
Kontenrahmen: {$rahmen}

So übertragen Sie die Daten nach BMD
------------------------------------
1. ZIP entpacken (falls vorhanden).
2. In BMD NTCS den richtigen Mandanten öffnen.
3. Buchhaltung → Schnittstellen / Import → Fremddatenimport
   (je nach Version auch: FibU → Import → Buchungen).
4. Datei „{$file}“ wählen.
5. Zeichensatz: Windows-1252   Trennzeichen: Semikolon (;)
   Dezimaltrennzeichen: Komma   Datum: TT.MM.JJJJ
6. Feldzuordnung prüfen und als Vorlage „MasterDesk“ speichern.
7. Optional Personenkonten-CSV zuerst importieren (Debitoren/Kreditoren),
   danach die Buchungsdatei.
8. BMD_UPLOADLISTE_….csv ist die Belegliste zum Abhaken (nicht in BMD importieren).

Buchungsfelder
--------------
Satzart (0) · Belegdatum · Buchungsdatum · Belegnummer · Konto · Gegenkonto
Betrag · SollHaben (S/H) · Steuersatz · Steuercode · Buchungstext
OPNummer (= Belegnummer) · Fälligkeit · Währung · UID · Land
Belegart (AR = Ausgangsrechnung, ER = Eingangsrechnung)

Personenkonten
--------------
Konto · Kontotyp (D = Debitor, K = Kreditor) · Name · Strasse · PLZ · Ort
Land · UID · Telefon · Email

Hinweise
--------
- Sach- und Personenkonten müssen im BMD-Mandanten existieren.
- Steuercodes mit Ihrer BMD-Steuertabelle abstimmen (Standard: 20 / 10 / 13 / 0).
- Das ist kein offizielles BMD-Zertifikat, sondern der übliche ASCII-Fremddatenimport.
- In MasterDesk gelten die Belege danach als exportiert (erneuter Lauf nur mit Override).

TXT;
        file_put_contents($path, str_replace("\n", "\r\n", $text));
    }
}
