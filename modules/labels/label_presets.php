<?php
/**
 * System-Vorlagen für Artikeletiketten (Dymo, Brother, Avery, Zebra, Generic)
 */

class LabelPresets
{
    public static function placeholderList(): array
    {
        return [
            '{article_number}' => 'Artikelnummer',
            '{name}' => 'Bezeichnung',
            '{description}' => 'Beschreibung',
            '{barcode}' => 'EAN/GTIN',
            '{selling_price}' => 'Verkaufspreis Brutto',
            '{selling_price_gross}' => 'Verkaufspreis Brutto',
            '{selling_price_net}' => 'Verkaufspreis Netto',
            '{selling_price_label}' => 'Preis Brutto + Netto (zweizeilig)',
            '{purchase_price}' => 'Einkaufspreis',
            '{unit}' => 'Einheit',
            '{storage_location}' => 'Lagerplatz',
            '{category}' => 'Kategorie',
            '{company_name}' => 'Firmenname',
            '{print_date}' => 'Druckdatum',
            '{quantity}' => 'Menge',
        ];
    }

    /** @var array<string, string> Alte Vorlagennamen → sheet_preset-Schlüssel */
    private static function legacyBrotherPresetKeys(): array
    {
        return [
            'Brother DK-11201 29×90 mm' => 'brother_dk11201',
            'Brother DK-22205 62×40 mm' => 'brother_dk22205_62x40',
        ];
    }

    public static function defaultLayout(): array
    {
        return self::standardProductLayout(62, 40);
    }

    public static function all(): array
    {
        return array_merge(
            self::brotherQl600Presets(),
            self::otherBrandPresets()
        );
    }

    /**
     * Alle Brother QL-600 DK-Rollen (Endlos + Einzeletiketten laut Brother-Supportliste).
     */
    public static function brotherQl600Presets(): array
    {
        $presets = [];
        $dieCut = [
            ['DK-11219', 12, 12, 'micro'],
            ['DK-11204', 17, 54, 'narrow'],
            ['DK-11203', 17, 87, 'narrow_tall'],
            ['DK-11221', 23, 23, 'micro'],
            ['DK-11218', 24, 24, 'micro'],
            ['DK-11209', 29, 62, 'compact'],
            ['DK-11201', 29, 90, 'vertical'],
            ['DK-11208', 38, 90, 'standard_tall'],
            ['DK-11207', 58, 58, 'square'],
            ['DK-11202', 62, 100, 'standard_tall'],
        ];
        foreach ($dieCut as [$dk, $w, $h, $profile]) {
            $presets[] = self::brotherPreset($dk, $w, $h, self::layoutProfile($profile, $w, $h), [
                'media' => 'Einzeletikett',
            ]);
        }

        $continuous = [
            ['DK-22214', 12, 40, 'micro', 'Endlos · Papier 12 mm'],
            ['DK-22210', 29, 62, 'compact', 'Endlos · Papier 29 mm'],
            ['DK-22210', 29, 90, 'vertical', 'Endlos · Papier 29 mm (lang)'],
            ['DK-22211', 29, 62, 'compact', 'Endlos · Folie 29 mm'],
            ['DK-22225', 38, 90, 'standard_tall', 'Endlos · Papier 38 mm'],
            ['DK-22223', 50, 30, 'compact', 'Endlos · Papier 50 mm'],
            ['DK-N55224', 54, 40, 'standard', 'Endlos · Papier 54 mm (klebefrei)'],
            ['DK-22205', 62, 29, 'compact', 'Endlos · Papier 62 mm'],
            ['DK-22205', 62, 40, 'standard', 'Endlos · Papier 62 mm', true],
            ['DK-22205', 62, 50, 'standard', 'Endlos · Papier 62 mm (hoch)'],
            ['DK-22205', 62, 100, 'standard_tall', 'Endlos · Papier 62 mm (lang)'],
            ['DK-22212', 62, 40, 'standard', 'Endlos · Folie 62 mm'],
            ['DK-22113', 62, 40, 'standard', 'Endlos · Folie 62 mm (transparent)'],
            ['DK-22606', 62, 40, 'standard', 'Endlos · Folie 62 mm (gelb)'],
            ['DK-44205', 62, 40, 'standard', 'Endlos · Papier 62 mm (abziehbar)'],
            ['DK-44605', 62, 40, 'standard', 'Endlos · Papier 62 mm (gelb, abziehbar)'],
        ];
        foreach ($continuous as $row) {
            $dk = $row[0];
            $w = $row[1];
            $h = $row[2];
            $profile = $row[3];
            $suffix = $row[4];
            $isDefault = !empty($row[5]);
            $presets[] = self::brotherPreset(
                $dk,
                $w,
                $h,
                self::layoutProfile($profile, $w, $h),
                [
                    'media' => $suffix,
                    'is_default' => $isDefault,
                ]
            );
        }

        return $presets;
    }

