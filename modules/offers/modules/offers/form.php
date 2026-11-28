<?php
/**
 * Angebot Formular (Erstellen/Bearbeiten) - Verbesserte Version
 * CRM & ERP System
 */

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/offer.class.php';
require_once __DIR__ . '/../customers/customer.class.php';
require_once __DIR__ . '/../settings/settings.class.php';
require_once __DIR__ . '/../projects/project.class.php';
require_once __DIR__ . '/../../../../includes/document_items_helpers.php';
document_items_load_modal_data();

try {
    initDatabase();
} catch (Exception $e) {
    die('<h2>Datenbank-Fehler</h2><p>' . htmlspecialchars($e->getMessage()) . '</p><p><a href="../../update_database.php">Datenbank aktualisieren</a></p>');
}
Auth::requireLogin();

$offerId = $_GET['id'] ?? null;
$offer = [];
$items = [];
$isEdit = false;

if ($offerId) {
    $offer = Offer::getById($offerId);
    if (!$offer) {
        header('Location: index.php?error=Angebot nicht gefunden');
        exit;
    }
    $items = Offer::getItems($offerId);
    $isEdit = true;
}

$customers = Customer::getAll([], 1000, 0);
$users = Auth::getFilterUsers();
$projects = Project::getProjectsForSelect();
$articleCategories = db()->fetchAll("SELECT id, name FROM article_categories ORDER BY name");
$articleSuppliers = db()->fetchAll("SELECT id, company_name FROM suppliers WHERE is_active = 1 ORDER BY company_name");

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
$defaultOfferValidityDays = Settings::getDefaultOfferValidityDays();

// Bei neuem Angebot: Standard-Steuersatz setzen
if (!$isEdit && empty($offer['tax_rate'])) {
    $offer['tax_rate'] = $defaultTaxRate;
}
if (!$isEdit && empty($offer['payment_term_id']) && $defaultPaymentTermId) {
    $offer['payment_term_id'] = $defaultPaymentTermId;
}
if (!$isEdit && empty($offer['valid_until'])) {
    // Nur vorbelegen, wenn Nutzer nichts eingetragen hat
    $offer['valid_until'] = Settings::calculateOfferValidUntil(date('Y-m-d'), $defaultOfferValidityDays);
}

