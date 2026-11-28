<?php
/**
 * CSV-Import Kunden / Lieferanten / Partner (Semikolon, Anführungszeichen)
 */

require_once __DIR__ . '/../../../db/database.php';

class PartyCsvImport
{
    /** @var array<string,string> */
    private static $headerAliases = [
        'kunden-nr' => 'kunden_nr',
        'kunden nr' => 'kunden_nr',
        'kunden-nr.' => 'kunden_nr',
        'kunden nr.' => 'kunden_nr',
        'anrede' => 'anrede',
        'titel' => 'titel',
        'nachname' => 'nachname',
        'vorname' => 'vorname',
        'organisation' => 'organisation',
        'namenszusatz' => 'namenszusatz',
        'position' => 'position',
        'kategorie' => 'kategorie',
        'iban' => 'iban',
        'bic' => 'bic',
        'umsatzsteuer-id' => 'vat_id',
        'strasse' => 'strasse',
        'plz' => 'plz',
        'ort' => 'ort',
        'land' => 'land',
        'adresse-kategorie' => 'adresse_kategorie',
        'telefon' => 'telefon',
        'telefon-kategorie' => 'telefon_kategorie',
        'mobil' => 'mobil',
        'fax' => 'fax',
        'e-mail' => 'email',
        'email' => 'email',
        'e-mail-kategorie' => 'email_kategorie',
        'webseite' => 'webseite',
        'webseite-kategorie' => 'webseite_kategorie',
        'beschreibung' => 'beschreibung',
        'geburtstag' => 'geburtstag',
        'tags' => 'tags',
        'debitoren-nr' => 'debitoren_nr',
        'debitoren-nr.' => 'debitoren_nr',
        'kreditoren-nr' => 'kreditoren_nr',
        'kreditoren-nr.' => 'kreditoren_nr',
        'leitweg-id / leitwegsnummer' => 'leitweg_id',
        'leitweg-id' => 'leitweg_id',
        'steuernummer' => 'steuernummer',
        'skonto tage' => 'skonto_tage',
        'skonto prozent' => 'skonto_prozent',
        'zahlungsziel tage' => 'zahlungsziel_tage',
        'kundenrabatt' => 'kundenrabatt',
        'ist kundenrabatt prozentual' => 'kundenrabatt_prozentual',
    ];

    /**
     * @return array{rows: array<int,array<string,string>>, headers: string[]}
     */
    public static function parseFile($filePath)
    {
        $content = @file_get_contents($filePath);
        if ($content === false) {
            throw new RuntimeException('Datei konnte nicht gelesen werden.');
        }
        return self::parseContent($content);
    }

    /**
     * @return array{rows: array<int,array<string,string>>, headers: string[]}
     */
    public static function parseContent($content)
    {
        $content = self::normalizeFileEncoding((string) $content);
        $content = self::stripBom($content);
        $delimiter = self::detectDelimiter($content);

        $fp = fopen('php://memory', 'rb+');
        if ($fp === false) {
            throw new RuntimeException('CSV-Puffer konnte nicht geöffnet werden.');
        }
        fwrite($fp, $content);
        rewind($fp);

        $headers = null;
        $rows = [];
        $lineNo = 0;

        while (($data = fgetcsv($fp, 0, $delimiter, '"')) !== false) {
            $lineNo++;
            if ($data === [null] || (count($data) === 1 && trim((string) $data[0]) === '')) {
                continue;
            }
            if ($headers === null) {
                $headers = [];
                foreach ($data as $h) {
                    $headers[] = self::normalizeHeaderKey((string) $h);
                }
                continue;
            }
            if (self::rowIsEmpty($data)) {
                continue;
            }
            $assoc = [];
            foreach ($headers as $i => $key) {
                if ($key === '') {
                    continue;
                }
                $assoc[$key] = isset($data[$i]) ? trim((string) $data[$i]) : '';
            }
            $rows[] = $assoc;
        }
        fclose($fp);

        if ($headers === null) {
            throw new RuntimeException('CSV enthält keine Kopfzeile.');
        }

        return ['rows' => $rows, 'headers' => $headers];
    }

