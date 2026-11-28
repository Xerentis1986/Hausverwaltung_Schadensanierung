<?php
/**
 * Projekt Formular
 * CRM & ERP System
 */

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/project.class.php';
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
$hasReferenceFields = db()->columnExists('projects', 'reference_images_json');
$referenceImages = Project::referenceImages($project ?? []);
$referenceImagesJson = json_encode($referenceImages, JSON_UNESCAPED_UNICODE);

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = $_POST;
    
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

        if ($isEdit) {
            $db->update('projects', $data, 'id = ?', [$projectId]);
            nav_redirect_after_save('view.php', (int)$projectId, 'index.php', 'Projekt aktualisiert', true);
        } else {
            $data['project_number'] = Project::generateProjectNumber();
            if (!$db->columnExists('projects', 'site_color')) {
                unset($data['site_color']);
            }
            $newId = (int)$db->insert('projects', $data);
            nav_redirect_after_save('view.php', $newId > 0 ? $newId : null, 'index.php', 'Projekt erstellt', false);
        }
    } catch (Exception $e) {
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
                    
                    <div class="form-group">
                        <label for="name">Projektname *</label>
                        <input type="text" id="name" name="name" value="<?php echo htmlspecialchars($project['name'] ?? ''); ?>" required>
                    </div>
                    
                    <div class="form-group">
                        <label for="customer_id">Kunde *</label>
                        <select id="customer_id" name="customer_id" required>
                            <option value="">- Kunde auswählen -</option>
                            <?php foreach ($customers as $c): ?>
                                <option value="<?php echo $c['id']; ?>" <?php echo ($project['customer_id'] ?? '') == $c['id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($c['company_name'] ?? trim($c['first_name'] . ' ' . $c['last_name'])); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label for="description">Beschreibung</label>
                        <textarea id="description" name="description" rows="3"><?php echo htmlspecialchars($project['description'] ?? ''); ?></textarea>
                    </div>

                    <div class="form-group">
                        <label for="project_address">Projektadresse</label>
                        <textarea id="project_address" name="project_address" rows="3" placeholder="Straße, PLZ Ort, ggf. Zusatz"><?php echo htmlspecialchars($project['project_address'] ?? ''); ?></textarea>
                        <small class="hint">Diese Adresse wird auf allen Belegen zum Projekt angedruckt.</small>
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
                        <label for="manager_id">Projektleiter</label>
                        <select id="manager_id" name="manager_id">
                            <option value="">-</option>
                            <?php foreach ($users as $u): ?>
                                <option value="<?php echo $u['id']; ?>" <?php echo ($project['manager_id'] ?? '') == $u['id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($u['last_name'] . ', ' . $u['first_name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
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
    <?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>