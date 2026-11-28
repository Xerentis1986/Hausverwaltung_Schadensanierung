<?php
/**
 * Rollenbasierte Sichtbarkeit von Projektdaten (Einsatzplanung & Projektansicht).
 */

require_once __DIR__ . '/../modules/settings/settings.class.php';

class ProjectFieldPermissions {
    public const SETTING_KEY = 'role_project_field_permissions';

    /** Bereiche / Tabs in der Projektübersicht */
    public static function sectionCatalog(): array {
        return [
            'overview' => 'Übersicht / Stammdaten',
            'offers' => 'Angebote',
            'orders' => 'Aufträge',
            'invoices' => 'Rechnungen',
            'credit_notes' => 'Gutschriften',
            'reminders' => 'Mahnungen',
            'purchase_orders' => 'Bestellungen / Material',
            'expenses' => 'Ausgaben',
            'time_tracking' => 'Zeiterfassung',
            'costing' => 'Nachkalkulation',
            'project_documents' => 'Projekt-Dokumente',
        ];
    }

    /** Belegtypen für Betrags-Sichtbarkeit */
    public static function amountCatalog(): array {
        return [
            'offer' => 'Angebote',
            'order' => 'Aufträge',
            'invoice' => 'Rechnungen',
            'credit_note' => 'Gutschriften',
            'reminder' => 'Mahnungen',
            'purchase_order' => 'Bestellungen',
            'expense' => 'Ausgaben',
            'time_tracking' => 'Zeiterfassung (Stundensatz/Betrag)',
            'project_budget' => 'Projekt-Budget & Kosten',
            'project_costing' => 'Nachkalkulation (Summen)',
        ];
    }

    public static function defaultPermissions(): array {
        $roles = array_keys(Settings::getUserRoles());
        $sections = array_fill_keys(array_keys(self::sectionCatalog()), true);
        $amounts = array_fill_keys(array_keys(self::amountCatalog()), true);

        $defaults = [];
        foreach ($roles as $role) {
            $roleSections = $sections;
            $roleAmounts = $amounts;
            if ($role === 'monteur') {
                $roleAmounts = array_fill_keys(array_keys(self::amountCatalog()), false);
                $roleAmounts['time_tracking'] = false;
                $roleSections['costing'] = false;
            } elseif ($role === 'website_editor') {
                $roleSections = array_fill_keys(array_keys(self::sectionCatalog()), false);
                $roleSections['overview'] = true;
                $roleAmounts = array_fill_keys(array_keys(self::amountCatalog()), false);
            }
            $defaults[$role] = [
                'sections' => $roleSections,
                'amounts' => $roleAmounts,
            ];
        }
        return $defaults;
    }

    public static function getPermissions(): array {
        $defaults = self::defaultPermissions();
        $raw = (string) Settings::get(self::SETTING_KEY, '');
        if ($raw === '') {
            return $defaults;
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return $defaults;
        }
        foreach ($defaults as $role => $cfg) {
            if (!isset($decoded[$role]) || !is_array($decoded[$role])) {
                continue;
            }
            if (isset($decoded[$role]['sections']) && is_array($decoded[$role]['sections'])) {
                foreach ($cfg['sections'] as $key => $_) {
                    if (array_key_exists($key, $decoded[$role]['sections'])) {
                        $defaults[$role]['sections'][$key] = (bool) $decoded[$role]['sections'][$key];
                    }
                }
            }
            if (isset($decoded[$role]['amounts']) && is_array($decoded[$role]['amounts'])) {
                foreach ($cfg['amounts'] as $key => $_) {
                    if (array_key_exists($key, $decoded[$role]['amounts'])) {
                        $defaults[$role]['amounts'][$key] = (bool) $decoded[$role]['amounts'][$key];
                    }
                }
            }
        }
        return $defaults;
    }

    public static function savePermissions(array $posted): bool {
        $defaults = self::defaultPermissions();
        $normalized = [];
        foreach ($defaults as $role => $cfg) {
            $normalized[$role] = ['sections' => [], 'amounts' => []];
            foreach ($cfg['sections'] as $sectionKey => $_) {
                $normalized[$role]['sections'][$sectionKey] = !empty($posted[$role]['sections'][$sectionKey]);
            }
            foreach ($cfg['amounts'] as $amountKey => $_) {
                $normalized[$role]['amounts'][$amountKey] = !empty($posted[$role]['amounts'][$amountKey]);
            }
        }
        return Settings::set(self::SETTING_KEY, json_encode($normalized, JSON_UNESCAPED_UNICODE));
    }

    public static function resolveRole(?array $user = null): string {
        if ($user === null && class_exists('Auth') && Auth::isLoggedIn()) {
            $user = Auth::getCurrentUser();
        }
        return (string) ($user['role'] ?? 'user');
    }

    public static function hasFullAccess(?string $role = null, ?array $user = null): bool {
        if (class_exists('Auth')) {
            if (Auth::isMasterUser($user)) {
                return true;
            }
            if ($role === null) {
                $role = self::resolveRole($user);
            }
            if ($role === 'admin') {
                return true;
            }
        }
        return false;
    }

    public static function canViewSection(?string $role = null, string $section = 'overview', ?array $user = null): bool {
        if (self::hasFullAccess($role, $user)) {
            return true;
        }
        $role = $role ?? self::resolveRole($user);
        $perms = self::getPermissions();
        return !empty($perms[$role]['sections'][$section]);
    }

    public static function canViewAmounts(?string $role = null, string $docType = 'offer', ?array $user = null): bool {
        if (self::hasFullAccess($role, $user)) {
            return true;
        }
        $role = $role ?? self::resolveRole($user);
        $perms = self::getPermissions();
        return !empty($perms[$role]['amounts'][$docType]);
    }

    public static function formatAmount($value, ?string $role = null, string $docType = 'offer', ?array $user = null, string $suffix = ' €'): string {
        if (!self::canViewAmounts($role, $docType, $user)) {
            return '—';
        }
        if ($value === null || $value === '') {
            return '—';
        }
        return number_format((float) $value, 2, ',', '.') . $suffix;
    }

    public static function maskAmountValue($value, ?string $role = null, string $docType = 'offer', ?array $user = null) {
        if (!self::canViewAmounts($role, $docType, $user)) {
            return null;
        }
        return $value;
    }

    public static function isPreviewableMime(?string $mime): bool {
        $mime = strtolower(trim((string) $mime));
        if ($mime === '') {
            return false;
        }
        return str_starts_with($mime, 'image/') || $mime === 'application/pdf';
    }
}
