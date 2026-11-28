<?php
/**
 * E-Mail-Vorlagen für Wartungserinnerungen
 */

require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/maintenance.class.php';

initDatabase();
Auth::requireLogin();
MaintenanceManager::ensureProfileTemplates();
$profileCfg = MaintenanceManager::getProfileConfig();

$message = '';
$messageIsError = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
    $payload = [
        'name' => trim($_POST['name'] ?? ''),
        'device_type' => trim($_POST['device_type'] ?? '') ?: null,
        'subject' => trim($_POST['subject'] ?? ''),
        'body' => trim($_POST['body'] ?? ''),
        'is_default' => !empty($_POST['is_default']) ? 1 : 0,
        'is_active' => !empty($_POST['is_active']) ? 1 : 0,
    ];
    if ($payload['name'] !== '' && $payload['subject'] !== '' && $payload['body'] !== '') {
        MaintenanceManager::saveTemplate($payload, $id ?: null);
        $message = 'Vorlage gespeichert.';
    } else {
        $message = 'Bitte Name, Betreff und Text ausfüllen.';
        $messageIsError = true;
    }
}

$editId = isset($_GET['edit']) ? (int)$_GET['edit'] : 0;
$edit = $editId ? MaintenanceManager::getTemplateById($editId) : null;
$list = db()->fetchAll("SELECT * FROM maintenance_templates ORDER BY is_default DESC, device_type, name");
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>E-Mail-Vorlagen Wartung - CRM & ERP System</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
</head>
<body>
    <?php include __DIR__ . '/../../templates/header.php'; ?>
    <?php include __DIR__ . '/../../templates/navigation.php'; ?>

    <main class="main-content">
        <div class="page-header">
            <div>
                <h1>E-Mail-Vorlagen</h1>
                <p class="text-muted" style="margin:0;font-size:0.95rem;">Texte für Wartungserinnerungen per E-Mail (Platzhalter wie im Versand-Dialog).</p>
            </div>
            <a href="index.php" class="btn btn-secondary">← Wartungsübersicht</a>
        </div>

        <?php if ($message): ?>
            <div class="alert <?php echo $messageIsError ? 'alert-error' : 'alert-success'; ?>"><?php echo htmlspecialchars($message); ?></div>
        <?php endif; ?>

        <div class="detail-grid">
            <div class="detail-card">
                <h3><?php echo $edit ? 'Vorlage bearbeiten' : 'Neue Vorlage'; ?></h3>
                <form method="post" action="" class="form-container">
                    <?php if ($edit): ?><input type="hidden" name="id" value="<?php echo (int)$edit['id']; ?>"><?php endif; ?>
                    <div class="form-group">
                        <label for="name">Name</label>
                        <input type="text" id="name" name="name" required value="<?php echo htmlspecialchars($edit['name'] ?? ''); ?>">
                    </div>
                    <div class="form-group">
                        <label for="device_type"><?php
                            echo htmlspecialchars(($profileCfg['key'] ?? '') === 'fensterbau' ? 'Gebäudeart (optional)' : 'Objekttyp (optional)');
                        ?></label>
                        <input type="text" id="device_type" name="device_type" value="<?php echo htmlspecialchars($edit['device_type'] ?? ''); ?>" placeholder="<?php
                            echo htmlspecialchars(match ($profileCfg['key'] ?? '') {
                                'fensterbau' => 'z. B. Privat EFH',
                                'pool' => 'z. B. Schwimmbecken',
                                'tile_stone' => 'z. B. Silikonfugen',
                                default => 'z. B. Luftwärmepumpe',
                            });
                        ?>">
                    </div>
                    <div class="form-group">
                        <label for="subject">Betreff</label>
                        <input type="text" id="subject" name="subject" required value="<?php echo htmlspecialchars($edit['subject'] ?? ''); ?>">
                    </div>
                    <div class="form-group">
                        <label for="body">Text</label>
                        <textarea id="body" name="body" rows="12" required><?php echo htmlspecialchars($edit['body'] ?? ''); ?></textarea>
                    </div>
                    <div class="form-group">
                        <label><input type="checkbox" name="is_default" value="1" <?php echo !empty($edit['is_default']) ? 'checked' : ''; ?>> Standard-Vorlage (Fallback)</label>
                    </div>
                    <input type="hidden" name="is_active" value="0">
                    <div class="form-group">
                        <label><input type="checkbox" name="is_active" value="1" <?php echo !isset($edit['is_active']) || $edit['is_active'] ? 'checked' : ''; ?>> Aktiv</label>
                    </div>
                    <div class="form-actions" style="border-top:none;padding-top:0;margin-top:8px;">
                        <button type="submit" class="btn btn-primary">Speichern</button>
                        <?php if ($edit): ?><a href="templates.php" class="btn btn-secondary">Neu</a><?php endif; ?>
                    </div>
                </form>
            </div>

            <div class="detail-card">
                <h3>Vorhandene Vorlagen</h3>
                <div class="data-table-container">
                    <table class="data-table">
                        <thead>
                            <tr><th>Name</th><th>Typ</th><th>Standard</th><th></th></tr>
                        </thead>
                        <tbody>
                            <?php foreach ($list as $t): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($t['name']); ?></td>
                                <td><?php echo htmlspecialchars($t['device_type'] ?? '–'); ?></td>
                                <td><?php echo $t['is_default'] ? 'Ja' : '–'; ?></td>
                                <td class="actions"><a href="templates.php?edit=<?php echo (int)$t['id']; ?>" class="btn btn-sm btn-secondary">Bearbeiten</a></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </main>

    <?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