if (!$isEdit) {
    if (isset($_GET['customer_id'])) {
        $offer['customer_id'] = $_GET['customer_id'];
    }
    if (isset($_GET['project_id'])) {
        $offer['project_id'] = $_GET['project_id'];
    }
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = $_POST;
    $data['user_id'] = $_SESSION['user_id'];
    
    $nullIfEmpty = function($value) {
        return (isset($value) && $value !== '') ? $value : null;
    };
    $data['valid_until'] = $nullIfEmpty($data['valid_until'] ?? null);
    
    $items = [];
    if (!empty($_POST['items'])) {
        foreach ($_POST['items'] as $item) {
            if (!empty($item['description'])) {
                $itemType = $item['item_type'] ?? 'normal';
                $quantity = floatval($item['quantity'] ?? 1);
                $outlinePosition = isset($item['outline_position']) && $item['outline_position'] !== '' ? intval($item['outline_position']) : null;
                
                if (in_array($itemType, ['info', 'title', 'subtitle', 'group'], true)) {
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
    }
    
    try {
        if ($isEdit) {
            $result = Offer::update($offerId, $data, $items);
        } else {
            $result = Offer::create($data, $items);
        }
        
        if ($result['success']) {
            header('Location: index.php?success=' . urlencode($isEdit ? 'Angebot aktualisiert' : 'Angebot erstellt'));
            exit;
        } else {
            $error = $result['message'];
        }
    } catch (Exception $e) {
        $error = 'Fehler: ' . $e->getMessage();
    }
}

if (empty($items)) {
    $items = [
        ['position' => 1, 'item_type' => 'normal', 'description' => '', 'quantity' => 1, 'unit' => 'Stk', 'unit_price' => 0, 'discount_percent' => 0, 'discount_amount' => 0, 'total_price' => 0]
    ];
}

?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $isEdit ? 'Angebot bearbeiten' : 'Neues Angebot'; ?> - CRM & ERP System</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <style>
        /* Artikel-Suche Styles */
        .article-search-container { position: relative; flex: 1; min-width: 250px; }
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
        
        /* Form Styles */
        .form-section { background: #f8f9fa; padding: 20px; border-radius: 8px; margin-bottom: 20px; }
        .form-section h3 { margin-top: 0; color: #333; border-bottom: 2px solid #007bff; padding-bottom: 10px; }
        .form-row { display: flex; gap: 15px; margin-bottom: 15px; flex-wrap: wrap; }
        .form-group { flex: 1; min-width: 150px; }
        .form-group label { display: block; margin-bottom: 5px; font-weight: 500; color: #555; }
        .form-group label .required { color: #dc3545; }
        .form-group label .hint { color: #666; font-weight: normal; font-size: 0.85em; }
        .form-group input, .form-group select, .form-group textarea {
            width: 100%; padding: 8px 12px; border: 1px solid #ddd; border-radius: 4px; font-size: 14px;
        }
        .form-group input:focus, .form-group select:focus, .form-group textarea:focus {
            border-color: #007bff; outline: none; box-shadow: 0 0 0 2px rgba(0,123,255,0.25);
        }
        .form-group input[readonly] { background: #e9ecef; }
        
        /* Positions-Tabelle */
        .positions-header {
            display: grid; grid-template-columns: 28px 50px 60px 140px 1fr 80px 70px 100px 70px 70px 100px 40px;
            gap: 8px; padding: 10px; background: #007bff; color: white;
            font-weight: bold; font-size: 0.85em; border-radius: 4px 4px 0 0;
        }
        .item-row { 
            display: grid; grid-template-columns: 28px 50px 60px 140px 1fr 80px 70px 100px 70px 70px 100px 40px;
            gap: 8px; padding: 8px; background: white; border-bottom: 1px solid #ddd;
            align-items: start;
        }
        .item-row input, .item-row textarea, .item-row select {
            width: 100%; padding: 6px 8px; border: 1px solid #ddd; border-radius: 4px;
        }
        .item-row textarea { min-height: 60px; resize: vertical; }
        .item-row .item-position { text-align: center; font-weight: bold; }
        .item-row .item-outline { text-align: center; }
        .item-row .item-type-select { font-size: 0.85em; }
        .item-row .btn-danger { padding: 6px 10px; }
        .item-row.is-info { background: #e9f5ff; }
        .item-row.is-optional { background: #fff8e1; }
        .item-row.is-alternative { background: #fdf5e6; }
        .item-row.is-title { background: #eef2ff; }
        .item-row.is-subtitle { background: #f1f5f9; }
        .item-row.is-group { background: #ecfdf5; }
        .row-move-controls { display:flex; flex-direction:column; gap:2px; align-items:center; justify-content:center; }
        .move-btn { border:1px solid #cbd5e1; background:#f8fafc; color:#1e293b; border-radius:4px; padding:0 4px; line-height:1; height:16px; font-size:10px; cursor:pointer; }
        .move-btn:hover { background:#e2e8f0; }
        .drag-handle { cursor: grab; user-select: none; display:flex; align-items:center; justify-content:center; height: 16px; color:#334155; font-weight: 700; font-size: 11px; }
        .drag-handle:active { cursor: grabbing; }
        
        /* Summen */
        .totals-section { 
            background: #f8f9fa; padding: 20px; border-radius: 8px; margin-top: 20px;
            display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 15px;
        }
        .totals-section .form-group { text-align: right; }
        .totals-section .form-group label { font-size: 0.9em; color: #666; }
        .totals-section .form-group input { font-weight: bold; text-align: right; }
        .totals-section .form-group.total input { font-size: 1.2em; color: #28a745; }
        
        /* Modal */
        .modal-overlay {
            display: none; position: fixed; top: 0; left: 0; right: 0; bottom: 0;
            background: rgba(0,0,0,0.5); z-index: 2000; justify-content: center; align-items: center;
        }
        .modal-overlay.active { display: flex; }
        .modal {
            background: white; padding: 30px; border-radius: 8px; width: 90%; max-width: 500px;
            max-height: 90vh; overflow-y: auto;
        }
        .modal h3 { margin-top: 0; }
        .modal-actions { margin-top: 20px; display: flex; gap: 10px; justify-content: flex-end; }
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
            <h1><?php echo $isEdit ? 'Angebot bearbeiten' : 'Neues Angebot'; ?></h1>
            <div>
                <button type="button" class="btn btn-info" onclick="openCalcModal()">🧮 Kalkulation</button>
                <?php if ($isEdit): ?>
                    <a href="../documents/pdf.php?type=offer&id=<?php echo $offerId; ?>" class="<?php echo ui_action_btn_class('preview', false); ?>" target="_blank" rel="noopener noreferrer"><?php echo ui_action_btn('preview'); ?></a>
                    <a href="../documents/pdf.php?type=offer&id=<?php echo $offerId; ?>" class="<?php echo ui_action_btn_class('pdf', false); ?>" target="_blank" rel="noopener noreferrer"><?php echo ui_action_btn('pdf'); ?></a>
                <?php endif; ?>
                <a href="index.php" class="btn btn-secondary">← Zurück</a>
            </div>
        </div>
        
        <?php if ($error): ?>
            <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>
        
        <form method="POST" action="" id="offer-form">
            
            <!-- KOPFDATEN -->
            <div class="form-section">
                <h3>📋 Kopfdaten</h3>
                
                <div class="form-row">
                    <div class="form-group" style="flex: 0 0 200px;">
                        <label for="offer_number">Angebotsnummer</label>
                        <input type="text" id="offer_number" name="offer_number" 
                               value="<?php echo htmlspecialchars($offer['offer_number'] ?? ''); ?>" 
                               placeholder="Wird automatisch vergeben">
                    </div>
                    
                    <div class="form-group" style="flex: 0 0 200px;">
                        <label for="status">Status <span class="required">*</span></label>
                        <select id="status" name="status" required>
                            <option value="draft" <?php echo ($offer['status'] ?? '') === 'draft' ? 'selected' : ''; ?>>Entwurf</option>
                            <option value="sent" <?php echo ($offer['status'] ?? '') === 'sent' ? 'selected' : ''; ?>>Versendet</option>
                            <option value="accepted" <?php echo ($offer['status'] ?? '') === 'accepted' ? 'selected' : ''; ?>>Angenommen</option>
                            <option value="rejected" <?php echo ($offer['status'] ?? '') === 'rejected' ? 'selected' : ''; ?>>Abgelehnt</option>
                            <option value="expired" <?php echo ($offer['status'] ?? '') === 'expired' ? 'selected' : ''; ?>>Abgelaufen</option>
                        </select>
                    </div>
                    
                    <div class="form-group" style="flex: 0 0 200px;">
                        <label for="valid_until">Gültig bis</label>
                        <input type="date" id="valid_until" name="valid_until" 
                               value="<?php echo htmlspecialchars($offer['valid_until'] ?? ''); ?>">
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="customer_id">Kunde <span class="required">*</span></label>
                        <select id="customer_id" name="customer_id" required>
                            <option value="">- Kunde auswählen -</option>
                            <?php foreach ($customers as $customer): ?>
                                <option value="<?php echo $customer['id']; ?>" <?php echo ($offer['customer_id'] ?? '') == $customer['id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($customer['company_name'] ?? trim($customer['first_name'] . ' ' . $customer['last_name'])); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label for="project_id">Projekt (optional)</label>
                        <select id="project_id" name="project_id">
                            <option value="">- Projekt auswählen -</option>
                            <?php foreach ($projects as $project): ?>
                                <option value="<?php echo $project['id']; ?>" <?php echo ($offer['project_id'] ?? '') == $project['id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($project['project_number'] . ' - ' . $project['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label for="assigned_to">Bearbeiter</label>
                        <select id="assigned_to" name="user_id">
                            <option value="">- Bearbeiter auswählen -</option>
                            <?php foreach ($users as $user): ?>
                                <option value="<?php echo $user['id']; ?>" <?php echo ($offer['user_id'] ?? '') == $user['id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($user['last_name'] . ', ' . $user['first_name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="title">Projekt / Titel <span class="hint">(z.B. "Heizungsmodernisierung Musterstraße")</span></label>
                        <input type="text" id="title" name="title" 
                               value="<?php echo htmlspecialchars($offer['title'] ?? ''); ?>"
                               placeholder="Kurze Bezeichnung des Projekts">
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="description_editor">Leistungsbeschreibung <span class="hint">(mit Formatierung, wird vor den Positionen gedruckt)</span></label>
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
                        <textarea id="description" name="description" rows="3" style="display:none;"><?php echo htmlspecialchars($offer['description'] ?? ''); ?></textarea>
                    </div>
                </div>
            </div>
            
            <!-- POSITIONEN -->
            <div class="form-section">
                <h3>📦 Positionen</h3>
                <p class="hint" style="margin-bottom: 15px;">
                    💡 Tipp: In Angeboten können Sie Positions-Typen (Normal, Titel/Überschrift, Optional, Alternativ, Info) verwenden. Nur 'Normal' geht in die Summe.
                </p>
                
                <div class="positions-header">
                    <div></div>
                    <div>Pos.</div>
                    <div>Glied.</div>
                    <div>Typ</div>
                    <div>Artikel / Beschreibung</div>
                    <div>Menge</div>
                    <div>Einheit</div>
                    <div>Preis</div>
                    <div>Rab.%</div>
                    <div>Rab.€</div>
                    <div>Gesamt</div>
                    <div></div>
                </div>
                
                <div id="items-container" data-custom-items="1">
                    <?php foreach ($items as $index => $item): ?>
                        <div class="item-row <?php echo 'is-' . htmlspecialchars($item['item_type'] ?? 'normal'); ?>" data-index="<?php echo $index; ?>">
                            <div class="row-move-controls">
                                <button type="button" class="move-btn move-up" title="Nach oben">▲</button>
                                <div class="drag-handle" draggable="true" title="Ziehen zum Verschieben">⋮⋮</div>
                                <button type="button" class="move-btn move-down" title="Nach unten">▼</button>
                            </div>
                            <input type="number" name="items[<?php echo $index; ?>][position]" 
                                   value="<?php echo in_array(($item['item_type'] ?? 'normal'), ['title', 'subtitle'], true) ? '' : (int)$item['position']; ?>" class="item-position" readonly>

                            <input type="number" name="items[<?php echo $index; ?>][outline_position]"
                                   value="<?php echo htmlspecialchars($item['outline_position'] ?? ''); ?>" class="item-outline" min="1" step="1" placeholder="—">
                            
                            <select name="items[<?php echo $index; ?>][item_type]" class="item-type-select">
                                <option value="normal" <?php echo ($item['item_type'] ?? '') == 'normal' ? 'selected' : ''; ?>>Normal</option>
                                <option value="group" <?php echo ($item['item_type'] ?? '') == 'group' ? 'selected' : ''; ?>>Gliederungsposition</option>
                                <option value="title" <?php echo ($item['item_type'] ?? '') == 'title' ? 'selected' : ''; ?>>Titel</option>
                                <option value="subtitle" <?php echo ($item['item_type'] ?? '') == 'subtitle' ? 'selected' : ''; ?>>Zwischenüberschrift</option>
                                <option value="alternative" <?php echo ($item['item_type'] ?? '') == 'alternative' ? 'selected' : ''; ?>>Alternativ</option>
                                <option value="optional" <?php echo ($item['item_type'] ?? '') == 'optional' ? 'selected' : ''; ?>>Optional</option>
                                <option value="info" <?php echo ($item['item_type'] ?? '') == 'info' ? 'selected' : ''; ?>>Info</option>
                            </select>

                            <div class="article-search-container">
                                <textarea name="items[<?php echo $index; ?>][description]" rows="2" 
                                          class="article-search" placeholder="Artikel suchen oder Beschreibung eingeben..." 
                                          required><?php echo htmlspecialchars($item['description']); ?></textarea>
                                <div class="article-suggestions"></div>
                            </div>
                            
                            <input type="number" name="items[<?php echo $index; ?>][quantity]" 
                                   value="<?php echo $item['quantity']; ?>" step="0.01" class="item-quantity" required>
                            
                            <?php document_items_render_unit_field('items[' . (int)$index . '][unit]', (string)($item['unit'] ?? $defaultArticleUnit), ($item['item_type'] ?? '') === 'group', $defaultArticleUnit); ?>
                            
                            <input type="number" name="items[<?php echo $index; ?>][unit_price]" 
                                   value="<?php echo $item['unit_price']; ?>" step="0.01" class="item-unit-price" <?php echo ($item['item_type'] ?? '') == 'info' ? 'readonly' : ''; ?> required>
                            
                            <input type="number" name="items[<?php echo $index; ?>][discount_percent]" 
                                   value="<?php echo $item['discount_percent']; ?>" step="0.01" class="item-discount-percent" placeholder="%">
                            
                            <input type="number" name="items[<?php echo $index; ?>][discount_amount]" 
                                   value="<?php echo $item['discount_amount'] ?? 0; ?>" step="0.01" class="item-discount-amount" placeholder="€">
                            
                            <input type="number" name="items[<?php echo $index; ?>][total_price]" 
                                   value="<?php echo $item['total_price']; ?>" step="0.01" class="item-total" readonly>
                            
                            <button type="button" class="btn btn-sm btn-danger remove-item">×</button>
                        </div>
                    <?php endforeach; ?>
                </div>
                
                <button type="button" id="add-item-row" class="btn btn-secondary" style="margin-top: 15px;">
                    + Position hinzufügen
                </button>
                <button type="button" class="btn btn-info" style="margin-top: 15px;" onclick="openArticleListModal()">📚 Artikelliste</button>
            </div>
            
            <!-- RABATT & STEUER -->
            <div class="form-section">
                <h3>💰 Rabatt & Steuer</h3>
                <div class="form-row">
                    <div class="form-group" style="flex: 0 0 200px;">
                        <label for="discount_percent">Rabatt auf Gesamtsumme (%)</label>
                        <input type="number" id="discount_percent" name="discount_percent" 
                               value="<?php echo htmlspecialchars($offer['discount_percent'] ?? '0'); ?>" 
                               step="0.01" min="0" max="100">
                    </div>
                    
                    <div class="form-group" style="flex: 0 0 250px;">
                        <label for="tax_rate">MwSt.-Satz <span class="hint">(Standard: <?php echo $defaultTaxRate; ?>%)</span></label>
                        <select id="tax_rate" name="tax_rate" onchange="calculateTotals(); checkZeroTaxNotice();">
                            <?php foreach ($taxRates as $tax): ?>
                                <option value="<?php echo $tax['rate']; ?>" <?php echo ($offer['tax_rate'] ?? $defaultTaxRate) == $tax['rate'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($tax['name']); ?> (<?php echo $tax['rate']; ?>%)
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div id="zero-tax-notice" style="display: <?php echo ($offer['tax_rate'] ?? $defaultTaxRate) == 0 ? 'block' : 'none'; ?>; margin-top: 5px;">
                            <p class="hint" style="color: #856404;">⚠ <?php echo htmlspecialchars(Settings::getZeroTaxNotice()); ?></p>
                        </div>
                    </div>

                    <div class="form-group" style="flex: 1; min-width: 220px;">
                        <label for="payment_term_id">Zahlungsbedingungen</label>
                        <select id="payment_term_id" name="payment_term_id">
                            <option value="">—</option>
                            <?php foreach ($paymentTerms as $pt): ?>
                                <option value="<?php echo (int)$pt['id']; ?>" <?php echo (string)($offer['payment_term_id'] ?? $defaultPaymentTermId) === (string)$pt['id'] ? 'selected' : ''; ?>>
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
            
            <!-- SUMMEN -->
            <div class="form-section">
                <h3>📊 Summen</h3>
                <div class="totals-section">
                    <div class="form-group">
                        <label for="subtotal">Nettosumme (Positionen)</label>
                        <input type="number" id="subtotal" name="subtotal" 
                               value="<?php echo $offer['subtotal'] ?? '0'; ?>" step="0.01" readonly>
                    </div>
                    <div class="form-group">
                        <label for="discount_amount">Rabatt (€)</label>
                        <input type="number" id="discount_amount" name="discount_amount" 
                               value="<?php echo $offer['discount_amount'] ?? '0'; ?>" step="0.01" readonly>
                    </div>
                    <div class="form-group">
                        <label for="tax_amount">MwSt. (€)</label>
                        <input type="number" id="tax_amount" name="tax_amount" 
                               value="<?php echo $offer['tax_amount'] ?? '0'; ?>" step="0.01" readonly>
                    </div>
                    <div class="form-group total">
                        <label for="total_amount"><strong>GESAMTSUMME</strong></label>
                        <input type="number" id="total_amount" name="total_amount" 
                               value="<?php echo $offer['total_amount'] ?? '0'; ?>" step="0.01" readonly>
                    </div>
                </div>
            </div>
            
            <!-- NOTIZEN -->
            <div class="form-section">
                <h3>📝 Notizen</h3>
                <div class="form-row">
                    <div class="form-group">
                        <label for="notes">Öffentliche Notizen <span class="hint">(werden im Angebot gedruckt)</span></label>
                        <textarea id="notes" name="notes" rows="3" 
                                  placeholder="Zahlungsbedingungen, Lieferzeit, etc."><?php echo htmlspecialchars($offer['notes'] ?? ''); ?></textarea>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label for="internal_notes">Interne Notizen <span class="hint">(nur intern sichtbar)</span></label>
                        <textarea id="internal_notes" name="internal_notes" rows="3" 
                                  placeholder="Interne Hinweise, Telefonate, etc."><?php echo htmlspecialchars($offer['internal_notes'] ?? ''); ?></textarea>
                    </div>
                </div>
            </div>
            
            <div class="form-actions" style="margin-top: 30px;">
                <button type="submit" class="btn btn-primary btn-lg">💾 Angebot speichern</button>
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
    
    <!-- Modal: Neuer Artikel -->
    <div class="modal-overlay" id="new-article-modal">
        <div class="modal" style="max-width: 900px;">
            <h3>➕ Neuen Artikel anlegen</h3>
            <p>Artikel direkt mit den wichtigsten Stammdaten erfassen.</p>

            <div class="form-row">
                <div class="form-group" style="flex: 1;">
                    <label for="new-article-name">Bezeichnung *</label>
                    <input type="text" id="new-article-name" required>
                </div>
                <div class="form-group" style="flex: 0 0 220px;">
                    <label for="new-article-number">Artikelnummer</label>
                    <input type="text" id="new-article-number" placeholder="Leer = automatisch">
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="new-article-description">Beschreibung</label>
                    <textarea id="new-article-description" rows="2"></textarea>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group" style="flex: 0 0 180px;">
                    <label for="new-article-unit">Einheit</label>
                    <input type="text" id="new-article-unit" value="Stk">
                </div>
                <div class="form-group" style="flex: 0 0 180px;">
                    <label for="new-article-tax-rate">MwSt. (%)</label>
                    <input type="number" id="new-article-tax-rate" step="0.01" value="<?php echo htmlspecialchars((string)$defaultTaxRate); ?>">
                </div>
                <div class="form-group">
                    <label for="new-article-category">Kategorie</label>
                    <select id="new-article-category">
                        <option value="">— keine —</option>
                        <?php foreach ($articleCategories as $cat): ?>
                            <option value="<?php echo (int)$cat['id']; ?>"><?php echo htmlspecialchars($cat['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="new-article-supplier">Lieferant</label>
                    <select id="new-article-supplier">
                        <option value="">— keiner —</option>
                        <?php foreach ($articleSuppliers as $sup): ?>
                            <option value="<?php echo (int)$sup['id']; ?>"><?php echo htmlspecialchars($sup['company_name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group" style="flex: 0 0 220px;">
                    <label for="new-article-barcode">EAN / GTIN</label>
                    <input type="text" id="new-article-barcode" placeholder="z. B. 4006381333931">
                </div>
                <div class="form-group" style="flex: 0 0 240px;">
                    <label for="new-article-supplier-number">Lieferanten-Artikelnr.</label>
                    <input type="text" id="new-article-supplier-number">
                </div>
                <div class="form-group">
                    <label for="new-article-storage-location">Lagerort</label>
                    <input type="text" id="new-article-storage-location" placeholder="z. B. Regal A3">
                </div>
            </div>

            <div class="form-row">
                <div class="form-group" style="flex: 0 0 180px;">
                    <label for="new-article-purchase-price">Einkaufspreis (€)</label>
                    <input type="number" id="new-article-purchase-price" step="0.01" value="0">
                </div>
                <div class="form-group" style="flex: 0 0 180px;">
                    <label for="new-article-price">Verkaufspreis (€) *</label>
                    <input type="number" id="new-article-price" step="0.01" value="0">
                </div>
                <div class="form-group" style="flex: 0 0 180px;">
                    <label for="new-article-cost-price">Kostenpreis (€)</label>
                    <input type="number" id="new-article-cost-price" step="0.01" value="0">
                </div>
                <div class="form-group" style="flex: 0 0 180px;">
                    <label for="new-article-stock">Startbestand</label>
                    <input type="number" id="new-article-stock" step="0.01" value="0">
                </div>
            </div>
            <div class="form-row">
                <div class="form-group" style="flex: 0 0 180px;">
                    <label for="new-article-min-stock">Mindestbestand</label>
                    <input type="number" id="new-article-min-stock" step="0.01" value="0">
                </div>
                <div class="form-group" style="flex: 0 0 180px;">
                    <label for="new-article-reorder-point">Meldebestand</label>
                    <input type="number" id="new-article-reorder-point" step="0.01" value="0">
                </div>
                <div class="form-group" style="flex: 0 0 180px;">
                    <label for="new-article-max-stock">Höchstbestand</label>
                    <input type="number" id="new-article-max-stock" step="0.01" value="0">
                </div>
                <div class="form-group" style="display:flex;align-items:end;">
                    <label><input type="checkbox" id="new-article-is-service"> Dienstleistung (kein Lagerartikel)</label>
                </div>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label for="new-article-notes">Notiz</label>
                    <textarea id="new-article-notes" rows="2"></textarea>
                </div>
            </div>

            <div class="modal-actions">
                <button type="button" class="btn btn-secondary" onclick="closeModal()">Abbrechen</button>
                <button type="button" class="btn btn-primary" onclick="createNewArticle()">Artikel anlegen</button>
            </div>
        </div>
    </div>
    <div class="modal-overlay" id="article-list-modal">
        <div class="modal" style="max-width: 900px;">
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
            <div class="modal-actions">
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
    // Artikel kommen serverseitig per Live-Suche (skalierbar auf große Artikelmengen)
    const articleSearchEndpoint = 'article_search.php';
    const articleCreateEndpoint = 'create_article.php';
    const articleSearchCache = new Map();
    let articleSearchDebounceTimer = null;
    let articleSearchAbortController = null;
    let articleListOffset = 0;
    let articleListHasMore = false;
    let currentRow = null;
    let pendingArticleName = '';
    
    // Formatierung
    function formatNumber(num, decimals = 2) {
        return parseFloat(num).toFixed(decimals);
    }
    
    // Zeilenberechnung
    function calculateRow(row) {
        const typeSelect = row.querySelector('.item-type-select').value;
        const nonPriced = (typeSelect === 'info' || typeSelect === 'title' || typeSelect === 'subtitle' || typeSelect === 'group');

        const unitPriceEl = row.querySelector('.item-unit-price');
        const qtyEl = row.querySelector('.item-quantity');
        const unitEl = row.querySelector('.item-unit');
        const discPctEl = row.querySelector('.item-discount-percent');
        const discAmtEl = row.querySelector('.item-discount-amount');
        const outlineEl = row.querySelector('.item-outline');

        if (unitPriceEl) unitPriceEl.readOnly = nonPriced;
        if (discPctEl) discPctEl.readOnly = nonPriced;
        if (discAmtEl) discAmtEl.readOnly = nonPriced;
        if (typeSelect === 'group') {
            if (qtyEl) qtyEl.readOnly = true;
            if (unitEl) unitEl.readOnly = true;
            if (outlineEl) { outlineEl.value = ''; outlineEl.readOnly = true; }
        } else {
            if (qtyEl) qtyEl.readOnly = false;
            if (unitEl) unitEl.readOnly = false;
            if (outlineEl) outlineEl.readOnly = false;
        }
        
        let quantity = parseFloat(row.querySelector('.item-quantity').value) || 0;
        let unitPrice = parseFloat(row.querySelector('.item-unit-price').value) || 0;
        let discountPercent = parseFloat(row.querySelector('.item-discount-percent')?.value) || 0;
        let discountAmount = parseFloat(row.querySelector('.item-discount-amount')?.value) || 0;
        
        // Non-priced items force 0 visually
        if (nonPriced) {
            row.querySelector('.item-unit-price').value = 0;
            row.querySelector('.item-discount-percent').value = 0;
            row.querySelector('.item-discount-amount').value = 0;
            unitPrice = 0;
            discountPercent = 0;
            discountAmount = 0;
        }

        const subtotal = quantity * unitPrice;
        const percentDiscount = subtotal * (discountPercent / 100);
        const total = subtotal - percentDiscount - discountAmount;
        
        row.querySelector('.item-total').value = formatNumber(Math.max(0, total));
        
        // Style feedback
        row.className = 'item-row is-' + typeSelect;
        
        calculateTotals();
    }
    
    // Gesamtberechnung
    function calculateTotals() {
        let subtotal = 0;
        document.querySelectorAll('.item-row').forEach(row => {
            const typeSelect = row.querySelector('.item-type-select').value;
            // Only normal types boost the total price!
            if (typeSelect === 'normal') {
                subtotal += parseFloat(row.querySelector('.item-total').value) || 0;
            }
        });
        
        const discountPercent = parseFloat(document.getElementById('discount_percent').value) || 0;
        const taxRate = parseFloat(document.getElementById('tax_rate').value) || 0;
        
        const discountAmount = subtotal * (discountPercent / 100);
        const subtotalAfterDiscount = subtotal - discountAmount;
        const taxAmount = subtotalAfterDiscount * (taxRate / 100);
        const totalAmount = subtotalAfterDiscount + taxAmount;
        
        document.getElementById('subtotal').value = formatNumber(subtotal);
        document.getElementById('discount_amount').value = formatNumber(discountAmount);
        document.getElementById('tax_amount').value = formatNumber(taxAmount);
        document.getElementById('total_amount').value = formatNumber(totalAmount);

        recalcOutlineSums();
    }

    function recalcOutlineSums() {
        const sums = {};
        document.querySelectorAll('.item-row').forEach(row => {
            const type = row.querySelector('.item-type-select').value;
            if (type !== 'normal') return;
            const outline = (row.querySelector('.item-outline')?.value || '').trim();
            if (!outline) return;
            const v = parseFloat(row.querySelector('.item-total')?.value) || 0;
            sums[outline] = (sums[outline] || 0) + v;
        });

        document.querySelectorAll('.item-row').forEach(row => {
            const type = row.querySelector('.item-type-select').value;
            if (type !== 'group') return;
            const key = (row.querySelector('.item-position')?.value || '').trim();
            const val = sums[key] || 0;
            const totalEl = row.querySelector('.item-total');
            if (totalEl) totalEl.value = formatNumber(val);
        });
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

    // Artikelsuche (serverseitig + debounce)
    function setupArticleSearch(row) {
        const searchInput = row.querySelector('.article-search');
        const suggestions = row.querySelector('.article-suggestions');
        
        searchInput.addEventListener('input', function() {
            const rawQuery = this.value;
            const query = rawQuery.trim();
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
                            <div class="article-suggestion" data-id="${a.id}" data-name="${a.name}" data-price="${a.effective_price}" data-unit="${a.unit}">
                                <div>
                                    <div class="article-name">${a.name}</div>
                                    <div class="article-number">${a.article_number}</div>
                                </div>
                                <div class="article-price">${formatNumber(a.effective_price)} € ${parseFloat(a.datanorm_surcharge || 0) > 0 ? `<small>(inkl. Z: +${formatNumber(a.datanorm_surcharge)})</small>` : ''}</div>
                            </div>
                        `).join('');
                        suggestions.style.display = 'block';
                    } else {
                        const safeQuery = query.replace(/\\/g, '\\\\').replace(/'/g, "\\'").replace(/"/g, '&quot;');
                        suggestions.innerHTML = `
                            <div class="no-results">Kein Artikel gefunden</div>
                            <div class="new-article-btn" onclick="openNewArticleModal('${safeQuery}', this)">+ "${query}" als neuen Artikel anlegen</div>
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
        
        // Klick auf Vorschlag
        suggestions.addEventListener('click', function(e) {
            const suggestion = e.target.closest('.article-suggestion');
            if (suggestion) {
                searchInput.value = suggestion.dataset.name;
                row.querySelector('.item-unit-price').value = suggestion.dataset.price;
                if (window.UnitFields) {
                    window.UnitFields.setValue(row, suggestion.dataset.unit || defaultDocumentUnit);
                } else {
                    const unitEl = row.querySelector('.item-unit');
                    if (unitEl) unitEl.value = suggestion.dataset.unit;
                }
                suggestions.style.display = 'none';
                calculateRow(row);
            }
        });
        
        // Schließen bei Klick außerhalb
        document.addEventListener('click', function(e) {
            if (!searchInput.contains(e.target) && !suggestions.contains(e.target)) {
                suggestions.style.display = 'none';
            }
        });
    }
    
    // Neuer Artikel Modal
    function openNewArticleModal(name, element) {
        pendingArticleName = (name || '').trim();
        currentRow = element.closest('.item-row');
        document.getElementById('new-article-name').value = pendingArticleName;
        document.getElementById('new-article-description').value = '';
        document.getElementById('new-article-number').value = '';
        document.getElementById('new-article-unit').value = 'Stk';
        document.getElementById('new-article-barcode').value = '';
        document.getElementById('new-article-supplier-number').value = '';
        document.getElementById('new-article-storage-location').value = '';
        document.getElementById('new-article-purchase-price').value = '0';
        document.getElementById('new-article-price').value = '0';
        document.getElementById('new-article-cost-price').value = '0';
        document.getElementById('new-article-stock').value = '0';
        document.getElementById('new-article-min-stock').value = '0';
        document.getElementById('new-article-reorder-point').value = '0';
        document.getElementById('new-article-max-stock').value = '0';
        document.getElementById('new-article-is-service').checked = false;
        document.getElementById('new-article-notes').value = '';
        document.getElementById('new-article-category').value = '';
        document.getElementById('new-article-supplier').value = '';
        document.getElementById('new-article-tax-rate').value = '<?php echo htmlspecialchars((string)$defaultTaxRate); ?>';
        document.getElementById('new-article-modal').classList.add('active');
    }
    
    function closeModal() {
        document.getElementById('new-article-modal').classList.remove('active');
    }
    
    async function createNewArticle() {
        const name = (document.getElementById('new-article-name').value || '').trim();
        const number = (document.getElementById('new-article-number').value || '').trim();
        const description = (document.getElementById('new-article-description').value || '').trim();
        const unit = (document.getElementById('new-article-unit').value || 'Stk').trim();
        const taxRate = parseFloat(document.getElementById('new-article-tax-rate').value || '0') || 0;
        const purchasePrice = parseFloat(document.getElementById('new-article-purchase-price').value || '0') || 0;
        const sellingPrice = parseFloat(document.getElementById('new-article-price').value || '0') || 0;
        const costPrice = parseFloat(document.getElementById('new-article-cost-price').value || '0') || 0;
        const stockQuantity = parseFloat(document.getElementById('new-article-stock').value || '0') || 0;
        const minStock = parseFloat(document.getElementById('new-article-min-stock').value || '0') || 0;
        const reorderPoint = parseFloat(document.getElementById('new-article-reorder-point').value || '0') || 0;
        const maxStock = parseFloat(document.getElementById('new-article-max-stock').value || '0') || 0;
        const categoryId = document.getElementById('new-article-category').value || '';
        const supplierId = document.getElementById('new-article-supplier').value || '';
        const barcode = (document.getElementById('new-article-barcode').value || '').trim();
        const supplierArticleNumber = (document.getElementById('new-article-supplier-number').value || '').trim();
        const storageLocation = (document.getElementById('new-article-storage-location').value || '').trim();
        const notes = (document.getElementById('new-article-notes').value || '').trim();
        const isService = document.getElementById('new-article-is-service').checked ? '1' : '0';

        if (!name) {
            alert('Bitte eine Bezeichnung eingeben.');
            return;
        }
        if (sellingPrice < 0) {
            alert('Der Verkaufspreis darf nicht negativ sein.');
            return;
        }

        const submitBtn = document.querySelector('#new-article-modal .btn.btn-primary');
        const oldBtnText = submitBtn ? submitBtn.textContent : '';
        if (submitBtn) {
            submitBtn.disabled = true;
            submitBtn.textContent = 'Speichern...';
        }

        try {
            const payload = new URLSearchParams();
            payload.set('name', name);
            payload.set('article_number', number);
            payload.set('description', description);
            payload.set('unit', unit || 'Stk');
            payload.set('tax_rate', String(taxRate));
            payload.set('purchase_price', String(purchasePrice));
            payload.set('selling_price', String(sellingPrice));
            payload.set('cost_price', String(costPrice));
            payload.set('stock_quantity', String(stockQuantity));
            payload.set('min_stock', String(minStock));
            payload.set('reorder_point', String(reorderPoint));
            payload.set('max_stock', String(maxStock));
            payload.set('category_id', categoryId);
            payload.set('supplier_id', supplierId);
            payload.set('barcode', barcode);
            payload.set('supplier_article_number', supplierArticleNumber);
            payload.set('storage_location', storageLocation);
            payload.set('notes', notes);
            payload.set('is_service', isService);

            const response = await fetch(articleCreateEndpoint, {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
                body: payload.toString()
            });
            const result = await response.json();
            if (!response.ok || !result.success) {
                throw new Error(result.message || 'Artikel konnte nicht gespeichert werden.');
            }

            // Aktuelle Zeile füllen
            if (currentRow) {
                currentRow.querySelector('.article-search').value = result.article.name;
                currentRow.querySelector('.item-unit-price').value = result.article.effective_price;
                if (window.UnitFields) {
                    window.UnitFields.setValue(currentRow, result.article.unit || defaultDocumentUnit);
                } else {
                    const unitEl = currentRow.querySelector('.item-unit');
                    if (unitEl) unitEl.value = result.article.unit || 'Stk';
                }
                currentRow.querySelector('.article-suggestions').style.display = 'none';
                calculateRow(currentRow);
            }

            closeModal();
            alert('Artikel wurde erfolgreich angelegt.');
        } catch (err) {
            alert(err.message || 'Artikel konnte nicht angelegt werden.');
        } finally {
            if (submitBtn) {
                submitBtn.disabled = false;
                submitBtn.textContent = oldBtnText || 'Artikel anlegen';
            }
        }
    }

    async function openArticleListModal() {
        document.getElementById('article-list-modal').classList.add('active');
        document.getElementById('article-list-search').focus();
        await ensureArticleCategoriesLoaded();
        loadArticleList();
    }
    function closeArticleListModal() {
        document.getElementById('article-list-modal').classList.remove('active');
    }
    function getTargetRowForArticleInsert() {
        if (currentRow && document.body.contains(currentRow)) {
            return currentRow;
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
            const rowsHtml = matches.map((a, idx) => `
                <tr>
                    <td>${a.article_number || '-'}</td>
                    <td>${a.name || '-'}</td>
                    <td>${a.unit || 'Stk'}</td>
                    <td>${formatNumber(a.effective_price || 0)} €</td>
                    <td><button type="button" class="btn btn-sm btn-primary" data-idx="${idx}">Übernehmen</button></td>
                </tr>
            `).join('');
            const temp = document.createElement('tbody');
            temp.innerHTML = rowsHtml;
            const start = tbody.querySelectorAll('tr').length;
            Array.from(temp.children).forEach((tr, i) => {
                const btn = tr.querySelector('button[data-idx]');
                if (btn) {
                    const item = matches[i];
                    btn.removeAttribute('data-idx');
                    btn.addEventListener('click', function() {
                        const target = getTargetRowForArticleInsert();
                        if (!target) return;
                        fillRowWithArticle(target, item);
                        closeArticleListModal();
                    });
                }
                tbody.appendChild(tr);
            });
        } catch (e) {
            // ignore pagination errors silently
        }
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
            // ignore
        }
    }
    
    function isNonNumberedType(type) {
        return type === 'title' || type === 'subtitle';
    }

    // Neue Position hinzufügen
    function addItemRow() {
        const container = document.getElementById('items-container');
        const newIndex = Date.now();
        
        const newRow = document.createElement('div');
        newRow.className = 'item-row is-normal';
        newRow.dataset.index = newIndex;
        newRow.innerHTML = `
            <div class="row-move-controls">
                <button type="button" class="move-btn move-up" title="Nach oben">▲</button>
                <div class="drag-handle" draggable="true" title="Ziehen zum Verschieben">⋮⋮</div>
                <button type="button" class="move-btn move-down" title="Nach unten">▼</button>
            </div>
            <input type="number" name="items[${newIndex}][position]" value="" class="item-position" readonly>

            <input type="number" name="items[${newIndex}][outline_position]" value="" class="item-outline" min="1" step="1" placeholder="—">
            
            <select name="items[${newIndex}][item_type]" class="item-type-select">
                <option value="normal">Normal</option>
                <option value="group">Gliederungsposition</option>
                <option value="title">Titel</option>
                <option value="subtitle">Zwischenüberschrift</option>
                <option value="alternative">Alternativ</option>
                <option value="optional">Optional</option>
                <option value="info">Info</option>
            </select>

            <div class="article-search-container">
                <textarea name="items[${newIndex}][description]" rows="2" 
                          class="article-search" placeholder="Artikel suchen oder Beschreibung eingeben..." required></textarea>
                <div class="article-suggestions"></div>
            </div>
            
            <input type="number" name="items[${newIndex}][quantity]" value="1" step="0.01" class="item-quantity" required>
            ${window.UnitFields ? window.UnitFields.buildMarkup('items[' + newIndex + '][unit]', defaultDocumentUnit) : '<input type="text" name="items[' + newIndex + '][unit]" value="' + defaultDocumentUnit + '" class="item-unit">'}
            <input type="number" name="items[${newIndex}][unit_price]" value="0" step="0.01" class="item-unit-price" required>
            <input type="number" name="items[${newIndex}][discount_percent]" value="0" step="0.01" class="item-discount-percent" placeholder="%">
            <input type="number" name="items[${newIndex}][discount_amount]" value="0" step="0.01" class="item-discount-amount" placeholder="€">
            <input type="number" name="items[${newIndex}][total_price]" value="0" step="0.01" class="item-total" readonly>
            <button type="button" class="btn btn-sm btn-danger remove-item">×</button>
        `;
        
        container.appendChild(newRow);
        setupRow(newRow);
        updatePositions();
        calculateTotals();
    }
    
    // Zeile einrichten
    function setupRow(row) {
        // Artikelsuche
        setupArticleSearch(row);
        if (window.UnitFields) {
            const unitContainer = row.querySelector('.unit-field-container');
            if (unitContainer) window.UnitFields.initContainer(unitContainer);
        }
        
        // Berechnung
        row.querySelector('.item-type-select').addEventListener('change', () => {
            calculateRow(row);
            updatePositions();
        });
        row.querySelector('.item-quantity').addEventListener('input', () => calculateRow(row));
        row.querySelector('.item-unit-price').addEventListener('input', () => calculateRow(row));
        row.querySelector('.item-discount-percent').addEventListener('input', () => calculateRow(row));
        row.querySelector('.item-discount-amount').addEventListener('input', () => calculateRow(row));
        const outline = row.querySelector('.item-outline');
        if (outline) {
            outline.addEventListener('input', () => recalcOutlineSums());
        }
        
        // Löschen
        row.querySelector('.remove-item').addEventListener('click', function() {
            if (document.querySelectorAll('.item-row').length > 1) {
                row.remove();
                updatePositions();
                calculateTotals();
            } else {
                alert('Mindestens eine Position erforderlich');
            }
        });

        // Manuelles Verschieben (robuster Fallback zu Drag&Drop)
        const upBtn = row.querySelector('.move-up');
        const downBtn = row.querySelector('.move-down');
        if (upBtn) {
            upBtn.addEventListener('click', function () {
                const prev = row.previousElementSibling;
                if (!prev) return;
                row.parentNode.insertBefore(row, prev);
                updatePositions();
                calculateTotals();
            });
        }
        if (downBtn) {
            downBtn.addEventListener('click', function () {
                const next = row.nextElementSibling;
                if (!next) return;
                row.parentNode.insertBefore(next, row);
                updatePositions();
                calculateTotals();
            });
        }

        // Drag & Drop
        const handle = row.querySelector('.drag-handle');
        if (handle) {
            handle.addEventListener('dragstart', (e) => {
                row.classList.add('dragging');
                e.dataTransfer.effectAllowed = 'move';
                e.dataTransfer.setData('text/plain', row.dataset.index || '');
            });
            handle.addEventListener('dragend', () => {
                row.classList.remove('dragging');
                updatePositions();
                calculateTotals();
            });
        }
    }
    
    // Positionen neu nummerieren
    function updatePositions() {
        let runningPosition = 1;
        document.querySelectorAll('.item-row').forEach((row) => {
            const type = row.querySelector('.item-type-select')?.value || 'normal';
            const positionEl = row.querySelector('.item-position');
            if (!positionEl) return;
            if (isNonNumberedType(type)) {
                positionEl.value = '';
            } else {
                positionEl.value = runningPosition;
                runningPosition++;
            }
        });
        recalcOutlineSums();
    }

    function setupDragContainer() {
        const container = document.getElementById('items-container');
        if (!container) return;
        container.addEventListener('dragover', (e) => {
            e.preventDefault();
            const dragging = container.querySelector('.item-row.dragging');
            if (!dragging) return;
            const after = getDragAfterElement(container, e.clientY);
            if (after == null) {
                container.appendChild(dragging);
            } else {
                container.insertBefore(dragging, after);
            }
        });
    }

    function getDragAfterElement(container, y) {
        const draggableElements = [...container.querySelectorAll('.item-row:not(.dragging)')];
        return draggableElements.reduce((closest, child) => {
            const box = child.getBoundingClientRect();
            const offset = y - box.top - box.height / 2;
            if (offset < 0 && offset > closest.offset) {
                return { offset: offset, element: child };
            } else {
                return closest;
            }
        }, { offset: Number.NEGATIVE_INFINITY, element: null }).element;
    }
    
    // Initialisierung
    document.addEventListener('DOMContentLoaded', function() {
        const rawDescription = document.getElementById('description');
        const descriptionEditor = document.getElementById('description_editor');
        if (descriptionEditor && rawDescription) {
            descriptionEditor.innerHTML = rawDescription.value || '';
        }

        // Vorhandene Zeilen einrichten
        document.querySelectorAll('.item-row').forEach(row => setupRow(row));
        setupDragContainer();
        
        // Neuer Artikel Button
        const addBtn = document.getElementById('add-item-row');
        if (addBtn && addBtn.dataset.bound !== '1') {
            addBtn.dataset.bound = '1';
            addBtn.onclick = function (ev) {
                if (ev) {
                    ev.preventDefault();
                    ev.stopPropagation();
                }
                addItemRow();
            };
        }
        
        // Globale Felder
        document.getElementById('discount_percent').addEventListener('input', calculateTotals);
        document.getElementById('tax_rate').addEventListener('input', calculateTotals);
        
        // Initiale Berechnung
        updatePositions();
        calculateTotals();

        const form = document.getElementById('offer-form');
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

    // Zero Tax Notice anzeigen/ausblenden
    function checkZeroTaxNotice() {
        const taxRate = parseFloat(document.getElementById('tax_rate').value) || 0;
        const notice = document.getElementById('zero-tax-notice');
        if (notice) {
            notice.style.display = taxRate === 0 ? 'block' : 'none';
        }
    }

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


