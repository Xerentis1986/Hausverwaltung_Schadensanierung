<?php
/**
 * Demodaten für einen Installateur- / SHK-Betrieb (Heizung, Sanitär, Lüftung).
 * Befüllt Kern- und Zusatzmodule, soweit die Tabellen existieren.
 */
declare(strict_types=1);

require_once __DIR__ . '/demo_data_pool.php';

if (!defined('DEMO_INSTALLER_ENGINE')) {
    define('DEMO_INSTALLER_ENGINE', 5);
}

/**
 * @return array{stats: array<string,int>, log: list<string>}
 */
function demoSeedInstaller(PDO $pdo, bool $clearExisting = true, ?callable $progress = null): array
{
    $pdo->exec('SET NAMES utf8mb4');
    $stats = [];
    $log = [];
    $say = static function (string $msg) use (&$log, $progress): void {
        $log[] = $msg;
        if ($progress) {
            $progress($msg);
        }
    };

    if ($clearExisting) {
        demoInstallerClear($pdo);
        $say('Bestehende Demodaten gelöscht.');
    }

    demoInstallerSettings($pdo);
    demoInstallerEnsureDemoUser($pdo);
    $say('Branche und Firmendaten: Haustechnik Wagner GmbH (Installateur / SHK).');

    $employeeIds = demoInstallerEmployees($pdo);
    $stats['Mitarbeiter'] = count($employeeIds);
    $say(count($employeeIds) . ' Mitarbeiter angelegt.');

    $categoryIds = demoInstallerCategories($pdo);
    $stats['Kategorien'] = count($categoryIds);
    $say(count($categoryIds) . ' Artikel-Kategorien.');

    $supplierIds = demoInstallerSuppliers($pdo);
    $stats['Lieferanten'] = count($supplierIds);
    $say(count($supplierIds) . ' Lieferanten.');

    $articles = demoInstallerArticles($pdo, $categoryIds, $supplierIds);
    $articleIds = array_column($articles, 'id');
    $stats['Artikel'] = count($articleIds);
    $say(count($articleIds) . ' SHK-Artikel und Leistungen.');

    $customers = demoInstallerCustomers($pdo, $employeeIds);
    $customerIds = array_column($customers, 'id');
    $stats['Kunden'] = count($customerIds);
    $say(count($customerIds) . ' Kunden inkl. Kontakte.');

    $pipelineId = demoInstallerPipeline($pdo);
    $taskIds = demoInstallerLeads($pdo, $customerIds, $employeeIds, $pipelineId);
    $stats['Leads'] = count($taskIds);
    $say(count($taskIds) . ' CRM-Leads / Pipeline.');

    $projectIds = demoInstallerProjects($pdo, $customers, $employeeIds);
    $stats['Projekte'] = count($projectIds);
    $say(count($projectIds) . ' Baustellen / Projekte.');

    $pack = demoInstallerProjectDocuments($pdo, $customers, $employeeIds, $articles, $projectIds);
    $offerIds = $pack['offers'];
    $orderIds = $pack['orders'];
    $invoiceIds = $pack['invoices'];
    $stats['Angebote'] = count($offerIds);
    $stats['Aufträge'] = count($orderIds);
    $stats['Rechnungen'] = count($invoiceIds);
    $stats['Lieferscheine'] = $pack['delivery_notes'];
    $say(count($offerIds) . ' Angebote, ' . count($orderIds) . ' Aufträge, Teil- und Schlussrechnungen je Projekt.');
    $say($pack['delivery_notes'] . ' Lieferscheine / Ausfolgescheine, ' . $pack['credit_notes'] . ' Gutschriften, ' . $pack['reminders'] . ' Mahnungen.');

    $extraOffers = demoInstallerOffersExtra($pdo, $customers, $employeeIds, $articles);
    $offerIds = array_merge($offerIds, $extraOffers);
    $stats['Angebote'] = count($offerIds);

    $stats['Einsätze'] = demoInstallerDeployments($pdo, $customers, $employeeIds, $projectIds, $orderIds, $articles);
    $say($stats['Einsätze'] . ' Einsätze inkl. Montageaufträge.');

    $stats['Anlagen'] = demoInstallerMaintenance($pdo, $customers, $employeeIds, $projectIds, $articles);
    $say($stats['Anlagen'] . ' Anlagen und Wartungsverträge.');

    $stats['Bestellungen'] = demoInstallerPurchasing($pdo, $supplierIds, $projectIds, $employeeIds, $articles);
    $say($stats['Bestellungen'] . ' Einkaufsbestellungen und Disposition.');

    $finance = demoInstallerFinance($pdo, $projectIds, $employeeIds);
    $stats['Kassabuch'] = $finance['cashbook'];
    $stats['Ausgaben'] = $finance['expenses'];
    $say($finance['cashbook'] . ' Kassabuch-Buchungen, ' . $finance['expenses'] . ' Ausgaben / ER.');

    $stats['Mehrlager'] = demoInstallerWarehouses($pdo, $articles, $employeeIds);
    $stats['Stücklisten'] = demoInstallerBoms($pdo, $articles, $employeeIds);
    $stats['Kundenpreise'] = demoInstallerPriceLists($pdo, $customerIds, $articles, $employeeIds);
    $stats['Chargen'] = demoInstallerBatches($pdo, $articles, $employeeIds);
    $stats['Inventur'] = demoInstallerInventory($pdo, $articles, $employeeIds);
    $stats['Kasse'] = demoInstallerPos($pdo, $customerIds, $employeeIds, $articles);
    $stats['E-Mails'] = demoInstallerMail($pdo, $customers, $employeeIds, $invoiceIds);
    $stats['DATEV'] = demoInstallerDatev($pdo, $employeeIds, $invoiceIds);
    $stats['Außendienst'] = demoInstallerFieldPro($pdo, $customers, $employeeIds, $projectIds, $articles);
    $stats['Website'] = demoInstallerWebsite($pdo, $customers, $employeeIds);
    $stats['Etiketten'] = demoInstallerLabels($pdo, $employeeIds, $articleIds);
    demoInstallerEnsureDryingTables($pdo);
    $stats['Trockenlegung'] = demoInstallerDrying($pdo, $customers, $employeeIds, $projectIds, $articles);
    $stats['Preispflege'] = demoInstallerPriceCare($pdo, $articles, $employeeIds, $categoryIds);
    $stats['Follow-ups'] = demoInstallerFollowups($pdo, $customers, $employeeIds, $offerIds);
    $stats['Reservierungen'] = demoInstallerReservations($pdo, $orderIds, $projectIds, $articles);
    $stats['Einheiten'] = demoInstallerUnits($pdo);
    $say('Zusatzmodule befüllt (Lager, Stücklisten, Preise, Chargen, Inventur, Kasse, Mail, DATEV, Field, Website, Trockenlegung, Preispflege).');

    return ['stats' => $stats, 'log' => $log];
}

function demoInstallerClear(PDO $pdo): void
{
    $extra = [
        'field_pro_time_entries', 'field_pro_materials', 'field_pro_photos', 'field_pro_signatures',
        'field_pro_checklist_items', 'field_pro_jobs',
        'svc_contract_items', 'svc_contract_events', 'svc_contracts',
        'batch_movements', 'batch_records', 'batch_article_settings',
        'disp_suggestions', 'disp_runs', 'disp_rules',
        'cpl_items', 'cpl_lists',
        'wh_transfer_lines', 'wh_transfers', 'wh_stock', 'wh_locations',
        'bom_components', 'bom_headers',
        'datev_export_items', 'datev_exports',
        'inventory_audit', 'inventory_lines', 'inventory_sessions',
        'pos_receipt_items', 'pos_receipts', 'pos_cash_sessions', 'pos_sync_log', 'pos_vouchers',
        'erp_mail_attachments', 'erp_mail_messages',
        'article_label_print_jobs',
        'montage_order_items', 'montage_orders', 'project_deployments',
        'website_form_submissions', 'website_menu_items', 'website_pages', 'website_forms', 'website_snippets',
        'price_promotion_audit', 'price_promotion_lines', 'price_promotions',
        'price_adjustment_audit', 'price_adjustment_lines', 'price_adjustment_runs',
        'customer_article_prices',
        'drying_measurements', 'drying_measurement_points', 'drying_meter_readings',
        'drying_case_devices', 'drying_cases', 'drying_devices',
        'crm_followup_queue', 'crm_followup_rules',
        'maintenance_service_logs', 'reminder_logs',
        'stock_reservations', 'customer_portal_tokens',
    ];
    $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
    foreach ($extra as $table) {
        if (demoTableExists($pdo, $table)) {
            try {
                $pdo->exec('DELETE FROM `' . $table . '`');
            } catch (Throwable $e) {
                // weiter
            }
        }
    }
    $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
    demoClearTables($pdo);
}

/** @var string|null */
function demoInstallerLastError(?string $set = null): ?string
{
    static $last = null;
    if ($set !== null) {
        $last = $set;
    }
    return $last;
}

function demoInstallerTry(PDO $pdo, string $sql, array $params = []): ?int
{
    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $id = (int) $pdo->lastInsertId();
        return $id > 0 ? $id : 0;
    } catch (Throwable $e) {
        demoInstallerLastError($e->getMessage());
        return null;
    }
}

function demoInstallerRound(float $n): float
{
    return round($n, 2);
}

/** @param array<string,mixed> $data */
function demoInstallerInsertRow(PDO $pdo, string $table, array $data): ?int
{
    $use = [];
    foreach ($data as $col => $val) {
        if (demoColumnExists($pdo, $table, $col)) {
            $use[$col] = $val;
        }
    }
    if ($use === []) {
        return null;
    }
    $cols = array_keys($use);
    $sql = 'INSERT INTO `' . $table . '` (`' . implode('`,`', $cols) . '`) VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')';
    return demoInstallerTry($pdo, $sql, array_values($use));
}

/**
 * @param list<array{id:int,number?:string,name:string,selling_price:float,unit:string,is_service:int,purchase_price?:float}> $articles
 * @return array{id:int,number?:string,name:string,selling_price:float,unit:string,is_service:int,purchase_price?:float}|null
 */
function demoInstallerArticleByNumber(array $articles, string $number): ?array
{
    foreach ($articles as $art) {
        if (($art['number'] ?? '') === $number) {
            return $art;
        }
    }
    return null;
}

/**
 * @param list<array{0:string,1:float}> $spec
 * @param list<array{id:int,number?:string,name:string,selling_price:float,unit:string,is_service:int,purchase_price?:float}> $articles
 * @return list<array{id:?int,name:string,qty:float,unit:string,selling_price:float,purchase_price:float,line:float,is_service:int}>
 */
function demoInstallerBuildLines(array $articles, array $spec): array
{
    $lines = [];
    foreach ($spec as $row) {
        $art = demoInstallerArticleByNumber($articles, $row[0]);
        if (!$art) {
            continue;
        }
        $qty = (float) $row[1];
        $price = (float) $art['selling_price'];
        $lines[] = [
            'id' => $art['id'],
            'name' => $art['name'],
            'qty' => $qty,
            'unit' => $art['unit'],
            'selling_price' => $price,
            'purchase_price' => (float) ($art['purchase_price'] ?? 0),
            'line' => demoInstallerRound($qty * $price),
            'is_service' => (int) $art['is_service'],
        ];
    }
    return $lines;
}

/** @param list<array{line:float}> $lines */
function demoInstallerNetTaxGross(array $lines): array
{
    $net = 0.0;
    foreach ($lines as $line) {
        $net += (float) $line['line'];
    }
    $net = demoInstallerRound($net);
    $tax = demoInstallerRound($net * 0.2);
    return ['net' => $net, 'tax' => $tax, 'gross' => demoInstallerRound($net + $tax)];
}

function demoInstallerInsertDocItems(PDO $pdo, string $table, string $fkCol, int $fkId, array $lines): void
{
    foreach ($lines as $i => $line) {
        demoInstallerInsertRow($pdo, $table, [
            $fkCol => $fkId,
            'article_id' => $line['id'] ?? null,
            'position' => $i + 1,
            'item_type' => 'normal',
            'description' => $line['name'],
            'quantity' => $line['qty'],
            'unit' => $line['unit'],
            'unit_price' => $line['selling_price'],
            'discount_percent' => 0,
            'discount_amount' => 0,
            'total_price' => $line['line'],
        ]);
    }
}

/** @return list<array{label:string,host:string,name:string,user:string,pass:string}> */
function demoInstallerConnectionTargets(): array
{
    $liveName = (defined('DB_NAME_LIVE') && DB_NAME_LIVE) ? DB_NAME_LIVE : DB_NAME;
    $targets = [[
        'label' => 'Live',
        'host' => DB_HOST,
        'name' => $liveName,
        'user' => DB_USER,
        'pass' => DB_PASS,
    ]];
    $demoName = (defined('DB_NAME_DEMO') && DB_NAME_DEMO) ? DB_NAME_DEMO : '';
    if ($demoName !== '' && $demoName !== $liveName) {
        $targets[] = [
            'label' => 'Demo (Login demo/demo)',
            'host' => (defined('DB_HOST_DEMO') && DB_HOST_DEMO) ? DB_HOST_DEMO : DB_HOST,
            'name' => $demoName,
            'user' => (defined('DB_USER_DEMO') && DB_USER_DEMO) ? DB_USER_DEMO : DB_USER,
            'pass' => (defined('DB_PASS_DEMO') && DB_PASS_DEMO) ? DB_PASS_DEMO : DB_PASS,
        ];
    }
    return $targets;
}

