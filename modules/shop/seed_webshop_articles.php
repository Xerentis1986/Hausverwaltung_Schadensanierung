<?php
/**
 * 100 Musterartikel inkl. Produktfotos für den Webshop anlegen.
 * Schreibt in die Live-DB (wie die öffentliche Shop-API).
 *
 * Aufruf: /modules/shop/seed_webshop_articles.php (angemeldet)
 */

declare(strict_types=1);

if (!defined('CRM_FORCED_DATABASE_MODE')) {
    define('CRM_FORCED_DATABASE_MODE', 'live');
}

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../articles/article.class.php';
require_once __DIR__ . '/seed_webshop_catalog.inc.php';

initDatabase();
Auth::requireLogin();

$prefix = 'WS-100-';

function seed_ean13(int $n): string
{
    $body = sprintf('900%09d', $n);
    $sum = 0;
    for ($i = 0; $i < 12; $i++) {
        $d = (int) $body[$i];
        $sum += ($i % 2 === 0) ? $d : $d * 3;
    }
    $check = (10 - ($sum % 10)) % 10;
    return $body . $check;
}

function seed_photo_font(): ?string
{
    $candidates = [
        'C:\\Windows\\Fonts\\arial.ttf',
        'C:\\Windows\\Fonts\\calibri.ttf',
        '/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf',
        '/usr/share/fonts/truetype/liberation/LiberationSans-Regular.ttf',
        '/usr/share/fonts/truetype/freefont/FreeSans.ttf',
    ];
    foreach ($candidates as $f) {
        if (is_readable($f)) {
            return $f;
        }
    }
    return null;
}

function seed_photo_text($im, int $x, int $y, int $size, $color, string $text, ?string $font): void
{
    $text = str_replace(["\r", "\n"], ' ', $text);
    if ($font && function_exists('imagettftext')) {
        imagettftext($im, $size, 0, $x, $y + $size, $color, $font, $text);
        return;
    }
    imagestring($im, 5, $x, $y, utf8_decode($text), $color);
}

function seed_len(string $s): int
{
    return function_exists('mb_strlen') ? mb_strlen($s) : strlen($s);
}

function seed_photo_wrap(string $text, int $maxChars): array
{
    $words = preg_split('/\s+/u', trim($text)) ?: [];
    $lines = [];
    $cur = '';
    foreach ($words as $w) {
        $try = $cur === '' ? $w : $cur . ' ' . $w;
        if (seed_len($try) > $maxChars && $cur !== '') {
            $lines[] = $cur;
            $cur = $w;
        } else {
            $cur = $try;
        }
    }
    if ($cur !== '') {
        $lines[] = $cur;
    }
    return $lines ?: [$text];
}

