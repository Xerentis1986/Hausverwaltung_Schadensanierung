<?php
/**
 * Branche anwenden, Premium-Trials starten, branchenspezifische Demodaten.
 */
declare(strict_types=1);

class IndustrySetup
{
    public static function apply(string $industryKey, bool $seedDemo = false): array
    {
        require_once CRM_ROOT . '/db/database.php';
        if (function_exists('initDatabase')) {
            initDatabase();
        }
        require_once CRM_ROOT . '/modules/settings/settings.class.php';
        require_once CRM_ROOT . '/includes/IndustryCatalog.php';
        require_once CRM_ROOT . '/includes/License.php';
        require_once CRM_ROOT . '/modules/customers/customer.class.php';
        require_once CRM_ROOT . '/modules/articles/article.class.php';

        $industry = IndustryCatalog::get($industryKey);
        if (!$industry) {
            return ['success' => false, 'message' => 'Unbekannte Branche.', 'log' => []];
        }

        $log = [];
        Settings::set('industry_key', $industry['key']);
        Settings::set('industry_label', $industry['label']);
        Settings::set('maintenance_profile', $industry['maintenance_profile']);
        $log[] = 'Branche gesetzt: ' . $industry['label'];
        $log[] = 'Wartungsprofil: ' . $industry['maintenance_profile'];

        $trials = License::startAllPremiumTrials(true);
        $ok = 0;
        foreach ($trials as $row) {
            if (($row['status'] ?? '') === 'success') {
                $ok++;
            }
        }
        $log[] = $ok . ' Premium-Module als 14-Tage-Testversion gestartet.';

        if ($seedDemo) {
            $demo = self::seedDemo($industry);
            $log = array_merge($log, $demo['log']);
        }

        return [
            'success' => true,
            'message' => 'Branche „' . $industry['label'] . '“ eingerichtet.',
            'log' => $log,
        ];
    }

    /**
     * @param array<string, mixed> $industry
     * @return array{log: list<string>}
     */
    private static function seedDemo(array $industry): array
    {
        $log = [];
        $key = (string) $industry['key'];
        $label = (string) $industry['label'];

        $categoryIds = [];
        foreach ((array) ($industry['categories'] ?? []) as $catName) {
            $catName = trim((string) $catName);
            if ($catName === '') {
                continue;
            }
            $existing = db()->fetchOne(
                'SELECT id FROM article_categories WHERE name = ? LIMIT 1',
                [$catName]
            );
            if ($existing) {
                $categoryIds[] = (int) $existing['id'];
                continue;
            }
            $created = Article::createCategory([
                'name' => $catName,
                'description' => 'Demo-Kategorie für ' . $label,
            ]);
            if (!empty($created['success'])) {
                $categoryIds[] = (int) $created['id'];
            }
        }
        $log[] = count($categoryIds) . ' Artikel-Kategorien angelegt.';

        $supplierId = self::ensureSupplier($key, $label);
        if ($supplierId > 0) {
            $log[] = 'Lieferant angelegt (ID ' . $supplierId . ').';
        }

        $articleCount = 0;
        $prices = [29.9, 49.0, 89.0, 149.0, 249.0, 399.0, 799.0, 1290.0];
        foreach (array_values((array) ($industry['sample_articles'] ?? [])) as $i => $name) {
            $name = trim((string) $name);
            if ($name === '') {
                continue;
            }
            $exists = db()->fetchOne('SELECT id FROM articles WHERE name = ? LIMIT 1', [$name]);
            if ($exists) {
                continue;
            }
            $price = $prices[$i % count($prices)];
            $isService = preg_match('/stunde|wartung|montage|anstrich|pflege|service|check|reinigung|beratung|lieferung|inspektion/i', $name) === 1;
            $result = Article::create([
                'name' => $name,
                'description' => 'Demodaten ' . $label . ': ' . $name,
                'category_id' => $categoryIds !== [] ? $categoryIds[$i % count($categoryIds)] : null,
                'supplier_id' => $supplierId > 0 ? $supplierId : null,
                'purchase_price' => round($price * 0.62, 2),
                'selling_price' => $price,
                'cost_price' => round($price * 0.62, 2),
                'unit' => $isService ? 'Std' : 'Stk',
                'tax_rate' => 20,
                'stock_quantity' => $isService ? 0 : (20 + ($i * 3)),
                'min_stock' => $isService ? 0 : 5,
                'is_active' => 1,
                'is_service' => $isService ? 1 : 0,
            ]);
            if (!empty($result['success'])) {
                $articleCount++;
            }
        }
        $log[] = $articleCount . ' Demo-Artikel angelegt.';

        $customers = self::demoCustomers($key, $label);
        $createdCustomers = 0;
        foreach ($customers as $row) {
            $exists = db()->fetchOne(
                'SELECT id FROM customers WHERE company_name = ? OR email = ? LIMIT 1',
                [$row['company_name'] ?? '', $row['email'] ?? '']
            );
            if ($exists) {
                continue;
            }
            $result = Customer::create($row);
            if (!empty($result['success']) || !empty($result['customer_id']) || !empty($result['id'])) {
                $createdCustomers++;
            }
        }
        $log[] = $createdCustomers . ' Demo-Kunden angelegt.';

        return ['log' => $log];
    }

