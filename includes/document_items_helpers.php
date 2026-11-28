<?php
/**
 * Hilfsfunktionen für gemeinsame Beleg-Positionserfassung
 */

require_once __DIR__ . '/../modules/documents/document_line_items.php';

/**
 * Dezimalzahl aus deutscher oder englischer Eingabe (1275,55 / 1.275,55 / 1275.55).
 */
function parse_locale_decimal($value): float
{
    $s = trim(str_replace(["\xc2\xa0", ' '], '', (string) $value));
    if ($s === '') {
        return 0.0;
    }
    if (strpos($s, ',') !== false) {
        $s = str_replace('.', '', $s);
        $s = str_replace(',', '.', $s);
    }
    return (float) $s;
}

/**
 * Dezimalzahl für Eingabefelder formatieren (Komma als Dezimaltrennzeichen).
 */
function format_locale_decimal_input($value, int $decimals = 2): string
{
    return number_format((float) $value, $decimals, ',', '');
}

function document_items_normalize_document_data(array &$data): void
{
    if (array_key_exists('discount_percent', $data)) {
        $data['discount_percent'] = parse_locale_decimal($data['discount_percent']);
    }
}

function document_items_decimal_input_attrs(array $extra = []): string
{
    $attrs = array_merge([
        'type' => 'text',
        'inputmode' => 'decimal',
        'autocomplete' => 'off',
        'class' => 'item-decimal-input',
    ], $extra);
    $parts = [];
    foreach ($attrs as $key => $val) {
        if ($val === null || $val === false) {
            continue;
        }
        if ($val === true) {
            $parts[] = htmlspecialchars((string) $key);
            continue;
        }
        $parts[] = htmlspecialchars((string) $key) . '="' . htmlspecialchars((string) $val) . '"';
    }
    return implode(' ', $parts);
}

function document_items_load_modal_data(): void
{
    global $articleCategories, $articleSuppliers, $defaultTaxRate, $articleUnits, $articleDefaultUnits, $defaultArticleUnit;

    if (!isset($articleCategories)) {
        $articleCategories = db()->fetchAll('SELECT id, name FROM article_categories ORDER BY name');
    }
    if (!isset($articleSuppliers)) {
        $articleSuppliers = db()->fetchAll('SELECT id, company_name FROM suppliers WHERE is_active = 1 ORDER BY company_name');
    }
    if (!isset($defaultTaxRate)) {
        $defaultTaxRate = Settings::getDefaultTaxRate();
    }
    $unitClass = __DIR__ . '/../modules/settings/article_unit.class.php';
    if (!isset($articleDefaultUnits)) {
        if (is_file($unitClass)) {
            require_once $unitClass;
            $articleDefaultUnits = ArticleUnit::getDefaultsForDropdown();
            $defaultArticleUnit = ArticleUnit::getDefaultCode();
        } else {
            $articleDefaultUnits = [];
            $defaultArticleUnit = 'Stk';
        }
    }
    if (!isset($articleUnits)) {
        $articleUnits = $articleDefaultUnits;
    }
}

function document_items_render_unit_field(string $fieldName, string $selectedCode, bool $isGroup, string $defaultCode, ?string $inputId = null, bool $allowEmpty = false): void
{
    global $articleDefaultUnits;
    if (!isset($articleDefaultUnits)) {
        document_items_load_modal_data();
    }
    $units = $articleDefaultUnits ?? [];
    if ($isGroup) {
        ?>
        <input type="text" name="<?php echo htmlspecialchars($fieldName); ?>" value="–" class="item-unit" readonly>
        <?php
        return;
    }
    $selected = $selectedCode !== '' ? $selectedCode : ($allowEmpty ? '' : $defaultCode);
    $knownCodes = array_map(static fn($u) => (string)$u['code'], $units);
    ?>
    <div class="unit-field-container">
        <select name="<?php echo htmlspecialchars($fieldName); ?>" class="item-unit" data-default-unit="<?php echo htmlspecialchars($defaultCode); ?>"<?php echo $inputId ? ' id="' . htmlspecialchars($inputId) . '"' : ''; ?>>
            <?php if ($allowEmpty): ?>
                <option value="" <?php echo $selected === '' ? 'selected' : ''; ?>>—</option>
            <?php endif; ?>
            <?php foreach ($units as $unit): ?>
                <option value="<?php echo htmlspecialchars((string)$unit['code']); ?>" <?php echo $selected === (string)$unit['code'] ? 'selected' : ''; ?>>
                    <?php echo htmlspecialchars((string)$unit['code']); ?>
                </option>
            <?php endforeach; ?>
            <?php if ($selected !== '' && !in_array($selected, $knownCodes, true)): ?>
                <option value="<?php echo htmlspecialchars($selected); ?>" selected><?php echo htmlspecialchars($selected); ?></option>
            <?php endif; ?>
        </select>
        <button type="button" class="btn-unit-add" title="Neue Einheit anlegen">+</button>
    </div>
    <?php
}

