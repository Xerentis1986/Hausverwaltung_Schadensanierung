<?php
/**
 * Online-Prüfung für Firmenkunden:
 * - Adressplausibilität (Nominatim / OSM)
 * - Firmenwortlaut-Suche (OpenCorporates, AT)
 */

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';

header('Content-Type: application/json; charset=utf-8');

try {
    initDatabase();
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Datenbankfehler']);
    exit;
}

if (!Auth::isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Nicht eingeloggt']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Methode nicht erlaubt']);
    exit;
}

function fetchJsonFromUrl($url) {
    $opts = [
        'http' => [
            'method' => 'GET',
            'timeout' => 10,
            'header' => "User-Agent: CRM-ERP/1.0 (Business-Validation)\r\nAccept: application/json\r\n",
        ],
    ];
    $ctx = stream_context_create($opts);
    $raw = @file_get_contents($url, false, $ctx);
    if ($raw === false) {
        return null;
    }
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : null;
}

$companyName = trim((string)($_POST['company_name'] ?? ''));
$street = trim((string)($_POST['street'] ?? ''));
$zip = trim((string)($_POST['zip_code'] ?? ''));
$city = trim((string)($_POST['city'] ?? ''));
$country = trim((string)($_POST['country'] ?? 'Österreich'));

if ($companyName === '' && ($street === '' || $zip === '' || $city === '')) {
    http_response_code(422);
    echo json_encode([
        'success' => false,
        'message' => 'Bitte mindestens Firmenname oder vollständige Adresse (Straße, PLZ, Ort) eingeben.'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$result = [
    'success' => true,
    'address_check' => [
        'status' => 'not_checked',
        'message' => '',
        'best_match' => null,
    ],
    'company_check' => [
        'status' => 'not_checked',
        'message' => '',
        'best_match' => null,
        'alternatives' => [],
    ],
];

// 1) Adresse prüfen (Nominatim)
if ($street !== '' && $zip !== '' && $city !== '') {
    $addrUrl = 'https://nominatim.openstreetmap.org/search?format=jsonv2&limit=5'
        . '&street=' . rawurlencode($street)
        . '&postalcode=' . rawurlencode($zip)
        . '&city=' . rawurlencode($city)
        . '&country=' . rawurlencode($country);

    $addrRows = fetchJsonFromUrl($addrUrl);
    if (is_array($addrRows) && !empty($addrRows)) {
        $best = $addrRows[0];
        $display = (string)($best['display_name'] ?? '');
        $result['address_check']['status'] = 'ok';
        $result['address_check']['message'] = 'Adresse online gefunden.';
        $result['address_check']['best_match'] = [
            'display_name' => $display,
            'lat' => $best['lat'] ?? null,
            'lon' => $best['lon'] ?? null,
        ];
    } else {
        $result['address_check']['status'] = 'warning';
        $result['address_check']['message'] = 'Keine eindeutige Online-Adressbestätigung gefunden.';
    }
}

// 2) Firmenwortlaut prüfen (OpenCorporates, Österreich)
if ($companyName !== '') {
    $companyUrl = 'https://api.opencorporates.com/v0.4/companies/search?country_code=at&q=' . rawurlencode($companyName);
    $companyData = fetchJsonFromUrl($companyUrl);

    $companies = $companyData['results']['companies'] ?? [];
    if (is_array($companies) && !empty($companies)) {
        $mapped = [];
        foreach ($companies as $row) {
            $c = $row['company'] ?? [];
            $name = trim((string)($c['name'] ?? ''));
            if ($name === '') {
                continue;
            }
            $mapped[] = [
                'name' => $name,
                'company_number' => (string)($c['company_number'] ?? ''),
                'jurisdiction_code' => (string)($c['jurisdiction_code'] ?? ''),
                'current_status' => (string)($c['current_status'] ?? ''),
                'incorporation_date' => (string)($c['incorporation_date'] ?? ''),
            ];
            if (count($mapped) >= 5) {
                break;
            }
        }

        if (!empty($mapped)) {
            $best = $mapped[0];
            $result['company_check']['status'] = 'ok';
            $result['company_check']['message'] = 'Firmenname online gefunden.';
            $result['company_check']['best_match'] = $best;
            $result['company_check']['alternatives'] = array_slice($mapped, 1);
        } else {
            $result['company_check']['status'] = 'warning';
            $result['company_check']['message'] = 'Keine verwertbaren Firmendaten aus Online-Suche erhalten.';
        }
    } else {
        $result['company_check']['status'] = 'warning';
        $result['company_check']['message'] = 'Keine passende Firma online gefunden.';
    }
}

echo json_encode($result, JSON_UNESCAPED_UNICODE);

