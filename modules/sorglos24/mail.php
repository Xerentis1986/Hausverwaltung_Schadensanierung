<?php
require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/sorglos24.class.php';

initDatabase();
Auth::requireLogin();
$userId = (int) (Auth::getCurrentUser()['id'] ?? 0);
$error = '';
$info = '';
$projectId = (int) ($_GET['project_id'] ?? $_POST['project_id'] ?? 0);
$mailId = (int) ($_GET['id'] ?? 0);

try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $action = (string) ($_POST['action'] ?? 'save');
        if ($action === 'forward') {
            Sorglos24::forwardProjectMail((int) $_POST['id'], (string) $_POST['forward_to'], $userId);
            $info = 'Weiterleitung ist raus und liegt zusätzlich im Ordner E-Mail.';
            $mailId = (int) $_POST['id'];
        } else {
            $mailId = Sorglos24::saveProjectMail((int) $_POST['project_id'], $_POST, $userId, (int) ($_POST['id'] ?? 0) ?: null);
            $projectId = (int) $_POST['project_id'];
            $info = 'E-Mail liegt im Projektordner E-Mail.';
        }
    }
} catch (Exception $e) {
    $error = $e->getMessage();
}

$projects = db()->fetchAll("SELECT id, project_number, name FROM projects ORDER BY id DESC LIMIT 300");
$current = $mailId > 0 ? db()->fetchOne('SELECT * FROM project_mails WHERE id = ?', [$mailId]) : null;
if ($current) {
    $projectId = (int) $current['project_id'];
}
$list = $projectId > 0 ? db()->fetchAll('SELECT * FROM project_mails WHERE project_id = ? ORDER BY id DESC', [$projectId]) : [];

if (isset($_GET['download']) && $current) {
    header('Content-Type: message/rfc822');
    header('Content-Disposition: attachment; filename="mail_' . (int) $current['id'] . '.eml"');
    $headers = "From: " . ($current['from_addr'] ?? '') . "\r\nTo: " . ($current['to_addr'] ?? '') . "\r\nSubject: " . ($current['subject'] ?? '') . "\r\nContent-Type: text/plain; charset=UTF-8\r\n\r\n";
    echo $headers . ($current['body'] ?? '');
    exit;
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <title>Projekt-E-Mail</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
</head>
<body>
<?php include __DIR__ . '/../../templates/header.php'; ?>
<?php include __DIR__ . '/../../templates/navigation.php'; ?>
<main class="main-content">
    <div class="page-header"><h1>E-Mails am Projekt</h1></div>
    <?php if ($error): ?><div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>
    <?php if ($info): ?><div class="alert alert-success"><?php echo htmlspecialchars($info); ?></div><?php endif; ?>
    <form method="get" class="filter-bar">
        <select name="project_id" onchange="this.form.submit()">
            <option value="">Projekt</option>
            <?php foreach ($projects as $p): ?>
                <option value="<?php echo (int) $p['id']; ?>" <?php echo $projectId === (int) $p['id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($p['project_number'] . ' ' . $p['name']); ?></option>
            <?php endforeach; ?>
        </select>
    </form>
    <?php if ($projectId): ?>
    <form method="post" class="form-section">
        <h3><?php echo $current ? 'E-Mail bearbeiten' : 'E-Mail zuordnen'; ?></h3>
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="project_id" value="<?php echo $projectId; ?>">
        <?php if ($current): ?><input type="hidden" name="id" value="<?php echo (int) $current['id']; ?>"><?php endif; ?>
        <input type="text" name="subject" required placeholder="Betreff" value="<?php echo htmlspecialchars((string) ($current['subject'] ?? '')); ?>">
        <div class="form-row">
            <input type="text" name="from_addr" placeholder="Von" value="<?php echo htmlspecialchars((string) ($current['from_addr'] ?? '')); ?>">
            <input type="text" name="to_addr" placeholder="An" value="<?php echo htmlspecialchars((string) ($current['to_addr'] ?? '')); ?>">
        </div>
        <textarea name="body" rows="8"><?php echo htmlspecialchars((string) ($current['body'] ?? '')); ?></textarea>
        <button class="btn btn-primary" type="submit">Speichern</button>
        <?php if ($current): ?>
            <a class="btn btn-secondary" href="mail.php?id=<?php echo (int) $current['id']; ?>&download=1">Download</a>
        <?php endif; ?>
    </form>
    <?php if ($current): ?>
    <form method="post" class="form-section">
        <h3>Weiterleiten</h3>
        <input type="hidden" name="action" value="forward">
        <input type="hidden" name="id" value="<?php echo (int) $current['id']; ?>">
        <input type="email" name="forward_to" required placeholder="Empfänger">
        <button class="btn btn-secondary" type="submit">Weiterleiten</button>
    </form>
    <?php endif; ?>
    <ul>
        <?php foreach ($list as $row): ?>
            <li><a href="mail.php?id=<?php echo (int) $row['id']; ?>"><?php echo htmlspecialchars($row['subject']); ?></a></li>
        <?php endforeach; ?>
    </ul>
    <?php endif; ?>
</main>
<?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
