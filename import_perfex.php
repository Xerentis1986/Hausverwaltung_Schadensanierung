<?php
/**
 * Perfex CRM Import (Phase 1: Kunden, Kontakte, Projekte)
 *
 * Nutzung (CLI):
 *   php import_perfex.php --dump="C:/Pfad/backup.sql" --dry-run=1
 *   php import_perfex.php --dump="C:/Pfad/backup.sql" --dry-run=0
 *
 * Nutzung (WEB, nur mit Key):
 *   /import_perfex.php?key=DEIN_KEY&dump=/absoluter/server/pfad/backup.sql&dry-run=1
 */

require_once __DIR__ . '/db/database.php';
require_once __DIR__ . '/modules/auth.php';

function isCliMode(): bool {
    return php_sapi_name() === 'cli';
}

function out(string $msg): void {
    if (isCliMode()) {
        echo $msg;
    } else {
        echo htmlspecialchars($msg) . "<br>\n";
    }
}

function outError(string $msg, int $statusCode = 500): void {
    if (isCliMode()) {
        fwrite(STDERR, $msg);
    } else {
        http_response_code($statusCode);
        echo '<strong>FEHLER:</strong> ' . htmlspecialchars($msg) . "<br>\n";
    }
}

function argValue(array $argv, string $name, $default = null) {
    foreach ($argv as $arg) {
        if (strpos($arg, '--' . $name . '=') === 0) {
            return substr($arg, strlen($name) + 3);
        }
    }
    return $default;
}

function requestValue(string $name, $default = null) {
    if (isCliMode()) {
        global $argv;
        return argValue($argv ?? [], $name, $default);
    }
    return $_GET[$name] ?? $_POST[$name] ?? $default;
}

function loadWebConfig(): array {
    $cfgPath = __DIR__ . '/config/import_perfex_web.php';
    if (!file_exists($cfgPath)) {
        return [];
    }
    $cfg = require $cfgPath;
    return is_array($cfg) ? $cfg : [];
}

function ensureWebAccessAuthorized(array $cfg): void {
    if (isCliMode()) {
        return;
    }
    if (class_exists('Auth') && Auth::isLoggedIn() && Auth::isAdmin()) {
        return;
    }
    $expectedKey = trim((string)($cfg['key'] ?? ''));
    if ($expectedKey === '') {
        throw new RuntimeException(
            'Web-Import ist noch nicht freigeschaltet. Bitte config/import_perfex_web.php anlegen (siehe import_perfex_web.example.php).'
        );
    }
    $provided = trim((string) requestValue('key', ''));
    if (!hash_equals($expectedKey, $provided)) {
        throw new RuntimeException('Ungültiger oder fehlender Import-Key.');
    }
}

function toNull($v) {
    if ($v === null) {
        return null;
    }
    $s = trim((string) $v);
    if ($s === '' || $s === 'NULL' || $s === '0000-00-00' || $s === '0000-00-00 00:00:00') {
        return null;
    }
    return $s;
}

function mapPerfexStatusToLocalProject($status) {
    $s = (int) $status;
    switch ($s) {
        case 1:
            return 'planning';
        case 2:
            return 'active';
        case 3:
            return 'on_hold';
        case 4:
            return 'completed';
        case 5:
            return 'cancelled';
        default:
            return 'active';
    }
}

function mapPerfexClientActiveToLocalStatus($active) {
    return ((int) $active) === 1 ? 'active' : 'inactive';
}

function mapPerfexCountryIdToName($countryId) {
    $id = (int) $countryId;
    if ($id === 15) {
        return 'Österreich';
    }
    if ($id === 0) {
        return 'Österreich';
    }
    return 'Deutschland';
}

