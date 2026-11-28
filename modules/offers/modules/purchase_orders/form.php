<?php
/**
 * Bestellung Formular
 * CRM & ERP System - Bestellwesen
 */

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/purchase_order.class.php';
require_once __DIR__ . '/../articles/article.class.php';
require_once __DIR__ . '/../../../../includes/document_items_helpers.php';
document_items_load_modal_data();

try {
    initDatabase();
} catch (Exception $e) {
    die('<h2>Datenbank-Fehler</h2><p>' . htmlspecialchars($e->getMessage()) . '</p><p><a href="../../update_database.php">Datenbank aktualisieren</a></p>');
}
Auth::requireLogin();

$orderId = $_GET['id'] ?? null;
$order = null;
$items = [];
$isEdit = false;

if ($orderId) {
    $order = PurchaseOrder::getById($orderId);
    if (!$order) {
        header('Location: index.php?error=Bestellung nicht gefunden');
        exit;
    }
    $items = PurchaseOrder::getItems($orderId);
    $isEdit = true;
}

$suppliers = PurchaseOrder::getSuppliers();
$projects = db()->fetchAll("SELECT id, project_number, name FROM projects ORDER BY created_at DESC");
$articles = Article::getAll(['is_active' => 1], 1000, 0);

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = $_POST;
    $data['user_id'] = $_SESSION['user_id'];
    
    // Positionen sammeln
    $items = [];
    if (!empty($_POST['items'])) {
        foreach ($_POST['items'] as $item) {
            if (!empty($item['description'])) {
                $quantity = floatval($item['quantity'] ?? 1);
                $unitPrice = floatval($item['unit_price'] ?? 0);
                $total = $quantity * $unitPrice;
                
                $items[] = [
                    'article_id' => !empty($item['article_id']) ? $item['article_id'] : null,
                    'position' => intval($item['position']),
                    'description' => $item['description'],
                    'quantity' => $quantity,
                    'unit' => $item['unit'] ?? 'Stk',
                    'unit_price' => $unitPrice,
                    'total_price' => $total
                ];
            }
        }
    }
    
    try {
        if ($isEdit) {
            $result = PurchaseOrder::update($orderId, $data, $items);
        } else {
            $result = PurchaseOrder::create($data, $items);
        }
        
        if ($result['success']) {
            header('Location: index.php?success=' . urlencode($isEdit ? 'Bestellung aktualisiert' : 'Bestellung erstellt'));
            exit;
        } else {
            $error = $result['message'];
        }
    } catch (Exception $e) {
        $error = 'Fehler: ' . $e->getMessage();
    }
}

