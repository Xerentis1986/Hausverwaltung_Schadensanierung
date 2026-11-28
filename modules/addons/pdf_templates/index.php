<?php
/**
 * PDF-Vorlagen: Übersicht & Zuweisung für pdf.php / print.php
 */
require_once __DIR__ . '/../../auth.php';
require_once __DIR__ . '/../../../db/database.php';
require_once __DIR__ . '/../../settings/settings.class.php';
require_once __DIR__ . '/../../layouts/layout_template.class.php';

initDatabase();
Auth::requireAdmin();

$docTypes = Settings::getDocumentLayoutTypes();
if ($docTypes === [] || $docTypes === null) {
    $docTypes = Settings::getDocumentTextTypes();
}
$message = $_GET['success'] ?? '';
$error = $_GET['error'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_template_id'])) {
    $result = LayoutTemplate::delete((int) $_POST['delete_template_id']);
    if (!empty($result['success'])) {
        $message = (string) ($result['message'] ?? 'Vorlage gelöscht.');
    } else {
        $error = (string) ($result['message'] ?? 'Löschen fehlgeschlagen.');
    }
    header('Location: index.php?' . ($error ? 'error=' . urlencode($error) : 'success=' . urlencode($message)));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $docType = (string) ($_POST['doc_type'] ?? '');
    $selection = (string) ($_POST['layout_selection'] ?? 'base');
    if (!isset($docTypes[$docType])) {
        $error = 'Ungültiger Belegtyp.';
    } else {
        if ($selection === 'base') {
            Settings::setDocumentLayoutSelection($docType, 'base');
            $message = 'Basislayout für „' . $docTypes[$docType] . '“ aktiviert.';
        } elseif (strpos($selection, 'tpl:') === 0) {
            $tplId = (int) substr($selection, 4);
            $tpl = LayoutTemplate::getById($tplId);
            if (!$tpl || (string) ($tpl['doc_type'] ?? '') !== $docType) {
                $error = 'Template nicht gefunden.';
            } else {
                Settings::setDocumentLayoutSelection($docType, 'tpl:' . $tplId);
                $message = 'Template „' . ($tpl['name'] ?? '') . '“ für „' . $docTypes[$docType] . '“ aktiviert.';
            }
        } else {
            $error = 'Ungültige Auswahl.';
        }
    }
    header('Location: index.php?' . ($error ? 'error=' . urlencode($error) : 'success=' . urlencode($message)));
    exit;
}

