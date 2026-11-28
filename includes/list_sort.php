<?php
/**
 * Server-seitige Listen-Sortierung (Whitelist, SQL-Injection-sicher).
 *
 * Verwendung:
 *   $sort = list_sort_from_request(['number' => 'c.customer_number', ...], 'number', 'desc');
 *   $filters['order_sql'] = $sort['sql'];
 *   // Header: echo list_sort_th('Kunden-Nr.', 'number', $sort, $preserveParams);
 */

/**
 * Sortierung aus GET lesen und gegen Whitelist prüfen.
 *
 * @param array<string,string> $allowedMap key => SQL-Ausdruck (ohne ASC/DESC)
 * @return array{key:string,dir:string,sql:string,param:string,dir_param:string} dir ist ASC|DESC
 */
function list_sort_from_request(
    array $allowedMap,
    string $defaultKey,
    string $defaultDir = 'desc',
    string $sortParam = 'sort',
    string $dirParam = 'dir'
): array {
    if ($allowedMap === []) {
        return ['key' => '', 'dir' => 'DESC', 'sql' => '1', 'param' => $sortParam, 'dir_param' => $dirParam];
    }

    $key = isset($_GET[$sortParam]) ? trim((string)$_GET[$sortParam]) : $defaultKey;
    if (!array_key_exists($key, $allowedMap)) {
        $key = array_key_exists($defaultKey, $allowedMap)
            ? $defaultKey
            : (string)array_key_first($allowedMap);
    }

    $dirSource = isset($_GET[$dirParam]) ? (string)$_GET[$dirParam] : $defaultDir;
    if (!isset($_GET[$sortParam]) && !isset($_GET[$dirParam])) {
        $dirSource = $defaultDir;
    }
    $dir = (strtolower($dirSource) === 'asc') ? 'ASC' : 'DESC';

    $expr = trim((string)$allowedMap[$key]);
    if ($expr === '') {
        $expr = '1';
    }

    return [
        'key' => $key,
        'dir' => $dir,
        'sql' => $expr . ' ' . $dir,
        'param' => $sortParam,
        'dir_param' => $dirParam,
    ];
}

/**
 * ORDER BY-Klausel aus Filtern (bereits whitelist-validiert) oder Default.
 */
function list_sort_order_sql(array $filters, string $defaultSql): string {
    if (!empty($filters['order_sql']) && is_string($filters['order_sql'])) {
        $sql = trim($filters['order_sql']);
        if ($sql !== '') {
            return $sql;
        }
    }
    return $defaultSql;
}

/**
 * Query-Parameter für Pagination/Links (ohne order_sql, leere Werte entfernt).
 *
 * @param array<string,mixed> $base
 * @param array{key?:string,dir?:string}|null $sort
 * @return array<string,mixed>
 */
function list_sort_query_params(array $base = [], ?array $sort = null, bool $resetPage = false): array {
    $params = $base;
    unset($params['order_sql']);
    foreach ($params as $k => $v) {
        if ($v === '' || $v === null || $v === false) {
            unset($params[$k]);
        }
    }
    if ($resetPage) {
        unset($params['page']);
    }
    if ($sort && !empty($sort['key'])) {
        $sortParam = (string)($sort['param'] ?? 'sort');
        $dirParam = (string)($sort['dir_param'] ?? 'dir');
        $params[$sortParam] = $sort['key'];
        $params[$dirParam] = strtolower((string)($sort['dir'] ?? 'desc'));
    }
    return $params;
}

/**
 * Sort-URL mit Toggle (aktive Spalte umschalten, sonst ASC).
 *
 * @param array<string,mixed> $preserveParams bestehende Filter (ohne page)
 */
function list_sort_url(string $columnKey, array $sort, array $preserveParams = []): string {
    $isActive = (($sort['key'] ?? '') === $columnKey);
    if ($isActive) {
        $nextDir = (strtoupper((string)($sort['dir'] ?? 'DESC')) === 'ASC') ? 'desc' : 'asc';
    } else {
        $nextDir = 'asc';
    }
    $params = list_sort_query_params($preserveParams, null, true);
    $sortParam = (string)($sort['param'] ?? 'sort');
    $dirParam = (string)($sort['dir_param'] ?? 'dir');
    $params[$sortParam] = $columnKey;
    $params[$dirParam] = $nextDir;
    return '?' . http_build_query($params);
}

/**
 * CSS-Klassen für sortierbaren Header.
 */
function list_sort_th_classes(string $columnKey, array $sort): string {
    $classes = 'sortable-th';
    if (($sort['key'] ?? '') === $columnKey) {
        $classes .= ' sort-' . strtolower((string)($sort['dir'] ?? 'desc'));
    }
    return $classes;
}

/**
 * HTML für sortierbaren Tabellen-Header (Link).
 *
 * @param array<string,mixed> $preserveParams
 */
function list_sort_th(string $label, string $columnKey, array $sort, array $preserveParams = [], array $attrs = []): string {
    $href = list_sort_url($columnKey, $sort, $preserveParams);
    $classes = list_sort_th_classes($columnKey, $sort);
    $safeKey = htmlspecialchars($columnKey, ENT_QUOTES, 'UTF-8');
    $safeLabel = htmlspecialchars($label, ENT_QUOTES, 'UTF-8');
    $dbField = '';
    $rawField = (string) ($attrs['data-db-field'] ?? '');
    if ($rawField !== '' && preg_match('/^[A-Za-z0-9_]{1,64}$/', $rawField)) {
        $dbField = ' data-db-field="' . htmlspecialchars($rawField, ENT_QUOTES, 'UTF-8') . '"';
    }
    return '<th class="' . htmlspecialchars($classes, ENT_QUOTES, 'UTF-8') . '"'
        . $dbField
        . ' data-column="' . $safeKey . '" data-default-label="' . $safeLabel . '">'
        . '<a class="sortable-th-link" href="' . htmlspecialchars($href, ENT_QUOTES, 'UTF-8') . '" title="Sortieren">'
        . $safeLabel
        . '</a></th>';
}

/**
 * Hidden-Inputs damit Filter-Forms Sortierung behalten.
 */
function list_sort_hidden_inputs(array $sort): string {
    if (empty($sort['key'])) {
        return '';
    }
    $sortParam = (string)($sort['param'] ?? 'sort');
    $dirParam = (string)($sort['dir_param'] ?? 'dir');
    return '<input type="hidden" name="' . htmlspecialchars($sortParam, ENT_QUOTES, 'UTF-8') . '" value="' . htmlspecialchars((string)$sort['key'], ENT_QUOTES, 'UTF-8') . '">'
        . '<input type="hidden" name="' . htmlspecialchars($dirParam, ENT_QUOTES, 'UTF-8') . '" value="' . htmlspecialchars(strtolower((string)($sort['dir'] ?? 'desc')), ENT_QUOTES, 'UTF-8') . '">';
}
