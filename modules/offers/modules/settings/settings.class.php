<?php
/**
 * Settings Klasse
 * CRM & ERP System
 */

require_once __DIR__ . '/../../db/database.php';

class Settings {
    private static $dataGroups = [
        'articles' => ['label' => 'Artikel & Lager', 'tables' => ['stock_movements', 'purchase_order_items', 'articles', 'article_categories']],
        'customers' => ['label' => 'Kunden', 'tables' => ['customer_notes', 'customer_contacts', 'customers']],
        'offers' => ['label' => 'Angebote', 'tables' => ['offer_items', 'offers']],
        'orders' => ['label' => 'Aufträge', 'tables' => ['order_items', 'orders']],
        'delivery_notes' => ['label' => 'Lieferscheine', 'tables' => ['delivery_note_items', 'delivery_notes']],
        'issue_slips' => ['label' => 'Ausfolgescheine', 'tables' => ['issue_slip_items', 'issue_slips', 'stock_reservations']],
        'invoices' => ['label' => 'Rechnungen & Mahnwesen', 'tables' => ['payments', 'reminders', 'invoice_items', 'credit_note_items', 'credit_notes', 'invoices']],
        'projects' => ['label' => 'Projekte & Zeiterfassung', 'tables' => ['time_tracking', 'project_tasks', 'projects']],
        'expenses' => ['label' => 'Ausgaben', 'tables' => ['expenses', 'expense_categories']],
        'cashbook' => ['label' => 'Kassabuch', 'tables' => ['cashbook']],
        'suppliers' => ['label' => 'Lieferanten & Bestellungen', 'tables' => ['purchase_order_items', 'purchase_orders', 'suppliers']],
        'company' => ['label' => 'Firmendaten & Einstellungen', 'tables' => ['company_settings', 'tax_rates', 'payment_terms']],
        'maintenance' => ['label' => 'Wartung & installierte Anlagen', 'tables' => ['equipment', 'maintenance_templates', 'maintenance_reminders', 'reminder_logs']],
    ];
    
    /**
     * Einstellung laden
     */
    public static function get($key, $default = null) {
        $result = db()->fetchOne("SELECT setting_value FROM company_settings WHERE setting_key = ?", [$key]);
        return $result ? $result['setting_value'] : $default;
    }
    
    /**
     * Einstellung speichern
     */
    public static function set($key, $value) {
        $existing = db()->fetchOne("SELECT id FROM company_settings WHERE setting_key = ?", [$key]);
        if ($existing) {
            db()->update('company_settings', ['setting_value' => $value], 'setting_key = ?', [$key]);
        } else {
            db()->insert('company_settings', [
                'setting_key' => $key,
                'setting_value' => $value
            ]);
        }
        return true;
    }
    
    /**
     * Alle Einstellungen laden
     */
    public static function getAll() {
        $results = db()->fetchAll("SELECT setting_key, setting_value FROM company_settings");
        $settings = [];
        foreach ($results as $row) {
            $settings[$row['setting_key']] = $row['setting_value'];
        }
        return $settings;
    }
    
    /**
     * Standard-Steuersatz
     */
    public static function getDefaultTaxRate() {
        return floatval(self::get('default_tax_rate', '20'));
    }
    
    /**
     * Standard-Zahlungsbedingungen (Tage)
     */
    public static function getDefaultPaymentTerms() {
        return intval(self::get('default_payment_terms', '14'));
    }

    /**
     * Standard-Angebotsgültigkeit (Tage)
     */
    public static function getDefaultOfferValidityDays() {
        return max(0, intval(self::get('default_offer_validity_days', '14')));
    }

    /**
     * Wartungsprofil für das Wartungsmodul.
     * installer = klassischer Installateurbetrieb
     * tile_stone = Fliesenleger / Steinmetzbetrieb
     */
    public static function getMaintenanceProfile() {
        $profile = (string) self::get('maintenance_profile', 'installer');
        return in_array($profile, ['installer', 'tile_stone'], true) ? $profile : 'installer';
    }

    /**
     * Gültig-bis-Datum für Angebote berechnen (heute + X Tage)
     */
    public static function calculateOfferValidUntil($baseDate = null, $days = null) {
        if ($baseDate === null) {
            $baseDate = date('Y-m-d');
        }
        if ($days === null) {
            $days = self::getDefaultOfferValidityDays();
        }
        $days = max(0, intval($days));
        if ($days === 0) {
            return $baseDate;
        }
        return date('Y-m-d', strtotime($baseDate . ' +' . $days . ' days'));
    }
    
    /**
     * Zahlungsbedingungen Text
     */
    public static function getPaymentTermsText($days = null) {
        if ($days === null) {
            $days = self::getDefaultPaymentTerms();
        }
        
        $texts = [
            0 => 'Sofort fällig',
            7 => '7 Tage netto',
            14 => '14 Tage netto',
            30 => '30 Tage netto',
            60 => '60 Tage netto',
        ];
        
        return $texts[$days] ?? $days . ' Tage netto';
    }
    
    /**
     * Fälligkeitsdatum berechnen
     */
    public static function calculateDueDate($invoiceDate = null, $days = null) {
        if ($invoiceDate === null) {
            $invoiceDate = date('Y-m-d');
        }
        if ($days === null) {
            $days = self::getDefaultPaymentTerms();
        }
        return date('Y-m-d', strtotime($invoiceDate . ' +' . $days . ' days'));
    }
    
    /**
     * Nächste Belegnummer: {prefix}-{Jahr}-{laufende Nummer}, z. B. AN-26-0042 (wie Tab „Belegnummern“).
     * Nutzt Präfix + „Nächste Nummer“ aus den Stammdaten sowie das Maximum bestehender Nummern im gleichen Jahr.
     * Für invoice, offer, order wird der Zähler in den Einstellungen nach Vergabe um eins erhöht.
     *
     * @param string $type invoice|offer|order|delivery_note|issue_slip|expense|purchase|customer
     */
    public static function generateDocumentNumber($type) {
        $yearToken = self::getDocumentNumberYearToken();
        $meta = [
            'invoice' => ['table' => 'invoices', 'col' => 'invoice_number', 'nextKey' => 'invoice_next_number', 'defaultPrefix' => 'RE'],
            'offer' => ['table' => 'offers', 'col' => 'offer_number', 'nextKey' => 'offer_next_number', 'defaultPrefix' => 'AN'],
            'order' => ['table' => 'orders', 'col' => 'order_number', 'nextKey' => 'order_next_number', 'defaultPrefix' => 'AU'],
            'delivery_note' => ['table' => 'delivery_notes', 'col' => 'delivery_note_number', 'nextKey' => 'delivery_note_next_number', 'defaultPrefix' => 'LS'],
            'issue_slip' => ['table' => 'issue_slips', 'col' => 'issue_slip_number', 'nextKey' => 'issue_slip_next_number', 'defaultPrefix' => 'AS'],
            'expense' => ['table' => 'expenses', 'col' => 'expense_number', 'nextKey' => null, 'defaultPrefix' => 'AUS'],
            'purchase' => ['table' => 'purchase_orders', 'col' => 'order_number', 'nextKey' => null, 'defaultPrefix' => 'BE'],
            'customer' => ['table' => 'customers', 'col' => 'customer_number', 'nextKey' => 'customer_next_number', 'defaultPrefix' => 'K'],
        ];
        if (!isset($meta[$type])) {
            throw new InvalidArgumentException('Unbekannter Belegtyp: ' . $type);
        }
        $m = $meta[$type];
        $prefix = trim((string) self::get($type . '_prefix', $m['defaultPrefix']));
        if ($prefix === '') {
            $prefix = $m['defaultPrefix'];
        }
        $prefix = preg_replace('/[^A-Za-z0-9]/', '', $prefix) ?: $m['defaultPrefix'];

        $dbMax = self::getMaxDocumentSequenceForYear($m['table'], $m['col'], $prefix, $yearToken);

        $configuredMin = 1;
        if ($m['nextKey'] !== null) {
            $configuredMin = max(1, (int) self::get($m['nextKey'], '1'));
        }

        $seq = max($configuredMin, $dbMax + 1);
        $guard = 0;
        $full = '';
        while ($guard < 100) {
            $full = self::composeDocumentNumberSegmented($prefix, $yearToken, $seq);
            if (!self::documentNumberRowExists($m['table'], $m['col'], $full)) {
                break;
            }
            $seq++;
            $guard++;
        }

        if ($m['nextKey'] !== null) {
            self::set($m['nextKey'], (string) ($seq + 1));
        }

        return $full;
    }

