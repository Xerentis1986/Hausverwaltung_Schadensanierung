<?php
/**
 * Datenbank-Updates für klassischen Webshop (Artikelstamm, Kundenkonten, Preislisten)
 */

trait WebShopDatabaseUpdates
{
    /**
     * Update 2.43.0 – Webshop: Artikel-Flag, Shop-Konten, Rabattregeln
     */
    private function updateTo2430(): void
    {
        if ($this->tableExists('articles') && !$this->columnExists('articles', 'is_webshop')) {
            $this->pdo->exec(
                'ALTER TABLE articles ADD COLUMN is_webshop TINYINT(1) NOT NULL DEFAULT 0 AFTER is_active'
            );
        }

        if (!$this->tableExists('shop_accounts')) {
            $this->pdo->exec("CREATE TABLE shop_accounts (
                id INT AUTO_INCREMENT PRIMARY KEY,
                customer_id INT NOT NULL,
                email VARCHAR(255) NOT NULL,
                password_hash VARCHAR(255) NOT NULL,
                account_type ENUM('b2c','b2b') NOT NULL DEFAULT 'b2c',
                status ENUM('pending','active','rejected') NOT NULL DEFAULT 'pending',
                session_token VARCHAR(64) NULL,
                session_expires_at DATETIME NULL,
                approved_at DATETIME NULL,
                approved_by INT NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uk_shop_email (email),
                UNIQUE KEY uk_shop_customer (customer_id),
                INDEX idx_shop_status (status),
                INDEX idx_shop_session (session_token)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        }

        if (!$this->tableExists('shop_price_rules')) {
            $this->pdo->exec("CREATE TABLE shop_price_rules (
                id INT AUTO_INCREMENT PRIMARY KEY,
                customer_id INT NULL,
                customer_type ENUM('private','b2b','all') NOT NULL DEFAULT 'all',
                category_id INT NULL,
                article_id INT NULL,
                discount_percent DECIMAL(8,4) NULL,
                fixed_price DECIMAL(12,4) NULL,
                note VARCHAR(255) NULL,
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                INDEX idx_spr_customer (customer_id),
                INDEX idx_spr_type (customer_type),
                INDEX idx_spr_category (category_id),
                INDEX idx_spr_article (article_id),
                INDEX idx_spr_active (is_active)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        }

        error_log('Update 2.43.0: Webshop (is_webshop, shop_accounts, shop_price_rules) installiert.');
    }

    /**
     * Update 2.44.0 – Webshop: Mollie-Zahlungen, E-Mail-Einstellungen
     */
    private function updateTo2440(): void
    {
        if (!$this->tableExists('shop_mollie_payments')) {
            $this->pdo->exec("CREATE TABLE shop_mollie_payments (
                id INT AUTO_INCREMENT PRIMARY KEY,
                order_id INT NOT NULL,
                customer_id INT NOT NULL,
                mollie_payment_id VARCHAR(40) NOT NULL,
                amount DECIMAL(12,2) NOT NULL,
                currency CHAR(3) NOT NULL DEFAULT 'EUR',
                payment_mode VARCHAR(20) NOT NULL DEFAULT 'full',
                order_total_gross DECIMAL(12,2) NULL,
                status VARCHAR(30) NOT NULL DEFAULT 'open',
                checkout_url VARCHAR(500) NULL,
                paid_at DATETIME NULL,
                webhook_payload MEDIUMTEXT NULL,
                confirmation_email_sent TINYINT(1) NOT NULL DEFAULT 0,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uq_shop_mollie_payment (mollie_payment_id),
                INDEX idx_shop_mollie_order (order_id, created_at DESC),
                INDEX idx_shop_mollie_status (status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        }

        if ($this->tableExists('company_settings')) {
            $defaults = [
                ['webshop_mollie_enabled', '0'],
                ['webshop_mollie_mode', 'full'],
                ['webshop_mollie_percent', '100'],
                ['webshop_mollie_fixed', '500'],
                ['webshop_mollie_max', '10000'],
                ['webshop_mollie_description', 'Webshop-Bestellung'],
                ['webshop_order_email_customer', '1'],
                ['webshop_order_email_admin', '1'],
                ['webshop_order_admin_email', ''],
            ];
            foreach ($defaults as [$key, $value]) {
                $exists = $this->fetchOne('SELECT id FROM company_settings WHERE setting_key = ?', [$key]);
                if (!$exists) {
                    $this->insert('company_settings', [
                        'setting_key' => $key,
                        'setting_value' => $value,
                    ]);
                }
            }
        }

        error_log('Update 2.44.0: Webshop Mollie + E-Mail-Einstellungen installiert.');
    }

    /**
     * Update 2.45.0 – Webshop: PDF-Bestellbestätigung per E-Mail
     */
    private function updateTo2450(): void
    {
        if ($this->tableExists('company_settings')) {
            $exists = $this->fetchOne(
                'SELECT id FROM company_settings WHERE setting_key = ?',
                ['webshop_order_email_pdf']
            );
            if (!$exists) {
                $this->insert('company_settings', [
                    'setting_key' => 'webshop_order_email_pdf',
                    'setting_value' => '1',
                ]);
            }
        }
        error_log('Update 2.45.0: webshop_order_email_pdf Einstellung.');
    }

    /**
     * Update 2.47.0 – Webshop: Rechnung nach Mollie-Zahlung (Fulfillment-Spalten)
     */
    private function updateTo2470(): void
    {
        if (!$this->tableExists('shop_mollie_payments')) {
            return;
        }

        $cols = [
            'invoice_id' => 'INT NULL AFTER customer_id',
            'fulfillment_at' => 'DATETIME NULL AFTER paid_at',
            'fulfillment_error' => 'TEXT NULL AFTER fulfillment_at',
        ];
        foreach ($cols as $col => $def) {
            if (!$this->columnExists('shop_mollie_payments', $col)) {
                $this->pdo->exec('ALTER TABLE shop_mollie_payments ADD COLUMN ' . $col . ' ' . $def);
            }
        }

        error_log('Update 2.47.0: shop_mollie_payments Fulfillment (Rechnung nach Zahlung).');
    }
}
