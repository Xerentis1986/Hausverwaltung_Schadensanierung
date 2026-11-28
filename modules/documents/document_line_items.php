<?php
/**
 * Gemeinsame Normalisierung für Positionszeilen (Angebot, Auftrag, Rechnung).
 */

/**
 * @param mixed $itemType
 */
function document_line_item_sanitize_type($itemType) {
    $type = strtolower(trim((string)$itemType));
    if (in_array($type, ['optional', 'alternative'], true)) {
        return 'normal';
    }
    $allowed = ['normal', 'info', 'title', 'subtitle', 'group', 'header', 'subtotal'];
    return in_array($type, $allowed, true) ? $type : 'normal';
}

/**
 * Gliederungsbezug: nur positive Ganzzahl oder NULL.
 *
 * @param array<string,mixed> $item
 */
function document_line_item_outline_nullable(array $item) {
    if (!array_key_exists('outline_position', $item)) {
        return null;
    }
    $v = $item['outline_position'];
    if ($v === null || $v === '') {
        return null;
    }
    $n = (int)$v;
    return $n > 0 ? $n : null;
}

/**
 * Nach Filterung/Leerzeilen und Neuvergabe der Positionsnummern (1…n): outline_position umschlüsseln.
 * Die Form verweist mit outline_position auf die angezeigte Pos.-Nr. der Gliederungszeile vor der Neunummerierung.
 *
 * @param array<int,array<string,mixed>> $items Zeilen in Endreihenfolge, jeweils mit vorübergehendem position = alter Wert aus dem Formular
 * @return array<int,array<string,mixed>>
 */
function document_line_items_remap_outline_positions(array $items): array {
    if ($items === []) {
        return [];
    }
    $oldToNew = [];
    foreach ($items as $k => $row) {
        $oldPos = (int)($row['position'] ?? 0);
        if ($oldPos > 0) {
            $oldToNew[$oldPos] = $k + 1;
        }
    }
    foreach ($items as $k => &$row) {
        $row['position'] = $k + 1;
        $op = $row['outline_position'] ?? null;
        if ($op === null || $op === '') {
            $row['outline_position'] = null;
            continue;
        }
        $opi = (int)$op;
        $row['outline_position'] = ($opi > 0 && isset($oldToNew[$opi])) ? $oldToNew[$opi] : null;
    }
    unset($row);
    return $items;
}

/**
 * Summiert untergeordnete Normalpositionen pro Gliederung (outline_position = Pos.-Nr. der Gliederungszeile).
 *
 * @param array<int,array<string,mixed>> $items
 * @param string $aggregateField z. B. total_price (Netto/Position) oder quantity (Lieferschein)
 * @return array<int,float>
 */
function document_line_items_outline_child_sums(array $items, string $aggregateField = 'total_price'): array {
    $sums = [];
    foreach ($items as $it) {
        if (($it['item_type'] ?? 'normal') !== 'normal') {
            continue;
        }
        $parent = document_line_item_outline_nullable($it);
        if ($parent === null) {
            continue;
        }
        $pk = (int)$parent;
        $sums[$pk] = ($sums[$pk] ?? 0.0) + (float)($it[$aggregateField] ?? 0);
    }
    return $sums;
}

function document_line_items_group_sum_lookup(array $outlineSums, int $groupDbPosition, int $groupCommercialPosition): float {
    $a = (float)($outlineSums[$groupDbPosition] ?? 0.0);
    if (abs($a) >= 0.00001) {
        return $a;
    }
    if ($groupCommercialPosition > 0) {
        $b = (float)($outlineSums[$groupCommercialPosition] ?? 0.0);
        if (abs($b) >= 0.00001) {
            return $b;
        }
    }
    return $a;
}

/**
 * Nur „Normal“-Positionen fließen in Beleg-Nettosummen und Kalkulation (wie Offer::calculateTotals).
 */
function document_line_item_included_in_subtotal($itemType): bool {
    return strtolower(trim((string)$itemType)) === 'normal';
}

/**
 * Positionen eines Belegs inkl. Artikelnummer aus dem Stamm laden.
 *
 * @return list<array<string,mixed>>
 */