    public static function getDocumentNumberYearToken($referenceDate = null) {
        $ts = $referenceDate ? strtotime((string) $referenceDate) : time();
        return date('y', $ts);
    }

    public static function generateCompactYearPrefixedNumber($table, $column, $letterPrefix, $seqPadding = 4) {
        $yearToken = self::getDocumentNumberYearToken();
        $yearFull = (string) (2000 + (int) $yearToken);
        $letterPrefix = preg_replace('/[^A-Za-z]/', '', (string) $letterPrefix);
        if ($letterPrefix === '') {
            throw new InvalidArgumentException('Ungültiges Präfix.');
        }

        $t = preg_replace('/[^a-z0-9_]/i', '', (string) $table);
        $c = preg_replace('/[^a-z0-9_]/i', '', (string) $column);
        if ($t === '' || $c === '') {
            throw new InvalidArgumentException('Ungültige Tabelle oder Spalte.');
        }

        $prefixes = [$letterPrefix . $yearToken, $letterPrefix . $yearFull];
        $max = 0;
        foreach ($prefixes as $prefix) {
            $startPos = strlen($prefix) + 1;
            $row = db()->fetchOne(
                "SELECT MAX(CAST(SUBSTRING(`{$c}`, ?) AS UNSIGNED)) AS max_num
                 FROM `{$t}`
                 WHERE `{$c}` LIKE ?",
                [$startPos, $prefix . '%']
            );
            $max = max($max, (int) ($row['max_num'] ?? 0));
        }

        $seq = $max + 1;
        $padding = max(1, (int) $seqPadding);
        $guard = 0;
        do {
            $full = $letterPrefix . $yearToken . str_pad((string) $seq, $padding, '0', STR_PAD_LEFT);
            if (!self::documentNumberRowExists($t, $c, $full)) {
                return $full;
            }
            $seq++;
            $guard++;
        } while ($guard < 100);

        return $letterPrefix . $yearToken . str_pad((string) $seq, $padding, '0', STR_PAD_LEFT);
    }

    private static function getMaxDocumentSequenceForYear($table, $col, $prefix, $yearToken) {
        $yearFull = (string) (2000 + (int) $yearToken);
        $patterns = [
            $prefix . '-' . $yearToken . '-%',
            $prefix . '-' . $yearFull . '-%',
        ];

        $t = preg_replace('/[^a-z0-9_]/i', '', (string) $table);
        $c = preg_replace('/[^a-z0-9_]/i', '', (string) $col);
        if ($t === '' || $c === '') {
            return 0;
        }

        $max = 0;
        foreach ($patterns as $like) {
            $row = db()->fetchOne(
                "SELECT MAX(CAST(SUBSTRING_INDEX(`{$c}`, '-', -1) AS UNSIGNED)) AS max_num
                 FROM `{$t}`
                 WHERE `{$c}` LIKE ?",
                [$like]
            );
            $max = max($max, (int) ($row['max_num'] ?? 0));
        }

        return $max;
    }

    private static function composeDocumentNumberSegmented($prefix, $year, $seq) {
        return $prefix . '-' . $year . '-' . str_pad((string) (int) $seq, 4, '0', STR_PAD_LEFT);
    }

    private static function documentNumberRowExists($table, $col, $value) {
        $t = preg_replace('/[^a-z0-9_]/i', '', $table);
        $c = preg_replace('/[^a-z0-9_]/i', '', $col);
        if ($t === '' || $c === '') {
            return false;
        }
        return (bool) db()->fetchOne("SELECT id FROM `{$t}` WHERE `{$c}` = ? LIMIT 1", [$value]);
    }
    
    /**
     * 0% MwSt. Hinweis
     */
    public static function getZeroTaxNotice() {
        return 'Die Steuerschuld geht gemäß § 19 Abs. 1a UStG 1994 auf den Empfänger über.';
    }

    /**
     * Belegarten für Vortext / Nachtext (PDF, Tab „Belegtexte“)
     *
     * @return array<string,string> slug => Anzeigename
     */
    public static function getDocumentTextTypes() {
        return [
            'offer' => 'Angebot',
            'order' => 'Auftrag',
            'invoice' => 'Rechnung',
            'delivery_note' => 'Lieferschein',
            'issue_slip' => 'Ausfolgeschein',
            'credit_note' => 'Gutschrift',
            'reminder' => 'Mahnung',
            'purchase_order' => 'Bestellung',
        ];
    }

    public static function getDocumentLayoutTypes() {
        return self::getDocumentTextTypes();
    }

    public static function documentLayoutSettingKey($type) {
        return 'document_layout_active_' . $type;
    }

    public static function getDocumentLayoutSelection($type) {
        $key = self::documentLayoutSettingKey($type);
        if ($key === null) {
            return 'base';
        }
        $value = (string)self::get($key, 'base');
        return $value !== '' ? $value : 'base';
    }

    public static function getDocumentLayoutSelections() {
        return [];
    }

    public static function documentTextSettingKey($type, $part) {
        $types = array_keys(self::getDocumentTextTypes());
        if (!in_array($type, $types, true) || !in_array($part, ['prefix', 'suffix'], true)) {
            return null;
        }
        return 'doc_text_' . $part . '_' . $type;
    }

    /** Vortext für PDF-Beleg (Klartext, Zeilenumbrüche erlaubt) */
    public static function getDocumentTextPrefix($type) {
        $k = self::documentTextSettingKey($type, 'prefix');
        return $k ? (string) self::get($k, '') : '';
    }

    /** Nachtext für PDF-Beleg */
    public static function getDocumentTextSuffix($type) {
        $k = self::documentTextSettingKey($type, 'suffix');
        return $k ? (string) self::get($k, '') : '';
    }

    /** AGB-Text (z. B. Anhang bei Angeboten) */
    public static function getDocumentAgbText() {
        return (string) self::get('doc_text_agb', '');
    }

    /**
     * Rollen, für die Module geschaltet werden können.
     *
     * @return array<string,string>
     */
    public static function getUserRoles() {
        return [
            'admin' => 'Administrator',
            'manager' => 'Manager',
            'user' => 'Benutzer',
        ];
    }

    /**
     * Navigations-/Funktionsmodule die pro Rolle ein-/ausblendbar sind.
     *
     * @return array<string,string>
     */
    public static function getModulePermissionCatalog() {
        return [
            'dashboard' => 'Dashboard',
            'customers' => 'Kundenstamm',
            'offers' => 'Angebote',
            'orders' => 'Aufträge',
            'invoices' => 'Rechnungen',
            'delivery_notes' => 'Lieferscheine',
            'issue_slips' => 'Ausfolgescheine',
            'warehouse_worker' => 'Lagerarbeiter (Mobile Scan)',
            'reminders' => 'Mahnungen',
            'expenses' => 'Ausgaben',
            'payments' => 'Zahlungen',
            'cashbook' => 'Kassabuch',
            'projects' => 'Projekte',
            'maintenance' => 'Wartung',
            'controlling' => 'Nachkalkulation',
            'reports' => 'Auswertungen',
            'articles' => 'Lager / Artikel',
            'suppliers' => 'Lieferanten',
            'purchase_orders' => 'Bestellungen',
            'administration' => 'Verwaltung',
            'help' => 'Hilfe',
        ];
    }

    /**
     * Matrix: role -> module -> bool.
     * Standard: alles erlaubt.
     *
     * @return array<string,array<string,bool>>
     */
    public static function getModulePermissions() {
        $roles = self::getUserRoles();
        $modules = self::getModulePermissionCatalog();
        $defaults = [];
        foreach (array_keys($roles) as $role) {
            $defaults[$role] = [];
            foreach (array_keys($modules) as $moduleKey) {
                $defaults[$role][$moduleKey] = true;
            }
        }

        $raw = (string) self::get('module_permissions', '');
        if ($raw === '') {
            return $defaults;
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return $defaults;
        }

        foreach ($defaults as $role => $moduleMap) {
            if (!isset($decoded[$role]) || !is_array($decoded[$role])) {
                continue;
            }
            foreach ($moduleMap as $moduleKey => $_enabled) {
                if (array_key_exists($moduleKey, $decoded[$role])) {
                    $defaults[$role][$moduleKey] = (bool) $decoded[$role][$moduleKey];
                }
            }
        }

        return $defaults;
    }

