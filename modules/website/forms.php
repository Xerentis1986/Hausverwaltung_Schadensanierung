<?php
require_once __DIR__ . '/cms_auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/website.class.php';

initDatabase();
cms_require_access();

$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$row = $id ? db()->fetchOne('SELECT * FROM website_forms WHERE id = ?', [$id]) : null;
if (isset($_GET['delete'])) {
    db()->delete('website_forms', 'id = ?', [(int) $_GET['delete']]);
    header('Location: forms.php');
    exit;
}
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        WebsiteCms::saveForm($_POST, $id ?: null);
        header('Location: forms.php?success=1');
        exit;
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}
$list = WebsiteCms::getFormsAdmin();
$d = $row ?: ['title' => '', 'slug' => 'kontakt', 'fields_json' => '[]', 'success_message' => '', 'notify_email' => '', 'create_customer' => 1, 'create_task' => 1, 'send_customer_confirm' => 0, 'is_active' => 1];
$users = db()->tableExists('users') ? Auth::getFilterUsers() : [];
$subs = db()->tableExists('website_form_submissions') && $id
    ? db()->fetchAll('SELECT * FROM website_form_submissions WHERE form_id = ? ORDER BY created_at DESC LIMIT 20', [$id])
    : [];
?>
<!DOCTYPE html>
<html lang="de">
<head><meta charset="UTF-8"><title>Formulare</title><link rel="stylesheet" href="../../assets/css/style.css"></head>
<body>
<?php include __DIR__ . '/../../templates/header.php'; ?>
<?php include __DIR__ . '/../../templates/navigation.php'; ?>
<main class="main-content">
    <div class="page-header"><h1>Formulare</h1><a href="index.php" class="btn btn-secondary">← CMS</a></div>
    <?php if (!empty($_GET['success'])): ?><div class="alert alert-success">Gespeichert.</div><?php endif; ?>
    <ul><?php foreach ($list as $f): ?><li><a href="forms.php?id=<?php echo (int)$f['id']; ?>"><?php echo htmlspecialchars($f['title']); ?></a> <code><?php echo htmlspecialchars($f['slug']); ?></code></li><?php endforeach; ?></ul>
    <form method="post" style="max-width:800px;padding:1rem;border:1px solid #ddd;border-radius:8px;background:#fff;">
        <?php if ($error): ?><div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>
        <div class="form-group"><label>Titel</label><input name="title" class="form-control" value="<?php echo htmlspecialchars($d['title']); ?>"></div>
        <div class="form-group"><label>Slug (API: form_slug)</label><input name="slug" class="form-control" value="<?php echo htmlspecialchars($d['slug']); ?>"></div>
        <div class="form-group"><label>Felder (JSON)</label><textarea name="fields_json" class="form-control" rows="8"><?php echo htmlspecialchars($d['fields_json']); ?></textarea>
        <p class="hint">Beispiel: [{"name":"name","label":"Name","type":"text","required":true},{"name":"email","label":"E-Mail","type":"email","required":true},{"name":"message","label":"Nachricht","type":"textarea","required":true}]</p></div>
        <div class="form-group"><label>Erfolgsmeldung</label><input name="success_message" class="form-control" value="<?php echo htmlspecialchars($d['success_message'] ?? ''); ?>"></div>
        <div class="form-group"><label>Benachrichtigung an E-Mail</label><input name="notify_email" type="email" class="form-control" value="<?php echo htmlspecialchars($d['notify_email'] ?? ''); ?>"></div>
        <div class="form-group"><label><input type="checkbox" name="create_customer" value="1" <?php echo !empty($d['create_customer']) ? 'checked' : ''; ?>> Interessent im CRM anlegen / Notiz</label></div>
        <div class="form-group"><label><input type="checkbox" name="create_task" value="1" <?php echo !isset($d['create_task']) || !empty($d['create_task']) ? 'checked' : ''; ?>> CRM-Aufgabe (Lead) anlegen</label></div>
        <div class="form-group">
            <label>Zuständiger Mitarbeiter (optional)</label>
            <select name="task_assign_user_id" class="form-control">
                <option value="">— automatisch —</option>
                <?php foreach ($users as $u): ?>
                    <option value="<?php echo (int) $u['id']; ?>" <?php echo (string)($d['task_assign_user_id'] ?? '') === (string)$u['id'] ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($u['first_name'] . ' ' . $u['last_name']); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group"><label><input type="checkbox" name="send_customer_confirm" value="1" <?php echo !empty($d['send_customer_confirm']) ? 'checked' : ''; ?>> Bestätigungs-E-Mail an Absender (SMTP)</label></div>
        <div class="form-group"><label>Betreff Bestätigung</label><input name="confirm_email_subject" class="form-control" value="<?php echo htmlspecialchars($d['confirm_email_subject'] ?? ''); ?>"></div>
        <div class="form-group"><label>Text Bestätigung (Plain, optional)</label><textarea name="confirm_email_body" class="form-control" rows="3"><?php echo htmlspecialchars($d['confirm_email_body'] ?? ''); ?></textarea></div>
        <div class="form-group"><label><input type="checkbox" name="is_active" value="1" <?php echo !empty($d['is_active']) ? 'checked' : ''; ?>> Aktiv</label></div>
        <button type="submit" class="btn btn-primary">Speichern</button>
        <a href="forms.php" class="btn btn-secondary">+ Neu</a>
    </form>
    <?php if ($subs): ?>
        <h3>Letzte Einsendungen</h3>
        <table class="data-table"><thead><tr><th>Datum</th><th>Daten</th><th>Kunde</th></tr></thead><tbody>
        <?php foreach ($subs as $s): ?>
            <tr><td><?php echo htmlspecialchars($s['created_at']); ?></td><td><code><?php echo htmlspecialchars(mb_substr($s['data_json'], 0, 120)); ?>…</code></td><td><?php echo $s['customer_id'] ? (int)$s['customer_id'] : '—'; ?></td></tr>
        <?php endforeach; ?>
        </tbody></table>
    <?php endif; ?>
</main>
<?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
