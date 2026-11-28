<?php
require_once __DIR__ . '/../website/cms_auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../settings/settings.class.php';
require_once __DIR__ . '/pool_shop_i18n.class.php';

initDatabase();
cms_require_access();

$error = '';
$success = '';
$raw = (string) Settings::get('website_pool_ui_strings', '{}');
$decoded = json_decode($raw, true);
if (!is_array($decoded)) {
    $decoded = ['de' => [], 'en' => []];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $json = trim((string) ($_POST['ui_strings_json'] ?? ''));
        $data = json_decode($json, true);
        if (!is_array($data)) {
            throw new InvalidArgumentException('JSON ungültig.');
        }
        Settings::set('website_pool_ui_strings', json_encode($data, JSON_UNESCAPED_UNICODE));
        $decoded = $data;
        $success = 'UI-Texte gespeichert.';
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

$pretty = json_encode($decoded, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <title>Poolshop – Mehrsprachige Texte</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
</head>
<body>
<?php include __DIR__ . '/../../templates/header.php'; ?>
<?php include __DIR__ . '/../../templates/navigation.php'; ?>
<main class="main-content">
    <div class="page-header">
        <h1>Poolshop UI-Texte (i18n)</h1>
        <div class="page-actions">
            <a href="auto_translate.php" class="btn btn-primary">Automatisch übersetzen</a>
            <a href="index.php" class="btn btn-secondary">← Konfigurator</a>
        </div>
    </div>
    <?php if ($success): ?><div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>

    <form method="post" style="max-width:820px;padding:1.25rem;border:1px solid #ddd;border-radius:8px;background:#fff;">
        <p class="hint">Schlüssel pro Sprache (z. B. <code>btn_configure</code>, <code>news_title</code>, <code>hero_title</code>). Kategorien-Übersetzungen in den Bereichsformularen unter <code>translations_json</code>.</p>
        <div class="form-group">
            <label>JSON</label>
            <textarea name="ui_strings_json" class="form-control" rows="18"><?php echo htmlspecialchars($pretty); ?></textarea>
        </div>
        <button type="submit" class="btn btn-primary">Speichern</button>
    </form>
</main>
<?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
