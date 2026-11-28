<?php
/**
 * Einstellungen - Mit Tabs und erweiterten Funktionen
 * CRM & ERP System
 */

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/settings.class.php';
require_once __DIR__ . '/perfex_import.class.php';

try {
    initDatabase();
} catch (Exception $e) {
    die('<h2>Datenbank-Fehler</h2><p>' . htmlspecialchars($e->getMessage()) . '</p>');
}

Auth::requireLogin();
Auth::requireAdmin();

$success = '';
$error = '';
$activeTab = $_GET['tab'] ?? 'company';
$dataGroups = Settings::getDataGroups();
$datanormJobStatus = null;

function listFilesRecursive($baseDir) {
    $result = [];
    if (!is_dir($baseDir) || !is_readable($baseDir)) {
        return $result;
    }
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($baseDir, FilesystemIterator::SKIP_DOTS)
    );
    foreach ($it as $fileInfo) {
        if (!$fileInfo->isFile()) {
            continue;
        }
        $fullPath = $fileInfo->getPathname();
        $relPath = str_replace('\\', '/', substr($fullPath, strlen($baseDir) + 1));
        $result[] = [
            'full' => str_replace('\\', '/', $fullPath),
            'rel' => $relPath,
            'name' => $fileInfo->getFilename(),
        ];
    }
    usort($result, function ($a, $b) {
        return strcmp($a['rel'], $b['rel']);
    });
    return $result;
}

$tmpDatanormBaseDir = realpath(__DIR__ . '/../../tmp_datanorm');
$tmpDatanormFiles = $tmpDatanormBaseDir ? listFilesRecursive($tmpDatanormBaseDir) : [];
$tmpDatanormMainFiles = array_values(array_filter($tmpDatanormFiles, function ($f) {
    $n = strtoupper((string)($f['name'] ?? ''));
    return strpos($n, 'DATANORM') !== false && substr($n, -4) !== '.WRG';
}));
$tmpDatanormWrgFiles = array_values(array_filter($tmpDatanormFiles, function ($f) {
    return strtoupper(pathinfo((string)($f['name'] ?? ''), PATHINFO_EXTENSION)) === 'WRG';
}));
$tmpDatanormSetFiles = array_values(array_filter($tmpDatanormFiles, function ($f) {
    $n = strtoupper((string)($f['name'] ?? ''));
    return strpos($n, 'DATASETS') !== false;
}));
$tmpPerfexSqlFiles = array_values(array_filter($tmpDatanormFiles, function ($f) {
    $n = strtoupper((string)($f['name'] ?? ''));
    return substr($n, -4) === '.SQL' && strpos($n, 'BACKUP') !== false;
}));

// Logo-Upload verarbeiten
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['company_logo'])) {
    $uploadDir = __DIR__ . '/../../uploads/logos/';
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0755, true);
    }
    
    $file = $_FILES['company_logo'];
    $allowedTypes = ['image/jpeg', 'image/png', 'image/gif'];
    
    if (in_array($file['type'], $allowedTypes)) {
        $filename = 'logo_' . time() . '_' . basename($file['name']);
        $targetPath = $uploadDir . $filename;
        
        if (move_uploaded_file($file['tmp_name'], $targetPath)) {
            Settings::set('company_logo', 'uploads/logos/' . $filename);
            $success = 'Logo erfolgreich hochgeladen';
        } else {
            $error = 'Fehler beim Hochladen des Logos';
        }
    } else {
        $error = 'Nur JPG, PNG und GIF Dateien erlaubt';
    }
}

// Firmendaten speichern
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_company'])) {
    Settings::saveCompanyData($_POST);
    $success = 'Firmendaten gespeichert';
}

// Abrechnungsmodus speichern
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_invoice_billing_mode'])) {
    $mode = $_POST['invoice_billing_mode'] ?? 'position_based';
    if (!in_array($mode, ['legacy', 'position_based'], true)) {
        $mode = 'position_based';
    }
    Settings::set('invoice_billing_mode', $mode);
    $success = 'Abrechnungsmodus gespeichert';
}

// Steuersatz speichern
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_tax'])) {
    $id = $_POST['tax_id'] ?? null;
    $data = [
        'name' => $_POST['tax_name'],
        'rate' => floatval($_POST['tax_rate']),
        'is_default' => isset($_POST['tax_is_default']) ? 1 : 0,
        'is_active' => isset($_POST['tax_is_active']) ? 1 : 0
    ];
    
    if ($id) {
        db()->update('tax_rates', $data, 'id = ?', [$id]);
    } else {
        db()->insert('tax_rates', $data);
    }
    
    // Wenn als Standard markiert, andere zurücksetzen
    if ($data['is_default']) {
        db()->query("UPDATE tax_rates SET is_default = 0 WHERE id != ?", [$id ?: db()->getConnection()->lastInsertId()]);
    }
    
    $success = 'Steuersatz gespeichert';
}

// Steuersatz löschen
if (isset($_GET['delete_tax'])) {
    db()->delete('tax_rates', 'id = ?', [$_GET['delete_tax']]);
    header('Location: ?tab=tax&success=Steuersatz gelöscht');
    exit;
}

// Zahlungsbedingung speichern
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_payment_term'])) {
    $id = $_POST['term_id'] ?? null;
    $data = [
        'name' => $_POST['term_name'],
        'days' => intval($_POST['term_days']),
        'discount_days' => intval($_POST['term_discount_days'] ?? 0),
        'discount_percent' => floatval($_POST['term_discount_percent'] ?? 0),
        'is_default' => isset($_POST['term_is_default']) ? 1 : 0,
        'is_active' => isset($_POST['term_is_active']) ? 1 : 0
    ];

    if ($id) {
        db()->update('payment_terms', $data, 'id = ?', [$id]);
    } else {
        db()->insert('payment_terms', $data);
    }

    if ($data['is_default']) {
        db()->query("UPDATE payment_terms SET is_default = 0 WHERE id != ?", [$id ?: db()->getConnection()->lastInsertId()]);
    }

    $success = 'Zahlungsbedingung gespeichert';
}

// Zahlungsbedingung löschen
if (isset($_GET['delete_term'])) {
    db()->delete('payment_terms', 'id = ?', [$_GET['delete_term']]);
    header('Location: ?tab=payment&success=Zahlungsbedingung gelöscht');
    exit;
}

// Zahlungsart speichern
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_payment_method'])) {
    $key = $_POST['method_key'] ?? '';
    $name = $_POST['method_name'] ?? '';
    $isActive = isset($_POST['method_is_active']) ? 1 : 0;
    
    if ($key && $name) {
        Settings::set('payment_method_' . $key, json_encode(['name' => $name, 'active' => $isActive]));
        $success = 'Zahlungsart gespeichert';
    }
}

// Belegnummern speichern
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_numbers'])) {
    Settings::set('invoice_prefix', $_POST['invoice_prefix']);
    Settings::set('offer_prefix', $_POST['offer_prefix']);
    Settings::set('order_prefix', $_POST['order_prefix']);
    Settings::set('delivery_note_prefix', $_POST['delivery_note_prefix']);
    Settings::set('issue_slip_prefix', $_POST['issue_slip_prefix']);
    Settings::set('customer_prefix', $_POST['customer_prefix']);
    Settings::set('expense_prefix', $_POST['expense_prefix']);
    Settings::set('purchase_prefix', $_POST['purchase_prefix']);
    Settings::set('invoice_next_number', $_POST['invoice_next_number']);
    Settings::set('offer_next_number', $_POST['offer_next_number']);
    Settings::set('order_next_number', $_POST['order_next_number']);
    Settings::set('delivery_note_next_number', $_POST['delivery_note_next_number']);
    Settings::set('issue_slip_next_number', $_POST['issue_slip_next_number']);
    Settings::set('customer_next_number', $_POST['customer_next_number']);
    $success = 'Belegnummern gespeichert';
}

// Belegtexte (Vortext / Nachtext pro Belegart, AGB)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_doc_texts'])) {
    foreach (Settings::getDocumentTextTypes() as $slug => $_label) {
        $prefix = isset($_POST['doc_prefix'][$slug]) ? (string) $_POST['doc_prefix'][$slug] : '';
        $suffix = isset($_POST['doc_suffix'][$slug]) ? (string) $_POST['doc_suffix'][$slug] : '';
        Settings::set('doc_text_prefix_' . $slug, $prefix);
        Settings::set('doc_text_suffix_' . $slug, $suffix);
    }
    Settings::set('doc_text_agb', isset($_POST['doc_text_agb']) ? (string) $_POST['doc_text_agb'] : '');
    $success = 'Belegtexte gespeichert';
}

