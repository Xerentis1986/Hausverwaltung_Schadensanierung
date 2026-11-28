<?php
/**
 * Zusätzliche Listenspalten aus der Haupttabelle (customers, projects, offers, orders, invoices).
 * Der Katalog kommt aus INFORMATION_SCHEMA, sonst SHOW COLUMNS, und wird pro Request gecacht.
 * Der Client schickt nur Feldnamen; übernommen werden sie ausschließlich gegen diesen Katalog.
 * Joins (Kundenname, Mitarbeitername) bleiben die bereits gerenderten Spalten, es werden keine neuen Joins gebaut.
 */
declare(strict_types=1);

require_once __DIR__ . '/column_layout.php';

/**
 * @return array<string,string> list_key => Tabellenname
 */
function list_columns_entity_map(): array
{
    return [
        'modules/customers/index.php' => 'customers',
        'modules/projects/index.php' => 'projects',
        'modules/offers/index.php' => 'offers',
        'modules/orders/index.php' => 'orders',
        'modules/invoices/index.php' => 'invoices',
    ];
}

function list_columns_entity_for_list_key(string $listKey): ?string
{
    $base = function_exists('column_layout_base_key') ? column_layout_base_key($listKey) : $listKey;
    $map = list_columns_entity_map();
    $entity = $map[$base] ?? '';
    if ($entity === '' || !preg_match('/^[a-z_]{1,64}$/', $entity)) {
        return null;
    }
    return $entity;
}

/**
 * Erlaubte Extra-Feldnamen für diesen list_key.
 * [] = keine Extrafelder. null = Katalog gerade nicht lesbar, vorhandene Extra-Keys nicht verwerfen.
 *
 * @return array<string,true>|null
 */
function list_columns_allowed_extra_keys(string $listKey): ?array
{
    $entity = list_columns_entity_for_list_key($listKey);
    if ($entity === null) {
        return [];
    }
    $catalog = list_columns_catalog_load($entity);
    if ($catalog === null) {
        return null;
    }
    $keys = [];
    foreach ($catalog as $field => $_meta) {
        $keys[$field] = true;
    }
    return $keys;
}

/**
 * @return array<string,array{key:string,label:string,type:string,technical:bool}>|null
 */
function list_columns_catalog_load(string $entity): ?array
{
    static $cache = [];
    if (array_key_exists($entity, $cache)) {
        return $cache[$entity];
    }
    if (!preg_match('/^[a-z_]{1,64}$/', $entity) || list_columns_entity_for_list_key('modules/' . $entity . '/index.php') !== $entity) {
        $cache[$entity] = null;
        return null;
    }
    if (!function_exists('db')) {
        $cache[$entity] = null;
        return null;
    }
    try {
        $rows = list_columns_fetch_column_rows($entity);
    } catch (Throwable $e) {
        $cache[$entity] = null;
        return null;
    }
    if ($rows === []) {
        $cache[$entity] = null;
        return null;
    }
    $out = [];
    foreach ($rows as $row) {
        if (!is_array($row)) {
            continue;
        }
        $field = (string) ($row['Field'] ?? $row['field'] ?? $row['COLUMN_NAME'] ?? $row['column_name'] ?? '');
        $type = (string) ($row['Type'] ?? $row['type'] ?? $row['COLUMN_TYPE'] ?? $row['column_type'] ?? '');
        if (!preg_match('/^[A-Za-z0-9_]{1,64}$/', $field)) {
            continue;
        }
        if (column_layout_is_sensitive_key($field) || list_columns_blocked_type($type)) {
            continue;
        }
        if (in_array($field, ['ms_pruefung', 'ms_maengel'], true)) {
            continue;
        }
        if (isset($out[$field])) {
            continue;
        }
        $out[$field] = [
            'key' => $field,
            'label' => list_columns_label($field),
            'type' => $type,
            'technical' => list_columns_is_technical($field),
        ];
    }
    $cache[$entity] = $out;
    return $out;
}

/**
 * @return array<int,array{key:string,label:string,technical:bool}>
 */
function list_columns_public_catalog(string $entity): array
{
    $catalog = list_columns_catalog_load($entity);
    if (!is_array($catalog)) {
        return [];
    }
    $out = [];
    foreach ($catalog as $meta) {
        $out[] = [
            'key' => $meta['key'],
            'label' => $meta['label'],
            'technical' => $meta['technical'],
        ];
    }
    return $out;
}

/**
 * @return array<int,array<string,mixed>>
 */