    /**
     * Modulrechte speichern.
     *
     * @param array<string,array<string,mixed>> $permissions
     * @return bool
     */
    public static function saveModulePermissions($permissions) {
        $roles = self::getUserRoles();
        $modules = self::getModulePermissionCatalog();
        $normalized = [];
        foreach (array_keys($roles) as $role) {
            $normalized[$role] = [];
            foreach (array_keys($modules) as $moduleKey) {
                $normalized[$role][$moduleKey] = !empty($permissions[$role][$moduleKey]);
            }
        }
        return self::set('module_permissions', json_encode($normalized, JSON_UNESCAPED_UNICODE));
    }

    /**
     * Prüft, ob ein Modul für eine Rolle sichtbar/aktiv ist.
     */
    public static function isModuleEnabledForRole($moduleKey, $role) {
        $role = (string) $role;
        $moduleKey = (string) $moduleKey;
        $permissions = self::getModulePermissions();
        if (!isset($permissions[$role])) {
            return true;
        }
        if (!array_key_exists($moduleKey, $permissions[$role])) {
            return true;
        }
        return (bool) $permissions[$role][$moduleKey];
    }

    /**
     * Aktive Steuersätze für Dropdown
     */
    public static function getTaxRatesForDropdown() {
        return db()->fetchAll("SELECT id, name, rate, is_default FROM tax_rates WHERE is_active = 1 ORDER BY rate DESC");
    }

    /**
     * Aktive Zahlungsbedingungen für Dropdown
     */
    public static function getPaymentTermsForDropdown() {
        return db()->fetchAll("SELECT id, name, days, discount_days, discount_percent, is_default FROM payment_terms WHERE is_active = 1 ORDER BY days");
    }

    /**
     * Zahlungsbedingung als Text formatieren
     */
    public static function formatPaymentTerm($term) {
        if (!$term) return '';

        $text = $term['days'] . ' Tage netto';
        if ($term['discount_days'] > 0 && $term['discount_percent'] > 0) {
            $text .= ', ' . $term['discount_days'] . ' Tage ' . $term['discount_percent'] . '% Skonto';
        }
        return $text;
    }

    /**
     * Anzeige-Text Zahlungsbedingungen für Belege (PDF/Listen): gewählte Bedingung oder Standard aus Stammdaten.
     *
     * @param int|null $paymentTermId FK payment_terms.id
     */
    public static function getPaymentTermsDisplayTextForDocument($paymentTermId = null) {
        if ($paymentTermId) {
            $term = db()->fetchOne('SELECT * FROM payment_terms WHERE id = ?', [$paymentTermId]);
            if ($term) {
                return self::formatPaymentTerm($term);
            }
        }
        $default = db()->fetchOne('SELECT * FROM payment_terms WHERE is_default = 1 AND is_active = 1 LIMIT 1');
        if ($default) {
            return self::formatPaymentTerm($default);
        }
        return self::getPaymentTermsText();
    }

    /**
     * Fälligkeitsdatum basierend auf Zahlungsbedingung berechnen
     */
    public static function calculateDueDateByTermId($invoiceDate = null, $termId = null) {
        if ($invoiceDate === null) {
            $invoiceDate = date('Y-m-d');
        }
        if ($termId === null) {
            // Standard-Zahlungsbedingung verwenden
            $term = db()->fetchOne("SELECT * FROM payment_terms WHERE is_default = 1 AND is_active = 1 LIMIT 1");
            if (!$term) {
                $term = ['days' => 14];
            }
        } else {
            $term = db()->fetchOne("SELECT * FROM payment_terms WHERE id = ?", [$termId]);
        }

        if (!$term) {
            return $invoiceDate;
        }

        return date('Y-m-d', strtotime($invoiceDate . ' +' . $term['days'] . ' days'));
    }

    /**
     * Abrechnungsmodus für Teil-/Schlussrechnungen.
     * legacy = bisheriger betrag/prozent-basierter Modus
     * position_based = positionsbasierter Modus
     */
    public static function getInvoiceBillingMode() {
        $mode = (string) self::get('invoice_billing_mode', 'position_based');
        return in_array($mode, ['legacy', 'position_based'], true) ? $mode : 'position_based';
    }
    
    /**
     * Firmendaten laden
     */
    public static function getCompanyData() {
        return [
            'name' => self::get('company_name', 'Ihr Unternehmen'),
            'street' => self::get('company_street', ''),
            'zip' => self::get('company_zip', ''),
            'city' => self::get('company_city', ''),
            'phone' => self::get('company_phone', ''),
            'email' => self::get('company_email', ''),
            'website' => self::get('company_website', ''),
            'vat_id' => self::get('company_vat_id', ''),
            'commercial_register' => self::get('company_commercial_register', ''),
            'tax_number' => self::get('company_tax_number', ''),
            'bank' => self::get('company_bank', ''),
            'iban' => self::get('company_iban', ''),
            'bic' => self::get('company_bic', ''),
            'logo' => self::get('company_logo', ''),
        ];
    }
    
    /**
     * Firmendaten speichern
     */
    public static function saveCompanyData($data) {
        $fields = [
            'company_name', 'company_street', 'company_zip', 'company_city',
            'company_phone', 'company_email', 'company_website',
            'company_vat_id', 'company_commercial_register', 'company_tax_number',
            'company_bank', 'company_iban', 'company_bic', 'company_logo'
        ];
        
        foreach ($fields as $field) {
            if (isset($data[$field])) {
                self::set($field, $data[$field]);
            }
        }
        
        // Steuersatz und Zahlungsbedingungen
        if (isset($data['default_tax_rate'])) {
            self::set('default_tax_rate', floatval($data['default_tax_rate']));
        }
        if (isset($data['default_payment_terms'])) {
            self::set('default_payment_terms', intval($data['default_payment_terms']));
        }
        if (isset($data['default_offer_validity_days'])) {
            self::set('default_offer_validity_days', max(0, intval($data['default_offer_validity_days'])));
        }
        if (isset($data['maintenance_profile'])) {
            $profile = (string)$data['maintenance_profile'];
            if (!in_array($profile, ['installer', 'tile_stone'], true)) {
                $profile = 'installer';
            }
            self::set('maintenance_profile', $profile);
        }

        return ['success' => true, 'message' => 'Einstellungen gespeichert'];
    }

    public static function getDataGroups() {
        return self::$dataGroups;
    }

    private static function resolveTablesFromGroups($groups) {
        $tables = [];
        foreach ($groups as $group) {
            if (!isset(self::$dataGroups[$group])) {
                continue;
            }
            foreach (self::$dataGroups[$group]['tables'] as $table) {
                if (db()->tableExists($table) && !in_array($table, $tables, true)) {
                    $tables[] = $table;
                }
            }
        }
        return $tables;
    }

    public static function createBackup($groups) {
        $tables = self::resolveTablesFromGroups($groups);
        if (empty($tables)) {
            throw new Exception('Keine gueltigen Datenbereiche fuer Backup ausgewaehlt.');
        }

        $payload = [
            'created_at' => date('c'),
            'database_mode' => function_exists('getDatabaseMode') ? getDatabaseMode() : 'live',
            'groups' => array_values($groups),
            'tables' => []
        ];

        foreach ($tables as $table) {
            $payload['tables'][$table] = db()->fetchAll("SELECT * FROM {$table}");
        }

        return $payload;
    }

