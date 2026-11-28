<?php
/**
 * Fenster-, Tür- und Beschattungs-Konfigurator
 */
require_once __DIR__ . '/opening_definitions.php';
require_once __DIR__ . '/FensterSketch.php';

class FensterKonfigurator
{
    public const PRODUCT_FENSTER = 'fenster';
    public const PRODUCT_TUER = 'tuer';
    public const PRODUCT_BESCHATTUNG = 'beschattung';

    public const CATEGORIES = [
        'manufacturer',
        'profile_system',
        'glazing',
        'color_inner',
        'color_outer',
        'decor',
        'material',
        'hardware',
        'handle',
        'windowsill',
        'purenit',
        'threshold',
        'shading_type',
    ];

    public static function ensureSchema(): void
    {
        $pdo = db()->getConnection();

        $pdo->exec("CREATE TABLE IF NOT EXISTS fk_catalog_items (
            id INT AUTO_INCREMENT PRIMARY KEY,
            category VARCHAR(40) NOT NULL,
            code VARCHAR(64) NOT NULL,
            label VARCHAR(160) NOT NULL,
            parent_id INT NULL,
            sort_order INT NOT NULL DEFAULT 0,
            price_hint DECIMAL(12,2) NULL,
            meta_json TEXT NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_cat_parent_code (category, code, parent_id),
            INDEX idx_category (category),
            INDEX idx_parent (parent_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        self::migrateCatalogUniqueKey();

        $pdo->exec("CREATE TABLE IF NOT EXISTS fk_configurations (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NULL,
            customer_id INT NULL,
            document_type VARCHAR(32) NULL,
            document_id INT NULL,
            product_type VARCHAR(32) NOT NULL DEFAULT 'fenster',
            title VARCHAR(200) NULL,
            config_json LONGTEXT NOT NULL,
            width_mm INT NOT NULL DEFAULT 0,
            height_mm INT NOT NULL DEFAULT 0,
            quantity DECIMAL(12,2) NOT NULL DEFAULT 1,
            unit_price DECIMAL(12,2) NOT NULL DEFAULT 0,
            line_total DECIMAL(12,2) NOT NULL DEFAULT 0,
            notes TEXT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_customer (customer_id),
            INDEX idx_document (document_type, document_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    public static function dropSchema(): void
    {
        $pdo = db()->getConnection();
        $pdo->exec('DROP TABLE IF EXISTS fk_configurations');
        $pdo->exec('DROP TABLE IF EXISTS fk_catalog_items');
    }

    /**
     * Alter Index (category+code) → (category+code+parent_id) für profilsysteme pro Hersteller.
     */
    public static function migrateCatalogUniqueKey(): void
    {
        if (!db()->tableExists('fk_catalog_items')) {
            return;
        }

        $indexes = db()->fetchAll('SHOW INDEX FROM fk_catalog_items');
        $legacyCols = [];
        $hasNewKey = false;
        foreach ($indexes as $idx) {
            $key = (string) ($idx['Key_name'] ?? '');
            if ($key === 'uq_cat_parent_code') {
                $hasNewKey = true;
            }
            if ($key === 'uq_cat_code') {
                $legacyCols[(int) ($idx['Seq_in_index'] ?? 0)] = (string) ($idx['Column_name'] ?? '');
            }
        }

        if ($hasNewKey || !in_array('code', $legacyCols, true) || in_array('parent_id', $legacyCols, true)) {
            return;
        }

        $pdo = db()->getConnection();
        $pdo->exec('ALTER TABLE fk_catalog_items DROP INDEX uq_cat_code');
        $pdo->exec('ALTER TABLE fk_catalog_items ADD UNIQUE KEY uq_cat_parent_code (category, code, parent_id)');
    }

    public static function seedCatalogIfEmpty(): void
    {
        self::migrateCatalogUniqueKey();

        $seedFile = __DIR__ . '/catalog_seed.php';
        if (!is_file($seedFile)) {
            return;
        }
        $rows = require $seedFile;
        if (!is_array($rows)) {
            return;
        }

        $manufacturerIds = [];
        foreach ($rows as $row) {
            if (($row['category'] ?? '') !== 'manufacturer') {
                continue;
            }
            $id = self::upsertCatalogItem($row, $manufacturerIds);
            if ($id) {
                $manufacturerIds[$row['code']] = $id;
            }
        }

        foreach ($rows as $row) {
            if (($row['category'] ?? '') === 'manufacturer') {
                continue;
            }
            self::upsertCatalogItem($row, $manufacturerIds);
        }
    }

    /**
     * @param array<string, mixed> $row
     * @param array<string, int> $manufacturerIds
     */
    private static function upsertCatalogItem(array $row, array $manufacturerIds): ?int
    {
        $cat = (string) ($row['category'] ?? '');
        $code = (string) ($row['code'] ?? '');
        if ($cat === '' || $code === '') {
            return null;
        }

        $parentId = null;
        if (!empty($row['parent_code']) && isset($manufacturerIds[$row['parent_code']])) {
            $parentId = (int) $manufacturerIds[$row['parent_code']];
        } elseif (array_key_exists('parent_id', $row) && $row['parent_id'] !== null) {
            $parentId = (int) $row['parent_id'];
        }

        $payload = [
            'label' => (string) ($row['label'] ?? $code),
            'parent_id' => $parentId,
            'sort_order' => (int) ($row['sort_order'] ?? 0),
            'price_hint' => $row['price_hint'] ?? null,
            'meta_json' => isset($row['meta']) ? json_encode($row['meta'], JSON_UNESCAPED_UNICODE) : null,
            'is_active' => 1,
        ];

        $existing = db()->fetchOne(
            'SELECT id FROM fk_catalog_items WHERE category = ? AND code = ? AND (parent_id <=> ?)',
            [$cat, $code, $parentId]
        );

        if ($existing) {
            db()->update('fk_catalog_items', $payload, 'id = ?', [(int) $existing['id']]);

            return (int) $existing['id'];
        }

        return (int) db()->insert('fk_catalog_items', array_merge([
            'category' => $cat,
            'code' => $code,
        ], $payload));
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function getCatalogByCategory(string $category, ?int $parentId = null): array
    {
        self::ensureSchema();
        $sql = 'SELECT id, category, code, label, parent_id, sort_order, price_hint, meta_json
                FROM fk_catalog_items
                WHERE category = ? AND is_active = 1';
        $params = [$category];
        if ($parentId !== null) {
            $sql .= ' AND parent_id = ?';
            $params[] = $parentId;
        } elseif ($category === 'profile_system') {
            $sql .= ' AND parent_id IS NOT NULL';
        }
        $sql .= ' ORDER BY sort_order ASC, label ASC';
        $rows = db()->fetchAll($sql, $params);
        foreach ($rows as &$row) {
            $row['meta'] = json_decode((string) ($row['meta_json'] ?? ''), true) ?: [];
            unset($row['meta_json']);
        }
        return $rows;
    }

    public static function findCatalogItem(string $category, string $code, ?int $parentId = null): ?array
    {
        self::ensureSchema();
        $sql = 'SELECT * FROM fk_catalog_items WHERE category = ? AND code = ? AND is_active = 1';
        $params = [$category, $code];
        if ($parentId !== null) {
            $sql .= ' AND parent_id = ?';
            $params[] = $parentId;
        }
        $row = db()->fetchOne($sql, $params);
        if (!$row) {
            return null;
        }
        $row['meta'] = json_decode((string) ($row['meta_json'] ?? ''), true) ?: [];
        return $row;
    }

    public static function labelFor(string $category, string $code, ?int $parentId = null): string
    {
        $row = self::findCatalogItem($category, $code, $parentId);
        return $row ? (string) $row['label'] : $code;
    }

    /**
     * @param array<string, mixed> $config
     */
    public static function buildDescription(array $config): string
    {
        $product = (string) ($config['product_type'] ?? self::PRODUCT_FENSTER);
        $lines = [];

        if ($product === self::PRODUCT_BESCHATTUNG) {
            $lines[] = 'Beschattung: ' . self::labelFor('shading_type', (string) ($config['shading_type'] ?? ''));
            if (!empty($config['manufacturer'])) {
                $lines[] = 'System: ' . self::labelFor('manufacturer', (string) $config['manufacturer']);
            }
        } else {
            $typeLabel = $product === self::PRODUCT_TUER ? 'Tür' : 'Fenster';
            $mCode = (string) ($config['manufacturer'] ?? '');
            $manufacturer = self::labelFor('manufacturer', $mCode);
            $manufacturerRow = self::findCatalogItem('manufacturer', $mCode);
            $parentId = $manufacturerRow ? (int) $manufacturerRow['id'] : null;
            $profile = self::labelFor('profile_system', (string) ($config['profile_system'] ?? ''), $parentId);

            $lines[] = $typeLabel . ' – ' . $manufacturer . ($profile !== '' ? ' / ' . $profile : '');
            $shape = (string) ($config['element_shape'] ?? 'rechteck');
            $lines[] = 'Form: ' . OpeningDefinitions::shapeLabel($shape);
            $division = (string) ($config['division_type'] ?? 'teilig_1');
            $lines[] = 'Teilung: ' . OpeningDefinitions::divisionLabel($division);
            $sashes = OpeningDefinitions::normalizeOpeningSashes(
                $config['opening_sashes'] ?? [],
                $division,
                $product
            );
            $sashLabels = [];
            foreach ($sashes as $i => $code) {
                $sashLabels[] = 'F' . ($i + 1) . ': ' . OpeningDefinitions::openingLabel($code);
            }
            if ($sashLabels) {
                $lines[] = 'Öffnung: ' . implode(' | ', $sashLabels);
            }
            $lines[] = 'Verglasung: ' . self::labelFor('glazing', (string) ($config['glazing'] ?? ''));
            $lines[] = 'Farben: innen ' . self::labelFor('color_inner', (string) ($config['color_inner'] ?? ''))
                . ', außen ' . self::labelFor('color_outer', (string) ($config['color_outer'] ?? ''));
            if (!empty($config['decor']) && $config['decor'] !== 'none') {
                $lines[] = 'Dekor: ' . self::labelFor('decor', (string) $config['decor']);
            }
            $lines[] = 'Ausführung: ' . self::labelFor('material', (string) ($config['material'] ?? ''));
            $lines[] = 'Beschlag: ' . self::labelFor('hardware', (string) ($config['hardware'] ?? ''));
            $lines[] = 'Griff: ' . self::labelFor('handle', (string) ($config['handle'] ?? ''));
            $lines[] = self::labelFor('windowsill', (string) ($config['windowsill'] ?? ''));
            $lines[] = self::labelFor('purenit', (string) ($config['purenit'] ?? ''));
            if ($product === self::PRODUCT_TUER) {
                $lines[] = 'Schwelle: ' . self::labelFor('threshold', (string) ($config['threshold'] ?? ''));
            }
        }

        $w = (int) ($config['width_mm'] ?? 0);
        $h = (int) ($config['height_mm'] ?? 0);
        $qty = (float) ($config['quantity'] ?? 1);
        if ($w > 0 && $h > 0) {
            $lines[] = sprintf('Maße: %d × %d mm (BxH), %s Stk', $w, $h, self::formatQty($qty));
        }

        if (!empty($config['notes'])) {
            $lines[] = 'Hinweis: ' . trim((string) $config['notes']);
        }

        return implode("\n", $lines);
    }

    public static function formatQty(float $qty): string
    {
        return rtrim(rtrim(number_format($qty, 2, ',', '.'), '0'), ',');
    }

    /**
     * @param array<string, mixed> $input
     * @return array{success: bool, message: string, config?: array<string, mixed>, quantity?: float, unit_price?: float, line_total?: float, title?: string, description?: string}
     */
    public static function parseConfigInput(array $input): array
    {
        self::ensureSchema();

        $product = (string) ($input['product_type'] ?? self::PRODUCT_FENSTER);
        if (!in_array($product, [self::PRODUCT_FENSTER, self::PRODUCT_TUER, self::PRODUCT_BESCHATTUNG], true)) {
            return ['success' => false, 'message' => 'Ungültiger Produkttyp.'];
        }

        $width = max(0, (int) ($input['width_mm'] ?? 0));
        $height = max(0, (int) ($input['height_mm'] ?? 0));
        $quantity = max(0.01, (float) ($input['quantity'] ?? 1));
        $unitPrice = max(0, (float) ($input['unit_price'] ?? 0));

        if ($width < 1 || $height < 1) {
            return ['success' => false, 'message' => 'Bitte Breite und Höhe in Millimeter angeben.'];
        }

        if ($product !== self::PRODUCT_BESCHATTUNG && trim((string) ($input['manufacturer'] ?? '')) === '') {
            return ['success' => false, 'message' => 'Bitte einen Profilhersteller wählen.'];
        }

        $division = (string) ($input['division_type'] ?? 'teilig_1');
        $shapes = OpeningDefinitions::shapes();
        $elementShape = (string) ($input['element_shape'] ?? 'rechteck');
        if (!isset($shapes[$elementShape])) {
            $elementShape = 'rechteck';
        }
        $config = [
            'product_type' => $product,
            'element_shape' => $elementShape,
            'manufacturer' => (string) ($input['manufacturer'] ?? ''),
            'profile_system' => (string) ($input['profile_system'] ?? ''),
            'glazing' => (string) ($input['glazing'] ?? ''),
            'color_inner' => (string) ($input['color_inner'] ?? ''),
            'color_outer' => (string) ($input['color_outer'] ?? ''),
            'decor' => (string) ($input['decor'] ?? 'none'),
            'material' => (string) ($input['material'] ?? ''),
            'hardware' => (string) ($input['hardware'] ?? ''),
            'handle' => (string) ($input['handle'] ?? ''),
            'windowsill' => (string) ($input['windowsill'] ?? ''),
            'purenit' => (string) ($input['purenit'] ?? ''),
            'threshold' => (string) ($input['threshold'] ?? ''),
            'shading_type' => (string) ($input['shading_type'] ?? ''),
            'division_type' => $division,
            'opening_sashes' => [],
            'width_mm' => $width,
            'height_mm' => $height,
            'quantity' => $quantity,
            'notes' => trim((string) ($input['notes'] ?? '')),
        ];
        if ($product !== self::PRODUCT_BESCHATTUNG) {
            $config['opening_sashes'] = OpeningDefinitions::normalizeOpeningSashes(
                $input['opening_sashes'] ?? [],
                $division,
                $product
            );
        }

        $lineTotal = round($quantity * $unitPrice, 2);

        return [
            'success' => true,
            'message' => 'OK',
            'config' => $config,
            'quantity' => $quantity,
            'unit_price' => $unitPrice,
            'line_total' => $lineTotal,
            'title' => self::buildShortTitle($config),
            'description' => self::buildDescription($config),
        ];
    }

    /**
     * Belegzeile aus Konfiguration (ohne DB-Speicherung).
     *
     * @param array<string, mixed> $input
     * @return array{success: bool, message: string, line?: array<string, mixed>, title?: string, description?: string}
     */
    public static function buildDocumentLineFromInput(array $input): array
    {
        $parsed = self::parseConfigInput($input);
        if (!$parsed['success']) {
            return ['success' => false, 'message' => $parsed['message']];
        }

        $line = self::configurationToDocumentLine(
            $parsed['config'],
            (string) $parsed['description'],
            (float) $parsed['quantity'],
            (float) $parsed['unit_price'],
            (float) $parsed['line_total']
        );

        return [
            'success' => true,
            'message' => 'Position erstellt.',
            'line' => $line,
            'title' => $parsed['title'],
            'description' => $parsed['description'],
            'config' => $parsed['config'],
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @return array{success: bool, message: string, id?: int, line?: array<string, mixed>}
     */
    public static function saveConfiguration(array $input): array
    {
        $parsed = self::parseConfigInput($input);
        if (!$parsed['success']) {
            return ['success' => false, 'message' => $parsed['message']];
        }

        $config = $parsed['config'];
        $quantity = (float) $parsed['quantity'];
        $unitPrice = (float) $parsed['unit_price'];
        $lineTotal = (float) $parsed['line_total'];
        $title = (string) $parsed['title'];
        $description = (string) $parsed['description'];

        $id = db()->insert('fk_configurations', [
            'user_id' => $_SESSION['user_id'] ?? null,
            'customer_id' => !empty($input['customer_id']) ? (int) $input['customer_id'] : null,
            'document_type' => $input['document_type'] ?? null,
            'document_id' => !empty($input['document_id']) ? (int) $input['document_id'] : null,
            'product_type' => (string) ($config['product_type'] ?? self::PRODUCT_FENSTER),
            'title' => $title,
            'config_json' => json_encode($config, JSON_UNESCAPED_UNICODE),
            'width_mm' => (int) ($config['width_mm'] ?? 0),
            'height_mm' => (int) ($config['height_mm'] ?? 0),
            'quantity' => $quantity,
            'unit_price' => $unitPrice,
            'line_total' => $lineTotal,
            'notes' => $config['notes'],
        ]);

        $line = self::configurationToDocumentLine($config, $description, $quantity, $unitPrice, $lineTotal);

        return [
            'success' => true,
            'message' => 'Konfiguration gespeichert.',
            'id' => $id,
            'line' => $line,
            'description' => $description,
        ];
    }

    /**
     * @param array<string, mixed> $config
     */
    public static function buildShortTitle(array $config): string
    {
        $product = (string) ($config['product_type'] ?? self::PRODUCT_FENSTER);
        if ($product === self::PRODUCT_BESCHATTUNG) {
            return 'Beschattung ' . self::labelFor('shading_type', (string) ($config['shading_type'] ?? ''));
        }
        $type = $product === self::PRODUCT_TUER ? 'Tür' : 'Fenster';
        $m = self::labelFor('manufacturer', (string) ($config['manufacturer'] ?? ''));
        return trim($type . ' ' . $m);
    }

    /**
     * @param array<string, mixed> $config
     * @return array<string, mixed>
     */
    public static function configurationToDocumentLine(
        array $config,
        string $description,
        float $quantity,
        float $unitPrice,
        float $lineTotal
    ): array {
        $product = (string) ($config['product_type'] ?? self::PRODUCT_FENSTER);
        if (in_array($product, [self::PRODUCT_FENSTER, self::PRODUCT_TUER], true)) {
            $description = self::embedConfigMarker($description, $config);
        }

        return [
            'item_type' => 'normal',
            'description' => $description,
            'quantity' => $quantity,
            'unit' => 'Stk',
            'unit_price' => $unitPrice,
            'discount_percent' => 0,
            'discount_amount' => 0,
            'total_price' => $lineTotal,
            'outline_position' => null,
        ];
    }

    /**
     * @param array<string, mixed> $config
     */
    public static function embedConfigMarker(string $description, array $config): string
    {
        $json = json_encode($config, JSON_UNESCAPED_UNICODE);
        if ($json === false) {
            return $description;
        }
        $payload = rtrim(strtr(base64_encode($json), '+/', '-_'), '=');

        return rtrim($description) . "\n{{FK:" . $payload . "}}";
    }

    /**
     * @return array{0: string, 1: ?array<string, mixed>}
     */
    public static function stripConfigMarker(string $text): array
    {
        if (preg_match('/\n?\{\{FK:([A-Za-z0-9_\-]+)\}\}\s*$/s', $text, $m)) {
            $json = base64_decode(strtr($m[1], '-_', '+/'), true);
            $config = is_string($json) ? json_decode($json, true) : null;
            $visible = trim(str_replace($m[0], '', $text));

            return [$visible, is_array($config) ? $config : null];
        }

        return [$text, null];
    }

    public static function getSketchSvg(array $config): string
    {
        return FensterSketch::renderSvg($config);
    }

    /**
     * @param array<int, array<string, mixed>> $lines
     * @return array<int, array<string, mixed>>
     */
    public static function queueDocumentImport(string $documentType, $documentId, array $lines): void
    {
        if (!isset($_SESSION)) {
            session_start();
        }
        $_SESSION['fk_document_import'] = [
            'document_type' => $documentType,
            'document_id' => $documentId !== null && $documentId !== '' ? (int) $documentId : null,
            'lines' => $lines,
            'created' => time(),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function listConfigurations(int $limit = 50): array
    {
        self::ensureSchema();
        return db()->fetchAll(
            'SELECT id, title, product_type, width_mm, height_mm, quantity, unit_price, line_total, customer_id, created_at
             FROM fk_configurations ORDER BY id DESC LIMIT ' . (int) $limit
        );
    }

    public static function getConfiguration(int $id): ?array
    {
        self::ensureSchema();
        $row = db()->fetchOne('SELECT * FROM fk_configurations WHERE id = ?', [$id]);
        if (!$row) {
            return null;
        }
        $row['config'] = json_decode((string) ($row['config_json'] ?? ''), true) ?: [];
        return $row;
    }

    public static function documentFormUrl(string $documentType, $documentId): string
    {
        switch ($documentType) {
            case 'order':
                $url = '../../orders/form.php';
                break;
            case 'invoice':
                $url = '../../invoices/form.php';
                break;
            default:
                $url = '../../offers/form.php';
        }
        $params = ['fk_import' => '1'];
        if ($documentId) {
            $params['id'] = (int) $documentId;
        }
        return $url . '?' . http_build_query($params);
    }

    public static function configureUrl(array $params = []): string
    {
        $q = http_build_query($params);
        return 'configure.php' . ($q !== '' ? '?' . $q : '');
    }
}
