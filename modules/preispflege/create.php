<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/preispflege_bootstrap.php';
preispflege_bootstrap();

if (!PreispflegeService::canCreate()) {
    header('Location: index.php?error=' . urlencode('Keine Berechtigung.'));
    exit;
}

require_once __DIR__ . '/../articles/article.class.php';
$categories = Article::getCategoriesFlatTree();
$discountGroups = PreispflegeService::distinctDiscountGroups();
$hauptwarengruppen = PreispflegeService::distinctHauptwarengruppen();
$suppliers = db()->fetchAll('SELECT id, company_name FROM suppliers ORDER BY company_name ASC LIMIT 1000');
$error = '';
$post = $_POST;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_run'])) {
    $result = PreispflegeService::createRun($_POST, preispflege_user_id());
    if (!empty($result['success']) && !empty($result['id'])) {
        header('Location: view.php?id=' . (int) $result['id'] . '&success=' . urlencode((string) $result['message']));
        exit;
    }
    $error = (string) ($result['message'] ?? 'Fehler beim Speichern.');
}

$pageTitle = 'Neue dauerhafte Anpassung';
$activeNav = 'create';
$activeTab = 'permanent';
include __DIR__ . '/includes/preispflege_layout_top.php';

$val = static function (string $key, $default = '') use ($post) {
    return htmlspecialchars((string) ($post[$key] ?? $default), ENT_QUOTES, 'UTF-8');
};
?>

<?php if ($error !== ''): ?>
<div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
<?php endif; ?>

<?php if (PreispflegeService::isTrialLimited()): ?>
<div class="alert alert-warning">
    Testversion: Anpassungen sind auf die ersten <?php echo (int) PreispflegeService::TRIAL_ARTICLE_LIMIT; ?> Artikel
    (niedrigste IDs im gesamten Artikelstamm) begrenzt. Treffer außerhalb dieses Bereichs erscheinen in der Vorschau als gesperrt.
</div>
<?php endif; ?>

<div class="preispflege-intro preispflege-card">
    <p>Dauerhafte Anpassung von EK und/oder VK. Nach Übernahme bleiben die neuen Preise im Artikelstamm – ohne automatisches Zurücksetzen.
        Für zeitlich begrenzte Aktionen nutzen Sie den Tab <a href="promotions.php">Preisaktionen</a>.</p>
</div>

