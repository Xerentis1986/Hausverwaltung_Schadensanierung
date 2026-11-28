<?php
/**
 * Rechnung Formular
 * CRM & ERP System
 */

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/invoice.class.php';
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

$invoiceId = $_GET['id'] ?? null;
$invoice = [];
$items = [];
$isEdit = false;

if ($invoiceId) {
    $invoice = Invoice::getById($invoiceId);
    if ($invoice) {
        $items = Invoice::getItems($invoiceId);
        $isEdit = true;
        if (($invoice['status'] ?? '') === 'cancelled') {
            nav_redirect('view.php?id=' . (int)$invoiceId);
        }
    }
}

$fkImportPath = __DIR__ . '/../addons/fenster_konfigurator/includes/DocumentImport.php';
if (is_file($fkImportPath)) {
    require_once $fkImportPath;
    $items = FensterKonfiguratorDocumentImport::applyPending($items, 'invoice', $invoiceId ?? null);
}
require_once __DIR__ . '/../../includes/document_items_helpers.php';
require_once __DIR__ . '/../../includes/nav_return.php';
$items = document_items_enrich_purchase_prices($items);

$customers = Customer::getAll([], 1000, 0);
$users = Auth::getFilterUsers();
$error = '';

// Standardwerte und Dropdown-Daten aus Einstellungen
$taxRates = Settings::getTaxRatesForDropdown();
$paymentTerms = Settings::getPaymentTermsForDropdown();
$defaultTaxRate = Settings::getDefaultTaxRate();
$defaultPaymentTermId = null;
foreach ($paymentTerms as $pt) {
    if ($pt['is_default']) {
        $defaultPaymentTermId = $pt['id'];
        break;
    }
}

// Bei neuer Rechnung: Standardwerte setzen
if (!$isEdit) {
    if (empty($invoice['tax_rate'])) {
        $invoice['tax_rate'] = $defaultTaxRate;
    }
    if (empty($invoice['invoice_date'])) {
        $invoice['invoice_date'] = date('Y-m-d');
    }
    if (empty($invoice['due_date'])) {
        $invoice['due_date'] = Settings::calculateDueDateByTermId($invoice['invoice_date'], $defaultPaymentTermId);
    }
    if (empty($invoice['payment_term_id'])) {
        $invoice['payment_term_id'] = $defaultPaymentTermId;
    }
    if (isset($_GET['customer_id'])) {
        $invoice['customer_id'] = $_GET['customer_id'];
    }
    if (isset($_GET['project_id'])) {
        $invoice['project_id'] = $_GET['project_id'];
    }
    if (empty($invoice['user_id']) && !empty($_SESSION['user_id'])) {
        $invoice['user_id'] = (int)$_SESSION['user_id'];
    }
}

