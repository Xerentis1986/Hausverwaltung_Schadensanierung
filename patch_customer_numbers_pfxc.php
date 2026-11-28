<?php
/**
 * Patch: Kundennummern von PFX-C... auf 2000... umstellen.
 *
 * Beispiel:
 *   PFX-C18 -> 200018
 *
 * Nutzung (CLI):
 *   php patch_customer_numbers_pfxc.php --dry-run=1
 *   php patch_customer_numbers_pfxc.php --dry-run=0
 *
 * Nutzung (Web):
 *   /patch_customer_numbers_pfxc.php?dry-run=1
 *   /patch_customer_numbers_pfxc.php?dry-run=0
 */

require_once __DIR__ . '/db/database.php';

function isCli(): bool {
    return php_sapi_name() === 'cli';
}

function outputLine(string $message): void {
    if (isCli()) {
        echo $message . PHP_EOL;
        return;
    }
    echo htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . "<br>\n";
}

function getArg(array $argv, string $name, $default = null) {
    foreach ($argv as $arg) {
        if (strpos($arg, '--' . $name . '=') === 0) {
            return substr($arg, strlen($name) + 3);
        }
    }
    return $default;
}

function requestValue(string $name, $default = null) {
    if (isCli()) {
        global $argv;
        return getArg($argv ?? [], $name, $default);
    }
    return $_GET[$name] ?? $_POST[$name] ?? $default;
}

function mapCustomerNumber(string $customerNumber): ?string {
    if (!preg_match('/^PFX-C(\d+)$/', $customerNumber, $m)) {
        return null;
    }
    return '2000' . $m[1];
}

try {
    initDatabase();
    $db = db();

    $dryRunRaw = requestValue('dry-run', '1');
    $dryRun = !in_array(strtolower((string) $dryRunRaw), ['0', 'false', 'no'], true);

    outputLine('Patch gestartet (' . ($dryRun ? 'DRY-RUN' : 'APPLY') . ')');

    $rows = $db->fetchAll(
        "SELECT id, customer_number
         FROM customers
         WHERE customer_number REGEXP '^PFX-C[0-9]+$'
         ORDER BY id ASC"
    );

    if (empty($rows)) {
        outputLine('Keine passenden Kundennummern gefunden.');
        exit(0);
    }

    $plannedUpdates = [];
    foreach ($rows as $row) {
        $id = (int) $row['id'];
        $oldNumber = (string) $row['customer_number'];
        $newNumber = mapCustomerNumber($oldNumber);
        if ($newNumber === null) {
            continue;
        }
        $plannedUpdates[] = [
            'id' => $id,
            'old' => $oldNumber,
            'new' => $newNumber,
        ];
    }

    if (empty($plannedUpdates)) {
        outputLine('Keine umstellbaren Datensätze vorhanden.');
        exit(0);
    }

    $newToIds = [];
    foreach ($plannedUpdates as $u) {
        $newToIds[$u['new']][] = $u['id'];
    }
    foreach ($newToIds as $newNumber => $ids) {
        if (count($ids) > 1) {
            throw new RuntimeException(
                "Kollision im Patch: Ziel-Kundennummer {$newNumber} würde mehrfach vergeben (" . implode(', ', $ids) . ")."
            );
        }
    }

    foreach ($plannedUpdates as $u) {
        $existing = $db->fetchOne(
            'SELECT id FROM customers WHERE customer_number = ? AND id <> ? LIMIT 1',
            [$u['new'], $u['id']]
        );
        if ($existing) {
            throw new RuntimeException(
                "Kollision mit bestehender Kundennummer: {$u['old']} -> {$u['new']} (existiert bereits bei ID " . (int) $existing['id'] . ")."
            );
        }
    }

    outputLine('Gefundene Umstellungen: ' . count($plannedUpdates));
    foreach ($plannedUpdates as $u) {
        outputLine('  - ID ' . $u['id'] . ': ' . $u['old'] . ' -> ' . $u['new']);
    }

    if ($dryRun) {
        outputLine('Dry-Run beendet. Keine Daten wurden geändert.');
        exit(0);
    }

    $db->beginTransaction();
    try {
        foreach ($plannedUpdates as $u) {
            $db->update('customers', ['customer_number' => $u['new']], 'id = ?', [$u['id']]);
        }
        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollback();
        }
        throw $e;
    }

    outputLine('Patch erfolgreich angewendet.');
    exit(0);
} catch (Throwable $e) {
    if (isCli()) {
        fwrite(STDERR, 'FEHLER: ' . $e->getMessage() . PHP_EOL);
    } else {
        http_response_code(400);
        echo '<strong>FEHLER:</strong> ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . "<br>\n";
    }
    exit(1);
}