<form method="post" id="preispflege-form" class="preispflege-card preispflege-form" data-pp-mode="permanent">
    <div class="form-row">
        <div class="form-group">
            <label for="name">Bezeichnung *</label>
            <input type="text" id="name" name="name" required maxlength="200"
                   value="<?php echo $val('name', 'Preispflege ' . date('d.m.Y')); ?>"
                   placeholder="z. B. Frühjahrsaufschlag HWG 10">
        </div>
        <div class="form-group">
            <label for="notes">Notiz</label>
            <input type="text" id="notes" name="notes" maxlength="500" value="<?php echo $val('notes'); ?>"
                   placeholder="optional">
        </div>
    </div>

    <fieldset>
        <legend>Aktion</legend>
        <div class="form-row">
            <div class="form-group">
                <label for="action_type">Typ *</label>
                <select id="action_type" name="action_type" required data-pp-action-type>
                    <?php foreach (PreispflegeService::ACTION_TYPES as $key => $label): ?>
                    <option value="<?php echo htmlspecialchars($key); ?>"
                        <?php echo (($post['action_type'] ?? 'percent_vk') === $key) ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($label); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group" id="pp-direction-wrap">
                <label for="action_direction">Richtung</label>
                <select id="action_direction" name="action_direction">
                    <option value="up" <?php echo (($post['action_direction'] ?? 'up') === 'up') ? 'selected' : ''; ?>>Aufschlag (+)</option>
                    <option value="down" <?php echo (($post['action_direction'] ?? '') === 'down') ? 'selected' : ''; ?>>Abschlag (−)</option>
                </select>
            </div>
            <div class="form-group">
                <label for="action_value">Wert *</label>
                <input type="text" id="action_value" name="action_value" required inputmode="decimal"
                       value="<?php echo $val('action_value', '10'); ?>"
                       placeholder="z. B. 10">
                <small class="hint" id="pp-value-hint">Prozent oder Betrag je nach Typ</small>
            </div>
        </div>
    </fieldset>

    <fieldset>
        <legend>Zielauswahl / Filter</legend>
        <div class="form-row">
            <div class="form-group">
                <label for="filter_category_id">Artikelkategorie</label>
                <select id="filter_category_id" name="filter_category_id">
                    <option value="0">– alle –</option>
                    <?php foreach ($categories as $cat):
                        $depth = (int) ($cat['_depth'] ?? 0);
                        $pad = str_repeat('— ', max(0, $depth));
                        ?>
                    <option value="<?php echo (int) $cat['id']; ?>"
                        <?php echo ((int) ($post['filter_category_id'] ?? 0) === (int) $cat['id']) ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($pad . (string) $cat['name']); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label for="filter_discount_group">Rabattgruppe</label>
                <select id="filter_discount_group" name="filter_discount_group">
                    <option value="">– alle –</option>
                    <?php foreach ($discountGroups as $dg): ?>
                    <option value="<?php echo htmlspecialchars($dg); ?>"
                        <?php echo (($post['filter_discount_group'] ?? '') === $dg) ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($dg); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label for="filter_hauptwarengruppe">Hauptwarengruppe</label>
                <select id="filter_hauptwarengruppe" name="filter_hauptwarengruppe">
                    <option value="">– alle –</option>
                    <?php foreach ($hauptwarengruppen as $hw): ?>
                    <option value="<?php echo htmlspecialchars($hw); ?>"
                        <?php echo (($post['filter_hauptwarengruppe'] ?? '') === $hw) ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($hw); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <div class="form-row">
            <div class="form-group">
                <label for="filter_supplier_id">Lieferant</label>
                <select id="filter_supplier_id" name="filter_supplier_id">
                    <option value="0">– alle –</option>
                    <?php foreach ($suppliers as $sup): ?>
                    <option value="<?php echo (int) $sup['id']; ?>"
                        <?php echo ((int) ($post['filter_supplier_id'] ?? 0) === (int) $sup['id']) ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars((string) $sup['company_name']); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label for="filter_article_id">Einzelner Artikel (ID)</label>
                <input type="number" id="filter_article_id" name="filter_article_id" min="0" step="1"
                       value="<?php echo $val('filter_article_id', '0'); ?>"
                       placeholder="0 = alle">
            </div>
            <div class="form-group">
                <label for="filter_is_active">Status</label>
                <select id="filter_is_active" name="filter_is_active">
                    <?php $fa = (string) ($post['filter_is_active'] ?? '1'); ?>
                    <option value="1" <?php echo $fa === '1' ? 'selected' : ''; ?>>Nur aktive</option>
                    <option value="0" <?php echo $fa === '0' ? 'selected' : ''; ?>>Nur inaktive</option>
                    <option value="all" <?php echo $fa === 'all' ? 'selected' : ''; ?>>Alle</option>
                </select>
            </div>
        </div>
        <div class="form-group">
            <label for="filter_search">Suche (Artikelnummer / Name / Barcode / Rabattgruppe)</label>
            <input type="search" id="filter_search" name="filter_search" value="<?php echo $val('filter_search'); ?>"
                   placeholder="optional">
        </div>
    </fieldset>

    <div class="preispflege-form-actions">
        <button type="button" class="btn btn-secondary" id="pp-preview-btn">Vorschau berechnen</button>
        <button type="submit" name="save_run" value="1" class="btn btn-primary preispflege-btn-primary" id="pp-save-btn">
            Vorschau speichern
        </button>
        <a href="index.php" class="btn btn-secondary">Abbrechen</a>
    </div>
</form>

<div class="preispflege-card" id="pp-preview-panel" hidden>
    <div class="preispflege-preview-head">
        <h2>Vorschau (Dry-Run)</h2>
        <div id="pp-preview-summary" class="preispflege-summary"></div>
    </div>
    <div class="preispflege-table-wrap">
        <table class="data-table preispflege-table" id="pp-preview-table">
            <thead>
                <tr>
                    <th>Art.-Nr.</th>
                    <th>Name</th>
                    <th>EK alt</th>
                    <th>EK neu</th>
                    <th>VK alt</th>
                    <th>VK neu</th>
                    <th>Hinweis</th>
                </tr>
            </thead>
            <tbody></tbody>
        </table>
    </div>
</div>

<?php include __DIR__ . '/includes/preispflege_layout_bottom.php'; ?>
