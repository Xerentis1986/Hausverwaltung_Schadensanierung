<?php
/**
 * Konfigurierbare ERP-Navigation (Gruppen & Menüzuordnung)
 */
declare(strict_types=1);

require_once __DIR__ . '/../modules/settings/settings.class.php';

class NavigationConfig
{
    public const SETTING_KEY = 'nav_menu_layout';

    /** @return array{groups:list<array{key:string,label:string,icon:string,sort:int}>,items:list<array{key:string,group:string,sort:int}>} */
    public static function defaultLayout(): array
    {
        return [
            'groups' => [
                ['key' => 'crm', 'label' => 'CRM & Vertrieb', 'icon' => 'crm', 'sort' => 10],
                ['key' => 'fulfillment', 'label' => 'Aufträge & Logistik', 'icon' => 'fulfillment', 'sort' => 20],
                ['key' => 'finance', 'label' => 'Finanzen', 'icon' => 'finance', 'sort' => 30],
                ['key' => 'hausverwaltung', 'label' => 'Hausverwaltung', 'icon' => 'home', 'sort' => 35],
                ['key' => 'schaeden', 'label' => 'Schäden', 'icon' => 'warning', 'sort' => 36],
                ['key' => 'projects', 'label' => 'Projekte & Service', 'icon' => 'projects', 'sort' => 40],
                ['key' => 'warehouse', 'label' => 'Einkauf & Lager', 'icon' => 'warehouse', 'sort' => 50],
                ['key' => 'website', 'label' => 'Website & Online', 'icon' => 'website', 'sort' => 60],
            ],
            'items' => [
                ['key' => 'dashboard', 'group' => '_top', 'sort' => 10],
                ['key' => 'crm_suite', 'group' => 'crm', 'sort' => 10],
                ['key' => 'pipeline', 'group' => 'crm', 'sort' => 20],
                ['key' => 'appointments', 'group' => 'crm', 'sort' => 30],
                ['key' => 'customers', 'group' => 'crm', 'sort' => 40],
                ['key' => 'leads', 'group' => 'crm', 'sort' => 50],
                ['key' => 'offers', 'group' => 'crm', 'sort' => 60],
                ['key' => 'field_app', 'group' => 'crm', 'sort' => 70],
                ['key' => 'aussendienst_pro', 'group' => 'crm', 'sort' => 75],
                ['key' => 'mail', 'group' => 'crm', 'sort' => 80],
                ['key' => 'orders', 'group' => 'fulfillment', 'sort' => 10],
                ['key' => 'delivery_notes', 'group' => 'fulfillment', 'sort' => 20],
                ['key' => 'issue_slips', 'group' => 'fulfillment', 'sort' => 30],
                ['key' => 'invoices', 'group' => 'finance', 'sort' => 10],
                ['key' => 'reminders', 'group' => 'finance', 'sort' => 20],
                ['key' => 'expenses', 'group' => 'finance', 'sort' => 30],
                ['key' => 'payments', 'group' => 'finance', 'sort' => 40],
                ['key' => 'cashbook', 'group' => 'finance', 'sort' => 50],
                ['key' => 'pos', 'group' => 'finance', 'sort' => 60],
                ['key' => 'datev', 'group' => 'finance', 'sort' => 65],
                ['key' => 'reports', 'group' => 'finance', 'sort' => 70],
                ['key' => 'hv_home', 'group' => 'hausverwaltung', 'sort' => 10],
                ['key' => 'hv_property', 'group' => 'hausverwaltung', 'sort' => 20],
                ['key' => 'hv_units', 'group' => 'hausverwaltung', 'sort' => 30],
                ['key' => 'hv_pros', 'group' => 'hausverwaltung', 'sort' => 40],
                ['key' => 'hv_portals', 'group' => 'hausverwaltung', 'sort' => 50],
                ['key' => 'hv_register', 'group' => 'hausverwaltung', 'sort' => 55],
                ['key' => 'hv_billing', 'group' => 'hausverwaltung', 'sort' => 60],
                ['key' => 'hv_payments', 'group' => 'hausverwaltung', 'sort' => 70],
                ['key' => 'hv_meeting', 'group' => 'hausverwaltung', 'sort' => 80],
                ['key' => 'hv_damages', 'group' => 'schaeden', 'sort' => 10],
                ['key' => 'projects', 'group' => 'projects', 'sort' => 10],
                ['key' => 'calendar', 'group' => 'projects', 'sort' => 20],
                ['key' => 'mobile_time', 'group' => 'projects', 'sort' => 30],
                ['key' => 'maintenance', 'group' => 'projects', 'sort' => 40],
                ['key' => 'trockenlegung', 'group' => 'projects', 'sort' => 42],
                ['key' => 'servicevertraege', 'group' => 'projects', 'sort' => 45],
                ['key' => 'controlling', 'group' => 'projects', 'sort' => 50],
                ['key' => 'articles', 'group' => 'warehouse', 'sort' => 10],
                ['key' => 'mehrlager', 'group' => 'warehouse', 'sort' => 12],
                ['key' => 'stuecklisten', 'group' => 'warehouse', 'sort' => 15],
                ['key' => 'purchase_orders', 'group' => 'warehouse', 'sort' => 20],
                ['key' => 'purchase_suggestions', 'group' => 'warehouse', 'sort' => 30],
                ['key' => 'disposition', 'group' => 'warehouse', 'sort' => 32],
                ['key' => 'suppliers', 'group' => 'warehouse', 'sort' => 40],
                ['key' => 'vk_markup', 'group' => 'warehouse', 'sort' => 50],
                ['key' => 'kundenpreise', 'group' => 'warehouse', 'sort' => 52],
                ['key' => 'preispflege', 'group' => 'warehouse', 'sort' => 55],
                ['key' => 'categories', 'group' => 'warehouse', 'sort' => 60],
                ['key' => 'labels', 'group' => 'warehouse', 'sort' => 70],
                ['key' => 'warehouse_worker', 'group' => 'warehouse', 'sort' => 80],
                ['key' => 'chargen', 'group' => 'warehouse', 'sort' => 85],
                ['key' => 'inventur', 'group' => 'warehouse', 'sort' => 90],
                ['key' => 'website', 'group' => 'website', 'sort' => 10],
                ['key' => 'media', 'group' => 'website', 'sort' => 20],
                ['key' => 'pool_shop', 'group' => 'website', 'sort' => 30],
                ['key' => 'translations', 'group' => 'website', 'sort' => 40],
                ['key' => 'shop_settings', 'group' => 'website', 'sort' => 50],
                ['key' => 'shop_price_lists', 'group' => 'website', 'sort' => 60],
                ['key' => 'shop_accounts', 'group' => 'website', 'sort' => 70],
                ['key' => 'help', 'group' => '_standalone', 'sort' => 10],
                ['key' => 'assistant', 'group' => '_standalone', 'sort' => 20],
            ],
        ];
    }

