<?php
/**
 * Hilfsfunktionen für Poolbauer-Demodaten
 */

function demoFixUtf8(?string $text): ?string
{
    require_once __DIR__ . '/../modules/pool_shop/pool_shop_utf8.php';
    return poolShopNormalizeBrokenText($text);
}

function demoTableExists(PDO $pdo, string $table): bool
{
    try {
        $stmt = $pdo->prepare('SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ? LIMIT 1');
        $stmt->execute([$table]);
        return (bool) $stmt->fetchColumn();
    } catch (Exception $e) {
        return false;
    }
}

function demoColumnExists(PDO $pdo, string $table, string $column): bool
{
    static $cache = [];
    $key = $table . '.' . $column;
    if (array_key_exists($key, $cache)) {
        return $cache[$key];
    }
    try {
        $stmt = $pdo->prepare('SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ? LIMIT 1');
        $stmt->execute([$table, $column]);
        $cache[$key] = (bool) $stmt->fetchColumn();
    } catch (Exception $e) {
        $cache[$key] = false;
    }
    return $cache[$key];
}

function demoClearTables(PDO $pdo): void
{
    if (demoTableExists($pdo, 'pool_shop_items')) {
        $pdo->exec('UPDATE pool_shop_items SET article_id = NULL WHERE article_id IS NOT NULL');
    }

    $tables = [
        'crm_task_activity', 'crm_task_notes', 'crm_task_steps', 'crm_followup_queue',
        'crm_appointments', 'customer_communications', 'customer_documents', 'crm_tasks',
        'maintenance_service_logs', 'reminder_logs', 'maintenance_reminders', 'maintenance_contracts',
        'project_checklist_run_items', 'project_checklist_runs',
        'issue_slip_items', 'issue_slips', 'stock_reservations',
        'delivery_note_items', 'delivery_notes',
        'pool_shop_mollie_payments', 'customer_portal_tokens',
        'cashbook', 'reminders',
        'time_tracking', 'project_tasks', 'projects',
        'credit_note_items', 'credit_notes', 'payments', 'invoice_items', 'invoices',
        'purchase_order_items', 'purchase_orders', 'stock_movements',
        'order_items', 'orders', 'offer_items', 'offers',
        'customer_notes', 'customer_contacts', 'customers',
        'expenses', 'suppliers', 'articles', 'article_categories', 'expense_categories',
        'equipment',
    ];

    $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
    foreach ($tables as $table) {
        if (!demoTableExists($pdo, $table)) {
            continue;
        }
        try {
            $pdo->exec("DELETE FROM `{$table}`");
        } catch (Exception $e) {
            // Tabelle übersprungen
        }
    }
    $pdo->exec('SET FOREIGN_KEY_CHECKS=1');

    $pdo->exec("DELETE FROM users WHERE username NOT IN ('admin', 'demo')");
}

/** @return array<string,int> */
function demoEnsurePoolArticleCategories(PDO $pdo): array
{
    $categories = [
        'Becken & Sets' => 'Pool-Komplettsets und Beckenvarianten',
        'Technik & Pakete' => 'Filter, Pumpen, Technikpakete',
        'Folie & Abdichtung' => 'Poolfolien, Vlies, Dichtungen',
        'Abdeckung' => 'Stangen- und Rollabdeckungen',
        'Randsteine' => 'Poolumrandung und Randsteine',
        'Zubehör & Extras' => 'LED, Salzelektrolyse, Treppen',
        'Poolchemie' => 'Wasserpflege und Desinfektion',
        'Werkzeuge & Material' => 'Montagematerial und Werkzeug',
        'Montage & Service' => 'Arbeitsleistungen Poolbau',
        'Wartung' => 'Wartungsverträge und Service',
    ];

    $ids = [];
    $stmtFind = $pdo->prepare('SELECT id FROM article_categories WHERE name = ?');
    $stmtInsert = $pdo->prepare('INSERT INTO article_categories (name, description) VALUES (?, ?)');

    foreach ($categories as $name => $description) {
        $stmtFind->execute([$name]);
        $id = $stmtFind->fetchColumn();
        if (!$id) {
            $stmtInsert->execute([$name, $description]);
            $id = $pdo->lastInsertId();
        }
        $ids[$name] = (int) $id;
    }

    return $ids;
}

function demoPoolItemSellingPrice(array $item): float
{
    $mode = $item['price_mode'] ?? 'fixed';
    if ($mode === 'fixed') {
        return round((float) ($item['price_fixed'] ?? 0), 2);
    }
    if ($mode === 'per_sqm_water') {
        $sqm = max((float) ($item['min_bill_surface_m2'] ?? 0), 12.0);
        return round((float) ($item['price_per_sqm'] ?? 0) * $sqm, 2);
    }
    return 0.0;
}

