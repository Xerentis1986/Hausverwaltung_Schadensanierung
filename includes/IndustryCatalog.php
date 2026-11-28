<?php
/**
 * Branchen- und Fachbetriebsprofile für Installation, Demo-Daten und UI.
 */
declare(strict_types=1);

class IndustryCatalog
{
    /**
     * @return array<string, array<string, mixed>>
     */
    public static function all(): array
    {
        $items = [];
        foreach (self::definitions() as $row) {
            $items[$row['key']] = $row;
        }
        return $items;
    }

    /** @return array<string, string> */
    public static function groups(): array
    {
        return [
            'haustechnik' => 'Haustechnik & Energie',
            'ausbau' => 'Ausbau & Innenausbau',
            'bau' => 'Bau, Dach & Fassade',
            'holz_metall' => 'Holz, Metall & Glas',
            'garten' => 'Garten, Pool & Landschaft',
            'handel' => 'Handel & Großhandel',
            'kfz' => 'Kfz & Technik',
            'dienstleistung' => 'Dienstleistung & Facility',
        ];
    }

    public static function get(string $key): ?array
    {
        return self::all()[$key] ?? null;
    }

    public static function photoUrl(string $key): string
    {
        $safe = preg_replace('/[^a-z0-9_]/', '', $key) ?: 'general';
        $dir = dirname(__DIR__) . '/install/assets/photos';
        $candidates = [
            $dir . '/industry-' . $safe . '.png',
            $dir . '/industry-' . str_replace('_', '-', $safe) . '.png',
        ];
        foreach ($candidates as $abs) {
            if (is_file($abs)) {
                return 'assets/photos/' . basename($abs);
            }
        }
        if (is_file($dir . '/welcome-software.png')) {
            return 'assets/photos/welcome-software.png';
        }
        return 'assets/industry-photo.php?key=' . rawurlencode($safe);
    }

    public static function welcomePhotoUrl(): string
    {
        $abs = dirname(__DIR__) . '/install/assets/photos/welcome-software.png';
        return is_file($abs) ? 'assets/photos/welcome-software.png' : self::photoUrl('general');
    }

    public static function logoUrl(): string
    {
        $official = dirname(__DIR__) . '/assets/images/masterdesk-pro-logo.png';
        if (is_file($official)) {
            return '../assets/images/masterdesk-pro-logo.png';
        }
        $png = dirname(__DIR__) . '/install/assets/photos/masterdesk-pro-logo.png';
        if (is_file($png)) {
            return 'assets/photos/masterdesk-pro-logo.png';
        }
        return 'assets/logo.svg';
    }

