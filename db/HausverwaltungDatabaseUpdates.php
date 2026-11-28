<?php
/**
 * Hausverwaltung und Schadenportale. Nur additive, wiederholbare Änderungen.
 */
trait HausverwaltungDatabaseUpdates
{
    private function hvAddColumn(string $table, string $column, string $definition): void
    {
        if (!$this->tableExists($table) || $this->columnExists($table, $column)) {
            return;
        }
        $this->pdo->exec('ALTER TABLE `' . $table . '` ADD COLUMN `' . $column . '` ' . $definition);
    }

    private function updateTo2970(): void
    {
        $this->hvAddColumn('customers', 'hv_bank_name', 'VARCHAR(120) NULL');
        $this->hvAddColumn('customers', 'hv_iban', 'VARCHAR(42) NULL');
        $this->hvAddColumn('customers', 'hv_bic', 'VARCHAR(16) NULL');
        $this->hvAddColumn('customers', 'hv_nutzwert_sum', 'DECIMAL(12,4) NULL');
        $this->hvAddColumn('customers', 'hv_contract_note', 'TEXT NULL');
        $this->hvAddColumn('customers', 'unit_usage', 'VARCHAR(32) NULL');
        $this->hvAddColumn('customers', 'unit_area_sqm', 'DECIMAL(10,2) NULL');
        $this->hvAddColumn('customers', 'unit_nutzwert', 'DECIMAL(12,4) NULL');
        $this->hvAddColumn('customers', 'unit_persons', 'DECIMAL(6,2) NULL');

        $this->hvAddColumn('expenses', 'hv_weg_id', 'INT NULL');
        $this->hvAddColumn('expenses', 'hv_cost_type', 'VARCHAR(40) NULL');
        $this->hvAddColumn('expenses', 'hv_is_heating', 'TINYINT(1) NOT NULL DEFAULT 0');
        $this->hvAddColumn('expenses', 'hv_allocatable', 'TINYINT(1) NOT NULL DEFAULT 1');
        if ($this->tableExists('expenses') && !$this->indexExists('expenses', 'idx_expenses_hv_weg')) {
            $this->pdo->exec('ALTER TABLE expenses ADD INDEX idx_expenses_hv_weg (hv_weg_id)');
        }

        $engine = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS hv_professionals (
            id INT AUTO_INCREMENT PRIMARY KEY,
            company_name VARCHAR(160) NOT NULL,
            contact_name VARCHAR(160) NULL,
            trade VARCHAR(80) NOT NULL DEFAULT 'Sonstiges',
            email VARCHAR(160) NULL,
            phone VARCHAR(60) NULL,
            street VARCHAR(160) NULL,
            zip_code VARCHAR(16) NULL,
            city VARCHAR(80) NULL,
            notes TEXT NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            portal_username VARCHAR(80) NULL,
            portal_password_hash VARCHAR(255) NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uq_hv_pro_user (portal_username)
        ) $engine");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS hv_portal_accounts (
            id INT AUTO_INCREMENT PRIMARY KEY,
            role VARCHAR(20) NOT NULL,
            contact_id INT NULL,
            unit_id INT NULL,
            weg_id INT NULL,
            username VARCHAR(80) NOT NULL,
            password_hash VARCHAR(255) NOT NULL,
            finance_visible TINYINT(1) NOT NULL DEFAULT 0,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uq_hv_portal_user (username),
            INDEX idx_hv_portal_unit (unit_id),
            INDEX idx_hv_portal_weg (weg_id)
        ) $engine");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS hv_ownerships (
            id INT AUTO_INCREMENT PRIMARY KEY,
            unit_id INT NOT NULL,
            contact_id INT NULL,
            owner_name VARCHAR(160) NOT NULL,
            share_value DECIMAL(12,4) NOT NULL DEFAULT 100,
            share_basis VARCHAR(20) NOT NULL DEFAULT 'prozent',
            valid_from DATE NOT NULL,
            valid_to DATE NULL,
            notes TEXT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_hv_own_unit (unit_id)
        ) $engine");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS hv_leases (
            id INT AUTO_INCREMENT PRIMARY KEY,
            unit_id INT NOT NULL,
            contact_id INT NULL,
            tenant_name VARCHAR(160) NOT NULL,
            rent_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
            bk_advance DECIMAL(12,2) NOT NULL DEFAULT 0,
            indexation_note VARCHAR(500) NULL,
            start_date DATE NULL,
            fixed_until DATE NULL,
            notice_given_on DATE NULL,
            notice_effective DATE NULL,
            notice_note TEXT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'aktiv',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_hv_lease_unit (unit_id)
        ) $engine");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS hv_deposits (
            id INT AUTO_INCREMENT PRIMARY KEY,
            lease_id INT NULL,
            unit_id INT NOT NULL,
            amount DECIMAL(12,2) NOT NULL DEFAULT 0,
            paid_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
            paid_on DATE NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'offen',
            notes TEXT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_hv_dep_unit (unit_id)
        ) $engine");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS hv_handovers (
            id INT AUTO_INCREMENT PRIMARY KEY,
            unit_id INT NOT NULL,
            lease_id INT NULL,
            direction VARCHAR(20) NOT NULL,
            protocol_date DATE NULL,
            defects TEXT NULL,
            notes TEXT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_hv_hand_unit (unit_id)
        ) $engine");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS hv_handover_meters (
            id INT AUTO_INCREMENT PRIMARY KEY,
            handover_id INT NOT NULL,
            meter_kind VARCHAR(30) NOT NULL,
            meter_number VARCHAR(60) NULL,
            reading_value DECIMAL(14,3) NULL,
            INDEX idx_hv_hm_hand (handover_id)
        ) $engine");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS hv_insurances (
            id INT AUTO_INCREMENT PRIMARY KEY,
            weg_id INT NOT NULL,
            insurer VARCHAR(160) NOT NULL,
            policy_number VARCHAR(80) NULL,
            deductible DECIMAL(12,2) NULL,
            valid_from DATE NULL,
            valid_to DATE NULL,
            notes TEXT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_hv_ins_weg (weg_id)
        ) $engine");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS hv_damage_cases (
            id INT AUTO_INCREMENT PRIMARY KEY,
            case_number VARCHAR(30) NOT NULL,
            genossenschaft_id INT NULL,
            weg_id INT NULL,
            unit_id INT NULL,
            reporter_role VARCHAR(20) NOT NULL DEFAULT 'verwaltung',
            reporter_account_id INT NULL,
            reporter_name VARCHAR(160) NULL,
            kind VARCHAR(40) NOT NULL DEFAULT 'schaden',
            title VARCHAR(200) NOT NULL,
            description TEXT NULL,
            status VARCHAR(40) NOT NULL DEFAULT 'gemeldet',
            insurance_id INT NULL,
            insurance_claim_no VARCHAR(80) NULL,
            project_id INT NULL,
            appointment_note VARCHAR(255) NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uq_hv_case_no (case_number),
            INDEX idx_hv_case_weg (weg_id),
            INDEX idx_hv_case_unit (unit_id),
            INDEX idx_hv_case_project (project_id)
        ) $engine");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS hv_damage_files (
            id INT AUTO_INCREMENT PRIMARY KEY,
            case_id INT NOT NULL,
            request_id INT NULL,
            stored_name VARCHAR(180) NOT NULL,
            original_name VARCHAR(200) NULL,
            mime VARCHAR(80) NULL,
            size_bytes INT NOT NULL DEFAULT 0,
            uploaded_by_role VARCHAR(20) NOT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_hv_file_case (case_id)
        ) $engine");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS hv_damage_requests (
            id INT AUTO_INCREMENT PRIMARY KEY,
            case_id INT NOT NULL,
            professional_id INT NOT NULL,
            status VARCHAR(30) NOT NULL DEFAULT 'offen',
            progress VARCHAR(40) NOT NULL DEFAULT 'anfrage',
            message TEXT NULL,
            appointment_proposal VARCHAR(255) NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            responded_at DATETIME NULL,
            INDEX idx_hv_req_case (case_id),
            INDEX idx_hv_req_pro (professional_id)
        ) $engine");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS hv_damage_offers (
            id INT AUTO_INCREMENT PRIMARY KEY,
            request_id INT NOT NULL,
            case_id INT NOT NULL,
            professional_id INT NOT NULL,
            title VARCHAR(200) NOT NULL,
            amount DECIMAL(12,2) NOT NULL DEFAULT 0,
            description TEXT NULL,
            valid_until DATE NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_hv_off_case (case_id)
        ) $engine");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS hv_damage_reports (
            id INT AUTO_INCREMENT PRIMARY KEY,
            request_id INT NULL,
            case_id INT NOT NULL,
            professional_id INT NULL,
            body TEXT NOT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_hv_rep_case (case_id)
        ) $engine");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS hv_case_messages (
            id INT AUTO_INCREMENT PRIMARY KEY,
            case_id INT NOT NULL,
            author_role VARCHAR(20) NOT NULL,
            author_label VARCHAR(160) NOT NULL,
            body TEXT NOT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_hv_msg_case (case_id)
        ) $engine");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS hv_case_status_log (
            id INT AUTO_INCREMENT PRIMARY KEY,
            case_id INT NOT NULL,
            status VARCHAR(40) NOT NULL,
            note VARCHAR(255) NULL,
            actor_role VARCHAR(20) NOT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_hv_log_case (case_id)
        ) $engine");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS hv_budgets (
            id INT AUTO_INCREMENT PRIMARY KEY,
            weg_id INT NOT NULL,
            year INT NOT NULL,
            title VARCHAR(160) NOT NULL,
            notes TEXT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_hv_bud_weg (weg_id, year)
        ) $engine");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS hv_budget_lines (
            id INT AUTO_INCREMENT PRIMARY KEY,
            budget_id INT NOT NULL,
            cost_type VARCHAR(40) NOT NULL,
            distribution_key VARCHAR(20) NOT NULL DEFAULT 'nutzwert',
            amount DECIMAL(12,2) NOT NULL DEFAULT 0,
            INDEX idx_hv_bl_bud (budget_id)
        ) $engine");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS hv_charges (
            id INT AUTO_INCREMENT PRIMARY KEY,
            weg_id INT NULL,
            unit_id INT NOT NULL,
            kind VARCHAR(20) NOT NULL,
            period_year INT NOT NULL,
            period_month INT NOT NULL,
            amount DECIMAL(12,2) NOT NULL DEFAULT 0,
            open_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
            due_date DATE NULL,
            description VARCHAR(255) NULL,
            payer_label VARCHAR(160) NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'offen',
            mandate_id INT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_hv_charge (unit_id, kind, period_year, period_month),
            INDEX idx_hv_charge_weg (weg_id),
            INDEX idx_hv_charge_status (status)
        ) $engine");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS hv_settlements (
            id INT AUTO_INCREMENT PRIMARY KEY,
            weg_id INT NOT NULL,
            year INT NOT NULL,
            kind VARCHAR(20) NOT NULL,
            title VARCHAR(160) NOT NULL,
            notes TEXT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_hv_set_weg (weg_id, year)
        ) $engine");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS hv_settlement_lines (
            id INT AUTO_INCREMENT PRIMARY KEY,
            settlement_id INT NOT NULL,
            cost_type VARCHAR(40) NOT NULL,
            distribution_key VARCHAR(20) NOT NULL DEFAULT 'nutzwert',
            actual_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
            is_heating TINYINT(1) NOT NULL DEFAULT 0,
            allocatable TINYINT(1) NOT NULL DEFAULT 1,
            INDEX idx_hv_sl_set (settlement_id)
        ) $engine");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS hv_settlement_results (
            id INT AUTO_INCREMENT PRIMARY KEY,
            settlement_id INT NOT NULL,
            unit_id INT NOT NULL,
            owner_label VARCHAR(160) NOT NULL,
            share_base DECIMAL(14,4) NOT NULL DEFAULT 0,
            cost_share DECIMAL(12,2) NOT NULL DEFAULT 0,
            heating_share DECIMAL(12,2) NOT NULL DEFAULT 0,
            advance DECIMAL(12,2) NOT NULL DEFAULT 0,
            balance DECIMAL(12,2) NOT NULL DEFAULT 0,
            INDEX idx_hv_sr_set (settlement_id)
        ) $engine");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS hv_reserves (
            id INT AUTO_INCREMENT PRIMARY KEY,
            weg_id INT NOT NULL,
            entry_date DATE NOT NULL,
            direction VARCHAR(20) NOT NULL,
            amount DECIMAL(12,2) NOT NULL DEFAULT 0,
            note VARCHAR(255) NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_hv_res_weg (weg_id)
        ) $engine");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS hv_trust_accounts (
            id INT AUTO_INCREMENT PRIMARY KEY,
            weg_id INT NOT NULL,
            bank_name VARCHAR(120) NULL,
            iban VARCHAR(42) NULL,
            bic VARCHAR(16) NULL,
            account_label VARCHAR(160) NULL,
            notes TEXT NULL,
            UNIQUE KEY uq_hv_trust_weg (weg_id)
        ) $engine");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS hv_meters (
            id INT AUTO_INCREMENT PRIMARY KEY,
            unit_id INT NOT NULL,
            kind VARCHAR(20) NOT NULL,
            meter_number VARCHAR(60) NULL,
            location_note VARCHAR(160) NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            INDEX idx_hv_meter_unit (unit_id)
        ) $engine");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS hv_meter_readings (
            id INT AUTO_INCREMENT PRIMARY KEY,
            meter_id INT NOT NULL,
            reading_date DATE NOT NULL,
            value DECIMAL(14,3) NOT NULL,
            note VARCHAR(255) NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_hv_read_meter (meter_id)
        ) $engine");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS hv_sepa_mandates (
            id INT AUTO_INCREMENT PRIMARY KEY,
            unit_id INT NOT NULL,
            debtor_name VARCHAR(160) NOT NULL,
            iban VARCHAR(42) NOT NULL,
            bic VARCHAR(16) NULL,
            mandate_ref VARCHAR(35) NOT NULL,
            signed_on DATE NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'aktiv',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_hv_mandate_ref (mandate_ref),
            INDEX idx_hv_man_unit (unit_id)
        ) $engine");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS hv_bank_imports (
            id INT AUTO_INCREMENT PRIMARY KEY,
            filename VARCHAR(180) NULL,
            row_count INT NOT NULL DEFAULT 0,
            imported_at DATETIME DEFAULT CURRENT_TIMESTAMP
        ) $engine");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS hv_bank_lines (
            id INT AUTO_INCREMENT PRIMARY KEY,
            import_id INT NOT NULL,
            booking_date DATE NULL,
            amount DECIMAL(12,2) NOT NULL DEFAULT 0,
            purpose VARCHAR(255) NULL,
            counterpart VARCHAR(160) NULL,
            charge_id INT NULL,
            matched TINYINT(1) NOT NULL DEFAULT 0,
            INDEX idx_hv_bank_imp (import_id)
        ) $engine");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS hv_dunning_runs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            run_date DATE NOT NULL,
            interest_rate DECIMAL(6,3) NOT NULL DEFAULT 4,
            note TEXT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        ) $engine");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS hv_dunning_items (
            id INT AUTO_INCREMENT PRIMARY KEY,
            run_id INT NOT NULL,
            charge_id INT NOT NULL,
            open_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
            days_overdue INT NOT NULL DEFAULT 0,
            interest_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
            note VARCHAR(255) NULL,
            INDEX idx_hv_dun_run (run_id)
        ) $engine");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS hv_installments (
            id INT AUTO_INCREMENT PRIMARY KEY,
            charge_id INT NOT NULL,
            due_date DATE NOT NULL,
            amount DECIMAL(12,2) NOT NULL DEFAULT 0,
            note VARCHAR(255) NULL,
            paid TINYINT(1) NOT NULL DEFAULT 0,
            INDEX idx_hv_inst_charge (charge_id)
        ) $engine");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS hv_resolutions (
            id INT AUTO_INCREMENT PRIMARY KEY,
            weg_id INT NOT NULL,
            assembly_id INT NULL,
            resolution_date DATE NULL,
            wording TEXT NOT NULL,
            majority VARCHAR(120) NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'offen',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_hv_resl_weg (weg_id)
        ) $engine");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS hv_assemblies (
            id INT AUTO_INCREMENT PRIMARY KEY,
            weg_id INT NOT NULL,
            meeting_date DATE NULL,
            location VARCHAR(200) NULL,
            invitation_text TEXT NULL,
            agenda TEXT NULL,
            attendance TEXT NULL,
            protocol TEXT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_hv_ass_weg (weg_id)
        ) $engine");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS hv_documents (
            id INT AUTO_INCREMENT PRIMARY KEY,
            weg_id INT NULL,
            title VARCHAR(200) NOT NULL,
            doc_type VARCHAR(40) NOT NULL DEFAULT 'sonstiges',
            body TEXT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_hv_doc_weg (weg_id)
        ) $engine");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS hv_settings (
            setting_key VARCHAR(60) PRIMARY KEY,
            setting_value VARCHAR(255) NOT NULL
        ) $engine");
        $this->pdo->exec("INSERT IGNORE INTO hv_settings (setting_key, setting_value) VALUES
            ('interest_rate', '4.000'),
            ('creditor_name', ''),
            ('creditor_iban', ''),
            ('creditor_bic', ''),
            ('creditor_scheme', '')");

        error_log('Update 2.97.0: Hausverwaltung, Schäden, Portale.');
    }

    private function updateTo2980(): void
    {
        $engine = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS hv_registrations (
            id INT AUTO_INCREMENT PRIMARY KEY,
            role VARCHAR(20) NOT NULL,
            status VARCHAR(30) NOT NULL,
            first_name VARCHAR(80) NOT NULL,
            last_name VARCHAR(80) NOT NULL,
            email VARCHAR(160) NOT NULL,
            phone VARCHAR(60) NULL,
            company_name VARCHAR(160) NULL,
            trade VARCHAR(80) NULL,
            weg_id INT NULL,
            unit_id INT NULL,
            reason TEXT NULL,
            target_contact_id INT NULL,
            target_professional_id INT NULL,
            target_ownership_id INT NULL,
            target_unit_id INT NULL,
            target_weg_id INT NULL,
            suggestion_label VARCHAR(200) NULL,
            match_note VARCHAR(255) NULL,
            password_hash VARCHAR(255) NULL,
            token_hash CHAR(64) NULL,
            token_expires DATETIME NULL,
            delivery_token VARCHAR(80) NULL,
            mail_sent TINYINT(1) NOT NULL DEFAULT 0,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            decided_at DATETIME NULL,
            INDEX idx_hv_reg_status (status),
            INDEX idx_hv_reg_email (email),
            INDEX idx_hv_reg_token (token_hash)
        ) $engine");
        error_log('Update 2.98.0: Portal-Registrierung mit Prüfung und Bestätigungslink.');
    }
}