    private static function otherBrandPresets(): array
    {
        $base = self::defaultLayout();
        return [
            [
                'name' => 'Dymo LabelWriter 54×25 mm',
                'width_mm' => 54, 'height_mm' => 25,
                'output_modes' => ['pdf', 'zpl'],
                'sheet_preset' => null,
                'layout' => self::scaleLayout($base, 62, 40, 54, 25),
            ],
            [
                'name' => 'Dymo 89×28 mm (Adress)',
                'width_mm' => 89, 'height_mm' => 28,
                'output_modes' => ['pdf', 'zpl'],
                'sheet_preset' => null,
                'layout' => self::scaleLayout($base, 62, 40, 89, 28),
            ],
            [
                'name' => 'Avery Zweckform L7160 (63,5×38,1 mm)',
                'width_mm' => 63.5, 'height_mm' => 38.1,
                'output_modes' => ['pdf'],
                'sheet_preset' => 'avery_l7160',
                'sheet_config' => [
                    'page_width' => 210, 'page_height' => 297,
                    'cols' => 3, 'rows' => 7,
                    'margin_left' => 7, 'margin_top' => 15.5,
                    'gap_x' => 2.5, 'gap_y' => 0,
                ],
                'layout' => self::scaleLayout($base, 62, 40, 63.5, 38.1),
            ],
            [
                'name' => 'Avery L7163 (99,1×38,1 mm)',
                'width_mm' => 99.1, 'height_mm' => 38.1,
                'output_modes' => ['pdf'],
                'sheet_preset' => 'avery_l7163',
                'sheet_config' => [
                    'page_width' => 210, 'page_height' => 297,
                    'cols' => 3, 'rows' => 7,
                    'margin_left' => 5, 'margin_top' => 15,
                    'gap_x' => 2.5, 'gap_y' => 0,
                ],
                'layout' => self::scaleLayout($base, 62, 40, 99.1, 38.1),
            ],
            [
                'name' => 'Zebra 57×32 mm',
                'width_mm' => 57, 'height_mm' => 32,
                'output_modes' => ['pdf', 'zpl'],
                'sheet_preset' => null,
                'layout' => self::scaleLayout($base, 62, 40, 57, 32),
            ],
            [
                'name' => 'Zebra 100×50 mm',
                'width_mm' => 100, 'height_mm' => 50,
                'output_modes' => ['pdf', 'zpl'],
                'sheet_preset' => null,
                'layout' => self::scaleLayout($base, 62, 40, 100, 50),
            ],
            [
                'name' => 'Generic 40×30 mm',
                'width_mm' => 40, 'height_mm'  => 30,
                'output_modes' => ['pdf', 'zpl'],
                'sheet_preset' => null,
                'layout' => self::scaleLayout($base, 62, 40, 40, 30),
            ],
            [
                'name' => 'Generic 50×30 mm',
                'width_mm' => 50, 'height_mm' => 30,
                'output_modes' => ['pdf', 'zpl'],
                'sheet_preset' => null,
                'layout' => self::scaleLayout($base, 62, 40, 50, 30),
            ],
        ];
    }