    public static function clearDataByGroups($groups) {
        $tables = self::resolveTablesFromGroups($groups);
        if (empty($tables)) {
            throw new Exception('Keine gueltigen Datenbereiche zum Loeschen ausgewaehlt.');
        }

        $pdo = db()->getConnection();
        try {
            $pdo->beginTransaction();
            $pdo->exec("SET FOREIGN_KEY_CHECKS=0");
            foreach ($tables as $table) {
                $pdo->exec("DELETE FROM {$table}");
            }
            $pdo->exec("SET FOREIGN_KEY_CHECKS=1");
            $pdo->commit();
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $pdo->exec("SET FOREIGN_KEY_CHECKS=1");
            throw $e;
        }
    }

    public static function restoreBackup($backupData, $groups) {
        if (empty($backupData['tables']) || !is_array($backupData['tables'])) {
            throw new Exception('Ungueltige Backup-Datei.');
        }

        $tables = self::resolveTablesFromGroups($groups);
        if (empty($tables)) {
            throw new Exception('Keine gueltigen Datenbereiche fuer Restore ausgewaehlt.');
        }

        $pdo = db()->getConnection();
        try {
            $pdo->beginTransaction();
            $pdo->exec("SET FOREIGN_KEY_CHECKS=0");

            foreach ($tables as $table) {
                $pdo->exec("DELETE FROM {$table}");
            }

            foreach ($tables as $table) {
                $rows = $backupData['tables'][$table] ?? [];
                if (empty($rows)) {
                    continue;
                }

                foreach ($rows as $row) {
                    if (!is_array($row) || empty($row)) {
                        continue;
                    }
                    $columns = array_keys($row);
                    $placeholders = implode(',', array_fill(0, count($columns), '?'));
                    $columnSql = implode(',', $columns);
                    $sql = "INSERT INTO {$table} ({$columnSql}) VALUES ({$placeholders})";
                    $stmt = $pdo->prepare($sql);
                    $stmt->execute(array_values($row));
                }
            }

            $pdo->exec("SET FOREIGN_KEY_CHECKS=1");
            $pdo->commit();
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $pdo->exec("SET FOREIGN_KEY_CHECKS=1");
            throw $e;
        }
    }

    public static function resetToFactory() {
        self::clearDataByGroups(array_keys(self::$dataGroups));

        $admin = db()->fetchOne("SELECT * FROM users WHERE username = 'admin' LIMIT 1");
        if (!$admin && db()->tableExists('users')) {
            db()->insert('users', [
                'username' => 'admin',
                'email' => 'admin@crm.local',
                'password_hash' => password_hash('admin123', PASSWORD_DEFAULT),
                'first_name' => 'Administrator',
                'last_name' => 'System',
                'role' => 'admin',
                'is_active' => 1
            ]);
        }
    }

    private static function parseDatanormNumber($value) {
        $value = trim((string)$value);
        if ($value === '') {
            return 0.0;
        }
        $value = str_replace([' ', "\t"], '', $value);
        if (strpos($value, ',') !== false && strpos($value, '.') !== false) {
            $value = str_replace('.', '', $value);
            $value = str_replace(',', '.', $value);
        } elseif (strpos($value, ',') !== false) {
            $value = str_replace(',', '.', $value);
        }
        return floatval($value);
    }

    /**
     * Optionale Textfelder ab A-Satz-Position 12 ff. (Rabattgruppe, Preiskennzeichen, …)
     */
    private static function trimOrNullDatanormField($value) {
        $v = self::normalizeDatanormText($value ?? '');
        return $v === '' ? null : $v;
    }

    /**
     * Mindest-Verkaufsmenge aus A-Satz (oft Position 15, 0-basiert Index 14)
     */
    private static function parseOptionalMinSalesQty($value) {
        $v = self::normalizeDatanormText($value ?? '');
        if ($v === '') {
            return null;
        }
        $n = self::parseDatanormNumber($v);
        return $n;
    }

    private static function normalizeDatanormText($value) {
        if ($value === null) {
            return '';
        }
        $text = (string)$value;
        // Entferne DOS-EOF und andere Steuerzeichen außer Tab/CR/LF
        $text = str_replace("\x1A", '', $text);
        $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $text);

