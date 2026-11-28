<?php
/**
 * SharePoint-Listenexport (CSV/XLSX) → Kunden und Projekte.
 */
declare(strict_types=1);

require_once __DIR__ . '/../customers/customer.class.php';
require_once __DIR__ . '/../projects/project.class.php';
require_once __DIR__ . '/../settings/settings.class.php';

class SharePointImport
{
    public const TYPE_CUSTOMERS = 'customers';
    public const TYPE_PROJECTS = 'projects';

    /** @return array<string,string> */
    public static function customerFields(): array
    {
        return [
            'customer_number' => 'Kundennummer',
            'company_name' => 'Firma / Anzeigename',
            'first_name' => 'Vorname',
            'last_name' => 'Nachname',
            'street' => 'Straße',
            'zip_code' => 'PLZ',
            'city' => 'Ort',
            'country' => 'Land',
            'email' => 'E-Mail',
            'phone' => 'Telefon',
            'mobile' => 'Mobil',
            'vat_id' => 'UID',
            'tax_number' => 'Steuernummer',
            'status' => 'Status',
            'notes' => 'Notiz',
            'contact_first_name' => 'Ansprechpartner Vorname',
            'contact_last_name' => 'Ansprechpartner Nachname',
            'contact_email' => 'Ansprechpartner E-Mail',
            'contact_phone' => 'Ansprechpartner Telefon',
            'contact_mobile' => 'Ansprechpartner Mobil',
            'contact_role' => 'Ansprechpartner Funktion',
        ];
    }

    /** @return array<string,string> */
    public static function projectFields(): array
    {
        return [
            'project_number' => 'Projektnummer',
            'name' => 'Projektname',
            'customer_number' => 'Kundennummer',
            'customer_name' => 'Kundenname / Firma',
            'status' => 'Status',
            'start_date' => 'Startdatum',
            'end_date' => 'Enddatum',
            'description' => 'Beschreibung',
            'budget' => 'Budget',
            'site_street' => 'Einsatzort Straße',
            'site_zip_code' => 'Einsatzort PLZ',
            'site_city' => 'Einsatzort Ort',
        ];
    }