// Standard-Position falls keine vorhanden
if (empty($items)) {
    $items = [
        ['position' => 1, 'article_id' => '', 'description' => '', 'quantity' => 1, 'unit' => 'Stk', 'unit_price' => 0, 'total_price' => 0]
    ];
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $isEdit ? 'Bestellung bearbeiten' : 'Neue Bestellung'; ?> - CRM & ERP System</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
</head>
<body>
    <?php include __DIR__ . '/../../templates/header.php'; ?>
    <?php include __DIR__ . '/../../templates/navigation.php'; ?>
    
    <main class="main-content">
        <div class="page-header">
            <h1><?php echo $isEdit ? 'Bestellung bearbeiten' : 'Neue Bestellung'; ?></h1>
            <a href="index.php" class="btn btn-secondary">← Zurück</a>
        </div>
        
        <?php if ($error): ?>
            <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>
        
        <form method="POST" action="" class="form-container" id="order-form">
            <div class="form-sections">
                <!-- Basisdaten -->
                <div class="form-section">
                    <h3>Basisdaten</h3>
                    
                    <div class="form-group">
                        <label for="supplier_id">Lieferant *</label>
                        <select id="supplier_id" name="supplier_id" required>
                            <option value="">- Lieferant auswählen -</option>
                            <?php foreach ($suppliers as $supplier): ?>
                                <option value="<?php echo $supplier['id']; ?>" <?php echo ($order['supplier_id'] ?? '') == $supplier['id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($supplier['company_name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label for="project_id">Projekt (optional)</label>
                        <select id="project_id" name="project_id">
                            <option value="">- Projekt auswählen -</option>
                            <?php foreach ($projects as $project): ?>
                                <option value="<?php echo $project['id']; ?>" <?php echo ($order['project_id'] ?? '') == $project['id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($project['project_number'] . ' - ' . $project['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="order_date">Bestelldatum</label>
                            <input type="date" id="order_date" name="order_date" value="<?php echo htmlspecialchars($order['order_date'] ?? date('Y-m-d')); ?>">
                        </div>
                        
                        <div class="form-group">
                            <label for="expected_delivery">Erwartete Lieferung</label>
                            <input type="date" id="expected_delivery" name="expected_delivery" value="<?php echo htmlspecialchars($order['expected_delivery'] ?? ''); ?>">
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label for="status">Status</label>
                        <select id="status" name="status">
                            <option value="draft" <?php echo ($order['status'] ?? '') === 'draft' ? 'selected' : ''; ?>>Entwurf</option>
                            <option value="sent" <?php echo ($order['status'] ?? '') === 'sent' ? 'selected' : ''; ?>>Versendet</option>
                            <option value="confirmed" <?php echo ($order['status'] ?? '') === 'confirmed' ? 'selected' : ''; ?>>Bestätigt</option>
                        </select>
                    </div>
                </div>
                
                <!-- Einstellungen -->
                <div class="form-section">
                    <h3>Einstellungen</h3>
                    
                    <div class="form-group">
                        <label for="tax_rate">MwSt. (%)</label>
                        <input type="number" id="tax_rate" name="tax_rate" value="<?php echo htmlspecialchars($order['tax_rate'] ?? '20'); ?>" step="0.01" min="0">
                    </div>
                </div>
                
                <!-- Notizen -->
                <div class="form-section">
                    <h3>Notizen</h3>
                    
                    <div class="form-group">
                        <label for="notes">Öffentliche Notizen</label>
                        <textarea id="notes" name="notes" rows="3"><?php echo htmlspecialchars($order['notes'] ?? ''); ?></textarea>
                    </div>
                    
                    <div class="form-group">
                        <label for="internal_notes">Interne Notizen</label>
                        <textarea id="internal_notes" name="internal_notes" rows="3"><?php echo htmlspecialchars($order['internal_notes'] ?? ''); ?></textarea>
                    </div>
                </div>
            </div>
            
            <!-- Positionen -->
            <div class="form-section full-width">
                <h3>Positionen</h3>
                
                <div id="items-container">
                    <?php foreach ($items as $index => $item): ?>
                        <div class="item-row">
                            <div class="form-row">
                                <div class="form-group" style="flex: 0 0 60px;">
                                    <input type="number" name="items[<?php echo $index; ?>][position]" value="<?php echo $item['position']; ?>" class="item-position" readonly>
                                </div>
                                <div class="form-group" style="flex: 0 0 200px;">
                                    <select name="items[<?php echo $index; ?>][article_id]" class="item-article" onchange="fillArticleData(this)">
                                        <option value="">- Artikel wählen -</option>
                                        <?php foreach ($articles as $article): ?>
                                            <option value="<?php echo $article['id']; ?>" 
                                                    data-name="<?php echo htmlspecialchars($article['name']); ?>"
                                                    data-price="<?php echo $article['purchase_price']; ?>"
                                                    data-unit="<?php echo htmlspecialchars($article['unit']); ?>"
                                                    <?php echo $item['article_id'] == $article['id'] ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($article['article_number'] . ' - ' . $article['name']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="form-group" style="flex: 1;">
                                    <textarea name="items[<?php echo $index; ?>][description]" rows="2" class="item-description" placeholder="Beschreibung" required><?php echo htmlspecialchars($item['description']); ?></textarea>
                                </div>
                                <div class="form-group" style="flex: 0 0 100px;">
                                    <input type="number" name="items[<?php echo $index; ?>][quantity]" value="<?php echo $item['quantity']; ?>" step="0.01" class="item-quantity" required onchange="calculateRow(this.closest('.item-row'))">
                                </div>
                                <div class="form-group" style="flex: 0 0 80px;">
                                    <?php document_items_render_unit_field('items[' . (int)$index . '][unit]', (string)($item['unit'] ?? $defaultArticleUnit), false, $defaultArticleUnit); ?>
                                </div>
                                <div class="form-group" style="flex: 0 0 120px;">
                                    <input type="number" name="items[<?php echo $index; ?>][unit_price]" value="<?php echo $item['unit_price']; ?>" step="0.01" class="item-unit-price" required onchange="calculateRow(this.closest('.item-row'))">
                                </div>
                                <div class="form-group" style="flex: 0 0 120px;">
                                    <input type="number" name="items[<?php echo $index; ?>][total_price]" value="<?php echo $item['total_price']; ?>" step="0.01" class="item-total" readonly>
                                </div>
                                <div class="form-group" style="flex: 0 0 40px;">
                                    <button type="button" class="btn btn-sm btn-danger remove-item" onclick="removeItemRow(this)">×</button>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
                
                <button type="button" class="btn btn-secondary" onclick="addItemRow()">+ Position hinzufügen</button>
                
                <!-- Summen -->
                <div class="totals-section" style="margin-top: 20px; text-align: right;">
                    <div class="form-row" style="justify-content: flex-end;">
                        <div class="form-group" style="flex: 0 0 200px;">
                            <label>Zwischensumme</label>
                            <input type="number" id="subtotal" value="<?php echo $order['subtotal'] ?? '0'; ?>" step="0.01" readonly>
                        </div>
                    </div>
                    <div class="form-row" style="justify-content: flex-end;">
                        <div class="form-group" style="flex: 0 0 200px;">
                            <label>MwSt.</label>
                            <input type="number" id="tax_amount" value="<?php echo $order['tax_amount'] ?? '0'; ?>" step="0.01" readonly>
                        </div>
                    </div>
                    <div class="form-row" style="justify-content: flex-end;">
                        <div class="form-group" style="flex: 0 0 200px;">
                            <label><strong>Gesamtsumme</strong></label>
                            <input type="number" id="total_amount" value="<?php echo $order['total_amount'] ?? '0'; ?>" step="0.01" readonly style="font-weight: bold;">
                        </div>
                    </div>
                </div>
            </div>
            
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
    $unitFieldConfig = [
        'unitCreateEndpoint' => '../../settings/create_unit.php',
    ];
    include __DIR__ . '/../../../../templates/partials/unit_field_assets.php';
    ?>
    
    <script>
    const defaultPurchaseUnit = <?php echo json_encode($defaultArticleUnit, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
    // Artikeldaten automatisch füllen
    function fillArticleData(select) {
        const row = select.closest('.item-row');
        const option = select.options[select.selectedIndex];
        
        if (option.value) {
            row.querySelector('.item-description').value = option.dataset.name;
            row.querySelector('.item-unit-price').value = option.dataset.price;
            if (window.UnitFields) {
                window.UnitFields.setValue(row, option.dataset.unit || defaultPurchaseUnit);
            } else {
                const unitEl = row.querySelector('.item-unit');
                if (unitEl) unitEl.value = option.dataset.unit;
            }
            calculateRow(row);
        }
    }
    
    // Zeilenberechnung
    function calculateRow(row) {
        const quantity = parseFloat(row.querySelector('.item-quantity').value) || 0;
        const unitPrice = parseFloat(row.querySelector('.item-unit-price').value) || 0;
        const total = quantity * unitPrice;
        row.querySelector('.item-total').value = total.toFixed(2);
        calculateTotals();
    }
    
    // Gesamtberechnung
    function calculateTotals() {
        let subtotal = 0;
        document.querySelectorAll('.item-total').forEach(input => {
            subtotal += parseFloat(input.value) || 0;
        });
        
        const taxRate = parseFloat(document.getElementById('tax_rate').value) || 0;
        const taxAmount = subtotal * (taxRate / 100);
        const totalAmount = subtotal + taxAmount;
        
        document.getElementById('subtotal').value = subtotal.toFixed(2);
        document.getElementById('tax_amount').value = taxAmount.toFixed(2);
        document.getElementById('total_amount').value = totalAmount.toFixed(2);
    }
    
    // Neue Position hinzufügen
    function addItemRow() {
        const container = document.getElementById('items-container');
        const rowCount = container.querySelectorAll('.item-row').length;
        const newRow = document.createElement('div');
        newRow.className = 'item-row';
        newRow.innerHTML = `
            <div class="form-row">
                <div class="form-group" style="flex: 0 0 60px;">
                    <input type="number" name="items[${rowCount}][position]" value="${rowCount + 1}" class="item-position" readonly>
                </div>
                <div class="form-group" style="flex: 0 0 200px;">
                    <select name="items[${rowCount}][article_id]" class="item-article" onchange="fillArticleData(this)">
                        <option value="">- Artikel wählen -</option>
                        <?php foreach ($articles as $article): ?>
                            <option value="<?php echo $article['id']; ?>" 
                                    data-name="<?php echo htmlspecialchars($article['name']); ?>"
                                    data-price="<?php echo $article['purchase_price']; ?>"
                                    data-unit="<?php echo htmlspecialchars($article['unit']); ?>">
                                <?php echo htmlspecialchars($article['article_number'] . ' - ' . $article['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group" style="flex: 1;">
                    <textarea name="items[${rowCount}][description]" rows="2" class="item-description" placeholder="Beschreibung" required></textarea>
                </div>
                <div class="form-group" style="flex: 0 0 100px;">
                    <input type="number" name="items[${rowCount}][quantity]" value="1" step="0.01" class="item-quantity" required onchange="calculateRow(this.closest('.item-row'))">
                </div>
                <div class="form-group" style="flex: 0 0 80px;">
                    ${window.UnitFields ? window.UnitFields.buildMarkup('items[' + rowCount + '][unit]', defaultPurchaseUnit) : '<input type="text" name="items[' + rowCount + '][unit]" value="' + defaultPurchaseUnit + '" class="item-unit">'}
                </div>
                <div class="form-group" style="flex: 0 0 120px;">
                    <input type="number" name="items[${rowCount}][unit_price]" value="0" step="0.01" class="item-unit-price" required onchange="calculateRow(this.closest('.item-row'))">
                </div>
                <div class="form-group" style="flex: 0 0 120px;">
                    <input type="number" name="items[${rowCount}][total_price]" value="0" step="0.01" class="item-total" readonly>
                </div>
                <div class="form-group" style="flex: 0 0 40px;">
                    <button type="button" class="btn btn-sm btn-danger remove-item" onclick="removeItemRow(this)">×</button>
                </div>
            </div>
        `;
        container.appendChild(newRow);
        if (window.UnitFields) {
            const unitContainer = newRow.querySelector('.unit-field-container');
            if (unitContainer) window.UnitFields.initContainer(unitContainer);
        }
        updatePositions();
    }
    
    // Position entfernen
    function removeItemRow(btn) {
        const container = document.getElementById('items-container');
        if (container.querySelectorAll('.item-row').length > 1) {
            btn.closest('.item-row').remove();
            updatePositions();
            calculateTotals();
        } else {
            alert('Mindestens eine Position erforderlich');
        }
    }
    
    // Positionen neu nummerieren
    function updatePositions() {
        document.querySelectorAll('.item-row').forEach((row, index) => {
            row.querySelector('.item-position').value = index + 1;
            row.querySelectorAll('[name^="items["]').forEach(input => {
                const name = input.getAttribute('name');
                const newName = name.replace(/items\[\d+\]/, `items[${index}]`);
                input.setAttribute('name', newName);
            });
        });
    }
    
    // Event Listener für Steuerfeld
    document.getElementById('tax_rate').addEventListener('change', calculateTotals);
    
    // Initiale Berechnung
    calculateTotals();
    </script>
</body>
</html>
