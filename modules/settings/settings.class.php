<?php
/**
 * Settings Klasse
 * CRM & ERP System
 */

require_once __DIR__ . '/../../db/database.php';

class Settings {
    private static $dataGroups = [
        'articles' => ['label' => 'Artikel & Lagerbestand', 'tables' => ['stock_movements', 'purchase_order_items', 'articles', 'article_categories']],
        'customers' => ['label' => 'Kunden', 'tables' => ['customer_notes', 'customer_contacts', 'customers']],
        'offers' => ['label' => 'Angebote', 'tables' => ['offer_items', 'offers']],
        'orders' => ['label' => 'Aufträge', 'tables' => ['order_items', 'orders']],
        'delivery_notes' => ['label' => 'Lieferscheine', 'tables' => ['delivery_note_items', 'delivery_notes']],
        'issue_slips' => ['label' => 'Ausfolgescheine', 'tables' => ['issue_slip_items', 'issue_slips', 'stock_reservations']],
        'invoices' => ['label' => 'Rechnungen & Mahnwesen', 'tables' => ['payments', 'reminders', 'invoice_items', 'credit_note_items', 'credit_notes', 'invoices']],
        'projects' => ['label' => 'Projekte & Zeiterfassung', 'tables' => ['time_tracking', 'project_tasks', 'projects']],
        'expenses' => ['label' => 'Ausgaben & ER', 'tables' => ['expenses', 'expense_categories']],
        'cashbook' => ['label' => 'Kassabuch', 'tables' => ['cashbook']],
        'suppliers' => ['label' => 'Lieferanten & Bestellungen', 'tables' => ['purchase_order_items', 'purchase_orders', 'suppliers']],
        'company' => ['label' => 'Firmendaten & Einstellungen', 'tables' => ['company_settings', 'tax_rates', 'payment_terms']],
        'maintenance' => ['label' => 'Wartung & installierte Anlagen', 'tables' => ['equipment', 'maintenance_templates', 'maintenance_reminders', 'reminder_logs', 'maintenance_service_logs']],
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
     * fensterbau = Fensterbau / Montage (Fenestria-Standard)
     * installer = klassischer Installateurbetrieb
     * tile_stone = Fliesenleger / Steinmetzbetrieb
     * pool = Poolbau / Schwimmbadtechnik
     */
    public static function getMaintenanceProfile() {
        $profile = (string) self::get('maintenance_profile', 'fensterbau');
        return in_array($profile, ['fensterbau', 'installer', 'tile_stone', 'pool'], true) ? $profile : 'fensterbau';
    }

    public static function getIndustryKey(): string
    {
        $key = trim((string) self::get('industry_key', 'general'));
        return $key !== '' ? $key : 'general';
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

    /**
     * Zweistelliges Jahr für Belegnummern (z. B. 26 statt 2026).
     */
    public static function getDocumentNumberYearToken($referenceDate = null) {
        $ts = $referenceDate ? strtotime((string) $referenceDate) : time();
        return date('y', $ts);
    }

    /**
     * Kompakte Nummer ohne Bindestriche: {Buchstabe}{Jahr}{Laufnummer}, z. B. G260001 oder P260042.
     */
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

    /**
     * Höchste laufende Nummer für Präfix und Kalenderjahr (2- und 4-stelliges Jahr in Altbeständen).
     */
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
        $types = self::getDocumentTextTypes();
        return is_array($types) && $types !== [] ? $types : [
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
        $out = [];
        foreach (array_keys(self::getDocumentLayoutTypes()) as $type) {
            $out[$type] = self::getDocumentLayoutSelection($type);
        }
        return $out;
    }

    public static function setDocumentLayoutSelection($type, $value) {
        $key = self::documentLayoutSettingKey($type);
        if ($key === null) {
            return false;
        }
        $value = trim((string) $value);
        if ($value === '' || $value === 'base') {
            self::set($key, 'base');
            return true;
        }
        if (strpos($value, 'tpl:') === 0) {
            self::set($key, $value);
            return true;
        }
        return false;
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

    /** Global: Artikel-Fotos auf Belegen (none | all | custom) */
    public static function getDocumentArticlePhotoMode(): string {
        $mode = (string) self::get('doc_article_photo_mode', 'none');
        return in_array($mode, ['none', 'all', 'custom'], true) ? $mode : 'none';
    }

    /** @return list<string> Belegtypen bei Modus custom */
    public static function getDocumentArticlePhotoDocs(): array {
        $raw = (string) self::get('doc_article_photo_docs', '');
        if ($raw === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return [];
        }
        $allowed = array_keys(self::getDocumentTextTypes());
        return array_values(array_filter($decoded, static function ($docType) use ($allowed) {
            return is_string($docType) && in_array($docType, $allowed, true);
        }));
    }

    public static function shouldPrintArticlePhotoOnDocument(string $docType): bool {
        $mode = self::getDocumentArticlePhotoMode();
        if ($mode === 'none') {
            return false;
        }
        if ($mode === 'all') {
            return true;
        }
        return in_array($docType, self::getDocumentArticlePhotoDocs(), true);
    }

    public static function saveDocumentArticlePhotoSettings(array $post): void {
        $mode = (string) ($post['doc_article_photo_mode'] ?? 'none');
        if (!in_array($mode, ['none', 'all', 'custom'], true)) {
            $mode = 'none';
        }
        self::set('doc_article_photo_mode', $mode);

        $docs = [];
        if ($mode === 'custom') {
            $allowed = array_keys(self::getDocumentTextTypes());
            $posted = $post['doc_article_photo_doc'] ?? [];
            if (is_array($posted)) {
                foreach ($allowed as $docType) {
                    if (!empty($posted[$docType])) {
                        $docs[] = $docType;
                    }
                }
            }
        }
        self::set(
            'doc_article_photo_docs',
            ($mode === 'custom' && $docs !== []) ? json_encode($docs, JSON_UNESCAPED_UNICODE) : ''
        );
    }

    public static function getDocumentArticlePhotoSummary(): string {
        $mode = self::getDocumentArticlePhotoMode();
        if ($mode === 'all') {
            return 'Alle Belege';
        }
        if ($mode === 'custom') {
            $labels = self::getDocumentTextTypes();
            $parts = [];
            foreach (self::getDocumentArticlePhotoDocs() as $slug) {
                $parts[] = $labels[$slug] ?? $slug;
            }
            return $parts !== [] ? implode(', ', $parts) : 'Keine Belegarten gewählt';
        }
        return 'Aus (in Einstellungen deaktiviert)';
    }

    /** Globaler VK-Aufschlag in % auf EK (Netto) */
    public static function getArticleVkGlobalMarkupPercent(): float
    {
        return round((float) self::get('article_vk_global_markup_percent', 0), 4);
    }

    public static function setArticleVkGlobalMarkupPercent(float $percent): void
    {
        self::set('article_vk_global_markup_percent', (string) round($percent, 4));
    }

    /**
     * Rollen, für die Module geschaltet werden können.
     *
     * @return array<string,string>
     */
    public static function getUserRoles() {
        return [
            'admin' => 'Administrator',
            'manager' => 'Chef / Leitung',
            'buero' => 'Büro / Disposition',
            'monteur' => 'Mitarbeiter Baustelle',
            'user' => 'Benutzer',
            'website_editor' => 'Website-Redakteur',
        ];
    }

    public const ROLE_FIELD_APP_ONLY_KEY = 'role_field_app_only';

    /**
     * Pro Rolle: nur Field App (Login → Field App, kein CRM-Zugriff).
     *
     * @return array<string,bool>
     */
    public static function getRoleFieldAppOnly(): array {
        $roles = array_keys(self::getUserRoles());
        $defaults = array_fill_keys($roles, false);
        $raw = (string) self::get(self::ROLE_FIELD_APP_ONLY_KEY, '');
        if ($raw === '') {
            return $defaults;
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return $defaults;
        }
        foreach ($roles as $role) {
            if (array_key_exists($role, $decoded)) {
                $defaults[$role] = (bool) $decoded[$role];
            }
        }
        return $defaults;
    }

    public static function isRoleFieldAppOnly(string $role): bool {
        $map = self::getRoleFieldAppOnly();
        return !empty($map[$role]);
    }

    public static function saveRoleFieldAppOnly(array $posted): bool {
        $roles = array_keys(self::getUserRoles());
        $normalized = [];
        foreach ($roles as $role) {
            $normalized[$role] = !empty($posted[$role]);
        }
        return self::set(self::ROLE_FIELD_APP_ONLY_KEY, json_encode($normalized, JSON_UNESCAPED_UNICODE));
    }

    /**
     * Navigations-/Funktionsmodule die pro Rolle ein-/ausblendbar sind.
     *
     * @return array<string,string>
     */
    public static function getModulePermissionCatalog() {
        $catalog = self::getBuiltinModulePermissionCatalog();
        $manager = dirname(__DIR__, 2) . '/core/Module/ModuleManager.php';
        if (is_file($manager)) {
            require_once $manager;
            return ModuleManager::mergePermissionCatalog($catalog);
        }
        return $catalog;
    }

    /**
     * Kernmodule (fest im System) – ohne Add-ons
     *
     * @return array<string, string>
     */
    public static function getBuiltinModulePermissionCatalog() {
        return [
            'dashboard' => 'Dashboard',
            'pipeline' => 'Pipeline',
            'appointments' => 'Termine',
            'customers' => 'Kundenstamm',
            'categories' => 'Artikel-Kategorien',
            'offers' => 'Angebote',
            'orders' => 'Aufträge',
            'invoices' => 'Rechnungen',
            'delivery_notes' => 'Lieferscheine',
            'issue_slips' => 'Ausfolgescheine',
            'warehouse_worker' => 'Lagerarbeiter (Mobile Scan)',
            'reminders' => 'Mahnungen',
            'expenses' => 'Ausgaben & ER',
            'payments' => 'Zahlungen',
            'cashbook' => 'Kassabuch',
            'projects' => 'Projekte',
            'field_app' => 'Field App (Monteure)',
            'maintenance' => 'Wartung',
            'trockenlegung' => 'Trockenlegung',
            'controlling' => 'Nachkalkulation',
            'reports' => 'Auswertungen',
            'articles' => 'Lager / Artikel',
            'labels' => 'Artikeletiketten',
            'pos' => 'Registrierkasse (HelloCash)',
            'mail' => 'E-Mail / Belegversand',
            'inventur' => 'Inventur',
            'preispflege' => 'Preispflege',
            'stuecklisten' => 'Stücklisten Pro',
            'mehrlager' => 'Mehrlager Pro',
            'kundenpreise' => 'Kundenpreise Pro',
            'datev' => 'BMD- & DATEV-Export',
            'chargen' => 'Chargen Pro',
            'servicevertraege' => 'Serviceverträge Pro',
            'aussendienst_pro' => 'Außendienst Pro',
            'disposition' => 'Disposition & Bestellungen',
            'assistant' => 'Helix – selbstlernende ERP-KI',
            'suppliers' => 'Lieferanten',
            'purchase_orders' => 'Bestellungen',
            'administration' => 'Verwaltung',
            'website' => 'Website / CMS',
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
            if ($role === 'monteur') {
                foreach (array_keys($modules) as $moduleKey) {
                    $defaults[$role][$moduleKey] = in_array($moduleKey, ['field_app', 'maintenance', 'trockenlegung'], true);
                }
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
     * Fehlende Modulrechte-Keys in der gespeicherten Matrix ergänzen und persistieren.
     * Verhindert, dass neue Module (z. B. Inventur) unsichtbar bleiben, weil die
     * gespeicherte module_permissions-JSON den Key noch nicht kennt / nie geseedet wurde.
     */
    public static function ensureMissingModulePermissionKeys(): void
    {
        $roles = self::getUserRoles();
        $modules = self::getModulePermissionCatalog();
        $raw = (string) self::get('module_permissions', '');
        if ($raw === '') {
            return;
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return;
        }

        $changed = false;
        foreach (array_keys($roles) as $role) {
            if (!isset($decoded[$role]) || !is_array($decoded[$role])) {
                $decoded[$role] = [];
                $changed = true;
            }
            foreach (array_keys($modules) as $moduleKey) {
                if (array_key_exists($moduleKey, $decoded[$role])) {
                    continue;
                }
                $default = true;
                if ($role === 'monteur') {
                    $default = in_array($moduleKey, ['field_app', 'maintenance', 'trockenlegung'], true);
                }
                $decoded[$role][$moduleKey] = $default;
                $changed = true;
            }
        }

        if ($changed) {
            self::saveModulePermissions($decoded);
        }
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
        db()->ensurePaymentTermsColumns();
        if (db()->columnExists('payment_terms', 'discount_days') && db()->columnExists('payment_terms', 'is_active')) {
            return db()->fetchAll("SELECT id, name, days, discount_days, discount_percent, is_default FROM payment_terms WHERE is_active = 1 ORDER BY days");
        }
        return db()->fetchAll("SELECT id, name, days, 0 AS discount_days, 0 AS discount_percent, is_default FROM payment_terms ORDER BY days");
    }

    /**
     * Zahlungsbedingung als Text formatieren
     */
    public static function formatPaymentTerm($term) {
        if (!$term) return '';

        $text = $term['days'] . ' Tage netto';
        if (!empty($term['discount_days']) && !empty($term['discount_percent'])) {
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
        db()->ensurePaymentTermsColumns();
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
        db()->ensurePaymentTermsColumns();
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
            if (!in_array($profile, ['fensterbau', 'installer', 'tile_stone', 'pool'], true)) {
                $profile = 'fensterbau';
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
        return self::normalizeDatanormTextPublic($value);
    }

    /** Öffentliche Text-Normalisierung für Patch-/CLI-Skripte. */
    public static function normalizeDatanormTextPublic($value) {
        if ($value === null) {
            return '';
        }
        $text = (string)$value;
        // Entferne DOS-EOF und andere Steuerzeichen außer Tab/CR/LF
        $text = str_replace("\x1A", '', $text);
        $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $text);

        // Fluidra/.501 oft CP850 (DOS); sonst Windows-1252/ISO-8859-1
        if (!mb_check_encoding($text, 'UTF-8')) {
            $converted = @mb_convert_encoding($text, 'UTF-8', 'CP850,Windows-1252,ISO-8859-1');
            if ($converted !== false && $converted !== '') {
                $text = $converted;
            }
        }
        return trim($text);
    }

    /** Erkennung DATANORM 4 vs 5 aus V-Kopfzeile (z. B. V;050;… oder festbreitig „04“). */
    private static function detectDatanormVersionFromHeader(string $line): int
    {
        $line = trim($line);
        if (preg_match('/^V\s*;\s*0?5/i', $line) || preg_match('/^V;050/i', $line)) {
            return 5;
        }
        if (preg_match('/^V\s*;\s*0?4/i', $line) || preg_match('/^V;040/i', $line)) {
            return 4;
        }
        // Festbreitiger DN4-Kopf: …04EUR am Ende
        if (preg_match('/^V\s/i', $line) && preg_match('/0?4\s*EUR/i', $line)) {
            return 4;
        }
        if (preg_match('/\.50[1-9]$/i', $line) || strpos($line, ';050;') !== false) {
            return 5;
        }
        return 0;
    }

    /** Heuristik am A-Satz, falls kein V-Kopf erkannt wurde. */
    private static function detectDatanormVersionFromArticleCols(array $cols): int
    {
        $unitRe = '/^(PCE|C62|STK|ST|LM|MTR|M|MTK|QM|M2|MTQ|PKT|PAR|PAAR|ROL|SET|KRT|RABA|KG|LTR|L)$/i';
        $c5 = (string) ($cols[5] ?? '');
        $c8 = (string) ($cols[8] ?? '');
        $priceAt8 = preg_replace('/[^\d]/', '', (string) ($cols[8] ?? '')) !== '';
        $priceAt9 = preg_replace('/[^\d]/', '', (string) ($cols[9] ?? '')) !== '';
        if (preg_match($unitRe, $c5) && $priceAt8 && !preg_match($unitRe, $c8)) {
            return 5;
        }
        if (preg_match($unitRe, $c8) && $priceAt9) {
            return 4;
        }
        if (count($cols) >= 20 && preg_match($unitRe, $c5)) {
            return 5;
        }
        return 4;
    }

    /**
     * UN/CEFACT- und Lieferanten-Einheiten → CRM-übliche Bezeichnungen.
     */
    private static function mapDatanormUnit(string $raw, string $default = 'Stk'): string
    {
        $key = strtoupper(trim($raw));
        if ($key === '') {
            return $default !== '' ? $default : 'Stk';
        }
        static $map = [
            'PCE' => 'Stk',
            'C62' => 'Stk',
            'STK' => 'Stk',
            'ST' => 'Stk',
            'LM' => 'lfm',
            'MTR' => 'm',
            'M' => 'm',
            'MTK' => 'm²',
            'QM' => 'm²',
            'M2' => 'm²',
            'MTQ' => 'm³',
            'PKT' => 'Pkt',
            'PAR' => 'Paar',
            'PAAR' => 'Paar',
            'ROL' => 'Rolle',
            'SET' => 'Set',
            'KRT' => 'Karton',
            'RABA' => 'Bund',
            'KG' => 'kg',
            'LTR' => 'l',
            'L' => 'l',
        ];
        return $map[$key] ?? trim($raw);
    }

    /**
     * A-Satz in einheitliche Felder zerlegen (DATANORM 4 und 5).
     *
     * @return array<string,mixed>|null
     */
    public static function parseDatanormArticleARecord(array $cols, int $version, string $defaultUnit): ?array
    {
        $statusFlag = strtoupper((string) ($cols[1] ?? ''));
        $articleNumber = trim((string) ($cols[2] ?? ''));

        if ($statusFlag === 'X') {
            // Ersatzartikel: DN4 new oft [4]; DN5 ebenfalls Kurztext-Position – [3] oder [4]
            $newArticle = trim((string) ($cols[4] ?? ''));
            if ($newArticle === '') {
                $newArticle = trim((string) ($cols[3] ?? ''));
            }
            return [
                'is_replacement' => true,
                'status' => 'X',
                'article_number' => $articleNumber,
                'replacement_article_number' => $newArticle,
            ];
        }

        if ($version === 5) {
            // A;Status;ArtNr;Name1;Name2;ME;Preisbasis;Preiskennz;Preis;Rabattgrp;WG;…;Matchcode;…
            $articleName = (string) ($cols[3] ?? '');
            $articleName2 = (string) ($cols[4] ?? '');
            $articleUnitRaw = (string) ($cols[5] ?? '');
            $packQty = self::parseDatanormNumber($cols[6] ?? '0');
            $priceInd = self::trimOrNullDatanormField($cols[7] ?? '');
            $priceCents = self::parseDatanormNumber($cols[8] ?? '0');
            $discountGroup = self::trimOrNullDatanormField($cols[9] ?? '');
            $group1 = self::trimOrNullDatanormField($cols[10] ?? '');
            $group2 = self::trimOrNullDatanormField($cols[11] ?? '');
            $matchcode = self::trimOrNullDatanormField($cols[12] ?? '');
            $minSalesQty = self::parseOptionalMinSalesQty($cols[count($cols) - 1] ?? '');
            $priceUnit = $packQty > 0 ? $packQty : 1.0;
        } else {
            // A;Status;ArtNr;Matchcode;Name1;Name2;Pack;PreisEH;ME;Preis;Rabattgrp;HWG;WG;Preiskennz;MinVk
            // (Fluidra DN4: …;STK;650;B;03;…)
            $matchcode = self::trimOrNullDatanormField($cols[3] ?? '');
            $articleName = (string) ($cols[4] ?? '');
            $articleName2 = (string) ($cols[5] ?? '');
            $packQty = self::parseDatanormNumber($cols[6] ?? '0');
            $priceUnit = self::parseDatanormNumber($cols[7] ?? '0');
            $articleUnitRaw = (string) ($cols[8] ?? '');
            $priceCents = self::parseDatanormNumber($cols[9] ?? '0');
            $discountGroup = self::trimOrNullDatanormField($cols[10] ?? '');
            $group1 = self::trimOrNullDatanormField($cols[11] ?? '');
            $group2 = self::trimOrNullDatanormField($cols[12] ?? '');
            $priceInd = self::trimOrNullDatanormField($cols[13] ?? '');
            $minSalesQty = self::parseOptionalMinSalesQty($cols[14] ?? '');
            if ($priceUnit <= 0) {
                $priceUnit = $packQty > 0 ? $packQty : 1.0;
            }
        }

        $nameCombined = trim($articleName . ' ' . $articleName2);
        if ($articleNumber === '' || ($nameCombined === '' && $articleName === '')) {
            return null;
        }

        $unitPrice = $priceCents / 100.0;
        $basis = $priceUnit > 0 ? $priceUnit : 1.0;
        if ($basis > 1) {
            $unitPrice = $unitPrice / $basis;
        }
        $unitPrice = round($unitPrice, 4);

        return [
            'is_replacement' => false,
            'status' => $statusFlag,
            'article_number' => $articleNumber,
            'name' => $nameCombined !== '' ? $nameCombined : $articleName,
            'unit' => self::mapDatanormUnit($articleUnitRaw, $defaultUnit),
            'unit_raw' => $articleUnitRaw,
            'price' => $unitPrice,
            'pack_qty' => $packQty,
            'price_unit' => $priceUnit,
            'matchcode' => $matchcode,
            'group_1' => $group1,
            'group_2' => $group2,
            'discount_group' => $discountGroup,
            'price_indicator' => $priceInd,
            'min_sales_qty' => $minSalesQty,
            'version' => $version,
        ];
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

        db()->query("CREATE TABLE IF NOT EXISTS datanorm_import_batches (
            id INT AUTO_INCREMENT PRIMARY KEY,
            token VARCHAR(80) NOT NULL,
            filename VARCHAR(255) DEFAULT NULL,
            version TINYINT NOT NULL DEFAULT 0,
            supplier_id INT DEFAULT NULL,
            status VARCHAR(32) NOT NULL DEFAULT 'parsing',
            stats_json MEDIUMTEXT NULL,
            options_json TEXT NULL,
            report_path VARCHAR(500) DEFAULT NULL,
            user_id INT DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            confirmed_at DATETIME NULL,
            undone_at DATETIME NULL,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uq_datanorm_batch_token (token),
            INDEX idx_datanorm_batch_status (status, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        db()->query("CREATE TABLE IF NOT EXISTS datanorm_import_changes (
            id BIGINT AUTO_INCREMENT PRIMARY KEY,
            batch_id INT NOT NULL,
            article_number VARCHAR(100) NOT NULL,
            action VARCHAR(20) NOT NULL,
            before_json MEDIUMTEXT NULL,
            after_json MEDIUMTEXT NULL,
            article_id INT DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_dn_chg_batch (batch_id),
            INDEX idx_dn_chg_article (batch_id, article_number),
            INDEX idx_dn_chg_action (batch_id, action)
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

        if (!@move_uploaded_file($tmpPath, $targetPath)) {
            if (!@copy($tmpPath, $targetPath)) {
                throw new Exception('DATANORM-Datei konnte nicht für den Hintergrundimport gespeichert werden.');
            }
        }

        return self::initializeDatanormImportJob($token, $targetPath, $originalName, $options);
    }

    private static function initializeDatanormImportJob($token, $targetPath, $originalName, $options = []) {
        $dir = self::getDatanormJobDir();
        $statePath = $dir . '/' . $token . '.json';
        $opts = self::normalizeDatanormImportJobOptions($options);
        $requireConfirm = !empty($opts['require_confirm']);
        $phase = $requireConfirm ? 'parse' : 'apply';
        $userId = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;

        $batchId = (int) db()->insert('datanorm_import_batches', [
            'token' => $token,
            'filename' => $originalName,
            'version' => self::guessDatanormVersionFromFilename($originalName),
            'supplier_id' => (int)$opts['supplier_id'],
            'status' => 'parsing',
            'stats_json' => json_encode(self::emptyDatanormStats(), JSON_UNESCAPED_UNICODE),
            'options_json' => json_encode($opts, JSON_UNESCAPED_UNICODE),
            'user_id' => $userId > 0 ? $userId : null,
        ]);

        $state = [
            'token' => $token,
            'batch_id' => $batchId,
            'file' => $targetPath,
            'filename' => $originalName,
            'offset' => 0,
            'filesize' => @filesize($targetPath),
            'header_captured' => false,
            'datanorm_version' => self::guessDatanormVersionFromFilename($originalName),
            'current_article_number' => null,
            'phase' => $phase,
            'cancelled' => false,
            'options' => $opts,
            'stats' => self::emptyDatanormStats(),
            'started_at' => date('c'),
            'updated_at' => date('c'),
            'finished' => false,
            'error' => null,
            'report_path' => null,
            'report_csv_path' => null,
        ];

        file_put_contents($statePath, json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        return $token;
    }

    private static function emptyDatanormStats() {
        return [
            'created' => 0,
            'updated' => 0,
            'skipped' => 0,
            'errors' => 0,
            'replacements' => 0,
            'extras' => 0,
            'would_create' => 0,
            'would_update' => 0,
            'barcodes' => 0,
        ];
    }

    private static function guessDatanormVersionFromFilename(string $filename): int
    {
        if (preg_match('/\.50[1-9]$/i', $filename)) {
            return 5;
        }
        if (preg_match('/\.00[1-9]$/i', $filename)) {
            return 4;
        }
        return 0;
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
            // Standard: Vorschau + Bestätigung; Power-User kann Sofortübernahme aktivieren
            'require_confirm' => !array_key_exists('require_confirm', $options) ? true : !empty($options['require_confirm']),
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

        if (!@copy($sourcePath, $targetPath)) {
            throw new Exception('Datei konnte nicht in den Importbereich kopiert werden.');
        }

        return self::initializeDatanormImportJob($token, $targetPath, basename($sourcePath), $options);
    }

    private static function isDatanormPreviewPhase(array $state): bool {
        return ($state['phase'] ?? 'apply') === 'parse';
    }

    private static function datanormArticleSnapshotColumns(): array {
        return [
            'id', 'article_number', 'name', 'unit', 'purchase_price', 'selling_price', 'cost_price',
            'tax_rate', 'stock_quantity', 'is_active', 'is_service', 'datanorm_status', 'datanorm_matchcode',
            'datanorm_price_unit', 'datanorm_pack_qty', 'datanorm_group_1', 'datanorm_group_2',
            'discount_group', 'price_indicator', 'min_sales_qty', 'supplier_id', 'category_id',
            'barcode', 'supplier_article_number', 'replacement_article_number',
        ];
    }

    private static function snapshotDatanormArticleRow(?array $row): ?array {
        if (!$row) {
            return null;
        }
        $out = [];
        foreach (self::datanormArticleSnapshotColumns() as $col) {
            if (array_key_exists($col, $row)) {
                $out[$col] = $row[$col];
            }
        }
        return $out;
    }

    private static function insertDatanormImportChange($batchId, $articleNumber, $action, $after = null, $before = null, $articleId = null) {
        if ($batchId <= 0) {
            return;
        }
        db()->insert('datanorm_import_changes', [
            'batch_id' => (int)$batchId,
            'article_number' => (string)$articleNumber,
            'action' => (string)$action,
            'before_json' => $before === null ? null : json_encode($before, JSON_UNESCAPED_UNICODE),
            'after_json' => $after === null ? null : json_encode($after, JSON_UNESCAPED_UNICODE),
            'article_id' => $articleId !== null ? (int)$articleId : null,
        ]);
    }

    private static function mergeDatanormPreviewPatch($batchId, $articleNumber, array $patch) {
        if ($batchId <= 0 || $articleNumber === '' || empty($patch)) {
            return false;
        }
        $existing = db()->fetchOne(
            "SELECT id, after_json FROM datanorm_import_changes
             WHERE batch_id = ? AND article_number = ? AND action IN ('create','update')
             ORDER BY id DESC LIMIT 1",
            [$batchId, $articleNumber]
        );
        if (!$existing) {
            return false;
        }
        $after = json_decode($existing['after_json'] ?? '{}', true);
        if (!is_array($after)) {
            $after = [];
        }
        foreach ($patch as $k => $v) {
            $after[$k] = $v;
        }
        db()->update('datanorm_import_changes', [
            'after_json' => json_encode($after, JSON_UNESCAPED_UNICODE),
        ], 'id = ?', [$existing['id']]);
        return true;
    }

    private static function buildDatanormArticleRowFromParsed(array $parsed, array $opts): array {
        $sellingPrice = (float) $parsed['price'];
        $supplierId = isset($opts['supplier_id']) ? (int)$opts['supplier_id'] : 0;
        $defaultTaxRate = floatval($opts['default_tax_rate'] ?? 20);
        $row = [
            'article_number' => (string) $parsed['article_number'],
            'name' => (string) $parsed['name'],
            'unit' => (string) $parsed['unit'],
            'purchase_price' => $sellingPrice,
            'selling_price' => $sellingPrice,
            'cost_price' => $sellingPrice,
            'tax_rate' => $defaultTaxRate,
            'stock_quantity' => 0,
            'is_active' => 1,
            'is_service' => 0,
            'datanorm_status' => (string) ($parsed['status'] ?? ''),
            'datanorm_matchcode' => $parsed['matchcode'],
            'datanorm_price_unit' => (float) ($parsed['price_unit'] ?? 0),
            'datanorm_pack_qty' => (float) ($parsed['pack_qty'] ?? 0),
            'datanorm_group_1' => $parsed['group_1'],
            'datanorm_group_2' => $parsed['group_2'],
            'discount_group' => $parsed['discount_group'],
            'price_indicator' => $parsed['price_indicator'],
            'min_sales_qty' => $parsed['min_sales_qty'],
        ];
        if ($supplierId > 0) {
            $row['supplier_id'] = $supplierId;
        }
        return $row;
    }

    private static function applyDatanormLine($line, &$state, &$stats, &$processedInBatch) {
        $opts = $state['options'];
        $delimiter = $opts['delimiter'];
        $updateExisting = !empty($opts['update_existing']);
        $defaultUnit = $opts['default_unit'] ?? 'Stk';
        $preview = self::isDatanormPreviewPhase($state);
        $batchId = (int)($state['batch_id'] ?? 0);

        $line = self::normalizeDatanormText($line);
        if ($line === '') {
            return;
        }

        if (!$state['header_captured'] && strtoupper(substr($line, 0, 1)) === 'V') {
            db()->insert('datanorm_import_runs', [
                'header_line' => $line,
                'source_filename' => $state['filename']
            ]);
            $fromHeader = self::detectDatanormVersionFromHeader($line);
            if ($fromHeader > 0) {
                $state['datanorm_version'] = $fromHeader;
            } elseif (empty($state['datanorm_version'])) {
                $state['datanorm_version'] = self::guessDatanormVersionFromFilename((string) ($state['filename'] ?? ''));
            }
            $state['header_captured'] = true;
            $processedInBatch++;
            return;
        }

        $cols = array_map([self::class, 'normalizeDatanormText'], explode($delimiter, $line));
        $recordType = strtoupper(substr($cols[0] ?? '', 0, 1));

        if ($recordType === 'A') {
            $version = (int) ($state['datanorm_version'] ?? 0);
            if ($version !== 4 && $version !== 5) {
                $version = self::detectDatanormVersionFromArticleCols($cols);
                $state['datanorm_version'] = $version;
            }

            $parsed = self::parseDatanormArticleARecord($cols, $version, $defaultUnit);
            if ($parsed === null) {
                $stats['skipped']++;
                $state['current_article_number'] = null;
                return;
            }

            if (!empty($parsed['is_replacement'])) {
                $oldArticle = (string) ($parsed['article_number'] ?? '');
                $newArticle = (string) ($parsed['replacement_article_number'] ?? '');
                if ($oldArticle !== '' && $newArticle !== '') {
                    $after = [
                        'old_article_number' => $oldArticle,
                        'new_article_number' => $newArticle,
                    ];
                    if ($preview) {
                        self::insertDatanormImportChange($batchId, $oldArticle, 'replace', $after);
                        $stats['replacements']++;
                        $processedInBatch++;
                    } else {
                        $existingArt = db()->fetchOne('SELECT * FROM articles WHERE article_number = ?', [$oldArticle]);
                        self::insertDatanormImportChange(
                            $batchId,
                            $oldArticle,
                            'replace',
                            $after,
                            self::snapshotDatanormArticleRow($existingArt),
                            $existingArt['id'] ?? null
                        );
                        $existingReplacement = db()->fetchOne("SELECT id FROM datanorm_replacements WHERE old_article_number = ?", [$oldArticle]);
                        if ($existingReplacement) {
                            db()->update('datanorm_replacements', ['new_article_number' => $newArticle], 'id = ?', [$existingReplacement['id']]);
                        } else {
                            db()->insert('datanorm_replacements', ['old_article_number' => $oldArticle, 'new_article_number' => $newArticle]);
                        }
                        db()->query("UPDATE articles SET replacement_article_number = ?, is_active = 0 WHERE article_number = ?", [$newArticle, $oldArticle]);
                        $stats['replacements']++;
                        $processedInBatch++;
                    }
                } else {
                    $stats['skipped']++;
                }
                $state['current_article_number'] = null;
                return;
            }

            $articleNumber = (string) $parsed['article_number'];
            $state['current_article_number'] = $articleNumber;
            $row = self::buildDatanormArticleRowFromParsed($parsed, $opts);

            $existing = db()->fetchOne("SELECT * FROM articles WHERE article_number = ?", [$articleNumber]);
            if ($existing) {
                if ($updateExisting) {
                    if ($preview) {
                        $row['category_id'] = self::resolveArticleCategoryIdFromDatanormCode($parsed['group_1']);
                        self::insertDatanormImportChange($batchId, $articleNumber, 'update', $row, null, (int)$existing['id']);
                        $stats['updated']++;
                        $stats['would_update'] = ($stats['would_update'] ?? 0) + 1;
                        $processedInBatch++;
                    } else {
                        $row['category_id'] = self::resolveOrCreateArticleCategoryForHauptwarengruppe($parsed['group_1']);
                        self::insertDatanormImportChange(
                            $batchId,
                            $articleNumber,
                            'update',
                            $row,
                            self::snapshotDatanormArticleRow($existing),
                            (int)$existing['id']
                        );
                        db()->update('articles', $row, 'id = ?', [$existing['id']]);
                        $stats['updated']++;
                        $processedInBatch++;
                    }
                } else {
                    if ($preview) {
                        self::insertDatanormImportChange($batchId, $articleNumber, 'skip', $row, null, (int)$existing['id']);
                    }
                    $stats['skipped']++;
                }
            } else {
                if ($preview) {
                    $row['category_id'] = self::resolveArticleCategoryIdFromDatanormCode($parsed['group_1']);
                    self::insertDatanormImportChange($batchId, $articleNumber, 'create', $row);
                    $stats['created']++;
                    $stats['would_create'] = ($stats['would_create'] ?? 0) + 1;
                    $processedInBatch++;
                } else {
                    $row['category_id'] = self::resolveOrCreateArticleCategoryForHauptwarengruppe($parsed['group_1']);
                    $newId = db()->insert('articles', $row);
                    self::insertDatanormImportChange($batchId, $articleNumber, 'create', $row, null, (int)$newId);
                    $stats['created']++;
                    $processedInBatch++;
                }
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
                    if ($preview) {
                        if (!self::mergeDatanormPreviewPatch($batchId, $articleNumber, $update)) {
                            self::insertDatanormImportChange($batchId, $articleNumber, 'update', $update);
                        }
                        $stats['barcodes'] = ($stats['barcodes'] ?? 0) + 1;
                        $processedInBatch++;
                    } else {
                        $existingArt = db()->fetchOne('SELECT * FROM articles WHERE article_number = ?', [$articleNumber]);
                        if ($existingArt) {
                            self::insertDatanormImportChange(
                                $batchId,
                                $articleNumber,
                                'update',
                                $update,
                                self::snapshotDatanormArticleRow($existingArt),
                                (int)$existingArt['id']
                            );
                            db()->update('articles', $update, 'article_number = ?', [$articleNumber]);
                            $stats['barcodes'] = ($stats['barcodes'] ?? 0) + 1;
                            $processedInBatch++;
                        }
                    }
                }
            }
            return;
        }

        if ($recordType === 'Z') {
            $articleNumber = $cols[2] ?? ($state['current_article_number'] ?? '');
            if ($articleNumber !== '') {
                $extra = [
                    'article_number' => $articleNumber,
                    'status' => strtoupper($cols[1] ?? ''),
                    'extra_type' => $cols[5] ?? null,
                    'raw_1' => $cols[3] ?? null,
                    'raw_2' => $cols[4] ?? null,
                    'raw_3' => $cols[6] ?? null,
                    'raw_4' => $cols[7] ?? null,
                    'raw_5' => $cols[8] ?? null,
                    'raw_6' => $cols[9] ?? null,
                ];
                if ($preview) {
                    self::insertDatanormImportChange($batchId, $articleNumber, 'extra', $extra);
                    $stats['extras']++;
                    $processedInBatch++;
                } else {
                    db()->insert('datanorm_price_extras', $extra);
                    self::insertDatanormImportChange($batchId, $articleNumber, 'extra', $extra);
                    $stats['extras']++;
                    $processedInBatch++;
                }
            } else {
                $stats['skipped']++;
            }
            return;
        }
    }

    private static function loadDatanormJobState($token) {
        $dir = self::getDatanormJobDir();
        $statePath = $dir . '/' . basename($token) . '.json';
        if (!file_exists($statePath)) {
            throw new Exception('Import-Job nicht gefunden.');
        }
        $state = json_decode(file_get_contents($statePath), true);
        if (!is_array($state)) {
            throw new Exception('Import-Job ist ungueltig.');
        }
        $state['_state_path'] = $statePath;
        return $state;
    }

    private static function saveDatanormJobState(array $state) {
        $statePath = $state['_state_path'] ?? (self::getDatanormJobDir() . '/' . basename($state['token'] ?? '') . '.json');
        unset($state['_state_path']);
        $state['updated_at'] = date('c');
        $state['progress'] = ($state['filesize'] ?? 0) > 0
            ? min(100, round((($state['offset'] ?? 0) / $state['filesize']) * 100, 2))
            : 0;
        file_put_contents($statePath, json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        return $state;
    }

    private static function syncDatanormBatchFromState(array $state, $status = null) {
        $batchId = (int)($state['batch_id'] ?? 0);
        if ($batchId <= 0) {
            return;
        }
        $data = [
            'version' => (int)($state['datanorm_version'] ?? 0),
            'stats_json' => json_encode($state['stats'] ?? [], JSON_UNESCAPED_UNICODE),
            'report_path' => $state['report_path'] ?? null,
        ];
        if ($status !== null) {
            $data['status'] = $status;
        }
        db()->update('datanorm_import_batches', $data, 'id = ?', [$batchId]);
    }

    public static function getDatanormImportJobState($token) {
        $state = self::loadDatanormJobState($token);
        unset($state['_state_path']);
        return $state;
    }

    public static function cancelDatanormImportJob($token) {
        $state = self::loadDatanormJobState($token);
        $state['cancelled'] = true;
        if (($state['phase'] ?? '') === 'awaiting_confirm') {
            return self::discardDatanormImportJob($token);
        }
        self::saveDatanormJobState($state);
        return $state;
    }

    public static function discardDatanormImportJob($token) {
        $state = self::loadDatanormJobState($token);
        $batchId = (int)($state['batch_id'] ?? 0);
        if ($batchId > 0) {
            db()->query('DELETE FROM datanorm_import_changes WHERE batch_id = ?', [$batchId]);
            db()->update('datanorm_import_batches', ['status' => 'cancelled'], 'id = ?', [$batchId]);
        }
        $state['cancelled'] = true;
        $state['finished'] = true;
        $state['phase'] = 'cancelled';
        $state['error'] = null;
        return self::saveDatanormJobState($state);
    }

    public static function processDatanormImportJob($token, $maxLines = 300, $maxSeconds = 2) {
        @set_time_limit(30);
        $state = self::loadDatanormJobState($token);
        if (empty($state['file']) || !file_exists($state['file'])) {
            throw new Exception('Import-Job ist ungueltig oder Datei fehlt.');
        }
        if (!empty($state['finished'])) {
            unset($state['_state_path']);
            return $state;
        }

        // Cancel-Flag aus Datei neu laden (UI kann parallel cancel setzen)
        $fresh = json_decode(file_get_contents($state['_state_path']), true);
        if (!empty($fresh['cancelled'])) {
            $state['cancelled'] = true;
            $state['finished'] = true;
            $state['phase'] = 'cancelled';
            self::syncDatanormBatchFromState($state, 'cancelled');
            if (!empty($state['batch_id'])) {
                db()->query('DELETE FROM datanorm_import_changes WHERE batch_id = ?', [(int)$state['batch_id']]);
            }
            return self::saveDatanormJobState($state);
        }

        $phase = $state['phase'] ?? 'apply';
        if ($phase === 'awaiting_confirm' || $phase === 'completed' || $phase === 'cancelled' || $phase === 'undone') {
            $state['finished'] = true;
            return self::saveDatanormJobState($state);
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
                $freshCancel = json_decode(@file_get_contents($state['_state_path']), true);
                if (!empty($freshCancel['cancelled'])) {
                    $state['cancelled'] = true;
                    break;
                }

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
            $eof = feof($handle);

            if ($pdo->inTransaction()) {
                $pdo->commit();
            }
            fclose($handle);

            if (!empty($state['cancelled'])) {
                $state['finished'] = true;
                $state['phase'] = 'cancelled';
                if (!empty($state['batch_id'])) {
                    db()->query('DELETE FROM datanorm_import_changes WHERE batch_id = ?', [(int)$state['batch_id']]);
                }
                self::syncDatanormBatchFromState($state, 'cancelled');
            } elseif ($eof) {
                if (($state['phase'] ?? 'apply') === 'parse') {
                    $state['phase'] = 'awaiting_confirm';
                    $state['finished'] = true;
                    $paths = self::generateDatanormImportReport($state, false);
                    $state['report_path'] = $paths['html'] ?? null;
                    $state['report_csv_path'] = $paths['csv'] ?? null;
                    $state['report_pdf_path'] = $paths['pdf'] ?? null;
                    self::syncDatanormBatchFromState($state, 'awaiting_confirm');
                } else {
                    $state['finished'] = true;
                    $state['phase'] = 'completed';
                    $paths = self::generateDatanormImportReport($state, true);
                    $state['report_path'] = $paths['html'] ?? null;
                    $state['report_csv_path'] = $paths['csv'] ?? null;
                    $state['report_pdf_path'] = $paths['pdf'] ?? null;
                    db()->update('datanorm_import_batches', [
                        'status' => 'completed',
                        'confirmed_at' => date('Y-m-d H:i:s'),
                        'stats_json' => json_encode($state['stats'] ?? [], JSON_UNESCAPED_UNICODE),
                        'report_path' => $state['report_pdf_path'] ?: $state['report_path'],
                        'version' => (int)($state['datanorm_version'] ?? 0),
                    ], 'id = ?', [(int)$state['batch_id']]);
                }
            } else {
                self::syncDatanormBatchFromState($state, 'parsing');
            }
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if (is_resource($handle)) {
                fclose($handle);
            }
            $state['error'] = $e->getMessage();
            $state['finished'] = true;
            $state['phase'] = 'cancelled';
            self::syncDatanormBatchFromState($state, 'cancelled');
        }

        return self::saveDatanormJobState($state);
    }

    public static function confirmDatanormImportJob($token, $maxRows = 250, $maxSeconds = 2) {
        @set_time_limit(30);
        $state = self::loadDatanormJobState($token);
        if (($state['phase'] ?? '') !== 'awaiting_confirm' && ($state['phase'] ?? '') !== 'applying') {
            throw new Exception('Dieser Import wartet nicht auf Bestätigung.');
        }

        $batchId = (int)($state['batch_id'] ?? 0);
        if ($batchId <= 0) {
            throw new Exception('Batch-ID fehlt.');
        }

        $state['phase'] = 'applying';
        $state['finished'] = false;
        self::syncDatanormBatchFromState($state, 'applying');
        self::saveDatanormJobState($state);
        $state = self::loadDatanormJobState($token);

        $start = microtime(true);
        $rows = 0;
        $applyStats = $state['apply_stats'] ?? [
            'created' => 0, 'updated' => 0, 'skipped' => 0, 'replacements' => 0, 'extras' => 0, 'errors' => 0, 'barcodes' => 0,
        ];
        $lastId = (int)($state['apply_last_id'] ?? 0);

        $pdo = db()->getConnection();
        $pdo->beginTransaction();
        try {
            while (true) {
                $change = db()->fetchOne(
                    "SELECT * FROM datanorm_import_changes WHERE batch_id = ? AND id > ? ORDER BY id ASC LIMIT 1",
                    [$batchId, $lastId]
                );
                if (!$change) {
                    break;
                }
                self::applyDatanormStagedChange($change, $applyStats);
                $lastId = (int)$change['id'];
                $rows++;
                if ($rows >= $maxRows || (microtime(true) - $start) >= $maxSeconds) {
                    break;
                }
            }

            if ($pdo->inTransaction()) {
                $pdo->commit();
            }

            $state['apply_last_id'] = $lastId;
            $state['apply_stats'] = $applyStats;

            $remaining = db()->fetchOne(
                "SELECT COUNT(*) AS c FROM datanorm_import_changes WHERE batch_id = ? AND id > ?",
                [$batchId, $lastId]
            );
            $done = ((int)($remaining['c'] ?? 0) === 0);

            if ($done) {
                $state['stats'] = array_merge($state['stats'] ?? [], $applyStats);
                $state['phase'] = 'completed';
                $state['finished'] = true;
                $paths = self::generateDatanormImportReport($state, true);
                $state['report_path'] = $paths['html'] ?? null;
                $state['report_csv_path'] = $paths['csv'] ?? null;
                $state['report_pdf_path'] = $paths['pdf'] ?? null;
                db()->update('datanorm_import_batches', [
                    'status' => 'completed',
                    'confirmed_at' => date('Y-m-d H:i:s'),
                    'stats_json' => json_encode($state['stats'], JSON_UNESCAPED_UNICODE),
                    'report_path' => $state['report_pdf_path'] ?: $state['report_path'],
                    'version' => (int)($state['datanorm_version'] ?? 0),
                ], 'id = ?', [$batchId]);
            } else {
                self::syncDatanormBatchFromState($state, 'applying');
            }
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $state['error'] = $e->getMessage();
            $state['finished'] = true;
            $state['phase'] = 'awaiting_confirm';
            self::syncDatanormBatchFromState($state, 'awaiting_confirm');
            self::saveDatanormJobState($state);
            throw $e;
        }

        return self::saveDatanormJobState($state);
    }

    private static function applyDatanormStagedChange(array $change, array &$stats) {
        $action = $change['action'] ?? '';
        $after = json_decode($change['after_json'] ?? 'null', true);
        if (!is_array($after)) {
            $after = [];
        }
        $articleNumber = (string)($change['article_number'] ?? '');

        if ($action === 'skip') {
            $stats['skipped'] = ($stats['skipped'] ?? 0) + 1;
            return;
        }

        if ($action === 'create') {
            $existing = db()->fetchOne('SELECT id FROM articles WHERE article_number = ?', [$articleNumber]);
            if ($existing) {
                $stats['skipped'] = ($stats['skipped'] ?? 0) + 1;
                return;
            }
            if (isset($after['datanorm_group_1'])) {
                $after['category_id'] = self::resolveOrCreateArticleCategoryForHauptwarengruppe($after['datanorm_group_1']);
            }
            unset($after['id']);
            $newId = db()->insert('articles', $after);
            db()->update('datanorm_import_changes', [
                'article_id' => (int)$newId,
                'before_json' => null,
            ], 'id = ?', [$change['id']]);
            $stats['created'] = ($stats['created'] ?? 0) + 1;
            return;
        }

        if ($action === 'update') {
            $existing = db()->fetchOne('SELECT * FROM articles WHERE article_number = ?', [$articleNumber]);
            if (!$existing) {
                // Artikel existiert nicht mehr → als Create behandeln wenn genug Felder
                if (!empty($after['name'])) {
                    if (isset($after['datanorm_group_1'])) {
                        $after['category_id'] = self::resolveOrCreateArticleCategoryForHauptwarengruppe($after['datanorm_group_1']);
                    }
                    unset($after['id']);
                    $newId = db()->insert('articles', $after);
                    db()->update('datanorm_import_changes', [
                        'action' => 'create',
                        'article_id' => (int)$newId,
                    ], 'id = ?', [$change['id']]);
                    $stats['created'] = ($stats['created'] ?? 0) + 1;
                } else {
                    $stats['skipped'] = ($stats['skipped'] ?? 0) + 1;
                }
                return;
            }
            $before = self::snapshotDatanormArticleRow($existing);
            if (isset($after['datanorm_group_1']) && count($after) > 3) {
                $after['category_id'] = self::resolveOrCreateArticleCategoryForHauptwarengruppe($after['datanorm_group_1']);
            }
            unset($after['id'], $after['article_number']);
            if (!empty($after)) {
                db()->update('articles', $after, 'id = ?', [$existing['id']]);
            }
            db()->update('datanorm_import_changes', [
                'before_json' => json_encode($before, JSON_UNESCAPED_UNICODE),
                'article_id' => (int)$existing['id'],
            ], 'id = ?', [$change['id']]);
            if (isset($after['barcode']) || isset($after['supplier_article_number'])) {
                $stats['barcodes'] = ($stats['barcodes'] ?? 0) + 1;
            }
            $stats['updated'] = ($stats['updated'] ?? 0) + 1;
            return;
        }

        if ($action === 'replace') {
            $oldArticle = (string)($after['old_article_number'] ?? $articleNumber);
            $newArticle = (string)($after['new_article_number'] ?? '');
            if ($oldArticle === '' || $newArticle === '') {
                $stats['skipped'] = ($stats['skipped'] ?? 0) + 1;
                return;
            }
            $existingArt = db()->fetchOne('SELECT * FROM articles WHERE article_number = ?', [$oldArticle]);
            db()->update('datanorm_import_changes', [
                'before_json' => json_encode(self::snapshotDatanormArticleRow($existingArt), JSON_UNESCAPED_UNICODE),
                'article_id' => $existingArt['id'] ?? null,
            ], 'id = ?', [$change['id']]);
            $existingReplacement = db()->fetchOne("SELECT id FROM datanorm_replacements WHERE old_article_number = ?", [$oldArticle]);
            if ($existingReplacement) {
                db()->update('datanorm_replacements', ['new_article_number' => $newArticle], 'id = ?', [$existingReplacement['id']]);
            } else {
                db()->insert('datanorm_replacements', ['old_article_number' => $oldArticle, 'new_article_number' => $newArticle]);
            }
            db()->query("UPDATE articles SET replacement_article_number = ?, is_active = 0 WHERE article_number = ?", [$newArticle, $oldArticle]);
            $stats['replacements'] = ($stats['replacements'] ?? 0) + 1;
            return;
        }

        if ($action === 'extra') {
            db()->insert('datanorm_price_extras', [
                'article_number' => $after['article_number'] ?? $articleNumber,
                'status' => $after['status'] ?? null,
                'extra_type' => $after['extra_type'] ?? null,
                'raw_1' => $after['raw_1'] ?? null,
                'raw_2' => $after['raw_2'] ?? null,
                'raw_3' => $after['raw_3'] ?? null,
                'raw_4' => $after['raw_4'] ?? null,
                'raw_5' => $after['raw_5'] ?? null,
                'raw_6' => $after['raw_6'] ?? null,
            ]);
            $stats['extras'] = ($stats['extras'] ?? 0) + 1;
        }
    }

    public static function undoDatanormImportJob($token) {
        $state = self::loadDatanormJobState($token);
        if (($state['phase'] ?? '') !== 'completed' && ($state['phase'] ?? '') !== 'undone') {
            $batch = db()->fetchOne('SELECT status FROM datanorm_import_batches WHERE token = ?', [basename($token)]);
            if (!$batch || ($batch['status'] ?? '') !== 'completed') {
                throw new Exception('Rückgängig nur nach abgeschlossener Übernahme möglich.');
            }
        }
        if (($state['phase'] ?? '') === 'undone') {
            throw new Exception('Dieser Import wurde bereits rückgängig gemacht.');
        }

        $batchId = (int)($state['batch_id'] ?? 0);
        if ($batchId <= 0) {
            throw new Exception('Batch-ID fehlt.');
        }

        $changes = db()->fetchAll(
            "SELECT * FROM datanorm_import_changes WHERE batch_id = ? AND action IN ('create','update','replace','extra') ORDER BY id DESC",
            [$batchId]
        );

        $pdo = db()->getConnection();
        $pdo->beginTransaction();
        try {
            foreach ($changes as $change) {
                $action = $change['action'];
                $articleNumber = (string)$change['article_number'];
                $before = json_decode($change['before_json'] ?? 'null', true);
                $after = json_decode($change['after_json'] ?? 'null', true);

                if ($action === 'create') {
                    $articleId = (int)($change['article_id'] ?? 0);
                    $art = null;
                    if ($articleId > 0) {
                        $art = db()->fetchOne('SELECT * FROM articles WHERE id = ?', [$articleId]);
                    }
                    if (!$art) {
                        $art = db()->fetchOne('SELECT * FROM articles WHERE article_number = ?', [$articleNumber]);
                    }
                    if ($art && is_array($after)) {
                        // Nur löschen wenn Artikel dem Importstand entspricht (nicht anderweitig geändert)
                        $same = true;
                        foreach (['name', 'unit', 'selling_price', 'datanorm_matchcode'] as $k) {
                            if (array_key_exists($k, $after) && (string)($art[$k] ?? '') !== (string)($after[$k] ?? '')) {
                                $same = false;
                                break;
                            }
                        }
                        if ($same) {
                            db()->delete('articles', 'id = ?', [(int)$art['id']]);
                        }
                    } elseif ($art) {
                        db()->delete('articles', 'id = ?', [(int)$art['id']]);
                    }
                } elseif ($action === 'update' && is_array($before)) {
                    $restore = $before;
                    $id = (int)($restore['id'] ?? $change['article_id'] ?? 0);
                    unset($restore['id']);
                    if ($id > 0 && !empty($restore)) {
                        db()->update('articles', $restore, 'id = ?', [$id]);
                    }
                } elseif ($action === 'replace' && is_array($before)) {
                    $restore = $before;
                    $id = (int)($restore['id'] ?? $change['article_id'] ?? 0);
                    unset($restore['id']);
                    if ($id > 0 && !empty($restore)) {
                        db()->update('articles', $restore, 'id = ?', [$id]);
                    }
                    db()->query('DELETE FROM datanorm_replacements WHERE old_article_number = ?', [$articleNumber]);
                } elseif ($action === 'extra' && is_array($after)) {
                    $extraRow = db()->fetchOne(
                        "SELECT id FROM datanorm_price_extras
                         WHERE article_number = ? AND IFNULL(status,'') = IFNULL(?,'') AND IFNULL(extra_type,'') = IFNULL(?,'') AND IFNULL(raw_1,'') = IFNULL(?,'')
                         ORDER BY id DESC LIMIT 1",
                        [
                            $after['article_number'] ?? $articleNumber,
                            $after['status'] ?? null,
                            $after['extra_type'] ?? null,
                            $after['raw_1'] ?? null,
                        ]
                    );
                    if ($extraRow) {
                        db()->delete('datanorm_price_extras', 'id = ?', [(int)$extraRow['id']]);
                    }
                }
            }

            if ($pdo->inTransaction()) {
                $pdo->commit();
            }
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        $state['phase'] = 'undone';
        $state['finished'] = true;
        db()->update('datanorm_import_batches', [
            'status' => 'undone',
            'undone_at' => date('Y-m-d H:i:s'),
        ], 'id = ?', [$batchId]);
        return self::saveDatanormJobState($state);
    }

    public static function listDatanormImportBatches($limit = 20) {
        self::ensureDatanormSchema();
        return db()->fetchAll(
            "SELECT b.*, s.company_name AS supplier_name
             FROM datanorm_import_batches b
             LEFT JOIN suppliers s ON s.id = b.supplier_id
             ORDER BY b.id DESC
             LIMIT " . max(1, min(100, (int)$limit))
        );
    }

    public static function getDatanormImportReportHtml($token) {
        $state = self::getDatanormImportJobState($token);
        $path = $state['report_path'] ?? null;
        if ($path && file_exists($path)) {
            return file_get_contents($path);
        }
        $paths = self::generateDatanormImportReport($state, ($state['phase'] ?? '') === 'completed');
        if (!empty($paths['html']) && file_exists($paths['html'])) {
            return file_get_contents($paths['html']);
        }
        return '<p>Kein Bericht verfügbar.</p>';
    }

    public static function getDatanormImportReportCsvPath($token) {
        $state = self::getDatanormImportJobState($token);
        if (!empty($state['report_csv_path']) && file_exists($state['report_csv_path'])) {
            return $state['report_csv_path'];
        }
        $paths = self::generateDatanormImportReport($state, ($state['phase'] ?? '') === 'completed');
        return $paths['csv'] ?? null;
    }

    public static function getDatanormImportReportPdfPath($token) {
        $state = self::getDatanormImportJobState($token);
        if (!empty($state['report_pdf_path']) && file_exists($state['report_pdf_path'])) {
            return $state['report_pdf_path'];
        }
        $fallback = self::getDatanormJobDir() . '/' . basename($token) . '_report.pdf';
        if (file_exists($fallback)) {
            return $fallback;
        }
        if (($state['phase'] ?? '') !== 'completed') {
            return null;
        }
        $paths = self::generateDatanormImportReport($state, true);
        return $paths['pdf'] ?? null;
    }

    /** PHP 8.4+: $escape muss explizit gesetzt werden. */
    private static function fputcsvEscaped($handle, array $fields, string $separator = ';'): void {
        fputcsv($handle, $fields, $separator, '"', '\\');
    }

    private static function datanormActionLabel(string $action): string {
        $map = [
            'create' => 'Neu angelegt',
            'update' => 'Aktualisiert',
            'skip' => 'Übersprungen',
            'replace' => 'Ersetzung',
            'extra' => 'Zuschlag',
        ];
        return $map[$action] ?? $action;
    }

    private static function datanormChangeDetailName(?string $afterJson): string {
        $after = json_decode($afterJson ?? '{}', true);
        if (!is_array($after)) {
            return '';
        }
        if (!empty($after['name'])) {
            return (string)$after['name'];
        }
        if (!empty($after['new_article_number'])) {
            return '→ ' . (string)$after['new_article_number'];
        }
        if (!empty($after['barcode'])) {
            return 'EAN ' . (string)$after['barcode'];
        }
        if (!empty($after['extra_type'])) {
            return 'Typ ' . (string)$after['extra_type'];
        }
        return '';
    }

    /**
     * @return \Generator<int, array{article_number:string,action:string,after_json:?string}>
     */
    private static function iterateDatanormImportChanges(int $batchId, int $chunkSize = 500): \Generator {
        if ($batchId <= 0) {
            return;
        }
        $lastId = 0;
        $chunkSize = max(100, min(2000, $chunkSize));
        while (true) {
            $rows = db()->fetchAll(
                "SELECT id, article_number, action, after_json FROM datanorm_import_changes
                 WHERE batch_id = ? AND id > ?
                 ORDER BY id ASC LIMIT " . (int)$chunkSize,
                [$batchId, $lastId]
            );
            if (!$rows) {
                break;
            }
            foreach ($rows as $row) {
                $lastId = (int)$row['id'];
                yield $row;
            }
            if (count($rows) < $chunkSize) {
                break;
            }
        }
    }

    private static function generateDatanormImportReport(array $state, $applied = false) {
        @set_time_limit(0);
        $dir = self::getDatanormJobDir();
        $token = basename($state['token'] ?? 'unknown');
        $htmlPath = $dir . '/' . $token . '_report.html';
        $csvPath = $dir . '/' . $token . '_report.csv';
        $pdfPath = $dir . '/' . $token . '_report.pdf';
        $batchId = (int)($state['batch_id'] ?? 0);
        $stats = $state['stats'] ?? [];
        if (!empty($state['apply_stats']) && $applied) {
            $stats = array_merge($stats, $state['apply_stats']);
        }

        $supplierName = '';
        $supplierId = (int)($state['options']['supplier_id'] ?? 0);
        if ($supplierId > 0) {
            $sup = db()->fetchOne('SELECT company_name FROM suppliers WHERE id = ?', [$supplierId]);
            $supplierName = $sup['company_name'] ?? '';
        }

        $totalCount = 0;
        if ($batchId > 0) {
            $totalRow = db()->fetchOne(
                "SELECT COUNT(*) AS c FROM datanorm_import_changes WHERE batch_id = ?",
                [$batchId]
            );
            $totalCount = (int)($totalRow['c'] ?? 0);
        }

        $modeLabel = $applied ? 'Übernommen' : 'Vorschau';
        $esc = static function ($v) {
            return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
        };

        // HTML: Kurzbericht (max. 200 Zeilen)
        $htmlDetails = [];
        if ($batchId > 0) {
            $htmlDetails = db()->fetchAll(
                "SELECT article_number, action, after_json FROM datanorm_import_changes
                 WHERE batch_id = ?
                 ORDER BY id ASC LIMIT 200",
                [$batchId]
            );
        }

        $html = '<div class="datanorm-report">';
        $html .= '<style>.datanorm-report table{border-collapse:collapse;width:100%;margin-top:16px}.datanorm-report th,.datanorm-report td{border:1px solid #ccc;padding:6px 8px;text-align:left;font-size:13px}.datanorm-report th{background:#f3f4f6}.datanorm-report .meta{margin:4px 0}</style>';
        $html .= '<h3>DATANORM-Importbericht (' . $esc($modeLabel) . ')</h3>';
        $html .= '<p class="meta"><strong>Datei:</strong> ' . $esc($state['filename'] ?? '') . '</p>';
        $html .= '<p class="meta"><strong>Version:</strong> DN' . $esc($state['datanorm_version'] ?? '?') . '</p>';
        $html .= '<p class="meta"><strong>Lieferant:</strong> ' . $esc($supplierName) . '</p>';
        $html .= '<p class="meta"><strong>Token:</strong> ' . $esc($token) . '</p>';
        $html .= '<p class="meta"><strong>Optionen:</strong> Bestehende aktualisieren=' . (!empty($state['options']['update_existing']) ? 'ja' : 'nein')
            . ', Bestätigung=' . (!empty($state['options']['require_confirm']) ? 'ja' : 'nein') . '</p>';
        $html .= '<h4>Zusammenfassung</h4><ul>';
        $html .= '<li>Neu / würde anlegen: ' . (int)($stats['created'] ?? 0) . '</li>';
        $html .= '<li>Aktualisiert / würde aktualisieren: ' . (int)($stats['updated'] ?? 0) . '</li>';
        $html .= '<li>Übersprungen: ' . (int)($stats['skipped'] ?? 0) . '</li>';
        $html .= '<li>Ersetzungen: ' . (int)($stats['replacements'] ?? 0) . '</li>';
        $html .= '<li>Zuschläge: ' . (int)($stats['extras'] ?? 0) . '</li>';
        $html .= '<li>EAN/Barcode-Sätze: ' . (int)($stats['barcodes'] ?? 0) . '</li>';
        $html .= '<li>Datensätze gesamt: ' . $totalCount . '</li>';
        $html .= '</ul>';

        $html .= '<h4>Detailauszug (max. 200)</h4>';
        if ($totalCount > 200) {
            $html .= '<p>Hinweis: Es werden 200 von ' . $totalCount . ' Änderungen angezeigt. Vollständige Liste: CSV'
                . ($applied ? ' / PDF' : '') . '.</p>';
        }
        $html .= '<table><thead><tr><th>Status</th><th>Artikelnr.</th><th>Name / Hinweis</th></tr></thead><tbody>';
        foreach ($htmlDetails as $d) {
            $name = self::datanormChangeDetailName($d['after_json'] ?? null);
            $html .= '<tr><td>' . $esc(self::datanormActionLabel((string)$d['action'])) . '</td><td>'
                . $esc($d['article_number']) . '</td><td>' . $esc($name) . '</td></tr>';
        }
        $html .= '</tbody></table></div>';
        file_put_contents($htmlPath, $html);

        // CSV: alle Datensätze
        $csv = fopen($csvPath, 'w');
        if ($csv) {
            fwrite($csv, "\xEF\xBB\xBF"); // UTF-8 BOM für Excel
            self::fputcsvEscaped($csv, ['status', 'status_label', 'article_number', 'name']);
            foreach (self::iterateDatanormImportChanges($batchId) as $d) {
                $action = (string)($d['action'] ?? '');
                self::fputcsvEscaped($csv, [
                    $action,
                    self::datanormActionLabel($action),
                    (string)($d['article_number'] ?? ''),
                    self::datanormChangeDetailName($d['after_json'] ?? null),
                ]);
            }
            fclose($csv);
        }

        $result = ['html' => $htmlPath, 'csv' => $csvPath, 'pdf' => null];

        // PDF mit allen Datensätzen nur nach tatsächlicher Übernahme
        if ($applied) {
            try {
                $pdfPath = self::generateDatanormImportReportPdf(
                    $pdfPath,
                    $state,
                    $stats,
                    $supplierName,
                    $totalCount,
                    $batchId
                );
                $result['pdf'] = $pdfPath;
            } catch (Throwable $e) {
                error_log('DATANORM PDF-Bericht: ' . $e->getMessage());
                $result['pdf'] = null;
            }
        }

        if ($batchId > 0) {
            db()->update('datanorm_import_batches', [
                'report_path' => $applied && !empty($result['pdf']) ? $result['pdf'] : $htmlPath,
            ], 'id = ?', [$batchId]);
        }

        return $result;
    }

    private static function generateDatanormImportReportPdf(
        string $pdfPath,
        array $state,
        array $stats,
        string $supplierName,
        int $totalCount,
        int $batchId
    ): string {
        $tcpdfPath = __DIR__ . '/../../vendor/tcpdf/tcpdf.php';
        if (!is_file($tcpdfPath)) {
            throw new RuntimeException('TCPDF nicht installiert.');
        }
        require_once $tcpdfPath;

        $pdf = new TCPDF('P', 'mm', 'A4', true, 'UTF-8', false);
        $pdf->SetCreator('MasterDesk');
        $pdf->SetAuthor('MasterDesk');
        $pdf->SetTitle('DATANORM-Importbericht');
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(true);
        $pdf->SetFooterMargin(12);
        $pdf->SetMargins(12, 12, 12);
        $pdf->SetAutoPageBreak(true, 18);
        $pdf->AddPage();

        $pdf->SetFont('helvetica', 'B', 14);
        $pdf->Cell(0, 8, 'DATANORM-Importbericht (Übernommen)', 0, 1, 'L');
        $pdf->SetFont('helvetica', '', 9);
        $pdf->Ln(1);
        $meta = [
            'Datei: ' . (string)($state['filename'] ?? ''),
            'Version: DN' . (string)($state['datanorm_version'] ?? '?'),
            'Lieferant: ' . $supplierName,
            'Datum: ' . date('d.m.Y H:i'),
            'Token: ' . (string)($state['token'] ?? ''),
        ];
        foreach ($meta as $line) {
            $pdf->MultiCell(0, 4.5, $line, 0, 'L', false, 1);
        }
        $pdf->Ln(2);
        $pdf->SetFont('helvetica', 'B', 10);
        $pdf->Cell(0, 6, 'Zusammenfassung', 0, 1, 'L');
        $pdf->SetFont('helvetica', '', 9);
        $summaryLines = [
            'Neu angelegt: ' . (int)($stats['created'] ?? 0),
            'Aktualisiert: ' . (int)($stats['updated'] ?? 0),
            'Übersprungen: ' . (int)($stats['skipped'] ?? 0),
            'Ersetzungen: ' . (int)($stats['replacements'] ?? 0),
            'Zuschläge: ' . (int)($stats['extras'] ?? 0),
            'EAN/Barcode-Sätze: ' . (int)($stats['barcodes'] ?? 0),
            'Datensätze gesamt: ' . $totalCount,
        ];
        foreach ($summaryLines as $line) {
            $pdf->Cell(0, 4.5, $line, 0, 1, 'L');
        }
        $pdf->Ln(3);

        $colStatus = 38;
        $colArt = 42;
        $colName = 106;

        $drawHeader = static function () use ($pdf, $colStatus, $colArt, $colName) {
            $pdf->SetFont('helvetica', 'B', 8);
            $pdf->SetFillColor(243, 244, 246);
            $pdf->Cell($colStatus, 6, 'Status', 1, 0, 'L', true);
            $pdf->Cell($colArt, 6, 'Artikelnr.', 1, 0, 'L', true);
            $pdf->Cell($colName, 6, 'Name / Hinweis', 1, 1, 'L', true);
            $pdf->SetFont('helvetica', '', 7.5);
        };
        $drawHeader();

        $rowNum = 0;
        foreach (self::iterateDatanormImportChanges($batchId) as $d) {
            $rowNum++;
            if ($pdf->GetY() > 275) {
                $pdf->AddPage();
                $drawHeader();
            }
            $status = self::datanormActionLabel((string)($d['action'] ?? ''));
            $art = (string)($d['article_number'] ?? '');
            $name = self::datanormChangeDetailName($d['after_json'] ?? null);
            if (mb_strlen($name) > 80) {
                $name = mb_substr($name, 0, 77) . '…';
            }
            $fill = ($rowNum % 2) === 0;
            if ($fill) {
                $pdf->SetFillColor(250, 250, 250);
            }
            $pdf->Cell($colStatus, 5, $status, 1, 0, 'L', $fill);
            $pdf->Cell($colArt, 5, $art, 1, 0, 'L', $fill);
            $pdf->Cell($colName, 5, $name, 1, 1, 'L', $fill);
        }

        if ($rowNum === 0) {
            $pdf->SetFont('helvetica', '', 9);
            $pdf->Cell(0, 6, 'Keine Datensätze vorhanden.', 0, 1, 'L');
        }

        $pdf->Output($pdfPath, 'F');
        return $pdfPath;
    }

    /**
     * DATANORM-Import (Basis-Import für Artikelstamm)
     * Unterstützt DATANORM 4 (.001) und DATANORM 5 (.501), A/B/Z-Sätze.
     */
    public static function importDatanorm($filePath, $options = []) {
        @set_time_limit(0);
        @ini_set('memory_limit', '1024M');

        if (!file_exists($filePath)) {
            throw new Exception('Importdatei nicht gefunden.');
        }

        $options = self::normalizeDatanormImportJobOptions($options);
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
            'extras' => 0,
        ];

        $state = [
            'filename' => basename($filePath),
            'header_captured' => false,
            'datanorm_version' => self::guessDatanormVersionFromFilename(basename($filePath)),
            'current_article_number' => null,
            'phase' => 'apply',
            'batch_id' => 0,
            'options' => $options,
        ];

        $pdo = db()->getConnection();
        $batchSize = isset($options['batch_size']) ? max(500, intval($options['batch_size'])) : 5000;
        $processedInBatch = 0;
        $pdo->beginTransaction();
        try {
            while (($line = fgets($handle)) !== false) {
                self::applyDatanormLine($line, $state, $stats, $processedInBatch);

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
