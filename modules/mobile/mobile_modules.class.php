<?php

declare(strict_types=1);



require_once __DIR__ . '/../settings/settings.class.php';
require_once __DIR__ . '/../../includes/ModuleRollout.php';



/**

 * Modul-Katalog für die Mobile App – alle ERP-Funktionen nativ.

 */

class MobileModules {



    /**
     * @param array<string,mixed>|null $user Optional für Rollout-Whitelist (sonst Session)
     * @return list<array{key:string,label:string,path:string,icon:string,native:bool,screen?:string}>
     */
    public static function getAvailableModules(string $role, bool $fieldAppOnly, ?array $user = null): array {

        $catalog = [

            ['key' => 'dashboard', 'label' => 'Dashboard', 'path' => 'index.php', 'icon' => 'dashboard', 'perm' => 'dashboard', 'screen' => 'dashboard'],

            ['key' => 'field_app', 'label' => 'Field App', 'path' => 'modules/field_app/index.php', 'icon' => 'field', 'perm' => 'field_app', 'screen' => 'field'],

            ['key' => 'customers', 'label' => 'Kunden', 'path' => 'modules/customers/index.php', 'icon' => 'customers', 'perm' => 'customers', 'screen' => 'erp'],

            ['key' => 'offers', 'label' => 'Angebote', 'path' => 'modules/offers/index.php', 'icon' => 'offers', 'perm' => 'offers', 'screen' => 'erp'],

            ['key' => 'orders', 'label' => 'Aufträge', 'path' => 'modules/orders/index.php', 'icon' => 'orders', 'perm' => 'orders', 'screen' => 'erp'],

            ['key' => 'invoices', 'label' => 'Rechnungen', 'path' => 'modules/invoices/index.php', 'icon' => 'invoices', 'perm' => 'invoices', 'screen' => 'erp'],

            ['key' => 'delivery_notes', 'label' => 'Lieferscheine', 'path' => 'modules/delivery_notes/index.php', 'icon' => 'delivery', 'perm' => 'delivery_notes', 'screen' => 'erp'],

            ['key' => 'issue_slips', 'label' => 'Ausfolgescheine', 'path' => 'modules/issue_slips/index.php', 'icon' => 'delivery', 'perm' => 'issue_slips', 'screen' => 'erp'],

            ['key' => 'projects', 'label' => 'Projekte', 'path' => 'modules/projects/index.php', 'icon' => 'projects', 'perm' => 'projects', 'screen' => 'erp'],

            ['key' => 'time', 'label' => 'Zeiterfassung', 'path' => 'modules/time/mobile.php', 'icon' => 'time', 'perm' => 'field_app', 'screen' => 'time'],

            ['key' => 'expenses', 'label' => 'Ausgaben', 'path' => 'modules/expenses/mobile.php', 'icon' => 'expenses', 'perm' => 'expenses', 'screen' => 'expenses'],

            ['key' => 'maintenance', 'label' => 'Wartung', 'path' => 'modules/maintenance/index.php', 'icon' => 'maintenance', 'perm' => 'maintenance', 'screen' => 'erp'],

            ['key' => 'articles', 'label' => 'Artikel', 'path' => 'modules/articles/index.php', 'icon' => 'articles', 'perm' => 'articles', 'screen' => 'erp'],

            ['key' => 'suppliers', 'label' => 'Lieferanten', 'path' => 'modules/suppliers/index.php', 'icon' => 'articles', 'perm' => 'suppliers', 'screen' => 'erp'],

            ['key' => 'purchase_orders', 'label' => 'Bestellungen', 'path' => 'modules/purchase_orders/index.php', 'icon' => 'orders', 'perm' => 'purchase_orders', 'screen' => 'erp'],

            ['key' => 'payments', 'label' => 'Zahlungen', 'path' => 'modules/payments/index.php', 'icon' => 'invoices', 'perm' => 'payments', 'screen' => 'erp'],

            ['key' => 'reminders', 'label' => 'Mahnungen', 'path' => 'modules/reminders/index.php', 'icon' => 'invoices', 'perm' => 'reminders', 'screen' => 'erp'],

            ['key' => 'cashbook', 'label' => 'Kassabuch', 'path' => 'modules/cashbook/index.php', 'icon' => 'expenses', 'perm' => 'cashbook', 'screen' => 'erp'],

            ['key' => 'warehouse_worker', 'label' => 'Lager-Scan', 'path' => 'modules/warehouse_worker/mobile.php', 'icon' => 'warehouse', 'perm' => 'warehouse_worker', 'screen' => 'warehouse'],

            ['key' => 'crm_tasks', 'label' => 'Leads', 'path' => 'modules/crm_tasks/index.php', 'icon' => 'crm', 'perm' => 'crm_tasks', 'screen' => 'erp'],

            ['key' => 'crm_suite', 'label' => 'CRM', 'path' => 'modules/crm_suite/index.php', 'icon' => 'crm', 'perm' => 'dashboard', 'screen' => 'crm'],

            ['key' => 'reports', 'label' => 'Auswertungen', 'path' => 'modules/reports/index.php', 'icon' => 'reports', 'perm' => 'reports', 'screen' => 'reports'],

            ['key' => 'controlling', 'label' => 'Nachkalkulation', 'path' => 'modules/controlling/index.php', 'icon' => 'reports', 'perm' => 'controlling', 'screen' => 'erp'],

            ['key' => 'users', 'label' => 'Benutzer', 'path' => 'modules/users/index.php', 'icon' => 'customers', 'perm' => 'users', 'screen' => 'users'],

            ['key' => 'settings', 'label' => 'Einstellungen', 'path' => 'modules/settings/index.php', 'icon' => 'dashboard', 'perm' => 'settings', 'screen' => 'settings'],

            ['key' => 'credit_notes', 'label' => 'Gutschriften', 'path' => 'modules/invoices/credit_notes.php', 'icon' => 'invoices', 'perm' => 'invoices', 'screen' => 'erp'],

            ['key' => 'trash', 'label' => 'Papierkorb', 'path' => 'modules/trash/index.php', 'icon' => 'reports', 'perm' => 'administration', 'screen' => 'trash'],

        ];



        $fieldOnlyKeys = [

            'field_app', 'time', 'expenses', 'maintenance', 'projects',

            'deployments', 'customers', 'delivery_notes', 'warehouse_worker',

        ];



        $out = [];

        foreach ($catalog as $item) {

            $perm = (string) ($item['perm'] ?? $item['key']);

            if (!ModuleRollout::canAccess($perm, $user)) {

                continue;

            }

            if (!Settings::isModuleEnabledForRole($perm, $role)) {

                continue;

            }

            if ($fieldAppOnly && !in_array($item['key'], $fieldOnlyKeys, true)) {

                continue;

            }

            $out[] = [

                'key' => $item['key'],

                'label' => $item['label'],

                'path' => $item['path'],

                'icon' => $item['icon'],

                'native' => true,

                'screen' => (string) ($item['screen'] ?? 'erp'),

            ];

        }

        return $out;

    }

}