    /**
     * @param array<int,array<string,string>> $rows
     * @param array{dry_run?:bool,update_existing?:bool,import_kunden?:bool,import_lieferanten?:bool,import_partner?:bool} $options
     */
    public static function importRows(array $rows, array $options = [])
    {
        $dryRun = !empty($options['dry_run']);
        $updateExisting = !empty($options['update_existing']);
        $importKunden = !isset($options['import_kunden']) || $options['import_kunden'];
        $importLieferanten = !isset($options['import_lieferanten']) || $options['import_lieferanten'];
        $importPartner = !isset($options['import_partner']) || $options['import_partner'];

        $stats = [
            'customers_created' => 0,
            'customers_updated' => 0,
            'suppliers_created' => 0,
            'suppliers_updated' => 0,
            'skipped' => 0,
            'errors' => [],
        ];

        foreach ($rows as $index => $row) {
            $line = $index + 2;
            try {
                $mapped = self::mapRow($row);
                if ($mapped === null) {
                    $stats['skipped']++;
                    continue;
                }

                $category = $mapped['category'];
                if ($category === 'lieferant') {
                    if (!$importLieferanten) {
                        $stats['skipped']++;
                        continue;
                    }
                    self::importSupplier($mapped, $dryRun, $updateExisting, $stats, $line);
                } elseif ($category === 'partner') {
                    if (!$importPartner) {
                        $stats['skipped']++;
                        continue;
                    }
                    self::importCustomer($mapped, $dryRun, $updateExisting, $stats, $line, true);
                } else {
                    if (!$importKunden) {
                        $stats['skipped']++;
                        continue;
                    }
                    self::importCustomer($mapped, $dryRun, $updateExisting, $stats, $line, false);
                }
            } catch (Throwable $e) {
                $stats['errors'][] = ['row' => $line, 'message' => $e->getMessage()];
            }
        }

        return $stats;
    }

    /**
     * Vorschau-Zählung nach Kategorie
     *
     * @param array<int,array<string,string>> $rows
     */
    public static function summarizeRows(array $rows)
    {
        $summary = ['kunde' => 0, 'lieferant' => 0, 'partner' => 0, 'leer' => 0, 'gesamt' => count($rows)];
        foreach ($rows as $row) {
            $mapped = self::mapRow($row);
            if ($mapped === null) {
                $summary['leer']++;
                continue;
            }
            $cat = $mapped['category'];
            if (isset($summary[$cat])) {
                $summary[$cat]++;
            }
        }
        return $summary;
    }

    private static function stripBom($text)
    {
        if (strncmp($text, "\xEF\xBB\xBF", 3) === 0) {
            return substr($text, 3);
        }
        return preg_replace('/^\x{FEFF}/u', '', $text);
    }

    private static function normalizeFileEncoding($content)
    {
        if (strncmp($content, "\xFF\xFE", 2) === 0) {
            $converted = @mb_convert_encoding(substr($content, 2), 'UTF-8', 'UTF-16LE');
            return $converted !== false ? $converted : $content;
        }
        if (strncmp($content, "\xFE\xFF", 2) === 0) {
            $converted = @mb_convert_encoding(substr($content, 2), 'UTF-8', 'UTF-16BE');
            return $converted !== false ? $converted : $content;
        }
        return $content;
    }

    private static function detectDelimiter($content)
    {
        $firstLine = strtok($content, "\r\n");
        if ($firstLine === false || $firstLine === '') {
            return ';';
        }
        $semi = substr_count($firstLine, ';');
        $comma = substr_count($firstLine, ',');
        $tab = substr_count($firstLine, "\t");
        if ($tab > $semi && $tab > $comma) {
            return "\t";
        }
        if ($comma > $semi) {
            return ',';
        }
        return ';';
    }

    private static function normalizeHeaderKey($header)
    {
        $h = trim(self::stripBom((string) $header));
        $h = trim($h, " \t\n\r\0\x0B\"'„“‚‘");
        $h = mb_strtolower($h, 'UTF-8');
        $h = str_replace(
            ["\xC2\xAD", "\xE2\x80\x90", "\xE2\x80\x91", "\xE2\x80\x93", "\xE2\x80\x94", "\xE2\x88\x92"],
            '-',
            $h
        );
        $h = preg_replace('/\s+/', ' ', $h);
        $h = rtrim($h, '.');

        if (isset(self::$headerAliases[$h])) {
            return self::$headerAliases[$h];
        }

        $slug = preg_replace('/[^a-z0-9_]/', '_', $h);
        $slug = trim(preg_replace('/_+/', '_', $slug), '_');

        if (preg_match('/^kunden_?nr(_)?$/', $slug)) {
            return 'kunden_nr';
        }
        if (preg_match('/^debitoren_?nr(_)?$/', $slug)) {
            return 'debitoren_nr';
        }
        if (preg_match('/^kreditoren_?nr(_)?$/', $slug)) {
            return 'kreditoren_nr';
        }

        return $slug;
    }

