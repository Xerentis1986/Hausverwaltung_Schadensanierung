<?php
require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/sorglos24.class.php';

initDatabase();
Auth::requireLogin();
$user = Auth::getCurrentUser();
$userId = (int) ($user['id'] ?? 0);
$field = isset($_GET['field']) || isset($_POST['field_mode']);
$fieldQs = $field ? '&field=1' : '';
$error = '';
$projectId = (int) ($_GET['project_id'] ?? $_POST['project_id'] ?? 0);
$reportId = (int) ($_GET['id'] ?? $_POST['report_id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $savedId = 0;
    try {
        $reportId = Sorglos24::saveWorkReport($_POST, $userId, $_FILES, $savedId);
        header('Location: work_report.php?id=' . $reportId . $fieldQs . '&saved=1');
        exit;
    } catch (Exception $e) {
        if ($savedId > 0) {
            header('Location: work_report.php?id=' . $savedId . $fieldQs . '&photo_error=' . rawurlencode($e->getMessage()));
            exit;
        }
        $error = $e->getMessage();
        $projectId = (int) ($_POST['project_id'] ?? 0);
        $reportId = (int) ($_POST['report_id'] ?? 0);
    }
}

$h = static function ($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
};

$projects = db()->fetchAll("SELECT id, project_number, name, damage_type FROM projects WHERE status <> 'cancelled' ORDER BY id DESC LIMIT 300");
$users = db()->fetchAll("SELECT id, first_name, last_name FROM users WHERE is_active = 1 AND username <> 'Master' ORDER BY last_name, first_name");
$customers = db()->fetchAll('SELECT id, company_name, first_name, last_name, org_level, org_prefix, top_label FROM customers ORDER BY company_name, last_name LIMIT 1000');

$bundle = $reportId > 0 ? Sorglos24::workReportBundle($reportId) : null;
if ($bundle) {
    $projectId = (int) $bundle['report']['project_id'];
}
$knownProject = false;
foreach ($projects as $p) {
    if ((int) $p['id'] === $projectId) {
        $knownProject = true;
        break;
    }
}
if ($projectId > 0 && !$knownProject) {
    $extra = db()->fetchOne('SELECT id, project_number, name, damage_type FROM projects WHERE id = ?', [$projectId]);
    if ($extra) {
        array_unshift($projects, $extra);
    }
}

$ctx = $projectId > 0 ? Sorglos24::workReportProjectContext($projectId) : null;
$report = $bundle['report'] ?? [
    'work_date' => date('Y-m-d'),
    'report_status' => 'draft',
    'technician_id' => $userId,
];
if ($ctx) {
    $copy = [
        'customer_id' => $ctx['customer_id'] ?? 0,
        'weg_label' => $ctx['weg_label'] ?? '',
        'top_label' => $ctx['top_label'] ?? '',
        'site_street' => $ctx['site_street'] ?? '',
        'site_zip' => $ctx['site_zip'] ?? '',
        'site_city' => $ctx['site_city'] ?? '',
        'customer_contact_name' => $ctx['contact_name'] ?? '',
        'customer_contact_phone' => $ctx['contact_phone'] ?? '',
    ];
    foreach ($copy as $key => $value) {
        if (trim((string) ($report[$key] ?? '')) === '' && trim((string) $value) !== '') {
            $report[$key] = $value;
        }
    }
    if (trim((string) ($report['work_description'] ?? '')) === '' && trim((string) ($report['notes'] ?? '')) !== '') {
        $report['work_description'] = $report['notes'];
    }
    $flagSum = (int) ($report['type_brand'] ?? 0) + (int) ($report['type_water'] ?? 0)
        + (int) ($report['type_sanierung'] ?? 0) + (int) ($report['type_renovierung'] ?? 0)
        + (int) ($report['type_other'] ?? 0);
    $damage = (string) ($ctx['damage_type'] ?? '');
    $flagMap = ['B' => 'type_brand', 'W' => 'type_water', 'S' => 'type_sanierung', 'R' => 'type_renovierung'];
    if ($flagSum === 0 && isset($flagMap[$damage])) {
        $report[$flagMap[$damage]] = 1;
    }
}
if (empty($report['technician_id'])) {
    $report['technician_id'] = $userId;
}
if (empty($report['work_date'])) {
    $report['work_date'] = date('Y-m-d');
}
if (empty($report['report_status'])) {
    $report['report_status'] = 'draft';
}

$customerId = (int) ($report['customer_id'] ?? 0);
$customerKnown = false;
foreach ($customers as $c) {
    if ((int) $c['id'] === $customerId) {
        $customerKnown = true;
        break;
    }
}
if ($customerId > 0 && !$customerKnown) {
    $extraCustomer = db()->fetchOne('SELECT id, company_name, first_name, last_name, org_level, org_prefix, top_label FROM customers WHERE id = ?', [$customerId]);
    if ($extraCustomer) {
        array_unshift($customers, $extraCustomer);
    }
}

$lines = $bundle['lines'] ?? [];
$loadedOrder = $projectId > 0 ? Sorglos24::orderItemsForProject($projectId) : ['order' => null, 'items' => []];
if (!empty($_GET['load']) && !empty($loadedOrder['items'])) {
    $have = [];
    foreach ($lines as $line) {
        $have[(int) ($line['order_item_id'] ?? 0)] = true;
    }
    foreach ($loadedOrder['items'] as $item) {
        if (!empty($have[(int) $item['id']])) {
            continue;
        }
        $lines[] = [
            'id' => 0,
            'order_item_id' => $item['id'],
            'description' => $item['description'],
            'line_status' => 'offen',
            'remark' => '',
        ];
    }
}
if (!$lines) {
    $lines[] = ['id' => 0, 'order_item_id' => 0, 'description' => '', 'line_status' => 'offen', 'remark' => ''];
}

$timeEntries = $bundle['time_entries'] ?? [];
if (!$timeEntries) {
    $timeEntries[] = ['worker_name' => '', 'user_id' => '', 'time_from' => '08:00', 'time_to' => '16:00', 'hours' => '', 'note' => ''];
}
$breaks = $bundle['breaks'] ?? [];
if (!$breaks) {
    $breaks[] = ['time_from' => '', 'time_to' => '', 'duration_hours' => '', 'note' => ''];
}
$materials = $bundle['materials'] ?? [];
if (!$materials) {
    $materials[] = ['description' => '', 'quantity' => '', 'article_number' => ''];
}
$photos = $bundle['photos'] ?? [];
$devices = $bundle['devices'] ?? ($ctx['devices'] ?? []);
$damageLabel = Sorglos24::DAMAGE_TYPES[$ctx['damage_type'] ?? ''] ?? '';
$number = trim((string) ($report['report_number'] ?? ''));
$title = $number !== '' ? 'Arbeitsbericht ' . $number : ($reportId ? 'Arbeitsbericht' : 'Neuer Arbeitsbericht');
$clock = static function ($value): string {
    $value = trim((string) $value);
    return $value === '' ? '' : substr($value, 0, 5);
};
$hourText = static function ($value): string {
    if ($value === '' || $value === null) {
        return '';
    }
    return number_format((float) $value, 2, '.', '');
};
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?php echo $h($title); ?></title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <?php if ($field): ?><link rel="stylesheet" href="../field_app/field_app.css"><?php endif; ?>
    <style>
        .wr-checks { display: flex; flex-wrap: wrap; gap: 10px 18px; align-items: center; }
        .wr-checks label { display: flex; align-items: center; gap: 6px; font-weight: 500; }
        .wr-other { max-width: 220px; }
        .wr-scroll { overflow-x: auto; }
        .wr-table { width: 100%; border-collapse: collapse; }
        .wr-table th, .wr-table td { padding: 8px; border-bottom: 1px solid var(--border-color); text-align: left; vertical-align: middle; }
        .wr-table input, .wr-table select { width: 100%; box-sizing: border-box; }
        .wr-sig { width: 100%; height: 140px; border: 1px solid var(--border-color); border-radius: var(--radius-sm); background: #fff; touch-action: none; cursor: crosshair; }
        .wr-photo-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(200px, 1fr)); gap: 12px; }
        .wr-photo-card { border: 1px solid var(--border-color); border-radius: var(--radius-sm); padding: 8px; background: var(--card-bg); }
        .wr-photo-card img { width: 100%; height: 140px; object-fit: cover; border-radius: var(--radius-sm); background: #f1f5f9; }
        .wr-totals { display: flex; flex-wrap: wrap; gap: 14px 20px; margin-top: 12px; }
        .wr-totals strong { color: var(--primary-color); }
        .wr-device-list { margin: 0; padding-left: 18px; }
    </style>
</head>
<body>
<?php include __DIR__ . '/../../templates/header.php'; ?>
<?php if (!$field) { include __DIR__ . '/../../templates/navigation.php'; } ?>
<main class="main-content<?php echo $field ? ' field-app' : ''; ?>">
    <div class="page-header">
        <div>
            <h1><?php echo $h($title); ?></h1>
            <?php if ($damageLabel !== ''): ?><p class="text-muted">Projektart <?php echo $h($damageLabel); ?></p><?php endif; ?>
        </div>
        <div class="page-header-actions">
            <?php if ($field): ?><a class="btn btn-secondary" href="../field_app/index.php">Zurück zur Field App</a><?php endif; ?>
            <?php if ($reportId): ?><a class="btn btn-secondary" href="work_report_pdf.php?id=<?php echo $reportId; ?>" target="_blank">PDF</a><?php endif; ?>
        </div>
    </div>

    <?php if ($error): ?><div class="alert alert-error"><?php echo $h($error); ?></div><?php endif; ?>
    <?php if (isset($_GET['saved'])): ?><div class="alert alert-success">Bericht gespeichert. Die Netto-Stunden stehen in der Zeiterfassung, das PDF im Ordner Arbeitsberichte.</div><?php endif; ?>
    <?php if (!empty($_GET['photo_error'])): ?><div class="alert alert-error"><?php echo $h($_GET['photo_error']); ?> Der Bericht selbst ist gespeichert.</div><?php endif; ?>

    <form method="post" enctype="multipart/form-data" id="work-report-form">
        <?php if ($reportId): ?><input type="hidden" name="report_id" value="<?php echo $reportId; ?>"><?php endif; ?>
        <?php if ($field): ?><input type="hidden" name="field_mode" value="1"><?php endif; ?>
        <?php if (!empty($loadedOrder['order'])): ?><input type="hidden" name="order_id" value="<?php echo (int) $loadedOrder['order']['id']; ?>"><?php endif; ?>

        <div class="form-actions" style="margin-top:0;padding-top:0;border-top:0;">
            <button class="btn btn-primary" type="submit">Speichern</button>
        </div>

        <div class="form-section">
            <h3>Schadenart</h3>
            <div class="wr-checks">
                <label><input type="checkbox" name="type_brand" value="1" <?php echo !empty($report['type_brand']) ? 'checked' : ''; ?>> Brandschaden</label>
                <label><input type="checkbox" name="type_water" value="1" <?php echo !empty($report['type_water']) ? 'checked' : ''; ?>> Wasserschaden</label>
                <label><input type="checkbox" name="type_sanierung" value="1" <?php echo !empty($report['type_sanierung']) ? 'checked' : ''; ?>> Sanierung</label>
                <label><input type="checkbox" name="type_renovierung" value="1" <?php echo !empty($report['type_renovierung']) ? 'checked' : ''; ?>> Renovierung</label>
                <label>
                    <input type="checkbox" name="type_other" value="1" <?php echo !empty($report['type_other']) ? 'checked' : ''; ?>> Sonstiges
                    <input class="wr-other" type="text" name="type_other_text" value="<?php echo $h($report['type_other_text'] ?? ''); ?>" placeholder="z.B. Notdienst">
                </label>
            </div>
        </div>

        <div class="detail-grid">
            <div class="form-section">
                <h3>Auftraggeber und Einsatzort</h3>
                <div class="form-group">
                    <label for="project_id">Projekt</label>
                    <?php if ($reportId): ?><input type="hidden" name="project_id" value="<?php echo $projectId; ?>"><?php endif; ?>
                    <select id="project_id" <?php echo $reportId ? 'disabled' : 'name="project_id" required'; ?><?php echo $reportId ? '' : ' onchange="location.href=\'work_report.php?project_id=\'+encodeURIComponent(this.value)+\'' . $fieldQs . '\'"'; ?>>
                        <option value="">wählen</option>
                        <?php foreach ($projects as $p): ?>
                            <option value="<?php echo (int) $p['id']; ?>" <?php echo $projectId === (int) $p['id'] ? 'selected' : ''; ?>>
                                <?php echo $h($p['project_number'] . ' ' . $p['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="customer_id">Auftraggeber</label>
                    <select name="customer_id" id="customer_id">
                        <option value="">wählen</option>
                        <?php foreach ($customers as $c): ?>
                            <option value="<?php echo (int) $c['id']; ?>" <?php echo $customerId === (int) $c['id'] ? 'selected' : ''; ?>><?php echo $h(Sorglos24::customerLabel($c)); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label for="weg_label">Objekt / WEG</label>
                        <input type="text" name="weg_label" id="weg_label" value="<?php echo $h($report['weg_label'] ?? ''); ?>">
                    </div>
                    <div class="form-group">
                        <label for="top_label">Top</label>
                        <input type="text" name="top_label" id="top_label" value="<?php echo $h($report['top_label'] ?? ''); ?>">
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label for="site_street">Straße</label>
                        <input type="text" name="site_street" id="site_street" value="<?php echo $h($report['site_street'] ?? ''); ?>">
                    </div>
                    <div class="form-group">
                        <label for="site_zip">PLZ</label>
                        <input type="text" name="site_zip" id="site_zip" value="<?php echo $h($report['site_zip'] ?? ''); ?>">
                    </div>
                    <div class="form-group">
                        <label for="site_city">Ort</label>
                        <input type="text" name="site_city" id="site_city" value="<?php echo $h($report['site_city'] ?? ''); ?>">
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label for="work_date">Datum</label>
                        <input type="date" name="work_date" id="work_date" required value="<?php echo $h($report['work_date']); ?>">
                    </div>
                    <div class="form-group">
                        <label for="customer_contact_name">Ansprechperson</label>
                        <input type="text" name="customer_contact_name" id="customer_contact_name" value="<?php echo $h($report['customer_contact_name'] ?? ''); ?>">
                    </div>
                    <div class="form-group">
                        <label for="customer_contact_phone">Telefon</label>
                        <input type="text" name="customer_contact_phone" id="customer_contact_phone" value="<?php echo $h($report['customer_contact_phone'] ?? ''); ?>">
                    </div>
                </div>
            </div>

            <div class="form-section">
                <h3>Techniker</h3>
                <div class="form-group">
                    <label for="technician_id">Techniker vor Ort</label>
                    <select name="technician_id" id="technician_id">
                        <option value="">wählen</option>
                        <?php foreach ($users as $u): ?>
                            <?php $uname = trim($u['first_name'] . ' ' . $u['last_name']); ?>
                            <option value="<?php echo (int) $u['id']; ?>" <?php echo (int) ($report['technician_id'] ?? 0) === (int) $u['id'] ? 'selected' : ''; ?>><?php echo $h($uname); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="report_status">Status</label>
                    <select name="report_status" id="report_status">
                        <?php foreach (Sorglos24::REPORT_STATUSES as $key => $label): ?>
                            <option value="<?php echo $h($key); ?>" <?php echo ($report['report_status'] ?? 'draft') === $key ? 'selected' : ''; ?>><?php echo $h($label); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
        </div>

        <div class="form-section">
            <h3>Erbrachte Leistung</h3>
            <div class="form-group">
                <label for="work_description">Beschreibung der durchgeführten Arbeiten</label>
                <textarea name="work_description" id="work_description" rows="8" required placeholder="Schritt für Schritt dokumentieren…"><?php echo $h($report['work_description'] ?? ''); ?></textarea>
                <small class="text-muted">Jede Zeile mit * beginnen, dann wird sie im PDF als Aufzählung gedruckt.</small>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label for="defects_found">Festgestellte Mängel</label>
                    <textarea name="defects_found" id="defects_found" rows="4"><?php echo $h($report['defects_found'] ?? ''); ?></textarea>
                </div>
                <div class="form-group">
                    <label for="recommendations">Empfehlungen</label>
                    <textarea name="recommendations" id="recommendations" rows="4" placeholder="z.B. Kontrollmessung vor dem Verschließen"><?php echo $h($report['recommendations'] ?? ''); ?></textarea>
                </div>
                <div class="form-group">
                    <label for="equipment_used">Weitere Geräte und Maschinen</label>
                    <textarea name="equipment_used" id="equipment_used" rows="4"><?php echo $h($report['equipment_used'] ?? ''); ?></textarea>
                </div>
            </div>
        </div>

        <div class="form-section">
            <h3>Ausgeführte Arbeiten</h3>
            <?php if (!empty($loadedOrder['order'])): ?>
                <p class="text-muted">Auftrag <?php echo $h($loadedOrder['order']['order_number']); ?>
                    <a href="work_report.php?project_id=<?php echo $projectId; ?>&load=1<?php echo $reportId ? '&id=' . $reportId : ''; ?><?php echo $fieldQs; ?>">Positionen aus dem Auftrag übernehmen</a>
                </p>
            <?php endif; ?>
            <div class="wr-scroll">
                <table class="wr-table" id="wr-lines">
                    <thead>
                        <tr>
                            <th>Position</th>
                            <th>Status</th>
                            <th>Bemerkung</th>
                            <th>Foto</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($lines as $i => $line): ?>
                            <tr>
                                <td>
                                    <input type="hidden" name="line_id[]" value="<?php echo (int) ($line['id'] ?? 0); ?>">
                                    <input type="hidden" name="line_item[]" value="<?php echo (int) ($line['order_item_id'] ?? 0); ?>">
                                    <input type="text" name="line_desc[]" value="<?php echo $h($line['description'] ?? ''); ?>" placeholder="Ausgeführte Arbeit">
                                </td>
                                <td>
                                    <select name="line_status[]">
                                        <?php foreach (Sorglos24::LINE_STATUSES as $key => $label): ?>
                                            <option value="<?php echo $h($key); ?>" <?php echo ($line['line_status'] ?? '') === $key ? 'selected' : ''; ?>><?php echo $h($label); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </td>
                                <td><input type="text" name="line_remark[]" value="<?php echo $h($line['remark'] ?? ''); ?>" placeholder="Bemerkung"></td>
                                <td><input type="file" name="line_photos[]" accept="image/*" capture="environment"></td>
                                <td><button type="button" class="btn btn-sm btn-danger wr-remove">Entfernen</button></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <button type="button" class="btn btn-sm btn-secondary" id="wr-add-line" style="margin-top:8px;">Position hinzufügen</button>
        </div>

        <div class="form-section">
            <h3>Trocknungsgeräte am Projekt</h3>
            <?php if (!$devices): ?>
                <p class="text-muted">Keine Trocknungsgeräte auf diesem Projekt.</p>
            <?php else: ?>
                <ul class="wr-device-list">
                    <?php foreach ($devices as $device): ?>
                        <?php
                        $cats = Sorglos24::categories();
                        $cat = $cats[$device['category'] ?? ''] ?? (string) ($device['category'] ?? '');
                        $back = !empty($device['returned_at']) ? ' (zurück)' : '';
                        ?>
                        <li><?php echo $h(trim($device['inventory_number'] . ' ' . $device['name'] . ($cat !== '' ? ' · ' . $cat : '') . ' · MDDRY:' . $device['inventory_number'] . $back)); ?></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>

        <div class="form-section">
            <h3>Arbeitszeit</h3>
            <div class="wr-scroll">
                <table class="wr-table" id="wr-times">
                    <thead>
                        <tr>
                            <th>Name</th>
                            <th>Von</th>
                            <th>Bis</th>
                            <th>Stunden</th>
                            <th>Anmerkung</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($timeEntries as $entry): ?>
                            <tr>
                                <td>
                                    <input type="text" name="time_worker_name[]" list="worker-names" value="<?php echo $h($entry['worker_name'] ?? ''); ?>" placeholder="Techniker">
                                    <input type="hidden" name="time_user_id[]" value="<?php echo $h($entry['user_id'] ?? ''); ?>">
                                </td>
                                <td><input type="time" class="wr-from" name="time_from[]" value="<?php echo $h($clock($entry['time_from'] ?? '')); ?>"></td>
                                <td><input type="time" class="wr-to" name="time_to[]" value="<?php echo $h($clock($entry['time_to'] ?? '')); ?>"></td>
                                <td><input type="text" class="wr-hours" name="time_hours[]" value="<?php echo $h($hourText($entry['hours'] ?? '')); ?>" placeholder="auto"></td>
                                <td><input type="text" name="time_note[]" value="<?php echo $h($entry['note'] ?? ''); ?>"></td>
                                <td><button type="button" class="btn btn-sm btn-danger wr-remove">Entfernen</button></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <button type="button" class="btn btn-sm btn-secondary" id="wr-add-time" style="margin-top:8px;">Mitarbeiter hinzufügen</button>
            <datalist id="worker-names">
                <?php foreach ($users as $u): ?>
                    <option value="<?php echo $h(trim($u['first_name'] . ' ' . $u['last_name'])); ?>"></option>
                <?php endforeach; ?>
            </datalist>

            <h3 style="margin-top:18px;">Pausen</h3>
            <p class="text-muted">Mehrere Pausen möglich. Die Dauer wird aus Von und Bis berechnet. Netto ist Brutto abzüglich der Pausen.</p>
            <div class="wr-scroll">
                <table class="wr-table" id="wr-breaks">
                    <thead>
                        <tr>
                            <th>Von</th>
                            <th>Bis</th>
                            <th>Dauer (h)</th>
                            <th>Bemerkung</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($breaks as $break): ?>
                            <tr>
                                <td><input type="time" class="wr-from" name="break_from[]" value="<?php echo $h($clock($break['time_from'] ?? '')); ?>"></td>
                                <td><input type="time" class="wr-to" name="break_to[]" value="<?php echo $h($clock($break['time_to'] ?? '')); ?>"></td>
                                <td><input type="text" class="wr-hours" name="break_hours[]" value="<?php echo $h($hourText($break['duration_hours'] ?? '')); ?>" placeholder="auto"></td>
                                <td><input type="text" name="break_note[]" value="<?php echo $h($break['note'] ?? ''); ?>" placeholder="z.B. Mittagspause"></td>
                                <td><button type="button" class="btn btn-sm btn-danger wr-remove">Entfernen</button></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <button type="button" class="btn btn-sm btn-secondary" id="wr-add-break" style="margin-top:8px;">Pause hinzufügen</button>
            <div class="wr-totals" aria-live="polite">
                <span>Brutto: <strong id="wr-gross">0,00</strong> h</span>
                <span>Pausen: <strong id="wr-break">0,00</strong> h</span>
                <span>Netto: <strong id="wr-net">0,00</strong> h</span>
            </div>
            <input type="hidden" name="hours" id="wr-net-input" value="<?php echo $h($hourText($report['hours'] ?? '0')); ?>">
        </div>

        <div class="form-section">
            <h3>Anfahrt</h3>
            <div class="form-row">
                <div class="form-group">
                    <label for="travel_km">Kilometer</label>
                    <input type="text" name="travel_km" id="travel_km" value="<?php echo $h($report['travel_km'] ?? ''); ?>">
                </div>
                <div class="form-group">
                    <label for="travel_time_hours">Wegezeit (Stunden)</label>
                    <input type="text" name="travel_time_hours" id="travel_time_hours" value="<?php echo $h($report['travel_time_hours'] ?? ''); ?>">
                </div>
                <div class="form-group">
                    <label for="travel_note">Anmerkung zur Anfahrt</label>
                    <input type="text" name="travel_note" id="travel_note" value="<?php echo $h($report['travel_note'] ?? ''); ?>">
                </div>
            </div>
            <div class="form-group">
                <label for="followup_date">Nächste Kontrolle</label>
                <input type="date" name="followup_date" id="followup_date" value="<?php echo $h($report['followup_date'] ?? ''); ?>">
            </div>
        </div>

        <div class="form-section">
            <h3>Benötigtes Material</h3>
            <div class="wr-scroll">
                <table class="wr-table" id="wr-materials">
                    <thead>
                        <tr>
                            <th>Beschreibung</th>
                            <th>Menge</th>
                            <th>Art.-Nr.</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($materials as $mat): ?>
                            <tr>
                                <td><input type="text" name="mat_description[]" value="<?php echo $h($mat['description'] ?? ''); ?>" placeholder="z.B. Abdeckfolie"></td>
                                <td><input type="text" name="mat_quantity[]" value="<?php echo $h($mat['quantity'] ?? ''); ?>" placeholder="1 Rolle"></td>
                                <td><input type="text" name="mat_article_number[]" value="<?php echo $h($mat['article_number'] ?? ''); ?>"></td>
                                <td><button type="button" class="btn btn-sm btn-danger wr-remove">Entfernen</button></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <button type="button" class="btn btn-sm btn-secondary" id="wr-add-material" style="margin-top:8px;">Material hinzufügen</button>
        </div>

        <div class="form-section">
            <h3>Fotos vom Einsatz</h3>
            <?php if ($photos): ?>
                <div class="wr-photo-grid">
                    <?php foreach ($photos as $photo): ?>
                        <div class="wr-photo-card">
                            <img src="../../<?php echo $h($photo['storage_relative']); ?>" alt="Einsatzfoto">
                            <div class="form-group" style="margin-top:8px;">
                                <label>Beschreibung</label>
                                <input type="text" name="existing_photo_caption[<?php echo (int) $photo['id']; ?>]" value="<?php echo $h($photo['caption'] ?? ''); ?>">
                            </div>
                            <label><input type="checkbox" name="delete_photo[]" value="<?php echo (int) $photo['id']; ?>"> Löschen</label>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            <div id="wr-new-photos" style="margin-top:12px;">
                <div class="form-row wr-photo-row">
                    <div class="form-group">
                        <label>Foto</label>
                        <input type="file" name="photos[]" accept="image/*" capture="environment">
                    </div>
                    <div class="form-group">
                        <label>Beschreibung</label>
                        <input type="text" name="photo_captions[]" placeholder="z.B. Feuchte an der Wand">
                    </div>
                </div>
            </div>
            <button type="button" class="btn btn-sm btn-secondary" id="wr-add-photo">Weiteres Foto</button>
        </div>

        <div class="detail-grid">
            <div class="form-section">
                <h3>Unterschrift Auftragnehmer</h3>
                <canvas id="sig-contractor" class="wr-sig"></canvas>
                <div style="margin-top:8px;">
                    <button type="button" class="btn btn-sm btn-secondary" id="clear-contractor">Löschen</button>
                </div>
                <input type="hidden" name="signature_contractor" id="signature_contractor" value="<?php echo $h($report['signature_contractor'] ?? ''); ?>">
            </div>
            <div class="form-section">
                <h3>Unterschrift Auftraggeber</h3>
                <canvas id="sig-customer" class="wr-sig"></canvas>
                <div style="margin-top:8px;">
                    <button type="button" class="btn btn-sm btn-secondary" id="clear-customer">Löschen</button>
                </div>
                <input type="hidden" name="signature_customer" id="signature_customer" value="<?php echo $h($report['signature_customer'] ?? ''); ?>">
            </div>
        </div>

        <div class="form-section">
            <h3>Interne Notiz</h3>
            <div class="form-group">
                <label for="internal_notes">Nicht im PDF</label>
                <textarea name="internal_notes" id="internal_notes" rows="2"><?php echo $h($report['internal_notes'] ?? ''); ?></textarea>
            </div>
        </div>

        <div class="form-actions">
            <button class="btn btn-primary" type="submit">Speichern</button>
            <?php if ($reportId): ?><a class="btn btn-secondary" href="work_report_pdf.php?id=<?php echo $reportId; ?>" target="_blank">PDF</a><?php endif; ?>
        </div>
    </form>
</main>
<script src="../../assets/js/sorglos_work_report.js?v=1"></script>
<?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
