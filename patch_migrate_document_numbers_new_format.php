<?php
/**
 * Patch: Bestehende Belegnummern auf neues Format umstellen.
 *
 * Ziel-Format:
 *   RECHNUNG-YYYY/NNNNNN
 *   ANGEBOT-YYYY/NNNNNN
 *   AUFTRAG-YYYY/NNNNNN
 *
 * Unterstützt Altformate wie:
 *   RE-2026-45
 *   RECHNUNG-2026/0045
 *   2026/000090
 *   90
 *
 * Bei Kollisionen wird automatisch die nächste freie Nummer im jeweiligen Jahr gewählt.
 *
 * Nutzung (CLI):
 *   php patch_migrate_document_numbers_new_format.php --dry-run=1
 *   php patch_migrate_document_numbers_new_format.php --dry-run=0
 *
 * Nutzung (Web):
 *   /patch_migrate_document_numbers_new_format.php?dry-run=1
 *   /patch_migrate_document_numbers_new_format.php?dry-run=0
 */

require_once __DIR__ . '/db/database.php';
require_once __DIR__ . '/modules/settings/settings.class.php';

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

function normalizePrefix(string $prefix, string $fallback): string {
    $clean = preg_replace('/[^A-Za-z0-9]/', '', trim($prefix));
    return $clean !== '' ? $clean : $fallback;
}

function composeNumber(string $prefix, int $year, int $seq): string {
    return $prefix . '-' . $year . '/' . str_pad((string) $seq, 6, '0', STR_PAD_LEFT);
}

/**
 * Liefert [year, seq] oder null.
 */
function extractYearSeq(string $rawNumber, string $createdAt): ?array {
    $raw = trim($rawNumber);
    if ($raw === '') {
        return null;
    }

    // ...-YYYY/NNN oder ...-YYYY-NNN
    if (preg_match('/(?:^|[^0-9])(\d{4})[\/-](\d{1,10})$/', $raw, $m)) {
        return [(int) $m[1], max(1, (int) $m[2])];
    }

    // YYYY/NNN (ohne Prefix)
    if (preg_match('/^(\d{4})\/(\d{1,10})$/', $raw, $m)) {
        return [(int) $m[1], max(1, (int) $m[2])];
    }

    // Nur numerisch: Jahr aus created_at ableiten
    if (preg_match('/^\d+$/', $raw)) {
        $ts = strtotime($createdAt);
        if ($ts === false) {
            return null;
        }
        return [(int) date('Y', $ts), max(1, (int) $raw)];
    }

    return null;
}

function ensureUniqueNumber(string $prefix, int $year, int $startSeq, array &$occupied): string {
    $seq = max(1, $startSeq);
    while (true) {
        $candidate = composeNumber($prefix, $year, $seq);
        if (empty($occupied[$candidate])) {
            $occupied[$candidate] = true;
            return $candidate;
        }
        $seq++;
    }
}

