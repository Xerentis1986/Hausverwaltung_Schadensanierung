<?php
/**
 * Auftrag Formular (Erstellen/Bearbeiten)
 * CRM & ERP System
 */

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/order.class.php';
require_once __DIR__ . '/../documents/document_line_items.php';
require_once __DIR__ . '/../customers/customer.class.php';
require_once __DIR__ . '/../settings/settings.class.php';
require_once __DIR__ . '/../settings/article_unit.class.php';
require_once __DIR__ . '/../projects/project.class.php';

try {
    initDatabase();
} catch (Exception $e) {
    die('<h2>Datenbank-Fehler</h2><p>' . htmlspecialchars($e->getMessage()) . '</p>');
}

Auth::requireLogin();
require_once __DIR__ . '/../sorglos24/sorglos24.class.php';
Sorglos24::denyFieldPrices();

$orderId = $_GET['id'] ?? null;
$order = [];
$items = [];
$isEdit = false;

if ($orderId) {
    $order = Order::getById($orderId);
    if (!$order) {
        header('Location: index.php?error=Auftrag nicht gefunden');
        exit;
    }
    $items = Order::getItems($orderId);
    $isEdit = true;
}

$fkImportPath = __DIR__ . '/../addons/fenster_konfigurator/includes/DocumentImport.php';
if (is_file($fkImportPath)) {
    require_once $fkImportPath;
    $items = FensterKonfiguratorDocumentImport::applyPending($items, 'order', $orderId);
}
require_once __DIR__ . '/../../includes/document_items_helpers.php';
require_once __DIR__ . '/../../includes/nav_return.php';
$items = document_items_enrich_purchase_prices($items);

$customers = Customer::getAll([], 1000, 0);
$users = Auth::getFilterUsers();
$projects = Project::getProjectsForSelect((int) ($order['project_id'] ?? 0) ?: null);

// Steuersätze für Dropdown laden
$taxRates = Settings::getTaxRatesForDropdown();
$defaultTaxRate = Settings::getDefaultTaxRate();
$paymentTerms = Settings::getPaymentTermsForDropdown();
$defaultPaymentTermId = null;
foreach ($paymentTerms as $pt) {
    if (!empty($pt['is_default'])) {
        $defaultPaymentTermId = $pt['id'];
        break;
    }
}

// Bei neuem Auftrag: Standard-Steuersatz setzen
if (!$isEdit && empty($order['tax_rate'])) {
    $order['tax_rate'] = $defaultTaxRate;
}
if (!$isEdit && empty($order['payment_term_id']) && $defaultPaymentTermId) {
    $order['payment_term_id'] = $defaultPaymentTermId;
}
if (!$isEdit && empty($order['user_id']) && !empty($_SESSION['user_id'])) {
    $order['user_id'] = (int)$_SESSION['user_id'];
}

