<?php
declare(strict_types=1);

/**
 * Einheitliche UI-Icons mit verständlichen deutschen Beschriftungen.
 */

if (!function_exists('ui_icon_svg')) {
    /** @return array<string,string> */
    function ui_icon_paths(): array
    {
        return [
            'view' => '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/>',
            'edit' => '<path d="M12 20h9"/><path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4Z"/>',
            'delete' => '<path d="M3 6h18"/><path d="M8 6V4h8v2"/><path d="M19 6l-1 14H6L5 6"/><path d="M10 11v6"/><path d="M14 11v6"/>',
            'print' => '<path d="M6 9V3h12v6"/><rect x="6" y="13" width="12" height="8" rx="1"/><path d="M6 17H4a2 2 0 0 1-2-2v-4a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v4a2 2 0 0 1-2 2h-2"/>',
            'pdf' => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8Z"/><path d="M14 2v6h6"/><path d="M10 13h4"/><path d="M10 17h4"/>',
            'copy' => '<rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/>',
            'payment' => '<rect x="2" y="6" width="20" height="12" rx="2"/><path d="M2 10h20"/><path d="M6 14h2"/>',
            'import' => '<path d="M12 3v12"/><path d="m7 10 5 5 5-5"/><path d="M5 21h14"/>',
            'export' => '<path d="M12 15V3"/><path d="m7 8 5-5 5 5"/><path d="M5 21h14"/>',
            'folder' => '<path d="M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2Z"/>',
            'settings' => '<circle cx="12" cy="12" r="3"/><path d="M12 1v2M12 21v2M4.22 4.22l1.42 1.42M18.36 18.36l1.42 1.42M1 12h2M21 12h2M4.22 19.78l1.42-1.42M18.36 5.64l1.42-1.42"/>',
            'drag' => '<path d="M9 5h.01M15 5h.01M9 12h.01M15 12h.01M9 19h.01M15 19h.01"/>',
            'add' => '<path d="M12 5v14"/><path d="M5 12h14"/>',
            'help' => '<circle cx="12" cy="12" r="10"/><path d="M9.5 9a3 3 0 1 1 5 2c-.8.8-2 1.2-2 2.5"/><path d="M12 17h.01"/>',
            'dashboard' => '<path d="M3 10.5 12 3l9 7.5"/><path d="M5 10v10h14V10"/>',
            'crm' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
            'fulfillment' => '<path d="M9 5H4a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V9"/><path d="M9 5a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2"/><path d="M9 12h6"/><path d="M9 16h6"/>',
            'finance' => '<path d="M4 10h16"/><path d="M4 14h16"/><path d="M8 6h8a4 4 0 0 1 0 8H8a4 4 0 0 1 0-8Z"/>',
            'projects' => '<path d="M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2Z"/>',
            'warehouse' => '<path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z"/><path d="M3.3 7.3 12 12l8.7-4.7"/><path d="M12 22V12"/>',
            'website' => '<circle cx="12" cy="12" r="10"/><path d="M2 12h20"/><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10Z"/>',
            'addons' => '<path d="M12 2l2.2 4.5 5 .7-3.6 3.5.9 5-4.5-2.4-4.5 2.4.9-5L4.8 7.2l5-.7Z"/><path d="M5 19l1.5 3 1.5-3 3-1.5-3-1.5L5 15l-1.5 3-3 1.5 3 1.5Z"/>',
            'admin' => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10Z"/>',
            'time' => '<circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/>',
            'maintenance' => '<path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.8-3.8a1 1 0 0 0 0-1.4l-1.6-1.6a1 1 0 0 0-1.4 0Z"/><path d="m3 21 8.5-8.5"/><path d="M12 20l-1-1"/>',
            'calendar' => '<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>',
            'customer' => '<path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>',
            'leads' => '<path d="M16 3H5a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V8Z"/><path d="M15 3v5h5"/><path d="M8 13h8"/><path d="M8 17h5"/>',
            'construction' => '<path d="M2 20h20"/><path d="m6 20 4-8 4 4 6-10"/>',
            'restore' => '<path d="M3 12a9 9 0 1 0 3-6.7"/><path d="M3 3v6h6"/>',
            'warning' => '<path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0Z"/><path d="M12 9v4"/><path d="M12 17h.01"/>',
            'home' => '<path d="M3 10.5 12 3l9 7.5"/><path d="M5 10v10h14V10"/>',
            'list' => '<path d="M8 6h13"/><path d="M8 12h13"/><path d="M8 18h13"/><path d="M3 6h.01"/><path d="M3 12h.01"/><path d="M3 18h.01"/>',
            'convert' => '<path d="M5 12h14"/><path d="m12 5 7 7-7 7"/>',
        ];
    }

    function ui_icon_svg(string $name, int $size = 16, string $class = 'ui-icon'): string
    {
        $paths = ui_icon_paths();
        $path = $paths[$name] ?? $paths['help'];
        $classAttr = htmlspecialchars($class, ENT_QUOTES, 'UTF-8');

        return '<svg class="' . $classAttr . '" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $path . '</svg>';
    }

    /** @return array<string,array{label:string,tone:string}> */
    function ui_action_definitions(): array
    {
        return [
            'view' => ['label' => 'Ansehen', 'tone' => 'info'],
            'edit' => ['label' => 'Bearbeiten', 'tone' => 'primary'],
            'delete' => ['label' => 'Löschen', 'tone' => 'danger'],
            'trash' => ['label' => 'Papierkorb', 'tone' => 'danger'],
            'purge' => ['label' => 'Endgültig löschen', 'tone' => 'danger'],
            'print' => ['label' => 'Drucken', 'tone' => 'secondary'],
            'preview' => ['label' => 'Vorschau', 'tone' => 'secondary'],
            'pdf' => ['label' => 'PDF', 'tone' => 'secondary'],
            'copy' => ['label' => 'Kopieren', 'tone' => 'secondary'],
            'payment' => ['label' => 'Zahlung', 'tone' => 'success'],
            'convert' => ['label' => 'Umwandeln', 'tone' => 'success'],
            'restore' => ['label' => 'Wiederherstellen', 'tone' => 'success'],
            'export' => ['label' => 'Export', 'tone' => 'secondary'],
            'import' => ['label' => 'Import', 'tone' => 'secondary'],
            'add' => ['label' => 'Neu', 'tone' => 'primary'],
        ];
    }

    /** @return array<string,string> */
    function ui_action_labels(): array
    {
        $labels = [];
        foreach (ui_action_definitions() as $name => $def) {
            $labels[$name] = $def['label'];
        }
        return array_merge($labels, [
            'settings' => 'Einstellungen',
            'drag' => 'Verschieben',
            'folder' => 'Ordner',
            'warning' => 'Warnung',
            'help' => 'Hilfe',
            'time' => 'Zeit',
            'maintenance' => 'Wartung',
            'calendar' => 'Termine',
            'customer' => 'Kunden',
            'leads' => 'Leads',
            'construction' => 'Projekte',
            'home' => 'Start',
            'list' => 'Liste',
        ]);
    }

    function ui_action_label(string $name): string
    {
        $defs = ui_action_definitions();
        if (isset($defs[$name])) {
            return $defs[$name]['label'];
        }
        return ui_action_labels()[$name] ?? ucfirst($name);
    }

    function ui_action_btn_class(string $name, bool $small = true): string
    {
        $defs = ui_action_definitions();
        $tone = $defs[$name]['tone'] ?? 'secondary';
        $classes = ['btn', 'btn-action', 'btn-action--' . preg_replace('/[^a-z0-9_-]/', '', $name), 'btn-' . $tone];
        if ($small) {
            $classes[] = 'btn-sm';
        }

        return implode(' ', $classes);
    }

    /**
     * Einheitlicher Button-Inhalt für Tabellen-Aktionen (nur Standard-Bezeichnung).
     */
    function ui_action_btn(string $name): string
    {
        $text = ui_action_label($name);

        return '<span class="ui-action ui-action--btn" aria-hidden="true">' . htmlspecialchars($text, ENT_QUOTES, 'UTF-8') . '</span>';
    }

    function ui_action_icon(string $name, ?string $label = null, bool $showLabel = true, bool $showIcon = false): string
    {
        $labels = ui_action_labels();
        $text = $label ?? ($labels[$name] ?? ucfirst($name));
        $html = '<span class="ui-action" title="' . htmlspecialchars($text, ENT_QUOTES, 'UTF-8') . '">';
        if ($showIcon) {
            $html .= ui_icon_svg($name);
        }
        if ($showLabel) {
            $html .= '<span class="ui-action__text">' . htmlspecialchars($text, ENT_QUOTES, 'UTF-8') . '</span>';
        }
        $html .= '</span>';

        return $html;
    }

    function ui_nav_icon(string $name, ?string $label = null): string
    {
        $labels = ui_action_labels();
        $navLabels = [
            'dashboard' => 'Dashboard',
            'crm' => 'CRM & Vertrieb',
            'fulfillment' => 'Aufträge & Logistik',
            'finance' => 'Finanzen',
            'projects' => 'Projekte & Service',
            'warehouse' => 'Einkauf & Lager',
            'website' => 'Website & Online',
            'addons' => 'Erweiterungen',
            'admin' => 'Verwaltung',
            'help' => 'Hilfe',
        ];
        $text = $label ?? ($navLabels[$name] ?? ($labels[$name] ?? $name));

        return '<span class="nav-icon" aria-hidden="true" title="' . htmlspecialchars($text, ENT_QUOTES, 'UTF-8') . '">' . ui_icon_svg($name, 20) . '</span>';
    }
}
