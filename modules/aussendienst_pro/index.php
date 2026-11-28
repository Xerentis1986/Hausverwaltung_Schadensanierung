<?php
declare(strict_types=1);

require __DIR__ . '/includes/aussendienst_pro_bootstrap.php';
aussendienst_pro_bootstrap();

$action = (string) ($_GET['action'] ?? 'list');
$flash = '';
$flashError = '';
$uid = aussendienst_pro_user_id();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postAction = (string) ($_POST['adp_action'] ?? '');
    $jobId = (int) ($_POST['id'] ?? 0);
    $r = ['success' => false, 'message' => 'Unbekannte Aktion.'];

    if ($postAction === 'create' || isset($_POST['create'])) {
        $r = AussendienstProService::createJob($_POST, $uid);
        if (!empty($r['id'])) {
            header('Location: index.php?action=view&id=' . (int) $r['id'] . '&ok=' . urlencode($r['message']));
            exit;
        }
    } elseif ($postAction === 'update') {
        $r = AussendienstProService::updateJob($jobId, $_POST, $uid);
        $action = 'view';
        $_GET['id'] = (string) $jobId;
    } elseif ($postAction === 'status') {
        $r = AussendienstProService::setStatus(
            $jobId,
            (string) ($_POST['status'] ?? ''),
            $uid,
            [
                'completion_notes' => (string) ($_POST['completion_notes'] ?? ''),
                'failure_reason' => (string) ($_POST['failure_reason'] ?? ''),
            ]
        );
        $action = 'view';
        $_GET['id'] = (string) $jobId;
    } elseif ($postAction === 'signature' || isset($_POST['signature'])) {
        $r = AussendienstProService::saveSignature(
            $jobId,
            (string) ($_POST['signer_name'] ?? ''),
            (string) ($_POST['signature_data'] ?? ''),
            $uid
        );
        $action = 'view';
        $_GET['id'] = (string) $jobId;
    } elseif ($postAction === 'photo' || isset($_POST['photo'])) {
        $r = AussendienstProService::addPhoto(
            $jobId,
            $_FILES['photo'] ?? [],
            (string) ($_POST['caption'] ?? ''),
            $uid,
            (string) ($_POST['photo_kind'] ?? 'other')
        );
        $action = 'view';
        $_GET['id'] = (string) $jobId;
    } elseif ($postAction === 'material' || isset($_POST['material'])) {
        $r = AussendienstProService::addMaterial(
            $jobId,
            (int) ($_POST['article_id'] ?? 0),
            (float) ($_POST['qty'] ?? 0),
            (string) ($_POST['note'] ?? ''),
            $uid,
            !empty($_POST['book_stock'])
        );
        $action = 'view';
        $_GET['id'] = (string) $jobId;
    } elseif ($postAction === 'checklist') {
        $r = AussendienstProService::toggleChecklistItem(
            (int) ($_POST['item_id'] ?? 0),
            !empty($_POST['is_done']),
            (string) ($_POST['notes'] ?? '')
        );
        $action = 'view';
        $_GET['id'] = (string) $jobId;
    } elseif ($postAction === 'tech_notes') {
        $r = AussendienstProService::saveTechNotes($jobId, (string) ($_POST['tech_notes'] ?? ''));
        $action = 'view';
        $_GET['id'] = (string) $jobId;
    } elseif ($postAction === 'time_start') {
        $r = AussendienstProService::startTime(
            $jobId,
            (string) ($_POST['entry_type'] ?? 'arbeit'),
            $uid,
            (string) ($_POST['notes'] ?? '')
        );
        $action = 'view';
        $_GET['id'] = (string) $jobId;
    } elseif ($postAction === 'time_stop') {
        $r = AussendienstProService::stopTime((int) ($_POST['entry_id'] ?? 0));
        $action = 'view';
        $_GET['id'] = (string) $jobId;
    } elseif ($postAction === 'apply_checklist') {
        $tplId = (int) ($_POST['checklist_template_id'] ?? 0);
        AussendienstProService::applyChecklistTemplate($jobId, $tplId, true);
        $r = ['success' => true, 'message' => 'Checkliste übernommen.'];
        $action = 'view';
        $_GET['id'] = (string) $jobId;
    } elseif (isset($_POST['complete'])) {
        $r = AussendienstProService::setStatus($jobId, 'done', $uid, [
            'completion_notes' => (string) ($_POST['completion_notes'] ?? ''),
        ]);
        $action = 'view';
        $_GET['id'] = (string) $jobId;
    }

    if (!empty($r['success'])) {
        $flash = (string) ($r['message'] ?? 'OK');
    } else {
        $flashError = (string) ($r['message'] ?? 'Fehler');
    }
}

if (!empty($_GET['ok'])) {
    $flash = (string) $_GET['ok'];
}

$customers = db()->fetchAll(
    "SELECT id, company_name, first_name, last_name, street, zip_code, city
     FROM customers ORDER BY company_name, last_name LIMIT 1500"
);
$technicians = AussendienstProService::listTechnicians();
$equipment = db()->tableExists('equipment')
    ? db()->fetchAll('SELECT id, customer_id, name, device_type FROM equipment WHERE status = \'active\' OR status IS NULL ORDER BY name LIMIT 1500')
    : [];
$templates = AussendienstProService::listChecklistTemplates();
$articles = db()->tableExists('articles')
    ? db()->fetchAll('SELECT id, article_number, name FROM articles ORDER BY name LIMIT 2000')
    : [];

