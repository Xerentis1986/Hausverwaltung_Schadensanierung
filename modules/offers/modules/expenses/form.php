<?php
/**
 * Ausgabe Formular (Erstellen/Bearbeiten) mit OCR
 * CRM & ERP System
 */

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/expense.class.php';
require_once __DIR__ . '/ocr_helper.php';
require_once __DIR__ . '/../settings/settings.class.php';
require_once __DIR__ . '/../projects/project.class.php';

try {
    initDatabase();
} catch (Exception $e) {
    die('<h2>Datenbank-Fehler</h2><p>' . htmlspecialchars($e->getMessage()) . '</p>');
}

Auth::requireLogin();

$expenseId = $_GET['id'] ?? null;
$expense = [];
$isEdit = false;

if ($expenseId) {
    $expense = Expense::getById($expenseId);
    if (!$expense) {
        header('Location: index.php?error=Ausgabe nicht gefunden');
        exit;
    }
    $isEdit = true;
}

if (!$isEdit && !empty($_GET['from_ocr']) && !empty($_SESSION['expense_ocr_pending'])) {
    $p = $_SESSION['expense_ocr_pending'];
    $expense['receipt_path'] = $p['receipt_path'] ?? null;
    if (!empty($p['amount'])) {
        $expense['amount'] = $p['amount'];
    }
    if (!empty($p['expense_date'])) {
        $expense['expense_date'] = $p['expense_date'];
    }
    if (!empty($p['supplier_name'])) {
        $expense['supplier_name'] = $p['supplier_name'];
    }
    if (!empty($p['supplier_vat_id'])) {
        $expense['supplier_vat_id'] = $p['supplier_vat_id'];
    }
    if (!empty($p['receipt_number'])) {
        $expense['receipt_number'] = $p['receipt_number'];
    }
    if (!empty($p['payment_method'])) {
        $expense['payment_method'] = $p['payment_method'];
    }
    if (!empty($p['tax_rate'])) {
        $expense['tax_rate'] = $p['tax_rate'];
    }
    if (!empty($p['tax_amount'])) {
        $expense['tax_amount'] = $p['tax_amount'];
    }
    if (!empty($p['total_amount'])) {
        $expense['total_amount'] = $p['total_amount'];
    }
    $expense['ocr_data'] = $p['ocr_data'] ?? null;
    $expense['ocr_confidence'] = $p['ocr_confidence'] ?? 0;
    if (empty($expense['description'])) {
        $expense['description'] = 'Ausgabe laut Beleg (bitte prüfen)';
    }
}

