<?php
/**
 * JSON: Projektadresse (für Belegerfassung – „Aus Projekt importieren").
 *
 * Zerlegt das Freitextfeld projects.project_address best-effort in
 * Straße / PLZ / Ort / Land und liefert es im selben Format wie die
 * Lieferadress-Felder (doc_delivery_*).
 */

require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../../db/database.php';

header('Content-Type: application/json; charset=utf-8');

Auth::requireLogin();

$id = (int) ($_GET['id'] ?? 0);
if ($id <= 0) {
    http_response_code(400);
    echo json_encode(['error' => 'Bitte zuerst ein Projekt auswählen.']);
    exit;
}

try {
    initDatabase();
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Datenbank-Fehler']);
    exit;
}

if (!db()->columnExists('projects', 'project_address')) {
    echo json_encode(['error' => 'Für Projekte ist keine Projektadresse hinterlegt.']);
    exit;
}

$project = db()->fetchOne("SELECT * FROM projects WHERE id = ?", [$id]);
if (!$project) {
    http_response_code(404);
    echo json_encode(['error' => 'Projekt nicht gefunden.']);
    exit;
}

if (trim((string) ($project['site_street'] ?? '')) !== '') {
    echo json_encode([
        'project' => ['id' => (int) $project['id'], 'name' => (string) $project['name']],
        'delivery' => [
            'doc_delivery_street' => trim((string) ($project['site_street'] ?? '') . ' ' . (string) ($project['site_house_no'] ?? '')),
            'doc_delivery_zip_code' => (string) ($project['site_zip'] ?? ''),
            'doc_delivery_city' => (string) ($project['site_city'] ?? ''),
            'doc_delivery_country' => '',
        ],
        'raw' => trim((string) ($project['project_address'] ?? '')),
    ]);
    exit;
}
$raw = trim((string) ($project['project_address'] ?? ''));
if ($raw === '') {
    echo json_encode(['error' => 'Dieses Projekt hat keine Projektadresse hinterlegt.']);
    exit;
}

/**
 * Zerlegt eine Freitext-Adresse best-effort in Straße/PLZ/Ort/Land.
 */
function fenestria_parse_project_address(string $raw): array
{
    $street = '';
    $zip = '';
    $city = '';
    $country = '';

    // Zuerst nach Zeilenumbrüchen, sonst nach Komma trennen
    $parts = preg_split('/[\r\n]+/', $raw) ?: [];
    $parts = array_values(array_filter(array_map('trim', $parts), static fn($p) => $p !== ''));
    if (count($parts) <= 1) {
        $parts = array_values(array_filter(array_map('trim', explode(',', $raw)), static fn($p) => $p !== ''));
    }

    $streetParts = [];
    foreach ($parts as $p) {
        // PLZ + Ort, z. B. "1010 Wien", "A-5020 Salzburg", "D-80331 München"
        if ($zip === '' && preg_match('/^(?:[A-Za-z]{1,3}-)?\s*(\d{4,5})\s+(.+)$/u', $p, $m)) {
            $zip = $m[1];
            $city = trim($m[2]);
            continue;
        }
        // Land
        if (preg_match('/^(Österreich|Oesterreich|Austria|Deutschland|Germany|Schweiz|Switzerland)$/iu', $p)) {
            $country = $p;
            continue;
        }
        $streetParts[] = $p;
    }

    $street = implode(', ', $streetParts);
    if ($street === '' && $zip === '' && $city === '') {
        $street = $raw;
    }

    return [
        'doc_delivery_street'   => $street,
        'doc_delivery_zip_code' => $zip,
        'doc_delivery_city'     => $city,
        'doc_delivery_country'  => $country,
    ];
}

echo json_encode([
    'project'  => ['id' => (int) $project['id'], 'name' => (string) $project['name']],
    'delivery' => fenestria_parse_project_address($raw),
    'raw'      => $raw,
]);