    /**
     * Farben und Motiv für das Branchenbild.
     *
     * @return array{kind:string,c1:string,c2:string,c3:string,sky:string,line:string}
     */
    public static function scene(string $key): array
    {
        $map = [
            'installer' => ['kind' => 'workshop', 'c1' => '#9a3412', 'c2' => '#c2410c', 'c3' => '#7c2d12', 'sky' => '#ffedd5', 'line' => 'Wärme, Wasser, Wohlbefinden – Ihr Handwerk im Blick.'],
            'electrician' => ['kind' => 'workshop', 'c1' => '#1e3a8a', 'c2' => '#1d4ed8', 'c3' => '#1e293b', 'sky' => '#dbeafe', 'line' => 'Energie, die ankommt. Klar geplant, sauber ausgeführt.'],
            'hvac' => ['kind' => 'workshop', 'c1' => '#155e75', 'c2' => '#0e7490', 'c3' => '#164e63', 'sky' => '#cffafe', 'line' => 'Kühle Köpfe, angenehmes Klima – Tag für Tag.'],
            'solar' => ['kind' => 'site', 'c1' => '#b45309', 'c2' => '#f59e0b', 'c3' => '#92400e', 'sky' => '#fef3c7', 'line' => 'Die Sonne arbeitet mit. Sie steuern den Erfolg.'],
            'painter' => ['kind' => 'workshop', 'c1' => '#9f1239', 'c2' => '#fb7185', 'c3' => '#881337', 'sky' => '#ffe4e6', 'line' => 'Farbe schafft Räume, in denen Menschen gerne leben.'],
            'tiler' => ['kind' => 'workshop', 'c1' => '#44403c', 'c2' => '#a8a29e', 'c3' => '#292524', 'sky' => '#f5f5f4', 'line' => 'Jeder Fugenschnitt ein Versprechen auf Präzision.'],
            'drywall' => ['kind' => 'site', 'c1' => '#57534e', 'c2' => '#d6d3d1', 'c3' => '#44403c', 'sky' => '#fafaf9', 'line' => 'Aus Leere wird Raum – planbar und termintreu.'],
            'flooring' => ['kind' => 'workshop', 'c1' => '#78350f', 'c2' => '#d97706', 'c3' => '#451a03', 'sky' => '#ffedd5', 'line' => 'Böden, die bleiben. Projekte, die sich rechnen.'],
            'carpenter' => ['kind' => 'workshop', 'c1' => '#7c2d12', 'c2' => '#b45309', 'c3' => '#431407', 'sky' => '#ffedd5', 'line' => 'Holz, das Geschichten erzählt – und Aufträge festhält.'],
            'locksmith' => ['kind' => 'site', 'c1' => '#334155', 'c2' => '#64748b', 'c3' => '#0f172a', 'sky' => '#e2e8f0', 'line' => 'Stabil gebaut. Sauber dokumentiert.'],
            'glazier' => ['kind' => 'workshop', 'c1' => '#0e7490', 'c2' => '#67e8f9', 'c3' => '#155e75', 'sky' => '#ecfeff', 'line' => 'Klarheit, die man sieht – in Glas und im Büro.'],
            'windows' => ['kind' => 'site', 'c1' => '#1d4ed8', 'c2' => '#60a5fa', 'c3' => '#1e3a8a', 'sky' => '#dbeafe', 'line' => 'Fenster öffnen Räume. MasterDesk öffnet den Überblick.'],
            'roofer' => ['kind' => 'site', 'c1' => '#9f1239', 'c2' => '#e11d48', 'c3' => '#881337', 'sky' => '#ffe4e6', 'line' => 'Über den Dächern beginnt der nächste Auftrag.'],
            'mason' => ['kind' => 'site', 'c1' => '#9a3412', 'c2' => '#ea580c', 'c3' => '#7c2d12', 'sky' => '#ffedd5', 'line' => 'Stein auf Stein – und jeder Schritt im System.'],
            'scaffolding' => ['kind' => 'site', 'c1' => '#334155', 'c2' => '#f59e0b', 'c3' => '#1e293b', 'sky' => '#f8fafc', 'line' => 'Sicher oben. Organisiert unten.'],
            'insulator' => ['kind' => 'site', 'c1' => '#3f6212', 'c2' => '#84cc16', 'c3' => '#365314', 'sky' => '#ecfccb', 'line' => 'Dämmen, was bleibt – und was sich lohnt.'],
            'pool' => ['kind' => 'garden', 'c1' => '#0e7490', 'c2' => '#22d3ee', 'c3' => '#155e75', 'sky' => '#ecfeff', 'line' => 'Sommergefühle planen. Technik im Griff.'],
            'landscaper' => ['kind' => 'garden', 'c1' => '#166534', 'c2' => '#22c55e', 'c3' => '#14532d', 'sky' => '#dcfce7', 'line' => 'Grün, das wächst – mit Terminen, die halten.'],
            'sunscreens' => ['kind' => 'site', 'c1' => '#b45309', 'c2' => '#fbbf24', 'c3' => '#78350f', 'sky' => '#fef3c7', 'line' => 'Schatten, Komfort und ein klarer Auftragsfluss.'],
            'trade' => ['kind' => 'shop', 'c1' => '#1e40af', 'c2' => '#3b82f6', 'c3' => '#1e3a8a', 'sky' => '#eff6ff', 'line' => 'Ware, Beratung, Stammkunden – alles an einem Platz.'],
            'wholesale' => ['kind' => 'shop', 'c1' => '#334155', 'c2' => '#64748b', 'c3' => '#0f172a', 'sky' => '#f1f5f9', 'line' => 'Mengen bewegen. Bestände kennen. Lieferzeiten halten.'],
            'sanitary_trade' => ['kind' => 'shop', 'c1' => '#0f766e', 'c2' => '#14b8a6', 'c3' => '#115e59', 'sky' => '#ccfbf1', 'line' => 'Showroom-Feeling trifft Lager und Konditionen.'],
            'auto' => ['kind' => 'auto', 'c1' => '#1e293b', 'c2' => '#334155', 'c3' => '#0f172a', 'sky' => '#e2e8f0', 'line' => 'Werkstatt voll, Termine klar, Kunden zufrieden.'],
            'it_service' => ['kind' => 'office', 'c1' => '#312e81', 'c2' => '#6366f1', 'c3' => '#1e1b4b', 'sky' => '#e0e7ff', 'line' => 'Service, der ankommt – Verträge inklusive.'],
            'facility' => ['kind' => 'office', 'c1' => '#134e4a', 'c2' => '#2dd4bf', 'c3' => '#115e59', 'sky' => '#ccfbf1', 'line' => 'Saubere Abläufe. Sichtbare Qualität.'],
            'general' => ['kind' => 'office', 'c1' => '#1d4ed8', 'c2' => '#38bdf8', 'c3' => '#1e3a8a', 'sky' => '#e0f2fe', 'line' => 'Ihr Betrieb. Ihr Tempo. Ein System, das mitgeht.'],
        ];

        return $map[$key] ?? $map['general'];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function definitions(): array
    {
        return [
            self::def('installer', 'haustechnik', 'Installateur / SHK', 'installer',
                ['Heizung', 'Sanitär', 'Lüftung', 'Armaturen', 'Rohre'],
                ['Heizkessel-Wartung', 'Badinstallation', 'Rohrzange-Set', 'Thermostatventil'],
                ['field_app', 'maintenance', 'servicevertraege', 'disposition']),
            self::def('electrician', 'haustechnik', 'Elektrotechniker', 'installer',
                ['Installation', 'Schaltgeräte', 'Beleuchtung', 'Smart Home'],
                ['E-Check Wohnhaus', 'LED-Leuchte 12W', 'FI-Schutzschalter', 'Kabel NYM 3x1,5'],
                ['field_app', 'maintenance', 'servicevertraege']),
            self::def('hvac', 'haustechnik', 'Kälte- / Klimatechniker', 'installer',
                ['Klimageräte', 'Kältetechnik', 'Wartung'],
                ['Split-Klimagerät 3,5 kW', 'Kältemittel-Service', 'Filterwechsel'],
                ['maintenance', 'servicevertraege', 'field_app']),
            self::def('solar', 'haustechnik', 'Photovoltaik / Solar', 'installer',
                ['Module', 'Wechselrichter', 'Montage', 'Speicher'],
                ['PV-Modul 430W', 'Wechselrichter 10 kW', 'Dachmontage Set'],
                ['projects', 'field_app', 'stuecklisten']),
            self::def('painter', 'ausbau', 'Maler und Lackierer', 'installer',
                ['Innenfarben', 'Fassade', 'Lacke', 'Tapeten'],
                ['Innenanstrich 2-fach', 'Fassadenfarbe 10 l', 'Malervlies', 'Lackierung Tür'],
                ['field_app', 'controlling']),
            self::def('tiler', 'ausbau', 'Fliesen- / Plattenleger', 'tile_stone',
                ['Fliesen', 'Kleber', 'Fugen', 'Abdichtung'],
                ['Bodenfliese 60x60', 'Flexkleber 25 kg', 'Silikonfuge Sanitär'],
                ['field_app', 'maintenance']),
            self::def('drywall', 'ausbau', 'Trockenbau', 'installer',
                ['Platten', 'Profile', 'Dämmung'],
                ['Gipskarton 12,5 mm', 'UW-Profil', 'Mineralwolle'],
                ['field_app', 'stuecklisten']),
            self::def('flooring', 'ausbau', 'Bodenleger / Parkett', 'tile_stone',
                ['Parkett', 'Laminat', 'Vinyl', 'Zubehör'],
                ['Eiche Landhausdiele', 'Vinylplanke', 'Trittschalldämmung'],
                ['field_app']),
            self::def('carpenter', 'holz_metall', 'Tischler / Schreiner', 'installer',
                ['Möbel', 'Türen', 'Fensterholz', 'Platten'],
                ['Einbauschrank', 'Innentür CPL', 'Arbeitsplatte'],
                ['stuecklisten', 'field_app']),
            self::def('locksmith', 'holz_metall', 'Metallbauer / Schlosser', 'installer',
                ['Geländer', 'Tore', 'Stahlbau'],
                ['Treppengeländer Stahl', 'Gartentor', 'Schweißarbeit Std.'],
                ['field_app', 'stuecklisten']),
            self::def('glazier', 'holz_metall', 'Glaser', 'fensterbau',
                ['Isolierglas', 'Spiegel', 'Duschen'],
                ['ESG 8 mm Zuschnitt', 'Isolierglas 4/16/4', 'Duschabtrennung'],
                ['field_app', 'maintenance']),
            self::def('windows', 'holz_metall', 'Fenster- / Türenbauer', 'fensterbau',
                ['Fenster', 'Türen', 'Beschläge', 'Montage'],
                ['Kunststofffenster 3-fach', 'Haustür Aluminium', 'Komplettmontage Sanierung'],
                ['field_app', 'maintenance', 'servicevertraege', 'assistant']),
            self::def('roofer', 'bau', 'Dachdecker', 'installer',
                ['Ziegel', 'Abdichtung', 'Dachfenster'],
                ['Tondachziegel', 'Flachdachabdichtung', 'Dachrinnenreinigung'],
                ['field_app', 'maintenance']),
            self::def('mason', 'bau', 'Maurer / Hochbau', 'installer',
                ['Mauerwerk', 'Putz', 'Beton'],
                ['Ziegelmauerwerk m²', 'Innenputz', 'Fundament'],
                ['field_app', 'controlling']),
            self::def('scaffolding', 'bau', 'Gerüstbauer', 'installer',
                ['Gerüstmiete', 'Aufbau', 'Abbau'],
                ['Fassadengerüst Woche', 'Aufbau/Abbau Pauschale'],
                ['field_app']),
            self::def('insulator', 'bau', 'Wärme- / Kälteschutz', 'installer',
                ['WDVS', 'Dämmung', 'Brandschutz'],
                ['Fassadendämmung EPS', 'Kellerdeckendämmung'],
                ['field_app']),
            self::def('pool', 'garten', 'Poolbauer / Schwimmbadtechnik', 'pool',
                ['Becken', 'Technik', 'Chemie', 'Abdeckung'],
                ['Fertigbecken 8x4', 'Sandfilteranlage', 'Poolfolie'],
                ['maintenance', 'servicevertraege', 'website', 'pos']),
            self::def('landscaper', 'garten', 'Garten- / Landschaftsbau', 'pool',
                ['Pflaster', 'Pflanzen', 'Pflege'],
                ['Pflasterung m²', 'Heckenpflege', 'Rasenneuanlage'],
                ['field_app', 'maintenance']),
            self::def('sunscreens', 'garten', 'Rollladen- / Sonnenschutz', 'fensterbau',
                ['Rollläden', 'Raffstore', 'Markisen'],
                ['Aufsatzrollladen', 'Raffstore 2000 mm', 'Insektenschutz'],
                ['field_app', 'maintenance']),
            self::def('trade', 'handel', 'Handelsbetrieb / Fachhandel', 'installer',
                ['Verkauf', 'Zubehör', 'Dienstleistung'],
                ['Handelsware A', 'Lieferung', 'Beratungspauschale'],
                ['pos', 'preispflege', 'kundenpreise', 'mehrlager', 'inventur']),
            self::def('wholesale', 'handel', 'Großhandel', 'installer',
                ['Sortiment A', 'Sortiment B', 'Logistik'],
                ['Palette Ware', 'Kommissionierung', 'Spedition'],
                ['mehrlager', 'disposition', 'inventur', 'datev']),
            self::def('sanitary_trade', 'handel', 'Sanitär- / Heizungsfachhandel', 'installer',
                ['Armaturen', 'Heizung', 'Ersatzteile'],
                ['Waschtischarmatur', 'Heizkörper', 'Ersatzdichtung'],
                ['pos', 'kundenpreise', 'disposition']),
            self::def('auto', 'kfz', 'Kfz-Techniker / Werkstatt', 'installer',
                ['Wartung', 'Reifen', 'Ersatzteile'],
                ['Inspektion klein', 'Reifenwechsel', 'Ölfilter'],
                ['pos', 'maintenance', 'chargen']),
            self::def('it_service', 'dienstleistung', 'IT- / Elektroservice', 'installer',
                ['Service', 'Hardware', 'Vertrag'],
                ['Stundensatz Techniker', 'PC-Wartung', 'Netzwerkdose'],
                ['servicevertraege', 'mail', 'assistant']),
            self::def('facility', 'dienstleistung', 'Gebäudereinigung / Facility', 'installer',
                ['Reinigung', 'Pflege', 'Winterdienst'],
                ['Unterhaltsreinigung m²', 'Glasreinigung', 'Winterdienst Pauschale'],
                ['servicevertraege', 'field_app']),
            self::def('general', 'handel', 'Allgemein / Sonstige Branche', 'installer',
                ['Leistungen', 'Material', 'Sonstiges'],
                ['Arbeitsstunde', 'Materialpauschale', 'Anfahrt'],
                ['mail', 'assistant']),
        ];
    }

    /**
     * @param list<string> $categories
     * @param list<string> $articles
     * @param list<string> $premium
     * @return array<string, mixed>
     */
    private static function def(
        string $key,
        string $group,
        string $label,
        string $maintenanceProfile,
        array $categories,
        array $articles,
        array $premium
    ): array {
        return [
            'key' => $key,
            'group' => $group,
            'label' => $label,
            'maintenance_profile' => $maintenanceProfile,
            'categories' => $categories,
            'sample_articles' => $articles,
            'recommended_premium' => $premium,
            'demo_company' => $label . ' Muster GmbH',
            'demo_city' => 'Wien',
        ];
    }
}
