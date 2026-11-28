<?php
/**
 * Spaltenreihenfolge, Sichtbarkeit, eigene Überschriften und Ansicht „Verkürzt“ pro Benutzer.
 * Liegt in users.preferences unter dem Schlüssel column_layouts
 * und lässt andere Preference-Keys unangetastet.
 * Extrafelder (extra=true) sind Spalten der Haupttabelle und werden nur gegen den Katalog übernommen.
 */
declare(strict_types=1);

function column_layout_script_key(): string
{
    $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    $script = preg_replace('#/+#', '/', $script) ?? $script;
    if (preg_match('#/(modules/.+\.php)$#', $script, $match)) {
        $key = $match[1];
    } else {
        $key = ltrim($script, '/');
    }
    if (!is_string($key) || str_contains($key, '..')) {
        return '';
    }
    if (!preg_match('#^[A-Za-z0-9_./-]+\.php$#', $key)) {
        return '';
    }
    return $key;
}

function column_layout_base_key(string $listKey): string
{
    return (string) preg_replace('/#\d{1,3}$/', '', $listKey);
}

function column_layout_valid_list_key(string $key): bool
{
    if ($key === '' || strlen($key) > 180 || str_contains($key, '..')) {
        return false;
    }
    return (bool) preg_match('~^[A-Za-z0-9_./-]+\.php(?:#\d{1,3})?$~', $key);
}

function column_layout_is_sensitive_key(string $name): bool
{
    $n = strtolower($name);
    foreach (['password', 'passwd', 'token', 'secret', 'api_key', 'apikey', 'session', 'license', 'licence', 'db_config'] as $needle) {
        if (str_contains($n, $needle)) {
            return true;
        }
    }
    return false;
}

function column_layout_flag_true($value): bool
{
    return $value === true || $value === 1 || $value === '1' || $value === 'true';
}

function column_layout_flag_false($value): bool
{
    return $value === false || $value === 0 || $value === '0' || $value === 'false';
}

/**
 * @param array<int,mixed> $columnsIn
 * @param array<string,true>|null $allowedExtra null = Extra-Keys behalten (Katalog gerade nicht prüfbar)
 * @return array<int,array{key:string,label:string,visible:bool,extra?:bool}>
 */
function column_layout_normalize_columns(array $columnsIn, ?array $allowedExtra = null): array
{
    $out = [];
    $seen = [];
    foreach ($columnsIn as $item) {
        if (count($out) >= 80) {
            break;
        }
        if (!is_array($item)) {
            continue;
        }
        $key = trim((string) ($item['key'] ?? ''));
        if (!preg_match('/^[A-Za-z0-9_-]{1,64}$/', $key) || isset($seen[$key])) {
            continue;
        }
        $extra = column_layout_flag_true($item['extra'] ?? false);
        if ($extra) {
            if (column_layout_is_sensitive_key($key) || !preg_match('/^[A-Za-z0-9_]{1,64}$/', $key)) {
                continue;
            }
            if ($allowedExtra !== null && !isset($allowedExtra[$key])) {
                continue;
            }
        }
        $label = strip_tags((string) ($item['label'] ?? ''));
        $label = preg_replace('/[\x00-\x1F\x7F]/u', '', $label) ?? '';
        $label = preg_replace('/\s+/u', ' ', $label) ?? '';
        $label = trim($label);
        if ($label === '') {
            continue;
        }
        if (function_exists('mb_strlen') && mb_strlen($label, 'UTF-8') > 80) {
            $label = mb_substr($label, 0, 80, 'UTF-8');
        } elseif (strlen($label) > 240) {
            $label = substr($label, 0, 240);
        }
        $seen[$key] = true;
        $column = [
            'key' => $key,
            'label' => $label,
            'visible' => !column_layout_flag_false($item['visible'] ?? true),
        ];
        if ($extra) {
            $column['extra'] = true;
        }
        $out[] = $column;
    }
    return $out;
}

/**
 * @param mixed $stored
 * @param array<string,true>|null $allowedExtra
 * @return array<int,array{key:string,label:string,visible:bool,extra?:bool}>
 */
function column_layout_read_columns($stored, ?array $allowedExtra = null): array
{
    if (!is_array($stored)) {
        return [];
    }
    $columns = $stored['columns'] ?? null;
    if (!is_array($columns)) {
        return [];
    }
    return column_layout_normalize_columns($columns, $allowedExtra);
}

function column_layout_read_compact($stored): bool
{
    if (!is_array($stored) || !array_key_exists('compact', $stored)) {
        return false;
    }
    return column_layout_flag_true($stored['compact']);
}

/**
 * @return array<string,true>|null
 */
function column_layout_extra_allowlist(string $listKey): ?array
{
    $file = __DIR__ . '/list_columns.php';
    if (!is_file($file)) {
        return [];
    }
    require_once $file;
    try {
        return list_columns_allowed_extra_keys($listKey);
    } catch (Throwable $e) {
        return null;
    }
}

/**
 * @return array<string,mixed>
 */
function column_layout_all(int $userId): array
{
    if ($userId <= 0) {
        return [];
    }
    $prefsFile = __DIR__ . '/../modules/users/user_preferences.class.php';
    if (!is_file($prefsFile)) {
        return [];
    }
    require_once $prefsFile;
    if (!class_exists('UserPreferences')) {
        return [];
    }
    try {
        $all = UserPreferences::get($userId, 'column_layouts', []);
    } catch (Throwable $e) {
        return [];
    }
    return is_array($all) ? $all : [];
}

/**
 * Layouts der aktuellen Seite (Skriptpfad und #2, #3, …).
 *
 * @return array<string,array{columns:array<int,array{key:string,label:string,visible:bool,extra?:bool}>,compact:bool}>
 */