    private static function ensureSupplier(string $key, string $label): int
    {
        $name = 'Großhandel ' . $label;
        $existing = db()->fetchOne('SELECT id FROM suppliers WHERE company_name = ? LIMIT 1', [$name]);
        if ($existing) {
            return (int) $existing['id'];
        }

        $number = 'L-' . strtoupper(substr(preg_replace('/[^a-z0-9]/i', '', $key) ?: 'DEMO', 0, 6)) . '-01';
        try {
            $id = db()->insert('suppliers', [
                'supplier_number' => $number,
                'company_name' => $name,
                'contact_person' => 'Max Muster',
                'email' => 'einkauf@demo-' . $key . '.at',
                'phone' => '+43 1 555 00 00',
                'street' => 'Liefergasse 12',
                'zip_code' => '1110',
                'city' => 'Wien',
                'country' => 'Österreich',
                'payment_terms' => 14,
                'is_active' => 1,
                'notes' => 'Demo-Lieferant für ' . $label,
            ]);
            return (int) $id;
        } catch (Throwable $e) {
            return 0;
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function demoCustomers(string $key, string $label): array
    {
        $sets = [
            'installer' => [
                ['company_name' => 'Familie Berger', 'first_name' => 'Anna', 'last_name' => 'Berger', 'city' => 'St. Pölten', 'notes' => 'Heizungstausch Einfamilienhaus'],
                ['company_name' => 'Wohnbau Donau GmbH', 'first_name' => 'Karl', 'last_name' => 'Hofer', 'city' => 'Wien', 'notes' => 'Badsanierung 12 Einheiten'],
                ['company_name' => 'Hotel Alpenblick', 'first_name' => 'Lisa', 'last_name' => 'Mayer', 'city' => 'Innsbruck', 'notes' => 'Wartungsvertrag SHK'],
            ],
            'electrician' => [
                ['company_name' => 'Praxis Dr. Lang', 'first_name' => 'Eva', 'last_name' => 'Lang', 'city' => 'Linz', 'notes' => 'E-Check und LED-Umrüstung'],
                ['company_name' => 'Tischlerei Ortner', 'first_name' => 'Paul', 'last_name' => 'Ortner', 'city' => 'Wels', 'notes' => 'Halle Smart-Home'],
            ],
            'painter' => [
                ['company_name' => 'Familie Sommer', 'first_name' => 'Nina', 'last_name' => 'Sommer', 'city' => 'Graz', 'notes' => 'Innenanstrich Wohnung'],
                ['company_name' => 'Gemeindeamt Aigen', 'first_name' => 'Otto', 'last_name' => 'Fuchs', 'city' => 'Aigen', 'notes' => 'Fassadensanierung'],
            ],
            'tiler' => [
                ['company_name' => 'Bad & Wohnen Steiner', 'first_name' => 'Maria', 'last_name' => 'Steiner', 'city' => 'Salzburg', 'notes' => 'Bäder komplett'],
            ],
            'windows' => [
                ['company_name' => 'Familie Leitner', 'first_name' => 'Franz', 'last_name' => 'Leitner', 'city' => 'Amstetten', 'notes' => 'Fenstertausch Sanierung'],
                ['company_name' => 'Bauträger Nord GmbH', 'first_name' => 'Sabine', 'last_name' => 'Koller', 'city' => 'Wien', 'notes' => 'Neubau 24 Fenster'],
            ],
            'pool' => [
                ['company_name' => 'Villa Seeblick', 'first_name' => 'Thomas', 'last_name' => 'Auer', 'city' => 'Klagenfurt', 'notes' => 'Fertigbecken 8x4'],
                ['company_name' => 'Wellnesshotel Mira', 'first_name' => 'Clara', 'last_name' => 'Brandt', 'city' => 'Bad Ischl', 'notes' => 'Technikwartung'],
            ],
            'trade' => [
                ['company_name' => 'Installateur Wagner e.U.', 'first_name' => 'Josef', 'last_name' => 'Wagner', 'city' => 'Wiener Neustadt', 'notes' => 'Fachhandelskunde'],
                ['company_name' => 'Hausverwaltung West', 'first_name' => 'Ines', 'last_name' => 'Pichler', 'city' => 'Wien', 'notes' => 'Rahmenvertrag Material'],
            ],
            'auto' => [
                ['company_name' => 'Spedition Grün', 'first_name' => 'Markus', 'last_name' => 'Grün', 'city' => 'Wels', 'notes' => 'Fuhrparkwartung'],
            ],
        ];

        $rows = $sets[$key] ?? [
            ['company_name' => 'Musterkunde ' . $label, 'first_name' => 'Alex', 'last_name' => 'Muster', 'city' => 'Wien', 'notes' => 'Demo-Kunde'],
            ['company_name' => $label . ' Partner GmbH', 'first_name' => 'Sandra', 'last_name' => 'Huber', 'city' => 'Linz', 'notes' => 'Wiederkehrender Auftrag'],
        ];

        $out = [];
        foreach ($rows as $i => $row) {
            $out[] = [
                'company_name' => $row['company_name'],
                'first_name' => $row['first_name'],
                'last_name' => $row['last_name'],
                'email' => 'kunde' . ($i + 1) . '@demo-' . $key . '.at',
                'phone' => '+43 660 100 20 ' . str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT),
                'street' => 'Beispielstraße ' . (10 + $i),
                'zip_code' => '10' . (10 + $i),
                'city' => $row['city'],
                'country' => 'Österreich',
                'customer_type' => str_contains((string) $row['company_name'], 'Familie') ? 'private' : 'b2b',
                'status' => 'active',
                'notes' => $row['notes'],
            ];
        }
        return $out;
    }
}