// Modulrechte pro Benutzerrolle
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_module_permissions'])) {
    $postedPermissions = $_POST['module_permissions'] ?? [];
    Settings::saveModulePermissions(is_array($postedPermissions) ? $postedPermissions : []);
    $success = 'Modulrechte gespeichert';
}

// Backup erstellen
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_backup'])) {
    try {
        $selectedGroups = $_POST['data_groups'] ?? [];
        $backup = Settings::createBackup($selectedGroups);
        $filename = 'backup_' . date('Ymd_His') . '.json';
        header('Content-Type: application/json');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        echo json_encode($backup, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        exit;
    } catch (Exception $e) {
        $error = 'Backup fehlgeschlagen: ' . $e->getMessage();
    }
}

// Vollbackup erstellen (gesamter Datenstand)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_full_backup'])) {
    try {
        $allGroups = array_keys($dataGroups);
        $backup = Settings::createBackup($allGroups);
        $filename = 'full_backup_' . date('Ymd_His') . '.json';
        header('Content-Type: application/json');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        echo json_encode($backup, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        exit;
    } catch (Exception $e) {
        $error = 'Vollbackup fehlgeschlagen: ' . $e->getMessage();
    }
}

// Restore durchführen
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['restore_backup'])) {
    try {
        $selectedGroups = $_POST['data_groups'] ?? [];
        if (empty($_FILES['backup_file']['tmp_name'])) {
            throw new Exception('Bitte eine Backup-Datei waehlen.');
        }
        $json = file_get_contents($_FILES['backup_file']['tmp_name']);
        $backupData = json_decode($json, true);
        if (!is_array($backupData)) {
            throw new Exception('Backup-Datei ist kein gueltiges JSON.');
        }
        Settings::restoreBackup($backupData, $selectedGroups);
        $success = 'Restore erfolgreich durchgefuehrt.';
    } catch (Exception $e) {
        $error = 'Restore fehlgeschlagen: ' . $e->getMessage();
    }
}

// Selektives Löschen
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_selected_data'])) {
    try {
        $selectedGroups = $_POST['data_groups'] ?? [];
        Settings::clearDataByGroups($selectedGroups);
        $success = 'Ausgewaehlte Datenbereiche wurden geloescht.';
    } catch (Exception $e) {
        $error = 'Loeschen fehlgeschlagen: ' . $e->getMessage();
    }
}

// Werkseinstellungen
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['factory_reset'])) {
    try {
        Settings::resetToFactory();
        $success = 'Werkseinstellungen wurden wiederhergestellt.';
    } catch (Exception $e) {
        $error = 'Zuruecksetzen fehlgeschlagen: ' . $e->getMessage();
    }
}

// DATANORM Import
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['import_datanorm'])) {
    try {
        if (empty($_FILES['datanorm_file']['tmp_name'])) {
            throw new Exception('Bitte eine DATANORM-Datei auswählen.');
        }
        $token = Settings::createDatanormImportJob(
            $_FILES['datanorm_file']['tmp_name'],
            $_FILES['datanorm_file']['name'] ?? 'datanorm.dat',
            [
                'delimiter' => $_POST['datanorm_delimiter'] ?? ';',
                'update_existing' => !empty($_POST['datanorm_update_existing']),
                'default_tax_rate' => $_POST['datanorm_default_tax_rate'] ?? 20,
                'default_unit' => $_POST['datanorm_default_unit'] ?? 'Stk',
                'supplier_id' => (int)($_POST['datanorm_supplier_id'] ?? 0),
            ]
        );
        header('Location: ?tab=data&run_datanorm=' . urlencode($token));
        exit;
    } catch (Exception $e) {
        $error = 'DATANORM-Import fehlgeschlagen: ' . $e->getMessage();
    }
}

// DATANORM Import aus Server-Dateipfad (um Upload-Limits zu umgehen)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['import_datanorm_from_path'])) {
    try {
        $serverPath = trim($_POST['datanorm_server_path'] ?? '');
        if ($serverPath === '') {
            throw new Exception('Bitte einen Server-Dateipfad angeben.');
        }
        $token = Settings::createDatanormImportJobFromPath(
            $serverPath,
            [
                'delimiter' => $_POST['datanorm_path_delimiter'] ?? $_POST['datanorm_delimiter'] ?? ';',
                'update_existing' => !empty($_POST['datanorm_path_update_existing']) || !empty($_POST['datanorm_update_existing']),
                'default_tax_rate' => $_POST['datanorm_path_default_tax_rate'] ?? $_POST['datanorm_default_tax_rate'] ?? 20,
                'default_unit' => $_POST['datanorm_path_default_unit'] ?? $_POST['datanorm_default_unit'] ?? 'Stk',
                'supplier_id' => (int)($_POST['datanorm_supplier_id'] ?? 0),
            ]
        );
        header('Location: ?tab=data&run_datanorm=' . urlencode($token));
        exit;
    } catch (Exception $e) {
        $error = 'DATANORM-Import (Server-Datei) fehlgeschlagen: ' . $e->getMessage();
    }
}

// DATANORM Warengruppen (.WRG, S-Sätze)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['import_datanorm_wrg'])) {
    try {
        if (empty($_FILES['wrg_file']['tmp_name'])) {
            throw new Exception('Bitte eine WRG-Datei auswählen (z. B. DATANORM.WRG).');
        }
        $st = Settings::importDatanormWrg($_FILES['wrg_file']['tmp_name'], [
            'delimiter' => $_POST['wrg_delimiter'] ?? ';',
        ]);
        $hw = (int) ($st['hauptwarengruppen'] ?? $st['s_records'] ?? 0);
        $success = 'Hauptwarengruppen (.WRG) importiert: ' . $hw . ' S-Sätze, ' . (int) $st['upserts'] . ' Referenzeinträge, Zeilen gelesen: ' . (int) $st['lines'] . '. Pro Code eine Artikelkategorie (DATANORM-Code = A-Satz 10); beim Artikelimport wird die Kategorie automatisch gesetzt.';
    } catch (Exception $e) {
        $error = 'WRG-Import fehlgeschlagen: ' . $e->getMessage();
    }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['import_datanorm_wrg_path'])) {
    try {
        $p = trim($_POST['wrg_server_path'] ?? '');
        if ($p === '') {
            throw new Exception('Bitte Serverpfad zur WRG-Datei angeben.');
        }
        $st = Settings::importDatanormWrg($p, ['delimiter' => $_POST['wrg_delimiter'] ?? ';']);
        $hw = (int) ($st['hauptwarengruppen'] ?? $st['s_records'] ?? 0);
        $success = 'Hauptwarengruppen (.WRG) importiert: ' . $hw . ' S-Sätze, ' . (int) $st['upserts'] . ' Referenzeinträge. Artikelkategorien mit Code für automatische Zuordnung beim DATANORM-A-Import.';
    } catch (Exception $e) {
        $error = 'WRG-Import (Serverpfad) fehlgeschlagen: ' . $e->getMessage();
    }
}

// DATANORM Set-Stücklisten (DATASETS.*, J-Sätze)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['import_datanorm_sets'])) {
    try {
        if (empty($_FILES['sets_file']['tmp_name'])) {
            throw new Exception('Bitte eine Set-Datei auswählen (z. B. DATASETS.001).');
        }
        $st = Settings::importDatanormSets($_FILES['sets_file']['tmp_name'], [
            'delimiter' => $_POST['sets_delimiter'] ?? ';',
        ]);
        $success = 'Set-Stücklisten importiert: ' . (int) $st['rows'] . ' Positionen (J-Sätze: ' . (int) $st['j_records'] . '). Bestehende Stückliste wurde ersetzt.';
    } catch (Exception $e) {
        $error = 'Set-Import fehlgeschlagen: ' . $e->getMessage();
    }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['import_datanorm_sets_path'])) {
    try {
        $p = trim($_POST['sets_server_path'] ?? '');
        if ($p === '') {
            throw new Exception('Bitte Serverpfad zur Set-Datei angeben.');
        }
        $st = Settings::importDatanormSets($p, ['delimiter' => $_POST['sets_delimiter'] ?? ';']);
        $success = 'Set-Stücklisten importiert: ' . (int) $st['rows'] . ' Positionen. Bestehende Stückliste wurde ersetzt.';
    } catch (Exception $e) {
        $error = 'Set-Import (Serverpfad) fehlgeschlagen: ' . $e->getMessage();
    }
}