$projects = Project::getProjectsForSelect();
$categories = Expense::getCategories();
$defaultTaxRate = Settings::getDefaultTaxRate();

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = $_POST;
    $data['user_id'] = $_SESSION['user_id'];
    
    // Beleg hochladen
    if (!empty($_FILES['receipt']['tmp_name'])) {
        $uploadDir = __DIR__ . '/../../uploads/receipts/';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }
        
        $filename = 'receipt_' . time() . '_' . basename($_FILES['receipt']['name']);
        $targetPath = $uploadDir . $filename;
        
        if (move_uploaded_file($_FILES['receipt']['tmp_name'], $targetPath)) {
            $data['receipt_path'] = 'uploads/receipts/' . $filename;
            
            $ocrResult = expense_ocr_scan_file($targetPath);
            if ($ocrResult) {
                $data['ocr_data'] = json_encode($ocrResult);
                $data['ocr_confidence'] = $ocrResult['confidence'] ?? 0;
                if (empty($data['amount']) && !empty($ocrResult['amount'])) {
                    $data['amount'] = $ocrResult['amount'];
                }
                if (empty($data['expense_date']) && !empty($ocrResult['date'])) {
                    $data['expense_date'] = $ocrResult['date'];
                }
                if (empty($data['supplier_name']) && !empty($ocrResult['supplier'])) {
                    $data['supplier_name'] = $ocrResult['supplier'];
                }
                if (empty($data['supplier_vat_id']) && !empty($ocrResult['supplier_vat_id'])) {
                    $data['supplier_vat_id'] = $ocrResult['supplier_vat_id'];
                }
                if (empty($data['receipt_number']) && !empty($ocrResult['receipt_number'])) {
                    $data['receipt_number'] = $ocrResult['receipt_number'];
                }
                if (empty($data['tax_rate']) && !empty($ocrResult['tax_rate'])) {
                    $data['tax_rate'] = $ocrResult['tax_rate'];
                }
                if (empty($data['tax_amount']) && !empty($ocrResult['tax_amount'])) {
                    $data['tax_amount'] = $ocrResult['tax_amount'];
                }
                if (empty($data['total_amount']) && !empty($ocrResult['total_amount'])) {
                    $data['total_amount'] = $ocrResult['total_amount'];
                }
                if (empty($data['payment_method']) && !empty($ocrResult['payment_method'])) {
                    $data['payment_method'] = $ocrResult['payment_method'];
                }
                $success = 'Beleg hochgeladen und OCR durchgeführt. Bitte Daten prüfen!';
            }
        }
    }

    if (!$isEdit && empty($data['receipt_path'] ?? null) && !empty($_SESSION['expense_ocr_pending']['receipt_path'])) {
        $pend = $_SESSION['expense_ocr_pending'];
        $data['receipt_path'] = $pend['receipt_path'];
        if (empty($data['ocr_data']) && !empty($pend['ocr_data'])) {
            $data['ocr_data'] = $pend['ocr_data'];
            $data['ocr_confidence'] = $pend['ocr_confidence'] ?? 0;
        }
    }
    
    try {
        if ($isEdit) {
            $result = Expense::update($expenseId, $data);
        } else {
            $result = Expense::create($data);
            $expenseId = $result['id'];
        }
        
        if ($result['success']) {
            if (!empty($_POST['create_supplier']) && !empty($data['supplier_name'])) {
                Expense::ensureSupplierByName($data['supplier_name']);
            }
            unset($_SESSION['expense_ocr_pending']);
            if (isset($_POST['action_approve'])) {
                Expense::approve($expenseId, $_SESSION['user_id']);
            } elseif (isset($_POST['action_book'])) {
                Expense::book($expenseId);
            }
            
            header('Location: index.php?success=' . urlencode($isEdit ? 'Ausgabe aktualisiert' : 'Ausgabe erstellt'));
            exit;
        } else {
            $error = $result['message'];
        }
    } catch (Exception $e) {
        $error = 'Fehler: ' . $e->getMessage();
    }
}