    /**
     * @return array{ok:bool,message:string,headers?:list<string>,rows?:list<list<string>>,tmp?:string,type?:string}
     */
    public static function loadUpload(array $file, string $type): array
    {
        if (!in_array($type, [self::TYPE_CUSTOMERS, self::TYPE_PROJECTS], true)) {
            return ['ok' => false, 'message' => 'Ungültiger Importtyp.'];
        }
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            return ['ok' => false, 'message' => 'Datei-Upload fehlgeschlagen.'];
        }
        $tmp = (string) ($file['tmp_name'] ?? '');
        $name = strtolower((string) ($file['name'] ?? ''));
        if ($tmp === '' || !is_uploaded_file($tmp)) {
            return ['ok' => false, 'message' => 'Keine gültige Uploaddatei.'];
        }
        $dir = dirname(__DIR__, 2) . '/uploads/tmp';
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            return ['ok' => false, 'message' => 'Temporärer Ordner fehlt.'];
        }
        $ext = pathinfo($name, PATHINFO_EXTENSION);
        if (!in_array($ext, ['csv', 'txt', 'xlsx'], true)) {
            return ['ok' => false, 'message' => 'Bitte CSV oder XLSX (Excel/SharePoint-Export) hochladen.'];
        }
        $stored = $dir . '/sp_import_' . bin2hex(random_bytes(8)) . '.' . $ext;
        if (!move_uploaded_file($tmp, $stored)) {
            return ['ok' => false, 'message' => 'Datei konnte nicht gespeichert werden.'];
        }
        try {
            $parsed = $ext === 'xlsx' ? self::parseXlsx($stored) : self::parseCsv($stored);
        } catch (Throwable $e) {
            @unlink($stored);
            return ['ok' => false, 'message' => 'Datei konnte nicht gelesen werden.'];
        }
        if ($parsed['headers'] === [] || $parsed['rows'] === []) {
            @unlink($stored);
            return ['ok' => false, 'message' => 'Keine Datenzeilen gefunden. SharePoint: Liste als CSV oder Excel exportieren.'];
        }
        return [
            'ok' => true,
            'message' => count($parsed['rows']) . ' Zeilen gelesen.',
            'headers' => $parsed['headers'],
            'rows' => $parsed['rows'],
            'tmp' => $stored,
            'type' => $type,
        ];
    }

    /**
     * @param list<string> $headers
     * @return array<string,int|string>
     */
    public static function suggestMapping(array $headers, string $type): array
    {
        $fields = $type === self::TYPE_PROJECTS ? self::projectFields() : self::customerFields();
        $aliases = [
            'customer_number' => ['kundennummer', 'kdnr', 'kd-nr', 'customer number', 'customernumber', 'konto', 'id'],
            'company_name' => ['firma', 'firmenname', 'company', 'name', 'titel', 'anzeigename', 'kundenname'],
            'first_name' => ['vorname', 'firstname', 'first name'],
            'last_name' => ['nachname', 'lastname', 'last name', 'familienname'],
            'street' => ['strasse', 'straße', 'strasse1', 'address', 'adresse', 'anschrift'],
            'zip_code' => ['plz', 'postleitzahl', 'zip', 'postal'],
            'city' => ['ort', 'stadt', 'city', 'gemeinde'],
            'country' => ['land', 'country', 'staat'],
            'email' => ['email', 'e-mail', 'mail'],
            'phone' => ['telefon', 'tel', 'phone', 'telefonnummer'],
            'mobile' => ['mobil', 'handy', 'mobile', 'cellphone'],
            'vat_id' => ['uid', 'ustid', 'ust-id', 'vat', 'mwst'],
            'tax_number' => ['steuernummer', 'stnr', 'tax'],
            'status' => ['status', 'zustand'],
            'notes' => ['notiz', 'notes', 'bemerkung', 'kommentar'],
            'contact_first_name' => ['ansprechpartner vorname', 'kontakt vorname', 'contact first'],
            'contact_last_name' => ['ansprechpartner nachname', 'kontakt nachname', 'contact last', 'ansprechpartner'],
            'contact_email' => ['ansprechpartner email', 'kontakt email', 'contact email'],
            'contact_phone' => ['ansprechpartner telefon', 'kontakt telefon', 'contact phone'],
            'contact_mobile' => ['ansprechpartner mobil', 'kontakt mobil'],
            'contact_role' => ['funktion', 'position', 'rolle', 'abt'],
            'project_number' => ['projektnummer', 'projektnr', 'project number', 'vorgangsnummer'],
            'name' => ['projektname', 'projekt', 'title', 'bezeichnung', 'name'],
            'customer_name' => ['kunde', 'kundenname', 'auftraggeber', 'firma'],
            'start_date' => ['start', 'beginn', 'startdatum', 'von'],
            'end_date' => ['ende', 'enddatum', 'bis', 'fertig'],
            'description' => ['beschreibung', 'description', 'details'],
            'budget' => ['budget', 'kosten', 'betrag'],
            'site_street' => ['einsatzort strasse', 'baustelle strasse', 'projektadresse'],
            'site_zip_code' => ['einsatzort plz', 'baustelle plz'],
            'site_city' => ['einsatzort ort', 'baustelle ort', 'einsatzort'],
        ];
        $normalized = [];
        foreach ($headers as $i => $h) {
            $normalized[$i] = self::normHeader((string) $h);
        }
        $map = [];
        foreach ($fields as $field => $_label) {
            $map[$field] = '';
            $want = $aliases[$field] ?? [self::normHeader($field)];
            foreach ($normalized as $i => $nh) {
                foreach ($want as $alias) {
                    if ($nh === $alias || ($alias !== '' && strpos($nh, $alias) !== false)) {
                        $map[$field] = (string) $i;
                        break 2;
                    }
                }
            }
        }
        return $map;
    }

    /**
     * @param list<string> $headers
     * @param list<list<string>> $rows
     * @param array<string,string> $map
     * @return array{preview:list<array<string,mixed>>,errors:list<string>,duplicates:int}
     */
    public static function preview(string $type, array $headers, array $rows, array $map): array
    {
        $preview = [];
        $errors = [];
        $dupes = 0;
        $limit = min(25, count($rows));
        for ($i = 0; $i < $limit; $i++) {
            $mapped = self::mapRow($headers, $rows[$i], $map);
            $check = $type === self::TYPE_PROJECTS
                ? self::checkProjectRow($mapped, $i + 2, true)
                : self::checkCustomerRow($mapped, $i + 2, true);
            if (!empty($check['duplicate'])) {
                $dupes++;
            }
            if (!empty($check['error'])) {
                $errors[] = $check['error'];
            }
            $preview[] = [
                'line' => $i + 2,
                'data' => $mapped,
                'duplicate' => !empty($check['duplicate']),
                'error' => $check['error'] ?? '',
            ];
        }
        return ['preview' => $preview, 'errors' => $errors, 'duplicates' => $dupes];
    }

    /**
     * @param list<string> $headers
     * @param list<list<string>> $rows
     * @param array<string,string> $map
     * @return array{ok:bool,message:string,created:int,updated:int,skipped:int,errors:list<string>}
     */
    public static function execute(string $type, array $headers, array $rows, array $map, string $onDuplicate): array
    {
        $created = 0;
        $updated = 0;
        $skipped = 0;
        $errors = [];
        $onDuplicate = in_array($onDuplicate, ['skip', 'update', 'create'], true) ? $onDuplicate : 'skip';

        foreach ($rows as $idx => $row) {
            $line = $idx + 2;
            $mapped = self::mapRow($headers, $row, $map);
            try {
                if ($type === self::TYPE_PROJECTS) {
                    $res = self::importProject($mapped, $line, $onDuplicate);
                } else {
                    $res = self::importCustomer($mapped, $line, $onDuplicate);
                }
                if ($res === 'created') {
                    $created++;
                } elseif ($res === 'updated') {
                    $updated++;
                } else {
                    $skipped++;
                }
            } catch (Throwable $e) {
                $errors[] = 'Zeile ' . $line . ': Importfehler.';
            }
        }
        if (class_exists('AuditLog')) {
            AuditLog::record(AuditLog::CREATE, $type === self::TYPE_PROJECTS ? 'project' : 'customer', null, [
                'import' => 'sharepoint',
                'created' => $created,
                'updated' => $updated,
                'skipped' => $skipped,
            ], ['module' => 'import']);
        }
        return [
            'ok' => $errors === [] || ($created + $updated) > 0,
            'message' => "Import fertig: {$created} neu, {$updated} aktualisiert, {$skipped} übersprungen"
                . ($errors ? ', ' . count($errors) . ' Fehlerzeilen.' : '.'),
            'created' => $created,
            'updated' => $updated,
            'skipped' => $skipped,
            'errors' => array_slice($errors, 0, 50),
        ];
    }

    /**
     * @param list<string> $headers
     * @param list<string> $row
     * @param array<string,string> $map
     * @return array<string,string>
     */
    private static function mapRow(array $headers, array $row, array $map): array
    {
        $out = [];
        foreach ($map as $field => $idx) {
            if ($idx === '' || $idx === null) {
                $out[$field] = '';
                continue;
            }
            $i = (int) $idx;
            $out[$field] = trim((string) ($row[$i] ?? ''));
        }
        unset($headers);
        return $out;
    }

    /**
     * @param array<string,string> $data
     * @return array{duplicate?:bool,error?:string}
     */
    private static function checkCustomerRow(array $data, int $line, bool $preview): array
    {
        if (trim($data['company_name'] ?? '') === '' && trim($data['last_name'] ?? '') === '' && trim($data['first_name'] ?? '') === '') {
            return ['error' => 'Zeile ' . $line . ': Firma oder Name fehlt.'];
        }
        $existing = self::findCustomer($data);
        if ($existing) {
            return ['duplicate' => true, 'error' => $preview ? 'Zeile ' . $line . ': mögliches Duplikat (Nr. ' . ($existing['customer_number'] ?? $existing['id']) . ').' : ''];
        }
        return [];
    }

    /**
     * @param array<string,string> $data
     * @return array{duplicate?:bool,error?:string}
     */
    private static function checkProjectRow(array $data, int $line, bool $preview): array
    {
        if (trim($data['name'] ?? '') === '' && trim($data['project_number'] ?? '') === '') {
            return ['error' => 'Zeile ' . $line . ': Projektname oder Nummer fehlt.'];
        }
        $customer = self::findCustomer([
            'customer_number' => $data['customer_number'] ?? '',
            'company_name' => $data['customer_name'] ?? '',
        ]);
        if (!$customer) {
            return ['error' => 'Zeile ' . $line . ': Kunde nicht gefunden (Nummer/Name).'];
        }
        $existing = self::findProject($data, (int) $customer['id']);
        if ($existing) {
            return ['duplicate' => true, 'error' => $preview ? 'Zeile ' . $line . ': mögliches Duplikat (' . ($existing['project_number'] ?? $existing['id']) . ').' : ''];
        }
        return [];
    }

    /**
     * @param array<string,string> $data
     */
    private static function importCustomer(array $data, int $line, string $onDuplicate): string
    {
        $check = self::checkCustomerRow($data, $line, false);
        if (!empty($check['error']) && empty($check['duplicate'])) {
            throw new RuntimeException($check['error']);
        }
        $existing = self::findCustomer($data);
        if ($existing && $onDuplicate === 'skip') {
            return 'skipped';
        }
        $payload = [
            'customer_number' => $data['customer_number'] ?? '',
            'company_name' => $data['company_name'] ?? '',
            'first_name' => $data['first_name'] ?? '',
            'last_name' => $data['last_name'] ?? '',
            'street' => $data['street'] ?? '',
            'zip_code' => $data['zip_code'] ?? '',
            'city' => $data['city'] ?? '',
            'country' => $data['country'] ?? '',
            'email' => $data['email'] ?? '',
            'phone' => $data['phone'] ?? '',
            'mobile' => $data['mobile'] ?? '',
            'vat_id' => $data['vat_id'] ?? '',
            'tax_number' => $data['tax_number'] ?? '',
            'notes' => $data['notes'] ?? '',
            'status' => self::mapCustomerStatus($data['status'] ?? ''),
            'contact_first_name' => $data['contact_first_name'] ?? '',
            'contact_last_name' => $data['contact_last_name'] ?? '',
            'contact_email' => $data['contact_email'] ?? '',
            'contact_phone' => $data['contact_phone'] ?? '',
            'contact_mobile' => $data['contact_mobile'] ?? '',
            'contact_role' => $data['contact_role'] ?? '',
        ];
        if ($existing && $onDuplicate === 'update') {
            Customer::update((int) $existing['id'], $payload);
            return 'updated';
        }
        if ($existing && $onDuplicate === 'create') {
            $payload['customer_number'] = '';
        }
        Customer::create($payload);
        return 'created';
    }

    /**
     * @param array<string,string> $data
     */
    private static function importProject(array $data, int $line, string $onDuplicate): string
    {
        $check = self::checkProjectRow($data, $line, false);
        if (!empty($check['error']) && empty($check['duplicate'])) {
            throw new RuntimeException($check['error']);
        }
        $customer = self::findCustomer([
            'customer_number' => $data['customer_number'] ?? '',
            'company_name' => $data['customer_name'] ?? '',
        ]);
        if (!$customer) {
            throw new RuntimeException('Zeile ' . $line . ': Kunde fehlt.');
        }
        $cid = (int) $customer['id'];
        $existing = self::findProject($data, $cid);
        if ($existing && $onDuplicate === 'skip') {
            return 'skipped';
        }
        $status = self::mapProjectStatus($data['status'] ?? '');
        $payload = [
            'name' => $data['name'] !== '' ? $data['name'] : ($data['project_number'] ?: 'Projekt'),
            'customer_id' => $cid,
            'description' => $data['description'] ?? null,
            'status' => $status,
            'start_date' => self::parseDate($data['start_date'] ?? '') ?: null,
            'end_date' => self::parseDate($data['end_date'] ?? '') ?: null,
            'budget' => $data['budget'] !== '' ? str_replace(',', '.', $data['budget']) : null,
            'site_street' => $data['site_street'] ?? null,
            'site_zip_code' => $data['site_zip_code'] ?? null,
            'site_city' => $data['site_city'] ?? null,
        ];
        $db = db();
        foreach (['site_street', 'site_zip_code', 'site_city'] as $col) {
            if (!$db->columnExists('projects', $col)) {
                unset($payload[$col]);
            }
        }
        if ($existing && $onDuplicate === 'update') {
            $db->update('projects', $payload, 'id = ?', [(int) $existing['id']]);
            return 'updated';
        }
        $payload['project_number'] = trim($data['project_number'] ?? '') !== '' && !($existing && $onDuplicate === 'create')
            ? trim($data['project_number'])
            : Project::generateProjectNumber();
        $db->insert('projects', $payload);
        return 'created';
    }

    /**
     * @param array<string,string> $data
     * @return array<string,mixed>|null
     */
    private static function findCustomer(array $data): ?array
    {
        $num = trim((string) ($data['customer_number'] ?? ''));
        if ($num !== '') {
            $row = db()->fetchOne('SELECT * FROM customers WHERE customer_number = ? LIMIT 1', [$num]);
            if ($row) {
                return $row;
            }
        }
        $name = trim((string) ($data['company_name'] ?? ''));
        $zip = trim((string) ($data['zip_code'] ?? ''));
        if ($name !== '') {
            if ($zip !== '') {
                $row = db()->fetchOne(
                    'SELECT * FROM customers WHERE company_name = ? AND zip_code = ? LIMIT 1',
                    [$name, $zip]
                );
            } else {
                $row = db()->fetchOne('SELECT * FROM customers WHERE company_name = ? LIMIT 1', [$name]);
            }
            if ($row) {
                return $row;
            }
        }
        $fn = trim((string) ($data['first_name'] ?? ''));
        $ln = trim((string) ($data['last_name'] ?? ''));
        if ($fn !== '' && $ln !== '') {
            $row = db()->fetchOne(
                'SELECT * FROM customers WHERE first_name = ? AND last_name = ? LIMIT 1',
                [$fn, $ln]
            );
            if ($row) {
                return $row;
            }
        }
        return null;
    }

    /**
     * @param array<string,string> $data
     * @return array<string,mixed>|null
     */
    private static function findProject(array $data, int $customerId): ?array
    {
        $num = trim((string) ($data['project_number'] ?? ''));
        if ($num !== '') {
            $row = db()->fetchOne('SELECT * FROM projects WHERE project_number = ? LIMIT 1', [$num]);
            if ($row) {
                return $row;
            }
        }
        $name = trim((string) ($data['name'] ?? ''));
        if ($name !== '') {
            $row = db()->fetchOne(
                'SELECT * FROM projects WHERE customer_id = ? AND name = ? LIMIT 1',
                [$customerId, $name]
            );
            if ($row) {
                return $row;
            }
        }
        return null;
    }

    private static function mapCustomerStatus(string $raw): string
    {
        $n = self::normHeader($raw);
        if (in_array($n, ['inaktiv', 'inactive', 'gesperrt'], true)) {
            return 'inactive';
        }
        if (in_array($n, ['interessent', 'prospect', 'lead'], true)) {
            return 'prospect';
        }
        return 'active';
    }

    private static function mapProjectStatus(string $raw): string
    {
        $n = self::normHeader($raw);
        $map = [
            'planung' => 'planning',
            'planning' => 'planning',
            'aktiv' => 'active',
            'active' => 'active',
            'pausiert' => 'on_hold',
            'on hold' => 'on_hold',
            'on_hold' => 'on_hold',
            'abgeschlossen' => 'completed',
            'completed' => 'completed',
            'abgebrochen' => 'cancelled',
            'cancelled' => 'cancelled',
        ];
        return $map[$n] ?? 'planning';
    }

    private static function parseDate(string $raw): string
    {
        $raw = trim($raw);
        if ($raw === '') {
            return '';
        }
        if (preg_match('/^(\d{1,2})\.(\d{1,2})\.(\d{2,4})$/', $raw, $m)) {
            $y = (int) $m[3];
            if ($y < 100) {
                $y += 2000;
            }
            return sprintf('%04d-%02d-%02d', $y, (int) $m[2], (int) $m[1]);
        }
        $ts = strtotime($raw);
        return $ts ? date('Y-m-d', $ts) : '';
    }

    /**
     * @return array{headers:list<string>,rows:list<list<string>>}
     */
    public static function parseCsv(string $path): array
    {
        $raw = file_get_contents($path);
        if ($raw === false) {
            return ['headers' => [], 'rows' => []];
        }
        if (strncmp($raw, "\xEF\xBB\xBF", 3) === 0) {
            $raw = substr($raw, 3);
        }
        if (!mb_check_encoding($raw, 'UTF-8')) {
            $raw = mb_convert_encoding($raw, 'UTF-8', 'Windows-1252');
        }
        $firstLine = strtok($raw, "\n");
        $delim = (substr_count((string) $firstLine, ';') > substr_count((string) $firstLine, ',')) ? ';' : ',';
        $tmp = fopen('php://temp', 'r+');
        fwrite($tmp, $raw);
        rewind($tmp);
        $headers = [];
        $rows = [];
        $i = 0;
        while (($cols = fgetcsv($tmp, 0, $delim)) !== false) {
            if ($cols === [null] || $cols === false) {
                continue;
            }
            $cols = array_map(static function ($c) {
                return trim((string) $c);
            }, $cols);
            if ($i === 0) {
                $headers = $cols;
            } else {
                if (implode('', $cols) === '') {
                    $i++;
                    continue;
                }
                $rows[] = $cols;
            }
            $i++;
        }
        fclose($tmp);
        return ['headers' => $headers, 'rows' => $rows];
    }

    /**
     * @return array{headers:list<string>,rows:list<list<string>>}
     */
    public static function parseXlsx(string $path): array
    {
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            return ['headers' => [], 'rows' => []];
        }
        $shared = [];
        $ss = $zip->getFromName('xl/sharedStrings.xml');
        if (is_string($ss) && $ss !== '') {
            $sx = @simplexml_load_string($ss);
            if ($sx) {
                foreach ($sx->si as $si) {
                    $text = '';
                    if (isset($si->t)) {
                        $text = (string) $si->t;
                    } else {
                        foreach ($si->r as $r) {
                            $text .= (string) $r->t;
                        }
                    }
                    $shared[] = $text;
                }
            }
        }
        $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        if (!is_string($sheetXml) || $sheetXml === '') {
            return ['headers' => [], 'rows' => []];
        }
        $sheet = @simplexml_load_string($sheetXml);
        if (!$sheet) {
            return ['headers' => [], 'rows' => []];
        }
        $rows = [];
        foreach ($sheet->sheetData->row as $row) {
            $cells = [];
            $max = 0;
            foreach ($row->c as $c) {
                $ref = (string) $c['r'];
                $col = self::xlsxColIndex($ref);
                $max = max($max, $col);
                $val = '';
                $t = (string) $c['t'];
                if ($t === 's') {
                    $idx = (int) $c->v;
                    $val = $shared[$idx] ?? '';
                } elseif ($t === 'inlineStr') {
                    $val = (string) ($c->is->t ?? '');
                } else {
                    $val = (string) ($c->v ?? '');
                }
                $cells[$col] = $val;
            }
            $line = [];
            for ($i = 0; $i <= $max; $i++) {
                $line[] = trim((string) ($cells[$i] ?? ''));
            }
            if (implode('', $line) !== '') {
                $rows[] = $line;
            }
        }
        if ($rows === []) {
            return ['headers' => [], 'rows' => []];
        }
        $headers = array_shift($rows);
        return ['headers' => $headers, 'rows' => $rows];
    }

    private static function xlsxColIndex(string $ref): int
    {
        $letters = preg_replace('/[0-9]+/', '', $ref) ?? '';
        $n = 0;
        $len = strlen($letters);
        for ($i = 0; $i < $len; $i++) {
            $n = $n * 26 + (ord($letters[$i]) - 64);
        }
        return max(0, $n - 1);
    }

    private static function normHeader(string $h): string
    {
        $h = trim(mb_strtolower($h));
        $h = strtr($h, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss']);
        $h = preg_replace('/[^a-z0-9]+/i', ' ', $h) ?? $h;
        return trim($h);
    }
}
