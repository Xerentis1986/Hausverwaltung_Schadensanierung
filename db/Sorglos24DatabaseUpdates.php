<?php
/**
 * Sorglos24: Stammbaum, Schadenprojekte, Trocknung per Scan, Berichte, Abwesenheit.
 */
trait Sorglos24DatabaseUpdates
{
    private function updateTo2910(): void
    {
        $this->sorglosAddColumn('customers', 'parent_id', 'ALTER TABLE customers ADD COLUMN parent_id INT NULL AFTER customer_number');
        $this->sorglosAddColumn('customers', 'org_level', "ALTER TABLE customers ADD COLUMN org_level VARCHAR(20) NULL AFTER parent_id");
        $this->sorglosAddColumn('customers', 'org_prefix', 'ALTER TABLE customers ADD COLUMN org_prefix VARCHAR(40) NULL AFTER org_level');
        $this->sorglosAddColumn('customers', 'house_number', 'ALTER TABLE customers ADD COLUMN house_number VARCHAR(20) NULL AFTER street');
        $this->sorglosAddColumn('customers', 'top_label', 'ALTER TABLE customers ADD COLUMN top_label VARCHAR(40) NULL AFTER house_number');
        $this->sorglosAddColumn('customers', 'district', 'ALTER TABLE customers ADD COLUMN district VARCHAR(80) NULL AFTER city');
        $this->sorglosAddIndex('customers', 'idx_customers_parent', 'ALTER TABLE customers ADD INDEX idx_customers_parent (parent_id)');
        $this->sorglosAddIndex('customers', 'idx_customers_level', 'ALTER TABLE customers ADD INDEX idx_customers_level (org_level)');

        $this->sorglosAddColumn('customer_contacts', 'contact_kind', "ALTER TABLE customer_contacts ADD COLUMN contact_kind VARCHAR(30) NOT NULL DEFAULT 'ansprechpartner' AFTER position");
        $this->sorglosAddColumn('customer_contacts', 'is_active', 'ALTER TABLE customer_contacts ADD COLUMN is_active TINYINT(1) NOT NULL DEFAULT 1 AFTER is_main_contact');

        if ($this->tableExists('projects') && $this->columnExists('projects', 'project_number')) {
            $this->pdo->exec('ALTER TABLE projects MODIFY project_number VARCHAR(40) NOT NULL');
        }
        $this->sorglosAddColumn('projects', 'damage_type', 'ALTER TABLE projects ADD COLUMN damage_type CHAR(1) NULL AFTER project_number');
        $this->sorglosAddColumn('projects', 'short_description', 'ALTER TABLE projects ADD COLUMN short_description VARCHAR(255) NULL AFTER name');
        foreach ([
            'ms_anfrage' => 'Anfrage',
            'ms_erstkontakt' => 'Erstkontakt',
            'ms_besichtigung' => 'Besichtigung',
            'ms_freigabe' => 'Freigabe',
            'ms_ausfuehrung' => 'in Ausführung',
            'ms_pruefung' => 'Prüfung',
            'ms_maengel' => 'Mängel',
            'ms_fertig' => 'Fertiggestellt',
        ] as $col => $label) {
            $this->sorglosAddColumn('projects', $col, "ALTER TABLE projects ADD COLUMN {$col} TINYINT(1) NOT NULL DEFAULT 0");
        }
        $this->sorglosAddIndex('projects', 'idx_projects_damage', 'ALTER TABLE projects ADD INDEX idx_projects_damage (damage_type)');

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS project_customers (
            id INT AUTO_INCREMENT PRIMARY KEY,
            project_id INT NOT NULL,
            customer_id INT NOT NULL,
            link_role VARCHAR(20) NOT NULL DEFAULT 'haupt',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_project_customer (project_id, customer_id),
            INDEX idx_pc_customer (customer_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS project_members (
            id INT AUTO_INCREMENT PRIMARY KEY,
            project_id INT NOT NULL,
            user_id INT NOT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_project_member (project_id, user_id),
            INDEX idx_pm_user (user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS drying_demands (
            id INT AUTO_INCREMENT PRIMARY KEY,
            project_id INT NOT NULL,
            category VARCHAR(40) NOT NULL,
            quantity INT NOT NULL DEFAULT 1,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_drying_demand_project (project_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS drying_bookings (
            id INT AUTO_INCREMENT PRIMARY KEY,
            project_id INT NOT NULL,
            demand_id INT NULL,
            device_id INT NOT NULL,
            booked_by INT NULL,
            booked_at DATETIME NOT NULL,
            returned_at DATETIME NULL,
            returned_by INT NULL,
            INDEX idx_drying_book_project (project_id),
            INDEX idx_drying_book_device (device_id),
            INDEX idx_drying_book_open (device_id, returned_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS work_reports (
            id INT AUTO_INCREMENT PRIMARY KEY,
            project_id INT NOT NULL,
            user_id INT NOT NULL,
            order_id INT NULL,
            work_date DATE NOT NULL,
            hours DECIMAL(6,2) NOT NULL DEFAULT 0,
            notes TEXT NULL,
            time_entry_id INT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_wr_project (project_id),
            INDEX idx_wr_user (user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS work_report_lines (
            id INT AUTO_INCREMENT PRIMARY KEY,
            report_id INT NOT NULL,
            order_item_id INT NULL,
            description VARCHAR(500) NOT NULL,
            line_status VARCHAR(20) NOT NULL DEFAULT 'offen',
            remark TEXT NULL,
            INDEX idx_wrl_report (report_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS work_report_photos (
            id INT AUTO_INCREMENT PRIMARY KEY,
            report_id INT NOT NULL,
            line_id INT NULL,
            storage_relative VARCHAR(255) NOT NULL,
            caption VARCHAR(255) NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_wrp_report (report_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS project_mails (
            id INT AUTO_INCREMENT PRIMARY KEY,
            project_id INT NOT NULL,
            subject VARCHAR(255) NOT NULL,
            body MEDIUMTEXT NULL,
            from_addr VARCHAR(255) NULL,
            to_addr VARCHAR(255) NULL,
            created_by INT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_pmail_project (project_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS staff_absences (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            kind VARCHAR(20) NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'pending',
            start_date DATE NOT NULL,
            end_date DATE NULL,
            return_date DATE NULL,
            note TEXT NULL,
            decided_by INT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_abs_user (user_id, start_date),
            INDEX idx_abs_status (status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS search_index (
            id INT AUTO_INCREMENT PRIMARY KEY,
            source_type VARCHAR(40) NOT NULL,
            source_id INT NOT NULL,
            project_id INT NULL,
            title VARCHAR(255) NOT NULL,
            body MEDIUMTEXT NULL,
            url VARCHAR(255) NOT NULL,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uq_search_source (source_type, source_id),
            INDEX idx_search_project (project_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        error_log('Update 2.91.0: Sorglos24 Stammbaum, Projekte, Trocknung, Berichte, Suche.');
    }

    private function updateTo2930(): void
    {
        $this->updateTo2910();
        error_log('Update 2.93.0: Sorglos24-Schema auch nach Version 2.92.');
    }

    private function sorglosAddColumn(string $table, string $column, string $sql): void
    {
        if (!$this->tableExists($table) || $this->columnExists($table, $column)) {
            return;
        }
        $this->pdo->exec($sql);
    }

    private function sorglosAddIndex(string $table, string $index, string $sql): void
    {
        if (!$this->tableExists($table)) {
            return;
        }
        $stmt = $this->pdo->prepare(
            'SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ? LIMIT 1'
        );
        $stmt->execute([$table, $index]);
        if ($stmt->fetchColumn()) {
            return;
        }
        $this->pdo->exec($sql);
    }

    /**
     * Arbeitsbericht: Aufbau wie ein Einsatzbericht (Objekt, Leistung, Zeiten, Material, Unterschrift).
     * Bestehende Berichtszeilen bleiben erhalten. Kein DROP.
     */
    private function updateTo2950(): void
    {
        $columns = [
            'report_number' => 'ALTER TABLE work_reports ADD COLUMN report_number VARCHAR(40) NULL',
            'customer_id' => 'ALTER TABLE work_reports ADD COLUMN customer_id INT NULL',
            'weg_label' => 'ALTER TABLE work_reports ADD COLUMN weg_label VARCHAR(255) NULL',
            'top_label' => 'ALTER TABLE work_reports ADD COLUMN top_label VARCHAR(120) NULL',
            'site_street' => 'ALTER TABLE work_reports ADD COLUMN site_street VARCHAR(255) NULL',
            'site_zip' => 'ALTER TABLE work_reports ADD COLUMN site_zip VARCHAR(20) NULL',
            'site_city' => 'ALTER TABLE work_reports ADD COLUMN site_city VARCHAR(120) NULL',
            'type_brand' => 'ALTER TABLE work_reports ADD COLUMN type_brand TINYINT(1) NOT NULL DEFAULT 0',
            'type_water' => 'ALTER TABLE work_reports ADD COLUMN type_water TINYINT(1) NOT NULL DEFAULT 0',
            'type_sanierung' => 'ALTER TABLE work_reports ADD COLUMN type_sanierung TINYINT(1) NOT NULL DEFAULT 0',
            'type_renovierung' => 'ALTER TABLE work_reports ADD COLUMN type_renovierung TINYINT(1) NOT NULL DEFAULT 0',
            'type_other' => 'ALTER TABLE work_reports ADD COLUMN type_other TINYINT(1) NOT NULL DEFAULT 0',
            'type_other_text' => 'ALTER TABLE work_reports ADD COLUMN type_other_text VARCHAR(160) NULL',
            'customer_contact_name' => 'ALTER TABLE work_reports ADD COLUMN customer_contact_name VARCHAR(160) NULL',
            'customer_contact_phone' => 'ALTER TABLE work_reports ADD COLUMN customer_contact_phone VARCHAR(60) NULL',
            'work_description' => 'ALTER TABLE work_reports ADD COLUMN work_description TEXT NULL',
            'defects_found' => 'ALTER TABLE work_reports ADD COLUMN defects_found TEXT NULL',
            'recommendations' => 'ALTER TABLE work_reports ADD COLUMN recommendations TEXT NULL',
            'equipment_used' => 'ALTER TABLE work_reports ADD COLUMN equipment_used TEXT NULL',
            'travel_km' => 'ALTER TABLE work_reports ADD COLUMN travel_km DECIMAL(8,2) NULL',
            'travel_time_hours' => 'ALTER TABLE work_reports ADD COLUMN travel_time_hours DECIMAL(6,2) NULL',
            'travel_note' => 'ALTER TABLE work_reports ADD COLUMN travel_note VARCHAR(255) NULL',
            'followup_date' => 'ALTER TABLE work_reports ADD COLUMN followup_date DATE NULL',
            'technician_id' => 'ALTER TABLE work_reports ADD COLUMN technician_id INT NULL',
            'signature_contractor' => 'ALTER TABLE work_reports ADD COLUMN signature_contractor MEDIUMTEXT NULL',
            'signature_customer' => 'ALTER TABLE work_reports ADD COLUMN signature_customer MEDIUMTEXT NULL',
            'report_status' => "ALTER TABLE work_reports ADD COLUMN report_status VARCHAR(20) NOT NULL DEFAULT 'draft'",
            'internal_notes' => 'ALTER TABLE work_reports ADD COLUMN internal_notes TEXT NULL',
            'break_hours' => 'ALTER TABLE work_reports ADD COLUMN break_hours DECIMAL(6,2) NULL',
            'net_hours' => 'ALTER TABLE work_reports ADD COLUMN net_hours DECIMAL(6,2) NULL',
        ];
        foreach ($columns as $column => $sql) {
            $this->sorglosAddColumn('work_reports', $column, $sql);
        }
        $this->sorglosAddIndex('work_reports', 'idx_wr_number', 'ALTER TABLE work_reports ADD INDEX idx_wr_number (report_number)');

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS work_report_time_entries (
            id INT AUTO_INCREMENT PRIMARY KEY,
            report_id INT NOT NULL,
            worker_name VARCHAR(160) NOT NULL,
            user_id INT NULL,
            time_from TIME NULL,
            time_to TIME NULL,
            hours DECIMAL(6,2) NOT NULL DEFAULT 0,
            note VARCHAR(255) NULL,
            sort_order INT NOT NULL DEFAULT 0,
            INDEX idx_wrte_report (report_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS work_report_breaks (
            id INT AUTO_INCREMENT PRIMARY KEY,
            report_id INT NOT NULL,
            time_from TIME NULL,
            time_to TIME NULL,
            duration_hours DECIMAL(6,2) NOT NULL DEFAULT 0,
            note VARCHAR(255) NULL,
            sort_order INT NOT NULL DEFAULT 0,
            INDEX idx_wrbr_report (report_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS work_report_materials (
            id INT AUTO_INCREMENT PRIMARY KEY,
            report_id INT NOT NULL,
            description VARCHAR(500) NOT NULL,
            quantity VARCHAR(40) NULL,
            article_number VARCHAR(80) NULL,
            sort_order INT NOT NULL DEFAULT 0,
            INDEX idx_wrm_report (report_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        error_log('Update 2.95.0: Arbeitsbericht mit Objekt, Zeiten, Pausen, Material und Unterschrift.');
    }

    /**
     * Fassung 1.2: Privatperson, Stiege/Stockwerk, Projektarten, Statusmenge,
     * Projektadresse in Einzelfeldern, vorläufiges Krankenende, kWh/Tag, Kalender-Snapshot.
     * Bestehende Nummern, Belege und Projekte bleiben. Kein DROP.
     */
    private function updateTo2960(): void
    {
        $this->sorglosAddColumn('customers', 'customer_kind', "ALTER TABLE customers ADD COLUMN customer_kind VARCHAR(20) NULL AFTER org_level");
        $this->sorglosAddColumn('customers', 'staircase', 'ALTER TABLE customers ADD COLUMN staircase VARCHAR(40) NULL AFTER house_number');
        $this->sorglosAddColumn('customers', 'floor_label', 'ALTER TABLE customers ADD COLUMN floor_label VARCHAR(40) NULL AFTER staircase');
        if ($this->columnExists('customers', 'customer_kind') && $this->columnExists('customers', 'org_level')) {
            $this->pdo->exec("UPDATE customers SET customer_kind = 'genossenschaft' WHERE org_level = 'genossenschaft' AND (customer_kind IS NULL OR customer_kind = '')");
        }

        if ($this->tableExists('projects') && $this->columnExists('projects', 'damage_type')) {
            $this->pdo->exec('ALTER TABLE projects MODIFY damage_type VARCHAR(8) NULL');
        }
        foreach ([
            'site_street' => 'ALTER TABLE projects ADD COLUMN site_street VARCHAR(255) NULL',
            'site_house_no' => 'ALTER TABLE projects ADD COLUMN site_house_no VARCHAR(40) NULL',
            'site_staircase' => 'ALTER TABLE projects ADD COLUMN site_staircase VARCHAR(40) NULL',
            'site_floor' => 'ALTER TABLE projects ADD COLUMN site_floor VARCHAR(40) NULL',
            'site_unit' => 'ALTER TABLE projects ADD COLUMN site_unit VARCHAR(40) NULL',
            'site_zip' => 'ALTER TABLE projects ADD COLUMN site_zip VARCHAR(20) NULL',
            'site_city' => 'ALTER TABLE projects ADD COLUMN site_city VARCHAR(120) NULL',
        ] as $column => $sql) {
            $this->sorglosAddColumn('projects', $column, $sql);
        }

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS project_types (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(80) NOT NULL,
            code VARCHAR(4) NOT NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            sort_order INT NOT NULL DEFAULT 0,
            UNIQUE KEY uq_project_type_code (code)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $typeSeeds = [
            ['Brandschaden', 'B', 10],
            ['Wasserschaden', 'W', 20],
            ['Sanierung', 'S', 30],
            ['Renovierung', 'R', 40],
        ];
        $typeExists = $this->pdo->prepare('SELECT id FROM project_types WHERE code = ? LIMIT 1');
        $typeInsert = $this->pdo->prepare('INSERT INTO project_types (name, code, is_active, sort_order) VALUES (?, ?, 1, ?)');
        foreach ($typeSeeds as $seed) {
            $typeExists->execute([$seed[1]]);
            if (!$typeExists->fetchColumn()) {
                $typeInsert->execute($seed);
            }
        }

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS project_statuses (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(80) NOT NULL,
            system_key VARCHAR(40) NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            sort_order INT NOT NULL DEFAULT 0,
            UNIQUE KEY uq_project_status_key (system_key)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS project_status_flags (
            project_id INT NOT NULL,
            status_id INT NOT NULL,
            PRIMARY KEY (project_id, status_id),
            INDEX idx_psf_status (status_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $statusSeeds = [
            ['anfrage', 'Anfrage', 'ms_anfrage', 10],
            ['erstkontakt', 'Erstkontakt', 'ms_erstkontakt', 20],
            ['besichtigung', 'Besichtigung', 'ms_besichtigung', 30],
            ['kv', 'KV nach Besichtigung', null, 40],
            ['freigabe', 'Freigabe', 'ms_freigabe', 50],
            ['ausfuehrung', 'in Ausführung', 'ms_ausfuehrung', 60],
            ['rechnung', 'Rechnung', null, 70],
            ['fertig', 'Fertiggestellt', 'ms_fertig', 80],
            ['archiv', 'Archiv', null, 90],
        ];
        $statusExists = $this->pdo->prepare('SELECT id FROM project_statuses WHERE system_key = ? LIMIT 1');
        $statusInsert = $this->pdo->prepare('INSERT INTO project_statuses (name, system_key, is_active, sort_order) VALUES (?, ?, 1, ?)');
        foreach ($statusSeeds as $seed) {
            $statusExists->execute([$seed[0]]);
            $statusId = (int) $statusExists->fetchColumn();
            if ($statusId <= 0) {
                $statusInsert->execute([$seed[1], $seed[0], $seed[3]]);
                $statusId = (int) $this->pdo->lastInsertId();
            }
            $column = $seed[2];
            if ($statusId > 0 && $column && $this->columnExists('projects', $column)) {
                $this->pdo->exec(
                    "INSERT IGNORE INTO project_status_flags (project_id, status_id)
                     SELECT id, {$statusId} FROM projects WHERE {$column} = 1"
                );
            }
        }

        $this->sorglosAddColumn('staff_absences', 'provisional_end', 'ALTER TABLE staff_absences ADD COLUMN provisional_end DATE NULL AFTER return_date');
        $this->sorglosAddColumn('drying_devices', 'kwh_per_day', 'ALTER TABLE drying_devices ADD COLUMN kwh_per_day DECIMAL(8,3) NULL AFTER consumption_kwh_per_hour');

        if ($this->tableExists('project_deployments')) {
            foreach ([
                'subject' => 'ALTER TABLE project_deployments ADD COLUMN subject VARCHAR(255) NULL',
                'snap_project_number' => 'ALTER TABLE project_deployments ADD COLUMN snap_project_number VARCHAR(40) NULL',
                'snap_street' => 'ALTER TABLE project_deployments ADD COLUMN snap_street VARCHAR(255) NULL',
                'snap_house_no' => 'ALTER TABLE project_deployments ADD COLUMN snap_house_no VARCHAR(40) NULL',
                'snap_staircase' => 'ALTER TABLE project_deployments ADD COLUMN snap_staircase VARCHAR(40) NULL',
                'snap_floor' => 'ALTER TABLE project_deployments ADD COLUMN snap_floor VARCHAR(40) NULL',
                'snap_unit' => 'ALTER TABLE project_deployments ADD COLUMN snap_unit VARCHAR(40) NULL',
                'snap_zip' => 'ALTER TABLE project_deployments ADD COLUMN snap_zip VARCHAR(20) NULL',
                'snap_city' => 'ALTER TABLE project_deployments ADD COLUMN snap_city VARCHAR(120) NULL',
                'snap_contact' => 'ALTER TABLE project_deployments ADD COLUMN snap_contact VARCHAR(160) NULL',
                'snap_phone' => 'ALTER TABLE project_deployments ADD COLUMN snap_phone VARCHAR(60) NULL',
            ] as $column => $sql) {
                $this->sorglosAddColumn('project_deployments', $column, $sql);
            }
            $this->pdo->exec("CREATE TABLE IF NOT EXISTS deployment_staff (
                deployment_id INT NOT NULL,
                user_id INT NOT NULL,
                PRIMARY KEY (deployment_id, user_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $this->pdo->exec("CREATE TABLE IF NOT EXISTS deployment_offer_items (
                id INT AUTO_INCREMENT PRIMARY KEY,
                deployment_id INT NOT NULL,
                offer_item_id INT NOT NULL,
                position_label VARCHAR(40) NULL,
                description VARCHAR(500) NOT NULL,
                quantity DECIMAL(10,2) NULL,
                UNIQUE KEY uq_deploy_offer_item (deployment_id, offer_item_id),
                INDEX idx_doi_deployment (deployment_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        }

        if ($this->tableExists('users')) {
            try {
                $col = $this->pdo->query("SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'role'")->fetchColumn();
                $col = (string) $col;
                if ($col !== '' && stripos($col, 'enum(') !== false && stripos($col, 'buero') === false) {
                    $this->pdo->exec("ALTER TABLE users MODIFY role ENUM('admin','manager','monteur','user','website_editor','buero') NOT NULL DEFAULT 'user'");
                }
            } catch (Throwable $e) {
                error_log('Update 2.96.0 users.role: ' . $e->getMessage());
            }
        }

        error_log('Update 2.96.0: Sorglos24 Fassung 1.2, Stamm, Projektarten, Status, Kalender, kWh.');
    }
}
