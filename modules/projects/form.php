<?php
/**
 * Projekt Formular
 * CRM & ERP System
 */

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/project.class.php';
require_once __DIR__ . '/../sorglos24/sorglos24.class.php';
require_once __DIR__ . '/../customers/customer.class.php';
require_once __DIR__ . '/../../includes/nav_return.php';

initDatabase();
Auth::requireLogin();

$projectId = $_GET['id'] ?? null;
$project = null;
$isEdit = false;

if ($projectId) {
    $project = Project::getById($projectId);
    $isEdit = true;
} elseif (isset($_GET['customer_id'])) {
    $project = ['customer_id' => (int)$_GET['customer_id']];
}

$customers = Customer::getAll([], 1000, 0);
$users = Auth::getFilterUsers();
$selectedCustomers = $isEdit ? Sorglos24::projectCustomerIds((int) $projectId) : array_values(array_filter([(int) ($project['customer_id'] ?? 0)]));
$selectedStaff = $isEdit ? Sorglos24::projectMemberIds((int) $projectId) : array_values(array_filter([(int) ($project['manager_id'] ?? 0)]));
if ($selectedStaff === [] && !empty($project['manager_id'])) {
    $selectedStaff = [(int) $project['manager_id']];
}
$selectedStatuses = $isEdit ? Sorglos24::projectStatusIds((int) $projectId) : [];
$projectTypes = Sorglos24::projectTypes(false);
$projectStatuses = Sorglos24::projectStatuses(false);
$customerSuggest = [];
foreach ($customers as $c) {
    if (($c['status'] ?? '') === 'inactive') {
        continue;
    }
    $customerSuggest[] = [
        'id' => (int) $c['id'],
        'level' => (string) ($c['org_level'] ?? ''),
        'parent_id' => (int) ($c['parent_id'] ?? 0),
        'street' => (string) ($c['street'] ?? ''),
        'house_number' => (string) ($c['house_number'] ?? ''),
        'staircase' => (string) ($c['staircase'] ?? ''),
        'floor' => (string) ($c['floor_label'] ?? ''),
        'top_label' => (string) ($c['top_label'] ?? ''),
        'zip_code' => (string) ($c['zip_code'] ?? ''),
        'city' => (string) ($c['city'] ?? ''),
        'company_name' => (string) ($c['company_name'] ?? ''),
        'person' => trim(((string) ($c['first_name'] ?? '')) . ' ' . ((string) ($c['last_name'] ?? ''))),
    ];
}
$hasReferenceFields = db()->columnExists('projects', 'reference_images_json');
$referenceImages = Project::referenceImages($project ?? []);
$referenceImagesJson = json_encode($referenceImages, JSON_UNESCAPED_UNICODE);

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = $_POST;
    unset($data['return']);
    
    // Hilfsfunktion für NULL-Werte (leere Strings in NULL umwandeln)
    $nullIfEmpty = function($value) {
        return (isset($value) && $value !== '') ? $value : null;
    };
    
    // Integer-Spalten
    $data['manager_id'] = $nullIfEmpty($data['manager_id'] ?? null);
    $data['order_id'] = $nullIfEmpty($data['order_id'] ?? null);
    
    // Datums-Spalten
    $data['start_date'] = $nullIfEmpty($data['start_date'] ?? null);
    $data['end_date'] = $nullIfEmpty($data['end_date'] ?? null);
    $data['site_color'] = $nullIfEmpty($data['site_color'] ?? null);
    
    try {
        $db = db();
        
        if (!$db->columnExists('projects', 'site_color')) {
            unset($data['site_color']);
        }

        Project::applyReferenceFormData($data, $_POST);
        $extras = Sorglos24::pullProjectExtras($data);

        if ($isEdit) {
            unset($data['project_number']);
            $db->update('projects', $data, 'id = ?', [$projectId]);
            Sorglos24::storeProjectExtras((int) $projectId, $extras);
            nav_redirect_after_save('view.php', (int)$projectId, 'index.php', 'Projekt aktualisiert', true);
        } else {
            $db->beginTransaction();
            $data['project_number'] = Sorglos24::allocateProjectNumber((string) $data['damage_type']);
            if (!$db->columnExists('projects', 'site_color')) {
                unset($data['site_color']);
            }
            $newId = (int)$db->insert('projects', $data);
            if ($newId > 0) {
                Sorglos24::storeProjectExtras($newId, $extras);
            }
            $db->commit();
            nav_redirect_after_save('view.php', $newId > 0 ? $newId : null, 'index.php', 'Projekt erstellt', false);
        }
    } catch (Exception $e) {
        if (isset($db) && $db->inTransaction()) {
            $db->rollback();
        }
        $error = 'Fehler: ' . $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <title><?php echo $isEdit ? 'Projekt bearbeiten' : 'Neues Projekt'; ?> - CRM & ERP</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <?php if ($hasReferenceFields): ?>
    <link rel="stylesheet" href="../website/assets/media-picker.css">
    <?php endif; ?>
</head>
<body>
    <?php include __DIR__ . '/../../templates/header.php'; ?>
    <?php include __DIR__ . '/../../templates/navigation.php'; ?>
    
    <main class="main-content">
        <div class="page-header">
            <h1><?php echo $isEdit ? 'Projekt bearbeiten' : 'Neues Projekt'; ?></h1>
            <a href="<?php echo nav_return_href('index.php'); ?>" class="btn btn-secondary">← Zurück</a>
        </div>
        
        <?php if ($error): ?>
            <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>
        
        <form method="POST" class="form-container">
            <?php echo nav_return_hidden_input(); ?>
            <div class="form-sections">
                <div class="form-section">
                    <h3>Basisdaten</h3>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="damage_type">Art *</label>
                            <select id="damage_type" name="damage_type" required>
                                <option value="">wählen</option>
                                <?php foreach ($projectTypes as $type): ?>
                                    <?php if (empty($type['is_active']) && ($project['damage_type'] ?? '') !== ($type['code'] ?? '')) continue; ?>
                                    <option value="<?php echo htmlspecialchars((string) $type['code']); ?>" <?php echo ($project['damage_type'] ?? '') === ($type['code'] ?? '') ? 'selected' : ''; ?>><?php echo htmlspecialchars($type['name'] . ' (' . $type['code'] . ')'); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <p class="hint">Neue Nummer wie B26-002, je Art und Jahr. Bestehende Nummern bleiben. Das Kundenpräfix bleibt außen vor.</p>
                        </div>
                        <div class="form-group">
                            <label for="short_description">Kurzbeschreibung</label>
                            <input type="text" id="short_description" name="short_description" maxlength="255" value="<?php echo htmlspecialchars($project['short_description'] ?? ''); ?>">
                        </div>
                    </div>
                    <div class="form-group">
                        <label for="name">Projektname *</label>
                        <input type="text" id="name" name="name" value="<?php echo htmlspecialchars($project['name'] ?? ''); ?>" required>
                        <p class="hint">Vorschlag aus Straße, Hausnummer, Top, PLZ und Ort. Das Feld bleibt änderbar.</p>
                    </div>
                    <input type="hidden" name="customer_id" id="customer_id" value="<?php echo (int) ($project['customer_id'] ?? 0); ?>">
                    <div class="form-group">
                        <label>Kunde, WEG und Tops</label>
                        <div id="customer-checks" style="max-height:240px;overflow:auto;border:1px solid #e2e8f0;border-radius:8px;padding:8px">
                            <?php foreach ($customers as $c): if (($c['status'] ?? '') === 'inactive') continue; ?>
                                <label style="display:block;margin:.2rem 0" data-level="<?php echo htmlspecialchars((string) ($c['org_level'] ?? '')); ?>" data-parent="<?php echo (int) ($c['parent_id'] ?? 0); ?>">
                                    <input type="checkbox" name="customer_ids[]" value="<?php echo (int) $c['id']; ?>" data-level="<?php echo htmlspecialchars((string) ($c['org_level'] ?? '')); ?>" data-parent="<?php echo (int) ($c['parent_id'] ?? 0); ?>" <?php echo in_array((int) $c['id'], $selectedCustomers, true) ? 'checked' : ''; ?>>
                                    <?php echo htmlspecialchars(Sorglos24::customerLabel($c)); ?>
                                </label>
                            <?php endforeach; ?>
                        </div>
                        <p class="hint">Hauptkunde ist die Genossenschaft oder die Privatperson. Tops nur derselben WEG. Bei einer Privatperson entfallen WEG und Top.</p>
                    </div>
                    
                    <div class="form-group">
                        <label for="description">Beschreibung</label>
                        <textarea id="description" name="description" rows="3"><?php echo htmlspecialchars($project['description'] ?? ''); ?></textarea>
                    </div>
                    <div class="form-group">
                        <label>Meilensteine</label>
                        <div class="form-row">
                            <?php foreach ($projectStatuses as $status): ?>
                                <?php if (empty($status['is_active']) && !in_array((int) ($status['id'] ?? 0), $selectedStatuses, true)) continue; ?>
                                <?php if ((int) ($status['id'] ?? 0) <= 0) continue; ?>
                                <label><input type="checkbox" name="status_ids[]" value="<?php echo (int) $status['id']; ?>" <?php echo in_array((int) $status['id'], $selectedStatuses, true) ? 'checked' : ''; ?>> <?php echo htmlspecialchars((string) $status['name']); ?></label>
                            <?php endforeach; ?>
                        </div>
                        <p class="hint">Mehrere Häkchen gleichzeitig sind möglich. Prüfung und Mängel gibt es nicht.</p>
                    </div>

                    <div class="form-row">
                        <div class="form-group"><label for="site_street">Straße</label><input type="text" id="site_street" name="site_street" value="<?php echo htmlspecialchars($project['site_street'] ?? ''); ?>"></div>
                        <div class="form-group"><label for="site_house_no">Nr.</label><input type="text" id="site_house_no" name="site_house_no" value="<?php echo htmlspecialchars($project['site_house_no'] ?? ''); ?>"></div>
                        <div class="form-group"><label for="site_staircase">Stiege</label><input type="text" id="site_staircase" name="site_staircase" value="<?php echo htmlspecialchars($project['site_staircase'] ?? ''); ?>"></div>
                        <div class="form-group"><label for="site_floor">Stockwerk</label><input type="text" id="site_floor" name="site_floor" value="<?php echo htmlspecialchars($project['site_floor'] ?? ''); ?>"></div>
                        <div class="form-group"><label for="site_unit">TOP bzw. Hausnummer</label><input type="text" id="site_unit" name="site_unit" value="<?php echo htmlspecialchars($project['site_unit'] ?? ''); ?>"></div>
                        <div class="form-group"><label for="site_zip">PLZ</label><input type="text" id="site_zip" name="site_zip" value="<?php echo htmlspecialchars($project['site_zip'] ?? ''); ?>"></div>
                        <div class="form-group"><label for="site_city">Ort</label><input type="text" id="site_city" name="site_city" value="<?php echo htmlspecialchars($project['site_city'] ?? ''); ?>"></div>
                    </div>
                    <div class="form-group">
                        <label for="project_address">Projektadresse</label>
                        <textarea id="project_address" name="project_address" rows="3" placeholder="Straße, PLZ Ort, ggf. Zusatz"><?php echo htmlspecialchars($project['project_address'] ?? ''); ?></textarea>
                        <small class="hint">Die Einzelfelder bleiben änderbar. Diese Zeile wird auf den Belegen angedruckt.</small>
                    </div>

                    <?php if ($hasReferenceFields): ?>
                    <div class="form-group">
                        <label><input type="checkbox" name="is_reference" value="1" <?php echo !empty($project['is_reference']) ? 'checked' : ''; ?>> Referenzprojekt (auf Website anzeigen)</label>
                        <small class="hint">Nur markierte Projekte erscheinen im Referenz-Bereich des Poolshops (sofern unter Theme aktiviert).</small>
                    </div>
                    <div class="form-group">
                        <label>Referenzfotos</label>
                        <input type="hidden" name="reference_images_json" id="project-reference-images-json" value="<?php echo htmlspecialchars($referenceImagesJson); ?>">
                        <div id="project-reference-images-list" class="hero-slider-list"></div>
                        <button type="button" class="btn btn-secondary" id="project-reference-images-add">+ Fotos aus Medienbibliothek</button>
                        <small class="hint">Beliebig viele Bilder – das erste Foto wird als Vorschaubild verwendet.</small>
                    </div>
                    <?php elseif (db()->columnExists('projects', 'featured_image')): ?>
                    <div class="form-group">
                        <label for="featured_image">Referenzbild (URL)</label>
                        <input type="text" id="featured_image" name="featured_image" class="form-control" value="<?php echo htmlspecialchars($project['featured_image'] ?? ''); ?>" placeholder="uploads/… oder Medien-URL">
                        <small class="hint">Wird für Website-Referenzen und CMS-Sync verwendet.</small>
                    </div>
                    <?php endif; ?>
                    
                    <div class="form-group">
                        <label for="status">Status</label>
                        <select id="status" name="status">
                            <option value="planning" <?php echo ($project['status'] ?? '') === 'planning' ? 'selected' : ''; ?>>Planung</option>
                            <option value="active" <?php echo ($project['status'] ?? '') === 'active' ? 'selected' : ''; ?>>Aktiv</option>
                            <option value="on_hold" <?php echo ($project['status'] ?? '') === 'on_hold' ? 'selected' : ''; ?>>Pausiert</option>
                            <option value="completed" <?php echo ($project['status'] ?? '') === 'completed' ? 'selected' : ''; ?>>Abgeschlossen</option>
                            <option value="cancelled" <?php echo ($project['status'] ?? '') === 'cancelled' ? 'selected' : ''; ?>>Abgebrochen</option>
                        </select>
                    </div>
                </div>
                
                <div class="form-section">
                    <h3>Zeitraum & Budget</h3>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="start_date">Startdatum</label>
                            <input type="date" id="start_date" name="start_date" value="<?php echo htmlspecialchars($project['start_date'] ?? ''); ?>">
                        </div>
                        
                        <div class="form-group">
                            <label for="end_date">Enddatum</label>
                            <input type="date" id="end_date" name="end_date" value="<?php echo htmlspecialchars($project['end_date'] ?? ''); ?>">
                        </div>
                    </div>
                    <div class="form-group">
                        <label for="site_color">Kalenderfarbe (Einsatzplan)</label>
                        <input type="color" id="site_color" name="site_color" value="<?php echo htmlspecialchars($project['site_color'] ?? '#0d6efd'); ?>">
                        <small class="hint">Anzeige im Kalender „Einsatzplanung“</small>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="budget">Budget (€)</label>
                            <input type="number" id="budget" name="budget" value="<?php echo htmlspecialchars($project['budget'] ?? '0'); ?>" step="0.01">
                        </div>
                        
                        <div class="form-group">
                            <label for="hourly_rate">Stundensatz (€)</label>
                            <input type="number" id="hourly_rate" name="hourly_rate" value="<?php echo htmlspecialchars($project['hourly_rate'] ?? '0'); ?>" step="0.01">
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label for="planned_hours">Geplante Stunden</label>
                        <input type="number" id="planned_hours" name="planned_hours" value="<?php echo htmlspecialchars($project['planned_hours'] ?? '0'); ?>" step="0.01">
                    </div>
                </div>
                
                <div class="form-section">
                    <h3>Verantwortlich</h3>
                    
                    <div class="form-group">
                        <label>Mitarbeiter</label>
                        <?php foreach ($users as $u): ?>
                            <label style="display:block;margin:.2rem 0">
                                <input type="checkbox" name="staff_ids[]" value="<?php echo (int) $u['id']; ?>" <?php echo in_array((int) $u['id'], $selectedStaff, true) ? 'checked' : ''; ?>>
                                <?php echo htmlspecialchars($u['last_name'] . ', ' . $u['first_name']); ?>
                            </label>
                        <?php endforeach; ?>
                        <p class="hint">Mindestens ein Mitarbeiter. Mehrere sind möglich, ein einzelner Projektleiter ist keine Pflicht.</p>
                    </div>
                </div>
            </div>
            
            <div class="form-actions">
                <button type="submit" class="btn btn-primary">Speichern</button>
                <a href="<?php echo nav_return_href('index.php'); ?>" class="btn btn-secondary">Abbrechen</a>
            </div>
        </form>
    </main>
    
    <?php if ($hasReferenceFields): ?>
    <script src="../website/assets/media-picker.js"></script>
    <script>
    (function () {
      const MEDIA_API = '../website/media_api.php';
      const hidden = document.getElementById('project-reference-images-json');
      const list = document.getElementById('project-reference-images-list');
      if (!hidden || !list) return;

      function adminPreviewUrl(url) {
        url = String(url || '').trim();
        if (!url) return '';
        if (/^https?:\/\//i.test(url)) return url;
        if (url.indexOf('../uploads/') === 0) return '../../uploads/' + url.slice('../uploads/'.length);
        if (url.indexOf('uploads/') === 0) return '../../' + url;
        return url;
      }

      function readImages() {
        try {
          const arr = JSON.parse(hidden.value || '[]');
          return Array.isArray(arr) ? arr.map(String) : [];
        } catch (e) {
          return [];
        }
      }

      function writeImages(urls) {
        hidden.value = JSON.stringify(urls);
        renderImages(urls);
      }

      function renderImages(urls) {
        list.innerHTML = '';
        urls.forEach(function (url, idx) {
          const row = document.createElement('div');
          row.className = 'hero-slider-item';
          row.dataset.index = String(idx);
          const preview = adminPreviewUrl(url);
          row.innerHTML =
            (preview
              ? '<img src="' + preview.replace(/"/g, '&quot;') + '" alt="" class="hero-slider-item__thumb">'
              : '<div class="hero-slider-item__thumb"></div>') +
            '<span class="hero-slider-item__url"></span>' +
            '<div class="hero-slider-item__actions">' +
            '<button type="button" class="btn btn-sm btn-secondary hero-slider-up" title="Nach oben">↑</button>' +
            '<button type="button" class="btn btn-sm btn-secondary hero-slider-down" title="Nach unten">↓</button>' +
            '<button type="button" class="btn btn-sm btn-secondary hero-slider-remove" title="Entfernen">✕</button>' +
            '</div>';
          row.querySelector('.hero-slider-item__url').textContent = url;
          list.appendChild(row);
        });
      }

      list.addEventListener('click', function (e) {
        const btn = e.target.closest('button');
        if (!btn) return;
        const row = btn.closest('.hero-slider-item');
        if (!row) return;
        const idx = parseInt(row.dataset.index, 10);
        const urls = readImages();
        if (btn.classList.contains('hero-slider-remove')) {
          urls.splice(idx, 1);
          writeImages(urls);
        } else if (btn.classList.contains('hero-slider-up') && idx > 0) {
          const tmp = urls[idx - 1];
          urls[idx - 1] = urls[idx];
          urls[idx] = tmp;
          writeImages(urls);
        } else if (btn.classList.contains('hero-slider-down') && idx < urls.length - 1) {
          const tmp = urls[idx + 1];
          urls[idx + 1] = urls[idx];
          urls[idx] = tmp;
          writeImages(urls);
        }
      });

      document.getElementById('project-reference-images-add')?.addEventListener('click', function () {
        if (typeof WebsiteMediaPicker === 'undefined') {
          alert('Medien-Picker nicht geladen.');
          return;
        }
        WebsiteMediaPicker.open({
          apiBase: MEDIA_API,
          title: 'Referenzfotos wählen',
          mode: 'multi',
          onSelectMany: function (items) {
            const urls = readImages();
            items.forEach(function (it) {
              const u = (it.public_url || '').trim();
              if (u && urls.indexOf(u) === -1) urls.push(u);
            });
            writeImages(urls);
          },
        });
      });

      renderImages(readImages());
    })();
    </script>
    <?php endif; ?>
    <script>
    (function () {
        const catalog = <?php echo json_encode($customerSuggest, JSON_UNESCAPED_UNICODE); ?>;
        const byId = {};
        catalog.forEach(function (row) { byId[row.id] = row; });
        const nameEl = document.getElementById('name');
        const addrEl = document.getElementById('project_address');
        const hidden = document.getElementById('customer_id');
        const fields = {
            site_street: document.getElementById('site_street'),
            site_house_no: document.getElementById('site_house_no'),
            site_staircase: document.getElementById('site_staircase'),
            site_floor: document.getElementById('site_floor'),
            site_unit: document.getElementById('site_unit'),
            site_zip: document.getElementById('site_zip'),
            site_city: document.getElementById('site_city')
        };
        const touched = {};
        function mark(el) { if (el) el.addEventListener('input', function () { touched[el.id] = true; }); }
        mark(nameEl); mark(addrEl);
        Object.keys(fields).forEach(function (key) { mark(fields[key]); });
        [nameEl, addrEl].concat(Object.keys(fields).map(function (key) { return fields[key]; })).forEach(function (el) {
            if (el && String(el.value || '').trim() !== '') touched[el.id] = true;
        });
        function setField(el, value) {
            if (!el || touched[el.id]) return;
            el.value = value || '';
        }
        function refreshVisibility() {
            const checked = Array.from(document.querySelectorAll('input[name="customer_ids[]"]:checked'));
            const privat = checked.some(function (el) { return el.getAttribute('data-level') === 'privatperson'; });
            const roots = checked.filter(function (el) { return el.getAttribute('data-level') === 'genossenschaft'; }).map(function (el) { return el.value; });
            const wegs = checked.filter(function (el) { return el.getAttribute('data-level') === 'weg'; }).map(function (el) { return el.value; });
            document.querySelectorAll('#customer-checks label').forEach(function (label) {
                const level = label.getAttribute('data-level') || '';
                const parent = label.getAttribute('data-parent') || '';
                const box = label.querySelector('input');
                let show = level === '' || level === 'genossenschaft' || level === 'privatperson';
                if (level === 'weg') show = roots.indexOf(parent) !== -1 || (box && box.checked);
                if (level === 'top') show = !privat && (wegs.indexOf(parent) !== -1 || (box && box.checked));
                if (privat && (level === 'weg' || level === 'top')) {
                    show = box && box.checked;
                    if (box && !box.checked) box.checked = false;
                }
                label.style.display = show ? '' : 'none';
            });
        }
        function suggest() {
            refreshVisibility();
            const ids = Array.from(document.querySelectorAll('input[name="customer_ids[]"]:checked')).map(function (el) { return parseInt(el.value, 10); });
            const main = ids.map(function (id) { return byId[id]; }).find(function (row) { return row && (row.level === 'genossenschaft' || row.level === 'privatperson' || row.level === ''); });
            if (hidden) hidden.value = (main && main.id) || ids[0] || '';
            const tops = ids.map(function (id) { return byId[id]; }).filter(function (row) { return row && row.level === 'top'; });
            let pack = null;
            if (tops.length === 1) {
                const top = tops[0];
                const parent = byId[top.parent_id] || top;
                const unit = top.top_label || '';
                const place = unit ? ('Top ' + unit) : (parent.house_number || top.house_number || '');
                pack = {
                    street: parent.street || top.street,
                    house: parent.house_number || top.house_number,
                    staircase: top.staircase || '',
                    floor: top.floor || '',
                    unit: unit,
                    zip: parent.zip_code || top.zip_code,
                    city: parent.city || top.city,
                    place: place
                };
            } else if (tops.length > 1) {
                const parent = byId[tops[0].parent_id] || tops[0];
                const labels = tops.map(function (top) { return top.top_label || top.company_name; }).filter(Boolean);
                pack = { street: parent.street, house: parent.house_number, staircase: '', floor: '', unit: '', zip: parent.zip_code, city: parent.city, place: 'Top ' + labels.join(', ') };
            } else if (ids[0] && byId[ids[0]]) {
                const row = byId[ids[0]];
                const unit = row.top_label || '';
                pack = { street: row.street, house: row.house_number, staircase: row.staircase || '', floor: row.floor || '', unit: unit, zip: row.zip_code, city: row.city, place: unit ? ('Top ' + unit) : (row.house_number || '') };
                if (row.level === 'privatperson') {
                    pack.person = row.company_name || row.person;
                }
            }
            if (!pack) return;
            let name = [pack.street, pack.house].filter(Boolean).join(' ');
            if (pack.place) name = name ? (name + ', ' + pack.place) : pack.place;
            const cityLine = [pack.zip, pack.city].filter(Boolean).join(' ');
            if (cityLine) name = name ? (name + ', ' + cityLine) : cityLine;
            if (pack.person) name = pack.person + (name ? ', ' + name : '');
            let address = [pack.street, pack.house].filter(Boolean).join(' ');
            if (pack.staircase) address += (address ? ', ' : '') + 'Stiege ' + pack.staircase;
            if (pack.floor) address += (address ? ', ' : '') + 'Stock ' + pack.floor;
            if (pack.unit) address += (address ? ', ' : '') + 'Top ' + pack.unit;
            if (cityLine) address += (address ? '\n' : '') + cityLine;
            setField(nameEl, name.trim());
            setField(addrEl, address.trim());
            setField(fields.site_street, pack.street);
            setField(fields.site_house_no, pack.house);
            setField(fields.site_staircase, pack.staircase);
            setField(fields.site_floor, pack.floor);
            setField(fields.site_unit, pack.unit);
            setField(fields.site_zip, pack.zip);
            setField(fields.site_city, pack.city);
        }
        document.querySelectorAll('input[name="customer_ids[]"]').forEach(function (el) {
            el.addEventListener('change', suggest);
        });
        refreshVisibility();
    })();
    </script>
    <?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>