function column_layout_layouts_for_key(int $userId, string $listKey): array
{
    $base = column_layout_base_key($listKey);
    if (!column_layout_valid_list_key($base)) {
        return [];
    }
    $allowedExtra = column_layout_extra_allowlist($base);
    $out = [];
    foreach (column_layout_all($userId) as $key => $value) {
        if (!is_string($key) || !column_layout_valid_list_key($key)) {
            continue;
        }
        if ($key !== $base && !str_starts_with($key, $base . '#')) {
            continue;
        }
        $columns = column_layout_read_columns($value, $allowedExtra);
        $compact = column_layout_read_compact($value);
        if ($columns === [] && !$compact) {
            continue;
        }
        $out[$key] = [
            'columns' => $columns,
            'compact' => $compact,
        ];
    }
    return $out;
}

/**
 * @param callable(array<string,mixed>):array<string,mixed> $mutator
 */
function column_layout_mutate(int $userId, callable $mutator): void
{
    if ($userId <= 0 || !function_exists('db')) {
        throw new RuntimeException('Speichern nicht möglich.');
    }
    $db = db();
    if (!$db->tableExists('users') || !$db->columnExists('users', 'preferences')) {
        throw new RuntimeException('Benutzereinstellungen sind nicht verfügbar.');
    }

    $ownTransaction = !$db->inTransaction();
    if ($ownTransaction) {
        $db->beginTransaction();
    }
    try {
        $row = $db->fetchOne('SELECT preferences FROM users WHERE id = ? FOR UPDATE', [$userId]);
        $prefs = [];
        $raw = is_array($row) ? ($row['preferences'] ?? null) : null;
        if (is_string($raw) && $raw !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                $prefs = $decoded;
            }
        } elseif (is_array($raw)) {
            $prefs = $raw;
        }

        $layouts = $prefs['column_layouts'] ?? [];
        if (!is_array($layouts)) {
            $layouts = [];
        }
        $layouts = $mutator($layouts);
        if (!is_array($layouts)) {
            $layouts = [];
        }
        if ($layouts === []) {
            unset($prefs['column_layouts']);
        } else {
            $prefs['column_layouts'] = $layouts;
        }

        if ($prefs === []) {
            $json = '{}';
        } else {
            $json = json_encode($prefs, JSON_UNESCAPED_UNICODE);
            if ($json === false) {
                throw new RuntimeException('Einstellungen konnten nicht gespeichert werden.');
            }
        }
        $db->update('users', ['preferences' => $json], 'id = ?', [$userId]);
        if ($ownTransaction) {
            $db->commit();
        }
    } catch (Throwable $e) {
        if ($ownTransaction && $db->inTransaction()) {
            $db->rollback();
        }
        throw $e;
    }
}

/**
 * @param array<int,array{key:string,label:string,visible:bool,extra?:bool}> $columns
 */
function column_layout_save(int $userId, string $listKey, array $columns, bool $compact = false): void
{
    if (!column_layout_valid_list_key($listKey)) {
        throw new InvalidArgumentException('Ungültiger Listenschlüssel.');
    }
    column_layout_mutate($userId, static function (array $layouts) use ($listKey, $columns, $compact): array {
        $layouts[$listKey] = [
            'columns' => $columns,
            'compact' => $compact,
            'updated_at' => gmdate('c'),
        ];
        return $layouts;
    });
}

function column_layout_reset(int $userId, string $listKey): void
{
    if (!column_layout_valid_list_key($listKey)) {
        throw new InvalidArgumentException('Ungültiger Listenschlüssel.');
    }
    column_layout_mutate($userId, static function (array $layouts) use ($listKey): array {
        unset($layouts[$listKey]);
        return $layouts;
    });
}

function column_layout_assets_html(string $root): string
{
    try {
        if (!class_exists('Auth') || !Auth::isLoggedIn()) {
            return '';
        }
        $listKey = column_layout_script_key();
        if ($listKey === '') {
            return '';
        }
        $userId = (int) ($_SESSION['user_id'] ?? 0);
        $layouts = column_layout_layouts_for_key($userId, $listKey);
        $entity = '';
        $catalog = [];
        try {
            $columnsFile = __DIR__ . '/list_columns.php';
            if (is_file($columnsFile)) {
                require_once $columnsFile;
                $entity = (string) (list_columns_entity_for_list_key($listKey) ?? '');
                if ($entity !== '') {
                    $catalog = list_columns_public_catalog($entity);
                }
            }
        } catch (Throwable $e) {
            $entity = '';
            $catalog = [];
        }
        if (!class_exists('SystemControl')) {
            $systemControl = __DIR__ . '/system_control.php';
            if (is_file($systemControl)) {
                require_once $systemControl;
            }
        }
        $csrf = class_exists('SystemControl') ? SystemControl::csrfToken() : '';
        $config = [
            'api' => $root . 'api/column_layout.php',
            'csrf' => $csrf,
            'listKey' => $listKey,
            'entity' => $entity,
            'catalog' => $catalog,
            'layouts' => $layouts === [] ? new stdClass() : $layouts,
        ];
        $json = json_encode(
            $config,
            JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
        );
        if ($json === false) {
            return '';
        }
        $rootEsc = htmlspecialchars($root, ENT_QUOTES, 'UTF-8');
        return '<link rel="stylesheet" href="' . $rootEsc . 'assets/css/column_layout.css?v=col4">'
            . '<script>window.CRM_COLUMN_LAYOUT=' . $json . ';</script>'
            . '<script src="' . $rootEsc . 'assets/js/column_layout.js?v=col4"></script>';
    } catch (Throwable $e) {
        return '';
    }
}
