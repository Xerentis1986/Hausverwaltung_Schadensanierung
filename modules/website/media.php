<?php
/**
 * Medienbibliothek – Bilder für Website-Seiten
 */
require_once __DIR__ . '/cms_auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/website_media.class.php';

initDatabase();
cms_require_access();

WebsiteMedia::ensureUploadDir();

$success = $_GET['success'] ?? '';
$error = $_GET['error'] ?? '';
$items = WebsiteMedia::listAll();
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Medienbibliothek - Website</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <style>
        .media-upload-box {
            padding: 1.25rem;
            border: 2px dashed #ccc;
            border-radius: 8px;
            background: #fafafa;
            margin-bottom: 1.5rem;
        }
        .media-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(180px, 1fr));
            gap: 16px;
        }
        .media-card {
            border: 1px solid #ddd;
            border-radius: 8px;
            overflow: hidden;
            background: #fff;
        }
        .media-card__thumb {
            aspect-ratio: 4/3;
            background: #f0f0f0;
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
        }
        .media-card__thumb img {
            max-width: 100%;
            max-height: 100%;
            object-fit: contain;
        }
        .media-card__body {
            padding: 10px;
            font-size: 0.85rem;
        }
        .media-card__body small {
            color: #666;
            word-break: break-all;
        }
        .media-card__actions {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
            margin-top: 8px;
        }
        .media-card__actions button,
        .media-card__actions a {
            font-size: 0.8rem;
        }
    </style>
</head>
<body>
<?php include __DIR__ . '/../../templates/header.php'; ?>
<?php include __DIR__ . '/../../templates/navigation.php'; ?>

<main class="main-content">
    <div class="page-header">
        <div>
            <h1>Medienbibliothek</h1>
            <p class="hint" style="margin:0;">Bilder hochladen und in Seiten einfügen (TinyMCE-Editor).</p>
        </div>
        <a href="index.php" class="btn btn-secondary">← CMS</a>
    </div>

    <?php if ($success): ?><div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>

    <div class="media-upload-box">
        <h3 style="margin-top:0;">Neues Bild hochladen</h3>
        <form id="media-upload-form" enctype="multipart/form-data">
            <div class="form-row">
                <div class="form-group">
                    <label>Datei * (JPG, PNG, GIF, WebP, SVG — max. 8 MB)</label>
                    <input type="file" name="file" id="media-file" accept="image/jpeg,image/png,image/gif,image/webp,image/svg+xml" required>
                </div>
                <div class="form-group">
                    <label>Titel / Beschreibung</label>
                    <input type="text" name="title" class="form-control" placeholder="Optional">
                </div>
                <div class="form-group">
                    <label>Alt-Text (Barrierefreiheit)</label>
                    <input type="text" name="alt_text" class="form-control" placeholder="Optional">
                </div>
            </div>
            <button type="submit" class="btn btn-primary" id="media-upload-btn">Hochladen</button>
            <span id="media-upload-status" class="hint" style="margin-left:12px;"></span>
        </form>
    </div>

    <?php if (!db()->tableExists('website_media')): ?>
        <div class="alert alert-warning">Medien-Tabelle fehlt — bitte CRM einmal laden (DB-Update 2.27.0).</div>
    <?php elseif (!$items): ?>
        <p class="text-muted">Noch keine Medien. Laden Sie oben ein Bild hoch.</p>
    <?php else: ?>
        <div class="media-grid" id="media-grid">
            <?php foreach ($items as $m): ?>
                <article class="media-card" data-id="<?php echo (int) $m['id']; ?>">
                    <div class="media-card__thumb">
                        <img src="<?php echo htmlspecialchars($m['admin_url']); ?>" alt="<?php echo htmlspecialchars($m['alt_text'] ?: $m['title']); ?>" loading="lazy">
                    </div>
                    <div class="media-card__body">
                        <strong><?php echo htmlspecialchars($m['title'] ?: $m['original_name']); ?></strong><br>
                        <small><?php echo number_format($m['file_size'] / 1024, 0, ',', '.'); ?> KB</small>
                        <div class="media-card__actions">
                            <button type="button" class="btn btn-sm btn-secondary media-copy-url" data-url="<?php echo htmlspecialchars($m['public_url']); ?>">URL kopieren</button>
                            <button type="button" class="btn btn-sm btn-danger media-delete" data-id="<?php echo (int) $m['id']; ?>">Löschen</button>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</main>

<script>
(function () {
    const form = document.getElementById('media-upload-form');
    const statusEl = document.getElementById('media-upload-status');
    const btn = document.getElementById('media-upload-btn');

    form?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const fd = new FormData(form);
        fd.append('action', 'upload');
        btn.disabled = true;
        statusEl.textContent = 'Wird hochgeladen…';
        try {
            const res = await fetch('media_api.php?action=upload', { method: 'POST', body: fd, credentials: 'same-origin' });
            const data = await res.json();
            if (!data.ok) throw new Error(data.message || 'Upload fehlgeschlagen');
            statusEl.textContent = 'Erfolgreich — Seite wird aktualisiert…';
            location.reload();
        } catch (err) {
            statusEl.textContent = err.message || 'Fehler';
            btn.disabled = false;
        }
    });

    document.querySelectorAll('.media-delete').forEach((b) => {
        b.addEventListener('click', async () => {
            if (!confirm('Medium wirklich löschen?')) return;
            const id = b.getAttribute('data-id');
            const fd = new FormData();
            fd.append('action', 'delete');
            fd.append('id', id);
            const res = await fetch('media_api.php?action=delete', { method: 'POST', body: fd, credentials: 'same-origin' });
            const data = await res.json();
            if (data.ok) b.closest('.media-card')?.remove();
            else alert(data.message || 'Löschen fehlgeschlagen');
        });
    });

    document.querySelectorAll('.media-copy-url').forEach((b) => {
        b.addEventListener('click', () => {
            const url = b.getAttribute('data-url') || '';
            navigator.clipboard?.writeText(url).then(() => {
                b.textContent = 'Kopiert!';
                setTimeout(() => { b.textContent = 'URL kopieren'; }, 1500);
            });
        });
    });
})();
</script>
<?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
