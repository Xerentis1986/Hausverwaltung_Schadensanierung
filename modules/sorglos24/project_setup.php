<?php
require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/sorglos24.class.php';

initDatabase();
Auth::requireLogin();
$user = Auth::getCurrentUser();
if (!Sorglos24::isOffice((int) ($user['id'] ?? 0))) {
    http_response_code(403);
    echo 'Projektarten und Status pflegt das Büro.';
    exit;
}
$error = '';
$info = '';
try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $action = (string) ($_POST['action'] ?? '');
        if ($action === 'type_save') {
            $id = (int) ($_POST['id'] ?? 0);
            $name = trim((string) ($_POST['name'] ?? ''));
            $code = strtoupper(trim((string) ($_POST['code'] ?? '')));
            $sort = (int) ($_POST['sort_order'] ?? 0);
            $active = !empty($_POST['is_active']) ? 1 : 0;
            if ($name === '' || !preg_match('/^[A-Z0-9]{1,4}$/', $code)) {
                throw new Exception('Bezeichnung und Kürzel (1–4 Zeichen) sind Pflicht.');
            }
            $dup = db()->fetchOne('SELECT id FROM project_types WHERE code = ? AND id <> ?', [$code, $id]);
            if ($dup) {
                throw new Exception('Dieses Kürzel ist schon vergeben.');
            }
            if ($id > 0) {
                $old = db()->fetchOne('SELECT code FROM project_types WHERE id = ?', [$id]);
                if ($old && strtoupper((string) $old['code']) !== $code && Sorglos24::typeHasNumbersThisYear((string) $old['code'])) {
                    throw new Exception('Das Kürzel bleibt, solange in diesem Jahr schon eine Nummer dieser Art existiert.');
                }
                db()->update('project_types', [
                    'name' => $name,
                    'code' => $code,
                    'is_active' => $active,
                    'sort_order' => $sort,
                ], 'id = ?', [$id]);
            } else {
                db()->insert('project_types', [
                    'name' => $name,
                    'code' => $code,
                    'is_active' => $active,
                    'sort_order' => $sort,
                ]);
            }
            $info = 'Projektart gespeichert.';
        } elseif ($action === 'status_save') {
            $id = (int) ($_POST['id'] ?? 0);
            $name = trim((string) ($_POST['name'] ?? ''));
            $sort = (int) ($_POST['sort_order'] ?? 0);
            $active = !empty($_POST['is_active']) ? 1 : 0;
            if ($name === '') {
                throw new Exception('Die Bezeichnung ist Pflicht.');
            }
            if ($id > 0) {
                db()->update('project_statuses', [
                    'name' => $name,
                    'is_active' => $active,
                    'sort_order' => $sort,
                ], 'id = ?', [$id]);
            } else {
                db()->insert('project_statuses', [
                    'name' => $name,
                    'system_key' => null,
                    'is_active' => $active,
                    'sort_order' => $sort,
                ]);
            }
            $info = 'Status gespeichert.';
        } elseif ($action === 'blocks') {
            $keys = ['leistung', 'maengel', 'empfehlungen', 'trocken', 'weitere', 'zeit', 'material', 'positionen', 'fotos'];
            $payload = [];
            foreach ($keys as $key) {
                $payload[$key] = trim((string) ($_POST[$key] ?? ''));
            }
            Sorglos24::saveSetting('work_report_blocks', json_encode($payload, JSON_UNESCAPED_UNICODE));
            $info = 'Bezeichnungen des Arbeitsberichts gespeichert.';
        }
    }
} catch (Exception $e) {
    $error = $e->getMessage();
}
$types = Sorglos24::projectTypes(false);
$statuses = Sorglos24::projectStatuses(false);
$titles = Sorglos24::workReportTitles();
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <title>Projektarten und Status</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
</head>
<body>
<?php include __DIR__ . '/../../templates/header.php'; ?>
<?php include __DIR__ . '/../../templates/navigation.php'; ?>
<main class="main-content">
    <div class="page-header">
        <h1>Projektarten und Status</h1>
        <a class="btn btn-secondary" href="../projects/index.php">Zur Projektliste</a>
    </div>
    <?php if ($error): ?><div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>
    <?php if ($info): ?><div class="alert alert-success"><?php echo htmlspecialchars($info); ?></div><?php endif; ?>

    <h2>Projektarten</h2>
    <table class="data-table">
        <thead><tr><th>Bezeichnung</th><th>Kürzel</th><th>Sortierung</th><th>Aktiv</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($types as $type): if ((int) ($type['id'] ?? 0) <= 0) continue; ?>
            <tr>
                <td colspan="5">
                    <form method="post" class="form-row">
                        <input type="hidden" name="action" value="type_save">
                        <input type="hidden" name="id" value="<?php echo (int) $type['id']; ?>">
                        <input type="text" name="name" value="<?php echo htmlspecialchars((string) $type['name']); ?>" required>
                        <input type="text" name="code" value="<?php echo htmlspecialchars((string) $type['code']); ?>" maxlength="4" required>
                        <input type="number" name="sort_order" value="<?php echo (int) $type['sort_order']; ?>">
                        <label><input type="checkbox" name="is_active" value="1" <?php echo !empty($type['is_active']) ? 'checked' : ''; ?>> aktiv</label>
                        <button class="btn btn-secondary" type="submit">Speichern</button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <form method="post" class="form-section">
        <h3>Neue Art</h3>
        <input type="hidden" name="action" value="type_save">
        <input type="text" name="name" placeholder="Bezeichnung" required>
        <input type="text" name="code" placeholder="Kürzel" maxlength="4" required>
        <input type="number" name="sort_order" value="100">
        <label><input type="checkbox" name="is_active" value="1" checked> aktiv</label>
        <button class="btn btn-primary" type="submit">Anlegen</button>
    </form>

    <h2>Statuswerte</h2>
    <p class="hint">Prüfung und Mängel sind keine Projektstatus. Deaktivierte Werte bleiben an bestehenden Projekten sichtbar.</p>
    <table class="data-table">
        <tbody>
        <?php foreach ($statuses as $status): if ((int) ($status['id'] ?? 0) <= 0) continue; ?>
            <tr>
                <td>
                    <form method="post" class="form-row">
                        <input type="hidden" name="action" value="status_save">
                        <input type="hidden" name="id" value="<?php echo (int) $status['id']; ?>">
                        <input type="text" name="name" value="<?php echo htmlspecialchars((string) $status['name']); ?>" required>
                        <input type="number" name="sort_order" value="<?php echo (int) $status['sort_order']; ?>">
                        <label><input type="checkbox" name="is_active" value="1" <?php echo !empty($status['is_active']) ? 'checked' : ''; ?>> aktiv</label>
                        <button class="btn btn-secondary" type="submit">Speichern</button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <form method="post" class="form-section">
        <h3>Neuer Status</h3>
        <input type="hidden" name="action" value="status_save">
        <input type="text" name="name" placeholder="Bezeichnung" required>
        <input type="number" name="sort_order" value="100">
        <label><input type="checkbox" name="is_active" value="1" checked> aktiv</label>
        <button class="btn btn-primary" type="submit">Anlegen</button>
    </form>

    <form method="post" class="form-section">
        <h3>Arbeitsbericht, Bezeichnungen</h3>
        <input type="hidden" name="action" value="blocks">
        <?php foreach ($titles as $key => $label): ?>
            <label><?php echo htmlspecialchars($key); ?>
                <input type="text" name="<?php echo htmlspecialchars($key); ?>" value="<?php echo htmlspecialchars($label); ?>">
            </label>
        <?php endforeach; ?>
        <button class="btn btn-primary" type="submit">Bezeichnungen speichern</button>
    </form>
</main>
<?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
