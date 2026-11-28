<?php
/**
 * Patch: Projektnummern von PFX-P... auf nur Nummer umstellen.
 *
 * Beispiel:
 *   PFX-P34 -> 34
 *
 * Nutzung (CLI):
 *   php patch_project_numbers_pfxp.php --dry-run=1
 *   php patch_project_numbers_pfxp.php --dry-run=0
 *
 * Nutzung (Web):
 *   /patch_project_numbers_pfxp.php?dry-run=1
 *   /patch_project_numbers_pfxp.php?dry-run=0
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

function mapProjectNumber(string $projectNumber): ?string {
    if (!preg_match('/^PFX-P(\d+)$/', trim($projectNumber), $m)) {
        return null;
    }
    return $m[1];
}

try {
    initDatabase();
    $db = db();

    $dryRunRaw = requestValue('dry-run', '1');
    $dryRun = !in_array(strtolower((string) $dryRunRaw), ['0', 'false', 'no'], true);

    outLine('Patch gestartet (' . ($dryRun ? 'DRY-RUN' : 'APPLY') . ')');

    $rows = $db->fetchAll(
        "SELECT id, project_number
         FROM projects
         WHERE project_number REGEXP '^PFX-P[0-9]+$'
         ORDER BY id ASC"
    );

    if (empty($rows)) {
        outLine('Keine passenden Projektnummern gefunden.');
        exit(0);
    }

    $plannedUpdates = [];
    foreach ($rows as $row) {
        $id = (int) $row['id'];
        $oldNumber = (string) ($row['project_number'] ?? '');
        $newNumber = mapProjectNumber($oldNumber);
        if ($newNumber === null || $newNumber === $oldNumber) {
            continue;
        }

        $plannedUpdates[] = [
            'id' => $id,
            'old' => $oldNumber,
            'new' => $newNumber,
        ];
    }

    if (empty($plannedUpdates)) {
        outLine('Keine umstellbaren Datensätze vorhanden.');
        exit(0);
    }

    $newToIds = [];
    foreach ($plannedUpdates as $u) {
        $newToIds[$u['new']][] = $u['id'];
    }
    foreach ($newToIds as $newNumber => $ids) {
        if (count($ids) > 1) {
            throw new RuntimeException(
                "Kollision im Patch: Ziel-Projektnummer {$newNumber} würde mehrfach vergeben (" . implode(', ', $ids) . ")."
            );
        }
    }

    foreach ($plannedUpdates as $u) {
        $existing = $db->fetchOne(
            'SELECT id FROM projects WHERE project_number = ? AND id <> ? LIMIT 1',
            [$u['new'], $u['id']]
        );
        if ($existing) {
            throw new RuntimeException(
                "Kollision mit bestehender Projektnummer: {$u['old']} -> {$u['new']} (existiert bereits bei ID " . (int) $existing['id'] . ")."
            );
        }
    }

    outLine('Gefundene Umstellungen: ' . count($plannedUpdates));
    foreach ($plannedUpdates as $u) {
        outLine('  - ID ' . $u['id'] . ': ' . $u['old'] . ' -> ' . $u['new']);
    }

    if ($dryRun) {
        outLine('Dry-Run beendet. Keine Daten wurden geändert.');
        exit(0);
    }

    $db->beginTransaction();
    try {
        foreach ($plannedUpdates as $u) {
            $db->update('projects', ['project_number' => $u['new']], 'id = ?', [$u['id']]);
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