function document_items_enrich_purchase_prices(array $items): array
{
    $ids = [];
    foreach ($items as $item) {
        if (!empty($item['article_id'])) {
            $ids[] = (int)$item['article_id'];
        }
    }
    $ids = array_values(array_unique(array_filter($ids)));
    if (empty($ids)) {
        return $items;
    }

    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $rows = db()->fetchAll(
        "SELECT id, purchase_price, cost_price FROM articles WHERE id IN ({$placeholders})",
        $ids
    );
    $priceMap = [];
    foreach ($rows as $row) {
        $ek = (float)($row['purchase_price'] ?? 0);
        if ($ek <= 0) {
            $ek = (float)($row['cost_price'] ?? 0);
        }
        $priceMap[(int)$row['id']] = $ek;
    }

    foreach ($items as &$item) {
        $articleId = (int)($item['article_id'] ?? 0);
        if ($articleId > 0 && isset($priceMap[$articleId])) {
            $item['purchase_price'] = $priceMap[$articleId];
        }
    }
    unset($item);

    $nameMap = [];
    foreach ($items as $item) {
        if (!empty($item['article_id']) || empty($item['description'])) {
            continue;
        }
        $name = trim((string)$item['description']);
        if ($name !== '') {
            $nameMap[$name] = true;
        }
    }
    if (!empty($nameMap)) {
        $names = array_keys($nameMap);
        $namePlaceholders = implode(',', array_fill(0, count($names), '?'));
        $nameRows = db()->fetchAll(
            "SELECT id, name, purchase_price, cost_price FROM articles WHERE name IN ({$namePlaceholders})",
            $names
        );
        $byName = [];
        foreach ($nameRows as $row) {
            $ek = (float)($row['purchase_price'] ?? 0);
            if ($ek <= 0) {
                $ek = (float)($row['cost_price'] ?? 0);
            }
            $byName[(string)$row['name']] = [
                'article_id' => (int)$row['id'],
                'purchase_price' => $ek,
            ];
        }
        foreach ($items as &$item) {
            if (!empty($item['article_id']) || empty($item['description'])) {
                continue;
            }
            $name = trim((string)$item['description']);
            if ($name === '' || !isset($byName[$name])) {
                continue;
            }
            if (empty($item['article_id'])) {
                $item['article_id'] = $byName[$name]['article_id'];
            }
            if (empty($item['purchase_price'])) {
                $item['purchase_price'] = $byName[$name]['purchase_price'];
            }
        }
        unset($item);
    }

    return $items;
}

function document_items_unit_purchase_price(array $item): float
{
    $ek = (float)($item['purchase_price'] ?? 0);
    if ($ek <= 0) {
        $ek = (float)($item['cost_price'] ?? 0);
    }
    return $ek;
}

/**
 * Daten für Kalkulations-Modal in Beleg-Detailansichten.
 *
 * @return list<array{position:mixed,description:string,sales:float,cost:float}>
 */
function document_items_calc_payload(array $items): array
{
    $items = document_items_enrich_purchase_prices($items);
    $out = [];
    foreach ($items as $item) {
        $itemType = (string)($item['item_type'] ?? 'normal');
        if (!document_line_item_included_in_subtotal($itemType)) {
            continue;
        }
        $qty = (float)($item['quantity'] ?? 1);
        $unitEk = document_items_unit_purchase_price($item);
        $out[] = [
            'position' => $item['position'] ?? '',
            'description' => (string)($item['description'] ?? ''),
            'article_id' => (int)($item['article_id'] ?? 0),
            'quantity' => $qty,
            'sales' => (float)($item['total_price'] ?? 0),
            'cost' => round($unitEk * $qty, 2),
        ];
    }
    return array_values($out);
}

function document_items_unit_field_html(string $fieldName, string $selectedCode, bool $isGroup, string $defaultCode, ?string $inputId = null, bool $allowEmpty = false): string
{
    ob_start();
    document_items_render_unit_field($fieldName, $selectedCode, $isGroup, $defaultCode, $inputId, $allowEmpty);
    return (string)ob_get_clean();
}