    /** @return array<string,string> */
    public static function itemLabels(): array
    {
        return [
            'dashboard' => 'Dashboard',
            'crm_suite' => 'CRM Suite',
            'pipeline' => 'Pipeline',
            'appointments' => 'Termine',
            'customers' => 'Kundenstamm',
            'leads' => 'Leads',
            'offers' => 'Angebote',
            'field_app' => 'Field App',
            'aussendienst_pro' => 'Außendienst Pro',
            'mail' => 'E-Mail',
            'orders' => 'Aufträge',
            'delivery_notes' => 'Lieferscheine',
            'issue_slips' => 'Ausfolgescheine',
            'invoices' => 'Rechnungen',
            'reminders' => 'Mahnungen',
            'expenses' => 'Ausgaben & ER',
            'payments' => 'Zahlungen',
            'cashbook' => 'Kassabuch',
            'pos' => 'Kasse',
            'datev' => 'BMD-Export',
            'reports' => 'Auswertungen',
            'hv_home' => 'Übersicht',
            'hv_property' => 'Liegenschaften',
            'hv_units' => 'Einheiten',
            'hv_pros' => 'Professionisten',
            'hv_portals' => 'Portale',
            'hv_register' => 'Registrierungen',
            'hv_billing' => 'Abrechnung',
            'hv_payments' => 'Zahlungen',
            'hv_meeting' => 'Versammlung',
            'hv_damages' => 'Schäden',
            'projects' => 'Projektliste',
            'calendar' => 'Einsatzplanung',
            'mobile_time' => 'Mobile Zeiterfassung',
            'maintenance' => 'Wartung',
            'trockenlegung' => 'Trockenlegung',
            'servicevertraege' => 'Serviceverträge Pro',
            'controlling' => 'Nachkalkulation',
            'articles' => 'Artikel & Lagerbestand',
            'mehrlager' => 'Mehrlager',
            'stuecklisten' => 'Stücklisten Pro',
            'purchase_orders' => 'Bestellungen',
            'purchase_suggestions' => 'Bestellvorschläge',
            'disposition' => 'Disposition & Bestellungen',
            'suppliers' => 'Lieferanten',
            'vk_markup' => 'VK-Aufschläge',
            'kundenpreise' => 'Kundenpreise Pro',
            'preispflege' => 'Preispflege',
            'categories' => 'Artikel-Kategorien',
            'labels' => 'Artikeletiketten',
            'warehouse_worker' => 'Lager-Scan',
            'chargen' => 'Chargen Pro',
            'inventur' => 'Inventur',
            'website' => 'Website / CMS',
            'media' => 'Medien',
            'pool_shop' => 'Produktkonfigurator',
            'translations' => 'Übersetzungen',
            'shop_settings' => 'Webshop-Einstellungen',
            'shop_price_lists' => 'Preislisten (Webshop)',
            'shop_accounts' => 'Shop-Konten',
            'help' => 'Hilfe',
            'assistant' => 'Helix',
        ];
    }

