<?php
/**
 * Autosave für kundenbezogene Artikelpreise (JSON)
 */

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';

header('Content-Type: application/json; charset=utf-8');

try {
    initDatabase();
    Auth::requireLogin();

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new RuntimeException('Ungültige Methode.');
    }

    $payloadRaw = file_get_contents('php://input');
    $payload = json_decode((string)$payloadRaw, true);
    if (!is_array($payload)) {
        throw new RuntimeException('Ungültige Nutzlast.');
    }

    $articleId = (int)($payload['article_id'] ?? 0);
    $rows = $payload['rows'] ?? [];
    if ($articleId <= 0) {
        throw new RuntimeException('Ungültige Artikel-ID.');
    }
    if (!is_array($rows)) {
        $rows = [];
    }

    $articleExists = db()->fetchOne("SELECT id FROM articles WHERE id = ? LIMIT 1", [$articleId]);
    if (!$articleExists) {
        throw new RuntimeException('Artikel nicht gefunden.');
    }

    if (!db()->tableExists('article_customer_prices')) {
        throw new RuntimeException('Preistabelle nicht verfügbar.');
    }

    $normalized = [];
    foreach ($rows as $row) {
        if (!is_array($row)) {
            continue;
        }
        $customerId = (int)($row['customer_id'] ?? 0);
        if ($customerId <= 0) {
            continue;
        }
        $mode = in_array((string)($row['pricing_mode'] ?? ''), ['fixed', 'discount'], true) ? (string)$row['pricing_mode'] : 'fixed';
        $isActive = !empty($row['is_active']) ? 1 : 0;
        if (!$isActive) {
            continue;
        }
        $fixedPrice = ($row['fixed_price'] ?? '') !== '' ? max(0, floatval($row['fixed_price'])) : null;
        $discountPercent = ($row['discount_percent'] ?? '') !== '' ? min(100, max(0, floatval($row['discount_percent']))) : null;
        if ($mode === 'fixed' && $fixedPrice === null) {
            continue;
        }
        if ($mode === 'discount' && ($discountPercent === null || $discountPercent <= 0)) {
            continue;
        }
        $normalized[] = [
            'customer_id' => $customerId,
            'pricing_mode' => $mode,
            'fixed_price' => $mode === 'fixed' ? $fixedPrice : null,
            'discount_percent' => $mode === 'discount' ? $discountPercent : null,
            'is_active' => 1
        ];
    }

    db()->beginTransaction();
    db()->delete('article_customer_prices', 'article_id = ?', [$articleId]);
    foreach ($normalized as $entry) {
        db()->insert('article_customer_prices', [
            'article_id' => $articleId,
            'customer_id' => $entry['customer_id'],
            'pricing_mode' => $entry['pricing_mode'],
            'fixed_price' => $entry['fixed_price'],
            'discount_percent' => $entry['discount_percent'],
            'is_active' => $entry['is_active']
        ]);
    }
    db()->commit();

    echo json_encode([
        'success' => true,
        'saved_count' => count($normalized)
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    if (db()->inTransaction()) {
        db()->rollback();
    }
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Autosave fehlgeschlagen: ' . $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
}

