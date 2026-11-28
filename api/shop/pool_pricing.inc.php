<?php
/**
 * @deprecated Ab DB 2.20.0 werden Preise und Varianten im CRM unter „Pool-Konfigurator“ gepflegt.
 * Die Shop-API nutzt `PoolShop::buildLinesFromSelection()`. Diese Datei bleibt nur als Referenz.
 */

declare(strict_types=1);

/**
 * @return array{ok:bool,message?:string,items?:list<array<string,mixed>>,meta?:array<string,mixed>}
 */
function poolshop_validate_and_price(array $pool): array
{
    $allowedTypes = ['styro_beton', 'stahlwand', 'polyester'];
    $type = (string)($pool['type'] ?? 'styro_beton');
    if (!in_array($type, $allowedTypes, true)) {
        return ['ok' => false, 'message' => 'Ungültiger Pool-Typ.'];
    }

    $length = floatval($pool['length_m'] ?? 6);
    $width = floatval($pool['width_m'] ?? 3);
    $depth = floatval($pool['depth_m'] ?? 1.2);

    if ($length < 2 || $length > 25 || $width < 2 || $width > 15) {
        return ['ok' => false, 'message' => 'Abmessungen außerhalb des zulässigen Bereichs.'];
    }
    if ($depth < 1.0 || $depth > 2.5) {
        return ['ok' => false, 'message' => 'Wassertiefe ungültig.'];
    }

    $allowedPackages = ['basis', 'komfort', 'premium'];
    $package = (string)($pool['package'] ?? 'komfort');
    if (!in_array($package, $allowedPackages, true)) {
        return ['ok' => false, 'message' => 'Ungültiges Technik-Paket.'];
    }

    $extrasIn = $pool['extras'] ?? [];
    if (!is_array($extrasIn)) {
        $extrasIn = [];
    }

    $catalogExtras = [
        'led' => ['label' => 'LED-Beleuchtung (unterwasser)', 'price' => 1200.0],
        'gegenstrom' => ['label' => 'Gegenstromanlage', 'price' => 3400.0],
        'waermepumpe' => ['label' => 'Wärmepumpe', 'price' => 4500.0],
        'abdeckung' => ['label' => 'Rollabdeckung / Lamelleanlage', 'price' => 1800.0],
        'winterabdeckung' => ['label' => 'Winterabdeckung', 'price' => 950.0],
    ];

    $extras = [];
    foreach ($extrasIn as $key) {
        $k = (string)$key;
        if (isset($catalogExtras[$k])) {
            $extras[$k] = $catalogExtras[$k];
        }
    }

    $surface = $length * $width;
    $rates = ['styro_beton' => 890.0, 'stahlwand' => 420.0, 'polyester' => 650.0];
    $rate = $rates[$type];
    $minBillSurface = 15.0;
    $billSurface = max($surface, $minBillSurface);

    $body = $billSurface * $rate;
    if ($depth > 1.2) {
        $body += ($depth - 1.2) * 200.0 * $billSurface;
    }
    $body = round($body, 2);

    $typeLabels = [
        'styro_beton' => 'Styropor-/Betonpool',
        'stahlwand' => 'Stahlwandpool',
        'polyester' => 'Polyesterbecken',
    ];

    $pkgPrices = ['basis' => 2800.0, 'komfort' => 5200.0, 'premium' => 8900.0];
    $pkgLabels = [
        'basis' => 'Technik-Paket Basis (Filter, Pumpe, Basis-Steuerung)',
        'komfort' => 'Technik-Paket Komfort (+ erweiterte Steuerung, Chlorinator o. ä.)',
        'premium' => 'Technik-Paket Premium (Komfort + Premium-Komponenten)',
    ];

    $pos = 1;
    $items = [];

    $dimNote = sprintf('Maße ca. %.2f × %.2f m, Wassertiefe ca. %.2f m', $length, $width, $depth);
    $items[] = [
        'position' => $pos++,
        'item_type' => 'normal',
        'description' => $typeLabels[$type] . ' — ' . $dimNote,
        'quantity' => 1,
        'unit' => 'Pauschal',
        'unit_price' => $body,
        'discount_percent' => 0,
        'discount_amount' => 0,
        'total_price' => $body,
    ];

    $pkgAmount = round($pkgPrices[$package], 2);
    $items[] = [
        'position' => $pos++,
        'item_type' => 'normal',
        'description' => $pkgLabels[$package],
        'quantity' => 1,
        'unit' => 'Pauschal',
        'unit_price' => $pkgAmount,
        'discount_percent' => 0,
        'discount_amount' => 0,
        'total_price' => $pkgAmount,
    ];

    foreach ($extras as $def) {
        $p = round((float)$def['price'], 2);
        $items[] = [
            'position' => $pos++,
            'item_type' => 'normal',
            'description' => (string)$def['label'],
            'quantity' => 1,
            'unit' => 'Pauschal',
            'unit_price' => $p,
            'discount_percent' => 0,
            'discount_amount' => 0,
            'total_price' => $p,
        ];
    }

    return [
        'ok' => true,
        'items' => $items,
        'meta' => [
            'type' => $type,
            'package' => $package,
            'extras' => array_keys($extras),
            'length_m' => $length,
            'width_m' => $width,
            'depth_m' => $depth,
            'water_surface_m2' => round($surface, 2),
        ],
    ];
}