function demoPoolItemCategoryName(array $item): string
{
    $kind = $item['kind'] ?? 'extra';
    $group = strtolower((string) ($item['extra_group'] ?? ''));

    if ($kind === 'pool_variant') {
        return 'Becken & Sets';
    }
    if ($kind === 'package') {
        return 'Technik & Pakete';
    }
    if (strpos($group, 'folie') !== false || strpos($group, 'farbe') !== false) {
        return 'Folie & Abdichtung';
    }
    if (strpos($group, 'abdeck') !== false) {
        return 'Abdeckung';
    }
    if (strpos($group, 'rand') !== false || strpos($group, 'stein') !== false) {
        return 'Randsteine';
    }
    return 'Zubehör & Extras';
}

/**
 * Synchronisiert alle pool_shop_items in den Artikelstamm.
 *
 * @return array{synced:int, articleIds:int[], articleMap:array<int,int>}
 */
function demoSyncPoolShopItemsToArticles(PDO $pdo, array $categoryIds): array
{
    if (!demoTableExists($pdo, 'pool_shop_items')) {
        return ['synced' => 0, 'articleIds' => [], 'articleMap' => []];
    }

    require_once __DIR__ . '/../db/database.php';
    require_once __DIR__ . '/../modules/pool_shop/pool_shop_article_sync.php';
    initDatabase();

    $items = $pdo->query('SELECT id FROM pool_shop_items ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
    $articleIds = [];
    $articleMap = [];
    $synced = 0;

    foreach ($items as $item) {
        $itemId = (int) $item['id'];
        try {
            $articleId = PoolShopArticleSync::ensureArticleForPoolItem($itemId, true);
            $articleIds[] = $articleId;
            $articleMap[$itemId] = $articleId;
            $synced++;
        } catch (Throwable $e) {
            // Einzelne Position überspringen
        }
    }

    return ['synced' => $synced, 'articleIds' => $articleIds, 'articleMap' => $articleMap];
}

/** @return int[] */
function demoInsertExtraPoolArticles(PDO $pdo, array $categoryIds): array
{
    $extras = [
        ['CHEM-001', 'Chlor-Tabletten 200g', 'Langsam lösliche Desinfektionstabletten', 'Poolchemie', 18.00, 34.90, 120, 'kg'],
        ['CHEM-002', 'pH-Minus flüssig', 'pH-Regulierung für Poolwasser', 'Poolchemie', 8.50, 16.90, 80, 'l'],
        ['CHEM-003', 'Algenvernichter', 'Vorbeugend gegen Algen und Trübung', 'Poolchemie', 12.00, 22.50, 60, 'l'],
        ['CHEM-004', 'Wassertest-Strips', '5-in-1 Schnelltest pH/Chlor/Alkalinität', 'Poolchemie', 6.00, 12.90, 200, 'Stk'],
        ['WERK-001', 'Poolsaugkopf Premium', 'Bürstensaugkopf für Teleskopstange', 'Werkzeuge & Material', 22.00, 45.00, 25, 'Stk'],
        ['WERK-002', 'Teleskopstange 4,8 m', 'Aluminium, zweiteilig', 'Werkzeuge & Material', 35.00, 69.00, 15, 'Stk'],
        ['MAT-001', 'PVC-Rohr DN 50', 'Druckrohr für Poolverrohrung, 2 m', 'Werkzeuge & Material', 4.50, 9.90, 200, 'Stk'],
        ['MAT-002', 'Pool-Dichtmasse', 'Spezialdichtmasse für Einbauteile', 'Werkzeuge & Material', 9.00, 18.50, 40, 'Stk'],
        ['SRV-001', 'Montagestunde Poolbau', 'Fachmontage durch Poolspezialisten', 'Montage & Service', 55.00, 95.00, 9999, 'h'],
        ['SRV-002', 'Einweisung Wasserpflege', 'Persönliche Einweisung vor Ort', 'Montage & Service', 0.00, 120.00, 9999, 'Stk'],
        ['SRV-003', 'Pool-Winterfest-Service', 'Winterfest machen inkl. Abdeckung prüfen', 'Wartung', 80.00, 180.00, 9999, 'Stk'],
        ['SRV-004', 'Wartungsvertrag Pool/Jahr', '4x jährliche Wartung inkl. Wasseranalyse', 'Wartung', 150.00, 320.00, 9999, 'Jahr'],
        ['TEC-001', 'Sandfilteranlage 600', 'Filteranlage für Pools bis 60 m³', 'Technik & Pakete', 420.00, 749.00, 8, 'Stk'],
        ['TEC-002', 'Wärmepumpe Pool 9 kW', 'Effiziente Poolheizung', 'Technik & Pakete', 1800.00, 2890.00, 4, 'Stk'],
    ];

    $insert = $pdo->prepare(
        'INSERT INTO articles (article_number, name, description, category_id, purchase_price, selling_price,
         stock_quantity, unit, is_active, is_service)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1, ?)'
    );

    $ids = [];
    foreach ($extras as $row) {
        $catId = $categoryIds[$row[3]] ?? reset($categoryIds);
        $isService = in_array($row[0], ['SRV-001', 'SRV-002', 'SRV-003', 'SRV-004'], true) ? 1 : 0;
        $insert->execute([$row[0], $row[1], $row[2], $catId, $row[4], $row[5], $row[6], $row[7], $isService]);
        $ids[] = (int) $pdo->lastInsertId();
    }

    return $ids;
}

