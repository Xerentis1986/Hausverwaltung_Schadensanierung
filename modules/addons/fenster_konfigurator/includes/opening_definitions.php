<?php
/**
 * Teilungsarten, Elementformen & Öffnungsvarianten (Inoutic/DIN-Prinzip)
 */
class OpeningDefinitions
{
    /** @return array<string, array<string, mixed>> */
    public static function shapes(): array
    {
        return [
            'rechteck' => ['label' => 'Rechteck', 'sort' => 10],
            'rundbogen' => ['label' => 'Rundbogen', 'sort' => 20],
            'stichbogen' => ['label' => 'Stichbogen', 'sort' => 30],
            'dreieck' => ['label' => 'Giebel / Dreieck', 'sort' => 40],
            'trapez_unten_schmal' => ['label' => 'Trapez (unten schmal)', 'sort' => 50],
            'trapez_oben_schmal' => ['label' => 'Trapez (oben schmal)', 'sort' => 60],
            'sechseck' => ['label' => 'Sechseck / Erker', 'sort' => 70],
        ];
    }

    public static function shapeLabel(string $code): string
    {
        return self::shapes()[$code]['label'] ?? $code;
    }

    /** @return array<string, array<string, mixed>> */
    public static function divisions(): array
    {
        return [
            'teilig_1' => [
                'label' => '1-teilig',
                'sashes' => 1,
                'layout' => ['cols' => 1, 'rows' => 1],
                'hint' => 'Ein Feld – Fest, Kipp, Dreh oder Dreh-Kipp',
            ],
            'teilig_2_vert' => [
                'label' => '2-teilig mit Pfosten',
                'sashes' => 2,
                'layout' => ['cols' => 2, 'rows' => 1, 'mullion' => true],
                'hint' => 'Dreh-Kipp mit Pfosten (nebeneinander)',
            ],
            'teilig_2_stulp' => [
                'label' => '2-teilig Stulp',
                'sashes' => 2,
                'layout' => ['cols' => 2, 'rows' => 1, 'stulp' => true],
                'defaults' => ['stulp_passive', 'stulp_active'],
                'hint' => 'Stulpfenster – Flügel treffen ohne Pfosten',
            ],
            'teilig_2_fest_dk' => [
                'label' => '2-teilig Fest + Dreh-Kipp',
                'sashes' => 2,
                'layout' => ['cols' => 2, 'rows' => 1, 'mullion' => true],
                'defaults' => ['fest', 'dreh_kipp_re'],
                'hint' => 'Festverglasung mit Dreh-Kipp',
            ],
            'teilig_2_hor' => [
                'label' => '2-teilig (übereinander / Kämpfer)',
                'sashes' => 2,
                'layout' => ['cols' => 1, 'rows' => 2],
                'hint' => 'Ober- und Unterlicht',
            ],
            'teilig_3_vert' => [
                'label' => '3-teilig (nebeneinander)',
                'sashes' => 3,
                'layout' => ['cols' => 3, 'rows' => 1],
            ],
            'teilig_3_fest_mitte' => [
                'label' => '3-teilig mit festem Mittelfeld',
                'sashes' => 3,
                'layout' => ['cols' => 3, 'rows' => 1],
                'defaults' => ['dreh_kipp_li', 'fest', 'dreh_kipp_re'],
            ],
            'teilig_4_vert' => [
                'label' => '4-teilig (nebeneinander)',
                'sashes' => 4,
                'layout' => ['cols' => 4, 'rows' => 1],
            ],
            'teilig_1_oberlicht' => [
                'label' => 'Dreh-Kipp mit Oberlicht (Kipp)',
                'sashes' => 2,
                'layout' => ['cols' => 1, 'rows' => 2, 'row_heights' => [0.28, 0.72]],
                'defaults' => ['kipp', 'dreh_kipp_re'],
                'hint' => 'Oberlicht kippbar, darunter Dreh-Kipp',
            ],
            'teilig_1_unterlicht' => [
                'label' => 'Dreh-Kipp mit festverglaster Brüstung',
                'sashes' => 2,
                'layout' => ['cols' => 1, 'rows' => 2, 'row_heights' => [0.72, 0.28]],
                'defaults' => ['dreh_kipp_re', 'fest'],
                'hint' => 'Festverglasung unten (Brüstung)',
            ],
            'teilig_2_oberlicht' => [
                'label' => '2-teilig mit Oberlicht',
                'sashes' => 3,
                'layout' => ['cols' => 2, 'rows' => 2, 'row_heights' => [0.28, 0.72], 'span_top' => 2],
                'defaults' => ['fest', 'stulp_passive', 'stulp_active'],
            ],
            'teilig_2_psk' => [
                'label' => 'Parallelschiebe-Kipp (PSK)',
                'sashes' => 2,
                'layout' => ['cols' => 2, 'rows' => 1],
                'defaults' => ['fest', 'psk_re'],
                'hint' => 'Fest + Schiebe-Kipp-Element',
            ],
            'teilig_2_hst' => [
                'label' => 'Hebe-Schiebe (2-teilig)',
                'sashes' => 2,
                'layout' => ['cols' => 2, 'rows' => 1],
                'defaults' => ['fest', 'hst_re'],
            ],
            'teilig_4_falz' => [
                'label' => 'Falttür / Faltelement (4-teilig)',
                'sashes' => 4,
                'layout' => ['cols' => 4, 'rows' => 1],
                'defaults' => ['falz_li', 'falz_li', 'falz_re', 'dreh_re'],
                'hint' => 'Falzelement mit Anschlag',
            ],
        ];
    }

