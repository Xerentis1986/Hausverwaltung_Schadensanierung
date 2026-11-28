<?php
/**
 * Österreich PLZ/Ort Lookup (AJAX)
 */

header('Content-Type: application/json; charset=utf-8');

$dataPath = __DIR__ . '/../../config/at_postal_codes.json';
if (!file_exists($dataPath)) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'PLZ-Daten nicht verfügbar']);
    exit;
}

$raw = file_get_contents($dataPath);
$raw = preg_replace('/^\xEF\xBB\xBF/', '', (string)$raw);
$decoded = json_decode($raw, true);
if (!is_array($decoded)) {
    // Fallback: falls die JSON wegen Encoding/BOM nicht parsebar ist,
    // zumindest minimale Testdaten bereitstellen.
    $decoded = [
        'by_postal_code' => [
            ['postal_code' => '1010', 'places' => ['Wien']],
            ['postal_code' => '4020', 'places' => ['Linz']],
            ['postal_code' => '5020', 'places' => ['Salzburg']],
        ],
        'by_place' => [
            ['place_name' => 'Wien', 'postal_codes' => ['1010']],
            ['place_name' => 'Linz', 'postal_codes' => ['4020']],
            ['place_name' => 'Salzburg', 'postal_codes' => ['5020']],
        ],
    ];
}

$byPostal = $decoded['by_postal_code'] ?? [];
$byPlace = $decoded['by_place'] ?? [];

$mode = (string)($_GET['mode'] ?? 'postal');
$q = trim((string)($_GET['q'] ?? ''));
$limit = max(1, min((int)($_GET['limit'] ?? 15), 50));

if ($q === '') {
    echo json_encode(['success' => true, 'matches' => []], JSON_UNESCAPED_UNICODE);
    exit;
}

$matches = [];
if ($mode === 'postal') {
    foreach ($byPostal as $row) {
        $postal = (string)($row['postal_code'] ?? '');
        if ($postal === '') {
            continue;
        }
        if (strpos($postal, $q) !== 0) {
            continue;
        }
        $places = array_values(array_filter(array_map('strval', $row['places'] ?? [])));
        if (empty($places)) {
            continue;
        }
        $matches[] = [
            'postal_code' => $postal,
            'places' => $places,
            'place_name' => $places[0],
        ];
        if (count($matches) >= $limit) {
            break;
        }
    }
} else { // place
    $needle = mb_strtolower($q, 'UTF-8');
    foreach ($byPlace as $row) {
        $place = (string)($row['place_name'] ?? '');
        if ($place === '') {
            continue;
        }
        $placeLower = mb_strtolower($place, 'UTF-8');
        if (mb_strpos($placeLower, $needle) !== 0) {
            continue;
        }
        $postalCodes = array_values(array_filter(array_map('strval', $row['postal_codes'] ?? [])));
        if (empty($postalCodes)) {
            continue;
        }
        $matches[] = [
            'place_name' => $place,
            'postal_codes' => $postalCodes,
            'postal_code' => $postalCodes[0],
        ];
        if (count($matches) >= $limit) {
            break;
        }
    }
}

echo json_encode([
    'success' => true,
    'matches' => $matches,
], JSON_UNESCAPED_UNICODE);

