<?php
/**
 * Anlage erfassen / bearbeiten
 */

require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/maintenance.class.php';
require_once __DIR__ . '/../customers/customer.class.php';

initDatabase();
Auth::requireLogin();
MaintenanceManager::ensureProfileTemplates();
$profileCfg = MaintenanceManager::getProfileConfig();

$equipmentId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$equipment = null;
$isEdit = false;
$prefillCustomer = isset($_GET['customer_id']) ? (int)$_GET['customer_id'] : 0;
$contextProjectId = isset($_GET['project_id']) ? (int)$_GET['project_id'] : 0;
$contextProject = null;
if ($contextProjectId) {
    $contextProject = db()->fetchOne(
        'SELECT id, customer_id, name, project_number FROM projects WHERE id = ?',
        [$contextProjectId]
    );
    if (!$contextProject) {
        header('Location: equipment.php?error=' . urlencode('Projekt nicht gefunden'));
        exit;
    }
}

if ($equipmentId) {
    $equipment = MaintenanceManager::getEquipmentById($equipmentId);
    if (!$equipment) {
        header('Location: equipment.php?error=' . urlencode(($profileCfg['item_label'] ?? 'Objekt') . ' nicht gefunden'));
        exit;
    }
    $isEdit = true;
}

$customers = Customer::getAll(['status' => 'active'], 2000, 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedProjectId = isset($_POST['project_id']) ? (int)$_POST['project_id'] : 0;
    $custId = (int)$_POST['customer_id'];
    if ($postedProjectId > 0) {
        $pv = db()->fetchOne('SELECT customer_id FROM projects WHERE id = ?', [$postedProjectId]);
        if (!$pv || (int)$pv['customer_id'] !== $custId) {
            $redir = 'equipment_form.php?error=' . urlencode('Projekt passt nicht zum gewählten Kunden.');
            if ($postedProjectId) {
                $redir .= '&project_id=' . $postedProjectId;
            }
            header('Location: ' . $redir);
            exit;
        }
    }
    $data = [
        'customer_id' => $custId,
        'name' => trim($_POST['name'] ?? ''),
        'device_type' => trim($_POST['device_type'] ?? ''),
        'manufacturer' => trim($_POST['manufacturer'] ?? '') ?: null,
        'model' => trim($_POST['model'] ?? '') ?: null,
        'serial_number' => trim($_POST['serial_number'] ?? '') ?: null,
        'installation_date' => $_POST['installation_date'] ?: null,
        'location' => trim($_POST['location'] ?? '') ?: null,
        'warranty_until' => $_POST['warranty_until'] ?: null,
        'maintenance_interval_months' => (int)($_POST['maintenance_interval_months'] ?? 12),
        'reminder_lead_days' => (int)($_POST['reminder_lead_days'] ?? 14),
        'default_contact_method' => ($_POST['default_contact_method'] ?? 'email') === 'phone' ? 'phone' : 'email',
        'notes' => trim($_POST['notes'] ?? '') ?: null,
        'created_by' => $_SESSION['user_id'] ?? null,
    ];
    if (!empty($profileCfg['show_pool_fields']) && db()->columnExists('equipment', 'pool_type')) {
        $data['pool_type'] = trim($_POST['pool_type'] ?? '') ?: null;
        $data['pool_volume_m3'] = $_POST['pool_volume_m3'] !== '' ? $_POST['pool_volume_m3'] : null;
        $data['water_care_system'] = trim($_POST['water_care_system'] ?? '') ?: null;
        $data['season_mode'] = trim($_POST['season_mode'] ?? 'year_round') ?: 'year_round';
    }
    if ($postedProjectId > 0 && db()->columnExists('equipment', 'project_id')) {
        $data['project_id'] = $postedProjectId;
    }
    $redirectProject = $postedProjectId > 0 && db()->columnExists('equipment', 'project_id') ? $postedProjectId : 0;
    if ($isEdit) {
        MaintenanceManager::updateEquipment($equipmentId, $data);
        if ($redirectProject) {
            header('Location: ../projects/view.php?id=' . $redirectProject . '&tab=maintenance&success=' . urlencode(($profileCfg['item_label'] ?? 'Objekt') . ' aktualisiert'));
        } else {
            header('Location: equipment.php?success=' . urlencode(($profileCfg['item_label'] ?? 'Objekt') . ' aktualisiert'));
        }
        exit;
    }
    MaintenanceManager::createEquipment($data);
    if ($redirectProject) {
        header('Location: ../projects/view.php?id=' . $redirectProject . '&tab=maintenance&success=' . urlencode(($profileCfg['item_label'] ?? 'Objekt') . ' erfasst; Erinnerung angelegt'));
    } else {
        header('Location: equipment.php?success=' . urlencode(($profileCfg['item_label'] ?? 'Objekt') . ' erfasst; Erinnerung angelegt'));
    }
    exit;
}