function document_items_render_row(array $item, $index, bool $includeArticleId = false): void
{
    $itemType = $item['item_type'] ?? 'normal';
    $nonPriced = in_array($itemType, ['info', 'title', 'subtitle', 'group', 'subtotal'], true);
    $isGroup = $itemType === 'group';
    $outline = $item['outline_position'] ?? '';
    if ($outline !== null && $outline !== '') {
        $outline = (int)$outline;
    } else {
        $outline = '';
    }
    $defaultArticleUnit = $defaultArticleUnit ?? 'Stk';
    $rowUnit = $isGroup ? '–' : ($item['unit'] ?? $defaultArticleUnit);
    ?>
    <div class="item-row <?php echo 'is-' . htmlspecialchars($itemType); ?>" data-index="<?php echo (int)$index; ?>">
        <div class="row-move-controls">
            <button type="button" class="move-btn move-up" title="Nach oben">▲</button>
            <div class="drag-handle" draggable="true" title="Ziehen zum Verschieben">⋮⋮</div>
            <button type="button" class="move-btn move-down" title="Nach unten">▼</button>
        </div>
        <input type="number" name="items[<?php echo (int)$index; ?>][position]"
               value="<?php echo (int)($item['position'] ?? 0); ?>" class="item-position" readonly>
        <input type="number" name="items[<?php echo (int)$index; ?>][outline_position]"
               value="<?php echo $isGroup ? '' : htmlspecialchars((string)$outline); ?>"
               class="item-outline" min="1" step="1" placeholder="—"
               <?php echo $isGroup ? 'disabled title="Bei Gliederungspositionen leer lassen"' : 'title="Pos.-Nr. der übergeordneten Gliederungsposition"'; ?>>
        <select name="items[<?php echo (int)$index; ?>][item_type]" class="item-type-select">
            <?php
            $types = [
                'normal' => 'Normal',
                'group' => 'Gliederungsposition',
                'title' => 'Titel',
                'subtitle' => 'Zwischenüberschrift',
                'alternative' => 'Alternativ',
                'optional' => 'Optional',
                'info' => 'Info',
                'subtotal' => 'Zwischensumme',
            ];
            foreach ($types as $val => $label):
                ?>
            <option value="<?php echo $val; ?>" <?php echo $itemType === $val ? 'selected' : ''; ?>><?php echo htmlspecialchars($label); ?></option>
            <?php endforeach; ?>
        </select>
        <input type="text" class="item-article-number" value="<?php echo htmlspecialchars(trim((string)($item['article_number'] ?? ''))); ?>"
               readonly tabindex="-1" placeholder="—" title="Artikelnummer aus dem Stamm"
               <?php echo $nonPriced ? 'disabled' : ''; ?>>
        <div class="article-search-container">
            <textarea name="items[<?php echo (int)$index; ?>][description]" rows="2"
                      class="article-search"
                      placeholder="<?php echo $isGroup ? 'Bezeichnung der Gliederung (z. B. Fenster Erdgeschoss)' : 'Artikel suchen oder Beschreibung eingeben...'; ?>"
                      required><?php echo htmlspecialchars($item['description'] ?? ''); ?></textarea>
            <?php if ($includeArticleId): ?>
            <input type="hidden" name="items[<?php echo (int)$index; ?>][article_id]" class="item-article-id" value="<?php echo htmlspecialchars((string)($item['article_id'] ?? '')); ?>">
            <?php endif; ?>
            <input type="hidden" class="item-purchase-price" value="<?php echo htmlspecialchars((string)($item['purchase_price'] ?? 0)); ?>">
            <div class="article-suggestions"></div>
        </div>
        <input <?php echo document_items_decimal_input_attrs([
            'name' => 'items[' . (int)$index . '][quantity]',
            'value' => format_locale_decimal_input($item['quantity'] ?? 1, 2),
            'class' => 'item-decimal-input item-quantity',
            'required' => $nonPriced ? null : true,
            'readonly' => $isGroup ? true : null,
        ]); ?>>
        <div class="unit-input-container">
            <?php document_items_render_unit_field(
                'items[' . (int)$index . '][unit]',
                $isGroup ? '–' : (string)$rowUnit,
                $isGroup,
                (string)$defaultArticleUnit
            ); ?>
        </div>
        <input <?php echo document_items_decimal_input_attrs([
            'name' => 'items[' . (int)$index . '][unit_price]',
            'value' => format_locale_decimal_input($item['unit_price'] ?? 0, 2),
            'class' => 'item-decimal-input item-unit-price',
            'required' => $nonPriced ? null : true,
            'readonly' => $nonPriced ? true : null,
        ]); ?>>
        <input <?php echo document_items_decimal_input_attrs([
            'name' => 'items[' . (int)$index . '][discount_percent]',
            'value' => format_locale_decimal_input($item['discount_percent'] ?? 0, 2),
            'class' => 'item-decimal-input item-discount-percent',
            'placeholder' => '%',
            'readonly' => $nonPriced ? true : null,
        ]); ?>>
        <input <?php echo document_items_decimal_input_attrs([
            'name' => 'items[' . (int)$index . '][discount_amount]',
            'value' => format_locale_decimal_input($item['discount_amount'] ?? 0, 2),
            'class' => 'item-decimal-input item-discount-amount',
            'placeholder' => '€',
            'readonly' => $nonPriced ? true : null,
        ]); ?>>
        <input <?php echo document_items_decimal_input_attrs([
            'name' => 'items[' . (int)$index . '][total_price]',
            'value' => format_locale_decimal_input($item['total_price'] ?? 0, 2),
            'class' => 'item-decimal-input item-total',
            'readonly' => true,
        ]); ?>>
        <button type="button" class="btn btn-sm btn-danger remove-item">×</button>
    </div>
    <?php
}
