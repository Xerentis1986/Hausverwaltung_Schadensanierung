<?php
/**
 * Kundenpreise pflegen (Lager/Artikel – Erweiterung)
 */
ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/article_pricing.class.php';

try {
    initDatabase();
} catch (Exception $e) {
    die('<h2>Datenbank-Fehler</h2><p>' . htmlspecialchars($e->getMessage()) . '</p>');
}

Auth::requireLogin();
ArticlePricing::ensureSchema();

$customerId = (int) ($_GET['customer_id'] ?? $_POST['customer_id'] ?? 0);
if ($customerId <= 0) {
    header('Location: index.php');
    exit;
}

$customer = db()->fetchOne('SELECT * FROM customers WHERE id = ?', [$customerId]);
if (!$customer) {
    header('Location: index.php?error=Kunde nicht gefunden');
    exit;
}

$customerLabel = trim((string) ($customer['company_name'] ?? ''));
if ($customerLabel === '') {
    $customerLabel = trim(($customer['first_name'] ?? '') . ' ' . ($customer['last_name'] ?? ''));
}

$message = $_GET['success'] ?? '';
$error = $_GET['error'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!empty($_POST['delete_price'])) {
        $result = ArticlePricing::deletePrice($customerId, (int) ($_POST['article_id'] ?? 0));
    } else {
        $result = ArticlePricing::savePrice(
            $customerId,
            (int) ($_POST['article_id'] ?? 0),
            (float) str_replace(',', '.', (string) ($_POST['unit_price'] ?? '0')),
            trim((string) ($_POST['note'] ?? '')),
            trim((string) ($_POST['valid_from'] ?? '')),
            trim((string) ($_POST['valid_to'] ?? ''))
        );
    }
    $param = $result['success'] ? 'success' : 'error';
    header('Location: customer_prices.php?customer_id=' . $customerId . '&' . $param . '=' . urlencode($result['message']));
    exit;
}

$prices = ArticlePricing::listForCustomer($customerId);
$searchQ = trim((string) ($_GET['q'] ?? ''));
$searchArticles = [];
if ($searchQ !== '') {
    $like = '%' . $searchQ . '%';
    $searchArticles = db()->fetchAll(
        "SELECT id, article_number, name, selling_price, unit
         FROM articles WHERE is_active = 1 AND (article_number LIKE ? OR name LIKE ?)
         ORDER BY article_number ASC LIMIT 30",
        [$like, $like]
    );
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kundenpreise – <?php echo htmlspecialchars($customerLabel); ?></title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <style>
        .price-global { color: #64748b; font-size: 0.9em; }
        .price-customer { color: #0f766e; font-weight: 600; }
        .pricing-box { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 16px; margin-bottom: 20px; }
    </style>
</head>
<body>
<?php include __DIR__ . '/../../templates/header.php'; ?>
<?php include __DIR__ . '/../../templates/navigation.php'; ?>
<main class="main-content">
    <div class="page-header">
        <h1>💰 Kundenpreise: <?php echo htmlspecialchars($customerLabel); ?></h1>
        <div class="page-actions">
            <a href="index.php" class="btn btn-secondary">← Lager / Artikel</a>
            <a href="../customers/view.php?id=<?php echo $customerId; ?>" class="btn btn-secondary">Kundenakte</a>
        </div>
    </div>

    <p class="hint">Globaler Verkaufspreis = Artikelstamm. Kundenpreis überschreibt ihn nur für diesen Kunden in Angeboten, Aufträgen und Rechnungen.</p>

    <?php if ($message): ?><div class="alert alert-success"><?php echo htmlspecialchars($message); ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>

    <div class="pricing-box">
        <h3>Sonderpreis hinzufügen / ändern</h3>
        <form method="get" class="form-row" style="margin-bottom:12px;">
            <input type="hidden" name="customer_id" value="<?php echo $customerId; ?>">
            <div class="form-group" style="flex:2;">
                <label>Artikel suchen</label>
                <input type="text" name="q" value="<?php echo htmlspecialchars($searchQ); ?>" placeholder="Artikelnummer oder Name">
            </div>
            <button type="submit" class="btn btn-secondary">Suchen</button>
        </form>
        <?php foreach ($searchArticles as $art): ?>
            <?php $existing = ArticlePricing::getPrice($customerId, (int) $art['id']); ?>
            <form method="post" class="form-row" style="align-items:flex-end;border-top:1px solid #e2e8f0;padding-top:12px;margin-top:12px;">
                <input type="hidden" name="customer_id" value="<?php echo $customerId; ?>">
                <input type="hidden" name="article_id" value="<?php echo (int) $art['id']; ?>">
                <div class="form-group" style="flex:2;">
                    <strong><?php echo htmlspecialchars($art['article_number']); ?></strong> – <?php echo htmlspecialchars($art['name']); ?>
                    <br><span class="price-global">Global: <?php echo number_format((float) $art['selling_price'], 2, ',', '.'); ?> €</span>
                </div>
                <div class="form-group">
                    <label>Kundenpreis (€)</label>
                    <input type="number" name="unit_price" step="0.0001" min="0" required
                           value="<?php echo $existing !== null ? htmlspecialchars((string) $existing) : htmlspecialchars((string) $art['selling_price']); ?>">
                </div>
                <div class="form-group"><label>Gültig von</label><input type="date" name="valid_from"></div>
                <div class="form-group"><label>Gültig bis</label><input type="date" name="valid_to"></div>
                <div class="form-group"><label>Notiz</label><input type="text" name="note" maxlength="255"></div>
                <button type="submit" name="save_price" value="1" class="btn btn-primary">Speichern</button>
            </form>
        <?php endforeach; ?>
    </div>

    <div class="form-section">
        <h3>Hinterlegte Sonderpreise (<?php echo count($prices); ?>)</h3>
        <?php if (empty($prices)): ?>
            <p class="hint">Keine Sonderpreise – es gilt der globale Verkaufspreis aus dem Artikelstamm.</p>
        <?php else: ?>
        <table class="data-table">
            <thead>
                <tr><th>Artikel</th><th>Global (VK)</th><th>Kundenpreis</th><th>Gültigkeit</th><th>Notiz</th><th></th></tr>
            </thead>
            <tbody>
            <?php foreach ($prices as $row): ?>
                <tr>
                    <td>
                        <a href="view.php?id=<?php echo (int) $row['article_id']; ?>">
                            <strong><?php echo htmlspecialchars($row['article_number']); ?></strong>
                        </a><br>
                        <?php echo htmlspecialchars($row['article_name']); ?>
                    </td>
                    <td><?php echo number_format((float) $row['global_selling_price'], 2, ',', '.'); ?> €</td>
                    <td class="price-customer"><?php echo number_format((float) $row['unit_price'], 4, ',', '.'); ?> €</td>
                    <td><?php
                        $vf = $row['valid_from'] ?? '';
                        $vt = $row['valid_to'] ?? '';
                        echo ($vf || $vt) ? htmlspecialchars(trim($vf . ' – ' . $vt, ' –')) : '—';
                    ?></td>
                    <td><?php echo htmlspecialchars($row['note'] ?? ''); ?></td>
                    <td>
                        <form method="post" style="display:inline;" onsubmit="return confirm('Sonderpreis entfernen?');">
                            <input type="hidden" name="customer_id" value="<?php echo $customerId; ?>">
                            <input type="hidden" name="article_id" value="<?php echo (int) $row['article_id']; ?>">
                            <button type="submit" name="delete_price" value="1" class="btn btn-sm btn-danger">Entfernen</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>
</main>
<?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
