<?php
/**
 * Serviceverträge Pro – eingebettet im Wartungsmodul.
 * POST-Verarbeitung erfolgt in maintenance/index.php (vor HTML-Ausgabe).
 */
declare(strict_types=1);

require_once __DIR__ . '/../../../includes/upgrade_module_hooks.php';

$svcPro = upgrade_module_is_pro('servicevertraege');
$svcTab = (string) ($_GET['tab'] ?? '');
$showContracts = $svcPro && $svcTab === 'contracts';

if (!$svcPro): ?>
<div class="detail-card full-width" style="margin-top:1rem;">
    <div class="detail-card-head">
        <h3>Serviceverträge Pro</h3>
        <?php echo upgrade_module_pro_link('servicevertraege', 'Freischalten', ['from' => 'maintenance', 'class' => 'btn btn-sm btn-secondary']); ?>
    </div>
    <p class="text-muted" style="margin:0;">
        Wiederkehrende Wartungs- und Serviceverträge mit Laufzeit, Leistungstext, Vorlagen und Rechnungsvorschlag.
        Ohne Lizenz bleibt das Wartungsmodul unverändert nutzbar.
    </p>
</div>
<?php
    return;
endif;

require_once __DIR__ . '/../../servicevertraege/servicevertraege.service.class.php';

$svcFlash = trim((string) ($svcFlash ?? ''));
$svcFlashError = trim((string) ($svcFlashError ?? ''));
$getSuccess = trim((string) ($_GET['success'] ?? ''));
$getError = trim((string) ($_GET['error'] ?? ''));
if ($getSuccess !== '') {
    $svcFlash = $getSuccess;
}
if ($getError !== '') {
    $svcFlashError = $getError;
}

$editId = (int) ($_GET['edit'] ?? 0);
$viewId = (int) ($_GET['view'] ?? 0);
$contractId = $editId > 0 ? $editId : $viewId;
$contract = $contractId > 0 ? ServicevertraegeService::getContract($contractId) : null;
$isEdit = $editId > 0 || (!empty($_GET['new']));
$isNew = !empty($_GET['new']);

$contracts = ServicevertraegeService::listContracts([
    'due' => $_GET['due'] ?? '',
    'status' => $_GET['status'] ?? '',
    'search' => $_GET['q'] ?? '',
]);
$customers = db()->fetchAll(
    "SELECT id, COALESCE(NULLIF(TRIM(company_name),''), CONCAT(TRIM(first_name),' ',TRIM(last_name))) AS label
     FROM customers ORDER BY label LIMIT 500"
);
$equipment = db()->tableExists('equipment')
    ? db()->fetchAll('SELECT id, customer_id, name FROM equipment WHERE status = \'active\' OR status IS NULL ORDER BY name LIMIT 500')
    : [];
$templates = ServicevertraegeService::templates();
$schemaOk = db()->tableExists('svc_contracts');
$hasBodyCol = $schemaOk && db()->columnExists('svc_contracts', 'body_html');

// Formular-Defaults (Neu / Bearbeiten); bei Fehler POST übernehmen
$src = ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['svc_action'])) ? $_POST : ($contract ?? []);
$form = [
    'customer_id' => (int) ($src['customer_id'] ?? 0),
    'equipment_id' => (int) ($src['equipment_id'] ?? 0),
    'title' => (string) ($src['title'] ?? ''),
    'contract_type' => (string) ($src['contract_type'] ?? ''),
    'interval_months' => (int) ($src['interval_months'] ?? 12),
    'valid_from' => (string) ($src['valid_from'] ?? date('Y-m-d')),
    'valid_to' => (string) ($src['valid_to'] ?? ''),
    'next_due' => (string) ($src['next_due'] ?? date('Y-m-d')),
    'annual_fee' => $src['annual_fee'] ?? '',
    'status' => ServicevertraegeService::normalizeStatus((string) ($src['status'] ?? 'draft')),
    'body_html' => (string) ($src['body_html'] ?? ''),
    'conditions_text' => (string) ($src['conditions_text'] ?? ''),
    'notes' => (string) ($src['notes'] ?? ''),
    'template_key' => (string) ($src['template_key'] ?? ''),
    'items' => $src['items'] ?? ($contract['items'] ?? []),
];