    private static function brotherPreset(string $dk, float $w, float $h, array $layout, array $extra = []): array
    {
        $media = trim((string)($extra['media'] ?? 'Einzeletikett'));
        $sizeLabel = self::formatSize($w, $h);
        $presetKey = self::brotherPresetKey($dk, $w, $h);
        $name = 'Brother QL-600 · ' . $dk . ' · ' . $sizeLabel;
        if ($media !== 'Einzeletikett') {
            $name .= ' (' . $media . ')';
        }

        return [
            'name' => $name,
            'width_mm' => $w,
            'height_mm' => $h,
            'output_modes' => ['pdf', 'zpl'],
            'sheet_preset' => $presetKey,
            'layout' => $layout,
            'is_default' => !empty($extra['is_default']),
            'brother_dk' => $dk,
        ];
    }

    private static function brotherPresetKey(string $dk, float $w, float $h): string
    {
        $dkSlug = strtolower(preg_replace('/[^a-z0-9]+/i', '', $dk));
        return 'brother_' . $dkSlug . '_' . (int)round($w) . 'x' . (int)round($h);
    }

    private static function formatSize(float $w, float $h): string
    {
        $fw = rtrim(rtrim(number_format($w, 1, '.', ''), '0'), '.');
        $fh = rtrim(rtrim(number_format($h, 1, '.', ''), '0'), '.');
        return $fw . '×' . $fh . ' mm';
    }

    private static function layoutProfile(string $profile, float $w, float $h): array
    {
        switch ($profile) {
            case 'micro':
                return self::microLayout($w, $h);
            case 'narrow':
                return self::narrowLayout($w, $h);
            case 'narrow_tall':
                return self::narrowTallLayout($w, $h);
            case 'compact':
                return self::compactLayout($w, $h);
            case 'vertical':
                return self::verticalLayout($w, $h);
            case 'square':
                return self::squareLayout($w, $h);
            case 'standard_tall':
                return self::scaleLayout(self::standardProductLayout(62, 40), 62, 40, $w, $h);
            case 'standard':
            default:
                return self::standardProductLayout($w, $h);
        }
    }

    private static function standardProductLayout(float $w, float $h): array
    {
        $margin = max(1.5, min(2, $w * 0.03));
        $innerW = max(8, $w - ($margin * 2));
        return [
            'elements' => [
                [
                    'id' => 'name',
                    'type' => 'text',
                    'x' => $margin, 'y' => $margin, 'w' => $innerW, 'h' => max(6, $h * 0.22),
                    'fontSize' => $h <= 30 ? 7 : 9, 'align' => 'left', 'bold' => true,
                    'content' => '{name}',
                ],
                [
                    'id' => 'artno',
                    'type' => 'text',
                    'x' => $margin, 'y' => $margin + max(6, $h * 0.22), 'w' => $innerW, 'h' => max(4, $h * 0.12),
                    'fontSize' => 7, 'align' => 'left', 'bold' => false,
                    'content' => 'Art.-Nr. {article_number}',
                ],
                [
                    'id' => 'price',
                    'type' => 'text',
                    'x' => $margin, 'y' => $margin + max(10, $h * 0.36), 'w' => min($innerW, $w * 0.55), 'h' => max(7, $h * 0.22),
                    'fontSize' => $h <= 30 ? 8 : 10, 'align' => 'left', 'bold' => true,
                    'retailPrice' => true,
                    'content' => '{selling_price_label}',
                ],
                [
                    'id' => 'bc',
                    'type' => 'barcode',
                    'x' => $margin, 'y' => $margin + max(18, $h * 0.58), 'w' => $innerW, 'h' => max(8, $h * 0.34),
                    'source' => 'auto', 'format' => 'auto',
                ],
            ],
        ];
    }

    private static function microLayout(float $w, float $h): array
    {
        if ($w <= 13) {
            return [
                'elements' => [
                    [
                        'id' => 'bc', 'type' => 'barcode',
                        'x' => 0.5, 'y' => 0.5, 'w' => $w - 1, 'h' => $h - 1,
                        'source' => 'auto', 'format' => 'auto',
                    ],
                ],
            ];
        }

        return [
            'elements' => [
                [
                    'id' => 'name', 'type' => 'text',
                    'x' => 1, 'y' => 1, 'w' => $w - 2, 'h' => max(4, $h * 0.28),
                    'fontSize' => 6, 'align' => 'center', 'bold' => true,
                    'content' => '{name}',
                ],
                [
                    'id' => 'bc', 'type' => 'barcode',
                    'x' => 1, 'y' => max(5, $h * 0.3), 'w' => $w - 2, 'h' => max(8, $h * 0.45),
                    'source' => 'auto', 'format' => 'auto',
                ],
                [
                    'id' => 'price', 'type' => 'text',
                    'x' => 1, 'y' => max(14, $h * 0.78), 'w' => $w - 2, 'h' => max(4, $h * 0.18),
                    'fontSize' => 7, 'align' => 'center', 'bold' => true,
                    'retailPrice' => true,
                    'content' => '{selling_price_label}',
                ],
            ],
        ];
    }

