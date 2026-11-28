<?php
/**
 * Patch: Umlaute in Artikelnamen reparieren
 *
 * Ziel:
 * - Korrigiert typische Mojibake-/Encoding-Fehler wie "MÃ¼ller" -> "Müller"
 * - Standardmäßig nur Feld articles.name
 * - Optional zusätzlich articles.description
 *
 * Aufruf (Browser):
 *   patch_fix_article_umlauts.php?dry_run=1
 *   patch_fix_article_umlauts.php?dry_run=0
 *   patch_fix_article_umlauts.php?dry_run=0&include_description=1
 *
 * Aufruf (CLI):
 *   php patch_fix_article_umlauts.php --dry-run=1
 *   php patch_fix_article_umlauts.php --dry-run=0 --include-description=1
 */

require_once __DIR__ . '/db/database.php';
require_once __DIR__ . '/modules/auth.php';

@set_time_limit(0);
@ini_set('memory_limit', '1024M');

function patchIsCli(): bool {
    return php_sapi_name() === 'cli';
}

function patchH($v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

function patchOut(string $line): void {
    if (patchIsCli()) {
        echo $line . PHP_EOL;
    } else {
        echo patchH($line) . "<br>\n";
    }
}

function patchArg(array $argv, string $name, $default = null) {
    foreach ($argv as $arg) {
        if (strpos($arg, '--' . $name . '=') === 0) {
            return substr($arg, strlen($name) + 3);
        }
    }
    return $default;
}

function patchReq(string $name, $default = null) {
    if (patchIsCli()) {
        global $argv;
        return patchArg($argv ?? [], $name, $default);
    }
    return $_GET[$name] ?? $_POST[$name] ?? $default;
}

function looksLikeEncodingIssue(string $text): bool {
    return (bool)preg_match('/(Ã.|Â|â‚¬|â€“|â€”|â€œ|â€�|â€ž|â€˜|â€™|�)/u', $text);
}

function normalizeBrokenText(string $text): string {
    // Mehrstufige Ersetzung (häufige DATANORM-/Import-Mojibake)
    $map = [
        'ÃƒÂ¤' => 'ä',
        'ÃƒÂ¶' => 'ö',
        'ÃƒÂ¼' => 'ü',
        'Ãƒâ€ž' => 'Ä',
        'Ãƒâ€“' => 'Ö',
        'ÃƒÅ“' => 'Ü',
        'ÃƒÅ¸' => 'ß',

        'Ã¤' => 'ä',
        'Ã¶' => 'ö',
        'Ã¼' => 'ü',
        'Ã„' => 'Ä',
        'Ã–' => 'Ö',
        'Ãœ' => 'Ü',
        'ÃŸ' => 'ß',

        'â‚¬' => '€',
        'â€“' => '–',
        'â€”' => '—',
        'â€ž' => '„',
        'â€œ' => '“',
        'â€�' => '”',
        'â€˜' => '‘',
        'â€™' => '’',
        'Â ' => ' ',
        'Â' => '',
    ];

    $fixed = strtr($text, $map);

    // Sicherheitsnetz: falls weiterhin Problemzeichen vorhanden sind, zweite Runde
    if (looksLikeEncodingIssue($fixed) && $fixed !== $text) {
        $fixed = strtr($fixed, $map);
    }

    // Mehrfach-Leerzeichen glätten
    $fixed = preg_replace('/[ \t]{2,}/', ' ', $fixed);
    return trim((string)$fixed);
}

try {
    if (!patchIsCli()) {
        Auth::requireLogin();
        header('Content-Type: text/html; charset=utf-8');
        echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><title>Umlaute-Patch</title>';
        echo '<style>body{font-family:Arial,sans-serif;padding:16px;line-height:1.45}</style></head><body>';
        echo '<h2>Patch: Umlaute in Artikelnamen</h2>';
    }

    initDatabase();

    $dryRun = !in_array(strtolower((string)patchReq('dry_run', '1')), ['0', 'false', 'no'], true);
    $includeDescription = in_array(strtolower((string)patchReq('include_description', '0')), ['1', 'true', 'yes'], true);
    $limit = max(1, min(5000000, (int)patchReq('limit', 2000000)));

    patchOut('Modus: ' . ($dryRun ? 'DRY-RUN' : 'APPLY'));
    patchOut('include_description: ' . ($includeDescription ? '1' : '0'));
    patchOut('Limit: ' . $limit);

    $rows = db()->fetchAll(
        "SELECT id, article_number, name, description
         FROM articles
         ORDER BY id ASC
         LIMIT {$limit}"
    );

    $stats = [
        'checked' => 0,
        'name_candidates' => 0,
        'name_changed' => 0,
        'description_candidates' => 0,
        'description_changed' => 0,
        'errors' => 0,
    ];
    $examples = [];

    if (!$dryRun) {
        db()->beginTransaction();
    }

    foreach ($rows as $row) {
        $stats['checked']++;
        $id = (int)$row['id'];
        $articleNumber = (string)($row['article_number'] ?? '');

        $oldName = (string)($row['name'] ?? '');
        $newName = $oldName;
        $doNameUpdate = false;
        if ($oldName !== '' && looksLikeEncodingIssue($oldName)) {
            $stats['name_candidates']++;
            $newName = normalizeBrokenText($oldName);
            if ($newName !== '' && $newName !== $oldName) {
                $doNameUpdate = true;
            }
        }

        $oldDescription = (string)($row['description'] ?? '');
        $newDescription = $oldDescription;
        $doDescUpdate = false;
        if ($includeDescription && $oldDescription !== '' && looksLikeEncodingIssue($oldDescription)) {
            $stats['description_candidates']++;
            $newDescription = normalizeBrokenText($oldDescription);
            if ($newDescription !== $oldDescription) {
                $doDescUpdate = true;
            }
        }

        if (!$doNameUpdate && !$doDescUpdate) {
            continue;
        }

        if ($doNameUpdate) {
            $stats['name_changed']++;
        }
        if ($doDescUpdate) {
            $stats['description_changed']++;
        }

        if (count($examples) < 20) {
            $examples[] = [
                'id' => $id,
                'article_number' => $articleNumber,
                'old_name' => $oldName,
                'new_name' => $newName,
            ];
        }

        if ($dryRun) {
            continue;
        }

        try {
            $update = [];
            if ($doNameUpdate) {
                $update['name'] = $newName;
            }
            if ($doDescUpdate) {
                $update['description'] = $newDescription;
            }
            db()->update('articles', $update, 'id = ?', [$id]);
        } catch (Throwable $e) {
            $stats['errors']++;
            patchOut('FEHLER bei ID ' . $id . ': ' . $e->getMessage());
        }
    }

    if (!$dryRun) {
        if ($stats['errors'] > 0) {
            db()->rollback();
            patchOut('Rollback durchgeführt (Fehler vorhanden).');
        } else {
            db()->commit();
        }
    }

    patchOut('--- Ergebnis ---');
    patchOut('Geprüft: ' . $stats['checked']);
    patchOut('Name-Kandidaten: ' . $stats['name_candidates']);
    patchOut('Name geändert: ' . $stats['name_changed']);
    patchOut('Beschreibung-Kandidaten: ' . $stats['description_candidates']);
    patchOut('Beschreibung geändert: ' . $stats['description_changed']);
    patchOut('Fehler: ' . $stats['errors']);

    if (!empty($examples)) {
        patchOut('--- Beispiele (max 20) ---');
        foreach ($examples as $ex) {
            patchOut(
                '#' . $ex['id'] . ' [' . $ex['article_number'] . '] '
                . '"' . $ex['old_name'] . '" -> "' . $ex['new_name'] . '"'
            );
        }
    }

    if (!patchIsCli()) {
        $base = strtok($_SERVER['REQUEST_URI'] ?? '', '?');
        echo '<p><a href="' . patchH($base . '?dry_run=1') . '">Dry-Run starten</a> | ';
        echo '<a href="' . patchH($base . '?dry_run=0') . '">Apply starten</a> | ';
        echo '<a href="' . patchH($base . '?dry_run=0&include_description=1') . '">Apply inkl. Beschreibung</a></p>';
        echo '</body></html>';
    }
} catch (Throwable $e) {
    patchOut('FEHLER: ' . $e->getMessage());
    if (!patchIsCli()) {
        echo '</body></html>';
    }
    exit(1);
}