function ensureImportTables() {
    $db = db();
    $db->query(
        "CREATE TABLE IF NOT EXISTS import_perfex_map (
            id INT AUTO_INCREMENT PRIMARY KEY,
            entity_type VARCHAR(50) NOT NULL,
            perfex_id INT NOT NULL,
            local_id INT NOT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_entity_perfex (entity_type, perfex_id),
            KEY idx_entity_local (entity_type, local_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
}

function statementTargetsAllowedTable(string $sql, array $allowedTables): bool {
    $patterns = [
        '/^DROP\s+TABLE\s+IF\s+EXISTS\s+`?([a-zA-Z0-9_]+)`?/i',
        '/^CREATE\s+TABLE\s+`?([a-zA-Z0-9_]+)`?/i',
        '/^INSERT\s+INTO\s+`?([a-zA-Z0-9_]+)`?/i',
    ];
    foreach ($patterns as $pattern) {
        if (preg_match($pattern, $sql, $m)) {
            return in_array(strtolower($m[1]), $allowedTables, true);
        }
    }
    return false;
}

function executeFilteredDumpStatements(string $dumpPath, array $allowedTables, bool $dryRun) {
    $db = db();
    $handle = fopen($dumpPath, 'r');
    if (!$handle) {
        throw new RuntimeException('Dump-Datei konnte nicht geöffnet werden.');
    }

    $stmt = '';
    $inString = false;
    $escaped = false;
    $executed = 0;
    $skipped = 0;

    while (($line = fgets($handle)) !== false) {
        $trimmed = ltrim($line);
        if (!$inString && ($trimmed === '' || strpos($trimmed, '--') === 0 || strpos($trimmed, '#') === 0)) {
            continue;
        }
        $stmt .= $line;
        $len = strlen($line);
        for ($i = 0; $i < $len; $i++) {
            $ch = $line[$i];
            if ($inString) {
                if ($escaped) {
                    $escaped = false;
                } elseif ($ch === '\\') {
                    $escaped = true;
                } elseif ($ch === "'") {
                    $inString = false;
                }
                continue;
            }
            if ($ch === "'") {
                $inString = true;
                continue;
            }
            if ($ch === ';') {
                $sql = trim($stmt);
                $stmt = '';
                if ($sql === '') {
                    continue;
                }
                if (statementTargetsAllowedTable($sql, $allowedTables)) {
                    if (!$dryRun) {
                        $db->query($sql);
                    }
                    $executed++;
                } else {
                    $skipped++;
                }
            }
        }
    }
    fclose($handle);

    return ['executed' => $executed, 'skipped' => $skipped];
}

function getMappedLocalId(string $entityType, int $perfexId): ?int {
    $r = db()->fetchOne(
        'SELECT local_id FROM import_perfex_map WHERE entity_type = ? AND perfex_id = ?',
        [$entityType, $perfexId]
    );
    return $r ? (int) $r['local_id'] : null;
}

function upsertMap(string $entityType, int $perfexId, int $localId, bool $dryRun) {
    if ($dryRun) {
        return;
    }
    $db = db();
    $existing = $db->fetchOne(
        'SELECT id FROM import_perfex_map WHERE entity_type = ? AND perfex_id = ?',
        [$entityType, $perfexId]
    );
    if ($existing) {
        $db->update('import_perfex_map', ['local_id' => $localId], 'id = ?', [(int) $existing['id']]);
        return;
    }
    $db->insert('import_perfex_map', [
        'entity_type' => $entityType,
        'perfex_id' => $perfexId,
        'local_id' => $localId,
    ]);
}

function importCustomers(bool $dryRun): array {
    $db = db();
    $rows = $db->fetchAll('SELECT * FROM tblclients ORDER BY userid ASC');
    $stats = ['total' => count($rows), 'created' => 0, 'mapped' => 0, 'skipped' => 0];

    foreach ($rows as $r) {
        $perfexId = (int) ($r['userid'] ?? 0);
        if ($perfexId <= 0) {
            $stats['skipped']++;
            continue;
        }

        $mapped = getMappedLocalId('customer', $perfexId);
        if ($mapped !== null) {
            $stats['mapped']++;
            continue;
        }

        $customerNumber = 'PFX-C' . $perfexId;
        $existingByNumber = $db->fetchOne('SELECT id FROM customers WHERE customer_number = ?', [$customerNumber]);
        if ($existingByNumber) {
            upsertMap('customer', $perfexId, (int) $existingByNumber['id'], $dryRun);
            $stats['mapped']++;
            continue;
        }

        $data = [
            'customer_number' => $customerNumber,
            'company_name' => toNull($r['company']) ?? ('Perfex Kunde #' . $perfexId),
            'email' => toNull($r['email_secondary']),
            'phone' => toNull($r['phonenumber']),
            'website' => toNull($r['website']),
            'vat_id' => toNull($r['vat']),
            'street' => toNull($r['address']),
            'zip_code' => toNull($r['zip']),
            'city' => toNull($r['city']),
            'country' => mapPerfexCountryIdToName($r['country'] ?? 0),
            'billing_street' => toNull($r['billing_street']) ?? toNull($r['address']),
            'billing_zip_code' => toNull($r['billing_zip']) ?? toNull($r['zip']),
            'billing_city' => toNull($r['billing_city']) ?? toNull($r['city']),
            'billing_country' => mapPerfexCountryIdToName($r['billing_country'] ?? ($r['country'] ?? 0)),
            'notes' => null,
            'status' => mapPerfexClientActiveToLocalStatus($r['active'] ?? 1),
            'created_at' => toNull($r['datecreated']) ?? date('Y-m-d H:i:s'),
        ];

        if (!$dryRun) {
            $newId = (int) $db->insert('customers', $data);
            upsertMap('customer', $perfexId, $newId, false);
        }
        $stats['created']++;
    }

    return $stats;
}

function importCustomerContacts(bool $dryRun): array {
    $db = db();
    $rows = $db->fetchAll('SELECT * FROM tblcontacts ORDER BY id ASC');
    $stats = ['total' => count($rows), 'created' => 0, 'mapped' => 0, 'skipped' => 0];

    foreach ($rows as $r) {
        $perfexId = (int) ($r['id'] ?? 0);
        $perfexCustomerId = 0;
        foreach (['userid', 'user_id', 'clientid', 'customer_id', 'client_id'] as $k) {
            if (!array_key_exists($k, $r)) {
                continue;
            }
            $perfexCustomerId = (int) $r[$k];
            if ($perfexCustomerId > 0) {
                break;
            }
        }
        if ($perfexId <= 0 || $perfexCustomerId <= 0) {
            $stats['skipped']++;
            continue;
        }

        $mapped = getMappedLocalId('contact', $perfexId);
        if ($mapped !== null) {
            $stats['mapped']++;
            continue;
        }

        $localCustomerId = getMappedLocalId('customer', $perfexCustomerId);
        if ($localCustomerId === null) {
            $stats['skipped']++;
            continue;
        }

        $data = [
            'customer_id' => $localCustomerId,
            'first_name' => toNull($r['firstname']) ?? 'Kontakt',
            'last_name' => toNull($r['lastname']) ?? '',
            'email' => toNull($r['email']),
            'phone' => toNull($r['phonenumber']),
            'position' => toNull($r['title']),
            'is_main_contact' => ((int) ($r['is_primary'] ?? 0)) === 1 ? 1 : 0,
            'created_at' => toNull($r['datecreated']) ?? date('Y-m-d H:i:s'),
        ];

        if (!$dryRun) {
            $newId = (int) $db->insert('customer_contacts', $data);
            upsertMap('contact', $perfexId, $newId, false);
        }
        $stats['created']++;
    }

    return $stats;
}

function importProjects(bool $dryRun): array {
    $db = db();
    $rows = $db->fetchAll('SELECT * FROM tblprojects ORDER BY id ASC');
    $stats = ['total' => count($rows), 'created' => 0, 'mapped' => 0, 'skipped' => 0];

    foreach ($rows as $r) {
        $perfexId = (int) ($r['id'] ?? 0);
        $perfexCustomerId = (int) ($r['clientid'] ?? 0);
        if ($perfexId <= 0 || $perfexCustomerId <= 0) {
            $stats['skipped']++;
            continue;
        }

        $mapped = getMappedLocalId('project', $perfexId);
        if ($mapped !== null) {
            $stats['mapped']++;
            continue;
        }

        $localCustomerId = getMappedLocalId('customer', $perfexCustomerId);
        if ($localCustomerId === null) {
            $stats['skipped']++;
            continue;
        }

        $projectNumber = 'PFX-P' . $perfexId;
        $existingByNumber = $db->fetchOne('SELECT id FROM projects WHERE project_number = ?', [$projectNumber]);
        if ($existingByNumber) {
            upsertMap('project', $perfexId, (int) $existingByNumber['id'], $dryRun);
            $stats['mapped']++;
            continue;
        }

        $data = [
            'project_number' => $projectNumber,
            'customer_id' => $localCustomerId,
            'name' => toNull($r['name']) ?? ('Perfex Projekt #' . $perfexId),
            'description' => toNull($r['description']),
            'status' => mapPerfexStatusToLocalProject($r['status'] ?? 0),
            'start_date' => toNull($r['start_date']),
            'end_date' => toNull($r['deadline']),
            'planned_hours' => (float) ($r['estimated_hours'] ?? 0),
            'budget' => (float) ($r['project_cost'] ?? 0),
            'hourly_rate' => (float) ($r['project_rate_per_hour'] ?? 0),
            'notes' => null,
            'created_at' => toNull($r['project_created']) ?? date('Y-m-d H:i:s'),
        ];

        if (!$dryRun) {
            $newId = (int) $db->insert('projects', $data);
            upsertMap('project', $perfexId, $newId, false);
        }
        $stats['created']++;
    }

    return $stats;
}

function printStats(string $title, array $stats) {
    out("\n" . $title . ":\n");
    foreach ($stats as $k => $v) {
        out("  - " . $k . ": " . $v . "\n");
    }
}

try {
    $webCfg = loadWebConfig();
    ensureWebAccessAuthorized($webCfg);

    $dumpPath = trim((string) requestValue('dump', $webCfg['default_dump_path'] ?? ''));
    if ($dumpPath === '') {
        throw new InvalidArgumentException('Bitte dump-Pfad angeben (--dump=... oder ?dump=...).');
    }
    if (!is_file($dumpPath) || !is_readable($dumpPath)) {
        throw new RuntimeException('Dump-Datei nicht gefunden oder nicht lesbar: ' . $dumpPath);
    }

    $dryRunRaw = requestValue('dry-run', '1');
    $dryRun = !in_array(strtolower((string) $dryRunRaw), ['0', 'false', 'no'], true);

    if (!isCliMode()) {
        echo "<h2>Perfex Import</h2>\n";
    }
    out("Perfex-Import gestartet (" . ($dryRun ? 'DRY-RUN' : 'APPLY') . ")\n");
    out("Dump: " . $dumpPath . "\n");

    initDatabase();
    ensureImportTables();

    $allowedTables = ['tblclients', 'tblcontacts', 'tblprojects'];
    $stageStats = executeFilteredDumpStatements($dumpPath, $allowedTables, $dryRun);
    printStats('Staging aus Dump', $stageStats);

    $db = db();
    if (!$dryRun) {
        $db->beginTransaction();
    }
    try {
        $customerStats = importCustomers($dryRun);
        $contactStats = importCustomerContacts($dryRun);
        $projectStats = importProjects($dryRun);

        if (!$dryRun && $db->inTransaction()) {
            $db->commit();
        }

        printStats('Import Kunden', $customerStats);
        printStats('Import Kontakte', $contactStats);
        printStats('Import Projekte', $projectStats);
    } catch (Throwable $e) {
        if (!$dryRun && $db->inTransaction()) {
            $db->rollBack();
        }
        throw $e;
    }

    out("\nFertig.\n");
    out("Hinweis: Nächste Phase sind Angebote/Rechnungen/Gutschriften inkl. Positionen.\n");
    exit(0);
} catch (Throwable $e) {
    outError($e->getMessage() . "\n", 400);
    exit(1);
}

