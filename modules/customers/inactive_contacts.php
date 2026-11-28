<?php
require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';

initDatabase();
Auth::requireLogin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = (int) ($_POST['id'] ?? 0);
    $active = !empty($_POST['active']) ? 1 : 0;
    if ($id > 0 && db()->columnExists('customer_contacts', 'is_active')) {
        db()->update('customer_contacts', ['is_active' => $active], 'id = ?', [$id]);
    }
    header('Location: inactive_contacts.php');
    exit;
}

$rows = [];
if (db()->columnExists('customer_contacts', 'is_active')) {
    $rows = db()->fetchAll(
        "SELECT cc.*, c.company_name, c.org_prefix, c.org_level
         FROM customer_contacts cc
         JOIN customers c ON c.id = cc.customer_id
         WHERE cc.is_active = 0
         ORDER BY cc.last_name, cc.first_name"
    );
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <title>Inaktive Kontakte</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
</head>
<body>
<?php include __DIR__ . '/../../templates/header.php'; ?>
<?php include __DIR__ . '/../../templates/navigation.php'; ?>
<main class="main-content">
    <div class="page-header">
        <h1>Inaktive Kontakte</h1>
        <a href="index.php" class="btn btn-secondary">← Kunden</a>
    </div>
    <p class="hint">Diese Ansprechpartner und Mieter bleiben auf bestehenden Dokumenten erhalten und erscheinen nicht mehr in neuen Auswahlen.</p>
    <div class="data-table-container">
        <table class="data-table">
            <thead>
                <tr><th>Name</th><th>Art</th><th>Kunde</th><th>Präfix</th><th></th></tr>
            </thead>
            <tbody>
            <?php if (!$rows): ?>
                <tr><td colspan="5">Keine inaktiven Kontakte.</td></tr>
            <?php endif; ?>
            <?php foreach ($rows as $row): ?>
                <tr>
                    <td><?php echo htmlspecialchars(trim($row['first_name'] . ' ' . $row['last_name'])); ?></td>
                    <td><?php echo htmlspecialchars((string) ($row['contact_kind'] ?? '')); ?></td>
                    <td><?php echo htmlspecialchars((string) ($row['company_name'] ?? '')); ?></td>
                    <td><?php echo htmlspecialchars((string) ($row['org_prefix'] ?? '')); ?></td>
                    <td>
                        <form method="post">
                            <input type="hidden" name="id" value="<?php echo (int) $row['id']; ?>">
                            <input type="hidden" name="active" value="1">
                            <button class="btn btn-secondary" type="submit">Wieder aktivieren</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</main>
<?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