    private static function narrowLayout(float $w, float $h): array
    {
        return [
            'elements' => [
                [
                    'id' => 'name', 'type' => 'text',
                    'x' => 0.5, 'y' => 1, 'w' => $w - 1, 'h' => max(10, $h * 0.22),
                    'fontSize' => 6, 'align' => 'left', 'bold' => true,
                    'content' => '{name}',
                ],
                [
                    'id' => 'artno', 'type' => 'text',
                    'x' => 0.5, 'y' => max(11, $h * 0.24), 'w' => $w - 1, 'h' => 4,
                    'fontSize' => 5, 'align' => 'left', 'bold' => false,
                    'content' => '{article_number}',
                ],
                [
                    'id' => 'price', 'type' => 'text',
                    'x' => 0.5, 'y' => max(16, $h * 0.34), 'w' => $w - 1, 'h' => max(8, $h * 0.18),
                    'fontSize' => 7, 'align' => 'left', 'bold' => true,
                    'retailPrice' => true,
                    'content' => '{selling_price_label}',
                ],
                [
                    'id' => 'bc', 'type' => 'barcode',
                    'x' => 0.5, 'y' => max(26, $h * 0.54), 'w' => $w - 1, 'h' => max(12, $h * 0.4),
                    'source' => 'auto', 'format' => 'auto',
                ],
            ],
        ];
    }

    private static function narrowTallLayout(float $w, float $h): array
    {
        return self::narrowLayout($w, $h);
    }

    private static function compactLayout(float $w, float $h): array
    {
        return self::scaleLayout(self::standardProductLayout(62, 40), 62, 40, $w, $h, 0.85);
    }

    private static function verticalLayout(float $w = 29, float $h = 90): array
    {
        $innerW = max(8, $w - 2);
        return [
            'elements' => [
                [
                    'id' => 'name', 'type' => 'text',
                    'x' => 1, 'y' => 2, 'w' => $innerW, 'h' => max(14, $h * 0.2),
                    'fontSize' => 7, 'align' => 'center', 'bold' => true,
                    'content' => '{name}',
                ],
                [
                    'id' => 'artno', 'type' => 'text',
                    'x' => 1, 'y' => max(16, $h * 0.22), 'w' => $innerW, 'h' => 5,
                    'fontSize' => 6, 'align' => 'center', 'bold' => false,
                    'content' => 'Art.-Nr. {article_number}',
                ],
                [
                    'id' => 'bc', 'type' => 'barcode',
                    'x' => 1, 'y' => max(22, $h * 0.32), 'w' => $innerW, 'h' => max(16, $h * 0.28),
                    'source' => 'auto', 'format' => 'auto',
                ],
                [
                    'id' => 'price', 'type' => 'text',
                    'x' => 1, 'y' => max(52, $h * 0.72), 'w' => $innerW, 'h' => max(10, $h * 0.2),
                    'fontSize' => 9, 'align' => 'center', 'bold' => true,
                    'retailPrice' => true,
                    'content' => '{selling_price_label}',
                ],
            ],
        ];
    }

