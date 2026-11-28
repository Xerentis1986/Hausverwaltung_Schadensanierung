<?php
/**
 * Patch: Zahlungsbedingungen bei allen Belegen auf "7 Tage netto" setzen.
 *
 * Betroffene Belegtabellen:
 * - offers
 * - orders
 * - invoices
 *
 * Verhalten:
 * - Sucht/erstellt eine Zahlungsbedingung mit 7 Tagen netto (ohne Skonto).
 * - Setzt payment_term_id in allen Belegen auf diese Bedingung.
 * - Aktualisiert bei Rechnungen zusätzlich due_date = invoice_date + 7 Tage.
 *
 * Nutzung (CLI):
 *   php patch_set_all_documents_payment_term_7_days_net.php --dry-run=1
 *   php patch_set_all_documents_payment_term_7_days_net.php --dry-run=0
 *
 * Nutzung (Web):
 *   /patch_set_all_documents_payment_term_7_days_net.php?dry-run=1
 *   /patch_set_all_documents_payment_term_7_days_net.php?dry-run=0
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
    $dryRun = !in_array(strtolower((string) $dryRunRaw), ['0', 'false', 'no'], true);

    outLine('Patch gestartet (' . ($dryRun ? 'DRY-RUN' : 'APPLY') . ')');

    if (!$db->tableExists('payment_terms')) {
        throw new RuntimeException('Tabelle payment_terms existiert nicht.');
    }

    $term = $db->fetchOne(
        "SELECT id, name, days, discount_days, discount_percent, is_active
         FROM payment_terms
         WHERE days = 7
           AND COALESCE(discount_days, 0) = 0
           AND COALESCE(discount_percent, 0) = 0
         ORDER BY is_active DESC, id ASC
         LIMIT 1"
    );

    $termId = null;
    $createdTerm = false;

    if ($term) {
        $termId = (int) $term['id'];
        outLine('Verwende vorhandene Zahlungsbedingung: ID ' . $termId . ' (' . ($term['name'] ?? '7 Tage netto') . ')');
    } else {
        if ($dryRun) {
            outLine('Keine passende Zahlungsbedingung gefunden. Würde neu anlegen: "7 Tage netto".');
            $termId = -1;
        } else {
            $termId = (int) $db->insert('payment_terms', [
                'name' => '7 Tage netto',
                'days' => 7,
                'discount_days' => 0,
                'discount_percent' => 0,
                'is_default' => 0,
                'is_active' => 1,
            ]);
            $createdTerm = true;
            outLine('Neue Zahlungsbedingung angelegt: ID ' . $termId . ' (7 Tage netto)');
        }
    }

    $tables = [
        'offers' => ['dateCol' => 'created_at', 'updateDueDate' => false],
        'orders' => ['dateCol' => 'order_date', 'updateDueDate' => false],
        'invoices' => ['dateCol' => 'invoice_date', 'updateDueDate' => true],
    ];

    foreach ($tables as $table => $cfg) {
        if (!$db->tableExists($table) || !$db->columnExists($table, 'payment_term_id')) {
            outLine("Übersprungen: {$table}.payment_term_id fehlt.");
            continue;
        }

        $count = (int) ($db->fetchOne("SELECT COUNT(*) AS c FROM {$table}")['c'] ?? 0);
        outLine("{$table}: Datensätze gesamt = {$count}");

        if ($count === 0) {
            continue;
        }

        if ($dryRun) {
            outLine("  -> Würde payment_term_id auf {$termId} setzen.");
            if ($cfg['updateDueDate'] && $db->columnExists($table, 'due_date') && $db->columnExists($table, $cfg['dateCol'])) {
                outLine("  -> Würde due_date auf {$cfg['dateCol']} + 7 Tage setzen.");
            }
            continue;
        }

        $db->query("UPDATE {$table} SET payment_term_id = ?", [$termId]);
        outLine("  -> payment_term_id gesetzt.");

        if ($cfg['updateDueDate'] && $db->columnExists($table, 'due_date') && $db->columnExists($table, $cfg['dateCol'])) {
            $db->query(
                "UPDATE {$table}
                 SET due_date = DATE_ADD(COALESCE({$cfg['dateCol']}, CURDATE()), INTERVAL 7 DAY)"
            );
            outLine("  -> due_date aktualisiert (+7 Tage ab {$cfg['dateCol']}).");
        }
    }

    if ($dryRun) {
        outLine('Dry-Run beendet. Keine Daten wurden geändert.');
        exit(0);
    }

    outLine('Patch erfolgreich angewendet.' . ($createdTerm ? ' (inkl. neuer Zahlungsbedingung)' : ''));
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