function list_columns_fetch_column_rows(string $entity): array
{
    $db = db();
    $rows = [];
    try {
        $rows = $db->fetchAll(
            'SELECT COLUMN_NAME AS Field, COLUMN_TYPE AS Type
             FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?
             ORDER BY ORDINAL_POSITION',
            [$entity]
        );
    } catch (Throwable $e) {
        $rows = [];
    }
    if (!is_array($rows) || $rows === []) {
        $rows = $db->fetchAll('SHOW COLUMNS FROM `' . $entity . '`');
    }
    return is_array($rows) ? $rows : [];
}

function list_columns_blocked_type(string $type): bool
{
    $t = strtolower($type);
    return str_contains($t, 'blob') || str_contains($t, 'binary');
}

function list_columns_is_technical(string $name): bool
{
    if ($name === 'id' || str_ends_with($name, '_id') || str_ends_with($name, '_by')) {
        return true;
    }
    return $name === 'assigned_to';
}

function list_columns_label(string $field): string
{
    static $exact = [
        'id' => 'ID',
        'customer_number' => 'Kundennummer',
        'project_number' => 'Projektnummer',
        'offer_number' => 'Angebotsnummer',
        'order_number' => 'Auftragsnummer',
        'invoice_number' => 'Rechnungsnummer',
        'company_name' => 'Firma',
        'first_name' => 'Vorname',
        'last_name' => 'Nachname',
        'short_description' => 'Kurzbeschreibung',
        'description' => 'Beschreibung',
        'created_at' => 'Erstellt am',
        'updated_at' => 'Geändert am',
        'valid_until' => 'Gültig bis',
        'due_date' => 'Fällig am',
        'invoice_date' => 'Rechnungsdatum',
        'order_date' => 'Auftragsdatum',
        'start_date' => 'Startdatum',
        'end_date' => 'Enddatum',
        'total_amount' => 'Gesamtbetrag',
        'paid_amount' => 'Bezahlt',
        'net_amount' => 'Nettobetrag',
        'tax_amount' => 'Steuerbetrag',
        'budget' => 'Budget',
        'email' => 'E-Mail',
        'phone' => 'Telefon',
        'mobile' => 'Mobil',
        'status' => 'Status',
        'title' => 'Titel',
        'name' => 'Name',
        'notes' => 'Notizen',
        'internal_notes' => 'Interne Notizen',
        'customer_id' => 'Kunden-ID',
        'project_id' => 'Projekt-ID',
        'user_id' => 'Benutzer-ID',
        'assigned_to' => 'Zugewiesen an (ID)',
        'staff_id' => 'Mitarbeiter-ID',
        'manager_id' => 'Verantwortlich (ID)',
        'damage_type' => 'Schadensart',
        'is_reference' => 'Referenz',
        'street' => 'Straße',
        'zip' => 'PLZ',
        'postal_code' => 'PLZ',
        'city' => 'Ort',
        'country' => 'Land',
        'tax_id' => 'Steuernummer',
        'vat_id' => 'USt-IdNr.',
        'discount_percent' => 'Rabatt %',
        'discount_amount' => 'Rabattbetrag',
        'payment_terms' => 'Zahlungsziel',
        'reference' => 'Referenz',
        'external_reference' => 'Externe Referenz',
    ];
    if (isset($exact[$field])) {
        return $exact[$field];
    }
    if (str_starts_with($field, 'is_') || str_starts_with($field, 'has_')) {
        return list_columns_label(substr($field, 3));
    }
    static $words = [
        'customer' => 'Kunde',
        'project' => 'Projekt',
        'offer' => 'Angebot',
        'order' => 'Auftrag',
        'invoice' => 'Rechnung',
        'number' => 'Nummer',
        'date' => 'Datum',
        'created' => 'Erstellt',
        'updated' => 'Geändert',
        'description' => 'Beschreibung',
        'short' => 'Kurz',
        'amount' => 'Betrag',
        'total' => 'Gesamt',
        'paid' => 'Bezahlt',
        'status' => 'Status',
        'name' => 'Name',
        'email' => 'E-Mail',
        'phone' => 'Telefon',
        'mobile' => 'Mobil',
        'street' => 'Straße',
        'city' => 'Ort',
        'zip' => 'PLZ',
        'country' => 'Land',
        'note' => 'Notiz',
        'notes' => 'Notizen',
        'internal' => 'Intern',
        'type' => 'Typ',
        'id' => 'ID',
        'at' => 'am',
        'from' => 'von',
        'until' => 'bis',
        'valid' => 'Gültig',
        'due' => 'Fällig',
        'start' => 'Start',
        'end' => 'Ende',
        'user' => 'Benutzer',
        'staff' => 'Mitarbeiter',
        'manager' => 'Verantwortlich',
        'reference' => 'Referenz',
        'damage' => 'Schaden',
        'address' => 'Adresse',
        'tax' => 'Steuer',
        'vat' => 'USt',
        'discount' => 'Rabatt',
        'comment' => 'Kommentar',
        'subject' => 'Betreff',
        'title' => 'Titel',
        'first' => 'Vor',
        'last' => 'Nach',
        'company' => 'Firma',
        'delivery' => 'Liefer',
        'billing' => 'Rechnung',
        'payment' => 'Zahlung',
        'currency' => 'Währung',
        'contact' => 'Kontakt',
        'salutation' => 'Anrede',
        'website' => 'Webseite',
        'fax' => 'Fax',
    ];
    $parts = explode('_', $field);
    $out = [];
    foreach ($parts as $part) {
        if ($part === '') {
            continue;
        }
        $out[] = $words[$part] ?? (function_exists('mb_convert_case')
            ? mb_convert_case($part, MB_CASE_TITLE, 'UTF-8')
            : ucfirst($part));
    }
    $label = trim(implode(' ', $out));
    if ($label === '') {
        $label = $field;
    }
    if (function_exists('mb_strlen') && mb_strlen($label, 'UTF-8') > 80) {
        $label = mb_substr($label, 0, 80, 'UTF-8');
    }
    return $label;
}

