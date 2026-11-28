<?php
/**
 * Patch: Bearbeiter in allen Belegen auf "Semsudin Zjajo" setzen.
 *
 * Betroffene Tabellen (falls vorhanden):
 * - offers.user_id
 * - orders.user_id
 * - invoices.user_id
 * - credit_notes.user_id
 * - purchase_orders.user_id
 *
 * Nutzung (CLI):
 *   php patch_set_bearbeiter_semsudin_zjajo.php --dry-run=1
 *   php patch_set_bearbeiter_semsudin_zjajo.php --dry-run=0
 *
 * Nutzung (Web):
 *   /patch_set_bearbeiter_semsudin_zjajo.php?dry-run=1
 *   /patch_set_bearbeiter_semsudin_zjajo.php?dry-run=0
 */

require_once __DIR__ . '/db/database.php';

function isCliMode(): bool {
    return php_sapi_name() === 'cli';
}

function outLine(string $message): void {
    if (isCliMode()) {
        echo $message . PHP_EOL;
        return;
    }
    echo htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . "<br>\n";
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

try {
    initDatabase();
    $db = db();

    $dryRunRaw = requestValue('dry-run', '1');
    $dryRun = !in_array(strtolower((string)$dryRunRaw), ['0', 'false', 'no'], true);
    outLine('Patch gestartet (' . ($dryRun ? 'DRY-RUN' : 'APPLY') . ')');

    $user = $db->fetchOne(
        "SELECT id, first_name, last_name
         FROM users
         WHERE first_name = ? AND last_name = ?
         ORDER BY is_active DESC, id ASC
         LIMIT 1",
        ['Semsudin', 'Zjajo']
    );

    if (!$user) {
        throw new RuntimeException('Benutzer "Semsudin Zjajo" wurde nicht gefunden.');
    }

    $targetUserId = (int)$user['id'];
    outLine('Gefundener Bearbeiter: ID ' . $targetUserId . ' (' . $user['first_name'] . ' ' . $user['last_name'] . ')');

    $targets = [
        ['table' => 'offers', 'label' => 'Angebote'],
        ['table' => 'orders', 'label' => 'Aufträge'],
        ['table' => 'invoices', 'label' => 'Rechnungen'],
        ['table' => 'credit_notes', 'label' => 'Gutschriften'],
        ['table' => 'purchase_orders', 'label' => 'Bestellungen'],
    ];

    $stats = [];
    $totalRowsToUpdate = 0;

    foreach ($targets as $t) {
        $table = $t['table'];
        $label = $t['label'];

        if (!$db->tableExists($table) || !$db->columnExists($table, 'user_id')) {
            $stats[] = ['table' => $table, 'label' => $label, 'exists' => false, 'count' => 0];
            continue;
        }

        $row = $db->fetchOne(
            "SELECT COUNT(*) AS c FROM {$table} WHERE (user_id IS NULL OR user_id <> ?)",
            [$targetUserId]
        );
        $count = (int)($row['c'] ?? 0);
        $totalRowsToUpdate += $count;

        $stats[] = ['table' => $table, 'label' => $label, 'exists' => true, 'count' => $count];
    }

    foreach ($stats as $s) {
        if (!$s['exists']) {
            outLine('- ' . $s['label'] . ' (' . $s['table'] . '): übersprungen (Tabelle/Spalte nicht vorhanden)');
            continue;
        }
        outLine('- ' . $s['label'] . ' (' . $s['table'] . '): ' . $s['count'] . ' Datensätze zu ändern');
    }

    if ($totalRowsToUpdate === 0) {
        outLine('Keine Änderungen erforderlich. Alle betroffenen Belege haben bereits den gewünschten Bearbeiter.');
        exit(0);
    }

    if ($dryRun) {
        outLine('Dry-Run beendet. Keine Daten wurden geändert.');
        exit(0);
    }

    $db->beginTransaction();
    try {
        foreach ($stats as $s) {
            if (!$s['exists'] || $s['count'] === 0) {
                continue;
            }
            $db->query(
                "UPDATE {$s['table']} SET user_id = ? WHERE (user_id IS NULL OR user_id <> ?)",
                [$targetUserId, $targetUserId]
            );
        }
        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollback();
        }
        throw $e;
    }

    outLine('Patch erfolgreich angewendet. Geänderte Datensätze gesamt: ' . $totalRowsToUpdate);
    exit(0);
} catch (Throwable $e) {
    if (isCliMode()) {
        fwrite(STDERR, 'FEHLER: ' . $e->getMessage() . PHP_EOL);
    } else {
        http_response_code(400);
        echo '<strong>FEHLER:</strong> ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . "<br>\n";
    }
    exit(1);
}

