<?php
require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/delivery_note.class.php';
require_once __DIR__ . '/../../includes/document_items_helpers.php';
require_once __DIR__ . '/../documents/document_line_items.php';
require_once __DIR__ . '/../customers/customer.class.php';
require_once __DIR__ . '/../settings/settings.class.php';
require_once __DIR__ . '/../projects/project.class.php';
require_once __DIR__ . '/../../includes/nav_return.php';

initDatabase();
Auth::requireLogin();

$id = $_GET['id'] ?? null;
$isEdit = !empty($id);
$deliveryNote = [];
$items = [];

if ($isEdit) {
    $deliveryNote = DeliveryNote::getById($id);
    $items = DeliveryNote::getItems($id);
    if (!$deliveryNote) {
        header('Location: index.php?error=Lieferschein nicht gefunden');
        exit;
    }
}

$customers = Customer::getAll([], 1000, 0);
$projects = Project::getProjectsForSelect((int) ($deliveryNote['project_id'] ?? 0) ?: null);
$taxRates = Settings::getTaxRatesForDropdown();
$defaultTaxRate = Settings::getDefaultTaxRate();
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = $_POST;
    $data['user_id'] = $_SESSION['user_id'];
    document_items_normalize_document_data($data);
    $items = [];
    foreach (($_POST['items'] ?? []) as $item) {
        if (trim((string)($item['description'] ?? '')) === '') {
            continue;
        }
        $itemType = $item['item_type'] ?? 'normal';
        $outlinePosition = isset($item['outline_position']) && $item['outline_position'] !== '' ? intval($item['outline_position']) : null;

        if (in_array($itemType, ['info', 'title', 'subtitle', 'group'], true)) {
            $qty = 0;
            $price = 0;
            $discPct = 0;
            $discAmt = 0;
            $total = 0;
        } else {
            $qty = parse_locale_decimal($item['quantity'] ?? 1);
            $price = parse_locale_decimal($item['unit_price'] ?? 0);
            $discPct = parse_locale_decimal($item['discount_percent'] ?? 0);
            $discAmt = parse_locale_decimal($item['discount_amount'] ?? 0);
            $total = max(0, ($qty * $price) - (($qty * $price) * ($discPct / 100)) - $discAmt);
        }

        $items[] = [
            'position' => (int)($item['position'] ?? 1),
            'item_type' => $itemType,
            'outline_position' => $outlinePosition,
            'description' => (string)$item['description'],
            'quantity' => $qty,
            'unit' => (string)($item['unit'] ?? 'Stk'),
            'unit_price' => $price,
            'discount_percent' => $discPct,
            'discount_amount' => $discAmt,
            'total_price' => $total,
            'article_id' => !empty($item['article_id']) ? (int)$item['article_id'] : null,
        ];
    }
    $items = document_line_items_remap_outline_positions($items);
    $result = $isEdit ? DeliveryNote::update((int)$id, $data, $items) : DeliveryNote::create($data, $items);
    if (!empty($result['success'])) {
        $targetId = $isEdit ? (int)$id : (int)($result['delivery_note_id'] ?? 0);
        if ($targetId > 0) {
            nav_redirect_after_save('view.php', $targetId, 'index.php', 'Lieferschein gespeichert', $isEdit);
        }
        nav_redirect('index.php?success=Lieferschein gespeichert');
    }
    $error = $result['message'] ?? 'Unbekannter Fehler';
}

if (!$isEdit) {
    if (isset($_GET['customer_id'])) {
        $deliveryNote['customer_id'] = (int)$_GET['customer_id'];
    }
    if (isset($_GET['project_id'])) {
        $deliveryNote['project_id'] = (int)$_GET['project_id'];
    }
}