function demoInstallerConnectTarget(array $target): PDO
{
    $dsn = 'mysql:host=' . $target['host'] . ';dbname=' . $target['name'] . ';charset=utf8mb4';
    return new PDO($dsn, $target['user'], $target['pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
}

function demoInstallerEnsureDryingTables(PDO $pdo): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS drying_devices (
        id INT AUTO_INCREMENT PRIMARY KEY,
        inventory_number VARCHAR(40) NOT NULL,
        name VARCHAR(200) NOT NULL,
        category VARCHAR(40) NOT NULL DEFAULT 'condensation',
        brand VARCHAR(100) NULL,
        type_model VARCHAR(120) NULL,
        serial_number VARCHAR(100) NULL,
        year_of_manufacture SMALLINT NULL,
        power_kw DECIMAL(8,3) NULL,
        consumption_kwh_per_hour DECIMAL(8,3) NULL,
        dehumidification_l_per_day DECIMAL(8,2) NULL,
        air_flow_m3h DECIMAL(8,1) NULL,
        voltage VARCHAR(20) NULL,
        current_a DECIMAL(6,2) NULL,
        noise_db DECIMAL(5,1) NULL,
        weight_kg DECIMAL(6,2) NULL,
        has_condensate_pump TINYINT(1) NOT NULL DEFAULT 0,
        has_hygrostat TINYINT(1) NOT NULL DEFAULT 0,
        has_energy_meter TINYINT(1) NOT NULL DEFAULT 0,
        hour_meter_current DECIMAL(12,2) NOT NULL DEFAULT 0,
        energy_meter_current DECIMAL(12,2) NOT NULL DEFAULT 0,
        purchase_date DATE NULL,
        purchase_price DECIMAL(12,2) NULL,
        supplier_id INT NULL,
        article_id INT NULL,
        daily_rate DECIMAL(10,2) NULL,
        warehouse_location VARCHAR(120) NULL,
        status VARCHAR(20) NOT NULL DEFAULT 'available',
        next_maintenance_date DATE NULL,
        notes TEXT NULL,
        created_by INT NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_drying_inv (inventory_number)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $pdo->exec("CREATE TABLE IF NOT EXISTS drying_cases (
        id INT AUTO_INCREMENT PRIMARY KEY,
        case_number VARCHAR(40) NOT NULL,
        customer_id INT NOT NULL,
        project_id INT NULL,
        offer_id INT NULL,
        order_id INT NULL,
        invoice_id INT NULL,
        status VARCHAR(20) NOT NULL DEFAULT 'planned',
        title VARCHAR(200) NOT NULL,
        object_street VARCHAR(200) NULL,
        object_zip VARCHAR(20) NULL,
        object_city VARCHAR(100) NULL,
        room_description TEXT NULL,
        area_m2 DECIMAL(8,2) NULL,
        damage_date DATE NULL,
        damage_cause VARCHAR(80) NULL,
        damage_type VARCHAR(120) NULL,
        insurance_company VARCHAR(200) NULL,
        insurance_policy_number VARCHAR(80) NULL,
        insurance_claim_number VARCHAR(80) NULL,
        insurance_contact VARCHAR(200) NULL,
        electricity_rate_per_kwh DECIMAL(8,4) NULL,
        planned_start DATE NULL,
        planned_end DATE NULL,
        actual_start DATE NULL,
        actual_end DATE NULL,
        drying_result VARCHAR(30) NOT NULL DEFAULT 'pending',
        result_notes TEXT NULL,
        technician_id INT NULL,
        notes TEXT NULL,
        created_by INT NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_drying_case_nr (case_number)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $pdo->exec("CREATE TABLE IF NOT EXISTS drying_case_devices (
        id INT AUTO_INCREMENT PRIMARY KEY,
        case_id INT NOT NULL,
        device_id INT NOT NULL,
        assignment_status VARCHAR(20) NOT NULL DEFAULT 'planned',
        planned_from DATE NULL,
        planned_to DATE NULL,
        deployed_at DATETIME NULL,
        returned_at DATETIME NULL,
        hour_meter_start DECIMAL(12,2) NULL,
        hour_meter_end DECIMAL(12,2) NULL,
        energy_meter_start DECIMAL(12,2) NULL,
        energy_meter_end DECIMAL(12,2) NULL,
        room_location VARCHAR(200) NULL,
        notes TEXT NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $pdo->exec("CREATE TABLE IF NOT EXISTS drying_meter_readings (
        id INT AUTO_INCREMENT PRIMARY KEY,
        device_id INT NOT NULL,
        case_id INT NULL,
        case_device_id INT NULL,
        reading_at DATETIME NOT NULL,
        hour_meter DECIMAL(12,2) NULL,
        energy_meter_kwh DECIMAL(12,2) NULL,
        recorded_by INT NULL,
        notes VARCHAR(255) NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $pdo->exec("CREATE TABLE IF NOT EXISTS drying_measurement_points (
        id INT AUTO_INCREMENT PRIMARY KEY,
        case_id INT NOT NULL,
        name VARCHAR(150) NOT NULL,
        material VARCHAR(80) NULL,
        is_reference TINYINT(1) NOT NULL DEFAULT 0,
        location_note VARCHAR(255) NULL,
        sort_order INT NOT NULL DEFAULT 0,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $pdo->exec("CREATE TABLE IF NOT EXISTS drying_measurements (
        id INT AUTO_INCREMENT PRIMARY KEY,
        case_id INT NOT NULL,
        measurement_point_id INT NULL,
        measured_at DATETIME NOT NULL,
        material_moisture DECIMAL(8,2) NULL,
        moisture_unit VARCHAR(20) NOT NULL DEFAULT 'digits',
        air_humidity_rh DECIMAL(5,2) NULL,
        air_temp_c DECIMAL(5,2) NULL,
        technician_id INT NULL,
        notes VARCHAR(255) NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

function demoInstallerEnsureDemoUser(PDO $pdo): void
{
    if (!demoTableExists($pdo, 'users')) {
        return;
    }
    $hash = password_hash('demo', PASSWORD_DEFAULT);
    $id = (int) $pdo->query("SELECT id FROM users WHERE username = 'demo' LIMIT 1")->fetchColumn();
    if ($id > 0) {
        $pdo->prepare('UPDATE users SET password_hash = ?, email = ?, first_name = ?, last_name = ?, role = ?, is_active = 1 WHERE id = ?')
            ->execute([$hash, 'demo@crm.local', 'Demo', 'Benutzer', 'admin', $id]);
        return;
    }
    $pdo->prepare(
        'INSERT INTO users (username, email, password_hash, first_name, last_name, role, is_active)
         VALUES ("demo", "demo@crm.local", ?, "Demo", "Benutzer", "admin", 1)'
    )->execute([$hash]);
}

function demoInstallerUpsertSetting(PDO $pdo, string $key, string $value): void
{
    if (!demoTableExists($pdo, 'company_settings')) {
        return;
    }
    $stmt = $pdo->prepare('SELECT id FROM company_settings WHERE setting_key = ?');
    $stmt->execute([$key]);
    if ($stmt->fetchColumn()) {
        $pdo->prepare('UPDATE company_settings SET setting_value = ? WHERE setting_key = ?')->execute([$value, $key]);
        return;
    }
    $pdo->prepare('INSERT INTO company_settings (setting_key, setting_value) VALUES (?, ?)')->execute([$key, $value]);
}

function demoInstallerSettings(PDO $pdo): void
{
    $map = [
        'industry_key' => 'installer',
        'industry_label' => 'Installateur / SHK',
        'maintenance_profile' => 'installer',
        'company_name' => 'Haustechnik Wagner GmbH',
        'company_street' => 'Industriepark 14',
        'company_zip' => '3100',
        'company_city' => 'St. Pölten',
        'company_phone' => '+43 2742 555 120',
        'company_email' => 'office@haustechnik-wagner.at',
        'company_website' => 'https://www.haustechnik-wagner.at',
        'company_uid' => 'ATU66778123',
        'company_country' => 'Österreich',
        'default_tax_rate' => '20',
        'default_payment_terms' => '14',
        'default_offer_validity_days' => '21',
        'invoice_prefix' => 'RE',
        'offer_prefix' => 'AN',
        'order_prefix' => 'AU',
        'website_site_name' => 'Haustechnik Wagner',
        'website_tagline' => 'Heizung, Sanitär und Lüftung – Meisterbetrieb in St. Pölten.',
        'website_contact_street' => 'Industriepark 14, 3100 St. Pölten',
        'website_contact_phone' => '+43 2742 555 120',
        'website_contact_email' => 'office@haustechnik-wagner.at',
        'website_contact_hours' => 'Mo–Do 07:00–16:30, Fr 07:00–12:00, Notdienst 24/7',
    ];
    foreach ($map as $k => $v) {
        demoInstallerUpsertSetting($pdo, $k, $v);
    }
}

/** @return list<int> */
function demoInstallerEmployees(PDO $pdo): array
{
    $rows = [
        ['andreas.wagner', 'andreas.wagner@haustechnik-wagner.at', 'Andreas', 'Wagner', 'manager', 'Geschäftsführer'],
        ['lisa.hofer', 'lisa.hofer@haustechnik-wagner.at', 'Lisa', 'Hofer', 'manager', 'Disposition / Büro'],
        ['michael.binder', 'michael.binder@haustechnik-wagner.at', 'Michael', 'Binder', 'monteur', 'Heizungsmonteur'],
        ['thomas.koller', 'thomas.koller@haustechnik-wagner.at', 'Thomas', 'Koller', 'monteur', 'Sanitärmonteur'],
        ['julia.steiner', 'julia.steiner@haustechnik-wagner.at', 'Julia', 'Steiner', 'monteur', 'Kundendienst'],
        ['david.maier', 'david.maier@haustechnik-wagner.at', 'David', 'Maier', 'user', 'Lehrling'],
        ['sandra.leitner', 'sandra.leitner@haustechnik-wagner.at', 'Sandra', 'Leitner', 'user', 'Lager / Kommissionierung'],
        ['peter.ortner', 'peter.ortner@haustechnik-wagner.at', 'Peter', 'Ortner', 'manager', 'Buchhaltung'],
    ];
    $ids = [];
    $hash = password_hash('demo123', PASSWORD_DEFAULT);
    foreach ($rows as $row) {
        $pdo->prepare(
            'INSERT IGNORE INTO users (username, email, password_hash, first_name, last_name, role, is_active)
             VALUES (?, ?, ?, ?, ?, ?, 1)'
        )->execute([$row[0], $row[1], $hash, $row[2], $row[3], $row[4]]);
        $id = (int) $pdo->lastInsertId();
        if ($id <= 0) {
            $id = (int) $pdo->query('SELECT id FROM users WHERE username = ' . $pdo->quote($row[0]))->fetchColumn();
        }
        if ($id > 0) {
            try {
                $pdo->prepare('UPDATE users SET job_position = ?, phone = ?, mobile = ? WHERE id = ?')->execute([
                    $row[5], '+43 2742 555 12' . substr((string) $id, -1), '+43 664 120 30 ' . str_pad((string) $id, 2, '0', STR_PAD_LEFT), $id,
                ]);
            } catch (Throwable $e) {
                // optionale Spalten
            }
            $ids[] = $id;
        }
    }
    return $ids;
}

/** @return array<string,int> */
function demoInstallerCategories(PDO $pdo): array
{
    $cats = [
        'Heizung' => 'Heizkessel, Wärmepumpen, Heizkörper, Regelung',
        'Sanitär' => 'Bad, Armaturen, WC, Waschtische',
        'Lüftung' => 'Wohnraumlüftung, Klima, Kanäle',
        'Rohre & Fittinge' => 'Mehrschicht, Kupfer, Abwasser',
        'Armaturen' => 'Ventile, Thermostate, Sicherheitsarmaturen',
        'Werkzeuge' => 'Pressbacken, Dichtmittel, Verbrauch',
        'Dienstleistung' => 'Montage, Wartung, Notdienst, Anfahrt',
        'Elektro / Regelung' => 'Regler, Fühler, Elektroanschluss Heizung',
        'Solar / PV' => 'Solarthermie und Photovoltaik-Zubehör',
        'Trockenlegung' => 'Bautrockner, Ventilatoren, Mietgeräte',
    ];
    $ids = [];
    $find = $pdo->prepare('SELECT id FROM article_categories WHERE name = ?');
    $ins = $pdo->prepare('INSERT INTO article_categories (name, description) VALUES (?, ?)');
    foreach ($cats as $name => $desc) {
        $find->execute([$name]);
        $id = (int) $find->fetchColumn();
        if ($id <= 0) {
            $ins->execute([$name, $desc]);
            $id = (int) $pdo->lastInsertId();
        }
        $ids[$name] = $id;
    }
    return $ids;
}

/** @return list<int> */
function demoInstallerSuppliers(PDO $pdo): array
{
    $rows = [
        ['L-SHK-001', 'Vaillant Austria GmbH', 'Herr Leitner', 'vertrieb@vaillant.at', '+43 1 680 70', 'Campus 21', '2345', 'Brunn am Gebirge', '30 Tage'],
        ['L-SHK-002', 'Wolf Heiztechnik', 'Frau Berger', 'office@wolf-ht.at', '+43 7242 399', 'Industriestraße 1', '4600', 'Wels', '30 Tage'],
        ['L-SHK-003', 'Grohe Österreich', 'Herr Steiner', 'orders@grohe.at', '+43 1 616 28', 'Handelskai 94', '1200', 'Wien', '14 Tage'],
        ['L-SHK-004', 'REHAU Haustechnik', 'Frau Moser', 'ht@rehau.at', '+43 2262 746', 'Waidhausenstraße 8', '1140', 'Wien', '21 Tage'],
        ['L-SHK-005', 'Sanitär-Großhandel NÖ', 'Herr Huber', 'einkauf@sgh-noe.at', '+43 2742 330 80', 'Gewerbepark 5', '3100', 'St. Pölten', '14 Tage'],
        ['L-SHK-006', 'Armaturen Pro GmbH', 'Frau Koller', 'info@armaturen-pro.at', '+43 732 609', 'Hafenstraße 47', '4020', 'Linz', '14 Tage'],
    ];
    $ids = [];
    foreach ($rows as $s) {
        $id = demoInstallerTry(
            $pdo,
            'INSERT INTO suppliers (supplier_number, company_name, contact_person, email, phone, street, zip_code, city, country, payment_terms, is_active)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, "Österreich", ?, 1)',
            [$s[0], $s[1], $s[2], $s[3], $s[4], $s[5], $s[6], $s[7], $s[8]]
        );
        if ($id) {
            $ids[] = $id;
        }
    }
    return $ids;
}

/**
 * @param array<string,int> $categoryIds
 * @param list<int> $supplierIds
 * @return list<array{id:int,name:string,selling_price:float,unit:string,is_service:int}>
 */
function demoInstallerArticles(PDO $pdo, array $categoryIds, array $supplierIds): array
{
    $items = [
        ['ART-HZ-001', 'Heizung', 'Wärmepumpe Luft/Wasser 8 kW', 4890, 7890, 'Stk', 0, 4, 1],
        ['ART-HZ-002', 'Heizung', 'Gas-Brennwertkessel 24 kW', 1680, 2890, 'Stk', 0, 3, 1],
        ['ART-HZ-003', 'Heizung', 'Pufferspeicher 800 l', 890, 1490, 'Stk', 0, 2, 1],
        ['ART-HZ-004', 'Heizung', 'Heizkörper Typ 22 600x1000', 78, 149, 'Stk', 0, 24, 4],
        ['ART-HZ-005', 'Heizung', 'Fußbodenheizungsverteiler 8-fach', 210, 389, 'Stk', 0, 6, 1],
        ['ART-HZ-006', 'Armaturen', 'Raumthermostat digital', 42, 89, 'Stk', 0, 18, 2],
        ['ART-SA-001', 'Sanitär', 'Waschtischarmatur chrom', 68, 159, 'Stk', 0, 12, 3],
        ['ART-SA-002', 'Sanitär', 'Duscharmatur Aufputz', 95, 219, 'Stk', 0, 8, 3],
        ['ART-SA-003', 'Sanitär', 'WC-Set spülrandlos inkl. Sitz', 210, 449, 'Stk', 0, 6, 5],
        ['ART-SA-004', 'Sanitär', 'Duschwanne 90x90 Acryl', 145, 329, 'Stk', 0, 4, 5],
        ['ART-SA-005', 'Sanitär', 'Unterputzspülkasten 2-Mengen', 88, 189, 'Stk', 0, 10, 5],
        ['ART-RO-001', 'Rohre & Fittinge', 'Mehrschichtverbundrohr 20 mm (m)', 2.4, 4.9, 'm', 0, 240, 4],
        ['ART-RO-002', 'Rohre & Fittinge', 'Pressfitting 20 mm Winkel', 1.8, 3.9, 'Stk', 0, 180, 4],
        ['ART-RO-003', 'Rohre & Fittinge', 'Kupferrohr 15x1 (m)', 6.2, 11.9, 'm', 0, 80, 5],
        ['ART-RO-004', 'Rohre & Fittinge', 'HT-Rohr DN 100 (m)', 4.1, 8.5, 'm', 0, 60, 5],
        ['ART-AR-001', 'Armaturen', 'KFE-Hahn 1/2"', 4.2, 9.9, 'Stk', 0, 40, 6],
        ['ART-AR-002', 'Armaturen', 'Sicherheitsventil 3 bar', 12, 28, 'Stk', 0, 16, 2],
        ['ART-LV-001', 'Lüftung', 'Wohnraumlüftung dezentral Set', 420, 790, 'Stk', 0, 5, 5],
        ['ART-LV-002', 'Lüftung', 'Lüftungskanal isoliert 125 mm (m)', 9.5, 18.9, 'm', 0, 40, 5],
        ['ART-WZ-001', 'Werkzeuge', 'Hanf + Dichtpaste Set', 6.5, 14.9, 'Stk', 0, 30, 5],
        ['ART-DL-001', 'Dienstleistung', 'Monteurstunde Heizung / Sanitär', 0, 89, 'Std', 1, 0, 0],
        ['ART-DL-002', 'Dienstleistung', 'Notdienstpauschale (Nacht / WE)', 0, 149, 'Stk', 1, 0, 0],
        ['ART-DL-003', 'Dienstleistung', 'Anfahrt NÖ / Wien', 0, 49, 'Stk', 1, 0, 0],
        ['ART-DL-004', 'Dienstleistung', 'Heizkessel-Wartung Jahrescheck', 0, 189, 'Stk', 1, 0, 0],
        ['ART-DL-005', 'Dienstleistung', 'Badsanierung Komplettpaket (Std.)', 0, 79, 'Std', 1, 0, 0],
        ['ART-HZ-007', 'Heizung', 'Zirkulationspumpe DN 25', 95, 189, 'Stk', 0, 7, 1],
        ['ART-SA-006', 'Sanitär', 'Durchlauferhitzer 18/21 kW', 310, 589, 'Stk', 0, 3, 5],
        ['ART-SET-01', 'Sanitär', 'Bad-Komplettset Standard', 890, 1890, 'Stk', 0, 2, 5],
        ['ART-EL-001', 'Elektro / Regelung', 'Außenfühler NTC', 18, 42, 'Stk', 0, 14, 1],
        ['ART-EL-002', 'Elektro / Regelung', 'Heizkreisregler 2-Kreis', 210, 389, 'Stk', 0, 4, 1],
        ['ART-SO-001', 'Solar / PV', 'Flachkollektor 2,5 m²', 280, 549, 'Stk', 0, 6, 2],
        ['ART-SO-002', 'Solar / PV', 'Solarspeicher 400 l', 720, 1290, 'Stk', 0, 2, 2],
        ['ART-TR-001', 'Trockenlegung', 'Kondenstrockner 50 l/Tag (Miete/Tag)', 0, 28, 'Tag', 0, 8, 5],
        ['ART-TR-002', 'Trockenlegung', 'Axialventilator Bautrocknung (Miete/Tag)', 0, 12, 'Tag', 0, 10, 5],
        ['ART-DL-006', 'Dienstleistung', 'Wasserschaden-Erstaufnahme', 0, 129, 'Stk', 1, 0, 0],
        ['ART-DL-007', 'Dienstleistung', 'Druckprobe / Dichtheitsprüfung', 0, 89, 'Stk', 1, 0, 0],
        ['ART-DL-008', 'Dienstleistung', 'Inbetriebnahme Wärmepumpe', 0, 249, 'Stk', 1, 0, 0],
    ];
    $out = [];
    foreach ($items as $i => $a) {
        $cat = $categoryIds[$a[1]] ?? null;
        $sup = $a[7] === 1 ? 0 : ($supplierIds[($a[8] - 1) % max(1, count($supplierIds))] ?? null);
        $id = demoInstallerTry(
            $pdo,
            'INSERT INTO articles (article_number, name, description, category_id, supplier_id, purchase_price, selling_price, cost_price, unit, tax_rate, stock_quantity, min_stock, max_stock, reorder_point, storage_location, barcode, is_active, is_service)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 20, ?, ?, ?, ?, ?, ?, 1, ?)',
            [
                $a[0], $a[2], 'Demodaten Installateur: ' . $a[2], $cat, $sup ?: null,
                $a[3], $a[4], $a[3], $a[5], $a[7], max(2, (int) ($a[7] * 0.3)), $a[7] * 2,
                max(3, (int) ($a[7] * 0.4)), $a[7] ? 'Regal ' . chr(65 + ($i % 6)) : '',
                '400' . str_pad((string) ($i + 1), 10, '0', STR_PAD_LEFT), $a[6],
            ]
        );
        if ($id) {
            $out[] = [
                'id' => $id,
                'number' => $a[0],
                'name' => $a[2],
                'purchase_price' => (float) $a[3],
                'selling_price' => (float) $a[4],
                'unit' => $a[5],
                'is_service' => (int) $a[6],
            ];
        }
    }
    return $out;
}

/**
 * @param list<int> $employeeIds
 * @return list<array{id:int,name:string,street:string,zip:string,city:string}>
 */
function demoInstallerCustomers(PDO $pdo, array $employeeIds): array
{
    $rows = [
        ['K-2026-101', null, 'Herr', 'Franz', 'Berger', 'franz.berger@email.at', 'privat', 'Heizungstausch Einfamilienhaus – Luftwärmepumpe', 'Kirchengasse 8', '3100', 'St. Pölten'],
        ['K-2026-102', 'Wohnbau Donau GmbH', 'Herr', 'Karl', 'Hofer', 'k.hofer@wohnbau-donau.at', 'b2b', 'Badsanierung 12 Wohneinheiten', 'Donaustraße 22', '1020', 'Wien'],
        ['K-2026-103', 'Hotel Alpenblick', 'Frau', 'Lisa', 'Mayer', 'technik@alpenblick.at', 'b2b', 'Wartungsvertrag SHK + Notdienst', 'Bergstraße 45', '6020', 'Innsbruck'],
        ['K-2026-104', null, 'Frau', 'Anna', 'Sommer', 'anna.sommer@gmx.at', 'privat', 'Komplettbad DG-Ausbau', 'Fliederweg 3', '3430', 'Tulln'],
        ['K-2026-105', 'Hausverwaltung West', 'Frau', 'Ines', 'Pichler', 'office@hv-west.at', 'b2b', 'Rahmenvertrag Störungsdienst', 'Mariahilfer Straße 88', '1070', 'Wien'],
        ['K-2026-106', null, 'Herr', 'Stefan', 'Leitner', 's.leitner@outlook.at', 'privat', 'Gastherme defekt, Notdienst', 'Hauptstraße 17', '3500', 'Krems'],
        ['K-2026-107', 'Gemeindeamt Aigen', 'Herr', 'Otto', 'Fuchs', 'bauhof@aigen.gv.at', 'b2b', 'Heizzentrale Kindergarten', 'Marktplatz 1', '4160', 'Aigen'],
        ['K-2026-108', null, 'Frau', 'Martina', 'Koller', 'm.koller@email.at', 'privat', 'Fußbodenheizung Zubau', 'Auwiesen 9', '3380', 'Pöchlarn'],
        ['K-2026-109', 'Praxis Dr. Lang', 'Frau', 'Eva', 'Lang', 'praxis@dr-lang.at', 'b2b', 'Sanitär + Lüftung Ordination', 'Linzer Straße 12', '4020', 'Linz'],
        ['K-2026-110', null, 'Herr', 'Georg', 'Huber', 'georg.huber@gmx.at', 'privat', 'Solar / WP Beratung', 'Feldgasse 4', '3130', 'Herzogenburg'],
        ['K-2026-111', 'Immobilien Hofer KG', 'Herr', 'Paul', 'Ortner', 'p.ortner@hofer-immo.at', 'b2b', 'Musterhaus Haustechnik', 'Industriestraße 22', '5020', 'Salzburg'],
        ['K-2026-112', null, 'Frau', 'Sabine', 'Brunner', 'sabine.brunner@email.at', 'privat', 'Rohrbruch Bad, Wasserschaden', 'Gartenstraße 11', '2340', 'Mödling'],
        ['K-2026-113', 'UNIQA Versicherung AG', 'Frau', 'Helga', 'Weiss', 'schaeden@uniqa.at', 'b2b', 'Leitungswasserschäden NÖ – Rahmen', 'Untere Donaustraße 21', '1020', 'Wien'],
        ['K-2026-114', null, 'Herr', 'Martin', 'Eder', 'm.eder@gmx.at', 'privat', 'Solarthermie + Speicher EFH', 'Sonnenweg 6', '3200', 'Ober-Grafendorf'],
        ['K-2026-115', 'Wohnungsgenossenschaft NÖ Süd', 'Herr', 'Herbert', 'Lang', 'technik@wgns.at', 'b2b', 'Thermen-Tausch 8 Wohnungen', 'Wiener Straße 40', '2700', 'Wiener Neustadt'],
    ];
    $out = [];
    foreach ($rows as $i => $c) {
        $uid = $c[6] === 'b2b' ? 'ATU' . str_pad((string) (10000000 + $i), 8, '0', STR_PAD_LEFT) : null;
        $id = demoInstallerTry(
            $pdo,
            'INSERT INTO customers (customer_number, company_name, salutation, first_name, last_name, email, phone, mobile, street, zip_code, city, vat_id,
             billing_street, billing_zip_code, billing_city, status, assigned_to, country, notes)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, "active", ?, "Österreich", ?)',
            [
                $c[0], $c[1], $c[2], $c[3], $c[4], $c[5],
                '+43 2742 66' . str_pad((string) ($i + 10), 2, '0', STR_PAD_LEFT),
                '+43 664 200 10 ' . str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT),
                $c[8], $c[9], $c[10], $uid, $c[8], $c[9], $c[10],
                $employeeIds[$i % count($employeeIds)], $c[7],
            ]
        );
        if (!$id) {
            continue;
        }
        demoInstallerTry(
            $pdo,
            'INSERT INTO customer_contacts (customer_id, salutation, first_name, last_name, email, phone, is_main_contact) VALUES (?, ?, ?, ?, ?, ?, 1)',
            [$id, $c[2], $c[3], $c[4], $c[5], '+43 2742 66' . str_pad((string) ($i + 10), 2, '0', STR_PAD_LEFT)]
        );
        if (demoTableExists($pdo, 'customer_notes')) {
            demoInstallerTry($pdo, 'INSERT INTO customer_notes (customer_id, note, user_id) VALUES (?, ?, ?)', [$id, $c[7], $employeeIds[0]]);
        }
        $out[] = ['id' => $id, 'name' => $c[1] ?: trim($c[3] . ' ' . $c[4]), 'street' => $c[8], 'zip' => $c[9], 'city' => $c[10]];
    }
    return $out;
}

function demoInstallerPipeline(PDO $pdo): ?int
{
    if (!demoTableExists($pdo, 'crm_pipeline_stages')) {
        return null;
    }
    $count = (int) $pdo->query('SELECT COUNT(*) FROM crm_pipeline_stages')->fetchColumn();
    if ($count === 0) {
        $stages = [
            ['lead', 'Lead', 10, 10, 0, 0],
            ['offer', 'Angebot', 20, 40, 0, 0],
            ['negotiation', 'Verhandlung', 30, 70, 0, 0],
            ['won', 'Gewonnen', 40, 100, 1, 0],
            ['lost', 'Verloren', 50, 0, 0, 1],
        ];
        foreach ($stages as $s) {
            demoInstallerTry(
                $pdo,
                'INSERT INTO crm_pipeline_stages (slug, title, sort_order, win_probability, is_won, is_lost, is_active) VALUES (?, ?, ?, ?, ?, ?, 1)',
                $s
            );
        }
    }
    $id = $pdo->query("SELECT id FROM crm_pipeline_stages WHERE slug = 'offer' LIMIT 1")->fetchColumn();
    return $id ? (int) $id : null;
}

/** @return list<int> */
function demoInstallerLeads(PDO $pdo, array $customerIds, array $employeeIds, ?int $pipelineId): array
{
    if (!demoTableExists($pdo, 'crm_tasks') || $customerIds === []) {
        return [];
    }
    $leads = [
        ['Website: Wärmepumpe EFH Berger', 'website_form', 'open', 'high', 18500],
        ['Anfrage Badsanierung Wohnbau Donau', 'website_quote', 'in_progress', 'high', 64000],
        ['Wartungsvertrag Hotel Alpenblick', 'manual', 'in_progress', 'medium', 4200],
        ['Rückruf Gastherme Leitner', 'manual', 'open', 'high', 890],
        ['Lüftung Praxis Dr. Lang', 'manual', 'open', 'medium', 9800],
        ['Fußbodenheizung Zubau Koller', 'website_form', 'in_progress', 'medium', 7200],
        ['Störungsdienst HV West – Rahmen', 'manual', 'done', 'low', 2400],
        ['Solar / WP Beratung Huber', 'website_form', 'open', 'medium', 12500],
        ['Wasserschaden Brunner / UNIQA', 'manual', 'in_progress', 'high', 3800],
        ['Solarthermie EFH Eder', 'website_form', 'open', 'medium', 8900],
        ['Thermen-Tausch WG NÖ Süd', 'manual', 'in_progress', 'high', 24600],
    ];
    $ids = [];
    foreach ($leads as $i => $lead) {
        $id = demoInstallerTry(
            $pdo,
            'INSERT INTO crm_tasks (title, description, source, customer_id, assigned_to, status, priority, pipeline_stage_id, deal_value, due_date)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $lead[0], 'Demo-Lead Installateurbetrieb.', $lead[1],
                $customerIds[$i % count($customerIds)], $employeeIds[$i % count($employeeIds)],
                $lead[2], $lead[3], $pipelineId, $lead[4],
                date('Y-m-d', strtotime('+' . rand(2, 18) . ' days')),
            ]
        );
        if ($id === null) {
            $id = demoInstallerTry(
                $pdo,
                'INSERT INTO crm_tasks (title, description, source, customer_id, assigned_to, status, priority, due_date)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    $lead[0], 'Demo-Lead Installateurbetrieb.', $lead[1],
                    $customerIds[$i % count($customerIds)], $employeeIds[$i % count($employeeIds)],
                    $lead[2], $lead[3], date('Y-m-d', strtotime('+' . rand(2, 18) . ' days')),
                ]
            );
        }
        if (!$id) {
            continue;
        }
        $ids[] = $id;
        if (demoTableExists($pdo, 'crm_task_steps')) {
            demoInstallerTry($pdo, 'INSERT INTO crm_task_steps (task_id, title, due_at, assigned_to, status) VALUES (?, ?, ?, ?, ?)', [
                $id, 'Erstkontakt / Aufmaß', date('Y-m-d H:i:s', strtotime('+2 days')), $employeeIds[1 % count($employeeIds)], 'done',
            ]);
            demoInstallerTry($pdo, 'INSERT INTO crm_task_steps (task_id, title, due_at, assigned_to, status) VALUES (?, ?, ?, ?, ?)', [
                $id, 'Angebot schreiben', date('Y-m-d H:i:s', strtotime('+6 days')), $employeeIds[0], 'open',
            ]);
        }
        if (demoTableExists($pdo, 'customer_communications')) {
            demoInstallerTry(
                $pdo,
                'INSERT INTO customer_communications (customer_id, task_id, channel, direction, subject, body, created_by) VALUES (?, ?, "phone", "out", ?, ?, ?)',
                [$customerIds[$i % count($customerIds)], $id, 'Telefonat Haustechnik', 'Kunde wünscht Termin für Aufmaß und Angebot.', $employeeIds[0]]
            );
        }
    }
    if (demoTableExists($pdo, 'crm_appointments')) {
        for ($i = 0; $i < 5; $i++) {
            $start = date('Y-m-d H:i:s', strtotime('+' . (2 + $i * 3) . ' days 08:00:00'));
            demoInstallerTry(
                $pdo,
                'INSERT INTO crm_appointments (customer_id, task_id, title, starts_at, ends_at, assigned_to, location, status, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, "planned", ?)',
                [
                    $customerIds[$i % count($customerIds)], $ids[$i] ?? null,
                    ['Aufmaß Bad', 'Heizungscheck', 'Störung Gastherme', 'Angebot vor Ort', 'Wartung WP'][$i],
                    $start, date('Y-m-d H:i:s', strtotime($start . ' +2 hours')),
                    $employeeIds[$i % count($employeeIds)], 'Beim Kunden', $employeeIds[0],
                ]
            );
        }
    }
    return $ids;
}

/** @return list<int> */
/** @return list<int> */
function demoInstallerProjects(PDO $pdo, array $customers, array $employeeIds, array $orderIds = []): array
{
    $names = [
        'EFH Berger – Wärmepumpe',
        'Wohnbau Donau – Bäder Block A',
        'Hotel Alpenblick – Heizzentrale',
        'Sommer – Komplettbad DG',
        'Gemeinde Aigen – Kindergarten',
        'Koller – Fußbodenheizung Zubau',
        'Brunner – Wasserschaden Bad',
        'Eder – Solarthermie + Speicher',
    ];
    $statuses = ['active', 'active', 'planning', 'completed', 'on_hold', 'active', 'active', 'planning'];
    $custIndex = [0, 1, 2, 3, 6, 7, 11, 13];
    $tasksTpl = [
        ['Aufmaß / Bestandsaufnahme', 'done', 4],
        ['Materialbestellung', 'done', 2],
        ['Rohinstallation', 'in_progress', 16],
        ['Geräte setzen / Anschließen', 'todo', 10],
        ['Inbetriebnahme / Einweisung', 'todo', 3],
    ];
    $ids = [];
    for ($i = 0; $i < count($names); $i++) {
        $cust = $customers[$custIndex[$i] ?? $i] ?? $customers[$i % count($customers)];
        $start = date('Y-m-d', strtotime('-' . (20 + $i * 12) . ' days'));
        $id = demoInstallerTry(
            $pdo,
            'INSERT INTO projects (project_number, customer_id, order_id, name, description, status, start_date, end_date, budget, hourly_rate, manager_id, project_address)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 89, ?, ?)',
            [
                'PRJ-' . date('Y') . str_pad((string) ($i + 1), 3, '0', STR_PAD_LEFT),
                $cust['id'], $orderIds[$i] ?? null, $names[$i],
                'Installateur-Baustelle (Demo).', $statuses[$i], $start,
                date('Y-m-d', strtotime($start . ' +45 days')), 0,
                $employeeIds[0], $cust['street'] . ', ' . $cust['zip'] . ' ' . $cust['city'],
            ]
        );
        if (!$id) {
            continue;
        }
        foreach ($tasksTpl as $t) {
            demoInstallerTry(
                $pdo,
                'INSERT INTO project_tasks (project_id, name, status, estimated_hours, assigned_to) VALUES (?, ?, ?, ?, ?)',
                [$id, $t[0], $t[1], $t[2], $employeeIds[array_rand($employeeIds)]]
            );
        }
        if (demoTableExists($pdo, 'project_checklist_templates')) {
            $tplId = (int) $pdo->query("SELECT id FROM project_checklist_templates WHERE slug = 'shk_standard' LIMIT 1")->fetchColumn();
            if ($tplId <= 0) {
                $tplId = (int) demoInstallerTry(
                    $pdo,
                    'INSERT INTO project_checklist_templates (slug, title, project_type, is_active) VALUES ("shk_standard", "SHK-Montage Checkliste", "installer", 1)'
                );
                if ($tplId) {
                    foreach (['Absperrung / Sicherheit', 'Bestand dokumentieren', 'Druckprobe', 'Spülen der Leitungen', 'Inbetriebnahme', 'Kunden-Einweisung'] as $ord => $title) {
                        demoInstallerTry($pdo, 'INSERT INTO project_checklist_template_items (template_id, title, sort_order) VALUES (?, ?, ?)', [$tplId, $title, ($ord + 1) * 10]);
                    }
                }
            }
            if ($tplId && demoTableExists($pdo, 'project_checklist_runs')) {
                $runId = demoInstallerTry(
                    $pdo,
                    'INSERT INTO project_checklist_runs (project_id, template_id, title, status, created_by) VALUES (?, ?, "SHK-Checkliste", ?, ?)',
                    [$id, $tplId, $i >= 3 ? 'done' : 'open', $employeeIds[0]]
                );
                if ($runId && demoTableExists($pdo, 'project_checklist_run_items')) {
                    $items = $pdo->query('SELECT title, sort_order FROM project_checklist_template_items WHERE template_id = ' . $tplId)->fetchAll(PDO::FETCH_ASSOC);
                    foreach ($items as $ti) {
                        $done = $i >= 3 ? 1 : 0;
                        demoInstallerTry(
                            $pdo,
                            'INSERT INTO project_checklist_run_items (run_id, title, sort_order, is_done, done_by) VALUES (?, ?, ?, ?, ?)',
                            [$runId, $ti['title'], $ti['sort_order'], $done, $done ? $employeeIds[0] : null]
                        );
                    }
                }
            }
        }
        $ids[] = $id;
    }
    return $ids;
}

function demoInstallerDeployments(PDO $pdo, array $customers, array $employeeIds, array $projectIds, array $orderIds, array $articles): int
{
    if (!demoTableExists($pdo, 'project_deployments') || $projectIds === []) {
        return 0;
    }
    $n = 0;
    for ($i = 0; $i < count($projectIds); $i++) {
        $date = date('Y-m-d', strtotime(($i < 3 ? '-' : '+') . abs(3 - $i) . ' days'));
        $id = demoInstallerTry(
            $pdo,
            'INSERT INTO project_deployments (deployment_date, project_id, customer_id, assigned_user_id, tool_notes, material_notes, general_notes, created_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $date, $projectIds[$i], $customers[$i % count($customers)]['id'],
                $employeeIds[($i + 2) % count($employeeIds)],
                'Pressmaschine, Dichtmittel, Messgerät',
                'Rohre 20 mm, Fittinge, Armaturen laut Auftrag',
                'Kunde ist vormittags erreichbar.', $employeeIds[1],
            ]
        );
        if (!$id) {
            continue;
        }
        $n++;
        if (demoTableExists($pdo, 'montage_orders')) {
            $mo = demoInstallerTry(
                $pdo,
                'INSERT INTO montage_orders (deployment_id, project_id, source_order_id, title, monteur_notes, status, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?)',
                [
                    $id, $projectIds[$i], $orderIds[$i] ?? null,
                    'Montageauftrag SHK', 'Material aus Lager NÖ mitnehmen.',
                    ['draft', 'released', 'completed'][$i % 3], $employeeIds[0],
                ]
            );
            if ($mo && demoTableExists($pdo, 'montage_order_items')) {
                $art = $articles[$i % count($articles)];
                demoInstallerTry(
                    $pdo,
                    'INSERT INTO montage_order_items (montage_order_id, article_id, position, description, quantity, unit) VALUES (?, ?, 1, ?, ?, ?)',
                    [$mo, $art['id'], $art['name'], $art['unit'] === 'm' ? 12 : 1, $art['unit']]
                );
            }
        }
    }
    return $n;
}

/**
 * @return array{offers:list<int>,orders:list<int>,invoices:list<int>,delivery_notes:int,credit_notes:int,reminders:int}
 */
function demoInstallerProjectDocuments(PDO $pdo, array $customers, array $employeeIds, array $articles, array $projectIds): array
{
    $empty = ['offers' => [], 'orders' => [], 'invoices' => [], 'delivery_notes' => 0, 'credit_notes' => 0, 'reminders' => 0];
    if ($projectIds === [] || $articles === [] || $customers === []) {
        return $empty;
    }
    foreach (['offers' => 'customer_id', 'orders' => 'customer_id', 'invoices' => 'customer_id', 'credit_notes' => 'customer_id'] as $table => $after) {
        if (demoTableExists($pdo, $table) && !demoColumnExists($pdo, $table, 'project_id')) {
            try {
                $pdo->exec('ALTER TABLE `' . $table . '` ADD COLUMN project_id INT NULL AFTER `' . $after . '`');
            } catch (Throwable $e) {
                // ältere Installation ohne FK
            }
        }
    }
    if (demoTableExists($pdo, 'invoices') && !demoColumnExists($pdo, 'invoices', 'invoice_type')) {
        try {
            $pdo->exec("ALTER TABLE invoices ADD COLUMN invoice_type ENUM('standard','partial','down_payment','final') DEFAULT 'standard'");
        } catch (Throwable $e) {
        }
    }
    if (demoTableExists($pdo, 'invoices') && !demoColumnExists($pdo, 'invoices', 'partial_invoice_number')) {
        try {
            $pdo->exec('ALTER TABLE invoices ADD COLUMN partial_invoice_number INT DEFAULT 0');
        } catch (Throwable $e) {
        }
    }

    $recipes = [
        [['ART-HZ-001', 1], ['ART-HZ-003', 1], ['ART-EL-001', 1], ['ART-DL-008', 1], ['ART-DL-001', 16], ['ART-DL-003', 2]],
        [['ART-SET-01', 2], ['ART-SA-003', 2], ['ART-SA-001', 2], ['ART-DL-005', 24], ['ART-DL-003', 4]],
        [['ART-HZ-002', 1], ['ART-HZ-003', 1], ['ART-EL-002', 1], ['ART-DL-001', 20], ['ART-DL-003', 3]],
        [['ART-SET-01', 1], ['ART-SA-004', 1], ['ART-SA-002', 1], ['ART-DL-005', 12], ['ART-DL-003', 2]],
        [['ART-HZ-001', 1], ['ART-DL-004', 1], ['ART-DL-001', 8], ['ART-DL-003', 2]],
        [['ART-HZ-005', 1], ['ART-RO-001', 45], ['ART-RO-002', 20], ['ART-DL-001', 10], ['ART-DL-003', 2]],
        [['ART-TR-001', 10], ['ART-TR-002', 10], ['ART-DL-006', 1], ['ART-DL-001', 8], ['ART-DL-003', 2]],
        [['ART-SO-001', 4], ['ART-SO-002', 1], ['ART-DL-001', 12], ['ART-DL-003', 2]],
    ];

    $offerIds = [];
    $orderIds = [];
    $invoiceIds = [];
    $deliveryCount = 0;
    $creditCount = 0;
    $reminderCount = 0;
    $year = date('Y');
    $hourly = 89.0;

    foreach ($projectIds as $i => $projectId) {
        $project = $pdo->query('SELECT id, customer_id, name, status, start_date FROM projects WHERE id = ' . (int) $projectId)->fetch(PDO::FETCH_ASSOC);
        if (!$project) {
            continue;
        }
        $custId = (int) $project['customer_id'];
        $status = (string) ($project['status'] ?? 'active');
        $title = (string) $project['name'];
        $userId = $employeeIds[$i % count($employeeIds)];
        $lines = demoInstallerBuildLines($articles, $recipes[$i] ?? $recipes[0]);
        if ($lines === []) {
            continue;
        }
        $sum = demoInstallerNetTaxGross($lines);
        $goods = array_values(array_filter($lines, static fn($l) => empty($l['is_service'])));
        $serviceHours = 0.0;
        foreach ($lines as $line) {
            if (!empty($line['is_service']) && ($line['unit'] ?? '') === 'Std') {
                $serviceHours += (float) $line['qty'];
            }
        }

        $offerStatus = $status === 'planning' ? 'sent' : 'accepted';
        $orderStatus = $status === 'planning' ? 'draft' : ($status === 'completed' ? 'completed' : ($status === 'on_hold' ? 'confirmed' : 'in_progress'));
        $partialStatus = $status === 'planning' ? 'draft' : ($status === 'on_hold' ? 'overdue' : 'paid');
        $finalStatus = $status === 'planning' || $status === 'on_hold' ? 'draft' : ($status === 'completed' || $i % 2 === 0 ? 'paid' : 'sent');
        $lsStatus = $status === 'planning' ? 'draft' : ($status === 'completed' ? 'delivered' : 'sent');

        $start = $project['start_date'] ?: date('Y-m-d', strtotime('-20 days'));
        $offerDate = date('Y-m-d', strtotime($start . ' -5 days'));
        $orderDate = date('Y-m-d', strtotime($start . ' -1 day'));
        $partialDate = date('Y-m-d', strtotime($start . ' +3 days'));
        $finalDate = date('Y-m-d', strtotime($start . ' +28 days'));
        $nr = str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT);

        $offerId = demoInstallerInsertRow($pdo, 'offers', [
            'offer_number' => 'AN-' . $year . '-' . $nr,
            'customer_id' => $custId,
            'project_id' => $projectId,
            'user_id' => $userId,
            'title' => $title,
            'description' => 'Angebot zur Baustelle ' . $title,
            'status' => $offerStatus,
            'valid_until' => date('Y-m-d', strtotime($offerDate . ' +21 days')),
            'subtotal' => $sum['net'],
            'discount_percent' => 0,
            'discount_amount' => 0,
            'tax_rate' => 20,
            'tax_amount' => $sum['tax'],
            'total_amount' => $sum['gross'],
            'notes' => 'Preise netto zzgl. 20 % MwSt. Gültig 21 Tage.',
        ]);
        if (!$offerId) {
            continue;
        }
        demoInstallerInsertDocItems($pdo, 'offer_items', 'offer_id', $offerId, $lines);
        $offerIds[] = $offerId;

        $orderId = demoInstallerInsertRow($pdo, 'orders', [
            'order_number' => 'AU-' . $year . '-' . $nr,
            'offer_id' => $offerId,
            'customer_id' => $custId,
            'project_id' => $projectId,
            'user_id' => $userId,
            'title' => $title,
            'description' => 'Auftrag aus Angebot AN-' . $year . '-' . $nr,
            'status' => $orderStatus,
            'order_date' => $orderDate,
            'delivery_date' => date('Y-m-d', strtotime($orderDate . ' +21 days')),
            'completion_date' => $status === 'completed' ? $finalDate : null,
            'subtotal' => $sum['net'],
            'discount_percent' => 0,
            'discount_amount' => 0,
            'tax_rate' => 20,
            'tax_amount' => $sum['tax'],
            'total_amount' => $sum['gross'],
        ]);
        if ($orderId) {
            demoInstallerInsertDocItems($pdo, 'order_items', 'order_id', $orderId, $lines);
            $orderIds[] = $orderId;
            try {
                $pdo->prepare('UPDATE projects SET order_id = ?, budget = ?, planned_hours = ?, hourly_rate = ? WHERE id = ?')
                    ->execute([$orderId, $sum['gross'], $serviceHours, $hourly, $projectId]);
            } catch (Throwable $e) {
                demoInstallerTry($pdo, 'UPDATE projects SET order_id = ?, budget = ? WHERE id = ?', [$orderId, $sum['gross'], $projectId]);
            }
        }

        $partialGross = demoInstallerRound($sum['gross'] * 0.40);
        $partialNet = demoInstallerRound($partialGross / 1.2);
        $partialTax = demoInstallerRound($partialGross - $partialNet);
        $finalGross = demoInstallerRound($sum['gross'] - $partialGross);
        $finalNet = demoInstallerRound($finalGross / 1.2);
        $finalTax = demoInstallerRound($finalGross - $finalNet);

        $partialPaid = $partialStatus === 'paid' ? $partialGross : 0.0;
        $finalPaid = $finalStatus === 'paid' ? $finalGross : 0.0;
        $partialDue = $partialStatus === 'overdue' ? date('Y-m-d', strtotime('-18 days')) : date('Y-m-d', strtotime($partialDate . ' +14 days'));
        $finalDue = date('Y-m-d', strtotime($finalDate . ' +14 days'));

        $partialId = demoInstallerInsertRow($pdo, 'invoices', [
            'invoice_number' => 'RE-' . $year . '-' . $nr . '1',
            'customer_id' => $custId,
            'order_id' => $orderId,
            'project_id' => $projectId,
            'offer_id' => $offerId,
            'user_id' => $userId,
            'invoice_type' => 'partial',
            'partial_invoice_number' => 1,
            'title' => '1. Teilrechnung zu Auftrag AU-' . $year . '-' . $nr,
            'status' => $partialStatus,
            'invoice_date' => $partialStatus === 'overdue' ? date('Y-m-d', strtotime('-32 days')) : $partialDate,
            'due_date' => $partialDue,
            'paid_date' => $partialPaid > 0 ? date('Y-m-d', strtotime($partialDate . ' +7 days')) : null,
            'subtotal' => $partialNet,
            'tax_rate' => 20,
            'tax_amount' => $partialTax,
            'total_amount' => $partialGross,
            'paid_amount' => $partialPaid,
            'notes' => '40 % Abschlag gemäß Auftrag. Rest mit Schlussrechnung.',
        ]);
        if ($partialId) {
            demoInstallerInsertRow($pdo, 'invoice_items', [
                'invoice_id' => $partialId,
                'position' => 1,
                'item_type' => 'normal',
                'description' => '1. Teilrechnung 40 % zu Auftrag AU-' . $year . '-' . $nr,
                'quantity' => 1,
                'unit' => 'Stk',
                'unit_price' => $partialNet,
                'total_price' => $partialNet,
            ]);
            if ($partialPaid > 0) {
                demoInstallerInsertRow($pdo, 'payments', [
                    'invoice_id' => $partialId,
                    'amount' => $partialPaid,
                    'payment_date' => date('Y-m-d', strtotime($partialDate . ' +7 days')),
                    'payment_method' => 'bank_transfer',
                    'reference' => 'Überweisung RE-' . $year . '-' . $nr . '1',
                ]);
            }
            $invoiceIds[] = $partialId;
        }

        $finalId = demoInstallerInsertRow($pdo, 'invoices', [
            'invoice_number' => 'RE-' . $year . '-' . $nr . '2',
            'customer_id' => $custId,
            'order_id' => $orderId,
            'project_id' => $projectId,
            'offer_id' => $offerId,
            'user_id' => $userId,
            'invoice_type' => 'final',
            'partial_invoice_number' => 0,
            'reference_invoice_id' => $partialId,
            'title' => 'Schlussrechnung zu Auftrag AU-' . $year . '-' . $nr,
            'status' => $finalStatus,
            'invoice_date' => $finalDate,
            'due_date' => $finalDue,
            'paid_date' => $finalPaid > 0 ? date('Y-m-d', strtotime($finalDate . ' +8 days')) : null,
            'subtotal' => $finalNet,
            'tax_rate' => 20,
            'tax_amount' => $finalTax,
            'total_amount' => $finalGross,
            'paid_amount' => $finalPaid,
            'internal_notes' => 'Auftragssumme brutto: ' . number_format($sum['gross'], 2, ',', '.') . " €\n"
                . 'Teilrechnung RE-' . $year . '-' . $nr . '1: ' . number_format($partialGross, 2, ',', '.') . " €\n"
                . 'Rest Schlussrechnung: ' . number_format($finalGross, 2, ',', '.') . ' €',
        ]);
        if ($finalId) {
            demoInstallerInsertDocItems($pdo, 'invoice_items', 'invoice_id', $finalId, $lines);
            if ($finalPaid > 0) {
                demoInstallerInsertRow($pdo, 'payments', [
                    'invoice_id' => $finalId,
                    'amount' => $finalPaid,
                    'payment_date' => date('Y-m-d', strtotime($finalDate . ' +8 days')),
                    'payment_method' => 'bank_transfer',
                    'reference' => 'Überweisung RE-' . $year . '-' . $nr . '2',
                ]);
            }
            $invoiceIds[] = $finalId;
        }

        if ($goods !== [] && demoTableExists($pdo, 'delivery_notes')) {
            $lsSum = demoInstallerNetTaxGross($goods);
            $lsId = demoInstallerInsertRow($pdo, 'delivery_notes', [
                'delivery_note_number' => 'LS-' . $year . '-' . $nr,
                'order_id' => $orderId,
                'customer_id' => $custId,
                'project_id' => $projectId,
                'user_id' => $userId,
                'title' => 'Materiallieferung ' . $title,
                'status' => $lsStatus,
                'delivery_date' => date('Y-m-d', strtotime($start . ' +2 days')),
                'subtotal' => $lsSum['net'],
                'tax_rate' => 20,
                'tax_amount' => $lsSum['tax'],
                'total_amount' => $lsSum['gross'],
            ]);
            if ($lsId) {
                demoInstallerInsertDocItems($pdo, 'delivery_note_items', 'delivery_note_id', $lsId, $goods);
                $deliveryCount++;
                if (demoTableExists($pdo, 'issue_slips')) {
                    $issued = $status === 'planning' ? 0.0 : 1.0;
                    $afId = demoInstallerInsertRow($pdo, 'issue_slips', [
                        'issue_slip_number' => 'AF-' . $year . '-' . $nr,
                        'delivery_note_id' => $lsId,
                        'order_id' => $orderId,
                        'project_id' => $projectId,
                        'customer_id' => $custId,
                        'status' => $status === 'completed' ? 'completed' : ($status === 'planning' ? 'draft' : 'released'),
                        'created_by' => $employeeIds[0],
                    ]);
                    if ($afId) {
                        foreach ($goods as $g) {
                            demoInstallerInsertRow($pdo, 'issue_slip_items', [
                                'issue_slip_id' => $afId,
                                'article_id' => $g['id'],
                                'description' => $g['name'],
                                'scan_code' => 'SC-AF-' . $afId . '-' . $g['id'],
                                'required_qty' => $g['qty'],
                                'issued_qty' => $issued ? $g['qty'] : 0,
                            ]);
                        }
                    }
                }
            }
        }

        if ($status === 'completed' && $finalId && $goods !== []) {
            $creditLine = $goods[count($goods) - 1];
            $creditQty = min(1.0, (float) $creditLine['qty']);
            $creditNet = demoInstallerRound($creditQty * (float) $creditLine['selling_price']);
            $creditTax = demoInstallerRound($creditNet * 0.2);
            $creditGross = demoInstallerRound($creditNet + $creditTax);
            $cn = demoInstallerInsertRow($pdo, 'credit_notes', [
                'credit_note_number' => 'GS-' . $year . '-' . $nr,
                'invoice_id' => $finalId,
                'customer_id' => $custId,
                'project_id' => $projectId,
                'user_id' => $userId,
                'reason' => 'Retour / Minderlieferung ' . $creditLine['name'],
                'status' => 'sent',
                'credit_date' => date('Y-m-d', strtotime($finalDate . ' +3 days')),
                'subtotal' => $creditNet,
                'tax_rate' => 20,
                'tax_amount' => $creditTax,
                'total_amount' => $creditGross,
            ]);
            if ($cn) {
                demoInstallerInsertRow($pdo, 'credit_note_items', [
                    'credit_note_id' => $cn,
                    'position' => 1,
                    'description' => 'Gutschrift: ' . $creditLine['name'],
                    'quantity' => $creditQty,
                    'unit' => $creditLine['unit'],
                    'unit_price' => $creditLine['selling_price'],
                    'total_price' => $creditNet,
                ]);
                $creditCount++;
            }
        }

        if ($partialStatus === 'overdue' && $partialId && demoTableExists($pdo, 'reminders')) {
            $fee = 12.0;
            $mah = demoInstallerInsertRow($pdo, 'reminders', [
                'invoice_id' => $partialId,
                'reminder_number' => 'MA-' . $year . '-' . $nr,
                'reminder_level' => 1,
                'reminder_date' => date('Y-m-d', strtotime('-7 days')),
                'due_date' => date('Y-m-d', strtotime('+7 days')),
                'reminder_fee' => $fee,
                'interest_amount' => 0,
                'total_amount' => demoInstallerRound($partialGross + $fee),
                'status' => 'sent',
                'notes' => '1. Mahnung zur Teilrechnung RE-' . $year . '-' . $nr . '1',
            ]);
            if ($mah) {
                $reminderCount++;
                try {
                    $pdo->prepare('UPDATE invoices SET reminder_level = 1, last_reminder_date = ? WHERE id = ?')
                        ->execute([date('Y-m-d', strtotime('-7 days')), $partialId]);
                } catch (Throwable $e) {
                    // optional
                }
            }
        }

        if (in_array($status, ['active', 'completed'], true) && $serviceHours > 0) {
            $left = $serviceHours;
            $day = 0;
            while ($left > 0.001) {
                $chunk = min(4.0, $left);
                $mins = (int) round($chunk * 60);
                $date = date('Y-m-d', strtotime($start . ' +' . $day . ' days'));
                $startT = $date . ' 07:00:00';
                demoInstallerInsertRow($pdo, 'time_tracking', [
                    'project_id' => $projectId,
                    'user_id' => $employeeIds[($day + 2) % count($employeeIds)],
                    'description' => 'Montage / Service: ' . $title,
                    'start_time' => $startT,
                    'end_time' => date('Y-m-d H:i:s', strtotime($startT) + $mins * 60),
                    'duration_minutes' => $mins,
                    'hourly_rate' => $hourly,
                    'billable' => 1,
                ]);
                $left = demoInstallerRound($left - $chunk);
                $day++;
            }
            $timeCost = demoInstallerRound($serviceHours * $hourly);
            try {
                $pdo->prepare('UPDATE projects SET actual_hours = ?, actual_cost = ? WHERE id = ?')
                    ->execute([$serviceHours, $timeCost, $projectId]);
            } catch (Throwable $e) {
                // optional
            }
        }
    }

    return [
        'offers' => $offerIds,
        'orders' => $orderIds,
        'invoices' => $invoiceIds,
        'delivery_notes' => $deliveryCount,
        'credit_notes' => $creditCount,
        'reminders' => $reminderCount,
    ];
}

/** Zusätzliche CRM-Angebote ohne Projekt. */
function demoInstallerOffersExtra(PDO $pdo, array $customers, array $employeeIds, array $articles): array
{
    $extra = [
        ['Notdienst / Therme Störung', 'draft', [['ART-DL-002', 1], ['ART-DL-001', 2]]],
        ['Rahmenvertrag Störungsdienst HV', 'sent', [['ART-DL-004', 4], ['ART-DL-003', 4]]],
        ['Heizkörper-Tausch 6 Stück (abgelehnt)', 'rejected', [['ART-HZ-004', 6], ['ART-DL-001', 8]]],
    ];
    $ids = [];
    foreach ($extra as $i => $row) {
        $cust = $customers[($i + 8) % count($customers)];
        $lines = demoInstallerBuildLines($articles, $row[2]);
        $sum = demoInstallerNetTaxGross($lines);
        $id = demoInstallerInsertRow($pdo, 'offers', [
            'offer_number' => 'AN-' . date('Y') . '-X' . ($i + 1),
            'customer_id' => $cust['id'],
            'user_id' => $employeeIds[$i % count($employeeIds)],
            'title' => $row[0],
            'status' => $row[1],
            'valid_until' => date('Y-m-d', strtotime('+14 days')),
            'subtotal' => $sum['net'],
            'tax_rate' => 20,
            'tax_amount' => $sum['tax'],
            'total_amount' => $sum['gross'],
        ]);
        if (!$id) {
            continue;
        }
        demoInstallerInsertDocItems($pdo, 'offer_items', 'offer_id', $id, $lines);
        $ids[] = $id;
    }
    return $ids;
}

function demoInstallerMaintenance(PDO $pdo, array $customers, array $employeeIds, array $projectIds, array $articles): int
{
    if (!demoTableExists($pdo, 'equipment')) {
        return 0;
    }
    $eq = [
        ['Gas-Brennwertkessel 24 kW', 'Heizung', 'Vaillant', 'ecoTEC plus', 'VT-24-8831'],
        ['Wärmepumpe Luft/Wasser 8 kW', 'Wärmepumpe', 'Wolf', 'CHA-08', 'WF-08-2201'],
        ['Warmwasserspeicher 300 l', 'Speicher', 'Austria Email', 'HT 300', 'AE-300-19'],
        ['Wohnraumlüftung dezentral', 'Lüftung', 'Lunos', 'e²', 'LN-E2-441'],
        ['Zirkulationspumpe Heizung', 'Pumpe', 'Grundfos', 'Alpha2', 'GF-A2-991'],
    ];
    $n = 0;
    foreach ($eq as $i => $e) {
        $install = date('Y-m-d', strtotime('-' . (120 + $i * 40) . ' days'));
        $last = date('Y-m-d', strtotime('-' . (20 + $i * 15) . ' days'));
        $id = demoInstallerTry(
            $pdo,
            'INSERT INTO equipment (customer_id, project_id, name, device_type, manufacturer, model, serial_number, installation_date, location, maintenance_interval_months, last_maintenance_date, next_maintenance_date, status, created_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, "Technikraum / Keller", 12, ?, ?, "active", ?)',
            [
                $customers[$i]['id'], $projectIds[$i] ?? null, $e[0], $e[1], $e[2], $e[3], $e[4],
                $install, $last, date('Y-m-d', strtotime($last . ' +12 months')), $employeeIds[0],
            ]
        );
        if ($id) {
            $n++;
            if (demoTableExists($pdo, 'maintenance_reminders')) {
                $rid = demoInstallerTry(
                    $pdo,
                    'INSERT INTO maintenance_reminders (equipment_id, customer_id, scheduled_date, contact_method, status) VALUES (?, ?, ?, "email", "pending")',
                    [$id, $customers[$i]['id'], date('Y-m-d', strtotime('+14 days'))]
                );
                if ($rid && demoTableExists($pdo, 'reminder_logs')) {
                    demoInstallerTry(
                        $pdo,
                        'INSERT INTO reminder_logs (reminder_id, action, action_by, details) VALUES (?, "created", ?, "Demo-Wartungserinnerung angelegt")',
                        [$rid, $employeeIds[4 % count($employeeIds)]]
                    );
                }
            }
            if (demoTableExists($pdo, 'maintenance_service_logs')) {
                demoInstallerTry(
                    $pdo,
                    'INSERT INTO maintenance_service_logs (equipment_id, customer_id, service_type, performed_at, performed_by, notes, customer_notified, checklist_json)
                     VALUES (?, ?, "routine", ?, ?, "Jahreswartung: Brenner, Abgasweg, Sicherheitsventil, Ausdehnungsgefäß geprüft.", 1, ?)',
                    [
                        $id, $customers[$i]['id'], $last, $employeeIds[4 % count($employeeIds)],
                        json_encode(['Brenner gereinigt', 'Abgaswerte i.O.', 'Kunde eingewiesen'], JSON_UNESCAPED_UNICODE),
                    ]
                );
            }
            if (demoTableExists($pdo, 'svc_contracts') && $i < 3) {
                $cid = demoInstallerTry(
                    $pdo,
                    'INSERT INTO svc_contracts (number, customer_id, equipment_id, title, interval_months, next_due, last_done, annual_fee, status, notes, created_by)
                     VALUES (?, ?, ?, ?, 12, ?, ?, ?, "active", "Jahreswartung SHK", ?)',
                    [
                        'WV-' . date('Y') . '-' . str_pad((string) ($i + 1), 3, '0', STR_PAD_LEFT),
                        $customers[$i]['id'], $id, 'Wartungsvertrag ' . $e[0],
                        date('Y-m-d', strtotime('+40 days')), $last, 189 + $i * 40, $employeeIds[0],
                    ]
                );
                if ($cid && demoTableExists($pdo, 'svc_contract_events')) {
                    demoInstallerTry(
                        $pdo,
                        'INSERT INTO svc_contract_events (contract_id, event_type, event_date, notes, created_by) VALUES (?, "done", ?, "Letzter Jahrescheck", ?)',
                        [$cid, $last, $employeeIds[4 % count($employeeIds)]]
                    );
                }
                if ($cid && demoTableExists($pdo, 'svc_contract_items')) {
                    demoInstallerTry(
                        $pdo,
                        'INSERT INTO svc_contract_items (contract_id, sort_order, description, qty, unit, unit_price) VALUES (?, 10, "Jahreswartung inkl. Kleinteile", 1, "Stk", ?)',
                        [$cid, 189 + $i * 40]
                    );
                    demoInstallerTry(
                        $pdo,
                        'INSERT INTO svc_contract_items (contract_id, sort_order, description, qty, unit, unit_price) VALUES (?, 20, "Notdienst-Priorität 4h", 1, "Jahr", 80)',
                        [$cid]
                    );
                }
            }
        }
    }
    if (demoTableExists($pdo, 'maintenance_contracts')) {
        for ($i = 0; $i < 3; $i++) {
            demoInstallerTry(
                $pdo,
                'INSERT INTO maintenance_contracts (customer_id, title, start_date, end_date, visits_per_year, amount_net, billing_interval, status, next_billing_date)
                 VALUES (?, "SHK-Wartungsvertrag Premium", ?, ?, 2, ?, "yearly", "active", ?)',
                [
                    $customers[$i + 2]['id'], date('Y-01-01'), date('Y-12-31'),
                    380 + $i * 80, date('Y-m-d', strtotime('+30 days')),
                ]
            );
        }
    }
    return $n;
}

function demoInstallerPurchasing(PDO $pdo, array $supplierIds, array $projectIds, array $employeeIds, array $articles): int
{
    if ($supplierIds === [] || $articles === []) {
        return 0;
    }
    $n = 0;
    $byId = [];
    foreach ($articles as $art) {
        $byId[(int) $art['id']] = $art;
    }
    $goods = array_values(array_filter($articles, static fn($a) => empty($a['is_service'])));
    foreach ($projectIds as $i => $projectId) {
        $project = $pdo->query('SELECT status, start_date FROM projects WHERE id = ' . (int) $projectId)->fetch(PDO::FETCH_ASSOC) ?: [];
        $status = (string) ($project['status'] ?? 'active');
        $orderId = (int) $pdo->query('SELECT id FROM orders WHERE project_id = ' . (int) $projectId . ' ORDER BY id ASC LIMIT 1')->fetchColumn();
        $poLines = [];
        if ($orderId > 0 && demoTableExists($pdo, 'order_items')) {
            $items = $pdo->query('SELECT article_id, description, quantity, unit FROM order_items WHERE order_id = ' . $orderId)->fetchAll(PDO::FETCH_ASSOC);
            foreach ($items as $item) {
                $art = $byId[(int) ($item['article_id'] ?? 0)] ?? null;
                if (!$art) {
                    foreach ($articles as $candidate) {
                        if (($candidate['name'] ?? '') === ($item['description'] ?? '')) {
                            $art = $candidate;
                            break;
                        }
                    }
                }
                if (!$art || !empty($art['is_service']) || (float) ($art['purchase_price'] ?? 0) <= 0) {
                    continue;
                }
                $qty = (float) $item['quantity'];
                $ek = (float) $art['purchase_price'];
                $poLines[] = [
                    'id' => $art['id'],
                    'name' => $art['name'],
                    'qty' => $qty,
                    'unit' => $art['unit'],
                    'selling_price' => $ek,
                    'line' => demoInstallerRound($qty * $ek),
                    'is_service' => 0,
                ];
            }
        }
        if ($poLines === []) {
            continue;
        }
        $sum = demoInstallerNetTaxGross($poLines);
        $od = date('Y-m-d', strtotime(($project['start_date'] ?? 'now') . ' -2 days'));
        $poStatus = $status === 'planning' ? 'draft' : ($status === 'completed' ? 'received' : 'confirmed');
        $id = demoInstallerInsertRow($pdo, 'purchase_orders', [
            'order_number' => 'BE-' . date('Y') . '-' . str_pad((string) ($i + 1), 4, '0', STR_PAD_LEFT),
            'supplier_id' => $supplierIds[$i % count($supplierIds)],
            'project_id' => $projectId,
            'status' => $poStatus,
            'order_date' => $od,
            'expected_delivery' => date('Y-m-d', strtotime($od . ' +10 days')),
            'subtotal' => $sum['net'],
            'tax_rate' => 20,
            'tax_amount' => $sum['tax'],
            'total_amount' => $sum['gross'],
            'user_id' => $employeeIds[1] ?? $employeeIds[0],
        ]);
        if (!$id) {
            continue;
        }
        $n++;
        demoInstallerInsertDocItems($pdo, 'purchase_order_items', 'order_id', $id, $poLines);
        if (demoTableExists($pdo, 'disp_rules') && $i < 4 && isset($poLines[0])) {
            demoInstallerTry(
                $pdo,
                'INSERT IGNORE INTO disp_rules (article_id, min_qty, max_qty, reorder_qty, lead_time_days, is_active, notes, created_by)
                 VALUES (?, 5, 40, 15, 7, 1, "Mindestbestand Installateur-Lager", ?)',
                [$poLines[0]['id'], $employeeIds[1] ?? $employeeIds[0]]
            );
        }
    }
    if (demoTableExists($pdo, 'stock_movements')) {
        foreach (array_slice($goods, 0, 8) as $art) {
            demoInstallerTry(
                $pdo,
                'INSERT INTO stock_movements (article_id, movement_type, quantity, old_stock, new_stock, reference_type, user_id, notes)
                 VALUES (?, "in", 5, 10, 15, "purchase_order", ?, "Wareneingang Demo SHK")',
                [$art['id'], $employeeIds[0]]
            );
        }
    }
    if (demoTableExists($pdo, 'disp_runs') && $goods !== []) {
        $run = demoInstallerTry(
            $pdo,
            'INSERT INTO disp_runs (created_by, suggestion_count, notes) VALUES (?, 3, "Dispolauf Rohre & Fittinge")',
            [$employeeIds[1]]
        );
        if ($run && demoTableExists($pdo, 'disp_suggestions')) {
            foreach (array_slice($goods, 0, 3) as $art) {
                demoInstallerTry(
                    $pdo,
                    'INSERT INTO disp_suggestions (run_id, article_id, suggested_qty, status) VALUES (?, ?, 15, "open")',
                    [$run, $art['id']]
                );
            }
        }
    }
    return $n;
}

/** @return array{cashbook:int,expenses:int} */
function demoInstallerFinance(PDO $pdo, array $projectIds, array $employeeIds): array
{
    $cash = 0;
    $expCount = 0;
    if (demoTableExists($pdo, 'cashbook')) {
        $bal = 850.0;
        $entries = [
            ['expense', 'Kleinmaterial Baumarkt', 38.4, 'Material'],
            ['expense', 'Diesel Kundendienst', 72.1, 'Fahrzeug'],
            ['income', 'Bar: Notdienst Dichtung', 149.0, 'Service'],
            ['expense', 'Parken Baustelle Wien', 14.0, 'Reise'],
            ['income', 'Baranzahlung Armatur', 80.0, 'Verkauf'],
        ];
        foreach ($entries as $i => $e) {
            $open = $bal;
            $bal = $e[0] === 'income' ? $bal + $e[2] : $bal - $e[2];
            if (demoInstallerTry(
                $pdo,
                'INSERT INTO cashbook (booking_number, date, description, type, amount, opening_balance, closing_balance, category, user_id)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                ['KB-' . date('Y') . str_pad((string) ($i + 1), 4, '0', STR_PAD_LEFT), date('Y-m-d', strtotime('-' . ($i + 1) * 2 . ' days')), $e[1], $e[0], $e[2], $open, $bal, $e[3], $employeeIds[0]]
            )) {
                $cash++;
            }
        }
    }
    if (demoTableExists($pdo, 'expense_categories')) {
        foreach (['Fahrzeug', 'Werkzeug', 'Versicherung', 'Fortbildung', 'Werbung', 'Kleinmaterial'] as $catName) {
            demoInstallerTry($pdo, 'INSERT IGNORE INTO expense_categories (name, description, is_active) VALUES (?, "Installateur-Betrieb", 1)', [$catName]);
        }
    }
    $monthStart = strtotime(date('Y-m-01'));
    $monthSpan = max(0, (int) ((strtotime(date('Y-m-d')) - $monthStart) / 86400));
    $seq = 1;
    foreach ($projectIds as $i => $projectId) {
        $project = $pdo->query('SELECT name, status FROM projects WHERE id = ' . (int) $projectId)->fetch(PDO::FETCH_ASSOC) ?: [];
        $status = (string) ($project['status'] ?? 'active');
        $expStatus = in_array($status, ['active', 'completed', 'on_hold'], true) ? 'approved' : 'draft';
        $rows = [
            ['Fahrzeug', 'Diesel / Anfahrt ' . ($project['name'] ?? 'Baustelle'), demoInstallerRound(48.0 + $i * 6), 'OMV St. Pölten', 'bank_transfer'],
            ['Kleinmaterial', 'Dichtmittel / Schellen ' . ($project['name'] ?? 'Baustelle'), demoInstallerRound(32.5 + $i * 4), 'Lagerhaus St. Pölten', 'cash'],
        ];
        foreach ($rows as $r) {
            $amt = $r[2];
            $tax = demoInstallerRound($amt * 0.2);
            $dayOffset = $monthSpan > 0 ? (($seq - 1) % ($monthSpan + 1)) : 0;
            $id = demoInstallerInsertRow($pdo, 'expenses', [
                'expense_number' => 'AUS-' . date('Y') . str_pad((string) $seq, 4, '0', STR_PAD_LEFT),
                'project_id' => $projectId,
                'category' => $r[0],
                'description' => $r[1],
                'amount' => $amt,
                'tax_rate' => 20,
                'tax_amount' => $tax,
                'total_amount' => demoInstallerRound($amt + $tax),
                'expense_date' => date('Y-m-d', strtotime(date('Y-m-01') . ' +' . $dayOffset . ' days')),
                'supplier_name' => $r[3],
                'receipt_number' => 'BE-' . str_pad((string) (1200 + $seq), 5, '0', STR_PAD_LEFT),
                'payment_method' => $r[4],
                'status' => $expStatus,
                'user_id' => $employeeIds[0],
            ]);
            if ($id) {
                $expCount++;
            }
            $seq++;
        }
    }
    foreach ([
        ['Versicherung', 'Haftpflicht Quartal SHK', 312.00, 'UNIQA', 'approved', 'bank_transfer'],
        ['Werbung', 'Google Anzeige Notdienst', 79.00, 'Google Ads', 'booked', 'bank_transfer'],
        ['Büromaterial', 'Toner und Ordner Büro', 42.80, 'Office Discount', 'booked', 'cash'],
    ] as $r) {
        $amt = $r[2];
        $tax = demoInstallerRound($amt * 0.2);
        $id = demoInstallerInsertRow($pdo, 'expenses', [
            'expense_number' => 'AUS-' . date('Y') . str_pad((string) $seq, 4, '0', STR_PAD_LEFT),
            'project_id' => null,
            'category' => $r[0],
            'description' => $r[1],
            'amount' => $amt,
            'tax_rate' => 20,
            'tax_amount' => $tax,
            'total_amount' => demoInstallerRound($amt + $tax),
            'expense_date' => date('Y-m-d', strtotime(date('Y-m-01') . ' +' . min($monthSpan, 2) . ' days')),
            'supplier_name' => $r[3],
            'status' => $r[4],
            'payment_method' => $r[5],
            'user_id' => $employeeIds[0],
        ]);
        if ($id) {
            $expCount++;
        }
        $seq++;
    }
    demoInstallerRefreshProjectCosts($pdo, $projectIds);
    return ['cashbook' => $cash, 'expenses' => $expCount];
}

function demoInstallerRefreshProjectCosts(PDO $pdo, array $projectIds): void
{
    foreach ($projectIds as $projectId) {
        $pid = (int) $projectId;
        $material = 0.0;
        $time = 0.0;
        $exp = 0.0;
        try {
            $material = (float) $pdo->query("SELECT COALESCE(SUM(total_amount),0) FROM purchase_orders WHERE project_id = {$pid} AND status NOT IN ('draft','cancelled')")->fetchColumn();
        } catch (Throwable $e) {
        }
        try {
            $time = (float) $pdo->query("SELECT COALESCE(SUM((duration_minutes / 60) * hourly_rate),0) FROM time_tracking WHERE project_id = {$pid} AND billable = 1")->fetchColumn();
        } catch (Throwable $e) {
        }
        try {
            $exp = (float) $pdo->query("SELECT COALESCE(SUM(total_amount),0) FROM expenses WHERE project_id = {$pid} AND status = 'approved'")->fetchColumn();
        } catch (Throwable $e) {
        }
        $hours = 0.0;
        try {
            $hours = (float) $pdo->query("SELECT COALESCE(SUM(duration_minutes),0) / 60 FROM time_tracking WHERE project_id = {$pid}")->fetchColumn();
        } catch (Throwable $e) {
        }
        try {
            $pdo->prepare('UPDATE projects SET actual_cost = ?, actual_hours = ? WHERE id = ?')
                ->execute([demoInstallerRound($material + $time + $exp), demoInstallerRound($hours), $pid]);
        } catch (Throwable $e) {
            // optional
        }
    }
}

function demoInstallerWarehouses(PDO $pdo, array $articles, array $employeeIds): int
{
    if (!demoTableExists($pdo, 'wh_locations')) {
        return 0;
    }
    $w1 = demoInstallerTry($pdo, 'INSERT INTO wh_locations (code, name, address, is_active, is_default) VALUES ("NOE", "Hauptlager St. Pölten", "Industriepark 14, 3100 St. Pölten", 1, 1)');
    $w2 = demoInstallerTry($pdo, 'INSERT INTO wh_locations (code, name, address, is_active, is_default) VALUES ("WIE", "Servicefahrzeug Wien", "Einsatzlager / Sprinter", 1, 0)');
    if (!$w1 || !$w2) {
        return 0;
    }
    $goods = array_values(array_filter($articles, static fn($a) => empty($a['is_service'])));
    foreach (array_slice($goods, 0, 10) as $i => $art) {
        demoInstallerTry($pdo, 'INSERT IGNORE INTO wh_stock (warehouse_id, article_id, qty) VALUES (?, ?, ?)', [$w1, $art['id'], 8 + $i]);
        if ($i < 4) {
            demoInstallerTry($pdo, 'INSERT IGNORE INTO wh_stock (warehouse_id, article_id, qty) VALUES (?, ?, ?)', [$w2, $art['id'], 2]);
        }
    }
    $tr = demoInstallerTry(
        $pdo,
        'INSERT INTO wh_transfers (number, from_warehouse_id, to_warehouse_id, status, notes, created_by, posted_by, posted_at)
         VALUES (?, ?, ?, "posted", "Beladung Kundendienst", ?, ?, NOW())',
        ['UML-' . date('Y') . '-001', $w1, $w2, $employeeIds[1], $employeeIds[1]]
    );
    if ($tr && $goods !== []) {
        demoInstallerTry($pdo, 'INSERT INTO wh_transfer_lines (transfer_id, article_id, quantity) VALUES (?, ?, 2)', [$tr, $goods[0]['id']]);
    }
    return 2;
}

function demoInstallerBoms(PDO $pdo, array $articles, array $employeeIds): int
{
    if (!demoTableExists($pdo, 'bom_headers')) {
        return 0;
    }
    $set = null;
    $parts = [];
    foreach ($articles as $a) {
        if (str_contains($a['name'], 'Bad-Komplettset')) {
            $set = $a;
        }
        if (preg_match('/Waschtisch|Duscharmatur|WC-Set|Duschwanne/i', $a['name'])) {
            $parts[] = $a;
        }
    }
    if (!$set || $parts === []) {
        return 0;
    }
    $bom = demoInstallerTry(
        $pdo,
        'INSERT INTO bom_headers (article_id, name, notes, is_active, explode_on_docs, created_by) VALUES (?, "Bad-Komplettset Standard", "Set aus Armaturen und Sanitärobjekten", 1, 1, ?)',
        [$set['id'], $employeeIds[0]]
    );
    if (!$bom) {
        return 0;
    }
    foreach (array_slice($parts, 0, 4) as $i => $p) {
        demoInstallerTry($pdo, 'INSERT INTO bom_components (bom_id, component_article_id, quantity, unit, sort_order) VALUES (?, ?, 1, ?, ?)', [$bom, $p['id'], $p['unit'], ($i + 1) * 10]);
    }
    return 1;
}

function demoInstallerPriceLists(PDO $pdo, array $customerIds, array $articles, array $employeeIds): int
{
    if (!demoTableExists($pdo, 'cpl_lists') || $customerIds === []) {
        return 0;
    }
    $id = demoInstallerTry(
        $pdo,
        'INSERT INTO cpl_lists (name, customer_id, valid_from, valid_to, is_active, notes, created_by)
         VALUES ("Konditionen Hausverwaltung West", ?, ?, ?, 1, "Rahmenvertrag -8 %", ?)',
        [$customerIds[4] ?? $customerIds[0], date('Y-01-01'), date('Y-12-31'), $employeeIds[0]]
    );
    if (!$id) {
        return 0;
    }
    foreach (array_slice($articles, 0, 6) as $art) {
        demoInstallerTry($pdo, 'INSERT INTO cpl_items (list_id, article_id, price, min_qty) VALUES (?, ?, ?, 1)', [$id, $art['id'], round($art['selling_price'] * 0.92, 2)]);
    }
    if (demoTableExists($pdo, 'customer_article_prices')) {
        $b2b = $customerIds[1] ?? $customerIds[0];
        foreach (array_slice($articles, 0, 5) as $art) {
            demoInstallerTry(
                $pdo,
                'INSERT IGNORE INTO customer_article_prices (customer_id, article_id, unit_price, note, valid_from, valid_to)
                 VALUES (?, ?, ?, "Rahmenpreis Wohnbau / HV", ?, ?)',
                [$b2b, $art['id'], round($art['selling_price'] * 0.9, 2), date('Y-01-01'), date('Y-12-31')]
            );
        }
    }
    return 1;
}

function demoInstallerBatches(PDO $pdo, array $articles, array $employeeIds): int
{
    if (!demoTableExists($pdo, 'batch_records')) {
        return 0;
    }
    $n = 0;
    foreach ($articles as $art) {
        if (!preg_match('/Rohr|Fitting|Dicht/i', $art['name'])) {
            continue;
        }
        demoInstallerTry($pdo, 'INSERT IGNORE INTO batch_article_settings (article_id, track_batch, track_serial) VALUES (?, 1, 0)', [$art['id']]);
        $bid = demoInstallerTry(
            $pdo,
            'INSERT INTO batch_records (article_id, batch_number, qty, received_at, expires_at, warehouse_hint, notes, created_by)
             VALUES (?, ?, 40, ?, ?, "Hauptlager NÖ", "Wareneingang Großhandel", ?)',
            [$art['id'], 'CH-' . date('ym') . '-' . $art['id'], date('Y-m-d', strtotime('-10 days')), date('Y-m-d', strtotime('+3 years')), $employeeIds[0]]
        );
        if ($bid) {
            $n++;
            demoInstallerTry($pdo, 'INSERT INTO batch_movements (batch_id, movement_type, qty, ref_type, note, created_by) VALUES (?, "we", 40, "purchase_order", "WE Demo", ?)', [$bid, $employeeIds[0]]);
        }
        if ($n >= 4) {
            break;
        }
    }
    return $n;
}

function demoInstallerInventory(PDO $pdo, array $articles, array $employeeIds): int
{
    if (!demoTableExists($pdo, 'inventory_sessions')) {
        return 0;
    }
    $sid = demoInstallerTry(
        $pdo,
        'INSERT INTO inventory_sessions (number, name, type, status, stock_date, notes, created_by, started_at)
         VALUES (?, "Teilinventur Rohre & Fittinge", "partial", "running", ?, "Demo-Inventur SHK-Lager", ?, NOW())',
        ['INV-' . date('Y') . '-001', date('Y-m-d'), $employeeIds[1]]
    );
    if (!$sid) {
        return 0;
    }
    $n = 0;
    foreach (array_slice($articles, 0, 8) as $art) {
        if (!empty($art['is_service'])) {
            continue;
        }
        $exp = 10.0;
        $cnt = $exp + (($n % 2 === 0) ? 1 : -1);
        if (demoInstallerTry(
            $pdo,
            'INSERT INTO inventory_lines (session_id, article_id, article_number, article_name, expected_qty, counted_qty, is_counted, difference, counted_by, counted_at)
             VALUES (?, ?, ?, ?, ?, ?, 1, ?, ?, NOW())',
            [$sid, $art['id'], 'ART', $art['name'], $exp, $cnt, $cnt - $exp, $employeeIds[2]]
        )) {
            $n++;
        }
    }
    return $n > 0 ? 1 : 0;
}

function demoInstallerPos(PDO $pdo, array $customerIds, array $employeeIds, array $articles): int
{
    if (!demoTableExists($pdo, 'pos_receipts')) {
        return 0;
    }
    demoInstallerTry(
        $pdo,
        'INSERT INTO pos_cash_sessions (user_id, opened_at, opening_balance, status, notes) VALUES (?, ?, 200, "open", "Theke / Ersatzteile")',
        [$employeeIds[1], date('Y-m-d 07:30:00')]
    );
    if (demoTableExists($pdo, 'pos_vouchers')) {
        demoInstallerTry(
            $pdo,
            'INSERT INTO pos_vouchers (code, title, initial_amount, balance, status, customer_id, expires_at, notes, created_by)
             VALUES ("SHK-DEMO-50", "Kundengeschenk Armatur", 50, 50, "active", ?, ?, "Theke / Ersatzteilgutschein", ?)',
            [$customerIds[0] ?? null, date('Y-12-31'), $employeeIds[1]]
        );
    }
    $n = 0;
    for ($i = 0; $i < 4; $i++) {
        $art = $articles[$i];
        $rid = demoInstallerTry(
            $pdo,
            'INSERT INTO pos_receipts (receipt_number, receipt_type, total_gross, payment_method, customer_id, user_id, status, test_mode)
             VALUES (?, "sale", ?, "cash", ?, ?, "completed", 1)',
            ['BON-' . date('Ymd') . '-' . ($i + 1), $art['selling_price'] * 1.2, $customerIds[$i] ?? null, $employeeIds[1]]
        );
        if (!$rid) {
            continue;
        }
        $n++;
        demoInstallerTry(
            $pdo,
            'INSERT INTO pos_receipt_items (receipt_id, article_id, description, quantity, unit_price, tax_rate, line_total)
             VALUES (?, ?, ?, 1, ?, 20, ?)',
            [$rid, $art['id'], $art['name'], $art['selling_price'], $art['selling_price'] * 1.2]
        );
    }
    return $n;
}

function demoInstallerEnsureMailTables(PDO $pdo): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS erp_mail_messages (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NULL,
        folder VARCHAR(30) NOT NULL DEFAULT 'inbox',
        direction ENUM('inbound','outbound') NOT NULL DEFAULT 'outbound',
        message_uid VARCHAR(120) NULL,
        from_email VARCHAR(255) NOT NULL,
        from_name VARCHAR(255) NULL,
        to_emails TEXT NOT NULL,
        cc_emails TEXT NULL,
        bcc_emails TEXT NULL,
        subject VARCHAR(500) NOT NULL DEFAULT '',
        body_html MEDIUMTEXT NULL,
        body_text MEDIUMTEXT NULL,
        is_read TINYINT(1) NOT NULL DEFAULT 0,
        customer_id INT NULL,
        document_type VARCHAR(40) NULL,
        document_id INT NULL,
        document_number VARCHAR(80) NULL,
        sent_at DATETIME NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("CREATE TABLE IF NOT EXISTS erp_mail_attachments (
        id INT AUTO_INCREMENT PRIMARY KEY,
        message_id INT NOT NULL,
        filename VARCHAR(255) NOT NULL,
        mime_type VARCHAR(120) NOT NULL DEFAULT 'application/octet-stream',
        file_size INT NOT NULL DEFAULT 0,
        storage_path VARCHAR(500) NOT NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

function demoInstallerMail(PDO $pdo, array $customers, array $employeeIds, array $invoiceIds): int
{
    demoInstallerEnsureMailTables($pdo);
    if (!demoTableExists($pdo, 'erp_mail_messages')) {
        return 0;
    }
    $demoUserId = 0;
    try {
        $demoUserId = (int) $pdo->query("SELECT id FROM users WHERE username = 'demo' LIMIT 1")->fetchColumn();
    } catch (Throwable $e) {
        $demoUserId = 0;
    }
    $n = 0;
    $mails = [
        ['inbox', 'inbound', 'Franz Berger', 'franz.berger@email.at', 'office@haustechnik-wagner.at', 'Termin Wärmepumpe', 'Guten Tag, bitte um Angebot inkl. Förderung für eine Luftwärmepumpe.', 0, 'invoice'],
        ['inbox', 'inbound', 'Hausverwaltung West', 'office@hv-west.at', 'office@haustechnik-wagner.at', 'Störung Therme Stiege 3', 'Kein Warmwasser seit heute früh. Bitte Notdienst.', 0, null],
        ['inbox', 'inbound', 'UNIQA Schaden', 'schaeden@uniqa.at', 'office@haustechnik-wagner.at', 'Schaden UNQ-2026-88421 Estrichtrocknung', 'Bitte Trocknungsprotokoll und Rechnung übermitteln.', 0, null],
        ['sent', 'outbound', 'Haustechnik Wagner', 'office@haustechnik-wagner.at', 'k.hofer@wohnbau-donau.at', 'Angebot Badsanierung Block A', 'Anbei unser Angebot zur Badsanierung der ersten Etappe.', 1, 'invoice'],
        ['sent', 'outbound', 'Haustechnik Wagner', 'office@haustechnik-wagner.at', 'franz.berger@email.at', 'Angebot Wärmepumpe 8 kW', 'Vielen Dank für Ihre Anfrage. Das Angebot finden Sie im Anhang.', 1, 'invoice'],
        ['sent', 'outbound', 'Haustechnik Wagner', 'office@haustechnik-wagner.at', 'office@hv-west.at', 'Rechnung Montage / Störungsdienst', 'Die Rechnung zur ersten Etappe ist im Anhang.', 1, 'invoice'],
        ['drafts', 'outbound', 'Haustechnik Wagner', 'office@haustechnik-wagner.at', 'praxis@dr-lang.at', 'Entwurf: Lüftung Ordination', 'Sehr geehrte Frau Dr. Lang, anbei unser Entwurf zur Wohnraumlüftung.', 1, null],
    ];
    foreach ($mails as $i => $m) {
        $cust = $customers[$i % count($customers)];
        $invId = ($m[8] === 'invoice' && $invoiceIds !== []) ? ($invoiceIds[$i % count($invoiceIds)] ?? null) : null;
        $html = '<p>' . htmlspecialchars($m[6], ENT_QUOTES, 'UTF-8') . '</p><p>Mit freundlichen Grüßen<br>Haustechnik Wagner GmbH</p>';
        $id = demoInstallerTry(
            $pdo,
            'INSERT INTO erp_mail_messages (user_id, folder, direction, from_email, from_name, to_emails, subject, body_text, body_html, is_read, customer_id, document_type, document_id, sent_at)
             VALUES (NULL, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $m[0], $m[1], $m[3], $m[2], $m[4], $m[5], $m[6], $html, $m[7],
                $cust['id'], $m[8], $invId,
                $m[0] === 'drafts' ? null : date('Y-m-d H:i:s', strtotime('-' . ($i + 1) . ' hours')),
            ]
        );
        if ($id === null) {
            $id = demoInstallerTry(
                $pdo,
                'INSERT INTO erp_mail_messages (user_id, folder, direction, from_email, from_name, to_emails, subject, body_text, is_read, customer_id, sent_at)
                 VALUES (NULL, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    $m[0], $m[1], $m[3], $m[2], $m[4], $m[5], $m[6], $m[7], $cust['id'],
                    date('Y-m-d H:i:s', strtotime('-' . ($i + 1) . ' hours')),
                ]
            );
        }
        if ($id) {
            $n++;
        }
    }
    if ($demoUserId > 0) {
        demoInstallerTry(
            $pdo,
            'INSERT INTO erp_mail_messages (user_id, folder, direction, from_email, from_name, to_emails, subject, body_text, is_read, sent_at)
             VALUES (?, "inbox", "inbound", "office@haustechnik-wagner.at", "Disposition", "demo@crm.local", "Willkommen Demo-Postfach", "Diese Nachricht liegt im Demo-Konto.", 0, NOW())',
            [$demoUserId]
        );
    }
    unset($employeeIds);
    return $n;
}

function demoInstallerDatev(PDO $pdo, array $employeeIds, array $invoiceIds = []): int
{
    if (!demoTableExists($pdo, 'datev_exports')) {
        return 0;
    }
    if (demoTableExists($pdo, 'datev_settings')) {
        $settings = [
            'consultant_number' => '12345',
            'client_number' => '67890',
            'account_length' => '4',
            'revenue_account' => '4000',
            'receivable_account' => '2000',
        ];
        foreach ($settings as $k => $v) {
            demoInstallerTry($pdo, 'INSERT IGNORE INTO datev_settings (setting_key, setting_value) VALUES (?, ?)', [$k, $v]);
        }
    }
    $id = demoInstallerTry(
        $pdo,
        'INSERT INTO datev_exports (number, doc_type, date_from, date_to, filename, row_count, status, notes, created_by)
         VALUES (?, "invoice", ?, ?, "EXTF_Rechnungen_Demo.csv", ?, "done", "Demo-Export Installateur", ?)',
        ['DATEV-' . date('Ym') . '-01', date('Y-m-01'), date('Y-m-d'), max(1, count($invoiceIds)), $employeeIds[0]]
    );
    if ($id && demoTableExists($pdo, 'datev_export_items')) {
        foreach (array_slice($invoiceIds, 0, 6) as $invId) {
            $row = $pdo->query('SELECT invoice_number, total_amount, invoice_date, tax_rate FROM invoices WHERE id = ' . (int) $invId)->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                continue;
            }
            demoInstallerTry(
                $pdo,
                'INSERT INTO datev_export_items (export_id, source_type, source_id, account_no, contra_account, amount, tax_rate, ref_number, beleg_date)
                 VALUES (?, "invoice", ?, "4000", "2000", ?, ?, ?, ?)',
                [$id, $invId, $row['total_amount'], $row['tax_rate'], $row['invoice_number'], $row['invoice_date']]
            );
        }
    }
    return $id ? 1 : 0;
}

function demoInstallerFieldPro(PDO $pdo, array $customers, array $employeeIds, array $projectIds, array $articles): int
{
    if (!demoTableExists($pdo, 'field_pro_jobs')) {
        return 0;
    }
    if (demoTableExists($pdo, 'field_pro_checklist_templates')) {
        $exists = (int) $pdo->query("SELECT COUNT(*) FROM field_pro_checklist_templates WHERE name = 'Heizkessel-Wartung SHK'")->fetchColumn();
        if ($exists === 0) {
            demoInstallerTry(
                $pdo,
                'INSERT INTO field_pro_checklist_templates (name, job_type, device_type, items_json, is_active) VALUES (?, "wartung", "Heizung", ?, 1)',
                [
                    'Heizkessel-Wartung SHK',
                    json_encode([
                        'Absperrung / Sicherheit',
                        'Brenner und Wärmetauscher reinigen',
                        'Abgaswerte messen',
                        'Sicherheitsventil / MAG prüfen',
                        'Kunde einweisen / nächster Termin',
                    ], JSON_UNESCAPED_UNICODE),
                ]
            );
        }
    }
    $n = 0;
    $jobs = [
        ['Therme entlüften / nachfüllen', 'stoerung', 'done', 'high'],
        ['WP Inbetriebnahme', 'montage', 'planned', 'normal'],
        ['Bad Armatur tauschen', 'montage', 'in_progress', 'normal'],
        ['Rohrbruch abdichten', 'stoerung', 'planned', 'high'],
        ['Jahreswartung Gas-Brennwert', 'wartung', 'planned', 'normal'],
    ];
    foreach ($jobs as $i => $job) {
        $cust = $customers[$i % count($customers)];
        $jid = demoInstallerTry(
            $pdo,
            'INSERT INTO field_pro_jobs (job_number, project_id, customer_id, assigned_user_id, title, job_type, priority, require_signature, require_photo, material_booking_pro, status, scheduled_date, scheduled_time, address_street, address_zip, address_city, office_notes, created_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, 1, 1, 1, ?, ?, "08:00", ?, ?, ?, "Material laut Montageauftrag mitnehmen.", ?)',
            [
                'AD-' . date('Y') . '-' . str_pad((string) ($i + 1), 5, '0', STR_PAD_LEFT),
                $projectIds[$i % count($projectIds)] ?? null, $cust['id'], $employeeIds[($i + 2) % count($employeeIds)],
                $job[0], $job[1], $job[3], $job[2],
                date('Y-m-d', strtotime(($i < 2 ? '-' : '+') . abs(2 - $i) . ' days')),
                $cust['street'], $cust['zip'], $cust['city'], $employeeIds[0],
            ]
        );
        if (!$jid) {
            $jid = demoInstallerTry(
                $pdo,
                'INSERT INTO field_pro_jobs (project_id, customer_id, title, require_signature, require_photo, material_booking_pro, status, created_by)
                 VALUES (?, ?, ?, 1, 1, 1, ?, ?)',
                [$projectIds[$i % count($projectIds)] ?? null, $cust['id'], $job[0], $job[2] === 'done' ? 'done' : 'open', $employeeIds[0]]
            );
        }
        if (!$jid) {
            continue;
        }
        $n++;
        demoInstallerTry(
            $pdo,
            'INSERT INTO field_pro_materials (job_id, article_id, qty, note, created_by) VALUES (?, ?, 1, "Verbaut vor Ort", ?)',
            [$jid, $articles[$i % count($articles)]['id'], $employeeIds[2]]
        );
        if (demoTableExists($pdo, 'field_pro_time_entries')) {
            demoInstallerTry(
                $pdo,
                'INSERT INTO field_pro_time_entries (job_id, user_id, entry_type, started_at, ended_at, minutes, notes) VALUES (?, ?, "arbeit", ?, ?, 90, "Einsatz Demo")',
                [$jid, $employeeIds[2], date('Y-m-d 08:00:00'), date('Y-m-d 09:30:00')]
            );
        }
        if (demoTableExists($pdo, 'field_pro_checklist_items')) {
            foreach (['Sicherheit geprüft', 'Funktionstest', 'Kunde informiert'] as $ord => $label) {
                demoInstallerTry(
                    $pdo,
                    'INSERT INTO field_pro_checklist_items (job_id, sort_order, label, is_done, done_at) VALUES (?, ?, ?, ?, ?)',
                    [$jid, ($ord + 1) * 10, $label, $job[2] === 'done' ? 1 : 0, $job[2] === 'done' ? date('Y-m-d H:i:s') : null]
                );
            }
        }
        if ($job[2] === 'done' && demoTableExists($pdo, 'field_pro_signatures')) {
            demoInstallerTry(
                $pdo,
                'INSERT INTO field_pro_signatures (job_id, signer_name, signature_data, created_by) VALUES (?, ?, "data:image/png;base64,iVBORw0KGgo=", ?)',
                [$jid, $cust['name'], $employeeIds[2]]
            );
        }
    }
    return $n;
}

function demoInstallerWebsite(PDO $pdo, array $customers = [], array $employeeIds = []): int
{
    if (!demoTableExists($pdo, 'website_pages')) {
        return 0;
    }
    $pages = [
        ['home', 'Start', 'home', 'Heizung, Sanitär und Lüftung aus einer Hand – für Haus, Wohnung und Betrieb.', '<h1>Haustechnik Wagner</h1><p>Installateur-Meisterbetrieb in St. Pölten: Wärmepumpe, Badsanierung, Wartung und Notdienst.</p>'],
        ['leistungen', 'Leistungen', 'standard', 'Wärmepumpe, Heizung, Bad, Lüftung, Wartung.', '<h2>Leistungen</h2><ul><li>Wärmepumpe &amp; Heizungstausch</li><li>Badsanierung</li><li>Rohrinstallation</li><li>Wartung &amp; Notdienst</li></ul>'],
        ['kontakt', 'Kontakt', 'contact', 'Jetzt Termin anfragen.', '<h2>Kontakt</h2><p>Industriepark 14, 3100 St. Pölten<br>+43 2742 555 120<br>office@haustechnik-wagner.at</p>'],
    ];
    $n = 0;
    $pageIds = [];
    foreach ($pages as $i => $p) {
        $id = demoInstallerTry(
            $pdo,
            'INSERT INTO website_pages (title, slug, excerpt, content_html, page_type, status, meta_title, meta_description, show_contact_form, sort_order)
             VALUES (?, ?, ?, ?, ?, "published", ?, ?, ?, ?)',
            [$p[1], $p[0], $p[3], $p[4], $p[2], $p[1] . ' | Haustechnik Wagner', $p[3], $p[2] === 'contact' ? 1 : 0, $i * 10]
        );
        if ($id) {
            $pageIds[$p[0]] = $id;
            $n++;
        }
    }
    if (demoTableExists($pdo, 'website_menus') && demoTableExists($pdo, 'website_menu_items')) {
        $menuId = (int) $pdo->query("SELECT id FROM website_menus WHERE slug = 'main' LIMIT 1")->fetchColumn();
        if ($menuId <= 0) {
            $menuId = (int) demoInstallerTry($pdo, 'INSERT INTO website_menus (slug, title) VALUES ("main", "Hauptmenü")');
        }
        if ($menuId > 0) {
            $sort = 0;
            foreach ($pageIds as $slug => $pid) {
                demoInstallerTry(
                    $pdo,
                    'INSERT INTO website_menu_items (menu_id, label, link_type, page_id, sort_order, is_active) VALUES (?, ?, "page", ?, ?, 1)',
                    [$menuId, $pages[$sort / 10][1] ?? $slug, $pid, $sort]
                );
                $sort += 10;
            }
        }
    }
    $formId = 0;
    if (demoTableExists($pdo, 'website_forms')) {
        $fields = json_encode([
            ['name' => 'name', 'label' => 'Name', 'type' => 'text', 'required' => true],
            ['name' => 'phone', 'label' => 'Telefon', 'type' => 'tel', 'required' => true],
            ['name' => 'message', 'label' => 'Anliegen', 'type' => 'textarea', 'required' => true],
        ], JSON_UNESCAPED_UNICODE);
        $formId = (int) demoInstallerTry(
            $pdo,
            'INSERT INTO website_forms (slug, title, fields_json, success_message, notify_email, create_customer, is_active)
             VALUES ("termin", "Terminanfrage", ?, "Danke, wir rufen Sie zurück.", "office@haustechnik-wagner.at", 1, 1)',
            [$fields]
        );
        if ($formId <= 0) {
            $formId = (int) $pdo->query("SELECT id FROM website_forms WHERE slug = 'termin' LIMIT 1")->fetchColumn();
        }
    }
    if ($formId > 0 && demoTableExists($pdo, 'website_form_submissions')) {
        $subs = [
            ['Franz Berger', '+43 664 200 10 01', 'Bitte um Angebot Wärmepumpe inkl. Förderung.'],
            ['Georg Huber', '+43 664 200 10 10', 'Beratung Solar / Wärmepumpe für EFH.'],
            ['Sabine Brunner', '+43 664 200 10 12', 'Rohrbruch Bad – dringend Rückruf.'],
        ];
        foreach ($subs as $i => $s) {
            demoInstallerTry(
                $pdo,
                'INSERT INTO website_form_submissions (form_id, data_json, customer_id, ip_address) VALUES (?, ?, ?, "127.0.0.1")',
                [
                    $formId,
                    json_encode(['name' => $s[0], 'phone' => $s[1], 'message' => $s[2]], JSON_UNESCAPED_UNICODE),
                    $customers[$i]['id'] ?? null,
                ]
            );
        }
    }
    if (demoTableExists($pdo, 'website_snippets')) {
        demoInstallerTry(
            $pdo,
            'INSERT INTO website_snippets (slug, title, content_html) VALUES ("notdienst", "Notdienst-Hinweis", "<p>24h-Notdienst: +43 2742 555 120</p>")'
        );
    }
    if (demoTableExists($pdo, 'customer_portal_tokens') && $customers !== []) {
        demoInstallerTry(
            $pdo,
            'INSERT INTO customer_portal_tokens (customer_id, token_hash, expires_at) VALUES (?, ?, ?)',
            [$customers[0]['id'], hash('sha256', 'demo-portal-wagner'), date('Y-m-d H:i:s', strtotime('+30 days'))]
        );
    }
    return $n;
}

function demoInstallerLabels(PDO $pdo, array $employeeIds, array $articleIds): int
{
    if (!demoTableExists($pdo, 'article_label_print_jobs') || $articleIds === []) {
        return 0;
    }
    $tpl = 0;
    if (demoTableExists($pdo, 'article_label_templates')) {
        $tpl = (int) $pdo->query('SELECT id FROM article_label_templates ORDER BY id ASC LIMIT 1')->fetchColumn();
    }
    $id = demoInstallerTry(
        $pdo,
        'INSERT INTO article_label_print_jobs (user_id, template_id, article_ids, copies, output_format) VALUES (?, ?, ?, 1, "pdf")',
        [$employeeIds[1], $tpl ?: null, json_encode(array_slice($articleIds, 0, 6))]
    );
    return $id ? 1 : 0;
}

function demoInstallerDrying(PDO $pdo, array $customers, array $employeeIds, array $projectIds, array $articles): int
{
    demoInstallerEnsureDryingTables($pdo);
    if (!demoTableExists($pdo, 'drying_devices') || $customers === []) {
        return 0;
    }

    $tech = $employeeIds[4 % count($employeeIds)];
    $createdBy = $employeeIds[0];
    unset($articles);

    $devices = [
        ['TG-0001', 'Kondenstrockner 50 l', 'condensation', 'Trotec', 'TTK 170 ECO', 'TR-50-1102', 0.80, 0.80, 50, 28, 'available', 420],
        ['TG-0002', 'Kondenstrockner 70 l', 'condensation', 'Master', 'DH 72', 'MA-70-441', 1.10, 1.10, 70, 32, 'deployed', 610],
        ['TG-0003', 'Adsorptionstrockner 32 kg', 'adsorption', 'Dantherm', 'CDT 30', 'DT-32-908', 1.40, 1.40, 32, 38, 'deployed', 355],
        ['TG-0004', 'Axialventilator 3900 m³/h', 'fan', 'Trotec', 'TTV 3000', 'TR-VF-221', 0.20, 0.20, 0, 12, 'deployed', 880],
        ['TG-0005', 'Axialventilator 5200 m³/h', 'fan', 'Master', 'DF 20 P', 'MA-VF-774', 0.25, 0.25, 0, 12, 'available', 240],
        ['TG-0006', 'Heizlüfter 9 kW', 'heater', 'Trotec', 'TDS 29', 'TR-HZ-019', 9.00, 9.00, 0, 18, 'reserved', 95],
        ['TG-0007', 'Dämmschichttrockner Set', 'insulation', 'Trotec', 'VE 4 MultiQube', 'TR-DS-331', 0.90, 0.90, 0, 45, 'available', 510],
        ['TG-0008', 'Feuchtemessgerät / Logger', 'meter', 'Gann', 'Hydromette Compact B', 'GN-MS-018', 0.01, 0.01, 0, 8, 'available', 40],
    ];
    $deviceIds = [];
    $deviceMeta = [];
    foreach ($devices as $d) {
        $hourBase = (float) $d[11];
        $kw = (float) $d[7];
        $energyBase = round($hourBase * $kw, 2);
        $id = demoInstallerTry(
            $pdo,
            'INSERT INTO drying_devices (inventory_number, name, category, brand, type_model, serial_number, year_of_manufacture, power_kw, consumption_kwh_per_hour, dehumidification_l_per_day, voltage, has_condensate_pump, has_hygrostat, has_energy_meter, hour_meter_current, energy_meter_current, daily_rate, warehouse_location, status, next_maintenance_date, notes, created_by)
             VALUES (?, ?, ?, ?, ?, ?, 2023, ?, ?, ?, "230 V", 1, 1, 1, ?, ?, ?, "Lager NÖ / Trockenlegung", ?, ?, "Demogerät Installateur", ?)',
            [$d[0], $d[1], $d[2], $d[3], $d[4], $d[5], $d[6], $d[7], $d[8] ?: null, $hourBase, $energyBase, $d[9], $d[10], date('Y-m-d', strtotime('+90 days')), $createdBy]
        );
        if (!$id) {
            $id = (int) $pdo->query('SELECT id FROM drying_devices WHERE inventory_number = ' . $pdo->quote($d[0]))->fetchColumn();
        }
        if ($id) {
            $deviceIds[] = $id;
            $deviceMeta[$id] = ['kw' => $kw, 'hour_base' => $hourBase, 'energy_base' => $energyBase];
        }
    }
    if ($deviceIds === []) {
        return 0;
    }

    $cases = [
        [11, 6, 'Rohrbruch Bad – Estrichtrocknung', 'active', 'rohrbruch', 'Leitungswasser', 'UNIQA', 'UNQ-2026-88421', 42.5, [1, 2, 3], 'active', 'pending', 10, null],
        [3, 3, 'Waschmaschinen-Überlauf DG', 'planned', 'leitungswasser', 'Leitungswasser', 'Allianz', 'ALZ-2026-1102', 18.0, [5], 'planned', 'pending', -3, null],
        [4, 4, 'Therme undicht – Keller', 'completed', 'undichtigkeit', 'Leitungswasser', 'Wiener Städtische', 'WST-2025-9901', 28.0, [0], 'returned', 'dried', 18, 10],
        [12, null, 'Rahmen-Schadenleitung UNIQA St. Pölten', 'active', 'leitungswasser', 'Leitungswasser', 'UNIQA', 'UNQ-2026-90110', 36.0, [6], 'active', 'follow_up', 7, null],
    ];
    $n = 0;
    foreach ($cases as $i => $c) {
        $cust = $customers[$c[0]] ?? $customers[0];
        $start = date('Y-m-d', strtotime(($c[12] >= 0 ? '-' : '+') . abs((int) $c[12]) . ' days'));
        $runDays = $c[13];
        $actualEnd = ($c[3] === 'completed' && $runDays) ? date('Y-m-d', strtotime($start . ' +' . (int) $runDays . ' days')) : null;
        $plannedEnd = date('Y-m-d', strtotime($start . ' +14 days'));
        $projectId = $c[1] !== null ? ($projectIds[(int) $c[1]] ?? null) : null;
        $cid = demoInstallerTry(
            $pdo,
            'INSERT INTO drying_cases (case_number, customer_id, project_id, status, title, object_street, object_zip, object_city, room_description, area_m2, damage_date, damage_cause, damage_type, insurance_company, insurance_policy_number, insurance_claim_number, insurance_contact, electricity_rate_per_kwh, planned_start, planned_end, actual_start, actual_end, drying_result, technician_id, notes, created_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, "Nassbereich / angrenzender Estrich, Sockel 15 cm", ?, ?, ?, ?, ?, ?, ?, "Schadenservice", 0.32, ?, ?, ?, ?, ?, ?, "Demo Wasserschaden SHK", ?)',
            [
                'TL-' . date('Y') . '-' . str_pad((string) ($i + 1), 4, '0', STR_PAD_LEFT),
                $cust['id'], $projectId, $c[3], $c[2],
                $cust['street'], $cust['zip'], $cust['city'], $c[8],
                date('Y-m-d', strtotime($start . ' -2 days')), $c[4], $c[5], $c[6],
                'POL-' . (8800 + $i), $c[7],
                $start, $plannedEnd,
                $c[3] === 'planned' ? null : $start,
                $actualEnd,
                $c[11], $tech, $createdBy,
            ]
        );
        if (!$cid) {
            continue;
        }
        $n++;
        foreach ($c[9] as $di => $devIdx) {
            $did = $deviceIds[$devIdx] ?? null;
            if (!$did) {
                continue;
            }
            $meta = $deviceMeta[$did] ?? ['kw' => 0.0, 'hour_base' => 0.0, 'energy_base' => 0.0];
            $assignStatus = $c[10];
            $deployedAt = $c[3] === 'planned' ? null : $start . ' 08:00:00';
            $returnedAt = ($c[3] === 'completed' && $actualEnd) ? $actualEnd . ' 08:00:00' : null;
            $endAt = $returnedAt ?: date('Y-m-d H:i:s');
            $runHours = 0.0;
            if ($deployedAt !== null) {
                $runHours = max(0.0, (strtotime($endAt) - strtotime($deployedAt)) / 3600);
            }
            $hourStart = $assignStatus === 'planned' ? null : $meta['hour_base'];
            $energyStart = $assignStatus === 'planned' ? null : $meta['energy_base'];
            $kwhRun = round($runHours * (float) $meta['kw'], 2);
            $hourEnd = ($assignStatus === 'returned' && $hourStart !== null) ? round($hourStart + $runHours, 2) : null;
            $energyEnd = ($assignStatus === 'returned' && $energyStart !== null) ? round($energyStart + $kwhRun, 2) : null;
            $hourNow = $hourStart !== null ? round($hourStart + $runHours, 2) : $meta['hour_base'];
            $energyNow = $energyStart !== null ? round($energyStart + $kwhRun, 2) : $meta['energy_base'];

            $cdid = demoInstallerTry(
                $pdo,
                'INSERT INTO drying_case_devices (case_id, device_id, assignment_status, planned_from, planned_to, deployed_at, returned_at, hour_meter_start, hour_meter_end, energy_meter_start, energy_meter_end, room_location)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    $cid, $did, $assignStatus, $start, $plannedEnd,
                    $deployedAt, $returnedAt,
                    $hourStart, $hourEnd, $energyStart, $energyEnd,
                    $di === 0 ? 'Bad / Estrich' : 'Flur / angrenzend',
                ]
            );
            if ($cdid && demoTableExists($pdo, 'drying_meter_readings') && $hourStart !== null) {
                demoInstallerTry(
                    $pdo,
                    'INSERT INTO drying_meter_readings (device_id, case_id, case_device_id, reading_at, hour_meter, energy_meter_kwh, recorded_by, notes)
                     VALUES (?, ?, ?, ?, ?, ?, ?, "Aufstellung")',
                    [$did, $cid, $cdid, $start . ' 08:15:00', $hourStart, $energyStart, $tech]
                );
                if ($hourEnd !== null) {
                    demoInstallerTry(
                        $pdo,
                        'INSERT INTO drying_meter_readings (device_id, case_id, case_device_id, reading_at, hour_meter, energy_meter_kwh, recorded_by, notes)
                         VALUES (?, ?, ?, ?, ?, ?, ?, "Abbau")',
                        [$did, $cid, $cdid, $returnedAt, $hourEnd, $energyEnd, $tech]
                    );
                }
            }
            $devStatus = $assignStatus === 'active' ? 'deployed' : ($assignStatus === 'planned' ? 'reserved' : 'available');
            try {
                $pdo->prepare('UPDATE drying_devices SET status = ?, hour_meter_current = ?, energy_meter_current = ? WHERE id = ?')
                    ->execute([$devStatus, $hourNow, $energyNow, $did]);
            } catch (Throwable $e) {
                // optional
            }
        }
        if (demoTableExists($pdo, 'drying_measurement_points')) {
            $points = [['Estrich Bad Mitte', 'estrich', 0], ['Wand Sockel', 'mauerwerk', 0], ['Referenz trocken', 'estrich', 1]];
            $pointIds = [];
            foreach ($points as $pi => $p) {
                $pid = demoInstallerTry(
                    $pdo,
                    'INSERT INTO drying_measurement_points (case_id, name, material, is_reference, location_note, sort_order) VALUES (?, ?, ?, ?, ?, ?)',
                    [$cid, $p[0], $p[1], $p[2], $p[0], ($pi + 1) * 10]
                );
                if ($pid) {
                    $pointIds[] = $pid;
                }
            }
            if (demoTableExists($pdo, 'drying_measurements')) {
                foreach ($pointIds as $pi => $pid) {
                    $isRef = !empty($points[$pi][2]);
                    $moist = $isRef ? 28 : max(22, 90 - $i * 15 - $pi * 8);
                    demoInstallerTry(
                        $pdo,
                        'INSERT INTO drying_measurements (case_id, measurement_point_id, measured_at, material_moisture, moisture_unit, air_humidity_rh, air_temp_c, technician_id, notes)
                         VALUES (?, ?, ?, ?, "digits", 62.5, 21.4, ?, "Erstmessung")',
                        [$cid, $pid, $start . ' 09:00:00', $moist, $tech]
                    );
                    if ($c[3] === 'completed') {
                        demoInstallerTry(
                            $pdo,
                            'INSERT INTO drying_measurements (case_id, measurement_point_id, measured_at, material_moisture, moisture_unit, air_humidity_rh, air_temp_c, technician_id, notes)
                             VALUES (?, ?, ?, ?, "digits", 48.0, 22.1, ?, "Endmessung trocken")',
                            [$cid, $pid, date('Y-m-d H:i:s', strtotime($start . ' +10 days')), $isRef ? 26 : 34, $tech]
                        );
                    }
                }
            }
        }
    }
    return $n;
}

function demoInstallerPriceCare(PDO $pdo, array $articles, array $employeeIds, array $categoryIds): int
{
    $n = 0;
    $goods = array_values(array_filter($articles, static fn($a) => empty($a['is_service'])));
    if (demoTableExists($pdo, 'price_adjustment_runs') && $goods !== []) {
        $run = demoInstallerTry(
            $pdo,
            'INSERT INTO price_adjustment_runs (number, name, notes, status, action_type, action_value, action_direction, filter_category_id, affected_count, created_by, applied_by, applied_at)
             VALUES (?, "VK-Anpassung Fittinge +3 %", "Großhandelserhöhung Q3", "applied", "percent_vk", 3, "up", ?, ?, ?, ?, NOW())',
            ['PA-' . date('Y') . '-001', $categoryIds['Rohre & Fittinge'] ?? null, min(4, count($goods)), $employeeIds[0], $employeeIds[0]]
        );
        if ($run) {
            $n++;
            foreach (array_slice($goods, 0, 4) as $art) {
                $new = round($art['selling_price'] * 1.03, 2);
                demoInstallerTry(
                    $pdo,
                    'INSERT INTO price_adjustment_lines (run_id, article_id, article_number, article_name, old_selling_price, new_selling_price, applied)
                     VALUES (?, ?, "", ?, ?, ?, 1)',
                    [$run, $art['id'], $art['name'], $art['selling_price'], $new]
                );
            }
            if (demoTableExists($pdo, 'price_adjustment_audit')) {
                demoInstallerTry(
                    $pdo,
                    'INSERT INTO price_adjustment_audit (run_id, user_id, action, details) VALUES (?, ?, "applied", "Demo-Preisanpassung angewendet")',
                    [$run, $employeeIds[0]]
                );
            }
        }
    }
    if (demoTableExists($pdo, 'price_promotions') && $goods !== []) {
        $promo = demoInstallerTry(
            $pdo,
            'INSERT INTO price_promotions (number, name, notes, status, valid_from, valid_to, action_type, action_value, action_direction, filter_category_id, affected_count, created_by, activated_by, activated_at)
             VALUES (?, "Herbstaktion Bad-Armaturen -8 %", "Aktionspreise Sanitär Theke", "active", ?, ?, "percent_vk", 8, "down", ?, 3, ?, ?, NOW())',
            ['PR-' . date('Y') . '-001', date('Y-m-01'), date('Y-m-t'), $categoryIds['Sanitär'] ?? null, $employeeIds[0], $employeeIds[0]]
        );
        if ($promo) {
            $n++;
            foreach (array_slice($goods, 0, 3) as $art) {
                demoInstallerTry(
                    $pdo,
                    'INSERT INTO price_promotion_lines (promotion_id, article_id, article_number, article_name, base_selling_price, promo_selling_price, applied)
                     VALUES (?, ?, "", ?, ?, ?, 1)',
                    [$promo, $art['id'], $art['name'], $art['selling_price'], round($art['selling_price'] * 0.92, 2)]
                );
            }
        }
    }
    return $n;
}

function demoInstallerFollowups(PDO $pdo, array $customers, array $employeeIds, array $offerIds): int
{
    if (!demoTableExists($pdo, 'crm_followup_rules')) {
        return 0;
    }
    $rules = [
        ['Angebot nachfassen 7 Tage', 'offer_stale', 7, 'create_task_step', 'Erinnerung Angebot', 'Bitte Angebot nachfassen.'],
        ['Lead-Schritt überfällig', 'lead_step_overdue', 3, 'create_communication', null, null],
        ['Wartung fällig', 'maintenance_due', 14, 'send_email', 'Wartung Ihrer Heizung', 'Ihre jährliche Heizungswartung steht an.'],
    ];
    $n = 0;
    $ruleIds = [];
    foreach ($rules as $r) {
        $id = demoInstallerTry(
            $pdo,
            'INSERT INTO crm_followup_rules (name, trigger_type, trigger_days, action_type, email_subject, email_body, is_active)
             VALUES (?, ?, ?, ?, ?, ?, 1)',
            $r
        );
        if ($id) {
            $ruleIds[] = $id;
            $n++;
        }
    }
    if (demoTableExists($pdo, 'crm_followup_queue') && $ruleIds !== [] && $customers !== []) {
        demoInstallerTry(
            $pdo,
            'INSERT INTO crm_followup_queue (rule_id, customer_id, offer_id, scheduled_at, status, result_message)
             VALUES (?, ?, ?, ?, "pending", NULL)',
            [$ruleIds[0], $customers[0]['id'], $offerIds[4] ?? null, date('Y-m-d H:i:s', strtotime('+2 days'))]
        );
        demoInstallerTry(
            $pdo,
            'INSERT INTO crm_followup_queue (rule_id, customer_id, scheduled_at, status, result_message, executed_at)
             VALUES (?, ?, ?, "done", "E-Mail Wartungserinnerung gesendet", NOW())',
            [$ruleIds[2] ?? $ruleIds[0], $customers[2]['id'] ?? $customers[0]['id'], date('Y-m-d H:i:s', strtotime('-1 day'))]
        );
    }
    return $n;
}

function demoInstallerReservations(PDO $pdo, array $orderIds, array $projectIds, array $articles): int
{
    if (!demoTableExists($pdo, 'stock_reservations') || $orderIds === [] || $articles === []) {
        return 0;
    }
    $n = 0;
    $goods = array_values(array_filter($articles, static fn($a) => empty($a['is_service'])));
    foreach (array_slice($orderIds, 0, 4) as $i => $oid) {
        $art = $goods[$i % count($goods)];
        $itemId = 0;
        if (demoTableExists($pdo, 'order_items')) {
            $itemId = (int) $pdo->query('SELECT id FROM order_items WHERE order_id = ' . (int) $oid . ' LIMIT 1')->fetchColumn();
        }
        if (demoInstallerTry(
            $pdo,
            'INSERT INTO stock_reservations (project_id, order_id, order_item_id, article_id, reserved_qty, issued_qty, status, notes)
             VALUES (?, ?, ?, ?, 4, ?, ?, "Reserviert für Montageauftrag")',
            [
                $projectIds[$i] ?? null, $oid, $itemId ?: null, $art['id'],
                $i === 0 ? 4 : 0, $i === 0 ? 'issued' : 'reserved',
            ]
        )) {
            $n++;
        }
    }
    return $n;
}

function demoInstallerUnits(PDO $pdo): int
{
    if (!demoTableExists($pdo, 'article_units')) {
        return 0;
    }
    $units = [
        ['Stk', 'Stück', 1, 10],
        ['m', 'Meter', 0, 20],
        ['Std', 'Stunde', 0, 25],
        ['Tag', 'Tag (Miete)', 0, 28],
        ['Set', 'Set', 0, 35],
        ['Pauschal', 'Pauschal', 0, 40],
    ];
    $n = 0;
    foreach ($units as $u) {
        $exists = (int) $pdo->query('SELECT id FROM article_units WHERE code = ' . $pdo->quote($u[0]))->fetchColumn();
        if ($exists > 0) {
            continue;
        }
        if (demoInstallerTry(
            $pdo,
            'INSERT INTO article_units (code, name, is_default, is_active, sort_order) VALUES (?, ?, ?, 1, ?)',
            $u
        )) {
            $n++;
        }
    }
    return $n;
}


       