    /** @return array<string, array<string, mixed>> */
    public static function openings(): array
    {
        $f = 'fenster';
        $t = 'tuer';
        $b = [$f, $t];

        return [
            // —— Fest ——
            'fest' => [
                'label' => 'Festverglasung',
                'group' => 'Fest',
                'products' => $b,
                'symbol' => 'fest',
            ],

            // —— Fenster Dreh/Kipp ——
            'kipp' => [
                'label' => 'Kippfenster',
                'group' => 'Fenster',
                'products' => [$f],
                'symbol' => 'kipp',
            ],
            'dreh_li' => [
                'label' => 'Drehfenster links',
                'group' => 'Fenster',
                'products' => [$f],
                'symbol' => 'dreh',
                'hinge' => 'left',
            ],
            'dreh_re' => [
                'label' => 'Drehfenster rechts',
                'group' => 'Fenster',
                'products' => [$f],
                'symbol' => 'dreh',
                'hinge' => 'right',
            ],
            'dreh_kipp_li' => [
                'label' => 'Dreh-Kipp links',
                'group' => 'Fenster',
                'products' => [$f],
                'symbol' => 'dreh_kipp',
                'hinge' => 'left',
                'handle' => true,
            ],
            'dreh_kipp_re' => [
                'label' => 'Dreh-Kipp rechts',
                'group' => 'Fenster',
                'products' => [$f],
                'symbol' => 'dreh_kipp',
                'hinge' => 'right',
                'handle' => true,
            ],
            'klapp' => [
                'label' => 'Klappfenster (Ausenrahm-Kipp)',
                'group' => 'Fenster',
                'products' => [$f],
                'symbol' => 'klapp',
            ],
            'schwing' => [
                'label' => 'Schwingfenster (Pivot)',
                'group' => 'Fenster',
                'products' => [$f],
                'symbol' => 'schwing',
            ],

            // —— Stulp ——
            'stulp_passive' => [
                'label' => 'Stulp – Nebenflügel (passiv)',
                'group' => 'Stulp',
                'products' => [$f],
                'symbol' => 'stulp_passive',
                'hinge' => 'left',
            ],
            'stulp_active' => [
                'label' => 'Stulp – Anschlagflügel (aktiv)',
                'group' => 'Stulp',
                'products' => [$f],
                'symbol' => 'stulp_active',
                'hinge' => 'right',
                'handle' => true,
            ],
            // Legacy-Alias
            'stulp' => [
                'label' => 'Stulp (Nebenflügel)',
                'group' => 'Stulp',
                'products' => [$f],
                'symbol' => 'stulp_passive',
                'hinge' => 'left',
            ],

            // —— Schiebe / Hebe ——
            'schiebe_li' => [
                'label' => 'Schiebeflügel nach links',
                'group' => 'Schieben',
                'products' => [$f, $t],
                'symbol' => 'schiebe',
                'dir' => 'left',
            ],
            'schiebe_re' => [
                'label' => 'Schiebeflügel nach rechts',
                'group' => 'Schieben',
                'products' => [$f, $t],
                'symbol' => 'schiebe',
                'dir' => 'right',
                'handle' => true,
            ],
            'psk_li' => [
                'label' => 'Parallelschiebe-Kipp links',
                'group' => 'Schieben',
                'products' => [$f, $t],
                'symbol' => 'psk',
                'dir' => 'left',
                'handle' => true,
            ],
            'psk_re' => [
                'label' => 'Parallelschiebe-Kipp rechts',
                'group' => 'Schieben',
                'products' => [$f, $t],
                'symbol' => 'psk',
                'dir' => 'right',
                'handle' => true,
            ],
            'hst_li' => [
                'label' => 'Hebe-Schiebe nach links',
                'group' => 'Schieben',
                'products' => [$f, $t],
                'symbol' => 'hebe_schiebe',
                'dir' => 'left',
                'handle' => true,
            ],
            'hst_re' => [
                'label' => 'Hebe-Schiebe nach rechts (HST)',
                'group' => 'Schieben',
                'products' => [$f, $t],
                'symbol' => 'hebe_schiebe',
                'dir' => 'right',
                'handle' => true,
            ],
            'hebe_schiebe' => [
                'label' => 'Hebe-Schiebe',
                'group' => 'Schieben',
                'products' => [$f, $t],
                'symbol' => 'hebe_schiebe',
                'dir' => 'right',
                'handle' => true,
            ],
            'parallel_kipp' => [
                'label' => 'Parallel-Schiebe-Kipp',
                'group' => 'Schieben',
                'products' => [$f],
                'symbol' => 'psk',
                'dir' => 'right',
                'handle' => true,
            ],

            // —— Türen ——
            'tuer_dreh_li_in' => [
                'label' => 'Tür Dreh links (innen öffnend)',
                'group' => 'Tür',
                'products' => [$t],
                'symbol' => 'dreh',
                'hinge' => 'left',
                'handle' => true,
            ],
            'tuer_dreh_re_in' => [
                'label' => 'Tür Dreh rechts (innen öffnend)',
                'group' => 'Tür',
                'products' => [$t],
                'symbol' => 'dreh',
                'hinge' => 'right',
                'handle' => true,
            ],
            'tuer_dreh_li_out' => [
                'label' => 'Tür Dreh links (außen öffnend)',
                'group' => 'Tür',
                'products' => [$t],
                'symbol' => 'dreh',
                'hinge' => 'left',
                'handle' => true,
            ],
            'tuer_dreh_re_out' => [
                'label' => 'Tür Dreh rechts (außen öffnend)',
                'group' => 'Tür',
                'products' => [$t],
                'symbol' => 'dreh',
                'hinge' => 'right',
                'handle' => true,
            ],
            'tuer_falz' => [
                'label' => 'Falttür',
                'group' => 'Tür',
                'products' => [$t],
                'symbol' => 'falz',
                'dir' => 'right',
                'handle' => true,
            ],
            'falz_li' => [
                'label' => 'Faltteil (links)',
                'group' => 'Tür',
                'products' => [$t],
                'symbol' => 'falz',
                'dir' => 'left',
            ],
            'falz_re' => [
                'label' => 'Faltteil (rechts)',
                'group' => 'Tür',
                'products' => [$t],
                'symbol' => 'falz',
                'dir' => 'right',
                'handle' => true,
            ],
            'tuer_pendel' => [
                'label' => 'Pendeltür',
                'group' => 'Tür',
                'products' => [$t],
                'symbol' => 'pendel',
                'handle' => true,
            ],
            'tuer_schiebe' => [
                'label' => 'Schiebetür',
                'group' => 'Tür',
                'products' => [$t],
                'symbol' => 'schiebe',
                'dir' => 'right',
                'handle' => true,
            ],
            'tuer_hebe_schiebe' => [
                'label' => 'Hebeschiebetür (HST)',
                'group' => 'Tür',
                'products' => [$t],
                'symbol' => 'hebe_schiebe',
                'dir' => 'right',
                'handle' => true,
            ],
            'tuer_fest' => [
                'label' => 'Festelement / Seitenteil',
                'group' => 'Tür',
                'products' => [$t],
                'symbol' => 'fest',
            ],
        ];
    }