if (empty($items)) {
    $items = [['position' => 1, 'item_type' => 'normal', 'outline_position' => null, 'description' => '', 'quantity' => 1, 'unit' => 'Stk', 'unit_price' => 0, 'discount_percent' => 0, 'discount_amount' => 0, 'total_price' => 0]];
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <title><?php echo $isEdit ? 'Lieferschein bearbeiten' : 'Neuer Lieferschein'; ?></title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <link rel="stylesheet" href="../../assets/css/document_items.css">
</head>
<body>
<?php include __DIR__ . '/../../templates/header.php'; ?>
<?php include __DIR__ . '/../../templates/navigation.php'; ?>
<main class="main-content">
    <div class="page-header">
        <h1><?php echo $isEdit ? 'Lieferschein bearbeiten' : 'Neuer Lieferschein'; ?></h1>
        <div>
            <?php if ($isEdit): ?>
                <a href="../documents/pdf.php?type=delivery_note&id=<?php echo (int)$id; ?>" class="<?php echo ui_action_btn_class('preview', false); ?>" target="_blank" rel="noopener noreferrer"><?php echo ui_action_btn('preview'); ?></a>
            <?php endif; ?>
            <a href="<?php echo nav_return_href('index.php'); ?>" class="btn btn-secondary">← Zurück</a>
        </div>
    </div>
    <?php if ($error): ?><div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>

    <form method="POST" class="form-container">
        <?php echo nav_return_hidden_input(); ?>
        <div class="form-row">
            <div class="form-group">
                <label>Kunde *</label>
                <select name="customer_id" id="customer_id" required>
                    <option value="">- wählen -</option>
                    <?php foreach ($customers as $c): ?>
                        <option value="<?php echo (int)$c['id']; ?>" <?php echo (string)($deliveryNote['customer_id'] ?? '') === (string)$c['id'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars(($c['company_name'] ?? '') ?: trim(($c['first_name'] ?? '') . ' ' . ($c['last_name'] ?? ''))); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label>Projekt</label>
                <select name="project_id">
                    <option value="">- optional -</option>
                    <?php foreach ($projects as $p): ?>
                        <option value="<?php echo (int)$p['id']; ?>" <?php echo (string)($deliveryNote['project_id'] ?? '') === (string)$p['id'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars(($p['project_number'] ?? '') . ' - ' . ($p['name'] ?? '')); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <div class="form-row">
            <div class="form-group"><label>Titel</label><input type="text" name="title" value="<?php echo htmlspecialchars($deliveryNote['title'] ?? ''); ?>"></div>
            <div class="form-group"><label>Lieferdatum</label><input type="date" name="delivery_date" value="<?php echo htmlspecialchars($deliveryNote['delivery_date'] ?? date('Y-m-d')); ?>"></div>
            <div class="form-group"><label>Status</label>
                <select name="status">
                    <option value="draft" <?php echo ($deliveryNote['status'] ?? '') === 'draft' ? 'selected' : ''; ?>>Entwurf</option>
                    <option value="sent" <?php echo ($deliveryNote['status'] ?? '') === 'sent' ? 'selected' : ''; ?>>Versendet</option>
                    <option value="in_delivery" <?php echo ($deliveryNote['status'] ?? '') === 'in_delivery' ? 'selected' : ''; ?>>In Auslieferung</option>
                    <option value="delivered" <?php echo ($deliveryNote['status'] ?? '') === 'delivered' ? 'selected' : ''; ?>>Geliefert</option>
                    <option value="cancelled" <?php echo ($deliveryNote['status'] ?? '') === 'cancelled' ? 'selected' : ''; ?>>Storniert</option>
                </select>
            </div>
        </div>
        <div class="form-row">
            <div class="form-group"><label>Rabatt (%)</label><input <?php echo document_items_decimal_input_attrs([
                'id' => 'discount_percent',
                'name' => 'discount_percent',
                'value' => format_locale_decimal_input($deliveryNote['discount_percent'] ?? 0, 2),
            ]); ?>></div>
            <div class="form-group"><label>Steuer</label>
                <select name="tax_rate" id="tax_rate">
                    <?php foreach ($taxRates as $t): ?>
                        <option value="<?php echo htmlspecialchars($t['rate']); ?>" <?php echo (string)($deliveryNote['tax_rate'] ?? $defaultTaxRate) === (string)$t['rate'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($t['name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <div class="form-group">
            <label>Bemerkungen</label>
            <textarea name="notes" rows="3"><?php echo htmlspecialchars($deliveryNote['notes'] ?? ''); ?></textarea>
        </div>

        <?php
        $docItemsSectionClass = 'form-section';
        $docItemsTitle = 'Positionen';
        $docItemsIncludeArticleId = true;
        $documentItemsConfig = [
            'articleSearchEndpoint' => '../offers/article_search.php',
            'articleCreateEndpoint' => '../offers/create_article.php',
            'defaultTaxRate' => (string)$defaultTaxRate,
        ];
        include __DIR__ . '/../../templates/partials/document_items_section.php';
        ?>
        <div class="form-actions">
            <button type="submit" class="btn btn-primary">Speichern</button>
            <a href="<?php echo nav_return_href('index.php'); ?>" class="btn btn-secondary">Abbrechen</a>
        </div>
    </form>
</main>
<?php include __DIR__ . '/../../templates/partials/document_items_modals.php'; ?>
<?php include __DIR__ . '/../../templates/footer.php'; ?>
<?php
$documentItemsConfig = [
    'articleSearchEndpoint' => '../offers/article_search.php',
    'articleCreateEndpoint' => '../offers/create_article.php',
    'defaultTaxRate' => (string)$defaultTaxRate,
];
include __DIR__ . '/../../templates/partials/document_items_assets.php';
?>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const discountPercentEl = document.getElementById('discount_percent');
    const taxRateEl = document.getElementById('tax_rate');
    if (discountPercentEl) discountPercentEl.addEventListener('input', calculateTotals);
    if (taxRateEl) taxRateEl.addEventListener('input', calculateTotals);
});
</script>
</body>
</html>

