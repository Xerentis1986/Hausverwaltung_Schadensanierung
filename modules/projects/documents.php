<?php
/**
 * Projektdokumente: Ordner & Dateien
 */
ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/project.class.php';
require_once __DIR__ . '/project_documents.class.php';

try {
    initDatabase();
} catch (Exception $e) {
    die('<h2>Datenbank-Fehler</h2><p>' . htmlspecialchars($e->getMessage()) . '</p>');
}

Auth::requireLogin();

if (!db()->tableExists('project_doc_files')) {
    die('<h2>Schema</h2><p>Bitte Datenbank aktualisieren (Version 2.1.0 – Projektdokumente).</p><p><a href="../../update_database.php">Update ausführen</a></p>');
}

$projectId = (int)($_GET['project_id'] ?? $_GET['id'] ?? 0);
if ($projectId <= 0) {
    header('Location: index.php?error=Kein Projekt');
    exit;
}

$project = Project::getById($projectId);
if (!$project) {
    header('Location: index.php?error=Projekt nicht gefunden');
    exit;
}

$folderId = isset($_GET['folder']) && $_GET['folder'] !== '' ? (int) $_GET['folder'] : null;
if ($folderId) {
    $fcheck = ProjectDocuments::getFolder($folderId);
    if (!$fcheck || (int) $fcheck['project_id'] !== $projectId) {
        $folderId = null;
    }
}

$error = '';
$success = $_GET['success'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'create_folder') {
        $name = $_POST['folder_name'] ?? '';
        $res = ProjectDocuments::createFolder($projectId, $folderId, $name, (int)($_SESSION['user_id'] ?? 0));
        if ($res['success']) {
            $success = 'Ordner wurde angelegt.';
        } else {
            $error = $res['message'] ?? 'Fehler';
        }
    } elseif ($action === 'upload' && !empty($_FILES['file']['name'])) {
        $desc = trim($_POST['description'] ?? '');
        $res = ProjectDocuments::uploadFile($projectId, $folderId, $_FILES['file'], (int)($_SESSION['user_id'] ?? 0), $desc);
        if ($res['success']) {
            $success = 'Datei wurde hochgeladen.';
        } else {
            $error = $res['message'] ?? 'Upload fehlgeschlagen';
        }
    } elseif ($action === 'delete_file') {
        $fid = (int)($_POST['file_id'] ?? 0);
        $res = ProjectDocuments::deleteFile($fid, $projectId);
        if ($res['success']) {
            $success = 'Datei gelöscht.';
        } else {
            $error = $res['message'] ?? 'Löschen fehlgeschlagen';
        }
    } elseif ($action === 'delete_folder') {
        $did = (int)($_POST['folder_id'] ?? 0);
        $before = ProjectDocuments::getFolder($did);
        $res = ProjectDocuments::deleteFolder($did, $projectId);
        if ($res['success']) {
            if ($before && (int) $before['project_id'] === $projectId && $did === $folderId) {
                $parentAfter = $before['parent_id'];
                $q = 'documents.php?project_id=' . $projectId;
                if ($parentAfter !== null && $parentAfter !== '') {
                    $q .= '&folder=' . (int) $parentAfter;
                }
                header('Location: ' . $q . '&success=' . urlencode('Ordner gelöscht.'));
                exit;
            }
            $success = 'Ordner inkl. Inhalt gelöscht.';
        } else {
            $error = $res['message'] ?? 'Löschen fehlgeschlagen';
        }
    }
}

if ($folderId === null) {
    try {
        ProjectDocuments::syncAllOrderPdfsForProject($projectId);
    } catch (Throwable $e) {
        error_log('Projektdokumente Auftrags-PDF Sync: ' . $e->getMessage());
    }
}

$folders = ProjectDocuments::getFolders($projectId, $folderId);
$files = ProjectDocuments::getFiles($projectId, $folderId);
usort($files, static function (array $a, array $b): int {
    $aAuto = !empty($a['source_order_id']) || str_contains((string) ($a['storage_relative'] ?? ''), '/auto_order_');
    $bAuto = !empty($b['source_order_id']) || str_contains((string) ($b['storage_relative'] ?? ''), '/auto_order_');
    if ($aAuto !== $bAuto) {
        return $bAuto <=> $aAuto;
    }
    return strcasecmp((string) ($a['original_filename'] ?? ''), (string) ($b['original_filename'] ?? ''));
});
$breadcrumb = ProjectDocuments::getBreadcrumb($projectId, $folderId);

