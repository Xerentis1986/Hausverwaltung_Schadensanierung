<?php
/**
 * Beleglayout-Editor – Oberfläche (ohne CRM-Navigation)
 */

if (isset($_GET['ping'])) {
    header('Content-Type: text/plain; charset=utf-8');
    echo 'layout-editor-page-ping-v7';
    exit;
}

if (isset($_GET['trace'])) {
    header('Content-Type: text/plain; charset=utf-8');
    $trace = ['start'];
    try {
        require_once __DIR__ . '/../auth.php';
        $trace[] = 'auth';
        require_once __DIR__ . '/../../db/database.php';
        initDatabase();
        $trace[] = 'initDatabase';
        require_once __DIR__ . '/../settings/settings.class.php';
        require_once __DIR__ . '/layout_template.class.php';
        require_once __DIR__ . '/layout_base.helper.php';
        require_once __DIR__ . '/layout_editor_data.inc.php';
        $trace[] = 'includes';
        $page = layoutEditorPreparePageData();
        $trace[] = 'prepare=' . count($page);
        $trace[] = 'done';
    } catch (Throwable $e) {
        $trace[] = 'ERROR: ' . $e->getMessage();
    }
    echo implode("\n", $trace);
    exit;
}

function layoutEditorPageFatal($message) {
    header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html><html lang="de"><body style="font-family:Arial,sans-serif;padding:24px;">';
    echo '<h1>Beleglayout-Editor</h1>';
    echo '<p style="color:#b91c1c;">' . htmlspecialchars((string)$message, ENT_QUOTES, 'UTF-8') . '</p>';
    echo '<p><a href="layout_diag.php">Diagnose</a></p></body></html>';
    exit;
}

$required = ['layout_base.helper.php', 'layout_template.class.php', 'layout_editor_app.js', 'layout_editor_data.inc.php', 'layout_editor_ui.inc.php'];
foreach ($required as $file) {
    if (!is_file(__DIR__ . '/' . $file)) {
        layoutEditorPageFatal('Fehlende Datei: ' . $file);
    }
}

try {
    require_once __DIR__ . '/../auth.php';
    require_once __DIR__ . '/../../db/database.php';
    require_once __DIR__ . '/../settings/settings.class.php';
    require_once __DIR__ . '/layout_template.class.php';
    require_once __DIR__ . '/layout_base.helper.php';
    require_once __DIR__ . '/layout_editor_data.inc.php';
    initDatabase();
    if (!Auth::isLoggedIn()) {
        header('Location: ../../login.php');
        exit;
    }
    if (!Auth::isAdmin()) {
        header('Location: ../../index.php?error=no_permission');
        exit;
    }
    $page = layoutEditorPreparePageData();
} catch (Throwable $e) {
    layoutEditorPageFatal($e->getMessage() . ' (' . $e->getFile() . ':' . $e->getLine() . ')');
}

