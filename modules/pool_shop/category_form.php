<?php

require_once __DIR__ . '/../website/cms_auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/pool_shop.class.php';

initDatabase();
cms_require_access();

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$row = $id ? PoolShop::getCategoryById($id) : null;
if ($id && !$row) {
    header('Location: index.php?error=Nicht+gefunden');
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $newId = PoolShop::saveCategory($_POST, $id ?: null);
        header('Location: items.php?category_id=' . $newId . '&success=Gespeichert');
        exit;
    } catch (Throwable $e) {
        $error = $e->getMessage();
        $row = array_merge($row ?: [], $_POST);
    }
}

$d = $row ?: [
    'title' => '', 'slug' => '', 'teaser' => '', 'description' => '', 'sort_order' => 0, 'is_active' => 1,
    'min_length_m' => 2, 'max_length_m' => 25, 'min_width_m' => 2, 'max_width_m' => 15,
    'min_depth_m' => 1, 'max_depth_m' => 2.5, 'default_length_m' => 8, 'default_width_m' => 4, 'default_depth_m' => 1.35,
    'depth_reference_m' => 1.2, 'depth_surcharge_per_m_per_m2' => 200,
];
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <title>Bereich - Pool-Konfigurator</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
</head>
<body>
<?php include __DIR__ . '/../../templates/header.php'; ?>
<?php include __DIR__ . '/../../templates/navigation.php'; ?>

<main class="main-content">
    <div class="page-header">
        <h1><?php echo $id ? 'Bereich bearbeiten' : 'Neuer Bereich'; ?></h1>
        <a href="index.php" class="btn btn-secondary">← Übersicht</a>
    </div>
    <?php if ($error): ?><div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>

    <form method="post" style="padding:1.25rem;border:1px solid #ddd;border-radius:8px;background:#fff;">
        <div class="form-row">
            <div class="form-group">
                <label>Titel *</label>
                <input name="title" class="form-control" required value="<?php echo htmlspecialchars((string)$d['title']); ?>">
            </div>
            <div class="form-group">
                <label>Slug * (URL, z. B. komplettset-gewebe)</label>
                <input name="slug" class="form-control" required value="<?php echo htmlspecialchars((string)$d['slug']); ?>">
            </div>
        </div>
        <div class="form-group">
            <label>Teaser (Kachel-Zeile)</label>
            <input name="teaser" class="form-control" value="<?php echo htmlspecialchars((string)($d['teaser'] ?? '')); ?>">
        </div>
        <div class="form-group">
            <label>Beschreibung (HTML möglich)</label>
            <textarea name="description" class="form-control" rows="5"><?php echo htmlspecialchars((string)($d['description'] ?? '')); ?></textarea>
        </div>
        <?php if (db()->columnExists('pool_shop_categories', 'translations_json')): ?>
        <div class="form-group">
            <label>Übersetzungen (JSON)</label>
            <textarea name="translations_json" class="form-control" rows="6" placeholder='{"en":{"title":"…","teaser":"…","description":"…"}}'><?php echo htmlspecialchars((string)($d['translations_json'] ?? '')); ?></textarea>
            <p class="hint"><a href="i18n.php">Globale UI-Texte</a> separat bearbeiten.</p>
        </div>
        <?php endif; ?>
        <div class="form-row">
            <div class="form-group">
                <label>Sortierung</label>
                <input type="number" name="sort_order" class="form-control" value="<?php echo (int)($d['sort_order'] ?? 0); ?>">
            </div>
            <div class="form-group" style="align-self:flex-end;">
                <label><input type="checkbox" name="is_active" value="1" <?php echo !empty($d['is_active']) ? 'checked' : ''; ?>> Aktiv</label>
            </div>
        </div>
        <h3>Maße (Grenzen &amp; Standard)</h3>
        <div class="form-row">
            <div class="form-group"><label>Länge min / max</label>
                <div style="display:flex;gap:8px;">
                    <input name="min_length_m" class="form-control" type="number" step="0.01" value="<?php echo htmlspecialchars((string)$d['min_length_m']); ?>">
                    <input name="max_length_m" class="form-control" type="number" step="0.01" value="<?php echo htmlspecialchars((string)$d['max_length_m']); ?>">
                </div>
            </div>
            <div class="form-group"><label>Breite min / max</label>
                <div style="display:flex;gap:8px;">
                    <input name="min_width_m" class="form-control" type="number" step="0.01" value="<?php echo htmlspecialchars((string)$d['min_width_m']); ?>">
                    <input name="max_width_m" class="form-control" type="number" step="0.01" value="<?php echo htmlspecialchars((string)$d['max_width_m']); ?>">
                </div>
            </div>
        </div>
        <div class="form-row">
            <div class="form-group"><label>Tiefe min / max</label>
                <div style="display:flex;gap:8px;">
                    <input name="min_depth_m" class="form-control" type="number" step="0.01" value="<?php echo htmlspecialchars((string)$d['min_depth_m']); ?>">
                    <input name="max_depth_m" class="form-control" type="number" step="0.01" value="<?php echo htmlspecialchars((string)$d['max_depth_m']); ?>">
                </div>
            </div>
            <div class="form-group"><label>Standard L / B / T</label>
                <div style="display:flex;gap:8px;">
                    <input name="default_length_m" class="form-control" type="number" step="0.01" value="<?php echo htmlspecialchars((string)$d['default_length_m']); ?>">
                    <input name="default_width_m" class="form-control" type="number" step="0.01" value="<?php echo htmlspecialchars((string)$d['default_width_m']); ?>">
                    <input name="default_depth_m" class="form-control" type="number" step="0.01" value="<?php echo htmlspecialchars((string)$d['default_depth_m']); ?>">
                </div>
            </div>
        </div>
        <h3>Tiefenzuschlag (nur Pool-Variante)</h3>
        <p class="hint">Über der Referenztiefe: (Tiefe − Referenz) × Satz × verrechnete Wasserfläche (max(Istfläche, Mindestfläche der Position)).</p>
        <div class="form-row">
            <div class="form-group">
                <label>Referenztiefe (m)</label>
                <input name="depth_reference_m" class="form-control" type="number" step="0.01" value="<?php echo htmlspecialchars((string)$d['depth_reference_m']); ?>">
            </div>
            <div class="form-group">
                <label>Zuschlag € pro m Tiefe über Referenz und pro m² Fläche</label>
                <input name="depth_surcharge_per_m_per_m2" class="form-control" type="number" step="0.01" value="<?php echo htmlspecialchars((string)$d['depth_surcharge_per_m_per_m2']); ?>">
            </div>
        </div>
        <button type="submit" class="btn btn-primary">Speichern</button>
    </form>
</main>
<?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
