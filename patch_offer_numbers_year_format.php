<?php
/**
 * Patch: Angebotsnummern in Jahresformat umstellen.
 *
 * Beispiel:
 *   offer_number = 90, created_at = 2026-...
 *   => 2026/000090
 *
 * Format:
 *   YYYY/NNNNNN
 *
 * Nutzung (CLI):
 *   php patch_offer_numbers_year_format.php --dry-run=1
 *   php patch_offer_numbers_year_format.php --dry-run=0
 *
 * Nutzung (Web):
 *   /patch_offer_numbers_year_format.php?dry-run=1
 *   /patch_offer_numbers_year_format.php?dry-run=0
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

function buildOfferNumber(string $oldNumber, string $createdAt): ?string {
    $trimmed = trim($oldNumber);
    if (!preg_match('/^\d+$/', $trimmed)) {
        return null;
    }

    $ts = strtotime($createdAt);
    if ($ts === false) {
        return null;
    }

    $year = date('Y', $ts);
    $padded = str_pad($trimmed, 6, '0', STR_PAD_LEFT);
    return $year . '/' . $padded;
}

try {
    initDatabase();
    $db = db();

    $dryRunRaw = requestValue('dry-run', '1');
    $dryRun = !in_array(strtolower((string) $dryRunRaw), ['0', 'false', 'no'], true);

    outLine('Patch gestartet (' . ($dryRun ? 'DRY-RUN' : 'APPLY') . ')');

    $rows = $db->fetchAll(
        "SELECT id, offer_number, created_at
         FROM offers
         ORDER BY id ASC"
    );

    if (empty($rows)) {
        outLine('Keine Angebote gefunden.');
        exit(0);
    }

    $plannedUpdates = [];
    $skipped = 0;

    foreach ($rows as $row) {
        $id = (int) $row['id'];
        $oldNumber = (string) ($row['offer_number'] ?? '');
        $createdAt = (string) ($row['created_at'] ?? '');
        $newNumber = buildOfferNumber($oldNumber, $createdAt);

        if ($newNumber === null) {
            $skipped++;
            continue;
        }

        if ($newNumber === $oldNumber) {
            continue;
        }

        $plannedUpdates[] = [
            'id' => $id,
            'old' => $oldNumber,
            'new' => $newNumber,
        ];
    }

    if (empty($plannedUpdates)) {
        outLine('Keine umstellbaren Angebotsnummern gefunden.');
        if ($skipped > 0) {
            outLine('Übersprungen (nicht numerisch oder ungültiges created_at): ' . $skipped);
        }
        exit(0);
    }

    $newToIds = [];
    foreach ($plannedUpdates as $u) {
        $newToIds[$u['new']][] = $u['id'];
    }
    foreach ($newToIds as $newNumber => $ids) {
        if (count($ids) > 1) {
            throw new RuntimeException(
                "Kollision im Patch: Ziel-Angebotsnummer {$newNumber} würde mehrfach vergeben (" . implode(', ', $ids) . ")."
            );
        }
    }

    foreach ($plannedUpdates as $u) {
        $existing = $db->fetchOne(
            'SELECT id FROM offers WHERE offer_number = ? AND id <> ? LIMIT 1',
            [$u['new'], $u['id']]
        );
        if ($existing) {
            throw new RuntimeException(
                "Kollision mit bestehender Angebotsnummer: {$u['old']} -> {$u['new']} (existiert bereits bei ID " . (int) $existing['id'] . ")."
            );
        }
    }

    outLine('Gefundene Umstellungen: ' . count($plannedUpdates));
    foreach ($plannedUpdates as $u) {
        outLine('  - ID ' . $u['id'] . ': ' . $u['old'] . ' -> ' . $u['new']);
    }
    if ($skipped > 0) {
        outLine('Übersprungen (nicht numerisch oder ungültiges created_at): ' . $skipped);
    }

    if ($dryRun) {
        outLine('Dry-Run beendet. Keine Daten wurden geändert.');
        exit(0);
    }

    $db->beginTransaction();
    try {
        foreach ($plannedUpdates as $u) {
            $db->update('offers', ['offer_number' => $u['new']], 'id = ?', [$u['id']]);
        }
        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollback();
        }
        throw $e;
    }

    outLine('Patch erfolgreich angewendet.');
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

