<?php
require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../../includes/list_sort.php';
require_once __DIR__ . '/label_template.class.php';

initDatabase();
Auth::requireLogin();
LabelTemplate::ensureSystemTemplates();

$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['set_default'])) {
        LabelTemplate::setDefault((int)$_POST['set_default']);
        $message = 'Standard-Vorlage gesetzt.';
    }
    if (isset($_POST['delete_id'])) {
        $r = LabelTemplate::delete((int)$_POST['delete_id']);
        if ($r['success']) {
            $message = 'Vorlage gelöscht.';
        } else {
            $error = $r['message'] ?? 'Löschen fehlgeschlagen.';
        }
    }
}

$sort = list_sort_from_request([
    'name' => 'name',
    'width' => 'width_mm',
    'height' => 'height_mm',
    'sheet' => 'sheet_preset',
    'default' => 'is_default',
], 'name', 'asc');
$sortParams = list_sort_query_params([], $sort);
$templates = LabelTemplate::getAll($sort['sql']);
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <title>Artikeletiketten – Lutrax CRM</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <link rel="stylesheet" href="assets/label_editor.css">
</head>
<body>
<?php include __DIR__ . '/../../templates/header.php'; ?>
<?php include __DIR__ . '/../../templates/navigation.php'; ?>
<main class="main-content">
    <div class="page-header">
        <div>
            <h1>Artikeletiketten</h1>
            <p class="hint">Vorlagen verwalten, Layout bearbeiten, PDF- oder ZPL-Druck. Brother QL-600: alle DK-Rollen unter „Brother QL-600 · …“.</p>
        </div>
        <div class="page-actions">
            <button type="button" class="btn btn-primary" data-label-print-open>🏷 Etiketten drucken</button>
            <a href="editor.php" class="btn btn-secondary">+ Neue Vorlage</a>
            <a href="../articles/index.php" class="btn btn-secondary">← Artikel</a>
        </div>
    </div>

    <?php if ($message): ?><div class="alert alert-success"><?php echo htmlspecialchars($message); ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>

    <div class="data-table-container">
        <table class="data-table" data-server-sort="1">
            <thead>
                <tr>
                    <?php echo list_sort_th('Name', 'name', $sort, $sortParams); ?>
                    <?php echo list_sort_th('Größe (mm)', 'width', $sort, $sortParams); ?>
                    <th>Formate</th>
                    <?php echo list_sort_th('Bogen', 'sheet', $sort, $sortParams); ?>
                    <?php echo list_sort_th('Standard', 'default', $sort, $sortParams); ?>
                    <th>Aktionen</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($templates as $tpl): ?>
                    <tr>
                        <td>
                            <strong><?php echo htmlspecialchars($tpl['name']); ?></strong>
                            <?php if (!empty($tpl['is_system'])): ?><span class="badge badge-secondary">System</span><?php endif; ?>
                        </td>
                        <td><?php echo number_format((float)$tpl['width_mm'], 1, ',', '.'); ?> × <?php echo number_format((float)$tpl['height_mm'], 1, ',', '.'); ?></td>
                        <td><?php echo htmlspecialchars(implode(', ', LabelTemplate::decodeOutputModes($tpl))); ?></td>
                        <td><?php echo htmlspecialchars($tpl['sheet_preset'] ?? '—'); ?></td>
                        <td><?php echo !empty($tpl['is_default']) ? '✓' : ''; ?></td>
                        <td class="actions">
                            <a href="editor.php?id=<?php echo (int)$tpl['id']; ?>" class="btn btn-sm btn-warning">Bearbeiten</a>
                            <?php if (empty($tpl['is_default'])): ?>
                                <form method="POST" style="display:inline;">
                                    <button type="submit" name="set_default" value="<?php echo (int)$tpl['id']; ?>" class="btn btn-sm btn-secondary">Standard</button>
                                </form>
                            <?php endif; ?>
                            <?php if (empty($tpl['is_system'])): ?>
                                <form method="POST" style="display:inline;" onsubmit="return confirm('Vorlage löschen?');">
                                    <button type="submit" name="delete_id" value="<?php echo (int)$tpl['id']; ?>" class="btn btn-sm btn-danger">Löschen</button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</main>
<link rel="stylesheet" href="assets/label_print.css">
<?php
require_once __DIR__ . '/../../templates/paths.php';
$r = crm_path_to_root();
include __DIR__ . '/includes/label_print_dialog.php';
?>
<script src="assets/label_print.js?v=3"></script>
<?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