function formatBytes($b) {
    $b = (int) $b;
    if ($b < 1024) {
        return $b . ' B';
    }
    if ($b < 1048576) {
        return number_format($b / 1024, 1, ',', '.') . ' KB';
    }
    return number_format($b / 1048576, 2, ',', '.') . ' MB';
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dokumente – <?php echo htmlspecialchars($project['project_number']); ?></title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <style>
        .doc-breadcrumb { margin-bottom: 16px; font-size: 0.95rem; }
        .doc-breadcrumb a { color: #007bff; text-decoration: none; }
        .doc-breadcrumb a:hover { text-decoration: underline; }
        .doc-toolbar { display: flex; flex-wrap: wrap; gap: 16px; margin-bottom: 20px; align-items: flex-end; }
        .doc-toolbar .form-group { margin: 0; }
        .doc-table { width: 100%; border-collapse: collapse; }
        .doc-table th, .doc-table td { padding: 10px 12px; border-bottom: 1px solid #e0e0e0; text-align: left; }
        .doc-table th { background: #f8f9fa; font-weight: 600; }
        .doc-icon { font-size: 1.2rem; margin-right: 6px; }
        .doc-actions form { display: inline; }
    </style>
</head>
<body>
    <?php include __DIR__ . '/../../templates/header.php'; ?>
    <?php include __DIR__ . '/../../templates/navigation.php'; ?>

    <main class="main-content">
        <div class="page-header">
            <div>
                <h1>📁 Projektdokumente</h1>
                <p class="hint"><?php echo htmlspecialchars($project['project_number'] . ' – ' . $project['name']); ?></p>
            </div>
            <a href="view.php?id=<?php echo $projectId; ?>" class="btn btn-secondary">← Zurück zum Projekt</a>
        </div>

        <?php if ($success): ?><div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div><?php endif; ?>
        <?php if ($error): ?><div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>

        <div class="doc-breadcrumb">
            <?php
            $n = count($breadcrumb);
            foreach ($breadcrumb as $i => $c):
                $isLast = ($i === $n - 1);
                if ($i === 0) {
                    $href = 'documents.php?project_id=' . $projectId;
                } else {
                    $href = 'documents.php?project_id=' . $projectId . '&folder=' . (int)$c['id'];
                }
            ?>
                <?php if (!$isLast): ?>
                    <a href="<?php echo htmlspecialchars($href); ?>"><?php echo htmlspecialchars($c['name']); ?></a>
                    <span> / </span>
                <?php else: ?>
                    <strong><?php echo htmlspecialchars($c['name']); ?></strong>
                <?php endif; ?>
            <?php endforeach; ?>
        </div>

        <div class="doc-toolbar">
            <form method="post" class="form-inline" style="display:flex;gap:8px;align-items:flex-end;flex-wrap:wrap;">
                <input type="hidden" name="action" value="create_folder">
                <div class="form-group">
                    <label for="folder_name">Neuer Ordner</label>
                    <input type="text" id="folder_name" name="folder_name" required maxlength="200" placeholder="Ordnername">
                </div>
                <button type="submit" class="btn btn-secondary">Ordner anlegen</button>
            </form>

            <form method="post" enctype="multipart/form-data" style="display:flex;gap:8px;align-items:flex-end;flex-wrap:wrap;flex:1;min-width:280px;">
                <input type="hidden" name="action" value="upload">
                <div class="form-group" style="flex:1;">
                    <label for="file">Datei hochladen</label>
                    <input type="file" id="file" name="file" required>
                </div>
                <div class="form-group">
                    <label for="description">Bemerkung (optional)</label>
                    <input type="text" id="description" name="description" maxlength="500" placeholder="optional">
                </div>
                <button type="submit" class="btn btn-primary">Hochladen</button>
            </form>
        </div>

        <div class="detail-card">
            <table class="doc-table data-table">
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Info</th>
                        <th>Datum</th>
                        <th style="width:140px;">Aktionen</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($folders as $fd): ?>
                    <tr>
                        <td>
                            <span class="doc-icon">📂</span>
                            <a href="documents.php?project_id=<?php echo $projectId; ?>&folder=<?php echo (int)$fd['id']; ?>"><strong><?php echo htmlspecialchars($fd['name']); ?></strong></a>
                        </td>
                        <td>Ordner</td>
                        <td><?php echo date('d.m.Y H:i', strtotime($fd['created_at'])); ?></td>
                        <td class="doc-actions">
                            <form method="post" onsubmit="return confirm('Ordner mit allen Unterordnern und Dateien löschen?');">
                                <input type="hidden" name="action" value="delete_folder">
                                <input type="hidden" name="folder_id" value="<?php echo (int)$fd['id']; ?>">
                                <button type="submit" class="btn btn-sm btn-danger">Löschen</button>
                            </form>
                        </td>
                    </tr>
                    <?php endforeach; ?>

                    <?php foreach ($files as $fi): ?>
                    <?php $isAutoOrderPdf = !empty($fi['source_order_id']) || str_contains((string)($fi['storage_relative'] ?? ''), '/auto_order_'); ?>
                    <?php $isAutoMontagePdf = !empty($fi['source_montage_order_id']) || str_contains((string)($fi['storage_relative'] ?? ''), '/auto_montage_'); ?>
                    <?php $isAutoPdf = $isAutoOrderPdf || $isAutoMontagePdf; ?>
                    <tr>
                        <td>
                            <span class="doc-icon"><?php echo $isAutoPdf ? '📋' : '📄'; ?></span>
                            <?php echo htmlspecialchars($fi['original_filename']); ?>
                            <?php if ($isAutoOrderPdf): ?>
                                <br><small class="hint">Automatisch aus Auftrag (ohne Preise)</small>
                            <?php elseif ($isAutoMontagePdf): ?>
                                <br><small class="hint">Automatisch aus Montageauftrag</small>
                            <?php elseif (!empty($fi['description'])): ?>
                                <br><small class="hint"><?php echo htmlspecialchars($fi['description']); ?></small>
                            <?php endif; ?>
                        </td>
                        <td><?php echo htmlspecialchars($fi['mime_type'] ?: '—'); ?> · <?php echo formatBytes($fi['file_size']); ?>
                            <?php if (!$isAutoPdf && !empty($fi['first_name'])): ?>
                                <br><small><?php echo htmlspecialchars(trim($fi['first_name'] . ' ' . $fi['last_name'])); ?></small>
                            <?php endif; ?>
                        </td>
                        <td><?php echo date('d.m.Y H:i', strtotime($fi['uploaded_at'])); ?></td>
                        <td class="doc-actions">
                            <a href="document_download.php?id=<?php echo (int)$fi['id']; ?>" class="btn btn-sm btn-info">Download</a>
                            <?php if ($isAutoOrderPdf && !empty($fi['source_order_id'])): ?>
                                <a href="<?php echo htmlspecialchars(ProjectDocuments::orderPdfPreviewUrl((int)$fi['source_order_id'])); ?>" class="btn btn-sm btn-secondary" target="_blank" rel="noopener">Vorschau</a>
                            <?php elseif ($isAutoMontagePdf && !empty($fi['source_montage_order_id'])): ?>
                                <a href="<?php echo htmlspecialchars(ProjectDocuments::montagePdfPreviewUrl((int)$fi['source_montage_order_id'])); ?>" class="btn btn-sm btn-secondary" target="_blank" rel="noopener">Vorschau</a>
                            <?php elseif (!$isAutoPdf): ?>
                            <form method="post" style="margin-left:4px;" onsubmit="return confirm('Datei endgültig löschen?');">
                                <input type="hidden" name="action" value="delete_file">
                                <input type="hidden" name="file_id" value="<?php echo (int)$fi['id']; ?>">
                                <button type="submit" class="btn btn-sm btn-danger">Löschen</button>
                            </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>

                    <?php if (empty($folders) && empty($files)): ?>
                    <tr>
                        <td colspan="4" class="text-center hint">Noch keine Ordner oder Dateien. Legen Sie einen Ordner an oder laden Sie eine Datei hoch.</td>
                    </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </main>
    <?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
