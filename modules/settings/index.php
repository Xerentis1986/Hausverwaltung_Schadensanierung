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
require_once __DIR__ . '/mail_settings.class.php';
require_once __DIR__ . '/backup_settings.class.php';
require_once __DIR__ . '/system_backup_service.class.php';
require_once __DIR__ . '/perfex_import.class.php';
require_once __DIR__ . '/../privacy/privacy.class.php';
require_once __DIR__ . '/../privacy/gdpr_ops.class.php';
require_once __DIR__ . '/../import/sharepoint_import.class.php';
require_once __DIR__ . '/../import/sharepoint_graph.class.php';
$appSecFile = __DIR__ . '/../../includes/app_security.php';
if (is_file($appSecFile)) {
    require_once $appSecFile;
}

try {
    initDatabase();
} catch (Exception $e) {
    die('<h2>Datenbank-Fehler</h2><p>' . htmlspecialchars($e->getMessage()) . '</p>');
}

Auth::requireLogin();
Auth::requireAdmin();

$moduleManagerPath = __DIR__ . '/../../core/Module/ModuleManager.php';
if (is_file($moduleManagerPath)) {
    require_once $moduleManagerPath;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && is_file($moduleManagerPath)) {
    if (!empty($_POST['module_action']) && !empty($_POST['module_slug'])) {
        $slug = preg_replace('/[^a-z0-9_]/', '', (string) $_POST['module_slug']);
        $action = (string) $_POST['module_action'];
        $result = ['success' => false, 'message' => 'Unbekannte Aktion'];
        if ($action === 'install') {
            $result = ModuleManager::install($slug);
        } elseif ($action === 'activate') {
            $result = ModuleManager::activate($slug);
        } elseif ($action === 'deactivate') {
            $result = ModuleManager::deactivate($slug);
        } elseif ($action === 'uninstall') {
            $result = ModuleManager::uninstall($slug);
        }
        $param = $result['success'] ? 'success' : 'error';
        header('Location: ?tab=extensions&' . $param . '=' . urlencode($result['message']));
        exit;
    }
    if (!empty($_POST['upload_module_zip']) && !empty($_FILES['module_zip']['tmp_name'])) {
        $tmp = $_FILES['module_zip']['tmp_name'];
        $result = ModuleManager::installFromZip($tmp);
        $param = $result['success'] ? 'success' : 'error';
        header('Location: ?tab=extensions&' . $param . '=' . urlencode($result['message']));
        exit;
    }
}

$success = $_GET['success'] ?? '';
$error = $_GET['error'] ?? '';
$activeTab = $_GET['tab'] ?? 'company';
$showBackupCronHint = false;
$dataGroups = Settings::getDataGroups();
$datanormJobStatus = null;
$datanormBatches = [];
$datanormReportHtml = null;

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

// Helix-Einstellungen speichern
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_assistant_settings'])) {
    require_once __DIR__ . '/../assistant/assistant_settings.class.php';
    require_once __DIR__ . '/../assistant/assistant_memory.class.php';
    require_once __DIR__ . '/../assistant/assistant_knowledge.class.php';
    require_once __DIR__ . '/../assistant/assistant_erp_handbook.class.php';
    require_once __DIR__ . '/../assistant/assistant_presets.class.php';
    $asstSave = AssistantSettings::save($_POST);
    if (!empty($_POST['assistant_delete_memory_id'])) {
        AssistantMemory::delete((int) $_POST['assistant_delete_memory_id']);
        $asstSave['message'] = 'Helix-Memory-Eintrag gelöscht.';
    }
    if (!empty($_POST['assistant_clear_memory'])) {
        $n = AssistantMemory::clearAll();
        $asstSave['message'] = 'Helix-Memory geleert (' . $n . ' Einträge).';
    }
    if (!empty($_POST['assistant_refresh_knowledge'])) {
        $kr = AssistantKnowledge::maybeIndex(true);
        $hb = AssistantErpHandbook::maybeRebuild(true);
        $asstSave['message'] = trim(($kr['message'] ?? 'Wissen aktualisiert.') . ' ' . ($hb['message'] ?? ''));
    }
    if (!empty($_POST['assistant_start_article_research'])) {
        require_once __DIR__ . '/../assistant/assistant_article_research.class.php';
        if (!AssistantSettings::hasLlm()) {
            $asstSave = ['ok' => false, 'message' => 'API-Key erforderlich für Artikel-Recherche.'];
        } else {
            $rr = AssistantArticleResearch::runBatch(8, 'batch');
            $asstSave = [
                'ok' => !empty($rr['ran']),
                'message' => (string) ($rr['message'] ?? 'Artikel-Recherche beendet.'),
            ];
        }
    }
    if (!empty($_POST['assistant_save_preset'])) {
        $editId = (int) ($_POST['preset_id'] ?? 0);
        $payload = [
            'from_form' => 1,
            'name' => (string) ($_POST['preset_name'] ?? ''),
            'description' => (string) ($_POST['preset_description'] ?? ''),
            'category' => (string) ($_POST['preset_category'] ?? 'allgemein'),
            'prompt_text' => (string) ($_POST['preset_prompt_text'] ?? ''),
            'params_json' => (string) ($_POST['preset_params_json'] ?? ''),
            'keywords_json' => (string) ($_POST['preset_keywords'] ?? ''),
            'sort_order' => (int) ($_POST['preset_sort_order'] ?? 100),
            'is_active' => !empty($_POST['preset_is_active']) ? 1 : 0,
        ];
        $asstSave = AssistantPresets::save($payload, $editId > 0 ? $editId : null);
    }
    if (!empty($_POST['assistant_delete_preset_id'])) {
        $asstSave = AssistantPresets::delete((int) $_POST['assistant_delete_preset_id']);
    }
    $param = !empty($asstSave['ok']) ? 'success' : 'error';
    header('Location: ?tab=assistant&' . $param . '=' . urlencode((string) ($asstSave['message'] ?? 'Gespeichert')));
    exit;
}

// E-Mail / SMTP speichern
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_mail_settings'])) {
    $mailSave = MailSettings::save($_POST);
    if (!empty($mailSave['ok'])) {
        header('Location: ?tab=email&success=' . urlencode((string) $mailSave['message']));
    } else {
        header('Location: ?tab=email&error=' . urlencode((string) ($mailSave['message'] ?? 'Speichern fehlgeschlagen')));
    }
    exit;
}

// SMTP-Test
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['test_mail_settings'])) {
    $testRes = MailSettings::sendTestEmail((string) ($_POST['test_email'] ?? ''));
    $param = !empty($testRes['ok']) ? 'success' : 'error';
    header('Location: ?tab=email&' . $param . '=' . urlencode((string) ($testRes['message'] ?? 'Unbekannter Fehler')));
    exit;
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

// Artikeleinheit speichern
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_unit'])) {
    require_once __DIR__ . '/article_unit.class.php';
    $id = !empty($_POST['unit_id']) ? (int)$_POST['unit_id'] : null;
    $result = ArticleUnit::save([
        'code' => $_POST['unit_code'] ?? '',
        'name' => $_POST['unit_name'] ?? '',
        'sort_order' => (int)($_POST['unit_sort_order'] ?? 0),
        'is_default' => isset($_POST['unit_is_default']) ? 1 : 0,
        'is_active' => isset($_POST['unit_is_active']) ? 1 : 0,
    ], $id);
    $success = !empty($result['success']) ? 'Einheit gespeichert' : ($result['message'] ?? 'Einheit konnte nicht gespeichert werden');
    if (empty($result['success'])) {
        $error = $success;
        $success = '';
    }
}

if (isset($_GET['delete_unit'])) {
    require_once __DIR__ . '/article_unit.class.php';
    if (!ArticleUnit::delete((int)$_GET['delete_unit'])) {
        header('Location: ?tab=units&error=Einheit konnte nicht gelöscht werden');
        exit;
    }
    header('Location: ?tab=units&success=Einheit gelöscht');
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
    Settings::saveDocumentArticlePhotoSettings($_POST);
    $success = 'Belegtexte gespeichert';
}

// Modulrechte pro Benutzerrolle
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_module_permissions'])) {
    $postedPermissions = $_POST['module_permissions'] ?? [];
    Settings::saveModulePermissions(is_array($postedPermissions) ? $postedPermissions : []);
    $postedFieldAppOnly = $_POST['role_field_app_only'] ?? [];
    Settings::saveRoleFieldAppOnly(is_array($postedFieldAppOnly) ? $postedFieldAppOnly : []);
    $success = 'Modulrechte gespeichert';
}

// Modul-Rollout-Status (nur Master)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_module_rollout'])) {
    require_once __DIR__ . '/../../includes/ModuleRollout.php';
    if (!Auth::isMasterUser()) {
        header('Location: ?tab=module&error=' . urlencode('Keine Berechtigung für Modul-Status.'));
        exit;
    }
    $postedRollout = $_POST['module_rollout'] ?? [];
    ModuleRollout::saveFromPost(is_array($postedRollout) ? $postedRollout : []);
    header('Location: ?tab=rollout&success=' . urlencode('Modul-Status gespeichert.'));
    exit;
}

// HelloCash / POS
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_hellocash'])) {
    require_once __DIR__ . '/../pos/pos_settings.class.php';
    PosSettings::save($_POST);
    header('Location: ?tab=hellocash&success=' . urlencode('HelloCash-Einstellungen gespeichert.'));
    exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['test_hellocash'])) {
    require_once __DIR__ . '/../pos/pos_settings.class.php';
    require_once __DIR__ . '/../pos/hellocash_client.class.php';
    if (!empty($_POST['hellocash_api_token'])) {
        PosSettings::save(['hellocash_api_token' => $_POST['hellocash_api_token']]);
    }
    $testClient = new HelloCashClient(
        trim((string) ($_POST['hellocash_api_token'] ?? PosSettings::getApiToken())),
        trim((string) ($_POST['hellocash_base_url'] ?? PosSettings::getBaseUrl()))
    );
    $testRes = $testClient->testConnection();
    $param = $testRes['success'] ? 'success' : 'error';
    header('Location: ?tab=hellocash&' . $param . '=' . urlencode((string) ($testRes['message'] ?? 'Test abgeschlossen')));
    exit;
}

// Navigation / Menü
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_nav_menu_layout'])) {
    require_once __DIR__ . '/../../includes/navigation_config.php';
    NavigationConfig::saveFromPost($_POST);
    header('Location: ?tab=navigation&success=' . urlencode('Menü-Konfiguration gespeichert.'));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['reset_nav_menu_layout'])) {
    require_once __DIR__ . '/../../includes/navigation_config.php';
    Settings::set(NavigationConfig::SETTING_KEY, '');
    header('Location: ?tab=navigation&success=' . urlencode('Menü auf Standard zurückgesetzt.'));
    exit;
}

// Modul-Lizenzen
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['start_module_trial'])) {
    require_once __DIR__ . '/../../includes/License.php';
    $moduleKey = trim((string) ($_POST['module_key'] ?? ''));
    $result = License::startModuleTrial($moduleKey);
    $param = $result['status'] === 'success' ? 'success' : 'error';
    header('Location: ?tab=licenses&module=' . urlencode($moduleKey) . '&' . $param . '=' . urlencode((string) $result['message']));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['reset_module_trial'])) {
    require_once __DIR__ . '/../../includes/License.php';
    $moduleKey = trim((string) ($_POST['module_key'] ?? ''));
    if (!Auth::isMasterUser()) {
        header('Location: ?tab=licenses&module=' . urlencode($moduleKey) . '&error=' . urlencode('Keine Berechtigung für diese Aktion.'));
        exit;
    }
    $result = License::resetModuleTrial($moduleKey);
    $param = $result['status'] === 'success' ? 'success' : 'error';
    header('Location: ?tab=licenses&module=' . urlencode($moduleKey) . '&' . $param . '=' . urlencode((string) $result['message']));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['deactivate_module_license'])) {
    require_once __DIR__ . '/../../includes/License.php';
    $moduleKey = trim((string) ($_POST['module_key'] ?? ''));
    $result = License::deactivateModule($moduleKey);
    $param = $result['status'] === 'success' ? 'success' : 'error';
    header('Location: ?tab=licenses&' . $param . '=' . urlencode((string) $result['message']));
    exit;
}

// Projektrechte (Einsatzplanung / Beträge)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_project_field_permissions'])) {
    require_once __DIR__ . '/../../includes/project_field_permissions.php';
    $posted = $_POST['project_field_permissions'] ?? [];
    ProjectFieldPermissions::savePermissions(is_array($posted) ? $posted : []);
    $success = 'Projektrechte gespeichert';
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

// System-Backup Einstellungen
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_backup_settings'])) {
    $result = BackupSettings::save($_POST);
    if ($result['ok']) {
        $success = $result['message'];
        $showBackupCronHint = true;
    } else {
        $error = $result['message'];
    }
    $activeTab = 'backup';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['test_backup_connection'])) {
    $saveResult = BackupSettings::save($_POST);
    if (!$saveResult['ok']) {
        $error = $saveResult['message'];
    } else {
        $result = SystemBackupService::testConnection();
        if ($result['ok']) {
            $success = $result['message'];
        } else {
            $error = 'Verbindungstest fehlgeschlagen: ' . $result['message'];
        }
    }
    $activeTab = 'backup';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['run_backup_now'])) {
    $saveResult = BackupSettings::save($_POST);
    if (!$saveResult['ok']) {
        $error = $saveResult['message'];
    } else {
        $result = SystemBackupService::createAndStore(false);
        if ($result['ok']) {
            $success = $result['message'];
        } else {
            $error = $result['message'];
        }
    }
    $activeTab = 'backup';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['download_backup_now'])) {
    try {
        BackupSettings::save($_POST);
        $zipPath = SystemBackupService::createArchive();
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="' . basename($zipPath) . '"');
        header('Content-Length: ' . filesize($zipPath));
        readfile($zipPath);
        exit;
    } catch (Throwable $e) {
        $error = 'Backup-Download fehlgeschlagen: ' . $e->getMessage();
        $activeTab = 'backup';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['restore_system_backup'])) {
    try {
        if (empty($_FILES['system_backup_file']['tmp_name'])) {
            throw new Exception('Bitte eine Backup-ZIP-Datei wählen.');
        }
        $result = SystemBackupService::restoreFromZip($_FILES['system_backup_file']['tmp_name']);
        if ($result['ok']) {
            $success = $result['message'];
        } else {
            $error = $result['message'];
        }
    } catch (Throwable $e) {
        $error = 'Restore fehlgeschlagen: ' . $e->getMessage();
    }
    $activeTab = 'backup';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['restore_local_backup'])) {
    try {
        $name = basename((string) ($_POST['local_backup_file'] ?? ''));
        if ($name === '' || !preg_match('/^MasterDeskPro_backup_[0-9_]+\\.zip$/', $name)) {
            throw new Exception('Ungültige Backup-Datei.');
        }
        $path = BackupSettings::localBackupDir() . '/' . $name;
        $result = SystemBackupService::restoreFromZip($path);
        if ($result['ok']) {
            $success = $result['message'];
        } else {
            $error = $result['message'];
        }
    } catch (Throwable $e) {
        $error = 'Restore fehlgeschlagen: ' . $e->getMessage();
    }
    $activeTab = 'backup';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_last_backup_for_test'])) {
    try {
        $result = SystemBackupService::deleteLastBackupForTest();
        if ($result['ok']) {
            $success = $result['message'];
        } else {
            $error = $result['message'];
        }
    } catch (Throwable $e) {
        $error = 'Löschen fehlgeschlagen: ' . $e->getMessage();
    }
    $activeTab = 'backup';
}