// OCR-Daten parsen
$ocrData = null;
if (!empty($expense['ocr_data'])) {
    $ocrData = json_decode($expense['ocr_data'], true);
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $isEdit ? 'Ausgabe bearbeiten' : 'Neue Ausgabe'; ?> - CRM & ERP System</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <style>
        .form-section { background: #f8f9fa; padding: 20px; border-radius: 8px; margin-bottom: 20px; }
        .form-section h3 { margin-top: 0; color: #333; border-bottom: 2px solid #007bff; padding-bottom: 10px; }
        .form-row { display: flex; gap: 15px; margin-bottom: 15px; flex-wrap: wrap; }
        .form-group { flex: 1; min-width: 200px; }
        .form-group label { display: block; margin-bottom: 5px; font-weight: 500; }
        .form-group input, .form-group select, .form-group textarea {
            width: 100%; padding: 8px 12px; border: 1px solid #ddd; border-radius: 4px;
        }
        .hint { color: #666; font-size: 0.85em; margin-top: 3px; }
        
        .receipt-preview { max-width: 300px; max-height: 400px; border: 1px solid #ddd; padding: 5px; margin-top: 10px; }
        .ocr-info { background: #e7f3ff; padding: 15px; border-radius: 8px; margin-top: 15px; }
        .ocr-info h4 { margin-top: 0; }
        
        .status-badge {
            display: inline-block; padding: 5px 15px; border-radius: 15px; font-size: 0.9em; font-weight: bold;
        }
        .status-draft { background: #ffc107; color: #000; }
        .status-approved { background: #17a2b8; color: #fff; }
        .status-booked { background: #28a745; color: #fff; }
        .status-rejected { background: #dc3545; color: #fff; }
    </style>
</head>
<body>
    <?php include __DIR__ . '/../../templates/header.php'; ?>
    <?php include __DIR__ . '/../../templates/navigation.php'; ?>
    
    <main class="main-content">
        <div class="page-header">
            <h1><?php echo $isEdit ? 'Ausgabe bearbeiten' : 'Neue Ausgabe'; ?></h1>
            <div class="page-actions">
                <?php if (!$isEdit): ?>
                    <a href="ocr_scan.php" class="btn btn-primary">Beleg scannen (OCR)</a>
                <?php endif; ?>
                <a href="index.php" class="btn btn-secondary">← Zurück</a>
            </div>
        </div>

        <?php if (!empty($_GET['from_ocr'])): ?>
            <div class="alert alert-info">OCR-Daten wurden vorbefüllt. Bitte Betrag, Datum und Lieferant prüfen, dann speichern.</div>
        <?php endif; ?>
        
        <?php if ($error): ?>
            <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>
        <?php if ($success): ?>
            <div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div>
        <?php endif; ?>
        
        <?php if ($isEdit): ?>
            <div style="margin-bottom: 20px;">
                <span class="status-badge status-<?php echo $expense['status']; ?>">
                    <?php 
                    $statusLabels = ['draft' => 'Entwurf', 'approved' => 'Genehmigt', 'booked' => 'Gebucht', 'rejected' => 'Abgelehnt'];
                    echo $statusLabels[$expense['status']] ?? $expense['status']; 
                    ?>
                </span>
            </div>
        <?php endif; ?>
        
        <form method="POST" action="" enctype="multipart/form-data">
            
            <!-- Beleg-Upload -->
            <div class="form-section">
                <h3>📎 Beleg</h3>
                
                <?php if (!empty($expense['receipt_path']) && file_exists(__DIR__ . '/../../' . $expense['receipt_path'])): ?>
                    <div class="form-row">
                        <div class="form-group">
                            <label>Vorhandener Beleg</label>
                            <img src="../../<?php echo htmlspecialchars($expense['receipt_path']); ?>" class="receipt-preview" alt="Beleg">
                        </div>
                    </div>
                <?php endif; ?>
                
                <div class="form-row">
                    <div class="form-group">
                        <label><?php echo $isEdit ? 'Neuen Beleg hochladen' : 'Beleg hochladen (optional)'; ?></label>
                        <input type="file" name="receipt" accept="image/*,.pdf">
                        <p class="hint">Unterstützt: JPG, PNG, GIF, PDF - OCR wird automatisch durchgeführt</p>
                    </div>
                </div>
                
                <?php if ($ocrData): ?>
                    <div class="ocr-info">
                        <h4>OCR-Ergebnis (Konfidenz: <?php echo round(floatval($ocrData['confidence'] ?? 0)); ?>)</h4>
                        <p>Erkannte Daten wurden in die Felder übernommen. Bitte prüfen und ggf. korrigieren.</p>
                        <ul style="margin:8px 0 0 16px;">
                            <li><strong>Engine:</strong> <?php echo htmlspecialchars($ocrData['engine'] ?? '-'); ?></li>
                            <li><strong>Belegnummer:</strong> <?php echo htmlspecialchars((string)($ocrData['receipt_number'] ?? '-')); ?></li>
                            <li><strong>Lieferant:</strong> <?php echo htmlspecialchars((string)($ocrData['supplier'] ?? '-')); ?></li>
                            <li><strong>Datum:</strong> <?php echo !empty($ocrData['date']) ? htmlspecialchars(date('d.m.Y', strtotime($ocrData['date']))) : '-'; ?></li>
                            <li><strong>Netto/USt/Brutto:</strong>
                                <?php
                                $n = isset($ocrData['amount']) ? number_format(floatval($ocrData['amount']), 2, ',', '.') . ' €' : '-';
                                $t = isset($ocrData['tax_amount']) ? number_format(floatval($ocrData['tax_amount']), 2, ',', '.') . ' €' : '-';
                                $b = isset($ocrData['total_amount']) ? number_format(floatval($ocrData['total_amount']), 2, ',', '.') . ' €' : '-';
                                echo $n . ' / ' . $t . ' / ' . $b;
                                ?>
                            </li>
                        </ul>
                        <?php if (empty(trim((string)($ocrData['raw_text'] ?? '')))): ?>
                            <p style="margin-top:8px;color:#b45309;">
                                Kein OCR-Text erkannt. Bitte prüfen Sie den Beleg (scanbare Text-PDF/klare Bildqualität) oder Felder manuell ausfüllen.
                            </p>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
            
            <!-- Ausgabendaten -->
            <div class="form-section">
                <h3>💰 Ausgabendaten</h3>
                
                <div class="form-row">
                    <div class="form-group" style="flex: 0 0 200px;">
                        <label for="expense_number">Ausgabennummer</label>
                        <input type="text" id="expense_number" name="expense_number" 
                               value="<?php echo htmlspecialchars($expense['expense_number'] ?? ''); ?>" 
                               placeholder="Wird automatisch vergeben" <?php echo $isEdit ? 'readonly' : ''; ?>>
                    </div>
                    
                    <div class="form-group" style="flex: 0 0 200px;">
                        <label for="expense_date">Datum <span class="required">*</span></label>
                        <input type="date" id="expense_date" name="expense_date" 
                               value="<?php echo htmlspecialchars($expense['expense_date'] ?? date('Y-m-d')); ?>" required>
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="project_id">Projekt</label>
                        <select id="project_id" name="project_id">
                            <option value="">- Kein Projekt -</option>
                            <?php foreach ($projects as $project): ?>
                                <option value="<?php echo $project['id']; ?>" <?php echo ($expense['project_id'] ?? '') == $project['id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($project['project_number'] . ' - ' . $project['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label for="category">Kategorie <span class="required">*</span></label>
                        <select id="category" name="category" required>
                            <?php foreach ($categories as $cat): ?>
                                <option value="<?php echo htmlspecialchars($cat['name']); ?>" <?php echo ($expense['category'] ?? '') == $cat['name'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($cat['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="supplier_name">Lieferant / Händler</label>
                        <input type="text" id="supplier_name" name="supplier_name" 
                               value="<?php echo htmlspecialchars($expense['supplier_name'] ?? ''); ?>">
                    </div>
                    
                    <div class="form-group">
                        <label for="supplier_vat_id">UID-Nummer Lieferant</label>
                        <input type="text" id="supplier_vat_id" name="supplier_vat_id" 
                               value="<?php echo htmlspecialchars($expense['supplier_vat_id'] ?? ''); ?>">
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label for="receipt_number">Belegnummer</label>
                        <input type="text" id="receipt_number" name="receipt_number"
                               value="<?php echo htmlspecialchars($expense['receipt_number'] ?? ''); ?>"
                               placeholder="z. B. RE-2026-12345">
                        <p class="hint">Wird bei OCR-Erkennung automatisch befüllt, sonst manuell eintragen.</p>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group" style="flex: 0 0 260px;">
                        <label for="payment_method">Zahlungsart <span class="required">*</span></label>
                        <select id="payment_method" name="payment_method" required>
                            <?php $currentPaymentMethod = $expense['payment_method'] ?? 'bank_transfer'; ?>
                            <option value="bank_transfer" <?php echo $currentPaymentMethod === 'bank_transfer' ? 'selected' : ''; ?>>Überweisung</option>
                            <option value="cash" <?php echo $currentPaymentMethod === 'cash' ? 'selected' : ''; ?>>Bar</option>
                        </select>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label><input type="checkbox" name="create_supplier" value="1" checked> Lieferant im Lieferantenstamm anlegen, falls noch nicht vorhanden</label>
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="description">Beschreibung <span class="required">*</span></label>
                        <textarea id="description" name="description" rows="3" required
                                  placeholder="Was wurde gekauft?"><?php echo htmlspecialchars($expense['description'] ?? ''); ?></textarea>
                    </div>
                </div>
            </div>
            
            <!-- Betrag -->
            <div class="form-section">
                <h3>💶 Betrag</h3>
                
                <div class="form-row">
                    <div class="form-group" style="flex: 0 0 200px;">
                        <label for="amount">Nettobetrag (€) <span class="required">*</span></label>
                        <input type="number" id="amount" name="amount" step="0.01" 
                               value="<?php echo $expense['amount'] ?? ''; ?>" required
                               onchange="calculateTotal()">
                    </div>
                    
                    <div class="form-group" style="flex: 0 0 150px;">
                        <label for="tax_rate">MwSt. (%)</label>
                        <input type="number" id="tax_rate" name="tax_rate" step="0.01" 
                               value="<?php echo $expense['tax_rate'] ?? $defaultTaxRate; ?>"
                               onchange="calculateTotal()">
                    </div>
                    
                    <div class="form-group" style="flex: 0 0 200px;">
                        <label for="tax_amount">MwSt. (€)</label>
                        <input type="number" id="tax_amount" name="tax_amount" step="0.01" 
                               value="<?php echo $expense['tax_amount'] ?? '0'; ?>" readonly>
                    </div>
                    
                    <div class="form-group" style="flex: 0 0 200px;">
                        <label for="total_amount"><strong>Gesamtbetrag (€)</strong></label>
                        <input type="number" id="total_amount" name="total_amount" step="0.01" 
                               value="<?php echo $expense['total_amount'] ?? '0'; ?>" readonly style="font-weight: bold;">
                    </div>
                </div>
            </div>
            
            <!-- Notizen -->
            <div class="form-section">
                <h3>📝 Notizen</h3>
                <div class="form-row">
                    <div class="form-group">
                        <label for="notes">Interne Notizen</label>
                        <textarea id="notes" name="notes" rows="3" 
                                  placeholder="Interne Hinweise..."><?php echo htmlspecialchars($expense['notes'] ?? ''); ?></textarea>
                    </div>
                </div>
            </div>
            
            <!-- Aktionen -->
            <div class="form-actions">
                <button type="submit" class="btn btn-primary btn-lg">💾 Speichern</button>
                
                <?php if ($isEdit && $expense['status'] === 'draft'): ?>
                    <button type="submit" name="action_approve" class="btn btn-success btn-lg">✓ Genehmigen</button>
                <?php endif; ?>
                
                <?php if ($isEdit && in_array($expense['status'], ['draft', 'approved'])): ?>
                    <button type="submit" name="action_book" class="btn btn-info btn-lg">📒 Buchen</button>
                <?php endif; ?>
                
                <a href="index.php" class="btn btn-secondary">Abbrechen</a>
            </div>
        </form>
        
        <?php if ($isEdit && Auth::isAdmin()): ?>
            <div style="margin-top: 30px; padding-top: 20px; border-top: 1px solid #ddd;">
                <a href="delete.php?id=<?php echo $expenseId; ?>" class="<?php echo ui_action_btn_class('delete', false); ?>" onclick="return confirm('Ausgabe wirklich löschen?')"><?php echo ui_action_btn('delete'); ?></a>
            </div>
        <?php endif; ?>
    </main>
    
    <?php include __DIR__ . '/../../templates/footer.php'; ?>
    
    <script>
    function calculateTotal() {
        const amount = parseFloat(document.getElementById('amount').value) || 0;
        const taxRate = parseFloat(document.getElementById('tax_rate').value) || 0;
        
        const taxAmount = amount * (taxRate / 100);
        const totalAmount = amount + taxAmount;
        
        document.getElementById('tax_amount').value = taxAmount.toFixed(2);
        document.getElementById('total_amount').value = totalAmount.toFixed(2);
    }
    
    // Initial berechnen
    calculateTotal();
    </script>
</body>
</html>