$rows = [];
foreach ($docTypes as $type => $label) {
    $selection = Settings::getDocumentLayoutSelection($type);
    $templates = LayoutTemplate::getAllByDocType($type);
    $activeName = 'Basislayout (Standard PHP)';
    if (strpos($selection, 'tpl:') === 0) {
        $tid = (int) substr($selection, 4);
        foreach ($templates as $t) {
            if ((int) $t['id'] === $tid) {
                $activeName = (string) $t['name'];
                break;
            }
        }
    }
    $rows[] = [
        'type' => $type,
        'label' => $label,
        'selection' => $selection,
        'active_name' => $activeName,
        'templates' => $templates,
    ];
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PDF-Vorlagen – CRM</title>
    <link rel="stylesheet" href="../../../assets/css/style.css">
    <style>
        .tpl-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(320px, 1fr)); gap: 16px; }
        .tpl-card { background: #fff; border: 1px solid #e2e8f0; border-radius: 10px; padding: 16px; }
        .tpl-card h3 { margin: 0 0 8px; }
        .tpl-active { font-size: 0.9em; color: #0f766e; margin-bottom: 12px; }
        .tpl-list { list-style: none; margin: 0 0 12px; padding: 0; border-top: 1px solid #e2e8f0; }
        .tpl-list-item { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; padding: 10px 0; border-bottom: 1px solid #f1f5f9; }
        .tpl-list-name { flex: 1 1 140px; font-weight: 600; }
        .tpl-list-meta { font-size: 0.85em; color: #64748b; }
        .tpl-list-badge { font-size: 0.75em; background: #ccfbf1; color: #0f766e; padding: 2px 8px; border-radius: 999px; }
        .tpl-list-actions { display: flex; gap: 6px; flex-wrap: wrap; }
    </style>
</head>
<body>
<?php include __DIR__ . '/../../../templates/header.php'; ?>
<?php include __DIR__ . '/../../../templates/navigation.php'; ?>
<main class="main-content">
    <div class="page-header">
        <h1>📄 PDF-Vorlagen</h1>
        <p class="hint">Layouts für <code>pdf.php</code> und <code>print.php</code> aller Belegtypen</p>
    </div>

    <?php if ($message): ?><div class="alert alert-success"><?php echo htmlspecialchars($message); ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>

    <div class="settings-section" style="margin-bottom:20px;">
        <h3>Editor</h3>
        <p>Drag &amp; Drop, Live-Vorschau, Platzhalter, Formeln, Logo, QR – Doppelklick auf Text zum direkten Bearbeiten.</p>
        <a href="../../layouts/layout_editor.php" class="btn btn-primary">🎨 Layout-Editor öffnen</a>
    </div>

    <div class="tpl-grid">
        <?php foreach ($rows as $row): ?>
        <div class="tpl-card">
            <h3><?php echo htmlspecialchars($row['label']); ?></h3>
            <div class="tpl-active">Aktiv: <strong><?php echo htmlspecialchars($row['active_name']); ?></strong></div>
            <form method="post" style="margin-bottom:12px;">
                <input type="hidden" name="doc_type" value="<?php echo htmlspecialchars($row['type']); ?>">
                <div class="form-group">
                    <label>Standard-Vorlage</label>
                    <select name="layout_selection" class="form-control">
                        <option value="base" <?php echo $row['selection'] === 'base' ? 'selected' : ''; ?>>Basislayout (eingebaut)</option>
                        <?php foreach ($row['templates'] as $tpl): ?>
                            <option value="tpl:<?php echo (int) $tpl['id']; ?>" <?php echo $row['selection'] === 'tpl:' . (int) $tpl['id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($tpl['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button type="submit" class="btn btn-secondary btn-sm">Zuweisen</button>
            </form>

            <?php if (!empty($row['templates'])): ?>
            <h4 style="margin:0 0 8px;font-size:0.95em;">Gespeicherte Vorlagen</h4>
            <ul class="tpl-list">
                <?php foreach ($row['templates'] as $tpl):
                    $tplId = (int) $tpl['id'];
                    $isActive = $row['selection'] === 'tpl:' . $tplId;
                    $updatedAt = !empty($tpl['updated_at']) ? date('d.m.Y H:i', strtotime((string) $tpl['updated_at'])) : '';
                    $confirmMsg = 'Vorlage „' . (string) $tpl['name'] . '“ wirklich löschen?';
                    if ($isActive) {
                        $confirmMsg .= ' Das Basislayout wird danach aktiv.';
                    }
                ?>
                <li class="tpl-list-item">
                    <span class="tpl-list-name"><?php echo htmlspecialchars((string) $tpl['name']); ?></span>
                    <?php if ($isActive): ?><span class="tpl-list-badge">Aktiv</span><?php endif; ?>
                    <?php if ($updatedAt): ?><span class="tpl-list-meta"><?php echo htmlspecialchars($updatedAt); ?></span><?php endif; ?>
                    <span class="tpl-list-actions">
                        <a href="../../layouts/layout_editor.php?doc_type=<?php echo urlencode($row['type']); ?>&amp;template_id=<?php echo $tplId; ?>" class="btn btn-sm btn-primary">Bearbeiten</a>
                        <form method="post" style="display:inline;" onsubmit="return confirm(<?php echo json_encode($confirmMsg, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE); ?>);">
                            <input type="hidden" name="delete_template_id" value="<?php echo $tplId; ?>">
                            <button type="submit" class="btn btn-sm btn-danger">Löschen</button>
                        </form>
                    </span>
                </li>
                <?php endforeach; ?>
            </ul>
            <?php else: ?>
            <p class="hint" style="margin:0 0 12px;">Noch keine eigenen Vorlagen gespeichert.</p>
            <?php endif; ?>

            <a href="../../layouts/layout_editor.php?doc_type=<?php echo urlencode($row['type']); ?>" class="btn btn-sm btn-secondary">Neue Vorlage im Editor</a>
        </div>
        <?php endforeach; ?>
    </div>

    <div class="settings-section" style="margin-top:24px;">
        <h3>Belegtypen &amp; Ausgabe</h3>
        <ul>
            <li><strong>PDF:</strong> <code>modules/documents/pdf.php?type=…&amp;id=…</code></li>
            <li><strong>Druck:</strong> <code>print.php</code> in Angebot, Auftrag, Rechnung, Mahnung (mit aktivem Template)</li>
        </ul>
        <p class="hint">Pflicht-Anker im Layout: <code>{items_table}</code>, <code>{totals}</code>. Weitere Platzhalter im Editor dokumentiert.</p>
    </div>
</main>
<?php include __DIR__ . '/../../../templates/footer.php'; ?>
</body>
</html>
