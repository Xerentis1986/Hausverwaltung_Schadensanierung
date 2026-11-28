<?php
/**
 * CRM-Suite Erweiterungen (15 Feature-Bereiche) – DB 2.34.0
 */
trait CrmSuiteDatabaseUpdates
{
    private function updateTo2340(): void
    {
        if ($this->tableExists('crm_tasks')) {
            if (!$this->columnExists('crm_tasks', 'order_id')) {
                $this->pdo->exec('ALTER TABLE crm_tasks ADD COLUMN order_id INT NULL AFTER offer_id');
            }
            if (!$this->columnExists('crm_tasks', 'pipeline_stage_id')) {
                $this->pdo->exec('ALTER TABLE crm_tasks ADD COLUMN pipeline_stage_id INT NULL AFTER order_id');
            }
            if (!$this->columnExists('crm_tasks', 'deal_value')) {
                $this->pdo->exec('ALTER TABLE crm_tasks ADD COLUMN deal_value DECIMAL(12,2) NULL AFTER pipeline_stage_id');
            }
            if (!$this->columnExists('crm_tasks', 'score')) {
                $this->pdo->exec('ALTER TABLE crm_tasks ADD COLUMN score INT NOT NULL DEFAULT 0 AFTER deal_value');
            }
        }

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS crm_pipeline_stages (
            id INT AUTO_INCREMENT PRIMARY KEY,
            slug VARCHAR(40) NOT NULL,
            title VARCHAR(120) NOT NULL,
            sort_order INT NOT NULL DEFAULT 0,
            win_probability INT NOT NULL DEFAULT 0,
            is_won TINYINT(1) NOT NULL DEFAULT 0,
            is_lost TINYINT(1) NOT NULL DEFAULT 0,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            UNIQUE KEY uq_crm_pipeline_slug (slug)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS crm_appointments (
            id INT AUTO_INCREMENT PRIMARY KEY,
            customer_id INT NULL,
            task_id INT NULL,
            equipment_id INT NULL,
            project_id INT NULL,
            title VARCHAR(255) NOT NULL,
            starts_at DATETIME NOT NULL,
            ends_at DATETIME NULL,
            assigned_to INT NULL,
            location VARCHAR(255) NULL,
            status ENUM('planned','confirmed','done','cancelled') NOT NULL DEFAULT 'planned',
            notes TEXT NULL,
            created_by INT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_crm_appt_start (starts_at, status),
            INDEX idx_crm_appt_assign (assigned_to, starts_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS maintenance_contracts (
            id INT AUTO_INCREMENT PRIMARY KEY,
            customer_id INT NOT NULL,
            equipment_id INT NULL,
            title VARCHAR(255) NOT NULL,
            start_date DATE NOT NULL,
            end_date DATE NULL,
            visits_per_year INT NOT NULL DEFAULT 4,
            amount_net DECIMAL(12,2) NOT NULL DEFAULT 0,
            billing_interval ENUM('monthly','quarterly','yearly','once') NOT NULL DEFAULT 'yearly',
            status ENUM('draft','active','paused','ended') NOT NULL DEFAULT 'active',
            next_billing_date DATE NULL,
            notes TEXT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_maint_contract_customer (customer_id, status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS customer_documents (
            id INT AUTO_INCREMENT PRIMARY KEY,
            customer_id INT NOT NULL,
            category VARCHAR(60) NOT NULL DEFAULT 'general',
            original_name VARCHAR(255) NOT NULL,
            stored_path VARCHAR(500) NOT NULL,
            mime_type VARCHAR(120) NULL,
            file_size INT NULL,
            uploaded_by INT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_customer_docs (customer_id, created_at DESC)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS customer_communications (
            id INT AUTO_INCREMENT PRIMARY KEY,
            customer_id INT NOT NULL,
            task_id INT NULL,
            offer_id INT NULL,
            order_id INT NULL,
            channel ENUM('note','email','phone','meeting','system','portal') NOT NULL DEFAULT 'note',
            direction ENUM('in','out','internal') NOT NULL DEFAULT 'internal',
            subject VARCHAR(255) NULL,
            body TEXT NULL,
            meta_json TEXT NULL,
            created_by INT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_comm_customer (customer_id, created_at DESC),
            INDEX idx_comm_task (task_id, created_at DESC)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS project_checklist_templates (
            id INT AUTO_INCREMENT PRIMARY KEY,
            slug VARCHAR(60) NOT NULL,
            title VARCHAR(160) NOT NULL,
            project_type VARCHAR(60) NOT NULL DEFAULT 'pool',
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            UNIQUE KEY uq_pct_slug (slug)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS project_checklist_template_items (
            id INT AUTO_INCREMENT PRIMARY KEY,
            template_id INT NOT NULL,
            title VARCHAR(255) NOT NULL,
            sort_order INT NOT NULL DEFAULT 0,
            INDEX idx_pcti_template (template_id, sort_order)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS project_checklist_runs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            project_id INT NOT NULL,
            template_id INT NULL,
            title VARCHAR(160) NOT NULL,
            status ENUM('open','done') NOT NULL DEFAULT 'open',
            created_by INT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            completed_at DATETIME NULL,
            INDEX idx_pcr_project (project_id, status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS project_checklist_run_items (
            id INT AUTO_INCREMENT PRIMARY KEY,
            run_id INT NOT NULL,
            title VARCHAR(255) NOT NULL,
            sort_order INT NOT NULL DEFAULT 0,
            is_done TINYINT(1) NOT NULL DEFAULT 0,
            done_at DATETIME NULL,
            done_by INT NULL,
            INDEX idx_pcri_run (run_id, sort_order)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS crm_followup_rules (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(160) NOT NULL,
            trigger_type ENUM('offer_stale','lead_step_overdue','maintenance_due') NOT NULL,
            trigger_days INT NOT NULL DEFAULT 7,
            action_type ENUM('create_task_step','create_communication','send_email') NOT NULL DEFAULT 'create_task_step',
            email_subject VARCHAR(255) NULL,
            email_body TEXT NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS crm_followup_queue (
            id INT AUTO_INCREMENT PRIMARY KEY,
            rule_id INT NULL,
            customer_id INT NULL,
            task_id INT NULL,
            offer_id INT NULL,
            scheduled_at DATETIME NOT NULL,
            status ENUM('pending','done','skipped') NOT NULL DEFAULT 'pending',
            result_message TEXT NULL,
            executed_at DATETIME NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_followup_pending (status, scheduled_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS customer_portal_tokens (
            id INT AUTO_INCREMENT PRIMARY KEY,
            customer_id INT NOT NULL,
            token_hash CHAR(64) NOT NULL,
            expires_at DATETIME NOT NULL,
            last_access_at DATETIME NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_portal_token (token_hash),
            INDEX idx_portal_customer (customer_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS integration_endpoints (
            id INT AUTO_INCREMENT PRIMARY KEY,
            provider VARCHAR(60) NOT NULL,
            title VARCHAR(120) NOT NULL,
            config_json TEXT NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 0,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uq_integration_provider (provider)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS role_dashboard_widgets (
            id INT AUTO_INCREMENT PRIMARY KEY,
            role VARCHAR(40) NOT NULL,
            widget_key VARCHAR(60) NOT NULL,
            sort_order INT NOT NULL DEFAULT 0,
            is_visible TINYINT(1) NOT NULL DEFAULT 1,
            UNIQUE KEY uq_role_widget (role, widget_key)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->seedCrmSuite2340();
        error_log('Update 2.34.0: CRM-Suite (Pipeline, Termine, Verträge, Portal, Timeline, …).');
    }

    private function seedCrmSuite2340(): void
    {
        $stages = [
            ['slug' => 'new', 'title' => 'Neu', 'sort' => 10, 'prob' => 5],
            ['slug' => 'contacted', 'title' => 'Kontaktiert', 'sort' => 20, 'prob' => 15],
            ['slug' => 'visit', 'title' => 'Besichtigung', 'sort' => 30, 'prob' => 30],
            ['slug' => 'offer', 'title' => 'Angebot', 'sort' => 40, 'prob' => 50],
            ['slug' => 'negotiation', 'title' => 'Verhandlung', 'sort' => 50, 'prob' => 70],
            ['slug' => 'won', 'title' => 'Gewonnen', 'sort' => 60, 'prob' => 100, 'won' => 1],
            ['slug' => 'lost', 'title' => 'Verloren', 'sort' => 70, 'prob' => 0, 'lost' => 1],
        ];
        foreach ($stages as $s) {
            $ex = $this->fetchOne('SELECT id FROM crm_pipeline_stages WHERE slug = ?', [$s['slug']]);
            if ($ex) {
                continue;
            }
            $this->pdo->prepare(
                'INSERT INTO crm_pipeline_stages (slug, title, sort_order, win_probability, is_won, is_lost) VALUES (?,?,?,?,?,?)'
            )->execute([
                $s['slug'],
                $s['title'],
                $s['sort'],
                $s['prob'],
                !empty($s['won']) ? 1 : 0,
                !empty($s['lost']) ? 1 : 0,
            ]);
        }

        $integrations = [
            ['datev_export', 'DATEV Export (Stub)'],
            ['google_calendar', 'Google Kalender (Stub)'],
            ['outlook_calendar', 'Outlook Kalender (Stub)'],
            ['whatsapp_notify', 'WhatsApp Benachrichtigung (Stub)'],
            ['webhook_out', 'Webhook ausgehend (Stub)'],
        ];
        foreach ($integrations as [$prov, $title]) {
            $ex = $this->fetchOne('SELECT id FROM integration_endpoints WHERE provider = ?', [$prov]);
            if (!$ex) {
                $this->pdo->prepare('INSERT INTO integration_endpoints (provider, title, config_json, is_active) VALUES (?,?,?,0)')
                    ->execute([$prov, $title, '{}']);
            }
        }

        $rules = [
            ['Angebot ohne Rückmeldung (7 Tage)', 'offer_stale', 7, 'create_task_step'],
            ['Überfälliger Lead-Schritt', 'lead_step_overdue', 0, 'create_communication'],
        ];
        foreach ($rules as [$name, $type, $days, $action]) {
            $ex = $this->fetchOne('SELECT id FROM crm_followup_rules WHERE name = ?', [$name]);
            if (!$ex) {
                $this->pdo->prepare(
                    'INSERT INTO crm_followup_rules (name, trigger_type, trigger_days, action_type, is_active) VALUES (?,?,?,?,1)'
                )->execute([$name, $type, $days, $action]);
            }
        }

        // Feste Poolbau-Checklistenpunkte werden nicht mehr angelegt.
        // Neue Punkte liegen ab Version 2.94.0 in checklist_templates.

        $roles = [
            'admin' => ['widget-stats', 'widget-crm-funnel', 'widget-maintenance', 'widget-recent', 'widget-quick', 'widget-website-analytics'],
            'manager' => ['widget-stats', 'widget-crm-funnel', 'widget-maintenance', 'widget-recent', 'widget-quick'],
            'user' => ['widget-stats', 'widget-maintenance', 'widget-recent', 'widget-quick'],
            'monteur' => ['widget-stats', 'widget-maintenance', 'widget-recent', 'widget-quick'],
        ];
        foreach ($roles as $role => $widgets) {
            $sort = 0;
            foreach ($widgets as $w) {
                $ex = $this->fetchOne('SELECT id FROM role_dashboard_widgets WHERE role = ? AND widget_key = ?', [$role, $w]);
                if (!$ex) {
                    $this->pdo->prepare('INSERT INTO role_dashboard_widgets (role, widget_key, sort_order, is_visible) VALUES (?,?,?,1)')
                        ->execute([$role, $w, $sort += 10]);
                }
            }
        }
    }

    private function updateTo2600(): void
    {
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS article_label_templates (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(120) NOT NULL,
            width_mm DECIMAL(8,2) NOT NULL DEFAULT 50,
            height_mm DECIMAL(8,2) NOT NULL DEFAULT 30,
            layout_json LONGTEXT NOT NULL,
            output_modes JSON NULL,
            sheet_preset VARCHAR(60) NULL,
            sheet_config JSON NULL,
            is_system TINYINT(1) NOT NULL DEFAULT 0,
            is_default TINYINT(1) NOT NULL DEFAULT 0,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_label_tpl_default (is_default)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS article_label_print_jobs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NULL,
            template_id INT NULL,
            article_ids JSON NOT NULL,
            copies INT NOT NULL DEFAULT 1,
            output_format VARCHAR(10) NOT NULL DEFAULT 'pdf',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_label_print_user (user_id, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS pos_receipts (
            id INT AUTO_INCREMENT PRIMARY KEY,
            hellocash_receipt_id VARCHAR(80) NULL,
            receipt_number VARCHAR(80) NULL,
            receipt_type VARCHAR(40) NOT NULL DEFAULT 'sale',
            total_gross DECIMAL(12,2) NOT NULL DEFAULT 0,
            tax_breakdown JSON NULL,
            payment_method VARCHAR(60) NULL,
            customer_id INT NULL,
            user_id INT NULL,
            status VARCHAR(30) NOT NULL DEFAULT 'completed',
            test_mode TINYINT(1) NOT NULL DEFAULT 0,
            raw_response JSON NULL,
            pdf_path VARCHAR(500) NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_pos_receipt_date (created_at),
            INDEX idx_pos_receipt_hc (hellocash_receipt_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS pos_receipt_items (
            id INT AUTO_INCREMENT PRIMARY KEY,
            receipt_id INT NOT NULL,
            article_id INT NULL,
            description VARCHAR(255) NOT NULL,
            quantity DECIMAL(12,3) NOT NULL DEFAULT 1,
            unit_price DECIMAL(12,2) NOT NULL DEFAULT 0,
            tax_rate DECIMAL(5,2) NOT NULL DEFAULT 20,
            line_total DECIMAL(12,2) NOT NULL DEFAULT 0,
            INDEX idx_pos_item_receipt (receipt_id),
            FOREIGN KEY (receipt_id) REFERENCES pos_receipts(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS pos_sync_log (
            id INT AUTO_INCREMENT PRIMARY KEY,
            entity_type VARCHAR(40) NOT NULL,
            entity_id INT NULL,
            direction ENUM('to_hellocash','from_hellocash') NOT NULL,
            status VARCHAR(30) NOT NULL DEFAULT 'pending',
            payload JSON NULL,
            response JSON NULL,
            error_message TEXT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_pos_sync_entity (entity_type, entity_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS pos_cash_sessions (
            id INT AUTO_INCREMENT PRIMARY KEY,
            hellocash_session_id VARCHAR(80) NULL,
            user_id INT NULL,
            opened_at DATETIME NOT NULL,
            closed_at DATETIME NULL,
            opening_balance DECIMAL(12,2) NOT NULL DEFAULT 0,
            closing_balance DECIMAL(12,2) NULL,
            status ENUM('open','closed') NOT NULL DEFAULT 'open',
            notes TEXT NULL,
            INDEX idx_pos_session_status (status, opened_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS pos_receipt_templates (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(120) NOT NULL,
            width_mm DECIMAL(8,2) NOT NULL DEFAULT 80,
            layout_json LONGTEXT NOT NULL,
            is_default TINYINT(1) NOT NULL DEFAULT 0,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS pos_offline_queue (
            id INT AUTO_INCREMENT PRIMARY KEY,
            action_type VARCHAR(40) NOT NULL,
            payload JSON NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'pending',
            attempts INT NOT NULL DEFAULT 0,
            last_error TEXT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            processed_at DATETIME NULL,
            INDEX idx_pos_queue_status (status, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        require_once __DIR__ . '/../modules/labels/label_presets.php';
        if (class_exists('LabelPresets')) {
            LabelPresets::seedIfEmpty($this);
        }
    }

    private function updateTo2610(): void
    {
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS erp_mail_messages (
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
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_mail_folder (folder, sent_at),
            INDEX idx_mail_user (user_id, folder),
            INDEX idx_mail_customer (customer_id),
            INDEX idx_mail_document (document_type, document_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS erp_mail_attachments (
            id INT AUTO_INCREMENT PRIMARY KEY,
            message_id INT NOT NULL,
            filename VARCHAR(255) NOT NULL,
            mime_type VARCHAR(120) NOT NULL DEFAULT 'application/octet-stream',
            file_size INT NOT NULL DEFAULT 0,
            storage_path VARCHAR(500) NOT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_mail_att_msg (message_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        error_log('Update 2.61.0: erp_mail_messages, erp_mail_attachments.');
    }

    /**
     * Update 2.76.0 – Inventurmodul
     */
    private function updateTo2760(): void
    {
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS inventory_sessions (
            id INT AUTO_INCREMENT PRIMARY KEY,
            number VARCHAR(40) NOT NULL,
            name VARCHAR(200) NOT NULL,
            type ENUM('full','partial') NOT NULL DEFAULT 'full',
            status ENUM('draft','running','completed','cancelled') NOT NULL DEFAULT 'draft',
            stock_date DATE NULL,
            filter_storage_location VARCHAR(100) NULL,
            filter_category_id INT NULL,
            filter_search VARCHAR(255) NULL,
            notes TEXT NULL,
            apply_stock TINYINT(1) NOT NULL DEFAULT 0,
            applied_at DATETIME NULL,
            applied_by INT NULL,
            started_at DATETIME NULL,
            completed_at DATETIME NULL,
            created_by INT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uq_inventory_number (number),
            INDEX idx_inventory_status (status),
            INDEX idx_inventory_stock_date (stock_date)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS inventory_lines (
            id INT AUTO_INCREMENT PRIMARY KEY,
            session_id INT NOT NULL,
            article_id INT NOT NULL,
            article_number VARCHAR(80) NOT NULL DEFAULT '',
            article_name VARCHAR(255) NOT NULL DEFAULT '',
            barcode VARCHAR(80) NULL,
            storage_location VARCHAR(100) NULL,
            expected_qty DECIMAL(10,2) NOT NULL DEFAULT 0,
            counted_qty DECIMAL(10,2) NULL,
            is_counted TINYINT(1) NOT NULL DEFAULT 0,
            difference DECIMAL(10,2) NULL,
            counted_by INT NULL,
            counted_at DATETIME NULL,
            notes VARCHAR(500) NULL,
            stock_applied TINYINT(1) NOT NULL DEFAULT 0,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uq_inventory_line (session_id, article_id),
            INDEX idx_inventory_lines_session (session_id),
            INDEX idx_inventory_lines_article (article_id),
            INDEX idx_inventory_lines_counted (session_id, is_counted)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS inventory_audit (
            id INT AUTO_INCREMENT PRIMARY KEY,
            session_id INT NOT NULL,
            line_id INT NULL,
            user_id INT NULL,
            action VARCHAR(50) NOT NULL,
            details VARCHAR(1000) NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_inventory_audit_session (session_id, created_at),
            INDEX idx_inventory_audit_user (user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        error_log('Update 2.76.0: inventory_sessions, inventory_lines, inventory_audit.');
    }

    /**
     * Update 2.77.0 – Inventur in Modulrechten / Navigation absichern
     */
    private function updateTo2770(): void
    {
        $settingsFile = dirname(__DIR__) . '/modules/settings/settings.class.php';
        if (!is_file($settingsFile)) {
            return;
        }
        require_once $settingsFile;

        // Fehlende Keys nachziehen + Inventur für Nicht-Monteure aktivieren
        // (verhindert unsichtbaren Menüpunkt nach Modul-Einführung).
        if (method_exists('Settings', 'ensureMissingModulePermissionKeys')) {
            Settings::ensureMissingModulePermissionKeys();
        }

        $perms = Settings::getModulePermissions();
        $changed = false;
        foreach ($perms as $role => $map) {
            if ($role === 'monteur') {
                continue;
            }
            if (empty($map['inventur'])) {
                $perms[$role]['inventur'] = true;
                $changed = true;
            }
        }
        if ($changed) {
            Settings::saveModulePermissions($perms);
        }

        error_log('Update 2.77.0: Inventur-Modulrechte für Navigation aktiviert.');
    }

    /**
     * Update 2.79.0 – Preispflege-Modul (Tabellen + Modulrechte)
     */
    private function updateTo2790(): void
    {
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS price_adjustment_runs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            number VARCHAR(40) NOT NULL,
            name VARCHAR(200) NOT NULL,
            notes TEXT NULL,
            status ENUM('draft','previewed','applied','undone','cancelled') NOT NULL DEFAULT 'draft',
            action_type VARCHAR(40) NOT NULL,
            action_value DECIMAL(12,4) NOT NULL DEFAULT 0,
            action_direction ENUM('up','down') NOT NULL DEFAULT 'up',
            filter_category_id INT NULL,
            filter_discount_group VARCHAR(80) NULL,
            filter_hauptwarengruppe VARCHAR(120) NULL,
            filter_supplier_id INT NULL,
            filter_article_id INT NULL,
            filter_search VARCHAR(255) NULL,
            filter_is_active TINYINT(1) NULL DEFAULT 1,
            affected_count INT NOT NULL DEFAULT 0,
            skipped_trial_count INT NOT NULL DEFAULT 0,
            sum_ek_diff DECIMAL(14,2) NOT NULL DEFAULT 0,
            sum_vk_diff DECIMAL(14,2) NOT NULL DEFAULT 0,
            created_by INT NULL,
            applied_by INT NULL,
            applied_at DATETIME NULL,
            undone_by INT NULL,
            undone_at DATETIME NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uq_price_adj_number (number),
            INDEX idx_price_adj_status (status),
            INDEX idx_price_adj_created (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS price_adjustment_lines (
            id INT AUTO_INCREMENT PRIMARY KEY,
            run_id INT NOT NULL,
            article_id INT NOT NULL,
            article_number VARCHAR(80) NOT NULL DEFAULT '',
            article_name VARCHAR(255) NOT NULL DEFAULT '',
            old_purchase_price DECIMAL(12,4) NOT NULL DEFAULT 0,
            new_purchase_price DECIMAL(12,4) NOT NULL DEFAULT 0,
            old_selling_price DECIMAL(12,4) NOT NULL DEFAULT 0,
            new_selling_price DECIMAL(12,4) NOT NULL DEFAULT 0,
            old_vk_markup_percent DECIMAL(10,4) NULL,
            new_vk_markup_percent DECIMAL(10,4) NULL,
            skipped_trial TINYINT(1) NOT NULL DEFAULT 0,
            applied TINYINT(1) NOT NULL DEFAULT 0,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_price_adj_line (run_id, article_id),
            INDEX idx_price_adj_lines_run (run_id),
            INDEX idx_price_adj_lines_article (article_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS price_adjustment_audit (
            id INT AUTO_INCREMENT PRIMARY KEY,
            run_id INT NOT NULL,
            user_id INT NULL,
            action VARCHAR(50) NOT NULL,
            details VARCHAR(1000) NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_price_adj_audit_run (run_id, created_at),
            INDEX idx_price_adj_audit_user (user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $settingsFile = dirname(__DIR__) . '/modules/settings/settings.class.php';
        if (is_file($settingsFile)) {
            require_once $settingsFile;
            if (method_exists('Settings', 'ensureMissingModulePermissionKeys')) {
                Settings::ensureMissingModulePermissionKeys();
            }
            $perms = Settings::getModulePermissions();
            $changed = false;
            foreach ($perms as $role => $map) {
                if ($role === 'monteur') {
                    continue;
                }
                if (empty($map['preispflege'])) {
                    $perms[$role]['preispflege'] = true;
                    $changed = true;
                }
            }
            if ($changed) {
                Settings::saveModulePermissions($perms);
            }
        }

        error_log('Update 2.79.0: price_adjustment_* Tabellen + Preispflege-Modulrechte.');
    }

    /**
     * Update 2.80.0 – Preisaktionen (zeitlich begrenzt, Snapshot/Restore)
     */
    private function updateTo2800(): void
    {
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS price_promotions (
            id INT AUTO_INCREMENT PRIMARY KEY,
            number VARCHAR(40) NOT NULL,
            name VARCHAR(200) NOT NULL,
            notes TEXT NULL,
            status ENUM('draft','scheduled','active','ended','cancelled') NOT NULL DEFAULT 'draft',
            valid_from DATE NOT NULL,
            valid_to DATE NOT NULL,
            action_type VARCHAR(40) NOT NULL,
            action_value DECIMAL(12,4) NOT NULL DEFAULT 0,
            action_direction ENUM('up','down') NOT NULL DEFAULT 'up',
            filter_category_id INT NULL,
            filter_discount_group VARCHAR(80) NULL,
            filter_hauptwarengruppe VARCHAR(120) NULL,
            filter_supplier_id INT NULL,
            filter_article_id INT NULL,
            filter_search VARCHAR(255) NULL,
            filter_is_active TINYINT(1) NULL DEFAULT 1,
            affected_count INT NOT NULL DEFAULT 0,
            skipped_trial_count INT NOT NULL DEFAULT 0,
            skipped_overlap_count INT NOT NULL DEFAULT 0,
            sum_vk_diff DECIMAL(14,2) NOT NULL DEFAULT 0,
            created_by INT NULL,
            activated_by INT NULL,
            activated_at DATETIME NULL,
            ended_by INT NULL,
            ended_at DATETIME NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uq_price_promo_number (number),
            INDEX idx_price_promo_status (status),
            INDEX idx_price_promo_dates (valid_from, valid_to),
            INDEX idx_price_promo_created (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS price_promotion_lines (
            id INT AUTO_INCREMENT PRIMARY KEY,
            promotion_id INT NOT NULL,
            article_id INT NOT NULL,
            article_number VARCHAR(80) NOT NULL DEFAULT '',
            article_name VARCHAR(255) NOT NULL DEFAULT '',
            base_selling_price DECIMAL(12,4) NOT NULL DEFAULT 0,
            promo_selling_price DECIMAL(12,4) NOT NULL DEFAULT 0,
            base_vk_markup_percent DECIMAL(10,4) NULL,
            promo_vk_markup_percent DECIMAL(10,4) NULL,
            skipped_trial TINYINT(1) NOT NULL DEFAULT 0,
            skipped_overlap TINYINT(1) NOT NULL DEFAULT 0,
            applied TINYINT(1) NOT NULL DEFAULT 0,
            restored TINYINT(1) NOT NULL DEFAULT 0,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_price_promo_line (promotion_id, article_id),
            INDEX idx_price_promo_lines_promo (promotion_id),
            INDEX idx_price_promo_lines_article (article_id),
            INDEX idx_price_promo_lines_applied (applied, restored)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS price_promotion_audit (
            id INT AUTO_INCREMENT PRIMARY KEY,
            promotion_id INT NOT NULL,
            user_id INT NULL,
            action VARCHAR(50) NOT NULL,
            details VARCHAR(1000) NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_price_promo_audit_promo (promotion_id, created_at),
            INDEX idx_price_promo_audit_user (user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        error_log('Update 2.80.0: price_promotions / price_promotion_lines / price_promotion_audit.');
    }

    /**
     * Update 2.81.0 – Acht lizenzpflichtige Upgrade-Module (Stücklisten, Mehrlager, …)
     */
    private function updateTo2810(): void
    {
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS bom_headers (
            id INT AUTO_INCREMENT PRIMARY KEY,
            article_id INT NOT NULL,
            name VARCHAR(200) NOT NULL,
            notes TEXT NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            explode_on_docs TINYINT(1) NOT NULL DEFAULT 0,
            created_by INT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uq_bom_article (article_id),
            INDEX idx_bom_active (is_active)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS bom_components (
            id INT AUTO_INCREMENT PRIMARY KEY,
            bom_id INT NOT NULL,
            component_article_id INT NOT NULL,
            quantity DECIMAL(12,4) NOT NULL DEFAULT 1,
            unit VARCHAR(40) NULL,
            sort_order INT NOT NULL DEFAULT 0,
            notes VARCHAR(255) NULL,
            INDEX idx_bom_comp_bom (bom_id),
            INDEX idx_bom_comp_article (component_article_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS wh_locations (
            id INT AUTO_INCREMENT PRIMARY KEY,
            code VARCHAR(40) NOT NULL,
            name VARCHAR(200) NOT NULL,
            address VARCHAR(500) NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            is_default TINYINT(1) NOT NULL DEFAULT 0,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_wh_code (code),
            INDEX idx_wh_active (is_active)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS wh_stock (
            id INT AUTO_INCREMENT PRIMARY KEY,
            warehouse_id INT NOT NULL,
            article_id INT NOT NULL,
            qty DECIMAL(14,4) NOT NULL DEFAULT 0,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uq_wh_stock (warehouse_id, article_id),
            INDEX idx_wh_stock_article (article_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS wh_transfers (
            id INT AUTO_INCREMENT PRIMARY KEY,
            number VARCHAR(40) NOT NULL,
            from_warehouse_id INT NOT NULL,
            to_warehouse_id INT NOT NULL,
            status ENUM('draft','posted','cancelled') NOT NULL DEFAULT 'draft',
            notes TEXT NULL,
            created_by INT NULL,
            posted_by INT NULL,
            posted_at DATETIME NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_wh_transfer_number (number),
            INDEX idx_wh_transfer_status (status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS wh_transfer_lines (
            id INT AUTO_INCREMENT PRIMARY KEY,
            transfer_id INT NOT NULL,
            article_id INT NOT NULL,
            quantity DECIMAL(14,4) NOT NULL DEFAULT 0,
            INDEX idx_wh_tline_transfer (transfer_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS cpl_lists (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(200) NOT NULL,
            customer_id INT NULL,
            customer_group VARCHAR(80) NULL,
            valid_from DATE NULL,
            valid_to DATE NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            notes TEXT NULL,
            created_by INT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_cpl_customer (customer_id),
            INDEX idx_cpl_active (is_active, valid_from, valid_to)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS cpl_items (
            id INT AUTO_INCREMENT PRIMARY KEY,
            list_id INT NOT NULL,
            article_id INT NOT NULL,
            price DECIMAL(12,4) NOT NULL DEFAULT 0,
            min_qty DECIMAL(12,4) NOT NULL DEFAULT 1,
            notes VARCHAR(255) NULL,
            INDEX idx_cpl_items_list (list_id),
            INDEX idx_cpl_items_article (article_id, min_qty)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS datev_exports (
            id INT AUTO_INCREMENT PRIMARY KEY,
            number VARCHAR(40) NOT NULL,
            doc_type ENUM('invoice','expense') NOT NULL DEFAULT 'invoice',
            date_from DATE NOT NULL,
            date_to DATE NOT NULL,
            filename VARCHAR(255) NULL,
            row_count INT NOT NULL DEFAULT 0,
            status VARCHAR(40) NOT NULL DEFAULT 'draft',
            notes TEXT NULL,
            created_by INT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_datev_number (number),
            INDEX idx_datev_created (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS batch_records (
            id INT AUTO_INCREMENT PRIMARY KEY,
            article_id INT NOT NULL,
            batch_number VARCHAR(100) NOT NULL,
            serial_number VARCHAR(100) NULL,
            qty DECIMAL(14,4) NOT NULL DEFAULT 0,
            received_at DATE NULL,
            expires_at DATE NULL,
            warehouse_hint VARCHAR(120) NULL,
            notes TEXT NULL,
            created_by INT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_batch_article (article_id),
            INDEX idx_batch_number (batch_number),
            INDEX idx_batch_expires (expires_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS batch_movements (
            id INT AUTO_INCREMENT PRIMARY KEY,
            batch_id INT NOT NULL,
            movement_type ENUM('we','inventur','adjust','out') NOT NULL DEFAULT 'adjust',
            qty DECIMAL(14,4) NOT NULL DEFAULT 0,
            ref_type VARCHAR(40) NULL,
            ref_id INT NULL,
            note VARCHAR(500) NULL,
            created_by INT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_batch_mov_batch (batch_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS batch_article_settings (
            article_id INT NOT NULL PRIMARY KEY,
            track_batch TINYINT(1) NOT NULL DEFAULT 0,
            track_serial TINYINT(1) NOT NULL DEFAULT 0
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS svc_contracts (
            id INT AUTO_INCREMENT PRIMARY KEY,
            number VARCHAR(40) NOT NULL,
            customer_id INT NOT NULL,
            equipment_id INT NULL,
            title VARCHAR(200) NOT NULL,
            interval_months INT NOT NULL DEFAULT 12,
            next_due DATE NOT NULL,
            last_done DATE NULL,
            annual_fee DECIMAL(12,2) NULL,
            status ENUM('active','paused','ended') NOT NULL DEFAULT 'active',
            notes TEXT NULL,
            created_by INT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uq_svc_number (number),
            INDEX idx_svc_due (status, next_due),
            INDEX idx_svc_customer (customer_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS svc_contract_events (
            id INT AUTO_INCREMENT PRIMARY KEY,
            contract_id INT NOT NULL,
            event_type VARCHAR(40) NOT NULL,
            event_date DATE NOT NULL,
            notes VARCHAR(1000) NULL,
            invoice_id INT NULL,
            created_by INT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_svc_evt_contract (contract_id, event_date)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS field_pro_jobs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            project_id INT NULL,
            customer_id INT NULL,
            title VARCHAR(200) NOT NULL,
            require_signature TINYINT(1) NOT NULL DEFAULT 1,
            require_photo TINYINT(1) NOT NULL DEFAULT 0,
            material_booking_pro TINYINT(1) NOT NULL DEFAULT 0,
            status ENUM('open','done') NOT NULL DEFAULT 'open',
            created_by INT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_field_pro_status (status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS field_pro_signatures (
            id INT AUTO_INCREMENT PRIMARY KEY,
            job_id INT NOT NULL,
            signer_name VARCHAR(200) NULL,
            signature_data MEDIUMTEXT NOT NULL,
            signed_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            created_by INT NULL,
            INDEX idx_field_pro_sig_job (job_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS field_pro_photos (
            id INT AUTO_INCREMENT PRIMARY KEY,
            job_id INT NOT NULL,
            file_path VARCHAR(500) NOT NULL,
            caption VARCHAR(255) NULL,
            created_by INT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_field_pro_photo_job (job_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS field_pro_materials (
            id INT AUTO_INCREMENT PRIMARY KEY,
            job_id INT NOT NULL,
            article_id INT NOT NULL,
            qty DECIMAL(12,4) NOT NULL DEFAULT 1,
            note VARCHAR(255) NULL,
            created_by INT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_field_pro_mat_job (job_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS disp_rules (
            id INT AUTO_INCREMENT PRIMARY KEY,
            article_id INT NOT NULL,
            min_qty DECIMAL(14,4) NOT NULL DEFAULT 0,
            max_qty DECIMAL(14,4) NOT NULL DEFAULT 0,
            reorder_qty DECIMAL(14,4) NOT NULL DEFAULT 0,
            lead_time_days INT NOT NULL DEFAULT 0,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            notes TEXT NULL,
            created_by INT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uq_disp_article (article_id),
            INDEX idx_disp_active (is_active)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS disp_runs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            created_by INT NULL,
            suggestion_count INT NOT NULL DEFAULT 0,
            notes VARCHAR(500) NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS disp_suggestions (
            id INT AUTO_INCREMENT PRIMARY KEY,
            run_id INT NOT NULL,
            article_id INT NOT NULL,
            suggested_qty DECIMAL(14,4) NOT NULL DEFAULT 0,
            status VARCHAR(20) NOT NULL DEFAULT 'open',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_disp_sug_run (run_id),
            INDEX idx_disp_sug_status (status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        // Modulrechte für Upgrade-Keys nachziehen (Core bleibt offen)
        if (class_exists('Settings') && method_exists('Settings', 'ensureMissingModulePermissionKeys')) {
            Settings::ensureMissingModulePermissionKeys();
        } else {
            require_once dirname(__DIR__) . '/modules/settings/settings.class.php';
            if (method_exists('Settings', 'ensureMissingModulePermissionKeys')) {
                Settings::ensureMissingModulePermissionKeys();
            }
        }

        error_log('Update 2.81.0: Upgrade-Module Tabellen (BOM, Mehrlager, Kundenpreise, DATEV, Chargen, Serviceverträge, Außendienst Pro, Disposition).');
    }

    /**
     * Update 2.81.1 – DATEV-Export Pro (Einstellungen, Protokoll, Belegmarkierung)
     */
    private function updateTo2811(): void
    {
        if ($this->tableExists('datev_exports')) {
            $cols = [
                'export_kind' => "VARCHAR(40) NOT NULL DEFAULT 'invoice' AFTER doc_type",
                'status_filter' => "VARCHAR(20) NOT NULL DEFAULT 'all' AFTER date_to",
                'only_unexported' => "TINYINT(1) NOT NULL DEFAULT 1 AFTER status_filter",
                'include_master_data' => "TINYINT(1) NOT NULL DEFAULT 0 AFTER only_unexported",
                'include_pdfs' => "TINYINT(1) NOT NULL DEFAULT 0 AFTER include_master_data",
                'override_reexport' => "TINYINT(1) NOT NULL DEFAULT 0 AFTER include_pdfs",
                'zip_filename' => "VARCHAR(255) NULL AFTER filename",
                'warning_count' => "INT NOT NULL DEFAULT 0 AFTER row_count",
                'error_count' => "INT NOT NULL DEFAULT 0 AFTER warning_count",
                'validation_json' => "MEDIUMTEXT NULL AFTER error_count",
                'settings_snapshot' => "TEXT NULL AFTER validation_json",
                'generated_at' => "DATETIME NULL AFTER created_at",
            ];
            foreach ($cols as $col => $definition) {
                if (!$this->columnExists('datev_exports', $col)) {
                    $this->pdo->exec("ALTER TABLE datev_exports ADD COLUMN {$col} {$definition}");
                }
            }
        } else {
            $this->pdo->exec("CREATE TABLE IF NOT EXISTS datev_exports (
                id INT AUTO_INCREMENT PRIMARY KEY,
                number VARCHAR(40) NOT NULL,
                doc_type ENUM('invoice','expense') NOT NULL DEFAULT 'invoice',
                export_kind VARCHAR(40) NOT NULL DEFAULT 'invoice',
                date_from DATE NOT NULL,
                date_to DATE NOT NULL,
                status_filter VARCHAR(20) NOT NULL DEFAULT 'all',
                only_unexported TINYINT(1) NOT NULL DEFAULT 1,
                include_master_data TINYINT(1) NOT NULL DEFAULT 0,
                include_pdfs TINYINT(1) NOT NULL DEFAULT 0,
                override_reexport TINYINT(1) NOT NULL DEFAULT 0,
                filename VARCHAR(255) NULL,
                zip_filename VARCHAR(255) NULL,
                row_count INT NOT NULL DEFAULT 0,
                warning_count INT NOT NULL DEFAULT 0,
                error_count INT NOT NULL DEFAULT 0,
                validation_json MEDIUMTEXT NULL,
                settings_snapshot TEXT NULL,
                status VARCHAR(40) NOT NULL DEFAULT 'draft',
                notes TEXT NULL,
                created_by INT NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                generated_at DATETIME NULL,
                UNIQUE KEY uq_datev_number (number),
                INDEX idx_datev_created (created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        }

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS datev_export_items (
            id INT AUTO_INCREMENT PRIMARY KEY,
            export_id INT NOT NULL,
            source_type VARCHAR(20) NOT NULL,
            source_id INT NOT NULL,
            account_no VARCHAR(20) NULL,
            contra_account VARCHAR(20) NULL,
            amount DECIMAL(12,2) NOT NULL DEFAULT 0,
            tax_rate DECIMAL(5,2) NULL,
            ref_number VARCHAR(80) NULL,
            beleg_date DATE NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_datev_item_export (export_id, source_type, source_id),
            INDEX idx_datev_item_source (source_type, source_id),
            INDEX idx_datev_item_export (export_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS datev_settings (
            setting_key VARCHAR(80) NOT NULL PRIMARY KEY,
            setting_value TEXT NULL,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        error_log('Update 2.81.1: DATEV-Export Pro (Einstellungen, Export-Items, erweiterte Export-Felder).');
    }

    /**
     * Update 2.81.2 – Außendienst Pro: Einsatzzentrale, Checklisten, Zeit, Protokolle
     */
    private function updateTo2812(): void
    {
        if ($this->tableExists('field_pro_jobs')) {
            $jobCols = [
                'job_number' => "VARCHAR(40) NULL AFTER id",
                'job_type' => "VARCHAR(40) NOT NULL DEFAULT 'wartung' AFTER title",
                'priority' => "VARCHAR(20) NOT NULL DEFAULT 'normal' AFTER job_type",
                'assigned_user_id' => "INT NULL AFTER customer_id",
                'equipment_id' => "INT NULL AFTER assigned_user_id",
                'svc_contract_id' => "INT NULL AFTER equipment_id",
                'scheduled_date' => "DATE NULL AFTER svc_contract_id",
                'scheduled_time' => "VARCHAR(10) NULL AFTER scheduled_date",
                'address_street' => "VARCHAR(255) NULL AFTER scheduled_time",
                'address_zip' => "VARCHAR(20) NULL AFTER address_street",
                'address_city' => "VARCHAR(120) NULL AFTER address_zip",
                'office_notes' => "TEXT NULL AFTER address_city",
                'tech_notes' => "TEXT NULL AFTER office_notes",
                'completion_notes' => "TEXT NULL AFTER tech_notes",
                'failure_reason' => "VARCHAR(500) NULL AFTER completion_notes",
                'report_html' => "MEDIUMTEXT NULL AFTER failure_reason",
                'started_at' => "DATETIME NULL AFTER report_html",
                'arrived_at' => "DATETIME NULL AFTER started_at",
                'completed_at' => "DATETIME NULL AFTER arrived_at",
                'updated_at' => "DATETIME NULL AFTER completed_at",
            ];
            foreach ($jobCols as $col => $definition) {
                if (!$this->columnExists('field_pro_jobs', $col)) {
                    $this->pdo->exec("ALTER TABLE field_pro_jobs ADD COLUMN {$col} {$definition}");
                }
            }

            try {
                $this->pdo->exec("ALTER TABLE field_pro_jobs MODIFY COLUMN status VARCHAR(30) NOT NULL DEFAULT 'planned'");
            } catch (Throwable $e) {
                error_log('Update 2.81.2 field_pro_jobs.status: ' . $e->getMessage());
            }
            $this->pdo->exec("UPDATE field_pro_jobs SET status = 'planned' WHERE status = 'open' OR status = '' OR status IS NULL");

            if (!$this->indexExists('field_pro_jobs', 'idx_field_pro_sched')) {
                try {
                    $this->pdo->exec('ALTER TABLE field_pro_jobs ADD INDEX idx_field_pro_sched (scheduled_date, assigned_user_id)');
                } catch (Throwable $e) {
                    error_log('Update 2.81.2 idx_field_pro_sched: ' . $e->getMessage());
                }
            }
            if (!$this->indexExists('field_pro_jobs', 'uq_field_pro_job_number')) {
                try {
                    $this->pdo->exec('ALTER TABLE field_pro_jobs ADD UNIQUE INDEX uq_field_pro_job_number (job_number)');
                } catch (Throwable $e) {
                    error_log('Update 2.81.2 uq_field_pro_job_number: ' . $e->getMessage());
                }
            }
        }

        if ($this->tableExists('field_pro_photos') && !$this->columnExists('field_pro_photos', 'photo_kind')) {
            $this->pdo->exec("ALTER TABLE field_pro_photos ADD COLUMN photo_kind VARCHAR(20) NOT NULL DEFAULT 'other' AFTER caption");
        }
        if ($this->tableExists('field_pro_materials')) {
            if (!$this->columnExists('field_pro_materials', 'booked_to_stock')) {
                $this->pdo->exec("ALTER TABLE field_pro_materials ADD COLUMN booked_to_stock TINYINT(1) NOT NULL DEFAULT 0 AFTER note");
            }
            if (!$this->columnExists('field_pro_materials', 'stock_movement_id')) {
                $this->pdo->exec("ALTER TABLE field_pro_materials ADD COLUMN stock_movement_id INT NULL AFTER booked_to_stock");
            }
        }

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS field_pro_checklist_templates (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(150) NOT NULL,
            job_type VARCHAR(40) NOT NULL DEFAULT 'wartung',
            device_type VARCHAR(100) NULL,
            items_json TEXT NOT NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_field_pro_tpl_type (job_type, is_active)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS field_pro_checklist_items (
            id INT AUTO_INCREMENT PRIMARY KEY,
            job_id INT NOT NULL,
            sort_order INT NOT NULL DEFAULT 0,
            label VARCHAR(255) NOT NULL,
            is_done TINYINT(1) NOT NULL DEFAULT 0,
            notes VARCHAR(500) NULL,
            done_at DATETIME NULL,
            INDEX idx_field_pro_chk_job (job_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS field_pro_time_entries (
            id INT AUTO_INCREMENT PRIMARY KEY,
            job_id INT NOT NULL,
            user_id INT NULL,
            entry_type VARCHAR(30) NOT NULL DEFAULT 'arbeit',
            started_at DATETIME NOT NULL,
            ended_at DATETIME NULL,
            minutes INT NULL,
            notes VARCHAR(255) NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_field_pro_time_job (job_id),
            INDEX idx_field_pro_time_user (user_id, started_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        // Standard-Checklisten (Poolbau / Handwerk)
        $tplCount = (int) ($this->fetchOne('SELECT COUNT(*) AS c FROM field_pro_checklist_templates')['c'] ?? 0);
        if ($tplCount === 0) {
            $templates = [
                [
                    'name' => 'Poolwartung Standard',
                    'job_type' => 'wartung',
                    'device_type' => 'Pool',
                    'items' => [
                        'Wasserwerte prüfen (pH, Chlor/ORP, Alkalität)',
                        'Skimmer & Siebkorb reinigen',
                        'Filteranlage prüfen / rückspülen',
                        'Pumpe & Technikraum Kontrolle',
                        'Chemie nachdosieren / dokumentieren',
                        'Umfeld & Einbauteile Sichtprüfung',
                        'Kundenhinweise / nächster Termin',
                    ],
                ],
                [
                    'name' => 'Störungsdiagnose',
                    'job_type' => 'stoerung',
                    'device_type' => null,
                    'items' => [
                        'Fehlerbild / Kundenmeldung aufnehmen',
                        'Sicherheit prüfen (Strom, Wasser, Absperrung)',
                        'Ursache eingrenzen',
                        'Maßnahme durchführen / Ersatzteil notieren',
                        'Funktionstest',
                        'Kunde über Ergebnis informieren',
                    ],
                ],
                [
                    'name' => 'Montage / Inbetriebnahme',
                    'job_type' => 'montage',
                    'device_type' => null,
                    'items' => [
                        'Anlieferung / Material komplett',
                        'Montage laut Plan',
                        'Anschlüsse & Dichtheit prüfen',
                        'Funktionstest / Einweisung Kunde',
                        'Foto Dokumentation vor/nach',
                        'Übergabeprotokoll / Unterschrift',
                    ],
                ],
                [
                    'name' => 'Aufmaß vor Ort',
                    'job_type' => 'aufmass',
                    'device_type' => null,
                    'items' => [
                        'Objekt / Zugang klären',
                        'Maße aufnehmen (Skizze/Foto)',
                        'Bestandsaufnahme Technik',
                        'Besonderheiten / Hindernisse notieren',
                        'Nächste Schritte mit Kunde abstimmen',
                    ],
                ],
            ];
            $ins = $this->pdo->prepare(
                'INSERT INTO field_pro_checklist_templates (name, job_type, device_type, items_json, is_active, created_at)
                 VALUES (?, ?, ?, ?, 1, NOW())'
            );
            foreach ($templates as $t) {
                $ins->execute([
                    $t['name'],
                    $t['job_type'],
                    $t['device_type'],
                    json_encode($t['items'], JSON_UNESCAPED_UNICODE),
                ]);
            }
        }

        // Bestehende Aufträge ohne Nummer nachziehen
        if ($this->tableExists('field_pro_jobs') && $this->columnExists('field_pro_jobs', 'job_number')) {
            $rows = $this->fetchAll('SELECT id FROM field_pro_jobs WHERE job_number IS NULL OR job_number = \'\' ORDER BY id ASC');
            foreach ($rows as $row) {
                $num = 'AD-' . date('Y') . '-' . str_pad((string) (int) $row['id'], 5, '0', STR_PAD_LEFT);
                $this->pdo->prepare('UPDATE field_pro_jobs SET job_number = ? WHERE id = ?')->execute([$num, (int) $row['id']]);
            }
        }

        error_log('Update 2.81.2: Außendienst Pro Einsatzzentrale (Jobs erweitert, Checklisten, Zeiterfassung).');
    }

    /**
     * Update 2.81.3 – Serviceverträge: bearbeitbarer Vertragstext, Laufzeit, Positionen, Status
     */
    private function updateTo2813(): void
    {
        if ($this->tableExists('svc_contracts')) {
            $cols = [
                'contract_type' => "VARCHAR(80) NULL AFTER title",
                'valid_from' => "DATE NULL AFTER interval_months",
                'valid_to' => "DATE NULL AFTER valid_from",
                'body_html' => "MEDIUMTEXT NULL AFTER notes",
                'template_key' => "VARCHAR(60) NULL AFTER body_html",
                'conditions_text' => "TEXT NULL AFTER template_key",
            ];
            foreach ($cols as $col => $definition) {
                if (!$this->columnExists('svc_contracts', $col)) {
                    $this->pdo->exec("ALTER TABLE svc_contracts ADD COLUMN {$col} {$definition}");
                }
            }

            // Status: Entwurf / Aktiv / Gekündigt (Legacy pausiert/beendet migrieren)
            try {
                $this->pdo->exec("ALTER TABLE svc_contracts MODIFY COLUMN status VARCHAR(20) NOT NULL DEFAULT 'active'");
            } catch (Throwable $e) {
                error_log('Update 2.81.3 svc_contracts.status: ' . $e->getMessage());
            }
            $this->pdo->exec("UPDATE svc_contracts SET status = 'draft' WHERE status = 'paused'");
            $this->pdo->exec("UPDATE svc_contracts SET status = 'cancelled' WHERE status = 'ended'");
            $this->pdo->exec("UPDATE svc_contracts SET valid_from = DATE(created_at) WHERE valid_from IS NULL AND created_at IS NOT NULL");
        }

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS svc_contract_items (
            id INT AUTO_INCREMENT PRIMARY KEY,
            contract_id INT NOT NULL,
            sort_order INT NOT NULL DEFAULT 0,
            description VARCHAR(500) NOT NULL,
            qty DECIMAL(12,2) NOT NULL DEFAULT 1,
            unit VARCHAR(40) NULL,
            unit_price DECIMAL(12,2) NULL,
            INDEX idx_svc_items_contract (contract_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        error_log('Update 2.81.3: Serviceverträge (Vertragstext, Laufzeit, Positionen, Status Entwurf/Aktiv/Gekündigt).');
    }

    /**
     * Update 2.81.4 – Disposition & Bestellungen Pro (Min/Max, Lieferant, Vorschläge → PO)
     */
    private function updateTo2814(): void
    {
        if ($this->tableExists('disp_rules')) {
            $ruleCols = [
                'supplier_id' => 'INT NULL AFTER article_id',
                'safety_stock' => 'DECIMAL(14,4) NOT NULL DEFAULT 0 AFTER reorder_qty',
                'sync_to_article' => 'TINYINT(1) NOT NULL DEFAULT 1 AFTER is_active',
            ];
            foreach ($ruleCols as $col => $definition) {
                if (!$this->columnExists('disp_rules', $col)) {
                    $this->pdo->exec("ALTER TABLE disp_rules ADD COLUMN {$col} {$definition}");
                }
            }
            if (!$this->indexExists('disp_rules', 'idx_disp_supplier')) {
                try {
                    $this->pdo->exec('ALTER TABLE disp_rules ADD INDEX idx_disp_supplier (supplier_id)');
                } catch (Throwable $e) {
                    error_log('Update 2.81.4 idx_disp_supplier: ' . $e->getMessage());
                }
            }
        }

        if ($this->tableExists('disp_suggestions')) {
            $sugCols = [
                'supplier_id' => 'INT NULL AFTER article_id',
                'purchase_order_id' => 'INT NULL AFTER supplier_id',
                'priority' => "VARCHAR(20) NOT NULL DEFAULT 'normal' AFTER suggested_qty",
                'unit_price' => 'DECIMAL(14,4) NOT NULL DEFAULT 0 AFTER priority',
                'notes' => 'VARCHAR(500) NULL AFTER status',
            ];
            foreach ($sugCols as $col => $definition) {
                if (!$this->columnExists('disp_suggestions', $col)) {
                    $this->pdo->exec("ALTER TABLE disp_suggestions ADD COLUMN {$col} {$definition}");
                }
            }
            if (!$this->indexExists('disp_suggestions', 'idx_disp_sug_po')) {
                try {
                    $this->pdo->exec('ALTER TABLE disp_suggestions ADD INDEX idx_disp_sug_po (purchase_order_id)');
                } catch (Throwable $e) {
                    error_log('Update 2.81.4 idx_disp_sug_po: ' . $e->getMessage());
                }
            }
        }

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS disp_settings (
            id TINYINT NOT NULL PRIMARY KEY DEFAULT 1,
            consumption_days INT NOT NULL DEFAULT 90,
            default_lead_time_days INT NOT NULL DEFAULT 7,
            auto_sync_article_stock TINYINT(1) NOT NULL DEFAULT 1,
            include_open_orders TINYINT(1) NOT NULL DEFAULT 1,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $cnt = (int) ($this->fetchOne('SELECT COUNT(*) AS c FROM disp_settings')['c'] ?? 0);
        if ($cnt === 0) {
            $this->pdo->exec(
                'INSERT INTO disp_settings (id, consumption_days, default_lead_time_days, auto_sync_article_stock, include_open_orders)
                 VALUES (1, 90, 7, 1, 1)'
            );
        }

        error_log('Update 2.81.4: Disposition Pro (Regeln erweitert, Einstellungen, Vorschläge → Bestellung).');
    }

    /**
     * Update 2.82.0 – Helix (selbstlernende ERP-KI): Memory, Knowledge-Index, Lernmetriken
     */
    private function updateTo2820(): void
    {
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS assistant_memory (
            id INT AUTO_INCREMENT PRIMARY KEY,
            scope ENUM('company','user') NOT NULL DEFAULT 'company',
            user_id INT NULL,
            memory_type VARCHAR(40) NOT NULL,
            key_norm VARCHAR(255) NOT NULL,
            key_label VARCHAR(255) NULL,
            payload_json MEDIUMTEXT NOT NULL,
            hit_count INT NOT NULL DEFAULT 1,
            last_used_at DATETIME NULL,
            created_by INT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_am_type_key (memory_type, key_norm),
            INDEX idx_am_user (user_id, memory_type),
            INDEX idx_am_updated (updated_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS assistant_messages (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NULL,
            role VARCHAR(20) NOT NULL,
            content VARCHAR(2000) NOT NULL,
            intent VARCHAR(64) NULL,
            confirm_token VARCHAR(64) NULL,
            status VARCHAR(32) NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_amsg_user_created (user_id, created_at),
            INDEX idx_amsg_created (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS assistant_knowledge_meta (
            id INT AUTO_INCREMENT PRIMARY KEY,
            meta_key VARCHAR(100) NOT NULL,
            meta_value TEXT NULL,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uq_akm_key (meta_key)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS assistant_knowledge_pairs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            article_id_a INT NOT NULL,
            article_id_b INT NOT NULL,
            co_count INT NOT NULL DEFAULT 1,
            last_doc_type VARCHAR(20) NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uq_akp_pair (article_id_a, article_id_b),
            INDEX idx_akp_count (co_count)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS assistant_knowledge_patterns (
            id INT AUTO_INCREMENT PRIMARY KEY,
            pattern_key VARCHAR(240) NOT NULL,
            label VARCHAR(255) NULL,
            support_count INT NOT NULL DEFAULT 1,
            payload_json MEDIUMTEXT NOT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uq_akpat_key (pattern_key),
            INDEX idx_akpat_support (support_count)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS assistant_learning_stats (
            id INT AUTO_INCREMENT PRIMARY KEY,
            pattern_key VARCHAR(240) NOT NULL,
            kind VARCHAR(40) NOT NULL DEFAULT 'suggestion',
            accepts INT NOT NULL DEFAULT 0,
            rejects INT NOT NULL DEFAULT 0,
            meta_json TEXT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uq_als_key_kind (pattern_key, kind),
            INDEX idx_als_updated (updated_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS assistant_playbooks (
            id INT AUTO_INCREMENT PRIMARY KEY,
            pattern_key VARCHAR(240) NOT NULL,
            title VARCHAR(120) NOT NULL,
            snippet VARCHAR(500) NOT NULL,
            success_count INT NOT NULL DEFAULT 1,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uq_apb_key (pattern_key),
            INDEX idx_apb_success (success_count, is_active)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        // Floating-Chat standardmäßig aktiv; Modulrecht „assistant“ in bestehende Matrix nachziehen
        try {
            $enabledRow = $this->pdo->query(
                "SELECT setting_value FROM company_settings WHERE setting_key = 'assistant_enabled' LIMIT 1"
            )->fetch(PDO::FETCH_ASSOC);
            if (!$enabledRow) {
                $ins = $this->pdo->prepare(
                    "INSERT INTO company_settings (setting_key, setting_value) VALUES ('assistant_enabled', '1')"
                );
                $ins->execute();
            }
        } catch (Throwable $e) {
            error_log('Update 2.82.0: assistant_enabled Seed übersprungen: ' . $e->getMessage());
        }

        if (class_exists('Settings') && method_exists('Settings', 'ensureMissingModulePermissionKeys')) {
            Settings::ensureMissingModulePermissionKeys();
        } else {
            require_once dirname(__DIR__) . '/modules/settings/settings.class.php';
            if (method_exists('Settings', 'ensureMissingModulePermissionKeys')) {
                Settings::ensureMissingModulePermissionKeys();
            }
        }

        error_log('Update 2.82.0: Helix – Memory, Knowledge-Index, Lernmetriken, Playbooks, Chat-Log.');
    }

    /**
     * Update 2.82.1 – Helix FAB: Modulrecht/Default nachziehen (für Installationen mit bereits gelaufenem 2.82.0)
     */
    private function updateTo2821(): void
    {
        try {
            $enabledRow = $this->pdo->query(
                "SELECT setting_value FROM company_settings WHERE setting_key = 'assistant_enabled' LIMIT 1"
            )->fetch(PDO::FETCH_ASSOC);
            if (!$enabledRow) {
                $ins = $this->pdo->prepare(
                    "INSERT INTO company_settings (setting_key, setting_value) VALUES ('assistant_enabled', '1')"
                );
                $ins->execute();
            }
        } catch (Throwable $e) {
            error_log('Update 2.82.1: assistant_enabled Seed übersprungen: ' . $e->getMessage());
        }

        if (class_exists('Settings') && method_exists('Settings', 'ensureMissingModulePermissionKeys')) {
            Settings::ensureMissingModulePermissionKeys();
        } else {
            require_once dirname(__DIR__) . '/modules/settings/settings.class.php';
            if (method_exists('Settings', 'ensureMissingModulePermissionKeys')) {
                Settings::ensureMissingModulePermissionKeys();
            }
        }

        error_log('Update 2.82.1: Helix Floating-Button – assistant_enabled + Modulrechte.');
    }

    /**
     * Update 2.83.0 – Modul-Rollout-Status (Master: In Entwicklung / Testphase / Veröffentlicht)
     */
    private function updateTo2830(): void
    {
        $rolloutPath = dirname(__DIR__) . '/includes/ModuleRollout.php';
        if (is_file($rolloutPath)) {
            require_once $rolloutPath;
        }
        require_once dirname(__DIR__) . '/modules/settings/settings.class.php';

        if (class_exists('ModuleRollout') && method_exists('ModuleRollout', 'ensureDefaults')) {
            ModuleRollout::ensureDefaults();
        } else {
            // Fallback: alle bekannten Modulrechte-Keys als published seedien
            $catalog = Settings::getModulePermissionCatalog();
            $seed = [];
            foreach (array_keys($catalog) as $moduleKey) {
                $seed[(string) $moduleKey] = [
                    'status' => 'published',
                    'testers' => [],
                ];
            }
            $existing = db()->fetchOne(
                "SELECT setting_value FROM company_settings WHERE setting_key = 'module_rollout_status' LIMIT 1"
            );
            if (!$existing) {
                Settings::set('module_rollout_status', json_encode($seed, JSON_UNESCAPED_UNICODE));
            } else {
                $decoded = json_decode((string) ($existing['setting_value'] ?? ''), true);
                if (!is_array($decoded)) {
                    $decoded = [];
                }
                $changed = false;
                foreach ($seed as $key => $row) {
                    if (!isset($decoded[$key]) || !is_array($decoded[$key])) {
                        $decoded[$key] = $row;
                        $changed = true;
                    }
                }
                if ($changed) {
                    Settings::set('module_rollout_status', json_encode($decoded, JSON_UNESCAPED_UNICODE));
                }
            }
        }

        error_log('Update 2.83.0: Modul-Rollout-Status (module_rollout_status) – Default veröffentlicht.');
    }

    /**
     * Update 2.84.0 – Helix ERP-Agent: Chat-Sessions, ERP-Handbuch/Knowledge-Chunks
     */
    private function updateTo2840(): void
    {
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS assistant_sessions (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            title VARCHAR(80) NOT NULL DEFAULT 'Neue Unterhaltung',
            status VARCHAR(20) NOT NULL DEFAULT 'active',
            meta_json MEDIUMTEXT NULL,
            last_message_at DATETIME NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_asess_user_last (user_id, last_message_at),
            INDEX idx_asess_status (status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS assistant_erp_knowledge (
            id INT AUTO_INCREMENT PRIMARY KEY,
            chunk_key VARCHAR(120) NOT NULL,
            kind VARCHAR(40) NOT NULL DEFAULT 'chunk',
            title VARCHAR(255) NOT NULL,
            content MEDIUMTEXT NOT NULL,
            tokens_approx INT NOT NULL DEFAULT 0,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uq_aek_key (chunk_key),
            INDEX idx_aek_kind (kind)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        if ($this->tableExists('assistant_messages')) {
            if (!$this->columnExists('assistant_messages', 'session_id')) {
                $this->pdo->exec('ALTER TABLE assistant_messages ADD COLUMN session_id INT NULL AFTER id');
                $this->pdo->exec('ALTER TABLE assistant_messages ADD INDEX idx_amsg_session (session_id, id)');
            }
            if (!$this->columnExists('assistant_messages', 'meta_json')) {
                $this->pdo->exec('ALTER TABLE assistant_messages ADD COLUMN meta_json MEDIUMTEXT NULL AFTER status');
            }
            // content ggf. verlängern für längere Agent-Antworten
            try {
                $this->pdo->exec('ALTER TABLE assistant_messages MODIFY content VARCHAR(8000) NOT NULL');
            } catch (Throwable $e) {
                error_log('Update 2.84.0: assistant_messages.content enlarge skipped: ' . $e->getMessage());
            }
        }

        error_log('Update 2.84.0: Helix – assistant_sessions, assistant_erp_knowledge, Message-Session-Bindung.');
    }

    /**
     * Update 2.85.0 – Helix Artikel-Recherche (assistant_article_research)
     */
    private function updateTo2850(): void
    {
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS assistant_article_research (
            id INT AUTO_INCREMENT PRIMARY KEY,
            article_id INT NOT NULL,
            summary VARCHAR(500) NOT NULL DEFAULT '',
            use_cases TEXT NULL,
            typical_qty_hints VARCHAR(500) NULL,
            keywords_json MEDIUMTEXT NULL,
            dimensions_hints VARCHAR(255) NULL,
            raw_ai_json MEDIUMTEXT NULL,
            source VARCHAR(20) NOT NULL DEFAULT 'batch',
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_aar_article (article_id),
            INDEX idx_aar_updated (updated_at),
            INDEX idx_aar_source (source)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        error_log('Update 2.85.0: Helix – assistant_article_research für Artikel-Recherche.');
    }

    /**
     * Update 2.86.0 – Helix Vordefinierungen / Presets (assistant_presets)
     */
    private function updateTo2860(): void
    {
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS assistant_presets (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(120) NOT NULL,
            description VARCHAR(500) NOT NULL DEFAULT '',
            category VARCHAR(40) NOT NULL DEFAULT 'allgemein',
            prompt_text MEDIUMTEXT NOT NULL,
            params_json MEDIUMTEXT NULL,
            keywords_json MEDIUMTEXT NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            sort_order INT NOT NULL DEFAULT 100,
            is_system TINYINT(1) NOT NULL DEFAULT 0,
            created_by INT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_apreset_active_sort (is_active, sort_order, name),
            INDEX idx_apreset_category (category)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        // Seed-Beispiele (nur wenn Tabelle leer)
        try {
            $cnt = (int) $this->pdo->query('SELECT COUNT(*) FROM assistant_presets')->fetchColumn();
            if ($cnt === 0) {
                $now = date('Y-m-d H:i:s');
                $seeds = [
                    [
                        'name' => 'Pool-Standardangebot (mit Folie + Filter)',
                        'description' => 'Typisches Poolbau-Angebot: Becken inkl. Folie und Filteranlage aus dem Artikelstamm.',
                        'category' => 'angebot',
                        'prompt_text' => "Erstelle ein Pool-Standardangebot für {{kunde.name}}.\n"
                            . "Titel: {{angebot.titel:Pool-Standardangebot}}\n"
                            . "Maße (falls bekannt): {{input:masse}}\n"
                            . "Positionen aus dem Artikelstamm:\n"
                            . "- {{artikel.suche:Poolfolie}} × {{menge:1}}\n"
                            . "- {{artikel.suche:Salzfilter}} × {{menge:1}}\n"
                            . "Nutze propose_create_offer mit echten Artikel-IDs und warte auf Bestätigung.\n"
                            . "Fehlende Werte (Kunde, Maße) kurz nachfragen.",
                        'params_json' => json_encode([
                            'intent' => 'create_offer',
                            'title' => '{{angebot.titel:Pool-Standardangebot}}',
                            'default_features' => ['folie', 'filter'],
                            'article_hints' => ['Poolfolie', 'Filteranlage', 'Sandfilter', 'Salzfilter'],
                        ], JSON_UNESCAPED_UNICODE),
                        'keywords_json' => json_encode([
                            'Pool-Standardangebot', 'Pool Standardangebot', 'Standardangebot Pool',
                            'Poolangebot Folie Filter', 'Angebot Pool Folie',
                        ], JSON_UNESCAPED_UNICODE),
                        'sort_order' => 10,
                    ],
                    [
                        'name' => 'Offene Posten Übersicht',
                        'description' => 'Auswertung offener Rechnungs-/Zahlungsposten.',
                        'category' => 'auswertung',
                        'prompt_text' => "Zeige eine Übersicht der offenen Posten.\n"
                            . "Nutze die Auswertungs-Tools (z. B. get_analytics) für offene Rechnungen/Forderungen.\n"
                            . "Fasse Beträge, älteste Posten und kritische Kunden kurz zusammen.",
                        'params_json' => json_encode([
                            'intent' => 'analytics',
                            'analytics_type' => 'open_items',
                            'period_default' => 'current_year',
                        ], JSON_UNESCAPED_UNICODE),
                        'keywords_json' => json_encode([
                            'Offene Posten', 'Offene Posten Übersicht', 'offene Rechnungen', 'OPOS',
                        ], JSON_UNESCAPED_UNICODE),
                        'sort_order' => 20,
                    ],
                    [
                        'name' => 'Rechnung aus Auftrag',
                        'description' => 'Rechnung aus einem bestehenden Auftrag vorbereiten.',
                        'category' => 'rechnung',
                        'prompt_text' => "Bereite eine Rechnung aus einem Auftrag vor.\n"
                            . "1) Finde den genannten Auftrag oder frage nach Auftragsnummer/Kunde.\n"
                            . "2) Prüfe Positionen und offene Mengen.\n"
                            . "3) Schlage das Anlegen der Rechnung vor (propose) und warte auf Bestätigung.",
                        'params_json' => json_encode([
                            'intent' => 'create_invoice',
                            'source' => 'order',
                        ], JSON_UNESCAPED_UNICODE),
                        'keywords_json' => json_encode([
                            'Rechnung aus Auftrag', 'Auftrag abrechnen', 'Rechnung erstellen Auftrag',
                        ], JSON_UNESCAPED_UNICODE),
                        'sort_order' => 30,
                    ],
                    [
                        'name' => 'Kundenstammdaten suchen',
                        'description' => 'Kunden im Stamm suchen und Stammdaten anzeigen.',
                        'category' => 'kunde',
                        'prompt_text' => "Suche Kundenstammdaten.\n"
                            . "Nutze search_erp / get_customer. Zeige Name, Adresse, Kontaktdaten und "
                            . "ggf. letzte Belege. Wenn der Name unklar ist, stelle eine kurze Rückfrage.",
                        'params_json' => json_encode([
                            'intent' => 'search',
                            'entity' => 'customer',
                        ], JSON_UNESCAPED_UNICODE),
                        'keywords_json' => json_encode([
                            'Kundenstammdaten suchen', 'Kunde suchen', 'Kundenstammdaten', 'Kundensuche',
                        ], JSON_UNESCAPED_UNICODE),
                        'sort_order' => 40,
                    ],
                ];
                $ins = $this->pdo->prepare(
                    "INSERT INTO assistant_presets
                        (name, description, category, prompt_text, params_json, keywords_json,
                         is_active, sort_order, is_system, created_at, updated_at)
                     VALUES
                        (:name, :description, :category, :prompt_text, :params_json, :keywords_json,
                         1, :sort_order, 1, :created_at, :updated_at)"
                );
                foreach ($seeds as $seed) {
                    $ins->execute([
                        ':name' => $seed['name'],
                        ':description' => $seed['description'],
                        ':category' => $seed['category'],
                        ':prompt_text' => $seed['prompt_text'],
                        ':params_json' => $seed['params_json'],
                        ':keywords_json' => $seed['keywords_json'],
                        ':sort_order' => $seed['sort_order'],
                        ':created_at' => $now,
                        ':updated_at' => $now,
                    ]);
                }
            }
        } catch (Throwable $e) {
            error_log('Update 2.86.0: assistant_presets Seed übersprungen: ' . $e->getMessage());
        }

        error_log('Update 2.86.0: Helix – assistant_presets (Vordefinierungen/Templates/Playbooks).');
    }

    /**
     * Update 2.86.1 – Helix Preset ERP-Platzhalter (Seed-Prompt mit Tokens, kein Schema-Change)
     */
    private function updateTo2861(): void
    {
        if (!$this->tableExists('assistant_presets')) {
            error_log('Update 2.86.1: assistant_presets fehlt – übersprungen.');
            return;
        }

        // System-Seed „Pool-Standardangebot“ auf Platzhalter-Syntax aktualisieren (nur wenn noch ohne {{)
        try {
            $row = $this->pdo->query(
                "SELECT id, prompt_text, params_json FROM assistant_presets
                 WHERE is_system = 1 AND name LIKE 'Pool-Standardangebot%' LIMIT 1"
            )->fetch(PDO::FETCH_ASSOC);
            if (is_array($row) && strpos((string) ($row['prompt_text'] ?? ''), '{{') === false) {
                $prompt = "Erstelle ein Pool-Standardangebot für {{kunde.name}}.\n"
                    . "Titel: {{angebot.titel:Pool-Standardangebot}}\n"
                    . "Maße (falls bekannt): {{input:masse}}\n"
                    . "Positionen aus dem Artikelstamm:\n"
                    . "- {{artikel.suche:Poolfolie}} × {{menge:1}}\n"
                    . "- {{artikel.suche:Salzfilter}} × {{menge:1}}\n"
                    . "Nutze propose_create_offer mit echten Artikel-IDs und warte auf Bestätigung.\n"
                    . "Fehlende Werte (Kunde, Maße) kurz nachfragen.";
                $params = json_encode([
                    'intent' => 'create_offer',
                    'title' => '{{angebot.titel:Pool-Standardangebot}}',
                    'default_features' => ['folie', 'filter'],
                    'article_hints' => ['Poolfolie', 'Filteranlage', 'Sandfilter', 'Salzfilter'],
                ], JSON_UNESCAPED_UNICODE);
                $upd = $this->pdo->prepare(
                    'UPDATE assistant_presets SET prompt_text = ?, params_json = ?, updated_at = ? WHERE id = ?'
                );
                $upd->execute([$prompt, $params, date('Y-m-d H:i:s'), (int) $row['id']]);
            }
        } catch (Throwable $e) {
            error_log('Update 2.86.1: Seed-Update übersprungen: ' . $e->getMessage());
        }

        error_log('Update 2.86.1: Helix Preset ERP-Platzhalter (Runtime + Settings-Picker).');
    }

    /**
     * Update 2.86.2 – Helix System-Preset Komplettmontage Sanierung ÖNORM B5320
     */
    private function updateTo2862(): void
    {
        if (!$this->tableExists('assistant_presets')) {
            error_log('Update 2.86.2: assistant_presets fehlt – übersprungen.');
            return;
        }

        try {
            require_once dirname(__DIR__) . '/modules/assistant/assistant_presets.class.php';
            $res = AssistantPresets::ensureSystemPresets(true);
            error_log('Update 2.86.2: ' . (string) ($res['message'] ?? 'System-Presets geprüft.'));
        } catch (Throwable $e) {
            error_log('Update 2.86.2: System-Presets übersprungen: ' . $e->getMessage());
        }
    }

    /**
     * Update 2.86.3 – Komplettmontage-Interview serverseitig (Prompt nicht mehr als Artikelsuche)
     */
    private function updateTo2863(): void
    {
        if (!$this->tableExists('assistant_presets')) {
            error_log('Update 2.86.3: assistant_presets fehlt – übersprungen.');
            return;
        }
        try {
            require_once dirname(__DIR__) . '/modules/assistant/assistant_presets.class.php';
            $res = AssistantPresets::ensureSystemPresets(true);
            error_log('Update 2.86.3: ' . (string) ($res['message'] ?? 'Komplettmontage-Interview aktualisiert.'));
        } catch (Throwable $e) {
            error_log('Update 2.86.3: Preset-Update übersprungen: ' . $e->getMessage());
        }
    }

    /**
     * Update 2.86.4 – Montage-Playbooks Neubau + Demontage/Entsorgung nach Hauptartikel
     */
    private function updateTo2864(): void
    {
        if (!$this->tableExists('assistant_presets')) {
            error_log('Update 2.86.4: assistant_presets fehlt – übersprungen.');
            return;
        }
        try {
            require_once dirname(__DIR__) . '/modules/assistant/assistant_presets.class.php';
            $res = AssistantPresets::ensureSystemPresets(true);
            error_log('Update 2.86.4: ' . (string) ($res['message'] ?? 'Montage-Playbooks aktualisiert.'));
        } catch (Throwable $e) {
            error_log('Update 2.86.4: Preset-Update übersprungen: ' . $e->getMessage());
        }
    }

    /**
     * Update 2.86.5 – Montage-Playbooks: beigestellte Montage-Folgeartikel
     */
    private function updateTo2865(): void
    {
        if (!$this->tableExists('assistant_presets')) {
            error_log('Update 2.86.5: assistant_presets fehlt – übersprungen.');
            return;
        }
        try {
            require_once dirname(__DIR__) . '/modules/assistant/assistant_presets.class.php';
            $res = AssistantPresets::ensureSystemPresets(true);
            error_log('Update 2.86.5: ' . (string) ($res['message'] ?? 'Beigestellte Montage-Folgeartikel aktualisiert.'));
        } catch (Throwable $e) {
            error_log('Update 2.86.5: Preset-Update übersprungen: ' . $e->getMessage());
        }
    }

    /**
     * Update 2.86.6 – BMD-NTCS-Zielsystem am Buchhaltungsexport
     */
    private function updateTo2866(): void
    {
        if ($this->tableExists('datev_exports') && !$this->columnExists('datev_exports', 'target_system')) {
            $this->pdo->exec("ALTER TABLE datev_exports ADD COLUMN target_system VARCHAR(20) NULL AFTER export_kind");
        }
        if ($this->tableExists('datev_exports') && !$this->columnExists('datev_exports', 'selection_json')) {
            $this->pdo->exec("ALTER TABLE datev_exports ADD COLUMN selection_json TEXT NULL AFTER target_system");
        }
        error_log('Update 2.86.6: DATEV/BMD-Export Zielsystem und Uploadlisten-Auswahl.');
    }

    /**
     * Update 2.88.0 – Aktivitätsprotokoll nur für Master
     */
    private function updateTo2880(): void
    {
        require_once dirname(__DIR__) . '/modules/users/user_activity.class.php';
        $this->pdo->exec(UserActivity::tableSql());
        error_log('Update 2.88.0: user_activity_log (Master-Aktivitätsprotokoll).');
    }

    /**
     * Update 2.89.0 – Systemsteuerung, MFA, DSGVO, Anmeldeschutz
     */
    private function updateTo2890(): void
    {
        if ($this->tableExists('users') && !$this->columnExists('users', 'force_logout_at')) {
            $this->pdo->exec('ALTER TABLE users ADD COLUMN force_logout_at DATETIME NULL DEFAULT NULL');
        }
        if ($this->tableExists('users') && !$this->columnExists('users', 'last_seen')) {
            $this->pdo->exec('ALTER TABLE users ADD COLUMN last_seen DATETIME NULL DEFAULT NULL');
        }
        $userCols = [
            'mfa_secret' => 'VARCHAR(255) NULL DEFAULT NULL',
            'mfa_enabled' => 'TINYINT(1) NOT NULL DEFAULT 0',
            'mfa_required' => 'TINYINT(1) NOT NULL DEFAULT 0',
            'mfa_backup_codes' => 'TEXT NULL',
            'mfa_confirmed_at' => 'DATETIME NULL DEFAULT NULL',
            'gdpr_anonymized_at' => 'DATETIME NULL DEFAULT NULL',
        ];
        foreach ($userCols as $col => $def) {
            if ($this->tableExists('users') && !$this->columnExists('users', $col)) {
                $this->pdo->exec("ALTER TABLE users ADD COLUMN {$col} {$def}");
            }
        }
        if ($this->tableExists('customers') && !$this->columnExists('customers', 'gdpr_anonymized_at')) {
            $this->pdo->exec('ALTER TABLE customers ADD COLUMN gdpr_anonymized_at DATETIME NULL DEFAULT NULL');
        }

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS system_events (
            id INT AUTO_INCREMENT PRIMARY KEY,
            event_type VARCHAR(40) NOT NULL,
            message TEXT NULL,
            starts_at DATETIME NULL,
            ends_at DATETIME NULL,
            execute_at DATETIME NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_by INT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_se_type_active (event_type, is_active),
            INDEX idx_se_created (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS system_diag_errors (
            id INT AUTO_INCREMENT PRIMARY KEY,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            request_id VARCHAR(40) NULL,
            user_id INT NULL,
            username VARCHAR(50) NULL,
            url VARCHAR(500) NULL,
            level VARCHAR(20) NOT NULL DEFAULT 'error',
            message VARCHAR(1000) NOT NULL,
            file VARCHAR(255) NULL,
            line INT NULL,
            stack TEXT NULL,
            http_status INT NULL,
            user_agent VARCHAR(500) NULL,
            os VARCHAR(80) NULL,
            os_version VARCHAR(40) NULL,
            browser VARCHAR(40) NULL,
            browser_version VARCHAR(40) NULL,
            device VARCHAR(20) NULL,
            screen VARCHAR(40) NULL,
            INDEX idx_sde_created (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS system_diag_actions (
            id INT AUTO_INCREMENT PRIMARY KEY,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            request_id VARCHAR(40) NULL,
            user_id INT NULL,
            username VARCHAR(50) NULL,
            module VARCHAR(80) NULL,
            action VARCHAR(80) NULL,
            entity_id VARCHAR(40) NULL,
            url VARCHAR(500) NULL,
            event_type VARCHAR(40) NULL,
            http_method VARCHAR(10) NULL,
            http_status INT NULL,
            duration_ms INT NULL,
            referrer_module VARCHAR(80) NULL,
            is_duplicate TINYINT(1) NOT NULL DEFAULT 0,
            user_agent VARCHAR(500) NULL,
            os VARCHAR(80) NULL,
            os_version VARCHAR(40) NULL,
            browser VARCHAR(40) NULL,
            browser_version VARCHAR(40) NULL,
            device VARCHAR(20) NULL,
            screen VARCHAR(40) NULL,
            INDEX idx_sda_created (created_at),
            INDEX idx_sda_type (event_type)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS login_attempts (
            id INT AUTO_INCREMENT PRIMARY KEY,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            client_key VARCHAR(64) NOT NULL,
            username VARCHAR(100) NULL,
            success TINYINT(1) NOT NULL DEFAULT 0,
            INDEX idx_la_created (created_at),
            INDEX idx_la_client (client_key, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        error_log('Update 2.89.0: Systemsteuerung, MFA, DSGVO-Felder, Anmeldeschutz.');
    }

    /**
     * Update 2.90.0 – Betrieb/SLA, DSGVO-Fristen, Backup-Härtung, Graph, App-Sicherheit
     */
    private function updateTo2900(): void
    {
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS ops_incidents (
            id INT AUTO_INCREMENT PRIMARY KEY,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            title VARCHAR(200) NOT NULL,
            started_at DATETIME NULL,
            resolved_at DATETIME NULL,
            impact TEXT NULL,
            actions TEXT NULL,
            created_by INT NULL,
            INDEX idx_ops_created (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS gdpr_vvt (
            id INT AUTO_INCREMENT PRIMARY KEY,
            activity VARCHAR(200) NOT NULL,
            purpose TEXT NULL,
            data_categories TEXT NULL,
            data_subjects TEXT NULL,
            recipients TEXT NULL,
            legal_basis VARCHAR(255) NULL,
            retention VARCHAR(255) NULL,
            notes TEXT NULL,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS gdpr_rectifications (
            id INT AUTO_INCREMENT PRIMARY KEY,
            customer_id INT NOT NULL,
            requested_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            requested_by INT NULL,
            summary VARCHAR(500) NOT NULL,
            reason VARCHAR(500) NULL,
            fields_note TEXT NULL,
            INDEX idx_gdpr_rect_cust (customer_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $gdprOps = dirname(__DIR__) . '/modules/privacy/gdpr_ops.class.php';
        if (is_file($gdprOps)) {
            require_once $gdprOps;
            if (class_exists('GdprOps')) {
                GdprOps::seedDefaultVvt();
            }
        }

        error_log('Update 2.90.0: Betrieb/SLA, VVT, Berichtigung, Löschfristen.');
    }

    /**
     * Update 2.90.1 – Fern-Updates (Pull) über den License-Server Update-Hub
     */
    private function updateTo2901(): void
    {
        if (!$this->tableExists('company_settings')) {
            return;
        }
        $defaults = [
            ['update_server_url', ''],
            ['update_instance_id', ''],
            ['update_pubkey', ''],
            ['update_auto_apply', '0'],
        ];
        $stmt = $this->pdo->prepare(
            'INSERT IGNORE INTO company_settings (setting_key, setting_value) VALUES (?, ?)'
        );
        foreach ($defaults as $row) {
            $stmt->execute($row);
        }
        error_log('Update 2.90.1: Settings-Keys für Fern-Updates.');
    }

    /**
     * Update 2.94.0 – frei definierbare Checklistenpunkte als Vorlagen.
     * Bestehende Pool-Tabellen und bereits kopierte Projektpunkte bleiben erhalten.
     */
    private function updateTo2940(): void
    {
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS checklist_templates (
            id INT AUTO_INCREMENT PRIMARY KEY,
            title VARCHAR(255) NOT NULL,
            sort_order INT NOT NULL DEFAULT 0,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        if ($this->tableExists('project_checklist_templates') && $this->columnExists('project_checklist_templates', 'is_active')) {
            $this->pdo->exec("UPDATE project_checklist_templates SET is_active = 0 WHERE slug = 'pool_standard'");
        }

        error_log('Update 2.94.0: freie Checklistenpunkte (checklist_templates).');
    }
}