    /**
     * Liest ein Feld auch bei abweichenden Spaltennamen (z. B. kunden_nr_).
     *
     * @param array<string,string> $row
     */
    private static function rowValue(array $row, $canonicalKey)
    {
        if (!empty($row[$canonicalKey])) {
            return trim((string) $row[$canonicalKey]);
        }

        $patterns = [
            'kunden_nr' => '/kunden[\s_-]*nr/i',
            'debitoren_nr' => '/debitoren[\s_-]*nr/i',
            'kreditoren_nr' => '/kreditoren[\s_-]*nr/i',
            'organisation' => '/^organisation$/i',
            'kategorie' => '/^kategorie$/i',
        ];

        if (isset($patterns[$canonicalKey])) {
            foreach ($row as $key => $value) {
                if (preg_match($patterns[$canonicalKey], (string) $key)) {
                    return trim((string) $value);
                }
            }
        }

        return '';
    }

    private static function rowIsEmpty(array $data)
    {
        foreach ($data as $v) {
            if (trim((string) $v) !== '') {
                return false;
            }
        }
        return true;
    }

    /**
     * @param array<string,string> $row
     * @return array<string,mixed>|null
     */
    private static function mapRow(array $row)
    {
        $get = function ($key) use ($row) {
            return trim((string) ($row[$key] ?? ''));
        };

        $org = $get('organisation');
        $first = $get('vorname');
        $last = $get('nachname');
        $kundenNr = self::rowValue($row, 'kunden_nr');
        $debitorenNr = self::rowValue($row, 'debitoren_nr');
        $kreditorenNr = self::rowValue($row, 'kreditoren_nr');

        if ($org === '' && $first === '' && $last === '' && $kundenNr === '') {
            return null;
        }

        $categoryRaw = $get('kategorie');
        $category = 'kunde';
        if ($categoryRaw !== '') {
            $c = mb_strtolower($categoryRaw, 'UTF-8');
            if (strpos($c, 'lieferant') !== false) {
                $category = 'lieferant';
            } elseif (strpos($c, 'partner') !== false) {
                $category = 'partner';
            }
        }

        $namenszusatz = $get('namenszusatz');
        $position = $get('position');
        $titel = $get('titel');
        $contactPerson = $namenszusatz;
        if ($position !== '') {
            $contactPerson = trim($contactPerson . ($contactPerson !== '' ? ' – ' : '') . $position);
        }

        $companyName = $org;
        $customerType = 'b2b';
        if ($companyName === '') {
            $companyName = trim($titel . ' ' . $first . ' ' . $last);
            $customerType = 'private';
        } elseif ($first !== '' || $last !== '') {
            $personLine = trim($titel . ' ' . $first . ' ' . $last);
            if ($contactPerson === '') {
                $contactPerson = $personLine;
            }
        }
        if ($companyName === '') {
            $companyName = 'Eintrag ' . ($kundenNr !== '' ? $kundenNr : '?');
        }

        $addrCat = $get('adresse_kategorie');
        $isBilling = (stripos($addrCat, 'rechnung') !== false);

        $street = $get('strasse');
        $zip = $get('plz');
        $city = $get('ort');
        $country = $get('land') !== '' ? $get('land') : 'Österreich';

        $address = [
            'street' => $isBilling ? null : ($street !== '' ? $street : null),
            'zip_code' => $isBilling ? null : ($zip !== '' ? $zip : null),
            'city' => $isBilling ? null : ($city !== '' ? $city : null),
            'country' => $isBilling ? null : $country,
            'billing_street' => $isBilling ? ($street !== '' ? $street : null) : null,
            'billing_zip_code' => $isBilling ? ($zip !== '' ? $zip : null) : null,
            'billing_city' => $isBilling ? ($city !== '' ? $city : null) : null,
            'billing_country' => $isBilling ? $country : null,
        ];

        $notes = self::buildNotes($row, $category, $kundenNr);
        $paymentTerms = self::buildPaymentTerms($row);

        return [
            'category' => $category,
            'kunden_nr' => $kundenNr,
            'debitoren_nr' => $debitorenNr,
            'kreditoren_nr' => $kreditorenNr,
            'customer_number' => $kundenNr !== '' ? $kundenNr : $debitorenNr,
            'supplier_number' => $kreditorenNr !== '' ? $kreditorenNr : $kundenNr,
            'company_name' => $companyName,
            'salutation' => self::mapSalutation($get('anrede')),
            'first_name' => $first !== '' ? $first : null,
            'last_name' => $last !== '' ? $last : null,
            'contact_person' => $contactPerson !== '' ? $contactPerson : null,
            'email' => self::nullIfEmpty($get('email')),
            'phone' => self::nullIfEmpty($get('telefon')),
            'mobile' => self::nullIfEmpty($get('mobil')),
            'fax' => self::nullIfEmpty($get('fax')),
            'website' => self::nullIfEmpty($get('webseite')),
            'vat_id' => self::nullIfEmpty($get('vat_id')),
            'tax_number' => self::nullIfEmpty($get('steuernummer')),
            'customer_type' => $customerType,
            'address' => $address,
            'notes' => $notes,
            'payment_terms' => $paymentTerms,
            'status' => 'active',
        ];
    }