$activeNav = 'board';
if ($action === 'create') {
    $activeNav = 'create';
    $pageTitle = 'Neuer Einsatz';
} elseif ($action === 'today') {
    $activeNav = 'today';
    $pageTitle = 'Meine Einsätze';
} elseif ($action === 'view') {
    $activeNav = 'board';
    $pageTitle = 'Einsatz';
} elseif ($action === 'edit') {
    $activeNav = 'board';
    $pageTitle = 'Einsatz bearbeiten';
} else {
    $pageTitle = 'Einsatzzentrale';
}

include __DIR__ . '/includes/aussendienst_pro_layout_top.php';

if ($flash !== '') {
    echo '<div class="alert alert-info">' . htmlspecialchars($flash) . '</div>';
}
if ($flashError !== '') {
    echo '<div class="alert alert-danger">' . htmlspecialchars($flashError) . '</div>';
}

if (!AussendienstProService::ready()) {
    echo '<div class="alert alert-warning">Datenbankschema fehlt. Bitte DB-Update ausführen (2.81.0 / 2.81.2).</div>';
    include __DIR__ . '/includes/aussendienst_pro_layout_bottom.php';
    exit;
}

if (!AussendienstProService::schemaPro()) {
    echo '<div class="alert alert-warning">Für die Einsatzzentrale bitte DB-Update <strong>2.81.2</strong> einspielen.</div>';
}

