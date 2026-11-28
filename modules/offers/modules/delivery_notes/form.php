<?php
require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/delivery_note.class.php';
require_once __DIR__ . '/../customers/customer.class.php';
require_once __DIR__ . '/../settings/settings.class.php';
require_once __DIR__ . '/../../../../includes/document_items_helpers.php';
document_items_load_modal_data();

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
$projects = db()->fetchAll("SELECT id, project_number, name FROM projects ORDER BY name");
$taxRates = Settings::getTaxRatesForDropdown();
$defaultTaxRate = Settings::getDefaultTaxRate();
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = $_POST;
    $data['user_id'] = $_SESSION['user_id'];
    $items = [];
    foreach (($_POST['items'] ?? []) as $item) {
        if (trim((string)($item['description'] ?? '')) === '') {
            continue;
        }
        $qty = (float)($item['quantity'] ?? 1);
        $price = (float)($item['unit_price'] ?? 0);
        $discPct = (float)($item['discount_percent'] ?? 0);
        $discAmt = (float)($item['discount_amount'] ?? 0);
        $total = max(0, ($qty * $price) - (($qty * $price) * ($discPct / 100)) - $discAmt);
        $items[] = [
            'position' => (int)($item['position'] ?? 1),
            'item_type' => in_array(($item['item_type'] ?? 'normal'), ['normal', 'title', 'info'], true) ? $item['item_type'] : 'normal',
            'description' => (string)$item['description'],
            'quantity' => $qty,
            'unit' => (string)($item['unit'] ?? 'Stk'),
            'unit_price' => $price,
            'discount_percent' => $discPct,
            'discount_amount' => $discAmt,
            'total_price' => $total
        ];
    }
    $result = $isEdit ? DeliveryNote::update((int)$id, $data, $items) : DeliveryNote::create($data, $items);
    if (!empty($result['success'])) {
        header('Location: index.php?success=Lieferschein gespeichert');
        exit;
    }
    $error = $result['message'] ?? 'Unbekannter Fehler';
}