    private static function importCustomer(array $mapped, $dryRun, $updateExisting, array &$stats, $line, $isPartner)
    {
        $number = trim((string) ($mapped['customer_number'] ?? ''));
        if ($number === '') {
            $number = trim((string) ($mapped['kunden_nr'] ?? ''));
        }
        if ($number === '') {
            $number = trim((string) ($mapped['debitoren_nr'] ?? ''));
        }
        if ($number === '') {
            throw new RuntimeException('Keine Kunden-/Debitorennummer (Zeile ' . $line . ').');
        }

        $existing = db()->fetchOne('SELECT id, customer_number FROM customers WHERE customer_number = ?', [$number]);
        if (!$existing && ($mapped['kunden_nr'] ?? '') !== '' && ($mapped['kunden_nr'] ?? '') !== $number) {
            $existing = db()->fetchOne('SELECT id, customer_number FROM customers WHERE customer_number = ?', [$mapped['kunden_nr']]);
        }

        $data = self::customerPayload($mapped, $isPartner);

        if ($existing) {
            if (!$updateExisting) {
                $stats['skipped']++;
                return;
            }
            if (!$dryRun) {
                db()->update('customers', $data, 'id = ?', [(int) $existing['id']]);
            }
            $stats['customers_updated']++;
            return;
        }

        $data['customer_number'] = $number;
        if (!$dryRun) {
            db()->insert('customers', $data);
        }
        $stats['customers_created']++;
    }

    private static function importSupplier(array $mapped, $dryRun, $updateExisting, array &$stats, $line)
    {
        $number = (string) ($mapped['supplier_number'] ?? '');
        if ($number === '') {
            throw new RuntimeException('Keine Kreditoren-/Kundennummer für Lieferant (Zeile ' . $line . ').');
        }

        $existing = db()->fetchOne('SELECT id FROM suppliers WHERE supplier_number = ?', [$number]);

        $data = [
            'company_name' => $mapped['company_name'],
            'contact_person' => $mapped['contact_person'],
            'email' => $mapped['email'],
            'phone' => $mapped['phone'] ?? $mapped['mobile'],
            'street' => $mapped['address']['street'],
            'zip_code' => $mapped['address']['zip_code'],
            'city' => $mapped['address']['city'],
            'country' => $mapped['address']['country'] ?? 'Österreich',
            'vat_id' => $mapped['vat_id'],
            'payment_terms' => $mapped['payment_terms'] ?: null,
            'is_active' => 1,
            'notes' => $mapped['notes'],
        ];

        if ($existing) {
            if (!$updateExisting) {
                $stats['skipped']++;
                return;
            }
            if (!$dryRun) {
                db()->update('suppliers', $data, 'id = ?', [(int) $existing['id']]);
            }
            $stats['suppliers_updated']++;
            return;
        }

        $data['supplier_number'] = $number;
        if (!$dryRun) {
            db()->insert('suppliers', $data);
        }
        $stats['suppliers_created']++;
    }