    /** @return array<string, array{code: string, label: string, group: string}[]> */
    public static function openingOptionsGrouped(string $productType): array
    {
        $groups = [];
        foreach (self::openings() as $code => $def) {
            if (!in_array($productType, $def['products'] ?? [], true)) {
                continue;
            }
            $group = (string) ($def['group'] ?? 'Sonstige');
            if (!isset($groups[$group])) {
                $groups[$group] = [];
            }
            $groups[$group][] = [
                'code' => $code,
                'label' => $def['label'],
                'group' => $group,
            ];
        }
        return $groups;
    }

    public static function getOpeningDef(string $code): array
    {
        $all = self::openings();
        if (isset($all[$code])) {
            return $all[$code];
        }
        // Legacy-Mapping
        $legacy = [
            'dreh_kipp_re' => 'dreh_kipp_re',
            'parallel_kipp' => 'psk_re',
        ];
        $mapped = $legacy[$code] ?? 'fest';
        return $all[$mapped] ?? ['label' => $code, 'symbol' => 'fest', 'products' => ['fenster', 'tuer']];
    }

    public static function divisionLabel(string $code): string
    {
        return self::divisions()[$code]['label'] ?? $code;
    }

    public static function openingLabel(string $code): string
    {
        return self::getOpeningDef($code)['label'] ?? $code;
    }

