<?php
/**
 * Website-CMS DB-Update 2.26.0 (Seiten, Menüs – WordPress-ähnlich)
 */
trait WebsiteCmsDatabaseUpdates
{
    private function updateTo2260(): void
    {
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS website_menus (
            id INT AUTO_INCREMENT PRIMARY KEY,
            slug VARCHAR(40) NOT NULL,
            title VARCHAR(120) NOT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uq_website_menu_slug (slug)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS website_pages (
            id INT AUTO_INCREMENT PRIMARY KEY,
            title VARCHAR(255) NOT NULL,
            slug VARCHAR(120) NOT NULL,
            excerpt TEXT NULL,
            content_html MEDIUMTEXT NULL,
            page_type ENUM('standard','legal','contact','home') NOT NULL DEFAULT 'standard',
            status ENUM('draft','published') NOT NULL DEFAULT 'draft',
            meta_title VARCHAR(255) NULL,
            meta_description VARCHAR(500) NULL,
            show_contact_form TINYINT(1) NOT NULL DEFAULT 0,
            sort_order INT NOT NULL DEFAULT 0,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uq_website_page_slug (slug),
            INDEX idx_website_page_status (status, sort_order)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS website_menu_items (
            id INT AUTO_INCREMENT PRIMARY KEY,
            menu_id INT NOT NULL,
            parent_id INT NULL,
            label VARCHAR(200) NOT NULL,
            link_type ENUM('page','url','anchor','configurator','home','contact') NOT NULL DEFAULT 'url',
            page_id INT NULL,
            url VARCHAR(500) NULL,
            anchor VARCHAR(80) NULL,
            configurator_slug VARCHAR(80) NULL,
            sort_order INT NOT NULL DEFAULT 0,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            open_new_tab TINYINT(1) NOT NULL DEFAULT 0,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_website_menu_item_menu (menu_id, sort_order),
            CONSTRAINT fk_website_menu_item_menu FOREIGN KEY (menu_id) REFERENCES website_menus(id) ON DELETE CASCADE,
            CONSTRAINT fk_website_menu_item_page FOREIGN KEY (page_id) REFERENCES website_pages(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $defaults = [
            ['website_site_name', 'MasterDesk'],
            ['website_tagline', 'CRM & ERP von CodeKreativ – Demo am Beispiel Poolbau und Outdoor.'],
            ['website_contact_street', 'Schubertgasse 6c, 3435 Erpersdorf'],
            ['website_contact_phone', '+43 660 490 19 08'],
            ['website_contact_email', 'office@codekreativ.at'],
            ['website_contact_hours', 'Geöffnet: Mo–Fr, 09:00 – 18:00'],
            ['website_footer_legal', '© 2026 MasterDesk Pro / CodeKreativ. Demo – Preise unverbindlich.'],
            ['website_logo_url', 'images/masterdesk-logo.svg'],
            ['website_beratung_label', 'Beratungstermin'],
        ];
        foreach ($defaults as [$k, $v]) {
            if (!$this->tableExists('company_settings')) {
                continue;
            }
            $exists = $this->fetchOne('SELECT id FROM company_settings WHERE setting_key = ?', [$k]);
            if (!$exists) {
                $this->insert('company_settings', ['setting_key' => $k, 'setting_value' => $v]);
            }
        }

        if (!$this->tableExists('website_menus')) {
            return;
        }

        $menuCnt = $this->fetchOne('SELECT COUNT(*) AS c FROM website_menus');
        if ($menuCnt && (int) $menuCnt['c'] > 0) {
            return;
        }

        $this->insert('website_menus', ['slug' => 'header', 'title' => 'Hauptnavigation']);
        $this->insert('website_menus', ['slug' => 'footer_konfig', 'title' => 'Footer – Konfiguratoren']);
        $this->insert('website_menus', ['slug' => 'footer_recht', 'title' => 'Footer – Rechtliches']);

        $headerId = (int) $this->fetchOne("SELECT id FROM website_menus WHERE slug = 'header'")['id'];
        $footerKonfId = (int) $this->fetchOne("SELECT id FROM website_menus WHERE slug = 'footer_konfig'")['id'];
        $footerRechtId = (int) $this->fetchOne("SELECT id FROM website_menus WHERE slug = 'footer_recht'")['id'];

        $pages = [
            ['Impressum', 'impressum', 'legal', '<p>Bitte Impressum im Backend unter <strong>Website → Seiten</strong> pflegen.</p>'],
            ['Datenschutz', 'datenschutz', 'legal', '<p>Bitte Datenschutzerklärung im Backend pflegen.</p>'],
            ['AGB', 'agb', 'legal', '<p>Bitte AGB im Backend pflegen.</p>'],
            ['Widerrufsbelehrung', 'widerruf', 'legal', '<p>Bitte Widerrufsbelehrung im Backend pflegen.</p>'],
            ['Kontakt', 'kontakt', 'contact', '<p>Beginnen Sie Ihre Reise zu einem außergewöhnlichen Lebensraum.</p>', 1],
        ];
        $pageIds = [];
        foreach ($pages as $i => $p) {
            $showForm = (int) ($p[4] ?? 0);
            $this->insert('website_pages', [
                'title' => $p[0],
                'slug' => $p[1],
                'page_type' => $p[2],
                'status' => 'published',
                'content_html' => $p[3],
                'show_contact_form' => $showForm,
                'sort_order' => ($i + 1) * 10,
            ]);
            $pageIds[$p[1]] = (int) $this->pdo->lastInsertId();
        }

        $this->importLegalPageContentFromFiles($pageIds);

        $headerItems = [
            ['Konfigurator', 'home', null, 10],
            ['Poolbau', 'anchor', 'konfiguratoren', 20],
            ['Abdeckungen', 'anchor', 'konfiguratoren', 30],
            ['Zubehör', 'anchor', 'konfiguratoren', 40],
            ['Referenzen', 'anchor', 'konfiguratoren', 50],
            ['Kontakt', 'contact', null, 60],
        ];
        foreach ($headerItems as $it) {
            $this->insert('website_menu_items', [
                'menu_id' => $headerId,
                'label' => $it[0],
                'link_type' => $it[1],
                'anchor' => $it[2],
                'sort_order' => $it[3],
                'is_active' => 1,
            ]);
        }

        $footerKonf = [
            ['Alle Konfiguratoren', 'home', null, 10],
            ['Pool Komplettsets', 'anchor', 'konfiguratoren', 20],
            ['Styroporbecken', 'configurator', 'styropor-technik', 30],
            ['Abdeckungen', 'configurator', 'stangenabdeckung', 40],
        ];
        foreach ($footerKonf as $it) {
            $row = [
                'menu_id' => $footerKonfId,
                'label' => $it[0],
                'link_type' => $it[1],
                'sort_order' => $it[3],
                'is_active' => 1,
            ];
            if ($it[1] === 'anchor') {
                $row['anchor'] = $it[2];
            } elseif ($it[1] === 'configurator') {
                $row['configurator_slug'] = $it[2];
            }
            $this->insert('website_menu_items', $row);
        }

        $legalLinks = [
            ['Impressum', 'impressum', 10],
            ['Datenschutz', 'datenschutz', 20],
            ['AGB', 'agb', 30],
            ['Widerrufsbelehrung', 'widerruf', 40],
        ];
        foreach ($legalLinks as $it) {
            $pid = $pageIds[$it[1]] ?? null;
            $this->insert('website_menu_items', [
                'menu_id' => $footerRechtId,
                'label' => $it[0],
                'link_type' => 'page',
                'page_id' => $pid,
                'sort_order' => $it[2],
                'is_active' => 1,
            ]);
        }

        error_log('Update 2.26.0: website_pages, website_menus, website_menu_items + Seed.');
    }

    private function updateTo2270(): void
    {
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS website_media (
            id INT AUTO_INCREMENT PRIMARY KEY,
            filename VARCHAR(255) NOT NULL,
            original_name VARCHAR(255) NOT NULL,
            file_path VARCHAR(500) NOT NULL,
            mime_type VARCHAR(100) NOT NULL,
            file_size INT NOT NULL DEFAULT 0,
            alt_text VARCHAR(255) NULL,
            title VARCHAR(255) NULL,
            user_id INT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_website_media_created (created_at DESC)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $uploadDir = dirname(__DIR__) . '/uploads/website';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }

        error_log('Update 2.27.0: website_media + uploads/website Verzeichnis.');
    }

    private function updateTo2280(): void
    {
        if ($this->tableExists('website_pages')) {
            $this->pdo->exec("ALTER TABLE website_pages
                MODIFY page_type ENUM('standard','legal','contact','home','news','reference') NOT NULL DEFAULT 'standard'");

            $cols = [
                'locale' => "VARCHAR(5) NOT NULL DEFAULT 'de' AFTER slug",
                'featured_image' => 'VARCHAR(500) NULL AFTER content_html',
                'blocks_json' => 'MEDIUMTEXT NULL AFTER featured_image',
                'og_image' => 'VARCHAR(500) NULL AFTER meta_description',
                'canonical_url' => 'VARCHAR(500) NULL AFTER og_image',
                'published_at' => 'DATETIME NULL AFTER status',
                'preview_token' => 'VARCHAR(64) NULL AFTER published_at',
                'author_id' => 'INT NULL AFTER preview_token',
            ];
            foreach ($cols as $col => $def) {
                if (!$this->columnExists('website_pages', $col)) {
                    $this->pdo->exec("ALTER TABLE website_pages ADD COLUMN {$col} {$def}");
                }
            }

            $idx = $this->fetchOne("SHOW INDEX FROM website_pages WHERE Key_name = 'uq_website_page_slug'");
            if ($idx) {
                $this->pdo->exec('ALTER TABLE website_pages DROP INDEX uq_website_page_slug');
            }
            $idxLoc = $this->fetchOne("SHOW INDEX FROM website_pages WHERE Key_name = 'uq_website_page_slug_locale'");
            if (!$idxLoc) {
                $this->pdo->exec('ALTER TABLE website_pages ADD UNIQUE KEY uq_website_page_slug_locale (slug, locale)');
            }
            if (!$this->columnExists('website_pages', 'published_at')) {
                // already handled above
            }
            $idxPub = $this->fetchOne("SHOW INDEX FROM website_pages WHERE Key_name = 'idx_website_page_published_at'");
            if (!$idxPub) {
                $this->pdo->exec('ALTER TABLE website_pages ADD INDEX idx_website_page_published_at (status, published_at)');
            }
        }

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS website_page_revisions (
            id INT AUTO_INCREMENT PRIMARY KEY,
            page_id INT NOT NULL,
            title VARCHAR(255) NOT NULL,
            excerpt TEXT NULL,
            content_html MEDIUMTEXT NULL,
            blocks_json MEDIUMTEXT NULL,
            meta_title VARCHAR(255) NULL,
            meta_description VARCHAR(500) NULL,
            created_by INT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_website_revision_page (page_id, created_at DESC),
            CONSTRAINT fk_website_revision_page FOREIGN KEY (page_id) REFERENCES website_pages(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS website_redirects (
            id INT AUTO_INCREMENT PRIMARY KEY,
            from_path VARCHAR(200) NOT NULL,
            to_url VARCHAR(500) NOT NULL,
            status_code SMALLINT NOT NULL DEFAULT 301,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_website_redirect_from (from_path)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS website_snippets (
            id INT AUTO_INCREMENT PRIMARY KEY,
            slug VARCHAR(80) NOT NULL,
            title VARCHAR(200) NOT NULL,
            content_html MEDIUMTEXT NULL,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uq_website_snippet_slug (slug)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS website_forms (
            id INT AUTO_INCREMENT PRIMARY KEY,
            slug VARCHAR(80) NOT NULL,
            title VARCHAR(200) NOT NULL,
            fields_json MEDIUMTEXT NOT NULL,
            success_message VARCHAR(500) NULL,
            notify_email VARCHAR(255) NULL,
            create_customer TINYINT(1) NOT NULL DEFAULT 1,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uq_website_form_slug (slug)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS website_form_submissions (
            id INT AUTO_INCREMENT PRIMARY KEY,
            form_id INT NOT NULL,
            data_json MEDIUMTEXT NOT NULL,
            customer_id INT NULL,
            ip_address VARCHAR(45) NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_website_form_sub (form_id, created_at DESC),
            CONSTRAINT fk_website_form_sub_form FOREIGN KEY (form_id) REFERENCES website_forms(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $defaults = [
            ['website_homepage_mode', 'landing'],
            ['website_homepage_page_slug', ''],
            ['website_homepage_sections', json_encode([
                'konfiguratoren_title' => 'Planen Sie Ihren Wunsch-Pool – mit MasterDesk',
                'konfiguratoren_lead' => 'Wählen Sie einen Konfigurator. Maße, Ausführung und Technik kommen direkt aus unserem System.',
                'hero_cta_primary' => 'Jetzt starten',
                'hero_cta_secondary' => 'Mehr erfahren',
                'contact_block' => [
                    'enabled' => true,
                    'title' => 'Kontakt',
                    'lead' => 'Beginnen Sie Ihre Reise zu einem außergewöhnlichen Lebensraum.',
                    'aside_title' => 'Besuchen Sie unser Atelier',
                    'aside_intro' => 'Wir freuen uns darauf, Ihr nächstes Vorhaben in einem persönlichen Gespräch zu konkretisieren.',
                    'image' => '',
                ],
            ], JSON_UNESCAPED_UNICODE)],
            ['website_theme', json_encode([
                'primary_color' => '#1994aa',
                'accent_color' => '#007bff',
                'font_family' => 'Manrope, system-ui, sans-serif',
            ], JSON_UNESCAPED_UNICODE)],
            ['website_cookie_enabled', '1'],
            ['website_cookie_text', 'Wir verwenden Cookies, um die Website nutzerfreundlich zu gestalten. Mit Klick auf „Akzeptieren“ stimmen Sie der Verwendung zu.'],
            ['website_default_locale', 'de'],
            ['website_locales', json_encode(['de' => 'Deutsch', 'en' => 'English'], JSON_UNESCAPED_UNICODE)],
            ['website_locale_switcher_enabled', '1'],
            ['website_seo_robots', 'index, follow'],
            ['website_references_from_projects', '0'],
            ['website_preview_secret', bin2hex(random_bytes(16))],
        ];

        if ($this->tableExists('company_settings')) {
            foreach ($defaults as [$k, $v]) {
                $exists = $this->fetchOne('SELECT id FROM company_settings WHERE setting_key = ?', [$k]);
                if (!$exists) {
                    $this->insert('company_settings', ['setting_key' => $k, 'setting_value' => $v]);
                }
            }
        }

        if ($this->tableExists('website_forms')) {
            $fc = $this->fetchOne('SELECT COUNT(*) AS c FROM website_forms');
            if ($fc && (int) $fc['c'] === 0) {
                $fields = json_encode([
                    ['name' => 'name', 'label' => 'Name', 'type' => 'text', 'required' => true],
                    ['name' => 'email', 'label' => 'E-Mail', 'type' => 'email', 'required' => true],
                    ['name' => 'subject', 'label' => 'Betreff', 'type' => 'text', 'required' => false],
                    ['name' => 'message', 'label' => 'Nachricht', 'type' => 'textarea', 'required' => true],
                ], JSON_UNESCAPED_UNICODE);
                $this->insert('website_forms', [
                    'slug' => 'kontakt',
                    'title' => 'Kontaktformular',
                    'fields_json' => $fields,
                    'success_message' => 'Vielen Dank! Wir melden uns in Kürze bei Ihnen.',
                    'create_customer' => 1,
                    'is_active' => 1,
                ]);
            }
        }

        if ($this->tableExists('website_snippets')) {
            $sc = $this->fetchOne('SELECT COUNT(*) AS c FROM website_snippets');
            if ($sc && (int) $sc['c'] === 0) {
                $this->insert('website_snippets', [
                    'slug' => 'cookie-hinweis',
                    'title' => 'Cookie-Hinweis',
                    'content_html' => '<p>Diese Website verwendet technisch notwendige Cookies.</p>',
                ]);
            }
        }

        error_log('Update 2.28.0: CMS-Erweiterungen (Revisionen, Redirects, Snippets, Formulare, i18n, Theme).');
    }

    private function updateTo2290(): void
    {
        if ($this->tableExists('website_pages')) {
            if (!$this->columnExists('website_pages', 'translation_group_id')) {
                $this->pdo->exec('ALTER TABLE website_pages ADD COLUMN translation_group_id INT NULL AFTER locale');
                $this->pdo->exec('ALTER TABLE website_pages ADD INDEX idx_website_page_translation_group (translation_group_id)');
            }
            if (!$this->columnExists('website_pages', 'reference_project_id')) {
                $this->pdo->exec('ALTER TABLE website_pages ADD COLUMN reference_project_id INT NULL AFTER featured_image');
            }
        }

        if ($this->tableExists('website_menu_items') && !$this->columnExists('website_menu_items', 'locale')) {
            $this->pdo->exec("ALTER TABLE website_menu_items ADD COLUMN locale VARCHAR(5) NOT NULL DEFAULT '' AFTER label");
        }

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS website_analytics (
            id BIGINT AUTO_INCREMENT PRIMARY KEY,
            event_type VARCHAR(40) NOT NULL,
            page_slug VARCHAR(120) NULL,
            form_slug VARCHAR(80) NULL,
            locale VARCHAR(5) NULL,
            ip_hash VARCHAR(64) NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_website_analytics_event (event_type, created_at),
            INDEX idx_website_analytics_page (page_slug, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        if ($this->tableExists('pool_shop_categories') && !$this->columnExists('pool_shop_categories', 'translations_json')) {
            $this->pdo->exec('ALTER TABLE pool_shop_categories ADD COLUMN translations_json MEDIUMTEXT NULL AFTER description');
        }
        if ($this->tableExists('pool_shop_items') && !$this->columnExists('pool_shop_items', 'translations_json')) {
            $this->pdo->exec('ALTER TABLE pool_shop_items ADD COLUMN translations_json MEDIUMTEXT NULL AFTER description');
        }

        if ($this->tableExists('company_settings')) {
            $defaults = [
                ['website_staging_key', bin2hex(random_bytes(12))],
                ['website_cookie_analytics_enabled', '0'],
                ['website_cookie_analytics_text', 'Statistik-Cookies helfen uns, die Website zu verbessern.'],
                ['website_pool_ui_strings', json_encode([
                    'de' => [
                        'btn_configure' => 'Jetzt konfigurieren',
                        'btn_submit' => 'Angebot anfordern',
                        'news_title' => 'News & Aktuelles',
                        'news_all' => 'Alle News',
                        'references_title' => 'Referenzen',
                        'hero_title' => '',
                        'hero_subtitle' => '',
                        'hero_kicker' => '',
                    ],
                    'en' => [
                        'btn_configure' => 'Configure now',
                        'btn_submit' => 'Request quote',
                        'news_title' => 'News & updates',
                        'news_all' => 'All news',
                        'references_title' => 'References',
                        'hero_title' => '',
                        'hero_subtitle' => '',
                        'hero_kicker' => '',
                    ],
                ], JSON_UNESCAPED_UNICODE)],
            ];
            foreach ($defaults as [$k, $v]) {
                $exists = $this->fetchOne('SELECT id FROM company_settings WHERE setting_key = ?', [$k]);
                if (!$exists) {
                    $this->insert('company_settings', ['setting_key' => $k, 'setting_value' => $v]);
                }
            }
        }

        if ($this->tableExists('website_pages')) {
            $this->pdo->exec('UPDATE website_pages SET translation_group_id = id WHERE translation_group_id IS NULL');
        }

        error_log('Update 2.29.0: Übersetzungsgruppen, Analytics, Pool-i18n, Staging, Menü-Locale.');
    }

    private function updateTo2300(): void
    {
        if ($this->tableExists('projects') && !$this->columnExists('projects', 'featured_image')) {
            $this->pdo->exec('ALTER TABLE projects ADD COLUMN featured_image VARCHAR(500) NULL AFTER project_address');
        }

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS crm_tasks (
            id INT AUTO_INCREMENT PRIMARY KEY,
            title VARCHAR(255) NOT NULL,
            description TEXT NULL,
            source ENUM('website_form','website_quote','manual') NOT NULL DEFAULT 'manual',
            source_ref VARCHAR(120) NULL,
            customer_id INT NULL,
            offer_id INT NULL,
            form_submission_id INT NULL,
            assigned_to INT NULL,
            status ENUM('open','in_progress','done','cancelled') NOT NULL DEFAULT 'open',
            priority ENUM('low','medium','high') NOT NULL DEFAULT 'medium',
            due_date DATE NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_crm_tasks_status (status, created_at),
            INDEX idx_crm_tasks_customer (customer_id),
            INDEX idx_crm_tasks_assigned (assigned_to)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        if ($this->tableExists('website_forms')) {
            if (!$this->columnExists('website_forms', 'create_task')) {
                $this->pdo->exec('ALTER TABLE website_forms ADD COLUMN create_task TINYINT(1) NOT NULL DEFAULT 1 AFTER create_customer');
            }
            if (!$this->columnExists('website_forms', 'send_customer_confirm')) {
                $this->pdo->exec('ALTER TABLE website_forms ADD COLUMN send_customer_confirm TINYINT(1) NOT NULL DEFAULT 0 AFTER create_task');
            }
            if (!$this->columnExists('website_forms', 'task_assign_user_id')) {
                $this->pdo->exec('ALTER TABLE website_forms ADD COLUMN task_assign_user_id INT NULL AFTER send_customer_confirm');
            }
            if (!$this->columnExists('website_forms', 'confirm_email_subject')) {
                $this->pdo->exec('ALTER TABLE website_forms ADD COLUMN confirm_email_subject VARCHAR(255) NULL AFTER task_assign_user_id');
            }
            if (!$this->columnExists('website_forms', 'confirm_email_body')) {
                $this->pdo->exec('ALTER TABLE website_forms ADD COLUMN confirm_email_body TEXT NULL AFTER confirm_email_subject');
            }
        }

        if ($this->tableExists('website_form_submissions')) {
            if (!$this->columnExists('website_form_submissions', 'task_id')) {
                $this->pdo->exec('ALTER TABLE website_form_submissions ADD COLUMN task_id INT NULL AFTER customer_id');
            }
            if (!$this->columnExists('website_form_submissions', 'offer_id')) {
                $this->pdo->exec('ALTER TABLE website_form_submissions ADD COLUMN offer_id INT NULL AFTER task_id');
            }
        }

        if ($this->tableExists('website_media') && !$this->columnExists('website_media', 'webp_path')) {
            $this->pdo->exec('ALTER TABLE website_media ADD COLUMN webp_path VARCHAR(500) NULL AFTER file_path');
        }

        if ($this->tableExists('company_settings')) {
            $defaults = [
                ['website_api_cache_seconds', '120'],
                ['website_public_base_url', ''],
                ['website_homepage_variants_json', '{}'],
                ['website_form_notify_use_smtp', '1'],
            ];
            foreach ($defaults as [$k, $v]) {
                $exists = $this->fetchOne('SELECT id FROM company_settings WHERE setting_key = ?', [$k]);
                if (!$exists) {
                    $this->insert('company_settings', ['setting_key' => $k, 'setting_value' => $v]);
                }
            }
        }

        error_log('Update 2.30.0: CRM-Tasks, Projektbilder, Lead-Pipeline, API-Cache, Formular-SMTP.');
    }

    private function updateTo2310(): void
    {
        if ($this->tableExists('company_settings')) {
            $key = 'shop_mail_transport';
            $value = 'mail';
            $row = $this->fetchOne('SELECT id FROM company_settings WHERE setting_key = ?', [$key]);
            if ($row) {
                $this->pdo->prepare('UPDATE company_settings SET setting_value = ? WHERE setting_key = ?')
                    ->execute([$value, $key]);
            } else {
                $this->insert('company_settings', ['setting_key' => $key, 'setting_value' => $value]);
            }
        }

        error_log('Update 2.31.0: E-Mail-Versand standardmäßig PHP mail() (PHPMailer).');
    }

    private function updateTo2320(): void
    {
        if ($this->tableExists('crm_tasks') && !$this->columnExists('crm_tasks', 'updated_by')) {
            $this->pdo->exec('ALTER TABLE crm_tasks ADD COLUMN updated_by INT NULL AFTER due_date');
        }

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS crm_task_steps (
            id INT AUTO_INCREMENT PRIMARY KEY,
            task_id INT NOT NULL,
            title VARCHAR(255) NOT NULL,
            due_at DATETIME NULL,
            assigned_to INT NULL,
            status ENUM('open','done','cancelled') NOT NULL DEFAULT 'open',
            created_by INT NULL,
            completed_at DATETIME NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_crm_task_steps_task (task_id, status, due_at),
            CONSTRAINT fk_crm_task_steps_task FOREIGN KEY (task_id) REFERENCES crm_tasks(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS crm_task_notes (
            id INT AUTO_INCREMENT PRIMARY KEY,
            task_id INT NOT NULL,
            user_id INT NULL,
            note TEXT NOT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_crm_task_notes_task (task_id, created_at DESC),
            CONSTRAINT fk_crm_task_notes_task FOREIGN KEY (task_id) REFERENCES crm_tasks(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS crm_task_activity (
            id INT AUTO_INCREMENT PRIMARY KEY,
            task_id INT NOT NULL,
            user_id INT NULL,
            activity_type VARCHAR(40) NOT NULL,
            message TEXT NOT NULL,
            meta_json TEXT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_crm_task_activity_task (task_id, created_at DESC),
            CONSTRAINT fk_crm_task_activity_task FOREIGN KEY (task_id) REFERENCES crm_tasks(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        error_log('Update 2.32.0: Lead-Schritte, Notizen und Aktivitätenlog.');
    }

    /**
     * @param array<string,int> $pageIds
     */
    private function importLegalPageContentFromFiles(array $pageIds): void
    {
        $root = dirname(__DIR__) . '/poolshop';
        $map = [
            'impressum' => 'impressum.html',
            'datenschutz' => 'datenschutz.html',
            'agb' => 'agb.html',
            'widerruf' => 'widerruf.html',
        ];
        foreach ($map as $slug => $file) {
            if (empty($pageIds[$slug])) {
                continue;
            }
            $path = $root . '/' . $file;
            if (!is_readable($path)) {
                continue;
            }
            $html = file_get_contents($path);
            if ($html === false) {
                continue;
            }
            if (preg_match('/<main[^>]*class="[^"]*pl-legal-doc[^"]*"[^>]*>(.*)<\/main>/is', $html, $m)) {
                $content = trim($m[1]);
            } elseif (preg_match('/<main[^>]*>(.*)<\/main>/is', $html, $m)) {
                $content = trim($m[1]);
            } else {
                continue;
            }
            if ($content !== '') {
                $this->update('website_pages', ['content_html' => $content], 'id = ?', [$pageIds[$slug]]);
            }
        }
    }

    /**
     * Update 2.46.0 – Menü-Link-Typ „shop“ für Webshop-Navigation
     */
    private function updateTo2460(): void
    {
        if (!$this->tableExists('website_menu_items') || !$this->columnExists('website_menu_items', 'link_type')) {
            return;
        }

        $this->pdo->exec(
            "ALTER TABLE website_menu_items MODIFY COLUMN link_type
             ENUM('page','url','anchor','configurator','home','contact','shop') NOT NULL DEFAULT 'url'"
        );

        $this->pdo->exec(
            "UPDATE website_menu_items
             SET link_type = 'shop', page_id = NULL, url = NULL
             WHERE link_type = 'url'
               AND (url IS NULL OR TRIM(url) = '' OR TRIM(url) IN ('shop', '/shop'))"
        );
        $this->pdo->exec(
            "UPDATE website_menu_items
             SET link_type = 'shop', page_id = NULL, url = NULL
             WHERE link_type = 'url'
               AND (url LIKE '%/page/shop' OR url LIKE '%/page/shop/' OR url LIKE '%/shop' OR url LIKE '%/shop/')"
        );

        if ($this->tableExists('website_pages')) {
            $this->pdo->exec(
                "UPDATE website_menu_items mi
                 INNER JOIN website_pages p ON p.id = mi.page_id
                 SET mi.link_type = 'shop', mi.page_id = NULL, mi.url = NULL
                 WHERE mi.link_type = 'page' AND p.slug = 'shop'"
            );
        }

        error_log('Update 2.46.0: website_menu_items link_type shop.');
    }

    /**
     * Update 2.51.0 – Menü-Link-Typ „references“ für Referenz-Übersicht
     */
    private function updateTo2510(): void
    {
        if (!$this->tableExists('website_menu_items') || !$this->columnExists('website_menu_items', 'link_type')) {
            return;
        }

        $this->pdo->exec(
            "ALTER TABLE website_menu_items MODIFY COLUMN link_type
             ENUM('page','url','anchor','configurator','home','contact','shop','references') NOT NULL DEFAULT 'url'"
        );

        $this->pdo->exec(
            "UPDATE website_menu_items
             SET link_type = 'references', page_id = NULL, url = NULL
             WHERE link_type = 'url'
               AND (
                 url LIKE '%/referenzen'
                 OR url LIKE '%/referenzen/'
                 OR url LIKE '%/page/referenzen'
                 OR url LIKE '%/page/referenzen/'
               )"
        );

        if ($this->tableExists('website_pages')) {
            $this->pdo->exec(
                "UPDATE website_menu_items mi
                 INNER JOIN website_pages p ON p.id = mi.page_id
                 SET mi.link_type = 'references', mi.page_id = NULL, mi.url = NULL
                 WHERE mi.link_type = 'page' AND p.slug = 'referenzen'"
            );
        }

        error_log('Update 2.51.0: website_menu_items link_type references.');
    }

    /**
     * Update 2.65.0 – Poolshop Marken-Inhalte (Warum-Seite, Geschichte, Leistungen, Standort)
     */
    private function updateTo2650(): void
    {
        require_once __DIR__ . '/poolshop_content_pages.php';

        if (!$this->tableExists('website_pages') || !$this->tableExists('website_menus')) {
            return;
        }

        $pageIds = [];
        foreach (poolshop_content_page_definitions() as $pageDef) {
            $slug = (string) $pageDef['slug'];
            $existing = $this->fetchOne(
                'SELECT id FROM website_pages WHERE slug = ? ORDER BY id ASC LIMIT 1',
                [$slug]
            );

            $row = [
                'title' => (string) $pageDef['title'],
                'slug' => $slug,
                'excerpt' => (string) ($pageDef['excerpt'] ?? ''),
                'content_html' => (string) ($pageDef['content_html'] ?? ''),
                'featured_image' => trim((string) ($pageDef['featured_image'] ?? '')) ?: null,
                'page_type' => (string) ($pageDef['page_type'] ?? 'standard'),
                'status' => 'published',
                'meta_title' => (string) ($pageDef['meta_title'] ?? ''),
                'meta_description' => (string) ($pageDef['meta_description'] ?? ''),
                'og_image' => trim((string) ($pageDef['featured_image'] ?? '')) ?: null,
                'sort_order' => (int) ($pageDef['sort_order'] ?? 0),
                'show_contact_form' => !empty($pageDef['show_contact_form']) ? 1 : 0,
            ];

            if ($existing) {
                $this->update('website_pages', $row, 'id = ?', [(int) $existing['id']]);
                $pageIds[$slug] = (int) $existing['id'];
            } else {
                $this->insert('website_pages', $row);
                $pageIds[$slug] = (int) $this->pdo->lastInsertId();
            }
        }

        if ($this->tableExists('company_settings')) {
            foreach (poolshop_content_site_settings() as $key => $value) {
                $exists = $this->fetchOne('SELECT id FROM company_settings WHERE setting_key = ?', [$key]);
                if ($exists) {
                    $this->update('company_settings', ['setting_value' => $value], 'setting_key = ?', [$key]);
                } else {
                    $this->insert('company_settings', ['setting_key' => $key, 'setting_value' => $value]);
                }
            }
        }

        $ensureMenu = function (string $slug, string $title): int {
            $row = $this->fetchOne('SELECT id FROM website_menus WHERE slug = ?', [$slug]);
            if ($row) {
                return (int) $row['id'];
            }
            $this->insert('website_menus', ['slug' => $slug, 'title' => $title]);
            return (int) $this->pdo->lastInsertId();
        };

        $footerCompanyId = $ensureMenu('footer_unternehmen', 'Footer – Unternehmen');
        $headerId = $ensureMenu('header', 'Hauptnavigation');
        unset($footerCompanyId);

        if ($this->tableExists('website_menu_items')) {
            $this->pdo->exec(
                "UPDATE website_menu_items
                 SET is_active = 0
                 WHERE menu_id = " . (int) $headerId . "
                   AND link_type = 'anchor'
                   AND anchor = 'konfiguratoren'
                   AND label IN ('Poolbau', 'Abdeckungen', 'Zubehör', 'Referenzen')"
            );

            $upsertMenuItem = function (array $item) use ($pageIds, $ensureMenu): void {
                $menuSlug = (string) ($item['menu'] ?? '');
                $label = (string) ($item['label'] ?? '');
                if ($menuSlug === '' || $label === '') {
                    return;
                }
                $titles = [
                    'header' => 'Hauptnavigation',
                    'footer_unternehmen' => 'Footer – Unternehmen',
                    'footer_konfig' => 'Footer – Konfiguratoren',
                    'footer_recht' => 'Footer – Rechtliches',
                ];
                $mid = $ensureMenu($menuSlug, $titles[$menuSlug] ?? $menuSlug);
                $existing = $this->fetchOne(
                    'SELECT id FROM website_menu_items WHERE menu_id = ? AND label = ? LIMIT 1',
                    [$mid, $label]
                );

                $row = [
                    'menu_id' => $mid,
                    'label' => $label,
                    'link_type' => (string) ($item['link_type'] ?? 'url'),
                    'sort_order' => (int) ($item['sort_order'] ?? 0),
                    'is_active' => 1,
                    'page_id' => null,
                    'url' => null,
                    'anchor' => null,
                    'configurator_slug' => null,
                ];

                $linkType = $row['link_type'];
                if ($linkType === 'page') {
                    $pageSlug = (string) ($item['page_slug'] ?? '');
                    $row['page_id'] = $pageIds[$pageSlug] ?? null;
                } elseif ($linkType === 'anchor') {
                    $row['anchor'] = (string) ($item['anchor'] ?? '');
                } elseif ($linkType === 'configurator') {
                    $row['configurator_slug'] = (string) ($item['configurator_slug'] ?? '');
                }

                if ($existing) {
                    $this->update('website_menu_items', $row, 'id = ?', [(int) $existing['id']]);
                    return;
                }

                $this->insert('website_menu_items', $row);
            };

            foreach (poolshop_content_header_menu_items() as $item) {
                $upsertMenuItem($item);
            }
            foreach (poolshop_content_footer_menu_items() as $item) {
                $upsertMenuItem($item);
            }
        }

        error_log('Update 2.65.0: Poolshop Marken-Inhalte und Navigation.');
    }

    /**
     * Update 2.66.0 – Poolshop: Seiten zusammengeführt, volle Breite, Kontakt+Karte
     */
    private function updateTo2660(): void
    {
        require_once __DIR__ . '/poolshop_content_pages.php';

        if (!$this->tableExists('website_pages') || !$this->tableExists('website_menus')) {
            return;
        }

        $this->applyPoolshopBrandContent();
        error_log('Update 2.66.0: Poolshop Layout & Navigation überarbeitet.');
    }

    private function applyPoolshopBrandContent(): void
    {
        require_once __DIR__ . '/poolshop_content_pages.php';

        if ($this->tableExists('website_pages')) {
            if (!$this->columnExists('website_pages', 'featured_image')) {
                $this->pdo->exec('ALTER TABLE website_pages ADD COLUMN featured_image VARCHAR(500) NULL AFTER content_html');
            }
            if (!$this->columnExists('website_pages', 'og_image')) {
                $this->pdo->exec('ALTER TABLE website_pages ADD COLUMN og_image VARCHAR(500) NULL AFTER meta_description');
            }
        }

        $this->registerPoolshopContentMedia();

        $pageIds = [];
        foreach (poolshop_content_page_definitions() as $pageDef) {
            $slug = (string) $pageDef['slug'];
            $existing = $this->fetchOne(
                'SELECT id FROM website_pages WHERE slug = ? ORDER BY id ASC LIMIT 1',
                [$slug]
            );

            $featured = trim((string) ($pageDef['featured_image'] ?? ''));
            $row = [
                'title' => (string) $pageDef['title'],
                'slug' => $slug,
                'excerpt' => (string) ($pageDef['excerpt'] ?? ''),
                'content_html' => (string) ($pageDef['content_html'] ?? ''),
                'page_type' => (string) ($pageDef['page_type'] ?? 'standard'),
                'status' => 'published',
                'meta_title' => (string) ($pageDef['meta_title'] ?? ''),
                'meta_description' => (string) ($pageDef['meta_description'] ?? ''),
                'sort_order' => (int) ($pageDef['sort_order'] ?? 0),
                'show_contact_form' => !empty($pageDef['show_contact_form']) ? 1 : 0,
            ];
            if ($this->columnExists('website_pages', 'featured_image') && $featured !== '') {
                $row['featured_image'] = $featured;
            }
            if ($this->columnExists('website_pages', 'og_image') && $featured !== '') {
                $row['og_image'] = $featured;
            }

            if ($existing) {
                $this->update('website_pages', $row, 'id = ?', [(int) $existing['id']]);
                $pageIds[$slug] = (int) $existing['id'];
            } else {
                $this->insert('website_pages', $row);
                $pageIds[$slug] = (int) $this->pdo->lastInsertId();
            }

            // Explizit nachziehen – falls ein früherer Partial-Update das Feld leer gelassen hat
            if ($featured !== '' && $this->columnExists('website_pages', 'featured_image')) {
                $this->pdo->prepare(
                    'UPDATE website_pages SET featured_image = ? WHERE slug = ?'
                )->execute([$featured, $slug]);
                if ($this->columnExists('website_pages', 'og_image')) {
                    $this->pdo->prepare(
                        'UPDATE website_pages SET og_image = ? WHERE slug = ? AND (og_image IS NULL OR og_image = \'\')'
                    )->execute([$featured, $slug]);
                }
            }
        }

        foreach (poolshop_content_retired_page_slugs() as $retiredSlug) {
            $this->pdo->exec(
                "UPDATE website_pages SET status = 'draft' WHERE slug = " . $this->pdo->quote($retiredSlug)
            );
        }

        if ($this->tableExists('company_settings')) {
            foreach (poolshop_content_site_settings() as $key => $value) {
                $exists = $this->fetchOne('SELECT id FROM company_settings WHERE setting_key = ?', [$key]);
                if ($exists) {
                    $this->update('company_settings', ['setting_value' => $value], 'setting_key = ?', [$key]);
                } else {
                    $this->insert('company_settings', ['setting_key' => $key, 'setting_value' => $value]);
                }
            }
        }

        $ensureMenu = function (string $slug, string $title): int {
            $row = $this->fetchOne('SELECT id FROM website_menus WHERE slug = ?', [$slug]);
            if ($row) {
                return (int) $row['id'];
            }
            $this->insert('website_menus', ['slug' => $slug, 'title' => $title]);
            return (int) $this->pdo->lastInsertId();
        };

        $headerId = $ensureMenu('header', 'Hauptnavigation');
        $ensureMenu('footer_unternehmen', 'Footer – Unternehmen');

        if (!$this->tableExists('website_menu_items')) {
            return;
        }

        foreach (poolshop_content_deactivate_menu_labels() as $label) {
            $this->pdo->exec(
                'UPDATE website_menu_items SET is_active = 0 WHERE label = ' . $this->pdo->quote($label)
            );
        }

        $upsertMenuItem = function (array $item) use ($pageIds, $ensureMenu): void {
            $menuSlug = (string) ($item['menu'] ?? '');
            $label = (string) ($item['label'] ?? '');
            if ($menuSlug === '' || $label === '') {
                return;
            }
            $titles = [
                'header' => 'Hauptnavigation',
                'footer_unternehmen' => 'Footer – Unternehmen',
                'footer_konfig' => 'Footer – Konfiguratoren',
                'footer_recht' => 'Footer – Rechtliches',
            ];
            $mid = $ensureMenu($menuSlug, $titles[$menuSlug] ?? $menuSlug);
            $existing = $this->fetchOne(
                'SELECT id FROM website_menu_items WHERE menu_id = ? AND label = ? LIMIT 1',
                [$mid, $label]
            );

            $row = [
                'menu_id' => $mid,
                'label' => $label,
                'link_type' => (string) ($item['link_type'] ?? 'url'),
                'sort_order' => (int) ($item['sort_order'] ?? 0),
                'is_active' => 1,
                'page_id' => null,
                'url' => null,
                'anchor' => null,
                'configurator_slug' => null,
            ];

            $linkType = $row['link_type'];
            if ($linkType === 'page') {
                $pageSlug = (string) ($item['page_slug'] ?? '');
                $row['page_id'] = $pageIds[$pageSlug] ?? null;
            } elseif ($linkType === 'anchor') {
                $row['anchor'] = (string) ($item['anchor'] ?? '');
            } elseif ($linkType === 'configurator') {
                $row['configurator_slug'] = (string) ($item['configurator_slug'] ?? '');
            }

            if ($existing) {
                $this->update('website_menu_items', $row, 'id = ?', [(int) $existing['id']]);
                return;
            }

            $this->insert('website_menu_items', $row);
        };

        foreach (poolshop_content_header_menu_items() as $item) {
            $upsertMenuItem($item);
        }
        foreach (poolshop_content_footer_menu_items() as $item) {
            $upsertMenuItem($item);
        }
    }

    /** Marken-Bilder in website_media eintragen, damit sie im CMS wählbar/sichtbar sind. */
    private function registerPoolshopContentMedia(): void
    {
        if (!$this->tableExists('website_media')) {
            return;
        }

        $dir = dirname(__DIR__) . '/uploads/website/poolshop-content';
        if (!is_dir($dir)) {
            return;
        }

        $files = [];
        foreach (scandir($dir) ?: [] as $filename) {
            if ($filename === '.' || $filename === '..') {
                continue;
            }
            $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
            if (!in_array($ext, ['png', 'jpg', 'jpeg', 'webp'], true)) {
                continue;
            }
            $files[] = $dir . DIRECTORY_SEPARATOR . $filename;
        }

        foreach ($files as $abs) {
            $filename = basename($abs);
            $relPath = 'uploads/website/poolshop-content/' . $filename;
            $exists = $this->fetchOne(
                'SELECT id FROM website_media WHERE file_path = ? LIMIT 1',
                [$relPath]
            );
            if ($exists) {
                continue;
            }
            $mime = 'image/png';
            $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
            if ($ext === 'jpg' || $ext === 'jpeg') {
                $mime = 'image/jpeg';
            } elseif ($ext === 'webp') {
                $mime = 'image/webp';
            }
            $row = [
                'filename' => $filename,
                'original_name' => $filename,
                'file_path' => $relPath,
                'mime_type' => $mime,
                'file_size' => (int) (@filesize($abs) ?: 0),
                'alt_text' => pathinfo($filename, PATHINFO_FILENAME),
                'title' => pathinfo($filename, PATHINFO_FILENAME),
            ];
            $this->insert('website_media', $row);
        }
    }

    /**
     * Update 2.67.0 – Poolshop Marken-Seiten: Featured Images / Beitragsbilder
     */
    private function updateTo2670(): void
    {
        if (!$this->tableExists('website_pages')) {
            return;
        }

        $this->applyPoolshopBrandContent();
        error_log('Update 2.67.0: Poolshop Beitragsbilder gesetzt.');
    }

    /**
     * Update 2.68.0 – Poolshop Marken-Seiten: Redesign + Featured-Image-Hero
     */
    private function updateTo2680(): void
    {
        if (!$this->tableExists('website_pages')) {
            return;
        }

        $this->applyPoolshopBrandContent();
        error_log('Update 2.68.0: Poolshop Marken-Seiten Redesign.');
    }

    /** Update 2.69.0 – Hero-Texte: korrekte Sonderzeichen */
    private function updateTo2690(): void
    {
        if (!$this->tableExists('website_pages')) {
            return;
        }

        $this->applyPoolshopBrandContent();
        error_log('Update 2.69.0: Poolshop Hero-Texte korrigiert.');
    }

    /** Update 2.70.0 – Über uns: neues Pool-Foto & Experten-Texte */
    private function updateTo2700(): void
    {
        if (!$this->tableExists('website_pages')) {
            return;
        }

        $this->applyPoolshopBrandContent();
        error_log('Update 2.70.0: Über-uns Geschichte-Bereich aktualisiert.');
    }

    /** Update 2.71.0 – Über uns: Referenz-Layout Geschichte */
    private function updateTo2710(): void
    {
        if (!$this->tableExists('website_pages')) {
            return;
        }

        $this->applyPoolshopBrandContent();
        error_log('Update 2.71.0: Über-uns Story-Panel Layout.');
    }

    /** Update 2.72.0 – Mehr als nur Pools: Referenz-Layout */
    private function updateTo2720(): void
    {
        if (!$this->tableExists('website_pages')) {
            return;
        }

        $this->applyPoolshopBrandContent();
        error_log('Update 2.72.0: Leistungsspektrum Referenz-Layout.');
    }

    /** Update 2.73.0 – Beitragsbilder für Marken-Seiten sicher setzen */
    private function updateTo2730(): void
    {
        if (!$this->tableExists('website_pages')) {
            return;
        }

        $this->applyPoolshopBrandContent();
        error_log('Update 2.73.0: Poolshop Beitragsbilder / Medienbibliothek.');
    }

    /** Update 2.74.0 – Warum-Seite: Referenz-Layout */
    private function updateTo2740(): void
    {
        if (!$this->tableExists('website_pages')) {
            return;
        }

        $this->applyPoolshopBrandContent();
        error_log('Update 2.74.0: Warum-Seite Referenz-Layout.');
    }
}