    private static function customerPayload(array $mapped, $isPartner)
    {
        $notes = (string) ($mapped['notes'] ?? '');
        if ($isPartner) {
            $notes = trim("Kategorie: Partner\n" . $notes);
        }

        $data = [
            'company_name' => $mapped['company_name'],
            'salutation' => $mapped['salutation'],
            'first_name' => $mapped['first_name'],
            'last_name' => $mapped['last_name'],
            'contact_person' => $mapped['contact_person'],
            'email' => $mapped['email'],
            'phone' => $mapped['phone'],
            'mobile' => $mapped['mobile'],
            'fax' => $mapped['fax'],
            'website' => $mapped['website'],
            'tax_number' => $mapped['tax_number'],
            'vat_id' => $mapped['vat_id'],
            'street' => $mapped['address']['street'],
            'zip_code' => $mapped['address']['zip_code'],
            'city' => $mapped['address']['city'],
            'country' => $mapped['address']['country'] ?? 'Österreich',
            'billing_street' => $mapped['address']['billing_street'],
            'billing_zip_code' => $mapped['address']['billing_zip_code'],
            'billing_city' => $mapped['address']['billing_city'],
            'billing_country' => $mapped['address']['billing_country'],
            'notes' => $notes !== '' ? $notes : null,
            'status' => $mapped['status'],
        ];

        if (db()->columnExists('customers', 'customer_type')) {
            $data['customer_type'] = $mapped['customer_type'];
        }

        return $data;
    }

    /**
     * @param array<string,string> $row
     */
    private static function buildNotes(array $row, $category, $kundenNr)
    {
        $parts = [];
        $get = function ($key) use ($row) {
            return trim((string) ($row[$key] ?? ''));
        };

        if ($kundenNr !== '') {
            $parts[] = 'Import Kunden-Nr.: ' . $kundenNr;
        }
        if ($get('beschreibung') !== '') {
            $parts[] = $get('beschreibung');
        }
        if ($get('iban') !== '') {
            $parts[] = 'IBAN: ' . $get('iban');
        }
        if ($get('bic') !== '') {
            $parts[] = 'BIC: ' . $get('bic');
        }
        if ($get('leitweg_id') !== '') {
            $parts[] = 'Leitweg-ID: ' . $get('leitweg_id');
        }
        if ($get('geburtstag') !== '') {
            $parts[] = 'Geburtstag: ' . $get('geburtstag');
        }
        if ($get('tags') !== '') {
            $parts[] = 'Tags: ' . $get('tags');
        }
        if ($get('kundenrabatt') !== '') {
            $rabatt = 'Kundenrabatt: ' . $get('kundenrabatt');
            if ($get('kundenrabatt_prozentual') !== '') {
                $rabatt .= ($get('kundenrabatt_prozentual') === '1' || strtolower($get('kundenrabatt_prozentual')) === 'ja') ? ' %' : ' (absolut)';
            }
            $parts[] = $rabatt;
        }
        if ($category !== 'kunde' && $category !== '') {
            $parts[] = 'Import-Kategorie: ' . ucfirst($category);
        }

        return implode("\n", $parts);
    }

    /**
     * @param array<string,string> $row
     */
    private static function buildPaymentTerms(array $row)
    {
        $get = function ($key) use ($row) {
            return trim((string) ($row[$key] ?? ''));
        };
        $parts = [];
        if ($get('zahlungsziel_tage') !== '') {
            $parts[] = 'Zahlungsziel: ' . $get('zahlungsziel_tage') . ' Tage';
        }
        if ($get('skonto_tage') !== '' || $get('skonto_prozent') !== '') {
            $parts[] = 'Skonto: ' . $get('skonto_prozent') . '% bei ' . $get('skonto_tage') . ' Tagen';
        }
        return implode(', ', $parts);
    }

    private static function mapSalutation($value)
    {
        $v = mb_strtolower(trim((string) $value), 'UTF-8');
        if ($v === 'w' || $v === 'frau') {
            return 'Frau';
        }
        if ($v === 'm' || $v === 'herr') {
            return 'Herr';
        }
        return $value !== '' ? $value : null;
    }

    private static function nullIfEmpty($value)
    {
        $value = trim((string) $value);
        return $value !== '' ? $value : null;
    }
}
