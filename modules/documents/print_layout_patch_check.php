<?php
/**
 * Smoke-Check für Master-Layout-Integration in Beleg-Printdateien.
 *
 * Aufruf:
 *   /modules/documents/print_layout_patch_check.php
 */

require_once __DIR__ . '/../../modules/auth.php';
Auth::requireLogin();

$checks = [
    [
        'name' => 'Offer Print',
        'file' => __DIR__ . '/../offers/print.php',
        'mustContain' => [
            "require_once __DIR__ . '/../documents/print_master_layout.php';",
            'printMasterLayoutStyles()',
            'pdf24_02',
            'print-page-inner',
            'ref-doc-shell',
            'print-meta-grid',
            'print-items-table',
            'print-totals',
            'print-footer-meta',
        ],
    ],
    [
        'name' => 'Order Print',
        'file' => __DIR__ . '/../orders/print.php',
        'mustContain' => [
            "require_once __DIR__ . '/../documents/print_master_layout.php';",
            'printMasterLayoutStyles()',
            'pdf24_02',
            'print-page-inner',
            'ref-doc-shell',
            'print-meta-grid',
            'print-items-table',
            'print-totals',
            'print-footer-meta',
        ],
    ],
    [
        'name' => 'Invoice Print',
        'file' => __DIR__ . '/../invoices/print.php',
        'mustContain' => [
            "require_once __DIR__ . '/../documents/print_master_layout.php';",
            'printMasterLayoutStyles()',
            'pdf24_02',
            'print-page-inner',
            'ref-doc-shell',
            'print-doc-info',
            'ref-right-meta',
            'print-footer-meta',
        ],
    ],
    [
        'name' => 'Reminder Print',
        'file' => __DIR__ . '/../reminders/print.php',
        'mustContain' => [
            "require_once __DIR__ . '/../documents/print_master_layout.php';",
            'printMasterLayoutStyles()',
            'pdf24_02',
            'print-page-inner',
            'ref-doc-shell',
            'print-meta-grid',
            'print-totals',
            'print-footer-meta',
        ],
    ],
    [
        'name' => 'Master Layout File',
        'file' => __DIR__ . '/print_master_layout.php',
        'mustContain' => [
            'function printMasterLayoutStyles(): string',
            '.print-header',
            '.print-meta-grid',
            '.print-items-table',
            '.print-totals',
            '.ref-doc-shell',
            '.ref-right-meta',
        ],
    ],
];

$results = [];
$allOk = true;

foreach ($checks as $check) {
    $filePath = $check['file'];
    $exists = file_exists($filePath);
    $missing = [];

    if ($exists) {
        $content = (string)file_get_contents($filePath);
        foreach ($check['mustContain'] as $needle) {
            if (strpos($content, $needle) === false) {
                $missing[] = $needle;
            }
        }
    } else {
        $missing = $check['mustContain'];
    }

    $ok = $exists && empty($missing);
    if (!$ok) {
        $allOk = false;
    }

    $results[] = [
        'name' => $check['name'],
        'file' => $filePath,
        'ok' => $ok,
        'missing' => $missing,
        'exists' => $exists,
    ];
}

header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <title>Print Layout Patch Check</title>
    <style>
        body { font-family: Arial, sans-serif; padding: 24px; background: #f5f6f7; color: #1e1e1e; }
        .card { background: #fff; border: 1px solid #e3e3e3; border-radius: 10px; padding: 14px 16px; margin-bottom: 10px; }
        .ok { color: #0a7b34; font-weight: 700; }
        .fail { color: #b00020; font-weight: 700; }
        code { background: #f0f0f0; padding: 2px 5px; border-radius: 4px; }
        ul { margin: 6px 0 0 18px; }
    </style>
</head>
<body>
    <h1>Print Layout Patch Check</h1>
    <p>Status: <span class="<?php echo $allOk ? 'ok' : 'fail'; ?>"><?php echo $allOk ? 'PASS' : 'FAIL'; ?></span></p>

    <?php foreach ($results as $row): ?>
        <div class="card">
            <div><strong><?php echo htmlspecialchars($row['name']); ?></strong> - <span class="<?php echo $row['ok'] ? 'ok' : 'fail'; ?>"><?php echo $row['ok'] ? 'OK' : 'FEHLER'; ?></span></div>
            <div>Datei: <code><?php echo htmlspecialchars($row['file']); ?></code></div>
            <?php if (!$row['exists']): ?>
                <div class="fail">Datei nicht gefunden.</div>
            <?php endif; ?>
            <?php if (!empty($row['missing'])): ?>
                <div>Fehlende Marker:</div>
                <ul>
                    <?php foreach ($row['missing'] as $m): ?>
                        <li><code><?php echo htmlspecialchars($m); ?></code></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>
</body>
</html>

