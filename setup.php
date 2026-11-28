<?php
/**
 * CRM & ERP System - Erstinstallation
 * Erstellt alle Datenbanktabellen und Standarddaten
 */

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/config/db_config.php';

echo "<!DOCTYPE html>
<html lang='de'>
<head>
    <meta charset='UTF-8'>
    <title>CRM & ERP - Installation</title>
    <style>
        body { font-family: Arial, sans-serif; max-width: 800px; margin: 50px auto; padding: 20px; background: #f5f5f5; }
        .container { background: white; padding: 30px; border-radius: 10px; box-shadow: 0 2px 10px rgba(0,0,0,0.1); }
        h1 { color: #333; border-bottom: 2px solid #007bff; padding-bottom: 10px; }
        h2 { color: #555; margin-top: 25px; }
        .success { color: #28a745; background: #d4edda; padding: 10px; border-radius: 5px; margin: 5px 0; }
        .error { color: #dc3545; background: #f8d7da; padding: 10px; border-radius: 5px; margin: 5px 0; }
        .warning { color: #856404; background: #fff3cd; padding: 10px; border-radius: 5px; margin: 5px 0; }
        .btn { display: inline-block; padding: 12px 24px; background: #007bff; color: white; text-decoration: none; border-radius: 5px; margin: 10px 5px; }
        .btn-success { background: #28a745; }
        .btn-danger { background: #dc3545; }
        pre { background: #f8f9fa; padding: 10px; border-radius: 5px; overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; margin: 10px 0; }
        th, td { padding: 8px; text-align: left; border-bottom: 1px solid #ddd; }
        th { background: #f8f9fa; }
    </style>
</head>
<body>
<div class='container'>
<h1>🏗️ CRM & ERP System - Installation</h1>";

try {
    $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4";
    $pdo = new PDO($dsn, DB_USER, DB_PASS);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    echo "<p class='success'>✓ Datenbankverbindung hergestellt</p>";
    
    // =====================================================
    // 1. SYSTEM EINSTELLUNGEN
    // =====================================================
    echo "<h2>1. System-Einstellungen</h2>";
    
    $pdo->exec("CREATE TABLE IF NOT EXISTS system_settings (
        id INT AUTO_INCREMENT PRIMARY KEY,
        setting_key VARCHAR(100) NOT NULL UNIQUE,
        setting_value TEXT,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    
    $pdo->exec("INSERT INTO system_settings (setting_key, setting_value) VALUES 
        ('db_version', '1.8.0'),
        ('trash_system', '1.0.0')
        ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
    
    echo "<p class='success'>✓ System-Einstellungen erstellt</p>";
    
    // =====================================================
    // 2. BENUTZER
    // =====================================================
    echo "<h2>2. Benutzerverwaltung</h2>";
    
    $pdo->exec("CREATE TABLE IF NOT EXISTS users (
        id INT AUTO_INCREMENT PRIMARY KEY,
        username VARCHAR(50) NOT NULL UNIQUE,
        email VARCHAR(100) NOT NULL UNIQUE,
        password_hash VARCHAR(255) NOT NULL,
        first_name VARCHAR(50),
        last_name VARCHAR(50),
        role ENUM('admin', 'manager', 'user') DEFAULT 'user',
        is_active TINYINT(1) DEFAULT 1,
        last_login DATETIME,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_role (role),
        INDEX idx_active (is_active)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    
    // Admin-Benutzer erstellen (Passwort: admin123)
    $adminHash = password_hash('admin123', PASSWORD_DEFAULT);
    $pdo->exec("INSERT IGNORE INTO users (username, email, password_hash, first_name, last_name, role) 
        VALUES ('admin', 'admin@crm.local', '{$adminHash}', 'Administrator', 'System', 'admin')");
    
    echo "<p class='success'>✓ Benutzer-Tabelle erstellt</p>";
    echo "<p class='warning'>⚠ Standard-Admin: <strong>admin / admin123</strong> (bitte nach Login ändern!)</p>";
    
    // =====================================================
    // 3. KUNDEN
    // =====================================================
    echo "<h2>3. Kundenverwaltung</h2>";
    
    $pdo->exec("CREATE TABLE IF NOT EXISTS customers (
        id INT AUTO_INCREMENT PRIMARY KEY,
        customer_number VARCHAR(20) UNIQUE,
        company_name VARCHAR(100),
        salutation VARCHAR(20),
        first_name VARCHAR(50),
        last_name VARCHAR(50),
        email VARCHAR(100),
        phone VARCHAR(30),
        mobile VARCHAR(30),
        fax VARCHAR(30),
        website VARCHAR(100),
        tax_number VARCHAR(30),
        vat_id VARCHAR(30),
        street VARCHAR(100),
        zip_code VARCHAR(10),
        city VARCHAR(50),
        country VARCHAR(50) DEFAULT 'Deutschland',
        billing_street VARCHAR(100),
        billing_zip_code VARCHAR(10),
        billing_city VARCHAR(50),
        billing_country VARCHAR(50),
        notes TEXT,
        status ENUM('active', 'inactive', 'prospect') DEFAULT 'active',
        assigned_to INT,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        FOREIGN KEY (assigned_to) REFERENCES users(id) ON DELETE SET NULL,
        INDEX idx_status (status),
        INDEX idx_customer_number (customer_number),
        INDEX idx_company (company_name)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    
    $pdo->exec("CREATE TABLE IF NOT EXISTS customer_contacts (
        id INT AUTO_INCREMENT PRIMARY KEY,
        customer_id INT NOT NULL,
        salutation VARCHAR(20),
        first_name VARCHAR(50),
        last_name VARCHAR(50),
        email VARCHAR(100),
        phone VARCHAR(30),
        mobile VARCHAR(30),
        department VARCHAR(50),
        position VARCHAR(50),
        is_main_contact TINYINT(1) DEFAULT 0,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
        INDEX idx_customer (customer_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    
    $pdo->exec("CREATE TABLE IF NOT EXISTS customer_notes (
        id INT AUTO_INCREMENT PRIMARY KEY,
        customer_id INT NOT NULL,
        user_id INT,
        note TEXT NOT NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
        INDEX idx_customer (customer_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    
    echo "<p class='success'>✓ Kunden-Tabellen erstellt</p>";
    
    // =====================================================
    // 4. ANGEBOTE
    // =====================================================
    echo "<h2>4. Angebote</h2>";
    
    $pdo->exec("CREATE TABLE IF NOT EXISTS offers (
        id INT AUTO_INCREMENT PRIMARY KEY,
        offer_number VARCHAR(20) NOT NULL UNIQUE,
        customer_id INT NOT NULL,
        contact_id INT,
        project_id INT,
        user_id INT,
        title VARCHAR(200),
        description TEXT,
        status ENUM('draft', 'sent', 'accepted', 'rejected', 'expired') DEFAULT 'draft',
        valid_until DATE,
        subtotal DECIMAL(12,2) DEFAULT 0,
        discount_percent DECIMAL(5,2) DEFAULT 0,
        discount_amount DECIMAL(12,2) DEFAULT 0,
        tax_rate DECIMAL(5,2) DEFAULT 20,
        tax_amount DECIMAL(12,2) DEFAULT 0,
        total_amount DECIMAL(12,2) DEFAULT 0,
        notes TEXT,
        internal_notes TEXT,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
        FOREIGN KEY (contact_id) REFERENCES customer_contacts(id) ON DELETE SET NULL,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
        INDEX idx_customer (customer_id),
        INDEX idx_status (status),
        INDEX idx_offer_number (offer_number)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    
    $pdo->exec("CREATE TABLE IF NOT EXISTS offer_items (
        id INT AUTO_INCREMENT PRIMARY KEY,
        offer_id INT NOT NULL,
        position INT DEFAULT 1,
        description TEXT NOT NULL,
        quantity DECIMAL(10,2) DEFAULT 1,
        unit VARCHAR(20) DEFAULT 'Stk',
        unit_price DECIMAL(12,2) DEFAULT 0,
        discount_percent DECIMAL(5,2) DEFAULT 0,
        discount_amount DECIMAL(12,2) DEFAULT 0,
        total_price DECIMAL(12,2) DEFAULT 0,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (offer_id) REFERENCES offers(id) ON DELETE CASCADE,
        INDEX idx_offer (offer_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    
    echo "<p class='success'>✓ Angebots-Tabellen erstellt</p>";
    
    // =====================================================
    // 5. AUFTRÄGE
    // =====================================================
    echo "<h2>5. Aufträge</h2>";
    
    $pdo->exec("CREATE TABLE IF NOT EXISTS orders (
        id INT AUTO_INCREMENT PRIMARY KEY,
        order_number VARCHAR(20) NOT NULL UNIQUE,
        offer_id INT,
        customer_id INT NOT NULL,
        contact_id INT,
        project_id INT,
        user_id INT,
        title VARCHAR(200),
        description TEXT,
        status ENUM('draft', 'confirmed', 'in_progress', 'completed', 'cancelled') DEFAULT 'draft',
        order_date DATE,
        delivery_date DATE,
        completion_date DATE,
        subtotal DECIMAL(12,2) DEFAULT 0,
        discount_percent DECIMAL(5,2) DEFAULT 0,
        discount_amount DECIMAL(12,2) DEFAULT 0,
        tax_rate DECIMAL(5,2) DEFAULT 20,
        tax_amount DECIMAL(12,2) DEFAULT 0,
        total_amount DECIMAL(12,2) DEFAULT 0,
        notes TEXT,
        internal_notes TEXT,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        FOREIGN KEY (offer_id) REFERENCES offers(id) ON DELETE SET NULL,
        FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
        FOREIGN KEY (contact_id) REFERENCES customer_contacts(id) ON DELETE SET NULL,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
        INDEX idx_customer (customer_id),
        INDEX idx_status (status),
        INDEX idx_order_number (order_number)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    
    $pdo->exec("CREATE TABLE IF NOT EXISTS order_items (
        id INT AUTO_INCREMENT PRIMARY KEY,
        order_id INT NOT NULL,
        position INT DEFAULT 1,
        description TEXT NOT NULL,
        quantity DECIMAL(10,2) DEFAULT 1,
        unit VARCHAR(20) DEFAULT 'Stk',
        unit_price DECIMAL(12,2) DEFAULT 0,
        discount_percent DECIMAL(5,2) DEFAULT 0,
        discount_amount DECIMAL(12,2) DEFAULT 0,
        total_price DECIMAL(12,2) DEFAULT 0,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
        INDEX idx_order (order_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    
    echo "<p class='success'>✓ Auftrags-Tabellen erstellt</p>";
    
    // =====================================================
    // 6. PROJEKTE & ZEITERFASSUNG
    // =====================================================
    echo "<h2>6. Projekte & Zeiterfassung</h2>";
    
    $pdo->exec("CREATE TABLE IF NOT EXISTS projects (
        id INT AUTO_INCREMENT PRIMARY KEY,
        project_number VARCHAR(20) NOT NULL UNIQUE,
        customer_id INT NOT NULL,
        order_id INT,
        name VARCHAR(200) NOT NULL,
        description TEXT,
        status ENUM('planning', 'active', 'on_hold', 'completed', 'cancelled') DEFAULT 'planning',
        start_date DATE,
        end_date DATE,
        planned_hours DECIMAL(8,2) DEFAULT 0,
        actual_hours DECIMAL(8,2) DEFAULT 0,
        budget DECIMAL(12,2) DEFAULT 0,
        actual_cost DECIMAL(12,2) DEFAULT 0,
        hourly_rate DECIMAL(8,2) DEFAULT 0,
        manager_id INT,
        notes TEXT,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
        FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE SET NULL,
        FOREIGN KEY (manager_id) REFERENCES users(id) ON DELETE SET NULL,
        INDEX idx_customer (customer_id),
        INDEX idx_status (status),
        INDEX idx_project_number (project_number)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    
    $pdo->exec("CREATE TABLE IF NOT EXISTS project_tasks (
        id INT AUTO_INCREMENT PRIMARY KEY,
        project_id INT NOT NULL,
        parent_id INT,
        name VARCHAR(200) NOT NULL,
        description TEXT,
        status ENUM('todo', 'in_progress', 'review', 'done') DEFAULT 'todo',
        priority ENUM('low', 'medium', 'high', 'urgent') DEFAULT 'medium',
        assigned_to INT,
        estimated_hours DECIMAL(8,2) DEFAULT 0,
        actual_hours DECIMAL(8,2) DEFAULT 0,
        due_date DATE,
        completed_at DATETIME,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE,
        FOREIGN KEY (parent_id) REFERENCES project_tasks(id) ON DELETE SET NULL,
        FOREIGN KEY (assigned_to) REFERENCES users(id) ON DELETE SET NULL,
        INDEX idx_project (project_id),
        INDEX idx_status (status),
        INDEX idx_assigned (assigned_to)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    
    $pdo->exec("CREATE TABLE IF NOT EXISTS time_tracking (
        id INT AUTO_INCREMENT PRIMARY KEY,
        project_id INT NOT NULL,
        task_id INT,
        user_id INT NOT NULL,
        description TEXT,
        start_time DATETIME NOT NULL,
        end_time DATETIME,
        duration_minutes INT,
        hourly_rate DECIMAL(8,2) DEFAULT 0,
        billable TINYINT(1) DEFAULT 1,
        invoiced TINYINT(1) DEFAULT 0,
        invoice_id INT,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE,
        FOREIGN KEY (task_id) REFERENCES project_tasks(id) ON DELETE SET NULL,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
        INDEX idx_project (project_id),
        INDEX idx_user (user_id),
        INDEX idx_start_time (start_time)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    
    echo "<p class='success'>✓ Projekt-Tabellen erstellt</p>";
    
    // =====================================================
    // 7. RECHNUNGEN & ZAHLUNGEN
    // =====================================================
    echo "<h2>7. Rechnungen, Zahlungen & Gutschriften</h2>";
    
    // Steuersätze
    $pdo->exec("CREATE TABLE IF NOT EXISTS tax_rates (
        id INT AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(50) NOT NULL,
        rate DECIMAL(5,2) NOT NULL,
        is_default TINYINT(1) DEFAULT 0,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    
    // Österreichische Steuersätze
    $pdo->exec("INSERT IGNORE INTO tax_rates (name, rate, is_default) VALUES
        ('20% MwSt.', 20.00, 1),
        ('10% MwSt.', 10.00, 0),
        ('13% MwSt.', 13.00, 0),
        ('0% MwSt.', 0.00, 0)");
    
    // Zahlungsbedingungen
    $pdo->exec("CREATE TABLE IF NOT EXISTS payment_terms (
        id INT AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(50) NOT NULL,
        days INT NOT NULL,
        is_default TINYINT(1) DEFAULT 0,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    
    $pdo->exec("INSERT IGNORE INTO payment_terms (name, days, is_default) VALUES
        ('Sofort fällig', 0, 0),
        ('7 Tage netto', 7, 0),
        ('14 Tage netto', 14, 1),
        ('30 Tage netto', 30, 0),
        ('60 Tage netto', 60, 0)");
    
    // Rechnungen
    $pdo->exec("CREATE TABLE IF NOT EXISTS invoices (
        id INT AUTO_INCREMENT PRIMARY KEY,
        invoice_number VARCHAR(20) NOT NULL UNIQUE,
        customer_id INT NOT NULL,
        contact_id INT,
        order_id INT,
        project_id INT,
        offer_id INT,
        user_id INT,
        invoice_type ENUM('standard', 'partial', 'final') DEFAULT 'standard',
        reference_invoice_id INT,
        title VARCHAR(200),
        description TEXT,
        status ENUM('draft', 'sent', 'paid', 'partially_paid', 'overdue', 'cancelled') DEFAULT 'draft',
        invoice_date DATE,
        due_date DATE,
        paid_date DATE,
        subtotal DECIMAL(12,2) DEFAULT 0,
        discount_percent DECIMAL(5,2) DEFAULT 0,
        discount_amount DECIMAL(12,2) DEFAULT 0,
        tax_rate DECIMAL(5,2) DEFAULT 20,
        tax_amount DECIMAL(12,2) DEFAULT 0,
        total_amount DECIMAL(12,2) DEFAULT 0,
        paid_amount DECIMAL(12,2) DEFAULT 0,
        reminder_level INT DEFAULT 0,
        last_reminder_date DATE,
        notes TEXT,
        internal_notes TEXT,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
        FOREIGN KEY (contact_id) REFERENCES customer_contacts(id) ON DELETE SET NULL,
        FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE SET NULL,
        FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE SET NULL,
        FOREIGN KEY (offer_id) REFERENCES offers(id) ON DELETE SET NULL,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
        FOREIGN KEY (reference_invoice_id) REFERENCES invoices(id) ON DELETE SET NULL,
        INDEX idx_customer (customer_id),
        INDEX idx_status (status),
        INDEX idx_invoice_number (invoice_number),
        INDEX idx_due_date (due_date),
        INDEX idx_reminder (reminder_level)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    
    $pdo->exec("CREATE TABLE IF NOT EXISTS invoice_items (
        id INT AUTO_INCREMENT PRIMARY KEY,
        invoice_id INT NOT NULL,
        position INT DEFAULT 1,
        description TEXT NOT NULL,
        quantity DECIMAL(10,2) DEFAULT 1,
        unit VARCHAR(20) DEFAULT 'Stk',
        unit_price DECIMAL(12,2) DEFAULT 0,
        discount_percent DECIMAL(5,2) DEFAULT 0,
        discount_amount DECIMAL(12,2) DEFAULT 0,
        total_price DECIMAL(12,2) DEFAULT 0,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE CASCADE,
        INDEX idx_invoice (invoice_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    
    // Zahlungen
    $pdo->exec("CREATE TABLE IF NOT EXISTS payments (
        id INT AUTO_INCREMENT PRIMARY KEY,
        invoice_id INT NOT NULL,
        amount DECIMAL(12,2) NOT NULL,
        payment_date DATE,
        payment_method ENUM('bank_transfer', 'cash', 'credit_card', 'paypal', 'other') DEFAULT 'bank_transfer',
        reference VARCHAR(100),
        notes TEXT,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE CASCADE,
        INDEX idx_invoice (invoice_id),
        INDEX idx_payment_date (payment_date)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    
    // Gutschriften
    $pdo->exec("CREATE TABLE IF NOT EXISTS credit_notes (
        id INT AUTO_INCREMENT PRIMARY KEY,
        credit_note_number VARCHAR(20) NOT NULL UNIQUE,
        invoice_id INT NOT NULL,
        customer_id INT NOT NULL,
        user_id INT,
        reason TEXT,
        status ENUM('draft', 'sent', 'refunded') DEFAULT 'draft',
        credit_date DATE,
        subtotal DECIMAL(12,2) DEFAULT 0,
        tax_rate DECIMAL(5,2) DEFAULT 20,
        tax_amount DECIMAL(12,2) DEFAULT 0,
        total_amount DECIMAL(12,2) DEFAULT 0,
        notes TEXT,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE CASCADE,
        FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
        INDEX idx_invoice (invoice_id),
        INDEX idx_customer (customer_id),
        INDEX idx_status (status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    
    $pdo->exec("CREATE TABLE IF NOT EXISTS credit_note_items (
        id INT AUTO_INCREMENT PRIMARY KEY,
        credit_note_id INT NOT NULL,
        position INT DEFAULT 1,
        description TEXT NOT NULL,
        quantity DECIMAL(10,2) DEFAULT 1,
        unit VARCHAR(20) DEFAULT 'Stk',
        unit_price DECIMAL(12,2) DEFAULT 0,
        total_price DECIMAL(12,2) DEFAULT 0,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (credit_note_id) REFERENCES credit_notes(id) ON DELETE CASCADE,
        INDEX idx_credit_note (credit_note_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    
    echo "<p class='success'>✓ Rechnungs-Tabellen erstellt</p>";
    
    // =====================================================
    // 8. MAHNWESEN
    // =====================================================
    echo "<h2>8. Mahnwesen</h2>";
    
    $pdo->exec("CREATE TABLE IF NOT EXISTS reminders (
        id INT AUTO_INCREMENT PRIMARY KEY,
        invoice_id INT NOT NULL,
        reminder_number VARCHAR(20) NOT NULL,
        reminder_level INT NOT NULL DEFAULT 1,
        reminder_date DATE NOT NULL,
        due_date DATE,
        reminder_fee DECIMAL(10,2) DEFAULT 0,
        interest_amount DECIMAL(10,2) DEFAULT 0,
        total_amount DECIMAL(12,2) NOT NULL,
        status ENUM('sent', 'paid', 'escalated') DEFAULT 'sent',
        notes TEXT,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE CASCADE,
        UNIQUE KEY unique_invoice_level (invoice_id, reminder_level),
        INDEX idx_invoice (invoice_id),
        INDEX idx_level (reminder_level),
        INDEX idx_status (status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    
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
    
    $pdo->exec("INSERT IGNORE INTO reminder_levels (level, name, days_after_due, fee, interest_rate) VALUES
        (1, 'Erste Mahnung', 14, 5.00, 0.00),
        (2, 'Zweite Mahnung', 30, 10.00, 5.00),
        (3, 'Dritte Mahnung', 45, 15.00, 8.00),
        (4, 'Inkasso', 60, 0.00, 9.00)");
    
    echo "<p class='success'>✓ Mahnwesen-Tabellen erstellt</p>";
    
    // =====================================================
    // 9. AUSGABEN
    // =====================================================
    echo "<h2>9. Ausgaben</h2>";
    
    $pdo->exec("CREATE TABLE IF NOT EXISTS expenses (
        id INT AUTO_INCREMENT PRIMARY KEY,
        expense_number VARCHAR(20) UNIQUE,
        project_id INT,
        category VARCHAR(50),
        description TEXT NOT NULL,
        amount DECIMAL(12,2) NOT NULL,
        tax_rate DECIMAL(5,2) DEFAULT 20,
        tax_amount DECIMAL(12,2) DEFAULT 0,
        total_amount DECIMAL(12,2) DEFAULT 0,
        expense_date DATE,
        receipt_path VARCHAR(255),
        ocr_data TEXT,
        ocr_confidence DECIMAL(5,2) DEFAULT 0,
        supplier_name VARCHAR(100),
        supplier_vat_id VARCHAR(30),
        status ENUM('draft', 'approved', 'rejected', 'booked') DEFAULT 'draft',
        user_id INT,
        approved_by INT,
        approved_at DATETIME,
        notes TEXT,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE SET NULL,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
        FOREIGN KEY (approved_by) REFERENCES users(id) ON DELETE SET NULL,
        INDEX idx_project (project_id),
        INDEX idx_status (status),
        INDEX idx_expense_date (expense_date)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    
    $pdo->exec("CREATE TABLE IF NOT EXISTS expense_categories (
        id INT AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(50) NOT NULL UNIQUE,
        description TEXT,
        is_active TINYINT(1) DEFAULT 1,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    
    $pdo->exec("INSERT IGNORE INTO expense_categories (name) VALUES
        ('Büromaterial'),
        ('Reisekosten'),
        ('Software'),
        ('Hardware'),
        ('Marketing'),
        ('Telekommunikation'),
        ('Miete'),
        ('Versicherung'),
        ('Fortbildung'),
        ('Sonstiges')");
    
    echo "<p class='success'>✓ Ausgaben-Tabellen erstellt</p>";
    
    // =====================================================
    // 10. ARTIKELSTAMM & LAGER
    // =====================================================
    echo "<h2>10. Artikelstamm & Lagerverwaltung</h2>";
    
    $pdo->exec("CREATE TABLE IF NOT EXISTS article_categories (
        id INT AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(100) NOT NULL UNIQUE,
        description TEXT,
        parent_id INT,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (parent_id) REFERENCES article_categories(id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    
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
    
    // Standardkategorien für Haustechnik
    $pdo->exec("INSERT IGNORE INTO article_categories (name, description) VALUES
        ('Heizung', 'Heizungskomponenten und Zubehör'),
        ('Sanitär', 'Sanitärartikel und Installation'),
        ('Elektro', 'Elektroinstallation und Komponenten'),
        ('Lüftung', 'Lüftungstechnik und Klimatechnik'),
        ('Werkzeuge', 'Handwerkzeuge und Maschinen'),
        ('Material', 'Baustoffe und Verbrauchsmaterial'),
        ('Dienstleistung', 'Dienstleistungen und Arbeitszeit')");
    
    echo "<p class='success'>✓ Artikel-Tabellen erstellt</p>";
    
    // =====================================================
    // 11. LIEFERANTEN & BESTELLUNGEN
    // =====================================================
    echo "<h2>11. Lieferanten & Bestellungen</h2>";
    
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
    
    echo "<p class='success'>✓ Lieferanten- & Bestell-Tabellen erstellt</p>";
    
    // =====================================================
    // 12. FIRMENTEINSTELLUNGEN
    // =====================================================
    echo "<h2>12. Firmeneinstellungen</h2>";
    
    $pdo->exec("CREATE TABLE IF NOT EXISTS company_settings (
        id INT AUTO_INCREMENT PRIMARY KEY,
        setting_key VARCHAR(100) NOT NULL UNIQUE,
        setting_value TEXT,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    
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
        ['default_payment_terms', '14']
    ];
    
    foreach ($defaultSettings as $setting) {
        $pdo->exec("INSERT IGNORE INTO company_settings (setting_key, setting_value) 
            VALUES ('{$setting[0]}', '{$setting[1]}')");
    }
    
    echo "<p class='success'>✓ Firmeneinstellungen erstellt</p>";
    
    // =====================================================
    // 13. PAPIERKORB
    // =====================================================
    echo "<h2>13. Papierkorb-System</h2>";
    
    $pdo->exec("CREATE TABLE IF NOT EXISTS trash (
        id INT AUTO_INCREMENT PRIMARY KEY,
        original_table VARCHAR(50) NOT NULL,
        original_id INT NOT NULL,
        data_json LONGTEXT NOT NULL,
        related_data_json LONGTEXT,
        deleted_by INT,
        deleted_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (deleted_by) REFERENCES users(id) ON DELETE SET NULL,
        INDEX idx_table (original_table),
        INDEX idx_deleted_at (deleted_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    
    echo "<p class='success'>✓ Papierkorb-Tabelle erstellt</p>";
    
    // =====================================================
    // ABSCHLUSS
    // =====================================================
    echo "<hr>";
    echo "<h1 style='color: #28a745;'>✓ Installation erfolgreich!</h1>";
    
    echo "<h2>Login-Daten</h2>";
    echo "<table>";
    echo "<tr><th>Benutzername</th><td><strong>admin</strong></td></tr>";
    echo "<tr><th>Passwort</th><td><strong>admin123</strong></td></tr>";
    echo "<tr><th>Rolle</th><td>Administrator</td></tr>";
    echo "</table>";
    echo "<p class='warning'>⚠ <strong>Wichtig:</strong> Bitte ändere das Passwort nach dem ersten Login!</p>";
    
    echo "<h2>Erstellte Module</h2>";
    echo "<ul>";
    echo "<li>✅ Benutzerverwaltung</li>";
    echo "<li>✅ Kundenverwaltung (CRM)</li>";
    echo "<li>✅ Angebote mit Live-Kalkulation</li>";
    echo "<li>✅ Auftragsverwaltung</li>";
    echo "<li>✅ Projekte mit Zeiterfassung</li>";
    echo "<li>✅ Rechnungen (Standard, Teil-, Schlussrechnungen)</li>";
    echo "<li>✅ Zahlungsverwaltung</li>";
    echo "<li>✅ Gutschriften/Stornos</li>";
    echo "<li>✅ Mahnwesen</li>";
    echo "<li>✅ Ausgaben mit OCR</li>";
    echo "<li>✅ Artikelstamm mit Lager</li>";
    echo "<li>✅ Lieferanten</li>";
    echo "<li>✅ Bestellwesen</li>";
    echo "<li>✅ Firmeneinstellungen</li>";
    echo "<li>✅ Papierkorb-System</li>";
    echo "</ul>";
    
    echo "<h2>Steuersätze (Österreich)</h2>";
    echo "<p>Standard: <strong>20% MwSt.</strong> (weitere: 10%, 13%, 0%)</p>";
    
    echo "<p style='margin-top: 30px;'>";
    echo "<a href='login.php' class='btn btn-success'>→ Zum Login</a>";
    echo "</p>";
    
} catch (Exception $e) {
    echo "<h2 style='color: #dc3545;'>✗ Fehler bei der Installation</h2>";
    echo "<p class='error'>" . htmlspecialchars($e->getMessage()) . "</p>";
    echo "<pre>" . $e->getTraceAsString() . "</pre>";
}

echo "</div></body></html>";