        // DATANORM kommt oft als Windows-1252/ISO-8859-1
        $converted = @mb_convert_encoding($text, 'UTF-8', 'Windows-1252,ISO-8859-1,UTF-8');
        if ($converted !== false) {
            $text = $converted;
        }
        return trim($text);
    }

    private static function calculateDatanormSurchargeFromRows($rows) {
        $surcharge = 0.0;
        foreach ($rows as $row) {
            $raw5 = self::parseDatanormNumber($row['raw_5'] ?? 0);
            $raw6 = self::parseDatanormNumber($row['raw_6'] ?? 0);

            if ($raw6 > 0) {
                $surcharge += ($raw5 / $raw6);
            } else {
                $surcharge += ($raw5 / 100);
            }
        }
        return round($surcharge, 4);
    }

    public static function getDatanormSurchargesForArticleNumbers($articleNumbers) {
        $result = [];
        if (empty($articleNumbers) || !db()->tableExists('datanorm_price_extras')) {
            return $result;
        }

        $articleNumbers = array_values(array_unique(array_filter($articleNumbers)));
        // MySQL/MariaDB: Prepared Statements haben ein Limit an Platzhaltern (Fehler 1390 bei sehr großen IN-Klauseln)
        $chunkSize = 500;
        $rows = [];
        foreach (array_chunk($articleNumbers, $chunkSize) as $chunk) {
            if ($chunk === []) {
                continue;
            }
            $placeholders = implode(',', array_fill(0, count($chunk), '?'));
            $batch = db()->fetchAll(
                "SELECT article_number, raw_5, raw_6 FROM datanorm_price_extras WHERE article_number IN ($placeholders)",
                $chunk
            );
            $rows = array_merge($rows, $batch);
        }

        $grouped = [];
        foreach ($rows as $row) {
            $key = $row['article_number'];
            if (!isset($grouped[$key])) {
                $grouped[$key] = [];
            }
            $grouped[$key][] = $row;
        }

        foreach ($grouped as $articleNumber => $extraRows) {
            $result[$articleNumber] = self::calculateDatanormSurchargeFromRows($extraRows);
        }

        return $result;
    }

    private static function ensureDatanormSchema() {
        if (db()->tableExists('articles')) {
            $articleColumns = [
                'datanorm_status' => "ALTER TABLE articles ADD COLUMN datanorm_status VARCHAR(5) DEFAULT NULL",
                'datanorm_matchcode' => "ALTER TABLE articles ADD COLUMN datanorm_matchcode VARCHAR(20) DEFAULT NULL",
                'datanorm_price_unit' => "ALTER TABLE articles ADD COLUMN datanorm_price_unit DECIMAL(10,2) DEFAULT 0",
                'datanorm_pack_qty' => "ALTER TABLE articles ADD COLUMN datanorm_pack_qty DECIMAL(10,2) DEFAULT 0",
                'datanorm_group_1' => "ALTER TABLE articles ADD COLUMN datanorm_group_1 VARCHAR(50) DEFAULT NULL",
                'datanorm_group_2' => "ALTER TABLE articles ADD COLUMN datanorm_group_2 VARCHAR(50) DEFAULT NULL",
                'replacement_article_number' => "ALTER TABLE articles ADD COLUMN replacement_article_number VARCHAR(100) DEFAULT NULL",
                'discount_group' => "ALTER TABLE articles ADD COLUMN discount_group VARCHAR(50) DEFAULT NULL",
                'price_indicator' => "ALTER TABLE articles ADD COLUMN price_indicator VARCHAR(30) DEFAULT NULL",
                'min_sales_qty' => "ALTER TABLE articles ADD COLUMN min_sales_qty DECIMAL(12,3) DEFAULT NULL",
            ];
            foreach ($articleColumns as $col => $sql) {
                if (!db()->columnExists('articles', $col)) {
                    db()->query($sql);
                }
            }
        }

        db()->query("CREATE TABLE IF NOT EXISTS datanorm_price_extras (
            id INT AUTO_INCREMENT PRIMARY KEY,
            article_number VARCHAR(100) NOT NULL,
            status VARCHAR(5) DEFAULT NULL,
            extra_type VARCHAR(20) DEFAULT NULL,
            raw_1 VARCHAR(100) DEFAULT NULL,
            raw_2 VARCHAR(100) DEFAULT NULL,
            raw_3 VARCHAR(100) DEFAULT NULL,
            raw_4 VARCHAR(100) DEFAULT NULL,
            raw_5 VARCHAR(100) DEFAULT NULL,
            raw_6 VARCHAR(100) DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_article_number (article_number)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        db()->query("CREATE TABLE IF NOT EXISTS datanorm_replacements (
            id INT AUTO_INCREMENT PRIMARY KEY,
            old_article_number VARCHAR(100) NOT NULL,
            new_article_number VARCHAR(100) NOT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_old_article (old_article_number),
            INDEX idx_new_article (new_article_number)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        db()->query("CREATE TABLE IF NOT EXISTS datanorm_import_runs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            header_line TEXT,
            source_filename VARCHAR(255) DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        if (db()->tableExists('articles') && !db()->columnExists('articles', 'is_set_article')) {
            db()->query("ALTER TABLE articles ADD COLUMN is_set_article TINYINT(1) NOT NULL DEFAULT 0");
        }

        db()->query("CREATE TABLE IF NOT EXISTS datanorm_warengruppen (
            code VARCHAR(32) NOT NULL,
            name VARCHAR(500) NOT NULL,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (code),
            INDEX idx_wg_name (name(191))
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        db()->query("CREATE TABLE IF NOT EXISTS datanorm_set_components (
            id INT AUTO_INCREMENT PRIMARY KEY,
            set_article_number VARCHAR(100) NOT NULL,
            line_no INT NOT NULL,
            quantity DECIMAL(16,6) NOT NULL DEFAULT 1,
            component_article_number VARCHAR(100) NOT NULL,
            line_label VARCHAR(500) DEFAULT NULL,
            source_file VARCHAR(255) DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_set_line (set_article_number, line_no),
            INDEX idx_set (set_article_number),
            INDEX idx_comp (component_article_number)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    private static function getDatanormJobDir() {
        $dir = __DIR__ . '/../../uploads/datanorm_jobs';
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        return $dir;
    }

    public static function createDatanormImportJob($tmpPath, $originalName, $options = []) {
        self::ensureDatanormSchema();
        $dir = self::getDatanormJobDir();
        $token = 'job_' . date('Ymd_His') . '_' . bin2hex(random_bytes(6));
        $targetPath = $dir . '/' . $token . '.dat';
        $statePath = $dir . '/' . $token . '.json';

        if (!@move_uploaded_file($tmpPath, $targetPath)) {
            if (!@copy($tmpPath, $targetPath)) {
                throw new Exception('DATANORM-Datei konnte nicht für den Hintergrundimport gespeichert werden.');
            }
        }

        $state = [
            'token' => $token,
            'file' => $targetPath,
            'filename' => $originalName,
            'offset' => 0,
            'filesize' => filesize($targetPath),
            'header_captured' => false,
            'current_article_number' => null,
            'options' => self::normalizeDatanormImportJobOptions($options),
            'stats' => [
                'created' => 0,
                'updated' => 0,
                'skipped' => 0,
                'errors' => 0,
                'replacements' => 0,
                'extras' => 0,
            ],
            'started_at' => date('c'),
            'updated_at' => date('c'),
            'finished' => false,
            'error' => null
        ];

        file_put_contents($statePath, json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        return $token;
    }

    /**
     * Optionen für DATANORM-Jobs (inkl. verpflichtender Lieferanten-Zuordnung für A-Sätze).
     *
     * @param array $options
     * @return array
     * @throws Exception
     */
    private static function normalizeDatanormImportJobOptions($options) {
        $supplierId = isset($options['supplier_id']) ? (int)$options['supplier_id'] : 0;
        if ($supplierId <= 0) {
            throw new Exception('Bitte einen Lieferanten auswählen, dem die importierten Artikel zugeordnet werden sollen.');
        }
        $sup = db()->fetchOne('SELECT id FROM suppliers WHERE id = ?', [$supplierId]);
        if (!$sup) {
            throw new Exception('Der gewählte Lieferant existiert nicht.');
        }
        return [
            'delimiter' => $options['delimiter'] ?? ';',
            'update_existing' => !empty($options['update_existing']),
            'default_tax_rate' => isset($options['default_tax_rate']) ? floatval($options['default_tax_rate']) : 20.0,
            'default_unit' => $options['default_unit'] ?? 'Stk',
            'batch_size' => isset($options['batch_size']) ? max(100, intval($options['batch_size'])) : 400,
            'supplier_id' => $supplierId,
        ];
    }

    public static function createDatanormImportJobFromPath($sourcePath, $options = []) {
        $sourcePath = trim((string)$sourcePath);
        if ($sourcePath === '' || !file_exists($sourcePath) || !is_readable($sourcePath)) {
            throw new Exception('Server-Dateipfad ist ungültig oder nicht lesbar.');
        }

        self::ensureDatanormSchema();
        $dir = self::getDatanormJobDir();
        $token = 'job_' . date('Ymd_His') . '_' . bin2hex(random_bytes(6));
        $targetPath = $dir . '/' . $token . '.dat';
        $statePath = $dir . '/' . $token . '.json';

        if (!@copy($sourcePath, $targetPath)) {
            throw new Exception('Datei konnte nicht in den Importbereich kopiert werden.');
        }

        $state = [
            'token' => $token,
            'file' => $targetPath,
            'filename' => basename($sourcePath),
            'offset' => 0,
            'filesize' => filesize($targetPath),
            'header_captured' => false,
            'current_article_number' => null,
            'options' => self::normalizeDatanormImportJobOptions($options),
            'stats' => [
                'created' => 0,
                'updated' => 0,
                'skipped' => 0,
                'errors' => 0,
                'replacements' => 0,
                'extras' => 0,
            ],
            'started_at' => date('c'),
            'updated_at' => date('c'),
            'finished' => false,
            'error' => null
        ];

        file_put_contents($statePath, json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        return $token;
    }

    private static function applyDatanormLine($line, &$state, &$stats, &$processedInBatch) {
        $opts = $state['options'];
        $delimiter = $opts['delimiter'];
        $updateExisting = !empty($opts['update_existing']);
        $defaultTaxRate = floatval($opts['default_tax_rate']);
        $defaultUnit = $opts['default_unit'];
        $supplierId = isset($opts['supplier_id']) ? (int)$opts['supplier_id'] : 0;

        $line = self::normalizeDatanormText($line);
        if ($line === '') {
            return;
        }

        if (!$state['header_captured'] && strtoupper(substr($line, 0, 1)) === 'V') {
            db()->insert('datanorm_import_runs', [
                'header_line' => $line,
                'source_filename' => $state['filename']
            ]);
            $state['header_captured'] = true;
            $processedInBatch++;
            return;
        }

        $cols = array_map([self::class, 'normalizeDatanormText'], explode($delimiter, $line));
        $recordType = strtoupper(substr($cols[0] ?? '', 0, 1));

        if ($recordType === 'A') {
            $statusFlag = strtoupper($cols[1] ?? '');
            $articleNumber = $cols[2] ?? '';
            $articleName = $cols[4] ?? '';
            $articleName2 = $cols[5] ?? '';
            $articleUnit = $cols[8] ?? $defaultUnit;
            $sellingPrice = self::parseDatanormNumber($cols[9] ?? '0') / 100;
            $group1 = self::trimOrNullDatanormField($cols[10] ?? '');
            $group2 = self::trimOrNullDatanormField($cols[11] ?? '');
            $packQty = self::parseDatanormNumber($cols[6] ?? '0');
            $priceUnit = self::parseDatanormNumber($cols[7] ?? '0');
            $matchcode = $cols[3] ?? null;
            $discountGroup = self::trimOrNullDatanormField($cols[12] ?? '');
            $priceInd = self::trimOrNullDatanormField($cols[13] ?? '');
            $minSalesQty = self::parseOptionalMinSalesQty($cols[14] ?? '');

            if ($statusFlag === 'X') {
                $oldArticle = $cols[2] ?? '';
                $newArticle = $cols[4] ?? '';
                if ($oldArticle !== '' && $newArticle !== '') {
                    $existingReplacement = db()->fetchOne("SELECT id FROM datanorm_replacements WHERE old_article_number = ?", [$oldArticle]);
                    if ($existingReplacement) {
                        db()->update('datanorm_replacements', ['new_article_number' => $newArticle], 'id = ?', [$existingReplacement['id']]);
                    } else {
                        db()->insert('datanorm_replacements', ['old_article_number' => $oldArticle, 'new_article_number' => $newArticle]);
                    }
                    db()->query("UPDATE articles SET replacement_article_number = ?, is_active = 0 WHERE article_number = ?", [$newArticle, $oldArticle]);
                    $stats['replacements']++;
                    $processedInBatch++;
                } else {
                    $stats['skipped']++;
                }
                $state['current_article_number'] = null;
                return;
            }

            if ($articleNumber === '' || $articleName === '') {
                $stats['skipped']++;
                $state['current_article_number'] = null;
                return;
            }

            $state['current_article_number'] = $articleNumber;
            $nameCombined = trim($articleName . ' ' . $articleName2);
            $row = [
                'article_number' => $articleNumber,
                'name' => $nameCombined !== '' ? $nameCombined : $articleName,
                'unit' => $articleUnit !== '' ? $articleUnit : $defaultUnit,
                'purchase_price' => $sellingPrice,
                'selling_price' => $sellingPrice,
                'cost_price' => $sellingPrice,
                'tax_rate' => $defaultTaxRate,
                'stock_quantity' => 0,
                'is_active' => 1,
                'is_service' => 0,
                'datanorm_status' => $statusFlag,
                'datanorm_matchcode' => $matchcode,
                'datanorm_price_unit' => $priceUnit,
                'datanorm_pack_qty' => $packQty,
                'datanorm_group_1' => $group1,
                'datanorm_group_2' => $group2,
                'discount_group' => $discountGroup,
                'price_indicator' => $priceInd,
                'min_sales_qty' => $minSalesQty,
            ];
            if ($supplierId > 0) {
                $row['supplier_id'] = $supplierId;
            }
            $row['category_id'] = self::resolveOrCreateArticleCategoryForHauptwarengruppe($group1);

            $existing = db()->fetchOne("SELECT id FROM articles WHERE article_number = ?", [$articleNumber]);
            if ($existing) {
                if ($updateExisting) {
                    db()->update('articles', $row, 'id = ?', [$existing['id']]);
                    $stats['updated']++;
                    $processedInBatch++;
                } else {
                    $stats['skipped']++;
                }
            } else {
                db()->insert('articles', $row);
                $stats['created']++;
                $processedInBatch++;
            }
            return;
        }

        if ($recordType === 'B') {
            $articleNumber = $cols[2] ?? ($state['current_article_number'] ?? '');
            $ean = $cols[8] ?? '';
            $supplierArticleNo = $cols[3] ?? '';
            if ($articleNumber !== '') {
                $update = [];
                if ($ean !== '') $update['barcode'] = $ean;
                if ($supplierArticleNo !== '') $update['supplier_article_number'] = $supplierArticleNo;
                if (!empty($update)) {
                    db()->update('articles', $update, 'article_number = ?', [$articleNumber]);
                    $processedInBatch++;
                }
            }
            return;
        }

        if ($recordType === 'Z') {
            $articleNumber = $cols[2] ?? ($state['current_article_number'] ?? '');
            if ($articleNumber !== '') {
                db()->insert('datanorm_price_extras', [
                    'article_number' => $articleNumber,
                    'status' => strtoupper($cols[1] ?? ''),
                    'extra_type' => $cols[5] ?? null,
                    'raw_1' => $cols[3] ?? null,
                    'raw_2' => $cols[4] ?? null,
                    'raw_3' => $cols[6] ?? null,
                    'raw_4' => $cols[7] ?? null,
                    'raw_5' => $cols[8] ?? null,
                    'raw_6' => $cols[9] ?? null,
                ]);
                $stats['extras']++;
                $processedInBatch++;
            } else {
                $stats['skipped']++;
            }
            return;
        }
    }

    public static function processDatanormImportJob($token, $maxLines = 300, $maxSeconds = 2) {
        @set_time_limit(30);
        $dir = self::getDatanormJobDir();
        $statePath = $dir . '/' . basename($token) . '.json';
        if (!file_exists($statePath)) {
            throw new Exception('Import-Job nicht gefunden.');
        }

        $state = json_decode(file_get_contents($statePath), true);
        if (!is_array($state) || empty($state['file']) || !file_exists($state['file'])) {
            throw new Exception('Import-Job ist ungueltig oder Datei fehlt.');
        }
        if (!empty($state['finished'])) {
            return $state;
        }

        $start = microtime(true);
        $lines = 0;
        $processedInBatch = 0;
        $batchSize = $state['options']['batch_size'] ?? 2000;

        $handle = fopen($state['file'], 'r');
        if (!$handle) {
            throw new Exception('Import-Datei konnte nicht gelesen werden.');
        }
        fseek($handle, intval($state['offset'] ?? 0));

        $pdo = db()->getConnection();
        $pdo->beginTransaction();
        try {
            while (($line = fgets($handle)) !== false) {
                self::applyDatanormLine($line, $state, $state['stats'], $processedInBatch);
                $lines++;

                if ($processedInBatch >= $batchSize) {
                    $pdo->commit();
                    $pdo->beginTransaction();
                    $processedInBatch = 0;
                }

                if ($lines >= $maxLines || (microtime(true) - $start) >= $maxSeconds) {
                    break;
                }
            }

            $state['offset'] = ftell($handle);
            if (feof($handle)) {
                $state['finished'] = true;
            }

            if ($pdo->inTransaction()) {
                $pdo->commit();
            }
            fclose($handle);
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            fclose($handle);
            $state['error'] = $e->getMessage();
            $state['finished'] = true;
        }

        $state['updated_at'] = date('c');
        $state['progress'] = ($state['filesize'] ?? 0) > 0 ? min(100, round((($state['offset'] ?? 0) / $state['filesize']) * 100, 2)) : 0;
        file_put_contents($statePath, json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        return $state;
    }

    /**
     * DATANORM-Import (Basis-Import für Artikelstamm)
     * Unterstützt typische DATANORM-Zeilen (A/P) mit ; als Trennzeichen.
     */
    public static function importDatanorm($filePath, $options = []) {
        @set_time_limit(0);
        @ini_set('memory_limit', '1024M');

        if (!file_exists($filePath)) {
            throw new Exception('Importdatei nicht gefunden.');
        }

        $options = self::normalizeDatanormImportJobOptions($options);
        $delimiter = $options['delimiter'];
        $updateExisting = !empty($options['update_existing']);
        $defaultTaxRate = floatval($options['default_tax_rate']);
        $defaultUnit = $options['default_unit'];
        $supplierId = (int)$options['supplier_id'];

        self::ensureDatanormSchema();

        $handle = fopen($filePath, 'r');
        if (!$handle) {
            throw new Exception('Datei konnte nicht geöffnet werden.');
        }

        $stats = [
            'created' => 0,
            'updated' => 0,
            'skipped' => 0,
            'errors' => 0,
            'replacements' => 0,
            'extras' => 0
        ];

        $currentArticleNumber = null;
        $pdo = db()->getConnection();
        $batchSize = isset($options['batch_size']) ? max(500, intval($options['batch_size'])) : 5000;
        $processedInBatch = 0;
        $pdo->beginTransaction();
        try {
            $headerCaptured = false;
            while (($line = fgets($handle)) !== false) {
                $line = self::normalizeDatanormText($line);
                if ($line === '') {
                    continue;
                }

                if (!$headerCaptured && strtoupper(substr($line, 0, 1)) === 'V') {
                    db()->insert('datanorm_import_runs', [
                        'header_line' => $line,
                        'source_filename' => basename($filePath)
                    ]);
                    $processedInBatch++;
                    $headerCaptured = true;
                    continue;
                }

                $cols = array_map([self::class, 'normalizeDatanormText'], explode($delimiter, $line));
                $recordType = strtoupper(substr($cols[0] ?? '', 0, 1));

                // A-Satz: Stammdaten (Spalten 0ff: 2=Artikelnr., 3=Matchcode, 10/11=Warengruppen, 12–14=Rabattgruppe/Preiskennzeichen/Min.-Verk.-Menge je nach Lieferant)
                if ($recordType === 'A') {
                    $statusFlag = strtoupper($cols[1] ?? '');
                    $articleNumber = $cols[2] ?? '';
                    $articleName = $cols[4] ?? '';
                    $articleName2 = $cols[5] ?? '';
                    $articleUnit = $cols[8] ?? $defaultUnit;
                    $sellingPrice = self::parseDatanormNumber($cols[9] ?? '0') / 100;
                    $group1 = self::trimOrNullDatanormField($cols[10] ?? '');
                    $group2 = self::trimOrNullDatanormField($cols[11] ?? '');
                    $packQty = self::parseDatanormNumber($cols[6] ?? '0');
                    $priceUnit = self::parseDatanormNumber($cols[7] ?? '0');
                    $matchcode = $cols[3] ?? null;
                    $discountGroup = self::trimOrNullDatanormField($cols[12] ?? '');
                    $priceInd = self::trimOrNullDatanormField($cols[13] ?? '');
                    $minSalesQty = self::parseOptionalMinSalesQty($cols[14] ?? '');

                    // A;X = Ersatzartikel-Mapping
                    if ($statusFlag === 'X') {
                        $oldArticle = $cols[2] ?? '';
                        $newArticle = $cols[4] ?? '';
                        if ($oldArticle !== '' && $newArticle !== '') {
                            $existingReplacement = db()->fetchOne("SELECT id FROM datanorm_replacements WHERE old_article_number = ?", [$oldArticle]);
                            if ($existingReplacement) {
                                db()->update('datanorm_replacements', ['new_article_number' => $newArticle], 'id = ?', [$existingReplacement['id']]);
                            } else {
                                db()->insert('datanorm_replacements', ['old_article_number' => $oldArticle, 'new_article_number' => $newArticle]);
                            }
                            db()->query("UPDATE articles SET replacement_article_number = ?, is_active = 0 WHERE article_number = ?", [$newArticle, $oldArticle]);
                            $stats['replacements']++;
                            $processedInBatch++;
                        } else {
                            $stats['skipped']++;
                        }
                        $currentArticleNumber = null;
                        continue;
                    }

                    if ($articleNumber === '' || $articleName === '') {
                        $stats['skipped']++;
                        $currentArticleNumber = null;
                        continue;
                    }

                    $currentArticleNumber = $articleNumber;
                    $nameCombined = trim($articleName . ' ' . $articleName2);
                    $row = [
                        'article_number' => $articleNumber,
                        'name' => $nameCombined !== '' ? $nameCombined : $articleName,
                        'unit' => $articleUnit !== '' ? $articleUnit : $defaultUnit,
                        'purchase_price' => $sellingPrice,
                        'selling_price' => $sellingPrice,
                        'cost_price' => $sellingPrice,
                        'tax_rate' => $defaultTaxRate,
                        'stock_quantity' => 0,
                        'is_active' => 1,
                        'is_service' => 0,
                        'datanorm_status' => $statusFlag,
                        'datanorm_matchcode' => $matchcode,
                        'datanorm_price_unit' => $priceUnit,
                        'datanorm_pack_qty' => $packQty,
                        'datanorm_group_1' => $group1,
                        'datanorm_group_2' => $group2,
                        'discount_group' => $discountGroup,
                        'price_indicator' => $priceInd,
                        'min_sales_qty' => $minSalesQty,
                    ];
                    if ($supplierId > 0) {
                        $row['supplier_id'] = $supplierId;
                    }
                    $row['category_id'] = self::resolveOrCreateArticleCategoryForHauptwarengruppe($group1);

                    $existing = db()->fetchOne("SELECT id FROM articles WHERE article_number = ?", [$articleNumber]);

                    if ($existing) {
                        if ($updateExisting) {
                            db()->update('articles', $row, 'id = ?', [$existing['id']]);
                            $stats['updated']++;
                            $processedInBatch++;
                        } else {
                            $stats['skipped']++;
                        }
                    } else {
                        db()->insert('articles', $row);
                        $stats['created']++;
                        $processedInBatch++;
                    }
                    continue;
                }

                // B-Satz: Zusatzinfos (EAN/GTIN, ggf. Lieferantenartikelnummer)
                if ($recordType === 'B') {
                    $articleNumber = $cols[2] ?? ($currentArticleNumber ?? '');
                    $ean = $cols[8] ?? '';
                    $supplierArticleNo = $cols[3] ?? '';
                    if ($articleNumber !== '') {
                        $update = [];
                        if ($ean !== '') {
                            $update['barcode'] = $ean;
                        }
                        if ($supplierArticleNo !== '') {
                            $update['supplier_article_number'] = $supplierArticleNo;
                        }
                        if (!empty($update)) {
                            db()->update('articles', $update, 'article_number = ?', [$articleNumber]);
                            $processedInBatch++;
                        }
                    }
                    continue;
                }

                // Z-Satz: Zuschläge / Rohstoffkennwerte / Zusatzpreise -> separat speichern
                if ($recordType === 'Z') {
                    $articleNumber = $cols[2] ?? ($currentArticleNumber ?? '');
                    if ($articleNumber !== '') {
                        db()->insert('datanorm_price_extras', [
                            'article_number' => $articleNumber,
                            'status' => strtoupper($cols[1] ?? ''),
                            'extra_type' => $cols[5] ?? null,
                            'raw_1' => $cols[3] ?? null,
                            'raw_2' => $cols[4] ?? null,
                            'raw_3' => $cols[6] ?? null,
                            'raw_4' => $cols[7] ?? null,
                            'raw_5' => $cols[8] ?? null,
                            'raw_6' => $cols[9] ?? null,
                        ]);
                        $stats['extras']++;
                        $processedInBatch++;
                    } else {
                        $stats['skipped']++;
                    }
                    continue;
                }

                if ($processedInBatch >= $batchSize) {
                    $pdo->commit();
                    $pdo->beginTransaction();
                    $processedInBatch = 0;
                }
            }

            fclose($handle);
            if ($pdo->inTransaction()) {
                $pdo->commit();
            }
        } catch (Exception $e) {
            if (is_resource($handle)) {
                fclose($handle);
            }
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        return $stats;
    }

    /**
     * Bezeichnung zu Hauptwarengruppencode (Referenz aus .WRG / Artikelkategorie mit datanorm_code).
     */
    public static function getWarengruppeName($code) {
        if ($code === null) {
            return null;
        }
        $code = trim((string) $code);
        if ($code === '') {
            return null;
        }
        if (db()->tableExists('article_categories') && db()->columnExists('article_categories', 'datanorm_code')) {
            $r = db()->fetchOne('SELECT name FROM article_categories WHERE datanorm_code = ?', [$code]);
            if (!empty($r['name'])) {
                return $r['name'];
            }
        }
        if (db()->tableExists('datanorm_warengruppen')) {
            $r = db()->fetchOne('SELECT name FROM datanorm_warengruppen WHERE code = ?', [$code]);
            return $r['name'] ?? null;
        }
        return null;
    }

    /**
     * Artikelkategorie (ID) aus DATANORM-Hauptwarengruppencode (nur Lookup, kein Anlegen).
     * Für den Artikelimport: {@see resolveOrCreateArticleCategoryForHauptwarengruppe}.
     */
    public static function resolveArticleCategoryIdFromDatanormCode($code) {
        $code = trim((string) $code);
        if ($code === '' || !db()->tableExists('article_categories') || !db()->columnExists('article_categories', 'datanorm_code')) {
            return null;
        }
        $r = db()->fetchOne('SELECT id FROM article_categories WHERE datanorm_code = ?', [$code]);
        return $r ? (int)$r['id'] : null;
    }

    /**
     * Artikelkategorie zur DATANORM-Hauptwarengruppe (A-Satz Index 10): bestehende Kategorie
     * oder aus Referenztabelle datanorm_warengruppen (z. B. nach .WRG-Import) anlegen.
     * Wird beim DATANORM-Artikelimport verwendet.
     */
    public static function resolveOrCreateArticleCategoryForHauptwarengruppe($code) {
        $code = self::trimOrNullDatanormField($code ?? '');
        if ($code === null || $code === '' || !db()->tableExists('article_categories')
            || !db()->columnExists('article_categories', 'datanorm_code')) {
            return null;
        }
        $existing = db()->fetchOne('SELECT id FROM article_categories WHERE datanorm_code = ?', [$code]);
        if ($existing) {
            return (int) $existing['id'];
        }
        if (!db()->tableExists('datanorm_warengruppen')) {
            return null;
        }
        $dw = db()->fetchOne('SELECT name FROM datanorm_warengruppen WHERE code = ?', [$code]);
        if (!$dw) {
            return null;
        }
        $name = trim((string) ($dw['name'] ?? ''));
        if ($name === '') {
            $name = $code;
        }
        try {
            $id = db()->insert('article_categories', [
                'name' => $name,
                'description' => 'DATANORM Hauptwarengruppe (Referenz, Artikelimport)',
                'datanorm_code' => $code,
                'parent_id' => null,
            ]);
            return (int) $id;
        } catch (Exception $e) {
            $msg = $e->getMessage();
            if (stripos($msg, 'Duplicate') !== false || stripos($msg, '1062') !== false || stripos($msg, 'UNIQUE') !== false) {
                $again = db()->fetchOne('SELECT id FROM article_categories WHERE datanorm_code = ?', [$code]);
                return $again ? (int) $again['id'] : null;
            }
            throw $e;
        }
    }

    /**
     * WRG S-Satz: Hauptwarengruppencode und Bezeichnung aus variablen Spaltenlayouts.
     * Üblich: S;;Code;Name (Indizes 3, 4) oder S;Code;Name (Indizes 1, 2).
     */
    private static function parseWrgSRecordCodeAndName(array $cols) {
        if (($cols[0] ?? '') !== 'S') {
            return null;
        }
        $t3 = trim($cols[3] ?? '');
        $t4 = trim($cols[4] ?? '');
        if ($t3 !== '') {
            return ['code' => $t3, 'name' => ($t4 !== '' ? $t4 : $t3)];
        }
        $t1 = trim($cols[1] ?? '');
        $t2 = trim($cols[2] ?? '');
        if ($t1 !== '') {
            return ['code' => $t1, 'name' => ($t2 !== '' ? $t2 : $t1)];
        }
        return null;
    }

    /**
     * DATANORM Warengruppen: Datei .WRG (S-Sätze: Hauptwarengruppencode → Bezeichnung)
     */
    public static function importDatanormWrg($filePath, $options = []) {
        self::ensureDatanormSchema();
        if (!is_readable($filePath)) {
            throw new Exception('WRG-Datei nicht gefunden oder nicht lesbar.');
        }
        $delimiter = $options['delimiter'] ?? ';';
        $handle = fopen($filePath, 'r');
        if (!$handle) {
            throw new Exception('WRG-Datei konnte nicht geöffnet werden.');
        }
        $stats = ['lines' => 0, 's_records' => 0, 'upserts' => 0, 'hauptwarengruppen' => 0];
        while (($line = fgets($handle)) !== false) {
            $line = self::normalizeDatanormText($line);
            if ($line === '') {
                continue;
            }
            $stats['lines']++;
            $first = strtoupper(substr($line, 0, 1));
            if ($first === 'V') {
                continue;
            }
            $cols = array_map([self::class, 'normalizeDatanormText'], explode($delimiter, $line));
            $parsed = self::parseWrgSRecordCodeAndName($cols);
            if ($parsed === null) {
                continue;
            }
            $code = $parsed['code'];
            $name = $parsed['name'];
            $stats['s_records']++;
            $stats['hauptwarengruppen']++;
            db()->query(
                'INSERT INTO datanorm_warengruppen (code, name) VALUES (?, ?) ON DUPLICATE KEY UPDATE name = VALUES(name), updated_at = CURRENT_TIMESTAMP',
                [$code, $name]
            );
            if (db()->tableExists('article_categories') && db()->columnExists('article_categories', 'datanorm_code')) {
                $catRow = db()->fetchOne('SELECT id FROM article_categories WHERE datanorm_code = ?', [$code]);
                if ($catRow) {
                    db()->update('article_categories', [
                        'name' => $name,
                    ], 'id = ?', [(int)$catRow['id']]);
                } else {
                    try {
                        db()->insert('article_categories', [
                            'name' => $name,
                            'description' => 'DATANORM Hauptwarengruppe (.WRG)',
                            'datanorm_code' => $code,
                            'parent_id' => null,
                        ]);
                    } catch (Exception $e) {
                        // z. B. UNIQUE-Kollision (paralleler Import): erneut zuordnen
                        $msg = $e->getMessage();
                        if (stripos($msg, 'Duplicate') !== false || stripos($msg, '1062') !== false || stripos($msg, 'UNIQUE') !== false) {
                            $again = db()->fetchOne('SELECT id FROM article_categories WHERE datanorm_code = ?', [$code]);
                            if ($again) {
                                db()->update('article_categories', ['name' => $name], 'id = ?', [(int) $again['id']]);
                            } else {
                                throw $e;
                            }
                        } else {
                            throw $e;
                        }
                    }
                }
            }
            $stats['upserts']++;
        }
        fclose($handle);
        return $stats;
    }

    /**
     * Set-Stücklisten: DATASETS.* mit J-Sätzen (Set-Artikel → Komponenten). Ersetzt die gespeicherte Stückliste vollständig.
     */
    public static function importDatanormSets($filePath, $options = []) {
        self::ensureDatanormSchema();
        if (!is_readable($filePath)) {
            throw new Exception('Set-Datei nicht gefunden oder nicht lesbar.');
        }
        $delimiter = $options['delimiter'] ?? ';';
        $basename = basename($filePath);
        $handle = fopen($filePath, 'r');
        if (!$handle) {
            throw new Exception('Set-Datei konnte nicht geöffnet werden.');
        }
        $stats = ['lines' => 0, 'j_records' => 0, 'rows' => 0];
        db()->beginTransaction();
        try {
            db()->query('DELETE FROM datanorm_set_components');
            while (($line = fgets($handle)) !== false) {
                $line = self::normalizeDatanormText($line);
                if ($line === '') {
                    continue;
                }
                $stats['lines']++;
                if (strtoupper(substr($line, 0, 1)) === 'V') {
                    continue;
                }
                $cols = array_map([self::class, 'normalizeDatanormText'], explode($delimiter, $line));
                if (($cols[0] ?? '') !== 'J') {
                    continue;
                }
                $setNo = trim($cols[2] ?? '');
                if ($setNo === '') {
                    continue;
                }
                $lineNo = isset($cols[3]) ? (int) $cols[3] : 0;
                $qty = self::parseDatanormNumber($cols[4] ?? '1');
                if ($qty <= 0) {
                    $qty = 1;
                }
                $lineLabel = trim($cols[7] ?? '');
                $component = trim($cols[9] ?? '');
                if ($component === '') {
                    continue;
                }
                if ($lineNo < 1) {
                    $lineNo = $stats['rows'] + 1;
                }
                $stats['j_records']++;
                db()->insert('datanorm_set_components', [
                    'set_article_number' => $setNo,
                    'line_no' => $lineNo,
                    'quantity' => $qty,
                    'component_article_number' => $component,
                    'line_label' => $lineLabel !== '' ? $lineLabel : null,
                    'source_file' => $basename,
                ]);
                $stats['rows']++;
            }
            fclose($handle);
            self::refreshSetArticleFlags();
            db()->commit();
        } catch (Exception $e) {
            if (is_resource($handle)) {
                fclose($handle);
            }
            db()->rollback();
            throw $e;
        }
        return $stats;
    }

    private static function refreshSetArticleFlags() {
        if (!db()->tableExists('articles') || !db()->columnExists('articles', 'is_set_article')) {
            return;
        }
        db()->query('UPDATE articles SET is_set_article = 0');
        try {
            db()->query(
                'UPDATE articles a
                INNER JOIN (SELECT DISTINCT set_article_number FROM datanorm_set_components) s
                ON s.set_article_number = a.article_number
                SET a.is_set_article = 1'
            );
        } catch (Exception $e) {
            error_log('refreshSetArticleFlags: ' . $e->getMessage());
        }
    }
}