/* ========== CREATE ========== */
if ($action === 'create') {
    $preCustomer = (int) ($_GET['customer_id'] ?? 0);
    $preEquipment = (int) ($_GET['equipment_id'] ?? 0);
    $preContract = (int) ($_GET['svc_contract_id'] ?? 0);
    $preTitle = (string) ($_GET['title'] ?? '');
    $preDate = (string) ($_GET['scheduled_date'] ?? date('Y-m-d'));
    $preType = (string) ($_GET['job_type'] ?? 'wartung');
    ?>
    <form method="post" class="module-form">
        <input type="hidden" name="adp_action" value="create">
        <?php if ($preContract > 0): ?>
            <input type="hidden" name="svc_contract_id" value="<?= $preContract ?>">
        <?php endif; ?>
        <label>Titel
            <input name="title" required maxlength="200" value="<?= htmlspecialchars($preTitle !== '' ? $preTitle : 'Wartungseinsatz') ?>">
        </label>
        <div class="form-row">
            <label>Typ
                <select name="job_type">
                    <?php foreach (AussendienstProService::JOB_TYPES as $k => $lab): ?>
                        <option value="<?= htmlspecialchars($k) ?>" <?= $preType === $k ? 'selected' : '' ?>><?= htmlspecialchars($lab) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Priorität
                <select name="priority">
                    <?php foreach (AussendienstProService::PRIORITIES as $k => $lab): ?>
                        <option value="<?= htmlspecialchars($k) ?>" <?= $k === 'normal' ? 'selected' : '' ?>><?= htmlspecialchars($lab) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Datum
                <input type="date" name="scheduled_date" value="<?= htmlspecialchars($preDate) ?>">
            </label>
            <label>Uhrzeit
                <input type="time" name="scheduled_time">
            </label>
        </div>
        <div class="form-row">
            <label>Kunde
                <select name="customer_id" id="adp-customer">
                    <option value="">–</option>
                    <?php foreach ($customers as $c): ?>
                        <?php
                        $label = $c['company_name'] ?: trim(($c['first_name'] ?? '') . ' ' . ($c['last_name'] ?? ''));
                        $addr = trim(($c['street'] ?? '') . '|' . ($c['zip_code'] ?? '') . '|' . ($c['city'] ?? ''));
                        ?>
                        <option value="<?= (int) $c['id'] ?>"
                                data-addr="<?= htmlspecialchars($addr) ?>"
                            <?= $preCustomer === (int) $c['id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars((string) $label) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Techniker
                <select name="assigned_user_id">
                    <option value="">– zuweisen –</option>
                    <?php foreach ($technicians as $t): ?>
                        <option value="<?= (int) $t['id'] ?>">
                            <?= htmlspecialchars(trim(($t['first_name'] ?? '') . ' ' . ($t['last_name'] ?? '')) ?: (string) $t['username']) ?>
                            (<?= htmlspecialchars((string) ($t['role'] ?? '')) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Objekt / Anlage
                <select name="equipment_id" id="adp-equipment">
                    <option value="">–</option>
                    <?php foreach ($equipment as $e): ?>
                        <option value="<?= (int) $e['id'] ?>"
                                data-customer="<?= (int) ($e['customer_id'] ?? 0) ?>"
                            <?= $preEquipment === (int) $e['id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars((string) $e['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Checkliste
                <select name="checklist_template_id">
                    <option value="">Automatisch nach Typ</option>
                    <?php foreach ($templates as $tpl): ?>
                        <option value="<?= (int) $tpl['id'] ?>">
                            <?= htmlspecialchars((string) $tpl['name'] . ' (' . AussendienstProService::typeLabel((string) $tpl['job_type']) . ')') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
        </div>
        <div class="form-row">
            <label>Straße <input name="address_street" id="adp-street"></label>
            <label>PLZ <input name="address_zip" id="adp-zip"></label>
            <label>Ort <input name="address_city" id="adp-city"></label>
        </div>
        <label>Büro-Hinweise
            <textarea name="office_notes" rows="3" placeholder="Zugangscode, Ansprechpartner, Besonderheiten…"></textarea>
        </label>
        <div class="checks">
            <label><input type="checkbox" name="require_signature" value="1" checked> Kundensignatur erforderlich</label>
            <label><input type="checkbox" name="require_photo" value="1" checked> Foto erforderlich</label>
            <label><input type="checkbox" name="material_booking_pro" value="1" checked> Material → Lagerbuchung</label>
        </div>
        <button class="btn btn-primary" type="submit">Einsatz anlegen</button>
    </form>
    <script>
    (function () {
        var sel = document.getElementById('adp-customer');
        if (!sel) return;
        sel.addEventListener('change', function () {
            var opt = sel.options[sel.selectedIndex];
            var parts = (opt.getAttribute('data-addr') || '').split('|');
            document.getElementById('adp-street').value = parts[0] || '';
            document.getElementById('adp-zip').value = parts[1] || '';
            document.getElementById('adp-city').value = parts[2] || '';
        });
        if (sel.value) sel.dispatchEvent(new Event('change'));
    })();
    </script>
    <?php
    include __DIR__ . '/includes/aussendienst_pro_layout_bottom.php';
    exit;
}

/* ========== TODAY (Techniker) ========== */
if ($action === 'today') {
    $date = (string) ($_GET['date'] ?? date('Y-m-d'));
    $jobs = AussendienstProService::listJobs([
        'date' => $date,
        'assigned_user_id' => $uid,
        'status' => 'board',
    ]);
    // Auch nicht zugewiesene offene Einsätze des Tages für Admins sichtbar? Nur eigene.
    if ($jobs === [] && in_array((string) ($_SESSION['role'] ?? ''), ['admin', 'manager'], true)) {
        $jobs = AussendienstProService::listJobs(['date' => $date, 'status' => 'open']);
    }
    ?>
    <form method="get" class="adp-filters">
        <input type="hidden" name="action" value="today">
        <label>Tag <input type="date" name="date" value="<?= htmlspecialchars($date) ?>"></label>
        <button class="btn btn-secondary" type="submit">Anzeigen</button>
    </form>
    <div class="adp-today-list">
        <?php if ($jobs === []): ?>
            <p class="hint">Keine Einsätze für diesen Tag.</p>
        <?php endif; ?>
        <?php foreach ($jobs as $j): ?>
            <?php
            $addr = AussendienstProService::addressLine($j);
            if ($addr === '' && !empty($j['cust_street'])) {
                $addr = trim(($j['cust_street'] ?? '') . ', ' . trim(($j['cust_zip'] ?? '') . ' ' . ($j['cust_city'] ?? '')));
            }
            $maps = $addr !== '' ? 'https://www.google.com/maps/dir/?api=1&destination=' . rawurlencode($addr) : '';
            $st = (string) ($j['status'] ?? 'planned');
            ?>
            <article class="adp-today-item">
                <h3>
                    <a href="index.php?action=view&amp;id=<?= (int) $j['id'] ?>">
                        <?= htmlspecialchars((string) ($j['job_number'] ?? '#' . $j['id']) . ' · ' . $j['title']) ?>
                    </a>
                </h3>
                <p class="adp-meta">
                    <span class="adp-badge adp-badge--<?= htmlspecialchars($st) ?>"><?= htmlspecialchars(AussendienstProService::statusLabel($st)) ?></span>
                    <span class="adp-badge"><?= htmlspecialchars(AussendienstProService::typeLabel((string) ($j['job_type'] ?? ''))) ?></span>
                    <?php if (($j['priority'] ?? '') === 'urgent' || ($j['priority'] ?? '') === 'high'): ?>
                        <span class="adp-badge adp-badge--<?= htmlspecialchars((string) $j['priority']) ?>"><?= htmlspecialchars(AussendienstProService::priorityLabel((string) $j['priority'])) ?></span>
                    <?php endif; ?>
                    <br>
                    <?= htmlspecialchars(AussendienstProService::customerLabel($j)) ?>
                    <?php if (!empty($j['scheduled_time'])): ?> · <?= htmlspecialchars((string) $j['scheduled_time']) ?> Uhr<?php endif; ?>
                    <?php if ($addr !== ''): ?><br><?= htmlspecialchars($addr) ?><?php endif; ?>
                    <?php if (!empty($j['equipment_name'])): ?><br>Objekt: <?= htmlspecialchars((string) $j['equipment_name']) ?><?php endif; ?>
                </p>
                <div class="adp-today-actions">
                    <?php if ($maps !== ''): ?>
                        <a class="btn btn-secondary" target="_blank" rel="noopener" href="<?= htmlspecialchars($maps) ?>">Navigation</a>
                    <?php endif; ?>
                    <a class="btn btn-primary" href="index.php?action=view&amp;id=<?= (int) $j['id'] ?>">Öffnen</a>
                    <?php if (!in_array($st, ['done', 'cancelled', 'not_done'], true)): ?>
                        <form method="post" style="display:inline;">
                            <input type="hidden" name="adp_action" value="status">
                            <input type="hidden" name="id" value="<?= (int) $j['id'] ?>">
                            <input type="hidden" name="status" value="en_route">
                            <button class="btn btn-secondary" type="submit">Unterwegs</button>
                        </form>
                    <?php endif; ?>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
    <?php
    include __DIR__ . '/includes/aussendienst_pro_layout_bottom.php';
    exit;
}

/* ========== VIEW ========== */
if ($action === 'view') {
    $j = AussendienstProService::getJob((int) ($_GET['id'] ?? 0));
    if (!$j) {
        echo '<div class="alert alert-danger">Einsatz nicht gefunden.</div>';
        include __DIR__ . '/includes/aussendienst_pro_layout_bottom.php';
        exit;
    }
    $st = (string) ($j['status'] ?? 'planned');
    if ($st === 'open') {
        $st = 'planned';
    }
    $addr = AussendienstProService::addressLine($j);
    if ($addr === '' && !empty($j['cust_street'])) {
        $addr = trim(($j['cust_street'] ?? '') . ', ' . trim(($j['cust_zip'] ?? '') . ' ' . ($j['cust_city'] ?? '')));
    }
    $maps = AussendienstProService::mapsUrl($j);
    if ($maps === '' && $addr !== '') {
        $maps = 'https://www.google.com/maps/dir/?api=1&destination=' . rawurlencode($addr);
    }
    $openTime = null;
    foreach ($j['time_entries'] as $te) {
        if (empty($te['ended_at'])) {
            $openTime = $te;
        }
    }
    $nextStatuses = [
        'planned' => ['assigned', 'en_route', 'cancelled'],
        'assigned' => ['en_route', 'cancelled'],
        'en_route' => ['arrived', 'cancelled'],
        'arrived' => ['in_progress', 'not_done'],
        'in_progress' => ['done', 'not_done'],
        'done' => [],
        'not_done' => ['planned', 'assigned'],
        'cancelled' => ['planned'],
    ];
    $allowed = $nextStatuses[$st] ?? ['en_route', 'arrived', 'in_progress', 'done', 'not_done'];
    ?>
    <div class="adp-job-grid">
        <div>
            <section class="adp-card">
                <h2><?= htmlspecialchars((string) ($j['job_number'] ?? '#' . $j['id']) . ' · ' . $j['title']) ?></h2>
                <p class="adp-meta">
                    <span class="adp-badge adp-badge--<?= htmlspecialchars($st) ?>"><?= htmlspecialchars(AussendienstProService::statusLabel($st)) ?></span>
                    <span class="adp-badge"><?= htmlspecialchars(AussendienstProService::typeLabel((string) ($j['job_type'] ?? ''))) ?></span>
                    <span class="adp-badge adp-badge--<?= htmlspecialchars((string) ($j['priority'] ?? 'normal')) ?>"><?= htmlspecialchars(AussendienstProService::priorityLabel((string) ($j['priority'] ?? 'normal'))) ?></span>
                    <br>
                    Kunde: <strong><?= htmlspecialchars(AussendienstProService::customerLabel($j)) ?></strong>
                    <?php if (!empty($j['cust_phone'])): ?> · Tel. <?= htmlspecialchars((string) $j['cust_phone']) ?><?php endif; ?>
                    <br>
                    <?= $addr !== '' ? htmlspecialchars($addr) : 'Keine Adresse' ?>
                    <?php if (!empty($j['equipment_name'])): ?>
                        <br>Objekt: <?= htmlspecialchars((string) $j['equipment_name']) ?>
                        <?php if (!empty($j['serial_number'])): ?> · SN <?= htmlspecialchars((string) $j['serial_number']) ?><?php endif; ?>
                    <?php endif; ?>
                    <?php if (!empty($j['technician_name'])): ?>
                        <br>Techniker: <?= htmlspecialchars((string) $j['technician_name']) ?>
                    <?php endif; ?>
                    <?php if (!empty($j['scheduled_date'])): ?>
                        <br>Termin: <?= htmlspecialchars((string) $j['scheduled_date']) ?>
                        <?= !empty($j['scheduled_time']) ? htmlspecialchars((string) $j['scheduled_time']) . ' Uhr' : '' ?>
                    <?php endif; ?>
                    <?php if (!empty($j['contract_number'])): ?>
                        <br>Servicevertrag: <?= htmlspecialchars((string) ($j['contract_number'] . ' · ' . ($j['contract_title'] ?? ''))) ?>
                    <?php endif; ?>
                </p>
                <?php if (!empty($j['office_notes'])): ?>
                    <p><strong>Büro:</strong> <?= nl2br(htmlspecialchars((string) $j['office_notes'])) ?></p>
                <?php endif; ?>

                <div class="adp-status-bar">
                    <?php if ($maps !== ''): ?>
                        <a class="btn btn-secondary" target="_blank" rel="noopener" href="<?= htmlspecialchars($maps) ?>">Navigation</a>
                    <?php endif; ?>
                    <a class="btn btn-secondary" href="report.php?id=<?= (int) $j['id'] ?>" target="_blank">Protokoll</a>
                    <?php foreach ($allowed as $ns): ?>
                        <?php if ($ns === 'not_done' || $ns === 'done') {
                            continue;
                        } ?>
                        <form method="post" style="display:inline;">
                            <input type="hidden" name="adp_action" value="status">
                            <input type="hidden" name="id" value="<?= (int) $j['id'] ?>">
                            <input type="hidden" name="status" value="<?= htmlspecialchars($ns) ?>">
                            <button class="btn <?= $ns === 'en_route' || $ns === 'in_progress' ? 'btn-primary' : 'btn-secondary' ?>" type="submit">
                                <?= htmlspecialchars(AussendienstProService::statusLabel($ns)) ?>
                            </button>
                        </form>
                    <?php endforeach; ?>
                </div>

                <?php if (in_array('done', $allowed, true)): ?>
                <form method="post" class="inline-form" style="margin-top:.75rem;">
                    <input type="hidden" name="adp_action" value="status">
                    <input type="hidden" name="id" value="<?= (int) $j['id'] ?>">
                    <input type="hidden" name="status" value="done">
                    <input name="completion_notes" placeholder="Abschlussnotiz / Ergebnis" style="flex:1;min-width:200px;" value="<?= htmlspecialchars((string) ($j['tech_notes'] ?? '')) ?>">
                    <button class="btn btn-primary" type="submit">Erledigt abschließen</button>
                </form>
                <?php endif; ?>
                <?php if (in_array('not_done', $allowed, true)): ?>
                <form method="post" class="inline-form" style="margin-top:.5rem;">
                    <input type="hidden" name="adp_action" value="status">
                    <input type="hidden" name="id" value="<?= (int) $j['id'] ?>">
                    <input type="hidden" name="status" value="not_done">
                    <input name="failure_reason" required placeholder="Grund (nicht erledigt)" style="flex:1;min-width:200px;">
                    <button class="btn btn-secondary" type="submit">Nicht erledigt</button>
                </form>
                <?php endif; ?>
                <?php if (!empty($j['failure_reason'])): ?>
                    <p class="alert alert-warning" style="margin-top:.75rem;">Grund: <?= htmlspecialchars((string) $j['failure_reason']) ?></p>
                <?php endif; ?>
            </section>

            <section class="adp-card">
                <h3>Checkliste</h3>
                <?php if ($templates !== []): ?>
                <form method="post" class="inline-form" style="margin-bottom:.75rem;">
                    <input type="hidden" name="adp_action" value="apply_checklist">
                    <input type="hidden" name="id" value="<?= (int) $j['id'] ?>">
                    <select name="checklist_template_id">
                        <?php foreach ($templates as $tpl): ?>
                            <option value="<?= (int) $tpl['id'] ?>"><?= htmlspecialchars((string) $tpl['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button class="btn btn-secondary" type="submit">Vorlage laden</button>
                </form>
                <?php endif; ?>
                <ul class="adp-check-list">
                    <?php if (empty($j['checklist'])): ?>
                        <li class="hint">Keine Checkpunkte – Vorlage laden oder später ergänzen.</li>
                    <?php endif; ?>
                    <?php foreach ($j['checklist'] as $c): ?>
                        <li class="<?= !empty($c['is_done']) ? 'done' : '' ?>">
                            <form method="post" class="inline-form" style="width:100%;">
                                <input type="hidden" name="adp_action" value="checklist">
                                <input type="hidden" name="id" value="<?= (int) $j['id'] ?>">
                                <input type="hidden" name="item_id" value="<?= (int) $c['id'] ?>">
                                <label style="display:flex;gap:.5rem;align-items:center;flex:1;">
                                    <input type="checkbox" name="is_done" value="1" <?= !empty($c['is_done']) ? 'checked' : '' ?> onchange="this.form.submit()">
                                    <span><?= htmlspecialchars((string) $c['label']) ?></span>
                                </label>
                                <input name="notes" value="<?= htmlspecialchars((string) ($c['notes'] ?? '')) ?>" placeholder="Notiz" style="max-width:180px;">
                            </form>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </section>

            <section class="adp-card">
                <h3>Zeiterfassung</h3>
                <?php if ($openTime): ?>
                    <p>Läuft: <strong><?= htmlspecialchars(AussendienstProService::TIME_TYPES[$openTime['entry_type']] ?? $openTime['entry_type']) ?></strong>
                        seit <?= htmlspecialchars((string) $openTime['started_at']) ?></p>
                    <form method="post">
                        <input type="hidden" name="adp_action" value="time_stop">
                        <input type="hidden" name="id" value="<?= (int) $j['id'] ?>">
                        <input type="hidden" name="entry_id" value="<?= (int) $openTime['id'] ?>">
                        <button class="btn btn-primary" type="submit">Stoppen</button>
                    </form>
                <?php else: ?>
                    <form method="post" class="inline-form">
                        <input type="hidden" name="adp_action" value="time_start">
                        <input type="hidden" name="id" value="<?= (int) $j['id'] ?>">
                        <select name="entry_type">
                            <?php foreach (AussendienstProService::TIME_TYPES as $k => $lab): ?>
                                <option value="<?= htmlspecialchars($k) ?>"><?= htmlspecialchars($lab) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <button class="btn btn-primary" type="submit">Start</button>
                    </form>
                <?php endif; ?>
                <?php if (!empty($j['time_entries'])): ?>
                    <table class="data-table" style="margin-top:.75rem;">
                        <tr><th>Art</th><th>Start</th><th>Ende</th><th>Min</th></tr>
                        <?php foreach ($j['time_entries'] as $t): ?>
                            <tr>
                                <td><?= htmlspecialchars(AussendienstProService::TIME_TYPES[$t['entry_type']] ?? $t['entry_type']) ?></td>
                                <td><?= htmlspecialchars((string) $t['started_at']) ?></td>
                                <td><?= htmlspecialchars((string) ($t['ended_at'] ?? 'läuft')) ?></td>
                                <td><?= htmlspecialchars((string) ($t['minutes'] ?? '–')) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </table>
                <?php endif; ?>
            </section>

            <section class="adp-card">
                <h3>Techniker-Notizen</h3>
                <form method="post">
                    <input type="hidden" name="adp_action" value="tech_notes">
                    <input type="hidden" name="id" value="<?= (int) $j['id'] ?>">
                    <textarea name="tech_notes" rows="4" style="width:100%;" placeholder="Befund, Maßnahmen, Nachbestellung…"><?= htmlspecialchars((string) ($j['tech_notes'] ?? '')) ?></textarea>
                    <button class="btn btn-secondary" type="submit" style="margin-top:.5rem;">Notizen speichern</button>
                </form>
            </section>
        </div>

        <div>
            <section class="adp-card">
                <h3>Kundensignatur <?= !empty($j['require_signature']) ? '<span class="adp-badge adp-badge--urgent">Pflicht</span>' : '' ?></h3>
                <?php if (!empty($j['signatures'])): ?>
                    <?php foreach ($j['signatures'] as $s): ?>
                        <p><?= htmlspecialchars((string) ($s['signer_name'] ?? '') . ' · ' . ($s['signed_at'] ?? '')) ?></p>
                        <?php if (!empty($s['signature_data'])): ?>
                            <img src="<?= htmlspecialchars((string) $s['signature_data']) ?>" alt="Signatur" style="max-width:100%;border:1px solid #e5e7eb;border-radius:6px;">
                        <?php endif; ?>
                    <?php endforeach; ?>
                <?php endif; ?>
                <canvas id="signature" width="600" height="160"></canvas>
                <form method="post" class="inline-form" style="margin-top:.5rem;" onsubmit="this.signature_data.value=document.getElementById('signature').toDataURL('image/png');">
                    <input type="hidden" name="adp_action" value="signature">
                    <input type="hidden" name="id" value="<?= (int) $j['id'] ?>">
                    <input type="hidden" name="signature_data" value="">
                    <input name="signer_name" placeholder="Name des Kunden" required>
                    <button class="btn btn-primary" name="signature" type="submit">Signatur speichern</button>
                    <button class="btn btn-secondary" type="button" onclick="adpClearSig()">Löschen</button>
                </form>
            </section>

            <section class="adp-card">
                <h3>Fotos <?= !empty($j['require_photo']) ? '<span class="adp-badge adp-badge--urgent">Pflicht</span>' : '' ?></h3>
                <form method="post" enctype="multipart/form-data" class="inline-form">
                    <input type="hidden" name="adp_action" value="photo">
                    <input type="hidden" name="id" value="<?= (int) $j['id'] ?>">
                    <input type="file" name="photo" accept="image/*" capture="environment" required>
                    <select name="photo_kind">
                        <option value="before">Vorher</option>
                        <option value="after">Nachher</option>
                        <option value="other">Sonstiges</option>
                    </select>
                    <input name="caption" placeholder="Beschreibung">
                    <button class="btn btn-primary" type="submit" name="photo">Hochladen</button>
                </form>
                <div class="adp-photo-grid" style="margin-top:.75rem;">
                    <?php foreach ($j['photos'] as $p): ?>
                        <a href="../../<?= htmlspecialchars((string) $p['file_path']) ?>" target="_blank">
                            <img src="../../<?= htmlspecialchars((string) $p['file_path']) ?>" alt="">
                            <span><?= htmlspecialchars((string) (($p['photo_kind'] ?? '') !== 'other' && ($p['photo_kind'] ?? '') !== '' ? ($p['photo_kind'] . ': ') : '') . ($p['caption'] ?? 'Foto')) ?></span>
                        </a>
                    <?php endforeach; ?>
                </div>
            </section>

            <section class="adp-card">
                <h3>Material</h3>
                <form method="post" class="inline-form">
                    <input type="hidden" name="adp_action" value="material">
                    <input type="hidden" name="id" value="<?= (int) $j['id'] ?>">
                    <select name="article_id" required style="max-width:220px;">
                        <option value="">Artikel…</option>
                        <?php foreach ($articles as $a): ?>
                            <option value="<?= (int) $a['id'] ?>"><?= htmlspecialchars((string) ($a['article_number'] . ' · ' . $a['name'])) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <input type="number" step="0.01" min="0.01" name="qty" value="1" required style="width:90px;">
                    <input name="note" placeholder="Notiz / Nachbestellung">
                    <label style="display:flex;align-items:center;gap:.35rem;font-weight:400;">
                        <input type="checkbox" name="book_stock" value="1" <?= !empty($j['material_booking_pro']) ? 'checked' : '' ?>> Lager
                    </label>
                    <button class="btn btn-primary" type="submit" name="material">Hinzufügen</button>
                </form>
                <?php if (!empty($j['materials'])): ?>
                    <table class="data-table" style="margin-top:.75rem;">
                        <tr><th>Artikel</th><th>Menge</th><th>Notiz</th><th>Lager</th></tr>
                        <?php foreach ($j['materials'] as $m): ?>
                            <tr>
                                <td><?= htmlspecialchars((string) (($m['article_number'] ?? '') . ' · ' . ($m['name'] ?? ''))) ?></td>
                                <td><?= htmlspecialchars((string) $m['qty']) ?></td>
                                <td><?= htmlspecialchars((string) ($m['note'] ?? '')) ?></td>
                                <td><?= !empty($m['booked_to_stock']) ? 'gebucht' : '–' ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </table>
                <?php endif; ?>
            </section>

            <section class="adp-card">
                <h3>Historie Kunde / Objekt</h3>
                <?php if (empty($j['history'])): ?>
                    <p class="hint">Keine früheren Einsätze.</p>
                <?php else: ?>
                    <table class="data-table">
                        <tr><th>Nr.</th><th>Titel</th><th>Status</th><th>Datum</th></tr>
                        <?php foreach ($j['history'] as $h): ?>
                            <tr>
                                <td><a href="index.php?action=view&amp;id=<?= (int) $h['id'] ?>"><?= htmlspecialchars((string) ($h['job_number'] ?? '#' . $h['id'])) ?></a></td>
                                <td><?= htmlspecialchars((string) $h['title']) ?></td>
                                <td><?= htmlspecialchars(AussendienstProService::statusLabel((string) $h['status'])) ?></td>
                                <td><?= htmlspecialchars((string) ($h['scheduled_date'] ?? $h['completed_at'] ?? $h['created_at'] ?? '')) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </table>
                <?php endif; ?>
            </section>

            <section class="adp-card">
                <h3>Büro: Einsatz bearbeiten</h3>
                <form method="post" class="module-form" style="border:0;padding:0;max-width:none;">
                    <input type="hidden" name="adp_action" value="update">
                    <input type="hidden" name="id" value="<?= (int) $j['id'] ?>">
                    <label>Titel <input name="title" value="<?= htmlspecialchars((string) $j['title']) ?>" required></label>
                    <div class="form-row">
                        <label>Typ
                            <select name="job_type">
                                <?php foreach (AussendienstProService::JOB_TYPES as $k => $lab): ?>
                                    <option value="<?= htmlspecialchars($k) ?>" <?= ($j['job_type'] ?? '') === $k ? 'selected' : '' ?>><?= htmlspecialchars($lab) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <label>Priorität
                            <select name="priority">
                                <?php foreach (AussendienstProService::PRIORITIES as $k => $lab): ?>
                                    <option value="<?= htmlspecialchars($k) ?>" <?= ($j['priority'] ?? '') === $k ? 'selected' : '' ?>><?= htmlspecialchars($lab) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <label>Datum <input type="date" name="scheduled_date" value="<?= htmlspecialchars((string) ($j['scheduled_date'] ?? '')) ?>"></label>
                        <label>Zeit <input type="time" name="scheduled_time" value="<?= htmlspecialchars((string) ($j['scheduled_time'] ?? '')) ?>"></label>
                    </div>
                    <div class="form-row">
                        <label>Techniker
                            <select name="assigned_user_id">
                                <option value="">–</option>
                                <?php foreach ($technicians as $t): ?>
                                    <option value="<?= (int) $t['id'] ?>" <?= (int) ($j['assigned_user_id'] ?? 0) === (int) $t['id'] ? 'selected' : '' ?>>
                                        <?= htmlspecialchars(trim(($t['first_name'] ?? '') . ' ' . ($t['last_name'] ?? '')) ?: (string) $t['username']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <label>Kunde
                            <select name="customer_id">
                                <option value="">–</option>
                                <?php foreach ($customers as $c): ?>
                                    <option value="<?= (int) $c['id'] ?>" <?= (int) ($j['customer_id'] ?? 0) === (int) $c['id'] ? 'selected' : '' ?>>
                                        <?= htmlspecialchars((string) ($c['company_name'] ?: trim(($c['first_name'] ?? '') . ' ' . ($c['last_name'] ?? '')))) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                    </div>
                    <div class="form-row">
                        <label>Straße <input name="address_street" value="<?= htmlspecialchars((string) ($j['address_street'] ?? '')) ?>"></label>
                        <label>PLZ <input name="address_zip" value="<?= htmlspecialchars((string) ($j['address_zip'] ?? '')) ?>"></label>
                        <label>Ort <input name="address_city" value="<?= htmlspecialchars((string) ($j['address_city'] ?? '')) ?>"></label>
                    </div>
                    <label>Büro-Hinweise <textarea name="office_notes" rows="2"><?= htmlspecialchars((string) ($j['office_notes'] ?? '')) ?></textarea></label>
                    <div class="checks">
                        <label><input type="checkbox" name="require_signature" value="1" <?= !empty($j['require_signature']) ? 'checked' : '' ?>> Signatur Pflicht</label>
                        <label><input type="checkbox" name="require_photo" value="1" <?= !empty($j['require_photo']) ? 'checked' : '' ?>> Foto Pflicht</label>
                        <label><input type="checkbox" name="material_booking_pro" value="1" <?= !empty($j['material_booking_pro']) ? 'checked' : '' ?>> Material → Lager</label>
                    </div>
                    <button class="btn btn-primary" type="submit">Speichern</button>
                </form>
            </section>
        </div>
    </div>
    <script>
    (function () {
        var c = document.getElementById('signature');
        if (!c) return;
        var x = c.getContext('2d');
        var d = false;
        function pos(e) {
            var r = c.getBoundingClientRect();
            var cx = (e.clientX !== undefined ? e.clientX : (e.touches && e.touches[0] ? e.touches[0].clientX : 0));
            var cy = (e.clientY !== undefined ? e.clientY : (e.touches && e.touches[0] ? e.touches[0].clientY : 0));
            return { x: (cx - r.left) * (c.width / r.width), y: (cy - r.top) * (c.height / r.height) };
        }
        function start(e) { d = true; var p = pos(e); x.beginPath(); x.moveTo(p.x, p.y); e.preventDefault(); }
        function move(e) { if (!d) return; var p = pos(e); x.lineTo(p.x, p.y); x.stroke(); e.preventDefault(); }
        function end() { d = false; }
        c.addEventListener('pointerdown', start);
        c.addEventListener('pointermove', move);
        c.addEventListener('pointerup', end);
        c.addEventListener('pointerleave', end);
        window.adpClearSig = function () { x.clearRect(0, 0, c.width, c.height); };
    })();
    </script>
    <?php
    include __DIR__ . '/includes/aussendienst_pro_layout_bottom.php';
    exit;
}

/* ========== BOARD / LIST (Büro) ========== */
$filterDate = (string) ($_GET['date'] ?? date('Y-m-d'));
$filterStatus = (string) ($_GET['status'] ?? 'board');
$filterTech = (int) ($_GET['assigned_user_id'] ?? 0);
$filterType = (string) ($_GET['job_type'] ?? '');
$filterQ = trim((string) ($_GET['q'] ?? ''));
$showAll = !empty($_GET['all']);

$filters = [
    'status' => $filterStatus,
    'assigned_user_id' => $filterTech,
    'job_type' => $filterType,
    'q' => $filterQ,
];
if (!$showAll) {
    $filters['date'] = $filterDate;
}
$jobs = AussendienstProService::listJobs($filters);
$counts = AussendienstProService::statusCounts($showAll ? null : $filterDate);
?>
<section class="adp-board">
    <?php foreach (['planned' => 'Geplant', 'assigned' => 'Zugewiesen', 'en_route' => 'Unterwegs', 'in_progress' => 'In Arbeit', 'done' => 'Erledigt', 'not_done' => 'Offen/Problem'] as $sk => $sl): ?>
        <div class="adp-board-card">
            <strong><?= (int) ($counts[$sk] ?? 0) + ($sk === 'in_progress' ? (int) ($counts['arrived'] ?? 0) : 0) ?></strong>
            <span><?= htmlspecialchars($sl) ?><?= $showAll ? '' : ' (Tag)' ?></span>
        </div>
    <?php endforeach; ?>
</section>

<form method="get" class="adp-filters">
    <label>Datum <input type="date" name="date" value="<?= htmlspecialchars($filterDate) ?>" <?= $showAll ? 'disabled' : '' ?>></label>
    <label>Status
        <select name="status">
            <option value="board" <?= $filterStatus === 'board' ? 'selected' : '' ?>>Alle (ohne Storno)</option>
            <option value="open" <?= $filterStatus === 'open' ? 'selected' : '' ?>>Offen</option>
            <?php foreach (AussendienstProService::STATUSES as $k => $lab): ?>
                <option value="<?= htmlspecialchars($k) ?>" <?= $filterStatus === $k ? 'selected' : '' ?>><?= htmlspecialchars($lab) ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <label>Techniker
        <select name="assigned_user_id">
            <option value="">Alle</option>
            <?php foreach ($technicians as $t): ?>
                <option value="<?= (int) $t['id'] ?>" <?= $filterTech === (int) $t['id'] ? 'selected' : '' ?>>
                    <?= htmlspecialchars(trim(($t['first_name'] ?? '') . ' ' . ($t['last_name'] ?? '')) ?: (string) $t['username']) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </label>
    <label>Typ
        <select name="job_type">
            <option value="">Alle</option>
            <?php foreach (AussendienstProService::JOB_TYPES as $k => $lab): ?>
                <option value="<?= htmlspecialchars($k) ?>" <?= $filterType === $k ? 'selected' : '' ?>><?= htmlspecialchars($lab) ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <label>Suche <input name="q" value="<?= htmlspecialchars($filterQ) ?>" placeholder="Nr., Titel, Kunde"></label>
    <label style="display:flex;align-items:center;gap:.35rem;"><input type="checkbox" name="all" value="1" <?= $showAll ? 'checked' : '' ?>> Alle Tage</label>
    <button class="btn btn-primary" type="submit">Filtern</button>
    <a class="btn btn-secondary" href="index.php?action=create">+ Neuer Einsatz</a>
</form>

<table class="data-table">
    <thead>
        <tr>
            <th>Nr.</th>
            <th>Einsatz</th>
            <th>Kunde / Adresse</th>
            <th>Typ</th>
            <th>Prio</th>
            <th>Techniker</th>
            <th>Termin</th>
            <th>Status</th>
        </tr>
    </thead>
    <tbody>
    <?php if ($jobs === []): ?>
        <tr><td colspan="8" class="hint">Keine Einsätze. <a href="index.php?action=create">Ersten Einsatz anlegen</a></td></tr>
    <?php endif; ?>
    <?php foreach ($jobs as $j): ?>
        <?php
        $st = (string) ($j['status'] ?? 'planned');
        $addr = AussendienstProService::addressLine($j);
        if ($addr === '' && !empty($j['cust_city'])) {
            $addr = trim(($j['cust_street'] ?? '') . ', ' . ($j['cust_zip'] ?? '') . ' ' . ($j['cust_city'] ?? ''));
        }
        ?>
        <tr>
            <td><a href="index.php?action=view&amp;id=<?= (int) $j['id'] ?>"><?= htmlspecialchars((string) ($j['job_number'] ?? '#' . $j['id'])) ?></a></td>
            <td>
                <a href="index.php?action=view&amp;id=<?= (int) $j['id'] ?>"><strong><?= htmlspecialchars((string) $j['title']) ?></strong></a>
                <?php if (!empty($j['equipment_name'])): ?><br><small><?= htmlspecialchars((string) $j['equipment_name']) ?></small><?php endif; ?>
            </td>
            <td>
                <?= htmlspecialchars(AussendienstProService::customerLabel($j)) ?>
                <?php if ($addr !== ''): ?><br><small><?= htmlspecialchars($addr) ?></small><?php endif; ?>
            </td>
            <td><?= htmlspecialchars(AussendienstProService::typeLabel((string) ($j['job_type'] ?? ''))) ?></td>
            <td><span class="adp-badge adp-badge--<?= htmlspecialchars((string) ($j['priority'] ?? 'normal')) ?>"><?= htmlspecialchars(AussendienstProService::priorityLabel((string) ($j['priority'] ?? 'normal'))) ?></span></td>
            <td><?= htmlspecialchars(trim((string) ($j['technician_name'] ?? '')) ?: '–') ?></td>
            <td>
                <?= htmlspecialchars((string) ($j['scheduled_date'] ?? '–')) ?>
                <?php if (!empty($j['scheduled_time'])): ?><br><small><?= htmlspecialchars((string) $j['scheduled_time']) ?></small><?php endif; ?>
            </td>
            <td><span class="adp-badge adp-badge--<?= htmlspecialchars($st) ?>"><?= htmlspecialchars(AussendienstProService::statusLabel($st)) ?></span></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
<?php
include __DIR__ . '/includes/aussendienst_pro_layout_bottom.php';