if (isset($_GET['download_local_backup'])) {
    $name = basename((string) $_GET['download_local_backup']);
    if ($name !== '' && preg_match('/^MasterDeskPro_backup_[0-9_]+\\.zip$/', $name)) {
        $path = BackupSettings::localBackupDir() . '/' . $name;
        if (is_file($path)) {
            header('Content-Type: application/zip');
            header('Content-Disposition: attachment; filename="' . $name . '"');
            header('Content-Length: ' . filesize($path));
            readfile($path);
            exit;
        }
    }
    $error = 'Backup-Datei nicht gefunden.';
    $activeTab = 'backup';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_privacy_settings'])) {
    $privacyKeys = [
        'privacy_controller_name', 'privacy_controller_email', 'privacy_controller_address',
        'privacy_avv_processor', 'privacy_notice_text', 'privacy_avv_text', 'privacy_tom_text',
    ];
    foreach ($privacyKeys as $pk) {
        Settings::set($pk, (string) ($_POST[$pk] ?? ''));
    }
    $success = 'Datenschutz-Einstellungen gespeichert.';
    $activeTab = 'privacy';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_gdpr_ops'])) {
    GdprOps::saveSettings($_POST);
    $success = 'Aufbewahrungsfristen und VVT-Text gespeichert.';
    $activeTab = 'privacy';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_vvt_row'])) {
    $vvtRes = GdprOps::saveVvtRow($_POST);
    $success = !empty($vvtRes['ok']) ? $vvtRes['message'] : '';
    $error = empty($vvtRes['ok']) ? ($vvtRes['message'] ?? '') : $error;
    $activeTab = 'privacy';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_security_settings'])) {
    if (class_exists('AppSecurity')) {
        AppSecurity::saveFromPost($_POST);
    } else {
        Settings::set('mfa_required_global', !empty($_POST['mfa_required_global']) ? '1' : '0');
    }
    $success = 'Sicherheitseinstellungen gespeichert.';
    $activeTab = 'security';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_sp_graph'])) {
    $gSave = SharePointGraph::saveSettings($_POST);
    $success = $gSave['message'] ?? 'Gespeichert.';
    $activeTab = 'import';
    if (!empty($_POST['test_sp_graph'])) {
        $gTest = SharePointGraph::testAndList();
        if (!empty($gTest['ok'])) {
            $success = $gTest['message'];
            $graphLists = $gTest['lists'] ?? [];
        } else {
            $error = $gTest['message'] ?? 'Test fehlgeschlagen.';
            $success = '';
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_sp_graph_map'])) {
    $mapType = (string) ($_POST['sp_graph_map_type'] ?? 'customers');
    $map = $_POST['sp_map'] ?? [];
    if ($mapType === 'projects') {
        Settings::set('sp_graph_map_projects', json_encode($map, JSON_UNESCAPED_UNICODE));
    } else {
        Settings::set('sp_graph_map_customers', json_encode($map, JSON_UNESCAPED_UNICODE));
    }
    $success = 'Spaltenzuordnung gespeichert.';
    $activeTab = 'import';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['sp_graph_fetch_map'])) {
    $activeTab = 'import';
    $fetchType = (string) $_POST['sp_graph_fetch_map'];
    $listId = $fetchType === 'projects'
        ? (string) Settings::get('sp_graph_list_projects', '')
        : (string) Settings::get('sp_graph_list_customers', '');
    $fetched = SharePointGraph::fetchListRows($listId);
    if (!empty($fetched['ok'])) {
        $graphMapHeaders = $fetched['headers'] ?? [];
        $graphMapType = $fetchType === 'projects' ? 'projects' : 'customers';
        $graphMapValues = $fetchType === 'projects'
            ? (SharePointGraph::settings()['map_projects'] ?? [])
            : (SharePointGraph::settings()['map_customers'] ?? []);
        if ($graphMapValues === []) {
            $graphMapValues = SharePointImport::suggestMapping($graphMapHeaders, $graphMapType);
        }
        $success = $fetched['message'];
    } else {
        $error = $fetched['message'] ?? 'Liste konnte nicht gelesen werden.';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['sp_graph_repeat'])) {
    $activeTab = 'import';
    $repType = (string) $_POST['sp_graph_repeat'] === 'projects' ? 'projects' : 'customers';
    $dup = (string) Settings::get('sp_graph_on_duplicate', 'skip');
    $imp = SharePointGraph::importType($repType, [], $dup);
    if (!empty($imp['ok'])) {
        $success = $imp['message'] ?? 'Import abgeschlossen.';
    } else {
        $error = $imp['message'] ?? 'Graph-Import fehlgeschlagen. CSV bleibt als Alternative.';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['verify_local_backup'])) {
    $activeTab = 'backup';
    $name = basename((string) ($_POST['local_backup_file'] ?? ''));
    if ($name !== '' && preg_match('/^MasterDeskPro_backup_[0-9_]+\\.zip$/', $name)) {
        $path = BackupSettings::localBackupDir() . '/' . $name;
        $chk = SystemBackupService::verifyArchive($path);
        if (!empty($chk['ok'])) {
            $success = $chk['message'];
        } else {
            $error = $chk['message'] ?? 'Prüfung fehlgeschlagen.';
        }
    } else {
        $error = 'Bitte eine lokale Backup-Datei wählen.';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['test_restore_local_backup'])) {
    $activeTab = 'backup';
    $name = basename((string) ($_POST['local_backup_file'] ?? ''));
    if ($name !== '' && preg_match('/^MasterDeskPro_backup_[0-9_]+\\.zip$/', $name)) {
        $path = BackupSettings::localBackupDir() . '/' . $name;
        $chk = SystemBackupService::testRestoreWithoutApply($path);
        if (!empty($chk['ok'])) {
            $success = $chk['message'];
        } else {
            $error = $chk['message'] ?? 'Test fehlgeschlagen.';
        }
    } else {
        $error = 'Bitte eine lokale Backup-Datei wählen.';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['verify_uploaded_backup'])) {
    $activeTab = 'backup';
    $tmp = (string) ($_FILES['system_backup_file']['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        $error = 'Bitte eine ZIP-Datei wählen.';
    } else {
        $mode = (string) ($_POST['verify_uploaded_backup'] ?? 'verify');
        $chk = $mode === 'test'
            ? SystemBackupService::testRestoreWithoutApply($tmp)
            : SystemBackupService::verifyArchive($tmp);
        if (!empty($chk['ok'])) {
            $success = $chk['message'];
        } else {
            $error = $chk['message'] ?? 'Prüfung fehlgeschlagen.';
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['sp_import_cancel'])) {
    if (!empty($_SESSION['sp_import']['tmp']) && is_file($_SESSION['sp_import']['tmp'])) {
        @unlink($_SESSION['sp_import']['tmp']);
    }
    unset($_SESSION['sp_import']);
    $activeTab = 'import';
    $success = 'Import abgebrochen.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['sp_import_upload'])) {
    $activeTab = 'import';
    $loaded = SharePointImport::loadUpload($_FILES['sp_file'] ?? [], (string) ($_POST['sp_type'] ?? 'customers'));
    if (empty($loaded['ok'])) {
        $error = $loaded['message'] ?? 'Import fehlgeschlagen.';
    } else {
        if (!empty($_SESSION['sp_import']['tmp']) && is_file($_SESSION['sp_import']['tmp']) && $_SESSION['sp_import']['tmp'] !== $loaded['tmp']) {
            @unlink($_SESSION['sp_import']['tmp']);
        }
        $_SESSION['sp_import'] = [
            'tmp' => $loaded['tmp'],
            'type' => $loaded['type'],
            'headers' => $loaded['headers'],
            'map' => SharePointImport::suggestMapping($loaded['headers'], $loaded['type']),
            'on_duplicate' => 'skip',
            'row_count' => count($loaded['rows'] ?? []),
        ];
        $success = $loaded['message'];
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && (isset($_POST['sp_import_map']) || isset($_POST['sp_preview']) || isset($_POST['sp_execute']))) {
    $activeTab = 'import';
    if (empty($_SESSION['sp_import']['tmp']) || !is_file($_SESSION['sp_import']['tmp'])) {
        $error = 'Keine Importdatei in der Sitzung. Bitte erneut hochladen.';
    } else {
        $_SESSION['sp_import']['map'] = $_POST['map'] ?? ($_SESSION['sp_import']['map'] ?? []);
        $_SESSION['sp_import']['on_duplicate'] = (string) ($_POST['on_duplicate'] ?? 'skip');
        $tmp = $_SESSION['sp_import']['tmp'];
        $ext = strtolower(pathinfo($tmp, PATHINFO_EXTENSION));
        $parsed = $ext === 'xlsx' ? SharePointImport::parseXlsx($tmp) : SharePointImport::parseCsv($tmp);
        if (isset($_POST['sp_execute'])) {
            $importResult = SharePointImport::execute(
                (string) $_SESSION['sp_import']['type'],
                $parsed['headers'],
                $parsed['rows'],
                $_SESSION['sp_import']['map'],
                (string) $_SESSION['sp_import']['on_duplicate']
            );
            if (!empty($importResult['ok'])) {
                $success = $importResult['message'];
            } else {
                $error = $importResult['message'] ?? 'Import fehlgeschlagen.';
            }
            if (!empty($_SESSION['sp_import']['tmp'])) {
                @unlink($_SESSION['sp_import']['tmp']);
            }
            unset($_SESSION['sp_import']);
        } else {
            $importPreview = SharePointImport::preview(
                (string) $_SESSION['sp_import']['type'],
                $parsed['headers'],
                $parsed['rows'],
                $_SESSION['sp_import']['map']
            );
            $success = 'Vorschau aktualisiert.';
        }
    }
}

if (isset($_GET['download_backup_sync_app']) && $_GET['download_backup_sync_app'] === '1') {
    try {
        $zipPath = SystemBackupService::createBackupSyncArchive();
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="MasterDeskBackupSync.zip"');
        header('Content-Length: ' . filesize($zipPath));
        readfile($zipPath);
        @unlink($zipPath);
        exit;
    } catch (Throwable $e) {
        $error = 'Windows-App Download fehlgeschlagen: ' . $e->getMessage();
        $activeTab = 'backup';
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
                'require_confirm' => empty($_POST['datanorm_auto_apply']),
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
                'require_confirm' => empty($_POST['datanorm_path_auto_apply']) && empty($_POST['datanorm_auto_apply']),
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

// DATANORM: Abbruch / Verwerfen / Bestätigen / Undo
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cancel_datanorm']) && !empty($_POST['datanorm_token'])) {
    try {
        Settings::cancelDatanormImportJob($_POST['datanorm_token']);
        $success = 'DATANORM-Import wurde abgebrochen.';
    } catch (Exception $e) {
        $error = 'Abbruch fehlgeschlagen: ' . $e->getMessage();
    }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['discard_datanorm']) && !empty($_POST['datanorm_token'])) {
    try {
        Settings::discardDatanormImportJob($_POST['datanorm_token']);
        $success = 'DATANORM-Vorschau verworfen.';
    } catch (Exception $e) {
        $error = 'Verwerfen fehlgeschlagen: ' . $e->getMessage();
    }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['confirm_datanorm']) && !empty($_POST['datanorm_token'])) {
    header('Location: ?tab=data&confirm_datanorm=' . urlencode($_POST['datanorm_token']));
    exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['undo_datanorm']) && !empty($_POST['datanorm_token'])) {
    try {
        Settings::undoDatanormImportJob($_POST['datanorm_token']);
        $success = 'DATANORM-Import wurde rückgängig gemacht.';
    } catch (Exception $e) {
        $error = 'Rückgängig fehlgeschlagen: ' . $e->getMessage();
    }
}

if ($activeTab === 'data' && !empty($_GET['datanorm_report_download'])) {
    try {
        $csvPath = Settings::getDatanormImportReportCsvPath($_GET['datanorm_report_download']);
        if (!$csvPath || !file_exists($csvPath)) {
            throw new Exception('CSV-Bericht nicht gefunden.');
        }
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="datanorm_report_' . preg_replace('/[^a-zA-Z0-9_\-]/', '', basename($_GET['datanorm_report_download'])) . '.csv"');
        readfile($csvPath);
        exit;
    } catch (Exception $e) {
        $error = 'Bericht-Download fehlgeschlagen: ' . $e->getMessage();
    }
}

if ($activeTab === 'data' && !empty($_GET['datanorm_report_pdf'])) {
    try {
        $pdfPath = Settings::getDatanormImportReportPdfPath($_GET['datanorm_report_pdf']);
        if (!$pdfPath || !file_exists($pdfPath)) {
            throw new Exception('PDF-Bericht nicht gefunden. PDF wird erst nach der Übernahme erzeugt.');
        }
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="datanorm_report_' . preg_replace('/[^a-zA-Z0-9_\-]/', '', basename($_GET['datanorm_report_pdf'])) . '.pdf"');
        header('Content-Length: ' . filesize($pdfPath));
        readfile($pdfPath);
        exit;
    } catch (Exception $e) {
        $error = 'PDF-Bericht-Download fehlgeschlagen: ' . $e->getMessage();
    }
}

if ($activeTab === 'data' && !empty($_GET['datanorm_report'])) {
    try {
        $datanormReportHtml = Settings::getDatanormImportReportHtml($_GET['datanorm_report']);
    } catch (Exception $e) {
        $error = 'Bericht konnte nicht geladen werden: ' . $e->getMessage();
    }
}

if ($activeTab === 'data' && !empty($_GET['run_datanorm'])) {
    try {
        $datanormJobStatus = Settings::processDatanormImportJob($_GET['run_datanorm']);
        $phase = $datanormJobStatus['phase'] ?? '';
        if (!empty($datanormJobStatus['error'])) {
            $error = 'DATANORM-Import fehlgeschlagen: ' . $datanormJobStatus['error'];
        } elseif ($phase === 'awaiting_confirm') {
            $stats = $datanormJobStatus['stats'] ?? [];
            $success = 'DATANORM-Vorschau fertig. Geplant neu: ' . (int)($stats['created'] ?? 0)
                . ', aktualisieren: ' . (int)($stats['updated'] ?? 0)
                . ', Ersetzungen: ' . (int)($stats['replacements'] ?? 0)
                . ', Zuschläge: ' . (int)($stats['extras'] ?? 0)
                . ', übersprungen: ' . (int)($stats['skipped'] ?? 0)
                . '. Bitte übernehmen oder verwerfen.';
        } elseif ($phase === 'completed' && !empty($datanormJobStatus['finished'])) {
            $stats = $datanormJobStatus['stats'] ?? [];
            $success = 'DATANORM-Import abgeschlossen. Neu: ' . (int)($stats['created'] ?? 0)
                . ', Aktualisiert: ' . (int)($stats['updated'] ?? 0)
                . ', Ersetzungen: ' . (int)($stats['replacements'] ?? 0)
                . ', Zuschläge: ' . (int)($stats['extras'] ?? 0)
                . ', Übersprungen: ' . (int)($stats['skipped'] ?? 0);
        } elseif ($phase === 'cancelled') {
            $success = 'DATANORM-Import wurde abgebrochen.';
        }
    } catch (Exception $e) {
        $error = 'DATANORM-Import fehlgeschlagen: ' . $e->getMessage();
    }
}

if ($activeTab === 'data' && !empty($_GET['confirm_datanorm'])) {
    try {
        $datanormJobStatus = Settings::confirmDatanormImportJob($_GET['confirm_datanorm']);
        $phase = $datanormJobStatus['phase'] ?? '';
        if ($phase === 'completed') {
            $stats = $datanormJobStatus['apply_stats'] ?? ($datanormJobStatus['stats'] ?? []);
            $success = 'DATANORM-Import übernommen. Neu: ' . (int)($stats['created'] ?? 0)
                . ', Aktualisiert: ' . (int)($stats['updated'] ?? 0)
                . ', Ersetzungen: ' . (int)($stats['replacements'] ?? 0)
                . ', Zuschläge: ' . (int)($stats['extras'] ?? 0);
        } elseif ($phase === 'applying') {
            $success = 'DATANORM-Übernahme läuft …';
        }
    } catch (Exception $e) {
        $error = 'DATANORM-Übernahme fehlgeschlagen: ' . $e->getMessage();
    }
}

if ($activeTab === 'data') {
    try {
        $datanormBatches = Settings::listDatanormImportBatches(25);
    } catch (Throwable $e) {
        $datanormBatches = [];
    }
}

// Daten laden
$company = Settings::getCompanyData();
MailSettings::maybeImportLegacyConfig();
$mailSettings = MailSettings::getAllForForm();
$backupSettings = BackupSettings::getAllForForm();
$localBackups = SystemBackupService::listLocalBackups();
$backupSyncDir = SystemBackupService::backupSyncDir();
$backupSyncAvailable = $backupSyncDir !== null;
if (!isset($importPreview)) {
    $importPreview = [];
}
if (!isset($importResult)) {
    $importResult = [];
}
$importState = $_SESSION['sp_import'] ?? null;
if (is_array($importState) && empty($importState['headers']) && !empty($importState['tmp']) && is_file($importState['tmp'])) {
    $ext = strtolower(pathinfo($importState['tmp'], PATHINFO_EXTENSION));
    $parsedState = $ext === 'xlsx' ? SharePointImport::parseXlsx($importState['tmp']) : SharePointImport::parseCsv($importState['tmp']);
    $importState['headers'] = $parsedState['headers'];
    $importState['rows'] = $parsedState['rows'];
    $_SESSION['sp_import']['headers'] = $parsedState['headers'];
} elseif (is_array($importState) && empty($importState['rows']) && !empty($importState['tmp']) && is_file($importState['tmp'])) {
    $ext = strtolower(pathinfo($importState['tmp'], PATHINFO_EXTENSION));
    $parsedState = $ext === 'xlsx' ? SharePointImport::parseXlsx($importState['tmp']) : SharePointImport::parseCsv($importState['tmp']);
    $importState['rows'] = $parsedState['rows'];
}
$mfaGlobalRequired = (string) Settings::get('mfa_required_global', '0') === '1';
$privacySettings = [
    'privacy_controller_name' => Settings::get('privacy_controller_name', (string) ($company['name'] ?? '')),
    'privacy_controller_email' => Settings::get('privacy_controller_email', (string) ($company['email'] ?? '')),
    'privacy_controller_address' => Settings::get(
        'privacy_controller_address',
        trim(($company['street'] ?? '') . ', ' . ($company['zip'] ?? '') . ' ' . ($company['city'] ?? ''))
    ),
    'privacy_avv_processor' => Settings::get('privacy_avv_processor', ''),
    'privacy_notice_text' => Settings::get('privacy_notice_text', PrivacyService::defaultNoticeText()),
    'privacy_avv_text' => Settings::get('privacy_avv_text', PrivacyService::defaultAvvText()),
    'privacy_tom_text' => Settings::get('privacy_tom_text', PrivacyService::defaultTomText()),
    'privacy_vvt_text' => Settings::get('privacy_vvt_text', class_exists('GdprOps') ? GdprOps::defaultVvtText() : ''),
];
$gdprOpsSettings = class_exists('GdprOps') ? GdprOps::settings() : [];
$gdprVvtRows = class_exists('GdprOps') ? GdprOps::listVvt() : [];
$securitySettings = class_exists('AppSecurity') ? AppSecurity::formValues() : ['mfa_required_global' => $mfaGlobalRequired];
$graphSettings = class_exists('SharePointGraph') ? SharePointGraph::settings() : [];
if (!isset($graphLists)) {
    $graphLists = [];
}
if (!isset($graphMapHeaders)) {
    $graphMapHeaders = [];
}
if (!isset($graphMapType)) {
    $graphMapType = 'customers';
}
if (!isset($graphMapValues)) {
    $graphMapValues = [];
}
$privacyUsers = [];
try {
    $privacyUsers = Auth::getAllUsers() ?: [];
} catch (Throwable $e) {
    $privacyUsers = [];
}
$taxRates = db()->fetchAll("SELECT * FROM tax_rates ORDER BY rate DESC");
require_once __DIR__ . '/article_unit.class.php';
ArticleUnit::ensureTable();
$articleUnits = ArticleUnit::getAll();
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
$editUnit = null;
if (isset($_GET['edit_unit'])) {
    $editUnit = db()->fetchOne("SELECT * FROM article_units WHERE id = ?", [(int)$_GET['edit_unit']]);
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
$docArticlePhotoMode = Settings::getDocumentArticlePhotoMode();
$docArticlePhotoDocs = Settings::getDocumentArticlePhotoDocs();
$moduleRoles = Settings::getUserRoles();
$moduleCatalog = Settings::getModulePermissionCatalog();
$modulePermissions = Settings::getModulePermissions();
$roleFieldAppOnly = Settings::getRoleFieldAppOnly();
require_once __DIR__ . '/../../includes/ModuleRollout.php';
$isMasterUserForRollout = Auth::isMasterUser();
if ($activeTab === 'rollout' && !$isMasterUserForRollout) {
    header('Location: ?tab=module&error=' . urlencode('Modul-Status ist nur für den Master-Benutzer sichtbar.'));
    exit;
}
$moduleRollout = $isMasterUserForRollout ? ModuleRollout::getAll() : [];
$moduleRolloutLabels = ModuleRollout::statusLabels();
$moduleRolloutUsers = [];
if ($isMasterUserForRollout) {
    foreach (Auth::getFilterUsers(true) as $rolloutCandidate) {
        if (Auth::isSystemUser($rolloutCandidate)) {
            continue;
        }
        $moduleRolloutUsers[] = $rolloutCandidate;
    }
}
require_once __DIR__ . '/../../includes/project_field_permissions.php';
$projectFieldSections = ProjectFieldPermissions::sectionCatalog();
$projectFieldAmounts = ProjectFieldPermissions::amountCatalog();
$projectFieldPermissions = ProjectFieldPermissions::getPermissions();
$projectFieldRoles = Settings::getUserRoles();
$invoiceBillingMode = Settings::getInvoiceBillingMode();
$defaultOfferValidityDays = Settings::getDefaultOfferValidityDays();
$maintenanceProfile = Settings::getMaintenanceProfile();
require_once __DIR__ . '/../../includes/navigation_config.php';
$navMenuLayout = NavigationConfig::getLayout();
$navMenuItemLabels = NavigationConfig::itemLabels();
$navMenuGroupLabels = NavigationConfig::groupLabels();
$navMenuIconOptions = NavigationConfig::iconOptions();
$navMenuItemMap = [];
foreach ($navMenuLayout['items'] as $navMenuItemRow) {
    $navMenuItemMap[$navMenuItemRow['key']] = $navMenuItemRow;
}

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
        .badge-ok { display: inline-block; padding: 2px 8px; background: #d1fae5; color: #065f46; border-radius: 4px; font-size: 12px; }
        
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
            <div class="tab <?php echo $activeTab === 'email' ? 'active' : ''; ?>" onclick="location.href='?tab=email'">📧 E-Mail</div>
            <div class="tab <?php echo $activeTab === 'tax' ? 'active' : ''; ?>" onclick="location.href='?tab=tax'">📊 Steuersätze</div>
            <div class="tab <?php echo $activeTab === 'units' ? 'active' : ''; ?>" onclick="location.href='?tab=units'">📐 Einheiten</div>
            <div class="tab <?php echo $activeTab === 'payment' ? 'active' : ''; ?>" onclick="location.href='?tab=payment'">💳 Zahlungsbedingungen</div>
            <div class="tab <?php echo $activeTab === 'methods' ? 'active' : ''; ?>" onclick="location.href='?tab=methods'">💰 Zahlungsarten</div>
            <div class="tab <?php echo $activeTab === 'numbers' ? 'active' : ''; ?>" onclick="location.href='?tab=numbers'">🔢 Belegnummern</div>
            <div class="tab <?php echo $activeTab === 'belegtexte' ? 'active' : ''; ?>" onclick="location.href='?tab=belegtexte'">📄 Belegtexte</div>
            <div class="tab <?php echo $activeTab === 'hellocash' ? 'active' : ''; ?>" onclick="location.href='?tab=hellocash'">🧾 HelloCash / Kasse</div>
            <div class="tab <?php echo $activeTab === 'assistant' ? 'active' : ''; ?>" onclick="location.href='?tab=assistant'">✦ Helix</div>
            <div class="tab <?php echo $activeTab === 'licenses' ? 'active' : ''; ?>" onclick="location.href='?tab=licenses'">🔑 Lizenzen</div>
            <div class="tab" onclick="location.href='../addons/pdf_templates/index.php'">📄 PDF-Vorlagen</div>
            <div class="tab <?php echo $activeTab === 'module' ? 'active' : ''; ?>" onclick="location.href='?tab=module'">🧩 Module</div>
            <?php if (!empty($isMasterUserForRollout)): ?>
            <div class="tab <?php echo $activeTab === 'rollout' ? 'active' : ''; ?>" onclick="location.href='?tab=rollout'">🚀 Modul-Status</div>
            <?php endif; ?>
            <div class="tab <?php echo $activeTab === 'navigation' ? 'active' : ''; ?>" onclick="location.href='?tab=navigation'">📋 Menü</div>
            <div class="tab <?php echo $activeTab === 'project_rights' ? 'active' : ''; ?>" onclick="location.href='?tab=project_rights'">🔐 Projektrechte</div>
            <div class="tab <?php echo $activeTab === 'extensions' ? 'active' : ''; ?>" onclick="location.href='?tab=extensions'">📦 Modul-Installer</div>
            <div class="tab <?php echo $activeTab === 'backup' ? 'active' : ''; ?>" onclick="location.href='?tab=backup'">💾 System-Backup</div>
            <div class="tab <?php echo $activeTab === 'data' ? 'active' : ''; ?>" onclick="location.href='?tab=data'">🗄 Datenverwaltung</div>
            <div class="tab <?php echo $activeTab === 'import' ? 'active' : ''; ?>" onclick="location.href='?tab=import'">📥 Import</div>
            <div class="tab <?php echo $activeTab === 'security' ? 'active' : ''; ?>" onclick="location.href='?tab=security'">🔐 Sicherheit</div>
            <div class="tab <?php echo $activeTab === 'privacy' ? 'active' : ''; ?>" onclick="location.href='?tab=privacy'">🛡 Datenschutz</div>
        </div>
        
        <!-- Tab: E-Mail / SMTP -->
        <div class="tab-content <?php echo $activeTab === 'email' ? 'active' : ''; ?>">
            <form method="POST" action="?tab=email">
                <input type="hidden" name="save_mail_settings" value="1">
                <div class="settings-section">
                    <h3>E-Mail-Versand (SMTP)</h3>
                    <p class="hint">
                        Gilt für den <strong>Pool-Konfigurator</strong> (PDF-Angebot an Kunden), <strong>Website-Formulare</strong> und Benachrichtigungen.
                        Bisherige Werte aus <code>config/shop_api.php</code> werden beim ersten Öffnen automatisch übernommen.
                    </p>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="shop_mail_transport">Versandart</label>
                            <select id="shop_mail_transport" name="shop_mail_transport">
                                <?php
                                $transports = [
                                    'auto' => 'Automatisch (SMTP wenn konfiguriert, sonst PHP mail)',
                                    'smtp' => 'SMTP (empfohlen)',
                                    'sendmail' => 'Sendmail (Shared Hosting)',
                                    'mail' => 'PHP mail()',
                                ];
                                foreach ($transports as $val => $lab):
                                ?>
                                <option value="<?php echo $val; ?>" <?php echo ($mailSettings['transport'] ?? 'auto') === $val ? 'selected' : ''; ?>><?php echo htmlspecialchars($lab); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>
                                <input type="checkbox" name="shop_send_offer_pdf_email" value="1" <?php echo !empty($mailSettings['send_offer_pdf_email']) ? 'checked' : ''; ?>>
                                PDF-Angebot nach Konfigurator-Absenden per E-Mail senden
                            </label>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="shop_smtp_host">SMTP-Host</label>
                            <input type="text" id="shop_smtp_host" name="shop_smtp_host" value="<?php echo htmlspecialchars((string) ($mailSettings['smtp_host'] ?? '')); ?>" placeholder="z. B. smtp.world4you.com / smtp.office365.com">
                            <p class="hint" style="margin-top:6px;">
                                <button type="button" class="btn btn-sm btn-secondary" id="smtp-preset-exchange">Exchange Online vorfüllen</button>
                                <button type="button" class="btn btn-sm btn-secondary" id="smtp-preset-w4y">World4You vorfüllen</button>
                            </p>
                        </div>
                        <div class="form-group" style="flex:0 0 100px;">
                            <label for="shop_smtp_port">Port</label>
                            <input type="number" id="shop_smtp_port" name="shop_smtp_port" value="<?php echo (int) ($mailSettings['smtp_port'] ?? 587); ?>" min="1" max="65535">
                        </div>
                        <div class="form-group" style="flex:0 0 140px;">
                            <label for="shop_smtp_encryption">Verschlüsselung</label>
                            <select id="shop_smtp_encryption" name="shop_smtp_encryption">
                                <option value="tls" <?php echo ($mailSettings['smtp_encryption'] ?? 'tls') === 'tls' ? 'selected' : ''; ?>>TLS (587)</option>
                                <option value="ssl" <?php echo ($mailSettings['smtp_encryption'] ?? '') === 'ssl' ? 'selected' : ''; ?>>SSL (465)</option>
                                <option value="" <?php echo ($mailSettings['smtp_encryption'] ?? '') === '' ? 'selected' : ''; ?>>Keine</option>
                            </select>
                        </div>
                    </div>
                    <script>
                    (function () {
                      function fillSmtp(host, port, enc) {
                        var h = document.getElementById('shop_smtp_host');
                        var p = document.getElementById('shop_smtp_port');
                        var e = document.getElementById('shop_smtp_encryption');
                        if (h) h.value = host;
                        if (p) p.value = String(port);
                        if (e) e.value = enc;
                      }
                      var ex = document.getElementById('smtp-preset-exchange');
                      var w4 = document.getElementById('smtp-preset-w4y');
                      if (ex) ex.addEventListener('click', function () { fillSmtp('smtp.office365.com', 587, 'tls'); });
                      if (w4) w4.addEventListener('click', function () { fillSmtp('smtp.world4you.com', 587, 'tls'); });
                    })();
                    </script>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="shop_smtp_user">SMTP-Benutzer</label>
                            <input type="text" id="shop_smtp_user" name="shop_smtp_user" value="<?php echo htmlspecialchars((string) ($mailSettings['smtp_user'] ?? '')); ?>" autocomplete="off">
                        </div>
                        <div class="form-group">
                            <label for="shop_smtp_pass">SMTP-Passwort</label>
                            <input type="password" id="shop_smtp_pass" name="shop_smtp_pass" value="" placeholder="<?php echo !empty($mailSettings['has_password']) ? '•••••••• (gespeichert — leer lassen zum Beibehalten)' : 'Passwort'; ?>" autocomplete="new-password">
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="shop_smtp_from_email">Technische Absender-E-Mail (SMTP-Login)</label>
                            <input type="email" id="shop_smtp_from_email" name="shop_smtp_from_email" value="<?php echo htmlspecialchars((string) ($mailSettings['smtp_from_email'] ?? '')); ?>" placeholder="z. B. pool@ihre-domain.at (Mailbox beim Hoster)">
                            <p class="hint">Wird für die SMTP-Anmeldung verwendet. Muss zur Mailbox passen.</p>
                        </div>
                        <div class="form-group">
                            <label>
                                <input type="checkbox" name="shop_smtp_verify_peer" value="1" <?php echo !isset($mailSettings['smtp_verify_peer']) || !empty($mailSettings['smtp_verify_peer']) ? 'checked' : ''; ?>>
                                TLS-Zertifikat prüfen
                            </label>
                        </div>
                    </div>

                    <div class="settings-section" style="margin-top:1.25rem;padding-top:1rem;border-top:1px solid #eee;">
                        <h4>Absender &amp; Antwort (für Empfänger sichtbar)</h4>

                        <div class="form-row">
                            <div class="form-group">
                                <label for="shop_smtp_from_name">Absender-Anzeigename</label>
                                <input type="text" id="shop_smtp_from_name" name="shop_smtp_from_name" value="<?php echo htmlspecialchars((string) ($mailSettings['smtp_from_name'] ?? '')); ?>" placeholder="z. B. MasterDesk Anfragen">
                                <p class="hint">Leer = Firmenname aus Tab „Firma“.</p>
                            </div>
                            <div class="form-group">
                                <label for="shop_smtp_reply_to_email">Antwort an (Reply-To)</label>
                                <input type="email" id="shop_smtp_reply_to_email" name="shop_smtp_reply_to_email" value="<?php echo htmlspecialchars((string) ($mailSettings['smtp_reply_to_email'] ?? '')); ?>" placeholder="<?php echo htmlspecialchars((string) ($company['email'] ?: 'office@ihre-domain.at')); ?>">
                                <p class="hint">Wohin Kundenantworten gehen. Leer = Firmen-E-Mail (<?php echo htmlspecialchars((string) ($company['email'] ?: '—')); ?>).</p>
                            </div>
                        </div>

                        <div class="form-row">
                            <div class="form-group">
                                <label>
                                    <input type="checkbox" id="shop_smtp_mask_from" name="shop_smtp_mask_from" value="1" <?php echo !empty($mailSettings['smtp_mask_from']) ? 'checked' : ''; ?>>
                                    Absender-E-Mail maskieren
                                </label>
                                <p class="hint">Empfänger sehen eine andere From-Adresse als die SMTP-Mailbox (z. B. noreply@…). Versand läuft weiter über die technische Adresse oben.</p>
                            </div>
                        </div>

                        <div class="form-row" id="shop_public_from_row" style="<?php echo empty($mailSettings['smtp_mask_from']) ? 'display:none;' : ''; ?>">
                            <div class="form-group">
                                <label for="shop_smtp_public_from_email">Sichtbare Absender-E-Mail (From)</label>
                                <input type="email" id="shop_smtp_public_from_email" name="shop_smtp_public_from_email" value="<?php echo htmlspecialchars((string) ($mailSettings['smtp_public_from_email'] ?? '')); ?>" placeholder="z. B. noreply@ihre-domain.at oder office@ihre-domain.at">
                                <p class="hint">Manche Hoster erlauben nur Absender derselben Domain wie die SMTP-Mailbox.</p>
                            </div>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary">E-Mail-Einstellungen speichern</button>
                </div>
            </form>

            <div class="settings-section" style="margin-top: 2rem; border-top: 1px solid #ddd; padding-top: 1.5rem;">
                <h3>Verbindung testen</h3>
                <form method="POST" action="?tab=email" class="form-row" style="align-items: flex-end; gap: 1rem;">
                    <input type="hidden" name="test_mail_settings" value="1">
                    <div class="form-group">
                        <label for="test_email">Test an E-Mail-Adresse</label>
                        <input type="email" id="test_email" name="test_email" required value="<?php echo htmlspecialchars((string) ($company['email'] ?? '')); ?>" placeholder="ihre@email.at">
                    </div>
                    <button type="submit" class="btn btn-secondary">Test-E-Mail senden</button>
                </form>
                <p class="hint">Speichern Sie zuerst die Einstellungen, dann den Test ausführen. Die Test-Mail zeigt sichtbare From-, SMTP- und Reply-To-Adresse im Text.</p>
            </div>
            <script>
                (function () {
                    var mask = document.getElementById('shop_smtp_mask_from');
                    var row = document.getElementById('shop_public_from_row');
                    if (!mask || !row) return;
                    function sync() {
                        row.style.display = mask.checked ? '' : 'none';
                    }
                    mask.addEventListener('change', sync);
                    sync();
                })();
            </script>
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
                    <h3>Branche</h3>
                    <p>Installierte Ausrichtung:
                        <strong><?php echo htmlspecialchars((string) Settings::get('industry_label', Settings::getIndustryKey()), ENT_QUOTES, 'UTF-8'); ?></strong>
                    </p>
                    <p class="hint">Zusatzmodule nach Ablauf der 14-Tage-Testversion: <a href="https://www.codekreativ.at" target="_blank" rel="noopener">codekreativ.at</a>. Updates nur für Administrator und Masteruser unter Verwaltung → Updates.</p>
                </div>

                <div class="settings-section">
                    <h3>Wartung</h3>
                    <div class="form-row">
                        <div class="form-group" style="flex: 0 0 420px;">
                            <label>Wartungsprofil</label>
                            <select name="maintenance_profile">
                                <option value="fensterbau" <?php echo $maintenanceProfile === 'fensterbau' ? 'selected' : ''; ?>>Fensterbau / Montage (Fenster, Türen, Beschläge)</option>
                                <option value="installer" <?php echo $maintenanceProfile === 'installer' ? 'selected' : ''; ?>>Installateurbetrieb (Heizung/Sanitär/Klima)</option>
                                <option value="tile_stone" <?php echo $maintenanceProfile === 'tile_stone' ? 'selected' : ''; ?>>Fliesenleger / Steinmetzbetrieb</option>
                                <option value="pool" <?php echo $maintenanceProfile === 'pool' ? 'selected' : ''; ?>>Poolbau / Schwimmbadtechnik</option>
                            </select>
                            <div class="hint">Steuert Gebäudearten, Checklisten, E-Mail- und Servicevertrags-Vorlagen im Wartungsmodul. Für Fenestria: „Fensterbau / Montage“ (Objekttyp = Gebäudeart, z. B. Privat EFH).</div>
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
                                <td class="actions">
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

        <!-- Tab: Artikeleinheiten -->
        <div class="tab-content <?php echo $activeTab === 'units' ? 'active' : ''; ?>">
            <div class="settings-section">
                <h3>Artikeleinheiten</h3>
                <p class="hint">Einheiten für Belegpositionen und Artikelstamm. Mehrere Einheiten können als Standard markiert werden – diese erscheinen als Dropdown in der Belegerfassung.</p>

                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Kürzel</th>
                            <th>Bezeichnung</th>
                            <th>Reihenfolge</th>
                            <th>Standard</th>
                            <th>Aktiv</th>
                            <th>Aktionen</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($articleUnits as $unit): ?>
                            <tr>
                                <td><code><?php echo htmlspecialchars((string)$unit['code']); ?></code></td>
                                <td><?php echo htmlspecialchars((string)$unit['name']); ?></td>
                                <td><?php echo (int)($unit['sort_order'] ?? 0); ?></td>
                                <td><?php echo !empty($unit['is_default']) ? '<span class="badge badge-success">Standard</span>' : '-'; ?></td>
                                <td><?php echo !empty($unit['is_active']) ? '<span class="badge badge-success">Ja</span>' : '<span class="badge badge-secondary">Nein</span>'; ?></td>
                                <td class="actions">
                                    <a href="?tab=units&edit_unit=<?php echo (int)$unit['id']; ?>" class="<?php echo ui_action_btn_class('edit'); ?>"><?php echo ui_action_btn('edit'); ?></a>
                                    <a href="?tab=units&delete_unit=<?php echo (int)$unit['id']; ?>" class="<?php echo ui_action_btn_class('delete'); ?>" onclick="return confirm('Einheit löschen?')"><?php echo ui_action_btn('delete'); ?></a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

                <h4><?php echo $editUnit ? 'Einheit bearbeiten' : 'Neue Einheit'; ?></h4>
                <form method="POST" action="?tab=units">
                    <input type="hidden" name="save_unit" value="1">
                    <input type="hidden" name="unit_id" value="<?php echo (int)($editUnit['id'] ?? 0); ?>">
                    <div class="form-row">
                        <div class="form-group" style="flex:0 0 140px;">
                            <label>Kürzel</label>
                            <input type="text" name="unit_code" maxlength="20" value="<?php echo htmlspecialchars((string)($editUnit['code'] ?? '')); ?>" required>
                        </div>
                        <div class="form-group">
                            <label>Bezeichnung</label>
                            <input type="text" name="unit_name" value="<?php echo htmlspecialchars((string)($editUnit['name'] ?? '')); ?>" required>
                        </div>
                        <div class="form-group" style="flex:0 0 120px;">
                            <label>Reihenfolge</label>
                            <input type="number" name="unit_sort_order" value="<?php echo (int)($editUnit['sort_order'] ?? 0); ?>">
                        </div>
                        <div class="form-group" style="flex:0 0 150px;">
                            <label><input type="checkbox" name="unit_is_default" <?php echo !empty($editUnit['is_default']) ? 'checked' : ''; ?>> Als Standard (Dropdown Belegerfassung)</label>
                        </div>
                        <div class="form-group" style="flex:0 0 150px;">
                            <label><input type="checkbox" name="unit_is_active" <?php echo ($editUnit['is_active'] ?? 1) ? 'checked' : ''; ?>> Aktiv</label>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary">💾 Speichern</button>
                    <?php if ($editUnit): ?><a href="?tab=units" class="btn btn-secondary">Abbrechen</a><?php endif; ?>
                </form>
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
                                <td class="actions">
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

                <div class="settings-section">
                    <h3>Artikel-Fotos auf Belegen</h3>
                    <p class="hint">
                        Steuert global, ob hinterlegte Artikelbilder in der PDF-Positionsliste neben der Bezeichnung erscheinen.
                        Die Bilder werden im <strong>Artikelstamm</strong> pro Artikel hochgeladen; hier legen Sie fest, auf welchen Belegen sie gedruckt werden.
                    </p>
                    <div class="form-row">
                        <div class="form-group" style="max-width:320px;">
                            <label for="doc_article_photo_mode">Artikel-Fotos andrucken</label>
                            <select id="doc_article_photo_mode" name="doc_article_photo_mode">
                                <option value="none" <?php echo $docArticlePhotoMode === 'none' ? 'selected' : ''; ?>>Nein, nicht andrucken</option>
                                <option value="all" <?php echo $docArticlePhotoMode === 'all' ? 'selected' : ''; ?>>Ja, auf allen Belegen</option>
                                <option value="custom" <?php echo $docArticlePhotoMode === 'custom' ? 'selected' : ''; ?>>Ja, nur auf ausgewählten Belegarten</option>
                            </select>
                        </div>
                    </div>
                    <div id="doc_article_photo_docs_wrap" class="form-row" style="<?php echo $docArticlePhotoMode === 'custom' ? '' : 'display:none;'; ?>">
                        <div class="form-group">
                            <label>Belegarten mit Artikel-Foto</label>
                            <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(180px,1fr));gap:8px 16px;margin-top:8px;">
                                <?php foreach ($docTextTypes as $slug => $label): ?>
                                    <label style="display:flex;align-items:center;gap:8px;font-weight:normal;">
                                        <input type="checkbox" name="doc_article_photo_doc[<?php echo htmlspecialchars($slug); ?>]" value="1"
                                            <?php echo in_array($slug, $docArticlePhotoDocs, true) ? 'checked' : ''; ?>>
                                        <?php echo htmlspecialchars($label); ?>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                </div>

                <button type="submit" class="btn btn-primary">💾 Belegtexte speichern</button>
            </form>
            <script>
            (function () {
                var mode = document.getElementById('doc_article_photo_mode');
                var wrap = document.getElementById('doc_article_photo_docs_wrap');
                if (!mode || !wrap) return;
                mode.addEventListener('change', function () {
                    wrap.style.display = mode.value === 'custom' ? '' : 'none';
                });
            })();
            </script>
        </div>

        <!-- Tab: HelloCash / Kasse -->
        <?php
        require_once __DIR__ . '/../pos/pos_settings.class.php';
        require_once __DIR__ . '/../pos/pos.service.class.php';
        $hcToken = PosSettings::getApiToken();
        $hcBaseUrl = PosSettings::getBaseUrl();
        $hcCashierId = PosSettings::getCashierId();
        $hcRegisterId = PosSettings::getRegisterId();
        $hcTestMode = PosSettings::isTestMode();
        $hcPosMode = PosSettings::getMode();
        $hcEmployees = $hcToken !== '' ? PosService::listHelloCashEmployees() : [];
        ?>
        <div class="tab-content <?php echo $activeTab === 'hellocash' ? 'active' : ''; ?>">
            <?php
            require_once __DIR__ . '/../../includes/License.php';
            if (!License::isModuleAccessible('pos')): ?>
                <div class="alert alert-error">
                    Für die Registrierkasse ist eine <strong>Zusatzlizenz (699 € einmalig)</strong> oder ein
                    <strong>14-tägiger Test</strong> erforderlich.
                    <a href="?tab=licenses&module=pos">Lizenz / Test starten →</a>
                    oder anfragen unter <a href="mailto:office@codekreativ.at">office@codekreativ.at</a>.
                </div>
            <?php elseif (License::isModuleTrialActive('pos')): ?>
                <div class="alert alert-success">
                    <strong>Testzeitraum aktiv</strong> – Registrierkasse testweise nutzbar.
                    Danach Kauflizenz <strong>699 € einmalig</strong>.
                    <a href="?tab=licenses&module=pos">Details →</a>
                </div>
            <?php endif; ?>
            <form method="POST" action="?tab=hellocash">
                <input type="hidden" name="save_hellocash" value="1">
                <div class="settings-section">
                    <h3>HelloCash API (RKSV-Backend)</h3>
                    <p class="hint">
                        RKSV-Signatur, DEP und gesetzliche Kassenbelege werden über HelloCash Premium/Gastro abgewickelt.
                        API-Token: Registrierkasse → Einstellungen → Allgemein → helloCash API.
                        <a href="https://hellocash.docs.apiary.io/" target="_blank" rel="noopener">API-Dokumentation</a>
                    </p>
                    <div class="form-row">
                        <div class="form-group" style="flex:2;">
                            <label for="hellocash_api_token">API-Token (Bearer)</label>
                            <input type="password" id="hellocash_api_token" name="hellocash_api_token" value="<?php echo htmlspecialchars($hcToken); ?>" autocomplete="off">
                        </div>
                        <div class="form-group" style="flex:2;">
                            <label for="hellocash_base_url">API-Basis-URL</label>
                            <input type="url" id="hellocash_base_url" name="hellocash_base_url" value="<?php echo htmlspecialchars($hcBaseUrl); ?>">
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label for="hellocash_cashier_id">Kassier-ID (cashier_id)</label>
                            <?php if ($hcEmployees !== []): ?>
                                <select id="hellocash_cashier_id" name="hellocash_cashier_id" required>
                                    <option value="">— Kassier wählen —</option>
                                    <?php foreach ($hcEmployees as $emp): ?>
                                        <?php
                                        $eid = (int) ($emp['employee_id'] ?? $emp['id'] ?? $emp['cashier_id'] ?? 0);
                                        $ename = trim((string) ($emp['employee_name'] ?? $emp['name'] ?? $emp['firstname'] ?? '') . ' ' . (string) ($emp['lastname'] ?? ''));
                                        if ($ename === '') {
                                            $ename = 'Kassier #' . $eid;
                                        }
                                        ?>
                                        <option value="<?php echo $eid; ?>"<?php echo $eid === $hcCashierId ? ' selected' : ''; ?>>
                                            <?php echo htmlspecialchars($ename . ' (ID ' . $eid . ')'); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <p class="hint">Liste aus HelloCash (Mitarbeiter-API). Alternativ ID manuell eingeben, wenn leer.</p>
                            <?php else: ?>
                                <input type="number" id="hellocash_cashier_id" name="hellocash_cashier_id" value="<?php echo (int) $hcCashierId; ?>" min="1">
                                <p class="hint">Nach „Verbindung testen“ werden Mitarbeiter geladen, falls die API erreichbar ist.</p>
                            <?php endif; ?>
                        </div>
                        <div class="form-group">
                            <label for="hellocash_register_id">Register-ID (optional)</label>
                            <input type="text" id="hellocash_register_id" name="hellocash_register_id" value="<?php echo htmlspecialchars($hcRegisterId); ?>">
                        </div>
                        <div class="form-group">
                            <label for="pos_mode">Betriebsmodus</label>
                            <select id="pos_mode" name="pos_mode">
                                <option value="full" <?php echo $hcPosMode === 'full' ? 'selected' : ''; ?>>Vollkasse (MasterDesk-UI + HelloCash)</option>
                                <option value="sync_only" <?php echo $hcPosMode === 'sync_only' ? 'selected' : ''; ?>>Nur Sync (Artikel/Belege)</option>
                            </select>
                        </div>
                    </div>
                    <label style="display:block;margin:12px 0;">
                        <input type="checkbox" name="hellocash_test_mode" value="1" <?php echo $hcTestMode ? 'checked' : ''; ?>>
                        Testmodus (<code>invoice_testMode: true</code> – echte RKSV-Testbelege)
                    </label>
                    <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:12px;">
                        <button type="submit" class="btn btn-primary">Speichern</button>
                    </div>
                </div>
            </form>
            <form method="POST" action="?tab=hellocash" style="margin-top:12px;">
                <input type="hidden" name="test_hellocash" value="1">
                <input type="hidden" name="hellocash_api_token" value="<?php echo htmlspecialchars($hcToken); ?>">
                <input type="hidden" name="hellocash_base_url" value="<?php echo htmlspecialchars($hcBaseUrl); ?>">
                <button type="submit" class="btn btn-secondary">Verbindung testen</button>
            </form>
            <?php if (PosSettings::isConfigured()): ?>
                <p class="hint" style="margin-top:16px;">
                    <?php if (PosSettings::isFullMode()): ?>
                        <a href="../pos/register.php" class="btn btn-success">Kasse öffnen</a>
                    <?php endif; ?>
                    <a href="../pos/sync.php" class="btn btn-secondary">Sync-Dienst</a>
                    <a href="../pos/index.php" class="btn btn-secondary">Belege & Tagesabschluss</a>
                </p>
            <?php endif; ?>
        </div>

        <!-- Tab: Helix -->
        <?php
        require_once __DIR__ . '/../assistant/assistant_settings.class.php';
        require_once __DIR__ . '/../assistant/assistant_memory.class.php';
        require_once __DIR__ . '/../assistant/assistant_knowledge.class.php';
        require_once __DIR__ . '/../assistant/assistant_learning.class.php';
        require_once __DIR__ . '/../assistant/assistant_article_research.class.php';
        require_once __DIR__ . '/../assistant/assistant_presets.class.php';
        $helixCfg = AssistantSettings::getPublicConfig();
        $helixMemory = AssistantMemory::listAll(50);
        $helixKnowledge = AssistantKnowledge::getStats();
        $helixLearning = AssistantLearning::getOverview();
        $helixResearch = AssistantArticleResearch::getStatus();
        $helixPresets = AssistantPresets::listAll(false);
        $helixPresetStats = AssistantPresets::getStats();
        $helixPresetEdit = null;
        $editPresetId = (int) ($_GET['edit_preset'] ?? 0);
        if ($editPresetId > 0) {
            $helixPresetEdit = AssistantPresets::get($editPresetId);
        }
        ?>
        <div class="tab-content <?php echo $activeTab === 'assistant' ? 'active' : ''; ?>">
            <form method="POST" action="?tab=assistant">
                <input type="hidden" name="save_assistant_settings" value="1">
                <input type="hidden" name="assistant_settings_form" value="1">
                <div class="settings-section">
                    <h3>Helix – selbstlernende ERP-KI</h3>
                    <p class="hint">Modul-Key intern: <code>assistant</code> · License-Produkt: <code>MasterDeskPro-Helix</code> · 499 € / 14 Tage Trial.
                        Helix lernt aus Bestätigungen, Belegen und Artikel-Recherche (wofür Artikel sind, Mengen, Keywords). Kein AGI – pragmatisches Systemlernen.</p>
                    <div class="form-group">
                        <label><input type="checkbox" name="assistant_enabled" value="1" <?php echo !empty($helixCfg['enabled']) ? 'checked' : ''; ?>> Helix aktiv (Floating-Chat)</label>
                    </div>
                    <div class="form-group">
                        <label for="assistant_llm_provider">KI-Anbieter</label>
                        <select id="assistant_llm_provider" name="assistant_llm_provider">
                            <option value="openai" <?php echo (($helixCfg['provider'] ?? 'openai') !== 'ollama') ? 'selected' : ''; ?>>OpenAI (Cloud)</option>
                            <option value="ollama" <?php echo (($helixCfg['provider'] ?? '') === 'ollama') ? 'selected' : ''; ?>>Ollama (eigener Server)</option>
                        </select>
                        <p class="hint" id="helix-provider-hint">
                            <?php echo (($helixCfg['provider'] ?? '') === 'ollama')
                                ? 'Ollama auf dem eigenen Server. Das CRM (World4You) kann nur HTTPS Port 443 erreichen – Base-URL z. B. <code>https://ki.codekreativ.at/v1</code>.'
                                : 'OpenAI-Cloud. Key aus dem Dashboard, Base-URL <code>https://api.openai.com/v1</code>.'; ?>
                        </p>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label for="assistant_openai_model">Modell</label>
                            <input type="text" id="assistant_openai_model" name="assistant_openai_model" value="<?php echo htmlspecialchars((string) ($helixCfg['model'] ?? 'gpt-4o-mini')); ?>">
                        </div>
                        <div class="form-group">
                            <label for="assistant_openai_base_url">API-Base-URL</label>
                            <input type="text" id="assistant_openai_base_url" name="assistant_openai_base_url" value="<?php echo htmlspecialchars((string) ($helixCfg['base_url'] ?? 'https://api.openai.com/v1')); ?>">
                        </div>
                    </div>
                    <div class="form-group">
                        <label for="assistant_openai_api_key">OpenAI-kompatibler API-Key (optional)</label>
                        <input type="password"
                               id="assistant_openai_api_key"
                               name="assistant_openai_api_key"
                               value=""
                               placeholder="Neuen Key einfügen (leer = gespeicherten behalten)"
                               autocomplete="new-password"
                               autocapitalize="off"
                               autocorrect="off"
                               spellcheck="false"
                               data-lpignore="true"
                               data-1p-ignore="true"
                               data-form-type="other">
                        <p id="helix-api-key-status" class="hint" style="margin-top:6px;font-weight:600;" role="status">
                            <?php if (!empty($helixCfg['api_key_set']) && !empty($helixCfg['api_key_last4'])): ?>
                                Gespeicherter Key endet auf: <code><?php echo htmlspecialchars((string) $helixCfg['api_key_last4']); ?></code>
                                <span style="font-weight:400;">(<?php echo htmlspecialchars((string) ($helixCfg['api_key_display'] ?? '')); ?>)</span>
                            <?php elseif (!empty($helixCfg['api_key_set'])): ?>
                                Gespeicherter Key endet auf: <code><?php echo htmlspecialchars((string) AssistantSettings::apiKeyLast4()); ?></code>
                            <?php else: ?>
                                Kein Key gespeichert
                            <?php endif; ?>
                        </p>
                        <p class="hint">Status zeigt die <strong>letzten 4 Zeichen des DB-Keys</strong> – mit OpenAI-Dashboard vergleichen.
                            Leer lassen beim Speichern behält den alten Key. Zum Ersetzen: <strong>API-Key entfernen</strong> → neuen Key einfügen → speichern.
                            „Verbindung testen“ mit leerem Feld nutzt den <em>gespeicherten</em> (ggf. alten) Key.
                            Key zuerst in Notepad prüfen (Länge notieren); Password-Manager/Browser-Extensions können falsche Werte in Password-Felder injizieren.
                            Typ: <code>sk-proj-…</code> (Project) oder klassisch <code>sk-…</code> – beide ok, Project/Org-Felder leer lassen.</p>
                    </div>
                    <div class="alert alert-warning" style="margin:10px 0 12px;border-left:4px solid #b02a37;background:#fff3f3;color:#842029;" role="alert">
                        <strong>Wichtig bei <code>sk-proj-</code>-Keys:</strong>
                        Project-ID und Organization-ID normalerweise <strong>LEER lassen</strong>.
                        Falsche oder unnötige Header erzeugen HTTP&nbsp;401 („Incorrect API key“), obwohl der Key gültig ist.
                        Standard: beide Felder leer – nur <code>Authorization: Bearer</code> reicht.
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label for="assistant_openai_project_id">OpenAI Project ID (optional)</label>
                            <input type="text" id="assistant_openai_project_id" name="assistant_openai_project_id" value="<?php echo htmlspecialchars((string) ($helixCfg['project_id'] ?? '')); ?>" placeholder="leer lassen (empfohlen)" autocomplete="off">
                            <p class="hint" style="color:#842029;">Standard: <strong>leer</strong>. Nur bei <code>mismatched_project</code> / Legacy – sonst 401.</p>
                        </div>
                        <div class="form-group">
                            <label for="assistant_openai_org_id">OpenAI Organization ID (optional)</label>
                            <input type="text" id="assistant_openai_org_id" name="assistant_openai_org_id" value="<?php echo htmlspecialchars((string) ($helixCfg['org_id'] ?? '')); ?>" placeholder="leer lassen (empfohlen)" autocomplete="off">
                            <p class="hint" style="color:#842029;">Standard: <strong>leer</strong>. Nur bei mehreren Orgs – sonst Auth-Fehler.</p>
                        </div>
                    </div>
                    <p class="hint">Knowledge: <?php echo (int) ($helixKnowledge['patterns'] ?? 0); ?> Muster ·
                        <?php echo (int) ($helixKnowledge['pairs'] ?? 0); ?> Paare ·
                        ERP-Handbuch: <?php echo (int) ($helixKnowledge['erp_chunks'] ?? 0); ?> Chunks
                        <?php if (!empty($helixKnowledge['erp_handbook_at'])): ?>
                            (<?php echo htmlspecialchars((string) $helixKnowledge['erp_handbook_at']); ?>)
                        <?php endif; ?>
                        · Metriken: <?php echo (int) ($helixLearning['accepts'] ?? 0); ?> bestätigt /
                        <?php echo (int) ($helixLearning['rejects'] ?? 0); ?> abgelehnt ·
                        <?php echo (int) ($helixLearning['playbooks'] ?? 0); ?> gelernte Playbooks ·
                        <?php echo (int) ($helixPresetStats['active'] ?? 0); ?> Vordefinierungen aktiv
                        <?php if (!empty($helixKnowledge['last_index_at'])): ?>
                            · Index: <?php echo htmlspecialchars((string) $helixKnowledge['last_index_at']); ?>
                        <?php endif; ?>
                    </p>
                    <p class="hint">
                        Artikel-Recherche:
                        <?php if (empty($helixResearch['ready'])): ?>
                            Tabelle fehlt (DB-Update 2.85.0 nötig)
                        <?php else: ?>
                            <strong><?php echo (int) ($helixResearch['indexed'] ?? 0); ?></strong>/<strong><?php echo (int) ($helixResearch['total_articles'] ?? 0); ?></strong> Artikel indexed
                            <?php if ((int) ($helixResearch['pending'] ?? 0) > 0): ?>
                                · <?php echo (int) $helixResearch['pending']; ?> ausstehend
                            <?php endif; ?>
                            <?php if (!empty($helixResearch['last_run_at'])): ?>
                                · letzter Lauf: <?php echo htmlspecialchars((string) $helixResearch['last_run_at']); ?>
                            <?php else: ?>
                                · noch kein Lauf
                            <?php endif; ?>
                        <?php endif; ?>
                        <?php if (empty($helixCfg['api_key_set'])): ?>
                            · <span style="color:#842029;">braucht API-Key</span>
                        <?php endif; ?>
                    </p>
                    <p class="hint">Helix speichert Chat-Sessions, lernt aus Belegen, recherchiert Artikel (Batch/Live/Cron) und kennt Module/Flows über das ERP-Handbuch.</p>
                    <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;margin-top:8px;">
                        <button type="submit" class="btn btn-primary">Helix speichern</button>
                        <button type="button" class="btn btn-secondary" id="helix-test-connection-btn"
                                data-stored-key="<?php echo !empty($helixCfg['api_key_set']) ? '1' : '0'; ?>"
                                data-stored-last4="<?php echo htmlspecialchars((string) ($helixCfg['api_key_last4'] ?? ''), ENT_QUOTES); ?>">Verbindung testen</button>
                        <button type="button" class="btn btn-warning" id="helix-clear-scope-btn" title="Project-ID und Organization-ID leeren und speichern">Project/Org leeren und speichern</button>
                        <?php if (!empty($helixCfg['api_key_set'])): ?>
                            <button type="submit" class="btn btn-danger" name="assistant_clear_api_key" value="1"
                                    onclick="return confirm('Gespeicherten API-Key (endet auf: <?php echo htmlspecialchars((string) ($helixCfg['api_key_last4'] ?? '?'), ENT_QUOTES); ?>) wirklich entfernen?');">API-Key entfernen</button>
                        <?php endif; ?>
                        <button type="submit" class="btn btn-secondary" name="assistant_refresh_knowledge" value="1"
                                title="Beleg-Index + ERP-Handbuch (Module/Flows/Tools) neu aufbauen">Wissen jetzt aktualisieren</button>
                        <button type="submit" class="btn btn-secondary" name="assistant_start_article_research" value="1"
                                title="KI-Kurzinfos zu Artikeln ohne Research (Batch, Rate-Limit). Mehrfach klicken = fortsetzen."
                                <?php echo empty($helixCfg['has_llm']) ? 'disabled' : ''; ?>>
                            <?php echo ((int) ($helixResearch['indexed'] ?? 0) > 0 && (int) ($helixResearch['pending'] ?? 0) > 0)
                                ? 'Artikel-Recherche fortsetzen'
                                : 'Artikel-Recherche jetzt starten'; ?>
                        </button>
                        <a class="btn btn-secondary" href="../assistant/license.php">Lizenz / Trial</a>
                    </div>
                    <p class="hint" style="margin-top:6px;">Artikel-Recherche schreibt zu jedem Artikel: wofür, Einsatzfälle, Mengenhints, Keywords (für spätere Angebote). Ohne API-Key deaktiviert. Cron reichert neue/geänderte Artikel in kleinen Batches an.</p>
                    <p id="helix-test-connection-result" class="hint" style="margin-top:10px;" role="status" aria-live="polite"></p>
                </div>
            </form>
            <script>
            (function () {
                var btn = document.getElementById('helix-test-connection-btn');
                var out = document.getElementById('helix-test-connection-result');
                var clearScopeBtn = document.getElementById('helix-clear-scope-btn');
                var form = btn ? btn.closest('form') : null;

                if (clearScopeBtn && form) {
                    clearScopeBtn.addEventListener('click', function () {
                        var projEl = document.getElementById('assistant_openai_project_id');
                        var orgEl = document.getElementById('assistant_openai_org_id');
                        if (projEl) projEl.value = '';
                        if (orgEl) orgEl.value = '';
                        if (out) {
                            out.style.color = '#664d03';
                            out.textContent = 'Project/Org geleert – speichere …';
                        }
                        form.requestSubmit ? form.requestSubmit() : form.submit();
                    });
                }

                if (!btn || !out) return;

                function resolveHelixApiKey(raw) {
                    var v = String(raw || '').trim();
                    if (!v) return '';
                    // Maske / Placeholder nie mitsenden → Server nutzt gespeicherten Key
                    if (/^[•·.…*]+/.test(v)) return '';
                    if (v.indexOf('****') !== -1 || v.indexOf('••••') !== -1) return '';
                    if (/gesetzt|behalten|nicht gesetzt/i.test(v)) return '';
                    if (/^sk-(?:proj-)?[*•xX·.]{4,}$/i.test(v)) return '';
                    // „Bearer …“ aus Header-Kopien entfernen
                    v = v.replace(/^Bearer\s+/i, '').replace(/[\s\u200B-\u200D\uFEFF]+/g, '');
                    v = v.replace(/^["']+|["']+$/g, '');
                    return v;
                }

                btn.addEventListener('click', async function () {
                    var keyEl = document.getElementById('assistant_openai_api_key');
                    var modelEl = document.getElementById('assistant_openai_model');
                    var baseEl = document.getElementById('assistant_openai_base_url');
                    var formKey = resolveHelixApiKey(keyEl ? keyEl.value : '');
                    var hasStored = btn.getAttribute('data-stored-key') === '1';
                    var storedLast4 = btn.getAttribute('data-stored-last4') || '';
                    if (!formKey && !hasStored) {
                        out.style.color = '#b02a37';
                        out.textContent = 'Kein Key gespeichert.';
                        return;
                    }
                    out.style.color = '';
                    if (!formKey && hasStored) {
                        out.style.color = '#664d03';
                        out.textContent = 'Teste gespeicherten Key (…' + (storedLast4 || '?')
                            + ') – Formularfeld leer. Das ist ggf. ein alter Key …';
                    } else {
                        out.textContent = 'Teste Verbindung (Formular-Key) …';
                    }
                    btn.disabled = true;
                    try {
                        var projEl = document.getElementById('assistant_openai_project_id');
                        var orgEl = document.getElementById('assistant_openai_org_id');
                        var res = await fetch('../assistant/api.php?action=test_connection&v=20260804f', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
                            credentials: 'same-origin',
                            body: JSON.stringify({
                                api_key: formKey,
                                model: modelEl ? modelEl.value : '',
                                base_url: baseEl ? baseEl.value : '',
                                project_id: projEl ? String(projEl.value || '').trim() : '',
                                org_id: orgEl ? String(orgEl.value || '').trim() : ''
                            })
                        });
                        var data = await res.json().catch(function () { return null; });
                        var ok = data && data.success;
                        out.style.color = ok ? '#157347' : '#b02a37';
                        out.textContent = (data && data.message) ? data.message : (ok ? 'Verbindung erfolgreich.' : 'Test fehlgeschlagen.');
                        if (ok && data && data.clear_scope_recommended && clearScopeBtn) {
                            clearScopeBtn.focus();
                        }
                    } catch (e) {
                        out.style.color = '#b02a37';
                        out.textContent = 'Netzwerkfehler beim Test (Browser → Server).';
                    } finally {
                        btn.disabled = false;
                    }
                });
            })();
            </script>
            <div class="settings-section">
                <h3>Vordefinierungen (Presets / Playbooks)</h3>
                <p class="hint">
                    Vordefinierte Aufgaben für Helix – Angebote, Rechnungen, Auswertungen, Kunden usw.
                    Aktive Presets erscheinen als Schnellauswahl im Chat. Keywords starten das Preset automatisch.
                    In Anweisungen können <strong>ERP-Platzhalter</strong> stehen (Artikel, Kunden, Mengen …).
                    System-Playbooks für Komplettmontage/Neubaumontage ÖNORM B5320 werden automatisch angelegt (DB ≥ 2.86.5).
                    <?php if (empty($helixPresetStats['ready'])): ?>
                        <br><strong style="color:#842029;">Tabelle fehlt – bitte DB-Update ≥ 2.86.0 ausführen (Platzhalter: 2.86.1, Sanierung-Playbook: 2.86.2).</strong>
                    <?php else: ?>
                        · <?php echo (int) ($helixPresetStats['active'] ?? 0); ?> aktiv /
                        <?php echo (int) ($helixPresetStats['total'] ?? 0); ?> gesamt
                    <?php endif; ?>
                </p>
                <?php if (!empty($helixPresetStats['ready'])):
                    require_once __DIR__ . '/../assistant/assistant_preset_placeholders.class.php';
                    $helixPhCatalog = AssistantPresetPlaceholders::catalog();
                    $helixPhExample = AssistantPresetPlaceholders::examplePromptPoolOffer();
                ?>
                    <form method="POST" action="?tab=assistant" style="margin-bottom:18px;" id="helix-preset-form">
                        <input type="hidden" name="save_assistant_settings" value="1">
                        <input type="hidden" name="assistant_save_preset" value="1">
                        <input type="hidden" name="preset_id" value="<?php echo (int) ($helixPresetEdit['id'] ?? 0); ?>">
                        <h4 style="margin:0 0 10px;"><?php echo $helixPresetEdit ? 'Vordefinition bearbeiten' : 'Neue Vordefinition'; ?></h4>
                        <div class="form-row">
                            <div class="form-group">
                                <label for="preset_name">Name</label>
                                <input type="text" id="preset_name" name="preset_name" required maxlength="120"
                                       value="<?php echo htmlspecialchars((string) ($helixPresetEdit['name'] ?? ''), ENT_QUOTES); ?>"
                                       placeholder="z. B. Pool-Standardangebot">
                            </div>
                            <div class="form-group">
                                <label for="preset_category">Kategorie</label>
                                <select id="preset_category" name="preset_category">
                                    <?php
                                    $curCat = (string) ($helixPresetEdit['category'] ?? 'allgemein');
                                    foreach (AssistantPresets::CATEGORIES as $catKey => $catLabel):
                                    ?>
                                        <option value="<?php echo htmlspecialchars($catKey); ?>" <?php echo $curCat === $catKey ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($catLabel); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="form-group">
                                <label for="preset_sort_order">Sortierung</label>
                                <input type="number" id="preset_sort_order" name="preset_sort_order" min="0" max="99999"
                                       value="<?php echo (int) ($helixPresetEdit['sort_order'] ?? 100); ?>">
                            </div>
                        </div>
                        <div class="form-group">
                            <label for="preset_description">Beschreibung</label>
                            <input type="text" id="preset_description" name="preset_description" maxlength="500"
                                   value="<?php echo htmlspecialchars((string) ($helixPresetEdit['description'] ?? ''), ENT_QUOTES); ?>"
                                   placeholder="Kurzbeschreibung für die Übersicht">
                        </div>
                        <div class="form-group">
                            <label for="preset_prompt_text">Anweisung (Prompt)</label>
                            <textarea id="preset_prompt_text" name="preset_prompt_text" rows="7" required
                                      placeholder="Was Helix tun soll – Platzhalter z. B. {{kunde.name}} …"><?php echo htmlspecialchars((string) ($helixPresetEdit['prompt_text'] ?? '')); ?></textarea>
                            <p class="hint" style="margin-top:6px;">
                                Platzhalter mit Doppel-Klammern, z. B. <code>{{kunde.name}}</code>,
                                <code>{{artikel.id:123}}</code>, <code>{{artikel.suche:Salzfilter}}</code>,
                                <code>{{menge:1}}</code>, <code>{{input:masse}}</code>.
                            </p>
                        </div>

                        <div id="helix-ph-panel" style="margin:14px 0;padding:14px 16px;border:1px solid #d0d7de;border-radius:8px;background:#f6f8fa;">
                            <h4 style="margin:0 0 8px;">Verfügbare Platzhalter</h4>
                            <p class="hint" style="margin:0 0 10px;">
                                Klick auf ein Token fügt es in die Anweisung ein (Cursor-Position).
                                Mit dem Picker Artikel/Kunden aus dem Stamm suchen und als festen Platzhalter einsetzen.
                            </p>
                            <div style="display:flex;flex-wrap:wrap;gap:6px;margin-bottom:12px;" id="helix-ph-chips">
                                <?php foreach ($helixPhCatalog as $ph): ?>
                                    <button type="button" class="btn btn-sm btn-secondary helix-ph-token"
                                            data-token="<?php echo htmlspecialchars((string) $ph['token'], ENT_QUOTES); ?>"
                                            title="<?php echo htmlspecialchars((string) ($ph['hint'] ?? ''), ENT_QUOTES); ?>">
                                        <?php echo htmlspecialchars((string) $ph['token']); ?>
                                    </button>
                                <?php endforeach; ?>
                            </div>
                            <div class="form-row" style="align-items:flex-end;">
                                <div class="form-group" style="flex:0 0 140px;">
                                    <label for="helix-ph-entity">Suche in</label>
                                    <select id="helix-ph-entity">
                                        <option value="artikel">Artikel</option>
                                        <option value="kunde">Kunden</option>
                                        <option value="projekt">Projekte</option>
                                        <option value="lieferant">Lieferanten</option>
                                        <option value="angebot">Angebote</option>
                                    </select>
                                </div>
                                <div class="form-group" style="flex:1 1 200px;">
                                    <label for="helix-ph-q">Picker-Suche</label>
                                    <input type="text" id="helix-ph-q" placeholder="Name, Nummer …" autocomplete="off">
                                </div>
                                <div class="form-group" style="flex:0 0 auto;">
                                    <button type="button" class="btn btn-secondary" id="helix-ph-search-btn">Suchen</button>
                                </div>
                            </div>
                            <div id="helix-ph-results" style="margin-top:8px;"></div>
                            <details style="margin-top:12px;">
                                <summary style="cursor:pointer;font-weight:600;">Beispiel: Pool-Standardangebot</summary>
                                <pre id="helix-ph-example" style="white-space:pre-wrap;font-size:12px;background:#fff;border:1px solid #eaeef2;padding:10px;border-radius:6px;margin:8px 0 0;"><?php echo htmlspecialchars($helixPhExample); ?></pre>
                                <button type="button" class="btn btn-sm btn-secondary" id="helix-ph-example-btn" style="margin-top:8px;">Beispiel in Anweisung übernehmen</button>
                            </details>
                            <details style="margin-top:10px;">
                                <summary style="cursor:pointer;font-weight:600;">Syntax-Hilfe</summary>
                                <ul class="hint" style="margin:8px 0 0;padding-left:18px;line-height:1.55;">
                                    <li><code>{{kunde.name}}</code> / <code>{{kunde.id}}</code> / <code>{{kunde.firma}}</code> – Kontext oder Nachfrage</li>
                                    <li><code>{{kunde.id:42}}</code> – fester Kunde (Picker)</li>
                                    <li><code>{{artikel:ART-NR}}</code> oder <code>{{artikel.id:123}}</code> – fester Artikel</li>
                                    <li><code>{{artikel.suche:Salzfilter}}</code> – Suche zur Laufzeit</li>
                                    <li><code>{{menge:2}}</code> fest · <code>{{menge}}</code> fragt nach</li>
                                    <li><code>{{angebot.titel:Pool-Standardangebot}}</code> · <code>{{angebot.nummer}}</code></li>
                                    <li><code>{{projekt:…}}</code> · <code>{{lieferant:…}}</code> · <code>{{rechnung.nummer}}</code></li>
                                    <li><code>{{input:kundenname}}</code> – Helix fragt nach wenn fehlend</li>
                                </ul>
                            </details>
                        </div>

                        <div class="form-row">
                            <div class="form-group">
                                <label for="preset_keywords">Trigger-Keywords</label>
                                <input type="text" id="preset_keywords" name="preset_keywords"
                                       value="<?php
                                       $kwEdit = is_array($helixPresetEdit['keywords'] ?? null) ? $helixPresetEdit['keywords'] : [];
                                       echo htmlspecialchars(implode(', ', $kwEdit), ENT_QUOTES);
                                       ?>"
                                       placeholder="Pool-Standardangebot, Monatsumsatz (kommagetrennt)">
                                <p class="hint">Wenn der Chat-Text ein Keyword enthält, wird dieses Preset aktiv.</p>
                            </div>
                            <div class="form-group">
                                <label for="preset_params_json">Parameter (JSON, optional)</label>
                                <textarea id="preset_params_json" name="preset_params_json" rows="4"
                                          placeholder='{"intent":"create_offer","title":"{{angebot.titel:Pool-Standard}}","items":[{"article_id":123,"quantity":1}]}'><?php
                                    $pj = (string) ($helixPresetEdit['params_json'] ?? '');
                                    if ($pj === '' && is_array($helixPresetEdit['params'] ?? null)) {
                                        $pj = (string) (json_encode($helixPresetEdit['params'], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) ?: '');
                                    }
                                    echo htmlspecialchars($pj);
                                ?></textarea>
                                <p class="hint">Auch hier Platzhalter erlaubt. <code>items</code> mit <code>article_id</code> → propose_offer-Positionen.</p>
                            </div>
                        </div>
                        <div class="form-group">
                            <label>
                                <input type="checkbox" name="preset_is_active" value="1"
                                    <?php
                                    $editActive = $helixPresetEdit ? !empty($helixPresetEdit['is_active']) : true;
                                    echo $editActive ? 'checked' : '';
                                    ?>>
                                Aktiv (im Chat-Widget sichtbar)
                            </label>
                        </div>
                        <div style="display:flex;gap:10px;flex-wrap:wrap;">
                            <button type="submit" class="btn btn-primary">
                                <?php echo $helixPresetEdit ? 'Vordefinition speichern' : 'Vordefinition anlegen'; ?>
                            </button>
                            <?php if ($helixPresetEdit): ?>
                                <a class="btn btn-secondary" href="?tab=assistant">Abbrechen</a>
                            <?php endif; ?>
                        </div>
                    </form>
                    <script>
                    (function () {
                        var ta = document.getElementById('preset_prompt_text');
                        var paramsTa = document.getElementById('preset_params_json');
                        var resultsEl = document.getElementById('helix-ph-results');
                        var qEl = document.getElementById('helix-ph-q');
                        var entityEl = document.getElementById('helix-ph-entity');
                        var searchBtn = document.getElementById('helix-ph-search-btn');
                        var exampleBtn = document.getElementById('helix-ph-example-btn');
                        var examplePre = document.getElementById('helix-ph-example');
                        var apiBase = '../assistant/api.php';

                        function insertAtCursor(el, text) {
                            if (!el) return;
                            el.focus();
                            var start = el.selectionStart != null ? el.selectionStart : el.value.length;
                            var end = el.selectionEnd != null ? el.selectionEnd : start;
                            var v = el.value || '';
                            var padL = start > 0 && !/\s$/.test(v.slice(0, start)) ? ' ' : '';
                            var padR = end < v.length && !/^\s/.test(v.slice(end)) ? ' ' : '';
                            var ins = padL + text + padR;
                            el.value = v.slice(0, start) + ins + v.slice(end);
                            var pos = start + ins.length;
                            if (el.setSelectionRange) el.setSelectionRange(pos, pos);
                        }

                        document.querySelectorAll('.helix-ph-token').forEach(function (btn) {
                            btn.addEventListener('click', function () {
                                insertAtCursor(ta, btn.getAttribute('data-token') || '');
                            });
                        });

                        if (exampleBtn && examplePre && ta) {
                            exampleBtn.addEventListener('click', function () {
                                if (ta.value.trim() && !confirm('Anweisung durch Beispiel ersetzen?')) return;
                                ta.value = examplePre.textContent || '';
                                ta.focus();
                            });
                        }

                        function renderResults(items) {
                            if (!resultsEl) return;
                            resultsEl.innerHTML = '';
                            if (!items || !items.length) {
                                resultsEl.innerHTML = '<p class="hint">Keine Treffer.</p>';
                                return;
                            }
                            var ul = document.createElement('div');
                            ul.style.cssText = 'display:flex;flex-direction:column;gap:6px;';
                            items.forEach(function (it) {
                                var row = document.createElement('div');
                                row.style.cssText = 'display:flex;flex-wrap:wrap;gap:8px;align-items:center;padding:6px 8px;background:#fff;border:1px solid #eaeef2;border-radius:6px;';
                                var lab = document.createElement('span');
                                lab.style.flex = '1 1 180px';
                                lab.textContent = it.label || ('#' + it.id);
                                row.appendChild(lab);
                                var b1 = document.createElement('button');
                                b1.type = 'button';
                                b1.className = 'btn btn-sm btn-primary';
                                b1.textContent = 'In Anweisung';
                                b1.addEventListener('click', function () {
                                    insertAtCursor(ta, it.token || '');
                                });
                                row.appendChild(b1);
                                if (paramsTa && it.token) {
                                    var b2 = document.createElement('button');
                                    b2.type = 'button';
                                    b2.className = 'btn btn-sm btn-secondary';
                                    b2.textContent = 'In Parameter';
                                    b2.title = 'Token an Parameter-JSON anhängen';
                                    b2.addEventListener('click', function () {
                                        insertAtCursor(paramsTa, it.token || '');
                                    });
                                    row.appendChild(b2);
                                }
                                if (it.token_nr && it.token_nr !== it.token) {
                                    var b3 = document.createElement('button');
                                    b3.type = 'button';
                                    b3.className = 'btn btn-sm btn-secondary';
                                    b3.textContent = 'Per Nr.';
                                    b3.title = it.token_nr;
                                    b3.addEventListener('click', function () {
                                        insertAtCursor(ta, it.token_nr);
                                    });
                                    row.appendChild(b3);
                                }
                                ul.appendChild(row);
                            });
                            resultsEl.appendChild(ul);
                        }

                        async function runSearch() {
                            if (!qEl || !entityEl) return;
                            var q = String(qEl.value || '').trim();
                            if (q.length < 1) {
                                if (resultsEl) resultsEl.innerHTML = '<p class="hint">Bitte Suchbegriff eingeben.</p>';
                                return;
                            }
                            if (resultsEl) resultsEl.innerHTML = '<p class="hint">Suche …</p>';
                            if (searchBtn) searchBtn.disabled = true;
                            try {
                                var res = await fetch(apiBase + '?action=preset_entity_search', {
                                    method: 'POST',
                                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
                                    credentials: 'same-origin',
                                    body: JSON.stringify({ entity: entityEl.value, q: q, limit: 12 })
                                });
                                var data = await res.json().catch(function () { return null; });
                                renderResults(data && data.results ? data.results : []);
                            } catch (e) {
                                if (resultsEl) resultsEl.innerHTML = '<p class="hint" style="color:#b02a37;">Suche fehlgeschlagen.</p>';
                            } finally {
                                if (searchBtn) searchBtn.disabled = false;
                            }
                        }

                        if (searchBtn) searchBtn.addEventListener('click', runSearch);
                        if (qEl) {
                            qEl.addEventListener('keydown', function (e) {
                                if (e.key === 'Enter') {
                                    e.preventDefault();
                                    runSearch();
                                }
                            });
                        }
                    })();
                    </script>

                    <?php if (!$helixPresets): ?>
                        <p>Noch keine Vordefinierungen. Nach DB-Update 2.86.0 erscheinen Seed-Beispiele.</p>
                    <?php else: ?>
                        <table class="data-table">
                            <thead>
                            <tr>
                                <th>Name</th>
                                <th>Kategorie</th>
                                <th>Keywords</th>
                                <th>Sort.</th>
                                <th>Status</th>
                                <th></th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($helixPresets as $pr): ?>
                                <tr>
                                    <td>
                                        <strong><?php echo htmlspecialchars((string) ($pr['name'] ?? '')); ?></strong>
                                        <?php if (!empty($pr['description'])): ?>
                                            <br><span class="hint"><?php echo htmlspecialchars((string) $pr['description']); ?></span>
                                        <?php endif; ?>
                                        <?php if (!empty($pr['is_system'])): ?>
                                            <br><span class="hint">System-Beispiel</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?php echo htmlspecialchars((string) ($pr['category_label'] ?? $pr['category'] ?? '')); ?></td>
                                    <td style="max-width:180px;font-size:12px;">
                                        <?php
                                        $kws = is_array($pr['keywords'] ?? null) ? $pr['keywords'] : [];
                                        echo htmlspecialchars(implode(', ', array_slice($kws, 0, 4)));
                                        if (count($kws) > 4) {
                                            echo ' …';
                                        }
                                        ?>
                                    </td>
                                    <td><?php echo (int) ($pr['sort_order'] ?? 100); ?></td>
                                    <td><?php echo !empty($pr['is_active']) ? 'Aktiv' : 'Aus'; ?></td>
                                    <td style="white-space:nowrap;">
                                        <a class="btn btn-sm btn-secondary" href="?tab=assistant&amp;edit_preset=<?php echo (int) $pr['id']; ?>">Bearbeiten</a>
                                        <form method="POST" action="?tab=assistant" style="display:inline;" onsubmit="return confirm('Vordefinition löschen?');">
                                            <input type="hidden" name="save_assistant_settings" value="1">
                                            <input type="hidden" name="assistant_delete_preset_id" value="<?php echo (int) $pr['id']; ?>">
                                            <button type="submit" class="btn btn-sm btn-danger">Löschen</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                <?php endif; ?>
            </div>

            <div class="settings-section">
                <h3>Gelernte Einträge (Memory)</h3>
                <p class="hint">Strukturierte Key→Artikel/Pakete aus Bestätigungen und Korrekturen. Keine Passwörter.</p>
                <?php if (!$helixMemory): ?>
                    <p>Noch keine Memory-Einträge.</p>
                <?php else: ?>
                    <table class="data-table">
                        <thead><tr><th>Typ</th><th>Schlüssel</th><th>Hits</th><th></th></tr></thead>
                        <tbody>
                        <?php foreach ($helixMemory as $mem): ?>
                            <tr>
                                <td><?php echo htmlspecialchars((string) ($mem['memory_type'] ?? '')); ?></td>
                                <td><?php echo htmlspecialchars((string) ($mem['key_label'] ?? $mem['key_norm'] ?? '')); ?></td>
                                <td><?php echo (int) ($mem['hit_count'] ?? 0); ?></td>
                                <td>
                                    <form method="POST" action="?tab=assistant" style="display:inline;" onsubmit="return confirm('Eintrag löschen?');">
                                        <input type="hidden" name="save_assistant_settings" value="1">
                                        <input type="hidden" name="assistant_delete_memory_id" value="<?php echo (int) $mem['id']; ?>">
                                        <button type="submit" class="btn btn-sm btn-danger">Löschen</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                    <form method="POST" action="?tab=assistant" onsubmit="return confirm('Gesamtes Helix-Memory leeren?');">
                        <input type="hidden" name="save_assistant_settings" value="1">
                        <input type="hidden" name="assistant_clear_memory" value="1">
                        <button type="submit" class="btn btn-sm btn-danger">Memory leeren</button>
                    </form>
                <?php endif; ?>
            </div>
        </div>

        <!-- Tab: Lizenzen -->
        <?php
        require_once __DIR__ . '/../../includes/License.php';
        $mainLicense = License::readLicenseData();
        $licenseModuleCatalog = License::getModuleCatalog();
        $moduleLicenses = License::readModuleLicenses();
        $highlightModule = trim((string) ($_GET['module'] ?? ''));
        $isMasterUser = Auth::isMasterUser();
        ?>
        <div class="tab-content <?php echo $activeTab === 'licenses' ? 'active' : ''; ?>">
            <div class="settings-section">
                <h3>Hauptlizenz (MasterDesk Pro)</h3>
                <p class="hint">Produkt: <code><?php echo htmlspecialchars(License::getProduct()); ?></code>
                    · Domain: <code><?php echo htmlspecialchars(License::getCurrentDomain()); ?></code></p>
                <?php if ($mainLicense && License::isLicensed()): ?>
                    <table class="data-table">
                        <tr><th>Status</th><td><span class="badge badge-success">Aktiv</span></td></tr>
                        <tr><th>Domain</th><td><?php echo htmlspecialchars((string) $mainLicense['domain']); ?></td></tr>
                        <tr><th>Schlüssel</th><td><code><?php echo htmlspecialchars(substr((string) $mainLicense['key'], 0, 8) . '…'); ?></code></td></tr>
                        <tr><th>Aktiviert</th><td><?php echo htmlspecialchars((string) ($mainLicense['activated_at'] ?? '—')); ?></td></tr>
                        <?php if (!empty($mainLicense['customer'])): ?>
                            <tr><th>Kunde</th><td><?php echo htmlspecialchars((string) $mainLicense['customer']); ?></td></tr>
                        <?php endif; ?>
                    </table>
                <?php else: ?>
                    <div class="alert alert-error" style="margin-bottom:12px;">Keine gültige Hauptlizenz hinterlegt.</div>
                    <div class="form-row" style="align-items:flex-end;gap:10px;flex-wrap:wrap;">
                        <div class="form-group" style="flex:2;min-width:260px;">
                            <label for="main-license-key">Lizenzschlüssel (MasterDeskPro)</label>
                            <input type="text" id="main-license-key" class="license-key-input"
                                   placeholder="MASTERDESKPR-XXXX-XXXX-XXXX" autocomplete="off"
                                   style="font-family:ui-monospace,Consolas,monospace;letter-spacing:0.06em;text-transform:uppercase;">
                        </div>
                        <button type="button" class="btn btn-primary" id="btn-activate-main-license">Lizenz aktivieren</button>
                        <a class="btn btn-secondary" href="../../license.php">Aktivierungsseite öffnen</a>
                    </div>
                    <div class="alert alert-error" id="main-lic-error" style="display:none;margin-top:12px;"></div>
                    <div class="alert alert-success" id="main-lic-success" style="display:none;margin-top:12px;"></div>
                    <script>
                    (function () {
                        var btn = document.getElementById('btn-activate-main-license');
                        if (!btn) return;
                        btn.addEventListener('click', async function () {
                            var key = (document.getElementById('main-license-key').value || '').trim();
                            var err = document.getElementById('main-lic-error');
                            var ok = document.getElementById('main-lic-success');
                            err.style.display = 'none';
                            ok.style.display = 'none';
                            if (!key) { err.textContent = 'Bitte Lizenzschlüssel eingeben.'; err.style.display = 'block'; return; }
                            btn.disabled = true;
                            btn.textContent = 'Prüfe …';
                            try {
                                var res = await fetch('../../api/license_activate.php', {
                                    method: 'POST',
                                    headers: { 'Content-Type': 'application/json' },
                                    body: JSON.stringify({ license_key: key })
                                });
                                var data = await res.json();
                                if (data.status === 'success') {
                                    ok.textContent = data.message || 'Lizenz aktiviert.';
                                    ok.style.display = 'block';
                                    setTimeout(function () { location.reload(); }, 1200);
                                } else {
                                    err.textContent = data.message || 'Aktivierung fehlgeschlagen.';
                                    err.style.display = 'block';
                                    btn.disabled = false;
                                    btn.textContent = 'Lizenz aktivieren';
                                }
                            } catch (e) {
                                err.textContent = 'Netzwerkfehler oder ungültige Server-Antwort.';
                                err.style.display = 'block';
                                btn.disabled = false;
                                btn.textContent = 'Lizenz aktivieren';
                            }
                        });
                    })();
                    </script>
                <?php endif; ?>
            </div>

            <div class="settings-section">
                <h3>Modul-Lizenzen</h3>
                <p class="hint">Zusatzmodule: 14 Tage Test, danach Kauflizenz im <a href="<?php echo htmlspecialchars(License::getShopUrl()); ?>" target="_blank" rel="noopener">CodeKreativ-Shop</a>. Nach Online-Zahlung wird die Lizenz automatisch erzeugt, per PDF-Mail zugestellt und – bei hinterlegter CRM-URL – eingetragen.</p>

                <?php foreach ($licenseModuleCatalog as $moduleKey => $moduleMeta): ?>
                    <?php
                    $stored = $moduleLicenses[$moduleKey] ?? null;
                    $isActive = License::isModuleLicensed($moduleKey);
                    $trialStatus = License::getModuleTrialStatus($moduleKey);
                    $trialActive = $trialStatus['state'] === 'active';
                    $priceLabel = $moduleMeta['price_label'] ?? '';
                    $boxClass = ($highlightModule === $moduleKey) ? 'form-section' : 'form-section';
                    ?>
                    <div class="<?php echo $boxClass; ?>" style="border:1px solid #e2e8f0;border-radius:8px;padding:16px;margin-bottom:16px;<?php echo $highlightModule === $moduleKey ? 'border-color:#2563eb;' : ''; ?>">
                        <h4 style="margin-top:0;"><?php echo htmlspecialchars($moduleMeta['label']); ?></h4>
                        <p class="hint" style="margin-top:0;">
                            <a href="../<?php echo htmlspecialchars($moduleKey); ?>/license.php">Lizenzseite öffnen</a>
                        </p>
                        <?php if ($priceLabel !== ''): ?>
                            <p class="hint" style="margin-top:0;">Kauflizenz: <strong><?php echo htmlspecialchars($priceLabel); ?></strong>
                                · <?php echo (int) License::getModuleTrialDays($moduleKey); ?> Tage Test einmalig möglich</p>
                        <?php endif; ?>
                        <?php if ($isActive && is_array($stored)): ?>
                            <p><span class="badge badge-success">Lizenziert</span>
                                · Domain <?php echo htmlspecialchars((string) $stored['domain']); ?>
                                <?php if (!empty($stored['customer'])): ?> · <?php echo htmlspecialchars((string) $stored['customer']); ?><?php endif; ?>
                            </p>
                            <form method="POST" style="display:inline;" onsubmit="return confirm('Modul-Lizenz wirklich entfernen?');">
                                <input type="hidden" name="deactivate_module_license" value="1">
                                <input type="hidden" name="module_key" value="<?php echo htmlspecialchars($moduleKey); ?>">
                                <button type="submit" class="btn btn-sm btn-danger">Lizenz entfernen</button>
                            </form>
                            <?php if ($moduleKey === 'pos'): ?>
                                <a href="../pos/register.php" class="btn btn-sm btn-primary">Zur Kasse</a>
                            <?php endif; ?>
                        <?php elseif ($trialActive): ?>
                            <p><span class="badge badge-success">Test aktiv</span>
                                · noch <?php echo (int) ($trialStatus['days_left'] ?? 0); ?> Tag(e)
                                · bis <?php echo htmlspecialchars(date('d.m.Y', strtotime((string) $trialStatus['expires_at']))); ?>
                            </p>
                            <p class="hint">Nach Ablauf ist eine Kauflizenz (<?php echo htmlspecialchars($priceLabel ?: '699 € einmalig'); ?>) erforderlich.</p>
                            <?php if ($moduleKey === 'pos'): ?>
                                <a href="../pos/register.php" class="btn btn-sm btn-primary">Zur Kasse</a>
                            <?php endif; ?>
                            <?php if ($isMasterUser): ?>
                                <form method="POST" style="display:inline;margin-left:8px;" onsubmit="return confirm('Testzeitraum wirklich zurücksetzen? Der Kunde kann danach den <?php echo (int) License::getModuleTrialDays($moduleKey); ?>-Tage-Test erneut starten.');">
                                    <input type="hidden" name="reset_module_trial" value="1">
                                    <input type="hidden" name="module_key" value="<?php echo htmlspecialchars($moduleKey); ?>">
                                    <button type="submit" class="btn btn-sm btn-secondary">Test zurücksetzen</button>
                                </form>
                            <?php endif; ?>
                        <?php else: ?>
                            <div class="alert alert-error" style="margin-bottom:12px;">
                                <strong>Nicht lizenziert.</strong>
                                <?php if ($trialStatus['state'] === 'expired'): ?>
                                    Testzeitraum abgelaufen. Kauflizenz <?php echo htmlspecialchars($priceLabel ?: '699 € einmalig'); ?> erforderlich.
                                    <a class="btn btn-sm btn-primary" href="<?php echo htmlspecialchars(License::getShopProductUrl($moduleKey)); ?>" target="_blank" rel="noopener">Im Shop kaufen</a>
                                <?php else: ?>
                                    <a class="btn btn-sm btn-primary" href="<?php echo htmlspecialchars(License::getShopProductUrl($moduleKey)); ?>" target="_blank" rel="noopener">Im Shop kaufen</a>
                                    oder per E-Mail
                                    <a href="mailto:<?php echo htmlspecialchars($moduleMeta['contact_email']); ?>?subject=Kauflizenz%20<?php echo urlencode($moduleMeta['label']); ?>"> <?php echo htmlspecialchars($moduleMeta['contact_email']); ?></a>.
                                <?php endif; ?>
                            </div>
                            <?php if ($trialStatus['state'] === 'none' && License::isLicensed()): ?>
                                <form method="POST" style="margin-bottom:12px;">
                                    <input type="hidden" name="start_module_trial" value="1">
                                    <input type="hidden" name="module_key" value="<?php echo htmlspecialchars($moduleKey); ?>">
                                    <button type="submit" class="btn btn-secondary btn-sm">
                                        <?php echo (int) License::getModuleTrialDays($moduleKey); ?>-Tage-Test starten
                                    </button>
                                </form>
                            <?php endif; ?>
                            <?php if ($isMasterUser && $trialStatus['state'] === 'expired'): ?>
                                <form method="POST" style="margin-bottom:12px;" onsubmit="return confirm('Testzeitraum wirklich zurücksetzen? Der <?php echo (int) License::getModuleTrialDays($moduleKey); ?>-Tage-Test kann danach erneut gestartet werden.');">
                                    <input type="hidden" name="reset_module_trial" value="1">
                                    <input type="hidden" name="module_key" value="<?php echo htmlspecialchars($moduleKey); ?>">
                                    <button type="submit" class="btn btn-secondary btn-sm">Test zurücksetzen</button>
                                </form>
                            <?php endif; ?>
                            <div class="form-group">
                                <label>Lizenzschlüssel für <?php echo htmlspecialchars($moduleMeta['label']); ?></label>
                                <input type="text" class="license-key-input module-license-key" data-module="<?php echo htmlspecialchars($moduleKey); ?>"
                                       placeholder="PRÄFIX-XXXX-XXXX-XXXX" style="font-family:monospace;letter-spacing:0.05em;">
                            </div>
                            <button type="button" class="btn btn-primary btn-activate-module" data-module="<?php echo htmlspecialchars($moduleKey); ?>">Modul-Lizenz aktivieren</button>
                            <span class="hint module-license-msg" data-module="<?php echo htmlspecialchars($moduleKey); ?>" style="margin-left:8px;"></span>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
            <script>
            document.querySelectorAll('.btn-activate-module').forEach(function (btn) {
                btn.addEventListener('click', async function () {
                    const moduleKey = btn.getAttribute('data-module');
                    const input = document.querySelector('.module-license-key[data-module="' + moduleKey + '"]');
                    const msg = document.querySelector('.module-license-msg[data-module="' + moduleKey + '"]');
                    const key = (input && input.value || '').trim();
                    if (!key) {
                        if (msg) msg.textContent = 'Bitte Schlüssel eingeben.';
                        return;
                    }
                    btn.disabled = true;
                    if (msg) msg.textContent = 'Prüfe …';
                    try {
                        const res = await fetch('../../api/module_license_activate.php', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify({ module: moduleKey, license_key: key })
                        });
                        const data = await res.json();
                        if (data.status === 'success') {
                            window.location.href = '?tab=licenses&success=' + encodeURIComponent(data.message || 'Aktiviert');
                        } else {
                            if (msg) msg.textContent = data.message || 'Fehler';
                            btn.disabled = false;
                        }
                    } catch (e) {
                        if (msg) msg.textContent = 'Netzwerkfehler';
                        btn.disabled = false;
                    }
                });
            });
            </script>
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

                <div class="settings-section" style="margin-top:20px;">
                    <h3>Field App – eingeschränkter Zugang</h3>
                    <p class="hint">
                        Wenn für die Rolle <strong>Monteur</strong> aktiviert, landet der Benutzer nach dem Login direkt in der Field App
                        und kann nur Field-App-Funktionen nutzen (kein Dashboard, keine CRM-Navigation).
                        Pro Benutzer kann dies unter <strong>Benutzerverwaltung</strong> individuell überschrieben werden.
                        In der Field App werden nur Field-App-Funktionen als Kacheln angezeigt (kein Sprung ins CRM).
                        Monteure sehen ausschließlich ihre zugewiesenen Projekte und Einsätze.
                    </p>
                    <label style="display:flex;align-items:center;gap:8px;max-width:420px;">
                        <input type="checkbox" name="role_field_app_only[monteur]" value="1"
                            <?php echo !empty($roleFieldAppOnly['monteur']) ? 'checked' : ''; ?>>
                        Monteur: nur Field App
                    </label>
                </div>

                <div class="form-actions">
                    <button type="submit" class="btn btn-primary">💾 Modulrechte speichern</button>
                </div>
            </form>
        </div>

        <?php if (!empty($isMasterUserForRollout)): ?>
        <!-- Tab: Modul-Status / Rollout (nur Master) -->
        <div class="tab-content <?php echo $activeTab === 'rollout' ? 'active' : ''; ?>">
            <form method="POST" action="?tab=rollout" id="module-rollout-form">
                <input type="hidden" name="save_module_rollout" value="1">

                <div class="settings-section">
                    <h3>Modul-Status (Rollout)</h3>
                    <p class="hint">
                        Steuert die Sichtbarkeit und Nutzung zusätzlich zu Modulrechten und Lizenzen.
                        <strong>In Entwicklung</strong>: nur Master ·
                        <strong>Testphase</strong>: Master + ausgewählte Benutzer ·
                        <strong>Veröffentlicht</strong>: alle mit normaler Modulberechtigung.
                        Standard für bestehende Module: Veröffentlicht.
                    </p>

                    <table class="data-table" id="module-rollout-table">
                        <thead>
                            <tr>
                                <th style="width:22%;">Modul</th>
                                <th style="width:18%;">Status</th>
                                <th>Tester (bei Testphase)</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($moduleCatalog as $moduleKey => $moduleLabel): ?>
                                <?php
                                $rolloutRow = $moduleRollout[$moduleKey] ?? ['status' => ModuleRollout::STATUS_PUBLISHED, 'testers' => []];
                                $rolloutStatus = ModuleRollout::normalizeStatus((string) ($rolloutRow['status'] ?? ModuleRollout::STATUS_PUBLISHED));
                                $rolloutTesters = array_map('intval', $rolloutRow['testers'] ?? []);
                                $testerSelectId = 'rollout-testers-' . preg_replace('/[^a-z0-9_]/i', '_', (string) $moduleKey);
                                ?>
                                <tr class="module-rollout-row" data-module="<?php echo htmlspecialchars((string) $moduleKey); ?>">
                                    <td>
                                        <?php echo htmlspecialchars((string) $moduleLabel); ?>
                                        <div class="hint" style="margin:4px 0 0;font-size:12px;"><code><?php echo htmlspecialchars((string) $moduleKey); ?></code></div>
                                    </td>
                                    <td>
                                        <select
                                            name="module_rollout[<?php echo htmlspecialchars((string) $moduleKey); ?>][status]"
                                            class="module-rollout-status"
                                            data-testers="<?php echo htmlspecialchars($testerSelectId); ?>"
                                            style="width:100%;"
                                        >
                                            <?php foreach ($moduleRolloutLabels as $statusKey => $statusLabel): ?>
                                                <option value="<?php echo htmlspecialchars($statusKey); ?>" <?php echo $rolloutStatus === $statusKey ? 'selected' : ''; ?>>
                                                    <?php echo htmlspecialchars($statusLabel); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </td>
                                    <td>
                                        <select
                                            id="<?php echo htmlspecialchars($testerSelectId); ?>"
                                            name="module_rollout[<?php echo htmlspecialchars((string) $moduleKey); ?>][testers][]"
                                            class="module-rollout-testers"
                                            multiple
                                            size="4"
                                            style="width:100%;min-width:220px;<?php echo $rolloutStatus === ModuleRollout::STATUS_TESTING ? '' : 'opacity:0.45;'; ?>"
                                            <?php echo $rolloutStatus === ModuleRollout::STATUS_TESTING ? '' : 'disabled'; ?>
                                        >
                                            <?php foreach ($moduleRolloutUsers as $rolloutUser): ?>
                                                <?php
                                                $uid = (int) ($rolloutUser['id'] ?? 0);
                                                if ($uid <= 0) {
                                                    continue;
                                                }
                                                $uname = trim((string) ($rolloutUser['last_name'] ?? '') . ', ' . (string) ($rolloutUser['first_name'] ?? ''), ' ,');
                                                if ($uname === '') {
                                                    $uname = (string) ($rolloutUser['username'] ?? ('#' . $uid));
                                                }
                                                ?>
                                                <option value="<?php echo $uid; ?>" <?php echo in_array($uid, $rolloutTesters, true) ? 'selected' : ''; ?>>
                                                    <?php echo htmlspecialchars($uname); ?>
                                                    <?php if (!empty($rolloutUser['username'])): ?>
                                                        (<?php echo htmlspecialchars((string) $rolloutUser['username']); ?>)
                                                    <?php endif; ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <div class="hint" style="margin-top:4px;font-size:12px;">Mehrfachauswahl mit Strg/Cmd.</div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div class="form-actions">
                    <button type="submit" class="btn btn-primary">💾 Modul-Status speichern</button>
                </div>
            </form>
            <script>
            (function () {
                function syncTesterSelect(selectEl) {
                    var testersId = selectEl.getAttribute('data-testers');
                    var testers = testersId ? document.getElementById(testersId) : null;
                    if (!testers) return;
                    var isTesting = selectEl.value === 'testing';
                    testers.disabled = !isTesting;
                    testers.style.opacity = isTesting ? '1' : '0.45';
                }
                document.querySelectorAll('.module-rollout-status').forEach(function (el) {
                    syncTesterSelect(el);
                    el.addEventListener('change', function () { syncTesterSelect(el); });
                });
            })();
            </script>
        </div>
        <?php endif; ?>

        <!-- Tab: Menü -->
        <div class="tab-content <?php echo $activeTab === 'navigation' ? 'active' : ''; ?>">
            <form method="POST" action="?tab=navigation">
                <input type="hidden" name="save_nav_menu_layout" value="1">

                <div class="settings-section">
                    <h3>Menügruppen</h3>
                    <p class="hint">Benennen Sie die Hauptgruppen im Seitenmenü um und legen Sie die Reihenfolge fest (kleinere Zahl = weiter oben).</p>
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Schlüssel</th>
                                <th>Bezeichnung</th>
                                <th>Icon</th>
                                <th>Reihenfolge</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($navMenuLayout['groups'] as $navGroupRow): ?>
                                <tr>
                                    <td><code><?php echo htmlspecialchars($navGroupRow['key']); ?></code></td>
                                    <td>
                                        <input type="text"
                                               name="nav_group[<?php echo htmlspecialchars($navGroupRow['key']); ?>][label]"
                                               value="<?php echo htmlspecialchars($navGroupRow['label']); ?>"
                                               style="width:100%;">
                                    </td>
                                    <td>
                                        <select name="nav_group[<?php echo htmlspecialchars($navGroupRow['key']); ?>][icon]">
                                            <?php foreach ($navMenuIconOptions as $iconKey => $iconLabel): ?>
                                                <option value="<?php echo htmlspecialchars($iconKey); ?>" <?php echo ($navGroupRow['icon'] ?? '') === $iconKey ? 'selected' : ''; ?>>
                                                    <?php echo htmlspecialchars($iconLabel); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </td>
                                    <td>
                                        <input type="number"
                                               name="nav_group[<?php echo htmlspecialchars($navGroupRow['key']); ?>][sort]"
                                               value="<?php echo (int) ($navGroupRow['sort'] ?? 0); ?>"
                                               style="width:90px;">
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div class="settings-section" style="margin-top:20px;">
                    <h3>Menüpunkte zuordnen</h3>
                    <p class="hint">
                        Ordnen Sie jeden Menüpunkt einer Gruppe zu. Sichtbarkeit pro Rolle steuern Sie weiterhin unter „Module“.
                        Erweiterungen (Add-ons) und Verwaltung werden automatisch ergänzt.
                    </p>
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Menüpunkt</th>
                                <th>Gruppe</th>
                                <th>Reihenfolge in Gruppe</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($navMenuItemLabels as $itemKey => $itemLabel): ?>
                                <?php $itemCfg = $navMenuItemMap[$itemKey] ?? ['group' => 'crm', 'sort' => 999]; ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($itemLabel); ?></td>
                                    <td>
                                        <select name="nav_item_group[<?php echo htmlspecialchars($itemKey); ?>]">
                                            <?php foreach ($navMenuGroupLabels as $groupKey => $groupLabel): ?>
                                                <option value="<?php echo htmlspecialchars($groupKey); ?>" <?php echo ($itemCfg['group'] ?? '') === $groupKey ? 'selected' : ''; ?>>
                                                    <?php echo htmlspecialchars($groupLabel); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </td>
                                    <td>
                                        <input type="number"
                                               name="nav_item_sort[<?php echo htmlspecialchars($itemKey); ?>]"
                                               value="<?php echo (int) ($itemCfg['sort'] ?? 0); ?>"
                                               style="width:90px;">
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div class="form-actions">
                    <button type="submit" class="btn btn-primary">💾 Menü speichern</button>
                </div>
            </form>

            <form method="POST" action="?tab=navigation" style="margin-top:12px;" onsubmit="return confirm('Menü wirklich auf Standard zurücksetzen?');">
                <input type="hidden" name="reset_nav_menu_layout" value="1">
                <button type="submit" class="btn btn-secondary">↺ Standard wiederherstellen</button>
            </form>
        </div>

        <!-- Tab: Projektrechte -->
        <div class="tab-content <?php echo $activeTab === 'project_rights' ? 'active' : ''; ?>">
            <form method="POST" action="?tab=project_rights">
                <input type="hidden" name="save_project_field_permissions" value="1">

                <div class="settings-section">
                    <h3>Projektdaten in der Einsatzplanung</h3>
                    <p class="hint">
                        Steuert, welche Bereiche und Belege ein Benutzer beim Klick auf einen Kalendereinsatz sieht.
                        Unter „Beträge anzeigen“ legen Sie fest, ob Preise/Summen sichtbar sind oder ausgeblendet werden (—).
                        Administratoren sehen immer alles.
                    </p>

                    <h4 style="margin-top:20px;">Sichtbare Bereiche</h4>
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Bereich</th>
                                <?php foreach ($projectFieldRoles as $roleKey => $roleLabel): ?>
                                    <th><?php echo htmlspecialchars($roleLabel); ?></th>
                                <?php endforeach; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($projectFieldSections as $sectionKey => $sectionLabel): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($sectionLabel); ?></td>
                                    <?php foreach ($projectFieldRoles as $roleKey => $_roleLabel): ?>
                                        <td>
                                            <label style="display:flex;align-items:center;gap:6px;">
                                                <input type="checkbox"
                                                    name="project_field_permissions[<?php echo htmlspecialchars($roleKey); ?>][sections][<?php echo htmlspecialchars($sectionKey); ?>]"
                                                    value="1"
                                                    <?php echo !empty($projectFieldPermissions[$roleKey]['sections'][$sectionKey]) ? 'checked' : ''; ?>>
                                                Sichtbar
                                            </label>
                                        </td>
                                    <?php endforeach; ?>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>

                    <h4 style="margin-top:24px;">Beträge anzeigen</h4>
                    <p class="hint">Wenn deaktiviert, werden Beträge in Listen und Übersichten als „—“ ausgegeben.</p>
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Beleg / Datenfeld</th>
                                <?php foreach ($projectFieldRoles as $roleKey => $roleLabel): ?>
                                    <th><?php echo htmlspecialchars($roleLabel); ?></th>
                                <?php endforeach; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($projectFieldAmounts as $amountKey => $amountLabel): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($amountLabel); ?></td>
                                    <?php foreach ($projectFieldRoles as $roleKey => $_roleLabel): ?>
                                        <td>
                                            <label style="display:flex;align-items:center;gap:6px;">
                                                <input type="checkbox"
                                                    name="project_field_permissions[<?php echo htmlspecialchars($roleKey); ?>][amounts][<?php echo htmlspecialchars($amountKey); ?>]"
                                                    value="1"
                                                    <?php echo !empty($projectFieldPermissions[$roleKey]['amounts'][$amountKey]) ? 'checked' : ''; ?>>
                                                Mit Betrag
                                            </label>
                                        </td>
                                    <?php endforeach; ?>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div class="form-actions">
                    <button type="submit" class="btn btn-primary">💾 Projektrechte speichern</button>
                </div>
            </form>
        </div>

        <!-- Tab: Modul-Installer -->
        <div class="tab-content <?php echo $activeTab === 'extensions' ? 'active' : ''; ?>">
            <?php include __DIR__ . '/module_extensions.inc.php'; ?>
        </div>

        <!-- Tab: System-Backup -->
        <div class="tab-content <?php echo $activeTab === 'backup' ? 'active' : ''; ?>">
            <div class="settings-section">
                <h3>Automatisches System-Backup</h3>
                <p class="hint">
                    Vollständiges Systembackup: <strong>MySQL-Datenbank als SQL-Dump</strong> (alle Tabellen der in
                    <code>config/db_config.php</code> konfigurierten Datenbank, z.&nbsp;B. <code>d04771e5</code> auf KAS)
                    sowie <strong>alle CRM-Ordner und -Dateien</strong>.
                    Ausgenommen sind nur bereits vorhandene Backup-ZIPs unter <code>uploads/backups/</code>, damit sich die Archive nicht selbst mitvervielfachen.
                    Upload per <strong>KAS-FTP</strong>; WebDesk-Sync über die Windows-App <strong>backup-sync</strong>.
                </p>

                <div
                    id="backup-kas-cron-hint"
                    class="settings-section"
                    data-flash="<?php echo $showBackupCronHint ? '1' : '0'; ?>"
                    style="background:#fffbea;border:1px solid #e6d98a;border-radius:8px;padding:16px;margin-bottom:20px;<?php echo $showBackupCronHint ? '' : 'display:none;'; ?>"
                >
                    <h3 style="margin-top:0;">Cronjob im KAS (empfohlen)</h3>
                    <p class="hint">
                        Im KAS eine <strong>URL</strong> eintragen — kein PHP-Befehl. HTTP-Benutzer, HTTP-Passwort und E-Mail <strong>leer lassen</strong>.
                    </p>
                    <p class="hint">KAS → <strong>Tools → Cronjobs → Cronjob anlegen</strong> → z.&nbsp;B. täglich <strong>02:30</strong> → URL unten kopieren.</p>
                    <?php
                    $cronUrl = (string) ($backupSettings['cron_url'] ?? '');
                    if ($cronUrl === '' && method_exists('BackupSettings', 'getCronUrl')) {
                        $cronUrl = BackupSettings::getCronUrl();
                    }
                    if ($cronUrl === '') {
                        $httpsOn = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
                        $scheme = $httpsOn ? 'https' : 'http';
                        $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
                        $cronUrl = $scheme . '://' . $host . '/cron/backup.php?token=BITTE_EINSTELLUNGEN_SPEICHERN';
                    }
                    ?>
                    <label><strong>Cron-URL (komplett kopieren)</strong></label>
                    <pre style="background:#f4f4f4;padding:12px;border-radius:6px;overflow:auto;user-select:all;margin:8px 0;"><?php echo htmlspecialchars($cronUrl); ?></pre>
                    <p class="hint">Cron-URL kopieren und im KAS eintragen. URL nicht öffentlich teilen.</p>
                    <p class="hint"><strong>Diagnose:</strong> Cron-URL + <code>&amp;status=1</code> im Browser öffnen (zeigt Serverzeit und ob Backup fällig ist).</p>
                    <p class="hint"><strong>Wichtig:</strong> Der Cronjob bzw. die stündliche Hintergrundprüfung startet das Backup <strong>höchstens 1× pro Tag</strong>, frühestens ab der eingestellten Uhrzeit (Serverzeit) — auch bei Fehlern kein automatischer stündlicher Retry. Manuelles Backup bleibt jederzeit möglich.</p>
                </div>

                <div class="settings-section" style="background:#eef6ff;border:1px solid #b6d4fe;border-radius:8px;padding:16px;margin-bottom:20px;">
                    <h3 style="margin-top:0;">Windows-App: FTP → WebDesk</h3>
                    <p class="hint">
                        Kopiert neue CRM-Backups vom KAS-FTP automatisch auf Ihr WebDesk-Laufwerk (täglich, mit Windows-Autostart).
                    </p>
                    <?php if ($backupSyncAvailable): ?>
                        <p class="hint">Server-Ordner gefunden: <code><?php echo htmlspecialchars($backupSyncDir); ?></code></p>
                        <a href="?tab=backup&amp;download_backup_sync_app=1" class="btn btn-primary">⬇ Windows-App herunterladen (ZIP)</a>
                        <p class="hint" style="margin-top:10px;">
                            Die ZIP enthält die <strong>config.json</strong> aus dem Server-Ordner <code>/backup-sync</code>.
                            Nach dem Entpacken: <strong>Start-BackupSync.bat</strong> starten.
                            Voraussetzung: <a href="https://www.python.org/downloads/" target="_blank" rel="noopener">Python 3</a> auf dem PC.
                        </p>
                    <?php else: ?>
                        <div class="alert alert-error">
                            Ordner <code>backup-sync</code> auf dem Server nicht gefunden.
                            Bitte unter <code>/backup-sync</code> (Webroot) oder neben dem CRM ablegen.
                        </div>
                    <?php endif; ?>
                </div>

                <?php if (!empty($backupSettings['last_run_at'])): ?>
                    <div class="alert <?php echo ($backupSettings['last_status'] ?? '') === 'success' ? 'alert-success' : 'alert-error'; ?>">
                        Letzter Lauf: <?php echo htmlspecialchars(date('d.m.Y H:i', strtotime($backupSettings['last_run_at']))); ?>
                        — <?php echo htmlspecialchars($backupSettings['last_message'] ?? ''); ?>
                        <?php if (!empty($backupSettings['last_file'])): ?>
                            <br>Datei: <?php echo htmlspecialchars($backupSettings['last_file']); ?>
                        <?php endif; ?>
                    </div>
                    <form method="POST" action="?tab=backup" style="margin-bottom:16px;">
                        <button type="submit" name="delete_last_backup_for_test" value="1" class="btn btn-secondary"
                            onclick="return confirm('Letztes lokales Backup löschen und Auto-Backup für heute freischalten?');">
                            🗑 Letztes Backup löschen (Auto-Test)
                        </button>
                    </form>
                <?php endif; ?>

                <form method="POST" action="?tab=backup">

                    <div class="form-row">
                        <div class="form-group">
                            <label>
                                <input type="checkbox" name="backup_enabled" value="1" <?php echo !empty($backupSettings['enabled']) ? 'checked' : ''; ?>>
                                Automatisches Backup aktivieren
                            </label>
                        </div>
                        <div class="form-group">
                            <label for="backup_schedule_time">Uhrzeit (täglich)</label>
                            <input type="time" id="backup_schedule_time" name="backup_schedule_time" value="<?php echo htmlspecialchars($backupSettings['schedule_time'] ?? '02:00'); ?>">
                        </div>
                        <div class="form-group">
                            <label for="backup_retention_count">Aufbewahrung (lokal)</label>
                            <input type="number" id="backup_retention_count" name="backup_retention_count" min="1" max="100" value="<?php echo (int) ($backupSettings['retention_count'] ?? 10); ?>">
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="backup_storage_type">Speicherort auf dem Server</label>
                            <select id="backup_storage_type" name="backup_storage_type">
                                <?php $st = BackupSettings::normalizeStorageType((string) ($backupSettings['storage_type'] ?? 'kas_ftp')); ?>
                                <option value="kas_ftp" <?php echo $st === 'kas_ftp' ? 'selected' : ''; ?>>KAS-FTP (Webspace) — Standard</option>
                                <option value="local" <?php echo $st === 'local' ? 'selected' : ''; ?>>Nur lokal (uploads/backups, ohne FTP-Upload)</option>
                            </select>
                            <small class="hint">WebDesk-Sync erfolgt über die Windows-App im Ordner <code>backup-sync/</code>.</small>
                        </div>
                    </div>

                    <h4>KAS-FTP (Webspace)</h4>
                    <p class="hint">FTP-Zugangsdaten aus dem KAS für Ihren Webspace. Die Windows-App liest neue Backups aus diesem Ordner und kopiert sie auf WebDesk.</p>
                    <div class="form-row">
                        <div class="form-group">
                            <label for="backup_kas_ftp_host">FTP-Host</label>
                            <input type="text" id="backup_kas_ftp_host" name="backup_kas_ftp_host" value="<?php echo htmlspecialchars($backupSettings['kas_ftp_host'] ?? 'w0218130.kasserver.com'); ?>">
                        </div>
                        <div class="form-group">
                            <label for="backup_kas_ftp_user">FTP-Benutzer</label>
                            <input type="text" id="backup_kas_ftp_user" name="backup_kas_ftp_user" value="<?php echo htmlspecialchars($backupSettings['kas_ftp_user'] ?? 'w0218130'); ?>">
                        </div>
                        <div class="form-group">
                            <label for="backup_kas_ftp_pass">FTP-Passwort</label>
                            <input type="password" id="backup_kas_ftp_pass" name="backup_kas_ftp_pass" placeholder="<?php echo !empty($backupSettings['has_kas_ftp_password']) ? '•••••••• (gespeichert)' : 'Passwort eingeben'; ?>" autocomplete="new-password">
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group" style="flex:2;">
                            <label for="backup_kas_ftp_path">Zielordner auf dem Webspace</label>
                            <input type="text" id="backup_kas_ftp_path" name="backup_kas_ftp_path" value="<?php echo htmlspecialchars($backupSettings['kas_ftp_path'] ?? 'backups'); ?>" placeholder="backups">
                            <small class="hint">Relativer Pfad ab FTP-Root (Ordner wird bei Bedarf angelegt).</small>
                        </div>
                    </div>

                    <h4>Hinweise und Verschlüsselung</h4>
                    <p class="hint">E-Mail über den SMTP-Versand der Installation. Passwörter und Secrets werden nicht mitgeschickt und nicht protokolliert.</p>
                    <div class="form-row">
                        <div class="form-group">
                            <label for="backup_notify_email">E-Mail bei Backup</label>
                            <input type="email" id="backup_notify_email" name="backup_notify_email" value="<?php echo htmlspecialchars((string) ($backupSettings['notify_email'] ?? '')); ?>">
                        </div>
                    </div>
                    <div class="form-group">
                        <label><input type="checkbox" name="backup_notify_success" value="1" <?php echo !empty($backupSettings['notify_success']) ? 'checked' : ''; ?>> Bei Erfolg benachrichtigen</label>
                    </div>
                    <div class="form-group">
                        <label><input type="checkbox" name="backup_notify_error" value="1" <?php echo !empty($backupSettings['notify_error']) ? 'checked' : ''; ?>> Bei Fehler benachrichtigen</label>
                    </div>
                    <div class="form-group">
                        <label><input type="checkbox" name="backup_encrypt_enabled" value="1" <?php echo !empty($backupSettings['encrypt_enabled']) ? 'checked' : ''; ?>> Offline-ZIP verschlüsseln (AES, Passwort nur in den Einstellungen)</label>
                    </div>
                    <div class="form-group">
                        <label for="backup_encrypt_pass">ZIP-Passwort</label>
                        <input type="password" id="backup_encrypt_pass" name="backup_encrypt_pass" placeholder="<?php echo !empty($backupSettings['has_encrypt_password']) ? '•••••••• (gespeichert)' : 'Nur setzen, leer lassen behält das vorhandene'; ?>" autocomplete="new-password">
                    </div>

                    <div class="form-actions">
                        <button type="submit" name="save_backup_settings" value="1" class="btn btn-primary">💾 Einstellungen speichern</button>
                        <button type="submit" name="test_backup_connection" value="1" class="btn btn-secondary">🔌 Verbindung testen</button>
                        <button type="submit" name="run_backup_now" value="1" class="btn btn-success">▶ Backup jetzt starten</button>
                        <button type="submit" name="download_backup_now" value="1" class="btn btn-secondary">⬇ Backup herunterladen</button>
                    </div>
                </form>
            </div>

            <div class="settings-section">
                <h3>Wiederherstellung</h3>
                <p class="hint"><strong>Achtung:</strong> Ein Restore überschreibt die aktuelle Datenbank und ersetzt Dateien aus dem Backup. Vorher ein aktuelles Backup erstellen!</p>

                <form method="POST" action="?tab=backup" enctype="multipart/form-data" style="margin-bottom:20px;">
                    <div class="form-group">
                        <label>Backup-ZIP hochladen</label>
                        <input type="file" name="system_backup_file" accept=".zip,application/zip" required>
                    </div>
                    <button type="submit" name="restore_system_backup" value="1" class="btn btn-warning" onclick="return confirm('Das gesamte System wird aus dieser ZIP wiederhergestellt. Fortfahren?');">⬆ System aus ZIP wiederherstellen</button>
                    <button type="submit" name="verify_uploaded_backup" value="verify" class="btn btn-secondary">ZIP prüfen (ohne Restore)</button>
                    <button type="submit" name="verify_uploaded_backup" value="test" class="btn btn-secondary">Wiederherstellungstest (ohne Produktiv-Überschreiben)</button>
                </form>

                <?php if (!empty($localBackups)): ?>
                    <form method="POST" action="?tab=backup">
                        <div class="form-group">
                            <label>Lokales Backup wiederherstellen</label>
                            <select name="local_backup_file">
                                <?php foreach ($localBackups as $lb): ?>
                                    <option value="<?php echo htmlspecialchars($lb['name']); ?>">
                                        <?php echo htmlspecialchars($lb['name'] . ' — ' . $lb['date'] . ' — ' . number_format($lb['size'] / 1048576, 2, ',', '.') . ' MB'); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <button type="submit" name="restore_local_backup" value="1" class="btn btn-warning" onclick="return confirm('System aus lokalem Backup wiederherstellen?');">⬆ Lokales Backup einspielen</button>
                        <button type="submit" name="verify_local_backup" value="1" class="btn btn-secondary">Integrität prüfen</button>
                        <button type="submit" name="test_restore_local_backup" value="1" class="btn btn-secondary">Wiederherstellungstest</button>
                    </form>
                    <h4 style="margin-top:20px;">Offline-Generationen herunterladen</h4>
                    <p class="hint">Jede lokale Generation kann als ZIP zur Offline-Aufbewahrung heruntergeladen werden. Die Anzahl richtet sich nach der Einstellung „Aufbewahrung“.</p>
                    <ul>
                        <?php foreach ($localBackups as $lb): ?>
                            <li>
                                <a href="?tab=backup&amp;download_local_backup=<?php echo rawurlencode($lb['name']); ?>">
                                    <?php echo htmlspecialchars($lb['name'] . ' — ' . $lb['date'] . ' — ' . number_format($lb['size'] / 1048576, 2, ',', '.') . ' MB'); ?>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>

            <div class="settings-section">
                <h3>Cronjob (empfohlen)</h3>
                <p class="hint">Für zuverlässige Backups zur eingestellten Uhrzeit zusätzlich einen Server-Cronjob einrichten:</p>
                <pre style="background:#f4f4f4;padding:12px;border-radius:6px;overflow:auto;">30 2 * * * /usr/bin/php <?php echo htmlspecialchars(str_replace('\\', '/', dirname(__DIR__, 2) . '/cron/backup.php')); ?></pre>
                <p class="hint">Die Uhrzeit im Cronjob sollte mit der Einstellung oben übereinstimmen.</p>
            </div>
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
                <p class="hint">Importiert Artikeldaten in den Artikelstamm (A-, B-, Z-Sätze). Standard: zuerst <strong>Vorschau</strong>, dann Bestätigung. Trennzeichen meist <code>;</code>. Artikel werden dem gewählten <strong>Lieferanten</strong> zugeordnet.</p>
                <p class="hint"><strong>DATANORM 4 (.001)</strong> und <strong>5 (.501)</strong> werden automatisch erkannt (V-Kopf <code>V;050</code> / Dateiendung). DN3 wird nicht unterstützt. Einheiten wie <code>PCE</code> → <code>Stk</code>. Bitte „Bestehende aktualisieren“ aktivieren, wenn Sie eine zuvor falsch importierte Datei erneut einspielen.</p>
                <p class="hint">Hinweis: Große Dateien scheitern oft am PHP-Uploadlimit — dann per FTP hochladen und über „Server-Dateipfad“ importieren.</p>

                <?php
                $dnPhase = $datanormJobStatus['phase'] ?? '';
                $dnToken = $datanormJobStatus['token'] ?? ($_GET['run_datanorm'] ?? $_GET['confirm_datanorm'] ?? '');
                $dnRunning = $datanormJobStatus && (
                    (empty($datanormJobStatus['finished']) && in_array($dnPhase, ['parse', 'apply', 'applying'], true))
                    || $dnPhase === 'applying'
                );
                ?>
                <?php if ($dnRunning): ?>
                    <div class="alert alert-info">
                        DATANORM-<?php echo $dnPhase === 'applying' ? 'Übernahme' : 'Einlesen'; ?> läuft:
                        <?php echo number_format($datanormJobStatus['progress'] ?? 0, 2, ',', '.'); ?>%
                        (Phase: <?php echo htmlspecialchars($dnPhase); ?>)<br>
                        Neu: <?php echo intval($datanormJobStatus['stats']['created'] ?? 0); ?> |
                        Aktualisiert: <?php echo intval($datanormJobStatus['stats']['updated'] ?? 0); ?> |
                        Ersetzungen: <?php echo intval($datanormJobStatus['stats']['replacements'] ?? 0); ?> |
                        Zuschläge: <?php echo intval($datanormJobStatus['stats']['extras'] ?? 0); ?>
                        <?php if ($dnToken && in_array($dnPhase, ['parse', 'apply'], true)): ?>
                            <form method="POST" action="?tab=data" style="margin-top:10px;">
                                <input type="hidden" name="datanorm_token" value="<?php echo htmlspecialchars($dnToken); ?>">
                                <button type="submit" name="cancel_datanorm" value="1" class="btn btn-warning" onclick="return confirm('Import wirklich abbrechen?');">⏹ Import abbrechen</button>
                            </form>
                        <?php endif; ?>
                    </div>
                <?php elseif ($datanormJobStatus && $dnPhase === 'awaiting_confirm' && $dnToken): ?>
                    <div class="alert alert-warning">
                        Vorschau bereit — noch nichts in den Artikelstamm geschrieben.<br>
                        Geplant neu: <?php echo intval($datanormJobStatus['stats']['created'] ?? 0); ?> |
                        aktualisieren: <?php echo intval($datanormJobStatus['stats']['updated'] ?? 0); ?> |
                        übersprungen: <?php echo intval($datanormJobStatus['stats']['skipped'] ?? 0); ?> |
                        Ersetzungen: <?php echo intval($datanormJobStatus['stats']['replacements'] ?? 0); ?> |
                        Zuschläge: <?php echo intval($datanormJobStatus['stats']['extras'] ?? 0); ?>
                        <div style="margin-top:10px;display:flex;gap:8px;flex-wrap:wrap;">
                            <a class="btn btn-secondary" href="?tab=data&amp;datanorm_report=<?php echo urlencode($dnToken); ?>">📄 Importbericht anzeigen</a>
                            <a class="btn btn-secondary" href="?tab=data&amp;datanorm_report_download=<?php echo urlencode($dnToken); ?>">⬇ CSV</a>
                            <form method="POST" action="?tab=data" style="display:inline;">
                                <input type="hidden" name="datanorm_token" value="<?php echo htmlspecialchars($dnToken); ?>">
                                <button type="submit" name="confirm_datanorm" value="1" class="btn btn-success" onclick="return confirm('Vorschau jetzt in den Artikelstamm übernehmen?');">✓ Import übernehmen</button>
                            </form>
                            <form method="POST" action="?tab=data" style="display:inline;">
                                <input type="hidden" name="datanorm_token" value="<?php echo htmlspecialchars($dnToken); ?>">
                                <button type="submit" name="discard_datanorm" value="1" class="btn btn-warning" onclick="return confirm('Vorschau verwerfen?');">✕ Vorschau verwerfen</button>
                            </form>
                        </div>
                    </div>
                <?php elseif ($datanormJobStatus && $dnPhase === 'completed' && $dnToken): ?>
                    <div class="alert alert-success">
                        Import abgeschlossen.
                        <a href="?tab=data&amp;datanorm_report=<?php echo urlencode($dnToken); ?>">Importbericht</a>
                        · <a href="?tab=data&amp;datanorm_report_download=<?php echo urlencode($dnToken); ?>">CSV</a>
                        · <a href="?tab=data&amp;datanorm_report_pdf=<?php echo urlencode($dnToken); ?>"><strong>PDF (alle Datensätze)</strong></a>
                        <form method="POST" action="?tab=data" style="margin-top:10px;">
                            <input type="hidden" name="datanorm_token" value="<?php echo htmlspecialchars($dnToken); ?>">
                            <button type="submit" name="undo_datanorm" value="1" class="btn btn-warning" onclick="return confirm('Diesen Import wirklich rückgängig machen? Neu angelegte Artikel werden gelöscht (falls unverändert), Aktualisierungen zurückgesetzt.');">↩ Diesen Import rückgängig machen</button>
                        </form>
                    </div>
                <?php endif; ?>

                <?php if (!empty($datanormReportHtml)): ?>
                    <div class="settings-section" style="border:1px solid #ddd;padding:12px;margin:12px 0;max-height:480px;overflow:auto;background:#fafafa;">
                        <div style="margin-bottom:8px;display:flex;gap:8px;flex-wrap:wrap;">
                            <a class="btn btn-secondary" href="?tab=data&amp;datanorm_report_download=<?php echo urlencode($_GET['datanorm_report'] ?? ''); ?>">⬇ Bericht als CSV</a>
                            <?php
                            $rptToken = (string)($_GET['datanorm_report'] ?? '');
                            $rptPdf = $rptToken !== '' ? Settings::getDatanormImportReportPdfPath($rptToken) : null;
                            if ($rptPdf):
                            ?>
                                <a class="btn btn-primary" href="?tab=data&amp;datanorm_report_pdf=<?php echo urlencode($rptToken); ?>">⬇ PDF (alle Datensätze)</a>
                            <?php endif; ?>
                        </div>
                        <?php echo $datanormReportHtml; ?>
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
                            <input type="file" name="datanorm_file" accept=".txt,.001,.002,.003,.501,.502,.503,.dat,.datanorm,text/plain" required>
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
                        <div class="form-group" style="display:flex;align-items:end;">
                            <label><input type="checkbox" name="datanorm_auto_apply" value="1"> Sofort übernehmen ohne Bestätigung</label>
                        </div>
                    </div>
                    <div class="form-row">
                        <button type="submit" name="import_datanorm" value="1" class="btn btn-primary" <?php echo empty($datanormSuppliers) ? 'disabled title="Zuerst Lieferant anlegen"' : ''; ?>>📥 DATANORM einlesen (Vorschau)</button>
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
                        <div class="form-group" style="display:flex;align-items:end;">
                            <label><input type="checkbox" name="datanorm_path_auto_apply" value="1"> Sofort übernehmen ohne Bestätigung</label>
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
                        <button type="submit" name="import_datanorm_from_path" value="1" class="btn btn-secondary" <?php echo empty($datanormSuppliers) ? 'disabled title="Zuerst Lieferant anlegen"' : ''; ?>>📂 DATANORM von Serverpfad einlesen</button>
                    </div>
                </form>

                <?php if (!empty($datanormBatches)): ?>
                    <h4 style="margin-top:28px;">Letzte DATANORM-Importe</h4>
                    <div style="overflow-x:auto;">
                        <table class="data-table" style="width:100%;border-collapse:collapse;">
                            <thead>
                                <tr>
                                    <th style="text-align:left;padding:6px;border-bottom:1px solid #ddd;">Status</th>
                                    <th style="text-align:left;padding:6px;border-bottom:1px solid #ddd;">Datei</th>
                                    <th style="text-align:left;padding:6px;border-bottom:1px solid #ddd;">DN</th>
                                    <th style="text-align:left;padding:6px;border-bottom:1px solid #ddd;">Lieferant</th>
                                    <th style="text-align:left;padding:6px;border-bottom:1px solid #ddd;">Zeit</th>
                                    <th style="text-align:left;padding:6px;border-bottom:1px solid #ddd;">Aktionen</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($datanormBatches as $batch): ?>
                                    <?php
                                    $bt = $batch['token'] ?? '';
                                    $bst = $batch['status'] ?? '';
                                    ?>
                                    <tr>
                                        <td style="padding:6px;border-bottom:1px solid #eee;"><?php echo htmlspecialchars($bst); ?></td>
                                        <td style="padding:6px;border-bottom:1px solid #eee;"><?php echo htmlspecialchars($batch['filename'] ?? ''); ?></td>
                                        <td style="padding:6px;border-bottom:1px solid #eee;"><?php echo (int)($batch['version'] ?? 0); ?></td>
                                        <td style="padding:6px;border-bottom:1px solid #eee;"><?php echo htmlspecialchars($batch['supplier_name'] ?? ''); ?></td>
                                        <td style="padding:6px;border-bottom:1px solid #eee;"><?php echo htmlspecialchars($batch['created_at'] ?? ''); ?></td>
                                        <td style="padding:6px;border-bottom:1px solid #eee;white-space:nowrap;">
                                            <a href="?tab=data&amp;datanorm_report=<?php echo urlencode($bt); ?>">Bericht</a>
                                            · <a href="?tab=data&amp;datanorm_report_download=<?php echo urlencode($bt); ?>">CSV</a>
                                            <?php if ($bst === 'completed'): ?>
                                                · <a href="?tab=data&amp;datanorm_report_pdf=<?php echo urlencode($bt); ?>">PDF</a>
                                            <?php endif; ?>
                                            <?php if ($bst === 'awaiting_confirm'): ?>
                                                · <a href="?tab=data&amp;run_datanorm=<?php echo urlencode($bt); ?>">Zur Vorschau</a>
                                            <?php elseif ($bst === 'parsing'): ?>
                                                · <a href="?tab=data&amp;run_datanorm=<?php echo urlencode($bt); ?>">Fortsetzen</a>
                                            <?php elseif ($bst === 'completed'): ?>
                                                <form method="POST" action="?tab=data" style="display:inline;">
                                                    <input type="hidden" name="datanorm_token" value="<?php echo htmlspecialchars($bt); ?>">
                                                    <button type="submit" name="undo_datanorm" value="1" class="btn btn-sm btn-warning" onclick="return confirm('Import rückgängig machen?');" style="margin-left:4px;">Undo</button>
                                                </form>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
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

        <?php include __DIR__ . '/import_settings_tab.php'; ?>
        <?php include __DIR__ . '/security_settings_tab.php'; ?>
        <?php include __DIR__ . '/privacy_settings_tab.php'; ?>
    </main>
    <?php
    $dnPollPhase = $datanormJobStatus['phase'] ?? '';
    $dnPollRunning = $datanormJobStatus && (
        (!empty($_GET['run_datanorm']) && empty($datanormJobStatus['finished']) && in_array($dnPollPhase, ['parse', 'apply'], true))
        || (!empty($_GET['confirm_datanorm']) && $dnPollPhase === 'applying')
    );
    if ($dnPollRunning):
        $pollUrl = !empty($_GET['confirm_datanorm'])
            ? ('?tab=data&confirm_datanorm=' . urlencode($_GET['confirm_datanorm']))
            : ('?tab=data&run_datanorm=' . urlencode($_GET['run_datanorm']));
    ?>
        <script>
            setTimeout(function() {
                window.location.href = <?php echo json_encode($pollUrl); ?>;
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

        (function () {
            var el = document.getElementById('backup-kas-cron-hint');
            if (!el || el.getAttribute('data-flash') !== '1') {
                return;
            }
            el.style.display = 'block';
            window.setTimeout(function () {
                el.style.transition = 'opacity 0.4s ease';
                el.style.opacity = '0';
                window.setTimeout(function () {
                    el.style.display = 'none';
                    el.style.opacity = '1';
                    el.style.transition = '';
                }, 400);
            }, 10000);
        })();
    </script>
    
    <?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
