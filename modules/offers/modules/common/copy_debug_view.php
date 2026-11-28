<?php
require_once __DIR__ . '/../../modules/auth.php';
Auth::requireLogin();

$file = dirname(__DIR__, 2) . '/logs/copy-debug.log';
$content = '';
if (is_file($file)) {
    $content = (string)file_get_contents($file);
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kopier-Debug Log</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
</head>
<body>
<main class="main-content">
    <div class="page-header">
        <h1>Kopier-Debug Log</h1>
    </div>
    <p>Debug aktivieren über <code>?debug=1</code> an der jeweiligen copy-Seite.</p>
    <pre style="white-space:pre-wrap;background:#111;color:#eee;padding:12px;border-radius:8px;max-height:70vh;overflow:auto;"><?php echo htmlspecialchars($content !== '' ? $content : 'Noch kein Debug-Log vorhanden.'); ?></pre>
</main>
</body>
</html>