// Vorlage vorausfüllen bei Neu + template=
$prefillTpl = trim((string) ($_GET['template'] ?? ''));
if ($isNew && $prefillTpl !== '' && $form['body_html'] === '') {
    $built = ServicevertraegeService::buildFromTemplate($prefillTpl, [
        'valid_from' => $form['valid_from'],
        'valid_to' => $form['valid_to'],
        'annual_fee' => $form['annual_fee'],
    ]);
    if ($built) {
        $form['title'] = $built['title'];
        $form['contract_type'] = $built['contract_type'];
        $form['interval_months'] = $built['interval_months'];
        $form['body_html'] = $built['body_html'];
        $form['template_key'] = $prefillTpl;
        $form['items'] = $built['items'];
    }
}

// POST-Items (description[] / qty[]) in Zeilen-Arrays normalisieren
if (isset($form['items']['description']) && is_array($form['items']['description'])) {
    $normalizedItems = [];
    foreach ($form['items']['description'] as $i => $desc) {
        $normalizedItems[] = [
            'description' => $desc,
            'qty' => $form['items']['qty'][$i] ?? 1,
            'unit' => $form['items']['unit'][$i] ?? '',
            'unit_price' => $form['items']['unit_price'][$i] ?? '',
        ];
    }
    $form['items'] = $normalizedItems;
}
if ($form['items'] === []) {
    $form['items'] = [['description' => '', 'qty' => 1, 'unit' => '', 'unit_price' => '']];
}

$statusLabels = ServicevertraegeService::statusLabels();
?>

<link rel="stylesheet" href="../servicevertraege/assets/servicevertraege.css">

