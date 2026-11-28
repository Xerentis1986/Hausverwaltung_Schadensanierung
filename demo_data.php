<?php
/**
 * CRM & ERP System - Demodaten Generator (Poolbauer)
 * Erstellt umfangreiche Testdaten für alle Module inkl. Pool-Konfigurator-Sync
 */

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/config/db_config.php';
require_once __DIR__ . '/includes/demo_data_pool.php';

echo "<!DOCTYPE html>
<html lang='de'>
<head>
    <meta charset='UTF-8'>
    <title>CRM & ERP - Demodaten Poolbauer</title>
    <style>
        body { font-family: Arial, sans-serif; max-width: 900px; margin: 30px auto; padding: 20px; background: #f5f5f5; }
        .container { background: white; padding: 30px; border-radius: 10px; box-shadow: 0 2px 10px rgba(0,0,0,0.1); }
        h1 { color: #333; border-bottom: 2px solid #007bff; padding-bottom: 10px; }
        h2 { color: #555; margin-top: 25px; border-left: 4px solid #007bff; padding-left: 10px; }
        .success { color: #28a745; background: #d4edda; padding: 10px; border-radius: 5px; margin: 5px 0; }
        .error { color: #dc3545; background: #f8d7da; padding: 10px; border-radius: 5px; margin: 5px 0; }
        .info { color: #0c5460; background: #d1ecf1; padding: 10px; border-radius: 5px; margin: 5px 0; }
        .btn { display: inline-block; padding: 12px 24px; background: #007bff; color: white; text-decoration: none; border-radius: 5px; margin: 10px 5px; border: none; cursor: pointer; font-size: 16px; }
        .btn-success { background: #28a745; }
        table { width: 100%; border-collapse: collapse; margin: 10px 0; font-size: 14px; }
        th, td { padding: 8px; text-align: left; border-bottom: 1px solid #ddd; }
        th { background: #f8f9fa; }
        .stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 15px; margin: 20px 0; }
        .stat-card { background: #f8f9fa; padding: 15px; border-radius: 8px; text-align: center; }
        .stat-number { font-size: 2em; font-weight: bold; color: #007bff; }
        .stat-label { color: #666; font-size: 0.9em; }
    </style>
</head>
<body>
<div class='container'>
<h1>🏊 Demodaten Generator – Poolbauer</h1>";

if (!isset($_POST['confirm'])) {
    echo "<p>Dieses Skript erstellt umfangreiche Demodaten für <strong>Poolbau</strong>.</p>";
    echo "<div class='info'>";
    echo "<strong>Folgende Daten werden erstellt:</strong><br>";
    echo "• Alle Pool-Konfigurator-Artikel → Artikelstamm (Sync mit article_id)<br>";
    echo "• Zusätzliche Artikel (Chemie, Werkzeug, Service)<br>";
    echo "• 12 Kunden, 6 Mitarbeiter, 8 Leads/CRM-Tasks<br>";
    echo "• 15 Angebote, 10 Aufträge, 6 Pool-Projekte<br>";
    echo "• 20 Rechnungen, Lieferscheine, Ausfolgescheine<br>";
    echo "• Mahnungen, Gutschriften, Kassabuch<br>";
    echo "• Wartungsanlagen, Termine, Kommunikation<br>";
    echo "• Bestellungen, Lagerbewegungen, Ausgaben<br>";
    echo "• Demo-Firmendaten (ohne Passwörter/API-Keys)<br>";
    echo "</div>";
    echo "<form method='POST'>";
    echo "<p><label><input type='checkbox' name='clear_existing' value='1' checked> Bestehende Demodaten zuerst löschen</label></p>";
    echo "<button type='submit' name='confirm' value='1' class='btn btn-success'>✓ Demodaten erstellen</button>";
    echo "<a href='index.php' class='btn'>Abbrechen</a>";
    echo "</form>";
    echo "</div></body></html>";
    exit;
}

try {
    $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';
    $pdo = new PDO($dsn, DB_USER, DB_PASS);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec("SET NAMES utf8mb4");

    echo "<p class='success'>✓ Datenbankverbindung hergestellt</p>";

    $stats = [];

    if (!empty($_POST['clear_existing'])) {
        echo "<h2>Bestehende Demodaten löschen</h2>";
        demoClearTables($pdo);
        echo "<p class='success'>✓ Demodaten gelöscht (Pool-Katalog bleibt erhalten)</p>";
    }

    $utfFixed = demoFixPoolShopTextFields($pdo);
    if ($utfFixed > 0) {
        echo "<p class='info'>✓ {$utfFixed} Pool-Konfigurator-Texte auf UTF-8 korrigiert</p>";
    }

    // =====================================================
    // 1. MITARBEITER
    // =====================================================
    echo "<h2>1. Mitarbeiter</h2>";

    $employees = [
        ['marco.huber', 'marco@codekreativ.at', 'Marco', 'Huber', 'manager', 'demo123'],
        ['sandra.klein', 'sandra@codekreativ.at', 'Sandra', 'Klein', 'monteur', 'demo123'],
        ['florian.bauer', 'florian@codekreativ.at', 'Florian', 'Bauer', 'monteur', 'demo123'],
        ['elena.wolf', 'elena@codekreativ.at', 'Elena', 'Wolf', 'monteur', 'demo123'],
        ['thomas.gruber', 'thomas@codekreativ.at', 'Thomas', 'Gruber', 'monteur', 'demo123'],
        ['julia.steiner', 'julia@codekreativ.at', 'Julia', 'Steiner', 'monteur', 'demo123'],
    ];

    $employeeIds = [];
    foreach ($employees as $emp) {
        $hash = password_hash($emp[5], PASSWORD_DEFAULT);
        $stmt = $pdo->prepare('INSERT IGNORE INTO users (username, email, password_hash, first_name, last_name, role, is_active)
                               VALUES (?, ?, ?, ?, ?, ?, 1)');
        $stmt->execute([$emp[0], $emp[1], $hash, $emp[2], $emp[3], $emp[4]]);
        $id = $pdo->lastInsertId();
        if (!$id) {
            $id = $pdo->query("SELECT id FROM users WHERE username = " . $pdo->quote($emp[0]))->fetchColumn();
        }
        $employeeIds[] = (int) $id;
    }
    $stats['Mitarbeiter'] = count($employeeIds);
    echo "<p class='success'>✓ " . count($employeeIds) . " Mitarbeiter erstellt</p>";

    // =====================================================
    // 2. KUNDEN
    // =====================================================
    echo "<h2>2. Kunden</h2>";

    $customers = [
        ['K-2026-001', null, 'Frau', 'Anna', 'Moser', 'anna.moser@email.at', '+43 664 1112233', '+43 664 1112233',
         'Gartenweg 12', '2345', 'Brunn am Gebirge', 'ATU12345678', 'Gartenweg 12', '2345', 'Brunn am Gebirge'],
        ['K-2026-002', 'Villa Sonnenhof GmbH', 'Herr', 'Robert', 'Lang', 'r.lang@villa-sonnenhof.at', '+43 1 9876543', '+43 664 2223344',
         'Sonnenallee 8', '1190', 'Wien', 'ATU87654321', 'Sonnenallee 8', '1190', 'Wien'],
        ['K-2026-003', null, 'Herr', 'Michael', 'Berger', 'm.berger@gmx.at', '+43 316 445566', '+43 664 3334455',
         'Am Teich 3', '8054', 'Graz', null, 'Am Teich 3', '8054', 'Graz'],
        ['K-2026-004', 'Hotel Alpenblick', 'Frau', 'Claudia', 'Fischer', 'c.fischer@alpenblick.at', '+43 512 778899', '+43 664 4445566',
         'Bergstraße 45', '6020', 'Innsbruck', 'ATU11223344', 'Bergstraße 45', '6020', 'Innsbruck'],
        ['K-2026-005', null, 'Herr', 'Stefan', 'Wagner', 'stefan.wagner@outlook.com', '+43 732 556677', '+43 664 5556677',
         'Poolstraße 7', '4020', 'Linz', null, 'Poolstraße 7', '4020', 'Linz'],
        ['K-2026-006', 'Immobilien Hofer KG', 'Herr', 'Georg', 'Hofer', 'office@hofer-immo.at', '+43 662 889900', '+43 664 6667788',
         'Industriestraße 22', '5020', 'Salzburg', 'ATU99887766', 'Industriestraße 22', '5020', 'Salzburg'],
        ['K-2026-007', null, 'Frau', 'Petra', 'Leitner', 'petra.leitner@email.at', '+43 2732 112233', '+43 664 7778899',
         'Seeweg 1', '3492', 'Etsdorf am Kamp', null, 'Seeweg 1', '3492', 'Etsdorf am Kamp'],
        ['K-2026-008', null, 'Herr', 'Daniel', 'Pichler', 'daniel.pichler@gmail.com', '+43 4242 334455', '+43 664 8889900',
         'Südufer 18', '9500', 'Villach', null, 'Südufer 18', '9500', 'Villach'],
        ['K-2026-009', 'Wellness Resort Kärnten', 'Frau', 'Martina', 'Koller', 'info@wellness-kaernten.at', '+43 463 556677', '+43 664 9990011',
         'Thermenring 2', '9201', 'Krumpendorf', 'ATU55443322', 'Thermenring 2', '9201', 'Krumpendorf'],
        ['K-2026-010', null, 'Herr', 'Christian', 'Maier', 'c.maier@email.at', '+43 5574 667788', '+43 664 0001122',
         'Hauptstraße 55', '6890', 'Lustenau', null, 'Hauptstraße 55', '6890', 'Lustenau'],
        ['K-2026-011', null, 'Frau', 'Sabine', 'Brunner', 'sabine.brunner@email.at', '+43 2742 778899', '+43 664 1112234',
         'Gartenstraße 9', '3430', 'Tulln', null, 'Gartenstraße 9', '3430', 'Tulln'],
        ['K-2026-012', 'Bauunternehmen Schmid', 'Herr', 'Karl', 'Schmid', 'karl@schmid-bau.at', '+43 1 2345678', '+43 664 2223345',
         'Baustraße 14', '1220', 'Wien', 'ATU66778899', 'Baustraße 14', '1220', 'Wien'],
    ];

    $customerIds = [];
    foreach ($customers as $i => $c) {
        $stmt = $pdo->prepare('INSERT INTO customers (customer_number, company_name, salutation, first_name, last_name,
                              email, phone, mobile, street, zip_code, city, vat_id,
                              billing_street, billing_zip_code, billing_city, status, assigned_to, country)
                              VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, "active", ?, "Österreich")');
        $stmt->execute([$c[0], $c[1], $c[2], $c[3], $c[4], $c[5], $c[6], $c[7], $c[8], $c[9], $c[10], $c[11],
            $c[12], $c[13], $c[14], $employeeIds[$i % count($employeeIds)]]);
        $customerIds[] = (int) $pdo->lastInsertId();

        $contactStmt = $pdo->prepare('INSERT INTO customer_contacts (customer_id, salutation, first_name, last_name,
                                     email, phone, is_main_contact) VALUES (?, ?, ?, ?, ?, ?, 1)');
        $contactStmt->execute([$customerIds[$i], $c[2], $c[3], $c[4], $c[5], $c[6]]);

        if (demoTableExists($pdo, 'customer_notes')) {
            $notes = ['Interesse an Komplettset 8×4 m', 'Hotel-Wellnessbereich, großes Projekt', 'Konfigurator-Anfrage über Website'];
            $pdo->prepare('INSERT INTO customer_notes (customer_id, note, user_id) VALUES (?, ?, ?)')
                ->execute([$customerIds[$i], $notes[$i % 3], $employeeIds[0]]);
        }
    }
    $stats['Kunden'] = count($customerIds);
    echo "<p class='success'>✓ " . count($customerIds) . " Kunden mit Kontakten erstellt</p>";

    // =====================================================
    // 3. ARTIKEL (Pool-Sync + Extras)
    // =====================================================
    echo "<h2>3. Artikelstamm (Pool-Konfigurator-Sync)</h2>";

    $categoryIds = demoEnsurePoolArticleCategories($pdo);
    $syncResult = demoSyncPoolShopItemsToArticles($pdo, $categoryIds);
    $extraArticleIds = demoInsertExtraPoolArticles($pdo, $categoryIds);
    $articleIds = array_values(array_unique(array_merge($syncResult['articleIds'], $extraArticleIds)));

    $stats['Pool-Artikel synchronisiert'] = $syncResult['synced'];
    $stats['Zusatz-Artikel'] = count($extraArticleIds);
    $stats['Artikel gesamt'] = count($articleIds);
    echo "<p class='success'>✓ {$syncResult['synced']} Konfigurator-Artikel synchronisiert, " . count($extraArticleIds) . " Zusatz-Artikel</p>";

    // =====================================================
    // 4. LIEFERANTEN
    // =====================================================
    echo "<h2>4. Lieferanten</h2>";

    $suppliers = [
        ['L-001', 'Alkorplan Österreich', 'Herr Brandstetter', 'vertrieb@alkorplan.at', '+43 1 555111', 'Industriestraße 5', '2333', 'Leopoldsdorf', '30 Tage'],
        ['L-002', 'Pooltechnik Zentral', 'Frau Huber', 'info@pooltechnik.at', '+43 316 444222', 'Technikweg 12', '8054', 'Graz', '14 Tage'],
        ['L-003', 'Styropor-Pool Systeme', 'Herr Müller', 'bestellung@styropor-pool.at', '+43 662 333777', 'Werkstraße 8', '5020', 'Salzburg', '14 Tage'],
        ['L-004', 'Abdeckungen Pro', 'Frau Steiner', 'verkauf@abdeckungen-pro.at', '+43 512 222888', 'Montageallee 3', '6020', 'Innsbruck', '21 Tage'],
        ['L-005', 'Chemie Pool GmbH', 'Herr Fischer', 'export@chemie-pool.at', '+43 732 111999', 'Chemieweg 25', '4020', 'Linz', '14 Tage'],
        ['L-006', 'Randstein Manufaktur', 'Frau Bauer', 'office@randstein.at', '+43 2742 666333', 'Steinstraße 18', '3430', 'Tulln', '30 Tage'],
        ['L-007', 'LED Pool Lights', 'Herr Keller', 'info@led-pool.at', '+43 463 777444', 'Lichtstraße 9', '9020', 'Klagenfurt', '7 Tage'],
        ['L-008', 'Rohr & Fitting Handel', 'Frau König', 'vertrieb@rohr-fitting.at', '+43 5574 888555', 'Rohrallee 15', '6890', 'Lustenau', '14 Tage'],
    ];

    $supplierIds = [];
    foreach ($suppliers as $s) {
        $stmt = $pdo->prepare('INSERT INTO suppliers (supplier_number, company_name, contact_person, email, phone,
                              street, zip_code, city, country, payment_terms, is_active)
                              VALUES (?, ?, ?, ?, ?, ?, ?, ?, "Österreich", ?, 1)');
        $stmt->execute([$s[0], $s[1], $s[2], $s[3], $s[4], $s[5], $s[6], $s[7], $s[8]]);
        $supplierIds[] = (int) $pdo->lastInsertId();
    }
    $stats['Lieferanten'] = count($supplierIds);
    echo "<p class='success'>✓ " . count($supplierIds) . " Lieferanten erstellt</p>";

    // Hilfsfunktion: Artikel für Positionen
    $pickArticle = function () use ($pdo, $articleIds) {
        $id = $articleIds[array_rand($articleIds)];
        return $pdo->query('SELECT id, name, selling_price, unit FROM articles WHERE id = ' . (int) $id)->fetch(PDO::FETCH_ASSOC);
    };

    // =====================================================
    // 5. CRM / LEADS
    // =====================================================
    echo "<h2>5. CRM-Leads & Kommunikation</h2>";
    $leadCount = 0;

    if (demoTableExists($pdo, 'crm_tasks')) {
        $pipelineStage = $pdo->query("SELECT id FROM crm_pipeline_stages WHERE slug = 'offer' LIMIT 1")->fetchColumn();
        $leads = [
            ['Website-Anfrage Pool 7×3,5 m', 'website_form', 'open', 'high', 0],
            ['Konfigurator: Komplettset Gewebe', 'website_quote', 'in_progress', 'high', 1],
            ['Rückruf Styropor-Pool', 'manual', 'open', 'medium', 2],
            ['Hotel-Wellness Erweiterung', 'manual', 'in_progress', 'high', 3],
            ['Angebot Randsteine nachreichen', 'manual', 'open', 'medium', 4],
            ['Salzelektrolyse Nachrüstung', 'website_form', 'done', 'low', 5],
            ['Besichtigung Gartenpool', 'manual', 'open', 'high', 6],
            ['Konfigurator: Stangenabdeckung', 'website_quote', 'in_progress', 'medium', 7],
        ];
        $taskStmt = $pdo->prepare('INSERT INTO crm_tasks (title, description, source, customer_id, assigned_to, status, priority, pipeline_stage_id, deal_value, due_date)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $taskIds = [];
        foreach ($leads as $idx => $lead) {
            $custId = $customerIds[$lead[4]];
            $dealValue = rand(25000, 85000);
            $due = date('Y-m-d', strtotime('+' . rand(3, 21) . ' days'));
            $taskStmt->execute([
                $lead[0],
                'Demo-Lead aus Pool-Konfigurator / Website.',
                $lead[1],
                $custId,
                $employeeIds[$idx % count($employeeIds)],
                $lead[2],
                $lead[3],
                $pipelineStage ?: null,
                $dealValue,
                $due,
            ]);
            $taskIds[] = (int) $pdo->lastInsertId();
            $leadCount++;
        }

        if (demoTableExists($pdo, 'crm_task_steps') && !empty($taskIds)) {
            $stepStmt = $pdo->prepare('INSERT INTO crm_task_steps (task_id, title, due_at, assigned_to, status) VALUES (?, ?, ?, ?, ?)');
            foreach ($taskIds as $tid) {
                $stepStmt->execute([$tid, 'Erstkontakt / Rückruf', date('Y-m-d H:i:s', strtotime('+2 days')), $employeeIds[0], 'done']);
                $stepStmt->execute([$tid, 'Vor-Ort-Termin', date('Y-m-d H:i:s', strtotime('+7 days')), $employeeIds[1], 'open']);
            }
        }

        if (demoTableExists($pdo, 'customer_communications')) {
            $commStmt = $pdo->prepare('INSERT INTO customer_communications (customer_id, task_id, channel, direction, subject, body, created_by)
                VALUES (?, ?, ?, ?, ?, ?, ?)');
            foreach ($taskIds as $i => $tid) {
                $commStmt->execute([
                    $customerIds[$i % count($customerIds)], $tid, 'phone', 'out',
                    'Telefonat Pool-Interesse', 'Kunde wünscht Angebot für Komplettset inkl. LED und Salzelektrolyse.', $employeeIds[0],
                ]);
            }
        }
    }
    $stats['CRM-Leads'] = $leadCount;
    echo "<p class='success'>✓ {$leadCount} CRM-Leads erstellt</p>";

    // =====================================================
    // 6. ANGEBOTE
    // =====================================================
    echo "<h2>6. Angebote</h2>";

    $offerTitles = [
        'Komplettset Gewebe 8×4 m inkl. Technik',
        'Styropor-Pool 6×3 m mit Einhängefolie',
        'Hotel-Wellness Pool 12×5 m',
        'Nachrüstung Salzelektrolyse & LED',
        'Stangenabdeckung 9×4 m',
        'Randsteine Naturstein-Optik',
        'Pool-Winterfest-Service',
        'Wartungsvertrag Wellnessanlage',
        'Ersatzfolie Alkorplan 1,5 mm',
        'Komplettset Lagernd 5×3 m',
        'Technik-Paket Premium',
        'Gartenpool Familie Berger',
        'Infinity-Edge Sonderanfertigung',
        'Poolhaus & Überdachung',
        'Renovierung Folie Bestandsbecken',
    ];
    $offerStatuses = ['draft', 'sent', 'accepted', 'rejected', 'expired'];
    $offerIds = [];

    for ($i = 0; $i < 15; $i++) {
        $customerId = $customerIds[$i % count($customerIds)];
        $status = $offerStatuses[$i % count($offerStatuses)];
        if ($i < 5) {
            $status = 'accepted';
        }
        $offerNumber = 'AN-' . date('Y') . str_pad($i + 1, 4, '0', STR_PAD_LEFT);
        $validUntil = date('Y-m-d', strtotime('+' . rand(14, 60) . ' days'));

        $subtotal = 0;
        $positions = [];
        $numPositions = rand(2, 5);
        for ($p = 0; $p < $numPositions; $p++) {
            $article = $pickArticle();
            if (!$article || (float) $article['selling_price'] <= 0) {
                continue;
            }
            $qty = $p === $numPositions - 1 ? rand(8, 40) : rand(1, 3);
            $price = (float) $article['selling_price'];
            $total = $price * $qty;
            $positions[] = ['desc' => $article['name'], 'qty' => $qty, 'unit' => $article['unit'] ?? 'Stk', 'price' => $price, 'total' => $total];
            $subtotal += $total;
        }
        if ($subtotal <= 0) {
            $subtotal = rand(28000, 65000);
            $positions[] = ['desc' => 'Pool-Komplettset (Demo)', 'qty' => 1, 'unit' => 'Stk', 'price' => $subtotal, 'total' => $subtotal];
        }

        $taxRate = 20;
        $taxAmount = round($subtotal * ($taxRate / 100), 2);
        $total = $subtotal + $taxAmount;

        $stmt = $pdo->prepare('INSERT INTO offers (offer_number, customer_id, user_id, title, status, valid_until,
                              subtotal, tax_rate, tax_amount, total_amount) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $stmt->execute([$offerNumber, $customerId, $employeeIds[$i % count($employeeIds)],
            $offerTitles[$i], $status, $validUntil, $subtotal, $taxRate, $taxAmount, $total]);
        $offerId = (int) $pdo->lastInsertId();
        $offerIds[] = $offerId;

        foreach ($positions as $posIdx => $pos) {
            $pdo->prepare('INSERT INTO offer_items (offer_id, position, description, quantity, unit, unit_price, total_price)
                VALUES (?, ?, ?, ?, ?, ?, ?)')->execute([
                $offerId, $posIdx + 1, $pos['desc'], $pos['qty'], $pos['unit'], $pos['price'], $pos['total'],
            ]);
        }
    }
    $stats['Angebote'] = count($offerIds);
    echo "<p class='success'>✓ " . count($offerIds) . " Angebote erstellt</p>";

    // =====================================================
    // 7. AUFTRÄGE
    // =====================================================
    echo "<h2>7. Aufträge</h2>";

    $orderStatuses = ['draft', 'confirmed', 'in_progress', 'completed', 'cancelled'];
    $orderIds = [];

    for ($i = 0; $i < 10; $i++) {
        $offerId = null;
        $customerId = $customerIds[$i % count($customerIds)];
        $title = $offerTitles[$i];
        $total = rand(28000, 75000);

        if ($i < 6) {
            $acceptedOffer = $pdo->query("SELECT id, customer_id, title, total_amount FROM offers WHERE status = 'accepted' LIMIT 1 OFFSET {$i}")->fetch(PDO::FETCH_ASSOC);
            if ($acceptedOffer) {
                $offerId = (int) $acceptedOffer['id'];
                $customerId = (int) $acceptedOffer['customer_id'];
                $title = $acceptedOffer['title'];
                $total = (float) $acceptedOffer['total_amount'];
            }
        }

        $orderNumber = 'AU-' . date('Y') . str_pad($i + 1, 4, '0', STR_PAD_LEFT);
        $status = $orderStatuses[min($i, count($orderStatuses) - 1)];
        $orderDate = date('Y-m-d', strtotime('-' . rand(5, 90) . ' days'));
        $deliveryDate = date('Y-m-d', strtotime($orderDate . ' +' . rand(30, 90) . ' days'));
        $subtotal = round($total / 1.2, 2);
        $taxAmount = round($total - $subtotal, 2);

        $stmt = $pdo->prepare('INSERT INTO orders (order_number, offer_id, customer_id, user_id, title, status,
                              order_date, delivery_date, subtotal, tax_rate, tax_amount, total_amount)
                              VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 20, ?, ?)');
        $stmt->execute([$orderNumber, $offerId, $customerId, $employeeIds[$i % count($employeeIds)],
            $title, $status, $orderDate, $deliveryDate, $subtotal, $taxAmount, $total]);
        $orderId = (int) $pdo->lastInsertId();
        $orderIds[] = $orderId;

        if ($offerId) {
            $offerItems = $pdo->query("SELECT * FROM offer_items WHERE offer_id = {$offerId}")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($offerItems as $pos) {
                $art = $pickArticle();
                $pdo->prepare('INSERT INTO order_items (order_id, article_id, position, description, quantity, unit, unit_price, total_price)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)')->execute([
                    $orderId, $art['id'] ?? null, $pos['position'], $pos['description'], $pos['quantity'],
                    $pos['unit'], $pos['unit_price'], $pos['total_price'],
                ]);
            }
        }
    }
    $stats['Aufträge'] = count($orderIds);
    echo "<p class='success'>✓ " . count($orderIds) . " Aufträge erstellt</p>";

    // =====================================================
    // 8. PROJEKTE
    // =====================================================
    echo "<h2>8. Projekte</h2>";

    $projectNames = [
        'Gartenpool Familie Moser 8×4 m',
        'Hotel Alpenblick Wellness-Becken',
        'Styropor-Pool Berger 6×3 m',
        'Villa Sonnenhof Infinity-Pool',
        'Immobilien Hofer Musterhaus',
        'Wellness Resort Kärnten Erweiterung',
    ];
    $projectStatuses = ['planning', 'active', 'active', 'completed', 'on_hold', 'active'];
    $projectIds = [];

    for ($i = 0; $i < 6; $i++) {
        $projectNumber = 'PRJ-' . date('Y') . str_pad($i + 1, 3, '0', STR_PAD_LEFT);
        $startDate = date('Y-m-d', strtotime('-' . rand(10, 120) . ' days'));
        $endDate = date('Y-m-d', strtotime($startDate . ' +' . rand(45, 120) . ' days'));
        $budget = rand(35000, 120000);

        $stmt = $pdo->prepare('INSERT INTO projects (project_number, customer_id, order_id, name, status,
                              start_date, end_date, budget, hourly_rate, manager_id, project_address)
                              VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $stmt->execute([
            $projectNumber, $customerIds[$i], $orderIds[$i] ?? null, $projectNames[$i], $projectStatuses[$i],
            $startDate, $endDate, $budget, 95, $employeeIds[0], $customers[$i][8] . ', ' . $customers[$i][9] . ' ' . $customers[$i][10],
        ]);
        $projectId = (int) $pdo->lastInsertId();
        $projectIds[] = $projectId;

        $tasks = [
            ['Baustelleneinrichtung', 'done', 8],
            ['Erdarbeiten & Aushub', 'in_progress', 24],
            ['Styroporstein-Montage', 'todo', 40],
            ['Technik & Verrohrung', 'todo', 16],
            ['Folienverlegung', 'todo', 12],
            ['Abnahme & Einweisung', 'todo', 4],
        ];
        foreach ($tasks as $t) {
            $pdo->prepare('INSERT INTO project_tasks (project_id, name, status, estimated_hours, assigned_to) VALUES (?, ?, ?, ?, ?)')
                ->execute([$projectId, $t[0], $t[1], $t[2], $employeeIds[array_rand($employeeIds)]]);
        }

        if (in_array($projectStatuses[$i], ['active', 'completed'], true)) {
            for ($z = 0; $z < rand(4, 12); $z++) {
                $date = date('Y-m-d', strtotime('-' . rand(1, 45) . ' days'));
                $duration = rand(120, 480);
                $startTime = $date . ' 07:30:00';
                $endTime = date('Y-m-d H:i:s', strtotime($startTime) + ($duration * 60));
                $pdo->prepare('INSERT INTO time_tracking (project_id, user_id, description, start_time, end_time, duration_minutes, hourly_rate, billable)
                    VALUES (?, ?, ?, ?, ?, ?, 95, 1)')->execute([
                    $projectId, $employeeIds[array_rand($employeeIds)], 'Arbeit am Projekt: ' . $projectNames[$i],
                    $startTime, $endTime, $duration,
                ]);
            }
        }

        if (demoTableExists($pdo, 'project_checklist_templates')) {
            $tpl = $pdo->query("SELECT id FROM project_checklist_templates WHERE slug = 'pool_standard' LIMIT 1")->fetchColumn();
            if ($tpl && demoTableExists($pdo, 'project_checklist_runs')) {
                $pdo->prepare('INSERT INTO project_checklist_runs (project_id, template_id, title, status, created_by) VALUES (?, ?, ?, ?, ?)')
                    ->execute([$projectId, $tpl, 'Poolbau-Checkliste', $i >= 3 ? 'done' : 'open', $employeeIds[0]]);
                $runId = (int) $pdo->lastInsertId();
                $tplItems = $pdo->query('SELECT title, sort_order FROM project_checklist_template_items WHERE template_id = ' . (int) $tpl)->fetchAll(PDO::FETCH_ASSOC);
                if (demoTableExists($pdo, 'project_checklist_run_items')) {
                    foreach ($tplItems as $ti) {
                        $done = $i >= 3 && $ti['sort_order'] <= 50 ? 1 : 0;
                        $pdo->prepare('INSERT INTO project_checklist_run_items (run_id, title, sort_order, is_done, done_by) VALUES (?, ?, ?, ?, ?)')
                            ->execute([$runId, $ti['title'], $ti['sort_order'], $done, $done ? $employeeIds[0] : null]);
                    }
                }
            }
        }
    }
    $stats['Projekte'] = count($projectIds);
    echo "<p class='success'>✓ " . count($projectIds) . " Projekte mit Zeiterfassung erstellt</p>";

    // =====================================================
    // 9. RECHNUNGEN, MAHNUNGEN, GUTSCHRIFTEN
    // =====================================================
    echo "<h2>9. Rechnungen & Mahnungen</h2>";

    $invoiceStatuses = [
        ['draft', 0.10], ['sent', 0.20], ['paid', 0.35], ['partially_paid', 0.10],
        ['overdue', 0.15], ['cancelled', 0.10],
    ];
    $invoiceIds = [];
    $creditNoteIds = [];
    $reminderCount = 0;

    for ($i = 0; $i < 20; $i++) {
        $rand = mt_rand() / mt_getrandmax();
        $cumulative = 0;
        $status = 'draft';
        foreach ($invoiceStatuses as $s) {
            $cumulative += $s[1];
            if ($rand <= $cumulative) {
                $status = $s[0];
                break;
            }
        }

        $customerId = $customerIds[$i % count($customerIds)];
        $orderId = $i < 8 ? $orderIds[$i] : null;
        $invoiceNumber = 'RE-' . date('Y') . str_pad($i + 1, 4, '0', STR_PAD_LEFT);
        $invoiceDate = date('Y-m-d', strtotime('-' . rand(1, 120) . ' days'));
        $dueDate = date('Y-m-d', strtotime($invoiceDate . ' +14 days'));
        $subtotal = rand(5000, 45000);
        $taxAmount = round($subtotal * 0.2, 2);
        $total = $subtotal + $taxAmount;
        $paidAmount = 0;
        $paidDate = null;

        if ($status === 'paid') {
            $paidAmount = $total;
            $paidDate = date('Y-m-d', strtotime($invoiceDate . ' +' . rand(1, 10) . ' days'));
        } elseif ($status === 'partially_paid') {
            $paidAmount = round($total * (rand(30, 70) / 100), 2);
        } elseif ($status === 'overdue') {
            $dueDate = date('Y-m-d', strtotime('-' . rand(15, 45) . ' days'));
        }

        $pdo->prepare('INSERT INTO invoices (invoice_number, customer_id, order_id, user_id, title, status,
            invoice_date, due_date, paid_date, subtotal, tax_rate, tax_amount, total_amount, paid_amount)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 20, ?, ?, ?)')->execute([
            $invoiceNumber, $customerId, $orderId, $employeeIds[$i % count($employeeIds)],
            'Rechnung Poolbau-Leistungen', $status, $invoiceDate, $dueDate, $paidDate,
            $subtotal, $taxAmount, $total, $paidAmount,
        ]);
        $invoiceId = (int) $pdo->lastInsertId();
        $invoiceIds[] = $invoiceId;

        for ($p = 0; $p < rand(2, 4); $p++) {
            $article = $pickArticle();
            $qty = rand(1, 3);
            $price = (float) ($article['selling_price'] ?? 100);
            $pdo->prepare('INSERT INTO invoice_items (invoice_id, position, description, quantity, unit, unit_price, total_price)
                VALUES (?, ?, ?, ?, ?, ?, ?)')->execute([
                $invoiceId, $p + 1, $article['name'] ?? 'Pool-Leistung', $qty, 'Stk', $price, $price * $qty,
            ]);
        }

        if ($paidAmount > 0) {
            $pdo->prepare('INSERT INTO payments (invoice_id, amount, payment_date, payment_method, reference)
                VALUES (?, ?, ?, "bank_transfer", ?)')->execute([
                $invoiceId, $paidAmount, $paidDate ?? date('Y-m-d'), 'Überweisung ' . $invoiceNumber,
            ]);
        }

        if ($status === 'overdue' && demoTableExists($pdo, 'reminders')) {
            $fee = 5.0;
            $pdo->prepare('INSERT INTO reminders (invoice_id, reminder_number, reminder_level, reminder_date, due_date, reminder_fee, total_amount, status)
                VALUES (?, ?, 1, ?, ?, ?, ?, "sent")')->execute([
                $invoiceId, 'MA-' . $invoiceNumber, date('Y-m-d', strtotime('-7 days')), $dueDate, $fee, $total + $fee,
            ]);
            $reminderCount++;
        }

        if ($status === 'cancelled') {
            $cnNumber = 'GS-' . date('Y') . str_pad(count($creditNoteIds) + 1, 4, '0', STR_PAD_LEFT);
            $pdo->prepare('INSERT INTO credit_notes (credit_note_number, invoice_id, customer_id, user_id, reason, status, credit_date, total_amount)
                VALUES (?, ?, ?, ?, ?, "sent", ?, ?)')->execute([
                $cnNumber, $invoiceId, $customerId, $employeeIds[0], 'Stornierung laut Kundenwunsch', $invoiceDate, $total,
            ]);
            $cnId = (int) $pdo->lastInsertId();
            $creditNoteIds[] = $cnId;
            $pdo->prepare('INSERT INTO credit_note_items (credit_note_id, position, description, quantity, unit, unit_price, total_price)
                VALUES (?, 1, ?, 1, "Stk", ?, ?)')->execute([$cnId, 'Gutschrift Rechnung ' . $invoiceNumber, $total, $total]);
        }
    }
    $stats['Rechnungen'] = count($invoiceIds);
    $stats['Mahnungen'] = $reminderCount;
    $stats['Gutschriften'] = count($creditNoteIds);
    echo "<p class='success'>✓ " . count($invoiceIds) . " Rechnungen, {$reminderCount} Mahnungen, " . count($creditNoteIds) . " Gutschriften</p>";

    // =====================================================
    // 10. LIEFERSCHEINE & AUSFOLGESCHEINE
    // =====================================================
    echo "<h2>10. Lieferscheine & Ausfolgescheine</h2>";
    $deliveryCount = 0;
    $issueSlipCount = 0;

    if (demoTableExists($pdo, 'delivery_notes')) {
        for ($i = 0; $i < 6; $i++) {
            $dnNumber = 'LS-' . date('Y') . str_pad($i + 1, 4, '0', STR_PAD_LEFT);
            $orderId = $orderIds[$i] ?? null;
            $customerId = $customerIds[$i];
            $subtotal = rand(800, 12000);
            $tax = round($subtotal * 0.2, 2);
            $total = $subtotal + $tax;
            $pdo->prepare('INSERT INTO delivery_notes (delivery_note_number, order_id, customer_id, project_id, user_id, title, status, delivery_date, subtotal, tax_rate, tax_amount, total_amount)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 20, ?, ?)')->execute([
                $dnNumber, $orderId, $customerId, $projectIds[$i] ?? null, $employeeIds[$i % count($employeeIds)],
                'Material Poolbau', ['draft', 'sent', 'delivered'][$i % 3], date('Y-m-d', strtotime('-' . rand(1, 30) . ' days')),
                $subtotal, $tax, $total,
            ]);
            $dnId = (int) $pdo->lastInsertId();
            $deliveryCount++;

            for ($p = 0; $p < rand(2, 4); $p++) {
                $article = $pickArticle();
                $qty = rand(1, 10);
                $price = (float) ($article['selling_price'] ?? 50);
                $pdo->prepare('INSERT INTO delivery_note_items (delivery_note_id, article_id, position, description, quantity, unit, unit_price, total_price)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)')->execute([
                    $dnId, $article['id'], $p + 1, $article['name'], $qty, $article['unit'] ?? 'Stk', $price, $price * $qty,
                ]);
            }

            if (demoTableExists($pdo, 'issue_slips') && $i < 4) {
                $isNumber = 'AF-' . date('Y') . str_pad($i + 1, 4, '0', STR_PAD_LEFT);
                $pdo->prepare('INSERT INTO issue_slips (issue_slip_number, delivery_note_id, order_id, project_id, customer_id, status, created_by)
                    VALUES (?, ?, ?, ?, ?, ?, ?)')->execute([
                    $isNumber, $dnId, $orderId, $projectIds[$i] ?? null, $customerId,
                    ['draft', 'released', 'completed'][$i % 3], $employeeIds[0],
                ]);
                $isId = (int) $pdo->lastInsertId();
                $issueSlipCount++;
                $dnItems = $pdo->query('SELECT id, article_id, description, quantity FROM delivery_note_items WHERE delivery_note_id = ' . $dnId)->fetchAll(PDO::FETCH_ASSOC);
                foreach ($dnItems as $di) {
                    if (empty($di['article_id'])) {
                        continue;
                    }
                    $scanCode = 'SC-' . $isId . '-' . $di['article_id'] . '-' . substr(md5((string) microtime(true)), 0, 6);
                    $pdo->prepare('INSERT INTO issue_slip_items (issue_slip_id, delivery_note_item_id, article_id, description, scan_code, required_qty, issued_qty)
                        VALUES (?, ?, ?, ?, ?, ?, ?)')->execute([
                        $isId, $di['id'], $di['article_id'], $di['description'], $scanCode,
                        $di['quantity'], $i % 3 === 2 ? $di['quantity'] : 0,
                    ]);
                }
            }
        }
    }
    $stats['Lieferscheine'] = $deliveryCount;
    $stats['Ausfolgescheine'] = $issueSlipCount;
    echo "<p class='success'>✓ {$deliveryCount} Lieferscheine, {$issueSlipCount} Ausfolgescheine</p>";

    // =====================================================
    // 11. WARTUNG & ANLAGEN
    // =====================================================
    echo "<h2>11. Wartung & Anlagen</h2>";
    $equipmentCount = 0;

    if (demoTableExists($pdo, 'equipment')) {
        $equipments = [
            ['Filteranlage Pro 600', 'Filteranlage', 'Speck', 'Badu Pro', 'SP-2024-001'],
            ['Salzelektrolyse Compact', 'Salzelektrolyse', 'Bayrol', 'Salt Comfort', 'BC-2023-045'],
            ['Wärmepumpe 9 kW', 'Wärmepumpe', 'Zodiac', 'Red Line 9', 'Z9-2024-012'],
            ['Poolroboter Dolphin', 'Reinigung', 'Maytronics', 'Dolphin S200', 'DS200-8891'],
            ['pH-Regelung automatisch', 'Mess- & Regeltechnik', 'BWT', 'Pool Manager', 'PM-2025-003'],
        ];
        $eqStmt = $pdo->prepare('INSERT INTO equipment (customer_id, project_id, name, device_type, manufacturer, model, serial_number,
            installation_date, location, maintenance_interval_months, last_maintenance_date, next_maintenance_date, status, created_by)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 12, ?, ?, "active", ?)');
        foreach ($equipments as $idx => $eq) {
            $install = date('Y-m-d', strtotime('-' . rand(30, 400) . ' days'));
            $last = date('Y-m-d', strtotime('-' . rand(1, 180) . ' days'));
            $next = date('Y-m-d', strtotime($last . ' +12 months'));
            $eqStmt->execute([
                $customerIds[$idx], $projectIds[$idx] ?? null, $eq[0], $eq[1], $eq[2], $eq[3], $eq[4],
                $install, 'Technikraum / Poolhaus', $last, $next, $employeeIds[0],
            ]);
            $equipmentCount++;
        }

        if (demoTableExists($pdo, 'maintenance_reminders')) {
            $eqRows = $pdo->query('SELECT id, customer_id FROM equipment LIMIT 3')->fetchAll(PDO::FETCH_ASSOC);
            foreach ($eqRows as $eq) {
                $pdo->prepare('INSERT INTO maintenance_reminders (equipment_id, customer_id, scheduled_date, contact_method, status)
                    VALUES (?, ?, ?, "email", "pending")')->execute([
                    $eq['id'], $eq['customer_id'], date('Y-m-d', strtotime('+' . rand(7, 30) . ' days')),
                ]);
            }
        }

        if (demoTableExists($pdo, 'maintenance_contracts')) {
            for ($i = 0; $i < 3; $i++) {
                $pdo->prepare('INSERT INTO maintenance_contracts (customer_id, title, start_date, end_date, visits_per_year, amount_net, billing_interval, status, next_billing_date)
                    VALUES (?, ?, ?, ?, 4, ?, "yearly", "active", ?)')->execute([
                    $customerIds[$i + 3], 'Pool-Wartungsvertrag Premium', date('Y-01-01'), date('Y-12-31'),
                    rand(800, 2400), date('Y-m-d', strtotime('+30 days')),
                ]);
            }
        }

        if (demoTableExists($pdo, 'crm_appointments')) {
            for ($i = 0; $i < 4; $i++) {
                $start = date('Y-m-d H:i:s', strtotime('+' . rand(2, 20) . ' days 09:00:00'));
                $pdo->prepare('INSERT INTO crm_appointments (customer_id, project_id, title, starts_at, ends_at, assigned_to, status, created_by)
                    VALUES (?, ?, ?, ?, ?, ?, "planned", ?)')->execute([
                    $customerIds[$i], $projectIds[$i] ?? null, 'Wartungstermin / Baustellenbesuch',
                    $start, date('Y-m-d H:i:s', strtotime($start . ' +2 hours')),
                    $employeeIds[$i % count($employeeIds)], $employeeIds[0],
                ]);
            }
        }
    }
    $stats['Anlagen'] = $equipmentCount;
    echo "<p class='success'>✓ {$equipmentCount} Anlagen mit Wartungsdaten</p>";

    // =====================================================
    // 12. BESTELLUNGEN & LAGER
    // =====================================================
    echo "<h2>12. Bestellungen & Lager</h2>";

    $poIds = [];
    $poStatuses = ['draft', 'sent', 'confirmed', 'received'];
    for ($i = 0; $i < 8; $i++) {
        $subtotal = rand(800, 15000);
        $tax = round($subtotal * 0.2, 2);
        $total = $subtotal + $tax;
        $orderDate = date('Y-m-d', strtotime('-' . rand(1, 60) . ' days'));
        $pdo->prepare('INSERT INTO purchase_orders (order_number, supplier_id, project_id, status, order_date, expected_delivery, subtotal, tax_rate, tax_amount, total_amount, user_id)
            VALUES (?, ?, ?, ?, ?, ?, ?, 20, ?, ?, ?)')->execute([
            'BE-' . date('Y') . str_pad($i + 1, 4, '0', STR_PAD_LEFT),
            $supplierIds[$i % count($supplierIds)], $projectIds[$i % count($projectIds)] ?? null,
            $poStatuses[$i % count($poStatuses)], $orderDate,
            date('Y-m-d', strtotime($orderDate . ' +14 days')), $subtotal, $tax, $total, $employeeIds[0],
        ]);
        $poId = (int) $pdo->lastInsertId();
        $poIds[] = $poId;

        for ($p = 0; $p < rand(2, 4); $p++) {
            $article = $pdo->query('SELECT id, name, purchase_price FROM articles WHERE purchase_price > 0 ORDER BY RAND() LIMIT 1')->fetch(PDO::FETCH_ASSOC);
            if (!$article) {
                continue;
            }
            $qty = rand(5, 30);
            $price = (float) $article['purchase_price'];
            $pdo->prepare('INSERT INTO purchase_order_items (order_id, article_id, position, description, quantity, unit, unit_price, total_price)
                VALUES (?, ?, ?, ?, ?, "Stk", ?, ?)')->execute([
                $poId, $article['id'], $p + 1, $article['name'], $qty, $price, $price * $qty,
            ]);
        }
    }

    $stockMoveCount = 0;
    if (demoTableExists($pdo, 'stock_movements')) {
        $stockArticles = $pdo->query('SELECT id, stock_quantity, purchase_price FROM articles WHERE stock_quantity > 0 LIMIT 15')->fetchAll(PDO::FETCH_ASSOC);
        foreach ($stockArticles as $sa) {
            $old = (float) $sa['stock_quantity'];
            $delta = rand(1, 5);
            $new = $old + $delta;
            $pdo->prepare('INSERT INTO stock_movements (article_id, movement_type, quantity, old_stock, new_stock, reference_type, user_id, notes)
                VALUES (?, "in", ?, ?, ?, "purchase_order", ?, ?)')->execute([
                $sa['id'], $delta, $old, $new, $employeeIds[0], 'Wareneingang Demo',
            ]);
            $pdo->prepare('UPDATE articles SET stock_quantity = ? WHERE id = ?')->execute([$new, $sa['id']]);
            $stockMoveCount++;
        }
    }
    $stats['Bestellungen'] = count($poIds);
    $stats['Lagerbewegungen'] = $stockMoveCount;
    echo "<p class='success'>✓ " . count($poIds) . " Bestellungen, {$stockMoveCount} Lagerbewegungen</p>";

    // =====================================================
    // 13. KASSABUCH
    // =====================================================
    echo "<h2>13. Kassabuch</h2>";
    $cashbookCount = 0;

    if (demoTableExists($pdo, 'cashbook')) {
        $balance = 500.0;
        $entries = [
            ['expense', 'Büromaterial', 45.80, 'Büro'],
            ['expense', 'Tanken Baustelle', 78.50, 'Fahrzeug'],
            ['income', 'Baranzahlung Kleinreparatur', 120.00, 'Service'],
            ['expense', 'Werkzeug', 89.90, 'Material'],
            ['income', 'Baranzahlung Wasserpflege-Set', 34.90, 'Verkauf'],
            ['expense', 'Parkgebühr Baustelle', 12.00, 'Reise'],
        ];
        $cbStmt = $pdo->prepare('INSERT INTO cashbook (booking_number, date, description, type, amount, opening_balance, closing_balance, category, user_id)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
        foreach ($entries as $idx => $e) {
            $amount = $e[2];
            $opening = $balance;
            $balance = $e[0] === 'income' ? $balance + $amount : $balance - $amount;
            $cbStmt->execute([
                'KB-' . date('Y') . str_pad($idx + 1, 4, '0', STR_PAD_LEFT),
                date('Y-m-d', strtotime('-' . ($idx + 1) * 3 . ' days')),
                $e[1], $e[0], $amount, $opening, $balance, $e[3], $employeeIds[0],
            ]);
            $cashbookCount++;
        }
    }
    $stats['Kassabuch'] = $cashbookCount;
    echo "<p class='success'>✓ {$cashbookCount} Kassabuch-Einträge</p>";

    // =====================================================
    // 14. AUSGABEN
    // =====================================================
    echo "<h2>14. Ausgaben</h2>";

    $expenseCategories = ['Büromaterial', 'Reisekosten', 'Werkzeug', 'Marketing', 'Versicherung', 'Fortbildung'];
    $expenseCount = 0;
    for ($i = 0; $i < 12; $i++) {
        $category = $expenseCategories[$i % count($expenseCategories)];
        $amount = rand(50, 2500);
        $tax = round($amount * 0.2, 2);
        $pdo->prepare('INSERT INTO expenses (expense_number, project_id, category, description, amount, tax_rate, tax_amount, total_amount, expense_date, supplier_name, status, user_id)
            VALUES (?, ?, ?, ?, ?, 20, ?, ?, ?, ?, ?, ?)')->execute([
            'AUS-' . date('Y') . str_pad($i + 1, 4, '0', STR_PAD_LEFT),
            $projectIds[$i % count($projectIds)] ?? null, $category,
            'Demo-Ausgabe: ' . $category, $amount, $tax, $amount + $tax,
            date('Y-m-d', strtotime('-' . rand(1, 90) . ' days')),
            $suppliers[$i % count($suppliers)][1], ['draft', 'approved', 'booked'][$i % 3], $employeeIds[0],
        ]);
        $expenseCount++;
    }
    $stats['Ausgaben'] = $expenseCount;
    echo "<p class='success'>✓ {$expenseCount} Ausgaben erstellt</p>";

    // =====================================================
    // 15. DEMO-FIRMENDATEN
    // =====================================================
    echo "<h2>15. Demo-Firmendaten</h2>";
    demoApplyPoolCompanySettings($pdo);
    echo "<p class='success'>✓ Demo-Firmendaten gesetzt (ohne Secrets)</p>";

    // =====================================================
    // ABSCHLUSS
    // =====================================================
    echo '<hr>';
    echo "<h1 style='color: #28a745;'>✓ Demodaten erfolgreich erstellt!</h1>";
    echo "<div class='stats'>";
    foreach ($stats as $label => $count) {
        echo "<div class='stat-card'><div class='stat-number'>{$count}</div><div class='stat-label'>{$label}</div></div>";
    }
    echo '</div>';

    echo '<h2>Login-Daten</h2><table>';
    echo '<tr><th>Rolle</th><th>Benutzername</th><th>Passwort</th></tr>';
    echo '<tr><td>Administrator</td><td>admin</td><td>admin123</td></tr>';
    echo '<tr><td>Demo</td><td>demo</td><td>demo</td></tr>';
    echo '<tr><td>Manager</td><td>marco.huber</td><td>demo123</td></tr>';
    echo '<tr><td>Mitarbeiter</td><td>sandra.klein</td><td>demo123</td></tr>';
    echo '</table>';
    echo "<p style='margin-top: 30px;'><a href='index.php' class='btn btn-success'>→ Zum Dashboard</a>";
    echo "<a href='login.php' class='btn'>Zum Login</a></p>";

} catch (Exception $e) {
    echo "<h2 style='color: #dc3545;'>✗ Fehler beim Erstellen der Demodaten</h2>";
    echo "<p class='error'>" . htmlspecialchars($e->getMessage()) . '</p>';
    echo '<pre>' . htmlspecialchars($e->getTraceAsString()) . '</pre>';
}

echo '</div></body></html>';
