<?php
/**
 * UTF-8 / Mojibake-Korrektur für Pool-Konfigurator-Texte
 */
declare(strict_types=1);

function poolShopLooksLikeEncodingIssue(string $text): bool
{
    return (bool) preg_match('/(Ã.|Â|â‚¬|â€|mÂ³)/u', $text);
}

function poolShopNormalizeBrokenText(?string $text): ?string
{
    if ($text === null || $text === '') {
        return $text;
    }

    if (!poolShopLooksLikeEncodingIssue($text)) {
        return $text;
    }

    $map = [
        'ÃƒÂ¤' => 'ä', 'ÃƒÂ¶' => 'ö', 'ÃƒÂ¼' => 'ü',
        'Ãƒâ€ž' => 'Ä', 'Ãƒâ€“' => 'Ö', 'ÃƒÅ"' => 'Ü', 'ÃƒÅ¸' => 'ß',
        'Ã¤' => 'ä', 'Ã¶' => 'ö', 'Ã¼' => 'ü',
        'Ã„' => 'Ä', 'Ã–' => 'Ö', 'Ãœ' => 'Ü', 'ÃŸ' => 'ß',
        'Ã—' => '×',
        'â‚¬' => '€',
        'â€“' => '–',
        'â€”' => '—',
        'â€¦' => '…',
        'â€ž' => '„',
        'â€œ' => "\u{201C}",
        'â€' => "\u{201D}",
        'Â·' => '·',
        'mÂ³' => 'm³',
        'Â ' => ' ',
        'Â' => '',
    ];

    $fixed = strtr($text, $map);
    if (poolShopLooksLikeEncodingIssue($fixed) && $fixed !== $text) {
        $fixed = strtr($fixed, $map);
    }

    $fixed = preg_replace('/[ \t]{2,}/', ' ', (string) $fixed);
    return trim((string) $fixed);
}

/**
 * @param mixed $value
 * @return mixed
 */
function poolShopFixUtf8Value($value)
{
    if (is_string($value)) {
        return poolShopNormalizeBrokenText($value);
    }
    if (is_array($value)) {
        foreach ($value as $k => $v) {
            $value[$k] = poolShopFixUtf8Value($v);
        }
    }
    return $value;
}

function poolShopRepairDatabaseTexts(PDO $pdo): int
{
    $fixed = 0;

    if (poolShopTableExists($pdo, 'pool_shop_items')) {
        $rows = $pdo->query('SELECT id, title, description, translations_json FROM pool_shop_items')->fetchAll(PDO::FETCH_ASSOC);
        $upd = $pdo->prepare('UPDATE pool_shop_items SET title = ?, description = ?, translations_json = ? WHERE id = ?');
        foreach ($rows as $row) {
            $title = poolShopNormalizeBrokenText($row['title']);
            $desc = poolShopNormalizeBrokenText($row['description']);
            $trRaw = $row['translations_json'] ?? null;
            $trNew = $trRaw;
            if ($trRaw !== null && $trRaw !== '') {
                $decoded = json_decode((string) $trRaw, true);
                if (is_array($decoded)) {
                    $trNew = json_encode(poolShopFixUtf8Value($decoded), JSON_UNESCAPED_UNICODE);
                } else {
                    $trNew = poolShopNormalizeBrokenText((string) $trRaw);
                }
            }
            if ($title !== $row['title'] || $desc !== $row['description'] || $trNew !== $trRaw) {
                $upd->execute([$title, $desc, $trNew, $row['id']]);
                $fixed++;
            }
        }
    }

    if (poolShopTableExists($pdo, 'pool_shop_categories')) {
        $rows = $pdo->query('SELECT id, title, teaser, description, translations_json FROM pool_shop_categories')->fetchAll(PDO::FETCH_ASSOC);
        $upd = $pdo->prepare('UPDATE pool_shop_categories SET title = ?, teaser = ?, description = ?, translations_json = ? WHERE id = ?');
        foreach ($rows as $row) {
            $title = poolShopNormalizeBrokenText($row['title']);
            $teaser = poolShopNormalizeBrokenText($row['teaser']);
            $desc = poolShopNormalizeBrokenText($row['description']);
            $trRaw = $row['translations_json'] ?? null;
            $trNew = $trRaw;
            if ($trRaw !== null && $trRaw !== '') {
                $decoded = json_decode((string) $trRaw, true);
                if (is_array($decoded)) {
                    $trNew = json_encode(poolShopFixUtf8Value($decoded), JSON_UNESCAPED_UNICODE);
                } else {
                    $trNew = poolShopNormalizeBrokenText((string) $trRaw);
                }
            }
            if ($title !== $row['title'] || $teaser !== $row['teaser'] || $desc !== $row['description'] || $trNew !== $trRaw) {
                $upd->execute([$title, $teaser, $desc, $trNew, $row['id']]);
                $fixed++;
            }
        }
    }

    if (poolShopTableExists($pdo, 'company_settings')) {
        $keys = $pdo->query(
            "SELECT setting_key FROM company_settings WHERE setting_key LIKE 'pool_shop_%'"
        )->fetchAll(PDO::FETCH_COLUMN);
        $upd = $pdo->prepare('UPDATE company_settings SET setting_value = ? WHERE setting_key = ?');
        foreach ($keys as $key) {
            $row = $pdo->prepare('SELECT setting_value FROM company_settings WHERE setting_key = ? LIMIT 1');
            $row->execute([$key]);
            $old = $row->fetchColumn();
            if ($old === false || $old === null || $old === '') {
                continue;
            }
            $new = (string) $old;
            if ($key === 'pool_shop_checklist') {
                $decoded = json_decode($new, true);
                if (is_array($decoded)) {
                    $new = json_encode(poolShopFixUtf8Value($decoded), JSON_UNESCAPED_UNICODE);
                } else {
                    $new = poolShopNormalizeBrokenText($new);
                }
            } else {
                $new = poolShopNormalizeBrokenText($new);
            }
            if ($new !== $old) {
                $upd->execute([$new, $key]);
                $fixed++;
            }
        }
    }

    return $fixed;
}

function poolShopTableExists(PDO $pdo, string $table): bool
{
    $stmt = $pdo->prepare(
        'SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ? LIMIT 1'
    );
    $stmt->execute([$table]);
    return (bool) $stmt->fetchColumn();
}
