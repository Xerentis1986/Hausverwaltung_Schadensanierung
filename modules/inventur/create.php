<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/inventur_bootstrap.php';
inventur_bootstrap();

if (!InventurService::canManage()) {
    header('Location: index.php?error=' . urlencode('Keine Berechtigung zum Anlegen einer Inventur.'));
    exit;
}

require_once __DIR__ . '/../articles/article.class.php';
$categories = Article::getCategories();
$locations = InventurService::distinctStorageLocations();
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $result = InventurService::createSession([
        'name' => $_POST['name'] ?? '',
        'type' => $_POST['type'] ?? 'full',
        'stock_date' => $_POST['stock_date'] ?? date('Y-m-d'),
        'filter_storage_location' => $_POST['filter_storage_location'] ?? '',
        'filter_category_id' => $_POST['filter_category_id'] ?? 0,
        'filter_search' => $_POST['filter_search'] ?? '',
        'notes' => $_POST['notes'] ?? '',
        'include_inactive' => !empty($_POST['include_inactive']),
    ], inventur_user_id());

    if (!empty($result['success']) && !empty($result['id'])) {
        header('Location: view.php?id=' . (int) $result['id'] . '&success=' . urlencode((string) $result['message']));
        exit;
    }
    $error = (string) ($result['message'] ?? 'Fehler beim Anlegen.');
}

$pageTitle = 'Neue Inventur';
$activeNav = 'create';
include __DIR__ . '/includes/inventur_layout_top.php';
?>

<?php if ($error !== ''): ?>
<div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
<?php endif; ?>

<form method="post" class="inventur-card inventur-form">
    <div class="form-row">
        <div class="form-group">
            <label for="name">Bezeichnung *</label>
            <input type="text" id="name" name="name" required maxlength="200"
                   value="<?php echo htmlspecialchars((string) ($_POST['name'] ?? ('Inventur ' . date('d.m.Y')))); ?>"
                   placeholder="z. B. Jahresinventur 2026">
        </div>
        <div class="form-group">
            <label for="stock_date">Stichtag *</label>
            <input type="date" id="stock_date" name="stock_date" required
                   value="<?php echo htmlspecialchars((string) ($_POST['stock_date'] ?? date('Y-m-d'))); ?>">
        </div>
    </div>

    <div class="form-group">
        <label>Inventurtyp *</label>
        <div class="inventur-type-toggle">
            <label class="inventur-radio">
                <input type="radio" name="type" value="full" <?php echo (($_POST['type'] ?? 'full') === 'full') ? 'checked' : ''; ?> data-inventur-type>
                <span><strong>Vollinventur</strong><small>Alle lagergeführten Artikel</small></span>
            </label>
            <label class="inventur-radio">
                <input type="radio" name="type" value="partial" <?php echo (($_POST['type'] ?? '') === 'partial') ? 'checked' : ''; ?> data-inventur-type>
                <span><strong>Teilinventur</strong><small>Nach Lagerort, Warengruppe oder Suche</small></span>
            </label>
        </div>
    </div>

    <fieldset class="inventur-partial-filters" id="inventur-partial-filters">
        <legend>Filter für Teilinventur</legend>
        <div class="form-row">
            <div class="form-group">
                <label for="filter_storage_location">Lagerort</label>
                <select id="filter_storage_location" name="filter_storage_location">
                    <option value="">– alle / keiner –</option>
                    <?php foreach ($locations as $loc): ?>
                    <option value="<?php echo htmlspecialchars($loc); ?>"
                        <?php echo (($_POST['filter_storage_location'] ?? '') === $loc) ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($loc); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label for="filter_category_id">Artikelkategorie / Warengruppe</label>
                <select id="filter_category_id" name="filter_category_id">
                    <option value="0">– alle –</option>
                    <?php foreach ($categories as $cat): ?>
                    <option value="<?php echo (int) $cat['id']; ?>"
                        <?php echo ((int) ($_POST['filter_category_id'] ?? 0) === (int) $cat['id']) ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars((string) $cat['name']); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <div class="form-group">
            <label for="filter_search">Suche (Art.-Nr., Name, Barcode…)</label>
            <input type="text" id="filter_search" name="filter_search"
                   value="<?php echo htmlspecialchars((string) ($_POST['filter_search'] ?? '')); ?>">
        </div>
    </fieldset>

    <div class="form-group">
        <label for="notes">Notizen</label>
        <textarea id="notes" name="notes" rows="3"><?php echo htmlspecialchars((string) ($_POST['notes'] ?? '')); ?></textarea>
    </div>

    <label class="inventur-check">
        <input type="checkbox" name="include_inactive" value="1" <?php echo !empty($_POST['include_inactive']) ? 'checked' : ''; ?>>
        Inaktive Artikel einbeziehen
    </label>

    <div class="inventur-form-actions">
        <a href="index.php" class="btn btn-secondary">Abbrechen</a>
        <button type="submit" class="btn btn-primary inventur-btn-primary">Inventurliste erzeugen</button>
    </div>
</form>

<?php include __DIR__ . '/includes/inventur_layout_bottom.php'; ?>
