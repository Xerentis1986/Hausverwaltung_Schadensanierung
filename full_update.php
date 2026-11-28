<?php
/**
 * Vollständiges Datenbank-Update und Prüfung
 * CRM & ERP System
 */

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/config/db_config.php';

echo "<!DOCTYPE html><html><head><meta charset='UTF-8'><style>
body { font-family: Arial, sans-serif; padding: 20px; max-width: 900px; margin: 0 auto; }
h1 { color: #333; }
h2 { color: #555; border-bottom: 2px solid #ddd; padding-bottom: 5px; margin-top: 30px; }
.success { color: #28a745; background: #d4edda; padding: 8px; border-radius: 4px; margin: 5px 0; }
.error { color: #dc3545; background: #f8d7da; padding: 8px; border-radius: 4px; margin: 5px 0; }
.warning { color: #856404; background: #fff3cd; padding: 8px; border-radius: 4px; margin: 5px 0; }
.info { color: #004085; background: #cce5ff; padding: 8px; border-radius: 4px; margin: 5px 0; }
table { width: 100%; border-collapse: collapse; margin: 15px 0; }
th, td { padding: 10px; text-align: left; border: 1px solid #ddd; }
th { background: #f8f9fa; }
.btn { display: inline-block; padding: 10px 20px; background: #007bff; color: white; text-decoration: none; border-radius: 4px; margin: 10px 5px; }
.btn:hover { background: #0056b3; }
</style></head><body>";

echo "<h1>CRM/ERP - Vollständiges Datenbank-Update</h1>";

try {
    $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4";
    $pdo = new PDO($dsn, DB_USER, DB_PASS);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    echo "<div class='success'>✓ Datenbankverbindung OK</div>";
} catch (Exception $e) {
    die("<div class='error'>✗ Datenbankverbindung fehlgeschlagen: " . $e->getMessage() . "</div>");
}

$errors = [];
$success = [];

// ============================================================
// 1. SYSTEM SETTINGS
// ============================================================
echo "<h2>1. System-Einstellungen</h2>";

try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS system_settings (
        id INT AUTO_INCREMENT PRIMARY KEY,
        setting_key VARCHAR(100) NOT NULL UNIQUE,
        setting_value TEXT,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $success[] = "system_settings Tabelle erstellt";
} catch (Exception $e) {
    $errors[] = "system_settings: " . $e->getMessage();
}

// Standard-Einstellungen
$defaultSettings = [
    ['company_name', 'Ihr Unternehmen'],
    ['company_street', ''],
    ['company_zip', ''],
    ['company_city', ''],
    ['company_phone', ''],
    ['company_email', ''],
    ['company_website', ''],
    ['company_vat_id', ''],
    ['company_tax_number', ''],
    ['company_bank', ''],
    ['company_iban', ''],
    ['company_bic', ''],
    ['company_logo', ''],
    ['invoice_prefix', 'RE'],
    ['offer_prefix', 'AN'],
    ['order_prefix', 'AU'],
    ['default_tax_rate', '20'],
    ['default_payment_terms', '14'],
    ['db_version', '1.7.0']
];

foreach ($defaultSettings as $setting) {
    try {
        $stmt = $pdo->prepare("INSERT IGNORE INTO system_settings (setting_key, setting_value) VALUES (?, ?)");
        $stmt->execute($setting);
        if ($stmt->rowCount() > 0) {
            $success[] = "Einstellung '{$setting[0]}' hinzugefügt";
        }
    } catch (Exception $e) {
        $errors[] = "Einstellung {$setting[0]}: " . $e->getMessage();
    }
}

// ============================================================
// 2. TAX RATES (Steuersätze)
// ============================================================
echo "<h2>2. Steuersätze</h2>";

try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS tax_rates (
        id INT AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(50) NOT NULL,
        rate DECIMAL(5,2) NOT NULL,
        is_default TINYINT(1) DEFAULT 0,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $success[] = "tax_rates Tabelle erstellt";
} catch (Exception $e) {
    $errors[] = "tax_rates: " . $e->getMessage();
}

$taxRates = [
    ['20% MwSt.', 20.00, 1],
    ['10% MwSt.', 10.00, 0],
    ['0% MwSt.', 0.00, 0]
];

foreach ($taxRates as $tax) {
    try {
        $stmt = $pdo->prepare("INSERT IGNORE INTO tax_rates (name, rate, is_default) VALUES (?, ?, ?)");
        $stmt->execute($tax);
        if ($stmt->rowCount() > 0) {
            $success[] = "Steuersatz '{$tax[0]}' hinzugefügt";
        }
    } catch (Exception $e) {
        $errors[] = "Steuersatz {$tax[0]}: " . $e->getMessage();
    }
}

// ============================================================
// 3. PAYMENT TERMS (Zahlungsbedingungen)
// ============================================================
echo "<h2>3. Zahlungsbedingungen</h2>";

try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS payment_terms (
        id INT AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(50) NOT NULL,
        days INT NOT NULL,
        is_default TINYINT(1) DEFAULT 0,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $success[] = "payment_terms Tabelle erstellt";
} catch (Exception $e) {
    $errors[] = "payment_terms: " . $e->getMessage();
}

$paymentTerms = [
    ['Sofort fällig', 0, 0],
    ['7 Tage netto', 7, 0],
    ['14 Tage netto', 14, 1],
    ['30 Tage netto', 30, 0],
    ['60 Tage netto', 60, 0]
];

foreach ($paymentTerms as $term) {
    try {
        $stmt = $pdo->prepare("INSERT IGNORE INTO payment_terms (name, days, is_default) VALUES (?, ?, ?)");
        $stmt->execute($term);
        if ($stmt->rowCount() > 0) {
            $success[] = "Zahlungsbedingung '{$term[0]}' hinzugefügt";
        }
    } catch (Exception $e) {
        $errors[] = "Zahlungsbedingung {$term[0]}: " . $e->getMessage();
    }
}

// ============================================================
// 4. EXPENSE CATEGORIES (Ausgabenkategorien)
// ============================================================
echo "<h2>4. Ausgabenkategorien</h2>";

try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS expense_categories (
        id INT AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(50) NOT NULL UNIQUE,
        description TEXT,
        is_active TINYINT(1) DEFAULT 1,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $success[] = "expense_categories Tabelle erstellt";
} catch (Exception $e) {
    $errors[] = "expense_categories: " . $e->getMessage();
}

$expenseCategories = [
    'Büromaterial', 'Reisekosten', 'Software', 'Hardware', 'Marketing',
    'Telekommunikation', 'Miete', 'Versicherung', 'Fortbildung', 'Sonstiges',
    'Werkzeug', 'Material', 'Ersatzteile'
];

foreach ($expenseCategories as $cat) {
    try {
        $stmt = $pdo->prepare("INSERT IGNORE INTO expense_categories (name) VALUES (?)");
        $stmt->execute([$cat]);
        if ($stmt->rowCount() > 0) {
            $success[] = "Ausgabenkategorie '$cat' hinzugefügt";
        }
    } catch (Exception $e) {
        $errors[] = "Ausgabenkategorie $cat: " . $e->getMessage();
    }
}

// ============================================================
// 5. ARTICLE CATEGORIES (Artikelkategorien)
// ============================================================
echo "<h2>5. Artikelkategorien</h2>";

try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS article_categories (
        id INT AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(100) NOT NULL UNIQUE,
        description TEXT,
        parent_id INT,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (parent_id) REFERENCES article_categories(id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $success[] = "article_categories Tabelle erstellt";
} catch (Exception $e) {
    $errors[] = "article_categories: " . $e->getMessage();
}

$articleCategories = [
    ['Heizung', 'Heizungskomponenten und Zubehör'],
    ['Sanitär', 'Sanitärartikel und Installation'],
    ['Elektro', 'Elektroinstallation und Komponenten'],
    ['Lüftung', 'Lüftungstechnik und Klimatechnik'],
    ['Werkzeuge', 'Handwerkzeuge und Maschinen'],
    ['Material', 'Baustoffe und Verbrauchsmaterial'],
    ['Dienstleistung', 'Dienstleistungen und Arbeitszeit']
];

foreach ($articleCategories as $cat) {
    try {
        $stmt = $pdo->prepare("INSERT IGNORE INTO article_categories (name, description) VALUES (?, ?)");
        $stmt->execute($cat);
        if ($stmt->rowCount() > 0) {
            $success[] = "Artikelkategorie '{$cat[0]}' hinzugefügt";
        }
    } catch (Exception $e) {
        $errors[] = "Artikelkategorie {$cat[0]}: " . $e->getMessage();
    }
}

// ============================================================
// 6. ARTICLES (Artikelstamm)
// ============================================================
echo "<h2>6. Artikelstamm-Tabelle</h2>";

try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS articles (
        id INT AUTO_INCREMENT PRIMARY KEY,
        article_number VARCHAR(50) NOT NULL UNIQUE,
        name VARCHAR(200) NOT NULL,
        description TEXT,
        category_id INT,
        supplier_id INT,
        supplier_article_number VARCHAR(50),
        purchase_price DECIMAL(12,2) DEFAULT 0,
        selling_price DECIMAL(12,2) DEFAULT 0,
        cost_price DECIMAL(12,2) DEFAULT 0,
        unit VARCHAR(20) DEFAULT 'Stk',
        tax_rate DECIMAL(5,2) DEFAULT 20,
        stock_quantity DECIMAL(10,2) DEFAULT 0,
        min_stock DECIMAL(10,2) DEFAULT 0,
        max_stock DECIMAL(10,2) DEFAULT 0,
        reorder_point DECIMAL(10,2) DEFAULT 0,
        storage_location VARCHAR(100),
        barcode VARCHAR(50),
        weight_kg DECIMAL(8,3) DEFAULT 0,
        is_active TINYINT(1) DEFAULT 1,
        is_service TINYINT(1) DEFAULT 0,
        notes TEXT,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        FOREIGN KEY (category_id) REFERENCES article_categories(id) ON DELETE SET NULL,
        INDEX idx_category (category_id),
        INDEX idx_article_number (article_number),
        INDEX idx_barcode (barcode),
        INDEX idx_active (is_active)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $success[] = "articles Tabelle erstellt";
} catch (Exception $e) {
    $errors[] = "articles: " . $e->getMessage();
}

// ============================================================
// 7. STOCK MOVEMENTS (Lagerbewegungen)
// ============================================================
echo "<h2>7. Lagerbewegungen-Tabelle</h2>";

try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS stock_movements (
        id INT AUTO_INCREMENT PRIMARY KEY,
        article_id INT NOT NULL,
        movement_type ENUM('in', 'out', 'adjustment', 'transfer') NOT NULL,
        quantity DECIMAL(10,2) NOT NULL,
        old_stock DECIMAL(10,2) NOT NULL,
        new_stock DECIMAL(10,2) NOT NULL,
        reference_type ENUM('purchase', 'sale', 'order', 'adjustment', 'return') NOT NULL,
        reference_id INT,
        notes TEXT,
        user_id INT,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (article_id) REFERENCES articles(id) ON DELETE CASCADE,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
        INDEX idx_article (article_id),
        INDEX idx_movement_type (movement_type),
        INDEX idx_created_at (created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $success[] = "stock_movements Tabelle erstellt";
} catch (Exception $e) {
    $errors[] = "stock_movements: " . $e->getMessage();
}

// ============================================================
// 8. SUPPLIERS (Lieferanten)
// ============================================================
echo "<h2>8. Lieferanten-Tabelle</h2>";

try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS suppliers (
        id INT AUTO_INCREMENT PRIMARY KEY,
        supplier_number VARCHAR(20) UNIQUE,
        company_name VARCHAR(100) NOT NULL,
        contact_person VARCHAR(100),
        email VARCHAR(100),
        phone VARCHAR(30),
        street VARCHAR(100),
        zip_code VARCHAR(10),
        city VARCHAR(50),
        country VARCHAR(50) DEFAULT 'Deutschland',
        vat_id VARCHAR(30),
        payment_terms VARCHAR(100),
        delivery_time_days INT DEFAULT 0,
        is_active TINYINT(1) DEFAULT 1,
        notes TEXT,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_supplier_number (supplier_number),
        INDEX idx_active (is_active)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $success[] = "suppliers Tabelle erstellt";
} catch (Exception $e) {
    $errors[] = "suppliers: " . $e->getMessage();
}

// ============================================================
// 9. PURCHASE ORDERS (Bestellungen)
// ============================================================
echo "<h2>9. Bestellungen-Tabelle</h2>";

try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS purchase_orders (
        id INT AUTO_INCREMENT PRIMARY KEY,
        order_number VARCHAR(20) NOT NULL UNIQUE,
        supplier_id INT NOT NULL,
        project_id INT,
        status ENUM('draft', 'sent', 'confirmed', 'partial', 'received', 'cancelled') DEFAULT 'draft',
        order_date DATE,
        expected_delivery DATE,
        actual_delivery DATE,
        subtotal DECIMAL(12,2) DEFAULT 0,
        tax_rate DECIMAL(5,2) DEFAULT 20,
        tax_amount DECIMAL(12,2) DEFAULT 0,
        total_amount DECIMAL(12,2) DEFAULT 0,
        notes TEXT,
        internal_notes TEXT,
        user_id INT,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        FOREIGN KEY (supplier_id) REFERENCES suppliers(id) ON DELETE CASCADE,
        FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE SET NULL,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
        INDEX idx_supplier (supplier_id),
        INDEX idx_status (status),
        INDEX idx_order_number (order_number)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $success[] = "purchase_orders Tabelle erstellt";
} catch (Exception $e) {
    $errors[] = "purchase_orders: " . $e->getMessage();
}

// ============================================================
// 10. PURCHASE ORDER ITEMS (Bestellpositionen)
// ============================================================
echo "<h2>10. Bestellpositionen-Tabelle</h2>";

try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS purchase_order_items (
        id INT AUTO_INCREMENT PRIMARY KEY,
        order_id INT NOT NULL,
        article_id INT,
        position INT DEFAULT 1,
        description TEXT NOT NULL,
        quantity DECIMAL(10,2) DEFAULT 1,
        received_quantity DECIMAL(10,2) DEFAULT 0,
        unit VARCHAR(20) DEFAULT 'Stk',
        unit_price DECIMAL(12,2) DEFAULT 0,
        total_price DECIMAL(12,2) DEFAULT 0,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (order_id) REFERENCES purchase_orders(id) ON DELETE CASCADE,
        FOREIGN KEY (article_id) REFERENCES articles(id) ON DELETE SET NULL,
        INDEX idx_order (order_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $success[] = "purchase_order_items Tabelle erstellt";
} catch (Exception $e) {
    $errors[] = "purchase_order_items: " . $e->getMessage();
}

// ============================================================
// 11. COMPANY SETTINGS (Firmeneinstellungen)
// ============================================================
echo "<h2>11. Firmeneinstellungen-Tabelle</h2>";

try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS company_settings (
        id INT AUTO_INCREMENT PRIMARY KEY,
        setting_key VARCHAR(100) NOT NULL UNIQUE,
        setting_value TEXT,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $success[] = "company_settings Tabelle erstellt";
} catch (Exception $e) {
    $errors[] = "company_settings: " . $e->getMessage();
}

// ============================================================
// 12. EXPENSES ERWEITERUNG (OCR-Daten)
// ============================================================
echo "<h2>12. Ausgaben-Tabelle erweitern</h2>";

// Prüfen ob expenses Tabelle existiert und erweitern
$requiredExpenseColumns = [
    'ocr_data' => "ALTER TABLE expenses ADD COLUMN ocr_data TEXT AFTER receipt_path",
    'ocr_confidence' => "ALTER TABLE expenses ADD COLUMN ocr_confidence DECIMAL(5,2) DEFAULT 0 AFTER ocr_data"
];

foreach ($requiredExpenseColumns as $column => $sql) {
    try {
        // Prüfen ob Spalte existiert
        $stmt = $pdo->query("SHOW COLUMNS FROM expenses LIKE '$column'");
        if ($stmt->rowCount() == 0) {
            $pdo->exec($sql);
            $success[] = "Spalte '$column' in expenses hinzugefügt";
        } else {
            echo "<div class='info'>Spalte '$column' existiert bereits</div>";
        }
    } catch (Exception $e) {
        $errors[] = "expenses.$column: " . $e->getMessage();
    }
}

// ============================================================
// 13. DISCOUNT AMOUNT in Positionstabellen
// ============================================================
echo "<h2>13. Rabatt-Spalten hinzufügen</h2>";

$discountTables = ['offer_items', 'order_items', 'invoice_items'];
foreach ($discountTables as $table) {
    try {
        $stmt = $pdo->query("SHOW COLUMNS FROM $table LIKE 'discount_amount'");
        if ($stmt->rowCount() == 0) {
            $pdo->exec("ALTER TABLE $table ADD COLUMN discount_amount DECIMAL(12,2) DEFAULT 0");
            $success[] = "Spalte 'discount_amount' in $table hinzugefügt";
        } else {
            echo "<div class='info'>Spalte 'discount_amount' in $table existiert bereits</div>";
        }
    } catch (Exception $e) {
        $errors[] = "$table.discount_amount: " . $e->getMessage();
    }
}

// ============================================================
// 14. INVOICES ERWEITERUNG (Leistungszeitraum, Teilrechnungsnummer)
// ============================================================
echo "<h2>14. Rechnungen erweitern</h2>";

$requiredInvoiceColumns = [
    'service_period_from' => "ALTER TABLE invoices ADD COLUMN service_period_from DATE AFTER due_date",
    'service_period_to' => "ALTER TABLE invoices ADD COLUMN service_period_to DATE AFTER service_period_from",
    'partial_invoice_number' => "ALTER TABLE invoices ADD COLUMN partial_invoice_number INT DEFAULT 0 AFTER invoice_type"
];

foreach ($requiredInvoiceColumns as $column => $sql) {
    try {
        $stmt = $pdo->query("SHOW COLUMNS FROM invoices LIKE '$column'");
        if ($stmt->rowCount() == 0) {
            $pdo->exec($sql);
            $success[] = "Spalte '$column' in invoices hinzugefügt";
        } else {
            echo "<div class='info'>Spalte '$column' in invoices existiert bereits</div>";
        }
    } catch (Exception $e) {
        $errors[] = "invoices.$column: " . $e->getMessage();
    }
}

// ============================================================
// 15. REMINDER LEVELS (Mahnstufen)
// ============================================================
echo "<h2>15. Mahnstufen</h2>";

try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS reminder_levels (
        id INT AUTO_INCREMENT PRIMARY KEY,
        level INT NOT NULL UNIQUE,
        name VARCHAR(50) NOT NULL,
        days_after_due INT NOT NULL,
        fee DECIMAL(10,2) DEFAULT 0,
        interest_rate DECIMAL(5,2) DEFAULT 0,
        email_template TEXT,
        letter_template TEXT,
        is_active TINYINT(1) DEFAULT 1,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $success[] = "reminder_levels Tabelle erstellt";
} catch (Exception $e) {
    $errors[] = "reminder_levels: " . $e->getMessage();
}

$reminderLevels = [
    [1, 'Erste Mahnung', 14, 5.00, 0.00],
    [2, 'Zweite Mahnung', 30, 10.00, 5.00],
    [3, 'Dritte Mahnung', 45, 15.00, 8.00],
    [4, 'Inkasso', 60, 0.00, 9.00]
];

foreach ($reminderLevels as $level) {
    try {
        $stmt = $pdo->prepare("INSERT IGNORE INTO reminder_levels (level, name, days_after_due, fee, interest_rate) VALUES (?, ?, ?, ?, ?)");
        $stmt->execute($level);
        if ($stmt->rowCount() > 0) {
            $success[] = "Mahnstufe '{$level[1]}' hinzugefügt";
        }
    } catch (Exception $e) {
        $errors[] = "Mahnstufe {$level[1]}: " . $e->getMessage();
    }
}

// ============================================================
// ERGEBNIS ANZEIGEN
// ============================================================
echo "<h2>Ergebnis</h2>";

if (count($success) > 0) {
    echo "<h3>Erfolgreich:</h3>";
    foreach ($success as $msg) {
        echo "<div class='success'>✓ $msg</div>";
    }
}

if (count($errors) > 0) {
    echo "<h3>Fehler:</h3>";
    foreach ($errors as $msg) {
        echo "<div class='error'>✗ $msg</div>";
    }
}

// ============================================================
// TABELLEN-ÜBERSICHT
// ============================================================
echo "<h2>Tabellen-Übersicht</h2>";
echo "<table>";
echo "<tr><th>Tabelle</th><th>Status</th><th>Anzahl Datensätze</th></tr>";

$tables = [
    'system_settings', 'tax_rates', 'payment_terms', 'expense_categories',
    'article_categories', 'articles', 'stock_movements', 'suppliers',
    'purchase_orders', 'purchase_order_items', 'company_settings',
    'reminder_levels', 'users', 'customers', 'offers', 'orders', 
    'projects', 'invoices', 'expenses'
];

foreach ($tables as $table) {
    try {
        $stmt = $pdo->query("SHOW TABLES LIKE '$table'");
        if ($stmt->rowCount() > 0) {
            $count = $pdo->query("SELECT COUNT(*) FROM $table")->fetchColumn();
            echo "<tr><td>$table</td><td class='success'>✓ Existiert</td><td>$count</td></tr>";
        } else {
            echo "<tr><td>$table</td><td class='error'>✗ Fehlt</td><td>-</td></tr>";
        }
    } catch (Exception $e) {
        echo "<tr><td>$table</td><td class='error'>✗ Fehler</td><td>" . $e->getMessage() . "</td></tr>";
    }
}

echo "</table>";

// ============================================================
// LINKS
// ============================================================
echo "<hr>";
echo "<a href='login.php' class='btn'>→ Login</a>";
echo "<a href='modules/articles/index.php' class='btn'>→ Artikelstamm</a>";
echo "<a href='modules/purchase_orders/index.php' class='btn'>→ Bestellungen</a>";
echo "<a href='modules/expenses/mobile.php' class='btn'>→ Mobile Ausgaben</a>";
echo "<a href='index.php' class='btn'>→ Dashboard</a>";

echo "</body></html>";