    /** @return array<string,string> */
    public static function groupLabels(): array
    {
        $labels = ['_top' => 'Oben (ohne Gruppe)', '_standalone' => 'Unten (einzeln)'];
        foreach (self::defaultLayout()['groups'] as $group) {
            $labels[$group['key']] = $group['label'];
        }
        return $labels;
    }

    /** @return array<string,string> */
    public static function iconOptions(): array
    {
        return [
            'crm' => 'CRM & Vertrieb',
            'fulfillment' => 'Aufträge & Logistik',
            'finance' => 'Finanzen',
            'projects' => 'Projekte',
            'warehouse' => 'Lager',
            'website' => 'Website',
            'addons' => 'Erweiterungen',
            'admin' => 'Verwaltung',
            'dashboard' => 'Dashboard',
            'help' => 'Hilfe',
        ];
    }

    /** @return array{groups:list<array{key:string,label:string,icon:string,sort:int}>,items:list<array{key:string,group:string,sort:int}>} */
    public static function getLayout(): array
    {
        $default = self::defaultLayout();
        $raw = (string) Settings::get(self::SETTING_KEY, '');
        if ($raw === '') {
            return $default;
        }
        $saved = json_decode($raw, true);
        if (!is_array($saved)) {
            return $default;
        }

        $groups = $default['groups'];
        if (!empty($saved['groups']) && is_array($saved['groups'])) {
            $groupMap = [];
            foreach ($saved['groups'] as $group) {
                if (!is_array($group) || empty($group['key'])) {
                    continue;
                }
                $groupMap[(string) $group['key']] = [
                    'key' => (string) $group['key'],
                    'label' => trim((string) ($group['label'] ?? '')),
                    'icon' => trim((string) ($group['icon'] ?? 'crm')),
                    'sort' => (int) ($group['sort'] ?? 0),
                ];
            }
            foreach ($groups as $i => $group) {
                $key = $group['key'];
                if (isset($groupMap[$key])) {
                    $groups[$i]['label'] = $groupMap[$key]['label'] !== '' ? $groupMap[$key]['label'] : $group['label'];
                    $groups[$i]['icon'] = $groupMap[$key]['icon'] !== '' ? $groupMap[$key]['icon'] : $group['icon'];
                    $groups[$i]['sort'] = $groupMap[$key]['sort'];
                }
            }
        }

        usort($groups, static function ($a, $b) {
            return ($a['sort'] ?? 0) <=> ($b['sort'] ?? 0);
        });

        $items = $default['items'];
        if (!empty($saved['items']) && is_array($saved['items'])) {
            $itemMap = [];
            foreach ($saved['items'] as $item) {
                if (!is_array($item) || empty($item['key'])) {
                    continue;
                }
                $itemMap[(string) $item['key']] = [
                    'key' => (string) $item['key'],
                    'group' => (string) ($item['group'] ?? '_top'),
                    'sort' => (int) ($item['sort'] ?? 0),
                ];
            }
            foreach ($items as $i => $item) {
                $key = $item['key'];
                if (isset($itemMap[$key])) {
                    $items[$i]['group'] = $itemMap[$key]['group'];
                    $items[$i]['sort'] = $itemMap[$key]['sort'];
                }
            }
        }

        // Ungültige / verwaiste Gruppen → Default (z. B. nach Menü-Migrationen)
        $validGroups = ['_top' => true, '_standalone' => true];
        foreach ($groups as $group) {
            $validGroups[(string) ($group['key'] ?? '')] = true;
        }
        foreach ($items as $i => $item) {
            $groupKey = (string) ($item['group'] ?? '');
            if ($groupKey === '' || !isset($validGroups[$groupKey])) {
                $items[$i]['group'] = self::findDefaultGroup((string) ($item['key'] ?? ''));
            }
        }

        return ['groups' => $groups, 'items' => $items];
    }

