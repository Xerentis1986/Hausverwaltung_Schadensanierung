<?php
/**
 * Projekt Formular
 * CRM & ERP System
 */

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/project.class.php';
require_once __DIR__ . '/../customers/customer.class.php';

initDatabase();
Auth::requireLogin();

$projectId = $_GET['id'] ?? null;
$project = null;
$isEdit = false;

if ($projectId) {
    $project = Project::getById($projectId);
    $isEdit = true;
}

$customers = Customer::getAll([], 1000, 0);
$users = Auth::getFilterUsers();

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

        if ($isEdit) {
            $db->update('projects', $data, 'id = ?', [$projectId]);
            header('Location: index.php?success=Projekt aktualisiert');
        } else {
            $data['project_number'] = Project::generateProjectNumber();
            if (!$db->columnExists('projects', 'site_color')) {
                unset($data['site_color']);
            }
            $db->insert('projects', $data);
            header('Location: index.php?success=Projekt erstellt');
        }
        exit;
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
</head>
<body>
    <?php include __DIR__ . '/../../templates/header.php'; ?>
    <?php include __DIR__ . '/../../templates/navigation.php'; ?>
    
    <main class="main-content">
        <div class="page-header">
            <h1><?php echo $isEdit ? 'Projekt bearbeiten' : 'Neues Projekt'; ?></h1>
            <a href="index.php" class="btn btn-secondary">← Zurück</a>
        </div>
        
        <?php if ($error): ?>
            <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>
        
        <form method="POST" class="form-container">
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
                <a href="index.php" class="btn btn-secondary">Abbrechen</a>
            </div>
        </form>
    </main>
    
    <?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>