try {
    initDatabase();
    $db = db();

    $dryRunRaw = requestValue('dry-run', '1');
    $dryRun = !in_array(strtolower((string) $dryRunRaw), ['0', 'false', 'no'], true);

    outLine('Patch gestartet (' . ($dryRun ? 'DRY-RUN' : 'APPLY') . ')');

    $types = [
        'invoice' => [
            'label' => 'Rechnungen',
            'table' => 'invoices',
            'idCol' => 'id',
            'numCol' => 'invoice_number',
            'dateCol' => 'created_at',
            'prefixKey' => 'invoice_prefix',
            'nextKey' => 'invoice_next_number',
            'defaultPrefix' => 'RECHNUNG',
        ],
        'offer' => [
            'label' => 'Angebote',
            'table' => 'offers',
            'idCol' => 'id',
            'numCol' => 'offer_number',
            'dateCol' => 'created_at',
            'prefixKey' => 'offer_prefix',
            'nextKey' => 'offer_next_number',
            'defaultPrefix' => 'ANGEBOT',
        ],
        'order' => [
            'label' => 'Aufträge',
            'table' => 'orders',
            'idCol' => 'id',
            'numCol' => 'order_number',
            'dateCol' => 'created_at',
            'prefixKey' => 'order_prefix',
            'nextKey' => 'order_next_number',
            'defaultPrefix' => 'AUFTRAG',
        ],
    ];

    $allUpdates = [];
    $nextByTypeCurrentYear = [];
    $currentYear = (int) date('Y');

    foreach ($types as $typeKey => $cfg) {
        $prefix = normalizePrefix(
            (string) Settings::get($cfg['prefixKey'], $cfg['defaultPrefix']),
            $cfg['defaultPrefix']
        );

        $rows = $db->fetchAll(
            "SELECT `{$cfg['idCol']}` AS id, `{$cfg['numCol']}` AS num, `{$cfg['dateCol']}` AS created_at
             FROM `{$cfg['table']}`
             ORDER BY `{$cfg['idCol']}` ASC"
        );

        if (empty($rows)) {
            outLine($cfg['label'] . ': keine Datensätze gefunden.');
            continue;
        }

        $occupied = [];
        $planned = [];
        $skipped = 0;
        $maxSeqCurrentYear = 0;

        // Vorbelegung belegter Zielnummern aus bereits korrekt formatierten Nummern
        foreach ($rows as $row) {
            $num = trim((string) ($row['num'] ?? ''));
            if (preg_match('/^' . preg_quote($prefix, '/') . '-(\d{4})\/(\d{6})$/', $num, $m)) {
                $occupied[$num] = true;
                $yr = (int) $m[1];
                $sq = (int) $m[2];
                if ($yr === $currentYear && $sq > $maxSeqCurrentYear) {
                    $maxSeqCurrentYear = $sq;
                }
            }
        }

        foreach ($rows as $row) {
            $id = (int) $row['id'];
            $oldNumber = trim((string) ($row['num'] ?? ''));
            $createdAt = (string) ($row['created_at'] ?? '');

            $parsed = extractYearSeq($oldNumber, $createdAt);
            if ($parsed === null) {
                $skipped++;
                continue;
            }

            $year = (int) $parsed[0];
            $seq = (int) $parsed[1];
            $preferred = composeNumber($prefix, $year, $seq);

            if ($preferred === $oldNumber) {
                // Bereits korrekt und schon als belegt markiert
                continue;
            }

            // Eigene alte Nummer aus occupied entfernen, falls sie dort liegt
            if (isset($occupied[$oldNumber])) {
                unset($occupied[$oldNumber]);
            }

            $newNumber = ensureUniqueNumber($prefix, $year, $seq, $occupied);
            $planned[] = [
                'type' => $typeKey,
                'table' => $cfg['table'],
                'numCol' => $cfg['numCol'],
                'id' => $id,
                'old' => $oldNumber,
                'new' => $newNumber,
                'year' => $year,
            ];

            if ($year === $currentYear) {
                $newSeq = (int) substr($newNumber, -6);
                if ($newSeq > $maxSeqCurrentYear) {
                    $maxSeqCurrentYear = $newSeq;
                }
            }
        }

        outLine($cfg['label'] . ': gefundene Umstellungen = ' . count($planned) . ', übersprungen = ' . $skipped);
        foreach ($planned as $p) {
            outLine('  - ID ' . $p['id'] . ': ' . $p['old'] . ' -> ' . $p['new']);
        }

        $allUpdates = array_merge($allUpdates, $planned);
        $nextByTypeCurrentYear[$typeKey] = $maxSeqCurrentYear + 1;
    }

    if (empty($allUpdates)) {
        outLine('Keine umstellbaren Belegnummern gefunden.');
        exit(0);
    }

    if ($dryRun) {
        outLine('Dry-Run beendet. Keine Daten wurden geändert.');
        exit(0);
    }

    $db->beginTransaction();
    try {
        foreach ($allUpdates as $u) {
            $db->update($u['table'], [$u['numCol'] => $u['new']], 'id = ?', [$u['id']]);
        }

        // Nächste Nummern auf "letzte vergebene + 1" für das aktuelle Jahr setzen
        if (isset($nextByTypeCurrentYear['invoice'])) {
            Settings::set('invoice_next_number', (string) max(1, (int) $nextByTypeCurrentYear['invoice']));
        }
        if (isset($nextByTypeCurrentYear['offer'])) {
            Settings::set('offer_next_number', (string) max(1, (int) $nextByTypeCurrentYear['offer']));
        }
        if (isset($nextByTypeCurrentYear['order'])) {
            Settings::set('order_next_number', (string) max(1, (int) $nextByTypeCurrentYear['order']));
        }

        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollback();
        }
        throw $e;
    }

    outLine('Patch erfolgreich angewendet.');
    outLine('Hinweis: Nächste Nummern (Rechnung/Angebot/Auftrag) wurden für das aktuelle Jahr aktualisiert.');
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

