<?php
/**
 * Wartung durchführen – Protokoll mit Checkliste (profilabhängig)
 */

require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/maintenance.class.php';

initDatabase();
Auth::requireLogin();

MaintenanceManager::ensureProfileTemplates();
$profileCfg = MaintenanceManager::getProfileConfig();
$isPool = ($profileCfg['key'] ?? '') === 'pool';

$equipmentId = isset($_GET['equipment_id']) ? (int) $_GET['equipment_id'] : 0;
$reminderId = isset($_GET['reminder_id']) ? (int) $_GET['reminder_id'] : 0;
$logId = isset($_GET['id']) ? (int) $_GET['id'] : 0;

$existingLog = $logId ? MaintenanceManager::getServiceLogById($logId) : null;
$equipment = null;
$reminder = null;

if ($existingLog) {
    $equipmentId = (int) $existingLog['equipment_id'];
    $equipment = MaintenanceManager::getEquipmentById($equipmentId);
} elseif ($equipmentId) {
    $equipment = MaintenanceManager::getEquipmentById($equipmentId);
}

if ($reminderId && !$existingLog) {
    $reminder = MaintenanceManager::getReminderRowForActions($reminderId);
    if (!$reminder) {
        header('Location: reminders.php?error=' . urlencode('Erinnerung nicht gefunden'));
        exit;
    }
    $equipmentId = (int) $reminder['equipment_id'];
    $equipment = MaintenanceManager::getEquipmentById($equipmentId);
}

if (!$equipment) {
    $itemLabel = (string) ($profileCfg['item_label'] ?? 'Objekt');
    header('Location: equipment.php?error=' . urlencode($itemLabel . ' nicht gefunden'));
    exit;
}

$serviceTypes = $profileCfg['service_types'] ?? ['routine' => 'Regelwartung'];
$defaultServiceType = 'routine';
if ($existingLog) {
    $defaultServiceType = (string) ($existingLog['service_type'] ?? 'routine');
} elseif ($reminder && $isPool) {
    $dtype = (string) ($equipment['device_type'] ?? '');
    if (strpos($dtype, 'Saison') !== false && (int) date('n') <= 4) {
        $defaultServiceType = 'spring_startup';
    } elseif (strpos($dtype, 'Saison') !== false && (int) date('n') >= 9) {
        $defaultServiceType = 'winterize';
    }
}

$error = '';
$isEdit = $existingLog !== null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $payload = [
        'equipment_id' => $equipmentId,
        'reminder_id' => $reminderId ?: null,
        'service_type' => $_POST['service_type'] ?? 'routine',
        'performed_at' => $_POST['performed_at'] ?? date('Y-m-d'),
        'ph_value' => $_POST['ph_value'] ?? null,
        'free_chlorine' => $_POST['free_chlorine'] ?? null,
        'total_alkalinity' => $_POST['total_alkalinity'] ?? null,
        'cyanuric_acid' => $_POST['cyanuric_acid'] ?? null,
        'water_temp_c' => $_POST['water_temp_c'] ?? null,
        'checklist' => $_POST['checklist'] ?? [],
        'notes' => $_POST['notes'] ?? '',
        'customer_notified' => !empty($_POST['customer_notified']),
    ];

    $result = $isEdit
        ? MaintenanceManager::updateServiceLog($logId, $payload)
        : MaintenanceManager::recordServiceLog($payload);

    if (!empty($result['success'])) {
        $msg = $isEdit ? 'Wartungsprotokoll aktualisiert.' : 'Wartung protokolliert.';
        if (!$isEdit && !empty($result['next_maintenance_date'])) {
            $msg .= ' Nächste Wartung: ' . date('d.m.Y', strtotime($result['next_maintenance_date'])) . '.';
        }
        header('Location: service_logs.php?equipment_id=' . $equipmentId . '&success=' . urlencode($msg));
        exit;
    }
    $error = $result['message'] ?? 'Speichern fehlgeschlagen';
}

