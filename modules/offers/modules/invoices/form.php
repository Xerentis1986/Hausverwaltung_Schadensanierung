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
require_once __DIR__ . '/../customers/customer.class.php';
require_once __DIR__ . '/../settings/settings.class.php';
require_once __DIR__ . '/../projects/project.class.php';
require_once __DIR__ . '/../../../../includes/document_items_helpers.php';
document_items_load_modal_data();

try {
    initDatabase();
} catch (Exception $e) {
    die('<h2>Datenbank-Fehler</h2><p>' . htmlspecialchars($e->getMessage()) . '</p>');
}

Auth::requireLogin();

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
            header('Location: view.php?id=' . (int)$invoiceId);
            exit;
        }
    }
}

$customers = Customer::getAll([], 1000, 0);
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
}

$projects = Project::getProjectsForSelect();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = $_POST;
    $data['user_id'] = $_SESSION['user_id'];
    
    // Leere Datumsfelder in NULL umwandeln
    $nullIfEmpty = function($value) {
        return (isset($value) && $value !== '') ? $value : null;
    };
    $data['invoice_date'] = $nullIfEmpty($data['invoice_date'] ?? null);
    $data['due_date'] = $nullIfEmpty($data['due_date'] ?? null);
    $data['service_period_from'] = $nullIfEmpty($data['service_period_from'] ?? null);
    $data['service_period_to'] = $nullIfEmpty($data['service_period_to'] ?? null);
    
    $items = [];
    if (!empty($_POST['items'])) {
        foreach ($_POST['items'] as $item) {
            if (!empty($item['description'])) {
                $itemType = $item['item_type'] ?? 'normal';
                if (in_array($itemType, ['optional', 'alternative'], true)) {
                    $itemType = 'normal';
                }
                $quantity = floatval($item['quantity'] ?? 1);

                if ($itemType === 'info' || $itemType === 'title') {
                    $unitPrice = 0;
                    $discountPercent = 0;
                    $discountAmount = 0;
                    $total = 0;
                } else {
                    $unitPrice = floatval($item['unit_price'] ?? 0);
                    $discountPercent = floatval($item['discount_percent'] ?? 0);
                    $discountAmount = floatval($item['discount_amount'] ?? 0);
                    $subtotal = $quantity * $unitPrice;
                    $percentDiscount = $subtotal * ($discountPercent / 100);
                    $total = $subtotal - $percentDiscount - $discountAmount;
                }

                $items[] = [
                    'position' => intval($item['position']),
                    'item_type' => $itemType,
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
    }
    
    try {
        if ($isEdit) {
            $result = Invoice::update($invoiceId, $data, $items);
            if ($result['success']) {
                header('Location: index.php?success=Rechnung aktualisiert');
                exit;
            } else {
                $error = $result['message'];
            }
        } else {
            $result = Invoice::create($data, $items);
            if ($result['success']) {
                header('Location: index.php?success=Rechnung erstellt');
                exit;
            } else {
                $error = $result['message'];
            }
        }
    } catch (Exception $e) {
        $error = 'Fehler: ' . $e->getMessage();
    }
}

if (empty($items)) {
    $items = [['position' => 1, 'item_type' => 'normal', 'description' => '', 'quantity' => 1, 'unit' => 'Stk', 'unit_price' => 0, 'discount_percent' => 0, 'discount_amount' => 0, 'total_price' => 0]];
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <title><?php echo $isEdit ? 'Rechnung bearbeiten' : 'Neue Rechnung'; ?> - CRM & ERP</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <style>
        .article-search-container { position: relative; flex: 1; min-width: 200px; }
        .article-search { width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 4px; }
        .article-suggestions {
            position: absolute; top: 100%; left: 0; right: 0; background: white;
            border: 1px solid #ddd; border-top: none; border-radius: 0 0 4px 4px;
            max-height: 200px; overflow-y: auto; z-index: 1000; display: none;
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
        }
        .article-suggestion {
            padding: 10px 12px; cursor: pointer; border-bottom: 1px solid #eee;
            display: flex; justify-content: space-between; align-items: center;
        }
        .article-suggestion:hover { background: #f0f8ff; }
        .article-suggestion .article-name { font-weight: 500; }
        .article-suggestion .article-price { color: #28a745; font-weight: bold; }
        .article-suggestion .article-number { color: #666; font-size: 0.85em; }
        .no-results { padding: 10px; color: #666; font-style: italic; }
        .new-article-btn {
            padding: 10px 12px; background: #28a745; color: white; text-align: center;
            cursor: pointer; border-top: 1px solid #eee;
        }
        .new-article-btn:hover { background: #218838; }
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
            <h1><?php echo $isEdit ? 'Rechnung bearbeiten' : 'Neue Rechnung'; ?></h1>
            <div>
                <button type="button" class="btn btn-info" onclick="openCalcModal()">🧮 Kalkulation</button>
                <?php if ($isEdit): ?>
                    <a href="../documents/pdf.php?type=invoice&id=<?php echo $invoiceId; ?>" class="<?php echo ui_action_btn_class('preview', false); ?>" target="_blank" rel="noopener noreferrer"><?php echo ui_action_btn('preview'); ?></a>
                    <a href="../documents/pdf.php?type=invoice&id=<?php echo $invoiceId; ?>" class="<?php echo ui_action_btn_class('pdf', false); ?>" target="_blank" rel="noopener noreferrer"><?php echo ui_action_btn('pdf'); ?></a>
                <?php endif; ?>
                <a href="index.php" class="btn btn-secondary">← Zurück</a>
            </div>
        </div>
        
        <?php if ($error): ?>
            <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>
        
        <form method="POST" class="form-container" id="invoice-form">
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
                        <div class="form-group">
                            <label for="customer_id">Kunde *</label>
                            <select id="customer_id" name="customer_id" required>
                                <option value="">- Kunde auswählen -</option>
                                <?php foreach ($customers as $c): ?>
                                    <option value="<?php echo $c['id']; ?>" <?php echo ($invoice['customer_id'] ?? '') == $c['id'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($c['company_name'] ?? trim($c['first_name'] . ' ' . $c['last_name'])); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label for="project_id">Projekt (optional)</label>
                            <select id="project_id" name="project_id">
                                <option value="">- Projekt auswählen -</option>
                                <?php foreach ($projects as $project): ?>
                                    <option value="<?php echo $project['id']; ?>" <?php echo ($invoice['project_id'] ?? '') == $project['id'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($project['project_number'] . ' - ' . $project['name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    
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
                            <input type="number" id="discount_percent" name="discount_percent" value="<?php echo htmlspecialchars($invoice['discount_percent'] ?? '0'); ?>" step="0.01">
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
            
            <div class="form-section full-width">
                <h3>Positionen</h3>
                <div id="items-container">
                    <?php foreach ($items as $index => $item): ?>
                        <div class="item-row">
                            <div class="form-row">
                                <div class="form-group" style="flex: 0 0 120px;">
                                    <select name="items[<?php echo $index; ?>][item_type]" class="item-type" onchange="onItemTypeChange(this)">
                                        <option value="normal" <?php echo ($item['item_type'] ?? 'normal') === 'normal' ? 'selected' : ''; ?>>Normal</option>
                                        <option value="title" <?php echo ($item['item_type'] ?? '') === 'title' ? 'selected' : ''; ?>>Titel/Überschrift</option>
                                        <option value="info" <?php echo ($item['item_type'] ?? '') === 'info' ? 'selected' : ''; ?>>Info</option>
                                    </select>
                                </div>
                                <div class="form-group" style="flex: 0 0 50px;">
                                    <input type="number" name="items[<?php echo $index; ?>][position]" value="<?php echo $item['position']; ?>" class="item-position" readonly>
                                </div>
                                <div class="form-group" style="flex: 1;">
                                    <div class="article-search-container">
                                        <textarea name="items[<?php echo $index; ?>][description]" rows="2" class="article-search"
                                            placeholder="Artikel suchen oder Beschreibung eingeben..." required><?php echo htmlspecialchars($item['description']); ?></textarea>
                                        <div class="article-suggestions"></div>
                                    </div>
                                </div>
                                <div class="form-group" style="flex: 0 0 100px;">
                                    <input type="number" name="items[<?php echo $index; ?>][quantity]" value="<?php echo $item['quantity']; ?>" step="0.01" class="item-quantity" required>
                                </div>
                                <div class="form-group" style="flex: 0 0 80px;">
                                    <?php document_items_render_unit_field('items[' . (int)$index . '][unit]', (string)($item['unit'] ?? $defaultArticleUnit), false, $defaultArticleUnit); ?>
                                </div>
                                <div class="form-group" style="flex: 0 0 120px;">
                                    <input type="number" name="items[<?php echo $index; ?>][unit_price]" value="<?php echo $item['unit_price']; ?>" step="0.01" class="item-unit-price" required>
                                </div>
                                <div class="form-group" style="flex: 0 0 70px;">
                                    <input type="number" name="items[<?php echo $index; ?>][discount_percent]" value="<?php echo $item['discount_percent']; ?>" step="0.01" class="item-discount-percent" placeholder="%" onchange="calculateRow(this.closest('.item-row'))">
                                </div>
                                <div class="form-group" style="flex: 0 0 90px;">
                                    <input type="number" name="items[<?php echo $index; ?>][discount_amount]" value="<?php echo $item['discount_amount'] ?? 0; ?>" step="0.01" class="item-discount-amount" placeholder="€" onchange="calculateRow(this.closest('.item-row'))">
                                </div>
                                <div class="form-group" style="flex: 0 0 120px;">
                                    <input type="number" name="items[<?php echo $index; ?>][total_price]" value="<?php echo $item['total_price']; ?>" step="0.01" class="item-total" readonly>
                                </div>
                                <div class="form-group" style="flex: 0 0 40px;">
                                    <button type="button" class="btn btn-sm btn-danger remove-item">×</button>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
                
                <button type="button" id="add-item-row" class="btn btn-secondary">+ Position</button>
                <button type="button" class="btn btn-info" onclick="openArticleListModal()">📚 Artikelliste</button>
                
                <div class="totals-section" style="margin-top: 20px; text-align: right;">
                    <div class="form-row" style="justify-content: flex-end;">
                        <div class="form-group" style="flex: 0 0 200px;">
                            <label>Zwischensumme</label>
                            <input type="number" id="subtotal" name="subtotal" value="<?php echo $invoice['subtotal'] ?? '0'; ?>" step="0.01" readonly>
                        </div>
                    </div>
                    <div class="form-row" style="justify-content: flex-end;">
                        <div class="form-group" style="flex: 0 0 200px;">
                            <label>Rabatt</label>
                            <input type="number" id="discount_amount" name="discount_amount" value="<?php echo $invoice['discount_amount'] ?? '0'; ?>" step="0.01" readonly>
                        </div>
                    </div>
                    <div class="form-row" style="justify-content: flex-end;">
                        <div class="form-group" style="flex: 0 0 200px;">
                            <label>MwSt.</label>
                            <input type="number" id="tax_amount" name="tax_amount" value="<?php echo $invoice['tax_amount'] ?? '0'; ?>" step="0.01" readonly>
                        </div>
                    </div>
                    <div class="form-row" style="justify-content: flex-end;">
                        <div class="form-group" style="flex: 0 0 200px;">
                            <label><strong>Gesamtsumme</strong></label>
                            <input type="number" id="total_amount" name="total_amount" value="<?php echo $invoice['total_amount'] ?? '0'; ?>" step="0.01" readonly style="font-weight: bold;">
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="form-actions">
                <button type="submit" class="btn btn-primary">Speichern</button>
                <a href="index.php" class="btn btn-secondary">Abbrechen</a>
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
                <div class="modal-actions">
                    <button type="button" class="btn btn-secondary" onclick="closeCalcModal()">Schließen</button>
                </div>
            </div>
        </div>
    </main>
    
    <div class="modal-overlay" id="new-article-modal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,0.45);z-index:2000;overflow:auto;">
        <div class="modal" style="background:#fff;padding:20px;border-radius:8px;max-width:420px;margin:10% auto;box-shadow:0 8px 24px rgba(0,0,0,0.2);">
            <h3>Neuen Artikel anlegen</h3>
            <p>Kein Treffer im Artikelstamm. Optional Daten erfassen und Zeile füllen.</p>
            <div class="form-group">
                <label>Artikelname</label>
                <input type="text" id="new-article-name" readonly style="width:100%;">
            </div>
            <div class="form-row" style="display:flex;gap:10px;">
                <div class="form-group" style="flex:1;">
                    <label>Artikelnummer</label>
                    <input type="text" id="new-article-number" placeholder="z. B. ART-001" style="width:100%;">
                </div>
                <div class="form-group" style="flex:1;">
                    <label>Verkaufspreis (€)</label>
                    <input type="number" id="new-article-price" step="0.01" placeholder="0.00" style="width:100%;">
                </div>
            </div>
            <div style="margin-top:15px;display:flex;gap:10px;justify-content:flex-end;">
                <button type="button" class="btn btn-secondary" onclick="closeNewArticleModal()">Abbrechen</button>
                <button type="button" class="btn btn-primary" onclick="applyNewArticleToRow()">Übernehmen</button>
            </div>
        </div>
    </div>
    <div class="modal-overlay" id="article-list-modal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,0.45);z-index:2100;overflow:auto;">
        <div class="modal" style="background:#fff;padding:20px;border-radius:8px;max-width:900px;margin:5% auto;box-shadow:0 8px 24px rgba(0,0,0,0.2);">
            <h3>Artikelliste übernehmen</h3>
            <div class="form-row" style="display:flex;gap:10px;align-items:flex-end;">
                <div class="form-group" style="flex:1;">
                    <label for="article-list-search">Suche</label>
                    <input type="text" id="article-list-search" placeholder="Artikelnummer oder Name eingeben...">
                </div>
                <div class="form-group" style="flex:0 0 260px;">
                    <label for="article-list-category">Kategorie</label>
                    <select id="article-list-category">
                        <option value="0">Alle Kategorien</option>
                    </select>
                </div>
                <button type="button" class="btn btn-secondary" onclick="loadArticleList()">Suchen</button>
            </div>
            <div style="max-height:55vh;overflow:auto;">
                <table class="article-list-modal-table">
                    <thead><tr><th>Nr.</th><th>Artikel</th><th>Einheit</th><th>Preis</th><th></th></tr></thead>
                    <tbody id="article-list-results">
                        <tr><td colspan="5" class="hint">Bitte Suchbegriff eingeben.</td></tr>
                    </tbody>
                </table>
            </div>
            <div id="article-list-more-wrap" style="margin-top:10px;display:none;">
                <button type="button" class="btn btn-secondary" onclick="loadMoreArticleList()">Weitere laden</button>
            </div>
            <div style="margin-top:15px;display:flex;justify-content:flex-end;">
                <button type="button" class="btn btn-secondary" onclick="closeArticleListModal()">Schließen</button>
            </div>
        </div>
    </div>

    <?php include __DIR__ . '/../../templates/footer.php'; ?>
    <?php include __DIR__ . '/../../../../templates/partials/unit_field_modal.php'; ?>
    <?php
    $unitFieldAssetBase = '../../../../assets';
    $unitFieldConfig = ['unitCreateEndpoint' => '../../settings/create_unit.php'];
    include __DIR__ . '/../../../../templates/partials/unit_field_assets.php';
    ?>
    
    <script>
    const defaultDocumentUnit = <?php echo json_encode($defaultArticleUnit, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
    const articleSearchEndpoint = '../offers/article_search.php';
    const articleSearchCache = new Map();
    let articleSearchDebounceTimer = null;
    let articleSearchAbortController = null;
    let articleListOffset = 0;
    let articleListHasMore = false;
    let currentArticleRow = null;
    let pendingArticleName = '';

    function formatNumber(num, decimals) {
        decimals = decimals === undefined ? 2 : decimals;
        return parseFloat(num).toFixed(decimals);
    }

    function onItemTypeChange(el) {
        const row = el.closest('.item-row');
        if (row) calculateRow(row);
        else calculateTotals();
    }

    function calculateRow(row) {
        const typeSelect = row.querySelector('.item-type').value;
        const infoMode = (typeSelect === 'info');

        let quantity = parseFloat(row.querySelector('.item-quantity').value) || 0;
        let unitPrice = parseFloat(row.querySelector('.item-unit-price').value) || 0;
        let discountPercent = parseFloat(row.querySelector('.item-discount-percent')?.value) || 0;
        let discountAmount = parseFloat(row.querySelector('.item-discount-amount')?.value) || 0;

        if (infoMode) {
            row.querySelector('.item-unit-price').value = 0;
            unitPrice = 0;
            discountPercent = 0;
            discountAmount = 0;
        }

        const subtotal = quantity * unitPrice;
        const percentDiscount = subtotal * (discountPercent / 100);
        const total = subtotal - percentDiscount - discountAmount;

        row.querySelector('.item-total').value = formatNumber(Math.max(0, total));
        row.className = 'item-row is-' + typeSelect;

        calculateTotals();
    }

    function calculateTotals() {
        let subtotal = 0;
        document.querySelectorAll('.item-row').forEach(row => {
            const type = row.querySelector('.item-type').value;
            if (type === 'normal') {
                subtotal += parseFloat(row.querySelector('.item-total').value) || 0;
            }
        });

        const discountPercent = parseFloat(document.getElementById('discount_percent').value) || 0;
        const taxRate = parseFloat(document.getElementById('tax_rate').value) || 0;

        const discountAmount = subtotal * (discountPercent / 100);
        const netAmount = subtotal - discountAmount;
        const taxAmount = netAmount * (taxRate / 100);
        const totalAmount = netAmount + taxAmount;

        document.getElementById('subtotal').value = formatNumber(subtotal);
        document.getElementById('discount_amount').value = formatNumber(discountAmount);
        document.getElementById('tax_amount').value = formatNumber(taxAmount);
        document.getElementById('total_amount').value = formatNumber(totalAmount);
    }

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

    function checkZeroTaxNotice() {
        const taxRate = parseFloat(document.getElementById('tax_rate').value) || 0;
        const notice = document.getElementById('zero-tax-notice');
        if (notice) {
            notice.style.display = taxRate === 0 ? 'block' : 'none';
        }
    }

    async function fetchArticleMatches(query, categoryId, includeCategories, offset) {
        const normalizedQuery = (query || '').trim().toLowerCase();
        const safeOffset = offset || 0;
        const key = `${normalizedQuery}|${categoryId || 0}|${includeCategories ? 1 : 0}|${safeOffset}`;
        if (articleSearchCache.has(key)) {
            return articleSearchCache.get(key);
        }

        if (articleSearchAbortController) {
            articleSearchAbortController.abort();
        }
        articleSearchAbortController = new AbortController();

        const response = await fetch(
            `${articleSearchEndpoint}?q=${encodeURIComponent(normalizedQuery)}&category_id=${encodeURIComponent(categoryId || 0)}&limit=200&offset=${safeOffset}&include_categories=${includeCategories ? 1 : 0}`,
            { signal: articleSearchAbortController.signal }
        );
        if (!response.ok) {
            throw new Error('Suche fehlgeschlagen');
        }
        const payload = await response.json();
        const result = {
            articles: Array.isArray(payload.articles) ? payload.articles : [],
            categories: Array.isArray(payload.categories) ? payload.categories : [],
            has_more: !!payload.has_more
        };
        articleSearchCache.set(key, result);
        return result;
    }

    function setupArticleSearch(row) {
        const searchInput = row.querySelector('.article-search');
        const suggestions = row.querySelector('.article-suggestions');
        if (!searchInput || !suggestions) return;

        searchInput.addEventListener('input', function() {
            const query = this.value.toLowerCase();
            if (query.length < 2) {
                suggestions.style.display = 'none';
                return;
            }

            clearTimeout(articleSearchDebounceTimer);
            articleSearchDebounceTimer = setTimeout(async () => {
                try {
                    const payload = await fetchArticleMatches(query, 0, false, 0);
                    const matches = payload.articles;
                    if (matches.length > 0) {
                        suggestions.innerHTML = matches.map(a => `
                            <div class="article-suggestion" data-id="${a.id}" data-name="${String(a.name).replace(/"/g, '&quot;')}" data-price="${a.effective_price}" data-unit="${a.unit || 'Stk'}">
                                <div>
                                    <div class="article-name">${a.name}</div>
                                    <div class="article-number">${a.article_number}</div>
                                </div>
                                <div class="article-price">${formatNumber(a.effective_price)} €</div>
                            </div>
                        `).join('');
                        suggestions.style.display = 'block';
                    } else {
                        const safeQ = String(query).replace(/'/g, "\\'");
                        suggestions.innerHTML = `
                            <div class="no-results">Kein Artikel gefunden</div>
                            <div class="new-article-btn" onclick="openNewArticleModal('${safeQ}', this)">+ "${query}" als neuen Artikel anlegen</div>
                        `;
                        suggestions.style.display = 'block';
                    }
                } catch (error) {
                    if (error.name !== 'AbortError') {
                        suggestions.innerHTML = '<div class="no-results">Suche derzeit nicht verfügbar</div>';
                        suggestions.style.display = 'block';
                    }
                }
            }, 220);
        });

        suggestions.addEventListener('click', function(e) {
            const suggestion = e.target.closest('.article-suggestion');
            if (suggestion) {
                searchInput.value = suggestion.dataset.name;
                row.querySelector('.item-unit-price').value = suggestion.dataset.price;
                if (window.UnitFields) {
                    window.UnitFields.setValue(row, suggestion.dataset.unit || defaultDocumentUnit);
                } else {
                    const unitEl = row.querySelector('.item-unit');
                    if (unitEl) unitEl.value = suggestion.dataset.unit || 'Stk';
                }
                suggestions.style.display = 'none';
                calculateRow(row);
            }
        });
    }

    function closeAllArticleSuggestions(e) {
        if (e && e.target.closest('.article-search-container')) return;
        document.querySelectorAll('.article-suggestions').forEach(function(el) {
            el.style.display = 'none';
        });
    }

    function openNewArticleModal(name, element) {
        pendingArticleName = name;
        currentArticleRow = element.closest('.item-row');
        document.getElementById('new-article-name').value = name;
        document.getElementById('new-article-modal').style.display = 'block';
    }

    function closeNewArticleModal() {
        document.getElementById('new-article-modal').style.display = 'none';
    }

    function applyNewArticleToRow() {
        const name = document.getElementById('new-article-name').value;
        const number = document.getElementById('new-article-number').value;
        const price = document.getElementById('new-article-price').value;

        if (!number || price === '') {
            alert('Bitte Artikelnummer und Preis eingeben');
            return;
        }

        if (currentArticleRow) {
            currentArticleRow.querySelector('.article-search').value = name;
            currentArticleRow.querySelector('.item-unit-price').value = price;
            if (window.UnitFields) {
                window.UnitFields.setValue(currentArticleRow, defaultDocumentUnit);
            } else {
                const unitEl = currentArticleRow.querySelector('.item-unit');
                if (unitEl) unitEl.value = 'Stk';
            }
            currentArticleRow.querySelector('.article-suggestions').style.display = 'none';
            calculateRow(currentArticleRow);
        }

        closeNewArticleModal();
        alert('Zeile wurde befüllt (Artikel ggf. im Artikelstamm vervollständigen).');
    }

    function setupRow(row) {
        setupArticleSearch(row);
        if (window.UnitFields) {
            const unitContainer = row.querySelector('.unit-field-container');
            if (unitContainer) window.UnitFields.initContainer(unitContainer);
        }
        row.querySelector('.item-type').addEventListener('change', () => calculateRow(row));
        row.querySelector('.item-quantity').addEventListener('input', () => calculateRow(row));
        row.querySelector('.item-unit-price').addEventListener('input', () => calculateRow(row));
        row.querySelector('.item-discount-percent').addEventListener('input', () => calculateRow(row));
        row.querySelector('.item-discount-amount').addEventListener('input', () => calculateRow(row));
        row.querySelector('.remove-item').addEventListener('click', function() {
            removeItemRow(this);
        });
    }

    async function openArticleListModal() {
        document.getElementById('article-list-modal').style.display = 'block';
        document.getElementById('article-list-search').focus();
        await ensureArticleCategoriesLoaded();
        loadArticleList();
    }
    function closeArticleListModal() {
        document.getElementById('article-list-modal').style.display = 'none';
    }
    function getTargetRowForArticleInsert() {
        if (currentArticleRow && document.body.contains(currentArticleRow)) {
            return currentArticleRow;
        }
        const active = document.activeElement ? document.activeElement.closest('.item-row') : null;
        if (active) return active;
        const rows = document.querySelectorAll('.item-row');
        return rows.length ? rows[rows.length - 1] : null;
    }
    function fillRowWithArticle(row, article) {
        if (!row || !article) return;
        const desc = row.querySelector('.article-search');
        const price = row.querySelector('.item-unit-price');
        const unit = row.querySelector('.item-unit');
        if (desc) desc.value = article.name || '';
        if (price) price.value = article.effective_price || 0;
        if (window.UnitFields) {
            window.UnitFields.setValue(row, article.unit || defaultDocumentUnit);
        } else if (unit) {
            unit.value = article.unit || 'Stk';
        }
        calculateRow(row);
    }
    async function loadArticleList() {
        const tbody = document.getElementById('article-list-results');
        const query = (document.getElementById('article-list-search').value || '').trim();
        const categoryId = parseInt(document.getElementById('article-list-category').value || '0', 10) || 0;
        tbody.innerHTML = '<tr><td colspan="5" class="hint">Suche läuft...</td></tr>';
        try {
            const payload = await fetchArticleMatches(query, categoryId, false, 0);
            const matches = payload.articles;
            articleListOffset = matches.length;
            articleListHasMore = !!payload.has_more;
            document.getElementById('article-list-more-wrap').style.display = articleListHasMore ? 'block' : 'none';
            if (!matches.length) {
                tbody.innerHTML = '<tr><td colspan="5" class="hint">Keine Artikel gefunden.</td></tr>';
                return;
            }
            tbody.innerHTML = matches.map((a, idx) => `
                <tr>
                    <td>${a.article_number || '-'}</td>
                    <td>${a.name || '-'}</td>
                    <td>${a.unit || 'Stk'}</td>
                    <td>${formatNumber(a.effective_price || 0)} €</td>
                    <td><button type="button" class="btn btn-sm btn-primary" data-idx="${idx}">Übernehmen</button></td>
                </tr>
            `).join('');
            tbody.querySelectorAll('button[data-idx]').forEach(btn => {
                btn.addEventListener('click', function() {
                    const a = matches[parseInt(this.dataset.idx, 10)];
                    const target = getTargetRowForArticleInsert();
                    if (!target) return;
                    fillRowWithArticle(target, a);
                    closeArticleListModal();
                });
            });
        } catch (e) {
            tbody.innerHTML = '<tr><td colspan="5" class="hint">Suche fehlgeschlagen.</td></tr>';
            document.getElementById('article-list-more-wrap').style.display = 'none';
        }
    }
    async function loadMoreArticleList() {
        if (!articleListHasMore) return;
        const tbody = document.getElementById('article-list-results');
        const query = (document.getElementById('article-list-search').value || '').trim();
        const categoryId = parseInt(document.getElementById('article-list-category').value || '0', 10) || 0;
        try {
            const payload = await fetchArticleMatches(query, categoryId, false, articleListOffset);
            const matches = payload.articles || [];
            if (!matches.length) {
                articleListHasMore = false;
                document.getElementById('article-list-more-wrap').style.display = 'none';
                return;
            }
            articleListOffset += matches.length;
            articleListHasMore = !!payload.has_more;
            document.getElementById('article-list-more-wrap').style.display = articleListHasMore ? 'block' : 'none';
            matches.forEach(a => {
                const tr = document.createElement('tr');
                tr.innerHTML = `
                    <td>${a.article_number || '-'}</td>
                    <td>${a.name || '-'}</td>
                    <td>${a.unit || 'Stk'}</td>
                    <td>${formatNumber(a.effective_price || 0)} €</td>
                    <td><button type="button" class="btn btn-sm btn-primary">Übernehmen</button></td>
                `;
                tr.querySelector('button').addEventListener('click', function() {
                    const target = getTargetRowForArticleInsert();
                    if (!target) return;
                    fillRowWithArticle(target, a);
                    closeArticleListModal();
                });
                tbody.appendChild(tr);
            });
        } catch (e) {}
    }
    async function ensureArticleCategoriesLoaded() {
        const select = document.getElementById('article-list-category');
        if (!select || select.dataset.loaded === '1') {
            return;
        }
        try {
            const payload = await fetchArticleMatches('', 0, true, 0);
            const categories = payload.categories || [];
            const current = select.value || '0';
            select.innerHTML = '<option value="0">Alle Kategorien</option>' +
                categories.map(c => `<option value="${c.id}">${c.name}</option>`).join('');
            select.value = current;
            select.dataset.loaded = '1';
        } catch (e) {
            // still usable without categories
        }
    }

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

    function updatePositions() {
        document.querySelectorAll('.item-row').forEach((row, index) => {
            row.querySelector('.item-position').value = index + 1;
        });
    }

    document.getElementById('add-item-row').addEventListener('click', function() {
        const container = document.getElementById('items-container');
        const rowCount = container.querySelectorAll('.item-row').length;
        const newIndex = Date.now();

        const newRow = document.createElement('div');
        newRow.className = 'item-row is-normal';
        newRow.innerHTML = `
            <div class="form-row">
                <div class="form-group" style="flex: 0 0 120px;">
                    <select name="items[${newIndex}][item_type]" class="item-type" onchange="onItemTypeChange(this)">
                        <option value="normal">Normal</option>
                        <option value="title">Titel/Überschrift</option>
                        <option value="info">Info</option>
                    </select>
                </div>
                <div class="form-group" style="flex: 0 0 50px;">
                    <input type="number" name="items[${newIndex}][position]" value="${rowCount + 1}" class="item-position" readonly>
                </div>
                <div class="form-group" style="flex: 1;">
                    <div class="article-search-container">
                        <textarea name="items[${newIndex}][description]" rows="2" class="article-search"
                            placeholder="Artikel suchen oder Beschreibung eingeben..." required></textarea>
                        <div class="article-suggestions"></div>
                    </div>
                </div>
                <div class="form-group" style="flex: 0 0 100px;">
                    <input type="number" name="items[${newIndex}][quantity]" value="1" step="0.01" class="item-quantity" required>
                </div>
                <div class="form-group" style="flex: 0 0 80px;">
                    ${window.UnitFields ? window.UnitFields.buildMarkup('items[' + newIndex + '][unit]', defaultDocumentUnit) : '<input type="text" name="items[' + newIndex + '][unit]" value="' + defaultDocumentUnit + '" class="item-unit">'}
                </div>
                <div class="form-group" style="flex: 0 0 120px;">
                    <input type="number" name="items[${newIndex}][unit_price]" value="0" step="0.01" class="item-unit-price" required>
                </div>
                <div class="form-group" style="flex: 0 0 70px;">
                    <input type="number" name="items[${newIndex}][discount_percent]" value="0" step="0.01" class="item-discount-percent" placeholder="%">
                </div>
                <div class="form-group" style="flex: 0 0 90px;">
                    <input type="number" name="items[${newIndex}][discount_amount]" value="0" step="0.01" class="item-discount-amount" placeholder="€">
                </div>
                <div class="form-group" style="flex: 0 0 120px;">
                    <input type="number" name="items[${newIndex}][total_price]" value="0" step="0.01" class="item-total" readonly>
                </div>
                <div class="form-group" style="flex: 0 0 40px;">
                    <button type="button" class="btn btn-sm btn-danger remove-item">×</button>
                </div>
            </div>
        `;
        container.appendChild(newRow);
        setupRow(newRow);
        calculateTotals();
    });

    document.getElementById('discount_percent').addEventListener('change', calculateTotals);
    document.getElementById('tax_rate').addEventListener('change', calculateTotals);

    document.addEventListener('DOMContentLoaded', function() {
        const rawDescription = document.getElementById('description');
        const descriptionEditor = document.getElementById('description_editor');
        if (descriptionEditor && rawDescription) {
            descriptionEditor.innerHTML = rawDescription.value || '';
        }

        document.addEventListener('click', closeAllArticleSuggestions);
        document.querySelectorAll('.item-row').forEach(row => setupRow(row));
        calculateTotals();

        const form = document.getElementById('invoice-form');
        if (form && descriptionEditor && rawDescription) {
            form.addEventListener('submit', function () {
                rawDescription.value = descriptionEditor.innerHTML;
            });
        }
        const articleSearchInput = document.getElementById('article-list-search');
        if (articleSearchInput) {
            articleSearchInput.addEventListener('keydown', function(ev) {
                if (ev.key === 'Enter') {
                    ev.preventDefault();
                    loadArticleList();
                }
            });
        }
        const articleCategorySelect = document.getElementById('article-list-category');
        if (articleCategorySelect) {
            articleCategorySelect.addEventListener('change', function() {
                loadArticleList();
            });
        }
    });
    function formatDesc(command, value = null) {
        document.execCommand(command, false, value);
    }

    function fmtEUR(v){ return Number(v||0).toLocaleString('de-DE',{minimumFractionDigits:2,maximumFractionDigits:2}) + ' €'; }
    function fmtPct(v){ return Number(v||0).toLocaleString('de-DE',{minimumFractionDigits:2,maximumFractionDigits:2}) + ' %'; }
    let calcModalDragReady = false;
    function makeCalcModalInteractive(){
        if (calcModalDragReady) return;
        const panel = document.getElementById('calc-modal-panel');
        const handle = document.getElementById('calc-modal-handle');
        if (!panel || !handle) return;
        let startX = 0, startY = 0, startLeft = 0, startTop = 0, dragging = false;
        handle.addEventListener('mousedown', (e) => {
            dragging = true;
            startX = e.clientX; startY = e.clientY;
            startLeft = panel.offsetLeft; startTop = panel.offsetTop;
            document.body.style.userSelect = 'none';
        });
        document.addEventListener('mousemove', (e) => {
            if (!dragging) return;
            panel.style.left = `${Math.max(24, startLeft + (e.clientX - startX))}px`;
            panel.style.top = `${Math.max(24, startTop + (e.clientY - startY))}px`;
        });
        document.addEventListener('mouseup', () => { dragging = false; document.body.style.userSelect = ''; });
        calcModalDragReady = true;
    }
    function openCalcModal(){ const m=document.getElementById('calc-modal'); m.style.display='flex'; makeCalcModalInteractive(); renderCalcRows(); recalcCalcTotals(); }
    function closeCalcModal(){ document.getElementById('calc-modal').style.display='none'; }
    function renderCalcRows(){
        const tb = document.querySelector('#calc-table tbody');
        tb.innerHTML = '';
        const rows = Array.from(document.querySelectorAll('.item-row'));
        rows.forEach((row, idx) => {
            const pos = row.querySelector('.item-position')?.value || (idx + 1);
            const desc = row.querySelector('textarea[name*="[description]"]')?.value || '';
            const sales = Number(row.querySelector('.item-total')?.value || 0);
            const tr = document.createElement('tr');
            tr.style.background = idx % 2 ? '#fafafa' : '#ffffff';
            tr.innerHTML = `<td style="padding:8px;">${pos}</td><td style="padding:8px;">${desc.replace(/</g,'&lt;')}</td><td style="padding:8px;">${fmtEUR(sales)}</td>
                <td style="padding:8px;"><input type="number" step="0.01" min="0" value="0" data-sales="${sales}" class="calc-cost-input" style="width:120px;padding:6px 8px;border:1px solid #d1d5db;border-radius:8px;"></td>
                <td class="calc-row-margin">0,00 €</td><td class="calc-row-pct">0,00 %</td>`;
            tb.appendChild(tr);
        });
        tb.querySelectorAll('.calc-cost-input').forEach(i => i.addEventListener('input', recalcCalcTotals));
    }
    function recalcCalcTotals(){
        let salesTotal = 0, costTotal = 0;
        document.querySelectorAll('#calc-table tbody tr').forEach(tr => {
            const inp = tr.querySelector('.calc-cost-input');
            const sales = Number(inp?.dataset.sales || 0);
            const cost = Number(inp?.value || 0);
            const margin = sales - cost;
            const pct = sales > 0 ? (margin / sales) * 100 : 0;
            tr.querySelector('.calc-row-margin').textContent = fmtEUR(margin);
            tr.querySelector('.calc-row-pct').textContent = fmtPct(pct);
            salesTotal += sales; costTotal += cost;
        });
        const marginTotal = salesTotal - costTotal;
        const pctTotal = salesTotal > 0 ? (marginTotal / salesTotal) * 100 : 0;
        document.getElementById('calc-sales').textContent = fmtEUR(salesTotal);
        document.getElementById('calc-cost').textContent = fmtEUR(costTotal);
        document.getElementById('calc-margin').textContent = fmtEUR(marginTotal);
        document.getElementById('calc-margin-pct').textContent = fmtPct(pctTotal);
    }
    </script>
</body>
</html>