/**
 * Sichtbare Extrafelder an die bereits geladenen Zeilen hängen und zum Rendern zurückgeben.
 *
 * @param array<int,array<string,mixed>> $rows
 * @return array<int,array{key:string,field:string,label:string,type:string}>
 */
function list_columns_bind(string $entity, array &$rows, ?string $listKey = null): array
{
    try {
        if (!preg_match('/^[a-z_]{1,64}$/', $entity)) {
            return [];
        }
        $listKey = $listKey ?? column_layout_script_key();
        if (list_columns_entity_for_list_key($listKey) !== $entity) {
            return [];
        }
        $catalog = list_columns_catalog_load($entity);
        if (!is_array($catalog) || $catalog === []) {
            return [];
        }
        $userId = (int) ($_SESSION['user_id'] ?? 0);
        $layouts = column_layout_layouts_for_key($userId, $listKey);
        $stored = $layouts[$listKey]['columns'] ?? [];
        if (!is_array($stored)) {
            return [];
        }
        $extras = [];
        foreach ($stored as $col) {
            if (count($extras) >= 40) {
                break;
            }
            if (!is_array($col) || empty($col['extra']) || empty($col['visible'])) {
                continue;
            }
            $field = (string) ($col['key'] ?? '');
            if (!isset($catalog[$field]) || column_layout_is_sensitive_key($field)) {
                continue;
            }
            $label = trim((string) ($col['label'] ?? ''));
            if ($label === '') {
                $label = $catalog[$field]['label'];
            }
            $extras[] = [
                'key' => $field,
                'field' => $field,
                'label' => $label,
                'type' => $catalog[$field]['type'],
            ];
        }
        if ($extras !== []) {
            list_columns_hydrate($entity, $rows, array_column($extras, 'field'), $catalog);
        }
        return $extras;
    } catch (Throwable $e) {
        return [];
    }
}

/**
 * @param array<int,array<string,mixed>> $rows
 * @param array<int,string> $fields
 * @param array<string,array{key:string,label:string,type:string,technical:bool}> $catalog
 */