extract($page, EXTR_SKIP);
$layoutBootstrapWarning = $warning ?? '';
$labelsJson = $labelsJson ?? '[]';
$zonesJson = $zonesJson ?? '[]';
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Beleglayout-Editor - CRM & ERP</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <style>
        body.layout-editor-page { margin:0; background:#eef1f4; color:#0f172a; font-family:Arial,sans-serif; }
        .layout-editor-topbar {
            display:flex; align-items:center; justify-content:space-between; gap:12px;
            padding:12px 18px; background:#fff; border-bottom:1px solid #dbe3ea;
            position:sticky; top:0; z-index:50;
        }
        .layout-editor-topbar h1 { margin:0; font-size:20px; }
        .layout-editor-topbar p { margin:4px 0 0 0; color:#64748b; font-size:13px; }
        .layout-editor-topbar .actions { display:flex; gap:8px; flex-wrap:wrap; }
        .layout-editor-page-wrap { padding:18px; max-width:1600px; margin:0 auto; }
        .layout-wrap{display:grid;grid-template-columns:320px 1fr;gap:16px;align-items:start}
        .layout-panel{background:#fff;border:1px solid #ddd;border-radius:10px;padding:14px}
        .layout-preview-host{overflow:auto;max-height:calc(100vh - 120px);min-height:640px;background:#e8eaed;border-radius:10px}
        .layout-preview-host .layout-editor-preview{padding:20px}
        .editor-step{background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;padding:10px 12px;margin-bottom:12px}
        .editor-step h3{margin:0 0 8px 0;font-size:14px}
        .editor-hint{font-size:12px;color:#64748b;line-height:1.45;margin:6px 0 0 0}
        .row{display:flex;gap:8px;margin-bottom:8px;flex-wrap:wrap}
        .row > *{flex:1;min-width:0}
        .mode-pill{display:inline-flex;gap:6px;background:#f1f5f9;border-radius:999px;padding:4px}
        .mode-pill label{display:flex;align-items:center;gap:6px;padding:6px 12px;border-radius:999px;cursor:pointer;font-size:13px}
        .mode-pill input{display:none}
        .mode-pill input:checked + span{background:#fff;box-shadow:0 1px 3px rgba(0,0,0,.08);border-radius:999px;padding:6px 12px;margin:-6px -12px}
        details.editor-advanced summary{cursor:pointer;font-weight:600;color:#475569;margin-bottom:8px}
        .block-palette{display:grid;grid-template-columns:1fr 1fr;gap:6px}
        .block-palette button{font-size:12px;padding:8px 6px}
        .prop-panel{margin-top:8px}
        .prop-panel-title{font-size:12px;font-weight:700;color:#475569;margin:0 0 6px 0}
        .prop-format-row{display:flex;gap:6px;flex-wrap:wrap;margin-bottom:8px;align-items:center}
        .prop-format-row label{font-size:12px;color:#64748b;min-width:72px}
        .prop-toggle-group{display:inline-flex;gap:4px}
        .prop-toggle-group button{font-size:12px;padding:6px 10px;min-width:36px}
        .prop-toggle-group button.active{background:#3b82f6;color:#fff;border-color:#2563eb}
        .prop-color{width:42px;height:32px;padding:2px;border:1px solid #cbd5e1;border-radius:6px;background:#fff}
        #propText{min-height:72px;resize:vertical;width:100%}
        .ovl-resize{position:absolute;right:0;bottom:0;width:10px;height:10px;background:#3b82f6;border-radius:2px 0 0 0;cursor:nwse-resize}
        @media (max-width: 1100px) { .layout-wrap { grid-template-columns: 1fr; } }
    </style>
</head>
<body class="layout-editor-page" data-layout-editor="page-v7">
    <div class="layout-editor-topbar">
        <div>
            <h1>Beleglayout-Editor</h1>
            <p>Gestalten Sie Ihre Belege visuell – die Vorschau entspricht dem Druck.</p>
        </div>
        <div class="actions">
            <a href="../addons/pdf_templates/index.php" class="btn btn-secondary">← PDF-Vorlagen</a>
            <a href="../../index.php" class="btn btn-secondary">CRM</a>
            <a href="layout_diag.php" class="btn btn-secondary">Diagnose</a>
        </div>
    </div>
    <div class="layout-editor-page-wrap">
        <?php if (!empty($layoutBootstrapWarning)): ?>
            <div class="alert alert-error"><?php echo htmlspecialchars($layoutBootstrapWarning, ENT_QUOTES, 'UTF-8'); ?></div>
        <?php endif; ?>
        <?php include __DIR__ . '/layout_editor_ui.inc.php'; ?>
    </div>
    <script>
    window.LAYOUT_EDITOR_CONFIG = {
      apiUrl: 'layout_editor_api.php',
      pageUrl: 'layout_editor.php',
      uploadedCompanyLogo: <?php echo json_encode($companyLogoWebPath, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?: '""'; ?>,
      defaultDocType: <?php echo json_encode($docType, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?: '"offer"'; ?>,
      activeLayoutSelection: <?php echo json_encode($activeLayoutSelection, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?: '"base"'; ?>,
      docTypeLabels: <?php echo $labelsJson; ?>,
      defaultBaseZones: <?php echo $zonesJson; ?>
    };
    </script>
    <script src="layout_editor_app.js?v=9"></script>
</body>
</html>
