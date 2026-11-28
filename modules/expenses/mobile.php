<?php
/**
 * Ausgaben Mobile Ansicht mit OCR
 * CRM & ERP System - Für Monteure und Mitarbeiter unterwegs
 */

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/expense.class.php';
require_once __DIR__ . '/ocr_helper.php';
require_once __DIR__ . '/../projects/project.class.php';

try {
    initDatabase();
} catch (Exception $e) {
    die('<h2>Datenbank-Fehler</h2><p>' . htmlspecialchars($e->getMessage()) . '</p><p><a href="../../update_database.php">Datenbank aktualisieren</a></p>');
}
Auth::requireLogin();

$projects = Project::getProjectsForSelect((int) ($_POST['project_id'] ?? $_GET['project_id'] ?? 0) ?: null);
$categories = db()->fetchAll("SELECT * FROM expense_categories WHERE is_active = 1 ORDER BY name");
$suppliers = db()->fetchAll("SELECT id, supplier_number, company_name, vat_id FROM suppliers WHERE is_active = 1 ORDER BY company_name");
$supplierPickerItems = array_map(static function ($supplier) {
    return [
        'id' => (int) $supplier['id'],
        'supplier_number' => (string) ($supplier['supplier_number'] ?? ''),
        'company_name' => (string) ($supplier['company_name'] ?? ''),
        'vat_id' => (string) ($supplier['vat_id'] ?? ''),
    ];
}, $suppliers);
$selectedSupplierId = (int) ($_GET['supplier_id'] ?? 0);