    /** @param array<string,mixed> $posted */
    public static function saveFromPost(array $posted): void
    {
        $default = self::defaultLayout();
        $groups = [];
        $groupPosts = $posted['nav_group'] ?? [];
        if (is_array($groupPosts)) {
            foreach ($default['groups'] as $group) {
                $key = $group['key'];
                $row = is_array($groupPosts[$key] ?? null) ? $groupPosts[$key] : [];
                $groups[] = [
                    'key' => $key,
                    'label' => trim((string) ($row['label'] ?? $group['label'])),
                    'icon' => trim((string) ($row['icon'] ?? $group['icon'])),
                    'sort' => (int) ($row['sort'] ?? $group['sort']),
                ];
            }
        } else {
            $groups = $default['groups'];
        }

        $items = [];
        $itemGroups = $posted['nav_item_group'] ?? [];
        $itemSorts = $posted['nav_item_sort'] ?? [];
        $labels = self::itemLabels();
        foreach ($labels as $key => $_label) {
            if ($key === 'help' || $key === 'dashboard') {
                // also configurable
            }
            $items[] = [
                'key' => $key,
                'group' => trim((string) ($itemGroups[$key] ?? self::findDefaultGroup($key))),
                'sort' => (int) ($itemSorts[$key] ?? self::findDefaultSort($key)),
            ];
        }

        Settings::set(self::SETTING_KEY, json_encode([
            'groups' => $groups,
            'items' => $items,
        ], JSON_UNESCAPED_UNICODE));
    }

    private static function findDefaultGroup(string $key): string
    {
        foreach (self::defaultLayout()['items'] as $item) {
            if ($item['key'] === $key) {
                return $item['group'];
            }
        }
        return 'crm';
    }

    private static function findDefaultSort(string $key): int
    {
        foreach (self::defaultLayout()['items'] as $item) {
            if ($item['key'] === $key) {
                return (int) $item['sort'];
            }
        }
        return 999;
    }

    /**
     * @param array<string,array{show:bool,active:bool,label:string,href:string,attrs?:string}> $registry
     * @param array{groups:list<array{key:string,label:string,icon:string,sort:int}>,items:list<array{key:string,group:string,sort:int}>} $layout
     */
    public static function collectGroupItems(string $groupKey, array $layout, array $registry): array
    {
        $rows = array_values(array_filter($layout['items'], static function ($item) use ($groupKey) {
            return ($item['group'] ?? '') === $groupKey;
        }));
        usort($rows, static function ($a, $b) {
            return ($a['sort'] ?? 0) <=> ($b['sort'] ?? 0);
        });

        $out = [];
        foreach ($rows as $row) {
            $key = (string) ($row['key'] ?? '');
            if ($key === '' || !isset($registry[$key])) {
                continue;
            }
            $item = $registry[$key];
            $item['nav_key'] = $key;
            $out[] = $item;
        }
        return $out;
    }
}
