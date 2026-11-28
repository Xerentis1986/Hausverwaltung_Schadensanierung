<?php
require_once __DIR__ . '/cms_auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/website.class.php';

initDatabase();
cms_require_access();

$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$row = $id ? WebsiteCms::getPageById($id) : null;
$error = '';

if (isset($_GET['restore_revision'])) {
    WebsiteCms::restoreRevision((int) $_GET['restore_revision']);
    header('Location: page_form.php?id=' . $id . '&success=1');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (isset($_POST['content_html'])) {
            require_once __DIR__ . '/website_media.class.php';
            $_POST['content_html'] = WebsiteMedia::normalizeContentForPoolshop((string) $_POST['content_html']);
        }
        if (!empty($_POST['link_translation_page_id']) && $id) {
            WebsiteCms::linkToTranslationGroup($id, (int) $_POST['link_translation_page_id']);
        }
        $newId = WebsiteCms::savePage($_POST, $id ?: null);
        header('Location: page_form.php?id=' . $newId . '&success=1');
        exit;
    } catch (Throwable $e) {
        $error = $e->getMessage();
        $row = array_merge($row ?: [], $_POST);
    }
}

$d = $row ?: [
    'title' => '', 'slug' => '', 'excerpt' => '', 'content_html' => '',
    'page_type' => 'standard', 'status' => 'draft', 'meta_title' => '',
    'meta_description' => '', 'show_contact_form' => 0, 'sort_order' => 0,
    'locale' => 'de', 'featured_image' => '', 'blocks_json' => '', 'og_image' => '',
    'canonical_url' => '', 'published_at' => '',
];
$success = !empty($_GET['success']);
$revisions = $id ? WebsiteCms::getPageRevisions($id) : [];
$previewUrl = '';
if ($id && !empty($d['preview_token'])) {
    $previewUrl = '../../poolshop/index.html#page/' . rawurlencode((string) $d['slug']) . '?preview=' . rawurlencode((string) $d['preview_token']);
}
if (!empty($d['title']) && empty($d['slug'])) {
    $d['slug'] = WebsiteCms::normalizeSlug((string) $d['title']);
}
$blocksJsonValue = trim((string) ($d['blocks_json'] ?? ''));
if ($blocksJsonValue === '') {
    $blocksJsonValue = '[]';
}
$pageTypes = ['standard' => 'Standard', 'legal' => 'Rechtliches', 'contact' => 'Kontakt', 'home' => 'Start', 'news' => 'News', 'reference' => 'Referenz'];
$blockEditorSnippets = WebsiteCms::getSnippetsAdmin();
$blockEditorForms = WebsiteCms::getFormsAdmin();
$siteLocales = WebsiteCms::getSiteSettings()['locales'] ?? ['de' => 'Deutsch'];
$translationPicker = $id ? WebsiteCms::listPagesForTranslationPicker($id) : [];
$relatedTranslations = $id && $row ? WebsiteCms::getTranslationMapForPage($row) : [];
$stagingKey = (string) (WebsiteCms::getSiteSettings()['staging_key'] ?? '');
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <title><?php echo $id ? 'Seite bearbeiten' : 'Neue Seite'; ?></title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <link rel="stylesheet" href="assets/media-picker.css">
    <link rel="stylesheet" href="assets/block-editor.css">
    <style>
        .cms-hint { font-size:0.85rem; color:#666; margin-top:4px; }
        .cms-editor-toolbar { display:flex; gap:10px; align-items:center; margin-bottom:8px; flex-wrap:wrap; }
        .tox-tinymce { border-radius:8px !important; }
        .cms-live-preview { margin-top: 1.5rem; border: 1px solid #ddd; border-radius: 8px; overflow: hidden; background: #f8f9fa; }
        .cms-live-preview iframe { width: 100%; height: 420px; border: 0; background: #fff; }
        .cms-live-preview__head { display: flex; justify-content: space-between; align-items: center; padding: 8px 12px; border-bottom: 1px solid #ddd; }
    </style>
</head>
<body>
<?php include __DIR__ . '/../../templates/header.php'; ?>
<?php include __DIR__ . '/../../templates/navigation.php'; ?>

<main class="main-content">
    <div class="page-header">
        <h1><?php echo $id ? 'Seite bearbeiten' : 'Neue Seite'; ?></h1>
        <div>
            <?php if ($previewUrl): ?><a href="<?php echo htmlspecialchars($previewUrl); ?>" class="btn btn-secondary" target="_blank">Vorschau ↗</a><?php endif; ?>
            <a href="media.php" class="btn btn-secondary" target="_blank">Medien</a>
            <a href="pages.php" class="btn btn-secondary">← Seitenliste</a>
        </div>
    </div>
    <?php if ($success): ?><div class="alert alert-success">Gespeichert.</div><?php endif; ?>
    <?php if ($error): ?><div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>

    <form method="post" style="max-width:1100px;padding:1.25rem;border:1px solid #ddd;border-radius:8px;background:#fff;">
        <div class="form-row">
            <div class="form-group">
                <label>Titel *</label>
                <input name="title" id="cms-page-title" class="form-control" required value="<?php echo htmlspecialchars((string) $d['title']); ?>">
            </div>
            <div class="form-group">
                <label>URL-Slug *</label>
                <input name="slug" id="cms-page-slug" class="form-control" required value="<?php echo htmlspecialchars((string) $d['slug']); ?>" pattern="[a-z0-9\-]+">
            </div>
            <div class="form-group">
                <label>Sprache</label>
                <select name="locale" class="form-control">
                    <?php foreach ($siteLocales as $locCode => $locLabel): ?>
                        <option value="<?php echo htmlspecialchars($locCode); ?>" <?php echo ($d['locale'] ?? 'de') === $locCode ? 'selected' : ''; ?>><?php echo htmlspecialchars($locLabel); ?> (<?php echo htmlspecialchars($locCode); ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <div class="form-row">
            <div class="form-group">
                <label>Seitentyp</label>
                <select name="page_type" class="form-control">
                    <?php foreach ($pageTypes as $k => $lab): ?>
                        <option value="<?php echo $k; ?>" <?php echo ($d['page_type'] ?? '') === $k ? 'selected' : ''; ?>><?php echo $lab; ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label>Status</label>
                <select name="status" class="form-control">
                    <option value="draft" <?php echo ($d['status'] ?? '') === 'draft' ? 'selected' : ''; ?>>Entwurf</option>
                    <option value="published" <?php echo ($d['status'] ?? '') === 'published' ? 'selected' : ''; ?>>Veröffentlicht</option>
                </select>
            </div>
            <div class="form-group">
                <label>Veröffentlichen ab (optional)</label>
                <input type="datetime-local" name="published_at" class="form-control" value="<?php echo !empty($d['published_at']) ? date('Y-m-d\TH:i', strtotime($d['published_at'])) : ''; ?>">
            </div>
            <div class="form-group">
                <label>Sortierung</label>
                <input type="number" name="sort_order" class="form-control" value="<?php echo (int) ($d['sort_order'] ?? 0); ?>">
            </div>
        </div>
        <?php if ($id && db()->columnExists('website_pages', 'translation_group_id')): ?>
        <div class="form-row">
            <div class="form-group">
                <label>Übersetzung verknüpfen</label>
                <select name="link_translation_page_id" class="form-control">
                    <option value="">— keine Änderung —</option>
                    <?php foreach ($translationPicker as $tp): ?>
                        <?php if ((int) ($tp['id'] ?? 0) === $id) continue; ?>
                        <option value="<?php echo (int) $tp['id']; ?>">
                            <?php echo htmlspecialchars($tp['title'] . ' [' . ($tp['locale'] ?? 'de') . ']'); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <p class="cms-hint">Gegenstelle in anderer Sprache wählen (z. B. EN).</p>
            </div>
            <?php if ($relatedTranslations): ?>
            <div class="form-group">
                <label>Verknüpfte Versionen</label>
                <ul class="cms-hint" style="margin:0;padding-left:1.2rem;">
                    <?php foreach ($relatedTranslations as $loc => $slug): ?>
                        <li><?php echo htmlspecialchars($loc); ?>: <code>#page/<?php echo htmlspecialchars($slug); ?></code></li>
                    <?php endforeach; ?>
                </ul>
            </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>
        <div class="form-group">
            <label>Beitragsbild / Featured Image</label>
            <div style="display:flex;gap:8px;">
                <input name="featured_image" id="cms-featured-image" class="form-control" value="<?php echo htmlspecialchars((string) ($d['featured_image'] ?? '')); ?>">
                <button type="button" class="btn btn-secondary" id="cms-featured-pick">Medien</button>
            </div>
            <?php
            $featPreview = trim((string) ($d['featured_image'] ?? ''));
            if ($featPreview !== '') {
                require_once __DIR__ . '/website_media.class.php';
                $featNorm = preg_replace('#^(\.\./)+#', '', str_replace('\\', '/', $featPreview));
                $featPreviewUrl = preg_match('#^https?://#i', $featNorm)
                    ? $featNorm
                    : WebsiteMedia::adminPreviewUrlFromPath($featNorm);
                echo '<p class="cms-hint" style="margin:0.35rem 0 0;">Pfad: <code>' . htmlspecialchars($featNorm) . '</code></p>';
                echo '<p id="cms-featured-preview" style="margin:0.75rem 0 0;"><img src="' . htmlspecialchars($featPreviewUrl) . '" alt="Beitragsbild-Vorschau" style="max-width:320px;height:auto;border-radius:8px;border:1px solid #ddd;" onerror="this.parentNode.innerHTML=\'<span style=color:#b91c1c>Bilddatei nicht gefunden – bitte Ordner uploads/website/poolshop-content/ hochladen.</span>\'"></p>';
            } else {
                echo '<p class="cms-hint" style="margin:0.35rem 0 0;color:#b91c1c;">Kein Beitragsbild gesetzt. Nach Deploy CRM neu laden (DB-Update), oder unten über „Medien“ wählen.</p>';
                echo '<p id="cms-featured-preview" style="margin:0.75rem 0 0;display:none;"></p>';
            }
            ?>
        </div>
        <div class="form-group">
            <label>Kurztext (Teaser)</label>
            <textarea name="excerpt" class="form-control" rows="2"><?php echo htmlspecialchars((string) ($d['excerpt'] ?? '')); ?></textarea>
        </div>
        <div class="form-group">
            <label>Inhaltsblöcke</label>
            <input type="hidden" name="blocks_json" id="cms-blocks-json" value="<?php echo htmlspecialchars($blocksJsonValue); ?>">
            <div id="cms-block-editor" class="cms-block-editor"></div>
            <p class="cms-hint">Blöcke erscheinen oberhalb des TinyMCE-Inhalts. Per Drag &amp; Drop sortieren.</p>
        </div>
        <div class="form-group">
            <div class="cms-editor-toolbar">
                <label style="margin:0;font-weight:600;">Inhalt</label>
            </div>
            <textarea name="content_html" id="cms-content-html" class="form-control"><?php echo htmlspecialchars((string) ($d['content_html'] ?? '')); ?></textarea>
        </div>
        <div class="form-row">
            <div class="form-group"><label>Meta-Titel</label><input name="meta_title" class="form-control" value="<?php echo htmlspecialchars((string) ($d['meta_title'] ?? '')); ?>"></div>
            <div class="form-group"><label>Meta-Beschreibung</label><input name="meta_description" class="form-control" value="<?php echo htmlspecialchars((string) ($d['meta_description'] ?? '')); ?>"></div>
        </div>
        <div class="form-row">
            <div class="form-group"><label>Open-Graph-Bild</label><input name="og_image" class="form-control" value="<?php echo htmlspecialchars((string) ($d['og_image'] ?? '')); ?>"></div>
            <div class="form-group"><label>Canonical URL</label><input name="canonical_url" class="form-control" value="<?php echo htmlspecialchars((string) ($d['canonical_url'] ?? '')); ?>"></div>
        </div>
        <div class="form-group">
            <label><input type="checkbox" name="show_contact_form" value="1" <?php echo !empty($d['show_contact_form']) ? 'checked' : ''; ?>> Kontaktformular (CRM) anzeigen</label>
        </div>
        <button type="submit" class="btn btn-primary">Speichern</button>
    </form>

    <?php if ($id): ?>
    <div class="cms-live-preview">
        <div class="cms-live-preview__head">
            <strong>Live-Vorschau</strong>
            <button type="button" class="btn btn-sm btn-secondary" id="cms-preview-refresh">Aktualisieren</button>
        </div>
        <iframe id="cms-live-preview-frame" src="<?php echo htmlspecialchars('../../poolshop/index.html#page/' . rawurlencode((string) $d['slug']) . '?live_preview=1'); ?>" title="Seitenvorschau"></iframe>
    </div>
    <?php if ($stagingKey !== ''): ?>
        <p class="cms-hint">Staging-URL für Entwürfe: <code>../../poolshop/index.html#page/<?php echo htmlspecialchars((string) $d['slug']); ?>?staging=<?php echo htmlspecialchars($stagingKey); ?></code></p>
    <?php endif; ?>
    <?php endif; ?>

    <?php if ($revisions): ?>
        <div style="margin-top:2rem;">
            <h2>Revisionen (letzte 10)</h2>
            <ul>
                <?php foreach ($revisions as $rev): ?>
                    <li><?php echo htmlspecialchars($rev['created_at']); ?> — <?php echo htmlspecialchars($rev['title']); ?>
                        <a href="page_form.php?id=<?php echo $id; ?>&restore_revision=<?php echo (int) $rev['id']; ?>" onclick="return confirm('Revision wiederherstellen?');">Wiederherstellen</a>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>
</main>

<script src="https://cdn.jsdelivr.net/npm/tinymce@7.6.0/tinymce.min.js" crossorigin="anonymous"></script>
<script>
(function () {
    const title = document.getElementById('cms-page-title');
    const slug = document.getElementById('cms-page-slug');
    let slugTouched = <?php echo $id ? 'true' : 'false'; ?>;
    slug?.addEventListener('input', () => { slugTouched = true; });
    title?.addEventListener('input', () => {
        if (slugTouched || !slug) return;
        slug.value = title.value.toLowerCase()
            .replace(/ä/g, 'ae').replace(/ö/g, 'oe').replace(/ü/g, 'ue').replace(/ß/g, 'ss')
            .replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '');
    });
    document.getElementById('cms-featured-pick')?.addEventListener('click', () => {
        WebsiteMediaPicker.open({ onSelect(it) {
            const input = document.getElementById('cms-featured-image');
            if (input) input.value = it.file_path || it.public_url || '';
            updateFeaturedPreview(input?.value || it.admin_url || it.public_url || '');
        } });
    });
    function updateFeaturedPreview(val) {
        const box = document.getElementById('cms-featured-preview');
        if (!box) return;
        const v = (val || '').trim().replace(/^\.\.\//, '');
        if (!v) { box.style.display = 'none'; box.innerHTML = ''; return; }
        const src = v.startsWith('http') ? v : ('../../' + v.replace(/^\/+/, ''));
        box.style.display = 'block';
        box.innerHTML = '<img src="' + src.replace(/"/g, '&quot;') + '" alt="" style="max-width:320px;height:auto;border-radius:8px;border:1px solid #ddd;">';
    }
    document.getElementById('cms-featured-image')?.addEventListener('input', (e) => updateFeaturedPreview(e.target.value));
    const previewFrame = document.getElementById('cms-live-preview-frame');
    function collectDraftPayload() {
        let content = document.getElementById('cms-content-html')?.value || '';
        if (typeof tinymce !== 'undefined') {
            const ed = tinymce.get('cms-content-html');
            if (ed) content = ed.getContent();
        }
        return {
            title: document.getElementById('cms-page-title')?.value || '',
            slug: document.getElementById('cms-page-slug')?.value || '',
            excerpt: document.querySelector('[name="excerpt"]')?.value || '',
            content_html: content,
            blocks_json: document.getElementById('cms-blocks-json')?.value || '[]',
            locale: document.querySelector('[name="locale"]')?.value || 'de',
            featured_image: document.getElementById('cms-featured-image')?.value || '',
            page_type: document.querySelector('[name="page_type"]')?.value || 'standard',
        };
    }
    async function pushLivePreview() {
        if (!previewFrame) return;
        try {
            const res = await fetch('preview_api.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                credentials: 'same-origin',
                body: JSON.stringify(collectDraftPayload()),
            });
            const data = await res.json();
            if (data.ok && data.page && previewFrame.contentWindow) {
                previewFrame.contentWindow.postMessage({ type: 'cms-live-preview', page: data.page }, '*');
            }
        } catch (_) {}
    }
    function refreshPreview() { pushLivePreview(); }
    document.getElementById('cms-preview-refresh')?.addEventListener('click', refreshPreview);
    document.getElementById('cms-blocks-json')?.addEventListener('change', () => {
        clearTimeout(window._cmsPreviewTimer);
        window._cmsPreviewTimer = setTimeout(refreshPreview, 800);
    });
    previewFrame?.addEventListener('load', () => setTimeout(refreshPreview, 300));
    setInterval(refreshPreview, 4000);
})();
</script>
<script src="assets/media-picker.js"></script>
<script src="assets/block-editor.js"></script>
<script>
CmsBlockEditor.init({
    snippets: <?php
        $sn = [];
        foreach ($blockEditorSnippets as $s) {
            $sn[] = ['slug' => $s['slug'], 'title' => $s['title']];
        }
        echo json_encode($sn, JSON_UNESCAPED_UNICODE);
    ?>,
    forms: <?php
        $fm = [];
        foreach ($blockEditorForms as $f) {
            $fm[] = ['slug' => $f['slug'], 'title' => $f['title']];
        }
        echo json_encode($fm, JSON_UNESCAPED_UNICODE);
    ?>
});
</script>
<script src="assets/website-editor.js"></script>
<?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