$selectedType = $_POST['service_type'] ?? $defaultServiceType;
$checklistItems = MaintenanceManager::getChecklistForServiceType($selectedType);
$savedChecklist = [];
if ($existingLog) {
    $decoded = json_decode((string) ($existingLog['checklist_json'] ?? ''), true);
    if (is_array($decoded)) {
        $savedChecklist = $decoded;
    }
}
$existing = is_array($existingLog) ? $existingLog : [];
$formValues = [
    'performed_at' => $_POST['performed_at'] ?? ($existing['performed_at'] ?? date('Y-m-d')),
    'ph_value' => $_POST['ph_value'] ?? ($existing['ph_value'] ?? ''),
    'free_chlorine' => $_POST['free_chlorine'] ?? ($existing['free_chlorine'] ?? ''),
    'total_alkalinity' => $_POST['total_alkalinity'] ?? ($existing['total_alkalinity'] ?? ''),
    'cyanuric_acid' => $_POST['cyanuric_acid'] ?? ($existing['cyanuric_acid'] ?? ''),
    'water_temp_c' => $_POST['water_temp_c'] ?? ($existing['water_temp_c'] ?? ''),
    'notes' => $_POST['notes'] ?? ($existing['notes'] ?? ''),
    'customer_notified' => isset($_POST['customer_notified'])
        ? !empty($_POST['customer_notified'])
        : !empty($existing['customer_notified']),
];
$customerName = trim(($equipment['company_name'] ?? '') ?: (($equipment['first_name'] ?? '') . ' ' . ($equipment['last_name'] ?? '')));
$backUrl = $isEdit
    ? ('service_logs.php?equipment_id=' . (int) $equipmentId)
    : ($reminderId ? 'reminders.php' : 'equipment.php');?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $isEdit ? 'Wartung bearbeiten' : 'Wartung durchführen'; ?> - CRM & ERP</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <style>
        .checklist-grid { display: grid; gap: 8px; margin-top: 8px; }
        .checklist-grid label { display: flex; align-items: flex-start; gap: 10px; padding: 8px 10px; border: 1px solid var(--border-color); border-radius: var(--radius); background: #fff; cursor: pointer; }
        .checklist-grid label:hover { border-color: #bcd6ff; background: #f8fbff; }
        .water-values-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(140px, 1fr)); gap: 12px; }
        .pool-meta { display: flex; flex-wrap: wrap; gap: 8px; margin: 0 0 1rem; }
        .pool-meta span { background: #eef4ff; color: #1d4ed8; padding: 4px 10px; border-radius: 999px; font-size: 0.88rem; }
    </style>
</head>
<body>
<?php include __DIR__ . '/../../templates/header.php'; ?>
<?php include __DIR__ . '/../../templates/navigation.php'; ?>

<main class="main-content">
    <div class="page-header">
        <div>
            <h1><?php echo $isEdit ? 'Wartung bearbeiten' : 'Wartung durchführen'; ?></h1>
            <p class="text-muted" style="margin:0;"><?php echo htmlspecialchars($equipment['name']); ?> · <?php echo htmlspecialchars($customerName); ?></p>
        </div>
        <a href="<?php echo htmlspecialchars($backUrl); ?>" class="btn btn-secondary">← Zurück</a>
    </div>

    <?php if ($error): ?><div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>

    <?php if ($isPool): ?>
    <div class="pool-meta">
        <?php if (!empty($equipment['pool_volume_m3'])): ?>
            <span><?php echo htmlspecialchars((string) $equipment['pool_volume_m3']); ?> m³</span>
        <?php endif; ?>
        <?php if (!empty($equipment['device_type'])): ?>
            <span><?php echo htmlspecialchars($equipment['device_type']); ?></span>
        <?php endif; ?>
        <?php if (!empty($equipment['location'])): ?>
            <span><?php echo htmlspecialchars($equipment['location']); ?></span>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <form method="post" class="form-container" id="service-form">
        <div class="form-sections">
            <div class="form-section">
                <h3>Termin & Art</h3>
                <div class="form-row">
                    <div class="form-group">
                        <label for="performed_at">Durchgeführt am *</label>
                        <input type="date" id="performed_at" name="performed_at" required value="<?php echo htmlspecialchars((string) $formValues['performed_at']); ?>">
                    </div>
                    <div class="form-group">
                        <label for="service_type">Wartungsart *</label>
                        <select id="service_type" name="service_type" required>
                            <?php foreach ($serviceTypes as $key => $label): ?>
                                <option value="<?php echo htmlspecialchars($key); ?>" <?php echo $selectedType === $key ? 'selected' : ''; ?>><?php echo htmlspecialchars($label); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
            </div>

            <?php if ($isPool): ?>
            <div class="form-section">
                <h3>Wasserwerte</h3>
                <p class="text-muted" style="margin-top:0;">Optional – für Protokoll und Kundenberatung dokumentieren.</p>
                <div class="water-values-grid">
                    <div class="form-group">
                        <label for="ph_value">pH-Wert</label>
                        <input type="number" step="0.01" min="6" max="9" id="ph_value" name="ph_value" placeholder="7.2" value="<?php echo htmlspecialchars((string) $formValues['ph_value']); ?>">
                    </div>
                    <div class="form-group">
                        <label for="free_chlorine">Freies Chlor (mg/l)</label>
                        <input type="number" step="0.01" min="0" id="free_chlorine" name="free_chlorine" placeholder="1.0" value="<?php echo htmlspecialchars((string) $formValues['free_chlorine']); ?>">
                    </div>
                    <div class="form-group">
                        <label for="total_alkalinity">Gesamtalkalität (mg/l)</label>
                        <input type="number" step="1" min="0" id="total_alkalinity" name="total_alkalinity" placeholder="100" value="<?php echo htmlspecialchars((string) $formValues['total_alkalinity']); ?>">
                    </div>
                    <div class="form-group">
                        <label for="cyanuric_acid">Cyanursäure (mg/l)</label>
                        <input type="number" step="1" min="0" id="cyanuric_acid" name="cyanuric_acid" value="<?php echo htmlspecialchars((string) $formValues['cyanuric_acid']); ?>">
                    </div>
                    <div class="form-group">
                        <label for="water_temp_c">Wassertemp. (°C)</label>
                        <input type="number" step="0.1" id="water_temp_c" name="water_temp_c" value="<?php echo htmlspecialchars((string) $formValues['water_temp_c']); ?>">
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <div class="form-section">
                <h3>Checkliste</h3>
                <div class="checklist-grid" id="checklist-container">
                    <?php foreach ($checklistItems as $item): ?>
                        <label>
                            <input type="checkbox" name="checklist[]" value="<?php echo htmlspecialchars($item); ?>" <?php echo in_array($item, $savedChecklist, true) ? 'checked' : ''; ?>>
                            <span><?php echo htmlspecialchars($item); ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
                <?php if ($checklistItems === []): ?>
                    <p class="text-muted">Keine Checkliste für diese Wartungsart hinterlegt.</p>
                <?php endif; ?>
            </div>

            <div class="form-section">
                <h3>Notizen</h3>
                <div class="form-group">
                    <textarea name="notes" rows="4" placeholder="Befund, Empfehlungen, verbrauchte Materialien…"><?php echo htmlspecialchars((string) $formValues['notes']); ?></textarea>
                </div>
                <label style="display:flex;align-items:center;gap:8px;margin-top:8px;">
                    <input type="checkbox" name="customer_notified" value="1" <?php echo !empty($formValues['customer_notified']) ? 'checked' : ''; ?>>
                    Kunde über Ergebnis informiert
                </label>
            </div>
        </div>

        <div class="form-actions">
            <button type="submit" class="btn btn-primary"><?php echo $isEdit ? 'Änderungen speichern' : 'Wartung speichern & Folgetermin planen'; ?></button>
            <?php if ($isEdit): ?>
                <a href="service_pdf.php?id=<?php echo (int) $logId; ?>" class="btn btn-secondary" target="_blank">PDF-Bericht</a>
            <?php endif; ?>
            <a href="equipment_form.php?id=<?php echo (int) $equipmentId; ?>" class="btn btn-secondary"><?php echo htmlspecialchars($profileCfg['item_label'] ?? 'Objekt'); ?> bearbeiten</a>
        </div>
    </form>
</main>

<?php if ($isPool): ?>
<script>
(function () {
    var checklists = <?php echo json_encode($profileCfg['checklists'] ?? [], JSON_UNESCAPED_UNICODE); ?>;
    var select = document.getElementById('service_type');
    var container = document.getElementById('checklist-container');
    if (!select || !container) return;

    select.addEventListener('change', function () {
        var items = checklists[this.value] || checklists.routine || [];
        container.innerHTML = '';
        items.forEach(function (item) {
            var label = document.createElement('label');
            var cb = document.createElement('input');
            cb.type = 'checkbox';
            cb.name = 'checklist[]';
            cb.value = item;
            var span = document.createElement('span');
            span.textContent = item;
            label.appendChild(cb);
            label.appendChild(span);
            container.appendChild(label);
        });
    });
})();
</script>
<?php endif; ?>

<?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