$selCustomer = $equipment['customer_id'] ?? ($contextProject ? (int)$contextProject['customer_id'] : ($prefillCustomer ?: ''));
$lockedFromProject = ($contextProject && !$isEdit);
$itemLabel = (string)($profileCfg['item_label'] ?? 'Anlage');
$htmlTitle = $isEdit ? ($itemLabel . ' bearbeiten') : ($itemLabel . ' erfassen');
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($htmlTitle); ?> - CRM & ERP System</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
</head>
<body>
    <?php include __DIR__ . '/../../templates/header.php'; ?>
    <?php include __DIR__ . '/../../templates/navigation.php'; ?>

    <main class="main-content">
        <div class="page-header">
            <h1><?php echo htmlspecialchars($htmlTitle); ?></h1>
            <?php if ($contextProject && !$isEdit): ?>
                <a href="../projects/view.php?id=<?php echo (int)$contextProject['id']; ?>&tab=maintenance" class="btn btn-secondary">← Zurück zum Projekt</a>
            <?php else: ?>
                <a href="equipment.php" class="btn btn-secondary">← Zurück zur Liste</a>
            <?php endif; ?>
        </div>

        <?php if (!empty($_GET['error'])): ?>
            <div class="alert alert-error"><?php echo htmlspecialchars($_GET['error']); ?></div>
        <?php endif; ?>

        <form method="post" action="" class="form-container">
            <div class="form-sections">
                <div class="form-section">
                    <h3><?php echo htmlspecialchars($itemLabel); ?></h3>
                    <?php if ($lockedFromProject): ?>
                        <input type="hidden" name="customer_id" value="<?php echo (int)$contextProject['customer_id']; ?>">
                        <input type="hidden" name="project_id" value="<?php echo (int)$contextProject['id']; ?>">
                        <div class="form-group">
                            <label>Projekt</label>
                            <p style="margin:0;"><strong><?php echo htmlspecialchars($contextProject['project_number'] . ' – ' . $contextProject['name']); ?></strong></p>
                            <p class="text-muted" style="margin:0.25rem 0 0;"><?php echo htmlspecialchars($itemLabel); ?> wird diesem Projekt und dem zugehörigen Kunden zugeordnet.</p>
                        </div>
                    <?php else: ?>
                        <div class="form-group">
                            <label for="customer_id">Kunde *</label>
                            <select id="customer_id" name="customer_id" required>
                                <option value="">– Kunde wählen –</option>
                                <?php foreach ($customers as $c):
                                    $label = $c['company_name'] ?? trim(($c['first_name'] ?? '') . ' ' . ($c['last_name'] ?? ''));
                                ?>
                                    <option value="<?php echo (int)$c['id']; ?>" <?php echo (string)$selCustomer === (string)$c['id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($label); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <?php
                        $eqProjectId = (int)($equipment['project_id'] ?? 0);
                        if ($eqProjectId > 0 && db()->columnExists('equipment', 'project_id')):
                        ?>
                            <input type="hidden" name="project_id" value="<?php echo $eqProjectId; ?>">
                            <p class="text-muted" style="margin-top:0;">Projektbezug bleibt erhalten (ID <?php echo $eqProjectId; ?>). Zum Wechseln des Projekts die Zuordnung später in der Datenbank anpassen oder <?php echo htmlspecialchars($itemLabel); ?> löschen und neu anlegen.</p>
                        <?php endif; ?>
                    <?php endif; ?>
                    <div class="form-row">
                        <div class="form-group">
                            <label for="name">Bezeichnung *</label>
                            <input type="text" id="name" name="name" required value="<?php echo htmlspecialchars($equipment['name'] ?? ''); ?>" placeholder="<?php
                                echo htmlspecialchars((string) ($profileCfg['name_placeholder'] ?? 'z. B. Bezeichnung'));
                            ?>">
                        </div>
                        <div class="form-group">
                            <label for="device_type"><?php
                                echo htmlspecialchars((string) ($profileCfg['type_label'] ?? 'Objekttyp *'));
                            ?></label>
                            <select id="device_type" name="device_type" required>
                                <?php
                                $types = $profileCfg['types'] ?? ['Sonstiges'];
                                $cur = $equipment['device_type'] ?? '';
                                if ($cur !== '' && !in_array($cur, $types, true)) {
                                    array_unshift($types, $cur);
                                }
                                ?>
                                <option value="">– <?php echo htmlspecialchars(rtrim((string) ($profileCfg['type_label'] ?? 'Typ'), ' *')); ?> –</option>
                                <?php foreach ($types as $t): ?>
                                    <option value="<?php echo htmlspecialchars($t); ?>" <?php echo $cur === $t ? 'selected' : ''; ?>><?php echo htmlspecialchars($t); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <?php if (!empty($profileCfg['show_manufacturer_fields'])): ?>
                    <div class="form-row">
                        <div class="form-group">
                            <label for="manufacturer">Hersteller</label>
                            <input type="text" id="manufacturer" name="manufacturer" value="<?php echo htmlspecialchars($equipment['manufacturer'] ?? ''); ?>">
                        </div>
                        <div class="form-group">
                            <label for="model">Modell</label>
                            <input type="text" id="model" name="model" value="<?php echo htmlspecialchars($equipment['model'] ?? ''); ?>">
                        </div>
                        <div class="form-group">
                            <label for="serial_number">Seriennummer</label>
                            <input type="text" id="serial_number" name="serial_number" value="<?php echo htmlspecialchars($equipment['serial_number'] ?? ''); ?>">
                        </div>
                    </div>
                    <?php endif; ?>
                    <?php if (!empty($profileCfg['show_pool_fields']) && db()->columnExists('equipment', 'pool_type')): ?>
                    <div class="form-row">
                        <div class="form-group">
                            <label for="pool_type">Beckentyp</label>
                            <select id="pool_type" name="pool_type">
                                <option value="">– wählen –</option>
                                <?php
                                $poolTypes = $profileCfg['pool_types'] ?? [];
                                $curPoolType = $equipment['pool_type'] ?? '';
                                foreach ($poolTypes as $pk => $plabel):
                                ?>
                                    <option value="<?php echo htmlspecialchars($pk); ?>" <?php echo $curPoolType === $pk ? 'selected' : ''; ?>><?php echo htmlspecialchars($plabel); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="pool_volume_m3">Wasservolumen (m³)</label>
                            <input type="number" step="0.01" min="0" id="pool_volume_m3" name="pool_volume_m3" value="<?php echo htmlspecialchars((string)($equipment['pool_volume_m3'] ?? '')); ?>">
                        </div>
                        <div class="form-group">
                            <label for="water_care_system">Wasserpflege</label>
                            <select id="water_care_system" name="water_care_system">
                                <option value="">– wählen –</option>
                                <?php
                                $careSystems = $profileCfg['water_care_systems'] ?? [];
                                $curCare = $equipment['water_care_system'] ?? '';
                                foreach ($careSystems as $ck => $clabel):
                                ?>
                                    <option value="<?php echo htmlspecialchars($ck); ?>" <?php echo $curCare === $ck ? 'selected' : ''; ?>><?php echo htmlspecialchars($clabel); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="season_mode">Betriebsart</label>
                            <select id="season_mode" name="season_mode">
                                <?php
                                $seasonModes = $profileCfg['season_modes'] ?? [];
                                $curSeason = $equipment['season_mode'] ?? 'year_round';
                                foreach ($seasonModes as $sk => $slabel):
                                ?>
                                    <option value="<?php echo htmlspecialchars($sk); ?>" <?php echo $curSeason === $sk ? 'selected' : ''; ?>><?php echo htmlspecialchars($slabel); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <?php endif; ?>
                    <div class="form-group">
                        <label for="location">Installationsort</label>
                        <input type="text" id="location" name="location" value="<?php echo htmlspecialchars($equipment['location'] ?? ''); ?>">
                    </div>
                </div>

                <div class="form-section">
                    <h3>Wartung & Erinnerung</h3>
                    <p class="text-muted" style="margin-top:0;"><?php echo htmlspecialchars($profileCfg['module_subtitle']); ?></p>
                    <p class="text-muted" style="margin-top:0;"><?php echo htmlspecialchars($profileCfg['legal_note']); ?></p>
                    <div class="form-row">
                        <div class="form-group">
                            <label for="installation_date">Installationsdatum *</label>
                            <input type="date" id="installation_date" name="installation_date" required value="<?php echo htmlspecialchars($equipment['installation_date'] ?? date('Y-m-d')); ?>">
                        </div>
                        <div class="form-group">
                            <label for="warranty_until">Garantie bis</label>
                            <input type="date" id="warranty_until" name="warranty_until" value="<?php echo htmlspecialchars($equipment['warranty_until'] ?? ''); ?>">
                        </div>
                        <div class="form-group">
                            <label for="maintenance_interval_months">Wartungsintervall (Monate) *</label>
                            <input type="number" id="maintenance_interval_months" name="maintenance_interval_months" min="1" max="120" required value="<?php echo htmlspecialchars((string)($equipment['maintenance_interval_months'] ?? ($profileCfg['key'] === 'pool' ? 6 : 12))); ?>">
                            <?php if (!empty($profileCfg['interval_presets'])): ?>
                                <div style="margin-top:8px;display:flex;flex-wrap:wrap;gap:6px;">
                                    <?php foreach ($profileCfg['interval_presets'] as $preset): ?>
                                        <button type="button" class="btn btn-sm btn-secondary interval-preset" data-months="<?php echo (int) $preset['months']; ?>"><?php echo htmlspecialchars($preset['label']); ?></button>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label for="reminder_lead_days">Erinnerung (Tage vor fälliger Wartung)</label>
                            <input type="number" id="reminder_lead_days" name="reminder_lead_days" min="0" max="366" value="<?php echo htmlspecialchars((string)($equipment['reminder_lead_days'] ?? 14)); ?>">
                        </div>
                        <div class="form-group">
                            <label>Geplanter Kundenkontakt (Voreinstellung)</label>
                            <div style="margin-top:8px;">
                                <label style="margin-right:16px;"><input type="radio" name="default_contact_method" value="email" <?php echo (($equipment['default_contact_method'] ?? 'email') === 'email') ? 'checked' : ''; ?>> E-Mail (Vorlage)</label>
                                <label><input type="radio" name="default_contact_method" value="phone" <?php echo (($equipment['default_contact_method'] ?? '') === 'phone') ? 'checked' : ''; ?>> Anruf</label>
                            </div>
                        </div>
                    </div>
                    <?php if ($isEdit && !empty($equipment['next_maintenance_date'])): ?>
                        <p><strong>Nächste Wartung (berechnet):</strong> <?php echo date('d.m.Y', strtotime($equipment['next_maintenance_date'])); ?></p>
                    <?php endif; ?>
                </div>

                <div class="form-section">
                    <h3>Notizen</h3>
                    <div class="form-group">
                        <textarea name="notes" rows="4" placeholder="Interne Hinweise…"><?php echo htmlspecialchars($equipment['notes'] ?? ''); ?></textarea>
                    </div>
                </div>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary"><?php echo $isEdit ? 'Speichern' : (htmlspecialchars($itemLabel) . ' speichern'); ?></button>
                <a href="equipment.php" class="btn btn-secondary">Abbrechen</a>
            </div>
        </form>
    </main>

    <?php include __DIR__ . '/../../templates/footer.php'; ?>
    <script>
    document.querySelectorAll('.interval-preset').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var input = document.getElementById('maintenance_interval_months');
            if (input) input.value = this.dataset.months;
        });
    });
    </script>
</body>
</html>