if (empty($items)) {
    $items = [['position' => 1, 'item_type' => 'normal', 'description' => '', 'quantity' => 1, 'unit' => 'Stk', 'unit_price' => 0, 'discount_percent' => 0, 'discount_amount' => 0, 'total_price' => 0]];
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <title><?php echo $isEdit ? 'Lieferschein bearbeiten' : 'Neuer Lieferschein'; ?></title>
    <link rel="stylesheet" href="../../assets/css/style.css">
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
            <a href="index.php" class="btn btn-secondary">← Zurück</a>
        </div>
    </div>
    <?php if ($error): ?><div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>

    <form method="POST" class="form-container">
        <div class="form-row">
            <div class="form-group">
                <label>Kunde *</label>
                <select name="customer_id" required>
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
            <div class="form-group"><label>Rabatt (%)</label><input id="discount_percent" type="number" step="0.01" name="discount_percent" value="<?php echo htmlspecialchars($deliveryNote['discount_percent'] ?? '0'); ?>"></div>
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

        <h3>Positionen</h3>
        <div id="items-container">
            <?php foreach ($items as $i => $item): ?>
                <div class="item-row" style="padding:10px;background:#f8f9fa;border-radius:6px;margin-bottom:10px;">
                    <div class="form-row">
                        <div class="form-group" style="flex:0 0 70px;"><input class="item-position" type="number" name="items[<?php echo $i; ?>][position]" value="<?php echo (int)$item['position']; ?>" readonly></div>
                        <div class="form-group" style="flex:2;"><textarea name="items[<?php echo $i; ?>][description]" rows="2"><?php echo htmlspecialchars($item['description']); ?></textarea></div>
                        <div class="form-group"><input class="item-quantity" type="number" step="0.01" name="items[<?php echo $i; ?>][quantity]" value="<?php echo htmlspecialchars($item['quantity']); ?>"></div>
                        <div class="form-group"><?php document_items_render_unit_field('items[' . (int)$i . '][unit]', (string)($item['unit'] ?? $defaultArticleUnit), false, $defaultArticleUnit); ?></div>
                        <div class="form-group"><input class="item-unit-price" type="number" step="0.01" name="items[<?php echo $i; ?>][unit_price]" value="<?php echo htmlspecialchars($item['unit_price']); ?>"></div>
                        <div class="form-group"><input class="item-discount-percent" type="number" step="0.01" name="items[<?php echo $i; ?>][discount_percent]" value="<?php echo htmlspecialchars($item['discount_percent']); ?>"></div>
                        <div class="form-group"><input class="item-discount-amount" type="number" step="0.01" name="items[<?php echo $i; ?>][discount_amount]" value="<?php echo htmlspecialchars($item['discount_amount']); ?>"></div>
                        <div class="form-group"><input class="item-total" type="number" step="0.01" name="items[<?php echo $i; ?>][total_price]" value="<?php echo htmlspecialchars($item['total_price']); ?>" readonly></div>
                        <input type="hidden" name="items[<?php echo $i; ?>][article_id]" value="<?php echo htmlspecialchars($item['article_id'] ?? ''); ?>">
                        <input type="hidden" name="items[<?php echo $i; ?>][item_type]" value="<?php echo htmlspecialchars($item['item_type'] ?? 'normal'); ?>">
                        <div class="form-group" style="flex:0 0 40px;"><button class="btn btn-sm btn-danger remove-item" type="button">×</button></div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
        <button class="btn btn-secondary" type="button" onclick="addItemRow()">+ Position</button>
        <div class="form-actions">
            <button type="submit" class="btn btn-primary">Speichern</button>
            <a href="index.php" class="btn btn-secondary">Abbrechen</a>
        </div>
    </form>
</main>
<?php include __DIR__ . '/../../templates/footer.php'; ?>
<?php include __DIR__ . '/../../../../templates/partials/unit_field_modal.php'; ?>
<?php
$unitFieldAssetBase = '../../../../assets';
$unitFieldConfig = ['unitCreateEndpoint' => '../../settings/create_unit.php'];
include __DIR__ . '/../../../../templates/partials/unit_field_assets.php';
?>
<script>
const defaultDocumentUnit = <?php echo json_encode($defaultArticleUnit, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
function fmt(v){ return Number(v||0).toFixed(2); }
function calcRow(row){
  const q=Number(row.querySelector('.item-quantity').value||0), p=Number(row.querySelector('.item-unit-price').value||0);
  const dp=Number(row.querySelector('.item-discount-percent').value||0), da=Number(row.querySelector('.item-discount-amount').value||0);
  const sub=q*p, total=Math.max(0, sub-(sub*dp/100)-da);
  row.querySelector('.item-total').value=fmt(total);
}
function bindRow(row){
  if (window.UnitFields) {
    const unitContainer = row.querySelector('.unit-field-container');
    if (unitContainer) window.UnitFields.initContainer(unitContainer);
  }
  row.querySelectorAll('.item-quantity,.item-unit-price,.item-discount-percent,.item-discount-amount').forEach(el=>el.addEventListener('input',()=>calcRow(row)));
  row.querySelector('.remove-item').addEventListener('click',()=>{ if(document.querySelectorAll('.item-row').length>1){ row.remove(); renumber(); } });
}
function renumber(){
  document.querySelectorAll('.item-row').forEach((r,i)=>{
    r.querySelector('.item-position').value=i+1;
    r.querySelectorAll('[name^="items["]').forEach(inp=>inp.name=inp.name.replace(/items\[\d+\]/,`items[${i}]`));
  });
}
function addItemRow(){
  const c=document.getElementById('items-container'), i=c.querySelectorAll('.item-row').length;
  const d=document.createElement('div');
  d.className='item-row';
  d.style.cssText='padding:10px;background:#f8f9fa;border-radius:6px;margin-bottom:10px;';
  d.innerHTML=`<div class="form-row">
    <div class="form-group" style="flex:0 0 70px;"><input class="item-position" type="number" name="items[${i}][position]" value="${i+1}" readonly></div>
    <div class="form-group" style="flex:2;"><textarea name="items[${i}][description]" rows="2"></textarea></div>
    <div class="form-group"><input class="item-quantity" type="number" step="0.01" name="items[${i}][quantity]" value="1"></div>
    <div class="form-group">${window.UnitFields ? window.UnitFields.buildMarkup('items[' + i + '][unit]', defaultDocumentUnit) : '<input type="text" name="items[' + i + '][unit]" value="' + defaultDocumentUnit + '" class="item-unit">'}</div>
    <div class="form-group"><input class="item-unit-price" type="number" step="0.01" name="items[${i}][unit_price]" value="0"></div>
    <div class="form-group"><input class="item-discount-percent" type="number" step="0.01" name="items[${i}][discount_percent]" value="0"></div>
    <div class="form-group"><input class="item-discount-amount" type="number" step="0.01" name="items[${i}][discount_amount]" value="0"></div>
    <div class="form-group"><input class="item-total" type="number" step="0.01" name="items[${i}][total_price]" value="0" readonly></div>
    <input type="hidden" name="items[${i}][article_id]" value="">
    <input type="hidden" name="items[${i}][item_type]" value="normal">
    <div class="form-group" style="flex:0 0 40px;"><button class="btn btn-sm btn-danger remove-item" type="button">×</button></div></div>`;
  c.appendChild(d); bindRow(d);
}
document.querySelectorAll('.item-row').forEach(r=>{ bindRow(r); calcRow(r); });
</script>
</body>
</html>