function demoApplyPoolCompanySettings(PDO $pdo): void
{
    if (!demoTableExists($pdo, 'company_settings')) {
        return;
    }

    $secretKeys = [
        'shop_smtp_pass', 'pool_shop_mollie_api_key', 'website_preview_secret', 'website_staging_key',
    ];

    $settings = [
        'company_name' => 'MasterDesk',
        'company_street' => 'Schubertgasse 6c',
        'company_zip' => '3435',
        'company_city' => 'Erpersdorf',
        'company_phone' => '+43 660 490 19 08',
        'company_email' => 'office@codekreativ.at',
        'company_website' => 'http://www.codekreativ.at',
        'company_country' => 'Österreich',
        'default_tax_rate' => '20',
        'default_payment_terms' => '14',
        'default_offer_validity_days' => '14',
        'maintenance_profile' => 'pool',
        'invoice_prefix' => 'RE',
        'offer_prefix' => 'AN',
        'order_prefix' => 'AU',
        'pool_shop_hero_title' => 'Planen Sie Ihren Wunsch-Pool mit unserem Pool-Konfigurator',
        'pool_shop_hero_subtitle' => 'Mit wenigen Klicks Ihr Becken oder Zubehör konfigurieren – Gesamtpreis sofort sichtbar, keine versteckten Kosten.',
        'pool_shop_checklist' => json_encode([
            'Komplettset + Randsteine + Abdeckung = Poolbau mit System',
            'Individuelle Maße und Ausstattung',
            'Beratung und Angebot direkt aus einer Hand',
        ], JSON_UNESCAPED_UNICODE),
        'website_site_name' => 'MasterDesk',
        'website_tagline' => 'CRM & ERP von CodeKreativ – Demo am Beispiel Poolbau und Outdoor.',
        'website_contact_street' => 'Schubertgasse 6c, 3435 Erpersdorf',
        'website_contact_phone' => '+43 660 490 19 08',
        'website_contact_email' => 'office@codekreativ.at',
        'website_contact_hours' => 'Geöffnet: Mo–Fr, 09:00 – 18:00',
        'pool_shop_mollie_enabled' => '0',
        'pool_shop_mollie_deposit_mode' => 'fixed',
        'pool_shop_mollie_deposit_fixed' => '2000',
        'pool_shop_mollie_deposit_max' => '2500',
        'pool_shop_mollie_description' => 'Anzahlung Pool-Konfigurator',
        'shop_mail_transport' => 'mail',
        'shop_send_offer_pdf_email' => '1',
    ];

    $find = $pdo->prepare('SELECT id FROM company_settings WHERE setting_key = ?');
    $update = $pdo->prepare('UPDATE company_settings SET setting_value = ? WHERE setting_key = ?');
    $insert = $pdo->prepare('INSERT INTO company_settings (setting_key, setting_value) VALUES (?, ?)');

    foreach ($settings as $key => $value) {
        if (in_array($key, $secretKeys, true)) {
            continue;
        }
        $find->execute([$key]);
        $id = $find->fetchColumn();
        if ($id) {
            $update->execute([$value, $key]);
        } else {
            $insert->execute([$key, $value]);
        }
    }

    foreach ($secretKeys as $key) {
        $find->execute([$key]);
        if ($find->fetchColumn()) {
            $update->execute(['', $key]);
        }
    }
}

function demoFixPoolShopTextFields(PDO $pdo): int
{
    if (!demoTableExists($pdo, 'pool_shop_items')) {
        return 0;
    }
    $fixed = 0;
    $rows = $pdo->query('SELECT id, title, description FROM pool_shop_items')->fetchAll(PDO::FETCH_ASSOC);
    $upd = $pdo->prepare('UPDATE pool_shop_items SET title = ?, description = ? WHERE id = ?');
    foreach ($rows as $row) {
        $title = demoFixUtf8($row['title']);
        $desc = demoFixUtf8($row['description']);
        if ($title !== $row['title'] || $desc !== $row['description']) {
            $upd->execute([$title, $desc, $row['id']]);
            $fixed++;
        }
    }
    if (demoTableExists($pdo, 'pool_shop_categories')) {
        $cats = $pdo->query('SELECT id, title, teaser, description FROM pool_shop_categories')->fetchAll(PDO::FETCH_ASSOC);
        $updCat = $pdo->prepare('UPDATE pool_shop_categories SET title = ?, teaser = ?, description = ? WHERE id = ?');
        foreach ($cats as $cat) {
            $title = demoFixUtf8($cat['title']);
            $teaser = demoFixUtf8($cat['teaser']);
            $desc = demoFixUtf8($cat['description']);
            if ($title !== $cat['title'] || $teaser !== $cat['teaser'] || $desc !== $cat['description']) {
                $updCat->execute([$title, $teaser, $desc, $cat['id']]);
                $fixed++;
            }
        }
    }
    return $fixed;
}
