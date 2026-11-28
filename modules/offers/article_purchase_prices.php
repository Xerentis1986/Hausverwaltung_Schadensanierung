<?php
/**
 * EK-Preise für Kalkulation (Batch per Artikel-ID und/oder Artikelname)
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

$payload = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $raw = file_get_contents('php://input');
    $decoded = json_decode((string)$raw, true);
    if (is_array($decoded)) {
        $payload = $decoded;
    }
}

$rawIds = $payload['ids'] ?? ($_GET['ids'] ?? '');
if (is_array($rawIds)) {
    $ids = array_values(array_unique(array_filter(array_map('intval', $rawIds))));
} else {
    $ids = array_values(array_unique(array_filter(array_map('intval', explode(',', (string)$rawIds)))));
}

$rawNames = $payload['names'] ?? ($_GET['names'] ?? []);
if (is_string($rawNames)) {
    $names = array_values(array_unique(array_filter(array_map('trim', explode("\n", str_replace('|', "\n", $rawNames))))));
} elseif (is_array($rawNames)) {
    $names = array_values(array_unique(array_filter(array_map(static function ($n) {
        return trim((string)$n);
    }, $rawNames))));
} else {
    $names = [];
}

$prices = [];
$byName = [];

if (!empty($ids)) {
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $rows = db()->fetchAll(
        "SELECT id, purchase_price, cost_price FROM articles WHERE id IN ({$placeholders})",
        $ids
    );
    foreach ($rows as $row) {
        $ek = (float)($row['purchase_price'] ?? 0);
        if ($ek <= 0) {
            $ek = (float)($row['cost_price'] ?? 0);
        }
        $prices[(int)$row['id']] = round($ek, 4);
    }
}

if (!empty($names)) {
    $placeholders = implode(',', array_fill(0, count($names), '?'));
    $rows = db()->fetchAll(
        "SELECT id, name, purchase_price, cost_price FROM articles WHERE name IN ({$placeholders})",
        $names
    );
    foreach ($rows as $row) {
        $ek = (float)($row['purchase_price'] ?? 0);
        if ($ek <= 0) {
            $ek = (float)($row['cost_price'] ?? 0);
        }
        $byName[(string)$row['name']] = round($ek, 4);
        $prices[(int)$row['id']] = round($ek, 4);
    }
}

echo json_encode([
    'success' => true,
    'prices' => $prices,
    'by_name' => $byName,
], JSON_UNESCAPED_UNICODE);