$success = $_GET['success'] ?? '';
$error = $_GET['error'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = $_POST;
    $data['user_id'] = $_SESSION['user_id'];
    
    // Bild verarbeiten
    $receiptPath = null;
    $ocrData = null;
    $ocrConfidence = 0;
    
    if (!empty($_FILES['receipt_image']['tmp_name'])) {
        $uploadDir = __DIR__ . '/../../uploads/expenses/';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }
        
        $filename = uniqid() . '_' . $_FILES['receipt_image']['name'];
        $receiptPath = $uploadDir . $filename;
        
        if (move_uploaded_file($_FILES['receipt_image']['tmp_name'], $receiptPath)) {
            $ocrResult = expense_ocr_scan_file($receiptPath);
            $ocrData = json_encode($ocrResult);
            $ocrConfidence = floatval($ocrResult['confidence'] ?? 0);

            // OCR-Daten in Formular übernehmen falls Felder leer
            if (empty($data['amount']) && !empty($ocrResult['amount'])) {
                $data['amount'] = $ocrResult['amount'];
            }
            if (empty($data['expense_date']) && !empty($ocrResult['date'])) {
                $data['expense_date'] = $ocrResult['date'];
            }
            if (empty($data['supplier_name']) && !empty($ocrResult['supplier'])) {
                $data['supplier_name'] = $ocrResult['supplier'];
            }
            if (!empty($data['supplier_name']) && empty($data['supplier_id'])) {
                $matchedSupplier = Expense::findSupplierByName($data['supplier_name']);
                if ($matchedSupplier) {
                    $data['supplier_id'] = $matchedSupplier['id'];
                } else {
                    $data['pending_supplier_name'] = $data['supplier_name'];
                    $data['create_supplier'] = 1;
                }
            }
            if (empty($data['supplier_vat_id']) && !empty($ocrResult['supplier_vat_id'])) {
                $data['supplier_vat_id'] = $ocrResult['supplier_vat_id'];
            }
            if (empty($data['receipt_number']) && !empty($ocrResult['receipt_number'])) {
                $data['receipt_number'] = $ocrResult['receipt_number'];
            }
        }
    }
    
    $data['receipt_path'] = $receiptPath ? 'uploads/expenses/' . $filename : null;
    $data['ocr_data'] = $ocrData;
    $data['ocr_confidence'] = $ocrConfidence;
    
    try {
        $result = Expense::create($data);
        
        if ($result['success']) {
            header('Location: mobile.php?success=Ausgabe erfolgreich erfasst');
            exit;
        } else {
            $error = $result['message'];
        }
    } catch (Exception $e) {
        $error = 'Fehler: ' . $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Ausgabe erfassen - Mobile</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <style>
        * {
            box-sizing: border-box;
            -webkit-tap-highlight-color: transparent;
        }
        
        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            margin: 0;
            padding: 0;
            background: #f5f5f5;
            min-height: 100vh;
        }
        
        .mobile-header {
            background: #007bff;
            color: white;
            padding: 15px;
            text-align: center;
            position: sticky;
            top: 0;
            z-index: 100;
        }
        
        .mobile-header h1 {
            margin: 0;
            font-size: 1.3em;
        }
        
        .mobile-container {
            padding: 15px;
            max-width: 100%;
        }
        
        .camera-section {
            background: white;
            border-radius: 12px;
            padding: 20px;
            margin-bottom: 15px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
        }
        
        .camera-preview {
            width: 100%;
            height: 200px;
            background: #f0f0f0;
            border: 2px dashed #ccc;
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-direction: column;
            cursor: pointer;
            transition: all 0.3s;
        }
        
        .camera-preview:active {
            background: #e0e0e0;
        }
        
        .camera-preview.has-image {
            border-style: solid;
            border-color: #28a745;
            background-size: cover;
            background-position: center;
        }
        
        .camera-icon {
            font-size: 48px;
            margin-bottom: 10px;
        }
        
        .camera-text {
            color: #666;
            font-size: 14px;
        }
        
        .form-section {
            background: white;
            border-radius: 12px;
            padding: 20px;
            margin-bottom: 15px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
        }
        
        .form-section h3 {
            margin-top: 0;
            margin-bottom: 15px;
            font-size: 1.1em;
            color: #333;
        }
        
        .form-group {
            margin-bottom: 15px;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 5px;
            font-weight: 500;
            color: #555;
            font-size: 14px;
        }
        
        .form-group input,
        .form-group select,
        .form-group textarea {
            width: 100%;
            padding: 12px 15px;
            border: 1px solid #ddd;
            border-radius: 8px;
            font-size: 16px;
            -webkit-appearance: none;
        }
        
        .form-group input:focus,
        .form-group select:focus,
        .form-group textarea:focus {
            outline: none;
            border-color: #007bff;
        }
        
        .form-group textarea {
            min-height: 80px;
            resize: vertical;
        }
        
        .btn {
            display: block;
            width: 100%;
            padding: 15px;
            border: none;
            border-radius: 8px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
        }
        
        .btn-primary {
            background: #007bff;
            color: white;
        }
        
        .btn-primary:active {
            background: #0056b3;
        }
        
        .btn-secondary {
            background: #6c757d;
            color: white;
            margin-top: 10px;
        }
        
        .alert {
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 15px;
            font-size: 14px;
        }
        
        .alert-success {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        
        .alert-error {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }
        
        .ocr-indicator {
            display: none;
            align-items: center;
            justify-content: center;
            padding: 10px;
            background: #e3f2fd;
            border-radius: 8px;
            margin-top: 10px;
        }
        
        .ocr-indicator.active {
            display: flex;
        }
        
        .ocr-spinner {
            width: 20px;
            height: 20px;
            border: 2px solid #007bff;
            border-top-color: transparent;
            border-radius: 50%;
            animation: spin 1s linear infinite;
            margin-right: 10px;
        }
        
        @keyframes spin {
            to { transform: rotate(360deg); }
        }
        
        .quick-amounts {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            margin-top: 5px;
        }
        
        .quick-amount {
            padding: 8px 15px;
            background: #f0f0f0;
            border: none;
            border-radius: 20px;
            font-size: 14px;
            cursor: pointer;
        }
        
        .quick-amount:active {
            background: #e0e0e0;
        }
        
        .bottom-nav {
            position: fixed;
            bottom: 0;
            left: 0;
            right: 0;
            background: white;
            display: flex;
            justify-content: space-around;
            padding: 10px 0;
            box-shadow: 0 -2px 10px rgba(0,0,0,0.1);
        }
        
        .bottom-nav a {
            text-decoration: none;
            color: #666;
            font-size: 12px;
            display: flex;
            flex-direction: column;
            align-items: center;
        }
        
        .bottom-nav a.active {
            color: #007bff;
        }
        
        .bottom-nav-icon {
            font-size: 24px;
            margin-bottom: 2px;
        }
        
        .hidden-file-input {
            display: none;
        }
    </style>
</head>
<body>
    <div class="mobile-header">
        <h1>📷 Ausgabe erfassen</h1>
    </div>
    
    <div class="mobile-container">
        <?php if ($success): ?>
            <div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>
        
        <form method="POST" action="" enctype="multipart/form-data" id="expense-form">
            <!-- Kamera-Bereich -->
            <div class="camera-section">
                <div class="camera-preview" id="camera-preview" onclick="document.getElementById('receipt_image').click()">
                    <span class="camera-icon">📷</span>
                    <span class="camera-text">Beleg fotografieren<br>oder auswählen</span>
                </div>
                <input type="file" name="receipt_image" id="receipt_image" class="hidden-file-input" accept="image/*" capture="environment" onchange="previewImage(this)">
                
                <div class="ocr-indicator" id="ocr-indicator">
                    <div class="ocr-spinner"></div>
                    <span>Helix wertet den Beleg aus …</span>
                </div>
            </div>
            
            <!-- Formular -->
            <div class="form-section">
                <h3>Ausgabendetails</h3>
                
                <div class="form-group">
                    <label for="amount">Betrag (€) *</label>
                    <input type="number" name="amount" id="amount" step="0.01" required placeholder="0.00">
                    <div class="quick-amounts">
                        <button type="button" class="quick-amount" onclick="setAmount(10)">10€</button>
                        <button type="button" class="quick-amount" onclick="setAmount(25)">25€</button>
                        <button type="button" class="quick-amount" onclick="setAmount(50)">50€</button>
                        <button type="button" class="quick-amount" onclick="setAmount(100)">100€</button>
                    </div>
                </div>
                
                <div class="form-group">
                    <label for="expense_date">Datum *</label>
                    <input type="date" name="expense_date" id="expense_date" value="<?php echo date('Y-m-d'); ?>" required>
                </div>
                
                <div class="form-group">
                    <label for="category">Kategorie *</label>
                    <select name="category" id="category" required>
                        <option value="">- Kategorie wählen -</option>
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?php echo htmlspecialchars($cat['name']); ?>">
                                <?php echo htmlspecialchars($cat['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="form-group">
                    <label for="project_id">Projekt zuordnen</label>
                    <select name="project_id" id="project_id">
                        <option value="">- Projekt wählen -</option>
                        <?php foreach ($projects as $project): ?>
                            <option value="<?php echo $project['id']; ?>">
                                <?php echo htmlspecialchars($project['project_number'] . ' - ' . $project['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="form-group">
                    <label for="supplier_id">Lieferant / Händler</label>
                    <?php if (db()->columnExists('expenses', 'supplier_id')): ?>
                    <div
                        class="supplier-picker"
                        data-input-id="supplier_id"
                        data-selected="<?php echo $selectedSupplierId; ?>"
                        data-suppliers="<?php echo htmlspecialchars(json_encode($supplierPickerItems, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8'); ?>"
                    ></div>
                    <input type="hidden" name="supplier_id" id="supplier_id" value="<?php echo $selectedSupplierId ?: ''; ?>">
                    <input type="hidden" name="pending_supplier_name" id="pending_supplier_name" value="">
                    <p class="hint"><a href="../suppliers/form.php?return=<?php echo urlencode('../expenses/mobile.php'); ?>">+ Neuen Lieferanten anlegen</a></p>
                    <?php else: ?>
                    <input type="text" name="supplier_name" id="supplier_name" placeholder="z.B. Bauhaus, Hornbach...">
                    <?php endif; ?>
                </div>
                
                <div class="form-group">
                    <label for="description">Beschreibung</label>
                    <textarea name="description" id="description" placeholder="Was wurde gekauft?"></textarea>
                </div>
            </div>
            
            <button type="submit" class="btn btn-primary">💾 Ausgabe speichern</button>
            <a href="index.php" class="btn btn-secondary">← Zur Desktop-Ansicht</a>
        </form>
    </div>
    
    <nav class="bottom-nav">
        <a href="mobile.php" class="active">
            <span class="bottom-nav-icon">➕</span>
            <span>Neu</span>
        </a>
        <a href="index.php">
            <span class="bottom-nav-icon">📋</span>
            <span>Liste</span>
        </a>
        <a href="../../index.php">
            <span class="bottom-nav-icon">🏠</span>
            <span>Dashboard</span>
        </a>
    </nav>
    
    <script>
    // Bildvorschau anzeigen
    function previewImage(input) {
        if (input.files && input.files[0]) {
            const reader = new FileReader();
            const preview = document.getElementById('camera-preview');
            const ocrIndicator = document.getElementById('ocr-indicator');
            
            reader.onload = function(e) {
                preview.style.backgroundImage = 'url(' + e.target.result + ')';
                preview.classList.add('has-image');
                preview.innerHTML = '';
                
                // OCR-Verarbeitung simulieren
                ocrIndicator.classList.add('active');
                
                setTimeout(function() {
                    ocrIndicator.classList.remove('active');
                    // Hier würden die OCR-Daten in die Felder eingetragen
                }, 2000);
            };
            
            reader.readAsDataURL(input.files[0]);
        }
    }
    
    // Schnellbetrag setzen
    function setAmount(amount) {
        document.getElementById('amount').value = amount.toFixed(2);
    }
    
    // Formular-Validierung
    document.getElementById('expense-form').addEventListener('submit', function(e) {
        const amount = document.getElementById('amount').value;
        if (!amount || amount <= 0) {
            e.preventDefault();
            alert('Bitte geben Sie einen gültigen Betrag ein');
            return false;
        }
    });
    </script>
    <script src="../../assets/js/supplier_picker.js"></script>
</body>
</html>
