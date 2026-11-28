<?php
declare(strict_types=1);

require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/crm_suite.class.php';

initDatabase();
Auth::requireLogin();

if (!Auth::isAdmin() && !Auth::isManager()) {
    header('Location: index.php?error=' . urlencode('Keine Berechtigung.'));
    exit;
}

$error = '';
$success = $_GET['success'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = (int) ($_POST['id'] ?? 0);
    $active = !empty($_POST['is_active']);
    $config = [];
    foreach ($_POST['config'] ?? [] as $key => $val) {
        $config[(string) $key] = trim((string) $val);
    }
    try {
        CrmSuite::saveIntegration($id, $config, $active);
        header('Location: integrations.php?success=' . urlencode('Schnittstelle gespeichert.'));
        exit;
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

$integrations = CrmSuite::getIntegrations();
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <title>Schnittstellen</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
</head>
<body>
<?php include __DIR__ . '/../../templates/header.php'; ?>
<?php include __DIR__ . '/../../templates/navigation.php'; ?>
<main class="main-content">
    <div class="page-header">
        <h1>Schnittstellen (Stubs)</h1>
        <a href="index.php" class="btn btn-secondary">← CRM Suite</a>
    </div>

    <?php if ($success): ?><div class="alert alert-success"><?php echo htmlspecialchars((string) $success); ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>

    <p class="hint">Vorbereitete Integrations-Endpunkte für DATEV, Kalender, WhatsApp und Webhooks. Aktivieren und konfigurieren Sie die Stubs für spätere Anbindung.</p>

    <?php foreach ($integrations as $int): ?>
        <?php $cfg = json_decode((string) ($int['config_json'] ?? '{}'), true) ?: []; ?>
        <div class="detail-card" style="margin-bottom:1rem;">
            <h3><?php echo htmlspecialchars((string) $int['title']); ?></h3>
            <p class="hint">Provider: <?php echo htmlspecialchars((string) $int['provider']); ?></p>
            <form method="post">
                <input type="hidden" name="id" value="<?php echo (int) $int['id']; ?>">
                <label><input type="checkbox" name="is_active" value="1" <?php echo !empty($int['is_active']) ? 'checked' : ''; ?>> Aktiv</label>
                <div class="form-group" style="margin-top:.75rem;">
                    <label>API-URL / Endpoint</label>
                    <input type="text" name="config[endpoint_url]" value="<?php echo htmlspecialchars((string) ($cfg['endpoint_url'] ?? '')); ?>" placeholder="https://…">
                </div>
                <div class="form-group">
                    <label>API-Schlüssel / Token</label>
                    <input type="text" name="config[api_key]" value="<?php echo htmlspecialchars((string) ($cfg['api_key'] ?? '')); ?>">
                </div>
                <div class="form-group">
                    <label>Notiz</label>
                    <input type="text" name="config[note]" value="<?php echo htmlspecialchars((string) ($cfg['note'] ?? '')); ?>">
                </div>
                <button type="submit" class="btn btn-primary">Speichern</button>
            </form>
        </div>
    <?php endforeach; ?>

    <?php if (!$integrations): ?>
        <p>Keine Schnittstellen in der Datenbank. Bitte DB-Update 2.34.0 ausführen.</p>
    <?php endif; ?>
</main>
<?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