if (!$isEdit) {
    if (isset($_GET['customer_id'])) {
        $order['customer_id'] = $_GET['customer_id'];
    }
    if (isset($_GET['project_id'])) {
        $order['project_id'] = $_GET['project_id'];
    }
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = $_POST;
    $nullIfEmpty = function($value) {
        return (isset($value) && $value !== '') ? $value : null;
    };
    $data['user_id'] = $nullIfEmpty($data['user_id'] ?? $_SESSION['user_id'] ?? null);
    document_items_normalize_document_data($data);
    
    // Positionen sammeln
    $items = [];
    if (!empty($_POST['items'])) {
        foreach ($_POST['items'] as $item) {
            if (!empty($item['description'])) {
                $itemType = $item['item_type'] ?? 'normal';
                $quantity = parse_locale_decimal($item['quantity'] ?? 1);
                $outlinePosition = isset($item['outline_position']) && $item['outline_position'] !== '' ? intval($item['outline_position']) : null;

                if (in_array($itemType, ['info', 'title', 'subtitle', 'group'], true)) {
                    $unitPrice = 0;
                    $discountPercent = 0;
                    $discountAmount = 0;
                    $total = 0;
                } else {
                    $unitPrice = parse_locale_decimal($item['unit_price'] ?? 0);
                    $discountPercent = parse_locale_decimal($item['discount_percent'] ?? 0);
                    $discountAmount = parse_locale_decimal($item['discount_amount'] ?? 0);
                    $subtotal = $quantity * $unitPrice;
                    $percentDiscount = $subtotal * ($discountPercent / 100);
                    $total = $subtotal - $percentDiscount - $discountAmount;
                }

                $items[] = [
                    'position' => intval($item['position']),
                    'article_id' => !empty($item['article_id']) ? (int)$item['article_id'] : null,
                    'item_type' => $itemType,
                    'outline_position' => $outlinePosition,
                    'description' => $item['description'],
                    'quantity' => $quantity,
                    'unit' => $item['unit'] ?? 'Stk',
                    'unit_price' => $unitPrice,
                    'discount_percent' => $discountPercent,
                    'discount_amount' => $discountAmount,
                    'total_price' => max(0, $total)
                ];
            }
        }
        $items = document_line_items_remap_outline_positions($items);
    }
    
    try {
        if ($isEdit) {
            $result = Order::update($orderId, $data, $items);
            if ($result['success']) {
                if (!empty($result['shortages'])) {
                    $_SESSION['order_shortages_' . (int)$orderId] = $result['shortages'];
                    nav_redirect('view.php?id=' . (int)$orderId . '&warning=stock_shortage');
                }
                nav_redirect_after_save('view.php', (int)$orderId, 'index.php', 'Auftrag aktualisiert', true);
            } else {
                $error = $result['message'];
            }
        } else {
            $result = Order::create($data, $items);
            if ($result['success']) {
                $newOrderId = (int)($result['order_id'] ?? 0);
                if (!empty($result['shortages']) && $newOrderId > 0) {
                    $_SESSION['order_shortages_' . $newOrderId] = $result['shortages'];
                    nav_redirect('view.php?id=' . $newOrderId . '&warning=stock_shortage');
                }
                nav_redirect_after_save('view.php', $newOrderId > 0 ? $newOrderId : null, 'index.php', 'Auftrag erstellt', false);
            } else {
                $error = $result['message'];
            }
        }
    } catch (Exception $e) {
        $error = 'Fehler: ' . $e->getMessage();
    }
}