    private static function squareLayout(float $w, float $h): array
    {
        $size = min($w, $h);
        return [
            'elements' => [
                [
                    'id' => 'name', 'type' => 'text',
                    'x' => 2, 'y' => 2, 'w' => $size - 4, 'h' => max(10, $size * 0.22),
                    'fontSize' => 8, 'align' => 'center', 'bold' => true,
                    'content' => '{name}',
                ],
                [
                    'id' => 'price', 'type' => 'text',
                    'x' => 2, 'y' => max(12, $size * 0.24), 'w' => $size - 4, 'h' => max(10, $size * 0.18),
                    'fontSize' => 10, 'align' => 'center', 'bold' => true,
                    'retailPrice' => true,
                    'content' => '{selling_price_label}',
                ],
                [
                    'id' => 'bc', 'type' => 'barcode',
                    'x' => 2, 'y' => max(24, $size * 0.46), 'w' => $size - 4, 'h' => max(16, $size * 0.48),
                    'source' => 'auto', 'format' => 'auto',
                ],
            ],
        ];
    }

    private static function scaleLayout(array $layout, float $refW, float $refH, float $targetW, float $targetH, ?float $fontScale = null): array
    {
        $sx = $targetW / $refW;
        $sy = $targetH / $refH;
        $fs = $fontScale ?? min($sx, $sy);
        $elements = [];
        foreach ($layout['elements'] ?? [] as $el) {
            $e = $el;
            $e['x'] = round((float)($el['x'] ?? 0) * $sx, 1);
            $e['y'] = round((float)($el['y'] ?? 0) * $sy, 1);
            $e['w'] = round((float)($el['w'] ?? 0) * $sx, 1);
            $e['h'] = round((float)($el['h'] ?? 0) * $sy, 1);
            if (isset($el['fontSize'])) {
                $e['fontSize'] = max(5, round((float)$el['fontSize'] * $fs, 1));
            }
            $elements[] = $e;
        }
        return ['elements' => $elements];
    }

    public static function seedIfEmpty($db): void
    {
        $row = $db->fetchOne('SELECT COUNT(*) AS c FROM article_label_templates');
        if ((int)($row['c'] ?? 0) > 0) {
            return;
        }
        self::insertPresets($db, self::all());
    }

    public static function syncMissingSystemPresets($db): int
    {
        $existingKeys = [];
        $rows = $db->fetchAll('SELECT name, sheet_preset FROM article_label_templates WHERE is_system = 1');
        foreach ($rows as $row) {
            if (!empty($row['sheet_preset'])) {
                $existingKeys[(string)$row['sheet_preset']] = true;
            }
            $existingKeys[(string)$row['name']] = true;
        }
        foreach (self::legacyBrotherPresetKeys() as $legacyName => $presetKey) {
            if (!empty($existingKeys[$legacyName]) && empty($existingKeys[$presetKey])) {
                $existingKeys[$presetKey] = true;
            }
        }

        $missing = [];
        foreach (self::all() as $preset) {
            $key = (string)($preset['sheet_preset'] ?? '');
            $name = (string)($preset['name'] ?? '');
            if ($key !== '' && !empty($existingKeys[$key])) {
                continue;
            }
            if ($name !== '' && !empty($existingKeys[$name])) {
                continue;
            }
            $missing[] = $preset;
        }

        if ($missing === []) {
            return 0;
        }

        $hasDefault = (bool)$db->fetchOne('SELECT id FROM article_label_templates WHERE is_default = 1 LIMIT 1');
        foreach ($missing as $preset) {
            if (!empty($preset['is_default'])) {
                $preset['is_default'] = $hasDefault ? 0 : 1;
                if (!$hasDefault) {
                    $hasDefault = true;
                }
            }
        }

        self::insertPresets($db, $missing);
        return count($missing);
    }

    private static function insertPresets($db, array $presets): void
    {
        foreach ($presets as $preset) {
            $db->insert('article_label_templates', [
                'name' => $preset['name'],
                'width_mm' => $preset['width_mm'],
                'height_mm' => $preset['height_mm'],
                'layout_json' => json_encode($preset['layout'], JSON_UNESCAPED_UNICODE),
                'output_modes' => json_encode($preset['output_modes'] ?? ['pdf', 'zpl']),
                'sheet_preset' => $preset['sheet_preset'] ?? null,
                'sheet_config' => isset($preset['sheet_config']) ? json_encode($preset['sheet_config']) : null,
                'is_system' => 1,
                'is_default' => !empty($preset['is_default']) ? 1 : 0,
            ]);
        }
    }
}