    /**
     * @return array<int, string>
     */
    public static function defaultSashesForDivision(string $divisionCode, string $productType): array
    {
        $div = self::divisions()[$divisionCode] ?? null;
        if (!$div) {
            return ['dreh_kipp_re'];
        }
        if (!empty($div['defaults']) && is_array($div['defaults'])) {
            return $div['defaults'];
        }
        $n = (int) ($div['sashes'] ?? 1);
        $fallback = $productType === 'tuer' ? 'tuer_dreh_re_in' : 'dreh_kipp_re';
        $out = [];
        for ($i = 0; $i < $n; $i++) {
            $out[] = $fallback;
        }
        return $out;
    }

    public static function sashCountForDivision(string $code): int
    {
        $div = self::divisions()[$code] ?? null;
        return $div ? (int) ($div['sashes'] ?? 1) : 1;
    }

    /**
     * @return array<int, array{code: string, label: string}>
     */
    public static function openingOptionsForProduct(string $productType): array
    {
        $out = [];
        foreach (self::openingOptionsGrouped($productType) as $items) {
            foreach ($items as $item) {
                $out[] = $item;
            }
        }
        return $out;
    }

    /**
     * @param mixed $raw
     * @return array<int, string>
     */
    public static function normalizeOpeningSashes($raw, string $divisionCode, string $productType): array
    {
        $expected = self::sashCountForDivision($divisionCode);
        $defaults = self::defaultSashesForDivision($divisionCode, $productType);
        $list = [];
        if (is_string($raw) && $raw !== '') {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : (preg_split('/\s*,\s*/', $raw) ?: []);
        }
        if (!is_array($raw)) {
            $raw = [];
        }
        $openings = self::openings();
        for ($i = 0; $i < $expected; $i++) {
            $code = (string) ($raw[$i] ?? $defaults[$i] ?? 'fest');
            if (!isset($openings[$code])) {
                $code = $defaults[$i] ?? ($productType === 'tuer' ? 'tuer_dreh_re_in' : 'dreh_kipp_re');
            }
            $list[] = $code;
        }
        return $list;
    }
}