function list_columns_hydrate(string $entity, array &$rows, array $fields, array $catalog): void
{
    if (!preg_match('/^[a-z_]{1,64}$/', $entity) || $rows === []) {
        return;
    }
    $safe = [];
    foreach ($fields as $field) {
        if (!is_string($field) || $field === 'id') {
            continue;
        }
        if (!isset($catalog[$field]) || column_layout_is_sensitive_key($field)) {
            continue;
        }
        if (!preg_match('/^[A-Za-z0-9_]{1,64}$/', $field)) {
            continue;
        }
        $safe[$field] = $field;
    }
    $safe = array_values($safe);
    if ($safe === []) {
        return;
    }
    $ids = [];
    foreach ($rows as $row) {
        if (!is_array($row)) {
            continue;
        }
        $id = (int) ($row['id'] ?? 0);
        if ($id > 0) {
            $ids[$id] = $id;
        }
    }
    if ($ids === []) {
        return;
    }
    $idList = array_values($ids);
    $quoted = array_map(static function (string $field): string {
        return '`' . $field . '`';
    }, $safe);
    $marks = implode(',', array_fill(0, count($idList), '?'));
    $sql = 'SELECT `id`, ' . implode(', ', $quoted)
        . ' FROM `' . $entity . '` WHERE `id` IN (' . $marks . ')';
    $fetched = db()->fetchAll($sql, $idList);
    if (!is_array($fetched)) {
        return;
    }
    $byId = [];
    foreach ($fetched as $fetchedRow) {
        if (!is_array($fetchedRow)) {
            continue;
        }
        $byId[(int) ($fetchedRow['id'] ?? 0)] = $fetchedRow;
    }
    foreach ($rows as &$row) {
        if (!is_array($row)) {
            continue;
        }
        $id = (int) ($row['id'] ?? 0);
        if (!isset($byId[$id])) {
            continue;
        }
        foreach ($safe as $field) {
            $row[$field] = $byId[$id][$field] ?? null;
        }
    }
    unset($row);
}

/**
 * @param array<int,array{key:string,field:string,label:string,type:string}> $extras
 */
function list_columns_heads(array $extras): string
{
    $html = '';
    foreach ($extras as $col) {
        $key = htmlspecialchars($col['key'], ENT_QUOTES, 'UTF-8');
        $label = htmlspecialchars($col['label'], ENT_QUOTES, 'UTF-8');
        $field = htmlspecialchars($col['field'], ENT_QUOTES, 'UTF-8');
        $html .= '<th data-column="' . $key . '" data-default-label="' . $label . '" data-db-field="' . $field . '" data-column-extra="1">'
            . $label . '</th>';
    }
    return $html;
}

/**
 * @param array<string,mixed> $row
 * @param array<int,array{key:string,field:string,label:string,type:string}> $extras
 */
function list_columns_cells(array $row, array $extras): string
{
    $html = '';
    foreach ($extras as $col) {
        $field = $col['field'];
        $full = list_columns_format($field, $row[$field] ?? null, $col['type']);
        $shown = $full;
        $title = '';
        if ($full !== '—' && function_exists('mb_strlen') && mb_strlen($full, 'UTF-8') > 160) {
            $shown = mb_substr($full, 0, 160, 'UTF-8') . '…';
            $title = ' title="' . htmlspecialchars($full, ENT_QUOTES, 'UTF-8') . '"';
        }
        $html .= '<td data-column="' . htmlspecialchars($col['key'], ENT_QUOTES, 'UTF-8') . '"' . $title . '>'
            . htmlspecialchars($shown, ENT_QUOTES, 'UTF-8') . '</td>';
    }
    return $html;
}

function list_columns_format(string $field, $value, string $type): string
{
    if ($value === null || $value === '') {
        return '—';
    }
    if (is_bool($value)) {
        return $value ? 'Ja' : 'Nein';
    }
    if (is_array($value)) {
        $encoded = json_encode($value, JSON_UNESCAPED_UNICODE);
        $value = $encoded === false ? '' : $encoded;
    }
    $raw = trim((string) $value);
    if ($raw === '' || $raw === '0000-00-00' || $raw === '0000-00-00 00:00:00') {
        return '—';
    }
    $base = strtolower((string) preg_replace('/\(.*$/', '', $type));
    if ($base === 'date' || str_ends_with($field, '_date')) {
        $ts = strtotime($raw);
        return $ts ? date('d.m.Y', $ts) : $raw;
    }
    if ($base === 'datetime' || $base === 'timestamp' || str_ends_with($field, '_at')) {
        $ts = strtotime($raw);
        return $ts ? date('d.m.Y H:i', $ts) : $raw;
    }
    if (in_array($base, ['decimal', 'float', 'double'], true)) {
        return number_format((float) $raw, 2, ',', '.');
    }
    if (
        ($base === 'tinyint' || $base === 'boolean' || $base === 'bool')
        && (str_starts_with($field, 'is_') || str_starts_with($field, 'has_'))
    ) {
        return ($raw === '1' || strtolower($raw) === 'true') ? 'Ja' : 'Nein';
    }
    $text = preg_replace('/\s+/u', ' ', $raw);
    return is_string($text) ? $text : $raw;
}