function document_line_items_fetch_for_document(string $table, string $fkColumn, int $documentId): array {
    $db = db();
    $orderBy = $table === 'delivery_note_items' ? 'i.position' : 'i.position ASC, i.id ASC';
    if ($db->columnExists($table, 'article_id') && $db->tableExists('articles')) {
        $items = $db->fetchAll(
            "SELECT i.*, a.article_number
             FROM {$table} i
             LEFT JOIN articles a ON a.id = i.article_id
             WHERE i.{$fkColumn} = ?
             ORDER BY {$orderBy}",
            [$documentId]
        );
    } else {
        $items = $db->fetchAll(
            "SELECT * FROM {$table} WHERE {$fkColumn} = ? ORDER BY " . ($table === 'delivery_note_items' ? 'position' : 'position ASC, id ASC'),
            [$documentId]
        );
    }
    return document_line_items_enrich_article_numbers($items);
}

/**
 * Artikelnummern aus dem Stamm an Belegpositionen anreichern (für Druck/PDF).
 *
 * @param list<array<string,mixed>> $items
 * @return list<array<string,mixed>>
 */
function document_line_items_enrich_article_numbers(array $items): array {
    if ($items === []) {
        return $items;
    }
    require_once __DIR__ . '/../articles/article.class.php';
    $ids = [];
    foreach ($items as $item) {
        $aid = Article::resolveItemArticleId($item);
        if ($aid > 0) {
            $ids[$aid] = true;
        }
    }
    $map = [];
    if ($ids !== []) {
        $idList = array_keys($ids);
        $placeholders = implode(',', array_fill(0, count($idList), '?'));
        $rows = db()->fetchAll(
            "SELECT id, article_number FROM articles WHERE id IN ($placeholders)",
            $idList
        );
        foreach ($rows as $row) {
            $map[(int)($row['id'] ?? 0)] = trim((string)($row['article_number'] ?? ''));
        }
        foreach ($items as &$item) {
            if (!empty($item['article_number'])) {
                continue;
            }
            $aid = Article::resolveItemArticleId($item);
            if ($aid > 0 && !empty($map[$aid])) {
                $item['article_number'] = $map[$aid];
            }
        }
        unset($item);
    }

    foreach ($items as &$item) {
        if (!empty($item['article_number'])) {
            continue;
        }
        $resolved = Article::resolveFromDescription((string)($item['description'] ?? ''));
        if ($resolved) {
            $item['article_number'] = trim((string)($resolved['article_number'] ?? ''));
            if (empty($item['article_id']) && !empty($resolved['id'])) {
                $item['article_id'] = (int)$resolved['id'];
            }
        }
    }
    unset($item);

    return $items;
}

/**
 * Beschreibung inkl. Artikelnummer für Druckausgabe.
 */
function document_line_items_format_title_with_article(array $item, string $title, string $itemType = 'normal'): string {
    $title = trim($title);
    if ($itemType !== 'normal') {
        return $title;
    }
    $artNo = trim((string)($item['article_number'] ?? ''));
    if ($artNo === '') {
        require_once __DIR__ . '/../articles/article.class.php';
        $resolved = Article::resolveFromDescription((string)($item['description'] ?? ''));
        if ($resolved) {
            $artNo = trim((string)($resolved['article_number'] ?? ''));
        }
    }
    if ($artNo === '') {
        return $title;
    }
    if ($title !== '' && stripos($title, 'Art.-Nr.') === 0) {
        return $title;
    }
    return 'Art.-Nr. ' . $artNo . ($title !== '' ? "\n" . $title : '');
}

/**
 * Beschreibung inkl. Artikelnummer für Druckausgabe.
 */
function document_line_items_print_description_html(array $item, bool $bold = false): string {
    $html = '';
    $artNo = trim((string)($item['article_number'] ?? ''));
    if ($artNo !== '') {
        $html .= '<span class="print-article-number" style="color:#666;font-size:9pt;">Art.-Nr. '
            . htmlspecialchars($artNo, ENT_QUOTES, 'UTF-8') . '</span>';
    }
    $desc = (string)($item['description'] ?? '');
    if ($desc !== '') {
        $html .= ($artNo !== '' ? '<br>' : '')
            . nl2br(htmlspecialchars($desc, ENT_QUOTES, 'UTF-8'));
    }
    if ($html === '') {
        return '';
    }
    return $bold ? '<strong>' . $html . '</strong>' : $html;
}