function seed_draw_product_icon($im, string $category, array $rgb, int $cx, int $cy, int $r): void
{
    $col = imagecolorallocate($im, $rgb[0], $rgb[1], $rgb[2]);
    $hi = imagecolorallocate($im, min(255, $rgb[0] + 50), min(255, $rgb[1] + 50), min(255, $rgb[2] + 50));
    $white = imagecolorallocate($im, 255, 255, 255);

    imagefilledellipse($im, $cx, $cy, $r * 2, $r * 2, $hi);
    imagefilledellipse($im, $cx, $cy, (int) ($r * 1.72), (int) ($r * 1.72), $col);

    if ($category === 'Heizung') {
        imagefilledellipse($im, $cx, $cy + 10, (int) ($r * 0.7), (int) ($r * 0.9), $white);
        imagefilledellipse($im, $cx, $cy - 20, (int) ($r * 0.45), (int) ($r * 0.7), $white);
    } elseif ($category === 'Sanitär' || $category === 'Armaturen') {
        imagefilledellipse($im, $cx, $cy - 8, (int) ($r * 0.55), (int) ($r * 0.7), $white);
        imagefilledellipse($im, $cx, $cy + 28, (int) ($r * 0.35), (int) ($r * 0.55), $white);
    } elseif ($category === 'Elektro') {
        $pts = [
            $cx, $cy - (int) ($r * 0.55),
            $cx + (int) ($r * 0.18), $cy - 4,
            $cx + (int) ($r * 0.05), $cy - 4,
            $cx + (int) ($r * 0.32), $cy + (int) ($r * 0.55),
            $cx - 4, $cy + 8,
            $cx + 8, $cy + 8,
        ];
        if (PHP_VERSION_ID >= 80000) {
            imagefilledpolygon($im, $pts, $white);
        } else {
            imagefilledpolygon($im, $pts, (int) (count($pts) / 2), $white);
        }
    } elseif ($category === 'Lüftung' || $category === 'Pumpen') {
        for ($i = 0; $i < 6; $i++) {
            $a = deg2rad($i * 60);
            imagefilledellipse(
                $im,
                (int) ($cx + cos($a) * $r * 0.38),
                (int) ($cy + sin($a) * $r * 0.38),
                (int) ($r * 0.42),
                (int) ($r * 0.22),
                $white
            );
        }
        imagefilledellipse($im, $cx, $cy, (int) ($r * 0.28), (int) ($r * 0.28), $col);
    } elseif ($category === 'Speicher & Boiler') {
        imagefilledrectangle($im, $cx - (int) ($r * 0.38), $cy - (int) ($r * 0.55), $cx + (int) ($r * 0.38), $cy + (int) ($r * 0.55), $white);
        imagefilledellipse($im, $cx, $cy - (int) ($r * 0.55), (int) ($r * 0.76), (int) ($r * 0.28), $white);
        imagefilledellipse($im, $cx, $cy + (int) ($r * 0.55), (int) ($r * 0.76), (int) ($r * 0.28), $white);
    } elseif ($category === 'Werkzeuge') {
        imagefilledrectangle($im, $cx - 10, $cy - (int) ($r * 0.55), $cx + 10, $cy + (int) ($r * 0.55), $white);
        imagefilledellipse($im, $cx, $cy - (int) ($r * 0.42), 48, 48, $white);
    } elseif ($category === 'Rohre & Fittinge') {
        imagefilledrectangle($im, $cx - (int) ($r * 0.7), $cy - 18, $cx + (int) ($r * 0.7), $cy - 2, $white);
        imagefilledrectangle($im, $cx - (int) ($r * 0.7), $cy + 8, $cx + (int) ($r * 0.7), $cy + 24, $white);
    } else {
        imagefilledrectangle($im, $cx - (int) ($r * 0.42), $cy - (int) ($r * 0.32), $cx + (int) ($r * 0.42), $cy + (int) ($r * 0.32), $white);
        imagefilledrectangle($im, $cx - (int) ($r * 0.32), $cy - (int) ($r * 0.12), $cx + (int) ($r * 0.32), $cy + (int) ($r * 0.42), $col);
    }
}

function seed_create_product_photo(string $targetPath, array $item, string $category, array $rgb, string $sku): bool
{
    if (!function_exists('imagecreatetruecolor')) {
        return false;
    }
    $w = 1000;
    $h = 1000;
    $im = imagecreatetruecolor($w, $h);
    if ($im === false) {
        return false;
    }

    for ($y = 0; $y < $h; $y++) {
        $t = $y / $h;
        $r = (int) (248 - $t * 18);
        $g = (int) (250 - $t * 14);
        $b = (int) (252 - $t * 8);
        $line = imagecolorallocate($im, $r, $g, $b);
        imageline($im, 0, $y, $w, $y, $line);
    }

    $navy = imagecolorallocate($im, 11, 27, 58);
    $blue = imagecolorallocate($im, 30, 96, 213);
    $muted = imagecolorallocate($im, 91, 107, 134);
    $white = imagecolorallocate($im, 255, 255, 255);
    $card = imagecolorallocate($im, 255, 255, 255);
    $shadow = imagecolorallocate($im, 220, 226, 235);
    $accent = imagecolorallocate($im, $rgb[0], $rgb[1], $rgb[2]);

    imagefilledrectangle($im, 70, 150, 950, 930, $shadow);
    imagefilledrectangle($im, 58, 138, 938, 918, $card);
    imagefilledrectangle($im, 58, 138, 72, 918, $accent);
    imagefilledrectangle($im, 0, 0, $w, 96, $navy);

    $font = seed_photo_font();
    seed_photo_text($im, 48, 28, 22, $white, 'MasterDesk Shop', $font);
    seed_photo_text($im, 48, 58, 13, $white, $category, $font);

    seed_draw_product_icon($im, $category, $rgb, 500, 390, 150);

    $nameLines = seed_photo_wrap($item[0], 28);
    $ny = 560;
    foreach (array_slice($nameLines, 0, 3) as $line) {
        seed_photo_text($im, 90, $ny, 26, $navy, $line, $font);
        $ny += 42;
    }

    $price = number_format((float) $item[4], 2, ',', '.') . ' €';
    seed_photo_text($im, 90, 720, 18, $blue, $price . ' inkl. MwSt.-Basis (netto)', $font);
    seed_photo_text($im, 90, 770, 16, $muted, $sku . '  ·  ' . $item[2], $font);
    seed_photo_text($im, 90, 820, 14, $muted, 'Musterartikel · unverbindliche Demo', $font);

    imagefilledrectangle($im, 0, 960, $w, $h, $navy);
    seed_photo_text($im, 48, 972, 12, $white, 'CodeKreativ e.U  ·  office@codekreativ.at', $font);

    $dir = dirname($targetPath);
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    $ok = imagejpeg($im, $targetPath, 88);
    imagedestroy($im);
    if ($ok) {
        @chmod($targetPath, 0644);
    }
    return $ok && is_file($targetPath);
}