// Perfex Import (mehrstufig, Serverpfad)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['import_perfex_step'])) {
    try {
        $dumpPath = trim((string)($_POST['perfex_server_path'] ?? ''));
        if ($dumpPath === '') {
            throw new Exception('Bitte Serverpfad zur Perfex SQL-Sicherung angeben.');
        }
        $step = trim((string)($_POST['perfex_step'] ?? 'core'));
        $result = PerfexImport::runStep($dumpPath, $step);
        $labels = [
            'core' => 'Kunden/Kontakte/Projekte',
            'offers' => 'Angebote',
            'invoices' => 'Rechnungen',
            'credits' => 'Gutschriften',
        ];
        $lbl = $labels[$step] ?? $step;
        $stage = $result['stage'] ?? [];
        $parts = [];
        foreach (($result['import'] ?? []) as $entity => $stats) {
            $parts[] = $entity . ': neu ' . (int)($stats['created'] ?? 0)
                . ', gemappt ' . (int)($stats['mapped'] ?? 0)
                . ', übersprungen ' . (int)($stats['skipped'] ?? 0)
                . ((isset($stats['items'])) ? ', Positionen ' . (int)$stats['items'] : '');
        }
        $success = 'Perfex-Import Schritt "' . $lbl . '" abgeschlossen. Staging SQL: '
            . (int)($stage['executed'] ?? 0) . ' ausgeführt, '
            . (int)($stage['skipped'] ?? 0) . ' ignoriert. '
            . implode(' | ', $parts);
    } catch (Throwable $e) {
        $error = 'Perfex-Import fehlgeschlagen: ' . $e->getMessage();
    }
}

if ($activeTab === 'data' && !empty($_GET['run_datanorm'])) {
    try {
        $datanormJobStatus = Settings::processDatanormImportJob($_GET['run_datanorm']);
        if (!empty($datanormJobStatus['finished'])) {
            if (!empty($datanormJobStatus['error'])) {
                $error = 'DATANORM-Import fehlgeschlagen: ' . $datanormJobStatus['error'];
            } else {
                $stats = $datanormJobStatus['stats'];
                $success = 'DATANORM-Import abgeschlossen. Neu: ' . $stats['created']
                    . ', Aktualisiert: ' . $stats['updated']
                    . ', Ersetzungen: ' . ($stats['replacements'] ?? 0)
                    . ', Zuschlaege: ' . ($stats['extras'] ?? 0)
                    . ', Uebersprungen: ' . $stats['skipped'];
            }
        }
    } catch (Exception $e) {
        $error = 'DATANORM-Import fehlgeschlagen: ' . $e->getMessage();
    }
}

// Daten laden
$company = Settings::getCompanyData();
$taxRates = db()->fetchAll("SELECT * FROM tax_rates ORDER BY rate DESC");
$paymentTerms = db()->fetchAll("SELECT * FROM payment_terms ORDER BY days");
$datanormSuppliers = [];
if (db()->tableExists('suppliers')) {
    $datanormSuppliers = db()->fetchAll('SELECT id, company_name FROM suppliers ORDER BY company_name');
}

// Zahlungsarten laden
$paymentMethods = [
    'bank_transfer' => 'Banküberweisung',
    'cash' => 'Bar',
    'credit_card' => 'Kreditkarte',
    'paypal' => 'PayPal',
    'direct_debit' => 'Lastschrift',
    'check' => 'Scheck'
];

// Zu bearbeitender Steuersatz
$editTax = null;
if (isset($_GET['edit_tax'])) {
    $editTax = db()->fetchOne("SELECT * FROM tax_rates WHERE id = ?", [$_GET['edit_tax']]);
}

// Zu bearbeitende Zahlungsbedingung
$editTerm = null;
if (isset($_GET['edit_term'])) {
    $editTerm = db()->fetchOne("SELECT * FROM payment_terms WHERE id = ?", [$_GET['edit_term']]);
}

$docTextTypes = Settings::getDocumentTextTypes();
$docTextPrefixes = [];
$docTextSuffixes = [];
foreach ($docTextTypes as $slug => $_lbl) {
    $docTextPrefixes[$slug] = Settings::get('doc_text_prefix_' . $slug, '');
    $docTextSuffixes[$slug] = Settings::get('doc_text_suffix_' . $slug, '');
}
$docTextAgb = Settings::get('doc_text_agb', '');
$moduleRoles = Settings::getUserRoles();
$moduleCatalog = Settings::getModulePermissionCatalog();
$modulePermissions = Settings::getModulePermissions();
$invoiceBillingMode = Settings::getInvoiceBillingMode();
$defaultOfferValidityDays = Settings::getDefaultOfferValidityDays();
$maintenanceProfile = Settings::getMaintenanceProfile();

