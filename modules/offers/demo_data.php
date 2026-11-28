<?php
/**
 * CRM & ERP System - Demodaten Generator
 * Erstellt realistische Testdaten für ein Haustechnik-Unternehmen
 */

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/config/db_config.php';

echo "<!DOCTYPE html>
<html lang='de'>
<head>
    <meta charset='UTF-8'>
    <title>CRM & ERP - Demodaten</title>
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
        .btn-danger { background: #dc3545; }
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
<h1>🏗️ Demodaten Generator</h1>";

// Nur ausführen wenn bestätigt
if (!isset($_POST['confirm'])) {
    echo "<p>Dieses Skript erstellt umfangreiche Demodaten für das CRM & ERP System.</p>";
    echo "<div class='info'>";
    echo "<strong>Folgende Daten werden erstellt:</strong><br>";
    echo "• 10 Kunden mit Kontakten<br>";
    echo "• 5 Mitarbeiter (Benutzer)<br>";
    echo "• 15 Angebote (verschiedene Status)<br>";
    echo "• 10 Aufträge<br>";
    echo "• 5 Projekte mit Zeiterfassung<br>";
    echo "• 20 Rechnungen (Entwurf, Versendet, Bezahlt, Überfällig, Storniert)<br>";
    echo "• 10 Lieferanten<br>";
    echo "• 30 Artikel in verschiedenen Kategorien<br>";
    echo "• 8 Bestellungen<br>";
    echo "• 15 Ausgaben mit Belegen<br>";
    echo "</div>";
    echo "<form method='POST'>";
    echo "<p><label><input type='checkbox' name='clear_existing' value='1'> Bestehende Demodaten zuerst löschen</label></p>";
    echo "<button type='submit' name='confirm' value='1' class='btn btn-success'>✓ Demodaten erstellen</button>";
    echo "<a href='index.php' class='btn'>Abbrechen</a>";
    echo "</form>";
    echo "</div></body></html>";
    exit;
}

try {
    $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4";
    $pdo = new PDO($dsn, DB_USER, DB_PASS);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    echo "<p class='success'>✓ Datenbankverbindung hergestellt</p>";
    
    $stats = [];
    
    // =====================================================
    // BESTEHENDE DATEN LÖSCHEN (optional)
    // =====================================================
    if (isset($_POST['clear_existing']) && $_POST['clear_existing'] == '1') {
        echo "<h2>Bestehende Demodaten löschen</h2>";
        
        $tables = ['time_tracking', 'project_tasks', 'projects', 'credit_note_items', 'credit_notes', 
                   'payments', 'invoice_items', 'invoices', 'purchase_order_items', 'purchase_orders',
                   'stock_movements', 'articles', 'order_items', 'orders', 'offer_items', 'offers',
                   'customer_notes', 'customer_contacts', 'customers', 'suppliers', 'expenses',
                   'article_categories', 'expense_categories'];
        
        foreach ($tables as $table) {
            try {
                $pdo->exec("DELETE FROM {$table} WHERE 1=1");
            } catch (Exception $e) {
                // Tabelle existiert möglicherweise nicht
            }
        }
        
        // Benutzer außer admin löschen
        $pdo->exec("DELETE FROM users WHERE username != 'admin'");
        
        echo "<p class='success'>✓ Bestehende Demodaten gelöscht</p>";
    }
    
    // =====================================================
    // 1. MITARBEITER (Benutzer)
    // =====================================================
    echo "<h2>1. Mitarbeiter erstellen</h2>";
    
    $employees = [
        ['max.mustermann', 'max@zm-gt.at', 'Max', 'Mustermann', 'manager', 'manager123'],
        ['anna.schmidt', 'anna@zm-gt.at', 'Anna', 'Schmidt', 'user', 'user123'],
        ['thomas.weber', 'thomas@zm-gt.at', 'Thomas', 'Weber', 'user', 'user123'],
        ['sabine.meyer', 'sabine@zm-gt.at', 'Sabine', 'Meyer', 'user', 'user123'],
        ['klaus.fischer', 'klaus@zm-gt.at', 'Klaus', 'Fischer', 'user', 'user123'],
    ];
    
    $employeeIds = [];
    foreach ($employees as $emp) {
        $hash = password_hash($emp[5], PASSWORD_DEFAULT);
        $stmt = $pdo->prepare("INSERT IGNORE INTO users (username, email, password_hash, first_name, last_name, role) 
                               VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->execute([$emp[0], $emp[1], $hash, $emp[2], $emp[3], $emp[4]]);
        $employeeIds[] = $pdo->lastInsertId() ?: $pdo->query("SELECT id FROM users WHERE username = '{$emp[0]}'")->fetchColumn();
    }
    
    $stats['Mitarbeiter'] = count($employeeIds);
    echo "<p class='success'>✓ " . count($employeeIds) . " Mitarbeiter erstellt</p>";
    
    // =====================================================
    // 2. KUNDEN
    // =====================================================
    echo "<h2>2. Kunden erstellen</h2>";
    
    $customers = [
        ['K-2024-001', 'Müller GmbH', 'Herr', 'Hans', 'Müller', 'hans.mueller@mueller-gmbh.de', '0711-123456', '0171-1234567', 
         'Industriestr. 15', '70173', 'Stuttgart', 'DE123456789', 'Musterstraße 1', '70173', 'Stuttgart'],
        ['K-2024-002', 'Schneider Bau AG', 'Frau', 'Maria', 'Schneider', 'maria@schneider-bau.de', '089-987654', '0172-9876543',
         'Baustraße 42', '80331', 'München', 'DE987654321', 'Hauptstraße 10', '80331', 'München'],
        ['K-2024-003', 'Bauer Heizungstechnik', 'Herr', 'Peter', 'Bauer', 'p.bauer@bauer-heizung.de', '030-456789', '0173-4567890',
         'Heizungsweg 8', '10115', 'Berlin', 'DE456789123', 'Wärmeallee 5', '10115', 'Berlin'],
        ['K-2024-004', 'Wohnbau Franken GmbH', 'Herr', 'Klaus', 'Frank', 'klaus@wohnbau-franken.de', '0911-112233', '0174-1122334',
         'Baustraße 25', '90402', 'Nürnberg', 'DE112233445', 'Bauhof 12', '90402', 'Nürnberg'],
        ['K-2024-005', 'Sanitär Meisterbetrieb Weber', 'Frau', 'Lisa', 'Weber', 'lisa@sanitaer-weber.de', '0221-556677', '0175-5566778',
         'Sanitärweg 3', '50667', 'Köln', 'DE556677889', 'Wasserstraße 7', '50667', 'Köln'],
        ['K-2024-006', 'Haustechnik Schmidt & Co', 'Herr', 'Thomas', 'Schmidt', 'thomas@haustechnik-schmidt.de', '069-998877', '0176-9988776',
         'Technikstraße 18', '60311', 'Frankfurt', 'DE998877665', 'Industrieallee 22', '60311', 'Frankfurt'],
        ['K-2024-007', 'Energieeffizienz Berger', 'Frau', 'Sarah', 'Berger', 'sarah@energie-berger.de', '040-334455', '0177-3344556',
         'Energiestraße 9', '20095', 'Hamburg', 'DE334455667', 'Grünweg 14', '20095', 'Hamburg'],
        ['K-2024-008', 'Klimasysteme Hoffmann', 'Herr', 'Michael', 'Hoffmann', 'michael@klima-hoffmann.de', '0211-778899', '0178-7788990',
         'Klimaweg 12', '40213', 'Düsseldorf', 'DE778899001', 'Kälteallee 8', '40213', 'Düsseldorf'],
        ['K-2024-009', 'Installationsbetrieb Klein', 'Frau', 'Petra', 'Klein', 'petra@installation-klein.de', '0351-223344', '0179-2233445',
         'Installationsstraße 6', '01067', 'Dresden', 'DE223344556', 'Werkstattweg 3', '01067', 'Dresden'],
        ['K-2024-010', 'Gebäudetechnik Groß GmbH', 'Herr', 'Wolfgang', 'Groß', 'wolfgang@gebaeudetechnik-gross.de', '0721-667788', '0160-6677889',
         'Technikpark 30', '76133', 'Karlsruhe', 'DE667788990', 'Industriepark 15', '76133', 'Karlsruhe'],
    ];
    
    $customerIds = [];
    foreach ($customers as $i => $c) {
        $stmt = $pdo->prepare("INSERT INTO customers (customer_number, company_name, salutation, first_name, last_name, 
                              email, phone, mobile, street, zip_code, city, vat_id, 
                              billing_street, billing_zip_code, billing_city, status, assigned_to) 
                              VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'active', ?)");
        $stmt->execute([$c[0], $c[1], $c[2], $c[3], $c[4], $c[5], $c[6], $c[7], $c[8], $c[9], $c[10], $c[11], 
                        $c[12], $c[13], $c[14], $employeeIds[$i % count($employeeIds)]]);
        $customerIds[] = $pdo->lastInsertId();
        
        // Kontakt hinzufügen
        $contactStmt = $pdo->prepare("INSERT INTO customer_contacts (customer_id, salutation, first_name, last_name, 
                                     email, phone, is_main_contact) VALUES (?, ?, ?, ?, ?, ?, 1)");
        $contactStmt->execute([$customerIds[$i], $c[2], $c[3], $c[4], $c[5], $c[6]]);
    }
    
    $stats['Kunden'] = count($customerIds);
    echo "<p class='success'>✓ " . count($customerIds) . " Kunden mit Kontakten erstellt</p>";
    
    // =====================================================
    // 3. ARTIKEL & KATEGORIEN
    // =====================================================
    echo "<h2>3. Artikelstamm erstellen</h2>";
    
    $articles = [
        // Heizung
        ['HEIZ-001', 'Gasbrenner GB 20', 'Leistungsstarker Gasbrenner für Industrieanlagen', 'Heizung', 850.00, 1200.00, 15],
        ['HEIZ-002', 'Heizkörper HK 500', 'Stahlheizkörper 500x1000mm', 'Heizung', 120.00, 189.00, 50],
        ['HEIZ-003', 'Thermostat digital', 'Programmierbarer Raumthermostat', 'Heizung', 45.00, 79.00, 30],
        ['HEIZ-004', 'Pumpe Umwälzpumpe UP 25-60', 'Hocheffiziente Umwälzpumpe', 'Heizung', 180.00, 289.00, 20],
        ['HEIZ-005', 'Ausdehnungsgefäß 50L', 'Membranausdehnungsgefäß', 'Heizung', 65.00, 99.00, 25],
        // Sanitär
        ['SAN-001', 'Waschtischarmatur Modern', 'Einhebelmischer Chrom', 'Sanitär', 85.00, 149.00, 40],
        ['SAN-002', 'Duscharmatur Thermostat', 'Thermostatische Duscharmatur', 'Sanitär', 120.00, 199.00, 25],
        ['SAN-003', 'WC-Komplettset', 'Spülrandloses WC mit Soft-Close', 'Sanitär', 180.00, 299.00, 15],
        ['SAN-004', 'Waschbecken 60cm', 'Keramikwaschbecken mit Hahnloch', 'Sanitär', 95.00, 159.00, 20],
        ['SAN-005', 'Duschtasse 90x90', 'Quadratische Duschtasse flach', 'Sanitär', 140.00, 229.00, 12],
        ['SAN-006', 'Abflussrohr DN 50', 'PVC-Abflussrohr 2m', 'Sanitär', 8.00, 15.00, 100],
        // Elektro
        ['ELEK-001', 'Sicherungsautomat 16A', 'LS-Schalter B16A', 'Elektro', 12.00, 22.00, 80],
        ['ELEK-002', 'Verteilerkasten 12-fach', 'Unterputz-Verteiler', 'Elektro', 45.00, 79.00, 20],
        ['ELEK-003', 'Kabel NYM-J 3x1.5', 'Mantelleitung 100m Ring', 'Elektro', 65.00, 99.00, 30],
        ['ELEK-004', 'Steckdose Schuko', 'Unterputz-Steckdose weiß', 'Elektro', 3.50, 7.90, 200],
        ['ELEK-005', 'Lichtschalter Serienschalter', 'Unterputz-Schalter weiß', 'Elektro', 4.00, 8.90, 150],
        // Lüftung
        ['LUEF-001', 'Lüfter axial 100mm', 'Abluftventilator mit Nachlauf', 'Lüftung', 35.00, 59.00, 25],
        ['LUEF-002', 'Rohrlüfter 125mm', 'Inline-Rohrventilator', 'Lüftung', 55.00, 89.00, 18],
        ['LUEF-003', 'Lüftungsgitter 150x150', 'Kunststoff-Abluftgitter', 'Lüftung', 8.00, 15.00, 40],
        // Werkzeuge
        ['WERK-001', 'Rohrzange 10"', 'Schwedische Rohrzange', 'Werkzeuge', 25.00, 45.00, 10],
        ['WERK-002', 'Wasserwaage 60cm', 'Aluminium-Wasserwaage', 'Werkzeuge', 15.00, 29.00, 15],
        ['WERK-003', 'Bohrmaschine Akku', '18V Akku-Bohrschrauber', 'Werkzeuge', 120.00, 199.00, 8],
        // Material
        ['MAT-001', 'Dämmwolle 100mm', 'Mineralwolle Dämmung', 'Material', 12.00, 22.00, 60],
        ['MAT-002', 'Klebeband Aluminium', 'Alu-Klebeband 50mm x 50m', 'Material', 8.00, 15.00, 40],
        ['MAT-003', 'Dichtmasse Silikon', 'Silikondichtmasse transparent', 'Material', 6.00, 12.00, 50],
        // Dienstleistung
        ['DL-001', 'Montagearbeitsstunde', 'Montagearbeit durch Fachpersonal', 'Dienstleistung', 45.00, 85.00, 9999],
        ['DL-002', 'Planungsleistung', 'Technische Planung und Beratung', 'Dienstleistung', 65.00, 120.00, 9999],
        ['DL-003', 'Notdienst Pauschal', 'Bereitschaft und Anfahrt Notdienst', 'Dienstleistung', 80.00, 150.00, 9999],
        ['DL-004', 'Wartungsvertrag/Jahr', 'Jährliche Wartung Heizung', 'Dienstleistung', 120.00, 220.00, 9999],
    ];
    
    $articleIds = [];
    foreach ($articles as $a) {
        // Kategorie-ID finden
        $catStmt = $pdo->prepare("SELECT id FROM article_categories WHERE name = ?");
        $catStmt->execute([$a[3]]);
        $catId = $catStmt->fetchColumn();
        
        if (!$catId) {
            $pdo->prepare("INSERT INTO article_categories (name) VALUES (?)");
            $pdo->prepare("INSERT INTO article_categories (name) VALUES (?)");
            $insertCat = $pdo->prepare("INSERT INTO article_categories (name) VALUES (?)");
            $insertCat->execute([$a[3]]);
            $catId = $pdo->lastInsertId();
        }
        
        $stmt = $pdo->prepare("INSERT INTO articles (article_number, name, description, category_id, 
                              purchase_price, selling_price, stock_quantity, unit, is_active) 
                              VALUES (?, ?, ?, ?, ?, ?, ?, 'Stk', 1)");
        $stmt->execute([$a[0], $a[1], $a[2], $catId, $a[4], $a[5], $a[6]]);
        $articleIds[] = $pdo->lastInsertId();
    }
    
    $stats['Artikel'] = count($articleIds);
    echo "<p class='success'>✓ " . count($articleIds) . " Artikel erstellt</p>";
    
    // =====================================================
    // 4. LIEFERANTEN
    // =====================================================
    echo "<h2>4. Lieferanten erstellen</h2>";
    
    $suppliers = [
        ['L-001', 'Großhandel Heizung GmbH', 'Herr Müller', 'vertrieb@grosshandel-heizung.de', '0711-555111', 'Heizungsstraße 5', '70173', 'Stuttgart', '14 Tage'],
        ['L-002', 'Sanitär Fachhandel Süd', 'Frau Schmidt', 'info@sanitaer-sued.de', '089-444222', 'Sanitärweg 12', '80331', 'München', '30 Tage'],
        ['L-003', 'Elektro Großhandel Nord', 'Herr Weber', 'bestellung@elektro-nord.de', '040-333777', 'Elektrostraße 8', '20095', 'Hamburg', '14 Tage'],
        ['L-004', 'Lüftungstechnik Zentrale', 'Frau Meyer', 'verkauf@lueftung-zentrale.de', '030-222888', 'Lüftungsallee 3', '10115', 'Berlin', '7 Tage'],
        ['L-005', 'Werkzeug & Maschinen AG', 'Herr Fischer', 'export@werkzeug-ag.de', '0221-111999', 'Werkzeugstraße 25', '50667', 'Köln', '30 Tage'],
        ['L-006', 'Baustoffe Direkt', 'Frau Bauer', 'bestellung@baustoffe-direkt.de', '069-666333', 'Baustoffweg 18', '60311', 'Frankfurt', 'Sofort'],
        ['L-007', 'Klima & Kälte Systeme', 'Herr Keller', 'info@klima-kaelte.de', '0211-777444', 'Klimastraße 9', '40213', 'Düsseldorf', '14 Tage'],
        ['L-008', 'Armaturen Welt', 'Frau König', 'vertrieb@armaturen-welt.de', '0721-888555', 'Armaturenallee 15', '76133', 'Karlsruhe', '30 Tage'],
        ['L-009', 'Rohrleitungen Pro', 'Herr Wolf', 'bestellung@rohr-pro.de', '0911-999666', 'Rohrstraße 7', '90402', 'Nürnberg', '14 Tage'],
        ['L-010', 'Dichtungen & Dämmung', 'Frau Schulz', 'info@dichtungen-dämmung.de', '0351-000777', 'Dichtungsweg 4', '01067', 'Dresden', '7 Tage'],
    ];
    
    $supplierIds = [];
    foreach ($suppliers as $s) {
        $stmt = $pdo->prepare("INSERT INTO suppliers (supplier_number, company_name, contact_person, email, phone, 
                              street, zip_code, city, payment_terms, is_active) 
                              VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1)");
        $stmt->execute([$s[0], $s[1], $s[2], $s[3], $s[4], $s[5], $s[6], $s[7], $s[8]]);
        $supplierIds[] = $pdo->lastInsertId();
    }
    
    $stats['Lieferanten'] = count($supplierIds);
    echo "<p class='success'>✓ " . count($supplierIds) . " Lieferanten erstellt</p>";
    
    // =====================================================
    // 5. ANGEBOTE
    // =====================================================
    echo "<h2>5. Angebote erstellen</h2>";
    
    $offerTitles = [
        'Heizungsmodernisierung Wohngebäude',
        'Neuinstallation Sanitär Bad',
        'Elektroinstallation Bürogebäude',
        'Lüftungssystem Kantine',
        'Komplettsanierung Heizung & Sanitär',
        'Wartung Heizungsanlage',
        'Neubau Installation Haustechnik',
        'Badmodernisierung Komplett',
        'Klimaanlage Serverraum',
        'Wärmedämmung Heizungsrohre',
        'Thermostat-Upgrade',
        'Solaranlage Warmwasser',
        'Fußbodenheizung Wohnzimmer',
        'Abwasserleitung Erneuerung',
        'Elektroverteilung erweitern',
    ];
    
    $offerStatuses = ['draft', 'sent', 'accepted', 'rejected', 'expired'];
    $offerIds = [];
    
    for ($i = 0; $i < 15; $i++) {
        $customerId = $customerIds[$i % count($customerIds)];
        $status = $offerStatuses[array_rand($offerStatuses)];
        $offerNumber = 'AN-' . date('Y') . str_pad($i + 1, 4, '0', STR_PAD_LEFT);
        $validUntil = date('Y-m-d', strtotime('+' . rand(14, 90) . ' days'));
        
        // Positionen erstellen
        $numPositions = rand(2, 5);
        $subtotal = 0;
        $positions = [];
        
        for ($p = 0; $p < $numPositions; $p++) {
            $articleIdx = array_rand($articleIds);
            $qty = rand(1, 10);
            $article = $pdo->query("SELECT selling_price, name FROM articles WHERE id = " . $articleIds[$articleIdx])->fetch();
            $price = $article['selling_price'] * $qty;
            $positions[] = [
                'desc' => ($p == $numPositions - 1 && rand(0, 1)) ? 'Montagearbeit' : $article['name'],
                'qty' => $qty,
                'price' => ($p == $numPositions - 1 && rand(0, 1)) ? 85.00 : $article['selling_price'],
                'total' => ($p == $numPositions - 1 && rand(0, 1)) ? 85.00 * rand(2, 8) : $price
            ];
            $subtotal += end($positions)['total'];
        }
        
        $taxRate = 20;
        $taxAmount = $subtotal * ($taxRate / 100);
        $total = $subtotal + $taxAmount;
        
        $stmt = $pdo->prepare("INSERT INTO offers (offer_number, customer_id, user_id, title, status, valid_until, 
                              subtotal, tax_rate, tax_amount, total_amount) 
                              VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([$offerNumber, $customerId, $employeeIds[$i % count($employeeIds)], 
                        $offerTitles[$i], $status, $validUntil, $subtotal, $taxRate, $taxAmount, $total]);
        $offerId = $pdo->lastInsertId();
        $offerIds[] = $offerId;
        
        // Positionen speichern
        foreach ($positions as $posIdx => $pos) {
            $posStmt = $pdo->prepare("INSERT INTO offer_items (offer_id, position, description, quantity, unit, unit_price, total_price) 
                                     VALUES (?, ?, ?, ?, 'Stk', ?, ?)");
            $posStmt->execute([$offerId, $posIdx + 1, $pos['desc'], $pos['qty'], $pos['price'], $pos['total']]);
        }
    }
    
    $stats['Angebote'] = count($offerIds);
    echo "<p class='success'>✓ " . count($offerIds) . " Angebote mit Positionen erstellt</p>";
    
    // =====================================================
    // 6. AUFTRÄGE
    // =====================================================
    echo "<h2>6. Aufträge erstellen</h2>";
    
    $orderStatuses = ['draft', 'confirmed', 'in_progress', 'completed', 'cancelled'];
    $orderIds = [];
    
    for ($i = 0; $i < 10; $i++) {
        // Einige Aufträge aus akzeptierten Angeboten erstellen
        $offerId = null;
        if ($i < 8) {
            $acceptedOffer = $pdo->query("SELECT id, customer_id, title, total_amount FROM offers WHERE status = 'accepted' LIMIT 1 OFFSET {$i}")->fetch();
            if ($acceptedOffer) {
                $offerId = $acceptedOffer['id'];
                $customerId = $acceptedOffer['customer_id'];
                $title = $acceptedOffer['title'];
                $total = $acceptedOffer['total_amount'];
            }
        }
        
        if (!$offerId) {
            $customerId = $customerIds[$i % count($customerIds)];
            $title = 'Auftrag: ' . $offerTitles[$i + 15];
            $total = rand(1500, 15000);
        }
        
        $orderNumber = 'AU-' . date('Y') . str_pad($i + 1, 4, '0', STR_PAD_LEFT);
        $status = $orderStatuses[array_rand($orderStatuses)];
        $orderDate = date('Y-m-d', strtotime('-' . rand(1, 90) . ' days'));
        $deliveryDate = date('Y-m-d', strtotime($orderDate . ' +' . rand(14, 60) . ' days'));
        
        $subtotal = $total / 1.2;
        $taxAmount = $total - $subtotal;
        
        $stmt = $pdo->prepare("INSERT INTO orders (order_number, offer_id, customer_id, user_id, title, status, 
                              order_date, delivery_date, subtotal, tax_rate, tax_amount, total_amount) 
                              VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 20, ?, ?)");
        $stmt->execute([$orderNumber, $offerId, $customerId, $employeeIds[$i % count($employeeIds)], 
                        $title, $status, $orderDate, $deliveryDate, $subtotal, $taxAmount, $total]);
        $orderId = $pdo->lastInsertId();
        $orderIds[] = $orderId;
        
        // Positionen kopieren oder erstellen
        if ($offerId) {
            $offerItems = $pdo->query("SELECT * FROM offer_items WHERE offer_id = {$offerId}")->fetchAll();
            foreach ($offerItems as $pos) {
                $posStmt = $pdo->prepare("INSERT INTO order_items (order_id, position, description, quantity, unit, unit_price, total_price) 
                                         VALUES (?, ?, ?, ?, 'Stk', ?, ?)");
                $posStmt->execute([$orderId, $pos['position'], $pos['description'], $pos['quantity'], $pos['unit_price'], $pos['total_price']]);
            }
        }
    }
    
    $stats['Aufträge'] = count($orderIds);
    echo "<p class='success'>✓ " . count($orderIds) . " Aufträge erstellt</p>";
    
    // =====================================================
    // 7. PROJEKTE
    // =====================================================
    echo "<h2>7. Projekte erstellen</h2>";
    
    $projectNames = [
        'Neubau Mehrfamilienhaus - Haustechnik',
        'Gewerbehalle Heizung & Lüftung',
        'Bürokomplex Sanitär',
        'Wohnanlage Komplettsanierung',
        'Industriehalle Klimatisierung',
    ];
    
    $projectStatuses = ['planning', 'active', 'on_hold', 'completed', 'cancelled'];
    $projectIds = [];
    
    for ($i = 0; $i < 5; $i++) {
        $customerId = $customerIds[$i];
        $orderId = $orderIds[$i] ?? null;
        $projectNumber = 'PRJ-' . date('Y') . str_pad($i + 1, 3, '0', STR_PAD_LEFT);
        $status = $projectStatuses[array_rand($projectStatuses)];
        $startDate = date('Y-m-d', strtotime('-' . rand(10, 60) . ' days'));
        $endDate = date('Y-m-d', strtotime($startDate . ' +' . rand(30, 180) . ' days'));
        $budget = rand(25000, 150000);
        $hourlyRate = rand(75, 95);
        
        $stmt = $pdo->prepare("INSERT INTO projects (project_number, customer_id, order_id, name, status, 
                              start_date, end_date, budget, hourly_rate, manager_id) 
                              VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([$projectNumber, $customerId, $orderId, $projectNames[$i], $status, 
                        $startDate, $endDate, $budget, $hourlyRate, $employeeIds[0]]);
        $projectId = $pdo->lastInsertId();
        $projectIds[] = $projectId;
        
        // Aufgaben erstellen
        $tasks = [
            ['Planung & Konzeption', 'todo', rand(8, 16)],
            ['Materialbeschaffung', 'in_progress', rand(4, 8)],
            ['Installation Heizung', 'todo', rand(40, 80)],
            ['Installation Sanitär', 'todo', rand(30, 60)],
            ['Elektroinstallation', 'todo', rand(20, 40)],
            ['Lüftungsmontage', 'todo', rand(24, 48)],
            ['Inbetriebnahme', 'todo', rand(8, 16)],
            ['Abnahme & Dokumentation', 'todo', rand(4, 8)],
        ];
        
        foreach ($tasks as $t) {
            $taskStmt = $pdo->prepare("INSERT INTO project_tasks (project_id, name, status, estimated_hours, assigned_to) 
                                      VALUES (?, ?, ?, ?, ?)");
            $taskStmt->execute([$projectId, $t[0], $t[1], $t[2], $employeeIds[array_rand($employeeIds)]]);
        }
        
        // Zeiterfassung für aktive Projekte
        if ($status == 'active' || $status == 'completed') {
            $numEntries = rand(5, 15);
            for ($z = 0; $z < $numEntries; $z++) {
                $userId = $employeeIds[array_rand($employeeIds)];
                $date = date('Y-m-d', strtotime('-' . rand(1, 30) . ' days'));
                $duration = rand(60, 480); // 1-8 Stunden
                $startTime = $date . ' 08:00:00';
                $endTime = date('Y-m-d H:i:s', strtotime($startTime) + ($duration * 60));
                
                $timeStmt = $pdo->prepare("INSERT INTO time_tracking (project_id, user_id, description, 
                                         start_time, end_time, duration_minutes, hourly_rate, billable) 
                                         VALUES (?, ?, ?, ?, ?, ?, ?, 1)");
                $timeStmt->execute([$projectId, $userId, 'Arbeit am Projekt ' . $projectNames[$i], 
                                   $startTime, $endTime, $duration, $hourlyRate]);
            }
        }
    }
    
    $stats['Projekte'] = count($projectIds);
    echo "<p class='success'>✓ " . count($projectIds) . " Projekte mit Aufgaben und Zeiterfassung erstellt</p>";
    
    // =====================================================
    // 8. RECHNUNGEN
    // =====================================================
    echo "<h2>8. Rechnungen erstellen</h2>";
    
    $invoiceStatuses = [
        ['draft', 0.15],
        ['sent', 0.25],
        ['paid', 0.30],
        ['partially_paid', 0.10],
        ['overdue', 0.15],
        ['cancelled', 0.05],
    ];
    
    $invoiceIds = [];
    $creditNoteIds = [];
    
    for ($i = 0; $i < 20; $i++) {
        // Status nach Gewichtung wählen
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
        $orderId = ($i < 10) ? $orderIds[$i] : null;
        $invoiceNumber = 'RE-' . date('Y') . str_pad($i + 1, 4, '0', STR_PAD_LEFT);
        
        $invoiceDate = date('Y-m-d', strtotime('-' . rand(1, 120) . ' days'));
        $dueDate = date('Y-m-d', strtotime($invoiceDate . ' +14 days'));
        
        $subtotal = rand(500, 15000);
        $taxAmount = $subtotal * 0.2;
        $total = $subtotal + $taxAmount;
        $paidAmount = 0;
        $paidDate = null;
        
        // Bezahlte Rechnungen
        if ($status == 'paid') {
            $paidAmount = $total;
            $paidDate = date('Y-m-d', strtotime($invoiceDate . ' +' . rand(1, 10) . ' days'));
        }
        // Teilweise bezahlt
        elseif ($status == 'partially_paid') {
            $paidAmount = round($total * (rand(30, 70) / 100), 2);
        }
        // Überfällig
        elseif ($status == 'overdue') {
            $dueDate = date('Y-m-d', strtotime('-' . rand(15, 60) . ' days'));
        }
        
        $stmt = $pdo->prepare("INSERT INTO invoices (invoice_number, customer_id, order_id, user_id, title, status, 
                              invoice_date, due_date, paid_date, subtotal, tax_rate, tax_amount, total_amount, paid_amount) 
                              VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 20, ?, ?, ?)");
        $stmt->execute([$invoiceNumber, $customerId, $orderId, $employeeIds[$i % count($employeeIds)], 
                        'Rechnung für Leistungen', $status, $invoiceDate, $dueDate, $paidDate, 
                        $subtotal, $taxAmount, $total, $paidAmount]);
        $invoiceId = $pdo->lastInsertId();
        $invoiceIds[] = $invoiceId;
        
        // Rechnungspositionen
        $numPos = rand(2, 4);
        for ($p = 0; $p < $numPos; $p++) {
            $article = $pdo->query("SELECT name, selling_price FROM articles ORDER BY RAND() LIMIT 1")->fetch();
            $qty = rand(1, 5);
            $price = $article['selling_price'];
            $totalPrice = $price * $qty;
            
            $posStmt = $pdo->prepare("INSERT INTO invoice_items (invoice_id, position, description, quantity, unit, unit_price, total_price) 
                                     VALUES (?, ?, ?, ?, 'Stk', ?, ?)");
            $posStmt->execute([$invoiceId, $p + 1, $article['name'], $qty, $price, $totalPrice]);
        }
        
        // Zahlungen für bezahlte/teilweise bezahlte Rechnungen
        if ($paidAmount > 0) {
            $payStmt = $pdo->prepare("INSERT INTO payments (invoice_id, amount, payment_date, payment_method, reference) 
                                     VALUES (?, ?, ?, 'bank_transfer', ?)");
            $payStmt->execute([$invoiceId, $paidAmount, $paidDate ?? date('Y-m-d'), 'Überweisung ' . $invoiceNumber]);
        }
        
        // Gutschrift für stornierte Rechnungen
        if ($status == 'cancelled') {
            $cnNumber = 'GS-' . date('Y') . str_pad(count($creditNoteIds) + 1, 4, '0', STR_PAD_LEFT);
            $cnStmt = $pdo->prepare("INSERT INTO credit_notes (credit_note_number, invoice_id, customer_id, user_id, 
                                    reason, status, credit_date, total_amount) 
                                    VALUES (?, ?, ?, ?, 'Stornierung laut Kundenwunsch', 'sent', ?, ?)");
            $cnStmt->execute([$cnNumber, $invoiceId, $customerId, $employeeIds[0], $invoiceDate, $total]);
            $creditNoteIds[] = $pdo->lastInsertId();
        }
    }
    
    $stats['Rechnungen'] = count($invoiceIds);
    $stats['Gutschriften'] = count($creditNoteIds);
    echo "<p class='success'>✓ " . count($invoiceIds) . " Rechnungen erstellt (inkl. Zahlungen & Gutschriften)</p>";
    
    // =====================================================
    // 9. BESTELLUNGEN
    // =====================================================
    echo "<h2>9. Bestellungen erstellen</h2>";
    
    $poStatuses = ['draft', 'sent', 'confirmed', 'partial', 'received', 'cancelled'];
    $poIds = [];
    
    for ($i = 0; $i < 8; $i++) {
        $supplierId = $supplierIds[$i % count($supplierIds)];
        $projectId = ($i < 5) ? $projectIds[$i] : null;
        $orderNumber = 'BE-' . date('Y') . str_pad($i + 1, 4, '0', STR_PAD_LEFT);
        $status = $poStatuses[array_rand($poStatuses)];
        $orderDate = date('Y-m-d', strtotime('-' . rand(1, 60) . ' days'));
        $expectedDelivery = date('Y-m-d', strtotime($orderDate . ' +' . rand(7, 21) . ' days'));
        
        $subtotal = rand(500, 8000);
        $taxAmount = $subtotal * 0.2;
        $total = $subtotal + $taxAmount;
        
        $stmt = $pdo->prepare("INSERT INTO purchase_orders (order_number, supplier_id, project_id, status, 
                              order_date, expected_delivery, subtotal, tax_rate, tax_amount, total_amount, user_id) 
                              VALUES (?, ?, ?, ?, ?, ?, ?, 20, ?, ?, ?)");
        $stmt->execute([$orderNumber, $supplierId, $projectId, $status, $orderDate, $expectedDelivery, 
                        $subtotal, $taxAmount, $total, $employeeIds[$i % count($employeeIds)]]);
        $poId = $pdo->lastInsertId();
        $poIds[] = $poId;
        
        // Positionen
        $numPos = rand(2, 5);
        for ($p = 0; $p < $numPos; $p++) {
            $article = $pdo->query("SELECT id, name, purchase_price FROM articles ORDER BY RAND() LIMIT 1")->fetch();
            $qty = rand(5, 50);
            $price = $article['purchase_price'];
            $totalPrice = $price * $qty;
            
            $posStmt = $pdo->prepare("INSERT INTO purchase_order_items (order_id, article_id, position, description, 
                                     quantity, unit, unit_price, total_price) 
                                     VALUES (?, ?, ?, ?, ?, 'Stk', ?, ?)");
            $posStmt->execute([$poId, $article['id'], $p + 1, $article['name'], $qty, $price, $totalPrice]);
        }
    }
    
    $stats['Bestellungen'] = count($poIds);
    echo "<p class='success'>✓ " . count($poIds) . " Bestellungen erstellt</p>";
    
    // =====================================================
    // 10. AUSGABEN
    // =====================================================
    echo "<h2>10. Ausgaben erstellen</h2>";
    
    $expenseCategories = ['Büromaterial', 'Reisekosten', 'Software', 'Hardware', 'Marketing', 
                          'Telekommunikation', 'Miete', 'Versicherung', 'Fortbildung', 'Sonstiges'];
    $expenseIds = [];
    
    for ($i = 0; $i < 15; $i++) {
        $projectId = ($i < 8) ? $projectIds[$i % count($projectIds)] : null;
        $category = $expenseCategories[array_rand($expenseCategories)];
        $expenseNumber = 'AUS-' . date('Y') . str_pad($i + 1, 4, '0', STR_PAD_LEFT);
        
        $descriptions = [
            'Büromaterial' => 'Toner, Papier, Ordner',
            'Reisekosten' => 'Fahrtkosten und Hotel',
            'Software' => 'Lizenzverlängerung',
            'Hardware' => 'Werkzeug und Geräte',
            'Marketing' => 'Werbematerial',
            'Telekommunikation' => 'Handyrechnung',
            'Miete' => 'Werkstattmiete',
            'Versicherung' => 'Betriebshaftpflicht',
            'Fortbildung' => 'Schulungskosten',
            'Sonstiges' => 'Verschiedenes',
        ];
        
        $amount = rand(50, 2000);
        $taxAmount = $amount * 0.2;
        $total = $amount + $taxAmount;
        $expenseDate = date('Y-m-d', strtotime('-' . rand(1, 90) . ' days'));
        
        $statuses = ['draft', 'approved', 'booked'];
        $status = $statuses[array_rand($statuses)];
        
        $stmt = $pdo->prepare("INSERT INTO expenses (expense_number, project_id, category, description, amount, 
                              tax_rate, tax_amount, total_amount, expense_date, supplier_name, status, user_id) 
                              VALUES (?, ?, ?, ?, ?, 20, ?, ?, ?, 'Verschiedene Lieferanten', ?, ?)");
        $stmt->execute([$expenseNumber, $projectId, $category, $descriptions[$category], $amount, 
                        $taxAmount, $total, $expenseDate, $status, $employeeIds[$i % count($employeeIds)]]);
        $expenseIds[] = $pdo->lastInsertId();
    }
    
    $stats['Ausgaben'] = count($expenseIds);
    echo "<p class='success'>✓ " . count($expenseIds) . " Ausgaben erstellt</p>";
    
    // =====================================================
    // ABSCHLUSS
    // =====================================================
    echo "<hr>";
    echo "<h1 style='color: #28a745;'>✓ Demodaten erfolgreich erstellt!</h1>";
    
    echo "<div class='stats'>";
    foreach ($stats as $label => $count) {
        echo "<div class='stat-card'>";
        echo "<div class='stat-number'>{$count}</div>";
        echo "<div class='stat-label'>{$label}</div>";
        echo "</div>";
    }
    echo "</div>";
    
    echo "<h2>Login-Daten</h2>";
    echo "<table>";
    echo "<tr><th>Rolle</th><th>Benutzername</th><th>Passwort</th></tr>";
    echo "<tr><td>Administrator</td><td>admin</td><td>admin123</td></tr>";
    echo "<tr><td>Manager</td><td>max.mustermann</td><td>manager123</td></tr>";
    echo "<tr><td>Mitarbeiter</td><td>anna.schmidt</td><td>user123</td></tr>";
    echo "<tr><td>Mitarbeiter</td><td>thomas.weber</td><td>user123</td></tr>";
    echo "<tr><td>Mitarbeiter</td><td>sabine.meyer</td><td>user123</td></tr>";
    echo "<tr><td>Mitarbeiter</td><td>klaus.fischer</td><td>user123</td></tr>";
    echo "</table>";
    
    echo "<p style='margin-top: 30px;'>";
    echo "<a href='index.php' class='btn btn-success'>→ Zum Dashboard</a>";
    echo "<a href='login.php' class='btn'>Zum Login</a>";
    echo "</p>";
    
} catch (Exception $e) {
    echo "<h2 style='color: #dc3545;'>✗ Fehler beim Erstellen der Demodaten</h2>";
    echo "<p class='error'>" . htmlspecialchars($e->getMessage()) . "</p>";
    echo "<pre>" . $e->getTraceAsString() . "</pre>";
}

echo "</div></body></html>";