$projects = Project::getProjectsForSelect((int) ($invoice['project_id'] ?? 0) ?: null);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = $_POST;
    $nullIfEmpty = function($value) {
        return (isset($value) && $value !== '') ? $value : null;
    };
    $data['user_id'] = $nullIfEmpty($data['user_id'] ?? $_SESSION['user_id'] ?? null);
    
    // Leere Datumsfelder in NULL umwandeln
    $data['invoice_date'] = $nullIfEmpty($data['invoice_date'] ?? null);
    $data['due_date'] = $nullIfEmpty($data['due_date'] ?? null);
    $data['service_period_from'] = $nullIfEmpty($data['service_period_from'] ?? null);
    $data['service_period_to'] = $nullIfEmpty($data['service_period_to'] ?? null);
    document_items_normalize_document_data($data);
    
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
            $result = Invoice::update($invoiceId, $data, $items);
            if ($result['success']) {
                nav_redirect_after_save('view.php', (int)$invoiceId, 'index.php', 'Rechnung aktualisiert', true);
            } else {
                $error = $result['message'];
            }
        } else {
            $result = Invoice::create($data, $items);
            if ($result['success']) {
                $newId = (int)($result['invoice_id'] ?? 0);
                nav_redirect_after_save('view.php', $newId > 0 ? $newId : null, 'index.php', 'Rechnung erstellt', false);
            } else {
                $error = $result['message'];
            }
        }
    } catch (Exception $e) {
        $error = 'Fehler: ' . $e->getMessage();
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
    <title><?php echo $isEdit ? 'Rechnung bearbeiten' : 'Neue Rechnung'; ?> - CRM & ERP</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <link rel="stylesheet" href="../../assets/css/document_items.css">
    <link rel="stylesheet" href="../../assets/css/document_form.css">
    <style>
        .article-list-modal-table { width: 100%; border-collapse: collapse; margin-top: 8px; }
        .article-list-modal-table th, .article-list-modal-table td { padding: 8px; border-bottom: 1px solid #eee; text-align: left; }
        .article-list-modal-table th { background: #f8fafc; }
        .totals-section { margin-top: 20px; text-align: right; }
    </style>
</head>
<body>
    <?php include __DIR__ . '/../../templates/header.php'; ?>
    <?php include __DIR__ . '/../../templates/navigation.php'; ?>
    
    <main class="main-content">
        <div class="page-header">
            <h1><?php echo $isEdit ? 'Rechnung bearbeiten' : 'Neue Rechnung'; ?></h1>
            <div>
                <button type="button" class="btn btn-info" onclick="openCalcModal()">🧮 Kalkulation</button>
                <?php if ($isEdit): ?>
                    <a href="print.php?id=<?php echo (int)$invoiceId; ?>" class="<?php echo ui_action_btn_class('print', false); ?>" target="_blank" rel="noopener noreferrer"><?php echo ui_action_btn('print'); ?></a>
                    <a href="../documents/pdf.php?type=invoice&id=<?php echo (int)$invoiceId; ?>" class="<?php echo ui_action_btn_class('pdf', false); ?>" target="_blank" rel="noopener noreferrer"><?php echo ui_action_btn('pdf'); ?></a>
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
        
        <form method="POST" class="form-container" id="invoice-form">
            <?php echo nav_return_hidden_input(); ?>
            <?php if ($isEdit): ?>
                <?php if (!empty($invoice['order_id'])): ?>
                    <input type="hidden" name="order_id" value="<?php echo (int)$invoice['order_id']; ?>">
                <?php endif; ?>
                <?php if (!empty($invoice['invoice_type'])): ?>
                    <input type="hidden" name="invoice_type" value="<?php echo htmlspecialchars($invoice['invoice_type']); ?>">
                <?php endif; ?>
                <?php if (!empty($invoice['partial_invoice_number'])): ?>
                    <input type="hidden" name="partial_invoice_number" value="<?php echo (int)$invoice['partial_invoice_number']; ?>">
                <?php endif; ?>
                <?php if (!empty($invoice['reference_invoice_id'])): ?>
                    <input type="hidden" name="reference_invoice_id" value="<?php echo (int)$invoice['reference_invoice_id']; ?>">
                <?php endif; ?>
            <?php endif; ?>
            <div class="form-sections">
                <div class="form-section">
                    <h3>Basisdaten</h3>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="invoice_number">Rechnungsnummer</label>
                            <input type="text" id="invoice_number" name="invoice_number" maxlength="20" value="<?php echo htmlspecialchars($invoice['invoice_number'] ?? ''); ?>" placeholder="Leer lassen = automatisch">
                            <small class="hint">Manuell änderbar (max. 20 Zeichen). Leer lassen für automatische Entwurfs- bzw. Rechnungsnummer.</small>
                        </div>
                        
                        <div class="form-group">
                            <label for="status">Status</label>
                            <select id="status" name="status">
                                <option value="draft" <?php echo ($invoice['status'] ?? '') === 'draft' ? 'selected' : ''; ?>>Entwurf</option>
                                <option value="sent" <?php echo ($invoice['status'] ?? '') === 'sent' ? 'selected' : ''; ?>>Versendet</option>
                                <option value="paid" <?php echo ($invoice['status'] ?? '') === 'paid' ? 'selected' : ''; ?>>Bezahlt</option>
                            </select>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <?php
                        $entity = $invoice;
                        include __DIR__ . '/../../templates/partials/document_customer_field.php';
                        ?>
                        
                        <?php
                        $entity = $invoice;
                        include __DIR__ . '/../../templates/partials/document_project_field.php';
                        ?>

                        <?php
                        $entity = $invoice;
                        include __DIR__ . '/../../templates/partials/document_bearbeiter_field.php';
                        ?>
                    </div>

                    <?php
                    $entity = $invoice;
                    $documentAddressesUrl = '../customers/document_addresses.php';
                    include __DIR__ . '/../../templates/partials/document_address_fields.php';
                    ?>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="invoice_date">Rechnungsdatum</label>
                            <input type="date" id="invoice_date" name="invoice_date" required value="<?php echo htmlspecialchars($invoice['invoice_date'] ?? date('Y-m-d')); ?>" onchange="updateDueDate()">
                            <small class="hint">Frei wählbar – wird auf Rechnung und PDF übernommen.</small>
                        </div>

                        <div class="form-group" style="flex: 2;">
                            <label for="payment_term_id">Zahlungsbedingungen</label>
                            <select id="payment_term_id" name="payment_term_id" onchange="updateDueDate()">
                                <?php foreach ($paymentTerms as $pt): ?>
                                    <option value="<?php echo $pt['id']; ?>" data-days="<?php echo $pt['days']; ?>" <?php echo ($invoice['payment_term_id'] ?? $defaultPaymentTermId) == $pt['id'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($pt['name']); ?>
                                        <?php if ($pt['discount_days'] > 0 && $pt['discount_percent'] > 0): ?>
                                            (Skonto: <?php echo $pt['discount_days']; ?> Tage <?php echo $pt['discount_percent']; ?>%)
                                        <?php endif; ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-group">
                            <label for="due_date">Fällig am</label>
                            <input type="date" id="due_date" name="due_date" value="<?php echo htmlspecialchars($invoice['due_date'] ?? Settings::calculateDueDateByTermId()); ?>">
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="service_period_from">Leistungszeitraum von</label>
                            <input type="date" id="service_period_from" name="service_period_from" value="<?php echo htmlspecialchars($invoice['service_period_from'] ?? ''); ?>">
                        </div>
                        
                        <div class="form-group">
                            <label for="service_period_to">Leistungszeitraum bis</label>
                            <input type="date" id="service_period_to" name="service_period_to" value="<?php echo htmlspecialchars($invoice['service_period_to'] ?? ''); ?>">
                        </div>
                    </div>
                    
                <div class="form-group">
                    <label for="title">Titel</label>
                    <input type="text" id="title" name="title" value="<?php echo htmlspecialchars($invoice['title'] ?? ''); ?>">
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
                    <textarea id="description" name="description" rows="3" style="display:none;"><?php echo htmlspecialchars($invoice['description'] ?? ''); ?></textarea>
                </div>
                </div>
                
                <div class="form-section">
                    <h3>Einstellungen</h3>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="discount_percent">Rabatt (%)</label>
                            <input <?php echo document_items_decimal_input_attrs([
                                'id' => 'discount_percent',
                                'name' => 'discount_percent',
                                'value' => format_locale_decimal_input($invoice['discount_percent'] ?? 0, 2),
                            ]); ?>>
                        </div>

                        <div class="form-group" style="flex: 0 0 250px;">
                            <label for="tax_rate">MwSt.-Satz <span class="hint">(Standard: <?php echo $defaultTaxRate; ?>%)</span></label>
                            <select id="tax_rate" name="tax_rate" onchange="calculateTotals(); checkZeroTaxNotice();">
                                <?php foreach ($taxRates as $tax): ?>
                                    <option value="<?php echo $tax['rate']; ?>" <?php echo ($invoice['tax_rate'] ?? $defaultTaxRate) == $tax['rate'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($tax['name']); ?> (<?php echo $tax['rate']; ?>%)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <div id="zero-tax-notice" style="display: <?php echo ($invoice['tax_rate'] ?? $defaultTaxRate) == 0 ? 'block' : 'none'; ?>; margin-top: 5px;">
                                <p class="hint" style="color: #856404;">⚠ <?php echo htmlspecialchars(Settings::getZeroTaxNotice()); ?></p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <?php
            ob_start();
            ?>
                <div class="totals-section">
                    <div class="form-row" style="justify-content: flex-end;">
                        <div class="form-group" style="flex: 0 0 200px;">
                            <label>Zwischensumme</label>
                            <input <?php echo document_items_decimal_input_attrs([
                                'id' => 'subtotal',
                                'name' => 'subtotal',
                                'value' => format_locale_decimal_input($invoice['subtotal'] ?? 0, 2),
                                'readonly' => true,
                            ]); ?>>
                        </div>
                    </div>
                    <div class="form-row" style="justify-content: flex-end;">
                        <div class="form-group" style="flex: 0 0 200px;">
                            <label>Rabatt</label>
                            <input <?php echo document_items_decimal_input_attrs([
                                'id' => 'discount_amount',
                                'name' => 'discount_amount',
                                'value' => format_locale_decimal_input($invoice['discount_amount'] ?? 0, 2),
                                'readonly' => true,
                            ]); ?>>
                        </div>
                    </div>
                    <div class="form-row" style="justify-content: flex-end;">
                        <div class="form-group" style="flex: 0 0 200px;">
                            <label>MwSt.</label>
                            <input <?php echo document_items_decimal_input_attrs([
                                'id' => 'tax_amount',
                                'name' => 'tax_amount',
                                'value' => format_locale_decimal_input($invoice['tax_amount'] ?? 0, 2),
                                'readonly' => true,
                            ]); ?>>
                        </div>
                    </div>
                    <div class="form-row" style="justify-content: flex-end;">
                        <div class="form-group" style="flex: 0 0 200px;">
                            <label><strong>Gesamtsumme</strong></label>
                            <input <?php echo document_items_decimal_input_attrs([
                                'id' => 'total_amount',
                                'name' => 'total_amount',
                                'value' => format_locale_decimal_input($invoice['total_amount'] ?? 0, 2),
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
            $docItemsDocumentType = 'invoice';
            $docItemsDocumentId = $invoiceId ?? null;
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
    /* Rechnungsspezifisch */
    function updateDueDate() {
        const invoiceDate = document.getElementById('invoice_date').value;
        const paymentTermSelect = document.getElementById('payment_term_id');
        const dueDateInput = document.getElementById('due_date');
        if (!invoiceDate || !paymentTermSelect || !dueDateInput) return;
        const selectedOption = paymentTermSelect.options[paymentTermSelect.selectedIndex];
        const days = parseInt(selectedOption.dataset.days) || 0;
        const date = new Date(invoiceDate);
        date.setDate(date.getDate() + days);
        dueDateInput.value = date.toISOString().split('T')[0];
    }

    document.addEventListener('DOMContentLoaded', function() {
        const invoiceDate = document.getElementById('invoice_date');
        const paymentTermSelect = document.getElementById('payment_term_id');
        if (invoiceDate) invoiceDate.addEventListener('change', updateDueDate);
        if (paymentTermSelect) paymentTermSelect.addEventListener('change', updateDueDate);
        const rawDescription = document.getElementById('description');
        const descriptionEditor = document.getElementById('description_editor');
        if (descriptionEditor && rawDescription) {
            descriptionEditor.innerHTML = rawDescription.value || '';
        }
        const form = document.getElementById('invoice-form');
        if (form && descriptionEditor && rawDescription) {
            form.addEventListener('submit', function () {
                rawDescription.value = descriptionEditor.innerHTML;
            });
        }
    });

    function formatDesc(command, value = null) {
        document.execCommand(command, false, value);
    }
    </script>
</body>
</html>


