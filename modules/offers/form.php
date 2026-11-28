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
require_once __DIR__ . '/../documents/document_line_items.php';
require_once __DIR__ . '/../customers/customer.class.php';
require_once __DIR__ . '/../settings/settings.class.php';
require_once __DIR__ . '/../settings/article_unit.class.php';
require_once __DIR__ . '/../projects/project.class.php';

try {
    initDatabase();
} catch (Exception $e) {
    die('<h2>Datenbank-Fehler</h2><p>' . htmlspecialchars($e->getMessage()) . '</p><p><a href="../../update_database.php">Datenbank aktualisieren</a></p>');
}
Auth::requireLogin();
require_once __DIR__ . '/../sorglos24/sorglos24.class.php';
Sorglos24::denyFieldPrices();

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

$fkImportPath = __DIR__ . '/../addons/fenster_konfigurator/includes/DocumentImport.php';
if (is_file($fkImportPath)) {
    require_once $fkImportPath;
    $items = FensterKonfiguratorDocumentImport::applyPending($items, 'offer', $offerId);
}
require_once __DIR__ . '/../../includes/document_items_helpers.php';
require_once __DIR__ . '/../../includes/nav_return.php';
$items = document_items_enrich_purchase_prices($items);

$customers = Customer::getAll([], 1000, 0);
$users = Auth::getFilterUsers();
$projects = Project::getProjectsForSelect((int) ($offer['project_id'] ?? 0) ?: null);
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
if (!$isEdit && empty($offer['user_id']) && !empty($_SESSION['user_id'])) {
    $offer['user_id'] = (int)$_SESSION['user_id'];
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
    $nullIfEmpty = function($value) {
        return (isset($value) && $value !== '') ? $value : null;
    };
    $data['user_id'] = $nullIfEmpty($data['user_id'] ?? $_SESSION['user_id'] ?? null);
    $data['valid_until'] = $nullIfEmpty($data['valid_until'] ?? null);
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
            $result = Offer::update($offerId, $data, $items);
        } else {
            $result = Offer::create($data, $items);
        }
        
        if ($result['success']) {
            $newId = $isEdit ? (int)$offerId : (int)($result['offer_id'] ?? 0);
            nav_redirect_after_save('view.php', $newId > 0 ? $newId : null, 'index.php', $isEdit ? 'Angebot aktualisiert' : 'Angebot erstellt', $isEdit);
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
    <link rel="stylesheet" href="../../assets/css/document_items.css">
    <link rel="stylesheet" href="../../assets/css/document_form.css">
    <style>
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
                    <a href="print.php?id=<?php echo (int)$offerId; ?>" class="<?php echo ui_action_btn_class('print', false); ?>" target="_blank" rel="noopener noreferrer"><?php echo ui_action_btn('print'); ?></a>
                    <a href="../documents/pdf.php?type=offer&id=<?php echo (int)$offerId; ?>" class="<?php echo ui_action_btn_class('pdf', false); ?>" target="_blank" rel="noopener noreferrer"><?php echo ui_action_btn('pdf'); ?></a>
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
        
        <form method="POST" action="" id="offer-form">
            <?php echo nav_return_hidden_input(); ?>
            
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
                    <?php
                    $entity = $offer;
                    include __DIR__ . '/../../templates/partials/document_customer_field.php';
                    ?>
                    
                    <?php
                    $entity = $offer;
                    include __DIR__ . '/../../templates/partials/document_project_field.php';
                    ?>
                    
                    <?php
                    $entity = $offer;
                    include __DIR__ . '/../../templates/partials/document_bearbeiter_field.php';
                    ?>
                </div>

                <?php
                $entity = $offer;
                $documentAddressesUrl = '../customers/document_addresses.php';
                include __DIR__ . '/../../templates/partials/document_address_fields.php';
                ?>
                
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
            
            <?php
            $docItemsDocumentType = 'offer';
            $docItemsDocumentId = $offerId;
            $docItemsIncludeArticleId = true;
            $documentItemsConfig = [
                'articleSearchEndpoint' => 'article_search.php',
                'articleCreateEndpoint' => 'create_article.php',
                'defaultTaxRate' => (string)$defaultTaxRate,
            ];
            include __DIR__ . '/../../templates/partials/document_items_section.php';
            ?>
            <!-- RABATT & STEUER -->
            <div class="form-section">
                <h3>💰 Rabatt & Steuer</h3>
                <div class="form-row">
                    <div class="form-group" style="flex: 0 0 200px;">
                        <label for="discount_percent">Rabatt auf Gesamtsumme (%)</label>
                        <input <?php echo document_items_decimal_input_attrs([
                            'id' => 'discount_percent',
                            'name' => 'discount_percent',
                            'value' => format_locale_decimal_input($offer['discount_percent'] ?? 0, 2),
                        ]); ?>>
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
                        <input <?php echo document_items_decimal_input_attrs([
                            'id' => 'subtotal',
                            'name' => 'subtotal',
                            'value' => format_locale_decimal_input($offer['subtotal'] ?? 0, 2),
                            'readonly' => true,
                        ]); ?>>
                    </div>
                    <div class="form-group">
                        <label for="discount_amount">Rabatt (€)</label>
                        <input <?php echo document_items_decimal_input_attrs([
                            'id' => 'discount_amount',
                            'name' => 'discount_amount',
                            'value' => format_locale_decimal_input($offer['discount_amount'] ?? 0, 2),
                            'readonly' => true,
                        ]); ?>>
                    </div>
                    <div class="form-group">
                        <label for="tax_amount">MwSt. (€)</label>
                        <input <?php echo document_items_decimal_input_attrs([
                            'id' => 'tax_amount',
                            'name' => 'tax_amount',
                            'value' => format_locale_decimal_input($offer['tax_amount'] ?? 0, 2),
                            'readonly' => true,
                        ]); ?>>
                    </div>
                    <div class="form-group total">
                        <label for="total_amount"><strong>GESAMTSUMME</strong></label>
                        <input <?php echo document_items_decimal_input_attrs([
                            'id' => 'total_amount',
                            'name' => 'total_amount',
                            'value' => format_locale_decimal_input($offer['total_amount'] ?? 0, 2),
                            'readonly' => true,
                            'style' => 'font-weight: bold;',
                        ]); ?>>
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
                <a href="<?php echo nav_return_href('index.php'); ?>" class="btn btn-secondary">Abbrechen</a>
            </div>
        </form>
        <div id="calc-modal" class="modal-overlay" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.72);z-index:3000;align-items:center;justify-content:center;padding:24px;box-sizing:border-box;">
            <div id="calc-modal-panel" class="modal" style="background:#fff;opacity:1;position:fixed;left:calc(50% - 380px);top:80px;width:min(920px,92vw);height:min(78vh,760px);max-width:none;resize:both;overflow:auto;box-shadow:0 12px 32px rgba(0,0,0,.35);border-radius:12px;padding:18px 20px;font-family:Arial,sans-serif;color:#1f2937;">
                <div id="calc-modal-handle" style="cursor:move;padding:10px 12px;margin:-18px -20px 14px -20px;background:#f3f4f6;border-bottom:1px solid #e5e7eb;font-weight:700;border-radius:12px 12px 0 0;">Kalkulation / Marge</div>
                <h3>Kalkulation / Marge</h3>
                <p class="hint">EK aus Artikelstamm (EK × Menge). Leere EK mit Button nachladen oder manuell anpassen.</p>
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
        'articleSearchEndpoint' => 'article_search.php',
        'articleCreateEndpoint' => 'create_article.php',
        'articlePurchasePricesEndpoint' => 'article_purchase_prices.php',
        'unitSearchEndpoint' => '../settings/unit_search.php',
        'unitCreateEndpoint' => '../settings/create_unit.php',
        'defaultTaxRate' => (string)$defaultTaxRate,
        'defaultUnit' => ArticleUnit::getDefaultCode(),
    ];
    include __DIR__ . '/../../templates/partials/document_items_assets.php';
    ?>
    
    <script>
    /* Angebotsspezifisch */
    document.addEventListener('DOMContentLoaded', function () {
        const rawDescription = document.getElementById('description');
        const descriptionEditor = document.getElementById('description_editor');
        if (descriptionEditor && rawDescription) {
            descriptionEditor.innerHTML = rawDescription.value || '';
        }
        const form = document.getElementById('offer-form');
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