function seed_ensure_category(string $name, string $desc): int
{
    $row = db()->fetchOne('SELECT id FROM article_categories WHERE name = ?', [$name]);
    if ($row) {
        return (int) $row['id'];
    }
    $data = [
        'name' => $name,
        'description' => $desc,
    ];
    if (db()->columnExists('article_categories', 'is_active')) {
        $data['is_active'] = 1;
    }
    return (int) db()->insert('article_categories', $data);
}

function seed_ensure_supplier(): int
{
    $name = 'MasterDesk Großhandel Demo';
    $row = db()->fetchOne('SELECT id FROM suppliers WHERE company_name = ?', [$name]);
    if ($row) {
        return (int) $row['id'];
    }
    $data = [
        'company_name' => $name,
        'contact_person' => 'Demo Einkauf',
        'email' => 'einkauf@codekreativ.at',
        'phone' => '+43 660 490 19 08',
        'street' => 'Schubertgasse 6c',
        'zip_code' => '3435',
        'city' => 'Erpersdorf',
        'country' => 'Österreich',
        'is_active' => 1,
    ];
    if (db()->columnExists('suppliers', 'supplier_number')) {
        $data['supplier_number'] = 'L-WS100';
    }
    return (int) db()->insert('suppliers', $data);
}

$created = 0;
$photos = 0;
$errors = [];
$ran = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['confirm'])) {
    $ran = true;
    $replace = !empty($_POST['replace']);
    $userId = (int) ($_SESSION['user_id'] ?? 0);
    $supplierId = seed_ensure_supplier();
    $n = 0;

    if ($replace) {
        $old = db()->fetchAll("SELECT id FROM articles WHERE article_number LIKE ?", [$prefix . '%']);
        foreach ($old as $row) {
            Article::delete((int) $row['id']);
        }
    }

    $uploadDir = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'articles';
    if (!is_dir($uploadDir)) {
        @mkdir($uploadDir, 0775, true);
    }

    foreach (seed_webshop_catalog() as $group) {
        $catId = seed_ensure_category($group['category'], $group['cat_desc']);
        foreach ($group['items'] as $item) {
            $n++;
            $sku = sprintf('%s%03d', $prefix, $n);
            $exists = db()->fetchOne('SELECT id FROM articles WHERE article_number = ?', [$sku]);
            if ($exists) {
                $errors[] = $sku . ' existiert bereits (Option „Ersetzen“ nutzen).';
                continue;
            }

            $ek = (float) $item[3];
            $vk = (float) $item[4];
            $markup = $ek > 0 ? round((($vk - $ek) / $ek) * 100, 2) : 40;
            $stock = 12 + ($n % 40);
            $data = [
                'article_number' => $sku,
                'name' => $item[0],
                'description' => $item[1],
                'category_id' => $catId,
                'supplier_id' => $supplierId,
                'supplier_article_number' => 'GH-' . $item[6],
                'manufacturer_part_number' => 'MD-' . $item[7] . '-' . sprintf('%03d', $n),
                'purchase_price' => $ek,
                'selling_price' => $vk,
                'cost_price' => round($ek * 1.08, 2),
                'vk_markup_percent' => $markup,
                'unit' => $item[2],
                'sales_unit' => $item[2],
                'tax_rate' => 20,
                'stock_quantity' => $stock,
                'min_stock' => 5,
                'max_stock' => 80,
                'reorder_point' => 8,
                'storage_location' => $item[6],
                'barcode' => seed_ean13(100000 + $n),
                'weight_kg' => $item[5],
                'is_active' => 1,
                'is_webshop' => 1,
                'purchase_allowed' => 1,
                'sales_allowed' => 1,
                'has_variants' => 0,
                'datanorm_matchcode' => substr(preg_replace('/[^A-Z0-9]/', '', strtoupper($item[7] . $n)), 0, 20),
                'datanorm_group_1' => substr($group['category'], 0, 20),
                'datanorm_group_2' => $item[7],
                'discount_group' => 'WS' . sprintf('%02d', (int) ceil($n / 10)),
                'price_indicator' => 'N',
                'price_rubric' => 'R' . sprintf('%02d', (int) ceil($n / 10)),
                'min_sales_qty' => 1,
                'min_order_qty' => 1,
                'price_valid_from' => date('Y-m-d'),
                'price_valid_to' => date('Y-m-d', strtotime('+2 years')),
                'tier1_min_qty' => 5,
                'tier1_price' => round($vk * 0.95, 2),
                'tier2_min_qty' => 10,
                'tier2_price' => round($vk * 0.90, 2),
                'tier3_min_qty' => 25,
                'tier3_price' => round($vk * 0.85, 2),
                'import_source' => 'seed_webshop_100',
                'notes' => 'Musterartikel für den öffentlichen Webshop. Unverbindliche Demo, kein Verkaufsangebot.',
                'user_id' => $userId,
            ];

            $result = Article::create($data);
            if (empty($result['success'])) {
                $errors[] = $sku . ': ' . ($result['message'] ?? 'Anlage fehlgeschlagen');
                continue;
            }
            $id = (int) ($result['id'] ?? 0);
            $created++;

            if ($id > 0 && db()->columnExists('articles', 'photo_path')) {
                $bundledJpg = __DIR__ . DIRECTORY_SEPARATOR . 'seed_photos' . DIRECTORY_SEPARATOR . sprintf('ws100_%03d.jpg', $n);
                $bundledPng = __DIR__ . DIRECTORY_SEPARATOR . 'seed_photos' . DIRECTORY_SEPARATOR . sprintf('ws100_%03d.png', $n);
                $copied = false;
                foreach ([['path' => $bundledJpg, 'ext' => 'jpg'], ['path' => $bundledPng, 'ext' => 'png']] as $src) {
                    if (!is_file($src['path'])) {
                        continue;
                    }
                    $dest = $uploadDir . DIRECTORY_SEPARATOR . 'article_' . $id . '.' . $src['ext'];
                    if (@copy($src['path'], $dest)) {
                        @chmod($dest, 0644);
                        db()->update('articles', ['photo_path' => 'uploads/articles/article_' . $id . '.' . $src['ext']], 'id = ?', [$id]);
                        $photos++;
                        $copied = true;
                        break;
                    }
                }
                if (!$copied) {
                    $photoPath = $uploadDir . DIRECTORY_SEPARATOR . 'article_' . $id . '.jpg';
                    if (seed_create_product_photo($photoPath, $item, $group['category'], $group['color'], $sku)) {
                        db()->update('articles', ['photo_path' => 'uploads/articles/article_' . $id . '.jpg'], 'id = ?', [$id]);
                        $photos++;
                    } else {
                        $errors[] = $sku . ': Foto konnte nicht erzeugt werden.';
                    }
                }
            }
        }
    }
}

