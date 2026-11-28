<?php
/**
 * Artikelkategorien verwalten
 * CRM & ERP System
 */

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/article.class.php';

try {
    initDatabase();
} catch (Exception $e) {
    die('<h2>Datenbank-Fehler</h2><p>' . htmlspecialchars($e->getMessage()) . '</p>');
}

$hasCatDatanormCol = db()->columnExists('article_categories', 'datanorm_code');
$hasCatMarkupCol = db()->columnExists('article_categories', 'vk_markup_percent');

Auth::requireLogin();

$toastMessages = [
    'cat_created' => 'Kategorie wurde angelegt.',
    'cat_updated' => 'Kategorie wurde gespeichert.',
    'cat_deleted' => 'Kategorie wurde gelöscht.',
];

$message = '';
$error = '';
$editCategory = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['create'])) {
        $name = trim((string)($_POST['name'] ?? ''));
        if ($name === '') {
            $error = 'Bitte einen Kategorienamen eingeben.';
        } else {
            $result = Article::createCategory([
                'name' => $name,
                'description' => trim((string)($_POST['description'] ?? '')) ?: null,
                'parent_id' => $_POST['parent_id'] ?? null,
                'datanorm_code' => trim((string)($_POST['datanorm_code'] ?? '')),
                'vk_markup_percent' => $_POST['vk_markup_percent'] ?? null,
            ]);
            if ($result['success']) {
                header('Location: categories.php?toast=cat_created');
                exit;
            }
            $error = $result['message'] ?? 'Kategorie konnte nicht angelegt werden.';
        }
    } elseif (isset($_POST['update'])) {
        $id = (int)($_POST['id'] ?? 0);
        $result = Article::updateCategory($id, [
            'name' => $_POST['name'] ?? '',
            'description' => $_POST['description'] ?? '',
            'parent_id' => $_POST['parent_id'] ?? null,
            'datanorm_code' => $_POST['datanorm_code'] ?? '',
            'vk_markup_percent' => $_POST['vk_markup_percent'] ?? null,
        ]);
        if ($result['success']) {
            header('Location: categories.php?toast=cat_updated');
            exit;
        }
        $error = $result['message'] ?? 'Speichern fehlgeschlagen.';
        $editCategory = Article::getCategoryById($id);
        if ($editCategory) {
            $editCategory['name'] = trim((string)($_POST['name'] ?? ''));
            $editCategory['description'] = trim((string)($_POST['description'] ?? ''));
            if ($hasCatDatanormCol) {
                $editCategory['datanorm_code'] = trim((string)($_POST['datanorm_code'] ?? ''));
            }
        }
    } elseif (isset($_POST['delete_id'])) {
        $id = (int)$_POST['delete_id'];
        if ($id > 0) {
            $result = Article::deleteCategory($id);
            if ($result['success']) {
                header('Location: categories.php?toast=cat_deleted');
                exit;
            }
            $error = $result['message'] ?? 'Löschen fehlgeschlagen.';
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    if (isset($_GET['toast']) && isset($toastMessages[$_GET['toast']])) {
        $message = $toastMessages[$_GET['toast']];
    }
    $eid = (int)($_GET['edit'] ?? 0);
    if ($eid > 0 && $editCategory === null) {
        $editCategory = Article::getCategoryById($eid);
        if (!$editCategory) {
            $error = 'Kategorie nicht gefunden.';
        }
    }
}

$categories = Article::getCategoriesFlatTree();
$hasParentCol = db()->columnExists('article_categories', 'parent_id');

// Nutzung je Kategorie zählen
$usage = [];
foreach ($categories as $c) {
    $r = db()->fetchOne('SELECT COUNT(*) AS n FROM articles WHERE category_id = ?', [$c['id']]);
    $usage[$c['id']] = (int)($r['n'] ?? 0);
}

$isEdit = $editCategory !== null;
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Artikelkategorien - CRM & ERP System</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
</head>
<body>
    <?php include __DIR__ . '/../../templates/header.php'; ?>
    <?php include __DIR__ . '/../../templates/navigation.php'; ?>

    <main class="main-content">
        <div class="page-header">
            <h1>Artikelkategorien</h1>
            <div class="page-actions">
                <a href="index.php" class="btn btn-secondary">← Zur Artikelübersicht</a>
            </div>
        </div>

        <?php if ($message): ?>
            <div class="alert alert-success"><?php echo htmlspecialchars($message); ?></div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>

        <?php if ($isEdit): ?>
        <div class="form-section" style="max-width: 560px; margin-bottom: 30px;">
            <h3>Kategorie bearbeiten</h3>
            <form method="post" action="">
                <input type="hidden" name="update" value="1">
                <input type="hidden" name="id" value="<?php echo (int)$editCategory['id']; ?>">
                <div class="form-group">
                    <label for="edit_name">Name *</label>
                    <input type="text" id="edit_name" name="name" required maxlength="255" value="<?php echo htmlspecialchars($editCategory['name'] ?? ''); ?>">
                </div>
                <div class="form-group">
                    <label for="edit_description">Beschreibung (optional)</label>
                    <textarea id="edit_description" name="description" rows="2" placeholder="Kurzbeschreibung"><?php echo htmlspecialchars($editCategory['description'] ?? ''); ?></textarea>
                </div>
                <?php if ($hasParentCol): ?>
                <div class="form-group">
                    <label for="edit_parent_id">Übergeordnete Kategorie (Hauptkategorie)</label>
                    <select id="edit_parent_id" name="parent_id">
                        <option value="">— Hauptkategorie (keine Überkategorie) —</option>
                        <?php foreach ($categories as $catOpt): ?>
                            <?php if ((int)$catOpt['id'] === (int)$editCategory['id']) continue; ?>
                            <option value="<?php echo (int)$catOpt['id']; ?>" <?php echo (int)($editCategory['parent_id'] ?? 0) === (int)$catOpt['id'] ? 'selected' : ''; ?>>
                                <?php echo str_repeat('— ', (int)($catOpt['_depth'] ?? 0)) . htmlspecialchars($catOpt['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php endif; ?>
                <?php if ($hasCatDatanormCol): ?>
                <div class="form-group">
                    <label for="edit_datanorm_code">DATANORM-Code — Hauptwarengruppe / A-Satz 10 (optional)</label>
                    <input type="text" id="edit_datanorm_code" name="datanorm_code" maxlength="50" value="<?php echo htmlspecialchars(trim((string)($editCategory['datanorm_code'] ?? ''))); ?>" placeholder="z. B. aus .WRG">
                    <small class="hint">Entspricht dem Hauptwarengruppencode aus .WRG; beim Artikelimport wird die Kategorie danach automatisch gewählt. Leer = keine Code-Zuordnung. Pro Code nur eine Kategorie.</small>
                </div>
                <?php endif; ?>
                <?php if ($hasCatMarkupCol): ?>
                <div class="form-group">
                    <label for="edit_vk_markup_percent">VK-Aufschlag auf EK (%)</label>
                    <input type="number" step="0.01" id="edit_vk_markup_percent" name="vk_markup_percent" value="<?php echo htmlspecialchars((string)($editCategory['vk_markup_percent'] ?? '')); ?>" placeholder="Global vererbt">
                </div>
                <?php endif; ?>
                <div class="form-row" style="gap:10px;align-items:center;">
                    <button type="submit" class="btn btn-primary">Änderungen speichern</button>
                    <a href="categories.php" class="btn btn-secondary">Abbrechen</a>
                </div>
            </form>
        </div>
        <?php else: ?>
        <div class="form-section" style="max-width: 560px; margin-bottom: 30px;">
            <h3>Neue Kategorie</h3>
            <form method="post" action="">
                <input type="hidden" name="create" value="1">
                <div class="form-group">
                    <label for="name">Name *</label>
                    <input type="text" id="name" name="name" required maxlength="255" placeholder="z. B. Elektro, Werkzeug">
                </div>
                <div class="form-group">
                    <label for="description">Beschreibung (optional)</label>
                    <textarea id="description" name="description" rows="2" placeholder="Kurzbeschreibung"></textarea>
                </div>
                <?php if ($hasParentCol): ?>
                <div class="form-group">
                    <label for="parent_id">Übergeordnete Kategorie</label>
                    <select id="parent_id" name="parent_id">
                        <option value="">— Hauptkategorie —</option>
                        <?php foreach ($categories as $catOpt): ?>
                            <option value="<?php echo (int)$catOpt['id']; ?>">
                                <?php echo str_repeat('— ', (int)($catOpt['_depth'] ?? 0)) . htmlspecialchars($catOpt['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <small class="hint">Leer = Hauptkategorie; mit Auswahl = Unterkategorie.</small>
                </div>
                <?php endif; ?>
                <?php if ($hasCatDatanormCol): ?>
                <div class="form-group">
                    <label for="datanorm_code">DATANORM-Code — Hauptwarengruppe / A-Satz 10 (optional)</label>
                    <input type="text" id="datanorm_code" name="datanorm_code" maxlength="50" placeholder="z. B. aus .WRG">
                    <small class="hint">Wie Hauptwarengruppen-Import (.WRG): gleicher Code wie in der DATANORM-A-Datei Spalte 10. Leer = Kategorie ohne automatische Artikel-Zuordnung.</small>
                </div>
                <?php endif; ?>
                <?php if ($hasCatMarkupCol): ?>
                <div class="form-group">
                    <label for="vk_markup_percent">VK-Aufschlag auf EK (%)</label>
                    <input type="number" step="0.01" id="vk_markup_percent" name="vk_markup_percent" placeholder="Global vererbt">
                </div>
                <?php endif; ?>
                <button type="submit" class="btn btn-primary">Kategorie speichern</button>
            </form>
        </div>
        <?php endif; ?>

        <div class="data-table-container">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Name</th>
                        <?php if ($hasParentCol): ?><th>Typ</th><?php endif; ?>
                        <?php if ($hasCatDatanormCol): ?><th title="Hauptwarengruppe / A-Satz 10">HWG-Code</th><?php endif; ?>
                        <th>Beschreibung</th>
                        <th>Artikel</th>
                        <th style="width: 200px;">Aktion</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($categories)): ?>
                        <tr>
                            <td colspan="<?php echo ($hasCatDatanormCol ? 5 : 4) + ($hasParentCol ? 1 : 0); ?>">Noch keine Kategorien angelegt.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($categories as $cat): ?>
                            <tr<?php echo $isEdit && (int)$editCategory['id'] === (int)$cat['id'] ? ' style="background:#f0f7ff;"' : ''; ?>>
                                <td><strong><?php echo str_repeat('— ', (int)($cat['_depth'] ?? 0)) . htmlspecialchars($cat['name']); ?></strong></td>
                                <?php if ($hasParentCol): ?>
                                <td><?php echo (int)($cat['_depth'] ?? 0) === 0 ? 'Hauptkategorie' : 'Unterkategorie'; ?></td>
                                <?php endif; ?>
                                <?php if ($hasCatDatanormCol): ?>
                                <td><?php echo htmlspecialchars(trim((string)($cat['datanorm_code'] ?? '')) !== '' ? $cat['datanorm_code'] : '—'); ?></td>
                                <?php endif; ?>
                                <td><?php echo htmlspecialchars($cat['description'] ?? ''); ?></td>
                                <td><?php echo (int)($usage[$cat['id']] ?? 0); ?></td>
                                <td>
                                    <a href="categories.php?edit=<?php echo (int)$cat['id']; ?>" class="btn btn-sm btn-primary">Bearbeiten</a>
                                    <?php if (($usage[$cat['id']] ?? 0) === 0): ?>
                                        <form method="post" action="" style="display:inline;" onsubmit="return confirm('Kategorie wirklich löschen?');">
                                            <input type="hidden" name="delete_id" value="<?php echo (int)$cat['id']; ?>">
                                            <button type="submit" class="btn btn-sm btn-danger">Löschen</button>
                                        </form>
                                    <?php else: ?>
                                        <span class="hint" title="Zuerst Artikel umkategorisieren oder löschen">in Verwendung</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </main>

    <?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