// Standard-Position falls keine vorhanden
if (empty($items)) {
    $items = [['position' => 1, 'item_type' => 'normal', 'outline_position' => null, 'description' => '', 'quantity' => 1, 'unit' => 'Stk', 'unit_price' => 0, 'discount_percent' => 0, 'discount_amount' => 0, 'total_price' => 0]];
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $isEdit ? 'Auftrag bearbeiten' : 'Neuer Auftrag'; ?> - CRM & ERP System</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <link rel="stylesheet" href="../../assets/css/document_items.css">
    <link rel="stylesheet" href="../../assets/css/document_form.css">
    <style>
        .article-list-modal-table { width: 100%; border-collapse: collapse; margin-top: 8px; }
        .article-list-modal-table th, .article-list-modal-table td { padding: 8px; border-bottom: 1px solid #eee; text-align: left; }
        .article-list-modal-table th { background: #f8fafc; }
    </style>
</head>
<body>
    <?php include __DIR__ . '/../../templates/header.php'; ?>
    <?php include __DIR__ . '/../../templates/navigation.php'; ?>
    
    <main class="main-content">
        <div class="page-header">
            <h1><?php echo $isEdit ? 'Auftrag bearbeiten' : 'Neuer Auftrag'; ?></h1>
            <div>
                <button type="button" class="btn btn-info" onclick="openCalcModal()">🧮 Kalkulation</button>
                <?php if ($isEdit): ?>
                    <a href="print.php?id=<?php echo (int)$orderId; ?>" class="<?php echo ui_action_btn_class('print', false); ?>" target="_blank" rel="noopener noreferrer"><?php echo ui_action_btn('print'); ?></a>
                    <a href="../documents/pdf.php?type=order&id=<?php echo (int)$orderId; ?>" class="<?php echo ui_action_btn_class('pdf', false); ?>" target="_blank" rel="noopener noreferrer"><?php echo ui_action_btn('pdf'); ?></a>
                <?php endif; ?>
                <a href="<?php echo nav_return_href('index.php'); ?>" class="btn btn-secondary">← Zurück</a>
            </div>
        </div>
        
        <?php if ($error): ?>
            <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>
        <?php
        if (class_exists('FensterKonfiguratorDocumentImport') && FensterKonfiguratorDocumentImport::hasFlashMessage()):
            $fkFlash = FensterKonfiguratorDocumentImport::getFlashMessage();
        ?>
            <div class="alert alert-success"><?php echo htmlspecialchars($fkFlash); ?></div>
        <?php endif; ?>
        
        <form method="POST" action="" class="form-container" id="order-form">
            <?php echo nav_return_hidden_input(); ?>
            <div class="form-sections">
                <!-- Basisdaten -->
                <div class="form-section">
                    <h3>Basisdaten</h3>
                    
                    <?php
                    $entity = $order;
                    include __DIR__ . '/../../templates/partials/document_customer_field.php';
                    ?>
                    
                    <?php
                    $entity = $order;
                    include __DIR__ . '/../../templates/partials/document_project_field.php';
                    ?>

                    <?php
                    $entity = $order;
                    include __DIR__ . '/../../templates/partials/document_bearbeiter_field.php';
                    ?>

                    <?php
                    $entity = $order;
                    $documentAddressesUrl = '../customers/document_addresses.php';
                    include __DIR__ . '/../../templates/partials/document_address_fields.php';
                    ?>
                    
                    <div class="form-group">
                        <label for="title">Titel</label>
                        <input type="text" id="title" name="title" value="<?php echo htmlspecialchars($order['title'] ?? ''); ?>">
                    </div>
                    
                    <div class="form-group">
                        <label for="description_editor">Leistungsbeschreibung</label>
                        <div style="border:1px solid #d1d5db;border-radius:6px;overflow:hidden;">
                            <div style="display:flex;gap:6px;flex-wrap:wrap;padding:8px;background:#f8fafc;border-bottom:1px solid #e5e7eb;">
                                <button type="button" class="btn btn-sm btn-secondary" onclick="formatDesc('bold')"><b>B</b></button>
                                <button type="button" class="btn btn-sm btn-secondary" onclick="formatDesc('italic')"><i>I</i></button>
                                <button type="button" class="btn btn-sm btn-secondary" onclick="formatDesc('underline')"><u>U</u></button>
                                <button type="button" class="btn btn-sm btn-secondary" onclick="formatDesc('insertUnorderedList')">• Liste</button>
                                <button type="button" class="btn btn-sm btn-secondary" onclick="formatDesc('insertOrderedList')">1. Liste</button>
                                <button type="button" class="btn btn-sm btn-secondary" onclick="formatDesc('formatBlock','h3')">Überschrift</button>
                            </div>
                            <div id="description_editor" contenteditable="true" style="min-height:140px;padding:10px;background:#fff;"></div>
                        </div>
                        <textarea id="description" name="description" rows="3" style="display:none;"><?php echo htmlspecialchars($order['description'] ?? ''); ?></textarea>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="order_date">Auftragsdatum</label>
                            <input type="date" id="order_date" name="order_date" value="<?php echo htmlspecialchars($order['order_date'] ?? date('Y-m-d')); ?>">
                        </div>
                        
                        <div class="form-group">
                            <label for="status">Status</label>
                            <select id="status" name="status">
                                <option value="draft" <?php echo ($order['status'] ?? '') === 'draft' ? 'selected' : ''; ?>>Entwurf</option>
                                <option value="confirmed" <?php echo ($order['status'] ?? '') === 'confirmed' ? 'selected' : ''; ?>>Beauftragt</option>
                                <option value="in_progress" <?php echo ($order['status'] ?? '') === 'in_progress' ? 'selected' : ''; ?>>In Ausführung</option>
                                <option value="completed" <?php echo ($order['status'] ?? '') === 'completed' ? 'selected' : ''; ?>>Abgeschlossen</option>
                                <option value="cancelled" <?php echo ($order['status'] ?? '') === 'cancelled' ? 'selected' : ''; ?>>Storniert</option>
                            </select>
                        </div>
                    </div>
                </div>
                
                <!-- Einstellungen -->
                <div class="form-section">
                    <h3>Einstellungen</h3>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="discount_percent">Rabatt (%)</label>
                            <input <?php echo document_items_decimal_input_attrs([
                                'id' => 'discount_percent',
                                'name' => 'discount_percent',
                                'value' => format_locale_decimal_input($order['discount_percent'] ?? 0, 2),
                            ]); ?>>
                        </div>
                        
                        <div class="form-group" style="flex: 0 0 250px;">
                            <label for="tax_rate">MwSt.-Satz <span class="hint">(Standard: <?php echo $defaultTaxRate; ?>%)</span></label>
                            <select id="tax_rate" name="tax_rate" onchange="calculateTotals(); checkZeroTaxNotice();">
                                <?php foreach ($taxRates as $tax): ?>
                                    <option value="<?php echo $tax['rate']; ?>" <?php echo ($order['tax_rate'] ?? $defaultTaxRate) == $tax['rate'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($tax['name']); ?> (<?php echo $tax['rate']; ?>%)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <div id="zero-tax-notice" style="display: <?php echo ($order['tax_rate'] ?? $defaultTaxRate) == 0 ? 'block' : 'none'; ?>; margin-top: 5px;">
                                <p class="hint" style="color: #856404;">⚠ <?php echo htmlspecialchars(Settings::getZeroTaxNotice()); ?></p>
                            </div>
                        </div>

                        <div class="form-group" style="flex: 1; min-width: 220px;">
                            <label for="payment_term_id">Zahlungsbedingungen</label>
                            <select id="payment_term_id" name="payment_term_id">
                                <option value="">—</option>
                                <?php foreach ($paymentTerms as $pt): ?>
                                    <option value="<?php echo (int)$pt['id']; ?>" <?php echo (string)($order['payment_term_id'] ?? $defaultPaymentTermId) === (string)$pt['id'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($pt['name']); ?>
                                        <?php if (!empty($pt['discount_days']) && !empty($pt['discount_percent'])): ?>
                                            (Skonto: <?php echo (int)$pt['discount_days']; ?> T. <?php echo htmlspecialchars($pt['discount_percent']); ?>%)
                                        <?php endif; ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                </div>
            </div>
            
            <?php
            ob_start();
            ?>
                <div class="totals-section" style="margin-top: 20px; text-align: right;">
                    <div class="form-row" style="justify-content: flex-end;">
                        <div class="form-group" style="flex: 0 0 200px;">
                            <label>Zwischensumme</label>
                            <input <?php echo document_items_decimal_input_attrs([
                                'id' => 'subtotal',
                                'value' => format_locale_decimal_input($order['subtotal'] ?? 0, 2),
                                'readonly' => true,
                            ]); ?>>
                        </div>
                    </div>
                    <div class="form-row" style="justify-content: flex-end;">
                        <div class="form-group" style="flex: 0 0 200px;">
                            <label>Rabatt</label>
                            <input <?php echo document_items_decimal_input_attrs([
                                'id' => 'discount_amount',
                                'value' => format_locale_decimal_input($order['discount_amount'] ?? 0, 2),
                                'readonly' => true,
                            ]); ?>>
                        </div>
                    </div>
                    <div class="form-row" style="justify-content: flex-end;">
                        <div class="form-group" style="flex: 0 0 200px;">
                            <label>MwSt.</label>
                            <input <?php echo document_items_decimal_input_attrs([
                                'id' => 'tax_amount',
                                'value' => format_locale_decimal_input($order['tax_amount'] ?? 0, 2),
                                'readonly' => true,
                            ]); ?>>
                        </div>
                    </div>
                    <div class="form-row" style="justify-content: flex-end;">
                        <div class="form-group" style="flex: 0 0 200px;">
                            <label><strong>Gesamtsumme</strong></label>
                            <input <?php echo document_items_decimal_input_attrs([
                                'id' => 'total_amount',
                                'value' => format_locale_decimal_input($order['total_amount'] ?? 0, 2),
                                'readonly' => true,
                                'style' => 'font-weight: bold;',
                            ]); ?>>
                        </div>
                    </div>
                </div>
            <?php
            $docItemsFooterHtml = ob_get_clean();
            $docItemsSectionClass = 'form-section full-width';
            $docItemsTitle = 'Positionen';
            $docItemsDocumentType = 'order';
            $docItemsDocumentId = $orderId;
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
        <div id="calc-modal" class="modal-overlay" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.72);z-index:3000;align-items:center;justify-content:center;padding:24px;box-sizing:border-box;">
            <div id="calc-modal-panel" class="modal" style="background:#fff;opacity:1;position:fixed;left:calc(50% - 380px);top:80px;width:min(920px,92vw);height:min(78vh,760px);max-width:none;resize:both;overflow:auto;box-shadow:0 12px 32px rgba(0,0,0,.35);border-radius:12px;padding:18px 20px;font-family:Arial,sans-serif;color:#1f2937;">
                <div id="calc-modal-handle" style="cursor:move;padding:10px 12px;margin:-18px -20px 14px -20px;background:#f3f4f6;border-bottom:1px solid #e5e7eb;font-weight:700;border-radius:12px 12px 0 0;">Kalkulation / Marge</div>
                <h3>Kalkulation / Marge</h3>
                <p class="hint">EK je Position eingeben. Die Marge aktualisiert sich live.</p>
                <div style="max-height:50vh; overflow:auto; border:1px solid #e5e7eb; border-radius:10px;">
                    <table class="data-table" id="calc-table" style="margin:0; width:100%; border-collapse:separate; border-spacing:0;">
                        <thead><tr><th style="position:sticky;top:0;background:#f8fafc;">Pos.</th><th style="position:sticky;top:0;background:#f8fafc;">Beschreibung</th><th style="position:sticky;top:0;background:#f8fafc;">Verkauf</th><th style="position:sticky;top:0;background:#f8fafc;">EK</th><th style="position:sticky;top:0;background:#f8fafc;">Marge</th><th style="position:sticky;top:0;background:#f8fafc;">Marge %</th></tr></thead>
                        <tbody></tbody>
                    </table>
                </div>
                <div style="display:grid;grid-template-columns:repeat(4,minmax(120px,1fr));gap:12px;margin-top:12px;">
                    <div style="background:#f8fafc;border:1px solid #e5e7eb;border-radius:10px;padding:10px;"><strong>Verkauf gesamt</strong><div id="calc-sales" style="margin-top:4px;font-weight:700;">0,00 €</div></div>
                    <div style="background:#f8fafc;border:1px solid #e5e7eb;border-radius:10px;padding:10px;"><strong>EK gesamt</strong><div id="calc-cost" style="margin-top:4px;font-weight:700;">0,00 €</div></div>
                    <div style="background:#ecfdf5;border:1px solid #bbf7d0;border-radius:10px;padding:10px;"><strong>Marge gesamt</strong><div id="calc-margin" style="margin-top:4px;font-weight:700;color:#065f46;">0,00 €</div></div>
                    <div style="background:#eef2ff;border:1px solid #c7d2fe;border-radius:10px;padding:10px;"><strong>Marge %</strong><div id="calc-margin-pct" style="margin-top:4px;font-weight:700;color:#3730a3;">0,00 %</div></div>
                </div>
                <div id="calc-offer-subtotal-hint" class="hint calc-hint" style="margin-top:10px;"></div>
                <div class="modal-actions">
                    <?php include __DIR__ . '/../../templates/partials/calc_modal_actions.php'; ?>
                </div>
            </div>
        </div>
    </main>
    
    <?php include __DIR__ . '/../../templates/partials/document_items_modals.php'; ?>
    <?php include __DIR__ . '/../../templates/partials/document_form_modals.php'; ?>

    <?php include __DIR__ . '/../../templates/footer.php'; ?>

    <?php
    $documentFormConfig = [
        'customerSearchEndpoint' => '../customers/customer_search.php',
        'customerCreateEndpoint' => '../customers/create_customer_ajax.php',
    ];
    include __DIR__ . '/../../templates/partials/document_form_assets.php';
    $documentItemsConfig = [
        'articleSearchEndpoint' => '../offers/article_search.php',
        'articlePurchasePricesEndpoint' => '../offers/article_purchase_prices.php',
        'unitCreateEndpoint' => '../settings/create_unit.php',
        'defaultTaxRate' => (string)$defaultTaxRate,
        'defaultUnit' => ArticleUnit::getDefaultCode(),
    ];
    include __DIR__ . '/../../templates/partials/document_items_assets.php';
    ?>

    <script>
    /* Auftragsspezifisch */
    function formatDesc(command, value = null) {
        document.execCommand(command, false, value);
    }
    </script>
</body>
</html>