<div class="detail-card full-width servicevertraege-panel" style="margin-top:1rem;" id="servicevertraege">
    <div class="detail-card-head">
        <h3>Serviceverträge <span class="badge" style="background:#0f766e;color:#fff;">Pro aktiv</span></h3>
        <div style="display:flex;gap:8px;flex-wrap:wrap;">
            <a href="index.php" class="btn btn-sm btn-secondary">Dashboard</a>
            <a href="index.php?tab=contracts" class="btn btn-sm btn-secondary">Alle Verträge</a>
            <a href="index.php?tab=contracts&amp;due=due" class="btn btn-sm btn-secondary">Fällig / überfällig</a>
            <a href="index.php?tab=contracts&amp;new=1" class="btn btn-sm btn-primary">+ Vertrag</a>
        </div>
    </div>

    <?php if (!$schemaOk): ?>
        <div class="alert alert-warning">Datenbankschema fehlt. Bitte DB-Update <strong>2.81.0</strong> / <strong>2.81.3</strong> ausführen.</div>
    <?php endif; ?>

    <?php if ($svcFlash !== ''): ?>
        <div class="alert alert-info"><?php echo htmlspecialchars($svcFlash); ?></div>
    <?php endif; ?>
    <?php if ($svcFlashError !== ''): ?>
        <div class="alert alert-error"><?php echo htmlspecialchars($svcFlashError); ?></div>
    <?php endif; ?>

    <?php if (!$showContracts && $svcTab !== 'contracts'): ?>
        <p class="text-muted">
            <?php echo count($contracts); ?> Vertrag/Verträge –
            <a href="index.php?tab=contracts">Serviceverträge öffnen</a>
            · <a href="index.php?tab=contracts&amp;due=due">Fällige anzeigen</a>
            · <a href="index.php?tab=contracts&amp;new=1">Neuen Vertrag anlegen</a>
        </p>

    <?php elseif ($isNew || ($contract && $editId > 0)): ?>
        <h4><?php echo $isNew ? 'Neuer Servicevertrag' : ('Vertrag bearbeiten · ' . htmlspecialchars((string) $contract['number'])); ?></h4>

        <?php if ($isNew): ?>
        <div class="svc-templates" style="margin-bottom:1.25rem;">
            <p class="text-muted" style="margin:0 0 .5rem;">Vertragsvorlage (optional vorausfüllen):</p>
            <div style="display:flex;flex-wrap:wrap;gap:8px;">
                <?php foreach ($templates as $tKey => $tpl): ?>
                    <a class="btn btn-sm btn-secondary<?php echo $prefillTpl === $tKey ? ' active' : ''; ?>"
                       href="index.php?tab=contracts&amp;new=1&amp;template=<?php echo urlencode($tKey); ?>">
                        <?php echo htmlspecialchars($tpl['name']); ?>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>

        <form method="post" action="index.php?tab=contracts<?php echo $isNew ? '&amp;new=1' : '&amp;edit=' . (int) $contractId; ?>" class="svc-contract-form" id="svc-contract-form" onsubmit="if(window.tinymce){tinymce.triggerSave();}">
            <input type="hidden" name="svc_action" value="<?php echo $isNew ? 'create' : 'update'; ?>">
            <?php if (!$isNew): ?>
                <input type="hidden" name="id" value="<?php echo (int) $contractId; ?>">
            <?php endif; ?>
            <input type="hidden" name="template_key" value="<?php echo htmlspecialchars($form['template_key']); ?>">

            <div class="form-row" style="flex-wrap:wrap;gap:12px;">
                <div class="form-group">
                    <label>Kunde *</label>
                    <select name="customer_id" id="svc-customer" required>
                        <option value="">— wählen —</option>
                        <?php foreach ($customers as $c): ?>
                        <option value="<?php echo (int) $c['id']; ?>"<?php echo (int) $form['customer_id'] === (int) $c['id'] ? ' selected' : ''; ?>>
                            <?php echo htmlspecialchars((string) $c['label']); ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php if ($equipment !== []): ?>
                <div class="form-group">
                    <label><?php echo htmlspecialchars(($profileCfg['item_label'] ?? 'Objekt')); ?></label>
                    <select name="equipment_id" id="svc-equipment">
                        <option value="">—</option>
                        <?php foreach ($equipment as $e): ?>
                        <option value="<?php echo (int) $e['id']; ?>"
                                data-customer="<?php echo (int) ($e['customer_id'] ?? 0); ?>"
                                <?php echo (int) $form['equipment_id'] === (int) $e['id'] ? ' selected' : ''; ?>>
                            <?php echo htmlspecialchars((string) $e['name']); ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php endif; ?>
                <div class="form-group">
                    <label>Vertragstyp</label>
                    <input type="text" name="contract_type" maxlength="80" value="<?php echo htmlspecialchars($form['contract_type']); ?>" placeholder="z. B. Fenster-/Türenwartung">
                </div>
                <div class="form-group" style="flex:1;min-width:220px;">
                    <label>Titel *</label>
                    <input type="text" name="title" required maxlength="200" value="<?php echo htmlspecialchars($form['title']); ?>">
                </div>
            </div>

            <div class="form-row" style="flex-wrap:wrap;gap:12px;">
                <div class="form-group">
                    <label>Status</label>
                    <select name="status">
                        <?php foreach (['draft', 'active', 'cancelled'] as $st): ?>
                        <option value="<?php echo $st; ?>"<?php echo $form['status'] === $st ? ' selected' : ''; ?>>
                            <?php echo htmlspecialchars($statusLabels[$st] ?? $st); ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Laufzeit von</label>
                    <input type="date" name="valid_from" value="<?php echo htmlspecialchars($form['valid_from']); ?>">
                </div>
                <div class="form-group">
                    <label>Laufzeit bis</label>
                    <input type="date" name="valid_to" value="<?php echo htmlspecialchars($form['valid_to']); ?>">
                </div>
                <div class="form-group">
                    <label>Intervall (Monate)</label>
                    <input type="number" name="interval_months" value="<?php echo (int) $form['interval_months']; ?>" min="1" required>
                </div>
                <div class="form-group">
                    <label>Nächste Fälligkeit</label>
                    <input type="date" name="next_due" value="<?php echo htmlspecialchars($form['next_due']); ?>" required>
                </div>
                <div class="form-group">
                    <label>Betrag / Jahresgebühr (€)</label>
                    <input type="number" step="0.01" name="annual_fee" value="<?php echo $form['annual_fee'] !== '' && $form['annual_fee'] !== null ? htmlspecialchars((string) $form['annual_fee']) : ''; ?>">
                </div>
            </div>

            <div class="form-group" style="margin-top:.5rem;">
                <label>Konditionen (kurz)</label>
                <input type="text" name="conditions_text" maxlength="1000" style="width:100%;"
                       value="<?php echo htmlspecialchars($form['conditions_text']); ?>"
                       placeholder="z. B. zzgl. USt, Zahlung jährlich im Voraus">
            </div>

            <?php if ($hasBodyCol): ?>
            <div class="form-group" style="margin-top:1rem;">
                <label>Vertragsinhalt / Leistungstext</label>
                <textarea name="body_html" id="svc-body-html" rows="16" style="width:100%;font-family:inherit;"><?php echo htmlspecialchars($form['body_html']); ?></textarea>
                <p class="text-muted" style="font-size:.85rem;margin:.35rem 0 0;">
                    Platzhalter in Vorlagen: <code>{{kunde}}</code> <code>{{objekt}}</code> <code>{{von}}</code> <code>{{bis}}</code> <code>{{betrag}}</code>
                </p>
            </div>
            <?php else: ?>
            <div class="alert alert-warning">Vertragsinhalt erfordert DB-Update <strong>2.81.3</strong>.</div>
            <?php endif; ?>

            <div style="margin-top:1.25rem;">
                <h4 style="margin:0 0 .5rem;">Leistungspositionen</h4>
                <div class="data-table-container">
                    <table class="data-table" id="svc-items-table">
                        <thead>
                            <tr>
                                <th>Beschreibung</th>
                                <th style="width:90px;">Menge</th>
                                <th style="width:110px;">Einheit</th>
                                <th style="width:110px;">Preis €</th>
                                <th style="width:50px;"></th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($form['items'] as $it): ?>
                            <tr>
                                <td><input type="text" name="items[description][]" value="<?php echo htmlspecialchars((string) ($it['description'] ?? '')); ?>" style="width:100%;"></td>
                                <td><input type="number" step="0.01" name="items[qty][]" value="<?php echo htmlspecialchars((string) ($it['qty'] ?? 1)); ?>"></td>
                                <td><input type="text" name="items[unit][]" value="<?php echo htmlspecialchars((string) ($it['unit'] ?? '')); ?>"></td>
                                <td><input type="number" step="0.01" name="items[unit_price][]" value="<?php echo isset($it['unit_price']) && $it['unit_price'] !== null && $it['unit_price'] !== '' ? htmlspecialchars((string) $it['unit_price']) : ''; ?>"></td>
                                <td><button type="button" class="btn btn-sm btn-secondary svc-item-remove" title="Entfernen">×</button></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <button type="button" class="btn btn-sm btn-secondary" id="svc-item-add" style="margin-top:.5rem;">+ Position</button>
            </div>

            <div class="form-group" style="margin-top:1rem;">
                <label>Interne Notizen</label>
                <textarea name="notes" rows="2" style="width:100%;"><?php echo htmlspecialchars($form['notes']); ?></textarea>
            </div>

            <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:1.25rem;">
                <button type="submit" class="btn btn-primary"><?php echo $isNew ? 'Vertrag anlegen' : 'Änderungen speichern'; ?></button>
                <?php if (!$isNew): ?>
                    <a class="btn btn-secondary" target="_blank" rel="noopener"
                       href="../servicevertraege/print.php?id=<?php echo (int) $contractId; ?>">Druckansicht</a>
                    <a class="btn btn-secondary" href="index.php?tab=contracts&amp;view=<?php echo (int) $contractId; ?>">Ansicht</a>
                <?php endif; ?>
                <a href="index.php?tab=contracts" class="btn btn-secondary">Abbrechen</a>
            </div>
        </form>

        <script src="https://cdn.jsdelivr.net/npm/tinymce@7.6.0/tinymce.min.js" crossorigin="anonymous"></script>
        <script>
        (function () {
            var bodyEl = document.getElementById('svc-body-html');
            if (bodyEl && typeof tinymce !== 'undefined') {
                tinymce.init({
                    selector: '#svc-body-html',
                    height: 360,
                    menubar: false,
                    language: 'de',
                    language_url: 'https://cdn.jsdelivr.net/npm/tinymce-i18n@24.12.9/langs7/de.js',
                    plugins: 'lists link table code',
                    toolbar: 'undo redo | styles | bold italic underline | bullist numlist | link table | removeformat | code',
                    branding: false,
                    promotion: false
                });
            }
            var tbody = document.querySelector('#svc-items-table tbody');
            var addBtn = document.getElementById('svc-item-add');
            function bindRemove(btn) {
                btn.addEventListener('click', function () {
                    if (tbody.querySelectorAll('tr').length <= 1) {
                        tbody.querySelectorAll('input').forEach(function (i) { i.value = i.type === 'number' && i.name.indexOf('qty') >= 0 ? '1' : ''; });
                        return;
                    }
                    btn.closest('tr').remove();
                });
            }
            tbody.querySelectorAll('.svc-item-remove').forEach(bindRemove);
            if (addBtn) {
                addBtn.addEventListener('click', function () {
                    var tr = document.createElement('tr');
                    tr.innerHTML = '<td><input type="text" name="items[description][]" style="width:100%;"></td>' +
                        '<td><input type="number" step="0.01" name="items[qty][]" value="1"></td>' +
                        '<td><input type="text" name="items[unit][]"></td>' +
                        '<td><input type="number" step="0.01" name="items[unit_price][]"></td>' +
                        '<td><button type="button" class="btn btn-sm btn-secondary svc-item-remove" title="Entfernen">×</button></td>';
                    tbody.appendChild(tr);
                    bindRemove(tr.querySelector('.svc-item-remove'));
                });
            }
            var cust = document.getElementById('svc-customer');
            var eq = document.getElementById('svc-equipment');
            if (cust && eq) {
                function filterEq() {
                    var cid = cust.value;
                    Array.prototype.forEach.call(eq.options, function (opt, idx) {
                        if (idx === 0) return;
                        var oc = opt.getAttribute('data-customer') || '';
                        opt.hidden = cid !== '' && oc !== '' && oc !== cid;
                    });
                }
                cust.addEventListener('change', filterEq);
                filterEq();
            }
        })();
        </script>

    <?php elseif ($contract && $viewId > 0): ?>
        <div style="display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;align-items:flex-start;">
            <div>
                <h4 style="margin:0 0 .35rem;"><?php echo htmlspecialchars((string) $contract['number'] . ' · ' . (string) $contract['title']); ?></h4>
                <p style="margin:0;">
                    Kunde: <strong><?php echo htmlspecialchars(ServicevertraegeService::customerLabel($contract)); ?></strong><br>
                    <?php if (!empty($contract['equipment_name'])): ?>
                        Objekt: <strong><?php echo htmlspecialchars((string) $contract['equipment_name']); ?></strong><br>
                    <?php endif; ?>
                    <?php if (!empty($contract['contract_type'])): ?>
                        Typ: <?php echo htmlspecialchars((string) $contract['contract_type']); ?> ·
                    <?php endif; ?>
                    Status: <strong><?php echo htmlspecialchars(ServicevertraegeService::statusLabel((string) $contract['status'])); ?></strong><br>
                    Laufzeit:
                    <?php echo !empty($contract['valid_from']) ? htmlspecialchars(date('d.m.Y', strtotime((string) $contract['valid_from']))) : '—'; ?>
                    –
                    <?php echo !empty($contract['valid_to']) ? htmlspecialchars(date('d.m.Y', strtotime((string) $contract['valid_to']))) : 'unbefristet'; ?>
                    <br>
                    Nächste Fälligkeit: <strong><?php echo htmlspecialchars((string) $contract['next_due']); ?></strong>
                    · Intervall: <?php echo (int) $contract['interval_months']; ?> Monate
                    <?php if ($contract['annual_fee'] !== null && $contract['annual_fee'] !== ''): ?>
                        · Betrag: <?php echo htmlspecialchars(ServicevertraegeService::formatMoney((float) $contract['annual_fee'])); ?>
                    <?php endif; ?>
                </p>
            </div>
            <div style="display:flex;gap:8px;flex-wrap:wrap;">
                <a class="btn btn-primary" href="index.php?tab=contracts&amp;edit=<?php echo (int) $contract['id']; ?>">Bearbeiten</a>
                <a class="btn btn-secondary" target="_blank" rel="noopener"
                   href="../servicevertraege/print.php?id=<?php echo (int) $contract['id']; ?>">Druckansicht</a>
                <a href="index.php?tab=contracts" class="btn btn-secondary">← Liste</a>
            </div>
        </div>

        <?php if (!empty($contract['body_html'])): ?>
            <div class="svc-body-preview" style="margin-top:1rem;padding:1rem;border:1px solid #e5e7eb;border-radius:6px;background:#fafafa;">
                <?php echo ServicevertraegeService::sanitizeBodyHtml((string) $contract['body_html']); ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($contract['items'])): ?>
        <h4 style="margin-top:1.25rem;">Leistungen</h4>
        <div class="data-table-container">
            <table class="data-table">
                <thead><tr><th>Beschreibung</th><th>Menge</th><th>Einheit</th><th>Preis</th></tr></thead>
                <tbody>
                <?php foreach ($contract['items'] as $it): ?>
                    <tr>
                        <td><?php echo htmlspecialchars((string) $it['description']); ?></td>
                        <td><?php echo htmlspecialchars((string) $it['qty']); ?></td>
                        <td><?php echo htmlspecialchars((string) ($it['unit'] ?? '')); ?></td>
                        <td><?php echo $it['unit_price'] !== null && $it['unit_price'] !== ''
                            ? htmlspecialchars(ServicevertraegeService::formatMoney((float) $it['unit_price']))
                            : '—'; ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>

        <form method="post" action="index.php?tab=contracts&amp;view=<?php echo (int) $contract['id']; ?>" style="display:flex;gap:8px;flex-wrap:wrap;align-items:end;margin:1.25rem 0;">
            <input type="hidden" name="svc_action" value="done">
            <input type="hidden" name="id" value="<?php echo (int) $contract['id']; ?>">
            <div class="form-group" style="margin:0;">
                <label>Erledigt am</label>
                <input type="date" name="event_date" value="<?php echo date('Y-m-d'); ?>" required>
            </div>
            <button type="submit" class="btn btn-primary">Erledigt markieren</button>
        </form>
        <form method="post" action="index.php?tab=contracts&amp;view=<?php echo (int) $contract['id']; ?>" style="display:inline;">
            <input type="hidden" name="svc_action" value="invoice">
            <input type="hidden" name="id" value="<?php echo (int) $contract['id']; ?>">
            <button type="submit" class="btn btn-secondary">Rechnung vorschlagen</button>
        </form>
        <?php if (upgrade_module_is_pro('aussendienst_pro')): ?>
            <a class="btn btn-secondary" style="border-color:#db2777;color:#be185d;"
               href="../aussendienst_pro/index.php?action=create&amp;customer_id=<?php echo (int) ($contract['customer_id'] ?? 0); ?>&amp;equipment_id=<?php echo (int) ($contract['equipment_id'] ?? 0); ?>&amp;svc_contract_id=<?php echo (int) $contract['id']; ?>&amp;job_type=wartung&amp;scheduled_date=<?php echo urlencode((string) ($contract['next_due'] ?? date('Y-m-d'))); ?>&amp;title=<?php echo urlencode('Wartung: ' . (string) ($contract['title'] ?? '')); ?>">
                Außendienst-Einsatz erzeugen
            </a>
        <?php endif; ?>

        <?php if (!empty($contract['events'])): ?>
        <h4 style="margin-top:1.25rem;">Ereignisse</h4>
        <ul>
            <?php foreach ($contract['events'] as $ev): ?>
            <li><?php echo htmlspecialchars((string) $ev['event_date'] . ' · ' . (string) $ev['event_type'] . ' – ' . (string) ($ev['notes'] ?? '')); ?></li>
            <?php endforeach; ?>
        </ul>
        <?php endif; ?>

    <?php else: ?>
        <form method="get" action="index.php" style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:1rem;align-items:end;">
            <input type="hidden" name="tab" value="contracts">
            <div class="form-group" style="margin:0;">
                <label>Suche</label>
                <input type="text" name="q" value="<?php echo htmlspecialchars((string) ($_GET['q'] ?? '')); ?>" placeholder="Nr., Titel, Kunde">
            </div>
            <div class="form-group" style="margin:0;">
                <label>Status</label>
                <select name="status">
                    <option value="">Alle</option>
                    <?php foreach (['draft', 'active', 'cancelled'] as $st): ?>
                    <option value="<?php echo $st; ?>"<?php echo ($_GET['status'] ?? '') === $st ? ' selected' : ''; ?>>
                        <?php echo htmlspecialchars($statusLabels[$st] ?? $st); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button type="submit" class="btn btn-secondary">Filtern</button>
        </form>

        <div class="data-table-container">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Nr.</th>
                        <th>Vertrag</th>
                        <th>Kunde</th>
                        <th>Typ</th>
                        <th>Fällig</th>
                        <th>Status</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                <?php if ($contracts === []): ?>
                    <tr><td colspan="7" class="text-muted">Noch keine Serviceverträge. <a href="index.php?tab=contracts&amp;new=1">Ersten Vertrag anlegen</a></td></tr>
                <?php else: ?>
                    <?php foreach ($contracts as $c): ?>
                    <tr>
                        <td><a href="index.php?tab=contracts&amp;view=<?php echo (int) $c['id']; ?>"><?php echo htmlspecialchars((string) $c['number']); ?></a></td>
                        <td><?php echo htmlspecialchars((string) $c['title']); ?></td>
                        <td><?php echo htmlspecialchars((string) ($c['company_name'] ?: trim(($c['first_name'] ?? '') . ' ' . ($c['last_name'] ?? '')))); ?></td>
                        <td><?php echo htmlspecialchars((string) ($c['contract_type'] ?? '—')); ?></td>
                        <td><?php echo htmlspecialchars((string) $c['next_due']); ?></td>
                        <td><?php echo htmlspecialchars(ServicevertraegeService::statusLabel((string) $c['status'])); ?></td>
                        <td class="actions text-right" style="white-space:nowrap;">
                            <a href="index.php?tab=contracts&amp;edit=<?php echo (int) $c['id']; ?>" class="btn btn-sm btn-secondary">Bearbeiten</a>
                            <a href="../servicevertraege/print.php?id=<?php echo (int) $c['id']; ?>" class="btn btn-sm btn-secondary" target="_blank" rel="noopener">Druck</a>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
