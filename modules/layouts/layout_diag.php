<?php
/**
 * Diagnose für den Beleglayout-Editor (ohne schwere Abhängigkeiten)
 */
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

$root = __DIR__;
$steps = [];

function layoutDiagStep(array &$steps, $label, $ok, $detail = '') {
    $steps[] = [
        'label' => $label,
        'ok' => (bool)$ok,
        'detail' => (string)$detail,
    ];
}

layoutDiagStep($steps, 'PHP-Version', true, PHP_VERSION);

$required = [
    'index.php',
    'layout_base.helper.php',
    'layout_template.class.php',
    'layout_preview_renderer.php',
    'layout_editor_app.js',
];
$missing = [];
foreach ($required as $file) {
    if (!is_file($root . '/' . $file)) {
        $missing[] = $file;
    }
}
layoutDiagStep($steps, 'Layout-Dateien vorhanden', $missing === [], $missing === [] ? 'OK' : ('Fehlt: ' . implode(', ', $missing)));

try {
    require_once $root . '/layout_base.helper.php';
    layoutDiagStep($steps, 'layout_base.helper.php laden', function_exists('defaultBaseLayout'));
} catch (Throwable $e) {
    layoutDiagStep($steps, 'layout_base.helper.php laden', false, $e->getMessage());
}

try {
    require_once $root . '/../settings/settings.class.php';
    layoutDiagStep($steps, 'settings.class.php laden', class_exists('Settings'));
} catch (Throwable $e) {
    layoutDiagStep($steps, 'settings.class.php laden', false, $e->getMessage());
}

try {
    require_once $root . '/../../db/database.php';
    initDatabase();
    layoutDiagStep($steps, 'Datenbank initDatabase()', function_exists('db'));
} catch (Throwable $e) {
    layoutDiagStep($steps, 'Datenbank initDatabase()', false, $e->getMessage());
}

if (function_exists('db')) {
    try {
        $hasTemplates = db()->tableExists('document_layout_templates');
        $hasVersions = db()->tableExists('document_layout_template_versions');
        layoutDiagStep(
            $steps,
            'Tabellen document_layout_*',
            $hasTemplates && $hasVersions,
            'templates=' . ($hasTemplates ? 'ja' : 'nein') . ', versions=' . ($hasVersions ? 'ja' : 'nein')
        );
    } catch (Throwable $e) {
        layoutDiagStep($steps, 'Tabellen document_layout_*', false, $e->getMessage());
    }
}

try {
    require_once $root . '/layout_preview_renderer.php';
    layoutDiagStep($steps, 'layout_preview_renderer.php laden', function_exists('renderLayoutEditorPreview'));
} catch (Throwable $e) {
    layoutDiagStep($steps, 'layout_preview_renderer.php laden', false, $e->getMessage());
}

if (function_exists('defaultBaseLayout') && function_exists('renderLayoutEditorPreview')) {
    try {
        $html = renderLayoutEditorPreview('offer', defaultBaseLayout('offer'));
        layoutDiagStep($steps, 'Test-Vorschau rendern', is_string($html) && $html !== '', strlen((string)$html) . ' Zeichen HTML');
    } catch (Throwable $e) {
        layoutDiagStep($steps, 'Test-Vorschau rendern', false, $e->getMessage());
    }
}

try {
    require_once $root . '/../auth.php';
    $loggedIn = Auth::isLoggedIn();
    $isAdmin = Auth::isAdmin();
    layoutDiagStep($steps, 'Login / Admin', $loggedIn && $isAdmin, 'eingeloggt=' . ($loggedIn ? 'ja' : 'nein') . ', admin=' . ($isAdmin ? 'ja' : 'nein'));
} catch (Throwable $e) {
    layoutDiagStep($steps, 'Login / Admin', false, $e->getMessage());
}

$allOk = true;
foreach ($steps as $step) {
    if (!$step['ok']) {
        $allOk = false;
        break;
    }
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Layout-Editor Diagnose</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 24px; background: #f8fafc; color: #0f172a; }
        h1 { margin-top: 0; }
        table { width: 100%; max-width: 900px; border-collapse: collapse; background: #fff; }
        th, td { border: 1px solid #e2e8f0; padding: 10px 12px; text-align: left; vertical-align: top; }
        th { background: #f1f5f9; }
        .ok { color: #15803d; font-weight: 700; }
        .fail { color: #b91c1c; font-weight: 700; }
        .summary { margin: 16px 0; padding: 12px 14px; border-radius: 8px; }
        .summary.ok { background: #dcfce7; border: 1px solid #86efac; }
        .summary.fail { background: #fee2e2; border: 1px solid #fca5a5; }
        a { color: #1d4ed8; }
    </style>
</head>
<body>
    <h1>Beleglayout-Editor – Diagnose</h1>
    <div class="summary <?php echo $allOk ? 'ok' : 'fail'; ?>">
        <?php echo $allOk ? 'Alle Prüfungen erfolgreich.' : 'Mindestens ein Prüfschritt ist fehlgeschlagen.'; ?>
    </div>
    <table>
        <thead>
            <tr><th>Prüfung</th><th>Status</th><th>Details</th></tr>
        </thead>
        <tbody>
            <?php foreach ($steps as $step): ?>
                <tr>
                    <td><?php echo htmlspecialchars($step['label'], ENT_QUOTES, 'UTF-8'); ?></td>
                    <td class="<?php echo $step['ok'] ? 'ok' : 'fail'; ?>"><?php echo $step['ok'] ? 'OK' : 'FEHLER'; ?></td>
                    <td><?php echo htmlspecialchars($step['detail'], ENT_QUOTES, 'UTF-8'); ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    <p style="margin-top:20px;">
        <a href="layout_editor_api.php" target="_blank" rel="noopener">API-Status</a>
        &nbsp;·&nbsp;
        <a href="layout_editor.php">Zum Layout-Editor</a>
        &nbsp;·&nbsp;
        <a href="layout_editor.php?ping=1" target="_blank" rel="noopener">Editor Ping-Test</a>
        &nbsp;·&nbsp;
        <a href="layout_editor.php?trace=1" target="_blank" rel="noopener">Editor Trace-Test</a>
        &nbsp;·&nbsp;
        <a href="../addons/pdf_templates/index.php">PDF-Vorlagen</a>
    </p>
</body>
</html>