$itemCount = 0;
foreach (seed_webshop_catalog() as $g) {
    $itemCount += count($g['items']);
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>100 Webshop-Musterartikel</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
</head>
<body>
<?php include __DIR__ . '/../../templates/header.php'; ?>
<?php include __DIR__ . '/../../templates/navigation.php'; ?>
<main class="main-content">
    <div class="page-header">
        <h1>100 Webshop-Musterartikel</h1>
        <div class="page-actions">
            <a class="btn btn-secondary" href="settings.php">Webshop-Einstellungen</a>
            <a class="btn btn-secondary" href="../articles/index.php?is_webshop=1">Artikelstamm</a>
        </div>
    </div>

    <p class="hint">Legt <?php echo (int) $itemCount; ?> aktive SHK-Musterartikel an, füllt alle Stammdaten und erzeugt automatisch ein Produktfoto je Artikel. Alle sind als <strong>Webshop-Artikel</strong> markiert.</p>

    <?php if ($ran): ?>
        <div class="alert alert-success">
            <?php echo (int) $created; ?> Artikel angelegt, <?php echo (int) $photos; ?> Fotos erzeugt.
        </div>
        <?php if ($errors): ?>
            <div class="alert alert-error">
                <?php foreach ($errors as $e): ?>
                    <div><?php echo htmlspecialchars($e); ?></div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        <p><a class="btn btn-primary" href="../../webshop/" target="_blank" rel="noopener">Webshop öffnen</a></p>
    <?php else: ?>
        <form method="post" class="form-section" style="max-width:640px;">
            <p>Katalog: Heizung, Sanitär, Armaturen, Elektro, Lüftung, Pumpen, Speicher, Werkzeuge, Rohre, Zubehör – je 10 Artikel.</p>
            <div class="form-group">
                <label>
                    <input type="checkbox" name="replace" value="1">
                    Vorhandene Artikel mit Nummer WS-100-* zuerst ersetzen
                </label>
            </div>
            <button type="submit" name="confirm" value="1" class="btn btn-primary">100 Artikel + Fotos anlegen</button>
        </form>
    <?php endif; ?>
</main>
</body>
</html>
