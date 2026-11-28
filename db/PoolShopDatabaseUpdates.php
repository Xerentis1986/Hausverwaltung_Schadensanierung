<?php
/**
 * Pool-Shop DB-Updates 2.20.0 – 2.22.0 (aus MasterDesk Pro)
 */
trait PoolShopDatabaseUpdates {
    private function updateTo2230() {
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS pool_shop_categories (
            id INT AUTO_INCREMENT PRIMARY KEY,
            title VARCHAR(200) NOT NULL,
            slug VARCHAR(80) NOT NULL,
            teaser VARCHAR(500) NULL,
            description MEDIUMTEXT NULL,
            sort_order INT NOT NULL DEFAULT 0,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            min_length_m DECIMAL(6,2) NOT NULL DEFAULT 2,
            max_length_m DECIMAL(6,2) NOT NULL DEFAULT 25,
            min_width_m DECIMAL(6,2) NOT NULL DEFAULT 2,
            max_width_m DECIMAL(6,2) NOT NULL DEFAULT 15,
            min_depth_m DECIMAL(5,2) NOT NULL DEFAULT 1,
            max_depth_m DECIMAL(5,2) NOT NULL DEFAULT 2.5,
            default_length_m DECIMAL(6,2) NOT NULL DEFAULT 8,
            default_width_m DECIMAL(6,2) NOT NULL DEFAULT 4,
            default_depth_m DECIMAL(5,2) NOT NULL DEFAULT 1.35,
            depth_reference_m DECIMAL(5,2) NOT NULL DEFAULT 1.2,
            depth_surcharge_per_m_per_m2 DECIMAL(12,2) NOT NULL DEFAULT 200,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uq_pool_shop_cat_slug (slug),
            INDEX idx_pool_shop_cat_active (is_active, sort_order)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS pool_shop_items (
            id INT AUTO_INCREMENT PRIMARY KEY,
            category_id INT NOT NULL,
            kind ENUM('pool_variant','package','extra') NOT NULL DEFAULT 'pool_variant',
            title VARCHAR(255) NOT NULL,
            slug VARCHAR(80) NOT NULL,
            description TEXT NULL,
            article_id INT NULL,
            price_mode ENUM('from_article','fixed','per_sqm_water') NOT NULL DEFAULT 'fixed',
            price_fixed DECIMAL(12,2) NOT NULL DEFAULT 0,
            price_per_sqm DECIMAL(12,2) NOT NULL DEFAULT 0,
            min_bill_surface_m2 DECIMAL(10,2) NOT NULL DEFAULT 15,
            sort_order INT NOT NULL DEFAULT 0,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_pool_shop_item_cat (category_id, kind, is_active, sort_order),
            INDEX idx_pool_shop_item_article (article_id),
            CONSTRAINT fk_pool_shop_item_category FOREIGN KEY (category_id) REFERENCES pool_shop_categories(id) ON DELETE CASCADE,
            CONSTRAINT fk_pool_shop_item_article FOREIGN KEY (article_id) REFERENCES articles(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $defaults = [
            ['pool_shop_hero_title', 'Planen Sie Ihren Wunsch-Pool mit unserem Pool-Konfigurator'],
            ['pool_shop_hero_subtitle', 'Mit wenigen Klicks Ihr Becken oder Zubehör konfigurieren – Gesamtpreis sofort sichtbar, keine versteckten Kosten.'],
            ['pool_shop_checklist', json_encode([
                'Komplettset + Randsteine + Abdeckung = Poolbau mit System',
                'Individuelle Maße und Ausstattung',
                'Beratung und Angebot direkt aus einer Hand',
            ], JSON_UNESCAPED_UNICODE)],
        ];
        foreach ($defaults as $row) {
            $k = $row[0];
            $v = $row[1];
            if (!$this->tableExists('company_settings')) {
                continue;
            }
            $exists = $this->fetchOne("SELECT id FROM company_settings WHERE setting_key = ?", [$k]);
            if (!$exists) {
                $this->insert('company_settings', [
                    'setting_key' => $k,
                    'setting_value' => $v,
                ]);
            }
        }

        $cnt = $this->fetchOne('SELECT COUNT(*) AS c FROM pool_shop_categories');
        if ($cnt && (int)$cnt['c'] === 0) {
            $seed = [
                ['Komplettset mit Gewebefolie 1,5 mm (vor Ort verlegt)', 'komplettset-gewebe', 'Komplettset mit Gewebefolie 1,5 mm vor Ort verlegt'],
                ['Komplettset mit Einhängefolie 0,8 / 0,9 mm', 'komplettset-einhaenge', 'Material bis auf Foliensack, Einhängefolie nach Maß'],
                ['Lagernde Komplettsets mit Einhängefolie 0,9 mm', 'komplettset-lagernd', 'Schnell verfügbar – feste Set-Kombinationen'],
                ['Styroporstein-Konfigurator mit Technik', 'styropor-technik', 'Wände und Technikschacht – optional Stufen'],
                ['Stangenabdeckung', 'stangenabdeckung', 'Kindersichere Abdeckung für Ihr Becken'],
                ['Randsteine passend zu Beckensets', 'randsteine', 'Passende Umrandung zu Ihrem Pool'],
            ];
            $sort = 0;
            foreach ($seed as $row) {
                $sort++;
                $this->insert('pool_shop_categories', [
                    'title' => $row[0],
                    'slug' => $row[1],
                    'teaser' => $row[2],
                    'description' => '<p>Konfigurieren Sie Maße und Ausstattung. Alle Preise und Artikel können im CRM unter <strong>Pool-Konfigurator</strong> angepasst werden.</p>',
                    'sort_order' => $sort,
                    'is_active' => 1,
                ]);
            }
            $cats = $this->fetchAll('SELECT id, slug FROM pool_shop_categories ORDER BY id');
            foreach ($cats as $c) {
                $cid = (int)$c['id'];
                $this->insert('pool_shop_items', [
                    'category_id' => $cid,
                    'kind' => 'pool_variant',
                    'title' => 'Standard-Ausführung (' . $c['slug'] . ')',
                    'slug' => 'variant-' . $c['slug'],
                    'price_mode' => 'per_sqm_water',
                    'price_per_sqm' => 400 + $cid * 15,
                    'min_bill_surface_m2' => 15,
                    'sort_order' => 1,
                    'is_active' => 1,
                ]);
                $this->insert('pool_shop_items', [
                    'category_id' => $cid,
                    'kind' => 'package',
                    'title' => 'Technik-Paket Komfort',
                    'slug' => 'paket-komfort-' . $cid,
                    'price_mode' => 'fixed',
                    'price_fixed' => 5200,
                    'min_bill_surface_m2' => 0,
                    'sort_order' => 10,
                    'is_active' => 1,
                ]);
                $this->insert('pool_shop_items', [
                    'category_id' => $cid,
                    'kind' => 'extra',
                    'title' => 'LED-Scheinwerfer',
                    'slug' => 'extra-led-' . $cid,
                    'price_mode' => 'fixed',
                    'price_fixed' => 1200,
                    'min_bill_surface_m2' => 0,
                    'sort_order' => 20,
                    'is_active' => 1,
                ]);
                $this->insert('pool_shop_items', [
                    'category_id' => $cid,
                    'kind' => 'extra',
                    'title' => 'Salzelektrolyse',
                    'slug' => 'extra-salz-' . $cid,
                    'price_mode' => 'fixed',
                    'price_fixed' => 2800,
                    'min_bill_surface_m2' => 0,
                    'sort_order' => 21,
                    'is_active' => 1,
                ]);
            }
        }
        error_log('Update 2.23.0: pool_shop_categories, pool_shop_items, pool_shop system_settings.');
    }

    /**
     * Update 2.24.0 – Poolshop: Extra-Gruppen (Radio), Varianten-Maße, Referenzdaten komplettset-gewebe
     */
    private function updateTo2240() {
        if ($this->tableExists('pool_shop_items')) {
            if (!$this->columnExists('pool_shop_items', 'extra_group')) {
                $this->pdo->exec("ALTER TABLE pool_shop_items ADD COLUMN extra_group VARCHAR(80) NULL AFTER description");
            }
            if (!$this->columnExists('pool_shop_items', 'variant_length_m')) {
                $this->pdo->exec("ALTER TABLE pool_shop_items ADD COLUMN variant_length_m DECIMAL(6,2) NULL AFTER extra_group");
            }
            if (!$this->columnExists('pool_shop_items', 'variant_width_m')) {
                $this->pdo->exec("ALTER TABLE pool_shop_items ADD COLUMN variant_width_m DECIMAL(6,2) NULL AFTER variant_length_m");
            }
            if (!$this->columnExists('pool_shop_items', 'variant_depth_m')) {
                $this->pdo->exec("ALTER TABLE pool_shop_items ADD COLUMN variant_depth_m DECIMAL(5,2) NULL AFTER variant_width_m");
            }
        }

        $cat = $this->fetchOne("SELECT id FROM pool_shop_categories WHERE slug = 'komplettset-gewebe' LIMIT 1");
        if (!$cat) {
            error_log('Update 2.24.0: Kategorie komplettset-gewebe fehlt – Schema-Spalten angelegt, kein Re-Seed.');
            return;
        }
        $cid = (int)$cat['id'];

        /** @var float Platzhalter-Basispreis 4×3 m; Aufschläge laut poolandliving.at (Mai 2026, scrapbar). Im Admin anpassen. */
        $baseList = 29990.0;

        $desc = '<p><strong>Komplettes ISO-Poolset mit Folie 1,5 mm, vor Ort verlegt.</strong> Diese Poolsets bestehen aus Styroporsteinen für ein Rechteckbecken mit <strong>1,50 m Tiefe</strong>. Bei einer außenliegenden Treppe sind die Styroporsteine ebenfalls inbegriffen (Material für den Treppen-Unterbau optional wählbar).</p>'
            . '<p>Im Lieferumfang: größenabhängige <strong>Filteranlage</strong> (Pumpe, Filterbehälter, Umschaltventil, Filtersand), <strong>PVC-Einbauteile</strong> (Neptun/Aquareva), <strong>Wand- und Bodenvlies</strong>, <strong>Verrohrungspaket</strong> bei Montage der Technik unmittelbar am Pool.</p>'
            . '<p><strong>Folie:</strong> Alkorplan 2000, 1,5 mm, mehrere Farben; Unterlagsvlies; Treppenvarianten mit rutschfester Folie; salzwasserbeständig. Folie für Becken und Treppe wird <strong>in einem Stück vor Ort verschweißt</strong>.</p>'
            . '<p><strong>Hinweis Stufenbreite / Innendurchmesser</strong> der Treppe (Referenzshop Schritte 4.3–4.6): im Konfigurator vereinfacht – Details und Endmaße werden wie bei Pool &amp; Living nach Bestellung im Plan festgelegt.</p>'
            . '<p><strong>Versand:</strong> kostenlos in Österreich; Deutschland innerhalb des Montagebereichs laut Anbieter zzgl. Speditionspauschale (im Shop angegeben). <strong>Lieferzeit</strong> i. d. R. ca. 10 Werktage (Referenz).</p>'
            . '<p><strong>Wichtig nach Bestellung (Referenz):</strong> Abstimmung Becken &amp; Technik, Maßplan, Aufbau durch Sie; nach Fertigstellung Rohbecken Korrektur der Maße an uns; Folienmontage ca. 6 Wochen nach Plan – Sonderanfertigung, von Rückgabe ausgeschlossen.</p>';

        $teaser = 'Folienverlegung vor Ort inkl. · Alkorplan 2000 1,5 mm · Komplette Filtertechnik · Große Treppenauswahl · Verrohrung im Paket · Maßplan';

        $this->update('pool_shop_categories', [
            'title' => 'Komplettset mit Gewebefolie 1,5 mm (vor Ort verlegt)',
            'teaser' => $teaser,
            'description' => $desc,
            'min_length_m' => 4,
            'max_length_m' => 12,
            'min_width_m' => 3,
            'max_width_m' => 5,
            'min_depth_m' => 1.5,
            'max_depth_m' => 1.5,
            'default_length_m' => 4,
            'default_width_m' => 3,
            'default_depth_m' => 1.5,
            'depth_reference_m' => 1.5,
            'depth_surcharge_per_m_per_m2' => 0,
        ], 'id = ?', [$cid]);

        $this->delete('pool_shop_items', 'category_id = ?', [$cid]);

        $ins = function (array $row) {
            $this->insert('pool_shop_items', $row);
        };

        $sizes = [
            [4, 3, 0],
            [5, 3, 564],
            [6, 3, 1134],
            [7, 3, 1789.20],
            [8, 3, 2593.20],
            [9, 3, 3163.20],
            [6, 3.5, 1621.20],
            [7, 3.5, 2220],
            [8, 3.5, 3051.60],
            [9, 3.5, 4000.80],
            [5, 4, 1522.80],
            [6, 4, 2156.40],
            [7, 4, 3038.40],
            [8, 4, 3826.80],
            [9, 4, 4446],
            [10, 4, 5134.80],
            [12, 4, 6828],
            [10, 5, 6612],
            [12, 5, 8040],
        ];
        $fmtM = static function (float $v): string {
            if (abs($v - round($v)) < 0.001) {
                return (string)(int)round($v);
            }
            return rtrim(rtrim(str_replace('.', ',', number_format($v, 2, '.', '')), '0'), ',');
        };
        $sort = 0;
        foreach ($sizes as $sz) {
            $sort++;
            $Lm = (float)$sz[0];
            $Wm = (float)$sz[1];
            $sur = $sz[2];
            $lLabel = $fmtM($Lm);
            $wLabel = $fmtM($Wm);
            $slugW = str_replace('.', '-', (string)$Wm);
            $slugL = str_replace('.', '-', (string)$Lm);
            $ins([
                'category_id' => $cid,
                'kind' => 'pool_variant',
                'title' => 'Innenmaß ' . $lLabel . ' × ' . $wLabel . ' m',
                'slug' => 'innen-' . $slugL . 'm-' . $slugW . 'm',
                'description' => $sur > 0 ? ('Aufschlag ggü. 4×3 m: +' . number_format($sur, 2, ',', '.') . ' € (Referenz)') : 'Kleinste Standardgröße (Referenz)',
                'extra_group' => null,
                'variant_length_m' => $Lm,
                'variant_width_m' => $Wm,
                'variant_depth_m' => 1.5,
                'article_id' => null,
                'price_mode' => 'fixed',
                'price_fixed' => round($baseList + $sur, 2),
                'price_per_sqm' => 0,
                'min_bill_surface_m2' => 0,
                'sort_order' => $sort,
                'is_active' => 1,
            ]);
        }

        $ins([
            'category_id' => $cid,
            'kind' => 'package',
            'title' => 'Technik & Lieferumfang (Standard-Set)',
            'slug' => 'technik-standard-gewebe',
            'description' => 'Filteranlage, Verrohrungspaket, Einbauteile und Vlies lt. Setbeschreibung – im Platzhalter-Basispreis der Beckengröße enthalten; keine separate Zeile.',
            'extra_group' => null,
            'variant_length_m' => null,
            'variant_width_m' => null,
            'variant_depth_m' => null,
            'article_id' => null,
            'price_mode' => 'fixed',
            'price_fixed' => 0,
            'price_per_sqm' => 0,
            'min_bill_surface_m2' => 0,
            'sort_order' => 5,
            'is_active' => 1,
        ]);

        $x = function (string $kind, string $title, string $slug, float $price, int $sort, ?string $group = null, ?string $subdesc = null) use ($ins, $cid) {
            $ins([
                'category_id' => $cid,
                'kind' => $kind,
                'title' => $title,
                'slug' => $slug,
                'description' => $subdesc,
                'extra_group' => $group,
                'variant_length_m' => null,
                'variant_width_m' => null,
                'variant_depth_m' => null,
                'article_id' => null,
                'price_mode' => 'fixed',
                'price_fixed' => $price,
                'price_per_sqm' => 0,
                'min_bill_surface_m2' => 0,
                'sort_order' => $sort,
                'is_active' => 1,
            ]);
        };

        $so = 100;
        $folieCols = [
            ['Sand', 'sand'], ['Dunkelblau', 'dunkelblau'], ['Hellblau', 'hellblau'], ['Grau', 'grau'],
            ['Weiß', 'weiss'], ['Dunkelgrau', 'dunkelgrau'], ['Türkis', 'tuerkis'],
        ];
        foreach ($folieCols as $fc) {
            $x('extra', 'Folienfarbe: ' . $fc[0], 'folie-' . $fc[1], 0, ++$so, 'folie_farbe');
        }
        $so = 200;
        $x('extra', 'Einbauteile: Standard weiß (wie Set)', 'einbau-weiss-std', 0, ++$so, 'einbau_farbe_set');
        $x('extra', 'Set in Farbe: 1 Skimmer, 3 Düsen, 1 Bodenablauf', 'einbau-farbe-s1331', 120, ++$so, 'einbau_farbe_set');
        $x('extra', 'Set in Farbe: 1 Skimmer, 4 Düsen, 1 Bodenablauf', 'einbau-farbe-s1441', 144, ++$so, 'einbau_farbe_set');
        $x('extra', 'Set in Farbe: 2 Skimmer, 4 Düsen, 1 Bodenablauf', 'einbau-farbe-s2441', 204, ++$so, 'einbau_farbe_set');
        $x('extra', 'Set in Farbe: 2 Skimmer, 5 Düsen, 1 Bodenablauf', 'einbau-farbe-s2551', 228, ++$so, 'einbau_farbe_set');
        $x('extra', 'Set in Farbe: 2 Skimmer, 6 Düsen, 1 Bodenablauf', 'einbau-farbe-s2661', 252, ++$so, 'einbau_farbe_set');

        $so = 300;
        foreach (['Beige', 'Dunkelgrau', 'Grau', 'Hellblau'] as $col) {
            $x('extra', 'Sichtfarbe Einbauteile: ' . $col, 'sichtfarbe-' . strtolower($col), 0, ++$so, 'einbau_sichtfarbe');
        }

        $so = 400;
        $x('extra', 'Skimmer: Standard vom Set', 'hl-skim-std', 0, ++$so, 'hl_skimmer');
        $x('extra', '1× High-Level-Skimmer (Breite bis 3,25 m)', 'hl-skim-1', 210, ++$so, 'hl_skimmer');
        $x('extra', '2× High-Level-Skimmer (Breite bis 5,00 m)', 'hl-skim-2', 420, ++$so, 'hl_skimmer');

        $so = 500;
        $x('extra', 'Kein HL-Skimmer in Sichtfarbe', 'hl-skim-f-0', 0, ++$so, 'hl_skimmer_f');
        $x('extra', '1× High-Level-Skimmer in Sichtfarbe', 'hl-skim-f-1', 198, ++$so, 'hl_skimmer_f');
        $x('extra', '2× High-Level-Skimmer in Sichtfarbe', 'hl-skim-f-2', 396, ++$so, 'hl_skimmer_f');

        $so = 600;
        $x('extra', 'Kein Scheinwerfer (weißes Sichtteil)', 'sw-w-0', 0, ++$so, 'scheinwerfer_weiss');
        $x('extra', '1× Scheinwerfer 300 W / 12 V, weiß', 'sw-w-h300-1', 285.60, ++$so, 'scheinwerfer_weiss');
        $x('extra', '2× Scheinwerfer 300 W / 12 V, weiß', 'sw-w-h300-2', 572.40, ++$so, 'scheinwerfer_weiss');
        $x('extra', '3× Scheinwerfer 300 W / 12 V, weiß', 'sw-w-h300-3', 858.00, ++$so, 'scheinwerfer_weiss');
        $x('extra', '1× Scheinwerfer LED, weiß', 'sw-w-led-1', 258.00, ++$so, 'scheinwerfer_weiss');
        $x('extra', '2× Scheinwerfer LED, weiß', 'sw-w-led-2', 450.00, ++$so, 'scheinwerfer_weiss');
        $x('extra', '3× Scheinwerfer LED, weiß', 'sw-w-led-3', 679.20, ++$so, 'scheinwerfer_weiss');
        $x('extra', '1× Scheinwerfer LED RGB m. Fernbedienung', 'sw-w-rgb-1', 358.80, ++$so, 'scheinwerfer_weiss');
        $x('extra', '2× Scheinwerfer LED RGB m. Fernbedienung', 'sw-w-rgb-2', 650.40, ++$so, 'scheinwerfer_weiss');
        $x('extra', '3× Scheinwerfer LED RGB m. Fernbedienung', 'sw-w-rgb-3', 979.20, ++$so, 'scheinwerfer_weiss');

        $so = 700;
        $x('extra', 'Kein Scheinwerfer (Sichtteile in Farbe)', 'sw-f-0', 0, ++$so, 'scheinwerfer_farbe');
        $x('extra', '1× Scheinwerfer 300 W / 12 V (Sichtteil Farbe)', 'sw-f-h300-1', 384.00, ++$so, 'scheinwerfer_farbe');
        $x('extra', '2× Scheinwerfer 300 W / 12 V (Sichtteil Farbe)', 'sw-f-h300-2', 768.00, ++$so, 'scheinwerfer_farbe');
        $x('extra', '3× Scheinwerfer 300 W / 12 V (Sichtteil Farbe)', 'sw-f-h300-3', 1152.00, ++$so, 'scheinwerfer_farbe');
        $x('extra', '1× Scheinwerfer LED (Sichtteil Farbe)', 'sw-f-led-1', 340.80, ++$so, 'scheinwerfer_farbe');
        $x('extra', '2× Scheinwerfer LED (Sichtteil Farbe)', 'sw-f-led-2', 612.00, ++$so, 'scheinwerfer_farbe');
        $x('extra', '3× Scheinwerfer LED (Sichtteil Farbe)', 'sw-f-led-3', 922.80, ++$so, 'scheinwerfer_farbe');
        $x('extra', '1× Scheinwerfer LED RGB (Sichtteil Farbe)', 'sw-f-rgb-1', 474.00, ++$so, 'scheinwerfer_farbe');
        $x('extra', '2× Scheinwerfer LED RGB (Sichtteil Farbe)', 'sw-f-rgb-2', 880.80, ++$so, 'scheinwerfer_farbe');
        $x('extra', '3× Scheinwerfer LED RGB (Sichtteil Farbe)', 'sw-f-rgb-3', 1326.00, ++$so, 'scheinwerfer_farbe');

        $so = 800;
        $x('extra', 'Einstieg: keine Treppe (nur Folie / Leiter optional)', 'tr-mod-kein', 0, ++$so, 'treppe_modus');
        $x('extra', 'Treppe: Folie 1,5 mm ohne Unterbaumaterial', 'tr-mod-ohne-u', 0, ++$so, 'treppe_modus');
        $x('extra', 'Treppe: Folie mit Styropor-Unterbau-Stufen', 'tr-mod-mit-u', 0, ++$so, 'treppe_modus');

        $so = 810;
        $tOhne = [1134, 1248, 1080, 1248, 960, 0, 1296, 1296, 0, 1296];
        $tMit = [1896, 1723.20, 1576.80, 1705.20, 1431.60, 0, 2074.80, 2001.60, 0, 2098.80];
        for ($i = 1; $i <= 10; $i++) {
            $p = $tOhne[$i - 1];
            $x('extra', 'Treppenart ohne Unterbau: Treppe ' . $i . ($p > 0 ? '' : ' (Referenz: kein Aufpreis)'), 'tr-o-' . $i, $p, ++$so, 'treppe_detail_ohne');
        }
        for ($i = 1; $i <= 10; $i++) {
            $p = $tMit[$i - 1];
            $x('extra', 'Treppenart mit Unterbau: Treppe ' . $i . ($p > 0 ? '' : ' (Referenz: kein Aufpreis)'), 'tr-m-' . $i, $p, ++$so, 'treppe_detail_mit');
        }

        $so = 900;
        $x('extra', 'Leiter: keine', 'leiter-keine', 0, ++$so, 'leiter');
        $x('extra', 'Leiter 1', 'leiter-1', 256.80, ++$so, 'leiter');
        $x('extra', 'Leiter 2', 'leiter-2', 274.80, ++$so, 'leiter');
        $x('extra', 'Leiter 3', 'leiter-3', 940.80, ++$so, 'leiter');

        $so = 1000;
        $x('extra', 'UVC: keine', 'uvc-keine', 0, ++$so, 'uvc');
        $x('extra', 'Blue Lagoon UVC 75 W mit Ozon', 'uvc-bl-ozon', 670.38, ++$so, 'uvc');
        $x('extra', 'Blue Lagoon UV-C Tech 4 ALL 75 W (Salz & Chlor)', 'uvc-tech4', 339.00, ++$so, 'uvc');

        $so = 1100;
        $x('extra', 'Dosier/Salz: keine', 'dos-keine', 0, ++$so, 'dosierung_salz');
        $x('extra', 'Dosieranlage EF 265 (pH + Chlor)', 'dos-ef265', 1089.60, ++$so, 'dosierung_salz');
        $x('extra', 'Salzanlage Simpleo SX10 – 10 g/h bis 50 m³', 'salz-sx10', 755.28, ++$so, 'dosierung_salz');
        $x('extra', 'Salzanlage Simpleo SX15 – 15 g/h bis 75 m³', 'salz-sx15', 810.00, ++$so, 'dosierung_salz');
        $x('extra', 'Salzanlage Simpleo SX20 – 20 g/h bis 100 m³', 'salz-sx20', 843.60, ++$so, 'dosierung_salz');
        $x('extra', 'Salzanlage Simpleo MX10pH – 10 g/h bis 50 m³', 'salz-mx10ph', 1290.00, ++$so, 'dosierung_salz');
        $x('extra', 'Salzanlage Simpleo MX15pH – 15 g/h bis 75 m³', 'salz-mx15ph', 1416.00, ++$so, 'dosierung_salz');
        $x('extra', 'Salzanlage Simpleo MX20pH – 20 g/h bis 100 m³', 'salz-mx20ph', 1454.40, ++$so, 'dosierung_salz');
        $x('extra', 'Salzanlage Simpleo MX10pH/Rx – 10 g/h bis 50 m³', 'salz-mx10rx', 1578.00, ++$so, 'dosierung_salz');
        $x('extra', 'Salzanlage Simpleo MX15pH/Rx – 15 g/h bis 75 m³', 'salz-mx15rx', 1650.00, ++$so, 'dosierung_salz');
        $x('extra', 'Salzanlage Simpleo MX20pH/Rx – 20 g/h bis 100 m³', 'salz-mx20rx', 1699.20, ++$so, 'dosierung_salz');

        $so = 1200;
        $x('extra', 'Gegenstrom: keine', 'gs-keine', 0, ++$so, 'gegenstrom');
        $x('extra', 'Sport ST 700', 'gs-st700', 1590.00, ++$so, 'gegenstrom');
        $x('extra', 'Sport ST 3000', 'gs-st3000', 1299.60, ++$so, 'gegenstrom');
        $x('extra', 'Sport ST 4000', 'gs-st4000', 1500.00, ++$so, 'gegenstrom');
        $x('extra', 'Speck Badu Smart', 'gs-badu', 3060.00, ++$so, 'gegenstrom');
        $x('extra', 'Einbausatz Gegenstromanlage Neptun ST (optional)', 'gs-neptun-einbau', 224.40, ++$so, null);

        $so = 1300;
        $x('extra', 'Technikschacht: keiner', 'schacht-kein', 0, ++$so, 'technikschacht');
        $schacht = [2 => 491.71, '2.5' => 525.89, '2.75' => 542.98, 3 => 560.06, '3.25' => 577.15, '3.5' => 594.24, '3.75' => 611.33, 4 => 628.42, '4.25' => 645.50, '4.5' => 662.59, 5 => 696.77, '5.5' => 730.94, 6 => 765.12];
        foreach ($schacht as $m => $pr) {
            $x('extra', 'Technikschacht Styropor ' . str_replace('.', ',', (string)$m) . ' m', 'schacht-' . str_replace('.', '-', (string)$m), $pr, ++$so, 'technikschacht');
        }

        $so = 1400;
        $x('extra', 'Keine Wärmepumpe', 'wp-keine', 0, ++$so, 'waermepumpe');
        $x('extra', 'Fairland Inverter CL65 – 7 kW / 230 V (bis ca. 15 m³)', 'wp-cl65', 1426.80, ++$so, 'waermepumpe');
        $x('extra', 'PX11 Inverter – 11 kW / 230 V (bis ca. 20–25 m³)', 'wp-px11a', 1824.00, ++$so, 'waermepumpe');
        $x('extra', 'PX14 Inverter – 14 kW / 230 V (bis ca. 30–35 m³)', 'wp-px14', 1944.00, ++$so, 'waermepumpe');
        $x('extra', 'PX17 Inverter – 17 kW / 230 V (bis ca. 45 m³)', 'wp-px17', 2136.00, ++$so, 'waermepumpe');
        $x('extra', 'PX21 Inverter – 21 kW / 230 V (bis ca. 50 m³)', 'wp-px21', 2616.00, ++$so, 'waermepumpe');
        $x('extra', 'PX 25T/30 Inverter – 25 kW / 400 V (bis ca. 65 m³)', 'wp-px25t', 6120.00, ++$so, 'waermepumpe');
        $x('extra', 'PX 30T/32 Inverter – 30 kW / 400 V (100–175 m³)', 'wp-px30t', 6300.00, ++$so, 'waermepumpe');

        $so = 1490;
        $x('extra', 'Anfahrt Folie: nicht anwendbar / nach Vereinbarung', 'reise-na', 0, ++$so, 'reisekosten');
        $so = 1500;
        $x('extra', 'Anfahrt Folie: Stockerau bis 50 km', 'reise-50', 180, ++$so, 'reisekosten');
        $x('extra', 'Anfahrt Folie: Stockerau bis 100 km', 'reise-100', 360, ++$so, 'reisekosten');
        $x('extra', 'Anfahrt Folie: Stockerau bis 200 km', 'reise-200', 720, ++$so, 'reisekosten');
        $x('extra', 'Anfahrt Folie: Stockerau bis 350 km', 'reise-350', 1260, ++$so, 'reisekosten');
        $x('extra', 'Anfahrt Folie: Stockerau bis 500 km', 'reise-500', 1800, ++$so, 'reisekosten');

        $so = 1600;
        $x('extra', 'Verrohrung Einbauteile außen um den Pool', 'mont-aussen', 600, ++$so, null);
        $x('extra', 'Verrohrung Filtertechnik', 'mont-filter', 900, ++$so, null);
        $x('extra', 'Montage Wärmepumpe', 'mont-wp', 420, ++$so, null);
        $x('extra', 'Montage UVC-Anlage', 'mont-uvc', 300, ++$so, null);
        $x('extra', 'Montage Dosier- oder Salzanlage', 'mont-dos', 360, ++$so, null);
        $x('extra', 'Montage Gegenstromanlage', 'mont-gs', 360, ++$so, null);

        $so = 1700;
        $x('extra', 'Bypass Wärmepumpe', 'zu-bp-wp', 60, ++$so, null);
        $x('extra', 'Bypass Dosier/Salz', 'zu-bp-dos', 60, ++$so, null);
        $x('extra', 'Bypass UVC', 'zu-bp-uvc', 60, ++$so, null);
        $x('extra', 'Sprühkleber 8 Stk. (bis ca. 6×3 m)', 'zu-spray-8', 151.80, ++$so, null);
        $x('extra', 'Sprühkleber 12 Stk. (bis ca. 8×4 m)', 'zu-spray-12', 227.40, ++$so, null);
        $x('extra', 'Sprühkleber 16 Stk. (bis ca. 10×5 m)', 'zu-spray-16', 303.60, ++$so, null);

        error_log('Update 2.24.0: pool_shop_items extra_group/variant_*, komplettset-gewebe neu befüllt (Basispreis-Platzhalter ' . $baseList . ').');
    }

    /**
     * Update 2.25.0 – Poolshop: Referenzdaten Einhängefolie 120 cm, lagernde Sets, Styropor 150 cm, Stangenabdeckung, Randsteine (poolandliving.at).
     */
    private function updateTo2250() {
        if (!$this->tableExists('pool_shop_items')) {
            return;
        }
        $S = require __DIR__ . '/pool_shop_seed_2220.php';
        $this->poolShop2220Einhaenge($S);
        $this->poolShop2220Lagernd();
        $this->poolShop2220StyroporTechnik($S);
        $this->poolShop2220Stangenabdeckung($S);
        $this->poolShop2220Randsteine($S);
        error_log('Update 2.25.0: Poolshop Kategorien komplettset-einhaenge, komplettset-lagernd, styropor-technik, stangenabdeckung, randsteine neu befüllt.');
    }

    private function poolShop2220FmtM(float $v): string {
        if (abs($v - round($v)) < 0.001) {
            return (string)(int)round($v);
        }
        return rtrim(rtrim(str_replace('.', ',', number_format($v, 2, '.', '')), '0'), ',');
    }

    /**
     * @param callable(array):void $ins insert callback
     * @param callable(string,string,string,float,int,?string,?string):void $x extra callback
     */
    private function poolShop2220Einhaenge(array $S): void {
        $cat = $this->fetchOne("SELECT id FROM pool_shop_categories WHERE slug = 'komplettset-einhaenge' LIMIT 1");
        if (!$cat) {
            return;
        }
        $cid = (int)$cat['id'];
        $baseList = 24990.0;
        $desc = '<p><strong>Komplettset mit Einhängefolie 0,8 oder 0,9 mm, Wasserseite 120 cm</strong> (Referenz: Pool &amp; Living, Art. 15600-120). Optional Styroporsteine für die Poolwände; Folie und Treppe in einem Stück; Einhängeprofil PVC inklusive; Filteranlage, Einbauteile weiß, Vlies, Verrohrungspaket bei Technik am Pool.</p>'
            . '<p><strong>Hinweis:</strong> 0,9 mm Aufpreis ist im Konfigurator als <strong>pauschaler Mittelwert</strong> abgebildet; im Referenzshop hängt der exakte Betrag von der Beckengröße ab. Styropor-Wände bitte in der passenden Größe zur gewählten Beckenvariante wählen.</p>'
            . '<p>Versand AT kostenlos; DE zzgl. Pauschale laut Anbieter. Lieferzeit i. d. R. 10–12 Werktage.</p>';
        $teaser = 'Einhängefolie 0,8 / 0,9 mm · Höhe 120 cm · Technik inkl. · Treppen & Optionen · Maßplan';
        $this->update('pool_shop_categories', [
            'title' => 'Komplettset mit Einhängefolie 0,8 / 0,9 mm',
            'teaser' => $teaser,
            'description' => $desc,
            'min_length_m' => 2,
            'max_length_m' => 12,
            'min_width_m' => 2,
            'max_width_m' => 5,
            'min_depth_m' => 1.2,
            'max_depth_m' => 1.2,
            'default_length_m' => 4,
            'default_width_m' => 3,
            'default_depth_m' => 1.2,
            'depth_reference_m' => 1.2,
            'depth_surcharge_per_m_per_m2' => 0,
        ], 'id = ?', [$cid]);

        $this->delete('pool_shop_items', 'category_id = ?', [$cid]);
        $ins = function (array $row) {
            $this->insert('pool_shop_items', $row);
        };
        $sort = 0;
        $sizes = $S['einhaenge_sizes'];
        $styro = $S['einhaenge_styropor'];
        foreach ($sizes as $idx => $sz) {
            $sort++;
            $Lm = (float)$sz[0];
            $Wm = (float)$sz[1];
            $sur = (float)$sz[2];
            $lLabel = $this->poolShop2220FmtM($Lm);
            $wLabel = $this->poolShop2220FmtM($Wm);
            $slugW = str_replace('.', '-', (string)$Wm);
            $slugL = str_replace('.', '-', (string)$Lm);
            $ins([
                'category_id' => $cid,
                'kind' => 'pool_variant',
                'title' => 'Innenmaß ' . $lLabel . ' × ' . $wLabel . ' m',
                'slug' => 'innen-' . $slugL . 'm-' . $slugW . 'm',
                'description' => $sur > 0 ? ('Aufschlag ggü. 2×2 m: +' . number_format($sur, 2, ',', '.') . ' €') : 'Kleinste Standardgröße (Referenz)',
                'extra_group' => null,
                'variant_length_m' => $Lm,
                'variant_width_m' => $Wm,
                'variant_depth_m' => 1.2,
                'article_id' => null,
                'price_mode' => 'fixed',
                'price_fixed' => round($baseList + $sur, 2),
                'price_per_sqm' => 0,
                'min_bill_surface_m2' => 0,
                'sort_order' => $sort,
                'is_active' => 1,
            ]);
        }

        $ins([
            'category_id' => $cid,
            'kind' => 'package',
            'title' => 'Technik & Lieferumfang (Standard-Set)',
            'slug' => 'technik-standard-einhaenge',
            'description' => 'Filteranlage, Verrohrung, Einbauteile, Vlies lt. Setbeschreibung – im Basispreis der Beckengröße enthalten.',
            'extra_group' => null,
            'variant_length_m' => null,
            'variant_width_m' => null,
            'variant_depth_m' => null,
            'article_id' => null,
            'price_mode' => 'fixed',
            'price_fixed' => 0,
            'price_per_sqm' => 0,
            'min_bill_surface_m2' => 0,
            'sort_order' => 5,
            'is_active' => 1,
        ]);

        $x = function (string $kind, string $title, string $slug, float $price, int $sort, ?string $group = null, ?string $subdesc = null) use ($ins, $cid) {
            $ins([
                'category_id' => $cid,
                'kind' => $kind,
                'title' => $title,
                'slug' => $slug,
                'description' => $subdesc,
                'extra_group' => $group,
                'variant_length_m' => null,
                'variant_width_m' => null,
                'variant_depth_m' => null,
                'article_id' => null,
                'price_mode' => 'fixed',
                'price_fixed' => $price,
                'price_per_sqm' => 0,
                'min_bill_surface_m2' => 0,
                'sort_order' => $sort,
                'is_active' => 1,
            ]);
        };

        $so = 100;
        $x('extra', 'Folienstärke: 0,8 mm (im Set)', 'folie-08', 0, ++$so, 'folie_staerke');
        $x('extra', 'Folienstärke: 0,9 mm (Mittelwert-Aufpreis, siehe Beschreibung)', 'folie-09', 302.40, ++$so, 'folie_staerke', 'Exakter Aufpreis im Referenzshop größenabhängig.');
        $so = 200;
        foreach ([['Beige', 'beige'], ['Dunkelblau', 'dunkelblau'], ['Hellblau', 'hellblau'], ['Grau', 'grau'], ['Weiß', 'weiss'], ['Dunkelgrau', 'dunkelgrau']] as $fc) {
            $x('extra', 'Folienfarbe: ' . $fc[0], 'folie-' . $fc[1], 0, ++$so, 'folie_farbe');
        }
        $so = 300;
        $x('extra', 'Keine Styroporsteine für Poolwände', 'styropor-nein', 0, ++$so, 'styropor_wand');
        foreach ($sizes as $idx => $sz) {
            $Lm = (float)$sz[0];
            $Wm = (float)$sz[1];
            $pr = (float)$styro[$idx];
            $lLabel = $this->poolShop2220FmtM($Lm);
            $wLabel = $this->poolShop2220FmtM($Wm);
            $slugW = str_replace('.', '-', (string)$Wm);
            $slugL = str_replace('.', '-', (string)$Lm);
            $x('extra', 'Styropor Wände: ' . $lLabel . ' × ' . $wLabel . ' m', 'sty-wand-' . $slugL . '-' . $slugW, $pr, ++$so, 'styropor_wand');
        }

        $so = 400;
        $x('extra', 'Einbauteile: Standard weiß', 'einbau-weiss-std', 0, ++$so, 'einbau_farbe_set');
        $x('extra', 'Set in Farbe: 1 Skimmer, 2 Düsen, 1 Bodenablauf', 'einbau-farbe-s1231', 114, ++$so, 'einbau_farbe_set');
        $x('extra', 'Set in Farbe: 1 Skimmer, 3 Düsen, 1 Bodenablauf', 'einbau-farbe-s1331', 120, ++$so, 'einbau_farbe_set');
        $x('extra', 'Set in Farbe: 1 Skimmer, 4 Düsen, 1 Bodenablauf', 'einbau-farbe-s1441', 132, ++$so, 'einbau_farbe_set');
        $x('extra', 'Set in Farbe: 2 Skimmer, 4 Düsen, 1 Bodenablauf', 'einbau-farbe-s2441', 216, ++$so, 'einbau_farbe_set');
        $x('extra', 'Set in Farbe: 2 Skimmer, 5 Düsen, 1 Bodenablauf', 'einbau-farbe-s2551', 240, ++$so, 'einbau_farbe_set');
        $so = 500;
        foreach (['Hellblau', 'Grau', 'Dunkelgrau', 'Beige'] as $col) {
            $slug = 'sicht-' . strtolower(str_replace(['ä', 'ö', 'ü', 'ß'], ['ae', 'oe', 'ue', 'ss'], $col));
            $x('extra', 'Sichtfarbe Einbauteile: ' . $col, $slug, 0, ++$so, 'einbau_sichtfarbe');
        }
        $so = 600;
        $x('extra', 'Skimmer: kein Zusatz', 'skim-0', 0, ++$so, 'skimmer_extra');
        $x('extra', '1× Skimmer vom Set zusätzlich', 'skim-set-1', 153.60, ++$so, 'skimmer_extra');
        $x('extra', '1× High-Level-Skimmer (Breite bis 3,25 m)', 'skim-hl-1', 210, ++$so, 'skimmer_extra');
        $x('extra', '2× High-Level-Skimmer (Breite bis 5,00 m)', 'skim-hl-2', 420, ++$so, 'skimmer_extra');
        $so = 700;
        $x('extra', 'Skimmer Farbe: kein Zusatz', 'skimf-0', 0, ++$so, 'skimmer_extra_f');
        $x('extra', '1× Skimmer vom Set in Farbe zusätzlich', 'skimf-set-1', 221.40, ++$so, 'skimmer_extra_f');
        $x('extra', '1× High-Level-Skimmer in Farbe', 'skimf-hl-1', 198, ++$so, 'skimmer_extra_f');
        $x('extra', '2× High-Level-Skimmer in Farbe', 'skimf-hl-2', 396, ++$so, 'skimmer_extra_f');
        $so = 800;
        $x('extra', 'Kein Scheinwerfer (weiß)', 'sw-w-0', 0, ++$so, 'scheinwerfer_weiss');
        $x('extra', '1× Scheinwerfer 300 W / 12 V, weiß', 'sw-w-h300-1', 285.60, ++$so, 'scheinwerfer_weiss');
        $x('extra', '2× Scheinwerfer 300 W / 12 V, weiß', 'sw-w-h300-2', 572.40, ++$so, 'scheinwerfer_weiss');
        $x('extra', '1× Scheinwerfer LED, weiß', 'sw-w-led-1', 258.00, ++$so, 'scheinwerfer_weiss');
        $x('extra', '2× Scheinwerfer LED, weiß', 'sw-w-led-2', 450.00, ++$so, 'scheinwerfer_weiss');
        $x('extra', '1× Scheinwerfer LED RGB m. Fernbedienung', 'sw-w-rgb-1', 358.80, ++$so, 'scheinwerfer_weiss');
        $x('extra', '2× Scheinwerfer LED RGB m. Fernbedienung', 'sw-w-rgb-2', 650.40, ++$so, 'scheinwerfer_weiss');
        $so = 900;
        $x('extra', 'Kein Scheinwerfer (Sichtteil Farbe)', 'sw-f-0', 0, ++$so, 'scheinwerfer_farbe');
        $x('extra', '1× Scheinwerfer 300 W / 12 V (Sichtteil Farbe)', 'sw-f-h300-1', 384.00, ++$so, 'scheinwerfer_farbe');
        $x('extra', '2× Scheinwerfer 300 W / 12 V (Sichtteil Farbe)', 'sw-f-h300-2', 768.00, ++$so, 'scheinwerfer_farbe');
        $x('extra', '1× Scheinwerfer LED (Sichtteil Farbe)', 'sw-f-led-1', 474.00, ++$so, 'scheinwerfer_farbe');
        $x('extra', '2× Scheinwerfer LED (Sichtteil Farbe)', 'sw-f-led-2', 880.80, ++$so, 'scheinwerfer_farbe');
        $so = 1000;
        $x('extra', 'Filteranlage: Standard vom Set', 'filt-std', 0, ++$so, 'filter_upgrade');
        $x('extra', '450 mm GFK, Pumpe 6 m³/h', 'filt-450-6', 310.80, ++$so, 'filter_upgrade');
        $x('extra', '500 mm GFK, Pumpe 10 m³/h', 'filt-500-10', 316.80, ++$so, 'filter_upgrade');
        $x('extra', '600 mm GFK, Pumpe 15 m³/h', 'filt-600-15', 398.40, ++$so, 'filter_upgrade');
        $so = 1100;
        $x('extra', 'Keine Treppe', 'tr-kein', 0, ++$so, 'treppe_einh');
        $x('extra', 'Treppe 1 – 3 m', 'tr1-3', 907.20, ++$so, 'treppe_einh');
        $x('extra', 'Treppe 1 – 3,5 m', 'tr1-35', 1054.80, ++$so, 'treppe_einh');
        $x('extra', 'Treppe 1 – 4 m', 'tr1-4', 1201.20, ++$so, 'treppe_einh');
        $x('extra', 'Treppe 1 – 5 m', 'tr1-5', 1495.20, ++$so, 'treppe_einh');
        $x('extra', 'Treppe 2', 'tr2', 1424.40, ++$so, 'treppe_einh');
        $x('extra', 'Treppe 3', 'tr3', 1695.60, ++$so, 'treppe_einh');
        $x('extra', 'Treppe 4', 'tr4', 1424.40, ++$so, 'treppe_einh');
        $x('extra', 'Treppe 5', 'tr5', 1012.80, ++$so, 'treppe_einh');
        $x('extra', 'Treppe 6 (Detail Stufenbreite im Plan)', 'tr6', 0, ++$so, 'treppe_einh');
        $x('extra', 'Treppe 7 – 3 m', 'tr7-3', 1740.00, ++$so, 'treppe_einh');
        $x('extra', 'Treppe 7 – 4 m', 'tr7-4', 2310.00, ++$so, 'treppe_einh');
        $x('extra', 'Treppe 8 – 3 m', 'tr8-3', 1738.80, ++$so, 'treppe_einh');
        $x('extra', 'Treppe 10 – 3 m', 'tr10-3', 1738.80, ++$so, 'treppe_einh');
        $so = 1200;
        $x('extra', 'Leiter: keine', 'leiter-keine', 0, ++$so, 'leiter');
        $x('extra', 'Leiter 1', 'leiter-1', 256.80, ++$so, 'leiter');
        $x('extra', 'Leiter 2', 'leiter-2', 274.80, ++$so, 'leiter');
        $x('extra', 'Leiter 3', 'leiter-3', 940.80, ++$so, 'leiter');
        $so = 1300;
        $x('extra', 'UVC: keine', 'uvc-keine', 0, ++$so, 'uvc');
        $x('extra', 'Blue Lagoon UVC 75 W mit Ozon', 'uvc-ozon', 670.38, ++$so, 'uvc');
        $x('extra', 'Blue Lagoon UVC 75 W', 'uvc-75', 314.40, ++$so, 'uvc');
        $x('extra', 'Blue Lagoon UVC 75 W Salzwasser', 'uvc-salz', 330.00, ++$so, 'uvc');
        $so = 1400;
        $x('extra', 'Dosier/Salz: keine', 'dos-keine', 0, ++$so, 'dosierung_salz');
        $x('extra', 'Dosieranlage BL 530 (pH + Chlor)', 'dos-bl530', 1080.00, ++$so, 'dosierung_salz');
        $x('extra', 'Salzanlage Simpleo SX10', 'salz-sx10', 755.28, ++$so, 'dosierung_salz');
        $x('extra', 'Salzanlage Simpleo SX15', 'salz-sx15', 810.00, ++$so, 'dosierung_salz');
        $x('extra', 'Salzanlage Simpleo SX20', 'salz-sx20', 843.60, ++$so, 'dosierung_salz');
        $x('extra', 'Salzanlage Simpleo MX10pH', 'salz-mx10ph', 1290.00, ++$so, 'dosierung_salz');
        $x('extra', 'Salzanlage Simpleo MX20pH/Rx', 'salz-mx20rx', 1699.20, ++$so, 'dosierung_salz');
        $so = 1500;
        $x('extra', 'Technikschacht: keiner', 'schacht-kein', 0, ++$so, 'technikschacht');
        $schachtE = ['1.25' => 440.40, '1.5' => 457.20, '1.75' => 478.80, 2 => 490.80, '2.25' => 510.00, '2.5' => 525.60, '2.75' => 542.40, 3 => 559.20, '3.25' => 577.20, '3.5' => 594.00, '3.75' => 610.80, 4 => 627.60, '4.25' => 645.60, '4.5' => 662.40, 5 => 696.00, '5.5' => 730.80, 6 => 405.60];
        foreach ($schachtE as $m => $pr) {
            $x('extra', 'Technikschacht Styropor ' . str_replace('.', ',', (string)$m) . ' m', 'schacht-e-' . str_replace('.', '-', (string)$m), $pr, ++$so, 'technikschacht');
        }
        $so = 1600;
        $x('extra', 'Gegenstrom: keine', 'gs-keine', 0, ++$so, 'gegenstrom');
        $x('extra', 'Sport ST 3000', 'gs-st3000', 1300.80, ++$so, 'gegenstrom');
        $x('extra', 'Sport ST 4000', 'gs-st4000', 1500.00, ++$so, 'gegenstrom');
        $x('extra', 'Einbausatz Gegenstrom Neptun ST', 'gs-neptun-einbau', 224.40, ++$so, 'gegenstrom');
        $so = 1700;
        $x('extra', 'Keine Wärmepumpe', 'wp-keine', 0, ++$so, 'waermepumpe');
        $x('extra', 'PX11 Inverter 11 kW / 230 V', 'wp-px11', 1426.80, ++$so, 'waermepumpe');
        $x('extra', 'PX14 Inverter 14 kW / 230 V', 'wp-px14', 1944.00, ++$so, 'waermepumpe');
        $x('extra', 'PX17 Inverter 17 kW / 230 V', 'wp-px17', 2136.00, ++$so, 'waermepumpe');
        $x('extra', 'PX21 Inverter 21 kW / 230 V', 'wp-px21', 2616.00, ++$so, 'waermepumpe');
        $x('extra', 'PX 25T/32 Inverter 400 V', 'wp-px25t', 6120.00, ++$so, 'waermepumpe');
        $x('extra', 'PX 30T/32 Inverter 400 V', 'wp-px30t', 6300.00, ++$so, 'waermepumpe');
        $so = 1800;
        $x('extra', 'Keine Folienmontage', 'folm-0', 0, ++$so, 'folienmontage');
        $x('extra', 'Folienmontage Pool', 'folm-1', 1800.00, ++$so, 'folienmontage');
        $so = 1900;
        $x('extra', 'Anfahrt Folie: keine Pauschale', 'reise-0', 0, ++$so, 'reisekosten');
        $x('extra', 'Anfahrt bis 50 km', 'reise-50', 180, ++$so, 'reisekosten');
        $x('extra', 'Anfahrt bis 100 km', 'reise-100', 360, ++$so, 'reisekosten');
        $x('extra', 'Anfahrt bis 200 km', 'reise-200', 720, ++$so, 'reisekosten');
        $x('extra', 'Anfahrt bis 350 km', 'reise-350', 1260, ++$so, 'reisekosten');
        $x('extra', 'Anfahrt bis 500 km', 'reise-500', 1800, ++$so, 'reisekosten');
        $so = 2000;
        $x('extra', 'Verrohrung außen um den Pool', 'mont-aussen', 600, ++$so, null);
        $x('extra', 'Verrohrung Filtertechnik', 'mont-filter', 900, ++$so, null);
        $x('extra', 'Montage Wärmepumpe', 'mont-wp', 420, ++$so, null);
        $x('extra', 'Montage UVC', 'mont-uvc', 300, ++$so, null);
        $x('extra', 'Montage Dosier/Salz', 'mont-dos', 360, ++$so, null);
        $x('extra', 'Montage Gegenstrom', 'mont-gs', 360, ++$so, null);
        $so = 2100;
        $x('extra', 'Bypass Wärmepumpe', 'zu-bp-wp', 60, ++$so, null);
        $x('extra', 'Bypass Dosier/Salz', 'zu-bp-dos', 60, ++$so, null);
        $x('extra', 'Bypass UVC', 'zu-bp-uvc', 60, ++$so, null);
        $x('extra', 'Sprühkleber 8 Stk.', 'zu-spray-8', 151.80, ++$so, null);
        $x('extra', 'Sprühkleber 12 Stk.', 'zu-spray-12', 227.40, ++$so, null);
        $x('extra', 'Sprühkleber 16 Stk.', 'zu-spray-16', 303.60, ++$so, null);
    }

    private function poolShop2220Lagernd(): void {
        $cat = $this->fetchOne("SELECT id FROM pool_shop_categories WHERE slug = 'komplettset-lagernd' LIMIT 1");
        if (!$cat) {
            return;
        }
        $cid = (int)$cat['id'];
        $base = 28990.0;
        $desc = '<p><strong>Lagernde Komplettsets</strong> mit Einhängefolie <strong>0,9 mm</strong>, Styropor und Technik (Referenz: Pool &amp; Living, Art. 15602). Schnelle Lieferung 5–10 Werktage; Chemie- und Reinigungspaket im Set; kostenloser Versand AT.</p>'
            . '<p>Die verfügbaren Kombinationen aus Beckengröße und Treppenart entsprechen den festen Lagervarianten im Referenzshop.</p>';
        $teaser = '0,9 mm Folie · Lagerware · Filter & Verrohrung · Große Optionsliste';
        $this->update('pool_shop_categories', [
            'title' => 'Lagernde Komplettsets mit Einhängefolie 0,9 mm',
            'teaser' => $teaser,
            'description' => $desc,
            'min_length_m' => 5,
            'max_length_m' => 8,
            'min_width_m' => 3,
            'max_width_m' => 4,
            'min_depth_m' => 1.5,
            'max_depth_m' => 1.5,
            'default_length_m' => 5,
            'default_width_m' => 3,
            'default_depth_m' => 1.5,
            'depth_reference_m' => 1.5,
            'depth_surcharge_per_m_per_m2' => 0,
        ], 'id = ?', [$cid]);

        $this->delete('pool_shop_items', 'category_id = ?', [$cid]);
        $ins = function (array $row) {
            $this->insert('pool_shop_items', $row);
        };
        $rows = [
            ['lag-53-ger', '5×3 m · gerade Treppe m. Sitzbank', 5, 3, 0, 1916.40],
            ['lag-53-inn', '5×3 m · Inneneck-Treppe', 5, 3, 0, 1618.80],
            ['lag-63-inn', '6×3 m · Inneneck-Treppe', 6, 3, 202.80, 1772.40],
            ['lag-73-ger', '7×3 m · gerade Treppe m. Sitzbank', 7, 3, 703.20, 2162.40],
            ['lag-73-inn', '7×3 m · Inneneck-Treppe', 7, 3, 703.20, 1903.20],
            ['lag-735-ger', '7×3,5 m · gerade Treppe m. Sitzbank', 7, 3.5, 948.00, 2622.00],
            ['lag-735-inn', '7×3,5 m · Inneneck-Treppe', 7, 3.5, 948.00, 2035.20],
            ['lag-84-ger', '8×4 m · gerade Treppe m. Sitzbank', 8, 4, 1249.20, 2760.00],
            ['lag-84-inn', '8×4 m · Inneneck-Treppe', 8, 4, 1249.20, 2166.00],
            ['lag-84-breit', '8×4 m · Treppe über ganze Breite', 8, 4, 1249.20, 1987.20],
        ];
        $sort = 0;
        foreach ($rows as $r) {
            $sort++;
            $sur = (float)$r[4] + (float)$r[5];
            $slug = $r[0];
            $ins([
                'category_id' => $cid,
                'kind' => 'pool_variant',
                'title' => $r[1],
                'slug' => $slug,
                'description' => 'Festes Lagerset (Referenz)',
                'extra_group' => null,
                'variant_length_m' => (float)$r[2],
                'variant_width_m' => (float)$r[3],
                'variant_depth_m' => 1.5,
                'article_id' => null,
                'price_mode' => 'fixed',
                'price_fixed' => round($base + $sur, 2),
                'price_per_sqm' => 0,
                'min_bill_surface_m2' => 0,
                'sort_order' => $sort,
                'is_active' => 1,
            ]);
        }

        $ins([
            'category_id' => $cid,
            'kind' => 'package',
            'title' => 'Technik & Setinhalt (Standard)',
            'slug' => 'technik-lagernd',
            'description' => 'Filteranlage, Verrohrung, Einbauteile, Vlies, Zubehörpakete lt. Referenz.',
            'extra_group' => null,
            'variant_length_m' => null,
            'variant_width_m' => null,
            'variant_depth_m' => null,
            'article_id' => null,
            'price_mode' => 'fixed',
            'price_fixed' => 0,
            'price_per_sqm' => 0,
            'min_bill_surface_m2' => 0,
            'sort_order' => 5,
            'is_active' => 1,
        ]);

        $x = function (string $title, string $slug, float $price, int $sort, ?string $group = null) use ($ins, $cid) {
            $ins([
                'category_id' => $cid,
                'kind' => 'extra',
                'title' => $title,
                'slug' => $slug,
                'description' => null,
                'extra_group' => $group,
                'variant_length_m' => null,
                'variant_width_m' => null,
                'variant_depth_m' => null,
                'article_id' => null,
                'price_mode' => 'fixed',
                'price_fixed' => $price,
                'price_per_sqm' => 0,
                'min_bill_surface_m2' => 0,
                'sort_order' => $sort,
                'is_active' => 1,
            ]);
        };

        $so = 100;
        foreach ([['Hellblau', 'fb-hb'], ['Beige', 'fb-be'], ['Grau', 'fb-gr'], ['Weiß', 'fb-w']] as $fc) {
            $x('Folienfarbe: ' . $fc[0], 'lag-' . $fc[1], 0, ++$so, 'folie_farbe');
        }
        $so = 200;
        $x('Styropor Treppe: keine zusätzlichen Steine', 'lag-st-0', 0, ++$so, 'styropor_treppe_lagernd');
        $x('Styropor Treppe: gerade Treppe m. Sitzbank', 'lag-st-ger', 619.20, ++$so, 'styropor_treppe_lagernd');
        $x('Styropor Treppe: Inneneck-Treppe', 'lag-st-inn', 451.20, ++$so, 'styropor_treppe_lagernd');
        $x('Styropor Treppe: Treppe über ganze Breite', 'lag-st-breit', 744.00, ++$so, 'styropor_treppe_lagernd');
        $so = 300;
        $x('Einbauteile weiß (Standard)', 'lag-e-std', 0, ++$so, 'einbau_farbe_set');
        $x('Set in Farbe: 1 Skimmer, 3 Düsen, 1 BA', 'lag-e-s133', 120, ++$so, 'einbau_farbe_set');
        $x('Set in Farbe: 1 Skimmer, 4 Düsen, 1 BA', 'lag-e-s144', 144, ++$so, 'einbau_farbe_set');
        $x('Set in Farbe: 2 Skimmer, 4 Düsen, 1 BA', 'lag-e-s244', 204, ++$so, 'einbau_farbe_set');
        $so = 400;
        $x('Sichtfarbe: Grau', 'lag-s-gr', 0, ++$so, 'einbau_sichtfarbe');
        $x('Sichtfarbe: Beige', 'lag-s-be', 0, ++$so, 'einbau_sichtfarbe');
        $so = 500;
        $x('HL-Skimmer: Standard vom Set', 'lag-hl-0', 0, ++$so, 'hl_skimmer');
        $x('1× High-Level-Skimmer', 'lag-hl-1', 210, ++$so, 'hl_skimmer');
        $x('2× High-Level-Skimmer', 'lag-hl-2', 420, ++$so, 'hl_skimmer');
        $so = 600;
        $x('HL-Skimmer Farbe: keiner', 'lag-hlf-0', 0, ++$so, 'hl_skimmer_f');
        $x('1× HL-Skimmer in Farbe', 'lag-hlf-1', 198, ++$so, 'hl_skimmer_f');
        $x('2× HL-Skimmer in Farbe', 'lag-hlf-2', 396, ++$so, 'hl_skimmer_f');
        $so = 700;
        $x('Scheinwerfer weiß: keiner', 'lag-sw0', 0, ++$so, 'scheinwerfer_weiss');
        $x('1× 300 W weiß', 'lag-sw300-1', 286.80, ++$so, 'scheinwerfer_weiss');
        $x('2× 300 W weiß', 'lag-sw300-2', 572.40, ++$so, 'scheinwerfer_weiss');
        $x('1× LED weiß', 'lag-swled-1', 258.00, ++$so, 'scheinwerfer_weiss');
        $x('2× LED weiß', 'lag-swled-2', 448.80, ++$so, 'scheinwerfer_weiss');
        $x('1× LED RGB', 'lag-swrgb-1', 358.80, ++$so, 'scheinwerfer_weiss');
        $x('2× LED RGB', 'lag-swrgb-2', 649.20, ++$so, 'scheinwerfer_weiss');
        $so = 800;
        $x('Scheinwerfer Farbe: keiner', 'lag-swf0', 0, ++$so, 'scheinwerfer_farbe');
        $x('1× 300 W (Sichtteil Farbe)', 'lag-swf300-1', 384.00, ++$so, 'scheinwerfer_farbe');
        $x('2× 300 W (Sichtteil Farbe)', 'lag-swf300-2', 768.00, ++$so, 'scheinwerfer_farbe');
        $x('1× LED RGB (Farbe)', 'lag-swf-rgb1', 474.00, ++$so, 'scheinwerfer_farbe');
        $x('2× LED RGB (Farbe)', 'lag-swf-rgb2', 880.80, ++$so, 'scheinwerfer_farbe');
        $so = 900;
        $x('Filter: Standard vom Set', 'lag-ft-0', 0, ++$so, 'filter_upgrade');
        $x('500 mm GFK, Pumpe 8 m³/h', 'lag-ft-500-8', 396.00, ++$so, 'filter_upgrade');
        $x('600 mm GFK, Pumpe 15 m³/h', 'lag-ft-600-15a', 188.40, ++$so, 'filter_upgrade');
        $x('600 mm GFK, Pumpe 18 m³/h', 'lag-ft-600-18', 330.00, ++$so, 'filter_upgrade');
        $x('500 mm GFK, Pumpe 10 m³/h', 'lag-ft-500-10', 416.40, ++$so, 'filter_upgrade');
        $x('500 mm GFK, Pumpe 12 m³/h', 'lag-ft-500-12', 130.80, ++$so, 'filter_upgrade');
        $x('600 mm GFK, Pumpe 15 m³/h', 'lag-ft-600-15b', 228.00, ++$so, 'filter_upgrade');
        $so = 1000;
        $x('Leiter: keine', 'lag-li-0', 0, ++$so, 'leiter');
        $x('Leiter 1', 'lag-li-1', 240.00, ++$so, 'leiter');
        $x('Leiter 2', 'lag-li-2', 240.00, ++$so, 'leiter');
        $x('Leiter 3', 'lag-li-3', 818.64, ++$so, 'leiter');
        $so = 1100;
        $x('UVC: keine', 'lag-uv-0', 0, ++$so, 'uvc');
        $x('Blue Lagoon UVC 75 W', 'lag-uv-75', 314.40, ++$so, 'uvc');
        $x('Blue Lagoon UVC 75 W Salzwasser', 'lag-uv-s', 330.00, ++$so, 'uvc');
        $so = 1200;
        $x('Dosier/Salz: keine', 'lag-dos-0', 0, ++$so, 'dosierung_salz');
        $x('Dosieranlage BL 530', 'lag-dos-bl', 1100.00, ++$so, 'dosierung_salz');
        $x('Salzanlage Simpleo SX10', 'lag-sz-sx10', 755.28, ++$so, 'dosierung_salz');
        $x('Salzanlage Simpleo SX15', 'lag-sz-sx15', 810.00, ++$so, 'dosierung_salz');
        $x('Salzanlage Simpleo SX20', 'lag-sz-sx20', 843.60, ++$so, 'dosierung_salz');
        $x('Salzanlage Simpleo MX10pH', 'lag-sz-mx10', 1290.00, ++$so, 'dosierung_salz');
        $x('Salzanlage Simpleo MX20pH/Rx', 'lag-sz-mx20r', 1699.20, ++$so, 'dosierung_salz');
        $so = 1300;
        $x('Technikschacht: keiner', 'lag-sc-0', 0, ++$so, 'technikschacht');
        $schachtL = [2 => 490.80, '2.5' => 525.60, '2.75' => 542.40, 3 => 559.20, '3.25' => 576.00, '3.5' => 594.00, '3.75' => 610.80, 4 => 627.60, '4.25' => 644.40, '4.5' => 662.40, 5 => 696.00, '5.5' => 730.80, 6 => 764.40];
        foreach ($schachtL as $m => $pr) {
            $x('Technikschacht ' . str_replace('.', ',', (string)$m) . ' m', 'lag-sc-' . str_replace('.', '-', (string)$m), $pr, ++$so, 'technikschacht');
        }
        $so = 1400;
        $x('Gegenstrom: keine', 'lag-gs-0', 0, ++$so, 'gegenstrom');
        $x('Speck Badu Smart', 'lag-gs-badu', 3060.00, ++$so, 'gegenstrom');
        $x('Sport ST 3000', 'lag-gs-st3', 1300.00, ++$so, 'gegenstrom');
        $x('Sport ST 4000', 'lag-gs-st4', 1499.99, ++$so, 'gegenstrom');
        $x('Delta ST 750', 'lag-gs-d750', 1818.00, ++$so, 'gegenstrom');
        $so = 1500;
        $x('Wärmepumpe: keine', 'lag-wp-0', 0, ++$so, 'waermepumpe');
        $x('PX11 – bis ca. 25 m³', 'lag-wp-px11a', 1824.00, ++$so, 'waermepumpe');
        $x('PX14 – bis ca. 35 m³', 'lag-wp-px14', 1944.00, ++$so, 'waermepumpe');
        $x('PX21 – bis ca. 50 m³', 'lag-wp-px21', 2616.00, ++$so, 'waermepumpe');
        $x('PX 25T/32 (400 V)', 'lag-wp-px25', 6120.00, ++$so, 'waermepumpe');
        $x('PX 30T/32 (400 V)', 'lag-wp-px30', 6300.00, ++$so, 'waermepumpe');
        $so = 1600;
        $x('Folienmontage: keine', 'lag-fm-0', 0, ++$so, 'folienmontage');
        $x('Folienmontage Pool', 'lag-fm-1', 1800.00, ++$so, 'folienmontage');
        $so = 1700;
        $x('Montage Verrohrung: keine', 'lag-mv-0', 0, ++$so, 'montage_verrohr');
        $x('Verrohrung Einbauteile außen', 'lag-mv-a', 600, ++$so, 'montage_verrohr');
        $x('Verrohrung Filtertechnik', 'lag-mv-f', 900, ++$so, 'montage_verrohr');
        $x('Montage Wärmepumpe', 'lag-mv-wp', 420, ++$so, 'montage_verrohr');
        $x('Montage UVC', 'lag-mv-u', 300, ++$so, 'montage_verrohr');
        $x('Montage Dosier/Salz', 'lag-mv-d', 360, ++$so, 'montage_verrohr');
        $x('Montage Gegenstrom', 'lag-mv-g', 360, ++$so, 'montage_verrohr');
        $so = 1800;
        $x('Anfahrt: keine', 'lag-an-0', 0, ++$so, 'reisekosten');
        $x('Anfahrt bis 50 km', 'lag-an-50', 180, ++$so, 'reisekosten');
        $x('Anfahrt bis 100 km', 'lag-an-100', 360, ++$so, 'reisekosten');
        $x('Anfahrt bis 200 km', 'lag-an-200', 720, ++$so, 'reisekosten');
        $x('Anfahrt bis 350 km', 'lag-an-350', 1260, ++$so, 'reisekosten');
        $x('Anfahrt bis 500 km', 'lag-an-500', 1800, ++$so, 'reisekosten');
        $so = 1900;
        $x('Zubehör: keins', 'lag-zu-0', 0, ++$so, 'zubehoer');
        $x('Bypass Wärmepumpe', 'lag-zu-bp-w', 60, ++$so, 'zubehoer');
        $x('Bypass Dosier/Salz', 'lag-zu-bp-d', 60, ++$so, 'zubehoer');
        $x('Bypass UVC', 'lag-zu-bp-u', 60, ++$so, 'zubehoer');
        $x('Sprühkleber 8 Stk.', 'lag-zu-sp8', 151.80, ++$so, 'zubehoer');
        $x('Sprühkleber 12 Stk.', 'lag-zu-sp12', 227.40, ++$so, 'zubehoer');
        $x('Sprühkleber 16 Stk.', 'lag-zu-sp16', 303.60, ++$so, 'zubehoer');
    }

    private function poolShop2220StyroporTechnik(array $S): void {
        $cat = $this->fetchOne("SELECT id FROM pool_shop_categories WHERE slug = 'styropor-technik' LIMIT 1");
        if (!$cat) {
            return;
        }
        $cid = (int)$cat['id'];
        $base = 4500.0;
        $desc = '<p><strong>Styroporstein-Beckensets P30, Wandhöhe 150 cm</strong> – Länge und Breite in 25-cm-Schritten, optional Stufen, Technikschacht und Einbauteile (Referenz: Pool &amp; Living, Art. 15502).</p>'
            . '<p>Preis je Variante: Basis zzgl. Aufschläge Länge und Breite laut Referenz-Konfigurator. Endausbau der Wände (Netzen/Spachteln) empfohlen.</p>';
        $teaser = 'P30 Steine · 150 cm hoch · Stufen optional · Technikschacht · Einbauteile';
        $this->update('pool_shop_categories', [
            'title' => 'Styroporstein-Konfigurator mit Technik',
            'teaser' => $teaser,
            'description' => $desc,
            'min_length_m' => 4.5,
            'max_length_m' => 15,
            'min_width_m' => 2.5,
            'max_width_m' => 6,
            'min_depth_m' => 1.5,
            'max_depth_m' => 1.5,
            'default_length_m' => 6,
            'default_width_m' => 3,
            'default_depth_m' => 1.5,
            'depth_reference_m' => 1.5,
            'depth_surcharge_per_m_per_m2' => 0,
        ], 'id = ?', [$cid]);

        $this->delete('pool_shop_items', 'category_id = ?', [$cid]);
        $ins = function (array $row) {
            $this->insert('pool_shop_items', $row);
        };
        $sort = 0;
        foreach ($S['styro_len_sur'] as $Lm => $ls) {
            foreach ($S['styro_wid_sur'] as $Wm => $ws) {
                $sort++;
                $lLabel = $this->poolShop2220FmtM((float)$Lm);
                $wLabel = $this->poolShop2220FmtM((float)$Wm);
                $slug = 'st-' . str_replace('.', '-', (string)$Lm) . 'x' . str_replace('.', '-', (string)$Wm);
                $pr = round($base + (float)$ls + (float)$ws, 2);
                $ins([
                    'category_id' => $cid,
                    'kind' => 'pool_variant',
                    'title' => 'Innenmaß ' . $lLabel . ' × ' . $wLabel . ' m (Steinset)',
                    'slug' => $slug,
                    'description' => 'Basis ' . number_format($base, 2, ',', '.') . ' € + Längen- und Breitenaufschlag (Referenz)',
                    'extra_group' => null,
                    'variant_length_m' => (float)$Lm,
                    'variant_width_m' => (float)$Wm,
                    'variant_depth_m' => 1.5,
                    'article_id' => null,
                    'price_mode' => 'fixed',
                    'price_fixed' => $pr,
                    'price_per_sqm' => 0,
                    'min_bill_surface_m2' => 0,
                    'sort_order' => $sort,
                    'is_active' => 1,
                ]);
            }
        }

        $ins([
            'category_id' => $cid,
            'kind' => 'package',
            'title' => 'Set Lieferumfang (Steine)',
            'slug' => 'styro-paket',
            'description' => 'Styroporsteine inkl. Endschuber laut Maß – im Variantenpreis enthalten.',
            'extra_group' => null,
            'variant_length_m' => null,
            'variant_width_m' => null,
            'variant_depth_m' => null,
            'article_id' => null,
            'price_mode' => 'fixed',
            'price_fixed' => 0,
            'price_per_sqm' => 0,
            'min_bill_surface_m2' => 0,
            'sort_order' => 5,
            'is_active' => 1,
        ]);

        $x = function (string $title, string $slug, float $price, int $sort, ?string $group = null) use ($ins, $cid) {
            $ins([
                'category_id' => $cid,
                'kind' => 'extra',
                'title' => $title,
                'slug' => $slug,
                'description' => null,
                'extra_group' => $group,
                'variant_length_m' => null,
                'variant_width_m' => null,
                'variant_depth_m' => null,
                'article_id' => null,
                'price_mode' => 'fixed',
                'price_fixed' => $price,
                'price_per_sqm' => 0,
                'min_bill_surface_m2' => 0,
                'sort_order' => $sort,
                'is_active' => 1,
            ]);
        };

        $so = 10000;
        $x('Keine Treppe', 'st-tr-0', 0, ++$so, 'styro_treppe');
        $x('Treppe 1', 'st-tr-1', 659.28, ++$so, 'styro_treppe');
        $x('Treppe 2', 'st-tr-2', 561.00, ++$so, 'styro_treppe');
        $x('Treppe 3', 'st-tr-3', 442.34, ++$so, 'styro_treppe');
        $x('Treppe 4', 'st-tr-4', 546.72, ++$so, 'styro_treppe');
        $x('Treppe 5', 'st-tr-5', 420.60, ++$so, 'styro_treppe');
        $x('Treppe 6', 'st-tr-6', 541.92, ++$so, 'styro_treppe');
        $x('Treppe 7', 'st-tr-7', 603.12, ++$so, 'styro_treppe');
        $x('Treppe 8', 'st-tr-8', 557.18, ++$so, 'styro_treppe');
        $x('Treppe 9', 'st-tr-9', 838.16, ++$so, 'styro_treppe');
        $x('Treppe 10', 'st-tr-10', 636.31, ++$so, 'styro_treppe');
        $so = 10100;
        $x('Treppe 9 – D = 2 m', 'st-t9-d2', 0, ++$so, 'styro_treppe9');
        $x('Treppe 9 – D = 2,5 m (+)', 'st-t9-d25', 72.90, ++$so, 'styro_treppe9');
        $x('Treppe 9 – D = 3 m (+)', 'st-t9-d3', 244.37, ++$so, 'styro_treppe9');
        $so = 10200;
        $x('Treppe 6 – Breite 1 m', 'st-t6-b1', 0, ++$so, 'styro_treppe6');
        $x('Treppe 6 – Breite 2 m (+)', 'st-t6-b2', 226.32, ++$so, 'styro_treppe6');
        $x('Treppe 6 – Breite 3 m (+)', 'st-t6-b3', 375.42, ++$so, 'styro_treppe6');
        $so = 10300;
        $x('Technikschacht: keiner', 'st-sch-0', 0, ++$so, 'technikschacht');
        $schSt = ['1.5' => 457.54, 2 => 491.71, '2.5' => 525.89, '2.75' => 542.98, 3 => 560.06, '3.25' => 577.15, '3.5' => 594.00, '3.75' => 610.80, 4 => 628.80, '4.25' => 645.60, '4.5' => 662.40, '4.75' => 684.00, 5 => 697.20];
        foreach ($schSt as $m => $pr) {
            $x('Technikschacht ' . str_replace('.', ',', (string)$m) . ' m', 'st-sch-' . str_replace('.', '-', (string)$m), $pr, ++$so, 'technikschacht');
        }
        $so = 10400;
        $x('Einbauteile normal: keines', 'st-en-0', 0, ++$so, 'styro_einbau_n');
        $x('Technikset 1', 'st-en-1', 269.74, ++$so, 'styro_einbau_n');
        $x('Technikset 2', 'st-en-2', 306.84, ++$so, 'styro_einbau_n');
        $x('Technikset 3', 'st-en-3', 343.93, ++$so, 'styro_einbau_n');
        $x('Technikset 4', 'st-en-4', 496.74, ++$so, 'styro_einbau_n');
        $x('Technikset 5', 'st-en-5', 533.83, ++$so, 'styro_einbau_n');
        $so = 10500;
        $x('Einbauteile HL: keines', 'st-eh-0', 0, ++$so, 'styro_einbau_hl');
        $x('Technikset 15', 'st-eh-15', 381.60, ++$so, 'styro_einbau_hl');
        $x('Technikset 16', 'st-eh-16', 411.60, ++$so, 'styro_einbau_hl');
        $x('Technikset 17', 'st-eh-17', 442.80, ++$so, 'styro_einbau_hl');
        $x('Technikset 18', 'st-eh-18', 721.20, ++$so, 'styro_einbau_hl');
        $x('Technikset 19', 'st-eh-19', 751.20, ++$so, 'styro_einbau_hl');
        $so = 10600;
        $x('Scheinwerfer: keins', 'st-sw-0', 0, ++$so, 'styro_scheinwerfer');
        $x('Set 1 (2× 300 W)', 'st-sw-1', 286.80, ++$so, 'styro_scheinwerfer');
        $x('Set 2 (2× 300 W)', 'st-sw-2', 572.40, ++$so, 'styro_scheinwerfer');
        $x('Set 3 (LED)', 'st-sw-3', 258.00, ++$so, 'styro_scheinwerfer');
        $x('Set 4 (2× LED)', 'st-sw-4', 448.80, ++$so, 'styro_scheinwerfer');
        $x('Set 5 (RGB)', 'st-sw-5', 357.60, ++$so, 'styro_scheinwerfer');
        $x('Set 6 (2× RGB)', 'st-sw-6', 649.20, ++$so, 'styro_scheinwerfer');
        $x('Set 7 (LED)', 'st-sw-7', 678.00, ++$so, 'styro_scheinwerfer');
        $x('Set 8 (2× LED)', 'st-sw-8', 979.20, ++$so, 'styro_scheinwerfer');
        $so = 10700;
        $x('Gegenstrom: keine', 'st-gs-0', 0, ++$so, 'gegenstrom');
        $x('Neptun ST 950 Komplett', 'st-gs-n950', 2159.94, ++$so, 'gegenstrom');
        $x('Sport 3000 Komplett', 'st-gs-s3', 1300.00, ++$so, 'gegenstrom');
        $x('Sport 4000 Komplett', 'st-gs-s4', 1499.99, ++$so, 'gegenstrom');
        $x('Neptun ST Einbausatz', 'st-gs-ne', 224.58, ++$so, 'gegenstrom');
        $x('Astral Sprint Einbausatz', 'st-gs-as', 374.04, ++$so, 'gegenstrom');
        $so = 10800;
        $x('Zubehör: keins', 'st-zu-0', 0, ++$so, 'styro_zubehoer');
        $x('Klebeschlauch D50 25 lfm', 'st-zu-k50-25', 163.20, ++$so, 'styro_zubehoer');
        $x('Klebeschlauch D50 50 lfm', 'st-zu-k50-50', 324.00, ++$so, 'styro_zubehoer');
        $x('Klebeschlauch D63 25 lfm', 'st-zu-k63-25', 240.00, ++$so, 'styro_zubehoer');
        $x('Klebeschlauch D63 50 lfm', 'st-zu-k63-50', 468.00, ++$so, 'styro_zubehoer');
        $x('PVC Rohr D50 20 lfm', 'st-zu-p50-20', 76.80, ++$so, 'styro_zubehoer');
        $x('PVC Rohr D50 28 lfm', 'st-zu-p50-28', 108.00, ++$so, 'styro_zubehoer');
        $x('PVC Rohr D50 36 lfm', 'st-zu-p50-36', 138.00, ++$so, 'styro_zubehoer');
        $x('PVC Rohr D63 20 lfm', 'st-zu-p63-20', 104.40, ++$so, 'styro_zubehoer');
        $x('Verrohrungspaket Standard', 'st-zu-vp-std', 216.72, ++$so, 'styro_zubehoer');
        $x('Verrohrungspaket Mega', 'st-zu-vp-mega', 277.20, ++$so, 'styro_zubehoer');
    }

    private function poolShop2220Stangenabdeckung(array $S): void {
        $cat = $this->fetchOne("SELECT id FROM pool_shop_categories WHERE slug = 'stangenabdeckung' LIMIT 1");
        if (!$cat) {
            return;
        }
        $cid = (int)$cat['id'];
        $desc = '<p><strong>Stangenabdeckungen</strong> (Schnellspannabdeckungen) passend zu den Beckensets – Auswahl Modell, Maß, Treppe und Farbe (Referenz: Pool &amp; Living, Art. 514-5). Lieferzeit ca. 3–4 Wochen, frei Haus AT/DE.</p>'
            . '<p>Preise je Zeile entsprechen der Konfigurator-Angabe „+ … €“ der gewählten Größe und des Modells.</p>'
            . '<p><strong>Treppenzuschlag:</strong> im Frontend vereinfacht mit den Aufschlägen des Modells <strong>Tube</strong> abgebildet; bei anderen Modellen ggf. leicht abweichend (Referenzshop).</p>';
        $teaser = 'Tube · Top · Standard · Segment · Flat · Verano · NF P90-308';
        $this->update('pool_shop_categories', [
            'title' => 'Stangenabdeckung',
            'teaser' => $teaser,
            'description' => $desc,
            'min_length_m' => 2,
            'max_length_m' => 12,
            'min_width_m' => 2,
            'max_width_m' => 5,
            'min_depth_m' => 1.2,
            'max_depth_m' => 1.5,
            'default_length_m' => 5,
            'default_width_m' => 3,
            'default_depth_m' => 1.35,
            'depth_reference_m' => 1.35,
            'depth_surcharge_per_m_per_m2' => 0,
        ], 'id = ?', [$cid]);

        $this->delete('pool_shop_items', 'category_id = ?', [$cid]);
        $ins = function (array $row) {
            $this->insert('pool_shop_items', $row);
        };
        $labels = ['tube' => 'Tube', 'top' => 'Top', 'standard' => 'Standard', 'segment' => 'Segment', 'flat' => 'Flat', 'verano' => 'Verano'];
        $sort = 0;
        foreach ($labels as $key => $title) {
            $prices = $S['stangen_prices'][$key];
            foreach ($S['stangen_dims'] as $i => $dim) {
                $sort++;
                $Lm = (float)$dim[0];
                $Wm = (float)$dim[1];
                $lLabel = $this->poolShop2220FmtM($Lm);
                $wLabel = $this->poolShop2220FmtM($Wm);
                $slug = 'sta-' . $key . '-' . str_replace('.', '-', (string)$Lm) . 'x' . str_replace('.', '-', (string)$Wm);
                $ins([
                    'category_id' => $cid,
                    'kind' => 'pool_variant',
                    'title' => $title . ' · ' . $lLabel . ' × ' . $wLabel . ' m',
                    'slug' => $slug,
                    'description' => 'Listenpreis Zeile Konfigurator',
                    'extra_group' => null,
                    'variant_length_m' => $Lm,
                    'variant_width_m' => $Wm,
                    'variant_depth_m' => 1.35,
                    'article_id' => null,
                    'price_mode' => 'fixed',
                    'price_fixed' => round((float)$prices[$i], 2),
                    'price_per_sqm' => 0,
                    'min_bill_surface_m2' => 0,
                    'sort_order' => $sort,
                    'is_active' => 1,
                ]);
            }
        }

        $ins([
            'category_id' => $cid,
            'kind' => 'package',
            'title' => 'Lieferumfang Abdeckung',
            'slug' => 'stangen-paket',
            'description' => 'Handkurbel inkl.; Abdeckung Sonderanfertigung.',
            'extra_group' => null,
            'variant_length_m' => null,
            'variant_width_m' => null,
            'variant_depth_m' => null,
            'article_id' => null,
            'price_mode' => 'fixed',
            'price_fixed' => 0,
            'price_per_sqm' => 0,
            'min_bill_surface_m2' => 0,
            'sort_order' => 5,
            'is_active' => 1,
        ]);

        $x = function (string $title, string $slug, float $price, int $sort, ?string $group = null) use ($ins, $cid) {
            $ins([
                'category_id' => $cid,
                'kind' => 'extra',
                'title' => $title,
                'slug' => $slug,
                'description' => null,
                'extra_group' => $group,
                'variant_length_m' => null,
                'variant_width_m' => null,
                'variant_depth_m' => null,
                'article_id' => null,
                'price_mode' => 'fixed',
                'price_fixed' => $price,
                'price_per_sqm' => 0,
                'min_bill_surface_m2' => 0,
                'sort_order' => $sort,
                'is_active' => 1,
            ]);
        };
        $so = 20000;
        $x('Treppe: Innentreppe (Rechteck)', 'sta-tr-inn', 0, ++$so, 'stangen_treppe');
        $x('Treppe 2 / 4 – 2,4×1,25 m', 'sta-tr-24', 466.80, ++$so, 'stangen_treppe');
        $x('Treppe 6 – innen 1 m', 'sta-tr6-1', 373.20, ++$so, 'stangen_treppe');
        $x('Treppe 6 – innen 2 m', 'sta-tr6-2', 466.80, ++$so, 'stangen_treppe');
        $x('Treppe 6 – innen 2,5 m', 'sta-tr6-25', 514.80, ++$so, 'stangen_treppe');
        $x('Treppe 9 – D = 2 m', 'sta-tr9-2', 422.40, ++$so, 'stangen_treppe');
        $x('Treppe 9 – D = 2,5 m', 'sta-tr9-25', 514.80, ++$so, 'stangen_treppe');
        $x('Treppe 9 – D = 3 m', 'sta-tr9-3', 625.20, ++$so, 'stangen_treppe');
        $so = 20100;
        foreach ([['Beige', 'bg'], ['Blau', 'bl'], ['Dunkelgrau', 'dg'], ['Grün', 'gr'], ['Hellgrau', 'hg'], ['Sand', 'sd']] as $fc) {
            $x('Farbe: ' . $fc[0], 'sta-f-' . $fc[1], 0, ++$so, 'abdeckung_farbe');
        }
    }

    private function poolShop2220Randsteine(array $S): void {
        $cat = $this->fetchOne("SELECT id FROM pool_shop_categories WHERE slug = 'randsteine' LIMIT 1");
        if (!$cat) {
            return;
        }
        $cid = (int)$cat['id'];
        $desc = '<p><strong>Randsteine und Beckenumrandung</strong> – im Konfigurator zunächst das Modell <strong>Athen</strong> (Betonstein mit Nase) mit allen Größen und Preiszeilen aus dem Referenzshop (Art. 15700-2). Weitere Modelle (Sparta, Napoli, Kiruna, Maranello) und Farben können im CRM ergänzt werden.</p>'
            . '<p>Ab ca. 1.054,73 € je nach Ausführung; Lieferzeit ca. 14 Werktage.</p>';
        $teaser = 'Athen (Beton) · viele Größen · weitere Modelle auf Anfrage';
        $this->update('pool_shop_categories', [
            'title' => 'Randsteine passend zu Beckensets',
            'teaser' => $teaser,
            'description' => $desc,
            'min_length_m' => 2,
            'max_length_m' => 12,
            'min_width_m' => 2,
            'max_width_m' => 5,
            'min_depth_m' => 1.2,
            'max_depth_m' => 1.5,
            'default_length_m' => 5,
            'default_width_m' => 3,
            'default_depth_m' => 1.35,
            'depth_reference_m' => 1.35,
            'depth_surcharge_per_m_per_m2' => 0,
        ], 'id = ?', [$cid]);

        $this->delete('pool_shop_items', 'category_id = ?', [$cid]);
        $ins = function (array $row) {
            $this->insert('pool_shop_items', $row);
        };
        $sort = 0;
        foreach ($S['rand_athen'] as $rz) {
            $sort++;
            $Lm = (float)$rz[0];
            $Wm = (float)$rz[1];
            $pr = (float)$rz[2];
            $lLabel = $this->poolShop2220FmtM($Lm);
            $wLabel = $this->poolShop2220FmtM($Wm);
            $slug = 'rand-athen-' . str_replace('.', '-', (string)$Lm) . 'x' . str_replace('.', '-', (string)$Wm);
            $ins([
                'category_id' => $cid,
                'kind' => 'pool_variant',
                'title' => 'Athen · ' . $lLabel . ' × ' . $wLabel . ' m',
                'slug' => $slug,
                'description' => 'Listenpreis Schritt „Größe Pool mit Umrandung“ (Referenz)',
                'extra_group' => null,
                'variant_length_m' => $Lm,
                'variant_width_m' => $Wm,
                'variant_depth_m' => 1.35,
                'article_id' => null,
                'price_mode' => 'fixed',
                'price_fixed' => $pr,
                'price_per_sqm' => 0,
                'min_bill_surface_m2' => 0,
                'sort_order' => $sort,
                'is_active' => 1,
            ]);
        }
        $ins([
            'category_id' => $cid,
            'kind' => 'package',
            'title' => 'Umrandung / Lieferung',
            'slug' => 'rand-paket',
            'description' => 'Farbe und Modell gemäß Variante; Details im Angebot.',
            'extra_group' => null,
            'variant_length_m' => null,
            'variant_width_m' => null,
            'variant_depth_m' => null,
            'article_id' => null,
            'price_mode' => 'fixed',
            'price_fixed' => 0,
            'price_per_sqm' => 0,
            'min_bill_surface_m2' => 0,
            'sort_order' => 5,
            'is_active' => 1,
        ]);
    }

    private function updateTo2350(): void
    {
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS pool_shop_mollie_payments (
            id INT AUTO_INCREMENT PRIMARY KEY,
            offer_id INT NOT NULL,
            customer_id INT NOT NULL,
            mollie_payment_id VARCHAR(40) NOT NULL,
            amount DECIMAL(12,2) NOT NULL,
            currency CHAR(3) NOT NULL DEFAULT 'EUR',
            deposit_mode VARCHAR(20) NOT NULL DEFAULT 'percent',
            deposit_percent DECIMAL(5,2) NULL,
            offer_total_gross DECIMAL(12,2) NULL,
            status VARCHAR(30) NOT NULL DEFAULT 'open',
            checkout_url VARCHAR(500) NULL,
            paid_at DATETIME NULL,
            webhook_payload MEDIUMTEXT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uq_mollie_payment (mollie_payment_id),
            INDEX idx_mollie_offer (offer_id, created_at DESC),
            INDEX idx_mollie_status (status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        if (!$this->tableExists('company_settings')) {
            return;
        }
        $defaults = [
            ['pool_shop_mollie_enabled', '0'],
            ['pool_shop_mollie_api_key', ''],
            ['pool_shop_mollie_deposit_mode', 'percent'],
            ['pool_shop_mollie_deposit_percent', '30'],
            ['pool_shop_mollie_description', 'Anzahlung Pool-Konfigurator'],
        ];
        foreach ($defaults as [$key, $value]) {
            $exists = $this->fetchOne('SELECT id FROM company_settings WHERE setting_key = ?', [$key]);
            if (!$exists) {
                $this->insert('company_settings', [
                    'setting_key' => $key,
                    'setting_value' => $value,
                ]);
            }
        }
        error_log('Update 2.35.0: Mollie-Zahlungen für Pool-Konfigurator.');
    }

    private function updateTo2351(): void
    {
        if (!$this->tableExists('company_settings')) {
            return;
        }
        $defaults = [
            ['pool_shop_mollie_deposit_fixed', '500'],
            ['pool_shop_mollie_deposit_max', '2500'],
        ];
        foreach ($defaults as [$key, $value]) {
            $exists = $this->fetchOne('SELECT id FROM company_settings WHERE setting_key = ?', [$key]);
            if (!$exists) {
                $this->insert('company_settings', [
                    'setting_key' => $key,
                    'setting_value' => $value,
                ]);
            }
        }
        error_log('Update 2.35.1: Mollie Festbetrag + Maximalbetrag.');
    }

    private function updateTo2352(): void
    {
        if (!$this->tableExists('pool_shop_mollie_payments')) {
            return;
        }
        $cols = [
            'order_id' => 'INT NULL AFTER offer_id',
            'invoice_id' => 'INT NULL AFTER order_id',
            'fulfillment_at' => 'DATETIME NULL AFTER paid_at',
            'fulfillment_error' => 'TEXT NULL AFTER fulfillment_at',
            'documents_email_sent' => 'TINYINT(1) NOT NULL DEFAULT 0 AFTER fulfillment_error',
        ];
        foreach ($cols as $col => $def) {
            if (!$this->columnExists('pool_shop_mollie_payments', $col)) {
                $this->pdo->exec('ALTER TABLE pool_shop_mollie_payments ADD COLUMN ' . $col . ' ' . $def);
            }
        }
        error_log('Update 2.35.2: Mollie Fulfillment (Auftrag, Anzahlungsrechnung, Versand).');
    }

    private function updateTo2360(): void
    {
        if ($this->tableExists('purchase_orders') && !$this->columnExists('purchase_orders', 'sales_order_id')) {
            $this->pdo->exec('ALTER TABLE purchase_orders ADD COLUMN sales_order_id INT NULL AFTER project_id');
            $this->pdo->exec('ALTER TABLE purchase_orders ADD INDEX idx_po_sales_order (sales_order_id)');
        }
        if ($this->tableExists('purchase_orders') && !$this->columnExists('purchase_orders', 'suggestion_kind')) {
            $this->pdo->exec("ALTER TABLE purchase_orders ADD COLUMN suggestion_kind VARCHAR(20) NULL AFTER is_reorder_suggestion");
        }
        if ($this->tableExists('purchase_order_items') && !$this->columnExists('purchase_order_items', 'sales_order_item_id')) {
            $this->pdo->exec('ALTER TABLE purchase_order_items ADD COLUMN sales_order_item_id INT NULL AFTER article_id');
        }
        error_log('Update 2.36.0: Bestellvorschläge aus Aufträgen (sales_order_id, suggestion_kind).');
    }

    private function updateTo2370(): void
    {
        if ($this->tableExists('offer_items') && !$this->columnExists('offer_items', 'article_id')) {
            $this->pdo->exec('ALTER TABLE offer_items ADD COLUMN article_id INT NULL AFTER offer_id');
            $this->pdo->exec('ALTER TABLE offer_items ADD INDEX idx_offer_items_article (article_id)');
            try {
                $this->pdo->exec('ALTER TABLE offer_items ADD CONSTRAINT fk_offer_items_article FOREIGN KEY (article_id) REFERENCES articles(id) ON DELETE SET NULL');
            } catch (PDOException $e) {
                error_log('offer_items.article_id FK: ' . $e->getMessage());
            }
        }
        if ($this->tableExists('invoice_items') && !$this->columnExists('invoice_items', 'article_id')) {
            $this->pdo->exec('ALTER TABLE invoice_items ADD COLUMN article_id INT NULL AFTER invoice_id');
            $this->pdo->exec('ALTER TABLE invoice_items ADD INDEX idx_invoice_items_article (article_id)');
            try {
                $this->pdo->exec('ALTER TABLE invoice_items ADD CONSTRAINT fk_invoice_items_article FOREIGN KEY (article_id) REFERENCES articles(id) ON DELETE SET NULL');
            } catch (PDOException $e) {
                error_log('invoice_items.article_id FK: ' . $e->getMessage());
            }
        }
        error_log('Update 2.37.0: offer_items/invoice_items.article_id für Artikelstamm-Verknüpfung.');
    }

    private function updateTo2380(): void
    {
        if ($this->tableExists('articles')) {
            if (!$this->columnExists('articles', 'photo_path')) {
                $this->pdo->exec("ALTER TABLE articles ADD COLUMN photo_path VARCHAR(255) DEFAULT NULL COMMENT 'Relativer Pfad zum Artikelbild' AFTER notes");
            }
            if (!$this->columnExists('articles', 'photo_print_mode')) {
                $this->pdo->exec("ALTER TABLE articles ADD COLUMN photo_print_mode ENUM('none','all','custom') NOT NULL DEFAULT 'none' COMMENT 'Foto auf Belegen andrucken' AFTER photo_path");
            }
            if (!$this->columnExists('articles', 'photo_print_docs')) {
                $this->pdo->exec("ALTER TABLE articles ADD COLUMN photo_print_docs TEXT DEFAULT NULL COMMENT 'JSON-Liste der Belegtypen bei custom' AFTER photo_print_mode");
            }
        }
        error_log('Update 2.38.0: Artikel-Fotos und Beleg-Druckeinstellungen.');
    }

    private function updateTo2390(): void
    {
        $markupCol = "DECIMAL(7,2) DEFAULT NULL COMMENT 'VK-Aufschlag in % auf EK (NULL = vererbt)'";
        if ($this->tableExists('articles') && !$this->columnExists('articles', 'vk_markup_percent')) {
            $this->pdo->exec("ALTER TABLE articles ADD COLUMN vk_markup_percent {$markupCol} AFTER selling_price");
        }
        if ($this->tableExists('article_categories') && !$this->columnExists('article_categories', 'vk_markup_percent')) {
            $this->pdo->exec("ALTER TABLE article_categories ADD COLUMN vk_markup_percent {$markupCol} AFTER description");
        }
        if ($this->tableExists('suppliers') && !$this->columnExists('suppliers', 'vk_markup_percent')) {
            $this->pdo->exec("ALTER TABLE suppliers ADD COLUMN vk_markup_percent {$markupCol} AFTER notes");
        }
        error_log('Update 2.39.0: VK-Aufschlag (Artikel/Kategorie/Lieferant) für Preislisten-Import.');
    }

    private function updateTo2400(): void
    {
        if ($this->tableExists('articles')) {
            $cols = [
                'sales_unit' => "ALTER TABLE articles ADD COLUMN sales_unit VARCHAR(20) DEFAULT NULL COMMENT 'Verkaufsmaßeinheit' AFTER unit",
                'purchase_allowed' => "ALTER TABLE articles ADD COLUMN purchase_allowed TINYINT(1) NOT NULL DEFAULT 1 COMMENT 'Einkauf erlaubt' AFTER sales_unit",
                'sales_allowed' => "ALTER TABLE articles ADD COLUMN sales_allowed TINYINT(1) NOT NULL DEFAULT 1 COMMENT 'Verkauf erlaubt' AFTER purchase_allowed",
                'has_variants' => "ALTER TABLE articles ADD COLUMN has_variants TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Hat Varianten' AFTER sales_allowed",
                'manufacturer_part_number' => "ALTER TABLE articles ADD COLUMN manufacturer_part_number VARCHAR(100) DEFAULT NULL COMMENT 'Hersteller-Teilenummer' AFTER supplier_article_number",
                'price_rubric' => "ALTER TABLE articles ADD COLUMN price_rubric VARCHAR(50) DEFAULT NULL COMMENT 'Preislisten-Rubrik (z.B. R11)' AFTER datanorm_group_2",
                'min_order_qty' => "ALTER TABLE articles ADD COLUMN min_order_qty DECIMAL(12,3) DEFAULT NULL COMMENT 'Mindestbestellmenge (Einkauf)' AFTER min_sales_qty",
                'price_valid_from' => "ALTER TABLE articles ADD COLUMN price_valid_from DATE DEFAULT NULL COMMENT 'Preis gültig ab' AFTER min_order_qty",
                'price_valid_to' => "ALTER TABLE articles ADD COLUMN price_valid_to DATE DEFAULT NULL COMMENT 'Preis gültig bis' AFTER price_valid_from",
                'tier1_min_qty' => "ALTER TABLE articles ADD COLUMN tier1_min_qty DECIMAL(12,3) DEFAULT NULL COMMENT 'Staffel 1 ab Menge' AFTER price_valid_to",
                'tier1_price' => "ALTER TABLE articles ADD COLUMN tier1_price DECIMAL(12,4) DEFAULT NULL COMMENT 'Staffel 1 Nettopreis' AFTER tier1_min_qty",
                'tier2_min_qty' => "ALTER TABLE articles ADD COLUMN tier2_min_qty DECIMAL(12,3) DEFAULT NULL COMMENT 'Staffel 2 ab Menge' AFTER tier1_price",
                'tier2_price' => "ALTER TABLE articles ADD COLUMN tier2_price DECIMAL(12,4) DEFAULT NULL COMMENT 'Staffel 2 Nettopreis' AFTER tier2_min_qty",
                'tier3_min_qty' => "ALTER TABLE articles ADD COLUMN tier3_min_qty DECIMAL(12,3) DEFAULT NULL COMMENT 'Staffel 3 ab Menge' AFTER tier2_price",
                'tier3_price' => "ALTER TABLE articles ADD COLUMN tier3_price DECIMAL(12,4) DEFAULT NULL COMMENT 'Staffel 3 Nettopreis' AFTER tier3_min_qty",
                'import_source' => "ALTER TABLE articles ADD COLUMN import_source VARCHAR(50) DEFAULT NULL COMMENT 'Letzte Preislisten-Quelle' AFTER tier3_price",
            ];
            foreach ($cols as $col => $sql) {
                if (!$this->columnExists('articles', $col)) {
                    $this->pdo->exec($sql);
                }
            }
        }
        if ($this->tableExists('suppliers') && !$this->columnExists('suppliers', 'customer_number')) {
            $this->pdo->exec("ALTER TABLE suppliers ADD COLUMN customer_number VARCHAR(50) DEFAULT NULL COMMENT 'Kundennummer beim Lieferanten' AFTER supplier_number");
        }
        error_log('Update 2.40.0: Preislisten-Felder (Staffelpreise, MOQ, Rubrik, Hersteller-Nr.).');
    }

    /**
     * Update 2.42.0 – Pool-Konfigurator: kaputte Umlaute (Mojibake) in DB korrigieren
     */
    private function updateTo2420(): void
    {
        require_once __DIR__ . '/../modules/pool_shop/pool_shop_utf8.php';
        $count = poolShopRepairDatabaseTexts($this->pdo);
        if (is_file(__DIR__ . '/../modules/website/website_api_cache.class.php')) {
            require_once __DIR__ . '/../modules/website/website_api_cache.class.php';
            if (class_exists('WebsiteApiCache')) {
                WebsiteApiCache::flushAll();
            }
        }
        error_log('Update 2.42.0: Pool-Konfigurator UTF-8 repariert (' . $count . ' Datensätze).');
    }

    /**
     * Update 2.48.0 – Bankverbindung im Lieferantenstamm
     */
    private function updateTo2480(): void
    {
        if ($this->tableExists('suppliers') && !$this->columnExists('suppliers', 'bank_name')) {
            $this->pdo->exec("ALTER TABLE suppliers ADD COLUMN bank_name VARCHAR(100) DEFAULT NULL COMMENT 'Bankname' AFTER payment_terms");
        }
        if ($this->tableExists('suppliers') && !$this->columnExists('suppliers', 'iban')) {
            $this->pdo->exec("ALTER TABLE suppliers ADD COLUMN iban VARCHAR(34) DEFAULT NULL COMMENT 'IBAN' AFTER bank_name");
        }
        if ($this->tableExists('suppliers') && !$this->columnExists('suppliers', 'bic')) {
            $this->pdo->exec("ALTER TABLE suppliers ADD COLUMN bic VARCHAR(11) DEFAULT NULL COMMENT 'BIC/SWIFT' AFTER iban");
        }
        error_log('Update 2.48.0: Lieferanten-Bankverbindung (bank_name, iban, bic).');
    }

    /**
     * Update 2.49.0 – Ausgaben mit Lieferantenstamm verknüpfen
     */
    private function updateTo2490(): void
    {
        if ($this->tableExists('expenses') && !$this->columnExists('expenses', 'supplier_id')) {
            $this->pdo->exec('ALTER TABLE expenses ADD COLUMN supplier_id INT NULL COMMENT \'Lieferant (FK)\' AFTER project_id');
            $this->pdo->exec('ALTER TABLE expenses ADD INDEX idx_expense_supplier (supplier_id)');
        }
        if ($this->tableExists('expenses') && $this->tableExists('suppliers') && $this->columnExists('expenses', 'supplier_id')) {
            $this->pdo->exec(
                'UPDATE expenses e
                 INNER JOIN suppliers s ON LOWER(TRIM(s.company_name)) = LOWER(TRIM(e.supplier_name))
                 SET e.supplier_id = s.id
                 WHERE e.supplier_id IS NULL AND TRIM(COALESCE(e.supplier_name, \'\')) <> \'\''
            );
        }
        error_log('Update 2.49.0: expenses.supplier_id + Backfill aus Lieferantenname.');
    }

    /**
     * Update 2.50.0 – Projekt-Referenzen: Mehrfachbilder + Referenzprojekt-Flag
     */
    private function updateTo2500(): void
    {
        if ($this->tableExists('projects')) {
            if (!$this->columnExists('projects', 'is_reference')) {
                $this->pdo->exec(
                    'ALTER TABLE projects ADD COLUMN is_reference TINYINT(1) NOT NULL DEFAULT 0 AFTER featured_image'
                );
            }
            if (!$this->columnExists('projects', 'reference_images_json')) {
                $this->pdo->exec(
                    'ALTER TABLE projects ADD COLUMN reference_images_json MEDIUMTEXT NULL AFTER is_reference'
                );
            }
            if ($this->columnExists('projects', 'featured_image') && $this->columnExists('projects', 'reference_images_json')) {
                $rows = $this->fetchAll(
                    "SELECT id, featured_image, reference_images_json FROM projects
                     WHERE featured_image IS NOT NULL AND TRIM(featured_image) <> ''"
                );
                foreach ($rows as $row) {
                    $raw = trim((string) ($row['reference_images_json'] ?? ''));
                    if ($raw !== '' && $raw !== '[]') {
                        continue;
                    }
                    $img = trim((string) ($row['featured_image'] ?? ''));
                    if ($img === '') {
                        continue;
                    }
                    $json = json_encode([$img], JSON_UNESCAPED_UNICODE);
                    $this->pdo->prepare('UPDATE projects SET reference_images_json = ? WHERE id = ?')
                        ->execute([$json, (int) $row['id']]);
                }
            }
            if ($this->columnExists('projects', 'is_reference') && $this->columnExists('projects', 'featured_image')) {
                $this->pdo->exec(
                    "UPDATE projects SET is_reference = 1
                     WHERE status = 'completed'
                       AND featured_image IS NOT NULL
                       AND TRIM(featured_image) <> ''
                       AND is_reference = 0"
                );
            }
        }

        error_log('Update 2.50.0: projects.is_reference + reference_images_json.');
    }
}


