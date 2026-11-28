<?php
require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/sorglos24.class.php';

initDatabase();
Auth::requireLogin();
$user = Auth::getCurrentUser();
$q = trim((string) ($_GET['q'] ?? ''));
$info = '';
if (($_GET['rebuild'] ?? '') === '1' && ($user['role'] ?? '') === 'admin') {
    $n = Sorglos24::rebuildIndex();
    $info = 'Index neu aufgebaut (' . $n . ' Quellen).';
}
$hits = $q !== '' ? Sorglos24::search($q) : [];
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <title>Volltextsuche</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
</head>
<body>
<?php include __DIR__ . '/../../templates/header.php'; ?>
<?php include __DIR__ . '/../../templates/navigation.php'; ?>
<main class="main-content">
    <div class="page-header">
        <h1>Suche in Einträgen und Dokumenten</h1>
        <a class="btn btn-secondary" href="../projects/index.php">← Projekte</a>
    </div>
    <p class="hint">Die Treffer kommen aus dem Index und brauchen keinen Sprachdienst. Eine ausformulierte Antwort entsteht nur, wenn unter Helix ein API-Schlüssel hinterlegt ist. Diesen Verbrauch trägt der Betrieb.</p>
    <?php if ($info): ?><div class="alert alert-success"><?php echo htmlspecialchars($info); ?></div><?php endif; ?>
    <form method="get" class="filter-bar">
        <input type="search" name="q" value="<?php echo htmlspecialchars($q); ?>" placeholder="Begriff aus Projekt oder Dokument">
        <button class="btn btn-primary" type="submit">Suchen</button>
        <?php if (($user['role'] ?? '') === 'admin'): ?>
            <a class="btn btn-secondary" href="search.php?rebuild=1">Index neu aufbauen</a>
        <?php endif; ?>
    </form>
    <ul>
        <?php foreach ($hits as $hit): ?>
            <li>
                <a href="<?php echo htmlspecialchars((string) $hit['url']); ?>"><?php echo htmlspecialchars((string) $hit['title']); ?></a>
                <span class="hint"><?php echo htmlspecialchars((string) $hit['source_type']); ?></span>
            </li>
        <?php endforeach; ?>
    </ul>
    <?php if ($q !== '' && !$hits): ?><p>Keine Treffer.</p><?php endif; ?>
</main>
<?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
