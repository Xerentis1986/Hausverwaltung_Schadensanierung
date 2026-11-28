<?php

require_once __DIR__ . '/includes/pos_layout.php';
require_once __DIR__ . '/pos.service.class.php';
require_once __DIR__ . '/hellocash_client.class.php';

pos_bootstrap();
Auth::requireAdmin();

$message = trim((string) ($_GET['success'] ?? $_GET['error'] ?? ''));
$isError = isset($_GET['error']);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_hellocash'])) {
    PosSettings::save($_POST);
    header('Location: settings.php?success=' . urlencode('Einstellungen gespeichert.'));
    exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['test_hellocash'])) {
    if (!empty($_POST['hellocash_api_token'])) {
        PosSettings::save(['hellocash_api_token' => $_POST['hellocash_api_token']]);
    }
    $client = new HelloCashClient(
        trim((string) ($_POST['hellocash_api_token'] ?? PosSettings::getApiToken())),
        trim((string) ($_POST['hellocash_base_url'] ?? PosSettings::getBaseUrl()))
    );
    $testRes = $client->testConnection();
    $param = $testRes['success'] ? 'success' : 'error';
    header('Location: settings.php?' . $param . '=' . urlencode((string) ($testRes['message'] ?? 'Test abgeschlossen')));
    exit;
}

$hcToken = PosSettings::getApiToken();
$hcBaseUrl = PosSettings::getBaseUrl();
$hcCashierId = PosSettings::getCashierId();
$hcRegisterId = PosSettings::getRegisterId();
$hcTestMode = PosSettings::isTestMode();
$hcEmployees = PosService::listHelloCashEmployees();

pos_layout_start('settings', 'Einstellungen');

pos_page_header('Einstellungen', [
    '<a href="../settings/index.php?tab=hellocash" class="btn btn-secondary" target="_blank">Alle CRM-Einstellungen</a>',
    '<a href="sync.php" class="btn btn-secondary">Synchronisation</a>',
]);
?>

<?php if ($message !== ''): ?>
    <div class="alert <?php echo $isError ? 'alert-error' : 'alert-success'; ?>"><?php echo htmlspecialchars($message); ?></div>
<?php endif; ?>

<form method="POST" class="form-section">
    <input type="hidden" name="save_hellocash" value="1">
    <h3>HelloCash API</h3>
    <div class="form-group">
        <label for="hellocash_api_token">API-Token (Bearer)</label>
        <input type="password" id="hellocash_api_token" name="hellocash_api_token" value="<?php echo htmlspecialchars($hcToken); ?>" autocomplete="off">
    </div>
    <div class="form-group">
        <label for="hellocash_base_url">API-Basis-URL</label>
        <input type="url" id="hellocash_base_url" name="hellocash_base_url" value="<?php echo htmlspecialchars($hcBaseUrl); ?>">
    </div>
    <div class="form-group">
        <label for="hellocash_cashier_id">Kassier-ID</label>
        <?php if ($hcEmployees !== []): ?>
            <select id="hellocash_cashier_id" name="hellocash_cashier_id" required>
                <option value="">— wählen —</option>
                <?php foreach ($hcEmployees as $emp): ?>
                    <?php
                    $eid = (int) ($emp['id'] ?? $emp['employee_id'] ?? 0);
                    $ename = trim((string) ($emp['name'] ?? $emp['first_name'] ?? '') . ' ' . (string) ($emp['last_name'] ?? ''));
                    ?>
                    <option value="<?php echo $eid; ?>" <?php echo $hcCashierId === $eid ? 'selected' : ''; ?>><?php echo htmlspecialchars($ename !== '' ? $ename : ('#' . $eid)); ?></option>
                <?php endforeach; ?>
            </select>
        <?php else: ?>
            <input type="number" id="hellocash_cashier_id" name="hellocash_cashier_id" value="<?php echo (int) $hcCashierId; ?>" min="1">
        <?php endif; ?>
    </div>
    <div class="form-group">
        <label for="hellocash_register_id">Register-ID (optional)</label>
        <input type="text" id="hellocash_register_id" name="hellocash_register_id" value="<?php echo htmlspecialchars($hcRegisterId); ?>">
    </div>
    <label><input type="checkbox" name="hellocash_test_mode" value="1" <?php echo $hcTestMode ? 'checked' : ''; ?>> Testmodus</label>
    <div style="margin-top:12px;">
        <button type="submit" class="btn btn-primary">Speichern</button>
    </div>
</form>

<form method="POST" style="margin-top:12px;">
    <input type="hidden" name="test_hellocash" value="1">
    <input type="hidden" name="hellocash_api_token" value="<?php echo htmlspecialchars($hcToken); ?>">
    <input type="hidden" name="hellocash_base_url" value="<?php echo htmlspecialchars($hcBaseUrl); ?>">
    <button type="submit" class="btn btn-secondary">Verbindung testen</button>
</form>

<div class="form-section" style="margin-top:20px;">
    <h3>Weitere Einstellungen</h3>
    <ul class="hc-pos-link-list">
        <li><a href="receipt_editor.php">Beleg-Layout bearbeiten</a></li>
        <li><a href="license.php">POS-Lizenz / Testzeitraum</a></li>
        <li><a href="../settings/index.php?tab=licenses&module=pos">Modul-Lizenz verwalten</a></li>
    </ul>
</div>

<?php pos_layout_end(); ?>