if (isset($_GET['success'])) {
    $success = $_GET['success'];
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Einstellungen - CRM & ERP System</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <style>
        .tabs { display: flex; border-bottom: 2px solid #ddd; margin-bottom: 20px; flex-wrap: wrap; }
        .tab { padding: 12px 20px; cursor: pointer; border-bottom: 3px solid transparent; }
        .tab:hover { background: #f5f5f5; }
        .tab.active { border-bottom-color: #007bff; color: #007bff; font-weight: bold; }
        .tab-content { display: none; }
        .tab-content.active { display: block; }
        
        .settings-section { background: #f8f9fa; padding: 20px; border-radius: 8px; margin-bottom: 20px; }
        .settings-section h3 { margin-top: 0; color: #333; border-bottom: 2px solid #007bff; padding-bottom: 10px; }
        
        .form-row { display: flex; gap: 15px; margin-bottom: 15px; flex-wrap: wrap; }
        .form-group { flex: 1; min-width: 200px; }
        .form-group label { display: block; margin-bottom: 5px; font-weight: 500; }
        .form-group input, .form-group select, .form-group textarea {
            width: 100%; padding: 8px 12px; border: 1px solid #ddd; border-radius: 4px;
        }
        .hint { color: #666; font-size: 0.85em; margin-top: 3px; }
        
        .logo-preview { max-width: 200px; max-height: 100px; margin-top: 10px; border: 1px solid #ddd; padding: 5px; }
        
        .data-table { width: 100%; border-collapse: collapse; margin: 15px 0; }
        .data-table th, .data-table td { padding: 10px; text-align: left; border-bottom: 1px solid #ddd; }
        .data-table th { background: #f5f5f5; }
        
        .badge { display: inline-block; padding: 2px 8px; border-radius: 10px; font-size: 0.75em; }
        .badge-success { background: #28a745; color: white; }
        .badge-secondary { background: #6c757d; color: white; }
        
        .modal-overlay { display: none; position: fixed; top: 0; left: 0; right: 0; bottom: 0; 
                         background: rgba(0,0,0,0.5); z-index: 2000; justify-content: center; align-items: center; }
        .modal-overlay.active { display: flex; }
        .modal { background: white; padding: 30px; border-radius: 8px; width: 90%; max-width: 500px; }
        .modal-actions { margin-top: 20px; display: flex; gap: 10px; justify-content: flex-end; }
    </style>
</head>
<body>
    <?php include __DIR__ . '/../../templates/header.php'; ?>
    <?php include __DIR__ . '/../../templates/navigation.php'; ?>
    
    <main class="main-content">
        <div class="page-header">
            <h1>⚙ Einstellungen</h1>
        </div>
        
        <?php if ($success): ?>
            <div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>
        
        <!-- Tabs -->
        <div class="tabs">
            <div class="tab <?php echo $activeTab === 'company' ? 'active' : ''; ?>" onclick="location.href='?tab=company'">🏢 Firma</div>
            <div class="tab <?php echo $activeTab === 'tax' ? 'active' : ''; ?>" onclick="location.href='?tab=tax'">📊 Steuersätze</div>
            <div class="tab <?php echo $activeTab === 'payment' ? 'active' : ''; ?>" onclick="location.href='?tab=payment'">💳 Zahlungsbedingungen</div>
            <div class="tab <?php echo $activeTab === 'methods' ? 'active' : ''; ?>" onclick="location.href='?tab=methods'">💰 Zahlungsarten</div>
            <div class="tab <?php echo $activeTab === 'numbers' ? 'active' : ''; ?>" onclick="location.href='?tab=numbers'">🔢 Belegnummern</div>
            <div class="tab <?php echo $activeTab === 'belegtexte' ? 'active' : ''; ?>" onclick="location.href='?tab=belegtexte'">📄 Belegtexte</div>
            <div class="tab <?php echo $activeTab === 'module' ? 'active' : ''; ?>" onclick="location.href='?tab=module'">🧩 Module</div>
            <div class="tab <?php echo $activeTab === 'data' ? 'active' : ''; ?>" onclick="location.href='?tab=data'">🗄 Datenverwaltung</div>
        </div>
        
        <!-- Tab: Firma -->
        <div class="tab-content <?php echo $activeTab === 'company' ? 'active' : ''; ?>">
            <form method="POST" action="?tab=company" enctype="multipart/form-data">
                <input type="hidden" name="save_company" value="1">
                
                <div class="settings-section">
                    <h3>Firmendaten</h3>
                    
                    <div class="form-row">
                        <div class="form-group" style="flex: 2;">
                            <label>Firmenname</label>
                            <input type="text" name="company_name" value="<?php echo htmlspecialchars($company['name']); ?>" required>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>Straße</label>
                            <input type="text" name="company_street" value="<?php echo htmlspecialchars($company['street']); ?>">
                        </div>
                        <div class="form-group" style="flex: 0 0 120px;">
                            <label>PLZ</label>
                            <input type="text" name="company_zip" value="<?php echo htmlspecialchars($company['zip']); ?>">
                        </div>
                        <div class="form-group">
                            <label>Ort</label>
                            <input type="text" name="company_city" value="<?php echo htmlspecialchars($company['city']); ?>">
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>Telefon</label>
                            <input type="text" name="company_phone" value="<?php echo htmlspecialchars($company['phone']); ?>">
                        </div>
                        <div class="form-group">
                            <label>E-Mail</label>
                            <input type="email" name="company_email" value="<?php echo htmlspecialchars($company['email']); ?>">
                        </div>
                        <div class="form-group">
                            <label>Website</label>
                            <input type="text" name="company_website" value="<?php echo htmlspecialchars($company['website']); ?>">
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>UID-Nummer</label>
                            <input type="text" name="company_vat_id" value="<?php echo htmlspecialchars($company['vat_id']); ?>" placeholder="ATU12345678">
                        </div>
                        <div class="form-group">
                            <label>Firmenbuchnummer</label>
                            <input type="text" name="company_commercial_register" value="<?php echo htmlspecialchars($company['commercial_register'] ?? ''); ?>" placeholder="z.B. FN 123456a">
                        </div>
                        <div class="form-group">
                            <label>Steuernummer</label>
                            <input type="text" name="company_tax_number" value="<?php echo htmlspecialchars($company['tax_number']); ?>">
                        </div>
                    </div>
                </div>

                <div class="settings-section">
                    <h3>Abrechnung</h3>
                    <div class="form-group">
                        <label>Teil-/Schlussrechnungsmodus</label>
                        <div style="margin-top:8px;">
                            <label style="display:block;margin-bottom:8px;">
                                <input type="radio" name="invoice_billing_mode" value="legacy" <?php echo $invoiceBillingMode === 'legacy' ? 'checked' : ''; ?>>
                                Bisherig (Betrag/Prozent-basiert)
                            </label>
                            <label style="display:block;">
                                <input type="radio" name="invoice_billing_mode" value="position_based" <?php echo $invoiceBillingMode === 'position_based' ? 'checked' : ''; ?>>
                                Neu (positionsbasiert mit Auswahl offener Positionen)
                            </label>
                        </div>
                        <small class="hint">Wirkt bei „Auftrag in Rechnung umwandeln“ für Teil- und Schlussrechnungen.</small>
                    </div>
                    <button type="submit" name="save_invoice_billing_mode" value="1" class="btn btn-secondary">Abrechnungsmodus speichern</button>
                </div>

                <div class="settings-section">
                    <h3>Angebote</h3>
                    <div class="form-row">
                        <div class="form-group" style="flex: 0 0 280px;">
                            <label>Standard‑Angebotsgültigkeit (Tage)</label>
                            <input
                                type="number"
                                name="default_offer_validity_days"
                                value="<?php echo htmlspecialchars((string)$defaultOfferValidityDays); ?>"
                                min="0"
                                step="1"
                            >
                            <div class="hint">Wird bei neuen Angeboten automatisch als „Gültig bis“ vorbelegt. 0 = gleiches Datum wie Angebotserstellung.</div>
                        </div>
                    </div>
                </div>

                <div class="settings-section">
                    <h3>Wartung</h3>
                    <div class="form-row">
                        <div class="form-group" style="flex: 0 0 420px;">
                            <label>Wartungsprofil</label>
                            <select name="maintenance_profile">
                                <option value="installer" <?php echo $maintenanceProfile === 'installer' ? 'selected' : ''; ?>>Installateurbetrieb (Heizung/Sanitär/Klima)</option>
                                <option value="tile_stone" <?php echo $maintenanceProfile === 'tile_stone' ? 'selected' : ''; ?>>Fliesenleger / Steinmetzbetrieb</option>
                            </select>
                            <div class="hint">Steuert Gerätetypen, Hinweise und Textbausteine im Wartungsmodul. Wechsel jederzeit möglich.</div>
                        </div>
                    </div>
                </div>

                <div class="settings-section">
                    <h3>Bankverbindung</h3>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>Bankname</label>
                            <input type="text" name="company_bank" value="<?php echo htmlspecialchars($company['bank']); ?>">
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label>IBAN</label>
                            <input type="text" name="company_iban" value="<?php echo htmlspecialchars($company['iban']); ?>" placeholder="AT12 3456 7890 1234 5678">
                        </div>
                        <div class="form-group" style="flex: 0 0 150px;">
                            <label>BIC</label>
                            <input type="text" name="company_bic" value="<?php echo htmlspecialchars($company['bic']); ?>">
                        </div>
                    </div>
                </div>
                
                <div class="settings-section">
                    <h3>Firmenlogo</h3>
                    
                    <?php if ($company['logo'] && file_exists(__DIR__ . '/../../' . $company['logo'])): ?>
                        <img src="../../<?php echo htmlspecialchars($company['logo']); ?>" class="logo-preview" alt="Logo">
                    <?php endif; ?>
                    
                    <div class="form-group">
                        <label>Neues Logo hochladen (JPG, PNG, GIF)</label>
                        <input type="file" name="company_logo" accept="image/jpeg,image/png,image/gif">
                    </div>
                </div>
                
                <div class="form-actions">
                    <button type="submit" class="btn btn-primary">💾 Speichern</button>
                </div>
            </form>
        </div>
        
        <!-- Tab: Steuersätze -->
        <div class="tab-content <?php echo $activeTab === 'tax' ? 'active' : ''; ?>">
            <div class="settings-section">
                <h3>Steuersätze</h3>
                
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Name</th>
                            <th>Satz (%)</th>
                            <th>Standard</th>
                            <th>Aktiv</th>
                            <th>Aktionen</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($taxRates as $tax): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($tax['name']); ?></td>
                                <td><?php echo $tax['rate']; ?>%</td>
                                <td><?php echo $tax['is_default'] ? '<span class="badge badge-success">Standard</span>' : '-'; ?></td>
                                <td><?php echo $tax['is_active'] ? '<span class="badge badge-success">Ja</span>' : '<span class="badge badge-secondary">Nein</span>'; ?></td>
                                <td>
                                    <a href="?tab=tax&edit_tax=<?php echo $tax['id']; ?>" class="<?php echo ui_action_btn_class('edit'); ?>"><?php echo ui_action_btn('edit'); ?></a>
                                    <?php if (!$tax['is_default']): ?>
                                        <a href="?tab=tax&delete_tax=<?php echo $tax['id']; ?>" class="<?php echo ui_action_btn_class('delete'); ?>" onclick="return confirm('Löschen?')"><?php echo ui_action_btn('delete'); ?></a>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                
                <h4><?php echo $editTax ? 'Steuersatz bearbeiten' : 'Neuer Steuersatz'; ?></h4>
                <form method="POST" action="?tab=tax">
                    <input type="hidden" name="save_tax" value="1">
                    <input type="hidden" name="tax_id" value="<?php echo $editTax['id'] ?? ''; ?>">
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>Name</label>
                            <input type="text" name="tax_name" value="<?php echo htmlspecialchars($editTax['name'] ?? ''); ?>" placeholder="z.B. 20% MwSt." required>
                        </div>
                        <div class="form-group" style="flex: 0 0 120px;">
                            <label>Satz (%)</label>
                            <input type="number" name="tax_rate" value="<?php echo $editTax['rate'] ?? ''; ?>" step="0.01" required>
                        </div>
                        <div class="form-group" style="flex: 0 0 150px;">
                            <label>
                                <input type="checkbox" name="tax_is_default" <?php echo ($editTax['is_default'] ?? 0) ? 'checked' : ''; ?>>
                                Als Standard
                            </label>
                        </div>
                        <div class="form-group" style="flex: 0 0 150px;">
                            <label>
                                <input type="checkbox" name="tax_is_active" <?php echo ($editTax['is_active'] ?? 1) ? 'checked' : ''; ?>>
                                Aktiv
                            </label>
                        </div>
                    </div>
                    
                    <button type="submit" class="btn btn-primary">💾 Speichern</button>
                    <?php if ($editTax): ?>
                        <a href="?tab=tax" class="btn btn-secondary">Abbrechen</a>
                    <?php endif; ?>
                </form>
                
                <div class="form-row" style="margin-top: 20px;">
                    <div class="form-group">
                        <label>Hinweis bei 0% MwSt.</label>
                        <div style="padding: 10px; background: #e9ecef; border-radius: 4px;">
                            <?php echo htmlspecialchars(Settings::getZeroTaxNotice()); ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Tab: Zahlungsbedingungen -->
        <div class="tab-content <?php echo $activeTab === 'payment' ? 'active' : ''; ?>">
            <div class="settings-section">
                <h3>Zahlungsbedingungen</h3>
                
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Name</th>
                            <th>Netto-Tage</th>
                            <th>Skonto</th>
                            <th>Standard</th>
                            <th>Aktiv</th>
                            <th>Aktionen</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($paymentTerms as $term): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($term['name']); ?></td>
                                <td><?php echo $term['days']; ?></td>
                                <td>
                                    <?php if ($term['discount_days'] > 0 && $term['discount_percent'] > 0): ?>
                                        <?php echo $term['discount_days']; ?> Tage <?php echo $term['discount_percent']; ?>%
                                    <?php else: ?>
                                        -
                                    <?php endif; ?>
                                </td>
                                <td><?php echo $term['is_default'] ? '<span class="badge badge-success">Standard</span>' : '-'; ?></td>
                                <td><?php echo $term['is_active'] ? '<span class="badge badge-success">Ja</span>' : '<span class="badge badge-secondary">Nein</span>'; ?></td>
                                <td>
                                    <a href="?tab=payment&edit_term=<?php echo $term['id']; ?>" class="<?php echo ui_action_btn_class('edit'); ?>"><?php echo ui_action_btn('edit'); ?></a>
                                    <?php if (!$term['is_default']): ?>
                                        <a href="?tab=payment&delete_term=<?php echo $term['id']; ?>" class="<?php echo ui_action_btn_class('delete'); ?>" onclick="return confirm('Löschen?')"><?php echo ui_action_btn('delete'); ?></a>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                
                <h4><?php echo $editTerm ? 'Zahlungsbedingung bearbeiten' : 'Neue Zahlungsbedingung'; ?></h4>
                <form method="POST" action="?tab=payment">
                    <input type="hidden" name="save_payment_term" value="1">
                    <input type="hidden" name="term_id" value="<?php echo $editTerm['id'] ?? ''; ?>">

                    <div class="form-row">
                        <div class="form-group" style="flex: 2;">
                            <label>Name <span class="hint">(z.B. "14 Tage netto, 8 Tage 3% Skonto")</span></label>
                            <input type="text" name="term_name" value="<?php echo htmlspecialchars($editTerm['name'] ?? ''); ?>" placeholder="z.B. 14 Tage netto" required>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label>Netto-Tage</label>
                            <input type="number" name="term_days" value="<?php echo $editTerm['days'] ?? '14'; ?>" required>
                        </div>
                        <div class="form-group">
                            <label>Skonto-Tage <span class="hint">(0 = kein Skonto)</span></label>
                            <input type="number" name="term_discount_days" value="<?php echo $editTerm['discount_days'] ?? '0'; ?>">
                        </div>
                        <div class="form-group">
                            <label>Skonto (%)</label>
                            <input type="number" name="term_discount_percent" value="<?php echo $editTerm['discount_percent'] ?? '0'; ?>" step="0.01">
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group" style="flex: 0 0 150px;">
                            <label>
                                <input type="checkbox" name="term_is_default" <?php echo ($editTerm['is_default'] ?? 0) ? 'checked' : ''; ?>>
                                Als Standard
                            </label>
                        </div>
                        <div class="form-group" style="flex: 0 0 150px;">
                            <label>
                                <input type="checkbox" name="term_is_active" <?php echo ($editTerm['is_active'] ?? 1) ? 'checked' : ''; ?>>
                                Aktiv
                            </label>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary">💾 Speichern</button>
                    <?php if ($editTerm): ?>
                        <a href="?tab=payment" class="btn btn-secondary">Abbrechen</a>
                    <?php endif; ?>
                </form>
            </div>
        </div>
        
        <!-- Tab: Zahlungsarten -->
        <div class="tab-content <?php echo $activeTab === 'methods' ? 'active' : ''; ?>">
            <div class="settings-section">
                <h3>Zahlungsarten</h3>
                
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Schlüssel</th>
                            <th>Name</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($paymentMethods as $key => $name): 
                            $methodData = json_decode(Settings::get('payment_method_' . $key, '{}'), true);
                            $methodName = $methodData['name'] ?? $name;
                            $isActive = $methodData['active'] ?? true;
                        ?>
                            <tr>
                                <td><?php echo $key; ?></td>
                                <td><?php echo htmlspecialchars($methodName); ?></td>
                                <td><?php echo $isActive ? '<span class="badge badge-success">Aktiv</span>' : '<span class="badge badge-secondary">Inaktiv</span>'; ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                
                <h4>Zahlungsart bearbeiten</h4>
                <form method="POST" action="?tab=methods">
                    <input type="hidden" name="save_payment_method" value="1">
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>Zahlungsart</label>
                            <select name="method_key" required>
                                <?php foreach ($paymentMethods as $key => $name): ?>
                                    <option value="<?php echo $key; ?>"><?php echo $name; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Anzeigename</label>
                            <input type="text" name="method_name" placeholder="z.B. Banküberweisung" required>
                        </div>
                        <div class="form-group" style="flex: 0 0 150px;">
                            <label>
                                <input type="checkbox" name="method_is_active" checked>
                                Aktiv
                            </label>
                        </div>
                    </div>
                    
                    <button type="submit" class="btn btn-primary">💾 Speichern</button>
                </form>
            </div>
        </div>
        
        <!-- Tab: Belegnummern -->
        <div class="tab-content <?php echo $activeTab === 'numbers' ? 'active' : ''; ?>">
            <div class="settings-section">
                <h3>Belegnummern</h3>
                <p class="hint">Format: PREFIX-JAHR-NUMMER (z.B. RE-26-0001)</p>
                
                <form method="POST" action="?tab=numbers">
                    <input type="hidden" name="save_numbers" value="1">
                    
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Belegart</th>
                                <th>Präfix</th>
                                <th>Nächste Nummer</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td>Rechnungen</td>
                                <td><input type="text" name="invoice_prefix" value="<?php echo htmlspecialchars(Settings::get('invoice_prefix', 'RE')); ?>" style="width: 80px;"></td>
                                <td><input type="number" name="invoice_next_number" value="<?php echo Settings::get('invoice_next_number', '1'); ?>" style="width: 100px;"></td>
                            </tr>
                            <tr>
                                <td>Angebote</td>
                                <td><input type="text" name="offer_prefix" value="<?php echo htmlspecialchars(Settings::get('offer_prefix', 'AN')); ?>" style="width: 80px;"></td>
                                <td><input type="number" name="offer_next_number" value="<?php echo Settings::get('offer_next_number', '1'); ?>" style="width: 100px;"></td>
                            </tr>
                            <tr>
                                <td>Aufträge</td>
                                <td><input type="text" name="order_prefix" value="<?php echo htmlspecialchars(Settings::get('order_prefix', 'AU')); ?>" style="width: 80px;"></td>
                                <td><input type="number" name="order_next_number" value="<?php echo Settings::get('order_next_number', '1'); ?>" style="width: 100px;"></td>
                            </tr>
                            <tr>
                                <td>Lieferscheine</td>
                                <td><input type="text" name="delivery_note_prefix" value="<?php echo htmlspecialchars(Settings::get('delivery_note_prefix', 'LS')); ?>" style="width: 80px;"></td>
                                <td><input type="number" name="delivery_note_next_number" value="<?php echo Settings::get('delivery_note_next_number', '1'); ?>" style="width: 100px;"></td>
                            </tr>
                            <tr>
                                <td>Ausfolgescheine</td>
                                <td><input type="text" name="issue_slip_prefix" value="<?php echo htmlspecialchars(Settings::get('issue_slip_prefix', 'AS')); ?>" style="width: 80px;"></td>
                                <td><input type="number" name="issue_slip_next_number" value="<?php echo Settings::get('issue_slip_next_number', '1'); ?>" style="width: 100px;"></td>
                            </tr>
                            <tr>
                                <td>Kunden</td>
                                <td><input type="text" name="customer_prefix" value="<?php echo htmlspecialchars(Settings::get('customer_prefix', 'K')); ?>" style="width: 80px;"></td>
                                <td><input type="number" name="customer_next_number" value="<?php echo Settings::get('customer_next_number', '1'); ?>" style="width: 100px;"></td>
                            </tr>
                            <tr>
                                <td>Ausgaben</td>
                                <td><input type="text" name="expense_prefix" value="<?php echo htmlspecialchars(Settings::get('expense_prefix', 'AUS')); ?>" style="width: 80px;"></td>
                                <td>-</td>
                            </tr>
                            <tr>
                                <td>Bestellungen</td>
                                <td><input type="text" name="purchase_prefix" value="<?php echo htmlspecialchars(Settings::get('purchase_prefix', 'BE')); ?>" style="width: 80px;"></td>
                                <td>-</td>
                            </tr>
                        </tbody>
                    </table>
                    
                    <button type="submit" class="btn btn-primary">💾 Speichern</button>
                </form>
            </div>
        </div>

        <!-- Tab: Belegtexte -->
        <div class="tab-content <?php echo $activeTab === 'belegtexte' ? 'active' : ''; ?>">
            <form method="POST" action="?tab=belegtexte">
                <input type="hidden" name="save_doc_texts" value="1">

                <div class="settings-section">
                    <h3>Belegtexte (PDF)</h3>
                    <p class="hint">
                        <strong>Vortexte</strong> erscheinen im PDF nach dem Titelblock, <strong>vor</strong> der Positionstabelle.
                        <strong>Nachtexte</strong> erscheinen nach Bemerkungen / Zahlungsbedingungen / Steuerhinweisen, <strong>vor</strong> dem Signaturfeld.
                        HTML wird entfernt, Zeilenumbrüche bleiben erhalten.
                    </p>
                </div>

                <?php foreach ($docTextTypes as $slug => $label): ?>
                    <div class="settings-section">
                        <h3><?php echo htmlspecialchars($label); ?></h3>
                        <div class="form-row">
                            <div class="form-group">
                                <label>Vortext</label>
                                <textarea name="doc_prefix[<?php echo htmlspecialchars($slug); ?>]" rows="5" placeholder="Optionaler Einleitungstext …"><?php echo htmlspecialchars($docTextPrefixes[$slug] ?? ''); ?></textarea>
                            </div>
                        </div>
                        <div class="form-row">
                            <div class="form-group">
                                <label>Nachtext</label>
                                <textarea name="doc_suffix[<?php echo htmlspecialchars($slug); ?>]" rows="5" placeholder="Optionaler Abschlusstext …"><?php echo htmlspecialchars($docTextSuffixes[$slug] ?? ''); ?></textarea>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>

                <div class="settings-section">
                    <h3>AGB (Allgemeine Geschäftsbedingungen)</h3>
                    <p class="hint">
                        Wird beim PDF-<strong>Angebot</strong> als <strong>eigene Seite(n)</strong> angehängt, sobald hier Text steht.
                        Überschrift im PDF: „ALLGEMEINE GESCHÄFTSBEDINGUNGEN“.
                    </p>
                    <div class="form-row">
                        <div class="form-group">
                            <label>AGB-Text</label>
                            <textarea name="doc_text_agb" rows="16" placeholder="z. B. Zahlungsbedingungen, Eigentumsvorbehalt, Gerichtsstand …"><?php echo htmlspecialchars($docTextAgb); ?></textarea>
                        </div>
                    </div>
                </div>

                <button type="submit" class="btn btn-primary">💾 Belegtexte speichern</button>
            </form>
        </div>

        <!-- Tab: Module -->
        <div class="tab-content <?php echo $activeTab === 'module' ? 'active' : ''; ?>">
            <form method="POST" action="?tab=module">
                <input type="hidden" name="save_module_permissions" value="1">

                <div class="settings-section">
                    <h3>Module pro Benutzerrolle ein-/ausblenden</h3>
                    <p class="hint">
                        Hier steuerst du die Sichtbarkeit der Hauptfunktionen je Rolle.
                        Deaktivierte Module werden systemweit gesperrt (inkl. Direktaufruf per URL) und in der Navigation ausgeblendet.
                    </p>

                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Modul</th>
                                <?php foreach ($moduleRoles as $roleKey => $roleLabel): ?>
                                    <th><?php echo htmlspecialchars($roleLabel); ?></th>
                                <?php endforeach; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($moduleCatalog as $moduleKey => $moduleLabel): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($moduleLabel); ?></td>
                                    <?php foreach ($moduleRoles as $roleKey => $_roleLabel): ?>
                                        <?php
                                        $checked = !empty($modulePermissions[$roleKey][$moduleKey]);
                                        ?>
                                        <td>
                                            <label style="display:flex;align-items:center;gap:6px;">
                                                <input
                                                    type="checkbox"
                                                    name="module_permissions[<?php echo htmlspecialchars($roleKey); ?>][<?php echo htmlspecialchars($moduleKey); ?>]"
                                                    value="1"
                                                    <?php echo $checked ? 'checked' : ''; ?>
                                                >
                                                Aktiv
                                            </label>
                                        </td>
                                    <?php endforeach; ?>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div class="form-actions">
                    <button type="submit" class="btn btn-primary">💾 Modulrechte speichern</button>
                </div>
            </form>
        </div>

        <!-- Tab: Datenverwaltung -->
        <div class="tab-content <?php echo $activeTab === 'data' ? 'active' : ''; ?>">
            <div class="settings-section">
                <h3>Backup / Restore / Datenbereinigung</h3>
                <p class="hint">Waehle per Mehrfachauswahl die Datenbereiche aus, die verarbeitet werden sollen.</p>

                <form method="POST" action="?tab=data" style="margin-bottom: 18px;">
                    <button type="submit" name="create_full_backup" value="1" class="btn btn-success">💾 Vollbackup (gesamter Datenstand)</button>
                </form>

                <form method="POST" action="?tab=data" enctype="multipart/form-data">
                    <div class="form-row">
                        <div class="form-group">
                            <label>Datenbereiche (Mehrfachauswahl)</label>
                            <select name="data_groups[]" multiple size="9" style="height: 220px;">
                                <?php foreach ($dataGroups as $groupKey => $group): ?>
                                    <option value="<?php echo htmlspecialchars($groupKey); ?>"><?php echo htmlspecialchars($group['label']); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <div class="hint">Tipp: Strg/Cmd gedrueckt halten fuer Mehrfachauswahl.</div>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label>Backup-Datei (fuer Restore)</label>
                            <input type="file" name="backup_file" accept=".json,application/json">
                        </div>
                    </div>

                    <div class="form-row">
                        <button type="submit" name="create_backup" value="1" class="btn btn-primary">⬇ Backup erstellen</button>
                        <button type="submit" name="restore_backup" value="1" class="btn btn-warning" onclick="return confirm('Restore ueberschreibt die ausgewaehlten Datenbereiche. Fortfahren?')">⬆ Restore starten</button>
                        <button type="submit" name="delete_selected_data" value="1" class="<?php echo ui_action_btn_class('delete', false); ?>" onclick="return confirm('Ausgewaehlte Daten wirklich loeschen?')"><?php echo ui_action_btn('delete'); ?></button>
                    </div>
                </form>
            </div>

            <div class="settings-section">
                <h3>DATANORM Import</h3>
                <p class="hint">Importiert Artikeldaten in den Artikelstamm (A-, B-, Z-Sätze). Trennzeichen meist <code>;</code>. <strong>Neu angelegte</strong> Artikel und bei Option „Bestehende aktualisieren“ auch <strong>aktualisierte</strong> Datensätze aus A-Sätzen werden dem gewählten <strong>Lieferanten</strong> zugeordnet.</p>
                <p class="hint"><strong>Zuordnung A-Satz (0-basierte Felder nach Trennung):</strong> 2 = Artikelnummer, 3 = Matchcode, <strong>10 = Hauptwarengruppe</strong> (speichert <code>datanorm_group_1</code>; <strong>Artikelkategorie</strong> <code>category_id</code> wird automatisch gesetzt: Kategorie mit gleichem <code>datanorm_code</code> oder neu aus <code>datanorm_warengruppen</code> nach .WRG-Import), 11 = Warengruppe, 12 = Rabattgruppe, 13 = Preiskennzeichen, 14 = Min.-Verkaufsmenge (sofern die Datei diese Spalten enthält). B-Satz: u. a. EAN/GTIN. Abweichende Lieferanten-Layouts ggf. manuell prüfen.</p>
                <p class="hint">Hinweis: Große Dateien (z. B. 58 MB) scheitern oft am PHP-Uploadlimit. In diesem Fall bitte per FTP hochladen und über "Server-Dateipfad" importieren.</p>
                <?php if ($datanormJobStatus && empty($datanormJobStatus['finished'])): ?>
                    <div class="alert alert-info">
                        DATANORM-Import läuft: <?php echo number_format($datanormJobStatus['progress'] ?? 0, 2, ',', '.'); ?>%<br>
                        Neu: <?php echo intval($datanormJobStatus['stats']['created'] ?? 0); ?> |
                        Aktualisiert: <?php echo intval($datanormJobStatus['stats']['updated'] ?? 0); ?> |
                        Ersetzungen: <?php echo intval($datanormJobStatus['stats']['replacements'] ?? 0); ?> |
                        Zuschläge: <?php echo intval($datanormJobStatus['stats']['extras'] ?? 0); ?>
                    </div>
                <?php endif; ?>
                <form method="POST" action="?tab=data" enctype="multipart/form-data">
                    <div class="form-row">
                        <div class="form-group" style="min-width:260px;max-width:100%;">
                            <label for="datanorm_supplier_id">Lieferant für importierte Artikel *</label>
                            <select id="datanorm_supplier_id" name="datanorm_supplier_id" required>
                                <option value="">— Bitte wählen —</option>
                                <?php foreach ($datanormSuppliers as $ds): ?>
                                    <option value="<?php echo (int)$ds['id']; ?>"><?php echo htmlspecialchars($ds['company_name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <?php if (empty($datanormSuppliers)): ?>
                                <div class="hint" style="color:#b45309;">Keine Lieferanten erfasst. Bitte zuerst unter <a href="../suppliers/form.php">Lieferanten</a> mindestens einen Lieferanten anlegen.</div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label>DATANORM Datei</label>
                            <input type="file" name="datanorm_file" accept=".txt,.001,.002,.003,.dat,.datanorm,text/plain" required>
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group" style="max-width: 120px;">
                            <label>Trennzeichen</label>
                            <input type="text" name="datanorm_delimiter" value=";" maxlength="1">
                        </div>
                        <div class="form-group" style="max-width: 160px;">
                            <label>Standard MwSt. (%)</label>
                            <input type="number" name="datanorm_default_tax_rate" value="20" step="0.01">
                        </div>
                        <div class="form-group" style="max-width: 160px;">
                            <label>Standard Einheit</label>
                            <input type="text" name="datanorm_default_unit" value="Stk">
                        </div>
                        <div class="form-group" style="display:flex;align-items:end;">
                            <label><input type="checkbox" name="datanorm_update_existing" value="1"> Bestehende Artikel aktualisieren</label>
                        </div>
                    </div>
                    <div class="form-row">
                        <button type="submit" name="import_datanorm" value="1" class="btn btn-primary" <?php echo empty($datanormSuppliers) ? 'disabled title="Zuerst Lieferant anlegen"' : ''; ?>>📥 DATANORM importieren</button>
                    </div>
                </form>

                <hr style="margin: 20px 0;">
                <form method="POST" action="?tab=data">
                    <div class="form-row">
                        <div class="form-group" style="min-width:260px;max-width:100%;">
                            <label for="datanorm_supplier_id_path">Lieferant für importierte Artikel *</label>
                            <select id="datanorm_supplier_id_path" name="datanorm_supplier_id" required>
                                <option value="">— Bitte wählen —</option>
                                <?php foreach ($datanormSuppliers as $ds): ?>
                                    <option value="<?php echo (int)$ds['id']; ?>"><?php echo htmlspecialchars($ds['company_name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group" style="max-width: 120px;">
                            <label>Trennzeichen</label>
                            <input type="text" name="datanorm_path_delimiter" value="<?php echo htmlspecialchars($_POST['datanorm_path_delimiter'] ?? ';'); ?>" maxlength="1">
                        </div>
                        <div class="form-group" style="max-width: 160px;">
                            <label>Standard MwSt. (%)</label>
                            <input type="number" name="datanorm_path_default_tax_rate" value="<?php echo htmlspecialchars($_POST['datanorm_path_default_tax_rate'] ?? '20'); ?>" step="0.01">
                        </div>
                        <div class="form-group" style="max-width: 160px;">
                            <label>Standard Einheit</label>
                            <input type="text" name="datanorm_path_default_unit" value="<?php echo htmlspecialchars($_POST['datanorm_path_default_unit'] ?? 'Stk'); ?>">
                        </div>
                        <div class="form-group" style="display:flex;align-items:end;">
                            <label><input type="checkbox" name="datanorm_path_update_existing" value="1" <?php echo !empty($_POST['datanorm_path_update_existing']) ? 'checked' : ''; ?>> Bestehende Artikel aktualisieren</label>
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label>Server-Dateipfad (Alternative ohne Upload)</label>
                            <input type="text" id="datanorm_server_path" name="datanorm_server_path" placeholder="/home/.../DATANORM.002" value="<?php echo htmlspecialchars($_POST['datanorm_server_path'] ?? ''); ?>">
                            <div class="hint">Datei vorher per FTP/SFTP auf den Server laden.</div>
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label>Datei aus tmp_datanorm auswählen</label>
                            <select id="datanorm_tmp_pick">
                                <option value="">-- Bitte wählen --</option>
                                <?php foreach ($tmpDatanormMainFiles as $f): ?>
                                    <option value="<?php echo htmlspecialchars($f['full']); ?>"><?php echo htmlspecialchars($f['rel']); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <div class="hint">Durchsucht rekursiv: <?php echo $tmpDatanormBaseDir ? htmlspecialchars(str_replace('\\', '/', $tmpDatanormBaseDir)) : 'tmp_datanorm nicht gefunden'; ?></div>
                        </div>
                    </div>
                    <div class="form-row">
                        <button type="submit" name="import_datanorm_from_path" value="1" class="btn btn-secondary" <?php echo empty($datanormSuppliers) ? 'disabled title="Zuerst Lieferant anlegen"' : ''; ?>>📂 DATANORM von Serverpfad importieren</button>
                    </div>
                </form>
            </div>

            <div class="settings-section">
                <h3>DATANORM Hauptwarengruppen (.WRG)</h3>
                <p class="hint"><strong>Hauptwarengruppen</strong> aus der WRG (S-Sätze) entsprechen dem Feld <strong>A-Satz Index 10</strong> am Artikel. Üblich: <code>S;;&lt;Code&gt;;&lt;Bezeichnung&gt;;…</code> oder <code>S;&lt;Code&gt;;&lt;Bezeichnung&gt;</code>. Es werden die Referenztabelle <code>datanorm_warengruppen</code> und <strong>Artikelkategorien</strong> mit <code>datanorm_code</code> befüllt. Beim DATANORM-Artikelimport wird <code>category_id</code> automatisch aus der Hauptwarengruppe gesetzt (Kategorie wird bei Bedarf aus der Referenz angelegt).</p>
                <form method="POST" action="?tab=data" enctype="multipart/form-data">
                    <div class="form-row">
                        <div class="form-group">
                            <label>WRG-Datei</label>
                            <input type="file" name="wrg_file" accept=".wrg,.txt,text/plain">
                        </div>
                        <div class="form-group" style="max-width:120px;">
                            <label>Trennzeichen</label>
                            <input type="text" name="wrg_delimiter" value=";" maxlength="1">
                        </div>
                    </div>
                    <button type="submit" name="import_datanorm_wrg" value="1" class="btn btn-primary">📥 Hauptwarengruppen (.WRG) importieren</button>
                </form>
                <hr style="margin:16px 0;">
                <form method="POST" action="?tab=data">
                    <div class="form-row">
                        <div class="form-group">
                            <label>Serverpfad WRG</label>
                            <input type="text" id="wrg_server_path" name="wrg_server_path" placeholder="C:/Pfad/DATANORM.WRG" value="<?php echo htmlspecialchars($_POST['wrg_server_path'] ?? ''); ?>" style="width:100%;max-width:560px;">
                        </div>
                        <div class="form-group" style="max-width:120px;">
                            <label>Trennzeichen</label>
                            <input type="text" name="wrg_delimiter" value=";" maxlength="1">
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label>WRG aus tmp_datanorm auswählen</label>
                            <select id="wrg_tmp_pick">
                                <option value="">-- Bitte wählen --</option>
                                <?php foreach ($tmpDatanormWrgFiles as $f): ?>
                                    <option value="<?php echo htmlspecialchars($f['full']); ?>"><?php echo htmlspecialchars($f['rel']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <button type="submit" name="import_datanorm_wrg_path" value="1" class="btn btn-secondary">📂 WRG von Serverpfad</button>
                </form>
            </div>

            <div class="settings-section">
                <h3>DATANORM Set-Stücklisten (DATASETS.*)</h3>
                <p class="hint">Typisch <code>DATASETS.001</code>: <strong>J-Sätze</strong> – Set-Artikel, Positionszeile, Menge, Komponenten-Artikelnummer. <strong>Ersetzt die komplette gespeicherte Stückliste</strong> (alle Sets). Artikel im Stamm erhalten das Kennzeichen „Set“, sofern die Artikelnummer vorkommt.</p>
                <form method="POST" action="?tab=data" enctype="multipart/form-data">
                    <div class="form-row">
                        <div class="form-group">
                            <label>Set-Datei</label>
                            <input type="file" name="sets_file" accept=".001,.002,.003,.txt,.dat,text/plain">
                        </div>
                        <div class="form-group" style="max-width:120px;">
                            <label>Trennzeichen</label>
                            <input type="text" name="sets_delimiter" value=";" maxlength="1">
                        </div>
                    </div>
                    <button type="submit" name="import_datanorm_sets" value="1" class="btn btn-primary">📥 Set-Stücklisten importieren</button>
                </form>
                <hr style="margin:16px 0;">
                <form method="POST" action="?tab=data">
                    <div class="form-row">
                        <div class="form-group">
                            <label>Serverpfad DATASETS</label>
                            <input type="text" id="sets_server_path" name="sets_server_path" placeholder="C:/Pfad/DATASETS.001" value="<?php echo htmlspecialchars($_POST['sets_server_path'] ?? ''); ?>" style="width:100%;max-width:560px;">
                        </div>
                        <div class="form-group" style="max-width:120px;">
                            <label>Trennzeichen</label>
                            <input type="text" name="sets_delimiter" value=";" maxlength="1">
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label>Set-Datei aus tmp_datanorm auswählen</label>
                            <select id="sets_tmp_pick">
                                <option value="">-- Bitte wählen --</option>
                                <?php foreach ($tmpDatanormSetFiles as $f): ?>
                                    <option value="<?php echo htmlspecialchars($f['full']); ?>"><?php echo htmlspecialchars($f['rel']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <button type="submit" name="import_datanorm_sets_path" value="1" class="btn btn-secondary">📂 Sets von Serverpfad</button>
                </form>
            </div>

            <div class="settings-section">
                <h3>Perfex CRM Import (mehrstufig)</h3>
                <p class="hint">
                    Import aus einer Perfex SQL-Sicherung via <strong>Serverpfad</strong> (wie DATANORM).<br>
                    Reihenfolge: <strong>1) Kunden/Kontakte/Projekte</strong> → <strong>2) Perfex Proposals → Angebote, Estimates → Aufträge</strong> (Positionen aus tblitemable) → <strong>3) Rechnungen</strong> (Zahlungsbuchungen; Verknüpfung zu Auftrag/Angebot über Estimate/Deposit-Felder) → <strong>4) Gutschriften</strong>.
                </p>
                <form method="POST" action="?tab=data">
                    <div class="form-row">
                        <div class="form-group" style="min-width:260px;max-width:100%;">
                            <label for="perfex_step">Importschritt</label>
                            <select id="perfex_step" name="perfex_step">
                                <option value="core">1) Kunden, Kontakte, Projekte</option>
                                <option value="offers">2) Angebote (+ Positionen)</option>
                                <option value="invoices">3) Rechnungen (+ Positionen)</option>
                                <option value="credits">4) Gutschriften (+ Positionen)</option>
                            </select>
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label for="perfex_server_path">Serverpfad SQL-Dump</label>
                            <input type="text" id="perfex_server_path" name="perfex_server_path" placeholder="/home/.../perfex_backup.sql" value="<?php echo htmlspecialchars($_POST['perfex_server_path'] ?? ''); ?>" style="width:100%;max-width:760px;">
                            <div class="hint">Datei vorher per FTP/SFTP auf den Server laden.</div>
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label>SQL aus tmp_datanorm auswählen</label>
                            <select id="perfex_tmp_pick">
                                <option value="">-- Bitte wählen --</option>
                                <?php foreach ($tmpPerfexSqlFiles as $f): ?>
                                    <option value="<?php echo htmlspecialchars($f['full']); ?>"><?php echo htmlspecialchars($f['rel']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <button type="submit" name="import_perfex_step" value="1" class="btn btn-primary">🧩 Perfex Schritt importieren</button>
                </form>
            </div>

            <div class="settings-section">
                <h3>Werkseinstellungen</h3>
                <p class="hint">Loescht alle fachlichen Daten und setzt das System auf Ausgangszustand zurueck.</p>
                <form method="POST" action="?tab=data">
                    <button type="submit" name="factory_reset" value="1" class="btn btn-danger" onclick="return confirm('ACHTUNG: Das setzt den Produktivmandanten auf Werkseinstellungen zurueck. Fortfahren?')">⚠ Auf Werkseinstellungen zuruecksetzen</button>
                </form>
            </div>
        </div>
    </main>
    <?php if ($datanormJobStatus && empty($datanormJobStatus['finished']) && !empty($_GET['run_datanorm'])): ?>
        <script>
            setTimeout(function() {
                window.location.href = '?tab=data&run_datanorm=<?php echo urlencode($_GET['run_datanorm']); ?>';
            }, 3500);
        </script>
    <?php endif; ?>
    <script>
        (function () {
            function bindPicker(selectId, inputId) {
                var select = document.getElementById(selectId);
                var input = document.getElementById(inputId);
                if (!select || !input) return;
                select.addEventListener('change', function () {
                    if (select.value) input.value = select.value;
                });
            }
            bindPicker('datanorm_tmp_pick', 'datanorm_server_path');
            bindPicker('wrg_tmp_pick', 'wrg_server_path');
            bindPicker('sets_tmp_pick', 'sets_server_path');
            bindPicker('perfex_tmp_pick', 'perfex_server_path');
        })();
    </script>
    
    <?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
