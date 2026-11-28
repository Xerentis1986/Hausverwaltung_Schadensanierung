<?php
/**
 * Webshop-Konten: B2B-Freigabe, Übersicht
 */

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/shop_account.class.php';

initDatabase();
Auth::requireLogin();

$user = Auth::getCurrentUser();
$adminId = (int) ($user['id'] ?? 0);
$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ShopAccount::tableExists()) {
    $accountId = (int) ($_POST['account_id'] ?? 0);
    if (isset($_POST['approve']) && $accountId > 0) {
        $result = ShopAccount::approve($accountId, $adminId);
        $message = $result['success'] ? $result['message'] : '';
        $error = $result['success'] ? '' : ($result['message'] ?? '');
    } elseif (isset($_POST['reject']) && $accountId > 0) {
        $result = ShopAccount::reject($accountId, $adminId);
        $message = $result['success'] ? $result['message'] : '';
        $error = $result['success'] ? '' : ($result['message'] ?? '');
    }
}

$pending = ShopAccount::tableExists() ? ShopAccount::getPendingAccounts() : [];
$allAccounts = ShopAccount::tableExists()
    ? db()->fetchAll(
        'SELECT sa.*, c.company_name, c.first_name, c.last_name, c.customer_number
         FROM shop_accounts sa
         INNER JOIN customers c ON c.id = sa.customer_id
         ORDER BY sa.created_at DESC
         LIMIT 200'
    )
    : [];
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Shop-Konten - CRM</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
</head>
<body>
<?php include __DIR__ . '/../../templates/header.php'; ?>
<?php include __DIR__ . '/../../templates/navigation.php'; ?>

<main class="main-content">
    <div class="page-header">
        <h1>Webshop-Konten</h1>
        <div class="page-actions">
            <a href="settings.php" class="btn btn-secondary">Einstellungen</a>
            <a href="price_lists.php" class="btn btn-secondary">Preislisten</a>
        </div>
    </div>

    <?php if (!ShopAccount::tableExists()): ?>
        <div class="alert alert-error">Shop-Konten nicht installiert (DB 2.43.0).</div>
    <?php else: ?>

    <?php if ($message): ?><div class="alert alert-success"><?php echo htmlspecialchars($message); ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>

    <?php if ($pending): ?>
    <h2>B2B wartet auf Freigabe (<?php echo count($pending); ?>)</h2>
    <div class="data-table-container" style="margin-bottom:32px;">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Firma / Name</th>
                    <th>E-Mail</th>
                    <th>Ort</th>
                    <th>Registriert</th>
                    <th>Aktion</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($pending as $acc): ?>
                    <tr>
                        <td>
                            <strong><?php echo htmlspecialchars($acc['company_name'] ?: ($acc['first_name'] . ' ' . $acc['last_name'])); ?></strong>
                            <br><a href="../customers/view.php?id=<?php echo (int)$acc['customer_id']; ?>">Kunde #<?php echo (int)$acc['customer_id']; ?></a>
                        </td>
                        <td><?php echo htmlspecialchars($acc['email']); ?></td>
                        <td><?php echo htmlspecialchars($acc['city'] ?? '—'); ?></td>
                        <td><?php echo htmlspecialchars($acc['created_at'] ?? ''); ?></td>
                        <td>
                            <form method="post" style="display:inline;">
                                <input type="hidden" name="account_id" value="<?php echo (int)$acc['id']; ?>">
                                <button type="submit" name="approve" value="1" class="btn btn-sm btn-primary">Freischalten</button>
                                <button type="submit" name="reject" value="1" class="btn btn-sm btn-danger" onclick="return confirm('Konto ablehnen?');">Ablehnen</button>
                            </form>
                            <a href="price_lists.php?customer_id=<?php echo (int)$acc['customer_id']; ?>" class="btn btn-sm btn-secondary">Preislisten</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>

    <h2>Alle Shop-Konten</h2>
    <div class="data-table-container">
        <table class="data-table">
            <thead>
                <tr>
                    <th>E-Mail</th>
                    <th>Typ</th>
                    <th>Status</th>
                    <th>Kunde</th>
                    <th>Preislisten</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$allAccounts): ?>
                    <tr><td colspan="5">Noch keine Registrierungen.</td></tr>
                <?php else: ?>
                    <?php foreach ($allAccounts as $acc): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($acc['email']); ?></td>
                            <td><?php echo strtoupper(htmlspecialchars($acc['account_type'])); ?></td>
                            <td><?php echo htmlspecialchars($acc['status']); ?></td>
                            <td><a href="../customers/view.php?id=<?php echo (int)$acc['customer_id']; ?>"><?php echo htmlspecialchars($acc['customer_number'] ?? ('#' . $acc['customer_id'])); ?></a></td>
                            <td><a href="price_lists.php?customer_id=<?php echo (int)$acc['customer_id']; ?>">Rabatte</a></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</main>
</body>
</html>
